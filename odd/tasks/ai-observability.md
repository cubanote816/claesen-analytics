# AI observability: inventory, usage and cost of every AI provider

- **Tickets:** CLA-701 (parent), CLA-702 (F0, Done), CLA-703 (F1, Done), CLA-730 (F2, Done), CLA-736 (prod Gemini on Vertex EU, ops, Done), CLA-738 (F3, Done), CLA-741 (F4, Done), CLA-746 (F5). **Branch:** `feat/ai-observability` (worktree `.worktrees/ai-observability`).
- **Status:** done. F0–F5 merged in PR #105 (`24710851`) and deployed on 2026-11-30; CLA-736 (prod Gemini on Vertex EU) done on 2026-12-01; CLA-701 closed. F6 not done (user decision).

## Specs

- **S1** Inventory: "detecta y analisa todas las funcionalidades que consumen AI de nuestra app".
- **S2** Section: "una seccion donde se muestre todas la AI que tenemos los modelos que usamos".
- **S3** Usage: "y el consumoo de las misma".
- **S4** Balance: "como el dinero que tienen disponible para consumir sus api". No provider exposes the remaining balance through its API, so this is an estimate: budget or top-ups entered by hand, minus measured spend (approved plan, F3).
- **S5** Start order: "cominza con el ticket en Linear y odd/tasks/ai-observability.md, y arranco por la F0 y la F1."
- **S6** F0 (approved plan): "Pasar las 8 llamadas directas a Gemini por un único cliente, sacar los `env()` fuera de config, agregar timeout y un reintento acotado". Each feature keeps its current behavior.
- **S7** F1 (approved plan): "Tabla `ai_usage_events` con: proveedor, modelo, función (enum `AiFeature`), módulo, tokens de entrada, de salida y cacheados, cantidad de imágenes, costo estimado, latencia, estado y error, `cache_hit`, usuario, organización y fecha." A recorder reads "`usageMetadata` en Gemini, `$message->usage` en Claude, `usage` en OpenAI". "Si el registro falla, la función sigue andando." "No se guardan prompts ni respuestas."

- **S8** F2 (approved plan): "Tabla de precios. `ai_model_prices` por modelo y fecha de vigencia, editable por `super_admin`. El costo de cada llamada se calcula al registrarla y queda fijo. Los precios se cargan desde las páginas oficiales al implementar, no de memoria." Start: "arranca por F2" (user, 2026-11-20). Editing prices from the UI ships with F4 (the super_admin page); F2 delivers the table, the initial catalog, the calculator, cost on record and a reprice command.

- **S9** F3 (approved plan + user): "como el dinero que tienen disponible para consumir sus api" → the money available is entered by hand. Prepaid providers (Anthropic, OpenAI) get credit top-ups with amount, currency, purchase date and expiry. Postpaid Google gets a monthly budget. The estimated balance is top-ups or budget minus measured spend. User, 2026-11-27: "adelante solo que los montos se muestren en euros": every amount is shown in EUR, using a dated USD→EUR rate. Entering top-ups, budgets and rates from the UI ships with F4.

- **S10** F4 (approved plan + user decisions L9, L14): "Una página \"AI Usage & Costs\" en el grupo **Intelligence Hub**", "una tarjeta por proveedor con modelo, si está configurado, gasto del mes, saldo estimado y % del presupuesto; el inventario de funciones → modelo; un gráfico diario; las funciones que más gastan; la tasa de errores; las últimas llamadas." Visible to `super_admin` only (L9: "3 si"). Usage split by company (L9). Amounts in EUR (L14). Entering top-ups, budgets, rates and prices from the UI moves here from F2/F3.

- **S11** F5 (approved plan): "Un comando diario que avise al pasar el 80% y el 100% del presupuesto, cuando los créditos estén por vencer y ante errores de \"crédito insuficiente\"." Recipients are active `super_admin` users, the page's audience, by panel bell and email, with each alert sent once per threshold, provider and period. Credentials that stop working (`missing_token`/`missing_endpoint`) are also alerted, because production is in that state today (L12).

## Tasks

