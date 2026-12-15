# Mapa de contexto — CAFCA Intelligence Hub

> Generado desde exploración real del código. Actualizar cuando cambie la arquitectura.
> Última actualización: 2026-09-26 — **CLA-605 (primer task programado del módulo `Opportunities`)** añade `opportunities:fetch-notices` (orquestador de ingesta) y la ingesta TED diaria; ver sección dedicada abajo y `docs/opportunities-foundation.md`.
> Actualización previa: 2026-09-18 — **CLA-415 (CommercialPreference UI, Done)** añade el segundo recurso Filament del módulo `Opportunities`; ver sección dedicada abajo y `docs/opportunities-foundation.md`.
> Actualización previa: 2026-09-18 — **CLA-419 (Weekly Digest, Done)** añade el primer consumidor real de `DigestRecipient`.
> Actualización previa: 2026-09-18 — **CLA-418 (Review Workspace, Done)** añade el primer recurso Filament del módulo `Opportunities`.
> Actualización previa: 2026-09-13 — **CLA-410 (Opportunities foundation, Work Units 1-7 implementados, no Done)** añade el módulo `Opportunities` como fundación local inerte.
> Actualización previa: 2026-09-01 (cadena Laravel 13 consolidada — CLA-519→CLA-529; versiones contra `composer.lock`)

> Roadmap canónico de mantenimiento y Claesen-Client: `docs/ai/fieldops-maintenance-roadmap.md`.

---

## Stack

| Capa | Tecnología | Notas |
|------|------------|-------|
| Backend | Laravel 13 / PHP 8.4 | `laravel/framework ^13.0` (lock v13.29.0); `php ^8.4` |
| Admin UI | Filament V5 | `filament/filament ^5.0` — **solo V5, nunca V3/V4** |
| DB local | MySQL 8.4 | Base de datos principal del proyecto |
| DB legacy | SQL Server 192.168.254.102 | ReadOnly — conexión `sqlsrv` |
| Módulos | nwidart/laravel-modules ^13.0 | lock v13.0.0; 12 módulos bajo `Modules/` (Analytics, Cafca, Core, Employee, FieldOps, Intelligence, Mailing, Opportunities, Performance, Prospects, Safety, Website) |
| Auth | Laravel Sanctum + Azure OAuth | `socialiteproviders/microsoft-azure` |
| RBAC | spatie/laravel-permission ^8.0 | lock 8.3.0; Roles: `super_admin`, `project_manager` |
| IA | Google Gemini (`gemini-flash-latest`) + Anthropic Claude Sonnet 5 + OpenAI (`gpt-image-2`/`gpt-5.4-nano`) | Via `GeminiService` / `ClaudeVisionService` / `OpenAiImageGenerationService` (CLA-440, generación de imagen de frame types) |
| Media | spatie/laravel-medialibrary ^11 | Conversiones WebP para Website |
| Infra | Docker Sail, Redis, Meilisearch | Redis: colas + cache |
| Email | Microsoft Graph (transporte actual) | Via `MicrosoftGraphMailer` |
| Contrato email | `App\Contracts\MarketingCampaignInterface` | Abstracción intercambiable |

---

## Módulos

### Cafca — `Modules/Cafca/`

**Propósito:** Modelos ReadOnly del ERP SQL Server legacy. Acceso de solo lectura.

**Modelos principales:**
- `CafcaModel` — base con `ReadOnlyTrait` (lanza `LogicException` si se intenta mutar)
- `Project` — proyectos del ERP
- `Labor` — horas de trabajo
- `Invoice` — facturas
- `Employee` — empleados
- `EstimateItem` — líneas de presupuesto
- `FollowupCost` — costos de seguimiento
- `LegacyEmployee`, `LegacyMaterial` — datos legacy
- `ProjectEstimate` — estimaciones de proyectos

**Servicios:**
- `CafcaSyncService` — orquesta sincronización general
- `EmployeeSyncService` — sync de empleados SQL Server → MySQL
- `InvoiceSyncService` — sync de facturas
- `PerformanceSyncMasterService` — sync maestro para Performance

**Regla crítica:** Los IDs del ERP son strings. Siempre `trim()` en modelos Cafca.

---

### Core — `Modules/Core/`

**Propósito:** Auth, RBAC, panel Filament V5.

