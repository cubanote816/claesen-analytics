<?php

declare(strict_types=1);

namespace Modules\Safety\Tests\Feature;

use Database\Factories\UserFactory;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Cafca\Models\Employee;
use Modules\Core\Models\User;
use Modules\Safety\Models\Checklist;
use Modules\Safety\Models\Question;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-743: after the Safety app submits an inspection the super admins must get a notification in
 * the admin panel. The controller called Filament's Notification::send($admins), which takes no
 * recipients and only flashes the notification into the current (API) session, so nobody got it.
 *
 * Filament's database notification is queued (ShouldQueue), so the test fakes notifications and
 * asserts what was sent; a queue worker stores it in production.
 */
class InspectionSubmittedNoticeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Notification::fake();
        Storage::fake(config('safety.disk'));
        // Sanctum needs an Origin header to bootstrap the session middleware for stateful requests.
        $this->withHeader('Origin', 'http://localhost');
    }

    /** @return array{0: User, 1: string} */
    private function projectManager(): array
    {
        $user = UserFactory::new()->create();
        $user->assignRole(Role::firstOrCreate(['name' => 'project_manager', 'guard_name' => 'web']));
        Employee::create(['id' => (string) $user->id, 'name' => $user->name, 'fl_active' => true]);

        return [$user, $user->createToken('test', ['role:safety-access'])->plainTextToken];
    }

    private function submit(string $token, int $workerId, string $type = 'inspection'): void
    {
        // Inactive on purpose: activating a checklist notifies super admins too (ChecklistObserver).
        $checklist = Checklist::factory()->create(['is_active' => false]);
        $question = Question::factory()->create(['checklist_id' => $checklist->id]);

        $payload = [
            'checklist_id' => $checklist->id,
            'type' => $type,
            'project_id' => 'P-TEST-001',
            'answers' => [['question_id' => $question->id, 'value' => 'YES', 'remark' => null]],
        ];
        $payload += $type === 'incident' ? ['involved_worker_id' => $workerId] : ['present_workers' => [$workerId]];

        $this->withToken($token)->postJson('/api/v1/safety/inspections', $payload)->assertCreated();
    }

    public function test_super_admins_are_notified_of_a_new_inspection(): void
    {
        $admin = UserFactory::new()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));
        [$manager, $token] = $this->projectManager();

        $this->submit($token, $manager->id);

        Notification::assertSentTo(
            $admin,
            DatabaseNotification::class,
            fn (DatabaseNotification $notification): bool => ($notification->data['title'] ?? null) === 'Nieuwe werkplekinspectie',
        );
        Notification::assertNotSentTo($manager, DatabaseNotification::class);
    }

    public function test_every_super_admin_is_notified(): void
    {
        $role = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $admins = UserFactory::new()->count(2)->create()->each(fn ($user) => $user->assignRole($role));
        [$manager, $token] = $this->projectManager();

        $this->submit($token, $manager->id);

        foreach ($admins as $admin) {
            Notification::assertSentToTimes($admin, DatabaseNotification::class, 1);
        }
    }
}
