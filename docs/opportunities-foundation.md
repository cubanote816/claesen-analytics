# Opportunities Foundation — CLA-410 Module Handoff

> Estado: implementación técnica de Work Units 1-7 completada y verificada.
> **No cerrado como Done en Linear.** No autoriza deploy, activación de ingesta,
> activación de recipients ni ninguna capacidad operacional.
> SDD de origen: `openspec/changes/opportunities-foundation/` (`proposal.md`,
> `design.md`, `specs/foundation/spec.md`, `tasks.md`).
> Auditoría independiente de solo lectura: `docs/ai/cla-410-independent-audit.md`.

## Qué es esto

Una fundación de persistencia local para el descubrimiento de oportunidades
de contratación pública. Originalmente (CLA-410) el módulo `Opportunities`
era operacionalmente inerte: habilitado y descubierto, pero sin superficie
ejecutable alguna. Eso se ha ido narrowing deliberadamente, documentado en
cada caso: CLA-412 añadió `Jobs/` (conectores dispatchable-pero-no-automáticos);
**CLA-418 añadió el primer recurso Filament** (`OpportunityResource`,
solo lectura) y, con él, sus 2 rutas de página — la primera vez que el
módulo registra algo ruteable; CLA-419 añadió mail y un comando; y **CLA-605
añadió el primer task programado** (ingesta TED diaria vía el comando
orquestador `opportunities:fetch-notices`, allow-list de un solo evento).
Notifications, Policies y Http siguen prohibidos (`ModuleInertnessTest`).
Ver las secciones CLA-418, CLA-419 y CLA-605 más abajo para el detalle.

## Los 13 modelos/tablas

| Modelo | Tabla | Rol |
|---|---|---|
| `OpportunitySource` | `opportunities_sources` | Identidad de la fuente externa (namespace único) |
| `Opportunity` | `opportunities_opportunities` | Proceso de contratación, identidad opaca por source |
| `Buyer` | `opportunities_buyers` | Comprador, identidad opaca por source |
| `OpportunityNotice` | `opportunities_notices` | Publicación inmutable con procedencia y evidencia |
| `OpportunityLot` | `opportunities_lots` | Lote de un proceso |
| `OpportunityLotRevision` | `opportunities_lot_revisions` | Snapshot inmutable de un lote por notice |
| `OpportunityExposure` | `opportunities_exposures` | Contexto de exposición (digest/review queue) |
| `Feedback` | `opportunities_feedback` | Feedback de relevancia atribuido, append-only |
| `PursuitDecision` | `opportunities_pursuit_decisions` | Historial Bid/No Bid, append-only |
| `CommercialOutcome` | `opportunities_commercial_outcomes` | Historial Won/Lost con evidencia obligatoria, append-only |
| `CapabilityRegistryEntry` | `opportunities_capability_registry_entries` | Registro declarativo de capacidades, con eje de verificación/evidencia (CLA-411) |
| `CommercialPreference` | `opportunities_commercial_preferences` | Preferencia comercial acotada (scope/dimension/value_type) |
| `DigestRecipient` | `opportunities_digest_recipients` | Destinatario de digest, inactivo/sin confirmar por defecto |

## Invariantes garantizados (respaldados por constraints reales de MySQL)

- **Identidad opaca por source**: mismo ID externo en distintas sources coexiste;
  duplicado dentro de la misma source se rechaza a nivel de DB.
- **Append-only**: `OpportunityNotice`, `OpportunityLotRevision`, `OpportunityExposure`,
  `Feedback`, `PursuitDecision`, `CommercialOutcome` no permiten `update()`/`delete()`
  vía Eloquent (`GuardsAppendOnlyRecords` lanza `LogicException`).
- **Sin cascada entre historiales**: un nuevo `CommercialOutcome` nunca reescribe
  `Feedback` o `PursuitDecision` previos; No Bid nunca crea un outcome Lost implícito.
- **Semántica explícita de "unknown"**: ausencia de fila ≠ `unknown` ≠ `pending` ≠
  `0` — cada estado se modela por separado, nunca inferido.
- **Evidencia obligatoria** para `Won`/`Lost` (CHECK de DB); sin evidencia, el estado
  queda en `not_yet_known`.
- **Configuración declarativa acotada**: `CommercialPreference` rechaza expresiones,
  SQL o JSON en su valor declarado (CHECK con allow-list de caracteres).
- **Recipients seguros por defecto**: inactivos y sin confirmar; cero recipients
  sembrados o activados por el boot del módulo (verificado contra `db:seed` real).
- **Aislamiento CAFCA/SQL Server**: conexión local MySQL por defecto en los 3
  modelos de identidad; todas las FKs de las 13 tablas apuntan únicamente a
  tablas `opportunities_*` o a `users` (atribución), nunca a esquema CAFCA;
  ninguna migración referencia `sqlsrv` ni el namespace `Cafca`.
- **Migraciones reversibles**: las 6 migraciones se revierten en orden de
  dependencia inverso sin tocar esquema o datos ajenos (verificado con un
  esquema/tabla centinela creado fuera de Opportunities).

## Rollback boundary

Deshabilitar el registro del módulo (`modules_statuses.json`) y revertir
únicamente las 6 migraciones propias en orden inverso de dependencia
(`2026_09_11_100005` → `...100000`). Ningún `down()` deshabilita FK checks
globalmente, altera `users` u otra tabla de otro módulo, ni requiere conexión
SQL Server. Si se ingresaron datos locales tras un ticket posterior, el
rollback de esquema requiere una decisión de exportación/retención aprobada
por separado — `migrate:rollback` no es un mecanismo de preservación de datos.

## No-goals explícitos de esta fundación

- No hay ingesta de ninguna fuente externa (OCID, plataformas de contratación, etc.).
- No hay scoring, motor de reglas, evaluador ni matching de capacidades.
- No hay entrega de digest ni activación de ningún recipient.
- No hay rutas, API, UI, policy, comando ni job.
- No hay entidad `Contact`, EAV, historial genérico polimórfico ni fusión
  cross-source de identidades.
- No hay relación ni escritura hacia CAFCA/SQL Server.

## Evidencia de verificación (Work Units 1-7)

- Suite completa del módulo: `php artisan test --testsuite=Modules --filter=Opportunities`
  → **139 passed (316+ assertions)** sobre MySQL 8.4 aislado (Sail).
- Compatibilidad de módulos: `Laravel13ModulesCompatibilityTest` → **6 passed (7 assertions)**.
- Reversibilidad: `MigrationOwnershipTest` → **5 passed (110 assertions)**, incluyendo
  aplicar/revertir las 6 migraciones con un esquema centinela ajeno que sobrevive
  intacto, e inspección de FKs (allow-list `opportunities_*`/`users`).
- Cero recipients tras `db:seed` real (no solo por ausencia de seeder de Opportunities).
- Auditoría independiente de solo lectura (`docs/ai/cla-410-independent-audit.md`):
  veredicto sólido, hallazgo A (casing/autoload) corregido, hallazgo B (WU7)
  cerrado con `MigrationOwnershipTest`.

## CLA-411 — Capability Registry: verificación y siembra inicial

Extiende `CapabilityRegistryEntry` (sin tocar el eje `status` de ciclo de vida
de CLA-410) con un eje independiente de verificación/evidencia:

- `verification_status`: `VERIFIED` / `PARTIALLY_VERIFIED` / `UNKNOWN` /
  `NOT_AVAILABLE` (default `UNKNOWN`), con CHECK allow-list.
- `evidence_ref`: cita a la fuente, nullable. CHECK de DB: `VERIFIED` y
  `PARTIALLY_VERIFIED` exigen `evidence_ref` no nulo; `UNKNOWN` y
  `NOT_AVAILABLE` lo exigen nulo.
- `OpportunityCapabilityRegistrySeeder`: seeder idempotente
  (`updateOrCreate` por `key`), **no registrado en ningún lugar automático**
  (ni boot, ni migración, ni `DatabaseSeeder` raíz). Puebla 15 capacidades
  `VERIFIED` con cita a `docs/oportunities/Claesen_perfil.docx` (sports
  lighting, LED retrofit, ingeniería lumínica, instalaciones eléctricas,
  mástiles, control, commissioning, mantenimiento, turnkey, alcance BE/NL/DE)
  y 4 `UNKNOWN` sin evidencia (certificación VCA*, capacidad financiera,
  referencias comparables, pólizas de seguro — el perfil no las confirma).
- SDD: `openspec/changes/opportunities-capability-registry/`.
- Verificación: `CapabilityVerificationTest` 10/10, `CapabilityRegistrySeedTest`
  7/7, suite completa de Opportunities 156/156 (420 assertions).

## CLA-412 — Conector TED (primer conector externo real)

El primer conector externo real del módulo. Introduce deliberadamente la
primera superficie operacional (`Jobs/`), manteniendo todo lo demás inerte.

- **`TedClient`** (`Modules/Opportunities/Services/TedClient.php`): habla
  solo HTTP con la Search API pública de TED
  (`POST api.ted.europa.eu/v3/notices/search`, sin auth). Backoff
  exponencial acotado (`MAX_ATTEMPTS = 5`) en 429/5xx/timeout; nunca
  reintenta otros 4xx.
- **`TedCpvScope`**: 19 códigos CPV verificados contra el archivo oficial
  `cpv.gc` del eForms SDK (Publications Office de la UE). `34991000`
  (familia incorrecta, luces militares) queda explícitamente excluido.
- **`TedNoticeMapper`**: mapea cada notice directamente a
  `Opportunity`/`OpportunityNotice`/`Buyer` — **sin columna ni tabla de
  payload crudo** (CLA-410 no la tiene; decisión arquitectónica confirmada).
  Idempotente; valores desconocidos quedan `null`, nunca fabricados ni cero.
- **`FetchTedNoticesJob`** (`Modules/Opportunities/Jobs/`): queueable,
  transacción por notice (un fallo de mapeo no pierde el resto del lote).
  **No registrado en el scheduler, no despachado automáticamente en ningún
  lado** — despacharlo es una decisión operacional separada, futura.
- `ModuleInertnessTest` se actualizó deliberadamente: `Jobs/` ya no está
  prohibido (es la primera excepción real), pero `Mail`/`Notifications`/
  `Console`/`Policies`/`Http` siguen prohibidos.
- SDD: `openspec/changes/opportunities-ted-connector/`.
- Investigación verificada contra fuente primaria antes de diseñar: API
  probada en vivo, wildcards CPV confirmados empíricamente, nombres de
  campo (`winner-name`, `total-value`, `buyer-identifier`) verificados
  contra la documentación oficial de TED, CPV verificados contra el archivo
  oficial del eForms SDK.
- Verificación: `TedClientTest` 7/7, `TedNoticeMapperTest` 8/8,
  `FetchTedNoticesJobTest` 4/4, suite completa de Opportunities **175/175
  (489 assertions)**.

## CLA-413 — Conector TenderNed (segundo conector externo real)

Segundo conector, mismo patrón arquitectónico que CLA-412 (cliente HTTP →
mapper directo → job queueable no-automático), adaptado al dataset OCDS
descargable de TenderNed en lugar de una API de búsqueda en vivo.

- **`TenderNedClient`** (`Modules/Opportunities/Services/TenderNedClient.php`):
  descarga bajo demanda el archivo `{year}.jsonl.gz` de un año específico
  (`GET data.open-contracting.org/en/publication/133/download`), descomprime
  con `gzdecode()` y decodifica línea por línea (JSON Lines). Nunca descarga
  el histórico completo por defecto. Mismo backoff acotado que `TedClient`.
- **`TedCpvScope::matches()`**: nuevo método sobre la misma clase de CLA-412
  (sin duplicar la lista de códigos) que normaliza el sufijo de dígito de
  control que TenderNed agrega al `classification.id` (`"45316110-9"` →
  `"45316110"`) antes de comparar contra el scope ya verificado.
- **`TenderNedRecordMapper`**: mapea cada release OCDS directamente a
  `Opportunity`/`OpportunityNotice`/`Buyer` — sin columna ni tabla de payload
  crudo, mismo principio arquitectónico que CLA-412. Idempotente; valor
  resuelto desde el primer award con supplier, si no existe cae a
  `tender.value`, si tampoco existe queda `null`. Buyer solo se crea si hay un
  party con rol `buyer` declarado Y el bloque `buyer.id` de nivel superior
  está presente.
- **`FetchTenderNedNoticesJob`** (`Modules/Opportunities/Jobs/`): a diferencia
  de TED, el dataset de TenderNed **no trae filtro CPV server-side** — el job
  filtra client-side con `TedCpvScope::matches()` antes de mapear. Transacción
  por registro; un fallo de mapeo no pierde el resto del lote. **No
  registrado en el scheduler, no despachado automáticamente en ningún lado**.
- Alcance confirmado con el usuario: **solo el dataset OCDS trimestral**,
  descarga por año bajo demanda. El feed "RSS" de TenderNed es en realidad
  Atom y no trae código CPV (solo texto libre) → fuera de alcance. La API XML
  con credenciales está actualmente **suspendida** para nuevas solicitudes →
  fuera de alcance, no "en paralelo sin bloqueo" como decía el ticket
  original. `OpportunityLot`/`OpportunityLotRevision` no se pueblan en esta
  ronda (deferred, igual que en CLA-412).
- SDD: `openspec/changes/opportunities-tenderned-connector/`.
- Investigación verificada contra fuente primaria antes de diseñar: dataset
  2016 descargado en vivo (8.167 registros reales), CPV real inspeccionado en
  un registro real, adjudicaciones/ganadores reales confirmados, feed Atom
  probado en vivo, suspensión de la API XML confirmada en la propia página de
  TenderNed.
- Verificación: `TenderNedClientTest` 5/5, `TenderNedRecordMapperTest` 7/7,
  `FetchTenderNedNoticesJobTest` 5/5, suite completa de Opportunities
  **192/192 (537 assertions)**.

## CLA-441 — Conector Vergabemarktplatz NRW/DE (tercer conector externo real)

Tercer conector, mismo patrón arquitectónico (cliente HTTP → mapper directo
→ job queueable no-automático) — pero con una diferencia estructural real
frente a TED/TenderNed: este endpoint no acepta ningún parámetro de
consulta, así que el filtrado CPV es 100% client-side en el mapper.

- **Premisa técnica original muerta, verificada en vivo:** el endpoint
  documentado por el ticket (`daten.vergabe.nrw.de/rest/evergabe`, PDF de
  sept-2018) no resuelve por DNS. La arquitectura real (confirmada vía
  `govdata.de`, listado activo 2026-02-27): siete portales VMP regionales
  independientes (`evergabe.nrw.de`, `vergabe.metropoleruhr.de`,
  `vmp-rheinland.de`, `evergabe.blb.nrw.de`, `vergabe-westfalen.de`,
  `vergabe.stadt-koeln.de`, `vergaben-wirtschaftsregion-aachen.de`), cada
  uno con su propio endpoint bulk. Alcance de este ticket: solo
  `evergabe.nrw.de` (el ancla, cobertura estatal); los otros seis quedan
  diferidos.
- **`NrwClient`** (`Modules/Opportunities/Services/NrwClient.php`): un único
  `GET` sin parámetros a `https://www.evergabe.nrw.de/VMPSatellite/opendata?id=...`,
  devuelve un ZIP con ~1200 XMLs (un archivo por aviso) más un manifiesto
  `index.xml`. Mismo backoff acotado que `TedClient`.
- **`NrwNoticeMapper`**: abre el ZIP vía `ZipArchive` (necesita un archivo
  temporal, no puede leer de un string en memoria), reconoce dos familias
  de formato reales dentro del mismo lote — `NOTICE_NAT` (schema nacional
  alemán, ambas versiones `R1.2019`/`R2.0.9.S03` idénticas en estructura) y
  UBL/eForms-DE 2.1 (`ContractNotice`/`PriorInformationNotice`/
  `ContractAwardNotice`, la misma familia de namespaces que usan los propios
  eForms de TED) — filtra cada aviso contra `TedCpvScope::matches()`
  (reutilizado sin cambios) y mapea solo los que coinciden a
  `Opportunity`/`OpportunityNotice`/`Buyer`. `external_notice_id` y
  `evidence_locator` se derivan siempre del nombre de archivo del ZIP
  (`https://www.evergabe.nrw.de/VMPSatellite/notice/{id}`), nunca de un
  campo específico de cada formato — ver hallazgos abajo.
- **`FetchNrwNoticesJob`**: orquesta cliente + mapper; a diferencia de los
  otros dos conectores, la resiliencia por-entrada (un aviso corrupto no
  pierde el resto del lote) vive dentro de `NrwNoticeMapper::mapBatch()`
  mismo, no en el job, porque el cliente devuelve un único blob ZIP en vez
  de una lista de avisos para iterar. **No registrado en el scheduler, no
  despachado automáticamente en ningún lado.**
