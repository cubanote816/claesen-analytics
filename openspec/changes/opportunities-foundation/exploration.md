# CLA-410 Opportunities Foundation — Exploration

## Executive conclusion

CLA-410 should establish an inert `Opportunities` module and a persistence-first domain foundation. The canonical aggregate is a procurement process (`Opportunity`), while source publications/revisions (`OpportunityNotice`) and independently addressable lots (`OpportunityLot`) remain separate. External identity must be source-scoped and opaque; records must never be merged by title or assigned invented OCDS identifiers.

This exploration recommends only the minimum foundation needed for later ingestion, review, pursuit, and digest work. It does not authorize implementation, ingestion, recipient activation, message sending, scheduling, or economic evaluation.

## Scope

The foundation may define:

- `OpportunitySource`, `Opportunity`, `OpportunityNotice`, and `OpportunityLot`.
- `Buyer`, with source provenance retained where identity originates externally.
- `Feedback` for relevance assessment, including author, time, optional reason, and exposure context.
- A distinct pursuit decision representation for Bid/No Bid.
- A distinct commercial outcome representation for Won/Lost.
- `CapabilityRegistryEntry`.
- One clearly named commercial preference/business-rule concept, after resolving the naming boundary.
- `DigestRecipient` as an inactive-capable configuration model only.
- Factories and foundational model/schema tests.

## Non-goals

- CAFCA writes, synchronization, or ownership of CAFCA data.
- Opportunity ingestion, polling, parsing pipelines, or source-specific integrations.
- Digest composition, scheduling, sending, or recipient activation/seeding.
- Advanced relevance, ranking, matching, recommendation, or deduplication algorithms.
- Estimated-profit calculations or enforcement of the future EUR 10,000 threshold.
- Historical commercial evaluation.
- Full OCDS conformance or synthetic OCDS identifiers.
- Filament resources, operational UI, notifications, mail, or scheduler behavior unless separately authorized later.

## Evidence reviewed

