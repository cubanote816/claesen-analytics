# CLA-410 Opportunities Foundation — Technical Design

## Executive decision

Implement CLA-410 as an enabled but operationally inert `Opportunities` module backed only by local MySQL tables. The aggregate root is `Opportunity`; source publications are immutable `OpportunityNotice` revisions, and independently addressable lots are `OpportunityLot` records with immutable `OpportunityLotRevision` snapshots.

All relevance feedback, pursuit decisions, and commercial outcomes attach to `Opportunity`, never polymorphically and never directly to a lot. A feedback record additionally points to an `OpportunityExposure`, which may identify the notice and lot that were shown. This keeps one unambiguous commercial subject while preserving presentation context.

The design uses no connector schema, source-specific columns, full source documents, generic EAV, rule engine, `Contact`, CAFCA relationship, route, UI, command, job, schedule, notification, or external-service integration.

## Scope and constraints

| Area | Decision |
|---|---|
| Runtime | Laravel 13, PHP 8.4, Eloquent, MySQL 8.4, nwidart Modules 13 |
| Persistence | Local default MySQL connection only; tables use the `opportunities_` prefix |
| Aggregate | `Opportunity` is the process; notices and lots are children |
| Commercial subject | Opportunity-only for feedback, pursuit, and outcome histories |
| Source identity | Opaque, case-sensitive, source-scoped strings with database unique constraints |
| Provenance | Immutable notice/lot-revision rows plus bounded evidence locators and SHA-256 digests |
| Decisions | Three independent append-only histories: relevance, pursuit, outcome |
| Configuration | Declarative capabilities, bounded commercial preferences, inactive recipients |
| Activation | Module enabled in `modules_statuses.json`, but provider only loads owned migrations |
| Delivery | Planning only; implementation requires a later apply authorization and review-budget decision |

## Domain model

### Cardinalities

```text
OpportunitySource 1 ── * Opportunity
OpportunitySource 1 ── * Buyer
OpportunitySource 1 ── * OpportunityNotice
OpportunitySource 1 ── * OpportunityLot

Opportunity 1 ── * OpportunityNotice
Opportunity 1 ── * OpportunityLot
OpportunityNotice 0..1 ── 1 Buyer

OpportunityLot 1 ── * OpportunityLotRevision
OpportunityNotice 1 ── * OpportunityLotRevision

Opportunity 1 ── * OpportunityExposure
OpportunityExposure 1 ── * Feedback
Opportunity 1 ── * Feedback
Opportunity 1 ── * PursuitDecision
Opportunity 1 ── * CommercialOutcome

OpportunitySource 0..1 ── * CommercialPreference
Core User 1 ── * attributed history rows at creation
Core User 0..1 ── * DigestRecipient candidates
```

`OpportunityLotRevision` belongs to one lot and one notice, and both must belong to the same opportunity. Composite foreign keys enforce that invariant. A notice has zero or one buyer in CLA-410. Multi-buyer notices are deferred until a source contract proves the need; no pivot or `Contact` model is introduced speculatively.

### Subject decision

`Feedback`, `PursuitDecision`, and `CommercialOutcome` all have a required `opportunity_id`. They do not have `subject_type`, `subject_id`, or `opportunity_lot_id` subject columns.

Reasons:

1. Bid/No Bid and Won/Lost are company decisions about whether the process is pursued and its result.
2. Processes without lots remain valid subjects without synthetic “default lots.”
3. A polymorphic subject would make current-state queries and foreign-key integrity ambiguous.
4. Lot context is still retained on `OpportunityExposure` and source evidence remains retained by `OpportunityLotRevision`.

A later requirement for independent lot pursuit must introduce explicit lot-specific history tables or deliberately migrate to another subject model; CLA-410 does not pre-authorize it.

## Exact table and model set

All primary keys are unsigned `BIGINT` auto-increment IDs. All timestamps are UTC `DATETIME` values as handled by Laravel. External identifiers use `utf8mb4_bin` collation so case, punctuation, and leading zeroes remain significant.

### 1. `opportunities_sources` — `OpportunitySource`

| Column | Type / nullability | Contract |
|---|---|---|
| `id` | bigint PK | Local identity |
| `namespace` | varchar(100), binary collation | Stable internal source namespace; unique |
| `name` | varchar(255) | Display-only; not identity |
| `is_enabled` | boolean, default `false` | Connector enablement capability only; no connector exists |
| `archived_at` | datetime nullable | Explicit retirement without deletion |
| `created_at`, `updated_at` | datetime | Application timestamps |

Unique key: `namespace`.

`is_enabled=false` is a safe foundation default and does not register polling or ingestion.

### 2. `opportunities_opportunities` — `Opportunity`

| Column | Type / nullability | Contract |
|---|---|---|
| `id` | bigint PK | Canonical local process identity |
| `opportunity_source_id` | FK required | Originating namespace |
| `external_process_id` | varchar(255) nullable, binary | Real source process ID only; nullable when absent |
| `ocid` | varchar(255) nullable, binary | Real source-provided OCDS ID only |
| `first_observed_at` | datetime | First source observation |
| `last_observed_at` | datetime | Latest source observation, never a publication timestamp |
| `archived_at` | datetime nullable | Local archival |
| `created_at`, `updated_at` | datetime | Application persistence timestamps |

Unique keys:

- `(opportunity_source_id, external_process_id)`; MySQL permits multiple `NULL` values, which is intentional because `NULL` means no source process identity exists.
- `(opportunity_source_id, ocid)` for non-null real identifiers.
- `(id, opportunity_source_id)` to support source-consistency composite foreign keys.

