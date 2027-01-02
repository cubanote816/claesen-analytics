# Production Readiness — CAFCA Intelligence Hub

> Checklist para staging y producción. Ejecutar en orden antes de cualquier deploy.
> Última actualización: 2026-12-02 (CLA-773 — URL de Gemini exacta `europe-west1`; historia CLA-576 / CLA-577)

---

## ⚠️ A CONFIRMAR ANTES DEL DEPLOY DE CLA-773 — residencia de datos de IA

**Leer antes del próximo deploy.** Ambos puntos son de cumplimiento (RGPD /
residencia UE). Historia: hasta CLA-736 (2026-12-01) producción enviaba
Gemini a EE. UU. (`us-central1`); CLA-736 la movió a `europe-west1`. Hoy el
punto 1 es una **confirmación** del valor, porque el código ahora falla
cerrado. Son cambios de `shared/.env` en `prod-priv-01`, sin deploy de código.

### 1. `GEMINI_API_URL` de producción debe ser exactamente la URL https de `europe-west1` y estar definida (CLA-736 / CLA-773, confirmar antes del deploy)

Desde CLA-773 **no existe ningún default de URL** en el código
(`config/services.php` lee `env('GEMINI_API_URL')` tal cual). Una URL ausente
o insegura (no `https`, con userinfo o puerto, o cuyo host no sea
`<región>-aiplatform.googleapis.com`) **detiene TODO Gemini** (falla cerrado,
sin enviar el token). Un host Google https de otra región (p. ej.
`us-central1`) solo registra un warning y la llamada sigue, enviando datos
fuera de la UE. Por tanto producción **debe** definir la URL de `europe-west1`
(`https://europe-west1-aiplatform.googleapis.com/v1/projects/<p>/locations/europe-west1/publishers/google/models/<m>:generateContent`);
confirmar el valor real antes del deploy.

```bash
# En prod-priv-01, como bert:
#   shared/.env  →  la URL debe llevar europe-west1 en el host y en la ruta
#   (historia, CLA-576: antes tenía us-central1 en ambos sitios; CLA-736 lo corrigió):
GEMINI_API_URL=https://europe-west1-aiplatform.googleapis.com/v1/projects/gen-lang-client-0849598291/locations/europe-west1/publishers/google/models/gemini-2.5-flash:generateContent

# Obligatorio después de editar shared/.env sin deploy completo (regla 7):
infrastructure/scripts/reload-config.sh    # config:clear + config:cache + reload php8.4-fpm
```

Verificación posterior: `php artisan tinker` → `config('services.gemini.url')`
debe ser **exactamente** `https://europe-west1-aiplatform.googleapis.com/v1/projects/<p>/locations/europe-west1/publishers/google/models/<m>:generateContent`
(https, host exacto, sin userinfo ni puerto, un único segmento `/locations/europe-west1/`); que solo *contenga* `europe-west1` no alcanza. **No borrar** la línea `GEMINI_API_URL`: sin
ella no hay default y Gemini queda detenido.

### 2. `ANTHROPIC_API_KEY` — decisión pendiente (CLA-577)

Decisión del usuario (2026-09-21): **no usar Claude por la API directa de
Anthropic.** Hoy `ClaudeVisionService` (4 rutas POST vivas de FieldOps) envía
cada foto de técnico a `api.anthropic.com`, sin residencia UE. Mientras
CLA-577 no se implemente (migrar a Claude vía Vertex AI UE, o desactivar):

```bash
# Corta el envío de fotos HOY, sin tocar código ni romper la PWA:
#   shared/.env  →  ANTHROPIC_API_KEY=        (vacío)
infrastructure/scripts/reload-config.sh
```

El servicio degrada limpio con la clave vacía (`status: unknown`, el técnico
cae al formulario manual — comportamiento válido por diseño, no un error).
**No aplicar sin confirmar con el usuario**: apaga una función que FieldOps
usa hoy.

### 3. Al desplegar cualquier entorno nuevo

`GEMINI_SERVICE_ACCOUNT_PATH` debe apuntar a un JSON de service account real
(`gemini-vision-service@gen-lang-client-0849598291`, rol `aiplatform.user`).
Es gitignored y **no se comparte entre git worktrees** — copiarlo del checkout
principal o emitir uno nuevo en IAM.

---

## Criterios para NO desplegar

Detener el deploy si cualquiera de estas condiciones se cumple:

- [ ] **Test Gate no pasado** — falta tests requeridos o waiver documentado (ver `test-gate-harness.md`)
- [ ] Tests de la suite relevante fallan
- [ ] Hay migraciones sin ejecutar en staging que están en `main`
- [ ] El scheduler no está activo en producción
- [ ] Variables de entorno requeridas no están configuradas
- [ ] Existe una migración `down()` sin probar si el rollback es necesario
- [ ] Hay jobs en cola fallando sin investigar
- [ ] El commit no tiene GO técnico del auditor
- [ ] **`GEMINI_API_URL` de producción no es exactamente la URL https de `europe-west1`** (host `europe-west1-aiplatform.googleapis.com` y ruta `/locations/europe-west1/`, sin userinfo ni puerto; no basta otra región `europe-*`; CLA-736/CLA-773, regla 16 de `CLAUDE.md`) — ver la sección de residencia de datos al inicio de este documento

---

## Checklist general de deploy

### Pre-deploy

- [ ] Backup de la base de datos MySQL antes de cualquier migración
- [ ] Revisar `git log main..HEAD` — confirmar que no hay cambios no intencionados
- [ ] `php artisan test --testsuite=Modules` pasa en staging
- [ ] Variables de entorno del módulo afectado configuradas en staging/producción
- [ ] Comunicar ventana de mantenimiento si la migración es destructiva

### Migraciones

```bash
# Ver qué migraciones están pendientes
php artisan migrate:status

# Ejecutar migraciones (staging primero, producción después)
php artisan migrate --force

# Verificar que no hay errores
php artisan migrate:status
```

- [ ] Ejecutar en staging y verificar sin errores
- [ ] Probar rollback en staging si hay duda: `php artisan migrate:rollback`
- [ ] Ejecutar en producción solo tras validación en staging

