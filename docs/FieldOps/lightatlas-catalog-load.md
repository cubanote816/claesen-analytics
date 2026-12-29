# LightAtlas — carga inicial de catálogos en producción (CLA-878)

> Runbook para una persona en `prod-priv-01`. **Esta carga NO tiene GO** del propietario: no se ejecuta hasta que el propietario haya aprobado la lista de valores (sección 6), el PR y estos comandos, y haya dado su GO aparte (decisión del 2026-12-26, `odd/tasks/lightatlas-map-pins.md` L4).
> Plan: `docs/FieldOps/lightatlas-backend-plan.md` · Decisión: `docs/ai/fieldops-decisions-log.md` (CLA-878) · Código: `Modules/FieldOps/database/seeders/FieldOpsInitialCatalogSeeder.php`, valores en `Modules/FieldOps/database/seeders/Data/FieldOpsCatalogValues.php`.

## Reglas de este documento

- **Cada comando va en una sola línea.** Cópialo entero, sin partirlo. Las sentencias SQL también: una por línea.
- Ruta de la aplicación: `/srv/www/claesen/current`. Usuario de la aplicación: `www-data`. Todos los comandos de `artisan` se ejecutan como ese usuario.
- El SQL se ejecuta en el cliente de MySQL que abre este comando (usa las credenciales de la aplicación; no las escribas ni las copies en ningún sitio): `cd /srv/www/claesen/current && sudo -u www-data php artisan db`
- Antes de empezar, la separación `hinged`/`lattice` (migración `2026_12_30_043_split_lattice_and_hinged_structure_types`) debe estar desplegada: `deploy.sh` solo ejecuta `migrate`, nunca los seeders. Con la tabla vacía esa migración no inserta nada; la fila `hinged` la crea esta carga.
- La carga **solo crea**: nunca actualiza ni borra. Una tabla con cualquier fila (también borrada con `deleted_at`) se salta entera.

## 1. Comprobaciones previas (solo lectura)

**1.1 Las 17 imágenes existen** (7 de marcos y 10 de luminarias; el 7.º marco, `roof-edge-truss.png`, desde CLA-892). Todas deben listarse sin error; si falta una, `ls` dice `No such file or directory` y la carga también se negará a escribir:

```bash
ls -l /srv/www/claesen/current/public/assets/frame-types/curved-stadium-headframe.png /srv/www/claesen/current/public/assets/frame-types/fixed-cross-arm-headframe.png /srv/www/claesen/current/public/assets/frame-types/fixed-platform-stadium-headframe.png /srv/www/claesen/current/public/assets/frame-types/lowering-headframe.png /srv/www/claesen/current/public/assets/frame-types/oval-stadium-headframe.png /srv/www/claesen/current/public/assets/frame-types/tubular-cage-headframe.png /srv/www/claesen/current/public/assets/frame-types/roof-edge-truss.png /srv/www/claesen/current/public/assets/luminaire-types/bvp518-optivision-led-gen3-5.png /srv/www/claesen/current/public/assets/luminaire-types/bvp528-optivision-led-gen3-5.png /srv/www/claesen/current/public/assets/luminaire-types/bvp418-arenavision-led-gen3-5.png /srv/www/claesen/current/public/assets/luminaire-types/bvp428-arenavision-led-gen3-5-c.png /srv/www/claesen/current/public/assets/luminaire-types/omnistar-led.png /srv/www/claesen/current/public/assets/luminaire-types/altis-sport-led.jpg /srv/www/claesen/current/public/assets/luminaire-types/tlc-for-led.jpg /srv/www/claesen/current/public/assets/luminaire-types/mvp507-optivision-hid.png /srv/www/claesen/current/public/assets/luminaire-types/mvf024-powervision-hid.png /srv/www/claesen/current/public/assets/luminaire-types/mvf403-arenavision-hid.png
```

**1.2 Recuentos por tabla** (cuentan también las filas borradas con `deleted_at`; `jobs` es la cola de trabajos). Se pega en el cliente de MySQL:

