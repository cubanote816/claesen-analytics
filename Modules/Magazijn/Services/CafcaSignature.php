<?php

namespace Modules\Magazijn\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\BertelsCafca\Models\BertelsMirrorCafcaUser;
use Modules\Magazijn\Exceptions\CafcaSignatureException;

/**
 * KNX-85 S4, S6.3 + KNX-86 S4: the CAFCA login ("HG") that signs a write is the user's linked
 * `users.cafca_login`, and only while the CAFCASYSTEM user is still active in the local mirror
 * (bertels_mirror_cafca_users, synced daily). Nothing is read from CAFCA here, and the e-mail is
 * never used to find a login.
 */
class CafcaSignature
{
    /** nvarchar(15) in CAFCA (`user_crea`, `user_modif`). */
    public const MAX_LOGIN = 15;

    public function __construct(private readonly GuestMode $guest) {}

    /**
     * MAG-12 S5: the guest account signs with the login of the CAFCA user its session chose, re-checked
     * on every write (active, usable and unique in the mirror); anybody else with the linked `cafca_login`.
     *
     * @throws CafcaSignatureException when the user has no linked, active and usable login
     */
    public function resolve(Authenticatable $user): string
    {
        if ($this->guest->isGuestAccount($user)) {
            return $this->resolveGuest();
        }

        $login = trim((string) ($user->cafca_login ?? ''));
        if ($login === '') {
            throw new CafcaSignatureException('no_match');
        }

        $active = BertelsMirrorCafcaUser::query()->where('fl_active', true)->where('login', $login)->count();
        if ($active === 0) {
            throw new CafcaSignatureException('no_match');
        }
        if ($active > 1) {
            throw new CafcaSignatureException('ambiguous');
        }
        if (mb_strlen($login) > self::MAX_LOGIN) {
            throw new CafcaSignatureException('too_long');
        }

        return $login;
    }

    /** @throws CafcaSignatureException */
    private function resolveGuest(): string
    {
        $id = $this->guest->selectedId();
        $refusal = $this->guest->refusalFor($id);
        if ($refusal !== null) {
            throw new CafcaSignatureException($refusal);
        }

        return trim((string) BertelsMirrorCafcaUser::query()->findOrFail($id)->login);
    }
}
