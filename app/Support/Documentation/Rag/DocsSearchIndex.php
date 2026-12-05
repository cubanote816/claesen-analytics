<?php

declare(strict_types=1);

namespace App\Support\Documentation\Rag;

use Closure;
use RuntimeException;
use Throwable;

/**
 * CLA-784: keeps the Meilisearch docs index in step with GuideChunks. Incremental: a document is
 * sent only when it is new or its `doc_hash` changed; documents no longer exported are deleted.
 */
final class DocsSearchIndex
{
    public const SETTINGS = [
        'searchableAttributes' => ['title', 'heading_path', 'text'],
        'filterableAttributes' => ['locale', 'module', 'allow', 'deny'],
        'displayedAttributes' => ['*'],
        // CLA-785: questions are full sentences. Without stop words the default matching drops the
        // last words first ("…email campaign?" lost "campaign"). Function words of both guide
        // languages only; words that change the meaning (not, niet, geen, new, nieuw) and
        // permission/obligation words (can, should, kan, moet) stay searchable.
        'stopWords' => [
            'a', 'aan', 'al', 'als', 'an', 'and', 'are', 'as', 'at', 'be', 'been', 'ben', 'bij', 'by',
            'dan', 'dat', 'de', 'deze', 'die', 'dit', 'do', 'does', 'door', 'een', 'en', 'er', 'for',
            'from', 'het', 'hoe', 'how', 'i', 'if', 'ik', 'in', 'into', 'is', 'it', 'its', 'je', 'maar',
            'me', 'met', 'mijn', 'my', 'naar', 'of', 'om', 'on', 'ook', 'op', 'or', 'our', 'over', 'so',
            'te', 'that', 'the', 'their', 'them', 'there', 'they', 'this', 'to', 'tot', 'uit', 'us',
            'van', 'voor', 'waar', 'wanneer', 'was', 'wat', 'we', 'welke', 'what', 'when', 'where',
            'which', 'who', 'why', 'wie', 'wij', 'will', 'with', 'worden', 'wordt', 'you', 'your', 'ze',
            'zijn',
        ],
    ];

    /**
     * CLA-786: settings sent to the index, with the curated domain synonyms.
     *
     * @return array<string, mixed>
     */
    public static function settings(): array
    {
        $settings = self::SETTINGS + ['synonyms' => DocsSynonyms::settings()];

        // CLA-786: vectors are computed here (Vertex, europe-west1), Meilisearch only stores and compares them.
        if (VertexEmbeddingClient::enabled()) {
            $settings['embedders'] = [self::EMBEDDER => ['source' => 'userProvided', 'dimensions' => VertexEmbeddingClient::dimensions()]];
        }

        return $settings;
    }

    /** Name of the Meilisearch embedder (and of the `_vectors` key of every document). */
    public const EMBEDDER = 'docs';

    /** When not every word matches, drop the most common words first (Meilisearch default: the last ones). */
    public const MATCHING_STRATEGY = 'frequency';

    public function __construct(private readonly MeilisearchClient $client, private ?VertexEmbeddingClient $embeddings = null) {}

    /** Suffix of the staging index a rebuild fills before swapping it in. */
    public const STAGING_SUFFIX = '__next';

    /** CLA-788: how the vectors of the index were made: `off` (keyword only) or `<model>@<dimensions>`. */
    public static function embeddingMode(): string
    {
        return VertexEmbeddingClient::enabled() ? VertexEmbeddingClient::model().'@'.VertexEmbeddingClient::dimensions() : 'off';
    }

    /**
     * CLA-788 (S15): the mode the live index was built with, null when it is missing or empty (first build).
     * Documents written before the field existed count as `off` unless the index has an embedder.
     */
    public function storedEmbeddingMode(): ?string
    {
        if (! $this->client->indexExists()) {
            return null;
        }
        $sample = $this->client->sampleDocument(['embedding_mode']);
        if ($sample === null) {
            return null;
        }
        if (isset($sample['embedding_mode']) && is_string($sample['embedding_mode'])) {
            return $sample['embedding_mode'];
        }

        $embedder = $this->client->embedders()[self::EMBEDDER] ?? null;

        return $embedder === null ? 'off' : 'unknown@'.($embedder['dimensions'] ?? '?');
    }

    /** @throws RuntimeException when the live index was built in another embedding mode than the configuration */
    public function assertModeMatches(): void
    {
        $stored = $this->storedEmbeddingMode();
        if ($stored !== null && $stored !== self::embeddingMode()) {
            throw new RuntimeException(sprintf(
                'The index was built with %s; the configuration says %s. Run docs:index-chunks --rebuild.',
                $stored, self::embeddingMode(),
            ));
        }
    }