**Componentes clave:**
- `Modules/Core/Services/Auth/` — Azure OAuth flow
- `Modules/Core/Http/Middleware/` — middlewares de auth
- `app/Providers/Filament/AdminPanelProvider.php` — configuración del panel Filament
- `app/Http/Middleware/SetPanelLocale.php` — locale NL/EN según navegador

**Roles RBAC:**
- `super_admin` — acceso total
- `project_manager` — acceso a sus propios recursos

---

### Opportunities — `Modules/Opportunities/`

**Propósito:** Fundación local de persistencia para descubrimiento de oportunidades de contratación pública (CLA-410), con 4 conectores de avisos, enriquecimiento de notices, scoring explicable, un review workspace y una UI de configuración en Filament, y un digest semanal por email construidos encima. Sigue sin notificaciones, policies ni `Http/` (`ModuleInertnessTest`); las excepciones deliberadas a la inercia original —cada una documentada en su ticket y refrendada estrechando el test— son `Jobs/` (CLA-412), `Filament/` + sus rutas (CLA-418), `Mail/` + `Console/Commands/` (CLA-419) y el **scheduler** (CLA-605).

**Modelos (13):**
- `OpportunitySource`, `Opportunity`, `Buyer` — identidad opaca source-scoped, sin merge inferido entre fuentes
- `OpportunityNotice`, `OpportunityLot`, `OpportunityLotRevision` — publicaciones y lotes inmutables (append-only), con procedencia y semántica de dinero unknown/zero/incomplete explícita
- `OpportunityExposure`, `Feedback` — contexto de exposición y feedback de relevancia atribuido, append-only
- `PursuitDecision`, `CommercialOutcome` — historiales comerciales independientes y no en cascada (Bid/No Bid, Won/Lost con evidencia obligatoria)
- `CapabilityRegistryEntry`, `CommercialPreference` — configuración declarativa acotada (sin motor de reglas/scoring); `CapabilityRegistryEntry` tiene un eje de verificación/evidencia independiente (CLA-411: VERIFIED/PARTIALLY_VERIFIED/UNKNOWN/NOT_AVAILABLE + `evidence_ref`) sembrado desde `docs/oportunities/Claesen_perfil.docx` vía seeder idempotente no automático
- `DigestRecipient` — destinatarios de digest, inactivos/sin confirmar por defecto, cero comportamiento de envío

**Concerns:**
- `GuardsAppendOnlyRecords` — lanza `LogicException` en `update()`/`delete()` de los 6 modelos de historial

**Conexión:** DB local MySQL por defecto (`getConnectionName()` null en los 3 modelos de identidad); ninguna relación, import ni escritura a Cafca/SQL Server.

**Estado (2026-09-26):** el detalle ticket por ticket —con hashes, verificaciones y no-goals— vive en `docs/opportunities-foundation.md`; aquí solo el mapa. Fundación (CLA-410/411) + **4 conectores de avisos** —TED (CLA-412), TenderNed (CLA-413), NRW (CLA-441) y Alemania (CLA-426)— + enriquecimiento de notices con país/CPV/deadline (CLA-540; país normalizado a alpha-2 en la ingesta desde CLA-583) + **scoring v1 explicable** (CLA-417: `ScoringParameter`/`CostAssessment` append-only, extractor Gemini con cita verbatim verificada y `OpportunityEvaluator` con filtro duro + tres ejes independientes) + review workspace (CLA-418) + digest semanal (CLA-419) + UI de preferencias comerciales (CLA-415) y de cost assessment (CLA-585, primera superficie de escritura del módulo) + Buyer/Competitor Intelligence (CLA-422/423) + métricas de calidad (CLA-443) + parser de eForms de TED (CLA-565) + **3 conectores de manifiestos de documentos** que registran qué documentos existen y no descargan bytes (CLA-567 RIB, CLA-568 cosinex, CLA-569 aumass; 29 de 100 anuncios de un censo real) + **ingesta de adjudicaciones de TED** (CLA-606, `form-type=result`, manual y con `--since` obligatorio) que es la única vía por la que un notice de TED obtiene `winner_name`.

