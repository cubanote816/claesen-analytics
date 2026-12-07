# CLA-410 Opportunities Foundation — Auditoría independiente (solo lectura)

> Auditor: revisión independiente en modo solo lectura.
> Alcance: `openspec/changes/opportunities-foundation/specs/foundation/spec.md`,
> `design.md`, y rango de commits `2d4e074..3c7b293` (Work Units 2–6; WU1 `2d4e074`
> es la base excluida del rango).
> No se ejecutaron tests ni se modificó código de aplicación durante la auditoría.
> Este documento es un handoff para los agentes desarrolladores: corregir lo
> pendiente y continuar la implementación (WU7).

## Veredicto general

Implementación sólida y fiel al diseño en lo sustantivo. Las 13 tablas/modelos,
10 enums, 6 migraciones ordenadas, los concerns `GuardsAppendOnlyRecords` e
`GuardsImmutableIdentity`, y las factories existen y respetan el contrato. Los
invariantes centrales del SPEC están respaldados por constraints reales de MySQL
(unique keys binarias, checks temporales/moneda, FKs compuestas de consistencia
por `opportunity_id`/`source_id`, evidencia obligatoria para Won/Lost). El módulo
es genuinamente inerte y está aislado de CAFCA. 134 métodos de test cubren R1–R13
con aserciones reales (no placebos: usan `QueryException` para probar el backstop
de DB, inserciones crudas para saltarse casts y verificar los CHECK, y `fresh()`
para confirmar inmutabilidad/persistencia).

**No bloqueante para el trabajo hecho, pero antes de marcar CLA-410 como Done:**
resolver el hallazgo A (casing/autoload) y entregar WU7 (hallazgo B, R14).

## Cobertura del SPEC por requisito (verificada leyendo aserciones reales)

| Req | Estado | Evidencia |
|---|---|---|
| R1 Inert discovery | OK | `ModuleInertnessTest`: enabled + 11 módulos previos, 0 rutas/comandos/recursos Filament/schedules, ausencia de dirs operacionales |
| R2 Proceso/notice/lot | OK | `ProcurementStructureTest`: `multiple_notices`, `new_revision_does_not_overwrite_earlier`, `multiple_lots`, FKs compuestas con rechazo real |
| R3 Identidad opaca source-scoped | OK | `SourceIdentityTest`: mismo id/distinta source aceptado + duplicado mismo contexto rechazado (ambos exigidos por SPEC); `ABC/abc/001/1` distintos |
| R4 Buyer provenance | OK | buyer source-scoped, display_name opcional/no único, `notice_without_a_reliable_buyer_leaves_the_buyer_unknown` |
| R5 Provenance/tiempos | OK | `preserves_distinct_source_and_application_timestamps`, `earlier_notice_evidence_survives_a_later_revision`, OCID real nunca fabricado |
| R6 unknown/pending/zero | OK | `unknown_..._null_not_zero`, `known_zero..._'0.0000'`, `amount_without_currency_..._incomplete`, `pending_is_distinct_from_unknown_and_no_bid` |
| R7 Feedback atribuido | OK | `feedback_retains_author_time_reason_and_exposure_context`, `reason_is_optional`, `absence_of_feedback_is_not_interpreted_as_irrelevant` |
| R8 Pursuit independiente | OK | `bid_decision_retains_actor_and_decision_time`, `no_bid_creates_no_lost_outcome` |
| R9 Outcome + no-cascada | OK | `won_requires_outcome_at`, `won_requires_at_least_one_evidence_field`, `a_won_outcome_does_not_rewrite_prior_feedback_or_pursuit_history` |
| R10 Capability registry | OK | `key_is_unique`, `defaults_to_draft`, status allow-list |
| R11 Preferences acotadas | OK | `declared_value_rejects_expression_or_sql_content`, duplicado global null-safe rechazado, coexistencia global+source |
| R12 Recipients inactivos | OK (matiz) | default inactive/unconfirmed, `zero_recipients_are_active_by_default_across_a_batch`, `produces_no_delivery_side_effect` (Mail::fake+Queue::fake), cifrado round-trip |
| R13 Local/CAFCA | OK (matiz) | `getConnectionName()` null (3 modelos), sin import Cafca / `$connection` / `sqlsrv` en todo el módulo |
| R14 Migraciones reversibles | **FALTA** | No existe ningún test de rollback/ownership en el repo |

