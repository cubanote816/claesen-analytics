# CLA-567 — RIB document manifest connector (OPP-103c)

## Proposal

Fetch a RIB-hosted tender's public detail page and parse the **manifest**
of its procurement documents — name, category, folder path and download
URL for each file — into a new append-only table. No file bytes are
downloaded. Pure PHP, deterministic, no LLM, no Docling, no new
infrastructure.

## Problem

CLA-565 persists each notice's BT-15 document URL but never follows it.
CLA-566 (spike) then sampled ~20 live TED notices and found ~14 distinct
e-procurement platforms behind those URLs, of which **RIB was the only
one with confirmed anonymous, no-account document access** (verified by
downloading a real 2 MB PDF with no session).

This ticket turns that one proven portal into a real capability.

## Scope decision: the manifest, not the bytes

The value chain is:

```
BT-15 URL (CLA-565) -> manifest (this ticket) -> document text (needs
Docling; deferred infra decision) -> extraction (exists, CLA-417 WU2)
```

Downloading ~115 multi-megabyte files per tender has **no consumer**
until the text-conversion decision is made, and commits storage for
nothing. The manifest is independently useful: a reviewer can see that a
tender ships a `Beleuchtungsberechnung` (lighting calculation) or a
`Lastenheft` (requirements spec) without transferring a byte of it.

File sizes are a deliberate non-goal: obtaining them would mean ~115 HEAD
requests per tender for marginal benefit.

## Verified structure (live, 2026-09-19)

Against real notice `533553-2026` (DE, tunnel lighting, deadline
2026-10-22, genuinely open):

- Documents are **embedded JSON** inside the page's `getAllDocuments()`
  script: `documentsNotices`, `documentsAttachments`,
  `documentsAttachmentsChanged`, `documentsQuestionsAnswers`,
  `documentsOfferInformation`. Several sibling variables
  (`documentsApplicationForm`, `documentsAdditional`, …) arrive as
  literal `null` and must be tolerated.
- **Each file is a self-contained node**: its label and its download URL
  live in the same `data[0].value` string. There are no parallel arrays
  to pair by index — structurally avoiding the trap CLA-565 did hit.
- Nodes form a **tree**: `icon: "folder"` nodes carry child `rows`,
  `icon: "file"` nodes carry an `<a href>`. Observed depth up to 3.
  A recursive walk yields **114 files across 4 captured categories**,
  preserving each file's folder path (e.g.
  `Award documents Part 2/Planungsunterlagen`).
- `documentsOfferInformation` is **excluded**: its only real entry is
  "Invoke help for electronic tender", linking over plain HTTP to RIB's
  help page about their signing tool. It is a UI affordance, not tender
  content, and it is the only entry on the whole page whose URL is not a
  download link. This was caught by the parser's own test asserting every
  document URL is an `https://` link — the assertion was kept and the
  category dropped, rather than loosening the assertion to accommodate it.
- Download URLs are **absolute and embedded**
  (`my.vergabe.bayern.de/remote/download.php?k=<hash>`). They are read
  from the content and **never constructed**, so a RIB portal on a
  different host works unchanged.

## First-class edge case: a withdrawn tender

`platformId/5/tenderId/156182` returns **HTTP 200** with the message
"Announcement not found — The desired announcement is no longer publicly
available. Each tender has a period in which it is publicly available."
and **no document blocks at all**.

This is the same expiry behaviour CLA-566 observed across several
portals. The parser therefore reports an explicit status and MUST
distinguish *withdrawn* from *present but empty*. Detection is
**structural** (no `var documents…` declarations rendered), never a match
on the prose — the same page is served in several languages, so matching
translated text would be fragile by construction.

## Work Units

- **WU1** — `opportunities_notice_document_manifests` migration +
  `NoticeDocumentManifest` append-only model + `RibManifestStatus` enum.
- **WU2** — `RibTenderClient` (fetch the public detail page, same bounded
  backoff as `TedClient`) + `RibDocumentManifestParser` (embedded JSON →
  recursive walk → flat file list with folder paths), tested against the
  two committed real fixtures with zero network calls.
- **WU3** — `FetchRibDocumentManifestJob`: queueable, **not registered in
  the scheduler, not dispatched automatically**, same inertness pattern
  as every other connector. Guards that the notice actually carries a RIB
  document URL before fetching.

## Non-goals

- Downloading document bytes.
- File sizes / HEAD requests.
- Docling, OCR, embeddings, any LLM.
- The other ~13 portals from the CLA-566 spike — each is its own ticket
  if the user decides to pursue them, following the same one-clean-class-
  per-source convention as the four notice connectors.
- Populating `OpportunityLot`.

## Acceptance outcomes

- The manifest is parsed from a committed real fixture with no network
  access in the suite.
- The walk is recursive and each file retains its folder path.
- A file's name and URL always come from the same node.
- A withdrawn tender produces an explicit status distinct from a tender
  that genuinely has zero documents.
- A `null` document category is tolerated, never a fatal error.
- Re-parsing identical content for the same notice does not duplicate
  rows.

## Rollback

Drop `opportunities_notice_document_manifests`; delete the model, enum,
client, parser, job, tests and fixtures. No existing table or mapper is
modified, so nothing else depends on it.
