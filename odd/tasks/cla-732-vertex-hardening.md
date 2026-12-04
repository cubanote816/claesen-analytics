# CLA-732 — Vertex/Gemini hardening (shared Intelligence code)

This hardens every Bearer call to Vertex AI: no redirects, a single shared HTTP entry point, a runtime residency warning, and sanitized logs. It also pins the EU residency test to europe-west1 (CLAUDE.md rule 12).
- Branch: `feature/opportunities`.
- Origin: the CLA-727 independent verification.
- No push, no deploy.

## Specs

- **S1** — Scope, user's choice verbatim: "Centralizar los 7 consumidores (Recomendado)".
  - One shared Vertex HTTP helper in Intelligence. It never follows redirects and validates the URL.
  - All seven consumers use it:
    - Performance `AuditProjectService`, `TechnicianAnalysisService`;
    - Intelligence `GeminiService`, `BudgetAssistantService`, `MaterialIntelligenceService`, `GenerateBudgetSimulationJob`;
    - Opportunities `GeminiStructuredClient`.
- **S2** — Runtime behaviour when `GEMINI_API_URL` is not europe-west1, user's choice verbatim: "Solo registrar una advertencia". The call still goes out, and a warning is logged.
- **S3** — Rule 12 (CLAUDE.md): "Gemini solo se llama vía Vertex AI en una región UE — `europe-west1`". `GeminiEuResidencyTest` must accept only `europe-west1`: not `europe-west2` (London) and not `europe-west6` (Zurich).
- **S4** — Sanitized logging:
  - `GoogleServiceAccountAuthService` logs only the HTTP status of a failed token exchange, never the body.
  - `GeminiStructuredClient` stores no `getMessage()` text in `error_summary`.
- **S5** — The strict fail-closed guard of `opportunities:evaluate` (CLA-727) stays unchanged. The parent stated this in the plan, and the user gave "go".
- **S6** — Token protection, user's choice verbatim: "Bloquear la llamada sin mandar el token (Recomendado)".
  - If `GEMINI_API_URL` is not `https`, or its host is not a `*-aiplatform.googleapis.com` host (with no userinfo and no port), the call is refused before any request carrying the Bearer is sent.
  - S2 still holds for a valid Google HTTPS host in the wrong region (e.g. us-central1): warn only.
- **S7** — Sanitize the remaining consumer logs, user's choice verbatim: "Sí, en este mismo ticket (Recomendado)".
  - The six consumers log only the HTTP status and the exception class, never response bodies or exception messages: `GeminiService`, `GenerateBudgetSimulationJob` (including what it caches), `AuditProjectService`, `TechnicianAnalysisService`, `BudgetAssistantService` and `MaterialIntelligenceService`.

## Tasks

| ID | Specs | Route | Commit |
|---|---|---|---|
| T1 ✅ `VertexGeminiHttp` (withToken + withoutRedirecting; endpoint() with residency warning) + the 7 consumers migrated + a source guard test | S1, S2 | worker | `1341b3a6` |
| T2 ✅ `GeminiEuResidencyTest` pinned to europe-west1 | S3 | worker | `9ef04292` |
| T3 ✅ Sanitized token-exchange log + `error_summary` | S4 | worker | `1341b3a6` |
| T4 ✅ Block unsafe endpoints (S6) + sanitize six consumer logs (S7) + harden the source guard and residency test + fix docs | S1, S3, S6, S7 | worker | `7aac09aa` |
| T5 ✅ Validate before the token; non-2xx is a failure; residency/guard gaps; docs | S1, S3, S6 | worker | `db481d38` |

## Log

- **L1** (2026-11-20) — The CLA-727 second verification found three issues in shared Intelligence code:
  - raw token-exchange body logged;
  - Bearer POST following redirects;
  - `GeminiEuResidencyTest` accepting `europe-*`.
- **L2** (2026-11-26) — The parent's exploration found 7 Bearer-to-Vertex consumers, all using the same pattern: `config('services.gemini.url')` + `getAccessToken()` + `Http::withToken($token)->post($url, …)`. User answers: S1, S2.
- **L3** (2026-11-26) — The user's "go" on the final plan (helper, 7 consumers, guard test, pinned residency test, sanitized logs; the evaluate guard stays strict).
- **L4** (2026-11-26) — T1–T3 are committed (`1341b3a6`, `9ef04292`). Suites: Intelligence 214/214, Performance 5/5, Opportunities 751/751. The pint debt in the 6 legacy consumers predates the change, verified on HEAD copies.
- **L5** (2026-11-26) — Independent verification (item 2): **FAIL**. S2, S4 and S5 PASS; S1 and S3 PARTIAL.
  - **Source guard bypassable:** nested `config('services.gemini')['url']`, concatenated keys, hardcoded URLs and `routes/` are not scanned.
  - **Residency test:** it can match `/locations/europe-west1/` in a query while the path names west2, and the source scan misses `http://` hosts.
  - **Docs:** `module-contracts` still says to always use `GeminiService` and overstates the guard.
  - **High:** warn-only still sends the Bearer to a non-Google host or over http.
  - **High:** pre-existing raw logs remain in the six consumers.
  - The user's answers to the two High items are S6 and S7 above.
- **L6** (2026-11-26) — T4 committed in `7aac09aa`. Suites: Intelligence 299, Performance 5, Opportunities 758. The exception was moved to its own PSR-4 file.
- **L7** (2026-11-26) — Verification of `7aac09aa`: **FAIL**.
  - The Vertex Bearer is never sent to an unsafe host. S2, S4, S5 and S7 PASS.
  - **MAJOR:** `GeminiService` and `GeminiStructuredClient` fetch the OAuth token before validating the endpoint. The exchange goes to Google's `token_uri`, not the unsafe host, but it is an extra outbound call, and an auth exception can escape the fallback.
  - **Minor:** a 3xx is parsed as success, newly reachable because redirects are no longer followed.
  - **Minor:** the residency test's multi-argument `isset` accepts an explicit `:443`.
  - **Minor:** the source guard misses direct `env('GEMINI_API_URL')`, and the credential-path exemption is global.
  - **Docs:** `CLAUDE.md:112` reads as blanket warn-only, and `known-risks:19` overstates the scan.
  - T5 is the last bounded correction round. One final verification follows it.
- **L8** (2026-11-26) — T5 committed in `db481d38`. Suites: Intelligence 337/337, Performance 5/5, Opportunities 765/765; pint clean on owned files.
  - Final independent verification: **PASS WITH NOTES**. S1–S7 are met, and the four L7 findings are fixed or partially fixed with minor test-precision notes.
  - The `known-risks` overstatement was fixed in the closing commit.
  - Follow-up **CLA-737** (Backlog) holds the remaining notes:
    - pre-existing OAuth transport exceptions escaping consumer catches;
    - the residency segment count;
    - the guard exemption matching on joined text.
  - No fourth correction round, per the bounded-correction rule.
- Note: production `GEMINI_API_URL` is still `us-central1`. Moving it is a separate operational action and is not part of this feature.
