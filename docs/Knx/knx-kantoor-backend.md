# Módulo Knx — backend de Kantoor y Veld (Electro Bertels)

> Ticket activo: **CLA-604** (K0). Programa: `Electro Bertels — Web y backoffice multisite`.
> Estado: en implementación, sin push.

## Qué es

El backend que consumen las dos apps KNX de Electro Bertels:

- **Kantoor** (oficina, React) — `/home/totti/knx/electro-bertels-kantoor`
- **Veld** (campo, React) — `/home/totti/knx/electro-bertels-veld`

Los contratos viven en esos repos y **son la fuente de verdad**:

| Documento | Contenido |
|---|---|
| **`docs/Knx/openapi.yaml`** (este repo) | **OpenAPI 3.0.3 de las 52 rutas `api/v1/knx/*`** — contrato de forma generado a mano y verificado por `Modules/Knx/tests/Feature/OpenApiContractTest.php`, que falla si el spec y las rutas reales se separan en cualquier dirección (KNX-4) |
| `electro-bertels-kantoor/docs/BACKEND-API.md` | 32 endpoints, tipos exactos (§3), esquema sugerido (§5), checklist (§8) |
| `electro-bertels-kantoor/docs/BACKEND-API-ZONES.md` | Zonas (contrato cerrado), fichas funcionales y pruebas |
| `electro-bertels-kantoor/docs/openapi.yaml` | OpenAPI 3 |
| `electro-bertels-kantoor/src/api/types.ts` | Tipos reales del front — **manda sobre los `.md` cuando difieren** |

El backend es el **único** que mantiene `docs/Knx/openapi.yaml`: los fronts lo consumen por `git` en
vez de reconstruir la forma desde un mensaje. Es el canal primario de coordinación entre sesiones;
el relay local queda sólo como timbre.

El front ya está terminado y funciona en modo `mock`. Enchufarlo es
`VITE_API_MODE=real` + `VITE_API_BASE_URL=/api/v1/knx`: **no se toca el front**.

## Decisiones de arquitectura

1. **Módulo `Modules/Knx`**, no `FieldOps` (eso son luminarias exteriores de Claesen) ni Website. El dominio es la gestión de instalaciones KNX y lo consumen las dos apps.
2. **Rutas `/api/v1/knx/...`** (el repo versiona así; el front usa base configurable).
3. **Tenant: `organization_id` + `organization:electro-bertels`** (middleware existente, CLA-552). El doc dice `company_id`; el esquema usa `organization_id`. `KnxTenant` es el único sitio donde se resuelve, y **falla en voz alta** si Bertels no existe en vez de caer a Claesen.
4. **Auth Sanctum** sobre la tabla `users`; `/auth/refresh` rota el token (el front solo guarda `access_token`).
5. **Formato de error exacto de §2.5** (`message`, `code`, `errors`).
6. **Nada de `unique(project_id, address)`**: la dirección duplicada **es** el conflicto que oficina resuelve.
7. **Personas propias del dominio** (`knx_employees`), ver abajo.
8. **Estados de conflicto: 8** (`open → in_review → ets_listed → applied → downloaded → verified → closed`, + `rejected`), porque `types.ts` los tiene; §3 del doc quedó con 4 y está desactualizado.

## Personas: `knx_employees`

Toda referencia humana del contrato (`lead`, `registeredBy`, `reportedBy`,
`uploadedBy`, `executor`, `updatedBy`) resuelve a esta tabla, y el string que
espera el contrato se **deriva** (`shortName()`), no se duplica.

- `kind`: `office` (Kantoor) | `field` (Veld).
- `knx_role`: rol **de negocio** (`lead`/`planner`/`technician`/`admin`) = el `Session.role` del contrato.
- `user_id` **nullable y unique**: la cuenta, cuando la hay. Se puede planificar trabajo a alguien que aún no ha entrado nunca.
- Roles de **app** `knx_office` / `knx_field` (Spatie): acceso a Kantoor/Veld. **No** dan acceso a los paneles Filament — estos usuarios no son usuarios de backoffice.

### Alta de usuarios Bertels — **PLANIFICADO, no implementado**

Decisión del usuario (2026-09-26):

> Los usuarios son los que **existen en Cafca** (ERP), pero **desde la app KNX los jefes de proyecto pueden crear usuarios que no tienen relación con Cafca**.

Implicaciones a resolver antes de implementar (no bloquea K0-K10):

1. `knx_employees` necesita un enlace opcional al empleado del ERP (`Modules\Cafca\Models\Employee`) además de la cuenta, para poder responder "esta persona es de Cafca" vs "esta persona la creó un jefe de proyecto".
2. El alta desde Kantoor la hace un `project lead` (`knx_role = lead`), es decir **desde la API**, no desde Filament — hay que decidir permisos (¿solo leads? ¿un lead crea solo gente de sus proyectos?) y el dominio de correo permitido (hoy el de Bertels es `@electrobertels.be`, y el flujo de Claesen exige `@claesen-verlichting.be` + un `Employee` del ERP: eso es justo lo que CLA-599 dejó fuera de alcance).
3. Reconcilia con CLA-599: "crear usuarios de Bertels desde el formulario" sigue fuera de alcance del backoffice; la vía buena es que nazca aquí.

## Slices

| # | Alcance | Estado |
|---|---------|--------|
| **K0** | Módulo, 16 tablas, modelos, personas, envelope de errores, seed del mock | ✅ cerrado |
| **K1** | Sesión: `POST /auth/login\|refresh\|logout`, `GET /me/session` | ✅ cerrado |
| **K2** | Clientes y proyectos: `/clients`, `/clients/{id}`, `/projects`, `/projects/{code}`, `/stats` | ✅ cerrado |
| **K3** | Dossier: `/projects/{code}/devices`, `/projects/{code}/activity` | ✅ cerrado |
| **K4** | Entrada de campo: `/notifications`, `ack`, `ack-all` | ✅ cerrado |
| **K5** | Planificación: `/technicians`, `GET/PUT/DELETE /planning` | ✅ cerrado |
| **K6** | Conflictos: lista/detalle/`PATCH` con histórico y `409 address_in_use` | ✅ cerrado |
| **K7** | Zonas: `GET /zones`, `GET /zones/{id}`, `PATCH /zones/{id}/checks/{key}` con estado derivado | ✅ cerrado |
| **K7b** | `/dashboard` (todos sus agregados ya existen) | ✅ cerrado |
| **K8** | Documentos (URLs firmadas) y `POST /reports` en cola + `/reports/exports` | ✅ cerrado |
| **K9** | Fichas funcionales y pruebas de aceptación | ✅ cerrado |
| **K10** | (Opcional) `GET /events` SSE | ✅ cerrado |
| **V11.a** | **Veld**: cuentas de campo, `GET /field/session`, `GET /field/today` | ✅ cerrado |
| V11.b | Veld: `GET /field/projects/{code}`, `…/plans` (offline) | ✅ cerrado |
| V11.c | Veld: `POST …/devices` (idempotente, `409 address_in_use`) | ✅ cerrado |
| V11.d | Veld: `POST …/issues` (contextualizada, idempotente) | ✅ cerrado |
| V11.e | Veld: `POST …/visits` (3 fases) | ✅ cerrado |
| **KNX-3** | **Oficina**: subida de planos (`POST /documents`), marcadores por revisión, cuadros con módulos/canales/enlaces y listado de empleados | ✅ cerrado |

