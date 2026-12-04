# CLA-413 — TenderNed Connector (OPP-004)

## Proposal

Add a second connector to the Opportunities module: a `TenderNedClient` that
downloads the Netherlands' TenderNed OCDS dataset (public domain, CC0,
quarterly, one file per year) and a mapper that persists each matching
contracting process directly into the CLA-410 foundation entities, mirroring
CLA-412's direct-mapping architecture. Scope for this proposal is the
downloadable OCDS dataset only.

This proposal authorizes planning only. Application implementation requires a
later apply authorization and a delivery-budget decision.

## Problem

TenderNed is the Netherlands' mandatory tendering platform and, per prior
research, the most structurally mature OCDS publisher of Claesen's three
target countries — it already includes awards with winner name and value,
which TED and BOSA do not reliably provide. Without this connector, Dutch
opportunities and their outcomes never reach the capability registry or
scoring.

The originating ticket described three access paths (OCDS dataset, an Atom
feed it called "RSS", and a credentialed XML API "in parallel, non-blocking").
Verifying all three against live sources changed the picture materially (see
Research).

## Research (verified 2026-09-15)

- **OCDS dataset is real and downloadable.** Confirmed via the OCP Data
  Registry (`data.open-contracting.org/en/publication/133`) and a direct
  download: `https://data.open-contracting.org/en/publication/133/download?name={year}.jsonl.gz`
  returns HTTP 200 with gzip-compressed **JSON Lines** (one compiled OCDS
  release per line), not a plain JSON array. Downloaded and inspected the
  2016 file directly: 8,167 real records.
- **License and coverage confirmed**: CC0 (public domain), Jan 2016–present,
  updated quarterly, OCID prefix `ocds-1l04xe`. 135,394 tenders / 142,660
  awards / 143,839 contracts / 343,882 parties per the registry's own counts.
- **Real award/winner data confirmed** by inspecting an actual record:
  `awards[].suppliers[].name`, `awards[].value.amount`/`.currency` (e.g.
  `{"amount": "700000", "currency": "EUR"}`), `contracts[].dateSigned`.
- **CPV codes confirmed present and correctly matched**: found
  `tender.classification.id = "45316110-9"` (`Installeren van
  straatverlichtingsuitrusting` = "Installation of road lighting equipment")
  in a real 2016 record — the exact CPV family already verified for TED.
- **CPV format differs from TED**: TenderNed's `classification.id` carries the
  CPV check-digit suffix (`45316110-9`), while TED's `classification-cpv`
  field is the bare 8-digit code (`45316110`). Any CPV-scope match must strip
  a trailing `-\d` before comparing.
- **Lots are present with `id`/`title`/`description`** (verified a real
  multi-lot record with 3+ named lots). Award-level winner/value data is the
  connector's main value; full lot/lot-revision population is deferred (see
  Non-goals) to keep this connector's scope comparable to CLA-412's.
- **Language**: the dataset is Dutch-only (`language: "nl"` on every record
  inspected); unlike TED, there is no multilingual title/description object
  to unwrap.
- **Data quality caveat, stated by the registry's own maintainers**: `tender/value`
  and `award/value` "contain extremely large values (e.g., 999999999999.99)"
  and "an abnormally high share... of 1 EUR or 0.01 EUR" from data-entry
  errors. The mapper must not treat these as ordinary values without at least
  a documented, testable sanity consideration (see Design).
- **The "RSS" feed is real but is Atom, not RSS 2.0**, confirmed live at
  `https://www.tenderned.nl/tenderned-rss-web/rss/laatste-publicatie.rss`
  (`<atom:feed>` root, fresh entries from today). It carries no CPV *code*,
  only a free-text Dutch summary line containing a CPV *description*
  (`"...| CPV: Patrouilleboten voor de douane"`). It cannot be filtered by
  Claesen's CPV scope without either fetching each notice's detail page or
  accepting free-text matching — out of scope for this proposal (see
  Non-goals).
- **The credentialed XML API is currently not accepting new requests**,
  confirmed on TenderNed's own page: *"Wegens aanpassingen in de werkwijze
  worden nieuwe aanvragen tot de XML API voorlopig niet verwerkt"* (new
  requests go on a waitlist of several months). This is not a "non-blocking
  parallel" path today; it is unavailable. Out of scope for this proposal.

## Objectives

