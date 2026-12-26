# LightAtlas — plan del backend FieldOps

> Ticket: CLA-812 (B0) · Rama: `cubanote816/cla-812-fo-lightatlas-b0-contrato-openapi` · Creado: 2026-12-10
> Seguimiento: `odd/tasks/lightatlas.md` · Contrato máquina: `docs/api/fieldops-v1-openapi.yaml`

LightAtlas es la nueva app de campo para iPad (otro repositorio). Sustituirá a Claesen Sport **cuando iguale sus funciones y pase un piloto real**; hasta entonces Sport sigue en producción y no puede romperse, igual que el backoffice Filament y Claesen-Client.

Este documento es la fuente para los tickets B1–B8: contrato compartido, decisiones del propietario, diagnóstico de B0 y las consultas que una persona debe ejecutar antes de B3.

## Índice

1. Contrato del API compartido
2. Decisiones del propietario
3. Diagnóstico B0
4. Consultas de solo lectura (FieldOps y CAFCA)
5. Consumidores y tickets afectados
6. Tickets B1–B8 con los ajustes de B0

---

## 1. Contrato del API compartido

Copia literal del contrato acordado (idéntico en el prompt del backend y del frontend). Ningún lado lo cambia por su cuenta: si algo no se puede cumplir, se propone el cambio y se espera el GO. Los añadidos aprobados después están en §1.6.

Prefijo: `/api/v1/fieldops`. Respuestas `{ success, data }`. Lo nuevo es **aditivo**: ningún campo ni ruta actual cambia de significado.

### 1.1 Reglas del dominio

1. **Poste (`structure`)**: pertenece a una instalación (`complex_id`). Puede iluminar cero, uno o varios terrenos de esa misma instalación. Cuenta una sola vez por instalación.
2. **Código de poste (`code`)**: lo genera el servidor, único por instalación: `P1`, `P2`, `P3`… Nunca se reutiliza, aunque el poste se borre. No es editable. No existe un número físico en el poste.
3. **Frame**: un poste tiene los que hagan falta, sin máximo. Cada frame ilumina un terreno por defecto (`terrain_id`).
4. **Luminaria**: hereda el terreno de su frame. Puede tener una excepción, que se guarda en la **posición** y no en la luminaria, para que sobreviva a una sustitución.
5. **Terreno (`terrain`)**: tiene un contorno propio y con versiones. Nuestro contorno es el oficial; la foto satélite y OpenStreetMap solo son referencia visual. Corregir un contorno nunca mueve los postes.
6. **Archivar no es borrar**: un terreno archivado deja de mostrarse, conserva su historial y se puede restaurar. Un poste que se queda sin terrenos sigue en la instalación.
7. **Clientes e instalaciones**: vienen de CAFCA. La app no los crea ni cambia su nombre o dirección; solo les pone ubicación.

### 1.2 Campos nuevos

| Recurso | Campo | Tipo | Notas |
|---|---|---|---|
| structure | `complex_id` | int | Obligatorio al crear. Si un cliente antiguo no lo envía, se deduce de `terrain_ids` |
| structure | `code` | string | Solo lectura |
| structure | `terrain_ids` | int[] | Puede ir vacío si hay `complex_id` |
| luminaire_frame | `terrain_id` | int \| null | Debe ser un terreno del poste |
| luminaire_frame | `sort_order` | int | Orden de arriba abajo en el poste |
| luminaire | `terrain_id` | int \| null | Solo lectura: terreno efectivo |
| luminaire | `terrain_override_id` | int \| null | Escribible; se guarda en la posición |
| terrain | `outline` | objeto \| null | Versión vigente, ver abajo |
| terrain | `archived_at` | fecha \| null | |
| complex | `country_code` | string(2) \| null | ISO, desde CAFCA si existe |
| structure, terrain, luminaire_frame, luminaire | `client_uuid` | uuid \| null | Lo genera la app al crear; reenviar el mismo uuid devuelve el registro ya creado, no un duplicado. En `POST /luminaires/{id}/replacement` (CLA-874, opcional) el mismo usuario sobre la misma luminaria recibe 200 con el resultado original; un uuid de otro usuario o de otra luminaria da 409 |

`outline`:

```json
{
  "version": 3,
  "lat": 50.871883, "lng": 4.721764,
  "length_m": 105, "width_m": 68,
  "rotation_deg": 12.5,
  "visible_on_imagery": true,
  "source": "imagery",
  "created_at": "2026-12-10T09:00:00Z",
  "created_by": { "id": 1, "name": "…" }
}
```

- `lat`/`lng` es el centro. `terrain.lat`/`lng` se mantiene sincronizado con la versión vigente.
- `rotation_deg`: rumbo del lado largo, desde el norte y en sentido horario, `0 ≤ x < 180`.
- `source`: `survey`, `as_built`, `imagery`, `gps`, `manual`.
- `visible_on_imagery: false` significa que el terreno no se distingue en la foto; la app lo dibuja discontinuo.

### 1.3 Rutas nuevas

