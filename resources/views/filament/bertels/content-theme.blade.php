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

    /* =====================================================================================================
       MAG-17 B1: the warehouse tables (New products, Stock, Archive). Layout and measures first (both colour
       modes), then light, then the approved dark colours. Hooks: `.bertels-table` (BertelsTable::apply) and
       `.bertels-table-products|stock|archive`.
       ===================================================================================================== */

    /* Tabs and table card are one card: no gap, the tabs carry the top radius, the table none. */
    body.fi-panel-bertels .fi-page-content > .fi-grid:has(.bertels-table) {
        row-gap: 0;
    }

    body.fi-panel-bertels .fi-page-content > .fi-grid:has(.bertels-table) .fi-grid-col {
        min-width: 0;
    }

    body.fi-panel-bertels .fi-page-content > .fi-grid:has(.bertels-table) .fi-sc-tabs {
        border: 1px solid #e8e6e3;
        border-bottom: 0;
        border-radius: 0.75rem 0.75rem 0 0;
        background-color: #ffffff;
        padding: 0 0.25rem;
        overflow-x: auto;
    }

    body.fi-panel-bertels .fi-page-content > .fi-grid:has(.bertels-table) .fi-tabs {
        display: flex;
        margin: 0;
        padding: 0;
        border: 0;
        border-radius: 0;
        background: transparent;
        box-shadow: none;
        --tw-ring-shadow: 0 0 #0000;
    }

    body.fi-panel-bertels .fi-page-content > .fi-grid:has(.bertels-table) .fi-sc-tabs-tablist {
        display: flex;
        gap: 0;
        padding: 0;
    }

    body.fi-panel-bertels .fi-page-content > .fi-grid:has(.bertels-table) .fi-tabs-item {
        height: 2.75rem;
        padding: 0 0.75rem;
        border-radius: 0;
        border-bottom: 2px solid transparent;
        background: transparent;
        color: #55555a;
        font-size: 0.875rem;
        line-height: 1.25rem;
        font-weight: 500;
        white-space: nowrap;
    }

    body.fi-panel-bertels .fi-page-content > .fi-grid:has(.bertels-table) .fi-tabs-item.fi-active {
        border-bottom-color: #ee7203;
        background: transparent;
        color: #121212;
    }

    body.fi-panel-bertels .fi-page-content > .fi-grid:has(.fi-sc-tabs) .bertels-table .fi-ta-ctn {
        border-top-left-radius: 0;
        border-top-right-radius: 0;
    }

    /* One row: search first (max 340px), the filters next to it, «Clear filters» last. */
    body.fi-panel-bertels .bertels-table .fi-ta-header-ctn {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.75rem;
        padding: 0.75rem 1rem;
        border-bottom: 1px solid #e8e6e3;
    }

    /* The toolbar is the search (max 340px) and, while rows are selected, the bulk action in front of it. */
    body.fi-panel-bertels .bertels-table .fi-ta-header-toolbar {
        order: 1;
        flex: 0 1 auto;
        flex-wrap: wrap;
        gap: 0.75rem;
        max-width: 100%;
        padding: 0;
        border: 0;
        margin: 0;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-header-toolbar > * {
        min-height: 0;
        margin: 0;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-header-toolbar > :nth-child(2) {
        flex: 0 1 21.25rem;
        width: 21.25rem;
        max-width: 100%;
        min-width: 0;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-search-field {
        width: 100%;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-filters-above-content-ctn {
        order: 2;
        flex: 1 1 auto;
        min-width: 0;
        padding: 0;
        border: 0;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-filters {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.75rem;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-filters-header {
        order: 2;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-filters-heading {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip-path: inset(50%);
        white-space: nowrap;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-filters .fi-grid {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.75rem;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-filters .fi-grid-col {
        grid-column: auto;
        width: auto;
        min-width: 0;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-filters .fi-fo-field {
        display: flex;
        flex-direction: row;
        align-items: center;
        gap: 0.375rem;
        height: 2.5rem;
        box-sizing: border-box;
        padding: 0 0.375rem 0 0.75rem;
        border: 1px solid #cfccc7;
        border-radius: 0.5rem;
        background-color: #ffffff;
        color: #55555a;
        white-space: nowrap;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-filters .fi-fo-field-label-col,
    body.fi-panel-bertels .bertels-table .fi-ta-filters .fi-fo-field-content-col {
        display: flex;
        align-items: center;
        margin: 0;
        padding: 0;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-filters .fi-fo-field-label,
    body.fi-panel-bertels .bertels-table .fi-ta-filters .fi-fo-field-label-content {
        font-size: 0.875rem;
        line-height: 1.25rem;
        font-weight: 400;
        color: inherit;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-filters .fi-fo-field .fi-input-wrp {
        min-height: 2.25rem;
        border: 0;
        border-radius: 0.375rem;
        background: transparent;
        box-shadow: none;
        --tw-ring-shadow: 0 0 #0000;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-filters .fi-select-input {
        max-width: 9.5rem;
        font-size: 0.875rem;
        font-weight: 500;
        cursor: pointer;
    }

    /* An active filter: the «active filter» colours. */
    body.fi-panel-bertels .bertels-table .fi-ta-filters .fi-fo-field:has(option:checked:not([value=""])) {
        border-color: #f2b88a;
        background-color: #fdf1e7;
        color: #8a4a12;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-filters-actions-ctn {
        order: 3;
    }

    /* Table: fixed layout, the columns without a width share what is left; it scrolls inside its card. */
    body.fi-panel-bertels .bertels-table .fi-ta-ctn {
        overflow: hidden;
        max-width: 100%;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-content-ctn {
        overflow-x: auto;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-table {
        width: 100%;
        table-layout: fixed;
        border-collapse: separate;
        border-spacing: 0;
        font-variant-numeric: tabular-nums;
    }

    body.fi-panel-bertels .bertels-table-products .fi-ta-table {
        min-width: 1110px;
    }

    /* MAG-23: Last counted + Last movement. Content width at 1500 px with the sidebar is about 1116 px: no horizontal scroll. */
    body.fi-panel-bertels .bertels-table-stock .fi-ta-table {
        min-width: 1110px;
    }

    body.fi-panel-bertels .bertels-table-archive .fi-ta-table {
        min-width: 1110px;
    }

    /* MAG-24: Zones (nine columns of the progress table). */
    body.fi-panel-bertels .bertels-table-zones .fi-ta-table {
        min-width: 1110px;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-header-cell {
        height: 2.75rem;
        padding: 0;
        font-size: 0.8125rem;
        line-height: 1rem;
        font-weight: 600;
        vertical-align: middle;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-header-cell-sort-btn {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        min-height: 2.75rem;
        padding: 0 0.5rem;
        font-size: inherit;
        line-height: inherit;
        font-weight: inherit;
        text-align: inherit;
        white-space: normal;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-header-cell.fi-align-end .fi-ta-header-cell-sort-btn {
        justify-content: flex-end;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-header-cell.fi-align-end {
        text-align: end;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-header-cell-sort-btn .fi-icon {
        width: 0.875rem;
        height: 0.875rem;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-cell {
        padding: 0;
        height: 3.625rem;
        vertical-align: middle;
        border-top: 1px solid #e8e6e3;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-cell > .fi-ta-col,
    body.fi-panel-bertels .bertels-table .fi-ta-cell > .fi-ta-col-wrp {
        padding: 0.375rem 0.5rem;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-cell .fi-ta-text {
        padding: 0;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-text-item {
        font-size: 0.875rem;
        line-height: 1.25rem;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-text-item-description,
    body.fi-panel-bertels .bertels-table .fi-ta-text-description {
        font-size: 0.8125rem;
        line-height: 1.125rem;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-selection-cell,
    body.fi-panel-bertels .bertels-table .fi-ta-header-cell.fi-ta-selection-cell {
        width: 2.625rem;
        padding-left: 1rem;
    }

    /* Photo (candidates): 40x40, or a dashed box with an image icon. */
    body.fi-panel-bertels .bertels-photo-cell {
        display: flex;
        align-items: center;
    }

    /* MAG-23: «Last counted» cell of Stock: the date and the origin badge (App | CAFCA) on one line. */
    body.fi-panel-bertels .bertels-last-counted {
        display: flex;
        align-items: center;
        gap: 0.375rem;
        white-space: nowrap;
        font-size: 0.875rem;
        line-height: 1.25rem;
    }

    body.fi-panel-bertels .bertels-last-counted .fi-badge {
        flex: none;
    }

    body.fi-panel-bertels .bertels-last-counted-empty {
        color: #85858b;
    }

    body.fi-panel-bertels .bertels-photo {
        overflow: hidden;
        font-size: 0.6875rem;
        display: flex;
        align-items: center;
        justify-content: center;
        width: 2.5rem;
        height: 2.5rem;
        box-sizing: border-box;
        border-radius: 0.5rem;
        object-fit: cover;
    }

    /* MAG-30: the thumbnail is a button that opens the photo large (modal: image fits the screen, link to a new tab). */
    body.fi-panel-bertels .bertels-photo-trigger {
        display: block;
        padding: 0;
        border: 0;
        background: none;
        border-radius: 0.5rem;
        cursor: zoom-in;
    }

    body.fi-panel-bertels .bertels-photo-trigger:focus-visible {
        outline: 2px solid currentColor;
        outline-offset: 2px;
    }

    body.fi-panel-bertels .bertels-photo-entry {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem;
    }

    /* 160px high thumbnails in the views (New products, Stock). */
    body.fi-panel-bertels .bertels-photo.bertels-photo-md {
        width: auto;
        height: 10rem;
        max-width: 100%;
    }

    body.fi-panel-bertels .bertels-photo-large {
        display: block;
        width: 100%;
        max-height: 80vh;
        object-fit: contain;
    }

    body.fi-panel-bertels .bertels-photo-newtab {
        display: inline-flex;
        align-items: center;
        gap: 0.375rem;
        font-size: 0.875rem;
        line-height: 1.25rem;
        font-weight: 500;
        text-decoration: underline;
    }

    body.fi-panel-bertels .bertels-photo-empty {
        border: 1px dashed #cfccc7;
        color: #85858b;
    }

    body.fi-panel-bertels .bertels-photo-icon {
        width: 1.125rem;
        height: 1.125rem;
    }

    /* Row actions: icon only, 40x44px target, icon 20px; the column is pinned to the right edge. */
    body.fi-panel-bertels .bertels-table .fi-ta-actions {
        display: flex;
        flex-wrap: nowrap;
        align-items: center;
        justify-content: flex-start;
        gap: 2px;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-cell .fi-icon-btn {
        width: 2.5rem;
        height: 2.75rem;
        border-radius: 0.5rem;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-cell .fi-icon-btn .fi-icon {
        width: 1.25rem;
        height: 1.25rem;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-table td.fi-ta-cell:has(> .fi-ta-actions),
    body.fi-panel-bertels .bertels-table .fi-ta-table thead th.fi-ta-header-cell:last-child:not([class*="fi-ta-header-cell-"]) {
        position: sticky;
        right: 0;
        box-sizing: border-box;
        padding: 0 0.25rem;
        border-left: 1px solid #e8e6e3;
        background-color: #ffffff;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-table thead th.fi-ta-header-cell:last-child:not([class*="fi-ta-header-cell-"]) {
        padding: 0 0.75rem;
        background-color: #f7f6f5;
        text-align: left;
    }

    body.fi-panel-bertels .bertels-table-products .fi-ta-table th.fi-ta-header-cell:last-child:not([class*="fi-ta-header-cell-"]) {
        width: 8.25rem;
    }

    body.fi-panel-bertels .bertels-table-stock .fi-ta-table th.fi-ta-header-cell:last-child:not([class*="fi-ta-header-cell-"]) {
        width: 11.5rem;
    }

    /* Badges are never cut: the status columns (136px / 138px) fit every label on one line except
       the longest Dutch one, which wraps between words («Aangemaakt in / CAFCA»). */
    body.fi-panel-bertels .bertels-table .fi-ta-cell .fi-badge {
        max-width: 100%;
        height: auto;
        padding-block: 0.125rem;
        white-space: normal;
        overflow-wrap: normal;
        word-break: normal;
        text-align: left;
    }

    /* Long single words in text cells (e.g. «opbouwbox») wrap instead of being clipped. */
    body.fi-panel-bertels .bertels-table .fi-ta-text-item {
        overflow-wrap: anywhere;
    }

    /* Selection bar */
    body.fi-panel-bertels .bertels-table .fi-ta-selection-indicator {
        padding: 0.5rem 1rem;
        border-bottom: 1px solid #f2b88a;
        background-color: #fdf1e7;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-header-toolbar .fi-ta-actions .fi-btn {
        min-height: 2.5rem;
        border-radius: 0.5rem;
        font-weight: 600;
    }

    /* Footer: total and pagination of Filament untouched (they size themselves with a container query), the
       «Sorted by X, ascending» note right-aligned on the last line of the card. */
    body.fi-panel-bertels .bertels-table .fi-ta-main {
        display: flex;
        flex-direction: column;
    }

    body.fi-panel-bertels .bertels-table .fi-pagination {
        padding: 0.75rem 1rem;
        border-top: 1px solid #e8e6e3;
    }

    body.fi-panel-bertels .bertels-table .bertels-sorted-by {
        order: 10;
        align-self: flex-end;
        margin: 0;
        padding: 0 1rem 0.75rem;
        color: #6f6f74;
        font-size: 0.8125rem;
        line-height: 1.125rem;
        text-align: right;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-empty-state {
        padding: 2.5rem 1rem;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-empty-state-icon-bg {
        display: none;
    }

    body.fi-panel-bertels .bertels-table .fi-ta-empty-state-heading {
        font-size: 0.875rem;
        font-weight: 400;
    }

    /* =====================================================================================================
       MAG-18 C: CAFCA sync (summary card, runs table, «Sync now»). The table is `.bertels-table-sync`.
       ===================================================================================================== */
    body.fi-panel-bertels .fi-header-subheading {
        max-width: 51.25rem;
        font-size: 0.875rem;
        line-height: 1.25rem;
    }

    body.fi-panel-bertels .bertels-summary {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        border: 1px solid #e8e6e3;
        border-radius: 0.75rem;
        background-color: #ffffff;
        overflow: hidden;
    }

    body.fi-panel-bertels .bertels-summary-cell {
        padding: 1rem 1.25rem;
        border-left: 1px solid #e8e6e3;
        min-width: 0;
    }

    body.fi-panel-bertels .bertels-summary-cell:first-child {
        border-left: 0;
    }

    body.fi-panel-bertels .bertels-summary-cell p {
        margin: 0;
    }

    body.fi-panel-bertels .bertels-summary-label {
        font-size: 0.8125rem;
        line-height: 1.125rem;
        color: #6f6f74;
    }

    body.fi-panel-bertels .bertels-summary-cell .bertels-summary-value {
        margin-top: 0.25rem;
        font-size: 1.375rem;
        line-height: 1.75rem;
        font-weight: 600;
        color: #121212;
        font-variant-numeric: tabular-nums;
    }

    body.fi-panel-bertels .bertels-summary-cell .bertels-summary-note {
        margin-top: 0.125rem;
        font-size: 0.8125rem;
        line-height: 1.125rem;
        color: #55555a;
    }

    @media (max-width: 47.99rem) {
        body.fi-panel-bertels .bertels-summary {
            grid-template-columns: minmax(0, 1fr);
        }

        body.fi-panel-bertels .bertels-summary-cell {
            border-left: 0;
            border-top: 1px solid #e8e6e3;
        }

        body.fi-panel-bertels .bertels-summary-cell:first-child {
            border-top: 0;
        }
    }

    body.fi-panel-bertels .bertels-table-sync .fi-ta-table {
        min-width: 860px;
    }

    body.fi-panel-bertels .bertels-table-sync .fi-ta-cell {
        height: 2.75rem;
    }

    body.fi-panel-bertels .bertels-table .bertels-nowrap {
        white-space: nowrap;
    }

    body.fi-panel-bertels .bertels-delta {
        font-size: 0.75rem;
        line-height: 1rem;
        font-weight: 500;
        font-variant-numeric: tabular-nums;
    }

    body.fi-panel-bertels .bertels-delta-up {
        color: #15803d;
    }

    body.fi-panel-bertels .bertels-delta-down {
        color: #6f6f74;
    }

    /* «Syncing…»: the icon of «Sync now» spins, unless the user prefers reduced motion. */
    @media (prefers-reduced-motion: no-preference) {
        body.fi-panel-bertels .bertels-syncing .fi-icon {
            /* the `spin` keyframes come from Filament's own CSS (the loading indicators use them) */
            animation: spin 1s linear infinite;
        }
    }

    /* ---- Warehouse tables: dark colours (the approved mode) ---- */
    body.fi-panel-bertels:where(.dark *) .fi-page-content > .fi-grid:has(.bertels-table) .fi-sc-tabs {
        border-color: #333336;
        background-color: #202022;
    }

    body.fi-panel-bertels:where(.dark *) .fi-page-content > .fi-grid:has(.bertels-table) .fi-tabs-item {
        color: #a6a49f;
    }

    body.fi-panel-bertels:where(.dark *) .fi-page-content > .fi-grid:has(.bertels-table) .fi-tabs-item:hover {
        color: #e8e6e3;
    }

    body.fi-panel-bertels:where(.dark *) .fi-page-content > .fi-grid:has(.bertels-table) .fi-tabs-item.fi-active {
        border-bottom-color: #f07a2a;
        color: #ffffff;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-header-ctn {
        border-bottom-color: #333336;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-filters .fi-fo-field {
        border-color: #45454a;
        background-color: #18181a;
        color: #b9b6b1;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-filters .fi-fo-field:has(option:checked:not([value=""])) {
        border-color: #6b3d1c;
        background-color: #2b1e15;
        color: #ffb27a;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-filters .fi-select-input {
        color: inherit;
        background-color: transparent;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-filters .fi-select-input option {
        background-color: #202022;
        color: #e8e6e3;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-filters-header .fi-link,
    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-filters-header .fi-btn {
        color: #ff9a55;
        background: transparent;
        border: 0;
        box-shadow: none;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-cell {
        border-top-color: #2f2f32;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-text-item {
        color: #e8e6e3;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-text-item-description,
    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-text-description {
        color: #a6a49f;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-placeholder {
        color: #a6a49f;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-photo-empty {
        border-color: #45454a;
        color: #77757a;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-table td.fi-ta-cell:has(> .fi-ta-actions),
    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-table thead th.fi-ta-header-cell:last-child:not([class*="fi-ta-header-cell-"]) {
        border-left-color: #333336;
        background-color: #202022;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-table thead th.fi-ta-header-cell:last-child:not([class*="fi-ta-header-cell-"]) {
        background-color: #262628;
        color: #b9b6b1;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-row:hover > td.fi-ta-cell:has(> .fi-ta-actions) {
        background-color: #2a2a2d;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-cell .fi-icon-btn {
        color: #e8e6e3;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-cell .fi-icon-btn:hover {
        background-color: #333336;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-cell .fi-icon-btn.fi-color-success {
        color: #7ddc9a;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-cell .fi-icon-btn.fi-color-danger {
        color: #ff9b9b;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-cell .fi-icon-btn.fi-color-primary {
        color: #ffb27a;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-selection-indicator {
        border-bottom-color: #6b3d1c;
        background-color: #2b1e15;
        color: #ffd0ab;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-selection-indicator > :nth-child(1) {
        color: #ffd0ab;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-header-toolbar .fi-ta-actions .fi-btn {
        background-color: #ee7203;
        border-color: transparent;
        color: #121212;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-header-toolbar .fi-ta-actions .fi-btn .fi-icon {
        color: #121212;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-pagination {
        border-top-color: #333336;
        color: #a6a49f;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .bertels-sorted-by {
        color: #a6a49f;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-empty-state-heading,
    body.fi-panel-bertels:where(.dark *) .bertels-table .fi-ta-empty-state-description {
        color: #b9b6b1;
    }
    /* ---- CAFCA sync: dark colours ---- */
    body.fi-panel-bertels:where(.dark *) .bertels-summary {
        border-color: #333336;
        background-color: #202022;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-summary-cell {
        border-left-color: #333336;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-summary-cell .bertels-summary-label {
        color: #a6a49f;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-summary-cell .bertels-summary-value {
        color: #ffffff;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-summary-cell .bertels-summary-note {
        color: #b9b6b1;
    }

    @media (max-width: 47.99rem) {
        body.fi-panel-bertels:where(.dark *) .bertels-summary-cell {
            border-top-color: #333336;
        }
    }

    body.fi-panel-bertels:where(.dark *) .bertels-delta-up {
        color: #8ee6a9;
    }

    body.fi-panel-bertels:where(.dark *) .bertels-delta-down {
        color: #a6a49f;
    }
</style>
