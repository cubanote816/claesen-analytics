# MAG-21 (+ MAG-22) — Magazijn: complete missing barcode, brand and position after a count, with a photo and AI, never blocking

Backend (claesen-analytics, branch `feat/mag-21-fill-missing-data` from `main`) + app (`electro-bertels-magazijn`, branch `feat/mag-21-fill-missing-data`). Linear MAG-21 (scope extended in its 2026-12-25 comment), MAG-22 (the photo becomes the product's own photo).

## Specs

- S1 — User, verbatim: "una pregunta en un caso como este no se le deeria sugerir al que cuenta que introduca el codigo de barra, la marca, etc sin ser bloqueante?" / "creoque usar la AI desde el inicio seria mas agil, se toma una foto y automaticamente la ai la lee y rellena los campos faltante en el caso de la marca y el codigo de barra el almaceneo acepata y al proximo" / "implementa esta mejora inmediatamente".
- S2 — App flow: after a successful "Voorraad opslaan" (normal user or guest), when the product has no barcode, no brand, or no position (no CAFCA position and no app location), the product screen shows a non-blocking card "Gegevens aanvullen?" listing what is missing, with "Foto maken" and "Overslaan". "Overslaan" continues exactly as today (onSaved); the card is not shown again for that product in the same session. Position: a "Positie toevoegen" button opens the existing app-location form (MAG-7).
- S3 — One photo (camera or gallery, shrunk to ≤1600 px JPEG like MAG-15): the barcode is decoded first on the phone from the ORIGINAL file; the AI (existing `POST candidates/analyze`, only when the assistant is available) fills what is still missing (brand, barcode). If the phone decoded the barcode and the brand is not missing, no AI call. The proposal (barcode, brand) is shown editable; "Opslaan" sends it; then the app goes on to the next product (onSaved). AI off/failure/offline → the fields stay empty and editable; never blocking.
- S4 — Nothing is written to CAFCA. The data become SUGGESTIONS in our system (`magazijn_product_suggestions`: product, field barcode|brand, value, source scan|ai|manual, status pending|entered|rejected|filled_by_sync, suggested_by + guest attribution like MAG-12, resolved_by/at, reason). One pending suggestion per product+field: a new one replaces the pending value (history kept via status of the old row or updated_at — choose and document).
- S5 — Rules: barcode only with a valid EAN-8/EAN-13/UPC-A check digit (Barcode::isValid), and refused with 409 `{"error":"barcode_taken","product":{id,reference,name}}` when it already belongs to another product of the mirror; brand normalised to an existing mirror brand spelling (case/space-insensitive), unknown brands accepted as typed (trimmed, ≤100).
- S6 — API (same middleware/access/guest rules as the other product routes): `POST /api/v1/magazijn/products/{id}/suggestions` `{client_uuid, barcode?, brand?, source}` → 201 `{suggestions:[…]}` (idempotent on client_uuid; 422 when both empty or invalid; 409 barcode_taken); `POST /api/v1/magazijn/products/{id}/photos` multipart `photo` (jpeg/png/webp ≤5 MB) → 201 product payload; the product payload gains `photo_url` (latest photo or null) and `pending_suggestions: {barcode?, brand?}` (so the card does not ask again for what is already pending). Update the exact-shape product tests and OpenAPI.
- S7 — Panel: Warehouse > "Aanvullingen" (after New products): list of suggestions (photo thumb, reference, description, field, CAFCA value, suggested value, source, who, when, status) with tabs Waiting (default) / Entered in CAFCA / Rejected / Filled by sync / All, the B1 table pattern of the redesign (sortable columns, empties last); actions "Ingevoerd in CAFCA" (status entered) and "Afwijzen" (reason); access = MagazijnAccess. Stock shows the product photo thumbnail when present (MAG-22).
- S8 — Auto-close: when the CAFCA mirror sync brings a non-empty barcode/brand for the product, its pending suggestion for that field becomes `filled_by_sync` (whatever the value), during the existing sync, without extra CAFCA queries.
- S9 — Docs: Magazijn guide en+nl (card in the app, Aanvullingen in the panel), OpenAPI, app docs.

## Tasks

- T1 — Backend S4–S9. Route: worker. Commit: MAG-21 backend commit (see git log). Evidence: RED ProductSuggestionApiTest 31 failed, SyncTest 3 failed, PanelTest 20 failed → closing set 684 passed; route snapshots +3.
- T2 — App S2–S3 (+ app docs). Route: worker (parallel; contract S6). Commit: app 15fc1b6 (electro-bertels-magazijn `feat/mag-21-fill-missing-data`); typecheck, lint, vitest 125, e2e 40, build OK.

## Log

- L1 — Brainstorm answer and the user's AI-first flow (2026-12-25), S1; recorded on MAG-21 in Linear; user: "implementa esta mejora inmediatamente".
- L2 — Backend notes: one pending row per product+field updated in place (`suggested_at`), retry 200, no photo cap (throttle 30/min), S8 closes on any mirror upsert (sync or live copy); English menu label "Missing data".