## Hallazgos

### A — Casing de `Database/Factories` e incoherencia de autoload (Media)

Las factories viven en `Modules/Opportunities/Database/Factories/` (mayúscula)
mientras las migraciones usan `database/migrations` y los tests `tests/`
(minúscula). Causa raíz:

- El `composer.json` del módulo declara `Modules\Opportunities\ => ""` y
  `Modules\Opportunities\Tests\ => tests/`, pero esas entradas están **muertas**:
  `wikimedia/composer-merge-plugin` está en `allow-plugins` (raíz
  `composer.json:113`) **sin** `extra.merge-plugin.include`; el `extra` solo
  contiene `laravel.dont-discover` (`composer.json:103-107`). Los composer.json de
  módulo no se fusionan.
- El autoload real funciona **solo** por el catch-all `'Modules\\' => 'Modules/'`
  (`vendor/composer/autoload_psr4.php:109`; raíz `composer.json:51`). Eso obliga a
  que el segmento de namespace `Database\Factories` resuelva a un directorio
  `Database/Factories` en mayúscula. Con `database/factories` minúscula (como dice
  `design.md`) fallaría en Linux sin una entrada PSR-4 explícita en el composer raíz.
- Todos los demás módulos (FieldOps, Mailing, Prospects, Safety, Website) tienen
  mapeo explícito a `database/factories` minúscula en el composer raíz
  (`composer.json:42-50`). Opportunities es el único que no lo tiene y reintroduce
  el casing mixto que **CLA-527 eliminó a nivel repo** (known-risk resuelto).

Impacto: funciona hoy (PSR-4 fallback + FS case-sensitive coincide), pero
contradice el diseño y la convención post-CLA-527, deja config de autoload muerta
y engañosa en el composer.json del módulo, y reabre el riesgo latente si se activa
`classmap-authoritative` o se toca el catch-all.

Fix recomendado:
1. `git mv Modules/Opportunities/Database/Factories Modules/Opportunities/database/factories`
   (preservar historial) y actualizar el namespace de las factories a
   `Modules\Opportunities\Database\Factories` (sin cambio de namespace; solo la ruta física en minúscula).
2. Añadir en el composer raíz, junto al resto:
   - `"Modules\\Opportunities\\Database\\Factories\\": "Modules/Opportunities/database/factories/"` (autoload)
   - `"Modules\\Opportunities\\Tests\\": "Modules/Opportunities/tests/"` (autoload-dev)
3. `composer dump-autoload` y rerun del testsuite `Modules --filter=Opportunities`.

### B — WU7 ausente: sin test de reversibilidad/ownership de migraciones (Media-Alta para cierre)

El rango termina en WU6. No existe `Modules/Opportunities/tests/Feature/MigrationOwnershipTest.php`.
Por tanto R14 ("Reversible owned migrations") y la parte de migration-ownership /
reversibilidad de "Foundation acceptance tests" **no tienen test automatizado**.

Los `down()` existen y su orden inverso es estructuralmente correcto (verificado:
feedback→exposures→lot_revisions→lots/notices→buyers/opportunities→sources es
seguro), pero ninguna prueba garantiza que la reversión funciona ni que un
esquema/datos centinela ajeno sobrevive.

Fix recomendado: implementar WU7 según `tasks.md`:
- `MigrationOwnershipTest.php` sobre MySQL 8.4 aislado: crear esquema/datos
  centinela ajenos, aplicar solo las 6 migraciones Opportunities, inspeccionar
  tablas/FKs/conexión, revertir solo esas migraciones, restaurar en `finally`, y
  aseverar supervivencia del centinela.
- Set de aceptación cross-slice serial `php artisan test --testsuite=Modules --filter=Opportunities` + compat test de Core.
- Documentación (handoff/context-map) según WU7.

### C — Sanitización de `evidence_locator` prometida y no implementada (Baja-Media, seguridad)

