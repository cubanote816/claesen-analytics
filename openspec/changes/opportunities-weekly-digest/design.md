# CLA-419 — Design: Weekly digest (qualified pipeline)

## Context

`DigestRecipient` (CLA-410) has existed since the foundation, encrypted,
tested, and empty. `Opportunity::latestEvaluation()`/`latestNotice()`
(CLA-418) already resolve the current state of an opportunity. Nothing
queries "which opportunities are worth a human's attention this week" or
sends anything to `DigestRecipient` rows. This change adds both.

## Architecture

```
SendWeeklyPipelineDigestCommand ("opportunities:send-weekly-digest")
                │
                ▼
   DigestRecipient::where('is_active', true)
                 ->whereNotNull('confirmed_at')->get()
                │  (empty ⇒ command exits, zero sends)
                ▼
   for each recipient:
     already has a `sent` OpportunityDigestDelivery
     for this period_key? ───yes──▶ skip (idempotent)
                │ no
                ▼
     QualifiedPipelineDigest::build()  (queries Opportunity/latestEvaluation/
                                         latestNotice/pursuitDecisions/
                                         commercialOutcomes)
                │
                ▼
     Mail::to($recipient resolved address)->send(new WeeklyPipelineDigestMail($items))
                │
        success │ failure
                ▼        ▼
   OpportunityDigestDelivery::create(['status' => Sent|Failed, ...])
```

## Schema

### `..._create_opportunities_digest_deliveries_table.php`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint | |
| `digest_recipient_id` | FK → `opportunities_digest_recipients` | `restrictOnDelete()` — delivery history must survive a recipient row's own lifecycle changes |
| `period_key` | `DATE` | the digest's Monday date, e.g. `2026-09-22` |
| `status` | `VARCHAR(16)` | CHECK `IN ('sent', 'failed')` |
| `opportunity_ids` | `JSON` | snapshot of included opportunity ids, for audit |
| `error_message` | `VARCHAR(2000)` nullable | exception message/class only — never a recipient field |
| `attempted_at` | `DATETIME` | |
| `created_at` | `DATETIME` | `UPDATED_AT = null`, append-only |

No unique constraint on `(digest_recipient_id, period_key)` — see
Tradeoffs. Index on `(digest_recipient_id, period_key)` for the idempotency
lookup.

## Code layout (all under `Modules/Opportunities`)

```
Enums/
  DigestDeliveryStatus.php          (new: Sent, Failed)
Models/
  OpportunityDigestDelivery.php     (new: append-only, belongsTo DigestRecipient)
Support/
  QualifiedPipelineDigest.php       (new: content builder)
Mail/
  WeeklyPipelineDigestMail.php      (new)
Console/
  Commands/
    SendWeeklyPipelineDigestCommand.php  (new)
resources/
  views/
    emails/
      weekly-digest.blade.php       (new)
database/
  migrations/
    2026_09_18_XXXXXX_create_opportunities_digest_deliveries_table.php
  seeders/
    OpportunityDigestRecipientSeeder.php  (new, not automatic)
tests/Feature/
  OpportunityDigestRecipientSeederTest.php
  QualifiedPipelineDigestTest.php
  OpportunityDigestDeliveryTest.php
  SendWeeklyPipelineDigestCommandTest.php
```

## `OpportunityDigestRecipientSeeder`

```php
public function run(): void
{
    $email = 'orelvys.cuellar@claesen-verlichting.be';
    $user = User::where('email', $email)->first();

    DigestRecipient::updateOrCreate(
        $user ? ['user_id' => $user->id] : ['delivery_email' => $email],
        [
            'display_name' => $user?->name,
            'delivery_email' => $user ? null : $email,
            'is_active' => true,
            'confirmed_at' => now(),
            'confirmed_by_user_id' => $user?->id,
        ],
    );
}
```

`updateOrCreate`'s match clause on an **encrypted** column
(`delivery_email`) only works because Eloquent's encrypted cast decrypts on
read and the query builder compares the plain value against the decrypted
in-memory attribute only when using `firstOrNew`/model-level matching, not
a raw `WHERE`. To keep this correct and simple, the seeder prefers matching
by `user_id` (never encrypted) whenever a `User` row exists for that email;
the `delivery_email` branch is the fallback and is idempotent by
`updateOrCreate`'s Eloquent-level (not SQL-level) match, verified by a
seeder test that runs it twice and asserts exactly one row.

## `QualifiedPipelineDigest`

