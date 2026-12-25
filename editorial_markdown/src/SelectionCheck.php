<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Attribute\Category\PageCategory;
use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\Page\Collection\Version\Version;
use Concrete\Core\Page\Page;
use Doctrine\ORM\EntityRepository;

defined('C5_EXECUTE') or die('Access Denied.');

/** One final verification pass, for a document or a bounded catalog window. */
final class SelectionCheck
{
    private array $versions = [];
    private array $expected = [];

    public function __construct(private bool $discovery) {}

    // Only the standard page attribute reader treats an absent row as a null value.
    public static function forWindow(array $records): ?self
    {
        if (!$records || count($records) > 50) {
            return null;
        }
        $category = app(PageCategory::class);
        if ($category::class !== PageCategory::class
            || $category->getAttributeValueRepository()::class !== EntityRepository::class) {
            return null;
        }
        $check = new self(true);
        foreach ($records as $record) {
            $check->versions[(int) $record['page']] = (int) $record['versionID'];
        }
        $check->expected = $check->readValues() + array_fill_keys(array_keys($check->versions), []);
        // SQL collations may match a handle that PHP would treat as a different key.
        foreach ($check->expected as $values) {
            if ($values && array_diff(array_keys($values), $check->handles())) {
                return null;
            }
        }
        return $check;
    }

    public function missing(Page $page, string $handle): bool
    {
        $id = (int) $page->getCollectionID();
        $version = $page->getVersionObject();
        return $page::class === Page::class && $version instanceof Version && $version::class === Version::class
            && ($this->versions[$id] ?? null) === (int) $page->getVersionID()
            && in_array($handle, $this->handles(), true)
            && !isset($this->expected[$id][$handle]);
    }

    public function record(Page $page, array $definitions = []): void
    {
        $id = (int) $page->getCollectionID();
        $this->versions[$id] = (int) $page->getVersionID();
        $this->expected[$id] = [];
        foreach ($this->handles() as $handle) {
            $value = $page->getAttributeValueObject($definitions[$handle] ?? $handle);
            if ($value !== null) {
                $this->expected[$id][$handle] = (int) $value->getAttributeValueID();
            }
        }
    }

    private function handles(): array
    {
        $handles = [ArticleSource::SELECTION_ATTRIBUTE, 'exclude_sitemapxml'];
        if ($this->discovery) {
            $handles[] = 'exclude_search_index';
        }

        return $handles;
    }

    /** Concrete can replace avID without changing the identity of Doctrine's managed PageValue. */
    public function changedPages(): array
    {
        if (!$this->versions) {
            return [];
        }

        $actual = $this->readValues();
        $changed = [];
        foreach ($this->expected as $id => $values) {
            if (($actual[$id] ?? []) != $values) {
                $changed[] = $id;
            }
        }

        return $changed;
    }

    private function readValues(): array
    {
        $pairs = [];
        $params = [];
        foreach ($this->versions as $id => $version) {
            $pairs[] = '(?, ?)';
            $params[] = $id;
            $params[] = $version;
        }
        $handles = $this->handles();
        $placeholders = implode(', ', array_fill(0, count($handles), '?'));
        $rows = app(Connection::class)->fetchAllAssociative(
            'SELECT v.cID, k.akHandle, v.avID FROM CollectionAttributeValues v
             INNER JOIN AttributeKeys k ON k.akID = v.akID
             WHERE (v.cID, v.cvID) IN (' . implode(', ', $pairs) . ') AND k.akHandle IN (' . $placeholders . ')',
            [...$params, ...$handles],
        );
        $actual = [];
        foreach ($rows as $row) {
            $actual[(int) $row['cID']][$row['akHandle']] = (int) $row['avID'];
        }
        return $actual;
    }
}