**Ejecución:** desde CLA-605 el módulo tiene task programado, y desde **CLA-622 son tres**: `opportunities:fetch-notices --source=ted` a diario a las 06:00, `--source=ted-works --since-days=30 --limit=2500` a las 06:30 (la lista de a quién llamar, con ventana rodante y paginada) y `prospects:import-works-leads` a las 07:15. El resto de jobs (los otros tres conectores de avisos, los tres manifiestos de documentos, `EvaluateOpportunityJob` y el digest) siguen siendo manuales a propósito. `ModuleInertnessTest` mantiene la lista exacta de lo permitido y se ha estrechado cinco veces: CLA-412 (`Jobs/`), CLA-418 (Filament), CLA-419 (`Mail/` + comandos), CLA-605 (scheduler, allow-list de un evento) y CLA-622/623 (dos eventos y dos páginas de solo lectura más).

**Decisión de roadmap (ejecutada el 2026-09-26 y cerrada el 2026-09-28):** tras CLA-591 (solape real TED ↔ negocio de Claesen **0–6 %**) **CLA-431 (Subcontract Intelligence) fue promovido a `Fase 1 / High`** y la parte de infraestructura de CLA-421 quedó resuelta como "no" para el canal TED. **Las cuatro quedaron canceladas:** CLA-421 y CLA-431 en CLA-616, y CLA-427 y CLA-425 en CLA-624 (la premisa de la primera refutada con datos, el objeto de la segunda inexistente). **Los milestones Fase 1 y Fase 2 ya no nombran trabajo cancelado.** Lo que ocupó su lugar: la cadena de **leads de obra** (CLA-610→623).

**Nota de despliegue:** CLA-736 movió `GEMINI_API_URL` de producción a `europe-west1` (antes `us-central1`, CLA-576; histórico). Desde CLA-773 no hay valor por defecto y una URL ausente o insegura detiene todo Gemini, así que antes del deploy hay que confirmar que producción tiene exactamente la URL https de `europe-west1` (regla 16).

---

### Intelligence — `Modules/Intelligence/`

**Propósito:** IA con Gemini, Mirror SQL→MySQL, Similarity, Budget Assistant.

**Servicios:**
- `GeminiService` — llamadas a Google Gemini (`gemini-flash-latest`) con Semantic Cache (hash MD5)
- `OpenAiImageGenerationService` — genera la ilustración de catálogo de un frame type (CLA-440, `gpt-image-2`) + nombre sugerido (`gpt-5.4-nano`, migrado desde `gpt-5.4-mini` en CLA-444/CLA-445 tras perder acceso al proyecto OpenAI), usado por FieldOps cuando no hay match de catálogo (CLA-390 Fase 3); reemplaza a `GeminiImageGenerationService` (CLA-409, retirado)
- `BudgetAssistantService` — asistente de presupuesto con IA
- `ProjectSimilarityService` — nearest neighbors para proyectos similares
- `MaterialIntelligenceService` — inteligencia sobre materiales
- `SyncMirrorDataService` — copia SQL Server → MySQL local

**Commands:**
- `intelligence:sync-mirror` — sincroniza el mirror local
- `intelligence:build-material-brain` — construye índice de materiales
- `intelligence:map-warehouse-categories` — mapeo de categorías de almacén

**Patrón Semantic Cache:** hash MD5 del payload → evita llamadas redundantes a Gemini.

---

### Performance — `Modules/Performance/`

**Propósito:** Insights de proyectos, arquetipos de técnicos, Watchdog, SWOT.

**Modelos Mirror** (MySQL local, copia del ERP):
- `MirrorProject`, `MirrorCost`, `MirrorEmployee`, `MirrorInvoice`
- `MirrorLabor`, `MirrorLaborType`, `MirrorMaterial`

**DTOs:**
- `ProjectAiPayload`, `EmployeeAiPayload`, `GeminiContextDTO`

**Jobs:**
- `AuditProjectJob` — auditoría IA de proyecto
- `AnalyzeEmployeeJob` — análisis IA de técnico

**Commands:**
- `performance:sync-all` — sync completo de mirrors
- `performance:populate-project-insights` — genera insights de proyectos
- `performance:analyze-technicians` — analiza arquetipos de técnicos
- `performance:send-watchdog-report` — envía reporte Watchdog (lunes AM)

