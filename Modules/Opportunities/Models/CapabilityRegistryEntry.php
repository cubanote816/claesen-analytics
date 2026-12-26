<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Opportunities\Database\Factories\CapabilityRegistryEntryFactory;
use Modules\Opportunities\Enums\CapabilityStatus;
use Modules\Opportunities\Enums\CapabilityVerificationStatus;

class CapabilityRegistryEntry extends Model
{
    use HasFactory;

    protected $table = 'opportunities_capability_registry_entries';

    protected $fillable = [
        'key',
        'name',
        'description',
        'status',
        'verification_status',
        'evidence_ref',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => CapabilityStatus::class,
            'verification_status' => CapabilityVerificationStatus::class,
            'archived_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): CapabilityRegistryEntryFactory
    {
        return CapabilityRegistryEntryFactory::new();
    }
}
