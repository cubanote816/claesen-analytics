{{-- CLA-753 — "Belgische markt" (artboard design/belgian-market-page/01-executive-summary.html).
     Flat panels, hierarchy by colour and borders (DESIGN.md); cyan (primary) is the only
     actionable colour; orange (accent) only on the signature stat card. --}}
@php
    $wins = $snapshot['wins'] ?? [];
    $visibility = $snapshot['visibility'] ?? [];
    $open = $snapshot['open'] ?? ['total' => 0, 'core' => 0, 'items' => []];
    $competitors = $snapshot['competitors'] ?? [];
    $onlyOnBosa = count(array_filter($wins, fn (array $win): bool => $win['only_on_bosa']));
    $unknown = __('opportunities::belgian_market.unknown');
@endphp

<x-filament-panels::page>
    <p class="text-sm text-gray-600 dark:text-gray-400">
        {{ __('opportunities::belgian_market.freshness', [
            'bosa' => $visibility['bosa_observed_on'] ?? $unknown,
            'ted' => $visibility['ted_observed_on'] ?? $unknown,
        ]) }}
    </p>

    {{-- Key figures --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-xl border border-orange-300 bg-orange-50 p-5 dark:border-orange-700 dark:bg-orange-950/40">
            <p class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ __('opportunities::belgian_market.kpi.wins', ['year' => $year]) }}</p>
            <p class="mt-2 text-3xl font-semibold text-gray-950 dark:text-white">{{ count($wins) }}</p>
            <p class="mt-1 text-sm text-gray-800 dark:text-gray-200">{{ __('opportunities::belgian_market.kpi.only_on_bosa', ['count' => $onlyOnBosa]) }}</p>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-900">
            <p class="text-sm font-medium text-gray-600 dark:text-gray-400">{{ __('opportunities::belgian_market.kpi.not_on_ted') }}</p>
            <p class="mt-2 text-3xl font-semibold text-gray-950 dark:text-white">
                {{ ($visibility['bosa_without_ted_percent'] ?? null) !== null ? $visibility['bosa_without_ted_percent'].' %' : '—' }}
            </p>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ __('opportunities::belgian_market.kpi.not_on_ted_hint', ['without' => $visibility['bosa_without_ted'] ?? 0, 'bosa' => $visibility['bosa'] ?? 0]) }}</p>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-900">
            <p class="text-sm font-medium text-gray-600 dark:text-gray-400">{{ __('opportunities::belgian_market.kpi.open') }}</p>
            <p class="mt-2 text-3xl font-semibold text-gray-950 dark:text-white">{{ $open['total'] }}</p>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ __('opportunities::belgian_market.kpi.open_hint') }}</p>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-900">
            <p class="text-sm font-medium text-gray-600 dark:text-gray-400">{{ __('opportunities::belgian_market.kpi.core') }}</p>
            <p class="mt-2 text-3xl font-semibold text-gray-950 dark:text-white">{{ $open['core'] }}</p>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ __('opportunities::belgian_market.kpi.core_hint') }}</p>
        </div>
    </div>

    <div class="rounded-xl border border-warning-300 bg-warning-50 p-4 text-sm text-gray-900 dark:border-warning-700 dark:bg-warning-950/30 dark:text-gray-100">
        {{ __('opportunities::belgian_market.honesty') }}
    </div>

    {{-- Contracts won by Claesen --}}
    <x-filament::section>
        <x-slot name="heading">{{ __('opportunities::belgian_market.wins.heading', ['year' => $year]) }}</x-slot>
        <x-slot name="description">{{ __('opportunities::belgian_market.wins.note') }}</x-slot>

        @if ($wins === [])
            <p class="text-sm text-gray-600 dark:text-gray-400">{{ __('opportunities::belgian_market.wins.empty') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full table-fixed text-left text-sm">
                    <colgroup>
                        <col class="w-28">
                        <col class="w-56">
                        <col>
                        <col class="w-60">
                    </colgroup>
                    <thead class="border-b border-gray-200 text-gray-600 dark:border-gray-700 dark:text-gray-400">
                        <tr>
                            <th scope="col" class="py-2 pe-4 font-medium">{{ __('opportunities::belgian_market.wins.date') }}</th>
                            <th scope="col" class="py-2 pe-4 font-medium">{{ __('opportunities::belgian_market.wins.buyer') }}</th>
                            <th scope="col" class="py-2 pe-4 font-medium">{{ __('opportunities::belgian_market.wins.contract') }}</th>
                            <th scope="col" class="py-2 font-medium">{{ __('opportunities::belgian_market.wins.ted') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($wins as $win)
                            <tr class="align-top">
                                <td class="py-3 pe-4 whitespace-nowrap">{{ $win['published_on'] ?? $unknown }}</td>
                                <td class="py-3 pe-4">{{ $win['buyer'] ?? $unknown }}</td>
                                <td class="py-3 pe-4">
                                    <a href="{{ \Modules\Opportunities\Filament\Resources\OpportunityResource::getUrl('view', ['record' => $win['opportunity_id']]) }}"
                                       class="font-medium text-gray-950 hover:text-primary-700 hover:underline focus-visible:underline dark:text-white dark:hover:text-primary-400">{{ $win['title'] }}</a>
                                    @if (filled($win['evidence_url']))
                                        <a href="{{ $win['evidence_url'] }}" target="_blank" rel="noopener noreferrer"
                                           class="mt-1 block text-xs text-primary-700 hover:underline dark:text-primary-400">{{ __('opportunities::belgian_market.links.bosa') }} ↗</a>
                                    @endif
                                </td>
                                <td class="py-3">
                                    @if ($win['only_on_bosa'])
                                        <x-filament::badge color="success">{{ __('opportunities::belgian_market.wins.only_on_bosa') }}</x-filament::badge>
                                    @else
                                        <span class="text-gray-600 dark:text-gray-400">{{ __('opportunities::belgian_market.wins.also_on_ted_label') }}</span>
                                        @foreach ($win['ted_numbers'] as $number)
                                            <a href="{{ \Modules\Opportunities\Support\TedNoticeUrl::detail($number, app()->getLocale()) }}" target="_blank" rel="noopener noreferrer"
                                               class="block text-primary-700 hover:underline dark:text-primary-400">{{ $number }} ↗</a>
                                        @endforeach
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    {{-- Open competitions, in ranking order --}}
    <x-filament::section>
        <x-slot name="heading">{{ __('opportunities::belgian_market.open.heading') }}</x-slot>
        <x-slot name="description">{{ __('opportunities::belgian_market.open.note') }}</x-slot>

        @if ($open['items'] === [])
            <p class="text-sm text-gray-600 dark:text-gray-400">{{ __('opportunities::belgian_market.open.empty') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full table-fixed text-left text-sm">
                    <colgroup>
                        <col class="w-16">
                        <col>
                        <col class="w-56">
                        <col class="w-36">
                        <col class="w-44">
                    </colgroup>
                    <thead class="border-b border-gray-200 text-gray-600 dark:border-gray-700 dark:text-gray-400">
                        <tr>
                            <th scope="col" class="py-2 pe-4 font-medium">{{ __('opportunities::belgian_market.open.fit') }}</th>
                            <th scope="col" class="py-2 pe-4 font-medium">{{ __('opportunities::belgian_market.open.title') }}</th>
                            <th scope="col" class="py-2 pe-4 font-medium">{{ __('opportunities::belgian_market.open.buyer') }}</th>
                            <th scope="col" class="py-2 pe-4 font-medium">{{ __('opportunities::belgian_market.open.closes') }}</th>
                            <th scope="col" class="py-2 font-medium">{{ __('opportunities::belgian_market.open.erkenning') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($open['items'] as $item)
                            <tr class="align-top">
                                <td class="py-3 pe-4 whitespace-nowrap">
                                    <x-filament::badge :color="$item['tier'] === 'core' ? 'primary' : 'gray'">
                                        {{ $item['fit'] !== null ? number_format($item['fit'], 0) : '—' }}
                                    </x-filament::badge>
                                </td>
                                <td class="py-3 pe-4">
                                    <a href="{{ \Modules\Opportunities\Filament\Resources\OpportunityResource::getUrl('view', ['record' => $item['opportunity_id']]) }}"
                                       class="font-medium text-gray-950 hover:text-primary-700 hover:underline focus-visible:underline dark:text-white dark:hover:text-primary-400">{{ $item['title'] }}</a>
                                    @if (filled($item['evidence_url']))
                                        <a href="{{ $item['evidence_url'] }}" target="_blank" rel="noopener noreferrer"
                                           class="mt-1 block text-xs text-primary-700 hover:underline dark:text-primary-400">{{ __('opportunities::belgian_market.links.bosa') }} ↗</a>
                                    @endif
                                </td>
                                <td class="py-3 pe-4">{{ $item['buyer'] ?? $unknown }}</td>
                                <td class="py-3 pe-4">
                                    <span class="whitespace-nowrap">{{ $item['deadline_on'] ?? $unknown }}</span>
                                    @if ($item['short_preparation'])
                                        <span class="mt-1 block text-xs font-medium text-danger-700 dark:text-danger-400">{{ __('opportunities::belgian_market.open.short_preparation') }}</span>
                                    @endif
                                </td>
                                <td class="py-3">
                                    @forelse ($item['accreditations'] as $accreditation)
                                        <x-filament::badge color="gray" class="mb-1 me-1 inline-flex">{{ __('opportunities::belgian_market.open.class', ['category' => $accreditation['category'], 'class' => $accreditation['class']]) }}</x-filament::badge>
                                    @empty
                                        <span class="text-gray-500 dark:text-gray-400" title="{{ __('opportunities::belgian_market.open.none') }}">—<span class="sr-only"> {{ __('opportunities::belgian_market.open.none') }}</span></span>
                                    @endforelse
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($open['total'] > count($open['items']))
                <p class="mt-3 text-sm text-gray-600 dark:text-gray-400">{{ __('opportunities::belgian_market.open.more', ['count' => $open['total'] - count($open['items'])]) }}</p>
            @endif
        @endif
    </x-filament::section>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Visibility --}}
        <x-filament::section>
            <x-slot name="heading">{{ __('opportunities::belgian_market.visibility.heading') }}</x-slot>
            <x-slot name="description">{{ __('opportunities::belgian_market.visibility.note', ['year' => $year]) }}</x-slot>

            @if (($visibility['bosa'] ?? 0) === 0)
                <p class="text-sm text-gray-600 dark:text-gray-400">{{ __('opportunities::belgian_market.visibility.empty') }}</p>
            @else
                <p class="text-base font-semibold text-gray-950 dark:text-white">
                    {{ __('opportunities::belgian_market.visibility.headline', [
                        'without' => $visibility['bosa_without_ted'],
                        'total' => $visibility['bosa'],
                        'percent' => $visibility['bosa_without_ted_percent'],
                    ]) }}
                </p>
                <dl class="mt-4 grid grid-cols-2 gap-4 text-sm">
                    <div>
                        <dt class="text-gray-600 dark:text-gray-400">{{ __('opportunities::belgian_market.visibility.competitions') }}</dt>
                        <dd class="mt-1 text-gray-950 dark:text-white">{{ __('opportunities::belgian_market.visibility.split', ['without' => $visibility['competitions']['without_ted'], 'total' => $visibility['competitions']['total']]) }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-600 dark:text-gray-400">{{ __('opportunities::belgian_market.visibility.awards') }}</dt>
                        <dd class="mt-1 text-gray-950 dark:text-white">{{ __('opportunities::belgian_market.visibility.split', ['without' => $visibility['awards']['without_ted'], 'total' => $visibility['awards']['total']]) }}</dd>
                    </div>
                </dl>
                <p class="mt-3 text-sm text-gray-600 dark:text-gray-400">{{ __('opportunities::belgian_market.visibility.caveat') }}</p>
            @endif
        </x-filament::section>

        {{-- Competitors: each one opens to the awards behind its count --}}
        <x-filament::section>
            <x-slot name="heading">{{ __('opportunities::belgian_market.competitors.heading') }}</x-slot>
            <x-slot name="description">{{ __('opportunities::belgian_market.competitors.note', ['year' => $year]) }}</x-slot>

            @if ($competitors === [])
                <p class="text-sm text-gray-600 dark:text-gray-400">{{ __('opportunities::belgian_market.competitors.empty') }}</p>
            @else
                <ul class="divide-y divide-gray-100 text-sm dark:divide-gray-800">
                    @foreach ($competitors as $competitor)
                        <li>
                            <details class="group">
                                <summary class="flex cursor-pointer list-none items-center justify-between gap-4 rounded py-2 hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary-600 dark:hover:bg-white/5">
                                    <span class="font-medium text-gray-950 dark:text-white">
                                        <span aria-hidden="true" class="me-1 inline-block text-gray-500 transition group-open:rotate-90 motion-reduce:transition-none">›</span>{{ $competitor['name'] }}
                                    </span>
                                    <span class="shrink-0 text-gray-600 dark:text-gray-400">{{ trans_choice('opportunities::belgian_market.competitors.wins', $competitor['wins'], ['count' => $competitor['wins']]) }}</span>
                                </summary>
                                <ul class="mb-3 ms-4 space-y-2 border-s border-gray-200 ps-4 dark:border-gray-700">
                                    @foreach ($competitor['awards'] as $award)
                                        <li>
                                            <a href="{{ \Modules\Opportunities\Filament\Resources\OpportunityResource::getUrl('view', ['record' => $award['opportunity_id']]) }}"
                                               class="text-gray-950 hover:text-primary-700 hover:underline dark:text-white dark:hover:text-primary-400">{{ $award['title'] }}</a>
                                            <span class="block text-xs text-gray-600 dark:text-gray-400">
                                                {{ $award['buyer'] ?? $unknown }} · {{ $award['published_on'] ?? $unknown }}
                                                @if (filled($award['evidence_url']))
                                                    · <a href="{{ $award['evidence_url'] }}" target="_blank" rel="noopener noreferrer" class="text-primary-700 hover:underline dark:text-primary-400">{{ __('opportunities::belgian_market.links.bosa') }} ↗</a>
                                                @endif
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
