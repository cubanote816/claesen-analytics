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
- `docs/api/magazijn-v1-openapi.yaml` se valida igual contra las rutas reales
  (`Modules/Magazijn/tests/OpenApiContractTest.php`): toda ruta nueva de
  `/api/v1/magazijn/*` DEBE documentarse allí.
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

Roadmap maestro del programa de mantenimiento y Claesen-Client: `docs/ai/fieldops-maintenance-roadmap.md`. Historial completo del sprint (sesiones, tickets, verificaciones): `docs/FieldOps/fieldops-sprint-handoff.md`.

### Contrato de cliente y tenant

- `FoClient` y `Complex.client_id` derivan de CAFCA. No crear, reasignar, eliminar ni restaurar clientes/sitios manualmente desde API o Filament.
- `fo_complexes.is_sports_facility` (CLA-906, default `true`; quién/cuándo en `sports_facility_decided_by_user_id` / `sports_facility_decided_at`) oculta un complejo a LightAtlas. Es una columna simple, **sin global scope** y fuera de `FieldOpsTenantService::scopeForUser`: solo la filtran `GET /complexes/map` y `GET /complexes/{id}/map` (404 para todos los roles), es decir, solo el mapa de LightAtlas. `GET /complexes` (lista, `search`, `client_id`, `meta.total`) **no** filtra los ocultos y expone el flag; `GET /complexes/{id}` sigue en 200 y expone el flag; escrituras, reintentos idempotentes (`client_uuid`), `expected_version`, órdenes de trabajo y portal cliente no lo miran. No es escribible por la API (`UpdateComplexRequest` no lo acepta) ni lo toca la sync nocturna de CAFCA: la decisión manual siempre gana. Lo escribe solo `ComplexSportsFacilityService::setForComplexes()` (una transacción, sin subir `version`); `impactFor()` cuenta campos, postes, cuadros, solicitudes abiertas y órdenes de trabajo abiertas para el aviso previo a ocultar. Solo admin y super_admin podrán marcarlo (UI en el siguiente PR).
- **Pestaña «Location to check» de la lista de Sites (CLA-909, 027 punto 2):** no es «todo lo no confirmado». Entra un complejo con `lat` o `lng` nulos, **o** exactamente en el punto falso 50.5038870, 4.4699360 (`round(lat,7)` y `round(lng,7)`, como el arreglo de producción), **o** sin calle (nula o en blanco), **o** con calle sin número (ningún dígito `[0-9]` en `street`; «z/n» / «zn» cuenta como sin número). Un complejo confirmado no queda excluido por estarlo. La condición vive en un solo sitio, `ComplexLocationState::sqlNeedsCheck()`, usado por la pestaña y su badge (una sola consulta agregada). La columna «Location» (Confirmed / Approximate / To locate) no cambia.
- Una cuenta externa debe tener rol `client`; sus clientes autorizados provienen exclusivamente de membresías activas `fo_client_user`. El backend nunca acepta un `client_id` del frontend como autoridad.
- Todo listado y acceso directo de cliente, complejo, terreno, estructura, frame, luminaria, cuadro eléctrico, media e histórico debe pasar por `FieldOpsTenantService` y la policy tenant.
- La autorización es fail-closed: activos sin cliente o conectados a más de un cliente no son visibles para cuentas externas. Corregir primero la topología; no elegir un propietario arbitrario.
- Las cuentas `client` son read-only y no pueden consultar órdenes de trabajo internas. `can_report` se aplica al dominio `MaintenanceRequest` de CLA-268, no concede escritura sobre infraestructura o históricos.
- Filament acepta únicamente roles internos explícitos. `client`, `project_manager` y usuarios sin rol no tienen acceso al panel.
- `CLIENT_PORTAL_URL` debe configurar un origen `http(s)` confirmado y debe quedar cubierto por redirects OAuth, CORS y Sanctum stateful domains.

### Contrato de mantenimiento

- `FoMaintenancePlan`, `FoMaintenanceWorkOrder` y `FoMaintenanceRecord` no son intercambiables: representan recurrencia, coordinación operativa y evidencia histórica validada, respectivamente.
- Crear planificación siempre desde un equipo (`Luminaire`, `ElectricalBoard`, `Structure` o `Terrain`; los dos últimos desde CLA-866, y un terreno archivado no recibe averías ni órdenes nuevas: 422). No ofrecer un selector global ambiguo de equipo en la cola operacional.
- La app de terreno inicia y envía la ejecución; la validación, la devolución y la planificación se hacen desde el backoffice o, el project manager dentro de sus clientes, por el API (D5, CLA-866). Un override de backoffice requiere `override_reason` persistido en la orden y en el registro resultante.
- Cliente y contexto físico se derivan de FieldOps. No aceptar `client_id` ni `luminaire_position_id` del formulario/payload de creación de una orden.
- Para luminarias, `luminaire_position_id` es el agregado estable. Reemplazar la instalación no debe mover la orden ni fragmentar el historial de esa posición.
- `FoMaintenanceRecord` solo se crea cuando una orden se valida/cierra, excepto eventos de reemplazo atómico cubiertos por `LuminaireReplacementService`.
- **Fechas con zona (CLA-896):** toda fecha-hora que llega a FieldOps con zona (`Z`, `+02:00`) se convierte a `config('app.timezone')` (Europe/Brussels) con `Modules\FieldOps\Support\FieldOpsDateTime::parse()/normalize()` ANTES de guardarla (`maintenance_at` de sustitución/retirada, `scheduled_for`, `due_at`, `completed_at`, filtros `from`/`to`); sin zona se lee como hora de Bruselas. No usar `Carbon::parse($input)` directo con entradas de usuario: Eloquent guarda el reloj de la zona de entrada y se pierde el desfase. `maintenance_at` no puede ser posterior a ahora + `FieldOpsDateTime::FUTURE_MARGIN_MINUTES` (5 min; `ReplaceLuminaireRequest` → 422, `LuminaireRemovalService` → `ValidationException`).
- El histórico es inmutable en las superficies públicas: API y Filament son solo lectura. No registrar endpoints, formularios o acciones directas para crear, editar, eliminar o restaurar `FoMaintenanceRecord`.
- Una asignación operacional solo puede apuntar a un empleado CAFCA vinculado a un `User` activo. `assigned_by_user_id` y `assigned_at` identifican la asignación vigente; no inferir al asignador desde `created_by_user_id`.
- Toda transición y reasignación se registra en `fo_maintenance_work_order_events`. Este log es append-only: no se actualiza ni elimina mediante Eloquent.
- Una ejecución en `awaiting_validation` puede volver a `in_progress` únicamente mediante `returnForCorrection`, con motivo obligatorio y actor/fecha auditados.
- Las notificaciones operacionales FieldOps usan canales `database` y `mail`, se encolan después del commit y respetan `preferences_data.notifications.fieldopsDatabase|fieldopsEmail`. La API de notificaciones siempre filtra por usuario autenticado y `viewData.module=fieldops`.
- Las incidencias del cliente pertenecen al dominio separado `MaintenanceRequest` de CLA-268; nunca deben volver a escribirse como registros históricos abiertos.
- La conversión de solicitud a orden es idempotente mediante `work_order_id`; resolución y cancelación se sincronizan desde la orden sin exponer el workflow interno al cliente.
- Cancelar una orden (CLA-902): `MaintenanceWorkOrderService::cancel($order, $userId, $motivoInterno, ?$mensajeCliente)`. El motivo interno (obligatorio) queda solo en la orden y como mensaje `internal` de la solicitud; al cliente solo llega `$mensajeCliente` (`public_response`, mensaje público y notificación) o, si está vacío, un texto neutro en el idioma del solicitante (`users.language` ∈ nl/en/fr/de; otro → en), clave `fieldops::resource.maintenance_requests.work_order_cancelled_neutral`. Una orden sin solicitud ignora el mensaje.
- Conversación pública, notas internas y adjuntos privados son superficies distintas. Ninguna nota interna puede aparecer en recursos o notificaciones de cliente.
- Confirmación y reapertura deben ser transiciones auditadas del dominio; no se permite editar el estado de la solicitud arbitrariamente.
- Los mensajes de solicitud son append-only. Los adjuntos se guardan en `local` privado y solo se sirven mediante autorización tenant y visibilidad pública/interna.
- El nombre de un terreno (campo traducible) se lee siempre con `Modules\FieldOps\Support\TranslatedName::of($terrain, 'name', ?$locale)`: idioma pedido → `nl` → `en` → `fr` → `de` → `null` (mismo orden que `localizedName()` de la app; no «el primero con texto»: otros idiomas del JSON no se usan) (el llamador conserva su último recurso: `#id`, `Terrain #id`, cadena vacía). No usar `getTranslation('name', locale, false) ?: getTranslation('name', 'nl', false)` ni activar `fallbackAny` global de Spatie (cambiaría todos los modelos traducibles). CLA-904. Los catálogos de tipos (`StructureType`, `AccessType`, `SafetyType`, `ElectricalBoardType`, `FoMaintenanceType`, `TerrainType`) conservan la cadena antigua; seguimiento aparte.
- Una reapertura libera únicamente la orden vigente; `fo_maintenance_request_work_order` conserva todas las órdenes anteriores. No borrar esa historia al reconvertir.
- El intake IA solo puede sugerir categoría, impacto, resumen y preguntas. Si falla, degrada a valores seguros; nunca decide cliente, activo, autorización ni creación de orden.
- Las invitaciones de contacto normalizan el email, rechazan cuentas internas, almacenan solo el hash SHA-256 del código one-time y aplican capacidades en `fo_client_user`.
- Claesen-Client es la Fase 4 del roadmap maestro. CLA-275 puede avanzar en modo `mock`, pero ninguna integración API se inicia antes de la aprobación visual del mockup y debe usar contratos tenant-safe del backend.

