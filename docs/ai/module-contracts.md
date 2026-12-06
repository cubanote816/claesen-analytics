# Contratos por módulo — Reglas no negociables

> Estas reglas no tienen excepciones. Violarlas introduce bugs de seguridad, corrupción de datos
> o incumplimiento de compliance. Verificar antes de cualquier implementación.

---

## Reglas globales (todos los módulos)

1. **SQL Server es ReadOnly.** Jamás usar `save()`, `update()`, `create()`, `delete()` sobre la conexión `sqlsrv`. Los modelos Cafca tienen `ReadOnlyTrait` que lanza `LogicException` si se intenta mutar.

2. **Filament V5 únicamente.** Usar `Filament\Schemas\Schema` para Forms e Infolists. Las clases de V3/V4 no existen en esta versión y causarán errores fatales.

3. **IDs del ERP son strings.** Los IDs de SQL Server nunca son enteros. Siempre `trim()` al asignarlos o compararlos en modelos Cafca.

4. **Idioma:** código, variables y comentarios en inglés. UI, labels y notificaciones en holandés (NL) para navegadores NL, inglés para el resto.

5. **Sin ticket Linear activo no se edita código.** Ver `project-protocol.md`.

---

## Módulo Core

- **Código de activación (CLA-653):** una cuenta local creada desde Users queda con `password = null` y solo puede ponerse su primera contraseña con un código de un solo uso. `PasswordResetService::issueActivationCode()` es el **único** lugar que genera el código (64 caracteres, guarda solo el hash, TTL `CODE_TTL_MINUTES`); lo usan `sendResetLink()` (olvidé mi contraseña, solo cuentas con setup completo) y `core:issue-activation-code {email} [--panel=admin|bertels]` (cuentas activas, locales —sin `microsoft_id`— y **sin** setup completo). El comando imprime el código y el enlace al panel elegido: la salida es una credencial. No crea cuentas.
- **Tipos de cuenta en Users > Create (CLA-683):** *Internal employee* = empleado activo de Cafca con correo `@claesen-verlichting.be` (entra por Azure); *External worker* = trabajador interno **que no está en Cafca**: nombre y correo libres, `employee_id = null`, organización Claesen, sin contraseña hasta usar el código de activación; **nunca** un correo `@claesen-verlichting.be` ni los roles `super_admin` / `client` (el formulario no los ofrece y `CreateUser::externalWorkerData()` los rechaza con 422); *Client contact* = rol `client` y clientes de FieldOps.
- **Correo de activación de External worker (CLA-685):** al crear una cuenta *External worker* (y solo esa; Internal employee y Client contact no reciben nada) `CreateUser::afterCreate()` llama, tras el commit, a `PasswordResetService::sendActivationEmail()`: emite un código de **72 h** (`WELCOME_CODE_TTL_MINUTES`; `issueActivationCode(User, int $ttlMinutes = CODE_TTL_MINUTES)` sigue siendo el único generador) y envía `AccountActivationNotification` (en cola, `afterCommit`, idioma del destinatario) con el enlace de reset del panel `admin`, la validez de 72 h, el aviso de que el backoffice solo es accesible por VPN u oficina y qué hacer si caducó. `EditUser` tiene la acción **Resend activation email** (`resendActivationEmail`), visible solo para cuentas activas, sin `microsoft_id` y sin setup completo; pide confirmación y emite un código nuevo (el anterior deja de valer). «Olvidé mi contraseña» y `core:issue-activation-code` siguen en 60 min.
- **Plantilla de correo con marca (CLA-686):** todo correo que pasa por la plantilla markdown (`resources/views/vendor/mail/html/{layout,header,footer,button}.blade.php` + `themes/default.css`) usa el diseño «banda de color»: banda oscura con el logo, franja del color de la empresa (Claesen `#00aeef`, Electro Bertels `#EE7203`), tarjeta blanca, botón con etiqueta oscura (AA) y pie oscuro con el nombre. Los colores y el logo salen de `MailBrand::current()`, que sigue a `forUser()`/`forSite()` (quien no es Claesen es Bertels; un correo que nunca llama a `MailBrand` sale con la marca Claesen). El logo va **incrustado** (CID): el header imprime `cid:<brand>-logo@mail.brand` y el listener `MailBrand::embedLogo` (`MessageSending`, registrado en `CoreServiceProvider`) adjunta el archivo inline, porque los componentes anónimos no reciben `$message`. Logos: Claesen `public/img/brand-logo-dark.png`; Bertels `public/img/mail/bertels-logo-dark-360.png` (derivado de `bertels-brand-logo-dark.png`: recorte del margen transparente y escala a 360 px de ancho con GD). `MailMessage::render()` (sin Mailable) no adjunta el logo: solo el envío real lo hace. Textos, asuntos y versión de texto plano no cambian; «All rights reserved.» sale de `lang/nl.json` según el idioma del destinatario.
- **Quién envía qué (CLA-699):** correo automático de Claesen (código de acceso, reseteo, activación, `InspectionReminderMail`, `ImmediateRiskAlertMail`, `WatchdogRiskReportMail`, `VanguardImmediateAlertMail` y todo lo que cae al remitente global) = remitente de la plataforma `config('mail.from.*')` (producción: `backoffice@claesen-verlichting.be`) **más** el aviso «automatic message, do not reply» (`core::mail.automated_notice`, EN/NL en el idioma del destinatario; lo imprime `MailBrand::showsAutomatedNotice()` en el pie de la plantilla y a mano en las vistas propias de los cuatro). Presupuestos de la web (`ConsultationConfirmationMail`, `NewConsultationRequestMail`) = remitente del sitio Claesen `offerte@claesen-verlichting.be` (migración `set_claesen_quote_mail_sender`), sin aviso. Campañas (Mailing) = `mailing.from_address` / `mailing.reply_to`, sin aviso. Electro Bertels no cambia: su remitente de sitio y sin aviso. `MailBrand::forUser()` ignora `mail_from_address` del sitio Claesen; `forSite()` lo usa. Con alias, Graph envía por el buzón de `MICROSOFT_GRAPH_MAILBOX_ALIASES`.
- **Usuarios de Electro Bertels y frontera de organización (CLA-704):**
  - `RequireOrganization` (`organization:claesen`) responde **403** a un usuario con `organization_id` definido y distinto de la organización exigida **aunque `ORGANIZATIONS_ENFORCE` esté apagado**; un usuario con organización nula sigue pasando mientras el flag esté apagado. Con el flag encendido y en KNX no cambia nada.
  - `Modules\Core\Support\ClaesenAppAccess::denies(User)` es la regla única de los inicios de sesión de las apps de Claesen: organización definida y no Claesen (o Claesen no resoluble) → rechazo con la misma respuesta que una cuenta no autorizada, sin token ni sesión. La usan `api/v1/auth/login`, `login/sport`, `login/client-portal`, Safety `v1/login`, el canje del código de activación y el callback Microsoft de API. No añadir un inicio de sesión de Claesen sin llamarla.
  - `PasswordResetService::sendActivationEmail(User, string $panel = 'admin')`: el segundo parámetro (id de panel, `admin` por defecto) elige solo el panel cuya página de reset abre el enlace; la marca y el remitente siguen saliendo de `MailBrand::forUser()` (la organización del destinatario). Las cuentas locales de Bertels reciben el enlace a `/bertels`.
  - `MicrosoftAuthController`: el botón de `/bertels/login` envía `panel=bertels` (lista permitida; cualquier otro valor se descarta, nunca se usa como URL). Tras el callback, un usuario de la organización de Bertels aterriza siempre en `/bertels` (se limpia la URL recordada); un `super_admin` que eligió el botón de Bertels aterriza en `/bertels`; el resto como antes, descartando una URL `/bertels` recordada si el usuario no puede abrir ese panel. Emparejamiento por email y roles existentes intactos.
  - `BertelsUserResource` (`app/Filament/Bertels`): solo `super_admin`; todas las consultas y búsquedas por registro se acotan a `Site::forPanel('bertels')->organization_id` con independencia del flag, y sin sitio la sección no está disponible. Roles asignables: solo `viewer` y `admin`, validados en servidor al crear y al cambiar roles. Las acciones de cuenta (cambiar roles con step-up, reenviar activación, revocar sesiones) viven en `ManagesUserAccountActions`, compartido con `EditUser` de Claesen.

