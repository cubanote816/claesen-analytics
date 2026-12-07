# CLA-779 (first part) — Record the Opportunities extraction usage in ai_usage_events

- **Ticket:** CLA-779 (Gemini: migrate the Opportunities extraction to the GeminiService gate). This branch is its first part only. **Branch:** `fix/cla-779-a-extraction-usage` from `origin/main` f4937963 (CLA-773 merged). **Worktree:** `/home/totti/claesen_api_opportunities_module`.
- **Why:** after CLA-773 reached production (2026-12-07), `opportunities:evaluate` started calling Gemini (~160 BOSA evaluations on day one), but `GeminiStructuredClient` records nothing in `ai_usage_events`, so its cost is invisible in the backoffice (`/ai-usage-costs`). User, verbatim: "esto debemos de solucionarlo para poder ver el costo desde el backoffice".

## Specs

User choice (verbatim, 2026-12-07): "Registrar el consumo ya (Recomendado)" over "CLA-779 completo".

- **S1** — Every `GeminiStructuredClient::generate()` call writes one `ai_usage_events` row as `AiFeature::OpportunityExtraction` (module `opportunities`): provider, model (`modelVersion`, else the endpoint's model), input/output/cached/reasoning tokens with the gate's rules (output = candidates + thoughts), latency, estimated cost, status.
- **S2** — Failures are recorded too, with a reason code (`unsafe_endpoint`, `missing_token`, `http_<status>`, `transport`, `no_text`, `invalid_json`) or the exception class, never a message or body. A 2xx without usable text keeps its billed tokens.
- **S3** — The transport (VertexGeminiHttp hardening, seed, 5 attempts with backoff on 429/5xx) and every `ExtractionResult` are unchanged. Routing the client through `GeminiService` stays in CLA-779.
- **S4** — The feature has labels in en/nl/fr/de so it shows by name in `/ai-usage-costs`.

## Tasks

| ID | Specs | Route | Status | Commit |
|---|---|---|---|---|
| T1 | S1–S4 | parent — RED test, implementation, docs | done (L1–L2) | — |
| T2 | all | parent — full suite, commit, push, PR (user OK) | commit and PR done (L3); merge pending user OK | — |

## Log

- **L1** (2026-12-07): RED. `Modules/Opportunities/tests/Feature/GeminiStructuredClientUsageTest.php` (7 cases): 7 failed, "Undefined constant Modules\Intelligence\Enums\AiFeature::OpportunityExtraction".
- **L2** (2026-12-07): GREEN. `AiFeature::OpportunityExtraction` (`opportunity_extraction`, module `opportunities`) with labels in 4 locales; `GeminiStructuredClient` takes `AiUsageRecorder` (default instance, like `GeminiService`) and records once per call on every path. New and existing client/extraction tests: 36 passed. Docs: `CLAUDE.md` rule 16, `module-contracts.md`, `known-risks.md` now say the extraction records its usage; `known-risks.md` also corrected a CLA-773 error: `VertexEmbeddingClient` does record its usage (`docs_embedding`). Evaluations run before this deploy are not backfilled; their cost is only in Google Cloud Billing.
- **L3** (2026-12-07): full suite: 6 failed (`MultipleRecordsFoundException`), 5024 passed, 4 skipped. Cause: three existing client tests (`GeminiStructuredClientSanitizedErrorTest`, `…TokenTransportFailureTest`, `…VertexHelperTest`) had no database trait; now that the client writes `ai_usage_events`, their rows persisted and the new test's `sole()` found several. Fix: `RefreshDatabase` in those three tests (test-only change). Opportunities module rerun in suite order: **826 passed, 0 failed**. The rest of the suite had already passed with the same application code. AI usage page and source guard: 85 passed.
