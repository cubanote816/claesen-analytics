<x-filament-panels::page>
    {{-- Registered providers section (CLA-811) --}}
    <div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <div class="fi-section-header flex flex-wrap items-start gap-x-4 gap-y-2 px-6 py-4">
            <div class="grid flex-1 gap-y-1">
                <h3 class="fi-section-header-heading text-base font-semibold leading-6 text-gray-950 dark:text-white">
                    {{ __('intelligence::ai_providers.sections.registered_providers') }}
                </h3>
                <p class="fi-section-header-description text-sm text-gray-500 dark:text-gray-400">
                    {{ __('intelligence::ai_providers.sections.registered_providers_desc') }}
                </p>
            </div>
            <div class="flex shrink-0 items-center gap-2">
                {{ $this->toggleProviderViewAction }}
                {{ $this->addProviderAction }}
            </div>
        </div>

        @php $providers = $this->getDbProviders() @endphp

        @if ($providers->isEmpty())
            <div class="px-6 pb-6 text-sm text-gray-400 dark:text-gray-500 italic">
                {{ __('intelligence::ai_providers.sections.registered_providers_desc') }}
            </div>
        @elseif ($providerViewMode === 'grid')
            <div class="grid grid-cols-1 gap-4 px-6 pb-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($providers as $provider)
                    <div class="rounded-lg border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-gray-800">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-medium text-gray-950 dark:text-white">{{ $provider->label }}</p>
                                <p class="mt-0.5 truncate text-xs text-gray-500 dark:text-gray-400 font-mono">{{ $provider->key }}</p>
                            </div>
                            <div class="flex shrink-0 items-center gap-1">
                                @if ($provider->is_active)
                                    <span class="inline-flex items-center rounded-full bg-success-50 px-2 py-0.5 text-xs font-medium text-success-700 ring-1 ring-inset ring-success-600/20 dark:bg-success-500/10 dark:text-success-400">
                                        {{ __('intelligence::ai_providers.badges.active') }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 ring-1 ring-inset ring-gray-500/10 dark:bg-gray-800 dark:text-gray-400">
                                        {{ __('intelligence::ai_providers.badges.inactive') }}
                                    </span>
                                @endif
                            </div>
                        </div>
                        <div class="mt-2 flex flex-wrap gap-1">
                            @foreach ($provider->models ?? [] as $model)
                                <span class="inline-flex items-center rounded bg-primary-50 px-1.5 py-0.5 text-xs font-medium text-primary-700 dark:bg-primary-500/10 dark:text-primary-400">
                                    {{ $model }}
                                </span>
                            @endforeach
                        </div>
                        <div class="mt-3 flex gap-2">
                            <button
                                type="button"
                                wire:click="mountAction('editProvider', {{ json_encode(['id' => $provider->id]) }})"
                                class="text-xs text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200"
                            >
                                {{ __('intelligence::ai_providers.actions.edit_provider') }}
                            </button>
                            <span class="text-gray-300 dark:text-gray-600">·</span>
                            <button
                                type="button"
                                wire:click="mountAction('deleteProvider', {{ json_encode(['id' => $provider->id]) }})"
                                class="text-xs text-danger-500 hover:text-danger-700 dark:text-danger-400 dark:hover:text-danger-200"
                            >
                                {{ __('intelligence::ai_providers.actions.delete_provider') }}
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="border-b border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-gray-800">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('intelligence::ai_providers.fields.label') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('intelligence::ai_providers.fields.key') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('intelligence::ai_providers.fields.models') }}</th>
                            <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($providers as $provider)
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                <td class="px-6 py-3 font-medium text-gray-950 dark:text-white">
                                    {{ $provider->label }}
                                    @if (! $provider->is_active)
                                        <span class="ml-1 text-xs text-gray-400">({{ __('intelligence::ai_providers.badges.inactive') }})</span>
                                    @endif
                                </td>
                                <td class="px-6 py-3 font-mono text-xs text-gray-500 dark:text-gray-400">{{ $provider->key }}</td>
                                <td class="px-6 py-3 text-gray-500 dark:text-gray-400">{{ implode(', ', $provider->models ?? []) }}</td>
                                <td class="px-6 py-3 text-right">
                                    <button
                                        type="button"
                                        wire:click="mountAction('editProvider', {{ json_encode(['id' => $provider->id]) }})"
                                        class="mr-3 text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200"
                                    >
                                        {{ __('intelligence::ai_providers.actions.edit_provider') }}
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="mountAction('deleteProvider', {{ json_encode(['id' => $provider->id]) }})"
                                        class="text-danger-500 hover:text-danger-700 dark:text-danger-400 dark:hover:text-danger-200"
                                    >
                                        {{ __('intelligence::ai_providers.actions.delete_provider') }}
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Task assignments form --}}
    <form wire:submit.prevent="save">
        {{ $this->form }}
        <div class="mt-6 flex justify-end">
            {{ $this->getFormActions()[0] ?? '' }}
        </div>
    </form>

    <x-filament-actions::modals />
</x-filament-panels::page>
