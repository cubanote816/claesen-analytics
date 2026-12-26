# Fase 0 — CAFCA Contract Intelligence (módulo `Opportunities`)

> Objetivo de esta fase: empezar a mover pipeline calificado real en 2–3 semanas, con coste marginal ≈0, extendiendo el sistema CAFCA que ya existe — no construyendo una plataforma paralela.
>
> Referencia: esta fase implementa un subconjunto deliberadamente pequeño de las Instrucciones del Proyecto Claesen Contract Intelligence (secciones citadas entre paréntesis). Todo lo que no se menciona aquí queda explícitamente fuera de Fase 0 (ver sección 7).

---

## 0. Contexto: por qué esto NO es un proyecto nuevo

El plan original (ChatGPT) proponía Laravel + PostgreSQL/pgvector + un microservicio Python/FastAPI separado para ingestión y embeddings. Eso tiene sentido como arquitectura *de libro*, pero ignora que **ya existe `claesen_api_web_oficial`**: Laravel 12 modular (`nwidart/laravel-modules`), Filament V5, MySQL 8.4, Redis, colas, Meilisearch, Gemini (Vertex AI) y Claude Sonnet 5 ya integrados con patrón de service layer, DTOs y caché semántica, más un módulo `Mailing` al 98% que ya manda un reporte semanal automático los lunes a `orelvys.cuellar@claesen-verlichting.be`.

Construir un segundo stack (Postgres nuevo, FastAPI nuevo, deploy nuevo) para Fase 0 sería el error clásico de "empezar de cero" cuando el 80% de la infraestructura necesaria ya está pagada, probada y en producción. Fase 0 se apoya en tres patrones que el repo ya tiene resueltos:

- **Mirror/Sync pattern** (hoy usado para SQL Server → MySQL) → se reutiliza tal cual para "portal de licitaciones externo → MySQL".
- **DTO + Semantic Cache** (`ProjectAiPayload`, `GeminiContextDTO`, hash MD5) → se reutiliza para no reclasificar la misma licitación dos veces.
- **`HasAiTranslations`** → resuelve el requisito multilingüe (NL/FR/DE/EN, sección 30) sin escribir nada nuevo.

Meilisearch, que ya está en el stack para búsqueda, hoy soporta búsqueda híbrida/vectorial — así que la "búsqueda semántica" de la sección 7 del proyecto probablemente no necesita pgvector/Postgres en absoluto. Se deja como decisión de Fase 1, no de Fase 0 (Fase 0 no necesita embeddings todavía: con reglas + CPV + clasificación LLM alcanza, tal como pide la sección 29, Fase 1 del roadmap de IA).

**Decidido:** `Buyer` vive como dominio nuevo dentro de `Opportunities`, no se reutiliza `Prospects`. Razón práctica: `Prospects` sincroniza *federaciones deportivas* (RBFA/LBFA/AFT) — clubes y entidades deportivas con las que Claesen hace prospección comercial directa — mientras que `Buyer` en `Opportunities` son *entidades adjudicadoras* (municipios, empresas públicas, contratistas principales) tal como las reporta TED/TenderNed. Son dominios con semántica distinta aunque a veces se solapen (una federación puede aparecer también como comprador en un tender); si en el futuro se detecta que conviene fusionarlos, se hace con una migración explícita, no desde el diseño inicial.

---

## 1. Qué fuentes entran en Fase 0 (verificado hoy, no asumido)

Antes de comprometer alcance, verifiqué el estado real de acceso de cada fuente candidata. Resultado — cambia el orden de prioridad del plan original:

