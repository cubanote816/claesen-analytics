<?php

declare(strict_types=1);

namespace Modules\Opportunities\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Models\User;
use Modules\Opportunities\Models\DigestRecipient;

/**
 * CLA-419 (OPP-008) — seeds the one confirmed digest recipient authorized
 * for this stage. Bert Bertels/Bert Kenis are future reviewers, not
 * current recipients (per the ticket's own latest confirmation) -- never
 * seeded here.
 *
 * Prefers linking by user_id (never encrypted) when a matching User row
 * exists; falls back to delivery_email otherwise. delivery_email is
 * encrypted at rest, so a raw SQL WHERE against it (as updateOrCreate
 * would issue) never matches on a second run -- idempotency for that
 * branch is done by loading candidate rows and comparing the decrypted,
 * in-memory attribute instead.
 *
 * A recipient is only marked active+confirmed when a real User exists to
 * attribute the confirmation to (DigestRecipient::booted() rejects a
 * confirmed_at without a confirmed_by_user_id -- confirmation always needs
 * a real actor, never a fabricated one). Without a matching User, the
 * recipient is seeded identified-but-inactive, safe-by-default like every
 * other DigestRecipient row until a real administrator confirms it.
 *
 * Not registered anywhere automatic (no boot, no migration, no root
 * DatabaseSeeder). Invoke explicitly: php artisan db:seed --class=...
 */
class OpportunityDigestRecipientSeeder extends Seeder
{
    private const CONFIRMED_EMAIL = 'orelvys.cuellar@claesen-verlichting.be';

    public function run(): void
    {
        $user = User::where('email', self::CONFIRMED_EMAIL)->first();

        if ($user !== null) {
            DigestRecipient::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'display_name' => $user->name,
                    'delivery_email' => null,
                    'is_active' => true,
                    'confirmed_at' => now(),
                    'confirmed_by_user_id' => $user->id,
                ],
            );

            return;
        }

        $attributes = [
            'display_name' => null,
            'delivery_email' => self::CONFIRMED_EMAIL,
            'is_active' => false,
            'confirmed_at' => null,
            'confirmed_by_user_id' => null,
        ];

        $existing = DigestRecipient::whereNull('user_id')
            ->get()
            ->first(fn (DigestRecipient $candidate): bool => $candidate->delivery_email === self::CONFIRMED_EMAIL);

        if ($existing !== null) {
            $existing->fill($attributes)->save();

            return;
        }

        DigestRecipient::create($attributes);
    }
}
