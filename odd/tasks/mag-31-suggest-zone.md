# MAG-31 — Magazijn: autocomplete gives priority to the products of the zone I count

Backend (claesen-analytics, branch `feat/mag-31-suggest-zone` from `main`, worktree `.worktrees/mag-29`) + app (`electro-bertels-magazijn`, branch `feat/mag-31-suggest-zone`, worktree `/tmp/ebm-mag-29`). Linear MAG-31. The same document lives in both repos. Builds on MAG-29 (`odd/tasks/mag-29-search-suggest.md`).

## Specs

- S1 — User, verbatim: "una mejora para el auto completado si un usuario resevo una zona o esta contando una zona en particular en las sugerencia de autocompletado darle prioridad a los productos de esa zona o sea que aparescan an las primeras posisiones"
- S2 — User decision, verbatim: "GO: coincidencia exacta primero, después mi zona".
- S3 — Backend `GET /api/v1/magazijn/products/suggest?term=&zone=` (`Modules/Magazijn/Services/ProductAutocomplete.php::suggest`, controller `ProductController::suggest`): new optional `zone` (nullable string, max `Zones::MAX_NAME`, trimmed; same validation as `products?zone=`). Order: (1) exact match on reference / cafca_id / barcode (today's rank 0), whatever its zone; (2) products whose zone (`Zones::zoneSql()`, compared like `products?zone=` does) equals `zone`, in today's order (rank 1..5, then reference, id); (3) all other matches in today's order. Matching (which products qualify), the cap of 8, active-only, mirror-only (never CAFCA) and the response shape do not change. Without `zone`, empty `zone`, or a zone no product has: exactly today's order. A `zone` longer than the max → 422 (`errors.zone`).
- S4 — Backend tests through the public HTTP interface (`Modules/Magazijn/tests/ProductAutocompleteApiTest.php`): zone products come before other-zone products of a better rank (e.g. a name match in my zone before a reference-prefix match elsewhere); an exact match outside my zone stays first; within the zone group today's order holds; app-location zone (`app_warehouse` when no CAFCA position) counts; no zone / unknown zone = previous order (existing tests stay green unchanged); cap 8 with more than 8 zone matches; zone too long → 422; CAFCA never queried. OpenAPI (`docs/api/magazijn-v1-openapi.yaml`, the `zone` query parameter) + user guide en+nl (`Modules/Magazijn/docs/user-guide/{en,nl}.md`, section `{#app-autocomplete}`: the products of the zone you count come first, after an exact match) + `Modules/Magazijn/README.md` API row.
- S5 — App: `suggestProducts(term, zone?, signal?)` sends `zone` only when non-empty; the query key includes the zone; Find ("Naam, referentie of ID") and Scan (typed barcode) pass `useZone().zone` (empty = none, e.g. guest without zone). Mock (`src/api/mock.ts` + `src/lib/suggest.ts` `rankSuggestions`) applies the same S3 order using the demo product zone (the mock's zone of a product, as `products?zone=` in the mock does). Tests: vitest for the ranking with zone (exact first, zone group, others, no zone = unchanged), real client sends `zone` only when set, e2e in the mock: with a zone picked ("Ik tel: …"), a typeahead lists a product of that zone before another zone's product. App docs `README.md` + `docs/BACKEND-API-MAGAZIJN.md`.

## Tasks

- T1 — Backend S3–S4. Route: worker. Commit: dd9b02aa. Evidence: ProductAutocompleteApiTest RED 6 failed → 37 passed; OpenApiContract 3, MagazijnDocumentationPage 2, ModuleGuideCoverage 52 passed.
- T2 — App S5. Route: worker. Commit: app 1cc9529 (vitest RED 7 → 230 passed, e2e 38 passed, build OK).

## Log

- L1 — User (2026-12-29), verbatim: "el auto completado y la sugerencia de marca funcionan como se esperaba. una mejora para el auto completado si un usuario resevo una zona o esta contando una zona en particular en las sugerencia de autocompletado darle prioridad a los productos de esa zona o sea que aparescan an las primeras posisiones"
- L2 — User decision (2026-12-29): "GO: coincidencia exacta primero, después mi zona".
- L3 — Environment: WSL memory is tight; backend workers run only focused test files, one at a time, with timeout. The app's GitHub Actions are blocked by billing: the app is deployed manually on prod-priv-01 (`bash /srv/www/magazijn/deploy.sh main`). Backend first.
