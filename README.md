# Exponential Rich Text Inject

Place blocks between the paragraphs of an article's rich text, in the template, without editors touching the
body: a newsletter sign-up box after the third paragraph, the newest articles of the section in the middle, an ad
slot every six paragraphs, or any template you render yourself.

```smarty
{$node.data_map.body.content.output.output_text|exp_inject( 'newsletter', hash( 'node', $node ) )}
```

## What it solves

Editors write the body; the site wants something inside it. Asking editors to paste a box into every article does
not scale, gets forgotten, and leaves stale boxes behind when the campaign ends. Splitting the rendered HTML with a
regular expression in a template works until the first nested list, embedded image or custom tag.

`exp_inject` parses the rendered rich text with DOM, counts only real top-level paragraphs and places your block
after the one you asked for:

- Only **top-level** paragraphs count. A paragraph inside a list, a table or a custom tag never does.
- **Empty paragraphs** (`<p></p>`, `<p>&nbsp;</p>`, `<p><br /></p>`) and paragraphs that only wrap an **embed**
  are not counted.
- A block is **never placed directly before a list or a table**: "the steps are the following:" stays with its
  list; the position moves on to the next paragraph.
- **Short texts** fall back to appending the block (or prepending it, or leaving it out), per preset.
- Your block markup is **never parsed or changed**: an ad tag with a script reaches the page byte for byte.
- When the text cannot be handled safely (invalid UTF-8, unbalanced markup, text the parser would drop) the text
  is returned **byte for byte** and the fallback is used. The extension never breaks a page to place a box.
- Legacy numeric references such as `&#150;` (Windows-1252, common in text pasted from word processors) are read
  the way browsers read them (an en dash), not turned into invisible control characters.

## Install

```bash
composer require se7enxweb/exp_richtext_inject
```

Activate it in `settings/override/site.ini.append.php`:

```ini
[ExtensionSettings]
ActiveExtensions[]=exp_richtext_inject
```

Then regenerate the autoloads and clear the caches:

```bash
php bin/php/ezpgenerateautoloads.php -e
php bin/php/ezcache.php --clear-all
```

Details: [doc/INSTALL.md](doc/INSTALL.md).

## Configure

Presets live in `settings/exp_richtext_inject.ini.append.php`; every setting is documented there. Override them
in `settings/override/exp_richtext_inject.ini.append.php` or per siteaccess. Three presets ship:

| Preset | Placement | Short text |
|---|---|---|
| `newsletter` | after paragraph 3, needs 5 | appended |
| `related` | in the middle, needs 4 (pass the node) | left out |
| `ad_slot` | after paragraph 4, then every 6, at most 3, needs 6 | left out |

```ini
[Preset_promo]
After=2
MinParagraphs=4
Fallback=append
Template=design:my_site/promo_box.tpl
```

## Use

```smarty
{* a preset *}
{$node.data_map.body.content.output.output_text|exp_inject( 'newsletter' )}

{* a preset, some options changed in this template only *}
{$node.data_map.body.content.output.output_text|exp_inject( 'related', hash( 'node', $node, 'after', 4 ) )}

{* no preset: your own markup *}
{set-block variable=$box}{include uri='design:parts/promo.tpl' node=$node}{/set-block}
{$node.data_map.body.content.output.output_text|exp_inject( hash( 'after', 3, 'html', $box, 'min_paragraphs', 5 ) )}

{* how many paragraphs count, and where blocks would go *}
{def $count=$node.data_map.body.content.output.output_text|exp_inject_count()}
{def $plan=$node.data_map.body.content.output.output_text|exp_inject_plan( 'newsletter' )}
```

The preview view `/exp_richtext_inject/preview/<NodeID>/(preset)/<name>` (policy `exp_richtext_inject/preview`)
shows the text with the blocks placed and a table of every top-level block: counted or not, and why.

All options, the block templates and the preview: [doc/USAGE.md](doc/USAGE.md).

## Compatibility

| | |
|---|---|
| Exponential | 6.x |
| PHP | 7.4 - 8.6 |
| PHP extensions | dom, libxml (mbstring optional) |
| Rich text | ezxmltext output (any HTML string works) |

## Older installs and Platform

- **Older legacy installs (eZ Publish 4.7, the legacy side of 5.4)**: the extension uses only the template
  operator API, `eZINI` and `DOMDocument`, so it runs unchanged on those kernels when they run on PHP 7.4 or newer.
  On PHP 5.x, `random_bytes()` needs a polyfill (paragonie/random_compat); the rest needs PHP 5.6 (array class constants). On 5.4 the
  operator is available in legacy templates only (legacy bridge); Twig templates do not see it.
- **Platform (Twig, RichText field type)**: the same idea maps to a Twig filter. The placement code
  (`classes/exprichtextinjector.php`) needs no kernel, so a Symfony bundle can wrap it in a
  `Twig\Extension\AbstractExtension` that registers a filter `exp_inject` with `is_safe: ['html']`, reads presets
  from bundle configuration instead of the INI file, and renders block templates with Twig. Applied to the output
  of `ez_render_field` / `ibexa_render_field` (captured with `{% set body %}...{% endset %}`), it behaves exactly as
  here. No bundle ships with this release.

## License

GNU General Public License v2.0 (or any later version), see [LICENSE](LICENSE).
Copyright (C) 1998 - 2026 Exponential Foundation and 7x.