**Umbrales de negocio:**
- WIP Trap: (Costo Real − Facturado) > €2,500 → ALERTA
- Watchdog: threshold €20,000 (`WATCHDOG_IMMEDIATE_THRESHOLD`)
- Vacío 30 días: proyectos activos sin factura → alerta

---

### Prospects — `Modules/Prospects/`

**Propósito:** Fuente de verdad de audiencias. CRM, sync federaciones deportivas.

**Modelos:**
- `Prospect` — contacto/prospecto (fuente de verdad para audiencias Mailing)
- `ProspectLocation`, `Region`, `SyncHistory`

**Arquitectura de sync (CLA-535, 2026-09-15):** cada federación se sincroniza a través de un adapter que implementa `Contracts\FederationDataSource` (`fetchClubs(): NormalizedClub[]`, lanza `Exceptions\DataSourceException` en fallo). El resultado se normaliza a `DataObjects\NormalizedClub`/`DataObjects\ClubLocation` (validación de forma/prefijo de `external_id` en `NormalizedClub::fromArray()`) y se persiste vía `Services\ClubPersister` (upsert por `external_id`; ubicaciones keyed por `(prospect_id, external_id)`, tipo de contacto vía el enum `Support\ContactType`). Los comandos sin adapter propio (Hockey/TPV/VAL/LBFA, ver tabla abajo) siguen con scraping inline, pero comparten el ciclo de vida instrumentado de `Traits\LogsSyncEvents::guardedSync()` (CLA-535 Slice A).

**Reconciliación y fill-only (CLA-655, 2026-11-06):** `ClubPersister::reconcile()` busca primero por `external_id`; si no hay, empareja una fila legacy (misma federación, `external_id` NULL, `is_tester` 0) por VAT canónico (solo dígitos, sin ceros a la izquierda: `BE0421.753.822` = `421753822`) o, si falta VAT en algún lado, por nombre normalizado; exige un único candidato (2+ = ambiguo, no crea nada, evento de aviso). **Nunca escribe `external_id` en filas legacy** (el token de baja es `hmac(id . external_id)`). Filas existentes son **fill-only** (decisión de producto: no se pisa nada que ya tenga valor); la región solo puede salir de Overige, nunca entrar. Región nueva: código postal → provincia de descubrimiento RBFA (`NormalizedClub::regionHint`) → Overige. Email que ya usa otro prospecto: location nueva omitida entera, location existente sin ese email (`skipped_emails`); mismo prospecto = silencioso. Todo por club en una transacción. Requiere MySQL 8 (`REGEXP_REPLACE`).

**Fuentes por federación:**

| Federación | Fuente real | Adapter | Estado |
|---|---|---|---|
| RBFA (fútbol NL/FR) | GraphQL oficial | `DataSource\RbfaGraphqlSource` | Adapter con contrato — reemplaza el fetch inline |
| AFT/AFTT (tenis) | PDF annuaire (`ep.aftt.be`) | `DataSource\AfttPdfSource` (vía `smalot/pdfparser`) | Adapter con contrato — reemplaza los 2 clubes fake hardcodeados (soft-retirados por migración) |
| Bruselas (multideporte) | CSV catastro (`backend.datastore.brussels`, CC-BY 2.0) | `DataSource\BrusselsCadastreSource` | Adapter con contrato — cobertura nueva, antes inexistente; auxiliar (no pisa direcciones ya sincronizadas por una federación) |
| Hockey belga | Scrape `hockey.be` | `SyncHockeyClubsCommand` (inline) | Sin adapter propio — solo hardening de errores/logging (Slice A/B) |
| TPV | Scrape | `SyncTpvClubsCommand` (inline) | ídem |
| VAL | Scrape | `SyncValClubsCommand` (inline) | ídem |
| LBFA | Scrape | `SyncLbfaClubsCommand` (inline) | ídem |

**Commands (sync federaciones):**
- `prospects:sync-master` — orquesta todos los syncs (`MasterSyncJob`, cadena de 7: LBFA → AFT → Hockey → TPV → VAL → RBFA → Bruselas)
- `prospects:sync-rbfa-graphql` — RBFA (fútbol belga), vía `RbfaGraphqlSource`
- `prospects:sync-lbfa` — LBFA (fútbol belga francófono)
- `prospects:sync-aft` — AFT/AFTT (tenis), vía `AfttPdfSource`
- `prospects:sync-hockey` — Hockey belga
- `prospects:sync-tpv`, `prospects:sync-val` — otras federaciones
- `prospects:sync-brussels-clubs` — catastro deportivo de Bruselas, vía `BrusselsCadastreSource` (programado `monthlyOn(1, '04:00')`, no en la cadena diaria)