**El contrato está completo:** los 36 endpoints de `/api/v1/knx` cubren las 32 llamadas que hace el cliente real del front (`src/api/real/index.ts`), incluidos login/refresh/logout y las descargas firmadas, que el front todavía no consume.

## Sesión (K1)

| Método | Ruta | Qué hace |
|---|---|---|
| `POST` | `/api/v1/knx/auth/login` | email + contraseña → `{access_token, expires_in, user}` (throttle 5/min) |
| `POST` | `/api/v1/knx/auth/refresh` | rota el token presentado → `{access_token, expires_in}` (throttle 10/min) |
| `POST` | `/api/v1/knx/auth/logout` | revoca el token presentado, `204` |
| `GET` | `/api/v1/knx/me/session` | el `Session` del contrato; `401` si el token ya no vale |

**Quién puede entrar** (dos condiciones, ambas en `KantoorAuthService::authorize()`):
1. la cuenta está activa y tiene el rol `knx_office` → **acceso a la app**;
2. la cuenta pertenece a **Electro Bertels** y está enlazada a una persona de **oficina** activa → **identidad** (sin esa fila no hay `name`/`initials`/`role` que devolver).

**El tenant se comprueba siempre, sin depender del flag.** `organization:electrobertels` es un no-op mientras `config('organizations.enforce')` esté en `false` (el default en todos los entornos), así que apoyarse solo en él habría dejado entrar a una cuenta de Claesen emparejada con una persona de Bertels. En un módulo mono-tenant no hay motivo para depender de que alguien encienda un flag: la regla vive en el servicio. **Sin excepción para `super_admin`** (el ADR es explícito: incluso el super_admin trabaja dentro de una empresa).

**Desviaciones del §7, las dos a propósito:**
- **No hay refresh token separado.** El front solo guarda el access token, así que `refresh` acepta el `refresh_token` del documento *o* el Bearer y rota el que reciba. Un segundo credencial habría sido maquinaria sin usar.
- **`expires_in` = `config('knx.token_expiry_minutes') * 60`** (60 min por defecto; el documento recomienda 15–60).

Un `401` de `/me/session` es lo que el front usa para saber que debe borrar el token. Toda negativa de login responde **igual** (422 `validation_error` con `errors.email`): no se puede averiguar qué cuentas existen, ni cuál de las dos condiciones falló.

### Cuentas del seed (Kantoor)

| Email | Contraseña | Persona | Rol de negocio |
|---|---|---|---|
| `lien.smet@electrobertels.be` | `Kantoor123!` | Lien Smet | `lead` |
| `pieter.aerts@electrobertels.be` | `Kantoor123!` | Pieter Aerts | `planner` |

Las crea `KnxDemoSeeder` (`KnxDemoSeeder::DEMO_PASSWORD`) junto con la persona de oficina enlazada. Los técnicos se siembran **sin cuenta** a propósito: son trabajo planificado, no logins (Veld les dará cuenta cuando exista).

## Payloads: sin envoltorio

El contrato describe los objetos y arrays **tal cual** (`{id, name, …}`, `[{code, …}]`), nunca dentro de `{data: …}`. Para lograrlo hay dos piezas, y por eso existe `Http/Resources/KnxResource`:

- `$wrap = null` cubre un **recurso suelto** (la respuesta lee el estático de esa clase);
- `KnxResource::list()` cubre una **lista**, porque `ResourceResponse` lee el envoltorio de la clase *colección* — que es de Laravel y dice `data` siempre, aunque el recurso interno lo desactive.

Cualquier recurso nuevo del módulo debe extender `KnxResource`, y cualquier endpoint que devuelva una lista debe usar `::list()`.

## Dossier (K3)

`GET /projects/{code}/devices` devuelve **el plan ETS y lo registrado en obra**, con los de campo primero (orden del contrato) y, dentro de cada grupo, por dirección. Dos banderas derivadas, nunca columnas:

- **`isNew`** — registro de campo que oficina **aún no ha confirmado** (`acknowledged_at IS NULL`).
- **`hasConflict`** — su dirección choca con un conflicto del proyecto todavía en `open`/`in_review`. Las direcciones se cargan **una vez** para toda la lista, no por aparato.

### Notificación ≠ aparato (importante)

La notificación es el **evento** (lo que reportó Veld, con su `acked`), el aparato es el **registro**. Son dos filas enlazadas por `knx_notifications.device_id`, y por eso:

- el dossier muestra el aparato aunque oficina aún no lo haya confirmado (marcado `isNew`), que es lo que el mock hacía;
- la bandeja de `/notifications` sigue mostrando el elemento pendiente.

Un aparato de campo puede referenciar una **sala o un cuadro que oficina no tenía modelado** ("Zaal 2.07", "Verdeelbord E21"): se crean al vuelo como fila. Sin eso, `Device.room` (que el contrato tipa como string) vendría `null`.

### Actividad derivada, no un log aparte

`GET /projects/{code}/activity` se compone de las filas que ya existen:

| `kind` | De dónde sale |
|---|---|
| `conflict_reported` | los conflictos del proyecto |
| `devices_registered` | aparatos de campo **agrupados por persona y día** (una entrada con `count`, no una por aparato: en un proyecto de 60 aparatos el feed sería ilegible) |
| `plan_uploaded` | documentos subidos |
| `photos_uploaded` | **no se emite**: nada modela las fotos como eventos (el proyecto solo lleva un contador). Llega cuando Veld tenga tabla de fotos. |

## Bandeja de campo (K4)

`GET /notifications` · `POST /notifications/{id}/ack` · `POST /notifications/ack-all`.

La regla de dominio vive en `FieldNotificationService` y en un solo sitio:
**confirmar una registración confirma también el aparato que creó.** Eso es lo que
borra el `isNew` del dossier: notificación y aparato son el mismo hecho visto desde
dos lados (el evento y el registro), así que dejar el aparato sin confirmar después
de que oficina haya dicho "visto" mantendría una alerta sobre algo ya triado.