- SDD: `openspec/changes/opportunities-nrw-connector/`.
- **Tres hallazgos reales encontrados por el propio ciclo RED/GREEN de
  Work Unit 2, no por más investigación previa:**
  1. `iterator_to_array()` de PHP sobre varios elementos `SimpleXMLElement`
     hermanos con el mismo nombre colapsa todos menos el último bajo una
     sola clave (`'CPV_CODE' => último valor`) en vez de una lista
     indexada — varios códigos CPV se perdían silenciosamente; corregido
     con un `foreach` explícito.
  2. El id interno de un documento UBL (`cbc:ID[@schemeName="notice-id"]`,
     un UUID) no tiene ninguna relación con la URL real del portal ni con
     el nombre de archivo del ZIP; y el campo de URL de participación de
     `NOTICE_NAT` queda vacío en un aviso ya adjudicado, violando el
     `NOT NULL` de `opportunities_notices.evidence_locator`. Corregido:
     ambos valores se derivan siempre del nombre de archivo del ZIP, el
     único identificador verificado estable en ambos formatos.
  3. La fixture UBL `PriorInformationNotice` se había evaluado como fuera
     de alcance durante la investigación revisando solo una parte de su
     lista CPV; su lista real completa (57 códigos) incluye `45310000`
     (instalación eléctrica general), dentro del alcance real de Claesen —
     documentos SDD corregidos (3 avisos dentro de alcance en la fixture,
     no 2).
- Fixture real (`Modules/Opportunities/tests/Fixtures/nrw/open-data-batch.zip`):
  6 avisos reales sin modificar recortados de un lote de 1207 avisos
  descargado en vivo, más el manifiesto `index.xml` real (trimmed a esos 6
  IDs) — ejercita el camino "raíz no reconocida, se salta sin romper el
  lote" con datos 100% reales, sin necesidad de fabricar un XML corrupto.
- No-goals: los otros 6 portales regionales NRW, watermark incremental vía
  `index.xml`, tabla de payload crudo, scheduler activo.
- Verificación: `NrwClientTest` 5/5, `NrwNoticeMapperTest` 9/9,
  `FetchNrwNoticesJobTest` 3/3, suite completa de Opportunities **405/405
  (1090 assertions)**.

## CLA-443 — Instrumentación de precision/recall (última investigación de Fase 0)

Servicio de solo lectura, `PipelineQualityMetrics`
(`Modules/Opportunities/Services/`), que calcula métricas de calidad del
propio pipeline puramente a partir de datos que el módulo ya persiste —
sin escritura, sin esquema nuevo, sin UI, sin job.

- **Métricas calculadas** (todas con desglose por fuente vía `bySource`):
  cobertura de revisión, precisión, un proxy de recall, tasa de ruido
  entre revisadas, tasa de rechazo sobre todo lo mostrado, únicas-nuevas-
  relevantes por periodo/fuente, desacuerdo entre revisores.
- **"Score alto" = `EvaluationTier::Scored`** — el límite de decisión que
  el propio motor de scoring (CLA-417) ya define, no un umbral numérico
  de `fit_score` inventado. Resuelto vía `Opportunity::latestEvaluation`
  (ya existente desde CLA-418), evaluado en el momento de la consulta, no
  reconstruido históricamente al momento de cada exposición.
- **Cada ratio es `null`** (nunca `0`/`NaN`/excepción) cuando su
  denominador es cero — un cero real sobre una población real (`0/50`)
  se distingue explícitamente de la ausencia real de dato (`0/0`).
- **Tasa de ruido** (denominador: eventos de feedback) y **tasa de
  rechazo** (denominador: todas las exposiciones) son dos métricas
  separadas a propósito — el propio ticket advierte contra fusionarlas.
- **Desacuerdo entre revisores** se reporta como conteo diagnóstico puro
  — sin regla de consolidación (mayoría, último gana, etc.), diferida
  explícitamente a una SDD futura por el propio ticket.
- Un `CommercialOutcome` de Won/Lost **nunca** afecta ninguna métrica —
  Bid/Won no sustituyen la valoración de relevancia humana.
- Nunca lee `Modules\Analytics`/`app_events` — verificado por un test que
  inspecciona el código fuente del servicio.
- SDD: `openspec/changes/opportunities-quality-metrics/`.
- Verificación: `PipelineQualityMetricsTest` 10/10 (los 5 escenarios
  exigidos por la aceptación — cero feedback, feedback parcial,
  duplicados, desacuerdo, relevante+Lost — más ventana vacía, consistencia
  de desglose por fuente y aislamiento de Analytics), suite completa de
  Opportunities **415/415 (1118 assertions)**.

## CLA-540 — Enriquecimiento de notices (país, CPV, deadline)

Prerequisito verificado de CLA-417 (Scoring v1): añade `country_code`,
`cpv_codes` y `submission_deadline_at` a `opportunities_notices`, poblados
por los mappers de TED y TenderNed a partir de campos que ambos conectores
ya recibían pero descartaban.

- **Migración aditiva** (`2026_09_16_100000_...`): las tres columnas nullable,
  sin defaults inventados. `country_code` es `CHAR(3)` (no `CHAR(2)`) porque
  TED devuelve **ISO alpha-3** (`FRA`, `DEU`, verificado en vivo) mientras
  TenderNed devuelve **alpha-2** (`NL`) — se guarda el formato tal cual llega
  de cada fuente, documentado como inconsistencia conocida en vez de fabricar
  una tabla de conversión sin una regla real de país excluido contra la que
  validarla.
- **TED**: `FetchTedNoticesJob::FIELDS` ganó `buyer-country`,
  `classification-cpv`, `deadline-receipt-tender-date-lot` y
  `...-time-lot` (verificados contra la lista oficial de campos y contra la
  API real con notices 2025). `classification-cpv` se deduplica (viene
  repetido por lote en la respuesta real); el deadline usa el más próximo
  entre lotes, emparejando fecha/hora por índice — una fecha sin hora
  emparejada cae al offset propio de esa fecha a las 00:00, nunca a UTC ni a
  la hora de otro lote.
- **TenderNed**: `country_code` desde la party con rol `buyer`,
  `cpv_codes` desde `tender.classification.id` normalizado (reutiliza
  `TedCpvScope::normalize()`, extraído del `matches()` de CLA-413 sin cambiar
  su comportamiento), `submission_deadline_at` desde
  `tender.tenderPeriod.endDate` (verificado en vivo contra el dataset 2024
  real, ISO-8601 completo con offset).
- SDD: `openspec/changes/opportunities-notice-enrichment/`.
- Verificación: suite completa de Opportunities **199/199 (551 assertions)**,
  `pint --test` limpio, sin regresión.

## CLA-417 — Scoring v1 (WU1-4 de 4 implementados, no cerrado en Linear)

Primera capa de evaluación explicable del módulo. SDD:
`openspec/changes/opportunities-scoring-v1/`. Arquitectura de dos etapas:
filtro duro no compensatorio (solo con evidencia + regla explícita) seguido
de suma ponderada sobre ejes separados (técnico, económico, temporal), con
feedback explícito como capa de override (no como peso) y `no_bid`/`lost`
como contexto que nunca penaliza.

- **WU1 — parámetros de scoring y cost assessments**: `opportunities_scoring_parameters`
  (append-only, versionada; margen mínimo 10.000 EUR, pesos de ejes 50/30/20,
  rúbrica técnica 60/25/15 — hipótesis de gestión editable, no derivada
  estadísticamente) + `opportunities_cost_assessments` (append-only, líneas
  con importe o "no aplica" + motivo explícito, nunca un costo inferido).
  Validación de forma por clave/línea con `InvalidArgumentException`
  (patrón real de `DigestRecipient`, no `LogicException` como decía el SDD
  original — corregido al implementar). `Scoring/ScoringParameters` (read
  model `current()`/`snapshot()`). Seeder idempotente, no registrado en
  ningún lugar automático.
- **WU2 — extracción de evidencia con Gemini**: `opportunities_notice_extractions`
  (append-only, cache semántico por hash de input — solo extracciones
  exitosas cachean). Gemini solo devuelve claims categóricos con cita
  textual verbatim (`ClaimsValidator` verifica cada cita como substring del
  texto de entrada; una cita fabricada se descarta y se cuenta, nunca se
  acepta). `RequirementKeyMap` (tabla cerrada multilingüe NL/FR/DE/EN hacia
  las 4 capacidades UNKNOWN del registro). `GeminiStructuredClient` (cliente
  propio, no extiende `GeminiService` que devuelve `[]` sin distinguir la
  causa del error; reutiliza `GoogleServiceAccountAuthService` y la config
  existente; backoff acotado igual que `TedClient`; `temperature=0` +
  `seed` fijo). Fallo de IA (HTTP, JSON inválido, sin token) queda con
  `ai_status` explícito, nunca como éxito vacío.
- Verificación: `ScoringParameterTest` 15/15, `CostAssessmentTest` 11/11,
  `NoticeEvidenceExtractionTest` 10/10, `RequirementKeyMapTest` 15/15,
  `MigrationOwnershipTest` 5/5 (135 assertions, 16 tablas / 10 migraciones
  reversibles), suite completa de Opportunities **250/250 (658 assertions)**,
  `pint --test` limpio.
- **WU3 — evaluador determinista**: `opportunities_evaluations` (append-only,
  idempotente por `(notice, input_hash)`). `ExcludedCountryRule` y
  `UnavailableMandatoryCapabilityRule` (filtro duro, solo evidencia + regla
  explícita). `TechnicalFitScorer`/`EconomicAttractivenessScorer`/
  `TemporalViabilityScorer` (tres ejes independientemente conocidos; un eje
  desconocido nunca resta ni suma, sale del numerador y del denominador).
  `OpportunityEvaluator` orquesta filtro → ejes → score ponderado → tier,
  con feedback explícito como override (no como peso) y `no_bid`/`lost`
  como flags de solo-contexto que nunca tocan el cálculo.
  **Hallazgo de diseño (TED alpha-3 vs `CommercialPreference` alpha-2):**
  verificado que `CommercialPreference.declared_value` solo admite
  ISO alpha-2 por CHECK de base de datos, mientras TED guarda `country_code`
  en alpha-3 (CLA-540) — un código de 3 letras nunca puede igualar una
  preferencia declarada. `ExcludedCountryRule` trata ese caso como
  `unknown` con evidencia explicando el porqué, nunca como `pass` silencioso
  ni como exclusión fantasma.
  **Tres hallazgos reales descubiertos por los propios tests, no ruido:**
  (1) `preferred_segment` trataba `site_type=unknown` como componente
  conocido con 0 puntos en vez de desconocido — corregido para que un
  `site_type` no identificado deje el componente sin conocer, nunca en un
  no-match silencioso; (2) el hash de `EvaluationInput` no normalizaba el
  orden de claves dentro de `claims` antes de hashear, así que el mismo
  input podía producir dos hashes distintos tras un round-trip por JSON de
  MySQL (que reordena claves internamente) — mismas entradas ya producen
  siempre una sola evaluación; (3) el CHECK `fit_score`/`tier` exigía
  `fit_score NOT NULL` para cualquier tier que no fuera `eliminated`/
  `incomplete`, contradiciendo el propio diseño ("sin eje conocido ⇒
  fit_score = null, tier needs_review") — relajado a la única dirección
  que siempre es cierta.
- Verificación WU3: `HardFilterTest` 11/11, `TechnicalFitScorerTest` 9/9,
  `EconomicAttractivenessScorerTest` 9/9, `TemporalViabilityScorerTest` 6/6,
  `OpportunityEvaluatorTest` 12/12 (la lista de aceptación completa del
  ticket), `MigrationOwnershipTest` 5/5 (147 assertions, 17 tablas / 11
  migraciones reversibles), suite completa de Opportunities **297/297
  (761 assertions)**, `pint --test` limpio.
- **WU4 — job y cierre**: `EvaluateOpportunityJob(int $opportunityId)`
  (`Modules/Opportunities/Jobs/`) evalúa la última revisión de notice
  observada de una oportunidad (`ORDER BY observed_at DESC, id DESC`) vía
  `OpportunityEvaluator`. Sin oportunidad sin notices, no falla, solo
  registra un warning y no crea evaluación. Mismo patrón que
  `FetchTedNoticesJob`/`FetchTenderNedNoticesJob`: no registrado en el
  scheduler, no despachado desde ningún código de arranque/provider —
  despacharlo es una decisión operacional separada y futura.
  `ModuleInertnessTest` confirmado sin cambios (la excepción de `Jobs/` ya
  existía desde CLA-412, se extiende sin modificarla).
- Verificación WU4: `EvaluateOpportunityJobTest` 4/4, suite completa de
  Opportunities **301/301 (766 assertions)** sin regresión, `pint --test`
  limpio.
- **CLA-417 = Done en Linear** (2026-09-17), commits `1a0255a`/`5010a17`/
  `197a89c`/`aeb8947`.

## CLA-418 (OPP-007) — Review workspace: OpportunityResource + eventos de feedback

> SDD: `openspec/changes/opportunities-review-workspace/` (`proposal.md`,
> `design.md`, `specs/review-workspace/spec.md`, `tasks.md`).
> 4 Work Units, mismo formato encadenado que CLA-417.

Primer recurso Filament del módulo — cierra el loop de CLA-417 (nada
mostraba ni capturaba feedback sobre las evaluaciones hasta este ticket).

- **WU1 — esquema**: `RelevanceAssessment` gana un tercer valor (`NotSure`),
  migración aditiva sobre un CHECK escrito a mano (no derivado del enum).
  Catálogo de motivos de feedback como enum simple (`FeedbackReasonCategory`,
  6 casos) + columna nullable `reason_category` — decisión explícita:
  se descartó el patrón versionado de `ScoringParameter` (tabla +
  auditoría + seeder) por sobredimensionado para 6 categorías fijas que
  hoy nadie puede editar desde ningún backoffice. **Corrección real
  encontrada durante la propia verificación de WU1** (no un hallazgo
  anticipado en el diseño): `OpportunityEvaluator` (CLA-417) escribe el
  `Feedback::assessment` más reciente tal cual en
  `opportunities_evaluations.relevance_override`, cuyo CHECK propio
  (también CLA-417) solo admitía `relevant`/`irrelevant` — sin ampliarlo
  también, el evaluador habría roto con `QueryException` en cuanto un
  revisor eligiera "no seguro". Migración de ampliación adicional,
  mismo guard de rollback.
- **WU2 — read model y Service, sin UI**: `Opportunity` gana 4 `hasMany`
  (feedback/pursuitDecisions/commercialOutcomes/evaluations) y 2
  `hasOne(latestOfMany)` (`latestNotice` por `observed_at`,
  `latestEvaluation` por `evaluated_at`) — no tenía ninguna de estas
  relaciones pese a que los modelos existen desde CLA-410/417.
  `OpportunityLatestState` (último valor + timeline por eje, nunca fusiona
  las tres historias independientes). `OpportunityFeedbackService` es el
  único escritor de este ticket: `recordRelevance` reutiliza una sola
  `OpportunityExposure` por oportunidad (`firstOrCreate`, el índice único
  de esa tabla rechaza un `create()` a ciegas en un segundo clic);
  `recordCommercialOutcome` valida "Won/Lost necesita `outcome_at` + al
  menos una evidencia" en PHP antes de la base (el CHECK de CLA-417 queda
  de respaldo). Evento nuevo `OPPORTUNITY_FEEDBACK_GIVEN`
  (`Modules\Analytics\Enums\EventName`), disparado **después** de que
  `DB::transaction()` retorna — primer uso manual de `EventTracker` en
  todo el repo (`RecordAppEventJob` no encadena `->afterCommit()` por su
  cuenta).
- **WU3 — `OpportunityResource` de solo lectura**: `canAccess()` →
  `super_admin`/`admin` únicamente, mismo patrón que `FoClientResource`.
  `canCreate`/`canEdit`/`canDelete` en `false`. Tabla e infolist muestran
  `latestNotice`/`latestEvaluation` (eager-loaded). Badge "Generado por
  IA" (AI Act Art. 50) visible solo si hay evaluación. `lang/{en,nl}/resource.php`
  nuevos. **Segundo hallazgo real de la sesión**: un recurso Filament
  registra rutas automáticamente para sus páginas — `ModuleInertnessTest`
  tuvo que pasar de "cero rutas" a "exactamente las 2 páginas de
  `OpportunityResource`, nada más", no solo retirar la aserción de "cero
  recursos Filament".
- **WU4 — las 3 acciones conectadas de punta a punta**: `Action::make(...)`
  en `ViewOpportunity` (relevancia / Bid-No Bid / Won-Lost), cada una
  delegando a `OpportunityFeedbackService` — nunca escribe Eloquent desde
  el closure de Filament, mismo patrón que
  `ViewMaintenanceRequest`/`MaintenanceRequestService` de FieldOps. Tres
  `RelationManager` de solo lectura (uno por eje: feedback/pursuit/outcome),
  deliberadamente separados en vez de un timeline unificado, para que dos
  revisores en desacuerdo se vean como dos filas sin insinuar causalidad
  entre las tres historias independientes. **Detalle técnico real
  encontrado**: una `ValidationException` lanzada desde el Service dentro
  del closure de una Action llega con claves "planas" (`evidence_locator`);
  Livewire/Filament solo la mapea automáticamente al bolsillo de errores
  del formulario si las claves ya vienen prefijadas con
  `mountedActions.{índice}.data.*` — el closure de la Action captura la
  excepción del Service y la re-lanza con las claves reescritas.
- **Verificación acumulada**: `RelevanceAssessmentNotSureTest` 6/6,
  `EvaluationRelevanceOverrideNotSureTest` 5/5, `MigrationOwnershipTest`
  actualizado (11→14 migraciones), `OpportunityLatestStateTest` 5/5,
  `OpportunityFeedbackServiceTest` 9/9, `OpportunityFeedbackEventTrackingTest`
  5/5, `OpportunityResourceAuthorizationTest` 3/3, `OpportunityResourceDisplayTest`
  3/3, `OpportunityResourceFeedbackActionsTest` 6/6. Suite completa de
  Opportunities: **343/343 (886 assertions)** sin regresión (baseline
  312/312 antes de este ticket); suite completa de Analytics 22/22 (132
  assertions) sin regresión por el nuevo caso de enum. `pint --test`
  limpio en todos los archivos tocados.
