{{--
    Override de la vista del sidebar de Filament (WU-S1b del rediseño del backoffice).

    Se mantiene por **tres** desviaciones deliberadas del vendor
    (`vendor/filament/filament/resources/views/components/sidebar/item.blade.php`). Si al
    actualizar Filament el menú vuelve a mostrar dos niveles, ítems sin icono o puntos en vez de
    iconos, es que una de estas tres se perdió — re-aplicarlas sobre la vista nueva:

    1. La recursión pasa `:child-items`, sin lo cual Filament **no baja un segundo nivel** y el
       menú de tres niveles («Website › grupo › página») pierde las páginas: quedarían
       inalcanzables desde el menú. Hay un test que lo vigila.
    2. Un ítem con icono **siempre** lo dibuja. El vendor lo condiciona a `! $subGrouped` o a que
       el sidebar sea colapsable en desktop, y en este panel no lo es: los ítems anidados
       quedaban sin icono y sin estar en el DOM.
    3. El marcador de árbol (`fi-sidebar-item-grouped-border`, línea + punto) va **antes** del
       icono y se dibuja en toda hoja anidada (`$subGrouped`), tenga icono o no: hoja = punto +
       icono + texto (CLA-808, imagen de referencia del usuario). Un ítem de primer nivel con icono
       (Publishing, Apps…) lleva sólo el icono; uno sin icono (Workforce…) sólo el marcador.

    4. KNX-87 A3: sólo en el panel `bertels`, un punto de aviso (`bertels-sidebar-badge-dot`) junto al
       icono cuando el menú está recogido y el ítem tiene badge, y el número en el `aria-label` del
       enlace recogido. El badge normal ya se oculta con `x-show`. Claesen no cambia.

       Además, un ítem de primer nivel sin icono (las guías de módulo) usa `heroicon-o-document-text`
       en Bertels, para que recogido todas las páginas muestren su icono.

    Contexto completo: `odd/tasks/publish-to-live-website.md`, slice S1.

    Base: Filament 5.10.3. Esta copia salió de 5.7 y quedó desfasada: desde 5.10 Filament pasa el
    texto como prop `label` (`:label="$item->getLabel()"`), no como slot. Sin declarar `label` en
    `@props`, el valor caía en `$attributes` (`<li label="…">`) y el `<span
    class="fi-sidebar-item-label">` salía **vacío** en los dos paneles. Se re-basó sobre la vista
    5.10: `label` en `@props`, `$tooltip`/`$labelText`, `{{ $label ?? $slot }}`, el `x-on:click` con
    `$store.sidebar.isMobile`, el tooltip `filamentSidebarTooltip`, y `:label` (no slot) en la
    recursión. Al actualizar Filament, volver a comparar con la vista del vendor; hay un test que
    falla si algún ítem sale sin texto.
--}}

@props([
    'active' => false,
    'activeChildItems' => false,
    'activeIcon' => null,
    'badge' => null,
    'badgeColor' => null,
    'badgeTooltip' => null,
    'childItems' => [],
    'first' => false,
    'grouped' => false,
    'icon' => null,
    'label' => null,
    'last' => false,
    'shouldOpenUrlInNewTab' => false,
    'sidebarCollapsible' => true,
    'subGrouped' => false,
    'subNavigation' => false,
    'url',
])