---

## Módulo Cafca

### Reglas

- **Nunca mutar modelos Cafca.** `ReadOnlyTrait` bloqueará cualquier intento, pero no confiar en ello como primera línea de defensa.
- Los modelos de Cafca usan la conexión `sqlsrv`. Verificar con `protected $connection = 'sqlsrv'`.
- Siempre `trim()` en los IDs: `$this->attributes['id'] = trim($value)`.
- Los modelos Mirror en Performance (`MirrorProject`, `MirrorCost`, etc.) son la copia MySQL local; sobre estos sí se pueden hacer queries analíticas.
- No añadir relaciones `hasMany` / `belongsTo` que apunten de SQL Server a MySQL o viceversa sin una capa de servicio intermedia.

### Regla de identidad de proyecto (CLA-173 / CLA-688, no negociable)

- En CAFCA, **`project.name` guarda el nombre del cliente** (~95% de los proyectos). **El nombre real del proyecto es `project.descr`.**
- Toda pantalla, correo, log o prompt de IA que muestre un proyecto a personas muestra tres datos: **id del proyecto · nombre del proyecto · cliente**.
  - Nombre del proyecto: `MirrorProject::display_name` (`descr`, con fallback a `name` y luego al id). Con modelos CAFCA (sqlsrv): `trim(descr) ?: name`.
  - Cliente: siempre el nombre de la relación (`MirrorRelation` vía `relation_id`), **nunca** `project.name`.
- Formato de texto de referencia: `P20260050 · <nombre del proyecto> (<cliente>)` (ver `MonthlyBillingGuardianService::projectLabel()`).
- `descr` es nullable: solo se llena con los syncs posteriores a 2026-06-24. Las vistas deben tolerar su ausencia.
- No hacer `merge()` de Eloquent Collections cargadas sin la clave primaria: Eloquent mergea por `id` y descarta filas (causa de que Billing Control no mostrara nombre ni cliente). Usar `toBase()->merge()`.

### Archivos clave
```
Modules/Cafca/Models/CafcaModel.php         ← base con ReadOnlyTrait
Modules/Cafca/Models/Project.php
Modules/Cafca/Services/CafcaSyncService.php
```

---

## Módulo Mailing

### Reglas de transporte

- **Siempre usar `MarketingCampaignInterface`** para enviar correos. Nunca llamar `MicrosoftGraphMailer` directamente desde controllers o jobs.
- `MicrosoftGraphMailer` es la implementación actual. `SaaSMailer` es un stub para ESP futuro (MAI-026, bloqueado).
- Si se añade un nuevo mailer, debe implementar `App\Contracts\MarketingCampaignInterface`.
- **Reintentos de Graph `sendMail` (CLA-681):** solo ante HTTP **429/503** (Graph no procesó el pedido), hasta `mailing.graph_retry_attempts` (2) reintentos, esperando el `Retry-After` (tope 10 s) o el backoff `mailing.graph_retry_backoff_seconds` (1 s, 3 s), y **solo si la espera cabe en el presupuesto de la corrida** (`run_budget_seconds`, CLA-654; el job lo fija con `MicrosoftGraphService::setSendDeadline`). Las corridas sin presupuesto (campaña existente, A/B) usan una **ventana de reintentos compartida por toda la corrida** (`mailing.graph_retry_window_seconds`, 20 s desde el inicio del job), nunca reiniciada por mensaje, para no superar el timeout de 85 s. **Nunca** se reintenta 502/504, otros 4xx/5xx ni timeouts de conexión: Graph pudo haber aceptado el correo y reintentar lo duplicaría. Al fallar, `MicrosoftGraphMailer` relanza `MailDeliveryException` y `campaign_messages.error_message` guarda `graph <status> <code>[: <mensaje>]` (no localizado, mensaje ≤ 200 caracteres, sin tokens); el texto localizado genérico queda solo como respaldo cuando no hay respuesta de Graph.

### Reglas de aprobación