- **No-goals explícitos**: slots de exploración deliberada (depende de
  CLA-419/digest, todavía Backlog), el digest en sí, UI de
  `CommercialPreference` (CLA-415), Contract DNA (CLA-416), timeline
  unificado entre las tres historias, catálogo de motivos editable desde
  el backoffice.
- Sin push, sin PR, sin deploy.

## CLA-419 (OPP-008) — Weekly digest: pipeline calificado

> SDD: `openspec/changes/opportunities-weekly-digest/` (`proposal.md`,
> `design.md`, `specs/weekly-digest/spec.md`, `tasks.md`).
> 3 Work Units, mismo formato encadenado que CLA-417/418.

Primer consumidor real de `DigestRecipient` (CLA-410, vacío desde entonces).

- **Investigación previa resolvió la duda de integración del propio
  ticket**: `performance:send-watchdog-report` (Performance, lunes 08:00)
  es un reporte de riesgo de flujo de caja con destinatario único por
  config — contenido y modelo de destinatarios totalmente distintos, sin
  abstracción compartida. Se construyó un **digest separado**, sin tocar
  Watchdog ni el contrato de campañas de Mailing (`MarketingCampaignInterface`
  atado a `Prospect`/unsubscribe/tracking, no aplica a un reporte interno).
- **Cambio colateral declarado y decidido con el usuario antes de empezar**
  (commit `cf91e24`, separado de este ticket): se eliminó
  `Schedule::command('analytics:send-watchdog-report')` de
  `routes/console.php` — apuntaba a un comando inexistente en todo el
  repo, fallaba en silencio cada lunes.
- **WU1 — esquema**: tabla append-only `opportunities_digest_deliveries`
  (un renglón por intento de envío, sin constraint único por
  `(recipient, period)` — la idempotencia es una verificación de
  aplicación, no de BD, para conservar el historial de reintentos
  completo) + `OpportunityDigestRecipientSeeder` (no automático) para el
  único destinatario confirmado (orelvys.cuellar@claesen-verlichting.be).
  **Dos hallazgos reales de la propia verificación**: (1) índice compuesto
  autogenerado excedía 64 caracteres en MySQL (mismo patrón ya
  documentado en CLA-410), corregido con nombre explícito corto; (2) el
  seeder intentaba marcar un destinatario como confirmado sin un `User`
  real que respalde la confirmación — `DigestRecipient::booted()` lo
  rechaza correctamente (`confirmed_at` exige `confirmed_by_user_id`);
  corregido para dejarlo identificado pero inactivo cuando no hay un
  actor real, nunca fabricando una confirmación.
- **WU2 — query del pipeline calificado**: `QualifiedPipelineDigest`
  (distinta de `OpportunityLatestState` de CLA-418, que responde por una
  sola oportunidad; esta responde cuáles oportunidades califican).
  Califica solo si: última evaluación tier `Scored`; notice no
  cancelado/completo y deadline no vencido (o null); sin `CommercialOutcome`
  Won/Lost ni `PursuitDecision` No-Bid ya registrado. Un `Bid` o ninguna
  decisión no excluyen.
- **WU3 — Mailable, vista y comando de punta a punta**:
  `WeeklyPipelineDigestMail` + `opportunities:send-weekly-digest`
  (`Mail::to()->send()` síncrono, mismo patrón que `WatchdogRiskReportMail`
  de Performance), idempotente por `(recipient, period)`, cada intento
  (éxito o fallo) queda en `opportunities_digest_deliveries` sin PII del
  destinatario en el mensaje de error. Despachable pero **sin scheduler
  activado**. Tercer narrowing deliberado de `ModuleInertnessTest`
  (`Mail/`+`Console/Commands/`), hecho en la misma unidad que introdujo
  esos directorios (mismo criterio que CLA-418: quien rompe la inercia,
  arregla el test en el mismo commit). **Dos hallazgos reales**: (1) un
  `DigestRecipient` "activo pero sin confirmar" es irrealizable vía
  Eloquent — el test que probaba ese caso se corrigió para usar un
  insert crudo que sortea el guard del modelo, probando el filtro del
  comando como defensa en profundidad real; (2) falso positivo en el
  propio test de "nunca presentar como beneficio" — la plantilla usa
  `style="margin: 0..."` (CSS) y el test detectaba la palabra "margin"
  ahí; corregido con `strip_tags()` antes de comparar el texto visible.
- **Verificación acumulada**: `OpportunityDigestDeliveryTest` 5/5,
  `OpportunityDigestRecipientSeederTest` 4/4, `QualifiedPipelineDigestTest`
  8/8, `SendWeeklyPipelineDigestCommandTest` 9/9, `MigrationOwnershipTest`
  actualizado (14→15 migraciones), suite completa de Opportunities
  **369/369 (954 assertions)** sin regresión (baseline 343/343 antes del
  ticket), `pint --test` limpio en todos los archivos tocados.
- **No-goals explícitos**: alertas inmediatas/destacadas (criterio y
  latencia objetivo pendientes según el propio ticket), UI de gestión de
  destinatarios (decisión explícita con el usuario), registro en
  scheduler, mail en cola (`ShouldQueue`).
- Sin push, sin PR, sin deploy.

## CLA-415 (OPP-009) — UI de CommercialPreference (reglas comerciales declaradas)

> SDD: `openspec/changes/opportunities-commercial-preference-ui/`
> (`proposal.md`, `design.md`, `specs/commercial-preference-ui/spec.md`,
> `tasks.md`). 2 Work Units de implementación + 1 de cierre documental,
> mismo formato encadenado que CLA-417/418/419.

Segundo recurso Filament del módulo. Da a `super_admin`/`admin` una forma
de declarar reglas de país (preferido/excluido, global o por fuente) sin
tocar código ni seeder — `CommercialPreference` (CLA-410) ya existía,
totalmente restringida a nivel de BD, pero sin ningún escritor hasta este
ticket.

- **Dos brechas reales de alcance resueltas con el usuario antes de
  diseñar**: (1) el "margen mínimo editable" de notas viejas del ticket es
  `ScoringParameter::MinMargin` (CLA-417, append-only, tabla totalmente
  distinta, cero UI existente) — confirmado fuera de alcance, ticket
  futuro separado. (2) la preferencia "Musco/Philips" **no** está conectada
  a `CommercialPreference` — es una constante PHP fija en
  `TechnicalFitScorer` (`PREFERRED_BRANDS`), y el propio comentario del
  código confirma que `procurement_category` "intencionalmente no se
  puntúa aún" — la UI solo expone `geography_country`, la única dimensión
  que `EvaluationInput::build()` realmente lee.
- **Hallazgo real adicional**: `CommercialPreference` no tenía ninguna
  columna de auditoría pese a ser la única configuración mutable del
  módulo con consumidor real en scoring — se agregaron
  `created_by_user_id(_snapshot)`/`updated_by_user_id(_snapshot)`, mismo
  patrón FK+snapshot del resto del módulo.
- **WU1 — esquema y Service**: migración aditiva de columnas de auditoría
  + `CommercialPreferenceService` (create/update/archive/activate), único
  escritor. Valida forma de país (alpha-2) y declaraciones duplicadas
  —**incluso contra filas archivadas**, porque el índice único compuesto
  de la BD tampoco las exime— antes del CHECK/índice como respaldo.
  `archive()`/`activate()` siempre operan sobre la misma fila, nunca crean
  una segunda.
- **WU2 — `CommercialPreferenceResource`**: mismo grupo de navegación
  (`growth_acquisition`) y RBAC que `OpportunityResource`, pero a
  diferencia de ese resource (solo lectura), este ofrece Create/Edit
  reales —`CommercialPreference` es configuración mutable, no historial
  append-only— sin embargo **nunca delete** (`canDelete()`/
  `canDeleteAny()` en `false`; archivar vía el toggle `is_active` es el
  único camino de "borrado"). Create/Edit delegan al Service vía
  `handleRecordCreation()`/`handleRecordUpdate()`, nunca escriben Eloquent
  directo. `dimension`/`value_type` quedan fijos por el Service, nunca
  campos del formulario. Nuevo test end-to-end en `OpportunityEvaluatorTest`
  que declara una exclusión **a través del Service** (no un factory crudo)
  y confirma que el evaluador la sigue respetando.
- **Verificación acumulada**: `CommercialPreferenceAuditColumnsTest` 3/3,
  `CommercialPreferenceServiceTest` 8/8, `CommercialPreferenceResourceTest`
  7/7, `MigrationOwnershipTest` actualizado (15→16 migraciones),
  `ModuleInertnessTest` actualizado (la narrowing de rutas de CLA-418
  crece de 2 a 5 páginas), suite completa de Opportunities **388/388
  (1039 assertions)** sin regresión (baseline 369/369 antes del ticket),
  `pint --test` limpio en todos los archivos tocados.
- **No-goals explícitos**: UI de `procurement_category`/segmento (sin
  consumidor real en scoring), UI de `ScoringParameter` (ticket futuro
  separado), hard delete, cualquier cambio a `Scoring/**`.
- Sin push, sin PR, sin deploy.

## Historial de commits (rama `feature/opportunities`)

1. `2d4e074` — WU1: registro inerte del módulo.
2. `d51976a` — WU2: identidad de source, process y buyer.
3. `ec6ad8f` — WU3: notices, lots, revisiones y procedencia.
4. `bc1df81` — WU4: exposure y feedback de relevancia.
5. `d8cc325` — WU5: historiales de pursuit y outcome.
6. `3c7b293` — WU6: configuración declarativa y seguridad de recipients.
7. `3ce3845` — docs: auditoría independiente.
8. `92d5370` — fix: casing de factories (Hallazgo A).
9. `59303da` — WU7: reversibilidad de migraciones y cierre de auditoría.
10. `7e81d29`/`41a8257`/`747fc91` — docs: perfil técnico, planificación Fase 0, SDD OpenSpec.
11. `0b0b470` — CLA-411 WU1: eje de verificación/evidencia.
12. `559292f` — CLA-411 WU2: seeder idempotente del Capability Registry.
13. `8f0e3bb` — CLA-411 WU3: cierre con reversibilidad y handoff.
14. `a7222d5` — CLA-412: SDD OpenSpec del conector TED.
15. `aca7ec1` — CLA-412 WU1: cliente TED con backoff acotado y CPV scope.
16. `de049d2` — CLA-412 WU2: mapper directo de notices TED.
17. `88a8b9d` — CLA-412 WU3: job queueable no-automático del conector TED.
18. `2ab0175` — CLA-413: SDD OpenSpec del conector TenderNed.
19. `db3410a` — CLA-413 WU1: cliente TenderNed con backoff acotado y CPV scope.
20. `929cfd1` — CLA-413 WU2: mapper directo de registros OCDS TenderNed.
21. `a484989` — CLA-413 WU3: job queueable no-automático del conector TenderNed.
22. `a3186c3` — CLA-417: SDD OpenSpec de Scoring v1.
23. `8db0ad5` — CLA-540: SDD OpenSpec de enriquecimiento de notices.
24. `00c2718` — CLA-540 WU1: enriquece notices con país, CPV y fecha límite (Done en Linear).
25. `1a0255a` — CLA-417 WU1: parámetros de scoring auditados y cost assessments.
26. `5010a17` — CLA-417 WU2: extracción de evidencia con Gemini.
27. `197a89c` — CLA-417 WU3: evaluador determinista de oportunidades.
28. `aeb8947` — CLA-417 WU4: job de evaluación de oportunidades (Done en Linear).
29. `75ab58b` — CLA-418: SDD OpenSpec de Review Workspace.
30. `c48d386` — CLA-418 WU1: parámetros de relevancia y catálogo de motivos.
31. `488cba5` — CLA-418 WU1 (corrección): amplía el CHECK de `relevance_override` en evaluations.
32. `4d5464c` — CLA-418 WU2: read model, relaciones y `OpportunityFeedbackService`.
33. `10b784d` — CLA-418 WU3: `OpportunityResource` de solo lectura en Filament.
34. `2222f8c` — CLA-418 WU4: las 3 acciones conectadas de punta a punta (final).
35. `67c5565` — CLA-418: cierre de ticket, Done en Linear.
36. `cf91e24` — chore: elimina entrada muerta del scheduler (`analytics:send-watchdog-report`), colateral declarado de CLA-419.
37. `9fa7d49` — CLA-419: SDD OpenSpec de Weekly Digest.
38. `926792f` — CLA-419 WU1: historial de entrega y seeder de destinatario.
39. `b79a54a` — CLA-419 WU2: query de pipeline calificado.
40. `c39f540` — CLA-419 WU3: Mailable, vista y comando del digest semanal (incluye la tercera narrowing de `ModuleInertnessTest`).
41. `3948339` — CLA-419 WU4: documentación final.
42. `37a9288` — CLA-419: cierre de ticket, Done en Linear.
43. `8f2480f` — CLA-415: SDD OpenSpec de CommercialPreference UI.
44. `5e347bd` — CLA-415 WU1: columnas de auditoría y `CommercialPreferenceService`.
45. `8e96bcf` — CLA-415 WU2: `CommercialPreferenceResource` en Filament.
46. `10d6f0b`–`eb64e92` — CLA-441: conector NRW (SDD + 3 Work Units + docs).
47. `65f7b2d` — CLA-442: borradores de cumplimiento AI Act Art. 4 + RGPD.
48. `1925cc4`, `901c52d` — CLA-443: SDD + `PipelineQualityMetrics`.
49. `8299b34` — CLA-420: spike de acceso a öffentlichevergabe.de (DE), resultado positivo.
50. `17f67d9`–`21ee5ba` — CLA-426: conector Alemania (SDD + 3 Work Units).
51. `1ccca1b` — CLA-422: SDD OpenSpec de Buyer Intelligence v1.
52. `30ba1a2` — CLA-422: `BuyerIntelligence`/`BuyerIntelligenceSummary` + relación `Buyer::notices()`.
53. `7ca8eae` — CLA-423: SDD OpenSpec de Competitor Intelligence v1.
54. `5e841c5` — CLA-423 WU1: captura `winner_name` en notices de TenderNed.
55. `10add21` — CLA-423: corrige el conteo hardcodeado de `MigrationOwnershipTest` (16→17).
56. `3e521d2` — CLA-423 WU2: `CompetitorIntelligence`/`CompetitorIntelligenceSummary`.
57. `1593c77` — CLA-565: SDD OpenSpec del parser de eForms + 5 fixtures reales.
58. `e1ddf93` — CLA-565 WU1: tabla y modelo `opportunities_notice_terms`.
59. `a3ad343` — CLA-565 WU2: `TedEformsClient` + `TedEformsTermsParser`.
60. `f6cae39` — CLA-565 WU3: `ParseTedNoticeTermsJob`, no automático.
61. `d691fa7` — CLA-566: hallazgos del spike de adquisición documental (solo docs).
62. `547b8d2` — CLA-567: SDD del conector RIB + 2 fixtures reales.
63. `b040df7` — CLA-567 WU1: tabla `opportunities_document_manifests`, modelo y enum.
64. `6a5a54f` — CLA-567 WU2: `RibTenderClient` + `RibDocumentManifestParser`.
65. `d973adf` — CLA-567 WU3: `FetchRibDocumentManifestJob`, no automático.
66. `90673f7` — CLA-568 WU1: enum de estado generalizado + columna `portal`.
67. `05a1d1e` — CLA-568 WU2: `CosinexTenderClient` + `CosinexDocumentManifestParser`.
68. `54a8da8` — CLA-568 WU3: `FetchCosinexDocumentManifestJob`, no automático.
69. `65a8a79` — CLA-569 WU1: columna `bulk_download_url` + portal `aumass`.
70. `9839f24` — CLA-569 WU2: `AumassTenderClient` + `AumassDocumentManifestParser`.
71. `3909dca` — CLA-569 WU3: `FetchAumassDocumentManifestJob`, no automático.
72. `3ba570f` — CLA-570: documentación de la primera corrida real de punta a punta (solo docs).
73. `fe01e24` — CLA-571: fix de `TedNoticeMapper` para fechas TED con sufijo `Z`.
74. `6756db8` — CLA-572: fix de ambigüedad `NoLongerPublic` en aumass, nuevo estado `DocumentsUnavailable`.
75. `974a052` — CLA-574: fix de `FetchTedNoticesJob`, filtro de deadline futuro contra la API real de TED.
76. `98f182c` — CLA-573: decisión documentada (mantener gate Cero Complacencia), sin código.
77. `bd08d56` — CLA-576: Vertex AI a `europe-west1`, sin fallbacks a `us-central1`, guard test de residencia UE.
78. `f0b9f74` — CLA-582: primera evaluación real con Gemini (solo docs, sin código).
79. `1f21255` — CLA-583: normalización de país a alpha-2 en la ingesta (`CountryCode`, 4 conectores).
80. `b5fa6c6` — CLA-585: `CostAssessmentsRelationManager`, primera superficie de escritura del módulo.
77. `bd08d56` — CLA-576: Vertex AI a `europe-west1`, sin fallbacks a `us-central1`, guard test de residencia UE.

## CLA-426 — Conector Alemania öffentlichevergabe (cuarto conector externo real, Fase 1)