Las dos operaciones son **idempotentes** (confirmar dos veces no es un error: un
front que hace polling cada 5 s lo hará).

`GET /notifications` incluye los ya confirmados con `acked: true`, para que oficina
siga viendo lo que acaba de limpiar tras el siguiente poll. Un cuadro desconocido
llega como `board: null` + `boardName: null` — es el caso que la bandeja existe
para triar, no un error.

## Planificación (K5)

`GET /technicians` · `GET /planning?from&to` · `PUT /planning` · `DELETE /planning`.

- **Solo los `field` son técnicos**: el personal de oficina nunca se planifica, y mandar un id de oficina responde 422 con el error en `technicianId` (un `abort(422)` no lleva errores por campo, así que el front no podría señalarlo).
- **`PUT` es idempotente en (technicianId, date)**: la misma llamada dos veces deja una fila, y con otro proyecto **reemplaza** (es lo que hace un planificador al arrastrar la fila). Lo garantizan `updateOrCreate` **y** el índice único de la tabla, así que dos peticiones concurrentes tampoco crean dos filas.
- **`DELETE` de un día vacío no es error** (204): el estado que pide el llamante ya es el que hay.
- `abort(422, …)` **no** produce `errors` por campo: para fallos que el front debe señalar en un control hay que lanzar `ValidationException`.

⚠️ **§1.6 pendiente de decisión de producto:** el contrato sugiere que `PUT /planning` responda con un *warning* estructurado cuando el proyecto tenga zonas sin preparar. No se implementa aún (definido como decisión abierta) y el aviso de momento es cliente. El endpoint devuelve el `PlanningAssignment` plano que el contrato tipa.

## Conflictos (K6)

`GET /conflicts?status&project&q` · `GET /conflicts/{id}` · `PATCH /conflicts/{id}`.

- Orden del contrato: severidad (`critical` → `info`) y después fecha descendente. `status=active` = `open`+`in_review` (el conjunto de trabajo de oficina, que **no** es un estado almacenado).
- **El histórico es append-only.** Cada cambio de estado escribe una fila en la misma transacción, con la dirección que estaba en juego en ese momento: ese log **es** la lista de corrección ETS, así que no puede ser un efecto secundario que se pueda saltar. Mandar el mismo estado **no** añade línea (el front manda la propuesta junto al estado en su botón "siguiente paso"; eso tampoco ensucia el log).
- **Ninguna máquina de estados**, a propósito: el contrato dice que las transiciones son reversibles y que documentar una es opcional. Inventar una aquí impediría deshacer un clic equivocado; lo que el backend garantiza es que **todo** cambio queda registrado.
- **`409 address_in_use`** (`conflict` + `errors.proposal`) cuando la propuesta **cambia** hacia una dirección ocupada. `takenAddresses` = los aparatos del proyecto + las propuestas de los conflictos que aún la mantienen (liberan al pasar a `closed`/`rejected`), **excluyendo siempre la propuesta del propio conflicto** — si no, nunca podría cambiarla. Un conflicto cuya dirección ya es la de un aparato (el fixture tiene uno) **sí** puede avanzar: solo se valida cuando la dirección cambia de verdad.

### Mal funcionamiento (KNX-56)

`GET /conflicts?lifecycle=` · `PATCH` con `note` · `POST /projects/{code}/issues`.

El Conflictencentrum responde a dos preguntas que ahora comparten fila, separadas por `lifecycle`:

- **`ets`** (por defecto) — el desajuste ETS/obra de arriba: ciclo de 8 estados, libre y reversible, sin máquina.
- **`malfunction`** — la instalación física que no funciona. Ciclo **validado** `open → diagnosing → resolved → verified`, con `rejected` como salida desde cualquier estado vivo (y terminal). Una transición no permitida responde `422` en `errors.status`. El `symptom` describe **qué hace mal** el elemento; en un conflicto ETS ese papel lo ocupa `proposal`. Severidad `warning`: peor que un daño cosmético, sin reclamar un conflicto de dirección que bloquea la puesta en marcha.

El histórico añade `by` y `note` en cada paso. `by` es **texto congelado**, no un FK: es el nombre tal como estaba en ese momento, y el histórico no puede reescribirse si alguien se renombra después. Cada cambio de estado de un `malfunction` crea la nota tipada `malfunction_status_changed` (KNX-54), que va al **resumen**, no al correo inmediato.

`POST /projects/{code}/issues` es la entrada de **oficina** (la llamada del cliente tras la entrega): el mismo hallazgo que el de campo, sin `clientId` (no hay reintento offline que deduplicar) y con el objetivo por ids (`roomId`/`deviceId`/`boardId`/`moduleSlot`/`channel`). Comparte el único `IssueService` con la ruta de campo, así que las dos entradas escriben el mismo conflicto, su línea `reported` y su nota tipada. `kind: malfunction` exige `symptom` y **siempre** avisa al momento.

## Intención por elemento (KNX-55)

`GET|PUT /projects/{code}/intents` · `GET /intents/{id}/versions` · `GET /field/projects/{code}/intents`.

Qué debe hacer un **módulo, un canal o un aparato**: texto libre con autor, fecha e historial. Hasta
ahora solo había fichas funcionales **por zona** (§4.B), que siguen siendo otra cosa: la intención es
la frase que el jefe de proyecto escribe sobre el elemento concreto.

- **El elemento es la clave.** `target` es `module` (`boardId`+`slot`), `channel` (`boardId`+`slot`+
  `channel`) o `device` (`deviceId`); `boardId` es la misma cadena externa que ya usan los cuadros y
  los marcadores. El `PUT` es un upsert, así que el front no arrastra un id entre llamadas.
- **Una sola intención vigente, historial completo.** Cada cambio crea una fila nueva con su
  `version`; la anterior queda en `GET /intents/{id}/versions` (la última primero) y **no se
  reescribe**: es lo que el técnico leyó en obra ese día.
- **Escribir dos veces lo mismo no crea versión ni aviso.** El contrato dice «cada cambio», no «cada
  llamada»: un doble clic no puede llenar el historial de ruido.
- **Cada cambio deja `intent_changed`** (KNX-54), que va al resumen.
- **Vínculos.** `roomId` y `functionId` opcionales, resueltos dentro del proyecto; un id de otro
  proyecto es `422`.
- **El campo lee, no escribe.** `GET /field/projects/{code}/intents` sirve las vigentes para
  cachearlas sin red, y la ficha de habitación (oficina y campo) muestra las de sus elementos. La
  escritura desde obra sigue `pending-decision`: la ruta `/field/projects/{code}/intents/write` **no
  existe** y responde `404`.

## Aparatos KNX del plano en oficina y obra (KNX-68)

