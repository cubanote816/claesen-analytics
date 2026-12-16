<?php

namespace Modules\FieldOps\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Models\User;
use Modules\FieldOps\Database\Factories\StructureFactory;
use Modules\FieldOps\Services\StructureCodeService;
use Modules\FieldOps\Services\StructureHeightSync;
use Modules\FieldOps\Traits\HasFieldOpsMedia;
use Modules\Intelligence\Traits\HasAiTranslations;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

class Structure extends Model implements HasMedia
{
    use HasAiTranslations, HasFactory, HasFieldOpsMedia, HasTranslations, InteractsWithMedia, SoftDeletes {
        HasFieldOpsMedia::registerMediaCollections insteadof InteractsWithMedia;
        HasFieldOpsMedia::registerMediaConversions insteadof InteractsWithMedia;
    }

    protected $table = 'fo_structures';

    public array $translatable = ['info'];

    public function getAiTranslatableAttributes(): array
    {
        return ['info'];
    }

    protected $fillable = [
        'created_by_user_id',
        'structure_type_id',
        'complex_id',
        'height',
        'height_cm',
        'lat',
        'lng',
        'info',
        'access_type_id',
        'access_active',
        'safety_type_id',
        'safety_certified',
        'cafca_material_id',
        'ai_translation_status',
    ];

    protected $casts = [
        'complex_id' => 'integer',
        'lat' => 'float',
        'lng' => 'float',
        'height' => 'integer',
        'height_cm' => 'integer',
        'access_active' => 'boolean',
        'safety_certified' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Structure $structure): void {
            if ($structure->complex_id !== null && $structure->code === null) {
                $structure->code = app(StructureCodeService::class)->nextCodeForComplex((int) $structure->complex_id);
            }
        });

        static::saving(function (Structure $structure): void {
            $heightCmDirty = $structure->isDirty('height_cm');
            $heightDirty = $structure->isDirty('height');

            if ($heightCmDirty && $heightDirty) {
                if ($structure->height_cm !== null) {
                    $synced = StructureHeightSync::fromHeightCm((int) $structure->height_cm);
                    $structure->height = $synced['height'];
                    $structure->height_cm = $synced['height_cm'];
                } elseif ($structure->height !== null) {
                    // Already normalized by StructureHeightSync::applyToPayload() for an
                    // out-of-range legacy height (e.g. 0 or 100 → height preserved, height_cm null).
                    $synced = StructureHeightSync::fromLegacyHeight((int) $structure->height);
                    $structure->height = $synced['height'];
                    $structure->height_cm = $synced['height_cm'];
                }
            } elseif ($heightCmDirty) {
                $synced = StructureHeightSync::fromHeightCm(
                    $structure->height_cm === null ? null : (int) $structure->height_cm,
                );
                $structure->height = $synced['height'];
                $structure->height_cm = $synced['height_cm'];
            } elseif ($heightDirty) {
                $synced = StructureHeightSync::fromLegacyHeight(
                    $structure->height === null ? null : (int) $structure->height,
                );
                $structure->height = $synced['height'];
                $structure->height_cm = $synced['height_cm'];
            }
        });
    }

    protected static function newFactory(): StructureFactory
    {
        return StructureFactory::new();
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function structureType()
    {
        return $this->belongsTo(StructureType::class);
    }

    public function complex(): BelongsTo
    {
        return $this->belongsTo(Complex::class);
    }

    public function accessType()
    {
        return $this->belongsTo(AccessType::class);
    }

    public function safetyType()
    {
        return $this->belongsTo(SafetyType::class);
    }

    public function terrains()
    {
        return $this->belongsToMany(Terrain::class, 'fo_structure_terrain');
    }

    public function terrainComplexId(): ?int
    {
        if ($this->complex_id !== null) {
            return (int) $this->complex_id;
        }

        $complexId = $this->terrains()->value('complex_id');

        return $complexId === null ? null : (int) $complexId;
    }

    // Structure<->Terrain is a real M:N in the data, not just the schema (confirmed:
    // structures with 2+ terrains exist in production data) — there is no single
    // "correct" parent terrain. $viaTerrainId lets a caller that knows which terrain
    // the user actually navigated through (breadcrumbs) prefer that one; otherwise
    // falls back to the lowest-id terrain, a deterministic (not "correct") default.
    public function resolveTerrain(?int $viaTerrainId = null): ?Terrain
    {
        if ($viaTerrainId) {
            $terrain = $this->terrains()->find($viaTerrainId);

            if ($terrain) {
                return $terrain;
            }
        }

        return $this->terrains()->orderBy('fo_terrains.id')->first();
    }

    public function luminaireFrames()
    {
        return $this->belongsToMany(LuminaireFrame::class, 'fo_luminaire_frame_structure');
    }

    // Physical cap: a structure (pole/mast) never has more than 2 luminaire frame
    // mount points. Single source of truth — API validation, the Filament form,
    // and the Structure's own relation manager all defer to this.
    public const MAX_LUMINAIRE_FRAMES = 2;

    public function hasLuminaireFrameCapacity(?int $excludingFrameId = null): bool
    {
        return $this->luminaireFrames()
            ->when($excludingFrameId, fn ($query) => $query->whereKeyNot($excludingFrameId))
            ->count() < self::MAX_LUMINAIRE_FRAMES;
    }

    public function electricalBoards()
    {
        return $this->belongsToMany(ElectricalBoard::class, 'fo_electrical_board_structure');
    }
}
