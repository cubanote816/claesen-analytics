# Delta for Opportunities Foundation

## ADDED Requirements

### Requirement: Operationally inert module discovery

The system MUST discover the enabled Opportunities module through the repository's existing module mechanism while preserving discovery of every previously enabled module. The foundation MUST NOT register or expose routes, API endpoints, Filament resources, commands, jobs, mailables, notifications, scheduled tasks, connectors, external-service calls, or other operational behavior.

#### Scenario: Discover the inert module

- GIVEN the repository module registry includes Opportunities
- WHEN module discovery runs
- THEN the Opportunities module SHALL be reported as enabled and discoverable
- AND every previously enabled module SHALL remain discoverable
- AND Opportunities SHALL contribute no operational surface

#### Scenario: Reject accidental operational scaffolding

- GIVEN the Opportunities foundation is enabled
- WHEN registered routes, Filament resources, commands, jobs, mailables, notifications, schedules, connectors, and external-service integrations are inspected
- THEN none SHALL originate from the Opportunities module

### Requirement: Separate process, notice, and lot identities

The system MUST represent a procurement process as an `Opportunity`, each source publication or revision as a distinct `OpportunityNotice`, and each independently addressable lot as an `OpportunityLot`. Each notice MUST belong to exactly one opportunity and exactly one source. Each lot MUST belong to exactly one opportunity and MUST retain its applicable source identity context. One opportunity MAY retain multiple notices and multiple lots.

#### Scenario: Retain multiple publications and lots

- GIVEN one procurement process has multiple source publications or revisions and multiple addressable lots
- WHEN the foundation records them
- THEN one opportunity SHALL relate to every recorded notice and lot
- AND each notice and lot SHALL remain independently addressable

#### Scenario: Do not collapse a notice into its process

- GIVEN a procurement process already has a recorded notice
- WHEN another publication or revision is recorded for that process
- THEN the new notice SHALL coexist with the earlier notice
- AND it SHALL NOT replace the opportunity or overwrite the earlier notice

### Requirement: Preserve source-scoped opaque identity

The system MUST treat every source-originated identifier as an opaque string and MUST scope its uniqueness to its `OpportunitySource` and entity context. Entity context MUST distinguish entity kind and, where applicable, the parent process and source revision identity. The system MUST preserve punctuation, case, and leading zeroes unless a later verified source contract explicitly defines normalization.

#### Scenario: Accept the same identifier from different sources

- GIVEN two opportunity sources publish the same opaque external identifier
- WHEN one source-originated entity is persisted for each source
- THEN both entities SHALL be accepted as distinct identities

#### Scenario: Reject a duplicate within one source context

- GIVEN a source-originated entity already exists for a source, entity kind, parent context, and revision context
- WHEN another entity is persisted with the same opaque identifier in that same identity context
- THEN a database uniqueness constraint SHALL reject the duplicate

#### Scenario: Preserve opaque formatting

- GIVEN a source identifier contains case distinctions, punctuation, or leading zeroes
- WHEN it is persisted and retrieved
- THEN its source-provided representation SHALL be preserved
- AND a differently formatted identifier SHALL NOT be assumed equivalent without a verified source contract

### Requirement: Avoid inferred merging

The system MUST NOT merge or identify opportunities, notices, lots, or buyers by title or name alone. Titles and buyer names MUST have neither uniqueness semantics nor automatic merge semantics. Automatic cross-source merging is outside the foundation.

#### Scenario: Retain duplicate titles

- GIVEN two independently identified opportunities or lots have the same title
- WHEN both are persisted
- THEN both SHALL remain distinct records
- AND the shared title SHALL NOT trigger a uniqueness failure or merge

#### Scenario: Retain same-name buyers

- GIVEN two source-scoped buyer identities have the same buyer name
- WHEN both are persisted
- THEN both SHALL remain distinct
- AND the name SHALL NOT be treated as identity evidence

#### Scenario: Do not group across sources automatically

- GIVEN records from separate sources appear to describe the same procurement process
- WHEN no approved cross-source identity evidence exists
- THEN the foundation SHALL NOT merge or group them automatically

### Requirement: Preserve buyer source identity

