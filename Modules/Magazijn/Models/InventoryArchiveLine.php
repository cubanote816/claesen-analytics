<?php

namespace Modules\Magazijn\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** KNX-82: one row of an archived Inventaris.xlsx sheet. Written only by magazijn:import-inventaris. */
class InventoryArchiveLine extends Model
{
    public $timestamps = false;

    protected $table = 'magazijn_inventory_archive_lines';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'sheet_row' => 'integer',
            'unit_price' => 'decimal:4',
            'quantity' => 'decimal:3',
            'total' => 'decimal:4',
            'imported_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function importer(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'imported_by');
    }
}
