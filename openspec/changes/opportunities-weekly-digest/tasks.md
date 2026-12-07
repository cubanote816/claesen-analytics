# CLA-419 — Implementation Task Plan (OPP-008)

Converts the approved design into strict-TDD slices. This plan does **not**
authorize apply, code changes, command execution, commits, pull requests,
deployment, or Linear updates.

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | ~700–1,000 additions across 1 migration, 1 enum, 1 model, 1 read-model class, 1 Mailable, 1 Blade view, 1 command, 1 seeder, ~4 new test files |
| 400-line budget risk | Medium — WU3 (Mailable + command + wiring) is the largest single slice |
| Chained PRs recommended | Yes — four work units, one commit and GO each |
| Delivery strategy | ask-on-risk |
| Chain strategy | WU1 → WU2 → WU3 → WU4, each independently revertible |

## Scope Guardrails

- Add only what `design.md` lists. No highlighted/immediate alerts, no
  Filament UI for recipients, no scheduler registration, no queued
  Mailable.
- Do not modify `Modules/Performance/**` or `Modules/Mailing/**`.
- Do not modify `Modules/Opportunities/Scoring/**` except to read from
  `OpportunityEvaluation`/`Opportunity`.
- Recipient seeding is limited to the one confirmed address
  (`orelvys.cuellar@claesen-verlichting.be`) — do not seed or reference
  Bert Bertels/Bert Kenis.
- No live external call (mail transport or otherwise) in any automated
  test — `Mail::fake()` throughout.
- Do not touch `Modules/Cafca/**`, `Modules/Analytics/**`, root
  `composer.json`, lockfiles, `.env*`, or unrelated working-tree changes.

## Verification Command Policy

- Focused RED/GREEN loops: `docker exec <laravel.test> php artisan test <single-test-path>`
  on the isolated MySQL 8.4 test database, serial, output redirected to a log.
- Broader module check after each slice:
  `php artisan test --testsuite=Modules --filter=Opportunities`.
- `composer test` (full suite) only after explicit separate authorization.
- `./vendor/bin/pint --test` on touched files before each commit.

## Acceptance Keys

| Key | Requirement |
|---|---|
| D1 | Only active, confirmed recipients ever receive the digest |
| D2 | No real network call in any automated test |
| D3 | A recipient never receives two digests for the same period |
| D4 | Only qualified opportunities appear in the digest |
| D5 | Contract value is never presented as profit |
| D6 | Every send attempt is recorded, without leaking recipient PII |
| D7 | Recipients deactivate independently |
| D8 | The command is dispatchable but not scheduled |

## Work Unit 1 — Schema: delivery history and recipient seeder

**Dependency:** none. **Finish boundary:** `opportunities_digest_deliveries`
exists and is append-only; the seeder is idempotent and produces exactly
one confirmed, active recipient; `db:seed` (root) still creates zero
`DigestRecipient` rows. **Rollback boundary:** drop the new migration,
remove the enum/model/seeder.

- [ ] **RED — delivery schema contracts.** Add
  `Modules/Opportunities/tests/Feature/OpportunityDigestDeliveryTest.php`:
  the CHECK on `status` accepts `sent`/`failed`, rejects a bogus value via
  raw insert; update/delete raise `LogicException`; multiple rows for the
  same `(recipient, period)` are allowed (no unique constraint). Trace: D3,
  D6. <!-- sdd-owner: implementation -->
- [ ] **RED — seeder contracts.** Add
  `Modules/Opportunities/tests/Feature/OpportunityDigestRecipientSeederTest.php`:
  running the seeder twice produces exactly one `DigestRecipient` row,
  `is_active = true`, `confirmed_at` non-null, for the confirmed email;
  `Artisan::call('db:seed', ['--force' => true])` inside a transaction
  still yields zero `DigestRecipient` rows (extends, does not duplicate,
  `MigrationOwnershipTest`'s existing zero-recipients assertion). Trace:
  D1. <!-- sdd-owner: implementation -->
- [ ] **GREEN — migration, enum, model, seeder.** Add
  `database/migrations/2026_09_18_XXXXXX_create_opportunities_digest_deliveries_table.php`,
  `Enums/DigestDeliveryStatus.php`, `Models/OpportunityDigestDelivery.php`
  (append-only, `belongsTo(DigestRecipient::class)`),
  `database/seeders/OpportunityDigestRecipientSeeder.php` (not registered
  anywhere automatic). Trace: D1, D3, D6.
  <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — reversibility.** Extend `MigrationOwnershipTest` to
  the new migration/table count; prove `down()` round-trips. Trace: D6.
  <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — pint; confirm existing `DigestRecipient`
  tests unaffected.** <!-- sdd-owner: implementation -->

## Work Unit 2 — Qualified-pipeline content builder

**Dependency:** WU1 (sequencing only). **Finish boundary:**
`QualifiedPipelineDigest::build()` returns exactly the opportunities the
spec's fixed cases require, tested with no mail/command involved.
**Rollback boundary:** remove the one new class and its test.

- [ ] **RED — qualification fixed cases.** Add
  `Modules/Opportunities/tests/Feature/QualifiedPipelineDigestTest.php`:
  no evaluation ⇒ excluded; tier `NeedsReview`/`Incomplete`/`Eliminated`/
  `Deprioritized` ⇒ excluded, only `Scored` ⇒ included; notice
  `Cancelled`/`Complete` ⇒ excluded; `submission_deadline_at` in the past
  ⇒ excluded, null or future ⇒ included; existing `Won`/`Lost`
  `CommercialOutcome` ⇒ excluded; existing `NoBid` `PursuitDecision` ⇒
  excluded; a `Bid` decision or no decision at all ⇒ still included.
  Trace: D4. <!-- sdd-owner: implementation -->
- [ ] **GREEN — `Support/QualifiedPipelineDigest.php`.** Trace: D4.
  <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — multiple qualifying opportunities in one build.**
  Assert ordering/shape is stable and every included item carries
  opportunity, evaluation, and notice for the Mailable to render. Trace:
  D4, D5. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — pint; no query logic duplicated with
  `OpportunityLatestState`** (different read models, different
  cardinality — confirm no accidental overlap). <!-- sdd-owner: implementation -->

## Work Unit 3 — Mailable, view, and command wired end to end

**Dependency:** WU1, WU2. **Finish boundary:** the command sends to every
active+confirmed recipient exactly once per period, records delivery
history, and the ticket's full acceptance list (D1–D8 except D8's
scheduler-absence, verified in WU4) is demonstrably met.
**Rollback boundary:** remove `Mail/`, `Console/Commands/`, the Blade
view, and the command's test; WU1/WU2 remain independently useful.

