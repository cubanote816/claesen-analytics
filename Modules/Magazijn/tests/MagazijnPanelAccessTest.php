<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Pages\CafcaSyncPage;
use App\Filament\Bertels\Magazijn\Resources\StockResource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Tests\TestCase;

/** KNX-78 S2: the Magazijn section opens for exactly the people the API lets in. */
class MagazijnPanelAccessTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
    }

    /** @return list<string> */
    private function urls(): array
    {
        $id = $this->product('ARM-LED-400')->id;

        return ['/bertels/magazijn-stock', "/bertels/magazijn-stock/{$id}", '/bertels/magazijn-sync'];
    }

    private function assertEveryScreen(int $status): void
    {
        foreach ($this->urls() as $url) {
            $this->get($url)->assertStatus($status);
        }
    }

    public function test_an_active_bertels_user_opens_every_screen(): void
    {
        $this->signIn($this->officeUser());

        $this->assertTrue(StockResource::canAccess());
        $this->assertTrue(CafcaSyncPage::canAccess());
        $this->assertEveryScreen(200);
    }

    public function test_a_super_admin_without_organization_opens_every_screen(): void
    {
        $this->signIn($this->officeUser(['organization_id' => null], ['super_admin']));

        $this->assertTrue(StockResource::canAccess());
        $this->assertEveryScreen(200);
    }

    // KNX-81: "un super_admin debe entrar" — whatever their organization.
    public function test_a_claesen_super_admin_gets_in(): void
    {
        $this->signIn($this->officeUser(['organization_id' => Organization::claesenId()], ['super_admin']));

        $this->assertTrue(StockResource::canAccess());
        $this->assertTrue(StockResource::canViewAny());
        $this->assertTrue(CafcaSyncPage::canAccess());
        $this->assertEveryScreen(200);
    }

    public function test_a_claesen_admin_who_is_not_super_admin_does_not_get_in(): void
    {
        $this->signIn($this->officeUser(['organization_id' => Organization::claesenId()], ['admin']));

        $this->assertFalse(StockResource::canAccess());
        $this->assertFalse(CafcaSyncPage::canAccess());
    }

    public function test_a_user_without_organization_and_without_super_admin_does_not_get_in(): void
    {
        $this->signIn($this->officeUser(['organization_id' => null], ['admin']));

        $this->assertFalse(StockResource::canAccess());
        $this->assertEveryScreen(403);
    }

    public function test_an_inactive_bertels_user_does_not_get_in(): void
    {
        $this->signIn($this->officeUser(['is_active' => false]));

        $this->assertFalse(StockResource::canAccess());
        $this->assertFalse(CafcaSyncPage::canAccess());
    }

    public function test_a_guest_is_sent_to_the_login(): void
    {
        foreach ($this->urls() as $url) {
            $this->get($url)->assertRedirect();
        }
        $this->assertFalse(StockResource::canAccess());
    }
}
