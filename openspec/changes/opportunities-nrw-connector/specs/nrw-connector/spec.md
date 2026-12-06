# NRW Open Data Connector (CLA-441 / OPP-011)

This specification defines the Opportunities module's third real external
connector: a client for the `evergabe.nrw.de` VMP opendata bulk endpoint and
a mapper that persists matched notices directly into the CLA-410 foundation
entities. It changes no foundation schema and adds no automatic/scheduled
behavior.

## Requirements

### Requirement: NRW opendata client with bounded backoff

The system MUST provide a client that issues a `GET` request to the
`evergabe.nrw.de` VMP opendata URL and returns the raw ZIP bytes. On a
connection failure or a `429`/`5xx` response, the client MUST retry with
exponential backoff up to a bounded number of attempts, then fail
explicitly rather than retry indefinitely.

#### Scenario: Successful fetch returns the raw batch

- GIVEN a recorded successful opendata ZIP fixture
- WHEN the client fetches the batch
- THEN it SHALL return the raw ZIP bytes unmodified

#### Scenario: Backoff on rate limiting

- GIVEN a recorded `429` response followed by a recorded successful response
- WHEN the client fetches the batch
- THEN it SHALL retry with backoff and SHALL return the successful result

#### Scenario: Bounded failure

- GIVEN a recorded response that fails on every retry attempt
- WHEN the client fetches the batch
- THEN it SHALL raise an explicit failure after the bounded retry count
- AND it SHALL NOT retry indefinitely

### Requirement: Client-side CPV scope filtering

Because the endpoint accepts no query parameters, the mapper MUST check
every notice's CPV codes against `TedCpvScope::matches()` and MUST NOT
persist any `Opportunity`/`OpportunityNotice` for a notice with no matching
CPV code.

#### Scenario: Out-of-scope notice is not persisted

- GIVEN a notice in the fixture batch whose CPV codes are all outside
  `TedCpvScope::CODES`
- WHEN the batch is mapped
- THEN no `Opportunity` or `OpportunityNotice` SHALL be created for it

#### Scenario: In-scope notice is persisted

- GIVEN a notice in the fixture batch with at least one CPV code inside
  `TedCpvScope::CODES`
- WHEN the batch is mapped
- THEN exactly one `Opportunity` and one `OpportunityNotice` SHALL be
  created for it

### Requirement: Both real notice formats map correctly

The mapper MUST recognize and correctly extract fields from both the
`NOTICE_NAT` (German national notice, any version) and the UBL eForms-DE
2.1 (`ContractNotice`, `PriorInformationNotice`, `ContractAwardNotice`)
notice formats, per the field-mapping tables in `design.md`. A root element
the mapper does not recognize MUST be skipped, logged, and MUST NOT raise
past the batch boundary.

#### Scenario: NOTICE_NAT open notice maps with a real deadline

- GIVEN the in-scope, not-yet-awarded `NOTICE_NAT` fixture notice
- WHEN it is mapped
- THEN `submission_deadline_at` SHALL equal its `RECEIPT_TENDER` value
- AND `evidence_locator` SHALL equal its `URL_PARTICIPATION` value
- AND `normalized_status` SHALL be `Active`

#### Scenario: UBL ContractAwardNotice maps as Complete

- GIVEN a `ContractAwardNotice` fixture notice with an in-scope CPV code
- WHEN it is mapped
- THEN `normalized_status` SHALL be `Complete`

#### Scenario: Unrecognized root is skipped without raising

- GIVEN the batch's own `index.xml` manifest entry (root element `NOTICES`)
- WHEN the batch is mapped
- THEN it SHALL be skipped
- AND no exception SHALL propagate past the batch

### Requirement: No raw payload storage

The mapper MUST NOT persist the raw XML of any notice in any column or
table.

#### Scenario: No raw XML column exists

- GIVEN the Opportunities schema
- WHEN inspected for any column holding a full notice payload
- THEN none SHALL exist beyond the already-defined bounded fields

### Requirement: Idempotent ingestion

Re-mapping the same batch MUST NOT create duplicate `Opportunity` or
`OpportunityNotice` rows.

#### Scenario: Re-processing the same batch is a no-op

- GIVEN a batch already mapped once
- WHEN the same batch is mapped again
- THEN the `Opportunity` and `OpportunityNotice` counts SHALL be unchanged

### Requirement: Job is dispatchable but never automatic

`FetchNrwNoticesJob` MUST be dispatchable and MUST NOT appear on the
scheduler or be dispatched from any provider/boot-time code.

#### Scenario: Job does not appear on the schedule

- GIVEN the application's registered schedule
- WHEN inspected
- THEN no event referencing `FetchNrwNoticesJob` SHALL be present

#### Scenario: No provider code dispatches the job

- GIVEN `OpportunitiesServiceProvider`'s source
- WHEN inspected
- THEN it SHALL NOT reference `FetchNrwNoticesJob` or a `::dispatch` call