| Evidence | Exact observation | Architectural implication |
|---|---|---|
| Parent-verified CLA-410 facts | CLA-410 is In Progress and names OpportunitySource, Opportunity, Buyer, Feedback, CapabilityRegistryEntry, CommercialPreference/BusinessRule, DigestRecipient, factories, and base tests. Clarification requires CAFCA external/read-only; distinct relevance, pursuit decision, and commercial outcome; feedback attribution/context; provenance/evidence/unknown preservation; process/notice/lot and OCDS subset decisions; no ingestion, sending, or advanced algorithm. | These are authoritative scope facts. The foundation must remain inert and keep the three decision concepts separate. |
| Parent-verified recipient clarification plus user intake | The issue requires `DigestRecipient` to be capable of supporting Bert Bertels and Bert Kenis after addresses/activation are confirmed. User intake says Orelvys is the sole currently authorized recipient and CLA-410 must remain inert. | Model capability without choosing, seeding, activating, or sending to any recipient. Orelvys authorization does not convert this scaffolding ticket into activation work. |
| `openspec/config.yaml` | Declares strict TDD and `composer test`, but describes the repository primarily as “Node.js/TypeScript ESM, PHP” and labels npm as the package manager despite the root Laravel Composer manifest. | The stack classification is misleading for this module. Do not edit it in CLA-410 exploration; implementation planning should treat Laravel/PHP as the primary backend context. |
| `modules_statuses.json` | Eleven existing modules are enabled; no `Opportunities` entry exists. | Adding the module would require an explicit activation-status change during implementation, not during this exploration. |
| `config/modules.php` | Modules live under `Modules`; migrations auto-discover; model generation is disabled by default; providers, factories, migrations, routes, and tests have configured paths; file activation uses `modules_statuses.json`. | Scaffolding must follow repository module paths and explicitly create domain models rather than assuming the generator emits them. Auto-discovered migrations increase the importance of isolated migration tests. |
| `composer.json` | Laravel 13, PHP 8.4, Filament 5.7, nwidart/laravel-modules 13, PHPUnit 12, Eloquent factories, and Spatie permissions are present. `composer test` runs `artisan config:clear` before `artisan test`. | Use Laravel conventions and PHPUnit feature/unit tests. The root test command may mutate configuration cache state, so it must not be run casually and was not run here. |
| `app/Providers/Filament/AdminPanelProvider.php` | The admin panel discovers resources/pages/widgets from every enabled module. Authentication uses Core middleware and Filament authentication. | Merely enabling a module can expose discovered Filament surfaces. CLA-410 should avoid creating operational Filament resources unless explicitly authorized. |
| `Modules/Core/tests/Feature/Laravel13ModulesCompatibilityTest.php` | The test fixes the exact enabled-module list and verifies module discovery, configuration, routes, commands, and Filament resource discovery. | A new enabled module requires updating the compatibility expectation and testing discovery deliberately. |
| `Modules/Core/Models/User.php` | Users have active state, roles, panel-access rules, and stable IDs; panel access is not equivalent to domain authorization. | `Feedback.author` can reference a Core user, but opportunity permissions must not be inferred solely from panel access or `is_active`. |
| `Modules/Intelligence/Services/BiConfigService.php` | Configuration is database-backed, keyed, cached for one hour, supports nested reads, and records an optional updater on writes. | Existing configurable-rule infrastructure is informative, but CLA-410 should not silently couple opportunity commercial semantics to Intelligence configuration. |
| `Modules/Intelligence/tests/Feature/BiConfigServiceTest.php` | Tests use `RefreshDatabase`, seed controlled defaults, preserve management edits, and verify cache invalidation and updater attribution. | Future opportunity tests should verify attribution and non-destructive defaults; recipient/rule seeds must not activate behavior. |
| `Modules/Website/tests/Feature/MigrationJsonConversionTest.php` | Migration tests exercise real `up()`/`down()` behavior and explain why DDL requires `DatabaseTruncation`; tests restore schema explicitly. | Migration testing must account for real DDL and cleanup. Use the least destructive database strategy appropriate to each opportunity migration. |

## Facts versus proposals

| Status | Statement |
|---|---|
| Fact | CLA-410 is scaffolding and must include the issue-named foundation models, factories, and base tests. |
| Fact | CAFCA is external and read-only for this domain. |
| Fact | Relevance feedback, Bid/No Bid pursuit decision, and Won/Lost commercial outcome are separate concepts. |
| Fact | Feedback requires author, timestamp, optional reason, and exposure context. |
| Fact | Provenance, evidence, and unknown values must be preserved. |
| Fact | CLA-410 does not include ingestion, sending, advanced algorithms, recipient activation, or economic evaluation. |
| Fact | The future EUR 10,000 estimated-profit threshold and history belong to CLA-415/417 constraints, not this implementation. |
| Proposal | Represent the procurement process as `Opportunity`, source revisions/publications as `OpportunityNotice`, and lots as `OpportunityLot`. |
| Proposal | Use source-scoped opaque external identifiers with composite uniqueness rather than title matching. |
| Proposal | Adopt only a minimal OCDS-inspired vocabulary for identifiers, status, buyer, dates, value/currency, documents/evidence, and lots. |
| Proposal | Defer `Contact`; no inspected foundation relationship proves it is currently required. |
| Proposal | Prefer explicit nullable/status fields for unknowns rather than numeric or verification defaults. |

## Recommended domain boundaries

### Procurement structure

- **OpportunitySource** identifies an external publication system and its source namespace.
- **Opportunity** is the stable canonical procurement process known internally. It may aggregate multiple publications without pretending the source supplied a canonical OCDS process ID.
- **OpportunityNotice** records a source publication or revision, including source identity, publication/revision timing, payload/evidence reference or structured provenance, and source status.
- **OpportunityLot** records source-addressable lots under the process. Lot identity is scoped to source/process and is not derived from its title.
- **Buyer** represents the contracting buyer/authority. Avoid irreversible cross-source merging in scaffolding; preserve source identity and evidence.

