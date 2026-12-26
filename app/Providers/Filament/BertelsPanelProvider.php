<?php

namespace App\Providers\Filament;

use App\Filament\Bertels\Magazijn\Pages\CafcaSyncPage;
use App\Filament\Bertels\Magazijn\Pages\MagazijnDocumentation;
use App\Filament\Bertels\Magazijn\Pages\ZonesPage;
use App\Filament\Bertels\Magazijn\Resources\ArchiveResource;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource;
use App\Filament\Bertels\Magazijn\Resources\ProductSuggestionResource;
use App\Filament\Bertels\Magazijn\Resources\StockResource;
use App\Filament\Bertels\Resources\KnxStaff\KnxStaffResource;
use App\Filament\Bertels\Resources\Users\BertelsUserResource;
use App\Filament\Guides\Ets6ProjectArchiveGuide;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Modules\Core\Filament\Auth\EmailAuthenticationWithBrand;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\View\PanelsRenderHook;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Modules\Core\Filament\Pages\Auth\Login;
use Modules\Core\Filament\Pages\Auth\RequestPasswordReset;
use Modules\Core\Filament\Pages\Auth\ResetPassword;
use Modules\Core\Http\Middleware\AssignCorrelationId;
use Modules\Core\Http\Middleware\BrowserLocaleMiddleware;
use Modules\Core\Http\Middleware\EnsurePasswordIsSet;
use Modules\Core\Http\Middleware\ResolveOrganizationContext;
use Modules\Core\Http\Middleware\UpdateUserActivity;

/**
 * F1/P6 spike (CLA-549) — docs/ai/adr-multi-organization.md.
 *
 * Deliberately minimal: no resources, pages or widgets of its own. Its only
 * job is to prove the technical assumptions the ADR flags as unverified
 * before building anything real on top — a second Filament panel sharing the
 * same auth guard/session as `admin` (D1: the org boundary lives in the URL,
 * not the session), the same Azure login page/callback without touching
 * MicrosoftAuthController, and Filament's own per-panel authorization hook
 * (see Modules\Core\Models\User::canAccessPanel()) rather than a bespoke
 * middleware duplicating EnsurePanelAccess's Claesen role allowlist.
 *
 * Not `->default()` and not registered in EnsurePanelAccess's allowlist —
 * `User::canAccessPanel()` is what actually gates this panel to super_admin
 * only, since no real Bertels user exists yet (ADR D10, "regla de hierro").
 *
 * Rollback (per the ADR's own P6 row): remove this class from
 * bootstrap/providers.php.
 */
class BertelsPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('bertels')
            ->path('bertels')
            ->login(Login::class)
            // CLA-603: same mockup forgot/reset screens as `admin`, and the same
            // project-owned reset mechanism behind them.
            ->passwordReset(RequestPasswordReset::class, ResetPassword::class)
            // CLA-464 (ADR D8), widened by CLA-684 — same MFA configuration
            // as `admin`, see its provider for the full rationale: every
            // session not signed in through Microsoft must have a second
            // factor, whatever the role (super_admin and, since CLA-611, any
            // active user of the site's owning organization reach this panel).
            ->multiFactorAuthentication([
                AppAuthentication::make(),
                EmailAuthenticationWithBrand::make(),
            ])
            ->multiFactorAuthenticationRequiredMiddlewareName(\Modules\Core\Http\Middleware\EnsureLocalPasswordMultiFactorAuthenticationIsEnabled::class)
            // CLA-761: the Bertels bell, listing only this panel's notifications (see the component).
            ->databaseNotifications(livewireComponent: \App\Livewire\DatabaseNotificationsPerPanel::class)
            ->databaseNotificationsPolling('30s')
            ->requiresMultiFactorAuthentication()
            ->colors([
                'primary' => Color::hex('#EE7203'), // Electro Bertels orange
                // KNX-87 A1: explicit scale. Color::hex('#121212') generated a washed mid-grey for cards.
                'gray' => [
                    50 => '#f7f6f5', 100 => '#eeedeb', 200 => '#e8e6e3', 300 => '#cfccc7',
                    400 => '#a6a49f', 500 => '#6f6f74', 600 => '#55555a', 700 => '#3a3a3d',
                    800 => '#262628', 900 => '#202022', 950 => '#18181a',
                ],
                'danger' => Color::Red,
                'success' => Color::Green,
                'warning' => Color::Amber,
                'info' => Color::hex('#EE7203'),
            ])
            // Real browser verification (2026-09-18) found bertels-brand-logo-light.jpg
            // (265x360, a tall stacked icon+wordmark lockup) nearly illegible at any
            // topbar-sized height — the wordmark below the icon gets crushed. The
            // dark-mode wordmark (1774x887, a wide horizontal lockup) has no light-mode
            // equivalent among the assets handed over for this spike, so light mode
            // uses the square icon-only mark instead (472x452, same file as the
            // favicon) rather than stretching a badly-fitted asset.
            ->font('Outfit')
            ->brandName('Electro Bertels')
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn (): string => view('core::filament.organization-indicator')->render(),
            )
            ->brandLogo(asset('img/bertels-favicon.jpg'))
            ->darkModeBrandLogo(asset('img/bertels-brand-logo-dark.png'))
            ->brandLogoHeight('3rem')
            // Sidebar redesign (odd/tasks/bertels-sidebar.reference.html, KNX-87): collapsible on
            // desktop like `admin` (20rem open, 4.5rem collapsed). Only the COLOURS and the collapsed
            // details are Bertels' own: they live in plain <style> blocks (this panel has no Vite
            // theme, so Tailwind utilities are not available here — see DESIGN.md) registered on
            // this panel only. Dimensions and typography are the shared panel layout, so switching
            // panels causes no visual jump.
            ->sidebarCollapsibleOnDesktop()
            ->collapsibleNavigationGroups()
            // No NavigationGroup carries an icon on purpose: with a group icon Filament strips every
            // item's icon when the sidebar is collapsible, and collapsed each page must show its own
            // icon (with tooltip), like Claesen's Content & Website (CLA-808).
            ->navigationGroups([
                // KNX-87 A4: one section, like Claesen (CLA-808): Publishing, Content, Site settings
                // and Inbox are nested parents inside it (WebsiteCluster::getNavigationItems()).
                NavigationGroup::make('Content & Website')
                    ->label(fn () => __('navigation.groups.content_website')),
                // CLA-704 S10: same group and label as the Claesen panel. The Users item keeps its icon.
                NavigationGroup::make('User Management')
                    ->label(fn () => __('navigation.groups.user_management'))
                    ->collapsed(),
                // KNX-78: the warehouse section (Modules/Magazijn).
                NavigationGroup::make('Magazijn')
                    ->label(fn () => __('navigation.groups.magazijn')),
                Ets6ProjectArchiveGuide::panelNavigationGroup()->collapsed(),
                // CLA-720: in-app module guides, same group as the Claesen panel.
                \App\Filament\Documentation\ModuleDocumentationPage::panelNavigationGroup()->collapsed(),
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => view('filament.bertels.sidebar-theme')->render(),
            )
            // CLA-643: compact sidebar density, shared with the admin panel (DESIGN.md).
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => view('filament.shared.sidebar-density')->render(),
            )
            // KNX-87 A2: palette tokens, tables, buttons and badges (dark mode is the approved one).
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => view('filament.bertels.content-theme')->render(),
            )
            // Page-header spacing the Claesen Vite theme gives the shared header override (bertels has no theme).
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => view('filament.bertels.layout-theme')->render(),
            )
            // MAG-25 S6: drag the edge of a column header to resize it (Bertels tables only; CSS + plain JS, scoped to this panel).
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => view('filament.bertels.resizable-columns')->render(),
            )
            // CLA-868: reload the page when a Livewire request meets the deploy's 503 page.
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => view('filament.shared.maintenance-reload')->render(),
            )
            ->favicon(asset('img/bertels-favicon.jpg'))
            // No discoverResources/Pages/Widgets on purpose — F3/F4 give
            // Bertels its own resources once P5 enforcement exists.
            // CLA-598: the Website cluster (projects, leads, announcements, site settings)
            // is the only cluster under app/Filament/Clusters; every resource in it is
            // scoped to the panel's own site (App\Filament\Concerns\ScopedToPanelSite).
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\\Filament\\Clusters')
            // CLA-704: the only resource registered by hand — the panel still discovers nothing else.
            ->resources([
                BertelsUserResource::class,
                // KNX-75: the KNX staff (knx_employees), same group, no delete.
                KnxStaffResource::class,
                // KNX-78: the counted warehouse stock (Modules/Magazijn), read only.
                StockResource::class,
                // KNX-82: the archived Inventaris sheets (Modules/Magazijn), read only.
                ArchiveResource::class,
                // MAG-11: products that are not in CAFCA yet (Modules/Magazijn): list, close, export.
                CandidateResource::class,
                ProductSuggestionResource::class,
            ])
            ->pages([
                Dashboard::class,
                // Guides & Procedures: same page as the admin panel, in the Bertels skin.
                Ets6ProjectArchiveGuide::class,
                // CLA-720: the Website guide, registered by hand because this panel discovers no
                // module pages. The same page the admin panel discovers in Modules/Website.
                \Modules\Website\Filament\Pages\WebsiteDocumentation::class,
                // CLA-735: the guide to the Bertels user screens, on this panel only.
                \App\Filament\Bertels\Pages\BertelsUsersDocumentation::class,
                // KNX-78: the CAFCA sync status page and the Magazijn guide (classes live in app/Filament/Bertels/Magazijn).
                CafcaSyncPage::class,
                MagazijnDocumentation::class,
                // MAG-24: the zones of the warehouse (CAFCA + own), their claims and progress.
                ZonesPage::class,
            ])
            ->widgets([])
            // F1/P4+P6 (CLA-460 cont.): the same audited switch back to
            // Claesen. Always visible here — only super_admin can reach this
            // panel at all (User::canAccessPanel()) — kept as an explicit
            // ->visible() anyway for defense in depth / symmetry with admin.
            ->navigationItems([
                // CLA-602 (Fase 1 de la app KNX): punto de entrada deliberadamente
                // fuera del shell de Filament — abre en pestaña nueva una vista
                // standalone (Modules\Core\Http\Controllers\KnxLandingController)
                // con la identidad visual propia de electrobertels.md, no la de
                // este panel. Sin ->visible() propio: todo usuario que llega a
                // este panel ya pasó el mismo canAccessPanel('bertels') que la
                // ruta vuelve a exigir, así que sería una segunda comprobación
                // redundante (a diferencia del ítem de abajo, cuyo destino es
                // OTRO panel con una regla de acceso distinta).
                NavigationItem::make(fn () => __('navigation.knx'))
                    ->url(fn () => route('bertels.knx'))
                    ->icon('heroicon-o-bolt')
                    ->openUrlInNewTab()
                    // CLA-611: el panel ya no es solo super_admin —también entran los
                    // usuarios de la organización del cliente, a aprobar sus páginas—,
                    // así que «puede entrar al panel» dejó de implicar «es de la casa».
                    // Sin esto, el cliente vería la entrada a una app de personal. La
                    // ruta vuelve a comprobarlo; aquí solo se evita ofrecérsela.
                    ->visible(fn (): bool => (bool) config('knx.enabled') && (bool) auth()->user()?->canOpenKnxOffice()),
                // CLA-644: switching panels lives in the company selector in the topbar.
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                BrowserLocaleMiddleware::class,
                EnsurePasswordIsSet::class,
                // Deliberately no EnsurePanelAccess here — that middleware's
                // allowlist is Claesen's role list. User::canAccessPanel()
                // already gates this panel to super_admin via Filament's own
                // Authenticate middleware (authMiddleware, below).
                // F2/CLA-465 real fix, found while building it: this panel
                // builds its OWN explicit middleware list rather than the
                // 'web' group alias, so bootstrap/app.php's
                // $middleware->web(append: [...]) NEVER reached this panel's
                // routes — confirmed with a real request (Cache::has() proof
                // for UpdateUserActivity's own side effect returned false
                // before this fix). AssignCorrelationId/UpdateUserActivity/
                // ResolveOrganizationContext all belong here explicitly.
                AssignCorrelationId::class,
                UpdateUserActivity::class,
                ResolveOrganizationContext::class,
                \Modules\Core\Http\Middleware\EnsureUserBelongsToPanelSite::class,
                // KNX-84: warehouse_worker (alone) is the Magazijn app's role, not a panel one.
                \App\Filament\Bertels\Http\Middleware\RefuseWarehouseWorkerOnly::class,
            ])
            ->persistentMiddleware([
                \Modules\Core\Http\Middleware\EnsureUserBelongsToPanelSite::class,
                \App\Filament\Bertels\Http\Middleware\RefuseWarehouseWorkerOnly::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->spa()
            // The audited panel switch is a redirect into the other panel. As a Livewire navigate the
            // old <head> is merged, not replaced, so the other panel's theme CSS leaks across.
            ->spaUrlExceptions(['*/switch-panel/*']);
    }
}