1. Add a `TenderNedClient` that downloads a given year's OCDS dataset file
   (`{year}.jsonl.gz`), decompresses it, and yields decoded JSON Lines records.
2. Add a CPV scope match that reuses the codes verified for CLA-412, tolerant
   of TenderNed's check-digit-suffixed `classification.id` format.
3. Add a mapper that maps each matching OCDS release directly into
   `Opportunity` + `OpportunityNotice` (+ `Buyer` when a party has the buyer
   role) using only existing CLA-410 columns, no raw payload storage.
4. Make ingestion idempotent, mirroring CLA-412's approach.
5. Add a queued `FetchTenderNedNoticesJob` for a given year; unregistered from
   any scheduler and not dispatched automatically.
6. Test entirely against recorded fixtures (small excerpts of real,
   already-downloaded data); no live download in the automated test suite.

## Scope

### `TenderNedClient` (`Modules/Opportunities/Services/TenderNedClient.php`)

- `fetchYear(int $year): iterable` — downloads
  `https://data.open-contracting.org/en/publication/133/download?name={year}.jsonl.gz`,
  decompresses it, and yields one decoded array per JSON Lines record.
- Reuses the same bounded-backoff posture as `TedClient` for the HTTP GET
  (this endpoint sits behind Cloudflare like TED's).
- No parsing/normalization/persistence logic lives here.

### CPV scope reuse

`TedCpvScope::CODES` (already verified for CLA-412) is reused. A small helper
normalizes a TenderNed `classification.id` by stripping a trailing check
digit (`/-\d+$/`) before comparing against the scope, since the list itself
stays a single source of truth across connectors.

### Mapper (`Modules/Opportunities/Services/TenderNedRecordMapper.php`)

- Input: one decoded compiled OCDS release. Output: a persisted/updated
  `Opportunity`, one new `OpportunityNotice` (append-only), and an updated
  `Buyer` when a party has the `buyer` role.
- `external_process_id` / notice `external_notice_id` ← `ocid`.
- `title` / `description` ← `tender.title` / `tender.description` (plain
  Dutch strings, no multilingual unwrap needed).
- `published_at` ← `date` (the release's own date field).
- `value_amount` / `value_currency` ← the first award's `value.amount`/
  `.currency` when an award exists with a supplier, else `tender.value` when
  present, else null. Never zero when absent.
- `evidence_locator` ← the tender document URL (`tender.documents[0].url`)
  when present, else the TenderNed announcement link derived from the
  `id`/`ocid`.
- Buyer: the `parties[]` entry with `"buyer"` in `roles`; `external_buyer_id`
  ← that party's `id`; `display_name` ← that party's `name`.
- `normalized_status` derived via a small, closed mapping from
  `tender.noticeType` (values observed: `AAO` = contract notice, etc. — the
  exact closed set is finalized during implementation from fixture
  inspection); unrecognized → `unknown`, matching CLA-412's honesty rule.

### Job (`Modules/Opportunities/Jobs/FetchTenderNedNoticesJob.php`)

- `ShouldQueue`, takes a `year` parameter, calls `TenderNedClient::fetchYear()`,
  filters by CPV scope, then `TenderNedRecordMapper` per matching record
  inside a per-record DB transaction (one record's mapping failure does not
  lose the rest of the file), mirroring `FetchTedNoticesJob`.
- Not registered on the scheduler and not dispatched anywhere automatically.

### Fixtures

Small excerpts (a handful of real records, trimmed) taken from the verified
2016 dataset download, covering: a CPV-matching record without an award, a
CPV-matching record with an award/winner/value, a record without a buyer
role present, and a malformed/incomplete record for the batch-resilience test.

## Non-goals

- The Atom "RSS" freshness feed (no CPV code available without an extra
  per-notice fetch or free-text matching; a separate future ticket if pursued).
- The credentialed XML API (currently suspended for new requests by
  TenderNed itself).
- Full `OpportunityLot`/`OpportunityLotRevision` population from `tender.lots[]`
  (present in the data but deferred to keep this connector's scope comparable
  to CLA-412's; CLA-410 already allows zero lots per opportunity).
- Any scheduled/automatic recurring fetch.
- Deduplication or cross-source merging between TED and TenderNed (a BE/NL/DE
  tender above the EU threshold can legitimately appear in both; merging is
  explicitly out of the CLA-410 foundation's scope).
- Scoring, matching, ranking, or capability comparison.
- Any Filament resource, route, or API endpoint.
- A `raw_payload`/source-payload storage column or table.
- Special handling beyond documented null-out for the extreme/placeholder
  values the OCP registry flags (e.g. `999999999999.99`); a dedicated
  cleaning rule is a follow-up if it proves necessary against real data.

## Acceptance outcomes

1. `TenderNedClient::fetchYear()` downloads and decodes a real year's dataset
   file; tested against a recorded fixture, never a live download.
2. A CPV-matching record fixture maps to exactly one `Opportunity`, one
   `OpportunityNotice`, and (when a buyer party exists) a `Buyer`, using only
   existing CLA-410 columns.
3. Re-processing the same fixture does not duplicate the `Opportunity` or the
   `OpportunityNotice`.
4. A record without an award/value persists `value_amount = null`, not zero;
   a record without a buyer-role party leaves the notice's buyer null.
5. CPV matching correctly strips TenderNed's check-digit suffix before
   comparing against the shared scope.
6. `FetchTenderNedNoticesJob` is dispatchable and testable but is not
   registered on any scheduler and is not dispatched by any boot/service-provider
   code.
7. No route, Filament resource, command, mailable, notification, or
   non-dataset external call is added.

## Measurable success

- **0** live downloads in the automated test suite (fixtures only).
- **0** duplicate `Opportunity`/`OpportunityNotice` rows when the same fixture
  is processed twice.
- **0** fabricated `value_amount`/`value_currency`/`buyer_id` when the source
  record does not supply the corresponding data.
- **0** scheduler entries, routes, or Filament resources added.
- CPV scope reused unchanged from CLA-412 (no divergent second list).

## Dependencies

- CLA-410 Opportunities foundation (Done).
- CLA-412 (Done) — reuses `TedCpvScope` and the connector pattern
  (`Services`/`Jobs` directories already exist and are already the module's
  one deliberate operational exception).
- Laravel's HTTP client for the dataset download; PHP's `zlib`/gzip decoding
  for `.jsonl.gz`.
- Public TenderNed/OCP dataset (`data.open-contracting.org`), no credentials.

## Risks and mitigations

| Risk | Mitigation |
|---|---|
| Wrong assumption that the feed is RSS 2.0 with CPV codes. | Verified live: it is Atom, no CPV code, explicitly out of scope. |
| Relying on an XML API path that is actually suspended. | Verified on TenderNed's own page; dropped from scope entirely. |
| CPV check-digit suffix silently breaks scope matching. | Verified against a real record; explicit normalization step designed and tested. |
| Extreme/placeholder values (999999999999.99, 0.01 EUR) treated as real. | Documented as a known data-quality issue from the source; a follow-up cleaning ticket if it proves material, not silently "fixed" without evidence. |
| Downloading the full 68MB dataset on every run. | Year-scoped download only, on demand, matching the confirmed decision. |
| Duplicate ingestion across TED and TenderNed for the same real tender. | Explicitly out of scope (cross-source dedup); each connector's `OpportunitySource` keeps its own identity space, per CLA-410. |

## Rollback

No schema change. Rollback removes the client, mapper, job, and fixtures; no
migration reversal needed.

## Alternatives considered

| Alternative | Decision |
|---|---|
| Build the Atom-feed freshness path now. | Rejected for this proposal; no CPV code without extra work, keeps this connector's scope aligned with the OCDS-dataset value (awards/winners). |
| Wait for XML API credentials before starting. | Rejected; TenderNed's own page says new requests are queued for months, and the OCDS dataset already covers the same content plus awards. |
| Define a separate CPV list for TenderNed. | Rejected; reuse `TedCpvScope` as the single source of truth, normalize the comparison instead. |
| Download the full historical dataset. | Rejected per the confirmed decision; year-scoped, on-demand download. |

## Delivery and review gate

Estimated at 400–600 changed lines across the client, mapper, job, and
fixtures — similar order of magnitude to CLA-412. A chain/split decision is
confirmed before apply if the actual diff exceeds 400 lines.

## References

- Linear ticket **CLA-413** (OPP-004).
- OCP Data Registry: `data.open-contracting.org/en/publication/133`.
- TenderNed datasets page: `tenderned.nl/cms/nl/aanbesteden-in-cijfers/datasets-aanbestedingen`.
- `docs/oportunities/estado-del-arte-plan-revisado.md` (prior TenderNed research).
- CLA-412 `openspec/changes/opportunities-ted-connector/` (sibling connector, same architecture).
