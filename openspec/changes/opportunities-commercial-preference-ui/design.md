# CLA-415 — Design: CommercialPreference backoffice UI

## Context

`CommercialPreference` is the only mutable, business-declared config table
in `Modules/Opportunities` with a live scoring consumer and zero write
path. `EvaluationInput::build()` already plucks
`GeographyCountry`+`Excluded`+`is_active` rows; this change gives humans a
safe way to create them.

## Architecture

```
CommercialPreferenceResource (Filament, growth_acquisition nav group)
        │
        ├── ListCommercialPreferences
        ├── CreateCommercialPreference ──┐
        └── EditCommercialPreference ────┤
                                          ▼
                          CommercialPreferenceService
                          (create/update/archive/activate)
                                          │
                        validates shape + duplicate-declaration
                        (ahead of the DB CHECK/unique backstop)
                                          │
                                          ▼
                          CommercialPreference::create()/save()
                          (sets created_by_*/updated_by_* from $actor)
                                          │
                                          ▼
                    already read live by Scoring/EvaluationInput.php
                    (unchanged by this ticket)
```

## Schema

### `..._add_audit_columns_to_opportunities_commercial_preferences.php`

| Column | Type | Notes |
|---|---|---|
| `created_by_user_id` | FK → `users`, nullable, `nullOnDelete()` | |
| `created_by_user_id_snapshot` | `unsignedBigInteger` nullable | survives user deletion, set once at creation |
| `updated_by_user_id` | FK → `users`, nullable, `nullOnDelete()` | |
| `updated_by_user_id_snapshot` | `unsignedBigInteger` nullable | overwritten on every save |

Nullable throughout — existing rows created before this migration (none in
any real environment, but any raw-inserted test fixture) stay valid.
`down()` drops the four columns.

## Code layout (all under `Modules/Opportunities`)

```
Models/
  CommercialPreference.php         (+4 fillable/casts, +2 relations)
Services/
  CommercialPreferenceService.php  (new)
Filament/
  Resources/
    CommercialPreferenceResource.php
    CommercialPreferences/
      Pages/
        ListCommercialPreferences.php
        CreateCommercialPreference.php
        EditCommercialPreference.php
lang/
  en/resource.php  (+commercial_preferences keys)
  nl/resource.php  (+commercial_preferences keys)
database/migrations/
  2026_09_18_XXXXXX_add_audit_columns_to_opportunities_commercial_preferences.php
tests/Feature/
  CommercialPreferenceAuditColumnsTest.php
  CommercialPreferenceServiceTest.php
  CommercialPreferenceResourceTest.php
```

## `CommercialPreferenceService`

```php
final class CommercialPreferenceService
{
    public function create(User $actor, array $data): CommercialPreference
    {
        $this->assertValidCountryShape($data['declared_value']);
        $this->assertNotAlreadyDeclared($data);

        return CommercialPreference::create([
            'scope' => $data['scope'],
            'opportunity_source_id' => $data['opportunity_source_id'] ?? null,
            'dimension' => CommercialPreferenceDimension::GeographyCountry,
            'value_type' => CommercialPreferenceValueType::IsoCountryCode,
            'declared_value' => strtoupper($data['declared_value']),
            'disposition' => $data['disposition'],
            'is_active' => $data['is_active'] ?? false,
            'archived_at' => ($data['is_active'] ?? false) ? null : now(),
            'created_by_user_id' => $actor->id,
            'created_by_user_id_snapshot' => $actor->id,
            'updated_by_user_id' => $actor->id,
            'updated_by_user_id_snapshot' => $actor->id,
        ]);
    }

    public function update(CommercialPreference $preference, User $actor, array $data): CommercialPreference
    {
        $this->assertValidCountryShape($data['declared_value']);
        $this->assertNotAlreadyDeclared($data, ignoring: $preference);

        $preference->fill([
            'scope' => $data['scope'],
            'opportunity_source_id' => $data['opportunity_source_id'] ?? null,
            'declared_value' => strtoupper($data['declared_value']),
            'disposition' => $data['disposition'],
            'is_active' => $data['is_active'] ?? $preference->is_active,
            'updated_by_user_id' => $actor->id,
            'updated_by_user_id_snapshot' => $actor->id,
        ]);
        $preference->archived_at = $preference->is_active ? null : ($preference->archived_at ?? now());
        $preference->save();

        return $preference;
    }

    public function archive(CommercialPreference $preference, User $actor): CommercialPreference { /* is_active=false, archived_at=now(), updated_by_* */ }

    public function activate(CommercialPreference $preference, User $actor): CommercialPreference { /* is_active=true, archived_at=null, updated_by_* -- re-checks duplicate shape is unaffected since it's the same row */ }
}
```

