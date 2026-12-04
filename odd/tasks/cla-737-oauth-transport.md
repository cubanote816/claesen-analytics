# CLA-737 — OAuth transport failures and guard precision (follow-up to CLA-732)

Closes the notes from the CLA-732 final verification (PASS WITH NOTES), plus one log the parent found while planning. Branch `feature/opportunities`. No push, no deploy.

## Specs

- **S1** — A transport failure of the token exchange must not escape. In `GoogleServiceAccountAuthService::getAccessToken()`, a `Throwable` from the token `post` (e.g. `ConnectionException`) is caught. Only the exception class is logged, never the message, and the method returns `null`. All 7 consumers then fall into their existing "no token" fallback. A `null` is not cached, so the next call retries.
- **S2** — The "service account file missing or unreadable" log must not include the credentials file path. Log only whether the path is configured.
- **S3** — `GeminiEuResidencyTest` must count real path segments: a path such as `/v1/projects/p/locations/locations/europe-west1/...` (two adjacent `locations` segments sharing a slash) must be rejected.
- **S4** — In `VertexGeminiSourceGuardTest`, the credential-path exemption is evaluated on the original source text, before literal joining. A concatenated key such as `config('services.gemini.' . 'service_account_path')` is flagged, even in the auth service.
- **S5** — User's GO, verbatim: "gogo" (on the parent's 4-point plan of 2026-11-27).

## Tasks

| ID | Specs | Route | Commit |
|---|---|---|---|
| T1 ✅ Token-exchange transport catch + path-free log | S1, S2 | worker | `076cc9e7` |
| T2 ✅ Residency segment count + guard exemption on original text | S3, S4 | worker | `3ed02eef` |
| T3 ✅ Contain every failure inside `getAccessToken()` (cache write included) | S1 | worker | `2e4a5960` |

## Log

- **L1** (2026-11-26) — CLA-732 final verification notes:
  - OAuth transport exceptions escape consumer catches (pre-existing);
  - the residency test misses adjacent `locations` segments;
  - the guard exemption matches on joined text.
- **L2** (2026-11-27) — While planning, the parent found that the missing-file log includes `['path' => $path]`. Plan presented; user answered "gogo".
- **L3** (2026-11-27) — T1 and T2 committed. Suites: Intelligence 347, Performance 5, Opportunities 766.
  - The worker found that `Cache::remember` writes a `null`, but `get()` treats it as a miss, so a failed token is never served from cache.
  - The proposed `/locations/locations/` case was already rejected by the path shape; the case that really slipped through is a project named `locations`.
- **L4** (2026-11-27) — Independent verification: **FAIL**. S2–S4 PASS; S1 PARTIAL. Two pre-existing Medium findings in `getAccessToken()`:
  - **Cache write outside the catch:** the default cache store is the database, and a failed write raises a `QueryException` that interpolates the serialized token.
  - **Other throws escape the consumers' fallbacks:** a file-read warning that can include the path, an invalid PEM (`ErrorException`), and mistyped credential fields or an array `access_token` (`TypeError`).
  - Both fall under S1's intent: an auth failure must not leak and must not escape. T3 is one bounded correction round, and a single final verification follows it.
- **L5** (2026-11-28) — T3 committed in `2e4a5960`. Suites: Intelligence 353, Performance 5, Opportunities 766.
  - **RED was weak for the 3 cache tests:** before the fix they failed with `BadMethodCallException`, because the old code called `Cache::remember`, which the mock does not define, not because the rule failed. The final verifier judged that the current tests do enforce the rule.
  - **Final verification: FAIL**, on one new MEDIUM: the `Log::error` calls sit outside any catch, so a failing log sink can escape `getAccessToken()`. It is an availability issue, not a leak (log arguments are fixed).
  - Both previous findings are fixed for every non-logger path. S2–S4 PASS; CLA-732 holds.
  - The docs (`known-risks`, `module-contracts`) were corrected so they no longer overstate the containment.
  - Correction budget exhausted; open decision for the user.
- **L6** (2026-11-29) — User answer: "1". Read as the parent's recommendation for decision 1: accept the logger-failure limit as documented and close CLA-737. `known-risks.md` was updated to "aceptado". The ticket is closed.
- Out of scope: moving production `GEMINI_API_URL` to europe-west1 (a remote operation on prod-priv-01).