- **Clasificador de complejos deportivos (CLA-911, solo simulación):** `ComplexSportsSignalClassifier::classify()` devuelve por complejo un grupo A–G (`SportsSignalGroup`), un código de motivo y el método de enlace (`address_seq` → `address_text` → `single_complex` → `none`). Lee **solo tablas locales** (`fo_complexes`, `fo_clients`, espejo `intelligence_mirror_projects` y `intelligence_mirror_relation_group_members`): nunca consulta `sqlsrv`, nunca escribe y **nunca usa el nombre del complejo**. Señales: `project.type` 4/5 = deporte, **0 = sin clasificar** (no «Industrie»; cuenta como sin dato y no impide C, D ni E — CLA-922), `customer_type` 2 ≈ club (hace falta **mayoría** estricta de los proyectos con tipo conocido, no uno solo), grupos de cliente 102–106 = club. Marca propuesta: A, B, D confirmadas; C, E «Por revisar» (jamás se ocultan solas); F, G deportivas por defecto. `fieldops:classify-sports-facilities` imprime por defecto (simulación) y con `--apply` guarda (CLA-912, abajo); detalle en `commands-runbook.md`.
- **Guardado de grupo y motivo + «Por revisar» (CLA-912, 019 fase 2 PR5):** `fo_complexes.sports_facility_erp_group` (char(1) A–G, nullable) y `sports_facility_review_reason` (código, nullable, solo C y E; migración 045 reversible). Los escribe **solo** `ComplexSportsReviewService` (dos columnas por `UPDATE`, sin `version` ni `updated_at`, no fillable) y **nunca** `is_sports_facility`; salta todo complejo con `sports_facility_decided_at` no nulo (la decisión manual siempre gana, y el `UPDATE` repite esa condición). «Por revisar» = `sports_facility_review_reason` no nulo **y** `sports_facility_decided_at` nulo **y** no borrado (`Complex::scopeToReview()` / `ComplexListQuery::toReviewSql()`); confirmar (deportivo o no, acciones masivas `confirmSportsSite` / `confirmNotSportsSite`, solo admin/super_admin, solo pestaña `to_review`) pasa por `ComplexSportsFacilityService::setForComplexes()` (quién/cuándo) y saca el complejo de la lista; el motivo guardado queda como historia. Nada se oculta por el nombre ni solo (C/E siguen visibles hasta que una persona decide). `fieldops:sync-complexes-from-relation-deliveries` clasifica cada noche **todos los complejos no borrados sin decisión manual**, nuevos y existentes (S14 (5), 027 punto 5), solo para proponer «Por revisar»: mismo camino que `--apply` (`classifyAndStore(write: true)`), solo grupo y motivo, nunca `is_sports_facility` ni `decided_*` ni `version`/`updated_at`; un complejo con decisión manual no se toca, uno cuya señal deja de ser C/E pierde el motivo y sale de la pestaña, y un fallo de clasificación se registra y no hace fallar el sync (`ComplexRelationDeliverySyncService::createdComplexIds()` sigue existiendo pero ya no decide qué se clasifica). La pestaña «To review» y el resto de badges salen de **una** consulta agregada. Ni la API ni el schedule cambian (`schedule.txt` intacto).
- **Complejos repetidos (CLA-938, 019 fase 3, R1 backend; decisiones S18 (1) y (2)):** `fo_complexes.duplicate_of_complex_id` (FK a `fo_complexes`, `null on delete`; null = no es repetido) + `duplicate_marked_by_user_id` (FK `users`, `null on delete`) + `duplicate_marked_at` (migración 046 reversible). **Independiente** de `is_sports_facility`: desmarcar restaura todo como estaba (la decisión deportiva y el motivo de «Por revisar» guardado no se tocan). No fillable, no lo acepta `UpdateComplexRequest` (PATCH/PUT lo ignoran), no lo escribe la sync nocturna de CAFCA. Lo escribe **solo** `ComplexDuplicateService`: `markAsDuplicate(Complex $duplicate, Complex $kept, User $by)` y `unmark(Complex, User)`, una transacción con `lockForUpdate` sobre ambas filas y un `UPDATE` sin pasar por el modelo (sin subir `version`, como la fase 1). Reglas (todas `ValidationException` en la clave `duplicate_of_complex_id`, sin escribir nada): no puede ser repetido de sí mismo; ninguno de los dos puede estar borrado (soft delete); sin cadenas ni ciclos (el que se queda no puede ser repetido, y uno al que otros apuntan no puede pasar a repetido: se desmarcan primero); **S18 (1)**: si **ambos** tienen equipos activos (campos no archivados, postes o cuadros eléctricos no borrados, contados con `ComplexCountsService`) se rechaza con «Both sites have equipment… Choose which site stays and move or remove the equipment of the other one first; nothing is moved or deleted automatically» — **nunca** se mueve ni se borra nada; si solo uno tiene equipos se permite **en cualquier dirección** (también ocultar el que tiene equipos: persona elige cuál se queda) y `impactFor()` (conteos de `ComplexSportsFacilityService::impactFor()` + `equipment`) sirve a R2 para avisar de que el equipo del repetido se oculta con él. Marcar otra vez contra el mismo complejo no cambia nada (quién/cuándo del primero se conservan); contra otro lo reasigna con las mismas reglas. Se permite entre clientes distintos. `candidatesFor(Complex)` = otros complejos no borrados y no repetidos con la misma calle **y** el mismo código postal normalizados (`Support/AddressText::normalize()`, el normalizador que era privado del clasificador: minúsculas, sin acentos, todo lo que no sea letra/dígito = un espacio); sin calle o sin código postal no hay candidatos. **Visibilidad:** oculto solo en el mapa de LightAtlas: `GET /complexes/map` lo excluye y `GET /complexes/{id}/map` da 404 igual que un id inexistente (`Complex::scopeVisibleOnMap()` = `sportsFacilities()` + `notDuplicates()`, usado por `ComplexMapService::listForUser`; `Complex::isHiddenFromMap()` en `ComplexController::detailMap`). `GET /complexes` **no** se filtra; lista y `GET /complexes/{id}` exponen `duplicate_of_complex_id` (aditivo, solo el id; quién/cuándo no salen por la API). Portal cliente, órdenes de trabajo, solicitudes y escrituras offline no lo miran. **«Por revisar»:** `Complex::scopeToReview()` / `isToReview()` excluyen los repetidos (decisión: lo excluye el scope; el clasificador y la sync nocturna siguen guardando grupo y motivo también en repetidos, así al desmarcar vuelve a «Por revisar» si procede). **R2 (Filament, CLA-938):** `ComplexListQuery::toReviewSql()` ya excluye repetidos (igual que el scope). Acciones `markDuplicate` «Duplicate of…» y `unmarkDuplicate` «Not a duplicate» (`Filament/Resources/Complexes/Support/DuplicateSiteActions`) en las páginas ver y editar del complejo, solo para quien edita complejos hoy (`ComplexResource::canAccess()` + `canEdit`; técnico y project manager no las ven ni las ejecutan; el handler hace `abort_unless` 403). Marcar: select `kept_complex_id` precargado con `candidatesFor()` (etiqueta «nombre · cliente · ciudad») y buscable entre cualquier otro complejo vivo y no repetido (nombre, calle, ciudad o cliente; `%`/`_` literales, máx. 50); el diálogo muestra `impactFor()` (lo que se oculta con él); llama a `markAsDuplicate`; si el servicio rechaza (p. ej. ambos con equipo, S18 (1)) se muestra una notificación peligro persistente con el mensaje traducido y el diálogo sigue abierto, sin escribir nada. Desmarcar pide confirmación y llama a `unmark`. Los mensajes de validación del servicio ya son claves de idioma `fieldops::resource.complexes.duplicates.errors.*` (en/nl/fr/de) y salen en el idioma de la persona. Vista: chip «Duplicate of <mantenido>» con enlace, y en el complejo mantenido un chip «Duplicate: <nombre>» enlazado por repetido (máx. 5 + «+N more»). Lista: insignia pequeña «Duplicate» bajo el nombre (texto escapado) y filtro ternario `duplicates` (solo repetidos / sin repetidos / todos, por defecto todos). Los repetidos siguen en la pestaña «All» y en «Hidden in LightAtlas» solo si además no son deportivos. Guía de usuario en/nl: anclas `action-complex-markDuplicate` y `action-complex-unmarkDuplicate`.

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

