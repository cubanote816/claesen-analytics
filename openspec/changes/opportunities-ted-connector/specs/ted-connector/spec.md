# TED Connector (CLA-412 / OPP-003)

This specification defines the Opportunities module's first real external
connector: a client for the EU TED Search API and a mapper that persists
matched notices directly into the CLA-410 foundation entities. It changes no
foundation schema and adds no automatic/scheduled behavior.

## Requirements

### Requirement: TED search client with bounded backoff

The system MUST provide a client that issues `POST` requests to the TED
Search API (`https://api.ted.europa.eu/v3/notices/search`) with an expert
query, an explicit field allowlist, and a result limit. On a `429`, a `5xx`
response, or a request timeout, the client MUST retry with exponential
backoff up to a bounded number of attempts, then fail explicitly rather than
retry indefinitely or hang silently.

#### Scenario: Successful search returns decoded notices

- GIVEN a recorded successful TED response fixture
- WHEN the client searches with a CPV expert query
- THEN it SHALL return the decoded list of matched notices

#### Scenario: Backoff on rate limiting

- GIVEN a recorded `429` response followed by a recorded successful response
- WHEN the client searches
- THEN it SHALL retry with backoff and SHALL return the successful result
- AND it SHALL NOT exceed the bounded retry count

#### Scenario: Bounded failure

- GIVEN a recorded response that fails on every retry attempt
- WHEN the client searches
- THEN it SHALL raise an explicit failure after the bounded retry count
- AND it SHALL NOT retry indefinitely

### Requirement: Claesen CPV scope excludes non-lighting codes

The connector's CPV expert query MUST be built only from codes verified
against the official CPV vocabulary as relevant to Claesen's lighting,
electrical, mast, and sports-infrastructure capabilities. It MUST NOT include
`34991000` (a distinct, unrelated "Field operating lights" code).

#### Scenario: Scope excludes the wrong mast code

- GIVEN the connector's CPV scope
- WHEN the codes are inspected
- THEN `34991000` SHALL NOT be present
- AND `34928510` SHALL be present

### Requirement: Direct mapping without a raw payload store

Each matched TED notice MUST be mapped directly into `Opportunity`,
`OpportunityNotice`, `OpportunityLot` (when lot data is present), and `Buyer`
(when buyer data is present) using only columns already defined by the CLA-410
foundation. The mapper MUST NOT introduce or write to a raw-payload storage
column or table.

#### Scenario: A notice fixture maps to the foundation entities

- GIVEN a recorded TED notice fixture with a publication number, title,
  publication date, value, currency, and buyer identifier
- WHEN the mapper processes it under the `ted` source
- THEN exactly one `Opportunity` SHALL exist for that publication number
- AND exactly one `OpportunityNotice` SHALL exist with that data
- AND a `Buyer` SHALL exist with the fixture's buyer identifier and name

#### Scenario: No raw payload is persisted

- GIVEN the mapper has processed a fixture
- WHEN the Opportunities schema is inspected
- THEN no column or table SHALL contain the notice's full raw JSON response

### Requirement: Unknown values remain unknown, never fabricated or zero

When a TED notice omits a value the mapper would otherwise populate, the
mapper MUST leave the corresponding foundation field null. It MUST NOT
substitute zero for a missing value, MUST NOT fabricate a buyer identifier
from a buyer name when `buyer-identifier` is absent, and MUST NOT assign an
affirmative `normalized_status` for a notice type it does not recognize.

#### Scenario: Missing value stays null, not zero

- GIVEN a recorded TED notice fixture without `total-value`
- WHEN the mapper processes it
- THEN `value_amount` SHALL be null, not zero
- AND `value_currency` SHALL be null

#### Scenario: Missing buyer identifier leaves the buyer unset

- GIVEN a recorded TED notice fixture without `buyer-identifier`
- WHEN the mapper processes it
- THEN the resulting notice SHALL have a null buyer
- AND no `Buyer` row SHALL be fabricated from the buyer name alone

#### Scenario: Unrecognized notice type stays unknown

- GIVEN a recorded TED notice fixture whose notice type is not in the
  mapper's closed status mapping
- WHEN the mapper processes it
- THEN `normalized_status` SHALL be `unknown`

### Requirement: Idempotent ingestion

Processing the same TED notice more than once MUST NOT create a duplicate
`Opportunity` and MUST NOT create a duplicate `OpportunityNotice` revision for
an unchanged notice. Ingestion MUST rely on the CLA-410 uniqueness
constraints already defined on `(opportunity_source_id, external_process_id)`
and `(opportunity_source_id, opportunity_id, external_notice_id,
revision_scope_key)`.

#### Scenario: Re-processing the same fixture is a no-op

- GIVEN a fixture has already been mapped once
- WHEN the same fixture is processed again
- THEN the `Opportunity` count for that publication number SHALL remain 1
- AND the `OpportunityNotice` count for that notice/revision SHALL remain 1

### Requirement: Queued but not scheduled

A queued job MUST perform the real TED fetch-and-map work. The job MUST NOT
be registered on the scheduler and MUST NOT be dispatched automatically from
module boot, a service provider, or any other code path introduced by this
change.

#### Scenario: Job exists but nothing triggers it automatically

- GIVEN the Opportunities module is enabled
- WHEN `schedule:list` and the module's boot path are inspected
- THEN the TED fetch job SHALL NOT appear on the schedule
- AND no boot-time code SHALL dispatch it

### Requirement: Tests never call the live TED API

All automated tests for the client and mapper MUST run against recorded
fixtures using a faked HTTP client. No automated test MAY perform a live
network request to `api.ted.europa.eu`.

#### Scenario: Test suite runs without network access

- GIVEN the Opportunities test suite for this connector
- WHEN it runs with the HTTP client faked against fixtures
- THEN all assertions SHALL pass without any live network call