| Fuente | País | Acceso real verificado hoy | Decisión Fase 0 |
|---|---|---|---|
| **TED** (Tenders Electronic Daily) | UE — cubre BE+NL+DE por encima del umbral europeo | Search API **sin autenticación**, abierta a cualquier sistema. Descargas bulk en XML confirmadas; soporte JSON a confirmar contra el swagger antes de codear. | ✅ Entra. Un solo conector cubre los tres países de golpe — mejor ROI de todo el plan. |
| **TenderNed** | Países Bajos | Datasets JSON semestrales + histórico Excel, **API XML pública sin requisitos especiales** vía data.overheid.nl, RSS para avisos actuales. Los datasets **incluyen adjudicaciones/ganadores**. Existe una API más completa con usuario/contraseña bajo pedido (`functioneelbeheer@tenderned.nl`) si hace falta más adelante. | ✅ Entra. Además es la única fuente de Fase 0 que ya trae "quién ganó" — insumo directo para Buyer/Competitor Intelligence futura. |
| **BOSA e-Procurement** | Bélgica | No encontré API pública ni open data. Lo único disponible es la interfaz web con **perfiles de búsqueda guardados + alerta diaria por email**. | ⚠️ Entra, pero distinto de lo planeado: se construye un perfil oficial de Claesen en BOSA con las keywords multilingües de la sección 7 del proyecto, y un job de **ingesta de esos correos** (parsing simple, se apoya en la infra de Mailing existente) en vez de un "conector API". Nota: parte de los tenders belgas por encima del umbral UE ya llegan también por TED — hay solape, lo cual ayuda a validar la deduplicación (sección 23). |
| **öffentlichevergabe.de / Datenservice Öffentlicher Einkauf (DE)** | Alemania | Hay indicios de una interfaz Open Data del Beschaffungsamt, pero no pude confirmar en vivo condiciones de acceso/coste (las páginas de detalle fallaron al verificarlas dos veces). | ❌ Fuera de Fase 0. Primer ítem de Fase 1, con una tarea explícita de "confirmar acceso" antes de meterlo en un sprint. Mientras tanto, TED ya da cobertura parcial de Alemania (contratos por encima del umbral). |
| DTVP, e-Vergabe Bund, DTAD, ibau, Bouwberichten, Mercell | DE/NL/BE | Requieren suscripción de pago o negociación comercial — no verificado en esta sesión. | ❌ Fuera de Fase 0. Se evalúan en el ejercicio de "viabilidad legal/comercial de fuentes" que dejamos pendiente, una vez que el pipeline gratuito ya esté demostrando valor. |

**Resultado de Fase 0: dos conectores automáticos reales (TED + TenderNed) que ya cubren los tres países, más un canal semi-automático (BOSA por email) para Bélgica.** Esto es deliberadamente menos ambicioso que el plan original, pero es lo que se puede construir y validar en 2–3 semanas sin depender de accesos que aún no están confirmados.

---

## 2. Diseño técnico — nuevo módulo `Opportunities`

Mismo patrón de módulo que `Cafca`/`Prospects`/`Intelligence` (`nwidart/laravel-modules`), no un proyecto aparte.

### 2.1 Entidades mínimas (subconjunto de la sección 24 del proyecto)

```
OpportunitySource
  id, source (enum: ted|tenderned|bosa_email), external_id,
  raw_payload (json), fetched_at

Opportunity                         ← entidad canónica (sección 23: dedup)
  id, title, buyer_name, country, cpv_codes (json),
  description_original, description_translated,   ← HasAiTranslations
  deadline, estimated_value, opportunity_type      ← tender|pre_tender|future|subcontract|framework
  status                                            ← lifecycle sección 25 (subset)
  fit_score, score_breakdown (json), ai_reasoning (text)
  dedup_hash
  source_ids (M:N → OpportunitySource)              ← una oportunidad, varias fuentes

Feedback                                            ← append-only, mismo principio que fo_maintenance_work_order_event
  opportunity_id, user_id, action                   ← viewed|interesting|very_interesting|not_interesting|bid|no_bid|won|lost
  reason (nullable enum, sección 12), created_at

CapabilityRegistryEntry                             ← sección 9/10
  capability, status (VERIFIED|PARTIALLY_VERIFIED|UNKNOWN|NOT_AVAILABLE), evidence_ref (nullable)

CommercialPreference / BusinessRule                 ← sección 11/13, tabla simple, editable desde Filament

Buyer                                                ← dominio NUEVO dentro de Opportunities (decidido: no se reutiliza Prospects)
  id, name, country, type (municipality|sports_club|federation|contractor|other)
  opportunities (1:N)

DigestRecipient                                      ← sección 34/35, lista configurable del correo semanal
  id, email, name, active (bool)
```

`Opportunity` nunca se escribe a mano desde una fuente — siempre nace de normalizar 1+ `OpportunitySource`. Igual que `Complex`/`FoClient` en FieldOps se alimentan por bridge desde el ERP sin creación manual.

