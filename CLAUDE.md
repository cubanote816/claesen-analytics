# CAFCA Intelligence Hub — Guía para Claude

> Leer esto al inicio de cada sesión. Es la fuente de verdad del proyecto.

---

## AI Harnesses

Orden de lectura al inicio de sesión: ver `AGENTS.md` (fuente única, no duplicar aquí). Protocolo detallado de arranque: `.agents/rules/00-project-startup.md`.

### Índice de harnesses (`docs/ai/`)

| Archivo | Propósito |
|---------|-----------|
| `README.md` | Índice completo y guía de lectura por tipo de tarea |
| `fieldops-maintenance-roadmap.md` | Roadmap maestro de mantenimiento: fases CLA-267/266/271/268, Claesen-Client y producción |
| `project-protocol.md` | Flujo obligatorio: ticket → plan → aprobación → implementar → commit → GO |
| `context-map.md` | Mapa real del proyecto: stack, módulos, rutas, jobs, dependencias |
| `module-contracts.md` | Reglas no negociables por módulo (Mailing, Safety, Website, Cafca…) |
| `testing-checklists.md` | Qué testear según el tipo de cambio; comandos de test por módulo |
| `production-readiness.md` | Checklist de staging y producción; migraciones, scheduler, smoke tests |
| `laravel-13-readiness.md` | Baseline de PHP/Composer, entornos y riesgos del programa CLA-514 |
| `laravel-13-compatibility-matrix.md` | Matriz exacta, lockfile objetivo simulado y gate previo a CLA-519 |
| `laravel-13-staging-certification.md` | Checklist de ejecución de CLA-525 (E2E por rol + subsistemas) + ensayo de rollback / health check (CLA-523) |
| `code-review-rubric.md` | Cómo revisar un PR: prioridades, severidades, reglas por módulo |
| `known-risks.md` | Riesgos abiertos, deuda técnica, bloqueantes y decisiones pendientes |
| `prompt-templates.md` | Prompts reutilizables para las tareas más comunes |
| `commands-runbook.md` | Todos los comandos Artisan con descripción y notas operativas |
| `handoff-strategy.md` | Cómo mantener y usar `handoff.md` y los documentos de módulo |
| `module-documentation.md` | Guías de usuario en la app (en/nl) y su test de cobertura |
| `production-inventory.md` | Qué corre en producción por módulo y qué guía tiene (CLA-718) |

**Documentar al cerrar (CLA-718):** antes de cerrar una funcionalidad que cambie lo que el usuario ve o hace, correr la skill `.agents/skills/feature-documentation/SKILL.md` (regla siempre activa: `.agents/rules/10-feature-documentation.md`). Sin línea `Docs:` en el cierre, no hay Done.

---

## Regla operativa clave

Todo cambio debe pasar por Linear. Para una solicitud autorizada que requiera cambios y no tenga ticket activo, el agente crea el ticket y lo mueve a `In Progress` automáticamente; no pide una aprobación separada para esa gestión. Las consultas, revisiones y diagnósticos sin cambios no requieren ticket.
No se edita código sin ticket activo, plan presentado y aprobación explícita.
Cada ticket debe terminar con tests relevantes, actualización de `CLAUDE.md` y `handoff.md`, commit Git dedicado y GO técnico del usuario.

---


## Proyecto

**CAFCA Intelligence Hub** — sistema de inteligencia de negocio para Claesen Verlichting (BV), contratista belga de iluminación exterior. Conecta el ERP legacy (SQL Server, ReadOnly) con una capa analítica moderna sobre MySQL + IA.

**Objetivo:** "Guardián del Flujo de Caja" y "Auditor IA" bajo política de Cero Complacencia sobre riesgos financieros.

---

## Stack

| Capa | Tecnología |
|------|------------|
| Backend | Laravel 12 / PHP 8.3+ |
| Admin UI | Filament V5 (Bleeding Edge) |
| DB local | MySQL 8.4 |
| DB legacy | SQL Server 192.168.254.102 (ReadOnly) |
| Módulos | nwidart/laravel-modules ^12.0 |
| Auth | Laravel Sanctum + Azure OAuth (Microsoft Graph) |
| RBAC | spatie/laravel-permission |
| IA | Google Gemini en Vertex AI `europe-west1` (`gemini-2.5-flash`, service account; `GEMINI_API_URL` en `.env`, CLA-736) + Anthropic Claude Sonnet 5 (`Modules/Intelligence/Services/ClaudeVisionService`, identificación visual FieldOps). **Tareas nuevas (CLA-714):** `TextGenerationManager` elige proveedor y modelo por tarea — pantalla *AI providers* (super_admin/admin) → `config('intelligence.ai.tasks')` → `default`, con lista de modelos permitidos; las claves siguen en `.env`; ver `docs/ai/module-contracts.md` (Intelligence) |
| Infra | Docker Sail, Redis, Meilisearch |

---

## Programa Laravel 13 (CLA-515 → CLA-532) — cerrado técnicamente

| Hito | Estado | Detalle |
|------|--------|---------|
| Baseline/readiness (CLA-515) | ✅ Done | `docs/ai/laravel-13-readiness.md` |
| Saneamiento de seguridad Laravel 12 (CLA-520) | ✅ Cierre técnico aprobado | — |
| Matriz de compatibilidad (CLA-518) | ✅ Cierre técnico aprobado | `docs/ai/laravel-13-compatibility-matrix.md` |
| Upgrade del núcleo a Laravel 13 (CLA-519) | ✅ Cierre técnico aprobado | El repo corre Laravel 13.29.0 |
| Spatie majors (CLA-526) | ✅ Cierre técnico aprobado | Activitylog 5 / Query Builder 7 / Permission 8 / Translatable 6.14 |
| nwidart/laravel-modules 13 (CLA-517) | ✅ Cierre técnico aprobado | Bump puro de compatibilidad |
| Filament 5.7 / Livewire 4.4 / Media Library (CLA-516) | ✅ Cierre técnico aprobado | — |
| Auth / sesiones / CSRF / Sanctum (CLA-521) | ✅ Cierre técnico aprobado | `PreventRequestForgery` drop-in |
| Cache / queues / scheduler / mail (CLA-522) | ✅ Cierre técnico aprobado | Bug real de cache de rankings corregido |
| PHPUnit 12 + estabilización de suite (CLA-524) | ✅ Cierre técnico aprobado | — |
| Casing de directorios de migración (CLA-527) | ✅ Cierre técnico aprobado | — |
| Certificación de staging + CI (CLA-525 / CLA-523) | 🚧 CI verde (1355/0/0/2); staging real y despliegue pendientes de infra | `docs/ai/laravel-13-staging-certification.md` |
| `env()` incompatible con `config:cache` (CLA-532) | ✅ Done, validado por CI | — |

**Estado final verificado:** CI de PR #9 (`release/laravel-13-rc1`) en verde — `1355 passed / 0 failed / 0 errors / 2 skipped`. Sin merge a `main`, sin deploy a producción. Staging real (CLA-530) y el despliegue certificado (CLA-525/523) siguen bloqueados por infraestructura, no por código.

**Detalle completo de cada ticket (verificaciones, comandos, hashes de commit, clasificación de fallos de test):** `docs/ai/archive/laravel-13-migration-log.md`.

## Historial de cierres técnicos — Laravel 13 (CLA-514 y subtickets)

El detalle completo de cada cierre técnico (CLA-515 a CLA-532) se archivó en `docs/ai/decisions-log.md` — no es lectura obligatoria. Consultar solo si una tarea toca puntualmente uno de esos tickets.

---

## Restricciones críticas — NUNCA ignorar

1. **SQL Server es ReadOnly.** Jamás generar `save()`, `update()`, `create()`, `delete()` en conexión `sqlsrv`. Todos los modelos Cafca usan `ReadOnlyTrait`. Lanza `LogicException` si se intenta mutar.

2. **Filament V5 únicamente.** Usar `Filament\Schemas\Schema` para Forms e Infolists. NO clases de V3/V4.

3. **IDs nunca son enteros.** Los IDs del ERP legacy son strings. Siempre `trim()` en modelos Cafca.

4. **Idioma:** código/variables/comentarios en inglés. UI/labels/notificaciones en holandés (NL) para navegadores NL, inglés para el resto.

5. **`project_manager` no tiene acceso al panel Filament** (CLA-205, 2026-07-03). `User::hasPanelAccess()` es la fuente única de verdad; `canAccessPanel()` sigue permitiendo el login (solo mira `is_active`) y el gate real lo aplica el middleware `EnsurePanelAccess`, que redirige a `/auth/no-access` (página de bienvenida propia) en vez de usar el 403 nativo de Filament. No volver a agregar `project_manager` a ningún `canAccess()` de recurso/página del panel — usa la PWA de Safety, no este backoffice. **`technician` es la excepción deliberada** (CLA-581, 2026-09-22): tiene `hasPanelAccess()` true, pero acotado por diseño a `Modules/FieldOps/Filament/Pages/MyWorkOrders` — todo recurso/página existente (incluidos los que no tenían `canAccess()` propio y por defecto de Filament quedaban abiertos a cualquier usuario del panel, ver `helpers.php::get_authorization_response`) excluye explícitamente `technician`. `Modules\Core\Filament\Pages\Auth\Login::authenticate()` (CLA-363) también dejó de bloquear su intento de login — solo `client` sigue en ese denylist. Cualquier resource/page nuevo sin `canAccess()` propio hereda ese default-allow de Filament — agregar el guard explícito si no debe ser visible para `technician`.

6. **Sesión expirada (419) usa modal branded, no el `confirm()` nativo de Livewire** (CLA-208, 2026-07-04). Interceptado vía `Livewire.hook('request', ({fail}) => fail(({status, preventDefault}) => {...}))` en `Modules/Core/resources/views/filament/session-expired-modal.blade.php`, enganchado al `PanelsRenderHook::BODY_END` de `AdminPanelProvider.php`. No revertir a dejar pasar el 419 sin `preventDefault()` — el `confirm()` del vendor volvería a dispararse. Si se agregan clases Tailwind arbitrarias nuevas en esta u otras vistas, correr `npm run build` local para verlas (no afecta producción, `deploy.sh` ya lo hace).

7. **En prod-priv-01, `opcache.validate_timestamps=0`** (`/etc/php/8.4/fpm/conf.d/10-opcache-prod.ini`) — PHP-FPM nunca relee archivos por su cuenta (CLA-232, 2026-07-06: esto rompió el login de Azure OAuth porque `config:cache` reescribía el archivo pero los workers seguían con el bytecode viejo). `infrastructure/scripts/deploy.sh` ya recarga PHP-FPM en cada deploy completo (paso 9) — no quitar ese paso. Para ediciones manuales de `shared/.env` **sin** un deploy completo, correr `infrastructure/scripts/reload-config.sh` (config:clear + config:cache + `systemctl reload php8.4-fpm`), nunca solo `config:cache` a mano.

