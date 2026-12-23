<?php

namespace Modules\Magazijn\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Magazijn\Services\CafcaWriteBack;
use Modules\Magazijn\Support\MagazijnAccess;

/** KNX-77 S11: el `User` del frontend { id, name, email } + KNX-85: si la app puede ofrecer "Naar CAFCA". */
class MeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json($user->only(['id', 'name', 'email']) + [
            'can_write_cafca' => CafcaWriteBack::enabled() && MagazijnAccess::mayWriteCafca($user),
        ]);
    }
}
