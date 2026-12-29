{{-- MAG-30: one way to see a photo large in the Bertels panel. The slot is the thumbnail (a button); a click opens a Filament modal with the photo (object-fit: contain) and a link to open it in a new tab. Escape, the close button and a click outside close it. Styled in content-theme.blade.php. --}}
@props(['id', 'url', 'heading' => null])
<x-filament::modal :id="$id" width="4xl" :close-button="true" :heading="$heading" teleport="body" class="bertels-photo-modal">
    <x-slot name="trigger">
        <button type="button" class="bertels-photo-trigger" title="{{ __('magazijn.photo.enlarge') }}" aria-label="{{ __('magazijn.photo.enlarge') }}">
            {{ $slot }}
        </button>
    </x-slot>

    <img src="{{ $url }}" class="bertels-photo-large" alt="{{ $heading }}" loading="lazy">

    <x-slot name="footer">
        <a href="{{ $url }}" target="_blank" rel="noopener" class="bertels-photo-newtab">
            <x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="bertels-photo-icon" />
            {{ __('magazijn.photo.open_new_tab') }}
        </a>
    </x-slot>
</x-filament::modal>