This split prevents later notices from overwriting prior publications, allows lot-level relevance or pursuit logic later, and avoids conflating publication lifecycle with commercial lifecycle.

### Decision concepts

Keep separate records or explicitly separate bounded state histories for:

1. **Relevance feedback** — a user assessment tied to what was shown, by whom, when, optional reason, and exposure context.
2. **Pursuit decision** — Bid/No Bid (and unknown/pending), with decision attribution and timing.
3. **Commercial outcome** — Won/Lost (and unknown/not-yet-known), populated only when supported by evidence.

A “not relevant” assessment must not imply No Bid, and No Bid must not imply Lost.

### Capabilities and commercial preferences

`CapabilityRegistryEntry` should express internal capabilities independently of source notices. The issue’s `CommercialPreference/BusinessRule` wording is unresolved: choose one responsibility and name during design, rather than creating overlapping generic rule models. The foundation may expose typed extension points, but must not encode the EUR 10,000 estimated-profit threshold or history.

### Contact

Defer a standalone `Contact` model. None of the inspected relationships require it for foundation integrity. If later source evidence includes buyer contacts, preserve that evidence on the notice or introduce Contact through a separately specified boundary rather than guessing identity now.

## Identity, provenance, evidence, and unknown rules

- Scope every external identifier by `opportunity_source_id` and entity kind; enforce composite uniqueness at the database boundary.
- Treat source identifiers as opaque strings. Preserve punctuation, leading zeroes, and case unless the source contract explicitly defines normalization.
- Never merge opportunities, buyers, notices, or lots by title/name alone.
- Never invent an OCDS `ocid`; store a real one only when supplied by the source and retain its provenance.
- Preserve raw/source evidence references and observed timestamps separately from normalized fields and application timestamps.
- Record which notice/revision supports normalized values where feasible; later revisions must not erase earlier evidence.
- Represent unknown as `NULL` or an explicit `unknown`/`pending` status according to field semantics.
- Never coerce unknown money, quantity, score, or probability to zero.
- Never default an unverified fact to `VERIFIED`, Won, Lost, Bid, No Bid, relevant, or irrelevant.
- Store money with currency and decimal-safe precision; absence of currency makes the amount incomplete, not zero.
- Use minimal OCDS-inspired names only where they reduce ambiguity; do not claim OCDS compliance.

## Authorization and recipient constraints

- Core `User::is_active` and panel roles govern existing access patterns but do not by themselves authorize opportunity review, rule management, or recipient administration.
- Any future domain authorization should use explicit policies/permissions and preserve actor attribution.
- `DigestRecipient` must support inactive records and later association with an address/identity after confirmation.
- Do not seed, activate, infer, or send to Bert Bertels or Bert Kenis in CLA-410.
- Orelvys is the sole currently authorized recipient according to user intake, but CLA-410 still performs no recipient activation, seeding, scheduling, or sending.
- Prefer safe defaults such as inactive/disabled and no schedule. Missing recipient details must remain unknown rather than fabricated.

## Anticipated implementation surfaces

These are forecast surfaces, not authorized edits:

- `Modules/Opportunities/module.json`, Composer/module provider scaffolding, and module activation registration.
- Module migrations for the approved entities and their identity/provenance constraints.
- Eloquent models, relationships, casts/enums/value objects where justified, and factories.
- Module tests for schema, relationships, defaults, identity constraints, and inert behavior.
- `modules_statuses.json` and the Core Laravel modules compatibility expectation if the module is enabled.
- Potential Core user relationship/policy integration only if required by the approved design.
- No Filament resources, mail classes, jobs, commands, scheduler registration, CAFCA writes, or Intelligence rule coupling in the foundation by default.

## Future TDD matrix — not executed