The system MUST represent a `Buyer` independently from display names and MUST retain source attribution and supporting provenance for any externally originated buyer identity. A buyer MAY be associated with procurement records without requiring a standalone `Contact`.

#### Scenario: Record an externally identified buyer

- GIVEN a source identifies a buyer and supplies supporting provenance
- WHEN the buyer is recorded
- THEN the buyer SHALL retain its source-scoped opaque identity and provenance
- AND its display name SHALL remain descriptive rather than identifying

#### Scenario: Keep unknown buyer identity unknown

- GIVEN a notice does not provide a reliable buyer identity
- WHEN the notice is persisted
- THEN the system SHALL allow the buyer association to remain unknown
- AND SHALL NOT fabricate a buyer, contact, or cross-source identity

### Requirement: Preserve provenance, evidence, and distinct timestamps

The system MUST retain the source, observation time, and evidence reference needed to support source-derived facts. Source publication or revision times, source observation times, decision or assessment times, and application persistence timestamps MUST remain semantically distinct. A real source-provided OCDS identifier MAY be retained with provenance, but the system MUST NOT invent an `ocid` or claim full OCDS compliance.

#### Scenario: Attribute a normalized source fact

- GIVEN a normalized fact is derived from a source notice or revision
- WHEN the fact is retained
- THEN its supporting source evidence and observation time SHALL remain attributable
- AND the source publication or revision time SHALL NOT be replaced by an application timestamp

#### Scenario: Preserve earlier evidence after a later revision

- GIVEN an earlier notice supports one source fact
- WHEN a later revision supplies changed information
- THEN the later revision SHALL NOT erase or overwrite the earlier publication evidence
- AND both revisions SHALL remain independently attributable

#### Scenario: Refuse a synthetic OCDS identity

- GIVEN a source does not supply an OCDS identifier
- WHEN the procurement record is created
- THEN the system SHALL leave that identifier unknown
- AND SHALL NOT synthesize an `ocid`

### Requirement: Distinguish unknown, pending, zero, and negative facts

The system MUST preserve semantic differences among unknown, pending, known-zero, known-nonzero, and explicitly negative values wherever those meanings apply. Unknown numeric values MUST NOT be coerced to zero. A monetary amount, when known, MUST use decimal-safe semantics and MUST include currency to be complete. Absence of a record or value MUST NOT be interpreted as an affirmative or negative fact.

#### Scenario: Preserve unknown and zero separately

- GIVEN one source fact is unknown and another is explicitly measured as zero
- WHEN both are persisted and retrieved
- THEN the unknown fact SHALL remain unknown
- AND the known-zero fact SHALL remain zero
- AND neither SHALL be converted into the other

#### Scenario: Keep pending distinct from a negative decision

- GIVEN a pursuit decision is intentionally pending
- WHEN its state is retrieved
- THEN it SHALL remain pending
- AND SHALL NOT be interpreted as No Bid, Lost, irrelevant, or unknown

#### Scenario: Treat amount without currency as incomplete

- GIVEN a source supplies a monetary amount without a currency
- WHEN the fact is represented
- THEN the amount SHALL be marked or remain semantically incomplete
- AND SHALL NOT be treated as zero or as a complete comparable value

#### Scenario: Avoid affirmative defaults

- GIVEN a new foundation record lacks verification, relevance, pursuit, or outcome evidence
- WHEN it is created
- THEN it SHALL NOT default to verified, relevant, irrelevant, Bid, No Bid, Won, or Lost

### Requirement: Attributed relevance feedback

Each `Feedback` record MUST represent one explicit relevance assessment of one exposed opportunity context. It MUST identify exactly one authoring Core user, the assessment time, the assessed subject, and the exposure context that prompted the assessment. It MAY include a reason. Feedback history MUST remain independently attributable; a new assessment MUST NOT rewrite an earlier assessment as if it had been authored later.

#### Scenario: Record relevance with exposure context

- GIVEN a Core user explicitly assesses an opportunity exposure as relevant or irrelevant
- WHEN feedback is recorded
- THEN the record SHALL retain the author, assessment time, assessed subject, and exposure context
- AND it MAY retain the supplied reason

#### Scenario: Preserve feedback without a reason

