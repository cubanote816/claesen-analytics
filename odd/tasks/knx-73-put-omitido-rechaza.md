# KNX-73 · El PUT de aparatos de oficina no borra un aparato que omite: lo rechaza

Linear KNX-73. Rama `feat/knx-73-put-omitido-rechaza` desde `origin/electrobertels/knx-48-plano-ia-v2` (`a7419730`,
incluye KNX-68 vía #128), en el worktree `.worktrees/knx-68`. Reglas del repo (`CLAUDE.md`, `docs/ai/project-protocol.md`):
plan + GO (dado 2026-12-26), sólo este ticket, tests relevantes, actualizar `CLAUDE.md` y `handoff.md`, un commit dedicado,
sin push automático. Código y comentarios en inglés. Tests:
`docker exec -u sail -w /var/www/html/.worktrees/knx-68 -e DB_DATABASE=testing_knx68_testing knx-api-tmp php artisan test --filter=…`
(una suite por vez, timeouts largos; `KnxPlanAiAuthorizationTest` falla por entorno, conocido).

## Specs

- **S1 Omitido = rechazado.** Linear: "Hoy `PUT /projects/{code}/plans/{documentId}/devices` reemplaza el conjunto de
  oficina: un aparato que no es de obra y que el cuerpo **omite** se borra de la base (…). Eso choca con la decisión de
  KNX-68 «Borrar = rechazar (oculto y recuperable)», sin borrado definitivo." Decisión del dueño (2026-12-26, plan YOLO):
  "an office PUT that omits an existing non-field device turns it into `rejected` (hidden, recoverable) instead of
  deleting it." (opción 1 del ticket: "Lo omitido pasa a `rejected` (oculto y recuperable) en vez de borrarse.")
- **S2 Marcadores.** Decisión del dueño (2026-12-26): "Igual que reenviarlo como rejected (recomendado)": un omitido
  conserva `rejected_in_field` y pierde `restored_in_field`, la misma regla que el PUT ya aplica a un `rejected` explícito.
- **S3 Revisión igual que hoy.** Aceptación Linear: "con la revisión vigente, un PUT que omite un aparato de oficina no lo
  borra (queda rechazado o el PUT falla sin escribir), y la revisión de la página se comporta igual que hoy."
- **S4 Plan aprobado (GO 2026-12-26).** Actualizar en su lugar por `provisionalId` en vez de borrar + insertar (los ids
  de los reenviados se conservan); reenviar un `provisionalId` rechazado lo revive con el estado enviado; sin migración;
  docs `docs/Knx/openapi.yaml` (PUT), `docs/Knx/knx-kantoor-backend.md:238`, `docs/Knx/handover-frontend.md:102-105`.

## Tasks

| ID | Specs | Ruta | Commit |
|----|-------|------|--------|
| T1 PUT: omitido → `rejected` con la regla de marcadores, update en su lugar por `provisionalId`, tests (incl. cambio de `KnxPlanDevicesTest.php:599`), docs. Risk: items 1 y 3 | S1–S4 | worker + verificación independiente | este commit (KNX-73) |

## Log

- **L1** (2026-12-26, dueño): "leé el plan YOLO de Engram y arrancá" (plan Engram #718: "Backend: present a plan first
  (repo rule), then KNX-73 with tests and a migration only if needed.")
- **L2** Plan presentado; GO del dueño: "GO, implementá el plan"; marcadores: "Igual que reenviarlo como rejected
  (recomendado)".
- **L3** Mapa (explorer): borrado en `Modules/Knx/Http/Controllers/PlanDeviceController.php:183-187` (`source != 'field'`),
  reinserción `:189-237`, marcadores `:168-179`/`:206-208`, 409 `:153-155`, bump `:231`; `STATUSES` en
  `Modules/Knx/Models/KnxPlanDevice.php:23`; índice único (document_id, page, provisional_id); el test que fija el borrado
  es `Modules/Knx/tests/Feature/KnxPlanDevicesTest.php:599` (:604-616).
- **L4** (worker T1) Implementado en `PlanDeviceController@update`: upsert en su sitio por (documento, página,
  `provisionalId`) bajo el bloqueo de página; el omitido no-`field` pasa a `rejected` (conserva `rejected_in_field`,
  pierde `restored_in_field`; una fila ya en ese estado no se toca); `field` y revisión/409/422 como antes; sin migración.
  - RED (`--filter=KnxPlanDeviceOmissionTest`, código sin tocar): `Tests: 8 failed, 3 passed (39 assertions)`;
    fallan: omitted→rejected (`Failed asserting that 1 is identical to 3.`), lista vacía, marcadores, ids conservados
    (`Failed asserting that two arrays are identical.`), revivir ×2 / revivir marcador de obra / per-page
    (`ModelNotFoundException` / `two arrays are identical`); pasan los 3 de PRESERVE (bump una vez, 409 obsoleto, 422).
  - GREEN: OmissionTest `11 passed (68 assertions)`; KnxPlanDevicesTest `28 passed (258 assertions)`;
    KnxPlanDeviceRevisionTest `11 passed (71)`; KnxFieldPlanDeviceTest `40 passed (261)`;
    KnxPlanDeviceMigrationTest `9 passed (36)`; OpenApiContractTest `6 passed (212)` (re-ejecutado tras los docs).
  - Tests existentes cambiados: `KnxPlanDevicesTest::test_put_replaces_the_page_set_atomically…` (ahora
    `test_put_updates_the_page_set_atomically_rejects_the_omitted_and_leaves_other_pages_alone`: omitido → `rejected`,
    lista vacía → todos los de oficina `rejected`) y `test_a_field_device_the_put_omits_is_kept…` (ya no usa `sole()`
    sobre toda la tabla: D1 omitido queda `rejected`, D7 de obra intacto).
- **L5** Verificación independiente de `56946522`: S1–S4 cumplidos, sin bloqueantes. Suites: Omission 11, PlanDevices 28,
  Revision 11, FieldPlanDevice 40, OpenApiContract 6 (todas exit 0) + 5 sondas (visibilidad de obra tras omitir, ciclo
  del asignador D<n> con revivir, 422 sin escritura, reenvío con otra `source`, idempotencia). Bajo el mismo lock que las
  escrituras de obra; el índice único no puede duplicarse. Kantoor ya oculta los `rejected` (toggle), su 409 no se rompe.
  No bloqueantes: el `summary` del PUT decía «Reemplaza» (corregido en este commit); el mock de Kantoor
  (`replacePageDevices`) sigue borrando lo omitido (difiere del backend real; seguimiento en Kantoor). OpenApiContract
  tras la corrección: 6 passed.
