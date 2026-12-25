<?php

namespace Modules\Magazijn\Cafca;

/** MAG-23 S5: one id range of `stock_history`, aggregated by article. Dates are CAFCA local times as read ('Y-m-d H:i:s'). */
final readonly class HistoryChunk
{
    /**
     * @param  int  $rows  how many rows the range held (any type)
     * @param  array<string, string>  $movements  cafca_id ("art_id-art_type") => the latest `date` of any row
     * @param  list<array{cafcaId: string, id: int, at: string, by: ?string}>  $counts  the stock-take rows (source 11), by id
     */
    public function __construct(public int $rows, public array $movements, public array $counts) {}
}
