# Módulo `Magazijn` (KNX-77)

Recuento de stock por código de barras para el almacén de Electro Bertels. Copia los artículos de CAFCA Bertels (solo lectura) a un espejo MySQL y guarda los conteos que se hacen en el almacén. Entregado aparte y probado en un Laravel 13 limpio; integrado en este backoffice con KNX-77. La pantalla Filament es KNX-78.

## Qué hay que configurar en un entorno

1. `php artisan migrate`. Crea las tablas con el prefijo `magazijn_` (`magazijn_sync_runs`, `magazijn_products`, `magazijn_stock_levels`, `magazijn_stock_counts`, …). Las migraciones posteriores solo añaden columnas o tablas (KNX-83: columnas `cafca_position` y `app_*` en `magazijn_products` y la tabla `magazijn_location_changes`).
2. Variables de `.env` (opcionales):

| Variable | Para qué |
| --- | --- |
| `MAGAZIJN_CAFCA_CONNECTION` | Conexión SQL Server de CAFCA Bertels. Por defecto `sqlsrv_bertels`, la misma que usa `BertelsCafca` (necesita `DB_DATABASE_SQLSRV_BERTELS`). |
| `MAGAZIJN_CAFCA_BARCODE_COLUMN` | Columna de `stock` con el código de barras (por defecto `ref`, donde la sonda de solo lectura encontró el EAN-13 de 2236 artículos; `call_id2` no). |

3. `php artisan magazijn:sync`. Después corre sola cada hora, de 6:00 a 18:00 (la de las 19:00 no se dispara) (`withoutOverlapping`).

El módulo lee a través de su propia copia de la conexión (`magazijn_cafca`), idéntica a la configurada. Así el bloqueo de escrituras no afecta a la conexión compartida.

## Acceso a la API

`/api/v1/magazijn/*` exige `auth:sanctum` y la regla `Modules/Magazijn/Support/MagazijnAccess` (vía `EnsureBertelsPanelAccess`), la misma que usan las pantallas del panel `bertels`: cualquier `super_admin` activo, sea de la organización que sea (KNX-81), o una persona activa de Electro Bertels con acceso al panel. Cualquier otro usuario de Claesen recibe 403. La lista está en `config('magazijn.middleware')`.

| Método | Ruta | Para qué |
| --- | --- | --- |
| GET | `me` | Usuario con sesión: `{ id, name, email }` |
| GET | `summary` | Totales: activos, contados, contados hoy, último sync |
| GET | `products` | Lista del espejo (`search`, `filter=all\|counted\|pending`), 30 por página |
| GET | `products/lookup?barcode=` | Busca por código de barras (UPC-A y EAN-13 equivalen); si falta en el espejo, lo trae de CAFCA |
| GET | `products/search?term=` | Búsqueda en vivo en CAFCA (`art_id-art_type`, referencia, palabras del nombre); si CAFCA no responde, usa el espejo |
| GET | `products/suggest?term=&zone=` | MAG-29: autocompletado mientras se escribe, **solo el espejo** (nunca CAFCA; límite `magazijn-product-suggest` 240/min). `term` recortado: 1 cifra o 2–100 caracteres, si no 422 (`errors.term`). Solo activos; coincide por prefijo de `cafca_id`, referencia contiene, prefijo de código de barras (UPC-A/EAN-13 equivalen) o todas las palabras en el nombre. Orden: exactos (referencia, id, código), luego prefijos (referencia, id, código, nombre), luego el resto, luego por referencia. MAG-31: `zone` opcional (recortada, máx. `Zones::MAX_NAME`, si no 422 `errors.zone`; misma comparación que `products?zone=`, `Zones::zoneSql()`): orden = exactos (cualquier zona), luego los productos de esa zona, luego el resto, cada grupo con el orden de arriba; sin zona, zona vacía o desconocida, el orden de siempre; qué coincide, el tope y la forma no cambian. Máx. 8: `{ products: [ProductResource…] }` con el payload completo (`Product::PAYLOAD`); `{ products: [] }` si nada. Lógica en `Services/ProductAutocomplete` |
| GET | `brands` | MAG-29: `{ brands: [...] }`, las marcas distintas y no vacías de los productos activos del espejo (recortadas; mayúsculas y espacios no cuentan; se conserva la grafía más usada, como `ProductSuggestions::normalizeBrand`), ordenadas por número de productos desc y luego por nombre; máx. 1000. Solo el espejo; límite `magazijn-brands` 60/min |
| POST | `products/{id}/counts` | Guarda un conteo (`quantity`, `expected_version`, `client_uuid`); reintentos con el mismo `client_uuid` no cuentan dos veces; versión vieja → 409 |
| GET | `warehouses` | Almacenes de CAFCA conocidos por el espejo (`{ warehouses: [...] }`, orden natural) |
| PUT | `products/{id}/location` | Asigna o cambia la ubicación desde la app (`warehouse`, `position`) a un artículo sin posición en CAFCA; 422 si tiene posición en CAFCA, el almacén no es de CAFCA o la posición está vacía o pasa de 100 caracteres |
| DELETE | `products/{id}/location` | Quita la ubicación asignada desde la app (422 si el artículo tiene posición en CAFCA) |
| GET | `products/{id}/photo` | MAG-28: el fichero de la última foto del producto (mime guardado, `Cache-Control: private, max-age=86400`); 404 sin foto. Límite `magazijn-photo` 240/min |
| GET | `candidates?status=&search=` | MAG-11: candidatos (productos que aún no están en CAFCA), 30 por página; `status` acepta `pending`, `existing`, `created_in_cafca`, `rejected` y, desde MAG-32, `duplicate`. `latest_count` es el último conteo **no anulado** (MAG-32), o `null` |
| POST | `candidates` | MAG-11: crea un candidato `pending` (idempotente por `client_uuid`). MAG-32: `force` (boolean, opcional) y respuesta con `repeated`; ver «Anti-duplicados de productos nuevos (MAG-32)» abajo |
| POST | `candidates/suggest` | MAG-11: «¿Es uno de estos?». MAG-32: los candidatos sugeridos incluyen `created_in_cafca` (nunca `existing`, `rejected`, `duplicate`) y llevan su `status`. No escribe nada |
| GET | `candidates/{id}/photos/{media}` | MAG-28: el fichero de una foto del candidato; 404 si esa foto no es de ese candidato. Mismo límite `magazijn-photo` |
| GET | `export?scope=counted\|all` | Excel (`Inventaris <año>` + `Tellingen`), ver «Excel» abajo |

