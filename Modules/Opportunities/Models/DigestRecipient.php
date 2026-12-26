<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;
use Modules\Core\Models\User;
use Modules\Opportunities\Database\Factories\DigestRecipientFactory;

class DigestRecipient extends Model
{
    use HasFactory;

    protected $table = 'opportunities_digest_recipients';

    protected $fillable = [
        'user_id',
        'display_name',
        'delivery_email',
        'is_active',
        'confirmed_at',
        'confirmed_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'display_name' => 'encrypted',
            'delivery_email' => 'encrypted',
            'is_active' => 'boolean',
            'confirmed_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): DigestRecipientFactory
    {
        return DigestRecipientFactory::new();
    }

    protected static function booted(): void
    {
        static::saving(function (self $recipient): void {
            $hasConfirmedAt = $recipient->confirmed_at !== null;
            $hasConfirmedBy = $recipient->confirmed_by_user_id !== null;

            if ($hasConfirmedAt !== $hasConfirmedBy) {
                throw new InvalidArgumentException(
                    'DigestRecipient confirmed_at and confirmed_by_user_id must both be null or both be present.'
                );
            }

            if ($recipient->is_active && (! $hasConfirmedAt || ($recipient->user_id === null && $recipient->delivery_email === null))) {
                throw new InvalidArgumentException(
                    'An active DigestRecipient must be confirmed and identifiable by user_id or delivery_email.'
                );
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_user_id');
    }
}
