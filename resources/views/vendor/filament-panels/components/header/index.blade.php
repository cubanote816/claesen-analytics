@props([
    'actions' => [],
    'actionsAlignment' => null,
    'breadcrumbs' => [],
    'heading' => null,
    'subheading' => null,
])

@php
    use Filament\Actions\Action;
    use Filament\Actions\ActionGroup;
    use Filament\Support\Facades\FilamentView;
    use Filament\View\PanelsRenderHook;

    use function Filament\Support\is_slot_empty;

    $getVisibleActionNames = function (array $actions) use (&$getVisibleActionNames): array {
        return array_map(
            fn ($action) => $action->isVisible()
                ? ($action instanceof ActionGroup ? $getVisibleActionNames($action->getActions()) : ($action instanceof Action ? $action->getName() : true))
                : null,
            $actions,
        );
    };
@endphp

{{--
    Local override of vendor/filament/filament/resources/views/components/header/index.blade.php
    (same vendor-view-override convention as components/breadcrumbs.blade.php next to this file).

    Base: Filament 5.12.3 (CLA-754). Re-based from a rewrite that had lagged behind 5.10.3: it lacked
    `@capture`, the `fi-header-has-*` classes and the PAGE_HEADER_HEADING_* hooks. When Filament is
    updated, diff this file against the vendor view again; a test (tests/Feature/FilamentOverridesCharacterizationTest.php) pins the markup.

    The ONE deviation from the vendor view: the breadcrumb.

    Filament's default puts the breadcrumb inside the same flex row as the heading and the
    header action buttons (.fi-header is flex-row + justify-between, breadcrumb lives in the
    left-hand div alongside the heading). On a page with several header actions (buttons like
    "Open in frame" / "Schedule maintenance" / "Replace luminaire" / "Edit"), that squeezes the
    breadcrumb into a fraction of the row's width, forcing it to wrap sooner than it needs to.

    Pulled the breadcrumb out to its own full-width row above everything else instead (the
    `claesen-page-header-wrap` / `claesen-page-header-breadcrumbs` wrapper, see theme.css) — the
    heading/subheading + action buttons keep Filament's original flex-row layout below it. Because
    the breadcrumb is not inside <header>, the vendor `fi-header-has-breadcrumbs` class is not
    emitted: it would style a header that no longer contains one. Everything else (the
    `fi-header-has-subheading` class, the heading/actions hooks, the header-actions `wire:key`) is the
    vendor's.
--}}

<div class="claesen-page-header-wrap">
    @if ($breadcrumbs)
        <div class="claesen-page-header-breadcrumbs">
            <x-filament::breadcrumbs :breadcrumbs="$breadcrumbs" />
        </div>
    @endif

    <header
        {{
            $attributes->class([
                'fi-header',
                'fi-header-has-subheading' => filled($subheading),
            ])
        }}
    >
        @capture($headingContent)
            {{ FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_HEADING_BEFORE, scopes: $this->getRenderHookScopes()) }}

            @if (filled($heading))
                <h1 class="fi-header-heading">
                    {{ $heading }}
                </h1>
            @endif

            {{ FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_HEADING_AFTER, scopes: $this->getRenderHookScopes()) }}

            @if (filled($subheading))
                <p class="fi-header-subheading">
                    {{ $subheading }}
                </p>
            @endif
        @endcapture

        @php
            $headingContent = $headingContent();
        @endphp

        @if (! is_slot_empty($headingContent))
            <div>{{ $headingContent }}</div>
        @else
            {{ $headingContent }}
        @endif

        @php
            $beforeActions = FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_BEFORE, scopes: $this->getRenderHookScopes());
            $afterActions = FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, scopes: $this->getRenderHookScopes());
        @endphp

        @capture($actionsContent)
            {{ $beforeActions }}

            @if ($actions)
                <x-filament::actions
                    :actions="$actions"
                    :alignment="$actionsAlignment"
                    :wire:key="is_array($actions) ? $this->getId() . '.header-actions.' . md5(serialize($getVisibleActionNames($actions))) : null"
                />
            @endif

            {{ $afterActions }}
        @endcapture

        @php
            $actionsContent = $actionsContent();
        @endphp

        @if (! is_slot_empty($actionsContent))
            <div class="fi-header-actions-ctn">
                {{ $actionsContent }}
            </div>
        @else
            {{ $actionsContent }}
        @endif
    </header>
</div>