| Método y ruta | Para qué |
|---|---|
| `GET /complexes/map` | Todas las instalaciones visibles, ligera y sin paginar: `id, name, city, country_code, lat, lng, counts, open_requests`. Las que no tienen ubicación llegan con `lat`/`lng` a `null` |
| `GET /complexes/{id}/map` | Todo lo de una instalación en una llamada: terrenos con contorno, postes con sus `terrain_ids`, frames y luminarias, cuadros, y averías abiertas. Sin fotos, solo su número |
| `PUT /structures/{id}/terrains/{terrainId}` | Añade un terreno al poste. Idempotente |
| `DELETE /structures/{id}/terrains/{terrainId}` | Lo quita. Los frames que lo usaban quedan con `terrain_id: null` |
| `PUT /terrains/{id}/outline` | Guarda una versión nueva del contorno |
| `GET /terrains/{id}/outlines` | Historial de versiones |
| `POST /terrains/{id}/archive` · `/restore` | Archivar y restaurar |
| `GET /maintenance-work-orders` | Lista con filtros `status`, `complex_id`, `assigned_employee_id`, paginada con `meta` |
| `PATCH /maintenance-work-orders/{id}/planning` | Asignar técnico, fecha y prioridad |
| `GET /assignable-employees` | Empleados que pueden recibir una orden: `id, name` |
| `POST /maintenance-work-orders/{id}/notify-client` | Aviso manual de la visita a los contactos del cliente (admin o project manager en su alcance), con `message` opcional (máx. 1000); respuesta `{sent_at, scheduled_for, recipients_count}`; 422 si la orden no está abierta, la fecha no es futura o el cliente no tiene contactos (L61) |
| `POST /structures/{id}/maintenance-work-orders` · `POST /terrains/{id}/maintenance-work-orders` | Orden sobre un poste o un terreno entero |

Los listados paginados actuales añaden `meta` (`current_page, last_page, per_page, total`) sin cambiar `data`.

### 1.4 Quién puede hacer qué

| Acción | Técnico | Project manager | Admin | Solo lectura |
|---|---|---|---|---|
| Ver instalaciones | Solo las de sus clientes asignados y los equipos de sus órdenes abiertas | Sí | Sí | Sí |
| Ubicar instalaciones; crear y editar terrenos, postes, frames, luminarias | Sí | Sí | Sí | No |
| Sustituir una luminaria; subir o borrar fotos | Sí | Sí | Sí | No |
| Archivar un terreno | Sí | Sí | Sí | No |
| Borrar postes, frames o luminarias | No | No | Sí | No |
| Iniciar y enviar una orden | La suya | La suya | Sí | No |
| Aceptar averías, planificar, devolver y validar | No | Sí | Sí | No |

### 1.5 Decisiones del propietario incluidas en el contrato

1. **Confirmada:** el técnico ve **solo las instalaciones de los clientes que se le asignen**, además de los equipos de sus órdenes abiertas. La asignación la hace un administrador en el backoffice.
2. **Confirmada:** el project manager **acepta averías, planifica, devuelve y valida desde la app**, igual que el administrador. Hoy el API le impide casi todo eso; **lo resuelve B8 (CLA-866, implementado, PR pendiente)** dentro de su alcance de clientes.

### 1.6 Añadidos aprobados después del contrato (CLA-812, 2026-12-10)

Cambios aprobados por el propietario en el GO de B0. **El prompt del frontend debe recibirlos igual**, porque el contrato es compartido.

| Recurso | Campo | Tipo | Ticket | Notas |
|---|---|---|---|---|
| structure | `height_cm` | int \| null | B3 | Altura oficial en cm, validada 300–8000 cuando viene. `height` (metros, entero) se mantiene para Sport. El servidor sincroniza ambas, venga el cambio de Sport, del backoffice o de LightAtlas |
| complex | `location_confirmed_at` | fecha \| null | B6 | `null` = sin ubicar o ubicación automática aproximada. Se incluye en `GET /complexes/map` |

`location_confirmed_at`:

- Motivo: la sincronización geocodifica sola casi todas las instalaciones, así que tener `lat`/`lng` no significa que estén bien ubicadas.
- Las instalaciones existentes quedan en `null`.
- Lo rellena un `PATCH` con `lat`/`lng`, o guardarlas desde el backoffice. El `PUT` de Sport solo si las coordenadas cambian.
- La sincronización nunca lo rellena ni pisa una ubicación confirmada.

`PUT`/`PATCH /complexes/{id}`: nombre y dirección (`name`, `street`, `city`, `zipcode`) **se aceptan sin error y se ignoran** (Sport los envía hoy en el `PUT`; CAFCA los sobrescribe cada noche). Solo se guardan `lat`, `lng` y `zoom`.

`country_code`: queda en `null` mientras no se conozca el significado del código numérico de CAFCA (§3.2). No bloquea ningún ticket.

---

## 2. Decisiones del propietario (GO de B0, 2026-12-10)

| # | Decisión | Afecta |
|---|---|---|
| D1 | Se revoca la regla «una Structure nunca tiene más de 2 luminaire frames» (`docs/ai/fieldops-decisions-log.md`). Un poste tiene los frames que hagan falta | B4 |
| D2 | `height_cm` es el dato oficial. La altura pasa de B1 a B3. Relleno por rangos: 1–60 son metros (×100); 300–8000 ya son cm; el resto queda en `null` y se lista. El servidor mantiene sincronizadas `height` (metros) y `height_cm` | B3 |
| D3 | El `PUT` de instalaciones de Sport sigue aceptando nombre y dirección, pero se ignoran sin error | B6 |
| D4 | LightAtlas sustituirá a Sport cuando iguale sus funciones y pase un piloto real; hasta entonces Sport sigue en producción. **Reemplaza a FO-006**: la app desplegada no tiene ejecución sin conexión. Condición para retirar Sport: el piloto debe comprobar que un corte de señal no pierde ni duplica lo que escribe el técnico (2026-12-11) | Retirada de Sport, B7 |
| D5 | El project manager acepta averías, planifica, devuelve y valida **solo por el API** (no tiene panel Filament, CLA-205). **Cerrada en B8 (CLA-866, 2026-12-25)** | B8 |
| D6 | `country_code` queda en `null` mientras no se conozca; no bloquea nada | B6 |
| D7 | Nuevo campo `complexes.location_confirmed_at` (§1.6) | B6 |

---

## 3. Diagnóstico B0

### 3.1 Modelo de datos actual

