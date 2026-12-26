<?php

declare(strict_types=1);

namespace Modules\Intelligence\Services;

use RuntimeException;

/**
 * CLA-732 S6 — raised by VertexGeminiHttp::endpoint() when the configured URL
 * could carry the Bearer token to somewhere other than a Google Vertex host.
 * The message names only the reason, never the URL, its query or a token.
 */
final class UnsafeVertexEndpointException extends RuntimeException {}
