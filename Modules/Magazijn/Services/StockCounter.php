<?php

namespace Modules\Magazijn\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Modules\Magazijn\Exceptions\StockChangedException;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Models\StockLevel;

/** Único punto por el que cambia el stock. */
class StockCounter
{
    /**
     * @param  int  $expectedVersion  versión que vio el usuario (0 = nunca contado)
     * @param  string  $clientUuid  evita duplicar el conteo si el móvil reintenta
     */
    public function record(Product $product, Authenticatable $user, string $quantity, int $expectedVersion, string $clientUuid): StockCount
    {
        $count = DB::transaction(function () use ($product, $user, $quantity, $expectedVersion, $clientUuid) {
            // Bloquear el producto serializa también el primer conteo, cuando aún no hay fila de stock
            Product::whereKey($product->id)->lockForUpdate()->firstOrFail();

            $repeated = StockCount::where('client_uuid', $clientUuid)->first();
            if ($repeated) {
                abort_if($repeated->product_id !== $product->id || $repeated->user_id !== $user->getAuthIdentifier(), 409);

                return $repeated;
            }

            $level = StockLevel::firstWhere('product_id', $product->id);
            $currentVersion = $level->version ?? 0;
            if ($currentVersion !== $expectedVersion) {
                throw new StockChangedException($product);
            }

            $count = StockCount::create([
                'product_id' => $product->id,
                'user_id' => $user->getAuthIdentifier(),
                'client_uuid' => $clientUuid,
                'previous_quantity' => $level?->quantity,
                'quantity' => $quantity,
            ] + app(GuestMode::class)->attribution($user));

            StockLevel::updateOrCreate(['product_id' => $product->id], [
                'quantity' => $quantity,
                'version' => $currentVersion + 1,
                'counted_by' => $user->getAuthIdentifier(),
                'counted_at' => $count->created_at,
            ]);

            return $count;
        }, attempts: 3);

        // MAG-24 S3: MAG-26: a count of a person present in the zone refreshes their presence. The count is already saved: a failure here only reports.
        rescue(fn () => app(Zones::class)->touch($product, $user));

        return $count;
    }
}
