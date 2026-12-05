# CLA-789 — Security: laravel/framework 13.43.0 → 13.44.x (CVE-2026-142610)

- **Ticket:** CLA-789 (In Progress, urgent; blocks CLA-780 / PR #137). **Branch:** `fix/cla-789-laravel-security`. **Worktree:** `.worktrees/cla-789` (from `origin/main` b78f5022). Tests: `bin/wt-test`.
- **Why:** CI "Static checks" `composer audit --locked` fails on every PR and on main: CVE-2026-142610, "Laravel: Numeric validation can exhaust resources via extreme exponent input", affects `laravel/framework` `>=13.0.0,<13.44.1`. The lock has v13.43.0.

## Specs

User choice (verbatim, 2026-12-05): "Recomendado: ticket nuevo y lo hago yo".

- **S1** — Lock-only update of `laravel/framework` alone, to the lowest patched 13.44.x (`composer update laravel/framework --with "laravel/framework:~13.44.1"`, no `--with-dependencies`). No `composer.json` or app code change.
- **S2** — `composer audit --locked` clean; `composer validate --strict --no-check-publish` passes; the fix is present in vendor.
- **S3** — Independent verifier (dependency risk) reviews the lock diff and behaviour changes; the PR's CI validates the integrated result (same approach as CLA-781).

## Tasks

| ID | Specs | Route | Status | Commit |
|---|---|---|---|---|
| T1 | S1, S2 | parent — narrow update, audit, validate, locate the fix | done (L2) | — |
| T2 | S3 | verifier; CI | verifier unavailable (L3–L4); CI pending | — |
| T3 | all | handoff row, technical GO, commit, PR, merge (user OK) | pending | — |

Risk: item 5 (dependencies).

## Log

- **L1** (2026-12-05): advisory found on PR #137's CI. No ticket covered it; CLA-782 (a stale duplicate of CLA-781) was marked Duplicate.
- **L2** (2026-12-05): narrow update.
  - Only `laravel/framework` changed: v13.43.0 → v13.44.1 (`composer.lock` +6/−6).
  - `composer audit --locked`: "No security vulnerability advisories found." (exit 0). `composer validate --strict`: valid.
  - Fix located in vendor (upstream PRs #62589/#62590, GHSA-c25c-x5r7-2v5m). `ValidatesAttributes::ensureExponentWithinAllowedRange()` (`:3053`) now guards `multiple_of` (`:2055`), the field-based `gt`/`lt`/`gte`/`lte` comparisons (`:1424,1471,1518,1565`) and `getSize` (`:2915`).
- **L3** (2026-12-05): the independent verifier could not run. The subagent runtime failed: the extension path `~/.local/share/pi-node/node-v22.23.3-linux-x64/lib/node_modules/gentle-pi` does not exist (a tool install problem, outside the repo). Inline parent checks instead:
  - Lock diff: beyond version/refs/time, only laravel/framework's own `require-dev` changed (`jasonmccreary/double` ^1.1 → ^1.2.1), which does not affect installs.
  - App rules touched by the fix: only literal `gt:0` on `AiUsageCostsPage` (`:197,227,250`). The `->lt(`/`->lte(` hits in FieldOps/Performance services are Carbon/date comparisons, not validation (inferred from the call sites).
- **L4** (2026-12-05, user, verbatim): "Recomendado: seguir sin verificador". The inline checks (L2–L3) plus the PR's CI validate the change; `handoff.md` row added.
