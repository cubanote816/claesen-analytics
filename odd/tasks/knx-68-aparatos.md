# KNX-68 · Aparatos KNX del plano editables en oficina y obra (backend)

Linear KNX-68 (shared with Kantoor and Veld: do not move it to Done; comment "Parte backend hecha: <hashes>").
Branch `feat/knx-68-aparatos` (worktree `.worktrees/knx-68`, from `059c3eda` on `feat/knx-48-plano-limpio`).
Contract proposal: Kantoor `docs/knx-68-pedido-backend.md` (branch `feat/kantoor-knx-68-aparatos`).

## Specs

- **S1 Origen del aparato.** Every plan device has `source`: `ai` | `template` | `manual` | `field`. Old rows
  read as `ai`. An office PUT without `source` is accepted; a PUT never changes the `source` of a `field` device
  and never creates one.
- **S2 Aparato manual.** Owner: "que me permita borrar el que este incorrecto o agregar nuevos". A `manual` or
  `field` device has no PDF symbol: `symbolId` and `bbox` are null; `ai`/`template` still require both.
  `doubts` is optional (default `[]`).
- **S3 Borrar = rechazar.** Owner decision: "Rechazar (oculto y recuperable)". No hard delete.
- **S4 Oficina y obra.** Owner: "ya que en muchas ocaciones en la oficina se planfica una coso en en la obra se
  termina desarrollando otra"; decision "Oficina y obra (Kantoor y Veld)". The field adds and rejects/restores
  devices one at a time (never the office whole-set PUT), idempotent by `clientId`. A field-added device is born
  `proposed`. Restoring a field device from the field returns it to `proposed` (owner, 2026-11-26: "A propuesta").
- **S5 Una edición de obra nunca se pierde por la oficina.** The office PUT carries `baseRevision`; if the page's
  device set changed since (any office or field write), it answers 409 with the current set and writes nothing.
  A PUT without `baseRevision` is still accepted (compatibility). The page revision is exposed as
  `devicesRevision` (`revision` is already the document revision label).
- **S6 Modelo de campo.** Owner: "que los aparatos lleguen al modelo de Veld". The field model returns
  `devices[]`: confirmed devices, plus field-origin `proposed` (owner, 2026-11-20) and field-origin `rejected`
  devices (owner, 2026-11-26: "Sí, los de obra") so the installer can restore them, and devices restored in the field
  (owner, 2026-12-03: "1 si el modelo de la oficina deberia incluirlo tambien", L32) until the office decides on them.
  Office-rejected devices and office proposals the field never touched are not returned.

## Tasks

| ID | Specs | Commit |
|----|-------|--------|
| B0 Isolated worktree, test DB `testing_knx68_testing`, Knx baseline | — | — |
| B1 This document + contract in `docs/Knx/openapi-next.yaml` | all | (this commit) |
| B2 Migration: `source`, `client_id`, nullable `symbol_id`/`bbox`/`doubts`, page revision; old rows read as `ai` | S1, S2, S5 | `518f515a` ✓ (L7) |
| B3 Office PUT/GET: `source`, manual devices, keep field rows' source | S1, S2 | `e940fff1` `5e8a501e` `2a9eed17` + tests (L15) |
| B4 Office PUT `baseRevision` → 409; GET exposes `devicesRevision` | S5 | (this commit, L16) |
| B5 Field POST (add, idempotent by `clientId`) and PATCH (reject/restore → `proposed`) | S3, S4, S5 | |
| B6 `devices[]` in the field model | S6 | (this commit, L20) |
| B7 Handover doc + front copies, module doc, `handoff.md` row, Engram, Linear comment | — | (this commit, L30) |

High-risk commits (migration, contract, field auth) each stand alone. Tests run in Docker:
`docker exec -u sail -w /var/www/html/.worktrees/knx-68 -e DB_DATABASE=testing_knx68_testing knx-api-tmp php artisan test --filter=…`.

## Log

