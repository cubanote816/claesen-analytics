<?php

namespace Modules\Magazijn\Tests;

use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Services\ProductMirror;
use Spatie\Permission\Models\Role;

/** KNX-78: a Bertels panel session for the office screens (MFA secret set so real requests pass). */
trait SignsInToBertels
{
    protected Organization $bertels;

    protected function bootMagazijnPanel(): void
    {
        $this->withoutVite();
        FakeCafca::use();
        $this->bertels = BertelsAccess::organization();
        app(ProductMirror::class)->sync();
    }

    protected function officeUser(array $attributes = [], array $roles = []): User
    {
        $user = User::factory()->create($attributes + [
            'organization_id' => $this->bertels->id,
            'is_active' => true,
            'password_set_at' => now(),
        ]);
        foreach ($roles as $role) {
            $user->assignRole(Role::findOrCreate($role, 'web'));
        }
        $user->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
        $user->save();

        return $user->fresh();
    }

    protected function signIn(User $user): User
    {
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('bertels'));

        return $user;
    }

    protected function product(string $reference): Product
    {
        return Product::where('reference', $reference)->firstOrFail();
    }
}
