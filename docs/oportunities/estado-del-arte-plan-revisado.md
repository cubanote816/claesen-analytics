# Claesen Contract Intelligence — Estado del Arte y Plan Revisado

> **Qué es este documento.** Investigación profunda (agosto 2026) sobre seis frentes: fuentes de datos europeas, document intelligence, cumplimiento normativo, ciencia del ranking con datos escasos, panorama competitivo y stack técnico. No es un resumen de lo ya planeado — es la lista de **qué cambia** en el plan y por qué, con la evidencia detrás.
>
> Documentos relacionados: `plan-implementacion-completo.md` (roadmap y tickets), `fase0-opportunities-module.md` (detalle técnico Fase 0), `estado-arte-ranking-bidnobid.md` (informe completo de ranking/Bid-No-Bid).
>
> **Regla de lectura**: distingo *hecho verificado* de *conjetura*. Donde no pude verificar algo, lo digo — no lo relleno.

---

## 0. Los ocho hallazgos que cambian el plan

Antes del detalle, lo que un lector con prisa necesita saber:

1. **Hay un error de CPV en el plan actual.** Los códigos `34991000`/`34993000` que veníamos arrastrando **no son** la familia correcta para mástiles/columnas de iluminación. La familia real es `34928500/34928510/34928520/34928530`. Falta además `50232100` (mantenimiento de alumbrado público), que es una línea de negocio directa de Claesen. Si construimos los filtros con los códigos equivocados, el sistema pierde oportunidades sin que nadie se entere.

2. **TenderNed publica en OCDS con licencia CC0** — 135.394 licitaciones, 142.660 adjudicaciones, 343.882 entidades, incluyendo ganadores y valores. Existe además un perfil oficial **"OCDS for eForms"** que mapea eForms→OCDS. Consecuencia: **el modelo de datos interno debe alinearse a OCDS**, no inventarse desde cero. Esto cambia las migraciones de OPP-001.

3. **MySQL no sirve para búsqueda vectorial**, ni en 8.4 (no existe el tipo VECTOR) ni en 9.x (la función `DISTANCE()` está restringida a HeatWave/OCI, y no hay índice ANN — es table scan puro). Pero **no hace falta Postgres**: Meilisearch, que ya está en el stack, soporta búsqueda híbrida nativa con embedder REST apuntando a Gemini. Decisión cerrada, sin base de datos nueva.

4. **Para nuestro dominio, BM25 no es un vestigio: es indispensable.** Un embedding denso no distingue de forma fiable `45316100` de `45316110`. La evidencia (benchmark texto+tablas): BM25 solo 0.644 recall@5, denso solo 0.587, híbrido 0.695, híbrido+reranker 0.816. El vocabulario exacto (CPV, normas EN, cifras) exige léxico.

5. **Hay un techo empírico duro en extracción de pliegos.** ContractEval (19 modelos sobre CUAD) da **F1 ≈ 0.64** a los mejores modelos propietarios en identificación de cláusulas. Eso significa que "requisito incierto" tiene que ser una categoría de primera clase del diseño, no un caso residual — y que la revisión humana antes de un Bid/No-Bid no es opcional.

6. **El sesgo de selección es el problema estructural del proyecto, y no lo teníamos identificado.** Solo observamos el resultado de las licitaciones a las que sí nos presentamos. Es el *selective labels problem* (Lakkaraju & Kleinberg, KDD 2017). Sin **exploración deliberada**, el sistema solo aprenderá a confirmar lo que Claesen ya creía, para siempre — con 10 años de historial incluido.

7. **El calendario del AI Act cambió y hay obligaciones vigentes hoy.** El Reglamento (UE) 2026/1744 ("Digital Omnibus on AI"), en vigor desde el 27 de julio de 2026, retrasó el régimen de alto riesgo del Anexo III a diciembre de 2027 — pero el **Art. 50 (transparencia) entró el 2 de agosto de 2026** y el **Art. 4 (alfabetización en IA) está vigente desde febrero de 2025 y sí aplica a Claesen**. Buena noticia: nuestro sistema **no es de alto riesgo** (no evalúa personas físicas).

8. **El hueco competitivo es real y está donde pensábamos.** Ninguna plataforma del mercado cubre bien BE+NL+DE a la vez, y **ninguna** hace Capability Registry, detección de subcontratación, ni aprendizaje sobre el histórico propio. Pero la ingesta de datos alemana sí está comoditizada y comprarla es más barato que construirla.

---

## 1. Fuentes de datos: qué cambia

### 1.1 Corrección de la taxonomía CPV (bloquea OPP-003)

