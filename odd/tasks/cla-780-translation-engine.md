# CLA-780 — Translation engine: source-language detection with relocation + audit findings 1–6

- **Ticket:** CLA-780 (In Progress). **Branch:** `feat/cla-780-translation-source-locale`. **Worktree:** `.worktrees/cla-780` (from `origin/main` edd8aab2). Tests: `bin/wt-test`.
- **Source:** `docs/ai/translation-system-audit.md`. The current-code map (explore, 2026-12-02) confirms findings 1, 2, 4, 5 and 6 are still present and finding 3 is partly fixed (an HTTP timeout exists; the job has no `$timeout`).

## Specs

- **S1** — User, verbatim (2026-11-18): "Mandar el source_locale es buena idea pero debemos manejar la posibilidad que el usuario este en EN y escriba en NL por lo que pienso que detectar el idioma es fundamental." User choice, verbatim: "Sí, reubicar si la detección es confiable". Gemini only for user-entered DB content and stored AI analyses.
- **S2** — Finding 1: retranslate uses the state's `source_locale`, not the reviewer's panel locale.
- **S3** — Finding 5: an empty value cannot be approved or published.
- **S4** — Finding 6: batch translation keeps line breaks.
- **S5** — Finding 2: a translation job never overwrites locales it did not translate, and two jobs for the same model do not run at once.
- **S6** — Finding 3: the job's total time stays below the queue's `retry_after`. Design (user-approved, L8): `TranslateModelAttributesJob` declares `$timeout = 85`. It stops starting new Gemini calls once 40 s have elapsed and dispatches a continuation job for the remaining attributes. Worst case is about 81 s, below 85 and below `retry_after` 90. No queue or worker config change.
- **S7** — Finding 4: `failed` states are retried automatically, and FieldOps translation states are visible somewhere.
- **S1 detail** — A detection is reliable only when Gemini reports confidence `high` **and** the source text has at least 4 words. Otherwise the panel locale is kept and nothing moves. Reviewed/published values are never overwritten; they become `needs_review`.
- **S7 detail** — A nightly scheduled `intelligence:translate-pending` run handles `failed` states only, with a cap on provider calls per run. FieldOps states (`site_id` null) appear in the translation review page behind a "FieldOps (catalogs)" filter, for super_admin only.
- **Delivery** — three phases, each with its own commit, PR and user-approved merge: phase 1 = S2–S4, phase 2 = S5–S7, phase 3 = S1.

## Tasks

| ID | Specs | Route | Status | Commit |
|---|---|---|---|---|
| T1 | S2, S3, S4 | phase 1 — small correctness fixes | verified; suite green (L6); awaiting technical GO | — |
| T2 | S5, S6, S7 | phase 2 — robustness (locks, timeouts, retries, visibility) | pending | — |
| T3 | S1 | phase 3 — detection + relocation | pending | — |

## Log

- **L1** (2026-12-02): ticket created; plan presented; waiting for the user's decisions and GO.
- **L2** (2026-12-02, user, verbatim): delivery — "Recomendado: 3 fases, 3 PRs"; confidence — "Recomendado: Gemini «high» + mínimo 4 palabras"; retries — "Recomendado: comando programado cada noche"; FieldOps — "Recomendado: filtro en la misma página".
- **L3** (2026-12-02): phase 1 implemented by a worker, uncommitted.
  - S2: retranslate dispatches with `$record->source_locale`, falling back to `app.fallback_locale`, with the model's AI attributes plus the record's attribute.
  - S3: `hasTranslationValue()` hides approve/publish and guards `applyTransition` server-side. New lang key `website.translation_review.notifications.empty_value` in en/nl/fr/de.
  - S4: `translateBatch` sends items as a position-keyed JSON object with newlines intact. The `echoModel()` test helper in TranslationEngineReliabilityTest was adapted to the new prompt format.
  - Related filter: 160 passed.
  - RED for the S4 test and the two forged-call tests was confirmed by the parent against the base versions of `GeminiService.php` and `TranslationReviewPage.php` (3 failed). The files were then restored and checked by sha256.
- **L4** (2026-12-02): independent `gentle-ai-verify` on phase 1. S4 is met. There were two blockers:
  - **S2:** with no `source_locale`, falling back to `app.fallback_locale` can point at an empty slot. The job then skips it silently, while the row is marked stale and the action audited.
  - **S3:** `trim()` let a value made only of U+00A0 pass as non-empty.
  - Fixes (inline):
    - `resolveSourceLocale()` tries the recorded source locale, then the site's `default_locale`, then `app.fallback_locale`, and takes the first slot that holds text. If none does, the action is refused before anything is marked stale or audited, with the new lang key `website.translation_review.notifications.no_source_text` (en/nl/fr/de). The resolved locale is stored as the state's `source_locale`.
    - `hasTranslationValue()` requires a visible character (`/[^\p{Z}\p{C}\s]/u`).
  - RED: the 3 new tests failed against the pre-fix version (site default / refused / Unicode spaces). The file was restored and checked by sha256.
  - The first GREEN run had 2 failures:
    - A test bug: creating the document already queued its own job. Fixed by `Queue::fake()` after setup.
    - A transient MySQL `DeadlockException`. It happened right after killing the stopped full suite's container processes; inferred.
  - `TranslationReviewPageTest` then ran twice: 15/15 both times.
- **L5** (2026-12-03): the full suite after the L4 fix gave 1632 failed / 1864 passed, almost all `1146 Table 'testing_cla_780_69e380b2.<table>' doesn't exist` (plus a few 1213 deadlocks). Everything passed up to about test 413, then the tables vanished mid-run. No other `artisan test` process for this worktree was running at the start. Inferred: something outside this run dropped or recreated this worktree's test DB (e.g. another session's orphan-DB cleanup). Not caused by the change. Log kept at `~/.cache/cla780/suite-p1-run1-wiped.log`; the suite was rerun once.
- **L6** (2026-12-03): full suite rerun, guarded: `bin/wt-test` exit 0, **3496 passed, 4 skipped**, no SQLSTATE errors.
- **L7** (2026-12-03): technical GO; commit `b8bd4981`, pushed, PR #123.
  - CI: PHPUnit passed. Static checks failed at `composer audit --locked`: a new advisory against `laravel/framework` (CVE-2026-142611, "Empty array key validation bypass", affects `>=13.0.0,<13.43.0`, reported 2026-12-03 00:16). The lock has v13.42.0. This is unrelated to CLA-780 and blocks every PR. No ticket exists yet.
  - Phase-2 finding: the worker (`infrastructure/supervisor/cafca-sync-worker.conf`) runs `queue:work` without `--timeout`, so Laravel kills jobs at 60 s. The translation job has no `$timeout`, makes one call per attribute (30 s HTTP timeout plus one connection retry), and `retry_after` is 90 s.
- **L8** (2026-12-03, user, verbatim): advisory — "Recomendado: ticket nuevo y lo hago yo"; phase-2 timeouts — "Sí, así" (S6 design above). The laravel/framework advisory goes to a separate ticket that blocks CLA-780.