Checks reject empty strings for non-null external IDs and require `last_observed_at >= first_observed_at`.

The process table deliberately has no mutable source title, amount, or status. Those facts live on immutable notices, preventing a newer publication from erasing an older one. A display title can be selected by a later read model, not persisted as unproven “current truth” in this foundation.

### 3. `opportunities_buyers` — `Buyer`

| Column | Type / nullability | Contract |
|---|---|---|
| `id` | bigint PK | Local buyer identity |
| `opportunity_source_id` | FK required | Identity namespace |
| `external_buyer_id` | varchar(255), binary | Required opaque source identity |
| `display_name` | varchar(255) nullable | Descriptive only; not unique |
| `evidence_locator` | varchar(1024) | Bounded reference to supporting source record |
| `evidence_sha256` | char(64) nullable, ASCII | Digest of externally retained evidence, when available |
| `observed_at` | datetime | Source observation time |
| `archived_at` | datetime nullable | Local archival |
| `created_at`, `updated_at` | datetime | Application timestamps |

Unique keys:

- `(opportunity_source_id, external_buyer_id)`.
- `(id, opportunity_source_id)` for notice/source consistency.

A buyer is not created if the source provides only an unreliable name. Unknown buyer remains `NULL` on the notice. Same-name buyers are valid.

### 4. `opportunities_notices` — `OpportunityNotice`

| Column | Type / nullability | Contract |
|---|---|---|
| `id` | bigint PK | Immutable publication/revision row |
| `opportunity_id` | FK required | Parent process |
| `opportunity_source_id` | FK required | Repeated solely for scoped identity/FK enforcement |
| `buyer_id` | FK nullable | Reliable source buyer only |
| `external_notice_id` | varchar(255), binary | Required opaque notice identity |
| `external_revision_id` | varchar(191) nullable, binary | Real source revision ID; nullable when absent |
| `revision_scope_key` | generated varchar(191) | `COALESCE(external_revision_id, '')`; uniqueness helper only |
| `ocid` | varchar(255) nullable, binary | Real source-provided value on this revision |
| `title` | varchar(1000) nullable | Normalized source fact for this revision |
| `description` | text nullable | Bounded normalized description, not a document dump |
| `normalized_status` | varchar(32), default `unknown` | Cast to `OpportunityStatus` |
| `source_status` | varchar(100) nullable | Short source label, not arbitrary payload |
| `value_amount` | decimal(19,4) nullable | `NULL` unknown; `0.0000` known zero |
| `value_currency` | char(3) nullable | Uppercase ISO-4217 code when supplied |
| `published_at` | datetime nullable | Source publication time |
| `revised_at` | datetime nullable | Source revision time |
| `observed_at` | datetime | Retrieval/observation time |
| `evidence_locator` | varchar(1024) | Sanitized external record/document locator |
| `evidence_sha256` | char(64) nullable, ASCII | Digest only; no document body |
| `created_at` | datetime | Application persistence time |

There is no `updated_at`; notice rows are append-only.

Unique key: `(opportunity_source_id, opportunity_id, external_notice_id, revision_scope_key)`.

Composite foreign keys enforce:

- `(opportunity_id, opportunity_source_id)` references the same pair on `opportunities_opportunities`.
- `(buyer_id, opportunity_source_id)` references the same pair on `opportunities_buyers` when buyer is present.

Checks reject empty IDs, enforce non-negative amounts, validate currency shape when present, and require `revised_at >= published_at` when both exist. Amount and currency may independently be null: amount-without-currency is retained as incomplete and must not be treated as comparable money.

### 5. `opportunities_lots` — `OpportunityLot`

| Column | Type / nullability | Contract |
|---|---|---|
| `id` | bigint PK | Stable lot identity |
| `opportunity_id` | FK required | Parent process |
| `opportunity_source_id` | FK required | Source context |
| `external_lot_id` | varchar(255), binary | Required opaque lot identity |
| `first_observed_at` | datetime | First observation |
| `last_observed_at` | datetime | Latest observation |
| `archived_at` | datetime nullable | Local archival |
| `created_at`, `updated_at` | datetime | Application timestamps |

Unique keys:

- `(opportunity_source_id, opportunity_id, external_lot_id)`.
- `(id, opportunity_id)` for revision/exposure consistency.

The source pair has a composite FK to `Opportunity`; checks mirror the opportunity observation checks. Titles are intentionally absent because revision-specific titles belong in `OpportunityLotRevision`.

### 6. `opportunities_lot_revisions` — `OpportunityLotRevision`

| Column | Type / nullability | Contract |
|---|---|---|
| `id` | bigint PK | Immutable lot snapshot identity |
| `opportunity_id` | FK required | Consistency key |
| `opportunity_lot_id` | FK required | Stable lot |
| `opportunity_notice_id` | FK required | Supporting source revision |
| `title` | varchar(1000) nullable | Revision-specific source fact |
| `description` | text nullable | Bounded normalized text |
| `normalized_status` | varchar(32), default `unknown` | Cast to `OpportunityStatus` |
| `source_status` | varchar(100) nullable | Short original status label |
| `value_amount` | decimal(19,4) nullable | Unknown and zero remain distinct |
| `value_currency` | char(3) nullable | Currency when supplied |
| `created_at` | datetime | Application persistence time |

There is no `updated_at`; rows are append-only. Unique key: `(opportunity_notice_id, opportunity_lot_id)`.

Composite foreign keys `(opportunity_lot_id, opportunity_id)` and `(opportunity_notice_id, opportunity_id)` guarantee that the lot and supporting notice belong to the same process. The notice supplies source, observation time, publication/revision time, locator, and digest provenance; evidence fields are not duplicated here.