| Test slice | RED expectation | Minimal GREEN target | Triangulation/refactor evidence |
|---|---|---|---|
| Module discovery | Opportunities is absent from enabled/discovered modules. | Enabled module is discovered without adding operational UI/routes/commands. | Compatibility test includes the module and confirms existing modules remain intact. |
| Source identity | Duplicate external IDs can collide or title matching is tempting. | Composite uniqueness scopes opaque external IDs to source and entity. | Same ID across two sources succeeds; same source/ID fails; differing titles do not merge. |
| Process/notice/lot | A publication overwrites process state or lots cannot retain identity. | Opportunity has multiple notices and lots with explicit foreign keys. | Multiple revisions and lots coexist without losing earlier evidence. |
| Unknown handling | Missing values become zero or affirmative statuses. | Nullable/status semantics preserve unknown. | Factories exercise unknown, zero, and known values as distinct cases. |
| Feedback attribution | Feedback lacks actor/time/context or changes pursuit/outcome implicitly. | Feedback stores author, timestamp, optional reason, and exposure context only. | Relevant/irrelevant feedback leaves Bid/No Bid and Won/Lost unchanged. |
| Pursuit and outcome | Bid/No Bid and Won/Lost share one status. | Separate lifecycle fields/records and attribution. | No Bid does not produce Lost; pending remains distinct from unknown outcome. |
| Provenance | Normalization discards source/revision evidence. | Normalized data points retain source observation/evidence linkage. | A later notice does not erase the earlier publication. |
| Recipient safety | Factory/seeder defaults activate delivery. | Recipient defaults inactive with no sending side effects. | Factories for named or anonymous recipients trigger no mail/job/schedule. |
| CAFCA boundary | Opportunity writes can target CAFCA-backed data. | No write path or ownership relation to CAFCA exists. | Tests assert foundation operations remain local to Opportunities tables. |
| Migration safety | Migration rollback or rerun loses unrelated data. | Real migrations create/drop only owned schema with explicit constraints. | Up/down or refresh behavior is tested using the repository-appropriate database strategy. |

No tests, database commands, services, cache-clearing commands, or migrations were executed during this exploration.

## Contradictions and deferred decisions

| Topic | Current tension | Resolution for CLA-410 exploration |
|---|---|---|
| Recipient names | Issue asks capability for Bert Bertels and Bert Kenis; intake says only Orelvys is currently authorized. | Capability only. No person is seeded or activated and no sending occurs. Authorization choice remains outside scaffolding. |
| Commercial model name | Issue says `CommercialPreference/BusinessRule`, implying an unresolved name or boundary. | Resolve one precise responsibility during design; do not create duplicate generic abstractions. |
| OCDS | Issue requests deciding the subset, but sources may not provide OCDS identities. | Use a minimal inspired vocabulary and real source-provided fields only; never invent `ocid`. Exact column list belongs in design/spec. |
| Contact | Issue asks for a decision, but inspected foundation relationships do not require it. | Defer Contact until a concrete relationship or source contract requires it. |
| Canonical grouping | A process may have multiple notices, but no verified cross-source matching rule is supplied. | Preserve process/notice/lot structure; do not automate cross-source merging in scaffolding. |
| Rule infrastructure | Intelligence has a cached `BiConfigService`, but opportunity commercial rules have distinct ownership and future history needs. | Do not reuse or couple it without a later explicit design decision. |
| Test command | OpenSpec names `composer test`, whose Composer script clears config cache. | Record the mutation risk; do not edit config and do not execute the command in exploration. |

## Review workload risk

The anticipated foundation spans module metadata, activation, multiple migrations, approximately eight or more domain concepts, factories, and tests. A complete implementation is likely to exceed the canonical 400 changed-line review budget and touch several architectural areas. Under `ask-on-risk`, implementation planning must pause for a delivery decision before authorizing an oversized diff; no chain strategy or size exception should be invented. A reviewable split would likely separate module/process identity foundations from feedback/commercial/recipient foundations, but that split remains a later planning decision.

## Exploration outcome

The recommendation is technically consistent with the inspected Laravel modular architecture and the supplied CLA-410 facts. Proceed next to a proposal only; proposal, spec, design, tasks, and application code are intentionally absent from this artifact.
