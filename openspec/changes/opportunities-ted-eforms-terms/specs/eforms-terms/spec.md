# TED eForms Terms (CLA-565 / OPP-103a)

Deterministic parsing of a TED notice's eForms XML into structured
tendering terms. No LLM, no document download, no lot population.

## Requirements

### Requirement: Absent source fields are unknown, never fabricated or defaulted

A field the real XML does not contain MUST be stored as `null`/empty. The
tender-guarantee requirement in particular MUST be tri-state: explicit
`true`, explicit `false`, or `null` when the element is absent.

#### Scenario: Guarantee element absent

- GIVEN notice 5863-2025, whose XML contains no `cac:RequiredFinancialGuarantee`
- WHEN its terms are parsed
- THEN `tender_guarantee_required` SHALL be `null`
- AND SHALL NOT be `false`

#### Scenario: Guarantee explicitly false

- GIVEN notice 27268-2025, whose XML contains `GuaranteeTypeCode` = `false`
- WHEN its terms are parsed
- THEN `tender_guarantee_required` SHALL be `false`

#### Scenario: No award criteria at all

- GIVEN notice 16021-2025, a restricted procedure whose XML contains no `cac:AwardingCriterion`
- WHEN its terms are parsed
- THEN `award_criteria` SHALL be an empty list
- AND no exception SHALL be raised

### Requirement: Requirements are read per parent element, never zipped by position

Each tenderer requirement's code and description MUST come from the same
`cac:SpecificTendererRequirement` element. The parser MUST NOT pair a flat
list of codes against a flat list of descriptions.

#### Scenario: Many codes, one description

- GIVEN notice 5863-2025, with 23 requirement type codes but only 1 non-empty description
- WHEN its terms are parsed
- THEN 23 requirements SHALL be recorded
- AND exactly 1 of them SHALL carry a description
- AND the other 22 SHALL have `description: null`

#### Scenario: Codes with no descriptions at all

- GIVEN notice 16021-2025, whose 4 raw requirement elements repeat across 3 lots as 2 distinct codes, none carrying a description
- WHEN its terms are parsed
- THEN 2 distinct requirements SHALL be recorded, each with `description: null`

#### Scenario: Requirement list names are preserved distinctly

- GIVEN a notice whose requirements mix `exclusion-ground`, `missing-info-submission` and `reserved-procurement`
- WHEN its terms are parsed
- THEN each requirement SHALL retain its own `list_name`
- AND requirements of different list names SHALL NOT be merged into one category

### Requirement: A document reference without a URI is kept, not discarded or invented

#### Scenario: Document reference carrying only a type

- GIVEN notice 15802-2025, which has a `CallForTendersDocumentReference` with a `DocumentType` but no `cbc:URI`
- WHEN its terms are parsed
- THEN that reference SHALL be recorded with `uri: null`
- AND no URL SHALL be synthesized for it

#### Scenario: Real document URLs are captured verbatim

- GIVEN notice 5863-2025, whose document reference URI points at `vergabe24.de`
- WHEN its terms are parsed
- THEN that exact URI SHALL be stored unmodified

### Requirement: A buyer's pointer is stored verbatim, never resolved

When a buyer defers detail to the tender documents, the parser records the
pointer text as-is. It MUST NOT fetch the documents, and MUST NOT infer the
deferred content.

#### Scenario: Selection detail deferred to the tender documents

- GIVEN notice 15074-2025, whose requirement description is `"Zie selectieleidraad in bijlage."` ("see the selection guide in the attachment")
- WHEN its terms are parsed
- THEN that description SHALL be stored verbatim
- AND no tender document SHALL be downloaded

### Requirement: Lot-level repetition is flattened to distinct values with the lot count retained

#### Scenario: Several lots repeating identical criteria

- GIVEN notice 15802-2025, with 3 lots repeating the same price criterion
- WHEN its terms are parsed
- THEN `lot_count` SHALL be 3
- AND the repeated identical criterion SHALL appear once in `award_criteria`

#### Scenario: Bilingual submission languages

- GIVEN notice 16021-2025, a Belgian notice whose lots repeat `NLD` and `FRA`
- WHEN its terms are parsed
- THEN `submission_languages` SHALL contain both `NLD` and `FRA`, without duplicates

### Requirement: Terms are append-only and re-parsing is idempotent

Parsed terms MUST follow the module's append-only rule, and re-parsing
identical XML for the same notice MUST NOT create a second row.

#### Scenario: Re-parsing the same XML

- GIVEN a notice whose terms have already been parsed from a given XML
- WHEN the same XML is parsed again for that notice
- THEN the stored row count for that notice SHALL remain 1

#### Scenario: Mutating a stored terms row

- GIVEN a stored `NoticeTerms` row
- WHEN an update is attempted on it
- THEN a `LogicException` SHALL be raised
