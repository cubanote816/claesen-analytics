<?php

namespace Modules\Magazijn\Cafca;

/** MAG-23 S5: the read of CAFCA's `stock_history` by id range. Like CafcaProductSource, no write methods on purpose. */
interface CafcaHistorySource
{
    /** The highest `stock_history.id` (0 when the table is empty). */
    public function maxHistoryId(): int;

    /** What the rows with `afterId < id <= untilId` hold, aggregated per article. */
    public function historyChunk(int $afterId, int $untilId): HistoryChunk;
}
