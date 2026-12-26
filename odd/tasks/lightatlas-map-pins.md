# LightAtlas map pins — CLA-878

Structure-type `code` and `pin_color` in `GET /structure-types`, split of the `hinged` structure type into `lattice` (existing row) and `hinged` (new row), and a separate initial catalog load for production. Branch `cubanote816/cla-878-fo-lightatlas-pines-catalogos` from `origin/main` `359622d7` (after B8). Production catalog load has NO GO.

## Specs

- S1 (L1 brief «Qué hacer» 1-3): «Añadir `code` y `pin_color` (ambos pueden ser null) a `StructureTypeResource`, con los mismos nombres que ya usa `StructureTypeRef`.» «Actualizar el contrato OpenAPI: `StructureType` gana esos dos campos.» «Test: el listado devuelve `code` para los cuatro tipos conocidos y null para «Other».»
- S2 (L1 brief 4): «Confirmar que Claesen Sport no se rompe: es un cambio que solo añade campos.»
- S3 (L1 table + L5): lattice row (existing id): `code` `lattice`, nl «Vakwerkmast», en Lattice, fr Treillis, de Gittermast; new row: `code` `hinged`, nl «Kantelmast», en Hinged, fr À charnière, de Klappmast. «Los postes existentes conservan su `structure_type_id`, así que pasan a celosía sin tocarlos.» L4 d): colour #f5a524 for the 4 masts «conical, lattice, hinged y roof».
- S4 (L3 point 1): «Separación hinged/lattice. En producción no hay filas que renombrar. La migración debe funcionar con la tabla vacía sin insertar nada, y también en entornos que ya tienen filas. El seeder crea los tipos ya separados.» L1: «`code` es único, así que primero se cambia la fila actual y después se crea la nueva. El seeder […] tiene que poder ejecutarse de nuevo sin duplicar filas ni volver a mezclar los tipos.» L2: soft-deleted rows count for the unique `code`.
- S5 (L4 c): «StructureTypeSeeder: al buscar por code, una fila antigua «Conical» con code nulo se duplicaría. Si no la encuentra por code, que busque por nombre. Test incluido.»
- S6 (L1): «El dibujo actual de `StructurePinCatalog` para `hinged` lleva una bisagra: se queda para el tipo nuevo. Hay que añadir la definición `lattice`; usa como modelo `odd/tasks/lightatlas-map-pins.pole-lattice.svg`, con el estilo del catálogo.» «En `lang/*/resource.php`, `structure_pin_catalog.hinged` ya es correcto en en, fr y de; en nl debe decir Kantelmast. Añade `structure_pin_catalog.lattice` en los cuatro idiomas.» L5: lattice nl «Vakwerkmast».
- S7 (L3 points 2-3 + L4 a, b): «Carga inicial de catálogos, como paso aparte y con su propio GO, después de desplegar la separación.» «que repetir la carga no duplica filas ni pisa cambios hechos en el panel» · «qué hace HasAiTranslations al crear filas que ya traen los 4 idiomas» · «que las imágenes /assets/frame-types y /assets/luminaire-types existen en producción» · «El seeder debe mostrar los ids creados por tabla, y el SQL borra por esos ids.» · «Valores: no copies las listas en el seeder nuevo. Deben salir de una única fuente, compartida con los seeders actuales.» L5: electrical board nl «Kast», fr «Armoire». FoMaintenanceTypeSeeder's 3 missing rows added without duplicating the 2 migration rows.
- S8 (L3 point 4 + L4 point 3): «Nunca en producción: RebuildLuminaireCatalogSeeder (borra luminarias), FieldOpsDemoDataSeeder ni los seeders de QA.» «Sí al bloqueo en producción de RebuildLuminaireCatalogSeeder y FieldOpsDemoDataSeeder. Inclúyelo también en DatabaseSeeder, si staging no depende de él.»
- S9 (L4 point 4): «El estado completed/complete de replacement: no lo toques.»
- S10 (L3 point 5 + L4 e + L4 closing): «Entrega el comando exacto para que lo ejecute una persona, los recuentos esperados por tabla, cómo comprobarlo y cómo deshacerlo. Enséñame también los valores de cada lista para aprobarlos antes de cargarlos.» «Entrega cada comando en una sola línea» «La carga en producción NO tiene GO. Enséñame antes el PR, el SQL para comprobar y deshacer, y la lista final de valores.» L1: «Cuando esté desplegado, avisa para que el frontend actualice el contrato.»
- S11 (lightatlas.md S16 «Terminado cuando»): tests 200, 401, 403 por rol, 422 where they apply; FieldOps suite green; OpenAPI matches; texts nl/en/fr/de; FieldOps guide and decisions log up to date.

