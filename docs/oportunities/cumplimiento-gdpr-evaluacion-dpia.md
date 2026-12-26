# CLA-442 (OPP-012) — RGPD: evaluación de necesidad de DPIA (criterios WP248)

> **BORRADOR — no resuelve la necesidad de DPIA.** El propio ticket original
> es explícito: la confirmación final requiere contrastar contra las listas
> nacionales de la autoridad de protección de datos belga (APD/GBA) y,
> según corresponda, NL/DE, y asesoría legal profesional. Este documento
> solo recorre los 9 criterios del Grupo de Trabajo del Art. 29 (WP248) con
> evidencia real del sistema, para que esa revisión legal parta de hechos
> verificados en vez de empezar de cero.

## Regla WP248

Una DPIA es obligatoria cuando concurren **2 o más** de los 9 criterios
siguientes (salvo que la autoridad nacional tenga su propia lista más
estricta, que prevalece). Se evalúa cada uno contra el sistema real, no
contra una versión hipotética futura.

| # | Criterio | ¿Aplica hoy? | Evidencia |
|---|---|---|---|
| 1 | Evaluación o puntuación (incluye perfilado) | **Sí** | `OpportunityEvaluator` puntúa cada aviso (`fit_score`, `tier`) — ver `docs/oportunities/cumplimiento-ai-act-art4-alfabetizacion.md`. |
| 2 | Decisión automatizada con efecto legal o significativo | No | El score es un insumo para que una persona decida Bid/No-Bid (`OpportunityFeedbackService`, CLA-418) — nunca hay una decisión automática con efecto sobre un tercero. No hay decisión automatizada sobre *personas*, solo sobre licitaciones. |
| 3 | Observación sistemática (vigilancia) | No | El sistema no vigila el comportamiento de personas — ingiere avisos públicos de contratación, no actividad de individuos. |
| 4 | Datos sensibles o de naturaleza altamente personal | No | Ver documento de interés legítimo: hoy no se captura ningún dato personal estructurado; incluso en el escenario futuro (nombre/contacto profesional de un funcionario público), no es un dato "sensible" en el sentido del Art. 9 RGPD. |
| 5 | Tratamiento a gran escala | **Probable, sin confirmar** | Tres conectores activos (TED/TenderNed/NRW) más los seis portales regionales NRW diferidos (CLA-441) — el volumen agregado de avisos podría calificar como "gran escala" según los factores WP248 (número de interesados, volumen de datos, duración, alcance geográfico). No se ha hecho un conteo real de cuántos `Buyer` únicos con datos personales existirían — hoy es cero (ver hallazgo del documento de interés legítimo), así que este criterio es hipotético hasta que exista captura real de datos personales. |
| 6 | Cruce o combinación de datasets | No | Cada conector mapea independientemente a las mismas entidades (`Opportunity`/`OpportunityNotice`/`Buyer`) sin combinar con fuentes externas sobre personas (explícitamente prohibido por la regla de minimización — no enriquecer con LinkedIn/registros mercantiles). |
| 7 | Datos de personas vulnerables | No aplica | El tratamiento (si llegara a existir) sería sobre funcionarios públicos en ejercicio de su función, no una categoría vulnerable en el sentido RGPD. |
| 8 | Uso innovador o aplicación de nueva tecnología | **Sí** | Uso de un modelo de lenguaje (Gemini) para extraer hechos estructurados de texto libre como parte de un pipeline de evaluación — un caso de uso de IA generativa en un contexto de decisión de negocio, razonablemente "innovador" bajo los criterios WP248. |
| 9 | El tratamiento en sí impide a un interesado ejercer un derecho o usar un servicio | No | No hay ningún interesado (funcionario público) cuyo acceso a un servicio dependa de este tratamiento. |

## Conteo preliminar

**2 criterios marcados "Sí" hoy** (evaluación/puntuación + uso innovador de
tecnología) — **exactamente el umbral WP248 de 2+**. Esto sugiere que una
DPIA sería recomendable incluso con el alcance actual (sin datos
personales estructurados todavía), únicamente por combinar scoring +
IA generativa sobre datos de contratación pública. El criterio 5 (gran
escala) queda como "probable, sin confirmar" y **subiría el conteo a 3**
si en el futuro se implementa la captura de `CONTACT_PERSON`/`E_MAIL` a
volumen (múltiples conectores, cientos/miles de avisos).

**Esto no es una conclusión legal firme** — es un recuento mecánico de
criterios documentados contra hechos verificados del código. La decisión
final de si procede o no una DPIA formal, y con qué alcance, depende de:

1. Confirmación contra la lista específica de la APD/GBA belga (el ticket
   original ya señala que las listas nacionales pueden ampliar o matizar
   estos criterios).
2. Criterio profesional de quien tenga la responsabilidad legal/de
   protección de datos en Claesen — el recuento WP248 es un punto de
   partida documentado, no un sustituto de ese juicio.

## Qué cambiaría el resultado (para revisar cuando corresponda)

- Si un ticket futuro implementa la captura real de `CONTACT_PERSON`/
  `E_MAIL` de los avisos → el criterio 4 pasa a discutible (dato personal
  aunque no sensible) y el criterio 5 (gran escala) se vuelve más concreto
  y medible (conteo real de `Buyer` con datos personales).
- Si el sistema alguna vez puntuara el desempeño de comerciales internos
  de Claesen (advertencia explícita del propio ticket CLA-442) → activaría
  el criterio 2 (decisión con efecto significativo sobre una persona) y
  cambiaría la clasificación de riesgo completa, no solo la necesidad de
  DPIA.

## Referencias

- WP248 rev.01 (Grupo de Trabajo del Art. 29, guía sobre evaluación de
  impacto), los 9 criterios usados en la tabla.
- `docs/oportunities/cumplimiento-ai-act-art4-alfabetizacion.md` — detalle
  técnico verificado del scoring y el uso de Gemini, base de la evidencia
  de los criterios 1 y 8.
- `docs/oportunities/cumplimiento-gdpr-interes-legitimo-buyer.md` — hallazgo
  de que hoy no existe captura estructurada de datos personales, base de
  la evidencia de los criterios 4 y 5.