- **Sin aprobación no hay envío.** `ExecuteCampaignJob` lanza `DomainException` si `campaign->status !== approved`.
- El workflow de estados es: `draft → review → approved → sending → completed|failed|cancelled`.
- **"Start Mailing Campaign" (Prospects) respeta el flujo** (CLA-673). Solo la ve quien puede crear campañas. `CampaignPolicy::sendImmediately()` (mismos roles que aprobar) envía en el acto con el camino inline; el resto (`marketer`) crea una campaña en `review` con audiencia manual de los suscriptos seleccionados y no envía nada.
- **Los aprobadores pueden saltear `review`** (CLA-670). `draft → approved` está permitido en `CampaignStatus::allowedTransitions()`, pero `CampaignPolicy::approve()` solo deja aprobar a `admin`/`campaign_manager` (y `super_admin` por Gate::before); el `marketer` sigue pasando por "Submit for review". Aprobar desde `draft` hace los mismos chequeos que desde `review`.
- Una campaña en `sending` o terminal no puede volver atrás (ver `CampaignStatus::allowedTransitions()`).
- **Un rechazo de aprobación no es un error del servidor** (CLA-669). `transitionTo(APPROVED)` lanza `DomainException` si la campaña no tiene template o si es *commercial* sin categoría de preferencia válida; las acciones Approve (vista y listado) lo muestran como aviso rojo con el motivo y la campaña sigue en `review`. Toda acción nueva que llame a `transitionTo(APPROVED)` debe hacer lo mismo.
- **Aprobar nunca envía** (CLA-669). Una campaña `approved` con `scheduled_at` sale por `mailing:dispatch-scheduled`; sin `scheduled_at` solo sale con la acción **«Send now»** (vista y listado de campañas, roles `admin`/`campaign_manager`). La acción no aparece si otra campaña no cancelada la usa como follow-up (`Campaign::isFollowUpChild()`): esos hijos se aprueban sin fecha a propósito y los envía `mailing:dispatch-followups`. No se mira `followup_dispatched_at`: se marca en el padre al encolar el hijo, que sigue `approved` hasta que corre el worker.
- **Reclamar antes de despachar.** Todo camino nuevo que despache `ExecuteCampaignJob` para una campaña existente debe pasarla atómicamente de `approved` a `sending` y despachar solo si ganó el reclamo (`Campaign::claimForImmediateSend()`, `DispatchScheduledCampaignsCommand`): el job no reclama si el estado ya es `sending`, así que dos despachos sin reclamo envían dos veces. Si encolar el job falla, el reclamo se libera (`sending → approved`, `Campaign::dispatchImmediateSend()`): todavía no existe ningún job y la campaña queda lista para reintentar.

### Reglas de audiencia

- **Audiencia manual** (CLA-671): los prospects elegidos en el formulario se guardan en `audience_filters` como `{"prospect_ids": [...]}`. `Campaign::resolveAudience()` los resuelve con `SegmentResolverService` pasando **solo** `prospect_ids`, así que se aplican las mismas exclusiones que a cualquier audiencia (sin baja, sin supresión) y unas `rules` sueltas nunca la amplían. Una lista vacía no resuelve a nadie.
- El formulario rechaza cualquier valor de la selección manual que no sea el ID de un prospect existente (`CampaignForm::isValidProspectSelection()`, CLA-674): nunca se convierte con `intval()` antes de validar.
- El buscador del selector solo ofrece prospects suscriptos con al menos un email (`CampaignForm::searchProspects()`, máx. 50).
- **"Preview audience"** (CLA-672) abre un modal con el total y la lista de destinatarios (máx. 100, por nombre) para los tres tipos de audiencia. Sale de `SegmentResolverService::preview()` con los filtros de `CampaignForm::previewFilters()`, que deben seguir coincidiendo con `Campaign::resolveAudience()`; un segmento mal configurado muestra el error dentro del modal.
- La vista de campaña muestra el tipo de audiencia y su **tamaño actual** (no el histórico enviado: ese es `total_count`).
- Las campañas inline ("Start Mailing Campaign" inmediato de Prospects) se guardan como audiencia manual con los IDs de prospects despachados (CLA-682); las anteriores conservan `all_subscribed` en la BD (sin migrar), así que su vista muestra toda la base como «tamaño actual de audiencia» — solo es visualización.

### Aviso de fin de envío (CLA-677)

- Toda transición a estado final de `ExecuteCampaignJob` (completed/failed) notifica **solo si esa actualización fue la que cambió la fila** (`where status = sending`, filas afectadas = 1), para que haya un único aviso por ejecución. Un camino nuevo que cierre campañas debe seguir la misma regla y llamar a `CampaignFinishedNotifier`.
- El aviso se escribe con `notifyNow()` (sin cola) y nunca lanza excepción hacia el job.

### Reglas de supresión

- **No enviar a contactos suprimidos.** `SuppressionService` debe consultarse antes de cada envío.
- `hard_bounce` y `spam_complaint` son **permanentes**. Solo `super_admin` puede levantar la supresión.
- `unsubscribed` y `manual` son permanentes pero levantables con permiso adecuado.
- `soft_bounce_limit` se activa al llegar al límite configurado en `mailing.bounce_soft_limit` (por defecto: 3).

### Reglas de tracking y eventos

- **`mailing_message_events` es append-only.** Nunca editar ni eliminar registros de eventos existentes.
- Aperturas son señal débil (Apple MPP, proxies corporativos). **No usar open rate como KPI principal.**
- KPIs válidos: **CTR** (click-through rate), **CTOR** (click-to-open rate), clics únicos, bajas, quejas.
- **Puntaje de engagement (CLA-712):** `EngagementScoringService` + `EngagementRules` calculan un puntaje determinístico por prospecto en `mailing_engagement_scores` (puntaje, razones en texto, señales, `rules_version`). La IA nunca asigna el puntaje. Reglas y pesos en `config('mailing.engagement')`, nunca en código; al cambiarlos se cambia `rules_version`. No cuentan los eventos a menos de `bot.min_seconds_after_send` del envío, los de user agents de escáner (`bot.scanner_user_agents`) ni las ráfagas de clics en varios links. Prospectos con baja, queja, rebote duro, supresión o `unsubscribed_at` no tienen fila. Solo lee `mailing_message_events` (append-only). Se recalcula a diario (`mailing:score-engagement`, 06:00).
- **Hot leads (CLA-713):** la página `HotLeadsPage` (solo `super_admin`/`admin`) lista `mailing_engagement_scores` por puntaje. Un prospecto se oculta cuando hay un `ContactLog` con `contacted_at` igual o posterior a su `last_human_activity_at`, y reaparece si vuelve a tener actividad humana (regla "A" del usuario). "Marcar como contactado" usa la misma validación y permisos que en Prospects (CLA-711).
- **Resumen IA de un hot lead (CLA-715):** `LeadSummaryService` usa `TextGenerationManager` (tarea `lead_summary`). A la IA no le llega el nombre del club (`Prospect.name` es texto libre y puede ser el de una persona): escribe `{{club}}` y el servicio lo reemplaza localmente. Le llegan solo deporte, región, idioma, puntaje, razones, señales, fecha de la última actividad, cantidad de mails de campaña recibidos y método/dirección/fecha del último contacto — nunca emails, teléfonos, nombres de personas (`contact_person`, contactos de las ubicaciones), notas de contacto ni texto de campañas (asunto y nombre de plantilla son texto libre). Los prospectos `type=lead` (contactos del formulario web, cuyo `name` es el de una persona) se rechazan antes de llamar a la IA. El resumen va en el idioma de quien lo pide; el borrador de mail, en el idioma del prospecto. Se muestra en la página y no se guarda ni se envía.

### Reglas de compliance

