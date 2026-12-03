<?php

declare(strict_types=1);

namespace App\Support\Documentation\Rag;

use App\Filament\Documentation\ModuleDocumentationPage;
use App\Support\Documentation\ModuleGuide;
use DOMDocument;
use DOMElement;
use DOMNode;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Support\Facades\Auth;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use RuntimeException;
use Spatie\Permission\Models\Role;

/**
 * CLA-726: the in-app user guides as RAG chunks — one per anchored section (## or ###), in every
 * locale a guide has. The contract is documented in docs/rag/README.md. Output order and content
 * depend only on the guides, the translations, the access rules and the commit given.
 */
final class GuideChunks
{
    /** Every role a panel user can hold; access lists the ones each guide page lets in. */
    public const ROLES = [
        'super_admin', 'admin', 'project_manager', 'financial_manager', 'hr_manager', 'viewer', 'technician', 'client',
    ];

    /** @return list<array<string, mixed>> chunks sorted by id */
    public static function all(string $commit): array
    {
        $chunks = [];
        foreach (self::guidePages() as $module => $pages) {
            $directory = ModuleGuide::directoryFor($module);
            $urls = self::pageUrls($pages);
            $access = self::access($pages);

            foreach (ModuleGuide::locales($directory) as $locale) {
                $guide = ModuleGuide::render($directory, $locale);
                if ($guide->missingKeys !== []) {
                    throw new RuntimeException("Guide {$module} ({$locale}) has unresolved keys: ".implode(', ', $guide->missingKeys));
                }

                foreach (self::sections($guide->html, $guide->title) as $section) {
                    $id = "{$module}:{$locale}:{$section['anchor']}";
                    $anchoredUrls = array_map(fn (string $url): string => $url.'#'.$section['anchor'], $urls);

                    $chunks[$id] = [
                        'id' => $id,
                        'module' => $module,
                        'locale' => $locale,
                        'title' => $guide->title,
                        'heading_path' => $section['heading_path'],
                        'text' => $section['text'],
                        'url' => $anchoredUrls['admin'] ?? reset($anchoredUrls),
                        'urls' => $anchoredUrls,
                        'audience' => 'end-user',
                        'access' => $access,
                        'source_path' => self::relative($directory.'/'.$locale.'.md'),
                        'content_hash' => hash('sha256', $section['text']),
                        'commit' => $commit,
                    ];
                }
            }
        }

        ksort($chunks, SORT_STRING);

        return array_values($chunks);
    }

    /**
     * Guide modules and the documentation page each panel registers for them.
     *
     * @return array<string, array<string, class-string<ModuleDocumentationPage>>> module => panel id => page
     */
    public static function guidePages(): array
    {
        $pages = [];
        foreach (Filament::getPanels() as $panel) {
            foreach ($panel->getPages() as $page) {
                if (is_subclass_of($page, ModuleDocumentationPage::class)) {
                    $pages[$page::module()][$panel->getId()] = $page;
                }
            }
        }

        foreach (glob(base_path('Modules/*/docs/user-guide'), GLOB_ONLYDIR) ?: [] as $directory) {
            $module = basename(dirname($directory, 2));
            if (! isset($pages[$module])) {
                throw new RuntimeException("Guide {$module} has no documentation page on any panel.");
            }
        }

        ksort($pages, SORT_STRING);

        return array_map(function (array $byPanel): array {
            ksort($byPanel, SORT_STRING);

            return $byPanel;
        }, $pages);
    }

    /**
     * @param  array<string, class-string<ModuleDocumentationPage>>  $pages
     * @return array<string, string> panel id => page path
     */
    private static function pageUrls(array $pages): array
    {
        $urls = [];
        foreach ($pages as $panelId => $page) {
            $path = trim(Filament::getPanel($panelId)->getPath(), '/');
            $urls[$panelId] = '/'.ltrim($path.'/'.$page::getSlug(), '/');
        }

        return $urls;
    }

    /**
     * Who can open the guide on each panel, as a rule a retriever can apply to a user holding any
     * set of roles: at least one `allow` role and no `deny` role. Users can hold several roles and
     * some roles take access away (client, technician on some pages), so single roles are not
     * enough: the rule is derived from single roles and pairs, then checked against every subset
     * of ROLES, and the export fails when the rule cannot express what the pages decide.
     *
     * Each answer comes from the three gates a request passes — hasPanelAccess() (EnsurePanelAccess
     * on the admin panel; also applied on bertels, which is stricter than the bertels panel itself),
     * the panel's canAccessPanel() and the page's canAccess() — for an unsaved, active user of the
     * panel's organization. Nothing is written to the database.
     *
     * @param  array<string, class-string<ModuleDocumentationPage>>  $pages
     * @return array<string, array{allow: list<string>, deny: list<string>}> panel id => rule
     */
    private static function access(array $pages): array
    {
        $previousPanel = Filament::getCurrentPanel();
        $previousUser = Auth::user();
        $roles = self::roleModels();
        $access = [];

        try {
            foreach ($pages as $panelId => $page) {
                $panel = Filament::getPanel($panelId);
                Filament::setCurrentPanel($panel);
                $organizationId = self::organizationFor($panelId);
                $opens = fn (array $held): bool => self::canOpen($panel, $page, $organizationId, $roles, $held);

                $allow = array_values(array_filter(self::ROLES, fn (string $role): bool => $opens([$role])));
                $deny = array_values(array_filter(
                    array_diff(self::ROLES, $allow),
                    fn (string $role): bool => array_filter($allow, fn (string $allowed): bool => ! $opens([$allowed, $role])) !== [],
                ));

                self::assertRuleHolds($page, $panelId, $allow, $deny, $opens);
                $access[$panelId] = ['allow' => $allow, 'deny' => $deny];
            }
        } finally {
            Filament::setCurrentPanel($previousPanel);
            $previousUser ? Auth::setUser($previousUser) : Auth::forgetUser();
        }

        return $access;
    }

