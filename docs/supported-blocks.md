# Supported blocks and templates

Start with a published Content block in **Main**. The default selection also reads Image blocks there. Standard views of FAQ, YouTube, File, Page List, Feature, Testimonial, Google Map and Horizontal Rule are supported. Ask your operator about [additional areas and attributes](configuration.md#areas-and-metadata).

## Content blocks

Linked pictures require guest access to both the image and the target file. Embedded frames become a notice with any available title. Audio and video use a generic link label when the author supplied none. The converter never fetches external media.

## Unsupported blocks

Set **When a block cannot be converted to Markdown** under Publishing. The same policy applies to direct delivery and background exports. Run a fresh export or a complete incremental scan after changing a stored profile.

- **Tolerant** keeps readable sections in order. Consecutive unmapped blocks share one generic notice. A readable section separates notices. Each block remains in the verification inputs and Dashboard still reports unsupported types per page. Readers can follow the original article link at the top of the document. No block handle, settings or rendered output are included. A notice alone cannot qualify a page for publication.
- **Strict** withholds a page containing any unmapped editorial block. The Markdown URL returns 404 and the page is omitted from the Markdown index and JSON list.

New Dashboard configurations start in tolerant mode. Existing configurations without the `unsupported_blocks` key remain strict. Set the key to `'tolerant'` or `'strict'` for programmatic configuration. Review the additional pages that could become available before opting in.

Permission checks precede both omission and explicit ignores. Failed checks, unavailable required files, broken converter mappings and conversion exceptions still withhold the document. Explicitly ignored blocks such as Page Title and Legacy Form do not receive notices. Custom views of these additional blocks and randomly ordered Page Lists follow the unsupported block policy unless you register a converter.

The standard HTML block accepts balanced paragraphs, headings, lists, quotes, code, emphasis, links, plain div or span wrappers and simple tables with captions, row groups and cells. Use quoted attributes and complete character references such as `&aring;`, `&nbsp;` or `&#197;`. Both `<br>` and `<br/>` work. Ordinary HTML comments are discarded.

- Links accept `href`, `target` (`_blank` or `_self`) and combinations of `noopener`, `noreferrer` and `nofollow` in `rel`. Native Concrete page and file references retain the same guest checks as Content blocks.
- In both Content and HTML blocks, `tel:+46 8 123` and `tel:+46%208%20123` become `tel:+468123`. Keep extensions numeric, for example `;ext=12`.
- Supported presentation classes are `lead`, `text-start`, `text-center`, `text-end`, `text-left`, `text-right`, `table`, `table-striped`, `table-bordered`, `table-hover` and `table-sm`. Use these only for public content. Markdown cannot reproduce your theme's CSS.

Scripts, forms, embeds, conditional comments, images, unknown classes, styles and hidden elements still make the entire HTML block subject to the selected unsupported-block policy. Use an Image block for images or register a reviewed converter for custom HTML. Dashboard applies the same checks.

Search is skipped by default after checking block access. It produces no omission notice and cannot qualify a page on its own. An explicit `block_converters` mapping for `search` overrides the default. An explicit `ignored_blocks` entry always takes precedence. Custom blocks retain their existing mappings and fallback policy.

Google Map links to Google Maps using the coordinates exposed by the standard template. The link uses the public title or “Google Maps” when no title is set. The converter makes no external requests and omits the saved address. Horizontal Rule becomes a Markdown thematic break. Separators alone do not qualify a page for export.

## Atomik templates

Atomik support covers the stock Feature stacked and stacked primary views, Feature Link, Testimonial circle and hero, and Page List blog entry grid and resource list. The converter checks the resolved files against the reviewed Concrete 9.5.8 originals. Modified views require a separate converter. Cards link to guest-visible pages using the matching stock summary template. Resource cards include descriptions. Blog cards omit descriptions. Forms, icons and card thumbnails are omitted. Enabling Resource Content remains a separate choice for the documents behind the links.

Atomik media support covers Hero Image (offset title), Gallery (standard and logos), and Image Slider (standard and hero slider) in selected areas. The regular gallery includes captions and hover text. Logos omit both. These adapters do not add File Manager descriptions or custom metadata. The guest must be able to view every included file and its approved version. A revoked file can temporarily withhold multiple documents and their index links, including an entire tree branch when its parent is withheld. Restore access or remove the reference and refresh the export. Page Header is not selected automatically. Forms, boards and document libraries still require the HTML site.

Page List uses the first batch of guest-visible entries and respects the name, description and truncation settings. It skips aliases and explicitly excluded pages. A change to a listed page can invalidate a stored document containing the list. That document may return 404 until a background export refreshes it. Rebuild stored exports after upgrading.

Review [Resource Content](dashboard.md#review-resource-pages) separately and run [Markdown coverage](dashboard.md#check-markdown-coverage) with the saved settings.

[Documentation by task](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/docs)