`GET|PUT /projects/{code}/plans/{documentId}/devices` · `POST /field/projects/{code}/plans/{documentId}/devices` · `PATCH …/devices/{provisionalId}` · `GET …/plans/{documentId}/model` (`devices[]`).

Antes los aparatos del plano eran sólo lo que proponía el análisis; ahora la oficina corrige y añade, y la obra también (en obra se termina haciendo otra cosa que lo planificado).

- **`source` dice quién lo puso.** `ai` | `template` | `manual` | `field`; las filas viejas se leen `ai` (columna con default). Un `manual`/`field` no sale de un símbolo del PDF: `symbolId` y `bbox` son `null` y `doubts` es opcional. `ai`/`template` siguen exigiéndolos.
- **Borrar es rechazar.** Decisión del dueño: «Rechazar (oculto y recuperable)». No hay borrado duro, así que un error se deshace.
- **La oficina no pisa lo de obra.** Un aparato `field` que el PUT omite se conserva tal cual y su `source` nunca cambia. Quitarlo es rechazarlo, no omitirlo.
- **Omitir = rechazar (KNX-73).** El PUT ya no borra: un aparato que no es de obra y que el cuerpo omite pasa a `rejected` (oculto y recuperable), con la misma regla de marcas que reenviarlo como `rejected` (conserva `rejected_in_field`, pierde `restored_in_field`); una lista vacía rechaza todos los de oficina de la página. Los reenviados se actualizan en su sitio por `provisionalId` (conservan su `id`) y reenviar el `provisionalId` de uno rechazado lo revive con el `status` enviado. La revisión de página, el `409` y el `422` no cambian.
- **Una revisión por página.** `knx_plan_device_sets` guarda `devicesRevision` (cadena opaca, `"0"` sólo en una página nunca escrita; `revision` ya es la etiqueta del documento). Toda escritura de oficina o de obra la sube; un `422` o un `409` no.
- **`baseRevision` evita perder una edición de obra.** Si no coincide, el PUT responde `409 {message, devicesRevision, devices}` y no escribe. Sin `baseRevision` se acepta (compatibilidad con Kantoor ya desplegado).
- **Bloqueo de página.** Oficina y obra toman el mismo `lockForUpdate` sobre la fila de revisión (creada con `insertOrIgnore` por la unique), así que dos escrituras de la misma página se serializan.
- **Los ids de obra se releen bajo el bloqueo.** El controlador leía los `provisionalId` de obra antes del bloqueo; un `POST` de obra que ganaba esa carrera provocaba un `500` por clave duplicada. Ahora se releen tras tomar el bloqueo y sólo la lectura previa queda para validar.
- **Alta desde obra.** `POST` es idempotente por `clientId` (repetirlo devuelve el mismo aparato, `200`, sin subir la revisión; reutilizado en otra página u organización es `422`). Nace `proposed` y el servidor asigna el menor `D<n>` libre de la página.
- **Rechazar y restaurar desde obra.** `PATCH` rechaza cualquier aparato que la obra ve y deja la marca `rejected_in_field`. Restaurar (`proposed`, nunca `confirmed`: confirmar es de la oficina; decisión del dueño «A propuesta») sólo alcanza un aparato con esa marca. Repetir el mismo `status` es `200` sin cambios.
- **Marca «rechazado en obra».** Sin ella no se distinguía lo que rechazó la obra de lo que rechazó la oficina, y la obra habría restaurado decisiones de oficina. El PUT de oficina la conserva en un aparato reenviado que sigue `rejected` y la borra si cambia su estado.
- **Marca «restaurado en obra» (L32).** Restaurar deja el aparato `proposed`, y el modelo de campo no trae propuestas de oficina: un aparato de oficina restaurado desaparecía de Veld. Decisión del dueño: el modelo de campo lo incluye. Restaurar pone `restored_in_field` (rechazar la borra); el PUT de oficina la conserva mientras el aparato siga `proposed` y la borra cuando la oficina lo confirma o lo rechaza.
- **El modelo de campo trae `devices[]`.** Decisión del dueño («Sí, los de obra»): los `confirmed`, las propuestas de origen obra y los rechazados en obra, para poder restaurarlos; desde L32 también los restaurados en obra (`proposed`) hasta que la oficina decida. Las propuestas de oficina que la obra no tocó y lo rechazado por la oficina no viajan (tocarlos desde obra es `404`). Orden numérico por `provisionalId`; `devicesRevision` se lee antes que los aparatos.

## Zonas (K7)

`GET /zones?project=` · `GET /zones/{id}` · `PATCH /zones/{id}/checks/{key}`.

El contrato está **cerrado** (`BACKEND-API-ZONES.md` §1) y la derivación vive en el modelo, así que este slice solo expone:

- `status`, `blockingReason` y `blockedBy` **derivados en cada lectura y cada escritura** (no hay columna `status`). `blockingReason`/`blockedBy` salen del **primer** check `failed` en orden de enum: es la causa raíz, el siguiente fallo suele ser la acción de seguimiento. Hay test del caso real (limpiar el primer fallo mueve el blocker al siguiente).
- Los 8 checks **siempre en orden**, aunque la BD no lo garantice.
- `PATCH` responde la zona **ya recomputada** (el llamante nunca adivina el efecto), fija `updatedAt = now` y `updatedBy` = la persona de oficina autenticada.
- `failed` y `na` **exigen `note`** (422 en `errors.note`): una zona bloqueada sin motivo es justo la señal inútil que este modelo evita.
- `key` desconocida → 422; zona inexistente → 404.

**`zonesNotReady` en `/projects`: NO se implementó.** §1.6 lo *recomienda*, pero el front lo calcula él mismo (`useZones()` + su propio aviso en Planning), así que añadirlo cambiaría una forma ya fijada sin que nadie la consuma. Queda como mejora opcional si algún día se quiere evitar que el front cargue todas las zonas.

## Dashboard (K7b)

`GET /dashboard` — un agregado, una llamada, porque es lo primero que abre oficina.

Dos de sus números **difieren a propósito del fixture del front**:

- `devicesThisWeek` cuenta los aparatos realmente registrados desde el lunes. El fixture lo tiene hardcodeado a 42.
- `techniciansScheduledToday` cuenta quién tiene asignación **hoy**, así que en fin de semana es 0 legítimamente (el planificador de la fixture es de lunes a viernes).

⚠️ **`travelling` nunca se emite.** El contrato lo lista y el fixture del front lo produce… por índice (`index === 2 ? 'travelling' : 'on_site'`), no por ningún dato. Nada en este dominio sabe si un técnico está de camino: eso es un *check-in* de campo (Veld), y hasta que exista, emitirlo sería inventar un estado que oficina luego se creería. Hoy `status` solo responde `off` u `on_site`.

