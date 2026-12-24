{{-- MAG-18 C: summary card + the runs table (Filament). The look lives in content-theme.blade.php (`.bertels-summary`, `.bertels-table-sync`). --}}
<x-filament-panels::page>
    <div wire:poll.10s class="bertels-sync">
        <section class="bertels-summary" aria-label="{{ __('magazijn.sync.recent_runs') }}">
            <div class="bertels-summary-cell">
                <p class="bertels-summary-label">{{ __('magazijn.sync.summary.last_sync') }}</p>
                <p class="bertels-summary-value">{{ $summary['last']['value'] }}</p>
                <p class="bertels-summary-note">{{ $summary['last']['note'] }}</p>
            </div>
            <div class="bertels-summary-cell">
                <p class="bertels-summary-label">{{ __('magazijn.sync.summary.products_read') }}</p>
                <p class="bertels-summary-value">{{ $summary['products']['value'] }}</p>
                @if (filled($summary['products']['note']))
                    <p class="bertels-summary-note">{{ $summary['products']['note'] }}</p>
                @endif
            </div>
            <div class="bertels-summary-cell">
                <p class="bertels-summary-label">{{ __('magazijn.sync.summary.next_sync') }}</p>
                <p class="bertels-summary-value">{{ $summary['next']['value'] }}</p>
                <p class="bertels-summary-note">{{ $summary['next']['note'] }}</p>
            </div>
        </section>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
