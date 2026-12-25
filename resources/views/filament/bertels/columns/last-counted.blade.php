{{-- MAG-23: the date of the last count of a product and where it came from (App | CAFCA); the person is the tooltip. Styled in content-theme.blade.php. --}}
@php($last = $getState())
@if ($last)
    <div class="bertels-last-counted" @if ($last['by']) title="{{ $last['by'] }}" @endif>
        <span class="bertels-last-counted-date">{{ $last['at']->format('d/m/Y') }}</span>
        <x-filament::badge size="sm" :color="$last['source'] === 'app' ? 'gray' : 'info'">{{ __('magazijn.origin.'.$last['source']) }}</x-filament::badge>
    </div>
@else
    <span class="bertels-last-counted-empty">—</span>
@endif