- **`GeminiService` es la puerta única a Gemini y aplica el endurecimiento de Vertex (CLA-732/737, reconciliado en CLA-773 / S5).** Los consumidores (`BudgetAssistantService`, `MaterialIntelligenceService`, `GenerateBudgetSimulationJob`, `AuditProjectService`, `TechnicianAnalysisService`, el driver Gemini de `TextGeneration`) llaman `GeminiService::generateText()`/`generateContent()` y no montan su propio cliente HTTP. Dentro de la puerta: (1) `VertexGeminiHttp::endpoint()` se resuelve y valida **antes** de `getAccessToken()`; un endpoint vacío es `missing_endpoint`, y uno que no sea `https`, con userinfo o puerto, o cuyo host no sea `<región>-aiplatform.googleapis.com` se **rechaza** (`UnsafeVertexEndpointException` → `GeminiProviderException`, razón `unsafe_endpoint`) sin pedir token ni enviar nada; (2) la petición sale por `VertexGeminiHttp::request($token)` (nunca sigue redirecciones con el Bearer) con los timeouts de CLA-702 (`services.gemini.timeout`/`connect_timeout`); (3) toda respuesta no 2xx —también una 3xx— es un fallo; (4) los logs llevan solo el status HTTP o la clase de la excepción, nunca cuerpos ni `getMessage()`, y la excepción lanzada no encadena la original (solo un marcador con su clase en `generateText()`, para que `AuditProjectService` distinga transporte). Un host Google https en otra región (p. ej. `us-central1`) **solo registra un warning** y la llamada sigue. **No hay ningún default de URL** en `config/services.php` (`'url' => env('GEMINI_API_URL')`): una URL ausente o que no sea `https://*-aiplatform.googleapis.com` detiene TODO Gemini (falla cerrado).
- `VertexGeminiHttp::endpoint()` es la única fuente de la URL para **requests salientes** a Vertex (`configuredUrl()` devuelve el valor crudo sin validar: lo usan `endpoint()` como entrada, `GeminiService` para detectar un endpoint ausente y para leer el nombre del modelo; nunca se envía a ningún lado); las otras lecturas permitidas no envían nada y son las de la lista exacta de abajo (el guard estricto de `opportunities:evaluate` y las dos lecturas de visualización); `GeminiService` solo lee las claves de timeout. **Excepción documentada:** `Modules/Opportunities/Scoring/Extraction/GeminiStructuredClient` (extracción de `opportunities:evaluate`) sigue sobre `VertexGeminiHttp` y no sobre `GeminiService`, porque su contrato (`ExtractionResult` distingue *Unavailable* de *Failed*, `temperature` 0 con `seed` fijo y hasta 5 intentos con backoff ante 429/5xx) no cabe en `generateContent()` (sin `seed`, un solo reintento solo de conexión). Aplica el mismo endurecimiento (endpoint antes del token, sin redirecciones, no 2xx = fallo, sin mensajes ni cuerpos en el resultado) y **registra su consumo en `ai_usage_events`** como `AiFeature::OpportunityExtraction` (módulo `opportunities`; tokens, modelo, costo estimado; los errores llevan un código o la clase, nunca mensaje ni cuerpo), desde la primera parte de **CLA-779**. Sigue fuera de la puerta (excepción aceptada por el usuario en CLA-773; pasarla por `GeminiService` es el resto de CLA-779, ver `known-risks.md`).
- `opportunities:evaluate` (`EvaluateOpportunitiesCommand`) lee la URL para **negarse** a ejecutar si no es `europe-west1` (S5 de CLA-732).
- `VertexGeminiSourceGuardTest` es un escaneo de texto estático de `app/`, `Modules/`, `config/` y `routes/` (excluye `tests/`; allowlist: `config/services.php`, `VertexGeminiHttp.php`, y `EvaluateOpportunitiesCommand.php`; CLA-773: `GeminiService.php` (la puerta), `AiUsageReportService.php` y `AiProvidersPage.php` **no** están exentos como archivos enteros, solo se les permiten sus lecturas literales exactas (lista `EXACT_READS`) —con el argumento literal exacto (un default distinto, añadido o ausente se marca): `config('services.gemini.timeout', 30)` ×1 y `config('services.gemini.connect_timeout', 10)` ×1 en la puerta (más un test propio que fija que nunca lee la URL), `config('services.gemini.url')` ×2 y `config('services.gemini.service_account_path')` ×1 en el primero, `config('services.gemini.service_account_path')` ×1 en la segunda—, con el número de apariciones fijado y evaluadas sobre el texto original; **una lectura permitida ausente o un conteo distinto también se marca**; cualquier otra clave `services.gemini.*`, una clave concatenada, otro conteo, un `env`/`getenv` de `GEMINI_API_URL` o un host Vertex hardcodeado en esos archivos se sigue marcando). Detecta lecturas literales del prefijo `services.gemini` (`config()`, `config()->get`, `Config::get`, comillas simples o dobles, claves concatenadas, `config('services')[...]`) y hosts `*-aiplatform.googleapis.com` hardcodeados en http o https; también marca `env('GEMINI_API_URL')`/`getenv('GEMINI_API_URL')` fuera de `config/services.php`; la clave `services.gemini.service_account_path` se permite **solo** como `config('services.gemini.service_account_path')` exacto en `GoogleServiceAccountAuthService.php` (CLA-737, que la usa para autenticar) y, bajo la lista de lecturas exactas, en `AiUsageReportService` y `AiProvidersPage` (CLA-773), que la leen solo para mostrar si hay credenciales configuradas, nunca para usarlas. Un fallo de transporte del intercambio OAuth se captura (se registra solo la clase de la excepción) y devuelve `null`; los fallos al generar o cachear el token no escapan de `getAccessToken()` y un token fallido nunca se escribe en la caché. **No cubre** claves armadas en runtime con variables, URLs leídas de BD, ni archivos fuera de esos directorios: reduce el bypass accidental, no lo prueba imposible. `GeminiEuResidencyTest` valida con `parse_url` (https; host exacto `europe-west1-aiplatform.googleapis.com`; user, pass y puerto rechazados cada uno por separado; ruta `/v1/projects/<p>/locations/europe-west1/` con un único segmento `locations`) la URL configurada (si hay una) y la de `.env.example`, comprueba que `config/services.php` **no** lleva default y rechaza, sin distinguir mayúsculas, hosts de otra región en el código.
- El Semantic Cache usa hash MD5 del payload. Verificar que el payload es determinista antes de llamar.

