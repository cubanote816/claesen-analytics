# CLA-417 — Scoring v1 (reglas + Gemini, explicable) — OPP-006

## Proposal

Add a deterministic, explainable evaluation layer to the Opportunities module
that prioritizes opportunities which are relevant to Claesen and potentially
profitable, without predicting awards and without confusing published
contract value with margin. The layer has three parts:

1. **Audited scoring parameters** (initial minimum margin 10,000 EUR,
   axis weights, cost-sufficiency rules), editable later from the backoffice,
   versioned append-only, and recorded on every evaluation.
2. **Evidence extraction with Gemini** (existing Vertex auth) that returns
   categorical claims with verbatim quotes — never numbers — and whose failure
   is recorded as failure, never as a satisfactory evaluation.
3. **A two-stage evaluator**: a non-compensatory hard filter (only on explicit
   evidence + explicit rule) followed by a weighted score over four separate
   axes (technical fit, eligibility, economic attractiveness, temporal
   viability), with explicit human relevance feedback as the primary signal.

Everything is persisted append-only, computed in PHP from recorded inputs, and
reproducible: same inputs + same version + same parameters ⇒ same result.

## Problem

CLA-410/411/412/413 give the module verified capabilities and two real
connectors, but nothing ranks what is ingested. The originating ticket
accumulated several rounds of requirements; the prevailing blocks (2026-09-10)
require:

- a minimum estimated profit of **10,000 EUR per opportunity after all
  relevant costs** (execution, transport, machinery, lodging, per diem,
  financing), as an editable, audited configuration — not a constant;
- **never fabricating** costs or benefits: insufficient inputs ⇒ "profitability
  unknown, request review";
- separating technical fit, eligibility, economic attractiveness and temporal
  viability; eliminating only with explicit evidence/rule (uncertainty is not
  non-compliance);
- explicit relevance feedback as the primary signal; No Bid / Lost are not
  automatic negatives; no ERP history required;
- a deterministic, explainable calculation with fixed tests; listwise ranking,
  weight-stability intervals, `laravel/ai` and Pest evals are optional, not
  dependencies; no library changes without design/GO;
- weights, thresholds, immediate-alert criterion and rank/score combination
  were left pending and must not be silently auto-tuned.

## Research (verified 2026-09-15)

Verified against the repository and primary sources, not assumed:

- **Foundation data gap.** `opportunities_notices` and `opportunities_buyers`
  persist no country, no CPV codes and no submission deadline (only title,
  description, `value_amount`/`value_currency`, status, dates, source). The
  connectors receive country and CPV from TED (`buyer-country`,
  `classification-cpv`) and TenderNed (`parties[].address.countryName`,
  `tender.classification.id`) but discard them; the TED job requests no deadline
  field. Resolved by a separate prerequisite ticket **CLA-540** (additive
  columns `country_code`, `cpv_codes`, `submission_deadline_at`) that blocks
  this one. This design consumes those columns and treats them as unknown when
  null.
- **`CommercialPreference` cannot hold the threshold.** It is bounded by DB
  CHECKs to `geography_country`/`procurement_category` with
  `preferred`/`excluded`. The 10,000 EUR threshold, weights and cost rules need
  a dedicated, versioned parameter store.
- **`GeminiService::generateStructuredResponse()` returns `[]` on any
  failure** (missing token, HTTP error, exception, unparsable JSON) and sets no
  response schema. Callers cannot distinguish "AI failed" from "empty result",
  which directly conflicts with the acceptance criterion "an AI error is never
  presented as a satisfactory evaluation". The extractor therefore uses the
  existing service-account auth (`GoogleServiceAccountAuthService`) and endpoint
  configuration but its own explicit-status HTTP call.
- **Vertex structured output**, verified in the official discovery document
  (`aiplatform.googleapis.com/$discovery/rest?version=v1`,
  `GoogleCloudAiplatformV1GenerationConfig`): `responseMimeType`
  (`application/json`), `responseSchema` (subset of OpenAPI 3.0 schema object)
  and `seed` ("mostly deterministic" for the same prompt and parameters).
- **Semantic cache in this repo is caller-side** (`md5` of the payload stored
  with the result: `ProjectAiPayload`, `BudgetAssistantService`), not inside
  `GeminiService`. This design replicates the pattern with a `sha256` input
  hash stored on each extraction and each evaluation.
