# Commands Runbook — CAFCA Intelligence Hub

> Todos los comandos Artisan del proyecto con descripción, opciones y notas operativas.
> Última actualización: 2026-11-15 (CLA-690 — `bin/wt-test`)

---

## Tests

### Desde un worktree: `bin/wt-test` (CLA-690)

Todos los worktrees comparten el contenedor de Sail y el MySQL. Si dos sesiones corren `php artisan test` a la vez contra la misma base de test (`claesen_analytics_web_testing`, la de `phpunit.xml`), `RefreshDatabase` de una borra las tablas de la otra (`Table migrations doesn't exist`). Desde el host, en cualquier worktree o en el checkout principal, usar:

```bash
bin/wt-test                                  # suite completa
bin/wt-test --testsuite=Modules --filter=Mailing
bin/wt-test --drop-db                        # borra la base de este worktree, no corre tests
```

- Base por worktree: `testing_<carpeta>_<hash8>_testing`: carpeta en minúsculas, con todo lo que no sea `[a-z0-9]` cambiado a `_` y cortada a 39 caracteres; `hash8` = primeros 8 hex del sha256 de la ruta absoluta del checkout, para que dos carpetas con el mismo nombre saneado (`cla-690` / `cla_690`) o un worktree llamado `main` nunca compartan base (`.worktrees/cla-690` → `testing_cla_690_<hash8>_testing`; el checkout principal → `testing_main_<hash8>_testing`). Total máximo 64 caracteres (límite de MySQL). El sufijo `_testing` es obligatorio desde CLA-885: `tests/TestCase.php` se niega a correr contra una base que no termine así (protección de la base de desarrollo), y el prefijo `testing` lo exige el permiso del usuario MySQL `sail`.
- La crea si falta (`bin/wt-test-db.php`, dentro del contenedor, con la conexión que ya tiene la app: el script nunca lee `.env` ni contraseñas). El usuario MySQL `sail` solo puede crear bases `testing%`, por eso el prefijo; el helper rechaza cualquier otro nombre, y `create` además exige que termine en `_testing` (CLA-885).
- Corre `php artisan test "$@"` en el contenedor como `sail` (`docker exec -u sail`, regla CLA-507) con `DB_DATABASE=testing_<carpeta>_<hash8>_testing` y `APP_LOCALE=en` (los snapshots se generan en inglés). Los `<env>` de `phpunit.xml` no llevan `force`, así que el entorno del proceso gana. Devuelve el código de salida de los tests.
- Solo funciona para worktrees **dentro** del checkout principal (`.worktrees/<nombre>`): el contenedor solo monta esa carpeta, en `/var/www/html`. Un worktree fuera de ahí sale con código 2 sin llamar a Docker.
- Contenedor por defecto: `claesen_api_web_oficial-laravel.test-1`; otro con `WT_TEST_CONTAINER=<nombre> bin/wt-test`.
- El worktree necesita lo mismo que antes para correr tests: `.env` como symlink a `../../.env` (nunca una copia), su propio `vendor/` (`docker exec -u sail -w /var/www/html/.worktrees/<nombre> claesen_api_web_oficial-laravel.test-1 composer install`) y `public/build/` para los tests de páginas.
- **Al borrar un worktree, borrar antes su base:** `bin/wt-test --drop-db` desde el worktree (solo ese argumento: con otros sale 2 sin tocar nada; borra la base actual y también la de antes de CLA-885, `testing_<carpeta≤47>_<hash8>`), y después `git worktree remove .worktrees/<nombre>`. Tras CLA-885 cada worktree crea una base nueva (la primera corrida migra desde cero y tarda varios minutos); las viejas sin sufijo quedan sin uso hasta el `--drop-db`. Las bases que quedaron huérfanas se ven con `SHOW DATABASES LIKE 'testing\_%'` y se borran desde cualquier checkout con `docker exec -u sail -w /var/www/html claesen_api_web_oficial-laravel.test-1 php bin/wt-test-db.php drop <base>`; el nombre completo lo imprime `bin/wt-test` ("wt-test: using test database ...").

### Imagen MySQL del CI (CLA-881)

El job PHPUnit de `.github/workflows/tests.yml` necesita MySQL 8.4. Se bajaba de `public.ecr.aws`, cuyo cupo de datos por IP comparten todos los runners de GitHub ("Data limit exceeded": el job fallaba antes de correr un test). El workflow **Mirror MySQL image** (`.github/workflows/mirror-mysql-image.yml`) copia `public.ecr.aws/docker/library/mysql:8.4` a `ghcr.io/cubanote816/mysql:8.4`, enlazado a este repositorio. Corre solo el día 1 de cada mes (parches de seguridad del mismo tag) y a mano desde *Actions → Mirror MySQL image → Run workflow*:

```bash
gh workflow run "Mirror MySQL image" --repo cubanote816/claesen-analytics
gh run watch --repo cubanote816/claesen-analytics $(gh run list --repo cubanote816/claesen-analytics --workflow "Mirror MySQL image" --limit 1 --json databaseId -q '.[0].databaseId')
```

Desde CLA-881 (paso 2) `tests.yml` usa `ghcr.io/cubanote816/mysql:8.4` con el token del workflow (`permissions: packages: read`). Para cambiar de versión de MySQL: actualizar `SOURCE`/`TARGET` en ese workflow, correrlo, y recién después cambiar `services.mysql.image` en `tests.yml`. Reintenta el pull 5 veces y, si aun así falla, termina en error visible (la imagen anterior en ghcr.io sigue sirviendo).

### Comandos de `php artisan test`

```bash
# Suite completa
php artisan test

# Solo módulos
php artisan test --testsuite=Modules

# Módulo específico
php artisan test --testsuite=Modules --filter=Mailing
php artisan test --testsuite=Modules --filter=Safety
php artisan test --testsuite=Modules --filter=Intelligence
php artisan test --testsuite=Modules --filter=Performance
php artisan test --testsuite=Modules --filter=Prospects
php artisan test --testsuite=Modules --filter=Website
php artisan test --testsuite=Modules --filter=Cafca

# Archivo concreto
php artisan test Modules/Mailing/tests/Feature/CampaignWorkflowTest.php
```

---

## E2E (Playwright)

Specs en `tests/e2e/` (fuera de las suites de PHPUnit). Playwright **no** levanta la app: debe estar corriendo con Sail (por defecto `http://localhost:8001`).

```bash
# Instalación (una vez)
npm ci
npx playwright install chromium

# Ejecutar
npm run test:e2e
E2E_BASE_URL=http://localhost:8001 npm run test:e2e   # otra URL base
npx playwright test --ui                              # modo interactivo
```

Reporte HTML en `playwright-report/` (`npx playwright show-report`); trazas y artefactos en `test-results/e2e/`. Ambos ignorados por git.

Decisiones abiertas:
- Aún no está integrado en CI.
- Los flujos autenticados requieren un usuario de prueba y una estrategia para MFA.

---

## Scheduler

```bash
# Ver todas las tareas programadas
php artisan schedule:list

# Ejecutar el scheduler manualmente (usado en crontab)
php artisan schedule:run

# Configurar en crontab del servidor (corre cada minuto)
# * * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1
```

---

## Queue

```bash
# Iniciar worker de colas
php artisan queue:work

# Worker con colas específicas
php artisan queue:work --queue=default,mailing

# Worker que procesa un job y termina (para cron)
php artisan queue:work --once

# Ver jobs fallidos
php artisan queue:failed

# Reintentar job fallido
php artisan queue:retry <id>

# Limpiar todos los jobs fallidos
php artisan queue:flush
```

---

## Gemini — `GEMINI_API_URL` (CLA-703, CLA-729, CLA-736)

`GEMINI_API_URL` es **obligatoria**: sin ella ninguna llamada a Gemini sale (se registra `missing_endpoint`). El código no tiene URL por defecto. La URL fija host, región y proyecto. El modelo depende de la vía: las funciones (`generateText()`, traducciones) usan el modelo que nombra la URL; las tareas de `TextGeneration` (`generateContent()`, p. ej. resumen de hot leads) reemplazan el modelo de la ruta por el de la tarea (`AI_DEFAULT_MODEL` o el elegido en **AI providers**). `GeminiService` adapta el payload al modelo que realmente llama (Gemini ≥ 3: `thinkingLevel: MINIMAL`, sin `temperature`).

Región decidida para producción: **Vertex AI `europe-west1`** (CLA-576, operación en CLA-736). Forma de la URL, con un modelo fijo (nunca un alias) que exista en esa región y esté en el catálogo de precios:

```dotenv
GEMINI_API_URL=https://europe-west1-aiplatform.googleapis.com/v1/projects/<PROYECTO>/locations/europe-west1/publishers/google/models/<MODELO>:generateContent
```

- **Producción (CLA-736, 2026-12-01):** `europe-west1` con `gemini-2.5-flash` en la URL; credencial en `shared/storage/app/private/credentials/gemini-service-account.json`. Los `artisan` que tocan IA en producción se corren como `www-data`.
- `gemini-2.5-flash` y `gemini-2.5-pro` figuran como retirados en Vertex (2026-10-20) pero siguen respondiendo; si dejan de hacerlo, cambiar el modelo en la URL **y** `AI_DEFAULT_MODEL` a uno que exista en la región.
- `gemini-3.5-flash-lite` no figura en `europe-west1` (Vertex lo ofrece en `global` y en las multirregiones `us` y `eu`, ficha consultada 2026-11-20). Por eso el modelo por defecto de las tareas de `TextGeneration` sigue siendo `gemini-2.5-flash`; desde CLA-799 3.5-flash-lite ya no se ofrece en `/ai-providers`, porque la lista solo tiene modelos de `europe-west1`.
- La autenticación es solo por cuenta de servicio (`GEMINI_SERVICE_ACCOUNT_PATH`); `GEMINI_API_KEY` no se usa.
- Otras variables: `GEMINI_TIMEOUT` (30 s), `GEMINI_CONNECT_TIMEOUT` (10 s); para las tareas de `TextGeneration`, `AI_DEFAULT_MODEL` (por defecto `gemini-2.5-flash`) y `AI_TIMEOUT_SECONDS`.
- Tras cambiar `.env` en producción: `infrastructure/scripts/reload-config.sh` (CLAUDE.md regla 7).

### `intelligence:translate-pending` (CLA-611, CLA-780)

