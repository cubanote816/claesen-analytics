# CLA-773 — Production pilot for the Belgian market page (OPP-040)

This integrates `feature/opportunities` with `main` and takes the "Belgische markt" page (CLA-753) to production as a pilot for management. Integration branch: `integration/opportunities-pilot`. No push without explicit permission.

## Specs

- **S1** — Goal: management sees the page in production before being asked for the BOSA search profile (CLA-414) and the erkenning (CLA-750 T3).
- **S2** — BOSA in production, the user's choice verbatim: "Programado (diario o semanal)". This reverses the CLA-727 condition "manual, never scheduled"; the user accepts the grey zone for the pilot. The tests pinning "never scheduled" change deliberately.
- **S3** — Integration, the user's choice verbatim: "Rama de integración + PRs encadenados por área (Recomendado)".
- **S4** — `.gitignore`, the user's choice verbatim: "Incluirlo en la integración (Recomendado)". It becomes main's version plus `.envrc`, committed as `cb369b13`.
- **S5** — Gemini reconciliation, the user's choice verbatim: "Arquitectura de main + endurecimiento dentro de GeminiService (Recomendado)":
  - keep main's design: `GeminiService` is the single gate (`requestStructuredResponse`/`generateText`, `GeminiProviderException`, `AiUsageRecorder` per `AiFeature`, the CLA-702 timeouts), consumers call it, and the config URL has no default (fail closed);
  - re-apply inside that gate the CLA-732/737 hardening: validate the endpoint before fetching the token (refuse non-https, userinfo, port, or a host that is not `*-aiplatform.googleapis.com`; the wrong Google region only warns); never follow redirects; any non-2xx is a failure; logs carry the exception class only, never bodies or messages;
  - `GoogleServiceAccountAuthService` keeps its CLA-737 containment.
  - Single-gate exception, the user's choice verbatim (L7): "Excepción documentada, deuda aparte (Recomendado)". `GeminiStructuredClient` (Opportunities extraction) stays on `VertexGeminiHttp` with the same hardening, outside `GeminiService`; its usage is not recorded in `ai_usage_events` until the follow-up ticket CLA-779 extends the gate (seed, backoff on 429/5xx).

- **S6** — T2 slicing, the user's choice verbatim: "7 slices por área como arriba (Recomendado)": PR1 Intelligence (S5 gate + sanitized consumer logs in Intelligence/Performance/FieldOps/Website), PR2 Opportunities foundation (module registration, migrations, models, enums, support), PR3 ingestion (TED/TenderNed/NRW/Germany/BOSA, manifests, jobs, commands, fixtures), PR4 scoring and evaluation, PR5 Prospects works leads, PR6 Filament UI (Kansen, preferences, awards, Belgische markt), PR7 documentation (openspec, Opportunities docs, compliance, report). PR5 and PR6 were swapped from the original order by the user (L12): the Filament UI reads the Prospects works leads. Branches are built and verified locally; push and PR creation need separate user authorization.

## Tasks

| ID | Specs | Route | Commit |
|---|---|---|---|
| T1 Merge `origin/main`, resolve 18 conflicts (Gemini per S5), adapt the guard tests, full suite of all modules | S3, S4, S5 | worker | merge commit (L9) |
| T1b Second merge: the newer `origin/main` commits (16 at `edd8aab2`: CLA-729, CLA-765 Filament 5.12.3, CLA-761) | S3 | inline | merge commit (L10) |
| T2 Chained PRs by area: 7 local slice branches `cla-773/pr1-intelligence` … `cla-773/pr7-docs` off a tracker `cla-773/tracker` cut from `origin/main`; each slice green on its own, last tip equal to `integration/opportunities-pilot` merged with `origin/main` (L12) | S3, S6 | inline | #130 (merged into tracker), #131–#136; draft tracker PR #138 (L13) |
| T3 Production prerequisites: GEMINI_API_URL in europe-west1, migrations, scoring seeders, BOSA schedule (S2) | S2 | ops with prod access | — |
| T4 Data load: TED 90 days, BOSA since 2026-01-01, evaluation of the open BE tenders | S1 | ops with prod access | — |
| T5 Management access (admin role) and demo | S1 | user | — |

## Log