    /**
     * @param  list<string>  $allow
     * @param  list<string>  $deny
     * @param  \Closure(list<string>): bool  $opens
     */
    private static function assertRuleHolds(string $page, string $panelId, array $allow, array $deny, \Closure $opens): void
    {
        $count = count(self::ROLES);
        for ($mask = 0; $mask < (1 << $count); $mask++) {
            $held = array_values(array_filter(self::ROLES, fn (string $role, int $i): bool => (bool) ($mask & (1 << $i)), ARRAY_FILTER_USE_BOTH));
            $byRule = array_intersect($held, $allow) !== [] && array_intersect($held, $deny) === [];

            if ($byRule !== $opens($held)) {
                throw new RuntimeException(sprintf(
                    '%s on %s: roles [%s] %s the page, but the allow/deny rule says otherwise.',
                    $page, $panelId, implode(', ', $held), $byRule ? 'cannot open' : 'can open',
                ));
            }
        }
    }

    /** @return array<string, Role> every role of ROLES, as stored */
    private static function roleModels(): array
    {
        $roles = Role::query()->where('guard_name', 'web')->whereIn('name', self::ROLES)->get()->keyBy('name')->all();
        $missing = array_diff(self::ROLES, array_keys($roles));
        if ($missing !== []) {
            throw new RuntimeException('These roles do not exist, so access cannot be computed: '.implode(', ', $missing));
        }

        return $roles;
    }

    private static function organizationFor(string $panelId): int
    {
        $organizationId = $panelId === 'admin'
            ? Organization::claesenId()
            : Site::forPanel($panelId)?->organization_id;

        if ($organizationId === null) {
            throw new RuntimeException("Panel {$panelId} has no site with an organization, so access cannot be computed.");
        }

        return (int) $organizationId;
    }

    /**
     * @param  class-string<ModuleDocumentationPage>  $page
     * @param  array<string, Role>  $roles
     * @param  list<string>  $held
     */
    private static function canOpen(Panel $panel, string $page, int $organizationId, array $roles, array $held): bool
    {
        $user = new User(['name' => 'RAG access probe', 'email' => 'rag-probe@example.invalid']);
        $user->forceFill(['organization_id' => $organizationId, 'is_active' => true]);
        $user->setRelation('roles', collect(array_map(fn (string $role): Role => $roles[$role], $held)));
        $user->setRelation('permissions', collect());

        Auth::setUser($user);

        return $user->hasPanelAccess() && $user->canAccessPanel($panel) && $page::canAccess();
    }

    /**
     * Splits the rendered guide into its anchored sections.
     *
     * @return list<array{anchor: string, heading_path: list<string>, text: string}>
     */
    public static function sections(string $html, string $title): array
    {
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        $sections = [];
        $current = null;
        $h2 = null;
        foreach ($document->getElementsByTagName('div')->item(0)?->childNodes ?? [] as $node) {
            if ($node instanceof DOMElement && in_array($node->tagName, ['h2', 'h3'], true) && $node->getAttribute('id') !== '') {
                if ($current !== null) {
                    $sections[] = $current;
                }
                $heading = self::inline($node);
                $h2 = $node->tagName === 'h2' ? $heading : $h2;
                $path = $node->tagName === 'h2' || $h2 === null ? [$title, $heading] : [$title, $h2, $heading];
                $current = ['anchor' => $node->getAttribute('id'), 'heading_path' => $path, 'parts' => []];

                continue;
            }

            if ($current !== null) {
                $block = self::block($node);
                if ($block !== '') {
                    $current['parts'][] = $block;
                }
            }
        }
        if ($current !== null) {
            $sections[] = $current;
        }

        return array_map(fn (array $section): array => [
            'anchor' => $section['anchor'],
            'heading_path' => $section['heading_path'],
            // A heading-only section still says what it is about.
            'text' => implode("\n\n", $section['parts'] ?: [end($section['heading_path'])]),
        ], $sections);
    }

    private static function block(DOMNode $node): string
    {
        if ($node instanceof DOMElement && $node->tagName === 'table') {
            $rows = [];
            foreach ($node->getElementsByTagName('tr') as $row) {
                $cells = [];
                foreach ($row->childNodes as $cell) {
                    if ($cell instanceof DOMElement && in_array($cell->tagName, ['th', 'td'], true)) {
                        $cells[] = self::inline($cell);
                    }
                }
                $rows[] = implode(' | ', $cells);
            }

            return implode("\n", $rows);
        }

        if ($node instanceof DOMElement && $node->tagName === 'pre') {
            return trim($node->textContent);
        }

        if ($node instanceof DOMElement && in_array($node->tagName, ['ul', 'ol'], true)) {
            $items = [];
            $number = 1;
            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement && $child->tagName === 'li') {
                    $items[] = ($node->tagName === 'ol' ? ($number++).'. ' : '- ').self::inline($child);
                }
            }

            return implode("\n", $items);
        }

        return self::inline($node);
    }

    private static function inline(DOMNode $node): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $node->textContent));
    }

    private static function relative(string $path): string
    {
        return ltrim(substr($path, strlen(rtrim(base_path(), '/'))), '/');
    }
}
