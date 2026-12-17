<?php

declare(strict_types=1);

namespace Modules\FieldOps\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class FieldOpsPagination
{
    /**
     * @return array{current_page: int, last_page: int, per_page: int, total: int}
     */
    public static function meta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }
}