- **`List-Unsubscribe` y `List-Unsubscribe-Post` son obligatorios** en todo correo comercial (`TemplateCategory::COMMERCIAL`).
- Exención: correos transaccionales (`TemplateCategory::TRANSACTIONAL`).
- El header `X-Mailing-Token` debe incluirse en todos los correos para correlación exacta de NDR.

### Reglas de A/B testing

- Un A/B test se inicia solo si la campaña tiene `ab_subject_b` configurado.
- El ganador se selecciona por CTR (no por aperturas).
- Mínimo de muestra: `mailing.ab_min_sample` (por defecto: 5 por variante).

### Reglas de follow-up

- Un follow-up solo se despacha si la campaña padre está en estado `completed`.
- Si la audiencia filtrada del follow-up está vacía, el job lo marca como despachado sin error (empty-audience safe).
- No crear ciclos indirectos (A → follow-up B → follow-up A). No están bloqueados técnicamente — responsabilidad del operador.

### Reglas de alertas de entregabilidad

- Umbral hard bounce: `mailing.hard_bounce_alert` (por defecto: 5%).
- Umbral spam complaint: `mailing.spam_rate_alert` (por defecto: 0.08%).
- Las alertas se almacenan en `mailing_deliverability_alerts` y se notifican via DB notifications.

### Fase 3

- **Bloqueada hasta tener 4–6 semanas de datos reales** de campañas en producción.
- No iniciar MAI-031 a MAI-036 hasta esa condición.

### Variables de entorno requeridas (sin valores)

```env
MAILING_NDR_INBOX=<inbox para NDR bounces>
MAILING_SEND_DELAY_MS=<delay en ms entre envíos>
MAILING_UNSUBSCRIBE_DOMAIN=<dominio para links de baja>
MAILING_TRACKING_DOMAIN=<dominio para tracking>
```

### Archivos clave
```
App/Contracts/MarketingCampaignInterface.php
Modules/Mailing/Models/Campaign.php
Modules/Mailing/Models/CampaignMessage.php
Modules/Mailing/Models/MessageEvent.php
Modules/Mailing/Models/SuppressionEntry.php
Modules/Mailing/Services/MicrosoftGraphMailer.php
Modules/Mailing/Services/SuppressionService.php
Modules/Mailing/Services/SegmentResolverService.php
Modules/Mailing/Enums/CampaignStatus.php
Modules/Mailing/Jobs/ExecuteCampaignJob.php
```

---

## Módulo Safety

### Reglas de disco

- Fotos y PDFs se almacenan en disco `local` (privado).
- Configuración: `config('safety.disk')` → valor `local`.
- Nunca usar disco `public` para archivos de Safety.
- El acceso a archivos privados se sirve via `SafetyFileController` con autorización.

### Reglas de autorización

- `Gate::authorize()` por recurso en todos los controllers de Safety.
- No cambiar el padre del controller (no usar `authorize()` del Form Request para recursos).
- `project_manager` → solo ve sus propios recursos (`inspection.user_id === auth()->id()`).
- `super_admin` → ve todos los recursos.
- La política es `InspectionPolicy`. Tests y factories deben estar dentro de `Modules/Safety`.

### Reglas de modelos y adopción

- `Inspection` tiene `idempotency_key` para prevenir duplicados.
- `Answer` puede tener foto adjunta almacenada en disco local privado.
- Las migraciones usan nombres de tabla con prefijo `safety_`.
- **Métricas de Adopción:** El cálculo del denominador ("usuarios habilitados") debe derivarse estrictamente de los roles autorizados en `EnsureSafetyAccess.php`.
- Los rollups diarios de adopción usan `project_id = 'GLOBAL'` como valor predeterminado para evitar fallos de unicidad (unique constraints) con NULL en MySQL.

### Archivos clave
```
Modules/Safety/Policies/InspectionPolicy.php
Modules/Safety/Services/ComplianceService.php
Modules/Safety/Http/Controllers/InspectionController.php
Modules/Safety/Http/Controllers/SafetyFileController.php
Modules/Safety/Services/SafetyAdoptionMetricsService.php
Modules/Safety/Console/Commands/AggregateSafetyAdoptionMetricsCommand.php
Modules/Safety/config/config.php
```

---

## Módulo Website

### Reglas de API pública

- Todas las rutas bajo `/v1/website/` son **públicas** (sin auth).
- La API solo expone proyectos con `published = true`.
- Los slugs son la clave pública de los proyectos (no el ID interno).
- No exponer campos internos (`user_id`, `created_by`, campos de auditoría).
- **Aislamiento por sitio sin depender del enforcement:** los endpoints
  nuevos (legales, media slots) filtran explícitamente por el site id
  resuelto, además del scope de `BelongsToSite` (inerte mientras
  `organizations.enforce` esté off, ADR D4). No relajar esto.
- **Política de locale por sitio (`PublicLocalePolicy`, CLA-611 G9):** los
  sitios en `config('website.public_api.strict_locale_site_keys')`
  (electro-bertels) sirven `null` para un locale sin traducción — **nunca**
  texto de otro locale. Claesen mantiene la cadena tolerante
  locale → nl → en, congelada por `PortfolioApiTest` — no tocar ese test
  ni el fallback.
- Contenido traducible **solo texto plano** (`\n` para párrafos): el
  frontend Astro no tiene `set:html`. Nada de HTML/Markdown en
  `website_legal_documents.body`, `alt`, `caption` ni claves
  `translatable` nuevas.
- `docs/api/website-v1-openapi.yaml` se valida bidireccionalmente contra
  las rutas reales (`OpenApiContractTest`): toda ruta nueva de
  `/v1/website/*` DEBE documentarse aquí.
- **Selector `site` (CLA-706):** un `site` que no es texto (`site[]=x`) es
  **400** `{"message":"Invalid site parameter."}` en toda ruta `/v1/website/*`
  (`ResolveRequestSite`), nunca 500 ni fallback a Claesen. La caché de
  idempotencia del intake va **por sitio** (`website.consultation-intake.<siteId>.<sha1>`):
  guarda la consulta completa, así que una clave repetida desde otro sitio
  nunca devuelve la de otro. `/contact-email` lleva el mismo guard que
  `/consultations`.
- **Turnstile por sitio (CLA-731):** el intake (`/consultations` y
  `/contact-email`) exige `turnstile_token` solo si está encendido el
  interruptor global (`TURNSTILE_SECRET_KEY` + `TURNSTILE_ENFORCE`) **y** el
  sitio resuelto está en `website.intake_hardening.turnstile_required_site_keys`
  (`electro-bertels`). Claesen no está en la lista: su formulario no manda
  token. Rechazo → 422 en `turnstile_token`, nada guardado y el intento
  registrado con su sitio. Solo si no hay conexión con Cloudflare se deja pasar
  (fail-open); una respuesta 5xx, un 4xx o un `success` que no sea el booleano
  `true` rechazan.
  No encender `TURNSTILE_ENFORCE` antes de que la landing publique su clave
  de sitio: cada envío de Bertels daría 422.
