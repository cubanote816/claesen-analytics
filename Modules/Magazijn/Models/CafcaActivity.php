<?php

namespace Modules\Magazijn\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * MAG-23 S5: the last CAFCA stock-take (`stock_history.source` 11) and the last movement of any type of one article.
 * Only StockHistorySync writes these rows; CAFCA itself is never written.
 */
class CafcaActivity extends Model
{
    protected $table = 'magazijn_cafca_activity';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['counted_at' => 'datetime', 'last_movement_at' => 'datetime', 'counted_history_id' => 'integer'];
    }

    /** The audit row of our own write-back that created the stock-take row (MAG-9): then it is the app's count, not CAFCA's. */
    public function ownWrite(): HasOne
    {
        return $this->hasOne(CafcaWrite::class, 'cafca_history_id', 'counted_history_id');
    }
}