8. **`SESSION_DOMAIN` no puede ser un valor estático en `.env`** (CLA-233, 2026-07-06). Filament (`backoffice.claesen.local`) y la PWA Safety/`service.claesen-verlichting` (Sanctum SPA sobre `*.claesen-verlichting.be`, requiere cookie compartida entre `service.claesen-verlichting.be` y `backend.claesen-verlichting.be`) necesitan dominios de cookie *incompatibles* — arreglar uno con un valor fijo en `.env` rompe el otro. Se resuelve en `Modules/Core/Http/Middleware/ResolveSessionCookieDomain.php` (middleware global, `$middleware->prepend(...)` en `bootstrap/app.php`, corre antes que `StartSession`/`VerifyCsrfToken`/Sanctum stateful) usando `EnsureFrontendRequestsAreStateful::fromFrontend()` (Origin/Referer contra `SANCTUM_STATEFUL_DOMAINS`) — **no** `$request->getHost()`: el túnel que trae el tráfico público de la API reescribe el Host interno a `backoffice.claesen.local` antes de llegar a Laravel, así que Host es indistinguible entre Filament y la SPA; solo Origin/Referer sobrevive el proxy. No volver a fijar `SESSION_DOMAIN` a un valor concreto en `.env` de producción — debe quedar `null` (el middleware lo sobreescribe en runtime). Si aparece un tercer dominio consumidor, agregarlo a `SANCTUM_STATEFUL_DOMAINS`, no tocar este middleware ni el `.env`.

9. **Todo PDF nuevo debe incluir `@include('core::pdf.letterhead')`** al inicio del `<body>` — membrete corporativo oficial (logo + 3 columnas KANTOOR/MAATSCHAPPELIJKE ZETEL/contacto, ver `Modules/Core/resources/views/pdf/letterhead.blade.php`), no reinventar el encabezado. **Nombre de marca correcto: "Claesen Outdoor Lighting Platform"** (CLA-234, 2026-07-07) — "Claesen Intelligence Hub" es un nombre viejo ya erradicado del código, no reintroducirlo. Detalle completo (datos de la empresa, variantes de logo, y el bug real de `MicrosoftGraphTransport`) en memoria `project_official_branding`. **Gotcha crítico de emails con logo embebido:** `$message->embed(public_path('img/brand-logo-{light,dark}.png'))` es obligatorio (nunca una URL externa — se rompe), pero **no alcanza por sí solo**: `MicrosoftGraphTransport::getPayload()` (`Modules/Mailing/Mail/Transport/`) debe marcar el adjunto embebido con `isInline: true` + `contentId` (ya corregido) o Microsoft Graph lo manda como adjunto suelto y el `<img src="cid:...">` queda roto — cualquier transport nuevo que se agregue debe replicar este mismo tratamiento para adjuntos con `hasContentId()`.

10. **En `app/Providers/Filament/AdminPanelProvider.php`, todo `->label(__(...))`/`->group('...')` de `NavigationGroup`/`NavigationItem` debe ser un closure** (`fn () => __(...)`), nunca un string plano ya evaluado (CLA-235, 2026-07-07). `panel()` corre una sola vez al bootear la app, en el locale por defecto (`APP_LOCALE=nl`) — un `__()` evaluado ahí queda congelado en holandés para siempre, mientras que `Resource::getNavigationGroup()` evalúa `__()` de nuevo en cada request con el locale real del visitante (fijado después por `BrowserLocaleMiddleware`). Como las dos strings no coinciden en ningún locale que no sea el de boot, el `array_search` interno de Filament para ordenar grupos falla en silencio y el orden del sidebar queda determinado por azar (orden de descubrimiento de recursos), y un `NavigationItem::group('string hardcodeado')` sin traducir crea un grupo duplicado en cualquier otro idioma. `NavigationGroup::label()`/`NavigationItem::group()`/`NavigationItem::make()` aceptan `string|Closure` — usar siempre closure.

11. **Antes de crear o modificar cualquier vista Blade/Filament o token de estilo (Tailwind/CSS), leer `DESIGN.md`** (CLA-380, 2026-08-14). Si el cambio toca colores o tipografía, correr `npx @google/design.md lint DESIGN.md` antes de comitear. Regla replicada en `.agents/rules/00-project-startup.md` (leído "Always On" antes de cualquier edición) — no basta con la mención pasiva que tenía antes en la sección "Identidad visual" de este mismo archivo. Si `DESIGN.md` y el código divergen, reportar el conflicto y actualizar `DESIGN.md` para reflejar el cambio real aprobado — no dejarlo desactualizado en silencio. **Gotcha real (CLA-580, 2026-09-22):** las utilidades de `resources/css/app.css` (`.bg-mesh-signature`, etc.) NO están disponibles en ninguna vista Blade compilada bajo el panel Filament — `resources/css/filament/admin/theme.css` (el Vite theme real del panel, vía `->viteTheme(...)`) no importa `app.css`; solo redefine `.glass-signature` localmente. Antes de reutilizar una clase de `DESIGN.md`/`app.css` en una vista de `Modules/**/Filament` o `app/Filament`, verificar en qué archivo CSS está definida esa clase, no asumir por la documentación. **Resuelto en `theme.css` (CLA-385, 2026-09-22):** se agregó `--color-claesen-orange` y `.bg-mesh-signature` (adaptada a los tokens reales de `DESIGN.md` — cyan+naranja, sin el índigo/rosa del `app.css` original) directamente a `theme.css`. **Segundo gotcha encontrado en el mismo ticket:** los `@source` de `theme.css` no cubrían `resources/views/livewire/**` — Tailwind nunca escaneaba ese directorio para este build, así que ninguna variante de opacidad (`claesen-orange/10`, `/20`, etc.) ni `from-claesen-orange` compilaba, aunque las clases base sí (por casualidad, también usadas en un archivo sí cubierto). Cualquier clase Tailwind nueva en una vista Livewire (`resources/views/livewire/**`) fuera del panel Filament debe verificarse igual: confirmar que su `@source` esté cubierto, no asumirlo por estar "dentro de `resources/`".

12. **Nunca copiar el cuerpo de un método de `vendor/` para extenderlo** (CLA-648, 2026-11-04). `Modules\Core\Filament\Pages\Auth\Login::authenticate()` era una copia literal de la versión 5.7.6 de Filament, hecha solo para añadir un rechazo extra dentro de `attemptWhen()`. El upgrade a **Filament 5.10.3** (commit `880d082`, 2026-10-24) cambió el estado cifrado del desafío MFA de un identificador escalar a `['identifier' => …, 'userKey' => …]`: la copia siguió escribiendo el formato viejo, el vendor no pudo leerlo y construyó **un formulario de desafío vacío**, y la propia copia validaba ese formulario vacío y firmaba la sesión **sin pedir ningún código** (bypass completo de MFA, por email y por app). Un upgrade de dependencias no rompe un override pequeño, pero sí rompe en silencio una copia de 80 líneas. Usar el punto de extensión más chico que exista (aquí `isUserAllowedToAccessPanel()`, que el vendor llama **antes** del desafío y dentro de `attemptWhen()`) y delegar el resto en `parent::`. Si de verdad no hay punto de extensión, el override copiado debe llevar un test que falle cuando el vendor cambie: los 35 tests de login/MFA existentes pasaban con el bypass activo porque ninguno enviaba el desafío **sin código o con un código incorrecto** — un test que solo comprueba el camino feliz no protege un gate de seguridad.

13. **`config/cache.php` → `serializable_classes` es una allow-list: si guárdas un objeto en caché, su clase tiene que estar ahí** (CLA-649, 2026-11-04). CLA-519 lo dejó en `false` (ninguna clase) razonando que «las entradas de caché usan payloads escalares o arrays». El MFA por email de Filament 5.10.3 rompió esa premisa: cachea `['hash' => string, 'expiresAt' => Carbon]` y su `verifyCode()` exige `$expiresAt instanceof DateTimeInterface`. Con `false`, el `DatabaseStore` hace `unserialize($value, ['allowed_classes' => false])`, la fecha vuelve como `__PHP_Incomplete_Class` y **todos los códigos, incluso el correcto, se rechazaban**. Ahora la lista permite solo clases de fecha; cualquier otra clase sigue volviendo incompleta a propósito. **Gotcha de testing que dejó el bug invisible:** `phpunit.xml` fija `CACHE_STORE=array` y el store `array` **no serializa**, así que devuelve cualquier objeto intacto — los tests de MFA por email pasaban en verde mientras el login real era imposible. Todo test sobre cómo **vuelve** un valor de la caché debe leer por `Cache::store('database')`, no por el default de la suite (ver `tests/Feature/CacheSerializableClassesTest.php`).

14. **Desde un worktree, los tests se corren con `bin/wt-test`, no con `php artisan test` a secas** (CLA-690, 2026-11-15). Todos los worktrees comparten el MySQL de Sail; con una sola base de test, dos sesiones con `RefreshDatabase` se borran las tablas entre sí (`Table migrations doesn't exist`). `bin/wt-test [opciones]` usa una base propia `testing_<carpeta>_<hash8>_testing` (hash8 = primeros 8 hex del sha256 de la ruta absoluta del checkout, así dos carpetas homónimas o un worktree `main` nunca comparten base; checkout principal → `testing_main_<hash8>_testing`; carpeta cortada a 39; el sufijo `_testing` lo exige `tests/TestCase.php`, CLA-885), la crea si falta y corre en el contenedor como `sail` con `APP_LOCALE=en`. Antes de `git worktree remove`, correr `bin/wt-test --drop-db` (solo ese argumento; con otros sale 2 sin tocar nada; borra también la base de antes de CLA-885). Detalle: `docs/ai/commands-runbook.md` → Tests.

15. **Toda llamada a Gemini pasa por `GeminiService::generateText()` (código de funciones) o `GeminiService::generateContent()` (solo el driver Gemini de `TextGeneration`, CLA-714), y toda llamada a un proveedor de IA, incluidos los drivers de `TextGeneration` (Gemini y Anthropic), registra su consumo con `AiUsageRecorder`** (CLA-702/703, 2026-11-20; fusionado con CLA-714 el 2026-11-29). `TextGenerationManager` no registra nada: lo hace cada driver, para no contar dos veces. El cliente de embeddings de la búsqueda de documentación (`VertexEmbeddingClient`, `AiFeature::DocsEmbedding`, siempre `europe-west1`) es otra ruta medida: registra cada llamada con `AiUsageRecorder`. La UE es un límite duro en el código: cualquier ubicación distinta de `europe-west1` lanza una excepción antes de pedir token o enviar nada, y las peticiones van sin redirecciones (cualquier no-2xx es fallo). Se guarda el caché de vectores por hash y los vectores en el índice; la pregunta y el texto nunca van a logs, mensajes de error ni filas de uso. Antes de activarlo en producción hay que confirmar la retención propia del proveedor. Cambiar modelo o dimensiones en un índice con datos exige índice vacío o el procedimiento de índice de staging (ticket de seguimiento, no construido). No agregar `Http::post` directos a Vertex/Anthropic/OpenAI ni leer `GEMINI_API_URL` con `env()`: el consumo quedaría fuera de `ai_usage_events`. Cada llamada nueva pasa su `AiFeature` (agregar el caso al enum si es una función nueva). Nunca guardar prompts ni respuestas en esa tabla. Un test que ejerce un servicio de IA escribe filas de uso: necesita `RefreshDatabase`.

