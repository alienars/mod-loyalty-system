<?php

namespace LoyaltySystem\Marketing;

use WHMCS\Database\Capsule;

/**
 * Phase 12 — Segmentation engine orchestrator.
 *
 * Wraps SegmentationCompiler with the production guardrails approved
 * in the Phase 12 decision matrix.
 *
 * ─── Phase 13 hotfix — visibility + sorting ─────────────────────────
 *
 * The previous post-deploy hotfix replaced raw `Capsule::select()` +
 * MAX_EXECUTION_TIME hint with Capsule's query-builder + whereRaw().
 * Reporters still observe a bypass on a "Status = Inactive AND Tier =
 * Gold" preview, so we now ALWAYS return:
 *
 *   • `sql_where`       — the exact WHERE fragment passed to whereRaw
 *   • `bindings`        — the positional bind values
 *   • `interpolated_sql` — bindings spliced into the WHERE string for
 *                          one-glance debugging (NEVER executed; for
 *                          human inspection only — never trust it as
 *                          a real query, the real query is parameterised)
 *
 * This lets the UI display the compiled SQL beneath the preview table,
 * and lets server-side logs capture every preview run.
 *
 * The new preview() also accepts a sort spec:
 *
 *   $opts = ['sort_by' => 'client_id', 'sort_dir' => 'asc']
 *
 * SORT_WHITELIST below caps the allowed columns — anything else falls
 * back to the safe default (client_id ASC). Direction is normalised to
 * asc/desc; anything else also falls back to asc.
 */
class SegmentationEngine
{
    const PREVIEW_ROWS       = 100;
    const CURSOR_CHUNK       = 1000;
    const STREAM_THRESHOLD   = 10000;

    /**
     * MySQL MAX_EXECUTION_TIME hint for interactive preview/count queries (milliseconds).
     * Protects the production DB from runaway scans. The cron cursor() path is intentionally
     * excluded — background jobs may legitimately run longer.
     * MariaDB ignores this hint (it uses a different syntax); behaviour degrades gracefully.
     */
    const PREVIEW_TIMEOUT_MS = 15000;

    /**
     * Sort column whitelist. Maps the UI-facing key to the actual
     * SQL column expression. Keys MUST stay stable — saved segments
     * may reference them in the future.
     */
    const SORT_WHITELIST = [
        'client_id'   => 'tblclients.id',
        'firstname'   => 'tblclients.firstname',
        'lastname'    => 'tblclients.lastname',
        'email'       => 'tblclients.email',
        'signup_date' => 'tblclients.datecreated',
        'country'     => 'tblclients.country',
        'status'      => 'tblclients.status',
    ];

    const SELECT_COLUMNS = "tblclients.id AS client_id, "
                         . "tblclients.firstname, "
                         . "tblclients.lastname, "
                         . "tblclients.email, "
                         . "tblclients.phonenumber, "
                         . "tblclients.country, "
                         . "tblclients.status AS client_status, "
                         . "tblclients.datecreated AS signup_date, "
                         . "(SELECT COALESCE(t.name, '') FROM mod_loyalty_client_tiers ct "
                         . "  JOIN mod_loyalty_tiers t ON t.id = ct.tier_id "
                         . "  WHERE ct.client_id = tblclients.id LIMIT 1) AS current_tier, "
                         . "(SELECT COALESCE(SUM(tx.remaining_amount), 0) FROM mod_loyalty_transactions tx "
                         . "  WHERE tx.client_id = tblclients.id AND tx.remaining_amount > 0) AS points_balance";

    /** @var SegmentationCompiler */
    private $compiler;

    public function __construct(SegmentationCompiler $compiler)
    {
        $this->compiler = $compiler;
    }

