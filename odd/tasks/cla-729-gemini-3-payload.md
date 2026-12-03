# CLA-729 (redo) — Gemini 3 payload and model choice on top of the CLA-702/703 refactor

- **Ticket:** CLA-729 (reopened). **Branch:** `fix/cla-729-gemini-3-payload`. **Worktree:** `.worktrees/cla-729b` (from `origin/main` 24710851). It replaces PR #93, branch `fix/cla-729-gemini-model-migration`, whose design conflicts with CLA-703. Tests: `bin/wt-test`.
- **Context:**
  - CLA-702 routes every Gemini call through `GeminiService`.
  - CLA-703 removed every hardcoded endpoint: an empty `services.gemini.url` fails closed (`missing_endpoint`).
  - Vertex retired `gemini-2.5-flash` on 2026-10-20. The target model is `gemini-3.5-flash-lite` on `global`. For Gemini 3, custom `temperature`/`topK`/`topP` are ignored and `thinking_level` is the thinking control. A 2.x model rejects `thinking_level` with HTTP 400; this was seen live on 2026-11-20.

## Specs

User decisions (verbatim, 2026-11-30): production — "Pongo GEMINI_API_URL en prod ya"; design — "Recomendado: fallar cerrado (CLA-703)"; integration — "Recomendado: rehacerlo sobre main".

- **S1** — Keep CLA-703's fail-closed behavior: no default endpoint in code. The URL always comes from `GEMINI_API_URL` (`services.gemini.url`).
- **S2** — Every request that `GeminiService` sends shapes `generationConfig` by the model it calls:
  - The model is the `$model` argument of `generateContent`, or else the model parsed from the configured URL.
  - **Gemini ≥ 3:** add `thinkingConfig.thinkingLevel = "MINIMAL"` and remove `temperature`, `topK` and `topP`.
  - **2.x, or a model that cannot be parsed:** send exactly what is sent today.
  - Never send an empty `generationConfig`.
  - Everything else (response parsing, errors, usage recording, timeouts) stays unchanged.
- **S3** — CLA-714 model choice in `Modules/Intelligence/config/config.php`:
  - The default `AI_DEFAULT_MODEL` stays `gemini-2.5-flash` (L9; it was `gemini-3.5-flash-lite` until then).
  - The selectable Gemini models become `gemini-3.5-flash-lite`, `gemini-2.5-flash` and `gemini-2.5-pro`. Both 2.x models stay so saved task settings keep working.
- **S4** — Tests with `Http::fake` through the public `GeminiService` entry points (`generateText`, `generateStructuredResponse`, `generateContent`, `translateAndDetect`/`translateBatch`):
  - with a 3.x URL or model: MINIMAL thinking, no `temperature`;
  - with a 2.x URL or model: today's payload exactly.
  - Write the tests first and observe RED.