Traduce los estados `stale`/`failed` del motor de traducción; reanudable. `translateBatch` admite hasta 20 textos por petición, pero cada estado es un (modelo, atributo, locale) distinto, así que en la práctica **cada petición lleva un solo estado**.

```bash
php artisan intelligence:translate-pending                         # stale + failed
php artisan intelligence:translate-pending --include-missing       # + locales sin valor
php artisan intelligence:translate-pending --model='Modules\Website\Models\LegalDocument'
php artisan intelligence:translate-pending --only-failed           # solo failed (ignora stale y --include-missing)
php artisan intelligence:translate-pending --max-calls=50          # tope de 50 POST reales al proveedor
```

- `--max-calls=N`: entero ≥ 0 (0 = sin tope, por defecto en ejecución manual). Un valor no entero o negativo termina con error («The --max-calls option must be a non-negative integer (0 = no cap).») sin procesar nada.
- El tope cuenta **POST HTTP reales** al proveedor: cada intento cuenta, incluido el reintento por error de conexión (2 en ese caso); un lote respondido desde la caché o una llamada que falla cerrada antes de enviar (sin URL o sin token) cuenta 0. `translateBatch` deja en `$providerCalls` (por referencia) los POST de esa llamada. El tope se comprueba antes de cada petición, así que una ejecución puede terminar en N+1 si la última petición se reintentó.
- Orden: global, del estado más antiguo al más nuevo (`updated_at`, luego `id`), entre modelos y atributos; un fallo repetido se «toca» y pasa al final de la cola, para que dos ejecuciones con tope cubran filas distintas.

- Reintentos del job: `maxExceptions = 3` cuenta **cualquier excepción** que lance el job, y los intentos liberados por el lock siguen avanzando el índice de `backoff` (30/60/120).
- Cada escritura va por locale y con lock, incluidos los estados `machine`/`failed` (dentro de la misma transacción). Un locale aprobado (`reviewed`/`published`) durante la llamada no se pisa (ni valor ni estado, tampoco si el proveedor falla) y una fila borrada (soft o hard) no se escribe ni registra.
- **Programado** cada noche a las 03:15 (Europe/Brussels, `withoutOverlapping`) como `--only-failed --max-calls=200`. Ver con `php artisan schedule:list`.

---

## Módulo Mailing

### `mailing:dispatch-scheduled`

**Función:** Despacha campañas con `scheduled_at <= now()` y estado `approved`. Usa claim atómico para evitar ejecuciones paralelas.

```bash
php artisan mailing:dispatch-scheduled
php artisan mailing:dispatch-scheduled --dry-run   # previsualiza sin cambios
```

**Notas:**
- Programado en scheduler (frecuencia recomendada: cada minuto o cada 5 minutos)
- Usa `DB::table()->lockForUpdate()` para claim atómico
- Si la campaña ya fue reclamada, la omite silenciosamente
- Si la audiencia está vacía, marca como completada sin enviar

---

### `mailing:parse-bounces`

**Función:** Lee el inbox NDR configurado (`MAILING_NDR_INBOX`) via Microsoft Graph, correlaciona NDRs con `mailing_messages` por `X-Mailing-Token`, y registra eventos de `bounced_hard` o `bounced_soft`.

```bash
php artisan mailing:parse-bounces
php artisan mailing:parse-bounces --dry-run   # previsualiza sin cambios
```

**Notas:**
- Buzón: `MAILING_NDR_INBOX`; si no está, usa el remitente de campañas (`MAILING_FROM_ADDRESS`), porque los rebotes vuelven al remitente (Graph no permite otro Return-Path). CLA-656.
- Requiere `Mail.ReadWrite` de aplicación **solo sobre ese buzón** (Exchange RBAC for Applications, alcance limitado; nunca tenant-wide).
- Marca como leídos SOLO los rebotes reconocidos (no los elimina). Lo que no es un rebote (respuestas automáticas, correo humano) se **mueve sin leer** a la carpeta `MAILING_NDR_UNPROCESSED_FOLDER` (por defecto `Mailing - not processed`), para que no ocupe el lote del parser ni quede escondido.
- Procesa en lotes de `MAILING_NDR_BATCH_SIZE` (por defecto: 50)
- Los hard bounces añaden al contacto a `mailing_suppression_list`

---

### `mailing:ab-select-winner`

**Función:** Para campañas A/B activas con variantes enviadas, calcula el CTR de cada variante y selecciona el ganador. Despacha la campaña ganadora al resto de la audiencia.

```bash
php artisan mailing:ab-select-winner
php artisan mailing:ab-select-winner --dry-run   # previsualiza sin cambios
```

**Notas:**
- Solo actúa sobre campañas con `ab_test_started_at` no nulo
- El ganador se selecciona por CTR (clics únicos / enviados), no por aperturas
- Mínimo de muestra: `mailing.ab_min_sample` (por defecto: 5 por variante)
- Si no hay suficiente muestra, loga warning pero procede

---

### `mailing:dispatch-followups`

**Función:** Para campañas completadas con follow-up configurado, despacha la campaña follow-up a la audiencia filtrada por el trigger (clicked/not_clicked/opened/not_opened).

```bash
php artisan mailing:dispatch-followups
php artisan mailing:dispatch-followups --dry-run   # previsualiza sin cambios
```

**Notas:**
- Solo actúa sobre campañas en `completed` con `followup_campaign_id` no nulo
- Usa claim atómico para `followup_dispatched_at`
- Si la audiencia filtrada está vacía, marca como despachado sin enviar (safe)
- Los triggers basados en apertura (`opened`/`not_opened`) son señal débil (Apple MPP)

---

### `mailing:check-deliverability-alerts`

**Función:** Evalúa las campañas completadas en los últimos `mailing.alert_check_days` días y crea alertas si se superan los umbrales de hard bounce (>5%) o spam complaint (>0.08%).

```bash
php artisan mailing:check-deliverability-alerts
php artisan mailing:check-deliverability-alerts --dry-run   # previsualiza sin cambios
```

**Notas:**
- Las alertas se guardan en `mailing_deliverability_alerts`
- También dispara notificaciones DB para usuarios admin
- No crea alertas duplicadas para la misma campaña si ya existe una activa

---

### `mailing:score-engagement`

**Función (CLA-712):** recalcula el puntaje de engagement de cada prospecto que recibió una campaña y lo guarda en `mailing_engagement_scores`. Programado a diario a las 06:00 (Europe/Brussels), sin solapamiento.

```bash
php artisan mailing:score-engagement   # "Scored N prospects, excluded N, removed N."
```

**Notas:**
- Solo lee eventos; se puede correr las veces que haga falta sin duplicar filas.
- Reglas y pesos en `config('mailing.engagement')` (ver `docs/ai/module-contracts.md`, Mailing → tracking y eventos).
- Prospectos excluidos (baja, queja, rebote duro, supresión, `unsubscribed_at`) o con puntaje 0 no tienen fila; si tenían una, se borra.

---

## Módulo Core

### `core:issue-activation-code`

**Función:** Emite el código de activación de un solo uso que una cuenta recién provisionada necesita para ponerse su **primera** contraseña (CLA-653). Imprime el código y el enlace de reset; **no crea cuentas**.

```bash
php artisan core:issue-activation-code persona@claesen-verlichting.be
php artisan core:issue-activation-code persona@electrobertels.be --panel=bertels
```

**Por qué existe:** el alta desde el recurso Users guarda `password = null, password_set_at = null`, y `PasswordResetService::sendResetLink()` rechaza toda cuenta que no completó el setup — es decir, exactamente la que nunca tuvo contraseña. Sin esto, una cuenta local nueva no podía iniciar sesión nunca, y «olvidé mi contraseña» también la rechazaba.

**Notas:**
- Rechaza, con salida distinta de cero: dirección desconocida, dirección que coincide con **más de una** cuenta (mayúsculas/espacios), cuenta desactivada, cuenta de Microsoft (esas autentican por Entra y no tienen contraseña local) y cuenta que **ya** completó el setup — para esa última está el reset del login.
- El código se **imprime**, no se envía por correo: la cuenta recién creada puede no tener buzón todavía, y quien corre el comando ya tiene acceso al servidor.
- **Tratar la salida como credencial:** es de un solo uso y dura `PasswordResetService::CODE_TTL_MINUTES` (60 min), pero hasta usarse alcanza para fijar la contraseña de esa cuenta. Entregarlo por un canal privado.
- El correo de bienvenida de un *External worker* (CLA-685) **no** pasa por este comando: se envía solo al crear la cuenta y dura 72 h; si caduca, usar la acción **Resend activation email** de Users > Edit. Este comando sigue emitiendo códigos de 60 min.
- No reemplaza el alta: las cuentas se crean en Users (*Internal employee* desde Cafca, o *External worker* para quien no está en Cafca, CLA-683); este comando solo les da el código para su primera contraseña.

---

## Módulo Safety

### `safety:check-compliance`

**Función:** Verifica el estado de compliance de inspecciones de seguridad. Identifica proyectos activos sin inspección en los últimos `config('safety.compliance_days')` días (30 días por defecto).

```bash
php artisan safety:check-compliance
```

**Notas:**
- Programado en scheduler
- Usa `ComplianceService::getComplianceReport()`
- Puede disparar notificaciones a usuarios según configuración

---

### `safety:aggregate-adoption`

**Función:** Agrega métricas diarias de adopción (MAU, DAU, fricción técnica) y purga eventos crudos mayores a 90 días.

```bash
php artisan safety:aggregate-adoption
php artisan safety:aggregate-adoption --date="2026-06-22"  # Fuerza una fecha específica
```

**Notas:**
- Programado diariamente a la 01:00 AM.
- Por defecto lee los eventos de `Carbon::yesterday()`.
- Previene el crecimiento infinito de la tabla de eventos con la purga de 90 días.

---

## Módulo Opportunities

### `opportunities:fetch-notices`

**Función:** Ejecuta una ingesta de avisos de contratación pública para una sola fuente. Es el orquestador del módulo (CLA-605): solo enruta al job que ya posee cada conector, sin duplicar lógica de mapeo.

