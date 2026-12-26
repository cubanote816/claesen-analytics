# CLA-416 (OPP-010) — Contract DNA: mapeo de campos ERP → `Contract`

> Investigación de solo lectura. Cero escrituras a `sqlsrv`, cero import de
> datos reales, cero modelo `Contract` creado — el ticket bloquea
> explícitamente el diseño del mapeo hasta localizar la tabla real de
> contratos ganados/perdidos. Ver `docs/oportunities/fase0-opportunities-module.md`
> sección 6.
>
> **Actualización 2026-09-18 (misma sesión):** el primer intento de acceso
> en vivo al SQL Server (`192.168.254.102:1433`) falló por timeout de red
> desde este entorno de desarrollo. El usuario habilitó el acceso poco
> después y una segunda verificación confirmó conexión real. Todo lo que
> sigue está verificado contra el esquema y los datos reales del ERP
> (`INFORMATION_SCHEMA` + consultas `SELECT` agregadas de solo lectura), no
> solo contra los modelos Eloquent ya mirados en este repo. Esto reemplaza
> la conclusión anterior ("ningún campo de Won/Lost existe") por una mucho
> más precisa: **sí existe una tabla de licitaciones (`dossier`) y un enlace
> real dossier→proyecto ganado**, con una cobertura parcial y honesta que se
> detalla abajo.

## Qué se investigó

**Primero**, lectura completa de todos los modelos Eloquent actualmente
definidos en `Modules/Cafca/Models/` (los únicos que este repo conoce del
ERP legacy vía la conexión `sqlsrv`, ReadOnly): `Project`, `ProjectEstimate`,
`EstimateItem`, `Invoice`, `Labor`, `Employee`, `LegacyEmployee`,
`LegacyMaterial`, `FollowupCost`, y los servicios de sync
(`EmployeeSyncService`, `InvoiceSyncService`, `PerformanceSyncMasterService`).
Ningún won/lost, competidor o CPV en esas clases — confirma que la mirada
Eloquent actual del repo es, en efecto, parcial (ver más abajo).

**Después**, con el acceso real ya habilitado, un listado de solo lectura de
`INFORMATION_SCHEMA.TABLES` (297 tablas reales en la base `CLAESEN`) y de
`INFORMATION_SCHEMA.COLUMNS` para las tablas candidatas, más varias
consultas `SELECT ... GROUP BY` agregadas (conteos y distribuciones, nunca
filas individuales de negocio salvo un puñado de muestras para validar
nombres de columna). Cero `INSERT`/`UPDATE`/`DELETE` en ningún momento.

## Campos existentes relacionados con proyectos (todos post-adjudicación)

| Campo | Modelo | Significado real |
|---|---|---|
| `contract_price` | `Project` | Precio del contrato — usado ya en `getToBeInvoicedAmountAttribute()`. Es el valor de un proyecto **ya adjudicado y en ejecución**, no una oferta presentada. |
| `project_type` | `Project` | Categoría interna (0-8: Industrie, Openbare Verlichting, Sportverlichting, Masten, Algemeen) — una clasificación de línea de negocio propia de Claesen, no un código CPV. |
| `fl_active` | `Project`, `Employee`, `LegacyEmployee` | Booleano de "¿está activo hoy?" — para `Project` indica si la obra sigue en curso, **no** si el proyecto fue ganado o perdido, ni si fue cancelado por el cliente vs. completado con éxito. |
| `estimated_total_hours_to_execute` | `Project` | Horas planificadas de ejecución — post-adjudicación. |
| Ítems de `ProjectEstimate`/`EstimateItem` | — | Desglose de costes internos de un proyecto ya adjudicado (mano de obra, materiales) — no una oferta competitiva. |

## Hallazgo real: la tabla `dossier` (licitación) sí existe

`dossier` (3003 filas reales) es la tabla ERP de expedientes previos a
proyecto — no modelada todavía en `Modules/Cafca/Models/`. Columnas
relevantes verificadas:

| Campo | Significado verificado |
|---|---|
| `id` (ej. `D20210040`) | Identificador del expediente/dossier. |
| `project_aanbesteding` (bit) | "aanbesteding" = licitación pública en neerlandés. `1` marca el dossier como una licitación pública real — **202 de 3003 dossiers** tienen este flag en `1`. |
| `date_tender` | Fecha de la licitación. |
| `status` (int, 0-15) | Código de estado sin catálogo decodificable en esta base — ver "Campos faltantes" abajo. |
| `architect_id`, `designer_id_1/2` | Terceros técnicos asociados al expediente (no competidores). |

