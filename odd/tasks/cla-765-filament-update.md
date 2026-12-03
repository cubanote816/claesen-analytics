# CLA-765 — Filament 5.10.3 → 5.12.3 security update

Linear CLA-765 · PR cubanote816/claesen-analytics#117 · branch `chore/filament-security-update`.

## Log

### L1 — 2026-12-01, browser smoke

Real headless Chromium (Playwright 1.x, scripts in `/tmp/cla765-smoke/`, outside the repo) against the local Sail stack
(http://localhost:8001, vendor updated to Filament 5.12.3). Screenshots (full page): `/tmp/cla765-smoke/shots/`.
No data created, edited or deleted (create pages opened, never saved; search box emptied afterwards).

Deviations / notes:
- Mailpit stayed empty: the MFA mail is queued (`QUEUE_CONNECTION=database`) and no queue worker runs in the container
  (137 pending jobs, left untouched on purpose). The 6-digit code was read (read-only) from the pending
  `VerifyEmailAuthenticationWithBrand` job row via tinker instead of Mailpit.
- `qa.bertels@electro-bertels.test` does not exist in the local DB ("Onjuiste inloggegevens"). The Bertels panel was tested
  with `qa.backoffice@claesen-verlichting.test` (super_admin, access to both panels per docs/qa-test-users.md).
- Consultation Requests list was empty on both panels, so the "New" create page was opened (not saved).

#### Panel Claesen admin (`/`, qa.backoffice@claesen-verlichting.test)

| Step | Result | Details |
|---|---|---|
| a. Login + MFA + dashboard | PASS | login GET 200; dashboard 200, title "Dashboard - Claesen Outdoor Lighting", no error text. `shots/admin-a-dashboard.png` |
| b. Notifications bell | PASS | bell exists; slide-over opens ("Geen meldingen"). `shots/admin-b-bell-open.png` |
| c. Website → Consultation Requests | PASS | list 200 (0 rows) `shots/admin-c-list.png`; create page 200 `shots/admin-c-create.png` |
| d. Livewire round-trip | PASS | search "zzqa" → livewire POST 200, table re-rendered `shots/admin-d-search.png`; filter dropdown opened/closed `shots/admin-d-filter-open.png` |
| e. Theme + sidebar | PASS | light↔dark toggle works `shots/admin-e-theme1.png`, `admin-e-theme2.png`; sidebar collapse/expand works `shots/admin-e-collapsed.png`, `admin-e-expanded.png` |

Console errors: none. Failed requests / 5xx / Livewire errors: none, except one `net::ERR_ABORTED` on
`/livewire-*/update` during step c, caused by the script navigating away while a request was in flight (not an app error).

#### Panel Electro Bertels (`/bertels`, qa.backoffice@claesen-verlichting.test)

| Step | Result | Details |
|---|---|---|
| a. Login + MFA + dashboard | PASS | login GET 200; dashboard 200, title "Dashboard - Electro Bertels", no error text. `shots/bertels-a-dashboard.png` |
| b. Notifications bell | PASS (recorded) | no bell in topbar on this branch (expected). `shots/bertels-b-nobell.png` |
| c. Website → Consultation Requests | PASS | `/bertels/website/consultation-requests` 200 (0 rows) `shots/bertels-c-list.png`; create 200 `shots/bertels-c-create.png` |
| d. Livewire round-trip | PASS | search → livewire POST 200 `shots/bertels-d-search.png`; filter open/close `shots/bertels-d-filter-open.png` |
| e. Theme + sidebar | PARTIAL | theme toggle works `shots/bertels-e-theme1.png`, `bertels-e-theme2.png`; no sidebar collapse button exists in this panel (N/A) |

Console errors: none. Failed requests / 5xx / Livewire errors: none.

Outcome: no regression observed after the Filament 5.12.3 update on either panel.

### L2 — 2026-12-01, CI fixes (run 46737830293)

**Root cause (CurrentPageTest, 4 tests).** Livewire 4.4.10 hardened `PersistentMiddleware` (`vendor/livewire/livewire/src/Mechanisms/PersistentMiddleware/PersistentMiddleware.php:47-115,175-196`): on the update route a snapshot must carry `memo.origin` (equal to the request's scheme+host) and `memo.route` (equal to `{uri, domain}` of the route matched from `memo.path`/`memo.method`), otherwise it aborts 404 before components hydrate. The test's re-signed snapshots only overrode `path`/`method`, so origin/route described the Livewire::test render and every update was 404'd (probe never hydrated, `$seen` was `[]`). Our implementation (`CurrentPage`, `VerifiedLivewirePage`) is unchanged and still correct; Livewire now additionally cross-checks the page we read.
**Fix.** Test helper `snapshot()` now adds `origin` and `route` consistent with the claimed page (explicit memo keys still win). No assertion weakened.
**Route snapshot (RouteInventorySnapshotTest).** Regenerated: only 2 lines changed, `filament.exports.download` and `filament.imports.failed-rows.download` gained `AuthenticateDownload` middleware (`vendor/filament/actions/routes/web.php:10`), from the Filament security update itself (download routes now authenticate). Livewire route lines unchanged.
**RED/GREEN.** RED: CurrentPageTest 4 failed/2 passed (`[]` vs `[true]`...), Livewire 404 traced to PersistentMiddleware.php:115. GREEN: 6 passed. RouteInventorySnapshotTest 2 passed after regeneration.
**Suites.** `--filter='CurrentPage|ClaesenBaseline|Guides|Documentation|PanelAccess|BertelsSidebar|AuthLayout|MultiFactor|Mfa|Livewire|Export|Import'`: 296 passed (1675 assertions).
**Not verified.** Full suite not rerun; some fail-closed memo variants (empty path/method, missing keys) are now rejected by Livewire (404) before reaching CurrentPage, so only the unmatched-route case still exercises our own fail-closed branch end to end (the two direct unit-style tests cover the rest). Real-browser check of download routes with AuthenticateDownload not done.