### Post-deploy

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
sudo systemctl reload php8.4-fpm   # obligatorio — ver nota opcache abajo
```

- [ ] Reiniciar queue workers después de deploy
- [ ] Verificar que el scheduler sigue activo: `php artisan schedule:list`
- [ ] Smoke tests de los endpoints afectados

**opcache.validate_timestamps=0 en prod-priv-01** (`/etc/php/8.4/fpm/conf.d/10-opcache-prod.ini`): PHP-FPM nunca vuelve a leer archivos en disco por su cuenta. `config:cache` reescribe el archivo pero los workers siguen sirviendo el bytecode viejo hasta un `systemctl reload php8.4-fpm`. `infrastructure/scripts/deploy.sh` ya hace este reload (paso 9) para deploys completos — pero si editás `shared/.env` a mano **sin** pasar por deploy.sh, correr `infrastructure/scripts/reload-config.sh` (nuevo, ver `commands-runbook.md`) o el reload manual. Sin esto, un cambio de `.env` puede parecer aplicado (el archivo cacheado ya tiene el valor nuevo) pero el tráfico real sigue viendo el valor viejo — así se manifestó CLA-232 (login de Azure roto por `SESSION_DOMAIN` desincronizado).

---

## Checklist específico — Espejo CAFCA de Electro Bertels (CLA-838)

> `.env.example` **no se pudo actualizar** (la ruta está bloqueada por el harness): los nombres de variable viven aquí.

1. **Variables en `shared/.env`** (solo nombres; los valores no van al repo). Obligatoria: `DB_DATABASE_SQLSRV_BERTELS` (nombre de la base `CAFCA`; sin ella el comando sale con error claro y no hace nada). Opcionales, por defecto toman el valor de la conexión `sqlsrv` de Claesen (mismo servidor y credenciales): `DB_HOST_SQLSRV_BERTELS`, `DB_PORT_SQLSRV_BERTELS`, `DB_USERNAME_SQLSRV_BERTELS`, `DB_PASSWORD_SQLSRV_BERTELS`, `DB_CHARSET_SQLSRV_BERTELS`, `DB_ENCRYPT_SQLSRV_BERTELS`, `DB_TRUST_SERVER_CERTIFICATE_SQLSRV_BERTELS`. Después de editar: `infrastructure/scripts/reload-config.sh`.
2. **DBA:** comprobado el 2026-12-16: el login de la app (`CAFCA`, schema por defecto `CAFCA`) ya lee `CAFCA.project`, `CAFCA.relation` y `CAFCA.employee`; no hace falta pedir nada. Ese login también puede escribir (ver `known-risks.md`).
3. **Migraciones:** `php artisan migrate --force` crea `bertels_mirror_projects`, `bertels_mirror_relations`, `bertels_mirror_employees` y `bertels_mirror_sync_runs` (MySQL local, no tocan SQL Server).
4. **Primer paso en producción, antes de dejar actuar al scheduler:** `php artisan bertels:sync-cafca-mirror --dry-run`. Confirma en producción los nombres de columna de CAFCA. Ya se contrastaron con `INFORMATION_SCHEMA` de la base `CAFCA` (2026-12-16): clientes usan `vat` (no `btwnr`) y no tienen columna de contacto, así que el espejo no guarda nombre de contacto; `relation.country` y `relation.language` son códigos numéricos (`smallint`). Si alguna columna faltara, el dry-run falla y hay que corregir el servicio antes de sincronizar. Luego una corrida real manual y revisar `bertels_mirror_sync_runs`.
5. **Rollback:** quitar `DB_DATABASE_SQLSRV_BERTELS` y recargar config; el comando queda inerte. Ninguna tabla de Claesen cambia.
6. **Histórico de proyectos (CLA-859), una sola vez después del deploy:** `sudo -u www-data php artisan bertels:sync-cafca-mirror --dry-run --full` (cuenta todos los proyectos) y luego `sudo -u www-data php artisan bertels:sync-cafca-mirror --full --source=manual`. Sin migraciones. No correrlo a las 04:30: si coincide con la corrida programada, se omite por el lock.

---

## Checklist específico — FieldOps: «Open in LightAtlas» (CLA-936, 022 D2)

El botón «Open in LightAtlas» de la ficha y la edición del complejo abre `{origen}/map/sites/{id}` en una pestaña nueva. El origen sale de `fieldops.lightatlas_url` (env `LIGHTATLAS_URL`); si no está definida, de `fieldops.field_app_url` (env `FRONTEND_URL`); sin ninguna, el botón no se muestra.

1. **Paso del dueño tras el deploy** (solo nombre de variable; el valor no va al repo): en `shared/.env` de prod-priv-01 poner `LIGHTATLAS_URL=` con el origen de la app de LightAtlas (esquema + dominio, sin ruta; una barra final se ignora) y ejecutar `infrastructure/scripts/reload-config.sh` (regla 7: sin ese reload, PHP-FPM sigue viendo el valor viejo). Comprobar en una ficha de complejo que el botón abre `{origen}/map/sites/{id}` en LightAtlas.
2. **Si no se define:** el botón usa `FRONTEND_URL`. No está verificado que `FRONTEND_URL` de producción sea el origen de LightAtlas (en `decisions-log.md` aparece ligado a otras apps); si no lo es, el botón llevaría a otra app: definir `LIGHTATLAS_URL` antes de usarlo.
3. **Rollback:** quitar `LIGHTATLAS_URL` y recargar config; vuelve al origen de `FRONTEND_URL`. Sin migraciones ni datos afectados.

---

## Checklist específico — Módulo Mailing

### Migraciones Fase 2 (ya aplicadas si estás en `main`)

```bash
# Tablas Fase 2:
# mailing_campaigns: audience_type, audience_filters, scheduled_at, timezone
# mailing_campaigns: ab_subject_b, ab_split_percent, ab_winner_*, ab_test_started_at
# mailing_campaigns: followup_campaign_id, followup_trigger, followup_delay_hours, followup_dispatched_at
# mailing_messages: ab_variant
# mailing_contact_preferences (tabla nueva)
# mailing_deliverability_alerts (tabla nueva)
php artisan migrate --force
```

### Variables de entorno requeridas

```env
MAILING_SEND_DELAY_MS=<delay en ms entre envíos; mínimo 2000 (Exchange Online: 30 mensajes/min por buzón). No usar 500>
MAILING_RUN_BUDGET_SECONDS=<segundos de envío por tramo del job inline; por defecto 20. Debe cumplir 20 + 47 + arranque < 85 ($timeout del job) < 90 (redis retry_after)>
MAILING_FROM_ADDRESS=<remitente de campañas; buzón compartido dedicado, ej. sport@claesen-verlichting.be. Sin valor = MAIL_FROM_ADDRESS>
MAILING_FROM_NAME=<nombre visible de las campañas, ej. "Bert Bertels | Claesen Outdoor Lighting">
MAILING_REPLY_TO=<a dónde van las respuestas humanas; sin valor = MAIL_FROM_ADDRESS>
MAILING_NDR_INBOX=<buzón de rebotes; sin valor = MAILING_FROM_ADDRESS (los NDR vuelven al remitente)>
MAILING_NDR_UNPROCESSED_FOLDER=<carpeta donde se mueven sin leer los mensajes que no son rebotes; por defecto "Mailing - not processed">
MAILING_UNSUBSCRIBE_DOMAIN=<dominio para links de baja>
MAILING_TRACKING_DOMAIN=<host público para píxel y clics: https://service.claesen-verlichting.be. Sin valor = APP_URL (interno, no funciona fuera de la red)>
```

### Dominio público de tracking (CLA-654/656)

El píxel de apertura y los links de clic de las campañas se generan sobre `MAILING_TRACKING_DOMAIN`. `APP_URL` (`backoffice.claesen.local`) solo resuelve dentro de la red privada. `www.claesen-verlichting.be` es el sitio de marketing y devuelve 404 en `/mailing/track/*`. `backend.claesen-verlichting.be` ya no está disponible (NXDOMAIN). Las tres cosas se comprobaron el 2026-11-07. El host público es `service.claesen-verlichting.be`, que está en `sbapu03` y ya reenvía `/api/` al backend: no hace falta DNS ni TLS nuevos.

Orden, cada paso antes del siguiente:

1. **Nginx en `sbapu03`:** copiar `infrastructure/nginx/sbapu03/snippets/mailing-tracking.conf` a `/etc/nginx/snippets/` y agregar `include /etc/nginx/snippets/mailing-tracking.conf;` dentro del `server { }` HTTPS de `service.claesen-verlichting.be`. Ese vhost no está en este repo. Confirmar que el `proxy_pass` del snippet coincide con el del `location /api/` de ese vhost. Después: `sudo nginx -t && sudo systemctl reload nginx`. El snippet solo deja pasar `GET`/`HEAD` sobre las dos rutas con el formato exacto de token y hash; el resto de `/mailing/track/` da 404 y nada más de `/mailing/` (incluido `preferences`) se expone. Usa `^~`, así que una regla de assets estáticos como `location ~* \.(gif|...)$` no se queda con el píxel.
2. **Comprobar el proxy antes de tocar la app:** `curl -I https://service.claesen-verlichting.be/mailing/track/open/<64 caracteres alfanuméricos>.gif` → `200` con `Content-Type: image/gif`.
3. **Backend (`shared/.env` en `prod-priv-01`):** `MAILING_TRACKING_DOMAIN=https://service.claesen-verlichting.be`, luego `infrastructure/scripts/reload-config.sh` (con `opcache.validate_timestamps=0`, sin recargar php-fpm sigue vivo el valor viejo; ver CLA-232) y reiniciar los queue workers.
4. **Deploy del código:** mergear a `main` **despliega** (`.github/workflows/deploy.yml` corre en `push` a `main`). Sin la variable, el código nuevo usa `APP_URL` y se comporta como antes.
5. **Verificación desde fuera de la red:** enviar una campaña de prueba, abrirla y hacer clic, y comprobar que se registren los eventos de apertura y clic.

Los correos ya enviados conservan la URL interna; la corrección aplica a los envíos posteriores.

IP del cliente (CLA-661): todo lo que entra por el túnel desde `192.168.60.10` llega con `REMOTE_ADDR` 127.0.0.1. `bootstrap/app.php` confía solo en ese salto y solo en `X-Forwarded-For` (`trustProxies(at: '127.0.0.1', headers: HEADER_X_FORWARDED_FOR)`), así que `$request->ip()` es la IP que agrega el borde y el tracking, Turnstile, el anti-spam y los límites `throttle` (incluido el del login) trabajan por IP real. Requisito para que no se pueda falsear: **todo `location` de `192.168.60.10` que haga `proxy_pass` a `127.0.0.1:9443` tiene que definir `proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;`** (auditado el 2026-11-07: safety, fieldops, service y el snippet de tracking). Un vhost nuevo que lo omita deja pasar el `X-Forwarded-For` del cliente. La decisión de URLs de storage (`AppServiceProvider::servesLocalStorageUrls`) lee `REMOTE_ADDR`, no `ip()`.

### Remitentes de Claesen: backoffice@ (CLA-699)

El código solo no cambia el correo en producción: con `MAIL_FROM_ADDRESS=offerte@` y alias vacíos todo sigue saliendo de un buzón existente. El cambio a `backoffice@` es un paso de configuración aparte (lo ejecuta el usuario):

1. **Prerrequisito:** en Exchange, «Turn on sending from aliases» guardado (puede tardar hasta 60 min) y `backoffice@claesen-verlichting.be` como alias de `sport@claesen-verlichting.be`.
2. **Backup acotado** (solo estas dos líneas, sin imprimir otros valores de `.env`): `grep -E '^(MAIL_FROM_ADDRESS|MICROSOFT_GRAPH_MAILBOX_ALIASES)=' shared/.env > shared/.env.cla699.bak` (si una no existe, anotarlo).
3. **Editar** en `shared/.env`: `MAIL_FROM_ADDRESS=backoffice@claesen-verlichting.be` y `MICROSOFT_GRAPH_MAILBOX_ALIASES=backoffice@claesen-verlichting.be=sport@claesen-verlichting.be`.
4. **Mantener explícitos** `MAILING_FROM_ADDRESS=sport@…` y `MAILING_REPLY_TO=offerte@…`: `ProspectCampaignMail` cae a `mail.from.address` si faltan, y las campañas saldrían de backoffice@.
5. **Recargar:** `infrastructure/scripts/reload-config.sh` y `php artisan queue:restart` (los workers conservan la config vieja si no).
6. **Verificar:** pedir un código de acceso nuevo hacia un buzón externo; la cabecera `From` debe mostrar `backoffice@claesen-verlichting.be` y el cuerpo el aviso de mensaje automático.
7. **Rollback:** restaurar solo esos dos valores desde el backup; si alguna de las dos claves (`MICROSOFT_GRAPH_MAILBOX_ALIASES` o `MAIL_FROM_ADDRESS`) no existía antes, el rollback elimina esa línea en vez de restaurarla (no tocar ninguna otra clave), repetir `reload-config.sh` + `php artisan queue:restart`.

La migración `set_claesen_quote_mail_sender` (offerte@ para los presupuestos de la web) corre con el deploy y es compatible con ambos estados.

### Scheduler (debe estar en crontab)

```bash
# Añadir al crontab del servidor
* * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1
```

Commands programados de Mailing:
- `mailing:dispatch-scheduled` — despacha campañas programadas
- `mailing:parse-bounces` — parsea NDR del inbox
- `mailing:ab-select-winner` — selecciona ganador A/B
- `mailing:dispatch-followups` — despacha follow-ups
- `mailing:check-deliverability-alerts` — verifica umbrales

### Queue workers

```bash
# Verificar que los workers están activos
php artisan queue:work --queue=default,mailing

# O via Supervisor (recomendado en producción)
supervisorctl status
```

### Smoke tests de Mailing en staging

```bash
# 1. Comandos con dry-run
php artisan mailing:parse-bounces --dry-run
php artisan mailing:dispatch-scheduled --dry-run
php artisan mailing:ab-select-winner --dry-run
php artisan mailing:dispatch-followups --dry-run
php artisan mailing:check-deliverability-alerts --dry-run

# 2. Tests de la suite
php artisan test --testsuite=Modules --filter=Mailing
```

### Validación funcional en staging

- [ ] Crear campaña interna (a email de prueba)
- [ ] Verificar header `List-Unsubscribe` en correo recibido
- [ ] Verificar header `X-Mailing-Token` en correo recibido
- [ ] Verificar que el pixel de apertura responde 200 (GIF 1x1)
- [ ] Verificar que el click redirect funciona y registra evento
- [ ] Probar flujo de baja via link en el correo
- [ ] Verificar que la baja aparece en `mailing_suppression_list`
- [ ] Probar página de preferencias de categoría
- [ ] Verificar que scheduled campaigns se despachan con `mailing:dispatch-scheduled`
- [ ] Verificar que las alertas de entregabilidad se generan si se supera umbral

---

## Checklist específico — Módulo Safety

### Variables de entorno

```env
# Safety usa disco local (ya configurado en config/safety.php)
# No hay variables de entorno adicionales requeridas más allá de las de Laravel
```

### Validación funcional en staging

- [ ] `GET /v1/login` con credenciales válidas retorna token Sanctum
- [ ] `GET /v1/safety/checklists` con token válido retorna checklists
- [ ] `POST /v1/safety/inspections` crea inspección correctamente
- [ ] `GET /v1/safety/inspections/{id}/pdf` descarga PDF
- [ ] `GET /v1/safety/compliance` retorna estado de compliance
- [ ] Verificar que `project_manager` no puede ver inspecciones de otros usuarios

---

## Checklist específico — Magazijn (KNX-77, KNX-78, KNX-79)

### Módulo y sección del panel (KNX-77, KNX-78)

- [ ] `DB_DATABASE_SQLSRV_BERTELS` definido (base `CAFCA`); Magazijn lee esa conexión (`MAGAZIJN_CAFCA_CONNECTION`, por defecto `sqlsrv_bertels`) solo con `SELECT`.
- [ ] `php artisan migrate`: crea `magazijn_sync_runs`, `magazijn_products` (con `unit_price`), `magazijn_stock_levels`, `magazijn_stock_counts`; no cambia tablas existentes.
- [ ] `php artisan magazijn:sync` una vez a mano y comprobar `Estado: ok`; después lo corre el scheduler cada hora de 6:00 a 19:00 (necesita el cron de `schedule:run`).
- [ ] Código de barras: por defecto `stock.ref` (EAN-13). Confirmar escaneando una etiqueta real; solo si no coincide, `MAGAZIJN_CAFCA_BARCODE_COLUMN`.
- [ ] "Sincronizar ahora" (panel `bertels` → Magazijn → Sync CAFCA) usa `Artisan::queue` en la cola `default`: lo procesa el worker existente (`queue:work --queue=default,mailing`, ver "Queue workers"). Reiniciar los workers tras el deploy.
- [ ] Guía de usuario en + nl publicada con el módulo; revisión del texto NL pendiente (dirección).

### Escritura de conteos a CAFCA (KNX-85)

**Apagado por defecto.** Con el interruptor apagado nada puede llegar a CAFCA (la conexión de escritura ni se crea) y la UI oculta las acciones.

- [ ] `php artisan migrate`: añade `magazijn_cafca_writes` (auditoría), cuatro columnas `cafca_*` en `magazijn_products` y el permiso `magazijn.write_cafca` (admin; no `warehouse_worker`). Aditiva; no cambia tablas de CAFCA.
- [ ] `MAGAZIJN_CAFCA_WRITEBACK` ausente o `false` tras el deploy; `php artisan magazijn:sync` para llenar las columnas nuevas del espejo.
- [ ] **Piloto** (un artículo, oficina presente): ver `docs/ai/commands-runbook.md` → "Escritura a CAFCA desde Magazijn (KNX-85)". Verificar con consultas de solo lectura y en el cliente CAFCA antes de dejarlo encendido.
- [ ] Cada persona que firme necesita `users.cafca_login` vinculado (formulario de usuarios Bertels) a un usuario activo de `CAFCASYSTEM.CAFCA.[user]` (único, login de ≤ 15 caracteres); si no, la UI lo dice y no escribe. KNX-86: `php artisan migrate` (añade `bertels_mirror_cafca_users` y `users.cafca_login`, aditivas), luego `bertels:sync-cafca-mirror --dry-run` (debe informar `cafca_users: N`) y una corrida real antes de vincular; el e-mail ya no firma.
- [ ] Rollback = nueva toma de stock con la cantidad anterior (auditoría `magazijn_cafca_writes.quantity_before`); apagar el interruptor + `config:cache`.
- [ ] Pendiente T0 (proveedor/DBA): login SQL de solo lectura y `magazijn_writer` con permisos mínimos; mientras tanto la seguridad es la lista cerrada de sentencias del código.

### Zonas compartidas (MAG-24)

- [ ] `php artisan migrate`: añade `magazijn_zones` y `magazijn_zone_claims`. Aditiva; no cambia tablas existentes ni toca CAFCA.
- [ ] `MAGAZIJN_ZONE_CLAIM_MINUTES` ausente (por defecto 30 minutos de inactividad); si se cambia: `config:cache` y reiniciar workers.
- [ ] Panel Bertels → Magazijn → Zones: el nombre de una zona propia es único (sin distinguir mayúsculas) y nunca el de un almacén de CAFCA; `GET /api/v1/magazijn/warehouses` y «Locatie toewijzen» también ofrecen las zonas propias activas.
- [ ] Las rutas nuevas (`zones`, `zones/{name}/claim`, `my-counts`) usan el mismo acceso Magazijn y nunca escriben en CAFCA. Rollback: ignorar las tablas (el claim es solo un aviso); la app anterior no las usa.

### Presencia en zonas en vez de claims (MAG-26)

- [ ] `php artisan migrate`: añade `magazijn_zone_presences` (única por zona + persona). Aditiva; `magazijn_zone_claims` no se toca ni se borra (queda sin uso). No toca CAFCA.
- [ ] `MAGAZIJN_ZONE_PRESENCE_MINUTES` ausente (por defecto 15 minutos de inactividad); sustituye a `MAGAZIJN_ZONE_CLAIM_MINUTES` (ya no se lee). Si se cambia: `config:cache` y reiniciar workers.
- [ ] `POST|DELETE zones/{name}/presence` nunca devuelven 409/403; `GET zones` devuelve `present[]` en vez de `claim`; `zones/{name}/claim` sigue una versión como alias obsoleto (nunca 409) para la app anterior. Rollback: ignorar la tabla nueva; la app anterior seguiría funcionando con los alias.
- [ ] Panel Zones: columna «Werkt hier» (nombres + «laatst actief HH:MM», ordena por actividad más reciente); «Last counted / Last counted by» siguen «Counted since» («—» si no hay conteos desde la fecha).

### Fecha de inicio del inventario, zonas clicables y columnas (MAG-25)

- [ ] `php artisan migrate`: añade `magazijn_settings` (ajuste central `inventory_since`). Aditiva; no toca CAFCA. Sin fila = sin fecha = comportamiento anterior. Rollback: ignorar la tabla (la app anterior no lee `inventory_since`).
- [ ] Panel Bertels → Magazijn → Zones: la acción «Inventarisdatum» guarda/borra la fecha y se ve quién y cuándo; Voorraad y Zones la usan como valor inicial de «Counted since»; `GET /api/v1/magazijn/me` devuelve `inventory_since`.
- [ ] Una fila de Zones abre Voorraad filtrado por la zona; `GET products?zone=` no exige presencia.
- [ ] Etiqueta de invitado corta «Guest (LOGIN)» en panel y API; arrastrar el borde de una cabecera cambia el ancho (guardado en el navegador), doble clic lo restablece; nada afecta al panel Claesen.

### Asistente AI "Invullen met AI" (MAG-15)

**Apagado por defecto** (`MAGAZIJN_AI_ENABLED` ausente o `false`): `POST /api/v1/magazijn/candidates/analyze` responde 503 `ai_disabled` y `/me` da `ai_assistant: false`. Las fotos de la caja se envían al proveedor de AI (hoy Anthropic); el endpoint no las guarda. Todos los usuarios de la app (invitados incluidos) pueden usarlo: límite 10/min por usuario.

- [ ] `ANTHROPIC_API_KEY` definida en producción (no leer ni copiar `.env`; confirmar con quien administra el servidor). Sin clave `/me` da `ai_assistant: false` aunque el interruptor esté encendido.
- [ ] Proveedor/modelo: tarea `product_photo_analysis` de Intelligence (`AI_PRODUCT_PHOTO_ANALYSIS_PROVIDER` / `_MODEL`, por defecto `anthropic` + `ANTHROPIC_VISION_MODEL`; o panel AI providers). El modelo debe estar en `intelligence.ai.providers.anthropic.models`. Cambiar de proveedor no requiere código de Magazijn (ver `docs/ai/commands-runbook.md` → "Asistente AI de Magazijn").
- [ ] Precios del modelo cargados en `ai_model_prices` para que el coste de `ai_usage_events` (feature `product_photo_analysis`, módulo `magazijn`) no quede sin precio.
- [ ] Probar con una caja real tras encenderlo; revisar la descripción, la marca y que un código de barras ilegible quede vacío. Apagar de emergencia: `MAGAZIJN_AI_ENABLED=false` + `config:cache`.
- [ ] Aviso a la dirección: las fotos de producto salen hacia el proveedor de AI; el usuario revisa siempre el resultado antes de guardar.

### Último conteo, «Geteld sinds» y último movimiento (MAG-23)

Sin interruptor: es lectura. CAFCA solo recibe `SELECT` (la guardia de `magazijn_cafca` sigue bloqueando todo lo demás); no cambia nada del write-back.

- [ ] `php artisan migrate`: crea `magazijn_cafca_activity` y `magazijn_cafca_history_state`, añade 4 columnas nulas `history_*` a `magazijn_sync_runs` y un índice en `magazijn_cafca_writes.cafca_history_id`. Aditiva.
- [ ] **Antes del primer sync en producción**: `php artisan magazijn:sync --dry-run` (un solo `SELECT max(id)`); revisar `ids 0–500000 de N` y las ejecuciones que faltan. Confirmar con el DBA que `stock_history` tiene índice por `id` (clave primaria) y que las columnas `[date]`, `[user]`, `user_crea`, `source` existen en el CAFCA de Bertels.
- [ ] Carga sobre CAFCA: cada corrida horaria hace como mucho `MAGAZIJN_HISTORY_CAP` / `MAGAZIJN_HISTORY_CHUNK` (500 000 / 25 000 = 20) pares de consultas de rango por clave primaria, y solo hasta que se pone al día (~22 corridas); luego solo las filas nuevas. Si el DBA ve carga, bajar `MAGAZIJN_HISTORY_CAP`/`_CHUNK` y `config:cache`; no hace falta código.
- [ ] Mientras se pone al día, «Laatst geteld» (origen CAFCA) y «Laatste beweging» pueden estar vacíos; «Laatst geteld» de la app funciona desde el primer momento.
- [ ] Contrato nuevo para la app: `last_counted`, `last_movement_at` y `counted_since` (ver `docs/api/magazijn-v1-openapi.yaml`). Los campos añadidos no rompen la app actual.

### Modo invitado (MAG-12)

**Apagado por defecto** (`MAGAZIJN_GUEST_ENABLED` ausente o `false`). Riesgo aceptado por el usuario (S2): sin PIN ni código, cualquiera en la red privada del almacén puede contar y escribir a CAFCA con el login de cualquier usuario CAFCA activo. Sin allowlist de IP (la app solo corre en la red privada).

- [ ] `php artisan migrate`: añade 4 columnas nulas `guest_*` a `magazijn_stock_counts`, `magazijn_location_changes` y `magazijn_cafca_writes`. Aditiva.
- [ ] `bertels:sync-cafca-mirror` al día: la lista de invitados sale de `bertels_mirror_cafca_users` (activos, login único y ≤ 15).
- [ ] Antes de encender: avisar a quien responde del almacén de que el usuario CAFCA elegido es quien figura en CAFCA; si `MAGAZIJN_CAFCA_WRITEBACK` sigue apagado, los conteos de invitado solo se guardan.
- [ ] Interruptor de emergencia: `MAGAZIJN_GUEST_ENABLED=false` + `php artisan config:cache`; las sesiones de invitado terminan con 403 `guest_disabled`. Detalle: `docs/ai/commands-runbook.md` → "Modo invitado de Magazijn (MAG-12)".
- [ ] La cuenta técnica `gast@magazijn.invalid` (rol `warehouse_worker`) no debe tener permisos extra ni login Microsoft.

### Import de Inventaris.xlsx (KNX-82)

Una sola vez, con el archivo real de la oficina (datos de negocio: no va al repositorio ni a git). Requiere `magazijn:sync` ya corrido (el import enlaza por `magazijn_products.reference`).

- [ ] `php artisan migrate`: crea `magazijn_inventory_archive_lines` (aditiva, reversible); no cambia tablas existentes.
- [ ] Subir `Inventaris.xlsx` al servidor fuera del árbol desplegado (p. ej. `/tmp`) y borrarlo al terminar.
- [ ] **Primero `--dry-run`**: `php artisan magazijn:import-inventaris /tmp/Inventaris.xlsx --archive=2025 --counts=2026 --user=<email del usuario activo que lo corre> --dry-run`. Revisar filas leídas, líneas de archivo (nuevas/existentes), conteos a registrar, omitidos (ya contados) y sin coincidencia. No escribe nada; salida `0`.
- [ ] Sin `--dry-run`, con el mismo comando: archiva 2025 y registra los conteos de 2026 bajo ese usuario (historial + stock). Repetirlo no duplica nada. Salida `1` y nada escrito si el archivo, la hoja o el usuario no son válidos.
- [ ] Comprobar en el panel `bertels` → Magazijn → Archief (lista, filtros y export) y en Voorraad los productos contados.

### Productos fuera de CAFCA — "Nieuwe producten" (MAG-11)

Candidatos que el almacén reporta desde la app y que la oficina da de alta en CAFCA a mano. Solo escribe en MySQL propio; CAFCA se lee a través del espejo existente.

- [ ] `php artisan migrate`: crea `magazijn_candidates` y `magazijn_candidate_counts` y añade `magazijn_products.supplier_reference` (aditiva, reversible); no cambia columnas existentes ni toca CAFCA.
- [ ] `php artisan magazijn:sync` una vez a mano tras el deploy: llena `supplier_reference` (`stock.supp_ref`, solo `SELECT`) en el espejo. Si la columna real de CAFCA no se llama `supp_ref`, el sync falla en lectura: confirmar con una consulta de solo lectura antes del deploy.
- [ ] Fotos de candidatos: Media Library, colección `photos`, disco `public` (`MEDIA_DISK`); `php artisan storage:link` ya hecho; JPEG/PNG/WebP hasta 5 MB, máximo 5 por candidato.
- [ ] Una sola vez, con el archivo real: `php artisan magazijn:import-candidates /tmp/Inventaris.xlsx --user=<email> --sheet=2026 --dry-run` (solo la hoja 2026, decisión del usuario: ≈312 candidatos; no escribe nada) y después el mismo comando sin `--dry-run`. Repetirlo no duplica. Borrar el archivo de `/tmp` al terminar.
- [ ] Comprobar en el panel `bertels` → Magazijn → Nieuwe producten: lista, filtros, "Is bestaand artikel", "Aangemaakt in CAFCA", "Afwijzen" y la exportación a Excel; con un usuario Claesen no `super_admin` la pantalla da 403.

### Anti-duplicados de productos nuevos (MAG-32)

Freno en el servidor para reportes repetidos, "Telling ongeldig maken" y "Dubbel van kandidaat…". Solo MySQL propio; no toca CAFCA ni los conteos de stock.

- [ ] Desplegar el **backend antes que la app**: una app vieja recibe `repeated: true` con el candidato existente (inofensivo); la app nueva necesita `force`/`repeated` y el `status` de las sugerencias.
- [ ] `php artisan migrate`: añade `voided_at`, `voided_by`, `void_reason` a `magazijn_candidate_counts` y `duplicate_of_id` a `magazijn_candidates` (aditivas, nullable, reversibles).
- [ ] Comprobar en el panel `bertels` → Magazijn → Nieuwe producten: "Dubbel van kandidaat…" en un candidato pendiente, la pestaña "Dubbel" y "Telling ongeldig maken" en la tabla de conteos.
- [ ] Desplegar la app (`electro-bertels-magazijn`, rama de MAG-32) a mano en prod-priv-01 y probar: dos toques en "Product melden" crean un solo producto; con coincidencias se abre "Lijkt op een bestaand product".

### Datos que faltan — "Aanvullingen" y foto del producto (MAG-21 / MAG-22)

Tras un conteo, la app (o un invitado) sugiere el código de barras y/o la marca de un producto que no los tiene y puede subir una foto del producto. Son SUGERENCIAS en MySQL propio: no se escribe nada en CAFCA ni en las columnas del producto; la oficina las introduce en CAFCA a mano.

- [ ] `php artisan migrate`: crea `magazijn_product_suggestions` (aditiva, reversible; no cambia columnas existentes).
- [ ] Fotos del producto: Media Library, colección `photos` del modelo `Product`, disco `public` (`MEDIA_DISK`), JPEG/PNG/WebP hasta 5 MB; `storage:link` ya hecho. La carga la limita `magazijn-product-photo` (30/min); las sugerencias `magazijn-suggestion` (120/min).
- [ ] La carga de la app necesita `POST /api/v1/magazijn/products/{id}/suggestions` y `/photos` y los campos nuevos `photo_url` y `pending_suggestions` del producto (contrato en `docs/api/magazijn-v1-openapi.yaml`).
- [ ] El sync normal (`magazijn:sync`, y también la búsqueda/lookup en vivo que copia productos) cierra solo (`filled_by_sync`) la sugerencia pendiente de un campo cuando CAFCA ya trae un código de barras o marca; sin consultas extra a CAFCA.
- [ ] Comprobar en el panel `bertels` → Magazijn → Aanvullingen: pestañas, columnas ordenables, "Ingevoerd in CAFCA" y "Afwijzen"; en Voorraad, la miniatura. Un usuario Claesen no `super_admin` recibe 403.

### App Magazijn (KNX-79)

Login de la app Magazijn (Electro Bertels) con Microsoft + cookie de sesión Sanctum (sin Bearer).

### Variables de entorno (solo nombres)

- `MAGAZIJN_APP_URL` — origen de producción de la app (se añade a `core.frontend_redirect_urls` y `core.magazijn_app_urls`; vacío = ignorado).
- `SANCTUM_STATEFUL_DOMAINS` — debe incluir el host de la app Magazijn (extiende la lista local de `config/sanctum.php`, incluido `localhost:5176`).

### Dominio de la app, proxy y Azure (KNX-80)

Producción: `https://magazijn-bertels.neluvora.com/`, con `/api` y `/sanctum` tras su proxy inverso hacia el backend. No necesita estar bajo `claesen-verlichting.be`: todo el login ocurre en el host de la app.

- La app inicia el login en su propio origen (`/api/v1/auth/microsoft/redirect?custom_redirect_url=https://magazijn-bertels.neluvora.com/`). Con el origen ya validado, el backend pide a Microsoft volver a `https://magazijn-bertels.neluvora.com/api/v1/auth/microsoft/callback` (`MicrosoftAuthController::redirect`, `oauth_redirect_uri`), así que el `state` y la sesión viven en el mismo host.
- La cookie de sesión queda **ligada al host de la app** (sin `Domain`): `ResolveSessionCookieDomain` solo comparte la cookie bajo `claesen-verlichting.be` y para otro origen la deja en `null`.
- [ ] **Azure:** registrar `https://magazijn-bertels.neluvora.com/api/v1/auth/microsoft/callback` como Redirect URI de la app de Microsoft.
- [ ] **Variables:** `MAGAZIJN_APP_URL=https://magazijn-bertels.neluvora.com/` y `magazijn-bertels.neluvora.com` en `SANCTUM_STATEFUL_DOMAINS`.
- [ ] **Proxy:** pasar `/api` y `/sanctum` sin reescribir la ruta, con `Cookie`/`Set-Cookie`, `Origin` y `Referer`; HTTPS (la cookie de sesión es `secure`).
- Un error de login vuelve a `/login` del mismo host, que en la app es su propia pantalla de inicio de sesión.

### Frontera de acceso

Un usuario no-Claesen solo entra por el origen Magazijn validado y con acceso al panel `bertels`; `app_source` no decide acceso.

---

## Checklist específico — Módulo Website

### Variables de entorno requeridas

```env
GITHUB_TOKEN=<token con permisos repo dispatch>
GITHUB_REPO=<owner/repo del frontend Astro>
# Opcional: hosts extra (separados por coma, p. ej. el de stage) que se consideran "el propio sitio"
# en los botones de los anuncios: una URL https://<host>/contact/ se guarda como ruta /contact/.
# Además de sites.domain (con y sin www). Vacío por defecto.
WEBSITE_OWN_HOSTS=
```

### Backfill de media (solo primera vez o si cambian conversiones)

```bash
php artisan website:regenerate-media
# Opciones disponibles:
php artisan website:regenerate-media --collection=gallery
php artisan website:regenerate-media --collection=featured_image
php artisan website:regenerate-media --project=<id>
```

### Validación funcional en staging

- [ ] `GET /v1/website/projects` retorna solo proyectos `published = true`
- [ ] `GET /v1/website/projects/{slug}` retorna detalle con URLs WebP
- [ ] `POST /v1/website/consultations` crea consulta
- [ ] Editar un proyecto en Filament → verificar que `NotifyAstroFrontendJob` se despacha
- [ ] Verificar URLs de imagen tienen conversión `.webp`

---

### Electro Bertels: Cloudflare Turnstile en el formulario (CLA-731)

El backend exige el token solo a los sitios de
`website.intake_hardening.turnstile_required_site_keys` (`electro-bertels`) y solo con el interruptor
global encendido. Claesen no cambia. Orden obligatorio:

1. **Cloudflare (lo hace el dueño de la cuenta):** crear un widget Turnstile en modo *Managed* para
   `electrobertels.be` y `www.electrobertels.be`. Anotar la **clave de sitio** (pública) y el
   **secreto** (privado; no va en el repo ni en el chat).
2. **Backend:** desplegar el código de CLA-731 (inerte sin las variables).
3. **Landing:** poner la clave de sitio en `data-turnstile-sitekey` de `index.html` (repo
   `cubanote816/electrobertels`) y publicar en `sbapu03`, como en CLA-705 (backup, sha256, mismo
   dueño y permisos), los **tres** archivos que cambian: `index.html`, `js/contact-form.js` y
   `css/electrobertels-style.css`. `index.html` los carga con `?v=cla731`, así el navegador no
   sigue usando la versión anterior. **Antes del paso 4**, en un navegador con las herramientas de
   desarrollo abiertas (pestaña Red), hacer un envío real y confirmar que el `POST
   /intake/consultations` lleva un `turnstile_token` no vacío y da 201. Un 201 solo no prueba nada:
   con el backend todavía sin exigir, un envío sin token también da 201.
4. **Encender** en `prod-priv-01`, en `shared/.env`: `TURNSTILE_SECRET_KEY=<secreto>` y
   `TURNSTILE_ENFORCE=true`, y después `infrastructure/scripts/reload-config.sh` (regla 7 de
   `CLAUDE.md`: nunca solo `config:cache`).
5. **Verificar:** un envío real desde el navegador da 201. `POST /intake/consultations` sin token
   (`curl -X POST https://electrobertels.be/intake/consultations -H 'Content-Type: application/json'
   -H 'Accept: application/json' -d '{"name":"x","email":"x@example.test","message":"x"}'`) da **422**
   `turnstile_token` sin crear nada. El formulario de Claesen sigue funcionando.

**Rollback inmediato:** `TURNSTILE_ENFORCE=false` + `reload-config.sh`. La landing sigue mandando
el token y el backend lo ignora. Si se enciende `TURNSTILE_ENFORCE` antes del paso 3, todo envío de
Bertels da 422: el visitante ve el teléfono y el correo, pero la consulta no se registra.

### Electro Bertels: intake de la landing (CLA-705)

La landing de Bertels (`cubanote816/electrobertels`, en `192.168.60.10`) envía el formulario a
`POST /intake/consultations` en su propio dominio. nginx reenvía ese POST al backoffice por la ruta que
ya usan los demás frontends públicos (túnel). `backoffice.claesen.local` sigue privado y no se usa CORS.
Orden obligatorio, cada paso verificado antes del siguiente:

1. **Laravel** (deploy normal, `infrastructure/scripts/deploy.sh`): trae el guard
   `EnsureRequestedSiteResolved` y el acuse localizado. Comprobar desde la red interna, **sin crear
   datos**:
   - `POST https://backoffice.claesen.local/v1/website/consultations?site=electro-bertels` con `{}` → **422**.
   - El mismo POST con `?site=no-existe` → **503** `{"message":"Intake temporarily unavailable."}`.
   - El worker de colas activo (los correos salen por `SendConsultationEmailJob`).
2. **nginx del host que sirve `electrobertels.be`** (operador con sudo):
   - Confirmar qué host atiende hoy el dominio y **cómo llega ese host al backoffice**. Ajustar
     `server` en `intake-upstream.conf` a esa ruta. El valor versionado, `127.0.0.1:9443`, es el túnel
     de `sbapu03`.
   - Backup del vhost fuera de los directorios que carga nginx, por ejemplo `/root/backups/cla-705/`.
   - `intake-upstream.conf` en `http {}` (por ejemplo `/etc/nginx/conf.d/`). `include` de
     `intake-location.conf` en el `server` HTTPS de `electrobertels.be`/`www`, antes de `location /`.
   - `nginx -t`. Recargar solo si pasa. Si algo falla: restaurar solo esos archivos, `nginx -t` y recargar.
3. **Verificación externa (desde internet, sin POST válido):**
   - `GET` y `OPTIONS` a `https://electrobertels.be/intake/consultations` → **403**, sin cabeceras CORS.
   - `POST` con `{}` → **422** de Laravel. Llega al backoffice sin crear consulta ni correo.
   - `/v1/website/projects`, `/api/user`, `/bertels/website/consultation-requests` y `/admin` en
     `electrobertels.be` → **404**.
   - `backoffice.claesen.local` sigue sin resolver desde internet.
   - `service.claesen-verlichting.be` y `safety.claesen-verlichting.be` siguen respondiendo igual.
4. **Landing:** publicar `index.html` y `js/contact-form.js` de la rama `feat/cla-705-contact-form`.
   `data-intake-url` es `/intake/consultations`.
5. **Envío real controlado (autorización aparte):** un envío desde el sitio publicado con un buzón de
   prueba. Debe dar 201, aparecer en `/bertels/website/consultation-requests` (red interna) y llegar
   el acuse desde `info@electrobertels.be` con referencia `CR-…` en el idioma de la página.

**Rollback:** quitar el `include` de `intake-location.conf` y recargar nginx. La landing vuelve a
mostrar el error con teléfono y correo. Laravel no necesita rollback: sin `?site=` no cambia nada.

## Checklist específico — Módulo Performance

### Scheduler

```bash
# Reporte Watchdog: lunes por la mañana → orelvys.cuellar@claesen-verlichting.be
php artisan schedule:list | grep watchdog
```

### Smoke tests

```bash
php artisan performance:sync-all --dry-run  # si soporta
php artisan performance:populate-project-insights --limit=1
```

---

## Checklist específico — Claesen-Client (portal cliente, FieldOps Fase 5)

> Hostname objetivo: `client.claesen-verlichting.be` (documentado en `docs/ai/known-risks.md` y `docs/ai/fieldops-maintenance-roadmap.md`, todavía sin provisionar). Este checklist requiere acceso SSH a `sbapu03` (nginx edge) y `prod-priv-01` (backend), y acceso al proveedor de DNS — ninguno disponible desde un checkout de este repo. Los artefactos de `infrastructure/nginx/sbapu03/client.claesen-verlichting.be.conf` y `cors-map.conf` ya están preparados en el repo; este runbook es la guía para aplicarlos.

### 1. DNS

- [ ] Crear registro `A`/`AAAA` (o `CNAME`) para `client.claesen-verlichting.be` apuntando a la IP pública de `sbapu03`, igual que `service.`/`safety.`/`fieldops.claesen-verlichting.be`.
- [ ] Confirmar propagación: `dig +short client.claesen-verlichting.be`.

### 2. TLS (Let's Encrypt, en `sbapu03`)

```bash
# Requiere que el DNS ya resuelva y el vhost HTTP (puerto 80) del paso 3 exista
# para servir el ACME challenge en /.well-known/acme-challenge/.
sudo certbot certonly --nginx -d client.claesen-verlichting.be
```

### 3. Nginx (en `sbapu03`)

```bash
# Copiar el vhost preparado en este repo:
sudo cp infrastructure/nginx/sbapu03/client.claesen-verlichting.be.conf /etc/nginx/sites-available/
sudo ln -s /etc/nginx/sites-available/client.claesen-verlichting.be.conf /etc/nginx/sites-enabled/

# Aplicar la entrada nueva de cors-map.conf (agrega client.claesen-verlichting.be
# al allowlist compartido con service./safety./fieldops.claesen-verlichting.be):
sudo cp infrastructure/nginx/sbapu03/cors-map.conf /etc/nginx/conf.d/  # o la ruta real del include existente

sudo nginx -t && sudo systemctl reload nginx
```

- [ ] Crear el directorio de destino del build estático: `sudo mkdir -p /var/www/client.claesen-verlichting.be/public`.
- [ ] **No existe todavía pipeline de CI/CD para Claesen-Client** (a diferencia del módulo Website, que sí tiene GitHub Actions + webhook). Hasta que se decida uno, desplegar el build manualmente:
  ```bash
  # Desde /home/totti/Claesen-Client
  npm run build
  rsync -avz --delete dist/ usuario@sbapu03:/var/www/client.claesen-verlichting.be/public/
  ```

### 4. Backend (`.env` en `prod-priv-01`, vía `shared/.env`)

```bash
CLIENT_PORTAL_URL=https://client.claesen-verlichting.be
# CLIENT_PORTAL_URL se agrega automáticamente a SANCTUM_STATEFUL_DOMAINS y a
# config/cors.php — no hace falta listarlo también a mano en SANCTUM_STATEFUL_DOMAINS.
```

Aplicar sin un deploy completo (regla de `CLAUDE.md`, nunca solo `config:cache` a mano):

```bash
infrastructure/scripts/reload-config.sh
```

- [ ] **No se necesita tocar** `Modules/Core/Http/Middleware/ResolveSessionCookieDomain.php` — ya es agnóstico de subdominio (`*.claesen-verlichting.be`, resuelve por Origin/Referer, no por Host).

### 5. Verificación funcional

```bash
# TLS y vhost sirven el SPA:
curl -sI https://client.claesen-verlichting.be/ | head -5

# CORS: el origin del portal debe reflejarse (no la lista default vacía):
curl -sI -H "Origin: https://client.claesen-verlichting.be" \
  https://backend.claesen-verlichting.be/api/v1/me | grep -i access-control-allow-origin
```

- [ ] Login OAuth desde `https://client.claesen-verlichting.be` completa el flujo y la cookie de sesión persiste entre navegaciones (confirma `ResolveSessionCookieDomain` + `SANCTUM_STATEFUL_DOMAINS` en conjunto).
- [ ] `VITE_DATA_MODE=api` y `VITE_API_BASE_URL=https://backend.claesen-verlichting.be` configurados en el build de producción de Claesen-Client (no el mock mode usado en dev/demos).

### 6. Monitorización y alertas operacionales (`fieldops:check-request-alerts`)

- [ ] Confirmar que el comando está en el scheduler: `php artisan schedule:list | grep check-request-alerts` (registrado hourly en `FieldOpsServiceProvider`, junto a `fieldops:generate-maintenance-work-orders`).
- [ ] Confirmar que el scheduler de Laravel corre en el crontab del servidor (mismo requisito que cualquier otro módulo, ver "Checklist general de deploy" arriba) — sin esto, el comando nunca se ejecuta aunque esté registrado.

**Qué vigila y qué hacer cuando salta una alerta** (notificación database-only a `admin`/`super_admin`, visible en la campanita de Filament):

| Alerta | Condición | Acción esperada del backoffice |
|---|---|---|
| `no_first_response` | Solicitud en `received`/`in_review` sin `acknowledged_at`, más vieja que `FIELDOPS_REQUEST_ALERT_FIRST_RESPONSE_HOURS` (default 24h) | Revisar y responder la solicitud (o convertirla en orden) — el cliente lleva más de un día sin ninguna señal de que alguien la vio |
| `awaiting_confirmation` | Solicitud `resolved` sin `confirmed_at`, más vieja que `FIELDOPS_REQUEST_ALERT_CONFIRMATION_WAIT_DAYS` (default 7 días) | Contactar al cliente para confirmar que el trabajo quedó resuelto, o investigar si el cliente no vio la notificación de resolución |

- Ambas alertas se auto-resuelven solas en la siguiente corrida horaria una vez que la condición deja de cumplirse (primera respuesta registrada, o cliente confirma) — no requieren limpieza manual.
- Una misma solicitud puede volver a alertar en un ciclo posterior (reapertura → nueva resolución → nueva espera de confirmación); la fila de `fo_maintenance_request_alerts` se reutiliza, no se acumula historial.
- Verificación manual sin esperar al cron: `php artisan fieldops:check-request-alerts --dry-run` (no crea ni notifica, solo reporta cuántas alertarían).

### Dashboard de métricas de ciclo de vida

`MaintenanceRequestLifecycleWidget` (Filament, cabecera de **Service requests**) muestra en vivo, ventana móvil de 30 días: solicitudes recibidas, tiempo promedio a primera respuesta/asignación/resolución/confirmación, tasa de reapertura, y alertas abiertas. Sin tabla de rollup diario — el volumen de solicitudes de mantenimiento no lo justifica todavía (a diferencia de Safety, que sí purga eventos crudos). Si el volumen crece significativamente, revisar si conviene migrar a un patrón de agregación diaria como el de Safety.

### Pendiente de decisión (no bloquea este runbook, pero sí producción real)

- Pipeline de CI/CD de Claesen-Client (mismo patrón que Website: build + sync automático en vez de `rsync` manual).
- Métricas de adopción de producto vía `Modules/Analytics` (`app_events`) — Claesen-Client todavía no emite ningún evento, a diferencia del backoffice (ver regla de Analytics en `CLAUDE.md`); esto es un dominio distinto de las alertas operacionales de este runbook.

---

## Rollback

Si el deploy falla después de migrar:

```bash
# Rollback de última migración
php artisan migrate:rollback

# Rollback a un batch específico
php artisan migrate:rollback --batch=N

# Verificar estado
php artisan migrate:status
```

**Importante:** el rollback no restaura datos eliminados por la migración. El backup previo es la única garantía real.

- [ ] MAG-23: antes de `MAGAZIJN_HISTORY_ENABLED=true`, confirmar en CAFCA que `stock_history` tiene índice por `id` (`SELECT name FROM sys.indexes WHERE object_id = OBJECT_ID('stock_history')`), correr `php artisan magazijn:sync --dry-run` y, tras encenderlo, `php artisan config:cache`. Si el DBA ve carga, bajar `MAGAZIJN_HISTORY_CAP` / `MAGAZIJN_HISTORY_CHUNK`.