## Documentos y informes (K8)

`GET /documents?project&q` · `GET /documents/{id}` · `GET /reports/exports` · `POST /reports` · descargas firmadas.

### Por qué las descargas van firmadas y **fuera** del grupo autenticado

Un `<a href>` del navegador **no puede mandar la cabecera Bearer**. Por eso el contrato pide URLs firmadas/temporales: la firma **es** la credencial, y caduca (30 min). Las rutas `documents/{id}/download` y `exports/{id}/download` están detrás de `signed` y **no** de `auth:sanctum` por eso mismo. Si el fichero no está en disco, el `url` sale `null` en lugar de un enlace que devuelve 404.

`url` solo se construye en `GET /documents/{id}` (el listado devuelve `url: null`, igual que la fixture del front): firmar N URLs para pintar una tabla sería tirar trabajo.

### `size`: se guardan bytes y se devuelve texto

`size_bytes` es lo que se almacena y el recurso lo formatea igual que la fixture del front (`4,2 MB`, `860 kB`, `38 MB`). Guardar el texto sería pérdida de información; hay test con esas tres cadenas byte a byte.

### Informes: **los cuatro tipos se generan como CSV por ahora** ⚠️

Desviación declarada: §4.9 describe la *presentación* (dossier y entrega en PDF, horas en XLSX) y esas plantillas no existen todavía. El fichero lleva **datos reales** y dice lo que es; un `.pdf` con contenido CSV sería una mentira.

| Tipo | Contenido | Estado |
|---|---|---|
| `ets` | lista de corrección ETS: un conflicto por línea con la dirección en juego y el último paso del flujo | ✅ **completo** (el informe por el que existe el módulo) |
| `dossier` | todos los aparatos del proyecto | ✅ datos reales, formato CSV |
| `delivery` | zonas con su estado + recuento de pruebas | ✅ datos reales, formato CSV |
| `hours` | ✅ **real desde V11.e** | Una línea por cierre de visita con sus minutos (y las horas en decimal con coma). Un cierre sin tiempo declarado aparece con las columnas vacías en vez de esconderse |

`ExportRecord` incluye además `downloadUrl` (extensión que §4.9 recomienda): el tipo del contrato no tiene enlace, así que la app solo podría decir que el informe existe, nunca abrirlo.

## Fichas funcionales y pruebas (K9)

`GET /projects/{code}/functions` · `PATCH /functions/{id}` · `GET /projects/{code}/tests` · `PATCH /tests/{id}`.

**Solo lo que consume el front.** §2.2 propone además `POST /projects/{code}/functions`, `POST /functions/{id}/approve` y `GET /functions/{id}/revisions`, y §3.2 `POST /projects/{code}/tests` y `POST /tests/{id}/evidence`. **Ninguno lo usa la app de oficina**, y construirlos ahora significaría inventar el flujo de edición (y con él la regla "editar siempre incrementa `version`"). Quedan pendientes y declarados.

`PATCH /functions/{id}` marca quién aprueba: aprobar fija `approvedBy` + `approvedAt`, y salir de `approved` los borra — "aprobado por X" en un borrador sería engañoso.

### Las tres reglas de una prueba que no pueden perderse

1. **`failed`, `blocked` y `not_applicable` exigen `note`** (422 en `errors.note`): un fallo sin motivo es inservible en la entrega.
2. **Un fallo crea (o vincula) una incidencia** sin perder contexto: la prueba ya sabe su función, su zona y la acción, así que solo faltaba la referencia. Si ya había `issueId`, **no se sobrescribe nunca**.
3. **Repetir una prueba corregida no borra el fallo anterior** → tabla `knx_test_executions`, append-only. Una sola columna `status` no puede cumplir eso (la segunda pasada borraría la evidencia de la primera), y esa evidencia es parte de lo que el cliente firma en la entrega. La fila de la prueba mantiene el estado actual; la tabla es el rastro detrás. **No se expone todavía** (el tipo del front no la tiene); el informe de entrega de K8 es su primer consumidor natural.

## Eventos en tiempo real (K10)

`GET /events` (`text/event-stream`), opcional según §6: sin él, el polling de 5–15 s sigue funcionando. Dos eventos, los dos sobre algo que *aparece*:

```
event: field.device.created
data: {"notificationId":"7","projectCode":"239870","address":"1.2.047","room":"Zaal 2.07"}
event: conflict.created
data: {"conflictId":"16","projectCode":"C1618","address":"1.1.116"}
```

Dos decisiones:

- **El cursor son dos "mayor id ya enviado"**, no timestamps: los ids son monótonos y no los reordena un desfase de reloj. Y una conexión nueva empieza **en el presente**, no en el principio: quien acaba de abrir la pestaña ya se trajo el estado actual y no quiere que le repitan el historial.
- **La conexión es acotada** (`config('knx.events.stream_seconds')`, 55 s por defecto) y cierra con un comentario; el navegador reconecta solo. Un worker de PHP retenido para siempre es un worker que no tiene el resto de oficina. En tests se pone a 0 para poder verificar los headers sin esperar.

**Autenticación: Bearer, no token en la query.** Un token en la URL acaba en logs de acceso y en el historial del navegador — y por eso el cliente **no puede usar el `EventSource` nativo**, que no manda cabeceras: tiene que leer el stream con `fetch()`.

## Handover al frontend

**`docs/Knx/handover-frontend.md`** es el documento para el equipo de frontend:
cómo apuntar los fronts al backend real, checklist de cambios en su código, catálogo
de endpoints con respuestas reales, los huecos declarados, la situación de Veld y las
trampas conocidas. Mantenedlo actualizado al cerrar cada slice.

### Dónde vive cada copia, y quién la escribe

| Copia | Cómo se produce |
|---|---|
| `electro-bertels-kantoor/docs/handover-backend.md` | **fuente + el §7 de instrucciones** (se regenera) |
| `electro-bertels-veld/docs/handover-backend.md` | documento propio de Veld (misma información, redactado para esa app) |
| ambos `docs/next-prompt.md` | el prompt listo para pegar en la sesión de ese repo |

**El backend es el único que escribe esas copias.** Los repos de frontend llevan el aviso en
la cabecera de su handover y la regla en su prompt: si algo no cuadra, se reporta y se
corrige aquí. La razón es concreta y ya pasó: mientras dos sesiones escribieron el mismo
fichero, una reescritura estuvo a punto de pisar la otra (Veld `024ccc7` frente a la mía).

### Procedimiento para regenerar la copia de Kantoor

