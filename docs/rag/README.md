# Documentation RAG: chunks and evaluation set

This folder holds the foundations for a retrieval-augmented assistant over the in-app user guides (Linear CLA-726, epic CLA-717). There is no vector index or chatbot yet. They come later, and they will be built on the contract below.

What exists today:

- `php artisan docs:export-chunks`: exports every user guide as chunks.
- `docs/rag/eval/{en,nl}.jsonl`: questions with the chunks that answer them.
- `tests/Feature/Documentation/ExportDocumentationChunksTest.php`: keeps the contract, the access rules and the evaluation set honest.

Scope (decision of 2026-11-20): end-user guides only (`Modules/*/docs/user-guide/{en,nl}.md`). Technical and AI docs are out.

## Export

```bash
php artisan docs:export-chunks                     # → storage/app/docs/chunks.jsonl
php artisan docs:export-chunks --output=/tmp/c.jsonl --commit=abc1234
```

- **Output.** One JSON object per line, sorted by `id`. The export is not committed: it is generated from the guides.
- **Deterministic.** The same guides, translations, access rules and commit always give the same bytes, against a database that has the panel sites and the roles. The test runs it twice and compares the hashes.
- **Locales.** Every locale file a guide has is exported (today `en` and `nl`).
- **Fails loudly** in these cases:
  - a guide has an unresolved placeholder, or has no documentation page on any panel;
  - a role or a panel's site is missing;
  - the access rule cannot express what a page decides (see below).

## Chunk contract

There is one chunk per anchored section of a guide: every `##` and `###` heading with an `{#anchor}`. The text runs until the next such heading.

| Field | Example | Meaning |
|---|---|---|
| `id` | `Safety:en:action-inspection-regenerate_pdf` | `module:locale:anchor`. Stable while the anchor stays. |
| `module` | `Safety` | Guide module: the folder under `Modules/`, or `BertelsUsers`. |
| `locale` | `en` | Language of the text. |
| `title` | `Safety` | Guide title in that language. |
| `heading_path` | `["Safety", "Inspections", "Regenerate PDF"]` | Guide title, then the `##` section, then the `###` heading if there is one. |
| `text` | `Makes the PDF report again, …` | The section as plain text. Placeholders are resolved, so button names are the real labels in that language. Lists become `- item` lines, table rows become `cell | cell` lines, code blocks keep their lines, and paragraphs are separated by a blank line. A section that has only a heading uses the heading as its text. |
| `url` | `/documentation/safety#action-inspection-regenerate_pdf` | Relative link to the section. The admin panel is preferred when the guide is on several panels. |
| `urls` | `{"admin": "/documentation/safety#…"}` | The link on every panel that shows the guide. The Website guide is on `admin` and `bertels`. |
| `audience` | `end-user` | Always `end-user` in v1. |
| `access` | `{"admin": {"allow": ["super_admin", "admin"], "deny": ["client"]}}` | Per panel, who can open the guide. See below. |
| `source_path` | `Modules/Safety/docs/user-guide/en.md` | Markdown source. |
| `content_hash` | `sha256(text)` | Changes when the text changes, for incremental re-indexing. |
| `commit` | `abc1234` | Git commit of the export: `--commit`, else `git describe --always --dirty` (ends in `-dirty` when the tree has changes), else `unknown`, for example inside a container that cannot see the repository. |

### Access

`access` is computed, not declared. It always follows the code that guards the page.

- **The rule.** A user can open the guide on a panel when they hold **at least one `allow` role and no `deny` role**. Users can hold several roles, and some roles take access away: `client` everywhere, and `technician` on the guides whose screens exclude technicians. So "has one of the roles" is not enough; a retriever must apply both lists.
- **How it is computed.** A role is tried as an unsaved, active user of the panel's organization: Claesen for `admin`, the site's organization for `bertels`. The user goes through three gates:
  - `User::hasPanelAccess()`, enforced by `EnsurePanelAccess` on the admin panel;
  - the panel's `canAccessPanel()`;
  - the documentation page's `canAccess()`.

  `allow` lists the roles that open the guide alone. `deny` lists the roles that close it when added to an allowed role.