```bash
# TED (fuente por defecto) — 50 avisos, solo los que tienen deadline futuro
php artisan opportunities:fetch-notices
php artisan opportunities:fetch-notices --source=ted --limit=100

# Fuentes con dataset anual completo (descargan el año entero)
php artisan opportunities:fetch-notices --source=tenderned --year=2024
php artisan opportunities:fetch-notices --source=germany --year=2024

# NRW (lote opendata completo, sin filtro CPV server-side)
php artisan opportunities:fetch-notices --source=nrw

# Adjudicaciones de TED (form-type=result) — es lo único que trae el ganador
php artisan opportunities:fetch-notices --source=ted-awards --since=20260101 --limit=100

# Adjudicaciones de obra y diseño — la lista de a quién llamar (CLA-610)
php artisan opportunities:fetch-notices --source=ted-works --since=20260101 --limit=100

# La misma ventana, en forma relativa: es lo que permite programarla (CLA-622)
php artisan opportunities:fetch-notices --source=ted-works --since-days=30 --limit=2500

# BOSA (Bélgica, CLA-727) — manual en el código; programación en producción aprobada para el piloto (CLA-773 S2, pendiente de T3); --since absoluto obligatorio (--since-days se rechaza)
php artisan opportunities:fetch-notices --source=bosa --since=20260901
```

- **Programado:** dos tasks, cada una con una decisión ya tomada. `opportunities:fetch-notices --source=ted` a diario a las 06:00 (iluminación, desde CLA-605) y `--source=ted-works --since-days=30 --limit=2500` a las 06:30 (la lista de a quién llamar, CLA-622), ambas con `withoutOverlapping()`. `ted-awards` **no** está programado.
- `--source=ted-awards` es otro `form-type` (`result`) del mismo namespace `ted` (CLA-606): es la **única** vía por la que un notice de TED obtiene `winner_name`, porque las licitaciones abiertas todavía no tienen adjudicatario. **`--since` es obligatorio** (YYYYMMDD) y **no tiene default a propósito**: para una adjudicación no existe una regla dura equivalente a la de CLA-574, así que la ventana es decisión del llamador. Ausente o malformado → `FAILURE` sin despachar nada.
- Cobertura real medida: en una corrida de 5 adjudicaciones, **2 no publicaban ganador** (el propio payload de TED lo omite, verificado) — `winner_name` queda `NULL`, nunca fabricado.
- `--source=ted-works` es **otra pregunta**, no otra fuente: adjudicaciones de **obra y diseño** (`TedWorksScope`, 6 códigos medidos) cuyo ganador acaba de recibir un proyecto que necesitará iluminación. **No son concursos que Claesen pueda ofertar** — no pasarlas por el scoring de iluminación. Sirven para llamar al contratista o al arquitecto **antes** de que salga el paquete de luz. Exige `--since` igual que `ted-awards`.
- `--since-days=N` (CLA-622) es esa misma ventana en forma **relativa**, y es lo que la hace programable: un `--since` fijo re-leería desde esa fecha todos los días y la consulta crecería sin techo. Se resuelve **al ejecutar** —el provider bootea una sola vez, así que una fecha calculada al registrar el schedule quedaría congelada—. Si se pasan las dos, gana `--since`.
- **La ventana se lee entera, paginando** (CLA-622). Medido en vivo: 30 días son **1.666** adjudicaciones y TED devuelve **250 por página**, así que leer una sola página traía el **15 %** y reportaba éxito. `--limit` es el techo de la corrida; si la corrida se detiene ahí, lo **loguea con números** (`fetched` contra `window_total`). Si termina con una **página corta**, no avisa: ya leyó toda la ventana.
- `--source=bosa --since=YYYYMMDD` (CLA-727) es un conector **manual** del portal belga (API no oficial). CLA-727 lo dejó fuera de producción y del scheduler; CLA-773 (S2) aprobó usarlo en producción **programado (diario o semanal)** para el piloto, aceptando la zona gris. La programación es la tarea T3 de CLA-773 y todavía no está instalada. `--since=YYYYMMDD` es **absoluto y obligatorio**; `--since-days` se rechaza, aun vacío (`FAILURE`, nada despachado). `--limit` solo aplica si se pasa explícito (el default 50 de otras fuentes **no** se aplica a BOSA). Respeta ≥1 s entre requests (mínimo forzado en el cliente), así que una corrida grande tarda; un lock (`opportunities:bosa-fetch`, TTL 6 h, sin renovación) impide corridas solapadas (la segunda se registra y sale sin requests); **una corrida no debe exceder las 6 h** o el lock expira y otra podría solaparse. No hay `--until`: la ventana siempre llega hasta hoy. Como referencia, 6 h a ≥ 1 s por request son ~21.600 requests, y la carga 2026-01-01 → 2026-11-20 tardó ~16 min; si hiciera falta acotar una corrida, usar `--limit`. El `VITE_AUTH_URL` de `env.config.js` debe ser `https://www.publicprocurement.be` (sin redirects) o la corrida falla antes de enviar credenciales; los errores muestran solo paso + status HTTP, nunca cuerpo ni secreto. Ver `docs/ai/module-contracts.md` § BOSA.
- Se ejecuta **en síncrono** (`dispatch_sync`): un run programado no depende de que haya un worker de cola vivo. Los jobs siguen siendo `ShouldQueue` para quien los despache directamente.
- `--year` solo aplica a `tenderned`/`germany` (default: año actual; cuatro dígitos obligatorios). Fuente desconocida o `--year` malformado → `FAILURE` sin despachar nada.
- TenderNed y Alemania descargan el dataset anual completo (122 MB el alemán 2024) y **no existe watermark incremental**; NRW devuelve un ZIP de ~1200 XMLs. No están programados a propósito.
- Requisito operativo en producción: el `cron` de `schedule:run` debe estar activo (ver `production-readiness.md`).

### `opportunities:evaluate`

**Función:** Evalúa (tier + score) las oportunidades de **una** fuente, ejecutando `EvaluateOpportunityJob` en síncrono por oportunidad (CLA-727, T3). Es el **único** disparador de evaluaciones: antes nada en producción despachaba el job y los avisos ingeridos nunca recibían tier.

```bash
php artisan opportunities:evaluate --source=bosa --limit=50
php artisan opportunities:evaluate --source=ted --limit=200 --only-pending
php artisan opportunities:evaluate --source=bosa --limit=20 --force
```

- **`--source=<namespace>` obligatorio** (`bosa`, `ted`, …). Namespace inexistente → `FAILURE`, nada despachado.
- **`--limit=N` obligatorio, entero 1–500.** Ausente, `0`, negativo, no numérico o >500 → `FAILURE`, nada despachado. **Es un techo de costo:** cada evaluación llama a Gemini. El límite cuenta evaluaciones intentadas, no oportunidades saltadas.
- **`--only-pending` (comportamiento por defecto):** salta las oportunidades que ya tienen al menos una `OpportunityEvaluation` para su **último** notice (orden `observed_at desc, id desc`, el mismo del job). Una revisión de notice más nueva sin evaluación vuelve a dejarla pendiente. **`--force`** re-evalúa de todos modos (el evaluador sigue siendo idempotente por `(notice, input_hash)`).
- Orden estable: oportunidades más nuevas primero (`id desc`). Oportunidades sin notices se cuentan como saltadas.
- Requiere los seeders del módulo (`OpportunityScoringParameterSeeder`, `OpportunityCapabilityRegistrySeeder`); sin ellos, cada evaluación falla con *"No ScoringParameter row exists"*.
- Un fallo por oportunidad **no corta el lote**: se registra con campos seguros (`opportunity_id` y clase de la excepción, nunca el mensaje) y se continúa. Resumen final: `evaluated: N, skipped: N, expired: N, failed: N` (`skipped` = ya evaluada; `expired` = plazo estructurado vencido, CLA-804). Si `failed > 0` el comando **sale con código de error** aunque el lote se complete, para que el fallo no quede solo en el log.
- **Guard de la regla 16 (residencia UE):** antes de despachar nada lee `config('services.gemini.url')`; si no es exactamente `https://europe-west1-aiplatform.googleapis.com` (esquema `https`, host exacto, sin userinfo ni puerto; otras regiones `europe-*` como `europe-west2`/`europe-west6` también se rechazan) o falta → `FAILURE` con mensaje claro y nada despachado. Producción pasó a `europe-west1` en CLA-736 (antes `us-central1`; histórico): confirmar el valor exacto antes de correr esto allí.
- **Licitaciones vencidas (CLA-804):** si el aviso más reciente tiene `submission_deadline_at` anterior a hoy (fecha de Bruselas), no se evalúa (ni con `--force`): no llama a Gemini y no gasta `--limit`. Sin plazo estructurado, o con plazo hoy, se evalúa.
- **Programado solo para TED (CLA-804):** el scheduler corre `opportunities:evaluate --source=ted --limit=100 --only-pending` todos los días a las 07:30 (Europe/Brussels), con un techo de ≈0,24 USD por día. Las demás fuentes se evalúan a mano; BOSA se programa en CLA-794.

### `opportunities:send-weekly-digest`

**Función:** Envía el digest semanal del pipeline calificado a los `DigestRecipient` activos y confirmados. Idempotente por `(destinatario, semana)`.

```bash
php artisan opportunities:send-weekly-digest
php artisan opportunities:send-weekly-digest --date=2026-09-28   # periodKey determinista
```

- **No programado a propósito** (CLA-419): la query filtra tier `Scored` y hoy nada llega a `Scored` (CLA-582), así que programarlo enviaría un email vacío cada lunes.
- Sin destinatarios activos y confirmados no envía nada y termina con éxito.

---

## Módulo Website

### `website:regenerate-media`

**Función:** Regenera las conversiones de media (thumb, optimized, gallery) en WebP para todos los proyectos o para un subconjunto.

```bash
# Todos los proyectos
php artisan website:regenerate-media

# Solo una colección
php artisan website:regenerate-media --collection=gallery
php artisan website:regenerate-media --collection=featured_image

# Solo un proyecto
php artisan website:regenerate-media --project=<id>
```

**Notas:**
- Debe ejecutarse en producción después de WEB-005/WEB-006 (primera vez)
- Puede tardar varios minutos dependiendo del número de proyectos
- Idempotente: puede ejecutarse varias veces sin daño

---

### `website:import-content` (CLA-798, `--refresh` CLA-854)

**Función:** Importa los textos del sitio web (export `claesen.json` del repo del website) como filas de `website_content_entries`: NL como fuente, FR/EN/DE en *Translation review* (estado `machine`). Valida todo el archivo antes de escribir (todo o nada) y nunca encola traducción IA.

