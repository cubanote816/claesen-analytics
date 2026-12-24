<?php

namespace Modules\Magazijn\Ai;

use Modules\Intelligence\Exceptions\TextGenerationException;
use Modules\Intelligence\TextGeneration\TextGenerationManager;
use Modules\Intelligence\TextGeneration\TextGenerationRequest;
use Modules\Magazijn\Exceptions\ProductPhotoReadException;

/**
 * MAG-15 S3: ProductPhotoReader over Intelligence. The provider and model of the Intelligence task
 * `product_photo_analysis` decide who answers (env AI_PRODUCT_PHOTO_ANALYSIS_PROVIDER / _MODEL, or the
 * AI providers screen); usage and cost are recorded by the driver under feature product_photo_analysis
 * (module magazijn).
 */
final class IntelligenceProductPhotoReader implements ProductPhotoReader
{
    public const TASK = 'product_photo_analysis';

    public function __construct(private readonly TextGenerationManager $ai) {}

    public function available(): bool
    {
        return $this->ai->canReadImages(self::TASK);
    }

    public function read(array $images, string $system, string $prompt, array $schema): ProductPhotoReading
    {
        try {
            $result = $this->ai->generate(new TextGenerationRequest(
                task: self::TASK,
                prompt: $prompt,
                system: $system,
                jsonSchema: $schema,
                maxTokens: 1024,
                // No temperature: current models refuse it ("`temperature` is deprecated for this
                // model", HTTP 400 from claude-sonnet-5-5 in production); the JSON schema already
                // keeps the answer deterministic enough.
                images: $images,
            ));
        } catch (TextGenerationException $e) {
            // The message is already free of keys and prompts; still, only a fixed text travels on.
            throw new ProductPhotoReadException('The AI provider could not read the photos.');
        }

        if ($result->json === null) {
            throw new ProductPhotoReadException('The AI provider gave no JSON answer.');
        }

        return new ProductPhotoReading($result->json, $result->provider, $result->model);
    }
}
