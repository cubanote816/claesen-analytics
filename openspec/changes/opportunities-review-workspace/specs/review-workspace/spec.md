# Review workspace: OpportunityResource + feedback events (CLA-418 / OPP-007)

Adds a read-only `OpportunityResource` to the Filament admin panel plus three
append-only feedback actions on it. It adds no digest, no ranking/exploration
mechanism, no editable UI for `CommercialPreference` or the feedback reason
catalog, and no change to `PursuitState`/`CommercialOutcomeState`. It depends
on CLA-417 (evaluations to display) and CLA-410 (the append-only tables it
writes to); it does not depend on CLA-419 (digest/ranking).

## Requirements

### Requirement W1: Only super_admin/admin may access the resource

The system MUST restrict `OpportunityResource` navigation, direct URL access,
and every feedback action to users holding the `super_admin` or `admin`
role. All other roles and unauthenticated requests MUST be denied.

#### Scenario: Allowed roles can access

- GIVEN a user with role `super_admin` or `admin`
- WHEN they navigate to `OpportunityResource` or call `canAccess()`
- THEN access SHALL be granted

#### Scenario: Other roles and anonymous users are denied

- GIVEN a user with role `viewer`, `financial_manager`, `hr_manager`,
  `project_manager`, `technician`, or `client`, or no authenticated user at
  all
- WHEN they attempt to access `OpportunityResource` by navigation or direct
  route
- THEN access SHALL be denied

### Requirement W2: Relevance feedback is a 3-value, append-only record

The system MUST allow recording a relevance assessment of `relevant`,
`irrelevant`, or `not_sure` for an opportunity. Every submission MUST insert
a new `Feedback` row; no existing row MUST ever be updated or deleted.

#### Scenario: A new relevance assessment is recorded

- GIVEN an opportunity with no prior feedback
- WHEN an authorized user submits a relevance assessment
- THEN a new `Feedback` row SHALL be created with that assessment, the
  acting user, and a timestamp
- AND no existing `Feedback` row SHALL be modified

#### Scenario: A second, conflicting assessment is also recorded

- GIVEN an opportunity with one existing `Feedback` row
- WHEN a different authorized user submits a different relevance assessment
  for the same opportunity
- THEN a second `Feedback` row SHALL be created
- AND both rows SHALL remain readable and unmodified

### Requirement W3: Pursuit decisions and commercial outcomes stay
independent of relevance feedback

The system MUST record Bid/No-Bid decisions and Won/Lost outcomes as their
own append-only histories. Neither MUST create, mutate, or be inferred from
a `Feedback` row, and vice versa.

#### Scenario: A pursuit decision does not alter feedback

- GIVEN an opportunity with existing relevance feedback
- WHEN an authorized user records a Bid or No-Bid decision
- THEN a new `PursuitDecision` row SHALL be created
- AND every existing `Feedback` row SHALL remain unchanged

### Requirement W4: Won/Lost outcomes require evidence

The system MUST reject a Won or Lost commercial outcome submission that
lacks an `outcome_at` timestamp or lacks at least one evidence field
(`evidence_notice_id`, `evidence_locator`, or `evidence_sha256`), before it
reaches the database.

#### Scenario: Won without evidence is rejected

- GIVEN an authorized user submitting a Won outcome
- WHEN no evidence field and no `outcome_at` are provided
- THEN the submission SHALL be rejected with a field-level validation error
- AND no `CommercialOutcome` row SHALL be created

#### Scenario: Won with at least one evidence field succeeds

- GIVEN an authorized user submitting a Won outcome with `outcome_at` and at
  least one evidence field
- WHEN the submission is made
- THEN a new `CommercialOutcome` row SHALL be created

### Requirement W5: Feedback is linked to a reused review-queue exposure

The system MUST link every relevance `Feedback` row to an `OpportunityExposure`
of `context_type = review_queue` for that opportunity, reusing the same
exposure row across repeated feedback on the same opportunity rather than
creating a new exposure per submission.

#### Scenario: A second feedback click reuses the exposure

- GIVEN an opportunity already has one `review_queue` exposure from a prior
  feedback submission
- WHEN another feedback submission is made for the same opportunity
- THEN the new `Feedback` row SHALL reference the same existing exposure row
- AND no second exposure row SHALL be created for that opportunity

### Requirement W6: Discrepancies between reviewers are never silently
resolved

The system MUST show, for each of the three feedback axes independently, the
most recent value and the complete history of prior values. It MUST NOT
merge, average, or pick a winner among conflicting entries.

#### Scenario: Two conflicting feedback rows are both visible

- GIVEN two different authorized users have submitted different relevance
  assessments for the same opportunity
- WHEN the opportunity's history is viewed
- THEN both `Feedback` rows SHALL be visible in that axis's history
- AND the most recently submitted row SHALL be identified as the current
  value

### Requirement W7: Feedback events fire only after a successful commit

The system MUST dispatch an `OpportunityFeedbackGiven` event for every
successful feedback action, and MUST NOT dispatch it if the underlying
database write does not commit.

#### Scenario: A successful action fires exactly one event

- GIVEN an authorized user submits a valid feedback action
- WHEN the row is committed to the database
- THEN exactly one `OpportunityFeedbackGiven` event SHALL be dispatched
  after that commit

#### Scenario: A failed write fires no event

- GIVEN a feedback submission whose database transaction fails or rolls back
- WHEN that failure occurs
- THEN no `OpportunityFeedbackGiven` event SHALL be dispatched

### Requirement W8: AI-generated evaluations are labelled as such

The system MUST display a visible "generated by AI" disclosure wherever an
opportunity's evaluation score or reasoning is shown.

#### Scenario: The badge appears alongside a shown evaluation

- GIVEN an opportunity has a recorded evaluation
- WHEN its evaluation score or reasoning is displayed
- THEN an AI-generated disclosure label SHALL be shown alongside it

### Requirement W9: The resource displays the latest notice and evaluation,
never a stale one

The system MUST resolve an opportunity's displayed title, description,
value, country, CPV codes, and deadline from its most recent notice
revision, and its displayed tier/score/evidence from its most recent
evaluation, even when multiple revisions or evaluations exist.

#### Scenario: The latest of multiple revisions is shown

- GIVEN an opportunity has two notice revisions with different titles
- WHEN the opportunity is displayed
- THEN the title from the most recently observed revision SHALL be shown
- AND the earlier revision SHALL remain stored, unmodified

### Requirement W10: The resource writes only to the three feedback tables

The system MUST NOT create, update, or delete `Opportunity`, `OpportunityNotice`,
`OpportunityEvaluation`, or `Buyer` rows through this resource. Its only
write surface MUST be new rows in `Feedback`, `PursuitDecision`,
`CommercialOutcome`, and the `OpportunityExposure` reuse described in W5.

#### Scenario: The resource offers no create/edit for read models

- GIVEN the `OpportunityResource` list and view pages
- WHEN an authorized user interacts with them
- THEN no action to create, edit, or delete an `Opportunity`,
  `OpportunityNotice`, `OpportunityEvaluation`, or `Buyer` row SHALL be
  available

### Requirement W11: Exploration slots are out of scope

The system MUST NOT implement any reservation of ranking positions for
deliberate exploration, and MUST NOT alter ranking/digest behaviour, as part
of this change.

#### Scenario: No ranking mechanism is introduced

- GIVEN this change is fully implemented
- WHEN the codebase is inspected
- THEN no digest, ranking, or exploration-slot mechanism SHALL exist that did
  not exist before this change
