# Mercado público belga: lo que el sistema ve hoy

> Informe para gerencia · 2026-11-20, **actualizado el 2026-11-30** · Tickets CLA-716 (viabilidad), CLA-727 (conector de demo), CLA-747 (orden por encaje) y CLA-749 (actualización).
> Datos medidos contra las fuentes reales (BOSA / publicprocurement.be y TED) en un entorno de desarrollo. Ninguna cifra es estimada salvo donde se indica.

## En tres frases

1. **Por TED, Claesen ve una fracción chica del mercado belga.** Con el mismo alcance (iluminación, electricidad, mástiles, instalaciones deportivas), BOSA publicó **1.289** avisos entre enero y septiembre de 2026 y TED **351**, es decir **3,7 veces más**. Al menos el **73 %** de lo que hay en BOSA no aparece en TED.
2. **El sistema ya encuentra trabajo que Claesen ganó.** En BOSA aparecen **4 contratos adjudicados a Claesen en 2026**, y **2 de ellos no existen en TED**. Gerencia puede verificar los cuatro.
3. **Al 30 de noviembre hay 65 licitaciones abiertas dentro del alcance**, y el sistema pone arriba **3 de iluminación pura**. La primera, *Standaard lichtmasten* de Fluvius (el comprador de 3 de los 4 contratos ganados), **cierra hoy**.

## 1. Contratos ganados por Claesen que el sistema encontró

Es la prueba de que los datos son reales: gerencia conoce estos contratos.

| Publicado | Comprador | Contrato | ¿Está en TED? |
|---|---|---|---|
| 2026-09-08 | Fluvius System Operator | SOV Wevelgem – Sportterreinen | **No, solo en BOSA** |
| 2026-06-03 | Fluvius System Operator | SOV Brugge – Gulden Kamer | Sí (381782-2026) |
| 2026-06-03 | Fluvius System Operator | SOV Dilbeek – Voetbalveld Brusselweg | Sí (379893-2026) |
| 2026-01-26 | Gemeente Heuvelland | Vervangen van bestaande terreinverlichting door ledverlichting | **No, solo en BOSA** |

- Los cuatro llevan el número de empresa de Claesen (**0413.993.228**), aunque el nombre aparezca escrito de tres maneras: *Claesen BVBA*, *Claesen NV* y *Claesen Verlichting*.
- Se revisaron **todos los ganadores de las 745 adjudicaciones** de BOSA en 2026 (726 hasta el 20-11 y 19 más hasta el 30-11), no solo el primero de cada aviso. No hay otras victorias de Claesen.
- En TED, la búsqueda de ganador "Claesen" en 2026 devuelve solo esos dos contratos.

## 2. Licitaciones de iluminación abiertas ahora

Son publicaciones de BOSA con plazo vigente al **2026-11-30**: 65 licitaciones dentro del alcance, en el orden en que el sistema las muestra. Las tres primeras son las de iluminación pura (código CPV de iluminación):

| Cierra | Comprador | Objeto |
|---|---|---|
| **2026-11-30 (hoy)** | Fluvius System Operator | Standaard lichtmasten |
| 2026-12-10 | Kaaitheater vzw | Transformatie en vernieuwing – Theaterverlichting |
| 2027-01-12 | RA Clavinoise | Aménagement de l'éclairage actuel et passage au LED *(nueva desde el 20-11)* |

También son de iluminación, pero el sistema no lo detecta porque no traen un código CPV de iluminación. Quedan en el grupo del medio y **una persona tiene que mirarlas**:

| Cierra | Comprador | Objeto |
|---|---|---|
| 2026-12-08 | Université de Liège | Mise en conformité électrique et remplacement des éclairages, bâtiment B20 |
| 2026-12-17 | Agentschap Facilitair Bedrijf | Rosas: Relighting van de site & werken HVAC gebouw C |

Ya cerraron, entre el 24 y el 27 de noviembre: el alumbrado público del Jubelpark (Beliris), *LED-verlichting Sint-Maartensdal* (Dijledal) y la iluminación de la estación de Châtelet (Infrabel). Cada fila tiene en el sistema el enlace a su página en publicprocurement.be.

Además del filtro por título, hay licitaciones deportivas abiertas que el sistema puntúa alto: una pista de hockey en Plainevaux, un polideportivo en Manderfeld y canchas de pádel en Chastre. **Una persona tiene que confirmar** si en ellas entra la iluminación.

## 3. Quién gana la iluminación pública belga

Ganadores más frecuentes en adjudicaciones BOSA de 2026 con iluminación en el título:

| Empresa | Adjudicaciones |
|---|---|
| FACE BVBA | 3 |
| Niagara bv | 3 |
| Blachère Illumination Belgique | 3 (probablemente iluminación navideña; hay un *Huur kerstverlichting* en la muestra. Si se confirma, no es competencia directa) |
| Jacops NV · EWAL Technics · EcoBeam · PACT Solutions · Varda · Controllux · Genetec · ZG Lighting Benelux | 2 cada una |

