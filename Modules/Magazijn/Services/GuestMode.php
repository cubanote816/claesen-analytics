<?php

namespace Modules\Magazijn\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\BertelsCafca\Models\BertelsMirrorCafcaUser;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\Magazijn\Support\MagazijnAccess;
use Spatie\Permission\Models\Role;

/**
 * MAG-12 — guest mode: "I am a guest of X". The app signs in as ONE technical guest account and the
 * session remembers which CAFCA (CAFCASYSTEM) user X was chosen; CAFCA writes are signed with X's login.
 * Nothing proves who the guest is (the user's decision, S2); the kill switch is MAGAZIJN_GUEST_ENABLED.
 *
 * The guest account: role `warehouse_worker` only (never the panel), the Bertels organization, a reserved
 * `.invalid` e-mail no Microsoft account can have and a random password nobody knows. Created on first use.
 */
class GuestMode
{
    public const EMAIL = 'gast@magazijn.invalid';

    public const SESSION_KEY = 'magazijn.guest_cafca_user_id';

    /** nvarchar(15) in CAFCA, same as CafcaSignature::MAX_LOGIN. */
    private const MAX_LOGIN = CafcaSignature::MAX_LOGIN;

    /** The kill switch (MAGAZIJN_GUEST_ENABLED), off by default. */
    public static function available(): bool
    {
        return (bool) config('magazijn.guest.enabled');
    }

    public function isGuestAccount(?Authenticatable $user): bool
    {
        return $user instanceof User && $user->email === self::EMAIL;
    }

    /** The one technical guest account (created on first use). */
    public function account(): User
    {
        $account = User::query()->where('email', self::EMAIL)->first();
        if ($account !== null) {
            return $account;
        }

        $organization = Site::forPanel(MagazijnAccess::PANEL)?->organization_id ?? Organization::query()->where('slug', 'electro-bertels')->value('id');

        $account = User::query()->create([
            'name' => 'Gast',
            'email' => self::EMAIL,
            'is_active' => true,
            'password' => Hash::make(Str::random(64)),
            'organization_id' => $organization,
        ]);
        $account->assignRole(Role::findOrCreate('warehouse_worker', 'web'));

        return $account;
    }

    /**
     * Active CAFCA users a guest can be: a usable login (trimmed, 1–15 characters) that no other active
     * user has. Sorted by name.
     *
     * @return Collection<int, BertelsMirrorCafcaUser>
     */
    public function eligibleUsers(): Collection
    {
        $active = BertelsMirrorCafcaUser::query()->where('fl_active', true)->get();
        $counts = $active->countBy(fn (BertelsMirrorCafcaUser $u) => trim((string) $u->login));

        return $active
            ->filter(fn (BertelsMirrorCafcaUser $u) => $this->refusal($u, $counts) === null)
            ->sortBy(fn (BertelsMirrorCafcaUser $u) => mb_strtolower($u->name), SORT_NATURAL)
            ->values();
    }

    /**
     * Why a CAFCA user cannot be a guest (`no_match`, `ambiguous`, `too_long`), or null when eligible.
     * Shared with CafcaSignature, so the list, the login and every write agree.
     */
    public function refusalFor(?int $id): ?string
    {
        $user = $id === null ? null : BertelsMirrorCafcaUser::query()->find($id);
        if ($user === null || ! $user->fl_active) {
            return 'no_match';
        }

        $counts = BertelsMirrorCafcaUser::query()->where('fl_active', true)->get()->countBy(fn (BertelsMirrorCafcaUser $u) => trim((string) $u->login));

        return $this->refusal($user, $counts);
    }

    /** @param  Collection<string, int>  $counts  active users per trimmed login */
    private function refusal(BertelsMirrorCafcaUser $user, Collection $counts): ?string
    {
        $login = trim((string) $user->login);
        if ($login === '') {
            return 'no_match';
        }
        if (($counts[$login] ?? 0) > 1) {
            return 'ambiguous';
        }

        return mb_strlen($login) > self::MAX_LOGIN ? 'too_long' : null;
    }

    public function find(int $id): ?BertelsMirrorCafcaUser
    {
        return $this->refusalFor($id) === null ? BertelsMirrorCafcaUser::query()->find($id) : null;
    }

    public function choose(Request $request, BertelsMirrorCafcaUser $user): void
    {
        $request->session()->put(self::SESSION_KEY, $user->id);
    }

    public function selectedId(): ?int
    {
        $request = request();
        if (! $request->hasSession()) {
            return null;
        }
        $id = $request->session()->get(self::SESSION_KEY);

        return is_numeric($id) ? (int) $id : null;
    }

    /** The CAFCA user the session chose, only while still eligible; otherwise null. */
    public function current(): ?BertelsMirrorCafcaUser
    {
        $id = $this->selectedId();

        return $id === null ? null : $this->find($id);
    }

    /** `{id, name, login}` of a CAFCA user, as the API returns it. @return array{id: int, name: string, login: string} */
    public function present(BertelsMirrorCafcaUser $user): array
    {
        return ['id' => (int) $user->id, 'name' => (string) $user->name, 'login' => trim((string) $user->login)];
    }

    /**
     * S7: the columns that say a record was made by a guest (chosen CAFCA user, IP, user agent); empty
     * for anybody else, so normal records stay untouched.
     *
     * @return array<string, mixed>
     */
    public function attribution(?Authenticatable $user): array
    {
        if (! $this->isGuestAccount($user) || ($id = $this->selectedId()) === null) {
            return [];
        }

        $cafcaUser = BertelsMirrorCafcaUser::query()->find($id);

        return [
            'guest_cafca_user_id' => $id,
            'guest_cafca_login' => $cafcaUser === null ? null : mb_substr(trim((string) $cafcaUser->login), 0, 50),
            'guest_ip' => request()->ip(),
            'guest_user_agent' => request()->userAgent() === null ? null : mb_substr(request()->userAgent(), 0, 255),
        ];
    }

    /** The panel's "Gast van NAME (LOGIN)" for a record with guest attribution, else null. */
    public function label(Model $record): ?string
    {
        $id = $record->getAttribute('guest_cafca_user_id');
        if ($id === null) {
            return null;
        }

        $name = BertelsMirrorCafcaUser::query()->whereKey($id)->value('name');
        $login = (string) $record->getAttribute('guest_cafca_login');

        return __('magazijn.guest.label', ['name' => $name ?? $login, 'login' => $login]);
    }
}
