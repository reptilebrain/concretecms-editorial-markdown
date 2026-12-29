# Block adapters

Use a converter for a custom editorial block after reviewing what a guest can see. Register the block handle in `block_converters` and load trusted classes via `adapter_autoload` if needed. The [example configuration](../examples/configure.php) registers the Page Attribute Display converter. Standard Page Lists already have a converter. Check what custom templates display before opting them in.

A converter implements `Concrete\Package\EditorialMarkdown\Src\BlockConverter`. The following method assumes that the block exposes a public plain-text caption.

```php
public function convert(Block $block, EditorialHtml $html): string
{
    $caption = trim((string) $block->getController()->caption);
    return $caption === '' ? '' : $html->content('<p>' . h($caption) . '</p>');
}
```

Import `Concrete\Core\Block\Block` and `Concrete\Package\EditorialMarkdown\Src\EditorialHtml`. Return deterministic editorial HTML. Use `imageFigure()` for managed images. Recheck permissions for referenced objects. Throw when eligibility is uncertain. Returning an empty string simply skips content.

Test approved and withdrawn content, embedded links, missing files, changed metadata and repeated builds. Register additional code inputs in `index_snapshot_files`. Leave snapshots disabled when the input depends on an external service or untracked state.

[Documentation by task](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/docs)
