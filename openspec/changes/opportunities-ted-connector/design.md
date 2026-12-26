# CLA-412 — Design: TED Connector

## Context

CLA-410 defined the foundation schema (no raw-payload storage, by design).
CLA-411 added a declarative capability registry. CLA-412 is the module's first
real external I/O: a client for the public TED Search API and a mapper into
the existing foundation entities. Research (see `proposal.md`) resolved the
three technical unknowns the originating ticket flagged as blocking.

## Request shape (verified live)

```json
POST https://api.ted.europa.eu/v3/notices/search
Content-Type: application/json

{
  "query": "(classification-cpv=34928500 OR classification-cpv=34928510 OR ...) SORT BY publication-date DESC",
  "fields": [
    "publication-number", "notice-title", "publication-date",
    "classification-cpv", "total-value", "total-value-cur",
    "buyer-name", "buyer-identifier", "buyer-country", "links"
  ],
  "limit": 50,
  "scope": "ACTIVE",
  "paginationMode": "PAGE_NUMBER",
  "page": 1
}
```

`scope: "ACTIVE"` for the normal fetch path (currently open notices);
`scope: "ALL"` is available for future backfill but is not exercised by this
proposal's default query. `paginationMode: "PAGE_NUMBER"` with an incrementing
`page` is simplest to test deterministically against fixtures; `ITERATION`
mode remains an option for a later throughput-focused revision.

## CPV scope constant

```php
final class TedCpvScope
{
    public const CODES = [
        '34928500', '34928510', '34928520', '34928530', // street-lighting equipment, masts, lampposts, lamps
        '50232100',                                       // street-lighting maintenance
        '45316100', '45316110', '45316000',               // installation of (road/outdoor) lighting, illumination systems
        '45310000', '45311000',                            // electrical installation work, wiring
        '31527200', '31000000',                            // exterior lights, electrical machinery/lighting (broad)
        '31214500', '45314120',                            // electric switchboards, installation of switchboards
        '45212200', '45212210', '45212220', '45212221', '45212230', // sports facilities construction
    ];
}
```

`34993000` (Road lights) and `31213300` (Cable distribution cabinet) are
real, verified codes but narrower/adjacent to codes already in scope; they are
left out of the default constant and can be added later without a design
change. `34991000` is explicitly never included (verified wrong family).

## Mapper field mapping (verified against TED's field-list + a live response)

| Foundation field | TED field | Notes |
|---|---|---|
| `Opportunity.external_process_id` | `publication-number` | e.g. `"328007-2016"` |
| `OpportunityNotice.external_notice_id` | `publication-number` | same value; notice identity within the opportunity |
| `OpportunityNotice.title` | `notice-title.eng`, else first available language | multilingual object, not a plain string |
| `OpportunityNotice.published_at` | `publication-date` | |
| `OpportunityNotice.value_amount` | `total-value` | null when absent, never 0 |
| `OpportunityNotice.value_currency` | `total-value-cur` | null when absent |
| `OpportunityNotice.evidence_locator` | `links.htmlDirect.ENG`, else first available language link | bounded 1024 chars (already enforced) |
| `OpportunityNotice.source_status` | raw notice-type/form-type value requested | stored as-is |
| `OpportunityNotice.normalized_status` | derived via closed mapping | unrecognized → `unknown` |
| `OpportunityNotice.observed_at` | fetch timestamp (`now()`) | not a TED field |
| `Buyer.external_buyer_id` | `buyer-identifier` | null buyer when absent — never fabricated from `buyer-name` |
| `Buyer.display_name` | `buyer-name` | |
| `Buyer.evidence_locator` | same notice URL used above | |

`OpportunityLot` is populated only when the requested field set includes
lot-level data for a given notice (multi-lot notices); single-lot/no-lot
notices produce an `Opportunity` + `OpportunityNotice` with no lot row, which
CLA-410 already allows.

## Idempotency

