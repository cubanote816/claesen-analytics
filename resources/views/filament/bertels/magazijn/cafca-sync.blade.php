<x-filament-panels::page>
    <div wire:poll.10s>
        <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">
            {{ __('magazijn.sync.description') }}
        </p>

        <x-filament::section>
            <x-slot name="heading">{{ __('magazijn.sync.recent_runs') }}</x-slot>

            @if ($runs->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('magazijn.sync.never') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-start text-sm divide-y divide-gray-200 dark:divide-white/10">
                        <thead>
                            <tr class="text-xs uppercase text-gray-500 dark:text-gray-400">
                                <th class="px-3 py-2 text-start">{{ __('magazijn.sync.columns.status') }}</th>
                                <th class="px-3 py-2 text-start">{{ __('magazijn.sync.columns.started_at') }}</th>
                                <th class="px-3 py-2 text-start">{{ __('magazijn.sync.columns.finished_at') }}</th>
                                <th class="px-3 py-2 text-end">{{ __('magazijn.sync.columns.products_read') }}</th>
                                <th class="px-3 py-2 text-end">{{ __('magazijn.sync.columns.products_deactivated') }}</th>
                                <th class="px-3 py-2 text-start">{{ __('magazijn.sync.columns.error') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            @foreach ($runs as $run)
                                <tr wire:key="run-{{ $run->id }}">
                                    <td class="px-3 py-2">
                                        <x-filament::badge :color="match ($run->status) {
                                            'ok' => 'success',
                                            'partial' => 'warning',
                                            'failed' => 'danger',
                                            default => 'gray',
                                        }">
                                            {{ __('magazijn.sync.status.' . $run->status) }}
                                        </x-filament::badge>
                                    </td>
                                    <td class="px-3 py-2">{{ $run->started_at?->format('d/m/Y H:i') }}</td>
                                    <td class="px-3 py-2">{{ $run->finished_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                    <td class="px-3 py-2 text-end">{{ $run->products_read ?? '—' }}</td>
                                    <td class="px-3 py-2 text-end">{{ $run->products_deactivated ?? '—' }}</td>
                                    <td class="px-3 py-2 text-danger-600 dark:text-danger-400">{{ $run->error }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
