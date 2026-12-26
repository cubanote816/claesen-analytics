# Pre-evaluación de necesidad de DPIA

**Estado: BORRADOR. No es una DPIA ni la reemplaza. No es cumplimiento hasta que lo revise un asesor legal.**

**Ámbito:** determinar si el sistema de oportunidades de Claesen requiere una Evaluación de Impacto relativa a la Protección de Datos (Art. 35 RGPD), aplicando los **9 criterios WP248** que el Comité Europeo de Protección de Datos usa para decidirlo.

**Versión:** 1.0 — 2026-09-28 · **Decisión final:** *(pendiente de asesoría legal)*

---

## Advertencia metodológica

Los criterios WP248 no son una fórmula: dicen que **en la mayoría de los casos se requiere DPIA cuando concurren 2 o más**, y que las **listas nacionales** pueden añadir supuestos. Este documento aplica los criterios a lo que el sistema hace **medido en el código y en la base**, y termina con una recomendación — no con un veredicto. **El veredicto es de tu asesor contra la lista de la APD/GBA belga.**

---

## Alcance: qué datos personales trata el sistema

Medido, no supuesto:

| Dato personal | Dónde | De dónde sale |
|---|---|---|
| Nombre, email, teléfono y dirección de la **persona de contacto de una empresa adjudicataria** | `prospects_locations.{contact_name,email,phone,address}` | XML eForms del anuncio de TED, bloque de la parte adjudicataria |
| Nombre de contacto de **clubes deportivos** (base preexistente, ajena a este módulo) | ídem | Sincronizaciones de federaciones |
| Nombre de un **profesional autónomo** adjudicatario (si el ganador es persona física) | `opportunities_notices.winner_name` | Anuncio de TED |

**Lo que el sistema NO trata, y conviene decir explícitamente porque el ticket original lo asumía:**

- **No guarda datos de contacto de funcionarios compradores.** La tabla `opportunities_buyers` contiene únicamente `display_name` (el nombre de la organización), identificadores, evidencia y fechas. **Ningún campo de persona.**
- No hay datos de categorías especiales (Art. 9).
- No hay enriquecimiento con fuentes externas (LinkedIn, registros mercantiles, compra de listas).
- No hay perfilado de personas: el sistema puntúa **licitaciones y organismos compradores**.
- No hay decisión automatizada sobre personas.

### Volumen

**Medido hoy: cero promociones.** Es decir, **cero personas** cuyos datos de contacto haya escrito el sistema por esta vía.

Volumen potencial: la ventana accesible de 90 días contiene **4.638 adjudicaciones** que, si se promovieran todas, darían **como máximo una persona de contacto por empresa**. La barrera no es técnica sino humana: **cada contacto requiere una decisión individual y una confirmación** (CLA-615). No existe una vía para incorporar 3.600 contactos sin 3.600 decisiones humanas.

---

## Los 9 criterios WP248

| # | Criterio | ¿Concurre? | Razonamiento |
|---|---|---|---|
| 1 | **Evaluación o puntuación**, incluido perfilado y predicción | **No** | El sistema puntúa *licitaciones* y *organismos compradores*. Ninguna puntuación se calcula sobre una persona física, ni sobre su rendimiento, ni predice su comportamiento. |
| 2 | **Decisión automatizada con efecto jurídico o significativo** | **No** | Ninguna decisión sobre una persona es automática. Guardar un contacto exige una acción humana explícita. |
| 3 | **Observación sistemática** | **No** | No se monitoriza a nadie: se leen anuncios publicados por la Administración en una fuente oficial. |
| 4 | **Datos sensibles o de naturaleza altamente personal** | **No** | Datos profesionales de contacto. Sin Art. 9, sin datos financieros personales, sin datos de localización. |
| 5 | **Tratamiento a gran escala** | **Matiza** | Ver análisis abajo. **Es el único criterio discutible, y lo que lo discute es la retención.** |
| 6 | **Vinculación o combinación de conjuntos de datos** | **No** | Sin enriquecimiento ni cruce con otras fuentes. *(Se activaría el día que se enriquezca con fuentes externas: ver condiciones de re-evaluación.)* |
| 7 | **Datos de colectivos vulnerables** | **No** | Se trata con empresas y profesionales, no con personas en situación de vulnerabilidad. |
| 8 | **Uso innovador o aplicación de nuevas soluciones tecnológicas** | **Sí** | Uso de un LLM para extraer afirmaciones con evidencia del texto de un anuncio, y para producir una evaluación explicable. Tecnología nueva aplicada a un proceso nuevo. |
| 9 | **Impide ejercer un derecho o acceder a un servicio o contrato** | **No** | Nadie queda excluido de nada. El sistema no decide sobre el acceso de una persona a un servicio. |

