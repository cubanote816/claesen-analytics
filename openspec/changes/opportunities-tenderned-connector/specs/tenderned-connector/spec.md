# TenderNed Connector (CLA-413 / OPP-004)

This specification defines the Opportunities module's second external
connector: a client for TenderNed's downloadable OCDS dataset and a mapper
that persists matching contracting processes directly into the CLA-410
foundation entities. It changes no foundation schema and adds no
automatic/scheduled behavior. It reuses `TedCpvScope` from CLA-412 as the
single CPV source of truth.

## Requirements

### Requirement: Year-scoped OCDS dataset download

The system MUST provide a client that downloads a single year's TenderNed
OCDS dataset file (`{year}.jsonl.gz`) on demand and yields decoded JSON Lines
records. It MUST NOT download the full historical dataset by default.

#### Scenario: Fetching a year yields decoded records

- GIVEN a recorded fixture representing one year's gzip-compressed JSON Lines file
- WHEN the client fetches that year
- THEN it SHALL yield each record as a decoded array

### Requirement: CPV scope match tolerates the check-digit suffix

TenderNed's `tender.classification.id` MAY carry a CPV check-digit suffix
(e.g. `45316110-9`) that TED's bare `classification-cpv` field does not. The
connector MUST normalize this suffix away before comparing against the shared
CPV scope, and MUST NOT maintain a second, divergent CPV list.

#### Scenario: A suffixed CPV code matches the shared scope

- GIVEN a record with `tender.classification.id = "45316110-9"`
- WHEN the connector checks it against the CPV scope
- THEN it SHALL be treated as a match for `45316110`

### Requirement: Direct mapping without a raw payload store

Each matching OCDS release MUST be mapped directly into `Opportunity`,
`OpportunityNotice`, and `Buyer` (when a party has the buyer role) using only
columns already defined by the CLA-410 foundation. No raw-payload storage
column or table is introduced.

#### Scenario: A record fixture maps to the foundation entities

- GIVEN a recorded OCDS release fixture with an `ocid`, tender title, an
  award with a supplier and value, and a buyer-role party
- WHEN the mapper processes it under the `tenderned` source
- THEN exactly one `Opportunity` SHALL exist for that `ocid`
- AND exactly one `OpportunityNotice` SHALL exist with that data
- AND a `Buyer` SHALL exist with the buyer party's identifier and name

### Requirement: Unknown values remain unknown, never fabricated or zero

When a record omits an award, a value, or a buyer-role party, the mapper MUST
leave the corresponding foundation field null rather than substituting zero
or fabricating an identifier.

#### Scenario: No award leaves value fields null

- GIVEN a record fixture with no `awards` entries and no `tender.value`
- WHEN the mapper processes it
- THEN `value_amount` and `value_currency` SHALL be null

#### Scenario: No buyer-role party leaves the buyer unset

- GIVEN a record fixture whose `parties` array contains no entry with the
  `buyer` role
- WHEN the mapper processes it
- THEN the resulting notice SHALL have a null buyer
- AND no `Buyer` row SHALL be created for it

### Requirement: Idempotent ingestion

Processing the same OCDS release more than once MUST NOT create a duplicate
`Opportunity` and MUST NOT create a duplicate `OpportunityNotice` revision,
relying on the same CLA-410 uniqueness constraints CLA-412 already relies on.

#### Scenario: Re-processing the same fixture is a no-op

- GIVEN a fixture has already been mapped once
- WHEN the same fixture is processed again
- THEN the `Opportunity` count for that `ocid` SHALL remain 1
- AND the `OpportunityNotice` count for that notice SHALL remain 1

### Requirement: Queued but not scheduled

A queued job MUST perform the real fetch-and-map work for a given year. It
MUST NOT be registered on the scheduler and MUST NOT be dispatched
automatically from module boot, a service provider, or any other code path
introduced by this change.

#### Scenario: Job exists but nothing triggers it automatically

- GIVEN the Opportunities module is enabled
- WHEN `schedule:list` and the module's boot path are inspected
- THEN the TenderNed fetch job SHALL NOT appear on the schedule
- AND no boot-time code SHALL dispatch it

### Requirement: A single malformed record does not lose the batch

If one record in a year's file cannot be mapped, the job MUST log and
continue processing the remaining records rather than aborting the batch.

#### Scenario: One malformed record among valid ones

- GIVEN a fixture set with one malformed record between two valid ones
- WHEN the job processes the set
- THEN both valid records SHALL be ingested
- AND no exception SHALL escape the job for the malformed record

### Requirement: Tests never call the live TenderNed/OCP download

All automated tests for the client and mapper MUST run against recorded
fixtures. No automated test MAY perform a live download from
`data.open-contracting.org`.

#### Scenario: Test suite runs without network access

- GIVEN the Opportunities test suite for this connector
- WHEN it runs against fixtures only
- THEN all assertions SHALL pass without any live network call