- **L1** (2026-12-01) — Divergence: merge-base 2026-09-09; main is 591 commits ahead and the branch 216. Main has no Opportunities module.
- **L2** (2026-12-01) — A first `git merge --no-ff --no-commit origin/main` gave 18 conflicts and was aborted, leaving the tree clean:
  - docs: CLAUDE.md, handoff.md, docs/ai/{README,known-risks,module-contracts}.md;
  - openspec/config.yaml (take main's version; it is generated);
  - Gemini consumers: GeminiService, BudgetAssistantService, MaterialIntelligenceService, GenerateBudgetSimulationJob, Performance AuditProjectService and TechnicianAnalysisService;
  - config/services.php;
  - ProspectsServiceProvider and Prospects lang de/en;
  - Core Laravel13ModulesCompatibilityTest.
- **L3** (2026-12-01) — User decisions S2–S5.
- Risk: with S5 a production `GEMINI_API_URL` that is not `https://*-aiplatform.googleapis.com` is refused and ALL Gemini stops. Confirm the production value before the deploy.
- **L4** (2026-12-02) — State after the worker session ended (the background task no longer exists after a restart):
  - The merge is still in progress with all 18 conflicts resolved (0 markers); 1,189 staged files.
  - `vendor/` was reinstalled from main's lock (`composer install`; Filament 5.10.3, +smalot/pdfparser). The lock is unchanged.
  - The S5 hardening sits in `GeminiService`: `VertexGeminiHttp::endpoint()` runs before the token, `request()` does not follow redirects, and non-2xx is a failure. Consumers call the gate.
  - **`.env.example` NOT corrected.** The worker's operator comment says that any URL other than europe-west1 stops all Gemini, which is inaccurate: only a non-https or non-Google host, userinfo or a port is refused, while a wrong Google region warns.
    The parent's edit was blocked by the harness safety policy (sensitive path).
    The file is staged in the merge with the worker's wording. It waits on a user decision.
  - The full suite had not run yet (containers were down).
- **L5** (2026-12-02) — Independent static verification of the in-progress merge (Risk item 5): **NOT READY**.
  - **FAIL S5 — the index differs from the working tree.** The staged `GeminiService.php` is main's version WITHOUT the hardening: it checks only for an empty URL before the token, calls `Http::withToken` directly, uses `failed()` (3xx is not rejected), and logs bodies and messages. The hardened gate exists only UNSTAGED (`GeminiService.php:197–275`).
  - **FAIL S5 — logs.** The consumers coming from main still log `getMessage()` (e.g. `BudgetAssistantService.php:215–218`), which violates the CLA-732 S7 sanitization.
  - **FAIL guards — also unstaged.** The index still asserts the old default endpoint (`GeminiEuResidencyTest.php:131`) and has the old source guard. The unstaged adaptation exempts two whole observability files from the source scan (`VertexGeminiSourceGuardTest.php:39–44`), which is too broad.
  - **composer:** `composer.lock` equals main and vendor matches it (Filament v5.10.3). `composer.json` keeps three Opportunities autoload mappings that main lacks. This is expected, with no dependency drift.
  - **PASS:** no unmerged paths or conflict markers; `.gitignore`; Prospects lang parity (201 keys de/en/nl).
  - **Unverified:** full-suite result, runtime behaviour of the final staged candidate, and production `GEMINI_API_URL`.
  - **Next session must:**
    1. stage the hardened `GeminiService`, the adapted guard tests and the rest of the unstaged resolution (review `git diff` first);
    2. sanitize the consumer logs from main (class only);
    3. narrow the source-guard exemption;
    4. rerun the full suite on the staged candidate;
    5. re-verify, then commit.
- **L6** (2026-12-02) — User request verbatim: "revisar lo que está solo en el working tree y prepararlo para el commit, sanear los logs de los consumidores de Gemini, acotar la exención del test de guardia, volver a correr la suite completa sobre lo preparado y lanzar de nuevo el verificador independiente antes de commitear. No hagas push sin mi autorización."
  - Review of the unstaged resolution: 19 modified files plus the untracked `GeminiServiceVertexHardeningTest.php` belong to the merge. The untracked `.codex/skills/**` and `docs/Screenshot 2026-09-11 224543.png` are unrelated and stay out.
  - The unstaged test edits had weakened the budget job cache assertion to `startsWith` because main's job cached `getMessage()`. The exact assertion `'Error during analysis execution.'` is restored and the job will be fixed instead.
  - Consumers that logged `getMessage()`, now sanitized: BudgetAssistant, MaterialIntelligence, GenerateBudgetSimulationJob (also caches it), TranslateModelAttributesJob, AuditProject, TechnicianAnalysis, ProjectStrategy, GenerateGalleryMediaMetadataJob and FieldOps `MaintenanceRequestService::suggestIntake` (`report()`). Out of scope: the translation-state error text stored in the database and printed by the console command.
- **L7** (2026-12-02) — Independent verification of staged tree `5c87a42d`: **NOT READY**.
  - PASS: merge hygiene (no unmerged paths or markers, lock equals MERGE_HEAD, baseline snapshots differ only by this branch's additions plus the approved `cf91e244` removal), gate mechanics in `GeminiService`/`VertexGeminiHttp`, and eight of the nine consumer catches.
  - FAIL: `TranslateModelAttributesJob` rethrows the original exception, so the queue worker reports its message; `GeminiService` is exempt from the shared source-guard matcher; the exact-read count is not strict; `production-readiness.md` still says a missing `GEMINI_API_URL` falls back to a default; `known-risks.md` mixes superseded `us-central1` instructions with the CLA-736 resolution.
  - User decisions verbatim: on `GeminiStructuredClient` outside the gate, "Excepción documentada, deuda aparte (Recomendado)"; on `.env.example`, "Lo corrijo yo a mano" (the parent supplies the exact text; the harness blocks the parent from editing it).
  - Also found: `origin/main` moved 13 commits past MERGE_HEAD `a963d918` (Filament 5.12.3, `AuthenticateDownload`). User chose to close this merge first and bring them in a second merge.
- **L8** (2026-12-02) — Fixes for L7 staged as tree `1f3d18eb`: the translation job rethrows a class-only exception, `GeminiService` is scanned by the shared guard with strict exact-read counts, docs drop the "default URL" advice, the user applied the `.env.example` comment, and CLA-779 tracks the accepted `GeminiStructuredClient` exception. Second independent verification: **NOT READY**.
  - PASS: gate mechanics, the nine consumer catches, the job fix itself, merge hygiene, `.env.example`.
  - FAIL: two translation tests call `$this->fail()` inside a `try` whose `catch` also catches PHPUnit's assertion failure, so they pass if the job stops rethrowing; the guard strips listed keys with any integer default instead of the exact call forms; `CLAUDE.md` rule 16, `known-risks.md` and `production-readiness.md` still present superseded `us-central1` facts as current or use `europe-*` instead of exact `europe-west1`.
  - The full-suite run on `1f3d18eb` was stopped so the next run covers the fixed tree.
- **L9** (2026-12-02) — L8 fixes staged; translation tests capture the exception outside the `catch` (proved RED by removing the job's `throw`), the guard pins exact argument lists, and docs no longer present `us-central1` or BOSA "never scheduled" as current. Full suite on staged tree `1fe10bb8`: **4565 passed, 4 skipped, 0 failed** (4867 s). Third verification: code and tests PASS, docs NOT READY; user chose "Corrijo docs + revisión acotada, luego commit (Recomendado)". The doc-only deltas to `b12495ff` (plus one guard fixture rename, `VertexGeminiSourceGuardTest` 65/65) passed a final narrow check: **READY**. Merge committed on `integration/opportunities-pilot`, no push. Next: second merge with the 13 newer `origin/main` commits.
- **L10** (2026-12-03) — Second merge of `origin/main` `edd8aab2` (16 commits; CLA-729 had landed after L7). Conflicts: `GeminiService` (kept the S5 gate and applied CLA-729's `shapeGenerationConfig` inside `sendRequest()` before the token) and `handoff.md` (main's rows, then ours). `vendor` reinstalled from main's lock (Filament 5.12.3, Livewire 4.4.10). Main's new `GeminiThreePayloadTest` moved from `https://gemini.test/` to an `europe-west1-aiplatform` URL because the gate refuses non-Google hosts; assertions unchanged. Intelligence + ClaesenBaseline 818/818; full suite on staged tree `2933d8e8`: **4597 passed, 4 skipped, 0 failed**. Independent verification: code, dependencies, routes (`AuthenticateDownload`) and hygiene PASS; one doc blocker in the CLA-729 section of `known-risks.md` (region and CLA-779 caveats), fixed in two doc-only deltas and confirmed READY on `b29d85d9`. Committed, no push.
- **L11** (2026-12-03) — T2 plan presented: 86,593 added lines in 492 files over `origin/main` (Opportunities 61,666 of which ~31,800 are real-data fixtures; ~16,000 docs). One honest slicing pass gives 7 area slices of roughly 1.6k–6k authored lines each; finer cuts would break "each slice passes its tests alone". Ticket-by-ticket history stays on the integration branch. User chose S6.
- **L12** (2026-12-04) — T2 slices built. The PR4 WIP rescue commit got its real message (tree unchanged). `WorksAwardResource` (Filament UI) reads `Modules\Prospects\Models\WorksLeadProject`, so the planned PR5 could not pass its tests alone; the user chose "Invertir pr5 y pr6 (Recomendado)": PR5 is now the Prospects works leads, PR6 the Filament UI (including `Support/BelgianMarketSnapshot.php`). Before the push `origin/main` was 115 commits ahead of the tracker; the user chose "Rebase de la pila sobre origin/main (Recomendado)". The tracker moved from `edd8aab2` to `b78f5022`; conflicts: `routes-count.txt` (PR5 506 → 508, PR6 508 → 516) and `handoff.md` (main's rows first, then the CLA-773 rows). Slices: pr1 `a7534315`, pr2 `3be7f7cb`, pr3 `61272101`, pr4 `ee44431b`, pr5 `22fbec5d`, pr6 `779b9cda`, pr7 `7efe312c`.
- **L13** (2026-12-05) — Each slice green on its own on the new base: 1863 / 325 / 686 / 821 / 336 / 897 tests. Full suite on `7efe312c`: **4823 passed, 4 skipped, 0 failed**. Eight branches pushed; chained PRs #130 (PR1) … #136 (PR7), each based on its parent; #130 merged into `cla-773/tracker` (`2dec9275`) and #131 retargeted to the tracker; draft tracker PR #138 `cla-773/tracker` → `main`, not to be merged until the chain is complete (a merge to `main` deploys to production). CI: PHPUnit green on every slice; "Static checks" red only on `composer audit` (CVE-2026-142610, `laravel/framework` 13.43.0, fixed in 13.44.1), inherited from `main` (same lockfile; `main` had the same lockfile (correction in L14: `main` was deploying; only the post-deploy health check fails)); it needs its own dependency fix on `main`, outside CLA-773. Next: review and merge #131–#136 in order, then T3 before #138.
