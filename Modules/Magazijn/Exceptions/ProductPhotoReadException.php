<?php

namespace Modules\Magazijn\Exceptions;

use RuntimeException;

/** MAG-15: the AI provider could not read the photos (provider failure or an answer that is not the requested JSON). */
class ProductPhotoReadException extends RuntimeException {}