- **All three AI providers are already configured** (`config/services.php`:
  Gemini via Vertex service account — org policy blocks simple API keys,
  CLA-407; Anthropic `claude-sonnet-5`; OpenAI). Provider choice for v1:
  **Gemini**, because the ticket and the Fase 0 plan specify it and its auth
  already complies with org policy. Quality between providers is not assumed:
  the extractor sits behind an interface with a recorded offline eval set so a
  side-by-side comparison (the CLA-440 method) is a later adapter change, not a
  redesign. Confirmed with the user 2026-09-15.
- **Foundation signals available today**: `Feedback.assessment`
  (`relevant`/`irrelevant`, per exposure), `PursuitDecision.state`
  (`unknown`/`pending`/`bid`/`no_bid`), `CommercialOutcome.state`
  (`unknown`/`not_yet_known`/`won`/`lost`), `CapabilityRegistryEntry`
  (`verification_status` VERIFIED/PARTIALLY_VERIFIED/UNKNOWN/NOT_AVAILABLE with
  `evidence_ref`), `CommercialPreference` (preferred/excluded country or
  category).
- **Fase 0 research (docs/oportunities/estado-arte-ranking-bidnobid.md)**
  recommends exactly: hard filter before the weighted sum (compensability
  risk), weights labelled "declared by management, not statistically derived",
  weight-stability intervals once the team trusts the ranking, and no
  learning-to-rank/IPS with the current data volume.

## Objectives

- Persist an auditable evaluation per notice revision with the parameters
  version, inputs hash, hard-filter results, per-axis breakdown, score, tier
  and profitability status.
- Make the 10,000 EUR threshold (and the other declared parameters) editable
  without code changes and traceable on every evaluation that used them.
- Never turn unknown into zero or into a guarantee: unknown axes are excluded
  from the denominator and surfaced as evidence coverage + review flags.
- Eliminate only on explicit evidence and explicit rule; UNKNOWN capabilities
  and unrecognized requirements produce review flags, not elimination.
- Keep the LLM to evidence extraction with verbatim quotes; the number is
  always computed in PHP.
- Reproducibility and idempotency by input hash; no scheduler, no automatic
  dispatch, no UI, no email.

## Scope

### Scoring parameters (`opportunities_scoring_parameters`)

Append-only versioned rows `{key, value (JSON), origin, actor, note,
effective_from}`. Current value of a key = latest row. Keys and initial values
(a management hypothesis, editable, labelled as such):

| key | initial value | meaning |
|---|---|---|
| `min_margin` | `{"amount":"10000.00","currency":"EUR"}` | minimum estimated profit after relevant costs |
| `axis_weights` | `{"technical_fit":50,"economic_attractiveness":30,"temporal_viability":20}` | weighted-sum weights (sum 100) |
| `technical_fit_rubric` | `{"cpv_in_scope":60,"verified_capability_match":25,"preferred_segment":15}` | points inside the technical axis; `preferred_segment` (sports facility + Musco/Philips evidence) is declared, editable and may be set to 0 — it is not a hidden fixed bonus |
| `required_cost_categories` | `["execution","transport","lodging","per_diem"]` | categories that must be covered (amount or explicit "not applicable") before a margin is estimated; `machinery` and `financing` count when provided |
| `min_preparation_days` | `14` | days to deadline below which temporal viability is at risk |
| `min_evidence_coverage` | `0.5` | share of total weight that must rest on known evidence for a `scored` tier |

A seeder populates the initial rows with `origin = seed`; it is not registered
anywhere automatic (same rule as `OpportunityCapabilityRegistrySeeder`).

### Cost assessments (`opportunities_cost_assessments`)

Append-only, per opportunity, human-authored (UI arrives with CLA-418): lines
`{category, applicability: applies|not_applicable, amount, currency,
evidence_locator, note}`. A margin is estimated only when the notice value is
known in the threshold currency **and** every required category is covered by
an amount or an explicit `not_applicable`; otherwise profitability is
`unknown_needs_review`. Absent lines are never treated as zero.

### Evidence extraction (`opportunities_notice_extractions`)

