# Alfabetización en IA — Art. 4 del Reglamento (UE) 2024/1689

**Estado: BORRADOR para revisión y firma. No es cumplimiento hasta que Claesen lo apruebe y designe responsable.**

**Qué obliga:** el Art. 4 exige que quienes **utilizan** sistemas de IA en el ejercicio de su actividad profesional tengan un nivel suficiente de alfabetización en IA, teniendo en cuenta sus conocimientos, su formación y el contexto de uso. **Está vigente y Claesen es deployer.**

**No exige** certificación externa, auditoría de terceros ni formación acreditada. Exige que las personas que usan esto **entiendan qué tienen delante**.

**Versión:** 1.0 — 2026-09-28 · **Responsable interno del uso de IA:** *(pendiente de designar)*

---

## Quiénes

Toda persona de Claesen que use el panel de oportunidades o **actúe sobre lo que produce**: quien revisa, quien puntúa, quien descarta, y muy especialmente **quien decide llamar a una empresa a partir de un contacto que el sistema extrajo**. Hoy eso incluye a los perfiles `super_admin` y `admin`, y a cualquier persona a la que se le habilite el acceso.

**Por qué incluye a quien solo "mira resultados":** porque el riesgo de esta herramienta no es que falle, es que **se le crea**. Un score sin criterio propio es peor que no tener score.

---

## Qué hace la IA en este sistema, exactamente

Medido en el código, no en la descripción del producto:

| Componente | Qué hace | Dónde |
|---|---|---|
| **Extractor de evidencia** (`GeminiNoticeEvidenceExtractor`) | Lee el texto de un anuncio y extrae **afirmaciones categóricas con evidencia**, validadas contra un esquema (`ClaimsSchema`) y un validador (`ClaimsValidator`) | `Modules/Opportunities/Scoring/Extraction/` |
| **Evaluador** (`OpportunityEvaluator`) | Combina reglas deterministas con esa extracción y produce un **nivel** (`tier`) y una **motivación** legible | `Modules/Opportunities/Scoring/` |
| **Mapa de requisitos** (`RequirementKeyMap`) | Traduce texto libre (NL/FR/DE/EN) a capacidades conocidas | ídem |
| **Etiquetado en la interfaz** | Marca explícitamente que la evaluación y su motivación **son generadas por IA** | `OpportunityResource` (CLA-418) |

**Lo que la IA NO hace, y hay que saberlo:** no contacta a nadie, no promueve leads, no decide, no escribe a un tercero, y no puntúa personas. **Todas las salidas de IA pasan por una persona antes de producir un efecto.**

---

## Las cinco cosas que cada persona tiene que entender

**1. Qué es un modelo de lenguaje, en una frase.**
Un sistema que genera texto probable a partir de patrones, no una base de datos de hechos. Cuando "dice" algo, está proponiendo una continuación plausible, no consultando un registro.

**2. Qué es una alucinación.**
Un dato inventado con la misma seguridad que uno correcto. **No hay forma de distinguirlos por el tono.** Por eso este sistema valida la salida contra un esquema: que la forma sea correcta es verificable; que el contenido sea verdadero, **solo contra la fuente**.

**3. El score es una hipótesis, no un veredicto.**
El sistema produce un nivel y una motivación **para que un humano decida más rápido**, no para decidir por él. Si el score contradice lo que ves en el anuncio, **gana el anuncio**.

**4. Cómo se nota una extracción débil.**
El sistema expone sus propias señales de duda, y hay que mirarlas antes de confiar:

- **Cobertura de evidencia** baja → el modelo encontró poco texto que sostenga lo que afirma.
- **Estado de extracción** (`ai_status`) distinto de exitoso → la evaluación se hizo sin la parte de IA.
- **Nivel `incomplete`** → faltan datos para evaluar. No es "malo": es "no se sabe".
- **El caso conocido y medido:** el 69 % de los anuncios remite al pliego (`"Zie selectieleidraad in bijlage"`) en vez de detallar los requisitos. Cuando el anuncio delega así, **la IA no puede ver lo que no está**, y eso no es un fallo del modelo: es un límite de la fuente.

**5. Cómo se discrepa.**
Las pantallas tienen acciones de **feedback** (relevancia, decisión de bid, resultado comercial) y quedan registradas. **Una discrepancia anotada vale más que un score aceptado en silencio**: es la única señal que tiene el sistema para corregirse.

---

## Lo que el responsable interno del uso de IA tiene que hacer

*(Rol a designar por Claesen. Es una persona, no un comité, y no hace falta que sea técnica.)*

1. **Asegurar** que quien use el panel leyó este documento, y dejar constancia de quién y cuándo.
2. **Ser el punto de consulta** cuando alguien dude de una salida de IA.
3. **Escalar** si aparece un uso no previsto: puntuar personas, contactar sin humano, enriquecer con fuentes externas. **Los tres cambian la clasificación legal del sistema**, no son detalles de producto.
4. **Revisar este documento** cuando cambie lo que la IA hace en el sistema — por ejemplo, si se conecta un modelo nuevo o se automatiza un paso que hoy es humano.

---

## Constancia

Se recomienda que cada persona firme o confirme por escrito la lectura de este documento. **No hace falta un examen**: el Art. 4 pide nivel suficiente, y la forma más simple de demostrarlo es una constancia de lectura adaptada a lo que cada rol hace.

| Persona | Rol | Fecha | Confirma haber leído y entendido |
|---|---|---|---|
| | | | |
| | | | |

---

## Lo que este documento no resuelve

1. **Quién es el responsable interno**: lo designa Claesen.
2. **Formación práctica adicional** (por ejemplo, cómo leer una cobertura de evidencia en la pantalla, en vivo): recomendable, no exigido por el Art. 4.
3. **La relación con la DPIA y el test de interés legítimo**: este documento cubre la alfabetización; el tratamiento de datos se cubre en `test-interes-legitimo.md` y `pre-evaluacion-dpia.md`.

---

*Redactado desde los componentes reales del sistema. Si mañana la IA hace algo distinto, este documento queda desactualizado y hay que revisarlo: es la obligación más fácil de incumplir por dejadez.*