```sql
SELECT 'fo_access_types' AS tabla, COUNT(*) AS filas FROM fo_access_types UNION ALL SELECT 'fo_electrical_board_types' AS tabla, COUNT(*) AS filas FROM fo_electrical_board_types UNION ALL SELECT 'fo_safety_types' AS tabla, COUNT(*) AS filas FROM fo_safety_types UNION ALL SELECT 'fo_structure_types' AS tabla, COUNT(*) AS filas FROM fo_structure_types UNION ALL SELECT 'fo_terrain_types' AS tabla, COUNT(*) AS filas FROM fo_terrain_types UNION ALL SELECT 'fo_luminaire_frame_types' AS tabla, COUNT(*) AS filas FROM fo_luminaire_frame_types UNION ALL SELECT 'fo_luminaire_subgroups' AS tabla, COUNT(*) AS filas FROM fo_luminaire_subgroups UNION ALL SELECT 'fo_luminaire_types' AS tabla, COUNT(*) AS filas FROM fo_luminaire_types UNION ALL SELECT 'fo_maintenance_types' AS tabla, COUNT(*) AS filas FROM fo_maintenance_types UNION ALL SELECT 'jobs' AS tabla, COUNT(*) AS filas FROM jobs;
```

Esperado **antes**: las nueve tablas de catálogo a `0` salvo `fo_maintenance_types` = `2` (las filas `replacement` y `removal`, creadas por migraciones); medido así en producción el 2026-12-26 (solo lectura). `jobs` no se midió y puede no ser 0 por otros módulos: **anota su valor `N`**, la carga no debe cambiarlo. Si las nueve no cuadran, **no cargues** y avisa: la carga se saltaría las tablas con filas y el resultado no sería el de la sección 3.

**1.3 Guarda el estado de las dos filas de mantenimiento que la carga no debe tocar** (anota el resultado para compararlo en 3.3):

```sql
SELECT id, code, name, ai_translation_status, deleted_at, updated_at FROM fo_maintenance_types ORDER BY id;
```

**1.4 La migración de separación está aplicada** (queda registrada aunque con la tabla vacía no haya insertado nada):

```sql
SELECT migration FROM migrations WHERE migration = '2026_12_30_043_split_lattice_and_hinged_structure_types';
```

Debe devolver una fila. Si no, la separación no está desplegada: no sigas.

## 2. La carga

Un solo comando. Guarda la salida en un archivo con la fecha (`tee`) y la muestra por pantalla; el nombre de la clase va entre comillas para que las barras invertidas lleguen intactas:

```bash
cd /srv/www/claesen/current && sudo -u www-data php artisan db:seed --class='Modules\FieldOps\Database\Seeders\FieldOpsInitialCatalogSeeder' --force 2>&1 | tee ~/catalog-load-$(date +%F).log
```

Qué hace, en este orden:

1. Comprueba las 17 imágenes. Si falta alguna, se detiene **sin escribir nada** y nombra los archivos que faltan.
2. Abre **una transacción** con los eventos de los modelos apagados (no se encola ninguna traducción por IA: los cuatro idiomas ya vienen rellenos y las filas nuevas con columna `ai_translation_status` quedan en `complete`).
3. Carga cada grupo solo si su tabla está vacía; si no, escribe `skipped`. Mantenimiento crea solo los códigos que faltan (`preventive`, `corrective`, `emergency`) y no toca `replacement` ni `removal`.
4. Si algo falla, la transacción se deshace entera y no queda carga a medias. Los ids se imprimen **después** del commit.

**La salida** tiene una línea por tabla (`fo_access_types: created 4 [ids 1,2,3,4]`) y, al final del bloque del seeder, **una línea que empieza por `{`**: el JSON con los ids creados por tabla (`{"fo_access_types":[1,2,3,4], …}`). Esa línea es la que se usa para deshacer (sección 5). `db:seed` añade después su propio `DONE`, así que **no es la última línea**. Para sacarla del archivo: `grep '^{' ~/catalog-load-$(date +%F).log`

**Guarda el archivo `~/catalog-load-AAAA-MM-DD.log` y copia la línea JSON a un lugar seguro antes de seguir.**

## 3. Resultado esperado y cómo comprobarlo

**3.1 Recuentos esperados después** (misma consulta que 1.2):

| Tabla | Antes | Después |
|---|---|---|
| `fo_access_types` | 0 | **4** |
| `fo_electrical_board_types` | 0 | **3** |
| `fo_safety_types` | 0 | **4** |
| `fo_structure_types` | 0 | **5** |
| `fo_terrain_types` | 0 | **19** |
| `fo_luminaire_frame_types` | 0 | **7** |
| `fo_luminaire_subgroups` | 0 | **6** (5 marcas + «Other / Unknown») |
| `fo_luminaire_types` | 0 | **11** (10 modelos + «Unidentified fixture — pending replacement») |
| `fo_maintenance_types` | 2 | **5** (se añaden `preventive`, `corrective`, `emergency`) |
| `jobs` | N | **N** (sin cambios: no se encola nada) |

