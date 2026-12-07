<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\User;
use Modules\Opportunities\Database\Seeders\OpportunityDigestRecipientSeeder;
use Modules\Opportunities\Models\DigestRecipient;
use Tests\TestCase;

/**
 * CLA-419 Work Unit 1 — the seeder is opt-in (never run by the root
 * db:seed), idempotent, and seeds exactly the one confirmed recipient
 * authorized for this stage. Mirrors OpportunityScoringParameterSeeder's
 * "present but not automatic" convention.
 */
class OpportunityDigestRecipientSeederTest extends TestCase
{
    use RefreshDatabase;

    private const CONFIRMED_EMAIL = 'orelvys.cuellar@claesen-verlichting.be';

    public function test_running_the_seeder_twice_with_a_matching_user_produces_one_active_confirmed_recipient(): void
    {
        $user = User::factory()->create(['email' => self::CONFIRMED_EMAIL]);

        (new OpportunityDigestRecipientSeeder)->run();
        (new OpportunityDigestRecipientSeeder)->run();

        $this->assertSame(1, DigestRecipient::count());

        $recipient = DigestRecipient::first();
        $this->assertTrue($recipient->is_active);
        $this->assertNotNull($recipient->confirmed_at);
        $this->assertSame($user->id, $recipient->confirmed_by_user_id);
    }

    public function test_seeder_links_to_an_existing_user_by_email_when_present(): void
    {
        $user = User::factory()->create(['email' => self::CONFIRMED_EMAIL]);

        (new OpportunityDigestRecipientSeeder)->run();

        $recipient = DigestRecipient::first();
        $this->assertSame($user->id, $recipient->user_id);
        $this->assertNull($recipient->delivery_email);
    }

    public function test_seeder_seeds_identified_but_inactive_when_no_matching_user_exists(): void
    {
        // No User row for the confirmed email in this environment -- there
        // is no real actor to attribute a confirmation to, so the
        // recipient is identified but left inactive/unconfirmed rather
        // than fabricating a confirmation (DigestRecipient::booted()
        // requires confirmed_by_user_id whenever confirmed_at is set).
        (new OpportunityDigestRecipientSeeder)->run();
        (new OpportunityDigestRecipientSeeder)->run();

        $this->assertSame(1, DigestRecipient::count());

        $recipient = DigestRecipient::first();
        $this->assertNull($recipient->user_id);
        $this->assertSame(self::CONFIRMED_EMAIL, $recipient->delivery_email);
        $this->assertFalse($recipient->is_active);
        $this->assertNull($recipient->confirmed_at);
    }

    public function test_root_db_seed_still_creates_zero_digest_recipients(): void
    {
        DB::beginTransaction();

        try {
            Artisan::call('db:seed', ['--force' => true]);

            $this->assertSame(0, DigestRecipient::count());
        } finally {
            DB::rollBack();
        }
    }
}