Gateado por CLA-420 (spike, Done): confirmó acceso real, gratuito y sin
registro al **Datenservice Öffentlicher Einkauf** del BeschA vía el mismo
OCP Data Registry (`data.open-contracting.org`) que ya usa TenderNed
(CLA-413) — publicación 136 en vez de 133. Reutiliza exactamente la misma
arquitectura de TenderNed (cliente HTTP → mapper directo → job
queueable no-automático) como **clases independientes**, sin compartir
código — mismo criterio que TED/TenderNed.

- **Investigación verificada contra el dataset real completo** (2024:
  220.220 registros, 122.8MB, descargado e inspeccionado en su totalidad
  desde el contenedor Docker del proyecto), no asumida por similitud con
  TenderNed. Dos rutas de campo genuinamente distintas:
  1. **CPV**: vive en `tender.items[].classification.id` (por ítem,
     209.260/220.220 registros) — el campo a nivel de tender que lee
     TenderNed no existe en ningún registro real (0/220.220).
  2. **Buyer**: se resuelve por `buyer.identifier.id` (220.217/220.220),
     no por el `buyer.id` de nivel superior de TenderNed (solo
     81.178/220.220, poco confiable).
- **`tender.noticeType`/`status`/`milestones`/`tenderPeriod.endDate` no
  existen en ningún registro real (0/220.220)** — consecuencia directa:
  este conector nunca resuelve `Active` (solo `Complete` con adjudicación
  + proveedor + valor real, o `Unknown`), y `submission_deadline_at` es
  siempre `null` para esta fuente — documentado como limitación real,
  nunca fabricado.
- **`GermanyClient`** (`Modules/Opportunities/Services/GermanyClient.php`):
  descarga `.jsonl.gz` por año, mismo backoff acotado que `TenderNedClient`.
- **`GermanyRecordMapper`**: mapeo directo idempotente, sin payload crudo,
  por los dos hallazgos de ruta de campo arriba.
- **`FetchGermanyNoticesJob`** (`Modules/Opportunities/Jobs/`): filtro CPV
  100% client-side (este dataset tampoco trae filtro server-side, igual
  que TenderNed), revisando cada `tender.items[]`, no un campo único.
  **No registrado en el scheduler, no despachado automáticamente.**
- SDD: `openspec/changes/opportunities-germany-connector/`.
- Verificación: `GermanyClientTest` 5/5, `GermanyRecordMapperTest` 12/12,
  `FetchGermanyNoticesJobTest` 4/4, suite completa de Opportunities
  **436/436 (1166 assertions)**.

## CLA-422 (OPP-105) — Buyer Intelligence v1

Servicio de solo lectura, `BuyerIntelligence`
(`Modules/Opportunities/Services/`), que agrega el historial de
`OpportunityNotice` de un `Buyer` individual — sin escritura, sin esquema
nuevo, sin UI, sin job. `Buyer` ganó la relación `notices(): HasMany` que le
faltaba desde CLA-410 (`Modules/Opportunities/Models/Buyer.php`).

- **Métricas calculadas** (`BuyerIntelligenceSummary`, inmutable):
  `noticeCount`, `topCpvCodes` (frecuencia CPV aplanada across notices,
  descendente), `typicalValueByCurrency` (mediana **nunca mezclada entre
  monedas**), `sourceStatusBreakdown` (conteo crudo, sin normalizar).
- **Un notice sin `value_amount`/`value_currency` conocido se excluye del
  cálculo de mediana, nunca se cuenta como cero** — mismo criterio de
  "unknown explícito, nunca inferido" que el resto del módulo.
- **Deduplicación cross-source explícitamente fuera de alcance** — `Buyer`
  sigue siendo una fila por `OpportunitySource`, exactamente como CLA-410
  ya lo modela; este ticket no fusiona buyers del mismo ente real
  observado por fuentes distintas.
- **Hallazgo real en el test, no en el servicio:**
  `OpportunityNotice::factory()` por defecto asigna
  `opportunity_id`/`opportunity_source_id` a dos factories independientes
  entre sí, y además `opportunities_notices` tiene **dos** FKs compuestas
  de consistencia — `(opportunity_id, opportunity_source_id)` contra
  `opportunities_opportunities` **y** `(buyer_id, opportunity_source_id)`
  contra `opportunities_buyers` — así que un notice de test debe derivar
  su `opportunity_source_id` de la fuente real del propio `Buyer`
  (`$buyer->source`), no de una fuente nueva independiente, o viola la
  segunda FK aunque la primera ya esté satisfecha.
- SDD: `openspec/changes/opportunities-buyer-intelligence/`.
- Verificación: `BuyerIntelligenceTest` 7/7 (14 assertions), suite completa
  de Opportunities **443/443 (1180 assertions)** sin regresión (baseline
  436/436 tras CLA-426), `pint --test` limpio. **Cerrado como Done en
  Linear** con comentario de verificación. Sin push, sin PR, sin deploy.

## CLA-423 (OPP-106) — Competitor Intelligence v1

**Investigación real cambió el alcance frente a la lectura literal del
ticket:** "mismo ejercicio que OPP-105 usando el campo 'ganador' que
TenderNed ya trae" resultó falso en un sentido clave — **ningún conector
(TED/TenderNed/NRW/Alemania) persiste el nombre del ganador en ningún
lado**; los cuatro solo leen `award.suppliers[]` para decidir si un valor
cuenta como adjudicación real, y descartan el nombre. A diferencia de
OPP-105, que pudo apoyarse en `Buyer` (entidad ya construida y poblada
por CLA-410), Competitor Intelligence no tenía ninguna entidad ni columna
equivalente. **Bifurcación de arquitectura real, puesta al usuario antes
de implementar:** columna cruda `winner_name` vs. entidad `Competitor`
nueva espejando `Buyer` (identidad por fuente, evidencia, mismo patrón de
doble FK de consistencia que CLA-422 encontró en `buyer_id`). **El
usuario eligió la columna cruda** (2026-09-19) — coincide con el propio
alcance "básica"/"primer paso" del ticket y no compromete trabajo futuro
de Competitor Intelligence a un modelo de identidad antes de conocer sus
requisitos reales (deduplicación cross-source, consorcios), mismo
criterio que el recorte de Splink de CLA-422.

- **WU1** (`5e841c5`): `opportunities_notices` gana `winner_name`
  (`VARCHAR(255)` nullable, sin CHECK). `TenderNedRecordMapper` lo puebla
  desde el **mismo award** ya elegido para `value_amount`/
  `value_currency` (`resolveValue()` renombrado a `resolveAward()`,
  ahora devuelve los tres juntos para que nunca puedan apuntar a awards
  distintos) — primer proveedor del array `suppliers[]`; un award en
  consorcio con varios proveedores solo guarda el primer nombre,
  documentado como limitación, no una lista de consorcio fabricada.
  TED/NRW/Alemania **no se tocan** — alcance explícito del ticket,
  ampliar a los otros tres conectores queda para un ticket futuro.
- **Corrección colateral real, misma unidad de trabajo:**
  `MigrationOwnershipTest` tenía hardcodeado el conteo de 16 archivos de
  migración de Opportunities; la nueva migración de WU1 lo llevó a 17 —
  mismo tipo de fix que CLA-411 ya hizo (6→7). Commit `10add21`.
- **WU2** (`3e521d2`): `CompetitorIntelligence::summarize(string
  $winnerName)` — mismas reglas de agregación que `BuyerIntelligence`
  (CLA-422): `winCount`, `topCpvCodes` (aplanado, descendente),
  `typicalValueByCurrency` (mediana, nunca mezclada entre monedas, valor
  desconocido excluido no puesto a cero). Sin `sourceStatusBreakdown`
  equivalente — un notice con `winner_name` ya está por definición
  adjudicado/completo, esa dimensión no aporta nada aquí.
- SDD: `openspec/changes/opportunities-competitor-intelligence/`.
- **Nota de proceso honesta:** el servicio `CompetitorIntelligence.php`
  se escribió mientras la corrida de confirmación RED del test todavía
  estaba en cola en background — la corrida resultante fue GREEN directo,
  sin RED independientemente observado. La lógica es una adaptación
  directa del patrón `BuyerIntelligence`, ya verificado RED/GREEN en
  CLA-422.
- Verificación: `TenderNedRecordMapperTest` 11/11 (37 assertions,
  baseline 9/9), `CompetitorIntelligenceTest` 5/5 (11 assertions), suite
  completa de Opportunities **449/449 (1196 assertions)** sin regresión
  (baseline 443/443 tras CLA-422), `pint --test` limpio. **Cerrado como
  Done en Linear** con comentario de verificación.

## CLA-565 (OPP-103a) — Parser de eForms XML de TED

Primer corte de CLA-421 (Document Intelligence), acotado a TED y
deliberadamente **sin infraestructura nueva**: PHP puro, determinista,
cero LLM, cero Docling, cero base vectorial.

**El análisis previo invalidó la premisa central de CLA-421.** Verificado
en vivo el 2026-09-19:

- **La API de TED ya expone `links.xml`** — el eForms completo del
  anuncio — y la mayoría de campos que CLA-421 quería extraer con un LLM
  de un PDF de 300 páginas son **elementos estructurados** ahí dentro.
  `TedNoticeMapper` solo leía `links.htmlDirect` (la página HTML).
- **Escala real:** 174 anuncios de licitación en 2025 para BE/NL/DE con
  los CPV específicos de iluminación. La recuperación de CLA-421 es
  **intra-documento**, no sobre corpus, así que una base vectorial
  persistente (CLA-424, Meilisearch vs Qdrant) no aplica a este caso.
- **El techo F1 ≈0.64 de ContractEval** aplica a extraer cláusulas de
  texto libre con un LLM. Parsing no tiene ese techo, así que la
  consecuencia correcta es **maximizar la fracción de campos que nunca
  tocan un LLM**, no aceptar 0.64 en todo.

**Tres trampas reales encontradas en las fixtures, cada una con su
invariante en el parser:**

1. **Los conteos no son paralelos.** 5863-2025 trae 23 códigos de
   requisito y **una sola** descripción; 16021-2025 trae códigos y
   **ninguna**. Leer dos listas planas y emparejarlas por índice
   fabricaría emparejamientos inexistentes. El parser itera cada
   `cac:SpecificTendererRequirement` y lee los hijos de ese elemento.
   Misma familia de bug que el colapso de `iterator_to_array()` que
   CLA-441 ya sufrió en NRW.
2. **Una referencia de documento puede no tener URI.** 15802-2025 y
   27268-2025 traen un `CallForTendersDocumentReference` con
   `DocumentType` pero sin `cbc:URI`. Se conserva con `uri: null`; nunca
   se sintetiza una URL.
3. **La ausencia es tri-estado, nunca `false`.** 5863-2025 no trae
   `RequiredFinancialGuarantee` en absoluto — eso es "no declarado", que
   no es el `false` explícito de 15802/27268 ni el `true` de 16021.
   Columna **nullable**.

**Cuarto hallazgo, ya durante la implementación:** el peso de un criterio
de adjudicación **no significa nada sin su código de parámetro**. En las
fixtures reales aparecen los tres: `"1"` con `ord-imp` (orden de
importancia, o sea un rango), `"100"` con `poi-exa` (puntos exactos) y
`"100.00"` con `per-exa` (porcentaje). Guardar el número suelto sugeriría
"1%" donde significa "prioridad 1", así que `weight_value` y `weight_code`
viajan siempre juntos.

- **WU1** (`e1ddf93`): `opportunities_notice_terms`, append-only. Tabla
  aparte y no columnas en `opportunities_notices` **por el invariante
  existente, no por estilo**: esa tabla es append-only y esto es una
  segunda pasada con su propia llamada HTTP, así que no puede escribir
  sobre la fila del notice. Índice único nombrado explícitamente (el
  autogenerado pasaba de 64 caracteres, trampa ya vista en CLA-410/419).
- **WU2** (`a3ad343`): `TedEformsClient` (mismo backoff acotado que
  `TedClient`) + `TedEformsTermsParser`.
- **WU3** (`f6cae39`): `ParseTedNoticeTermsJob`, **no registrado en el
  scheduler, no despachado automáticamente**. Guarda por namespace: un
  notice de TenderNed/NRW/Alemania lleva un id externo que no es un
  número de publicación de TED, así que se salta en vez de pedir una URL
  que no resuelve.
- Fixtures: 5 anuncios reales de 2025 sin modificar
  (`Modules/Opportunities/tests/Fixtures/ted-eforms/`), elegidos por
  **diversidad deliberada**: garantía ausente (5863), puntero del
  comprador "Zie selectieleidraad in bijlage." (15074), 3 lotes + doc sin
  URI (15802), cero criterios de adjudicación + bilingüe NLD/FRA (16021),
  23 requisitos todos descritos (27268).
- **Granularidad de lote aplanada, a propósito y de forma auditable:**
  criterios, garantías y documentos viven bajo
  `cac:ProcurementProjectLot` y se repiten por lote. `OpportunityLot`
  existe desde CLA-410 pero nunca se ha poblado (diferido por
  CLA-412/413). Se guardan valores **distintos** a nivel de anuncio con
  `lot_count` persistido: dos lotes idénticos colapsan a uno, dos lotes
  que difieren de verdad producen dos entradas, así que nunca se pierde
  una diferencia real — solo la atribución de *qué lote*, y eso queda
  documentado como limitación conocida.
- **Lo que este ticket hace medible:** cuántos anuncios traen el dato
  completo frente a un puntero al pliego. Ese número es exactamente el
  que dimensiona si el pipeline completo de Document Intelligence
  (Docling, embeddings, reranker) merece la pena — en vez de decidirlo a
  ciegas.
- **Riesgo real que queda fuera, ya verificado:** bajar el pliego en sí.
  La URL BT-15 de BE devuelve el shell de una SPA Vue de BOSA (HTTP 200,
  1196 bytes, documentos cargados por JS) y
  `evergabe-online.de/tenderdocuments.html` devuelve HTTP 400. En una
  muestra de 5 anuncios aparecen **4 portales distintos** (`dtvp.de`,
  `publicprocurement.be`, `vergabe.niedersachsen.de`, `vergabe24.de`):
  es un problema de integración portal por portal, con su propia
  auth/ToS. Spike aparte.
- SDD: `openspec/changes/opportunities-ted-eforms-terms/`.
- Verificación: `TedEformsTermsParserTest` 15/15,
  `TedEformsClientTest` 5/5, `ParseTedNoticeTermsJobTest` 5/5, suite
  completa de Opportunities **474/474 (1249 assertions)** sin regresión
  (baseline 449/449 tras CLA-423), `pint --test` limpio.

## CLA-566 (OPP-103b) — Spike: viabilidad de descarga de pliegos por portal

Tercer corte de CLA-421, gateado por CLA-565 (que ya produce la URL BT-15
por anuncio). Spike de solo investigación, mismo patrón que CLA-420 antes
de CLA-426: sin código, sin infraestructura, sin SDD.

**Conclusión: el problema no es "sí o no", es "portal por portal".** Un
muestreo de ~20 anuncios reales de TED (BE/NL/DE, CPV de iluminación,
deadline futuro real) reveló **~14 plataformas de e-procurement
distintas** detrás de la URL BT-15 de cada anuncio — cada notice apunta
a un vendor diferente, no hay un único "el pliego de TED".

**Trampa metodológica real encontrada a mitad del spike:** `scope=ACTIVE`
de la API de TED no garantiza que el plazo de presentación siga abierto
(devuelve anuncios de 2019 marcados "activos" en su propio sistema). Las
primeras pruebas usaron anuncios ya cerrados de la muestra de CLA-565 y
dieron 404 en la página **completa** del anuncio, no solo en
`/documents` — los portales retiran la página al cerrar el plazo.
Corregido filtrando por `deadline-receipt-tender-date-lot` futuro
explícito antes de seguir probando.

| Plataforma | Resultado |
| --- | --- |
| **RIB** (`meinauftrag.rib.de` → `my.vergabe.bayern.de`) | ✅ **Confirmado y verificado en vivo**: descarga completamente anónima, sin sesión, de un paquete real de **114 archivos** — memoria descriptiva, pliego técnico, cálculo de iluminación, esquemas eléctricos de alumbrado de túnel, planos de cableado, adendas fechadas hasta 5 días antes de la comprobación |
| BOSA (`publicprocurement.be`) | Shell de SPA Vue, API interna sin documentar |
| 3P (`cloud.3p.eu`) | ASP.NET WebForms, requiere negociación de país/sesión |
| Mercell (`s2c.mercell.com`) | SPA Angular, **login explícito requerido** |
| TenderNed directo | Server-rendered pero sin enlaces de documento visibles (SPA); API oficial suspendida (ya documentado en CLA-413) |
| subreport ELViS (GWT) | Shell opaco |
| Healy Hudson eVergabe (Hamburgo) | El deeplink resuelve a interstitial, no al doc |
| deutsche-evergabe.de | Página real sin enlaces de documento en el HTML estático |
| evergabe-online.de | **HTTP 400** |
| cosinex (`dtvp.de`, `vergabe.niedersachsen.de`) | Inconcluso — ambos test usaron anuncios ya cerrados |
| VMPSatellite fuera de NRW (`vergabe.metropoleruhr.de`) | Inconcluso — mismo problema |

