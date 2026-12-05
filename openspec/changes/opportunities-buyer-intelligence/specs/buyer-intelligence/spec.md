# Buyer Intelligence v1 (CLA-422 / OPP-105)

Read-only aggregation over a single `Buyer`'s `OpportunityNotice` history.
No schema change, no UI. Cross-source deduplication is explicitly out of
scope (see proposal.md).

## Requirements

### Requirement: Notice count and CPV frequency

The system MUST report the total notice count for a buyer and the
frequency of each CPV code across those notices.

#### Scenario: CPV codes are flattened across multiple notices

- GIVEN a buyer with two notices, one with CPV codes `[A, B]` and one with `[A]`
- WHEN summarized
- THEN `topCpvCodes` SHALL report `A => 2, B => 1`

### Requirement: Typical value is never blended across currencies

The system MUST report a median value per currency actually observed,
never one number mixing different currencies.

#### Scenario: Two currencies produce two separate entries

- GIVEN a buyer with notices valued in EUR and in another currency
- WHEN summarized
- THEN `typicalValueByCurrency` SHALL contain one entry per currency, each computed only from that currency's notices

#### Scenario: A notice without a known value is excluded, not zeroed

- GIVEN a buyer with one notice of known value and one with `value_amount = null`
- WHEN summarized
- THEN the median SHALL be computed only from the known value, not from a fabricated zero

### Requirement: Source status stays raw, never normalized into a fabricated taxonomy

`sourceStatusBreakdown` MUST report the raw `source_status` string per
notice, never a mapped/normalized "procedure type" the foundation schema
does not actually define.

#### Scenario: A buyer with no notices returns an empty, valid summary

- GIVEN a buyer with zero notices
- WHEN summarized
- THEN `noticeCount` SHALL be `0` and every breakdown SHALL be empty, with no exception raised
