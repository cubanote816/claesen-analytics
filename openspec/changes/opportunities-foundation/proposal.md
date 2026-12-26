# CLA-410 — Establish the Opportunities Foundation

## Proposal

Create an inert Laravel `Opportunities` module that establishes durable procurement identity and local persistence without performing ingestion or operations. The foundation separates a procurement process from source notices and lots, preserves evidence and unknowns, and keeps relevance, pursuit, and outcome decisions independent.

This proposal authorizes planning only. Application implementation requires a later apply authorization and delivery-budget decision.

## Problem

The repository has no Opportunities module or stable domain boundary for procurement opportunities. Without one, later source integrations could collapse publications into a single mutable record, infer identity from titles, erase prior evidence, coerce unknown facts into defaults, or conflate user relevance with commercial decisions.

CLA-410 needs a safe local foundation before connectors, review workflows, digests, or commercial evaluation can be designed. That foundation must also prevent accidental writes to CAFCA and accidental recipient activation.

## Objectives

1. Establish an enabled but operationally inert Opportunities module that is discoverable by the existing module system.
2. Represent procurement process, notice/revision, and lot identity as separate concepts.
3. Preserve real source identifiers, provenance, evidence references, observation times, and unknown values.
4. Model buyers without irreversible name-based or cross-source merging.
5. Keep relevance feedback, Bid/No Bid pursuit decisions, and Won/Lost outcomes structurally distinct and attributable.
6. Provide internal capability and bounded commercial-preference configuration for later matching, without implementing evaluation logic.
7. Provide inactive-capable digest-recipient configuration without recipients, activation, schedules, or sending.
8. Establish migrations, factories, and foundational tests that make these constraints reviewable.

## Scope

### Domain concepts

| Concept | Foundation responsibility |
|---|---|
| `OpportunitySource` | Defines an external publication namespace and preserves source identity. |
| `Opportunity` | Represents the stable internal procurement process; it does not imply a source supplied an OCDS process identifier. |
| `OpportunityNotice` | Preserves each source publication or revision, its opaque source identifier, source status, publication/revision times, observation time, and evidence/provenance reference. |
| `OpportunityLot` | Represents an independently addressable lot beneath a process, with source-scoped opaque identity rather than title-derived identity. |
| `Buyer` | Represents a contracting authority/buyer while retaining source identity and provenance; names alone never trigger merging. |
| `Feedback` | Records a relevance assessment with author, assessment time, optional reason, and exposure context. It does not alter pursuit or outcome. |
| `PursuitDecision` | Records pending/unknown, Bid, or No Bid independently, with actor, decision time, and optional rationale/evidence. |
| `CommercialOutcome` | Records unknown/not-yet-known, Won, or Lost independently and only when supported by evidence, with attribution and time. |
| `CapabilityRegistryEntry` | Records an internal company capability independently from notices and source vocabularies. |
| `CommercialPreference` | Stores a manually configured, typed commercial-fit preference for a defined dimension, such as geography or procurement category. It is not a generic rules engine, formula, score, threshold history, or automatic decision. |
| `DigestRecipient` | Stores a potential digest recipient in an inactive-capable state with unconfirmed details allowed; it has no delivery behavior. |

Exact columns, indexes, enums, and relationship cardinalities belong in specification/design, subject to the invariants below.

### Identity and evidence rules

- External identifiers are opaque strings and are unique only within their source and entity context.
- Punctuation, case, and leading zeroes are preserved unless a future verified source contract defines normalization.
- Opportunities, notices, lots, and buyers are never merged by title or name alone.
- A real source-provided OCDS identifier may be retained with provenance; an `ocid` is never invented.
- The vocabulary may use a minimal OCDS-inspired subset for unambiguous fields such as status, buyer, dates, value/currency, documents/evidence, and lots. The module does not claim OCDS compliance.
- Source evidence and observation timestamps remain separate from normalized values and application timestamps.
- Later notices do not overwrite or erase earlier publication evidence.
- Unknown values remain nullable or explicitly unknown/pending according to semantics. Unknown money, quantity, probability, or score is never converted to zero.
- Money, when present, uses decimal-safe storage and a currency; an amount without currency is incomplete rather than zero.
- Unverified facts never default to verified, relevant, irrelevant, Bid, No Bid, Won, or Lost.