### 2.2 Conectores como Jobs (Laravel scheduler + Redis, patrón Mirror/Sync)

```php
// Modules/Opportunities/app/Jobs/FetchTedNoticesJob.php
class FetchTedNoticesJob implements ShouldQueue
{
    public function handle(TedClient $ted): void
    {
        foreach ($ted->searchNotices($this->queryForClaesenScope()) as $notice) {
            OpportunitySource::updateOrCreate(
                ['source' => 'ted', 'external_id' => $notice->id],
                ['raw_payload' => $notice->raw, 'fetched_at' => now()],
            );
        }
        NormalizeOpportunitySourceJob::dispatch(); // separa fetch crudo de normalización, igual que el mirror ERP→MySQL
    }
}
```

`queryForClaesenScope()` combina CPV (sección 5 del planteamiento original: 45316100, 45316000, 45310000, 31527200, 34991000, 45212200, 45212221…) + los conceptos multilingües de la sección 7 del proyecto, no solo keywords en inglés.

### 2.3 Clasificación y scoring (reutiliza `GeminiService` + semantic cache)

- Prompt estructurado (JSON schema, sección 27 "structured outputs") que recibe: texto de la oportunidad + `CapabilityRegistryEntry` actuales de Claesen. Devuelve `score_breakdown` por componente (pesos de la sección 16) + `ai_reasoning` explicado (sección 17) — **nunca** un "% de probabilidad de ganar" (sección 15).
- Antes de llamar a Gemini, se calcula el mismo hash MD5 de payload que ya usa `Intelligence` para no reclasificar duplicados — coste de IA controlado desde el día 1.
- El score final (`fit_score`) se calcula en PHP determinista a partir de `score_breakdown`, no lo decide el LLM libremente — mezcla reglas + LLM tal como pide la sección 29 (Fase 1 del roadmap de IA del proyecto).

### 2.4 Capability Registry inicial — poblado desde `Claesen_perfil.docx`

Todo lo que el perfil técnico afirma explícitamente (sports lighting, LED retrofit, masts, cuadros eléctricos, cableado, control systems, commissioning, mantenimiento, turnkey, Bélgica/NL/DE) entra como **VERIFIED** porque viene de una fuente oficial de la empresa. Todo lo que el proyecto pide pero el perfil **no** menciona explícitamente — certificación VCA*, cifras de facturación/capacidad financiera, número exacto de referencias comparables, pólizas de seguro — entra como **UNKNOWN**. Regla dura del proyecto (sección 10): nunca se convierte UNKNOWN en YES sin evidencia. Esto es literalmente una tabla, no requiere IA.

### 2.5 UI — Filament Resource, sin frontend nuevo

Un `OpportunityResource` en el panel Filament ya existente (mismo RBAC, misma auth Azure/local, mismo `EnsurePanelAccess`). Vista tipo board por estado (🔥 crítico / 🟢 muy recomendado / 🟡 revisar / 🔵 futuro / 🤝 subcontrato / 🔴 no recomendado), con botones de un clic para el feedback de la sección 12. Cada clic dispara un evento del catálogo `Analytics\Enums\EventName` que ya existe (ya está instrumentado el patrón `resource_created`/`resource_updated` vía observer genérico — se añade `opportunity_feedback_given` al enum cerrado).

### 2.6 Digest semanal — extensión del reporte que ya existe

El módulo `Mailing` (98%) ya envía un reporte automático los lunes a `orelvys.cuellar@claesen-verlichting.be`. Fase 0 le añade un bloque "Pipeline calificado" (sección 35 del proyecto: pipeline en €, oportunidades críticas, nuevas, pre-tender) reutilizando el transporte, el scheduler y el template ya existentes — coste de desarrollo marginal.

**Decidido:** de momento el destinatario sigue siendo solo Orelvys, pero la lista se modela desde el día 1 como tabla `DigestRecipient` (no un email hardcodeado) para poder añadir a Bert/gerencia con un clic desde Filament el día que se decida, sin tocar código.

---

## 3. Esfuerzo y coste estimado

