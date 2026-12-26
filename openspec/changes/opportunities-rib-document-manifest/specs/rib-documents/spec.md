# RIB Document Manifest (CLA-567 / OPP-103c)

Deterministic parsing of a RIB-hosted tender page into a manifest of the
procurement documents it publishes. No bytes are downloaded, no LLM is
involved, no lot is populated.

## Requirements

### Requirement: A file's name and download URL always come from the same node

The parser MUST read each document's label and URL from the same JSON
node. It MUST NOT collect labels and URLs into separate lists and pair
them by position.

#### Scenario: Every parsed file carries its own URL

- GIVEN the real fixture of a RIB tender publishing 115 files
- WHEN the manifest is parsed
- THEN every returned file SHALL have a non-empty `name` and a non-empty `url`
- AND each `url` SHALL be the one contained in that same file's own node

### Requirement: The document tree is walked recursively, preserving folder paths

Folder nodes carry children; file nodes carry links. The parser MUST
descend into children and record the folder path each file was found
under.

#### Scenario: Files nested under a folder keep their path

- GIVEN a category whose files sit under a folder named `Award documents Part 1`
- WHEN the manifest is parsed
- THEN those files SHALL record `Award documents Part 1` as their folder path
- AND files at the top level of a category SHALL record an empty path

#### Scenario: The full real tender yields every file across all categories

- GIVEN the real fixture of a RIB tender
- WHEN the manifest is parsed
- THEN 114 files SHALL be returned
- AND they SHALL span the categories `notices`, `attachments`, `attachments_changed` and `questions_answers`

### Requirement: RIB's own interface links are not recorded as tender documents

The `documentsOfferInformation` category holds a link to RIB's help page
about their signing tool, not tender content. It MUST NOT be recorded as
a document.

#### Scenario: The help link is excluded

- GIVEN the real fixture, whose `documentsOfferInformation` entry links to `mit_avasign.html` over plain HTTP
- WHEN the manifest is parsed
- THEN no returned document SHALL reference that help page
- AND every returned document's URL SHALL be an `https://` download link

### Requirement: A withdrawn tender is an explicit status, not an empty manifest

A RIB page whose document blocks were never rendered MUST report a
distinct status. Detection MUST be structural, never a match against the
page's human-readable prose, because that prose is localized.

#### Scenario: Tender no longer publicly available

- GIVEN the real fixture of a RIB page returning HTTP 200 with no document blocks
- WHEN the manifest is parsed
- THEN the status SHALL be `no_longer_public`
- AND the file list SHALL be empty
- AND this SHALL be distinguishable from a tender whose categories are present but contain no files

#### Scenario: A null document category is tolerated

- GIVEN a page where some document categories are the literal `null`
- WHEN the manifest is parsed
- THEN those categories SHALL contribute no files
- AND no error SHALL be raised

### Requirement: Download hosts are read from the content, never constructed

#### Scenario: URLs are taken verbatim from the page

- GIVEN a tender whose download links point at `my.vergabe.bayern.de`
- WHEN the manifest is parsed
- THEN the stored URLs SHALL retain that exact host
- AND the parser SHALL NOT assemble a URL from a hardcoded host

### Requirement: Manifests are append-only and re-parsing is idempotent

#### Scenario: Re-fetching identical content

- GIVEN a notice whose manifest has already been stored from given page content
- WHEN the same content is parsed again for that notice
- THEN the stored manifest row count for that notice SHALL remain 1

#### Scenario: Mutating a stored manifest

- GIVEN a stored manifest row
- WHEN an update is attempted on it
- THEN a `LogicException` SHALL be raised

### Requirement: Only notices carrying a RIB document URL are fetched

#### Scenario: A notice whose documents live on another portal

- GIVEN a notice whose stored document references point at a non-RIB host
- WHEN the job runs for it
- THEN no HTTP request SHALL be made
- AND no manifest SHALL be stored
