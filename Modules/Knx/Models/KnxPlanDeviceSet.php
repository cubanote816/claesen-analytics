<?php

declare(strict_types=1);

namespace Modules\Knx\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Modules\Knx\Models\Concerns\BelongsToKnxTenant;
use Modules\Knx\Support\KnxTenant;

/**
 * The revision of one plan page's device set (KNX-68, S5): bumped by every office or field
 * write so a stale office PUT can be refused. One row per (document, page).
 */
class KnxPlanDeviceSet extends Model
{
    use BelongsToKnxTenant;

    protected $table = 'knx_plan_device_sets';

    protected $fillable = [
        'organization_id',
        'project_id',
        'document_id',
        'page',
        'revision',
    ];

    protected function casts(): array
    {
        return [
            'page' => 'integer',
            'revision' => 'integer',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(KnxDocument::class, 'document_id');
    }

    /** What a page with no set row yet reads as. */
    public const INITIAL_REVISION = '0';

    /**
     * The page's revision as the opaque `devicesRevision` string (no row yet: INITIAL_REVISION).
     * A plain read: it takes no lock and never creates the row.
     */
    public static function revisionOf(KnxDocument $document, int $page): string
    {
        $revision = static::query()
            ->where('document_id', $document->getKey())
            ->where('page', $page)
            ->value('revision');

        return $revision === null ? self::INITIAL_REVISION : (string) $revision;
    }

    /**
     * The page's set row, locked (`FOR UPDATE`) until the surrounding transaction ends, created
     * when missing. MUST be called inside a transaction (the lock is released at its end).
     *
     * The create is race-safe: `INSERT IGNORE` on the unique (document_id, page) waits for a
     * concurrent insert to commit and then ignores itself, and the locking read that follows
     * always sees the committed row, so two first writers end up on the same row.
     */
    public static function lockFor(KnxDocument $document, int $page): self
    {
        $find = fn (): ?self => static::query()
            ->where('document_id', $document->getKey())
            ->where('page', $page)
            ->lockForUpdate()
            ->first();

        $set = $find();
        if ($set !== null) {
            return $set;
        }

        DB::table('knx_plan_device_sets')->insertOrIgnore([
            'organization_id' => $document->organization_id ?? KnxTenant::organizationId(),
            'project_id' => $document->project_id,
            'document_id' => $document->getKey(),
            'page' => $page,
            'revision' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $find() ?? throw new \LogicException('The device set row of the page could not be locked.');
    }

    /** The revision as the opaque `devicesRevision` string. */
    public function token(): string
    {
        return (string) $this->revision;
    }

    /** Moves the (already locked) row to its next revision. */
    public function bump(): self
    {
        $this->revision = (int) $this->revision + 1;
        $this->save();

        return $this;
    }

    /**
     * Every write to a page's devices (office PUT, field add/reject/restore) moves the page
     * counter through here, inside the same transaction as the write. Returns the new revision.
     */
    public static function bumpFor(KnxDocument $document, int $page): string
    {
        return DB::transaction(fn (): string => static::lockFor($document, $page)->bump()->token());
    }
}