**3.2 Las filas nuevas están en `complete`** (ninguna espera traducción). Cada línea debe dar `0`; solo las seis tablas que tienen la columna `ai_translation_status`:

```sql
SELECT COUNT(*) AS pendientes FROM fo_access_types WHERE ai_translation_status <> 'complete';
SELECT COUNT(*) AS pendientes FROM fo_electrical_board_types WHERE ai_translation_status <> 'complete';
SELECT COUNT(*) AS pendientes FROM fo_safety_types WHERE ai_translation_status <> 'complete';
SELECT COUNT(*) AS pendientes FROM fo_structure_types WHERE ai_translation_status <> 'complete';
SELECT COUNT(*) AS pendientes FROM fo_terrain_types WHERE ai_translation_status <> 'complete';
SELECT COUNT(*) AS pendientes FROM fo_maintenance_types WHERE code IN ('preventive','corrective','emergency') AND ai_translation_status <> 'complete';
```

(`fo_luminaire_frame_types`, `fo_luminaire_subgroups` y `fo_luminaire_types` no tienen esa columna.)

**3.3 `replacement` y `removal` no cambiaron** (S9: su estado `completed`/`complete` no se toca). Ejecuta la consulta 1.3 otra vez: `id`, `code`, `name`, `ai_translation_status`, `deleted_at` y `updated_at` de esas dos filas deben ser **idénticos** a lo anotado antes.

**3.4 Estructuras y códigos:**

```sql
SELECT id, code, pin_color, JSON_UNQUOTE(JSON_EXTRACT(name, '$.en')) AS en FROM fo_structure_types ORDER BY id;
```

Debe dar `conical`, `lattice`, `hinged`, `roof` (los cuatro con `#f5a524`) y una fila con `code` NULL («Other»).

**3.5 Por la API** (con una sesión válida): `GET /api/v1/fieldops/structure-types` devuelve `id`, `name`, `code` y `pin_color` de las 5 filas; ya se puede avisar al frontend de LightAtlas para que actualice el contrato.

## 4. Repetir la carga

Es seguro: volver a ejecutar el mismo comando de la sección 2 **no crea ni cambia nada**. Cada tabla con filas imprime `skipped (N existing rows)`; el bloque de luminarias imprime sus dos `skipped` y `luminaire block not loaded …`; mantenimiento imprime `fo_maintenance_types: created 0` y `left untouched …` con los cinco códigos. El JSON final trae todas las listas vacías (`[]`). Compara los recuentos con 3.1: deben seguir igual. Los cambios hechos en el panel se conservan.

## 5. Deshacer (por ids, no por fecha)

No se borra por `created_at`: la hora del servidor y la de la aplicación pueden no coincidir. Se borra por los ids que imprimió la carga (la línea JSON de la sección 2). Es un **`DELETE` real (hard delete), no un soft delete: no se puede recuperar** salvo con una copia de seguridad. **No lo ejecutes si alguna consulta de 5.1 devuelve algo distinto de `0`**: hay datos que dependen de esas filas; no borres nada y avisa antes.

Sustituye cada `<IDS_...>` por los ids de esa tabla separados por comas, sin espacios, sacados de la línea JSON (por ejemplo `1,2,3,4`). Si la lista de una tabla está vacía (`[]`), no ejecutes su `DELETE` y, en 5.1, escribe `NULL` en lugar de la lista para que la sentencia siga siendo válida.

**5.1 Comprobación previa: ninguna fila referencia los ids creados.** Las claves foráneas reales (todas `restrictOnDelete`) están en `fo_structures`, `fo_terrains`, `fo_electrical_boards`, `fo_luminaire_frames`, `fo_luminaires`, `fo_luminaire_types`, `fo_maintenance_plans`, `fo_maintenance_work_orders` y `fo_maintenance_records`. (`fo_maintenance_requests` no tiene clave hacia el tipo de mantenimiento: su relación pasa por la orden de trabajo.) Cada consulta debe dar `0`:

