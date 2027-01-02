@php
    /**
     * @var array{
     *     terrainLabel?: ?string,
     *     storageNonce?: ?string,
     *     defaultLat: float|int|string,
     *     defaultLng: float|int|string,
     *     defaultZoom: int,
     *     latInputId: string,
     *     lngInputId: string,
     *     centerLatInputId: string,
     *     centerLngInputId: string,
     *     variantInputId: string,
     *     pinIcons: array<string, array{url: string, size: array{0: int, 1: int}, anchor: array{0: int, 1: int}, popupAnchor: array{0: int, 1: int}}>,
     * } $data
     */
    $data = array_merge([
        'terrainLabel' => null,
        'storageNonce' => null,
        'defaultLat' => config('fieldops.default_map.lat'),
        'defaultLng' => config('fieldops.default_map.lng'),
        'defaultZoom' => config('fieldops.default_map.zoom'),
        'latInputId' => 'form.lat',
        'lngInputId' => 'form.lng',
        'centerLatInputId' => 'form.map_center_lat',
        'centerLngInputId' => 'form.map_center_lng',
        'variantInputId' => 'form.structure_pin_variant',
        'pinIcons' => [],
    ], $getViewData());

    // CLA-937 (E1b): the draggable marker is the LightAtlas pole of the selected structure type, anchored at
    // the pole's foot = the real point. «generic» is the fallback pole and always exists.
    $pinIcons = $data['pinIcons'];
    $pinIcons['generic'] ??= \Modules\FieldOps\Support\LightAtlasPinDrawings::icon('pole', null);