- `assertValidCountryShape()`: `preg_match('/^[A-Z]{2}$/i', $value)`, throws
  `ValidationException` keyed to `declared_value` if it doesn't match —
  ahead of the DB's own `REGEXP_LIKE` CHECK.
- `assertNotAlreadyDeclared()`: queries
  `CommercialPreference::where('scope', ...)->where('opportunity_source_id', ...)->where('dimension', GeographyCountry)->where('value_type', IsoCountryCode)->where('declared_value', strtoupper(...))->where('disposition', ...)` —
  matching the exact tuple the DB's composite unique index covers,
  **regardless of `is_active`** (an archived row still counts, per the
  Research finding) — `when(ignoring: $preference)` excludes the row being
  edited from its own duplicate check. Throws `ValidationException` keyed
  to `declared_value` naming the existing row's id if found.

## Filament form (Create/Edit, identical schema)

- `Select::make('scope')` — `CommercialPreferenceScope` cases, `live()`.
- `Select::make('opportunity_source_id')` — options from
  `OpportunitySource::pluck('name', 'id')` (or the closest display column),
  `required(fn (Get $get) => $get('scope') === 'source')`,
  `visible(fn (Get $get) => $get('scope') === 'source')`.
- `TextInput::make('declared_value')` — `maxLength(2)`,
  `formatStateUsing(fn ($state) => $state ? strtoupper($state) : $state)`,
  `regex('/^[A-Za-z]{2}$/')` (client-side hint; the Service is the real
  gate).
- `Select::make('disposition')` — `CommercialPreferenceDisposition` cases.
- `Toggle::make('is_active')` — label makes clear that off = archived/
  pending, not deleted.

`dimension`/`value_type` are **not** form fields — the Service hardcodes
them to `GeographyCountry`/`IsoCountryCode`, the only supported dimension
per the confirmed non-goal.

`CreateCommercialPreference`/`EditCommercialPreference` delegate to
`CommercialPreferenceService` in their save hooks
(`handleRecordCreation()`/`handleRecordUpdate()` overrides), never letting
Filament's default `Model::create()`/`->save()` run directly — mirrors
CLA-418's Action→Service delegation discipline, extended to full-resource
CRUD pages here since this is genuinely mutable configuration, not an
append-only history.