- **Intake con sitio nombrado cierra en falso (CLA-705):** `POST
  /v1/website/consultations?site=<key>` responde **503** si `<key>` no es un
  sitio activo (`EnsureRequestedSiteResolved`), antes de guardar, encolar o
  devolver una respuesta idempotente. Nunca cae a Claesen. El parámetro cuenta
  aunque venga vacío (`site=` → 503) y el sitio resuelto tiene que estar
  activo, también Claesen. Sin el parámetro `site` el flujo de Claesen no
  cambia. No quitar este guard: el proxy de la landing de
  Bertels fija `site=electro-bertels` y sin él, un sitio suspendido mandaría
  los datos del visitante a Claesen.
- **Acuse al visitante (`ConsultationConfirmationMail`, CLA-705):** se
  escribe en el `locale` del pedido si es nl/fr/en/de; si no, en el
  `default_locale` del sitio; si tampoco, en inglés
  (`ConsultationConfirmationMail::resolveLocale()`). Asunto y cuerpo llevan
  la referencia `ConsultationRequest::publicReference()` (`CR-%06d`, el id),
  que es la que el cliente cita al llamar. Tiene parte HTML **y** de texto;
  el mensaje citado va escapado en el HTML. La línea «¿urgente? llámenos»
  sale de los ajustes `phone_display`/`phone_tel` del sitio y se omite si no
  hay teléfono. **CLA-707:** para Electro Bertels el HTML usa el layout de marca
  (CLA-686, `Content(markdown:)`, vista `consultation-confirmation-branded`);
  Claesen conserva su plantilla (decisión del usuario). En esa vista Markdown,
  lo que escribió el visitante (nombre, mensaje) va SOLO en bloques HTML de
  una línea, escapados y con saltos como `<br>`, para que nunca se interprete
  como Markdown. El logo enlaza al dominio público del sitio o a nada, nunca a
  `config('app.url')` (el backoffice privado): `header-url` del componente
  `mail::message` (null = `app.url`, sin cambios para los correos al personal).
  Textos en `Modules/Website/lang/{nl,fr,en,de}/consultation.php`
  (registro `website::`); un idioma nuevo necesita sus cuatro piezas: el
  archivo, `LOCALES` y el test con data provider.

### Reglas de documentos legales y media slots (CLA-479/481)

- `website_legal_documents` y `website_media_slots` llevan solo `site_id`
  (ADR D3); `doc_id` ∈ privacy|cookies|terms, `UNIQUE(site_id, doc_id)`.
- El endpoint legal expone `translation_status` DERIVADO
  (peor estado de sus claves; ver Módulo Intelligence) — nunca un flag
  manual. El frontend solo publica `reviewed|published`.
- Media slots sirven SOLO URLs de conversiones públicas — el original es
  privado (CLA-467) y jamás se serializa. Slots sin
  `usage_rights_confirmed_at` no se sirven.

### Reglas de media

- Las conversiones deben ser WebP: `thumb` (300×200), `optimized` (1200×1200), `gallery` (1200×800).
- Usar `spatie/laravel-medialibrary` disco `public`.
- Si se regeneran conversiones: `php artisan website:regenerate-media`.

### Reglas de webhook

- El evento GitHub correcto es `backend_update` (no `update_portfolio` — ese era el bug WEB-001).
- El job `NotifyAstroFrontendJob` se dispara desde `ProjectObserver` y `MediaObserver`.
- Si el webhook falla, el build de Astro no se actualiza. Hay que monitorear.

### Backfill pendiente en producción

```bash
php artisan website:regenerate-media
```

### Archivos clave
```
Modules/Website/Jobs/NotifyAstroFrontendJob.php
Modules/Website/Observers/ProjectObserver.php
Modules/Website/Observers/MediaObserver.php
Modules/Website/Models/Project.php            ← conversiones WebP
Modules/Website/Repositories/EloquentProjectRepository.php
Modules/Website/Routes/api.php
```

---

## Módulo FieldOps

- Todo `RelationManager` de un recurso compartido M:N (Pattern C; hoy, `ElectricalBoard`) debe exponer siempre **Create** y **Attach** juntos en `headerActions`. No se permite uno sin el otro; cada nuevo punto de entrada debe tener regresión de URL de contexto y de `syncWithoutDetaching`.

Roadmap maestro del programa de mantenimiento y Claesen-Client: `docs/ai/fieldops-maintenance-roadmap.md`.

### Contrato de cliente y tenant

- `FoClient` y `Complex.client_id` derivan de CAFCA. No crear, reasignar, eliminar ni restaurar clientes/sitios manualmente desde API o Filament.
- Una cuenta externa debe tener rol `client`; sus clientes autorizados provienen exclusivamente de membresías activas `fo_client_user`. El backend nunca acepta un `client_id` del frontend como autoridad.
- Todo listado y acceso directo de cliente, complejo, terreno, estructura, frame, luminaria, cuadro eléctrico, media e histórico debe pasar por `FieldOpsTenantService` y la policy tenant.
- La autorización es fail-closed: activos sin cliente o conectados a más de un cliente no son visibles para cuentas externas. Corregir primero la topología; no elegir un propietario arbitrario.
- Las cuentas `client` son read-only y no pueden consultar órdenes de trabajo internas. `can_report` se aplica al dominio `MaintenanceRequest` de CLA-268, no concede escritura sobre infraestructura o históricos.
- Filament acepta únicamente roles internos explícitos. `client`, `project_manager` y usuarios sin rol no tienen acceso al panel.
- `CLIENT_PORTAL_URL` debe configurar un origen `http(s)` confirmado y debe quedar cubierto por redirects OAuth, CORS y Sanctum stateful domains.

### Contrato de mantenimiento

