# CLA-790 — Website announcements: modal type, rich text, image, CTA + GitHub dispatch publication

Branch `feat/cla-790-announcements-modal` (from `origin/main` b78f5022). Linear: CLA-790.
Consumer: the new public site `cubanote816/website-claesen-v2` (static Astro). Its `deploy.yml` listens to `repository_dispatch` `backend_update` and always runs a full `npm run sync:prod`, so `client_payload.keys` is informational only.

## Specs

- **S1 — Fields.** "type: "bar" | "modal" (por defecto "bar"; los avisos existentes quedan como "bar")"; "title: string traducible (obligatorio si type = modal)"; "message: ya existe; permitir texto enriquecido básico (párrafos, negrita, cursiva, listas, enlaces). La web lo limpia con una lista blanca, así que cualquier otra etiqueta se descarta."; "image: una imagen (colección de Spatie Media Library, con conversiones WebP/AVIF como los proyectos)."; "cta_label (traducible) y cta_url (http/https/mailto o ruta relativa del sitio)."; "trigger_scroll: entero 0–100, % de scroll para mostrar el modal (por defecto 40)."; "dismissible: boolean (por defecto true)."; "opcional: priority (entero) para ordenar si hay varios activos del mismo tipo." Translatable texts nl/fr/en/de like `message`. Decision: the backend also sanitizes `message` HTML with an allow-list (p, br, strong, em, ul, ol, li, a[href]) via symfony/html-sanitizer (already in the lock).
- **S2 — API.** "API GET /v1/website/announcements: devolver esos campos en el idioma pedido, por ejemplo:" `{"data":[{"id":3,"type":"bar","message":"<p>Gesloten tijdens de feestdagen</p>","starts_at":null,"ends_at":"2026-12-31T23:59:59+00:00","dismissible":true},{"id":7,"type":"modal","title":"Subsidie 2027","message":"<p>Vraag nu je lichtstudie aan…</p>","image":{"optimized":"https://…/storage/…-optimized.webp","optimized_avif":"…","thumb":"…"},"cta_label":"Gratis lichtstudie","cta_url":"/contact/","trigger_scroll":40,"dismissible":true,"starts_at":"2027-01-05T00:00:00+01:00","ends_at":"2027-02-28T23:59:59+01:00"}]}` "Documentarlo en docs/api/website-v1-openapi.yaml."
- **S3 — Scheduling (user decision 2026-12-05, replaces "solo publicados y en rango").** The endpoint returns published announcements that have not expired (`ends_at` null or >= now); `starts_at` may be in the future, the browser filters by date. Ordered by `priority` (desc), then id.
- **S4 — Filament.** "en el formulario de Announcement, selector de tipo; título, editor de texto enriquecido, imagen, texto y enlace del botón, % de scroll y "se puede cerrar", con validación (título obligatorio en modal; URL válida)."
- **S5 — Publication (user decision 2026-12-05: mark pending + Publish now, not auto-rebuild).** Creating, updating (publish, archive, date change, any edit) or deleting an announcement marks the site's publication as pending (`markContentChanged`). The announcement list/edit pages show the publication state and the "Publish now" action.
- **S6 — GitHub dispatch driver (user decision 2026-12-05: per-site configurable driver).** "POST https://api.github.com/repos/cubanote816/website-claesen-v2/dispatches" `{"event_type":"backend_update","client_payload":{"reason":"announcement","keys":["announcements"]}}`. A site whose driver is `github_dispatch` publishes through this call (Bearer token from config, never committed; 204 = accepted); sites on the default `webhook` driver keep the signed webhook unchanged.
- **S7 — Tests.** "el endpoint devuelve solo publicados y en rango [now: no vencidos, S3], con los campos nuevos y por idioma; los avisos existentes salen como type "bar"."
- **S8 — Deliverable.** "Devolveme un ejemplo real de respuesta JSON del endpoint con un aviso de cada tipo."

## Tasks

- [x] T1 — S1: migration + model (fields, defaults, media collection, HTML sanitizer), factory. Route: worker (context backstop). Commit: 6022183d (RED 5/6 → GREEN 6/6, 45 assertions)
- [x] T2 — S2, S3, S7: API serializer + OpenAPI. Route: worker (quota-cut) + parent finish. RED 4/11 → GREEN 11/11 (58 assertions). Commit: see git log
- [ ] T3 — S4: Filament form + validation + lang nl/en/fr/de. Route: inline. Commit: —
- [ ] T4 — S5: observer mark pending + Publish now on announcement pages. Route: inline. Commit: —
- [ ] T5 — S6: `github_dispatch` driver in the publication service. Route: inline. Risk: item 3 (shared publication service). Commit: —
- [ ] T6 — S8 + independent verify (item 3) + handoff/docs. Route: verifier. Commit: —

## Log

- L1 (user, 2026-12-05, verbatim request): see Linear CLA-790 and the S# quotes above; full original message: "Contexto: la web pública nueva (repo github.com/cubanote816/website-claesen-v2, Astro estático) consume GET /v1/website/announcements en el build (por idioma, con Accept-Language nl|fr|en|de) y filtra además por fechas en el navegador. … Devolveme un ejemplo real de respuesta JSON del endpoint con un aviso de cada tipo."
- L2 (user decisions, 2026-12-05): publication = "Marcar pendiente y sumar «Publicar ahora»"; channel = "repository_dispatch directo a GitHub"; scheduling = "La API también manda los futuros"; scope = "Driver por sitio, configurable"; ticket created CLA-790. User asked whether the selection is coherent; answered (costs: no live confirmation from GitHub 204; fine-grained token; future announcements public in the build; web must render hidden by default). User: "go".
- L3 (evidence): website-claesen-v2 `.github/workflows/deploy.yml:12-13,41-43` — `repository_dispatch: types: [backend_update]`, then full `npm run sync:prod`; keys unused.
- L4 (incident): separate worktree for a parallel writer blocked by the harness (`.env` symlink is a sensitive path) → all units sequential in the main checkout.
