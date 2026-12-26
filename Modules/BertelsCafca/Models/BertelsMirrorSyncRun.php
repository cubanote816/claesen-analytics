<?php

declare(strict_types=1);

namespace Modules\BertelsCafca\Models;

use Illuminate\Database\Eloquent\Model;

class BertelsMirrorSyncRun extends Model
{
    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const SOURCE_SCHEDULED = 'scheduled';

    public const SOURCE_MANUAL = 'manual';

    protected $table = 'bertels_mirror_sync_runs';

    protected $fillable = [
        'status', 'trigger_source', 'triggered_by_user_id', 'started_at', 'finished_at', 'error_message',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];
}
