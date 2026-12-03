# Docs RAG search — index, permission-aware retrieval, evaluation

Epic CLA-717, after the RAG foundations (CLA-726: `docs:export-chunks`, chunk contract `docs/rag/README.md`, eval set `docs/rag/eval/*.jsonl`).
Tickets: CLA-784 (index + sync), CLA-785 (retrieval + permission filter + evaluation). Later and not started: CLA-786 (embeddings, only if needed), CLA-787 (assistant, Gemini EU only).

## Specs

- S1 — The guide chunks are searchable in Meilisearch: one index (`docs_chunks`) filled from `docs:export-chunks`, keyword search only, no vectors (CLA-784: "Meilisearch client, index `docs_chunks` with filterable `locale`, `module`, access fields; `php artisan docs:index-chunks` built on `docs:export-chunks`, incremental by `content_hash`, deletes chunks that disappeared; keyword search only (no vectors yet).").
- S2 — Sync is incremental and complete: unchanged chunks (same `content_hash`) are not re-sent, changed and new ones are upserted, chunks no longer exported are deleted.
- S3 — Without Meilisearch configured nothing in the app changes; the new commands fail with a clear message. No new Composer dependency: the REST API is called through Laravel's HTTP client (tests use `Http::fake()`; CI has no Meilisearch).
- S4 — Infrastructure (CLA-784): "verify the production Meilisearch … running, version, master key, network exposure (must not be public). Document it in docs/ai; pin the dev image in `compose.yaml` (today `latest`, no master key)." Verifying the production host needs someone with server access; the repo side (docs, pinned dev image) is done here.
- S5 — Retrieval returns chunks **only** from guides the asking user can open (CLA-785: "the chunk access rule (an allow role and no deny role, CLA-726) as a prefilter, plus the page's `canAccess()` and the panel organization check"), in the user's guide locale.
- S6 — An evaluation command measures recall@k and MRR against `docs/rag/eval/{en,nl}.jsonl` with keyword search (CLA-785: "so we can decide if embeddings (RAG 3) are needed").
- S7 — Tests first, "including a user who must not get chunks of a guide they cannot open" (CLA-785).

## Tasks

| ID | Specs | Ticket | Route | Status | Commit |
|---|---|---|---|---|---|
| T1 | S1, S2, S3 | CLA-784 | Meilisearch REST client + `docs:index-chunks`, branch `feat/cla-784-docs-search-index` | done | see L3 |
| T2 | S4 | CLA-784 | docs/ai Meilisearch section + pinned dev image (production check: needs server access) | done (repo side); production check blocked on server access | see L3 |
| T3 | S5, S7 | CLA-785 | `DocsRetriever` with permission filter, branch `feat/cla-785-docs-retrieval` (on T1) | done | see L4 |
| T4 | S6 | CLA-785 | `docs:eval-retrieval` (recall@k, MRR) + baseline numbers | done | see L4 |

## Log

- L1 — 2026-12-03, user: "go" — accepting the proposal: "¿GO para crear los cuatro tickets y arrancar por el 1 y el 2?", Meilisearch production check planned as an infrastructure task inside ticket 1, and the assistant on "solo Gemini en la UE". Tickets CLA-783 (deploy verify from the host), CLA-784..CLA-787 (children of CLA-717; 785 blocked by 784; 786 and 787 blocked by 785).
- L2 — Mapping (explorer, 2026-12-03): no Scout and no Meilisearch PHP client; dev Meilisearch in `compose.yaml` (`latest`, no master key; 1.34.1 today); production only a hand-installed systemd unit watched by `infrastructure/scripts/monitor.sh`, undocumented; no embeddings client; AI budgets advisory only; only Gemini (Vertex europe-west1) has EU residency. Decision: call the REST API with Laravel's HTTP client instead of adding `meilisearch/meilisearch-php` (no new production dependency, testable with `Http::fake()`).
- L3 — T1 by a worker: `MeilisearchClient` (Laravel HTTP, waits on every task, throws with the Meilisearch error), `DocsSearchIndex` (document = chunk + `key` sha1(id) + `chunk_id` + `allow`/`deny` "panel:role" + `doc_hash` over the document without `commit`), `docs:index-chunks`. RED 7/7 (command missing) → 7/7; Documentation 90/90; dev smoke: 718 added, second run 718 unchanged. T2 inline: `compose.yaml` pinned to `getmeili/meilisearch:v1.34`; `docs/ai/known-risks.md` entry with the production checklist (running, version, master key + minimal API key, not public, backup).
- L4 — T3+T4 by a worker (DocsRetriever: no panel access → [] without calling Meilisearch; filter `locale AND allow IN AND deny NOT IN`; over-fetch ×3; page `canAccess()` post-filter with user and panel restored; fr → en. `docs:eval-retrieval` without the permission filter, recall@k + MRR + misses, `--min-recall`). The worker wrote the code before its tests, so RED was observed afterwards by setting the implementation aside (19/19 failed). Baseline with Meilisearch defaults was recall@5 0.103 en / 0.051 nl; cause found by direct queries: no stop words, default `last` matching dropped "campaign", and Meilisearch stop words are case-sensitive. Added test-first: en+nl stop words (meaning words kept), `matchingStrategy: frequency`, lower-cased question → recall@5 0.436 en / 0.282 nl, MRR 0.310 / 0.185. Remaining misses are vocabulary (synonyms/meaning) → evidence for CLA-786.
