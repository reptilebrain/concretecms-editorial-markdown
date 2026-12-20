<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Database\Connection\Connection;
use RuntimeException;

defined('C5_EXECUTE') or die('Access Denied.');

final class QueueSchema
{
    private const OWNER = 'editorial_markdown.queue.v1';
    public const TABLES = [
        'EditorialMarkdownExports' => '(
            site INT UNSIGNED NOT NULL, page INT UNSIGNED NOT NULL, versionID INT UNSIGNED NOT NULL,
            pathHash BINARY(64) NOT NULL, fingerprint BINARY(64) NOT NULL, digest BINARY(64) NOT NULL,
            generation BIGINT UNSIGNED NOT NULL, ready TINYINT NOT NULL,
            PRIMARY KEY(site,page), UNIQUE KEY byPath(site,pathHash)
        ) ENGINE=InnoDB',
        'EditorialMarkdownScan' => '(
            site INT PRIMARY KEY, afterID INT NOT NULL, revision BIGINT NOT NULL
        ) ENGINE=InnoDB',
        'EditorialMarkdownEdges' => '(
            site INT, kind VARCHAR(12), resourceID INT, page INT,
            PRIMARY KEY(site,kind,resourceID,page), KEY byPage(site,page)
        ) ENGINE=InnoDB',
        'EditorialMarkdownSignals' => '(
            site INT, kind VARCHAR(12), resourceID INT, cursorID INT DEFAULT 0,
            replay TINYINT DEFAULT 0, ticket BIGINT UNSIGNED AUTO_INCREMENT,
            PRIMARY KEY(ticket), UNIQUE KEY resource(site,kind,resourceID), KEY nextSignal(site,ticket)
        ) ENGINE=InnoDB',
        'EditorialMarkdownJobs' => '(
            site INT, page INT, revision BIGINT DEFAULT 1, attempts INT DEFAULT 0,
            due BIGINT DEFAULT 0, token CHAR(32) DEFAULT NULL,
            failedAt BIGINT DEFAULT NULL, failureStage VARCHAR(16) DEFAULT NULL,
            jobID BIGINT AUTO_INCREMENT UNIQUE, PRIMARY KEY(site,page), KEY byJob(site,jobID), KEY dueWork(site,due,page)
        ) ENGINE=InnoDB',
    ];

    public function __construct(private Connection $db) {}

    private function owned(): array
    {
        $tables = $this->db->fetchAllKeyValue('SELECT TABLE_NAME, TABLE_COMMENT FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (?)', [array_keys(self::TABLES)], [Connection::PARAM_STR_ARRAY]);
        foreach ($tables as $name => $owner) {
            if ($owner !== self::OWNER || !isset(self::TABLES[$name])) {
                throw new RuntimeException('Conflicting Markdown queue table: ' . $name);
            }
        }
        return $tables;
    }

    public function install(): void
    {
        foreach (array_diff_key(self::TABLES, $this->owned()) as $name => $definition) {
            $this->db->executeStatement("CREATE TABLE $name $definition COMMENT='" . self::OWNER . "'");
        }
        $this->db->executeStatement('INSERT INTO EditorialMarkdownScan VALUES (?,0,0) ON DUPLICATE KEY UPDATE site=VALUES(site)', [
            (int) app('site')->getDefault()->getSiteID(),
        ]);
    }

    public function uninstall(): void
    {
        $tables = $this->owned();
        if ($tables) {
            $this->db->executeStatement('DROP TABLE ' . implode(', ', array_keys($tables)));
        }
    }
}
