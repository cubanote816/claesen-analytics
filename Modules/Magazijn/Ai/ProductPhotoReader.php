<?php

namespace Modules\Magazijn\Ai;

use Modules\Magazijn\Exceptions\ProductPhotoReadException;

/**
 * MAG-15 S3: the only seam between Magazijn and an AI provider. Magazijn builds the question and checks
 * the answer (ProductPhotoAnalyzer); a reader only sends it. Switching provider or model is configuration
 * of the implementation bound in MagazijnServiceProvider (today IntelligenceProductPhotoReader: the
 * Intelligence task `product_photo_analysis`), never a change in Magazijn.
 */
interface ProductPhotoReader
{
    /** Can a call be made now (a provider that reads images, with its credentials)? Never calls the provider. */
    public function available(): bool;

    /**
     * @param  list<array{media_type: string, data: string}>  $images  raw base64, may be empty (text-only question)
     * @param  array<string, mixed>  $schema  JSON schema the answer must match
     *
     * @throws ProductPhotoReadException
     */
    public function read(array $images, string $system, string $prompt, array $schema): ProductPhotoReading;
}
