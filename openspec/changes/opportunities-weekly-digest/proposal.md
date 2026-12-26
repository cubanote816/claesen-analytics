# CLA-419 — Weekly digest: qualified pipeline — OPP-008

## Proposal

Add a Monday-morning email digest listing the "qualified pipeline" —
opportunities whose latest evaluation reached tier `Scored`, are still
open (not expired/cancelled), and have not already been decided
(Won/Lost/No-Bid) — sent to active, confirmed `DigestRecipient` rows only.
The command is dispatchable but **not** registered on the scheduler by
this change, matching the existing connector/job pattern in this module.

## Problem

`OpportunityEvaluation` (CLA-417) computes a tier for every opportunity and
`OpportunityResource` (CLA-418) lets reviewers see and react to it, but
nothing proactively surfaces the qualified pipeline to the one person who
needs it weekly. `DigestRecipient` (CLA-410) has existed since the
foundation with zero rows and no seeder — this ticket is the first to give
it a real consumer.

## Research (verified 2026-09-18)

- `Modules/Performance/Console/Commands/SendWatchdogReportCommand.php`
  (`performance:send-watchdog-report`, scheduled Mondays 08:00 in
  `PerformanceServiceProvider.php:61`) is a real, correctly-scheduled
  weekly report — but it is a CashFlow financial-risk report with a single
  config-driven recipient string (`config('performance.watchdog.report_email')`),
  sent via plain `Mail::to($email)->send(new WatchdogRiskReportMail($report))`.
  It shares only the Monday-morning cadence with this ticket, nothing else:
  different content, different recipient model (string vs. table), no
  shared base class or abstraction. **Decision: build a separate digest,
  do not extend Watchdog** — there is nothing worth extracting, and forcing
  a shared abstraction over two unrelated reports would be the wrong kind
  of reuse.
- `Modules/Mailing`'s `MarketingCampaignInterface` is hard-coupled to
  `Modules\Prospects\Models\Prospect`, an `$unsubscribeUrl`, and campaign
  tracking — built for marketing campaigns, not an internal operational
  report. No existing code in `Modules/Mailing` sends a plain internal
  email through any other path. **Decision: use plain `Mail::to(...)->send(...)`**
  (same transport pattern `WatchdogRiskReportMail` already uses), never
  touching `MarketingCampaignInterface` or campaign tables.