```php
final class QualifiedPipelineDigest
{
    /** @return list<array{opportunity: Opportunity, evaluation: OpportunityEvaluation, notice: OpportunityNotice}> */
    public function build(): array
    {
        return Opportunity::query()
            ->whereHas('latestEvaluation', fn ($q) => $q->where('tier', EvaluationTier::Scored))
            ->whereHas('latestNotice', fn ($q) => $q
                ->whereNotIn('normalized_status', [OpportunityStatus::Cancelled, OpportunityStatus::Complete])
                ->where(fn ($q2) => $q2->whereNull('submission_deadline_at')->orWhere('submission_deadline_at', '>=', now())))
            ->whereDoesntHave('commercialOutcomes', fn ($q) => $q->whereIn('state', [CommercialOutcomeState::Won, CommercialOutcomeState::Lost]))
            ->whereDoesntHave('pursuitDecisions', fn ($q) => $q->where('state', PursuitState::NoBid))
            ->with(['latestNotice.buyer', 'latestEvaluation'])
            ->get()
            ->map(fn (Opportunity $opportunity) => [
                'opportunity' => $opportunity,
                'evaluation' => $opportunity->latestEvaluation,
                'notice' => $opportunity->latestNotice,
            ])
            ->all();
    }
}
```

Per-item fields the Blade view renders: `notice.title`/`description`,
`notice.buyer.display_name`, `notice.country_code`, `notice.submission_deadline_at`,
`notice.value_amount`/`value_currency` (labelled "Contract value", never
"profit"/"margin"), `evaluation.fit_score`, `evaluation.flags` (risk
signals), `evaluation.evidence_coverage`/`ai_status` (pending-data
disclosure). No new query logic duplicates `OpportunityLatestState` — this
is a distinct, list-oriented read model (many opportunities), not the
single-opportunity "latest + timeline" shape WU2 of CLA-418 built.

## `SendWeeklyPipelineDigestCommand`

```php
protected $signature = 'opportunities:send-weekly-digest {--date=}';

public function handle(QualifiedPipelineDigest $digest): int
{
    $periodKey = $this->option('date')
        ? Carbon::parse($this->option('date'))->startOfWeek(Carbon::MONDAY)->toDateString()
        : now()->startOfWeek(Carbon::MONDAY)->toDateString();

    $recipients = DigestRecipient::where('is_active', true)->whereNotNull('confirmed_at')->get();

    if ($recipients->isEmpty()) {
        $this->info('No active, confirmed digest recipients. Nothing sent.');
        return self::SUCCESS;
    }

    $items = $digest->build();

    foreach ($recipients as $recipient) {
        if (OpportunityDigestDelivery::where('digest_recipient_id', $recipient->id)
            ->where('period_key', $periodKey)
            ->where('status', DigestDeliveryStatus::Sent)
            ->exists()) {
            continue; // already delivered this period -- idempotent
        }

        try {
            Mail::to($recipient->delivery_email ?? $recipient->user->email)
                ->send(new WeeklyPipelineDigestMail($items));

            OpportunityDigestDelivery::create([
                'digest_recipient_id' => $recipient->id,
                'period_key' => $periodKey,
                'status' => DigestDeliveryStatus::Sent,
                'opportunity_ids' => collect($items)->pluck('opportunity.id')->all(),
                'attempted_at' => now(),
            ]);
        } catch (Throwable $exception) {
            OpportunityDigestDelivery::create([
                'digest_recipient_id' => $recipient->id,
                'period_key' => $periodKey,
                'status' => DigestDeliveryStatus::Failed,
                'opportunity_ids' => collect($items)->pluck('opportunity.id')->all(),
                'error_message' => $exception::class.': '.$exception->getMessage(),
                'attempted_at' => now(),
            ]);
        }
    }

    return self::SUCCESS;
}
```

Registered in `OpportunitiesServiceProvider::boot()` via
`$this->commands([SendWeeklyPipelineDigestCommand::class]);` — **not** added
to any `Schedule::` call anywhere, matching the ticket's explicit "sin
scheduler activado" acceptance requirement.

## Testing

- **`OpportunityDigestRecipientSeederTest`**: running the seeder twice
  produces exactly one `DigestRecipient` row, active and confirmed, for the
  confirmed email; `db:seed` (the root command) still creates zero rows
  (this seeder is never auto-registered) — extends the existing
  `MigrationOwnershipTest::test_seeding_the_application_creates_zero_digest_recipients`
  invariant by *not* touching it, proving the seeder is genuinely opt-in.
