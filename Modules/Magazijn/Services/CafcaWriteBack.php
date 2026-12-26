<?php

namespace Modules\Magazijn\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Magazijn\Exceptions\CafcaAbort;
use Modules\Magazijn\Exceptions\CafcaSignatureException;
use Modules\Magazijn\Models\CafcaWrite;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Providers\MagazijnServiceProvider;
use Modules\Magazijn\Support\CafcaOutcome;
use Modules\Magazijn\Support\CafcaWritePlan;
use Modules\Magazijn\Support\MagazijnAccess;
use Throwable;

/**
 * KNX-85 — the ONLY code that writes to CAFCA: the counted quantity of an article (Operation A, what
 * CAFCA's own stock-take does) and, for an article without any location, its location row
 * (Operation B). Both are signed with the CAFCA login of the signed-in person.
 *
 * Safety lives here, not in the database login (L4): a kill switch that is off by default, the
 * permission, a signature, a dedicated connection whose `beforeExecuting` guard lets through only
 * the statement templates below, one transaction with single-row assertions, an optimistic check on
 * the quantity the user saw, a check for CAFCA movements made after the count, and an audit row.
 * Nothing here ever updates or deletes an existing location row beyond `qty_on_stock`,
 * `user_modif` and `ts_modif` of the one row being counted.
 */
class CafcaWriteBack
{
    /** `stock_history.source` of a stock-take (read-only probe L2). */
    public const SOURCE_STOCK_TAKE = 11;

    /** CAFCA's position format (probe L5: max 2 characters in `stock_location`). */
    public const MAX_POSITION = 2;

    private const ATTEMPTS = 3;

    /**
     * The statement templates the write connection lets through: [SQL Server, anything else (SQLite in tests)].
     * They differ only in table hints and ISNULL, which SQLite does not know.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const STATEMENTS = [
        'lock_row' => [
            'SELECT qty_on_stock FROM stock_location WITH (UPDLOCK, ROWLOCK) WHERE art_id = ? AND art_type = ? AND location_id = ? AND position = ?',
            'SELECT qty_on_stock FROM stock_location WHERE art_id = ? AND art_type = ? AND location_id = ? AND position = ?',
        ],
        'count_rows' => [
            'SELECT COUNT(*) FROM stock_location WITH (UPDLOCK, HOLDLOCK) WHERE art_id = ? AND art_type = ?',
            'SELECT COUNT(*) FROM stock_location WHERE art_id = ? AND art_type = ?',
        ],
        'count_moves' => [
            'SELECT COUNT(*) FROM stock_history WITH (UPDLOCK, HOLDLOCK) WHERE art_id = ? AND art_type = ? AND ts_crea > ?',
            'SELECT COUNT(*) FROM stock_history WHERE art_id = ? AND art_type = ? AND ts_crea > ?',
        ],
        'next_id' => [
            'SELECT ISNULL(MAX(id), 0) + 1 FROM stock_history WITH (UPDLOCK, HOLDLOCK)',
            'SELECT COALESCE(MAX(id), 0) + 1 FROM stock_history',
        ],
        // The article's cost price, read live: CAFCA copies it into every stock-take row
        'cost_price' => [
            'SELECT costprice FROM stock WHERE art_id = ? AND art_type = ?',
            'SELECT costprice FROM stock WHERE art_id = ? AND art_type = ?',
        ],
        // Same shape as the 10301 stock-take rows CAFCA wrote itself (KNX-85 L8): '' in the document and
        // project columns, supplier 0, relation NULL, one timestamp and the login in every user column
        'insert_history' => [
            "INSERT INTO stock_history (id, art_id, art_type, source, quantity, current_quantity, costprice, location_id, position, [date], document_date, document_id, project_id_source, project_id_target, supplier_id, ts_crea, ts_modif, [user], user_crea, user_modif) VALUES (?, ?, ?, 11, 0, ?, ?, ?, ?, ?, ?, '', '', '', 0, ?, ?, ?, ?, ?)",
            "INSERT INTO stock_history (id, art_id, art_type, source, quantity, current_quantity, costprice, location_id, position, [date], document_date, document_id, project_id_source, project_id_target, supplier_id, ts_crea, ts_modif, [user], user_crea, user_modif) VALUES (?, ?, ?, 11, 0, ?, ?, ?, ?, ?, ?, '', '', '', 0, ?, ?, ?, ?, ?)",
        ],
        'update_row' => [
            'UPDATE stock_location SET qty_on_stock = ?, user_modif = ?, ts_modif = ? WHERE art_id = ? AND art_type = ? AND location_id = ? AND position = ?',
            'UPDATE stock_location SET qty_on_stock = ?, user_modif = ?, ts_modif = ? WHERE art_id = ? AND art_type = ? AND location_id = ? AND position = ?',
        ],
        'insert_row' => [
            'INSERT INTO stock_location (art_id, art_type, location_id, position, qty_on_stock, fl_default, fl_prefered, user_modif, ts_modif) VALUES (?, ?, ?, ?, ?, 0, 0, ?, ?)',
            'INSERT INTO stock_location (art_id, art_type, location_id, position, qty_on_stock, fl_default, fl_prefered, user_modif, ts_modif) VALUES (?, ?, ?, ?, ?, 0, 0, ?, ?)',
        ],
        'warehouse_id' => [
            'SELECT id FROM location WHERE location = ?',
            'SELECT id FROM location WHERE location = ?',
        ],
    ];

    /** Session settings, SQL Server only. */
    private const SQLSRV_SETTINGS = ['SET XACT_ABORT ON', 'SET LOCK_TIMEOUT 5000'];

