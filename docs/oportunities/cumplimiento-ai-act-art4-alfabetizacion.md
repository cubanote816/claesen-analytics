# CLA-442 (OPP-012) — AI Act Art. 4: documentación interna de alfabetización

> **BORRADOR — pendiente de revisión legal y de negocio.** Este documento
> cubre solo la parte redactable de CLA-442 (documentación interna de cómo
> funciona el sistema + material de formación básica). No designa un
> responsable interno de IA, no decide sobre Vertex AI, y no sustituye
> asesoría legal profesional. Ver el ticket original para el resto del
> alcance, explícitamente fuera de esta investigación.

## Qué exige el Art. 4

El Reglamento (UE) 2024/1689 (AI Act), Art. 4, exige que los *deployers*
(quien usa un sistema de IA en su actividad, no quien lo construye)
garanticen un nivel suficiente de alfabetización en IA a su personal y a
terceros que operan el sistema en su nombre. No exige certificación externa
ni auditoría — exige que quien usa el sistema entienda, a un nivel
razonable, qué es, qué puede fallar y cómo interpretarlo. Este documento es
el material base para esa formación.

## Cómo funciona realmente el sistema (verificado contra el código, 2026-09)

### 1. Ingesta — sin IA

Los conectores (`TedClient`/`TenderNedClient`/`NrwClient` +
`TedNoticeMapper`/`TenderNedRecordMapper`/`NrwNoticeMapper`,
`Modules/Opportunities/Services/`) descargan avisos de licitación pública
de fuentes oficiales (TED, TenderNed, Vergabemarktplatz NRW) y los mapean a
las entidades `Opportunity`/`OpportunityNotice`/`Buyer`. **Esta fase no usa
ningún modelo de IA.** Es transcripción estructurada: título, CPV, plazo,
comprador, valor — todo copiado directamente del aviso oficial, sin
interpretación.

### 2. Extracción de evidencia — un modelo de lenguaje (Gemini) lee texto libre

`GeminiNoticeEvidenceExtractor` (`Modules/Opportunities/Scoring/Extraction/`)
envía el título y la descripción del aviso a Gemini con una instrucción y un
esquema de respuesta fijos (`ClaimsSchema`), pidiéndole que extraiga
"claims" (hechos puntuales: ¿menciona iluminación deportiva?, ¿menciona un
plazo de ejecución?, etc.) en un formato estructurado. **Este es el único
punto del sistema donde un modelo de lenguaje interpreta texto libre.**

- El resultado se valida (`ClaimsValidator`) contra el texto original antes
  de guardarse — un "claim" que no puede verificarse contra el texto fuente
  se descarta, no se guarda como si fuera cierto.
- El resultado se cachea por hash del texto de entrada — el mismo aviso
  nunca produce dos extracciones distintas ni se vuelve a enviar a Gemini
  una segunda vez.
- **Qué puede fallar aquí:** un modelo de lenguaje puede "alucinar" —
  inventar un hecho que suena plausible pero no está en el texto, o pasar
  por alto un hecho que sí está. La validación contra el texto fuente
  reduce esto pero no lo elimina — nada garantiza que la validación misma
  sea perfecta.

### 3. Scoring — matemática determinista, no IA

`OpportunityEvaluator` (`Modules/Opportunities/Scoring/OpportunityEvaluator.php`)
toma los "claims" ya extraídos y validados y los pasa por reglas y
puntuadores escritos en PHP, no por otro modelo de IA:

- **Filtros duros** (`ExcludedCountryRule`, `UnavailableMandatoryCapabilityRule`):
  reglas explícitas, no aprendidas — un país excluido declarado en
  `CommercialPreference` excluye la oportunidad; ningún modelo "decide" esto.
- **Tres ejes de puntuación** (`TechnicalFitScorer`, `EconomicAttractivenessScorer`,
  `TemporalViabilityScorer`): cada uno es una fórmula fija sobre los datos
  disponibles. Un eje sin dato conocido queda fuera del cálculo (nunca se
  inventa un valor ni se cuenta como cero) — este es el motivo de diseño
  explícito, no un detalle técnico incidental.
- El resultado (`tier`, `fit_score`) es 100% reproducible: la misma entrada
  (mismo `input_hash`) siempre produce la misma evaluación — no hay
  aleatoriedad ni "criterio" del modelo en esta fase.

**Conclusión clave para quien use el sistema:** el modelo de lenguaje
(Gemini) solo interviene para convertir texto libre en hechos puntuales
verificables. La decisión de qué tan interesante es una oportunidad —el
score, el tier, la explicación mostrada— es matemática fija sobre esos
hechos, no un juicio del modelo. Esto es lo que hace que el sistema sea
auditable: cualquier persona puede repetir el cálculo a mano con los mismos
"claims" y llegar al mismo resultado.

## Qué NO hace el sistema (límites explícitos)

- No decide automáticamente si Claesen debe ofertar o no — el score es un
  insumo para que una persona decida (`OpportunityFeedbackService`,
  CLA-418: Bid/No-Bid es una decisión humana registrada, nunca automática).
- No aprende de las decisiones humanas todavía — el feedback se registra
  (relevancia, Bid/No-Bid, Won/Lost) pero el motor de scoring no se
  reentrena ni ajusta pesos automáticamente a partir de él (Fase 3, sin
  implementar).
- No puntúa personas — puntúa licitaciones y organismos compradores. Ver
  el análisis de clasificación de riesgo del propio ticket CLA-442
  (Anexo III del AI Act no aplica hoy).
- La explicación mostrada en el panel (`OpportunityResource`, CLA-418) está
  etiquetada como generada por IA (Art. 50) — quien la lea debe tratarla
  como una explicación automática de un cálculo, no como una garantía.

## Por qué esto no es "verdad absoluta" (para la formación básica)

Tres razones concretas, no genéricas:

1. **La extracción puede fallar** (ver arriba) — un aviso mal redactado o
   ambiguo puede producir un "claim" incorrecto o incompleto pese a la
   validación.
2. **El score refleja solo lo que el sistema conoce hoy** — geografía,
   CPV, plazo, preferencias declaradas. No conoce la relación comercial
   real con un comprador, la carga de trabajo real del equipo, ni matices
   que un humano con contexto sí percibe.
3. **Un tier alto no es garantía de ganar, ni uno bajo de perder** — el
   sistema no tiene (todavía) ningún dato histórico real de Won/Lost
   incorporado al cálculo (ver CLA-416, Contract DNA — investigación de qué
   datos históricos existen, sin conectar al scoring en esta fase).

## Referencias verificadas

- `Modules/Opportunities/Scoring/OpportunityEvaluator.php`,
  `Scoring/Axes/*.php`, `Scoring/Rules/*.php` — motor determinista.
- `Modules/Opportunities/Scoring/Extraction/GeminiNoticeEvidenceExtractor.php`,
  `ClaimsValidator.php`, `ClaimsSchema.php` — único punto de uso de un LLM.
- `openspec/changes/opportunities-scoring-v1/` — diseño original del motor
  (CLA-417), incluye el criterio "eje desconocido sale del cálculo, nunca
  resta ni fabrica un valor".
- CLA-418 (Done) — etiqueta "Generado por IA" en el panel, feedback humano
  explícito por acción, nunca automático.
