<?php

declare(strict_types=1);

namespace App\Support\Documentation\Rag;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * CLA-784: the few Meilisearch REST calls the docs index needs, through Laravel's HTTP client
 * (no PHP SDK). Every write returns a task; each method waits for it and throws on failure.
 */
final class MeilisearchClient
{
    private const BATCH = 500;

    private readonly string $host;

    public function __construct(
        ?string $host = null,
        private readonly ?string $key = null,
        private readonly string $index = 'docs_chunks',
        private readonly int $timeoutSeconds = 60,
    ) {
        if ($host === null || trim($host) === '') {
            throw new RuntimeException('Meilisearch is not configured: set MEILISEARCH_HOST');
        }
        $this->host = rtrim($host, '/');
    }

    public static function fromConfig(): self
    {
        return new self(
            config('services.meilisearch.host'),
            config('services.meilisearch.key'),
            (string) config('services.meilisearch.docs_index', 'docs_chunks'),
        );
    }

    /** CLA-788: the same server and key on another index (the staging index of a rebuild). */
    public function withIndex(string $index): self
    {
        return new self($this->host, $this->key, $index, $this->timeoutSeconds);
    }

    public function indexName(): string
    {
        return $this->index;
    }

    public function indexExists(): bool
    {
        $response = $this->send('get', "/indexes/{$this->index}");
        if ($response->status() === 404) {
            return false;
        }
        $this->check($response);

        return true;
    }

    /** CLA-788: drops the whole index (documents and vectors included) and waits for the task. */
    public function deleteIndex(): void
    {
        $this->wait($this->check($this->send('delete', "/indexes/{$this->index}")));
    }

    public function documentCount(): int
    {
        return (int) ($this->check($this->send('get', "/indexes/{$this->index}/stats"))['numberOfDocuments'] ?? 0);
    }

    /**
     * CLA-788: one stored document with only the given fields (null when the index has none).
     *
     * @param  list<string>  $fields
     * @return array<string, mixed>|null
     */
    public function sampleDocument(array $fields): ?array
    {
        $body = $this->check($this->send('get', "/indexes/{$this->index}/documents", ['fields' => implode(',', $fields), 'limit' => 1]));

        return $body['results'][0] ?? null;
    }

    /**
     * CLA-788: atomically exchanges this index with `$other` (both must exist), or, with `$rename`, renames
     * this index to `$other` (which must not exist). `swap-indexes` is server-wide: it needs no index uid in the path.
     */
    public function swapWith(string $other, bool $rename = false): void
    {
        $this->wait($this->check($this->send('post', '/swap-indexes', [['indexes' => [$this->index, $other], 'rename' => $rename]])));
    }

    /** Creates the index (primary key `key`) when missing, then applies the settings. */
    public function ensureIndex(array $settings): void
    {
        $response = $this->send('get', "/indexes/{$this->index}");
        if ($response->status() === 404) {
            $this->wait($this->check($this->send('post', '/indexes', ['uid' => $this->index, 'primaryKey' => 'key'])));
        } else {
            $this->check($response);
        }

        $this->updateSettings($settings);
    }

    /** @param array<string, mixed> $settings */
    public function updateSettings(array $settings): void
    {
        $this->wait($this->check($this->send('patch', "/indexes/{$this->index}/settings", $settings)));
    }

    /** @return array<string, mixed> the embedders configured on the index (empty when none) */
    public function embedders(): array
    {
        return $this->check($this->send('get', "/indexes/{$this->index}/settings/embedders"));
    }

    /** @return array<string, string> document key => doc_hash, for every document in the index */
    public function documentHashes(): array
    {
        $hashes = [];
        $offset = 0;
        do {
            $body = $this->check($this->send('get', "/indexes/{$this->index}/documents", [
                'fields' => 'key,doc_hash',
                'limit' => 1000,
                'offset' => $offset,
            ]));
            foreach ($body['results'] ?? [] as $row) {
                $hashes[(string) $row['key']] = (string) ($row['doc_hash'] ?? '');
            }
            $offset += 1000;
        } while ($offset < (int) ($body['total'] ?? 0));

        return $hashes;
    }

    /** @param list<array<string, mixed>> $documents added, or replaced when the key exists */
    public function upsert(array $documents): void
    {
        foreach (array_chunk($documents, self::BATCH) as $batch) {
            $this->wait($this->check($this->send('post', "/indexes/{$this->index}/documents?primaryKey=key", $batch)));
        }
    }

    /** @param list<string> $keys */
    public function delete(array $keys): void
    {
        foreach (array_chunk($keys, self::BATCH) as $batch) {
            $this->wait($this->check($this->send('post', "/indexes/{$this->index}/documents/delete-batch", $batch)));
        }
    }

    /**
     * Keyword search. `$parameters` are sent as the search body (`q`, `filter`, `limit`, ...).
     *
     * @param  array<string, mixed>  $parameters
     * @return list<array<string, mixed>> hits, best first
     */
    public function search(array $parameters): array
    {
        // CLA-786: a request that carries the question vector never lets Meilisearch's message (which may echo it) out.
        $safe = array_key_exists('vector', $parameters);

        return $this->check($this->send('post', "/indexes/{$this->index}/search", $parameters, $safe), $safe)['hits'] ?? [];
    }

    private function http(): PendingRequest
    {
        $request = Http::baseUrl($this->host)->acceptJson()->asJson()->timeout(30);

        return $this->key ? $request->withToken($this->key) : $request;
    }

    /**
     * Sends one request; a network failure becomes a RuntimeException like every other error here.
     *
     * @param  array<string, mixed>|list<mixed>|null  $body
     */
    private function send(string $method, string $path, ?array $body = null, bool $safe = false): Response
    {
        try {
            return $this->http()->{$method}($path, $body ?? []);
        } catch (ConnectionException $e) {
            if ($safe) {
                throw new RuntimeException('Meilisearch is unreachable.');
            }

            throw new RuntimeException('Meilisearch is unreachable: '.$e->getMessage(), 0, $e);
        }
    }

    /** @return array<string, mixed> */
    private function check(Response $response, bool $safe = false): array
    {
        try {
            $response->throw();
        } catch (RequestException $e) {
            if ($safe) {
                $code = $response->json('code');
                $code = is_string($code) && preg_match('/^[a-z_]{1,64}$/', $code) === 1 ? " ({$code})" : '';

                throw new RuntimeException("Meilisearch search request failed: HTTP {$response->status()}{$code}.");
            }

            throw new RuntimeException('Meilisearch request failed: '.($response->json('message') ?? $e->getMessage()), 0, $e);
        }

        return $response->json() ?? [];
    }

    /** @param array<string, mixed> $task the response of a write */
    private function wait(array $task): void
    {
        $uid = $task['taskUid'] ?? $task['uid'] ?? null;
        if ($uid === null) {
            throw new RuntimeException('Meilisearch did not return a task.');
        }

        $deadline = microtime(true) + $this->timeoutSeconds;
        while (true) {
            $state = $this->check($this->send('get', "/tasks/{$uid}"));
            $status = $state['status'] ?? null;
            if ($status === 'succeeded') {
                return;
            }
            if ($status === 'failed' || $status === 'canceled') {
                throw new RuntimeException('Meilisearch task failed: '.($state['error']['message'] ?? $status));
            }
            if (microtime(true) >= $deadline) {
                throw new RuntimeException("Meilisearch task {$uid} did not finish within {$this->timeoutSeconds}s.");
            }
            usleep(200_000);
        }
    }
}
