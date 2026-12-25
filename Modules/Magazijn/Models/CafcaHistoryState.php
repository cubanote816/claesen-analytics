<?php

namespace Modules\Magazijn\Models;

use Illuminate\Database\Eloquent\Model;

/** MAG-23 S5: the cursor of the incremental stock_history read (one row). */
class CafcaHistoryState extends Model
{
    public $timestamps = false;

    protected $table = 'magazijn_cafca_history_state';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_id' => 'integer', 'max_id' => 'integer', 'rows_read' => 'integer', 'updated_at' => 'datetime'];
    }

    public static function current(): self
    {
        return self::query()->firstOrCreate([], ['last_id' => 0, 'rows_read' => 0]);
    }
}