@php
    use Illuminate\Contracts\Support\Htmlable;

    $sidebarCollapsible = $sidebarCollapsible && filament()->isSidebarCollapsibleOnDesktop();
    $tooltip = $label ?? $slot;
    $labelText = ($tooltip instanceof Htmlable) ? trim(html_entity_decode(strip_tags($tooltip->toHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : $tooltip;
    // KNX-87 A3: Bertels marks pending items with a dot when collapsed, and announces the number.
    // Collapsed, every Bertels page shows its own icon: an item without one (the module guides) falls back to a document.
    $icon = (blank($icon) && (! $subGrouped) && filament()->getCurrentPanel()?->getId() === 'bertels') ? 'heroicon-o-document-text' : $icon;
    $showCollapsedDot = filled($badge) && filament()->getCurrentPanel()?->getId() === 'bertels';
    $ariaLabelText = $showCollapsedDot ? ((string) $labelText) . ' (' . $badge . ')' : $labelText;
@endphp

<li
    {{
        $attributes->class([
            'fi-sidebar-item',
            'fi-active' => $active,
            'fi-sidebar-item-has-active-child-items' => $activeChildItems,
            'fi-sidebar-item-has-url' => filled($url),
            {{-- Without a URL but with children it is a heading (Website › Publishing,
                 Content, Site settings, Inbox), not a link: the admin theme styles it
                 differently so nobody tries to click it. --}}
            'fi-sidebar-item-header' => blank($url) && filled($childItems),
        ])
    }}
>
    <a
        {{ \Filament\Support\generate_href_html($url, $shouldOpenUrlInNewTab) }}
        @if (blank($url) && filled($childItems))
            aria-disabled="true"
        @endif
        @if ($active)
            aria-current="page"
        @endif
        x-on:click="$store.sidebar.isMobile && $store.sidebar.close()"
        @if ($sidebarCollapsible && (! $subNavigation))
            x-bind:aria-label="$store.sidebar.isOpen ? null : @js($ariaLabelText)"
            x-data="filamentSidebarTooltip"
            x-tooltip="
                getTooltip({
                    content: @js(($tooltip instanceof Htmlable) ? $tooltip->toHtml() : $tooltip),
                    allowHTML: @js($tooltip instanceof Htmlable),
                })
            "
        @endif
        class="fi-sidebar-item-btn"
    >
        {{-- CLA-808: el marcador va primero, para que la hoja se lea «punto · icono · texto». --}}
        @if ((blank($icon) && $grouped) || $subGrouped)
            <div
                @if (filled($icon) && $subGrouped && $sidebarCollapsible && (! $subNavigation))
                    x-show="$store.sidebar.isOpen"
                @endif
                class="fi-sidebar-item-grouped-border"
            >
                @if (! $first)
                    <div
                        class="fi-sidebar-item-grouped-border-part-not-first"
                    ></div>
                @endif

                @if (! $last)
                    <div
                        class="fi-sidebar-item-grouped-border-part-not-last"
                    ></div>
                @endif

                <div class="fi-sidebar-item-grouped-border-part"></div>
            </div>
        @endif

        {{--
            WU-S1b: si el ítem TIENE icono, se dibuja. La vista del vendor lo condiciona a
            `! $subGrouped` o a que el sidebar sea colapsable en desktop, y en este panel no lo es:
            los ítems anidados quedaban sin icono **y sin estar en el DOM**. El usuario pidió
            conservar la iconografía que las pantallas ya tenían, así que acá el único requisito es
            que haya icono.
        --}}
        @if (filled($icon))
            @if ($showCollapsedDot && $sidebarCollapsible && (! $subNavigation))
                <span
                    x-show="! $store.sidebar.isOpen"
                    aria-hidden="true"
                    class="bertels-sidebar-badge-dot"
                ></span>
            @endif

            {{
                \Filament\Support\generate_icon_html(($active && $activeIcon) ? $activeIcon : $icon, attributes: (new \Filament\Support\View\ComponentAttributeBag([
                    // WU-S1b: el icono se ve **siempre**, también con el sidebar abierto.
                    //
                    // La vista del vendor hace lo contrario: con un ítem sub-agrupado deja el
                    // icono oculto mientras el sidebar está abierto y dibuja un **punto** en su
                    // lugar, y sólo muestra el icono con el sidebar colapsado. El usuario pidió
                    // conservar la iconografía que las pantallas ya tenían, así que acá manda el
                    // icono; en las hojas anidadas va junto al punto (CLA-808, ver arriba).
                    'x-show' => false,
                ]))->class(['fi-sidebar-item-icon']), size: \Filament\Support\Enums\IconSize::Large)
            }}
        @endif

        <span
            @if ($sidebarCollapsible && (! $subNavigation))
                x-show="$store.sidebar.isOpen"
                x-transition:enter="fi-transition-enter"
                x-transition:enter-start="fi-transition-enter-start"
                x-transition:enter-end="fi-transition-enter-end"
            @endif
            class="fi-sidebar-item-label"
        >
            {{ $label ?? $slot }}
        </span>

        @if (filled($badge))
            <span
                @if ($sidebarCollapsible && (! $subNavigation))
                    x-show="$store.sidebar.isOpen"
                    x-transition:enter="fi-transition-enter"
                    x-transition:enter-start="fi-transition-enter-start"
                    x-transition:enter-end="fi-transition-enter-end"
                @endif
                class="fi-sidebar-item-badge-ctn"
            >
                <x-filament::badge
                    :color="$badgeColor"
                    :tooltip="$badgeTooltip"
                >
                    {{ $badge }}
                </x-filament::badge>
            </span>
        @endif
    </a>

    @if ($childItems && (blank($url) || $active || $activeChildItems))
        <ul class="fi-sidebar-sub-group-items">
            @foreach ($childItems as $childItem)
                @php
                    $isChildItemChildItemsActive = $childItem->isChildItemsActive();
                    $isChildActive = (! $isChildItemChildItemsActive) && $childItem->isActive();
                    $childItemActiveIcon = $childItem->getActiveIcon();
                    $childItemBadge = $childItem->getBadge();
                    $childItemBadgeColor = $childItem->getBadgeColor($childItemBadge);
                    $childItemBadgeTooltip = $childItem->getBadgeTooltip($childItemBadge);
                    $childItemIcon = $childItem->getIcon();
                    $shouldChildItemOpenUrlInNewTab = $childItem->shouldOpenUrlInNewTab();
                    $childItemUrl = $childItem->getUrl();
                    $childItemExtraAttributes = $childItem->getExtraAttributeBag();
                @endphp

                <x-filament-panels::sidebar.item
                    :active="$isChildActive"
                    :active-child-items="$isChildItemChildItemsActive"
                    :active-icon="$childItemActiveIcon"
                    :badge="$childItemBadge"
                    :badge-color="$childItemBadgeColor"
                    :badge-tooltip="$childItemBadgeTooltip"
                    {{--
                        WU-S1b: UNICA línea cambiada respecto de la vista del vendor.

                        Sin `:child-items`, la recursión **no baja un segundo nivel**: Filament
                        renderiza hijos de hijos nunca, así que un menú de tres niveles
                        («Website › grupo › página», que es lo que pide el prototipo aprobado) no se
                        podía dibujar. La alternativa era aplanar el menú y perder los cuatro
                        grupos. La sobreescritura se mantiene por eso, y si al actualizar Filament
                        el menú vuelve a mostrar sólo dos niveles, es esto lo que se perdió.
                    --}}
                    :child-items="$childItem->getChildItems()"
                    :first="$loop->first"
                    grouped
                    :icon="$childItemIcon"
                    :label="$childItem->getLabel()"
                    :last="$loop->last"
                    :should-open-url-in-new-tab="$shouldChildItemOpenUrlInNewTab"
                    sub-grouped
                    :sub-navigation="$subNavigation"
                    :url="$childItemUrl"
                    :attributes="\Filament\Support\prepare_inherited_attributes($childItemExtraAttributes)"
                />
            @endforeach
        </ul>
    @endif
</li>