- **Checked.** The rule is then checked against every combination of the roles in `GuideChunks::ROLES` (256 per panel). The export fails if any combination disagrees with the pages. The tests also compare it with real requests by users holding two roles.
- **No writes.** Nothing is written to the database, and the export leaves no user signed in.
- **Limits:**
  - **Per guide, not per section.** A guide that covers several screens follows its main screen. For example, the Intelligence guide is open to admins, while its BI settings and AI usage sections describe screens only super admins can open.
  - **Conservative on `bertels`.** `hasPanelAccess()` is also applied there, although that panel does not enforce it. A Bertels user without one of the panel roles may open a guide the rule does not list. Bertels users are created as viewer or admin.
  - **Organization still matters.** The rule assumes the user belongs to the panel's organization. A retriever must also check that, as the panels do.
- **Today's results:**
  - `client` is denied everywhere, and project managers reach no guide on the admin panel.
  - Technicians reach only the FieldOps guide.
  - Core and Bertels users are super admin only.

## Search index

`docs:index-chunks` keeps a Meilisearch index in step with the chunks (CLA-784). Keyword search by default; vectors only when the embeddings switch is on (see Embeddings and hybrid search).

```bash
MEILISEARCH_HOST=http://meilisearch:7700 php artisan docs:index-chunks [--commit=abc1234]
```

- **Config** (`config/services.php` → `meilisearch`): `MEILISEARCH_HOST` (no default; without it the command fails with "Meilisearch is not configured: set MEILISEARCH_HOST" and the app is unaffected), `MEILISEARCH_KEY` (optional) and `MEILISEARCH_DOCS_INDEX` (default `docs_chunks`). The REST API is called with Laravel's HTTP client; there is no Meilisearch PHP package.
- **Settings.** Searchable: `title`, `heading_path`, `text`. Filterable: `locale`, `module`, `allow`, `deny`. All fields are displayed.
- **Document.** Every chunk field, plus:
  - `key`: the primary key, `sha1(id)` (Meilisearch keys allow only `a-z A-Z 0-9 - _`);
  - `chunk_id`: the original chunk `id`;
  - `allow` / `deny`: the access rule flattened to `panel:role` values, for example `admin:super_admin`. A retriever filters on "an `allow` value for one of the user's panel roles and no `deny` value";
  - `embedding_mode`: `off` (keyword only) or `<model>@<dimensions>` (CLA-788); part of `doc_hash` and read by the mode guard (see Rebuilding the index);
  - `doc_hash`: sha256 of the document without `commit`, used to detect changes.
- **Incremental.** The command reads `key` and `doc_hash` of every stored document. New and changed documents (any field, including access and urls) are upserted, keys no longer exported are deleted, the rest is not sent. A new commit alone changes nothing. It prints `added`, `updated`, `deleted` and `unchanged`.

## Rebuilding the index (CLA-788)

```bash
php artisan docs:index-chunks --rebuild [--min-recall=0.2] [--eval-dir=docs/rag/eval/holdout] [--commit=abc1234]
```

**When.** Switching embeddings on or off, changing `DOCS_EMBEDDING_MODEL` or `DOCS_EMBEDDING_DIMENSIONS`, or recovering a damaged index. The same command with `DOCS_SEARCH_EMBEDDINGS` unset is the **rollback to keyword-only**: the new index has no embedder and no vectors.

**Steps.** The live index is not written until the swap.

1. Delete a leftover `{index}__next` (a failed earlier run), then create it.
2. Apply the settings (the embedder is declared after the documents, as in the incremental sync) and upsert **every** document, with vectors when embeddings are on.
3. Validate the staging index: its document count equals the exported chunk count; one sample search per locale (the title of its first chunk) returns a hit; with `--min-recall`, recall@5 of every locale of `--eval-dir` (default `docs/rag/eval`), measured on the **staging** index with the same evaluator as `docs:eval-retrieval`, is at least that value.
4. Swap atomically with `POST /swap-indexes` `[{"indexes": ["{index}__next", "{index}"], "rename": false}]`, wait for the task, and delete the old index (now under the staging name). Meilisearch 1.34 needs **both** indexes for a plain swap (`Index not found` otherwise), so when there is no live index yet the staging one is renamed into place with the same call and `"rename": true` (verified on 1.34.1); there is no old index to delete then.
5. On any failure before the swap (Meilisearch or Vertex error, count mismatch, a locale without hits, recall below the minimum, a failed swap) the staging index is deleted, the live index is untouched and the command exits 1 with the reason followed by "The live index was not changed." Run it again to retry. If only the final delete of the old index fails, the new index is live, a warning names the leftover, and the next rebuild deletes it.