| Tabla | Columnas clave | Borrado lógico |
|---|---|---|
| `fo_complexes` | `client_id`, `relation_id`, `delivery_seq_nr`, `lat`, `lng`, `zoom` | sí |
| `fo_terrains` | `complex_id` NOT NULL, `terrain_type_id`, `lat`, `lng` | sí |
| `fo_structures` | `structure_type_id`, `height` INT nullable, `lat`, `lng`; **sin `complex_id`** | sí |
| `fo_structure_terrain` | `structure_id`, `terrain_id` | **no** |
| `fo_luminaire_frames` | `luminaire_frame_type_id` | sí |
| `fo_luminaire_frame_structure` | `luminaire_frame_id`, `structure_id` | **no** |
| `fo_luminaire_positions` | `luminaire_frame_id`, `frame_position`, `frame_x/y` | **no** |
| `fo_luminaires` | `luminaire_frame_id`, `luminaire_position_id`, `active_position_id`, `removed_at` | sí |
| `fo_electrical_boards` + pivotes con complejo, terreno y poste | | sí (pivotes no) |
| `fo_maintenance_work_orders` | `status`, `client_id`, `maintainable_type/id` | sí |
| `fo_maintenance_requests` | `client_id`, `status`, `maintainable_type/id`, `work_order_id` | sí |

- La instalación de un poste se deduce hoy por `fo_structure_terrain → fo_terrains.complex_id`. `Structure::terrainComplexId()` toma el primer terreno que devuelve la consulta: no es determinista con varios terrenos.
- Los pivotes no tienen `deleted_at`: un terreno o poste borrado conserva sus filas de pivote. Las consultas filtran `deleted_at` en las tablas padre.
- Borrar una instalación no borra sus terrenos.
- `maintainable_type` y `media.model_type` guardan el nombre de clase completo (no hay morph map).

### 3.2 Datos reales

- El repo afirma uso real: `CLAUDE.md` («el dominio de mantenimiento SÍ está en uso real en producción», 2026-07-04) y `Structure.php` (postes con 2+ terrenos «en producción»). No hay conteos de producción documentados; solo de dev (883/887 instalaciones geocodificadas, 22 órdenes).
- **Altura**: el backoffice la etiqueta «Height (cm)»; Sport en producción envía metros enteros (4–40) a la misma columna. Por eso el relleno de `height_cm` va por rangos (D2, Q4).
- **Conteos de producción (2026-12-14, `prod-priv-01`, CLA-824):** Q1 = 900 instalaciones activas y 900 totales, todas con `client_id`; 0 terrenos, postes, frames, luminarias, posiciones, cuadros, órdenes, averías y media de FieldOps. Q2 todo 0; Q3, Q4 y Q5 vacías → B3 desbloqueado.
- **Dominio (CLA-824):** LightAtlas vive en `https://service.claesen-verlichting.be`, raíz `/` (`fieldops.field_app_url`). `WorkOrderOperationalNotification` enlaza a los trabajadores a `{field_app_url}/app/tasks`. El callback de Microsoft hacia ese origen (rol sport) fija ahora `fieldops.client_app`, igual que `/auth/login/sport`; Filament, portal, Safety y orígenes desconocidos no lo fijan; `viewer` sigue bloqueado.
- Los resultados de §4 deciden cómo se rellenan `complex_id`, `code` y `height_cm` en B3. **B1 y B2 no los necesitan; B3 sí.**

### 3.3 País en CAFCA

- `relation.country` y `relation_delivery.country` existen como `smallint` nullable (`docs/vint/docs/schema_full_context.md`). No hay tabla de países en el volcado del esquema: **no se sabe qué número es cada país**.
- `SyncMirrorDataService` copia `relation.country` al espejo como texto con valor por defecto `'BE'`; `relation_delivery.country` se ignora; `fo_complexes` no tiene país.
- Los códigos postales llegan con prefijo de país (`BE3570`): posible pista.
- `GeocodingService` añade `'Belgium'` a toda dirección, y ese texto forma parte de la clave de `fo_geocoding_cache` (`sha1` de la dirección). Cambiar el texto invalida la caché, pero la sincronización solo geocodifica instalaciones sin `lat` ni `lng`, así que el impacto queda acotado. B1e debe probarlo.
- Decisión D6: `country_code` queda en `null` mientras no se conozca.

### 3.4 Sincronización de instalaciones

- `fieldops:sync-complexes-from-relation-deliveries`, diaria tras `intelligence:sync-mirror` (04:00).
- Sobrescribe en cada ejecución `client_id`, `name`, `street`, `city`, `zipcode`; restaura instalaciones borradas.
- Solo geocodifica si `lat` y `lng` son `null`; nunca toca `zoom`. Prueba existente: `SyncComplexesFromRelationDeliveriesTest::test_rerunning_is_idempotent_and_does_not_overwrite_manually_pinned_coordinates`. Falta probar `zoom` y, en B6, `location_confirmed_at`.

### 3.5 Choques con las reglas del repo y cómo se resuelven

| Regla del repo | Choque | Resolución |
|---|---|---|
| Registro de decisiones: máximo 2 frames por poste («límite físico real») | B4 | Revocada (D1) |
| `CLAUDE.md` FO-006: «Sport NO se deprecia, se reposiciona» | LightAtlas sustituirá a Sport | D4 reemplaza a FO-006 (2026-12-11) |
| `CLAUDE.md`: «el backoffice valida y cierra» | El PM valida desde la app | Confirmado por el propietario, solo por API (D5). **Hecho en B8 (CLA-866):** la regla de `CLAUDE.md`, `docs/ai/module-contracts.md` y `docs/FieldOps/fieldops-sprint-handoff.md` dice que validar, devolver y planificar se hace desde el backoffice o, el project manager dentro de sus clientes, por el API |
| Órdenes solo sobre luminaria o cuadro; `FoMaintenanceRecord` polimórfico luminaria/cuadro | B8 añade poste y terreno | **Hecho en B8 (CLA-866):** reglas actualizadas; el poste resuelve exactamente un cliente; un terreno archivado no recibe averías ni órdenes (422) |
| La propiedad de un poste se calcula por sus terrenos | B3 la pasa a `complex_id` | Previsto en B3, con los terrenos como respaldo si `complex_id` es `null` |
| Altura sin unidad documentada | `height_cm` oficial | D2 |

