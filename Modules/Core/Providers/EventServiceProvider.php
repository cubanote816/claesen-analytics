<?php

namespace Modules\Core\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        \SocialiteProviders\Manager\SocialiteWasCalled::class => [
            \SocialiteProviders\Azure\AzureExtendSocialite::class.'@handle',
        ],
        // CLA-888: a panel password login is recorded in the login analytics (backoffice).
        \Illuminate\Auth\Events\Attempting::class => [
            \Modules\Core\Listeners\RecordPanelPasswordLogin::class.'@attempting',
        ],
        \Illuminate\Auth\Events\Login::class => [
            \Modules\Core\Listeners\ClearAuthenticatedViaMarker::class,
            \Modules\Core\Listeners\RecordPanelPasswordLogin::class.'@handle',
        ],
        \Illuminate\Auth\Events\Logout::class => [
            \Modules\Core\Listeners\ClearAuthenticatedViaMarker::class,
        ],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = true;

    /**
     * Configure the proper event listeners for email verification.
     */
    protected function configureEmailVerification(): void {}
}
