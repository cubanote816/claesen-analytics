<x-filament-panels::page>
    @if ($aiSummary)
        {{-- CLA-715: AI summary and draft follow-up; never stored, never sent. --}}
        <x-filament::section icon="heroicon-o-sparkles">
            <x-slot name="heading">
                {{ __('mailing::hot_leads.panel.title', ['club' => $aiSummary['prospect']]) }}
            </x-slot>
            <x-slot name="description">
                {{ __('mailing::hot_leads.panel.disclaimer') }}
            </x-slot>
            <x-slot name="afterHeader">
                <x-filament::button color="gray" size="sm" wire:click="closeAiSummary">
                    {{ __('mailing::hot_leads.panel.close') }}
                </x-filament::button>
            </x-slot>

            <div class="space-y-4 text-sm">
                <div>
                    <p class="font-semibold">{{ __('mailing::hot_leads.panel.summary') }}</p>
                    <p>{{ $aiSummary['summary'] }}</p>
                </div>
                <div>
                    <p class="font-semibold">{{ __('mailing::hot_leads.panel.next_step') }}</p>
                    <p>{{ $aiSummary['next_step'] }}</p>
                </div>
                <div x-data="{ copied: false }" class="rounded-lg border border-gray-200 p-3 dark:border-white/10">
                    <div class="flex items-center justify-between gap-2">
                        <p class="font-semibold">{{ __('mailing::hot_leads.panel.email') }}</p>
                        <x-filament::button color="gray" size="xs" icon="heroicon-o-clipboard"
                            x-on:click="navigator.clipboard.writeText($refs.subject.innerText + '\n\n' + $refs.body.innerText).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                            <span x-show="! copied">{{ __('mailing::hot_leads.panel.copy') }}</span>
                            <span x-show="copied" x-cloak>{{ __('mailing::hot_leads.panel.copied') }}</span>
                        </x-filament::button>
                    </div>
                    <p class="mt-2"><span class="text-gray-500">{{ __('mailing::hot_leads.panel.subject') }}:</span> <span x-ref="subject">{{ $aiSummary['email_subject'] }}</span></p>
                    <p class="mt-2 whitespace-pre-line" x-ref="body">{{ $aiSummary['email_body'] }}</p>
                </div>
            </div>
        </x-filament::section>
    @endif

    {{ $this->table }}
</x-filament-panels::page>