`design.md` (§Provenance, §Security, tabla de riesgos) compromete: "Validation
rejects control characters and credential-bearing URL forms" y "Evidence locators
are sanitized and bounded". En el código solo existe el bound de longitud
(`varchar(1024)`); no hay validación de caracteres de control ni de URLs con
credenciales en `Buyer`, `OpportunityNotice`, `PursuitDecision`, `CommercialOutcome`.
El SPEC no exige explícitamente la sanitización → brecha de conformidad con el
diseño / mitigación de privacidad no cumplida, no violación dura del SPEC.

Fix recomendado (si se quiere honrar el diseño): guard de modelo (o Rule
reutilizable) que rechace caracteres de control y formas de URL con credenciales
(`user:pass@`, query con tokens) en `evidence_locator` al persistir, con test dedicado.

### D — `CommercialPreference` sin validación de modelo (Baja)

`design.md` promete "Model validation provides friendly failures for bounded
preference pairs". El modelo no tiene guard alguno; la validación recae
enteramente en los CHECK de DB (que sí rechazan formulas/JSON/SQL vía allow-list
regex, satisfaciendo "Reject an unbounded rule"). Consecuencia: los fallos afloran
como error crudo de DB en vez de excepción amigable. Cumple el SPEC; incumple el
detalle del diseño. Fix opcional: añadir validación de modelo con mensajes claros
+ mantener los CHECK como backstop.

### E — Invariantes de `DigestRecipient` solo a nivel de modelo (Informativo, bien documentado)

Los CHECK de confirmación-pareada y "activo requiere identidad" se movieron al
`saving()` del modelo (`DigestRecipient.php`) porque MySQL 8 (error 3823) prohíbe
CHECK sobre columnas gobernadas por `ON DELETE SET NULL`. Documentado con
precisión en la migración. Correcto y aceptable, pero no hay backstop de DB: un
INSERT crudo podría crear un recipient activo/no confirmado. Riesgo bajo (módulo
inerte, sin superficie de escritura cruda). Sin acción requerida.

## Matices menores de aserción (comportamiento ya garantizado)

- R12 "no sembrar": confirmado que no existe ningún seeder de Opportunities en el
  repo → cero recipients sembrados garantizado estructuralmente, pero no aseverado
  explícitamente con `DigestRecipient::count() === 0` tras `migrate:fresh --seed`.
  Añadir esa aserción en WU7 cerraría el escenario del SPEC de forma literal.
- R13 "inspeccionar dependencias de esquema": aislamiento CAFCA cubierto de facto
  (todas las FKs apuntan a `opportunities_*` o a `users` para atribución) pero sin
  un test que inspeccione explícitamente que ninguna FK apunta a tablas CAFCA.
  Considerar una aserción de FK en WU7.

## Comprobaciones que pasaron limpias

- Inertness: 0 rutas/comandos/recursos Filament/schedules; sin dirs
  `Jobs/Mail/Notifications/Console/Policies/Http`; `Opportunities: true` en
  `modules_statuses.json`; añadido a `Laravel13ModulesCompatibilityTest::EXPECTED_MODULES`.
- Colación `utf8mb4_bin` en todos los IDs externos; uniques compuestos correctos.
- `GuardsAppendOnlyRecords` en los 6 modelos de historial;
  `GuardsImmutableIdentity` en los 4 modelos raíz.
- Evidencia obligatoria para Won/Lost por CHECK; estados por CHECK allow-list.
- Atribución `actor_user_id` (nullOnDelete) + `actor_user_id_snapshot` NOT NULL.
- CAFCA/local: sin `protected $connection`, sin import Cafca, sin `sqlsrv`.
- Recipient factory por defecto inactivo/no confirmado/sin identidad; sin nombres
  reales (grep Bert/Kenis/Bertels/Orelvys = 0 en todo el módulo).
- Orden inverso de dependencias entre las 6 migraciones estructuralmente correcto.

## Recomendación de cierre

1. Aplicar fix A (casing/autoload) para alinear con la convención CLA-527.
2. Entregar WU7 con `MigrationOwnershipTest` (R14/R15) + aserciones menores R12/R13.
3. C y D son mejoras de conformidad con el diseño (opcionales según prioridad).
4. E es aceptable como está.

No declarar CLA-410 como Done hasta cubrir A y B.
