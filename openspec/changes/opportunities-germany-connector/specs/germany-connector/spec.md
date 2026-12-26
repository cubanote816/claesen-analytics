# Germany Connector (CLA-426 / OPP-102)

This specification defines the Opportunities module's fourth real external
connector: a client for Germany's OCP Data Registry publication and a
mapper that persists matched notices directly into the CLA-410 foundation
entities. It changes no foundation schema and adds no automatic behavior.

## Requirements

### Requirement: Bounded-backoff yearly bulk client

The system MUST provide a client fetching
`data.open-contracting.org/en/publication/136/download?name={year}.jsonl.gz`,
decoding gzip and JSONL, retrying with bounded exponential backoff on a
connection failure or `429`/`5xx`.

#### Scenario: Successful fetch returns decoded records

- GIVEN a recorded successful fixture response
- WHEN the client fetches a year
- THEN it SHALL return the decoded OCDS records

#### Scenario: Bounded failure

- GIVEN a response that fails on every retry attempt
- WHEN the client fetches a year
- THEN it SHALL raise after the bounded retry count, never retrying indefinitely

### Requirement: CPV codes are collected per-item, not from a tender-level field

Because Germany's real OCDS data never populates the tender-level
`classification` field, the mapper MUST collect CPV codes from every
`tender.items[].classification.id` instead.

#### Scenario: CPV resolved from items

- GIVEN a fixture record whose CPV code lives only at `tender.items[0].classification.id`
- WHEN the record is mapped
- THEN `cpv_codes` SHALL include that code, normalized

### Requirement: Buyer identity resolved from `identifier.id`

The mapper MUST key buyer identity on `buyer.identifier.id`, the field
verified present on 99.998% of real records, not the top-level `buyer.id`
field present on only 37%.

#### Scenario: Buyer resolves even without a top-level buyer.id

- GIVEN a fixture record with `buyer.identifier.id` set but no top-level `buyer.id`
- WHEN the record is mapped
- THEN a `Buyer` row SHALL be created keyed on `buyer.identifier.id`

### Requirement: Status never asserts Active for this source

Because this source provides no notice-type, status, or milestone field
in any observed record, the mapper MUST only ever resolve `Complete`
(when a real award with a supplier and value exists) or `Unknown` —
never `Active`.

#### Scenario: A record with a real award and supplier resolves Complete

- GIVEN a fixture record with an award containing suppliers and a value
- WHEN the record is mapped
- THEN `normalized_status` SHALL be `Complete`

#### Scenario: A record with no award resolves Unknown, never Active

- GIVEN a fixture record with no awards
- WHEN the record is mapped
- THEN `normalized_status` SHALL be `Unknown`

### Requirement: Submission deadline is always null for this source

The mapper MUST NOT fabricate a submission deadline from any field this
source does not actually provide.

#### Scenario: Every mapped record has a null deadline

- GIVEN any fixture record
- WHEN it is mapped
- THEN `submission_deadline_at` SHALL be null

### Requirement: No raw payload storage; idempotent ingestion

Same invariants as every other connector: no raw JSON persisted, and
re-mapping the same record never creates a duplicate.

#### Scenario: Re-processing a record is a no-op

- GIVEN a record already mapped once
- WHEN the same record is mapped again
- THEN no duplicate `Opportunity` or `OpportunityNotice` SHALL be created

### Requirement: Job is dispatchable but never automatic

`FetchGermanyNoticesJob` MUST be dispatchable and MUST NOT appear on the
scheduler or be dispatched from provider/boot-time code.

#### Scenario: Job does not appear on the schedule

- GIVEN the application's registered schedule
- WHEN inspected
- THEN no event referencing `FetchGermanyNoticesJob` SHALL be present
