<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Tree\Node\Type\{Group, GroupFolder};

defined('C5_EXECUTE') or die('Access Denied.');

/** Preload only the standard guest node and its root folder within a fresh request scope. */
final class NodeBatch
{
    public const SQL = <<<'SQL'
SELECT n.*, t.treeNodeTypeHandle, t.pkgID AS ownerID, leaf.treeNodeID AS leafID,
 g.gID AS memberID
FROM TreeGroupNodes guest
JOIN TreeNodes leaf ON leaf.treeNodeID=guest.treeNodeID
CROSS JOIN (SELECT 0 AS levelNo UNION ALL SELECT 1) levels
JOIN TreeNodes n ON n.treeNodeID=IF(levels.levelNo=0,leaf.treeNodeID,leaf.treeNodeParentID)
JOIN TreeNodeTypes t ON t.treeNodeTypeID=n.treeNodeTypeID
LEFT JOIN TreeGroupNodes g ON g.treeNodeID=n.treeNodeID
WHERE guest.gID=? LIMIT 3
SQL;

    public static function prime(): bool
    {
        $cache = app('cache/request');
        if (!$cache->isEnabled() || app()->bound(Group::class) || app()->bound(GroupFolder::class)) {
            return false;
        }
        $rows = app('database')->connection()->fetchAllAssociative(self::SQL, [GUEST_GROUP_ID]);
        if (count($rows) !== 2) {
            return false;
        }
        $types = ['group' => Group::class, 'group_folder' => GroupFolder::class];
        $nodes = [];
        foreach ($rows as $r) {
            $type = $r['treeNodeTypeHandle'];
            if (!isset($types[$type]) || isset($nodes[$type]) || $r['ownerID']) {
                return false;
            }
            $node = app($types[$type]);
            if (get_class($node) !== $types[$type]) {
                return false;
            }
            if ($type === 'group') {
                if ($r['leafID'] !== $r['treeNodeID'] || (int) $r['memberID'] !== GUEST_GROUP_ID) {
                    return false;
                }
                $extra = ['gID' => $r['memberID']];
            } else {
                if ($r['memberID'] !== null || (int) $r['treeNodeParentID'] !== 0) {
                    return false;
                }
                $extra = [];
            }
            unset($r['ownerID'],$r['leafID'],$r['memberID']);
            $node->setPropertiesFromArray($r + $extra);
            if ($type === 'group_folder') {
                $node->loadDetails();
            }
            $nodes[$type] = $node;
        }
        if ($nodes['group']->treeID !== $nodes['group_folder']->treeID || $nodes['group']->treeNodeParentID !== $nodes['group_folder']->treeNodeID) {
            return false;
        }
        $items = [];
        foreach ($nodes as $type => $node) {
            $item = $cache->getItem('tree/node/' . $node->treeNodeID);
            if ($item->isHit()) {
                return false;
            }
            $items[$type] = $item;
        }
        // A failed write must abort the read so DirectReader discards the entire scope.
        foreach ($items as $type => $item) {
            if (!$cache->save($item->set($nodes[$type]))) {
                throw new \RuntimeException('Cannot cache group hierarchy.');
            }
        }
        return true;
    }
}