**Jobs:**
- `ExecuteSyncJob`, `MasterSyncJob`, `MarkMasterSyncFailedJob` (marca la corrida maestra `failed` si la cadena revienta), `SendMasterSyncFinishedNotificationJob`

**Gaps diferidos, sin ticket todavía (ver `docs/ai/known-risks.md`):** AFPadel (padel valón, `afpadel.be`, solo HTML) sigue fuera de `AfttPdfSource` — el comando AFT mezcla históricamente tenis+padel bajo el mismo nombre; Verenigingsregister (API oficial de Flandes) requiere API key + integración MAGDA; Sport Vlaanderen open-data no tiene URL de descarga directa confirmada en el portal público.

**Relación con Mailing:** `mailing_messages.prospect_id` referencia `Prospect`. Mailing no duplica datos de contacto.

---

### Safety — `Modules/Safety/`

**Propósito:** Checklists de seguridad en obra, inspecciones, incidents, compliance.

**Modelos:**
- `Checklist` — plantilla de checklist
- `Question` — pregunta de checklist
- `Inspection` — inspección realizada; `project()` → `MirrorProject` por `project_id` (CLA-827, nombre en la lista Filament)
- `Answer` — respuesta con foto opcional
- `SafetyAdoptionEvent` — registros en bruto de eventos de adopción
- `SafetyAdoptionDailyRollup` — métricas agregadas diarias (MAU, fricción, etc)
- `SafetyEnabledUserSnapshot` — foto diaria del denominador de adopción

**Services:**
- `ComplianceService` — calcula estado de compliance (30 días)
- `SafetyAdoptionMetricsService` — agregador de adopción, MAU/DAU y purgador a 90 días
- `InspectionDateCorrectionService` — corrige `completed_at` (CLA-826): nunca posterior a `created_at` ni más de 3 meses antes; motivo obligatorio; auditoría `activity('safety_inspection_date_correction')` con `from`/`to`/`reason`; encola `GenerateSafetyPdfJob`. Lo usa la acción Filament `correct_date` (solo `super_admin`, `InspectionPolicy::correctDate`, nunca en archivadas)

**Jobs:**
- `GenerateSafetyPdfJob` — genera PDF de inspección

**Commands:**
- `safety:check-compliance` — verifica compliance periódicamente
- `safety:aggregate-adoption` — agrega eventos de adopción diarios y purga historial

**Rutas API** (`/v1/safety/*`):
- `POST /v1/login`
- `GET /v1/safety/inspections` — paginado + filtros
- `POST /v1/safety/inspections` — crear inspección
- `GET /v1/safety/inspections/{id}` — detalle
- `GET /v1/safety/inspections/{id}/pdf` — descarga PDF
- `GET /v1/safety/inspections/{id}/answers/{answer}/photo` — foto
- `GET /v1/safety/checklists` — listar checklists
- `GET /v1/safety/compliance` — estado de compliance
- `GET /v1/safety/projects` — proyectos disponibles; respuesta `{data, meta: {last_synced_at}}` (CLA-404) — `last_synced_at` es el `finished_at` de la corrida `completed` más reciente de `MirrorSyncRun` (Intelligence), `null` si ninguna completó nunca
- `GET /v1/safety/workers` — técnicos disponibles

**Política:** `InspectionPolicy` — `project_manager` solo ve sus propios recursos.

**Disco:** `config('safety.disk')` → `local` (privado, no público).

---

### Mailing — `Modules/Mailing/`

**Propósito:** Plataforma de campañas: templates, envío, tracking, supresión, A/B, follow-up, alertas.

**Modelos:**
- `Campaign` — campaña de email con workflow de estados
- `EmailTemplate` — plantilla versionada con categoría
- `CampaignMessage` — mensaje individual enviado
- `MessageEvent` — evento de tracking (append-only)
- `SuppressionEntry` — lista de supresión
- `TrackedLink` — link trackeado para click redirect
- `ContactPreference` — preferencias de categoría por prospecto
- `DeliverabilityAlert` — alertas de entregabilidad

