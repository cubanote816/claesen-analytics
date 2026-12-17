<?php

declare(strict_types=1);

namespace Modules\FieldOps\Exceptions;

use Modules\FieldOps\Models\TerrainOutline;
use RuntimeException;

class TerrainOutlineConflictException extends RuntimeException
{
    public function __construct(
        public readonly int $currentVersion,
        public readonly ?TerrainOutline $currentOutline,
    ) {
        parent::__construct('Terrain outline version conflict.');
    }
}
