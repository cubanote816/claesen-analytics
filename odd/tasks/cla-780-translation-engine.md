# CLA-780 — Translation engine: source-language detection with relocation + audit findings 1–6

- **Ticket:** CLA-780 (In Progress). **Branch:** `feat/cla-780-translation-source-locale`. **Worktree:** `.worktrees/cla-780` (from `origin/main` edd8aab2). Tests: `bin/wt-test`.
- **Source:** `docs/ai/translation-system-audit.md`. The current-code map (explore, 2026-12-02) confirms findings 1, 2, 4, 5 and 6 are still present and finding 3 is partly fixed (an HTTP timeout exists; the job has no `$timeout`).

## Specs

- **S1** — User, verbatim (2026-11-18): "Mandar el source_locale es buena idea pero debemos manejar la posibilidad que el usuario este en EN y escriba en NL por lo que pienso que detectar el idioma es fundamental." User choice, verbatim: "Sí, reubicar si la detección es confiable". Gemini only for user-entered DB content and stored AI analyses.
- **S2** — Finding 1: retranslate uses the state's `source_locale`, not the reviewer's panel locale.
- **S3** — Finding 5: an empty value cannot be approved or published.
- **S4** — Finding 6: batch translation keeps line breaks.
- **S5** — Finding 2: a translation job never overwrites locales it did not translate, and two jobs for the same model do not run at once.
- **S6** — Finding 3: the job's total time stays below the queue's `retry_after`. Design (user-approved, revised L12): `TranslateModelAttributesJob` declares `$timeout = 85`. A Gemini call starts only if `elapsed + worst-case call duration ≤ 80 s`, where the worst case is derived from config (2 × `services.gemini.timeout` + retry delay + a cold OAuth allowance). The first call of a job always runs, so there is no zero-progress loop. Remaining attributes go to a continuation job. On the sync queue there is no budget and no continuation. No queue or worker config change.
- **S7** — Finding 4: `failed` states are retried automatically, and FieldOps translation states are visible somewhere.
- **S1 detail** — A detection is reliable only when Gemini reports confidence `high` **and** the source text has at least 4 words. Otherwise the panel locale is kept and nothing moves. Reviewed/published values are never overwritten; they become `needs_review`.
- **S5 detail** (L12) — Before writing a locale, under the row lock, its state is re-read; if it became `reviewed`/`published` since the read, nothing is written for that locale.
- **S7 detail** — A nightly scheduled `intelligence:translate-pending` run handles `failed` states only, with a cap on provider calls per run. FieldOps states (`site_id` null) appear in the translation review page behind a "FieldOps (catalogs)" filter, for super_admin only.
- **Delivery** — three phases, each with its own commit, PR and user-approved merge: phase 1 = S2–S4, phase 2 = S5–S7, phase 3 = S1.

## Tasks

