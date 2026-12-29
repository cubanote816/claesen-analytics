# Riesgos conocidos y deuda técnica — CAFCA Intelligence Hub

> Riesgos abiertos, bloqueantes, deuda técnica y decisiones pendientes.
> Última actualización: 2026-09-17 (F0/P0 del programa multiempresa Electro Bertels)

---

## Bloqueantes activos

### CLA-514 — Falta staging Laravel y hardening del pipeline de deploy antes de producción

**Estado (2026-09-01):** la cadena de código CLA-519 → CLA-529 está **Done** y consolidada en `release/laravel-13-rc1` (`origin`; base técnica certificada durante FASE 0: `c6a5e89`; Draft **PR #9** contra `main`). `.github/workflows/tests.yml` **existe y está verde**: `Static checks` + `Build front-end assets` + `PHPUnit (PHP 8.4)` = **1322 passed / 0 failed / 0 errors / 2 skipped** (runs `33512861220` / `33526166018` / `33552786969`). La afirmación histórica *"el repositorio no tiene workflow independiente de CI para suite/build/audit"* **quedó obsoleta** desde `tests.yml` (CLA-525).
**Bloqueante que queda:** **no existe un entorno de staging Laravel** — host separado de producción con PHP-FPM 8.4 + Imagick + MySQL 8.4 aislado + workers/scheduler Supervisor. `.github/workflows/deploy.yml` despliega directo a `prod-priv-01` al hacer `push` a `main` (job único `[self-hosted, linux, prod]`). Sin staging no se pueden ejecutar las FASES 1–5 de la certificación (CLA-525) ni el ensayo de rollback previo (CLA-523).
**Riesgos del pipeline (auditoría FASE 0):** el health check de `deploy.yml` hace `curl https://backoffice.claesen.local/` desde el runner → `curl exit 7` (host LAN-only, sin listener alcanzable); `deploy.sh` paso 9 usaba `supervisorctl start ... || restart ...` — **corregido en CLA-662** (2026-11-07): con supervisor 4, `start` sobre un proceso RUNNING sale con error, así que el `restart` corría siempre y mandaba SIGTERM a workers recién relanzados por `queue:restart`; en el deploy del PR #41 uno no salió y supervisor esperó `stopwaitsecs` (3600 s) con la app en mantenimiento ~10 min hasta un `kill -KILL` manual. Ahora: `queue:restart` antes de `up` (los workers salen y supervisor los relanza sobre el release nuevo), `artisan up`, y después supervisor con `timeout` (workers solo `start`; scheduler `restart`). **El deploy usa la copia del servidor `/opt/claesen/scripts/deploy.sh`, no la del repo**: un cambio en `infrastructure/scripts/deploy.sh` no rige hasta instalarlo ahí; el backup (`paso 0`) continúa aunque falle; no hay rollback automático.
**Acción requerida:** **CLA-530** (aprovisionar staging Laravel real y separado de producción — `blocks` CLA-525) y **CLA-531** (endurecer `deploy.sh`/`deploy.yml` + rollback automático probado en staging — `blocks` CLA-525 y CLA-523) — ambos en Backlog, parent CLA-514. Mantener `backoffice.claesen.local` exclusivamente en LAN; nunca exponerlo para "arreglar" el health check.

### CLA-576 (histórico; vigente según CLA-736 y CLA-773) — Gemini de producción debía enviarse a `europe-west1`

**Vigente (2026-12-02):** CLA-736 (ver su entrada en este archivo, 2026-12-01) ya movió producción a Vertex AI `europe-west1`; lo que sigue es el estado histórico del 2026-09-26. Hoy el código **falla cerrado**: no hay default de URL, y una `GEMINI_API_URL` ausente o insegura detiene todo Gemini. **El valor de producción debe confirmarse antes del próximo deploy** (`https://europe-west1-aiplatform.googleapis.com/v1/projects/<p>/locations/europe-west1/publishers/google/models/<m>:generateContent`).

**Estado histórico (2026-09-26, superado):** el **código** está corregido y verificado desde CLA-576 — ningún call site lleva su propio fallback (desde CLA-773 `config/services.php` **ya no tiene default**: la URL ausente falla cerrado), y `GeminiEuResidencyTest` falla si la URL configurada, la de `.env.example` o un default en `config/services.php` no es `europe-west1` (https, sin userinfo/puerto, ruta `/locations/europe-west1/`), o si algún `.php` fuera de `tests/` en `app/`, `config/`, `Modules/` o `routes/` contiene una **URL literal** `http(s)://<región>-aiplatform.googleapis.com` de otra región (no detecta un nombre de host suelto sin esquema). No valida el `.env` de ningún entorno ni URLs armadas en runtime. En aquel momento faltaba la operación en `prod-priv-01`: su `shared/.env` seguía con `GEMINI_API_URL` apuntando a `us-central1`, de modo que producción enviaba datos a EE. UU. **(histórico; resuelto por CLA-736, que movió producción a `europe-west1` el 2026-12-01).**
**Impacto (histórico, resuelto por CLA-736):** contradecía la residencia UE declarada (CLA-442, RGPD Art. 28) y bloqueaba cualquier evaluación automática con Gemini en producción (`EvaluateOpportunityJob`), que es lo que CLA-605 dejó fuera del scheduler por este motivo. Ya no hay incumplimiento activo.
**Acción histórica (cumplida por CLA-736):** editar `shared/.env` en prod-priv-01 y correr `reload-config.sh`.
**Acción vigente:** antes del deploy de CLA-773, confirmar que `GEMINI_API_URL` de producción es exactamente la URL https de `europe-west1` (`https://europe-west1-aiplatform.googleapis.com/v1/projects/<p>/locations/europe-west1/publishers/google/models/<m>:generateContent`, sin userinfo ni puerto): el código ahora falla cerrado y una URL ausente o insegura detiene TODO Gemini. Operación remota, no ejecutable desde este entorno de desarrollo.

### CLA-732 (histórico; superada por CLA-736) — `GEMINI_API_URL` de producción estaba en `us-central1` y registraba un warning por llamada

**Actualización CLA-773 (2026-12-01):** CLA-736 ya movió producción a `europe-west1` (ver abajo). Tras integrar `main`, el endurecimiento de CLA-732/737 vive **dentro de `GeminiService`** (la puerta única de `main`; ver `module-contracts.md`, Intelligence) y `config/services.php` ya no trae default: **un `GEMINI_API_URL` de producción que no sea `https://*-aiplatform.googleapis.com` (sin userinfo ni puerto) detiene TODO Gemini**. Confirmar el valor de producción antes del despliegue. `GeminiStructuredClient` (extracción de `opportunities:evaluate`) sigue sobre `VertexGeminiHttp`, fuera de la puerta; desde la primera parte de CLA-779 **sí registra su consumo** en `ai_usage_events` (`opportunity_extraction`), así que su costo se ve en `/ai-usage-costs` (su contrato —seed, backoff ante 429/5xx, `ExtractionResult`— no cabe en `generateContent()`); migrarlo exige extender la puerta. Excepción aceptada por el usuario en CLA-773; el seguimiento es **CLA-779**. **Segunda excepción (2026-12-05, al integrar `main`, decisión del usuario «Excepción documentada + ticket aparte»):** `app/Support/Documentation/Rag/VertexEmbeddingClient.php` (embeddings de la búsqueda de guías, CLA-784/785/786) pide el token y llama a Vertex con su propio `Http::withToken`, fuera de la puerta: bloquea redirects y falla ante no-2xx, pero no valida el endpoint antes del token. Su consumo sí se registra en `ai_usage_events` (`docs_embedding`). `VertexGeminiSourceGuardTest` le permite solo sus lecturas exactas y su plantilla de URL; se mueve a la puerta en **CLA-793**.

**Estado (CLA-732, histórico salvo lo que aplica hoy: rechazo de hosts inseguros, warning por otra región y fallo cerrado sin URL):** las llamadas a Vertex pasan por `VertexGeminiHttp`. Un host o esquema inseguro (no https, userinfo, puerto, host que no sea `*-aiplatform.googleapis.com`, URL vacía) se **rechaza sin enviar el token** (S6); una región Google distinta de `europe-west1` solo **registra un warning** y la llamada sigue (S2). Mientras `shared/.env` de producción estuviera en `us-central1` (ver CLA-576; superado por CLA-736), cada llamada a Gemini deja un warning en el log. `EvaluateOpportunitiesCommand` es la excepción documentada que lee la URL para negarse a ejecutar si no es `europe-west1` (S5).
**Límite del guard de código:** `VertexGeminiSourceGuardTest` es un escaneo de texto de `app/`, `Modules/`, `config/` y `routes/`; no detecta claves construidas en runtime con variables (p. ej. `config($prefix.'.url')`) ni URLs que lleguen por otra vía (BD). Marca `env('GEMINI_API_URL')`/`getenv(...)` fuera de `config/services.php`; la clave `services.gemini.service_account_path` solo se admite, exacta, en `GoogleServiceAccountAuthService` (que la usa) y, por la lista de lecturas exactas, en `AiUsageReportService` y `AiProvidersPage` (la leen solo para mostrar si hay credenciales configuradas). Desde CLA-773 `GeminiService` ya no está exento como archivo entero: solo se le permiten sus lecturas exactas de timeout (`timeout` y `connect_timeout`, ×1 cada una) bajo el mismo mecanismo, así que el matcher compartido también escanea la puerta.
**Resuelto en CLA-737:** la excepción de **transporte** del intercambio OAuth (`GoogleServiceAccountAuthService`, p. ej. un fallo de conexión) ahora se captura: solo se registra su clase (nunca el mensaje), el método devuelve `null`; un token fallido nunca se escribe en la caché, cualquier fallo al generar o cachear el token se contiene (log solo de la clase, devuelve `null`) y un fallo de escritura en la caché igualmente devuelve el token generado, así que los consumidores caen en su fallback habitual de "sin token". El log de archivo de credenciales ausente tampoco incluye ya la ruta.
**Límite conocido (aceptado por decisión del usuario, 2026-11-29):** la contención **no cubre una falla del propio logger**. Los `Log::error` del servicio están fuera de un catch, así que si el sink de logs falla (por ejemplo, un archivo de log sin permisos de escritura), esa excepción escapa de `getAccessToken()` y puede saltear el fallback de los consumidores o perder un token ya generado. **No filtra datos**: los argumentos del log son fijos (solo clase, status o `configured`). Lo detectó la verificación final de CLA-737. Se acepta porque una falla del sink de logs rompe toda la aplicación, no solo este flujo, y contenerla aquí protege poco. Si se decide contenerla, el cambio es envolver esos `Log::error` para que nunca lancen.
**Acción (la mudanza a `europe-west1` es historia, la hizo CLA-736):** antes del deploy de CLA-773, confirmar que el `GEMINI_API_URL` de producción es exactamente la URL https de `europe-west1` (no basta otra región `europe-*`; otra región solo avisa, pero una URL insegura o ausente detiene TODO Gemini); tras editar `shared/.env`, `infrastructure/scripts/reload-config.sh`. No ejecutable desde el entorno de desarrollo.

### MAI-026 — Webhook handler ESP externo

**Estado:** Bloqueado por decisión de gerencia.
**Descripción:** El módulo Mailing está diseñado para soportar un ESP externo (Resend/Postmark/Mailgun) via `MarketingCampaignInterface`. `SaaSMailer` es el stub listo para implementar. La decisión de qué ESP usar y cuándo migrar está pendiente de gerencia.
**Impacto:** El transporte actual (Microsoft Graph) tiene limitaciones de volumen y deliverability que un ESP externo resolvería. Hasta la decisión, se trabaja con Graph.
**No tocar MAI-026 sin instrucción explícita.**

---

## Riesgos abiertos — Módulo Mailing

### De Mailing se comparte el transporte transaccional, no la plataforma de campañas (decisión 2026-09-17)

**Estado:** decidido a nivel de arquitectura (ADR D11), sin implementar. Mailing sigue funcionando como hoy, 100 % Claesen.

**Alcance real:** Bertels usará el mailer `microsoft-graph` + `MicrosoftGraphTransport` + Laravel Mail para su correo transaccional (aviso interno de lead y confirmación al cliente). **No** usará campañas, audiencias, supresión, plantillas versionadas, A/B ni follow-ups. Por eso **ninguna tabla `mailing_*` recibe `organization_id`**, y en P5b Mailing **sí** entra en la lista de módulos con middleware `organization:claesen` (sus rutas públicas por token son de prospects de Claesen por construcción).

**Trabajo pendiente, en F4/CLA-473:** remitente y nombre visible por sitio — `NewConsultationRequestMail::envelope()` no fija From, así que cae a `config('mail.from.address')`, y `MicrosoftGraphTransport::getPayload()` toma `'name'` de `config('mail.from.name')` **siempre**, de modo que un correo de Bertels mostraría el nombre de Claesen incluso con la dirección corregida; destinatario interno por sitio (`config('website.consultation_notification_email')` es único global, CLA-532); plantilla y marca propias; **la confirmación al cliente no existe todavía**; y permiso de Graph para enviar como el buzón de Bertels (`POST /users/{buzón}/sendMail`).

**Tenant de Microsoft 365 compartido (2026-09-17):** `electrobertels.be` está en el mismo tenant que Claesen, así que el envío transaccional de Bertels usa la misma app registration — sin credenciales por organización ni ESP. Pero eleva dos riesgos reales:
- **`Mail.Send` de aplicación sin acotar permite enviar como cualquier buzón del tenant.** Preexistente, pero con dos empresas dentro un error en la resolución del From mandaría correo *como Claesen* desde un flujo de Bertels. Mitigación: Application Access Policy de Exchange limitada a los buzones previstos; From siempre desde configuración del sitio, nunca desde entrada del usuario. Verificar el permiso actual antes de añadir el buzón de Bertels.
- **`AzureRoleService` asigna `viewer` cuando ningún grupo de Azure coincide, y `viewer` está en la allowlist del panel.** Con el tenant compartido, un empleado de Bertels que entre por Microsoft aterrizaría hoy en el panel de **Claesen**: deja de ser hipotético. P5a (`canAccessPanel` por organización + redirección al panel propio) pasa a ser prerrequisito duro del alta de usuarios de Bertels.

**Riesgo condicional — solo si algún día se aprueban campañas para Bertels.** Entonces vuelven íntegros estos bloqueantes, todos verificados en código:
- **Audiencia.** `SegmentResolverService` está cableado a `prospects_prospects` (CRM de federaciones de Claesen) y `mailing_messages.prospect_id` apunta ahí: enviar desde Bertels a esa lista sería fuga de datos y uso de un consentimiento ajeno (RGPD).
- **Baja y supresión.** `mailing_suppression_list.email` es UNIQUE global y `config('mailing.unsubscribe_domain')` tiene un único valor (`claesen-verlichting.be`, usado en el `mailto:afmelden@…` de `ProspectCampaignMail`): una baja de Claesen daría de baja de Bertels y al revés.
- **Marca y plantillas.** `campaign.blade.php`/`unsubscribe.blade.php`/`preferences.blade.php` embeden `brand-logo-dark.png` con el alt «Claesen Outdoor Lighting»; `email_templates.name` es UNIQUE global.
- **Acceso.** `CampaignResource::canAccess()` es `auth()->check()`: cualquier usuario con panel vería las campañas de ambas empresas.
- **Destinatarios de alertas.** `CheckDeliverabilityAlertsCommand` notifica por roles globales `super_admin`/`admin`/`campaign_manager`, y `campaign_manager` **no existe** en `RolesAndPermissionsSeeder` (hoy benigno: alcanza solo a los dos primeros).

### Ciclos indirectos en follow-ups

**Riesgo:** Es posible crear un ciclo A → follow-up B → follow-up A. El sistema no lo bloquea.
**Impacto:** Campaña de follow-up que nunca termina, envío infinito a audiencia reducida.
**Mitigación actual:** Ninguna técnica. Es responsabilidad del operador.
**Pendiente:** Validación de ciclos en `SegmentResolverService` o en la UI de Filament al crear follow-ups.

### A/B en SENDING sin substatus visual

**Riesgo:** Una campaña A/B en estado `SENDING` no distingue si está en la fase de split o en la fase de winner seleccionado.
**Impacto:** El operador no puede saber en qué fase está el A/B test mirando el panel.
**Mitigación actual:** Los campos `ab_test_started_at` y `ab_winner_*` permiten inferirlo a nivel de DB.
**Pendiente:** MAI-031 o similar podría añadir substatus visual.

### Enforcement de preferencias de categoría en envío

**Estado:** ✅ Resuelto — MAI-PREF-001 / CLA-161 (2026-06-20)
**Solución implementada:**
- `EmailTemplate.preference_category` (string, nullable): categoría marketing (newsletter/offers/events). TRANSACCIONAL siempre null (hook `saving`).
- `Campaign.template_category_snapshot` + `Campaign.preference_category_snapshot`: capturados en `buildSnapshotFrom()` al seleccionar template, sobreescritos server-side en `transitionTo(APPROVED)`.
- `ExecuteCampaignJob.assertValidSnapshots()`: guard fail-closed — 4 combinaciones exhaustivas antes de cualquier envío.
- Skip order en `sendToProspects()`: unsubscribed → suppression → category_opt_out → no_email → send.
- `List-Unsubscribe` headers condicionales: `ProspectCampaignMail(isCommercial: bool)` — transaccionales no llevan headers de opt-out.
- `mailing:backfill-preference-snapshots` command para campaigns pre-existentes (dry-run por defecto, --apply para commit).
**Pendiente en producción:** Ejecutar `php artisan migrate && php artisan mailing:backfill-preference-snapshots --apply` antes de reiniciar workers (ver secuencia de deploy en el command).

### Fase 3 bloqueada hasta datos reales

**Riesgo:** MAI-031 a MAI-036 (inteligencia sobre campañas) requieren datos históricos reales.
**Condición de desbloqueo:** 4–6 semanas de campañas enviadas en producción.
**No iniciar Fase 3 antes de cumplir esta condición.**

---

## Riesgos abiertos — Módulo Prospects

### Fuentes de datos de federaciones sin API oficial (Hockey/TPV/VAL/LBFA)

**Riesgo:** a diferencia de RBFA (GraphQL oficial), AFT/AFTT (PDF publicado) y Bruselas (CSV open-data, CLA-535), las federaciones Hockey belga, TPV, VAL y LBFA no tienen ninguna API pública — sus comandos (`SyncHockeyClubsCommand`/`SyncTpvClubsCommand`/`SyncValClubsCommand`/`SyncLbfaClubsCommand`) siguen haciendo scraping HTML inline, sin adapter `FederationDataSource` propio. Un cambio de layout en cualquiera de esos sitios rompe el sync correspondiente sin aviso más allá de los logs de `SyncHistory`.
**Mitigación actual:** CLA-535 Slice A/B añadió logging de error por-club y `guardedSync()` (ciclo de vida instrumentado) a los 4 comandos, así que un fallo ya no queda silencioso — pero no resuelve la fragilidad estructural del scraping en sí.
**Pendiente:** no hay ticket abierto para migrar estos 4 a un adapter propio — evaluar solo si el negocio confirma degradación real de estas fuentes.

### AFPadel (padel valón) no cubierto — mezclado históricamente con AFT/AFTT

**Riesgo:** `AfttPdfSource` (CLA-535 Slice C) cubre tenis (AFTT) vía el annuaire PDF oficial, pero el padel valón (AFPadel, `afpadel.be`) es una federación separada, solo accesible vía scrape HTML — nunca tuvo un adapter ni un comando propio; el comando `prospects:sync-aft` histórico solo cubría tenis pese al nombre genérico "AFT".
**Estado:** documentado como gap conocido, sin ticket — investigado en la research de CLA-535 (`openspec/changes/prospects-federation-refactor/research.md`), fuera de alcance de la implementación (7 slices ya cerrados).
**Acción requerida:** ticket nuevo si el negocio prioriza cobertura de padel; requeriría un adapter HTML dedicado (mismo patrón de `FederationDataSource`).

### Verenigingsregister (Flandes) requiere API key — no es un bloqueador de código

**Riesgo:** la API oficial de clubes de Flandes (`publiek.verenigingen.vlaanderen.be`) es JSON-LD y pública en su documentación, pero el acceso completo requiere una API key con integración MAGDA (gubernamental) — no se puede automatizar sin gestión administrativa externa al equipo técnico.
**Estado:** verificado en la research de CLA-535, no implementado — es trabajo operativo (solicitar la key), no una tarea de desarrollo bloqueada por código.
**Pendiente:** decisión de negocio sobre si vale la pena tramitar el acceso; sin eso, Flandes sigue cubierta solo por RBFA/Hockey/TPV/VAL.

### Sport Vlaanderen open-data sin URL de descarga directa confirmada

**Riesgo:** el portal `sport.vlaanderen/kennisplatform/open-data/` existe como fuente secundaria potencial para Flandes, pero no expone una URL de descarga directa en su landing page (a diferencia del CSV de Bruselas o el PDF de AFTT) — requeriría investigación adicional para confirmar si el dataset es descargable de forma estable/programática.
**Estado:** verificado como "portal existe, sin URL confirmada" en la research de CLA-535 — no implementado, no bloqueante para el trabajo ya cerrado (RBFA/AFTT/Bruselas cubren la cadena actual).
**Pendiente:** revisitar solo si Verenigingsregister no es viable y se necesita una fuente alternativa para Flandes.

---

## Riesgos abiertos — Módulo Intelligence

### Llamadas directas a Gemini fuera de `GeminiService` y `env()` fuera de config (detectado en CLA-714)

**Estado:** RESUELTO por CLA-702 (2026-11-29, merge de `origin/main` en `feat/ai-observability`). Las cinco llamadas pasan ahora por `GeminiService::generateText()` (una sola ruta HTTP privada, timeout, un reintento, falla cerrada sin URL y sin `env()` fuera de config) y registran su consumo en `ai_usage_events`. Lo que queda de abajo es el historial del hallazgo. Migrarlos a `TextGenerationManager` (proveedor por tarea) sigue siendo opcional y por módulo.

- Cinco servicios arman su propia llamada HTTP a Gemini en vez de usar `GeminiService` (regla del módulo): `Modules/Intelligence/Services/MaterialIntelligenceService.php:26`, `Modules/Intelligence/Services/BudgetAssistantService.php:106`, `Modules/Intelligence/Jobs/GenerateBudgetSimulationJob.php:110`, `Modules/Performance/Services/TechnicianAnalysisService.php:42`, `Modules/Performance/Services/AuditProjectService.php:53`.
- Tres de ellos (`GenerateBudgetSimulationJob`, `TechnicianAnalysisService`, `AuditProjectService`) caen a `env('GEMINI_API_URL')` fuera de `config/`: con `config:cache` en producción ese `env()` devuelve `null` (CLA-532) y solo funciona por el `config('services.gemini.url')` previo o la URL fija.
- Ninguno pasa por los logs sin prompt ni por la configuración por tarea de `intelligence.ai`. Migrarlos a `TextGenerationManager` es un ticket aparte, por módulo, con sus tests.

---

## Riesgos abiertos — Módulo Cafca / ERP

### Dependencia de SQL Server legacy

**Riesgo:** El ERP SQL Server (192.168.254.102) es un single point of failure. Si no está disponible, las queries de Cafca fallan.
**Mitigación actual:** `MirrorProject` y otros modelos Mirror en MySQL son el fallback para queries analíticas (implementado en SAF-016 / CLA-51).
**Pendiente:** Ampliar el patrón de fallback a más controladores.

### IDs string sin validación de formato

**Riesgo:** Los IDs del ERP son strings pero no tienen formato documentado. Si cambian de formato, los joins entre tablas podrían fallar silenciosamente.
**Mitigación actual:** `trim()` en todos los modelos Cafca.
**Pendiente:** Documentar el formato esperado de los IDs del ERP.

### El login SQL Server de la app puede escribir en el ERP (CLA-838, 2026-12-16)

**Riesgo:** La app se conecta a SQL Server con el login `CAFCA`. En la base `CAFCA` (Electro Bertels) ese login tiene `SELECT`, `INSERT`, `UPDATE` y `DELETE` sobre `CAFCA.project` (`HAS_PERMS_BY_NAME`, comprobado el 2026-12-16). Es el mismo login de la conexión `sqlsrv` de Claesen, así que el ERP no está protegido a nivel de base: un bug, un `Model::insert`, un query builder o SQL crudo podría escribir en CAFCA, y `ReadOnlyTrait` solo bloquea `save`/`update`/`delete`/`create` de los modelos.
**Mitigación actual:** el espejo de Bertels (`bertels:sync-cafca-mirror`) solo emite `SELECT` con columnas explícitas, y un test falla ante cualquier sentencia que no sea `SELECT` en `sqlsrv_bertels`. Decisión del usuario (CLA-838): seguir con el login actual.
**Pendiente:** si se quiere protección real, pedir al DBA un login de solo lectura (`db_datareader` en `CAFCA` y `CLAESEN`) y configurarlo con `DB_USERNAME_SQLSRV_BERTELS` / `DB_PASSWORD_SQLSRV_BERTELS` (Bertels, sin cambiar código) y `DB_USERNAME_SQLSRV` / `DB_PASSWORD_SQLSRV` (Claesen).

---

## Riesgos abiertos — Módulo Website

### GitHub token expira o cambia permisos

**Riesgo:** `NotifyAstroFrontendJob` usa un token GitHub para `repository_dispatch`. Si el token expira, el webhook falla silenciosamente (el build de Astro no se actualiza).
**Mitigación actual:** El job loga el error, pero no hay alerta activa.
**Pendiente:** Añadir monitoreo de fallos del job `NotifyAstroFrontendJob`.

### Backfill de media pendiente en producción

**Riesgo:** Las conversiones WebP (WEB-005/WEB-006) requieren ejecutar `php artisan website:regenerate-media` en producción. Si no se ejecuta, las imágenes antiguas no tienen las nuevas conversiones.
**Estado:** Pendiente de ejecutar en producción.
**Acción requerida:**
```bash
php artisan website:regenerate-media
```

---

## Riesgos abiertos — Módulo FieldOps

### Alpine en 4 location-pickers — RESUELTO, ver CLA-506

**Estado (corregido, verificado 2026-09-20, CLA-506):** el riesgo descrito abajo (conservado como referencia histórica) ya no describe el código actual. Los 4 archivos — `complex-location-picker.blade.php`, `terrain-location-picker.blade.php`, `structure-location-picker.blade.php` y `electrical-board-location-picker.blade.php` — usan `@script`/`@endscript` con `Alpine.data(...)` registrado directo (sin `alpine:init`), el mismo mecanismo ya confirmado en vivo para `luminaire-frame-type-image-editor.blade.php` y `luminaire-frame-spatial-layout.blade.php`. El fix real llegó en el commit `32ef563` (CLA-342, "Electrical Board hereda coordenadas del padre..."), sin ticket dedicado ni mención en su mensaje de commit — por eso este documento quedó desactualizado y CLA-506 se abrió creyendo que el problema seguía vigente. Verificado por lectura completa de los 4 archivos (sin `@push('scripts')`, sin `@once`, sin `addEventListener('alpine:init', ...)` en ninguno) — no se hizo una nueva pasada de Selenium en vivo porque el patrón es idéntico, carácter por carácter, al ya verificado dos veces; se recomienda un click-through manual antes de tratarlo como blindado al 100%.

**Descripción original (histórica, ya no aplica):** `@push('scripts')`/`@once` + `document.addEventListener('alpine:init', ...)`, confirmado roto en vivo (Selenium) en `luminaire-frame-type-image-editor.blade.php` (CLA-278, commit `a935834`) y `luminaire-frame-spatial-layout.blade.php` (CLA-278, commit `9f2ef37`) — ambos quedaban inertes al llegar por click dentro del panel (`wire:navigate`), solo funcionaban con carga dura de la URL. `luminaire-type-gallery-selector.blade.php` se había auditado y confirmado que NO tenía este problema (usa `x-data="{...}"` inline).

### Acceso amplio de roles internos no-cliente a rutas genéricas de FieldOps — DESACTUALIZADO, ver CLA-364/369/377/496

**Estado (corregido 2026-08-28, CLA-496):** la descripción original de este riesgo (abajo, conservada como referencia histórica) predata `hasBroadAccess()` y ya no describe el mecanismo real. Desde CLA-364 (2026-08-08), `EnforceFieldOpsTenantAccess`/`FieldOpsTenantService::scopeForUser()`/`canView()` ya NO hacen un bypass total por "cualquier no-`client`" — el gate real es el permiso Spatie `fieldops.view-all-clients` (`hasBroadAccess()`): `technician` está scoped por diseño desde CLA-364 (necesita `fieldOpsClients` asignados en Filament); `super_admin`/`admin`/`financial_manager`/`hr_manager`/`viewer`/`project_manager` (este último por decisión explícita de CLA-377) mantienen acceso amplio de lectura a propósito.
**Gap real que sí existía y que CLA-496 cierra:** hasta CLA-496, ese mismo permiso amplio de *lectura* (`fieldops.view-all-clients`) era también, de facto, la única barrera para create/update/delete — no existía ninguna capacidad de escritura separada. CLA-496 introduce `fieldops.create`/`fieldops.update`/`fieldops.delete-infrastructure` (más `fieldops.media`/`fieldops.ai`, creados como fundación para CLA-498/CLA-502) sobre `Complex`/`Terrain`/`Structure`/`LuminaireFrame`/`Luminaire`/`ElectricalBoard`, vía una policy separada (`FieldOpsInfrastructurePolicy`) — `financial_manager`/`hr_manager`/`viewer` conservan la lectura amplia pero ya no pueden mutar infraestructura pese a tenerla.
**`ClientPortalInfrastructureController`** sigue exigiendo `isClientUser()` correctamente, sin relación con este cambio.

---

<details>
<summary>Descripción original (2026-08-07, desactualizada — conservada solo como referencia histórica)</summary>

**Contexto:** CLA-344/CLA-345 (auditoría de auth del Client Portal, 2026-08-07). `EnforceFieldOpsTenantAccess` hace bypass total de scoping por tenant para cualquier usuario autenticado sin rol `client` (`if (! $user || ! $this->tenants->isClientUser($user)) { return $next($request); }`). Esto significa que `/api/v1/fieldops/complexes`, `/terrains`, `/structures`, `/luminaire-frames`, `/electrical-boards`, `/clients` devuelven datos de **todos** los clientes sin scope a cualquier usuario interno (Safety PWA, Sport, backoffice), sin distinguir por permiso/rol específico.
**Decisión tomada:** no tocar — Safety PWA/Sport dependen legítimamente de ver todos los clientes en esas mismas rutas; forzar `scopeForUser` incondicional las rompería.
**Pendiente (fuera de alcance de CLA-344/345):** si en el futuro se requiere granularidad de permisos entre roles internos (ej. un `field_technician` no debería ver clientes fuera de sus asignaciones), es un rediseño de RBAC interno más amplio, no un fix puntual de FieldOps.

</details>

---

## Riesgos abiertos — Módulo Opportunities

### La ingesta de TED no filtra por país y su CPV matchea subárboles (CLA-608)

**Estado (2026-09-26):** verificado sobre 250 adjudicaciones reales en dev, todavía **sin arreglar**.

**Defecto 1:** `FetchTedNoticesJob` y `FetchTedAwardsJob` piden `buyer-country` como campo pero **nunca lo usan como filtro**. De 250 adjudicaciones ingeridas, solo **63 (25,2 %)** eran BE/NL/DE — el resto, de media Europa. Los tickets de los conectores declaran "BE+NL+DE".

**Defecto 2:** el `classification-cpv` de TED **matchea el subárbol del código**, no el código exacto (verificado: `45311000` devuelve `45311200`; `31000000` devuelve un aviso cuyos únicos CPV son aceleradores de partículas y tuberías). Consecuencia: de las 63 adjudicaciones BE/NL/DE, **45 (71 %) no contenían ningún código del alcance almacenado**. Los códigos padre del alcance dominan: `45310000` matchea 853 avisos frente a 19 del preciso `45316100`.

**Impacto:** todo lo que el módulo puntúa, cuenta o envía (scoring, digest, CLA-443) sale de una base que en tres cuartas partes es de otro mercado y donde el CPV no significa lo que el alcance dice. También explica el ruido que CLA-570 observó a ojo.

**Acción requerida:** el arreglo **necesita decisión** (hornea un mercado en la ingesta, o hay que elegir entre filtrar client-side / estrechar el alcance / filtrar solo en scoring). Opciones y evidencia en CLA-608, prioridad Urgent, Backlog.

**Consecuencia ya registrada:** no diseñar CLA-431 (Subcontract Intelligence) sobre CPV + ganador — CLA-607 midió que los ganadores de esos proyectos son electricistas competidores directos, no contratistas generales a los que aproximarse.

## Riesgos abiertos — Programa multiempresa (Electro Bertels)

> Hallazgos de la auditoría F0/P0 (2026-09-17). Diseño y secuencia: `docs/ai/adr-multi-organization.md`.
> **Regla de hierro:** hasta que la fase P5 (enforcement) esté completa y verificada, **no debe existir ningún usuario real de Electro Bertels**. Los riesgos 1 y 4 se materializan en el momento en que un usuario de Bertels recibe cualquiera de los roles actuales.

### 1. CRÍTICO — Los roles de Spatie son globales, así que un rol basta para entrar a Claesen

`config/permission.php` tiene `teams => false` y los permisos cuelgan de los roles. `User::hasPanelAccess()` decide el acceso al backoffice solo por rol (`super_admin`, `admin`, `financial_manager`, `hr_manager`, `viewer`), y `admin` arrastra `fieldops.view-all-clients`. Un usuario de Bertels con rol `admin` vería el panel de Claesen, `/api/v1/fieldops/*` completo, `/api/v1/safety/*` y `/api/v1/employees/*`.
**Control:** organización explícita en el usuario + `canAccessPanel`/`EnsurePanelAccess` por panel + middleware de organización en las rutas de los módulos de Claesen (fases P2/P5a/P5b).
**Mitigado por CLA-704 (2026-11-19) para usuarios con organización definida:** con `ORGANIZATIONS_ENFORCE` apagado (producción), `RequireOrganization` y `ClaesenAppAccess` ya rechazan (403 / sin token) a todo usuario cuya organización esté definida y no sea Claesen, tanto en los inicios de sesión de las apps de Claesen como en las rutas `organization:claesen`. Sigue abierto lo de abajo en «Residuales de CLA-704».

### 2. CRÍTICO — La API pública de Website no conoce el sitio

`/v1/website/projects`, `/categories`, `/years` y `/{slug}` devuelven todos los `website_projects` publicados, sin noción de sitio (verificado: no hay ninguna referencia a `site_id` en rutas, controlador, `PortfolioService` ni repositorio). Un proyecto de Bertels aparecería en la web de Claesen.
**Control:** `site_id` + rutas legacy ligadas explícitamente al sitio de Claesen (P3) antes de crear el primer proyecto de Bertels.

### 3. CRÍTICO — `Gate::before` concede todo a `super_admin`

`app/Providers/AppServiceProvider.php:46` devuelve `true` para cualquier ability. En Laravel 13, un valor no nulo en `Gate::before` **es** el resultado: ninguna policy puede denegar acceso cruzado a `super_admin`.
**Control:** frontera de organización antes del privilegio, y lista explícita de abilities de plataforma (P5c, decisión D5 del ADR).

### 4. CRÍTICO — Los destinatarios de notificaciones se eligen por rol global

Siete puntos sin filtro de organización: `MaintenanceRequestService.php:514`, `MaintenanceRequestAlertService.php:131`, `CheckSafetyComplianceCommand.php:32`, `ChecklistObserver.php:26`, `InspectionReminderService.php:39`, `InspectionController.php:138`, `CheckDeliverabilityAlertsCommand.php:156`. Datos operativos de Claesen llegarían por email y en la campana a usuarios de Bertels con esos roles.
**Control:** filtro por organización en cada consulta de destinatarios (P5d).

### 5. CRÍTICO — La publicación del sitio estático sigue teniendo un único webhook global

**Actualizado (CLA-548, 2026-09-18):** `website_publication_states` ya tiene `site_id` (`UNIQUE`) y `PublicationState::current(?int $siteId = null)` ya no usa `find(1)` — resuelve por `firstOrCreate(['site_id' => ...])`, default a Claesen. El riesgo real no está cerrado por esto: `config/static_site.php` sigue definiendo un único `webhook_url`/`webhook_secret` para toda la instalación, así que publicar un registro de Bertels seguiría reconstruyendo el sitio estático de Claesen — el estado ya es direccionable por sitio, pero el destino del webhook todavía no lo es.
**Control:** webhook y secreto por sitio, jobs con `siteId` explícito (F3/F4, según el ticket CLA-548 lo deja documentado como fuera de su alcance).

### 6. CRÍTICO — Media privada de FieldOps accesible solo con rol de panel

`GET /fieldops/media/{media}` está protegida por `auth` + `EnsurePanelAccess` (rol), sin comprobar propietario. Los ids son secuenciales.
**Control:** middleware de organización + resolución del propietario (P5b/P5c).

### 7. ALTO — `/api/v1/employees/*` solo exige `auth:sanctum`

**Preexistente, no introducido por el programa multiempresa:** cualquier token válido (incluido el de una cuenta `client`) puede leer horas, rankings y detalles de proyectos del ERP. Con usuarios de Bertels el alcance empeora.
**Control:** organización + rol en ese grupo de rutas (P5b). Conviene un ticket propio por ser un gap actual de Claesen.

### 8. ALTO — Otros vectores pendientes de cierre

- Los recursos Website (`ProjectResource`, `ConsultationRequestResource`) no declaran `canAccess()`: cualquier rol con panel edita proyectos públicos y leads (preexistente).
- El selector «Asignado a» de las solicitudes lista todos los usuarios de la base de datos.
- `AzureRoleService` asigna `viewer` como fallback, y `viewer` está en la lista de acceso al panel.
- `POST /v1/website/consultations` y `/contact-email` no tienen throttle ni antispam, y el segundo crea además un `Prospect` en el CRM de Claesen.
- Fuga de contexto entre jobs en workers de larga vida si `OrganizationContext` se registrara como `singleton` (el ADR lo fija como `scoped`).
- Viabilidad del doble panel (login compartido, callback de Azure, SPA entre paneles, middleware persistente de Livewire): requiere spike en P6.

### 9. MEDIO — Constraints y datos a revisar antes del enforcement

- `website_projects.slug` es único global: debe pasar a `UNIQUE(site_id, slug)`, junto con la regla `->unique()` y el auto-slug de `ProjectResource`.
- `WEBSITE_CONSULTATION_EMAIL` es un único destinatario global de avisos de lead.
- Los originales de media de Website viven en el disco `public`; el plan exige original privado y variantes publicadas para Bertels.
- `website_messages` no tiene ningún consumidor enrutado (`WebsiteController` no está en rutas): clasificado como **UNCERTAIN**, no se toca sin decisión.
- No hay MFA configurado en el panel (Filament 5 lo soporta de forma nativa); es gate previo al primer login real de Bertels.

---

## Deuda técnica

### ~~`OrganizationsSchemaTest` afirma que Website no tiene `site_id` — quedó desactualizado por CLA-547~~ RESUELTO (2026-09-18)

**Encontrado en CLA-549, corregido el mismo día por instrucción explícita del usuario, commit `00fc2f4`.** `Modules/Core/tests/Feature/OrganizationsSchemaTest::test_no_website_data_is_touched_by_this_migration` (CLA-458/P1, commit `4c3288a`) afirmaba `assertFalse(Schema::hasColumn('website_projects', 'site_id'))` (y lo mismo para `website_consultation_requests`) — cierto en P1, pero **CLA-547 (P3a) agregó exactamente esa columna** a ambas tablas sin que nadie actualizara este test, porque el cierre de CLA-547 solo corrió `Modules/Website/tests` + `ClaesenBaseline`, no la suite completa de `Modules/Core/tests` donde vive este archivo. Renombrado a `test_this_migration_never_added_an_organization_id_column_to_website` y las 2 aserciones sobre `site_id` invertidas a `assertTrue` (declarado); las 2 sobre `organization_id` se conservan sin cambios, siguen siendo ciertas (D3: nunca se agrega a tablas site-owned). Verificado: `OrganizationsSchemaTest` 14/14; `Modules/Core/tests` completo **158/158, 0 fallos** (antes 156/158 — el otro fallo, `AccessAnalyticsTest`/`ViteManifestNotFoundException`, se resolvió de paso al construir los assets de Vite en la misma sesión, `npm ci && npm run build`).

### `core:link-users-to-employees` nunca estuvo registrado como comando real (encontrado en CLA-459, 2026-09-18)

`Modules/Core/Providers/CoreServiceProvider.php::registerCommands()` no tiene auto-discovery de directorios — cada comando de consola debe listarse explícitamente en `$this->commands([...])`. Antes de CLA-459 esa lista solo tenía `QaResetEnvironmentCommand`. `LinkUsersToEmployeesCommand.php` (CLA-171, documentado en `CLAUDE.md` → "Sprint User Provisioning" con el comando `php artisan core:link-users-to-employees --dry-run`) **nunca se agregó a esa lista** — `php artisan list` confirma que no existe como comando invocable, desde que se creó. El backfill de producción documentado en `CLAUDE.md` nunca pudo haberse ejecutado tal como está escrito. Encontrado al registrar `BackfillUserOrganizationsCommand` (CLA-459) y verificar primero que el patrón de registro explícito seguía siendo necesario. **No corregido en CLA-459** (fuera de su alcance) — fix trivial: una línea en `registerCommands()`. Sin ticket todavía.

### ~~`env()` en runtime fuera de `config/*.php` — incompatible con `config:cache`~~ RESUELTO (CLA-532, 2026-09-09)

`deploy.sh` corre `php artisan optimize` + `config:cache`; cuando la config está cacheada Laravel **no parsea `.env`** en runtime y producción no exporta esas claves como variables de proceso PHP-FPM, así que todo `env()` en Services/Jobs/Commands/Providers/Blade devuelve su default o `null`. GO-C de CLA-530 confirmó efectos reales: `MAILING_DRIVER=saas`/`MAIL_TO_ADDRESS` ignorados (campañas envían de verdad, sin red de seguridad de destinatario), `AZURE_GROUP_*` colapsados a la clave `''` → todo usuario Azure sin roles previos cae a `viewer`, destinatarios Watchdog fijados a `gerencia@claesen.be`, y `MicrosoftGraphService::__construct` asignando `null` a `string $clientId` → `TypeError` no capturado por los `catch (\Exception)` de la cadena (500 tras persistir en el submit de consulta Website). **CLA-532** migra los usos con impacto a rutas `config()` cache-safe (`app.mailing_driver` fail-closed sin default, `mail.always_to`, `core.azure_role_mapping` null-safe, `performance.watchdog.*`, `website.consultation_notification_email`), añade un `SimulationMailer` explícito (cero HTTP, prohibido en producción), hace que Graph sin credenciales falle con `MailConfigurationException` (nunca `TypeError`) y garantiza HTTP 201 en el endpoint de consulta ante mala configuración. Fuera de alcance de CLA-532: una regla repo-wide que impida `env()` en runtime (los usos restantes — `FrontendRedirectService:48`, cadenas `GEMINI_API_URL` — degradan a un valor válido), y el `env()` de `NotifyAstroFrontendJob` (código muerto, `@deprecated`, no se despacha).

**Cierre (2026-09-09):** implementado en `d058c2b`, más `4511106` (colisión de un helper de test con el método `final TestCase::run()` de PHPUnit 12) y `047dc40` (visibilidad al boot de `MAIL_TO_ADDRESS`/`WEBSITE_CONSULTATION_EMAIL` — `.env.example` los ganó vacíos y CI copia `.env.example`→`.env`; fix solo en tests). Los tres en `release/laravel-13-rc1` por fast-forward. **CI certificada — run `34358992599` sobre `047dc40`**: `Static checks` + `Build front-end assets` success, `PHPUnit (PHP 8.4)` `1355 passed / 0 failed / 0 errors / 2 skipped`. CLA-532 resuelve el bloqueante de configuración de **CLA-530**; el staging sigue sin aprovisionar/certificar y su scheduler sigue STOPPED.

### ~~Casing inconsistente de los directorios de migración de módulo — CLA-527~~ RESUELTO (2026-08-30)

**Detectado en CLA-517, resuelto en CLA-527.** `FieldOps` y `Website` usaban `Database/{Migrations,Factories,Seeders}` (mayúscula) frente a los otros 9 en minúscula; `Safety` tenía además un `Database/Seeders/` residual con un `SafetyDatabaseSeeder` duplicado (stub muerto). CLA-527 renombró los 3 árboles a minúscula (`git mv`, ~96 renames, timestamps intactos → orden de migración idéntico), añadió los mapeos PSR-4 explícitos en `composer.json` (`Modules\FieldOps\Database\Factories\` etc. → rutas minúscula; namespaces `Database\` studly sin cambio), corrigió los 2 providers y 3 tests con rutas hardcodeadas, y borró el stub duplicado. Post-rename los 11 módulos son consistentes: el `auto-discover.migrations` (default nwidart, activo) encuentra a los 11 y el `loadMigrationsFrom` manual apunta a la misma ruta → el migrator deduplica, sin doble registro para nadie. Verificado: `migrate` completo 179 migraciones / 0 duplicados; autoload resuelve todas las clases `Database\*` desde las rutas minúscula. Consolidar a un único call site (quitar los 11 `loadMigrationsFrom` manuales o desactivar auto-discover) sigue siendo un refactor aparte, no hecho en CLA-527.

### Suite FieldOps amplia contaminada entre clases — RESUELTO, ver CLA-507

**Estado (corregido y verificado 2026-09-20, CLA-507):** el riesgo descrito abajo (conservado como referencia histórica) ya no describe el estado real. `--testsuite=Modules --filter=FieldOps` corre **540/540, 2218 assertions**, en 3 corridas seriales consecutivas (2 como root vía `docker exec` sin `-u`, 1 como `sail` vía el wrapper de Sail) — sin un solo fallo de `RoleAlreadyExists` ni de otro tipo. Los 28 archivos de test del módulo ya usan `Role::firstOrCreate(...)` (verificado por grep, cero usos de `Role::create(...)` sin protección) — este ítem del alcance original ya estaba resuelto antes de este ticket, probablemente de forma incremental en tickets posteriores a CLA-267 sin que se actualizara esta nota.

**Causa raíz real encontrada (no la que asumía el ticket):** no era contención de roles ni de `RefreshDatabase` — era que las corridas de `phpunit` vía `docker exec <container> ...` sin `-u sail` caen por defecto en `root` (la imagen no fija `USER`, verificado con `docker inspect`), mientras el proceso real de Laravel dentro del contenedor corre como `sail`. Un test que escribe a disco real durante una corrida como root deja directorios `root:root` bajo `storage/framework/testing/disks/`, que `sail` ya no puede borrar ni sobrescribir en una corrida posterior — permission-denied que parece intermitente. Se encontraron y limpiaron 2 directorios así (`local/2`, `public/luminaire-frame-types`) al iniciar este ticket. Fix real: siempre invocar `phpunit` como `sail` (`./vendor/bin/sail phpunit ...`, nunca `docker exec` a secas) — documentado en `docs/ai/testing-checklists.md`.

**Descripción original (histórica, causa raíz ya no vigente):** se asumía contención de `Role::create('super_admin')` sin protección (`RoleAlreadyExists`) más permisos incompatibles en `storage/framework/testing/disks`. En el hardening de CLA-267 la corrida amplia había terminado con 209 passed / 649 assertions y 93 fallos de esas dos familias.

Nota que sigue vigente: no pasar varios paths de test a `sail artisan test` en este harness — pueden ejecutarse como procesos separados contra la misma base MySQL `testing` y competir durante `RefreshDatabase`. Usar un único proceso con `--filter='(ClaseA|ClaseB)'` o ejecutar cada archivo de forma serial.

### Infraestructura del portal cliente pendiente

El roadmap maestro fija `client.claesen-verlichting.be` como hostname objetivo y descarta el typo previo `clent.claesen-verlichting.be`. El dominio todavía no está provisionado: antes del despliegue se deben verificar DNS, TLS, reverse proxy, redirects OAuth, CORS, cookies y `SANCTUM_STATEFUL_DOMAINS`. Ver `docs/ai/fieldops-maintenance-roadmap.md`; el portal no debe considerarse desplegable solo porque el aislamiento backend esté listo.

**Nota CLA-344/345 (2026-08-07):** confirmado que la cookie de sesión de Sanctum pertenece al dominio del backend, no al de cada frontend — `config/cors.php` permite varios orígenes de frontend contra las mismas rutas `api/*`/`v1/*` con `supports_credentials: true`. Una sesión creada en Safety PWA/Sport es válida para llamadas hechas desde el Client Portal. CLA-344 cierra el login (nadie puede autenticarse *directamente* en el Client Portal sin rol `client`), pero no aísla la sesión entre apps a nivel de cookie — eso requeriría dominios de backend separados por app, fuera de alcance actual. Tenerlo en cuenta al verificar `SANCTUM_STATEFUL_DOMAINS`/`SESSION_DOMAIN` antes del despliegue de producción.

### ~~Test roto: ClientPortalInfrastructureTest duplica código 'soccer' entre dos topologías~~ RESUELTO (CLA-528, 2026-08-30)

`test_client_portal_returns_only_the_members_authorised_topology_and_reduced_payload` llamaba a su helper `topology()` dos veces en el mismo test, y `topology()` creaba `TerrainType`/`StructureType` con `code` hardcodeado (`'soccer'`/`'conical'`) sin `firstOrCreate` — la 2ª llamada chocaba con el `unique` de `fo_terrain_types.code` (`UniqueConstraintViolationException`). CLA-528 lo corrigió: `TerrainType::firstWhere('code', 'soccer') ?? TerrainType::factory()->create(...)` (ídem `StructureType`) — reutiliza la fila de catálogo en la 2ª llamada, conservando la población completa de la factory en la 1ª. Verificado en la suite completa verde (1322/0/0/2).

### Tests de módulo Website inexistentes

Los módulos Safety y Mailing tienen suites de tests completas. El módulo Website no tiene tests Feature documentados en `Modules/Website/tests/`. Cualquier cambio en Website se valida solo manualmente.

### Cobertura parcial de tests en Intelligence

**Actualizado 2026-11-16 (CLA-694):** la nota anterior («Intelligence y Performance no tienen tests») quedó desactualizada: `Modules/Intelligence/tests/Feature/` tiene 23 archivos (motor de traducción, billing guardian, mirror sync, accesos, visión, imagen). Siguen **sin tests** `BudgetAssistantService`, `ProjectSimilarityService`, `MaterialIntelligenceService`, `GenerateBudgetSimulationJob` y `GeminiService::analyzeProject/analyzeEmployee/generateMediaMetadata` (solo mockeados desde otros módulos). Performance no se re-auditó.

**Actualizado 2026-11-20 (CLA-702/703):** `BudgetAssistantService`, `MaterialIntelligenceService::learn()`, `GenerateBudgetSimulationJob`, `TechnicianAnalysisService` y `AuditProjectService` ya tienen tests de su llamada a Gemini (camino feliz + fallback) en `Modules/{Intelligence,Performance}/tests/Feature/GeminiCallersTest.php`. `ProjectSimilarityService` sigue sin tests.

### IA: consumo, costo y residencia de datos (CLA-701, 2026-11-20)

- **`MaterialIntelligenceService::learn()` falla siempre**: `MirrorMaterial` no castea `tags` a array, así que guardar las etiquetas de la IA da «Array to string conversion» y `learn()` devuelve `false` (`intelligence:build-material-brain`). Preexistente, no corregido en CLA-702 (el test lo esquiva con una subclase).
- **Código sin llamadores:** `AuditProjectService` y `GenerateBudgetSimulationJob` no tienen ningún llamador ni dispatch. Se migraron a `GeminiService` igual; decidir si se borran.
- **Sin `GEMINI_API_URL` toda la IA de Gemini falla cerrada** (CLA-703, `2e1dedcc`): se quitó la URL fija de respaldo a `us-central1` del constructor de `GeminiService` (mandaba prompts a EE. UU. aunque CLA-576 movió Gemini a la UE). Sin URL configurada no sale ninguna llamada: se registra `missing_endpoint` y la función usa su fallback (traducción queda en `failed`). Antes de desplegar, confirmar que `GEMINI_API_URL` está definido en `shared/.env` de producción. La revisión nativa marcó este cambio de traducción como regresión (REG-001); **decisión del usuario (2026-11-20): se mantiene fallar cerrado para todas las funciones, traducción incluida**, sin respaldo a EE. UU.
- **RESUELTO (CLA-736, 2026-12-01) — Gemini de producción en Vertex AI UE:** hasta el 2026-11-30 `services.gemini.url` apuntaba a la Gemini Developer API (`generativelanguage.googleapis.com`, alias `gemini-flash-latest`) y faltaba la credencial de service account, así que ninguna llamada a Gemini obtenía token. Desde el 2026-12-01: `GEMINI_API_URL` → `europe-west1-aiplatform.googleapis.com/…/models/gemini-2.5-flash:generateContent`, credencial nueva de `gemini-vision-service@gen-lang-client-0849598291` en `shared/storage/app/private/credentials/gemini-service-account.json` (`www-data:www-data`, 640). Verificado: token, llamada real y fila `success` en `ai_usage_events`. **Ojo operativo:** los comandos `artisan` que tocan IA en producción se corren como `www-data` (`sudo -u www-data php artisan …`): con otro usuario la credencial no se puede leer y da `NO TOKEN`. **Antes del deploy de CLA-773** confirmar que el valor de producción sigue siendo exactamente la URL https de `europe-west1` (el código ahora falla cerrado). Pendiente aparte: Gemini 2.5 en Vertex puede retirarse (fuente no oficial dice 2026-10-20); si deja de responder, cambiar el modelo en la URL y revisar la lista permitida de CLA-714.
- **`ai_usage_events` crece sin poda**: una fila por llamada y por acierto de caché de traducción. Sin retención configurada todavía (pendiente para F4/F5).
- **El saldo de los proveedores no se puede leer por API**: Anthropic y OpenAI exponen gasto (Admin API, `cost_report` / `organization/costs`) pero no saldo; Gemini en Vertex es pospago (GCP Billing/Budgets). El «dinero disponible» de F3 será una estimación: presupuesto o cargas ingresadas a mano menos el consumo medido. Los créditos de Anthropic vencen al año de la compra.
- **Fallos silenciosos de visión:** `ClaudeVisionService` devuelve `unknown` tanto si no reconoce la luminaria como si falta la key, se acabó el crédito o la API falla. Desde CLA-703 el error queda en `ai_usage_events.error`, pero la PWA sigue sin distinguirlo.
- **Residencia UE:** la identificación visual va a la API directa de Anthropic (CLA-577, Backlog, decisión «Claude por API no debemos usarlo») y la generación de imagen de tipo de marco manda la foto del técnico a la API directa de OpenAI (`api.openai.com`, sin proyecto EU). Ninguna de las dos tiene residencia UE contractual hoy. **Desde el 2026-12-01 producción tiene `ANTHROPIC_API_KEY` y `OPENAI_API_KEY` cargadas** (confirmado por el usuario), así que esas dos funciones están activas y mandan fotos fuera de la UE mientras CLA-577 siga abierto.

### Resend instalado pero no usado

`resend/resend-laravel ^1.1` está en `composer.json` pero `SaaSMailer` (que debería usarlo) es un stub vacío. La dependencia está preparada para MAI-026.

### Filament Cluster de Website en app/ en lugar de módulo

Los resources de Website (`ConsultationRequestResource`, `ProjectResource`) están en `app/Filament/Clusters/Website/` en lugar de dentro del módulo `Modules/Website/`. Inconsistencia arquitectónica menor.

---

---

### La media del sitio se publica con una URL que puede no ser alcanzable (CLA-611, 2026-10-04)

`GET /v1/website/media/slots` sirve **URLs absolutas** construidas desde `APP_URL` (el
`AppServiceProvider` reescribe `filesystems.disks.public.url` con `rtrim(config('app.url')).'/storage'`).
Dos consecuencias, ambas comprobadas:

1. **`php artisan storage:link` es obligatorio en cada despliegue.** `public/storage` no existe por
   defecto y está gitignoreado, así que un worktree o un servidor recién clonado no sirve **nada** bajo
   `/storage/…`: la URL responde **403** y el build del sitio se cae. Las **conversiones** viven ahí
   (son públicas; el original sigue en el disco `local` y **también** responde 403, que es lo correcto).
   Ya está agregado a `levantar-servidores.sh`; en producción tiene que correr igual.
2. ~~**`APP_URL` tiene que ser el host público real.**~~ **RESUELTO (2026-10-04).** Era el mismo
   patrón que ya rompió producción una vez (`fieldops-decisions-log.md`, CLA-444): servir una URL
   absoluta derivada de `APP_URL` cuando el `APP_URL` interno no coincide con el dominio público. Ojo
   con el detalle que costó encontrar: pasar `APP_URL` como variable de entorno del contenedor **no
   alcanza** en este montaje — en el contexto HTTP gana el `.env` (medido con dos `Host` distintos).

   **Decisión: `GET /v1/website/media/slots` toma el origen de la request** (`getSchemeAndHttpHost()`),
   no de `APP_URL`, y la respuesta lleva **`Vary: Host`** porque el cuerpo cambia según el host y el
   endpoint se sirve `public, max-age=60`. La ruta sigue saliendo del disco (`/storage/…`), así que el
   `storage:link` sigue siendo la única fuente de verdad del layout. `APP_URL` **sigue importando**
   para otras URLs absolutas (enlaces de correo, reseteo), solo que ya no para esta superficie.

   Verificado de punta a punta con el `--check` del sync del sitio: los 7 slots se descargan y se
   validan (`checksum, dimensions, format`).

### Los tests usan `Storage::fake('public')` y no ejercen el disco real

`MediaSlotsApiTest` falsea el disco público, así que un `storage:link` faltante o una `APP_URL`
equivocada **no** fallan en la suite: el test pasa y el consumidor real no puede bajar el archivo. Fue
exactamente lo que pasó. La verificación válida es externa (el `--check` del sync del sitio, que
descarga de verdad) y por eso se corre contra el servidor levantado.

### El panel se sirve con `php artisan serve`, que atiende una petición por vez (2026-10-04)

No es un problema de producción —ahí va nginx + php-fpm— pero sí del entorno donde se prueba y se
muestra el panel, y se midió: **10 peticiones en paralelo a `/bertels/login` tardaban 6,37 s**, o sea
10 × 0,64 s exactamente en serie, con **un solo** proceso `php -S`. Una página del panel pide decenas
de assets, así que el navegador espera en fila y termina expirando; y una única petición que un cliente
abandona deja el proceso atascado (se lo vio en estado `R`) y el panel **entero** sin responder, ni
siquiera `/login`.

Mitigado en `levantar-servidores.sh` pasando **`PHP_CLI_SERVER_WORKERS=4`**: `php -S` hace fork y la
misma prueba baja a **3,97 s** (no 4× menos, porque hay contención de base de datos, pero una petición
trabada ya no bloquea a las demás). **Los worktrees nuevos no lo traen**: si el panel se siente lento o
se congela, es esto antes que el código.

Lo que lo resuelve de raíz es servir con **nginx + php-fpm**, que es el stack real de Sail. No se hizo:
las imágenes disponibles en esta máquina son sólo `sail-8.x/app` (la de PHP), y la de nginx requiere un
`pull` que no se intentó.

### La landing de Bertels necesita su ruta de intake en nginx antes de publicarse (CLA-705) — DESPLEGADO (2026-11-19)

**Desplegado el 2026-11-19.** Laravel: PR #86 (`c3cdb469`). nginx en `sbapu03` (192.168.60.10, el host
del túnel; el upstream quedó como viene, `127.0.0.1:9443`): `conf.d/electrobertels-intake-upstream.conf`,
`snippets/electrobertels-intake-location.conf` y el `include` en el server 443 de
`sites-available/electrobertels.be.conf`. Landing: commit `510b44a` (PR electrobertels#1, `7f8fa44f`).
Backups en `/root/backups/cla-705/2026-11-19/` (vhost y `landing/`). Envío real de prueba: 201, CR-000002,
visible en el panel de Bertels y acuse recibido. Lo que sigue abajo describe el diseño y queda como
referencia para un rollback o un host nuevo.

**Corrección (2026-11-19):** la versión anterior de esta entrada pedía CORS en
`backend.claesen-verlichting.be`. Ese host **ya no se usa** y `backoffice.claesen.local` no es
accesible desde internet: los frontends públicos llegan a Laravel por el **túnel** existente.

La landing (`cubanote816/electrobertels`, servida en producción desde `192.168.60.10`) envía el
formulario al **mismo origen**: `POST /intake/consultations`. nginx de ese sitio reenvía solo ese
POST al backoffice, fija `site=electro-bertels` y descarta los parámetros, cookies y credenciales del
visitante. No hay CORS. Fragmentos versionados en `infrastructure/nginx/electrobertels/`
(`intake-upstream.conf` en `http {}`, `intake-location.conf` en el `server` HTTPS), probados en un
nginx temporal (solo POST, 413 sobre 64k, 404 para todo lo demás, `X-Forwarded-For` reemplazado,
límite por IP en el borde).

Riesgos que quedan para el deploy:

1. **El upstream depende del host.** El fragmento apunta al túnel en `127.0.0.1:9443`, que es como
   llega `sbapu03`. Si la landing la sirve `192.168.60.10`, hay que confirmar antes cómo llega ese
   host al backoffice. Si Laravel no ve la conexión desde `127.0.0.1` (`trustProxies` en
   `bootstrap/app.php`), ignora `X-Forwarded-For` y **todos los visitantes comparten un único cupo**
   de 10/min. El `limit_req` del fragmento mantiene un límite por IP en el borde igual.
2. **Orden de deploy:** primero Laravel (guard `EnsureRequestedSiteResolved` + acuse), después
   nginx, después la landing. La landing publicada sin la ruta de nginx muestra el error con teléfono
   y correo, pero no registra la consulta.
3. **Consentimiento:** `contact_consent_version` no está configurado en producción, así que no se
   exige. Cuando el cliente entregue el texto legal, registrar la versión **solo** con la landing ya
   preparada para mostrarlo y enviarlo; si no, todo envío da 422.

4. **RESUELTO en CLA-706:** `site[]=x` → 400, `/contact-email` con el guard, idempotencia por sitio.
   Texto original: **Selector malformado (CLA-706, aparte):** `?site[]=x` hace que `ResolveRequestSite` responda 500
   en toda la API pública. No guarda nada ni cae a Claesen, y desde la landing no se puede provocar
   porque nginx reemplaza la query. Decisión del usuario: ticket aparte. CLA-706 también recoge
   `/contact-email`, que no tiene el guard, y la caché de idempotencia, que no separa por sitio.

Runbook: `docs/ai/production-readiness.md` → *Electro Bertels: intake de la landing (CLA-705)*.

### El sitio necesita su origen en CORS ~~y el de producción falta confirmar~~ (2026-10-04) — RESUELTO

El formulario de contacto vive en **otro origen** que la API, así que sin su origen en
`config/cors.php` el **navegador bloquea cada envío** con `Failed to fetch` — mientras el endpoint
responde **201 a `curl`**, porque `curl` no aplica CORS. Ese contraste es lo que hacía invisible el
problema desde la terminal: se comprobó con un navegador real, desde dos orígenes, y el diferencial
fue concluyente (8080 bloqueado, 5173 con 201).

**RESUELTO (2026-10-04)**: el dominio de producción quedó **confirmado por el usuario** como
`https://www.electrobertels.be`. Al verificarlo apareció un hueco que no se veía: con
`Origin: https://electrobertels.be` —el dominio **sin `www`**— la respuesta **no** traía cabecera CORS
(el `www.` sí, y el preflight daba 204). Es el mismo sitio, así que si alguien entra sin `www` y el
sitio no redirige, el formulario falla con «Failed to fetch» exactamente igual que antes. Se agregaron
**los dos** orígenes a `config/cors.php` y ahora ambos devuelven `Access-Control-Allow-Origin`.

**La señal para diagnosticar esto rápido, y quedó escrita**: `curl` funciona y el navegador no. Es
CORS, no el endpoint — `curl` no aplica CORS. Cualquier API consumida desde otro origen se verifica
**con navegador**, nunca sólo con `curl`.

### La suite no puede correr sobre una base de datos vacía — **causa encontrada** (2026-10-04 → 2026-10-07)

**Actualización 2026-10-07: es una carrera entre worktrees que comparten la base de tests.**
Reproducido en vivo, con evidencia, y con la hipótesis anterior corregida:

| Evidencia | Medición |
| --- | --- |
| Base de tests del worktree de KNX | `/home/totti/claesen/electrobertels-knx-api/phpunit.xml:40` → `DB_DATABASE=claesen_analytics_web_testing` — **la misma del trunk** |
| Procesos vivos en ese contenedor al momento del fallo | **dos** `php artisan test` a la vez (85 s y 45 s de antigüedad) |
| Mi corrida de `WebsiteSettingsPagesTest` con esos procesos vivos | `1824 Failed to open the referenced table 'roles'` — **idéntico al reporte original** (12 fallos) |
| Estado de la tabla durante el fallo | `roles` **existe**, `ENGINE=InnoDB`, 0 filas — o sea, no era «no existe» |
| La misma corrida después de que esos procesos terminaron | `14 passed / 4 failed` — **el fallo de base desapareció**, y los 4 restantes eran errores reales de mi código |

**El mecanismo:** `RefreshDatabase` corre `migrate:fresh` **una vez por proceso**, y eso **dropea todas
las tablas** de la base de esa conexión. Con dos procesos sobre la misma base, uno dropea `roles`
mientras el otro agrega la clave foránea de `model_has_roles` hacia ella. El `1824` no dice «no
existe», dice *«no puedo abrirla»*: exactamente lo que se ve cuando la tabla está siendo dropeada o
recreada en ese instante.

**Por qué el reporte decía «falla siempre» y a mí no me reproducía:** no dependía de la máquina, sino
de si había **un vecino migrando**. Quien corre la suite mientras otro worktree la corre recibe encima
un `migrate:fresh` ajeno; quien corre solo, nunca lo ve. Las verificaciones «limpias» del 2026-10-06
pasaron porque en ese momento nadie más estaba migrando, y la regla que usé entonces —comprobar que no
hubiera tests corriendo **antes** de correr los míos— es justamente la que lo evita.

**La corrección:** el fallo **era del entorno y no del código**, como se concluyó; lo que estaba mal
era la **causa** hipotetizada (un diccionario corrupto del volumen de Sail). Era concurrencia sobre una
base compartida.

**La regla práctica, para la próxima vez:** antes de creerle a un fallo de base en esta máquina, mirar
si **otro worktree está testeando**:

```sh
for c in $(docker ps --format '{{.Names}}'); do
  echo -n "$c: "; docker exec "$c" sh -lc 'ps -eo args | grep -c "[a]rtisan test"' 2>/dev/null || echo "-"
done
```

Si hay alguno, esperar y reintentar. El arreglo de fondo —que **no** se aplicó porque vive en otro
worktree, no en este repo— es que cada worktree use **su propia base de tests**, o que las corridas se
serialicen. Mientras tanto, un `1824` acá significa «hay otro proceso migrando», no «el repo está roto».

Lo que se midió el 2026-10-06, y sigue siendo válido (no era concluyente porque en ese momento no
había ningún otro proceso migrando, que es justamente la condición que lo dispara):

| Prueba | Comando | Resultado |
| --- | --- | --- |
| Base descartable limpia, `APP_ENV=testing` | `php artisan migrate:fresh` | **EXIT=0** · `create_permission_tables … DONE` |
| Base de tests real (`claesen_analytics_web_testing`) | `php artisan migrate:fresh` | **EXIT=0** · idem |
| **Cero tablas** + suite | `db:wipe` → `php artisan test tests/Feature/SiteSettingsPageTest.php` | **6 passed (21 assertions)**; `RefreshDatabase` migró desde cero |

`roles` / `model_has_roles` / `role_has_permissions` quedan `ENGINE=InnoDB` correctos. Servidor: MySQL
**8.4.8**, `lower_case_table_names=0`, `foreign_key_checks=1`, `sql_mode` sin nada inusual.

**Hipótesis que quedó descartada, y se deja escrita porque era plausible:** el `1824` de MySQL es
*«no puedo **abrir** la tabla padre»*, no *«no existe»* → se imaginó un diccionario de datos corrupto
en el **volumen local de Sail** (un `roles` a medio crear por una migración abortada). La lectura del
error era correcta; la causa, no: ver la actualización del 2026-10-07 arriba.

**Consecuencia, y es la parte que importa:** el fallo era **del entorno, no del código**. Lo confirma
que el CI ya tenía el paso correcto desde antes — `.github/workflows/tests.yml:105-106` corre
`php artisan migrate --force --no-interaction` (comentario: *«Proves migrate-from-zero»*) sobre un
servicio `mysql:8.4` limpio (`tests.yml:36-39`). **Por eso no se agrega un paso de CI: ya existe.**

**Lo que sí quedaba flojo, y queda anotado:** el CI **no corrió nunca sobre la punta actual de
`electrobertels/trunk`** (los últimos runs son del 2026-09-23 y la rama está 24 commits adelante de
`origin`). La guarda existía; nadie la había ejercitado sobre este código.

**Y el enmascaramiento que hay que recordar, porque es reutilizable:** `RefreshDatabase` **no vuelve a
migrar** si la base ya existe. Una suite verde **no prueba** que un checkout limpio arranque; sólo lo
prueba una base vacía. Cualquier verificación de tipo «instalación limpia» tiene que partir de cero.

El reporte original, tal como se registró el 2026-10-04:

Reproducible y determinista: `php artisan migrate:fresh` contra la base de tests **falla siempre** en
`2026_01_28_093946_create_permission_tables`, con

```
SQLSTATE[HY000]: General error: 1824 Failed to open the referenced table 'roles'
… alter table `model_has_roles` add constraint `model_has_roles_role_id_foreign`
  foreign key (`role_id`) references `roles` (`id`) on delete cascade
```

Es decir: la migración **no encuentra la tabla `roles` que ella misma acaba de crear** unas líneas
antes. La creación está normal (`bigIncrements('id')`, `name`, `guard_name`, `timestamps()`, un
`unique`), `config('permission.table_names')` tiene los cinco nombres correctos, no hay caché de
config, y no existe otra migración que toque `roles`. **No encontré la causa.** *(Superado el
2026-10-07: era una carrera por base compartida — ver arriba.)*

**Por qué importa**: mientras la base de tests ya existía, `RefreshDatabase` no volvía a migrar y
todo pasaba; el problema aparece **desde cero**, o sea en una máquina nueva, en CI, o en cualquier
instalación limpia. El mismo día esto bloqueó la verificación de un cambio en la pantalla de ajustes:
los 8 tests del archivo fallaban con **0 aserciones** (fallo de `setUp`, no del código).

**Ojo con el diagnóstico fácil**: primero lo atribuí a una carrera entre dos procesos migrando a la
vez (había abortado una corrida). Al repetirlo limpio, falla igual. **No es una carrera.**

**Trabajo relacionado que quedó sin shippear por esto**: la edición de `opening_hours` como
`Repeater` (un día por fila, con `Select` de los cuatro días que el contrato acepta y `Toggle` de
cerrado). Estaba escrito y su test corregido — el fracaso anterior era **del test**, que metía a
propósito un día inválido y la validación del `Select` abortaba el guardado entero, correctamente —
pero sin poder correr los tests no se puede afirmar que la pantalla renderice ni que guarde bien, así
que se revirtió. Mejor un campo JSON incómodo que una pantalla rota.

**Resuelto el 2026-10-06:** el `Repeater` está implementado y verificado —tests, **navegador real**
(Playwright contra el panel) y el juez del sitio `--surface=settings --check`→ en la misma unidad de
trabajo en que se corrigió este registro. Ver `odd/tasks/site-settings-screen-forms.md`.

## Riesgos abiertos — Programa multiempresa Electro Bertels

### El aviso interno no se puede entregar sin credenciales de Microsoft Graph (2026-10-06)

**Qué:** el destinatario del aviso interno ya está puesto por sitio (`sites.mail_notification_email`,
migración `2026_10_06_120000`), pero **ninguna** entrega de correo de consultas llega: las filas de
`website_email_deliveries` quedan en `failed` con
`[Modules\Mailing\Exceptions\MailConfigurationException] delivery attempt failed.`

**Por qué:** las mails de consulta salen por el mailer **nombrado** `microsoft-graph`
(`SendConsultationEmailJob`: `Mail::mailer('microsoft-graph')->send(...)`), **no** por el mailer por
defecto. En este entorno `mail.mailers.microsoft-graph.{client_id,tenant_id,client_secret}` están
**vacíos** (comprobados como booleanos, sin leer valores), así que `MicrosoftGraphService` lanza
`MailConfigurationException`.

**Mailpit no participa de ese camino.** Los códigos de MFA sí llegan a `localhost:8025` porque salen por
el mailer por defecto (SMTP). Levantar Mailpit no arregla esto, y su ausencia tampoco lo causaba.

**Es deliberado y preexistente**, no un defecto nuevo: `ConsultationEmailDeliveryTest` afirma
exactamente este comportamiento con credenciales sin configurar, y el job registra **solo el nombre de
la clase** de excepción (nunca `getMessage()`, que puede devolver el payload de Graph con direcciones).

**Medido:** un POST real a cada sitio (201) crea **dos** filas de entrega por lead —antes del cambio del
destinatario, una sola, porque el aviso interno se omitía— y las dos quedan `failed` tras 2 intentos con
Mailpit levantado. La causa es la credencial ausente, no el buzón y no el destinatario.

**Qué NO se hizo:** configurar credenciales (no existen en este entorno y es una decisión de negocio u
ops), y no se tocó el mailer por defecto. Es la misma decisión externa que este documento ya lista para
F4 (identidad remitente y proveedor de correo de Bertels, tenant de Microsoft 365) y no se resuelve
desde el repo.

**Consecuencia para el cierre de F4:** poner el destinatario era necesario y **no suficiente**. Hasta que
existan credenciales, el aviso interno no llega a nadie en ningún entorno sin ellas.

### Un test de media estaba acoplado a `APP_URL` sin puerto — RESUELTO (2026-10-06)

**Qué:** `Modules/Website/tests/Feature/MediaSlotsApiTest` falla con
`Failed asserting that 'http://localhost:8004/storage/…' starts with "http://localhost/storage/"`. El
test hace una request **relativa** (`getJson('/v1/website/media/slots')`), así que Laravel le antepone
`config('app.url')`; el endpoint construye la URL desde el host de la request —que pasa a ser ese— y la
aserción la compara contra `http://localhost/storage/` **hardcodeado**. Con `APP_URL` sin puerto pasa;
con puerto, falla.

**Medido, no razonado:** la única variable que cambié fue `APP_URL`. Con `http://localhost:8004` (el
del contenedor) → **1 fallo**; con `http://localhost` → **8/8 passed**. El `.env` del disco dice
`http://localhost` (mtime del 2026-09-28): **el puerto lo aporta el entorno del contenedor**, no el
repo.

**Por qué es un riesgo:** la suite del trunk **no está verde en el entorno que el equipo usa**. Un
fallo permanente y conocido es exactamente el ruido donde se esconden los fallos reales — la misma
familia de problema que enmascaró el bloqueante de base vacía: el verde dependía del entorno y no del
código.

**Resuelto (2026-10-06, `a9b8dfd`), con el GO del usuario:** la request del test ahora **nombra su
propio host** —como ya hacía su test hermano `test_the_media_url_origin_follows_the_request_host`—, así
que la aserción es autocontenida y no afirma nada sobre `APP_URL`. **Verificado en las dos
condiciones**: 8/8 con el `APP_URL` del contenedor y 8/8 con `APP_URL=http://localhost`.

**Lección que queda**: un test que arma una request **relativa** hereda `config('app.url')` como host,
así que cualquier literal de host en sus aserciones lo ata al entorno. Si el host importa, se escribe
explícito en la request.

### Acceso al panel: usuarios con `organization_id` nulo (CLA-611, 2026-09-29)

**Qué:** `User::canAccessPanel()` rechaza en el panel `admin` a un usuario cuya organización
esté definida y no sea la de Claesen. Un usuario con `organization_id` **nulo** sigue
admitido, porque así están los usuarios sembrados (`DatabaseSeeder` nunca lo asignó) y
porque los anteriores a P2 también lo están.

**Por qué es un riesgo:** nulo es "sin organización conocida", no "de Claesen". Un usuario
de otra organización con el campo sin rellenar entraría al panel de Claesen. Hoy no existe
ninguno (ADR D10), y el alta de un usuario de Bertels define su organización primero.

**Mitigación existente:** `php artisan core:backfill-user-organizations --apply` (F1/P2 del
programa) asigna a Claesen todo usuario sin organización; es idempotente y tiene `--dry-run`
por defecto. Debe ejecutarse antes de que exista el primer usuario real de Bertels.

**Qué NO se hizo:** cerrar el caso nulo en el código. Habría dejado fuera al equipo actual
en cualquier entorno recién sembrado, que es un fallo peor que el que se estaba arreglando.

### Residuales de CLA-704 — usuarios de Electro Bertels antes de P5 (2026-11-19)

**Mitigado:** el riesgo de que un usuario de Bertels alcance las APIs de Claesen con el flag apagado (inicio de sesión y rutas `organization:claesen`; ver riesgo 1 y `docs/ai/module-contracts.md` → Core). Quedan:

1. **Un usuario con `organization_id` nulo sigue pasando** `RequireOrganization` y `ClaesenAppAccess` mientras `ORGANIZATIONS_ENFORCE` esté apagado (es el estado de los usuarios sembrados y anteriores a P2). Un usuario de Bertels creado desde `/bertels` > Users siempre lleva la organización de Bertels, pero uno creado por otra vía sin organización entraría a Claesen. **Control:** `core:backfill-user-organizations --apply` y, en P5, activar el flag.
2. **La cookie de sesión del backoffice es compartida entre los paneles** (misma app y mismo dominio): una sesión iniciada en `/bertels` viaja también a las rutas de Claesen. La frontera depende de `canAccessPanel`/`EnsurePanelAccess` y de `organization:claesen`, no de la cookie; un grupo de rutas de Claesen sin ese middleware sería alcanzable con sesión de Bertels.
3. **Pendientes de producto, fuera de CLA-704:** viewer de solo lectura (`viewer` y `admin` de Bertels hoy ven lo mismo), acceso de usuarios de Bertels a KNX, activar `ORGANIZATIONS_ENFORCE`, y confirmar el grupo de Azure de Bertels (hasta entonces las cuentas `@electrobertels.be` se crean a mano desde Users).

### Modelo Gemini retirado y payload de Gemini 3 (CLA-729, 2026-12-01)

Vertex figura como retirando `gemini-2.5-flash` y `gemini-2.5-pro` el 2026-10-20, pero producción los usa en `europe-west1` y responden (CLA-736, verificado 2026-12-01). CLA-729 adapta el payload en `GeminiService` según el modelo que llama (Gemini ≥ 3: `thinkingLevel: MINIMAL`, sin `temperature`; 2.x igual que antes), así que para los llamadores de `GeminiService` el cambio de modelo, cuando haga falta, es solo de configuración. **No** lo es para la extracción de `opportunities:evaluate`: `GeminiStructuredClient` va directo por `VertexGeminiHttp` (excepción aceptada en CLA-773, seguimiento CLA-779) y no pasa por el ajuste de payload de CLA-729, así que un modelo ≥ 3 ahí hay que validarlo aparte.

- **Quién decide el modelo:** `GEMINI_API_URL` fija host y región (sin endpoint por defecto, CLA-703) y el modelo de las funciones que usan `generateText()`. Las tareas de `TextGeneration` (p. ej. el resumen de hot leads de CLA-715) usan su propio modelo (`AI_DEFAULT_MODEL` o el de **AI providers**) sobre ese host.
- **Disponibilidad:** `gemini-3.5-flash-lite` no figura en `europe-west1` (solo `global` y multirregiones `us`/`eu`). Por eso `AI_DEFAULT_MODEL` sigue en `gemini-2.5-flash`: con 3.5-flash-lite por defecto, las tareas de `TextGeneration` pedirían en producción un modelo que la región no ofrece. Mover `GEMINI_API_URL` a otra región o a `global` para usarlo **no es una opción**: la regla 16 exige exactamente `europe-west1` (residencia UE), `opportunities:evaluate` se niega a despachar con cualquier otra URL y una región Google distinta solo deja advertencias en el resto de los llamadores. Mientras `europe-west1` no lo ofrezca, 3.5-flash-lite no se usa.
- **Cuando 2.5 deje de responder:** cambiar el modelo en `GEMINI_API_URL` (sin tocar host ni región: sigue siendo exactamente `europe-west1`) **y** `AI_DEFAULT_MODEL` (y las tareas guardadas) a un modelo que `europe-west1` ofrezca, agregándolo a la lista elegible si hace falta. El payload se adapta solo **en los llamadores de `GeminiService`**; la extracción de Opportunities (`GeminiStructuredClient`, CLA-779) usa la misma URL con su propio payload fijo, así que antes de pasar `GEMINI_API_URL` a un modelo ≥ 3 hay que validar esa extracción aparte.

### Meilisearch en producción sin verificar ni documentar (CLA-784, 2026-12-03)

La búsqueda de la documentación (épica CLA-717: `docs:index-chunks`, CLA-784/785) usa Meilisearch, pero en producción el servicio nunca se documentó: solo existe como unidad de systemd instalada a mano, vigilada por `infrastructure/scripts/monitor.sh` y con su archivo `/etc/meilisearch.env` respaldado por `infrastructure/scripts/backup-files.sh`. No consta en `deploy.sh`, `production-inventory.md` ni en ningún runbook.

Antes de indexar en producción, alguien con acceso al servidor debe confirmar y anotar aquí:

- que el servicio corre, y su versión (desarrollo usa `v1.34`, fijada en `compose.yaml`);
- que tiene una master key, y que la app usa una clave de API con permisos mínimos (`MEILISEARCH_KEY`), no la master key;
- que escucha solo en la red interna o en `localhost`, nunca en público;
- dónde están sus datos y si el backup los cubre.

Sin `MEILISEARCH_HOST` configurado, la app no cambia: solo los comandos `docs:index-chunks` y la búsqueda de guías avisan que falta.

**Versión exacta (CLA-801, 2026-12-07).** Los datos de Meilisearch solo abren con la versión del motor que los escribió. En dev, el tag `v1.34` pasó a bajar 1.34.3 y el contenedor dejó de arrancar con datos de 1.34.1 ("Your database version (1.34.1) is incompatible with your current engine version (1.34.3)"). `compose.yaml` fija ahora `v1.34.1`. Lo mismo aplica a producción: actualizar Meilisearch exige un dump y su importación, no solo cambiar el binario.

### Embeddings de las guías en Vertex: retención de datos y retiro del modelo (CLA-788, 2026-12-05)

La búsqueda híbrida de las guías (CLA-786) manda a Vertex, cuando `DOCS_SEARCH_EMBEDDINGS` está encendido, el texto de las guías al indexar y la pregunta del usuario en cada búsqueda. Hoy está **apagada en producción**. Esto es lo que dice Google, revisado el 2026-12-05 en la documentación oficial:

- **Entrenamiento:** Google no usa nuestros datos para entrenar ni ajustar modelos sin permiso previo ([zero data retention](https://docs.cloud.google.com/gemini-enterprise-agent-platform/resources/zero-data-retention), "Training restriction").
- **Residencia:** las llamadas al endpoint regional `europe-west1` se procesan dentro de la UE; `text-multilingual-embedding-002` figura con procesamiento en la región multirregional UE ([data residency](https://docs.cloud.google.com/gemini-enterprise-agent-platform/resources/data-residency)). Los endpoints `global` no garantizan residencia: el código ya los rechaza (solo acepta `europe-west1`).
- **Registro por abuso:** para modelos de Google, si los clasificadores automáticos detectan actividad sospechosa, Google puede guardar los prompts hasta 90 días, en la región del proyecto, y empleados autorizados pueden revisarlos. Aplica a clientes con los términos online de Google Cloud; los clientes con un Cloud Master Agreement están exentos por defecto ([abuse monitoring](https://docs.cloud.google.com/gemini-enterprise-agent-platform/models/abuse-monitoring)). La página no dice explícitamente si los modelos de embeddings entran en el alcance: **hay que confirmarlo con Google o con el contrato antes de encender la función.**
- **Caché implícita:** está documentada para modelos Gemini (en memoria, borrada en ≤ 24 h; caché durable desactivable). No se menciona para los modelos de embeddings. Si se quiere retención cero, un administrador (`roles/aiplatform.admin`) puede apagar la caché del proyecto con `disableCache` ([zero data retention](https://docs.cloud.google.com/gemini-enterprise-agent-platform/resources/zero-data-retention), "Control data caching").
- **Registro de pedidos y respuestas:** viene apagado por defecto y debe seguir apagado.
- **Retiro del modelo:** Google lista `text-multilingual-embedding-002` como modelo heredado que **se retira el 1 de abril de 2027** ([data residency](https://docs.cloud.google.com/gemini-enterprise-agent-platform/resources/data-residency)). Sus reemplazos (`gemini-embedding-001`, `gemini-embedding-2`) tienen compromiso de procesamiento en la UE. **Desde CLA-792 (2026-12-05) el modelo por defecto es `gemini-embedding-001`** a 768 dimensiones: Google lo retira "no antes del 20 de mayo de 2028" ([model versions](https://docs.cloud.google.com/gemini-enterprise-agent-platform/models/model-versions)), acepta un solo texto por pedido (el cliente manda uno por llamada) y hay que normalizar sus vectores reducidos (el cliente lo hace). `gemini-embedding-2` se descartó porque Google solo lo documenta en endpoints globales y multirregionales, y el cliente solo acepta `europe-west1`. Falta confirmar con una llamada real que `gemini-embedding-001` se sirve online en `europe-west1` (Google documenta su servicio por lotes ahí) y verificar el precio antes de cargarlo. Cambiar de modelo obliga a reconstruir el índice (`docs:index-chunks --rebuild`, CLA-788).

Antes de encender `DOCS_SEARCH_EMBEDDINGS` en producción: confirmar el alcance del registro por abuso para embeddings (o el contrato), decidir si se apaga la caché del proyecto, confirmar con una llamada real que `gemini-embedding-001` responde en `europe-west1`, cargar su precio verificado y medir (CLA-786, S13).

## Seeders de FieldOps que nunca se ejecutan en producción (CLA-878, 2026-12-26)

**Riesgo:** `RebuildLuminaireCatalogSeeder` **borra todas las luminarias**; `FieldOpsDemoDataSeeder` escribe datos de demostración sobre el complejo real «Stadion Bleukens»; `DatabaseSeeder` crea usuarios `super_admin` con nombre y esos mismos datos de demostración. Los seeders de catálogo habituales (`FieldOpsCatalogSeeder`, `FoMaintenanceTypeSeeder`, …) usan `updateOrCreate` y pisarían los cambios hechos en el panel.
**Estado:** desde CLA-878 los tres primeros lanzan una excepción en producción antes de escribir nada (`app()->environment('production')`); los seeders de QA y `core:qa-reset-environment` ya se negaban fuera de `local`/`testing`. `deploy.sh` solo ejecuta `migrate` y ningún camino automático ejecuta seeders. Los seeders de catálogo habituales **no** están bloqueados: no se ejecutan en producción por convención.
**Regla:** el catálogo de producción se carga **una sola vez** con `FieldOpsInitialCatalogSeeder` (solo crea y solo en tablas vacías), por una persona y con su propio GO. **La carga no está hecha** (producción, 2026-12-26: catálogos a 0 salvo `fo_maintenance_types` = 2). Comando, comprobación y deshacer por ids: `docs/FieldOps/lightatlas-catalog-load.md`.

## Cola `analysis` sin worker (CLA-879, 2026-12-26)

- En producción `claesen-worker` (2 procesos) ejecuta `queue:work database --queue=default,mailing`. **Nadie escucha la cola `analysis`.**
- `performance:sync-all` encolaba cada noche un `AuditProjectJob` (llamada a Gemini) por proyecto de CAFCA en `analysis`: 103 076 trabajos y un lote «Project Intelligence Audit» por noche sin procesar desde el 2026-04-21. Nunca se ejecutaron (sin coste de IA).
- Desde CLA-879 esa auditoría nocturna está detrás de `performance.nightly_audit.enabled` (apagada por defecto). **No arranques un worker en `analysis`** mientras queden trabajos viejos: dispararía miles de llamadas a la IA. La limpieza de la cola vieja es un paso aparte con su propio GO.
- Comprobación: `SELECT queue, COUNT(*) FROM jobs GROUP BY queue;` debe dar solo colas que algún worker escucha.

## Permisos de la release: ningún archivo de datos ejecutable (CLA-880, 2026-12-26)

- En producción las imágenes de `public/assets` salían `-rwxrwxr-x` (0775). Causa: el paso 8 de `infrastructure/scripts/deploy.sh` hacía `chmod -R 775` sobre toda la release y sobre `shared/storage`, lo que vuelve ejecutable cualquier archivo. Además 31 archivos de datos (imágenes, PHP, config) estaban versionados como `100755`.
- Desde CLA-880 el paso usa `chmod -R u=rwX,g=rwX,o=rX`: carpetas 775, archivos 664, y solo conservan la `x` los ejecutables reales (`artisan`, `bin/wt-test`, scripts `.sh`). Los 31 archivos pasan a `100644`. `tests/Unit/NoExecutableDataFilesTest.php` falla si un archivo de datos vuelve a ser ejecutable; `tests/Unit/DeployScriptPermissionsTest.php` fija el paso de permisos.
- **Producción ejecuta la copia del servidor** `/opt/claesen/scripts/deploy.sh`: hasta que una persona instale ahí la versión del repo, cada deploy vuelve a dejar los archivos en 0775. Las releases y `shared/storage` ya desplegadas se limpian una vez con `find … -perm /111 -exec chmod a-x {} +` (paso aparte, con GO). Comprobación: `find /srv/www/claesen/current/public/ -type f -perm /111 | head` no debe listar nada.

## Decisiones pendientes

| Decisión | Contexto | Responsable |
|----------|----------|-------------|
| Cuál ESP externo usar (Resend/Postmark/Mailgun) | MAI-026 — transporte email | Gerencia |
| Cerrar o reducir CLA-421, y alinear las descripciones de los milestones | **RESUELTA el 2026-09-27 (CLA-616):** CLA-421 y CLA-431 **canceladas** — la cadena CLA-610→615 hace el trabajo de la segunda y la evidencia (CLA-591 solape **0–6 %**; CLA-607) quitó el de la primera. **RESUELTA la derivada el 2026-09-28 (CLA-624):** CLA-427 y CLA-425 **también canceladas** — la premisa de 427 estaba refutada con datos (los `tenderer_requirements` de TED son motivos de exclusión, `RequirementKeyMap` mapea **0 de 120**, 151/271 filas sin descripción) y su única vía de reanudación era 421; 425 pedía un arnés de evals para la extracción de contenido de pliegos, que no existe, y lo que sí existe ya está cubierto por **21 fixtures reales y 32 tests** más `PipelineQualityMetrics` (CLA-443). **Dato que se conserva de 427, medido y no descartado:** `selection-criteria-source` dice **dónde viven los criterios** (solo en el pliego 10, solo en el anuncio 11, ambos 1, **no declarado 17**) — determinista en **22 de 39** avisos y calla en los otros 17, así que **no sustituye** la heurística de CLA-570. **RESUELTA también el 2026-09-28:** los **milestones Fase 1 y Fase 2 ya no nombran trabajo cancelado** — Fase 1 pasó a *"Cobertura ampliada, documentos y leads de obra"* (su descripción dice ahora qué se entregó y qué quedó cancelado) y Fase 2 a *"Fuentes de pago y detección temprana"*, sin *Subcontract Intelligence* | Orelvys |
| Cuándo iniciar Fase 3 de Mailing | Requiere 4–6 semanas de datos reales en producción | Orelvys |
| Enforcement de preferencias de categoría en envío | Actualmente no bloqueado técnicamente | Equipo técnico |
| Añadir monitoreo de NotifyAstroFrontendJob | Fallos silenciosos si token GitHub expira | Equipo técnico |
| Confirmar hostname del portal cliente | Configuración OAuth/CORS/Sanctum de `CLIENT_PORTAL_URL` | Orelvys |
| ~~¿Electro Bertels usa algún módulo hoy de Claesen?~~ **Resuelta 2026-09-17: solo Mailing, como sistema de envío** (ADR D11) | Mailing pasa a propiedad por fila; el resto sigue exclusivo de Claesen | — |
| ~~¿Campañas o solo transaccional?~~ **Resuelta 2026-09-17: solo transaccional por ahora** (ADR D11) | El tramo Mailing se reduce a F4/CLA-473 | — |
| ¿Fuente de audiencia de Bertels? **Aparcada** mientras no haya campañas; no puede ser `prospects` | Solo una futura decisión de campañas (ADR D11) | Orelvys |
| ~~¿`electrobertels.be` en el mismo tenant de Microsoft 365?~~ **Resuelta 2026-09-17: sí, lo comparten** (ADR D11) | Sin credenciales por organización ni ESP; exige Application Access Policy y confirmar si los usuarios de Bertels también están en ese tenant | — |
| Proveedor de identidad de los usuarios de Bertels (mismo tenant Azure, otro tenant o email/contraseña) | Bloquea P5a y la decisión de MFA | Orelvys |
| Vía de acceso del personal de Bertels al backoffice (hoy LAN + túnel) | Bloquea P6 | Orelvys |
| Roles y responsable de administrar los usuarios de Bertels en la primera entrega | Bloquea P6 | Orelvys |
| Identidad remitente y proveedor de correo de Bertels (SPF/DKIM/DMARC) | Bloquea F4 | Orelvys |
| MFA del panel: Azure SSO/MFA, MFA nativo de Filament o ambos | Gate previo al primer login real de Bertels (ADR D8) | Orelvys |
| Autorizar consulta de conteo de solo lectura en producción | Dimensionar los backfills de P2/P3 | Orelvys |
| Assets de marca aprobados para el panel de Bertels | Bloquea P6 | Orelvys |
| ~~Cómo sirve el API la media del sitio: URL absoluta desde `APP_URL` o ruta relativa~~ **Resuelta 2026-10-04: el origen sale de la request** (`getSchemeAndHttpHost()`), la ruta del disco, y `Vary: Host`. Se descartó el relativo porque el contrato del sync del sitio exige URL absoluta (`isAbsoluteHttpUrl`) y habría roto una superficie que hoy valida verde | El sync descarga `url`; con la URL atada a `APP_URL` publicaba orígenes inalcanzables (precedente CLA-444) | — |

---

## Cómo actualizar este documento

Añadir un nuevo riesgo cuando:
- Se descubre un bug en review que no se corrige inmediatamente
- Se toma una decisión de dejar algo para más adelante (conscientemente)
- Se bloquea un ticket sin fecha de resolución
- Se detecta una inconsistencia entre módulos que no es crítica

Eliminar o marcar como resuelto cuando:
- El riesgo ya no existe (se implementó la solución)
- Se tomó la decisión que estaba pendiente
- El bloqueante se levantó

## DST: naive local timestamps are ambiguous in the repeated hour (found 2026-10-25)

- **What:** `config('app.timezone')` is `Europe/Brussels`, and `timestamp` columns (e.g. `fo_maintenance_records.problem_reported_at` / `problem_solved_at`) are stored as naive wall-clock values. On the last Sunday of October the 02:00–03:00 hour happens twice; a value written in the first (CEST) occurrence reads back as CET, one hour later. Durations across that hour are off by 1 h (e.g. `avg_resolution_time` in `MaintenanceRecordController::correctiveStats()`), and ordering inside the hour can flip.
- **Evidence:** CI run `40185082197` failed `MaintenanceRecordTenantScopeTest:271` with 4.5 instead of 4 when it ran at 10:39Z on 2026-10-25; reproduced by a naive round-trip of `2026-10-25 02:39:53 CEST`. Details in `odd/tasks/release-trunk-to-main.md` L11.
- **Test impact:** a test that anchors fixtures on `now()` fails whenever any `anchor − N hours` fixture lands in the repeated hour (or in the skipped hour in March) — several windows across the whole DST-change day, not one (corrected 2026-10-25: CI run `40231576334` failed at 20:38Z with 3.5, the `subHours(20)` fixture). `MaintenanceRecordTenantScopeTest` now pins its clock to a mid-June instant; other `now()`-anchored duration tests may still be exposed.
- **Fix (not done):** store UTC (`app.timezone=UTC` + convert at the edges) or `timestampTz`-like handling — a data/format change that needs its own ticket, backfill plan and review.

## KNX tests depend on the wall-clock hour (found 2026-10-28)

- **What:** `KnxDemoSeeder::at()` stamps fixtures "today at HH:MM" and moves a still-future hour one day back. Results that sort by time therefore depend on when the suite runs: `KnxConflictsTest` swapped its two critical conflicts (09:42 vs 08:15) when CI ran at 08:21 Europe/Brussels (run `40648706385`).
- **Fixed:** `KnxConflictsTest` now pins the clock to `2026-06-15 12:00 Europe/Brussels` before seeding (RED reproduced by pinning to the CI instant).
- **Fixed for all (2026-10-28):** the next CI run failed `KnxFieldInboxTest` for the same reason (run `40650339031`), so every KNX test that seeds `KnxDemoSeeder` now uses `Modules\Knx\Tests\Concerns\PinsKnxDemoClock` (clock pinned to 2026-06-15 12:00 Brussels before seeding). Exception: `KnxFieldIdempotencyRaceTest` (separate DB connection for the race; never failed). Long-term option: make the seeder take an anchor time instead of reading `now()`.

## Compiled Blade views are written with mode 775 (accepted 2026-12-28, CLA-880)

- **What:** after CLA-880, `current/public` has no executable files, but `shared/storage/framework/views` holds compiled Blade views with mode 775 (`www-data:www-data`). Laravel's `BladeCompiler` writes them through `Filesystem::replace()`, which sets `0777 - umask()`, so they are recreated with the x bit on every recompile (deploy `php artisan optimize`, or a view changed at runtime).
- **Evidence:** on 2026-12-28 after deploy `d7373dd2` (09:50), `find /srv/www/claesen/shared/storage -type f -perm /111` = 266, all under `framework/views`, all 775 `www-data:www-data` at 09:50; `current/public` = 0.
- **Why accepted (owner decision):** the files are outside the web root and are never served; they are PHP read by PHP-FPM, not executed as programs. No code change.
- **If it must change:** set `umask 0022` for PHP-FPM, the queue workers and the deploy shell (server configuration, own ticket), then clear and rebuild the view cache.
