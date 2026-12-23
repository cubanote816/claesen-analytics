# Módulo `Magazijn` (KNX-77)

Recuento de stock por código de barras para el almacén de Electro Bertels. Copia los artículos de CAFCA Bertels (solo lectura) a un espejo MySQL y guarda los conteos que se hacen en el almacén. Entregado aparte y probado en un Laravel 13 limpio; integrado en este backoffice con KNX-77. La pantalla Filament es KNX-78.

## Qué hay que configurar en un entorno

1. `php artisan migrate`. Crea cuatro tablas, todas con el prefijo `magazijn_` (`magazijn_sync_runs`, `magazijn_products`, `magazijn_stock_levels`, `magazijn_stock_counts`). No cambia ninguna existente.
2. Variables de `.env` (opcionales):

| Variable | Para qué |
| --- | --- |
| `MAGAZIJN_CAFCA_CONNECTION` | Conexión SQL Server de CAFCA Bertels. Por defecto `sqlsrv_bertels`, la misma que usa `BertelsCafca` (necesita `DB_DATABASE_SQLSRV_BERTELS`). |
| `MAGAZIJN_CAFCA_BARCODE_COLUMN` | Columna de `stock` con el código de barras (por defecto `ref`, donde la sonda de solo lectura encontró el EAN-13 de 2236 artículos; `call_id2` no). |

3. `php artisan magazijn:sync`. Después corre sola cada hora, de 6:00 a 19:00 (`withoutOverlapping`).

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
| POST | `products/{id}/counts` | Guarda un conteo (`quantity`, `expected_version`, `client_uuid`); reintentos con el mismo `client_uuid` no cuentan dos veces; versión vieja → 409 |
| GET | `export?scope=counted\|all` | Excel (`Inventaris <año>` + `Tellingen`), ver «Excel» abajo |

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
