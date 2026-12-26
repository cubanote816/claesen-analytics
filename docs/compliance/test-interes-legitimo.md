# Test de interés legítimo — Art. 6(1)(f) RGPD

**Estado: BORRADOR para revisión y firma. No es cumplimiento hasta que lo firme Claesen y lo revise un asesor legal.**

**Ámbito:** datos de contacto de personas físicas obtenidos de anuncios de adjudicación publicados por TED (Tenders Electronic Daily, Oficina de Publicaciones de la UE), usados para contactar comercialmente a la empresa adjudicataria.

**Versión:** 1.0 — 2026-09-28 · **Responsable del tratamiento:** *(pendiente de designar)* · **Firma:** *(pendiente)*

---

## Por qué existe este documento

El sistema guarda el **nombre, el correo, el teléfono y la dirección** de la persona de contacto de una empresa que acaba de ganar un contrato público. Son datos personales: la persona es una persona física, aunque actúe por su empresa.

La base legal que se invoca es el **interés legítimo** (Art. 6(1)(f) RGPD). El RGPD exige poder demostrar que ese interés **no queda superado** por los derechos del interesado, y ese ejercicio —el test de tres partes— es este documento.

**No se invoca consentimiento**: la persona no es cliente ni suscriptor, y pedirle consentimiento para algo que ella misma publicó como vía de contacto profesional sería un formalismo vacío. **Tampoco se invoca ejecución de contrato**: no existe contrato con ella.

---

## Parte 1 — Test de finalidad: ¿el interés es legítimo?

**Interés:** ofrecer servicios de iluminación y su instalación eléctrica asociada a la empresa que acaba de adjudicarse una obra, un proyecto de diseño o un contrato de ingeniería, **antes de que el paquete de iluminación salga a licitación por separado**.

**Por qué es legítimo, y no un interés disfrazado:**

- Es el **giro comercial declarado** de Claesen (electricista de iluminación), no una actividad nueva ni accesoria.
- Se dirige a **empresas**, en un contexto estrictamente profesional (una adjudicación pública), nunca a consumidores.
- El contacto busca una **relación comercial lícita**: que la empresa adjudicataria considere subcontratar la iluminación.
- No hay perfilado, ni puntuación, ni decisión automatizada **sobre la persona**: el sistema puntúa **licitaciones y organismos compradores**, no personas físicas.

**Conclusión de la parte 1: el interés es legítimo, real y actual.**

---

## Parte 2 — Test de necesidad: ¿el tratamiento es necesario para ese interés?

### Qué se guarda, y de dónde sale

| Dato | Origen | Campo del sistema |
|---|---|---|
| Nombre de la persona | XML eForms del anuncio, bloque de la parte adjudicataria | `prospects_locations.contact_name` |
| Correo electrónico profesional | ídem | `...email` |
| Teléfono profesional | ídem | `...phone` |
| Dirección de la empresa | ídem | `...address` |

**No se guarda**: datos privados, datos de consumo, perfiles en redes sociales, datos financieros personales, ni identificadores de persona distintas de las que la propia empresa publicó como vía de contacto para esa adjudicación. **No se enriquece** con LinkedIn ni con registros mercantiles.

### Por qué no hay alternativa menos invasiva

- **No se puede contactar a la empresa sin identificar a una persona**: una constructora alemana no tiene un buzón comercial genérico al que escribir; el anuncio publica, por decisión de la propia empresa, la persona y el canal de contacto.
- **El dato solo se materializa a petición humana, uno a uno.** El sistema **no** descarga contactos en bloque: el importador crea *leads* de empresa, y el contacto se escribe **solo** cuando una persona pulsa "promover" y confirma, viendo en pantalla qué se va a copiar (CLA-615). *(Medido: cero promociones hasta la fecha.)*
- **No hay decisión automatizada con efecto jurídico** sobre la persona.

**Conclusión de la parte 2: el tratamiento es necesario y proporcionado. Se conserva lo que el anuncio publica, y nada más.**

---

## Parte 3 — Test de ponderación: ¿pesa más el interés de la persona?

| Criterio | Cómo se aplica aquí |
|---|---|
| **Naturaleza del dato** | Profesional y publicado por la propia empresa en una publicación oficial de la UE. No es categoría especial (Art. 9). |
| **Expectativa razonable** | Alta en el sentido de *"mi contacto profesional está disponible para asuntos relacionados con este contrato"*; baja en el sentido de *"recibiré publicidad ajena a mi trabajo"*. El contacto se limita al primer sentido. |
| **Relación con el responsable** | No hay relación previa. **Mitiga**: la persona es la contraparte ganadora de un contrato que el propio interés comercial persigue, no un público aleatorio. |
| **Impacto potencial** | Un correo o una llamada de negocios al canal que la empresa publicó. No hay impacto económico, reputacional ni sobre derechos fundamentales. |
| **Posición de la persona y de la empresa** | La empresa **eligió** publicar ese contacto como vía oficial. Contactarla por ahí es el uso previsto por ella misma. |
| **Escala** | *(Pendiente de fijar al ritmo real de promociones.)* Hoy: cero. |

