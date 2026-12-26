<?php

declare(strict_types=1);

namespace Modules\FieldOps\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\MaintenanceWorkOrderStatus;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\FoMaintenanceRecord;
use Modules\FieldOps\Models\FoMaintenanceRequest;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;

class FieldOpsTenantService
{
    public function isClientUser(User $user): bool
    {
        return $user->hasRole('client');
    }

    // CLA-554: extracted from ClientContactInvitationService (which owned this
    // check alone before CLA-553/554 added more contact-management endpoints) so
    // every endpoint that manages a FoClient's contacts shares one rule instead
    // of re-implementing it. Intentionally stricter than canView()/allowedClientIds()
    // above: seeing *who else* has access and what they can do is management
    // information, not general read access, so a plain can_view=true contact
    // without can_manage_contacts is correctly rejected here.
    // CLA-556: split from assertCanManageContacts() so the client-portal frontend
    // can DISCOVER the capability (via FoClientResource) without first needing
    // it — calling assertCanManageContacts() to check would 403 exactly the
    // sessions that don't have it yet, which is the case this exists to answer.
    public function canManageContacts(FoClient $client, User $actor): bool
    {
        if (! $this->isClientUser($actor)) {
            return $actor->hasAnyRole(['admin', 'super_admin']);
        }

        return $actor->fieldOpsClients()
            ->where('fo_clients.id', $client->id)
            ->wherePivot('is_active', true)
            ->wherePivot('can_view', true)
            ->wherePivot('can_manage_contacts', true)
            ->exists();
    }

    public function assertCanManageContacts(FoClient $client, User $actor): void
    {
        if (! $this->canManageContacts($client, $actor)) {
            throw new AuthorizationException;
        }
    }

    // CLA-364: distinct from isClientUser() — this is about *scope*, not the
    // Client Portal specifically. A technician/project_manager without this
    // permission is scoped the same way a client is (allowedClientIds() below),
    // but keeps every other client-only restriction (isClientUser() call sites
    // elsewhere, e.g. the maintenance-work-order block) untouched.
    //
    // CLA-558: the Spatie permission alone is not enough once
    // organizations.enforce is on (D2 — Spatie roles/permissions stay global
    // on purpose). Without the organization check below, a future Bertels
    // user holding any role that carries fieldops.view-all-clients
    // (super_admin, admin, financial_manager, hr_manager, viewer, or
    // project_manager per CLA-377) would get unrestricted read/write access
    // to every Claesen FieldOps record, regardless of Gate::before (D5) — the
    // gap CLA-557 found and deliberately deferred here rather than fixing
    // inline on already-delicate tenant-isolation logic (CLA-266/364/369/
    // 375/377/496/497). Inert with the flag off (belongsToOwningOrganization()
    // short-circuits to true), matching every other P5 mechanism.
    public function hasBroadAccess(User $user): bool
    {
        return $user->can('fieldops.view-all-clients') && $this->belongsToOwningOrganization($user);
    }

