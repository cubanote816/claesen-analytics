# Estado del arte: ranking de oportunidades y Bid/No-Bid con datos escasos

**Fecha:** agosto de 2026
**Contexto:** Claesen (PYME belga, iluminación deportiva) — cero datos etiquetados al inicio, acumulando decenas/pocas centenas de decisiones/año.

---

## Resumen ejecutivo

Con los volúmenes de datos que Claesen va a generar (decenas a un par de cientos de decisiones/año, y muchísimos menos resultados Won/Lost reales), **ningún modelo de machine learning entrenado — de ranking o de probabilidad de ganar — es viable como motor principal en los primeros 1–3 años**. La evidencia empírica en construcción muestra que incluso con **913 proyectos** (Singapur, ML de última generación: XGBoost, CatBoost, Random Forest) el poder predictivo de "cuántos licitadores/ganará" es *bajo* — los propios autores lo describen como "relativamente bajo" ([Emerald, Predicting the number of bidders](https://www.emerald.com/ci/article/25/7/158/1267090/Predicting-the-number-of-bidders-in-construction)). Con 50–300 casos/año la señal estadística es aún más débil. Esto **no es un problema de falta de esfuerzo de ingeniería, es un límite estadístico duro**: hay que decirlo explícitamente a la dirección.

Lo que sí es viable desde el día uno y está respaldado por evidencia sólida (2023-2026):
- **Reglas explícitas + LLM-as-ranker (zero/few-shot) + similitud por embeddings** con los pocos casos históricos de Claesen como "positivos ancla".
- **Scoring explicable multi-criterio** (ya adoptado en el plan del proyecto) — con pesos declarados como *hipótesis*, no como verdad estadística, y sujetos a análisis de sensibilidad.
- **Deduplicación de licitaciones** entre portales: los enfoques de blocking + fuzzy matching + embeddings (Splink/Zingg/dedupe) siguen siendo el estándar coste-eficaz; LLM-matching solo cuando el volumen y presupuesto lo justifican.
- **Calibración e incertidumbre**: aplicable solo una vez haya decenas de resultados Won/Lost; conformal prediction y Platt/isotónica dan garantías **estadísticas**, no epistémicas — no resuelven la falta de datos, la hacen visible.

Lo que **NO se puede prometer honestamente**:
- Una "probabilidad de ganar" calibrada y fiable con <100-200 resultados Won/Lost reales.
- Un modelo de ranking entrenado (learning-to-rank clásico) que supere a reglas+LLM con los volúmenes de Claesen — la literatura de LTR se construyó y valida sobre miles-millones de queries etiquetadas (LETOR, Yahoo! Challenge).
- Corrección real del sesgo de selección (solo vemos el resultado de lo que ofertamos) sin datos de licitaciones donde se decidió "No Bid" — es un problema de *datos censurados* estructural, no solo de modelo.
- Diversidad/exploración "inteligente" sin arriesgar deliberadamente mostrar algo de lo que el sistema aún no está seguro — la única forma de aprender sobre nichos nuevos es exponerlos.

---

## 1. Ranking con datos escasos / cold start

### 1.1 LLM-as-a-ranker: evidencia de calidad

La línea que arrancó con **RankGPT** (Sun et al., *"Is ChatGPT Good at Search? Investigating LLMs as Re-Ranking Agents"*, EMNLP 2023 Outstanding Paper — [GitHub](https://github.com/sunnweiwei/RankGPT), [ResearchGate](https://www.researchgate.net/publication/370127011_Is_ChatGPT_Good_at_Search_Investigating_Large_Language_Models_as_Re-Ranking_Agent)) demostró que un LLM general, sin ningún fine-tuning ni datos de entrenamiento específicos del dominio, reordenando listas de candidatos en modo *listwise* (progresivo, ventana deslizante), **iguala o supera a rerankers supervisados de última generación** en benchmarks TREC-DL/BEIR. Sucesores directos:

- **RankZephyr / Rank-without-GPT** (Pradeep et al., [arXiv:2312.02724](https://arxiv.org/abs/2312.02724)): destilan la capacidad de ranking de GPT-4 en modelos abiertos de 7B, manteniendo la mayor parte de la calidad sin depender de una API cerrada.
- **"How Good are LLM-based Rerankers? An Empirical Analysis..."** (EMNLP Findings 2025, [arXiv:2508.16757](https://arxiv.org/pdf/2508.16757)) es el estudio más relevante para nuestro caso porque prueba **generalización a queries nunca vistas** (dataset "FutureQueryEval", queries desde abril de 2025):
  - Los métodos **listwise** (tipo RankGPT) son los más robustos: caída de solo ~8% de nDCG en queries nuevas frente a ~12% (pointwise) y ~15% (pairwise).
  - En benchmarks estándar (con posible solapamiento con datos de entrenamiento del LLM) el listwise con GPT-4 llega a nDCG@10 = 75.6, superando a rerankers pointwise entrenados como MonoT5-3B (71.8).
  - **Punto crítico para Claesen**: en benchmarks *reales y no vistos* todos los métodos degradan 5-15%, y esa es precisamente la situación de licitaciones nuevas cada semana — es la mejor evidencia disponible de que un LLM zero-shot como ranker es razonable, pero no infalible, y hay que auditar su salida.
  - Coste/latencia: listwise (GPT-4) es caro y lento (cientos de segundos por lote); para un flujo de docenas de oportunidades/semana esto es perfectamente asumible.

Otros trabajos relevantes:
- **"Zero-Shot Reranking with LLMs and Precomputed Ranking Features"** (SIGIR 2025, [ACM](https://dl.acm.org/doi/10.1145/3726302.3730119)) explora combinar reglas/features clásicos con reranking LLM — exactamente el híbrido "reglas + LLM" que recomienda este informe.
- **"Attention in LLMs Yields Efficient Zero-Shot Re-Rankers"** ([OpenReview](https://openreview.net/forum?id=yzloNYH3QN)) muestra que se puede extraer una señal de ranking barata directamente de los pesos de atención sin generar texto, útil si el coste de listwise se vuelve un problema.
- Encuesta reciente: **"Large Language Models for Reranking: A Survey"** (nov. 2025, [TechRxiv](https://www.techrxiv.org/doi/pdf/10.36227/techrxiv.176300630.01740917/v1)) — mapa completo pointwise/pairwise/listwise + agentic reranking.

**Conclusión práctica**: para Claesen, un ranker **listwise LLM (zero/few-shot)** alimentado con:
1. reglas duras (país, CPV, valor mínimo/máximo — las `BusinessRule` del data model),
2. features estructuradas (fit geográfico, valor, plazo),
3. los pocos casos históricos de Claesen como ejemplos de "qué es relevante" (few-shot, no fine-tuning),

es el estado del arte defendible en 2026 para el volumen de Claesen, y es lo que ya recomienda el Core Principle del proyecto ("no es solo keywords").

### 1.2 Cuándo pasar a Learning-to-Rank entrenado: ¿cuántos datos hacen falta realmente?

La literatura de LTR clásica (RankNet/LambdaMART, Burges et al., [ICML 2015](https://icml.cc/Conferences/2015/wp-content/uploads/2015/06/icml_ranking.pdf); benchmark **LETOR** de Microsoft, [PDF](https://www.microsoft.com/en-us/research/wp-content/uploads/2016/08/letor3.pdf); **Yahoo! Learning to Rank Challenge**, [Chapelle & Chang 2011](https://proceedings.mlr.press/v14/chapelle11a/chapelle11a.pdf)) se construyó y valida sobre **decenas de miles a millones de queries** etiquetadas con miles de documentos por query. No existe un número mágico universal de "N ejemplos mínimos", pero:

- El estudio **"Understanding Bias and Variance of Learning-to-Rank Algorithms: An Empirical Framework"** ([Tandfonline 2021](https://www.tandfonline.com/doi/full/10.1080/08839514.2021.2009164)) confirma el patrón estándar de ML: con pocos datos los modelos de LTR (LambdaMART, RankNet) tienen **alta varianza** — el ranking aprendido cambia mucho entre re-muestreos — y solo se estabiliza con conjuntos de entrenamiento sustancialmente mayores que decenas o cientos de ejemplos.
- La regla heurística ampliamente citada en la práctica de ML aplicado (no hay consenso teórico único, pero converge en varias fuentes de bias-variance): se necesitan del orden de **decenas de ejemplos por parámetro/feature** para que un modelo supervisado generalice de forma estable. Con ~10 features de scoring y 50-200 casos/año, Claesen tardaría **años** en alcanzar un régimen de datos donde un modelo de ranking entrenado supere de forma fiable a reglas+LLM.
- Consenso práctico de la industria (recsys/search): por debajo de ~1,000-10,000 interacciones etiquetadas, los equipos de producción usan reglas + heurísticas + reranking por LLM/embeddings, no LTR entrenado — coherente con lo anterior.

**Recomendación concreta**: no intentar entrenar un ranker propio antes de tener del orden de **varios cientos a un par de miles de decisiones etiquetadas** (viewed/interesting/bid/won-lost combinadas, no solo Won/Lost), y aun así empezar por modelos simples y muy regularizados (regresión logística/GBM poco profundo) antes que arquitecturas complejas. Esto encaja con la Fase 3 ("Learning-to-rank usando decisiones acumuladas") que ya define el plan del proyecto — la evidencia respalda mantenerla como fase tardía, no acelerarla.

### 1.3 Exprimir pocos datos: active learning, weak supervision, aumento con LLM

- **Active learning + LLM**: *"ActiveLLM: LLM-Based Active Learning for Textual Few-Shot Scenarios"* ([TACL, MIT Press](https://doi.org/10.1162/TACL.a.63)) y la encuesta *"A Survey of LLM-based Active Learning"* ([ACL 2025](https://aclanthology.org/2025.acl-long.708.pdf)) muestran que usar un LLM para **seleccionar qué pocos casos merece la pena que un humano etiquete** (en vez de etiquetar aleatoriamente) acelera la construcción de un dataset útil. Aplicable directamente: en vez de pedir a la dirección feedback en todo, priorizar los casos donde el LLM está *menos seguro* (score cerca del umbral) para pedir feedback humano — maximiza la información por cada clic de management.
- **Weak supervision / Snorkel-style** ([Ratner et al., arXiv:1711.10160](https://arxiv.org/pdf/1711.10160); [Snorkel AI docs](https://docs.snorkel.ai/docs/25.4/user-guide/intro/active-learning-weak-supervision/)): combinar varias "labeling functions" heurísticas y ruidosas (reglas de negocio, presencia de CPV típicos, coincidencia con clientes históricos) en un modelo probabilístico que las pondera automáticamente, generando etiquetas "blandas" para entrenar un clasificador sin etiquetado manual masivo. Encaja de forma natural con las `BusinessRule` + reglas del sistema Claesen: cada regla explícita puede tratarse como labeling function, y Snorkel-style permite además detectar cuándo dos reglas se contradicen.
- **Meta-learning few-shot para cold start** en recomendación (*"Content-Aware Few-Shot Meta-Learning for Cold-Start Recommendation"*, [PMC](https://pmc.ncbi.nlm.nih.gov/articles/PMC11397954/)) confirma la misma idea desde recsys: con pocos ejemplos por "usuario" (aquí, por tipo de oportunidad), meta-learning y similitud por contenido superan a modelos entrenados desde cero.
- **Aumento con LLM**: generar ejemplos sintéticos "razonados" (p. ej., pedir al LLM que explique por qué un caso pasado fue relevante y usar esa explicación como feature textual para pocos-shot) es una práctica emergente pero con menos evidencia consolidada — usarla como apoyo, no como sustituto de casos reales.

**Límite honesto**: ninguna de estas técnicas *crea* información que no existe. Compensan la escasez de etiquetas explícitas extrayendo más señal de las reglas de negocio y del conocimiento ya codificado (capability registry, DNA de Claesen), pero no sustituyen la necesidad de ir acumulando feedback real, y con pocos datos seguirán siendo ruidosas — hay que comunicar sus scores con intervalos amplios, no como certezas.

---

## 2. Feedback implícito y sesgos

### 2.1 Position bias y counterfactual/unbiased Learning-to-Rank

La línea de **Unbiased LTR** (Joachims, Swaminathan, Schnabel — *"Unbiased Learning-to-Rank with Biased Feedback"*, [Cornell PDF](https://www.cs.cornell.edu/people/tj/publications/joachims_etal_17a.pdf); tutorial WWW2020 *"Unbiased Learning to Rank: Counterfactual and Online Approaches"*, [ILPS](https://ilps.github.io/webconf2020-tutorial-unbiased-ltr/WWW2020handout.pdf)) es el marco estándar: los clics/interacciones en una posición alta del ranking están sesgados porque el usuario ve más lo que ya está arriba. La corrección estándar es **Inverse Propensity Scoring (IPS)**: ponderar cada observación por la inversa de la probabilidad de haber sido vista en esa posición.

- Limitación documentada: *"When Inverse Propensity Scoring does not Work: Affine Corrections for Unbiased LTR"* ([arXiv:2008.10242](https://arxiv.org/abs/2008.10242)) muestra que IPS estándar falla cuando el modelo de propensión está mal especificado — con pocos datos, estimar bien las propensiones es en sí mismo difícil, lo que puede introducir más varianza de la que corrige.
- Papers más recientes (2025) sobre *"Counterfactual Risk Minimization with IPS-Weighted BPR"* ([arXiv:2509.00333](https://arxiv.org/abs/2509.00333)) y *"Towards Two-Stage Counterfactual LTR"* ([arXiv:2506.20854](https://arxiv.org/html/2506.20854)) siguen refinando esto, pero todos asumen volúmenes de interacción sustanciales (miles de sesiones) para estimar propensiones de forma estable.

**Para Claesen**: con pocas decenas de "vistas" y aún menos "bids" al año, IPS clásico **no es aplicable de forma fiable** — la propensión estimada tendría un error mayor que el sesgo que intenta corregir. Lo pragmático a corto plazo es más simple: registrar la posición en la que se mostró cada oportunidad (para poder auditar el sesgo más adelante) y no usar el "no fue vista/interesante" como señal negativa fuerte (esto ya está bien resuelto por el peso de feedback del proyecto: *Viewed = señal muy débil*).

### 2.2 El problema central: sesgo de selección — solo vemos resultados de lo que ofertamos

Esto es exactamente el **"selective labels problem"**, formalizado por Lakkaraju, Kleinberg et al. en el contexto de decisiones judiciales (jueces solo observan reincidencia de acusados que liberaron) — *"The Selective Labels Problem: Evaluating Algorithmic Predictions in the Presence of Unobservables"* (KDD 2017, [PDF](https://cs.stanford.edu/people/jure/pubs/bail-qje17.pdf), [KDD](https://www.kdd.org/kdd2017/papers/view/the-selective-labels-problem-evaluating-algorithmic-predictions-in-the-pres)), con trabajo de seguimiento reciente: *"Learning with Selectively Labeled Data from Multiple Decision-makers"* ([arXiv:2306.07566](https://arxiv.org/html/2306.07566v3)) y *"Advancing evaluation of AI systems when humans make the decisions"* (PNAS 2025, [PMC](https://pmc.ncbi.nlm.nih.gov/articles/PMC12745701/)).

El paralelismo es exacto: Claesen solo sabe si "gana o pierde" en las licitaciones donde decidió **Bid**; de las que descartó (No Bid) nunca sabremos el contrafactual (¿la habría ganado?). Esto es **censura estructural de datos**, análoga a Heckman selection y a modelos de "regret" en bandits con feedback parcial.

Implicaciones prácticas y honestas:
- **Un modelo de "Win Potential" entrenado solo con Bid→Won/Lost aprenderá, en el mejor de los casos, a predecir el resultado condicionado a que Claesen ya decidió que la oportunidad merecía la pena** — no puede decir de forma fiable si algo que siempre se descartó (p. ej. proyectos pequeños o lejanos) habría sido ganable. Es un sesgo estructural, no corregible solo con más algoritmo.
- La técnica académica estándar para atenuarlo (no eliminarlo) es el **contraste de múltiples decisores** (comparar el comportamiento de management members con distinto apetito de riesgo, como hace Lakkaraju con jueces de distinta severidad) — en Claesen esto requeriría que distintas personas tomen decisiones Bid/No-Bid de forma algo independiente, para poder inferir contrafactuales por comparación. Con una sola persona/comité decisor esto no es aplicable.
- Alternativa más realista a corto plazo: **muestreo deliberado de "exploración"** — de vez en cuando (con presupuesto y riesgo controlados) ofertar en un caso marginal que el sistema habría descartado, solo para generar señal contrafactual. Esto convierte el problema en un problema de bandits (sección 2.3).

**Mensaje claro para la dirección**: sin exploración deliberada, el sistema *nunca* podrá validar si está descartando buenas oportunidades por error — solo puede volverse cada vez mejor confirmando el patrón de lo que ya se decidió pursuit en el pasado. Esto hay que decirlo explícitamente, no dejarlo implícito.

### 2.3 Exploración vs explotación: bandits y diversidad

- Recurso de referencia práctico: **"Bandits for Recommender Systems"** (Eugene Yan, [eugeneyan.com](https://eugeneyan.com/writing/bandits/)) y **"Exploration vs. Exploitation in Recommendation Systems"** ([Shaped.ai](https://www.shaped.ai/blog/explore-vs-exploit)) — resumen accesible de epsilon-greedy, UCB, Thompson sampling aplicados a recomendación.
- Evidencia reciente y crítica: **"Exploitation Over Exploration: Unmasking the Bias in Linear Bandit Recommender Offline Evaluation"** (RecSys 2025, [ACM](https://dl.acm.org/doi/10.1145/3705328.3748166), [arXiv:2507.18756](https://arxiv.org/abs/2507.18756), [código](https://github.com/UFSCar-LaSID/exploit-over-explore)) — muestra que las evaluaciones offline de bandits **sobreestiman sistemáticamente cuánto explora un algoritmo** en producción; sin datos de intervención real es difícil saber si un sistema realmente está descubriendo nichos o solo parece hacerlo.
- Diversidad en ranking / anti-filter-bubble: Google's re-ranking guide ([Google Developers](https://developers.google.com/machine-learning/recommendation/dnn/re-ranking)) y la encuesta **"Fairness and Diversity in Recommender Systems: A Survey"** ([arXiv:2307.04644](https://arxiv.org/pdf/2307.04644)) — técnicas como Maximal Marginal Relevance (MMR) o slot reservado para "exploración" en el top-N son estándar y de bajo coste de implementar.

**Recomendación concreta y barata para Claesen**: reservar explícitamente 1-2 posiciones del ranking semanal para oportunidades de "exploración deliberada" — casos con score medio-bajo pero en un segmento poco representado en el histórico (nuevo país, nuevo tipo de comprador, nuevo tamaño de contrato) — etiquetadas visiblemente como tal para que management entienda que no es un error del sistema sino una apuesta deliberada de aprendizaje. Es la única forma barata de mitigar el sesgo de selección de la sección 2.2 sin necesitar bandits sofisticados.

---

## 3. Bid/No-Bid y win probability en construcción/contratación

### 3.1 Literatura clásica: modelo de Friedman y sucesores

El modelo de Friedman (1956) para estimar la probabilidad de ganar en función del margen sobre coste, asumiendo distribución log-normal de las ofertas competidoras, es el punto de partida histórico de toda esta literatura. Es importante saber que:

- **"Friedman's Bidding Model: Errors and Corrections"** (JCEM, [ASCE](https://ascelibrary.org/doi/10.1061/%28ASCE%29CO.1943-7862.0001695), copia en [ResearchGate](https://www.researchgate.net/publication/336185073_Friedman's_Bidding_Model_Errors_and_Corrections)) identifica **errores matemáticos en la formulación original ampliamente citada durante décadas** — un recordatorio de que incluso modelos "clásicos" y muy citados en construcción tienen fallos que pasaron desapercibidos durante mucho tiempo; adoptar literatura antigua sin escrutinio es arriesgado.
- Sucesores/variantes: **Ackoff & Sasieni**, **Gates model**, comparados en *"Bidding Models Analysis on Ship Repair Projects"* ([ResearchGate](https://www.researchgate.net/publication/353736265_Bidding_Models_Analysis_on_Ship_Repair_Projects_Friedman_and_Ackoff_Sasieni_Models)). Todos estos modelos requieren **conocer o estimar la distribución de ofertas de los competidores** — dato que Claesen normalmente no tiene salvo en licitaciones públicas donde se publican los precios de todos los oferentes (relevante para TED/BOSA/TenderNed, donde sí suele haber histórico público de adjudicaciones — ver sección de Buyer/Competitor Intelligence del propio proyecto).

### 3.2 Factores que predicen Bid/No-Bid (encuestas empíricas)

Varios estudios recientes de encuesta a contratistas identifican consistentemente factores similares:

- **"Exploring Bid/No-Bid Decision Factors of Construction Contractors for Building and Infrastructure Projects"** (2024, [MDPI Buildings](https://www.mdpi.com/2075-5309/14/10/3114)): 112 respuestas, RII + análisis factorial exploratorio. Top-5 factores: capacidad de pago del cliente, claridad del alcance, cash-flow del proyecto, necesidad de trabajo (carga de trabajo actual), disponibilidad de mano de obra cualificada. 6 grupos de factores explican 62.6% de la varianza. **No reporta precisión predictiva** — es un estudio descriptivo de importancia percibida, no un modelo validado.
- **"Will Bid/No-Bid Decision Factors Be Different in Economic Downturns? A Chinese Study"** ([ResearchGate](https://www.researchgate.net/publication/339838432_Will_BidNo-Bid_Decision_Factors_for_Construction_Projects_Be_Different_in_Economic_Downturns_A_Chinese_Study)) y **"Risk perception and propensity in bid/no-bid decision-making"** ([ResearchGate](https://www.researchgate.net/publication/271711806_Risk_perception_and_propensity_in_bidno-bid_decision-making_of_construction_projects)) confirman que los factores no son estáticos — cambian con el ciclo económico, lo que es un argumento adicional contra "pesos fijos para siempre" (ver sección 5).
- **"Classification model for bid/no-bid decision in construction projects"** ([ResearchGate](https://www.researchgate.net/publication/353483459_Classification_model_for_bidno-bid_decision_in_construction_projects)) y **"Bidding Decision-Support Model...Projection Pursuit Learning"** ([ASCE JCEM](https://ascelibrary.org/doi/abs/10.1061/(ASCE)CO.1943-7862.0002062)) son ejemplos de intentos de modelo formal — típicamente entrenados y validados con **decenas a bajos cientos** de casos históricos de una empresa concreta, con métricas de precisión que rara vez superan el 75-85% de acierto en clasificación binaria simple (bid/no-bid), y que generalizan mal fuera de la empresa/mercado donde se entrenaron.

### 3.3 ML moderno para predecir resultados de licitación: la evidencia cuantitativa más dura

El estudio más riguroso encontrado y directamente relevante: **"Predicting the number of bidders in construction competitive bidding using explainable machine learning models"** ([Emerald, Construction Innovation 2024](https://www.emerald.com/ci/article/25/7/158/1267090/Predicting-the-number-of-bidders-in-construction)):

- **913 proyectos públicos de Singapur** (2017-2022), 6 algoritmos modernos (AdaBoost, Extra Trees, Gradient Boosting, Random Forest, CatBoost, XGBoost) + regresión lineal como baseline.
- XGBoost ganó, con R² "el doble" que la regresión lineal — pero los propios autores describen el poder predictivo global como **"relativamente bajo"**, con correlaciones bajas entre variables y el target.
- Esto es con **913 casos** y variables macroeconómicas de calidad (índice de precios de licitación, tendencias trimestrales). Con las decenas/pocas centenas de casos/año de Claesen (y sin ese tipo de índices macro sectoriales para iluminación deportiva de nicho), **es extremadamente improbable lograr siquiera esa señal débil**.

**Conclusión cuantitativa honesta**: la propia literatura de ML aplicado a construcción, en su mejor caso publicado (913 proyectos, features macro de calidad), obtiene un poder predictivo bajo. Esto establece un techo realista de expectativas: Claesen no debe prometer un "Win Potential" estadísticamente validado en los primeros años — como bien anticipa la sección 16 de las instrucciones del proyecto ("no presentar como probabilidad estadística de ganar hasta que exista un modelo validado").

### 3.4 Modelos que funcionan (mejor) con pocos datos: Bayes jerárquico y priors informativos

No se encontró literatura específica de "modelo bayesiano jerárquico para win probability en construcción" — es un hueco de investigación aplicada. Pero el marco general de **modelado bayesiano jerárquico con priors informativos** es la vía estándar en estadística aplicada para "pocos datos por grupo, muchos grupos relacionados" (ver introducción general en *Bayesian Hierarchical Modeling*, [Bayesball](https://bayesball.github.io/BOOK/bayesian-hierarchical-modeling.html)) y es directamente trasladable:

- **Idea aplicable a Claesen**: en vez de estimar una "probabilidad de ganar" única y global con 20-50 resultados Won/Lost al año, modelar jerárquicamente por segmento (país × tipo de comprador × tamaño de contrato), con **partial pooling** — cada segmento "toma prestada" fuerza estadística de los demás en vez de estimarse de forma aislada, y el prior puede fijarse manualmente al principio (p. ej., basado en el juicio de gestión: "solemos ganar ~30% de lo que ofertamos") hasta que haya suficiente evidencia propia para desplazarlo (shrinkage). Esto da estimaciones razonables incluso con muy pocos casos por segmento, y de forma natural produce **intervalos de incertidumbre anchos** cuando hay pocos datos — justo la propiedad que se necesita para no sobre-prometer.
- Esto encaja bien con la Fase 4 del proyecto (modelo de Win Probability dedicado "cuando haya suficientes datos") — un enfoque bayesiano jerárquico con prior informativo es precisamente la técnica que permite **empezar antes** que un modelo frecuentista puro, sin fingir más certeza de la que hay.

**Qué NO hacer**: ajustar un modelo de regresión logística o un árbol de gradiente estándar (sin regularización bayesiana/shrinkage) sobre <100 resultados Won/Lost y presentar su output como "probabilidad". Con esos volúmenes el modelo memorizará ruido, y su calibración será ilusoria (ver sección 4).

---

## 4. Calibración y comunicación de incertidumbre

### 4.1 Calibración clásica: Platt scaling e isotónica

- **Platt scaling** (regresión logística sobre el score del modelo) e **isotonic regression** son los dos métodos estándar (ver *"Predicting Good Probabilities with Supervised Learning"*, Niculescu-Mizil & Caruana, [Cornell PDF](https://www.cs.cornell.edu/~alexn/papers/calibration.icml05.crc.rev3.pdf)). Regla práctica bien establecida: **isotonic regression necesita más datos que Platt** porque es no paramétrica (ajusta un mapeo monótono libre); con pocos datos isotonic sobreajusta y Platt (que solo ajusta 2 parámetros) es más robusto pero menos flexible.
- Limitación reciente documentada: *"Using Platt's scaling for calibration after undersampling — limitations and how to address them"* ([arXiv:2410.18144](https://arxiv.org/pdf/2410.18144)) — confirma que Platt scaling también falla de forma sutil bajo desbalance de clases (que es justo el caso de Claesen: se pierde más de lo que se gana, o viceversa según el segmento).
- **Umbral práctico**: la literatura general de calibración recomienda no fiarse de curvas de calibración con menos de ~1,000 predicciones de test para evaluarlas de forma fiable por bins; con decenas de resultados Won/Lost al año, Claesen tardaría **varios años** en tener siquiera un conjunto de validación de calibración razonable.

### 4.2 Conformal prediction

**Conformal prediction** es el estado del arte reciente para dar **garantías de cobertura estadísticamente válidas** sin asumir una distribución concreta — construye un *conjunto* o *intervalo* de predicción que contiene el valor real con una probabilidad garantizada (p. ej. 90%), válida incluso con modelos "caja negra" y pocos datos de calibración (relativamente pocos: cientos, no miles, es su punto fuerte frente a calibración clásica). Recurso de referencia completo: [awesome-conformal-prediction](https://github.com/valeman/awesome-conformal-prediction).

Pero un hallazgo reciente y crítico (2025) matiza mucho su utilidad para management no técnico — **"Conformal Prediction and Human Decision Making"** ([arXiv:2503.11709](https://arxiv.org/pdf/2503.11709), comentado en [Statistical Modeling blog de Gelman](https://statmodeling.stat.columbia.edu/2025/03/19/new-paper-on-conformal-prediction-and-human-decisions/)):

- Un **conjunto de predicción conforme no dice qué elementos del conjunto son más creíbles que otros** — solo garantiza que el valor real está dentro con cierta probabilidad, en promedio sobre muchas predicciones (cobertura *marginal*, no *por caso*). Esto es fácil de malinterpretar como "este caso concreto tiene 90% de probabilidad" — no es lo que garantiza.
- Los propios autores insisten en que **hay que probar empíricamente cómo los humanos usan realmente estos intervalos**, no asumir que los usarán de forma óptima.
- Recomendación práctica de comunicación: no presentar un intervalo o "score" sin explicar (a) que es una garantía sobre el promedio de muchos casos similares, no sobre este caso en particular, y (b) qué información *adicional* tiene el decisor humano que el modelo no ve (esto es directamente relevante: la dirección de Claesen conoce contexto — relación personal con el comprador, rumores del sector — que el sistema nunca tendrá).

### 4.3 Cómo comunicar incertidumbre a directivos no técnicos — sin promesas falsas

Combinando lo anterior con la sección 15-17 de las instrucciones del proyecto (Claesen Fit vs Win Potential, explicar cada score):

- **Nunca dar un número puntual de probabilidad de ganar sin la fecha/tamaño de muestra detrás.** Preferible: "Win Potential: Medio — basado en 6 licitaciones similares ganadas de 14 ofertadas" en vez de "62%".
- Usar **bandas cualitativas ancladas en conteos** (Bajo/Medio/Alto, con el conteo de casos de soporte visible) en vez de porcentajes con dos decimales — es lo que la propia sección 16 de las instrucciones ya pide ("Opportunity Score" en vez de "91% de probabilidad de ganar").
- Cuando algún día haya suficiente dato para un intervalo conforme o bayesiano, comunicarlo como **"en casos parecidos a este, ganamos entre X% y Y% de las veces"** (interpretación frecuentista correcta) y no como "este caso tiene X% de probabilidad".

---

## 5. Scoring explicable multi-criterio (MCDA/AHP)

El proyecto ya usa un scoring ponderado explícito (sección 16 de las instrucciones: fit técnico 25%, similitud histórica 15%, etc.). Esto es una instancia de **suma ponderada / MCDA simple**, con las mismas ventajas y riesgos bien documentados en la literatura de decisión multicriterio.

### 5.1 Riesgos conocidos de pesos arbitrarios

- **AHP (Analytic Hierarchy Process)**, el método más citado para *derivar* pesos de forma semi-objetiva mediante comparaciones pareadas, tiene problemas documentados de **rank reversal** (el orden relativo de dos opciones puede invertirse al añadir o quitar una tercera opción no relacionada) — ver *"Analytic hierarchy process rank reversals: causes and solutions"* ([Annals of OR 2023](https://link.springer.com/article/10.1007/s10479-023-05278-6)) y el clásico debate Saaty vs. Dyer en *Management Science* (*"Remarks on the Analytic Hierarchy Process"*, [Informs](https://pubsonline.informs.org/doi/10.1287/mnsc.36.3.249)) y *"Criticisms of the AHP: Why they often make no sense"* ([ScienceDirect](https://www.sciencedirect.com/science/article/pii/S0895717707001033)) — hay literatura defendiendo AHP frente a estas críticas, pero el consenso es que **hay que ser consciente del riesgo, no ignorarlo**.
- La suma ponderada simple (sin AHP) tiene un problema más básico y más relevante para Claesen: **los pesos declarados (25%/15%/15%/...) son una hipótesis de gestión, no un hecho estimado de los datos** — con cero datos históricos etiquetados, no hay forma de saber si "fit técnico" realmente pesa más que "relación con el comprador" en las decisiones reales de Claesen. Los estudios empíricos de bid/no-bid (sección 3.2) muestran que **la importancia relativa de los factores cambia con el ciclo económico y el tipo de proyecto** — pesos fijos permanentes son, con el tiempo, una simplificación cada vez menos defendible.
- Riesgo de **compensabilidad**: en una suma ponderada, una puntuación muy alta en un criterio (p. ej. valor del contrato) puede "tapar" una puntuación crítica muy baja en otro (p. ej. elegibilidad — falta una certificación obligatoria). Esto es peligroso en Bid/No-Bid: un requisito eliminatorio (ej. certificación exigida que Claesen no tiene) **no debería ser compensable** por buena puntuación en otros criterios. La literatura de MCDA lo resuelve con modelos **no compensatorios** o híbridos (filtros duros + suma ponderada solo sobre lo que pasa el filtro) — es la arquitectura correcta y coincide con lo que ya describe la sección 18 del proyecto (requisitos "missing" como categoría separada del score).

### 5.2 Validación y ajuste de pesos con poco dato

- **Análisis de sensibilidad**: la revisión sistemática *"Sensitivity analysis approaches in multi-criteria decision analysis"* ([ScienceDirect](https://www.sciencedirect.com/science/article/pii/S156849462300933X)) y el trabajo más reciente *"Weight stability intervals for MCDA using the weighted sum model"* ([ScienceDirect 2025](https://www.sciencedirect.com/science/article/pii/S0957417425020792)) dan la técnica correcta incluso sin datos: calcular, para cada oportunidad puntuada, **cuánto tendrían que cambiar los pesos para invertir el ranking** ("weight stability interval"). Si el ranking de las top oportunidades es estable frente a variaciones razonables de ±5-10 puntos porcentuales en los pesos, el score es robusto; si no, hay que comunicarlo ("este ranking depende mucho de cuánto valoramos X").
- **Retro-ajuste con feedback ligero**: una vez haya algunas decenas de decisiones humanas (Interesting/Not Interesting, Bid/No Bid), se puede comprobar si el ranking del sistema concuerda con el orden que habría preferido management (medido con correlación de rangos tipo Spearman/Kendall) y ajustar los pesos manualmente por esa discrepancia — sigue siendo un ajuste supervisado por humano, no aprendizaje automático, pero es exactamente el puente hacia la Fase 2 del proyecto ("similitud histórica + feedback de gestión").
- **Alternativa a "sumar pesos"**: métodos de **ranking por votación/pares** (outranking methods tipo ELECTRE/PROMETHEE) evitan el problema de compensabilidad comparando opciones dos a dos en cada criterio en vez de agregar en una única puntuación — más robustos pero más complejos de explicar a management; probablemente no valen el coste de complejidad añadida en la Fase 1 de Claesen, dado que el filtro-duro + suma ponderada ya resuelve el caso más importante (requisitos eliminatorios).

**Recomendación**: mantener el scoring ponderado configurable ya planeado, pero (a) separar explícitamente los criterios eliminatorios (elegibilidad, certificaciones) del resto vía filtro duro antes de la suma ponderada, (b) etiquetar los pesos como "declarados por gestión, sujetos a revisión — no derivados estadísticamente", y (c) calcular y mostrar el intervalo de estabilidad de peso del ranking top-N cuando el equipo empiece a confiar en él.

---

## 6. Entity resolution / deduplicación de licitaciones entre portales

Relevante para la sección 23 del proyecto ("una misma licitación puede aparecer en TED, portal nacional, regional y agregador comercial").

### 6.1 Estado del arte de las herramientas open-source

Comparativa consolidada en [Tilores blog, "Best Open Source Entity Resolution Libraries: Splink, Zingg, dedupe"](https://tilores.io/content/best-open-source-entity-resolution-and-record-linkage-libraries-splink-zingg-dedupe-and-when-to-move-beyond-them/) y el listado curado [Awesome-Entity-Resolution](https://github.com/OlivierBinette/Awesome-Entity-Resolution):

| Herramienta | Enfoque | Escala | Cuándo usarla |
|---|---|---|---|
| **Splink** | Fellegi-Sunter probabilístico, transparente, con diagnóstico interactivo | DuckDB local hasta Spark/Athena 100M+ registros | Recomendada por defecto — bien documentada, coste cero, escalable de sobra para el volumen de licitaciones de Claesen (cientos-miles/año) |
| **Zingg** | Active learning sobre Spark, integrado con BigQuery/Snowflake | Entornos Spark | Solo si ya hay infraestructura Spark/data-stack moderna |
| **dedupe** (Python) | Fuzzy matching entrenado por humano, sencillo | Pequeño-mediano | Prototipado rápido en Python puro |

Todas se basan en el patrón estándar de la disciplina: **blocking** (reducir el número de comparaciones agrupando candidatos por clave aproximada — p. ej. mismo comprador + CPV similar + fecha cercana) seguido de **matching** (comparación de pares con similitud de campos: fuzzy string matching en nombre de comprador/título, comparación de fechas límite, CPV, valor estimado) y un modelo probabilístico (Fellegi-Sunter en Splink) que combina las señales.

### 6.2 LLM-assisted matching: cuándo tiene sentido

**"OpenSanctions Pairs: Large-Scale Entity Matching with LLMs"** ([arXiv:2603.11051](https://arxiv.org/html/2603.11051)) — el trabajo más reciente y cuantitativo encontrado:

- Baseline de reglas (Nomenklatura): 91.3% F1.
- LLM zero/few-shot (GPT-4o): **98.95% F1**; modelo abierto DeepSeek-14B: 98.23% F1 — mejora sustancial sobre reglas.
- Insight metodológico reutilizable para Claesen: enmarcar el matching como **"detección de conflictos"** (¿hay algún dato que contradiga que sean la misma entidad? — p. ej. fechas límite incompatibles, valores muy distintos) en vez de "similitud" pura, reduce falsos positivos.
- Coste/latencia: alto para tiempo real, aceptable para **procesamiento por lotes** (que es exactamente el caso de Claesen — no hay necesidad de deduplicar en tiempo real, se puede hacer en el pipeline de ingestión nocturno/diario).
- Los propios autores señalan que el cuello de botella real ya no es el matching por pares en sí, sino el **blocking** (encontrar qué pares comparar sin comparar todo contra todo) y la **gestión de incertidumbre en el clustering final** (qué hacer cuando A~B y B~C pero A no~C).

### 6.3 Recomendación para Claesen

Arquitectura por fases, coherente con la "Integration Philosophy" del proyecto (API > Open Data > RSS > scraping):
1. **Blocking determinista barato**: agrupar candidatos por (país, CPV a 4 dígitos, ventana de fecha límite ±X días, comprador normalizado).
2. **Matching con Splink** (Fellegi-Sunter) sobre título, comprador, valor, fechas — coste marginal ~cero, totalmente explicable (importante para el requisito de trazabilidad del proyecto).
3. **LLM como árbitro solo en los casos ambiguos** que Splink deja en zona gris (score de probabilidad ni claramente sí ni claramente no) — aplicar el LLM únicamente al subconjunto dudoso mantiene el coste bajo y aprovecha la precisión superior demostrada en el estudio anterior.
4. Mantener siempre **un `Opportunity` canónico enlazado a múltiples `OpportunitySource`** (ya está en el data model del proyecto, sección 24) — nunca fusionar registros de forma irreversible; guardar el enlace, no el borrado.

---

## Síntesis: qué construir ahora vs. qué NO prometer todavía

| Capacidad | Viable ahora (Fase 1, 2026) | Requiere más datos (Fase 3-4) |
|---|---|---|
| Ranking de oportunidades | Reglas duras + LLM listwise (few-shot con casos Claesen) + scoring ponderado explicable | Learning-to-rank entrenado (cientos-miles de decisiones etiquetadas) |
| Deduplicación | Splink (blocking + Fellegi-Sunter) + LLM solo en casos ambiguos | — (ya es estado del arte maduro, no depende de datos propios) |
| Claesen Fit Score | Suma ponderada con filtro duro de eliminatorios + pesos declarados y revisables | Pesos ajustados por correlación con feedback real; posible outranking (ELECTRE/PROMETHEE) |
| Win Potential | Heurística cualitativa (Bajo/Medio/Alto) basada en conteos de casos similares, NUNCA como % | Bayes jerárquico con prior informativo cuando haya ~decenas de Won/Lost por segmento; modelo dedicado con cientos |
| Probabilidad calibrada de ganar | — | Solo con >100-200 resultados Won/Lost por segmento relevante, con conformal prediction o Platt/isotónica, comunicada como intervalo poblacional, no puntual |
| Corrección de sesgo de selección | Registrar decisiones No-Bid y su motivo (ya está en el data model); exploración deliberada (1-2 slots/semana) | IPS/counterfactual LTR solo con volúmenes de interacción mucho mayores; nunca "resuelto" del todo — es estructural |
| Explicabilidad | Ya cubierta por diseño (secciones 16-17 del proyecto) — mantenerla siempre, incluso cuando lleguen modelos más complejos | — |

**El mensaje más importante para la dirección de Claesen**: la escasez de datos no es un problema temporal que "se arregla en 6 meses" — es la condición estructural del negocio (pocas licitaciones grandes al año, ciclo de venta largo). El diseño correcto no es "esperar a tener datos para hacer ML", sino construir desde ya un sistema que (a) capture cuidadosamente cada decisión y su motivo para ir acumulando el activo de datos más valioso que existe, (b) sea honesto sobre la incertidumbre en cada score, y (c) reserve deliberadamente una pequeña fracción de exploración — de lo contrario, incluso con 10 años de historial, el sistema solo sabrá confirmar lo que Claesen ya creía.

---

## Fuentes citadas

**Ranking / LLM-as-ranker**
- Sun et al., RankGPT — [GitHub](https://github.com/sunnweiwei/RankGPT), [ResearchGate](https://www.researchgate.net/publication/370127011_Is_ChatGPT_Good_at_Search_Investigating_Large_Language_Models_as_Re-Ranking_Agent)
- Pradeep et al., RankZephyr — [arXiv:2312.02724](https://arxiv.org/abs/2312.02724)
- "How Good are LLM-based Rerankers?" — [arXiv:2508.16757](https://arxiv.org/pdf/2508.16757), [ACL Anthology](https://aclanthology.org/2025.findings-emnlp.305.pdf)
- "Zero-Shot Reranking with LLMs and Precomputed Features" — [ACM SIGIR 2025](https://dl.acm.org/doi/10.1145/3726302.3730119)
- "Attention in LLMs Yields Efficient Zero-Shot Re-Rankers" — [OpenReview](https://openreview.net/forum?id=yzloNYH3QN)
- "Large Language Models for Reranking: A Survey" — [TechRxiv](https://www.techrxiv.org/doi/pdf/10.36227/techrxiv.176300630.01740917/v1)
- LETOR — [Microsoft PDF](https://www.microsoft.com/en-us/research/wp-content/uploads/2016/08/letor3.pdf); Yahoo! Challenge — [Chapelle & Chang](https://proceedings.mlr.press/v14/chapelle11a/chapelle11a.pdf); RankNet/LambdaMART — [ICML 2015](https://icml.cc/Conferences/2015/wp-content/uploads/2015/06/icml_ranking.pdf)
- "Understanding Bias and Variance of LTR Algorithms" — [Tandfonline 2021](https://www.tandfonline.com/doi/full/10.1080/08839514.2021.2009164)
- ActiveLLM — [TACL/MIT Press](https://doi.org/10.1162/TACL.a.63); "A Survey of LLM-based Active Learning" — [ACL 2025](https://aclanthology.org/2025.acl-long.708.pdf)
- Snorkel — [arXiv:1711.10160](https://arxiv.org/pdf/1711.10160), [Snorkel AI docs](https://docs.snorkel.ai/docs/25.4/user-guide/intro/active-learning-weak-supervision/)
- Few-shot meta-learning cold start — [PMC](https://pmc.ncbi.nlm.nih.gov/articles/PMC11397954/)

**Sesgos y feedback**
- Joachims et al., Unbiased LTR — [Cornell PDF](https://www.cs.cornell.edu/people/tj/publications/joachims_etal_17a.pdf); tutorial WWW2020 — [ILPS](https://ilps.github.io/webconf2020-tutorial-unbiased-ltr/WWW2020handout.pdf)
- "When IPS does not Work" — [arXiv:2008.10242](https://arxiv.org/abs/2008.10242)
- Counterfactual LTR 2025 — [arXiv:2509.00333](https://arxiv.org/abs/2509.00333), [arXiv:2506.20854](https://arxiv.org/html/2506.20854)
- Lakkaraju & Kleinberg, Selective Labels Problem — [KDD 2017](https://www.kdd.org/kdd2017/papers/view/the-selective-labels-problem-evaluating-algorithmic-predictions-in-the-pres), [Stanford PDF](https://cs.stanford.edu/people/jure/pubs/bail-qje17.pdf)
- "Learning with Selectively Labeled Data from Multiple Decision-makers" — [arXiv:2306.07566](https://arxiv.org/html/2306.07566v3)
- "Advancing evaluation of AI systems when humans make the decisions" — [PNAS/PMC 2025](https://pmc.ncbi.nlm.nih.gov/articles/PMC12745701/)
- "Exploitation Over Exploration" — [RecSys 2025 / ACM](https://dl.acm.org/doi/10.1145/3705328.3748166), [arXiv:2507.18756](https://arxiv.org/abs/2507.18756)
- Bandits for RecSys — [Eugene Yan](https://eugeneyan.com/writing/bandits/), [Shaped.ai](https://www.shaped.ai/blog/explore-vs-exploit)
- "Fairness and Diversity in Recommender Systems: A Survey" — [arXiv:2307.04644](https://arxiv.org/pdf/2307.04644)

**Bid/No-Bid y win probability**
- "Friedman's Bidding Model: Errors and Corrections" — [ASCE JCEM](https://ascelibrary.org/doi/10.1061/%28ASCE%29CO.1943-7862.0001695), [ResearchGate](https://www.researchgate.net/publication/336185073_Friedman's_Bidding_Model_Errors_and_Corrections)
- "Predicting the number of bidders in construction competitive bidding using explainable ML" — [Emerald 2024](https://www.emerald.com/ci/article/25/7/158/1267090/Predicting-the-number-of-bidders-in-construction)
- "Exploring Bid/No-Bid Decision Factors of Construction Contractors" — [MDPI Buildings 2024](https://www.mdpi.com/2075-5309/14/10/3114)
- "Classification model for bid/no-bid decision" — [ResearchGate](https://www.researchgate.net/publication/353483459_Classification_model_for_bidno-bid_decision_in_construction_projects)
- "Bidding Decision-Support Model...Projection Pursuit Learning" — [ASCE JCEM](https://ascelibrary.org/doi/abs/10.1061/(ASCE)CO.1943-7862.0002062)
- "Will Bid/No-Bid Decision Factors Be Different in Economic Downturns?" — [ResearchGate](https://www.researchgate.net/publication/339838432_Will_BidNo-Bid_Decision_Factors_for_Construction_Projects_Be_Different_in_Economic_Downturns_A_Chinese_Study)
- "Risk perception and propensity in bid/no-bid decision-making" — [ResearchGate](https://www.researchgate.net/publication/271711806_Risk_perception_and_propensity_in_bidno-bid_decision-making_of_construction_projects)

**Calibración e incertidumbre**
- "Predicting Good Probabilities with Supervised Learning" (Platt/isotonic) — [Cornell PDF](https://www.cs.cornell.edu/~alexn/papers/calibration.icml05.crc.rev3.pdf)
- "Using Platt's scaling for calibration after undersampling" — [arXiv:2410.18144](https://arxiv.org/pdf/2410.18144)
- "Conformal Prediction and Human Decision Making" — [arXiv:2503.11709](https://arxiv.org/pdf/2503.11709), [comentario Gelman blog](https://statmodeling.stat.columbia.edu/2025/03/19/new-paper-on-conformal-prediction-and-human-decisions/)
- awesome-conformal-prediction — [GitHub](https://github.com/valeman/awesome-conformal-prediction)

**Scoring MCDA/AHP**
- "AHP rank reversals: causes and solutions" — [Annals of OR 2023](https://link.springer.com/article/10.1007/s10479-023-05278-6)
- "Remarks on the Analytic Hierarchy Process" — [Management Science](https://pubsonline.informs.org/doi/10.1287/mnsc.36.3.249)
- "Criticisms of the AHP: Why they often make no sense" — [ScienceDirect](https://www.sciencedirect.com/science/article/pii/S0895717707001033)
- "Sensitivity analysis approaches in MCDA: systematic review" — [ScienceDirect](https://www.sciencedirect.com/science/article/pii/S156849462300933X)
- "Weight stability intervals for MCDA using the weighted sum model" — [ScienceDirect 2025](https://www.sciencedirect.com/science/article/pii/S0957417425020792)

**Entity resolution**
- Tilores, comparativa Splink/Zingg/dedupe — [tilores.io](https://tilores.io/content/best-open-source-entity-resolution-and-record-linkage-libraries-splink-zingg-dedupe-and-when-to-move-beyond-them/)
- Awesome-Entity-Resolution — [GitHub](https://github.com/OlivierBinette/Awesome-Entity-Resolution)
- "OpenSanctions Pairs: Large-Scale Entity Matching with LLMs" — [arXiv:2603.11051](https://arxiv.org/html/2603.11051)
