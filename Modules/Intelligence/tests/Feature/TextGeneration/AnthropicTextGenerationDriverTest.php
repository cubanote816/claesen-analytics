<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature\TextGeneration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Intelligence\Exceptions\TextGenerationException;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\TextGeneration\AnthropicMessageClient;
use Modules\Intelligence\TextGeneration\Drivers\AnthropicTextGenerationDriver;
use Modules\Intelligence\TextGeneration\TextGenerationRequest;
use Tests\TestCase;

/** CLA-714 (S8a): Anthropic driver through the message-client seam. */
final class AnthropicTextGenerationDriverTest extends TestCase
{
    use RefreshDatabase;

    private function client(object $reply): AnthropicMessageClient
    {
        return new class($reply) extends AnthropicMessageClient
        {
            public array $calls = [];

            public function __construct(private object $reply) {}

            public function createMessage(string $apiKey, array $params): object
            {
                $this->calls[] = ['apiKey' => $apiKey, 'params' => $params];

                if ($this->reply instanceof \Throwable) {
                    throw $this->reply;
                }

                return $this->reply;
            }
        };
    }

    private function message(string $text): object
    {
        return (object) [
            'content' => [(object) ['type' => 'text', 'text' => $text]],
            'usage' => (object) ['inputTokens' => 20, 'outputTokens' => 5],
        ];
    }

    public function test_model_system_and_schema_are_passed_and_json_is_decoded(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        $client = $this->client($this->message('{"next_step": "call"}'));
        $schema = ['type' => 'object'];

        $result = (new AnthropicTextGenerationDriver($client, 'claude-haiku-5-5', 30))->generate(new TextGenerationRequest(
            task: 't', prompt: 'Suggest', system: 'Be brief.', jsonSchema: $schema, maxTokens: 300,
        ));

        $this->assertSame(['next_step' => 'call'], $result->json);
        $this->assertSame('anthropic', $result->provider);
        $this->assertSame('claude-haiku-5-5', $result->model);
        $this->assertSame(20, $result->inputTokens);
        $this->assertSame(5, $result->outputTokens);

        $params = $client->calls[0]['params'];
        $this->assertSame('test-key', $client->calls[0]['apiKey']);
        $this->assertSame('claude-haiku-5-5', $params['model']);
        $this->assertSame('Be brief.', $params['system']);
        $this->assertSame(300, $params['maxTokens']);
        $this->assertSame([['role' => 'user', 'content' => 'Suggest']], $params['messages']);
        // Anthropic structured outputs need additionalProperties false on every object.
        $this->assertSame(['format' => ['type' => 'json_schema', 'schema' => ['type' => 'object', 'additionalProperties' => false]]], $params['outputConfig']);
        $this->assertSame(['timeout' => 30.0], $params['requestOptions']);
    }