```bash
# Sin --refresh: crea las filas que faltan y omite las existentes (nunca pisa una edición)
php artisan website:import-content Modules/Website/database/data/content/claesen.json [--dry-run]

# Con --refresh: además actualiza las filas existentes que nadie editó
php artisan website:import-content Modules/Website/database/data/content/claesen.json --refresh [--previous=<export anterior>] [--dry-run]
```

**`--refresh`:** el export anterior es `--previous` (por defecto `<archivo>.previous.json` junto al archivo, p. ej. `claesen.json` → `claesen.previous.json`; debe ser el export con el que se sembró/actualizó la base; `--previous` sin `--refresh` falla sin escribir). Por cada dirección del archivo nuevo:
- NL guardado = NL nuevo → `unchanged`. Aun así, por cada idioma FR/EN/DE cuyo texto guardado sigue igual al del export anterior, que TIENE un estado machine/stale/missing/failed y para el que el export nuevo trae otro texto, se actualiza ese idioma como borrador `machine` → `translations_refreshed` (cuenta idiomas). Un idioma sin estado (escrito por una persona o fuente reubicada), needs_review, reviewed/published o cambiado por una persona no se toca. Un campo opcional que el export trae sin NL tampoco se toca.
- NL guardado = NL del export anterior y el nuevo difiere (nadie lo editó) → `refreshed`: el valor se REEMPLAZA entero (un idioma que el export nuevo no trae desaparece, con su estado), FR/EN/DE quedan `machine` (NL sin estado) y la fila pasa a modo `review`, así esos borradores no se sirven en la API hasta aprobarlos.
- NL guardado distinto del anterior, o dirección ausente del export anterior (lo editó una persona o no se sabe) → `edited`: no se toca y se lista por dirección.
- Dirección que falta en la base → `created`, como sin `--refresh`.
- Filas de la base que el archivo no trae no se borran; se cuentan como `not_in_export`. Otros sites no se tocan ni se cuentan.

Salida: `Refresh: unchanged N, refreshed N, translations_refreshed N, edited N, created N, not_in_export N` y, si hay, la lista `Edited by people, left untouched:`. Sale con código ≠ 0 y sin escribir si algún archivo no es válido. Todo ocurre en una transacción. El sitio se marca como "cambios pendientes de publicar" sólo si se escribió algo (`--dry-run` no escribe nada).

**Secuencia en producción:**
1. Backup de las DOS tablas completas (`website_content_entries` y `ai_translation_states`, la de estados de todos los modelos). No usar `--where`: el volcado trae `DROP TABLE` y restaurarlo borraría los estados de los demás modelos. Restaurar reemplaza ambas tablas enteras.
   ```bash
   mysqldump --skip-extended-insert -u <user> -p <db> website_content_entries ai_translation_states > content_refresh_backup.sql
   ```
   Antes de seguir, comprobar que el volcado trae todas las filas (`--skip-extended-insert` = un `INSERT` por fila). Los conteos por tabla deben coincidir con los de `tinker` (`withoutGlobalScopes()`: `ContentEntry` filtra por site y el volcado trae todos los sites):
   ```bash
   grep -c '^INSERT INTO `website_content_entries`' content_refresh_backup.sql
   grep -c '^INSERT INTO `ai_translation_states`' content_refresh_backup.sql
   php artisan tinker --execute="echo Modules\\Website\\Models\\ContentEntry::withoutGlobalScopes()->count().PHP_EOL.Modules\\Intelligence\\Models\\TranslationState::count().PHP_EOL;"
   ```
2. `php artisan website:import-content Modules/Website/database/data/content/claesen.json --refresh --dry-run` y revisar los conteos y la lista `edited`.
3. Mismo comando sin `--dry-run`.
4. Aprobar en *Translation review* las traducciones refrescadas; hasta entonces el sitio conserva su copia local de FR/EN/DE.

---

## Módulo BertelsCafca

### `bertels:sync-cafca-mirror` (CLA-838)

**Función:** Refleja la base CAFCA de Electro Bertels (SQL Server, conexión `sqlsrv_bertels`) en MySQL: proyectos activos (`bertels_mirror_projects`), clientes (`bertels_mirror_relations`) empleados (`bertels_mirror_employees`, con `fl_active` para las bajas) y, desde KNX-86, los usuarios de `CAFCASYSTEM.CAFCA.[user]` (`bertels_mirror_cafca_users`: solo `id, name, login, email, fl_active`, nunca `password`; los que desaparecen quedan `fl_active = false`). El `--dry-run` informa también `cafca_users: N`.

```bash
# Previsualizar: lee y cuenta cada tabla, no escribe ni registra corrida
php artisan bertels:sync-cafca-mirror --dry-run

# Sincronizar
php artisan bertels:sync-cafca-mirror

# Histórico (CLA-859): también los proyectos cerrados, con su fl_active de CAFCA.
# Carga única a mano; el horario diario sigue leyendo solo los activos.
php artisan bertels:sync-cafca-mirror --dry-run --full
php artisan bertels:sync-cafca-mirror --full --source=manual
```

**Códigos de salida:** `0` éxito, dry-run, u otra corrida ya en curso (se omite con aviso); `1` falta `DB_DATABASE_SQLSRV_BERTELS` (mensaje claro, no lee ni escribe nada) o falló la corrida.

**Notas:**
- Programado diario a las **04:30** con `withoutOverlapping` (después del sync de Claesen de las 04:00).
- Solo lee de CAFCA (SELECT con columnas explícitas); nunca escribe ahí. De `CAFCASYSTEM` solo lee `id, name, login, email, fl_active` de `[user]` (KNX-86), con la misma conexión. No crea cuentas ni revoca accesos.
- Corridas registradas en `bertels_mirror_sync_runs` (independiente de `intelligence_mirror_sync_runs`); lock contra corridas simultáneas.
- Corrida en `running` hace más de **2 horas**: se marca fallida y deja pasar a la siguiente.
- Tras una corrida completa, los proyectos que ya no están activos en CAFCA quedan `fl_active = false` (nunca se borran filas). Si CAFCA devuelve 0 proyectos activos, la corrida aborta sin desactivar nada; también con `--full`.
- Después de la carga con `--full`, la corrida diaria conserva los proyectos históricos (ya están en `false`).
- `--source=manual` deja la corrida registrada como manual; sin esa opción queda como `scheduled` (CLA-856).

---

## Módulo Magazijn

### `magazijn:sync` (KNX-77)

**Función:** Copia los artículos activos de CAFCA Bertels (`stock`, `vendor`, `stock_location`, `location`; conexión `MAGAZIJN_CAFCA_CONNECTION`, por defecto `sqlsrv_bertels`) al espejo `magazijn_products`. No toca el stock contado (`magazijn_stock_levels`).

```bash
php artisan magazijn:sync
```

**Salida:** `Leídos: N. Desactivados: M. Estado: ok|partial.` **Códigos de salida:** `0` estado `ok`; `1` estado `partial`; excepción (no cero) si falla la lectura o ya hay otra corrida en curso.

**Notas:**
- Programado cada hora con `hourly()->between('6:00', '19:00')` y `withoutOverlapping`; **corre de 6:00 a 18:00** (la de las 19:00 no se dispara: `between()` evalúa el reloj unos ms después de :00, fuera del límite; lo fija MagazijnSyncPageTest); además un lock de caché (`magazijn-sync`, 30 min) impide corridas simultáneas.
- Solo `SELECT` sobre su copia `magazijn_cafca` de la conexión; cualquier otra consulta se bloquea.
- Un artículo que ya no viene de CAFCA queda `is_active = false` (nunca se borra). Si la lectura trae menos de la mitad de los activos (`min_expected_ratio`), la corrida queda `partial` y no desactiva nada.
- Corridas en `magazijn_sync_runs`. Código de barras: `stock.ref` (EAN-13) por defecto; ver `Modules/Magazijn/README.md`.

**Lectura incremental de `stock_history` (MAG-23).** Tras copiar los productos, la misma corrida lee `stock_history` de CAFCA (~11 millones de filas) **solo con SELECT, por rangos de `id` y con tope por corrida**, y guarda por artículo el último conteo de inventario (`source = 11`: fecha, login CAFCA, id de la fila) y el último movimiento de cualquier tipo en `magazijn_cafca_activity`. **Apagado por defecto:** solo corre con `MAGAZIJN_HISTORY_ENABLED=true` (+ `config:cache`); antes, IT confirma que `stock_history` tiene índice por `id` y corre `magazijn:sync --dry-run`. Mientras está apagado, el sync no toca `stock_history` y «laatst geteld» solo usa los conteos de la app. El cursor (`magazijn_cafca_history_state.last_id`) avanza tras cada rango; una corrida nunca lee más de `MAGAZIJN_HISTORY_CAP` ids (por defecto 500 000) en rangos de `MAGAZIJN_HISTORY_CHUNK` (por defecto 25 000), y la siguiente continúa donde quedó: con ~11 M de filas la puesta al día tarda unas 22 corridas (≈ 2 días laborables de corridas horarias). Después, cada corrida solo lee las filas nuevas. Un fallo de CAFCA en esta fase no falla la copia de productos: queda en `magazijn_sync_runs.error` (`Historial: …`) y la corrida siguiente reanuda.
- Salida extra: `Historial: ids DESDE–HASTA de MAX (N %), F filas. Quedan K ejecuciones.` Columnas de la corrida: `history_from_id`, `history_to_id`, `history_max_id`, `history_rows`.
- `php artisan magazijn:sync --dry-run`: no copia ni escribe nada (ni el cursor); hace un único `SELECT max(id) FROM stock_history` y dice hasta dónde llegaría la próxima corrida y cuántas faltan. Úsalo antes de la primera ejecución en producción.
- Las consultas, siempre sobre la conexión de solo lectura `magazijn_cafca`: `select max(id) from stock_history`; `select art_id, art_type, max([date]) as last_at, count(*) as n from stock_history where id > ? and id <= ? group by art_id, art_type`; `select id, art_id, art_type, [date] as counted_date, [user] as login, user_crea from stock_history where id > ? and id <= ? and source = 11 order by id`.
- Una fila de inventario que escribió el propio write-back (su id está en `magazijn_cafca_writes.cafca_history_id`) NO es un conteo de CAFCA: cuenta como conteo de la app.

