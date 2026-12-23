# CLA-868 — Maintenance page during deploy: no Livewire modal, panel branding

Branch to create from `main` when the worktree is free: `fix/cla-868-maintenance-page`. Merge authorized tonight once CI is green (user, 2026-12-23).

## Specs

- S1 — User, verbatim: "tambien corrige como se ve la web cuando se esta haciendo el deploy" + screenshot: on `backoffice.claesen.local/bertels/users/create` during a deploy, the maintenance page ("SCHEDULED MAINTENANCE · Lights back on in a few minutes." with the Claesen logo, "Started 01:16", "Next automatic check 9 s") is rendered INSIDE a box on top of the Filament panel.
- S2 — Cause (parent analysis): deploys run `php artisan down --refresh=15 --secret=…` without `--render` (`infrastructure/scripts/deploy.sh:24`, `deploy.sh:11`), so every request gets the 503 from `resources/views/errors/503.blade.php` (rendered per request; texts in `lang/*/errors.php`). A Livewire/Filament background request receives that HTML 503 and Livewire shows it in its error modal.
- S3 — Fix 1: when a Livewire request fails with 503, reload the whole page (`window.location.reload()` via a `Livewire.hook('request', …)` fail handler with `preventDefault()`), so the full maintenance page shows and its own refresh brings the user back to the same URL. Registered for every Filament panel (admin and bertels) through a render hook or the shared JS, without changing other error behaviour (other statuses keep Livewire's default handling).
- S4 — Fix 2: `errors/503.blade.php` shows the brand of the panel/site the request belongs to: requests under `/bertels` (or with a Livewire/Referer coming from `/bertels`, or the bertels panel site host) use the Electro Bertels brand (`config('organizations.login_brand.electro-bertels')`: logo, accent, alt); everything else keeps today's Claesen brand. No secrets or user data on the page; it must render without a database (maintenance can happen mid-migration) — use only config and the request.
- S5 — Tests: 503 page in maintenance for `/bertels/...` shows the Bertels logo/alt and not Claesen's; for `/` shows Claesen; the Livewire reload hook is present in both panels' rendered HTML; the 503 view renders when the DB is unavailable (or at least performs no queries).

## Tasks

- T1 — S3–S5. Route: worker. Commit: CLA-868 commit (see git log). Evidence: RED 3/7 → GREEN 7/7; tests/Feature/Maintenance + ClaesenBaseline + BertelsUserManagementTest = 133 passed (654 assertions); snapshots unchanged.

## Log

- L1 — User request + screenshot (2026-12-23 night).