**Recomendación entregada, decisión pendiente del usuario:** mismo
criterio ya aplicado a los 4 conectores de notices (TED/TenderNed/NRW/
Alemania) — una clase limpia por fuente, sin base compartida forzada por
parecido superficial, priorizada por frecuencia real observada en el
alcance CPV/geografía de Claesen. RIB ya está probado y funciona; sería
el primer candidato natural (**CLA-421c-RIB**) si se decide continuar.
No se fuerza ninguna decisión de alcance — mismo criterio que CLA-420
frente a CLA-426.

## CLA-567 (OPP-103c) — Conector de documentos RIB (manifiesto de pliegos)

Tercer corte de CLA-421, gateado por el spike CLA-566: RIB fue la **única
de ~14 plataformas muestreadas** con acceso anónimo confirmado.

**Alcance: el manifiesto, no los bytes.** Se captura *qué documentos
existen* (nombre, categoría, ruta de carpeta, URL de descarga), no se
descarga ningún fichero. La cadena de valor es `URL BT-15 (CLA-565) →
manifiesto (este ticket) → texto del documento (requiere Docling,
decisión diferida) → extracción (ya existe, CLA-417 WU2)`: bajar ~114
ficheros de varios MB por licitación **no tiene consumidor** hasta que se
decida la conversión a texto, y compromete almacenamiento para nada. El
manifiesto ya vale por sí solo — permite ver que una licitación trae un
`Beleuchtungsberechnung` o un `Lastenheft` sin transferir un byte.

**Estructura real verificada** (anuncio `533553-2026`, túnel, deadline
2026-10-22, genuinamente abierto): los documentos van en **JSON embebido**
dentro de `getAllDocuments()`. **Cada fichero es un nodo autocontenido**
con su nombre y su URL juntos — a diferencia del XML de CLA-565, aquí no
existe siquiera la tentación de emparejar listas planas por índice. Los
nodos forman un **árbol** (carpetas con `rows` hijas), recorrido de forma
recursiva conservando la ruta: **114 ficheros en 4 categorías**, con
anidamiento hasta `Award documents Part 2/Planungsunterlagen` (73
ficheros), incluidos 12 planos específicos de iluminación.

**Tres invariantes, cada una forzada por una observación real:**

1. Nombre y URL salen **del mismo nodo**, nunca emparejados por posición.
2. Una página que no renderiza ningún bloque de documentos es
   `NoLongerPublic` — estado real que RIB sirve con **HTTP 200** cuando
   acaba el periodo de publicación. Se detecta **estructuralmente**, nunca
   por coincidencia de texto: la misma página se sirve en varios idiomas.
3. Las URLs de descarga se leen **literales**, nunca se construyen, así
   que un portal RIB con otro host funciona sin tocar nada.

**Detalle de implementación que evita un fallo silencioso:** las
categorías se delimitan con un **escáner de profundidad de corchetes que
respeta el entrecomillado JSON**, no con un regex no-voraz — un `];`
dentro del nombre de un fichero habría truncado una categoría entera sin
avisar. Cubierto por un test dedicado.

**Hallazgo del propio test:** se asertó que toda URL de documento fuese
`https://`, y eso destapó que uno de los 115 "documentos" era
`http://meinauftrag.rib.de/hilfe/mit_avasign.html` — la página de ayuda de
RIB sobre su herramienta de firma, y la **única** URL del manifiesto que no
es una descarga. Se **eliminó la categoría `documentsOfferInformation` y se
mantuvo el assert estricto**, en vez de relajar el assert para que pasara.
De ahí que el conteo final sea 114 y no 115.

- **WU1** (`b040df7`): `opportunities_document_manifests` append-only.
  FK e índice único nombrados a mano — el nombre autogenerado de la FK
  habría dado **69 caracteres**, por encima del límite de 64 de MySQL
  (misma trampa que CLA-410/419/565). CHECK que solo restringe la
  dirección siempre cierta: un anuncio retirado no puede traer documentos,
  uno disponible sí puede traer cero.
- **WU2** (`6a5a54f`): `RibTenderClient` + `RibDocumentManifestParser`.
- **WU3** (`d973adf`): `FetchRibDocumentManifestJob`, **no registrado en el
  scheduler, no despachado automáticamente**. Guarda por la URL del
  documento, no por la fuente del notice: un anuncio puede venir de TED y
  tener sus documentos en cualquiera de los ~14 portales de CLA-566.
- SDD: `openspec/changes/opportunities-rib-document-manifest/`.
- Verificación: `RibDocumentManifestParserTest` 10/10,
  `RibTenderClientTest` 5/5, `FetchRibDocumentManifestJobTest` 7/7, suite
  completa de Opportunities **496/496 (1753 assertions)** sin regresión
  (baseline 474/474 tras CLA-565), `pint --test` limpio.

## CLA-568 (OPP-103d) — Conector de documentos cosinex (familia VMP alemana)

Segundo conector de documentos, tras RIB. **Elegido por medición, no por
intuición.**

### Censo de portales: 100 anuncios abiertos en alcance real

Contando el host de la URL BT-15 sobre 100 anuncios genuinamente abiertos
(CPV de iluminación, BE/NL/DE, deadline futuro):

| Portal | Anuncios | Estado |
| --- | --- | --- |
| subreport.de | 13 | SPA GWT, opaco |
| meinauftrag.rib.de | 12 | ✅ CLA-567 |
| tenderned.nl | 9 | SPA; API oficial suspendida |
| deutsche-evergabe.de (+bieterzugang) | 9 | sin enlaces en HTML estático |
| publicprocurement.be | 7 | SPA Vue de BOSA |
| dtvp.de | 7 | ✅ **este ticket** |
| evergabe-online.de | 6 | HTTP 400 |
| s2c.mercell.com | 5 | **muro de login — excluido a propósito** |
| vergabe24.de / aumass | 4 / 4 | sin probar |
| brandenburg, niedersachsen, landbw, westfalen, sachsen, bremen, charite, vmstart… | 1–3 c/u | ✅ **este ticket** |

**La familia cosinex sumada son 13 de los 100** — empatada con subreport
como el grupo mayor, por delante de RIB, y cubierta por **una sola
implementación** sobre ~10 portales regionales.

### Corrección de dos errores propios

CLA-566 dio cosinex por "inconcluso" por fallos míos, no del portal:

1. Se probó con anuncios **ya cerrados**.
2. Se resolvió el enlace relativo contra la URL **previa a la
   redirección**.

Con anuncios abiertos y resolución correcta, los 13 dan HTTP 200 y la
descarga funciona: `GET .../de/documents/address/211_EU.pdf` → HTTP 200,
`application/pdf`, **281.434 bytes**, sin cookies ni cuenta. El tamaño
anunciado en la tabla ("281,4 KB") coincide exactamente con los bytes.

### Dos hechos del portal que rompieron intentos previos

1. **La URL BT-15 redirige** a `/Satellite/public/company/project/{id}/de/
   documents;jsessionid=…?0`, y los enlaces de fila son relativos. Se
   resuelven contra la URL **efectiva**; contra la original dan 404. Por
   eso el cliente devuelve la URL efectiva junto con el cuerpo.
2. **La página declara ISO-8859-1** en su propio `<meta>`, así que los
   bytes se le pasan a libxml intactos. Transcodificar primero y cargar
   después **duplica la codificación de cada umlaut**, porque libxml sigue
   honrando ese meta (`auszufüllende` → `auszufÃ¼llende`). Encontrado al
   correr el parser contra la fixture real; cubierto por un test.

### Diferencias con RIB

- cosinex publica una **tabla HTML** real, no JSON embebido, y da **más
  por fichero**: fecha de alta, tipo y **tamaño**. El tamaño se guarda
  **tal como lo publica el portal** (`"281,4 KB"`), sin convertir a bytes
  — convertirlo obligaría a adivinar si el portal usa 1000 o 1024.
- Un anuncio cerrado da **HTTP 404** en cosinex, frente al **HTTP 200 con
  cero documentos** de RIB. Ambos son `NoLongerPublic`; por eso el enum de
  estado se generalizó y ya no lleva el nombre de un portal.
- El `jsessionid` se **elimina** de las URLs guardadas: es estado de
  visita, y se verificó que la URL limpia descarga igual.
- La familia se reconoce por **forma de URL** (`/Satellite/notice/` y
  `/VMPSatellite/notice/`, ambas reales), no por una lista de hosts que
  envejecería con los portales regionales.

- **WU1** (`90673f7`): `RibManifestStatus` → `DocumentManifestStatus`;
  columna `portal` con backfill a `rib` antes de volverse obligatoria.
- **WU2** (`05a1d1e`): cliente + parser.
- **WU3** (`54a8da8`): job **no registrado en el scheduler ni despachado
  automáticamente**.
- Verificación: `CosinexDocumentManifestParserTest` 10/10,
  `FetchCosinexDocumentManifestJobTest` 6/6, suite completa de
  Opportunities **512/512 (1955 assertions)** sin regresión (baseline
  496/496 tras CLA-567), `pint --test` limpio.

### Lo que queda fuera y por qué

- **Mercell: excluido a propósito** por tener muro de login. Saltarse un
  control de acceso es distinto de leer datos públicos.
- subreport (GWT), BOSA (Vue), TenderNed y deutsche-evergabe requieren
  navegador headless o ingeniería inversa de una API interna — eso es una
  decisión de infraestructura aparte, del mismo tipo que Docling, y no se
  toma unilateralmente.

## CLA-569 (OPP-103e) — Conector de documentos aumass

Tercer conector de documentos, y **el último portal del censo alcanzable
sin una decisión de infraestructura**.

### Hipótesis probada y refutada

`vergabe24.de`, `evergabe.de` y `vergabe.fraunhofer.de` comparten el
formato de OID `54321-Tender-…` y parecían una familia como cosinex.
**No lo son**: cada uno lo presenta con un front-end distinto
(`europa.vergabe24.de` con token PHP, un flujo "elegir vía de entrega" en
evergabe.de, NetServer en Fraunhofer). No se cubren con una sola
implementación. Se registra aquí para que nadie repita el intento.

**Hallazgo colateral:** `bieterzugang.deutsche-evergabe.de` redirige al
mismo portal que `deutsche-evergabe.de` — son uno solo, así que ese grupo
son **10 de 100**, no 9.

### La diferencia estructural de aumass

RIB y cosinex dan un enlace por fichero. **aumass no da ninguno**: solo
existe un único paquete con todos los documentos
(`/Document/GetDocument?doctype=allfiles&aumassid=<id>`), verificado
accesible anónimamente **por HEAD, sin transferir bytes** (HTTP 200,
`Content-Disposition: … "Alle Vergabeunterlagen AV284AFA-EU.zip"`).

Consecuencia: cada fichero se guarda con **`url: null`**, porque su URL
individual no existe, y el paquete se registra **una vez** en la columna
nueva `bulk_download_url`. Repetir la URL del paquete en cada fichero
afirmaría que pidiéndola se obtiene ese fichero, cuando devuelve el
archivo entero.

