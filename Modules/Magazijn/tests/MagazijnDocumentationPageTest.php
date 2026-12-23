<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Tests\TestCase;

/** KNX-78 S7: the guide page of the bertels panel follows the stock resource's access. */
class MagazijnDocumentationPageTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
    }

    public function test_warehouse_users_read_the_guide_in_english_and_dutch(): void
    {
        $this->signIn($this->officeUser());

        $this->withHeader('Accept-Language', 'en')->get('/bertels/documentation/magazijn')
            ->assertOk()->assertSee('Correct count')->assertDontSee('Telling corrigeren');

        $this->withHeader('Accept-Language', 'nl')->get('/bertels/documentation/magazijn')
            ->assertOk()->assertSee('Telling corrigeren')->assertSee('Wie kan het gebruiken');
    }

    // KNX-81: every super_admin gets into Magazijn, so also into its guide.
    public function test_a_claesen_super_admin_can_open_the_guide(): void
    {
        $this->signIn($this->officeUser(['organization_id' => Organization::claesenId()], ['super_admin']));

        $this->get('/bertels/documentation/magazijn')->assertOk();
    }
}
