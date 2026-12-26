# CLA-417 — Design: Scoring v1 (reglas + Gemini, explicable)

## Context

The module has verified capabilities (CLA-411), two connectors (CLA-412/413)
and, after CLA-540, notices with `country_code`, `cpv_codes` and
`submission_deadline_at`. Nothing evaluates or ranks them. The ticket's
prevailing requirements (2026-09-10) demand a deterministic, explainable,
non-fabricating evaluation with an editable, audited minimum-margin threshold.

Decisions confirmed with the user on 2026-09-15: prerequisite enrichment as a
separate ticket (CLA-540); an append-only cost-assessment carrier in v1;
Gemini (existing Vertex auth) as evidence extractor behind an interface;
initial weights proposed here as an editable management hypothesis.

## Architecture (two stages, four axes, one override)

```
notice (+CLA-540 columns) ─┐
preferences (excluded/preferred) ─┤
capability registry ─┤                     ┌─ hard filter (evidence-only) ─ eliminated?
latest cost assessment ─┼─► EvaluationInput ─┤
latest feedback ─┤        (+ input_hash)    └─ axes: technical / economic / temporal
extraction (claims) ─┘                            └─ weighted sum over KNOWN axes
                                                     └─ relevance override ─ tier ─ persist
```

Everything in the box is pure PHP over recorded inputs. The only external
call is the extraction, which is recorded and cached by hash before the
evaluator runs.

## Schema

Three additive, reversible migrations, one per work unit that adds tables:
`100000` configuration (parameters, cost assessments), `100001` extractions,
`100002` evaluations.

### `2026_09_15_100000_create_opportunities_scoring_configuration_tables.php`

`opportunities_scoring_parameters` (append-only, versioned)

| column | type | notes |
|---|---|---|
| id | bigint | |
| key | string 64, utf8mb4_bin | one of `ScoringParameterKey` |
| value | json | shape validated per key in the model saving guard |
| origin | string 16 | CHECK `seed`/`backoffice`/`system` |
| note | string 2000 nullable | reason for the change |
| actor_user_id | FK users nullable, nullOnDelete | |
| actor_user_id_snapshot | unsigned bigint nullable | CHECK `origin = 'seed' OR actor_user_id_snapshot IS NOT NULL` |
| effective_from | datetime | |
| created_at | datetime | |

Index `(key, effective_from, id)`. "Current" value of a key = latest
`effective_from`, then `id`. Uses `GuardsAppendOnlyRecords`.

`opportunities_cost_assessments` (append-only, per opportunity)

| column | type | notes |
|---|---|---|
| id | bigint | |
| opportunity_id | FK, restrictOnDelete | |
| lines | json | array of `{category, applicability, amount, currency, evidence_locator, note}` — validated in the model guard (see below) |
| rationale | string 2000 nullable | |
| evidence_locator | string 1024 nullable | overall source (offer, quote, prior project) |
| actor_user_id | FK users nullable, nullOnDelete | |
| actor_user_id_snapshot | unsigned bigint NOT NULL | human-authored in v1 |
| assessed_at | datetime | |
| created_at | datetime | |

Line validation (`CostAssessment::booted()` saving guard, `LogicException`):
`category` ∈ `CostCategory` (`execution`, `transport`, `machinery`,
`lodging`, `per_diem`, `financing`, `other`); no duplicate category;
`applicability` ∈ `applies`/`not_applicable`; when `applies`: `amount` is a
non-negative decimal string and `currency` matches `^[A-Z]{3}$`; when
`not_applicable`: `amount`/`currency` null and `note` required (the explicit
reason is the evidence that it is not a silent zero).

### `2026_09_15_100001_create_opportunities_notice_extractions_table.php`

`opportunities_notice_extractions` (append-only, AI evidence)

| column | type | notes |
|---|---|---|
| id | bigint | |
| opportunity_notice_id | FK, restrictOnDelete | |
| extractor | string 32 | `gemini` |
| extractor_version | string 16 | prompt + schema version, `v1` |
| input_hash | char 64 | sha256(extractor_version + normalized title + description) |
| status | string 16 | CHECK `succeeded`/`failed`/`unavailable` |
| claims | json nullable | CHECK `status <> 'succeeded' OR claims IS NOT NULL` |
| dropped_claims_count | unsigned smallint default 0 | claims whose quote was not a substring |
| model_identifier | string 128 nullable | e.g. `gemini-2.5-flash` |
| response_sha256 | char 64 nullable | hash of the raw model text, not the text itself |
| error_summary | string 500 nullable | CHECK `status = 'succeeded' OR error_summary IS NOT NULL` |
| cache_key | virtual string | `IF(status='succeeded', CONCAT(extractor,':',extractor_version,':',input_hash), NULL)`, **unique** (NULLs ignored ⇒ failed rows never collide, succeeded rows are the cache) |
| extracted_at, created_at | datetime | |