- GIVEN a user provides an explicit relevance assessment without a reason
- WHEN feedback is recorded
- THEN the assessment SHALL be accepted with its author, time, subject, and exposure context
- AND the absent reason SHALL remain unknown rather than fabricated

#### Scenario: Absence of feedback is not negative feedback

- GIVEN no feedback exists for an opportunity exposure
- WHEN relevance is inspected
- THEN relevance SHALL remain unknown
- AND SHALL NOT be interpreted as irrelevant

### Requirement: Independent pursuit decisions

A `PursuitDecision` MUST represent the company's pursuit state independently as unknown, pending, Bid, or No Bid. An explicit Bid or No Bid decision MUST retain its actor, decision time, and any supplied rationale or evidence. Schema attribution MAY reference Core users, but this foundation MUST NOT implement future opportunity-domain permissions or infer authorization from panel access alone.

#### Scenario: Record an attributed Bid decision

- GIVEN an authorized future workflow supplies a Bid decision, actor, and decision time
- WHEN the decision is persisted
- THEN the pursuit record SHALL retain Bid independently of relevance and commercial outcome
- AND any supplied rationale or evidence SHALL remain attributable

#### Scenario: Keep No Bid separate from Lost

- GIVEN an opportunity receives an explicit No Bid decision
- WHEN the pursuit state is recorded
- THEN the pursuit state SHALL be No Bid
- AND no Lost commercial outcome SHALL be created or inferred

#### Scenario: Foundation does not grant decision permissions

- GIVEN a Core user can access the existing panel
- WHEN the Opportunities foundation is enabled
- THEN panel access SHALL NOT grant an opportunity pursuit-decision permission
- AND no opportunity-domain policy or permission SHALL be implemented by this foundation

### Requirement: Independent evidence-backed commercial outcomes

A `CommercialOutcome` MUST represent commercial result independently as unknown, not-yet-known, Won, or Lost. Won and Lost MUST be explicit, evidence-backed states with attribution and an outcome time; neither MAY be created by default or inferred from pursuit or relevance.

#### Scenario: Record an evidence-backed outcome

- GIVEN reliable evidence establishes a Won or Lost outcome
- WHEN the outcome is recorded
- THEN the record SHALL retain the explicit outcome, supporting evidence, attribution, and outcome time

#### Scenario: Keep an unresolved result non-affirmative

- GIVEN a pursued opportunity has no reliable result evidence yet
- WHEN its commercial outcome is inspected
- THEN the outcome SHALL remain unknown or not-yet-known according to the recorded semantics
- AND SHALL NOT default to Won or Lost

#### Scenario: Do not infer outcome from pursuit

- GIVEN a pursuit decision is Bid or No Bid
- WHEN commercial outcome is inspected
- THEN the pursuit decision SHALL NOT create or mutate a Won or Lost outcome

### Requirement: Decision concepts remain non-cascading

Relevance feedback, pursuit decisions, and commercial outcomes MUST be stored and changed as separate concepts. Creating or changing any one concept MUST NOT implicitly create, update, or delete either of the other two.

#### Scenario: Irrelevant does not imply No Bid

- GIVEN a user records an opportunity exposure as irrelevant
- WHEN the feedback is persisted
- THEN no No Bid pursuit decision SHALL be created or inferred
- AND no commercial outcome SHALL change

#### Scenario: Outcome does not rewrite feedback

- GIVEN an opportunity later receives a Won or Lost outcome
- WHEN that outcome is persisted
- THEN existing relevance feedback and pursuit history SHALL retain their original values and attribution

### Requirement: Declarative capability registry

Each `CapabilityRegistryEntry` MUST represent one independently addressable internal company capability using a stable internal identity that is unique within the registry. Capability entries MUST remain independent from source notices and source vocabularies. The registry MUST NOT score, rank, recommend, or automatically decide whether to pursue an opportunity.

#### Scenario: Register an internal capability

- GIVEN an internal capability has a stable registry identity
- WHEN a capability entry is persisted
- THEN it SHALL be independently addressable without adopting a source notice identifier

#### Scenario: Reject duplicate capability identity

- GIVEN a capability registry identity already exists
- WHEN another entry is persisted with the same registry identity
- THEN a database uniqueness constraint SHALL reject the duplicate

