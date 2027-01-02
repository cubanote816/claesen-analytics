<?php

declare(strict_types=1);

namespace Modules\FieldOps\Filament\Resources\Complexes\Support;

use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Modules\FieldOps\Models\Complex;

/**
 * CLA-936 (022 D2, S18(4)): «Open in LightAtlas» on the site pages.
 *
 * The link is `{origin}/map/sites/{id}` of the LightAtlas app. The origin is
 * `fieldops.lightatlas_url`, falling back to `fieldops.field_app_url`; with
 * neither set the action is hidden.
 */
final class LightAtlasLink
{
    public static function baseUrl(): ?string
    {
        foreach (['fieldops.lightatlas_url', 'fieldops.field_app_url'] as $key) {
            $value = config($key);
            $base = is_string($value) ? rtrim(trim($value), '/') : '';

            if ($base !== '') {
                return $base;
            }
        }

        return null;
    }

    public static function siteUrl(Complex $complex): ?string
    {
        $base = self::baseUrl();

        return $base === null ? null : $base.'/map/sites/'.$complex->getKey();
    }

    public static function action(): Action
    {
        return Action::make('openInLightAtlas')
            ->label(__('fieldops::resource.complexes.actions.open_in_lightatlas'))
            ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
            ->color('gray')
            ->url(fn (Complex $record): ?string => self::siteUrl($record), shouldOpenInNewTab: true)
            ->visible(fn (Complex $record): bool => self::siteUrl($record) !== null);
    }
}