## Ubicación asignada desde la app (KNX-83)

Un artículo sin posición en CAFCA (`magazijn_products.cafca_position` nulo; hoy `location` guarda entonces el nombre del almacén) puede recibir una ubicación desde la app o el panel: almacén de CAFCA + posición (texto, máx. 100). Cualquiera con acceso a Magazijn (`MagazijnAccess`).

- **Datos.** `app_warehouse`, `app_position`, `app_location_by`, `app_location_at` en `magazijn_products`; el sync **nunca** los escribe, salvo para borrarlos (ver abajo). Historial en `magazijn_location_changes` (`set`, `change`, `remove`, `cafca_override`; antes/después de almacén y posición, usuario nulo en `cafca_override`).
- **Un solo servicio.** `Services/AppLocation` (asignar, quitar, lista de almacenes, elegibilidad, historial). La API y las acciones del panel lo usan; no hay otro camino de escritura. Guardar los mismos valores no escribe historial.
- **Ubicación mostrada.** La posición de CAFCA si existe; si no, la de la app; si no, el comportamiento de antes (nombre del almacén). `ProductResource` mantiene `warehouse`/`location` como valores mostrados y añade `location_source` (`cafca` | `app` | null) y `app_location` (`{ warehouse, position, by, at }` o null). El Excel, el panel y `products?search=` (que también busca `app_position`/`app_warehouse`) usan la misma regla (`Product::effectiveLocation()`).
- **CAFCA manda.** En `ProductMirror` (sync programado, «Sync now» y copias por consulta), si CAFCA trae posición para un producto con ubicación de la app, se vacían los campos `app_*` y se escribe una fila `cafca_override` (sin usuario) en la misma transacción. Sin posición en CAFCA, la ubicación de la app se mantiene.
- **Panel.** Voorraad: insignia ámbar en la lista, filtro «Locatie uit de app», acciones asignar/cambiar y quitar (fila y página del producto) y el historial en la página del producto (`LocationChangesRelationManager`, solo lectura).
- **Excel.** Las celdas Magazijn/Positie de esas filas llevan fondo ámbar claro y, bajo el subtítulo, una leyenda «Oranje = locatie toegewezen in de app, nog niet in CAFCA» (solo si hay alguna). Sin fórmulas.
- **Flujo de oficina.** Filtro «Locatie uit de app» → escribir la posición en CAFCA → «Sync now».
- `GET warehouses` devuelve los almacenes de los productos activos del espejo. `PUT`/`DELETE …/location` tienen su propio límite (`magazijn-location`, 60/min).