16. **Gemini solo se llama vía Vertex AI en una región UE — `europe-west1` (St. Ghislain, Bélgica)** (CLA-576, 2026-09-21; endurecido en CLA-732/737 y reconciliado con la puerta única `GeminiService` en CLA-773). Es la razón por la que CLA-442 eligió Vertex (residencia UE contractual, cero retención, no-entrenamiento). **No hay ningún default de endpoint**: `config('services.gemini.url')` vale `env('GEMINI_API_URL')` sin valor por defecto y, si falta o es inseguro, Gemini falla cerrado; ningún call site puede llevar su propio fallback de región — `Modules/Intelligence/tests/Feature/GeminiEuResidencyTest.php` escanea (sin distinguir mayúsculas) los `.php` fuera de `tests/` de `app/`, `config/`, `Modules/` y `routes/` y falla ante cualquier host `*-aiplatform.googleapis.com` que no sea **exactamente `europe-west1`** (`europe-west2` es Londres y `europe-west6` Zúrich, ninguna es UE); también valida con `parse_url` que una URL configurada sea https, sin userinfo ni puerto (ni `:443`), host exacto y ruta `/v1/projects/<p>/locations/europe-west1/` con un único segmento `/locations/`. **Toda llamada a Vertex pasa por `GeminiService` (regla 15) y esta, por `Modules/Intelligence/Services/VertexGeminiHttp`** (única excepción aceptada: `GeminiStructuredClient`, la extracción de `opportunities:evaluate`, va directo por `VertexGeminiHttp` con el mismo endurecimiento; desde CLA-779 registra su consumo en `ai_usage_events` como `opportunity_extraction`, y su paso por la puerta sigue pendiente en CLA-779): `endpoint()` se resuelve y valida **antes** de pedir el token, y `request($token)` nunca sigue redirecciones con el Bearer (más los timeouts de CLA-702). Un esquema no `https`, un host que no sea `*-aiplatform.googleapis.com`, userinfo o puerto se **rechaza sin pedir token ni enviar nada** (`GeminiProviderException`). Un host Google https en la región equivocada **solo registra una advertencia** y la llamada sigue (decisión del usuario). Una respuesta no 2xx (incluida una 3xx) es un fallo. Los logs llevan solo la clase de la excepción o el status, nunca `getMessage()` ni cuerpos. `opportunities:evaluate` se niega a ejecutar con cualquier cosa que no sea `europe-west1`. `VertexGeminiSourceGuardTest` falla si otro archivo lee `services.gemini.url` o cualquier otra clave `services.gemini.*`, salvo una lista cerrada de lecturas exactas (`EXACT_READS`, evaluadas sobre el texto original, con el argumento literal tal cual y el conteo estricto): `GeminiService` solo sus dos lecturas de timeout (`config('services.gemini.timeout', 30)` y `config('services.gemini.connect_timeout', 10)`, ×1 cada una); `AiUsageReportService` y `AiProvidersPage` solo sus lecturas de solo-mostrar, sin default (`config('services.gemini.url')` ×2 y `config('services.gemini.service_account_path')` ×1 en el primero; `config('services.gemini.service_account_path')` ×1 en la segunda). Un default distinto o añadido, una lectura ausente o repetida, una clave concatenada o cualquier otra clave se marca. Al agregar un consumidor de Gemini, usar `GeminiService` y nada más. `GEMINI_API_URL` en el `.env` de cada entorno debe ser `https://europe-west1-aiplatform.googleapis.com/…` (producción incluida: una URL que no sea `*-aiplatform.googleapis.com` detiene TODO Gemini). **Claude por la API directa de Anthropic** (CLA-577, actualizado en CLA-799): se permite para las tareas de texto que se eligen en `/ai-providers` (`AnthropicTextGenerationDriver` vía `TextGenerationManager`; el usuario lo decidió el 2026-12-07: «Actualizar la regla: Anthropic permitido»), con dos condiciones: los prompts salen de la UE, y cada llamada registra su consumo en `ai_usage_events` (regla 15). `ClaudeVisionService` sigue siendo la única otra excepción. Cualquier otro consumidor nuevo de `api.anthropic.com` pasa por `TextGenerationManager`, nunca por una llamada directa.

17. **Los assets publicados de Filament (`public/css/filament/**`, `public/js/filament/**`, `public/fonts/filament/**`) NO se trackean en git** (CLA-630, 2026-09-29), y **nunca** se debe volver a silenciar el paso que los publica en `infrastructure/scripts/deploy.sh`. Los publica `php artisan filament:upgrade`, que corre en `post-autoload-dump` de `composer.json` y en los dos `deploy.sh`: por eso cualquier `composer install` / `dump-autoload` local los reescribía y dejaba ~22 ficheros sucios sin que nadie hubiera editado nada. Trackearlos tenía dos consecuencias medidas: (a) un drift de bundles **minificados** (una sola línea por fichero) no se puede revisar — `gentle_review` falla en preflight con `lens_context_budget_exceeded` y no hay forma de partirlo; y (b) como la proyección de review es el *working tree*, ese drift **tapa el trabajo commiteado**: el candidato deja de ser lo que uno escribió. Están en `.gitignore` desde este ticket. **Si algún día hay que cambiar el comportamiento del paso 7 del deploy, mantener el `test -f` de comprobación**: `UpgradeCommand::handle()` llama a `filament:assets` pero ignora su código de salida, así que `filament:upgrade` puede terminar en `0` sin haber publicado nada — con los assets destrackeados, ese `test` es lo único que separa «publicado» de «silencio».

    **Nota de integración KNX→main:** en `main` esos ficheros siguen trackeados (51 bajo `public/{css,js,fonts}/filament/`) aunque `.gitignore` los ignora; la integración conserva la versión de `main`, así que siguen en el índice. Hasta que se decida destrackearlos en `main` (`git rm -r --cached`), el drift de `composer install` seguirá ensuciándolos y la regla de arriba describe el estado objetivo, no el actual.

---

## Módulos

| Módulo | Descripción | Estado |
|--------|-------------|--------|
| **Cafca** | Modelos ReadOnly del SQL Server ERP (Project, Labor, Invoice, Employee…) | ✅ ~90% |
| **Core** | Auth (Azure OAuth + Laravel), RBAC Spatie, Filament V5 admin panel, user provisioning (USR-001) | ✅ ~98% |
| **Intelligence** | Gemini (Vertex `europe-west1`, `gemini-2.5-flash`), Claude Sonnet 5 (visión FieldOps), Mirror SQL→MySQL, Similarity (Nearest Neighbors), Budget Assistant, registro de consumo de IA (`ai_usage_events`, CLA-703) | ✅ ~90% |
| **Performance** | Project insights, arquetipos de técnicos, Watchdog (€20k), SWOT | ✅ ~85% |
| **Prospects** | Sync federaciones deportivas (RBFA, LBFA, AFT), CRM, campañas email | 🚧 ~75% |
| **Safety** | Checklists seguridad en obra, inspecciones, incidents — **sprint completado** | ✅ ~100% |
| **Mailing** | Plataforma de campañas: templates, eventos, supresión, tracking, compliance, automatización — **Fase 0+1+2 completadas** | ✅ ~98% |
| **Website** | Sitio público, formulario de consulta, galería proyectos — **sprint en curso** | 🚧 ~85% |
| **FieldOps** | Gestión de complejos deportivos, terrenos, estructuras, luminarias y mantenimiento — **CLA-268 Done; CLA-275 inició el mockup PWA de Claesen-Client en repositorio independiente** | 🚧 ~89% |
| **Analytics** | Instrumentación de eventos de producto (`app_events`) para medir adopción/fricción en apps internas (Backoffice, Safety PWA, Claesen-Sport/FieldOps) — **CLA-229: base de ingesta lista, sin integración real en ningún frontend todavía** | 🚧 ~30% |
| **Opportunities** | Descubrimiento de oportunidades de contratación pública: fundación (CLA-410/411), 4 conectores de avisos (TED/TenderNed/NRW/Alemania), enriquecimiento de notices con país/CPV/deadline (CLA-540, país normalizado a alpha-2 en la ingesta desde CLA-583), scoring v1 explicable (CLA-417), review workspace en Filament (CLA-418), digest semanal (CLA-419), UI de reglas comerciales (CLA-415), parser de eForms de TED (CLA-565), 3 conectores de manifiestos de documentos —RIB/cosinex/aumass, CLA-567/568/569—, métricas de calidad (CLA-443), Buyer/Competitor Intelligence (CLA-422/423), UI de cost assessment (CLA-585) y **tres tasks programados** (CLA-605: ingesta TED diaria vía `opportunities:fetch-notices`; CLA-622: ingesta de **adjudicaciones de obra** con ventana rodante de 30 días **paginada** e importación de leads — el resto de los jobs siguen manuales a propósito) + ingesta de **adjudicaciones** de TED para poblar `winner_name` (CLA-606, manual, exige `--since`) + la cadena de **leads de obra** (CLA-610→623: entidad separada de `Prospect` por construcción, promoción humana uno a uno, lista de llamadas bajo *Werf-leads* y pantalla de adjudicaciones **solo lectura**) + **conector BOSA de demo** (CLA-716/727: `--source=bosa --since=YYYYMMDD`, API no oficial de la SPA de publicprocurement.be, secreto leído de `env.config.js` en cada corrida y nunca guardado, origen fijo y sin redirecciones, ≥ 1 s entre llamadas, manual; CLA-727 lo declaró **no apto para producción**, y CLA-773 (S2) lo aprobó **programado en producción para el piloto**, aceptando la zona gris (la programación es T3, pendiente); ganadores desde el eForms del detalle) + `opportunities:evaluate` (CLA-727: único disparador de evaluación, manual, con techo `--limit` y guard de región UE) + **scoring `v2`** (CLA-747: especificidad CPV núcleo/adyacente en el eje técnico, pesos 60/40/0 — el plazo no resta — y `OpportunityRanking` como único orden de las listas) + **erkenning exigida desde BOSA** (CLA-750: tabla `opportunities_notice_accreditations`, mostrada en *Kansen*; la comparación con la erkenning de Claesen espera datos de gerencia y va a levantar una alerta, nunca a descartar) + **página "Belgische markt" para gerencia** (CLA-753: solo lectura y BETA, construida sobre `BelgianMarketSnapshot`, que lee solo de la base; los contratos ganados se reconocen por `ClaesenIdentity::KBO`, y "solo en BOSA" sale de la tabla `opportunities_notice_ted_references`; **no muestra una razón BOSA/TED**, porque desde la base depende de cuánto TED se cargó) — informe para gerencia en `docs/reports/belgica-mercado-publico-2026-11.md` — **decisiones abiertas:** **cerradas por decisión el 2026-09-27 (CLA-616):** CLA-421 y CLA-431, **ambas Canceled** — la cadena CLA-610→615 hace el trabajo de la segunda y la evidencia (CLA-591: solape real TED ↔ negocio **0–6 %**; CLA-607) quitó el de la primera. **Canceladas además el 2026-09-28 (CLA-624):** CLA-427 y CLA-425 — la premisa de la primera está refutada con datos y su vía de reanudación era CLA-421; el objeto de la segunda (extracción de contenido de pliegos) no existe. **Siguen abiertos:** CLA-577 (Claude por API directa), CLA-414 (BOSA, bloqueado en gerencia) y CLA-442 (cumplimiento — el sistema **ya guarda contactos de personas**); **producción:** CLA-736 movió `GEMINI_API_URL` a `europe-west1` (CLA-576 es historia); antes del deploy de CLA-773 hay que **confirmar** el valor exacto, porque sin default una URL ausente o insegura detiene todo Gemini (regla 16) | 🚧 Fase 0 ~89 % / Fase 1 ~69 % |
| **BertelsCafca** | Espejo propio de Electro Bertels (CLA-838): proyectos activos, clientes y empleados desde la base `CAFCA` (conexión `sqlsrv_bertels`, solo lectura, sin cuentas ni bajas automáticas, `CAFCASYSTEM` no se lee) a `bertels_mirror_*`; `bertels:sync-cafca-mirror` diario 04:30; ADR D12 — **código escrito, tests sin ejecutar** | 🚧 CLA-838 |
| **Magazijn** | Recuento de stock del almacén de Electro Bertels (KNX-77): espejo de artículos de CAFCA Bertels (`stock`, `vendor`, `stock_location`, `location`; conexión `sqlsrv_bertels` copiada como `magazijn_cafca`, solo SELECT) en `magazijn_*`, conteos y export Excel por `api/v1/magazijn` (Sanctum + `MagazijnAccess`: cualquier `super_admin` o personal activo de Electro Bertels, KNX-81); `magazijn:sync` cada hora 6–19 h; código de barras en `stock.ref` (EAN-13), `GET /api/v1/magazijn/me` y contrato `docs/api/magazijn-v1-openapi.yaml`; login de la app por Microsoft + cookie de Sanctum solo desde su origen y con acceso al panel `bertels` (KNX-79); pantalla Filament pendiente (KNX-78) | 🚧 KNX-77 |