**Mode guard (S15).** The incremental `docs:index-chunks` reads `embedding_mode` of one stored document (documents from before the field count as `off`, or `unknown@<dimensions>` when an embedder exists). An empty or missing live index is fine (first build). When the mode differs from the configuration it sends nothing, calls no Vertex and fails with:

```
The index was built with off; the configuration says gemini-embedding-001@768. Run docs:index-chunks --rebuild.
```

The first incremental run after this change re-sends every document once (the new `embedding_mode` field changes `doc_hash`). Tests: `RebuildDocumentationIndexTest`.

## Retrieval

`App\Support\Documentation\Rag\DocsRetriever::search($question, $user, $panel, $locale = null, $limit = 5)` returns the best chunks the user may open, keyword search only (CLA-785). Each result is the chunk's fields plus `chunk_id`, `url` (the link on that panel, from `urls[panel]`) and `score` (Meilisearch ranking score, 0 to 1). A chunk of a guide the user cannot open never leaves the class. The gates, in order (a user failing any of the first three gets `[]` and Meilisearch is never called):

1. **Panel access.** `hasPanelAccess()` and `canAccessPanel($panel)` (the `EnsurePanelAccess` and `Authenticate` gates). A `client` gets nothing anywhere.
2. **Password set.** `hasCompletedPasswordSetup()` (the `EnsurePasswordIsSet` gate).
3. **Site membership.** `EnsureUserBelongsToPanelSite::allows($user, Site::forPanel($panelId))`, the same predicate the panel middleware uses: with `organizations.enforce` on, only users of the panel's site organization, or `super_admin`, pass. A Bertels admin gets nothing on `admin`. As in the middleware, a panel without a site passes this gate.
4. **Prefilter in Meilisearch.** The access rule above, for the user's roles on that panel: `locale = "<locale>" AND allow IN ["<panel>:<role>", …] AND deny NOT IN ["<panel>:<role>", …]`.
5. **Page check.** Each hit is kept only when the guide's documentation page `canAccess()` is true, evaluated with the user signed in and the panel current (both are restored afterwards, also when Meilisearch throws). The page class comes from `GuideChunks::guidePages()`; a hit of a module without a page on that panel is dropped. The rule is per guide and conservative, so this step is the final word. The search asks Meilisearch for `limit × 3` hits so this filter can still fill `limit`; that is best effort, so fewer than `limit` results can come back.

**Not checked here:** the session, MFA and `AuthenticateSession` middleware of the panel. The assistant (CLA-787) must run behind that panel middleware stack (session, MFA), not call the retriever from an unauthenticated or API route.

- **Locale.** The requested locale (default: the app locale) when guides exist in it (`en`, `nl`), otherwise `en`: the same rule as `ModuleGuide::resolveLocale`.
- **Errors.** Meilisearch not configured (`MEILISEARCH_HOST`), an error response, or an unreachable host (`Meilisearch is unreachable: …`) raise `RuntimeException`; the caller decides what to show. A filter value (locale or role) that cannot be encoded as JSON raises `JsonException`.

Tests: `tests/Feature/Documentation/DocsRetrieverTest.php`.

## Evaluation

```bash
php artisan docs:eval-retrieval [--k=5] [--locale=en --locale=nl] [--min-recall=0.5] [--semantic-ratio=0.5] [--eval-dir=docs/rag/eval]
```

For every `docs/rag/eval/<locale>.jsonl` it searches the question and prints the number of questions, **recall@k** (share of questions with at least one expected id in the top k), **MRR** (mean of 1/rank of the first expected id, 0 when absent) and the misses (question, expected ids, top 3 got). It searches **without the permission filter** (locale filter only): it measures retrieval quality, not access. It exits 0 whatever the numbers are, since it is a measurement; it fails (exit 1) when no evaluation set is found (`No evaluation sets found.`, nothing is sent), when a file has no questions, when Meilisearch is not configured, unreachable or fails, or when `--min-recall` is given and a locale is below it (for future CI use). Tests: `tests/Feature/Documentation/EvalRetrievalCommandTest.php`.

**Baseline** (2026-12-03, dev Meilisearch, keyword search, 718 documents, k=5):

