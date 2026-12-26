# KNX-75 — Alta de personal KNX (knx_employees) desde el panel /bertels

- **Rama:** `electrobertels/knx-75-knx-staff` (desde `origin/main` 234f9d2a) · **Worktree:** `.worktrees/bertels-cafca` · **Linear:** KNX-75
- **Entrega:** `ask-on-risk` · **Tests:** `bin/wt-test --filter=...` (foco), suite en CI · Decisiones: Engram #703

## Specs

- **S1 — Dónde.** «Sección propia «Personal KNX»» en el panel `/bertels`, grupo User Management. Listado, alta y edición. Fichas con o sin cuenta (`user_id` vacío permitido).
- **S2 — Acceso.** Solo `super_admin`, y solo si existe el sitio de Bertels (mismo patrón que `BertelsUserResource`: `Site::forPanel('bertels')->organization_id`, fail-closed). Solo se listan y editan fichas de esa organización; una ficha de otra organización da 404.
- **S3 — Campos.** nombre; iniciales (se completan solas desde el nombre con `KnxEmployee::initialsFromName`, editables, obligatorias, máx. 8); tipo `office`/`field`; rol KNX (`lead`, `planner`, `technician`, `admin`, opcional); activo; cuenta vinculada (opcional); empleado de CAFCA (opcional).
- **S4 — Sin borrado.** No hay acción de borrar (individual ni masiva): desactivar (`active = false`) corta el acceso a la app KNX. Motivo: `knx_planning_assignments` borra en cascada y ~12 FKs de auditoría quedan en null.
- **S5 — Cuenta vinculada.** La cuenta debe ser de la organización Electro Bertels y no estar vinculada a otra ficha. Al vincular, la pantalla «Solo valida y avisa»: no cambia roles. Si el rol de la cuenta no coincide con el tipo (`knx_office` ↔ oficina, `knx_field` ↔ campo), el guardado falla con un error que dice qué rol asignar en Users.
- **S6 — Cuentas Microsoft.** «Aviso en la pantalla + ticket aparte»: una cuenta sin contraseña (Microsoft) se puede vincular, pero la pantalla avisa que no podrá entrar a la app KNX, cuyo login es solo por contraseña.
- **S7 — Vínculo CAFCA.** «Opcional»: se elige de `bertels_mirror_employees`. Un mismo empleado de CAFCA no puede estar en dos fichas de la organización. Si está inactivo en CAFCA (`fl_active = false`) se muestra un aviso, sin bloquear. Migración: columna opcional `cafca_employee_id` en `knx_employees`, única por organización, sin FK.
- **S8 — KNX apagado.** «Sí, para preparar el personal»: la sección se ve aunque `KNX_ENABLED` esté apagado.
- **S9 — De punta a punta.** Una ficha activa creada desde la pantalla, con cuenta de Bertels activa, rol correcto y contraseña, pasa `KnxAuthService` para su tipo; al desactivarla deja de pasar.
- **S10 — Docs.** Sección nueva en `Modules/BertelsUsers/docs/user-guide/{en,nl}.md` con las anclas de cada acción (las exige `ModuleGuideCoverageTest`); fila en `docs/ai/production-inventory.md`.

## Tasks

- **T1** (S1–S9) — migración, modelo, recurso Filament, validaciones y tests RED→GREEN. gentle-ai-worker (mxtdwge6-1-c4xo). Risk: item 2. · done `6d7e6e41` (29 GREEN; verificación independiente no hecha, L6–L7)
- **T2** (S10) — guías en/nl e inventario; tests de guías y barra lateral. gentle-ai-worker (mismo task). · done: guías en `6d7e6e41` (las exige `ModuleGuideCoverageTest` junto al código), inventario en el commit de docs
- **T3** — verificación independiente del control de acceso (gentle-ai-verify), commits, PR. Parent. · pending

## Log

- **L1 (2026-12-18, pedido):** «continuamos con KNX-75».
- **L2 (2026-12-18):** decisiones: «Sección propia «Personal KNX» (recomendado)», «Solo valida y avisa», «Opcional (recomendado)», «Sí, para preparar el personal (recomendado)». Plan: «GO, implementar»; Microsoft: «Aviso en la pantalla + ticket aparte (recomendado)»; verificador: «Sí (recomendado)».
- **L3:** exploración: `KnxAuthService::authorizeFor` exige `is_active` + rol `knx_office`/`knx_field` + `users.organization_id` = Electro Bertels + ficha activa del tipo correcto; login solo por `Hash::check`. `initials` NOT NULL sin autocompletado. `BelongsToKnxTenant` llena `organization_id` y no tiene scope global. Recursos del panel `bertels` se registran a mano en `BertelsPanelProvider`. PRs abiertos #79–#83 agregan `isAdmin()` a `KnxEmployee.php` (posible conflicto chico).
- **L8 (2026-12-18):** commit `6d7e6e41` feat (código, tests, lang, guías en/nl): 17 archivos, 1.322 líneas (502 de tests). Las guías van con el código porque `ModuleGuideCoverageTest` falla sin sus anclas. Por encima de la heurística de ~400 líneas: forma de entrega a decidir al publicar (un PR, como CLA-838). Segundo commit: inventario + este documento.
- **L7 (2026-12-18):** usuario: «Commitear con mi revisión inline». La verificación independiente del Risk item 2 queda como no hecha (verificador no disponible), registrada en el PR.
- **L6 (2026-12-18):** gentle-ai-verify (mxtfb9uz-2-7seq) **no disponible**: «No API key found for openai-codex». No se reintenta. Revisión inline del parent (no independiente) sin hallazgos: el listado se filtra por `organization_id` con 0 si falta el sitio (`KnxStaffResource.php:50-54`); `canEdit` exige misma organización (`:77-80`); `canDelete`/`canDeleteAny` devuelven false y no hay `DeleteAction` (solo `EditAction` y `CreateAction`); `KnxStaffRules::validated` arma la lista blanca y fuerza `organization_id` (`:70-79`), valida cuenta de la misma organización y no vinculada (`:82-92`); la excepción de desactivar solo aplica con misma cuenta, mismo tipo y `active=false` (`:94-98`), y como `KnxAuthService` exige ficha activa no da acceso; reactivar siempre revalida el rol; ningún `assignRole`/`syncRoles`/`removeRole`; el selector de cuentas filtra por la organización (`KnxStaffForm.php:94`) y el de CAFCA usa solo `bertels_mirror_employees`.
- **L5 (2026-12-18):** worker completed. RED: `bin/wt-test --filter=BertelsKnxStaffTest` 29 failed (clases inexistentes). GREEN: 29 passed (156 assertions); filtro enfocado 271 passed (955); `Modules/Knx/tests` 189 passed, 1 skipped. Pint: falla solo `Modules/Knx/Models/KnxEmployee.php`, preexistente en `origin/main` (comprobado por el parent). Excepción de diseño: desactivar una ficha sin otros cambios saltea el chequeo rol/tipo (si no, no se podría desactivar una ficha cuya cuenta perdió el rol). Anclas de guía: `knx-staff`, `knx-staff-warnings`, `action-knx-staff-create`, `action-knx-staff-edit`. Textos fr/de y redacción nl sin revisión humana. Verificador independiente lanzado (mxtfb9uz-2-7seq).
- **L4 (2026-12-18):** ticket KNX-76 creado (login Microsoft en la app KNX). KNX-75 → In Progress. T1+T2 delegadas a un gentle-ai-worker (context backstop del parent).