- **Desarrollo:** ~2–3 semanas para un desarrollador que ya conoce el repo: conector TED + conector TenderNed + ingesta de emails BOSA + modelo de datos + scoring v1 (reglas + Gemini) + `OpportunityResource` en Filament + eventos de feedback + bloque en el digest semanal.
- **Infraestructura marginal:** ≈€0. Todo corre sobre MySQL/Redis/Filament/Mailing/Gemini que ya están pagados y en producción. No se añade Postgres, pgvector ni un servicio Python/FastAPI nuevo en esta fase.
- **Coste incremental real:** llamadas a Gemini para clasificar oportunidades nuevas (volumen bajo al inicio — probablemente decenas/cientos al mes entre TED+TenderNed+BOSA para el nicho de Claesen) + el tiempo de desarrollo.

---

## 4. Qué queda explícitamente FUERA de Fase 0

Para que nadie lea esto como "ya está todo cubierto":

- **Document Intelligence** completo de pliegos y anexos (Bid/No-Bid automático, sección 18) — en Fase 0 se revisa a mano; se automatiza en Fase 1.
- **Buyer Intelligence y Competitor Intelligence** agregadas (secciones 19/20) — Fase 0 solo guarda los campos crudos que ya vienen de TenderNed/TED (comprador, ganador) para no perder el dato, pero sin el análisis histórico todavía.
- **Subcontract Intelligence** (sección 22) y similitud con contratos históricos de Claesen vía embeddings (pgvector o Meilisearch vectorial).
- Alemania más allá de TED (DTVP, e-Vergabe, DTAD, ibau, öffentlichevergabe una vez confirmado el acceso).
- Bouwberichten, Mercell — fuentes de pago, pendientes de la revisión legal/comercial que decidiste posponer.
- Cualquier entrenamiento de modelo propio (sección 29, Fase 4) — no aplica hasta tener suficiente histórico Bid/Won/Lost.

---

## 5. Decisiones (estado 2026-08-24)

1. ✅ `Buyer` vive en `Opportunities` como dominio nuevo (ver sección 2.1 y nota en sección 0).
2. ✅ Digest semanal: solo Orelvys por ahora, modelado desde el día 1 como `DigestRecipient` configurable (sección 2.6) para añadir a Bert/gerencia sin tocar código.
3. 🔶 **Pendiente — Contract DNA histórico**: Orelvys cree que sí existe un dataset de contratos ganados/perdidos dentro de Cafca (ERP), pero hay que localizarlo. Ver recomendación de manejo en la sección 6 antes de compartir cualquier extracto.
4. ✅ Desarrollo: se hace en pareja, en una sesión de **Claude Code** conectada al repo real `claesen_api_web_oficial` — no en esta sesión de Cowork (que no tiene el repo conectado). Este documento es el que se lleva a esa sesión como especificación de partida; ver sección 7 para el desglose en tickets.

---

## 6. Sobre compartir el histórico de contratos (Contract DNA) en esta conversación

Pregunta directa de Orelvys: ¿es seguro compartir esa información aquí?

Respuesta corta: técnicamente no hay problema en que yo procese datos comerciales (nombres de clientes, valores de contrato, márgenes) — no es el tipo de contenido que rechazo. Pero **el propio proyecto ya se puso una regla para esto** (sección 31 de las instrucciones): *"Internal Claesen documents must never be exposed to public AI services without explicit approved architecture and data policies."* Esa regla se escribió pensando en el sistema en producción, pero el espíritu aplica igual aquí: antes de pegar un export completo de contratos (clientes reales, valores, márgenes) en un chat, vale la pena que alguien en Claesen confirme que eso encaja con su política de datos — aunque sea informalmente ("¿está bien que esto pase por Claude para diseñar el sistema?").

Recomendación práctica, y además más eficiente:

- **Para diseñar el esquema y la lógica de scoring no necesito los datos reales.** Con que me digas *dónde* vive esa tabla en Cafca (nombre del modelo/tabla ERP, qué campos tiene: cliente, valor, CPV, ganado/perdido, fecha, competidor si existe) puedo diseñar la migración `ContractDnaSeeder`/el mapeo de sección 8 sin ver una sola fila real.
- **La siembra real de datos** (import masivo de contratos históricos hacia el nuevo modelo `Contract`) es mejor hacerla directamente en la sesión de Claude Code contra el repo — ahí ya corre dentro de la arquitectura aprobada de Claesen (Gemini vía service account, sin exponer nada a un chat de terceros) en vez de pasar por aquí.
- Si en algún momento quieres mi ayuda para entender la forma de esos datos, comparte una muestra pequeña y anonimizada (2-3 filas con nombres de cliente inventados, valores redondeados) — suficiente para validar el diseño sin exponer nada sensible.