- **L1** (user, 2026-11-26, verbatim): "si crealo y cominza con la implementacion en el backend".
- **L2** Owner answers to the plan (2026-11-26): GO; restore from the field → "A propuesta (recomendado)";
  field model returns field rejected → "Sí, los de obra (recomendado)"; own test DB → "Sí, una propia
  (recomendado)" (created as `testing_knx68_testing`: the app user may create only `testing%` databases).
- **L3** Isolation: the main worktree holds uncommitted KNX-26 (photos) work touching `routes/api.php` and
  `openapi*.yaml`; `knx-api-tmp` (:8002) serves that directory. This work lives in `.worktrees/knx-68` (excluded
  via the common `info/exclude`), `.env` is a symlink (never read or copied), `vendor/` is a copy with its own
  autoload.
- **L4** Baseline (worktree, unchanged code): `php artisan test --filter=Knx` → 557 passed, 2 failed, 1 skipped
  (1307 s). One failure is environmental: `KnxPlanAiAuthorizationTest` "by default no provider is authorized"
  expects OpenAI unavailable, but the local `.env` configures it.
- **L5** B1 contract (`docs/Knx/openapi-next.yaml`, +279, `x-status: planned`): `devicesRevision` is an opaque
  string; changed existing routes are re-declared under their path (the KNX-47 `/documents` pattern).
  OpenApiContractTest 6 passed. Open points resolved by the parent (technical, within S4): the field may reject
  any device the field model shows (confirmed + field-origin); a PATCH on a device it does not show (office
  proposal, office-rejected) is 404; `proposed` (restore) is accepted only on a `rejected` device, else 422; a
  `clientId` replay returns the original device (repo convention). B5 implements and documents these.
- **L6** B2 migration `2026_11_27_100000_add_manual_and_field_to_knx_plan_devices_table.php`: `source` string(10)
  NOT NULL default `ai` (old rows backfill `ai`); `client_id` string(64) nullable, globally unique (repo convention
  for field keys); `symbol_id`/`bbox`/`doubts` nullable; new `knx_plan_device_sets` (revision per document+page,
  unique) + model `KnxPlanDeviceSet` (unused until B4). `down()` deletes manual/field rows (null symbol/bbox),
  sets null doubts to `[]`, restores NOT NULL. RED for all 5 tests; GREEN: KnxPlanDeviceMigrationTest 5,
  KnxPlanDevicesTest 6, KnxPlanAnalysis 81, OpenApiContractTest 6; Pint clean. Note: the round-trip test commits
  DDL and cleans its own rows (RefreshDatabase cannot roll DDL back).
- **L7** B2 independent verification (executed, MySQL 8.4.8, test DB only): item 1 cleared. Old rows keep every
  value and read `ai`; `client_id` global scope matches field-key convention; sets table, FKs and unique OK;
  `down()` restores the pre-B2 `SHOW CREATE TABLE` byte-identical; migration test leaves the DB clean (run twice);
  KnxPlanDevicesTest 6, KnxPlanAnalysis 81, KnxFieldProjectTest 15, OpenApiContractTest 6; Pint clean.
  Advisory (operational): rollback deletes rows by null symbol/bbox, not by `source`; before a real rollback,
  back up manual/field devices and page revisions. Unreachable via the API (an `ai` row always has a symbol).
- **L8** B3 office GET/PUT: `source` optional (default `ai`); `symbolId`/`bbox` required for `ai`/`template`, null for
  `manual`/`field`; `doubts` optional. Field rows: the replace deletes only non-field rows, so an omitted field
  device is kept (removal = reject, S3); a resent field device (same `provisionalId`, page) is updated in place,
  keeping `source`/`client_id`; `source: field` on anything else is 422 `devices.N.source`. Resource adds `source`.
  OpenAPI: implemented parts moved to `openapi.yaml`; B4 parts stay in `openapi-next.yaml`. B2 migration test
  strengthened (old row compared byte-for-byte across `up()`). RED 7 failing; GREEN KnxPlanDevicesTest 14,
  KnxPlanDeviceMigrationTest 5, KnxPlanAnalysis 81, KnxFieldProjectTest 15, OpenApiContractTest 6; Pint clean.