---

## 4. Consultas de solo lectura

Para que las ejecute una persona con acceso de lectura. Solo `SELECT`; no modifican nada. Entregar el resultado antes de B3. **Ejecutadas en producción el 2026-12-14: ver §3 (900 instalaciones, resto en 0, Q3–Q5 vacías).**

### 4.1 FieldOps (MySQL 8)

- **Q1** conteos: activos y totales de instalaciones, terrenos, postes (con más de un terreno, sin terreno, en más de una instalación, en exactamente una), frames (en más de un poste, sin poste), postes con más de 2 frames, luminarias, posiciones, cuadros, órdenes y averías por estado, y fotos por tipo.
- **Q2** integridad: filas de pivote que apuntan a registros borrados, terrenos vivos de instalaciones borradas, luminarias en frames borrados, instalaciones sin cliente, postes sin altura y tipos de equipo usados en órdenes y averías.
- **Q3** postes que **no** se resuelven a exactamente una instalación viva: en B3 quedan con `complex_id` en `null` y se listan.
- **Q4** postes por rango de altura (D2): `1–60` metros (×100), `300–8000` cm, el resto a `null`.
- **Q5** lista de postes cuya altura queda a `null` en B3.

```sql

-- Query 1: metrics
WITH
sa AS (SELECT id FROM fo_structures WHERE deleted_at IS NULL),
stc AS (
  SELECT st.structure_id, t.id AS terrain_id, t.complex_id
  FROM fo_structure_terrain st
  JOIN fo_terrains t  ON t.id = st.terrain_id AND t.deleted_at IS NULL
  JOIN fo_complexes c ON c.id = t.complex_id  AND c.deleted_at IS NULL),
per AS (
  SELECT sa.id AS sid, COUNT(DISTINCT stc.terrain_id) AS n_t, COUNT(DISTINCT stc.complex_id) AS n_c
  FROM sa LEFT JOIN stc ON stc.structure_id = sa.id GROUP BY sa.id),
fl AS (
  SELECT fs.luminaire_frame_id AS fid, fs.structure_id AS sid
  FROM fo_luminaire_frame_structure fs
  JOIN fo_luminaire_frames f ON f.id = fs.luminaire_frame_id AND f.deleted_at IS NULL
  JOIN fo_structures s ON s.id = fs.structure_id AND s.deleted_at IS NULL),
fpf AS (SELECT fid, COUNT(DISTINCT sid) n FROM fl GROUP BY fid),
fps AS (SELECT sid, COUNT(DISTINCT fid) n FROM fl GROUP BY sid)
SELECT 'complexes_active' m, COUNT(*) n FROM fo_complexes WHERE deleted_at IS NULL
UNION ALL SELECT 'complexes_total', COUNT(*) FROM fo_complexes
UNION ALL SELECT 'terrains_active', COUNT(*) FROM fo_terrains WHERE deleted_at IS NULL
UNION ALL SELECT 'terrains_total', COUNT(*) FROM fo_terrains
UNION ALL SELECT 'structures_active', COUNT(*) FROM fo_structures WHERE deleted_at IS NULL
UNION ALL SELECT 'structures_total', COUNT(*) FROM fo_structures
UNION ALL SELECT 'structures_active_with_>1_live_terrain', COUNT(*) FROM per WHERE n_t > 1
UNION ALL SELECT 'structures_active_with_0_live_terrain', COUNT(*) FROM per WHERE n_t = 0
UNION ALL SELECT 'structures_active_with_0_pivot_rows_at_all', COUNT(*) FROM sa WHERE NOT EXISTS (SELECT 1 FROM fo_structure_terrain x WHERE x.structure_id = sa.id)
UNION ALL SELECT 'structures_active_spanning_>1_complex', COUNT(*) FROM per WHERE n_c > 1
UNION ALL SELECT 'structures_active_resolving_to_exactly_1_complex', COUNT(*) FROM per WHERE n_c = 1
UNION ALL SELECT 'frames_active', COUNT(*) FROM fo_luminaire_frames WHERE deleted_at IS NULL
UNION ALL SELECT 'frames_total', COUNT(*) FROM fo_luminaire_frames
UNION ALL SELECT 'frames_active_linked_to_>1_active_structure', COUNT(*) FROM fpf WHERE n > 1
UNION ALL SELECT 'frames_active_with_0_active_structure', COUNT(*) FROM fo_luminaire_frames f WHERE f.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM fl WHERE fl.fid = f.id)
UNION ALL SELECT 'structures_active_with_>2_frames', COUNT(*) FROM fps WHERE n > 2
UNION ALL SELECT 'structures_active_with_exactly_2_frames', COUNT(*) FROM fps WHERE n = 2
UNION ALL SELECT 'luminaires_active(deleted_at null)', COUNT(*) FROM fo_luminaires WHERE deleted_at IS NULL
UNION ALL SELECT 'luminaires_active_not_removed', COUNT(*) FROM fo_luminaires WHERE deleted_at IS NULL AND removed_at IS NULL
UNION ALL SELECT 'luminaires_total', COUNT(*) FROM fo_luminaires
UNION ALL SELECT 'luminaire_positions_total(no soft delete)', COUNT(*) FROM fo_luminaire_positions
UNION ALL SELECT 'luminaire_positions_with_active_luminaire', COUNT(DISTINCT active_position_id) FROM fo_luminaires WHERE active_position_id IS NOT NULL AND deleted_at IS NULL
UNION ALL SELECT 'electrical_boards_active', COUNT(*) FROM fo_electrical_boards WHERE deleted_at IS NULL
UNION ALL SELECT 'electrical_boards_total', COUNT(*) FROM fo_electrical_boards
UNION ALL SELECT CONCAT('work_orders_active:', status), COUNT(*) FROM fo_maintenance_work_orders WHERE deleted_at IS NULL GROUP BY status
UNION ALL SELECT 'work_orders_active_all', COUNT(*) FROM fo_maintenance_work_orders WHERE deleted_at IS NULL
UNION ALL SELECT 'work_orders_total', COUNT(*) FROM fo_maintenance_work_orders
UNION ALL SELECT CONCAT('requests_active:', status), COUNT(*) FROM fo_maintenance_requests WHERE deleted_at IS NULL GROUP BY status
UNION ALL SELECT 'requests_active_all', COUNT(*) FROM fo_maintenance_requests WHERE deleted_at IS NULL
UNION ALL SELECT 'requests_total', COUNT(*) FROM fo_maintenance_requests
UNION ALL SELECT CONCAT('media:', SUBSTRING_INDEX(model_type, CHAR(92), -1), ':', collection_name), COUNT(*) FROM media WHERE model_type LIKE '%FieldOps%' GROUP BY model_type, collection_name;

-- Query 2: integrity diagnostics
SELECT 'pivot_rows_to_soft_deleted_terrain', COUNT(*) FROM fo_structure_terrain st JOIN fo_terrains t ON t.id = st.terrain_id WHERE t.deleted_at IS NOT NULL
UNION ALL SELECT 'pivot_rows_from_soft_deleted_structure', COUNT(*) FROM fo_structure_terrain st JOIN fo_structures s ON s.id = st.structure_id WHERE s.deleted_at IS NOT NULL
UNION ALL SELECT 'active_terrains_under_soft_deleted_complex', COUNT(*) FROM fo_terrains t JOIN fo_complexes c ON c.id = t.complex_id WHERE t.deleted_at IS NULL AND c.deleted_at IS NOT NULL
UNION ALL SELECT 'frame_pivot_rows_to_soft_deleted_frame', COUNT(*) FROM fo_luminaire_frame_structure fs JOIN fo_luminaire_frames f ON f.id = fs.luminaire_frame_id WHERE f.deleted_at IS NOT NULL
UNION ALL SELECT 'frame_pivot_rows_to_soft_deleted_structure', COUNT(*) FROM fo_luminaire_frame_structure fs JOIN fo_structures s ON s.id = fs.structure_id WHERE s.deleted_at IS NOT NULL
UNION ALL SELECT 'active_luminaires_on_soft_deleted_frame', COUNT(*) FROM fo_luminaires l JOIN fo_luminaire_frames f ON f.id = l.luminaire_frame_id WHERE l.deleted_at IS NULL AND f.deleted_at IS NOT NULL
UNION ALL SELECT 'active_complexes_with_null_client', COUNT(*) FROM fo_complexes WHERE deleted_at IS NULL AND client_id IS NULL
UNION ALL SELECT 'structures_active_height_null', COUNT(*) FROM fo_structures WHERE deleted_at IS NULL AND height IS NULL
UNION ALL SELECT CONCAT('maintainable_type_wo:', SUBSTRING_INDEX(maintainable_type, CHAR(92), -1)), COUNT(*) FROM fo_maintenance_work_orders GROUP BY maintainable_type
UNION ALL SELECT CONCAT('maintainable_type_req:', SUBSTRING_INDEX(maintainable_type, CHAR(92), -1)), COUNT(*) FROM fo_maintenance_requests GROUP BY maintainable_type;

-- Query 3: active structures NOT resolving to exactly one live complex (B3 backfill list)
SELECT s.id AS structure_id,
       COUNT(DISTINCT st.terrain_id) AS pivot_terrains_all,
       GROUP_CONCAT(DISTINCT st.terrain_id ORDER BY st.terrain_id) AS terrain_ids,
       GROUP_CONCAT(DISTINCT CASE WHEN t.deleted_at IS NOT NULL THEN t.id END) AS soft_deleted_terrain_ids,
       GROUP_CONCAT(DISTINCT t.complex_id ORDER BY t.complex_id) AS complex_ids_all,
       GROUP_CONCAT(DISTINCT CASE WHEN t.deleted_at IS NULL AND c.deleted_at IS NULL THEN t.complex_id END ORDER BY t.complex_id) AS live_complex_ids,
       COUNT(DISTINCT CASE WHEN t.deleted_at IS NULL AND c.deleted_at IS NULL THEN t.complex_id END) AS n_live_complexes
FROM fo_structures s
LEFT JOIN fo_structure_terrain st ON st.structure_id = s.id
LEFT JOIN fo_terrains t  ON t.id = st.terrain_id
LEFT JOIN fo_complexes c ON c.id = t.complex_id
WHERE s.deleted_at IS NULL
GROUP BY s.id
HAVING n_live_complexes <> 1
ORDER BY n_live_complexes DESC, s.id;

-- Query 4: postes por rango de altura (relleno de height_cm en B3)
SELECT CASE
         WHEN height IS NULL               THEN '0_null'
         WHEN height BETWEEN 1 AND 60      THEN '1_metros_1-60 (x100)'
         WHEN height BETWEEN 300 AND 8000  THEN '2_cm_300-8000'
         ELSE                                   '3_otro (null + listar)'
       END AS rango,
       SUM(deleted_at IS NULL)     AS activos,
       SUM(deleted_at IS NOT NULL) AS borrados,
       MIN(height) AS min_h, MAX(height) AS max_h
FROM fo_structures
GROUP BY rango
ORDER BY rango;

-- Query 5: postes cuya altura no encaja en ningún rango (quedarán con height_cm = null)
SELECT id, height, deleted_at
FROM fo_structures
WHERE height IS NOT NULL
  AND NOT (height BETWEEN 1 AND 60 OR height BETWEEN 300 AND 8000)
ORDER BY id;
```