### Salvaguardas que inclina la balanza

1. **Registro de procedencia y fecha.** Cada promoción guarda **de qué adjudicación salió el contacto** (`publication_number`), **cuándo se leyó el XML de origen** (`xml_observed_at`), **quién lo promovió** (`promoted_by_user_id`) y **cuándo** (`promoted_at`) — tabla `prospects_works_lead_promotions`. Es exactamente lo que piden las **Directrices EDPB 03/2026** sobre obtención de datos de fuentes públicas.
2. **Barrera humana explícita.** El contacto no se escribe por un proceso automático: requiere una decisión humana individual y una confirmación que describe qué datos de una persona se van a guardar (CLA-615).
3. **Vía de baja.** Existe un mecanismo de desuscripción y una **lista de supresión** con nombre y tabla propias — `SuppressionEntry` sobre `mailing_suppression_list`, con motivo tipado — para quien pida no recibir más comunicaciones.
4. **Sin cesión a terceros** con fines propios. El proveedor de IA se usa para puntuar avisos, no para tratar contactos (ver limitación DPA más abajo).
5. **Etiquetado de IA** en la interfaz (Art. 50 AI Act): las evaluaciones y recomendaciones se identifican como generadas por IA (CLA-418).

**Conclusión de la parte 3: en este momento, y con estas salvaguardas, el interés legítimo de Claesen no queda superado por los derechos del interesado.**

---

## Conclusión

**Prevalece el interés legítimo (Art. 6(1)(f)) para el tratamiento descrito**, limitado a: contactar profesionalmente a la empresa adjudicataria, usando exclusivamente los datos de contacto que el anuncio oficial publica, con una barrera humana previa a cada guardado, registro de procedencia, y vía de baja disponible.

**Este test se re-evalúa si ocurre cualquiera de estas cosas** — que es cuando deja de valer:

- Se empieza a **enriquecer** con fuentes externas (LinkedIn, registros mercantiles, compra de listas).
- Se empieza a puntuar o perfilar **personas** (no empresas).
- Se contacta a **consumidores** o a personas que no publicaron su contacto en el anuncio.
- Se automatiza el contacto **sin intervención humana**.
- La escala crece hasta hacer plausible un impacto sistemático sobre las personas.

---

## Limitaciones de este documento, dichas explícitamente

Este test **no** cierra las siguientes obligaciones, que siguen abiertas y no dependen de él:

1. **Política de retención: no existe.** Hoy un contacto promovido se conserva indefinidamente. *(Es el hueco más serio de esta evaluación y hay que decidirlo: ver "decisiones pendientes".)*
2. **Evaluación de necesidad de DPIA**: probablemente necesaria (concurren evaluación automatizada, tecnología nueva y posible escala; los criterios WP248 exigen DPIA con 2 o más de 9). **La confirmación contra las listas nacionales de la APD/GBA belga es asesoría legal, no una decisión técnica.**
3. **Registro de actividades de tratamiento** (Art. 30): por escribir.
4. **DPA con el proveedor de IA**: se usa Vertex AI para residencia UE, pero **el `.env` de producción sigue apuntando a `us-central1`** (CLA-576 pendiente de operación remota). **Es un incumplimiento activo de la residencia declarada y se corrige con una variable de entorno.** El DPA firmado y la confirmación de no-entrenamiento siguen pendientes.
5. **Alfabetización en IA (Art. 4 AI Act)**: obligación vigente; falta la documentación y **designar al responsable interno del uso de IA**.
6. **NIS2** según la transposición belga: probablemente no aplica, pero las medidas del Art. 32 RGPD son obligatorias igualmente.

## Decisiones pendientes, y de quién son

| Decisión | De quién |
|---|---|
| **Firmar este test** (o mandarlo a revisar antes) | Claesen |
| **Designar al responsable interno del uso de IA** | Claesen |
| **Política de retención**: qué se conserva y cuánto | Claesen, con mi propuesta técnica |
| **Autorizar el cambio de `us-central1` a `europe-west1` en producción** | Claesen (operación remota) |
| **Necesidad de DPIA según listas APD/GBA, NIS2 y redacción del DPA** | **Asesor legal** |

---

*Documento redactado a partir de lo que el sistema hace medido en el código y en la base, no de lo que se pretende que haga. Las referencias a tablas, campos y tickets están para que un revisor pueda verificarlas.*
