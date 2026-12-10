<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Website\Pages;

use App\Filament\Clusters\Website\Actions\PublishSiteNowAction;
use App\Filament\Clusters\Website\Pages\Concerns\BuildsContentPage;
use App\Filament\Clusters\Website\WebsiteCluster;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Modules\Core\Models\Site;
use Modules\Website\Models\LegalDocument;

/**
 * CLA-798 T7c / S5: editor of the privacy statement copy (see HomeContentPage). The version and
 * the effective date stay in the site's `privacy` LegalDocument and are edited from a separate
 * header action, so saving one never touches the other.
 */
class PrivacyContentPage extends Page implements HasForms
{
    use BuildsContentPage;

    protected static ?string $cluster = WebsiteCluster::class;

    protected string $view = 'website::filament.pages.site-settings';

    protected static ?string $slug = 'content-privacy';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    public static function contentPage(): string
    {
        return 'privacy';
    }

    protected function getHeaderActions(): array
    {
        return [PublishSiteNowAction::make(), $this->versionAction()];
    }

    private function document(): ?LegalDocument
    {
        return LegalDocument::query()->where('site_id', Site::forPanelOrFail()->id)->where('doc_id', 'privacy')->first();
    }

    /**
     * Without a row (the Claesen site has none until now) the first save creates it with an empty
     * title and body: the columns are not null, and the text is CMS content, so the row only
     * carries the version and the date. Nothing is created before someone saves them.
     */
    private function versionAction(): Action
    {
        return Action::make('legal_version')
            ->label(__('website.content.privacy.version_action'))
            ->icon('heroicon-o-document-check')
            ->color('gray')
            ->modalDescription(fn (): string => __($this->document() === null ? 'website.content.privacy.helper_missing' : 'website.content.privacy.helper'))
            ->schema([
                TextInput::make('version')->label(__('website.content.privacy.version'))->required()->maxLength(50),
                DatePicker::make('effective_date')->label(__('website.content.privacy.effective_date'))->required()->native(false),
            ])
            ->fillForm(fn (): array => [
                'version' => $this->document()?->version,
                'effective_date' => $this->document()?->effective_date?->toDateString(),
            ])
            ->action(function (array $data): void {
                $document = $this->document();

                if ($document === null) {
                    LegalDocument::query()->create([
                        'site_id' => Site::forPanelOrFail()->id, 'doc_id' => 'privacy', 'title' => [], 'body' => [],
                        'version' => $data['version'], 'effective_date' => $data['effective_date'],
                    ]);
                } else {
                    $document->fill(['version' => $data['version'], 'effective_date' => $data['effective_date']])->save();
                }

                Notification::make()->title(__('website.content.privacy.saved'))->success()->send();
            });
    }
}