**Enums:**
- `CampaignStatus`: `draft → review → approved → sending → completed|failed|cancelled`
- `MessageEventType`: `sent|delivered|opened|clicked|bounced_hard|bounced_soft|complained|unsubscribed`
- `SuppressionReason`: `unsubscribed|hard_bounce|spam_complaint|soft_bounce_limit|manual`
- `AudienceType`: `all_subscribed|segment|manual`
- `TemplateCategory`: `commercial|transactional`
- `FollowUpTrigger`: `clicked|not_clicked|opened|not_opened`
- `BounceClassification`: `HARD|SOFT|UNKNOWN`
- `DeliverabilityAlertType`: `hard_bounce_high|spam_complaint_high`

**Services:**
- `MicrosoftGraphMailer` — implementación actual de `MarketingCampaignInterface`
- `SaaSMailer` — stub para ESP externo futuro (MAI-026, bloqueado)
- `SuppressionService` — gestiona lista de supresión
- `SegmentResolverService` — resuelve audiencias dinámicas
- `BounceParserService` — parsea NDR bounces del inbox dedicado
- `PreferenceService` — gestiona preferencias de categoría
- `MicrosoftGraphService` — cliente Graph API

**Jobs:**
- `ExecuteCampaignJob` — ejecuta el envío de una campaña

**Commands:**
- `mailing:dispatch-scheduled` — despacha campañas programadas
- `mailing:parse-bounces` — parsea NDR del inbox configurado
- `mailing:ab-select-winner` — selecciona ganador de A/B test por CTR
- `mailing:dispatch-followups` — despacha follow-ups automáticos
- `mailing:check-deliverability-alerts` — verifica umbrales de entregabilidad

**Rutas web** (públicas):
- `GET/POST /prospects/unsubscribe/{prospect}/{token}` — página de baja
- `GET/POST /mailing/preferences/{prospect}/{token}` — preferencias de categoría
- `GET /mailing/track/open/{token}` — pixel de apertura
- `GET /mailing/track/click/{token}/{hash}` — redirect de clic

**Rutas API:**
- `POST /v1/unsubscribe-direct` — baja directa
- `POST /v1/mailing/unsubscribe/{prospect}/{token}` — RFC 8058 one-click

**Header de correlación:** `X-Mailing-Token` en todos los correos salientes para correlacionar NDR bounces.

---

### Website — `Modules/Website/`

**Propósito:** API pública para sitio Astro. Portfolio, consultas, media/WebP.

**Modelos:**
- `Project` — proyecto público con media (spatie/medialibrary)
- `ConsultationRequest` — solicitud de consulta pública
- `ConsultationActivity`, `ConsultationReminder`, `ConsultationNotification`
- `Message` — mensajes del formulario de contacto

**Services:**
- `PortfolioService` — lógica de portfolio público
- `ConsultationService` — gestión de consultas
- `WebsiteService` — servicio general

**Repositories:**
- `EloquentProjectRepository` — implementa `ProjectRepositoryInterface`
- `EloquentMessageRepository` — implementa `MessageRepositoryInterface`

**Jobs:**
- `NotifyAstroFrontendJob` — dispara `repository_dispatch` en GitHub (`backend_update`) para rebuild de Astro

**Observers:**
- `ProjectObserver`, `MediaObserver` — disparan `NotifyAstroFrontendJob` al guardar
- `ConsultationRequestObserver` — notificaciones al crear consulta

**Commands:**
- `website:regenerate-media` — backfill de conversiones WebP

**Rutas API** (`/v1/website/*`):
- `GET /v1/website/projects` — listado de proyectos públicos
- `GET /v1/website/projects/categories` — categorías disponibles
- `GET /v1/website/projects/years` — años disponibles
- `GET /v1/website/{slug}` — detalle de proyecto
- `POST /v1/website/consultations` — crear consulta

**Conversiones de media:**
- `thumb`: 300×200, WebP q85
- `optimized`: 1200×1200, WebP q80
- `gallery`: 1200×800, WebP q80

**Flujo deploy:**
```
Admin edita proyecto en Filament
  → ProjectObserver / MediaObserver
  → NotifyAstroFrontendJob (queue)
  → GitHub repository_dispatch: backend_update
  → GitHub Actions: npm run sync:prod → npm run build:prod → LFTP mirror
```

