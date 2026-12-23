<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\Page\Page;

defined('C5_EXECUTE') or die('Access Denied.');

/** One final verification pass, for a document or a bounded catalog window. */
final class SelectionCheck
{
    private array $versions = [];
    private array $expected = [];

    public function __construct(private bool $discovery) {}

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
        $changed = [];
        foreach ($this->expected as $id => $values) {
            if (($actual[$id] ?? []) != $values) {
                $changed[] = $id;
            }
        }

        return $changed;
    }
}
