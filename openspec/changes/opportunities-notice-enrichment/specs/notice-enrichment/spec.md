# Notice Enrichment (CLA-540 / OPP-006a)

Adds `country_code`, `cpv_codes` and `submission_deadline_at` to
`opportunities_notices`, populated by the existing TED and TenderNed mappers
from fields both connectors already receive. Prerequisite for CLA-417
(Scoring v1). No scoring, no UI, no scheduler change.

## Requirements

### Requirement E1: Columns are additive and nullable

The migration MUST add `country_code`, `cpv_codes` and
`submission_deadline_at` without a default value and MUST be reversible.

#### Scenario: Migration reverses cleanly

- WHEN the migration is rolled back
- THEN `opportunities_notices` SHALL no longer have the three columns
- AND all other columns and data SHALL be unaffected

### Requirement E2: TED mapper populates all three from verified fields

`TedNoticeMapper` MUST set `country_code` from `buyer-country[0]`,
`cpv_codes` from the deduplicated `classification-cpv` array, and
`submission_deadline_at` from the earliest paired
`deadline-receipt-tender-date-lot`/`deadline-receipt-tender-time-lot` entry.

#### Scenario: A TED notice with full fields maps correctly

- GIVEN a fixture notice with `buyer-country: ["FRA"]`,
  `classification-cpv: ["45316110","50232100","45316110"]`,
  `deadline-receipt-tender-date-lot: ["2025-02-05+01:00"]`,
  `deadline-receipt-tender-time-lot: ["10:00:00+01:00"]`
- WHEN mapped
- THEN `country_code` SHALL be `FRA`
- AND `cpv_codes` SHALL be `["45316110","50232100"]`
- AND `submission_deadline_at` SHALL equal 2025-02-05T10:00:00+01:00

#### Scenario: Multiple lots use the earliest deadline

- GIVEN two lot deadlines `2025-03-01+01:00 09:00:00+01:00` and
  `2025-02-15+01:00 17:00:00+01:00`
- WHEN mapped
- THEN `submission_deadline_at` SHALL equal 2025-02-15T17:00:00+01:00

### Requirement E3: TenderNed mapper populates all three from verified fields

`TenderNedRecordMapper` MUST set `country_code` from the buyer-role party's
`address.countryName`, `cpv_codes` from the normalized
`tender.classification.id`, and `submission_deadline_at` from
`tender.tenderPeriod.endDate`.

#### Scenario: A TenderNed record with full fields maps correctly

- GIVEN a fixture record with a buyer-role party `address.countryName = "NL"`,
  `tender.classification.id = "45316110-9"`, and
  `tender.tenderPeriod.endDate = "2025-02-05T10:00:00.000+01:00"`
- WHEN mapped
- THEN `country_code` SHALL be `NL`
- AND `cpv_codes` SHALL be `["45316110"]`
- AND `submission_deadline_at` SHALL equal 2025-02-05T10:00:00+01:00

### Requirement E4: Absent source data stays null

When a connector's source record omits any of the three fields, the
corresponding column MUST remain null — never a fabricated default such as
an empty array, zero date, or guessed country.

#### Scenario: A notice without deadline or CPV fields

- GIVEN a TED fixture notice with no `classification-cpv` and no deadline fields
- WHEN mapped
- THEN `cpv_codes` SHALL be null
- AND `submission_deadline_at` SHALL be null

#### Scenario: A TenderNed record without a buyer-role party

- GIVEN a record whose `parties[]` has no `buyer` role
- WHEN mapped
- THEN `country_code` SHALL be null

### Requirement E5: No regression on existing connector behavior

Enrichment MUST NOT change any previously verified mapping (title,
description, value, buyer, status, idempotency, append-only guard).

#### Scenario: Full connector and foundation suites stay green

- WHEN the full Opportunities test suite runs after this change
- THEN every previously passing test SHALL still pass
