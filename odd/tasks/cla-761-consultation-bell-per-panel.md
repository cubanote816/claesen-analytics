# CLA-761 — Consultation bell notification per panel

Backend only (this repo), branch `fix/cla-761-consultation-bell-per-panel`. Linear: CLA-761.
The "New Consultation Request" database notification must reach only the users of the lead's panel, link into that panel, show only in that panel's bell, and be written in each recipient's language.

## Specs

**S1 — Recipients by the lead's panel.** User: "la notificacion deberia entrar solo a bertels." A lead filed under a site notifies only active users who can open the lead in that site's panel (`canAccessPanel`, the panel's `EnsurePanelAccess` role rule, the resource's access rule; independent of `organizations.enforce`): for `electro-bertels` the Bertels organization's users plus `super_admin`; for `claesen-verlichting` the Claesen users with panel access (organization null or Claesen; not technician, project_manager or client) plus `super_admin`. Never `User::all()`.

**S2 — Link into the right panel.** User: "al hacer clic dice que la pagina no existe." The View action points to `ConsultationRequestResource` in the lead's panel (`/bertels/website/consultation-requests/{id}` for Bertels; the admin path for Claesen) and opens without a 404 for a recipient.

**S3 — One bell per panel, showing only its panel.** Decision: "Solo en la campanita de Bertels". The Bertels panel gets a database-notifications bell. Each bell lists only notifications that belong to its panel; a `super_admin` sees a Bertels lead only in the Bertels bell. Existing notifications without a panel marker keep showing in the admin bell only.

**S4 — Recipient's language.** Decision: "Sí, por destinatario". Title and body are rendered in each recipient's preferred locale (fallback: app locale), with nl and en strings present.

**S5 — No regression.** Other database notifications in the admin panel (e.g. AI alerts, campaign notifications) keep showing in the admin bell; existing intake, mail and access suites stay green.

## Tasks

| ID | Specs | Route | Commit |
|----|-------|-------|--------|
| T1 | S1–S5 | worker (context backstop), test-first | see `git log` (fix(website): … CLA-761) |
| T2 | S1–S5 | parent: review, focused suites, independent verify (item 2) | — |

## Log

**L1 — 2026-12-01, user (verbatim):** "todo funciono recivi el correo de acuse de recivo y la notificacion en backpffice el problema es que en lugar de llegar la notificacion a bertels llega a claesen en la campanita y al hacer clic dice que la pagina no existe. la notificacion deberia entrar solo a bertels."

**L2 — 2026-12-01, user decisions:** GO (ticket, implementation with tests, PR and merge that deploys); super_admin sees a Bertels lead "Solo en la campanita de Bertels"; language "Sí, por destinatario".

**L3 — 2026-12-01, diagnosis (explorer):** `Modules/Website/Services/ConsultationService.php:158-168` sends `Notification::make()->…->sendToDatabase(User::all())` with `ConsultationRequestResource::getUrl('view', …, panel: 'admin')`; strings frozen with `__()` in the app locale (`lang/en|nl/website.php:152-153`; nl body may be missing). Only `AdminPanelProvider.php:215-216` has `->databaseNotifications()`. Filament `DatabaseNotification` is `ShouldQueue`. `User::scopeInOrganization()` is a no-op while enforce is off; `User::canAccessPanel()` (`User.php:286-337`) is not. Panel ↔ site map: `config('organizations.panel_sites')`. No existing test covers this notification; precedent `CheckIntakeAbuseAlertsCommandTest.php:121-137`.

**L4 — 2026-12-01, T1 worker evidence:** RED: `ConsultationBellNotificationTest` 9 tests written first, 9 failed (old code sent `User::all()` with an admin link, no per-panel component/bell, English-only strings). GREEN: 9 passed (37 assertions). Related suites (ConsultationBell, ConsultationEmail, LeadInboxWorkflow, ConsultationEmailDelivery, IntakeSiteGuard, PublicSiteHardening, TurnstilePerSite, BertelsSidebar, ClaesenBaseline/*, BertelsPanelAccess, WebsitePanelSiteScoping, CheckIntakeAbuseAlerts, MaintenanceWorkOrderAuditNotification): 186 passed (871 assertions). No snapshot regenerated. Design: `ConsultationService::notifyPanelUsers()` resolves the panel from `organizations.panel_sites`, recipients = active users with `canAccessPanel(panel)` (fail closed + warning when no panel), marker `viewData.panel`, locale per recipient; `App\Livewire\DatabaseNotificationsPerPanel` filters each bell (admin also shows rows without marker); both panels use it. NOT verified: real browser, queue worker in production (Filament DatabaseNotification is queued; tests run sync), full test suite, pint on provider files.

**L5 — 2026-12-01, verifier fixes:** S1 wording changed to "users who can open the lead in that panel": the real access rule wins over the earlier wording (an active roleless Claesen user passed `canAccessPanel` but `EnsurePanelAccess` sent them to `auth.no-access`; a Bertels-org super_admin who cannot open the admin panel correctly gets no Claesen leads). Changes: `ConsultationService::userCanOpenLeadsIn()` (canAccessPanel + hasPanelAccess/no technician when the panel runs EnsurePanelAccess + panel site exists + policy viewAny when one exists, evaluated for the recipient explicitly) and `panelIdForSite()` (shared with reminders); failure log carries `consultation_request_id` + exception class only; `website:process-reminders` marks the notification with the lead's panel, adds a View action and renders in the user's locale (no panel → unmarked, admin bell). RED (before code): 5 of 16 tests failed (roleless/technician recipients notified, locale fallback test setup, reminder x2 had no panel marker, log carried message; mutation/isolation/null-org tests passed already = pinned existing behaviour). GREEN: ConsultationBellNotificationTest 16 passed; related suites (+ConsultationReminderCommandTest, AdminPanel/PanelAccess) 209 passed (997 assertions). No snapshot changed. Pint also reformatted the two provider files (style only). NOT verified: real browser, production queue worker, full suite; resource `viewAny` has no policy today so technician exclusion is an explicit rule in the service, not the resource. Follow-ups (out of scope): intake-abuse and export alerts are native non-Filament rows shown in neither bell (pre-existing); the reminders command still logs `$e->getMessage()`.

**L6 — 2026-12-01, parent:** the provider files were restored to main plus the 4 needed lines (`0a19a1bf`; Pint had reformatted them), and the related suites then passed 209 (997 assertions). Re-verification: S3, S4 and S5 PASS; S1 and S2 FAIL. With `organizations.enforce` on, a null-organization admin still received a Claesen lead and got a 403 on the link (`EnsureUserBelongsToPanelSite`). Fixed by applying the same rule in `userCanOpenLeadsIn`: when enforcement is on, a non-super-admin must belong to the panel site's organization. RED: the new test `test_with_enforcement_on_every_recipient_can_open_the_link` failed (1 notification, expected 0); after the fix every notified recipient GETs the stored link with 200. Related suites: 188 passed (889 assertions). Production runs with enforcement off, so behaviour there does not change.

