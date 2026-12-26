# Production inventory

> Since CLA-718 (epic CLA-717). What runs in production, per module, and whether it has an
> in-app user guide. Update this file when a module ships, is switched on, or gets its guide.

## How production is deployed

- **Production is `main`.** Every push to `main` runs `.github/workflows/deploy.yml` on the
  self-hosted `prod` runner of `prod-priv-01`, which runs the **server copy**
  `/opt/claesen/scripts/deploy.sh main` (fresh release, `composer install`, `migrate --force`,
  PHP-FPM reload). The repo file `infrastructure/scripts/deploy.sh` only takes effect once an
  operator installs it there (CLA-662, CLA-880).
- **Read the `Deploy` step, not the run.** The `Verify deployment` step always fails (curl exit 7)
  and is a known false negative. A run counts as deployed when its `Deploy` step succeeded.
- `docs/pull-deployment.md` describes an older mechanism (`production-latest` release) that the
  workflow no longer uses.

**Last checked: 2026-11-20.** `origin/main` = `b540fb1f` (PR #87). `Deploy: success` on runs
44611632678 (PR #87), 44532932786 (PR #84) and 44292620336 (PR #78).

So "code deployed" below means "on `main`". A module can be deployed and still be switched off
by a flag, or be deployed and unused.

## Modules

Legend: **Live** = deployed, switched on, with evidence of real use. **Deployed** = on `main`,
no evidence of use found. **Off** = deployed but switched off by a flag.

| Module | Surfaces | Panel | Status | Evidence | Guide | Guide ticket |
| --- | --- | --- | --- | --- | --- | --- |
| Mailing | Campaigns, Email templates, messages, public tracking / unsubscribe / preferences | admin | Live | `handoff.md` (campaigns 21–23 sent in production; CLA-698 seen in production) | Yes (CLA-693) | — |
| Core | Users, Roles, Permissions, Activity log, Access analytics, login + Microsoft + MFA | admin, bertels | Live | `odd/tasks/release-trunk-to-main.md` L13, L26–L35 | Yes, admin panel, super admins only (CLA-719); CLA-814: new section «Assigning clients to a technician»; NL review pending (management) | — |
| Website | Projects, Announcements, Consultation requests, Media slots, site settings cluster; public `v1/website/*` API | admin, bertels | Live | `release-trunk-to-main.md` L30, L37; `handoff.md` CLA-705 (real request → CR-000002) | Yes, both panels (CLA-720); NL review pending (management) | — |
| Safety | Checklists, Inspections; mobile API `v1/*` for the Safety PWA | admin + PWA | Live (indirect) | `docs/ai/handoff-archive.md` (production commands 2026-06); field photos to Anthropic (CLA-577) | Yes, admin panel (CLA-721); NL review pending (management) | — |
| Intelligence / BI | Billing Guardian, Monthly billing control, Offer simulator, Mirror sync status, Project intelligence detail, BI config | admin | Deployed; Mirror live | `handoff-archive.md` (`intelligence:sync-mirror` in production); per-page use not proven | Yes, admin panel, super admins and admins (CLA-722); replaces `docs/billing-guardian-user-guide.md`; NL review pending (management) | — |
| FieldOps | 20 resources (9 catalogs), My work orders (technician), FieldOps SPA + API | admin + SPA | Live (backoffice, SPA) | `handoff-archive.md` (`service.claesen-verlichting.be` in production; CLA-496/497 verified in production) | Yes, admin panel (CLA-723; replaces `docs/luminaire-vision-identification-user-guide.md`; CLA-814: technician access; CLA-836: pole code/height_cm; CLA-866: work orders on poles and terrains, project manager planning in the field app, client visit notice); NL review pending (management) | — |
| Performance | Project insights, Projects, Employee insight; `v1/performance/*` | admin | Deployed | No evidence of use found | Yes, admin panel (CLA-724; screens badged DEMO); NL review pending (management) | — |
| Employee | Employees resource and pages, hours widget; `v1/employees` | admin | Live | `release-trunk-to-main.md` L8, L10 (widget fixed in the release) | Yes, admin panel (CLA-724, also covers the Cafca ERP data); NL review pending (management) | — |
| Cafca | ERP read-only pages (employees, projects); `v1/cafcas` | admin | Live | `release-trunk-to-main.md` L16 | Covered by the Employee guide (CLA-724): Cafca has no screens of its own | — |
| BertelsCafca | Console command `bertels:sync-cafca-mirror` (Electro Bertels' own CAFCA database, read only: active projects, clients, employees); no screens | — | Not deployed (CLA-838) | None yet; needs `DB_DATABASE_SQLSRV_BERTELS` and a `--dry-run` against the real server | Exempt: no screens (`docs/ai/module-guide-exemptions.json`) | — |
| Magazijn | API `v1/magazijn/*` (barcode lookup, search, stock counts, Excel export) and console command `magazijn:sync` (Electro Bertels' CAFCA stock, read only, to `magazijn_*`); office screens in the bertels panel (KNX-78): stock list with history, Excel export, correct a count, CAFCA sync status and «Sync now» | bertels | Not deployed (KNX-77, KNX-78) | Local only: `magazijn:sync` read 5280 articles from the real CAFCA Bertels (2236 EAN-13 in `stock.ref`, the barcode column since KNX-77 S12; to confirm with a real label scan); app login via KNX-79 | Yes, Bertels panel (KNX-78; guide in `Modules/Magazijn/docs/user-guide`, screens in `app/Filament/Bertels/Magazijn`); NL review pending (management) | — |
| Prospects | Prospects, Sync history, Sync dashboard | admin | Live | `handoff.md` CLA-660 (39 duplicates merged on production data) | No | CLA-725 (after the federation refactor) |
| Bertels users (`app/Filament`) | `/bertels` → Users | bertels | Deployed | On `main` (PR #84, #85); no evidence of use yet | Yes, Bertels panel (CLA-735; guide in `Modules/BertelsUsers/docs/user-guide`); NL review pending (management) | — |
| KNX staff (`app/Filament`) | `/bertels` → User Management → KNX staff (`knx_employees`: list, create, edit; no delete, deactivate with `active`; optional account and CAFCA link) | bertels | Not deployed (KNX-75) | None yet; visible with `KNX_ENABLED` off; Microsoft accounts cannot sign in to the KNX app (KNX-76) | Yes, Bertels panel (KNX-75; guide in `Modules/BertelsUsers/docs/user-guide`); NL review pending (management) | — |
| Guides & procedures (`app/Filament`) | ETS6 project archive guide | admin, bertels | Deployed | On `main` | Is itself a guide | — |
| Analytics | `POST v1/events` ingest only | — | Deployed, unused | No frontend sends events (CLA-229) | Out of scope | — |
| Knx | `v1/knx/*`, `/bertels/knx` | bertels | Off | `KNX_ENABLED` absent in production → routes 404 (`release-trunk-to-main.md` L13, L27) | Out of scope | — |
| Opportunities | Kansen (opportunities), Commercial preferences, Works awards, Belgische markt; tender ingestion (TED, TenderNed, NRW, Germany, BOSA) and weekly digest | admin | Live | User, 2026-12-07 (real users); merged via CLA-773 PR2–PR6 | Yes, admin panel, super admins and admins (CLA-796); NL review pending (management) | — |

## Flags that switch features off

Defaults read from config files, not from `.env`:

| Flag | Default | Effect |
| --- | --- | --- |
| `KNX_ENABLED` | `false` (`Modules/Knx/config/config.php`) | KNX routes and navigation |
| `ORGANIZATIONS_ENFORCE` | `false` (`config/organizations.php`) | Multi-company enforcement |
| `WEBSITE_RETENTION_ENABLED` | `false` (`Modules/Website/config/config.php`) | Website data retention |
| `STATIC_SITE_REBUILD_ENABLED` | `false` (`config/static_site.php`) | Static site rebuild trigger; production value unknown |

## Known gaps

- The FieldOps client portal (`client.claesen-verlichting.be`) is not provisioned (`docs/ai/known-risks.md`).
- `mailing:parse-bounces` fails in production: the `bounces@` mailbox returns 404.
