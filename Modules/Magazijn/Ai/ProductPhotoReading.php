<?php

namespace Modules\Magazijn\Ai;

/** MAG-15: what a ProductPhotoReader answered, plus who answered. */
final readonly class ProductPhotoReading
{
    /** @param  array<string, mixed>  $data  the JSON object that matches the requested schema */
    public function __construct(
        public array $data,
        public string $provider,
        public string $model,
    ) {}
}