    /** Driver transaction control. */
    private const TRANSACTION = ['BEGIN TRANSACTION', 'COMMIT TRANSACTION', 'ROLLBACK TRANSACTION'];

    private ?Connection $connection = null;

    public function __construct(private readonly CafcaSignature $signature, private readonly ProductMirror $mirror) {}

    /** The kill switch (MAGAZIJN_CAFCA_WRITEBACK), off by default. */
    public static function enabled(): bool
    {
        return (bool) config('magazijn.cafca_writeback.enabled');
    }

    /** Switch on AND the user may write (warehouse access + `magazijn.write_cafca`). */
    public function mayWrite(?Authenticatable $user): bool
    {
        return self::enabled() && MagazijnAccess::mayWriteCafca($user);
    }

    /** @return list<string> every statement the write connection allows for that driver */
    public static function allowedStatements(string $driver): array
    {
        $index = $driver === 'sqlsrv' ? 0 : 1;

        return [
            ...array_column(self::STATEMENTS, $index),
            ...($driver === 'sqlsrv' ? self::SQLSRV_SETTINGS : []),
            ...self::TRANSACTION,
        ];
    }

    public static function isAllowed(string $sql, string $driver): bool
    {
        return in_array(trim((string) preg_replace('/\s+/', ' ', $sql)), self::allowedStatements($driver), true);
    }

    /**
     * The only connection that can write to CAFCA: a copy of the configured CAFCA connection under
     * its own name, with the allowlist guard. Created lazily and ONLY with the switch on.
     */
    public function connection(): Connection
    {
        if (! self::enabled()) {
            throw new \RuntimeException('Magazijn: the CAFCA write-back is switched off.');
        }

        if ($this->connection !== null) {
            return $this->connection;
        }

        config(['database.connections.'.MagazijnServiceProvider::CAFCA_WRITE_CONNECTION => MagazijnServiceProvider::cafcaConnectionConfig()]);
        DB::purge(MagazijnServiceProvider::CAFCA_WRITE_CONNECTION);
        $connection = DB::connection(MagazijnServiceProvider::CAFCA_WRITE_CONNECTION);

        $connection->beforeExecuting(static function (string $sql) use ($connection): void {
            if (! self::isAllowed($sql, $connection->getDriverName())) {
                throw new \LogicException('CAFCA: statement outside the write allowlist blocked.');
            }
        });

        return $this->connection = $connection;
    }