### 4.2 CAFCA (SQL Server, solo lectura)

Columnas de país, posibles tablas de consulta, claves foráneas y distribución de valores con ejemplos de código postal para deducir qué número es cada país. No bloquea ningún ticket (D6).

```sql
SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_NAME IN ('relation','relation_delivery')
  AND (COLUMN_NAME LIKE '%countr%' OR COLUMN_NAME LIKE '%land%' OR COLUMN_NAME LIKE '%pays%' OR COLUMN_NAME LIKE '%nation%')
ORDER BY TABLE_NAME, ORDINAL_POSITION;

SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES
WHERE TABLE_NAME LIKE '%countr%' OR TABLE_NAME LIKE '%land%' OR TABLE_NAME LIKE '%nation%' OR TABLE_NAME LIKE '%pays%';

SELECT fk.name, OBJECT_NAME(fk.parent_object_id) AS child, c.name AS col, OBJECT_NAME(fk.referenced_object_id) AS parent
FROM sys.foreign_keys fk
JOIN sys.foreign_key_columns fkc ON fkc.constraint_object_id = fk.object_id
JOIN sys.columns c ON c.object_id = fkc.parent_object_id AND c.column_id = fkc.parent_column_id
WHERE OBJECT_NAME(fk.parent_object_id) IN ('relation','relation_delivery') AND c.name = 'country';

SELECT 'relation' AS src, country, COUNT(*) n, MIN(zipcode) zip_min, MAX(zipcode) zip_max, MIN(city) city_sample
FROM relation WHERE tp_customer = 1 GROUP BY country
UNION ALL
SELECT 'relation_delivery', country, COUNT(*), MIN(zipcode), MAX(zipcode), MIN(city)
FROM relation_delivery WHERE fl_active = 1 GROUP BY country
ORDER BY src, n DESC;
```