### 7. `opportunities_exposures` — `OpportunityExposure`

| Column | Type / nullability | Contract |
|---|---|---|
| `id` | bigint PK | One presentation of an opportunity |
| `opportunity_id` | FK required | Assessed commercial subject |
| `opportunity_notice_id` | FK nullable | Notice shown, if known |
| `opportunity_lot_id` | FK nullable | Lot highlighted, if known |
| `context_type` | varchar(32) | Cast to `ExposureContextType` |
| `context_key` | varchar(191), binary | Opaque internal reference to one future digest/review set |
| `ranking_position` | unsigned integer nullable | One-based position; `NULL` means unranked/unknown |
| `exposed_at` | datetime | Time shown |
| `created_at` | datetime | Persistence time |

There is no `updated_at`; exposure facts are immutable. Supported context values are only `digest` and `review_queue`, the two already anticipated workflows. Adding another value requires an enum/schema change, not arbitrary metadata.

Unique key: `(context_type, context_key, opportunity_id)`. Checks require `ranking_position >= 1` when present. Composite foreign keys ensure optional notice and lot belong to `opportunity_id`.

This is the complete exposure shape. It stores no recipient list, query, feature vector, score explanation, request payload, or user-agent data.

### 8. `opportunities_feedback` — `Feedback`

| Column | Type / nullability | Contract |
|---|---|---|
| `id` | bigint PK | Append-only assessment |
| `opportunity_id` | FK required | Opportunity-only subject |
| `opportunity_exposure_id` | FK required | Prompting exposure |
| `assessment` | varchar(16) | `relevant` or `irrelevant` |
| `reason` | varchar(2000) nullable | Optional bounded human rationale |
| `actor_user_id` | Core User FK nullable-on-delete | Live relation while user exists |
| `actor_user_id_snapshot` | unsigned bigint | Required immutable attribution at creation |
| `assessed_at` | datetime | Domain assessment time |
| `created_at` | datetime | Persistence time |

There is no unknown enum value: absence of feedback means unknown. Multiple assessments are allowed and retained; no uniqueness collapses history. Composite FK `(opportunity_exposure_id, opportunity_id)` preserves subject consistency.

### 9. `opportunities_pursuit_decisions` — `PursuitDecision`

| Column | Type / nullability | Contract |
|---|---|---|
| `id` | bigint PK | Append-only history row |
| `opportunity_id` | FK required | Opportunity-only subject |
| `state` | varchar(16) | `unknown`, `pending`, `bid`, `no_bid` |
| `rationale` | varchar(2000) nullable | Optional bounded rationale |
| `evidence_notice_id` | FK nullable | Supporting notice, if applicable |
| `evidence_locator` | varchar(1024) nullable | Sanitized bounded reference |
| `evidence_sha256` | char(64) nullable | Optional digest |
| `actor_user_id` | Core User FK nullable-on-delete | Live relation |
| `actor_user_id_snapshot` | unsigned bigint | Immutable attribution |
| `decided_at` | datetime | Domain decision time |
| `created_at` | datetime | Persistence time |

No `updated_at`. Composite FK ensures an evidence notice belongs to the same opportunity. Every row is attributed, including explicit `unknown` and `pending` declarations. Absence of a row remains “not recorded,” which is distinct from an explicit `unknown` row.

### 10. `opportunities_commercial_outcomes` — `CommercialOutcome`

| Column | Type / nullability | Contract |
|---|---|---|
| `id` | bigint PK | Append-only history row |
| `opportunity_id` | FK required | Opportunity-only subject |
| `state` | varchar(24) | `unknown`, `not_yet_known`, `won`, `lost` |
| `rationale` | varchar(2000) nullable | Optional bounded explanation |
| `evidence_notice_id` | FK nullable | Supporting notice when relevant |
| `evidence_locator` | varchar(1024) nullable | Sanitized bounded reference |
| `evidence_sha256` | char(64) nullable | Optional digest |
| `actor_user_id` | Core User FK nullable-on-delete | Live relation |
| `actor_user_id_snapshot` | unsigned bigint | Immutable attribution |
| `recorded_at` | datetime | Time the state was recorded |
| `outcome_at` | datetime nullable | Actual outcome time; required for Won/Lost |
| `created_at` | datetime | Persistence time |

No `updated_at`. Checks require Won/Lost to have `outcome_at` and at least one of `evidence_notice_id`, `evidence_locator`, or `evidence_sha256`. Unknown and not-yet-known are non-affirmative and need no outcome evidence.

### 11. `opportunities_capability_registry_entries` — `CapabilityRegistryEntry`

| Column | Type / nullability | Contract |
|---|---|---|
| `id` | bigint PK | Local identity |
| `key` | varchar(100), binary | Stable internal registry identity; unique |
| `name` | varchar(255) | Human label |
| `description` | varchar(2000) nullable | Bounded description |
| `status` | varchar(16), default `draft` | `draft`, `active`, `inactive` |
| `archived_at` | datetime nullable | Retirement without identity reuse |
| `created_at`, `updated_at` | datetime | Application timestamps |

No source ID, score, weight, opportunity link, or evaluation method exists.

### 12. `opportunities_commercial_preferences` — `CommercialPreference`

A preference is one declarative inclusion/exclusion statement. It is not an executable rule.

