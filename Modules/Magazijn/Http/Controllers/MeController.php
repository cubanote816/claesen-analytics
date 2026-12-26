<?php

namespace Modules\Magazijn\Http\Controllers;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Magazijn\Ai\ProductPhotoReader;
use Modules\Magazijn\Services\CafcaWriteBack;
use Modules\Magazijn\Services\GuestMode;
use Modules\Magazijn\Services\InventorySince;
use Modules\Magazijn\Services\ProductPhotoAnalyzer;
use Modules\Magazijn\Support\MagazijnAccess;

/**
 * KNX-77 S11: el `User` del frontend { id, name, email } + KNX-85: si la app puede ofrecer "Naar CAFCA"
 * + MAG-12: `guest` (null, or the CAFCA user the guest session acts as)
 * + MAG-15: `ai_assistant` (the app may offer "Invullen met AI")
 * + MAG-25: `inventory_since` (the central «Counted since» day, or null).
 */
class MeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json(self::payload($request->user()));
    }

    /** @return array<string, mixed> */
    public static function payload(Authenticatable $user): array
    {
        $guest = app(GuestMode::class);
        $cafcaUser = $guest->isGuestAccount($user) ? $guest->current() : null;

        return $user->only(['id', 'name', 'email']) + [
            'can_write_cafca' => CafcaWriteBack::enabled() && MagazijnAccess::mayWriteCafca($user),
            // MAG-15: show "Invullen met AI" only when the kill switch is on and a provider that reads images is ready
            'ai_assistant' => ProductPhotoAnalyzer::enabled() && app(ProductPhotoReader::class)->available(),
            'guest' => $cafcaUser === null ? null : ['cafca_user' => $guest->present($cafcaUser)],
            'inventory_since' => app(InventorySince::class)->get(),
        ];
    }
}