    /**
     * CLA-866 (B8): roles that plan work — assign and schedule orders, triage requests and
     * pick assignees. Whether they may act on one concrete order or request is decided
     * separately by the client scope (WorkOrderReportingService::canPlan(), canTriageRequest()).
     */
    public function isBackofficePlanner(User $user): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin', 'project_manager']);
    }

    /**
     * CLA-866 (B8): convert and respond on a maintenance request. Admins always; a project
     * manager only for the clients he may see (technicians, viewers and clients never; a
     * user who also holds the technician role is a technician: own work only).
     */
    public function canTriageRequest(User $user, FoMaintenanceRequest $request): bool
    {
        if ($user->hasAnyRole(['super_admin', 'admin'])) {
            return true;
        }

        return $user->hasRole('project_manager') && ! $user->hasRole('technician') && $this->canView($user, $request);
    }

    /**
     * CLA-847: global catalog AI endpoints have no route-bound equipment model
     * for EnforceFieldOpsTenantAccess to authorize. Non-broad-access users
     * (e.g. technicians) must hold at least one active assigned client or an
     * open assigned work order (CLA-500) before invoking paid AI providers or
     * persisting global catalog types.
     */
    public function hasActiveFieldOpsScope(User $user): bool
    {
        if ($this->isClientUser($user)) {
            return false;
        }

        if ($this->hasBroadAccess($user)) {
            return true;
        }

        if ($this->allowedClientIds($user)->isNotEmpty()) {
            return true;
        }

        if (! $user->employee_id) {
            return false;
        }

        return FoMaintenanceWorkOrder::query()
            ->where('assigned_employee_id', $user->employee_id)
            ->whereNotIn('status', [MaintenanceWorkOrderStatus::COMPLETED, MaintenanceWorkOrderStatus::CANCELLED])
            ->exists();
    }

    /**
     * Whether $user's own organization is the one FieldOps belongs to
     * (config('organizations.owned_modules'), D9) — same derivation
     * Gate::before (app/Providers/AppServiceProvider.php, D5) and
     * RequireOrganization (P5b) already use, kept local here because this
     * check only ever applies to the 'fieldops' module key.
     */
    private function belongsToOwningOrganization(User $user): bool
    {
        if (! config('organizations.enforce')) {
            return true;
        }

        $owningSlug = collect(config('organizations.owned_modules'))
            ->filter(fn (array $modules) => in_array('fieldops', $modules, true))
            ->keys()
            ->first();

        return $owningSlug !== null && $user->organization?->slug === $owningSlug;
    }

    /** @return Collection<int, int> */
    public function allowedClientIds(User $user): Collection
    {
        if ($this->hasBroadAccess($user)) {
            return collect();
        }

        return $user->fieldOpsClients()
            ->wherePivot('is_active', true)
            ->wherePivot('can_view', true)
            ->pluck('fo_clients.id')
            ->map(fn ($id): int => (int) $id)
            ->values();
    }

    public function scopeForUser(Builder $query, User $user, string $modelClass): Builder
    {
        if ($this->hasBroadAccess($user)) {
            return $query;
        }

        $clientIds = $this->allowedClientIds($user)->all();

        if ($clientIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return match ($modelClass) {
            FoClient::class => $query->whereIn('fo_clients.id', $clientIds),
            Complex::class => $query->whereIn('client_id', $clientIds),
            Terrain::class => $query->whereHas('complex', fn (Builder $builder) => $builder->whereIn('client_id', $clientIds)),
            Structure::class => $this->scopeStructures($query, $clientIds),
            LuminaireFrame::class => $this->scopeFrames($query, $clientIds),
            Luminaire::class => $this->scopeLuminaires($query, $clientIds),
            ElectricalBoard::class => $this->scopeElectricalBoards($query, $clientIds),
            FoMaintenanceRecord::class => $query->whereIn('client_id', $clientIds),
            FoMaintenanceRequest::class => $query->whereIn('client_id', $clientIds),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function canView(User $user, Model $model): bool
    {
        // CLA-369: Client Portal-only rule, independent of scope — clients never
        // see work orders (an internal concept), but a scoped technician/
        // project_manager must still be able to view their own, so this check
        // stays tied to isClientUser() rather than the general scoping gate below.
        if ($model instanceof FoMaintenanceWorkOrder && $this->isClientUser($user)) {
            return false;
        }

        if ($this->hasBroadAccess($user)) {
            return true;
        }

        if ($model instanceof FoMaintenanceRequest) {
            return $this->allowedClientIds($user)->contains((int) $model->client_id);
        }

        // CLA-500: a work order or maintenance record assigned/attributed to this
        // employee is theirs to view permanently, regardless of status — this is
        // ownership of one specific record, not equipment access, so it never
        // expires. Before CLA-500 this instead merged the employee's client_id
        // into the general allowed set, which also (incorrectly) let them view
        // every other work order/record for that client, not just their own.
        // CLA-814 (S22): a technician sees only their own work orders. Having a client
        // assigned (fo_client_user) opens that client's equipment, requests and history
        // for reading, never the colleagues' work orders.
        if ($model instanceof FoMaintenanceWorkOrder && $user->hasRole('technician')) {
            return $user->employee_id && (string) $model->assigned_employee_id === (string) $user->employee_id;
        }

        if ($model instanceof FoMaintenanceWorkOrder) {
            return $this->allowedClientIds($user)->contains((int) $model->client_id)
                || ($user->employee_id && (string) $model->assigned_employee_id === (string) $user->employee_id);
        }

        if ($model instanceof FoMaintenanceRecord) {
            return $this->allowedClientIds($user)->contains((int) $model->client_id)
                || ($user->employee_id && (string) $model->employee_id === (string) $user->employee_id);
        }

        $allowed = $this->allowedClientIds($user);
        $owners = $this->ownerClientIds($model);

        if ($owners->count() === 1 && $allowed->contains($owners->first())) {
            return true;
        }

        // CLA-500: equipment linked to an ACTIVE assigned work order stays
        // viewable outside the technician's client scope (the original CLA-375
        // need), narrowed to that order's own maintainable + ancestor chain
        // instead of the whole client, and only while the order is open —
        // closing it revokes this grant. The FoMaintenanceWorkOrder/
        // FoMaintenanceRecord ownership checks above are separate and never
        // expire.
        return $this->assignedWorkOrderEquipmentTargets($user)
            ->contains(fn (array $target): bool => $target['class'] === $model::class && $target['id'] === $model->getKey());
    }

    /** @return Collection<int, array{class: class-string, id: int}> */
    private function assignedWorkOrderEquipmentTargets(User $user): Collection
    {
        if (! $user->employee_id) {
            return collect();
        }

        return FoMaintenanceWorkOrder::query()
            ->where('assigned_employee_id', $user->employee_id)
            ->whereNotIn('status', [MaintenanceWorkOrderStatus::COMPLETED, MaintenanceWorkOrderStatus::CANCELLED])
            ->with('maintainable')
            ->get()
            ->flatMap(fn (FoMaintenanceWorkOrder $order) => $this->maintainableChain($order->maintainable))
            ->unique(fn (array $target): string => $target['class'].':'.$target['id'])
            ->values();
    }

    /** @return Collection<int, array{class: class-string, id: int}> */
    private function maintainableChain(?Model $maintainable): Collection
    {
        if (! $maintainable) {
            return collect();
        }

        $chain = collect([['class' => $maintainable::class, 'id' => $maintainable->getKey()]]);

        if ($maintainable instanceof Luminaire) {
            return $maintainable->luminaireFrame
                ? $chain->merge($this->maintainableChain($maintainable->luminaireFrame))
                : $chain;
        }

        if ($maintainable instanceof LuminaireFrame) {
            foreach ($maintainable->structures as $structure) {
                $chain->push(['class' => Structure::class, 'id' => $structure->id]);
                $chain = $chain->merge($this->terrainAndComplexChain($structure));
            }

            return $chain;
        }

        if ($maintainable instanceof ElectricalBoard) {
            foreach ($maintainable->complexes as $complex) {
                $chain->push(['class' => Complex::class, 'id' => $complex->id]);
            }
            foreach ($maintainable->terrains as $terrain) {
                $chain->push(['class' => Terrain::class, 'id' => $terrain->id]);
                $chain->push(['class' => Complex::class, 'id' => $terrain->complex_id]);
            }
            foreach ($maintainable->structures as $structure) {
                $chain->push(['class' => Structure::class, 'id' => $structure->id]);
                $chain = $chain->merge($this->terrainAndComplexChain($structure));
            }

            return $chain;
        }

        return $chain;
    }

    /** @return Collection<int, array{class: class-string, id: int}> */
    private function terrainAndComplexChain(Structure $structure): Collection
    {
        $chain = collect();

        if ($structure->complex_id !== null) {
            $chain->push(['class' => Complex::class, 'id' => (int) $structure->complex_id]);
        }

        foreach ($structure->terrains as $terrain) {
            $chain->push(['class' => Terrain::class, 'id' => $terrain->id]);
            $chain->push(['class' => Complex::class, 'id' => $terrain->complex_id]);
        }

        return $chain;
    }

    /** @return Collection<int, int> */
    public function ownerClientIds(Model $model): Collection
    {
        $ids = match (true) {
            $model instanceof FoClient => collect([$model->getKey()]),
            $model instanceof Complex => collect([$model->client_id]),
            $model instanceof Terrain => collect([$model->complex()->value('client_id')]),
            $model instanceof Structure => $this->structureOwnerClientIds($model),
            $model instanceof LuminaireFrame => $model->structures()
                ->with(['complex:id,client_id', 'terrains.complex:id,client_id'])->get()
                ->flatMap(fn (Structure $structure): Collection => $this->structureOwnerClientIds($structure)),
            $model instanceof Luminaire => $model->luminaireFrame
                ? $this->ownerClientIds($model->luminaireFrame)
                : collect(),
            $model instanceof ElectricalBoard => $model->complexes()->pluck('fo_complexes.client_id')
                ->merge($model->terrains()->with('complex:id,client_id')->get()->pluck('complex.client_id'))
                ->merge($model->structures()->with(['complex:id,client_id', 'terrains.complex:id,client_id'])->get()
                    ->flatMap(fn (Structure $structure): Collection => $this->structureOwnerClientIds($structure))),
            $model instanceof FoMaintenanceRecord => collect([$model->client_id]),
            $model instanceof FoMaintenanceRequest => collect([$model->client_id]),
            $model instanceof FoMaintenanceWorkOrder => collect([$model->client_id]),
            default => collect(),
        };

        return collect($ids)->filter()->map(fn ($id): int => (int) $id)->unique()->values();
    }

    private function structureOwnerClientIds(Structure $structure): Collection
    {
        if ($structure->complex_id !== null) {
            $clientId = $structure->relationLoaded('complex')
                ? $structure->complex?->client_id
                : $structure->complex()->value('client_id');

            return collect([$clientId]);
        }

        $terrains = $structure->relationLoaded('terrains')
            ? $structure->terrains
            : $structure->terrains()->with('complex:id,client_id')->get();

        return $terrains->pluck('complex.client_id');
    }

    private function applyStructureBelongsToClients(Builder $query, array $clientIds): Builder
    {
        return $query->where(function (Builder $builder) use ($clientIds): void {
            $builder->where(function (Builder $owned) use ($clientIds): void {
                $owned->whereNotNull('fo_structures.complex_id')
                    ->whereHas('complex', fn (Builder $complex) => $complex->whereIn('client_id', $clientIds));
            })->orWhere(function (Builder $legacy) use ($clientIds): void {
                $legacy->whereNull('fo_structures.complex_id')
                    ->whereHas('terrains.complex', fn (Builder $complex) => $complex->whereIn('client_id', $clientIds))
                    ->whereDoesntHave('terrains.complex', fn (Builder $complex) => $complex->whereNotIn('client_id', $clientIds));
            });
        });
    }

    private function applyStructureBelongsOutsideClients(Builder $query, array $clientIds): Builder
    {
        return $query->where(function (Builder $builder) use ($clientIds): void {
            $builder->where(function (Builder $owned) use ($clientIds): void {
                $owned->whereNotNull('fo_structures.complex_id')
                    ->whereHas('complex', fn (Builder $complex) => $complex->whereNotIn('client_id', $clientIds));
            })->orWhere(function (Builder $legacy) use ($clientIds): void {
                $legacy->whereNull('fo_structures.complex_id')
                    ->whereHas('terrains.complex', fn (Builder $complex) => $complex->whereNotIn('client_id', $clientIds));
            });
        });
    }

    private function scopeStructures(Builder $query, array $clientIds): Builder
    {
        return $this->applyStructureBelongsToClients($query, $clientIds);
    }

    private function scopeFrames(Builder $query, array $clientIds): Builder
    {
        return $query
            ->whereHas('structures', fn (Builder $builder) => $this->applyStructureBelongsToClients($builder, $clientIds))
            ->whereDoesntHave('structures', fn (Builder $builder) => $this->applyStructureBelongsOutsideClients($builder, $clientIds));
    }

    private function scopeLuminaires(Builder $query, array $clientIds): Builder
    {
        return $query
            ->whereHas('luminaireFrame.structures', fn (Builder $builder) => $this->applyStructureBelongsToClients($builder, $clientIds))
            ->whereDoesntHave('luminaireFrame.structures', fn (Builder $builder) => $this->applyStructureBelongsOutsideClients($builder, $clientIds));
    }

    private function scopeElectricalBoards(Builder $query, array $clientIds): Builder
    {
        return $query
            ->where(function (Builder $builder) use ($clientIds): void {
                $builder->whereHas('complexes', fn (Builder $related) => $related->whereIn('client_id', $clientIds))
                    ->orWhereHas('terrains.complex', fn (Builder $related) => $related->whereIn('client_id', $clientIds))
                    ->orWhereHas('structures', fn (Builder $related) => $this->applyStructureBelongsToClients($related, $clientIds));
            })
            ->whereDoesntHave('complexes', fn (Builder $builder) => $builder->whereNotIn('client_id', $clientIds))
            ->whereDoesntHave('terrains.complex', fn (Builder $builder) => $builder->whereNotIn('client_id', $clientIds))
            ->whereDoesntHave('structures', fn (Builder $builder) => $this->applyStructureBelongsOutsideClients($builder, $clientIds));
    }
}
