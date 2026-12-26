<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Core\Models\User;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\Services\AiUsageRecorder;
use Tests\TestCase;

/**
 * CLA-703: one row per AI provider call; never prompts or responses; a failed
 * record never breaks the AI feature.
 */
final class AiUsageRecorderTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_inserts_a_row_with_the_given_fields(): void
    {
        app(AiUsageRecorder::class)->record(
            provider: 'gemini',
            feature: AiFeature::EmployeeAnalysis,
            model: 'gemini-2.5-flash',
            status: 'success',
            inputTokens: 10,
            outputTokens: 25,
            cachedInputTokens: 3,
            cacheWriteTokens: 2,
            reasoningTokens: 5,
            inputImages: 1,
            outputImages: 0,
            latencyMs: 120,
        );

        $event = AiUsageEvent::query()->sole();

        $this->assertSame('gemini', $event->provider);
        $this->assertSame('gemini-2.5-flash', $event->model);
        $this->assertSame(AiFeature::EmployeeAnalysis, $event->feature);
        $this->assertSame('performance', $event->module);
        $this->assertSame(10, $event->input_tokens);
        $this->assertSame(25, $event->output_tokens);
        $this->assertSame(3, $event->cached_input_tokens);
        $this->assertSame(2, $event->cache_write_tokens);
        $this->assertSame(5, $event->reasoning_tokens);
        $this->assertSame(1, $event->input_images);
        $this->assertSame(120, $event->latency_ms);
        $this->assertSame('success', $event->status);
        $this->assertFalse($event->cache_hit);
        $this->assertSame('0.000065', $event->estimated_cost); // CLA-730: priced from the seeded catalog
        $this->assertNull($event->user_id);
        $this->assertNotNull($event->created_at);
    }

    public function test_it_fills_the_authenticated_user(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        app(AiUsageRecorder::class)->record('openai', AiFeature::FrameTypeNaming, 'm');

        $this->assertSame($user->id, AiUsageEvent::query()->sole()->user_id);
    }

    public function test_it_never_throws_when_the_insert_fails_and_logs_a_warning(): void
    {
        Log::spy();
        AiUsageEvent::creating(function (): never {
            throw new \RuntimeException('insert failed');
        });

        try {
            app(AiUsageRecorder::class)->record('gemini', AiFeature::Translation, 'm');
        } finally {
            AiUsageEvent::flushEventListeners();
        }

        $this->assertSame(0, AiUsageEvent::query()->count());
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_it_never_throws_when_the_warning_itself_fails(): void
    {
        Log::shouldReceive('warning')->andThrow(new \RuntimeException('disk full'));
        AiUsageEvent::creating(function (): never {
            throw new \RuntimeException('insert failed');
        });

        try {
            app(AiUsageRecorder::class)->record('gemini', AiFeature::Translation, 'm');
        } finally {
            AiUsageEvent::flushEventListeners();
        }

        $this->assertSame(0, AiUsageEvent::query()->count());
    }

    public function test_describe_keeps_only_the_class_and_reason_never_the_message(): void
    {
        $this->assertSame('RuntimeException', AiUsageRecorder::describe(new \RuntimeException('LEAK-MARKER')));
        $this->assertSame('RuntimeException: http_500', AiUsageRecorder::describe(new \RuntimeException('LEAK-MARKER'), 'http_500'));
    }

    public function test_the_table_has_no_prompt_or_response_column(): void
    {
        $this->assertEqualsCanonicalizing([
            'id', 'provider', 'model', 'feature', 'module',
            'input_tokens', 'output_tokens', 'cached_input_tokens', 'cache_write_tokens', 'reasoning_tokens',
            'input_images', 'output_images', 'estimated_cost', 'latency_ms',
            'status', 'error', 'cache_hit', 'user_id', 'organization_id', 'created_at',
        ], Schema::getColumnListing('ai_usage_events'));
    }
}
