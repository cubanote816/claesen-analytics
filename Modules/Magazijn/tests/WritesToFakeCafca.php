<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\BertelsCafca\Models\BertelsMirrorCafcaUser;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Services\StockCounter;
use Modules\Magazijn\Support\MagazijnAccess;
use Spatie\Permission\Models\Permission;

/** KNX-85: helpers to count, switch the write-back on and look at the fake CAFCA behind it. Never the real one. */
trait WritesToFakeCafca
{
    public const TZ = 'Europe/Brussels';

    protected function switchOn(): void
    {
        config(['magazijn.cafca_writeback.enabled' => true]);
    }

    /** KNX-86: the mirror of CAFCASYSTEM.CAFCA.[user] that the signature reads (HG, OLD, two DUP and JP; logins are ≤ 15 like users.cafca_login). */
    protected function mirrorCafcaUsers(): void
    {
        $rows = [
            [1, 'Lien Smet', 'HG', 'lien@bertels.test', true], [2, 'Old User', 'OLD', 'old@bertels.test', false],
            [3, 'Dup A', 'DUP', null, true], [4, 'Dup B', 'DUP', null, true],
            [6, 'Jan Peeters', 'JP', 'jan.peeters@bertels.test', true],
        ];
        foreach ($rows as [$id, $name, $login, $email, $active]) {
            BertelsMirrorCafcaUser::updateOrCreate(['id' => $id], ['name' => $name, 'login' => $login, 'email' => $email, 'fl_active' => $active]);
        }
    }

    /** A Bertels user with the write permission, linked to CAFCA login HG (KNX-86: `users.cafca_login`; pass cafca_login => null for none). */
    protected function writer(array $attributes = []): User
    {
        $this->mirrorCafcaUsers();
        $user = $this->officeUser($attributes + ['email' => 'lien@bertels.test', 'name' => 'Lien Smet', 'cafca_login' => 'HG']);
        $user->givePermissionTo(Permission::findOrCreate(MagazijnAccess::WRITE_CAFCA, 'web'));

        return $user->fresh();
    }

    /** The fake CAFCA, read without any guard (assertions only). */
    protected function cafca(): Connection
    {
        return DB::connection('fake_cafca');
    }

    protected function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, self::TZ));
    }

    protected function counted(string $reference, string $quantity, User $by): Product
    {
        $product = $this->product($reference);
        app(StockCounter::class)->record($product, $by, $quantity, $product->stock?->version ?? 0, (string) Str::uuid());

        return $product->fresh(['stock']);
    }

    /** Every table of the fake CAFCA, to prove that nothing changed. @return array<string, list<array<string, mixed>>> */
    protected function snapshot(): array
    {
        $out = [];
        foreach (['stock', 'vendor', 'location', 'stock_location', 'stock_history', 'cafca_user'] as $table) {
            $out[$table] = $this->cafca()->table($table)->get()->map(fn ($row) => (array) $row)->all();
        }

        return $out;
    }

    /** Every statement that reached any CAFCA connection while $work runs. @return list<string> */
    protected function cafcaStatements(callable $work): array
    {
        $seen = [];
        DB::listen(function ($query) use (&$seen) {
            if (in_array($query->connectionName, ['magazijn_cafca', 'magazijn_cafca_write', 'fake_cafca'], true)) {
                $seen[] = $query->sql;
            }
        });
        $work();

        return $seen;
    }

    protected function writeConnectionWasCreated(): bool
    {
        return array_key_exists('magazijn_cafca_write', DB::getConnections());
    }
}
