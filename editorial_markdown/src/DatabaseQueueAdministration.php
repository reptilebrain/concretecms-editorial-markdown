<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Database\Connection\Connection;

defined('C5_EXECUTE') or die('Access Denied.');

final class DatabaseQueueAdministration implements QueueAdministration
{
    private const FAILED = 'attempts >= 4 AND (token IS NULL OR due <= UNIX_TIMESTAMP())';
    private const STATUS = "CASE WHEN token IS NOT NULL AND due > UNIX_TIMESTAMP() THEN 'active'
        WHEN attempts >= 4 THEN 'failed' WHEN due > UNIX_TIMESTAMP() THEN 'delayed' ELSE 'ready' END";
    private int $site;

    public function __construct(private Connection $db)
    {
        $this->site = (int) app('site')->getDefault()->getSiteID();
    }

    public function overview(int $after, bool $failedOnly): array
    {
        $counts = $this->db->fetchAllKeyValue('SELECT ' . self::STATUS . ' AS state, COUNT(*)
            FROM EditorialMarkdownJobs WHERE site=? GROUP BY state', [$this->site]);
        $signals = (int) $this->db->fetchOne('SELECT COUNT(*) FROM EditorialMarkdownSignals WHERE site=?', [$this->site]);
        $rows = $this->db->fetchAllAssociative('SELECT jobID, page, attempts, revision, due, failedAt, failureStage,
            token IS NOT NULL AND due <= UNIX_TIMESTAMP() AS expired, ' . self::STATUS . ' AS state,
            (SELECT cvName FROM CollectionVersions v WHERE v.cID=j.page AND cvIsApproved=1 ORDER BY cvID DESC LIMIT 1) AS title
            FROM EditorialMarkdownJobs j WHERE site=? AND jobID>?' . ($failedOnly ? ' AND ' . self::FAILED : '')
            . ' ORDER BY jobID LIMIT 26', [$this->site, $after]);
        $more = count($rows) > 25;
        if ($more) {
            array_pop($rows);
        }
        return compact('counts', 'signals', 'rows', 'more', 'after', 'failedOnly');
    }

    public function retry(int $job, int $revision): bool
    {
        return 1 === $this->db->executeStatement('UPDATE EditorialMarkdownJobs SET revision=revision+1,attempts=0,due=0,token=NULL,failedAt=NULL,failureStage=NULL
            WHERE site=? AND jobID=? AND revision=? AND ' . self::FAILED, [$this->site, $job, $revision]);
    }
}
