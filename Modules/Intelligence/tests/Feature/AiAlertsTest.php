<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Modules\Core\Models\User;
use Modules\Intelligence\Filament\Pages\AiUsageCostsPage;
use Modules\Intelligence\Models\AiAlertDelivery;
use Modules\Intelligence\Models\AiCreditTopup;
use Modules\Intelligence\Models\AiProviderBudget;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\Notifications\AiAlertsNotification;
use Modules\Intelligence\Services\AiAlertService;

/**
 * CLA-746 (F5): the daily AI alert. Clock fixed at 2026-11-27 12:00, 1 EUR = 2 USD.
 */
final class AiAlertsTest extends AiUsageCostsTestCase
{
    private function budget(string $provider = 'gemini', string $eur = '100.00'): void
    {
        AiProviderBudget::query()->create(['provider' => $provider, 'monthly_amount' => $eur, 'currency' => 'EUR', 'effective_from' => '2026-01-01']);
    }

    private function topup(string $provider = 'anthropic', string $eur = '100.00', string $purchased = '2026-11-01', ?string $expires = null): AiCreditTopup
    {
        return AiCreditTopup::query()->create(['provider' => $provider, 'amount' => $eur, 'currency' => 'EUR', 'purchased_at' => $purchased, 'expires_at' => $expires]);
    }

    private function failure(string $provider, string $error, string $when = '2026-11-27 09:00:00'): void
    {
        $this->usage($provider, null, $when, status: 'error')->forceFill(['error' => $error])->save();
    }

    /** @return list<string> "provider kind period_key" */
    private function detected(): array
    {
        return array_map(fn (array $a): string => "{$a['provider']} {$a['kind']} {$a['period_key']}", app(AiAlertService::class)->detect());
    }

    // --- detection ------------------------------------------------------------------------

    public function test_postpaid_thresholds_are_exact(): void
    {
        $this->budget();
        $this->usage('gemini', '159.980000'); // 79.99 EUR

        $this->assertSame([], $this->detected());

        $this->usage('gemini', '0.020000'); // 80.00 EUR
        $this->assertSame(['gemini budget_80 2026-11'], $this->detected());

        $this->usage('gemini', '40.000000'); // 100.00 EUR: only the 100% alert
        $this->assertSame(['gemini budget_100 2026-11'], $this->detected());
    }

    public function test_alert_params_carry_eur_amounts_and_percent(): void
    {
        $this->budget();
        $this->usage('gemini', '192.000000'); // 96.00 EUR

        $alert = app(AiAlertService::class)->detect()[0];

        $this->assertSame('96.00', $alert['params']['spend_eur']);
        $this->assertSame('100.00', $alert['params']['budget_eur']);
        $this->assertSame(96, (int) $alert['params']['percent']);
    }

    public function test_prepaid_uses_spend_since_earliest_topup_and_rearms_after_a_new_topup(): void
    {
        $first = $this->topup();
        $this->usage('anthropic', '10.000000', '2026-10-15 09:00:00'); // before the top-up: not counted
        $this->usage('anthropic', '192.000000'); // 96 EUR

        $this->assertSame(["anthropic budget_80 {$first->id}:100.00"], $this->detected());

        AiAlertDelivery::query()->create(['provider' => 'anthropic', 'kind' => 'budget_80', 'period_key' => "{$first->id}:100.00", 'sent_at' => now()]);
        $this->assertSame([], $this->detected());

        $this->topup('anthropic', '10.00', '2026-11-20'); // credit 110: 87%, new key
        $this->assertSame(["anthropic budget_80 {$first->id}:110.00"], $this->detected());
    }

    public function test_credit_expiring_within_30_days_only(): void
    {
        $in30 = $this->topup('anthropic', '100.00', '2026-11-01', '2026-12-27');
        $this->topup('openai', '100.00', '2026-11-01', '2026-12-28');

        $this->assertSame(["anthropic credit_expiring {$in30->id}"], $this->detected());
        $this->assertSame(30, (int) app(AiAlertService::class)->detect()[0]['params']['days']);
    }

    public function test_insufficient_credit_and_credentials_only_count_the_last_24_hours(): void
    {
        $this->failure('anthropic', 'RuntimeException: insufficient_credit', '2026-11-26 11:59:00'); // 24h01 ago
        $this->failure('gemini', 'GeminiProviderException: missing_token', '2026-11-26 11:59:00');
        $this->assertSame([], $this->detected());

        $this->failure('anthropic', 'RuntimeException: insufficient_credit', '2026-11-26 12:30:00');
        $this->failure('openai', 'insufficient_credit', '2026-11-27 08:00:00');
        $this->failure('gemini', 'GeminiProviderException: missing_token', '2026-11-26 12:30:00');
        $this->failure('gemini', 'missing_endpoint', '2026-11-27 08:00:00');
        $this->failure('gemini', 'http_500', '2026-11-27 08:00:00');

        $this->assertEqualsCanonicalizing([
            'anthropic insufficient_credit 2026-11-27',
            'openai insufficient_credit 2026-11-27',
            'gemini credentials_failing 2026-11-27',
        ], $this->detected());
    }

    // --- command: dedupe, recipients, delivery ----------------------------------------------

    private function run_(array $options = []): array
    {
        $code = Artisan::call('intelligence:ai-alerts', $options);

        return [$code, Artisan::output()];
    }

    public function test_running_twice_sends_once(): void
    {
        Notification::fake();
        $admin = $this->account('super_admin');
        $this->failure('gemini', 'GeminiProviderException: missing_token');

        [$code, $out] = $this->run_();
        $this->assertSame(0, $code);
        $this->assertSame("gemini credentials_failing 2026-11-27\n1 alerts sent to 1 recipients\n", $out);

        [$code, $out] = $this->run_();
        $this->assertSame(0, $code);
        $this->assertSame("0 alerts sent to 0 recipients\n", $out);

        Notification::assertSentToTimes($admin, AiAlertsNotification::class, 1);
        $this->assertSame(1, AiAlertDelivery::query()->where(['provider' => 'gemini', 'kind' => 'credentials_failing', 'period_key' => '2026-11-27'])->count());
    }