A cambio aumass publica **más por fichero** que los otros dos: una
descripción legible del tipo ("PDF-Datei", "X83-Gaebdatei
Angebotsaufforderung") y, en los PDF, el **número de páginas**. Ejemplo
real del fixture: `LV 40 Elektro 260814.pdf` — presupuesto de
electricidad de **298 páginas** — publicado además en los tres formatos
GAEB `.D83`, `.P83` y `.X83`.

### Codificación: la misma regla vale para los dos portales

aumass declara `<meta charset="utf-8">` y cosinex declara ISO-8859-1.
Ambos se manejan con la misma regla: **pasarle a libxml los bytes crudos
y dejar que honre la declaración de la propia página**. Transcodificar
antes de cargar es lo que rompía los umlauts en cosinex.

### Limitación honesta, sin verificar

A diferencia de RIB (HTTP 200 sin bloques) y cosinex (HTTP 404), **no se
pudo comprobar qué devuelve aumass para una licitación retirada** — no
apareció ninguna cerrada en la muestra. El parser aplica la misma lógica
estructural que RIB (sin tabla de documentos ⇒ `NoLongerPublic`), pero
**eso queda sin confirmar contra un caso real**.

- **WU1** (`65a8a79`): columna `bulk_download_url` + portal `aumass` en
  el CHECK; `MigrationOwnershipTest` 20→21.
- **WU2** (`9839f24`): cliente + parser.
- **WU3** (`3909dca`): job **no registrado en el scheduler ni despachado
  automáticamente**.
- Verificación: `AumassDocumentManifestParserTest` 9/9,
  `FetchAumassDocumentManifestJobTest` 5/5, suite completa de
  Opportunities **526/526 (2066 assertions)** sin regresión (baseline
  512/512 tras CLA-568), `pint --test` limpio.

## Cobertura de documentos alcanzada y lo que falta

Sobre el censo de 100 anuncios abiertos en alcance real:

| Portal | Anuncios | Estado |
| --- | --- | --- |
| cosinex (~10 portales regionales) | 13 | ✅ CLA-568 |
| RIB | 12 | ✅ CLA-567 |
| aumass | 4 | ✅ CLA-569 |
| **Cubierto** | **29** | |
| subreport (GWT) | 13 | navegador headless |
| deutsche-evergabe (+bieterzugang) | 10 | navegador headless |
| TenderNed | 9 | SPA; API oficial suspendida |
| BOSA / publicprocurement.be | 7 | SPA Vue |
| **Bloqueado por decisión de infraestructura** | **39** | |
| evergabe-online.de | 6 | HTTP 400 |
| Mercell | 5 | **muro de login — excluido a propósito** |
| vergabe24 / evergabe.de / Fraunhofer | 8 | front-ends separados, un ticket cada uno |
| resto (cola larga) | ~13 | sin probar |

**29 de 100 cubiertos** con tres conectores. El siguiente salto grande
(39 anuncios) exige decidir si se adopta un navegador headless — misma
categoría de decisión que Docling, y del usuario, no mía.

## CLA-570 (OPP-014) — Primera corrida real de punta a punta (dry run)

2026-09-19, entorno dev local (`claesen_analytics_web`). Primera vez que el
módulo ingiere datos reales de TED desde CLA-410. Sin código tocado, sin
scheduler activado, sin PR, sin deploy.

**El número que reordena el roadmap:** sobre 39 anuncios reales de TED
(deadline futuro, procesados F0→F6 de punta a punta), **el 69% necesita
el pliego real** para conocer la solvencia exigida (36% sin ninguna
descripción de requisito + 33% con descripción que es solo un puntero al
pliego) y **solo el 31% viene autosuficiente en el eForms**. Esto
**prioriza CLA-421**, al contrario de lo que se había planteado como
hipótesis abierta — actualizado en su propia entrada arriba.

**Cuatro hallazgos reales, cuatro tickets, ningún fix aplicado todavía:**

- **CLA-571** (bug alto): `TedNoticeMapper::submissionDeadline()` rompe
  con fechas TED sufijadas en `Z` — 22% de pérdida silenciosa en un lote
  real de 50.
- **CLA-572** (bug medio): `NoLongerPublic` en aumass/cosinex confirmado
  ambiguo con evidencia real — una licitación abierta y genuina
  (`Neubau Feuerwehr Ahrweiler`) se reportó como retirada. Sustituye la
  limitación sin verificar que CLA-569 había dejado pendiente.
- **CLA-573** (decisión alta): `OpportunityEvaluator` nunca produce un
  tier distinto de `incomplete` sin credenciales de Gemini — **39/39
  (100%)** de las evaluaciones reales salieron `incomplete`,
  `fit_score=null`. Corrige una afirmación mía al proponer el plan ("línea
  base solo con datos estructurales" — no existe tal línea base, el gate
  es total).
- **CLA-574** (mejora media): `FetchTedNoticesJob` no filtra por fecha —
  la primera corrida ingenua trajo 50 anuncios de 2016-2017, previos al
  propio estándar eForms.

**F4 validó cruzado el diseño de CLA-568** ("reconocer por forma de URL,
no por lista de hosts"): dos hosts nunca antes vistos (`vergabe.tk.de`,
`evergabe.nrw.de`) se reconocieron y procesaron correctamente sin cambiar
una línea de código. Los 33/39 anuncios en portales no cubiertos
revelaron **11 plataformas nuevas** al ampliar la geografía más allá de
BE/NL/DE del censo original — fragmentación aún mayor a nivel UE, nota
aparte no comparable 1:1 con CLA-566.

**F6 se hizo a nivel de datos, no en navegador real:** solo existe un
usuario admin real en dev y no hay credenciales de prueba en el repo; no
se tocó esa cuenta ni se creó un usuario nuevo, por exceder el alcance
reversible acordado (tablas `opportunities_*` solamente). Se replicaron
las columnas exactas de `OpportunityResource` contra los 39 registros
reales. Hallazgo cualitativo: con `CommercialPreference` vacío y el
filtro por capacidad bloqueado (requiere IA, CLA-573), el CPV amplio deja
pasar ruido real (baterías de implante coclear, TVs, autobuses eléctricos)
mezclado con anuncios genuinamente relevantes.

Informe completo con todas las tablas de datos: comentario en CLA-570.
Los 39 anuncios, sus `NoticeTerms` y manifiestos de documentos quedan en
la base de dev como evidencia; rollback = truncar las tablas
`opportunities_*`.

## CLA-571 — Fix: `TedNoticeMapper` rompía con fechas TED sufijadas en `Z`

Encontrado en CLA-570 (dry run F1): TED devuelve a veces
`deadline-receipt-tender-date-lot` **y** `deadline-receipt-tender-time-lot`
ya sufijados en `Z` (UTC) — ej. `"2029-01-23Z"` + `"11:00:00Z"`. La
concatenación previa `"{$date}T{$time}"` producía
`"2029-01-23ZT11:00:00Z"`, inválido — `CarbonImmutable::parse()` lanzaba
excepción. Capturado por el try/catch por notice de
`FetchTedNoticesJob`, así que no rompía el job entero, pero descartaba el
anuncio en silencio: **22% de pérdida en un lote real de 50**.

**Fix:** quitar el marcador de zona horaria propio de la fecha (`Z` o
`+HH:MM`) antes de concatenar, dejando el de la hora como autoritativo —
siempre está presente (real o por defecto vía el `offsetOf()` ya
existente, calculado sobre esa misma fecha) y es el más específico de
los dos. El caso que ya funcionaba (fecha y hora con el mismo offset
`+HH:MM`) sigue funcionando, ahora vía un string ISO-8601 válido en vez
de depender de la tolerancia no documentada de Carbon ante un offset
redundante.

**Verificación doble:** `TedNoticeMapperTest` 13/13, con un test nuevo
sobre un registro real de TED recién descargado (`16780-2024`, el mismo
deadline sufijado en `Z` verificado en vivo). Y **contra la API real**:
se repitió exactamente el mismo lote de 50 anuncios que había fallado
11/50 en CLA-570 — con el fix, **50/50 mapeados, 0 fallos**. Suite
completa de Opportunities **527/527 (2067 assertions)** sin regresión
(baseline 526/526 tras CLA-570), `pint --test` limpio.

## CLA-572 — Fix: `NoLongerPublic` en aumass era una inferencia falsa

Encontrado en CLA-570 (dry run F4): `AumassDocumentManifestParser`
inferí a `NoLongerPublic` cuando no encontraba la tabla de documentos,
por analogía con RIB. **La investigación demostró que esa analogía era
incorrecta.**

**Evidencia real, tres casos comparados:** dos licitaciones aumass
genuinamente cerradas (deadline años en el pasado) y una confirmada
**abierta** (TED `812849-2025`, deadline futuro) — **las tres renderizan
exactamente la misma página**: ~189KB, sin tabla `Dateiname`, sin enlace
`GetDocument`, mismo texto genérico de todo el sitio. La ausencia de la
tabla **no correlaciona en absoluto** con el estado abierto/cerrado en
este portal.

**Lo que sí distingue de forma fiable:** pedir un ID de licitación
deliberadamente inválido devuelve HTTP 200 pero con un `<title>`
distinto y específico: `"Die Veröffentlichung wurde nicht gefunden."`
— a diferencia de **todo** caso con ID válido (abierta, cerrada, o con
documentos), cuyo `<title>` siempre lleva el nombre real de la
licitación.

**Fix:** nuevo `DocumentManifestStatus::DocumentsUnavailable` — una
licitación real y válida cuya página no mostró tabla de documentos, sin
ninguna evidencia sobre si está abierta o cerrada. El parser ahora
compara el `<title>` real contra el marcador verificado de "no
encontrado" antes de decidir `NoLongerPublic`; cualquier otro título con
tabla ausente usa el nuevo estado. **RIB y cosinex no se tocan** — sus
propias inferencias (página distinta de "no encontrado" en RIB, HTTP 404
real en cosinex) siguen siendo fiables e independientemente verificadas.

**El test anterior usaba un HTML fabricado** (`<html><body><p>nothing`)
en vez de una página real observada — exactamente lo que dejó pasar la
suposición equivocada en CLA-569. Sustituido por tres fixtures reales:
una licitación genuinamente cerrada, una genuinamente abierta, y un ID
genuinamente inexistente.

La migración amplía ambos CHECK de `opportunities_document_manifests`:
la lista de estados permitidos, y la restricción de cero documentos
(ahora `status = 'available' OR document_count = 0`, cubre los dos
estados no-disponibles en vez de nombrar solo `NoLongerPublic`).

Verificación: `AumassDocumentManifestParserTest` 11/11,
`FetchAumassDocumentManifestJobTest` 7/7, suite completa de
Opportunities **530/530 (2077 assertions)** sin regresión (baseline
527/527 tras CLA-571), `pint --test` limpio.

## CLA-574 — Fix: `FetchTedNoticesJob` filtraba por `scope=ACTIVE` pero no por deadline

Encontrado en CLA-570 (dry run F1): una corrida ingenua sin filtro de
fecha trajo 50 anuncios publicados entre 2016-2017 — casi diez años,
previos al propio estándar eForms (oct-2023). `scope=ACTIVE` es el
estado de publicación interno de TED, no "con deadline abierto".

**No era una decisión de ventana de negocio pendiente, como sugería el
ticket** — el filtro correcto es una regla de corrección dura: una
licitación con deadline ya vencido nunca es una oportunidad real de
oferta, sin importar qué ventana de recencia se elija después. La
sintaxis exacta se verificó empíricamente contra la API real de TED
(no estaba documentada de forma legible en `docs.ted.europa.eu`): una
fecha ISO sola es rechazada (`QUERY_INVALID_FIELD_FORMAT`) con el
patrón exigido `YYYYMMDD|today([+-]N)`. Se usa `today()`, resuelta en
servidor — no hace falta calcular la fecha en PHP.

**Fix:** `FetchTedNoticesJob` ahora concatena
`TedCpvScope::expertQuery()` con `AND deadline-receipt-tender-date-lot>=today()`.
`TedCpvScope` se deja intacto (sigue siendo solo-CPV, sin conocimiento
de fechas); el AND vive en el job, que es quien ya combinaba ambos
conceptos.

La ventana de recencia *adicional* (¿limitar también por fecha de
publicación reciente, más allá de "deadline futuro"?) queda como
posible afinación de negocio futura, no bloqueante — el job ya nunca
trae ruido histórico sin sentido operacional.

Verificación: `FetchTedNoticesJobTest` (nuevo test que confirma el
filtro llega en la query enviada) + `TedClientTest` 12/12 en verde,
sintaxis confirmada contra la API real de TED con `curl` antes de
escribir el test (mismo criterio de verificar con datos reales antes
de codear).

## CLA-575 — Investigado, sin fix: cosinex `/overview` es una pared de autenticación, no un enlace pendiente

Separado de CLA-572 al cerrarlo (mismo síntoma superficial —
`document_count=0`— pero causa distinta: cosinex nunca mal-etiquetó
como `NoLongerPublic`, el manifiesto ya era honesto).

Reconstruida la cadena real de la URL BT-15 del anuncio TED
`361625-2025` (del XML eForms real): redirige
`.../notice/{id}/documents` → `.../de/documents` → **`.../de/overview`**.
La página final sí tiene una pestaña real "Vergabeunterlagen"
(documentos) en su navegación, pero con el aviso *"Um Zugriff auf
dieses Modul zu erhalten müssen Sie am Vergabeverfahren teilnehmen"* —
hace falta confirmar participación en el procedimiento para acceder.
No existe ningún `<a href>` público hacia esa pestaña.

**Verificación cruzada:** el fixture real que sí funciona
(`tender-with-documents.html`) nunca pasa por `/overview` — su
redirección va directa a `/de/documents`. Confirma que el patrón
`/overview` no es un enlace que falte seguir: es el portal exigiendo
registro para esta licitación en particular (un acuerdo marco atípico,
`Abgabefrist 31.12.2099`).

**No se implementa fix.** Requeriría simular el flujo de login/
participación en un portal de terceros — fuera del alcance de un
parser de solo lectura, con las mismas dudas de ToS de scraping
autenticado ya documentadas en CLA-442/428. `Available/document_count=0`
es la respuesta honesta y completa sin autenticación. Cerrado en
Linear como investigado, sin código.

## CLA-573 — Decisión: mantener el gate Cero Complacencia en el scoring

Encontrado en CLA-570 (dry run F5): `OpportunityEvaluator::resolveTier()`
nunca produce un tier distinto de `Incomplete` sin que la extracción de
Gemini haya tenido éxito — verificado 39/39 (100%) en el dry run real.
No era un bug: se registró como punto de decisión explícito, con dos
caminos (mantener el gate total vs. relajarlo a un tier intermedio
"solo estructural").

**Decisión del usuario (2026-09-20): mantener el diseño actual.**
`OpportunityEvaluator::resolveTier()` no se toca. Consecuencia
aceptada: el pipeline de scoring sigue sin ser demostrable en este
entorno de dev hasta que existan credenciales reales de Gemini.

**Bloqueante real para que funcione, verificado:**
`GoogleServiceAccountAuthService::getAccessToken()` (compartido con
`Modules/Intelligence`) exige un archivo de service account de Google
Cloud en `GEMINI_SERVICE_ACCOUNT_PATH`
(`storage/app/private/credentials/gemini-service-account.json`,
proyecto `gen-lang-client-0849598291`, scope Vertex AI/`cloud-platform`).
**No existe en este entorno** (confirmado con `ls`, host y contenedor
sail). Obtenerlo es una acción operativa en Google Cloud Console (IAM),
no algo generable desde aquí — misma categoría que el search profile de
BOSA en CLA-414.

**Resuelto el 2026-09-21 sin emitir clave nueva:** la clave de CLA-407
sí existía en dev, en el checkout principal (`claesen_api_web_oficial`).
Este repo es un git *worktree* y `storage/app/private/` es gitignored —
los archivos ignorados no se comparten entre worktrees, por eso aquí
"faltaba". Copiada al mismo path (600, sigue gitignored). Verificado con
llamadas reales: token OAuth OK y `GeminiStructuredClient::generate()`
con schema → `succeeded`. El gate ya es ejercitable en dev. Regla para
futuros worktrees: mirar el checkout principal antes de concluir que
una credencial no existe.

## CLA-576 — Vertex AI a región UE (`europe-west1`), sin fallbacks a `us-central1`

Detectado al desbloquear Gemini: el borrador de cumplimiento (CLA-442)
afirma que Vertex se eligió por residencia UE ("Europe West"), pero el
`.env` y **7 call sites** (`GeminiService`, `GeminiStructuredClient`,
`TechnicianAnalysisService`, `AuditProjectService`,
`GenerateBudgetSimulationJob`, `MaterialIntelligenceService`,
`BudgetAssistantService`) apuntaban a `us-central1` — cada uno con su
propio fallback hardcodeado, de modo que un `.env` sin la variable
habría enviado datos a EE. UU. en silencio.

**Verificación previa real** (service account de CLA-407):
`gemini-2.5-flash` responde `200` desde `europe-west1`, `-west3`,
`-west4` y `-west9` sin habilitar nada más. Elegido **`europe-west1`**
(St. Ghislain, Bélgica): UE y además en el propio país.

**Fix:** el único default vive en `config/services.php`
(`services.gemini.url`); los 7 call sites leen solo
`config('services.gemini.url')`; `.env` de dev cambiado; `.env.example`
documenta `GEMINI_API_URL`/`GEMINI_SERVICE_ACCOUNT_PATH`; nueva regla 12
en `CLAUDE.md`. `Modules/Intelligence/tests/Feature/GeminiEuResidencyTest`
(3 tests, RED→GREEN) fija la región configurada, el default de config,
y escanea `app/`/`config/`/`Modules/` fallando ante cualquier
`*-aiplatform.googleapis.com` que no sea `europe-*`.

**Verificación real:** `GeminiStructuredClient::generate()` contra
`europe-west1` → `succeeded`, `gemini-2.5-flash`, payload conforme al
schema. Tests: Intelligence + Performance + extracción/evaluación de
Opportunities 222/222, y **suite completa de Modules 1858/1858 (6352
assertions, 2 skipped preexistentes)** sin regresión. Durante esa
corrida se comprobó que no hubo ninguna conexión saliente a `:443`
desde el contenedor — los mocks siguen interceptando todo, la clave
recién copiada no provoca llamadas reales en tests. Pint: solo deuda de
estilo preexistente en los 6 servicios y `services.php:93`, no tocada
(regla del proyecto).

**Pendiente, fuera de este ticket:** (1) **producción** — `shared/.env`
en prod-priv-01 sigue en `us-central1`; cambiar `GEMINI_API_URL` y correr
`reload-config.sh` (operación remota, requiere autorización explícita);
(2) `ClaudeVisionService` usa la API directa de Anthropic, sin
residencia UE — **decisión tomada el mismo día: no usar Claude por API
directa** (CLA-577: migrar a Claude vía Vertex AI en región UE o
desactivar; elegir es decisión de producto FieldOps); (3)
`GeminiImageGenerationService` (rama FieldOps) deberá perder su propio
fallback al integrarse — el guard test lo detectará.

## CLA-582 (OPP-015) — Primera evaluación real con Gemini

2026-09-22, dev local. Primera vez que el módulo produce un tier
distinto de `incomplete`. Mismas 39 oportunidades que CLA-570;
evaluaciones append-only, el baseline se conserva (39 viejas + 39
nuevas). Sin código tocado.

| | CLA-570 (sin Gemini) | CLA-582 |
|---|---|---|
| Tiers | `incomplete` 39/39 | `needs_review` 39/39 |
| `ai_status` | no `succeeded` | `succeeded` 39/39 |
| `fit_score` | `null` 39/39 | presente 39/39 (0,00 – 89,29; mediana 28,57) |
| `evidence_coverage` | — | 0,70 – 1,00 |

~4,2 s por oportunidad, 0 fallos. **El gate de Cero Complacencia
(CLA-573) funciona como se decidió**: con credenciales deja de bloquear.

**`Scored` es inalcanzable hoy, y no por la cobertura.** `resolveTier()`
exige cobertura suficiente **y** cero flags no-`context_only`. Medido:
cobertura por debajo del umbral real (0,5) en **0/39**; flags
no-contextuales en **39/39**. Las 39 son `needs_review` únicamente por
flags, dominados por ausencia de datos económicos: `value_unknown` 23,
`cost_assessment_required` 12, `deadline_passed` 7, `foreign_currency`
3, `unrecognized_requirement` 2, `short_preparation` 2, `economic_risk`
1. El eje `economic_attractiveness` vuelve `known:false, points:null` y
`profitability_status` es `unknown_needs_review` en 38/39. Llegar a
`Scored` exige un *cost assessment* o un valor publicado — no un modelo
mejor ni un prompt mejor.

**Falso positivo propio, registrado a propósito:** el
`parameters_snapshot` de cada evaluación (`{"min_evidence_coverage": 6,
"min_margin": 1, …}`) coincide exactamente con el mapa de placeholders
de `HardFilterTest.php` y, comparado contra una cobertura de 0,70,
parece un gate imposible por desajuste de unidades. **No lo es:**
`ScoringParameters::snapshot()` guarda `->id` — son IDs de fila, no
valores (los reales: `min_evidence_coverage` 0,5, `min_margin` 10.000
EUR, `min_preparation_days` 14). Verificado en código antes de
afirmarlo. Un snapshot de auditoría con IDs se lee igual que uno de
valores: conviene recordarlo.

**Hallazgo derivado → CLA-583:** `excluded_country` devuelve `unknown`
en 39/39 porque TED entrega ISO alpha-3 (medido: 100/100 de los
anuncios reales) y `CommercialPreference` solo admite alpha-2. La regla
está bien escrita (marca `unknown` con evidencia, no `pass`), pero el
filtro de país de la UI de CLA-415 es inoperante sobre TED.

## CLA-583 — Normalización de país a alpha-2 en la ingesta

Encontrado en CLA-582: `ExcludedCountryRule` compara contra
`CommercialPreference`, que un CHECK de base de datos restringe a ISO
alpha-2, pero TED entrega alpha-3 — medido 100/100 sobre los anuncios
reales. El filtro de país de la UI de CLA-415 no podía coincidir con
nada.

**Esto no contradice la decisión de CLA-540, la cumple.** Aquel diseño
guardaba el formato de cada fuente a propósito y decía: *"un ticket
futuro normaliza cuando se sepa que importa para una regla real de país
excluido"*. CLA-582 aportó esa evidencia.

**Decisión del usuario: normalizar en la ingesta (opción 1).** Alpha-2
es el formato canónico del modelo de datos; las reglas de scoring ya no
tienen que convertir nada.

`Modules/Opportunities/Support/CountryCode::toAlpha2()` es el único
punto de conversión, y los cuatro conectores pasan por él:

| Conector | Formato que publica |
|---|---|
| TED | alpha-3 (`DEU`, `FRA`) |
| öffentlichevergabe.de (Germany) | alpha-3 (`DEU`) |
| TenderNed | alpha-2 (`NL`) — pasa sin cambios |
| NRW | **ambos**: `NOTICE_NAT` alpha-2, UBL `IdentificationCode` alpha-3 |

Un código no mapeable se devuelve en mayúsculas pero sin tocar, **no se
anula ni se adivina**: degrada exactamente al comportamiento anterior
(la regla informa `unknown` con evidencia) en vez de fabricar un país o
descartar uno real en silencio. La tabla cubre Europa (UE, EFTA, Reino
Unido, Balcanes, vecinos del este y micro-estados), el universo
realista de los conectores existentes.

**No hay backfill: `OpportunityNotice` es append-only**
(`GuardsAppendOnlyRecords`, `UPDATED_AT = null`). Los 100 anuncios ya
ingeridos conservan su alpha-3 y seguirán resolviendo `unknown` en el
filtro de país; la normalización aplica a partir de la siguiente
ingesta. Deshabilitar el guard para reescribirlos sería peor que el
problema que arregla.

La columna `country_code` sigue siendo `CHAR(3)` con CHECK de forma
`{2,3}`: estrecharla a `{2}` rompería contra esas filas históricas
inmutables.

Verificación: `CountryCodeTest` (23 tests, incluye los 19 códigos
alpha-3 realmente observados en los 100 anuncios y los 27 estados
miembros de la UE) + mappers/filtros 79/79. Dos aserciones que
codificaban el contrato viejo (`DEU`, `GBR`) se actualizaron a `DE`/`GB`
— cambio de expectativa deliberado, no regresión. Se añadió además una
aserción de forma (`^[A-Z]{2}$`, la misma regex del CHECK) porque el
bug original no era un valor equivocado sino una forma incompatible.

## CLA-585 (OPP-016) — El eje económico ya tiene forma de alimentarse

CLA-582 midió que ninguna oportunidad puede salir de `needs_review` y que
la causa dominante no es la IA sino la falta de datos económicos.
Investigándolo apareció el hecho concreto: **`CostAssessment` estaba
implementado entero del lado de lectura y no tenía lado de escritura**.
El modelo existe, es append-only, valida líneas y su docblock lo define
como *"human-authored cost evidence"*; `EvaluationInput` y
`EconomicAttractivenessScorer` lo consumen — pero **nada lo creaba**.
Solo se podía crear uno desde `tinker` o un test.

**Decisiones del usuario:** relation manager dentro de
`OpportunityResource` (el histórico append-only queda en contexto) y
acceso para **`super_admin` y `admin`**, los mismos roles del recurso que
lo contiene.

`CostAssessmentsRelationManager` es la **primera superficie de escritura**
del módulo en Filament. Detalles que no son obvios:

- **`isReadOnly()` devuelto a `false` explícitamente.** `OpportunityResource`
  es List + View, sin página Edit, y Filament V5 hace read-only a los
  relation managers en una página View. Se opta por salir de ese default
  aquí en vez de añadir una página Edit, que expondría también a edición
  el histórico append-only de feedback/pursuit/outcomes.
- **`canCreate()` explícito aunque hoy no sea determinante.** Verificado:
  sin política registrada para `CostAssessment`, Filament ya permite la
  acción a quien pueda ver la relación, y quien restringe de verdad es
  `canViewForRecord()`. Se deja declarado porque es una frontera de
  escritura sobre cifras que alimentan un margen Bid/No-Bid: si un día
  cambiara ese default permisivo de Filament, los roles con permiso deben
  estar escritos aquí, no heredados en silencio.
- **La divisa está fijada a EUR y deshabilitada.** El scorer descarta el
  assessment completo si alguna línea difiere de la divisa de
  `min_margin`, así que ofrecer un desplegable solo permitiría construir
  assessments inservibles.
- **El formulario pre-siembra las cuatro categorías requeridas**
  (`execution`, `transport`, `lodging`, `per_diem`): si falta una, el eje
  entero queda `known: false`.
- **`cleanLines()` elimina los campos ocultos antes de guardar.** El
  modelo prohíbe `amount`/`currency` en una línea `not_applicable`, y el
  formulario mantiene los campos ocultos en el payload — sin esa limpieza,
  cualquier assessment mixto sería rechazado por el modelo.

**Alcance real, declarado sin inflar:** sobre las 39 evaluaciones de
CLA-582 los flags bloqueantes fueron `value_unknown` 23 y
`cost_assessment_required` 12. Esta UI desbloquea como mucho esos ~12 —
en los otros 23 es TED quien no publica el valor del contrato, y eso no
lo arregla un formulario.

Verificación: `CostAssessmentsRelationManagerTest` 6 tests, incluido el
de **costura** que corre el evaluador antes y después de crear el
assessment por el formulario y comprueba que el flag
`cost_assessment_required` desaparece — es decir, que lo creado por la UI
satisface al scorer, no solo que persiste. Hasta este ticket **ningún
test había llevado al evaluador a un resultado económico partiendo de la
UI**; `QualifiedPipelineDigestTest` inserta filas `Scored` a mano.

## CLA-591 (OPP-017) — Medición: el solape real entre TED y el negocio de Claesen

Ticket de **medición, sin código**, ejecutado el 2026-09-23 y **cerrado en
Linear sin dejar entrada en este repo** — se registra aquí junto con CLA-605,
que es el ticket que lo arrastra a la memoria. Antes de comprometer
infraestructura (navegador headless y/o Docling) para leer pliegos había que
responder una pregunta de negocio: **¿cuántas de las licitaciones que Claesen
gana de verdad habrían aparecido en TED?**

**Cómo se obtuvo.** Autorizado poblar el mirror en dev. Driver
`sqlsrv`/`pdo_sqlsrv` presentes y `192.168.254.102:1433` alcanzable.
`intelligence:sync-mirror --relations` → 3.286 clientes. `syncProjects` es
privado, así que se invocó por **reflexión** con `fullHistory=true` en vez de
lanzar `syncAll`, que además arrastra labor, materiales, invoices, costes y
workdocs contra el ERP de producción y toca la tabla de labor bloqueada en
horario productivo: **1.585 proyectos en 37 s, solo lectura sobre el ERP**.

**Mejora sobre el plan original:** `project.type` ya mapea a categorías reales
(`Sportverlichting`, `Openbare Verlichting`, `Industrie`, `Masten`,
`Algemeen`) — filtro mucho más fiable que la heurística por nombre de cliente
que proponía el ticket.

**Paso 1 — distribución (Sport + Openbare Verlichting, `date_start >= 2023-01-01`, n=134):**

| Banda | Proyectos | % | Media |
|---|---|---|---|
| < 221 k€ | 126 | 94,0 % | 36.847 € |
| 221 k – 1 M€ | 7 | 5,2 % | 386.381 € |
| 1 M – 5,5 M€ | 1 | 0,7 % | 1.483.281 € |
| >= 5,5 M€ | 0 | 0 % | — |

El usuario confirmó que **aplican ambos umbrales** (obras y
suministros/servicios), así que la respuesta es un rango: **0 de 134** si el
contrato es de obras (~5,538 M€); **8 de 134 ≈ 6 %** si es de
suministros/servicios (~221 k€). **El solape entre TED y el trabajo real de
Claesen está entre el 0 % y el 6 %** — no hizo falta el Paso 2, no hay masa
que cruzar.

**Lo que importa más que el umbral: quiénes son los clientes.** Solo 81
clientes distintos en estas categorías desde 2023. Principales: Brussels
Airport Company (27, entidad sector utilities), Fluvius (4, operador de red),
Infrabel (3, infraestructura ferroviaria), clubes deportivos privados vzw
(Oud-Heverlee Leuven, KVC Westerlo, K. Patro Eisden), **contratistas donde
Claesen es subcontratista** (Balteau, Derriks, Viabuild, Lesuco, Mols) y Musco
Lighting Germany. **Los ayuntamientos están prácticamente ausentes** (la
heurística de cliente público solo capturó 23 de 134).

El trabajo llega por tres vías, y **ninguna es descubrir un anuncio abierto en
TED**: clubes deportivos privados (nunca son poder adjudicador en TED),
subcontratación a contratistas generales (quien licita es el contratista
principal) y entidades de utilities (sí compran públicamente, pero bajo
sectores especiales, ~443 k€, y vía acuerdos marco).

**Consecuencia registrada:** no invertir en navegador headless ni Docling para
el canal TED. Lo que encaja con el patrón medido es **CLA-431 (Subcontract
Intelligence)**, no CLA-421.

**Acto de roadmap ejecutado el 2026-09-26:** CLA-431 pasó de `Fase 2 / Medium`
a **`Fase 1 / High`** (sigue en Backlog), y la parte de infraestructura de
CLA-421 quedó **resuelta como "no"** para el canal TED — la decisión está
comentada en el propio CLA-421. CLA-421 sigue en Backlog: cerrarlo o reducirlo
formalmente queda pendiente, y las descripciones de los milestones Fase 1/Fase 2
quedaron desalineadas (siguen nombrando "extracción estructurada de pliegos" y
"Subcontract Intelligence" respectivamente). Base ya construida para CLA-431:
`BuyerIntelligence` (CLA-422), `CompetitorIntelligence` (CLA-423) y
`opportunities_notices.winner_name` (poblado desde TenderNed); la distancia
entre eso y un "Subcontract Lead" debe medirse antes de diseñar.

**Salvedades honestas:** mide trabajo **ganado**, no **perseguido** (las
ofertas presentadas viven en `project_estimates`); `contract_price > 0` excluye
712 de 1.585 proyectos; la clasificación de tipo de cliente está hecha a ojo
sobre los 12 principales de 81; los umbrales usados son los del bienio 2024-2025
y deben confirmarse contra los vigentes (no cambian la conclusión). Los datos
reales del mirror quedan en dev como evidencia.

## CLA-605 (OPP-018) — El pipeline se ejecuta desde un comando, y TED entra en el scheduler

Hasta aquí el módulo tenía **9 jobs y 1 comando, ninguno programado**, y
**ningún orquestador**: `ParseTedNoticeTermsJob`, los tres manifiestos de
documentos y `EvaluateOpportunityJob` reciben `noticeId`/`opportunityId` y
nadie los encadena. Las corridas reales de CLA-570 y CLA-582 se hicieron a
mano, clase por clase. **No existía forma de ejecutar una ingesta con un
comando**, y por tanto no había nada que programar.

**WU1 — orquestador.** `opportunities:fetch-notices`
(`--source=ted|tenderned|germany|nrw`, `--limit=50`, `--year=`). Solo enruta:
despacha el job que ya posee cada fuente, sin duplicar lógica de conector.
`ted` es el default; `tenderned`/`germany` exigen semántica de año (default:
año actual); un `--year` malformado o una fuente desconocida devuelven
`FAILURE` sin despachar nada.

**WU2 — scheduler, allow-list de un solo evento.**
`OpportunitiesServiceProvider::registerCommandSchedules()` registra únicamente
`opportunities:fetch-notices --source=ted` diario a las 06:00 con
`withoutOverlapping()`. Mismo patrón que `SafetyServiceProvider`.

**WU3 — narrowing del arnés.** `ModuleInertnessTest` pasa de "cero comandos y
cero tasks programados" a una allow-list exacta (2 comandos, 1 evento). Cuarto
narrowing deliberado de este test, mismo precedente que CLA-412 (`Jobs/`),
CLA-418 (recursos Filament) y CLA-419 (mail + comando).

**Dos decisiones no obvias, y por qué:**

- **`dispatch_sync`, no `dispatch`.** Un run programado no puede depender de
  que haya un worker de cola vivo; una ingesta diaria que encola hacia la nada
  es peor que no tener schedule. Los jobs siguen siendo `ShouldQueue` para
  quien los despache directamente.
- **Se programa el *comando*, no la *clase de job*.** Así los tests por
  conector (`test_the_job_does_not_appear_on_the_schedule`) siguen guardando
  contra que alguien programe un job directamente y la ingesta corra dos veces.

**Fuera de alcance, a propósito:** TenderNed/Alemania programados (descargan el
dataset anual completo — 122 MB el alemán 2024 — y no existe watermark
incremental), NRW programado (`opendata` devuelve un ZIP de ~1200 XMLs, sin
filtro CPV server-side), los manifiestos de documentos (son por-notice y no
tienen orquestador), `EvaluateOpportunityJob` programado (llama a Gemini y
**producción sigue en `us-central1`** — programarlo violaría la regla 12) y el
digest semanal (`QualifiedPipelineDigest` consulta tier `Scored` y hoy nada
llega a `Scored`, CLA-582).

**Verificación:** `FetchOpportunityNoticesCommandTest` 8/8 (29 assertions),
`ModuleInertnessTest` 7/7, suite completa de Opportunities **569/569 (2202
assertions)** sin regresión (~561 antes del ticket; +8 son los nuevos),
`pint --test` limpio. Comprobado además contra la app real: `php artisan
schedule:list` muestra `0 6 * * *  php artisan opportunities:fetch-notices
--source=ted`. Commit `b138a61`. Sin push, sin PR, sin deploy.

## CLA-606 (OPP-019) — La adjudicación de TED nunca se ingiere: `winner_name` vacío

Medido antes del cambio: **100 notices, `winner_name` no nulo en 0**. La columna
existía desde CLA-423, pero el único mapper que la poblaba era
`TenderNedRecordMapper` — aquel ticket declaró TED fuera de alcance.

**La causa no era un campo que faltara, sino los avisos equivocados.**
`FetchTedNoticesJob` filtra `deadline-receipt-tender-date-lot>=today()`: solo
licitaciones **abiertas**, y una licitación abierta por definición todavía no
tiene adjudicatario. La adjudicación es otro aviso.

**WU1** (`TedNoticeMapper`): puebla `winner_name` desde `winner-name` con el
mismo helper `listMultilingual()` que ya usa `buyer-name` — la forma es idéntica
(`{"nld": ["Klaver Infratechniek B.V."]}`). Ausente → `null`, nunca fabricado.

**WU2** (`FetchTedAwardsJob`): consulta `form-type=result` (el vocabulario del
propio mapper: `competition`/`result`) dentro del `TedCpvScope`. Exige `since`
en `YYYYMMDD` y **sin default a propósito**: para una competición, la regla de
CLA-574 (un plazo pasado no se puede ofertar) es una regla dura de corrección;
para una adjudicación no existe ninguna equivalente, así que la ventana es una
decisión de negocio y la clase se niega a inventarla.

**WU3** (`opportunities:fetch-notices`): `--source=ted-awards` + `--since`
(obligatorio; ausente o malformado → `FAILURE` sin despachar nada).

**Verificado contra la API real, no solo con fixtures.** Una corrida real de 5
adjudicaciones dio **3 con ganador y 2 sin él**. Comprobado consultando esos dos
`publication-number` directamente contra TED: **el propio payload de TED omite
`winner-name`** en ambos, uno de ellos una adjudicación de **39,9 M€**. Es
decir, la cobertura de ganador **no es el 100 % de las adjudicaciones**, y eso
importa para dimensionar CLA-431. El fixture de 4 avisos traía 4/4, así que sin
la corrida real se habría concluido lo contrario.

**Limitación declarada:** `Opportunity::firstOrCreate` se llavea por
`external_process_id = publication-number`, así que **la adjudicación crea su
propia `Opportunity`, separada de la licitación original** — no hay enlace
proceso-a-proceso. Es coherente con el diseño de CLA-410, pero unir ambas sería
otro ticket.

**Verificación:** `FetchTedAwardsJobTest` 6/6, `TedNoticeMapperTest` 14/14,
`FetchOpportunityNoticesCommandTest` 12/12, `ModuleInertnessTest` 7/7, suite
completa de Opportunities **580/580 (2227 assertions)** sin regresión (569 antes
del ticket; +11 son los nuevos), `pint --test` limpio. Commit `d783e56`. Sin
push, sin PR, sin deploy.

## CLA-607 (OPP-020) — Medición: la base real de Subcontract Intelligence

Ticket de **medición, sin código**, que existe porque CLA-431 fue promovido a
Fase 1/High con una advertencia en su propio comentario: *"la distancia entre
eso y un Subcontract Lead debe medirse antes de diseñar, no asumirse"*. Mismo
patrón que CLA-566 y CLA-591.

**Método:** 250 adjudicaciones reales ingeridas
(`--source=ted-awards --since=20260101 --limit=250`). En dev quedan como
evidencia: 350 notices, 250 adjudicaciones, 219 con ganador (**87,6 %**). La
ventana es una elección de medición, no un default de código.

**Resultado: la premisa de CLA-431 no está soportada por los datos, y la
medición destapó dos defectos mayores que el propio ticket.**

### Hallazgo 1 — la ingesta no filtra por país

`buyer-country` aparece en `FIELDS` (campo *pedido*), nunca en la query, en
ninguno de los dos jobs de TED. De las 250 adjudicaciones: **63 (25,2 %) son
BE/NL/DE**; el resto son DE, PL, FR, RO, ES, GR, CZ, IT, SE, LV, CH… Los tickets
de los conectores declaran literalmente "TED (BE+NL+DE sobre umbral UE)".

### Hallazgo 2 — el filtro CPV de TED matchea el subárbol, no el código

Verificado con dos pruebas independientes contra la API real:
`classification-cpv=45311000` devuelve avisos con `45311200`, y
`classification-cpv=31000000` devuelve un aviso cuyos únicos CPV son `31643000`
(aceleradores de partículas) + `44163150` (tuberías).

Consecuencia: de las 63 adjudicaciones BE/NL/DE, **45 (71 %) no contienen ningún
código del alcance almacenado** — entraron por subárbol (`45311200`,
`45312310` pararrayos, `31712100` maquinaria microelectrónica…). Y el volumen lo
confirma (BE/NL/DE, adjudicaciones desde 2026-01-01): `45310000` (padre) matchea
**853**, `31000000` **347**, `45311000` **370** — frente a **19** del código
preciso `45316100` (alumbrado exterior) y **8** de `34928500`.

**La fuente del ruido que CLA-570 vio a ojo** (baterías de implante coclear,
TVs, autobuses eléctricos) **son los propios códigos anchos del alcance**, no el
mercado. Esto corrige parcialmente la confianza depositada en `TedCpvScope`.

### Hallazgo 3 — el Subcontract Lead no es separable por CPV

Los ganadores de los proyectos que parecían "obra mayor con paquete eléctrico"
son **electricistas, competidores directos de Claesen**:

```
418258-2026  DE  "Neubau Rathaus Erbach"                   → illerelektro GmbH
418276-2026  NL  5.000.000 EUR                              → Klaver Infratechniek B.V.
418312-2026  DE  "Neubau Rathaus Erbach"                   → Läsko Lämmle Elektro GmbH
423005-2026  DE  "Sportpark Limburg - Elektroinstallation" → Christian Lenz C.L. Elektroniks
```

Es decir: **cuando un proyecto mayor lleva paquete eléctrico/de iluminación, el
comprador lo licita como contrato propio y lo gana un electricista.** No hay un
contratista general al que aproximarse — el "lead" que CLA-431 quiere generar
**ya es un contrato que Claesen debería haber ofertado directamente**.

### Nota metodológica

La primera clasificación fue **errónea y se detectó antes de reportarla**: se usó
`str_starts_with($cpv, '45')` como "construcción", pero `45316110` (instalación
de alumbrado) **también empieza por 45** — la división 45 es "obras de
construcción" y la instalación eléctrica vive dentro. Con ese criterio el
resultado era "96 % obra", una conclusión falsa. Rehecho con familias CPV reales
antes de escribir nada.

**Ticket derivado:** **CLA-608** (bug, Urgent, Backlog) con los hallazgos 1 y 2
más las opciones de arreglo, que **requieren decisión**: la opción literal de
país hornea un mercado en la ingesta, y para el CPV hay tres caminos (filtro
client-side, estrechar el alcance, o filtrar solo en scoring) y ninguno es
gratis.

**Recomendación registrada:** no diseñar CLA-431 sobre CPV + ganador. Sin
arreglar 1 y 2, cualquier medición posterior vuelve a medir ruido.

## CLA-608 — El alcance de la ingesta de TED no era el declarado

Bug abierto por CLA-607 y resuelto **por partes**, con cinco decisiones tomadas una a una por el usuario.

### Decisiones tomadas

* **Q1 — ¿es negocio la instalación eléctrica general? → C.** Depende del
tipo: eléctrico industrial y de instalaciones deportivas sí; vivienda y
edificio administrativo no.
* **Q2 — ¿cómo se expresa "el tipo"? → D.** No se filtra en la ingesta: lo
decide una persona en el review workspace, que ya muestra título y
descripción del anuncio. El CPV no puede expresarlo — `45311000` cubre por
igual el Rathaus, el colegio, la comisaría y el parque deportivo (verificado
sobre títulos reales de 2026).

#### Corrección posterior (2026-09-26, al revisar CLA-431)

El **criterio** de la Q1 estaba mal planteado. No es el **tipo de edificio**
sino **si el objeto del contrato es iluminación**. La fuente autorizada es el
propio perfil de la empresa, que el Capability Registry (CLA-411) cita:

```
'electrical_panels_distribution' => ['Electrical panels and power distribution', 'Associated Electrical Installations']
'cabling_connections'           => ['Cabling and electrical connections',            'Associated Electrical Installations']
'lighting_control_systems'      => ['Lighting control and management systems',        'Associated Electrical Installations']
```

Claesen **es** el electricista — pero el electricista **de la iluminación**: la
sección eléctrica del perfil se llama *"Associated Electrical Installations"* y
son cuadros, cableado y control **al servicio del alumbrado**. No es el
electricista general de edificio (Starkstrom, Schwachstrom, alarmas,
pararrayos, ascensores).

| Contrato | ¿Es de Claesen? | Por qué |
|---|---|---|
| `Sportpark Limburg - Elektroinstallation / Mastleuchten` | **Sí** | eléctrico *de* iluminación |
| `Verledding openbare verlichting Utrecht` | **Sí** | iluminación pura |
| `Neubau Rathaus Erbach - Elektroinstallation` | No | electricidad completa del edificio |
| `KG440 Elektroinstallationen \| Köstlinschule` | No | ídem, escuela |
| `Starkstrom` / `Schwachstrom` / `Blitzschutz` | No | no es alumbrado |

Mismo CPV, misma categoría de edificio, negocio distinto. **La conclusión de la
Q1 (A) se mantiene; el razonamiento cambia** — y eso importa porque el
razonamiento es lo que decide qué es programable.

**Medido el 2026-09-26:** de los avisos de `45311000` y `45310000` en mercado,
**solo el 4–6 % mencionan iluminación en el objeto**; el 94–96 % restante es
electricidad general de edificio. Es decir: la señal es **nítida** (no el juicio
borroso "industria vs administrativo" con el que se planteó la Q2), y por tanto
**sí sería implementable** como puerta por palabra — pero el usuario **mantuvo D
sabiendo el número**: ~95 % del volumen eléctrico pasa por revisión y se
descarta a mano. La regla queda con la justificación corregida en
`docs/ai/module-contracts.md`.

### Mitad CPV — implementada (`b37c5db`)

**`31000000` fuera, `31500000` dentro.** No era un descuido: la revisión
original de taxonomía lo mantuvo a propósito anotando *"muy amplio — usar
solo con otros filtros"*. Dos cosas lo invalidaron: **esos filtros nunca se
construyeron**, y al auditarlos se vio que **tampoco habrían bastado** (un
filtro de país deja pasar la maquinaria alemana). `31000000` es la división 31
completa: traía transformadores (`31214000`), baterías (`31440000`) y
aceleradores de partículas (`31643000`) junto a la iluminación.

Auditoría en vivo (BE/NL/DE, adjudicaciones desde 2026-01-01):

| Código | Avisos | Qué traía realmente |
|---|---|---|
| `31000000` | **347** | maquinaria eléctrica, transformadores, baterías |
| `31500000` | **57** | luminarias y lámparas |
| `45310000` | 853 | instalación eléctrica (subárbol: `45311200`, alarmas, ascensores) |
| `45316100` | 19 | alumbrado exterior (preciso) |

El documento vivo de taxonomía (`docs/oportunities/estado-del-arte-plan-revisado.md`)
se actualizó; el SDD de CLA-412 queda como registro histórico de la decisión
original.

**También se documentó una asimetría que ya existía y nadie había decidido:**
`TedCpvScope` se usa con dos semánticas opuestas — la query de TED matchea el
**subárbol**, `matches()` y `TechnicalFitScorer` matchean **exacto**. Ahora es
deliberada y está fijada por `TedCpvScopeTest` (6 tests nuevos), para que
alinearla tenga que ser una decisión y no una limpieza silenciosa.

### Mitad país — implementada (`129f8ef`)

**Q3 → A: Claesen trabaja en los tres países.** Ni `FetchTedNoticesJob` ni
`FetchTedAwardsJob` filtraban `buyer-country`: era un campo *pedido*, nunca un
filtro. Medido en adjudicaciones dentro del alcance desde 2026-01-01:

| Filtro | Adjudicaciones |
|---|---|
| Bélgica sola | **18** |
| Países Bajos solos | 51 |
| Alemania sola | **942** |
| BE+NL+DE | **1.011** |
| Sin filtro (mundial) | **3.047** |

Dos tercios de lo almacenado era de países donde Claesen no opera. La lista
vive en `TedBuyerCountries`, **hermana de `TedCpvScope` y no un valor de
config**: el mercado es un hecho del negocio, no un ajuste de entorno, y un
mercado por entorno haría la ingesta no reproducible. Está en **alpha-3**
("BEL", "DEU") porque así filtra TED — distinto del `country_code` en alpha-2
que escribe CLA-583 — y un test lo fija para que nadie lo "normalice" a algo
que no matchea nada.

**Dato para el roadmap, no un detalle:** el mercado declarado es **93 %
Alemania**, y **Bélgica sola produce 18 avisos en nueve meses**. Es la misma
historia que CLA-591 contó desde el lado del trabajo ganado, ahora desde el
lado de la oferta.

**Verificación:** `TedBuyerCountriesTest` 2/2, los dos tests de query
actualizados, suite completa de Opportunities **590/590 (2267 assertions)**
sin regresión, `pint --test` limpio. Commit `129f8ef`.

### Backfill de país — implementado (`0c999b4`)

**Q4 → B.** `country_code` mezclaba formatos: **100 filas alpha-3** (ingeridas
antes de CLA-583) y 250 alpha-2. CLA-583 declaró "sin backfill" porque
`OpportunityNotice` es append-only — cierto para Eloquent
(`GuardsAppendOnlyRecords` lanza en update/delete), **no para el esquema** — y
el coste era real: esas 100 filas devolvían `unknown` para siempre en
`ExcludedCountryRule`, es decir **el defecto que CLA-583 arregló seguía vivo en
el 29 % de las filas de dev**. CLA-583 fue exactamente ese bug, así que dejar
una rebanada viva era cerrar el ticket sin cerrar el defecto.

La migración reescribe **una codificación, no una observación**: el aviso, su
fuente y el país son los mismos. Reutiliza `CountryCode::toAlpha2()` en vez de
duplicar el mapa de ~50 entradas, para que migración e ingesta no puedan
divergir; un valor no mapeable se deja intacto, igual que en la ingesta.
`down()` es un no-op deliberado: el mapeo inverso no es conocido en general y
restaurar una codificación inconsistente no lo quiere nadie.

Aplicado en dev: **100 alpha-3 → 0**.

**El test nuevo se auto-detectó un bug, y merece quedar escrito:**
`MigrationOwnershipTest` es la única clase del módulo que **no** usa
`RefreshDatabase` (hace rollback real de las migraciones para verificar
reversibilidad), así que las filas que el test creaba **se filtraban a todos
los tests posteriores de la corrida**. Se manifestó como **8 fallos en la suite
completa** — cinco `Duplicate entry 'ted'` en `opportunities_sources` y un
conteo "4 en vez de 3" — **todos los cuales pasaban aislados**. Envuelto en la
transacción `DB::beginTransaction()`/`rollBack()` que esa misma clase ya usa en
su test del seeder. **Verificación final:** suite completa de Opportunities
**591/591 (2273 assertions)** sin regresión, `pint --test` limpio.

### Códigos dudosos — medidos y descartados (`465bd6a`)

**Q5 → A: el alcance no se toca.** La taxonomía original dejó cuatro códigos
abiertos; medidos por **aportación neta al alcance completo** (BE/NL/DE desde
2024-01):

| Código | Aporta neto |
|---|---|
| `34993000` "Road lights" | **+15** |
| `31213300` cuadros eléctricos | +14 |
| `31214510` cuadros eléctricos | +0 |
| `34991000` (excluido a propósito) | +4 |

**Trampa metodológica, registrada a propósito:** `34993000` parecía aportar 58
avisos "propios" — 92 en mercado y solo 34 solapados con `34928500`. Pero
**medir contra un código no es medir contra el alcance**: contra los 19
completos aporta **15**, porque el resto ya entraba por otros códigos. La
sospecha de la taxonomía ("probablemente redundante") era **sustancialmente
correcta**.

Los dos "pendientes de decidir" se resolvieron solos al medirlos: `31214500`
**está vivo** (17 avisos en mercado) y ya está en alcance; `45314120` está
muerto en nuestro mercado (0 de 8 mundial) pero ya está dentro, así que no
cuesta nada. **No se añade ninguna cláusula**: amplían el subárbol de la query
y no compran nada. Las tres filas abiertas de la tabla de taxonomía del
documento vivo quedan cerradas con la medición.

## CLA-610 (OPP-021) — La lista de a quién llamar: adjudicaciones de obra y diseño

Nace de la estrategia del usuario (2026-09-26), no de un análisis:

> *"debemos competir por las licitaciones igual que los electricistas profesionales, pero
> debemos ser un poco más listos y mirar los proyectos que han ganado contratistas
> generales, arquitectos y ofrecerles nuestros servicios, así podemos estar unos pasos
> delante de nuestra competencia"*

**Eso no es lo que CLA-607 descartó.** CLA-607 midió y mató un **método**: buscar "obra +
iluminación" en el `classification-cpv` del mismo aviso y llamar lead a su ganador. Dio
cero, porque el paquete eléctrico se licita aparte y lo gana un **electricista** (un
competidor). Esto es **otra señal**: no *qué* se licita, sino **quién acaba de ganar**.
El ganador del colegio es el cliente al que llamar; el electricista que después gana el
paquete eléctrico del colegio es el competidor.

**Decisión C del usuario:** ingerir primero y decidir después dónde vive la lista. Por eso
este ticket **no** trae UI, ni vistas, ni destinatarios, ni campañas.

### La lista de CPVs se midió, no se eligió

Lección directa de CLA-608 (TED matchea el **subárbol**, así que cada código arrastra su
rama). Unión de los seis y aportación **única** de cada uno (BE/NL/DE, adjudicaciones
desde 2024-01, medido 2026-09-27):

| Código | Qué es | Único |
|---|---|---|
| `45100000` | Site preparation work | 521 |
| `45210000` | Construction work for buildings | 701 |
| `45220000` | Engineering works and construction works | 400 |
| `45400000` | Building completion work | 1.363 |
| `71200000` | Architectural and related services | 782 |
| `71300000` | Engineering services | 1.342 |
| | **unión de los seis** | **6.027** (~290/mes) |

**Dos omisiones, ambas medidas:**

* **`45000000`** (la división 45 completa) tenía una aportación única de **3.226** y se
  rechazó **igualmente**: arrastra los códigos eléctricos que `TedCpvScope` ya ingiere para
  otra pregunta, y obra civil que no son edificios. **Una aportación grande no es lo mismo
  que una aportación útil.**
* **`71220000` y `71320000`**, los hijos de diseño de `71200000`/`71300000`, aportan
  **cero** contra el conjunto completo: serían una cláusula más y nada más.

### Implementación

`TedWorksScope` (soporte) + `FetchTedWorksAwardsJob` (job) + `--source=ted-works` en el
orquestador. **Clase separada de `FetchTedAwardsJob` pese a compartir casi línea por
línea:** las dos hacen preguntas distintas — *¿qué iluminación puedo ofertar?* frente a
*¿a quién llamo?* — y parametrizar una sola clase por "significado" haría invisible esa
diferencia. Mismo criterio con el que se mantuvieron separados los conectores de Alemania
y TenderNed. La duplicación es fontanería, no lógica.

**Consecuencia declarada, no descuido:** comparten el namespace `ted`, porque una fuente es
la identidad de un feed externo y compartirlo evita que un mismo `publication-number` se
convierta en dos `Opportunity`. El precio: **el review workspace lista ahora las dos
familias mezcladas**, y eso lo resolverá la decisión de destino que C aplaza.

### Verificación

`TedWorksScopeTest` 6/6, `FetchTedWorksAwardsJobTest` 7/7, orquestador ampliado, suite
completa de Opportunities **605/605 (2306 assertions)** sin regresión (591 antes),
`pint --test` limpio. **Y corrida real contra TED: 50 ingeridos, 45 con ganador**, con la
muestra siendo exactamente la lista objetivo:

```
H.O. Schlüter GmbH            | Facade work
Ahle, Fischer & Co Bau GmbH   | Carpentry installation work
Metallbau Weber GmbH          | Construction work for school buildings
K&K Bau GmbH                  | Facade work – Kreisklinik Eber
GDLA | gornik denkel landschaftsarchitekten | Architectural services for outdoor areas
Ramboll Deutschland GmbH      | Engineering services
Dusseldorp Infra, Sloop en Milieu | Site preparation work – Bouwrijp maken
```

Commit `015064d`. Sin push, sin PR, sin deploy.

## Guía de usuario (CLA-796)

La guía para usuarios (en + nl) vive junto al módulo:

- `Modules/Opportunities/docs/user-guide/en.md` y `nl.md`.
- Página: `Modules/Opportunities/Filament/Pages/OpportunitiesDocumentation.php`
  (`/admin/documentation/opportunities`, grupo Documentación del panel admin).
- Acceso: sigue a `OpportunityResource::canAccess()`, es decir `super_admin` y
  `admin`. Técnicos y el resto de roles reciben 403.
- Cobertura: una sección `{#action-<scope>-<nombre>}` por cada acción Filament
  del módulo (`ModuleGuideCoverageTest`); los nombres de UI salen de
  placeholders, nunca escritos a mano.
- RAG: cada sección con ancla es un chunk. Se exportan con
  `php artisan docs:export-chunks` y se indexan con `docs:index-chunks` (tras el
  deploy; ver `docs/ai/module-documentation.md`).
- Test de la página: `Modules/Opportunities/tests/Feature/OpportunitiesDocumentationPageTest.php`.
- Revisión del neerlandés: pendiente (management).

La guía describe lo que el código hace hoy: solo TED se ingiere con scheduler;
`opportunities:evaluate` y `opportunities:send-weekly-digest` son manuales y no
hay pantalla para los destinatarios del digest. Si cambia alguno de esos puntos,
actualizar la guía en el mismo PR.

## Siguiente gate

Lo que este documento autoriza es exactamente lo que está implementado: la
ingesta TED diaria (competiciones) a través del comando orquestador, más la
ejecución manual de cualquier otra fuente por ese mismo comando — incluidas las
**adjudicaciones de TED** (`--source=ted-awards --since=…`) y las
**adjudicaciones de obra y diseño** para la lista de a quién llamar
(`--source=ted-works --since=…`), que **no** están programadas. Nada más.

Siguen sin autorizar: activación de recipients, scoring automático con Gemini
(y, antes, el cambio de `GEMINI_API_URL` a `europe-west1` en producción, regla
12), descarga de documentos, push y deploy. Cada uno requiere su propia
propuesta, revisión y GO explícito.