- **L9** B3 verification (executed suites green) found: `source: null` accepted while OpenAPI says non-nullable;
  openapi-next claimed every id regenerates on PUT; a keyed `devices` object bypassed `devices.*` rules (500 on
  missing `bbox`). Fixed test-first: null source → 422 `devices.N.source`; `devices` must be a `list`; id note
  corrected. RED 3 (500 vs 422; 200 vs 422; test raw-key order, fixed in the test). GREEN KnxPlanDevicesTest 17,
  KnxPlanDeviceMigrationTest 5, OpenApiContractTest 6; KnxPlanAnalysis 80/1 — the failure is the 3000-symbol
  timing test (6.67 s > 5 s) on an untouched endpoint under load ~16, passed in the B3 run.
- **L10** B3 re-verification incomplete (suite timed out at 450 s, load ~28 from other sessions). Static finding:
  `{"devices":{}}` or a `{"0":…}` object decodes to a PHP list and passes `list`, so an empty object clears the
  page's non-field devices (pre-existing before KNX-68). Owner (2026-11-29, verbatim): "a" — one more B3 round:
  reject any `devices` that is not a JSON array in the raw body, add the verifier's three probes (JSON objects,
  Kantoor-shaped round trip with scope collisions, rollback after a mid-write failure), then an executed
  verification, one suite at a time with longer timeouts.
- **L11** Second B3 round: for JSON requests the controller decodes the raw body without assoc and answers 422 on
  `devices` (nothing written) when `devices` is not a JSON array (`PlanDeviceController.php:55-67`). RED: the
  JSON-object test (200 instead of 422); the round-trip/scope and mid-write rollback tests passed before the fix
  (they pin existing behaviour; the rollback test flushes and re-boots model listeners in `finally`). GREEN
  KnxPlanDevicesTest 20, KnxPlanDeviceMigrationTest 5, OpenApiContractTest 6; Pint clean.
- **L12** B3 independent verification at `2a9eed17` (executed, serial, 900 s timeouts, load ~17-28 from other
  sessions): KnxPlanDevicesTest 20 passed / 185 assertions (701.81 s), including the JSON-object, round-trip/scope
  and mid-write rollback tests; OpenApiContractTest printed 6 passed / 208 but the command hit the 900 s timeout
  before exit. Not run: KnxPlanDeviceMigrationTest, the verifier's own probes (raw `{}`/`{"0":…}`/`null`, legacy
  parity, Kantoor payload, scope, forced rollback), KnxFieldProjectTest, KnxPlanAnalysis, Pint, schema parity.
  No defect reproduced. Item 3 not cleared for lack of executed proof (machine load).
- **L13** B3 verification retry (load ~14, owner closed two sessions): KnxPlanDeviceMigrationTest 5 passed;
  KnxFieldProjectTest 15 passed; Pint clean on the six B3 PHP files; L12 KnxPlanDevicesTest 20/20 stands. The
  verifier's own probes (5) stopped at 401: its fixture lacked the `knx_office` role (verifier error, not product).
  No product defect reproduced. OpenAPI wording mismatch: openapi.yaml/openapi-next say `symbolId`/`bbox` are
  null/absent for `manual`, but the controller accepts valid geometry and stores null; a field resend with
  `source: template` and null geometry succeeds and stays `field` — the docs should describe both. Verifier left
  four regression tests (raw non-array bodies incl. `null`, legacy mapping vs 08503f92, Kantoor echo with source
  override, mid-write failure after a field update). Item 3 still not cleared.
- **L14** (user, 2026-11-30, verbatim): "A" — add the verifier's four regression tests to the repo suite, fix the
  OpenAPI geometry wording, run them once; if green, B3 is covered by repo tests and B4 starts; one independent
  verification of the whole backend after B6.
- **L15** B3 closed by repo tests (L14): the verifier's four regression tests added to KnxPlanDevicesTest (raw
  non-array bodies incl. `null`; legacy mapping vs 08503f92; Kantoor echo with source override; mid-write failure
  after a field update — the last one rewritten to fail right after the field UPDATE, since devices are processed
  in validator order, not body order). Three passed first time, the fourth failed on its own ordering assumption
  (test wrong, not product). OpenAPI wording fixed (manual/field geometry ignored and returned null; resent field
  keeps `source`/`clientId`; `devices` must be a JSON array). KnxPlanDevicesTest 24 passed / 228; OpenApiContractTest
  6 passed / 208; Pint clean. B3 done; the independent verification of the whole backend runs after B6.