The mapper uses `Opportunity::firstOrCreate` keyed on
`(opportunity_source_id, external_process_id)` (CLA-410 unique constraint
`opportunities_opp_source_external_process_unique`) and creates a new
`OpportunityNotice` only when no row already exists for
`(opportunity_source_id, opportunity_id, external_notice_id,
revision_scope_key)` (CLA-410 unique constraint
`opportunities_notices_source_opp_notice_revision_unique`). A duplicate insert
attempt is caught and treated as "already ingested," not an error — this
mirrors how CLA-410's own tests already prove duplicate-context rejection at
the database boundary.

## Backoff

Exponential backoff (base delay, doubling per attempt, small bounded jitter),
capped at a fixed maximum attempt count. Triggers: HTTP `429`, any `5xx`,
connection timeout. A `4xx` other than `429` (e.g. a malformed query) fails
immediately without retry, since retrying a client error cannot succeed.

## Fixtures

Fixtures are captured JSON response bodies from the live verification in
`proposal.md`, trimmed to the notices needed to prove each test scenario
(success, `429`-then-success, exhausted retries, missing value, missing buyer
identifier, unrecognized notice type, duplicate re-processing). Tests use
`Http::fake()` mapped to these fixtures; the client itself is never pointed at
a real network address during tests.

## Testing

Strict TDD on isolated MySQL 8.4 (`./vendor/bin/sail artisan test`), serial:

- `TedClientTest`: success path, backoff-then-success, bounded-retry failure,
  no-retry-on-4xx, request-shape assertion (query/fields/limit sent correctly).
- `TedNoticeMapperTest`: full mapping from a real fixture; missing value stays
  null; missing buyer identifier leaves buyer null; unrecognized notice type
  stays `unknown`; idempotent re-processing; `evidence_locator` bounded and
  populated; append-only guard from CLA-410 still rejects a second write to
  the same notice row.
- `TedConnectorInertnessTest` (or extend `ModuleInertnessTest`): the job is not
  on `schedule:list`; no boot-time dispatch exists; enabling the module still
  contributes zero routes/Filament/commands beyond what CLA-410 already proved.
- Re-run CLA-410's foundation tests unchanged to prove no foundation
  regression from adding this connector.

## Tradeoffs

| Decision | Alternative | Why chosen |
|---|---|---|
| Direct mapping, no raw payload | Store-then-normalize | Matches CLA-410's explicit non-goal; confirmed with the user. |
| `scope: ACTIVE` default query | `scope: ALL` (full historical backfill) | Backfill is a separate, larger operational decision; this proposal ingests forward from "now." |
| `PAGE_NUMBER` pagination | `ITERATION` token pagination | Deterministic against fixtures; token-based iteration can be a later throughput revision. |
| Null buyer when `buyer-identifier` absent | Derive an ID from `buyer-name` | CLA-410 already supports an unknown buyer; name-derived IDs risk false merges. |
| Job dispatchable but not scheduled | Register on scheduler now | Recurring ingestion is a distinct operational authorization, not implied by connector existence. |

## Rollout and rollback

No schema change. Rollback removes the client, mapper, CPV scope constant,
job, and fixtures. If the job was manually dispatched and ingested real rows,
removing them is a data-retention decision separate from code rollback.

## Acceptance traceability

| Spec requirement | Mechanism |
|---|---|
| Bounded-backoff client | `TedClient` + `TedClientTest` |
| CPV scope excludes wrong codes | `TedCpvScope` constant + scope test |
| Direct mapping, no raw payload | `TedNoticeMapper` + schema inspection test |
| Unknown stays unknown | Mapper null-handling + fixture tests |
| Idempotent ingestion | `firstOrCreate` + unique-constraint reliance + re-processing test |
| Queued, not scheduled | Job registration inspected, no scheduler entry |
| Tests never call live TED | `Http::fake()` throughout, fixture-only |
