<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Permission\Key\Key;

defined('C5_EXECUTE') or die('Access Denied.');

/** Clone scalar Core key definitions only. Never share assignments or permission decisions. */
final class PermissionPass
{
    private ?array $templates = null;
    private bool $fallback = false;

    private function copies(array $keys): ?array
    {
        $map = $out = [];
        foreach ($keys as $index => $key) {
            $id = spl_object_id($key);
            if (!isset($map[$id])) {
                if (!str_starts_with(get_class($key), 'Concrete\\Core\\Permission\\Key\\') || method_exists($key, '__clone')) {
                    return null;
                }
                foreach ((array) $key as $v) {
                    if ($v !== null && !is_scalar($v)) {
                        return null;
                    }
                }
                $map[$id] = clone $key;
            }
            $out[$index] = $map[$id];
        }
        return $out;
    }

    // Only after DirectReader has opened a fresh page or file cache namespace.
    public function prime(): void
    {
        $cache = app('cache/request');
        if ($this->fallback || !$cache->isEnabled()) {
            return;
        }
        if ($this->templates === null) {
            $this->templates = $this->copies(Key::loadAll());
            $this->fallback = $this->templates === null;
        } else {
            $cache->getItem('permission_keys')->set($this->copies($this->templates))->save();
        }
        // Only direct catalog scans create a permission pass.
        NodeBatch::prime();
    }

    public function verify(): void
    {
        if ($this->templates === null) {
            return;
        }
        $scope = new RequestCacheScope(app('cache/request')->getPool());
        try {
            $scope->reset();
            $fresh = $this->copies(Key::loadAll());
            if ($fresh === null || $fresh != $this->templates) {
                throw new \RuntimeException('Permission metadata changed');
            }
        } finally {
            $scope->close();
        }
    }
}
