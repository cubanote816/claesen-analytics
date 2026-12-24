{{--
    Bertels panel content theme (KNX-87 A2; design: odd/tasks/bertels-redesign/PROMPT.md, approved 2026-12-24).

    Registered on PanelsRenderHook::HEAD_END by BertelsPanelProvider only — the Claesen admin panel
    never receives this style block.

    Every selector is scoped to `body.fi-panel-bertels`: both panels run in SPA mode and Livewire's
    navigate merges <head>, so an unscoped rule would survive a panel switch and restyle the other
    panel. Colours are the approved DARK mode and hang off `body.fi-panel-bertels:where(.dark *)`
    (zero extra specificity, but higher than Filament's `.dark` variants); light mode keeps
    Filament's defaults on the new `gray` scale and is not redesigned.

    Plain CSS, never Tailwind utilities: the bertels panel has no ->viteTheme() (CLAUDE.md rule 11).
    `sidebar-theme.blade.php` stays colours-only (a test guards it), so the measures live here.

    The global `claesen-filament-topbar-override` (AdminPanelProvider) uses !important on the
    topbar; the rules below win with the body scope (higher specificity) without touching it.

    Contrast (WCAG): #e8e6e3 on #202022 12.0:1; #a6a49f on #202022 6.6:1; primary button text #121212
    on #ee7203 6.4:1 (white would be 3.0:1, hence the dark text); badge texts >= 7:1 on their fills.
--}}
<style id="bertels-content-theme">
    /* ---- Measures (both colour modes) ---- */
    body.fi-panel-bertels .fi-header-heading {
        font-size: 1.875rem;
        line-height: 2.25rem;
        font-weight: 700;
        letter-spacing: -0.02em;
    }

    body.fi-panel-bertels .fi-header-actions-ctn .fi-btn {
        min-height: 2.75rem;
        border-radius: 0.5rem;
    }

    body.fi-panel-bertels .fi-input-wrp {
        border-radius: 0.5rem;
        min-height: 2.5rem;
    }

    body.fi-panel-bertels .fi-ta-ctn,
    body.fi-panel-bertels .fi-section:not(.fi-section-not-contained):not(.fi-aside) {
        border-radius: 0.75rem;
    }

    body.fi-panel-bertels .fi-badge {
        border-radius: 0.375rem;
        font-size: 0.8125rem;
        line-height: 1.25rem;
        font-weight: 500;
    }

    /* Collapsed sidebar: a pending dot on the item icon (markup: sidebar/item.blade.php, Bertels only). */
    body.fi-panel-bertels .fi-sidebar-item-btn {
        position: relative;
    }

    body.fi-panel-bertels .bertels-sidebar-badge-dot {
        position: absolute;
        top: 0.25rem;
        left: calc(50% + 0.25rem);
        width: 0.5rem;
        height: 0.5rem;
        border-radius: 9999px;
        background-color: #f07a2a;
        pointer-events: none;
    }

    /* Collapsed sidebar: groups are separated by a 1px line (the group headers are hidden). */
    @media (min-width: 1024px) {
        body.fi-panel-bertels .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-group + .fi-sidebar-group::before {
            content: '';
            display: block;
            height: 1px;
            margin: 0 -0.75rem 0.75rem;
            background-color: #3a3a3d;
        }
    }

    /* ---- Dark mode tokens ---- */
    body.fi-panel-bertels:where(.dark *) {
        background-color: #18181a;
        color: #e8e6e3;
    }

    body.fi-panel-bertels:where(.dark *) .fi-topbar-ctn,
    body.fi-panel-bertels:where(.dark *) .fi-topbar {
        background: #121212 !important;
    }

    body.fi-panel-bertels:where(.dark *) .fi-topbar-ctn {
        border-bottom: 1px solid #2f2f32 !important;
    }

    /* Card or table */
    body.fi-panel-bertels:where(.dark *) .fi-ta-ctn,
    body.fi-panel-bertels:where(.dark *) .fi-section:not(.fi-section-not-contained):not(.fi-aside) {
        background-color: #202022;
        border: 1px solid #333336;
        box-shadow: none;
        --tw-ring-shadow: 0 0 #0000;
    }

    body.fi-panel-bertels:where(.dark *) .fi-ta-header-cell {
        background-color: #262628;
        color: #b9b6b1;
        border-bottom: 1px solid #3a3a3d;
    }

    body.fi-panel-bertels:where(.dark *) .fi-ta-header-cell.fi-ta-header-cell-sorted {
        color: #ffffff;
    }

    body.fi-panel-bertels:where(.dark *) .fi-ta-header-cell.fi-ta-header-cell-sorted .fi-icon {
        color: #f58a42;
    }

    body.fi-panel-bertels:where(.dark *) .fi-ta-table > tbody > tr,
    body.fi-panel-bertels:where(.dark *) .fi-ta-content-ctn {
        border-color: #2f2f32;
    }

    body.fi-panel-bertels:where(.dark *) .fi-ta-row:hover {
        background-color: #2a2a2d;
    }

    /* Fields */
    body.fi-panel-bertels:where(.dark *) .fi-input-wrp {
        background-color: #18181a;
        border: 1px solid #45454a;
        box-shadow: none;
        --tw-ring-shadow: 0 0 #0000;
    }

    body.fi-panel-bertels:where(.dark *) .fi-input-wrp .fi-input {
        color: #e8e6e3;
    }

    body.fi-panel-bertels:where(.dark *) .fi-input::placeholder {
        color: #9a9893;
    }

    /* Text */
    body.fi-panel-bertels:where(.dark *) .fi-header-heading,
    body.fi-panel-bertels:where(.dark *) .fi-section-header-heading,
    body.fi-panel-bertels:where(.dark *) .fi-ta-header-heading {
        color: #ffffff;
    }

    body.fi-panel-bertels:where(.dark *) .fi-header-subheading,
    body.fi-panel-bertels:where(.dark *) .fi-section-header-description,
    body.fi-panel-bertels:where(.dark *) .fi-ta-header-description {
        color: #a6a49f;
    }

    /* Buttons */
    body.fi-panel-bertels:where(.dark *) .fi-btn.fi-color-primary:not(.fi-outlined) {
        background-color: #ee7203;
        color: #121212;
        font-weight: 600;
    }

    body.fi-panel-bertels:where(.dark *) .fi-btn.fi-color-primary:not(.fi-outlined) > .fi-icon {
        color: #121212;
    }

    body.fi-panel-bertels:where(.dark *) .fi-btn.fi-color-primary:not(.fi-outlined):not(.fi-disabled):not([disabled]):hover {
        background-color: #ff8a24;
    }

    body.fi-panel-bertels:where(.dark *) .fi-btn.fi-color-gray:not(.fi-outlined),
    body.fi-panel-bertels:where(.dark *) .fi-btn:not(.fi-color):not(.fi-outlined) {
        background-color: #262628;
        border: 1px solid #45454a;
        box-shadow: none;
        color: #e8e6e3;
    }

    body.fi-panel-bertels:where(.dark *) .fi-btn.fi-color-gray:not(.fi-outlined):not(.fi-disabled):not([disabled]):hover,
    body.fi-panel-bertels:where(.dark *) .fi-btn:not(.fi-color):not(.fi-outlined):not(.fi-disabled):not([disabled]):hover {
        background-color: #333336;
    }

    /* Badges: fill / border / text */
    body.fi-panel-bertels:where(.dark *) .fi-badge {
        box-shadow: none;
        --tw-ring-shadow: 0 0 #0000;
        border: 1px solid #45454a;
        background-color: transparent;
        color: #b9b6b1;
    }

    body.fi-panel-bertels:where(.dark *) .fi-badge.fi-color-success {
        background-color: #16301f;
        border-color: #2c5c3c;
        color: #8ee6a9;
    }

    body.fi-panel-bertels:where(.dark *) .fi-badge.fi-color-warning {
        background-color: #372c12;
        border-color: #6d5718;
        color: #ffd766;
    }

    body.fi-panel-bertels:where(.dark *) .fi-badge.fi-color-danger {
        background-color: #3b1d1d;
        border-color: #7a3737;
        color: #ffaaaa;
    }

    body.fi-panel-bertels:where(.dark *) .fi-badge.fi-color-primary,
    body.fi-panel-bertels:where(.dark *) .fi-badge.fi-color-info {
        background-color: #2b1e15;
        border-color: #6b3d1c;
        color: #ffb27a;
    }

    /* The sidebar keeps its own grey chip (sidebar-theme.blade.php). */
    body.fi-panel-bertels:where(.dark *) .fi-sidebar-item-btn .fi-badge {
        background-color: #3a3a3d;
        border-color: transparent;
        color: #e8e6e3;
    }

    /* Keyboard focus */
    body.fi-panel-bertels:where(.dark *) a:focus-visible,
    body.fi-panel-bertels:where(.dark *) button:focus-visible,
    body.fi-panel-bertels:where(.dark *) input:focus-visible,
    body.fi-panel-bertels:where(.dark *) select:focus-visible,
    body.fi-panel-bertels:where(.dark *) textarea:focus-visible,
    body.fi-panel-bertels:where(.dark *) [tabindex]:focus-visible {
        outline: 2px solid #f07a2a;
        outline-offset: 1px;
    }
</style>
