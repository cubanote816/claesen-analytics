# CLA-413 — Design: TenderNed Connector

## Context

CLA-412 established the connector pattern: a thin HTTP client, a shared CPV
scope, a direct-mapping service (no raw payload), and a queued-but-unscheduled
job. CLA-413 follows the same pattern for TenderNed's downloadable OCDS
dataset. Research (see `proposal.md`) resolved the scope ambiguity the
originating ticket left open (dataset vs. Atom feed vs. XML API) with a live
download and a real record inspection.

Confirmed decisions (2026-09-15):
- Scope is the OCDS dataset only; the Atom feed and the (currently suspended)
  XML API are explicit non-goals.
- The client downloads one year at a time, on demand — never the full
  historical dataset by default.

## Download shape (verified live)

```
GET https://data.open-contracting.org/en/publication/133/download?name={year}.jsonl.gz
```

Response: `302` redirect to a Fastly-hosted URL, then a gzip-compressed file
where each line is one compiled OCDS release (JSON object). No authentication.
Verified by downloading `2016.jsonl.gz` directly (4.3 MB compressed, 8,167
records).

## Record shape (verified against a real downloaded record)

```json
{
  "id": "ocds-1l04xe-100003-2016-04-20T15:58:08.118+02:00",
  "date": "2016-04-20T15:58:08.118+02:00",
  "ocid": "ocds-1l04xe-100003",
  "language": "nl",
  "buyer": { "id": 41638054, "name": "Kamer van Koophandel" },
  "tender": {
    "id": "Tendernummer 39843",
    "title": "...",
    "description": "...",
    "classification": { "id": "45316110-9", "description": "Installeren van straatverlichtingsuitrusting" },
    "value": null,
    "documents": [{ "id": 1, "url": "https://...", "documentType": "tenderNotice" }],
    "lots": [{ "id": "0" }],
    "noticeType": "AAO"
  },
  "parties": [
    { "roles": ["buyer"], "address": {...}, "contactPoint": {...} }
  ],
  "awards": [
    { "id": "27160465", "suppliers": [{ "id": "27160465", "name": "Arbo Unie" }], "value": {"amount": "700000", "currency": "EUR"} }
  ],
  "contracts": [{ "awardID": "27160465", "dateSigned": "2016-06-22" }]
}
```

Note `parties[]` entries in the sample do not always carry a top-level `id`
distinct from the address/contact block; the buyer party's identifying value
used for `Buyer.external_buyer_id` is `buyer.id` (top-level, present on every
record inspected) rather than searching `parties[]` for an identifier field —
`parties[]` is used only to confirm the `buyer` role is actually declared for
this contracting process, keeping the buyer-role check and the identifier
source separate and both verified against real data.

## CPV scope reuse and suffix normalization

`TedCpvScope::CODES` (verified in CLA-412) is not duplicated. A small
`Modules/Opportunities/Support/CpvCode.php` helper (or a static method on
`TedCpvScope` — finalized during implementation) does:

```php
public static function matchesScope(string $classificationId): bool
{
    $normalized = preg_replace('/-\d+$/', '', $classificationId);

    return in_array($normalized, TedCpvScope::CODES, true);
}
```

Verified against a real record: `"45316110-9"` normalizes to `"45316110"`,
which is in `TedCpvScope::CODES`.

## Mapper field mapping (verified against a real record)