### `2026_09_15_100002_create_opportunities_evaluations_table.php`

`opportunities_evaluations` (append-only)

| column | type | notes |
|---|---|---|
| id | bigint | |
| opportunity_id | FK, restrictOnDelete | |
| opportunity_notice_id | FK, restrictOnDelete | + composite FK `(opportunity_notice_id, opportunity_id)` → `opportunities_notices(id, opportunity_id)` (same consistency pattern as pursuit decisions) |
| scoring_version | string 16 | code constant `v1` |
| parameters_snapshot | json | `{key: parameter_row_id}` for every key read |
| notice_extraction_id | FK nullable, restrictOnDelete | |
| cost_assessment_id | FK nullable, restrictOnDelete | |
| input_hash | char 64 | sha256 over the canonical `EvaluationInput` (see Determinism) |
| tier | string 16 | CHECK `eliminated`/`incomplete`/`needs_review`/`scored`/`deprioritized` |
| hard_filter | json | `[{rule, result: pass|fail|flag|unknown, evidence}]` |
| axes | json | `{technical_fit: {...}, economic_attractiveness: {...}, temporal_viability: {...}}` each `{points: int|null, known: bool, basis: [{code, params, evidence}]}` |
| flags | json | `[{code, params, evidence}]` review flags |
| relevance_override | string 16 nullable | CHECK `relevant`/`irrelevant` |
| fit_score | decimal(5,2) nullable | CHECK 0–100; CHECK `tier NOT IN ('eliminated','incomplete') OR fit_score IS NULL`; CHECK `tier IN ('eliminated','incomplete') OR fit_score IS NOT NULL` |
| evidence_coverage | decimal(4,3) nullable | share of total weight on known axes, 0–1 |
| profitability_status | string 32 | CHECK `unknown_needs_review`/`value_below_threshold`/`below_threshold`/`meets_threshold` |
| estimated_margin_amount | decimal(19,4) nullable | CHECK set ⇔ `profitability_status IN ('below_threshold','meets_threshold')` |
| estimated_margin_currency | char 3 nullable | |
| ai_status | string 16 | CHECK `succeeded`/`failed`/`unavailable`/`not_requested` |
| evaluated_at, created_at | datetime | |

Unique `(opportunity_notice_id, input_hash)` — the idempotency/cache key.

## Code layout (all under `Modules/Opportunities`)

```
Enums/ScoringParameterKey.php        min_margin | axis_weights | technical_fit_rubric |
                                     required_cost_categories | min_preparation_days | min_evidence_coverage
Enums/CostCategory.php               execution | transport | machinery | lodging | per_diem | financing | other
Enums/EvaluationTier.php             eliminated | incomplete | needs_review | scored | deprioritized
Enums/ProfitabilityStatus.php        unknown_needs_review | value_below_threshold | below_threshold | meets_threshold
Enums/ExtractionStatus.php           succeeded | failed | unavailable
Models/ScoringParameter.php          append-only; per-key value validation
Models/CostAssessment.php            append-only; line validation
Models/NoticeExtraction.php          append-only
Models/OpportunityEvaluation.php     append-only
Scoring/ScoringParameters.php        read model: current()->minMargin(), ->axisWeights(), ... + snapshot()
Scoring/EvaluationInput.php          immutable DTO + canonical hash
Scoring/Extraction/NoticeEvidenceExtractor.php        interface: extract(OpportunityNotice): ExtractionResult
Scoring/Extraction/ExtractionResult.php               status, claims, model, responseSha256, error
Scoring/Extraction/ClaimsSchema.php                   responseSchema (OpenAPI subset) + version
Scoring/Extraction/ClaimsValidator.php                substring check, enum check, dropped count
Scoring/Extraction/RequirementKeyMap.php              closed synonym table → capability keys
Scoring/Extraction/GeminiNoticeEvidenceExtractor.php  Vertex call with responseSchema, temperature 0, seed
Scoring/Extraction/GeminiStructuredClient.php         auth (GoogleServiceAccountAuthService) + explicit-status HTTP
Scoring/Rules/HardFilterRule.php (interface) · ExcludedCountryRule · UnavailableMandatoryCapabilityRule
Scoring/Axes/AxisScorer.php (interface) · TechnicalFitScorer · EconomicAttractivenessScorer · TemporalViabilityScorer
Scoring/OpportunityEvaluator.php     orchestration + persistence
Jobs/EvaluateOpportunityJob.php
database/seeders/OpportunityScoringParameterSeeder.php
tests/Fixtures/gemini/extraction-*.json  (recorded responses)
tests/Fixtures/scoring/eval-set/*.json   (offline eval set, ≥10 labelled notices)
```