| Column | Type / nullability | Contract |
|---|---|---|
| `id` | bigint PK | Local identity |
| `scope` | varchar(16) | `global` or `source` |
| `opportunity_source_id` | FK nullable | Required only for source scope |
| `scope_source_key` | generated unsigned bigint | `COALESCE(opportunity_source_id, 0)` for uniqueness |
| `dimension` | varchar(32) | `geography_country` or `procurement_category` |
| `value_type` | varchar(32) | `iso_country_code` or `internal_category_code` |
| `declared_value` | varchar(191), binary | Typed value, never code/expression |
| `disposition` | varchar(16) | `preferred` or `excluded` |
| `is_active` | boolean, default `false` | Declarative availability only |
| `archived_at` | datetime nullable | Retirement |
| `created_at`, `updated_at` | datetime | Current configuration timestamps only |

Unique key: `(scope_source_key, dimension, value_type, declared_value, disposition)`.

Checks and model validation enforce:

- `global` means `opportunity_source_id IS NULL`; `source` means it is non-null.
- `geography_country` pairs only with `iso_country_code`, exactly two uppercase ASCII letters.
- `procurement_category` pairs only with `internal_category_code`, an ASCII slug of 1–64 characters.
- `declared_value` cannot contain an expression, formula, serialized object, JSON, SQL, or executable content because accepted formats are allow-listed by type.

There is no operator, threshold, amount, currency, weight, score, expression, formula, evaluator, version, effective date, or history table. Updates represent current manual configuration only. In particular, this foundation does not represent or evaluate the future EUR 10,000 estimated-profit threshold and does not preserve threshold/version evaluation history.

### 13. `opportunities_digest_recipients` — `DigestRecipient`

| Column | Type / nullability | Contract |
|---|---|---|
| `id` | bigint PK | Candidate identity |
| `user_id` | Core User FK nullable-on-delete | Optional internal identity |
| `display_name` | encrypted text nullable | Optional personal detail |
| `delivery_email` | encrypted text nullable | Optional delivery detail; not searchable |
| `is_active` | boolean, default `false` | Safe default |
| `confirmed_at` | datetime nullable | Confirmation time |
| `confirmed_by_user_id` | Core User FK nullable-on-delete | Confirmation actor |
| `created_at`, `updated_at` | datetime | Configuration timestamps |

Checks require confirmation time and confirmation actor to be both null or both present, and require an active recipient to be confirmed and have either `user_id` or `delivery_email`. The Eloquent model uses Laravel encrypted casts for personal text. No uniqueness claim is made over encrypted email; duplicate-recipient prevention belongs to the later activation workflow.

No seeder creates any recipient. Factory defaults are inactive, unconfirmed, and contain no named real person. This model has no relationship to Mailing and no delivery method.

## Enums, casts, and money

Backed string enums under `Modules/Opportunities/Enums`:

- `OpportunityStatus`: `unknown`, `planned`, `active`, `cancelled`, `complete`.
- `ExposureContextType`: `digest`, `review_queue`.
- `RelevanceAssessment`: `relevant`, `irrelevant`.
- `PursuitState`: `unknown`, `pending`, `bid`, `no_bid`.
- `CommercialOutcomeState`: `unknown`, `not_yet_known`, `won`, `lost`.
- `CapabilityStatus`: `draft`, `active`, `inactive`.
- `CommercialPreferenceScope`: `global`, `source`.
- `CommercialPreferenceDimension`: `geography_country`, `procurement_category`.
- `CommercialPreferenceValueType`: `iso_country_code`, `internal_category_code`.
- `CommercialPreferenceDisposition`: `preferred`, `excluded`.

Models use Laravel 13 `casts(): array`, enum casts, immutable datetime casts for domain/source times, boolean casts, decimal casts (`decimal:4`, returned as strings), and encrypted casts for recipient personal details. No PHP float is used for money. A known amount is non-negative `DECIMAL(19,4)`; currency remains separately nullable. Code must regard money as complete only when both fields are non-null. Zero is valid and distinct from null.

The status vocabulary is intentionally smaller than OCDS. `source_status` preserves a bounded short source label while `normalized_status` supplies a conservative common value. `unknown` is the default; no status is inferred from missing data.

## Provenance and evidence contract

### Stored

- Source namespace and opaque source IDs.
- Immutable notice/revision rows.
- Immutable lot snapshots tied to their exact notice.
- Source publication, revision, and observation times.
- A sanitized evidence locator up to 1024 characters.
- An optional lowercase SHA-256 digest of evidence retained outside this module.
- Bounded normalized title, description, status, and money fields.

### Not stored

- Complete HTML, PDF, XML, JSON, API responses, email bodies, or document binaries.
- Arbitrary source payload JSON.
- Authentication tokens, signed URL query parameters, cookies, headers, or connector diagnostics.
- Unbounded excerpts or personal contact blocks.

An evidence locator may be a public URL without credentials/query secrets or a source-native record key. Validation rejects control characters and credential-bearing URL forms. The hash verifies content lineage but is not a storage substitute. Retrieval and retention of external documents are outside CLA-410.

No flexible JSON column is required by this design. Exposure and preferences use explicit bounded columns, so schema/version/size ambiguity is avoided.

## Timestamp and revision semantics

| Time | Meaning |
|---|---|
| `published_at` | Time asserted by the source for initial publication |
| `revised_at` | Time asserted by the source for this revision |
| `observed_at` | Time this exact source evidence was observed |
| `first_observed_at` / `last_observed_at` | Aggregate identity observation window |
| `exposed_at` | Time an opportunity was presented in a context |
| `assessed_at` | Time relevance was assessed |
| `decided_at` | Time a pursuit state was decided |
| `recorded_at` | Time an outcome state was recorded |
| `outcome_at` | Time the Won/Lost result occurred |
| `created_at` / `updated_at` | Local application persistence times |

