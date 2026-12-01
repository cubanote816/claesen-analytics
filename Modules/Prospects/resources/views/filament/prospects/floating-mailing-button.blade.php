<style>
#prospect-fab {
    display: none;
    position: fixed;
    right: 16px;
    bottom: 16px;
    z-index: 9999;
    align-items: center;
    justify-content: center;
    width: 56px;
    height: 56px;
    padding: 0;
    background: #00aeef;
    color: white;
    border-radius: 9999px;
    border: none;
    cursor: pointer;
    box-shadow: 0 4px 16px rgba(0,174,239,0.4);
}
#prospect-fab.is-visible {
    display: inline-flex;
}
#prospect-fab .fab-text {
    display: none;
}
#prospect-fab-badge {
    position: absolute;
    top: -6px;
    right: -6px;
    background: white;
    color: #00aeef;
    font-size: 11px;
    font-weight: 700;
    min-width: 20px;
    height: 20px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0 4px;
}
@media (min-width: 641px) {
    #prospect-fab {
        right: 32px;
        bottom: 32px;
        width: auto;
        height: auto;
        padding: 0.625rem 1.25rem;
        gap: 0.5rem;
        font-size: 0.875rem;
        font-weight: 600;
        white-space: nowrap;
    }
    #prospect-fab .fab-text {
        display: inline;
    }
    #prospect-fab-badge {
        position: static;
    }
}
</style>

<button
    id="prospect-fab"
    type="button"
    onclick="window.__prospectsStartMailing()"
    title="{{ __('prospects::resource.actions.execute_campaign.label') }}"
    aria-label="{{ __('prospects::resource.actions.execute_campaign.label') }}"
>
    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="white" style="width:18px;height:18px;flex-shrink:0;transform:rotate(-45deg);">
        <path stroke-linecap="round" stroke-linejoin="round" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5" />
    </svg>
    <span class="fab-text">{{ __('prospects::resource.actions.execute_campaign.label') }}</span>
    <span id="prospect-fab-badge">0</span>
</button>

<script>
(function () {
    'use strict';

    var fab   = document.getElementById('prospect-fab');
    var badge = document.getElementById('prospect-fab-badge');
    var lastN = -1;

    // Move to document.body to escape any stacking context created by
    // Filament's panel containers (transform / will-change / filter),
    // which would break position:fixed relative to the viewport.
    // On SPA re-navigation, remove any stale instance before appending the fresh one.
    document.querySelectorAll('body > #prospect-fab').forEach(function (el) {
        if (el !== fab) el.remove();
    });
    document.body.appendChild(fab);

    function isProspectsPage() {
        return window.location.pathname.replace(/\/$/, '') === '/prospects';
    }

    // Find the Livewire component that owns the prospects table.
    // document.querySelector('[wire:id]') returns the first component in the DOM
    // (the topbar), not the resource page. We must find the one containing <table>.
    function getProspectsRoot() {
        var all = document.querySelectorAll('[wire\\:id]');
        for (var i = 0; i < all.length; i++) {
            if (all[i].querySelector('table')) return all[i];
        }
        return null;
    }

    // Filament's table keeps the real selection (page, select-all and exclusions)
    // in its `filamentTable` Alpine component; read it instead of the DOM.
    function getTableEl() {
        var root = getProspectsRoot();
        return root ? root.querySelector('[x-data^="filamentTable"]') : null;
    }

    // On SPA navigation this script runs before Alpine initializes the table, and
    // $data() then returns an empty proxy: treat the table as ready only when its
    // selection API exists.
    function getTableData() {
        var el = getTableEl();
        var data = el && window.Alpine ? window.Alpine.$data(el) : null;
        return data && typeof data.getSelectedRecordsCount === 'function'
            && typeof data.mountAction === 'function' ? data : null;
    }

    function getCheckedRecordCount() {
        var data = getTableData();
        return data ? data.getSelectedRecordsCount() : 0;
    }

    // Subscribe to the table's reactive selection so the badge also follows async
    // changes (select-all). Re-binds if the table element is replaced; the stale
    // effect becomes a no-op because it no longer reads any reactive state.
    var boundTableEl = null;
    function bindReactiveSync() {
        var el = getTableEl();
        if (!el || el === boundTableEl || !window.Alpine || !window.Alpine.effect) return;
        if (!getTableData()) return; // not initialized yet: bind on a later sync
        boundTableEl = el;
        window.Alpine.effect(function () {
            if (boundTableEl === el) sync();
        });
    }

    function sync() {
        bindReactiveSync();
        if (!isProspectsPage()) {
            if (lastN !== 0) { fab.classList.remove('is-visible'); lastN = 0; }
            return;
        }

        var n = getCheckedRecordCount();
        if (n === lastN) return;
        lastN = n;
        if (n > 0) { fab.classList.add('is-visible'); }
        else        { fab.classList.remove('is-visible'); }
        badge.textContent = n;
    }

    // Runs sync() after Alpine's reactive x-bind:checked effects have flushed.
    // setTimeout(0) is a macro-task so it always runs after Alpine's micro-tasks.
    function syncAfterSettle() {
        setTimeout(sync, 0);
    }

    // Relies on Filament's `filamentTable` Alpine API (5.10.x–5.12.x): its mountAction()
    // sends the table's exact selection (select-all minus exclusions) with the call,
    // so we must not rebuild the selection from the visible checkboxes.
    window.__prospectsStartMailing = function () {
        var data = getTableData();
        if (!data) return;

        data.mountAction('execute_campaign', {}, { table: true, bulk: true });
    };

    // Detect table row/checkbox clicks. In Filament V5, clicking a row fires on
    // <tr>/<td>/<span> — not on the <input> itself — so we cannot filter by
    // fi-ta-record-checkbox class. Scoping to [wire:id] avoids firing on nav
    // clicks outside the table. Capturing phase runs before Alpine's own handlers.
    document.addEventListener('click', function (e) {
        if (!isProspectsPage()) return;
        if (e.target.closest('[wire\\:id]')) syncAfterSettle();
    }, true);

    // Livewire.hook('commit') fires once per network round-trip (pagination, filters,
    // tab changes). Guard prevents duplicate registration on re-render.
    // With Filament SPA (->spa()), livewire:initialized fires BEFORE the BODY_END
    // script loads, so we register immediately when Livewire is present and fall
    // back to the event only for the hard-refresh case.
    function registerLivewireHook() {
        if (window.__prospectsFabHookRegistered) return;
        window.__prospectsFabHookRegistered = true;

        Livewire.hook('commit', function (hookData) {
            hookData.succeed(syncAfterSettle);
        });
    }

    if (window.Livewire) {
        registerLivewireHook();
    } else {
        window.addEventListener('livewire:initialized', registerLivewireHook);
    }

    document.addEventListener('livewire:navigated', function () {
        window.__prospectsFabHookRegistered = false;
        sync();
    });
    document.addEventListener('livewire:load', sync);

    sync();
    setInterval(function () { if (isProspectsPage()) sync(); }, 200);
}());
</script>
