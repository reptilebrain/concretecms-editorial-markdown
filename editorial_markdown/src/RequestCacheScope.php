<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use RuntimeException;

defined('C5_EXECUTE') or die('Access Denied.');

/** Own only the temporary namespace, never the outer request or another listener's cache. */
final class RequestCacheScope
{
    private readonly object $driver;
    private readonly string|false|null $original;
    private ?string $scope = null;

    public function __construct(private readonly object $pool)
    {
        $this->driver = $pool->getDriver();
        $this->original = $pool->getNamespace();
    }

    private function discard(): void
    {
        if ($this->scope === null) {
            return;
        }
        if ($this->pool->getDriver() !== $this->driver || $this->pool->getNamespace() !== $this->scope || !$this->pool->clear()) {
            throw new RuntimeException('Request cache scope changed.');
        }
        $this->scope = null;
    }

    public function reset(): void
    {
        $this->discard();
        $name = 'em' . bin2hex(random_bytes(16));
        if (!$this->pool->setNamespace($name) || $this->pool->getNamespace() !== $name || $this->pool->getDriver() !== $this->driver) {
            throw new RuntimeException('Cannot scope request cache.');
        }
        $this->scope = $name;
    }

    public function close(): void
    {
        try {
            $this->discard();
        } finally {
            $original = $this->original === false ? null : $this->original;
            if (!$this->pool->setNamespace($original) || $this->pool->getNamespace() !== $this->original) {
                throw new RuntimeException('Cannot restore request cache.');
            }
        }
    }
}
