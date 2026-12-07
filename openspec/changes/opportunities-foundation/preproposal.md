# CLA-410 Opportunities Foundation — Pre-proposal State

## Decision

Proceed with an SDD proposal for the inert Opportunities foundation. Product decisions are confirmed sufficiently for planning; no additional product interview is required in this phase.

## Research state

- **Selection:** `research_unselected`
- **External research:** Not required and not performed.
- **Reason:** CLA-410 and the validated repository exploration provide enough evidence to define the foundation boundary without connector, standards-compliance, or market research.

## Confirmed inputs

| Input | Confirmed state |
|---|---|
| Ticket | CLA-410, verified `In Progress` by the parent/orchestrator |
| Primary handoff | [`exploration.md`](./exploration.md) |
| Delivery authorization | Planning artifacts only; no application implementation |
| Domain boundary | Inert Opportunities module with process, notice, and lot identity |
| External systems | CAFCA remains external and read-only |
| Research choice | User explicitly selected `research_unselected` |

## Confirmed product decisions

- Model a procurement process separately from its source notices/revisions and addressable lots.
- Keep relevance feedback, Bid/No Bid pursuit decisions, and Won/Lost commercial outcomes distinct.
- Preserve source-scoped opaque identifiers, provenance, evidence, and unknown values.
- Include the CLA-410 foundation concepts, factories, migrations, base tests, and module discovery.
- Include one bounded commercial configuration concept without an economic formula or historical evaluation.
- Make `DigestRecipient` configuration-capable but do not seed, activate, schedule, or send to recipients.
- Defer `Contact` until a concrete source or relationship requires it.
- Use only minimal OCDS-inspired vocabulary where useful, accept only real source identifiers, and do not claim OCDS compliance.

## Explicitly deferred

Connectors, ingestion, scoring, advanced matching, Filament operational UI, mail, scheduling, AI, metrics, economic formulas, backfills, ERP writes, recipient activation, and cross-source automatic merging remain outside CLA-410.

## Delivery note

The future implementation is likely to exceed the canonical 400 changed-line review budget. Under `ask-on-risk`, a delivery decision is required before apply begins, not before proposal, specification, design, or task planning.