- Siempre usar `GeminiService` para llamadas a Gemini. No instanciar el cliente HTTP directamente.
- El cache de traducciones usa un hash sha256 del payload (`ai-trans:` + `sha256(serialize(...))`). Verificar que el payload es determinista antes de llamar.
- Las operaciones de sync solo deben ejecutarse via commands o jobs, no inline en controllers.
- `SyncMirrorDataService` escribe en MySQL (tablas mirror). Verificar que no se confunde con las tablas del ERP.
- **Tareas de IA nuevas (CLA-714):** pasan por `TextGenerationManager` (`Modules/Intelligence/TextGeneration`), nunca por un SDK o un `Http::post` propio. Cada tarea tiene un nombre (`TextGenerationRequest::$task`, p. ej. `lead_summary`) y su proveedor/modelo se resuelve en este orden: lo elegido en la pantalla **AI providers** (`intelligence_ai_task_settings`, solo `super_admin`/`admin`, sin caché: el siguiente llamado ya usa el cambio) → `config('intelligence.ai.tasks.<tarea>')` → `config('intelligence.ai.default')`. Dejar el proveedor en "Usar la configuración" borra la fila y vuelve a la config. Cada cambio real queda en el activity log; guardar lo mismo no escribe nada. Las claves de API siguen en `.env` y la pantalla nunca las muestra. Si la tabla no existe se usa la config; cualquier otro error de lectura falla cerrado. Proveedor desconocido o modelo fuera de `intelligence.ai.providers.*.models` → `TextGenerationException` (falla cerrado); `fake` está prohibido en producción. Para cambiar de proveedor o modelo no se toca código.
- **Imágenes (MAG-15):** `TextGenerationRequest::$images` (lista de `['media_type','data']` en base64, vacía por defecto) lleva fotos a una tarea; solo los proveedores con `'vision' => true` en `intelligence.ai.providers.*` las aceptan (`TextGenerationManager::canReadImages($task)`). El driver Anthropic manda un bloque de imagen por foto antes del texto y registra `inputImages` en el uso; el driver Gemini rechaza imágenes con `TextGenerationException`. Una petición sin imágenes no cambia. Tarea `product_photo_analysis` (módulo `magazijn`): Magazijn la usa solo a través de `Modules\Magazijn\Ai\ProductPhotoReader`; cambiar de proveedor = driver con imágenes + `vision` + pantalla AI providers o `AI_PRODUCT_PHOTO_ANALYSIS_PROVIDER/MODEL`, sin tocar Magazijn.
- **Modelos sin `temperature` (CLA-871):** `intelligence.ai.providers.anthropic.models_without_temperature` (hoy `claude-sonnet-5-5`, que responde 400 "`temperature` is deprecated for this model.") lista los modelos a los que el driver Anthropic **nunca** manda `temperature`, aunque la tarea la pida; los demás la reciben igual. Cambiar una tarea a uno de esos modelos desde la pantalla AI providers no la rompe. Si Anthropic depreca `temperature` en otro modelo, se agrega a esa lista (no hace falta tocar las tareas).
- **Respuestas JSON (CLA-714):** si `TextGenerationRequest::$jsonSchema` está presente, la respuesta tiene que ser un objeto o una lista JSON que cumpla el esquema; si no, `TextGenerationException`. Subconjunto soportado: `type` (`object`, `array`, `string`, `integer` —acepta `7.0`—, `number`, `boolean`, `null`, o una lista de ellos), `properties`, `required`, `items`, `enum` (sin importar el orden de los campos de un objeto), esquemas `true`/`false` y las anotaciones `description`/`title`. Cualquier otra palabra clave o tipo se rechaza, nunca se ignora en silencio: si una tarea necesita más, se amplía el validador con sus tests.
- **Datos mínimos a la IA (CLA-714):** el prompt lleva solo lo necesario para la tarea — nunca emails ni teléfonos. Los logs `[ai.text_generation]` registran tarea, proveedor, modelo, duración y tokens; nunca el prompt, la instrucción de sistema ni la respuesta, y los mensajes de `TextGenerationException` tampoco.
- **Consumo de IA (CLA-702/703 × CLA-714):** el código de funciones llama `GeminiService::generateText()`; `GeminiService::generateContent()` es solo del driver Gemini de `TextGeneration`. Ambos comparten una única ruta HTTP privada que registra un evento de uso por llamada, reintenta una vez solo ante `ConnectionException` y falla cerrada sin `services.gemini.url`. Los drivers Gemini y Anthropic registran con `AiUsageRecorder` (feature = `AiFeature::fromTask($request->task)`; tarea desconocida → `Unattributed`); `TextGenerationManager` no registra nada. Un error se guarda con `AiUsageRecorder::describe()` y un código fijo (`http_<status>`, `insufficient_credit`), nunca el mensaje.
- **Anthropic directo (CLA-799, decisión del usuario 2026-12-07: «Actualizar la regla: Anthropic permitido»):** las tareas de texto pueden usar Claude por la API directa de Anthropic si se elige en `/ai-providers` (`AnthropicTextGenerationDriver`). Los prompts salen de la UE. Gemini sigue siendo solo Vertex `europe-west1` por `GeminiService` (regla 16). Las claves quedan en `.env`: la pantalla solo informa si están configuradas.
- **Payload según el modelo (CLA-729):** la única ruta HTTP de `GeminiService` arma el `generationConfig` según el modelo que llama (el modelo de la **ruta** de la URL que se llama: el de `services.gemini.url`, o el `$model` de `generateContent()` ya reemplazado en la ruta; un modelo que solo aparece en la query no cuenta). Para Gemini ≥ 3 quita `temperature`/`topK`/`topP` (Gemini 3 los ignora) y agrega `thinkingConfig.thinkingLevel = MINIMAL` salvo que el llamador ya mande un `thinkingConfig`; para 2.x o un modelo que no se puede leer de la URL manda lo mismo que antes (a un 2.x `thinking_level` le da HTTP 400). Nunca manda un `generationConfig` vacío. No hay endpoint por defecto: sigue valiendo fallar cerrado (CLA-703).
- **Modelos elegibles de `TextGeneration` (CLA-729):** por defecto `gemini-2.5-flash` (`AI_DEFAULT_MODEL`; es el modelo de producción en `europe-west1`, donde no está `gemini-3.5-flash-lite`); la lista Gemini es `gemini-2.5-flash` y `gemini-2.5-pro`: desde CLA-799 solo se ofrecen modelos que existen en `europe-west1`, así que `gemini-3.5-flash-lite` salió de la lista (una tarea ya guardada con él falla cerrada con un mensaje claro: hay que volver a guardarla). Los precios de `gemini-2.5-pro` y `claude-haiku-5-5` se cargaron en CLA-799. El botón Test de 2.5 lo resolvió CLA-802: tope de 1024 tokens de salida y mensaje claro si Gemini se corta en el límite. Los dos 2.x (retirados en Vertex) se conservan a propósito: un modelo fuera de la lista hace fallar la tarea antes de llamar, sin respaldo.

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
  detectado). Si el slot del panel está `reviewed`/`published` (al reubicar o cuando el slot detectado
  conserva su valor; p. ej. `Announcement` marca como `reviewed` el locale editado), pasa a `needs_review` (`source_locale` = el
  detectado) y no se encola seguimiento para ese atributo. Un job nunca pide su propio locale
  origen como destino.
- **Compatibilidad auditable:** 30+ tests de FieldOps congelan el patrón
  `translateAndDetect(sourceText, missingLocales)` — el trait y el job
  mantienen ese patrón y los despachos con ids escalares (ADR D6). Cambiar
  la firma con parámetros obligatorios, o tocar modelos FieldOps, es un
  cambio multi-módulo que exige decisión humana previa.

- **Espejo del ERP (CLA-910):** `intelligence_mirror_projects` guarda `project_address_seq_nr` y `customer_type`; `syncRelationGroups()` (después de `syncRelations`) copia `relation_groups` y `relation_group` a `intelligence_mirror_relation_groups` / `intelligence_mirror_relation_group_members`. Estas dos tablas se **reemplazan enteras** en cada sincronización (lo que desaparece del ERP desaparece del espejo; si la lectura falla, el espejo queda como estaba). Sobre `sqlsrv` solo se envían SELECT; las pruebas lo comprueban con el ERP simulado en sqlite.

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

### Leads de obra — separados de `Prospect` por construcción (CLA-612, 2026-09-27)