| ID | Specs | Route | Status | Commit |
|---|---|---|---|---|
| T1 | S2, S3, S4 | phase 1 — small correctness fixes | done, merged (PR #123, `e98d1bf9`) | `b8bd4981` |
| T2 | S5, S6, S7 | phase 2 — robustness (locks, timeouts, retries, visibility), branch `feat/cla-780-p2-robustness` | done, merged (PR #137, `a96805a3`) | `3293ebac` |
| T3 | S1 | phase 3 — detection + relocation, branch `feat/cla-780-p3-detection` | implemented, verified (round 2 GO) | — |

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
- **L9** (2026-12-04): phase 1 merged as `e98d1bf9` (PR #123); Deploy succeeded, backoffice HTTP 200. Phase 2 starts on `feat/cla-780-p2-robustness` from main `e98d1bf9`.
- **L10** (2026-12-04): phase 2 implemented by a worker, uncommitted.
  - S5: new `Modules/Intelligence/Support/LockedTranslationWriter` (transaction + `lockForUpdate`, merges only its own locale keys), used by the job, the command and `applyEdit`. The job uses `WithoutOverlapping` (`class#id`, `releaseAfter(15)`), with `tries=0`, `maxExceptions=3`, `retryUntil` 30 min. This is a retry-semantics change.
  - S6: `$timeout = 85`; a 40 s budget checked before each Gemini call; a continuation job for the remaining attributes.
  - S7: options `--only-failed` and `--max-calls=N` (default 0 = no cap); schedule at 03:15 Europe/Brussels with `--only-failed --max-calls=200` and `withoutOverlapping`; snapshot updated; a super_admin-only "FieldOps (catalogs)" filter (also enforced server-side); new lang key `translation_review.filters.fieldops`.
  - Docs: module-contracts and runbook.
  - New tests: `TranslationEngineRobustnessTest` (11) and `TranslationReviewPageFieldOpsTest` (4). Related filter: 183 passed.
  - Parent RED check against the base job/command/page: `test_job_keeps_a_locale_edited_by_a_human_while_it_was_translating` and `test_pending_command_keeps_a_locale_edited_while_the_batch_ran` FAIL on base, so they are real RED. `test_edit_writes_only_its_own_locale_key` PASSES on base, so it is a regression pin, not proof of the applyEdit fix. Files restored and checked by sha256.
- **L11** (2026-12-04): independent `gentle-ai-verify` on phase 2: **NO GO**. S5 partial, S6 unmet, S7 partial. Blockers:
  - (a) Writer: the raw lock bypasses `SoftDeletes` (a row soft-deleted after the read is rewritten); `applyEdit` reports success when the row is gone.
  - (b) S6 bound false: GeminiService retries a full response timeout (2 × 30 s + 0.5 s) plus a cold OAuth token. A call started just before 40 s can exceed 85 s.
  - (c) Continuation on the sync queue tries to take the parent's `WithoutOverlapping` lock and is dropped.
  - (d) Zero-progress: if setup burns the budget, it requeues the same payload forever.
  - (e) Command cap counts batch invocations (incl. cache hits); invalid values silently disable it; the remainder miscounts; fixed ID order can starve later failures.
  - (f) Pre-existing race, now nightly: a locale approved during the provider call is overwritten with machine text.
  - (g) `applyEdit` locked-write fix not proven (the test passes on base).
  - (h) Missing tests: non-super_admin direct action calls on FieldOps rows; docs need cap/timeout/continuation limits.
  - Also: the full suite started before this review was stopped (the code will change).
- **L12** (2026-12-04, user, verbatim): S6 — "Recomendado: calcular el límite desde la configuración"; approved-during-call race — "Sí, en esta fase". Specs S5/S6 updated accordingly.
- **L13** (2026-12-04): worker round 2 fixed findings (a)–(h).
  - New code: `LockedWriteResult`; SoftDeletes-aware lock; config-derived budget with first-call rule; no budget on sync; continuation only after persisting and only without failure; command cap counts real provider calls, validated, oldest-first ordering, exact remainder; `protectApproved` in the writer; `applyEdit` concurrency test (RED against the base page); non-super_admin action pin.
  - RED was shown mostly via temporary mutations, since the tests were written after the code in this round.
  - The parent replaced the reflection-based `GeminiBatchCacheProbe` with a static `GeminiService::uncachedBatchCount()`. It shares the private (now static) `translationCacheKey`, so mocked services can't skew it. Related filter: 202 passed.
  - The worker also saw the per-worktree DB lose its tables mid-run twice (as in L5); `--drop-db` and a rerun were clean.
- **L14** (2026-12-04): re-verification: **NO GO**. (c), (d) and (g) are CLOSED; the rest is still open. Remaining:
  - (a) The command's catch path bypasses the writer and records failures on deleted models; `applyEdit` is silent when the row was already gone.
  - (b) The OAuth token request inherits Laravel's 30 s timeout, so the 10 s allowance is not enforced.
  - (e) The cap counts predicted batches, not real POSTs; its probe and the batch read the cache separately (a race). Ordering is per model group, not global. The remainder is inconsistent for no-source rows. The touch test passes without `touch()`.
  - (f) The catch path marks an approved locale `failed`; state writes happen after the writer unlocks (a race).
  - (h) The direct-action test swallows `Throwable` and checks visibility first.
  - Docs overstate guarantees; module-contracts still says 3 attempts.
  - New: a partial failure still dispatches a continuation.
  - New: `WithoutOverlapping` on the sync queue drops a second sync job (no requeue).
  - The full suite was stopped again; round 3 follows.
- **L15** (2026-12-04): round 3 (worker) closed items 1–8 of L14. Related filter: 246 passed.
  - Main changes: the command routes success and failure through the writer; `applyEdit` handles a row already gone; OAuth `TOKEN_TIMEOUT_SECONDS = 10` is shared with the job budget; `translateBatch` reports provider requests through an out-param and the probe is removed; global oldest-first order; a separate no-source count; state writes inside the writer transaction via `recordStateUnlessApproved`; real direct-action tests; no `WithoutOverlapping` on sync.
  - Parent fix on top: round 3 had dropped the continuation on ANY failure, which loses the deferred attributes after a partial answer (no exception, so no queue retry, and the nightly run only retries `failed`). The continuation is now skipped only when an exception is rethrown.
  - Test `test_a_partial_provider_answer_records_failed_and_still_hands_the_tail_to_a_continuation`: RED under the round-3 condition ("pushed 0 times instead of 1 time"), GREEN after. Related filter: 246 passed.
- **L16** (2026-12-04): third verification: NO GO, with a narrow set of open items.
  - CLOSED: (a), (b), order/counts/touch, (f), partial-answer handoff, sync drop, frozen contracts.
  - OPEN:
    - Cap: the out-param counts a logical request even when no POST happens (missing URL/token) and only once when a connection retry makes 2 POSTs.
    - (h): the test still goes through `callTableAction` preflight instead of a raw `mountAction`.
    - Docs: partial-answer wording, 20-item batching wording, `maxExceptions` and backoff nuance.
    - Terminal exception (3rd) strands the deferred tail: not queued, not marked failed.
    - Sync same-model overlap can write stale results (needs explicit acceptance or serialization).
  - The full suite was stopped again for round 4.
- **L17** (2026-12-04): round 4.
  - The worker failed with a network error after implementing items 2–5: a raw `mountTableAction` direct-action test; terminal exception marks the deferred tail `failed` ("Deferred: an earlier attribute failed in the same job."); sync overlap documented; docs.
  - The parent implemented item 1 inline: `GeminiService` counts real HTTP POSTs (`providerPosts`, incremented per attempt in `sendRequest`). The `translateBatch` out-param is now the delta: 0 when the call fails closed (no URL/token), 2 when a transport retry resends.
  - RED: the 3 new tests (retry → 2, missing URL → 0, missing token → 0) failed under the round-3 logical count ("1 is identical to 2/0"). The terminal-tail test failed with tail marking disabled ("null is identical to 'failed'"). Files restored and checked by sha256.
  - GREEN related filter: 250 passed.
  - User, verbatim: sync same-model overlap — "Sí, se acepta (documentada)". Production uses the database queue; on sync the last writer wins per locale key.
- **L18** (2026-12-04): fourth verification: NO GO on small items, all fixed inline.
  - The `translateBatch` out-param was added to instead of set. It is now SET to this call's POSTs (0 on a full cache hit or fail-closed); the tests seed `$sent = 7` to catch accumulation.
  - The `publish` direct-mount case used a `machine` fixture that Filament would refuse anyway. It now uses `reviewed`, so only the role guard can refuse it, and asserts that state is unchanged.
  - CLI help/description wording: real POSTs, N+1, one state per request.
  - Job comment: `maxExceptions` counts any exception; lock releases advance attempt/backoff.
  - Docs: sync acceptance marked confirmed; budget applies from the 2nd call; completed work persisted first; cap = real POSTs, checked before each request, a run may end at N+1; stale "Pendiente ronda 4" bullet removed.
- **L19** (2026-12-04): final check after round 5.
  - Points 2 and 3 resolved.
  - Point 1 ("out-param accumulates") was a false positive: the verifier read `GeminiService.php` while the parent's RED-check job had temporarily swapped in the accumulating variant. That variant is restored by the job's trap and checked by sha256.
  - Points 4–5, real wording gaps, fixed: CLI help now says cached or fail-closed requests send none; module-contracts G3 retry line now matches the S5 semantics (`maxExceptions` counts any exception; lock releases advance attempt and backoff); the module-contracts batching line says one state per request in practice.
- **L20** (2026-12-05): round 5 checks.
  - RED: the 4 out-param tests failed under the accumulating variant ("7 is identical to 0"); the file was restored and checked by sha256.
  - Related filter: 250 passed.
  - The first full run was tampered mid-run: from about test 787, tables were missing (1146) or had a foreign schema (`external_id`/`dispatch_key` unknown). A process `php artisan test tests/Feature/Documentation` (plain artisan, not wt-test) was seen in the container afterwards; this is a possible culprit, inferred.
  - The rerun on a freshly dropped DB, guarded: **3726 passed, 4 skipped**.
- **L21** (2026-12-05): PR #137 was blocked only by CVE-2026-142610 (CLA-789, merged as PR #140, `1711188d`). Main was merged into the branch twice (`43488278`, then `f06ee6b0` after CLA-786). The only interaction: `VertexEmbeddingClient` now inherits the 10 s token timeout. Filter after the second merge: 486 passed. CI was green on `f06ee6b0`; merged with the user's OK (`a96805a3`). Deploy: every step passed except "Verify deployment" (runner curl exit 7, CLA-783).
- **L22** (2026-12-05, user, verbatim): phase 3 decisions — detected slot already kept: "Recomendado: no reubicar, marcar needs_review"; panel locale on relocation: "Recomendado: 2ª llamada solo al reubicar"; verifier: "Recomendado: implementar, verificar después"; plan: "GO".
- **L23** (2026-12-05): phase 3 implemented on `feat/cla-780-p3-detection` (from `a96805a3`).
  - The "second call" runs as a follow-up job (source = the detected locale) for the panel slot, which is left `stale`. So the first call keeps its frozen shape, and the second call has its own time budget. It is queued even when the job rethrows, because the retry finds nothing left to translate on a relocated attribute.
  - The relocation needs the detected slot to be up for (re)translation (empty, stale or failed). Otherwise it holds a kept value (after a source edit the trait already moved approved values to `needs_review`), and the panel slot goes to `needs_review` instead. The writer's approved-skip covers an approval made during the call.
  - `missingLocalesFor` never returns the job's own source locale.
  - New `TranslationSourceDetectionTest`: 14 tests. RED on the base code: 6 failed for the expected reasons. The 8 that passed are guards that nothing moves on an unreliable detection. GREEN: 14 passed.
- **L24** (2026-12-05/06): full suite on phase 3, guarded: 3827 passed, 4 skipped, 1 failed. The failure was `NotifyInactiveManagersCommandTest > exactly 30 days receives email` (Safety, untouched; likely a time boundary under a loaded container). The run took 2 h 48 min because other sessions' suites shared the container. There were no SQLSTATE errors. After `--drop-db`, the test alone passed: 9 passed. Logs: `~/.cache/cla780/p3-suite1.log`, `p3-safety.log`.
- **L25** (2026-12-06): the subagent runtime works again. Independent `gentle-ai-verify` round 1 (static) returned NO GO with 2 blockers.
  - (a) A provider answer without `detected_locale` fell back to `nl` but kept `confidence: high`, so it could relocate. Fix: with no usable `detected_locale` the confidence becomes null.
  - (b) A follow-up job could relocate again on a contradictory detection: a loop. Fix: a new constructor flag `relocateSource`, default false, as a non-promoted property with a default, so payloads queued before the deploy unserialize safely. Only the trait's editor-save dispatch sets it; the deferred continuation inherits it. Follow-ups, the review page's retranslate and old payloads never relocate.
  - New tests: the follow-up never relocates again; only an editor save relocates; the editor save dispatches with the flag; an answer without a locale cannot relocate.
- **L26** (2026-12-06): related filter after the L25 fixes: **896 passed** (including FieldOps). Verifier round 2 (static): **GO**. Both blockers are closed. Every dispatch site was checked: the trait enables relocation; the continuation inherits the flag; the follow-up and the review page do not set it. Old payloads unserialize to false (`SerializesModels::__unserialize` skips absent keys). Non-blocking gaps: no real old-payload unserialize test; the continuation tests do not assert the flag.
- **L27** (2026-12-07): CI was green on `0814ed9a` and the user said "ok" to merge #147. Before the merge, main moved to `6d057b80`. Main was merged into the branch (`658ed3af`, local); the only text conflict was `handoff.md`, with both rows kept. Semantic interactions from main:
  - (a) The job keeps `$firstFailure` as a class-name string and rethrows a plain `RuntimeException`. The phase 3 checks still work.
  - (b) A new `afterAiTranslationsWritten` hook gets the written locales. A relocated slot is reported as written; for `Announcement` it only re-sanitizes and marks content changed, which is harmless.
  - (c) **Blocker:** `Announcement` (#149) uses `HasAiTranslations`, and on update `approveHumanEditedLocale()` marks the edited panel locale `reviewed`. With relocation, the panel slot keeps the original text (another language) as `reviewed`. `recordStateUnlessApproved(... STALE ...)` skips it and the follow-up never translates it, so the review gate would serve that text as approved. Fix per S1 detail ("Reviewed/published values are never overwritten; they become needs_review"): when relocation finds the panel slot reviewed or published, that slot becomes `needs_review` (source_locale = the detected locale) and no follow-up is queued for that attribute. The relocation into the detected slot itself still happens.
- **L28** (2026-12-07): L27(c) fixed in `TranslateModelAttributesJob::handle` (afterWrite). On a written relocation, `recordStateUnlessApproved(panel slot, STALE)` returning null (panel slot reviewed|published) now records the panel slot as `needs_review` with `source_locale` = the detected locale via `recordState`, and no follow-up is queued for that attribute. The relocation into the detected slot and the other locales' machine states are unchanged; constructor, payload and `translateAndDetect` shape are untouched.
  - Tests: `TranslationSourceDetectionTest` data-provider test (reviewed, published); new `Modules/Website/tests/Feature/AnnouncementSourceRelocationTest` (real update, review mode, mocked Gemini detecting nl high; EN ends `needs_review`, nothing pushed).
  - RED (before the job change): the 2 provider cases failed with `'needs_review' expected, 'reviewed' actual` (panel slot kept approved); 18 others passed. An earlier RED run was void: SQLSTATE 1824 migration errors on a stale test DB, fixed with `bin/wt-test --drop-db`. The Announcement test was written after the fix and passed at once; no RED was shown for it.
  - GREEN: `TranslationSourceDetectionTest` 20 passed (121 assertions); `AnnouncementSourceRelocationTest` 1 passed.
  - Related filter: 969 passed (3707 assertions), exit 0. Logs: `~/.cache/cla780/p3-fix-red2.log`, `p3-fix-green.log`, `p3-ann.log`, `p3-fix-related.log`.
- **L29** (2026-12-07): verifier round 3b NO GO: the same bug on the other branch. In `TranslateModelAttributesJob::handle` (afterWrite), the `$reviewPanel` loop (detected slot holds a kept value, or was approved during the call) used `recordStateUnlessApproved(... NEEDS_REVIEW ...)`, so a reviewed|published panel slot stayed approved. It now uses `recordState` (still inside the writer transaction): the panel slot becomes `needs_review` with `source_locale` = the detected locale, even when approved. Docs sentence in module-contracts now covers both branches.
  - RED (before the job change): the new data-provided test `test_an_approved_panel_slot_goes_to_needs_review_when_the_detected_slot_holds_a_kept_value` failed for `reviewed` and `published` (`'needs_review'` expected, `'reviewed'`/`'published'` actual); 2 failed, 20 passed.
  - GREEN: `TranslationSourceDetectionTest` + `AnnouncementSourceRelocationTest`: 23 passed (145 assertions).
  - Related filter: 971 passed (3725 assertions), exit 0. Logs: `~/.cache/cla780/p3-fix2-red.log`, `p3-fix2-green.log`, `p3-fix2-related.log`.
- **L30** (2026-12-07): independent verifier.
  - Round 3: the first attempt stalled on an outside-worktree prompt (it tried to read `~/.cache` logs); it was relaunched with the log evidence relayed inline.
  - Round 3b: NO GO. The `$reviewPanel` branch left an approved panel slot approved; fixed in L29.
  - Round 4: **GO**, with no blocking findings. Non-blocking: the during-call approval test does not also pre-approve the panel slot, but both paths share the corrected code.
