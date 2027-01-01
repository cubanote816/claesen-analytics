<?php

namespace App\Database;

use Illuminate\Database\Connection;
use Illuminate\Database\SqlServerConnection;
use Illuminate\Support\Facades\Log;

/**
 * CLA-846 — safety net for the read-only CAFCA ERP (every `sqlsrv` connection).
 *
 * The SQL Server login is db_owner, so the database does not protect us; the real
 * fix is a read-only login. Until then this guard runs BEFORE every statement
 * (Connection::beforeExecuting) and fails closed: only SELECT / WITH statements
 * containing no write/DDL/exec keyword are allowed.
 */
final class CafcaReadOnlyGuard
{
    private const DENYLIST = [
        'insert', 'update', 'delete', 'merge', 'truncate', 'drop', 'alter', 'create',
        'exec', 'execute', 'grant', 'revoke', 'deny', 'into', 'bulk', 'backup', 'restore',
        'dbcc', 'openrowset', 'opendatasource', 'openquery', 'use', 'kill', 'shutdown',
        'reconfigure',
    ];

    private const MAX_SQL_IN_MESSAGE = 200;

    /** Make every connection whose driver is sqlsrv a guarded SqlServerConnection. */
    public static function register(): void
    {
        Connection::resolverFor('sqlsrv', function ($connection, $database, $prefix, $config) {
            $conn = new SqlServerConnection($connection, $database, $prefix, $config);

            return $conn->beforeExecuting(
                static function (string $query, array $bindings, Connection $c): void {
                    self::assertReadOnly((string) $c->getName(), $query);
                }
            );
        });
    }

    public static function assertReadOnly(string $connectionName, string $sql): void
    {
        if (self::isReadOnly($sql)) {
            return;
        }

        $excerpt = mb_substr($sql, 0, self::MAX_SQL_IN_MESSAGE);
        $message = "Blocked non-read SQL on read-only connection [{$connectionName}]: {$excerpt}";

        Log::critical($message, ['connection' => $connectionName]);

        throw new CafcaWriteAttemptException($message);
    }

    public static function isReadOnly(string $sql): bool
    {
        $normalized = self::normalize($sql);

        if ($normalized === null || $normalized === '') {
            return false;
        }

        preg_match_all('/[a-z_][a-z0-9_]*/', strtolower($normalized), $m);
        $words = $m[0];

        if ($words === [] || ! in_array($words[0], ['select', 'with'], true)) {
            return false;
        }

        return array_intersect($words, self::DENYLIST) === [];
    }

    /**
     * Strip comments, string literals and quoted identifiers.
     * Returns null (fail closed) for an unterminated block comment.
     */
    private static function normalize(string $sql): ?string
    {
        $out = '';
        $len = strlen($sql);
        $i = 0;

        while ($i < $len) {
            $ch = $sql[$i];
            $next = $sql[$i + 1] ?? '';

            if ($ch === '-' && $next === '-') {
                $end = strpos($sql, "\n", $i);
                $i = $end === false ? $len : $end + 1;
                $out .= ' ';
            } elseif ($ch === '/' && $next === '*') {
                // T-SQL block comments nest: /* a /* b */ c */ is one comment.
                $depth = 1;
                $i += 2;
                while ($i < $len && $depth > 0) {
                    $pair = substr($sql, $i, 2);
                    if ($pair === '/*') {
                        $depth++;
                        $i += 2;
                    } elseif ($pair === '*/') {
                        $depth--;
                        $i += 2;
                    } else {
                        $i++;
                    }
                }
                if ($depth > 0) {
                    return null; // unterminated comment: SQL Server rejects it; fail closed
                }
                $out .= ' ';
            } elseif ($ch === "'" || $ch === '"' || $ch === '[') {
                $close = $ch === '[' ? ']' : $ch;
                $i++;
                while ($i < $len) {
                    if ($sql[$i] === $close) {
                        if (($sql[$i + 1] ?? '') === $close) { // escaped '' "" ]]
                            $i += 2;

                            continue;
                        }
                        $i++;
                        break;
                    }
                    $i++;
                }
                $out .= ' ';
            } else {
                $out .= $ch;
                $i++;
            }
        }

        return trim($out);
    }
}