**Enlace dossier → proyecto ganado, verificado con datos reales:** la
columna `project.dossier` (existe en la tabla real, **no está en el modelo
Eloquent `Project.php` actual** — confirma la advertencia inicial de este
documento sobre el mirror parcial) contiene el `id` del `dossier` de origen
para 902 de los proyectos reales. Cruzando esto contra los 202 dossiers de
licitación pública:

- **49 dossiers** tienen un proyecto real vinculado vía `project.dossier`
  — con `project.date_decision` y `project.contract_price` poblados. Esto
  **es un Won verificable con evidencia real** (no una inferencia de
  `fl_active`/estado archivado, que el ticket prohíbe expresamente).
- **166 dossiers** de licitación pública no tienen ningún proyecto
  vinculado por esa vía. Esto **no se interpreta como Lost** — puede ser
  licitación pendiente de decisión, perdida, cancelada, o un caso donde el
  proyecto sí se creó pero sin poblar `project.dossier` (dato no
  verificado en ningún sentido). Se documenta como **UNKNOWN**, tal como
  exige la aceptación vigente del ticket ("sin inferir Lost de un estado
  cancelado ni Won de un proyecto archivado").

**Candidato sin confirmar — `dossier_estimate_applicants` (210 filas
reales):** columnas `Relation_id`/`Relation_name` (empresas reales del ERP,
ej. "Lesuco NV", "Wegebo NV", "AquaSolar") y `State` (solo 2 valores
distintos: `1` en 95 filas, `2` en 115 filas, sin catálogo — la tabla
`custom_list`, candidata obvia para decodificarlo, está vacía en esta base).
Los nombres de columna (`Estimate_to_name`, `Copy_to_name`) sugieren que
esta tabla registra **a quién se envió la estimación/documentación del
expediente** (destinatarios/copias — arquitectos, mediadores), no
necesariamente **empresas competidoras que ofertaron contra Claesen**. Sin
un catálogo que decodifique `State` o confirmación de alguien con
conocimiento institucional del ERP, **no se puede afirmar que esta tabla
sea la fuente de "competidor"** — se deja documentada como candidato, no
como hallazgo confirmado, para no repetir el error que el ticket advierte
explícitamente (no confundir un campo de estado con evidencia de
competencia).

## Campos faltantes (siguen bloqueando el mapeo completo)

1. **Catálogo de `dossier.status`** (0-15) y de `dossier_estimate_applicants.State`
   (1-2) — sin `custom_list` poblada en esta base, los valores numéricos no
   tienen semántica verificable. Requiere a alguien con conocimiento
   institucional del ERP (o el código fuente de la aplicación de escritorio
   del ERP, fuera del alcance de este repo).
2. **Confirmación de si `dossier_estimate_applicants` son competidores u
   otro tipo de destinatario** — ver candidato sin confirmar arriba.
3. **Motivo de pérdida** (precio, plazo, calidad, relación con el cliente)
   — no se encontró ningún campo de texto/motivo en `dossier` ni en las
   tablas relacionadas. Sigue siendo UNKNOWN salvo que exista en otra tabla
   no explorada todavía (`dossier_docs`, `dossier_paths` no se inspeccionaron
   en detalle en esta sesión).
4. **CPV o clasificación del expediente** — no se encontró ningún campo CPV
   en `dossier`; el enlace a la `Opportunity`/`OpportunityNotice` original
   (TED/TenderNed/BOSA/NRW) tendría que hacerse por proximidad de fecha +
   comprador + valor, nunca por un identificador exacto compartido.

## Siguiente paso (fuera del alcance de esta investigación, ticket documental)

Con `dossier`/`project.dossier` ya localizados y verificados, el ticket de
import real (explícitamente fuera de esta investigación, "aparte" según el
alcance original) tiene ahora una base concreta: el `Contract` propuesto
podría poblarse principalmente desde `dossier` (identidad, fecha, tipo)
JOIN `project` vía `project.dossier` (si Won: fecha de decisión, precio) —
con Lost/Pendiente marcado explícitamente como UNKNOWN hasta decodificar
`dossier.status`, no inferido de la ausencia de proyecto. La resolución de
motivo de pérdida y de la semántica de `dossier_estimate_applicants` queda
pendiente de conocimiento institucional o de tablas adicionales no
exploradas.
