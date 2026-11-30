@php
    use Modules\Intelligence\Services\AiUsageReportService as Report;

    $eur = fn (?string $value): string => Report::formatEur($value, $locale);
    $t = fn (string $key, array $replace = []): string => __('intelligence::ai_usage.'.$key, $replace);
    $eurPrice = fn (string|float $usd): string => Report::formatEur($report->eurPerMtok((string) $usd, $now), $locale, 4);
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $t('description') }}</p>

        {{-- Organization filter: changes usage and spend only; credit and budget stay global. --}}
        <div class="flex flex-wrap items-center gap-3">
            <label for="ai-usage-organization" class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ $t('filter.label') }}</label>
            <x-filament::input.wrapper style="max-width: 20rem;">
                <x-filament::input.select id="ai-usage-organization" wire:model.live="organizationId">
                    <option value="">{{ $t('filter.all') }}</option>
                    @foreach ($organizations as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
            <span class="text-xs text-gray-500 dark:text-gray-400">{{ $t('filter.global_note') }}</span>
        </div>

        {{-- One card per provider --}}
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            @foreach ($cards as $provider => $card)
                <x-filament::section>
                    <x-slot name="heading">{{ $t('providers.'.$provider) }}</x-slot>
                    <x-slot name="afterHeader">
                        <x-filament::badge :color="match ($card['mode']) { 'prepaid' => 'info', 'postpaid' => 'warning', default => 'gray' }">
                            {{ $t('mode.'.$card['mode']) }}
                        </x-filament::badge>
                    </x-slot>

                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-4">
                            <dt class="text-gray-500 dark:text-gray-400">{{ $t('cards.spend_month') }}</dt>
                            <dd class="font-medium text-gray-900 dark:text-white">{{ $eur($card['spend_month_eur']) }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-gray-500 dark:text-gray-400">{{ $t('cards.spend_total') }}</dt>
                            <dd class="font-medium text-gray-900 dark:text-white">{{ $eur($card['spend_total_eur']) }}</dd>
                        </div>
                        @if ($card['mode'] !== 'none')
                            <div class="flex justify-between gap-4">
                                <dt class="text-gray-500 dark:text-gray-400">{{ $card['mode'] === 'prepaid' ? $t('cards.credit') : $t('cards.budget') }}</dt>
                                <dd class="font-medium text-gray-900 dark:text-white">{{ $eur($card['budget_or_credit_eur']) }}</dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-gray-500 dark:text-gray-400">{{ $t('cards.available') }}</dt>
                                <dd @class([
                                    'font-semibold',
                                    'text-danger-600 dark:text-danger-400' => str_starts_with((string) $card['available_eur'], '-'),
                                    'text-gray-900 dark:text-white' => ! str_starts_with((string) $card['available_eur'], '-'),
                                ])>{{ $eur($card['available_eur']) }}</dd>
                            </div>
                        @endif
                        @if ($card['budget_used_percent'] !== null)
                            <div class="flex justify-between gap-4">
                                <dt class="text-gray-500 dark:text-gray-400">{{ $t('cards.budget_used') }}</dt>
                                <dd class="font-medium text-gray-900 dark:text-white">{{ Report::formatPercent($card['budget_used_percent'], $locale) }}</dd>
                            </div>
                        @endif
                        @if ($card['next_expiry'] !== null)
                            <div class="flex justify-between gap-4">
                                <dt class="text-gray-500 dark:text-gray-400">{{ $t('cards.next_expiry') }}</dt>
                                <dd class="font-medium text-gray-900 dark:text-white">{{ $card['next_expiry'] }}</dd>
                            </div>
                        @endif
                        <div class="flex justify-between gap-4">
                            <dt class="text-gray-500 dark:text-gray-400">{{ $t('cards.model_seen') }}</dt>
                            <dd class="font-medium text-gray-900 dark:text-white">{{ $card['latest_model'] ?? $t('cards.none') }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-gray-500 dark:text-gray-400">{{ $t('cards.model_configured') }}</dt>
                            <dd class="font-medium text-gray-900 dark:text-white">{{ $card['configured_models'] === [] ? $t('cards.none') : implode(', ', $card['configured_models']) }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-gray-500 dark:text-gray-400">{{ $t('cards.credentials') }}</dt>
                            <dd>
                                <x-filament::badge :color="$card['credentials_configured'] ? 'success' : 'danger'">
                                    {{ $card['credentials_configured'] ? $t('cards.yes') : $t('cards.no') }}
                                </x-filament::badge>
                            </dd>
                        </div>
                    </dl>

                    @if ($card['incomplete'])
                        <div class="mt-3">
                            <x-filament::badge color="warning" icon="heroicon-o-exclamation-triangle">
                                {{ $t('cards.incomplete', ['count' => $card['unpriced_calls']]) }}
                            </x-filament::badge>
                        </div>
                    @endif
                </x-filament::section>
            @endforeach
        </div>

        {{-- Feature inventory, biggest spender first --}}
        <x-filament::section :heading="$t('sections.inventory')" collapsible>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-sm">
                    <thead>
                        <tr class="text-xs uppercase text-gray-500 dark:text-gray-400">
                            <th class="py-2 pr-3 text-start">{{ $t('inventory.feature') }}</th>
                            <th class="py-2 pr-3 text-start">{{ $t('inventory.module') }}</th>
                            <th class="py-2 pr-3 text-start">{{ $t('inventory.provider') }}</th>
                            <th class="py-2 pr-3 text-start">{{ $t('inventory.models') }}</th>
                            <th class="py-2 pr-3 text-end">{{ $t('inventory.calls') }}</th>
                            <th class="py-2 pr-3 text-end">{{ $t('inventory.errors') }}</th>
                            <th class="py-2 pr-3 text-end">{{ $t('inventory.cache_hits') }}</th>
                            <th class="py-2 text-end">{{ $t('inventory.spend') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($inventory as $row)
                            <tr>
                                <td class="py-2 pr-3 font-medium text-gray-900 dark:text-white">{{ $t('features.'.$row['feature']->value) }}</td>
                                <td class="py-2 pr-3">{{ $row['module'] }}</td>
                                <td class="py-2 pr-3">{{ $row['providers'] === [] ? '—' : implode(', ', $row['providers']) }}</td>
                                <td class="py-2 pr-3">{{ $row['models'] === [] ? '—' : implode(', ', $row['models']) }}</td>
                                <td class="py-2 pr-3 text-end">{{ number_format($row['calls']) }}</td>
                                <td class="py-2 pr-3 text-end">{{ number_format($row['errors']) }} ({{ Report::formatPercent($row['error_rate'], $locale) }})</td>
                                <td class="py-2 pr-3 text-end">{{ number_format($row['cache_hits']) }}</td>
                                <td class="py-2 text-end font-medium">{{ $eur($row['spend_eur']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        {{-- Daily spend: chart (reactive to the organization filter) and the same numbers as a table --}}
        @livewire(\Modules\Intelligence\Filament\Widgets\AiDailySpendChartWidget::class, ['organizationId' => $organizationId], key('ai-daily-chart'))

        <x-filament::section :heading="$t('sections.daily')" collapsible collapsed>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-xs uppercase text-gray-500 dark:text-gray-400">
                            <th class="py-2 pr-3 text-start">{{ $t('daily.date') }}</th>
                            @foreach ($providers as $provider)
                                <th class="py-2 pr-3 text-end">{{ $t('providers.'.$provider) }}</th>
                            @endforeach
                            <th class="py-2 text-end">{{ $t('daily.total') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($daily as $day)
                            <tr>
                                <td class="py-1 pr-3">{{ $day['date'] }}</td>
                                @foreach ($providers as $provider)
                                    <td class="py-1 pr-3 text-end">{{ $eur($day['providers'][$provider]) }}</td>
                                @endforeach
                                <td class="py-1 text-end font-medium">{{ $eur($day['total']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        {{-- Latest calls: Filament table --}}
        {{ $this->table }}

        {{-- Hand-entered money data --}}
        <x-filament::section :heading="$t('sections.management')" collapsible>
            <div class="space-y-6">
                <div>
                    <h3 class="mb-2 text-sm font-semibold text-gray-900 dark:text-white">{{ $t('sections.topups') }}</h3>
                    @forelse ($topups as $topup)
                        @if ($loop->first)
                            <table class="w-full text-sm"><thead><tr class="text-xs uppercase text-gray-500 dark:text-gray-400">
                                <th class="py-1 pr-3 text-start">{{ $t('lists.provider') }}</th><th class="py-1 pr-3 text-end">{{ $t('lists.amount') }}</th><th class="py-1 pr-3 text-end">{{ $t('lists.in_eur') }}</th>
                                <th class="py-1 pr-3 text-start">{{ $t('lists.purchased') }}</th><th class="py-1 pr-3 text-start">{{ $t('lists.expires') }}</th><th class="py-1 pr-3 text-start">{{ $t('lists.note') }}</th><th></th>
                            </tr></thead><tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @endif
                        <tr>
                            <td class="py-1 pr-3">{{ $t('providers.'.$topup->provider) }}</td>
                            <td class="py-1 pr-3 text-end">{{ $topup->amount }} {{ $topup->currency }}</td>
                            <td class="py-1 pr-3 text-end">{{ $eur($report->eurFromAmount((string) $topup->amount, $topup->currency, $topup->purchased_at)) }}</td>
                            <td class="py-1 pr-3">{{ $topup->purchased_at->toDateString() }}</td>
                            <td class="py-1 pr-3">{{ $topup->expires_at?->toDateString() ?? '—' }}</td>
                            <td class="py-1 pr-3">{{ $topup->note ?? '—' }}</td>
                            <td class="py-1 text-end">
                                <x-filament::icon-button icon="heroicon-o-trash" color="danger" size="sm" :label="$t('actions.delete')"
                                    wire:click="mountAction('deleteTopup', { id: {{ $topup->id }} })" />
                            </td>
                        </tr>
                        @if ($loop->last)
                            </tbody></table>
                        @endif
                    @empty
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $t('sections.empty') }}</p>
                    @endforelse
                </div>

                <div>
                    <h3 class="mb-2 text-sm font-semibold text-gray-900 dark:text-white">{{ $t('sections.budgets') }}</h3>
                    @forelse ($budgets as $budget)
                        @if ($loop->first)
                            <table class="w-full text-sm"><thead><tr class="text-xs uppercase text-gray-500 dark:text-gray-400">
                                <th class="py-1 pr-3 text-start">{{ $t('lists.provider') }}</th><th class="py-1 pr-3 text-end">{{ $t('lists.monthly') }}</th><th class="py-1 pr-3 text-end">{{ $t('lists.in_eur') }}</th>
                                <th class="py-1 pr-3 text-start">{{ $t('lists.effective_from') }}</th><th></th>
                            </tr></thead><tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @endif
                        <tr>
                            <td class="py-1 pr-3">{{ $t('providers.'.$budget->provider) }}</td>
                            <td class="py-1 pr-3 text-end">{{ $budget->monthly_amount }} {{ $budget->currency }}</td>
                            <td class="py-1 pr-3 text-end">{{ $eur($report->eurFromAmount((string) $budget->monthly_amount, $budget->currency, $budget->effective_from)) }}</td>
                            <td class="py-1 pr-3">{{ $budget->effective_from->toDateString() }}</td>
                            <td class="py-1 text-end">
                                <x-filament::icon-button icon="heroicon-o-trash" color="danger" size="sm" :label="$t('actions.delete')"
                                    wire:click="mountAction('deleteBudget', { id: {{ $budget->id }} })" />
                            </td>
                        </tr>
                        @if ($loop->last)
                            </tbody></table>
                        @endif
                    @empty
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $t('sections.empty') }}</p>
                    @endforelse
                </div>

                <div>
                    <h3 class="mb-2 text-sm font-semibold text-gray-900 dark:text-white">{{ $t('sections.rates') }}</h3>
                    <table class="w-full text-sm"><thead><tr class="text-xs uppercase text-gray-500 dark:text-gray-400">
                        <th class="py-1 pr-3 text-start">{{ $t('lists.effective_from') }}</th><th class="py-1 pr-3 text-end">{{ $t('lists.rate') }}</th><th class="py-1 text-start">{{ $t('lists.source') }}</th>
                    </tr></thead><tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($rates as $rate)
                            <tr>
                                <td class="py-1 pr-3">{{ $rate->effective_from->toDateString() }}</td>
                                <td class="py-1 pr-3 text-end">{{ rtrim(rtrim((string) $rate->rate, '0'), '.') }}</td>
                                <td class="py-1">{{ $rate->source }}</td>
                            </tr>
                        @endforeach
                    </tbody></table>
                </div>

                <div>
                    <h3 class="mb-2 text-sm font-semibold text-gray-900 dark:text-white">{{ $t('sections.prices') }}</h3>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm"><thead><tr class="text-xs uppercase text-gray-500 dark:text-gray-400">
                            <th class="py-1 pr-3 text-start">{{ $t('lists.provider') }}</th><th class="py-1 pr-3 text-start">{{ $t('lists.model') }}</th>
                            <th class="py-1 pr-3 text-end">{{ $t('lists.input') }}</th><th class="py-1 pr-3 text-end">{{ $t('lists.output') }}</th>
                            <th class="py-1 pr-3 text-end">{{ $t('lists.cached') }}</th><th class="py-1 pr-3 text-end">{{ $t('lists.cache_write') }}</th>
                            <th class="py-1 pr-3 text-start">{{ $t('lists.effective_from') }}</th><th class="py-1 text-start">{{ $t('lists.source') }}</th>
                        </tr></thead><tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($prices as $price)
                                <tr>
                                    <td class="py-1 pr-3">{{ $t('providers.'.$price->provider) }}</td>
                                    <td class="py-1 pr-3">{{ $price->model }}</td>
                                    <td class="py-1 pr-3 text-end">{{ $eurPrice($price->input_per_mtok) }}</td>
                                    <td class="py-1 pr-3 text-end">{{ $eurPrice($price->output_per_mtok) }}</td>
                                    <td class="py-1 pr-3 text-end">{{ $price->cached_input_per_mtok === null ? '—' : $eurPrice($price->cached_input_per_mtok) }}</td>
                                    <td class="py-1 pr-3 text-end">{{ $price->cache_write_per_mtok === null ? '—' : $eurPrice($price->cache_write_per_mtok) }}</td>
                                    <td class="py-1 pr-3">{{ $price->effective_from->toDateString() }}</td>
                                    <td class="py-1">{{ $price->source }}</td>
                                </tr>
                            @endforeach
                        </tbody></table>
                    </div>
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ $t('sections.history_note') }}</p>
                </div>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