- **L16** B4: `KnxPlanDeviceSet` holds the page revision (`INITIAL_REVISION '0'`; `revisionOf` read-only, no row
  created on GET; `lockFor` = `lockForUpdate` + race-safe `insertOrIgnore` on unique (document_id, page);
  `bump()`/`bumpFor()` for B5). Office PUT validates `baseRevision` (`sometimes|nullable|string|max:64`; empty string
  = absent); inside one transaction a stale `baseRevision` → 409 `{message, devicesRevision, devices}` with nothing
  written; otherwise replace + bump; no `baseRevision` still accepted and bumps; 422 never bumps. GET/PUT expose
  `devicesRevision`. OpenAPI: office delta moved to openapi.yaml (409 declared); orphan next schemas removed; field
  routes stay in next. RED 10/11; GREEN KnxPlanDeviceRevisionTest|KnxPlanDevicesTest 35 / 299, OpenApiContractTest
  6; Pint clean. Open: the same-`baseRevision` race is tested sequentially (RefreshDatabase); a real two-connection
  race (KnxFieldIdempotencyRaceTest pattern, `RUN_CONCURRENCY_TESTS=1`) belongs to the joint verification.
- **L17** B5 field writes: `POST …/plans/{documentId}/devices` and `PATCH …/devices/{provisionalId}` in the field
  group (`routes/api.php:113-118`); `FieldPlanDeviceService` locks the page set, allocates the lowest unused
  `D<n>` over all rows of the page, inserts `source=field`/`proposed`, bumps; idempotent by `clientId` (checked
  before, under the lock and in IdempotentWrite recovery; 200 replay, no bump; reused elsewhere → 422
  `client_id_reused`). Visibility scope `KnxPlanDevice::scopeVisibleToField`. Same-status PATCH = 200 no bump
  (retry-safe, per openapi-next; deviates from L5's literal "else 422" only for `proposed` on a field `proposed`).
  OpenAPI: both routes moved to openapi.yaml; field model stays in next. RED 18/20 (route missing); GREEN
  KnxFieldPlanDeviceTest|KnxPlanDeviceRevisionTest 44 / 276, OpenApiContractTest 6, KnxFieldProjectTest 15;
  race test (staged with a second connection, RUN_CONCURRENCY_TESTS=1) 3 passed; Pint clean.
  OPEN owner decision: a device rejected in the field is stored like one rejected by the office, so (a) S6 cannot
  show office-origin devices rejected in the field, and (b) restore currently reaches ANY rejected device
  (→ proposed). A marker ("rejected in the field") would fix both.
- **L18** (user, 2026-11-30, verbatim): "AA" — option (a): mark devices rejected in the field. A field reject sets
  the marker (any device the field sees); a field restore is allowed only on a device carrying it, lands on
  `proposed` and clears it; the field model (B6) returns marked devices so the installer can restore them; the
  field cannot see or restore office-rejected devices; the office PUT keeps the marker on a resent device that
  stays `rejected` and clears it when the office changes its status. Additive migration.
- **L19** L18 implemented (worker finished the code but its process failed before reporting; its last test run was
  stopped by the parent and rerun): additive migration `2026_11_30_100000_add_rejected_in_field_to_knx_plan_devices_table.php`
  (`rejected_in_field` boolean NOT NULL default false); field reject sets it, field restore only on marked rejected
  devices (→ `proposed`, cleared), office-rejected devices invisible to the field (404); `scopeVisibleToField` =
  confirmed, field proposals, or marked; office PUT keeps the marker on a resent device still `rejected` and clears
  it otherwise. Parent run: KnxFieldPlanDeviceTest|KnxPlanDevicesTest|KnxPlanDeviceMigrationTest 70 passed / 499;
  KnxPlanDeviceRevisionTest|OpenApiContractTest 17 passed / 283; Pint 8 files clean. RED not observed (the worker's
  report was lost).
- **L20** B6 (implemented inline by the parent: the B6 worker failed with "capacity quarantined" and left no
  changes): `FieldProjectController::planModel` adds `devicesRevision` (read before the devices) and `devices[]` =
  `visibleToField()` rows of the document page ordered by the numeric provisional id, serialized with
  `FieldPlanDeviceResource`; all existing keys unchanged. OpenAPI: field model description in openapi.yaml; no
  KNX-68 entry left in openapi-next.yaml. Test `KnxFieldPlanModelDevicesTest` written first; RED with the
  controller reverted: 3 failed (no `devices`/`devicesRevision`), auth passed. GREEN: KnxFieldPlanModelDevicesTest
  4 passed / 21 (one test fixed: JSON turns 90.0 into 90, rotation now 90.5), KnxFieldProjectTest 15 passed,
  OpenApiContractTest 6 passed / 212; Pint clean.
- **L21** Joint independent verification of B3-B6 (L14) UNAVAILABLE: the verifier failed with "process cleanup
  unconfirmed; capacity quarantined" without a report (same harness failure as the last two workers); not
  retried. Its orphaned `KnxFieldPlanDeviceRaceTest` run was stopped by the parent; no probe file left. Writer-side
  evidence stands per step (L15, L16, L17, L19, L20). Missing proof: an executed independent end-to-end S1-S6 pass
  and a real two-connection race for the office/field page lock (item 4).
- **L22** (user, 2026-12-01, verbatim): "a" — run the joint independent verification of B3-B6 (L14, L21) in a NEW
  Pi session (this one keeps quarantining subagent capacity). Next session: run that verification first; then B7
  (handover + front copies, module doc, handoff.md row, Engram "KNX cierre: KNX-68 [backend]", Linear comment
  "Parte backend hecha", not Done); then Kantoor T5.
- **L23** Joint verification attempt (2026-12-01, same session, owner pasted the resume prompt here) INVALID: the
  combined suite printed 72 failures with no totals and timed out at 2400 s. Cause is the environment, not code:
  Docker restarted ~1 h earlier; `claesen_api_web_oficial-mysql-1` exited (255) and `knx-api-tmp` came back attached
  to `electrobertels-login_sail` instead of `claesen_api_web_oficial_sail`, so host `mysql` does not resolve
  (`getaddrinfo for mysql failed`). Leftover test processes stopped. Static note from the verifier (to check):
  openapi.yaml says an empty page returns `devicesRevision: "0"`, but the revision counts every write of the page,
  so a page whose devices are all invisible to the field (e.g. one office proposal) returns `devices: []` with "1".
- **L24** Environment correction: the owner OK'd starting the "test MySQL" and reconnecting `knx-api-tmp`. The
  parent connected it to `claesen_api_web_oficial_sail`, but that MySQL is a DIFFERENT server (no
  `electrobertels_knx`, different grants); `:8002` then failed with 1044. Reverted (network disconnected; it was
  already running). The real server is `electrobertels-login-mysql-1` (alias `mysql` on `electrobertels-login_sail`,
  volume `electrobertels-login_sail-mysql`, project dir `/home/totti/claesen/electrobertels-login`); it cannot start
  after the Docker Desktop restart: the bind mount of `/docker-entrypoint-initdb.d` fails ("not a directory").
  Side effect: one test run migrated a `testing_knx68_testing` database on the `claesen_api_web_oficial` server
  (test-only, ours). Needs the owner: restart Docker Desktop or recreate that mysql service (data volume kept).
- **L25** Environment restored (owner chose option 1): `docker start electrobertels-login-mysql-1` now succeeds (the
  bind mount resolves again), healthy; `knx-api-tmp` resolves `mysql` on `electrobertels-login_sail`; `:8002` login
  without body → 422 again; `test_auth_is_unchanged` passes on `testing_knx68_testing`. The stray
  `testing_knx68_testing` on the `claesen_api_web_oficial` server (L24) remains, test-only.
- **L26** Joint independent verification at `af9d63ff` (executed): combined suites 106 passed / 881;
  `KnxFieldPlanDeviceRaceTest` (RUN_CONCURRENCY_TESTS=1) 3 passed; Pint 20 files clean; real forked-process HTTP
  races: same `baseRevision` → one 200 + one 409, one write, one bump; mixed field/office writes with
  `baseRevision` serialize in both orders. NOT cleared — defect: an office PUT WITHOUT `baseRevision` racing a
  field POST that claims the same `provisionalId` returns 500 (field row kept): `PlanDeviceController.php:80` reads
  the page's field ids before the page lock (`:150`) and takes the insert branch (`:206`) for an id the field
  already committed. Doc nit confirmed (`openapi.yaml:2046-2048`: "0" only for an untouched page). Independent
  end-to-end probe stopped early on its own `bbox` key-order assertion (verifier error); auth/tenant probe not run.
  First correction round: read field ids under the page lock, regression test, doc fix.
- **L27** Correction for L26 (the worker wrote the race test but stalled before the fix; the parent fixed the test's
  staging and the controller). Test: `KnxFieldPlanDeviceRaceTest` gains two staged two-connection cases — the
  competitor commits field `D1` right after the office PUT's pre-lock read of field ids. RED: PUT without
  `baseRevision` → 500, `1062 Duplicate entry '1-1-D1'`; with the pre-POST `baseRevision` → 409, nothing written
  (pinned). Fix: `PlanDeviceController` re-reads the page's field ids inside the transaction, after `lockFor`, and
  classifies against them (the pre-lock list stays for validation only: field rows are never removed by the
  office). OpenAPI field-model wording fixed (`"0"` only for a never-written page). GREEN: the two race tests
  (RUN_CONCURRENCY_TESTS=1) 2 passed / 12; KnxPlanDevicesTest|KnxPlanDeviceRevisionTest|KnxFieldPlanDeviceTest|
  KnxFieldPlanModelDevicesTest|OpenApiContractTest 84 passed / 775; Pint clean.
- **L28** Re-verification of `f4cf0d61` not run: the verifier call returned no result and never appears in the task
  list; afterwards `docker` was no longer available in WSL (Docker Desktop stopped/restarting). Nothing ran, the
  worktree is clean. Next: when Docker is back (check `electrobertels-login-mysql-1` healthy and `:8002` → 422),
  run the independent re-verification of the race fix (all 5 `KnxFieldPlanDeviceRaceTest` + the auth/tenant probe +
  the combined suites), then B7, then Kantoor T5.
- **L29** Re-verification of `f4cf0d61` (2026-12-02, Docker back: `electrobertels-login-mysql-1` healthy, `:8002` login
  → 422). The independent verifier was refused by the runtime (the launch lacked a `Risk: item N` line; not
  retried), so the parent ran it: `KnxFieldPlanDeviceRaceTest` (RUN_CONCURRENCY_TESTS=1) 5 passed / 23 (3756.60 s),
  including both L27 staged cases; combined `KnxPlanDevicesTest|KnxPlanDeviceRevisionTest|KnxFieldPlanDeviceTest|
  KnxFieldPlanModelDevicesTest|KnxPlanDeviceMigrationTest|KnxFieldProjectTest|OpenApiContractTest` 106 passed / 881
  (1141.64 s); Pint `--test` on the two PHP files clean. Fix diff reviewed: field ids re-read after `lockFor`. Not
  run: an independent race variant beyond the repo tests and a separate auth/tenant probe (auth 401/403/404 and
  foreign documents are covered by KnxFieldPlanDeviceTest and KnxFieldPlanModelDevicesTest in the combined run).
- **L30** B7: handover bullet + KNX-68 in "Cambios que tocan rutas que ya consumís" (`docs/Knx/handover-frontend.md`),
  module section "Aparatos KNX del plano en oficina y obra (KNX-68)" (`docs/Knx/knx-kantoor-backend.md`), row at the
  end of `handoff.md`. Front copies: Kantoor and Veld `docs/handover-backend.md`. Engram "KNX cierre: KNX-68
  [backend]" and Linear comment "Parte backend hecha"; not Done (Veld and acceptance pending).
- **L31** Live acceptance with Kantoor (2026-12-02; Kantoor log L34 has the detail): this branch at `b49eb802` served
  from container `knx-api-knx68` on `:8003` with DB `testing_knx68_accept` (copy of the dev DB + the 2 KNX-68
  migrations). On VENBRAND1 doc 114 page 1: office PUT of a legend detection (rev "0" → "1", 43 `template`),
  manual device with null `symbolId`/`bbox`, office reject, confirm → field model returns only the confirmed one
  with the office revision, field POST 201 / replay 200 without a bump, field PATCH reject sets `rejectedInField`,
  a stale office PUT answers 409 and the rebased retry 200 with every field write kept (final rev "8"). All six
  checks PASS; no defect. Field access for the run was created in the copy only (assignment 296 + a Sanctum token).
- **L32** (user, 2026-12-03, verbatim): "1 si el modelo de la oficina deberia incluirlo tambien" — to the question: an
  office-confirmed device the field rejects and then restores lands on `proposed` (L2 "A propuesta") and, since the
  field model does not return office proposals, disappears from Veld until the office confirms it again; should the
  field model also include devices restored in the field? Read as: yes, the FIELD model includes them (the office GET
  already lists every device). Plan (owner "GO"): additive `restored_in_field` marker set by a field restore and
  cleared by a field reject; `visibleToField` includes it; the office PUT keeps it on a resent device that stays
  `proposed` and clears it when the office confirms or rejects (same rule as `rejected_in_field`, L18). The writer
  subagent failed ("process cleanup unconfirmed; capacity quarantined") without changes; the parent implements inline.
- **L33** L32 implemented inline by the parent: additive migration
  `2026_12_03_100000_add_restored_in_field_to_knx_plan_devices_table.php` (`restored_in_field` boolean NOT NULL
  default false, after `rejected_in_field`; `down()` drops it); field restore sets it and clears `rejected_in_field`,
  a field reject clears it; `scopeVisibleToField` adds `proposed` + `restored_in_field`; the office PUT keeps it on a
  resent device still `proposed` and clears it otherwise; the office resource adds `restoredInField`. OpenAPI,
  handover bullet and module doc updated. RED: 7 new tests failed (marker null; reject of a restored device 404 —
  invisible; migration file missing). GREEN: the 7 → 7 passed / 49; combined KnxFieldPlanDeviceTest|
  KnxFieldPlanModelDevicesTest|KnxPlanDevicesTest|KnxPlanDeviceRevisionTest|KnxPlanDeviceMigrationTest|
  OpenApiContractTest first run 95 passed / 3 failed — three older tests pinned the pre-L32 contract (a restored
  office device leaves the field model; exact office JSON keys without `restoredInField`), updated; rerun 98 passed /
  853 (640 s); Pint clean (9 files).
- **L34** Independent verification of `705ea414` (Risk: items 1 and 3), executed: combined suites 98 passed / 853
  (516 s); Pint PASS 8 files; `KnxFieldPlanDeviceRaceTest` (RUN_CONCURRENCY_TESTS=1) 5 passed / 23 (1560 s). Review:
  migration adds only the marker (default false, nothing becomes field-visible), `down()` drops only it;
  `visibleToField` = document/page AND (confirmed OR field proposed OR rejected-in-field OR restored-in-field
  proposed); same-status PATCH touches no marker; the office PUT reads the marker under the page lock on both paths.
  S4 met, S6 met. The verifier's own probe could not run inside its read-only setup; the parent ran it from the
  worktree and removed it afterwards: 5 passed / 92 (office proposal visibility follows the workflow, field-origin
  identity through retries/restore/office, an office PUT based on the rejected state cannot discard the restore —
  409, a current-revision replace omitting a restored office row deletes it, migration keeps rows and visibility).
  Doc fixes: the field-model description (openapi.yaml) and the module doc stated that office proposals never reach
  the field — both now name the L32 exception; OpenApiContractTest 6 passed / 212. Open (spec gap, pre-existing L8
  whole-set replace, not an L32 regression): an office PUT at the current revision that OMITS a non-field device
  hard-deletes it, which a literal S3 ("No hard delete") forbids; Kantoor resends every device, so it needs a
  client that drops one.