```sql
SELECT COUNT(*) AS refs FROM fo_structures WHERE structure_type_id IN (<IDS_fo_structure_types>) OR access_type_id IN (<IDS_fo_access_types>) OR safety_type_id IN (<IDS_fo_safety_types>);
SELECT COUNT(*) AS refs FROM fo_terrains WHERE terrain_type_id IN (<IDS_fo_terrain_types>);
SELECT COUNT(*) AS refs FROM fo_electrical_boards WHERE electrical_board_type_id IN (<IDS_fo_electrical_board_types>);
SELECT COUNT(*) AS refs FROM fo_luminaire_frames WHERE luminaire_frame_type_id IN (<IDS_fo_luminaire_frame_types>);
SELECT COUNT(*) AS refs FROM fo_luminaires WHERE luminaire_type_id IN (<IDS_fo_luminaire_types>) OR luminaire_subgroup_id IN (<IDS_fo_luminaire_subgroups>);
SELECT COUNT(*) AS refs FROM fo_maintenance_plans WHERE fo_maintenance_type_id IN (<IDS_fo_maintenance_types>);
SELECT COUNT(*) AS refs FROM fo_maintenance_work_orders WHERE fo_maintenance_type_id IN (<IDS_fo_maintenance_types>);
SELECT COUNT(*) AS refs FROM fo_maintenance_records WHERE fo_maintenance_type_id IN (<IDS_fo_maintenance_types>);
```

Las consultas cuentan también filas borradas (`deleted_at`), porque la clave foránea también las ve. Los tipos de luminaria se referencian entre sí con sus subgrupos (`fo_luminaire_types.luminaire_subgroup_id`): eso se resuelve borrando primero los tipos.

**5.2 Borrado, en este orden** (dependientes antes que los padres: **tipos de luminaria antes que subgrupos**). Una sentencia por línea; ejecútalas una a una y comprueba que cada una borra el número de filas esperado (11, 6, 6, 19, 5, 3, 4, 4 y 3, en ese orden):

```sql
DELETE FROM fo_luminaire_types WHERE id IN (<IDS_fo_luminaire_types>);
DELETE FROM fo_luminaire_subgroups WHERE id IN (<IDS_fo_luminaire_subgroups>);
DELETE FROM fo_luminaire_frame_types WHERE id IN (<IDS_fo_luminaire_frame_types>);
DELETE FROM fo_terrain_types WHERE id IN (<IDS_fo_terrain_types>);
DELETE FROM fo_structure_types WHERE id IN (<IDS_fo_structure_types>);
DELETE FROM fo_electrical_board_types WHERE id IN (<IDS_fo_electrical_board_types>);
DELETE FROM fo_safety_types WHERE id IN (<IDS_fo_safety_types>);
DELETE FROM fo_access_types WHERE id IN (<IDS_fo_access_types>);
DELETE FROM fo_maintenance_types WHERE id IN (<IDS_fo_maintenance_types>);
```

La última sentencia borra **solo los 3 ids creados** (`preventive`, `corrective`, `emergency`): **nunca** `replacement` ni `removal`, que existían antes de la carga. Vuelve a ejecutar 1.2 y 1.3: todo a `0` salvo `fo_maintenance_types` = `2` con las dos filas idénticas a 1.3.

## 6. Lista final de valores para aprobar

Generada **desde la fuente única** `FieldOpsCatalogValues` (no escrita a mano) el 2026-12-26 con `php` dentro del contenedor, cargando el autoload de la aplicación. Son exactamente los valores que carga este comando y que usan los seeders habituales. Si cambia `FieldOpsCatalogValues.php`, hay que regenerar estas tablas antes de aprobar.

**Confirmados por el propietario (2026-12-26):** cuadro eléctrico «Cabinet» nl **Kast**, fr **Armoire**; estructura `lattice` nl **Vakwerkmast**; estructura `hinged` nl **Kantelmast**; color **#f5a524** en los cuatro mástiles (`conical`, `lattice`, `hinged`, `roof`). El resto de textos y colores vienen de los seeders ya existentes en el repositorio y **se aprueban en esta lista**. Una celda con `—` es un valor vacío (NULL).

#### Tipos de acceso (`fo_access_types`, 4)

| # | en | nl | fr | de |
|---|---|---|---|---|
| 1 | No access (only Cherrypicker) | Geen toegang (enkel hoogwerker) | Pas d'accès (nacelle uniquement) | Kein Zugang (nur Hubarbeitsbühne) |
| 2 | Steps | Trapjes | Marches | Stufen |
| 3 | Ladder | Ladder | Échelle | Leiter |
| 4 | Other | Andere | Autre | Andere |