    public function test_nested_objects_also_get_additional_properties_false(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        $client = $this->client($this->message('{"lead": {"name": "x"}}'));
        $schema = ['type' => 'object', 'properties' => ['lead' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]]]];

        (new AnthropicTextGenerationDriver($client, 'claude-sonnet-5', 30))->generate(new TextGenerationRequest(task: 't', prompt: 'x', jsonSchema: $schema));

        $wire = json_decode(json_encode($client->calls[0]['params']['outputConfig']['format']['schema']), true);
        $this->assertFalse($wire['additionalProperties']);
        $this->assertFalse($wire['properties']['lead']['additionalProperties']);
        $this->assertArrayNotHasKey('additionalProperties', $wire['properties']['lead']['properties']['name']);
    }

    public function test_required_fields_without_a_property_schema_stay_satisfiable(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        $client = $this->client($this->message('{"score": 7, "summary": "ok"}'));
        $schema = ['type' => 'object', 'required' => ['score', 'summary'], 'properties' => ['score' => ['type' => 'integer']]];

        (new AnthropicTextGenerationDriver($client, 'claude-sonnet-5', 30))->generate(new TextGenerationRequest(task: 't', prompt: 'x', jsonSchema: $schema));

        // additionalProperties false must not forbid a required field: it is declared as "any value".
        $this->assertSame(
            '{"type":"object","required":["score","summary"],"properties":{"score":{"type":"integer"},"summary":{}},"additionalProperties":false}',
            json_encode($client->calls[0]['params']['outputConfig']['format']['schema']),
        );
    }

    public function test_numeric_property_names_are_sent_as_an_object(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        $client = $this->client($this->message('{"0": "ok"}'));

        (new AnthropicTextGenerationDriver($client, 'claude-sonnet-5', 30))->generate(new TextGenerationRequest(task: 't', prompt: 'x', jsonSchema: [
            'type' => 'object', 'properties' => ['0' => ['type' => 'string']],
        ]));

        $this->assertSame(
            '{"type":"object","properties":{"0":{"type":"string"}},"additionalProperties":false}',
            json_encode($client->calls[0]['params']['outputConfig']['format']['schema']),
        );
    }

    public function test_plain_text_without_schema_sends_no_output_config(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        $client = $this->client($this->message('Hello'));

        $result = (new AnthropicTextGenerationDriver($client, 'claude-sonnet-5', 30))
            ->generate(new TextGenerationRequest(task: 't', prompt: 'Hi'));

        $this->assertSame('Hello', $result->text);
        $this->assertNull($result->json);
        $this->assertArrayNotHasKey('outputConfig', $client->calls[0]['params']);
        $this->assertArrayNotHasKey('system', $client->calls[0]['params']);
    }

    // CLA-871: production answered 400 "`temperature` is deprecated for this model." for claude-sonnet-5-5;
    // a model listed in models_without_temperature never receives one, any other model keeps it.
    public function test_a_model_that_refuses_temperature_never_receives_one(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        $client = $this->client($this->message('ok'));

        (new AnthropicTextGenerationDriver($client, 'claude-sonnet-5-5', 30))
            ->generate(new TextGenerationRequest(task: 't', prompt: 'Hi', temperature: 0.4));

        $this->assertArrayNotHasKey('temperature', $client->calls[0]['params']);
    }

    public function test_other_models_still_receive_the_requested_temperature(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        $client = $this->client($this->message('ok'));

        (new AnthropicTextGenerationDriver($client, 'claude-haiku-5-5', 30))
            ->generate(new TextGenerationRequest(task: 't', prompt: 'Hi', temperature: 0.4));

        $this->assertSame(0.4, $client->calls[0]['params']['temperature']);
    }

    public function test_the_list_of_models_without_temperature_is_configuration(): void
    {
        $this->assertContains('claude-sonnet-5-5', config('intelligence.ai.providers.anthropic.models_without_temperature'));

        config(['services.anthropic.key' => 'test-key', 'intelligence.ai.providers.anthropic.models_without_temperature' => ['claude-haiku-5-5']]);
        $client = $this->client($this->message('ok'));
        (new AnthropicTextGenerationDriver($client, 'claude-haiku-5-5', 30))
            ->generate(new TextGenerationRequest(task: 't', prompt: 'Hi', temperature: 0.1));

        $this->assertArrayNotHasKey('temperature', $client->calls[0]['params']);
    }

    public function test_an_http_status_from_the_sdk_is_kept_in_the_message(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        $sdkError = new class('raw upstream body') extends \RuntimeException
        {
            public ?int $status = 529;
        };

        try {
            (new AnthropicTextGenerationDriver($this->client($sdkError), 'claude-sonnet-5', 30))
                ->generate(new TextGenerationRequest(task: 't', prompt: 'Hi'));
            $this->fail('Expected TextGenerationException');
        } catch (TextGenerationException $e) {
            $this->assertStringContainsString('HTTP 529', $e->getMessage());
            $this->assertStringNotContainsString('raw upstream body', $e->getMessage());
        }
    }

    public function test_missing_api_key_fails_before_calling(): void
    {
        config(['services.anthropic.key' => null]);
        $client = $this->client($this->message('x'));

        try {
            (new AnthropicTextGenerationDriver($client, 'claude-sonnet-5', 30))->generate(new TextGenerationRequest(task: 't', prompt: 'Hi'));
            $this->fail('Expected TextGenerationException');
        } catch (TextGenerationException $e) {
            $this->assertStringContainsString('API key', $e->getMessage());
        }

        $this->assertSame([], $client->calls);
    }

    public function test_sdk_errors_become_a_text_generation_exception_without_the_raw_error(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        $sdkError = new \RuntimeException('upstream body with x-api-key: test-key and SECRET-PROMPT');

        try {
            (new AnthropicTextGenerationDriver($this->client($sdkError), 'claude-sonnet-5', 30))
                ->generate(new TextGenerationRequest(task: 't', prompt: 'SECRET-PROMPT'));
            $this->fail('Expected TextGenerationException');
        } catch (TextGenerationException $e) {
            $this->assertNull($e->getPrevious());
            $this->assertStringNotContainsString('test-key', $e->getMessage());
            $this->assertStringNotContainsString('SECRET', $e->getMessage());
        }
    }

    public function test_non_json_answer_with_a_schema_fails(): void
    {
        config(['services.anthropic.key' => 'test-key']);

        $this->expectException(TextGenerationException::class);

        (new AnthropicTextGenerationDriver($this->client($this->message('nope')), 'claude-sonnet-5', 30))
            ->generate(new TextGenerationRequest(task: 't', prompt: 'Hi', jsonSchema: ['type' => 'object']));
    }

    // MAG-15 S3: photos travel as image blocks before the prompt text; the usage event counts them.
    public function test_images_are_sent_as_image_blocks_before_the_prompt_and_counted_in_the_usage(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        $client = $this->client($this->message('{"ok": true}'));

        (new AnthropicTextGenerationDriver($client, 'claude-sonnet-5', 30))->generate(new TextGenerationRequest(
            task: 'product_photo_analysis', prompt: 'Read the box',
            jsonSchema: ['type' => 'object'],
            images: [['media_type' => 'image/png', 'data' => 'AAAA'], ['media_type' => 'image/jpeg', 'data' => 'BBBB']],
        ));

        $this->assertSame([[
            'role' => 'user',
            'content' => [
                ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => 'image/png', 'data' => 'AAAA']],
                ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => 'image/jpeg', 'data' => 'BBBB']],
                ['type' => 'text', 'text' => 'Read the box'],
            ],
        ]], $client->calls[0]['params']['messages']);

        $event = AiUsageEvent::query()->latest('id')->firstOrFail();
        $this->assertSame('product_photo_analysis', $event->feature->value);
        $this->assertSame(2, (int) $event->input_images);
    }

    public function test_a_request_without_images_keeps_the_plain_string_content(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        $client = $this->client($this->message('hi'));

        (new AnthropicTextGenerationDriver($client, 'claude-sonnet-5', 30))->generate(new TextGenerationRequest(task: 't', prompt: 'Hello'));

        $this->assertSame([['role' => 'user', 'content' => 'Hello']], $client->calls[0]['params']['messages']);
    }
}