| Foundation field | OCDS field | Notes |
|---|---|---|
| `Opportunity.external_process_id` | `ocid` | e.g. `"ocds-1l04xe-100003"` |
| `OpportunityNotice.external_notice_id` | `ocid` | same value |
| `OpportunityNotice.ocid` | `ocid` | TenderNed's OCID is real, not fabricated — CLA-410 allows storing it |
| `OpportunityNotice.title` | `tender.title` | plain Dutch string, no multilingual unwrap |
| `OpportunityNotice.description` | `tender.description` | |
| `OpportunityNotice.published_at` | `date` | release date |
| `OpportunityNotice.value_amount`/`value_currency` | first `awards[].value` with a supplier, else `tender.value`, else null | never 0 when absent |
| `OpportunityNotice.evidence_locator` | `tender.documents[0].url`, else the TenderNed announcement URL derived from the numeric ID embedded in `tender.id`/related links | bounded 1024 chars |
| `OpportunityNotice.source_status` | `tender.noticeType` | stored as-is |
| `OpportunityNotice.normalized_status` | closed mapping from `tender.noticeType` | unrecognized → `unknown` |
| `Buyer.external_buyer_id` | `buyer.id` | only when a `parties[]` entry has role `buyer` |
| `Buyer.display_name` | `buyer.name` | |

`OpportunityLot` is not populated in this proposal (see Non-goals); `tender.lots[]`
exists and is verified real, but full lot/lot-revision mapping is deferred to
keep this connector's scope comparable to CLA-412's.

## Data quality handling

The OCP registry documents two known issues in this dataset: extreme
placeholder values (e.g. `999999999999.99`) and an abnormal share of `1 EUR`/
`0.01 EUR` values from data-entry errors. This proposal does not add a
silent "fix" for these (that would itself be fabricating a judgment about
data the mapper cannot verify); it maps the value as given, documents the
caveat here and in code, and leaves a bound/sanity rule as a follow-up if a
future ticket finds it material against real ingested data.

## Testing

Strict TDD on isolated MySQL 8.4 (`./vendor/bin/sail artisan test`), serial:

- `TenderNedClientTest`: fetching a year yields decoded records from a
  recorded gzip fixture; no live download.
- `TenderNedRecordMapperTest`: full record maps correctly; no-award record
  leaves value fields null; no-buyer-role record leaves buyer null; CPV
  suffix normalization matches scope; re-processing is idempotent;
  append-only guard from CLA-410 still rejects a mutation.
- `FetchTenderNedNoticesJobTest`: end-to-end against a fixture set; one
  malformed record does not lose the batch; not on `schedule:list`; no
  boot/provider dispatch.
- Re-run CLA-410 and CLA-412 foundation/connector tests unchanged to prove no
  regression from adding this second connector.

## Tradeoffs

| Decision | Alternative | Why chosen |
|---|---|---|
| OCDS dataset only, Atom feed excluded | Include the Atom feed for freshness | No CPV code in the feed; would need a second fetch per notice or free-text matching, out of proportion to this proposal. |
| XML API dropped entirely | Request credentials "in parallel" | Verified suspended for new requests by TenderNed itself; not a real non-blocking path today. |
| Reuse `TedCpvScope`, normalize the suffix | A second TenderNed-specific CPV list | One source of truth; verified the suffix is the only real difference. |
| Year-scoped download | Full historical dataset every run | Matches the confirmed decision; keeps runs and fixtures small. |
| No lot/lot-revision mapping yet | Map `tender.lots[]` now | Keeps this connector's scope comparable to CLA-412's; CLA-410 already allows zero lots. |
| Map placeholder/extreme values as-is, documented | Silently clamp/reject outlier values | Clamping is itself an unverified judgment call; document instead of guessing. |

## Rollout and rollback

No schema change. Rollback removes the client, mapper, job, and fixtures.

## Acceptance traceability

| Spec requirement | Mechanism |
|---|---|
| Year-scoped dataset download | `TenderNedClient` + fixture test |
| CPV suffix normalization | Shared scope + normalization helper + test |
| Direct mapping, no raw payload | `TenderNedRecordMapper` |
| Unknown stays unknown | Mapper null-handling + fixture tests |
| Idempotent ingestion | Existence checks on CLA-410 unique constraints |
| Queued, not scheduled | Job registration inspected, no scheduler entry |
| Malformed record resilience | Per-record transaction + try/catch in the job |
| Tests never call live download | Fixture-only HTTP faking throughout |