- **`WorksLead` NO es un `Prospect`, y no debe convertirse en uno por comodidad.** La razón se lee en el código: `Campaign::resolveAudience()` resuelve `ALL_SUBSCRIBED` como *todos los prospectos no dados de baja* — sin filtrar por nada más. Una empresa viviendo en `prospects_prospects` recibe el correo de cualquier campaña deportiva puesta en "Alle ingeschrevenen", y **una columna de familia no lo evita porque esa query nunca la mira**. La separación tiene que ser estructural.
- **`WorksLead` no guarda contactos.** El nombre, email y teléfono de la persona pertenecen al paso de **promoción**, no a la ingesta. Guardar miles de contactos ahora es exactamente lo que el test de interés legítimo de CLA-442 tendría que justificar; capturarlos uno a uno cuando alguien decide llamar convierte un test preventivo en un caso real.
- **La clave de deduplicación se construye con `WinnerIdentity`, nunca con el `winner-identifier` crudo.** Medido sobre 100 adjudicaciones reales: presente en el 90 %, limpio solo en el **64 %**, con etiquetas de IVA, números sin país, registros mercantiles y el centinela literal `"keine Angabe"`. Los centinelas se tratan como ausentes — si no, todas las empresas que respondieron "no indicado" colapsarían en **un solo lead**. Y un país en **alpha-3 se rechaza**: `DEU` y `DE` darían dos claves para la misma empresa y partirían el lead en silencio.
- **Un merge fallado es más barato que un merge equivocado.** Por eso los sufijos legales **no** se recortan: `Ramboll Deutschland GmbH` y `Ramboll Deutschland GmbH & Co. KG` son entidades distintas, y fusionarlas atribuiría los proyectos de una a la otra.
- **`WorksLeadRegistry` recibe hechos, no avisos, y quien los selecciona es el marcador `WorksAward` (CLA-612).** Elegir qué adjudicaciones son de obra **no se puede decidir con los datos guardados**: una coincidencia CPV literal encuentra 33 de 299 avisos en dev (TED matchea subárboles completos) y una regla por prefijo encuentra 110, de los que 30 también son de iluminación. El discriminador real es **qué conector los trajo**, así que el conector lo registra y `WorksLeadImporter` lo lee — sin adivinar por CPV.
- **Sin FK a `opportunities_notices`.** El `MigrationOwnershipTest` de Opportunities hace rollback real de sus migraciones y una FK de otro módulo le rompería el `drop`; además acoplaría el orden de migración entre módulos. `WorksLeadProject` guarda una **instantánea**: lo que justifica la llamada.
- **Un aviso sin `winner_name` se cuenta y se salta, nunca se inventa.** Medido: ~10–13 % de las adjudicaciones no publican ganador (CLA-606, CLA-607). `WorksLeadImporter::import()` devuelve `{leads, skipped_without_winner}` para que ese hueco sea visible en vez de silencioso.
- **Los leads anteriores a CLA-612 no tienen identificador, y no se puede arreglar.** `winner_identifier` empezó a guardarse con ese cambio, y el mapper **nunca actualiza un aviso existente**: esas filas quedan `NULL` y deduplican por nombre. Es la inmutabilidad, no un bug — mismo patrón que el alpha-3 de CLA-583.
- **La lista de leads tiene su propia superficie, y dice lo que es (CLA-613).** `WorksLeadResource`, **solo lectura** — exactamente 2 rutas, `/works-leads` y `/works-leads/{record}` — con navegación como *Werf-leads*, deliberadamente **no** *Prospecten*, y un aviso de frontera visible en la pantalla en los tres idiomas del módulo. **Escribir ahí solo se hace promoviendo un lead, uno a uno y con confirmación (CLA-615);** nunca en lote ni como efecto lateral de una pantalla de listado.
- **Promover un lead es un acto humano, uno a uno (CLA-615).** `WorksLeadPromoter` es **el único sitio del sistema que escribe el contacto de una persona**, y se dispara desde un botón en la ficha con una confirmación que dice exactamente qué hace (nombre, email y teléfono de una persona, leídos del pliego). `prospects_works_lead_promotions` registra **de qué adjudicación salió el contacto, cuándo se leyó el XML y quién lo promovió** — esa es la evidencia que el test de interés legítimo necesita. **El código lo hace justificable; firmarlo no es una decisión de código.**
- **`Prospect.region_id` es nullable desde CLA-615, y el CRM tiene `country_code`.** No volver a exigir región: las 11 regiones son provincias belgas y el **93 % de los leads de obra son alemanes u holandeses**. Y **fijar siempre `type` al crear un prospecto que no sea deportivo**: su default de columna es `football_club`, así que sin fijarlo una constructora entra en el CRM **como club de fútbol**.
- **El idioma de un email a un prospecto es el del PROSPECTO, no el del sistema (CLA-620).** `ExecuteCampaignJob`, `UnsubscribeController` y `PreferencesController` hacen `App::setLocale($prospect->language ?? 'nl')`. Dos consecuencias que no son obvias: (1) **una traducción que falte en Prospects no es una molestia de panel, es texto que lee un tercero** — y el default cuando `language` es nulo es **neerlandés**; (2) **quien cree un `Prospect` tiene que setear `language`**, y desde CLA-621 eso se hace **por `ProspectLanguage`**, nunca a mano. **La regla del usuario: "cada prospecto debe recibir su correo en su idioma".**
- **Un idioma se elige con `ProspectLanguage`, y la lista de idiomas vive en un solo lugar (CLA-621).** `ProspectLanguage::fromCountry()` deriva (`DE→de`, `NL→nl`), `normalise()` deja ganar lo que eligió la persona y cae al país si el valor no existe (la columna es `varchar(2)` sin constraint y aceptaría cualquier cosa), y `options()` es **la única lista**. Escribirla de nuevo en un formulario es exactamente cómo se perdió `de` durante meses. **`BE` es `nl` por defecto y no por convicción** — Bélgica es bilingüe y el país no decide: la acción de promoción muestra el selector antes de escribir nada, así que es un default y no una sentencia. **Al agregar un idioma hay que tocar tres cosas:** `ProspectLanguage::LANGUAGES`, las traducciones de los cuatro idiomas, y la lista fijada en `ModuleTranslationsTest`, que existe para que eso sea deliberado.
- **Cada contrato lleva a su origen, y el origen es de cada contrato (CLA-618).** Un número de publicación que nadie puede consultar es una afirmación; el link a TED es la evidencia, y es lo que el usuario pidió con este argumento: *"le daría confianza y credibilidad al sistema"*. La URL se construye **en un solo lugar** (`TedNoticeUrl`) y vive en `Support/` junto a los otros hechos de TED, no en las pantallas. **El idioma sigue al del panel y cae a inglés si TED no lo sirve** (`nl/en/fr/de` verificados en vivo con HTTP 200): un link que no abre es peor que uno en otro idioma. **No confundir con un link roto:** TED responde 202 con página vacía al User-Agent por defecto de `curl`.

### Archivos clave
```
Modules/Prospects/Models/Prospect.php
Modules/Prospects/Console/Commands/SyncMasterCommand.php
Modules/Prospects/Jobs/MasterSyncJob.php
Modules/Prospects/Models/WorksLead.php
Modules/Prospects/Support/WinnerIdentity.php
Modules/Prospects/Services/WorksLeadRegistry.php
Modules/Prospects/Services/WorksLeadImporter.php
Modules/Prospects/Support/WorksAwardFacts.php
Modules/Prospects/Services/WorksLeadPromoter.php
Modules/Prospects/Models/WorksLeadPromotion.php
```

## Módulo Opportunities

> Detalle completo del módulo: `docs/opportunities-foundation.md`. Aquí solo lo no negociable.

### BOSA (CLA-727)