A new source revision always creates a new `OpportunityNotice`; it never updates the earlier notice. A new snapshot for a lot creates a new `OpportunityLotRevision`. Identity rows may update only observation windows and archival/configuration fields; source identity columns are immutable after creation.

History tables do not cache a `current_*` state. Consumers derive the latest explicit row by domain timestamp and then `id` as a deterministic tie-breaker. CLA-410 adds no service that performs this query or evaluates transitions.

## Unknown, pending, zero, and negative semantics

- `NULL` numeric/money value: unknown or not supplied.
- `0.0000`: explicitly known zero.
- Missing feedback row: no assessment; not irrelevant.
- Feedback `irrelevant`: explicit negative relevance only.
- Missing pursuit row: no pursuit state recorded.
- Pursuit `unknown`: explicitly recorded uncertainty.
- Pursuit `pending`: deliberate unresolved state; not No Bid.
- Pursuit `no_bid`: explicit negative pursuit decision; not Lost.
- Missing outcome row: no outcome recorded.
- Outcome `unknown`: result cannot currently be determined.
- Outcome `not_yet_known`: result is expected but not available yet.
- Outcome `lost`: explicit evidence-backed result; never inferred.
- A missing currency makes a supplied amount incomplete, not zero and not comparable.

Database defaults are non-affirmative only: unknown statuses, draft capability, inactive preferences, inactive/unconfirmed recipients. Feedback and history rows are never auto-created.

## Immutability, retention, and deletion

### Normal use

- `OpportunityNotice`, `OpportunityLotRevision`, `OpportunityExposure`, `Feedback`, `PursuitDecision`, and `CommercialOutcome` are append-only Eloquent models. Updating or deleting throws `LogicException` through a shared module-local `GuardsAppendOnlyRecords` concern.
- Source identity fields on `OpportunitySource`, `Opportunity`, `Buyer`, and `OpportunityLot` are immutable after insertion. These records use `archived_at` instead of deletion.
- Restrictive domain foreign keys use `restrictOnDelete`; no domain relationship cascades historical rows.
- Core user attribution FKs use `nullOnDelete`, while required `actor_user_id_snapshot` preserves the internal actor identifier that existed at creation.
- `CapabilityRegistryEntry` and `CommercialPreference` are configuration, not decision history. They may be archived and edited; no false configuration-history guarantee is made.
- `DigestRecipient` is personal configuration with no dependent history and may be hard-deleted for minimization. Deleting it does not delete feedback, decisions, or outcomes because none reference it.

### Administrative erasure

CLA-410 provides no deletion UI, command, API, pruning job, or automated retention duration. Any future personal-data erasure must be an explicitly authorized procedure that can unlink Core user FKs and redact recipient data while retaining pseudonymous actor snapshots where legally permitted. It must not rewrite the substantive relevance, pursuit, outcome, notice, or lot history.

Migration rollback is schema rollback, not a production retention mechanism. Before rolling back populated tables, operators must export/preserve local data under an approved operational procedure.

## Eloquent contracts

- Every model declares its prefixed table explicitly, uses `HasFactory`, and resolves a module-local factory through `newFactory()`.
- Relationships use concrete return types (`BelongsTo`, `HasMany`) and no polymorphic relation.
- Models use the default local connection; none sets `sqlsrv` and none imports a Cafca model.
- Identity mutation guards compare original and dirty values for source namespace/external identity columns.
- Append-only guards block both update and delete through Eloquent. Tests also verify restrictive database foreign keys.
- No observer dispatches events, jobs, mail, notifications, or external calls.
- Model validation provides friendly failures for bounded preference pairs, evidence locators, and outcome evidence; MySQL checks/unique keys remain the integrity backstop.

## Migration plan

### Dependency order

1. `create_opportunities_sources_table`.
2. `create_opportunities_processes_and_buyers_tables`.
3. `create_opportunities_notices_and_lots_tables`.
4. `create_opportunities_lot_revisions_and_exposures_tables`.
5. `create_opportunities_feedback_decisions_and_outcomes_tables`.
6. `create_opportunities_configuration_tables` for capabilities, preferences, and recipients.

Within each migration, parent tables are created before children. Explicit index names stay below MySQL's identifier limit. Composite supporting indexes are declared before their foreign keys.

### Rollback order

Each migration's `down()` drops its child tables in exact reverse order. Framework rollback then executes migrations 6 through 1. No `down()` disables foreign-key checks globally, drops another module's table, alters `users`, or touches CAFCA/SQL Server.

Actor and recipient FKs reference `users` but CLA-410 never alters or owns that table. `nullOnDelete` is used only for Core users; all Opportunities-owned history dependencies are restrictive.

### MySQL-specific details

- MySQL 8.4 check constraints enforce temporal ordering, non-negative amount, active-recipient confirmation, preference scope pairing, and affirmative-outcome evidence.
- Generated columns `revision_scope_key` and `scope_source_key` solve MySQL nullable-unique semantics without replacing the original nullable values.
- External ID columns explicitly use binary collation; human display text uses the repository default collation.
- Decimal and generated-column behavior must be tested on MySQL 8.4, not SQLite.

## Factory approach

Create one factory per model under `Modules/Opportunities/database/factories`. Factories create only valid local rows and never call a service or create operational side effects. Avoid `afterCreating` graphs; relationships are explicit through `for()` so a test creates only what it requests.

Required named states include:

