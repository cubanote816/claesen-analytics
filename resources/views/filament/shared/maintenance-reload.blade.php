{{--
    CLA-868: a deploy runs `artisan down` without --render, so a Livewire background request
    gets the HTML 503 maintenance page, which Livewire would show inside its error modal on top
    of the panel. On a 503 reload the whole page instead: the full maintenance page shows and
    its own countdown brings the user back to the same URL. Any other status keeps Livewire's
    default handling.

    Registered on PanelsRenderHook::BODY_END by BOTH AdminPanelProvider and BertelsPanelProvider.
--}}
<script data-maintenance-reload>
    document.addEventListener('livewire:init', () => {
        Livewire.hook('request', ({ fail }) => {
            fail(({ status, preventDefault }) => {
                if (status === 503) {
                    preventDefault();
                    window.location.reload();
                }
            });
        });
    });
</script>
