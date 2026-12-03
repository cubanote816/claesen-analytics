# CLA-781 — Security: laravel/framework 13.42.0 → 13.43.x

- **Ticket:** CLA-781 (In Progress, urgent; blocks CLA-780 / PR #123). **Branch:** `fix/cla-781-laravel-security`. **Worktree:** `.worktrees/cla-781` (from `origin/main` edd8aab2). Tests: `bin/wt-test`.
- **Why:** since 2026-12-03 00:16, CI "Static checks" `composer audit --locked` fails on every PR because of advisory CVE-2026-142611 / GHSA-cq3g-fj94-c8p3, "Laravel: Empty array key validation bypass". It affects `laravel/framework` `>=13.0.0,<13.43.0`; the lock has v13.42.0.

## Specs

User choice (verbatim, 2026-12-03): "Recomendado: ticket nuevo y lo hago yo".

- **S1** — Lock-only update of `laravel/framework` alone, to 13.43.x (`composer update laravel/framework --with "laravel/framework:~13.43.0"`). No `composer.json` constraint change, no app code change.
- **S2** — `composer audit --locked` clean; `composer validate --strict --no-check-publish` passes.
- **S3** — Full suite passes via `bin/wt-test`; independent verifier (dependency risk) reviews the lock diff and the validation behaviour change; CI green.

## Tasks

| ID | Specs | Route | Status | Commit |
|---|---|---|---|---|
| T1 | S1, S2 | parent — update, audit, validate | done (L2–L3) | — |
| T2 | S3 | parent — full suite; verifier | done (L4–L6) | — |
| T3 | all | parent — handoff row, technical GO, commit, PR, merge (user OK) | pending | — |

Risk: item 5 (dependencies).

## Log

- **L1** (2026-12-03): advisory found on PR #123's CI; no existing ticket or PR covers it.
- **L2** (2026-12-03): the first attempt with `--with-dependencies` upgraded 66 packages: laravel/framework → 13.45.0, brick/math 0.18 → **1.0 (major)**, all Symfony 8.1 → 8.2, guzzle and monolog minors. That is too broad for a security patch, so `composer.lock` was reset to HEAD and vendor reinstalled.
- **L3** (2026-12-03): narrow update with `--with "laravel/framework:~13.43.0"`, no `--with-dependencies`. Only `laravel/framework` changed, v13.42.0 → v13.43.0 (`composer.lock` +6/−5). `composer audit --locked`: "No security vulnerability advisories found." (exit 0). `composer validate --strict`: valid (exit 0).
- **L4** (2026-12-03): independent `gentle-ai-verify`.
  - PASS on the lock: only `laravel/framework` changed; content-hash and all requirements are consistent; `validate --strict` OK offline.
  - HOLD on the security sign-off: it could not locate the fix in vendor.
  - Behaviour notes, non-blocking:
    - the `exists` rule now compares values literally (Safety worker IDs: JSON `123` vs a stored `"00123"`);
    - the email rule rejects addresses over 254 bytes;
    - multipart files win over blank input at the same key.
- **L5** (2026-12-03): fix confirmed by the parent.
  - Advisory GHSA-cq3g-fj94-c8p3 / CVE-2026-142611 (upstream PR #62409): `ValidationData::extractValuesForWildcards()` and `Validator::getExplicitKeys()` used `[^\.]+`, so an empty-string key skipped `items.*` rules.
  - Installed vendor v13.43.0 has `[^\.]*` at `vendor/laravel/framework/src/Illuminate/Validation/ValidationData.php:58` and `Validator.php:799`. The verifier's HOLD is resolved.
- **L6** (2026-12-03): full suite, guarded: `bin/wt-test` exit 0, **3486 passed, 4 skipped**, no SQLSTATE errors. The 13.43 behaviour changes break no existing test. `handoff.md` row added.
- **L7** (2026-12-03): technical GO; commit, rebase. The machine had rebooted, so the Sail/MySQL containers were restarted.
  - After the rebase: validate and audit clean; full suite 3562 passed, 4 skipped.
  - main then gained 75 commits, none touching `composer.json`/`composer.lock`.
  - User, verbatim: "Recomendado: rebase, push y que valide el CI". This is a documented exception to the local full-suite-before-push rule: rebased again (lock diff still only laravel/framework 13.42.0 → 13.43.0), validate and audit rechecked, and the PR's CI PHPUnit (merge ref = main + this change) is the integrated-result validation.