| ID | Specs | Route | Status | Commit |
|---|---|---|---|---|
| T1 | S6 | F0: single Gemini call point (`GeminiService::generateContent`), no `env()` outside config, timeout + one retry on connection errors only, regression tests per caller | done (263/263 Intelligence+Performance+Technician suites) | see git log CLA-702 |
| T2 | S3, S7 | F1: `ai_usage_events` migration + model + `AiFeature` enum + `AiUsageRecorder` | done | see git log CLA-703 (schema) |
| T3 | S3, S7 | F1: wire the recorder into Gemini (single call point), Claude (3 calls), OpenAI (2 calls) | done (Intelligence+Performance 297/297, FieldOps 607/607, ClaesenBaseline 78/78) | see git log CLA-703 (wiring) |
| T4 | S1 | Close F0/F1: docs (`CLAUDE.md` rule 15, `handoff.md`, `docs/ai/known-risks.md`), Linear | done, awaiting user's technical GO | see git log `docs(ai)` CLA-701 |
| T5 | S8 | F2 (CLA-730, Done): `ai_model_prices` + initial catalog + `AiCostCalculator` + cost on record + `intelligence:ai-usage-reprice` | done (Intelligence+Performance 326/326, ClaesenBaseline 78/78; RED 20/21 first) | see git log CLA-730 |
| T5b | S4, S9 | F3 (CLA-738, Done): top-ups, monthly budgets, USD→EUR rates, `AiBalanceService`, `intelligence:ai-balance` | done (Intelligence+Performance 342/342, ClaesenBaseline 78/78; RED 16/16 first) | see git log CLA-738 |
| T6 | S2, S10 | F4 (CLA-741): Filament page "AI Usage & Costs" (`super_admin` only, per organization, EUR) + management actions (CLA-741 Done) | done (AiUsageCosts 90/90, Intelligence 402/402, ClaesenBaseline 78/78; independent verifier PASS after 2 fix rounds) | see git log CLA-741 |
| T7 | S11 | F5 (CLA-746): `intelligence:ai-alerts` daily, bell + mail to active super_admin, dedupe table, `insufficient_credit` code | done (Intelligence 422/422, ClaesenBaseline 78/78; RED 18/19 first) | see git log CLA-746 |
| T8 | S4 | F6 optional reconciliation with provider Admin APIs | not started | |

Out of scope here: CLA-577 (Claude direct API vs. EU residency) and the model comparison the user declined.

## Inventory (S1, 2026-11-18)

| Provider | Model | Features |
|---|---|---|
| Gemini (Vertex AI, service account) | Set by `GEMINI_API_URL`; code default `gemini-2.5-flash` | Translations, gallery metadata, project audit + SWOT, employee analysis, cash-flow watchdog, technician archetype, budget assistant, material brain, FieldOps maintenance intake |
| Anthropic (SDK, direct API) | `claude-sonnet-5` | FieldOps luminaire / frame-type / multi-luminaire identification |
| OpenAI (raw `Http`) | `gpt-image-2`, `gpt-5.4-nano` | FieldOps frame-type image generation and naming |

No call reads token usage today, and no usage table exists.

## Log

