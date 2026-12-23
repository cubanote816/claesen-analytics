<?php

namespace Modules\Magazijn\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** MAG-11: history of the counts of a candidate; like StockCount, never edited. */
class CandidateCount extends Model
{
    protected $table = 'magazijn_candidate_counts';

    public const UPDATED_AT = null;

    protected $fillable = ['candidate_id', 'user_id', 'client_uuid', 'quantity', 'note', 'moved_stock_count_id', 'guest_cafca_user_id', 'guest_cafca_login', 'guest_ip', 'guest_user_agent'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3'];
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'));
    }
}