#### Tipos de cuadro eléctrico (`fo_electrical_board_types`, 3)

| # | en | nl | fr | de | Confirmado |
|---|---|---|---|---|---|
| 1 | Cabinet | Kast | Armoire | Schrank | nl «Kast», fr «Armoire» (propietario, 2026-12-26) |
| 2 | Plate in pole | Plaat in paal | Plaque en poteau | Platte im Mast |  |
| 3 | Street cabinet | Straatkast | Armoire de rue | Straßenschrank |  |

#### Tipos de seguridad (`fo_safety_types`, 4)

| # | en | nl | fr | de |
|---|---|---|---|---|
| 1 | No Security | Geen beveiliging | Aucune sécurité | Keine Sicherung |
| 2 | Cable | Veiligheidskabel | Câble | Sicherheitskabel |
| 3 | Rail | Veiligheidsrail | Rail | Schiene |
| 4 | Other | Andere | Autre | Andere |

#### Tipos de estructura (`fo_structure_types`, 5)

| # | code | pin_color | en | nl | fr | de | Confirmado |
|---|---|---|---|---|---|---|---|
| 1 | conical | #f5a524 | Conical | Conische mast | Conique | Konischer Mast | pin #f5a524 (propietario) |
| 2 | lattice | #f5a524 | Lattice | Vakwerkmast | Treillis | Gittermast | nl «Vakwerkmast», pin #f5a524 (propietario) |
| 3 | hinged | #f5a524 | Hinged | Kantelmast | À charnière | Klappmast | nl «Kantelmast», pin #f5a524 (propietario) |
| 4 | roof | #f5a524 | Roof | Dakconstructie | Toit | Dachkonstruktion | pin #f5a524 (propietario) |
| 5 | null (Other) | — | Other | Andere | Autre | Andere |  |

#### Tipos de terreno (`fo_terrain_types`, 19)

| # | code | pin_color | en | nl | fr | de | largo por defecto (m) | ancho por defecto (m) |
|---|---|---|---|---|---|---|---|---|
| 1 | soccer | #4c8c4a | Soccer | Voetbal | Football | Fußball | 105.00 | 68.00 |
| 2 | tennis | #a7b23c | Tennis | Tennis | Tennis | Tennis | 23.77 | 10.97 |
| 3 | athletics | #c0392b | Athletics | Atletiek | Athlétisme | Leichtathletik | — | — |
| 4 | padel | #2e9e8f | Padel | Padel | Padel | Padel | 20.00 | 10.00 |
| 5 | hockey | #3f6fb0 | Field hockey | Hockey | Hockey | Hockey | 91.40 | 55.00 |
| 6 | basketball | #d97a34 | Basketball | Basketbal | Basketball | Basketball | 28.00 | 15.00 |
| 7 | volleyball | #d4a943 | Volleyball | Volleybal | Volleyball | Volleyball | 18.00 | 9.00 |
| 8 | petanque | #8a7458 | Pétanque | Petanque | Pétanque | Pétanque | 15.00 | 4.00 |
| 9 | multi_sport | #6c5ba6 | Multi-sport court | Multifunctioneel terrein | Terrain multisport | Mehrzweckplatz | 40.00 | 20.00 |
| 10 | korfball | #c9971f | Korfball | Korfbal | Korfball | Korbball | 40.00 | 20.00 |
| 11 | rugby | #7a5230 | Rugby | Rugby | Rugby | Rugby | 100.00 | 70.00 |
| 12 | american_football | #5c3a21 | American football | American football | Football américain | American Football | 109.73 | 48.76 |
| 13 | baseball | #8d6e4b | Baseball | Honkbal | Baseball | Baseball | — | — |
| 14 | beach_volleyball | #e0b96d | Beach volleyball | Beachvolleybal | Beach-volley | Beachvolleyball | 16.00 | 8.00 |
| 15 | golf | #1e5631 | Golf (driving range) | Golf (driving range) | Golf (practice) | Golf (Übungsanlage) | — | — |
| 16 | cycling_track | #b5502f | Cycling track (velodrome) | Wielerbaan | Vélodrome | Radrennbahn | — | — |
| 17 | skatepark | #7f8c8d | Skatepark | Skatepark | Skatepark | Skatepark | — | — |
| 18 | equestrian | #c2a878 | Equestrian arena | Buitenrijbaan | Manège extérieur | Reitplatz | 60.00 | 20.00 |
| 19 | minigolf | #16a085 | Minigolf | Minigolf | Minigolf | Minigolf | — | — |