---

## Patrones arquitectónicos

- **Service Layer** — lógica de negocio en servicios (`GeminiService`, `ComplianceService`, etc.)
- **DTO Pattern** — normalización antes de enviar a IA (`ProjectAiPayload`, `GeminiContextDTO`)
- **ReadOnlyTrait** — bloqueo de mutaciones en modelos legacy
- **Mirror/Sync Pattern** — copia local de SQL Server en MySQL para queries analíticas
- **Semantic Cache** — hash MD5 de payload para evitar llamadas redundantes a Gemini
- **Azure-first provisioning** — `User.hasCompletedPasswordSetup()` = canónico; activación vía código opaco one-time (no bearer en URL); `EnsurePasswordIsSet` bloquea panel y API hasta completar setup

---

## Identidad visual — `DESIGN.md` (CLA-379, 2026-08-14)

`DESIGN.md` en la raíz del repo documenta la paleta real (Claesen Cyan `#00aeef`/Lime `#a5d610`/Magenta `#e6007e`/Amber `#fcd34d` + acento Orange `#f97316` "signature"), tipografía (Outfit para UI digital, sans-serif genérica para PDFs) y componentes clave, siguiendo la especificación abierta [`google-labs-code/design.md`](https://github.com/google-labs-code/design.md) (formato YAML front-matter + Markdown, **no es un MCP** — es un CLI local sin auth: `npx @google/design.md lint DESIGN.md`). Es documentación derivada de `AdminPanelProvider.php`/`tailwind.config.js`/`app.css`, no una fuente nueva de verdad — si esos archivos cambian, `DESIGN.md` debe actualizarse junto con ellos. Lint en verde (0 errores); quedan 3 warnings de contraste WCAG AA documentados en el propio archivo como hallazgo conocido y deliberadamente no corregido (ajustar los colores reales de producción es una decisión aparte, no tomada en este ticket).

**Densidad del sidebar (CLA-643, 2026-11-03):** los dos paneles comparten un `<style id="sidebar-density">` plano (`resources/views/filament/shared/sidebar-density.blade.php`, enganchado a `HEAD_END` en `AdminPanelProvider` **y** `BertelsPanelProvider`) que compacta el sidebar al estilo de Google AI Studio: encabezados de grupo 11px en mayúsculas sin ícono (expandido), filas de ~32px, íconos de 20px, 16px entre grupos. Solo tamaños, nunca colores. Todo cambio de dimensión del sidebar va en esa vista (no en el tema Vite de Claesen ni en el skin de Bertels), para que los dos paneles midan igual. Detalle: `DESIGN.md` → «Sidebar density».

**Selector de empresa (CLA-644):** el indicador de organización del topbar (`Modules/Core/resources/views/filament/organization-indicator.blade.php`, hook `USER_MENU_BEFORE` en ambos paneles) ofrece un desplegable nativo de Filament solo a `super_admin` para cambiar al otro panel. Ya no hay entradas «Switch to…» en la navegación lateral. Se conserva la ruta auditada `core.switch-panel` con el parámetro `from` y carga de página completa, nunca contexto global de sesión; otros roles solo ven la insignia informativa. El panel Bertels sin sitio local usa su nombre configurado como etiqueta, sin inventar una organización ni ocultar la salida hacia Claesen (corrección reportada por el usuario). Detalle: `DESIGN.md` → «Company selector in the topbar».

---

## Sprint User Provisioning — USR-001 / CLA-171 (rama: FieldOps)

> Ticket A (backend) completado: 2026-06-23. Commit: `a2846ea`.
> **Ticket B pendiente:** Safety PWA (`safety_claesen`) debe manejar `?activation_code=xxx&setup_required=true` antes de activar en producción.

### Reglas User Provisioning (no negociables)

- `hasCompletedPasswordSetup()` en `User.php` es el único punto de verdad — no duplicar la lógica
- `employee_id` en `users` es una referencia blanda a MySQL mirror (no FK de DB) — validar existencia en app layer
- Bearer token **nunca** en URL — el código de activación es opaco y solo sirve para el canje por POST
- `EnsurePasswordIsSet` excluye `/auth/setup-password` web, `POST /api/v1/auth/activate`, `POST /api/v1/auth/setup-password` y `POST /api/v1/auth/logout`
- Canje de código: `lockForUpdate()` obligatorio — dos requests concurrentes no pueden emitir dos tokens
- `syncRoles()` debe estar dentro del mismo `DB::transaction()` que `User::create()`

### Backfill en producción

```bash
php artisan core:link-users-to-employees --dry-run   # preview sin escrituras
php artisan core:link-users-to-employees --apply     # solo después de revisar el dry-run
```

---

## Umbrales de negocio

- **WIP Trap:** (Costo Real − Facturado) > €2,500 → ALERTA
- **Watchdog:** threshold €20,000 (`WATCHDOG_IMMEDIATE_THRESHOLD`)
- **Vacío 30 días:** proyectos activos sin factura en >30 días → alerta
- **Safety compliance:** 30 días (`config('safety.compliance_days')`)
- **Report email:** orelvys.cuellar@claesen-verlichting.be (lunes por la mañana)

---

## Sprint Safety — COMPLETADO (rama: `Safety_Inspections`)

> Sprint cerrado el 2026-05-26. Todos los tickets en Done. Último commit: `93dfdd3`.

### Mapa SAF ↔ Linear — Estado final

| SAF | Linear | Título | Commit | Estado |
|-----|--------|--------|--------|--------|
| SAF-001 | CLA-5 | Configuración base config/config.php | 7e9958d | ✅ Done |
| SAF-002 | CLA-6 | InspectionPolicy — Autorización por recurso | 868ff60 | ✅ Done |
| SAF-003 | CLA-7 | Cambio de disco: fotos y PDFs a local privado | 3bf5408 | ✅ Done |
| SAF-004 | CLA-8 | Rutas web admin para servir archivos Filament | 1d36496 | ✅ Done |
| SAF-005 | CLA-9 | GET inspections/{id} — Detalle completo | a9638dc | ✅ Done |
| SAF-006 | CLA-10 | GET inspections/{id}/pdf — Descarga API | b0a7f40 | ✅ Done |
| SAF-007 | CLA-11 | GET answers/{id}/photo — Streaming seguro | cf77805 | ✅ Done |
| SAF-008 | CLA-12 | StoreInspectionRequest — Extracción validación | 4556064 | ✅ Done |
| SAF-009 | CLA-13 | index() — Paginación y filtros | e28ef5f | ✅ Done |
| SAF-010a | CLA-14 | ComplianceService + refactor command | 824c4aa | ✅ Done |
| SAF-010b | CLA-15 | GET /api/v1/safety/compliance | 93dfdd3 | ✅ Done |
| SAF-011 | CLA-16 | Factories + HasFactory en modelos Safety | 0ada386 | ✅ Done |
| SAF-012 | CLA-17 | Feature tests — Auth, Store e Index | cffee75 | ✅ Done |
| SAF-013 | CLA-18 | Feature tests — Show, PDF y Photo | a9638dc/b0a7f40/cf77805 | ✅ Done |
| SAF-014 | CLA-19 | Tests rutas web admin /safety/files/... | 3f07065 | ✅ Done |
| SAF-015 | CLA-50 | Incident type support | c1ed9fa | ✅ Done |
| SAF-016 | CLA-51 | ProjectController SQL Server → mirror fallback | dad5d70 | ✅ Done |

### Reglas Safety (no negociables)

- Disco: `config('safety.disk')` → valor `local`
- Autorización: `Gate::authorize()` por recurso, sin cambiar el padre del controller
- `project_manager` → solo recursos propios (`inspection.user_id === user.id`)
- `super_admin` → todos los recursos
- Tests y factories dentro de `Modules/Safety`

---

## Flujo de trabajo con Claude

Flujo obligatorio por ticket — no saltarse pasos:

1. Crear el issue Linear si hace falta y moverlo a **In Progress** automáticamente.
2. Presentar plan del ticket: alcance, archivos previstos, tests/checks.
3. **Esperar aprobación** antes de editar cualquier archivo.
4. Implementar solo el ticket activo.
5. Ejecutar tests/checks relevantes.
6. Presentar diff/resumen + criterios de aceptación cubiertos.
7. **Esperar GO técnico** del auditor.
8. Crear commit dedicado para ese ticket.
   - Formato: `SAF-XXX / CLA-YY: resumen corto`
   - No mezclar cambios de otros tickets salvo que estén declarados y aprobados.
9. Mostrar hash del commit.
10. Marcar issue Linear como **Done** con hash del commit en el comentario.
11. **No avanzar al siguiente ticket** sin confirmación explícita.

### Regla para cambios colaterales

Si durante un ticket aparecen cambios que pertenecen a otro ticket:
- No se mezclan silenciosamente.
- Documentar el cambio y su ticket de origen.
- Pedir decisión: mover a otro commit/ticket, incluir como dependencia aprobada, o revertir.

### Actualizar estado en CLAUDE.md

Usar la progresión: ⬜ Todo → 🚧 In Progress → ✅ Done

### Cómo reanudar una sesión nueva

```
"Continuamos con SAF-00X / CLA-X. Lee CLAUDE.md y docs/safety-sprint-linear-tickets.md."
```

---

## Tests

```bash
# Suite completa
php artisan test

# Solo módulos (añadido en MAI-020)
php artisan test --testsuite=Modules

# Un módulo concreto
php artisan test --testsuite=Modules --filter=Mailing
php artisan test --testsuite=Modules --filter=Safety

# Un archivo concreto
php artisan test Modules/Mailing/tests/Feature/CampaignWorkflowTest.php
```

`phpunit.xml` tiene suites `Unit`, `Feature` (raíz) y `Modules` (todos los `*Test.php` bajo `Modules/`).

---

## Estructura de módulo Safety

```
Modules/Safety/
├── config/config.php
├── Http/
│   ├── Controllers/
│   └── Requests/
├── Models/
├── Policies/          ← se crea en SAF-002
├── Services/          ← se crea en SAF-010a
├── Database/
│   ├── Factories/     ← se crea en SAF-011
│   └── Migrations/
├── Jobs/
├── Filament/Resources/
└── Tests/Feature/     ← se crean en SAF-012/013/014
```

---

## Sprint Analytics — CLA-229 (rama: `codex/instrumentacion-apps-internas`)

> Base de instrumentación de eventos de producto para medir adopción/fricción en Backoffice, Safety PWA y Claesen-Sport/FieldOps. Endpoint de ingesta y modelo de datos listos; Backoffice ya emite `resource_created`/`resource_updated` automáticamente (CLA-231); ningún frontend externo (Safety PWA/Claesen-Sport, repos separados) emite eventos todavía.

### Reglas Analytics (no negociables)

- **Un solo catálogo de eventos: `Modules\Analytics\Enums\EventName`.** Ninguna app/módulo inventa un `event_name` fuera de este enum — `StoreAppEventRequest` lo rechaza con `Rule::enum`. Agregar un evento nuevo es un PR que agrega un `case` acá, nunca un string suelto en el payload del frontend. Mismo criterio para `AppSource` (catálogo de apps consumidoras).
- **`event_name`/`app` son `string` en la tabla `app_events`, no `ENUM` de MySQL a propósito** — la validación vive en PHP para que agregar un evento nunca sea un `ALTER TABLE`. No "mejorar" esto a un `ENUM` de base de datos.
- **Nombres de evento sin prefijo de app** (`inspection_started`, no `safety.inspection_started`) — la columna `app` ya namespacea el origen. No reintroducir prefijos dot-notation en el catálogo.
- **`POST /api/v1/events` es intencionalmente público (sin `auth:sanctum`)** — soporta eventos anónimos/pre-sesión (ej. login fallido). `$request->user()` se resuelve solo si el middleware global `statefulApi()` ya autenticó la request (cookie de sesión o bearer token); si no, el evento se guarda con `user_id=null`, que es una señal válida, no un error. **Por esto mismo la ruta lleva `throttle:120,1`** — sin Sanctum de por medio, `config/cors.php` no protege nada contra un POST directo no-browser. No quitar el throttle sin poner otra mitigación equivalente.
- **`properties` (JSON libre) tiene un cap de 5KB** en `StoreAppEventRequest` — sin este límite, el endpoint es un sumidero de storage sin fondo. No subir el límite sin una razón concreta de negocio.
- **`app_events` es append-only** (`AppEvent::UPDATED_AT = null`) — no editar eventos ya registrados, mismo principio que `mailing_message_events`.
- **`user_id` usa `nullOnDelete`** (no `cascadeOnDelete`) — borrar un usuario de Core no debe borrar el historial analítico. **`employee_id` es referencia blanda sin FK**, mismo patrón que `Safety::incident_worker_id`/`FieldOps::FoMaintenanceRecord.employee_id`.
- **Limitación conocida y aceptada:** `session_ended` depende de que el frontend lo dispare (logout/`beforeunload`) — cierres bruscos (pestaña cerrada, PWA matada en background en campo) nunca lo emiten. Cualquier KPI de duración de sesión debe tolerar sesiones sin cierre formal; no es un bug a "arreglar" en el backend.
- **`resource_created`/`resource_updated` de Backoffice se enganchan vía `Modules\Analytics\Observers\TrackableModelObserver`, attachado a *todos* los modelos de *todos* los recursos Filament en `AnalyticsServiceProvider::boot()`** (`Filament::getPanels()` → `getResources()` → `getModel()::observe(...)`) — no vía `Filament::serving()`, que solo dispara en requests HTTP reales ruteadas por el panel y por eso es inútil en tests/consola (CLA-231, encontrado empíricamente: el registro vía `serving()` nunca corría en `Livewire::test()`). El filtro real de "esto pasó en el panel, no en un sync command" vive **dentro del Observer**, no en el registro: `Filament::getCurrentPanel() !== null` (poblado por el middleware `SetUpPanel`, exclusivo de requests ruteadas por un panel). **No agregar opt-out por módulo/modelo** — el mecanismo ya es genérico y correcto sin lista de exclusión; si un modelo no debe trackearse, es porque no debería ser un recurso Filament en primer lugar.
- **`report_exported` sigue sin implementar a propósito** — no hay un choke point genérico (cada módulo exporta PDFs distinto: Safety, Performance, Website), forzar una abstracción común sería sobre-ingeniería. Instrumentar caso por caso si se decide priorizarlo.

### Estado

Implementado (CLA-229): migración `app_events`, modelo `AppEvent`, `EventTracker` (servicio de registro centralizado), `RecordAppEventJob` (cola), endpoint de ingesta, catálogo completo de eventos (7 transversales operativos + 12 reservados por app), 9 feature tests.

Implementado (CLA-231): `TrackableModelObserver` engancha `resource_created`/`resource_updated` en los ~30 recursos Filament existentes sin tocar ninguno de esos archivos. 3 feature tests adicionales (`BackofficeResourceEventTest`, vía `Livewire::test` real sobre `Permission`), 12/12 en verde en el módulo.

Pendiente (sin ticket abierto todavía): integración real en Safety PWA (`/home/totti/Claesen-Safety`, confirmado) y Claesen-Sport/FieldOps (`/home/totti/Claesen-Sport`) — repos separados, llamada HTTP al endpoint desde cada frontend; `report_exported` (ver regla arriba); dashboards de adopción/fricción (Fase futura, requiere semanas de datos reales, mismo criterio que se aplicó en Mailing Fase 3).

---

## Programa multiempresa Electro Bertels — F0–F4 + P1–P6 hechos, P7 pendiente (rama de trabajo: `electrobertels/site-content-api`, cortada de `origin/electrobertels/org-indicator`)

> Diseño y reglas de secuencia: `docs/ai/adr-multi-organization.md` (leer antes de tocar organización, sitio, contexto o enforcement). Detalle por ticket: `docs/ai/multiorg-decisions-log.md`.
> **Rama (corregido 2026-09-27):** el trabajo multiempresa continúa en `electrobertels/site-content-api`, cortada de `origin/electrobertels/org-indicator` (que contiene CLA-598/599/600). La rama local `electrobertels/trunk` está **obsoleta**: solo-local, sin upstream, 0 commits propios, 29 commits por detrás de `origin/electrobertels/trunk-merge-main` — no cortar trabajo nuevo de ahí. Las dos ramas publicadas (`trunk-merge-main`, `org-indicator`) están **5 commits por detrás de `origin/main`** (faltan CLA-578 y CLA-594) — reconciliar antes del PR.

- Una app Laravel, una BD, **un panel Filament por organización** (`admin` = Claesen, `bertels`). `users.organization_id` define la pertenencia; `site_id` es la fuente de verdad del dominio compartido de Website.
- Secuencia no negociable: estructura → contexto → autorización → enforcement. El enforcement se gobierna con `ORGANIZATIONS_ENFORCE` (`config('organizations.enforce')`); rollback = `false` + `infrastructure/scripts/reload-config.sh`.
- `OrganizationContext` es un binding `scoped`, nunca `singleton`. `Gate::before` aplica primero la frontera de organización y luego el privilegio de `super_admin`.
- Regla de hierro (D10): no debe existir ningún usuario real de Bertels hasta que P5 esté verificada; el alta de Electro Bertels ocurre al final de P7. MFA (D8) es gate previo al primer login real de Bertels. Desde CLA-684, toda sesión de panel con email + contraseña exige MFA configurado sea cual sea el rol; solo las sesiones de Microsoft (`AuthenticatedVia`) quedan exentas.
- De Mailing solo se comparte el transporte transaccional (D11), nunca la plataforma de campañas. El tenant de Microsoft 365 es compartido: el From se resuelve desde configuración del sitio, nunca de entrada de usuario.
- **Pendiente (P7):** `NOT NULL`, flag activo en producción, alta de Bertels y decisión de MFA; bloqueado por staging (CLA-530/531/525).
- **Integrado (2026-09-28):** las tres líneas del programa están en `electrobertels/trunk` — `org-indicator` (CLA-598/599/600), `knx-api` (CLA-602/604/609) y `login-per-company` (CLA-603) — con la suite completa verde en cada paso (2099 passed / 0 failed al cierre) y empujado a `origin`. `site-content-api` queda **fuera a propósito** (trabajo en vuelo de CLA-481/484/611). Defectos destapados y detalle: `handoff.md`.
- **Reconciliado con `main` (2026-09-29):** `main` no tenía solo CLA-601 — había recibido dos PRs con CLA-578 (reporting/scheduling de FieldOps) y CLA-594 (conteos por complejo) que ninguna línea del programa tenía. Mergeados en `electrobertels/trunk` (`0ba65c1`), con los 4 conflictos del área de login resueltos a favor del diseño por-empresa. Suite completa: **2117 passed / 3 skipped / 0 failed**. Detalle en `handoff.md`.
- **Integrada la línea de contenido web en `trunk` (2026-10-01):** `site-content-api` (media slots, legales, glosario, estados de traducción) + el gate de publicación (manifiesto, seeder, pantalla de aprobación, acceso a paneles). Un defecto que solo aparecía al juntar las dos líneas: la entrada a la app KNX de oficina colgaba de `canAccessPanel('bertels')`, que ahora también admite al cliente — se cerró con `User::canOpenKnxOffice()`. Suite completa: **2181 passed / 3 skipped / 0 failed**.

### KNX — aparatos del plano (KNX-68/KNX-73)

- El `PUT projects/{code}/plans/{documentId}/devices` nunca borra un aparato: uno que no es de obra y que el cuerpo omite pasa a `rejected` (oculto y recuperable) con la regla de marcas de un reenvío `rejected` (conserva `rejected_in_field`, pierde `restored_in_field`); los `field` omitidos se conservan. Los reenviados se actualizan en su sitio por `provisionalId` (conservan el `id`); reenviar el de uno rechazado lo revive. Revisión de página / `409` / `422` sin cambios.

---

## Sprint FieldOps — EN CURSO (rama de trabajo: `fieldops-backend-fixes`)

Gestión de complejos deportivos, terrenos, estructuras, luminarias y mantenimiento; identificación visual por IA (Claude Vision/OpenAI); auditoría de seguridad CLA-496/497; mockup PWA de Claesen-Client (CLA-268/275, repositorio independiente).

**Estado:** 🚧 ~89% — CLA-268 Done; CLA-497 implementado, pendiente de GO técnico para commit. Rama de trabajo: `fieldops-backend-fixes` (fuente de verdad para FieldOps — ver CLA-295), menú "(Demo)".

### Estado

`fo_admin` (Slices C.1→C.6a) ya está mezclado en `main` y `origin/main`. El menú "Field Operations" en Filament ya **no** lleva la etiqueta "(Demo)" (`lang/en,nl/navigation.php`, clave `navigation.groups.field_operations`, CLA-541, 2026-09-15) — el módulo tiene consumidores reales en producción (Claesen-Client, portal PWA de mantenimiento; CLA-275/276) y la batería de seguridad CLA-496/497/498 está Done.

### Reglas FieldOps (no negociables)

**Roadmap maestro:** `docs/ai/fieldops-maintenance-roadmap.md`. Claesen-Client es la Fase 4 de este programa y nunca debe planificarse como iniciativa independiente.

- Tablas con prefijo `fo_`. `created_by_user_id` siempre `nullOnDelete` (no `cascadeOnDelete`) — borrar un usuario de Core no debe borrar datos operacionales.
- Traducciones: `spatie/laravel-translatable` (columnas json) + `HasAiTranslations` propio (`Modules/Intelligence`) para autotraducir con Gemini. Locales canónicos: **`nl, en, fr, de`** — no usar `es` (bug corregido en FO-008).
- `LuminaireGroup` está intencionalmente denormalizado como `group_name` string en `fo_luminaire_subgroups` — no crear una tabla catálogo separada sin discutirlo primero (decisión de Slice C).
- `ComplexZoomLevel` (zoom por usuario) está intencionalmente colapsado a un único campo `zoom` en `Complex` — no revertir a zoom por usuario sin justificación de negocio.
- `Access`/`Safety` de estructura están denormalizados como columnas planas en `fo_structures` (`access_type_id`, `access_active`, `safety_type_id`, `safety_certified`) en vez de tablas de instancia separadas — mismo precedente que `LuminaireGroup` (relación 1:1 por estructura, nunca reutilizada). Catálogos `AccessType`/`SafetyType` sí son tablas propias (`super_admin` only).
- `ElectricalBoard` (`fo_electrical_boards`) SÍ usa 3 tablas pivot reales (`fo_complex_electrical_board`, `fo_electrical_board_terrain`, `fo_electrical_board_structure`, todas con FK `cascadeOnDelete`) porque un cuadro eléctrico puede compartirse entre múltiples complejos/terrenos/estructuras — no es 1:1 como Access/Safety, así que aquí sí aplica tabla de instancia (pivot) en vez de denormalizar.
- Adjuntos (fotos/PDFs) de `Complex`/`Terrain`/`Structure`/`ElectricalBoard` usan `spatie/laravel-medialibrary` con **disco privado `local`** (mismo `storage_path('app/private')` que `Modules/Safety`, no el disco `public` por defecto de la librería). Colecciones `photos`/`documents` vía trait compartido `HasFieldOpsMedia` — al añadir el trait a un modelo nuevo, resolver el conflicto de métodos con `InteractsWithMedia` usando `insteadof` (ver cualquiera de los 4 modelos existentes como ejemplo). Servir/subir siempre vía `FieldOpsMediaController` (genérico, no crear controllers de media por entidad).
- **El dominio de Mantenimiento de luminarias (`TypeMaintenance`/`MaintenanceServicesHistory`) SÍ está en uso real en producción** (confirmado directamente por el usuario, 2026-07-04) — no era código muerto del sistema anterior. FO-009 creó el historial polimórfico; CLA-267 agregó después la planificación y las órdenes de trabajo sin reutilizar el CRUD genérico del satélite.
- **La posición física de una luminaria es estable y no pertenece al equipo reemplazable** (CLA-265, 2026-07-21): `fo_luminaire_positions` es la fuente canónica de frame/slot/X/Y/escala/versión; cada fila de `fo_luminaires` es una instalación. Un reemplazo siempre crea una nueva luminaria, retira la anterior y registra mantenimiento dentro de una sola transacción, manteniendo el mismo `luminaire_position_id`. Nunca implementar un reemplazo sobrescribiendo tipo/serial sobre la fila anterior ni recalculando las coordenadas.
- **Plan, orden y registro son entidades distintas** (CLA-267, 2026-07-22): `FoMaintenancePlan` define recurrencia, `FoMaintenanceWorkOrder` coordina planificación/asignación/ejecución/validación y `FoMaintenanceRecord` conserva el trabajo ya validado. La app de terreno inicia y envía la ejecución; la validación, la devolución y la planificación se hacen desde el backoffice o, el project manager dentro de sus clientes, por el API (D5, CLA-866; no tiene panel Filament). Un cierre excepcional desde backoffice exige `override_reason` y lo replica en el registro histórico. Equipo, cliente y `luminaire_position_id` se derivan del contexto FieldOps y no son editables desde la orden. El histórico es **solo lectura** tanto en API como en Filament; no volver a registrar rutas o acciones CRUD directas. La sustitución atómica mediante `LuminaireReplacementService` es la única excepción interna.
- **El aislamiento de clientes es fail-closed** (CLA-266, 2026-07-22): una cuenta externa siempre lleva rol `client` y obtiene visibilidad únicamente mediante `fo_client_user` activo con `can_view=true`. Toda consulta y acceso directo a cliente, complejo, terreno, estructura, frame, luminaria, cuadro, media e histórico debe resolverse con `FieldOpsTenantService`; un activo sin cliente o conectado a varios clientes no es visible. Las cuentas cliente son read-only y no acceden a órdenes internas. No confiar en un `client_id` enviado por el frontend.
- **`FoClient` y la creación de `Complex` pertenecen al bridge CAFCA**: sus escrituras manuales están retiradas de API y Filament. El vínculo `Complex.client_id` sigue siendo inmutable. Una orden de mantenimiento solo puede crearse cuando el equipo resuelve exactamente un cliente.
- **Asignación y lifecycle son auditables** (CLA-271, 2026-07-22): solo se asigna a empleados CAFCA con `User` activo; `assigned_by_user_id`/`assigned_at` identifican la asignación vigente. Toda transición se ejecuta en `MaintenanceWorkOrderService` y añade un `FoMaintenanceWorkOrderEvent` append-only. Una devolución requiere motivo y vuelve `awaiting_validation → in_progress`. Las notificaciones FieldOps database/mail van en cola after-commit, respetan preferencias por canal y nunca mezclan módulos en sus endpoints.
- **Las solicitudes de cliente son un dominio propio** (CLA-268, commit `d0436df`, 2026-07-22): `FoMaintenanceRequest` conserva snapshot de instalación/posición, conversación pública append-only, notas internas separadas, adjuntos privados, cuadros eléctricos, intake IA no autoritativo, confirmación y reapertura. La conversión puede generar sucesivas órdenes conservando la historia; el cliente nunca recibe notas internas ni accede al workflow de órdenes. Invitaciones de contactos usan código opaco one-time almacenado como hash y capacidades `can_view`/`can_report`/`can_manage_contacts`.

### Gaps abiertos (tickets Linear, equipo Claesen)

| Ticket | Título | Estado |
|--------|--------|--------|
| FO-008 / CLA-206 | Fix locale es→de en validación FieldOps | ✅ Done (`6a831e9`) |
| FO-004 / CLA-207 | Slice E — Access/Safety de fijación de estructura | ✅ Done (`4f6d1c5`) |
| FO-003 / CLA-209 | Slice D — Electrical Board (dominio completo) | ✅ Done (`603baf7`) |
| FO-005 / CLA-210 | Slice F — Adjuntos de archivos/planos (Media Library) | ✅ Done (`f80e0cb`) |
| FO-007 / CLA-212 | Spike — evaluar alcance del dominio de Mantenimiento | ✅ Done — **está vivo en producción**, no se cierra como N/A |
| FO-009 / CLA-213 | Slice G — Dominio de Mantenimiento de luminarias (implementación real) | ✅ Done — `FoMaintenanceType` (catálogo) + `FoMaintenanceRecord` polimórfico (Luminaire\|ElectricalBoard; desde CLA-866 también Structure\|Terrain) + subdominio cliente-reportado. Excluido a propósito: `ScheduledMaintenanceService`/`Task` (sin evidencia de uso real, ver detalle abajo) |
| FO-012 / CLA-226 | Bridge `MirrorRelation` → `FoClient`, deshabilitar creación manual | ✅ Done |
| FO-013 / CLA-227 | Bridge `MirrorRelationDelivery` → `Complex` + geocoding, deshabilitar creación manual | ✅ Done |
| CLA-265 | Posición física estable + reemplazo atómico de luminarias | ✅ Done |
| CLA-266 | Ownership de cliente y autorización tenant-aware | ✅ Done — aislamiento tenant y hardening OAuth aprobados |
| CLA-267 | Planes de mantenimiento y órdenes de trabajo | ✅ Done — hardening del histórico y cutover de Claesen-Sport aprobados tras auditoría (`d7606bc` en la app de terreno) |
| CLA-268 | Solicitudes de incidencia del cliente y respuesta backoffice | ✅ Done — `d0436df` (aplicación), `545b42e` (memoria), cierre Linear registrado |
| CLA-275 | Fase 4 — Claesen-Client: portal PWA de mantenimiento | 🚧 En progreso — mockup interactivo en `/home/totti/Claesen-Client`, commit `9f2414b`; API real bloqueada hasta aprobación visual |
| CLA-276 | Fase 5 — Validación integral y producción de Claesen-Client | ✅ Done — todo el código del checklist implementado y verificado: E2E de `luminaire_id` (`3680602`), refactor de Claesen-Client en componentes testeables + 52 tests (`79b11f7`/`c60e06b`), cancelación de solicitudes (`cb33822`/`3e9893e`), WCAG 2.2 AA (`5fde0c0`), artefactos + runbook de infraestructura de producción (`03660ae`, sin ejecutar — requiere SSH/DNS real), alertas operacionales + widget de métricas de ciclo de vida (`26110b5`). Cerrado en Linear por decisión explícita del usuario; aplicar el runbook en servidores reales y decidir el pipeline de CI/CD de Claesen-Client quedan como trabajo futuro fuera de este ticket |
| CLA-277 | Pines de marcador para Structure Types (portado de CLA-269/270) | ✅ Done (`bd747ba`) — `StructurePinCatalog`, selector visual en Catalogs, marcador real en mapa de `StructureResource` |
| CLA-278 | Create Luminaire: buscador/filtro de tipo, UX progresiva y media (fotos/videos/documentos) | ✅ Done — ver detalle abajo |
| CLA-386 | Identificación visual de luminarias en frame — MVP de backend con Claude Sonnet 5 | ✅ Done — ver detalle abajo |
| CLA-388 | Conectar identificación visual (foto + confirmación) + tab Media en el frontend real | ✅ Done — ver detalle abajo. Construido primero por error en `/home/totti/Claesen-Sport` (repo local viejo, sin remoto) — rehecho en `/home/totti/Claesen-Sport-updateing` (repo real, remoto `service.claesen-verlichting.git`) tras detectar el error a mitad de sesión |
| CLA-389 | Identificación visual contra el catálogo completo de marcas (Philips/Signify, Schréder, Thorn, Musco), no solo los 10 tipos internos | ✅ Done — ver detalle abajo. Guía de usuario: `docs/luminaire-vision-identification-user-guide.md` |
| CLA-390 | Identificación visual de tipo de frame al crear uno nuevo (Fase 1 de 3: match contra catálogo) | ✅ Done — ver detalle abajo. Fases 2 (multi-luminaria) y 3 (generación de imagen) fuera de alcance, sin ticket todavía |
| CLA-391 | Detección multi-luminaria + posicionamiento aproximado por foto (CLA-390 Fase 2 de 3) | ✅ Done — ver detalle abajo. Fase 3 (generación de imagen) sigue sin ticket, necesita prueba de concepto propia |
| CLA-405 | Ruta faltante `GET /fieldops/maintenance-work-orders/history` (404 en Reports) | ✅ Done — ver detalle abajo |
| CLA-406 | Auditar/normalizar el pipeline de deploy de `service.claesen-verlichting.be` + redeploy del commit actual | ✅ Done — ver detalle abajo |
| CLA-407 | Migrar autenticación de Gemini de API key a Service Account (Vertex AI) | ✅ Done — ver detalle abajo |
| CLA-408 | Fix UX de recurrencia en Schedule Maintenance: interval con default engañoso | ✅ Done — ver detalle abajo |
| CLA-409 | Generación de imagen de tipo de frame en estilo catálogo cuando no hay match (CLA-390 Fase 3 de 3) | ✅ Done — ver detalle abajo |
| CLA-439 | Programar sync de FoClient/Complex (FO-012/FO-013) encadenado tras el mirror nocturno | ✅ Done — ver detalle abajo |
| CLA-440 | Migrar generación de imagen de frame type (CLA-409) de Gemini a OpenAI `gpt-image-2` | ✅ Done — ver detalle abajo |
| CLA-444 | Fix imagen rota tras guardar (URL absoluta) + prompt agregaba herrajes inexistentes (QA real post-CLA-440) | ✅ Done — ver detalle abajo |
| CLA-445 | Fix residuo `gpt-5.4-mini` en el fallback PHP de `OpenAiImageGenerationService` (config/.env.example ya decían nano) | ✅ Done — ver detalle abajo |
| CLA-448 | Repo hygiene: destrackear 5 archivos ya trackeados bajo `tmp/` desde antes de la regla `/tmp` de `.gitignore` | 🚧 In Progress — ver detalle abajo |
| CLA-496 | FieldOps: matriz de autorización create/update/delete por rol (auditoría de seguridad FieldOps, primer ticket de una batería de 16) | ✅ Done — comiteado en dos tandas (`b81e8a3` matriz original + `f437492` backfill de baseline tras un gap de producción encontrado el mismo día), ambas en `origin/main` y verificadas en producción real. Ver detalle abajo |
| CLA-497 | FieldOps: tenant-scope en 3 endpoints globales de mantenimiento (segundo ticket de la batería de 16) | ✅ Done (`ba149cc`) — comiteado, en `origin/main` y en producción, cerrado en Linear con waiver del smoke productivo. Ver detalle abajo |
| CLA-498 | FieldOps: fix BOLA en upload de media (`FieldOpsMediaController::store()`, tercer ticket de la batería de 16) | ✅ Done (`a6eec05`) — testeado (gate serial 200/654 en verde), verificado con QA real en dev, comiteado y cerrado en Linear (2026-09-15). Pendiente de push a `origin/main` y deploy junto con el resto de la rama `audit/prospects-module`. Ver detalle abajo |
| CLA-578 | FieldOps: Reporting & scheduling API (F6a del rediseño UI/UX) — filtros + paginación en `/maintenance-work-orders/history`, rango de fechas en `/assigned`, `/stats`, `/export` (CSV) e índice `GET /luminaires` tenant-scoped | 🚧 In Progress — rama `cla-578-fieldops-reporting-api`, 13 tests nuevos en verde, pendiente GO técnico. Sub-issue CLA-579 (checklist de werkorder) sin empezar |
| CLA-581 | FO-006: cutover ejecución de work orders Sport → Core (offline explícitamente fuera de alcance) | ✅ Done — `technician` gana acceso al panel Filament, acotado a `Modules/FieldOps/Filament/Pages/MyWorkOrders` (lista/iniciar/completar work orders asignadas vía `MaintenanceWorkOrderService::start()`/`::submit()` ya existentes). 7 resources de otros módulos (Performance, Employee, Safety×2, Mailing×2, Prospects) que no tenían `canAccess()`/Policy propios recibieron guard explícito contra `technician` — ver regla #5. 1230 tests en verde (FieldOps 582, Core 125, Performance+Employee+Safety+Mailing+Prospects 523), 0 regresiones. Offline/cámara nativa quedan fuera — ver fila FO-006 arriba |
| FO-006 | Slice C.6b — Cutover: frontend Sport → Core | **Reemplazada por CLA-812 D4 (2026-12-11):** LightAtlas sustituirá a Sport tras igualar funciones y pasar un piloto real que compruebe que un corte de señal no pierde ni duplica escrituras del técnico; la app Sport desplegada no tiene ejecución sin conexión (ver `docs/ai/fieldops-decisions-log.md`). Texto original: ✅ Done (CLA-328, cerrado 2026-09-22) — **decisión final: Sport NO se deprecia, se reposiciona.** Exploración técnica encontró que el offline es una pared arquitectónica real (Livewire pausa toda interacción sin señal, Filament no trae infraestructura PWA) — un técnico pierde señal en campo de forma rutinaria, no como excepción, así que deprecar Sport del todo sería un retroceso real, no un detalle. Decisión: Core absorbe la superficie de escritorio (navegación de complejos/terrenos/estructuras/clientes, ya cubierta; flujo de ejecución con señal, CLA-581) y Sport se queda como la app dedicada de ejecución offline en campo (cámara nativa, identificación IA en el momento, ejecución sin señal) — su razón de ser explícita de ahora en más, no un accidente del sistema satélite viejo del que viene el nombre. Sin rebuild, sin migración urgente de lo que ya vive bien en cada lado. Si el cutover necesita mantenimiento *programado* a futuro, abrir ticket nuevo para `ScheduledMaintenanceService` |

**Orden de trabajo acordado:** FO-008 → FO-004 → FO-003 → FO-005 → FO-007 → FO-009 → FO-012 → FO-013 → **FO-006**.


Detalle completo de cada cierre técnico (CLA-266 en adelante, incluidos FO-009/FO-012/FO-013, CLA-278 y su serie de continuaciones, y la batería de auditoría de seguridad CLA-496→498) archivado en `docs/ai/fieldops-decisions-log.md` — no es lectura obligatoria. Consultar solo si una tarea toca puntualmente uno de esos tickets.

---

### Cómo reanudar

```
"Continuamos con FO-XXX. Lee CLAUDE.md y handoff.md."
```

**Historial completo (sesiones, tickets, verificaciones):** `docs/FieldOps/fieldops-sprint-handoff.md`. Roadmap maestro: `docs/ai/fieldops-maintenance-roadmap.md`.

---

## Sprint Website — EN CURSO (rama: `website`)

> Sprint iniciado 2026-05-28. Documento de handoff: `docs/website-sprint-handoff.md`.

### Arquitectura Website

- **Backend:** `Modules/Website` — API REST en `/v1/website/*` (ProjectController + PortfolioService)
- **Frontend:** Astro en repo separado `cubanote816/website-claesen-v1`
- **Imágenes:** `spatie/laravel-medialibrary` → disco `public`, conversiones WebP (thumb, optimized, gallery)
- **Webhook:** `NotifyAstroFrontendJob` → GitHub repository_dispatch `backend_update` → `deploy.yml` rebuild
- **Sync:** `npm run sync:prod` en CI descarga imágenes de la API al directorio `public/v1-media/`
- **Sidebar Claesen (CLA-808):** dentro de «Content & Website» los cuatro grupos del clúster (Publishing, Content, Site settings, Inbox) son ítems de primer nivel —sin ítem «Website»; su portada sólo por URL— y debajo va «Apps» (Safety Hub y «Claesen website» con badge Demo; FIELDOPS y Client ocultos con `->hidden()` desde 2026-12-26; `AdminPanelProvider::navigationItems()`). Las hojas anidadas dibujan punto + icono (override `resources/views/vendor/filament-panels/components/sidebar/item.blade.php`).
- **Sidebar Bertels (KNX-87):** misma estructura anidada que Claesen (`WebsiteCluster` ya no tiene modo plano; filtra por `shouldRegisterNavigation() && canAccess()`), plegable (`->sidebarCollapsibleOnDesktop()`) y **sin iconos en los `NavigationGroup`** para que recogido cada página muestre el suyo. Paleta y medidas en `resources/views/filament/bertels/content-theme.blade.php`; **todo CSS de Bertels con ámbito `body.fi-panel-bertels`** (SPA fusiona `<head>`, el panel Claesen no debe recibir estos estilos). Detalle: `DESIGN.md` → «Bertels sidebar» / «Bertels palette».
- **Tablas del almacén Bertels (MAG-17):** New products, Stock y Archive comparten patrón (`app/Filament/Bertels/Magazijn/Support/`: `BertelsTable::apply()`/`iconAction()`, trait `BertelsTablePage` con miga `Warehouse > página`, orden por defecto activo y pie «Sorted by…», y `TableSort`). Pestañas con `getTabs()` (sustituyen al filtro `status`; tests con `->set('activeTab', …)`), filtros a la vista (`FiltersLayout::AboveContent` + `deferFilters(false)`), sin «Group by», acciones de fila solo icono con la columna fija a la derecha. **Toda columna de datos ordena en los dos sentidos con los vacíos siempre al final, en SQL** (`TableSort::nullsLast/natural/ranked`; nunca ordenar en PHP ni interpolar la dirección). Orden del grupo Warehouse con `navigationSort` distintos: Stock 1, CAFCA sync 2, New products 3, Archive 4. Docs: `DESIGN.md` → «Bertels table pattern», guía de Magazijn (en/nl).
- **CAFCA sync (MAG-18):** `CafcaSyncPage` es una tabla Filament (`BertelsStandaloneTablePage` + `BertelsTablePage`, patrón de MAG-17) sobre las 20 últimas ejecuciones (ids primero: MySQL no admite `LIMIT` dentro de `IN`), con resumen (última sync, productos leídos, próxima), diferencia «+n/−n» contra la ejecución `ok` anterior por fecha, filtro Status y «Syncing…» con icono que gira. **La próxima sincronización es la próxima hora en punto entre 6:00 y 18:00, no 19:00:** `hourly()->between('6:00','19:00')` captura el reloj unos milisegundos después de :00 al registrar el evento y ya pasó el límite 19:00:00.000; un test lo comprueba contra `MagazijnServiceProvider::schedule()`. `products_read`/`products_deactivated` son NOT NULL con 0 por defecto (no hay «vacíos» que ordenar al final). Docs: `DESIGN.md` → «Bertels table pattern», guía de Magazijn (en/nl).
- **Intelligence Hub (CLA-810):** «AI Management» (`Modules/Intelligence/Filament/Navigation/AiManagementNavigation.php`, key `ai-management`) agrupa AI Providers y AI Usage & Costs vía `$navigationParentItem`; cada página conserva su acceso y el padre desaparece si no se ve ninguna. El grupo no lleva ícono (igual que Content & Website), así que sus ítems muestran el suyo.

### Mapa WEB — Estado

| WEB | CLA | Título | Commit | Estado |
|-----|-----|--------|--------|--------|
| WEB-001 | CLA-90 | Fix event_type mismatch (update_portfolio → backend_update) | 132f98c | ✅ Done |
| WEB-002 | CLA-91 | Fix repositorio is_published → published, eliminar filtro published_at | 141c3ab | ✅ Done |
| WEB-003 | CLA-92 | Fix path duplication v1-media/v1-media en GitHub Actions | 7b2b28f (frontend) | ✅ Done |
| WEB-004 | CLA-93 | Fix errores LFTP (sftp:chmod-ignore, \|\| true) | 7b2b28f (frontend) | ✅ Done |
| WEB-005 | CLA-94 | Add .format('webp') a conversiones gallery y thumb | 2868699 | ✅ Done |
| WEB-006 | CLA-95 | Servir URLs WebP en atributos API (optimized key en api_gallery) | 2868699 | ✅ Done |
| WEB-007 | CLA-96 | Backfill: website:regenerate-media command | 90cc01b | ✅ Done |

### Backfill a ejecutar en producción

```bash
php artisan website:regenerate-media
# Opciones:
php artisan website:regenerate-media --collection=gallery
php artisan website:regenerate-media --collection=featured_image
php artisan website:regenerate-media --project=<id>
```

### Cómo reanudar

```
"Continuamos con WEB-XXX / CLA-Y. Lee CLAUDE.md y docs/website-sprint-handoff.md."
```

---

## Sprint Mailing — COMPLETADO Fase 0+1+2 (rama: `feature/mailing`)

> Fase 0+1 cerradas: 2026-05-29 | Fase 2 cerrada: 2026-05-30 | PR: #1 (Fase 0+1) | PR: #2 (Fase 2)
> Documento maestro: `docs/Mailing/mailing-platform-master.md`

### Decisiones arquitectónicas fijadas

- **Transporte:** Microsoft Graph (Fase 1) → ESP externo configurable (Fase futura, MAI-026 bloqueado)
- **DB:** MySQL 8.4 (no PostgreSQL — cross-join con `prospects_prospects`)
- **KPI principal:** clics y CTR, no aperturas (Apple MPP invalida open rate)
- **Audiencias:** `Modules/Prospects` es fuente de verdad. Mailing solo referencia `prospect_id`.
- **Envío inline (CLA-654):** un envío, un `tracking_token` y una fila de `mailing_messages` por dirección (nunca un To con varias direcciones). El job inline trabaja en tramos de `MAILING_RUN_BUDGET_SECONDS` (20 s) y se re-encola con el mismo `dispatch_key`; solo avanza el tramo cuya `run_generation` coincide con la de la campaña. Restricción: `$timeout` del job (85) < redis `retry_after` (90), y el worker de producción corre sin `--timeout`. `MAILING_SEND_DELAY_MS` ≥ 2000 por el límite de Exchange (30 msg/min). Los caminos de campaña existente y A/B todavía no tienen continuación.
- **Remitente de campañas (CLA-656):** las campañas salen de `MAILING_FROM_ADDRESS` (buzón compartido dedicado `sport@`, oculto de la libreta) con Reply-To `MAILING_REPLY_TO`; el resto del correo de la app sigue con `MAIL_FROM_ADDRESS`. Los rebotes vuelven al remitente, por eso `MAILING_NDR_INBOX` cae en él. El parser solo marca leídos los rebotes; lo demás lo mueve sin leer a una carpeta. Nunca apuntar el parser a un buzón humano sin esta garantía.
- **Sync de federaciones (CLA-655):** los sync nunca sobrescriben un dato existente (fill-only) ni escriben `external_id` en prospectos legacy; reconcilian por VAT canónico o nombre. Detalle en `docs/ai/context-map.md`.

### Mapa MAI — Estado

| Fase | Tickets | Estado |
|------|---------|--------|
| **Fase 0** — Consolidación | MAI-001 a MAI-005 | ✅ Done |
| **Fase 1** — MVP Robusto | MAI-006 a MAI-020 | ✅ Done |
| **Fase 2** — Automatización | MAI-016, MAI-021–025, MAI-027–029 | ✅ Done |
| **Fase 2** — MAI-026 | Webhook ESP externo | ⏸ Bloqueado (decisión gerencia) |
| **Fase 3** — Inteligencia | MAI-031 a MAI-036 | ⬜ Backlog |

### Mapa MAI Fase 2 — Estado final

| MAI | Título | Commit | Estado |
|-----|--------|--------|--------|
| MAI-028 | Schema foundation for Phase 2 | c689e38 | ✅ Done |
| MAI-029 | X-Mailing-Token header — correlación NDR exacta | 4326a82 | ✅ Done |
| MAI-016 | NDR bounce parser — inbox dedicado + command periódico | 48a3e45 | ✅ Done |
| MAI-021 | Segmentos dinámicos basados en eventos | ab724bf | ✅ Done |
| MAI-024 | Programación por franja horaria (Europe/Brussels) | 7a30112 | ✅ Done |
| MAI-025 | Página de preferencias de categoría | 7b00685 | ✅ Done |
| MAI-022 | A/B testing de asunto — split + winner automático por CTR | 79270f7 | ✅ Done |
| MAI-023 | Follow-up automático por comportamiento | 5699c75 | ✅ Done |
| MAI-027 | Alertas de entregabilidad — hard bounce > 5%, spam > 0.08% | 3b20265 | ✅ Done |
| MAI-026 | Webhook handler ESP externo | — | ⏸ Bloqueado |

### Arquitectura Mailing (Fase 2 añadida)

- **Transporte:** `MarketingCampaignInterface` → `MicrosoftGraphMailer` (intercambiable)
- **Workflow:** `draft → review → approved → sending → completed|failed|cancelled`
- **Supresión:** `mailing_suppression_list` — permanente para `hard_bounce` y `spam_complaint`
- **Tracking:** pixel apertura + click redirect vía `mailing_tracked_links` + `X-Mailing-Token` para NDR
- **Eventos:** `mailing_message_events` append-only (KPI: clics únicos, CTR, CTOR)
- **Compliance:** `List-Unsubscribe` + `List-Unsubscribe-Post` en todo correo comercial
- **Segmentos:** `SegmentResolverService` — reglas has_event/has_no_event/prospect_field con invariantes de seguridad
- **Scheduling:** `mailing:dispatch-scheduled` — campaña con `scheduled_at`, claim atómico, antiduplicado
- **A/B testing:** split por % configurable, winner por CTR, claim doble (status + ab_test_started_at)
- **Follow-up:** parent completado → child con audiencia filtrada por evento; claim atomic + empty-audience safe
- **Alertas:** `mailing:check-deliverability-alerts` → `mailing_deliverability_alerts` + notificaciones DB

### Migraciones a ejecutar en producción (Fase 2)

```bash
php artisan migrate
# Nuevas tablas/columnas Fase 2:
# mailing_campaigns: audience_type, audience_filters, scheduled_at, timezone
# mailing_campaigns: ab_subject_b, ab_split_percent, ab_winner_*, ab_test_started_at
# mailing_campaigns: followup_campaign_id, followup_trigger, followup_delay_hours, followup_dispatched_at
# mailing_messages: ab_variant
# mailing_contact_preferences (nueva tabla)
# mailing_deliverability_alerts (nueva tabla)
```

### Configuración requerida (.env)

```env
MAILING_NDR_INBOX=bounces@claesen-verlichting.be   # inbox para NDR bounces
MAILING_SEND_DELAY_MS=500                           # throttle entre envíos
MAILING_UNSUBSCRIBE_DOMAIN=claesen-verlichting.be
```

### Cómo reanudar (Fase 3)

```
"Continuamos con MAI-031. Lee CLAUDE.md y docs/Mailing/mailing-platform-master.md."
```

**Hot leads (epic CLA-709, en curso):** ranking de prospectos con mejor engagement que todavía no nos contactaron, para seguimiento de gerencia (= rol `admin`). Plan y specs en `odd/tasks/mailing-hot-leads.md` (T0 auditoría SQL CLA-710 → T1 historial de contacto manual CLA-711 → T2 scoring determinístico → T3 página Hot leads → T4 capa IA con proveedor/modelo por config → T5 resumen y borrador IA). El contacto manual vive en `prospects_contact_logs` (`ContactLog`); solo `super_admin`/`admin` agregan o quitan entradas; el último contacto se calcula con `withMax`, nunca se copia a `Prospect`. La IA no asigna el puntaje: lo calcula `EngagementScoringService` (CLA-712) con reglas y pesos en `config('mailing.engagement')` — descarta eventos de menos de 60 s del envío y user agents de escáner (en la campaña 37 un `Chrome/42.0.2311.135` abría cada mensaje una vez) — y lo guarda en `mailing_engagement_scores`, recalculado a diario por `mailing:score-engagement`. La página **Hot leads** (CLA-713, `super_admin`/`admin`) muestra esos puntajes y oculta a quien tenga un contacto registrado después de su última actividad humana. Su acción **Resumen IA** (CLA-715) genera, a pedido, resumen, siguiente paso y borrador de mail con datos mínimos (sin emails, teléfonos, nombres ni notas); no guarda ni envía nada.

### Reglas Mailing (no negociables)

- Transporte siempre via `MarketingCampaignInterface` — nunca `MicrosoftGraphMailer` directo
- `mailing_message_events` es append-only — no se editan eventos registrados
- `spam_complaint` y `hard_bounce` son permanentes — solo `super_admin` puede levantar
- Sin aprobación (`status !== approved`) el job lanza `DomainException`
- Aperturas no son KPI — siempre usar CTR/CTOR como criterio de éxito
- `List-Unsubscribe` obligatorio en todo correo comercial (exento: transaccional)

### Migraciones a ejecutar en producción

```bash
php artisan migrate
# Tablas afectadas:
# mailing_campaigns (rename + approved_by, approved_at, template_id, status ENUM)
# mailing_messages (rename + tracking_token)
# mailing_suppression_list (nueva)
# mailing_message_events (nueva)
# mailing_tracked_links (nueva)
# email_templates (category, variables, version, parent_id, created_by)
```

### Cómo reanudar (Fase 2)

```
"Continuamos con MAI-02X / CLA-Y. Lee CLAUDE.md y docs/Mailing/mailing-platform-master.md."
```
