<?php

declare(strict_types=1);

namespace App\Support\Documentation\Rag;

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

    /**
     * @param  list<array<string, mixed>>  $chunks
     * @return array{added: int, updated: int, deleted: int, unchanged: int}
     */
    public function sync(array $chunks): array
    {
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

        $document = ['key' => sha1((string) $chunk['id']), 'chunk_id' => $chunk['id']] + $chunk + ['allow' => $allow, 'deny' => $deny];

        // The commit changes on every export; it must not make every document look changed.
        $hashed = $document;
        unset($hashed['commit']);
        // CLA-786: switching embeddings on, or changing the model or size, must re-send every document.
        if (VertexEmbeddingClient::enabled()) {
            $hashed['_embedding'] = VertexEmbeddingClient::model().'|'.VertexEmbeddingClient::dimensions();
        }
        $document['doc_hash'] = hash('sha256', json_encode($hashed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $document;
    }
}