- `FoMaintenancePlan`, `FoMaintenanceWorkOrder` y `FoMaintenanceRecord` no son intercambiables: representan recurrencia, coordinación operativa y evidencia histórica validada, respectivamente.
- Crear planificación siempre desde un equipo (`Luminaire` o `ElectricalBoard`). No ofrecer un selector global ambiguo de equipo en la cola operacional.
- La app de terreno inicia y envía la ejecución; el backoffice valida/cierra. Un override de backoffice requiere `override_reason` persistido en la orden y en el registro resultante.
- Cliente y contexto físico se derivan de FieldOps. No aceptar `client_id` ni `luminaire_position_id` del formulario/payload de creación de una orden.
- Para luminarias, `luminaire_position_id` es el agregado estable. Reemplazar la instalación no debe mover la orden ni fragmentar el historial de esa posición.
- `FoMaintenanceRecord` solo se crea cuando una orden se valida/cierra, excepto eventos de reemplazo atómico cubiertos por `LuminaireReplacementService`.
- El histórico es inmutable en las superficies públicas: API y Filament son solo lectura. No registrar endpoints, formularios o acciones directas para crear, editar, eliminar o restaurar `FoMaintenanceRecord`.
- Una asignación operacional solo puede apuntar a un empleado CAFCA vinculado a un `User` activo. `assigned_by_user_id` y `assigned_at` identifican la asignación vigente; no inferir al asignador desde `created_by_user_id`.
- Toda transición y reasignación se registra en `fo_maintenance_work_order_events`. Este log es append-only: no se actualiza ni elimina mediante Eloquent.
- Una ejecución en `awaiting_validation` puede volver a `in_progress` únicamente mediante `returnForCorrection`, con motivo obligatorio y actor/fecha auditados.
- Las notificaciones operacionales FieldOps usan canales `database` y `mail`, se encolan después del commit y respetan `preferences_data.notifications.fieldopsDatabase|fieldopsEmail`. La API de notificaciones siempre filtra por usuario autenticado y `viewData.module=fieldops`.
- Las incidencias del cliente pertenecen al dominio separado `MaintenanceRequest` de CLA-268; nunca deben volver a escribirse como registros históricos abiertos.
- La conversión de solicitud a orden es idempotente mediante `work_order_id`; resolución y cancelación se sincronizan desde la orden sin exponer el workflow interno al cliente.
- Conversación pública, notas internas y adjuntos privados son superficies distintas. Ninguna nota interna puede aparecer en recursos o notificaciones de cliente.
- Confirmación y reapertura deben ser transiciones auditadas del dominio; no se permite editar el estado de la solicitud arbitrariamente.
- Los mensajes de solicitud son append-only. Los adjuntos se guardan en `local` privado y solo se sirven mediante autorización tenant y visibilidad pública/interna.
- Una reapertura libera únicamente la orden vigente; `fo_maintenance_request_work_order` conserva todas las órdenes anteriores. No borrar esa historia al reconvertir.
- El intake IA solo puede sugerir categoría, impacto, resumen y preguntas. Si falla, degrada a valores seguros; nunca decide cliente, activo, autorización ni creación de orden.
- Las invitaciones de contacto normalizan el email, rechazan cuentas internas, almacenan solo el hash SHA-256 del código one-time y aplican capacidades en `fo_client_user`.
- Claesen-Client es la Fase 4 del roadmap maestro. CLA-275 puede avanzar en modo `mock`, pero ninguna integración API se inicia antes de la aprobación visual del mockup y debe usar contratos tenant-safe del backend.

### Archivos clave

```
Modules/FieldOps/Models/FoMaintenancePlan.php
Modules/FieldOps/Models/FoMaintenanceWorkOrder.php
Modules/FieldOps/Models/FoMaintenanceRecord.php
Modules/FieldOps/Models/FoMaintenanceRequest.php
Modules/FieldOps/Services/MaintenanceWorkOrderService.php
Modules/FieldOps/Services/MaintenanceRequestService.php
Modules/FieldOps/Services/MaintenanceEquipmentContextService.php
Modules/FieldOps/Services/FieldOpsTenantService.php
Modules/FieldOps/Services/WorkOrderNotificationService.php
Modules/FieldOps/Models/FoMaintenanceWorkOrderEvent.php
```

---

## Módulo Intelligence

### Reglas

- Siempre usar `GeminiService` para llamadas a Gemini. No instanciar el cliente HTTP directamente.
- El cache de traducciones usa un hash sha256 del payload (`ai-trans:` + `sha256(serialize(...))`). Verificar que el payload es determinista antes de llamar.
- Las operaciones de sync solo deben ejecutarse via commands o jobs, no inline en controllers.
- `SyncMirrorDataService` escribe en MySQL (tablas mirror). Verificar que no se confunde con las tablas del ERP.
- **Tareas de IA nuevas (CLA-714):** pasan por `TextGenerationManager` (`Modules/Intelligence/TextGeneration`), nunca por un SDK o un `Http::post` propio. Cada tarea tiene un nombre (`TextGenerationRequest::$task`, p. ej. `lead_summary`) y su proveedor/modelo se resuelve en este orden: lo elegido en la pantalla **AI providers** (`intelligence_ai_task_settings`, solo `super_admin`/`admin`, sin caché: el siguiente llamado ya usa el cambio) → `config('intelligence.ai.tasks.<tarea>')` → `config('intelligence.ai.default')`. Dejar el proveedor en "Usar la configuración" borra la fila y vuelve a la config. Cada cambio real queda en el activity log; guardar lo mismo no escribe nada. Las claves de API siguen en `.env` y la pantalla nunca las muestra. Si la tabla no existe se usa la config; cualquier otro error de lectura falla cerrado. Proveedor desconocido o modelo fuera de `intelligence.ai.providers.*.models` → `TextGenerationException` (falla cerrado); `fake` está prohibido en producción. Para cambiar de proveedor o modelo no se toca código.
- **Respuestas JSON (CLA-714):** si `TextGenerationRequest::$jsonSchema` está presente, la respuesta tiene que ser un objeto o una lista JSON que cumpla el esquema; si no, `TextGenerationException`. Subconjunto soportado: `type` (`object`, `array`, `string`, `integer` —acepta `7.0`—, `number`, `boolean`, `null`, o una lista de ellos), `properties`, `required`, `items`, `enum` (sin importar el orden de los campos de un objeto), esquemas `true`/`false` y las anotaciones `description`/`title`. Cualquier otra palabra clave o tipo se rechaza, nunca se ignora en silencio: si una tarea necesita más, se amplía el validador con sus tests.
- **Datos mínimos a la IA (CLA-714):** el prompt lleva solo lo necesario para la tarea — nunca emails ni teléfonos. Los logs `[ai.text_generation]` registran tarea, proveedor, modelo, duración y tokens; nunca el prompt, la instrucción de sistema ni la respuesta, y los mensajes de `TextGenerationException` tampoco.
- **Consumo de IA (CLA-702/703 × CLA-714):** el código de funciones llama `GeminiService::generateText()`; `GeminiService::generateContent()` es solo del driver Gemini de `TextGeneration`. Ambos comparten una única ruta HTTP privada que registra un evento de uso por llamada, reintenta una vez solo ante `ConnectionException` y falla cerrada sin `services.gemini.url`. Los drivers Gemini y Anthropic registran con `AiUsageRecorder` (feature = `AiFeature::fromTask($request->task)`; tarea desconocida → `Unattributed`); `TextGenerationManager` no registra nada. Un error se guarda con `AiUsageRecorder::describe()` y un código fijo (`http_<status>`, `insufficient_credit`), nunca el mensaje.
- **Payload según el modelo (CLA-729):** la única ruta HTTP de `GeminiService` arma el `generationConfig` según el modelo que llama (el modelo de la **ruta** de la URL que se llama: el de `services.gemini.url`, o el `$model` de `generateContent()` ya reemplazado en la ruta; un modelo que solo aparece en la query no cuenta). Para Gemini ≥ 3 quita `temperature`/`topK`/`topP` (Gemini 3 los ignora) y agrega `thinkingConfig.thinkingLevel = MINIMAL` salvo que el llamador ya mande un `thinkingConfig`; para 2.x o un modelo que no se puede leer de la URL manda lo mismo que antes (a un 2.x `thinking_level` le da HTTP 400). Nunca manda un `generationConfig` vacío. No hay endpoint por defecto: sigue valiendo fallar cerrado (CLA-703).
- **Modelos elegibles de `TextGeneration` (CLA-729):** por defecto `gemini-2.5-flash` (`AI_DEFAULT_MODEL`; es el modelo de producción en `europe-west1`, donde no está `gemini-3.5-flash-lite`); la lista Gemini es `gemini-3.5-flash-lite`, `gemini-2.5-flash` y `gemini-2.5-pro`. Los dos 2.x (retirados en Vertex) se conservan a propósito: un modelo fuera de la lista hace fallar la tarea antes de llamar, sin respaldo.

