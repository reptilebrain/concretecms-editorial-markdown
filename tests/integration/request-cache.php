<?php

declare(strict_types=1);

use Concrete\Package\EditorialMarkdown\Src\NodeBatch;
use Concrete\Package\EditorialMarkdown\Src\RequestCacheScope;

defined('C5_EXECUTE') or die('Access Denied.');

$cache = app('cache/request');
$cache->enable();
$pool = $cache->getPool();
$outer = new RequestCacheScope($pool);
try {
    $outer->reset();
    $namespace = $pool->getNamespace();
    $cache->save($cache->getItem('outermarker')->set('kept'));
    $inner = new RequestCacheScope($pool);
    $inner->reset();
    $pool->setNamespace($namespace);
    $rejected = false;
    try {
        $inner->close();
    } catch (RuntimeException) {
        $rejected = true;
    }
    if (!$rejected || $pool->getNamespace() !== $namespace || $cache->getItem('outermarker')->get() !== 'kept') {
        throw new RuntimeException('Unexpected request cache cleanup.');
    }

    $rows = app('database')->connection()->fetchAllAssociative(NodeBatch::SQL, [GUEST_GROUP_ID]);
    if (count($rows) !== 2 || !NodeBatch::prime()) {
        throw new RuntimeException('Expected the standard guest hierarchy.');
    }
    foreach ([0, 1] as $i) {
        $outer->reset();
        $hit = 'tree/node/' . $rows[$i]['treeNodeID'];
        $miss = 'tree/node/' . $rows[1 - $i]['treeNodeID'];
        $cache->save($cache->getItem($hit)->set('original'));
        if (NodeBatch::prime() || $cache->getItem($miss)->isHit() || $cache->getItem($hit)->get() !== 'original') {
            throw new RuntimeException('Partial hierarchy preload on cache collision.');
        }
    }
} finally {
    $outer->close();
}