- [ ] **RED — command contracts.** Add
  `Modules/Opportunities/tests/Feature/SendWeeklyPipelineDigestCommandTest.php`
  with `Mail::fake()`: zero recipients ⇒ `Mail::assertNothingSent()`, zero
  delivery rows; one active+confirmed recipient ⇒ exactly one
  `WeeklyPipelineDigestMail` sent, one `sent` delivery row with the correct
  `period_key`/`opportunity_ids`; an inactive or unconfirmed recipient is
  never mailed; running twice for the same `--date` sends only once per
  recipient; a prior `failed` row does not block a retry (asserts two rows,
  `failed` then `sent`); a forced `Mail` exception yields a `failed` row
  whose `error_message` does not contain the recipient's plaintext
  `delivery_email`/`display_name`; a qualifying opportunity appears in the
  rendered mail content, a non-qualifying one does not; the rendered value
  figure is never adjacent to "beneficio"/"profit"/"margin". Trace: D1–D3,
  D5, D6. <!-- sdd-owner: implementation -->
- [ ] **GREEN — Mailable, view, command.** Add
  `Mail/WeeklyPipelineDigestMail.php`,
  `resources/views/emails/weekly-digest.blade.php`,
  `Console/Commands/SendWeeklyPipelineDigestCommand.php`. Register the
  command in `OpportunitiesServiceProvider::boot()` via `$this->commands([...])`
  — no `Schedule::` call anywhere. Trace: D1–D6.
  <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — two recipients, mixed outcomes.** One active+confirmed,
  one inactive, one confirmed-but-force-failed; assert exactly the right
  mail/delivery-row combination results. Trace: D1, D3, D6, D7.
  <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — pint; error-message construction centralised** (one
  place builds the exception-class+message string, never a full exception
  dump). <!-- sdd-owner: implementation -->

## Work Unit 4 — Cross-slice verification, `ModuleInertnessTest`, and docs

**Dependency:** WU1–WU3. **Finish boundary:** full Opportunities suite
green; `ModuleInertnessTest` narrowed (not retired) to allow `Mail/` and
`Console/Commands/`; documentation reflects tested facts only.
**Rollback boundary:** revert the `ModuleInertnessTest` edit and doc
changes; WU1–WU3 remain functionally complete on their own.

- [ ] **RED — inertness narrowing.** Update
  `Modules/Opportunities/tests/Feature/ModuleInertnessTest.php`: remove
  `Mail` and `Console`/`Console/Commands` from
  `test_opportunities_defines_no_operational_directories`'s forbidden
  list; add/confirm
  `test_opportunities_registers_no_scheduled_tasks` still passes
  unmodified (the command is registered, never scheduled). Trace: D8.
  <!-- sdd-owner: implementation -->
- [ ] **TRIANGULATE — cross-slice run.** Full Opportunities suite serial;
  CLA-410/411/412/413/417/418/540 tests unchanged and green. Trace:
  D1–D8. <!-- sdd-owner: implementation -->
- [ ] **REFACTOR — docs with tested facts only.** Update
  `docs/opportunities-foundation.md`, `docs/ai/context-map.md`,
  `handoff.md` (new section, commit list, explicit non-goals: highlighted
  alerts, recipient UI, scheduler registration, queued mail).
  <!-- sdd-owner: implementation -->

## Human-Controlled Gates (Not Implementation Tasks)

1. **Before apply:** explicit implementation authorization for this
   document set; resolve the review-budget risk under `ask-on-risk`.
2. **Before each commit:** present the focused diff and test evidence for
   human technical GO.
3. **Before full suite:** explicitly authorize `composer test`.
4. **After commit, if authorized:** report the hash and wait for explicit
   GO before any Linear transition, before running the seeder against a
   real environment, before any manual command dispatch against real data,
   and before any scheduler registration.

## Acceptance Traceability Summary

| Work unit | Coverage |
|---|---|
| 1 | D1, D3 (schema), D6 (schema) |
| 2 | D4 |
| 3 | D1–D3, D5, D6 |
| 4 | D8, plus cross-slice D1–D8 |

## Explicit Non-authorization

No task is approved to start by the existence of this file. No tests,
database operations, model calls, commits, Linear writes beyond the ticket
state change already made, or application-code edits were performed while
creating this plan.