## Asistente AI "Invullen met AI" (MAG-15)

`POST /api/v1/magazijn/candidates/analyze` lee 1–3 fotos de una caja y propone `description` (neerlandés, estilo CAFCA), `brand`, `supplier_reference`, `unit` y `barcode` (solo con dígito de control EAN-8/UPC-A/EAN-13 válido). No guarda nada. Interruptor `MAGAZIJN_AI_ENABLED` (apagado por defecto); `GET /me` trae `ai_assistant`.

- Magazijn solo conoce la interfaz `Ai\ProductPhotoReader` (enlazada en `MagazijnServiceProvider` a `Ai\IntelligenceProductPhotoReader`). Las reglas (prompt con el espejo, marca/unidad/código de barras) viven en `Services\ProductPhotoAnalyzer` y valen para cualquier proveedor.
- **Cambiar de proveedor o modelo = configuración de Intelligence**, tarea `product_photo_analysis`: `AI_PRODUCT_PHOTO_ANALYSIS_PROVIDER` / `AI_PRODUCT_PHOTO_ANALYSIS_MODEL` o el panel AI providers. Un proveedor nuevo = un driver de Intelligence que acepte `TextGenerationRequest::$images` + `'vision' => true` en su config; sin cambios aquí.
- Uso y coste: feature `product_photo_analysis`, módulo `magazijn`. Los tests usan el proveedor `fake` de Intelligence; jamás un proveedor real.

## Datos que faltan: sugerencias y foto del producto (MAG-21 / MAG-22)

Cuando a un producto le falta el código de barras o la marca, la app lo sugiere después del conteo, sin bloquear. Nada va a CAFCA ni cambia el producto.

- `POST /api/v1/magazijn/products/{id}/suggestions` `{client_uuid, barcode?, brand?, source: scan|ai|manual}` → 201 `{suggestions:[{id, field, value, source, status, suggested_at}]}` (200 si es el reintento de la misma petición; 409 sin cuerpo si el uuid es de otro usuario). 422 si ambos vacíos, dígito de control inválido (`Barcode::isValid`), fuente desconocida o marca > 100. 409 `{"error":"barcode_taken","product":{id,reference,name}}` si el código ya es de otro producto del espejo (UPC-A y EAN-13 con 0 delante cuentan igual).
- `POST /api/v1/magazijn/products/{id}/photos` multipart `photo` (jpeg/png/webp ≤ 5 MB) → 201 con el producto. Colección `photos` de `Product` (Media Library).
- El producto de la API gana `photo_url` (última foto o `null`) y `pending_suggestions` (`{barcode?, brand?}`, `{}` si no hay).
- MAG-28: las fotos van **por la API**, no por `/storage`. El origen de la app (bertels.neluvora.com) solo proxea `/api` y `/sanctum`, así que la URL pública de `/storage` no llegaba al móvil. `photo_url` es ahora una ruta relativa al origen de la app, `/api/v1/magazijn/products/{id}/photo?v={media_id}` (`Product::apiPhotoUrl()`, `route(..., absolute: false)`; `v` = id de la última foto, así una foto nueva es una URL nueva) y `photos[].url` del candidato es `/api/v1/magazijn/candidates/{id}/photos/{media_id}`. `Http/Controllers/PhotoController` sirve el fichero guardado (mime propio, `Cache-Control: private, max-age=86400`, nunca redirige a `/storage`) con el mismo acceso que el resto de la API (también el invitado) y el límite `magazijn-photo` (240/min). El fichero lo elige la base de datos, nunca una ruta de la petición (`{id}`/`{media}` solo numéricos), y la foto de un candidato solo se sirve si pertenece a ese candidato (colección `photos`); si no, 404. El panel no cambia: sigue con `getUrl()`.
- `Services\ProductSuggestions` es el único punto que crea o cierra sugerencias. Marca: se normaliza a la grafía ya usada en el espejo (sin distinguir mayúsculas ni espacios), si no se guarda como se escribió (recortada). Hay una sola sugerencia `pending` por producto y campo: una nueva **actualiza esa fila** (valor, fuente, usuario, atribución de invitado, `suggested_at`); `created_at` queda como la primera vez. Una fila ya tratada no se toca y la siguiente sugerencia es una fila nueva.
- Estados: `pending`, `entered` (oficina), `rejected` (oficina, con motivo) y `filled_by_sync`: `ProductMirror::upsert` llama a `ProductSuggestions::closeFilledBySync` y cierra la pendiente de cada campo que CAFCA ya trae (cualquiera sea el valor; `resolved_by` queda null). Solo lee el espejo.
- Panel: Magazijn → Aanvullingen (`ProductSuggestionResource`, patrón B1: pestañas Waiting/Entered/Rejected/Filled by sync/All, columnas ordenables con vacíos al final, acciones "Ingevoerd in CAFCA" y "Afwijzen"). Stock muestra la miniatura de la foto.