#### Scenario: Do not evaluate opportunities

- GIVEN capabilities and opportunities both exist
- WHEN either is created or changed
- THEN the foundation SHALL NOT calculate relevance, fit, rank, score, or a pursuit decision

### Requirement: Bounded declarative commercial preferences

Each `CommercialPreference` MUST be one manually configured, typed declaration for a defined commercial-fit dimension and scope. Supported dimensions and value types MUST be explicit and bounded. Multiple preferences MAY coexist when they express distinct dimension, scope, or declared values, while an exact duplicate declaration MUST be rejected. A preference MUST NOT contain or execute arbitrary code, formulas, scores, economic thresholds, estimated-profit logic, automatic decisions, or configuration history.

#### Scenario: Store a bounded preference

- GIVEN a supported dimension such as geography or procurement category and a value of its declared type
- WHEN a commercial preference is persisted
- THEN the preference SHALL remain a declarative configuration value
- AND it SHALL NOT evaluate an opportunity

#### Scenario: Reject an unbounded rule

- GIVEN a proposed preference contains an arbitrary expression, executable rule, score, formula, or economic threshold
- WHEN persistence is attempted
- THEN the foundation SHALL reject it as outside the `CommercialPreference` contract

#### Scenario: Reject an exact duplicate declaration

- GIVEN an identical commercial preference already exists for the same dimension, scope, type, and declared value
- WHEN the same declaration is persisted again
- THEN a database uniqueness constraint SHALL reject the duplicate

### Requirement: Inactive and unconfirmed digest recipients

A `DigestRecipient` MUST represent configuration capability only. A recipient MUST default to inactive and unconfirmed, MUST allow identity or delivery details to remain unknown until confirmed, and MUST have no sending, scheduling, notification, or activation side effect. The foundation MUST seed and activate zero recipients, including Bert Bertels, Bert Kenis, Orelvys, and every other named person.

#### Scenario: Create a safe recipient candidate

- GIVEN a digest-recipient candidate is created without confirmed identity or delivery details
- WHEN it is persisted
- THEN it SHALL remain inactive and unconfirmed
- AND missing details SHALL remain unknown

#### Scenario: Do not seed or activate recipients

- GIVEN the Opportunities foundation migrations, factories, and module boot process run
- WHEN recipient records are inspected
- THEN zero recipients SHALL have been seeded
- AND zero recipients SHALL have been activated

#### Scenario: Recipient configuration cannot deliver

- GIVEN an inactive or unconfirmed digest recipient exists
- WHEN the record is created or changed
- THEN no digest, email, notification, job, queue action, command, or schedule SHALL be produced

### Requirement: Local schema ownership and CAFCA isolation

All Opportunities foundation persistence MUST use local module-owned schema. The foundation MUST NOT write to CAFCA or SQL Server, claim ownership of CAFCA data, create cross-database Eloquent ownership relationships, or require CAFCA availability. Attribution foreign keys to Core users are allowed solely to identify actors.

#### Scenario: Persist while CAFCA is unavailable

- GIVEN CAFCA and SQL Server are unavailable
- WHEN Opportunities foundation records are created in the local database
- THEN local persistence SHALL remain possible
- AND no CAFCA or SQL Server write SHALL be attempted

#### Scenario: Inspect schema dependencies

- GIVEN the Opportunities foundation schema has been applied
- WHEN its foreign keys and ownership relationships are inspected
- THEN they SHALL target only Opportunities-owned local records or Core users used for attribution
- AND none SHALL establish ownership of or writes to CAFCA data

### Requirement: Reversible owned migrations

Every foundation migration MUST create or alter only Opportunities-owned local schema and MUST define a dependency-safe rollback path. Applying and reversing the migrations MUST leave unrelated module schema and data unchanged. The specification requires preservation of notice, evidence, feedback, decision, and outcome history during normal use, but it MUST NOT prescribe hard deletion, soft deletion, archival, or retention duration; that retention mechanism is a design-stage decision.

#### Scenario: Apply foundation migrations

- GIVEN an isolated repository-appropriate test database with existing unrelated module schema
- WHEN the Opportunities migrations are applied
- THEN only Opportunities-owned schema SHALL be added or changed