| Estado | Código | Descripción | Nota |
|---|---|---|---|
| ✅ Correcto, mantener | 45316100 | Installation of outdoor illumination equipment | Núcleo |
| ✅ Correcto, mantener | 45316110 | Installation of street lighting equipment | |
| ✅ Correcto, mantener | 45316000 | Installation of illumination and signalling systems | |
| ✅ Correcto, mantener | 45310000 | Electrical installation work | |
| ✅ Correcto, mantener | 31527200 | Exterior lights | |
| 🔄 **Reemplazado (CLA-608, 2026-09-26)** | ~~31000000~~ → **`31500000`** | Lighting equipment and electric lamps | La decisión original era "Correcto, mantener — muy amplio — **usar solo con otros filtros**", y **esos filtros nunca se construyeron** (hallazgo de CLA-608). Al auditarlos se vio que tampoco lo habrían resuelto: un filtro de país deja pasar los avisos alemanes de maquinaria. Auditado en vivo: `31000000` es la división 31 completa y traía transformadores (`31214000`), baterías (`31440000`) y aceleradores de partículas (`31643000`) junto a la iluminación — **347 avisos BE/NL/DE frente a 57** de `31500000`. Mismo intento de iluminación, sin la maquinaria |
| ✅ Correcto, mantener | 45212200 / 45212221 | Construction work for sports facilities / sports ground installations | |
| ⚠️ **Añadir — faltaban** | **34928500** | Street-lighting equipment | Categoría paraguas |
| ⚠️ **Añadir — faltaban** | **34928510** | **Street-lighting columns** | **Mástiles — línea de negocio directa** |
| ⚠️ **Añadir — faltaban** | **34928520 / 34928530** | Lampposts / Street lamps | |
| ⚠️ **Añadir — faltaba** | **50232100** | **Street-lighting maintenance services** | **Mantenimiento — línea de negocio directa** |
| ⚠️ **Añadir** | 45311000 | Electrical wiring and fitting work | Cableado |
| ⚠️ **Añadir** | 45212210…45212230 | Subfamilia deportiva (pista de hielo, piscina, gimnasio, estadio, vestuarios) | Útil para señales pre-tender |
| ✅ **Exclusión confirmada (CLA-608, 2026-09-26)** | 34991000 | "Field operating lights" — orientación militar/operativa, **no** alumbrado deportivo | Medido: aporta **+4** avisos netos en BE/NL/DE desde 2024-01. Mantener fuera |
| ✅ **Medido y NO añadido (CLA-608, 2026-09-26)** | 34993000 | "Road lights" | Trae 92 avisos en mercado y solo 34 se solapan con `34928500` — pero contra el alcance **completo** aporta **+15**. Sustancialmente redundante, como se sospechaba. No justifica otra cláusula |
| ✅ **Medido y NO añadido (CLA-608, 2026-09-26)** | 31213300 / 31214500 / 31214510 / 45314120 | Cuadros eléctricos | `31214500` **vivo** (17 en mercado) y ya en alcance; `45314120` muerto en mercado (0 de 8 mundial) pero ya dentro y sin coste; `31213300` aporta **+14** y `31214510` **+0**. Ninguno se añade |

**Acción**: antes de fijar la taxonomía, una pasada de verificación manual contra `ted.europa.eu/en/simap/cpv` (buscador oficial de la Comisión — es una SPA JS que no se puede verificar automáticamente). Los agregadores de terceros mostraron inconsistencias reales en este rango, así que el CPV oficial es la única fuente que zanja.

**Buena noticia técnica**: el Q&A oficial de los talleres de reutilizadores de TED confirma que la Search API **soporta wildcards en CPV** (`45316*`), así que no hay que enumerar cada hijo a mano.

### 1.2 OCDS como modelo de datos canónico (cambia OPP-001)

Este es el hallazgo con más impacto arquitectónico. En vez de diseñar un esquema propio para `Opportunity`/`Buyer`/`Contract`, alineamos el modelo interno al **Open Contracting Data Standard**:

