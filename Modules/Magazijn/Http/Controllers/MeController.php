<?php

namespace Modules\Magazijn\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** KNX-77 S11: el `User` del frontend, solo { id, name, email }. */
class MeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json($request->user()->only(['id', 'name', 'email']));
    }
}
