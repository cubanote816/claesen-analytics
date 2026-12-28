# MAG-28 — Magazijn: the product photo does not load in the app in production (serve photos through /api)

Backend (claesen-analytics, branch `fix/mag-28-photo-via-api` from `main`, worktree `.worktrees/mag-28`) + app (`electro-bertels-magazijn`, branch `fix/mag-28-photo-via-api`, worktree `/tmp/ebm-mag-28`). Linear MAG-28. The same document lives in both repos.

## Specs

- S1 — User, verbatim: "ataquemos a 1. La foto del producto no carga en producción. En la ficha de 120-76400 se ve rota («Foto van het product»)."
- S2 — Cause (evidence, not re-verified in production): `photo_url` = `getMedia('photos')->last()?->getUrl()` is an absolute `APP_URL|MEDIA_URL/storage/...` URL on the backend host (`Modules/Magazijn/Models/Product.php` photoUrl, `config/media-library.php` disk `public`, `config/filesystems.php` public disk url). The app origin (bertels.neluvora.com) proxies only `/api` and `/sanctum`, so the phone cannot load it. Candidate photos (`Http/Resources/CandidateResource.php` `$media->getUrl()`) are built the same way. The app authenticates with the Sanctum session cookie on its own origin (`src/api/real.ts`, `credentials: 'include'`), so an `<img src="/api/v1/...">` on the app origin carries the session.
- S3 — Backend route `GET /api/v1/magazijn/products/{product}/photo` (whereNumber, same `config('magazijn.middleware')` access as every other Magazijn API route, guests included; own named throttle `magazijn-photo`, 240/min): streams the product's LATEST `photos` media file with its stored mime type and `Cache-Control: private, max-age=86400`; 404 when the product has no photo. Never redirects to `/storage`.
- S4 — Backend route `GET /api/v1/magazijn/candidates/{candidate}/photos/{media}` (whereNumber both, same access and throttle): streams that media only when it belongs to that candidate's `photos` collection; 404 otherwise (another candidate's media, a product's media, unknown id).
- S5 — API payloads (app only; the Filament panel keeps `getUrl()` and does not change): `ProductResource.photo_url` = `"/api/v1/magazijn/products/{id}/photo?v={media_id}"` (a path relative to the app origin, `v` = id of the latest photo so a new photo is a new URL) or `null`; `CandidateResource` `photos[].url` = `"/api/v1/magazijn/candidates/{id}/photos/{media_id}"`. Keys and shapes stay the same (exact-shape tests unchanged except the URL values). Build the path from the route name with `route(..., absolute: false)`.
- S6 — Tests (public interface): 200 with the exact bytes and Content-Type for an allowed user and for a guest; 401 without session; 403 for a non-Magazijn user; 404 without photo; 404 for a media of another candidate; the latest photo wins; payload `photo_url` / `photos[].url` exact values. Update OpenAPI (`docs/api/magazijn-v1-openapi.yaml`: both paths, `photo_url` description) and any route snapshot test.
- S7 — App: `<img>` uses the URL as given (relative). Mock API (`src/api/mock.ts`) keeps working (it may keep data/blob URLs). If the app anywhere builds absolute URLs or prefixes `photo_url`, make it use the relative path unchanged. Add a unit test that a relative `photo_url` is rendered as-is in the product screen (or the e2e real spec with a stubbed `/api/v1/magazijn/products/{id}/photo` returning an image: the image loads, `naturalWidth > 0`).
- S8 — Docs: `Modules/Magazijn/README.md` (MAG-21/22 section: photo URLs now go through the API), app `docs/BACKEND-API-MAGAZIJN.md`.

## Tasks

- T1 — Backend S2–S6, S8 (README). Route: worker (`.worktrees/mag-28`). Commit: pending (worker done, uncommitted).
- T2 — App S7, S8 (app docs). Route: worker (`/tmp/ebm-mag-28`, parallel; contract S5). Commit: pending.

## Log

- L1 — User (2026-12-28), verbatim: "si cierra mag-27. ademas necesico que cuando se este buscando tanto por Naam, referentie of ID como por Barcode se ofresca la opcion de auto completado con la data que tenmos en nuestra bd, dememos hacerlo igual cuando bamos a escribir la arca de los productos podemos usar los que ya tenemos en nuestra bd y ademas ataquemos a 1. La foto del producto no carga en producción. En la ficha de 120-76400 se ve rota («Foto van het product»). Es un bug distinto: lo abro como ticket aparte si querés. tambien en el panel poder ver la imagen en grande que ahora no se puede". This document covers the photo part; MAG-29 the autocomplete, MAG-30 the panel.
- L2 — User GO on the 3-ticket plan ("GO, los 3"). Backend deploys inside the private network, by the user; it must ship before the app.
