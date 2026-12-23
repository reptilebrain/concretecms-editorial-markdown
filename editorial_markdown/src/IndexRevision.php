<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Database\Connection\Connection;

defined('C5_EXECUTE') or die('Access Denied.');

final class IndexRevision
{
    private const MAX_DIGEST_BYTES = 4194304;
    private const ROW_DIGEST_BYTES = 64;

    // These are runtime bookkeeping, outside the editorial sources.
    private const BOOKKEEPING = ['Logs', 'Sessions', 'SystemDatabaseQueryLog', 'EditorialMarkdownExports', 'EditorialMarkdownScan', 'EditorialMarkdownEdges', 'EditorialMarkdownSignals', 'EditorialMarkdownJobs'];

    public function __construct(private Connection $database) {}

    public function read(array $settings): ?string
    {
        try {
            $config = app('config');
            if ($this->database->isTransactionActive()
                || !($settings['index_snapshot'] ?? $config->get('editorial_markdown_index.enabled', false))) {
                return null;
            }
            return $this->fingerprint(
                $settings,
                $settings['index_snapshot_files'] ?? $config->get('editorial_markdown_index.files', []),
            );
        } catch (\Throwable) {
            return null;
        }
    }

    private function exceedsCapacity(): bool
    {
        // Check before loading column metadata. The probe can veto reuse, never authorize it.
        $tables = $this->database->fetchFirstColumn(
            "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'",
        );
        $limit = intdiv(self::MAX_DIGEST_BYTES, self::ROW_DIGEST_BYTES);
        $probes = [];
        foreach (array_diff($tables, self::BOOKKEEPING) as $table) {
            $probes[] = '(SELECT 1 FROM ' . $this->database->quoteIdentifier($table) . ' LIMIT 1 OFFSET ' . $limit . ')';
        }
        return !$probes || (bool) $this->database->fetchOne(implode(' UNION ALL ', $probes) . ' LIMIT 1');
    }

    private function fingerprint(array $settings, array $filesToWatch): ?string
    {
        if ($this->database->fetchOne('SELECT 1 FROM PermissionDurationObjects LIMIT 1') || $this->exceedsCapacity()) {
            return null;
        }
        $now = app('helper/date')->getOverridableNow();
        $schedule = $this->database->fetchAssociative(
            'SELECT COUNT(CASE WHEN cvPublishDate <= ? THEN 1 END) AS started, '
            . 'COUNT(CASE WHEN cvPublishEndDate < ? THEN 1 END) AS ended '
            . 'FROM CollectionVersions WHERE cvIsApproved = 1',
            [$now, $now],
        );
        $columns = $this->database->fetchAllAssociative(
            'SELECT c.TABLE_NAME, c.COLUMN_NAME, c.COLUMN_TYPE FROM information_schema.COLUMNS c '
            . 'JOIN information_schema.TABLES t USING (TABLE_SCHEMA, TABLE_NAME) '
            . "WHERE c.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE = 'BASE TABLE' "
            . 'ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION',
        );
        $tables = [];
        foreach ($columns as $column) {
            if (!in_array($column['TABLE_NAME'], self::BOOKKEEPING, true)) {
                $tables[$column['TABLE_NAME']][] = $column['COLUMN_NAME'];
            }
        }
        if (!$tables) {
            return null;
        }
        $queries = [];
        foreach ($tables as $table => $names) {
            $values = array_map(fn(string $name): string
                => "COALESCE(HEX(CAST(" . $this->database->quoteIdentifier($name) . " AS BINARY)), 'N')", $names);
            $row = "SHA2(CONCAT_WS(',', " . implode(', ', $values) . '), 256)';
            $ordered = "GROUP_CONCAT($row ORDER BY $row SEPARATOR '')";
            $queries[] = 'SELECT COUNT(*) AS rows_count, LENGTH(' . $ordered . ') AS bytes_count, '
                . 'SHA2(' . $ordered . ', 256) AS digest FROM ' . $this->database->quoteIdentifier($table);
        }
        // A single statement reads one database snapshot, including concurrent commits as seen by this request.
        $digests = $this->database->fetchAllAssociative(
            'SET STATEMENT group_concat_max_len = ' . self::MAX_DIGEST_BYTES . ' FOR ' . implode(' UNION ALL ', $queries),
        );
        if (count($digests) !== count($tables)) {
            return null;
        }
        // Tables can grow after the probe. Check the actual bytes in the fingerprint statement.
        foreach ($digests as $digest) {
            if ((int) $digest['rows_count'] * self::ROW_DIGEST_BYTES !== (int) $digest['bytes_count']) {
                return null;
            }
        }
        $files = [];
        foreach (array_merge([
            __FILE__,
            __DIR__ . '/ArticleSource.php',
            __DIR__ . '/ExportStore.php',
            __DIR__ . '/EditorialHtml.php',
            $settings['dependency_lock'],
        ], $filesToWatch) as $path) {
            if (!is_string($path) || !is_readable($path) || !($hash = hash_file('sha256', $path))) {
                return null;
            }
            $files[$path] = $hash;
        }
        return hash('sha256', serialize([$settings, $schedule, $columns, $digests, $files]));
    }
}
