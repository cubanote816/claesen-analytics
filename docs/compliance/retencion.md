# Propuesta de política de retención

**Estado: BORRADOR. Requiere una decisión de Claesen. No es cumplimiento hasta que se apruebe.**

**Problema que resuelve:** hoy **no existe ninguna política de retención**. Un contacto promovido se conserva **indefinidamente**. Cero `prunable`, cero purgas, nada — medido en Prospects y Opportunities.

**Por qué es el hueco más serio:** una retención sin límite es exactamente lo que inclina al "sí" el **criterio 5 de WP248 (gran escala)** en la pre-evaluación de DPIA. **Decidir la retención puede ser lo que decida si hace falta una DPIA.**

**Versión:** 1.0 — 2026-09-28 · **Decisión:** *(pendiente)*

---

## Qué se guarda, y qué de eso es personal

| Dato | Tabla | ¿Personal? |
|---|---|---|
| Contacto de una empresa adjudicataria: nombre, email, teléfono, dirección | `prospects_locations` | **Sí** |
| Nombre de contacto del prospecto | `prospects.contact_person` | **Sí** |
| Procedencia de una promoción: adjudicación, fecha de lectura, quién, cuándo | `prospects_works_lead_promotions` | **Indirectamente** (apunta a un prospecto) |
| Lista de supresión (quien pidió no recibir más) | `mailing_suppression_list` | **Sí** |
| Avisos y adjudicaciones de TED, incluido `winner_name` | `opportunities_notices` | **Solo si el ganador es persona física** (autónomo) |
| Compradores públicos | `opportunities_buyers` | **No** (solo el nombre de la organización) |
| Leads de empresa, sin contacto | `prospects_works_leads` | **No** |
| Envíos y eventos de campaña | `mailing_messages`, `mailing_message_events` | **Sí** (vinculan a una persona) |

**Fuera de alcance de este documento:** la base de **clubes deportivos**, que es anterior a este módulo y responde a otra relación (federaciones y suscripción). Necesita su propia decisión.

---

## El argumento que permite ser corto sin perder nada

**Estos datos son re-obtenibles.** El anuncio que publicó el contacto de una empresa adjudicataria **se vuelve a publicar cada vez que esa empresa vuelve a ganar algo** — y esa es justamente la situación en la que interesa llamarla.

Es decir: **no hace falta conservar el contacto para volver a tenerlo.** Conservarlo mucho tiempo no compra capacidad comercial; compra riesgo. Eso es lo que hace que una retención corta sea defendible aquí y no en otros tratamientos, donde el dato es irrepetible.

---

## Propuesta

| Dato | Retención propuesta | Por qué |
|---|---|---|
| **Contacto de empresa adjudicataria** | **12 meses desde la última interacción**; si nunca hubo interacción, 12 meses desde la promoción | El propósito —"llamar por el contrato que acaba de ganar"— caduca en meses. Pasado ese plazo, si vuelve a ganar, el dato se re-obtiene de la fuente |
| **Contacto de club deportivo** | *Fuera de alcance*: requiere decisión propia | Relación distinta (suscripción) |
| **Envíos y eventos de campaña** | **24 meses** | Trazabilidad comercial de lo enviado; más allá no aporta |
| **Procedencia de la promoción** (`works_lead_promotions`) | **Conservar**, desvinculada si el contacto se purga | Es la **evidencia de responsabilidad** (Art. 5.2): de qué adjudicación salió, cuándo se leyó, quién lo decidió. Con el contacto purgado, la fila mantiene el número de adjudicación y las fechas y **ya no identifica a nadie** |
| **Lista de supresión** | **Conservar sin límite**, con el mínimo de datos | Es lo que permite **honrar** una oposición. Borrarla haría que la próxima campaña volviera a escribirle a quien pidió no ser escrito. Su base legal es la propia obligación de respetar la oposición, no el interés comercial |
| **Avisos, adjudicaciones, leads de empresa** | **Conservar** | No son datos personales *(salvo el nombre de un autónomo, que se trata como el resto de datos de empresa: es una denominación comercial publicada)* |

### Las tres opciones, para que la decisión sea explícita

| Opción | Retención del contacto | A favor | En contra |
|---|---|---|---|
| **A — Corta** | 6 meses | Mínima exposición; muy defendible ante una DPIA | Un contacto que no se llamó en 6 meses se pierde como lead hasta que vuelva a ganar |
| **B — Propuesta** | **12 meses** | Cubre un ciclo comercial completo; el dato sigue fresco cuando interesa | — |
| **C — Larga** | 36 meses | Menos re-obtenciones | Alarga la retención indefinidamente en la práctica y **refuerza el criterio 5 de gran escala** |

**Recomendación: B.** Un año cubre el ciclo real de una llamada comercial —y el retraso con que a veces se decide la subcontratación— sin convertir la base en un archivo.

---

## Cómo se implementaría

Sigue un **precedente que ya existe en el repositorio**, no hay que inventar nada: `SafetyAdoptionMetricsService::purgeOldEvents(90)` con su comando programado, que agrega métricas y purga lo viejo.

1. Un comando programado (por ejemplo `prospects:purge-stale-contacts`) con `withoutOverlapping()`, siguiendo el patrón del job que ya purga eventos de Safety.
2. **Purgar es borrar los datos de contacto, no la fila del prospecto**: la empresa sigue en el CRM como lead, sin persona. Eso conserva el valor comercial y elimina el dato personal.
3. **Registrar cada purga** (cuántos, cuándo) — la propia retención tiene que ser auditable.
4. Un test que fije el comportamiento, y el comando en la lista de tareas programadas —que hoy es de **tres** y pasaría a cuatro, con la guarda de `ModuleInertnessTest` actualizándose a propósito.

**No se implementa hasta que la retención esté decidida.** Programar una purga con un plazo que nadie eligió sería peor que no tener ninguna.

---

## Qué NO resuelve

1. **La decisión**, que es el objeto de este documento.
2. **La base de clubes deportivos**, que necesita su propia política.
3. **Los respaldos**: una purga en la base de datos no borra lo que ya está en una copia de seguridad. Si la retención va a ser corta y la exposición importa, hay que decidir también **cuánto viven los respaldos**.
4. **La relación con la DPIA**: decidir esto alimenta el criterio 5 de `pre-evaluacion-dpia.md`; conviene decidir la retención **antes** de encargar la DPIA, para que el documento no tenga que evaluar un tratamiento sin plazo.

---

*Esta propuesta no es asesoría legal. Es una decisión de diseño con su justificación, para que la revise quien corresponda y la apruebe quien decide.*
