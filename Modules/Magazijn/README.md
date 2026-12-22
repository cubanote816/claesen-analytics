# Módulo `Magazijn` (KNX-77)

Recuento de stock por código de barras para el almacén de Electro Bertels. Copia los artículos de CAFCA Bertels (solo lectura) a un espejo MySQL y guarda los conteos que se hacen en el almacén. Entregado aparte y probado en un Laravel 13 limpio; integrado en este backoffice con KNX-77. La pantalla Filament es KNX-78.

## Qué hay que configurar en un entorno

1. `php artisan migrate`. Crea cuatro tablas, todas con el prefijo `magazijn_` (`magazijn_sync_runs`, `magazijn_products`, `magazijn_stock_levels`, `magazijn_stock_counts`). No cambia ninguna existente.
2. Variables de `.env` (opcionales):

| Variable | Para qué |
| --- | --- |
| `MAGAZIJN_CAFCA_CONNECTION` | Conexión SQL Server de CAFCA Bertels. Por defecto `sqlsrv_bertels`, la misma que usa `BertelsCafca` (necesita `DB_DATABASE_SQLSRV_BERTELS`). |
| `MAGAZIJN_CAFCA_BARCODE_COLUMN` | Columna de `stock` con el código de barras (por defecto `call_id2`, sin confirmar). |

3. `php artisan magazijn:sync`. Después corre sola cada hora, de 6:00 a 19:00 (`withoutOverlapping`).

El módulo lee a través de su propia copia de la conexión (`magazijn_cafca`), idéntica a la configurada. Así el bloqueo de escrituras no afecta a la conexión compartida.

## Acceso a la API

`/api/v1/magazijn/*` exige `auth:sanctum`, `organization:electro-bertels` y poder entrar al panel `bertels` (`User::canAccessPanel`). En la práctica: personas activas de la organización Electro Bertels o `super_admin`. Un usuario de Claesen recibe 403, aunque sea `super_admin`. La lista está en `config('magazijn.middleware')`.

| Método | Ruta | Para qué |
| --- | --- | --- |
| GET | `summary` | Totales: activos, contados, contados hoy, último sync |
| GET | `products` | Lista del espejo (`search`, `filter=all\|counted\|pending`), 30 por página |
| GET | `products/lookup?barcode=` | Busca por código de barras (UPC-A y EAN-13 equivalen); si falta en el espejo, lo trae de CAFCA |
| GET | `products/search?term=` | Búsqueda en vivo en CAFCA (`art_id-art_type`, referencia, palabras del nombre); si CAFCA no responde, usa el espejo |
| POST | `products/{id}/counts` | Guarda un conteo (`quantity`, `expected_version`, `client_uuid`); reintentos con el mismo `client_uuid` no cuentan dos veces; versión vieja → 409 |
| GET | `export?scope=counted\|all` | Excel (`Voorraad` + `Tellingen`) |

## Confirmar la columna del código de barras

Las tablas salen del esquema de CAFCA (volcado de enero de 2026). Ninguna columna de `stock` se llama "barcode", y `call_id2` es una suposición. Con un artículo cuya etiqueta tengas delante:

```sql
SELECT TOP 5 art_id, art_type, call_id, call_id2, ref, supp_ref, descr_l1
FROM stock
WHERE '<CODIGO_DE_LA_ETIQUETA>' IN (call_id, call_id2, ref, supp_ref);
```

La columna que contenga el código es la que va en `MAGAZIJN_CAFCA_BARCODE_COLUMN`. Si no aparece nada, puede estar en `mat_supplier.supp_ref` y habrá que adaptar la consulta.

## Qué lee de CAFCA

`stock` (artículos), `vendor` (marca), `stock_location` (posición) y `location` (almacén). Si un artículo está en varios sitios, el preferido va primero y el resto en "Ligt ook op". Solo ejecuta `SELECT`; cualquier otra consulta en esa conexión se bloquea.

## Tests

`bin/wt-test Modules/Magazijn/tests`. Usan un CAFCA simulado en SQLite (`tests/FakeCafca.php`). Falta probarlo contra un SQL Server real.
