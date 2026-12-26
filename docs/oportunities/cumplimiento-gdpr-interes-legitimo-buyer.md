# CLA-442 (OPP-012) — RGPD: test de interés legítimo (Art. 6(1)(f)) y minimización — datos de `Buyer`

> **BORRADOR — pendiente de revisión legal y de negocio.** No sustituye
> asesoría legal profesional ni la evaluación de necesidad de DPIA (ver
> documento separado). No decide política de privacidad pública final.

## Hallazgo previo, verificado contra el código (2026-09): el alcance real es menor al que asumía el ticket

El ticket original habla de "datos de contacto de funcionarios de compras
en `Buyer`/`Contact`". Verificado contra los tres conectores existentes
(`TedNoticeMapper`, `TenderNedRecordMapper`, `NrwNoticeMapper`,
`Modules/Opportunities/Services/`) y el modelo `Buyer`
(`Modules/Opportunities/Models/Buyer.php`):

- **No existe ningún modelo `Contact` en el módulo.**
- `Buyer` solo tiene `display_name` (nombre de la organización compradora),
  `external_buyer_id`, `evidence_locator`, `evidence_sha256`, `observed_at`.
  **Ningún conector mapea hoy un nombre de persona, email o teléfono a
  ningún campo de `Buyer`.**
- Los avisos fuente **sí contienen a veces un nombre de persona real** —
  ejemplo verificado en un aviso NRW real: `<CONTACT_PERSON>Frau
  Scharfenberger</CONTACT_PERSON>`, `<E_MAIL>` con dirección personal o
  funcional. **Ese campo existe en el XML fuente pero ningún mapper lo lee
  ni lo persiste hoy.**

**Conclusión:** hoy, el sistema no trata datos personales de funcionarios
de compras de forma estructurada — solo el nombre de la organización
(dato de persona jurídica, fuera del RGPD). Este documento establece el
test de interés legítimo **de forma preventiva**, para que exista una base
legal documentada *antes* de que un ticket futuro extienda algún mapper
para capturar `CONTACT_PERSON`/`E_MAIL` — no para justificar un tratamiento
que ya esté ocurriendo.

## Test de interés legítimo (Art. 6(1)(f) RGPD) — de tres pasos (WP217)

Aplicable si en el futuro se captura el nombre/contacto profesional de un
funcionario de compras publicado en un aviso oficial.

### 1. Prueba del interés (¿es legítimo el interés perseguido?)

Interés perseguido: identificar correctamente al organismo comprador y a
su punto de contacto oficial para evaluar y, en su caso, presentar una
oferta a una licitación pública — una actividad comercial legítima
(participación en contratación pública) sobre un dato que el propio
organismo comprador **ya hizo público** como parte de un procedimiento
legal (obligación de publicidad de la contratación pública). Es un interés
real, concreto, presente — no especulativo.

### 2. Prueba de la necesidad (¿es necesario tratar este dato para lograr el interés?)

Sí, de forma limitada: el nombre y el contacto profesional del punto de
contacto de un aviso son el medio previsto por el propio organismo
comprador para que un interesado en la licitación se comunique con él
(preguntas, aclaraciones). No existe una alternativa menos invasiva para
lograr ese mismo fin específico (identificar a quién dirigirse) — pero
esto **no** justifica ir más allá de lo publicado (ver minimización abajo).

### 3. Prueba de ponderación (¿prevalece el interés sobre los derechos del interesado?)

Factores a favor del tratamiento:

- El dato ya es público, publicado por el propio organismo comprador (no
  el funcionario individualmente) como parte de una obligación legal de
  transparencia en la contratación pública.
- El contexto es estrictamente profesional — un cargo/función de compras
  públicas, no una faceta privada de la persona.
- El funcionario, al ser designado punto de contacto en un aviso público,
  puede razonablemente esperar ser contactado por licitadores interesados
  — esto es expectativa razonable (WP217, factor central de la ponderación).

Factores en contra / mitigaciones necesarias:

- El interesado no dio su consentimiento a Claesen específicamente — pero
  el consentimiento no es la base legal aquí, el interés legítimo sí lo
  permite cuando la ponderación es favorable.
- **Minimización obligatoria:** tratar únicamente lo publicado en el aviso
  oficial (nombre, cargo/función, contacto profesional). **No enriquecer
  con LinkedIn, registros mercantiles, ni ninguna otra fuente**, sin una
  justificación reforzada y documentada aparte — esto es una línea roja
  explícita del ticket original, no una recomendación genérica.
- **Finalidad limitada:** el dato solo se usa para el fin de la
  licitación concreta a la que pertenece el aviso — no para prospección
  comercial general del funcionario, ni para ningún perfil acumulativo
  cross-licitación.
- Derecho de oposición (Art. 21 RGPD) debe estar disponible — el
  interesado puede oponerse en cualquier momento; su ejercicio requiere un
  proceso de borrado o restricción sobre `Buyer` (no diseñado en esta
  investigación — dependencia futura si se implementa la captura real).

### Conclusión preliminar (sujeta a revisión legal)

El interés legítimo **parece** ser una base legal defendible para el
escenario descrito, condicionado estrictamente a la minimización y
finalidad limitada arriba. Esto es un análisis preliminar, no una
autorización legal firme — requiere revisión por quien tenga
responsabilidad legal/de protección de datos en Claesen antes de que
cualquier ticket futuro implemente la captura real de estos campos.

## Registro de procedencia y fecha — ya implementado (EDPB 03/2026)

Las Directrices EDPB 03/2026 sobre *web scraping* exigen registrar
procedencia y fecha de cada dato extraído. **Esto ya existe en el esquema
actual**, verificado contra las migraciones:

- `opportunities_buyers.evidence_locator` (URL de origen), `evidence_sha256`
  (hash del contenido de origen, nullable), `observed_at` (cuándo se
  observó) — `Modules/Opportunities/database/migrations/2026_09_11_100001_create_opportunities_processes_and_buyers_tables.php`.
- El mismo patrón existe en `opportunities_notices` (`evidence_locator`,
  `evidence_sha256`, `observed_at`, `published_at`).

No se requiere ningún cambio de esquema para cumplir este punto — ya está
cubierto por el diseño de CLA-410 (fundación del módulo), antes de que
este ticket de cumplimiento existiera. Este documento solo lo señala como
evidencia de cumplimiento ya existente, no propone nada nuevo.

## Pendiente de decisión de negocio/legal (fuera de este documento)

- Confirmación legal formal del test de interés legítimo arriba.
- Diseño del proceso de oposición/borrado (Art. 21) si se implementa la
  captura real de `CONTACT_PERSON`/`E_MAIL`.
- Política de privacidad pública que explique este tratamiento (no
  redactada aquí — depende de decisiones de negocio sobre qué más
  comunicar).