- **Solo demo, API no oficial (`unverified-contract`), no para producción.** Es la API de la SPA de publicprocurement.be, sin contrato público. Uso **interno**, **sin redistribución**.
- **El secreto del cliente OAuth se lee de `https://www.publicprocurement.be/env.config.js` en cada corrida** (`BosaClient`) y vive solo en memoria: nunca en config, `.env`, logs ni repositorio. Si falta alguna de las 4 claves `VITE_AUTH_*`, el cliente lanza `RuntimeException` antes de cualquier búsqueda.
- **Origen fijado y sin redirects:** `VITE_AUTH_URL` debe ser exactamente `https` + host `www.publicprocurement.be` (sin puerto, usuario, query ni fragment); si no, `RuntimeException` **antes** de enviar ninguna credencial. La URL del token se construye con ese valor validado. `env.config.js` y el request de token usan `withoutRedirecting()`: un 3xx falla y no se sigue.
- **Errores sanitizados:** ante un fallo HTTP el cliente lanza `RuntimeException("BOSA {config|token|search|detail} request failed with HTTP {status}.")` (o `...failed: connection error.`). Nunca incluye cuerpo, cabeceras ni secreto, y **no** encadena la excepción original (`previous`). El job registra por registro solo `publicationWorkspaceId` y `exception` (la clase), **nunca el mensaje**; un fallo de auth/primera búsqueda se propaga con el mensaje sanitizado del cliente.
- **≥1 s entre requests, mínimo forzado:** el constructor de `BosaClient` rechaza un intervalo `< 1000` ms con `InvalidArgumentException` (`Sleep` fakeable). Cuenta cada intento, reintentos incluidos. `FetchBosaNoticesJob` toma `Cache::lock('opportunities:bosa-fetch', LOCK_TTL_SECONDS)` (6 h, sin renovación: una corrida no debe exceder ese tiempo): si ya está tomado, lo registra (`Log::warning`) y retorna sin ningún request; se libera siempre al terminar. **Manual en el código actual**: ni scheduler ni dispatch desde el provider (`opportunities:fetch-notices --source=bosa --since=YYYYMMDD`). La regla "nunca programado" de CLA-727 quedó **superada para el piloto** por decisión del usuario en CLA-773 (S2: "Programado (diario o semanal)"); instalar y verificar esa programación es la tarea T3 de CLA-773 y todavía no está hecha.
- **`--since=YYYYMMDD` absoluto y obligatorio; `--since-days` se rechaza** para bosa (`FAILURE`, nada despachado). `ted-awards`/`ted-works` no cambian.
- **Cada request API exige `BelGov-Trace-Id` (UUID nuevo por request) y `Accept-Language`**; sin el trace id la API responde 400.
- **`publicationReferenceNumbersTED` guarda referencias BOSA, no números TED.** Nunca se compara directo: el dedupe (S3) pide el detalle y compara `versions[].notice.publicationId` con el `external_process_id` de una Opportunity del namespace `ted`; solo entonces se salta la publicación.
- **El ganador de un award sale del XML eForms del detalle, solo en awards (T4).** Para los subtipos de adjudicación (E4 y 29–37) el job pide `detail()` (reutiliza el ya pedido para el dedupe S3; las competiciones nunca lo piden) y lee `versions[*].notice.xmlContent` de la versión más reciente con `TedWinnerContactParser`; el mapper fija `winner_name` y `winner_identifier` **al crear** el notice (append-only). **Solo campos de empresa: persona de contacto, email y teléfono nunca se guardan** (paso de promoción CLA-615/CLA-442). **Varios ganadores:** se guarda el **primero en orden de documento**, igual que TED (`TedNoticeMapper`) y TenderNed (`suppliers[0]`); no se concatenan, porque Competitor Intelligence (CLA-423) agrupa por `winner_name` exacto y un nombre compuesto no casaría con ninguna empresa. Detalle o XML ausente, corrupto o sin ganador → el notice se crea con ambos campos `null` y un log con `publicationWorkspaceId` (más la clase de la excepción si el pedido del detalle lanzó una; nunca el mensaje) y nunca falla el registro. Distinto: si el detalle falla durante el **dedupe contra TED**, la publicación va por el camino de fallo por registro (se cuenta como `failed`).
- **`tedPublished` no es fiable para medir el solape con TED.**
- **Sin filtro CPV en cliente:** la consulta es amplia (subárbol) y el scoring es el exacto, igual que en TED. Distinto de TenderNed.
- **La erkenning requerida sale de `dossier.accreditations` y solo se muestra (CLA-750).** Mapa categoría→clase (`{"P1": 3}`), guardado en `opportunities_notice_accreditations` (tabla aparte, append-only como `WorksAward`; clase 1–8, UNIQUE por aviso+categoría), que `FetchBosaNoticesJob` escribe de forma idempotente para avisos nuevos **y ya existentes** (re-ejecutar el fetch rellena; un duplicado TED no escribe nada). Se ve en *Kansen* (columna + ficha); la comparación con la erkenning de Claesen está pendiente (CLA-750 T3: **marcar con `erkenning_insufficient`, nunca eliminar**). **Sin verificar:** si varias categorías en un mismo aviso son acumulativas o alternativas.
- **Los números de TED que nombra el detalle de BOSA se guardan (CLA-753).** El conector ya pedía ese detalle para el dedupe (S3), usaba los números (`versions[].notice.publicationId`) y los descartaba. Ahora quedan en `opportunities_notice_ted_references`: una tabla aparte, *append-only*, con una fila única por aviso y número y un CHECK `^[0-9]{1,8}-[0-9]{4}$`. Se escriben de forma idempotente y una nueva carga completa lo ya cargado. **Nunca se pide un detalle solo para esto.** Un aviso sin filas cuenta como **"solo en BOSA"**, según el propio BOSA. No se usa `tedPublished`, que no es confiable (CLA-716). Si una publicación se descarta por estar ya en TED, no se guarda nada.
- **`BelgianMarketSnapshot` es el modelo de lectura de la página para gerencia (CLA-753).** Lee **solo de la base**, nunca en vivo, y muestra la fecha de la última carga de cada fuente. Tiene cuatro secciones: (1) los contratos BOSA del año que ganó Claesen, con la marca "solo en BOSA" según la tabla de referencias TED; (2) las oportunidades belgas de BOSA dentro del alcance CPV, tomando el último aviso de cada oportunidad para no contar revisiones dos veces, y cuántas de ellas BOSA no vincula a TED. **No hay razón BOSA/TED**: calculada desde la base depende de cuánto TED se haya cargado, y TED solo sirve unos 90 días. En dev dio 120,5× contra los 3,7× medidos (CLA-753). La cifra medida queda en el informe; (3) las licitaciones belgas abiertas, en el orden de `OpportunityRanking`; (4) los ganadores de adjudicaciones BOSA con algún CPV de **núcleo**, agrupados por número de empresa (o por nombre si no lo hay) y sin Claesen. Se agrupa por CPV, nunca por palabras clave (CLA-608). `ClaesenIdentity::KBO` es un dato de la empresa, no configuración. Se compara **solo por dígitos** e ignorando los ceros iniciales, porque BOSA escribe `0413.993.228`, `BE 0413993228` o `0413993228`.
- `evidence_locator` (`/publication-workspaces/{id}/general`) está inferido del router de la SPA, no documentado. `value` es siempre `NULL` (el search no lo trae).

### Traducciones y pantallas beta (CLA-618, 2026-09-27)

- **Un módulo que escribe keys `modulo::…` tiene que registrar su namespace, o muestra texto técnico.** `OpportunitiesServiceProvider` cargaba migraciones y vistas y **nunca llamaba `loadTranslationsFrom`**, así que las **78 keys** de toda su superficie Filament se renderizaban como `opportunities::resource.…` con el archivo de traducciones completo y correcto al lado. Al agregar un módulo o una key, **el patrón es `registerTranslations()` como en los módulos hermanos** (con el override `resource_path('lang/modules/…')`), y el guard es `ModuleTranslationsTest`, que camina **todas** las keys publicadas en vez de una elegida a mano: **un test que renderiza la página y no mira la etiqueta no ve este bug**, y por eso sobrevivió.
- **El panel ofrece `nl/en/fr/de`; un módulo puede publicar menos, y entonces el usuario ve el fallback.** Opportunities publicaba `nl` y `en` y desde CLA-619 publica los cuatro. **Un usuario en el idioma que falta no ve la key: ve el idioma de fallback** (`APP_FALLBACK_LOCALE=en`), lo que hace el hueco casi invisible — salvo en `en`, que al faltarle una key cae sobre sí mismo y sí muestra la key cruda.
- **Una traducción se prueba por PARIDAD DE KEYS, nunca por "resuelve".** Este es el error que costó un ticket entero: `trans($key) !== $key` **no caza una traducción faltante**, porque el fallback devuelve otra cadena que no es la key — un archivo con 20 keys de menos pasa ese test. Lo único que prueba que un idioma está completo es comparar su **conjunto de keys** contra el de referencia (`ModuleTranslationsTest::test_every_published_language_defines_the_same_keys`). Y un test que fija los idiomas publicados contra los que ofrece el panel convierte "agregar un quinto idioma" en un acto deliberado en vez de un fallback silencioso.
- **Marcar una pantalla como BETA es una decisión de producto, no técnica (CLA-617, CLA-618).** Hoy la llevan *Werf-leads*, *Kansen* y *Bedrijfsregels*, y ninguna tenía badge previo, así que BETA no reemplaza información. El argumento que la justifica: para quien usa el sistema **todo esto es nuevo**, y marcar una de tres pantallas nuevas comunica peor que marcarlas todas.