#### Tipos de marco (`fo_luminaire_frame_types`, 7)

| # | name | image |
|---|---|---|
| 1 | Curved stadium headframe | /assets/frame-types/curved-stadium-headframe.png |
| 2 | Fixed cross-arm headframe | /assets/frame-types/fixed-cross-arm-headframe.png |
| 3 | Fixed platform stadium headframe | /assets/frame-types/fixed-platform-stadium-headframe.png |
| 4 | Lowering headframe | /assets/frame-types/lowering-headframe.png |
| 5 | Oval stadium headframe | /assets/frame-types/oval-stadium-headframe.png |
| 6 | Tubular cage headframe | /assets/frame-types/tubular-cage-headframe.png |
| 7 | Roof edge truss | /assets/frame-types/roof-edge-truss.png |

#### Subgrupos de luminaria (`fo_luminaire_subgroups`, 6)

| # | group_name | brand |
|---|---|---|
| 1 | LED | Philips / Signify |
| 2 | LED | Schréder |
| 3 | LED | Thorn |
| 4 | LED | Musco |
| 5 | HID — legacy only | Philips |
| 6 | Other | Unknown (marcador de posición) |

#### Tipos de luminaria (`fo_luminaire_types`, 11)

| # | subgrupo | product_family | model_reference (= name) | typical_application | image | image_source_url / nota |
|---|---|---|---|---|---|---|
| 1 | LED / Philips / Signify | OptiVision LED gen3.5 | BVP518 | Recreational football, tennis, padel, hockey and medium-size outdoor areas | /assets/luminaire-types/bvp518-optivision-led-gen3-5.png | https://www.signify.com/en-gb/prof/outdoor-luminaires/sports-and-area-floodlighting/signify-optivision-led-gen35/LP_CF_BVP518_EU/family |
| 2 | LED / Philips / Signify | OptiVision LED gen3.5 | BVP528 | Large sports fields, high-mast installations and high-output retrofits | /assets/luminaire-types/bvp528-optivision-led-gen3-5.png | https://www.signify.com/en-gb/prof/outdoor-luminaires/sports-and-area-floodlighting/signify-optivision-led-gen35/LP_CF_BVP528_EU/family |
| 3 | LED / Philips / Signify | ArenaVision LED gen3.5 | BVP418 | Indoor arenas and outdoor competition venues | /assets/luminaire-types/bvp418-arenavision-led-gen3-5.png | https://www.lighting.philips.com/prof/outdoor-luminaires/sports-and-area-floodlighting/arenavision-led-gen3-5/LP_CF_BVP418_EU/family |
| 4 | LED / Philips / Signify | ArenaVision LED gen3.5 C | BVP428 | Stadiums, broadcast-ready venues and dynamic-lighting projects | /assets/luminaire-types/bvp428-arenavision-led-gen3-5-c.png | https://www.lighting.philips.com/content/signify-multibrand/aa/en/family/product-family-page.LP_CF_BVP428_EU.html |
| 5 | LED / Schréder | OMNISTAR | OMNISTAR LED | Sports grounds, stadiums, industrial yards and large outdoor areas | /assets/luminaire-types/omnistar-led.png | https://www.schreder.com/en/products/omnistar-industrial-tunnel-sport-large-area-lighting |
| 6 | LED / Thorn | Altis Sport | Altis Sport LED | Sports facilities requiring glare control, optics flexibility and broadcast performance | /assets/luminaire-types/altis-sport-led.jpg | https://professional-electrician.com/products/thorn-lighting-introduce-altis-powerful-led-floodlight/ |
| 7 | LED / Musco | Total Light Control | TLC for LED® | Turnkey sports-lighting projects with strict spill-light and glare requirements | /assets/luminaire-types/tlc-for-led.jpg | https://www.musco.com/we/tlcled/ |
| 8 | HID — legacy only / Philips | OptiVision HID | MVP507 OptiVision HID | Maintenance and replacement of existing installations | /assets/luminaire-types/mvp507-optivision-hid.png | https://www.assets.lighting.philips.com/is/content/PhilipsLighting/comf2215-pss-en_bg |
| 9 | HID — legacy only / Philips | PowerVision HID | MVF024 PowerVision HID | Maintenance and replacement of existing installations | /assets/luminaire-types/mvf024-powervision-hid.png | https://www.assets.lighting.philips.com/is/content/PhilipsLighting/comf2201-pss-en_sg |
| 10 | HID — legacy only / Philips | ArenaVision HID | MVF403 | Maintenance of legacy stadium installations | /assets/luminaire-types/mvf403-arenavision-hid.png | https://www.akselku.com/product-page/arenavision-mvf403-c |
| 11 | Other / Unknown | — | — | — | — | name: Unidentified fixture — pending replacement |

