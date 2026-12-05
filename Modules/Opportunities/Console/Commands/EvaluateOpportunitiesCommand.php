<?php

declare(strict_types=1);

namespace Modules\Opportunities\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\Opportunities\Jobs\EvaluateOpportunityJob;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityEvaluation;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Throwable;

/**
 * CLA-727 (T3) — the ONLY trigger that evaluates opportunities. Nothing else in
 * production code dispatches EvaluateOpportunityJob, so ingested notices never
 * got a tier. It is manual and never scheduled.
 *
 * Two guards make a manual run safe:
 *  - `--limit` is mandatory (1..500): each evaluation is a Gemini call, so the
 *    ceiling is a cost control, not a convenience.
 *  - CLAUDE.md rule 16: Gemini is only called through a Vertex AI endpoint in an
 *    EU region. The endpoint is read from `services.gemini.url` (the single
 *    source of truth) and the command refuses to run against anything else, so
 *    an environment still on us-central1 cannot silently violate EU residency.
 *
 * "Already evaluated" (the `--only-pending` default): an opportunity is
 * pending unless at least one OpportunityEvaluation exists for its LATEST
 * notice (same ordering the job uses: observed_at desc, id desc). A newer
 * notice revision without an evaluation makes it pending again. `--force`
 * skips that check. The limit counts evaluations attempted, not skipped rows.
 */
class EvaluateOpportunitiesCommand extends Command
{
    private const MAX_LIMIT = 500;

    protected $signature = 'opportunities:evaluate
        {--source= : Source namespace to evaluate (required), e.g. bosa or ted}
        {--limit= : Maximum opportunities to evaluate this run, 1-500 (required; each one calls Gemini)}
        {--only-pending : Skip opportunities already evaluated for their latest notice (default behaviour)}
        {--force : Re-evaluate even if the latest notice already has an evaluation}';

    protected $description = 'Manually evaluate the opportunities of one source (bounded, EU Vertex AI only).';

    public function handle(): int
    {
        $namespace = strtolower(trim((string) $this->option('source')));

        if ($namespace === '') {
            $this->error('Option --source is required (e.g. --source=bosa).');

            return self::FAILURE;
        }

        $limit = $this->resolveLimit();

        if ($limit === null) {
            return self::FAILURE;
        }

        $source = OpportunitySource::query()->where('namespace', $namespace)->first();

        if ($source === null) {
            $this->error('Unknown source ['.$namespace.']: no opportunities source has that namespace.');

            return self::FAILURE;
        }

        if (! $this->geminiEndpointIsEu()) {
            $this->error(
                'Refusing to evaluate: services.gemini.url must be an https://europe-west1-aiplatform.googleapis.com endpoint '
                .'(CLAUDE.md rule 16, EU data residency). Fix GEMINI_API_URL and retry; nothing was dispatched.'
            );

            return self::FAILURE;
        }

        $force = (bool) $this->option('force');
        $evaluated = 0;
        $skipped = 0;
        $failed = 0;

        $ids = Opportunity::query()
            ->where('opportunity_source_id', $source->id)
            ->orderByDesc('id')
            ->pluck('id');

        foreach ($ids as $opportunityId) {
            if ($evaluated + $failed >= $limit) {
                break;
            }

            $latest = OpportunityNotice::query()
                ->where('opportunity_id', $opportunityId)
                ->orderByDesc('observed_at')
                ->orderByDesc('id')
                ->first(['id']);

            if ($latest === null
                || (! $force && OpportunityEvaluation::query()->where('opportunity_notice_id', $latest->id)->exists())) {
                $skipped++;

                continue;
            }

            try {
                dispatch_sync(new EvaluateOpportunityJob((int) $opportunityId));
                $evaluated++;
            } catch (Throwable $exception) {
                $failed++;

                // Safe fields only: the exception message may carry upstream bodies.
                Log::warning('Opportunities: evaluation failed, continuing with the rest of the batch.', [
                    'opportunity_id' => (int) $opportunityId,
                    'exception' => $exception::class,
                ]);
            }
        }

        $this->info("Evaluation of [{$namespace}] finished — evaluated: {$evaluated}, skipped: {$skipped}, failed: {$failed}");

        // A failure must be visible to whoever ran the command, not only in the
        // log: the batch still completes, but the exit code reports it.
        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function resolveLimit(): ?int
    {
        $limit = $this->option('limit');

        if ($limit === null || $limit === '') {
            $this->error('Option --limit is required: the maximum opportunities to evaluate (1-'.self::MAX_LIMIT.'); each one is a Gemini call.');

            return null;
        }

        $raw = is_scalar($limit) ? (string) $limit : '';

        if (preg_match('/^\d+$/', $raw) !== 1 || (int) $raw < 1 || (int) $raw > self::MAX_LIMIT) {
            $this->error('Option --limit must be a positive integer between 1 and '.self::MAX_LIMIT.', got ['.$raw.'].');

            return null;
        }

        return (int) $raw;
    }

    private function geminiEndpointIsEu(): bool
    {
        $url = config('services.gemini.url');

        if (! is_string($url) || $url === '') {
            return false;
        }

        $parts = parse_url($url);

        // Rule 16 names europe-west1 explicitly: other europe-* regions
        // (London, Zurich, ...) are not EU residency. HTTPS only, no
        // credentials in the URL, no custom port.
        return is_array($parts)
            && ($parts['scheme'] ?? null) === 'https'
            && ($parts['host'] ?? null) === 'europe-west1-aiplatform.googleapis.com'
            && ! isset($parts['user'])
            && ! isset($parts['pass'])
            && ! isset($parts['port']);
    }
}