| Factory | States |
|---|---|
| `OpportunityFactory` | `withoutExternalProcessId()`, `withRealOcid()` |
| `OpportunityNoticeFactory` | `unknownValue()`, `knownZeroValue()`, `knownValue()`, `withoutCurrency()`, `revision()` |
| `OpportunityLotRevisionFactory` | `unknownValue()`, `knownZeroValue()`, `knownValue()`, `withoutCurrency()` |
| `OpportunityExposureFactory` | `digest()`, `reviewQueue()`, `unranked()`, `atPosition(int)` |
| `FeedbackFactory` | `relevant()`, `irrelevant()`, `withoutReason()` |
| `PursuitDecisionFactory` | `unknown()`, `pending()`, `bid()`, `noBid()` |
| `CommercialOutcomeFactory` | `unknown()`, `notYetKnown()`, `wonWithEvidence()`, `lostWithEvidence()` |
| `CapabilityRegistryEntryFactory` | default `draft`, explicit `active()` |
| `CommercialPreferenceFactory` | default inactive; geography/category and global/source states |
| `DigestRecipientFactory` | default inactive/unconfirmed/unnamed; `confirmed()` and `activeConfirmed()` explicit |

Affirmative states must require explicit factory state calls. No factory contains names or addresses of Bert Bertels, Bert Kenis, Orelvys, or any real person.

## Module registration and inertness

The minimal provider is `Modules\Opportunities\Providers\OpportunitiesServiceProvider`. Its `boot()` only calls `loadMigrationsFrom(module_path('Opportunities', 'database/migrations'))`; its `register()` and `provides()` are empty. This mirrors the repository's explicit migration loading while intentionally omitting generated route/event providers, config, views, commands, and schedules.

Registration changes:

- Add `Opportunities` to `modules_statuses.json` as `true`.
- Add the provider to `Modules/Opportunities/module.json`.
- Add module-local PSR-4 mappings for module classes, factories, seeders, and tests in `Modules/Opportunities/composer.json`.
- Add `Opportunities` to `Laravel13ModulesCompatibilityTest::EXPECTED_MODULES`.

Do not create route files, Filament directories, command/job/mail/notification/connector directories, config files, JavaScript, views, package assets, or seed data. The enabled module therefore boots only schema discovery and models used explicitly by application/test code.

## Security, privacy, and observability

### Security and privacy

- No secret, credential, source payload, signed URL, or document body is persisted.
- Evidence locators are sanitized and bounded; SHA-256 values contain no document contents.
- Recipient name/email are encrypted at rest through Laravel encrypted casts and are never logged by this module.
- Reasons and rationales are bounded to 2000 characters and must be escaped by any future UI; CLA-410 has no rendering surface.
- Source identity strings are mass-assignable only on their creation models and become immutable after insertion.
- There are no opportunity-domain policies or permissions in CLA-410. Existing panel access grants no opportunity action because there is no action surface.
- All domain data stays on the local default connection. No cross-database Eloquent relationship exists.

### Observability

CLA-410 emits no logs, metrics, events, traces, jobs, or alerts because it has no operational workflow. Persistence failures remain ordinary Laravel/database exceptions. Future ingestion or workflow tickets must add correlation and metrics at their own boundary rather than pre-building speculative infrastructure here.

## Data flow

### Persisting source facts in a future connector

```text
external source (future, outside CLA-410)
  -> resolve OpportunitySource namespace
  -> resolve/create source-scoped Opportunity identity
  -> create immutable OpportunityNotice with evidence locator/hash and source times
  -> optionally resolve source-scoped Buyer and associate it to the notice
  -> resolve/create source-scoped OpportunityLot identity
  -> create OpportunityLotRevision tied to that notice
```

No “latest” row is overwritten. Cross-source records remain separate until a separately approved grouping design exists.

### Recording relevance in a future workflow

```text
future digest/review workflow
  -> create OpportunityExposure(opportunity, optional notice/lot, context, position)
  -> explicit user action creates Feedback(exposure, same opportunity, actor snapshot, assessed_at)
```

No pursuit or outcome row is created.

### Recording commercial history in a future workflow

```text
explicit future user action
  -> append PursuitDecision OR append CommercialOutcome
  -> retain actor, domain time, rationale, and applicable evidence
```

Neither history updates the other, and neither updates feedback.

## Strict TDD architecture

No tests are run during design. Implementation must proceed in strict RED → GREEN → TRIANGULATE → REFACTOR slices, with tests and production code in the same reviewable work unit.

### Slice 1 — inert module discovery

- **RED:** compatibility test expects `Opportunities`; dedicated inertness test fails because the module is absent.
- **GREEN:** minimal metadata/provider/status registration.
- **TRIANGULATE:** assert all previous modules remain enabled and no Opportunities route, command, schedule, Filament resource, job/mail/notification/connector class, or seeder contribution exists.
- **REFACTOR:** remove generated scaffolding that is not required.

### Slice 2 — source/process/buyer identity

- **RED:** schema/relationship tests for source-scoped identities, binary formatting, duplicate titles/names, null process ID, real OCID, and source consistency.
- **GREEN:** source, opportunity, and buyer migrations/models/factories.
- **TRIANGULATE:** same external ID under different sources succeeds; duplicate same-source identity fails; case and leading zeroes stay distinct; unknown buyer creates no fabricated row.
- **REFACTOR:** centralize only genuinely shared identity immutability behavior.

### Slice 3 — notices, lots, revisions, provenance

- **RED:** tests require multiple immutable notices, independently addressed lots, same-process composite FKs, bounded evidence, distinct source/application times, and earlier evidence preservation.
- **GREEN:** notice, lot, and lot-revision schema/models/factories.
- **TRIANGULATE:** unknown/zero/nonzero/incomplete money states; later revision coexists; mismatched notice/lot process is rejected; full payload columns are absent.
- **REFACTOR:** add the append-only concern after at least two models prove the duplication.