- **TenderNed ya publica nativamente en OCDS** (prefijo `ocds-1l04xe`, licencia CC0, actualización trimestral, histórico desde 2016) — el conector NL pasa de "parsear un feed" a "ingerir un estándar".
- Existe el perfil oficial **[OCDS for eForms](https://standard.open-contracting.org/profiles/eforms/latest/en/)** que documenta el mapeo campo a campo eForms→OCDS. No hay que inventar el mapper de TED: hay una guía de referencia mantenida por la comunidad Open Contracting.
- El ecosistema europeo se mueve en esa dirección, así que alinearse ahora abarata cada conector futuro.

**No** significa adoptar OCDS al 100% ni renunciar a campos propios (`fit_score`, `Feedback`, `CapabilityRegistryEntry` son de Claesen y no existen en OCDS). Significa que **las entidades que describen el mundo exterior** (tender, award, contract, party/buyer, lot, item) usan nombres, tipos y códigos de OCDS, y las entidades de inteligencia propia se cuelgan de ellas.

### 1.3 Estado real de cada fuente

| Fuente | Verificado | Decisión |
|---|---|---|
| **TED Search API** | Sin autenticación, `POST https://api.ted.europa.eu/v3/notices/search`, expert query con wildcards CPV, JSON. **Sin rate limit publicado** (política de "fair usage" declarada "en preparación" en los talleres oficiales). Bulk XML diario/mensual sin auth. eForms obligatorio desde 25-oct-2023; legacy coexiste. | ✅ Entra. Diseñar el conector asumiendo que el rate limit puede aparecer sin aviso (backoff exponencial desde el día 1). |
| **Campos de award en TED** | ⚠️ **No verificado en fuente primaria.** Nombres como `winner-name`, `total-value` vienen de un blog técnico, no del eForms SDK. | Tarea explícita: validar contra `github.com/OP-TED/eForms-SDK` antes de escribir el mapper. |
| **TenderNed** | ✅ Dataset OCDS CC0, JSON/Excel/CSV, trimestral, 2016→hoy, con adjudicaciones y ganadores. API XML con credenciales bajo petición (`functioneelbeheer@tenderned.nl`). RSS público. | ✅ Entra. Dataset OCDS como base + RSS para frescura. Pedir credenciales API en paralelo (no bloquea). |
| **BOSA (BE)** | Nueva plataforma desde sept-2023 con "una API" — pero **no verificado** si es de lectura pública o solo para eSenders autorizados. Existe un dataset "Bulletin des Adjudications" en data.gov.be que **no pude leer** (bloqueo de acceso, no inexistencia). | ⚠️ **Spike de 1 día antes de construir nada**: verificar manualmente el dataset de data.gov.be y contactar BOSA. La ingesta por email queda como plan B, no como plan A. |
| **Vergabemarktplatz NRW (DE)** | ✅ **API REST gratuita, sin autenticación aparente**: `https://daten.vergabe.nrw.de/rest/evergabe`, XML o JSON por cabecera `Accept`, con `q`, `page`/`size`, `filter`, `sort`, rangos. Doc PDF de 2018 — verificar vigencia. | ✅ **Adelantar a Fase 0**: es la API alemana más barata de integrar y ya está verificada. Solo cubre NRW, pero NRW es el land más poblado y con mucha infraestructura deportiva. |
| **oeffentlichevergabe.de / Datenservice (DE)** | Existencia de "Open-Data-Schnittstelle" ✅ confirmada por título de página oficial de BeschA; endpoint/formato/auth ❌ no verificables (páginas caídas al fetch dos veces). Agrega Bund+Länder+Kommunen en eForms-DE. | Sigue en Fase 1 (OPP-101), pero ahora con URLs concretas que verificar a mano. |
| **DTAD, ibau** | ✅ Confirmado de pago por documento oficial de una IHK alemana ("Kostenpflichtige Informationsquellen"). ibau: 1M+ proyectos, **145 investigadores humanos** + IA. | Fase 2, tras revisión legal (OPP-201). |
| **PPDS (EU Data Space)** | Agrega datos nacionales incluyendo **bajo umbral UE**. Pero **sin API pública documentada verificable** — se presenta como dashboards analíticos. | ❌ No es fuente de ingesta en 2026. Vigilar. |

---

## 2. Arquitectura de búsqueda y extracción: qué cambia

### 2.1 Búsqueda: Meilisearch híbrido, sin base de datos nueva

**MySQL queda descartado para vectores** con evidencia: 8.4 no tiene tipo VECTOR; 9.x lo tiene pero `DISTANCE()` está restringida a HeatWave/MySQL AI (no está en Community ni Commercial), no hay índice ANN (HNSW/IVF), y hay degradación seria documentada por encima de ~100.000 filas. Además 9.x es Innovation Release, no LTS — actualizar significaría abandonar el track de soporte largo.

**Decisión**: Meilisearch híbrido (`semanticRatio`) con REST embedder apuntando a Gemini (mismo proveedor ya integrado). Los embeddings se guardan en MySQL solo como fuente de verdad/auditoría, nunca como mecanismo de búsqueda.

**Detalle de implementación importante**: Laravel Scout **no expone** la configuración de embedders de Meilisearch. Hay que ir por debajo de Scout, con el SDK PHP de Meilisearch o su API REST directamente, al indexar.

**Cuándo reevaluar**: si el volumen pasa de decenas a cientos de miles de documentos, o si hace falta reranking sofisticado que Meilisearch no da. En ese caso, **Qdrant contenido dentro del servicio Python** (no tocando el monolito Laravel) es el candidato natural. No pgvector, y desde luego no "porque el SDK de Laravel lo prefiere".

### 2.2 Retrieval: híbrido obligatorio, no opcional

Dos evidencias que fijan el diseño:

- **Context rot es real**: Adobe Research midió caídas de precisión en razonamiento multi-hop al pasar a 32K tokens — GPT-4o 99%→70%, Claude 3.5 Sonnet 88%→30%, Gemini 2.5 Flash 94%→48%. Meter un pliego de 300 páginas entero en contexto y pedir "extrae todos los requisitos" es la opción con **más** riesgo de error silencioso, no menos.
- **BM25 gana a denso en vocabulario exacto**: recall@5 de 0.644 (BM25) vs 0.587 (denso), 0.695 (híbrido RRF), **0.816 (híbrido + reranker cross-encoder)**, diferencias con p<0.001. Y el 73% de los fallos venían de desajuste de estructura de tabla — exactamente las tablas de requisitos de un pliego.

**Pipeline decidido**: parsing estructurado → chunking → índice híbrido (BM25 + denso) → fusión RRF → reranker cross-encoder multilingüe → LLM con structured output sobre los chunks recuperados.

Sobre embeddings: **BGE-M3** es la recomendación de partida (open-weight, NL/FR/DE/EN, y soporta denso + disperso + multi-vector en el mismo modelo, lo que simplifica el híbrido) — con la ventaja de que al ser self-hostable encaja con la regla de confidencialidad del proyecto. Alternativas comerciales con mejor benchmark: voyage-context-4 o Gemini embedding.

### 2.3 Parsing de PDF: Docling en el servicio Python

Las opciones PHP puras (`smalot/pdfparser` en mantenimiento limitado, sin PDFs cifrados ni formularios; `spatie/pdf-to-text` sobre Poppler) **no manejan tablas, layouts multi-columna ni escaneados**. Un benchmark de terceros da a Docling 97.9% F1 en extracción de tablas y 94.2% en multi-columna, vs 93.4% de Unstructured — a costa de ser más lento (3.2 pág/s) y beneficiarse de GPU.

**Decisión**: Docling en el servicio Python para pliegos; PHP solo para documentos triviales de una página. Antes de comprometerse, correr una prueba con 10-20 pliegos reales de BOSA/TenderNed/NRW — los benchmarks públicos son casi todos auto-publicados por vendors.

**Fallo característico a vigilar**: los VLM leyendo PDFs crudos fallan de forma *silenciosa* — mezclan datos entre secciones produciendo resultados que "parecen correctos". Un requisito de "3 referencias" atribuido a la sección equivocada es exactamente el tipo de error que arruina un Bid/No-Bid.

### 2.4 Extracción y trazabilidad: dos restricciones técnicas concretas

**Restricción 1 — Claude no permite structured outputs y Citations en la misma llamada** (devuelve error 400). Como el proyecto exige trazabilidad campo→página (Regla 32), hay dos patrones posibles:
- (a) dos pasadas: structured output para extraer, luego Citations sobre el chunk para obtener la página;
- (b) una pasada con `evidencia_pagina` + `evidencia_texto_literal` dentro del propio schema, **verificado después de forma determinista** (buscar ese texto literal en el chunk fuente).

Recomiendo **(b) como primera línea y (a) para casos críticos**: es más barato, y la verificación determinista ("¿este texto existe literalmente en esa página?") es más fiable y más rápida que un segundo LLM juzgando.

**Restricción 2 — límites del schema**: máx. 20 tools estrictas, 24 parámetros opcionales, 16 con `anyOf` por request; sin soporte de `pattern`/`minimum`/`maxLength`. Con el modelo de datos rico del proyecto esto **obliga a descomponer la extracción en varias llamadas por entidad**, no un schema monolítico para todo el pliego.

### 2.5 El techo de calidad que hay que asumir

**ContractEval** (19 modelos sobre CUAD, tarea comparable a la nuestra):
- Mejores modelos propietarios: **F1 ≈ 0.64**. No 0.95.
- Mejor open-source (Qwen3 8B thinking): 0.54.
- **El "modo razonamiento" mejora la concisión pero empeora la corrección** — contraintuitivo: para extracción estructurada directa, un modelo sin razonamiento extendido puede ser preferible.
- **Colapso en cláusulas raras** independientemente del modelo — nuestros requisitos infrecuentes (certificaciones atípicas, penalizaciones raras) necesitarán few-shot específico y más revisión humana.
- Los modelos open-source responden "no hay cláusula relacionada" cuando sí la había hasta en 30% de los casos (vs 1-7% en propietarios) — **abstenerse de más también es un fallo medible**.

**Consecuencia de diseño**: "requisito incierto" es una categoría de primera clase con enrutado automático a revisión humana, no un caso residual. Y la métrica de éxito de OPP-103/104 no puede ser "extrae correctamente", tiene que ser "no afirma con confianza algo que no está en el documento".

---

## 3. Ranking y decisión: qué cambia

### 3.1 El sesgo de selección — el hallazgo que faltaba

Este es el problema estructural que el plan no tenía identificado. Es el ***selective labels problem*** formalizado por Lakkaraju & Kleinberg (KDD 2017) en decisiones judiciales: un juez solo observa la reincidencia de los acusados a los que liberó.

Traducido a Claesen: **solo sabemos si ganamos o perdimos las licitaciones donde decidimos Bid.** De las que descartamos, nunca sabremos el contrafactual. Esto no es un problema de algoritmo, es **censura estructural de datos**.

Implicaciones que hay que decir en voz alta:
- Un modelo de "Win Potential" entrenado con Bid→Won/Lost aprende, en el mejor caso, a predecir el resultado *condicionado a que Claesen ya decidió que valía la pena*. No puede decir si algo que siempre se descartó (proyectos pequeños, lejanos) habría sido ganable.
- La técnica académica estándar para atenuarlo es comparar **múltiples decisores con distinto apetito de riesgo** — no aplicable si decide una sola persona o un comité unánime.
- **Sin exploración deliberada, el sistema nunca podrá validar si está descartando buenas oportunidades por error.** Solo será cada vez mejor confirmando el patrón del pasado.

**Cambio concreto al plan**: reservar 1-2 posiciones del ranking semanal para **oportunidades de exploración deliberada** — score medio-bajo pero en un segmento poco representado en el histórico (país nuevo, tipo de comprador nuevo, tamaño distinto) — **etiquetadas visiblemente como tal**, para que management entienda que no es un fallo del sistema sino una apuesta de aprendizaje. Es la mitigación más barata que existe.

### 3.2 Ranking: LLM listwise, no learning-to-rank

Con cero datos etiquetados, la evidencia (linaje RankGPT, EMNLP 2023 Outstanding Paper → RankZephyr → estudio empírico EMNLP Findings 2025) dice:
- Un LLM zero/few-shot en modo **listwise** iguala o supera a rerankers supervisados.
- Es el más **robusto ante queries nunca vistas**: degrada ~8% vs 12% (pointwise) y 15% (pairwise). Esto importa porque cada semana llegan licitaciones nuevas que nadie ha visto.
- Coste/latencia alto por lote, pero para docenas de oportunidades/semana es irrelevante.

**Cuándo pasar a learning-to-rank entrenado**: la literatura de LTR (LETOR, Yahoo! Challenge) se validó con **decenas de miles a millones** de queries etiquetadas. Con ~10 features y 50-200 decisiones/año, Claesen tardaría **años** en un régimen de datos donde un modelo entrenado supere a reglas+LLM. La Fase 3 del plan se mantiene tardía — la evidencia respalda no acelerarla.

**Técnicas para exprimir pocos datos** que sí valen desde ya:
- **Active learning con LLM**: pedir feedback a management prioritariamente en los casos donde el modelo está *menos seguro* (score cerca del umbral), no aleatoriamente. Maximiza información por clic.
- **Weak supervision (Snorkel-style)**: tratar cada `BusinessRule` como una labeling function ruidosa y combinarlas probabilísticamente — además detecta cuándo dos reglas se contradicen.

### 3.3 Scoring: filtro duro antes de la suma ponderada

La suma ponderada actual (25% fit técnico, 15% histórico…) tiene un problema documentado en la literatura MCDA: **compensabilidad**. Una puntuación alta en valor de contrato puede "tapar" una puntuación crítica en elegibilidad. En Bid/No-Bid eso es peligroso: **una certificación obligatoria que Claesen no tiene no debe ser compensable por nada**.

**Cambio concreto**: arquitectura en dos etapas — (1) filtro duro no compensatorio de requisitos eliminatorios; (2) suma ponderada solo sobre lo que pasa el filtro.

Dos añadidos más:
- Etiquetar los pesos explícitamente como **"declarados por gestión, sujetos a revisión — no derivados estadísticamente"**. Con cero datos históricos no hay forma de saber si "fit técnico" pesa realmente más que "relación con el comprador".
- Calcular **intervalos de estabilidad de peso**: cuánto tendrían que cambiar los pesos para invertir el ranking. Si el top-N es estable frente a ±5-10 puntos, el score es robusto; si no, hay que comunicarlo ("este ranking depende mucho de cuánto valoramos X").

Nota adicional: los estudios empíricos de Bid/No-Bid muestran que **la importancia relativa de los factores cambia con el ciclo económico** — pesos fijos permanentes son cada vez menos defendibles con el tiempo.

### 3.4 Win Potential: el techo honesto

El estudio cuantitativo más riguroso encontrado — **913 proyectos públicos de Singapur** (2017-2022), seis algoritmos modernos (XGBoost, CatBoost, RF, Extra Trees, AdaBoost, GB) con variables macroeconómicas de calidad — concluye que el poder predictivo es **"relativamente bajo"** según sus propios autores.

Con 913 casos y buenos índices macro sectoriales. Claesen tendrá decenas al año, en un nicho sin índices macro propios.

**Consecuencia**: no prometer un Win Potential estadísticamente validado en los primeros años. Cuando llegue, la vía correcta con pocos datos es **bayesiano jerárquico con priors informativos** (partial pooling por segmento país × tipo de comprador × tamaño), que produce de forma natural intervalos anchos cuando hay poco dato — justo la propiedad que se necesita para no sobre-prometer.

**Comunicación**: nunca "62%". Siempre *"Win Potential: Medio — basado en 6 de 14 licitaciones similares ganadas"*. Y cuando haya intervalos, comunicarlos como *"en casos parecidos ganamos entre X% e Y% de las veces"* (interpretación frecuentista correcta), no *"este caso tiene X%"*. Un paper de 2025 sobre conformal prediction y decisión humana documenta precisamente que los intervalos conformes se malinterpretan sistemáticamente como certeza por caso cuando son cobertura promedio.

### 3.5 Deduplicación: Splink + LLM solo para casos ambiguos

- **Splink** (Fellegi-Sunter probabilístico) es el estándar coste-eficaz, transparente y escalable de sobra para nuestro volumen.
- **LLM matching** alcanza 98.95% F1 (vs 91.3% de reglas) según el estudio de OpenSanctions Pairs — pero solo merece la pena aplicarlo al **subconjunto que Splink deja en zona gris**.
- Insight metodológico reutilizable: enmarcar el matching como **"detección de conflictos"** (¿hay algún dato que contradiga que sean la misma licitación?) en vez de similitud pura reduce falsos positivos.
- Arquitectura: blocking determinista (país + CPV a 4 dígitos + ventana de fecha ±X + comprador normalizado) → Splink → LLM árbitro en los dudosos → `Opportunity` canónica enlazada a múltiples `OpportunitySource`, **nunca fusión irreversible**.

---

## 4. Cumplimiento normativo: qué hay que hacer

> Investigación normativa, no asesoramiento jurídico. Los puntos marcados requieren validación con abogado antes de producción.

### 4.1 AI Act — estado real hoy

El **Reglamento (UE) 2026/1744 ("Digital Omnibus on AI")**, publicado el 24 de julio y en vigor desde el **27 de julio de 2026**, modificó el calendario. Ya es derecho vigente, no una propuesta.

| Obligación | Estado a hoy |
|---|---|
| Prohibiciones Art. 5 | ✅ Vigente desde feb-2025 |
| **Art. 4 — alfabetización en IA** | ✅ **Vigente desde feb-2025 — aplica a Claesen** |
| Modelos GPAI (Arts. 51-56) | ✅ Vigente desde ago-2025 |
| **Art. 50 — transparencia** | ✅ **Entró el 2 de agosto de 2026, sin retraso** |
| Alto riesgo Anexo III | ⏸ **Retrasado a diciembre de 2027** (era agosto 2026) |

**Nuestro sistema no es de alto riesgo.** El Anexo III cubre 8 categorías cerradas y ninguna aplica: puntuamos licitaciones y organismos compradores, no personas físicas. La categoría 5(b) (solvencia de personas físicas) no aplica porque no evaluamos individuos.

**Punto de vigilancia**: si algún día el sistema puntuara el rendimiento de comerciales internos de Claesen, eso activaría la categoría 4 (empleo) y cambiaría todo. Hoy no es el caso.

**Rol**: Claesen es **deployer**, no provider de los modelos (eso son Anthropic y Google). Matiz: si en Fase 3 se entrena un ranker propio, para ese componente Claesen pasa a ser *provider* de un sistema de IA — sigue siendo riesgo mínimo, pero conviene reevaluar entonces.

**Qué hacer en la práctica** (obligaciones blandas pero exigibles):
- Formación básica documentada para quien use el sistema: qué es un LLM, qué es una alucinación, límites del scoring, por qué no es verdad absoluta.
- Etiquetar en la interfaz que las explicaciones del score son generadas por IA (Art. 50 + coherente con la regla de explicabilidad del proyecto).
- Designar un responsable interno del uso de IA.
- No requiere certificación externa, ni CE marking, ni registro en base de datos UE, ni evaluación de conformidad.

### 4.2 GDPR — lo que sí es obligación firme

Los avisos contienen datos de contacto de funcionarios de compras, y nuestros `Buyer`/`Contact` los almacenarán. Es tratamiento de datos personales, sin excepción.

- **Base legal**: interés legítimo (Art. 6(1)(f)), con **test de balance documentado por escrito**. Juega a favor que son datos publicados por el propio empleador público en contexto profesional; juega en contra enriquecerlos con fuentes adicionales (LinkedIn, registros) más allá del pliego.
- **DPIA**: **probablemente necesaria**. Los criterios WP248 exigen DPIA con 2+ de 9 criterios, y aquí concurren evaluación/scoring, uso innovador de nueva tecnología (LLMs) y posiblemente gran escala. Requiere confirmar contra las listas nacionales de la APD/GBA belga (y AP neerlandesa / DSK alemana si aplica).
- **EDPB Directrices 03/2026 sobre web scraping** (julio 2026, en consulta hasta el 30-oct-2026): el RGPD se aplica siempre, sin excepción por ser datos "públicamente disponibles". Exigen limitación de finalidad, transparencia, minimización y **registro de procedencia y fecha de cada dato extraído**.
- Error común a evitar: "es dato público del sector público, luego no aplica RGPD". La Directiva de Open Data es explícita en que **no reduce** el nivel de protección de datos personales.

### 4.3 Scraping y derecho de bases de datos

- **Contratación pública NO está en la lista de datasets de alto valor** del Reglamento 2023/138 — no hay obligación reforzada de la UE de dar API gratuita. Pero TED ya la da voluntariamente.
- **Excepción TDM (Art. 4 Directiva DSM)**: permite extracción con fines comerciales sobre contenido al que se tenga acceso legal, salvo reserva expresa legible por máquina. Cubre portales oficiales; **no** anula los ToS contractuales de plataformas de pago.
- **Derecho *sui generis* de bases de datos**: este es el riesgo real con agregadores comerciales. `CJEU C-30/14 (Ryanair v PR Aviation)` establece que **el propietario puede restringir el uso por contrato aunque la base de datos no esté protegida** por derecho de autor ni sui generis. `C-762/19 (CV-Online Latvia)` confirma que la extracción sistemática puede infringir.

**Jerarquía de riesgo**: TED muy bajo → portales oficiales bajo → **agregadores comerciales alto** (DTAD, ibau, Bouwberichten: sus ToS típicamente prohíben acceso automatizado *aunque seas cliente de pago*).

### 4.4 Proveedores de IA

- **Anthropic Commercial Terms**: garantía explícita de no entrenar con contenido del cliente vía API. DPA disponible. **Residencia UE no confirmada nativamente** en la API directa.
- **Google Vertex AI**: DPA, residencia UE ("Europe West"), cero retención y no entrenamiento en el marco empresarial — y ofrece modelos Claude además de Gemini.

**Recomendación**: usar **Vertex AI como capa de acceso** a ambos modelos para tener residencia UE contractualmente garantizada, en vez de la API directa de Anthropic. Exigir DPA firmado y confirmación por escrito de no-entrenamiento **antes de enviar el primer pliego real**.

**Nota técnica**: Vertex AI se renombró en 2026 a **"Gemini Enterprise Agent Platform"**. No pude confirmar si el SDK PHP y los endpoints mantienen namespace — **verificar en la consola de Google Cloud del proyecto antes de tocar dependencias**.

### 4.5 NIS2

Probablemente **no aplica** — Claesen no encaja en los sectores del Anexo I/II. Requiere confirmar contra la transposición belga (CCB). Pero las medidas de seguridad del **Art. 32 RGPD sí son obligatorias** independientemente: control de acceso por roles, cifrado en tránsito y reposo, auditoría de accesos, gestión segura de secretos, separación dev/prod, política de retención. Ya están en el plan.

---

## 5. Panorama competitivo: build vs buy

### 5.1 Lo que existe

Ninguna plataforma cubre bien **BE + NL + DE simultáneamente**. Hay especialistas nacionales:

| Herramienta | Cobertura | Precio verificado |
|---|---|---|
| TenderWolf (BE) | BE/NL/LU/FR + TED; **no cubre DE de forma dedicada** | Gratis / 79€ / 149€ mes |
| vergabe.bot (DE) | DE/AT/CH, 299 fuentes incl. municipales, **con API** | 29€ / 79€ mes |
| Vergabepilot (DE) | 300+ portales | Gratis / 60€+ mes |
| Vergabe24 (DE) | DE + Europa | 19-90€ mes |
| Patterno (DE) | 4.500+ portales europeos | 99€ / 499€ / 2.499€ mes |
| Tendium (SE/UE) | Nórdicos/UE | desde 125€ mes |
| DTAD, ibau (DE) | DE profundo, curación humana | No publicado, consultivo |
| Brainial (NL) | NL, extracción de riesgos con citas | No publicado |
| Responsive, AutogenAI | Global enterprise | 299$/usuario/mes — ~30.000$/año |

### 5.2 Lo que NINGUNA hace

Contrastado contra la visión del proyecto:
1. **Capability Registry propio** con estados VERIFIED/UNKNOWN — es dato interno, ningún SaaS multi-cliente puede construirlo.
2. **Detección de subcontratación** dentro de proyectos grandes — confirmado como hueco en todo el ecosistema europeo de licitación pública.
3. **Señales pre-tender de infraestructura deportiva municipal** — ibau/DTAD se acercan, pero con 145 investigadores humanos, no IA, y orientado a construcción general.
4. **Aprendizaje de las decisiones propias** — estructuralmente imposible en un SaaS genérico.
5. **Integración con ERP propio**.
6. **Separación explícita Fit Score vs Win Potential** — casi todas usan un único "match score" opaco.

Además: **ninguna herramienta del mercado ofrece predicción de win probability creíble**. Eso valida la cautela del proyecto — somos más honestos que el mercado, no menos ambiciosos.

### 5.3 La queja universal de los usuarios

Confirmada de forma transversal: **ruido y falsos positivos**. Ejemplos documentados: una alerta para "IT support" no detecta "digital service desk provision"; parámetros amplios generan "cientos de notificaciones diarias" hasta que el personal "deja de leer las alertas"; hay que "hacer clic en cada licitación individualmente para evaluar la relevancia". Incluso el líder enterprise (Responsive) tiene reseñas en G2 reportando "respuestas inexactas" de su propia IA.

**El problema dominante no es encontrar licitaciones. Es encontrar demasiadas irrelevantes, sin trazabilidad de por qué, y sin memoria de las decisiones ya tomadas.** Que es exactamente lo que el diseño de Claesen ataca.

### 5.4 No existe benchmark independiente

Búsqueda específica: **cero estudios académicos o independientes de precision/recall sobre motores de búsqueda de licitaciones**. Solo autopromoción de vendors sin metodología publicada.

**Esto es una oportunidad, no solo un vacío**: si Claesen instrumenta sus propias métricas de precision/recall desde el día uno (usando el feedback de management como ground truth), tendrá algo que nadie en el mercado está midiendo de forma transparente.

### 5.5 Estrategia recomendada: híbrida

> **Comprar la cobertura de datos alemana. Construir toda la capa de inteligencia.**

- **Comprar**: cobertura DE vía vergabe.bot (29-79€/mes, con API) o similar — replicar 299 fuentes municipales alemanas con conectores propios es un pozo sin fondo de mantenimiento. Coste estimado total de capa de datos: **2.000-6.000€/año**, una fracción del coste de ingeniería equivalente.
- **Construir**: todo lo de §5.2, que es exactamente donde está la ventaja competitiva y donde ningún dinero compra una solución.
- **Gratis**: TED, TenderNed OCDS y NRW ya cubren mucho sin coste.

**Riesgo a vigilar**: verificar ToS antes de construir pipelines sobre cualquier fuente de pago (ver §4.3).

---

## 6. Stack: decisiones cerradas

| Decisión | Resolución | Razón |
|---|---|---|
| Base de datos vectorial | **Meilisearch híbrido**, sin BD nueva | MySQL no sirve; Qdrant solo si crece 10x, y contenido en el servicio Python |
| Capa LLM en Laravel | Evaluar **`laravel/ai`** (SDK oficial de primera parte): structured outputs con JsonSchema fluido, streaming, tool calling, failover multi-proveedor, Gemini + Anthropic | Es soporte de primera parte y trae testing de fábrica. ⚠️ Paquete muy reciente — fijar bien el constraint de composer y revisar breaking changes |
| Embeddings/RAG pesado | Servicio **Python/FastAPI** | El ecosistema PHP ha mejorado pero Python sigue más maduro (Docling, chunking, batch) |
| Testing de IA | `Http::fake()` para unit tests + **`pest-plugin-evals`** para evals reales | Los evals corren solo con `pest --evals`, fuera del CI normal → sin coste ni llamadas en cada push. Aserciones deterministas (`toHaveToolCalls`, `toFollowTrajectory`) y con juez LLM |
| Colas | `RateLimited` + `WithoutOverlapping` + idempotencia con cache locks; Horizon para observabilidad | Patrones estándar; el doble dispatch es un riesgo real de producción |
| Observabilidad LLM | **Langfuse self-hosted vía OTLP** | Laravel puede emitir spans OpenTelemetry directamente sin SDK Python intermedio |
| Ingesta de email (BOSA plan B) | **Microsoft Graph con polling programado**, no webhooks | Ya usan Azure OAuth. Los webhooks de Graph expiran (~7 días), exigen endpoint público HTTPS y una llamada GET secundaria por notificación |
| Parsing PDF | **Docling** en Python; PHP solo para triviales | `smalot/pdfparser` en mantenimiento limitado y sin tablas/escaneados |

### Coste de LLM: irrelevante

Para ~1.000 documentos/mes de ~3.000 tokens input + 300 output:
- Gemini 3.7 Flash: **≈ $3,40/mes**
- Claude Sonnet 5 vía Vertex: **≈ $9,00/mes**
- Con batch prediction (50% descuento): la mitad — y encaja perfectamente con ingesta asíncrona por colas.

**El coste de LLM no es una variable de decisión.** El coste real es el tiempo de ingeniería. Esto libera para elegir el mejor modelo por calidad, no por precio.

---

## 7. Qué cambia en los tickets

### Fase 0 — cambios a tickets existentes

| Ticket | Cambio |
|---|---|
| **OPP-001** (CLA-410) | **Alinear el modelo de datos a OCDS** para las entidades del mundo exterior (tender/award/party/lot). Añadir campo de posición mostrada en el ranking (para auditar sesgo más adelante). |
| **OPP-003** (CLA-412) | **Corregir taxonomía CPV** (§1.1). Usar wildcards (`45316*`). Backoff exponencial desde el día 1 (no hay rate limit publicado, puede aparecer). **Validar campos de award contra el eForms SDK oficial** antes de escribir el mapper. |
| **OPP-004** (CLA-413) | Cambiar de "parsear RSS" a **ingerir el dataset OCDS CC0** + RSS para frescura. Pedir credenciales de la API XML en paralelo. |
| **OPP-005** (CLA-414) | **Añadir spike previo**: verificar el dataset "Bulletin des Adjudications" en data.gov.be y contactar BOSA sobre su API antes de construir la ingesta por email. Email pasa a ser plan B. |
| **OPP-006** (CLA-417) | **Filtro duro no compensatorio antes de la suma ponderada.** Ranking listwise con LLM, no scoring pointwise aislado. Etiquetar pesos como "declarados por gestión". Añadir intervalos de estabilidad de peso. |
| **OPP-007** (CLA-418) | Añadir **slots de exploración deliberada** visiblemente etiquetados. Etiquetar en la UI que las explicaciones son generadas por IA (Art. 50). Registrar posición mostrada. |
| **OPP-010** (CLA-416) | Sin cambios de alcance, pero el modelo `Contract` debe alinearse a OCDS. |

### Fase 0 — tickets nuevos

- **OPP-011 · Conector Vergabemarktplatz NRW** — API REST gratuita ya verificada; adelanta cobertura alemana real a Fase 0 por muy poco esfuerzo.
- **OPP-012 · Base de cumplimiento normativo** — test de interés legítimo por escrito, evaluación de necesidad de DPIA, DPA con Google/Vertex firmado, formación Art. 4 documentada, etiquetado Art. 50 en la UI.
- **OPP-013 · Instrumentación de precision/recall desde el día 1** — el feedback de management como ground truth. Nadie en el mercado lo mide; es una ventaja real y barata.

### Fase 1 — cambios

| Ticket | Cambio |
|---|---|
| **OPP-101** (CLA-420) | Ahora con URLs concretas que verificar a mano (bescha.bund.de Open-Data-Schnittstelle, oeffentlichevergabe.de/Open-Data-Richtlinie). |
| **OPP-103** (CLA-421) | Pipeline concreto: Docling → chunking → híbrido BM25+BGE-M3 → RRF → reranker → structured output. **No** meter el PDF entero en contexto. Trazabilidad con verificación determinista del texto citado. Asumir techo F1≈0.64. |
| **OPP-104** (CLA-427) | "Requisito incierto" como categoría de primera clase con enrutado a revisión humana. |
| **OPP-105/106** (CLA-422/423) | Deduplicación con **Splink** + LLM solo en casos ambiguos. |
| **OPP-107** (CLA-424) | Reformular: la decisión ya está tomada (Meilisearch). El spike pasa a ser "¿aguanta Meilisearch o hace falta Qdrant?", con criterio de volumen. |
| **OPP-108** (CLA-425) | Concretar: **golden dataset de 30-50 pliegos reales anotados a mano**, con diversidad deliberada NL/FR/DE/EN, anotando valor esperado *y* página de evidencia esperada, e incluyendo casos donde la respuesta correcta es "no aplica". |

### Fase 3/4 — cambios

- **OPP-302** (CLA-434): añadir active learning (pedir feedback donde el modelo está menos seguro) y weak supervision sobre las `BusinessRule`.
- **OPP-401/402** (CLA-437/438): reformular el Win Potential como **bayesiano jerárquico con priors informativos**, comunicado en bandas cualitativas ancladas en conteos. Nunca un porcentaje desnudo.

---

## 8. Lo que este trabajo NO resuelve

Honestidad sobre los límites de esta investigación:

- **Campos de award de TED**: no verificados en fuente primaria. Hay que mirar el eForms SDK.
- **BOSA**: sigue siendo la fuente más opaca. Requiere verificación manual y probablemente una llamada.
- **oeffentlichevergabe.de**: sé que la Open-Data-Schnittstelle existe; no sé su endpoint ni sus condiciones.
- **CPV de cuadros eléctricos**: fuentes de terceros discrepan. Requiere el CPV oficial.
- **Vertex AI / Gemini Enterprise Agent Platform**: impacto del rebranding en el SDK PHP no confirmado.
- **`laravel/ai`**: versión estable y nivel de breaking changes no verificados.
- **Necesidad exacta de DPIA, aplicabilidad de NIS2, redacción final del DPA**: requieren abogado, no investigación técnica.
- **Precios de Google Cloud**: tomados de una fuente que cita la página oficial, no verificados dígito a dígito contra la consola de facturación.

Ninguno de estos bloquea empezar por CLA-410. Todos deben resolverse antes del ticket que dependa de ellos.

---

*Documento vivo — agosto 2026. Se actualiza al cerrar cada verificación pendiente de la sección 8.*