@endphp

    @assets
    <style>
        .fieldops-structure-location-picker {
            overflow: hidden;
            border: 1px solid rgba(148, 163, 184, 0.18);
            border-radius: 1.25rem;
            background:
                radial-gradient(circle at top left, rgba(0, 174, 239, 0.08), transparent 35%),
                linear-gradient(180deg, #ffffff 0%, #f7fbfe 100%);
            box-shadow: 0 18px 45px rgba(15, 23, 42, 0.08);
        }

        .dark .fieldops-structure-location-picker {
            border-color: rgba(255, 255, 255, 0.08);
            background:
                radial-gradient(circle at top left, rgba(0, 174, 239, 0.14), transparent 30%),
                linear-gradient(180deg, #171725 0%, #11111a 100%);
            box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.08), 0 24px 60px -18px rgba(0, 0, 0, 0.62);
        }

        .fieldops-structure-location-picker__header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1rem;
            padding: 1.25rem 1.35rem 1rem;
            border-bottom: 1px solid rgba(148, 163, 184, 0.14);
        }

        .dark .fieldops-structure-location-picker__header {
            border-bottom-color: rgba(255, 255, 255, 0.08);
        }

        .fieldops-structure-location-picker__eyebrow {
            color: #009bd6;
            font-size: 0.68rem;
            font-weight: 800;
            letter-spacing: 0.18em;
            text-transform: uppercase;
        }

        .fieldops-structure-location-picker__title {
            margin-top: 0.35rem;
            color: #0f172a;
            font-size: 1.05rem;
            font-weight: 800;
            letter-spacing: -0.02em;
        }

        .dark .fieldops-structure-location-picker__title {
            color: #f8fafc;
        }

        .fieldops-structure-location-picker__description {
            margin-top: 0.3rem;
            color: #64748b;
            font-size: 0.9rem;
            line-height: 1.45;
        }

        .dark .fieldops-structure-location-picker__description {
            color: #94a3b8;
        }

        .fieldops-structure-location-picker__coords {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 0.45rem;
            min-width: 11rem;
            text-align: right;
        }

        .fieldops-structure-location-picker__coords-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 2rem;
            padding: 0.35rem 0.75rem;
            border: 1px solid rgba(0, 174, 239, 0.22);
            border-radius: 999px;
            background: rgba(0, 174, 239, 0.08);
            color: #006f9b;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 0.88rem;
            font-weight: 800;
        }

        .dark .fieldops-structure-location-picker__coords-pill {
            border-color: rgba(0, 174, 239, 0.24);
            background: rgba(0, 174, 239, 0.12);
            color: #7dd3fc;
        }

        .fieldops-structure-location-picker__hint {
            color: #64748b;
            font-size: 0.78rem;
            line-height: 1.4;
        }

        .dark .fieldops-structure-location-picker__hint {
            color: #94a3b8;
        }

        .fieldops-structure-location-picker__map {
            position: relative;
            z-index: 0;
            height: 480px;
            min-height: 480px;
            width: 100%;
            background: linear-gradient(180deg, #eff7fb, #dbe8ee);
        }

        .fieldops-structure-location-picker__footer {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
            justify-content: space-between;
            padding: 0.9rem 1.35rem 1.15rem;
            border-top: 1px solid rgba(148, 163, 184, 0.14);
            color: #64748b;
            font-size: 0.86rem;
        }

        .dark .fieldops-structure-location-picker__footer {
            border-top-color: rgba(255, 255, 255, 0.08);
            color: #94a3b8;
        }

        .fieldops-structure-location-picker .leaflet-container {
            background: transparent;
        }

        .fieldops-structure-location-picker .leaflet-control-zoom,
        .fieldops-structure-location-picker .leaflet-control-attribution {
            border: 1px solid rgba(148, 163, 184, 0.18);
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.12);
        }

        .fieldops-structure-location-picker .leaflet-control-zoom a {
            background: #fff;
            color: #0f172a;
        }

        .fieldops-structure-location-picker .leaflet-control-attribution {
            background: rgba(255, 255, 255, 0.9);
            color: #64748b;
        }

        .dark .fieldops-structure-location-picker .leaflet-control-zoom a {
            background: #1d2030;
            color: #e2e8f0;
        }

        .dark .fieldops-structure-location-picker .leaflet-control-zoom,
        .dark .fieldops-structure-location-picker .leaflet-control-attribution {
            border-color: rgba(255, 255, 255, 0.08);
            box-shadow: 0 8px 22px rgba(0, 0, 0, 0.35);
        }

        .dark .fieldops-structure-location-picker .leaflet-control-attribution {
            background: rgba(15, 23, 42, 0.9);
            color: #94a3b8;
        }

        .fieldops-structure-location-picker__pin {
            width: 1.25rem;
            height: 1.25rem;
            border: 3px solid #fff;
            border-radius: 999px 999px 999px 0;
            background: #00aeef;
            box-shadow: 0 12px 20px rgba(0, 174, 239, 0.35);
            transform: rotate(-45deg);
        }

        .fieldops-structure-location-picker__pin::after {
            content: "";
            position: absolute;
            inset: 0;
            margin: auto;
            width: 0.35rem;
            height: 0.35rem;
            border-radius: 999px;
            background: #ffffff;
            transform: rotate(45deg);
        }

        @media (max-width: 768px) {
            .fieldops-structure-location-picker__header {
                flex-direction: column;
            }

            .fieldops-structure-location-picker__coords {
                align-items: flex-start;
                text-align: left;
            }

            .fieldops-structure-location-picker__map {
                height: 360px;
                min-height: 360px;
            }
        }
    </style>
    @endassets

<div
    class="fieldops-structure-location-picker"
    wire:ignore
    x-data="fieldopsStructureLocationPicker({
        latInputId: @js($data['latInputId']),
        lngInputId: @js($data['lngInputId']),
        centerLatInputId: @js($data['centerLatInputId']),
        centerLngInputId: @js($data['centerLngInputId']),
        defaultLat: @js($data['defaultLat']),
        defaultLng: @js($data['defaultLng']),
        defaultZoom: @js($data['defaultZoom']),
        terrainLabel: @js($data['terrainLabel']),
        variantInputId: @js($data['variantInputId']),
        pinIcons: @js($pinIcons),
        storageNonce: @js($data['storageNonce']),
    })"
    x-init="init()"