### Sobre el criterio 5 (gran escala), que es el único que admite discusión

WP248 no da un número: mira el número de interesados, el volumen y variedad de datos, la **duración** y el alcance geográfico. Aquí:

* **Número de interesados**: **cero hoy**; como máximo **una persona por empresa adjudicataria** en la ventana accesible (~3.600 empresas), y **solo si una persona decide promover cada una**.
* **Volumen y variedad**: cuatro campos de contacto profesional. Nada más.
* **Alcance geográfico**: BE, NL y DE, en el ámbito profesional.
* **Duración**: **indefinida, porque no hay política de retención.** WP248 cuenta la duración como factor de escala, así que **la retención indefinida es lo que empuja este criterio hacia el "sí"**.

**Conclusión del criterio 5:** con una retención acotada, el tratamiento es difícil de sostener como "gran escala"; sin ella, es discutible. **Este documento no puede resolverlo solo, y no debería: es exactamente el tipo de juicio que se le pide a un asesor.**

---

## Resultado

**Un criterio concurre con claridad (#8, uso innovador) y uno es discutible (#5, gran escala), y su discusión depende enteramente de una decisión que hoy está sin tomar: la retención.**

WP248 pide DPIA cuando concurren 2 o más. Por eso:

### Recomendación: **hacer la DPIA**

Y la razón no es que los criterios se hayan cumplido con holgura, sino de coste y riesgo:

1. Estamos en la frontera. Si el asesor acepta "gran escala", son 2 criterios y **la DPIA es obligatoria**; si no, es recomendable igualmente.
2. **El coste de hacerla es acotado y el de equivocarse no lo es**: es un tratamiento de datos personales obtenidos de fuentes públicas con tecnología nueva, que es justo el supuesto donde un regulador mira primero.
3. **La DPIA obliga a escribir la retención**, que es el hueco real que este documento deja abierto.

### Si el asesor concluye que no es obligatoria

Entonces conviene dejar **constancia escrita de por qué no lo es** —con esta tabla como base y la retención ya decidida—, porque la ausencia de DPIA sin justificación documentada es indistinguible de no haberlo pensado.

---

## Condiciones de re-evaluación inmediata

Esta pre-evaluación deja de valer si ocurre cualquiera de estas cosas:

- Se **enriquece** con fuentes externas (LinkedIn, registros mercantiles, listas compradas) → activa el criterio 6 y cambia el balance.
- Se empieza a **puntuar o perfilar personas** (por ejemplo, comerciales internos de Claesen: activaría la categoría 4 del Anexo III del AI Act, empleo).
- Se **automatiza** el contacto o el guardado sin intervención humana.
- Se contacta a **consumidores** o a personas que no publicaron su contacto en el anuncio.
- **La retención indefinida se confirma** en vez de acotarse.
- El volumen pasa de cientos a decenas de miles de interesados.

---

## Lo que este documento no resuelve

1. **Si la DPIA es obligatoria según la lista de la APD/GBA belga.** Asesoría legal.
2. **La decisión de retención**, de la que depende el criterio 5. Ver `retencion.md`.
3. **El registro de actividades de tratamiento (Art. 30)**: por escribir.
4. **NIS2** según la transposición belga y las medidas del Art. 32: asesoría legal *(el criterio preliminar es que NIS2 no aplica, pero el Art. 32 es obligatorio igualmente)*.
5. **El DPA del proveedor de IA** y la corrección de la región en producción: ver `test-interes-legitimo.md`.

---

*Documento redactado desde lo que el sistema hace, medido en el código y en la base. Las tablas y los criterios están nombrados para que un revisor pueda verificarlos y corregirlos.*
