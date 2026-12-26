{{-- MAG-17 B1.10: «Sorted by X, ascending» in the footer of the warehouse tables (BertelsTablePage). Positioned by content-theme.blade.php. --}}
@if (filled($text))
    <p class="bertels-sorted-by" role="status">{{ $text }}</p>
@endif
