# MAG-23 — Magazijn: «laatst geteld» from our base and CAFCA, «Geteld sinds» filter, CAFCA quantity in the list, last movement

Backend (claesen-analytics, branch `feat/mag-23-last-counted` from `main`) + app (`electro-bertels-magazijn`, branch `feat/mag-23-last-counted`). Linear MAG-23 (description + comment of 2026-12-25).

## Specs

- S1 — User, verbatim: "no seria ams logico que se determinara usando las dos bd ya que puede ser un producto nuevo que solo existe en nuestra base de datos y aun no lo an introducido en cafca por lo que debe contarse desde esta. o sea que diga algo como ultima ves contado fecha y desde que app por que puede darse el caso que alguien actualize el valor directamente desde cafca, ademas crear lo que propone la idea de conceptos y el filtro de contado desde..." / "en esta pantalla deberiamos mostrar las unidades en stock y la fecha de su ultimo movimiento? seria informacion util?"
- S2 — Decisions (verbatim choices): CAFCA counts = "Solo conteos de inventario (recomendado)" (stock_history rows of the count type, `source` 11 — the same rows the MAG-9 write-back inserts); "contado desde…" = "Solo el filtro de fecha" (no campaigns); quantity = "Sí, en la lista y en el producto (recomendado)" (the count field still starts EMPTY); last movement = "Sí, dentro de MAG-23 (recomendado)".
- S3 — «Laatst geteld» per product = the most recent of (a) our last count (app, panel, guest) and (b) the last CAFCA inventory count; with its origin: `app` (+ our user name / "Gast van X") or `cafca` (+ CAFCA login). A CAFCA count row that our write-back created (its history id is in the MAG-9 write audit) is NOT a CAFCA count: it is the app count (no double origin). New products (MAG-11 candidates) keep using their own counts.
- S4 — Last movement per product = date of the most recent stock_history row of ANY type for the article (in, out, count…).
- S5 — CAFCA read (strictly read-only, SELECT only, existing read connection): during the existing mirror sync, read stock_history INCREMENTALLY (rows with id above the last processed id, stored in our sync state), in bounded chunks; keep per product: last CAFCA count at + login + history id, last movement at. The first run must not aggregate the ~11M rows in one query: process by id ranges in chunks with a cap per sync run (resume next run) and report progress in the sync output/dry-run. Never write to CAFCA.
- S6 — API: product payload gains `last_counted: {at, by, source: 'app'|'cafca'} | null` and `last_movement_at: string|null` (ISO 8601); `cafca_quantity` already exists. `GET products` and `GET summary` accept `counted_since=YYYY-MM-DD`: with it, "counted" means last_counted.at ≥ that date (combined S3), else as today but using the combined last count. Update OpenAPI + exact-shape tests.
- S7 — Panel Voorraad: tabs Counted / Not counted yet use the combined last count; filter «Geteld sinds» (date) above the table; column «Laatst geteld» (date + origin badge App/CAFCA, sortable, empties last) replaces/extends Counted on; column «Laatste beweging» (date, sortable, empties last). Keep the B1 pattern and fit at 1500 px.
- S8 — App: each card of the Voorraad list shows "In CAFCA: N <unit> · laatste beweging MM/YYYY" (each part only when known); the product screen shows "Laatst geteld: <date> · App · <who>" or "· CAFCA · <login>"; the Voorraad list has a "Geteld sinds" date (stored on the device, default empty = all time) applied to the counted/pending filters and the progress header via `counted_since`. The count field still starts empty.
- S9 — Docs: guide en+nl, runbook (sync now also reads stock_history incrementally), OpenAPI, app docs.

## Tasks

- T1 — Backend S3–S7, S9. Route: worker. Commit: MAG-23 backend commit (see git log). Evidence: RED CafcaHistorySyncTest 9, LastCountedTest 10, LastCountedPanelTest 9 failed → combined 711 passed (+ OpenAPI fix 3 passed); history switch RED → GREEN.
- T2 — App S8 (+ app docs). Route: worker (parallel; contract S6). Commit: app 1a71bb0 + 4708a78 (quantity in the line, user: "si agregalo antes de publicar"); vitest 150, e2e 43, build OK.

## Log

- L1 — Requests and decisions (2026-12-25), S1–S2; recorded on MAG-23 in Linear. Starts right after MAG-21 (deployed: backend a16399f4, app 13b8c979).
- L2 — T1 built (2026-12-25): combined last count (`Services/LastCounted`, PHP + SQL; own write-back rows count as app), incremental capped stock_history read (`Services/StockHistorySync`, chunk 25 000 ids, cap 500 000 ids per run, `magazijn:sync --dry-run`), API `last_counted` / `last_movement_at` / `counted_since`, Voorraad tabs + «Geteld sinds» + columns «Laatst geteld» / «Laatste beweging». The column «Counted on» was replaced by «Last counted»; «Counted by» stays (our last count only).
- L3 — CAFCA unreachable from dev at review time (index on stock_history.id and real column names unverified) → parent added the switch MAGAZIJN_HISTORY_ENABLED (default off); IT switches it on after the index check and a dry-run.
