# Scoring v1 (CLA-417 / OPP-006)

This specification defines the Opportunities module's first evaluation layer:
audited scoring parameters, a human-authored cost-assessment carrier,
evidence extraction with Gemini (quotes only, never numbers), and a
deterministic two-stage evaluator (evidence-only hard filter, then a weighted
score over separately reported axes) with explicit human relevance as the
primary signal. It adds no UI, no email, no scheduler and no automatic
dispatch. It depends on CLA-540 (`country_code`, `cpv_codes`,
`submission_deadline_at` on notices).

## Requirements

### Requirement S1: Scoring parameters are editable, versioned and audited

The minimum margin (initial 10,000 EUR), axis weights, technical rubric,
required cost categories, minimum preparation days and minimum evidence
coverage MUST be stored as append-only parameter rows with an origin, an
optional note and, for non-seed rows, the acting user's id snapshot. The
current value of a key is the latest row. Values MUST be validated per key.
Seeding MUST be idempotent and MUST NOT be registered anywhere automatic.

#### Scenario: A new minimum margin row changes the next evaluation only

- GIVEN the seeded `min_margin` of 10,000 EUR and an evaluation E1 that used it
- WHEN a backoffice-origin row sets `min_margin` to 15,000 EUR with an actor snapshot
- AND the same opportunity is evaluated again
- THEN the new evaluation's `parameters_snapshot` references the 15,000 row
- AND E1 is unchanged and still references the 10,000 row

#### Scenario: A backoffice change without an actor is rejected

- WHEN a parameter row with `origin = backoffice` and no `actor_user_id_snapshot` is saved
- THEN it SHALL be rejected

### Requirement S2: Costs exist only as explicit, evidenced human input

A cost assessment MUST be an append-only record per opportunity whose lines
each declare a category, whether it applies, and — when it applies — an
amount and currency; a line that does not apply MUST carry an explicit note.
The system MUST NOT estimate, default or infer any cost.

#### Scenario: Missing categories keep profitability unknown

- GIVEN a notice with a known EUR value above the threshold
- AND a cost assessment covering `execution` and `transport` only
- WHEN the opportunity is evaluated
- THEN `profitability_status` SHALL be `unknown_needs_review`
- AND `estimated_margin_amount` SHALL be null
- AND a `cost_assessment_required` flag SHALL name the missing categories

### Requirement S3: Extraction produces categorical claims with verbatim evidence

The extractor MUST request a JSON response constrained by a schema, with
temperature 0 and a fixed seed, and MUST return only categorical claims
(site type, brands, mandatory requirements, services, execution country,
deadline) each with a verbatim quote. Any claim whose quote is not a
substring of the input text MUST be dropped and counted. A succeeded
extraction with the same input hash MUST be reused instead of calling the
model again.

#### Scenario: A fabricated quote is dropped

- GIVEN a recorded response containing a mandatory requirement whose `evidence` does not occur in the notice text
- WHEN the extraction is validated
- THEN that claim SHALL be absent from `claims`
- AND `dropped_claims_count` SHALL be 1

#### Scenario: The same input is not sent twice

- GIVEN a succeeded extraction for a notice
- WHEN extraction is requested again for the same title and description
- THEN no HTTP request SHALL be sent
- AND the existing extraction SHALL be reused

### Requirement S4: An AI error is never presented as a satisfactory evaluation

A failed or unavailable extraction MUST be recorded with its status and error
summary, and the resulting evaluation MUST have tier `incomplete`,
`fit_score = null` and `ai_status ≠ succeeded`.

#### Scenario: HTTP 500 from the model

- GIVEN the model endpoint answers 500 for every attempt
- WHEN the opportunity is evaluated
- THEN the extraction status SHALL be `failed`
- AND the evaluation tier SHALL be `incomplete` with a null `fit_score`

#### Scenario: Missing service-account token

- GIVEN no access token can be obtained
- THEN the extraction status SHALL be `unavailable` and no HTTP request SHALL be sent

### Requirement S5: Elimination requires explicit evidence and an explicit rule

