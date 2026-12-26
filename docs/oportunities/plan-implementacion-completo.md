# Claesen Contract Intelligence — Plan de Implementación (todas las fases)

> Documento maestro. El detalle técnico completo de Fase 0 vive en [`fase0-opportunities-module.md`](./fase0-opportunities-module.md) — aquí se resume y se añaden las fases siguientes, todas como extensión del mismo módulo `Opportunities` dentro de `claesen_api_web_oficial` (ningún stack paralelo, ver principio en la sección 0 del documento de Fase 0).
>
> Estado de Linear: **creado** — proyecto [`CAFCA — Contract Intelligence`](https://linear.app/claesen-verlichting/project/cafca-contract-intelligence-749656be91de) en el equipo `Web` (prefijo de issue `CLA-`), con 5 milestones (uno por fase) y **32 issues**. Ver sección 7 para la tabla de mapeo OPP-xxx → CLA-xxx.
>
> ⚠️ **Revisado tras investigación profunda (ago-2026).** Ver [`estado-del-arte-plan-revisado.md`](./estado-del-arte-plan-revisado.md) para los hallazgos completos y la evidencia. Cambios principales aplicados a este plan y a los tickets de Linear:
> - **Corrección de taxonomía CPV** — los códigos de mástiles del plan original eran erróneos (familia correcta: `34928xxx`, no `34991000`)
> - **OCDS como modelo de datos canónico** — TenderNed ya publica en OCDS con CC0; existe perfil oficial OCDS-for-eForms
> - **Meilisearch híbrido**, sin Postgres ni pgvector — MySQL no sirve para vectores en ninguna versión viable
> - **Sesgo de selección** identificado como problema estructural → slots de exploración deliberada
> - **Cumplimiento AI Act/GDPR** con obligaciones ya vigentes → ticket nuevo OPP-012
> - **3 tickets nuevos**: OPP-011 (conector NRW), OPP-012 (cumplimiento), OPP-013 (métricas precision/recall)

---

## 1. Resumen del roadmap

| Fase | Objetivo | Depende de | Estado |
|---|---|---|---|
| **Fase 0** | Pipeline calificado mínimo: TED + TenderNed + BOSA por email, scoring v1, feedback, digest semanal | — | 📋 Especificada, lista para empezar (OPP-001) |
| **Fase 1** | Cobertura Alemania (acceso confirmado), documentos (parser de eForms de TED + manifiestos RIB/cosinex/aumass), Buyer/Competitor Intelligence y **leads de obra** — quién acaba de ganar un proyecto | Fase 0 en producción | 🚧 En curso. La extracción de **contenido** de pliegos quedó cancelada (CLA-421/624) |
| **Fase 2** | Fuentes de pago (tras revisión legal/comercial), Early Opportunity Detection. **Sin Subcontract Intelligence: cancelada** (CLA-431, medido en CLA-607) | Fase 1 + revisión legal (OPP-201) | 📋 Planificada, condicional |
| **Fase 3** | Learning loop (reglas vs preferencias aprendidas), Bid Copilot, dashboard ejecutivo | Volumen real de Feedback acumulado en Fases 0-2 | 📋 Planificada |
| **Fase 4** | Modelo de Win Probability dedicado | Volumen suficiente de histórico Bid/Won/Lost | 📋 Condicional — no se empieza sin datos suficientes (sección 29 del proyecto: "Do not train models with insufficient data") |

Cada fase asume que la anterior ya está corriendo en producción y generando feedback real — no se avanza a la siguiente fase por calendario, se avanza cuando la anterior demuestra valor.

---

## 2. Fase 0 — Fundamentos y pipeline mínimo

Detalle técnico completo (arquitectura, entidades, fuentes verificadas, esfuerzo) en `fase0-opportunities-module.md`. Resumen de tickets:

| Ticket | Qué entrega | Depende de |
|---|---|---|
| OPP-001 | Scaffolding del módulo `Opportunities` (migraciones, modelos base) | — |
| OPP-002 | Capability Registry inicial desde `Claesen_perfil.docx` | OPP-001 |
| OPP-003 | Conector TED (BE+NL+DE por encima del umbral UE) | OPP-001 |
| OPP-004 | Conector TenderNed (NL, incluye adjudicaciones) | OPP-001 |
| OPP-005 | Ingesta BOSA por email (BE) | OPP-001, Mailing |
| OPP-006 | Scoring v1 (reglas + Gemini, explicable) | OPP-002, OPP-003/004/005 |
| OPP-007 | `OpportunityResource` en Filament + eventos de feedback | OPP-006 |
| OPP-008 | Digest semanal — bloque "Pipeline calificado" | OPP-006, OPP-007 |
| OPP-009 | UI de `CommercialPreference`/`BusinessRule` | OPP-001 |
| OPP-010 | Contract DNA — mapeo de campos (bloqueado hasta localizar la tabla en Cafca) | Localizar tabla en Cafca |

---

## 3. Fase 1 — Cobertura ampliada e inteligencia básica de documentos

Objetivo: dejar de mirar solo el título/CPV de una oportunidad y empezar a leer lo que dice el pliego, y a explotar los datos de comprador/ganador que Fase 0 ya viene acumulando.

| Ticket | Qué entrega | Depende de |
|---|---|---|
| OPP-101 | Spike: confirmar condiciones reales de acceso a öffentlichevergabe.de / Datenservice Öffentlicher Einkauf (coste, auth, formato) — no se escribe código de conector sin esto | Fase 0 en producción |
| OPP-102 | Conector Alemania (öffentlichevergabe Open Data), solo si OPP-101 confirma viabilidad | OPP-101 |
| ~~OPP-103~~ | ❌ **CANCELADA el 2026-09-27 ([CLA-616](https://linear.app/claesen-verlichting/issue/CLA-616))** — su mitad de infraestructura (Docling + navegador headless) quedó resuelta como "no": CLA-591 midió un solape TED ↔ negocio de **0–6 %** y CLA-607 que los ganadores de "obra mayor con paquete eléctrico" son **electricistas competidores**. Lo entregado no se revierte: [CLA-565](https://linear.app/claesen-verlichting/issue/CLA-565) y los tres conectores de manifiestos ([CLA-567](https://linear.app/claesen-verlichting/issue/CLA-567)/[568](https://linear.app/claesen-verlichting/issue/CLA-568)/[569](https://linear.app/claesen-verlichting/issue/CLA-569), 29/100 del censo) siguen vigentes. **Lo que ocupa su lugar:** la cadena [CLA-610](https://linear.app/claesen-verlichting/issue/CLA-610)→[615](https://linear.app/claesen-verlichting/issue/CLA-615) | — |
| ~~OPP-104~~ | ❌ **CANCELADA el 2026-09-28 ([CLA-624](https://linear.app/claesen-verlichting/issue/CLA-624))** — su premisa está **refutada con datos**: los `tenderer_requirements` de TED son **motivos de exclusión**, no criterios de solvencia (`RequirementKeyMap` mapea **0 de 120**; 151/271 filas sin descripción), y su única vía de reanudación era OPP-103, cancelada. La necesidad real —*"¿podemos hacer este trabajo?"*— la cubre el **camino de IA**: `UnavailableMandatoryCapabilityRule` lee la extracción de Gemini, no los términos estructurales. **Dato conservado:** `selection-criteria-source` es determinista en **22 de 39** avisos y calla en 17 | — |
| OPP-105 | Buyer Intelligence básica: agregaciones sobre los `Buyer` ya capturados en Fase 0 (nº de tenders históricos, CPVs típicos, valor típico) — solo con lo que ya está en base de datos, sin research externo nuevo | Fase 0 (volumen acumulado) |
| OPP-106 | Competitor Intelligence básica: mismo ejercicio que OPP-105 usando el campo "ganador" que TenderNed ya trae | Fase 0 (volumen acumulado) |
| OPP-107 | Spike: Meilisearch vectorial vs pgvector para similaridad con contratos históricos de Claesen — decisión documentada, sin comprometer infraestructura nueva sin justificación | OPP-010 (Contract DNA) |
| ~~OPP-108~~ | ❌ **CANCELADA el 2026-09-28 ([CLA-624](https://linear.app/claesen-verlichting/issue/CLA-624))** — pedía un arnés de evals (golden dataset + juez LLM + job nocturno) para la extracción de **contenido de pliegos**, que no existe: murió con OPP-103. Lo que sí existe está cubierto por **21 fixtures reales** y **32 tests** sobre los tres parsers, más `PipelineQualityMetrics` ([CLA-443](https://linear.app/claesen-verlichting/issue/CLA-443)). Y el enfoque de fixtures reales ya pagó: encontró **3 bugs** de parser en CLA-614 | — |

---

## 4. Fase 2 — Fuentes de pago y detección temprana

Objetivo: ampliar el alcance más allá de lo gratuito, y empezar a detectar oportunidades antes de que se conviertan en tender formal.

| Ticket | Qué entrega | Depende de |
|---|---|---|
| OPP-201 | Revisión legal/comercial de Bouwberichten, DTAD, ibau, Mercell, DTVP: términos de servicio, coste real, si permiten uso programático interno siendo cliente pagador. **Bloqueante** — ningún conector de pago se construye sin esto resuelto por escrito | Fase 1 demostrando valor |
| OPP-202 | Conector(es) para las fuentes de pago que OPP-201 apruebe | OPP-201 |
| OPP-203 | Early Opportunity Detection: señales de presupuestos municipales, permisos de obra, renovaciones de césped artificial, programas de eficiencia energética — fuentes concretas dependen de qué apruebe OPP-201 | OPP-202 |
| ~~OPP-204~~ | ❌ **CANCELADA el 2026-09-27 ([CLA-616](https://linear.app/claesen-verlichting/issue/CLA-616))** — pedía detectar un paquete de iluminación dentro de una obra mayor e identificar al contratista principal. **Eso ya existe y mejor:** la cadena [CLA-610](https://linear.app/claesen-verlichting/issue/CLA-610)→[615](https://linear.app/claesen-verlichting/issue/CLA-615) encuentra **quién acaba de ganar** obra, diseño o ingeniería y da su contacto, en vez de inferirlo por CPV | — |
| OPP-205 | Deduplicación avanzada entre fuentes de pago y gratuitas (extiende la lógica de dedup de OPP-003/004/005) | OPP-202 |

---

## 5. Fase 3 — Learning loop y Bid Copilot

Objetivo: que el sistema deje de ser estático y empiece a aprender de las decisiones reales de Claesen, sin cambiar la estrategia de la empresa por sí solo.

| Ticket | Qué entrega | Depende de |
|---|---|---|
| OPP-301 | Modelo de datos + UI para separar "Regla de Empresa explícita" de "Preferencia Aprendida", con la sugerencia "¿conviertes este patrón en regla?" que solo un usuario autorizado puede aprobar (sección 13) | Volumen real de `Feedback` |
| OPP-302 | Feedback weighting real en el scoring (sección 14): usar el histórico acumulado en Fases 0-2 para ajustar `fit_score`, manteniendo la explicación de cada ajuste | OPP-301 |
| OPP-303 | Bid Copilot v1: generación asistida de compliance matrix, checklist de documentos faltantes, borrador de preguntas al comprador — siempre con aprobación humana antes de enviar nada (sección 26: la IA nunca contacta compradores de forma autónoma) | OPP-104, OPP-302 |
| OPP-304 | Dashboard ejecutivo tipo "Qualified Pipeline €X" (sección 35), ampliando el `OpportunityResource` de Fase 0 con las métricas de la sección 33 (Bid/No-Bid ratio, win rate, pipeline value, etc.) | OPP-302 |

---

## 6. Fase 4 — Modelo de Win Probability dedicado (condicional)

No se empieza por calendario — se empieza cuando hay datos suficientes. El proyecto es explícito en esto (sección 29): *"Do not train models with insufficient data."*

| Ticket | Qué entrega | Depende de |
|---|---|---|
| OPP-401 | Evaluación go/no-go: ¿hay volumen suficiente de Bid/Won/Lost etiquetado para justificar un modelo dedicado? Si la respuesta es no, esta fase se pospone sin penalización | Meses de Feedback real acumulado |
| OPP-402 | Entrenamiento y validación de un modelo de win probability, que complementa — no reemplaza silenciosamente — el score explicable de Fase 0 (secciones 15/16 siguen aplicando: nunca presentar como certeza lo que es una estimación) | OPP-401 (go) |

---

## 7. Linear — estructura creada y mapeo de IDs

Proyecto: [`CAFCA — Contract Intelligence`](https://linear.app/claesen-verlichting/project/cafca-contract-intelligence-749656be91de), equipo `Web`. **Nota importante**: en Linear el identificador de issue lo asigna el equipo, no el proyecto — por eso los tickets salen como `CLA-410`…`CLA-438` (prefijo del equipo `Web`) y no como `OPP-XXX`. El código `OPP-XXX` se mantuvo en el título de cada issue y en este documento como referencia estable entre la documentación y Linear, ya que no existe un team dedicado con prefijo propio para esta iniciativa (no hay herramienta disponible en esta sesión para crear un Team nuevo en Linear).

| Doc | Linear | Milestone | Doc | Linear | Milestone |
|---|---|---|---|---|---|
| OPP-001 | [CLA-410](https://linear.app/claesen-verlichting/issue/CLA-410) | Fase 0 | OPP-105 | [CLA-422](https://linear.app/claesen-verlichting/issue/CLA-422) | Fase 1 |
| OPP-002 | [CLA-411](https://linear.app/claesen-verlichting/issue/CLA-411) | Fase 0 | OPP-106 | [CLA-423](https://linear.app/claesen-verlichting/issue/CLA-423) | Fase 1 |
| OPP-003 | [CLA-412](https://linear.app/claesen-verlichting/issue/CLA-412) | Fase 0 | OPP-107 | [CLA-424](https://linear.app/claesen-verlichting/issue/CLA-424) | Fase 1 |
| OPP-004 | [CLA-413](https://linear.app/claesen-verlichting/issue/CLA-413) | Fase 0 | OPP-108 | [CLA-425](https://linear.app/claesen-verlichting/issue/CLA-425) | Fase 1 |
| OPP-005 | [CLA-414](https://linear.app/claesen-verlichting/issue/CLA-414) | Fase 0 | OPP-201 | [CLA-428](https://linear.app/claesen-verlichting/issue/CLA-428) | Fase 2 |
| OPP-009 | [CLA-415](https://linear.app/claesen-verlichting/issue/CLA-415) | Fase 0 | OPP-202 | [CLA-429](https://linear.app/claesen-verlichting/issue/CLA-429) | Fase 2 |
| OPP-010 | [CLA-416](https://linear.app/claesen-verlichting/issue/CLA-416) | Fase 0 | OPP-203 | [CLA-430](https://linear.app/claesen-verlichting/issue/CLA-430) | Fase 2 |
| OPP-006 | [CLA-417](https://linear.app/claesen-verlichting/issue/CLA-417) | Fase 0 | OPP-204 | [CLA-431](https://linear.app/claesen-verlichting/issue/CLA-431) | Fase 2 |
| OPP-007 | [CLA-418](https://linear.app/claesen-verlichting/issue/CLA-418) | Fase 0 | OPP-205 | [CLA-432](https://linear.app/claesen-verlichting/issue/CLA-432) | Fase 2 |
| OPP-008 | [CLA-419](https://linear.app/claesen-verlichting/issue/CLA-419) | Fase 0 | OPP-301 | [CLA-433](https://linear.app/claesen-verlichting/issue/CLA-433) | Fase 3 |
| OPP-101 | [CLA-420](https://linear.app/claesen-verlichting/issue/CLA-420) | Fase 1 | OPP-302 | [CLA-434](https://linear.app/claesen-verlichting/issue/CLA-434) | Fase 3 |
| OPP-103 | [CLA-421](https://linear.app/claesen-verlichting/issue/CLA-421) | Fase 1 | OPP-303 | [CLA-435](https://linear.app/claesen-verlichting/issue/CLA-435) | Fase 3 |
| OPP-102 | [CLA-426](https://linear.app/claesen-verlichting/issue/CLA-426) | Fase 1 | OPP-304 | [CLA-436](https://linear.app/claesen-verlichting/issue/CLA-436) | Fase 3 |
| OPP-104 | [CLA-427](https://linear.app/claesen-verlichting/issue/CLA-427) | Fase 1 | OPP-401 | [CLA-437](https://linear.app/claesen-verlichting/issue/CLA-437) | Fase 4 |
| **OPP-011** 🆕 | [CLA-441](https://linear.app/claesen-verlichting/issue/CLA-441) | Fase 0 | OPP-402 | [CLA-438](https://linear.app/claesen-verlichting/issue/CLA-438) | Fase 4 |
| **OPP-012** 🆕 | [CLA-442](https://linear.app/claesen-verlichting/issue/CLA-442) | Fase 0 | **OPP-013** 🆕 | [CLA-443](https://linear.app/claesen-verlichting/issue/CLA-443) | Fase 0 |

**Tickets nuevos (ago-2026):** OPP-011 conector Vergabemarktplatz NRW (API alemana gratuita verificada) · OPP-012 base de cumplimiento AI Act + GDPR (obligaciones ya vigentes) · OPP-013 instrumentación de precision/recall desde el día 1 (nadie en el mercado lo mide).

Dependencias reflejadas como "blocked by" nativo de Linear en cada issue, tal como estaban anotadas en las tablas de las secciones 2-6. El CSV (`opportunities_linear_backlog.csv`) queda como respaldo/histórico — la fuente de verdad ahora es Linear.

---

## 8. Decisiones pendientes consolidadas

- **Contract DNA histórico**: localizar la tabla de contratos ganados/perdidos dentro de Cafca (ERP) y confirmar sus campos — bloquea OPP-010 y, en cascada, OPP-107. No se ha compartido esa información en esta conversación (ver nota en `fase0-opportunities-module.md`, sección 6).
- **OPP-101**: confirmar acceso real a öffentlichevergabe.de antes de comprometer Fase 1 a ese conector.
- **OPP-201**: revisión legal/comercial de las fuentes de pago — explícitamente fuera del alcance hasta que Fase 1 demuestre valor.

---

*Documento vivo. Se actualiza al cerrar cada fase y al confirmar la creación del proyecto en Linear.*