**Zonas («Ik tel: zona», MAG-24; los claims los sustituye MAG-26, ver abajo).** Varias personas cuentan en momentos distintos; el backend ofrece zonas (los almacenes de CAFCA + las zonas propias de la oficina, tabla `magazijn_zones`), un claim blando por zona (`magazijn_zone_claims`: una fila por zona, titular = el usuario o, para un invitado, el usuario CAFCA elegido) y «Mijn tellingen». Un claim **caduca `MAGAZIJN_ZONE_CLAIM_MINUTES` minutos (por defecto 30) después de su última actividad**; cada conteo que guarda el titular en un producto de la zona la renueva (`StockCounter`). No hay comando ni tarea programada: la caducidad se evalúa al leer (una fila vencida se ignora y la reemplaza el siguiente claim). Cambiar el valor requiere `config:cache` y reiniciar workers. Es solo una advertencia: nunca bloquea un conteo y **nada se escribe en CAFCA**. Migración aditiva `2026_12_29_100000_create_magazijn_zones`.
**Presencia en zonas («X werkt hier», MAG-26; sustituye al claim de MAG-24).** Varias personas pueden estar a la vez en una zona: tabla `magazijn_zone_presences` (una fila por zona + persona; invitado = el usuario CAFCA elegido). Una presencia se muestra mientras su última actividad sea de hace como mucho **`MAGAZIJN_ZONE_PRESENCE_MINUTES` minutos (por defecto 15)**; marcar la zona de nuevo o cada conteo de esa persona en un producto de la zona la renueva (`StockCounter`); «Zone loslaten» borra solo la suya. No hay comando ni tarea programada: la caducidad se evalúa al leer. Cambiar el valor requiere `config:cache` y reiniciar workers. Nunca bloquea ni devuelve 409 y **nada se escribe en CAFCA**. Las rutas `zones/{name}/claim` quedan como alias obsoletos de `presence` durante una versión; `magazijn_zone_claims` ya no se usa (se conserva). Migración aditiva `2026_12_31_100000_create_magazijn_zone_presences`.

**Fecha de inicio del inventario y zonas clicables (MAG-25).** Ajuste central «Inventaris sinds» en la tabla `magazijn_settings` (`key = inventory_since`, `value` `Y-m-d` o NULL, `updated_by` + `updated_at` = quién y cuándo; migración aditiva `2026_12_30_100000_create_magazijn_settings`). Se cambia en el panel Bertels → Magazijn → Zones (acción «Inventarisdatum»; vacío = borrar). Es el valor inicial del filtro «Counted since» de Voorraad y Zones (el usuario puede cambiarlo o vaciarlo) y `GET /api/v1/magazijn/me` lo devuelve como `inventory_since` (la app lo usa si el usuario no eligió fecha en el dispositivo). Vacío = el comportamiento anterior. Cada fila de Zones abre Voorraad con el filtro `zone` (misma regla de almacén mostrado) y el «Counted since» de la página. Etiqueta de invitado corta «Guest (LOGIN)» / «Gast (LOGIN)» / «Invité (LOGIN)» (`magazijn.guest.label`) en el panel y en los campos `by` de la API. Columnas redimensionables en todas las tablas Bertels (vista `filament.bertels.resizable-columns`, solo panel Bertels, anchos en `localStorage` por tabla, doble clic = restablecer; sin Vite). Nada se escribe en CAFCA.

---

### `magazijn:import-candidates` (MAG-11)

**Función:** Carga inicial de los artículos de `Inventaris.xlsx` (hojas `2025` y `2026`) que CAFCA no tiene como **candidatos** de "Nieuwe producten" (`magazijn_candidates` + `magazijn_candidate_counts`, solo MySQL propio; nunca escribe en CAFCA ni toca stock de productos). Un candidato por artículo distinto (artikelnummer, si no la descripción normalizada), con `source` `inventaris_2026` (si está contado en 2026) o `inventaris_2025`, `source_row`, magazijn/positie de 2025 cuando existe, y un conteo con la cantidad de 2026 (si no, la de 2025, con la nota `Inventaris 2025 (niet geteld in 2026)`). Excluye las filas cuyo artikelnummer ya está en el espejo de CAFCA. Idempotente: un artículo ya importado (misma clave) no se toca ni se vuelve a contar. Calcula las sugerencias "Lijkt op…" al terminar. Correr **siempre primero con `--dry-run`**.

```bash
php artisan magazijn:import-candidates /ruta/Inventaris.xlsx --user=<email> --dry-run
php artisan magazijn:import-candidates /ruta/Inventaris.xlsx --user=<email>
# Solo la hoja 2026 (decisión del usuario para la carga real: sus artículos y sus cantidades, nada de 2025)
php artisan magazijn:import-candidates /ruta/Inventaris.xlsx --user=<email> --sheet=2026 --dry-run
```

**Opciones:** `path` (obligatorio); `--user=<email>` obligatorio, usuario **activo** bajo el que quedan reportados los candidatos y sus conteos; `--sheet=2025|2026` lee solo esa hoja (artículos, ubicación y cantidades de esa hoja; no exige la otra); `--dry-run` lee y reporta sin escribir.

**Salida:** `Sheets read: 2025 (N rows), 2026 (M rows).` (con `--sheet`: `Sheets read: 2026 (M rows).` y `Articles not in CAFCA: X (Y with a quantity).`), `Articles not in CAFCA: …`, `Candidates: X to create, Y already imported.`, `Counts: …`, y `Dry run: nothing was written.` o `Imported. Candidates created: X. Counts recorded: Y.`

**Códigos de salida:** `0` OK o dry-run; `1` archivo inexistente o ilegible, falta la hoja 2025 o 2026 (o la de `--sheet`), `--sheet` distinto de 2025/2026, `--user` ausente o sin usuario activo con ese email, o error durante la carga (todo en una transacción: no queda nada a medias).

### `magazijn:import-inventaris` (KNX-82)

**Función:** Importa el `Inventaris.xlsx` de la oficina: archiva una hoja entera (solo lectura, `magazijn_inventory_archive_lines`) y registra como conteos las filas de otra hoja que coinciden con un producto del espejo (vía `StockCounter`: historial + stock). Es operativo y escribe datos: correr **siempre primero con `--dry-run`**.

```bash
php artisan magazijn:import-inventaris /ruta/Inventaris.xlsx --archive=2025 --counts=2026 --user=<email> --dry-run
php artisan magazijn:import-inventaris /ruta/Inventaris.xlsx --archive=2025 --counts=2026 --user=<email>
```

**Opciones:** `path` (obligatorio); `--archive=<año>` hoja a archivar; `--counts=<año>` hoja a contar (al menos una de las dos); `--user=<email>` obligatorio, usuario **activo** que corre el import (los conteos quedan a su nombre y a la hora del import); `--dry-run` lee y reporta sin escribir.

**Salida:** líneas `Sheet 2025 (archive): N rows read (…), M matched a product.`, `Archive 2025: N lines to store (X new, Y existing).`, `Sheet 2026 (counts): …`, `Counts: A to record, B skipped (already counted), C already imported, D unmatched.`, la lista de omitidos y de filas sin coincidencia, y `Dry run: nothing was written.` o `Imported. …`.

**Códigos de salida:** `0` OK o dry-run; `1` archivo inexistente o ilegible, hoja inexistente, año no numérico, sin `--archive`/`--counts`, `--user` ausente o sin usuario activo con ese email (no se escribe nada), o un error durante una fase (esa fase hace rollback).

**Notas:**
- Hoja `2025`/`2026`: fila 1 cabecera; filas 2–259 = bloque `outside` (fuera de CAFCA), 260+ = `cafca`; el match con un producto se decide por artikelnummer (`magazijn_products.reference`, sin mayúsculas ni espacios), no por el bloque. Filas sin artikelnummer ni omschrijving (p. ej. la fila SUM) se saltan. El total se recalcula EP × aantal.
- Archivo: upsert por (año, fila de la hoja); repetir no duplica. Conteos: solo filas con coincidencia y cantidad, sumadas por producto; un producto que ya tiene stock contado **no se sobrescribe** (se reporta como omitido). `client_uuid` determinista (UUID v5 por hoja + artikelnummer): repetir el import no registra nada nuevo.
- Cada fase (archivo, conteos) va en su propia transacción. El archivo real son datos de negocio: nunca se commitea.

### Asistente AI de Magazijn — "Invullen met AI" (MAG-15)

**Función:** `POST /api/v1/magazijn/candidates/analyze` (1–3 fotos de la caja → `{fields: {description, brand, supplier_reference, unit, barcode}, provider, model}`; nada se guarda: la app sube las mismas fotos al candidato con la ruta de fotos existente) y la bandera `ai_assistant` de `GET /api/v1/magazijn/me`. Las fotos viajan al proveedor de AI. No hay comando artisan; nunca se prueba contra un proveedor real en tests (se usa el proveedor `fake` de Intelligence).

**Configuración (apagado por defecto):**
- `MAGAZIJN_AI_ENABLED=true` enciende el interruptor (`magazijn.ai.enabled`). Apagado: la API responde 503 `ai_disabled` y `/me` dice `ai_assistant: false` (la app oculta el botón). Apagar de emergencia: `MAGAZIJN_AI_ENABLED=false` + `php artisan config:cache`.
- **Proveedor y modelo = tarea `product_photo_analysis` de Intelligence** (módulo Magazijn): `AI_PRODUCT_PHOTO_ANALYSIS_PROVIDER` (por defecto `anthropic`) y `AI_PRODUCT_PHOTO_ANALYSIS_MODEL` (por defecto `ANTHROPIC_VISION_MODEL`, hoy `claude-sonnet-5`), o desde el panel Claesen → AI providers (la tarea es editable). El modelo debe estar en `intelligence.ai.providers.<proveedor>.models`. Cambiar de proveedor = configuración, no código de Magazijn. Un proveedor nuevo (OpenAI…) = un driver de `TextGenerationProvider` que acepte `TextGenerationRequest::$images`, `'vision' => true` en su entrada de `intelligence.ai.providers` y su clave en `config/services.php`; hoy solo `anthropic` lee imágenes (el driver de Gemini rechaza las fotos).
- `ANTHROPIC_API_KEY` **debe existir** en el entorno de producción (nunca leer ni copiar archivos `.env`; verificarlo con quien administra el servidor). Sin clave, `/me` da `ai_assistant: false`.
- Límite: 10 llamadas/min por usuario (`throttle:10,1,magazijn-candidate-analyze`); 429 al superarlo. 502 `ai_failed` si el proveedor falla o responde algo que no es el JSON pedido.
- Costes: cada llamada queda en `ai_usage_events` con feature `product_photo_analysis` y módulo `magazijn` (tokens, imágenes, coste) y se ve en las pantallas de uso y costes de Intelligence. Cuando la marca se reconoce hay una segunda llamada solo de texto (sin fotos) para escribir la descripción con ejemplos de esa marca.