**Límite:** son números chicos, se cuenta el primer ganador de cada aviso y el filtro es por título. Sirve para saber a quién mirar, no como cuota de mercado.

## 4. Qué aporta el sistema que una alerta por email no da

La pregunta que hay que responder es: *si gerencia recibe las alertas por email, ¿qué agrega la aplicación?*

- **Un solo lugar y sin duplicados.** BOSA y TED juntos, sin repetir lo que aparece en ambos. En esta carga, 10 publicaciones se descartaron por estar ya en TED.
- **El ganador de cada adjudicación.** Una alerta avisa que hay una licitación. El sistema además dice quién ganó las anteriores del mismo comprador (y por eso encontró las cuatro victorias de Claesen) y quién gana cada tipo de trabajo.
- **Un primer orden por encaje.** Las 75 licitaciones abiertas en alcance se evaluaron con IA alojada en la UE.
- **Memoria.** Quién revisó cada aviso, por qué se descartó y qué se ofertó. Un buzón no lo guarda.

## 5. Lo que todavía no funciona bien (dicho sin rodeos)

- **El orden por encaje se corrigió el 2026-11-29 (CLA-747), pero sigue sin decidir solo.**
  - **Antes:** *Openbare verlichting in het Jubelpark* sacaba **66** y un lote de vivienda **89**. Tenían el mismo encaje técnico y solo los separaba el plazo. Además, ninguna lista estaba ordenada por puntaje.
  - **Ahora:** el encaje distingue la iluminación propiamente dicha (mástiles, equipos e instalación de alumbrado) de la obra general que trae un código eléctrico. El plazo ya no resta puntaje: queda como desempate y como alerta. Las listas se ordenan por encaje.
  - **Lo que hay arriba hoy** (65 licitaciones abiertas al 2026-11-30): *Standaard lichtmasten* (Fluvius), la iluminación escénica del Kaaitheater y *RA Clavinoise – passage au LED*. Debajo, el grupo de electricidad general y obra deportiva, ordenado por fecha de cierre.
  - **Límite que se acepta a propósito:** el sistema se guía por los códigos CPV, no por el texto del título. Por eso un aviso de iluminación sin código de iluminación (por ejemplo, *remplacement des éclairages du bâtiment B20*, de la ULiège) queda en el grupo medio. **Una persona sigue revisando la lista**: el sistema la ordena, pero no decide.
- **Falta el valor estimado.** La búsqueda de BOSA no lo publica, así que **las 75 quedaron en "necesita revisión"**. Esto es deliberado: el sistema no da por rentable algo cuyo valor no conoce.
- **La conexión con BOSA es de demostración.** Usa la misma interfaz que la web pública de BOSA, que no está documentada ni garantizada y puede cambiar sin aviso. Se usa solo internamente, a ritmo bajo y sin redistribuir datos. **No sirve para producción.**

## 6. Qué necesitamos de gerencia

1. **La conexión estable con BOSA** (CLA-414). Hay dos caminos: crear el perfil de búsqueda en publicprocurement.be para recibir las alertas por email, o pedir a BOSA acceso oficial. Cualquiera de los dos reemplaza la conexión de demostración.
2. **Las categorías y clases de *erkenning* de Claesen.** Cada aviso de BOSA dice qué *erkenning* exige. Con ese dato, el sistema puede descartar automáticamente lo que Claesen no puede ofertar.
3. **Una revisión de las 8 licitaciones abiertas de la sección 2.** Son decisiones con fecha: la primera cierra el 24 de noviembre.

## Método y límites

- **Ventana de medición:** BOSA y TED, 2026-01-01 a 2026-09-30, mismo alcance de 19 códigos CPV. En BOSA hay 1.289 publicaciones (1.146 procedimientos). En TED hay 351 (282 licitaciones y 61 adjudicaciones).
- **Cota del 73 %:** si las 351 de TED estuvieran todas en BOSA, igual quedarían al menos 938 avisos de BOSA fuera de TED.
- **Carga en el sistema:** BOSA del 2026-01-01 al 2026-11-20, con 1.505 publicaciones leídas, 1.495 incorporadas, 10 duplicados de TED descartados y 0 errores. **Actualización del 2026-11-30:** desde el 20-11 se leyeron 50 publicaciones; hay 33 nuevas, 3 duplicados de TED y 0 errores.
- **Adjudicaciones:** 726 hasta el 20-11 (672 con ganador publicado y 567 empresas ganadoras distintas), más 19 nuevas hasta el 30-11 (15 con ganador).
- **Evaluación (scoring v2, CLA-747):** las 65 licitaciones abiertas al 30-11, todas con extracción de IA exitosa. Todas siguen en "necesita revisión": BOSA no publica el valor estimado (solo 2 de 52 lo traen) y los requisitos todavía no se reconocen.
- **Filtro de iluminación:** coincidencia de palabras en el título (NL/FR/DE/EN). Puede dejar afuera avisos cuyo título no menciona la iluminación.
- **Ambiente:** todo se midió en el entorno de desarrollo. **No hay nada desplegado en producción.**
