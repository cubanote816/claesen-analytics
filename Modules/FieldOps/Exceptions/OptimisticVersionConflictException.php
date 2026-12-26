<?php

declare(strict_types=1);

namespace Modules\FieldOps\Exceptions;

use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class OptimisticVersionConflictException extends RuntimeException
{
    public function __construct(
        public readonly Model $currentModel,
        public readonly int $currentVersion,
    ) {
        parent::__construct('Record version conflict.');
    }
}
