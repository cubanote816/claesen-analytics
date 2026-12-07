# CLA-420 (OPP-101) — Spike: acceso real a öffentlichevergabe.de (DE)

> Investigación de solo lectura, verificada en vivo 2026-09-19. Cero código,
> cero conector escrito — ese es el alcance de CLA-426, un ticket aparte.

## Respuestas a las preguntas concretas del spike

| Pregunta | Respuesta verificada |
|---|---|
| ¿Endpoint exacto? | Dos rutas reales, independientes, ambas verificadas en vivo (ver abajo). |
| ¿Gratuito? | Sí — licencia **CC0 1.0 Universal Public Domain Dedication**, confirmada en la página oficial del registro OCP. |
| ¿Registro/API key? | Ninguno encontrado en ninguna fuente — ni en la documentación de BeschA, ni en el registro OCP, ni en el Swagger UI. |
| ¿Formato? | **OCDS JSONL gzipped** (vía el registro OCP) o, en la propia API de BeschA, **eForms-DE XML, OCDS o CSV** a elección (parámetro `format`). |
| ¿Cobertura real Bund/Länder/Kommunen? | Sí, confirmado con cifras reales: **902.717 licitaciones, 264.430 adjudicaciones, 227.108 contratos, 1.491.413 partes**, octubre 2020 – septiembre 2026, actualizado **diariamente**. |
| ¿Rate limits? | No documentados en ninguna fuente encontrada. El registro OCP es un servicio de descarga de archivos estáticos por año (mismo patrón ya en uso para TenderNed, CLA-413) — sin preocupación realista de rate limit ahí. La API propia de BeschA no publica límites explícitos. |

## Hallazgo central: el mismo registro OCP que ya usa TenderNed (CLA-413)

`data.open-contracting.org/en/publication/136` — **"Germany: Procurement
Office of the Federal Ministry of the Interior (BMI)"** — es una publicación
del **mismo Open Contracting Partnership (OCP) Data Registry** que
`TenderNedClient`/`TenderNedRecordMapper` (`Modules/Opportunities/Services/`)
ya descargan y mapean para Países Bajos (publicación 133). Verificado en
vivo:

- Descarga por año: `/en/publication/136/download?name={year}.jsonl.gz`
  (2020-2026) — **exactamente el mismo patrón de URL** que TenderNed usa
  hoy (`.../133/download`), solo cambia el número de publicación.
- Formato: OCDS, un proceso de contratación por línea de JSON, comprimido
  con gzip — **el mismo formato exacto** que `TenderNedRecordMapper` ya
  sabe parsear.
- Licencia CC0 — sin restricciones de uso.

**Esto significa que CLA-426 (conector DE) no necesitaría ser un conector
nuevo desde cero** — muy probablemente puede reutilizar la arquitectura
de `TenderNedClient`/`TenderNedRecordMapper`/`TedCpvScope::matches()` casi
directamente, cambiando solo la URL base y el número de publicación. Esto
no se implementa en este spike — es una recomendación de diseño para
cuando se aborde CLA-426, no una verificación de que los campos OCDS
concretos (nombres de comprador, sufijos CPV, etc.) sean idénticos byte a
byte a los de TenderNed. Eso requeriría descargar y verificar un año real
del dataset alemán antes de escribir el mapper, siguiendo la misma
disciplina anti-fabricación que CLA-413 ya aplicó.

## Segundo hallazgo: API nativa de BeschA, también real y viva

Además del registro OCP, `oeffentlichevergabe.de/api/notice-exports`
(documentada en un Swagger UI público en
`oeffentlichevergabe.de/documentation/swagger-ui/opendata/index.html`,
incluye los endpoints `getExportAsEforms`/`getExportAsOcds`) acepta
`GET .../api/notice-exports?pubMonth=YYYY-MM&format={eforms.zip|ocds.zip|csv.zip}`.
**Verificado en vivo**: la llamada de ejemplo
(`pubMonth=2026-08&format=eforms.zip`) devolvió contenido binario real de
más de 10MB (el límite de la herramienta de fetch usada en esta
investigación) — confirma que el endpoint existe, responde, y sirve un
ZIP real de tamaño sustancial, no una página de error.

El Swagger UI en sí (interfaz JavaScript) no pudo inspeccionarse
interactivamente sin herramientas de navegador — misma limitación de
tooling ya documentada para BOSA (CLA-414) y la SPA de publicprocurement.be.
No fue necesario para responder las preguntas del spike, ya que la
documentación quedó confirmada por fuentes indirectas (resultados de
búsqueda que citan el propio Swagger, más la verificación directa del
endpoint de ejemplo).

## Evidencia de terceros que corrobora el hallazgo

- `github.com/applehorsefrog/vergabe-api` — un proyecto real de terceros
  describe explícitamente su fuente como "Datenservice Oeffentlicher
  Einkauf, CC0" — corrobora independientemente la licencia CC0.
- Apify ofrece un producto comercial "German Public Tenders API" scrapeando
  la misma fuente — corrobora que el dato es real y activamente consumido,
  aunque no cambia la recomendación (el acceso oficial gratuito ya es
  suficiente, sin necesidad de un scraper de pago de terceros).
- `vergabeblog.de` (blog especializado del sector) confirma el lanzamiento
  oficial del Datenservice el 31-oct-2023.

## Conclusión y recomendación para CLA-426

**El spike concluye que sí existe acceso open data viable** — de hecho,
mejor de lo que el ticket original esperaba: dos rutas independientes,
ambas gratuitas, sin registro, una de ellas (el registro OCP) ya integrada
arquitectónicamente en este repo vía TenderNed. **CLA-426 no debe
cancelarse** — al contrario, es probablemente uno de los conectores de
menor esfuerzo relativo de toda la Fase 1, dado el reuso directo posible
de `TenderNedClient`/`TenderNedRecordMapper`. Verificación de campos OCDS
reales contra un año real descargado del dataset alemán sigue siendo un
paso obligatorio antes de escribir el mapper — no asumido aquí.