`NoticeEvidenceExtractor` contract + `GeminiNoticeEvidenceExtractor`
(Vertex `responseSchema`, `temperature 0`, fixed `seed`). Output is a closed
set of categorical claims, each with a verbatim `evidence` quote that PHP
verifies is a substring of the input text; unsupported claims are dropped and
counted. Rows record `status` (`succeeded`/`failed`/`unavailable`),
`input_hash`, `model_identifier`, `response_sha256`, `error_summary`. A
succeeded row with the same `input_hash` is reused (semantic cache).

### Evaluator and evaluations (`opportunities_evaluations`)

`OpportunityEvaluator` builds the input (notice + CLA-540 columns +
preferences + capability registry + latest cost assessment + latest feedback
+ extraction), computes `input_hash`, and:

1. **Hard filter** (non-compensatory, evidence-only): `excluded_country`
   (notice `country_code` ∈ `CommercialPreference` excluded), and
   `unavailable_mandatory_capability` (extracted mandatory requirement whose
   registry entry is `NOT_AVAILABLE`). `UNKNOWN`/`PARTIALLY_VERIFIED` or
   unrecognized requirements ⇒ review flag, not elimination. Null country ⇒
   unknown, not excluded.
2. **Axes** (each returns points 0–100 or `unknown`, plus its basis):
   technical fit, economic attractiveness, temporal viability. Eligibility is
   reported as flags (it is the hard filter plus review flags), not points.
3. **Score**: `fit_score = Σ(points_i × w_i) / Σ(w_i | axis i known) × 1`,
   `evidence_coverage = Σ(w_i | known) / Σ(w_i)`. Unknown axes never add or
   subtract points.
4. **Explicit relevance** (primary signal, override not weight): latest
   `Feedback` `relevant` ⇒ `relevance_override = relevant` and ranks above
   non-overridden; `irrelevant` ⇒ tier `deprioritized` (never hidden).
   `PursuitDecision` and `CommercialOutcome` are recorded as context only and
   never lower the score.
5. **Tier**: `eliminated` | `incomplete` (AI failed/unavailable) |
   `needs_review` (coverage below `min_evidence_coverage` or open review
   flags) | `scored` | `deprioritized`.
6. **Profitability status**: `value_below_threshold` (published value <
   threshold: profit cannot exceed revenue), `meets_threshold` /
   `below_threshold` (only with a complete cost assessment), otherwise
   `unknown_needs_review`; foreign currency ⇒ unknown (no conversion invented).

The evaluation stores `parameters_snapshot` (ids of the parameter rows used),
`scoring_version` (code constant `v1`), `hard_filter`, `axes`, `flags`,
`fit_score`, `evidence_coverage`, `tier`, `profitability_status`,
`estimated_margin_amount/currency`, `ai_status`, `input_hash`. Same
`(notice, input_hash)` ⇒ no new row.

### Job

`EvaluateOpportunityJob(int $opportunityId)`: queueable, evaluates the latest
notice revision, not scheduled, not dispatched automatically.

## Non-goals

- No listwise LLM ranking, no weight-stability intervals, no immediate-alert
  criterion, no rank/score combination beyond "tier, then override, then
  score" — all explicitly pending in the ticket.
- No UI (CLA-418), no digest block (CLA-419), no document download or
  extraction from tender documents (CLA-421).
- No cost estimation by the system: costs come only from human-authored
  assessments with evidence.
- No currency conversion, no CPV catalogue, no country/EU lists beyond the
  existing `CommercialPreference` declarations.
- No `laravel/ai`, no `pest-plugin-evals`, no new Composer dependency. The
  offline eval set is plain fixtures + a PHPUnit test guarded to run only when
  explicitly requested.
- No changes to `Modules/Intelligence/Services/GeminiService.php`; only its
  auth service and endpoint config are reused.
- No scheduler registration, no automatic dispatch, no live Gemini call in
  automated tests.

## Acceptance outcomes

Directly mapping the ticket's acceptance list:

- A sports-facility notice with Musco/Philips evidence and no cost assessment
  gets `profitability_status = unknown_needs_review` and no
  `estimated_margin_amount` (no invented margin); the preferred-segment
  evidence appears in the technical axis basis only.
- A remote notice with a complete, unfavourable cost assessment (costs ≥
  value) gets `profitability_status = below_threshold`, an economic-risk flag
  and low economic points.
