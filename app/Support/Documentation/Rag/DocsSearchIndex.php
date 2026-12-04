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
        return self::SETTINGS + ['synonyms' => DocsSynonyms::settings()];
    }

    /** When not every word matches, drop the most common words first (Meilisearch default: the last ones). */
    public const MATCHING_STRATEGY = 'frequency';

    public function __construct(private readonly MeilisearchClient $client) {}

    /**
     * @param  list<array<string, mixed>>  $chunks
     * @return array{added: int, updated: int, deleted: int, unchanged: int}
     */
    public function sync(array $chunks): array
    {
        $this->client->ensureIndex(self::settings());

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
            $this->client->upsert($upsert);
        }
        if ($gone !== []) {
            $this->client->delete($gone);
        }

        return ['added' => $added, 'updated' => $updated, 'deleted' => count($gone), 'unchanged' => $unchanged];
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
        $document['doc_hash'] = hash('sha256', json_encode($hashed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $document;
    }
}
