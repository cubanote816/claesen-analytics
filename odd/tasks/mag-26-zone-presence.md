# MAG-26 — Magazijn: zone presence instead of claims; «Last counted» follows «Counted since»

Backend (claesen-analytics, branch `feat/mag-26-zone-presence` from `main`) + app (`electro-bertels-magazijn`, branch `feat/mag-26-zone-presence`). Linear MAG-26. Replaces the MAG-24 soft claims.

## Specs

- S1 — User, verbatim: "mantener una zona bloqueda hasta 30min despues no puede ser un poco bloqueante? no seria mejor solo motrarle a alguien que quiera trabajar en esa zona que X esta trabajando en ella igualmente en el panel del backoffice?"
- S2 — Decisions (verbatim choices): "Solo aviso, varios a la vez (recomendado)"; "15 minutos (recomendado)"; "Solo conteos desde esa fecha (recomendado)".
- S3 — Presence: several people can be present in a zone at once (one row per zone+person; a guest is the chosen CAFCA user as in MAG-24). A presence is shown while its last activity is within `magazijn.zones.presence_minutes` (default 15). Entering a zone marks presence; every count saved by that person on a product of the zone refreshes it; leaving ("Zone loslaten") removes it. Nothing is ever refused: no 409, no force. Old claim rows/semantics are migrated or simply ignored (additive change; keep the table if renaming is risky, but no more blocking).
- S4 — API: `POST /magazijn/zones/{name}/presence` → 200 `{present:[{by, since, last_active, mine}]}` (marks/refreshes me); `DELETE /magazijn/zones/{name}/presence` → 204 (removes me only); `GET zones` → each zone has `present:[{by, since, last_active, mine}]` (active ones only, newest activity first) instead of `claim`; keep `GET products?zone=`, `my-counts`. Keep the old claim routes for one release as aliases that behave like presence (never 409) so an older app build does not break; mark them deprecated in OpenAPI. Update OpenAPI + tests + route snapshots.
- S5 — Panel Zones: the «Held by / Held since» columns become «Werkt hier» (names + "laatst actief HH:MM", several possible; sortable by most recent activity, empties last). «Last counted» / «Last counted by» follow «Counted since»: only counts on/after the date ("—" when none); without a date, as today.
- S6 — App: the zone picker shows "Jan werkt hier · laatst actief 10:42" (or several names) instead of "Bezet door …"; "Ik tel hier" marks presence (no conflict dialog, no "Toch overnemen"); "Bekijken" stays read-only (no presence); "Zone loslaten" removes presence; on app start the stored zone re-marks presence. Voorraad header can show the others present ("Ook hier: Ann").
- S7 — Docs: guide en+nl (zones: presence, not reservation), runbook (presence_minutes), OpenAPI, app docs.

## Tasks

- T1 — Backend S3–S5, S7. Route: worker. Commit: MAG-26 backend commit (see git log). Evidence: RED partial (old MAG-24 ZonesApiTest vs new code: 19 failed); ZonesApiTest 27, ZonesPanelTest 20 passed; final set 792 passed; route snapshots +2. Unused ZoneClaimedException removed by the parent.
- T2 — App S6 (+ app docs). Route: worker. Commit: app d62994c; vitest 197 (RED 10 first), e2e 57, zones e2e ×3 (33), build OK.

## Log

- L1 — Request and decisions (2026-12-26), S1–S2. MAG-25 in production (fe84a2d1 / 74137f16); user set Counted since 01/12/2026 in Zones.