    /**
     * Preview the first PREVIEW_ROWS rows for a filter spec, plus the
     * total count.
     *
     * @param array $spec  Filter spec — see SegmentationCompiler docblock.
     * @param array $opts  Optional: ['sort_by' => ..., 'sort_dir' => ...]
     * @return array{
     *   rows: object[],
     *   total: int,
     *   silent_drop: bool,
     *   compiled_items: int,
     *   sql_where: string,
     *   bindings: array,
     *   interpolated_sql: string,
     *   sort_by: string,
     *   sort_dir: string
     * }
     */
    public function preview(array $spec, array $opts = [])
    {
        $compiled = $this->compiler->compile($spec);
        list($sortCol, $sortDir, $sortKey) = $this->resolveSort($opts);

        try {
            $rows = Capsule::table('tblclients')
                ->selectRaw('/*+ MAX_EXECUTION_TIME(' . self::PREVIEW_TIMEOUT_MS . ') */ ' . self::SELECT_COLUMNS)
                ->whereRaw($compiled['sql_where'], $compiled['bindings'])
                ->orderByRaw($sortCol . ' ' . $sortDir)
                ->limit(self::PREVIEW_ROWS)
                ->get()
                ->all();
        } catch (\Throwable $e) {
            throw $this->wrapQueryException($e);
        }

        try {
            $total = $this->count($spec);
        } catch (\Throwable $e) {
            throw $this->wrapQueryException($e);
        }
        $interpolated = $this->interpolateForDebug($compiled['sql_where'], $compiled['bindings']);

        // Phase 13 hotfix: always log every preview run so the audit
        // trail captures the exact SQL the engine generated. This
        // turns the "filters ignored" class of bug from invisible
        // into an easy single-log-line investigation.
        $this->logPreview($spec, $compiled, $interpolated, $total, $sortKey, $sortDir);

        return [
            'rows'             => $rows,
            'total'            => $total,
            'silent_drop'      => !empty($compiled['silent_drop']),
            'compiled_items'   => isset($compiled['compiled_items']) ? (int) $compiled['compiled_items'] : 0,
            // Phase 13 hotfix: ground-truth visibility into the SQL
            // the engine is actually running. The UI uses these to
            // render a collapsible "Compiled SQL" panel beneath the
            // preview table.
            'sql_where'        => (string) $compiled['sql_where'],
            'bindings'         => array_values($compiled['bindings']),
            'interpolated_sql' => $interpolated,
            'sort_by'          => $sortKey,
            'sort_dir'         => $sortDir,
        ];
    }

    /**
     * Total row count for the segment.
     * Carries the same MAX_EXECUTION_TIME hint as preview() — both are interactive paths.
     */
    public function count(array $spec)
    {
        $compiled = $this->compiler->compile($spec);
        try {
            return (int) Capsule::table('tblclients')
                ->selectRaw('/*+ MAX_EXECUTION_TIME(' . self::PREVIEW_TIMEOUT_MS . ') */ COUNT(*) AS agg')
                ->whereRaw($compiled['sql_where'], $compiled['bindings'])
                ->value('agg');
        } catch (\Throwable $e) {
            throw $this->wrapQueryException($e);
        }
    }

    /**
     * Stream every matching row, in 1000-row keyset-paginated chunks.
     *
     * @return \Generator<object>
     */
    public function cursor(array $spec, array $opts = [])
    {
        $compiled = $this->compiler->compile($spec);
        list($sortCol, $sortDir, ) = $this->resolveSort($opts);
        $lastId = 0;

        while (true) {
            $chunk = Capsule::table('tblclients')
                ->selectRaw(self::SELECT_COLUMNS)
                ->whereRaw($compiled['sql_where'], $compiled['bindings'])
                ->where('tblclients.id', '>', $lastId)
                ->orderByRaw('tblclients.id asc')   // keyset pagination demands id ASC
                ->limit(self::CURSOR_CHUNK)
                ->get()
                ->all();

            if (empty($chunk)) {
                break;
            }
            foreach ($chunk as $row) {
                yield $row;
                $lastId = (int) $row->client_id;
            }
            if (count($chunk) < self::CURSOR_CHUNK) {
                break;
            }
        }
    }

