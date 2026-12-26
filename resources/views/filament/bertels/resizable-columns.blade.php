{{--
    MAG-25 S6: resizable columns for every Bertels table of the B1 pattern (BertelsTable::apply puts `data-bertels-resize="<name>"`
    on the table). Registered on PanelsRenderHook::HEAD_END by BertelsPanelProvider only — the Claesen admin panel never gets it.

    Plain CSS and plain JS (this panel has no Vite theme, CLAUDE.md rule 11); every selector hangs off `body.fi-panel-bertels`
    (both panels run in SPA mode and Livewire's navigate merges <head>), and the script works only while that class is on <body>.
    Drag the handle on the right edge of a header cell; widths are kept per table in localStorage; a double click on the
    handle resets that table. The handle sits next to the sort button, never over it, so sorting clicks keep working.
--}}
<style id="bertels-resizable-columns">
    body.fi-panel-bertels .bertels-table .fi-ta-header-cell {
        position: relative;
    }

    body.fi-panel-bertels .bertels-table .bertels-col-resizer {
        position: absolute;
        top: 0;
        right: -4px;
        z-index: 2;
        width: 9px;
        height: 100%;
        cursor: col-resize;
        touch-action: none;
        user-select: none;
    }

    body.fi-panel-bertels .bertels-table .bertels-col-resizer::after {
        content: "";
        position: absolute;
        top: 25%;
        bottom: 25%;
        left: 4px;
        width: 2px;
        border-radius: 1px;
        background: currentColor;
        opacity: 0.18;
    }

    body.fi-panel-bertels .bertels-table .bertels-col-resizer:hover::after,
    body.fi-panel-bertels.bertels-resizing .bertels-table .bertels-col-resizer.is-active::after {
        opacity: 0.6;
        background: #ee7203;
    }

    body.fi-panel-bertels.bertels-resizing,
    body.fi-panel-bertels.bertels-resizing * {
        cursor: col-resize !important;
        user-select: none !important;
    }
</style>
<script id="bertels-resizable-columns-script" data-navigate-once="true">
    (function () {
        if (window.__bertelsResizableColumns) {
            return;
        }
        window.__bertelsResizableColumns = true;

        var MIN = 56;
        var STORE = 'bertels.columns.';
        var observer = null;
        var scheduled = false;
        var dragging = false;

        function read(name) {
            try {
                var saved = JSON.parse(window.localStorage.getItem(STORE + name));
                return Array.isArray(saved) ? saved : null;
            } catch (e) {
                return null;
            }
        }

        function write(name, saved) {
            try {
                if (saved === null) {
                    window.localStorage.removeItem(STORE + name);
                } else {
                    window.localStorage.setItem(STORE + name, JSON.stringify(saved));
                }
            } catch (e) { /* private mode or full: the widths just do not persist */ }
        }

        function cells(table) {
            return Array.prototype.slice.call(table.querySelectorAll('thead > tr:first-child > th'));
        }

        function keyOf(th, index) {
            var match = /(?:^|\s)(fi-ta-header-cell-[^\s]+)/.exec(th.className);
            return match ? match[1] : 'i' + index;
        }

        function remember(th) {
            if (!('bertelsW0' in th.dataset)) {
                th.dataset.bertelsW0 = th.style.width;
            }
        }

        function setWidths(table, widths) {
            var total = 0;
            cells(table).forEach(function (th, i) {
                remember(th);
                var w = Math.round(widths[i]);
                total += w;
                if (th.style.width !== w + 'px') {
                    th.style.width = w + 'px';
                }
            });
            if (table.style.width !== total + 'px') {
                table.style.width = total + 'px';
                table.style.minWidth = total + 'px';
            }
        }

        function snapshot(table) {
            return cells(table).map(function (th, i) {
                return { k: keyOf(th, i), w: Math.max(MIN, Math.round(th.getBoundingClientRect().width)) };
            });
        }

        function matches(table, saved) {
            var current = cells(table);
            return saved.length === current.length && current.every(function (th, i) {
                return saved[i] && saved[i].k === keyOf(th, i) && saved[i].w > 0;
            });
        }

        function reset(table, name) {
            write(name, null);
            cells(table).forEach(function (th) {
                if ('bertelsW0' in th.dataset) {
                    th.style.width = th.dataset.bertelsW0;
                    delete th.dataset.bertelsW0;
                }
            });
            table.style.width = '';
            table.style.minWidth = '';
        }

        function handle(table, name, th) {
            var el = document.createElement('span');
            el.className = 'bertels-col-resizer';
            el.setAttribute('role', 'separator');
            el.setAttribute('aria-orientation', 'vertical');

            // never let the press reach the sort button or the row
            ['click', 'mousedown'].forEach(function (type) {
                el.addEventListener(type, function (e) { e.stopPropagation(); });
            });

            el.addEventListener('dblclick', function (e) {
                e.preventDefault();
                e.stopPropagation();
                reset(table, name);
            });

            el.addEventListener('pointerdown', function (e) {
                if (e.button !== undefined && e.button !== 0) {
                    return;
                }
                e.preventDefault();
                e.stopPropagation();

                var all = cells(table);
                var index = all.indexOf(th);
                var saved = snapshot(table);
                var start = e.clientX;
                var startW = saved[index].w;
                setWidths(table, saved.map(function (c) { return c.w; }));
                dragging = true;
                document.body.classList.add('bertels-resizing');
                el.classList.add('is-active');
                el.setPointerCapture && el.setPointerCapture(e.pointerId);

                function move(ev) {
                    saved[index].w = Math.max(MIN, Math.round(startW + ev.clientX - start));
                    setWidths(table, saved.map(function (c) { return c.w; }));
                }

                function stop() {
                    el.removeEventListener('pointermove', move);
                    el.removeEventListener('pointerup', stop);
                    el.removeEventListener('pointercancel', stop);
                    dragging = false;
                    document.body.classList.remove('bertels-resizing');
                    el.classList.remove('is-active');
                    write(name, saved);
                }

                el.addEventListener('pointermove', move);
                el.addEventListener('pointerup', stop);
                el.addEventListener('pointercancel', stop);
            });

            th.appendChild(el);
        }

        function enhance() {
            scheduled = false;
            if (dragging || !document.body || !document.body.classList.contains('fi-panel-bertels')) {
                return;
            }
            observer && observer.disconnect();

            document.querySelectorAll('body.fi-panel-bertels [data-bertels-resize]').forEach(function (root) {
                var name = root.getAttribute('data-bertels-resize');
                var table = root.querySelector('table.fi-ta-table');
                if (!name || !table) {
                    return;
                }

                cells(table).forEach(function (th) {
                    if (th.classList.contains('fi-ta-header-cell') && !th.querySelector(':scope > .bertels-col-resizer')) {
                        handle(table, name, th);
                    }
                });

                var saved = read(name);
                if (saved === null) {
                    return;
                }
                if (matches(table, saved)) {
                    setWidths(table, saved.map(function (c) { return c.w; }));
                } else {
                    write(name, null); // the columns of the table changed: the old widths mean nothing
                }
            });

            observer && observer.observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['style', 'class'] });
        }

        function schedule() {
            if (!scheduled) {
                scheduled = true;
                window.requestAnimationFrame(enhance);
            }
        }

        observer = new MutationObserver(schedule);
        observer.observe(document.documentElement, { childList: true, subtree: true });
        document.addEventListener('livewire:navigated', schedule);
        document.addEventListener('DOMContentLoaded', schedule);
        schedule();
    })();
</script>