### Escritura a CAFCA desde Magazijn (KNX-85)

**Función:** El panel `bertels` → Magazijn → Voorraad ("Naar CAFCA", fila, página del producto y acción masiva) y la API `POST /api/v1/magazijn/products/{product}/cafca` escriben el stock contado a CAFCA como una toma de stock firmada con el login CAFCA del usuario (clase `CafcaWriteBack`). No hay comando artisan: **nunca** se prueba contra el SQL Server real salvo en el piloto de abajo.

**Configuración (todo apagado por defecto):**
- `MAGAZIJN_CAFCA_WRITEBACK=true` enciende el interruptor (`magazijn.cafca_writeback.enabled`). Apagado: ninguna acción visible, la API responde 403 `cafca_writeback_disabled` y la conexión `magazijn_cafca_write` ni se crea. Para apagar de emergencia: `MAGAZIJN_CAFCA_WRITEBACK=false` + `php artisan config:cache` (o `config:clear`).
- Permiso Spatie `magazijn.write_cafca` (guard `web`): lo crean la migración `2026_12_24_120000_create_magazijn_write_cafca_permission` y el seeder; por defecto `admin` (el `super_admin` pasa); **no** `warehouse_worker`. Se concede por usuario o rol desde el panel de usuarios/roles.
- `MAGAZIJN_CAFCA_USER_TABLE` (por defecto `CAFCASYSTEM.CAFCA.[user]`): tabla de usuarios CAFCASYSTEM que lee el sync de `bertels:sync-cafca-mirror` (columnas `id, name, login, email, fl_active`). Desde KNX-86 la firma ya no la consulta: usa `users.cafca_login` contra el espejo `bertels_mirror_cafca_users`. Nunca se selecciona `password`.
- El login SQL actual tiene derechos de propietario (L2): la barrera real es el código (lista cerrada de sentencias en `CafcaWriteBack::STATEMENTS`, una transacción, aserciones de una sola fila, check optimista, check de movimientos posteriores al conteo, auditoría). Una cuenta SQL de solo lectura + una `magazijn_writer` con permisos mínimos sigue siendo lo recomendable (T0).

**Piloto en producción (un artículo, con la oficina delante):**
1. `php artisan migrate` (crea `magazijn_cafca_writes`, columnas de espejo `cafca_*`, el permiso). `php artisan magazijn:sync` para llenar `cafca_location_rows/id/quantity`.
2. Elegir un artículo con **una sola** ubicación y contarlo en la app. Encender el interruptor solo para el piloto y dar el permiso a una persona con `users.cafca_login` vinculado (formulario de usuarios Bertels) a un usuario activo del espejo (`bertels:sync-cafca-mirror` antes).
3. En Voorraad, "Naar CAFCA" sobre ese artículo: revisar el antes/después del diálogo y confirmar.
4. Verificar **solo lectura**: `stock_history` (nueva fila `source = 11`, `quantity = 0`, `current_quantity` = contado, `user`/`user_crea` = login, `date`/`ts_crea` = ahora) y `stock_location` (`qty_on_stock`, `user_modif`, `ts_modif`); comparar con una toma de stock hecha en el cliente CAFCA; comprobar en el cliente CAFCA que el artículo se ve bien. Revisar la fila de `magazijn_cafca_writes` (`done`).
5. Si todo coincide, dejar el interruptor encendido; si no, apagarlo.

**Rollback:** una nueva toma de stock con la cantidad anterior (está en la auditoría `quantity_before`) hecha en el cliente CAFCA; una ubicación insertada por error se borra en el cliente CAFCA (el código nunca borra filas). Los envíos fallidos no dejan nada en CAFCA (transacción).

**Notas:**
- Un artículo con varias ubicaciones en CAFCA no se envía; el de 0 ubicaciones solo con ubicación de la app de hasta 2 caracteres y un almacén que exista en `location`.
- Si CAFCA registró un movimiento del artículo después del conteo (`stock_history.ts_crea > counted_at`), no se escribe; con el permiso se puede forzar (auditado como `forced`).
- `stock_history.id` no es identidad: `MAX(id)+1` con reintento (hasta 3) ante clave duplicada. Las demás columnas de la fila de toma de stock quedan `NULL` (a confirmar en el piloto con una fila real del cliente CAFCA).

### Modo invitado de Magazijn (MAG-12)

**Función:** La app de almacén ofrece "Gast / Guest": entra sin iniciar sesión como la cuenta técnica de invitado y dice "Ik ben gast van X" (X = usuario CAFCA activo de `bertels_mirror_cafca_users`, login único ≤ 15). Cada conteo del invitado se guarda **y se envía a CAFCA al instante** (mismo `CafcaWriteBack`: interruptor `MAGAZIJN_CAFCA_WRITEBACK`, lista cerrada, auditoría) firmado con el login de X. **Sin PIN ni código**: cualquiera en la red del almacén puede escribir stock en CAFCA con el login de cualquier usuario CAFCA (riesgo aceptado por el usuario, MAG-12 S2). No hay allowlist de IP: la app solo corre en la red privada de Electro Bertels.

**Configuración (apagado por defecto):**
- `MAGAZIJN_GUEST_ENABLED=true` enciende el modo (`magazijn.guest.enabled`). Se comprueba en **cada** petición de invitado.
- Cuenta técnica: una fila de `users` (`gast@magazijn.invalid`, rol `warehouse_worker`, organización Bertels, contraseña aleatoria que nadie conoce). Se crea sola en el primer "Ik ben gast van". Nunca entra al panel ni por Microsoft; no la borres ni la reutilices.
- Para escribir a CAFCA como invitado hace falta además `MAGAZIJN_CAFCA_WRITEBACK=true`; con él apagado el conteo se guarda y la app recibe `cafca.status = disabled`.

**Apagar de emergencia:** `MAGAZIJN_GUEST_ENABLED=false` + `php artisan config:cache` (o `config:clear`). Las sesiones de invitado abiertas terminan en la siguiente petición con 403 `{"error":"guest_disabled"}` y la pantalla de entrada deja de ofrecer "Gast". Para cortar solo la escritura: `MAGAZIJN_CAFCA_WRITEBACK=false`.

**Auditoría:** `magazijn_stock_counts`, `magazijn_location_changes` y `magazijn_cafca_writes` guardan `guest_cafca_user_id`, `guest_cafca_login`, `guest_ip`, `guest_user_agent` (solo en acciones de invitado; `NULL` en el resto). El panel muestra "Gast van NOMBRE (LOGIN)". `user_id` de esos registros es la cuenta técnica.

**Rollback de un conteo erróneo:** igual que MAG-9 (nueva toma de stock en el cliente CAFCA con `quantity_before` de `magazijn_cafca_writes`).

---

## Módulo Intelligence

### `intelligence:sync-mirror`

**Función:** Sincroniza datos del SQL Server ERP → MySQL local (tablas mirror en Performance).

```bash
php artisan intelligence:sync-mirror
php artisan intelligence:sync-mirror --projects   # CLA-910: todos los proyectos (activos e inactivos) + grupos de clientes, nada más
```

**Notas:**
- Solo lee de SQL Server (nunca escribe)
- Escribe en tablas `mirror_*` en MySQL
- Programado periódicamente (frecuencia según config)
- La corrida programada solo copia los proyectos activos. `--projects` copia también los inactivos y los grupos de clientes (`intelligence_mirror_relation_groups` / `_members`), que es lo que necesita `fieldops:classify-sports-facilities`, sin la carga de `--full` (horas, facturas, costos, materiales y ofertas de todo el historial). En producción, solo con GO del propietario.

---

### `intelligence:build-material-brain`

**Función:** Construye el índice de materiales para `MaterialIntelligenceService` (similarity search).

```bash
php artisan intelligence:build-material-brain
```

---

### `intelligence:map-warehouse-categories`

**Función:** Mapea categorías del almacén ERP a categorías locales para análisis.

```bash
php artisan intelligence:map-warehouse-categories
```

---

### `intelligence:ai-usage-reprice`

**Función:** Rellena `ai_usage_events.estimated_cost` (USD) con el catálogo `ai_model_prices`, usando el precio vigente en el `created_at` de cada fila (CLA-730).

```bash
php artisan intelligence:ai-usage-reprice               # solo filas sin costo
php artisan intelligence:ai-usage-reprice --all         # recalcula todas
php artisan intelligence:ai-usage-reprice --from=2026-11-01   # solo created_at >= esa fecha
```

**Notas:**
- Imprime `N rows priced, M rows without a price`; sale con 0.
- El costo se calcula al registrar la llamada y queda fijo; este command sirve para filas sin costo (modelo sin precio en su momento) o para recalcular tras corregir precios (`--all`).
- Cálculo con enteros (sin floats), redondeo a 6 decimales.

---

### `intelligence:ai-balance`

**Función:** Muestra el dinero estimado disponible por proveedor de IA (gemini, anthropic, openai), todo en EUR: crédito o presupuesto cargado a mano menos el gasto medido en `ai_usage_events` (CLA-738).

```bash
php artisan intelligence:ai-balance                    # todos los proveedores
php artisan intelligence:ai-balance --organization=12  # gasto solo de esa organización
```

**Notas:**
- Columnas: Provider, Mode, Spend this month (EUR), Total spend (EUR), Credit/Budget (EUR), Available (EUR), Unpriced calls, Next expiry. Sale con 0.
- `prepaid` (hay recargas en `ai_credit_topups`): recargas vigentes (convertidas a EUR a su fecha de compra) menos el gasto desde la compra más antigua vigente. `postpaid` (presupuesto en `ai_provider_budgets`, sin recargas): presupuesto del mes menos gasto del mes. `none`: Available `-`.
- Available puede ser negativo (no se recorta). `*` marca filas con llamadas sin costo (`Unpriced calls` > 0): el gasto está subestimado; `intelligence:ai-usage-reprice` puede rellenarlas.
- USD→EUR con `ai_exchange_rates` (1 EUR = rate USD), día por día, redondeo half-up a centavos; sin tasa vigente usa la más antigua. Es una estimación: el gasto prepago no se reparte entre recargas y Google factura en su moneda.
- `--organization` filtra solo el gasto; crédito y presupuesto son globales (cuentas compartidas).
- Recargas, presupuestos y tasas se cargan a mano hasta que F4 agregue los formularios.