| Locale | Questions | Meilisearch defaults | + stop words, `frequency`, lower-cased question |
|---|---|---|---|
| `en` | 39 | recall@5 0.103, MRR 0.065 | **recall@5 0.436, MRR 0.310** |
| `nl` | 39 | recall@5 0.051, MRR 0.013 | **recall@5 0.282, MRR 0.185** |

Re-measured after removing the permission/obligation words `can`, `could`, `should`, `would`, `kan`, `kun`, `kunnen`, `moet` from the stop words (they change what a question asks): recall@5 0.436 / MRR 0.310 (`en`) and 0.282 / 0.185 (`nl`), unchanged.

What made the difference:

- **Stop words** for both guide languages (`DocsSearchIndex::SETTINGS`). Words that change the meaning stay searchable: `not`, `niet`, `geen`, `new`, `nieuw`.
- **`matchingStrategy: frequency`** (`DocsSearchIndex::MATCHING_STRATEGY`). When not every word matches, Meilisearch drops the most common words first; its default drops the last words, which lost "campaign" in "How do I create a new email campaign?".
- **Lower-casing the question.** Meilisearch compares stop words case-sensitively, so "How" and "I" stayed as words to match.

**What is left is meaning, not configuration.** Most remaining misses use other words than the guide: "a new colleague did not receive the activation email" finds nothing, and "reference project" finds FieldOps instead of the Website projects. Embeddings (CLA-786) or synonyms are the next lever; measure them with the same command.

### Synonyms (CLA-786)

The index carries a curated synonym list, `app/Support/Documentation/Rag/DocsSynonyms.php` (sent with the other settings by `docs:index-chunks`; Meilisearch synonyms are index-wide, mutual per group). Rules: domain vocabulary only (what the guides, the UI labels and everyday backoffice talk call the same thing, e.g. `werkorder` / `werkbon`, `work order` / `job order`); true equivalents only, never broader or narrower terms; one language per group and no term shared between the two languages; lower-case; no stop words; plurals listed on their own (no stemming). The list is **never tuned on evaluation questions**: the held-out set `docs/rag/eval/holdout/` was committed before the list and the misses were not read while choosing terms. Guarded by `tests/Feature/Documentation/IndexDocumentationChunksTest.php`.

Measured with `docs:eval-retrieval --k=5` after re-indexing, list frozen before measuring (recall@5 / MRR):

| Set | Locale | Before synonyms | With synonyms |
|---|---|---|---|
| tuning (39 per locale) | `en` | 0.436 / 0.310 | 0.436 / 0.310 |
| tuning (39 per locale) | `nl` | 0.282 / 0.185 | 0.282 / 0.185 |
| holdout (28 per locale) | `en` | 0.321 / 0.280 | 0.321 / 0.298 |
| holdout (28 per locale) | `nl` | 0.214 / 0.190 | 0.214 / 0.190 |

## Embeddings and hybrid search (CLA-786)

Off by default. With `DOCS_SEARCH_EMBEDDINGS` unset or false, the index, the retriever and `docs:eval-retrieval` behave exactly as before: no embedder in the index settings, no `_vectors`, no question embedded, no Vertex call, no cost. Production changes only when the switch is turned on.

- **Config** (`config/services.php` → `gemini.embedding`):

  | Key | Env | Default |
  |---|---|---|
  | `enabled` | `DOCS_SEARCH_EMBEDDINGS` | `false` |
  | `model` | `DOCS_EMBEDDING_MODEL` | `gemini-embedding-001` (CLA-792) |
  | `location` | `DOCS_EMBEDDING_LOCATION` | `europe-west1` |
  | `project` | `DOCS_EMBEDDING_PROJECT` | the project in `GEMINI_API_URL` (`projects/<P>/`) |
  | `dimensions` | `DOCS_EMBEDDING_DIMENSIONS` | `768` |
  | `semantic_ratio` | `DOCS_SEARCH_SEMANTIC_RATIO` | `0.5` (not yet tuned, see Results) |

