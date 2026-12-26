# MAG-25 — Magazijn: central inventory start date, clickable zones, «Bekijken» in the app, «Guest (BB)», resizable columns

Backend (claesen-analytics, branch `feat/mag-25-inventory-start` from `main`) + app (`electro-bertels-magazijn`, branch `feat/mag-25-inventory-start`). Linear MAG-25.

## Specs

- S1 — User, verbatim: "las columna has que se puedan ajustar su ancho. en lugar de poner Guest of Bert Bertels (BB) pon Guest (BB). justificame los porciento de los contado cuando nosotros solo hemos modificado un producto en forma de test … cada zona deveria de ser clicleable para poder ver que sea ha hecho y que falta. esta funcionalidad tambien llegara a la app de frontend? done se puede ver que trabajo falta hacer por zonas?"
- S2 — Decisions (verbatim choices): "Fecha de inicio en el panel (recomendado)"; guest label "Panel y app (recomendado)"; "Sí, \"Bekijken\" sin reservar (recomendado)".
- S3 — Inventory start date: one setting «Inventaris sinds» (date, nullable) the office sets in the panel (Warehouse > Zones header action, and shown there), stored in our DB (settings row/table; audited who/when). It is the DEFAULT «Counted since» for: panel Voorraad (filter preset), panel Zones (filter preset), and the app (API `GET me` or `summary` exposes `inventory_since`; the app uses it when the user has not chosen a date on the device; the device choice still wins; "Datum wissen" goes back to the central date, and an explicit "Alles" option means all time). Empty setting = today's behaviour.
- S4 — Guest label: the backend label used in the panel and in API `by` fields (last_counted.by, zones claim.by / last_counted.by, panel columns) becomes «Guest (LOGIN)» (en) / «Gast (LOGIN)» (nl) / fr «Invité (LOGIN)» / de «Gast (LOGIN)». The app's own guest banner keeps «Gast van NAME (LOGIN)». `last_counted.mine` logic unchanged.
- S5 — Panel Zones: each row is clickable → Voorraad filtered by that zone (new Stock filter `zone`, same zone rule as MAG-24: shown warehouse) keeping the Counted since value; Stock shows the active zone filter as a removable indicator.
- S6 — Resizable columns on every Bertels table that uses the B1 pattern (BertelsTablePage: New products, Stock, Archive, Aanvullingen, CAFCA sync, Zones): drag a handle on the header edge; min width so no column collapses; widths stored per table in the browser (localStorage); double-click the handle resets; works in dark/light; CSS scoped `body.fi-panel-bertels`, no Vite theme (plain JS/Alpine in a Blade view hooked only in the Bertels panel). Sorting clicks must still work.
- S7 — App «Bekijken»: in the zone picker each zone has "Bekijken" (read-only: no claim) next to "Ik tel hier" (claim, as today). Bekijken shows the zone's list with tabs "Te tellen" / "Geteld" (who/when per item) and its progress, and a "Ik tel hier" button to start counting (claims). Uses `GET products?zone=` (no claim needed — confirm it does not require a claim).
- S8 — Docs: guide en+nl, OpenAPI, app docs.

## Tasks

- T1 — Backend S3–S6, S8. Route: worker. Commit: MAG-25 backend commit (see git log). Evidence: RED InventorySinceTest 13, ResizableColumnsTest 7 failed → final set 791 passed + 1 fixed (CandidateGuestAttributionTest label) 4 passed. Browser check NOT run (dev DB has non-additive pending FieldOps migrations; parent declined migrating it).
- T2 — App S3 (app side), S4, S7 (+ app docs). Route: worker. Commit: app ecdec06; vitest 193, e2e 55 (zone specs 3×), build OK.

## Log

- L1 — Request, percentage explanation (no Counted since = any count ever; January 2026 CAFCA inventory 2,299 articles) and decisions (2026-12-26), S1–S2. MAG-24 in production (backend 3e10c67d, app 62de306e; «Geteld sinds» datetime fix c730d482).
