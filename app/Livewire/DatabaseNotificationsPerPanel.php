<?php

namespace App\Livewire;

use Filament\Facades\Filament;
use Filament\Livewire\DatabaseNotifications;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * CLA-761: one bell per panel, each listing only the notifications that belong to it.
 *
 * A notification belongs to a panel when it carries `viewData.panel` (set via
 * `Notification::viewData(['panel' => ...])`, persisted in the notification's data). Rows without
 * that marker — every legacy row and every other notification type (AI alerts, mailing, …) — belong
 * to the `admin` panel, so the admin bell shows exactly what it showed before. The unread badge,
 * mark-as-read, clear and delete all go through getNotificationsQuery(), so they share the filter.
 */
class DatabaseNotificationsPerPanel extends DatabaseNotifications
{
    public const LEGACY_PANEL = 'admin';

    public function getNotificationsQuery(): Builder|Relation
    {
        $panelId = Filament::getCurrentOrDefaultPanel()?->getId() ?? self::LEGACY_PANEL;

        $query = parent::getNotificationsQuery();

        return $query->where(function ($query) use ($panelId): void {
            $query->where('data->viewData->panel', $panelId);

            if ($panelId === self::LEGACY_PANEL) {
                $query->orWhereNull('data->viewData->panel');
            }
        });
    }
}
