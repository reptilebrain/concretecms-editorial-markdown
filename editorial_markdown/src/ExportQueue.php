<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Closure;
use PDOException;
use RuntimeException;
use Throwable;
use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\Page\Page;

defined('C5_EXECUTE') or die('Access Denied.');

class ExportQueue
{
    protected Connection $db;
    protected int $site;
    public int $checked = 0;
    public bool $wrapped = false;

    public function __construct(protected Metadata $store, private ?Closure $beforeAck = null)
    {
        $this->db = $store->db;
        $this->site = $store->site;
    }

    public function index(array $data): void
    {
        $id = (int) $data['id'];
        $edges = ['block' => [], 'file' => array_keys($data['files']), 'page' => []];
        foreach ($data['blocks'] as [$block]) {
            $edges['block'][] = $block;
        }
        // Capture native target IDs before the Markdown renderer resolves URLs.
        foreach (Page::getByID($id, 'ACTIVE')->getBlocks('Main') as $block) {
            if ($block->getBlockTypeHandle() === 'content') {
                preg_match_all('~(?:\{CCM:CID_|/index\.php\?cID=)([0-9]+)~i', (string) $block->getController()->content, $matches);
                array_push($edges['page'], ...$matches[1]);
            }
        }
        $this->db->executeStatement('DELETE FROM EditorialMarkdownEdges WHERE site=? AND page=?', [$this->site, $id]);
        foreach ($edges as $kind => $resources) {
            foreach (array_unique($resources) as $resource) {
                $this->db->executeStatement('INSERT INTO EditorialMarkdownEdges VALUES(?,?,?,?)', [$this->site, $kind, $resource, $id]);
            }
        }
    }

    public function changed(string $kind, int $id): void
    {
        self::signal($this->db, $this->site, $kind, $id);
    }