---

### FieldOps — `Modules/FieldOps/`

**Propósito:** Gestión tenant-safe de clientes CAFCA, instalaciones, activos de iluminación y el ciclo completo de mantenimiento.

**Arquitectura de mantenimiento:**

```text
FoMaintenanceRequest
  → FoMaintenanceWorkOrder
  → ejecución y validación + FoMaintenanceWorkOrderEvent
  → FoMaintenanceRecord inmutable
```

**Estado del programa:** Fases 0–3 están cerradas mediante CLA-267, CLA-266, CLA-271 y CLA-268. CLA-275 inicia la Fase 4 en el repositorio independiente `/home/totti/Claesen-Client` (commit `9f2414b`) con un mockup interactivo. La integración API permanece bloqueada hasta aprobación visual. Estado, commits, tests y siguiente paso: `docs/ai/fieldops-maintenance-roadmap.md`.

**Componentes clave:**

- `FieldOpsTenantService` — resolución fail-closed del tenant y alcance de activos.
- `MaintenanceRequestService` — intake, conversión idempotente y sincronización pública de solicitudes.
- `MaintenanceWorkOrderService` — asignación y transiciones transaccionales de órdenes.
- `FoMaintenanceWorkOrderEvent` — auditoría append-only.
- `FoMaintenanceRecord` — histórico validado de solo lectura.

**Invariantes:** el cliente y la posición se derivan del contexto FieldOps; `can_report` no da escritura sobre infraestructura; órdenes internas no se exponen al cliente; SQL Server/Cafca permanece ReadOnly.

---

## Providers registrados

| Módulo | Provider |
|--------|---------|
| Cafca | `Modules\Cafca\Providers\CafcaServiceProvider` |
| Core | `Modules\Core\Providers\CoreServiceProvider` |
| Intelligence | `Modules\Intelligence\Providers\IntelligenceServiceProvider` |
| Performance | `Modules\Performance\Providers\PerformanceServiceProvider` |
| Prospects | `Modules\Prospects\Providers\ProspectsServiceProvider` |
| Safety | `Modules\Safety\Providers\SafetyServiceProvider` |
| Mailing | `Modules\Mailing\Providers\MailingServiceProvider` |
| Opportunities | `Modules\Opportunities\Providers\OpportunitiesServiceProvider` (`register()`/`provides()` vacíos; `boot()` carga migraciones/vistas, registra los 2 comandos y el **único** task programado del módulo — ingesta TED diaria, CLA-605) |
| Website | `Modules\Website\Providers\WebsiteServiceProvider` |
| FieldOps | `Modules\FieldOps\Providers\FieldOpsServiceProvider` |
| App | `app/Providers/AppServiceProvider.php` |
| Filament | `app/Providers/Filament/AdminPanelProvider.php` |

---

## Dependencias cruzadas importantes

```
Mailing  ──────────────→  Prospects  (prospect_id, fuente de audiencias)
Performance  ──────────→  Cafca      (sync mirror desde SQL Server)
Intelligence  ─────────→  Cafca      (sync mirror desde SQL Server)
Cafca  ────────────────→  SQL Server (ReadOnly, nunca mutar)
Website  ──────────────→  GitHub     (repository_dispatch via job)
FieldOps ──────────────→  Cafca      (clientes, complejos y empleados derivados del mirror)
Claesen-Client ────────→  FieldOps   (Fase 4; API tenant-safe, todavía no iniciada)
App\Contracts\MarketingCampaignInterface  ←  MicrosoftGraphMailer
                                          ←  SaaSMailer (stub futuro)
```

---

## Filament Clusters y Resources

```
app/Filament/Clusters/Website/
  ├── Resources/ConsultationRequestResource.php
  └── Resources/ProjectResource.php           ← edición de proyectos públicos

Modules/Safety/Filament/Resources/
  ├── ChecklistResource.php
  └── InspectionResource.php

Modules/Mailing/Filament/Resources/           ← gestión de campañas
Modules/Intelligence/Filament/                ← dashboard IA
Modules/Performance/Filament/                 ← dashboard Watchdog + insights
Modules/Prospects/Filament/Resources/         ← gestión de prospectos
```