A thrown `ValidationException` from the Service, with bare keys
(`declared_value`), is caught in the page's save-hook override and
re-thrown with the key namespaced to the actual form field path
(`data.declared_value`, the Create/Edit page's own form state path — not
`mountedActions.{index}.data.*`, since this isn't a modal Action, it's the
page's own record form) — same root cause and fix shape as CLA-418 WU4's
`recordCommercialOutcome`, different namespace because this is a full page
form, not a mounted Action.

## `CommercialPreferenceResource`

```php
public static function canAccess(): bool
{
    return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
}

public static function canDelete($record): bool { return false; }
public static function canDeleteAny(): bool { return false; }
```

`getNavigationGroup()` → `__('navigation.groups.growth_acquisition')`,
same group as `OpportunityResource` (no new nav group; two resources
already share one group with no existing `getNavigationSort()` precedent
in this repo — order is Filament's default, not fixed by this ticket).

Table columns: `scope`, `opportunity_source_id` (source name or "Global"),
`declared_value`, `disposition` (badge), `is_active` (badge,
"Active"/"Archived"), `updated_by.name`, `updated_at`.

## Testing

- **`CommercialPreferenceAuditColumnsTest`**: migration adds the four
  columns nullable; `MigrationOwnershipTest` extended (file count, table
  list unchanged since no new table — only a column-adding migration).
- **`CommercialPreferenceServiceTest`**: valid country creates a row with
  all four audit columns populated from the given actor; lowercase/3-letter/
  non-alpha input raises `ValidationException` keyed to `declared_value`
  before any DB write (assert zero rows created); declaring the same
  tuple twice (both while the first is active, and after archiving the
  first) raises `ValidationException`, never a `QueryException`;
  `update()` on the same row changes `updated_by_*` but leaves
  `created_by_*` untouched; `archive()`/`activate()` round-trip
  `is_active`/`archived_at` without ever creating a second row; declaring
  a non-BE/NL/DE EU country (the ticket's own "other EU countries near
  Belgium" scenario) succeeds — no hardcoded country whitelist exists
  beyond the alpha-2 shape.
- **`CommercialPreferenceResourceTest`**: RBAC role-matrix (same
  `foreach` convention as `OpportunityResourceAuthorizationTest`); a
  Livewire form submission with an invalid country shows a field error and
  creates zero rows; a valid submission creates one row with audit columns
  populated from the acting admin; editing an existing row's `is_active`
  toggle round-trips through `archived_at` correctly; `canDelete()` is
  `false`, no delete action is offered.
- **End-to-end**: extend or add alongside
  `OpportunityEvaluatorTest::test_excluded_country_eliminates_end_to_end`
  a variant that creates the exclusion **through
  `CommercialPreferenceService`** (not a raw factory row) and asserts the
  evaluator still eliminates the matching notice — proving the UI's write
  path and the evaluator's read path agree.
- **`ModuleInertnessTest`**: extend
  `test_opportunities_registers_no_routes_beyond_the_review_workspace_pages`
  (rename if needed) to include the three new
  `CommercialPreferenceResource` page routes alongside the existing two —
  no new operational-directory narrowing needed (`Filament/` is already
  allowed since CLA-418).

## Tradeoffs

| Decision | Alternative | Why chosen |
|---|---|---|
| Full CRUD via Service + Filament pages | Header Actions on a read-only resource (CLA-418's pattern) | `CommercialPreference` is genuinely mutable config, not an append-only history — a real Create/Edit form is the right tool, not action-triggered row inserts |
| Duplicate-declaration check ignores `is_active` | Only check active rows | The DB's own unique index doesn't exempt archived rows either — matching it exactly avoids a Service that's laxer than its own backstop |
| No `ProcurementCategory` in the form | Expose all dimensions generically | No live consumer; would let admins configure something inert (see proposal Non-goals) |
| Audit via FK+snapshot pair, not just FK | FK only, `nullOnDelete()` | Matches this module's own established convention everywhere else; survives user deletion |

## Rollout and rollback

No push, PR, deploy, or Linear transition without explicit GO. Each Work
Unit (`tasks.md`) independently revertible; `Scoring/EvaluationInput.php`
is read-only from this ticket's perspective throughout.

## Acceptance traceability

| Requirement | Mechanism |
|---|---|
| P1 (RBAC) | `CommercialPreferenceResource::canAccess()`, role-matrix test |
| P2 (geography_country only) | Service hardcodes dimension/value_type; no form field for either |
| P3 (never hard-delete) | `canDelete()`/`canDeleteAny()` false; archive/activate round-trip the same row |
| P4 (audited) | Four new columns, populated by the Service on every write |
| P5 (pending by default, no fabricated activation) | `is_active` defaults false in the form; no seeder added |
| P6 (clear errors, no raw QueryException) | Service pre-validates shape and duplication ahead of the DB backstop |
| P7 (declared vs. learned separation) | UI copy/labels only reference declared rules; no code path touches any learned-preference concept (unimplemented) |
