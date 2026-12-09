# Mailing: manual bounce suppression and List-Unsubscribe

Bounce mailbox reading cannot be automated yet (no M365 read permission), so bounced addresses are suppressed by hand.
Branch `feat/mailing-manual-suppression` (worktree `.worktrees/mailing`), based on origin/main 2f3b31e8.

## Specs

- **S1** (production, parent only) — "para la lectura automatica necesitamos hacer configuraciones em m360 que un no tenemos permiso de momento debemos hacerlo manual para que en produccion no se evien mas correo a esas direcciones que reboraron". The user chose: "Te paso las direcciones y las bloqueás". The two addresses that bounced on today's campaign go into `mailing_suppression_list` with reason `hard_bounce`. After that, no campaign sends to them, because `ExecuteCampaignJob` checks `SuppressionService::isSuppressed()` per address.
- **S2** — "Botón 'Suprimir dirección' en Filament" (user's selection; the option text was "Acción manual para bloquear una dirección (hoy no existe)").
  - **S2a. Page.** A Filament page in the Mailing navigation group lists `mailing_suppression_list` with these columns: email, reason, campaign, notes, suppressed at, suppressed by. The list is searchable by email.
  - **S2b. Action.** A header action "Suppress address" opens a form:
    - email: required, valid email;
    - reason: `hard_bounce` (default), `spam_complaint` or `manual`;
    - source campaign: optional;
    - notes: optional.
  - **S2c. Save.** The action calls `SuppressionService::suppress()` with the current user as `suppressed_by`. The address is stored trimmed and lowercased, and `isSuppressed()` returns true for it afterwards.
  - **S2d. Downgrade blocked.** Changing a permanent reason to a non-permanent one (`DomainException`) shows a danger notification. The existing row stays unchanged.
  - **S2e. Access.** Only `admin` (`CampaignPolicy::manageSuppressions`) and `super_admin` can see the page or run the action. Any other role gets 403.
  - **S2f. Out of scope.** Lifting a suppression (the docs reserve this for super_admin, and it was not requested).
- **S3** — "List-Unsubscribe por envío MIME" (user's selection). Research showed that MIME sending does not deliver it (L3). The goal stays the same: campaign mail that carries `List-Unsubscribe` must reach the recipient with that header.
  - **S3a. Extended property.** `MicrosoftGraphTransport` maps the Email's `List-Unsubscribe` header to Graph `message.singleValueExtendedProperties` `[{id: "String 0x1045", value: <header value>}]` (MAPI PidTagListUnsubscribe). Exchange emits that property as the `List-Unsubscribe` header.
  - **S3b. No change for other mail.** A mail without `List-Unsubscribe` (password reset, activation, notifications) produces exactly the same payload as before.
  - **S3c. Known limitation.** Graph cannot deliver `List-Unsubscribe-Post` at all. This is documented in `docs/Mailing/mailing-platform-master.md`; the code does not send it.

## Tasks

- **T1** — S1. Route: parent, production. Status: waiting for the user (the two addresses and production access). Commit: n/a.
- **T2** — S2a-S2f. Route: worker, then parent. Done. RED observed with `.env` linked: email `"  Bounce@Example.COM "` failed validation; fixed with `->trim()`. Guide en/nl gained a "Suppression list" section, and `ModuleGuideCoverageTest` gained the anchor `action-suppression-list-page-suppress`.
  - GREEN: `bin/wt-test` Mailing suite + guide tests gave 493 passed. The 17 failures were caused only by the missing Vite manifest in the worktree. After `npm ci && npm run build`, those tests plus the guide tests gave 111 passed. Commit: see the git log entry for `feat(mailing): add manual suppression list page`.
- **T3** — S3a-S3c. Route: worker, Risk item 3 (shared transport). Commits: 139606eb (fix), ad02b093 (pipeline test); delivered in their own PR (branch fix/mailing-list-unsubscribe-graph).
  - Done: unit and transport tests green (15 tests, `MicrosoftGraphTransport*Test` + `AlwaysToConfigTest`).
  - DB-backed `GraphTransientRetryTest` and `ListUnsubscribeTest` are green (`bin/wt-test`).
  - Pending: one real test send to confirm that Exchange emits the `List-Unsubscribe` header.
  - The independent verifier could not execute (linked worktree unsupported); statically it found no defect.

## Log

- **L1** (2026-12-07, user): "si ya estas en el worktree de mailing el problema es que aun no he automatizado la lectura del buzon para los correos que revotan no volver a enviar campana a esos buzones y proteger la reputacion del dominio y hoy se ha lanzado una campana y tenemos dos revotes de correo"
- **L2** (user answers):
  - Mailbox: "para la lectura automatica necesitamos hacer configuraciones em m360 que un no tenemos permiso de momento debemos hacerlo manual para que en produccion no se evien mas correo a esas direcciones que reboraron".
  - Today's bounces: "Te paso las direcciones y las bloqueás".
  - Scope: "List-Unsubscribe por envío MIME", "Botón 'Suprimir dirección' en Filament".
- **L3** (2026-12-07, research): MIME sending through Graph does not deliver custom headers.
  - Graph strips custom headers from MIME sendMail: Microsoft Q&A 1857727, and Q&A 1600030, which also says List-Unsubscribe-Post was missing on MIME send.
  - JSON `internetMessageHeaders` accepts only `x-` names.
  - `List-Unsubscribe` is delivered through the extended property `String 0x1045`: Q&A 2128545, and redaxo/core commit 4673194.
  - Nobody has found a way to send `List-Unsubscribe-Post` through Graph.
  - Decision: S3 uses the extended property instead of MIME. It achieves the same goal with less risk, and the JSON path for other mail stays unchanged.
- **L4** (exploration facts):
  - `mailing:parse-bounces` already exists. It reads unread inbox mail of `MAILING_NDR_INBOX`, so it must never point at a mailbox people use.
  - `MicrosoftGraphTransport::getPayload()` drops every header today, including `X-Mailing-Token`. Fixing that was not requested; it is a candidate follow-up.
  - `SegmentResolverService` excludes suppressions by `prospect_id` only, so manual rows with a null prospect are skipped by the send job only, not hidden from the audience count.
  - Tests in a worktree run with `bin/wt-test` (CLAUDE.md #14).
