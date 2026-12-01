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
