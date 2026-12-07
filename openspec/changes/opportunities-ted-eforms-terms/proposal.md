# CLA-565 — TED eForms terms parser (OPP-103a)

## Proposal

Download a TED notice's eForms XML and parse its **structured** tendering
terms — procedure type, award criteria, tender-guarantee requirement,
tenderer requirements (exclusion grounds etc.), submission languages, and
the BT-15 procurement-documents URLs — into a new append-only table. Pure
PHP, deterministic, no LLM, no Docling, no vector store, no new
infrastructure.

## Problem

CLA-421 (Document Intelligence v1) proposes extracting "deadline, CPV,
facturación mínima, referencias exigidas, criterios de adjudicación,
garantías, idioma, procedimiento" from tender PDFs via a Python Docling
service, hybrid BM25+dense retrieval, a cross-encoder reranker and an LLM.

A read-only analysis (2026-09-19, verified live) found that premise is
substantially wrong for TED:

1. **TED's API already exposes `links.xml`** — the complete eForms XML of
   the notice — and most of those fields are *structured elements* in it,
   not prose buried in a 300-page PDF.
2. **No connector captures any of it today.** `TedNoticeMapper` reads only
   `links.htmlDirect` (the notice's HTML page).
3. The ContractEval F1 ≈0.64 ceiling the ticket cites applies to LLM
   extraction of clauses from free text. Parsing has no such ceiling, so
   the correct design consequence is to **maximize the share of fields
   that never touch an LLM**, leaving the ceiling to apply only to the
   residual.

## Verified field paths (5 real notices, live)

Probed against 5 real 2025 BE/DE lighting notices now committed as
fixtures (`5863`, `15074`, `15802`, `16021`, `27268`):

| Field | Path | Observed |
| --- | --- | --- |
| Procedure type (BT-105) | `//cbc:ProcedureCode[@listName="procurement-procedure-type"]` | always exactly 1: `open`, `restricted`, `neg-w-call` |
| Award criterion type | `//cac:AwardingCriterion//cbc:AwardingCriterionTypeCode` | `price`; **absent entirely in 16021** |
| Award criterion weight | `//efac:AwardCriterionParameter/efbc:ParameterNumeric` | `1`, `100`, `100.00` |
| Tender guarantee (BT-75) | `//cac:RequiredFinancialGuarantee/cbc:GuaranteeTypeCode` | `true`/`false`; **absent entirely in 5863** |
| Tenderer requirements | `//cac:SpecificTendererRequirement` | listNames `exclusion-ground`, `missing-info-submission`, `reserved-procurement` |
| Notice language | `//cbc:NoticeLanguageCode` | single value |
| Submission languages | `//cac:TenderingTerms//cac:Language/cbc:ID` | repeated per lot; BE 16021 is genuinely `NLD`+`FRA` |
| **Documents URL (BT-15)** | `//cac:CallForTendersDocumentReference` → `.//cbc:URI` + `cbc:DocumentType` | 4 distinct portals: `dtvp.de`, `publicprocurement.be`, `vergabe.niedersachsen.de`, `vergabe24.de` |

## Three real traps the design must respect

1. **Counts are not parallel — never zip positionally.** 5863 has 23
   requirement type codes but only 1 description; 16021 has 4 type codes
   and **zero** descriptions. Reading two flat lists and pairing them by
   index would fabricate pairings that do not exist in the source. The
   parser MUST iterate each `cac:SpecificTendererRequirement` parent
   element and read that element's own children. Same family of bug as
   the `iterator_to_array()` collapse CLA-441 already hit on NRW.
2. **A document reference can exist with no URI.** 15802 and 27268 each
   carry a `CallForTendersDocumentReference` with a `DocumentType` but no
   `cbc:URI` at all. `uri` stays `null`; the reference is not discarded
   and no URL is invented.
3. **Absence is tri-state, never `false`.** `tender-guarantee-required`
   is missing entirely from 5863 — that is "not stated", which is
   different from the explicit `false` in 15802/27268 and the explicit
   `true` in 16021. Stored as a **nullable** boolean, matching the
   module's existing unknown/zero distinction rule.

## Scope decision: a separate append-only table, not columns on notices

`opportunities_notices` uses `GuardsAppendOnlyRecords` with
`UPDATED_AT = null` and throws `LogicException` on update (proved by
`TenderNedRecordMapperTest::test_a_mapped_record_cannot_be_mutated_afterward`).
This enrichment is a **second pass with its own HTTP fetch**, so it
cannot write back onto the notice row. A separate table is therefore
forced by the existing invariant, not a style preference — and it is
exactly the shape CLA-417 WU2 already used for
`opportunities_notice_extractions`.

## Scope decision: lot granularity is flattened, deliberately and visibly

Award criteria, guarantees and documents live under
`cac:ProcurementProjectLot` and repeat per lot (observed: 3, 3, 1, 1, 2
lots). `OpportunityLot` exists since CLA-410 but has never been populated
(explicitly deferred by CLA-412/413). Rather than populate lots as a side
effect of this ticket, terms are stored at notice level as **distinct**
values, with `lot_count` persisted so the flattening is auditable. Two
lots with identical criteria collapse to one entry; two lots that genuinely
differ produce two entries, so a real difference is never lost — only the
*which lot* attribution is, and that is recorded as a known limitation.

## Work Units

- **WU1** — `opportunities_notice_terms` migration + `NoticeTerms`
  append-only model + factory.
- **WU2** — `TedEformsClient` (fetch XML by publication number, same
  bounded backoff as `TedClient`) + `TedEformsTermsParser` (XML →
  structured array), tested against the 5 committed real fixtures with
  zero network calls.
- **WU3** — `ParseTedNoticeTermsJob`: queueable, **not registered in the
  scheduler, not dispatched automatically**, same inertness pattern as the
  four connectors. `ModuleInertnessTest` needs no change (`Jobs/` has been
  allowed since CLA-412).

## Non-goals

- Downloading or parsing the tender documents themselves. That is the
  real risk and belongs in its own spike: verified live that BE's BT-15
  URL returns a BOSA Vue SPA shell (HTTP 200, 1196 bytes, documents
  loaded by JS) and `evergabe-online.de/tenderdocuments.html` returns
  HTTP 400. Four distinct portals appear in a 5-notice sample.
- Docling, embeddings, reranker, Meilisearch/Qdrant. The analysis found
  CLA-421's retrieval is **intra-document**, not corpus-wide, and the real
  volume is ~174 in-scope contract notices per year for BE/NL/DE — a
  persistent vector index serves no current requirement.
- TenderNed/Germany (OCDS, not eForms). NRW already parses UBL/eForms-DE
  of the same family and likely carries the same BTs — separate ticket.
- Populating `OpportunityLot`.
- Any LLM.

## Acceptance outcomes

- Each field above is extracted from the committed real fixtures with no
  network access in the suite.
- A field genuinely absent from the source stays `null`/empty, never
  fabricated and never defaulted to zero or `false`.
- A requirement with no description yields `description: null`, never a
  description borrowed from a sibling requirement.
- A document reference with no URI is kept with `uri: null`.
- A notice whose requirement description is a pointer (15074's
  `"Zie selectieleidraad in bijlage."`) is stored verbatim — the system never invents the
  detail the buyer deferred to the tender documents. This makes the
  complete-vs-pointer ratio **measurable**, which is the number that sizes
  whether the full document-intelligence pipeline is worth building.
- Re-parsing the same XML for the same notice does not duplicate rows.

## Rollback

Drop `opportunities_notice_terms`; delete the model, factory, client,
parser, job and tests; delete the fixtures. No change to any existing
table or mapper, so nothing else depends on it.
