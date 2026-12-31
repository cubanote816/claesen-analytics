# CLA-900 — production step for the complexes pinned on the centre of Belgium

**Status: PROPOSED. Not run anywhere. Wait for the owner's GO (never deploy or touch production without it).**
Run order: (1) deploy the CLA-900 code, (2) SQL below, in a maintenance-free window (rows are tiny; one transaction).

Point: `lat = 50.5038870`, `lng = 4.4699360` (what Google returns for "Belgium"). Table `fo_complexes` (soft deletes, `version` = optimistic lock).

## Why `version` is incremented

`version` (`HasOptimisticVersion`, `Modules/FieldOps/Traits/HasOptimisticVersion.php`) is bumped by every Eloquent update that changes a column; the API returns it (`ComplexResource`, `ComplexMapService`) and clients send it back as `expected_version` on PUT/PATCH (`ComplexController::update` → `FieldOpsIdempotency::assertExpectedVersion`, 409 on mismatch). There is no delta sync keyed on `version` or `updated_at` in the backend. A raw SQL UPDATE bypasses the model event, so we bump it by hand: an app holding the old position (version N) then gets a 409 with the current data instead of silently re-saving the false coordinates. `updated_at` is set too.

## (a) List and save what will change

```sql
SELECT id, relation_id, delivery_seq_nr, name, street, zipcode, city, country_code,
       lat, lng, location_confirmed_at, version, deleted_at
FROM fo_complexes
WHERE ROUND(lat, 7) = 50.5038870 AND ROUND(lng, 7) = 4.4699360
ORDER BY id;
-- Save the output (id, lat, lng, location_confirmed_at, version) to a file
-- BEFORE the UPDATE. Expected: 58 rows. If the count differs, stop.
-- Rows with location_confirmed_at NOT NULL were confirmed by a person: they are
-- NOT touched by (c); if any show up, ask the owner.
```

## (b) Does the geocoding cache hold those results?

```sql
SELECT id, address, lat, lng, status, created_at
FROM fo_geocoding_cache
WHERE ROUND(lat, 7) = 50.5038870 AND ROUND(lng, 7) = 4.4699360;
```

Expected: rows with `status = 'OK'` at that point (written before CLA-900). They need no cleanup: after the deploy, `GeocodingService` never serves them as a coordinate and rewrites them to `COUNTRY_LEVEL` (lat/lng NULL) on first read, without calling Google. If a complex has no cache row (e.g. the address was edited since), the next run makes one paid call and caches `COUNTRY_LEVEL`.

## (c) Set them to "To locate"

```sql
START TRANSACTION;

UPDATE fo_complexes
SET lat = NULL,
    lng = NULL,
    version = version + 1,
    updated_at = NOW()
WHERE ROUND(lat, 7) = 50.5038870
  AND ROUND(lng, 7) = 4.4699360
  AND location_confirmed_at IS NULL;
-- Expect: 58 rows affected (same as (a), assuming none confirmed). Otherwise ROLLBACK.

COMMIT;
```

`location_confirmed_at` stays NULL (it already is); `zoom` is untouched.

## (d) Undo

Using the file saved in (a) (one row per id: `id, lat, lng, location_confirmed_at, version`):

```sql
START TRANSACTION;

UPDATE fo_complexes
SET lat = 50.5038870,
    lng = 4.4699360,
    location_confirmed_at = NULL,   -- always NULL in the saved rows, because (c) skips confirmed ones
    version = version + 1,          -- not a rollback to the old number: clients must never see a version go backwards
    updated_at = NOW()
WHERE id IN (/* ids saved in (a) */)
  AND lat IS NULL AND lng IS NULL;  -- do not overwrite a position set by a person since

COMMIT;
```

## (e) What happens on the next geocoding run after the fix

`intelligence:sync-mirror` (04:00) → `fieldops:sync-complexes-from-relation-deliveries` → `ComplexRelationDeliverySyncService::sync()` geocodes every complex with `lat` AND `lng` NULL, so the 58 are tried again:
- cache row present (legacy `OK` at the centre, or `COUNTRY_LEVEL`): no Google call, result null, complexes stay NULL («To locate»);
- no cache row: one paid call per distinct address, Google answers country level, it is rejected and cached as `COUNTRY_LEVEL`; later nights cost nothing;
- if their address improves in the ERP (street/city added), the hash changes, a new call is made and a street/locality result is accepted normally.
Without the SQL step, the sync would NOT heal them (it skips complexes that already have coordinates): the UPDATE is required.
