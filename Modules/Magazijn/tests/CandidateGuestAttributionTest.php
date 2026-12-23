<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages\ListCandidates;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages\ViewCandidate;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\RelationManagers\CandidateCountsRelationManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\CandidateCount;
use Modules\Magazijn\Services\GuestMode;
use Tests\TestCase;

/** MAG-12 S7 for MAG-11: guest actions on candidates store the chosen CAFCA user, IP and user agent; the panel says "Gast van X". */
class CandidateGuestAttributionTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;
    use WritesToFakeCafca;

    private const BASE = '/api/v1/magazijn';

    private const COLUMNS = ['guest_cafca_user_id', 'guest_cafca_login', 'guest_ip', 'guest_user_agent'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        $this->mirrorCafcaUsers();
        config(['magazijn.guest.enabled' => true]);
    }

    private function asGuest(): static
    {
        $this->withHeaders(['Origin' => 'http://localhost'])->postJson(self::BASE.'/guest/login', ['cafca_user_id' => 6])->assertOk();

        return $this->withHeaders(['User-Agent' => 'MagazijnApp/1.0', 'Origin' => 'http://localhost'])->withServerVariables(['REMOTE_ADDR' => '10.0.0.7']);
    }

    private function report(array $data = [])
    {
        return $this->postJson(self::BASE.'/candidates', $data + ['description' => 'Spot buiten 20W zwart', 'quantity' => '4', 'client_uuid' => (string) Str::uuid()]);
    }

    public function test_a_guest_report_and_count_carry_the_attribution(): void
    {
        $client = $this->asGuest();
        $id = $client->report()->assertCreated()->json('id');
        $client->postJson(self::BASE."/candidates/{$id}/counts", ['quantity' => '9', 'client_uuid' => (string) Str::uuid()])->assertSuccessful();

        $expected = ['guest_cafca_user_id' => 6, 'guest_cafca_login' => 'JP', 'guest_ip' => '10.0.0.7', 'guest_user_agent' => 'MagazijnApp/1.0'];
        $this->assertEquals($expected, Candidate::sole()->only(self::COLUMNS));
        $this->assertCount(2, CandidateCount::all());
        foreach (CandidateCount::all() as $count) {
            $this->assertEquals($expected, $count->only(self::COLUMNS));
        }
    }

    public function test_a_normal_users_candidate_rows_stay_without_attribution(): void
    {
        $this->actingAs($this->officeUser())->postJson(self::BASE.'/candidates', ['description' => 'X', 'quantity' => '2', 'client_uuid' => (string) Str::uuid()])->assertCreated();

        $rows = [Candidate::sole(), CandidateCount::sole()];
        foreach ($rows as $row) {
            foreach (self::COLUMNS as $column) {
                $this->assertNull($row->{$column});
            }
        }
    }

    public function test_the_panel_shows_gast_van_for_guest_records_and_the_name_for_others(): void
    {
        $this->asGuest()->report()->assertCreated();
        $normal = Candidate::create(['description' => 'Normaal', 'status' => 'pending', 'reported_by' => $this->officeUser(['name' => 'Jan Peeters'])->id, 'source' => 'app']);
        $guest = Candidate::where('description', 'Spot buiten 20W zwart')->firstOrFail();
        $this->signIn($this->officeUser());
        $label = app(GuestMode::class)->label($guest);
        $this->assertStringContainsString('Jan Peeters (JP)', $label);

        Livewire::test(ListCandidates::class)
            ->assertTableColumnFormattedStateSet('reporter.name', $label, $guest)
            ->assertTableColumnFormattedStateSet('reporter.name', 'Jan Peeters', $normal);
        Livewire::test(ViewCandidate::class, ['record' => $guest->id])->assertSee($label);
        Livewire::test(CandidateCountsRelationManager::class, ['ownerRecord' => $guest, 'pageClass' => ViewCandidate::class])
            ->assertTableColumnFormattedStateSet('user.name', $label, $guest->counts()->first());
    }

    public function test_the_api_keeps_the_guest_account_name_for_reported_by_and_counted_by(): void
    {
        $this->asGuest()->report()->assertCreated();

        $this->getJson(self::BASE.'/candidates')->assertOk()
            ->assertJsonPath('data.0.reported_by', 'Gast')
            ->assertJsonPath('data.0.latest_count.counted_by', 'Gast');
    }
}