- **EU only, enforced in code.** `App\Support\Documentation\Rag\VertexEmbeddingClient` calls `https://europe-west1-aiplatform.googleapis.com/v1/projects/{project}/locations/europe-west1/publishers/google/models/{model}:predict`. Any configured location other than `europe-west1` is rejected with a `RuntimeException` **before** a token is requested or anything is sent (metered as a failed call, code `location_not_allowed`). The location is its own setting and is never taken from `GEMINI_API_URL`, whose region can differ (dev chats from `us-central1`). Requests are sent with redirects disabled and any non-2xx answer, 3xx included, is a failure, so a redirect cannot move the text to another host or region. Authentication is the existing `GoogleServiceAccountAuthService` token; any failure while getting it (OAuth connection errors included) is metered (`auth_failed`) and rethrown as a plain `RuntimeException` without the original exception, URL or body.
- **What leaves and what is kept.** Sent to Vertex (EU): the chunk text of the guides at index time and the user's question at search time. Stored by us: the vector cache by `sha256(model|task|dimensions|text)` (app cache) and the vectors inside the Meilisearch index (`_vectors`). The question and the text are never written to a log, an error message, `ai_usage_events` or the cache key in clear; an error of a Meilisearch search that carries a vector reports only the HTTP status and Meilisearch's error code. Duplicate texts in one call are sent once. **Before switching the feature on in production, confirm the provider's own retention terms for Vertex embeddings requests** (prompt logging and data caching settings of the Google Cloud project): the EU location does not by itself say how long Google keeps the request. What Google documents (checked 2026-12-05: no training, EU processing, abuse logging up to 90 days when flagged, caching settings) and what is still open is in `docs/ai/known-risks.md`, "Embeddings de las guías en Vertex". The default model is `gemini-embedding-001` since CLA-792, because `text-multilingual-embedding-002` retires on 2027-04-01.
- **Model.** `gemini-embedding-001` (CLA-792, 2026-12-05): a multilingual Vertex text embedding model (the guides are en and nl) with the `RETRIEVAL_DOCUMENT` / `RETRIEVAL_QUERY` task types. Google lists its retirement as "no sooner than May 20, 2028" ([model versions](https://docs.cloud.google.com/gemini-enterprise-agent-platform/models/model-versions)). It returns 3072 dimensions; the client asks for 768 (`outputDimensionality`) and, as Google requires for `gemini-embedding-001` below 3072 dimensions, L2-normalizes every vector itself (a zero vector is a `bad_response`). Google allows **one input text per `:predict` request** for this model, so the client sends `gemini-embedding-*` texts one per call; `text-multilingual-embedding-002` (still accepted until its retirement) keeps batches of 50 and its vectors are used as sent. `gemini-embedding-2` was not chosen: Google documents it only on global and multi-region endpoints, and this client accepts only `europe-west1`. Whether `gemini-embedding-001` is served online from `europe-west1` for the project was **not verified** with a real call (no dev Vertex key, see Results); Google documents its batch serving in `europe-west1` and EU processing for EU single-region endpoints. If the first call fails with a model or location error, change `DOCS_EMBEDDING_MODEL`, not the location. Changing the model on a populated index needs `docs:index-chunks --rebuild`.
- **Index.** The settings add `embedders: {docs: {source: userProvided, dimensions}}`. Every new or changed document gets `_vectors.docs` = the embedding of `title`, the `heading_path` (joined with ` > `) and `text` (one per line), computed with `RETRIEVAL_DOCUMENT`. `_vectors` is not part of `doc_hash`, but the model name and dimensions are, so switching the feature on or changing the model re-sends every document. The embedder is declared after the documents are sent: Meilisearch rejects a new `userProvided` embedder while stored documents have no vectors, but accepts `_vectors` before the embedder exists. Changing the **model or dimensions on a populated index** is refused by the incremental sync (vectors of two models must never be compared); use `docs:index-chunks --rebuild` (see Rebuilding the index). Switching the feature **off** removes the embedder from the index (`PATCH settings {"embedders": null}`, also accepted by Meilisearch 1.34 as `DELETE settings/embedders`) before documents without vectors are sent; the stored `_vectors` stay in the documents until they are re-sent.
- **Search.** The lower-cased question is embedded with `RETRIEVAL_QUERY` and sent as `vector` with `hybrid: {embedder: docs, semanticRatio}`. The permission filter is unchanged. Before the question is embedded the retriever checks that the user can open at least one guide on the panel; if none, it returns nothing without any Vertex or Meilisearch call (the per-hit check stays). If Vertex fails the search fails with a `RuntimeException`; it does not fall back silently to keyword search. `docs:eval-retrieval --semantic-ratio=0.7` overrides the ratio (only with the switch on; 0 to 1).
- **Cache.** Every vector is cached under `sha256(model|task|dimensions|text)` in the app cache: documents forever, questions for one day. Unchanged text is never embedded twice, so a re-index after a guide edit embeds only the changed chunks. The cache holds one 768-float vector per chunk; use a cache store that can hold a few MB.
- **Metering.** Every Vertex call, success or failure, is one `ai_usage_events` row: provider `gemini`, feature `docs_embedding` (module `intelligence`), model, summed `token_count` of the batch as input tokens, status, latency and, on failure, the `describe()` code (`http_429`, `http_307`, `transport`, `missing_token`, `auth_failed`, `location_not_allowed`, `missing_endpoint`, `bad_response`). Cache hits make no call and no row. The question, the text and the vectors are never stored, logged or put in an error message. Texts per call: one for `gemini-embedding-*` models (so one row per embedded text), 50 for `text-multilingual-embedding-002`.
- **Cost.** No price row is seeded for the model, so the cost of these rows is null (shown as incomplete) until a super admin enters the price on the AI Usage & Costs page. On 2026-12-05 the [Model Garden pricing](https://cloud.google.com/model-garden/pricing) page listed Gemini Embedding online requests at $0.00015 per 1,000 input tokens (output free), but Google also announced new embedding SKUs from 2026-09-01, so the price is to be re-verified before it is entered (CLA-792 decision: "No todavía").
- **Tests:** `VertexEmbeddingClientTest`, `EmbeddingsOffPayloadsTest` (literal pre-embeddings bodies with the switch off), `MeilisearchVectorErrorsTest`, plus the embeddings cases of `IndexDocumentationChunksTest`, `DocsRetrieverTest` and `EvalRetrievalCommandTest` under `tests/Feature/Documentation/`.

### Results

**Not measured yet.** The measurement against real Vertex was blocked: in the dev environment the service account is rejected by Google (`invalid_grant: Invalid JWT Signature`, the key was probably revoked or rotated), so no embedding could be created. The chosen `semantic_ratio` stays at the untuned default `0.5` until the measurement is done. Procedure (S13: choose the ratio on the tuning set only, report the holdout once):

```bash
# with a valid service account and DOCS_SEARCH_EMBEDDINGS=true
php artisan docs:index-chunks --commit=dev
for r in 0.3 0.5 0.7 0.9; do php artisan docs:eval-retrieval --k=5 --semantic-ratio=$r | grep '^\['; done
# set the best ratio as the default, then once:
php artisan docs:eval-retrieval --k=5 --semantic-ratio=<chosen> --eval-dir=docs/rag/eval/holdout | grep '^\['
```

| Set | Locale | Keyword (+ synonyms) | Hybrid |
|---|---|---|---|
| tuning (39) | `en` | 0.436 / 0.310 | not measured |
| tuning (39) | `nl` | 0.282 / 0.185 | not measured |
| holdout (28) | `en` | 0.321 / 0.298 | not measured |
| holdout (28) | `nl` | 0.214 / 0.190 | not measured |

(recall@5 / MRR.)

## Evaluation set

`docs/rag/eval/<locale>.jsonl` holds one case per line:

```json
{"question": "How do I close a work order the technician has finished?", "expected": ["FieldOps:en:action-fo-maintenance-work-order-validateAndClose"], "source": "draft"}
```

- **`expected`:** the chunk ids that answer the question. A retriever is good when it ranks one of them at the top. The test fails when an id is no longer exported, for example after an anchor was renamed.
- **`source`:** `draft` means the question was written from the guides (2026-12-02, 39 per locale). Questions that real users asked get `real`, plus who or where they came from, for example `"real: support mail 2026-12"`. Add real questions as they come in; they are worth more than drafts.
- **Languages:** the `en` and `nl` sets ask the same questions. Keep them aligned when you add one.
- **Holdout:** `docs/rag/eval/holdout/{en,nl}.jsonl` (`source`: `draft-holdout`) was written independently, from the guides only, before any synonym tuning; never use it to choose synonyms or stop words. Measure it with `php artisan docs:eval-retrieval --eval-dir=docs/rag/eval/holdout`.

## Next steps (not decided yet)

The index and the assistant are decided after these foundations. The recommendation on record is Meilisearch hybrid search (keyword plus vectors), with permission filtering before retrieval.