---

## 7. Tickets propuestos para Fase 0 (llevar a Linear / Claude Code)

Siguiendo el mismo flujo que ya usa el repo (ticket → plan → aprobación → implementación → tests → commit dedicado → GO → cierre). Prefijo `OPP-` provisional — ajústalo al que uses en Linear.

| # | Ticket | Depende de | Qué entrega |
|---|---|---|---|
| OPP-001 | Scaffolding del módulo `Opportunities` | — | `php artisan module:make Opportunities`, migraciones de `OpportunitySource`, `Opportunity`, `Buyer`, `Feedback`, `CapabilityRegistryEntry`, `CommercialPreference`/`BusinessRule`, `DigestRecipient`. Modelos con factories + tests base. |
| OPP-002 | Capability Registry inicial | OPP-001 | Seeder que puebla `CapabilityRegistryEntry` desde el contenido de `Claesen_perfil.docx` (VERIFIED vs UNKNOWN según sección 2.4). Test que verifica que ningún UNKNOWN queda como VERIFIED sin `evidence_ref`. |
| OPP-003 | Conector TED | OPP-001 | `TedClient`, `FetchTedNoticesJob`, `NormalizeOpportunitySourceJob` con dedup hash (sección 23). Query CPV + multilingüe. Tests con fixtures de respuestas TED reales (grabadas, no llamadas en vivo en CI). |
| OPP-004 | Conector TenderNed | OPP-001 | Cliente para el feed RSS/Open Data XML, mapeo a `OpportunitySource`, extracción de campo "ganador" cuando esté presente. Tests con fixtures. |
| OPP-005 | Ingesta BOSA por email | OPP-001, Mailing | Perfil de búsqueda creado en BOSA con keywords de sección 7 del proyecto + job de parsing del correo entrante hacia `OpportunitySource`. Manejo de fallo explícito (si el formato del email cambia, no debe fallar en silencio — alertar). |
| OPP-006 | Scoring v1 | OPP-002, OPP-003/004/005 | `GeminiService` con schema estructurado, reutilizo de semantic cache, cálculo determinista de `fit_score` en PHP a partir de `score_breakdown`. Tests unitarios del cálculo de score con casos fijos (sin llamar a Gemini en el test). |
| OPP-007 | `OpportunityResource` en Filament | OPP-006 | Vista board por estado, botones de feedback de un clic → evento `opportunity_feedback_given` en el catálogo de Analytics. RBAC reutilizado (`EnsurePanelAccess`). |
| OPP-008 | Digest semanal — bloque Pipeline | OPP-006, OPP-007 | Extensión del reporte de los lunes con bloque "Pipeline calificado" (sección 35), iterando sobre `DigestRecipient` activos. |
| OPP-009 | UI de `CommercialPreference`/`BusinessRule` | OPP-001 | Pantalla simple en Filament para que Orelvys/Bert editen reglas de negocio (sección 11) sin tocar código — separado de lo que la IA "aprende" (sección 13). |
| OPP-010 | Contract DNA — mapeo (sin import todavía) | localizar tabla en Cafca | Solo el diseño del `ContractDnaSeeder`/mapeo de campos ERP → nuevo modelo `Contract`, bloqueado hasta confirmar dónde vive el dato (sección 6). El import real es un ticket aparte, deliberadamente fuera de Fase 0 si el dataset tarda en aparecer. |

Orden sugerido: OPP-001 → OPP-002 en paralelo con OPP-003/004/005 → OPP-006 → OPP-007 → OPP-008/OPP-009 en paralelo. OPP-010 corre en paralelo desde el principio pero no bloquea nada del resto.

---

*Documento vivo — se actualiza al cerrar cada decisión pendiente y al confirmar el acceso real a öffentlichevergabe.de.*