    public static function signal(Connection $db, int $site, string $kind, int $id): void
    {
        // One row per resource. A hot resource must not keep restarting at page one.
        $db->executeStatement('INSERT INTO EditorialMarkdownSignals(site,kind,resourceID) VALUES(?,?,?)
            ON DUPLICATE KEY UPDATE replay=IF(cursorID>0,1,replay)', [$site, $kind, $id]);
    }

    // Move one bounded slice to the job queue. Cursor and jobs commit together.
    public function expand(int $limit = 50): ?int
    {
        $limit = max(1, min(50, $limit));
        return $this->db->transactional(function () use ($limit) {
            $signal = $this->db->fetchAssociative('SELECT * FROM EditorialMarkdownSignals
                WHERE site=? ORDER BY ticket LIMIT 1 FOR UPDATE', [$this->site]);
            if (!$signal) {
                return null;
            }
            $cursor = (int) $signal['cursorID'];
            $id = (int) $signal['resourceID'];
            $kind = $signal['kind'];
            $pages = array_map('intval', $this->db->fetchFirstColumn(
                'SELECT page FROM EditorialMarkdownEdges WHERE site=? AND kind=? AND resourceID=? AND page>?
                ORDER BY page LIMIT ' . ($limit + 1),
                [$this->site, $kind, $id, $cursor],
            ));
            if ($kind === 'page' && $id > $cursor && !in_array($id, $pages, true)) {
                $pages[] = $id;
                sort($pages, SORT_NUMERIC);
            }
            $more = count($pages) > $limit;
            $pages = array_slice($pages, 0, $limit);
            if ($pages) {
                $values = implode(',', array_fill(0, count($pages), '(?,?)'));
                $params = [];
                foreach ($pages as $page) {
                    array_push($params, $this->site, $page);
                }
                $this->db->executeStatement("INSERT INTO EditorialMarkdownJobs(site,page) VALUES $values
                    ON DUPLICATE KEY UPDATE revision=revision+1, attempts=0, due=0, token=NULL, failedAt=NULL, failureStage=NULL", $params);
            }
            $this->db->executeStatement('DELETE FROM EditorialMarkdownSignals WHERE site=? AND ticket=?', [$this->site, $signal['ticket']]);
            if ($more || $signal['replay']) {
                // Rotate large resources behind other writers. Replay an edit that arrived mid-pass.
                $this->db->executeStatement('INSERT INTO EditorialMarkdownSignals(site,kind,resourceID,cursorID,replay)
                    VALUES(?,?,?,?,?)', [$this->site, $kind, $id, $more ? end($pages) : 0, $more ? $signal['replay'] : 0]);
            }
            return count($pages);
        });
    }

    // Expand inheritance inside MariaDB without hydrating a site-wide ID list in PHP.
    public function inherited(int $owner): void
    {
        $this->db->executeStatement(
            'INSERT INTO EditorialMarkdownJobs(site,page)
            SELECT x.site,x.page FROM EditorialMarkdownExports x JOIN Pages p ON x.page=p.cID
            WHERE x.site=? AND p.cInheritPermissionsFromCID=? AND p.cID<>?
            UNION SELECT e.site,e.page FROM EditorialMarkdownEdges e JOIN Pages p ON e.resourceID=p.cID
            WHERE e.site=? AND e.kind=? AND p.cInheritPermissionsFromCID=? AND p.cID<>?
            ON DUPLICATE KEY UPDATE revision=revision+1, attempts=0, due=0, token=NULL, failedAt=NULL, failureStage=NULL',
            [$this->site, $owner, $owner, $this->site, 'page', $owner, $owner],
        );
    }

    public function claim(): ?array
    {
        return $this->db->transactional(function () {
            $job = $this->db->fetchAssociative('SELECT page,revision,attempts FROM EditorialMarkdownJobs
                WHERE site=? AND due<=UNIX_TIMESTAMP() AND attempts<4 ORDER BY due,page LIMIT 1 FOR UPDATE', [$this->site]);
            if (!$job) {
                return null;
            }
            $job['token'] = bin2hex(random_bytes(16));
            $this->db->executeStatement('UPDATE EditorialMarkdownJobs SET token=?,due=UNIX_TIMESTAMP()+60,attempts=attempts+1
                WHERE site=? AND page=?', [$job['token'], $this->site, $job['page']]);
            return $job;
        });
    }

    // A notification can supersede an existing lease before expansion reaches this page.
    private function pending(int $id): bool
    {
        if ($this->db->fetchOne("SELECT 1 FROM EditorialMarkdownSignals WHERE site=? AND kind='page' AND resourceID=?
            AND (cursorID<? OR replay=1)", [$this->site, $id, $id])) {
            return true;
        }
        return (bool) $this->db->fetchOne('SELECT 1 FROM EditorialMarkdownEdges e
            JOIN EditorialMarkdownSignals s USING(site,kind,resourceID)
            WHERE e.site=? AND e.page=? AND (s.cursorID<e.page OR s.replay=1) LIMIT 1', [$this->site, $id]);
    }

    public function finish(array $job): string
    {
        $id = (int) $job['page'];
        $key = [$this->site, $id, $job['revision'], $job['token']];
        $where = 'site=? AND page=? AND revision=? AND token=?';
        $stage = 'source';
        try {
            $page = Page::getByID($id, 'ACTIVE');
            $slug = $page && !$page->isError()
                ? ExportReader::canonicalPath($page->getCollectionPath(), $id, (int) app('site')->getDefault()->getSiteHomePageID())
                : null;
            $path = $slug === '/' ? '/index.md' : $slug . '.md';
            $data = $slug === null ? null : $this->store->current($path);
            if ($data && (int) $data['id'] !== $id) {
                $data = null;
            }
            return $this->db->transactional(function () use ($key, $where, $data, $path, $id, &$stage) {
                $stage = 'validation';
                if (!$this->db->fetchOne("SELECT 1 FROM EditorialMarkdownJobs WHERE $where AND due>UNIX_TIMESTAMP() FOR UPDATE", $key)) {
                    return 'superseded';
                }
                if ($this->pending($id)) {
                    return 'superseded';
                }
                $old = $this->db->fetchAssociative('SELECT * FROM EditorialMarkdownExports WHERE site=? AND page=? FOR UPDATE', [$this->site, $id]);
                $status = 'unchanged';
                if (!$data) {
                    // Retain reverse edges so a later permission grant can trigger recovery.
                    if ($old && $old['ready']) {
                        // The per-page marker cannot collide with a hexadecimal path digest.
                        $this->db->executeStatement(
                            "UPDATE EditorialMarkdownExports SET ready=0,generation=generation+1,pathHash=CONCAT('withdrawn:',page)
                             WHERE site=? AND page=?",
                            [$this->site, $id],
                        );
                        $status = 'withdrawn';
                    }
                } else {
                    if (!$old || !$old['ready'] || $old['fingerprint'] !== $data['fingerprint']
                        || $this->store->verified($id, $path, $old) === null) {
                        $stage = 'publication';
                        if (!$this->store->commitSource($path, (int) ($old['generation'] ?? 0), $data)) {
                            throw new RuntimeException('Generation conflict');
                        }
                        $stage = 'dependencies';
                        $this->index($data);
                        $status = 'published';
                    }
                }
                $stage = 'acknowledgement';
                if ($this->beforeAck) {
                    ($this->beforeAck)($id);
                }
                $this->db->executeStatement("DELETE FROM EditorialMarkdownJobs WHERE $where", $key);
                return $status;
            });
        } catch (Throwable $e) {
            $updated = $this->db->executeStatement("UPDATE EditorialMarkdownJobs SET token=NULL,
                failedAt=UNIX_TIMESTAMP(), failureStage=?,
                due=IF(attempts>=4,0,UNIX_TIMESTAMP()+POW(2,attempts)) WHERE $where", [$stage, ...$key]);
            // Database and programming failures must remain visible to the worker supervisor.
            if (!$e instanceof RuntimeException || $e instanceof PDOException || $e instanceof \Doctrine\DBAL\Exception) {
                throw $e;
            }
            if (!$updated) {
                return 'superseded';
            }
            $attempt = (int) $job['attempts'] + 1;
            $state = $attempt >= 4 ? 'exhausted' : 'retry';
            error_log(sprintf('Export site=%d page=%d attempt=%d state=%s error=%s', $this->site, $id, $attempt, $state, $e::class));
            return $state;
        }
    }

    public function drain(int $limit = 50, bool $reconcile = true): array
    {
        $this->checked = 0;
        $this->wrapped = false;
        $results = [];
        $deadline = hrtime(true) + 5_000_000_000;
        $remaining = min(50, $limit);
        $edges = $remaining;
        for ($n = 0; $n < 50 && $edges > 0 && hrtime(true) < $deadline; ++$n) {
            $added = $this->expand($edges);
            if ($added === null) {
                break;
            }
            $edges -= $added;
        }
        while ($remaining > 0 && hrtime(true) < $deadline) {
            if ($job = $this->claim()) {
                --$remaining;
                $results[$job['page']] = $this->finish($job);
                continue;
            }
            if (!$reconcile || $this->wrapped || hrtime(true) >= $deadline) {
                break;
            }
            [$count, $next] = Reconciler::scan($this->store, $deadline);
            $this->checked += $count;
            $this->wrapped = $next === 0;
            if (!$count) {
                break;
            }
        }
        return $results;
    }
}