    /**
     * CLA-788 (S14): builds the whole index under `{index}__next`, validates it and swaps it in atomically;
     * the live index is never written before the swap, and a failed build leaves nothing behind.
     *
     * @param  list<array<string, mixed>>  $chunks
     * @param  Closure(MeilisearchClient): void|null  $validate  extra check on the staging index; throws a RuntimeException to reject it
     * @return array{documents: int, swap: string, warning: ?string}
     */
    public function rebuild(array $chunks, ?Closure $validate = null): array
    {
        $live = $this->client->indexName();
        $stagingName = $live.self::STAGING_SUFFIX;
        $staging = $this->client->withIndex($stagingName);

        try {
            // A leftover from a failed run is dropped first, so a retry starts from nothing.
            if ($staging->indexExists()) {
                $staging->deleteIndex();
            }
            (new self($staging, $this->embeddings))->sync($chunks, guard: false);

            $count = $staging->documentCount();
            if ($count !== count($chunks)) {
                throw new RuntimeException(sprintf('The staging index has %d documents, expected %d.', $count, count($chunks)));
            }
            $firstOfLocale = [];
            foreach ($chunks as $chunk) {
                $firstOfLocale[$chunk['locale']] ??= $chunk;
            }
            foreach ($firstOfLocale as $locale => $chunk) {
                $hits = $staging->search([
                    'q' => mb_strtolower((string) $chunk['title']),
                    'matchingStrategy' => self::MATCHING_STRATEGY,
                    'filter' => 'locale = '.json_encode($locale),
                    'limit' => 1,
                    'attributesToRetrieve' => ['chunk_id'],
                ]);
                if ($hits === []) {
                    throw new RuntimeException("The sample search for locale {$locale} returned no hit.");
                }
            }
            if ($validate !== null) {
                $validate($staging);
            }

            // swap-indexes needs both indexes; with no live index yet the staging one is renamed into place.
            $liveExists = $this->client->indexExists();
            $liveExists ? $staging->swapWith($live) : $staging->swapWith($live, rename: true);
        } catch (Throwable $e) {
            try {
                if ($staging->indexExists()) {
                    $staging->deleteIndex();
                }
            } catch (Throwable) {
                // The original failure is the one to report; a leftover is dropped by the next rebuild.
            }

            throw $e instanceof RuntimeException
                ? new RuntimeException($e->getMessage().' The live index was not changed.')
                : $e;
        }

        // From here the new index is live; after a swap the old one sits under the staging name.
        $warning = null;
        if ($liveExists) {
            try {
                $staging->deleteIndex();
            } catch (Throwable $e) {
                $warning = "The new index is live, but the old index {$stagingName} could not be deleted: {$e->getMessage()} The next rebuild deletes it.";
            }
        }

        return ['documents' => count($chunks), 'swap' => $liveExists ? 'swap' : 'rename', 'warning' => $warning];
    }

    /**
     * @param  list<array<string, mixed>>  $chunks
     * @return array{added: int, updated: int, deleted: int, unchanged: int}
     */
    public function sync(array $chunks, bool $guard = true): array
    {
        if ($guard) {
            $this->assertModeMatches();
        }

        // CLA-786: a new `userProvided` embedder is rejected while stored documents lack its vectors, so the
        // embedder is declared after the documents (which may carry `_vectors` before it exists).
        $settings = self::settings();
        $embedders = $settings['embedders'] ?? null;
        unset($settings['embedders']);
        $this->client->ensureIndex($settings);

        // CLA-786: with embeddings off, an embedder left from an earlier run would reject documents without
        // vectors, so it is removed first (PATCH `embedders: null`, accepted by Meilisearch 1.34).
        if ($embedders === null && $this->client->embedders() !== []) {
            $this->client->updateSettings(['embedders' => null]);
        }

        $remote = $this->client->documentHashes();
        $upsert = [];
        $added = $updated = $unchanged = 0;
        $seen = [];

        foreach ($chunks as $chunk) {
            $document = self::document($chunk);
            $seen[$document['key']] = true;

            if (! array_key_exists($document['key'], $remote)) {
                $added++;
            } elseif ($remote[$document['key']] !== $document['doc_hash']) {
                $updated++;
            } else {
                $unchanged++;

                continue;
            }
            $upsert[] = $document;
        }

        $gone = array_values(array_diff(array_keys($remote), array_keys($seen)));

        if ($upsert !== []) {
            $this->client->upsert($this->withVectors($upsert));
        }
        if ($gone !== []) {
            $this->client->delete($gone);
        }
        if ($embedders !== null) {
            $this->client->updateSettings(['embedders' => $embedders]);
        }

        return ['added' => $added, 'updated' => $updated, 'deleted' => count($gone), 'unchanged' => $unchanged];
    }

    /**
     * CLA-786: adds `_vectors` (not part of `doc_hash`) when embeddings are on; otherwise returns the documents untouched.
     *
     * @param  list<array<string, mixed>>  $documents
     * @return list<array<string, mixed>>
     */
    private function withVectors(array $documents): array
    {
        if (! VertexEmbeddingClient::enabled()) {
            return $documents;
        }

        $this->embeddings ??= app(VertexEmbeddingClient::class);
        $vectors = $this->embeddings->embed(
            array_map(fn (array $d): string => self::embeddingInput($d), $documents),
            VertexEmbeddingClient::TASK_DOCUMENT,
        );
        foreach ($documents as $i => $document) {
            $documents[$i]['_vectors'] = [self::EMBEDDER => [$vectors[$i]]];
        }

        return $documents;
    }

    /** @param array<string, mixed> $document */
    public static function embeddingInput(array $document): string
    {
        return $document['title']."\n".implode(' > ', $document['heading_path'])."\n".$document['text'];
    }

    /**
     * @param  array<string, mixed>  $chunk
     * @return array<string, mixed>
     */
    public static function document(array $chunk): array
    {
        $allow = [];
        $deny = [];
        foreach ($chunk['access'] as $panel => $rule) {
            foreach ($rule['allow'] as $role) {
                $allow[] = "{$panel}:{$role}";
            }
            foreach ($rule['deny'] as $role) {
                $deny[] = "{$panel}:{$role}";
            }
        }

        $document = ['key' => sha1((string) $chunk['id']), 'chunk_id' => $chunk['id']] + $chunk + ['allow' => $allow, 'deny' => $deny, 'embedding_mode' => self::embeddingMode()];

        // The commit changes on every export; it must not make every document look changed.
        $hashed = $document;
        unset($hashed['commit']);
        // CLA-786/788: `embedding_mode` (off, or model@dimensions) is part of the document and so of the hash.
        $document['doc_hash'] = hash('sha256', json_encode($hashed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $document;
    }
}
