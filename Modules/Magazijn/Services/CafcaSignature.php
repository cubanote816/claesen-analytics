<?php

namespace Modules\Magazijn\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Modules\Magazijn\Exceptions\CafcaSignatureException;
use Modules\Magazijn\Providers\MagazijnServiceProvider;

/**
 * KNX-85 S4, S6.3: the CAFCA login ("HG") that signs a write, read from the CAFCASYSTEM user table by
 * the e-mail of the signed-in person. Only `login` is selected (the table also has a password
 * column that this code must never ask for), through the SELECT-only connection.
 */
class CafcaSignature
{
    /** nvarchar(15) in CAFCA (`user_crea`, `user_modif`). */
    public const MAX_LOGIN = 15;

    /** @throws CafcaSignatureException when there is no single, usable active login for the e-mail */
    public function resolve(Authenticatable $user): string
    {
        $email = mb_strtolower(trim((string) ($user->email ?? '')));
        if ($email === '') {
            throw new CafcaSignatureException('no_match');
        }

        $key = 'magazijn:cafca-login:'.sha1($email);
        $cached = Cache::get($key);
        if (is_string($cached)) {
            return $cached;
        }

        $login = $this->lookup($email);
        Cache::put($key, $login, (int) config('magazijn.cafca_writeback.signature_cache_seconds', 300));

        return $login;
    }

    private function lookup(string $email): string
    {
        $table = (string) config('magazijn.cafca_writeback.user_table');
        if (! preg_match('/^[A-Za-z0-9_]+(\.[A-Za-z0-9_]+|\.\[[A-Za-z0-9_]+\]|\[[A-Za-z0-9_]+\])*$/', $table)) {
            throw new \InvalidArgumentException('Magazijn: cafca_writeback.user_table is not a valid table name.');
        }

        $rows = MagazijnServiceProvider::readConnection()
            ->select("select login from $table where lower(email) = ? and fl_active = 1", [$email]);

        if (count($rows) > 1) {
            throw new CafcaSignatureException('ambiguous');
        }

        $login = trim((string) ($rows[0]->login ?? ''));
        if ($login === '') {
            throw new CafcaSignatureException('no_match');
        }
        if (mb_strlen($login) > self::MAX_LOGIN) {
            throw new CafcaSignatureException('too_long');
        }

        return $login;
    }
}