- **`QualifiedPipelineDigestTest`**: fixed-case table — an opportunity with
  no evaluation is excluded; `tier = NeedsReview`/`Incomplete`/`Eliminated`/
  `Deprioritized` excluded, only `Scored` included; a cancelled/complete
  notice excluded; a passed deadline excluded, a null deadline included; an
  existing Won/Lost outcome excludes it; an existing No-Bid decision
  excludes it; a Bid decision or no decision at all does not exclude it.
- **`OpportunityDigestDeliveryTest`**: append-only guard (update/delete
  throw `LogicException`); CHECK rejects an unknown `status` value.
- **`SendWeeklyPipelineDigestCommandTest`**: `Mail::fake()` throughout, no
  real transport ever exercised.
  - Zero recipients ⇒ `Mail::assertNothingSent()`, zero delivery rows.
  - One active+confirmed recipient ⇒ exactly one `WeeklyPipelineDigestMail`
    sent, one `sent` delivery row with the correct `period_key` and
    `opportunity_ids` snapshot.
  - An inactive or unconfirmed recipient is never mailed.
  - Running the command twice for the same `--date` sends only once per
    recipient (idempotency) — second run adds zero new mail, zero new
    `sent` rows (the existing one is untouched, append-only).
  - A recipient with a prior `failed` delivery for the same period is
    still attempted again (retry allowed) — asserts two delivery rows,
    `failed` then `sent`.
  - Forcing a `Mail` exception records a `failed` row whose `error_message`
    contains only the exception class/message string — asserted to **not**
    contain the recipient's plaintext `delivery_email`/`display_name`.
  - Content assertions: an opportunity meeting all qualification criteria
    appears in the rendered mail; one that doesn't (e.g. `NeedsReview`
    tier) does not; the rendered value figure is never adjacent to the
    words "beneficio"/"profit"/"margin" (asserted via `assertDontSeeText`
    or equivalent on the rendered Mailable).
- **`ModuleInertnessTest`**: `Mail/`+`Console/Commands/` removed from the
  forbidden operational-directories list (with a comment recording this as
  the third/fourth deliberate narrowing after `Jobs/` and `Filament/`);
  `test_opportunities_registers_no_scheduled_tasks` stays green unmodified
  (the command is registered but never scheduled).

## Tradeoffs

| Decision | Alternative | Why chosen |
|---|---|---|
| No DB unique constraint on `(recipient, period)` | Unique index forcing one row per period | Retry history (failed → failed → sent) must stay append-only and fully visible; an application-level idempotency check achieves the same delivery guarantee |
| Synchronous `Mail::to()->send()` | `ShouldQueue` Mailable | Matches `WatchdogRiskReportMail`'s existing precedent; no queue-failure-handling surface to design for one recipient today |
| Plain `Mail::mailer(default)` | Route through `Modules\Mailing`'s `microsoft-graph` transport directly | The default mailer is already configured for transactional/internal mail (same as Watchdog); reaching into `Modules/Mailing`'s transport without its campaign contract would blur module boundaries for no benefit yet |
| New `Support/QualifiedPipelineDigest` read model | Extending `OpportunityLatestState` | That class answers "what's the state of *one* opportunity"; this answers "*which* opportunities qualify" — different shape, different cardinality, would muddy a class that's already tested and shipped |
| Recipient seeding via `user_id` match when possible | Always seed by `delivery_email` | Keeps `confirmed_by_user_id`/role-based checks meaningful later; avoids a second encrypted row if the same person is later given a UI to self-manage |

## Rollout and rollback

No push, PR, deploy, scheduler registration, or Linear transition without
explicit GO. Each Work Unit (`tasks.md`) independently revertible.

## Acceptance traceability

| Requirement | Mechanism |
|---|---|
| D1 (only active+confirmed recipients; empty ⇒ zero sends) | Command's recipient query + early return |
| D2 (never a real network call in tests) | `Mail::fake()` in every command test |
| D3 (idempotent per recipient+period) | `sent`-row existence check before send |
| D4 (excludes non-qualified opportunities) | `QualifiedPipelineDigest` query, `QualifiedPipelineDigestTest` |
| D5 (value never presented as profit) | Blade view labelling, content assertion in command test |
| D6 (every attempt recorded, no PII leak) | `OpportunityDigestDelivery` create on both branches, error-message assertion |
| D7 (recipients deactivate independently) | `is_active` per row, no cross-recipient effect |
| D8 (dispatchable, not scheduled) | Command registered in provider only, `ModuleInertnessTest` scheduled-tasks test unchanged |
