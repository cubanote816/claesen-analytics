# LightAtlas — FieldOps backend for the new iPad field app

Backend preparation of `/api/v1/fieldops` for LightAtlas (B0–B8), one Linear ticket at a time.
Worktree `.worktrees/lightatlas`. B0 = CLA-812. Owner GO required before each ticket.

## Specs

- S1 (B0, L1): «Prepara consultas de solo lectura que cuenten instalaciones, terrenos, postes, postes con más de un terreno, postes sin terreno, frames, frames en más de un poste, luminarias, órdenes y averías. Entrégalas para que las ejecute una persona.» + (L2) «Las notas de /tmp se pierden al reiniciar: guarda las consultas SQL en el plan.» + (L2) «Cambia Q4 para que cuente cuántos postes caen en cada rango.»
- S2 (B0, L1): «CAFCA: comprueba si existe el país en las relaciones o direcciones de entrega.» + (L2) «País: no bloquea nada. country_code queda en null mientras no se conozca.»
- S3 (B0, L1): «Contrato: escribe `docs/api/fieldops-v1-openapi.yaml` con las rutas actuales que usará LightAtlas y las nuevas del contrato. El frontend generará sus tipos a partir de este archivo.»
- S4 (B0, L1): «Consumidores: lista qué rutas usan Claesen-Client y la app actual, y qué ticket afecta a cada una.»
- S5 (B0, L2): «El nombre correcto es «LightAtlas». El archivo es docs/FieldOps/lightatlas-backend-plan.md; corrige también la rama.»
- S6 (B0, L2 decisions to register): «Frames: revoco la regla de máximo 2 por poste. Regístralo.» · «Altura: apruebo height_cm como dato oficial, pero la altura pasa de B1 a B3.» · «Instalaciones: de acuerdo. Acepta nombre y dirección de Sport, pero ignóralos sin error.» · «Project manager: confirmado, solo por el API.»
- S7 (B0, L2): «Sport: LightAtlas lo sustituirá cuando iguale sus funciones y pase un piloto real. Hasta entonces Sport sigue en producción. Revisa la razón de FO-006: en el código de Sport no encontramos ejecución sin conexión. Si la confirmas, dímelo antes de registrar la decisión.»
- S8 (B0 contract, B6 implementation, L2): «Añade al contrato, para B6: complexes.location_confirmed_at.» — «null = sin ubicar o ubicación automática aproximada. Las existentes quedan en null.» «Lo rellena un PATCH con lat/lng, o guardarlas desde el backoffice. El PUT de Sport solo si las coordenadas cambian. La sincronización nunca lo rellena ni pisa una ubicación confirmada.» «Inclúyelo en GET /complexes/map.»
- S9 (B3, L2): «No rellenes todo con height × 100: el backoffice guarda cm y Sport guarda metros en la misma columna. De 1 a 60 son metros (×100); de 300 a 8000 ya son cm; lo demás queda en null y se lista.» «El servidor mantiene sincronizadas height (metros) y height_cm, venga el cambio de Sport, del backoffice o de LightAtlas.»
- S10 (B0 closure, L2): «Al terminar B0 haz el commit, muéstrame el hash y espera mi GO para B1.»
- S11 (B1a, L1): «**Un usuario de solo lectura puede sustituir una luminaria.** El middleware trata los `POST` como `view` y `ReplaceLuminaireRequest::authorize()` devuelve `true`» — «reprodúcelos con una prueba que falle antes de corregirlos.»
- S12 (B1b, L1): «**Un usuario de solo lectura puede borrar fotos.** `destroy` no exige `fieldops.media`; el middleware solo comprueba que pueda ver el activo»
- S13 (B1c, L1): «**Las posiciones tomadas en campo figuran como «backoffice».** Se deduce «campo» por el token Bearer, pero la app entra por `/auth/login/sport` con sesión por cookie, así que `position_verified_at` queda siempre vacío. Deduce el origen de la sesión en el servidor, nunca de una cabecera»
- S14 (B1e, L1): «**El geocodificador añade «Belgium» a todas las direcciones.** Usa `country_code`; si no se conoce, no añadas país» + (L2) «country_code queda en null mientras no se conozca.»
- S15 (B1f, L1): «Revisa los demás `POST` con modelo en la ruta y `POST /luminaire-frame-types/custom`: confirma que todos exigen el permiso que toca»
- S16 (all tickets, L1 «Terminado cuando»): «Cada ticket tiene pruebas de 200/201, 401, 403 por rol, 422 y aislamiento entre clientes.» «`bin/wt-test` de FieldOps pasa completo, sin pruebas borradas ni debilitadas.» «El OpenAPI coincide con lo implementado.» «Textos nuevos en `nl`, `en`, `fr` y `de`.» «La guía de FieldOps y el registro de decisiones están al día.»
- S17 (B2, L1): «Permite asignar clientes a técnicos desde `UserForm`, con la tabla `fo_client_user` que ya existe. No amplíes su permiso global ni le des capacidades del portal (`can_report`, `can_manage_contacts`). Conserva el acceso por órdenes abiertas (CLA-500).» «Pruebas: el técnico asignado ve y crea; el no asignado recibe 403; al desactivar la asignación pierde el acceso; los usuarios cliente siguen igual.»
- S18 (B2, L17 point 1): «Capacidades: CreateUser y EditUser ponen can_report = true por defecto. Para un técnico, el servidor debe guardar siempre is_active = true, can_view = true, can_report = false y can_manage_contacts = false, sin depender de campos ocultos del formulario.»
- S19 (B2, L17 point 2): «Privacidad: ClientContactController::index devuelve todos los usuarios del cliente sin filtrar por rol. Con B2, el cliente vería el nombre y el correo de los técnicos. Filtra por rol client.»
- S20 (B2, L17 point 3): «Guardado: EditUser solo sincroniza clientes si el rol es client, y CreateUser los asigna sin comprobar el rol. Permite solo client y technician, y comprueba el rol en el servidor.»
- S21 (B2, L17 point 4): «Cambio de rol: si alguien deja de ser técnico, borra sus asignaciones. Un técnico que pasa a client no puede heredarlas como accesos al portal.»
- S22 (B2, L17 point 5): «Alcance: al asignar un cliente, FieldOpsTenantService::canView() también le abre todas las órdenes de ese cliente. El técnico debe ver solo sus órdenes; de las averías de sus clientes, solo lectura. Compruébalo en listados, detalle, fotos, estadísticas y exportación.»
- S23 (B2, L17): «Pruebas: cada punto anterior, más estas: el técnico asignado ve y crea; el no asignado recibe 403; al quitar la asignación pierde el acceso; conserva los equipos de sus órdenes abiertas; las pruebas de aislamiento actuales pasan sin cambios.»
- S24 (B2, L19 decision 1): «Mensajes internos de las averías: el técnico puede leerlos en las averías de sus clientes asignados, pero no escribir ni cambiar estados.»
- S25 (B2, L19 decision 2): «Historial de mantenimiento: el técnico puede leer el historial de las instalaciones de sus clientes asignados, sin exportarlo ni ver estadísticas globales.» (Interpreted per L22: «globales» = across all clients. A technician reads the history of assigned clients' installations and keeps the statistics endpoints scoped to his assigned clients, exactly as today; he never gets aggregates of other clients. No export of records exists. Existing tests unchanged.)
- S26 (CLA-824, L31-L33): LightAtlas replaces Claesen Sport at `https://service.claesen-verlichting.be` (root `/`). In `MicrosoftAuthController::callback()`, after `Auth::login($user)`, `session()->regenerate()`, and `AuthenticatedVia::markMicrosoft(...)`, call `FieldOpsClientApp::markFieldLogin($request, $user->getKey())` ONLY when `$intendedSource !== 'filament'` and `($roleGate['appSource'] ?? null) === 'sport'`. Keep `fieldops.client_app` unset for Filament, `client_portal`, `safety`, and unrecognized origins (clearing any prior Sport marker on non-Sport login). Keep `viewer` blocked before `Auth::login()`. Do not change `deriveAppSource()`. Document CLA-824, domain decision (`https://service.claesen-verlichting.be`, root `/`), Q1–Q5 production counts (900 complexes, 0 terrains/structures/frames/luminaires/orders/requests/media), `code` (`P1, P2, P3...` without terrain), and `/app/tasks` note in `docs/ai/fieldops-decisions-log.md`, `docs/FieldOps/lightatlas-backend-plan.md`, `handoff.md`, and `odd/tasks/lightatlas.md`.
- S27 (B3, L1): «`fo_structures.complex_id` y `fo_structures.code`, únicos juntos. Rellena los registros existentes según B0; si un poste no resuelve **una sola** instalación, la migración lo deja en `null` y lo lista, sin adivinar.» (Additive, reversible migration; production has 0 structures per L32, still implement and test backfill with fixtures.)
- S28 (B3, L1): «Genera el código dentro de una transacción que bloquee la instalación, contando también los borrados. Prueba la concurrencia.» Code format `P1`, `P2`, `P3`... unique per `complex_id`, read-only, never reused.
- S29 (B3, L1): «Rutas para añadir y quitar un terreno. Permite `terrain_ids` vacío.» «Al quitar un terreno de un poste, limpia el `terrain_id` de sus frames y posiciones.» (`PUT /structures/{structure}/terrains/{terrain}` idempotent, `DELETE /structures/{structure}/terrains/{terrain}` idempotent; `fo_luminaire_frames.terrain_id` and `fo_luminaire_positions.terrain_id` are added in B4, so B3 guards cleanup with `Schema::hasColumn` until B4 adds them. Sport backwards-compatible: if `complex_id` is omitted on create, deduce from `terrain_ids`.)
- S30 (B3, L1): «**Sensible:** la propiedad de un poste hoy se calcula por sus terrenos. Pasa a calcularse por `complex_id`, con los terrenos como respaldo si es `null`. Revisa `FieldOpsTenantService`, `MaintenanceEquipmentContextService` (que además toma «el primer terreno»), `StructureProximityService`, `WorkOrderReportingService`, `ComplexCountsService`, los filtros de `LuminaireController::index`, `ComplexController`, el portal del cliente y Filament. El aislamiento entre clientes debe seguir fallando cerrado: todas sus pruebas actuales tienen que pasar sin cambios.»
- S31 (B3, S9/L2/D2): «No rellenes todo con height × 100: el backoffice guarda cm y Sport guarda metros en la misma columna. De 1 a 60 son metros (×100); de 300 a 8000 ya son cm; lo demás queda en null y se lista.» «El servidor mantiene sincronizadas height (metros) y height_cm, venga el cambio de Sport, del backoffice o de LightAtlas.» Validate `height_cm` 300–8000 when provided in LightAtlas/backoffice; keep `height` accepted for Sport.
- S32 (B3, S16): «Cada ticket tiene pruebas de 200/201, 401, 403 por rol, 422 y aislamiento entre clientes.» «`bin/wt-test` de FieldOps pasa completo, sin pruebas borradas ni debilitadas.» «El OpenAPI coincide con lo implementado.» «Textos nuevos en `nl`, `en`, `fr` y `de`.» «La guía de FieldOps y el registro de decisiones están al día.»
- S33 (CLA-847, L40): Document the 6 existing FieldOps AI/vision routes in `docs/api/fieldops-v1-openapi.yaml`, verify permissions & technician assigned-client scoping (harden the 4 global catalog AI routes: require `fieldops.create` on `from-suggestion` & `from-generated`, and require `FieldOpsTenantService::hasActiveFieldOpsScope()` on all 4 so unassigned technicians with no open orders get 403). Document the real activation routes (`POST /api/v1/auth/activate` & `POST /api/v1/auth/setup-password`; `/register/activate/{token}` & `/register/finish/{token}` do not exist). Document C15 (`base_version` planned for B5; `version`, `expected_version` -> 409, and media `client_uuid` + optional EXIF planned for B7).
- S34 (B4 / CLA-849, L1/S6): Remove the max-2-frames-per-structure cap (D1): remove `Structure::MAX_LUMINAIRE_FRAMES`, `hasLuminaireFrameCapacity()`, `StructureHasFrameCapacity`, and Filament visibility/validation controls in `LuminaireFrameResource` and `LuminaireFramesRelationManager`.
- S35 (B4 / CLA-849, L1): Additive, reversible migration (`039`) adding `fo_luminaire_frames.terrain_id` (nullable FK `nullOnDelete`), `fo_luminaire_frames.sort_order` (`unsignedInteger` default `0`), and `fo_luminaire_positions.terrain_id` (nullable FK `nullOnDelete`).
- S36 (B4 / CLA-849, L1): Validate that `terrain_id` (frame) and `terrain_override_id` (position) belong to at least one live structure attached to the frame (multi-pole frames allow any terrain of any of their poles); clear orphaned `terrain_id` on frames & positions on `DELETE /structures/{s}/terrains/{t}`, `PUT/PATCH /structures/{s}` (`terrain_ids` sync), Filament `TerrainsRelationManager::detachTerrain`, and when a frame's structures or luminaire's frame change, preserving terrains still provided by another pole of a multi-pole frame.
- S37 (B4 / CLA-849, L1): Expose `terrain_id` & `sort_order` on `LuminaireFrameResource` (order `Structure::luminaireFrames()` by `sort_order, id`), expose read-only effective `terrain_id` & writable `terrain_override_id` on `LuminaireResource`, and prove replacement (`LuminaireReplacementService`) preserves `terrain_override_id` and effective `terrain_id`.
- S38 (B4 / CLA-849, S16): Filament UI (`LuminaireFrameResource`, `LuminaireFramesRelationManager`, `LuminaireResource`), 4-locale i18n (`nl/en/fr/de`), OpenAPI, FieldOps guides (`en`/`nl`), docs coverage, and full tests (200/201, 401, 403 by role, 422, client isolation).
- S39 (B5 / CLA-855, L1 + C15): Additive, reversible migration (`040`) creating `fo_terrain_outlines` (versioned outlines with optional `geojson`), adding `fo_terrains.archived_at`, and adding `fo_terrain_types.default_length_m`/`default_width_m` with idempotent backfill for standard rectangular sports.
- S40 (B5 / CLA-855, L1 + C15): `PUT /terrains/{terrain}/outline` (`TerrainOutlineService`, `lockForUpdate` transaction, C15 optional `base_version` -> 409 `{success:false,message,current_version,data}` without writing, syncs `terrain.lat/lng` without moving structures) and `GET /terrains/{terrain}/outlines` (newest-first).
- S41 (B5 / CLA-855, L1): Idempotent `POST /terrains/{terrain}/archive` & `/restore` enforcing `fieldops.update` (`Gate::authorize('update', $terrain)` so `viewer` gets 403); exclude archived terrains by default from `GET /terrains`, `GET /terrains/count` (unless `include_archived=1`), `ComplexCountsService::terrains()`, `ClientPortalInfrastructureController`, and `ComplexResource` while keeping `GET /terrains/{id}`, pivots, frames, and structure/luminaire/WO counts intact.
- S42 (B5 / CLA-855, S16): `TerrainTypeSeeder` default dimensions (non-overwriting), Filament UI (`TerrainResource`, `ViewTerrain`, `Complexes/TerrainsRelationManager`, `TerrainTypeResource`), 4-locale i18n (`nl/en/fr/de`), route inventory snapshots, OpenAPI, FieldOps guides (`en`/`nl`), docs coverage, and tests (200/201, 401, 403 by role, 409, 422, client isolation).
- S43 (B6 / CLA-860, L1 + S8/D3/D6/D7): Additive, reversible migration (`041`) adding nullable `country_code` (`string(2)`, D6) and `location_confirmed_at` (`timestamp`, D7) to `fo_complexes`. `PUT`/`PATCH /complexes/{complex}` accept without error and ignore `name`, `street`, `city`, `zipcode` (D3), storing only `lat`, `lng`, `zoom`; `PATCH` with non-null `lat`/`lng` sets `location_confirmed_at`, `PUT` sets it only when coordinates change, Filament `EditComplex` sets it when saving numeric coordinates; `ComplexRelationDeliverySyncService` forwards `country_code` and never touches `zoom` or `location_confirmed_at` nor overwrites confirmed locations.
- S44 (B6 / CLA-860, L1): `GET /complexes/map` (registered before `GET /complexes/{complex}`) and `GET /complexes/{complex}/map` via `ComplexMapService` with fixed O(1) query count (proven by query-count test), excluding archived terrains, batching `photos_count` and `open_requests` (`status NOT IN [closed, rejected, duplicate, cancelled]`), and keeping tenant isolation fail-closed.
- S45 (B6 / CLA-860, L1 + S16): Add `meta: {current_page, last_page, per_page, total}` (`FieldOpsPagination`) to all 7 plain paginated list endpoints (`/clients`, `/complexes`, `/terrains`, `/structures`, `/luminaire-frames`, `/electrical-boards`, `/maintenance-requests`) without breaking `data`; update route snapshots (+2), OpenAPI, 4-locale i18n (`nl/en/fr/de`), FieldOps `en`/`nl` guides, and full tests (200, 401, 403 by role, 422, client isolation).
- S46 (B7 / CLA-861, L1 + C15): Additive, reversible migration (`042`) adding unique nullable `client_uuid` (`string(36)`) to `fo_terrains`, `fo_structures`, `fo_luminaire_frames`, `fo_luminaires`, and `media`; nullable `uploaded_by_user_id` FK (`nullOnDelete`) to `media`; and `version` (`unsignedInteger`, default `1`) to all 6 infrastructure tables (`fo_complexes`, `fo_terrains`, `fo_structures`, `fo_luminaire_frames`, `fo_luminaires`, `fo_electrical_boards`).
- S47 (B7 / CLA-861, L1): Idempotent creates via optional `client_uuid` on `POST /terrains`, `/structures`, `/luminaire-frames`, `/luminaires`, and `/{modelType}/{modelId}/media`: same user + active visible record (or same `model_type`/`model_id` for media) returns `200` with existing record without duplicating (handling unique-index races cleanly and cleaning orphan media on race); foreign user, soft-deleted record, out-of-scope record, or different media target returns `409`.
- S48 (B7 / CLA-861, C15): Optimistic concurrency (`HasOptimisticVersion` + `lockForUpdate`): all 6 infrastructure resources and `ComplexMapService` expose read-only integer `version`; `PUT`/`PATCH` accept optional `expected_version` (omitted = last-write-wins for Sport; stale = `409` `{success: false, message, current_version, data}` without writing; independent of `position_version` on luminaires); real API/Filament/pivot/outline edits bump `version`, while no-op CAFCA syncs and background AI translations do not. `POST /{modelType}/{modelId}/media` persists optional EXIF (`taken_at`, `lat`, `lng`, `accuracy_m`) in `custom_properties` and exposes them with `client_uuid` in `MediaUploaded` and `MediaPhoto`.
- S49 (B7 / CLA-861, S16): 4-locale i18n (`nl/en/fr/de`), OpenAPI (`0` remaining `x-ticket: B7`), project docs, and full tests (200/201, 401, 403 by role, 409, 422, client isolation, migration reversibility, CAFCA no-op, Filament bump).
- Specs for B8 are written verbatim from L1/L2 when the ticket opens.

## Tasks

| ID | Specs | Route | Commit |
|---|---|---|---|
| T1 B0 plan doc + SQL + consumers + decisions log + handoff — done | S1, S2, S4, S5, S6, S7, S9 | inline | `e83b61d4` |
| T2 B0 OpenAPI contract `docs/api/fieldops-v1-openapi.yaml` — done (Redocly lint valid, 1 license warning) | S3, S8, S9 | worker | `e83b61d4` |
| T3 B0 FO-006 offline-execution check in Sport — done; D4 registered | S7 | explorer | `9e489330` |
| T4 B1 current bugs (a, b, c, e, f; d moved to B3) — CLA-813, done, in production | S11–S16 | inline + worker + verify | `9e489330`, `48e89661` |
| T5 B2 technician client assignment — CLA-814, done, merged to main | S17–S25 | worker + verify | `04f28609`, `e58846ef` |
| T5b Microsoft callback `fieldops.client_app` marker + domain/Q1-Q5 docs — CLA-824, done, merged to main | S26 | worker + verify | `04b0003c`, `277838d3` |
| T6 B3 structures complex_id, code, terrains, height_cm — CLA-836, done, merged to main | S27–S32, S9, S16 | inline + verify | `bff60d42`, `a5958113`, `fa9b6d19` |
| T6b OpenAPI contract (AI, activation, C15) + AI route hardening — CLA-847, done, merged to main | S33, S16 | inline + verify | `29f6ccb0`, `8fb44117` |
| T7 B4 frames unlimited + terrain — CLA-849, done, merged to main (`03eb55e9`, PR #191) | S34–S38, S6, S16 | inline + verify | `03eb55e9` |
| T8 B5 outlines + archive + terrain-type defaults — CLA-855, done, merged to main (`b46f526d`, PR #198) | S39–S42, S16 | inline + verify | `b46f526d` |
| T9 B6 map + complexes + location_confirmed_at + meta — CLA-860, done, merged to main (`9fecde6e`, PR #202) | S43–S45, S8, S16 | inline + verify | `9fecde6e` |
| T10 B7 idempotent retries (`client_uuid`) + C15 (`version`/`expected_version`) + media EXIF — CLA-861, verified, PR pending | S46–S49, S16 | inline + verify | (this commit) |
| T11 B8 service: requests and work orders | L1 B8, S6 | pending GO | — |

## Log

- L1 (2026-12-10, user, original request, verbatim except the section «Contrato del API compartido», which is copied verbatim in `docs/FieldOps/lightatlas-backend-plan.md` §1.1–§1.5 and not repeated here):

> # Prompt para el backend: LightAtlas sobre FieldOps
>
> Trabajas en `/home/totti/claesen_api_web_oficial` (Laravel 13, PHP 8.4, Filament 5, `nwidart/laravel-modules`). El módulo es `Modules/FieldOps`.
>
> **Objetivo:** preparar el API para LightAtlas, la nueva app de campo para iPad que sustituirá a Claesen Sport. Se construirá en otro repositorio y no debes tocarla.
>
> ## Cómo trabajar
>
> 1. Antes de nada lee `AGENTS.md`, `CLAUDE.md` (sobre todo «Reglas FieldOps»), `handoff.md`, `docs/ai/README.md`, `docs/ai/fieldops-decisions-log.md` y `docs/ai/test-gate-harness.md`. Si algo de este prompt choca con esas reglas, dilo y espera.
> 2. Respeta el protocolo del repo: ticket de Linear → plan → **GO** → implementación → pruebas → GO técnico → commit → documentación. **Un ticket cada vez.** No avances al siguiente sin confirmación.
> 3. El checkout principal está en otra rama y tiene cambios ajenos sin guardar. **No los toques ni cambies de rama ahí.** Trabaja en un worktree nuevo desde `origin/main` y ejecuta las pruebas con `bin/wt-test`.
> 4. SQL Server (CAFCA) es de solo lectura. No leas ni copies `.env`. No despliegues ni ejecutes migraciones en producción.
> 5. Las migraciones son aditivas y reversibles. No renombres ni borres columnas.
> 6. Hay más consumidores: el backoffice Filament, Claesen-Client (portal del cliente) y la app actual Claesen Sport, que seguirá en producción hasta el cambio. **Ninguno puede romperse.**
>
> **Tu primera respuesta es solo el resultado del ticket B0: sin código.**
>
> ## Contrato del API compartido
>
> [verbatim in `docs/FieldOps/lightatlas-backend-plan.md` §1.1–§1.5]
>
> ## Tickets, en orden
>
> ### B0. Diagnóstico y contrato (sin código de aplicación)
>
> - **Datos reales.** El propietario dice que aún no hay datos reales en FieldOps, pero `Structure.php` y `CLAUDE.md` hablan de datos en producción. Prepara consultas de solo lectura que cuenten instalaciones, terrenos, postes, postes con más de un terreno, postes sin terreno, frames, frames en más de un poste, luminarias, órdenes y averías. Entrégalas para que las ejecute una persona. **De ese resultado depende cómo se rellenan `complex_id` y `code` en B3.**
> - **CAFCA:** comprueba si existe el país en las relaciones o direcciones de entrega.
> - **Contrato:** escribe `docs/api/fieldops-v1-openapi.yaml` con las rutas actuales que usará LightAtlas y las nuevas del contrato. El frontend generará sus tipos a partir de este archivo.
> - **Consumidores:** lista qué rutas usan Claesen-Client y la app actual, y qué ticket afecta a cada una.
>
> ### B1. Fallos actuales
>
> Leí estos puntos en el código; reprodúcelos con una prueba que falle antes de corregirlos.
>
> | # | Fallo | Dónde |
> |---|---|---|
> | a | **Un usuario de solo lectura puede sustituir una luminaria.** El middleware trata los `POST` como `view` y `ReplaceLuminaireRequest::authorize()` devuelve `true` | `EnforceFieldOpsTenantAccess`, `ReplaceLuminaireRequest` |
> | b | **Un usuario de solo lectura puede borrar fotos.** `destroy` no exige `fieldops.media`; el middleware solo comprueba que pueda ver el activo | `FieldOpsMediaController::destroy` |
> | c | **Las posiciones tomadas en campo figuran como «backoffice».** Se deduce «campo» por el token Bearer, pero la app entra por `/auth/login/sport` con sesión por cookie, así que `position_verified_at` queda siempre vacío. Deduce el origen de la sesión en el servidor, nunca de una cabecera | `LuminaireController::resolveEditorSource` |
> | d | **Altura ambigua.** El backoffice la muestra en cm y la app actual guarda metros. Deja **cm** como unidad oficial, documéntalo en OpenAPI y añade una validación razonable (300–8000) **solo en las rutas que use LightAtlas**, para no romper la app actual | `StructureResource`, requests |
> | e | **El geocodificador añade «Belgium» a todas las direcciones.** Usa `country_code`; si no se conoce, no añadas país | `GeocodingService` |
> | f | Revisa los demás `POST` con modelo en la ruta y `POST /luminaire-frame-types/custom`: confirma que todos exigen el permiso que toca | `Routes/api.php` |
>
> ### B2. Acceso del técnico — bloquea el inventario
>
> Hoy un técnico **no puede hacer inventario**: no tiene `fieldops.view-all-clients`, y en el backoffice el selector de clientes solo aparece para usuarios con rol `client`. Solo ve los equipos de sus órdenes abiertas.
>
> El propietario ha confirmado que el técnico solo ve los clientes que se le asignen. Permite asignar clientes a técnicos desde `UserForm`, con la tabla `fo_client_user` que ya existe. No amplíes su permiso global ni le des capacidades del portal (`can_report`, `can_manage_contacts`). Conserva el acceso por órdenes abiertas (CLA-500). Revisa que un técnico asignado no aparezca como contacto del cliente ni reciba sus avisos, porque comparten la misma tabla.
>
> Pruebas: el técnico asignado ve y crea; el no asignado recibe 403; al desactivar la asignación pierde el acceso; los usuarios cliente siguen igual.
>
> ### B3. Postes: instalación, código y varios terrenos
>
> - `fo_structures.complex_id` y `fo_structures.code`, únicos juntos. Rellena los registros existentes según B0; si un poste no resuelve **una sola** instalación, la migración lo deja en `null` y lo lista, sin adivinar.
> - Genera el código dentro de una transacción que bloquee la instalación, contando también los borrados. Prueba la concurrencia.
> - Rutas para añadir y quitar un terreno. Permite `terrain_ids` vacío.
> - Al quitar un terreno de un poste, limpia el `terrain_id` de sus frames y posiciones.
> - **Sensible:** la propiedad de un poste hoy se calcula por sus terrenos. Pasa a calcularse por `complex_id`, con los terrenos como respaldo si es `null`. Revisa `FieldOpsTenantService`, `MaintenanceEquipmentContextService` (que además toma «el primer terreno»), `StructureProximityService`, `WorkOrderReportingService`, `ComplexCountsService`, los filtros de `LuminaireController::index`, `ComplexController`, el portal del cliente y Filament. El aislamiento entre clientes debe seguir fallando cerrado: todas sus pruebas actuales tienen que pasar sin cambios.
>
> ### B4. Frames sin límite y con terreno
>
> - Quita el máximo de 2: la constante, `StructureHasFrameCapacity` y los controles de Filament en `LuminaireFrameResource` y `LuminaireFramesRelationManager`.
> - `fo_luminaire_frames.terrain_id` y `sort_order`; `fo_luminaire_positions.terrain_id` para la excepción.
> - Valida que el terreno pertenezca al poste. Si un frame está en varios postes, vale cualquiera de los terrenos de esos postes.
> - Prueba: al sustituir una luminaria con excepción, la nueva conserva el terreno.
>
> ### B5. Contornos y archivo de terrenos
>
> - Tabla `fo_terrain_outlines` con versiones, según el contrato. Añade una columna `geojson` opcional y vacía para contornos irregulares futuros.
> - Archivar y restaurar con `fieldops.update`. Un terreno archivado no aparece en listados salvo `include_archived=1`.
> - Catálogo `terrain-types`: añade medidas por defecto (`default_length_m`, `default_width_m`) para las plantillas por deporte.
>
> ### B6. Mapa e instalaciones
>
> - `GET /complexes/map` y `GET /complexes/{id}/map`, registradas antes del comodín `{complex}`. Sin consultas por fila: fija un número máximo de consultas en una prueba.
> - `country_code` en `fo_complexes`, rellenado por la sincronización si CAFCA lo tiene.
> - `PATCH /complexes/{id}`: la app solo necesita `lat`, `lng` y `zoom`. Nombre y dirección los sobrescribe CAFCA cada noche, así que dejan de aceptarse **por el API** una vez confirmado que ningún consumidor los envía.
> - La sincronización nunca pisa una ubicación ya puesta. Añade la prueba si falta.
> - `meta` en los listados paginados.
>
> ### B7. Reintentos sin duplicados
>
> Los iPads tienen SIM, así que no hay modo sin conexión completo, pero la app reintentará los envíos fallidos. Implementa `client_uuid` (único y opcional) en la creación de terrenos, postes, frames y luminarias. Repetir la petición devuelve 200 con el registro ya creado; un uuid de otro usuario devuelve 409.
>
> ### B8. Servicio: averías y órdenes
>
> - **Tipos de equipo:** acepta también poste y terreno, con alias `luminaire`, `electrical_board`, `structure`, `terrain`. Mantén los nombres de clase actuales, que ya usa Claesen-Client.
> - **Instantánea y propietario** (`snapshot`, `resolveClientId`, `assertCanReportEquipment`) deben funcionar con los cuatro tipos.
> - **Project manager** (confirmado por el propietario):
>   - listar y ver las órdenes de los clientes que puede ver; hoy `applyAccessScope` y `authorizeWorkerOrPlanner` solo le muestran las suyas, así que no puede validar lo que no ve;
>   - `convert`, `respond` y `return`, hoy solo para administradores;
>   - planificar (`updatePlanning` ya existe en el servicio, falta la ruta).
> - El técnico sigue viendo solo sus órdenes. El cliente sigue sin ver órdenes.
> - `GET /assignable-employees` reutiliza la regla de `assertAssignableEmployee`.
> - Avisa al cliente cuando se planifica o cambia la fecha de su visita, si hoy no ocurre.
>
> ## Terminado cuando
>
> - Cada ticket tiene pruebas de 200/201, 401, 403 por rol, 422 y aislamiento entre clientes.
> - `bin/wt-test` de FieldOps pasa completo, sin pruebas borradas ni debilitadas.
> - El OpenAPI coincide con lo implementado.
> - Textos nuevos en `nl`, `en`, `fr` y `de`.
> - La guía de FieldOps y el registro de decisiones están al día.
>
> ## Fuera de alcance
>
> Frontend, Claesen-Client, modo sin conexión completo, contornos irregulares, copiar datos de OpenStreetMap, agrupación en el servidor y cualquier módulo ajeno a FieldOps, salvo `UserForm` en B2.
- L2 (2026-12-10, user):

> GO para el ticket B0 y el plan de la sección 5.
>
> Ajustes:
> - El nombre correcto es «LightAtlas». El archivo es docs/FieldOps/lightatlas-backend-plan.md; corrige también la rama.
> - Crea el ticket en el equipo de Linear que usa los números CLA-. CLAUDE.md lo llama «Claesen», no «Web».
> - Las notas de /tmp se pierden al reiniciar: guarda las consultas SQL en el plan.
>
> Decisiones:
> 1. Frames: revoco la regla de máximo 2 por poste. Regístralo.
> 2. Altura: apruebo height_cm como dato oficial, pero la altura pasa de B1 a B3.
>    - No rellenes todo con height × 100: el backoffice guarda cm y Sport guarda metros en la misma columna. De 1 a 60 son metros (×100); de 300 a 8000 ya son cm; lo demás queda en null y se lista.
>    - El servidor mantiene sincronizadas height (metros) y height_cm, venga el cambio de Sport, del backoffice o de LightAtlas.
>    - Cambia Q4 para que cuente cuántos postes caen en cada rango.
> 3. Instalaciones: de acuerdo. Acepta nombre y dirección de Sport, pero ignóralos sin error.
> 4. Sport: LightAtlas lo sustituirá cuando iguale sus funciones y pase un piloto real. Hasta entonces Sport sigue en producción. Revisa la razón de FO-006: en el código de Sport no encontramos ejecución sin conexión. Si la confirmas, dímelo antes de registrar la decisión.
> 5. Project manager: confirmado, solo por el API.
>
> País: no bloquea nada. country_code queda en null mientras no se conozca.
>
> Añade al contrato, para B6: complexes.location_confirmed_at.
> - Motivo: la sincronización geocodifica sola casi todas las instalaciones, así que tener lat/lng no significa que estén bien ubicadas.
> - null = sin ubicar o ubicación automática aproximada. Las existentes quedan en null.
> - Lo rellena un PATCH con lat/lng, o guardarlas desde el backoffice. El PUT de Sport solo si las coordenadas cambian. La sincronización nunca lo rellena ni pisa una ubicación confirmada.
> - Inclúyelo en GET /complexes/map.
>
> Al terminar B0 haz el commit, muéstrame el hash y espera mi GO para B1. B1 y B2 no necesitan las consultas; B3 sí.

- L3 (2026-12-10, evidence): Linear CLA-812 created in team key CLA (Linear name «Web»; CLAUDE.md calls it «Claesen»), In Progress. Branch renamed `lightatla` → `cubanote816/cla-812-fo-lightatlas-b0-contrato-openapi`; worktree moved to `.worktrees/lightatlas`.
- L4 (2026-12-10, evidence, T3): FO-006 (`CLAUDE.md`, CLA-328, 2026-09-22) keeps Sport as «la app dedicada de ejecución offline en campo». Explorer verdict: deployed Sport (`Claesen-Sport-updateing`, branch `deploy`, `.github/workflows/deploy.yml` → `service.claesen-verlichting.be`) has no offline execution: VitePWA precaches the shell only, no `runtimeCaching`, no IndexedDB/queue/background sync; `offlineMode` preference is never read. Local scaffold `Claesen-Sport` (`main`, not deployed) only persists reads 24 h + offline banner. Reported to owner; D4 not registered yet (S7).
- L5 (2026-12-10, evidence): B0 committed as `e83b61d4` (5 files, ~5.4k lines, of which ~4.9k are the OpenAPI YAML). Slice boundary: B0 is one docs-only commit, over the ~400-line guideline because of the contract file; delivery shape decided at publish time. Worker finding: technicians get 403 on work-order create/execute today (plan §5.1 corrected).
- L6 (2026-12-11, user): «go B1» → CLA-813 created, branch `cubanote816/cla-813-fo-lightatlas-b1-fallos-de-autorizacion` from `e83b61d4`; plan presented.
- L7 (2026-12-11, user): «go» (GO for the B1 plan: a ReplaceLuminaireRequest requires `update`; b destroy requires Gate `media`; c server-side session marker `fieldops.client_app` set by `/auth/login/sport`, matched by user_id, cleared on logout/other logins, backoffice editor web routes force `backoffice`, header ignored; e optional `countryCode`, no country when null, country part of cache key; f `/luminaire-frame-types/custom` requires `fieldops.create`; middleware POST default unchanged).
- L8 (2026-12-11, user):

> D4 confirmado: LightAtlas sustituirá a Sport cuando iguale sus funciones y pase un piloto real. Hasta entonces Sport sigue en producción.
> - Razón: FO-006 conservaba Sport por la ejecución sin conexión, y tu revisión confirma que la app desplegada no la tiene. Registra que esta decisión reemplaza a FO-006.
> - Condición para retirar Sport: el piloto debe comprobar que un corte de señal no pierde ni duplica lo que escribe el técnico.
> - Apruebo incluirlo en el commit de B1, aunque es documentación de B0.
>
> Antes de las suites completas de FieldOps y Core:
> - El PC tiene menos de 1 GB de memoria libre y WSL no respondió a dos consultas. Espera a que termine la ejecución de cla-798 y no la detengas.
> - Corre primero una suite y luego la otra, nunca a la vez.
> - Si algo falla por tiempo o conexión, repítelo una vez antes de tratarlo como fallo del código.
> - Repetir es solo para esos fallos: si falla una comprobación de la prueba, investígala.
>
> En el informe para el GO técnico incluye una tabla por fallo (a, b, c, e, f): prueba, resultado antes, resultado después, y qué pasa con técnico, project manager, admin y solo lectura.

- L9 (2026-12-11, evidence): B1 worker mxi77hkt-d-yqkl failed with a runtime fault («process cleanup unconfirmed; capacity quarantined») after writing tests only (CustomLuminaireFrameTypeTest, FieldOpsMediaTest, GeocodingServiceTest, LuminaireReplacementTest, new FieldOpsEditorSourceTest); no production code changed, no test run left in the container. Host memory ~1 GB available. Continuing inline (small, understood fixes; avoids another subagent process under memory pressure).
- L10 (2026-12-11, evidence): B1 inline fixes a, b, c, e, f. RED run of the 5 changed test classes: 16 failed / 65 passed (15 new tests failing for the expected reason; 1 existing failure from a missing `public/build` in the worktree, fixed by copying the ignored build from the main checkout). GREEN run: 81 passed (314 assertions). First full FieldOps suite run died with exit 255 when WSL restarted (uptime 6 min at 09:01); `/tmp` was wiped, logs now in `~/.cache/lightatlas-b1/`. Retrying once per owner rule (L8).
- L11 (2026-12-11, evidence): full FieldOps suite retry after WSL restart: 660 passed (2730 assertions), 613 s, exit 0. Core suite started (job-2).
- L12 (2026-12-11, evidence): full Core suite: 596 passed, 1 skipped (2499 assertions), 524 s, exit 0.
- L13 (2026-12-11, evidence): independent verifier (static only, baseline e83b61d4): S11–S15 PASS, S16 FAIL on coverage (PM/admin/other roles for custom type and media destroy; token-login marker clearing; Sport-cookie cross-client). Minor: Filament and Microsoft logins do not clear the marker (plan L7 says any login must). Worker mxit25iv-3-s8q1 adds the clear to ClearAuthenticatedViaMarker (Login/Logout listener) test-first and the missing tests.
- L14 (2026-12-11, evidence): worker mxit25iv-3-s8q1: ClearAuthenticatedViaMarker also forgets the field marker on every Login/Logout. RED 2 failed (marker survived login()/Logout), GREEN 80 passed (365 assertions) on EditorSource/Media/CustomType/AuthMarkerTrust/MicrosoftSessionMfaExemption/SportLogin/Login filter. +8 tests (PM/admin/financial/hr/client roles, token-login clear, Sport-cookie cross-client 403). Final FieldOps then Core suites running (job-3).
- L15 (2026-12-11, evidence): final suites after listener change: FieldOps 668 passed (2767 assertions, exit 0); Core 596 passed + 1 pre-existing skip (2499 assertions, exit 0). Logs ~/.cache/lightatlas-b1/final-*.log. Awaiting technical GO.
- L16 (2026-12-11, user): «go» (technical GO for B1). Committed `9e489330` on `cubanote816/cla-813-fo-lightatlas-b1-fallos-de-autorizacion` (stacked on B0 `e83b61d4`; ~1.1k lines, ~874 of them tests). Slice boundary: one commit per ticket; B0+B1 branch ≈6.6k lines because of the OpenAPI file; delivery shape (chained PRs B0 → B1) decided at publish time. No push.
- L17 (2026-12-11, user):

> GO para el ticket y el plan de B2. Todavía sin código: enséñame antes el plan.
>
> El plan debe resolver estos puntos, que he visto en el código:
>
> 1. Capacidades: CreateUser y EditUser ponen can_report = true por defecto. Para un técnico, el servidor debe guardar siempre is_active = true, can_view = true, can_report = false y can_manage_contacts = false, sin depender de campos ocultos del formulario.
> 2. Privacidad: ClientContactController::index devuelve todos los usuarios del cliente sin filtrar por rol. Con B2, el cliente vería el nombre y el correo de los técnicos. Filtra por rol client.
> 3. Guardado: EditUser solo sincroniza clientes si el rol es client, y CreateUser los asigna sin comprobar el rol. Permite solo client y technician, y comprueba el rol en el servidor.
> 4. Cambio de rol: si alguien deja de ser técnico, borra sus asignaciones. Un técnico que pasa a client no puede heredarlas como accesos al portal.
> 5. Alcance: al asignar un cliente, FieldOpsTenantService::canView() también le abre todas las órdenes de ese cliente. El técnico debe ver solo sus órdenes; de las averías de sus clientes, solo lectura. Compruébalo en listados, detalle, fotos, estadísticas y exportación.
>
> Pruebas: cada punto anterior, más estas: el técnico asignado ve y crea; el no asignado recibe 403; al quitar la asignación pierde el acceso; conserva los equipos de sus órdenes abiertas; las pruebas de aislamiento actuales pasan sin cambios.

- L18 (2026-12-11, evidence): CLA-814 created (In Progress, blocked by CLA-813). Branch `cubanote816/cla-814-fo-lightatlas-b2-asignar-clientes-a` from `9e489330`. Explorer map: work-order list/show/stats/export/mutations already ignore the pivot (applyAccessScope + authorizeWorkerOrPlanner), but canView() opens client work orders via the pivot (route-bound middleware passes); maintenance requests index/show and records/stats are client-scoped; request resource shows internal messages/attachments to any non-client; role changes (changeRolesAction) never clean fo_client_user; notifications never use fo_client_user.
- L19 (2026-12-11, user): «B2: decido así las dos preguntas. - Mensajes internos de las averías: el técnico puede leerlos en las averías de sus clientes asignados, pero no escribir ni cambiar estados. - Historial de mantenimiento: el técnico puede leer el historial de las instalaciones de sus clientes asignados, sin exportarlo ni ver estadísticas globales. Si esto contradice tu recomendación, explícame la diferencia antes de aplicarlo. Implementa B2 después de CLA-816, no a la vez.» Difference explained (statistics 403 for technicians); no objection.
- L20 (2026-12-11..13, evidence): publication. B1 `region=be` fix `48e89661`. PRs #168 (B0) and #169 (B1) blocked by `composer audit` → CLA-816: #170 (39 lock changes, brick/math pinned ^0.18) merged `8ab2ef74` and deployed (Laravel 13.46.0); #178 laravel/pint 1.32.3 merged `1094f11f` (pint --test: 809 files, identical before/after, separate decision). CLA-817 opened (Verify deployment false negative). #169 merged into B0 (`1b7f32dc`), #168 merged into main `6dc3ef58` = single deploy of B0+B1 on 2026-12-13 14:08 Brussels; Deploy step OK, agreed health check (csrf 204 + fieldops 401 JSON) OK, owner checks: 13.46.0, supervisor RUNNING, 0 new log errors. Production has no active luminaires. Rollback branch deleted.
- L21 (2026-12-13, user): «si funcina en local funciona en prod tienes mi ok para empezar con B2». B2 branch recreated from `origin/main` (`6dc3ef58`).
- L22 (2026-12-13, user decision via choice): worker found S25 (as first applied: stats 403) conflicts with 4 existing tests in MaintenanceRecordTenantScopeTest that S23 keeps unchanged. Owner chose: «“Global” = across all clients (recommended)» — technician statistics stay scoped to assigned clients; no existing test changes; add a test that another client's data never appears.
- L23 (2026-12-13, evidence): B2 worker mxlvware-2-rdbl: FieldOpsClientAssignmentService (new), canView technician work orders by employee_id only, contacts index client-role only, Create/EditUser + changeRolesAction, lang nl/en/fr/de. RED 34 failed / 25 passed; GREEN 235 passed + 1 test artifact fixed (class re-run 23 passed). Existing ExternalWorkerAccountTest kept unchanged (external non-technician client_ids discarded). Static verifier mxlwqvu3-3-r2mu and docs worker mxlwqvv9-4-14h0 launched.
- L24 (2026-12-13, evidence): independent verifier mxlwqvu3-3-r2mu unavailable: «No API key found for openai-codex» (provider login missing in the runtime). Not retried; reported to owner.
- L25 (2026-12-13, evidence): B2 docs worker: Core/FieldOps guides en+nl, decisions log CLA-814, plan, OpenAPI, inventory, handoff; coverage 64/64. Full suite on final B2 state: 5260 passed, 4 skipped, 1 failed (GeminiEuResidencyTest, local GEMINI_API_URL only), 5799 s. Independent verify still blocked (openai-codex login).
- L26 (2026-12-13, evidence): verifier relaunch mxm38cv8-5-5uil failed again: «No API key found for openai-codex». Not retried; owner decision requested.
- L27 (2026-12-13, evidence): independent review on Sonnet 5.5 (gentle-ai-explore mxm51x7b-6-hkl3, gentle-ai-verify unavailable on openai-codex; owner: «sigue con sonnet 5.5»): PASS S17–S25, no blockers/majors. Minors: M1 tech→tech+client (and client→client+tech) keeps rows; M2 tech→tech+broad role keeps rows the service later refuses, and EditUser update is not in one transaction with the sync; M3 OpenAPI x-permissions stale on intake/suggest, work-orders assigned/history/stats/export, contacts not modelled. Missing tests: technician reads internal attachment; technician without employee_id; M1/M2. Fixing in scope (worker).
- L28 (2026-12-13, evidence): review fixes (worker mxm594y0-7-0ev0): FieldOpsClientAssignmentService::categoryForRoles; changeRolesAction detaches on any category change (M1/M2); EditUser update+sync in one transaction; OpenAPI technician x-permissions corrected (M3; confirm/reopen/cancel and contacts are not modelled paths — unchanged, tests assert technician 403). RED 6 failed / 52 passed; GREEN 210 passed. Full suite rerun started.
- L29 (2026-12-14, evidence): previous full-suite-2.log interrupted mid-run at Opportunities 23/87 (FieldOps 695 passed, Core 613 passed + 1 skip inside it). Pint --test flagged 6 style issues across the 15 touched PHP files; fixed with Pint (15/15 PASS) and verified OpenAPI YAML_OK. Final sequential suites after Pint (job-1, exit 0): FieldOps 695 passed (2891 assertions, 1492 s), Core 613 passed + 1 pre-existing skip (2599 assertions, 778 s), docs coverage 64 passed (113 assertions, 146 s). Logs ~/.cache/lightatlas-b2/final-*.log. Awaiting technical GO.
- L30 (2026-12-14, user): «go» (technical GO for B2). Committing on `cubanote816/cla-814-fo-lightatlas-b2-asignar-clientes-a` (base `6dc3ef58`; 25 files, mostly tests and docs; one commit per ticket). No push.
- L31 (2026-12-14, user + evidence): B2 committed `04f28609`, pushed, PR #180 CI green (Static checks + PHPUnit), merged to `main` (`e58846ef`, deploy run 49380573118), Linear CLA-814 Done. Owner decision: LightAtlas replaces Sport at `https://service.claesen-verlichting.be`, root `/`. Read-only audit confirmed: only `WorkOrderOperationalNotification` (worker audience) links to `{fieldops.field_app_url}/app/tasks`; `roleGateForFrontend()` resolves that origin to `appSource: sport` (`technician`, `project_manager`, `super_admin`, `admin`; `viewer` blocked before `Auth::login`); Microsoft OAuth callback never calls `FieldOpsClientApp::markFieldLogin()`. Registered as Linear CLA-824.
- L32 (2026-12-14, evidence, prod Q1-Q5): executed on `prod-priv-01` (MySQL 8.4.8 Percona). Q1: `complexes_active=900`, `complexes_total=900` (all with `client_id`); `terrains=0`, `structures=0`, `frames=0`, `luminaires=0`, `positions=0`, `electrical_boards=0`, `work_orders=0`, `requests=0`, FieldOps `media=0`. Q2 integrity: all `0`. Q3/Q4/Q5: empty set. B3 unblocked.
- L33 (2026-12-14, user): confirmed `code` stays `P1, P2, P3...` (without terrain; future physical plates can compose `C{complex_id}-{code}` + QR), merged PR #180, and gave GO for CLA-824 plan.
- L34 (2026-12-14, evidence): CLA-824 worker mxnqb6yi-2-koo4 implemented S26 (MicrosoftAuthController guard after Auth::login + regenerate + markMicrosoft; RED 3 failed / 25 passed -> GREEN 71 passed, Pint 3/3 PASS; docs updated). Independent read-only review on Sonnet 5.5 (mxnrd7lp-3-n7gj): PASS across S26, session security, tests, and docs (0 blockers, 0 majors, 0 minors). Final sequential suites (job-1, exit 0): FieldOps 703 passed (2961 assertions, 1080 s), Core 614 passed + 1 pre-existing skip (2601 assertions, 340 s), docs coverage 64 passed (113 assertions, 148 s). Logs ~/.cache/lightatlas-cla824/final-*.log. Awaiting technical GO.
- L35 (2026-12-15, user): «go» (technical GO for CLA-824 commit, push, and PR against main).
- L36 (2026-12-16, user + evidence): PR #181 (CLA-824) CI green (Static checks + PHPUnit), merged to `main` (`277838d3`, deploy run 49750982275), Linear CLA-824 Done. Owner gave GO for B3 plan. Linear CLA-836 created (In Progress). Branch `cubanote816/cla-836-fo-lightatlas-b3-postes-complex_id-code` created from `origin/main` (`277838d3`).
- L37 (2026-12-16, evidence): B3 (CLA-836) initial worker mxputkl6-2-2l7o wrote 53 RED tests (StructureB3MigrationTest + StructureB3Test) before timing out on slow RefreshDatabase bash; relaunched worker mxpxlb9d-3-d8nh stalled at starting. Completed inline (Batches 1-5) after observing RED on both files. Fixed 2 edge cases (out-of-range height double-sync in Structure::saving; lock test fixture ordering) -> focused B3 62/62 PASS; fixed 4 legacy pre-B3 assertions (StoreStructureRequest emits error on both complex_id & terrain_ids so StructureCrudTest passes untouched; StructureProximityAlertTest & TerrainFilamentTest updated to Filament data.height_cm=900 verifying both height_cm=900 and height=9 per D2). Independent read-only review on Sonnet 5.5 (mxq1f1ek-1-ip9a): PASS S27-S32/S9/S16 (0 blockers, 0 majors, 0 minors). Pint PASS (all touched PHP files), OpenAPI YAML_OK. Final sequential suites (job-4, exit 0): FieldOps 757 passed (3255 assertions, 467 s), docs coverage 64 passed (113 assertions, 107 s). Logs ~/.cache/lightatlas-b3/final-*.log. Awaiting technical GO.
- L38 (2026-12-16, user): «go» (technical GO for B3 / CLA-836 commit, push, and PR against main; one commit per ticket, ~2.3k lines of which >1.15k are new tests).
- L39 (2026-12-16, evidence): PR #185 merged (`fa9b6d19`, deploy run `49826996671` Deploy SUCCESS, CLA-836 Done) after separate Symfony security update CLA-837 (PR #186, `7ffdedd3`, merged `640ac405`, deploy run `49816726225` Deploy SUCCESS, CLA-837 Done) cleared 34 2026-12-16 composer audit advisories.
- L40 (2026-12-16, user): GO for Ticket A (CLA-847: OpenAPI contract for 6 AI routes + real activation routes `/auth/activate` & `/auth/setup-password` + C15 planned with `base_version` in B5 and `version`/`expected_version`/`client_uuid`+EXIF in B7 + hardening of the 4 global catalog AI routes) followed by B4.
- L41 (2026-12-16, evidence): CLA-847 implemented and verified. RED observed on both catalog AI write/scope gaps (201/200 instead of 403). GREEN: 7 AI suites **32 passed (138 assertions)** + tenant isolation (`FieldOpsTenantAuthorizationTest` + `TechnicianClientAssignmentTest`) **68 passed (325 assertions)** = **100 passed (463 assertions)**, Pint **10/10 PASS**, OpenAPI YAML + `$ref` check **OPENAPI_REFS_OK** (86 paths, 172 schemas). Independent read-only verifier (`57f918a7`): **PASS** (0 blockers, 0 majors, 3 minor OpenAPI polish items fixed and re-verified). Awaiting technical GO to commit, push, and open PR.
- L42 (2026-12-16, user + evidence): CLA-847 committed `29f6ccb0`, PR #189 CI green (Static checks 18s + PHPUnit 29m41s), merged to main (`8fb44117`, deploy run `49895860756` Deploy SUCCESS), Linear CLA-847 Done. Opened B4 Linear CLA-849 (`cubanote816/cla-849-fo-lightatlas-b4-frames-sin-limite` from `8fb44117`). RED observed: `LuminaireFrameB4Test` 7/7 failed. Implemented migration `039`, `FrameTerrainService`, model/API/Filament/i18n/OpenAPI/docs updates.
- L43 (2026-12-16, evidence): B4 (CLA-849) independent review (`7ccc3dd0`) caught 1 blocker (`LuminaireFramesRelationManager` `DetachAction` missing prune), 1 major (reactive `afterStateUpdated` in `LuminaireFrameResource`/`LuminaireResource`), and 2 minors (`CreateLuminaire` null-safe key + stale comment). All 4 fixed in 1 batch + regression test; scoped recheck **PASS** (0 blockers, 0 majors, 0 minors). Final post-fix verification: docs coverage **64 passed** (`docs:check-modules` OK), Batch 1 (`LuminaireFrameB4Test` + `LuminaireFrameFilamentTest` + `LuminaireCrudTest` + `LuminaireReplacementTest` + `LuminaireFilamentTest`) **89 passed (581 assertions)**, Batch 2 (`StructureB3Test` + `StructureCrudTest` + `StructureFilamentTest` + `ClientPortalInfrastructureTest` + `LuminaireFrameCrudTest`) **117 passed (469 assertions)**, Pint **PASS**, OpenAPI **OPENAPI_OK** (86 paths, 172 schemas). Awaiting technical GO to commit, push, and open PR.
- L44 (2026-12-17, user + evidence): B4 (CLA-849, PR #191) CI green (Static checks 18s + PHPUnit 20m45s), merged to main (`03eb55e9`, deploy run `50010663521` Deploy SUCCESS), Linear CLA-849 Done. Owner gave GO for B5 plan. Linear CLA-855 created (`cubanote816/cla-855-fo-lightatlas-b5-contornos-con-versiones` from `03eb55e9`). RED observed: `TerrainB5Test` 6/6 failed. Implemented migration `040` (`fo_terrain_outlines`, `fo_terrains.archived_at`, `fo_terrain_types.default_length_m`/`default_width_m` + idempotent backfill), `TerrainOutlineService` (`lockForUpdate` + C15 `base_version` -> 409), `POST /archive` & `/restore` with `Gate::authorize('update')`, archived consumer exclusions, `TerrainTypeSeeder` defaults, Filament UI, 4-locale i18n, route snapshots, OpenAPI, and FieldOps `en`/`nl` guides. Verification: Batch 1 (`TerrainB5Test` + `TerrainCrudTest` + `TerrainFilamentTest`) **40 passed (236 assertions)**, Batch 2 (`ModuleDocumentationCoverageTest` + `ModuleGuideCoverageTest` + `ComplexCrudTest` + `ComplexFilamentTest` + `ClientPortalInfrastructureTest` + `CatalogFilamentTest`) **111 passed (258 assertions)** (docs coverage **64/64**), Batch 3 (`FieldOpsTenantAuthorizationTest` + `StructureB3Test` + `LuminaireFrameB4Test`) **95 passed (524 assertions)**, `RouteInventorySnapshotTest` **2 passed (4 assertions)** = **248 passed (1,022 assertions)**; Pint **23/23 PASS**; OpenAPI **OPENAPI_OK**; independent read-only verifier (`70de9a09`) **PASS** (0 blockers, 0 majors, 4 minor observations). User gave technical GO («go») to commit, push, and open PR against `main`.
- L45 (2026-12-17, user + evidence): Separate security update CLA-857 (`guzzlehttp/guzzle 7.18.0 -> 7.19.1`, `guzzlehttp/psr7 2.13.7 -> 2.13.8`, PR #199, merged `10e34ba0`, deploy `50094443350` Deploy SUCCESS, CLA-857 Done) cleared 2026-12-17 `GHSA-jxpx-53gf-mvvw`. B5 (CLA-855, PR #198) CI green (Static checks 21s + PHPUnit 34m16s), merged to main (`b46f526d`, deploy run `50139114644` Deploy SUCCESS), Linear CLA-855 Done. Owner gave GO for B6 plan. Linear CLA-860 created (`cubanote816/cla-860-fo-lightatlas-b6-mapa-de-instalaciones` from `b46f526d`). RED observed: `ComplexB6Test` 6/6 failed. Implemented migration `041` (`fo_complexes.country_code` D6 + `location_confirmed_at` D7), `ComplexMapService` (`GET /complexes/map` before `/{complex}` + `GET /complexes/{complex}/map`, O(1) query budget, archived terrains excluded, grouped `photos_count` and fail-closed `open_requests`), `PUT`/`PATCH /complexes/{complex}` D3 + D7, Filament `EditComplex` + `ComplexResource`, `ComplexRelationDeliverySyncService` forwarding `country_code` & preserving `zoom`/`location_confirmed_at`, and `FieldOpsPagination::meta()` on all 7 plain paginated list endpoints. Independent read-only verifier (`4847e026`) caught 2 fixture typos in `ComplexB6Test` + 2 minor polish items -> all 4 fixed in 1 batch -> scoped recheck **PASS** (0 blockers, 0 majors, 0 minors). Local verification: `ComplexB6Test` **6 passed (184 assertions)** (O(1) proven: 14->11 and 26->23 queries), `ComplexCrudTest` + `ComplexFilamentTest` + `SyncComplexesFromRelationDeliveriesTest` + `GeocodingServiceTest` **49 passed**, docs coverage **64/64**, `FieldOpsTenantAuthorizationTest` + `TerrainCrudTest` + `LuminaireFrameCrudTest` + `ElectricalBoardCrudTest` **112 passed (378 assertions)**, `RouteInventorySnapshotTest` **2 passed (4 assertions)** = **233 passed, 0 failed**; Pint **21/21 PASS**; OpenAPI **OPENAPI_OK**. User gave technical GO («go») to commit, push, and open PR against `main`.
- L46 (2026-12-19, evidence + user): B7 Lote 2a found a real bug from the review fix: `FrameTerrainService` filtered `fo_luminaires` by a non-existent `is_current` column (SQLSTATE 42S22). Fixed to `whereIn('active_position_id', …)`. Retest 13/13, Lote 2b 154/154, full FieldOps suite 791/791. Independent verifier unavailable (Antigravity quota exhausted); owner chose «Aceptar los tests como prueba» and gave «GO: commit + push + PR». Pre-existing out-of-scope finding: `LuminaireController.php:144` filters `where('is_current', …)` on a non-existent column (separate ticket proposed). User guides en/nl unchanged: B7 changes no user-visible screen.