---

### `intelligence:ai-alerts`

**Función:** Aviso diario a los `super_admin` activos (campana de Filament + correo en cola, en el idioma de cada uno) cuando el dinero o las credenciales de IA necesitan atención (CLA-746). Programado a diario a las 07:30 Europe/Brussels con `withoutOverlapping()`.

```bash
php artisan intelligence:ai-alerts            # detecta, registra y envía
php artisan intelligence:ai-alerts --dry-run  # solo lista; no envía ni registra nada
```

**Notas:**
- Alertas (una línea `proveedor tipo periodo` por cada una): `budget_80` / `budget_100` (gasto >= 80% / 100% del presupuesto mensual postpago, o del crédito vigente prepago; si se cumplen ambas solo sale `budget_100`), `credit_expiring` (recarga vigente que vence en <= 30 días), `insufficient_credit` y `credentials_failing` (`missing_token`/`missing_endpoint`) con filas de error en las últimas 24 h.
- Dedupe con `ai_alert_deliveries` (unique proveedor + tipo + periodo): mes `Y-m` (presupuesto postpago), `id de la recarga más antigua:crédito total` (prepago: una recarga nueva rearma la alerta), id de la recarga (vencimiento), día `Y-m-d` (errores).
- Un solo aviso combinado por destinatario y ejecución. Las filas se guardan antes de notificar: si el envío falla se registra solo la clase de la excepción, las filas se conservan (no hay reenvío masivo) y sale con código 1.
- Sin `super_admin` activo avisa (`No active super_admin recipients; nothing sent.`) y no registra nada. Salida: `N alerts sent to M recipients`.
- `insufficient_credit` es un código fijo: Claude lo registra si el SDK devuelve `billing_error` o el mensaje dice «credit balance»; OpenAI si `error.code` es `insufficient_quota`. Nunca se guarda el texto del proveedor.
- Los destinatarios se eligen por rol global (known-risks, multiorg 4), a propósito: las cuentas de los proveedores son compartidas y la página es solo de `super_admin`.

---

## Módulo Performance

### `performance:sync-all`

**Función:** Ejecuta todos los syncs necesarios para Performance (wrapper de múltiples syncs): empleados, facturas y, solo si `performance.nightly_audit.enabled` está activado, la auditoría AI nocturna de proyectos. Programado a diario a las 02:00.

```bash
php artisan performance:sync-all
```

**Notas (CLA-879):** la auditoría AI nocturna está **desactivada por defecto** (`PERFORMANCE_NIGHTLY_AUDIT_ENABLED`). Encolaba un `AuditProjectJob` (llamada a Gemini) por cada proyecto de CAFCA en la cola `analysis`, que ningún worker procesa (`claesen-worker` escucha `default,mailing`): se acumularon 103 076 trabajos. No la actives ni arranques un worker en `analysis` sin un plan de coste. La auditoría manual desde la ficha del insight va a la cola `default` y sigue funcionando.

---

### `performance:populate-project-insights`

**Función:** Genera insights analíticos para todos los proyectos usando datos mirror y Gemini.

```bash
php artisan performance:populate-project-insights
```

**Notas:** Llama a Gemini por cada proyecto. Puede generar costos si hay muchos proyectos. Usar con límite si está disponible.

---

### `performance:analyze-technicians`

**Función:** Analiza arquetipos de técnicos con IA (Gemini).

```bash
php artisan performance:analyze-technicians
```

---

### `performance:send-watchdog-report`

**Función:** Envía el reporte Watchdog de riesgo financiero a `orelvys.cuellar@claesen-verlichting.be`.

```bash
php artisan performance:send-watchdog-report
```

**Notas:**
- Programado para lunes por la mañana
- Alerta si (Costo Real − Facturado) > €2,500 (WIP Trap)
- Alerta inmediata si > €20,000 (threshold `WATCHDOG_IMMEDIATE_THRESHOLD`)

---

## Módulo Prospects

### `prospects:import-works-leads`

**Función:** convierte en leads las adjudicaciones que el conector de obra marcó (`opportunities_works_awards`). Es el puente entre los dos módulos y el paso que **no existía** (CLA-622): traer adjudicaciones no creaba leads, y los 177 de dev se importaron a mano. Un schedule que solo trae datos no llena ninguna lista.

```bash
php artisan prospects:import-works-leads
```

- **Programado:** a diario a las 07:15, 45 minutos después de la ingesta de obra.
- **Idempotente y barato de repetir:** salta las adjudicaciones que ya produjeron un lead, así que correrlo de más no rompe nada y el costo no crece con el historial.
- Reporta `imported` y `skipped, no published winner`: ~13 % de las adjudicaciones de TED no publican ganador (CLA-606, CLA-607) y ese hueco se cuenta en vez de esconderse.
- **Importar no es promover.** Promover un lead a prospecto —y con él escribir el nombre, el email y el teléfono de una persona— sigue siendo un acto humano, uno a uno, con confirmación (CLA-615).

### `prospects:sync-master`

**Función:** Orquesta todos los syncs de federaciones en un solo command.

```bash
php artisan prospects:sync-master
```

---

### Syncs individuales de federaciones

```bash
php artisan prospects:sync-rbfa-graphql   # RBFA — fútbol belga
php artisan prospects:sync-lbfa           # LBFA — fútbol belga francófono
php artisan prospects:sync-aft            # AFT — tenis
php artisan prospects:sync-hockey         # Hockey belga
php artisan prospects:sync-tpv            # TPV
php artisan prospects:sync-val            # VAL
```

**Motivos de fallo de `prospects:sync-rbfa-graphql` (CLA-663):** cada serie (o club en el enriquecimiento) que falla guarda su motivo: `HTTP <código> <content-type>: <inicio de la respuesta sin HTML>` (p. ej. la página «Access Denied» de Akamai con HTTP 200 `text/html`, o el primer mensaje GraphQL como `PersistedQueryNotFound`) o `<Clase de excepción>: <mensaje>` (máx. ~200 caracteres). Dónde verlos:
- `SyncHistory.logs` (pantalla de historial): líneas `❌ Series <id> (<provincia>) failed: <motivo>` si el fallo es parcial; si fallan **todas** las series, líneas agrupadas `❌ <N> series failed: <motivo>` antes de `Error: All RBFA discovery series failed.`
- `storage/logs/laravel.log`: un único `WARNING All RBFA discovery series failed.` con los motivos y sus recuentos, solo cuando fallan todas.

**Notas:**
- Todos los syncs son idempotentes
- Usan `firstOrCreate` / `updateOrCreate` para evitar duplicados
- El historial queda en `SyncHistory`

---

## Módulo FieldOps

### `fieldops:generate-maintenance-work-orders`

**Función:** Genera una orden de trabajo para cada plan de mantenimiento recurrente cuyo `next_due_at` vence dentro de la ventana de antelación (o ya venció) y adelanta el plan al siguiente ciclo. La orden de un ciclo futuro lleva `scheduled_for = next_due_at`; si el plan perdió ciclos, se crea una sola orden fechada «ahora» y el plan salta al primer ciclo futuro.

```bash
php artisan fieldops:generate-maintenance-work-orders --dry-run
php artisan fieldops:generate-maintenance-work-orders
```

**Notas:**
- Ventana de antelación (CLA-875): `config('fieldops.maintenance_plans.lead_days')`, entorno `FIELDOPS_MAINTENANCE_LEAD_DAYS` (default `14` días; `0` = solo planes ya vencidos; negativo = `0`). Nunca supera un ciclo del plan (semanal ≤ 7 días, diario ≤ 1 día).
- `--dry-run` cuenta los planes dentro de su ventana sin escribir (el mismo número que generaría la ejecución real).
- Cada plan se bloquea dentro de una transacción para evitar duplicados por ejecuciones concurrentes.
- Programado cada hora con `withoutOverlapping()` desde `FieldOpsServiceProvider`.
- No crea `FoMaintenanceRecord`; ese historial nace únicamente al validar/cerrar una orden ejecutada.

### `fieldops:check-request-alerts`

**Función:** Revisa solicitudes de mantenimiento de cliente contra los umbrales operacionales de Fase 5 — sin primera respuesta del backoffice (`no_first_response`) y resueltas sin confirmación del cliente (`awaiting_confirmation`) — y notifica a `admin`/`super_admin` vía notificación de base de datos.

```bash
php artisan fieldops:check-request-alerts --dry-run
php artisan fieldops:check-request-alerts
```

**Notas:**
- Umbrales en `config('fieldops.request_alerts')`: `FIELDOPS_REQUEST_ALERT_FIRST_RESPONSE_HOURS` (default 24h), `FIELDOPS_REQUEST_ALERT_CONFIRMATION_WAIT_DAYS` (default 7 días).
- Idempotente vía `updateOrCreate` en la clave única `(maintenance_request_id, alert_type)` de `fo_maintenance_request_alerts` — no duplica ni renotifica mientras la alerta siga abierta.
- Se auto-resuelve solo (marca `resolved_at`) en la corrida siguiente una vez que la condición deja de cumplirse; la misma fila se reutiliza si la solicitud vuelve a incumplir en un ciclo posterior (reapertura), por lo que sí puede volver a notificar.
- Programado cada hora con `withoutOverlapping()` desde `FieldOpsServiceProvider`, junto a `fieldops:generate-maintenance-work-orders`.
- Ver el runbook operacional completo (qué hacer con cada tipo de alerta) en `docs/ai/production-readiness.md`, sección "Claesen-Client".

### `fieldops:classify-sports-facilities` (simulación por defecto, `--apply` guarda grupo y motivo, CLA-911 / CLA-912)

**Función:** Propone para cada complejo un grupo **A–G** con un código de motivo y cómo se enlazó, a partir del espejo del ERP. **Sin `--apply` es una simulación: no escribe nada.** No consulta el ERP (`sqlsrv`); lee solo `fo_complexes`, `fo_clients`, `intelligence_mirror_projects` y `intelligence_mirror_relation_group_members`.

```bash
php artisan fieldops:classify-sports-facilities                       # simulación: tablas + qué escribiría --apply
php artisan fieldops:classify-sports-facilities --group=C,E --limit=50
php artisan fieldops:classify-sports-facilities --group=G
php artisan fieldops:classify-sports-facilities --apply               # guarda grupo y motivo (CLA-912)
```

