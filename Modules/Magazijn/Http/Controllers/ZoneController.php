<?php

namespace Modules\Magazijn\Http\Controllers;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Services\GuestMode;
use Modules\Magazijn\Services\LastCounted;
use Modules\Magazijn\Services\Zones;

/** MAG-24 S4 / MAG-26 S4: zones with their progress and who is present («X werkt hier»), and «Mijn tellingen». */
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
            'present' => array_map(fn ($presence) => Zones::present($presence, $user), $zone['present']),
            'last_counted' => $zone['last_counted'] === null ? null : ['at' => $zone['last_counted']['at']->toIso8601String(), 'by' => $zone['last_counted']['by']],
        ], $zones->progress($since))]);
    }

    /** 200 `{present: [...]}`: I am marked present (or refreshed); nothing is ever refused. 404 unknown (or inactive) zone. */
    public function enter(Request $request, string $name, Zones $zones): JsonResponse
    {
        $zone = $zones->find($name);
        abort_if($zone === null, 404);

        $zones->enter($zone['name'], $request->user());

        return response()->json(['present' => $this->presentBody($zones, $zone['name'], $request->user())]);
    }

    /** 204 my presence is removed (only mine; nothing to remove is fine); 404 unknown zone. */
    public function leave(Request $request, string $name, Zones $zones): Response
    {
        $zone = $zones->find($name);
        abort_if($zone === null, 404);

        $zones->leave($zone['name'], $request->user());

        return response()->noContent();
    }

    /** DEPRECATED (MAG-24 claim, alias of `enter`): 200 `{claim: <my presence>}`, never 409; `force` is accepted and ignored. */
    public function claim(Request $request, string $name, Zones $zones): JsonResponse
    {
        $request->validate(['force' => ['sometimes', 'boolean']]);
        $zone = $zones->find($name);
        abort_if($zone === null, 404);

        $presence = $zones->enter($zone['name'], $request->user());

        return response()->json(['claim' => Zones::present($presence, $request->user())]);
    }

    /** DEPRECATED (MAG-24 claim release, alias of `leave`): 204, never 403. */
    public function release(Request $request, string $name, Zones $zones): Response
    {
        return $this->leave($request, $name, $zones);
    }

    /** @return list<array{by: ?string, since: string, last_active: string, mine: bool}> */
    private function presentBody(Zones $zones, string $zone, Authenticatable $viewer): array
    {
        return $zones->presentIn($zone)->map(fn ($presence) => Zones::present($presence, $viewer))->values()->all();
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
