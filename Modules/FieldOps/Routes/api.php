<?php

use Illuminate\Support\Facades\Route;
use Modules\Core\Http\Middleware\SetLocaleFromHeader;
use Modules\FieldOps\Http\Controllers\AssignableEmployeeController;
use Modules\FieldOps\Http\Controllers\CatalogController;
use Modules\FieldOps\Http\Controllers\ClientContactController;
use Modules\FieldOps\Http\Controllers\ClientPortalInfrastructureController;
use Modules\FieldOps\Http\Controllers\ComplexController;
use Modules\FieldOps\Http\Controllers\ElectricalBoardController;
use Modules\FieldOps\Http\Controllers\FieldOpsMediaController;
use Modules\FieldOps\Http\Controllers\FieldOpsNotificationController;
use Modules\FieldOps\Http\Controllers\FoClientController;
use Modules\FieldOps\Http\Controllers\LuminaireController;
use Modules\FieldOps\Http\Controllers\LuminaireFrameController;
use Modules\FieldOps\Http\Controllers\LuminaireVisionController;
use Modules\FieldOps\Http\Controllers\MaintenanceRecordController;
use Modules\FieldOps\Http\Controllers\MaintenanceRequestController;
use Modules\FieldOps\Http\Controllers\MaintenanceWorkOrderController;
use Modules\FieldOps\Http\Controllers\PinCatalogController;
use Modules\FieldOps\Http\Controllers\StructureController;
use Modules\FieldOps\Http\Controllers\TerrainController;
use Modules\FieldOps\Http\Middleware\EnforceFieldOpsTenantAccess;