### Ingesta programada y ventanas (CLA-622, 2026-09-28)

- **Un job que lee una ventana TIENE que paginar.** `TedClient` declara `paginationMode: PAGE_NUMBER` desde siempre y nadie incrementaba `page`: **los dos jobs de adjudicaciones** (obra, CLA-622; `ted-awards`, CLA-625) leían una sola página y paraban, así que su `--limit` recortaba la corrida **en silencio**. Medido en vivo: una ventana de 30 días son **1.666** adjudicaciones y TED devuelve **250 por página** → leer una sola página traía el **15 %** y reportaba éxito. **`--limit` es el techo de la corrida, no el tamaño de página.**
- **Un techo que recorta tiene que decirlo, y solo cuando recorta.** La corrida que se detiene en su límite **loguea con números** (`fetched` contra `window_total`); una **página corta** no avisa, porque significa que la ventana se leyó entera. Avisar en cualquier faltante es el error opuesto, y se corrigió después de medir el log real.
- **Una ventana para un schedule no puede ser una fecha fija.** `--since` es absoluto y obligatorio a propósito (la ventana es decisión del llamador, el código no la inventa), pero un schedule que re-lee desde una fecha fija crece sin techo. `--since-days=N` es la misma decisión en relativo y **se resuelve al ejecutar**: el provider bootea una sola vez, así que una fecha calculada al registrar el schedule quedaría congelada.
- **Traer adjudicaciones no crea leads.** El puente es `WorksLeadImporter`, y desde CLA-622 tiene comando propio (`prospects:import-works-leads`, 45 min después de la ingesta). Es idempotente y **salta las adjudicaciones que ya produjeron un lead**: el costo no crece con el historial mientras la respuesta deja de cambiar. **Importar no es promover** — promover sigue siendo un acto humano, uno a uno (CLA-615).
- **Los tests que afirman CUÁNTOS tasks programados hay existen para que el siguiente sea deliberado.** Agregar el segundo rompió dos de ellos, y eso es el guard funcionando, no un obstáculo.
- **El país de un aviso NO siempre es un país del mercado, y no es un bug (CLA-625).** La ingesta filtra por **país del comprador** (`TedBuyerCountries`: `BEL`/`NLD`/`DEU`), que es un campo distinto del `country_code` del aviso. En las adjudicaciones **multi-país** el aviso lista varios y guarda el primero. Medido: **3 de 5.697 (0,05 %)** traen DK/LT/LU, y sus propios títulos dicen *"Lithuania, Latvia, Germany"*, *"Luxembourg, Belgium"* y *"Denmark, Belgium"*. **No "arreglar" el filtro por esto** — el comprador sí está en el mercado, que es lo que el filtro decide.
- **Traer no es importar, y la distancia entre las dos cosas es una decisión de producto (CLA-622).** En dev hay **5.697 adjudicaciones marcadas y 549 leads**, y **el desfase es intencional**: el usuario decidió no importar las ~4.638 que faltan porque la lista es una **lista de llamadas**, no un directorio, y su valor decae por día. **Si alguien reporta "hay 5.697 marcadores y 549 leads" como bug, la respuesta está acá.** Importar es un comando manual (`prospects:import-works-leads`), idempotente y reversible en el sentido de que no borra nada.
- **Las adjudicaciones de obra tienen su propia pantalla y no se mezclan con la iluminación (CLA-623).** *Werf-opdrachten* / *Works awards* es **solo lectura** y separada: son **hechos publicados**, no concursos que Claesen pueda ofertar, y **no deben pasar nunca por el scoring de iluminación**. Sus filtros responden las preguntas reales: país, mes, con/sin ganador publicado, y **si ya produjo un lead** — ahí se ve, y debe verse, el desfase deliberado entre adjudicaciones marcadas y leads.
- **TED solo sirve ~90 días de historial** (medido: 30 d = 1.666 · 90 d = 5.500 · 180 d = 365 d = desde 2024 = 5.886). **No existe un backfill de dos años que se esté perdiendo**, así que una ventana larga no compra archivo: compra, como mucho, los tres meses que TED todavía sirve.

### Alcance de la ingesta y semántica del CPV (CLA-608, 2026-09-26)

- **`TedCpvScope::CODES` es el alcance declarado de Claesen, no una descripción de lo que TED devuelve.** La query de TED (`classification-cpv=X`) matchea el **subárbol CPV completo** de X — verificado en vivo: `45311000` devuelve avisos cuyo único código es `45311200`, y `31000000` devolvía avisos de aceleradores de partículas y tuberías. `matches()` y `TechnicalFitScorer`, en cambio, matchean **exacto** contra la lista literal.
- **Esa asimetría es deliberada y está fijada por test.** Un aviso admitido por subárbol se ingiere y luego puntúa *fuera* de alcance, para que un humano lo vea en vez de que desaparezca sin rastro. Alinear un lado con el otro es una decisión, no una limpieza — `TedCpvScopeTest` lo fija.
- **El scoring distingue núcleo de adyacente; la ingesta no (CLA-747).** `TedCpvScope::CORE` (la familia de iluminación: mástiles, equipos de alumbrado, instalación de alumbrado y mantenimiento de alumbrado público) y `TedCpvScope::ADJACENT` (construcción deportiva y electricidad general) **parten `CODES` exactamente**, y un test lo fija. En `TechnicalFitScorer`, el componente `cpv_in_scope` da el rubro completo si el aviso trae **algún** código de núcleo, la mitad si trae solo adyacentes y 0 si no trae ninguno. **No depende del orden de los códigos**: TED, Alemania y NRW concatenan los CPV por lote, así que el primero no es el principal. Medido en BOSA: con la regla anterior, 37 de 76 avisos sacaban el mismo 85 técnico porque un solo código eléctrico alcanzaba. La ingesta sigue pidiendo todo `CODES` y la asimetría subárbol/exacto no cambia. **Sin palabras clave del título**, por la decisión de CLA-608.
- **El objeto eléctrico NO se filtra en la ingesta: lo decide una persona en revisión.** El perfil de Claesen (`Claesen_perfil.docx`, sección *"Associated Electrical Installations"*) define el negocio como **electricista de la iluminación** —cuadros y distribución, cableado y conexiones, control de iluminación, todo al servicio del alumbrado— **no** como electricista general de edificio. Pero **el CPV no distingue eso**: `45310000`/`45311000` cubren por igual `"Sportpark Limburg - Elektroinstallation / Mastleuchten"` (sí es Claesen) y `"Neubau Rathaus Erbach - Elektroinstallation"`, `"Starkstrom"`, `"Schwachstrom"` o `"Blitzschutz"` (no lo son). Medido el 2026-09-26: **solo el 4–6 % de los avisos de esos códigos mencionan iluminación en el objeto**; el resto es electricidad general de edificio. La distinción es **nítida y medible** — no un juicio borroso tipo "industria vs administrativo" —, pero **por decisión del usuario (CLA-608, Q2=D) no se mantiene una lista de palabras clave**: el ruido pasa por revisión, que ya muestra `latestNotice.title` y `.description`. **El precio, medido y aceptado: ~95 % del volumen eléctrico se descarta a mano.** No añadir la puerta por palabra sin revisar antes esa decisión.
- **`31000000` está fuera; su lugar lo ocupa `31500000`** (equipos de alumbrado y lámparas). La decisión original era mantenerlo "muy amplio, con otros filtros"; esos filtros nunca se construyeron y no habrían bastado (un filtro de país deja pasar la maquinaria alemana).
- **La ingesta filtra por mercado: `TedBuyerCountries::CODES` = `BEL NLD DEU`** (CLA-608). Antes no filtraba nada: dos tercios de lo almacenado era de países donde Claesen no opera (medido: **1.011 en mercado frente a 3.047 mundial**, adjudicaciones dentro del alcance desde 2026-01). La lista vive en una clase hermana de `TedCpvScope`, **no en config**: el mercado es un hecho del negocio, no un ajuste de entorno, y un mercado por entorno haría la ingesta no reproducible. Está en **alpha-3** porque así filtra TED, distinto del `country_code` en alpha-2 que escribe CLA-583 — hay un test que lo fija.
- **`country_code` es alpha-2 canónico, sin excepciones.** CLA-583 lo normaliza al ingerir y CLA-608 hizo el **backfill** de las filas legadas con una migración (legítimo: el guard append-only es de Eloquent, `GuardsAppendOnlyRecords`, no del esquema). Ya no quedan alpha-3. Cualquier lector futuro puede asumir alpha-2 — y `CommercialPreference` está restringido a alpha-2 por CHECK, así que asumir lo contrario es el bug que CLA-583 arregló y CLA-608 terminó de cerrar.
- **Ninguno de los códigos dudosos de la taxonomía es un hueco (CLA-608, medido).** Aportación neta al alcance en BE/NL/DE desde 2024-01: `34993000` +15, `31213300` +14, `31214510` +0, `34991000` +4. No añadir cláusulas "por si acaso": amplían el subárbol de la query y no compran nada. Si alguien cree que falta un código, que lo mida **contra el alcance completo**, no contra un solo código — medir contra un código dio +58 donde el hueco real era +15.