### Slice 4 — exposure and relevance feedback

- **RED:** tests require a minimal exposure, one-based rank, exact actor snapshot, optional reason, repeated feedback history, and opportunity consistency.
- **GREEN:** exposure/feedback schema/models/factories.
- **TRIANGULATE:** no feedback means unknown; irrelevant creates no pursuit/outcome; optional notice/lot must belong to the same opportunity.
- **REFACTOR:** keep context enum closed and remove any unused metadata.

### Slice 5 — pursuit and outcome histories

- **RED:** tests require independent append-only histories and evidence-backed Won/Lost.
- **GREEN:** pursuit/outcome schema/models/factories/checks.
- **TRIANGULATE:** pending differs from unknown and No Bid; No Bid creates no Lost; Won/Lost without evidence/time fails; outcome changes do not update prior records.
- **REFACTOR:** share attribution/evidence conventions, not a generic polymorphic history model.

### Slice 6 — declarative configuration

- **RED:** tests require unique capability keys, bounded typed preferences, duplicate rejection, invalid dimension/type rejection, and recipient safe defaults.
- **GREEN:** capability, preference, and recipient schema/models/factories.
- **TRIANGULATE:** arbitrary expressions/thresholds/JSON are rejected; global duplicate uniqueness works despite null source; zero recipients are seeded or active; encrypted recipient fields round-trip.
- **REFACTOR:** retain explicit enums and validators; do not generalize to EAV/rules.

### Slice 7 — migration ownership and rollback

- **RED:** isolated MySQL migration test records unrelated schema/data and fails until module migrations are reversible.
- **GREEN:** apply only the module migration path and reverse it in dependency order.
- **TRIANGULATE:** unrelated sentinel schema/data survives; no SQL Server connection is required or queried; all Opportunities tables disappear after rollback.
- **REFACTOR:** clarify index/FK names without weakening constraints.

### Test files

Anticipated focused tests:

- `Modules/Opportunities/tests/Feature/ModuleInertnessTest.php`
- `Modules/Opportunities/tests/Feature/SourceIdentityTest.php`
- `Modules/Opportunities/tests/Feature/ProcurementStructureTest.php`
- `Modules/Opportunities/tests/Feature/ProvenanceAndMoneySemanticsTest.php`
- `Modules/Opportunities/tests/Feature/RelevanceFeedbackTest.php`
- `Modules/Opportunities/tests/Feature/CommercialHistorySeparationTest.php`
- `Modules/Opportunities/tests/Feature/DeclarativeConfigurationTest.php`
- `Modules/Opportunities/tests/Feature/MigrationOwnershipTest.php`
- modified `Modules/Core/tests/Feature/Laravel13ModulesCompatibilityTest.php`

Tests use MySQL 8.4 and the repository's single-process module test strategy. They use `RefreshDatabase` for model contracts. The migration rollback test follows the repository's DDL-safe pattern: explicitly apply/reverse only module migrations and restore schema in `finally`; it must not run competing database processes. Mail, queue, notification, HTTP, and external services are faked/asserted absent, never invoked.

## Anticipated file groups

Not exhaustive generated boilerplate; implementation should create only required files.

| Group | Anticipated paths |
|---|---|
| Module registration | `Modules/Opportunities/module.json`, `Modules/Opportunities/composer.json`, `Modules/Opportunities/Providers/OpportunitiesServiceProvider.php`, `modules_statuses.json` |
| Enums | `Modules/Opportunities/Enums/*` for the closed enums listed above |
| Models | `Modules/Opportunities/Models/{OpportunitySource,Opportunity,Buyer,OpportunityNotice,OpportunityLot,OpportunityLotRevision,OpportunityExposure,Feedback,PursuitDecision,CommercialOutcome,CapabilityRegistryEntry,CommercialPreference,DigestRecipient}.php` |
| Model concern | `Modules/Opportunities/Models/Concerns/GuardsAppendOnlyRecords.php` |
| Migrations | six dependency-ordered files under `Modules/Opportunities/database/migrations/` |
| Factories | one explicit factory per model under `Modules/Opportunities/database/factories/` |
| Module tests | focused files under `Modules/Opportunities/tests/Feature/` |
| Core compatibility | `Modules/Core/tests/Feature/Laravel13ModulesCompatibilityTest.php` |

No root Composer dependency change is anticipated. No application provider, config, route, UI, policy, service, database seeder, or documentation outside the approved implementation scope is required.

## Rollout and rollback

1. Merge/apply module registration and owned migrations only after the implementation test gate passes.
2. Run migrations on an isolated MySQL 8.4 environment before any later staging/production rollout.
3. Verify module discovery and zero operational surfaces.
4. Deploy with no backfill, source connection, recipient activation, or scheduler change.
5. Roll back by disabling the module registration and reversing only Opportunities migration batches in reverse dependency order.

Because no ingestion or seeds occur, initial deployment creates empty local tables. If any local data is entered after later tickets, schema rollback requires a prior approved export/retention decision; `migrate:rollback` is not a data-preservation mechanism.

## Reviewable implementation work units

The implementation is likely to exceed the 400 changed-line review budget. These are cohesive candidate boundaries, not a selected chain strategy:

1. **Inert module plus source/process/buyer identity** — registration, first migrations, models, factories, discovery/identity tests.
2. **Notice/lot revision provenance** — immutable publications/lots, evidence and money semantics, tests.
3. **Exposure and independent histories** — exposure, feedback, pursuit, outcome, attribution and separation tests.
4. **Declarative configuration and recipient safety** — capabilities, bounded preferences, encrypted inactive recipients, tests.
5. **Migration ownership/rollback hardening** — isolated DDL verification and final cross-slice inertness checks.