    public function test_only_active_super_admins_receive_bell_and_mail_in_one_combined_notification(): void
    {
        Notification::fake();
        $active = $this->account('super_admin');
        $other = $this->account('super_admin');
        $inactive = $this->account('super_admin', active: false);
        $admin = $this->account('admin');
        $technician = $this->account('technician');
        $this->failure('gemini', 'missing_token');
        $this->failure('anthropic', 'RuntimeException: insufficient_credit');

        [, $out] = $this->run_();

        $this->assertStringContainsString('2 alerts sent to 2 recipients', $out);
        foreach ([$active, $other] as $user) {
            Notification::assertSentToTimes($user, AiAlertsNotification::class, 1);
            Notification::assertSentTo($user, AiAlertsNotification::class, fn ($n, array $channels): bool => $channels === ['database', 'mail']);
        }
        Notification::assertNotSentTo([$inactive, $admin, $technician], AiAlertsNotification::class);
    }

    public function test_mail_and_bell_show_eur_amounts_and_the_page_link_and_no_secrets(): void
    {
        $this->budget();
        $this->usage('gemini', '192.000000'); // 96 EUR
        $this->failure('anthropic', 'LeakyMarkerException: insufficient_credit');
        $user = $this->account('super_admin');
        $notification = new AiAlertsNotification(app(AiAlertService::class)->detect());
        $url = AiUsageCostsPage::getUrl(panel: 'admin');

        $mail = $notification->toMail($user)->render()->toHtml();
        $bell = json_encode($notification->toDatabase($user), JSON_UNESCAPED_SLASHES);

        foreach ([$mail, $bell] as $text) {
            $this->assertStringContainsString('96.00', $text);
            $this->assertStringContainsString('100.00', $text);
            $this->assertStringContainsString('96%', $text);
            $this->assertStringContainsString('insufficient credit', $text);
            $this->assertStringNotContainsString('LeakyMarker', $text);
        }
        $this->assertStringContainsString($url, $mail);
        $this->assertStringContainsString($url, $bell);
    }

    public function test_mail_is_queued_and_translated_per_recipient(): void
    {
        $this->failure('gemini', 'missing_token');
        $user = $this->account('super_admin');
        $user->forceFill(['language' => 'nl'])->save();
        $notification = new AiAlertsNotification(app(AiAlertService::class)->detect());

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertSame('nl', $user->preferredLocale());

        app()->setLocale('nl');
        $nl = $notification->toMail($user)->render()->toHtml();
        app()->setLocale('en');
        $en = $notification->toMail($user)->render()->toHtml();

        $this->assertStringContainsString('Gemini', $nl);
        $this->assertStringContainsString('inloggegevens', $nl);
        $this->assertStringContainsString('credentials', $en);
    }

    public function test_dry_run_sends_and_records_nothing(): void
    {
        Notification::fake();
        $this->account('super_admin');
        $this->failure('gemini', 'missing_token');

        [$code, $out] = $this->run_(['--dry-run' => true]);

        $this->assertSame(0, $code);
        $this->assertSame("gemini credentials_failing 2026-11-27\nDry run: 1 alerts would be sent to 1 recipients\n", $out);
        Notification::assertNotSentTo(User::all(), AiAlertsNotification::class);
        $this->assertSame(0, AiAlertDelivery::query()->count());
    }

    public function test_without_super_admin_it_warns_and_records_nothing(): void
    {
        Notification::fake();
        $this->account('admin');
        $this->account('super_admin', active: false);
        $this->failure('gemini', 'missing_token');

        [$code, $out] = $this->run_();

        $this->assertSame(0, $code);
        $this->assertSame("gemini credentials_failing 2026-11-27\nNo active super_admin recipients; nothing sent.\n", $out);
        Notification::assertNotSentTo(User::all(), AiAlertsNotification::class);
        $this->assertSame(0, AiAlertDelivery::query()->count());
    }

    public function test_a_failing_notify_keeps_the_rows_logs_the_class_only_and_fails(): void
    {
        $this->account('super_admin');
        $this->failure('gemini', 'missing_token');
        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('SECRET-BODY'));
        Log::spy();

        [$code, $out] = $this->run_();

        $this->assertSame(1, $code);
        $this->assertStringNotContainsString('SECRET-BODY', $out);
        $this->assertSame(1, AiAlertDelivery::query()->count());
        Log::shouldHaveReceived('error')->withArgs(fn (string $m, array $ctx = []): bool => $ctx === ['exception' => \RuntimeException::class])->once();
    }

    public function test_alert_is_scheduled_daily_at_0730_brussels_without_overlap(): void
    {
        $events = array_values(array_filter(
            app(Schedule::class)->events(),
            fn ($e): bool => str_contains((string) $e->command, 'intelligence:ai-alerts'),
        ));

        $this->assertCount(1, $events);
        $this->assertSame('30 7 * * *', $events[0]->expression);
        $this->assertSame('Europe/Brussels', (string) $events[0]->timezone);
        $this->assertTrue($events[0]->withoutOverlapping);
    }

    public function test_events_unrelated_to_alerts_do_not_alert(): void
    {
        $this->usage('gemini', '5.000000');
        $this->assertSame(0, AiUsageEvent::query()->where('status', 'error')->count());
        $this->assertSame([], $this->detected());
        Carbon::setTestNow('2026-11-27 12:00:00');
    }
}