#### Tipos de mantenimiento (`fo_maintenance_types`, 5)

| code | en | nl | fr | de | Carga |
|---|---|---|---|---|---|
| preventive | Preventive | Preventief | Préventif | Präventiv | la carga la crea si falta |
| corrective | Corrective | Correctief | Correctif | Korrektiv | la carga la crea si falta |
| emergency | Emergency | Noodgeval | Urgence | Notfall | la carga la crea si falta |
| replacement | Replacement | Vervanging | Remplacement | Austausch | ya existe por migración; la carga no la toca |
| removal | Removal | Verwijdering | Retrait | Entfernung | ya existe por migración; la carga no la toca |

## 7. Qué no se ejecuta nunca en producción

- `RebuildLuminaireCatalogSeeder`: **borra todas las luminarias**. Desde CLA-878 lanza una excepción en producción (`app()->environment('production')`) antes de tocar nada.
- `FieldOpsDemoDataSeeder`: crea datos de demostración sobre el complejo real «Stadion Bleukens». Bloqueado en producción desde CLA-878.
- `DatabaseSeeder` (`php artisan db:seed` sin `--class`): crea usuarios `super_admin` con nombre y datos de demostración. Bloqueado en producción desde CLA-878. Staging no depende de él (no hay un staging Laravel separado, CLA-514/CLA-530).
- Los seeders de QA (`QaFieldWorkerSeeder`, `QaTenantIsolationSeeder`) y `php artisan core:qa-reset-environment`: ya se niegan fuera de `local`/`testing`.
- Los seeders de catálogo habituales (`FieldOpsCatalogSeeder` y los que agrupa, más `FoMaintenanceTypeSeeder`): usan `updateOrCreate` y **pisarían los cambios hechos en el panel**. En producción el catálogo se carga solo con `FieldOpsInitialCatalogSeeder` y solo una vez.
- Ningún camino automático (`deploy.sh`, CI) ejecuta seeders; así debe seguir.

## 8. Alta posterior en producción: «Roof edge truss» (CLA-892)

La carga del 2026-12-26 creó los 6 primeros tipos de marco. Repetirla **no** añade el 7.º: la sección 4 salta toda tabla con filas. En producción se da de alta **a mano desde el panel**, sin comando ni acceso al servidor, y solo después de desplegar el PR de CLA-892 (que publica la imagen en `/assets/frame-types/roof-edge-truss.png`). Necesita GO propio del propietario.

1. **Comprobación previa:** en el panel, *Field Operations → Frametypen* (en inglés *Frame types*), busca `Roof edge truss`. Si ya existe, no se crea otra.
2. **Alta** (solo `super_admin`): botón *Nieuw* (en inglés *New*), nombre exactamente `Roof edge truss`, imagen: sube `roof-edge-truss.png` (1200×480, fondo transparente). Guarda.
3. **Resultado:** la fila queda como catálogo fijo, igual que las 6 existentes: `source` = `manual` (valor por defecto de la migración `2026_08_24_035`) y sin usuario creador. La imagen subida queda en `/storage/...` (URL absoluta); la app acepta tanto esa URL como las rutas `/assets/...`. Ningún campo pasa por traducción automática: `name` es texto simple.
4. **Comprobación:** `GET /api/v1/fieldops/luminaire-frame-types` devuelve 7 tipos, el último `Roof edge truss`, y su imagen responde 200.

**Deshacer:** borra el tipo desde el mismo listado **solo si la columna de uso** (*Gebruikt door* / *Used by*) **muestra 0**. El modelo usa SoftDeletes, así que `restrictOnDelete` no impide borrar un tipo en uso: esa columna es la única protección.