Route::middleware(['auth:sanctum', SetLocaleFromHeader::class, EnforceFieldOpsTenantAccess::class, 'organization:claesen'])
    ->prefix('v1/fieldops')->group(function () {
        // External client portal: a deliberately read-only, reduced topology projection.
        Route::get('/client-portal/infrastructure', [ClientPortalInfrastructureController::class, 'index']);

        // Canonical map-pin catalogs (Terrain/Structure/ElectricalBoard) — CLA-343, shared
        // with any authenticated FieldOps consumer, not client-portal-only.
        Route::get('/pin-catalog', [PinCatalogController::class, 'index']);

        // Clients
        Route::get('/clients', [FoClientController::class, 'index']);
        Route::get('/clients/{foClient}', [FoClientController::class, 'show']);
        Route::post('/clients/{foClient}/contacts/invitations', [ClientContactController::class, 'invite']);
        // CLA-554 — list/update an existing contact of this client. {user} must
        // never be reachable without an existing fo_client_user row for this
        // exact $foClient — enforced in ClientContactInvitationService::
        // updateMembership(), not by the route itself.
        Route::get('/clients/{foClient}/contacts', [ClientContactController::class, 'index']);
        Route::patch('/clients/{foClient}/contacts/{user}', [ClientContactController::class, 'update']);

        // Complexes (literal /map MUST stay registered before /{complex})
        Route::get('/complexes/map', [ComplexController::class, 'map']);
        Route::get('/complexes', [ComplexController::class, 'index']);
        Route::get('/complexes/{complex}/map', [ComplexController::class, 'detailMap']);
        Route::get('/complexes/{complex}', [ComplexController::class, 'show']);
        Route::put('/complexes/{complex}', [ComplexController::class, 'update']);
        Route::patch('/complexes/{complex}', [ComplexController::class, 'update']);
        Route::delete('/complexes/{complex}', [ComplexController::class, 'destroy']);

        // Terrain catalogs
        Route::get('/terrain-types', [TerrainController::class, 'types']);

        // Terrains
        Route::get('/terrains', [TerrainController::class, 'index']);
        Route::post('/terrains', [TerrainController::class, 'store']);
        Route::get('/terrains/count', [TerrainController::class, 'count']);
        Route::get('/terrains/{terrain}', [TerrainController::class, 'show']);
        Route::put('/terrains/{terrain}', [TerrainController::class, 'update']);
        Route::patch('/terrains/{terrain}', [TerrainController::class, 'update']);
        Route::delete('/terrains/{terrain}', [TerrainController::class, 'destroy']);
        Route::put('/terrains/{terrain}/outline', [TerrainController::class, 'putOutline']);
        Route::get('/terrains/{terrain}/outlines', [TerrainController::class, 'outlines']);
        Route::post('/terrains/{terrain}/archive', [TerrainController::class, 'archive']);
        Route::post('/terrains/{terrain}/restore', [TerrainController::class, 'restore']);

        // Structures
        Route::get('/structures', [StructureController::class, 'index']);
        Route::post('/structures', [StructureController::class, 'store']);
        Route::get('/structures/{structure}', [StructureController::class, 'show']);
        Route::put('/structures/{structure}', [StructureController::class, 'update']);
        Route::patch('/structures/{structure}', [StructureController::class, 'update']);
        Route::delete('/structures/{structure}', [StructureController::class, 'destroy']);
        Route::put('/structures/{structure}/terrains/{terrain}', [StructureController::class, 'attachTerrain']);
        Route::delete('/structures/{structure}/terrains/{terrain}', [StructureController::class, 'detachTerrain']);

        // LuminaireFrames
        Route::get('/luminaire-frames', [LuminaireFrameController::class, 'index']);
        Route::post('/luminaire-frames', [LuminaireFrameController::class, 'store']);
        Route::get('/luminaire-frames/{frame}', [LuminaireFrameController::class, 'show']);
        Route::put('/luminaire-frames/{frame}', [LuminaireFrameController::class, 'update']);
        Route::patch('/luminaire-frames/{frame}', [LuminaireFrameController::class, 'update']);
        Route::delete('/luminaire-frames/{frame}', [LuminaireFrameController::class, 'destroy']);
        Route::get('/luminaire-frames/{frame}/luminaires', [LuminaireFrameController::class, 'luminaires']);
        // Vision-assisted identification (CLA-386) — read-only suggestion, never persists.
        // CLA-502: throttled per user — real Claude Sonnet 5 calls, real cost.
        Route::post('/luminaire-frames/{frame}/vision-suggestions', [LuminaireVisionController::class, 'suggest'])
            ->middleware('throttle:10,1');
        // Vision-assisted multi-luminaire detection (CLA-391 / CLA-390 Fase 2) — read-only, never persists.
        Route::post('/luminaire-frames/{frame}/vision-luminaire-detections', [LuminaireVisionController::class, 'detectLuminaires'])
            ->middleware('throttle:10,1');

        // Luminaires
        // Luminaire index (CLA-578) — tenant-scoped listing for the Assets screen.
        Route::get('/luminaires', [LuminaireController::class, 'index']);
        Route::post('/luminaires', [LuminaireController::class, 'store']);
        Route::get('/luminaires/{luminaire}', [LuminaireController::class, 'show']);
        Route::put('/luminaires/{luminaire}', [LuminaireController::class, 'update']);
        Route::patch('/luminaires/{luminaire}', [LuminaireController::class, 'update']);
        Route::post('/luminaires/{luminaire}/replacement', [LuminaireController::class, 'replace']);
        Route::delete('/luminaires/{luminaire}', [LuminaireController::class, 'destroy']);

        // Electrical Boards
        Route::get('/electrical-boards', [ElectricalBoardController::class, 'index']);
        Route::post('/electrical-boards', [ElectricalBoardController::class, 'store']);
        Route::get('/electrical-boards/{electricalBoard}', [ElectricalBoardController::class, 'show']);
        Route::put('/electrical-boards/{electricalBoard}', [ElectricalBoardController::class, 'update']);
        Route::patch('/electrical-boards/{electricalBoard}', [ElectricalBoardController::class, 'update']);
        Route::delete('/electrical-boards/{electricalBoard}', [ElectricalBoardController::class, 'destroy']);

        // Maintenance catalog
        Route::get('/maintenance-types', [MaintenanceRecordController::class, 'types']);
        Route::get('/maintenance-requests', [MaintenanceRequestController::class, 'index']);
        Route::post('/maintenance-requests/intake/suggest', [MaintenanceRequestController::class, 'suggestIntake']);
        Route::post('/maintenance-requests', [MaintenanceRequestController::class, 'store']);
        Route::get('/maintenance-requests/{maintenanceRequest}', [MaintenanceRequestController::class, 'show']);
        Route::post('/maintenance-requests/{maintenanceRequest}/convert', [MaintenanceRequestController::class, 'convert']);
        Route::patch('/maintenance-requests/{maintenanceRequest}/respond', [MaintenanceRequestController::class, 'respond']);
        Route::post('/maintenance-requests/{maintenanceRequest}/messages', [MaintenanceRequestController::class, 'message']);
        Route::post('/maintenance-requests/{maintenanceRequest}/attachments', [MaintenanceRequestController::class, 'attachment']);
        Route::post('/maintenance-requests/{maintenanceRequest}/confirm', [MaintenanceRequestController::class, 'confirm']);
        Route::post('/maintenance-requests/{maintenanceRequest}/reopen', [MaintenanceRequestController::class, 'reopen']);
        Route::post('/maintenance-requests/{maintenanceRequest}/cancel', [MaintenanceRequestController::class, 'cancel']);
        Route::get('/maintenance-request-attachments/{media}', [MaintenanceRequestController::class, 'showAttachment']);

        // Operational notifications are scoped to FieldOps and the authenticated user.
        Route::get('/notifications', [FieldOpsNotificationController::class, 'index']);
        Route::get('/notifications/unread-count', [FieldOpsNotificationController::class, 'unreadCount']);
        Route::post('/notifications/read-all', [FieldOpsNotificationController::class, 'markAllAsRead']);
        Route::post('/notifications/{notification}/read', [FieldOpsNotificationController::class, 'markAsRead']);

        // Maintenance records (per equipment)
        Route::get('/luminaires/{luminaire}/maintenance-records', [MaintenanceRecordController::class, 'indexForLuminaire']);
        Route::get('/electrical-boards/{electricalBoard}/maintenance-records', [MaintenanceRecordController::class, 'indexForElectricalBoard']);

        // Maintenance planning and field execution. Creation starts from equipment;
        // completed maintenance records are produced only after backoffice validation.
        Route::post('/luminaires/{luminaire}/maintenance-work-orders', [MaintenanceWorkOrderController::class, 'storeForLuminaire']);
        Route::post('/electrical-boards/{electricalBoard}/maintenance-work-orders', [MaintenanceWorkOrderController::class, 'storeForElectricalBoard']);
        Route::post('/structures/{structure}/maintenance-work-orders', [MaintenanceWorkOrderController::class, 'storeForStructure']);
        Route::post('/terrains/{terrain}/maintenance-work-orders', [MaintenanceWorkOrderController::class, 'storeForTerrain']);
        // Self-service: create a work order already executed by whoever creates it (self-assigned,
        // closed in the same transaction) — no separate start/submit/validate actors.
        Route::post('/luminaires/{luminaire}/maintenance-work-orders/execute', [MaintenanceWorkOrderController::class, 'executeForLuminaire']);
        Route::post('/electrical-boards/{electricalBoard}/maintenance-work-orders/execute', [MaintenanceWorkOrderController::class, 'executeForElectricalBoard']);
        // Employees a planner can assign work to (CLA-866): same rule as the assignment check.
        Route::get('/assignable-employees', [AssignableEmployeeController::class, 'index']);
        // The paginated list and every literal below must stay registered before the {workOrder} wildcard.
        Route::get('/maintenance-work-orders', [MaintenanceWorkOrderController::class, 'index']);
        Route::get('/maintenance-work-orders/assigned', [MaintenanceWorkOrderController::class, 'assigned']);
        // Must stay registered before the {workOrder} wildcard below — a literal path
        // registered after a wildcard is never reached (CLA-405: this route was missing
        // entirely, and "history" was silently swallowed by {workOrder} as a bogus ID).
        Route::get('/maintenance-work-orders/history', [MaintenanceWorkOrderController::class, 'history']);
        // Reporting (CLA-578). Like /history above, these literal paths must stay
        // registered before the {workOrder} wildcard or they are never reached.
        Route::get('/maintenance-work-orders/stats', [MaintenanceWorkOrderController::class, 'stats']);
        Route::get('/maintenance-work-orders/export', [MaintenanceWorkOrderController::class, 'export']);
        Route::get('/maintenance-work-orders/{workOrder}', [MaintenanceWorkOrderController::class, 'show']);
        Route::patch('/maintenance-work-orders/{workOrder}/planning', [MaintenanceWorkOrderController::class, 'updatePlanning']);
        // Manual client visit notice (CLA-866, L61): admin or project manager in scope, never automatic.
        Route::post('/maintenance-work-orders/{workOrder}/notify-client', [MaintenanceWorkOrderController::class, 'notifyClient'])
            ->name('fieldops.work-orders.notify-client');
        Route::post('/maintenance-work-orders/{workOrder}/start', [MaintenanceWorkOrderController::class, 'start']);
        Route::post('/maintenance-work-orders/{workOrder}/submit', [MaintenanceWorkOrderController::class, 'submit']);
        Route::post('/maintenance-work-orders/{workOrder}/return', [MaintenanceWorkOrderController::class, 'returnForCorrection'])
            ->name('fieldops.work-orders.return');
        Route::post('/maintenance-work-orders/{workOrder}/validate', [MaintenanceWorkOrderController::class, 'validateAndClose'])
            ->name('fieldops.work-orders.validate');
        Route::post('/maintenance-work-orders/{workOrder}/override', [MaintenanceWorkOrderController::class, 'overrideAndClose'])
            ->name('fieldops.work-orders.override');

        // Maintenance records — stats and client-reported must be registered before the {maintenanceRecord} wildcard
        Route::get('/maintenance-records/stats/corrective', [MaintenanceRecordController::class, 'correctiveStats']);
        Route::get('/maintenance-records/client-reported/pending', [MaintenanceRecordController::class, 'pendingClientReported']);
        Route::get('/maintenance-records/client-reported/statistics', [MaintenanceRecordController::class, 'clientReportedStatistics']);

        Route::get('/maintenance-records/{maintenanceRecord}', [MaintenanceRecordController::class, 'show']);

        // Catalogs (dropdown data for create/edit forms — mirrors /terrain-types)
        Route::get('/structure-types', [CatalogController::class, 'structureTypes']);
        Route::get('/access-types', [CatalogController::class, 'accessTypes']);
        Route::get('/safety-types', [CatalogController::class, 'safetyTypes']);
        Route::get('/electrical-board-types', [CatalogController::class, 'electricalBoardTypes']);
        Route::get('/luminaire-frame-types', [CatalogController::class, 'luminaireFrameTypes']);
        Route::post('/luminaire-frame-types/custom', [CatalogController::class, 'storeCustomLuminaireFrameType']);
        // CLA-502: throttled per user — real Claude Sonnet 5 / OpenAI calls, real cost.
        Route::post('/luminaire-frame-types/vision-suggestions', [LuminaireVisionController::class, 'suggestFrameType'])
            ->middleware('throttle:10,1');
        // CLA-409 (CLA-390 Fase 3) — read-only generation preview + creation from an accepted preview.
        Route::post('/luminaire-frame-types/vision-generate', [LuminaireVisionController::class, 'generateFrameType'])
            ->middleware('throttle:10,1');
        Route::post('/luminaire-frame-types/from-generated', [CatalogController::class, 'storeGeneratedLuminaireFrameType'])
            ->middleware('throttle:10,1');
        Route::get('/luminaire-types', [CatalogController::class, 'luminaireTypes']);
        Route::post('/luminaire-types/from-suggestion', [CatalogController::class, 'storeLuminaireTypeFromSuggestion'])
            ->middleware('throttle:10,1');
        Route::get('/luminaire-subgroups', [CatalogController::class, 'luminaireSubgroups']);

        // Media (photos/videos/documents attached to complexes, terrains, structures, electrical boards, luminaires)
        Route::post('/{modelType}/{modelId}/media', [FieldOpsMediaController::class, 'store'])
            ->where('modelType', 'complexes|terrains|structures|electrical-boards|luminaires')
            ->where('modelId', '[0-9]+');
        Route::get('/media/{media}', [FieldOpsMediaController::class, 'show']);
        Route::delete('/media/{media}', [FieldOpsMediaController::class, 'destroy']);
    });
