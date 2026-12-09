<?php

declare(strict_types=1);

namespace Modules\Intelligence\Services;

use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Exceptions\TextGenerationException;
use Modules\Intelligence\TextGeneration\TextGenerationManager;
use Modules\Intelligence\TextGeneration\TextGenerationRequest;

/**
 * CLA-809: routes translation prompts through TextGenerationManager so the
 * provider configured on the AI-providers screen is actually used.
 *
 * GeminiService owns the caching, batching, and position-mapping logic.
 * This class owns only the provider call: build a request, call the manager,
 * decode and return the JSON.
 */
class TranslationService
{
    public function __construct(private readonly TextGenerationManager $manager) {}

    /**
     * Send a pre-built translation prompt to the configured provider and
     * return the decoded JSON array.
     *
     * @throws TextGenerationException when the provider fails.
     * @throws \RuntimeException       when the response is not valid JSON.
     */
    public function callProvider(string $prompt, AiFeature $feature): array
    {
        $result = $this->manager->generate(
            new TextGenerationRequest(task: $feature->task(), prompt: $prompt),
        );

        $text = $result->text ?? null;

        if (! is_string($text) || trim($text) === '') {
            throw new \RuntimeException('Translation provider returned no text.');
        }

        // Strip a possible ```json ... ``` fence — some models wrap their JSON.
        $cleaned = preg_replace('/^```(?:json)?\s*([\s\S]*?)\s*```$/m', '$1', trim($text));

        $decoded = json_decode($cleaned ?? $text, true);

        if (! is_array($decoded)) {
            throw new \RuntimeException('Translation provider returned invalid JSON.');
        }

        return $decoded;
    }
}