- **L1** (2026-11-18, user): "detecta y analisa  todas las funcionalidades que consumen AI de nuestra app y crea un plam para implementar una seccion donde se muestre todas la AI que tenemos los modelos que usamos y el consumoo de las misma como el dinero que tienen disponible para consumir sus api"
- **L2** (user): "verifica que realmente estamas consumiendo o se llama ala la api de anthropic" → Yes: direct SDK calls to api.anthropic.com. Real calls are documented in dev; prod use is unproven.
- **L3** (user): "fijate si esa funcionalidad de identificar las luminaria y frame de luminaria no se realiza con openai" → No: identification uses Claude. OpenAI only generates the frame-type image and its name.
- **L4** (user): "el trabajo que hace anthropic en esta funcionalidad no lo puede hacer openai con la misma calidad? cual seria mas economico sin perder calidad" → Estimated per photo: GPT-5.4 > Sonnet 5 > GPT-5.4-mini > Gemini 3 Flash. Quality is unproven without our own labeled photos.
- **L6** (F0 evidence): the direct Gemini callers were 5, not 8: TechnicianAnalysisService, AuditProjectService (no caller), MaterialIntelligenceService, BudgetAssistantService, GenerateBudgetSimulationJob (no dispatch). RED observed for the 7 `GeminiGenerateContentTest` tests (undefined method); caller tests were written after the migration (no separate RED). Log text changes: those callers now log GeminiService's generic messages. Found, not fixed: `MaterialIntelligenceService::learn()` always fails because `MirrorMaterial` has no array cast on `tags` ("Array to string conversion").
- **L7** (F1 evidence): RED observed only for the 4 recorder tests (table/enum/model/recorder missing). The Gemini/Claude/OpenAI/caller tests were written together with the wiring (no separate RED). `organization_id` = `auth()->user()->organization_id` (plain attribute read, null in queue jobs). Gemini `output_tokens` = candidates + thoughts; `reasoning_tokens` = thoughts. Translation cache hits record a `cache_hit` row. `estimated_cost` stays null until F2. Tests that call a provider service now need `RefreshDatabase` (3 test files updated). FieldOps page tests need `public/build` in the worktree (`npm ci && npm run build` in the container).
- **L8** (native review, lineage `review-48d4a2b03be1e36a`, lenses risk/resilience/reliability over 06cb20ca..afb56a6c): 5 candidate-caused findings. R1-001 a missing `services.gemini.url` sent budget/material prompts to a hard-coded us-central1 project. R3-001/R4 a 200 without answer text recorded `success`. R3-002 the raw exception message (up to 255 chars) was stored in `error`. R3-003 a failing warning log could escape the recorder. One bounded correction `2e1dedcc` (163 diff lines; Intelligence+Performance 303/303, FieldOps 607/607). The targeted validator **rejected** it and the lineage closed `escalated`: (a) an empty text string still recorded success, and two tests did not assert the feature outcome (fixed in a follow-up commit, outside the lineage); (b) **REG-001**: removing the hard-coded fallback also makes translation fail closed when the URL is unset, not only budget/material. Kept on purpose pending the user's decision: the fallback pointed to us-central1 while CLA-576 moved Gemini to the EU.
- **L9** (user, 2026-11-20): "1 acepto tu recomendacion. 2 go. 3 si". Meaning: (1) REG-001 is decided: Gemini fails closed when `GEMINI_API_URL` is unset, for every feature, translation included, with no US fallback. (2) Technical GO for F0/F1 (CLA-702/703 move to Done once the FieldOps rerun is green). (3) F4: the section is visible to `super_admin` only, and usage is split by company (organization).
- **L10** (user, 2026-11-20): "arranca por F@ y como confirmo que GEMINI_API_URL está definido en el shared/.env de producción." → F2 started as CLA-730. Prices checked 2026-11-20, all USD per 1M tokens:
  - Vertex official pricing page (cloud.google.com/vertex-ai/generative-ai/pricing):
    - Gemini 2.5 Flash 0.30 / cached 0.03 / out 2.50, and 2.5 Flash-Lite 0.10 / 0.01 / 0.40; the page shows no global vs. non-global split for 2.5.
    - Gemini 3.6–3.8 Flash non-global 0.825 / 0.0825 / 4.125 as a promo until 2026-12-31, then 1.65 / 0.165 / 8.25.
    - 3.5 Flash non-global 1.65 / 0.165 / 9.90; 3.5 Flash-Lite 0.33 / 0.033 / 2.75; 3.1 Flash-Lite 0.275 / 0.0275 / 1.65.
  - Anthropic official: Claude Sonnet 5 2.00 / cache read 0.20 / cache write 5m 2.50 / out 10.00 (direct API).
  - OpenAI official: gpt-5.4-nano 0.20 / cached 0.02 / out 1.25.
  - gpt-image-2: text in 5.00, image in 8.00 (cached 2.00), image out 30.00. Only total input tokens are recorded, so input is priced at the image rate, an approximation.
  - A third-party source says Gemini 2.5 was retired from Vertex on 2026-10-20; unconfirmed on the official page. Check which model prod uses (`modelVersion` in `ai_usage_events`, or the URL).
- **L11** (user, prod-priv-01, 2026-11-20): `GEMINI_API_URL` is set (grep = 1), but `config('services.gemini.url')` points to host `generativelanguage.googleapis.com` with model `gemini-flash-latest`. That is the Gemini Developer API (AI Studio) with a moving alias, NOT Vertex AI `europe-west1` as CLA-576 decided. Consequences:
  - No EU processing guarantee.
  - The real model is only visible in each response's `modelVersion` (recorded by F1).
  - The F2 catalog has Vertex non-global prices, so Developer API calls are priced about 10% high for Gemini 3.x.
  - Still to check: whether the service-account credential exists in prod (the release notes listed it as missing). The log file `laravel-<date>.log` does not exist, so the log channel or file name differs.