The hard filter MUST eliminate only when (a) the notice country is declared
`excluded` in active commercial preferences, or (b) an extracted mandatory
requirement maps to a capability whose verification status is
`NOT_AVAILABLE`. `UNKNOWN`/`PARTIALLY_VERIFIED` capabilities and unrecognized
requirements MUST produce review flags, not elimination. A null country MUST
NOT eliminate.

#### Scenario: Excluded country

- GIVEN an active global preference excluding `FR`
- AND a notice with `country_code = FR`
- WHEN evaluated
- THEN tier SHALL be `eliminated` and `hard_filter` SHALL record the rule and the country

#### Scenario: Unknown capability only flags

- GIVEN an extracted requirement "VCA*" and a registry entry `vca_certification` with status `UNKNOWN`
- WHEN evaluated
- THEN tier SHALL NOT be `eliminated`
- AND a `verify_capability_before_bid` flag SHALL reference `vca_certification`

### Requirement S6: Unknown never becomes zero or a guarantee

Each axis MUST report whether it is known. Unknown axes MUST be excluded from
both numerator and denominator of the score and reflected in
`evidence_coverage`. Profitability MUST be `value_below_threshold` only when
the published value in the threshold currency is below the threshold,
`meets_threshold`/`below_threshold` only with a complete cost assessment, and
`unknown_needs_review` otherwise. Values in another currency MUST be treated
as unknown.

#### Scenario: Sports facility with brand evidence and no costs gets no invented margin

- GIVEN a notice whose extraction shows `site_type = sports_facility` and a `Musco` brand quote, a known EUR value, and no cost assessment
- WHEN evaluated
- THEN the technical axis basis SHALL include `preferred_segment`
- AND `profitability_status` SHALL be `unknown_needs_review`
- AND `estimated_margin_amount` SHALL be null

#### Scenario: Remote work with unfavourable evidenced costs shows risk

- GIVEN a notice with value 40,000 EUR and a complete cost assessment totalling 38,000 EUR
- WHEN evaluated with `min_margin` 10,000 EUR
- THEN `profitability_status` SHALL be `below_threshold`
- AND `estimated_margin_amount` SHALL be 2,000.0000
- AND an `economic_risk` flag SHALL be present

### Requirement S7: Explicit relevance is primary; No Bid and Lost are not negatives

The latest `Feedback` on the opportunity MUST set `relevance_override`:
`relevant` ranks first within its tier; `irrelevant` sets tier
`deprioritized` without hiding or nulling the score. `PursuitDecision`
`no_bid` and `CommercialOutcome` `lost` MUST NOT change any axis, score or
tier and MUST appear only as context flags.

#### Scenario: A price loss does not lower relevance

- GIVEN two opportunities with identical inputs, one with a `lost` outcome and a `no_bid` decision
- WHEN both are evaluated
- THEN their `fit_score`, axes and tier SHALL be identical
- AND the second SHALL carry `context_only` flags naming the outcome and decision

### Requirement S8: Same inputs, parameters and version produce the same evaluation

The evaluator MUST compute a canonical input hash and MUST NOT create a
second evaluation for the same notice and hash; the returned values MUST be
identical.

#### Scenario: Re-evaluation is a no-op

- GIVEN an evaluation exists for a notice
- WHEN the evaluator runs again with identical inputs on the same day
- THEN the evaluation count for that notice SHALL remain 1

### Requirement S9: Every evaluation records the parameters it used

`parameters_snapshot` MUST reference the parameter row id for every key read,
and evaluations MUST be append-only.

#### Scenario: Mutating a stored evaluation is rejected

- WHEN `fit_score` of an existing evaluation is updated
- THEN a `LogicException` SHALL be raised

### Requirement S10: Queued but not scheduled

`EvaluateOpportunityJob` MUST be dispatchable, MUST NOT appear on the
scheduler and MUST NOT be dispatched from any provider or boot path.

#### Scenario: No automatic trigger

- WHEN `schedule:list` and the module provider are inspected
- THEN the job SHALL be absent from both

### Requirement S11: Tests never call the live model

All automated tests MUST run against recorded fixtures with faked HTTP; the
offline eval set MUST exercise validator and rubric without network access.

#### Scenario: Suite runs offline

- WHEN the scoring tests run with HTTP faked and no network
- THEN all assertions SHALL pass