**Salida:** recuento por grupo (siempre los siete) con la marca propuesta, recuento por método de enlace (`address_seq`, `address_text`, `single_complex`, `none`), proyectos (total y enlazados) y proyectos sin datos (sin complejo, cliente fuera de FieldOps, tipo 0/vacío, `customer_type` 0/vacío), una tabla por grupo (id, complejo, cliente, motivo, enlace) y, al final, el resumen de lo guardado: clasificados, saltados (decisión manual), sin cambios, **«Would write» (simulación) / «Written» (`--apply`)** y cuántos quedan en «Por revisar».

**Opciones:** `--group=` limita **las tablas** a esos grupos (repetible o separado por comas, mayúsculas o minúsculas; un grupo desconocido falla con código 1); los recuentos siempre cubren todos. `--limit=N` limita las filas de cada tabla (entero positivo; el encabezado conserva el total y se avisa de cuántas faltan). **`--apply`** guarda y **no se combina con `--group`** (falla con código 1 sin escribir: `--group` solo recorta lo impreso, `--apply` guarda los siete grupos).

**`--apply` (CLA-912) escribe SOLO dos columnas de `fo_complexes`:** `sports_facility_erp_group` (A–G) y `sports_facility_review_reason` (código, solo C y E; `NULL` en los demás, y se limpia si el ERP ya no lo dice). **Nunca toca `is_sports_facility`**, ni `sports_facility_decided_*`, ni `version` ni `updated_at`; **salta todo complejo con decisión manual** (`sports_facility_decided_at` no nulo; el `UPDATE` repite la condición por si alguien decide a mitad de la corrida). Es idempotente: repetirlo no escribe nada si el ERP no cambió. Una transacción. «Por revisar» = motivo guardado y sin decisión manual.

**Reglas (orden A → G, gana el primero):**
- **A** hay un proyecto deportivo (`project.type` 4 o 5) enlazado al complejo · **B** el cliente es un club: está en un grupo 102–106 o **más de la mitad** de sus proyectos con `customer_type` conocido son 2 (mayoría, no uno solo: un contratista con un único proyecto de club no es un club; la mitad exacta no es mayoría) · **C** hay proyectos clasificados enlazados al complejo y todos son no deportivos · **D** los proyectos clasificados del cliente son todos deportivos · **E** los proyectos clasificados del cliente son todos no deportivos · **F** cliente con proyectos pero mixto, o solo sin clasificar, sin enlace · **G** sin datos.
- **`project.type` 0 y `customer_type` 0 = sin clasificar**, no «Industrie» ni «no deportivo». Un proyecto de tipo 0 cuenta como **sin dato**: no impide C, D ni E (CLA-922, decisión del propietario del 2026-12-31). Un cliente con solo proyectos de tipo 0 cae en F (`client_only_unclassified_projects`).
- **Enlace proyecto → complejo** (el primero que coincide): `address_seq` (mismo cliente y `project_address_seq_nr` = `delivery_seq_nr`) → `address_text` (el texto libre de la dirección del proyecto contiene la calle del complejo, sin mayúsculas, tildes ni signos, con el número completo) → `single_complex` (el cliente tiene un solo complejo).
- Marca (regla del propietario): A, B, D = deportiva confirmada por el ERP; **C, E = «Por revisar» con su motivo y NUNCA se ocultan solos**; F, G = deportiva por defecto. **El nombre del complejo nunca se usa** («Bosuilstadion» con solo proyectos no deportivos es C y sigue visible hasta que una persona decide).

**Noche (S14 (5)):** `fieldops:sync-complexes-from-relation-deliveries` (encadenado tras `intelligence:sync-mirror`, también desde el sync manual y el reset QA) clasifica **todos los complejos no borrados y sin decisión manual** (`sports_facility_decided_at` nulo), nuevos y existentes (decisión del propietario 027 punto 5), por el mismo camino que `fieldops:classify-sports-facilities --apply` (`ComplexSportsReviewService::classifyAndStore(write: true)`): guarda **solo** grupo y motivo; **nunca** `is_sports_facility` (no oculta nada solo), `decided_*`, `version` ni `updated_at`. Los C/E quedan en «Por revisar». Un complejo con decisión manual se salta siempre (el `UPDATE` repite la condición). **Si la señal deja de ser C/E, el motivo se borra y el complejo sale de «Por revisar»** (el grupo se actualiza): la propuesta se recalcula cada noche desde el espejo. Los complejos restaurados por el sync se clasifican como cualquier otro. Se clasifica en cada corrida, haya o no complejos nuevos. Un fallo al clasificar se avisa y se registra (`report()`), pero no hace fallar el sync (los complejos ya están guardados). El schedule no cambia. El schedule no cambia. **No hace falta ninguna corrida `--full` del espejo** (en producción, solo con GO aparte).

**Backoffice:** pestaña «To review» de Sites (badge en la misma consulta agregada que las otras), columna con el motivo traducido y acciones masivas «Sports site» / «Not a sports site» (esta última avisa del impacto como ocultar); confirmar guarda quién y cuándo con `ComplexSportsFacilityService` y saca el complejo de la pestaña.

**Notas:** los complejos borrados (soft delete) no se clasifican ni salen en «Por revisar». Las cifras dependen del espejo: ejecutar antes `intelligence:sync-mirror` si hace falta datos frescos (en producción, solo con GO). **Producción: `--apply` no ejecutado y sin GO**; ejecutarlo primero en simulación y revisar los recuentos con el propietario. Deshacer: `UPDATE fo_complexes SET sports_facility_erp_group = NULL, sports_facility_review_reason = NULL WHERE sports_facility_decided_at IS NULL` (no cambia nada visible; una decisión manual no se ve afectada).

### `db:seed --class=FieldOpsInitialCatalogSeeder` (carga inicial de catálogos, CLA-878)

**Función:** Carga una sola vez los catálogos de FieldOps (acceso, cuadros, seguridad, estructura, terreno, marcos, subgrupos y tipos de luminaria, mantenimiento) en un entorno que no los tiene. **Producción: NO ejecutada y sin GO**; la ejecuta una persona, con el GO del propietario, siguiendo `docs/FieldOps/lightatlas-catalog-load.md` (comprobaciones previas, recuentos esperados, repetición y deshacer por ids).

```bash
cd /srv/www/claesen/current && sudo -u www-data php artisan db:seed --class='Modules\FieldOps\Database\Seeders\FieldOpsInitialCatalogSeeder' --force 2>&1 | tee ~/catalog-load-$(date +%F).log
```

**Notas:**
- Solo crea y solo en tablas vacías (borradas incluidas): una tabla con filas se salta (`skipped`); repetirlo no duplica ni pisa cambios del panel. Mantenimiento crea solo los códigos que faltan (`replacement` y `removal` no se tocan).
- Comprueba las 16 imágenes antes de escribir; una transacción, sin eventos, `ai_translation_status = complete`.
- Imprime los ids creados por tabla y una línea JSON que empieza por `{`; el SQL de deshacer borra por esos ids, nunca por fecha.
- **Nunca en producción:** `RebuildLuminaireCatalogSeeder` (borra luminarias), `FieldOpsDemoDataSeeder` y `DatabaseSeeder` (bloqueados con una excepción desde CLA-878), los seeders de QA y `core:qa-reset-environment`. Tampoco los seeders de catálogo habituales (`updateOrCreate` pisaría el panel).

---

## App (raíz)

### `sync:employees`

**Función:** Sincroniza empleados del SQL Server ERP → MySQL local.

```bash
php artisan sync:employees
```

---

## Comandos de mantenimiento Laravel

> **Producción (prod-priv-01):** `opcache.validate_timestamps=0` (`/etc/php/8.4/fpm/conf.d/10-opcache-prod.ini`) — PHP-FPM no relee archivos por su cuenta. Cualquier `config:cache`/`config:clear` corrido fuera de un deploy completo (edición manual de `shared/.env`, por ejemplo) requiere además `sudo systemctl reload php8.4-fpm`, o el cambio queda escrito en el archivo cacheado pero invisible para el tráfico real hasta el próximo deploy. Usar `infrastructure/scripts/reload-config.sh` para este caso (config:clear + config:cache como `www-data` + reload de PHP-FPM en un solo paso). `infrastructure/scripts/deploy.sh` ya hace el reload como parte de un deploy normal (paso 9), no hace falta correrlo aparte ahí.

```bash
# Cache
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan cache:clear

# Migraciones
php artisan migrate
php artisan migrate:status
php artisan migrate:rollback
php artisan migrate --force           # en producción

# Modelos
php artisan model:prune               # si hay modelos con Prunable

# Sail (Docker)
sail up -d
sail down
sail artisan ...
sail composer ...
```

## Publicación del sitio estático: driver de entrega (CLA-790)

Cada publicación se entrega con un driver, por sitio o global:

| Driver | Qué hace | Éxito |
|---|---|---|
| `webhook` (por defecto) | POST firmado (HMAC) a `STATIC_SITE_WEBHOOK_URL` | HTTP 202 |
| `github_dispatch` | `POST https://api.github.com/repos/{owner/name}/dispatches` con `event_type: backend_update` y `client_payload: {reason, keys}` | HTTP 204 |

- Variables de entorno: `STATIC_SITE_DRIVER` (`webhook` \| `github_dispatch`), `STATIC_SITE_GITHUB_REPO` (`owner/name`), `STATIC_SITE_GITHUB_TOKEN`.
- Columnas por sitio (anulan el global): `sites.static_site_driver`, `sites.static_site_github_repo`. El token **nunca** va en la base de datos: sólo en el entorno.
- Si falta el token o el repo es inválido, la publicación falla sin enviar nada y pasa por la misma ruta de reintentos/estado de error que un webhook fallido (el mensaje nunca incluye el token).
- Token: PAT *fine-grained* limitado sólo al repositorio destino. `POST /repos/{owner}/{repo}/dispatches` exige el permiso de repositorio **Contents: write** (docs.github.com, «Permissions required for fine-grained personal access tokens», verificado 2026-12-05; un PAT clásico necesita el scope `repo`, demasiado amplio). GitHub responde `204` cuando acepta el evento: eso confirma que se encoló, no que el build terminó. No probado contra GitHub real desde este repositorio.
- 204 sólo significa "GitHub aceptó el evento", no que el build haya terminado.
