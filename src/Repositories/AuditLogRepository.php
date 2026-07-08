<?php

namespace LoyaltySystem\Repositories;

use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Services\AuditLogger;
use WHMCS\Database\Capsule;

/**
 * Phase 11.3 — Read-side companion to AuditLogger.
 *
 * Powers the admin "Audit Logs" page. Every public method runs a
 * narrow, indexed query — the four filter dimensions each map to a
 * composite index built by migration 0020.
 */
class AuditLogRepository
{
    const TABLE = AuditLogger::TABLE;

    /**
     * Filtered listing for the admin UI.
     *
     * @param array $filters {
     *     client_id?:   int,
     *     event_types?: string[],          (whitelist-validated against AuditEvents)
     *     severity?:    'info'|'warning'|'error',
     *     from_date?:   'YYYY-MM-DD',
     *     to_date?:     'YYYY-MM-DD',
     *     search?:      string             (full-text-like over message + context)
     * }
     * @param int $limit
     * @param int $offset
     * @return array{rows: object[], total: int}
     */
    public function search(array $filters = [], $limit = 50, $offset = 0)
    {
        $base = Capsule::table(self::TABLE);
        $base = $this->applyFilters($base, $filters);

        $countQ = clone $base;
        $total = (int) $countQ->count();

        $rows = $base
            ->orderBy('id', 'desc')
            ->limit((int) $limit)
            ->offset((int) $offset)
            ->get()
            ->all();

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Stream rows for CSV export — wrapped in a generator-equivalent
     * via chunked SELECTs so a 100k-row export doesn't OOM PHP.
     *
     * @param array $filters Same shape as search().
     * @param int   $chunk
     * @return \Generator<object>
     */
    public function exportStream(array $filters = [], $chunk = 1000)
    {
        $offset = 0;
        while (true) {
            $base = Capsule::table(self::TABLE);
            $base = $this->applyFilters($base, $filters);
            $rows = $base
                ->orderBy('id', 'desc')
                ->limit($chunk)
                ->offset($offset)
                ->get()
                ->all();
            if (empty($rows)) {
                break;
            }
            foreach ($rows as $row) {
                yield $row;
            }
            if (count($rows) < $chunk) {
                break;
            }
            $offset += $chunk;
        }
    }

    /**
     * Distinct event_types currently present in the table — used
     * by the filter dropdown so admins only see options that
     * actually appear in their data.
     *
     * @return string[]
     */
    public function distinctEventTypes()
    {
        try {
            $rows = Capsule::table(self::TABLE)
                ->select('event_type')
                ->distinct()
                ->orderBy('event_type')
                ->get(['event_type']);
            $out = [];
            foreach ($rows as $r) {
                $out[] = (string) $r->event_type;
            }
            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Total row count + per-severity breakdown — for the page header.
     *
     * @return array{total: int, by_severity: array<string,int>, oldest: ?string, newest: ?string}
     */
    public function summary()
    {
        try {
            $total = (int) Capsule::table(self::TABLE)->count();
            $bySeverity = ['info' => 0, 'warning' => 0, 'error' => 0];
            $rows = Capsule::table(self::TABLE)
                ->select('severity', Capsule::raw('COUNT(*) AS total'))
                ->groupBy('severity')
                ->get();
            foreach ($rows as $r) {
                $s = (string) $r->severity;
                if (isset($bySeverity[$s])) {
                    $bySeverity[$s] = (int) $r->total;
                }
            }
            $oldest = Capsule::table(self::TABLE)->min('created_at');
            $newest = Capsule::table(self::TABLE)->max('created_at');
            return [
                'total' => $total,
                'by_severity' => $bySeverity,
                'oldest' => $oldest,
                'newest' => $newest,
            ];
        } catch (\Throwable $e) {
            return ['total' => 0, 'by_severity' => ['info' => 0, 'warning' => 0, 'error' => 0], 'oldest' => null, 'newest' => null];
        }
    }

    /**
     * Phase 15 — Truncate the ENTIRE audit log. Returns the number of
     * rows that were present before truncation (for the audit marker).
     *
     * ╔══════════════════════════════════════════════════════════════╗
     * ║  ABSOLUTE TABLE SAFETY                                        ║
     * ║  The target is the compile-time constant self::TABLE          ║
     * ║  (= AuditLogger::TABLE = 'mod_loyalty_audit_logs') — never a  ║
     * ║  parameter, never derived from input. assertTableSafe() runs  ║
     * ║  FIRST (literal match + mod_loyalty_ prefix + information_     ║
     * ║  schema existence). The TRUNCATE is scoped to that one        ║
     * ║  literal table, so cross-table loss is structurally           ║
     * ║  impossible — there is no WHERE to get wrong and no other     ║
     * ║  table name in scope.                                         ║
     * ╚══════════════════════════════════════════════════════════════╝
     *
     * @return int rows present before truncation
     */
    public function purgeAll()
    {
        $this->assertTableSafe();
        $count = (int) Capsule::table(self::TABLE)->count();
        Capsule::table(self::TABLE)->truncate();
        return $count;
    }

    /**
     * Guard: confirm the target table is exactly our audit log before
     * any destructive statement. Throws on any anomaly.
     */
    private function assertTableSafe()
    {
        if (self::TABLE !== 'mod_loyalty_audit_logs') {
            throw new \RuntimeException('Audit purge safety check failed: TABLE constant altered.');
        }
        if (strpos(self::TABLE, 'mod_loyalty_') !== 0) {
            throw new \RuntimeException('Audit purge safety check failed: table outside mod_loyalty_ namespace.');
        }
        $exists = Capsule::selectOne(
            'SELECT TABLE_NAME FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [self::TABLE]
        );
        if (empty($exists) || (string) $exists->TABLE_NAME !== self::TABLE) {
            throw new \RuntimeException('Audit purge safety check failed: target table not found.');
        }
    }

    // ─── Internals ────────────────────────────────────────────────

    /**
     * Apply the filter dimensions to a query builder. Each branch is
     * whitelist-validated; unknown filter values are dropped silently
     * so a malformed URL param can never inject SQL.
     */
    private function applyFilters($query, array $filters)
    {
        if (!empty($filters['client_id'])) {
            $cid = (int) $filters['client_id'];
            if ($cid > 0) {
                $query->where('client_id', $cid);
            }
        }

        if (!empty($filters['event_types']) && is_array($filters['event_types'])) {
            $clean = [];
            foreach ($filters['event_types'] as $t) {
                if (AuditEvents::isKnown((string) $t)) {
                    $clean[] = (string) $t;
                }
            }
            if (!empty($clean)) {
                $query->whereIn('event_type', $clean);
            }
        }

        if (!empty($filters['severity']) && in_array($filters['severity'], ['info', 'warning', 'error'], true)) {
            $query->where('severity', (string) $filters['severity']);
        }

        if (!empty($filters['from_date'])) {
            $from = $this->normaliseDate((string) $filters['from_date'], '00:00:00');
            if ($from !== null) {
                $query->where('created_at', '>=', $from);
            }
        }
        if (!empty($filters['to_date'])) {
            $to = $this->normaliseDate((string) $filters['to_date'], '23:59:59');
            if ($to !== null) {
                $query->where('created_at', '<=', $to);
            }
        }

        if (!empty($filters['search'])) {
            $term = trim((string) $filters['search']);
            if ($term !== '') {
                $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $term) . '%';
                $query->where(function ($q) use ($like) {
                    $q->where('message', 'LIKE', $like)
                      ->orWhere('context', 'LIKE', $like);
                });
            }
        }

        return $query;
    }

    /**
     * 'YYYY-MM-DD' → 'YYYY-MM-DD HH:MM:SS'. Returns null for
     * malformed input so a bad URL never widens the query.
     */
    private function normaliseDate($raw, $time)
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) !== 1) {
            return null;
        }
        $ts = strtotime($raw . ' ' . $time);
        if ($ts === false) {
            return null;
        }
        return date('Y-m-d H:i:s', $ts);
    }
}