---

## 5. Consumidores y tickets afectados

Repositorios revisados (solo lectura, 2026-12-10):

- **Claesen Sport en producción**: `Claesen-Sport-updateing`, rama `deploy`. Entra por `POST /api/v1/auth/login/sport` con **cookie de sesión** (no token); envía la cabecera literal `Authorization: Bearer session` y `X-FieldOps-Editor: frontend`, que el backend ignora.
- **Claesen-Client** (portal del cliente): `Claesen-Client`, rama `main`. Solo lee `data`; no usa el CRUD de inventario.
- `Claesen-Sport` (rama `main`, sin remoto) es una maqueta local, no está en producción.

### 5.1 Claesen Sport (producción)

| Ruta | Uso | Ticket | Riesgo y regla |
|---|---|---|---|
| `GET /complexes` (`search`, `client_id`), `GET /complexes/{id}` | Listado paginado hasta página corta (50) | B2, B6 | `meta` se añade sin tocar `data`, `success` ni `per_page` |
| `PUT /complexes/{id}` con `name, city, street, lat, lng, zoom, client_id` | Ubicar y editar instalación | B6 | Nombre y dirección se aceptan y se ignoran sin error (D3); `location_confirmed_at` solo si cambian las coordenadas (§1.6) |
| `GET /clients`, `/clients/{id}` | Selector | B2 | Igual para usuarios actuales |
| `GET /terrains`, `/terrains/count`, `/terrains/{id}`; `POST /terrains`; `PUT /terrains/{id}` | Inventario | B5, B7 | Terreno archivado: fuera de listados y del conteo, pero `GET /terrains/{id}` sigue respondiendo |
| `GET /structures?terrain_id=`, `/structures/{id}`; `POST /structures` con `terrain_ids:[id]` y `height` en metros; `PUT /structures/{id}` | Inventario | B3 | `complex_id` se deduce de `terrain_ids`; `height` sigue en metros y el servidor sincroniza `height_cm` (D2) |
| `POST /luminaire-frames` con `structure_ids:[id]`; `GET /luminaire-frames/{id}`, `/{id}/luminaires` | Inventario | B4, B7 | `terrain_id` y `sort_order` opcionales |
| `POST /luminaires`, `PUT /luminaires/{id}` (posición, `frame_x/y`, `position_version`) | Inventario | B1c, B4 | El origen «campo» se deduce de la sesión de Sport en el servidor |
| `POST /{modelType}/{id}/media` | Fotos y documentos | B1b | El técnico debe conservar `fieldops.media` |
| `POST /luminaire-frame-types/custom`, rutas de visión | Catálogo | B1f | Si se exige permiso, el técnico debe tenerlo |
| `POST /luminaires/{id}/maintenance-work-orders`, `…/execute`; `GET /maintenance-work-orders/assigned`, `history`, `stats`, `export`; `POST /{id}/start`, `/submit` | Órdenes | B8 | Crear y `execute` solo admin, super_admin y PM (`StoreMaintenanceWorkOrderRequest`, `ExecuteMaintenanceWorkOrderRequest`): un técnico recibe 403. `start`/`submit` sobre la suya. B8 no cambia lo del técnico |
| Catálogos, `/pin-catalog`, `/maintenance-types`, historiales, notificaciones, `/me` | Lectura | — | Sin cambios |

No usa: `POST /luminaires/{id}/replacement` (acepta `client_uuid` opcional desde CLA-874; Sport no cambia), `DELETE /media/{id}`, `return`/`validate`/`override`, averías, `PATCH /complexes`.

### 5.2 Claesen-Client (portal)