### Reglas del motor de traducción IA (CLA-611, no negociables)

- El estado de traducción es **por (modelo, atributo, locale)** en
  `ai_translation_states` — nunca volver a un flag por registro.
- **Nunca sobrescribir** un valor `reviewed|published` sin acción humana
  explícita de retraducir; un cambio del texto origen los marca
  `needs_review` (G5). Los valores `machine`/legacy pasan a `stale` y se
  reencolan (G1).
- Un fallo del proveedor deja estado `failed` con el error visible (G3);
  el job reintenta con `tries = 0` + `maxExceptions = 3` + `retryUntil` 30 min (como máximo 3 excepciones de cualquier tipo; las liberaciones por el lock no gastan `maxExceptions` pero sí avanzan el intento y el índice de backoff), backoff 30/60/120. Las rutas de
  traducción (`translateAndDetect`, `translateBatch`) lanzan
  `GeminiProviderException` ante token ausente, HTTP fallido, error de
  transporte o respuesta no JSON; el job registra `failed`, guarda lo que
  sí se tradujo y vuelve a lanzar la excepción para que la cola reintente,
  y en cada intento retoma los locales `stale` **y** `failed` (CLA-694).
  **Excepción:** en la cola `sync` no hay reintento y el job corre dentro
  del request que guardó el modelo, así que **no** vuelve a lanzar: el
  estado `failed` es el resultado observable y el guardado no se rompe.
  `generateStructuredResponse` sigue sin lanzar (devuelve `[]`) para sus
  otros consumidores (FieldOps, Performance, `analyze*`); una respuesta 200
  sin texto de respuesta o con texto que no es un objeto/array JSON también
  es un fallo (antes un texto escalar terminaba en `TypeError`).
- `TranslationStateService::recordState` siempre escribe `error`: registrar
  un estado sin error (traducción exitosa, revisión, `stale`) borra el motivo
  de un fallo anterior (CLA-694).
- Nunca se cachea un fallo: `translateAndDetect` solo cachea si todos los
  locales pedidos volvieron con texto; `translateBatch` solo cachea los
  ítems con texto (CLA-694).
- `translateBatch` numera los textos pendientes 1..n por posición y lee
  la respuesta por esa misma posición; las claves de entrada pueden ser
  cualquier id (el comando pasa ids de `ai_translation_states`).
- El estado público de una entidad en un locale se **deriva**
  (peor estado de todas sus claves — `TranslationStateService`) y nunca
  se declara a mano; datos legacy sin filas de estado cuentan como
  `machine`/`missing`, jamás aprobados.
- El glosario (`website_glossaries`) se inyecta en el prompt junto al
  contexto opcional (`getAiTranslationContext()`); su versión derivada
  invalida la caché de traducciones (G4/G6).
- Batching: máximo `GeminiService::MAX_BATCH_SIZE` (20) textos por llamada
  (G7); el comando `intelligence:translate-pending` es el camino masivo y
  reanudable y, en la práctica, envía **un estado por petición** (cada estado es un
  modelo/atributo/locale distinto); cada llamada al proveedor se loguea.
- **Escrituras por locale con lock (CLA-780 S5):** ni el job, ni el comando
  ni la pantalla de revisión (editar) guardan el modelo entero. Escriben
  solo las claves de locale que tradujeron/editaron, releyendo el JSON de la
  fila dentro de una transacción con `lockForUpdate()`
  (`Modules/Intelligence/Support/LockedTranslationWriter`); una edición humana
  de otro locale o atributo hecha mientras corría el job sobrevive.
  - **Filas borradas:** si el modelo usa `SoftDeletes`, el select con lock excluye
    las filas borradas. Fila borrada (soft o hard) tras la lectura → no se escribe
    nada y el writer devuelve `found = false`; job y comando no registran estado
    para esa fila (tampoco `failed` cuando el proveedor lanza). `applyEdit`
    muestra una notificación de error (`row_gone`) sin estado ni auditoría, también
    cuando la fila ya no existía al abrir la acción.
  - **Locale aprobado durante la llamada:** en las rutas de IA (job y comando), bajo
    el mismo lock se relee el estado de cada locale; si pasó a `reviewed`/`published`
    no se escribe el valor y **tampoco** se cambia su estado, ni a `machine` ni a
    `failed` (camino de fallo del proveedor incluido). Las escrituras de estado por
    locale (`machine`/`failed`) se hacen **dentro de la transacción del writer**
    (`afterWrite`, con `recordStateUnlessApproved`), así una aprobación no puede
    intercalarse entre el valor y su estado. `applyEdit` (edición humana) no aplica
    esta regla.
- **Un job por modelo a la vez (CLA-780 S5):** `TranslateModelAttributesJob`
  usa `WithoutOverlapping` por `clase#id` con `releaseAfter` (no
  `ShouldBeUnique`, que descartaría un despacho con otros atributos o texto
  más nuevo). **Aceptación documentada (confirmada por el usuario, 2026-12-04, CLA-780):** producción usa
  la cola `database`; en el driver `sync` (local/tests) un job despachado mientras otro del mismo
  modelo corre se ejecuta de inmediato y gana el último escritor por clave de locale (las
  escrituras siguen siendo por clave y con lock, no se pierde nada más). **En la cola `sync` no se aplica** (corre dentro del llamador y no
  puede liberarse para más tarde: el lock descartaría un segundo job sync del
  mismo modelo). `tries = 0` + `maxExceptions = 3` + `retryUntil` 30 min: las
  liberaciones por lock no gastan `maxExceptions` pero sí avanzan el número de intento y el
  índice de `backoff`; `maxExceptions` cuenta cualquier excepción que lance el job.