1. Actualizar `docs/Knx/handover-frontend.md` (esta es la fuente).
2. Reconstruir la copia como **cabecera + fuente + §7**:
   - el bloque `>` del aviso de propiedad (el que dice que la mantiene el backend);
   - el contenido de la fuente;
   - el `## 7. Instrucciones de implementación (Kantoor)` que **solo existe en la copia**,
     separado con un `---`.
3. Conservar el §7 intacto: es lo único que no está en la fuente, y perderlo deja al front sin
   sus pasos.

## Veld — campo (V11)

### V11.a — sesión y trabajo del día

`GET /field/session` → `{id, name, initials, domain}` (a propósito **sin** `role` ni `email`: el móvil solo pinta un nombre, y darle el payload de oficina invitaría a la app a pedir cosas de oficina).

`GET /field/today` → un trabajo por asignación **de hoy**, con la zona que necesita atención (no la primera sin más), su estado derivado y su blocker, más `tasks`.

**Un solo login para las dos apps.** `POST /auth/login` acepta cuenta de oficina **o** de campo y responde el `Session` que le corresponde a cada perfil (el payload del móvil no lleva `role` ni `email`). El contrato de Veld no define endpoint de login propio, así que el compartido tiene que servir para los dos — y `refresh`/`logout` también.

**`GET /zones` es compartido** (el contrato de Veld dice explícitamente que usa el serializador de Kantoor): va en un grupo aparte con guard `any`, y sigue siendo legible por ambos perfiles. `PATCH /zones/{id}/checks/{key}` **no**: cambiar una comprobación es acción de oficina.

**Las dos apps están separadas por un guard** (`EnsureKnxApp:office|field`). Antes de esto, `auth:sanctum` solo decía "alguien entró", no *para qué*: un token de técnico podía leer **todo** el API de oficina (clientes, proyectos, conflictos, documentos) porque el middleware de tenant es un no-op con `organizations.enforce` en `false`. Responde **401** (no 403) porque para ese cliente es indistinguible de un token caducado, que es justo lo que ya sabe manejar.

**`room`/`zoneStatus`/`blockingReason`** describen la zona que necesita atención: la primera que no está lista, o la primera si todo está listo. Un trabajo es "ve a este espacio", así que apuntar a una zona lista en un proyecto con una bloqueada no serviría de nada.

**`tasks` es el único sitio de esta API que devuelve texto de presentación.** El front lo pinta tal cual (`job.tasks.join(' · ')`) y su fixture trae etiquetas en holandés, así que van en holandés — pero **derivadas de los datos** (aparatos aún por registrar, pruebas aún abiertas), no una lista fija. Si algún día quieren traducirlas, la forma a enviar es una lista de *kinds* y son dos líneas.

**Alcance = la asignación, no la empresa.** Un técnico solo ve los proyectos que planificación le puso **hoy**. `FieldTodayService::isAssignedToday()` es la única respuesta a esa pregunta y la usarán V11.b/c/d también.

### V11.b — proyecto y planos (`GET /field/projects/{code}`, `…/plans`)

Lo que la app cachea para registrar sin cobertura: salas (con `id`, que es lo que devuelve al registrar), cuadros, plantas y tipos de aparato.

**`deviceTypes` se deriva de los aparatos del proyecto.** No hay tabla de catálogo en el dominio y no se inventa: la lista son los tipos que ese proyecto ya usa. Consecuencia declarada: un proyecto sin aparatos devuelve `[]` y el selector de la app se queda sin opciones.

**`/plans` solo sirve dibujos** (`kind` ∈ `Plan`, `Schema`) **que tengan fichero en disco** y cuyo tipo se pueda nombrar. La app descarga el fichero y lo abre sin conexión, así que un plano que no puede abrir es peor que uno que no ve. El `mimeType` sale de la extensión (el documento de oficina no guarda tipo de contenido) y la `url` es una **firma de una semana** (`knx.plans.url_minutes`): los 30 minutos del visor de oficina caducarían antes de que el técnico llegue a la obra.

Columnas nuevas en `knx_documents`: `mime_type` y `pages`. El contrato de oficina no tiene ninguna de las dos (solo lista documentos); `pages = 1` está corroborado por la propia fixture de Veld para esos mismos documentos. El sembrador escribe **PDFs reales de una página** para los planos, rellenados hasta el tamaño que declara la fixture de oficina: sin fichero no hay nada que cachear, y así el tamaño que muestra la oficina sigue siendo cierto sobre el fichero que hay.

### V11.c — registro de aparatos (`POST /field/projects/{code}/devices`)

La app puede estar horas sin conexión, así que el mismo registro puede llegar dos veces o llegar cuando la dirección ya no está libre. Tres reglas:

1. **El `clientId` de la app decide la identidad.** Único **global** en `knx_devices` (un UUID hecho en el teléfono no colisiona entre proyectos). Reintento → `200` con el mismo aparato, nunca una fila nueva.
2. **Mismo `clientId` en otro proyecto → 422** en `clientId`. Devolver el aparato guardado le daría a un proyecto el aparato de otro.
3. **Dirección ocupada → `409 address_in_use`** con el aparato que molesta, **y además se escribe un conflicto** `duplicate_address` (critical) con la foto como evidencia y la línea `reported` en el histórico. Sin eso el técnico se queda con un error y la oficina sin enterarse de que ETS y la obra no coinciden. Un reintento de la misma tentativa no duplica el conflicto: para eso está `knx_conflicts.client_id`.

**Un aparato registrado crea DOS cosas**: el aparato (`source = field`, `acknowledged_at = null` → `isNew` en el dossier) y su notificación (el *evento* que confirma la bandeja de oficina). Es la misma pareja que ya usa el fixture; no se abre un camino paralelo.

`registered_at` = la hora de captura del técnico (`created_at` ya guarda la llegada), y `captured_at` la conserva explícitamente. La sala tiene que ser del proyecto (el id sale de `GET /field/projects/{code}`): adivinar por el nombre libre pondría aparatos en el sitio equivocado. Un cuadro que la oficina no tiene modelado **se crea sin nombre**: sabemos el código, no cómo lo llama ella.

**El `409` lleva el aparato dos veces a propósito**: en `existing` arriba del cuerpo (como pide el documento de Veld) y dentro de `errors` — porque el parser de la app construye `details` como `data.errors ?? payload`, y como el sobre **siempre** emite `errors`, si no estuviera dentro no lo encontraría nunca. Verificado contra su `http.ts`.

### V11.d — incidencias (`POST /field/projects/{code}/issues`)

Una incidencia **es** un conflicto: el Conflictencentrum ya es esa lista, y duplicar el concepto daría dos listas de trabajo que mantener sincronizadas. El `kind` de la app se mapea a los tipos que la oficina ya tiene (`damaged`, `missing` → `missing_device`, `plan_mismatch`) con la severidad que su fixture ya usa por tipo.