    /**
     * The exact values a send would write, without writing anything (reads CAFCA through the
     * SELECT-only connection). Status `ready`, or why it would not be sent.
     *
     * @throws AuthorizationException
     */
    public function preview(Product $product, Authenticatable $user, bool $force = false): CafcaOutcome
    {
        if (! self::enabled()) {
            return new CafcaOutcome('disabled');
        }
        $this->authorize($user);

        $plan = $this->plan($product, $user, $force);

        return $plan instanceof CafcaOutcome ? $plan : $this->previewLive($plan);
    }

    /**
     * Writes the product's count to CAFCA, in one transaction, and audits it.
     *
     * @throws AuthorizationException
     */
    public function send(Product $product, Authenticatable $user, bool $force = false): CafcaOutcome
    {
        if (! self::enabled()) {
            return new CafcaOutcome('disabled');
        }
        $this->authorize($user);

        $plan = $this->plan($product, $user, $force);
        if ($plan instanceof CafcaOutcome) {
            return $plan;
        }

        // `pending` before anything reaches CAFCA
        $audit = CafcaWrite::create([
            'product_id' => $product->id,
            'user_id' => $user->getAuthIdentifier(),
            'cafca_login' => $plan->login,
            'operation' => $plan->operation,
            'forced' => false,
            'cafca_location_id' => $plan->locationId,
            'warehouse' => $plan->warehouse,
            'position' => $plan->position,
            'quantity_before' => $plan->before,
            'quantity_after' => $plan->after,
            'stock_version' => $plan->version,
            'status' => 'pending',
            'created_at' => now(),
        ] + app(GuestMode::class)->attribution($user));

        $error = null;
        try {
            $outcome = $this->execute($plan);
        } catch (Throwable $e) {
            report($e);
            $outcome = $plan->outcome('failed', 'error');
            $error = mb_substr(class_basename($e).': '.($e->getPrevious()?->getMessage() ?? $e->getMessage()), 0, 1000);
        }

        $audit->forceFill([
            'status' => $outcome->wasSent() ? 'done' : 'failed',
            'error' => $outcome->wasSent() ? null : ($error ?? $outcome->reason),
            'forced' => $outcome->forced,
            'cafca_location_id' => $outcome->locationId,
            'cafca_history_id' => $outcome->historyId,
            'finished_at' => now(),
        ])->save();

        // The product shows CAFCA's state again (a write, or a "changed in CAFCA" so the next try starts from it)
        if ($outcome->wasSent() || $outcome->status === 'changed') {
            try {
                $this->mirror->refresh($product);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $outcome;
    }

    /** @throws AuthorizationException */
    private function authorize(Authenticatable $user): void
    {
        if (! MagazijnAccess::mayWriteCafca($user)) {
            throw new AuthorizationException('Magazijn: no permission to write to CAFCA.');
        }
    }

    /** Works out what to write from Magazijn's own data, or why nothing can be written. No CAFCA write. */
    private function plan(Product $product, Authenticatable $user, bool $force): CafcaWritePlan|CafcaOutcome
    {
        if (! $product->is_active) {
            return new CafcaOutcome('refused', 'inactive');
        }

        $level = $product->stock()->first();
        if ($level === null) {
            return new CafcaOutcome('refused', 'not_counted');
        }

        if (! preg_match('/^(\d+)-(\d+)$/', (string) $product->cafca_id, $key)) {
            return new CafcaOutcome('refused', 'not_synced');
        }
        [$artId, $artType] = [(int) $key[1], (int) $key[2]];

        $rows = $product->cafca_location_rows;
        if ($rows === null) {
            return new CafcaOutcome('refused', 'not_synced');
        }
        if ($rows > 1) {
            return new CafcaOutcome('refused', 'multiple_locations');
        }

        if ($rows === 1) {
            if ($product->cafca_location_id === null || $product->cafca_row_position === null || $product->cafca_quantity === null) {
                return new CafcaOutcome('refused', 'not_synced');
            }
            [$operation, $locationId, $warehouse, $position, $before] = ['stock', (int) $product->cafca_location_id, $product->warehouse, $product->cafca_row_position, (string) $product->cafca_quantity];
        } else {
            $warehouse = $product->app_warehouse === null ? null : trim($product->app_warehouse);
            $position = $product->app_position === null ? '' : trim($product->app_position);
            if ($warehouse === null || $warehouse === '' || $position === '') {
                return new CafcaOutcome('refused', 'no_location');
            }
            if (mb_strlen($position) > self::MAX_POSITION) {
                return new CafcaOutcome('refused', 'position_too_long');
            }
            [$operation, $locationId, $before] = ['location', null, null];
        }

        try {
            $login = $this->signature->resolve($user);
        } catch (CafcaSignatureException $e) {
            return new CafcaOutcome('no_signature', $e->reason);
        }

        if (CafcaWrite::where('product_id', $product->id)->where('status', 'done')->where('stock_version', $level->version)->exists()) {
            return new CafcaOutcome('already_sent', null, $operation, $login, $warehouse, $locationId, $position, $before, (string) $level->quantity);
        }

        return new CafcaWritePlan($operation, $artId, $artType, $login, $locationId, $warehouse, $position, $before, (string) $level->quantity, $level->counted_at->copy(), (int) $level->version, $force);
    }

    /** The checks of the transaction, as plain reads on the SELECT-only connection. */
    private function previewLive(CafcaWritePlan $plan): CafcaOutcome
    {
        $cafca = MagazijnServiceProvider::readConnection();

        if ($plan->operation === 'stock') {
            $rows = $cafca->select('select qty_on_stock from stock_location where art_id = ? and art_type = ? and location_id = ? and position = ?', [$plan->artId, $plan->artType, $plan->locationId, $plan->position]);
            if (count($rows) !== 1) {
                return $plan->outcome('changed', 'row_missing');
            }
            if (! $this->same($rows[0]->qty_on_stock, $plan->before)) {
                return $plan->outcome('changed', 'quantity_changed');
            }
        } else {
            if ((int) $cafca->scalar('select count(*) from stock_location where art_id = ? and art_type = ?', [$plan->artId, $plan->artType]) !== 0) {
                return $plan->outcome('changed', 'location_exists');
            }
            $locationId = $cafca->scalar('select id from location where location = ?', [$plan->warehouse]);
            if ($locationId === null) {
                return $plan->outcome('refused', 'warehouse_unknown');
            }
            $plan = $plan->withLocationId((int) $locationId);
        }

        $moves = (int) $cafca->scalar('select count(*) from stock_history where art_id = ? and art_type = ? and ts_crea > ?', [$plan->artId, $plan->artType, $this->stamp($plan->countedAt, $cafca->getDriverName())]);
        if ($moves > 0 && ! $plan->force) {
            return $plan->outcome('moved', 'movement_after_count');
        }

        return $plan->outcome('ready', null, null, $moves > 0);
    }

    /** One transaction, retried with a fresh id on a duplicate key. */
    private function execute(CafcaWritePlan $plan): CafcaOutcome
    {
        $cafca = $this->connection();

        for ($attempt = 1; ; $attempt++) {
            if ($cafca->getDriverName() === 'sqlsrv') {
                $cafca->unprepared('SET XACT_ABORT ON');
                $cafca->unprepared('SET LOCK_TIMEOUT 5000');
            }

            $cafca->beginTransaction();
            try {
                $outcome = $this->write($cafca, $plan, $attempt);
                $cafca->commit();

                return $outcome;
            } catch (CafcaAbort $abort) {
                $this->rollBack($cafca);

                return $abort->outcome;
            } catch (QueryException $e) {
                $this->rollBack($cafca);
                if ($attempt < self::ATTEMPTS && $this->isDuplicateKey($e)) {
                    continue;
                }
                throw $e;
            } catch (Throwable $e) {
                $this->rollBack($cafca);
                throw $e;
            }
        }
    }

    /** Inside the transaction: the single-row assertions of S6.5 / 5b / 6. */
    private function write(Connection $cafca, CafcaWritePlan $plan, int $attempt): CafcaOutcome
    {
        $driver = $cafca->getDriverName();
        $now = $this->stamp(now(), $driver);
        $key = [$plan->artId, $plan->artType];
        $locationId = $plan->locationId;
        $expected = $plan->before;

        if ($plan->operation === 'location') {
            // Operation B: only an article with no location row at all (S3), and a warehouse CAFCA knows
            if ((int) $cafca->scalar($this->sql('count_rows', $driver), $key) !== 0) {
                throw new CafcaAbort($plan->outcome('changed', 'location_exists'));
            }
            $found = $cafca->scalar($this->sql('warehouse_id', $driver), [$plan->warehouse]);
            if ($found === null) {
                throw new CafcaAbort($plan->outcome('refused', 'warehouse_unknown'));
            }
            $locationId = (int) $found;
            $plan = $plan->withLocationId($locationId);
            $expected = '0';

            $this->exactlyOne($plan, $cafca->affectingStatement($this->sql('insert_row', $driver), [...$key, $locationId, $plan->position, 0, $plan->login, $now]));
        }

        // (a) the row being counted: exactly one, still holding what the user saw
        $rows = $cafca->select($this->sql('lock_row', $driver), [...$key, $locationId, $plan->position]);
        if (count($rows) !== 1) {
            throw new CafcaAbort($plan->outcome('changed', 'row_missing'));
        }
        if (! $this->same($rows[0]->qty_on_stock, $expected)) {
            throw new CafcaAbort($plan->outcome('changed', 'quantity_changed'));
        }

        // 5b: a movement in CAFCA after the count is not overwritten, unless the user forces it
        $moves = (int) $cafca->scalar($this->sql('count_moves', $driver), [...$key, $this->stamp($plan->countedAt, $driver)]);
        if ($moves > 0 && ! $plan->force) {
            throw new CafcaAbort($plan->outcome('moved', 'movement_after_count'));
        }

        $article = $cafca->select($this->sql('cost_price', $driver), $key);
        if (count($article) !== 1) {
            throw new CafcaAbort($plan->outcome('changed', 'article_missing'));
        }
        $costPrice = $article[0]->costprice === null ? null : (float) $article[0]->costprice;

        $id = $this->nextId($cafca, $attempt);
        $this->exactlyOne($plan, $cafca->affectingStatement($this->sql('insert_history', $driver), [
            $id, ...$key, (float) $plan->after, $costPrice, $locationId, $plan->position, $now, $now, $now, $now, $plan->login, $plan->login, $plan->login,
        ]));
        $this->exactlyOne($plan, $cafca->affectingStatement($this->sql('update_row', $driver), [
            (float) $plan->after, $plan->login, $now, ...$key, $locationId, $plan->position,
        ]));

        return $plan->outcome('sent', null, $id, $moves > 0);
    }

    /** MAX(id)+1 (the id is not an identity column; the primary key rejects a race and the caller retries). */
    protected function nextId(Connection $connection, int $attempt): int
    {
        return (int) $connection->scalar($this->sql('next_id', $connection->getDriverName()));
    }

    private function exactlyOne(CafcaWritePlan $plan, int $affected): void
    {
        if ($affected !== 1) {
            throw new CafcaAbort($plan->outcome('failed', 'unexpected_row_count'));
        }
    }

    private function sql(string $statement, string $driver): string
    {
        return self::STATEMENTS[$statement][$driver === 'sqlsrv' ? 0 : 1];
    }

    /** CAFCA stores local times; SQL Server needs the unambiguous ISO form whatever its DATEFORMAT. */
    private function stamp(Carbon $time, string $driver): string
    {
        return $time->copy()->setTimezone((string) config('magazijn.cafca_writeback.timezone', 'Europe/Brussels'))
            ->format($driver === 'sqlsrv' ? 'Y-m-d\TH:i:s' : 'Y-m-d H:i:s');
    }

    private function same(mixed $live, mixed $expected): bool
    {
        return is_numeric($live) && is_numeric($expected) && abs(round((float) $live, 3) - round((float) $expected, 3)) < 0.0005;
    }

    private function isDuplicateKey(QueryException $e): bool
    {
        $message = strtolower($e->getMessage());

        return $e->getCode() === '23000' || str_contains($message, 'primary key') || str_contains($message, 'unique constraint') || str_contains($message, 'duplicate key');
    }

    private function rollBack(Connection $cafca): void
    {
        try {
            $cafca->rollBack();
        } catch (Throwable) {
            // XACT_ABORT may already have ended the transaction on the server
        }
    }
}