Each unit keeps behavior, migration, model, factory, and tests together. Before apply, `ask-on-risk` requires the orchestrator to pause for a delivery decision. This design neither selects a chain strategy nor claims a `size:exception`.

## Alternatives and tradeoffs

| Alternative | Decision and tradeoff |
|---|---|
| Attach decisions to both Opportunity and Lot polymorphically | Rejected. It weakens FK integrity and makes “current decision” ambiguous. Opportunity-only is consistent; exposure retains lot context. |
| Force every process to have a synthetic default lot | Rejected because it invents source structure. |
| Store title/status/value directly as current Opportunity/Lot fields | Rejected because later revisions would erase provenance. Immutable notice and lot-revision facts cost extra joins but preserve history. |
| Create a generic fact/EAV table | Rejected. It would move typing and constraints into application code and invite schema dumping. |
| Store full source JSON/documents | Rejected for privacy, retention, size, and uncontrolled-schema reasons. Bounded locators and hashes preserve lineage. |
| Add a generic Evidence model | Rejected for this foundation. One notice is the provenance anchor for its normalized facts; repeated locator/hash columns cover the few internal decision cases without a polymorphic evidence graph. |
| Multi-buyer notice pivot | Deferred. Zero-or-one reliable buyer is sufficient until a source contract proves co-buyers are required. |
| Add `Contact` | Rejected/deferred; neither source identity nor commercial history requires it. |
| Reuse Intelligence `BiConfigService` | Rejected because opportunity commercial preferences need explicit typed schema and separate ownership. |
| Generic BusinessRule/rule engine | Rejected. `CommercialPreference` is a closed declarative inclusion/exclusion statement only. |
| Preference JSON values | Rejected. Two explicit value types fit scalar bounded columns and database uniqueness. |
| Preference evaluation/version history | Excluded. CLA-410 has current declarative configuration only and no threshold evaluation. |
| Soft-delete every row | Rejected for append-only history because hidden soft-deleted rows weaken audit guarantees. Explicit archive on identities plus restrictive FKs is clearer. |
| Restrict deletion of Core users | Rejected. `nullOnDelete` plus an immutable internal ID snapshot preserves attribution without making Opportunities own user retention. |
| Plaintext recipient email | Rejected. Encrypted, non-searchable storage better matches inactive configuration and privacy; later delivery must deliberately resolve/decrypt it. |
| Leave module disabled | Rejected by the passed requirement that it be enabled/discoverable. Inertness is achieved by a minimal provider and absence of operational classes. |

## Risks and mitigations

| Risk | Mitigation |
|---|---|
| Composite identity is implemented with default case-insensitive collation | Explicit binary collation and tests for case/leading-zero distinctions |
| Nullable revision IDs bypass unique constraints | Generated `revision_scope_key` makes the absent-revision context deterministic |
| Lot revision points to a notice from another process | Composite foreign keys through `opportunity_id` |
| Buyer source differs from notice source | Composite `(buyer_id, opportunity_source_id)` foreign key |
| “Current” state is mistaken for the latest inserted row | Domain-time plus ID ordering is documented; no cached current status exists |
| Outcome is asserted without evidence | MySQL check plus model validation for Won/Lost |
| Actor deletion erases history | Nullable live FK plus immutable actor ID snapshot |
| Evidence locator leaks credentials or personal data | Sanitization, size limits, no payload/body, privacy-focused tests |
| Encrypted recipient email cannot be uniquely indexed/searched | Accepted for foundation privacy; activation/deduplication belongs to a later workflow |
| Model append-only guard is bypassed with raw SQL | Database FKs/checks protect structural integrity; no raw-write surface exists in CLA-410 |
| Generated columns or checks behave differently on SQLite | MySQL 8.4 is mandatory for migration/schema tests |
| Module enablement accidentally discovers operations | Minimal provider and explicit absence tests |
| Implementation exceeds reviewer capacity | Pause under `ask-on-risk` before apply; choose review strategy then |

## Acceptance traceability

| Spec area | Design mechanism |
|---|---|
| Inert discovery | Minimal provider, enabled status, no operational files, inertness tests |
| Process/notice/lot separation | Distinct root, immutable notices, stable lots, immutable lot revisions |
| Source identity | Binary opaque IDs and source/context composite unique keys |
| No inferred merges | No title/name unique keys; no matching service |
| Buyer provenance | Source-scoped buyer plus bounded evidence; nullable notice association |
| Evidence and timestamps | Notice provenance anchor, locator/hash, separate source/domain/app times |
| Unknown/pending/zero | Nullable numerics, explicit non-affirmative enums, no implicit histories |
| Feedback context | OpportunityExposure with context key, optional notice/lot, rank, time |
| Independent decisions | Three separate append-only tables, all Opportunity-subject only |
| Capability registry | Stable unique internal key; no source/evaluation relation |
| Commercial preference | Closed dimensions/types/scopes/dispositions; no threshold/history/evaluator |
| Digest safety | Encrypted optional details, inactive/unconfirmed defaults, zero seeds |
| CAFCA isolation | Local connection only, no Cafca imports/FKs/services |
| Reversible migrations | Six ordered owned migrations and DDL-safe MySQL rollback tests |
| Factories | One safe factory per model with explicit affirmative/unknown/zero states |

## Open implementation gates

There is no unresolved product decision blocking task planning. Apply remains blocked by:

1. explicit application implementation authorization; and
2. the `ask-on-risk` delivery decision because the forecast exceeds 400 changed lines.

Neither a chain strategy nor a size exception is selected in this design.