## Tasks

| ID | Specs | Route | Commit |
|---|---|---|---|
| T1 Structure types: split migration, `/structure-types` code + pin_color, `lattice` pin, lang, StructureTypeSeeder (code, then name) — done | S1–S6, S11 | worker + verify | (this commit) |
| T2 Shared catalog values, `FieldOpsInitialCatalogSeeder` (empty tables only, no events, ids per table, image check, one transaction), maintenance types, production guards — done | S7–S9, S11 | worker + verify | (this commit) |
| T3 OpenAPI, guides, decisions log, check/undo SQL, final value list, full suite, review, PR (load NOT run) — done | S10, S11 | inline + verify | (this commit) |

## Log

- L1 (2026-12-26, user, original brief verbatim):

> # Encargo backend: tipo de poste con `code` en `/structure-types`
>
> El propietario ha aprobado unos pines nuevos para LightAtlas. El mapa dibujará cada poste según su tipo, y le falta un dato del API.
>
> **Decisiones del propietario (2026-12-25):** «Sí, la B» (pines nuevos); sobre el tipo de poste «Hinged»: «Celosía» y después «no es mejor no limitarlo y tener las dos opciones», es decir, celosía y bisagra como dos tipos.
>
> **Qué falta.** `GET /complexes/{id}/map` devuelve cada poste con `structure_type_id`. La app cruza ese id con `GET /structure-types`, pero `Modules/FieldOps/Http/Resources/StructureTypeResource.php` solo devuelve `id` y `name`. La columna `code` ya existe en `fo_structure_types` (`conical`, `hinged`, `roof` o null).
>
> **Qué hacer**
> 1. Añadir `code` y `pin_color` (ambos pueden ser null) a `StructureTypeResource`, con los mismos nombres que ya usa `StructureTypeRef`.
> 2. Actualizar el contrato OpenAPI: `StructureType` gana esos dos campos.
> 3. Test: el listado devuelve `code` para los cuatro tipos conocidos y null para «Other».
> 4. Confirmar que Claesen Sport no se rompe: es un cambio que solo añade campos.
> 5. Comprobar en producción, solo leyendo, que las filas de `fo_structure_types` tienen el `code` puesto. Si alguna no lo tiene, dilo; no lo corrijas sin preguntar.
>
> ## Segunda parte: celosía y bisagra son dos tipos distintos
>
> Hoy la fila `hinged` mezcla dos mástiles: en neerlandés y alemán se llama celosía (Vakwerk mast / Gittermast) y en inglés y francés, con bisagra. El propietario confirma que la fila actual es la de **celosía** y quiere tener **los dos tipos**.
>
> | Fila | `code` | nl | en | fr | de |
> |---|---|---|---|---|---|
> | La actual, con el mismo id | `lattice` (antes `hinged`) | Vakwerk mast | Lattice | Treillis | Gittermast |
> | Nueva | `hinged` | Kantelmast | Hinged | À charnière | Klappmast |
>
> - Los postes existentes conservan su `structure_type_id`, así que pasan a celosía sin tocarlos.
> - El dibujo actual de `StructurePinCatalog` para `hinged` lleva una bisagra: se queda para el tipo nuevo. Hay que añadir la definición `lattice`; usa como modelo `odd/tasks/lightatlas-map-pins.pole-lattice.svg`, con el estilo del catálogo.
> - En `lang/*/resource.php`, `structure_pin_catalog.hinged` ya es correcto en en, fr y de; en nl debe decir Kantelmast. Añade `structure_pin_catalog.lattice` en los cuatro idiomas.
> - Cuidado con el orden: `code` es único, así que primero se cambia la fila actual y después se crea la nueva. El seeder busca por `name->en`; tiene que poder ejecutarse de nuevo sin duplicar filas ni volver a mezclar los tipos.
> - Busca en el API y en Sport cualquier sitio que dependa del valor `hinged` y dilo en el plan. Sport mostrará el tipo nuevo en su lista.
> - Este cambio y el de `code` en `/structure-types` deben desplegarse **juntos**. Si `code` sale antes, los postes de celosía aparecerían con bisagra.
> - Cuenta, solo leyendo, cuántos postes de producción usan hoy esa fila y dalo en el plan. El cambio de datos necesita su propio GO.
>
> **Orden.** Ticket propio en Linear, pequeño y separado de B8, en su propia rama desde `origin/main`. Este archivo está en el worktree de B8 solo para que lo leas: no lo incluyas en los commits de B8, llévalo a la rama nueva. Presenta el plan y espera el GO antes de escribir código. Al hacer merge se despliega a producción, así que pide también el GO técnico. Cuando esté desplegado, avisa para que el frontend actualice el contrato.

