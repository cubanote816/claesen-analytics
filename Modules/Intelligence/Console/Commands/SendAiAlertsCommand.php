<?php

declare(strict_types=1);

namespace Modules\Intelligence\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Modules\Core\Models\User;
use Modules\Intelligence\Models\AiAlertDelivery;
use Modules\Intelligence\Notifications\AiAlertsNotification;
use Modules\Intelligence\Services\AiAlertService;

/**
 * CLA-746 (F5): daily alert to the active super_admin users when AI money or
 * credentials need attention. Each alert is sent once per provider, kind and period.
 *
 * Deliveries are recorded in one transaction BEFORE notifying: a failing mail never
 * causes a resend storm on the next run (at-most-once; the failure is logged by
 * exception class only and the command exits with failure).
 */
class SendAiAlertsCommand extends Command
{
    protected $signature = 'intelligence:ai-alerts
                            {--dry-run : List the alerts without sending or recording anything}';

    protected $description = 'Alert active super_admin users about AI budget, expiring credit and failing credentials';

    public function handle(AiAlertService $service): int
    {
        $alerts = $service->detect();

        foreach ($alerts as $alert) {
            $this->line("{$alert['provider']} {$alert['kind']} {$alert['period_key']}");
        }

        if ($alerts === []) {
            $this->line('0 alerts sent to 0 recipients');

            return self::SUCCESS;
        }

        $recipients = User::query()->where('is_active', true)->role('super_admin')->get();

        if ($recipients->isEmpty()) {
            $this->warn('No active super_admin recipients; nothing sent.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->line('Dry run: '.count($alerts)." alerts would be sent to {$recipients->count()} recipients");

            return self::SUCCESS;
        }

        // Rows first; only alerts this run inserted are sent (the unique key settles any race).
        $fresh = DB::transaction(function () use ($alerts): array {
            return array_values(array_filter($alerts, function (array $alert): bool {
                return AiAlertDelivery::query()->firstOrCreate(
                    ['provider' => $alert['provider'], 'kind' => $alert['kind'], 'period_key' => $alert['period_key']],
                    ['sent_at' => now()],
                )->wasRecentlyCreated;
            }));
        });

        if ($fresh === []) {
            $this->line('0 alerts sent to 0 recipients');

            return self::SUCCESS;
        }

        try {
            Notification::send($recipients, new AiAlertsNotification($fresh));
        } catch (\Throwable $e) {
            Log::error('intelligence:ai-alerts: notification failed.', ['exception' => $e::class]);
            $this->error('The alerts were recorded but could not be sent.');

            return self::FAILURE;
        }

        $this->line(count($fresh)." alerts sent to {$recipients->count()} recipients");

        return self::SUCCESS;
    }
}