- **`TedWorksScope` no es un alcance para ofertar: es la lista de a quién llamar (CLA-610).** Seis códigos medidos (`45100000`, `45210000`, `45220000`, `45400000`, `71200000`, `71300000`) de adjudicaciones de obra y diseño — **6.027 avisos** en BE/NL/DE desde 2024-01, ~290/mes. El ganador de un colegio es el cliente al que llamar **antes** de que saque el paquete de iluminación; el electricista que después gana ese paquete es el competidor. **No pasarlo por el scoring de iluminación** (no son concursos que Claesen pueda ofertar) y **no fusionarlo con `TedCpvScope`**: son dos preguntas distintas. La lista se mide, no se elige — `45000000` tenía una aportación única de 3.226 y se rechazó igualmente (arrastra la electricidad que ya ingiere `TedCpvScope`, y una aportación grande no es lo mismo que una útil); los hijos `71220000`/`71320000` aportan **cero**.

### Marcado de adjudicaciones de obra (CLA-612, 2026-09-27)

- **`WorksAward` es el único discriminador honesto de "esto es una adjudicación de obra".** No se puede derivar de los datos guardados (literal: 33 de 299; prefijo: 110 con 30 de iluminación). **El conector lo sabe; los datos no**, así que `FetchTedWorksAwardsJob` escribe el marcador al mapear cada aviso.
- **Tabla aparte, no columna.** `opportunities_notices` es append-only: una columna se escribiría **al crear** y el segundo conector no podría corregirla, así que el que llegara primero ganaría y se perdería el **27 %** de los leads de obra. Misma conclusión (y misma razón) que CLA-565 tomó para los términos: *"tabla aparte por el invariante existente, no por estilo"*.
- **`winner_identifier` se guarda tal cual lo publica TED, sin normalizar.** Normalizar en dos sitios es exactamente como divergen; `WinnerIdentity` es el dueño. Y solo se puebla en avisos ingeridos **después** de este cambio.

- **El contacto del ganador se lee del eForms XML, con `TedWinnerContactParser` (CLA-614).** El buscador de TED publica el nombre y el identificador, **no cómo llegar**; el XML sí. Cadena verificada: `NoticeResult` → `LotResult` (`selec-w`) → `LotTender` → `TenderingParty` → `Tenderer` → `Organization` → **`Company` → `PartyIdentification`/`PartyName`/`PartyLegalEntity`/`PostalAddress`/`Contact`**. Las rutas importan: el nombre va en `cac:PartyName`, no como hijo directo, y el id de la organización va **dentro de `efac:Company`** — buscarlo como hijo de `Organization` no encuentra nada y devuelve `null` en silencio (pasó, y solo lo destapó la fixture real). **Cobertura medida con el parser definitivo: 70 % con email** (la cifra anterior del 44 % era el suelo de un script descartable). **No persistir nunca desde aquí:** escribir el contacto de una persona es el paso de promoción (CLA-615), que es donde el test de interés legítimo de CLA-442 deja de ser preventivo.
- **Pasar siempre `winnerNameHint` cuando se conozca la empresa.** Un aviso puede tener varios ganadores, y devolver el contacto de otra empresa es peor que no devolver ninguno: con una pista que no coincide, el parser devuelve `null` en vez de adivinar.

### Invariantes del módulo

- Los historiales (`OpportunityNotice`, `OpportunityLotRevision`, `OpportunityExposure`, `Feedback`, `PursuitDecision`, `CommercialOutcome`) son **append-only**: `GuardsAppendOnlyRecords` lanza `LogicException` en `update()`/`delete()`.
- Los jobs de ingesta y evaluación **no se programan ni se despachan solos**, salvo los tasks autorizados del scheduler (`opportunities:fetch-notices` para `ted` y `ted-works`, CLA-605/CLA-622; `opportunities:evaluate --source=ted` desde CLA-804). La evaluación de las demás fuentes se dispara a mano con `opportunities:evaluate` (CLA-727). Todo lo demás es decisión operacional aparte.
- **`opportunities:evaluate` es el único disparador de evaluaciones (CLA-727, T3).** Desde **CLA-804** (decisión del usuario, 2026-12-08: «adelante abrelo e implementalo») el scheduler lo corre para TED todos los días a las 07:30 (Europe/Brussels) con `--limit=100 --only-pending`, después de las cargas; esto revierte el «nunca programado» de CLA-727 solo para TED (BOSA se suma en CLA-794). **Una licitación con `submission_deadline_at` estructurado anterior a hoy (fecha de Bruselas) no se evalúa:** no llama a Gemini, no gasta `--limit` y se cuenta como `expired`. Se sigue guardando para la vista de mercado; sin plazo estructurado se evalúa igual. `--limit` sigue obligatorio (1–500, techo de costo porque cada evaluación llama a Gemini) y `--only-pending` por defecto (pendiente = sin evaluación para el último notice; `--force` re-evalúa). **Guard de regla 16:** se niega (`FAILURE`, nada despachado) si `services.gemini.url` no es `https` con host exactamente `europe-west1-aiplatform.googleapis.com`, sin userinfo ni puerto (otras regiones `europe-*` se rechazan).
- **El plazo no resta puntaje (CLA-747, scoring `v2`).** `axis_weights` vale **60/40/0** (técnico/económico/plazo). El eje temporal se sigue calculando y sigue levantando `short_preparation`, pero pesa 0. Las listas usan la fecha de cierre como desempate. Motivo, medido en BOSA: el Jubelpark (alumbrado público, cerraba en 4 días) sacaba 66 y un lote de vivienda (66 días) sacaba 89 con el mismo encaje técnico. Los entornos ya sembrados reciben la fila por la migración `2026_11_29_100000`, que es idempotente, **no siembra nada en una base vacía** (respeta "habilitar el módulo no siembra nada") y tiene un `down()` que no borra historial. Los entornos nuevos la reciben por el seeder. Reevaluar requiere `opportunities:evaluate --force`, porque `--only-pending` ignora la versión.
- **Toda lista de oportunidades usa `OpportunityRanking` (CLA-747).** Ordena por el fit de la última evaluación (descendente) y después por la fecha de cierre de la última publicación (ascendente). Las oportunidades sin puntaje y las fechas desconocidas van al final. "Última" usa la misma definición que `latestEvaluation`/`latestNotice`, así que el orden siempre corresponde a la fila que se muestra. La usan el review workspace (*Kansen*) y el digest semanal; antes no ordenaban por nada y la calibración no se veía. Una lista nueva tiene que usar esta clase y no armar su propio orden.
- El gate de **Cero Complacencia** de `OpportunityEvaluator::resolveTier()` no se relaja: ningún tier distinto de `Incomplete` sin extracción exitosa de Gemini (CLA-573).
- **Una medición que contradice una premisa se registra aunque invalide el ticket en curso** (CLA-566, CLA-570, CLA-591, CLA-607). Es la razón de ser de la mitad de los tickets del módulo.

### Archivos clave
```
Modules/Opportunities/Support/TedCpvScope.php
Modules/Opportunities/Jobs/FetchTedNoticesJob.php
Modules/Opportunities/Console/Commands/FetchOpportunityNoticesCommand.php
Modules/Opportunities/Scoring/OpportunityEvaluator.php
Modules/Opportunities/Providers/OpportunitiesServiceProvider.php
```