## Anti-duplicados de productos nuevos (MAG-32)

Contrato en `docs/api/magazijn-v1-openapi.yaml`; guía de usuario en `Modules/Magazijn/docs/user-guide` (`#candidates-app`, `#action-candidate-mark_duplicate`, `#action-candidate-candidate-counts-void_count`).

- **Freno del servidor** (`POST candidates`, `Services/CandidateRegistry::report`). Primero el control de `client_uuid`, sin cambios (mismo uuid y usuario → 200 el candidato existente; otro usuario → 409; dos peticiones simultáneas con el mismo uuid: se captura la violación de la clave única y se responde igual que el reintento, nunca 500). Después, sin `force=true`: si el mismo informante (mismo `reported_by` y, si es invitado, el mismo `guest_cafca_user_id`) tiene un candidato `pending` o `created_in_cafca` de los últimos 10 minutos (`CandidateRegistry::REPEAT_WINDOW_MINUTES`) con el mismo código de barras normalizado, la misma referencia de proveedor normalizada (`CandidateMatcher::normalizeReference`) o la misma descripción (recortada, minúsculas, espacios colapsados) → no se crea candidato ni conteo y responde **200** con el candidato más reciente y `"repeated": true`. Las demás respuestas (201 creado, 200 reintento de uuid) llevan `"repeated": false`. Con `force=true`, otro usuario, un candidato de más de 10 minutos o con estado `existing`/`rejected`/`duplicate`, o sin campo en común → se crea como siempre. Los valores vacíos nunca coinciden.
- **Sugerencias** (`Services/CandidateMatcher`, usadas por `candidates/suggest` y `refresh`): incluyen candidatos `created_in_cafca` y cada sugerencia de tipo candidato lleva `status`.
- **Telling ongeldig maken** (panel, solo candidatos): columnas `voided_at`, `voided_by`, `void_reason` en `magazijn_candidate_counts` (migración aditiva). Acción de fila en el gestor de relación de conteos, solo para un conteo no anulado de un candidato `pending`; motivo obligatorio de 1–500 caracteres; no se borra nada (el conteo sigue en el historial, tachado, con quién/cuándo/por qué). `Candidate::latestCount` (API `latest_count`, columna y vista del panel, `CandidateExport`), `CandidateResolver::markExisting` y la unión de duplicados ignoran los conteos anulados. Lógica en `CandidateResolver::voidCount`; acción en `app/Filament/Bertels/Magazijn/Actions/VoidCandidateCountAction`.
- **Dubbel van kandidaat…** (panel): estado `duplicate` (`Candidate::DUPLICATE`) y columna `duplicate_of_id` (migración aditiva). Acción sobre un candidato `pending` (fila y página de vista) que elige el original entre los otros candidatos `pending` o `created_in_cafca`; en una transacción con bloqueo, el duplicado pasa a `duplicate` con `duplicate_of_id`, `resolved_by` y `resolved_at`. Si el original está `pending` y sin conteo válido y el duplicado tiene uno, se añade al original un conteo con esa cantidad (nota `MAG-32: from duplicate #<id>`); si no, nada se mueve. El duplicado conserva sus conteos y fotos. Lógica en `CandidateResolver::markDuplicate`; acción en `Actions/MarkCandidateDuplicateAction`. El filtro `status=duplicate` de la API y las pestañas del panel lo aceptan.

## Excel (KNX-78 S8)

`Services/StockExport` genera el mismo archivo para la API y para el panel (`bertels-voorraad-<Y-m-d-Hi>.xlsx`).

- Hoja `Inventaris <año>`: título, línea «Geëxporteerd … · n artikelen», cabecera fija con filtro y columnas Magazijn, Positie, Artikelnummer, Barcode (texto), Omschrijving, EP, Aantal, Totaal (EP × Aantal, valor y no fórmula), Eenheid, Geteld door, Geteld op. Agrupado por magazijn (sin magazijn al final, «Zonder magazijn»), por posición en orden natural y referencia, con «Subtotaal <magazijn>» y «TOTAAL» al final. `scope=counted` solo lo contado; `scope=all` todos los activos, con Aantal/Totaal vacíos si no están contados.
- Hoja `Tellingen`: cada conteo o corrección (fecha, artículo, anterior, nuevo, diferencia, usuario), el más reciente primero.
- EP viene de `stock.costprice` de CAFCA, copiado por el sync a `magazijn_products.unit_price` (nullable, nunca expuesto en la API de la app). Sin precio, el total queda vacío.