### Foundation implementation surfaces

A later apply phase may create only the surfaces needed for:

- Opportunities module metadata and service-provider scaffolding.
- Local MySQL migrations for module-owned tables and constraints.
- Eloquent models, relationships, casts/enums, and factories.
- Foundational schema, relationship, default, identity, migration, and inert-behavior tests.
- `modules_statuses.json` registration and the Core module-discovery compatibility expectation.

Enabling the module must not discover operational Filament resources, routes, commands, jobs, notifications, or scheduled tasks because none are included.

## Capability deltas

### ADDED: Procurement identity foundation

The system can persist a procurement process, retain multiple notices/revisions, and address lots without conflating their identities.

### ADDED: Provenance-safe normalized records

The system can retain normalized foundation fields while preserving source identity, observation timing, and supporting evidence.

### ADDED: Independent decision records

The system can record relevance feedback, pursuit decisions, and commercial outcomes without one implying or mutating another.

### ADDED: Internal configuration foundations

The system can represent internal capabilities, typed commercial preferences, and inactive digest-recipient candidates without evaluation or operational side effects.

### MODIFIED: Module discovery baseline

The enabled-module registry and its compatibility test can recognize Opportunities while confirming the module contributes no operational surface.

## Non-goals

- Source connectors, polling, scraping, APIs, parsing, synchronization, ingestion, or deduplication pipelines.
- Automatic cross-source grouping, title/name matching, scoring, ranking, recommendation, or advanced relevance logic.
- Filament resources, dashboards, operational review UI, API endpoints, or user-facing workflows.
- Mail, digest composition, recipient seeding or activation, notifications, queues, jobs, commands, or scheduler entries.
- AI features, metrics, reporting, estimated-profit calculations, the future EUR 10,000 threshold, economic formulas, or configuration history.
- Historical backfill or migration of opportunity data from another system.
- CAFCA/ERP ownership, writes, synchronization, or cross-database Eloquent relationships. CAFCA remains external and read-only.
- Full OCDS conformance, certification, synthetic identifiers, or a complete OCDS schema.
- A standalone `Contact` model.
- Recipient authorization decisions for Bert Bertels, Bert Kenis, Orelvys, or anyone else.

## Acceptance outcomes

1. The Opportunities module is discovered through the repository's module mechanism and adds no route, Filament resource, command, job, mail, notification, or schedule.
2. A process can retain multiple notices/revisions and multiple lots without overwriting earlier evidence.
3. The same opaque external identifier can exist under different sources, while a duplicate in the same source/entity context is rejected by database constraints.
4. Titles and buyer names have no uniqueness or merge semantics.
5. Factories can represent unknown, known-zero, and known-nonzero values distinctly where applicable.
6. Feedback records preserve author, assessment time, optional reason, and exposure context without changing pursuit or outcome state.
7. Bid/No Bid and Won/Lost are represented separately; No Bid does not imply Lost and irrelevant does not imply No Bid.
8. Evidence-backed outcomes and source facts retain attribution and timing; no affirmative state is created by default.
9. `CapabilityRegistryEntry` and `CommercialPreference` remain declarative configuration only and perform no scoring or automatic decision.
10. `DigestRecipient` defaults safely to inactive/unconfirmed and no named recipient is seeded or activated.
11. Migrations affect only local Opportunities-owned schema and have a defined reversible rollback path.
12. Foundation tests cover discovery, identity constraints, relationships, unknown semantics, decision separation, recipient safety, migration ownership, and CAFCA isolation.

## Measurable success for scaffolding

- **100%** of source-originated entity identities covered by explicit source-scoped database uniqueness constraints.
- **0** Opportunities routes, Filament resources, mailables, jobs, commands, notifications, scheduler entries, connectors, or external-service calls.
- **0** seeded or active digest recipients.
- **0** writes or ownership relationships to CAFCA/SQL Server.
- Foundational automated tests demonstrate every acceptance outcome relevant to schema/model behavior, including at least one same-ID/different-source case and one duplicate-same-source rejection case.
- Module discovery includes Opportunities while all previously enabled modules remain discoverable.
- Owned migrations can be applied and reversed in the repository-appropriate isolated test strategy without affecting unrelated schema.