- A stray scheduler entry, `routes/console.php:12`
  (`Schedule::command('analytics:send-watchdog-report')->weeklyOn(1, '08:00')`),
  pointed at a command that does not exist anywhere in the repo — a dead
  entry that would fail silently every Monday at execution time. Removed
  as a declared collateral cleanup (commit `cf91e24`, confirmed with the
  user, unrelated to this ticket's own scope) before this proposal.
- `Modules/Opportunities/Models/DigestRecipient.php` (CLA-410): table
  `opportunities_digest_recipients`, `display_name`/`delivery_email`
  encrypted at rest, `is_active` boolean (default `false`), `confirmed_at`/
  `confirmed_by_user_id` paired guard in `booted()`. `MigrationOwnershipTest`
  confirms `db:seed` creates zero rows today; no seeder exists yet.
- `Opportunity::latestEvaluation(): HasOne` (`->latestOfMany('evaluated_at')`,
  added in CLA-418) is reusable for the qualified-pipeline query; no
  existing scope filters by `tier = Scored` for reporting — new query
  needed.
- No Filament UI exists for `DigestRecipient`, and none is assigned to any
  other ticket (`CLA-415`'s scope is `CommercialPreference` only, confirmed
  in `openspec/changes/opportunities-review-workspace/proposal.md`).
  Confirmed with the user: **out of scope for this ticket** — recipient
  activation stays DB/seeder-only for now; send/error history is a queryable
  table, not a UI.

## Objectives

- Send a weekly (Monday) email listing the qualified pipeline to active,
  confirmed recipients only.
- Never fabricate content: exclude anything not evidenced by a `Scored`
  evaluation, and never present contract value as profit/margin.
- Make every send attempt (success or failure) auditable per recipient,
  without leaking encrypted PII into error records.
- Guarantee idempotency: re-running the command for an already-sent period
  never re-sends to a recipient who already received it.

## Scope

### Recipient seeding (confirmed with the user)

`Modules/Opportunities/database/seeders/OpportunityDigestRecipientSeeder.php`
— idempotent, **not** registered in `DatabaseSeeder`/any automatic path
(same convention as `OpportunityScoringParameterSeeder`/
`OpportunityCapabilityRegistrySeeder`). Seeds exactly one confirmed, active
recipient for `orelvys.cuellar@claesen-verlichting.be` — linked via
`user_id` if a `User` with that email exists, else via `delivery_email`
directly. Never invents a different address; Bert Bertels/Bert Kenis are
**not** seeded (per the ticket's own latest confirmation — future
reviewers, not current recipients).

### Delivery history (new, append-only)

`opportunities_digest_deliveries` table + `OpportunityDigestDelivery`
model: one row per send attempt (`digest_recipient_id`, `period_key` —
the digest's Monday date, `status` — `sent`/`failed`, `opportunity_ids`
snapshot, `error_message` nullable, `attempted_at`). Append-only (a retry
after a failure creates a new row, never edits the failed one). No DB
unique constraint forces one-row-per-period (multiple failed attempts
before a success are valid history); idempotency is an application-level
check (a `sent` row already existing for `(recipient, period)` skips
re-sending).

### Qualified-pipeline content builder

`Modules/Opportunities/Support/QualifiedPipelineDigest.php` — queries
opportunities whose `latestEvaluation.tier = Scored`, whose `latestNotice`
is not `Cancelled`/`Complete` and whose `submission_deadline_at` has not
passed (or is null), and which have no `Won`/`Lost` `CommercialOutcome`
and no `NoBid` `PursuitDecision` yet. Per opportunity: what the work is,
where, source/deadline, why it's interesting (tier/fit_score/evidence),
displacement/profitability risks (from the evaluation's flags/profitability
status), and pending data (`ai_status`/evidence coverage). Contract value
is shown as a plain figure, labelled as contract value — never as profit.

### Mailable, view, and command

`Modules/Opportunities/Mail/WeeklyPipelineDigestMail.php` +
`Modules/Opportunities/resources/views/emails/weekly-digest.blade.php` +
`Modules/Opportunities/Console/Commands/SendWeeklyPipelineDigestCommand.php`
(`opportunities:send-weekly-digest {--date=}`, the option only for
deterministic testing of "which Monday"). The command iterates active,
confirmed recipients, checks idempotency, sends synchronously (same
pattern as `WatchdogRiskReportMail`, no new queue-failure-handling surface
to design), and records one `OpportunityDigestDelivery` row per attempt.
**Not** registered on the scheduler by this change.

### `ModuleInertnessTest` narrowing (third and fourth deliberate exceptions)

`Mail/` and `Console/Commands/` become allowed directories, documented
alongside the existing `Jobs/` (CLA-412) and `Filament/` (CLA-418)
exceptions. Console/Notifications/Policies/Http remain otherwise forbidden;
the command is not scheduled, so `test_opportunities_registers_no_scheduled_tasks`
needs no change.

## Non-goals

- **Highlighted/immediate alerts** ("oportunidades destacadas") — the
  ticket's own latest confirmation states the criteria and target latency
  are still pending and explicitly says this update activates no channel.
  Deferred to a future ticket once a real threshold is approved.
- Adding Bert Bertels/Bert Kenis as recipients, or any role assignment/
  invitation flow for them.
- Any Filament UI for `DigestRecipient` (activation, confirmation, or
  viewing send/error history) — DB/seeder-only for this ticket.
- Registering the command on the scheduler, or any real send outside a
  test/manual dispatch explicitly authorized later.
- Any change to `Modules/Performance`'s Watchdog report or
  `Modules/Mailing`'s campaign infrastructure.
- Queueing the mail send (`ShouldQueue`) — kept synchronous, matching the
  existing Watchdog precedent; revisit only if volume ever requires it.

## Acceptance outcomes

- Zero active+confirmed recipients ⇒ zero emails sent, zero delivery rows
  with `status = sent` (a `db:seed`-only environment sends nothing).
- Every test exercising the command fakes `Mail`/relies on no real
  transport — no live network call in any automated test.
- Re-running the command for a period already successfully delivered to a
  recipient never sends a second email to that recipient for that period.
- An opportunity with no evaluation, an expired/cancelled notice, or an
  existing Won/Lost/No-Bid decision never appears in the digest content.
- Every attempt (success or failure) is recorded per recipient; failure
  records never contain the recipient's decrypted email/name.
- Deactivating a recipient (`is_active = false`) removes them from the
  next send without touching any other recipient.

## Measurable success

Existing Opportunities suite (343 tests as of CLA-418's close) stays
green; new tests (recipient seeding, content-builder exclusions,
idempotency, delivery history, `ModuleInertnessTest` narrowing) all pass;
`pint --test` clean on touched files.

## Dependencies

- CLA-417 (Scoring v1) — Done. Provides `OpportunityEvaluation`/tiers.
- CLA-410 — Done. Provides `DigestRecipient`.
- CLA-418 — Done. Provides `Opportunity::latestEvaluation()`/`latestNotice()`.
- Not dependent on CLA-415 (`CommercialPreference` UI, Backlog).

## Risks and mitigations

| Risk | Mitigation |
|---|---|
| Encrypted PII (`display_name`/`delivery_email`) leaking into a failure record | `error_message` stores only the exception message/class, never recipient fields; dedicated test asserts this |
| Double-send on a re-run (cron retry, manual re-dispatch) | Idempotency check against existing `sent` delivery rows for `(recipient, period)` before sending |
| Digest presenting contract value as profit, contradicting the module's own profitability semantics | Content builder labels the figure explicitly as contract value; test asserts the word "beneficio"/"profit" never appears next to it |
| `ModuleInertnessTest` regression from adding `Mail/`/`Console/Commands/` | Narrowed, not retired — same precedent-documentation discipline as CLA-412/418 |

## Rollback

Each Work Unit independently revertible (see `tasks.md`). Worst case:
drop the new migration, remove `Mail/`, `Console/Commands/`,
`Support/QualifiedPipelineDigest.php`, the seeder, and revert
`ModuleInertnessTest`. No other module touched (beyond the already-committed,
separately-decided `routes/console.php` cleanup).

## Alternatives considered

- **Extending `SendWatchdogReportCommand`** — rejected: unrelated content,
  single-recipient config string vs. a real recipient table, no shared
  abstraction worth building.
- **Routing through `Modules\Mailing\MarketingCampaignInterface`** —
  rejected: the contract requires a `Prospect`, an unsubscribe URL, and
  campaign tracking that don't apply to an internal operational digest.
- **A DB unique constraint for one-row-per-period idempotency** — rejected:
  would make legitimate retry history (failed → failed → sent) impossible
  to store append-only; an application-level check achieves the same
  guarantee without losing history.
- **A Filament UI for recipients/history now** — rejected per user
  decision: no ticket owns this yet, and a single hardcoded recipient
  doesn't need one today.

## Delivery and review gate

Same as CLA-417/418: chained Work Units (see `tasks.md`), one commit and
one human GO per unit; `composer test` (full suite) only after separate
explicit authorization; no push, no PR, no deploy, no Linear transition,
no scheduler registration, and no real send without a further explicit GO.

## References

- Linear: CLA-419 (OPP-008), CLA-410/411/412/413/417/418/540 (Done).
- `openspec/changes/opportunities-review-workspace/` — prior document
  shape and Work Unit convention this proposal follows.
- `docs/opportunities-foundation.md`, `handoff.md` — module history.