- An opportunity with `CommercialOutcome = lost` or `PursuitDecision =
  no_bid` scores identically to the same inputs without them.
- Two runs with identical inputs, parameters and version produce one
  evaluation row and identical values (idempotent by `input_hash`).
- A failed/unavailable extraction yields `ai_status ≠ succeeded`, tier
  `incomplete`, `fit_score = null` — never a satisfactory score.
- Changing `min_margin` from the parameter store (new row) changes the next
  evaluation without code changes; the previous evaluation keeps its own
  `parameters_snapshot` untouched.
- A notice whose country is in the excluded preferences is `eliminated` with
  the rule and evidence recorded; a notice with unknown country is not.
- A mandatory requirement whose capability is `UNKNOWN` produces a review flag,
  not elimination; one whose capability is `NOT_AVAILABLE` eliminates.

## Measurable success

- New tests cover every requirement in `specs/scoring-v1/spec.md`; the
  Opportunities suite stays green (currently 192/192 before CLA-540).
- Zero live network calls in automated tests; extractor fixtures recorded.
- `pint --test` clean on touched files; migrations reversible
  (`MigrationOwnershipTest` extended).

## Dependencies

- **CLA-540** (notice enrichment) — must land first; this change reads
  `country_code`, `cpv_codes`, `submission_deadline_at`.
- CLA-411 capability registry keys and verification statuses; CLA-410
  preferences, feedback, decisions, outcomes; CLA-412/413 as data producers.
- Existing `GoogleServiceAccountAuthService` and `config('services.gemini')`.

## Risks and mitigations

| Risk | Mitigation |
|---|---|
| LLM invents a requirement or brand | Every claim must carry a verbatim quote verified as a substring of the input; otherwise dropped and counted. |
| Weights presented as truth | Stored as parameters with `origin`, `note`, actor; UI (later) must label them "declared by management, subject to review". |
| Threshold change rewrites history | Append-only parameters and evaluations; each evaluation snapshots the parameter ids it used. |
| AI outage silently degrades ranking | `ai_status` + tier `incomplete`; no score emitted. |
| Review budget (~2,000 lines) | Chained work units with a commit and GO each; ask-on-risk. |
| Value semantics differ per source (lot vs. total, estimates) | `value_below_threshold` is the only value-only inference (profit ≤ revenue); everything else needs a cost assessment. |

## Rollback

Three additive migrations (`down()` drops the four new tables); remove the
services, job, seeder, fixtures and tests. No existing column changes.

## Alternatives considered

- **LLM emits numeric `score_breakdown`** (original note): rejected — numbers
  from the model are neither reproducible nor evidence-backed; categorical
  claims + PHP rubric keep the number deterministic.
- **Extend `GeminiService`** with a schema-aware method: rejected for v1 to
  avoid a collateral change in `Modules/Intelligence`; reusing its auth and
  config gives the same compliance without touching the lossy wrapper.
- **Threshold as a `CommercialPreference`**: impossible under its CHECKs.
- **Treat unknown axes as 0 points**: rejected — converts uncertainty into
  penalty, contrary to the ticket.
- **Feedback as a weighted axis**: rejected — the ticket makes explicit
  relevance the primary signal; an override layer expresses that honestly.
- **Rules-only v1 (defer Gemini)**: viable, but eliminatory requirements live
  in free text; without extraction the hard filter would be country-only.

## Delivery and review gate

Estimated 1,800–2,200 added lines across 3 migrations, 4 models, enums, ~10
services/rules, 1 job, 1 seeder, fixtures and tests. Well above the 400-line
budget ⇒ four chained work units (`tasks.md`), each with its own commit and
GO, `ask-on-risk`.

## References

- Linear CLA-417 (prevailing blocks 2026-09-10), CLA-540 (prerequisite).
- `docs/oportunities/estado-arte-ranking-bidnobid.md` §3.2, §5;
  `docs/oportunities/fase0-opportunities-module.md` §2.3.
- Vertex AI discovery document `GoogleCloudAiplatformV1GenerationConfig`
  (`responseMimeType`, `responseSchema`, `seed`).
- `openspec/changes/opportunities-foundation/design.md` (append-only and
  provenance conventions).
