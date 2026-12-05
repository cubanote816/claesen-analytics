<?php

declare(strict_types=1);

namespace App\Support\Documentation\Rag;

use App\Support\Documentation\ModuleGuide;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Modules\Core\Http\Middleware\EnsureUserBelongsToPanelSite;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;

/**
 * CLA-785: permission-aware keyword retrieval over the docs index. Chunks of guides the user
 * cannot open never leave this class. Contract: docs/rag/README.md → Retrieval.
 */
final class DocsRetriever
{
    /** Hits fetched per wanted result, so the page-level check can still fill the limit. */
    private const OVERFETCH = 3;

    public function __construct(private readonly MeilisearchClient $client, private ?VertexEmbeddingClient $embeddings = null) {}

    public static function fromConfig(): self
    {
        return new self(MeilisearchClient::fromConfig());
    }

    /**
     * @return list<array<string, mixed>> chunk fields plus `chunk_id`, `url` (on this panel) and `score`, best first
     */
    public function search(string $question, User $user, Panel|string $panel, ?string $locale = null, int $limit = 5): array
    {
        $panel = $panel instanceof Panel ? $panel : Filament::getPanel($panel);
        $panelId = $panel->getId();
        $roles = $user->getRoleNames()->values()->all();

        // 1. The per-user gates a request passes before any page is reached: panel access
        //    (EnsurePanelAccess + Authenticate), password set-up (EnsurePasswordIsSet) and
        //    membership of the panel's site (EnsureUserBelongsToPanelSite).
        if (
            $limit < 1 || $roles === []
            || ! $user->hasPanelAccess() || ! $user->canAccessPanel($panel)
            || ! $user->hasCompletedPasswordSetup()
            || ! EnsureUserBelongsToPanelSite::allows($user, Site::forPanel($panelId))
        ) {
            return [];
        }

        // 1b. Before any Vertex or Meilisearch call: is there a guide this user can open on this panel at all?
        if ($this->openGuides($user, $panel) === []) {
            return [];
        }

        // 2. The access rule as a prefilter: an allow role and no deny role.
        $values = json_encode(array_map(fn (string $role): string => "{$panelId}:{$role}", $roles), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $filter = sprintf(
            'locale = %s AND allow IN %s AND deny NOT IN %s',
            json_encode(self::guideLocale($locale), JSON_THROW_ON_ERROR), $values, $values,
        );

        // Meilisearch compares stop words case-sensitively ("How", "I" would stay as words to match).
        $question = mb_strtolower($question);
        $search = [
            'q' => $question,
            'matchingStrategy' => DocsSearchIndex::MATCHING_STRATEGY,
            'filter' => $filter,
            'limit' => $limit * self::OVERFETCH,
            'showRankingScore' => true,
        ];

        // CLA-786: with embeddings on, the question is embedded (Vertex, europe-west1) and the search is
        // hybrid; the permission filter above is unchanged. Off: no Vertex call, keyword search only.
        if (VertexEmbeddingClient::enabled()) {
            $this->embeddings ??= app(VertexEmbeddingClient::class);
            $search['hybrid'] = ['embedder' => DocsSearchIndex::EMBEDDER, 'semanticRatio' => VertexEmbeddingClient::semanticRatio()];
            $search['vector'] = $this->embeddings->embed([$question], VertexEmbeddingClient::TASK_QUERY)[0];
        }

        $hits = $this->client->search($search);

        // 3. The page's own canAccess(), with the user signed in and the panel current.
        $results = [];
        $previousPanel = Filament::getCurrentPanel();
        $previousUser = Auth::user();
        try {
            Auth::setUser($user);
            Filament::setCurrentPanel($panel);
            $pages = GuideChunks::guidePages();

            foreach ($hits as $hit) {
                $page = $pages[$hit['module'] ?? ''][$panelId] ?? null;
                $url = $hit['urls'][$panelId] ?? null;
                if ($page === null || $url === null || ! $page::canAccess()) {
                    continue;
                }

                $score = $hit['_rankingScore'] ?? null;
                unset($hit['_rankingScore'], $hit['key'], $hit['doc_hash'], $hit['allow'], $hit['deny']);
                $results[] = ['chunk_id' => $hit['chunk_id'] ?? $hit['id'], 'url' => $url, 'score' => $score] + $hit;

                if (count($results) >= $limit) {
                    break;
                }
            }
        } finally {
            Filament::setCurrentPanel($previousPanel);
            $previousUser ? Auth::setUser($previousUser) : Auth::forgetUser();
        }

        return $results;
    }

    /**
     * Modules whose guide page on the panel the user can open (the page's own canAccess()), with the
     * user signed in and the panel current, both restored afterwards.
     *
     * @return list<string>
     */
    private function openGuides(User $user, Panel $panel): array
    {
        $panelId = $panel->getId();
        $previousPanel = Filament::getCurrentPanel();
        $previousUser = Auth::user();
        try {
            Auth::setUser($user);
            Filament::setCurrentPanel($panel);

            $open = [];
            foreach (GuideChunks::guidePages() as $module => $byPanel) {
                $page = $byPanel[$panelId] ?? null;
                if ($page !== null && $page::canAccess()) {
                    $open[] = $module;
                }
            }

            return $open;
        } finally {
            Filament::setCurrentPanel($previousPanel);
            $previousUser ? Auth::setUser($previousUser) : Auth::forgetUser();
        }
    }

    /** The requested locale when guides exist in it, English otherwise (as ModuleGuide::resolveLocale). */
    public static function guideLocale(?string $locale): string
    {
        $locale = Str::before(Str::before($locale ?? app()->getLocale(), '_'), '-');

        return in_array($locale, ModuleGuide::locales(ModuleGuide::directoryFor('Core')), true) ? $locale : ModuleGuide::FALLBACK_LOCALE;
    }
}
