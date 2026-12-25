<?php

namespace Modules\Magazijn\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Services\GuestMode;
use Modules\Magazijn\Services\LastCounted;
use Modules\Magazijn\Services\Zones;

/** MAG-24 S4: zones with their progress, the soft claim «Ik tel: <zone>» and «Mijn tellingen». */
class ZoneController extends Controller
{
    /** `counted_since` (Y-m-d) = counted from that day on, like `GET summary`. */
    public function index(Request $request, Zones $zones): JsonResponse
    {
        $since = $request->validate(['counted_since' => ['nullable', 'date_format:Y-m-d']])['counted_since'] ?? null;
        $user = $request->user();

        return response()->json(['data' => array_map(fn (array $zone) => [
            'name' => $zone['name'],
            'type' => $zone['type'],
            'total' => $zone['total'],
            'counted' => $zone['counted'],
            'claim' => $zone['claim'] === null ? null : Zones::present($zone['claim'], $user),
            'last_counted' => $zone['last_counted'] === null ? null : ['at' => $zone['last_counted']['at']->toIso8601String(), 'by' => $zone['last_counted']['by']],
        ], $zones->progress($since))]);
    }

    /** 200 the claim is mine; 409 `zone_claimed` somebody else holds it (unless `force`); 404 unknown (or inactive) zone. */
    public function claim(Request $request, string $name, Zones $zones): JsonResponse
    {
        $request->validate(['force' => ['sometimes', 'boolean']]);
        $zone = $zones->find($name);
        abort_if($zone === null, 404);

        $claim = $zones->claim($zone['name'], $request->user(), $request->boolean('force'));

        return response()->json(['claim' => Zones::present($claim, $request->user())]);
    }

    /** 204 released (or nothing to release); 403 somebody else holds it; 404 unknown zone. */
    public function release(Request $request, string $name, Zones $zones): Response
    {
        $zone = $zones->find($name);
        abort_if($zone === null, 404);
        abort_unless($zones->release($zone['name'], $request->user()), 403);

        return response()->noContent();
    }

    /** The counts of the current user (a guest: of the chosen CAFCA user) on a day of the warehouse (Europe/Brussels), newest first. */
    public function myCounts(Request $request, GuestMode $guest): JsonResponse
    {
        $date = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date']
            ?? now((string) config('magazijn.cafca_writeback.timezone', 'Europe/Brussels'))->format('Y-m-d');
        $user = $request->user();

        $counts = StockCount::query()->with('product')->where('user_id', $user->getAuthIdentifier())
            ->when($guest->isGuestAccount($user), fn ($query) => $query->where('guest_cafca_user_id', $guest->selectedId() ?? 0))
            ->where('created_at', '>=', LastCounted::startOf($date))
            ->where('created_at', '<', LastCounted::startOf(Carbon::createFromFormat('!Y-m-d', $date)->addDay()->format('Y-m-d')))
            ->orderByDesc('created_at')->orderByDesc('id')->get();

        return response()->json(['data' => $counts->map(fn (StockCount $count) => [
            'product' => ['id' => $count->product->id, 'reference' => $count->product->reference, 'name' => $count->product->name, 'unit' => $count->product->unit],
            'quantity' => (float) $count->quantity,
            'counted_at' => $count->created_at->toIso8601String(),
        ])->values()->all()]);
    }
}
