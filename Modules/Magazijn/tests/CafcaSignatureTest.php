<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Core\Models\User;
use Modules\Magazijn\Exceptions\CafcaSignatureException;
use Modules\Magazijn\Services\CafcaSignature;
use Tests\TestCase;

/** KNX-85 S4, S6.3: the CAFCA login of the signed-in user, by e-mail, `login` only. */
class CafcaSignatureTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;
    use WritesToFakeCafca;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        Cache::flush();
    }

    private function login(string $email): string
    {
        return app(CafcaSignature::class)->resolve(User::query()->firstWhere('email', $email) ?? $this->officeUser(['email' => $email]));
    }

    private function reason(string $email): string
    {
        try {
            $this->login($email);
        } catch (CafcaSignatureException $e) {
            return $e->reason;
        }
        $this->fail('Expected a refusal for '.$email);
    }

    public function test_the_login_is_found_by_e_mail_ignoring_case(): void
    {
        $this->assertSame('HG', $this->login('LIEN@bertels.test'));
        $this->assertSame('JP', $this->login('jan.peeters@bertels.test'));
        $this->assertSame('HG', $this->login(' lien@bertels.test '));
    }

    public function test_no_match_inactive_blank_ambiguous_and_too_long_logins_are_refused(): void
    {
        $this->assertSame('no_match', $this->reason('nobody@bertels.test'));
        $this->assertSame('no_match', $this->reason('old@bertels.test'), 'fl_active = 0');
        $this->assertSame('no_match', $this->reason('blank@bertels.test'));
        $this->assertSame('ambiguous', $this->reason('dup@bertels.test'));
        $this->assertSame('too_long', $this->reason('long@bertels.test'));
    }

    public function test_only_the_login_column_is_ever_selected(): void
    {
        $seen = $this->cafcaStatements(fn () => $this->login('lien@bertels.test'));

        $this->assertSame(['select login from cafca_user where lower(email) = ? and fl_active = 1'], $seen);
        $this->assertStringNotContainsStringIgnoringCase('password', implode(' ', $seen));
    }

    public function test_a_found_login_is_cached_briefly_and_a_refusal_is_not(): void
    {
        $this->assertSame('HG', $this->login('lien@bertels.test'));
        $this->cafca()->table('cafca_user')->where('login', 'HG')->update(['fl_active' => 0]);
        $this->assertSame([], $this->cafcaStatements(fn () => $this->assertSame('HG', $this->login('lien@bertels.test'))));

        $this->assertSame('no_match', $this->reason('old@bertels.test'));
        $this->cafca()->table('cafca_user')->where('login', 'OLD')->update(['fl_active' => 1]);
        $this->assertSame('OLD', $this->login('old@bertels.test'));
    }

    public function test_the_user_table_name_comes_from_config_and_defaults_to_the_cafcasystem_table(): void
    {
        $this->assertSame('CAFCASYSTEM.CAFCA.[user]', (include base_path('Modules/Magazijn/config/config.php'))['cafca_writeback']['user_table']);

        config(['magazijn.cafca_writeback.user_table' => 'x; drop table stock']);
        $this->expectException(\InvalidArgumentException::class);
        $this->login('lien@bertels.test');
    }
}
