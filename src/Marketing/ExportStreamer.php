<?php

namespace LoyaltySystem\Marketing;

/**
 * Phase 12 — CSV streaming + chunked file writing for marketing exports.
 *
 * Two output modes:
 *
 *   streamToBrowser($cursor)
 *       Writes the CSV directly to php://output. Sends appropriate
 *       headers, disables PHP output buffering, writes the UTF-8 BOM
 *       (Excel compatibility on Windows), writes the header row, then
 *       iterates the cursor generator yielding one row at a time.
 *       Returns the row count.
 *
 *   writeToFile($cursor, $absolutePath)
 *       Writes the CSV to disk at the given path. Same row format.
 *       Used by the background-export cron. Returns the row count.
 *
 * ─── Why both modes ───────────────────────────────────────────────
 *
 * For segments under 10k rows the streaming-to-browser path is
 * fastest: no intermediate file, no cron delay. For larger segments
 * the writeToFile path runs in the cron and the admin downloads
 * later via a separate controller endpoint that serves the file.
 *
 * ─── CSV format ───────────────────────────────────────────────────
 *
 * Columns (Phase 12 decision answer #1 — clean identity + a few
 * relevant segment metrics):
 *
 *   client_id       integer
 *   first_name      string
 *   last_name       string
 *   email           string
 *   phone           string (raw, no formatting — ESPs reformat)
 *   country         ISO code
 *   client_status   Active / Inactive / Closed
 *   current_tier    tier name or '' if none
 *   points_balance  integer
 *
 * UTF-8 BOM at file start.
 */
class ExportStreamer
{
    /**
     * Header row in the order CSV columns are written.
     */
    const HEADER = [
        'client_id', 'first_name', 'last_name', 'email', 'phone',
        'country', 'client_status', 'current_tier', 'points_balance',
    ];

    /**
     * Stream the cursor to php://output as a CSV download.
     *
     * @param \Generator $cursor   yields object rows from SegmentationEngine::cursor()
     * @param string     $filename suggested download filename
     * @return int                  number of rows written
     */
    public function streamToBrowser(\Generator $cursor, $filename = null)
    {
        $filename = $filename ?: ('loyalty-segment-' . date('Y-m-d-His') . '.csv');

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, max-age=0');
        header('Pragma: no-cache');

        // Drop any pre-existing output buffers so the CSV streams
        // straight to the client. WHMCS admin pages often run
        // through layered output buffers.
        while (ob_get_level() > 0) { @ob_end_clean(); }

        $fh = fopen('php://output', 'w');
        if ($fh === false) {
            return 0;
        }

        // UTF-8 BOM so Excel opens the file with the correct
        // encoding on Windows.
        fwrite($fh, "\xEF\xBB\xBF");

        return $this->writeStream($cursor, $fh);
    }

    /**
     * Write the cursor to a file on disk.
     *
     * @param \Generator $cursor       yields object rows
     * @param string     $absolutePath where to write the file
     * @return int                      number of rows written
     */
    public function writeToFile(\Generator $cursor, $absolutePath)
    {
        $dir = dirname($absolutePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $fh = fopen($absolutePath, 'w');
        if ($fh === false) {
            throw new \RuntimeException("Failed to open export file for writing: {$absolutePath}");
        }
        try {
            fwrite($fh, "\xEF\xBB\xBF");
            return $this->writeStream($cursor, $fh);
        } finally {
            fclose($fh);
        }
    }

    /**
     * Common writer used by both streaming modes. Writes the header,
     * iterates the cursor, returns the row count.
     */
    private function writeStream(\Generator $cursor, $fh)
    {
        fputcsv($fh, self::HEADER);

        $count = 0;
        foreach ($cursor as $row) {
            fputcsv($fh, $this->rowToFields($row));
            $count++;

            // Flush periodically so the browser sees streamed output
            // (matters for the streaming-to-browser path only; harmless
            // for file writes).
            if ($count % 100 === 0) {
                @fflush($fh);
            }
        }
        @fflush($fh);

        return $count;
    }

    /**
     * Map a row object from SegmentationEngine::cursor() to the CSV
     * field array. Order MUST match self::HEADER exactly.
     */
    private function rowToFields($row)
    {
        return [
            isset($row->client_id)      ? (int) $row->client_id           : 0,
            isset($row->firstname)      ? (string) $row->firstname        : '',
            isset($row->lastname)       ? (string) $row->lastname         : '',
            isset($row->email)          ? (string) $row->email            : '',
            isset($row->phonenumber)    ? (string) $row->phonenumber      : '',
            isset($row->country)        ? (string) $row->country          : '',
            isset($row->client_status)  ? (string) $row->client_status    : '',
            isset($row->current_tier)   ? (string) $row->current_tier     : '',
            isset($row->points_balance) ? number_format((float) $row->points_balance, 2, '.', '') : '0.00',
        ];
    }
}
