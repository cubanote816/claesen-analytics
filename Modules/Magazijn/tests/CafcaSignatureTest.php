<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\BertelsCafca\Models\BertelsMirrorCafcaUser;
use Modules\Core\Models\User;
use Modules\Magazijn\Exceptions\CafcaSignatureException;
use Modules\Magazijn\Services\CafcaSignature;
use Tests\TestCase;

/** KNX-85 S4, S6.3 + KNX-86 S4: the CAFCA login that signs is the user's linked `cafca_login`, active in the mirror. */
class CafcaSignatureTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;
    use WritesToFakeCafca;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        $this->mirrorCafcaUsers();
    }

    private function login(?string $linked, ?string $email = null): string
    {
        $email ??= uniqid('u', true).'@bertels.test';

        return app(CafcaSignature::class)->resolve($this->officeUser(['email' => $email, 'cafca_login' => $linked]));
    }

    private function reason(?string $linked, ?string $email = null): string
    {
        try {
            $this->login($linked, $email);
        } catch (CafcaSignatureException $e) {
            return $e->reason;
        }
        $this->fail('Expected a refusal for '.var_export($linked, true));
    }

    public function test_the_linked_login_that_is_active_in_the_mirror_signs(): void
    {
        $this->assertSame('HG', $this->login('HG'));
        $this->assertSame('JP', $this->login('JP', 'whatever@bertels.test'));
    }

    public function test_an_e_mail_alone_no_longer_signs(): void
    {
        // lien@bertels.test is HG's e-mail in the mirror and in the fake CAFCASYSTEM table
        $this->assertSame('no_match', $this->reason(null, 'lien@bertels.test'));
        $this->assertSame('no_match', $this->reason('', 'lien2@bertels.test'));
    }

    public function test_inactive_missing_unknown_and_shared_logins_are_refused(): void
    {
        $this->assertSame('no_match', $this->reason('OLD'), 'inactive in the mirror');
        $this->assertSame('no_match', $this->reason('NOPE'), 'not in the mirror');
        BertelsMirrorCafcaUser::query()->where('login', 'HG')->delete();
        $this->assertSame('no_match', $this->reason('HG'), 'mirror row gone');
        $this->assertSame('ambiguous', $this->reason('DUP'));
    }

    public function test_a_login_deactivated_in_the_mirror_stops_signing_at_once(): void
    {
        $user = $this->officeUser(['cafca_login' => 'HG']);
        $this->assertSame('HG', app(CafcaSignature::class)->resolve($user));

        BertelsMirrorCafcaUser::query()->where('login', 'HG')->update(['fl_active' => false]);

        $this->expectException(CafcaSignatureException::class);
        app(CafcaSignature::class)->resolve($user);
    }

    public function test_signing_never_reaches_cafca_or_the_user_table(): void
    {
        $seen = $this->cafcaStatements(fn () => $this->login('HG'));

        $this->assertSame([], $seen, 'the signature is read from the local mirror only');
        $this->assertSame('CAFCASYSTEM.CAFCA.[user]', (include base_path('Modules/Magazijn/config/config.php'))['cafca_writeback']['user_table']);
    }
}
