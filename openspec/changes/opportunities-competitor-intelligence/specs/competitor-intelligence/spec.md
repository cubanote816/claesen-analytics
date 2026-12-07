# Competitor Intelligence v1 (CLA-423 / OPP-106)

This specification defines winner-name capture on TenderNed notices and a
read-only aggregation service, `CompetitorIntelligence`, that summarizes
one competitor's win history by raw winner name. No cross-source
competitor identity, no schema beyond one nullable column, no UI.

## Requirements

### Requirement: Winner name is captured from the same award used for value

`TenderNedRecordMapper` MUST persist `winner_name` from the first
supplier of the same award chosen to resolve `value_amount`/
`value_currency`, never from a different award.

#### Scenario: A full record with an award populates winner_name

- GIVEN a TenderNed OCDS record with one award carrying a supplier and a value
- WHEN the record is mapped
- THEN `winner_name` SHALL equal that award's first supplier's `name`

#### Scenario: A record without an award leaves winner_name null

- GIVEN a TenderNed OCDS record with no award carrying both a supplier and a value
- WHEN the record is mapped
- THEN `winner_name` SHALL be `null`
- AND `value_amount`/`value_currency` SHALL also be `null` (same award, same fallback)

### Requirement: A competitor with no wins returns an empty valid summary

`CompetitorIntelligence::summarize()` MUST return a summary with
`winCount = 0` and empty breakdowns for a winner name with no matching
notices, never throw.

#### Scenario: Unknown winner name

- GIVEN no `OpportunityNotice` row has `winner_name` equal to the queried name
- WHEN the summary is computed
- THEN `winCount` SHALL be `0`
- AND `topCpvCodes`/`typicalValueByCurrency` SHALL be empty arrays

### Requirement: CPV frequency and currency-separated value follow BuyerIntelligence's rules exactly

The same rules CLA-422 established for `Buyer` apply unchanged to
competitors: CPV codes are flattened and counted across all matching
notices; a currency's typical value is a median computed only from
notices with a known value in that currency, never blended across
currencies, never zeroed for an unknown value.

#### Scenario: Two currencies never blend

- GIVEN a competitor with wins recorded in both EUR and USD
- WHEN the summary is computed
- THEN `typicalValueByCurrency` SHALL contain one separate median per currency

#### Scenario: An unknown value is excluded, not zeroed

- GIVEN a competitor with one notice of known value and one notice with no known value
- WHEN the summary is computed
- THEN `winCount` SHALL count both notices
- AND `typicalValueByCurrency` SHALL be computed only from the notice with a known value