- L2 (2026-12-26, user): «Lee odd/tasks/lightatlas-map-pins.md en tu worktree (/home/totti/claesen_api_web_oficial/.worktrees/lightatlas). Es una tarea nueva y pequeña, separada de B8: LightAtlas necesita el `code` del tipo de poste en GET /structure-types, y el tipo `hinged` se separa en dos, celosía (`lattice`) y con bisagra (`hinged`). Las dos cosas se despliegan juntas. No la mezcles con B8. Tendrá su propio ticket en Linear y su propia rama desde origin/main. No incluyas en los commits de B8 los dos archivos lightatlas-map-pins*; llévalos a la rama nueva. Ahora solo quiero el plan, sin escribir código ni cambiar datos. […] Espera mi GO.» Then: «En la consulta de producción incluye también las filas de fo_structure_types borradas (deleted_at), con id, code, nombres y número de postes de cada una, contando aparte los postes borrados. El code es único, y una fila borrada con code `hinged` o `lattice` también bloquearía la creación del tipo nuevo.»
- L3 (2026-12-26, user): «Resultado en producción (prod-priv-01, 26 de diciembre, solo lectura): fo_structure_types 0, fo_terrain_types 0, fo_access_types 0, fo_safety_types 0, fo_luminaire_frame_types 0, fo_luminaire_types 0, fo_electrical_board_types 0, fo_maintenance_types 2, fo_complexes 900, fo_structures 0, fo_terrains 0. Los recuentos incluyen filas borradas. deploy.sh solo ejecuta migrate, no los seeders. Añade esto al plan de los pines, todavía sin escribir código: 1. Separación hinged/lattice. En producción no hay filas que renombrar. La migración debe funcionar con la tabla vacía sin insertar nada, y también en entornos que ya tienen filas. El seeder crea los tipos ya separados. 2. Carga inicial de catálogos, como paso aparte y con su propio GO, después de desplegar la separación. FieldOpsCatalogSeeder no incluye FoMaintenanceTypeSeeder: explica de dónde salen las 2 filas actuales y cómo se añaden las 3 que faltan sin duplicar. 3. Comprueba antes: que repetir la carga no duplica filas ni pisa cambios hechos en el panel (varios seeders usan updateOrCreate); qué hace HasAiTranslations al crear filas que ya traen los 4 idiomas: si encola trabajos, llama a la IA o cambia textos; que las imágenes /assets/frame-types y /assets/luminaire-types existen en producción. 4. Nunca en producción: RebuildLuminaireCatalogSeeder (borra luminarias), FieldOpsDemoDataSeeder ni los seeders de QA. 5. Entrega el comando exacto para que lo ejecute una persona, los recuentos esperados por tabla, cómo comprobarlo y cómo deshacerlo. Enséñame también los valores de cada lista para aprobarlos antes de cargarlos. Espera mi GO.»
- L4 (2026-12-26, user, on the presented plan):
«2. Pines y catálogos: GO para escribir el código, después de B8 y en su propio ticket. Correcciones:
a) Deshacer: no borres por created_at >= T0, porque la hora del servidor y la de la app pueden no coincidir. El seeder debe mostrar los ids creados por tabla, y el SQL borra por esos ids.
b) Valores: no copies las listas en el seeder nuevo. Deben salir de una única fuente, compartida con los seeders actuales.
c) StructureTypeSeeder: al buscar por code, una fila antigua «Conical» con code nulo se duplicaría. Si no la encuentra por code, que busque por nombre. Test incluido.
d) Color: escribes «los 3 con #f5a524», pero son 4: conical, lattice, hinged y roof.
e) Entrega cada comando en una sola línea; el de db:seed sale partido.
f) Nombres propuestos, pendientes de mi confirmación final: cuadro nl «Kast» y fr «Armoire»; lattice nl «Vakwerkmast», también en la migración y en las traducciones.»