## Dependencies

- Laravel 13 / PHP 8.4 and Eloquent on the local MySQL database.
- `nwidart/laravel-modules` 13 module discovery and `modules_statuses.json` activation.
- Core `User` identity for attributed feedback and decisions; panel access alone does not grant future domain authorization.
- Future source contracts for any source-specific normalization, real OCDS identifiers, connector behavior, or cross-source grouping.

CAFCA is explicitly not an implementation dependency for this foundation.

## Risks and mitigations

| Risk | Mitigation |
|---|---|
| Premature identity assumptions cause false merges. | Use source-scoped opaque identifiers and prohibit title/name-based merging. |
| Normalization erases source history. | Keep notices/revisions and evidence/observation metadata separate from the process record. |
| Unknown values become misleading defaults. | Use nullable or explicit pending/unknown semantics and test unknown versus zero. |
| Decision concepts drift into one status field. | Use separate representations and tests proving no implicit transitions. |
| `CommercialPreference` becomes an unbounded rules engine. | Limit it to typed, manually configured fit dimensions; exclude formulas, scoring, history, and execution. |
| Module enablement accidentally exposes operational behavior. | Add no operational classes and assert absence of routes, commands, jobs, scheduler entries, and Filament resources. |
| Recipient configuration enables delivery accidentally. | Default inactive/unconfirmed, create no seeds, and add no delivery integration. |
| Cross-module coupling creates CAFCA write risk. | Keep persistence local; add no CAFCA write path or cross-database ownership relation. |
| Implementation exceeds reviewer capacity. | Treat the 400-line budget as a delivery gate before apply and choose a review strategy explicitly. |

## Rollback

For the future implementation, rollback is limited to disabling module discovery and reversing Opportunities-owned migrations in dependency-safe order. Because CLA-410 performs no ingestion, backfill, recipient activation, sending, or CAFCA mutation, rollback has no external-system compensation step.

Before an implementation rollback, preserve any locally entered foundation data according to the then-approved operational procedure; migration rollback must not touch unrelated module tables. Planning artifacts can be superseded or archived without application impact.

## Alternatives considered

| Alternative | Decision |
|---|---|
| One mutable record per publication | Rejected because revisions would overwrite evidence and process identity. |
| Treat notice as the opportunity | Rejected because one procurement process may have multiple publications and lots. |
| Merge by title or buyer name | Rejected because these fields are neither stable nor unique. |
| Require or invent OCDS identifiers | Rejected; retain only real identifiers and use minimal inspired vocabulary without compliance claims. |
| Reuse Intelligence `BiConfigService` for commercial rules | Rejected for this foundation because ownership and future history semantics differ. |
| Add a generic `BusinessRule` engine | Rejected as overbroad; use the bounded declarative `CommercialPreference` concept. |
| Add `Contact` now | Deferred until a verified relationship or source contract requires it. |
| Seed currently discussed recipients | Rejected; capability does not authorize activation or delivery. |
| Integrate CAFCA as opportunity storage | Rejected; CAFCA is external and read-only. |

## Delivery and review gate

The likely implementation spans module scaffolding, module activation, multiple migrations, approximately ten domain concepts, factories, and tests. It is therefore likely to exceed the canonical **400 changed-line review budget**.

The session uses `ask-on-risk`. Proposal, specification, design, and task planning may continue, but **before apply begins** the orchestrator must obtain a delivery decision: select a reviewable chain/split or obtain explicit `size:exception` acceptance. This proposal does not choose a chain strategy and does not infer an exception.

## References

- Linear ticket **CLA-410** (parent/orchestrator verified `In Progress`).
- [`exploration.md`](./exploration.md), the validated primary handoff.
- [`preproposal.md`](./preproposal.md), recording `research_unselected` and confirmed product decisions.