- **S5** — Docs:
  - `docs/ai/commands-runbook.md`: `GEMINI_API_URL` is required, with an example URL for `gemini-3.5-flash-lite` on `global` (the project ID is not a secret; no `.env` values).
  - `module-contracts`, `known-risks` (2.5-flash retired; saved task settings; the production `.env` must define the URL).
  - `handoff.md`.
  - Add `docs/ai/translation-system-audit.md` (carried over from PR #93).

## Tasks

| ID | Specs | Route | Status | Commit |
|---|---|---|---|---|
| T1 | S1–S4 | worker — `GeminiService` payload shaping + config + tests (RED → GREEN) | done (L3) | — |
| T2 | S5 | parent — docs | done (L5) | — |
| T3 | all | independent verifier (risk item 5) | done (L6; 2 blockers fixed) | — |
| T4 | all | parent — full suite, technical GO, commit, push, new PR, close PR #93 with a note | suite green (L8); awaiting technical GO | — |

Risk: item 5 (external provider configuration).

## Log

- **L1** (2026-11-30): before pushing PR #93, `origin/main` had 36 new commits, including PR #105 (CLA-702/703, deployed 2026-11-30, Deploy step success). Twelve files overlapped with PR #93, and the two designs conflict (configured default endpoint vs fail-closed). Upstream `ai_model_prices` already prices `gemini-3.5-flash-lite`.
- **L2** (2026-11-30): production risk (inferred). The user had said production does not define `GEMINI_API_URL`; since the CLA-703 deploy, every Gemini call there would fail closed. The user chose to set `GEMINI_API_URL` in the production `.env` (with `php artisan optimize`) right away.
- **L3** (2026-11-30): T1 worker, uncommitted.
  - `GeminiService::shapeGenerationConfig()` (`:250`) is called in `sendRequest` (`:193`) after the empty-URL check, so S1 is kept.
  - For Gemini ≥ 3 it removes temperature/topK/topP/top_k/top_p and sets MINIMAL unless the caller set a thinkingConfig. 2.x and unknown models are unchanged. An empty generationConfig is omitted (one 2.x delta: `generateText($p, [])` no longer sends an empty array).
  - Config: default `gemini-3.5-flash-lite`; list `[3.5-flash-lite, 2.5-flash, 2.5-pro]`.
  - New `GeminiThreePayloadTest`: RED 7 failed / 7 passed, then GREEN. The related filter gave 322 passed (1351 assertions). No existing test changed.
- **L4** (2026-11-30): **correction to L2**, found in upstream `docs/ai/known-risks.md:298` and Linear CLA-736.
  - Production does define `GEMINI_API_URL`. It points to `generativelanguage.googleapis.com` with the alias `gemini-flash-latest` (verified by the user on prod-priv-01, 2026-11-20).
  - The service-account credential is missing in production (verified 2026-11-26), so no Gemini call there can get a token. This is the real outage, and it predates CLA-703.
  - User decision 2026-11-26 (CLA-576/CLA-736): move to Vertex AI **europe-west1** with a fixed model available there.
  - The `global` URL suggested on 2026-11-30 would contradict that EU decision and would not fix the missing credential. Asked the user to stop and decide.
- **L5** (2026-11-30, user, verbatim): prod .env — "No, no la puse"; docs/model — "Recomendado: seguir CLA-736". Docs written: runbook section on `GEMINI_API_URL` (required; europe-west1 placeholder URL per CLA-736; 3.5-flash-lite availability note), module-contracts (payload by model, selectable models), known-risks (CLA-729 subsection), handoff row.
- **L6** (2026-11-30): independent `gentle-ai-verify`.
  - Verdicts: S1 PASS, S3 PASS, S4 PASS on coverage, S2 FAIL, S5 FAIL.
  - S2 blocker: the model was read from the whole URL, so a model named only in the query of a `/endpoints/123:generateContent` URL triggered Gemini-3 shaping.
  - S5 blocker: the docs said the URL decides the model. For TextGeneration tasks the URL decides host/region and the task model (`AI_DEFAULT_MODEL`) is swapped into the path.
  - Fixes:
    - RED test `test_a_model_named_only_in_the_query_does_not_reshape_the_payload` failed ("two arrays are identical").
    - Shaping now uses `modelFromPath($url)`, the path of the URL actually called. `modelFromUrl()` is untouched for usage recording.
    - Docs reworded (runbook, known-risks, module-contracts): CLA-736 must set `AI_DEFAULT_MODEL` too if 3.5-flash-lite is not in its region.
  - Production URL alias `gemini-flash-latest` has no numeric major, so the payload is unchanged.
  - Note: `origin/main` moved to `a27ac4ff`; integrate before push.
- **L7** (2026-12-01): integrated `origin/main` `a27ac4ff` (6 new commits, incl. CLA-715 lead summary) via a temporary local WIP commit + rebase, then `reset --soft` back to an uncommitted tree on top of `a27ac4ff` (no commit left). Only `handoff.md` conflicted (both rows kept). Full suite running.
- **L8** (2026-12-01): full suite on `a27ac4ff` + the uncommitted change, guarded against overlap: `bin/wt-test` exit 0, **3469 passed, 4 skipped**, no 1412 errors.
- **L9** (2026-12-01): technical GO given, local commit `9db22faf`, not pushed. The pre-push fetch found CLA-736 merged (PR #111): production runs Vertex `europe-west1` with `gemini-2.5-flash` in the URL (credential installed, real call verified).
  - Problem: a TextGeneration default of `gemini-3.5-flash-lite` would be swapped into that europe-west1 URL, where the model is not offered. The CLA-715 lead summary would likely break in production.
  - User, verbatim: "Recomendado: dejar el modelo por defecto en 2.5-flash".
  - Done: rebased onto `a963d918` (handoff conflict, both rows kept), then `reset --soft` back to an uncommitted tree. `AI_DEFAULT_MODEL` default reverted to `gemini-2.5-flash` (3.5-flash-lite stays in the list). Docs (runbook, known-risks, module-contracts, handoff) updated to the CLA-736 state.
  - Incident: a timed-out edit script truncated `handoff.md` to 0 bytes. It was rebuilt from `HEAD` plus the CLA-729 row and checked with `git diff` (only +1 line).
- **L10** (2026-12-01): full suite on `a963d918` + the uncommitted change (with `AI_DEFAULT_MODEL` default `gemini-2.5-flash`), guarded: `bin/wt-test` exit 0, **3469 passed, 4 skipped**. main has not moved since. Awaiting confirmation of the changed diff before commit/push.
- **L11** (2026-12-02):
  - Pushed `075b43cf` as PR #115 and closed PR #93. #115's Static checks failed on 18 Filament advisories, so it waited for CLA-765.
  - CLA-765 (PR #117) was merged by the other session (`e68fa35b`), and main's Tests are green on `bb4d556c`. This session's duplicate fix was not pushed; its stricter CurrentPageTest assertions became CLA-778.
  - Merged `origin/main` into this published branch (no force): merge commit `6d0dbf7a`; the `handoff.md` conflict was resolved keeping both sides. No upstream change touches the Gemini code.
  - composer install (Filament 5.12.3) and the full suite are running.
- **L12** (2026-12-02): full suite on the merged branch (main `bb4d556c` + CLA-729, Filament 5.12.3 / Livewire 4.4.10 installed), guarded: `bin/wt-test` exit 0, **3486 passed, 4 skipped**.