#### Scenario: Reverse foundation migrations

- GIVEN the Opportunities migrations have been applied to an isolated test database
- WHEN they are reversed in dependency-safe order
- THEN Opportunities-owned schema SHALL be removed or restored as defined
- AND unrelated module schema and data SHALL remain unchanged

#### Scenario: Do not infer a hard-deletion policy

- GIVEN normal foundation records contain attributable history
- WHEN retention behavior is designed
- THEN the implementation SHALL preserve the history guarantees in this specification
- AND SHALL require an explicit design decision before selecting hard deletion, soft deletion, or archival

### Requirement: Representative factories

Factories MUST exist for the Opportunities foundation models and MUST produce valid local records without connectors, external services, CAFCA access, recipient activation, or operational side effects. Where a value can be unknown or numeric, factory states MUST make unknown, known-zero, and known-nonzero representations explicit and distinct. Factory defaults MUST be non-affirmative.

#### Scenario: Build unknown, zero, and nonzero states

- GIVEN a foundation model has an applicable numeric or monetary fact
- WHEN its unknown, known-zero, and known-nonzero factory states are used
- THEN each state SHALL produce a valid and semantically distinct representation

#### Scenario: Use safe factory defaults

- GIVEN a foundation model is created from its default factory
- WHEN its verification, relevance, pursuit, outcome, and recipient states are inspected
- THEN no affirmative state SHALL have been invented
- AND no operational side effect SHALL have occurred

### Requirement: Foundation acceptance tests

Automated foundation tests MUST cover module discovery and inertness; process, notice, lot, and buyer relationships; source-scoped identity constraints; non-unique titles and names; provenance and earlier-evidence preservation; unknown, pending, zero, and negative semantics; feedback attribution; decision separation; declarative capability and preference behavior; recipient safety; migration ownership and reversibility; and CAFCA isolation. Tests MUST include both a same-identifier/different-source success case and a duplicate-identifier/same-source-context rejection case.

#### Scenario: Verify all foundation contracts

- GIVEN the foundation implementation and an isolated local test database
- WHEN the Opportunities foundation test suite runs
- THEN every listed contract SHALL have at least one passing automated test
- AND no test SHALL call a real connector, external service, mail transport, scheduler, CAFCA write path, or AI service

#### Scenario: Keep implementation-only features absent

- GIVEN the foundation test suite inspects registered behavior and persisted defaults
- WHEN the suite completes
- THEN it SHALL demonstrate zero operational Opportunities surfaces, zero seeded or active recipients, and zero CAFCA writes or ownership relationships

## Acceptance Traceability

| Proposal outcome | Normative coverage |
|---|---|
| 1. Module discovery with no operational surface | Operationally inert module discovery; Foundation acceptance tests |
| 2. Multiple notices/revisions and lots without evidence overwrite | Separate process, notice, and lot identities; Preserve provenance, evidence, and distinct timestamps |
| 3. Source-scoped opaque uniqueness | Preserve source-scoped opaque identity |
| 4. No title/name uniqueness or merge semantics | Avoid inferred merging; Preserve buyer source identity |
| 5. Unknown, known-zero, and known-nonzero factory states | Distinguish unknown, pending, zero, and negative facts; Representative factories |
| 6. Attributed feedback with exposure context and no decision mutation | Attributed relevance feedback; Decision concepts remain non-cascading |
| 7. Separate Bid/No Bid and Won/Lost semantics | Independent pursuit decisions; Independent evidence-backed commercial outcomes; Decision concepts remain non-cascading |
| 8. Evidence, attribution, timing, and no affirmative defaults | Preserve provenance, evidence, and distinct timestamps; Distinguish unknown, pending, zero, and negative facts; Independent evidence-backed commercial outcomes |
| 9. Declarative capabilities and commercial preferences only | Declarative capability registry; Bounded declarative commercial preferences |
| 10. Inactive/unconfirmed recipients with no seeds or activation | Inactive and unconfirmed digest recipients |
| 11. Local owned schema and reversible rollback | Local schema ownership and CAFCA isolation; Reversible owned migrations |
| 12. Tests across all foundation invariants | Foundation acceptance tests; Representative factories |