## Confirmar la columna del código de barras

Ninguna columna de `stock` se llama "barcode". Por defecto se usa `ref`: una sonda de solo lectura contra CAFCA encontró el EAN-13 en `stock.ref` de 2236 artículos, y `call_id2` no lo tiene. Para confirmarlo con un artículo cuya etiqueta tengas delante:

```sql
SELECT TOP 5 art_id, art_type, call_id, call_id2, ref, supp_ref, descr_l1
FROM stock
WHERE '<CODIGO_DE_LA_ETIQUETA>' IN (call_id, call_id2, ref, supp_ref);
```

Si el código sale en `ref`, no hay que cambiar nada. Si sale en otra columna, ponla en `MAGAZIJN_CAFCA_BARCODE_COLUMN`. Si no aparece nada, puede estar en `mat_supplier.supp_ref` y habrá que adaptar la consulta. Tras cambiar de columna, `php artisan magazijn:sync` vuelve a leer los códigos.

## Qué lee de CAFCA

`stock` (artículos), `vendor` (marca), `stock_location` (posición) y `location` (almacén). Si un artículo está en varios sitios, el preferido va primero y el resto en "Ligt ook op". Solo ejecuta `SELECT`; cualquier otra consulta en esa conexión se bloquea.

## Tests

`bin/wt-test Modules/Magazijn/tests`. Usan un CAFCA simulado en SQLite (`tests/FakeCafca.php`). Falta probarlo contra un SQL Server real.

## Último conteo y último movimiento (MAG-23)

- **Origen.** `last_counted` = lo más reciente entre nuestro último conteo (`magazijn_stock_levels`: app, panel, invitado) y el último inventario de CAFCA (`stock_history.source = 11`), con `source` `app`|`cafca`. Una fila de inventario creada por nuestro write-back (su id está en `magazijn_cafca_writes.cafca_history_id`) cuenta como conteo de la app, nunca como de CAFCA. Empate = app. Regla única en `Services/LastCounted` (PHP para un producto, SQL para listas, filtros y orden del API y del panel).
- **Lectura incremental** (`Services/StockHistorySync`, dentro de `magazijn:sync`): solo `SELECT` por rangos de `id` (`magazijn.history.chunk` 25 000 ids por consulta, `magazijn.history.cap` 500 000 ids por corrida), cursor en `magazijn_cafca_history_state`, agregados por artículo en `magazijn_cafca_activity`. `magazijn:sync --dry-run` solo informa. Detalle y consultas: `docs/ai/commands-runbook.md`.
- **API.** `products` y `summary` aceptan `counted_since=YYYY-MM-DD`; el producto lleva `last_counted` y `last_movement_at`.

## Zonas y presencia (MAG-24, MAG-26)

- **Zona** = un nombre. Zonas CAFCA = los almacenes distintos del espejo (`AppLocation::cafcaWarehouses()`); zonas propias = `magazijn_zones` (nombre único sin distinguir mayúsculas y nunca el de un almacén CAFCA; activa o no). Un producto pertenece a la zona de su almacén mostrado (`Zones::zoneSql()` = `Product::effectiveWarehouse()`). `AppLocation::warehouses()` = CAFCA + zonas propias activas, así `GET warehouses` y la validación de «Locatie toewijzen» las aceptan.
- **Presencia (MAG-26, sustituye al claim blando de MAG-24)** (`Services/Zones`, tabla `magazijn_zone_presences`, una fila por zona + persona; la tabla `magazijn_zone_claims` ya no se usa): varias personas a la vez; persona = el usuario o, para el invitado, el usuario CAFCA elegido (`holder_key` `user:ID` / `guest:ID`). Se muestra `magazijn.zones.presence_minutes` (`MAGAZIJN_ZONE_PRESENCE_MINUTES`, 15) minutos tras su última actividad (se evalúa al leer); `StockCounter::record` la renueva cuando esa persona cuenta en la zona. Nunca 409.
- **API.** `GET zones` (`present[]`), `POST|DELETE zones/{name}/presence`, `POST|DELETE zones/{name}/claim` (obsoletos, alias de presence), `GET my-counts`, `GET products?zone=`; `last_counted.mine`. Nada se escribe en CAFCA.
- **Panel.** Warehouse > Zones (`ZonesPage`): progreso de todas las zonas y CRUD de las propias.
