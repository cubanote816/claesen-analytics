<?php

declare(strict_types=1);

namespace Modules\Intelligence\Filament\Widgets;

use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Reactive;
use Modules\Intelligence\Filament\Pages\AiUsageCostsPage;
use Modules\Intelligence\Services\AiBalanceService;
use Modules\Intelligence\Services\AiUsageReportService;

/**
 * CLA-741: EUR per day for the last 30 days, one line per provider. Embedded in AiUsageCostsPage and
 * fed by the same AiUsageReportService::dailySpend() as the table under it. super_admin only:
 * canView() is the page's rule, so the widget never shows on a dashboard (and a stale component is
 * refused on every request by boot()).
 */
class AiDailySpendChartWidget extends ChartWidget
{
    /** Same palette as the panel (DESIGN.md): cyan, lime, amber. */
    private const COLORS = ['gemini' => '#00aeef', 'anthropic' => '#a5d610', 'openai' => '#fcd34d'];

    /** Embedded explicitly by AiUsageCostsPage; never auto-registered on the dashboard. */
    protected static bool $isDiscovered = false;

    /** A lazy placeholder update can skip hydrate; always render and authorize in-request. */
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '280px';

    protected ?string $pollingInterval = null;

    #[Reactive]
    public ?string $organizationId = null;

    public static function canView(): bool
    {
        return AiUsageCostsPage::canAccess();
    }

    public function boot(): void
    {
        abort_unless(static::canView(), 403);
    }

    public function getHeading(): string
    {
        return __('intelligence::ai_usage.sections.chart');
    }

    protected function getType(): string
    {
        return 'line';
    }

    /** @return array{labels: list<string>, datasets: list<array<string, mixed>>} oldest day first */
    public function chartData(): array
    {
        abort_unless(static::canView(), 403); // every path to the aggregates (getData, updates, direct calls)

        $organization = is_string($this->organizationId) && ctype_digit($this->organizationId) ? (int) $this->organizationId : null;
        $days = array_reverse(app(AiUsageReportService::class)->dailySpend(Carbon::now(), $organization));
        $datasets = [];

        foreach (AiBalanceService::PROVIDERS as $provider) {
            $datasets[] = [
                'provider' => $provider,
                'label' => __('intelligence::ai_usage.providers.'.$provider),
                'data' => array_map(fn (array $day): ?float => $day['providers'][$provider] === null ? null : (float) $day['providers'][$provider], $days),
                'borderColor' => self::COLORS[$provider],
                'backgroundColor' => self::COLORS[$provider],
            ];
        }

        return ['labels' => array_column($days, 'date'), 'datasets' => $datasets];
    }

    protected function getData(): array
    {
        return $this->chartData();
    }
}