**El contexto no se pierde.** El contrato insiste en que una incidencia siempre lleva ubicación y, cuando se conoce, equipo y canal; los cuatro valores se conservan en `device_field` (`espacio · dirección · cuadro · canal`), que es exactamente la «descripción humana del registro que viene de campo» en el vocabulario de la fixture. `device_existing` dice qué hay registrado en esa dirección, o la frase de la fixture (`— niet gevonden ter plaatse`) cuando no hay nada. Cuando hay un aparato registrado ahí, el conflicto se ancla a él (`device_id`).

**`kind: other` se resolvió ampliando el contrato de oficina** (2026-09-27). Al principio respondía `422` con un mensaje que decía las alternativas, porque `ConflictType` tenía cuatro valores y `CONFLICT_TYPE_LABEL_KEY` es un `Record<ConflictType, …>` **sin fallback**: guardarlo habría dado `undefined` en pantalla, y etiquetar el hallazgo como uno de los tres habría mentido sobre lo que vio el técnico.

El impacto se midió **antes** de decidir: 3 ficheros y 6 líneas en el front de oficina (`types.ts` la unión, `constants.ts` el mapa, `translations.ts` las dos entradas `ct`), y **el compilador lo verifica** — quitando la etiqueta, `tsc` falla con `TS2741`. No hay ningún `switch` ni comparación sobre `conflict.type` en todo su `src`, así que no se rompe nada más. En backend fueron dos líneas.

**Severidad de `other`: `warning`, decidida.** La fixture fija las otras cuatro (`duplicate_address`→critical, `plan_mismatch`/`missing_device`→warning, `damaged`→info) y `other` no estaba allí: un hallazgo sin clasificar tiene que mirarse, así que no puede enterrarse en `info`, y llamarlo `critical` sería gritar lobo en cada nota rara.

**KNX-56 añade `kind: malfunction`** — no es otro nombre para `damaged`: la instalación física hace algo mal (no enciende, se apaga sola, actúa sobre otra zona) y se describe en `symptom`, que es obligatorio. Nace con `lifecycle: malfunction` y crea la nota inmediata `malfunction_reported` (KNX-54), la única que exige el ticket. El campo acepta además `roomId`/`deviceId`/`boardId`/`moduleSlot` opcionales (los ids reales del plano y los cuadros); `room`, `deviceAddress` y `boardCode` siguen valiendo, y un aparato registrado en la dirección sigue anclando el conflicto. La ruta de oficina `POST /projects/{code}/issues` reutiliza el mismo `IssueService` sin `clientId`.

### V11.e — cierre de visita en 3 fases (`POST /field/projects/{code}/visits`)

`VELD-PLAN.md` §7.4 dejaba abierto "¿las 3 fases ya, o solo fin de visita?" y su propia recomendación era **las tres, «porque condiciona el modelo de datos»**. Se implementan las tres, y por eso van en **una tabla** (`knx_visits` con `type` ∈ `visit_end|partial|final`): son el mismo acto —alguien cerró algo desde obra— y la oficina las lee como **una sola historia** del proyecto.

`knx_visit_items` guarda las cuatro listas (`pending`, `reservations`, `verifiedFunctions`, `documents`) **como el técnico las escribió**: son etiquetas de texto libre, no referencias, y con `position` porque una lista leída en otro orden es otra lista para quien la escribió. Emparejarlas por su texto con fichas de función o documentos sería inventar un vínculo que la app nunca envió.

**La ubicación sigue la regla de V11.c**: si el nombre coincide con una sala del proyecto, manda la sala (`room_id`); si no, se guarda la palabra del técnico (`room_label`). Nunca las dos, para que no existan dos copias de un nombre que puedan contradecirse.

**Lo que un cierre NO hace, a propósito** — es la parte que tienta y que se decide no tomar:
- **No cambia el estado del proyecto.** Que un `final` sea la aceptación del cliente es una decisión de oficina sobre su propio registro, no algo que deba deducirse de un formulario.
- **No abre conflictos desde `pending`.** La lista es texto libre; convertirla en la lista de trabajo del Conflictencentrum pondría palabras en boca de la oficina.
- **No cierra pruebas de aceptación desde `verifiedFunctions`.** Son etiquetas, no resultados de prueba.

Las tres cosas están cubiertas por un test (`test_closing_a_visit_changes_nothing_else_in_the_office_records`) para que no se "mejoren" por accidente.

**`minutes` es la primera cosa de este dominio que registra tiempo**, y por eso **el informe `hours` dejó de ser un 422**: se genera desde los cierres, una línea por visita en orden de captura, con `hours` en decimal con coma (el CSV es para Excel en una máquina belga). Un cierre sin tiempo declarado **aparece con las columnas vacías**, no se esconde: la oficina necesita ver que hubo visita y que nadie apuntó cuánto duró.

**La oficina la lee** (`GET /projects/{code}/visits`, más reciente primero): la app de campo solo las envía y **nunca las lee** — su `CloseVisitPage` muestra su propia cola local, no datos del servidor. Ese endpoint es aditivo: el contrato de oficina no lo tenía y nadie está obligado a llamarlo.

### La carrera del `clientId` (y por qué el arreglo vive en un solo sitio)

La app reintenta escrituras encoladas, así que **la misma petición puede llegar mientras la original todavía se está procesando**. Las dos pasan la lectura de «¿ya existe esta clave?» y las dos intentan insertar; el índice único de `client_id` hace perder a una.

Perder **no puede responder `500`**: un `500` es justamente lo que la app reintenta, así que el fallo se alimentaría a sí mismo. Las dos respuestas tienen que ser la misma fila con `200`.

Esto vivía copiado en los tres servicios (aparatos, incidencias, visitas). Lo destapó una **auditoría externa de V11.e**, que lo arregló solo en las visitas. Ahora la regla está **en un único sitio**, `Support/IdempotentWrite::run()`, y los tres lo usan: captura `UniqueConstraintViolationException`, relee **fuera de la transacción** (bajo `REPEATABLE READ` una lectura dentro repetiría el snapshot del perdedor y no vería la fila que ganó) y responde esa fila. Si la relectura no encuentra nada con esa clave, **relanza**: el fallo era otro y taparlo ocultaría un error real.

El `created` de las tres respuestas se deriva de `wasRecentlyCreated`, que es exactamente la pregunta («¿la escribimos nosotros?»): `false` significa que la fila viene del ganador, así que el controlador responde `200` en vez de `201`.