- **Presupuesto de tiempo (CLA-780 S6):** `$timeout = 85` (< `retry_after` 90).
  Una llamada a Gemini solo empieza si `transcurrido + peorCaso ≤ 80 s`, con
  `peorCaso = 2 × services.gemini.timeout + 1 s (reintento) + 10 s (token OAuth)`
  (71 s con el timeout por defecto de 30 s). El permiso OAuth **está forzado**:
  la petición del token usa `timeout(GoogleServiceAccountAuthService::TOKEN_TIMEOUT_SECONDS = 10)`
  y el job suma esa misma constante. **La primera llamada de cada job siempre
  se ejecuta** (sin bucles de re-encolado sin progreso); el control de presupuesto aplica
  desde la segunda. Lo ya traducido se persiste primero y después se despacha **al final** un
  único job de continuación (misma clase y `sourceLocale`) con
  los atributos restantes. Una respuesta **parcial** del proveedor (sin excepción: algún
  locale vacío o ausente) registra esos locales como `failed` y **sí** entrega la cola a la
  continuación. Si el job va a **relanzar una excepción** (cola no sync) no se despacha
  continuación (el reintento de la cola repite todo el payload), pero los locales objetivo de
  los atributos diferidos se marcan `failed` con «Deferred: an earlier attribute failed in the
  same job.» (vía `recordStateUnlessApproved`, dentro de la transacción del writer): si la cola
  se rinde tras `maxExceptions`, el reintento nocturno de `failed` los recoge; un reintento
  exitoso posterior los sobrescribe con normalidad. `maxExceptions = 3` cuenta cualquier
  excepción que lance el job y los intentos liberados por el lock siguen avanzando el índice
  de `backoff`.
  **En la cola `sync` no hay presupuesto ni continuación**: se procesa todo en línea.
  Sin cambios de cola ni worker.
- **Reintento nocturno de `failed` (CLA-780 S7):** el scheduler corre cada
  noche (03:15 Europe/Brussels, `withoutOverlapping`)
  `intelligence:translate-pending --only-failed --max-calls=200`. El tope cuenta
  **POST HTTP reales** (cada intento, incluido el reintento de transporte; 0 si el lote sale
  de la caché o la llamada falla cerrada sin URL/token; `$providerCalls` por referencia
  recibe los POST de esa llamada) y se comprueba antes de cada petición: una ejecución puede
  terminar en N+1. Los estados se
  recorren en orden **global** del más antiguo al más nuevo (`updated_at`, luego `id`,
  entre modelos y atributos) y un fallo repetido se «toca» para ir al final, así ningún
  fallo persistente deja sin turno al resto. El resto informado = estados con texto origen
  no intentados; los que no tienen texto origen o cuyo contenido ya no existe se informan
  aparte. Los estados FieldOps (`site_id` null) se ven en la pantalla de revisión solo con el
  filtro «FieldOps (catalogs)», visible únicamente para `super_admin` (comprobado también en
  servidor; una acción directa sobre su id desde otro usuario no resuelve el registro).
- **Detección del idioma origen con reubicación (CLA-780 S1):** `translateAndDetect` devuelve
  además `detected_confidence` (`high|medium|low`, normalizado; `null` si falta, incluidos los
  resultados cacheados antes del cambio). La firma y la llamada congelada no cambian. La
  detección es **fiable** solo con confianza `high`, ≥4 palabras (sin etiquetas HTML) y un
  locale soportado distinto del origen del job. Si es fiable y el slot detectado está para
  (re)traducir (vacío, `stale` o `failed`): el **texto original** pasa a ese slot (queda como
  origen y su estado derivado se borra), los demás locales quedan con `source_locale` = el
  detectado, el slot del panel queda `stale` (sigue mostrando el original) y se encola un job
  de seguimiento con origen = el detectado que traduce el slot del panel (la «segunda
  llamada solo al reubicar»; se encola aunque el job relance un fallo). Si el slot detectado
  guarda un valor que se conserva (p. ej. humano, ya en `needs_review`) o se aprobó durante la
  llamada: no se mueve nada y el slot del panel pasa a `needs_review` (`source_locale` = el
  detectado). Un job nunca pide su propio locale origen como destino.
- **Compatibilidad auditable:** 30+ tests de FieldOps congelan el patrón
  `translateAndDetect(sourceText, missingLocales)` — el trait y el job
  mantienen ese patrón y los despachos con ids escalares (ADR D6). Cambiar
  la firma con parámetros obligatorios, o tocar modelos FieldOps, es un
  cambio multi-módulo que exige decisión humana previa.

### Archivos clave
```
Modules/Intelligence/Services/GeminiService.php
Modules/Intelligence/Services/SyncMirrorDataService.php
Modules/Intelligence/Console/Commands/SyncMirrorCommand.php
```

---

## Módulo Performance

### Reglas

- Los modelos Mirror (`MirrorProject`, `MirrorCost`, etc.) son copias locales en MySQL. Son mutables.
- Los modelos Cafca originales siguen siendo ReadOnly.
- El reporte Watchdog se envía a `orelvys.cuellar@claesen-verlichting.be` los lunes por la mañana.
- Los DTOs (`ProjectAiPayload`, `GeminiContextDTO`) deben usarse para normalizar datos antes de enviar a Gemini.

### Archivos clave
```
Modules/Performance/Console/Commands/SendWatchdogReportCommand.php
Modules/Performance/DTOs/ProjectAiPayload.php
Modules/Performance/Models/Mirror/MirrorProject.php
```

---

## Módulo Prospects

### Reglas

- `Prospect` es la fuente de verdad de audiencias. Mailing referencia `prospect_id`.
- No duplicar datos de contacto en Mailing. Si se necesita un campo, agregarlo a `Prospect`.
- Los syncs de federaciones son idempotentes: ejecutar varias veces no debe crear duplicados.
- `SyncHistory` registra el historial de syncs para auditoría.
- El historial manual de contacto vive en `prospects_contact_logs` (`ContactLog`); solo `super_admin`/`admin` pueden agregar o quitar entradas (CLA-711). El último contacto se calcula con `withMax`, nunca se copia a `Prospect`.

### Archivos clave
```
Modules/Prospects/Models/Prospect.php
Modules/Prospects/Console/Commands/SyncMasterCommand.php
Modules/Prospects/Jobs/MasterSyncJob.php
```