>
    @script
            <script>
        (() => {
        if (window.fieldopsStructureLocationPickerBootstrapped) {
            return;
        }

        window.fieldopsStructureLocationPickerBootstrapped = true;

        window.fieldopsRegisterStructureLocationCommitHook = window.fieldopsRegisterStructureLocationCommitHook || function () {
            if (! window.Livewire || window.__fieldopsStructureLocationPickerCommitHookRegistered) {
                return;
            }

            window.__fieldopsStructureLocationPickerCommitHookRegistered = true;

            Livewire.hook('commit', function (hookData) {
                hookData.succeed(() => {
                    window.dispatchEvent(new CustomEvent('fieldops-structure-location-commit'));
                });
            });
        };

        if (window.Livewire) {
            window.fieldopsRegisterStructureLocationCommitHook();
        } else {
            window.addEventListener('livewire:initialized', window.fieldopsRegisterStructureLocationCommitHook);
        }

        window.fieldopsLoadLeaflet = window.fieldopsLoadLeaflet || function () {
            if (window.L) {
                return Promise.resolve(window.L);
            }

            if (window.__fieldopsLeafletPromise) {
                return window.__fieldopsLeafletPromise;
            }

            window.__fieldopsLeafletPromise = new Promise((resolve, reject) => {
                const cssId = 'fieldops-leaflet-css';

                if (! document.getElementById(cssId)) {
                    const link = document.createElement('link');
                    link.id = cssId;
                    link.rel = 'stylesheet';
                    link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
                    document.head.appendChild(link);
                }

                const script = document.createElement('script');
                script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
                script.async = true;
                script.onload = () => resolve(window.L);
                script.onerror = reject;
                document.head.appendChild(script);
            });

            return window.__fieldopsLeafletPromise;
        };

        window.Alpine.data('fieldopsStructureLocationPicker', (config) => ({
                config,
                map: null,
                marker: null,
                latInput: null,
                lngInput: null,
                centerLatInput: null,
                centerLngInput: null,
                variantInput: null,
                currentVariant: null,
                coordsLabel: '',
                terrainLabel: config.terrainLabel,
                currentPinCoords: null,
                currentCenterCoords: null,
                lastCenterKey: null,
                statePoller: null,
                locationRestoredHandler: null,
                locationClearHandler: null,
                livewireCommitHandler: null,
                stateInputHandler: null,
                // True while syncFromLatLng() dispatches input/change on the fields: the centre-field
                // listener must not treat its own events as an external change (stack overflow).
                dispatchingStateEvents: false,
                storageKey: null,
                destroyed: false,

                async init() {
                    this.storageKey = this.buildStorageKey();
                    this.latInput = document.getElementById(this.config.latInputId);
                    this.lngInput = document.getElementById(this.config.lngInputId);
                    this.centerLatInput = document.getElementById(this.config.centerLatInputId);
                    this.centerLngInput = document.getElementById(this.config.centerLngInputId);
                    this.variantInput = document.getElementById(this.config.variantInputId);

                    await window.fieldopsLoadLeaflet();

                    if (this.destroyed || ! this.$refs.map || this.$refs.map.dataset.fieldopsInitialized === '1') {
                        return;
                    }

                    this.$refs.map.dataset.fieldopsInitialized = '1';

                    const initial = this.readInitialCoords();
                    const L = window.L;

                    this.map = L.map(this.$refs.map, {
                        zoomControl: false,
                        scrollWheelZoom: false,
                    });

                    L.control.zoom({ position: 'topright' }).addTo(this.map);
                    L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
                        attribution: 'Tiles &copy; Esri',
                    }).addTo(this.map);

                    this.marker = L.marker([initial.lat, initial.lng], {
                        draggable: true,
                        icon: this.buildMarkerIcon(L, this.readVariant()),
                    }).addTo(this.map);

                    this.map.setView([initial.lat, initial.lng], Number(this.config.defaultZoom || 16));
                    this.marker.on('dragend', () => this.syncFromLatLng(this.marker.getLatLng(), false, true));
                    this.map.on('click', (event) => this.syncFromLatLng(event.latlng, true, true));
                    // Only a deliberate user action (drag end, click) or a server `restored` event
                    // is remembered; the generic sync (poller, Livewire commits) never writes storage.
                    this.marker.on('dragend', () => this.persistCoords(this.marker.getLatLng().lat, this.marker.getLatLng().lng));
                    this.map.on('click', (event) => this.persistCoords(event.latlng.lat, event.latlng.lng));

                    this.currentVariant = this.resolveVariantKey(this.readVariant());
                    this.syncFromLatLng(initial, false, false);
                    this.bindStateObservers();
                    this.bindLivewireCommitListener();
                    this.bindLocationRestoredListener();
                    this.syncExternalState(true);

                    setTimeout(() => this.map.invalidateSize(), 0);
                },

                destroy() {
                    this.destroyed = true;

                    if (this.statePoller) {
                        window.clearInterval(this.statePoller);
                        this.statePoller = null;
                    }

                    [this.centerLatInput, this.centerLngInput].forEach((input) => {
                        if (! input || ! this.stateInputHandler) {
                            return;
                        }

                        input.removeEventListener('input', this.stateInputHandler);
                        input.removeEventListener('change', this.stateInputHandler);
                    });

                    if (this.locationRestoredHandler) {
                        window.removeEventListener('fieldops-structure-location-restored', this.locationRestoredHandler);
                        this.locationRestoredHandler = null;
                    }

                    if (this.locationClearHandler) {
                        window.removeEventListener('fieldops-structure-location-clear', this.locationClearHandler);
                        this.locationClearHandler = null;
                    }

                    if (this.livewireCommitHandler) {
                        window.removeEventListener('fieldops-structure-location-commit', this.livewireCommitHandler);
                        this.livewireCommitHandler = null;
                    }

                    if (this.map) {
                        this.map.remove();
                        this.map = null;
                        this.marker = null;
                    }
                },

                bindStateObservers() {
                    this.stateInputHandler = () => {
                        if (this.dispatchingStateEvents) {
                            return;
                        }

                        this.syncExternalState(false);
                    };

                    [this.centerLatInput, this.centerLngInput, this.variantInput].forEach((input) => {
                        if (! input) {
                            return;
                        }

                        input.addEventListener('input', this.stateInputHandler);
                        input.addEventListener('change', this.stateInputHandler);
                    });

                    this.statePoller = window.setInterval(() => this.syncExternalState(false), 350);
                },

                bindLocationRestoredListener() {
                    if (this.locationRestoredHandler) {
                        return;
                    }

                    this.locationRestoredHandler = (event) => {
                        const payload = event?.detail?.[0] ?? {};
                        const lat = Number.parseFloat(payload.lat);
                        const lng = Number.parseFloat(payload.lng);

                        if (! Number.isFinite(lat) || ! Number.isFinite(lng)) {
                            return;
                        }

                        this.syncFromLatLng({ lat, lng }, false, true);
                        this.lastCenterKey = `${lat.toFixed(6)},${lng.toFixed(6)}`;
                        this.persistCoords(lat, lng);
                    };

                    window.addEventListener('fieldops-structure-location-restored', this.locationRestoredHandler);

                    this.locationClearHandler = () => {
                        try {
                            window.sessionStorage.removeItem(this.storageKey);
                        } catch (error) {
                            // Ignore storage failures.
                        }
                    };

                    window.addEventListener('fieldops-structure-location-clear', this.locationClearHandler);
                },

                bindLivewireCommitListener() {
                    if (this.livewireCommitHandler) {
                        return;
                    }

                    this.livewireCommitHandler = () => this.syncExternalState(true);
                    window.addEventListener('fieldops-structure-location-commit', this.livewireCommitHandler);
                },

                buildStorageKey() {
                    // Unique per page load (server nonce, Livewire component id as fallback), so a
                    // later create page for the same URL never restores the previous pole's position.
                    const nonce = this.config.storageNonce
                        || this.$wire?.$id
                        || Math.random().toString(36).slice(2);

                    return [
                        'fieldops-structure-location',
                        nonce,
                        window.location.pathname,
                        window.location.search,
                    ].join(':');
                },

                readInitialCoords() {
                    const pinCoords = this.readPinCoords();

                    if (this.hasMeaningfulCoords(pinCoords)) {
                        return pinCoords;
                    }

                    const persisted = this.readPersistedCoords();

                    if (persisted) {
                        return persisted;
                    }

                    return pinCoords;
                },

                hasMeaningfulCoords(coords) {
                    const defaultLat = Number.parseFloat(this.config.defaultLat);
                    const defaultLng = Number.parseFloat(this.config.defaultLng);

                    return (
                        Number.isFinite(coords?.lat)
                        && Number.isFinite(coords?.lng)
                        && (coords.lat !== defaultLat || coords.lng !== defaultLng)
                    );
                },

                readPersistedCoords() {
                    try {
                        const raw = window.sessionStorage.getItem(this.storageKey);

                        if (! raw) {
                            return null;
                        }

                        const parsed = JSON.parse(raw);
                        const lat = Number.parseFloat(parsed?.lat);
                        const lng = Number.parseFloat(parsed?.lng);

                        if (! Number.isFinite(lat) || ! Number.isFinite(lng)) {
                            return null;
                        }

                        return { lat, lng };
                    } catch (error) {
                        return null;
                    }
                },

                persistCoords(lat, lng) {
                    try {
                        window.sessionStorage.setItem(this.storageKey, JSON.stringify({ lat, lng }));
                    } catch (error) {
                        // Ignore storage failures; the form still keeps the live inputs.
                    }
                },

                readPinCoords() {
                    const lat = this.parseValue(this.latInput?.value ?? this.currentPinCoords?.lat, this.config.defaultLat);
                    const lng = this.parseValue(this.lngInput?.value ?? this.currentPinCoords?.lng, this.config.defaultLng);

                    this.currentPinCoords = { lat, lng };

                    return { lat, lng };
                },

                readCenterCoords() {
                    const centerLat = this.parseValue(this.centerLatInput?.value ?? this.currentCenterCoords?.lat, NaN);
                    const centerLng = this.parseValue(this.centerLngInput?.value ?? this.currentCenterCoords?.lng, NaN);
                    const pinCoords = this.readPinCoords();
                    const defaultLat = Number.parseFloat(this.config.defaultLat);
                    const defaultLng = Number.parseFloat(this.config.defaultLng);

                    if (
                        Number.isFinite(centerLat)
                        && Number.isFinite(centerLng)
                        && (centerLat !== defaultLat || centerLng !== defaultLng)
                    ) {
                        this.currentCenterCoords = { lat: centerLat, lng: centerLng };
                        return { lat: centerLat, lng: centerLng };
                    }

                    return pinCoords;
                },

                parseValue(value, fallback) {
                    const parsed = Number.parseFloat(value);

                    return Number.isFinite(parsed) ? parsed : Number.parseFloat(fallback);
                },

                readVariant() {
                    return String(this.variantInput?.value ?? '').trim() || 'generic';
                },

                resolveVariantKey(variant) {
                    return (this.config.pinIcons || {})[variant] ? variant : 'generic';
                },

                buildMarkerIcon(L, variant) {
                    const icons = this.config.pinIcons || {};
                    const pin = icons[this.resolveVariantKey(variant)] ?? Object.values(icons)[0];

                    return L.icon({
                        iconUrl: pin.url,
                        iconSize: pin.size,
                        iconAnchor: pin.anchor,
                        popupAnchor: pin.popupAnchor,
                    });
                },

                syncMarkerVariant() {
                    const variant = this.resolveVariantKey(this.readVariant());

                    if (variant === this.currentVariant) {
                        return;
                    }

                    this.currentVariant = variant;

                    if (this.marker && window.L) {
                        this.marker.setIcon(this.buildMarkerIcon(window.L, variant));
                    }
                },

                syncExternalState(force = false) {
                    this.syncMarkerVariant();

                    const persisted = this.readPersistedCoords();
                    const livePin = this.readPinCoords();

                    if (persisted && this.needsPersistedCoords(livePin, persisted)) {
                        // Remember the key BEFORE syncFromLatLng() dispatches events that call back in here.
                        this.lastCenterKey = `${persisted.lat.toFixed(6)},${persisted.lng.toFixed(6)}`;
                        this.syncFromLatLng(persisted, true, true);
                        return;
                    }

                    const center = this.readCenterCoords();
                    const centerKey = `${center.lat.toFixed(6)},${center.lng.toFixed(6)}`;

                    if (force || centerKey !== this.lastCenterKey) {
                        // Remember the key BEFORE syncFromLatLng() dispatches events that call back in here.
                        this.lastCenterKey = centerKey;
                        this.syncFromLatLng(center, true, true);
                    }
                },

                needsPersistedCoords(livePin, persisted) {
                    const liveKey = `${Number.parseFloat(livePin.lat).toFixed(6)},${Number.parseFloat(livePin.lng).toFixed(6)}`;
                    const persistedKey = `${Number.parseFloat(persisted.lat).toFixed(6)},${Number.parseFloat(persisted.lng).toFixed(6)}`;

                    return liveKey !== persistedKey && ! this.hasMeaningfulCoords(livePin);
                },

                syncFromLatLng(latlng, moveMap = true, syncCenterFields = false) {
                    const lat = Number.parseFloat(latlng.lat).toFixed(6);
                    const lng = Number.parseFloat(latlng.lng).toFixed(6);
                    const parsedLat = Number.parseFloat(lat);
                    const parsedLng = Number.parseFloat(lng);

                    this.currentPinCoords = { lat: parsedLat, lng: parsedLng };
                    this.coordsLabel = `${lat}, ${lng}`;

                    this.dispatchingStateEvents = true;

                    try {
                        if (this.latInput) {
                            this.latInput.value = lat;
                            this.latInput.dispatchEvent(new Event('input', { bubbles: true }));
                            this.latInput.dispatchEvent(new Event('change', { bubbles: true }));
                        }

                        if (this.lngInput) {
                            this.lngInput.value = lng;
                            this.lngInput.dispatchEvent(new Event('input', { bubbles: true }));
                            this.lngInput.dispatchEvent(new Event('change', { bubbles: true }));
                        }

                        if (syncCenterFields) {
                            if (this.centerLatInput) {
                                this.centerLatInput.value = lat;
                                this.centerLatInput.dispatchEvent(new Event('input', { bubbles: true }));
                                this.centerLatInput.dispatchEvent(new Event('change', { bubbles: true }));
                            }

                            if (this.centerLngInput) {
                                this.centerLngInput.value = lng;
                                this.centerLngInput.dispatchEvent(new Event('input', { bubbles: true }));
                                this.centerLngInput.dispatchEvent(new Event('change', { bubbles: true }));
                            }

                            this.currentCenterCoords = { lat: parsedLat, lng: parsedLng };
                        }
                    } finally {
                        this.dispatchingStateEvents = false;
                    }

                    if (! this.map || ! this.marker) {
                        return;
                    }

                    const position = [parsedLat, parsedLng];
                    this.marker.setLatLng(position);

                    if (moveMap) {
                        this.map.setView(position, this.map.getZoom(), { animate: true });
                    }
                },

        }));
        })();
            </script>
    @endscript

    <div class="fieldops-structure-location-picker__header">
        <div>
            <div class="fieldops-structure-location-picker__eyebrow">{{ __('fieldops::resource.structures.map.section_label') }}</div>
            <div class="fieldops-structure-location-picker__title">{{ __('fieldops::resource.structures.map.title') }}</div>
            <div class="fieldops-structure-location-picker__description">
                {{ __('fieldops::resource.structures.map.description') }}
            </div>
        </div>

        <div class="fieldops-structure-location-picker__coords">
            <div class="fieldops-structure-location-picker__coords-pill" x-text="coordsLabel"></div>
            <div class="fieldops-structure-location-picker__hint">
                <template x-if="terrainLabel">
                    <span>{{ __('fieldops::resource.structures.map.starting_from') }} <span x-text="terrainLabel"></span>.</span>
                </template>
                <template x-if="! terrainLabel">
                    <span>{{ __('fieldops::resource.structures.map.default_center') }}</span>
                </template>
            </div>
        </div>
    </div>

    <div x-ref="map" class="fieldops-structure-location-picker__map"></div>

    <div class="fieldops-structure-location-picker__footer">
        <span>{{ __('fieldops::resource.structures.map.footer_sync') }}</span>
        <span>{{ __('fieldops::resource.structures.map.footer_move') }}</span>
    </div>
</div>
