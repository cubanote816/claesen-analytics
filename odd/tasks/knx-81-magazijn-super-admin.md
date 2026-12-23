# KNX-81 — Magazijn: every super_admin gets in

Branch `fix/knx-81-magazijn-super-admin` (from `main` after PR #208). Risk: item 2 (access boundary).

## Specs

- S1 — User, verbatim: "correccion un super_admin debe entrar." Context: a super_admin with the Claesen organization was kept out of Magazijn (API + bertels panel section) by `MagazijnAccess` and the API's `organization:electro-bertels` middleware. Now every active super_admin gets in, whatever their organization; any other Claesen user stays out; Electro Bertels active users with panel access keep their access.

## Tasks

- T1 — S1: `MagazijnAccess` super_admin shortcut, drop `organization:electro-bertels` from `magazijn.middleware`, tests (Claesen super_admin in on API, panel and guide; Claesen admin still out), route snapshot, README, guide en/nl, OpenAPI, CLAUDE.md, handoff. Inline. Commit: pending.

## Log

- L1 — User: "correccion un super_admin debe entrar. y otra pregunta ya la secciond megazijn esta en produccion?" — production answer: PR #208 deployed by deploy.yml (migrations applied); env still to configure.
- L2 — RED: MagazijnAccessTest/MagazijnPanelAccessTest/MagazijnDocumentationPageTest → 3 failed (the Claesen super_admin cases), 14 passed (incl. the new Claesen admin case).
- L3 — GREEN: Magazijn tests + MicrosoftAuthMagazijnApp + ClaesenBaseline + ModuleGuideCoverage = 234 passed (1090 assertions); route snapshot: only the 7 api/v1/magazijn lines lose `organization:electro-bertels`.
