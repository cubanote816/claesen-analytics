<?php

declare(strict_types=1);

namespace Modules\Opportunities\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Modules\Opportunities\Enums\DigestDeliveryStatus;
use Modules\Opportunities\Mail\WeeklyPipelineDigestMail;
use Modules\Opportunities\Models\DigestRecipient;
use Modules\Opportunities\Models\OpportunityDigestDelivery;
use Modules\Opportunities\Support\QualifiedPipelineDigest;
use RuntimeException;
use Throwable;

/**
 * Sends the weekly "qualified pipeline" digest to every active, confirmed
 * DigestRecipient. Dispatchable but NOT registered on the scheduler by
 * this change (see openspec/changes/opportunities-weekly-digest/proposal.md
 * non-goals) -- a manual `php artisan opportunities:send-weekly-digest` or
 * a future explicit scheduler change is required to actually run it.
 */
class SendWeeklyPipelineDigestCommand extends Command
{
    protected $signature = 'opportunities:send-weekly-digest {--date= : Override "today" for deterministic period calculation}';

    protected $description = 'Send the weekly qualified-pipeline digest to active, confirmed recipients.';

    public function handle(QualifiedPipelineDigest $digest): int
    {
        $reference = $this->option('date') ? Carbon::parse($this->option('date')) : now();
        $periodKey = $reference->copy()->startOfWeek(Carbon::MONDAY)->toDateString();

        $recipients = DigestRecipient::where('is_active', true)
            ->whereNotNull('confirmed_at')
            ->get();

        if ($recipients->isEmpty()) {
            $this->info('No active, confirmed digest recipients. Nothing sent.');

            return self::SUCCESS;
        }

        $items = $digest->build();
        $opportunityIds = collect($items)->pluck('opportunity.id')->all();

        foreach ($recipients as $recipient) {
            if ($this->alreadyDelivered($recipient, $periodKey)) {
                continue;
            }

            $this->attempt($recipient, $periodKey, $items, $opportunityIds);
        }

        return self::SUCCESS;
    }

    private function alreadyDelivered(DigestRecipient $recipient, string $periodKey): bool
    {
        return OpportunityDigestDelivery::where('digest_recipient_id', $recipient->id)
            ->where('period_key', $periodKey)
            ->where('status', DigestDeliveryStatus::Sent)
            ->exists();
    }

    private function attempt(DigestRecipient $recipient, string $periodKey, array $items, array $opportunityIds): void
    {
        try {
            Mail::to($this->resolveAddress($recipient))->send(new WeeklyPipelineDigestMail($items));

            OpportunityDigestDelivery::create([
                'digest_recipient_id' => $recipient->id,
                'period_key' => $periodKey,
                'status' => DigestDeliveryStatus::Sent,
                'opportunity_ids' => $opportunityIds,
                'attempted_at' => now(),
            ]);
        } catch (Throwable $exception) {
            OpportunityDigestDelivery::create([
                'digest_recipient_id' => $recipient->id,
                'period_key' => $periodKey,
                'status' => DigestDeliveryStatus::Failed,
                'opportunity_ids' => $opportunityIds,
                'error_message' => $exception::class.': '.$exception->getMessage(),
                'attempted_at' => now(),
            ]);
        }
    }

    private function resolveAddress(DigestRecipient $recipient): string
    {
        return $recipient->delivery_email
            ?? $recipient->user?->email
            ?? throw new RuntimeException("DigestRecipient {$recipient->id} has neither delivery_email nor a linked user.");
    }
}
