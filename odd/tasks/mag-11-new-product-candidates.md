# MAG-11 — Magazijn: products not in CAFCA (report from the app, anti-duplicate, office list)

Backend (claesen-analytics, branch to create from `main` when the worktree is free) + app (`electro-bertels-magazijn`). Linear team MAG (tickets moved from KNX: KNX-77…86 → MAG-1…10).

## Specs

- S1 — User, verbatim: "quiero hacer un anailis contigo tambien tenemos productos qu eno estan en cafca pero no ueremos tener productos repetidos en cafca, no siempre se registran de la misma manero lo puedes comprobar en la bd. como manejar la introduccion de productos que no esten en cafca desde la app movil introducirlos crear en lista de estos productos para luego manual mente introducirlos en cafca. hagamos una luvia de ideas con esto. tambien detectar productos repetidos en caso que existan o productos que parecen ser el mismo y sugerirlo en esta lista, solo son ideas"
- S2 — Decisions (verbatim answers): photo "no" (optional); candidates countable while waiting "Si"; scope "de acuerdo" = ideas 1 + 2 + 3, the CAFCA duplicates report (idea 5) later; initial candidates "si" = the 341 articles of the management document (Inventaris.xlsx rows not in CAFCA, with their 2025/2026 quantities); tickets "no deben ser con el prefijo KNX" → team MAG.
- S3 — Idea 1 (app): when lookup/search finds nothing, "Product niet in CAFCA melden": scanned barcode (prefilled), description, brand, supplier reference, unit, optional photo(s), counted quantity, location (magazijn + position). Saved as a pending candidate under the reporting user; countable like a product while pending.
- S4 — Idea 2 (anti-duplicate while reporting): before saving, search CAFCA (mirror; live search if available) AND existing candidates by EAN (UPC/EAN variants), normalised reference (strip spaces/dashes/dots/case), supplier reference (`stock.supp_ref`, to add to the mirror), and name similarity where numbers/measures weigh more and variant families (same name, different prefix like Niko 100-/101-, own EAN) are NOT duplicates; show "Is het een van deze?" — choosing an existing article counts that one instead.
- S5 — Idea 3 (panel "Nieuwe producten"): list of candidates with photo, barcode, description, quantity, location, reporter, date, suggestions "Lijkt op…" with confidence, grouping of candidates that look alike; actions "Is bestaand artikel X" (move the count to it), "Aangemaakt in CAFCA" (waiting for the sync), "Afwijzen" (reason); Excel export with the fields in CAFCA entry order for the manual creation.
- S6 — Initial load: the 341 outside-CAFCA articles (264 without magazijn rows 2–259, 77 with magazijn but reference unknown in CAFCA) become candidates with their quantities (2026 count when present).
- S7 — Evidence (read-only, local mirror of CAFCA Bertels, 5280 active articles): 7 shared EAN codes → 28 articles; 12 exact duplicate references (generic ones like AARD/BOCHT/BUIS); 17 normalised-reference groups / 44 articles; 140 same-name groups / 370 articles mostly variant families (e.g. "CPL WCD PEN+VEILIGH." 13× 100-66601, 101-66601… each with its own EAN/price); 2962 without barcode; of 317 Excel articles without an exact reference, 0 match by normalised reference, 0 by EAN, 3 by name words.

## Tasks

- T1 — Backend: candidates model + API (report, search suggestions, count) + panel list/actions/export + initial load + tests. Commit: MAG-11 backend commit (see git log). Evidence: RED scoring 12 failed, API 21 failed, panel 20 failed → final 468 passed (2393 assertions), docs:check-modules green; dry-run on the real Inventaris.xlsx: 317 candidates, 317 counts (61 from 2026, 256 from 2025). `stock.supp_ref` confirmed in production (L4).
- T2 — App: report flow + "Is het een van deze?" + counting a candidate. Commit: app 7a62812 (electro-bertels-magazijn `feat/mag-11-new-products`); typecheck, lint, vitest 75, e2e 26, build OK.
- T3 (later) — Auto-reconcile after sync (EAN/ref match → "Gevonden in CAFCA") and the CAFCA duplicates report (idea 5).

## Log

- L1 — Brainstorm + evidence (S7), decisions S2 (2026-12-23).
- L2 — Initial load is 317 distinct articles, not 341 (341 was a row count; 317 = S7 "without an exact reference"). The artikelnummer goes to `supplier_reference`. "Is bestaand artikel" never overwrites an existing product count (warns; candidate count stays in its history). Parked (not pushed) because of a new top-priority requirement (guest mode).
- L3 — MAG-12 S7 for candidates: a guest report/count stores the chosen CAFCA user (id + login), IP and user agent on `magazijn_candidates` and `magazijn_candidate_counts` (additive migration, filled by `CandidateRegistry` via `GuestMode::attribution`); the panel shows "Gast van NAME (LOGIN)" for reporter and counted-by; the API keeps the guest account name "Gast" (as for stock counts).
- L4 — Production INFORMATION_SCHEMA check by the user: CAFCA `stock` has `supp_ref` (and `supplier_id`).
- L5 — User, verbatim: "solo nos interesa lso del 2026"; choice "Los 312 de la hoja 2026" → `--sheet=2026` (articles, locations and quantities of that sheet only; no 2025 fallback). RED 2 failed → 10 passed.
