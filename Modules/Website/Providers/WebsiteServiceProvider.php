<?php

namespace Modules\Website\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Website\Console\MigrateProjectMediaToPrivateDiskCommand;
use Modules\Website\Console\RegenerateProjectMediaCommand;
use Modules\Website\Console\Commands\ApplyRetentionPolicyCommand;
use Modules\Website\Console\Commands\CheckIntakeAbuseAlertsCommand;
use Modules\Website\Console\Commands\ProcessConsultationRemindersCommand;
use Modules\Website\Console\Commands\RetryFailedConsultationEmailsCommand;
use Modules\Website\Console\Commands\SetMediaFocalPointCommand;
use Modules\Website\Console\Commands\ConfirmMediaUsageRightsCommand;
use Modules\Website\Console\Commands\ImportContentCommand;
use Modules\Website\Contracts\ProjectRepositoryInterface;
use Modules\Website\Repositories\EloquentProjectRepository;
use Modules\Website\Contracts\MessageRepositoryInterface;
use Modules\Website\Repositories\EloquentMessageRepository;

class WebsiteServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        // CLA-532: cache-safe home for website.consultation_notification_email.
        $this->mergeConfigFrom(__DIR__ . '/../config/config.php', 'website');

        $this->app->bind(ProjectRepositoryInterface::class, EloquentProjectRepository::class);
        $this->app->bind(MessageRepositoryInterface::class, EloquentMessageRepository::class);
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->loadRoutesFrom(__DIR__ . '/../Routes/api.php');
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'website');
        // CLA-705: strings of the visitor acknowledgement (nl/fr/en/de).
        $this->loadTranslationsFrom(__DIR__ . '/../lang', 'website');

        \Modules\Website\Models\ConsultationRequest::observe(\Modules\Website\Observers\ConsultationRequestObserver::class);
        \Modules\Website\Models\Project::observe(\Modules\Website\Observers\ProjectObserver::class);
        \Modules\Website\Models\SiteSetting::observe(\Modules\Website\Observers\SiteSettingObserver::class);
        \Modules\Website\Models\Announcement::observe(\Modules\Website\Observers\AnnouncementObserver::class);
        \Modules\Website\Models\LegalDocument::observe(\Modules\Website\Observers\LegalDocumentObserver::class);
        \Modules\Website\Models\ContentEntry::observe(\Modules\Website\Observers\ContentEntryObserver::class);
        \Spatie\MediaLibrary\MediaCollections\Models\Media::observe(\Modules\Website\Observers\MediaObserver::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                RegenerateProjectMediaCommand::class,
                MigrateProjectMediaToPrivateDiskCommand::class,
                SetMediaFocalPointCommand::class,
                ConfirmMediaUsageRightsCommand::class,
                ProcessConsultationRemindersCommand::class,
                RetryFailedConsultationEmailsCommand::class,
                ApplyRetentionPolicyCommand::class,
                CheckIntakeAbuseAlertsCommand::class,
                ImportContentCommand::class,
            ]);
        }
    }
}