| Ruta | Ticket | Riesgo y regla |
|---|---|---|
| `GET /client-portal/infrastructure` | B3, B4, B5 | La forma actual (instalación → terrenos → postes → frames → posiciones) no cambia; terrenos archivados fuera |
| `GET /clients`; `GET/PATCH /clients/{id}/contacts[/{user}]`; `POST …/contacts/invitations` | B2 | Un técnico asignado no aparece como contacto ni recibe avisos del cliente (comparten `fo_client_user`) |
| `GET/POST /maintenance-requests`, `intake/suggest`, `/{id}`, `messages`, `attachments`, `confirm`, `reopen`, `cancel` | B8 | Envía y lee `maintainable_type` con el **nombre de clase completo**. La salida sigue con nombres de clase; los alias solo se aceptan en la entrada |
| `GET /luminaires/{id}/maintenance-records`, `/electrical-boards/{id}/maintenance-records` | — | Sin cambios |
| Notificaciones | B8 | **Hecho (CLA-866, L61):** el aviso de visita **no es automático**: `POST /maintenance-work-orders/{id}/notify-client` (admin o project manager en su alcance, mensaje propio opcional de hasta 1000 caracteres) avisa a los contactos del cliente por el canal actual (base de datos y correo), solo órdenes abiertas con fecha futura; `planned` la primera vez, `rescheduled` si cambió la fecha desde el último aviso, `planned` de nuevo como recordatorio si no cambió; queda como evento `client_notified` y `client_notice` en la orden |

### 5.3 Fallos de B1 confirmados en el código

> **Corregidos en CLA-813 (2026-12-11):** a, b, c, e y f. Detalle en `docs/ai/fieldops-decisions-log.md` (CLA-813).

- `EnforceFieldOpsTenantAccess` trata `GET` y `POST` como `view`: un `POST` sobre un modelo de la ruta no exige permiso de escritura.
- `ReplaceLuminaireRequest::authorize()` devuelve `true` (B1a).
- `DELETE /media/{media}` solo comprueba que se vea el activo; no exige `fieldops.media` (B1b).
- `LuminaireController::resolveEditorSource` deduce «campo» del token Bearer; Sport usa sesión, así que todo queda como «backoffice» (B1c).
- `POST /luminaire-frame-types/custom` no exige ningún permiso `fieldops.*` (B1f).
- `return` es solo admin; `validate`/`override` admiten PM; `start`/`submit`/`show` solo admin o el asignado (B8). **Resuelto en B8 (CLA-866):** `return`, `convert`, `respond`, `planning` y el detalle/listado admiten al PM dentro de sus clientes.
- Las rutas nuevas literales bajo `/complexes` deben registrarse antes de `complexes/{complex}` (B6).

---

## 6. Tickets B1–B8 con los ajustes de B0