    public function shouldUseBackgroundJob($totalCount)
    {
        return (int) $totalCount > self::STREAM_THRESHOLD;
    }

    // ─── Internal helpers ────────────────────────────────────────────

    /**
     * Resolve the sort spec, falling back to id ASC on any unknown
     * column or direction.
     *
     * @return array [sqlColumn, sqlDirection, originalKey]
     */
    private function resolveSort(array $opts)
    {
        $key = isset($opts['sort_by']) ? (string) $opts['sort_by'] : 'client_id';
        $dir = isset($opts['sort_dir']) ? strtolower((string) $opts['sort_dir']) : 'asc';

        if (!isset(self::SORT_WHITELIST[$key])) {
            $key = 'client_id';
        }
        if ($dir !== 'desc') {
            $dir = 'asc';
        }
        return [self::SORT_WHITELIST[$key], $dir, $key];
    }

    /**
     * Splice bindings into the WHERE string for human-readable debug
     * output. NEVER executed as SQL — the real query uses the
     * parameterised form. This is purely a debugging convenience so
     * the reporter can paste the result into a SQL client to verify
     * the filters compile the way they expect.
     */
    private function interpolateForDebug($sql, array $bindings)
    {
        $i = 0;
        return preg_replace_callback('/\?/', function () use ($bindings, &$i) {
            if (!array_key_exists($i, $bindings)) {
                $i++;
                return '?';
            }
            $v = $bindings[$i++];
            if (is_int($v) || is_float($v)) {
                return (string) $v;
            }
            if (is_bool($v)) {
                return $v ? '1' : '0';
            }
            if ($v === null) {
                return 'NULL';
            }
            return "'" . str_replace("'", "''", (string) $v) . "'";
        }, $sql);
    }

    /**
     * Detect DB-level query timeout exceptions and rethrow with a human-readable message.
     * MySQL 5.7.8+ raises error 3024 (ER_QUERY_TIMEOUT) when the optimizer hint fires.
     * MariaDB raises 1969 (ER_STATEMENT_TIMEOUT) via max_statement_time.
     */
    private function wrapQueryException(\Throwable $e)
    {
        $msg  = $e->getMessage();
        $code = $e instanceof \Illuminate\Database\QueryException ? (string) $e->getCode() : '';
        $isTimeout = in_array($code, ['3024', '1969'], true)
            || stripos($msg, 'execution time exceeded') !== false
            || stripos($msg, 'max_statement_time')      !== false
            || stripos($msg, 'query was killed')        !== false;

        if ($isTimeout) {
            $secs = (int) (self::PREVIEW_TIMEOUT_MS / 1000);
            return new \RuntimeException(
                "Preview timed out after {$secs}s. The current filters are scanning too many rows. "
                . "Try adding more filters to narrow the results, then run preview again.",
                0,
                $e
            );
        }
        return $e;
    }

    /**
     * Write a one-line summary of the preview run to PHP error_log.
     * Captured in WHMCS's configured error log; lets ops reconstruct
     * what was executed without enabling per-query logging at the
     * MySQL level.
     */
    private function logPreview(array $spec, array $compiled, $interpolated, $total, $sortKey, $sortDir)
    {
        try {
            $line = sprintf(
                '[LoyaltySystem][Marketing][preview] sort=%s/%s total=%d items=%d silent_drop=%s spec=%s sql=%s',
                $sortKey,
                $sortDir,
                $total,
                (int) (isset($compiled['compiled_items']) ? $compiled['compiled_items'] : 0),
                !empty($compiled['silent_drop']) ? '1' : '0',
                json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $interpolated
            );
            error_log($line);
        } catch (\Throwable $e) {
            // Logging is best-effort — never block a preview on it.
        }
    }
}
