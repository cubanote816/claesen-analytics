<?php

namespace Tests\Feature\Documentation;

use App\Support\Documentation\Rag\MeilisearchClient;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/**
 * CLA-786 (S12): a search that carries a question vector must not leak it through an error message
 * (Meilisearch can echo the vector in its message), while other calls keep their informative messages.
 */
class MeilisearchVectorErrorsTest extends TestCase
{
    private function client(): MeilisearchClient
    {
        return new MeilisearchClient('http://meili.test');
    }

    private function caught(callable $call): RuntimeException
    {
        try {
            $call();
        } catch (RuntimeException $e) {
            return $e;
        }
        $this->fail('Expected RuntimeException.');
    }

    public function test_an_error_of_a_vector_search_carries_the_status_and_code_only(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Invalid vector [0.123456, 0.654321] for very secret question', 'code' => 'invalid_search_vector'], 400)]);

        $e = $this->caught(fn () => $this->client()->search(['q' => 'very secret question', 'vector' => [0.123456, 0.654321]]));

        $this->assertSame('Meilisearch search request failed: HTTP 400 (invalid_search_vector).', $e->getMessage());
        $this->assertNull($e->getPrevious(), 'the chained RequestException would carry the body');
    }

    public function test_an_unsafe_code_or_none_is_reduced_to_the_status(): void
    {
        Http::fake(['*' => Http::response(['message' => '[0.1, 0.2]', 'code' => 'x [0.1, 0.2]'], 500)]);

        $e = $this->caught(fn () => $this->client()->search(['q' => 'x', 'vector' => [0.1, 0.2]]));

        $this->assertSame('Meilisearch search request failed: HTTP 500.', $e->getMessage());
        $this->assertNull($e->getPrevious());
    }

    public function test_an_unreachable_meilisearch_during_a_vector_search_chains_nothing(): void
    {
        Http::fake(['*' => Http::failedConnection('cURL error 7 body [0.123456] very secret question')]);

        $e = $this->caught(fn () => $this->client()->search(['q' => 'x', 'vector' => [0.123456]]));

        $this->assertSame('Meilisearch is unreachable.', $e->getMessage());
        $this->assertNull($e->getPrevious());
    }

    public function test_a_search_without_a_vector_keeps_the_meilisearch_message(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Attribute `x` is not filterable.', 'code' => 'invalid_search_filter'], 400)]);

        $e = $this->caught(fn () => $this->client()->search(['q' => 'x']));

        $this->assertSame('Meilisearch request failed: Attribute `x` is not filterable.', $e->getMessage());
    }

    public function test_other_calls_keep_the_meilisearch_message(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Index `docs_chunks` boom.', 'code' => 'x'], 400)]);

        $e = $this->caught(fn () => $this->client()->documentHashes());

        $this->assertSame('Meilisearch request failed: Index `docs_chunks` boom.', $e->getMessage());
    }
}
