<?php

declare(strict_types=1);

namespace Modules\Safety\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\User;
use Modules\Safety\Jobs\GenerateSafetyPdfJob;
use Modules\Safety\Models\Inspection;

/**
 * CLA-826: corrects the date (completed_at) of an inspection that was submitted later than it
 * was carried out. created_at stays the submission moment and bounds the correction: never
 * later than the submission, at most three months before it.
 */
class InspectionDateCorrectionService
{
    public const LOG_NAME = 'safety_inspection_date_correction';

    public const MAX_MONTHS_BACK = 3;

    private const DISPLAY_FORMAT = 'd-m-Y H:i';

    private const STORAGE_FORMAT = 'Y-m-d H:i:s';

    /** Earliest date the inspection may be corrected to. */
    public function earliest(Inspection $inspection): Carbon
    {
        return $inspection->created_at->copy()->subMonthsNoOverflow(self::MAX_MONTHS_BACK);
    }

    /** Latest date the inspection may be corrected to: its submission, and never the future. */
    public function latest(Inspection $inspection): Carbon
    {
        return $inspection->created_at->copy()->min(now());
    }

    /** The validation message for $date, or null when the date is allowed. */
    public function violation(Inspection $inspection, CarbonInterface $date): ?string
    {
        if ($date->greaterThan($this->latest($inspection))) {
            return __('safety::inspections.correct_date.after_submission', [
                'submitted' => $inspection->created_at->format(self::DISPLAY_FORMAT),
            ]);
        }

        $earliest = $this->earliest($inspection);

        if ($date->lessThan($earliest)) {
            return __('safety::inspections.correct_date.too_old', [
                'earliest' => $earliest->format(self::DISPLAY_FORMAT),
            ]);
        }

        return null;
    }

    /**
     * Stores the corrected date, audits who changed it from what to what and why, and queues
     * a new PDF. The report email is not sent again once report_emailed_at is set.
     *
     * @throws ValidationException when the date breaks a rule
     */
    public function correct(Inspection $inspection, CarbonInterface $date, string $reason, User $actor): void
    {
        $violation = $this->violation($inspection, $date);

        if ($violation !== null) {
            throw ValidationException::withMessages(['completed_at' => $violation]);
        }

        $from = $inspection->completed_at?->format(self::STORAGE_FORMAT);
        $to = $date->format(self::STORAGE_FORMAT);

        DB::transaction(function () use ($inspection, $to, $from, $reason, $actor): void {
            $inspection->update(['completed_at' => $to]);

            // spatie v5: the log name goes in activity(), not in log().
            activity(self::LOG_NAME)
                ->causedBy($actor)
                ->performedOn($inspection)
                ->withProperties(['from' => $from, 'to' => $to, 'reason' => $reason])
                ->log('Inspection date corrected');
        });

        GenerateSafetyPdfJob::dispatch($inspection->id, $actor->id);
    }
}