«3. Sí al bloqueo en producción de RebuildLuminaireCatalogSeeder y FieldOpsDemoDataSeeder. Inclúyelo también en DatabaseSeeder, si staging no depende de él.»

«4. El estado completed/complete de replacement: no lo toques.»

«La carga en producción NO tiene GO. Enséñame antes el PR, el SQL para comprobar y deshacer, y la lista final de valores.»

Contexto del plan: migración de separación hinged/lattice que no hace nada con la tabla vacía (producción 2026-12-26: todos los catálogos a 0 salvo fo_maintenance_types = 2); seeder nuevo `FieldOpsInitialCatalogSeeder` (solo tablas vacías, eventos apagados, `ai_translation_status = complete`, comprueba las 16 imágenes, una transacción); `/structure-types` con `code` y `pin_color`; pin `lattice`; nl `structure_pin_catalog.hinged` = Kantelmast. Mapa del explorador y consultas de producción en `~/.cache/lightatlas-map-pins/`.

«Sobre el punto 2f: nombres confirmados. Cuadro eléctrico nl «Kast» y fr «Armoire»; lattice nl «Vakwerkmast»; hinged nl «Kantelmast». Úsalos en el seeder, la migración y las traducciones.» (2026-12-26)
- L5 (2026-12-26): names confirmed (see the last quote in L4): electrical board nl «Kast», fr «Armoire»; lattice nl «Vakwerkmast»; hinged nl «Kantelmast».
- L6 (2026-12-26, evidence): explorer maps (2026-12-26): `fo_structure_types.code` unique nullable (`2026_07_23_030…:12`), table soft-deletes; `StructureTypeSeeder` `updateOrCreate(['name->en'])`; deploy only migrates; `HasAiTranslations` queues `TranslateModelAttributesJob` on create (no AI call when all 4 locales are filled; sets `ai_translation_status=complete`; `DB::table`/no-events bypass it); 16 catalog images committed under `public/assets/…`; `FieldOpsDemoDataSeeder` has no env guard and targets the real complex «Stadion Bleukens»; `fo_maintenance_types` `replacement`/`removal` come from migrations, `FoMaintenanceTypeSeeder` adds preventive/corrective/emergency by `code`. Sport (deploy) reads `code` only from `StructureTypeRef` + `/pin-catalog`; no hardcoded `hinged`. Production queries in `~/.cache/lightatlas-map-pins/`.
- L7 (2026-12-26, evidence): B8 merged and deployed (`359622d7`). Linear CLA-878 created (In Progress); branch `cubanote816/cla-878-fo-lightatlas-pines-catalogos` from `359622d7`.
- L8 (2026-12-26, evidence, worker my3ozgbc-h-1ten): T1 done. `StructureTypeResource` + `code`/`pin_color`; migration `2026_12_30_043_split_lattice_and_hinged_structure_types` (DB::table, one transaction, counts soft-deleted rows; no-op on empty table or existing `lattice`; down only when both exist); `StructureTypeSeeder` matches code (incl. trashed) then `name->en` with null code, create-only, no events, `ai_translation_status=complete`; `lattice` pin + lang (nl Kantelmast / Vakwerkmast). `StructureTypesSplitTest` RED 14 failed / 1 passed → GREEN 15 passed; S6 RED 4 failed (HEAD files restored) → GREEN; filter 140 passed (882 assertions); Pint 11 files. Lattice SVG not rendered (no rasteriser) — render in T3. Existing `StructurePinCatalogTest`/`StructureTypeFilamentTest` updated because S6 changes the rule.
- L9 (2026-12-26, evidence, worker my3pwgu9-i-8jk1): T2 done. `seeders/Data/FieldOpsCatalogValues.php` single source for all 10 catalog seeders (match keys and overwrite behaviour kept; only change: electrical board «Cabinet» nl Kast / fr Armoire). `FieldOpsInitialCatalogSeeder`: image check first, one transaction, events off, `ai_translation_status=complete`, empty tables only (trashed included), luminaire block = subgroups + types, maintenance creates only missing codes (replacement/removal untouched, S9), prints ids per table + one JSON line (not the last output line: `db:seed` appends `DONE`). Guards: RebuildLuminaireCatalogSeeder, FieldOpsDemoDataSeeder, DatabaseSeeder throw in production (no deploy/CI path seeds; no Laravel staging per known-risks CLA-514/CLA-530). RED 17+3 failed → GREEN 23 + 5 passed; regression filter 82 passed (581 assertions); Pint PASS.
- L10 (2026-12-26, evidence, worker my3qusv6-j-8on4 + parent): T3 docs: OpenAPI `StructureType` + `code`/`pin_color` (87 paths / 175 schemas / 113 operations, parses); runbook `docs/FieldOps/lightatlas-catalog-load.md` (one-line commands, pre-checks, verify SQL, undo by ids with FK pre-check on plans/work orders/records, value tables generated from `FieldOpsCatalogValues`); decisions log, guides en/nl, known-risks, commands-runbook, plan, handoff (parent also fixed the stale CLA-866 handoff row). Docs coverage + snapshots + CatalogEndpoints 78 passed; `docs:check-modules` 16/16. Lattice pin rendered with headless Chromium at 40×57 and 4× (`~/.cache/lightatlas-map-pins/render/pins.png`). Open for owner: nl «Dakconstructie» (roof) vs guide «dakopstelling». Full suite and gentle-ai-verify running.
- L11 (2026-12-26, evidence): gentle-ai-verify my3r38xy-k-ghtd (Sonnet 5.5, static): S1–S11 PASS, 0 blockers, 0 majors. Minors: (1) name-matched legacy null-code row gets `code` but not `pin_color`; (2) legacy Cabinet rows keep nl «Kabinet» (seeder never overwrites, as before); (3) migrate before seed (runbook enforces); (4) `down()` merges new-hinged structures into lattice; (5) JSON line found with `grep '^{'`; (6) trashed null-code name match untested. Full FieldOps suite 991 passed (5545 assertions), shared checks 151 passed (518), Pint 28 files PASS. Parent decision: fix (1) (fill `pin_color` only when null) and add tests for (6) and live hinged+lattice migration (worker my3ozgbc follow-up).
- L12 (2026-12-26, evidence, worker my3rsla3-l-anxx): review fixes: legacy name-matched null-code row also gets `pin_color` when null (set colours kept); tests for trashed legacy row (untouched, no duplicate) and live hinged+lattice migration (no change). RED 1 failed / 17 passed → GREEN; filter StructureTypesSplit|FieldOpsInitialCatalogSeeder|StructurePinCatalog|StructureTypeFilament|CatalogEndpoints 61 passed (374 assertions); Pint PASS. Awaiting owner technical GO.
- L13 (2026-12-26, user): «GO: commit + push + PR» (technical GO, no merge; production load not run). Roof nl: «Dakconstructie (como está)» → guide nl lines 29 and 526 now say «dakconstructie».