| Ticket | Ajustes de B0 |
|---|---|
| B1 Fallos actuales | Sin el punto d (altura), que pasa a B3 (D2). B1e: país solo si `country_code` se conoce; hoy siempre `null` → sin país; probar el efecto en la caché de geocodificación |
| B2 Acceso del técnico | Sin cambios de B0. **Hecho, pendiente de GO (CLA-814, 2026-12-13):** el administrador asigna clientes al técnico en el formulario de usuario (`FieldOpsClientAssignmentService`, capacidades fijas sin portal), el técnico ve solo sus órdenes, lee averías e historial de sus clientes (estadísticas acotadas a ellos, L22) y el cambio de rol borra las asignaciones; los técnicos de producción no tienen asignaciones aún: asignarlas tras el despliegue |
| B3 Postes | **Implementado y desplegado (CLA-836, PR #185, 2026-12-16):** migración aditiva `complex_id`, `code` (`P1, P2…` con `lockForUpdate`), `height_cm` (300–8000 cm sincronizado con `height` m), rutas `PUT/DELETE /structures/{id}/terrains/{terrainId}` (hook B4 con `Schema::hasColumn`), propiedad por `complex_id` con respaldo de terrenos si `null` en todos los servicios y Filament. |
| Contrato IA + Activación + C15 | **CLA-847 (2026-12-16):** 6 rutas de IA documentadas en OpenAPI + hardening en las 4 rutas globales de catálogo (`fieldops.create` en escritura y `hasActiveFieldOpsScope` para técnicos). Documentadas las rutas reales de activación (`POST /api/v1/auth/activate` y `POST /api/v1/auth/setup-password`; `/register/activate/{token}` y `/register/finish/{token}` no existen). Propuesta **C15** añadida al contrato como `planned` (`base_version` en B5; `version`, `expected_version` → 409 y `client_uuid` + EXIF en fotos en B7). |
| B4 Frames | **Implementado y desplegado (CLA-849, PR #191, `03eb55e9`, 2026-12-17):** tope de 2 frames revocado y eliminado (D1); `fo_luminaire_frames.terrain_id` + `sort_order` y `fo_luminaire_positions.terrain_id` (`terrain_override_id` sobrevive sustituciones); validación y limpieza multi-poste en `FrameTerrainService` (API + Filament); OpenAPI, guías en/nl y lang nl/en/fr/de al día. |
| B5 Contornos y archivo | **Implementado y desplegado (CLA-855, PR #198, `b46f526d`, 2026-12-17):** tabla `fo_terrain_outlines` con versiones (`lockForUpdate`, `geojson` nullable, sincroniza `terrain.lat/lng` sin mover postes, `base_version` opcional C15 → 409); `fo_terrains.archived_at` (rutas `POST /archive` y `/restore` con `fieldops.update`, `include_archived=1` en listados/conteos, exclusión en `ComplexCountsService`, portal y Filament manteniendo historia y `GET /terrains/{id}`); `fo_terrain_types.default_length_m`/`default_width_m` sembrados y editables en Filament; OpenAPI, guías en/nl y lang nl/en/fr/de al día. |
| B6 Mapa e instalaciones | **Implementado y desplegado (CLA-860, PR #202, `9fecde6e`, 2026-12-17):** migración aditiva/reversible `041` (`fo_complexes.country_code` D6 y `location_confirmed_at` D7); `GET /complexes/map` (antes de `/{complex}`) y `GET /complexes/{complex}/map` en `ComplexMapService` con presupuesto fijo O(1) de consultas (sin N+1, `photos_count` y `open_requests` agrupados, terrenos archivados excluidos); `PUT`/`PATCH /complexes/{id}` aceptan e ignoran nombre/dirección (D3) y gestionan `location_confirmed_at` (`PATCH` siempre con `lat`/`lng`, `PUT` solo si cambian, `EditComplex` en Filament al guardar coordenadas); `ComplexRelationDeliverySyncService` pasa `country_code` y preserva `zoom` y `location_confirmed_at`; `meta` (`FieldOpsPagination`) añadido a los 7 listados paginados; snapshots de rutas (+2), OpenAPI, lang `nl/en/fr/de` y guías `en`/`nl` al día. |
| B7 Reintentos | **Implementado (CLA-861, 2026-12-18):** migración aditiva/reversible `042` (`client_uuid` único en `fo_terrains`, `fo_structures`, `fo_luminaire_frames`, `fo_luminaires` y `media`; `uploaded_by_user_id` en `media`; `version` con default `1` en las 6 tablas de infraestructura). Reintentos idempotentes en `POST /terrains`, `/structures`, `/luminaire-frames`, `/luminaires` y `/{modelType}/{modelId}/media` (200 con registro existente si mismo usuario y activo/mismo destino; 409 si otro usuario, borrado o distinto destino; captura de race `UniqueConstraintViolationException` + limpieza de archivo huérfano en media). Concurrencia optimista **C15** (`HasOptimisticVersion` + `lockForUpdate`): `version` en las 6 entidades y en los endpoints de mapa; `expected_version` opcional en `PUT`/`PATCH` → `409` `{success: false, message, current_version, data}` sin escribir (independiente de `position_version` en luminarias; Filament y pivotes/contornos suben `version`; CAFCA no-op y traducciones IA no disparan 409). EXIF opcional (`taken_at`, `lat`, `lng`, `accuracy_m`) persistido en `media.custom_properties` y expuesto en `MediaUploaded`/`MediaPhoto`. OpenAPI (0 `x-ticket: B7`) y lang `nl/en/fr/de` al día. |
| B8 Servicio | **Implementado, PR pendiente (CLA-866, 2026-12-25, rama `cubanote816/cla-866-fo-lightatlas-b8-servicio-averias-y`):** averías y órdenes aceptan luminaria, cuadro, poste y terreno (alias `luminaire`/`electrical_board`/`structure`/`terrain` o nombre de clase en la entrada; salida con nombre de clase), con `POST /structures/{id}/maintenance-work-orders` y `POST /terrains/{id}/maintenance-work-orders`; un terreno archivado devuelve 422 en `maintainable_id`. El PM (solo por API, D5 cerrada) ve y planifica las órdenes de sus clientes (`GET /maintenance-work-orders`, detalle, `assigned`, historial, estadísticas y exportación con la misma regla; `PATCH /maintenance-work-orders/{id}/planning` con solo los campos enviados; `convert`, `respond` y `return` dentro de su alcance); `GET /assignable-employees` (`{id, name}`, empleados activos con usuario activo); aviso de visita **manual** a los contactos del cliente (`POST /maintenance-work-orders/{id}/notify-client`, admin o project manager en su alcance, mensaje opcional; solo órdenes abiertas con fecha futura; sin avisos automáticos, L61; un terreno restaurado produce una orden vencida). OpenAPI (0 `x-ticket: B8`), snapshots de rutas (+6), lang `nl/en/fr/de`, guías FieldOps `en`/`nl` y reglas de `CLAUDE.md` al día. **Aparte, en Backlog:** CLA-875 (el generador crea por adelantado la orden del ciclo siguiente; alcance reducido por L61, plan y GO primero), CLA-874 (**implementado el 2026-12-26**, rama `cubanote816/cla-874-replacement-client-uuid`: C4, `client_uuid` opcional en `POST /luminaires/{id}/replacement`; mismo usuario y misma luminaria → 200 con el resultado original sin escribir, uuid de otro usuario, de otra luminaria o de una luminaria no creada por sustitución → 409, los 422 actuales no cambian; detalle en `docs/ai/fieldops-decisions-log.md`) y CLA-865 (filtro `is_current` inexistente en `FrameTerrainService`, después de B8). Detalle: `docs/ai/fieldops-decisions-log.md` (CLA-866). |
| Pines y catálogos | **Código listo, PR pendiente (CLA-878, 2026-12-26, rama `cubanote816/cla-878-fo-lightatlas-pines-catalogos`; seguimiento `odd/tasks/lightatlas-map-pins.md`). La carga en producción NO está hecha y necesita su propio GO.** `GET /structure-types` devuelve también `code` y `pin_color` (campos que solo se añaden; Sport lee `code` solo desde `StructureTypeRef` y `/pin-catalog`, sin ningún `hinged` fijo). Migración `2026_12_30_043` separa `hinged`: la fila existente pasa a `lattice` (mismo id, los postes no se tocan) y se crea `hinged` nuevo; con la tabla vacía (producción: 0 filas en `fo_structure_types`) no hace nada. Pin `lattice` nuevo y nl «Kantelmast»/«Vakwerkmast». Los dos cambios se despliegan juntos. Valores de catálogo en una sola fuente (`FieldOpsCatalogValues`), `FieldOpsInitialCatalogSeeder` (solo tablas vacías, ids por tabla, sin eventos) y bloqueo en producción de `RebuildLuminaireCatalogSeeder`, `FieldOpsDemoDataSeeder` y `DatabaseSeeder`. Pasos, comprobación y deshacer por ids: `docs/FieldOps/lightatlas-catalog-load.md`. Pendiente: aprobación del PR y de la lista de valores, merge/deploy, GO de la carga, y avisar al frontend para que actualice el contrato. |