`KnxFieldIdempotencyRaceTest` **simula la carrera de verdad** con una **segunda conexión** a la misma BD (una fila escrita en la conexión del perdedor no sobreviviría a su rollback) y comprueba que las tres respuestas son `200` con la fila del ganador. Necesita `DatabaseMigrations` sin rollback de esquema, porque la migración de `organizations` se niega —a propósito— a borrarse si existe una organización que no sea Claesen, y deja la BD como la encontró.

### Cuentas de campo sembradas

| Email | Contraseña | Técnico |
|---|---|---|
| `jan.van.dyck@electrobertels.be` | `Veld123!` | Jan Van Dyck (JV) |
| `mira.claes@electrobertels.be` | `Veld123!` | Mira Claes (MC) |

**Solo dos de los cinco técnicos tienen cuenta, a propósito**: la regla de alcance no se puede demostrar ni con todos ni con ninguno, y Jan y Mira están en proyectos distintos.

### Bug del fixture corregido por el camino

El sembrador usaba `now()->setTime(9, 42)` para "hoy"; sembrando **antes de las 09:42** eso genera un timestamp **en el futuro**. No se notaba hasta que el reloj pasó de medianoche y el histórico de conflictos salió ordenado al revés (la entrada nueva quedaba *antes* de la de origen). Ahora un helper `at()` garantiza pasado, y los tests dejan de depender de la hora a la que se ejecuten.

## Planos, marcadores, cuadros y empleados (KNX-3)

Lo que el backoffice de oficina necesitaba para que el visor de planos dejara de
mostrar el estado vacío. El contrato vive en `electro-bertels-kantoor` (rama
`docs/backend-planos-contrato`, `docs/BACKEND-API.md` §4.11 y §4.3) y **no se tocó**.

| Método | Ruta | Qué hace |
|---|---|---|
| `POST` | `/documents` (multipart) | sube un plano; el servidor calcula `size_bytes`, `mime_type` y `pages` |
| `GET`/`PUT` | `/projects/{code}/plans/{documentId}/markers` | marcadores de cuadro **por documento (revisión)**, por página |
| `GET` | `/projects/{code}/boards` | cuadros con módulos, canales, objetos y habitaciones |
| `GET` | `/employees?role=office\|field` | personas activas `{id, name, shortName}` |

### Subida (`POST /documents`)

`file` (obligatorio), `project` (código), `kind` (≤40), `revision` (≤20),
`supersedes` (id de documento), `clientId` (idempotencia) y `uploadedAt` (hoy por
defecto). El servidor deriva tamaño, MIME (finfo, nunca el declarado por el
cliente) y páginas (smalot; no-PDF = 1, PDF ilegible = 1), guarda en el disco
`local` bajo `knx/plans/{code}/{id}-{nombre}` y responde `201` con el **mismo
`DocumentResource`** de las lecturas, URL firmada incluida, para que el front no
necesite un segundo parser.

- **`clientId`**: mismo patrón que las escrituras de campo (`IdempotentWrite`); un
  reintento responde `200` con el documento existente. Misma clave en otro proyecto
  → `422`.
- **`supersedes` es explícito, no por nombre de archivo** (el arquitecto renombra el
  fichero entre revisiones). La anterior pasa a `is_current = false` y la nueva a
  `true in una sola transacción`.
- **Límite 50 MB** (el zip de fotos mide 38 MB): por encima, `413`
  (`payload_too_large`), nunca el `500` de PHP.
- `mime_type` y `pages` se exponen ahora en `DocumentResource`; `size_bytes` dejó de
  ser nullable (backfill a 0 para las filas previas).

### Marcadores (`…/plans/{documentId}/markers`)

El conjunto pertenece a un **documento —una revisión—**, nunca al proyecto: no hay
marcadores portables. `nx`/`ny` son fracciones de la página en `decimal(6,5)` y
`pageWidthPt`/`pageHeightPt` son la medición del cliente, guardada como dato opaco
(el servidor **no** parsea el PDF). `PUT` reemplaza el conjunto completo de una
página y es idempotente; `carryOverFrom` usa la revisión anterior como base y el
cuerpo pisa por `boardId`. Una revisión nueva **no** mueve los marcadores de la
vieja. `revision` se **deriva** del documento (no se duplica ni se valida).

`board_id` es la cadena externa del worklist (el slug), la misma que expone
`GET /boards` como `id`: por eso subida y marcado son un solo contrato.

### Cuadros (`GET /projects/{code}/boards`) e importador

El worklist del proyecto se ingesta con **`php artisan knx:import-worklist <dir>
<code>`** (lee `linking-worklist.csv` + `group-addresses.csv`, idempotente).
Medido sobre el worklist real de `000026`: **5 cuadros, 13 módulos, 52 canales, 160
enlaces**.

- **Identidad de cuadro = slug del worklist** (`Str::slug(nombre de la caja)`, la
  misma cadena que el import del front). `code` sigue siendo la etiqueta corta.
- **Identidad de módulo = `slot`**, la posición 1-based en el cuadro, derivada del
  orden del worklist. Un canal que retrocede (A→A después de A–D) marca un segundo
  módulo físico del mismo número de pedido.
- **El hecho es el enlace `(canal, habitación, objeto, dirección de grupo)`**, no un
  campo `canal → habitación`: medido, ningún canal sirve a más de una habitación y
  uno lleva varios objetos de esa habitación.

### Empleados (`GET /employees`)

`{id, name, shortName}` de los activos; por defecto `role=office`, que es el selector
que necesita el alta de proyecto (`POST /projects` acepta `leadEmployeeId` y valida
`exists:knx_employees,id`, pero no había ningún endpoint que los listara: el único era
`GET /technicians`, solo de campo).

### Validación de `code`

`POST /projects` valida ahora `code` con la misma restricción que la ruta de lectura
(`[A-Za-z0-9._-]+`): un código con un espacio respondía `201` y después era
inalcanzable por `GET /projects/{code}`.

## Entorno local

- BD propia: `electrobertels_knx` (aislada de los demás stacks).
- App servida en `http://localhost:8002` cuando se levante su stack.
- Mail a Mailpit (el `.env` de un checkout que apunta al tenant real trae `MAIL_MAILER=microsoft-graph` y entonces no llega ningún correo — ver `docs/qa-test-users.md`).

## Decisiones abiertas

1. **Alta de personas** desde Kantoor (arriba).
2. ¿El aviso de zona no preparada bloquea `PUT /planning` o solo advierte? (§1.6 recomienda warning estructurado; el front ya avisa en cliente).
3. ¿Fichas funcionales y pruebas se validan con negocio antes de exponerlas? (`ROADMAP.md` §9.2; el front ya las tiene hechas).
4. ~~**`kind: other` de Veld**~~ **Resuelto** (2026-09-27): el contrato de oficina se amplió con `other` y el backend ya lo acepta, con severidad `warning`.