- **L12** (user, prod-priv-01, 2026-11-26): `shared/storage/app/private/credentials/gemini-service-account.json` is **missing**. GeminiService only authenticates with that service account (`GoogleServiceAccountAuthService`; `GEMINI_API_KEY` is unused), so no Gemini call in production can obtain a token. The log count is still pending: the user's command failed on the `<archivo-más-reciente>` placeholder.
- **L13** (user, 2026-11-26): "A y f2 tiene go". Decided: production Gemini moves to Vertex AI europe-west1 (option A), tracked as the ops ticket CLA-736. Technical GO for F2, so CLA-730 is Done.
- **L14** (user, 2026-11-27): "adelante solo que los montos se muestren en euros". F3 started as CLA-738. Initial rate: ECB reference rate 2026-11-27, 1 EUR = 1.0957 USD (dpa-AFX / BTA report of the ECB fixing).
- **L15** (F3 evidence): integer arithmetic throughout, with micro-USD and EUR cents; EUR = USD / rate, rounded half up, with spend converted per day at that day's rate. Open points the worker flagged:
  - A provider whose top-ups have all expired shows `prepaid` with 0.00 available.
  - A budget that only starts in the future shows mode `none`.
  - The spend query uses `DATE(created_at)` (MySQL).
- **L16** (user, 2026-11-27): "go". Technical GO for F3 (CLA-738 Done). The user accepted the recommendation that a provider whose top-ups have all expired shows `prepaid` with 0.00 € available. F4 started as CLA-741.
- **L17** (F4 evidence, risk item 2): RED was observed before any code (67 failed). The independent verifier ran 3 rounds.
  - Round 1 FAIL: error text rendered verbatim; DB error on concurrent duplicates; navigation not via closures; forged-action tests weak; no chart.
  - Round 2 FAIL: the chart widget was auto-discovered onto the Dashboard; a lazy widget update could skip boot(); errorLabel echoed a class-shaped prefix; prices also showed USD.
  - Round 3 PASS on V1–V7 and S10. The only remaining failure was Pint style on 4 new files, fixed afterwards.
  - Not checked in a browser: visual review is pending for the user.
  - Access results: active super_admin gets 200. admin, financial_manager, hr_manager, viewer, technician and an inactive super_admin get 403. project_manager, client, a user with no role and the knx_* roles are redirected to auth.no-access. A guest is redirected to login. /bertels/ai-usage-costs returns 404.
- **L18** (user, 2026-11-28): "go". Technical GO for F4 (CLA-741 Done) and F5 started (CLA-746). Push and PR creation still need explicit permission.
- **L19** (F5 evidence): the dedupe rows are written before notifying, so each alert is sent at most once; if the queue loses one, it is not re-sent. Claude insufficient credit is detected as BILLING_ERROR or a message containing 'credit balance'; this was not checked against a real provider response. Recipients are chosen by global role, which is intended because the provider accounts are global. No real mail transport was tested.
- **L20** (2026-11-29, before delivery): `origin/main` had merged CLA-714 (the TextGeneration layer, the "AI providers" page and its own public `GeminiService::generateContent(model, …): array`). The second merge resolved it like this:
  - Main's `generateContent` stays as the contract used by the TextGeneration Gemini driver. The branch method is renamed `generateText`. Both share one recording `sendRequest()` with the fail-closed URL and one retry on connection errors.
  - Both TextGeneration drivers record usage. `AiFeature::fromTask()` maps tasks to `lead_summary` / `connection_test`. The manager records nothing.
  - Seeded Claude Sonnet 5.5 and Opus 5.5 prices from the official Anthropic page. `claude-haiku-5-5` and `gemini-2.5-pro` stay unpriced: no verified source.
  - Tests: Intelligence 492/492, ClaesenBaseline 78/78, LangFileParity 74/74, Performance 30/30, FieldOps AI filter 50/50. RED: 8 of 10 new tests failed first.
- **L21** (2026-11-30 → 2026-12-01): PR #105 was merged (`24710851`) and deployed.
  - Before the merge, the user was told that a merge to main triggers a deploy. Production checks: a usage row was recorded, and `ai-alerts --dry-run` listed `credentials_failing`.
  - CLA-736 was carried out on the server by its Claude instance. `GEMINI_API_URL` now points to Vertex `europe-west1` with `gemini-2.5-flash`, using a new service-account key (`www-data`, 640). A real call returned `success`. CLA-701 is Done.
  - User: "openai y antropic ya tiene las claves", so the Claude vision and the OpenAI image generation are now active in production.
- **L5** (user): "no no lo arme cominza con  el ticket en Linear y odd/tasks/ai-observability.md, y arranco por la F0 y la F1." → Created CLA-701/702/703 and this document.
