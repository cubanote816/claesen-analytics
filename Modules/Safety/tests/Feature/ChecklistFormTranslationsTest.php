<?php

namespace Modules\Safety\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Safety\Filament\Resources\ChecklistResource\Pages\CreateChecklist;
use Modules\Safety\Filament\Resources\ChecklistResource\Pages\ListChecklists;
use Modules\Safety\Models\Checklist;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-721: the checklist form and list had their labels typed in Dutch, so an English reader saw
 * Dutch and the user guide could not point at them. They now come from safety::checklists.*,
 * with the Dutch text unchanged.
 */
class ChecklistFormTranslationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // An active checklist notifies project managers and super admins (ChecklistObserver).
        foreach (['admin', 'project_manager', 'super_admin'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $user = User::factory()->create(['organization_id' => Organization::claesenId(), 'is_active' => true]);
        $user->assignRole('admin');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_the_form_speaks_english_to_an_english_reader(): void
    {
        app()->setLocale('en');

        Livewire::test(CreateChecklist::class)
            ->assertSee('Add question')
            ->assertSee('Allowed answers')
            ->assertSee('Site inspection (VCA)')
            ->assertDontSee('Nieuwe Vraag Toevoegen')
            ->assertDontSee('Toegestane Antwoorden');
    }

    public function test_the_dutch_form_keeps_its_text(): void
    {
        app()->setLocale('nl');

        Livewire::test(CreateChecklist::class)
            ->assertSee('Nieuwe Vraag Toevoegen')
            ->assertSee('Toegestane Antwoorden');
    }

    public function test_the_list_columns_follow_the_locale(): void
    {
        Checklist::query()->create(['name' => 'VCA basis', 'type' => 'inspection', 'is_active' => true]);
        app()->setLocale('en');

        Livewire::test(ListChecklists::class)
            ->assertSee('Number of questions')
            ->assertDontSee('Aantal Vragen');
    }

    /** Independent verification: the Dutch list header must stay "Type / Groep". */
    public function test_the_dutch_list_keeps_its_headers(): void
    {
        Checklist::query()->create(['name' => 'VCA basis', 'type' => 'inspection', 'is_active' => true]);
        app()->setLocale('nl');

        Livewire::test(ListChecklists::class)
            ->assertSee('Type / Groep')
            ->assertSee('Aantal Vragen');
    }

    public function test_the_two_pdf_actions_have_different_english_labels(): void
    {
        $this->assertNotSame(
            trans('safety::inspections.actions.download_pdf', [], 'en'),
            trans('safety::inspections.actions.regenerate_pdf', [], 'en'),
        );
    }
}