## Extraction contract (`extractor_version = v1`)

Prompt: system instruction stating that every claim must quote the source
text verbatim, that unknown is a valid answer, and that no numbers, scores or
recommendations are wanted. User content: `title` + `description` (bounded to
a fixed byte budget; overflow truncated and flagged `truncated_input`).

`responseSchema` (OpenAPI subset, verified against the Vertex discovery doc):

```json
{
  "type": "object",
  "required": ["site_type", "brands", "mandatory_requirements", "services"],
  "properties": {
    "site_type": {"type": "object", "required": ["value"],
      "properties": {"value": {"type": "string", "enum": ["sports_facility", "public_road", "building", "industrial", "other", "unknown"]},
                     "evidence": {"type": "string", "nullable": true}}},
    "brands": {"type": "array", "items": {"type": "object", "required": ["brand", "evidence"],
      "properties": {"brand": {"type": "string"}, "evidence": {"type": "string"}}}},
    "mandatory_requirements": {"type": "array", "items": {"type": "object", "required": ["requirement", "evidence"],
      "properties": {"requirement": {"type": "string"}, "evidence": {"type": "string"}}}},
    "services": {"type": "array", "items": {"type": "object", "required": ["capability_key", "evidence"],
      "properties": {"capability_key": {"type": "string", "enum": ["<registry keys>"]}, "evidence": {"type": "string"}}}},
    "execution_country": {"type": "object", "properties": {"value": {"type": "string", "nullable": true}, "evidence": {"type": "string", "nullable": true}}},
    "submission_deadline": {"type": "object", "properties": {"value": {"type": "string", "nullable": true}, "evidence": {"type": "string", "nullable": true}}}
  }
}
```

`services[].capability_key` enum = the 15 verified keys from
`OpportunityCapabilityRegistrySeeder` (e.g. `sports_field_lighting`,
`led_modernization_retrofit`, `lighting_masts_structures`, …).
`mandatory_requirements[].requirement` is free text mapped by
`RequirementKeyMap` (closed table: `VCA`/`VCA*`/`VCA**` → `vca_certification`,
`omzet`/`chiffre d'affaires`/`Umsatz`/`turnover` → `financial_capacity`,
`referenties`/`références`/`Referenzen`/`references` → `comparable_references_count`,
`verzekering`/`assurance`/`Versicherung`/`insurance` → `insurance_policies`);
anything unmapped stays as `unrecognized_requirement` (review flag, never
elimination).

`ClaimsValidator`: every `evidence` string must be a case-insensitive
substring of the normalized input text (whitespace-collapsed); otherwise the
claim is dropped and `dropped_claims_count` incremented. `site_type` with
`evidence = null` is coerced to `unknown`. Country values must match
`^[A-Z]{2}$`; deadline values must parse as ISO-8601 — otherwise dropped.

`GeminiStructuredClient` returns an explicit result (`status`, `text`,
`model`, `error`); `[]`/empty text is a `failed` extraction, not an empty
success. Missing token ⇒ `unavailable`. `temperature: 0`, fixed `seed`.
Retries: reuse the bounded-backoff policy of `TedClient` (429/5xx/timeout
only).

Extractions are looked up by `cache_key` before any call; a `succeeded` row
with the same `input_hash` is reused (semantic cache, deterministic replay).

## Hard filter (non-compensatory, evidence-only)

