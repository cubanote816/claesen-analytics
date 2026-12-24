# MAG-15 — Magazijn: AI assistant that fills "Nieuw product melden" from photos of the box

Backend (claesen-analytics, branch `feat/mag-15-ai-product-assistant` from `main`) + app (`electro-bertels-magazijn`, branch `feat/mag-15-ai-product-assistant`). Linear MAG-15.

## Specs

- S1 — User, verbatim: "quiero usar asistencia de AI para crear un nuevo producto si el usuario lo solicita. como sera agregar un boton que diga algo como asisten AI al hacer clic en el se abre la cama y se le hace una o varias fotos a la caja del producto y se leen para rellenar los campo con AI y de esta manera se facilitaria la creacion de nuvos producos y que se mas fluido. revisa y corriege mi plantiamiento"
- S2 — Decisions (verbatim answers): provider "Claude (Anthropic) — recomendado"; fields "las tes opciones que me mostrastes ademas de siempre que sea posible el codigo de barras" = description (CAFCA style, Dutch), brand, manufacturer/supplier reference, unit + barcode when possible; photos "Sí, se guardan (recomendado)"; who "Todos los de la app (recomendado)" (guests included, rate limited); GO: "tienes mi go pero que sea facil cambiar de AI por si en el futuro sea un requerimiento de gerencia".
- S3 — Provider-agnostic (S2 GO): the extraction goes through a provider interface; Anthropic is one driver; switching provider/model is configuration (env/config or the existing Intelligence AI task settings), not code changes in Magazijn. Reuse `Modules/Intelligence` (TextGenerationManager / drivers / AiTaskSettingsService / usage + price tracking / ClaudeVisionService) instead of a parallel client.
- S4 — Backend API: `POST /api/v1/magazijn/candidates/analyze` (same auth/access/guest middleware as the other candidate routes; own throttle e.g. 10/min per user), multipart `photos[]` 1–3 images (jpeg/png/webp, ≤5 MB each) → 200 `{fields: {description, brand, supplier_reference, unit, barcode}, provider, model}` (each field string|null; never invented: null when not readable); 503 `{"error":"ai_disabled"}` when `MAGAZIJN_AI_ENABLED` is off (default off); 422 invalid upload; 502 `{"error":"ai_failed"}` when the provider fails or answers invalid JSON; 429 throttle. Photos are NOT stored by this endpoint (the app uploads the same files to the created candidate with the existing photos route — S2 "se guardan").
- S5 — Quality rules: description in Dutch in CAFCA style, prompted with up to ~10 real descriptions from the mirror of the same brand when the brand is recognisable (else generic examples); brand normalised to an existing CAFCA vendor name when it matches case/space-insensitively; barcode accepted only with a valid EAN-8/EAN-13/UPC-A check digit, else null; unit mapped to the units CAFCA uses (e.g. stuk/st, m, rol, doos) or null. Every call is logged with the existing AI usage/cost tracking (feature/module = magazijn).
- S6 — App: "Invullen met AI" button on "Nieuw product melden" (shown only when the backend says AI is available — e.g. a flag on `/me` or `GET candidates/analyze` status; choose and document); camera/file input for 1–3 photos; first tries the existing ZXing scanner on the photos for the barcode (preferred over the AI's); sends the photos; fills only EMPTY fields (never overwrites what the user typed) and marks filled ones "door AI ingevuld"; then triggers the existing "Is het een van deze?" suggestion check; on save, the photos are uploaded to the candidate; errors (off, failed, 429, offline) leave the manual form intact with a short message.
- S7 — Docs: guide en+nl (Magazijn, new-products section: AI assistant, review responsibility, photos sent to the AI provider), runbook/production-readiness (env MAGAZIJN_AI_ENABLED, provider/model config, ANTHROPIC_API_KEY must exist — never read env files), OpenAPI; app docs.

## Tasks

- T1 — Backend S3–S5, S7 (backend docs). Route: worker. Commit: pending.
- T2 — App S6, S7 (app docs). Route: worker (parallel; contract S4). Commit: pending.

## Log

- L1 — Request, review, decisions and GO (2026-12-24), S1–S2. Existing: Modules/Intelligence (anthropic-ai/sdk, TextGenerationManager + Drivers, ClaudeVisionService, model price tables, config services.anthropic.{key,vision_model}).
