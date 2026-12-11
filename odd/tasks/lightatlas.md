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
- Specs for B1–B8 are written verbatim from L1/L2 when each ticket opens.

## Tasks

| ID | Specs | Route | Commit |
|---|---|---|---|
| T1 B0 plan doc + SQL + consumers + decisions log + handoff — done, uncommitted | S1, S2, S4, S5, S6, S7, S9 | inline | — |
| T2 B0 OpenAPI contract `docs/api/fieldops-v1-openapi.yaml` — done (Redocly lint valid, 1 license warning) | S3, S8, S9 | worker | — |
| T3 B0 FO-006 offline-execution check in Sport — done; awaiting owner before registering D4 | S7 | explorer | — |
| T4 B1 current bugs (a, b, c, e, f; d moved to B3) | L1 B1 | pending GO | — |
| T5 B2 technician client assignment | L1 B2 | pending GO | — |
| T6 B3 structures complex_id, code, terrains, height_cm | L1 B3, S9 | pending GO + SQL results | — |
| T7 B4 frames unlimited + terrain | L1 B4, S6 | pending GO | — |
| T8 B5 outlines + archive | L1 B5 | pending GO | — |
| T9 B6 map + complexes + location_confirmed_at + meta | L1 B6, S8 | pending GO | — |
| T10 B7 client_uuid | L1 B7 | pending GO | — |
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