| rule | fail when | flag when | unknown when |
|---|---|---|---|
| `excluded_country` | `notice.country_code` ∈ `CommercialPreference` (`geography_country`, `excluded`, active, global or this source) | — | `country_code` null (extraction's `execution_country` may inform a flag `country_from_text_only`, never a fail) |
| `unavailable_mandatory_capability` | an extracted mandatory requirement maps to a registry key whose `verification_status = NOT_AVAILABLE` | mapped key is `UNKNOWN`/`PARTIALLY_VERIFIED` (`verify_capability_before_bid`), or unmapped (`unrecognized_requirement`) | no extraction (`ai_status ≠ succeeded`) |

Any `fail` ⇒ tier `eliminated`, `fit_score` null, axes still computed and
stored for transparency. Elimination requires the rule *and* the evidence to
be recorded in `hard_filter[]`.

## Axes (each returns `points` 0–100 or `known = false`)

**Technical fit** (rubric points from `technical_fit_rubric`, summed, capped
at 100):
- `cpv_in_scope`: any `cpv_codes` ∈ `TedCpvScope::CODES` (normalized). Null
  `cpv_codes` ⇒ this component unknown; if *all* components are unknown the
  axis is unknown.
- `verified_capability_match`: at least one extracted `services[]` key whose
  registry entry is `VERIFIED`. `PARTIALLY_VERIFIED` ⇒ half; `UNKNOWN` ⇒ 0 +
  flag.
- `preferred_segment`: `site_type = sports_facility` **and** a `brands[]`
  entry matching the closed brand list (`Musco`, `Philips`/`Signify`). Points
  come from the editable rubric (management hypothesis, may be set to 0). It
  is a preference signal, never a margin.
- `preferred_category` from `CommercialPreference` (`procurement_category`,
  `preferred`) is recorded in `basis` as context in v1 (no internal category
  code is assigned to notices yet).

**Economic attractiveness**:
- value null or `value_currency ≠ min_margin.currency` ⇒ unknown, flag
  `value_unknown` / `foreign_currency`.
- value < `min_margin.amount` ⇒ `profitability_status = value_below_threshold`
  (profit cannot exceed revenue), points 0, flag `economic_risk`.
- latest cost assessment complete (every `required_cost_categories` entry
  present as amount or explicit `not_applicable`, all amounts in the threshold
  currency) ⇒ `estimated_margin = value − Σ amounts` (including provided
  optional categories). `≥ min_margin` ⇒ `meets_threshold`, points scale
  linearly from 50 at the threshold to 100 at 3× the threshold; `<` ⇒
  `below_threshold`, points 0, flag `economic_risk` with the shortfall.
- value known, no complete assessment ⇒ `unknown_needs_review`, axis unknown
  (never 0), flag `cost_assessment_required`.

**Temporal viability**:
- `submission_deadline_at` null ⇒ unknown (extraction deadline, if any, only
  adds flag `deadline_from_text_only`).
- deadline past ⇒ points 0, flag `deadline_passed`.
- days remaining ≥ 2 × `min_preparation_days` ⇒ 100; between
  `min_preparation_days` and 2× ⇒ 60; below ⇒ 20 + flag `short_preparation`.

## Score, override, tier

```
known   = axes with known = true
score   = Σ(points_a × w_a for a in known) / Σ(w_a for a in known)
coverage= Σ(w_a for a in known) / Σ(w_a for all a)
```
No known axis ⇒ `fit_score = null`, tier `needs_review`.

Relevance override from the latest `Feedback` of the opportunity (by
`assessed_at`, then id): `relevant` ⇒ `relevance_override = relevant`;
`irrelevant` ⇒ tier `deprioritized` (score still stored, never hidden).
`PursuitDecision.state = no_bid` and `CommercialOutcome.state = lost` are
written to `flags` as `context_only` entries and change nothing.

Tier precedence: `eliminated` > `incomplete` (`ai_status ∈ failed,
unavailable`) > `deprioritized` > `needs_review` (`coverage <
min_evidence_coverage` or any non-context flag) > `scored`.

Ranking (consumed later by CLA-418/419): tier order `scored` →
`needs_review` → `deprioritized` → `incomplete` → `eliminated`; within a tier
`relevance_override = relevant` first, then `fit_score` desc, then
`evidence_coverage` desc.

## Determinism and idempotency

`EvaluationInput::hash()` = sha256 of a canonical JSON with sorted keys over:
`scoring_version`, parameter row ids, notice id + revision fields (`title`,
`description`, `value_amount`, `value_currency`, `country_code`, `cpv_codes`,
`submission_deadline_at`, `normalized_status`), active preference ids +
values, registry key → status map, latest cost assessment id, latest feedback
id + assessment, extraction id + `claims` hash, and the evaluation date
truncated to the day (temporal axis depends on "today"; the day boundary is
the declared granularity). Same hash ⇒ existing row returned, nothing written.

Parameter changes never rewrite history: a new parameter row changes the
next evaluation's `parameters_snapshot` and hash; earlier evaluations keep
theirs.

## Job

`EvaluateOpportunityJob(int $opportunityId)`: loads the latest notice
revision, ensures an extraction (cache or call), runs the evaluator in a
transaction. Not scheduled, not dispatched from any provider or boot path
(same `FetchTedNoticesJobTest` proofs).

## Testing

Strict TDD on the isolated MySQL 8.4 test database, serial. All AI calls are
`Http::fake()` against recorded fixtures.

- `ScoringParameterTest`: seeding is idempotent and unregistered; per-key
  shape validation; append-only guard; `current()` picks the latest;
  backoffice rows require an actor snapshot.
- `CostAssessmentTest`: line validation (categories, applies/not_applicable,
  currency), append-only.
- `NoticeEvidenceExtractionTest`: succeeded fixture ⇒ claims stored, quotes
  verified; a claim with a fabricated quote is dropped and counted; HTTP 500 /
  empty body / bad JSON ⇒ `failed`; missing token ⇒ `unavailable`; same input
  hash ⇒ no second HTTP call (`Http::assertSentCount(1)`); request carries
  `responseSchema`, `responseMimeType`, `temperature 0`, `seed`.
- `HardFilterTest`: excluded country eliminates with evidence; null country
  does not; `NOT_AVAILABLE` requirement eliminates; `UNKNOWN` flags only;
  unmapped requirement flags only.
- `AxisScorerTest`: fixed-case tables per axis, including every unknown path.
- `OpportunityEvaluatorTest` (the ticket's acceptance list): no invented
  margin for sports+brand without costs; unfavourable complete costs ⇒
  `below_threshold` + economic risk; `lost`/`no_bid` change nothing; identical
  inputs ⇒ one row, identical values; failed AI ⇒ `incomplete`, null score;
  new `min_margin` row changes the next evaluation and leaves the previous one
  untouched.
- `EvaluateOpportunityJobTest`: end to end on fixtures; not on
  `schedule:list`; no provider dispatch.
- `ScoringOfflineEvalTest`: runs the labelled eval set against the
  *validator + rubric* (no HTTP), asserting expected tiers/flags per notice.
  Provider comparison against live models is a manual, separately authorized
  step outside CI.
- `MigrationOwnershipTest` extended for the three new migrations.

## Tradeoffs

| Decision | Alternative | Why chosen |
|---|---|---|
| Categorical claims + verbatim quotes; PHP rubric | LLM emits numeric breakdown | Reproducible, evidence-backed, testable with fixed cases; quotes make fabrication detectable. |
| Unknown axes excluded from the denominator + coverage | Unknown = 0 points | Ticket forbids turning uncertainty into penalty or guarantee; coverage makes the gap visible. |
| Feedback as override layer | Feedback as a weighted axis | Ticket: explicit relevance is the primary signal; a weight would dilute it and hide it. |
| Own `GeminiStructuredClient` reusing auth/config | Extend `GeminiService` | Avoids a collateral change in Intelligence and the `[]`-on-error semantics; same compliance. |
| Preferred segment as an editable rubric parameter | Hardcoded bonus / no signal | Honors "no invented fixed bonus" while still expressing the declared preference; can be set to 0. |
| Cost assessment as JSON lines with strict model validation | Child table per line | Provenance per line is kept; one fewer table and FK set for a v1 human-authored input. |
| `value_below_threshold` as the only value-only inference | No inference without costs | Profit ≤ revenue is a fact, not an estimate; everything else needs a cost assessment. |
| Day-granular date in the hash | Exact timestamp | Temporal axis depends on today; day granularity keeps idempotency within a day and honesty across days. |
| Three migrations, one per table-adding work unit | One shared file edited across work units | Each work unit stays independently revertible; a committed migration is never edited by a later slice. |

## Rollout and rollback

Additive only. Rollback = `migrate:rollback` of the three migrations + removal
of the new classes/tests/fixtures. No connector, foundation or Intelligence
code changes.

## Acceptance traceability

| Spec requirement | Mechanism |
|---|---|
| S1 audited parameters | `ScoringParameter` + seeder + `ScoringParameters::snapshot()` |
| S2 cost evidence carrier | `CostAssessment` validation |
| S3 evidence extraction with quotes | `ClaimsValidator`, `NoticeExtraction` |
| S4 AI failure never satisfactory | `ai_status`, tier `incomplete`, CHECKs |
| S5 hard filter evidence-only | `HardFilterRule`s |
| S6 unknown never zero/guaranteed | axis `known` flag, coverage, profitability statuses |
| S7 explicit relevance primary; no_bid/lost neutral | override layer, `context_only` flags |
| S8 deterministic + idempotent | `EvaluationInput::hash()`, unique `(notice, input_hash)` |
| S9 threshold change traceable, history intact | append-only parameters + `parameters_snapshot` |
| S10 queued, not scheduled | job tests |
| S11 no live AI in tests | `Http::fake` + fixtures |
