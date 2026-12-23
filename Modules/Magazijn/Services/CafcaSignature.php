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

    /** @throws CafcaSignatureException when the user has no linked, active and usable login */
    public function resolve(Authenticatable $user): string
    {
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
}
