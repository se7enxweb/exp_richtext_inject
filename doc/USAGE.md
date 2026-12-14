# Using exp_richtext_inject

## The operators

| Operator | Input | Returns |
|---|---|---|
| `exp_inject( <preset or hash> [, <hash>] )` | rendered rich text | the text with the block(s) placed |
| `exp_inject_plan( <preset or hash> [, <hash>] )` | rendered rich text | the plan (see below) |
| `exp_inject_count( [<preset or hash> [, <hash>]] )` | rendered rich text | number of counted paragraphs |

The first parameter is a preset name (`'newsletter'`) or an option hash. The second, optional, is a hash that wins
over the first. `hash( 'preset', 'newsletter', ... )` works as well.

The input is the HTML of a rich text attribute, usually `$attribute.content.output.output_text`. Any HTML string
works: the output of another field type, a cached fragment, text from a web service.

```smarty
{* full view of an article *}
<div class="article-body">
    {$node.data_map.body.content.output.output_text|exp_inject( 'newsletter', hash( 'node', $node ) )}
</div>
```

Use the operator where the text is printed, not in `attribute_view_gui`: the attribute templates print the text
themselves. If your design prints the body through `{attribute_view_gui attribute=$node.data_map.body}`, replace
that line in your full view override with the `output_text` form above.

## Options

Every option can be set in `[InjectSettings]` (the defaults), in a `[Preset_<name>]` group, or in the hash. Order,
last one wins: defaults, preset, hash.

| Hash key | INI setting | Default | Meaning |
|---|---|---|---|
| `enabled` | `Enabled` | `true` | `false` returns the text unchanged |
| `after` | `After` | `3` | first position: paragraph number, negative from the end (`-1` = before the last), or `middle` |
| `repeat_every` | `RepeatEvery` | `0` | again after every N further paragraphs; 0 = once |
| `max` | `MaxInsertions` | `3` | most blocks in one text (with `repeat_every`) |
| `min_paragraphs` | `MinParagraphs` | `0` | fewer counted paragraphs: fallback |
| `fallback` | `Fallback` | `append` | `append`, `prepend` or `none` |
| `anchors` | `Anchors[]` | `p` | elements counted as paragraphs (list, or a space separated string in the hash) |
| `not_before` | `NotBefore[]` | `ul ol dl table` | never place a block directly before these |
| `block_children` | `BlockChildren[]` | `div table ul ...` | a paragraph holding one of these is an embed wrapper, not counted |
| `min_text` | `MinTextLength` | `1` | visible characters a paragraph needs to count |
| `descend` | `Descend` | `enabled` | step into a lone `div`/`section`/`article`/`main` around the whole text |
| `wrap` | `Wrapper` | `aside` | wrapper element: `aside`, `div`, `section`, `figure`, or empty for none |
| `class` | `WrapperClass` | `exp-inject` | wrapper class |
| `name` | (preset name) | | modifier class `exp-inject--<name>` and `data-exp-inject="<name>"` |
| `html` | `Html` | | block markup: a string, or an array used one after the other |
| `template` | `Template` | | `design:` template rendered per block when no `html` is given |
| `node` | | | passed to the block template as `$node` |

## How positions are found

1. The text is parsed with `DOMDocument` inside a wrapper element. If anything ends up outside that wrapper (a
   stray `</div>`), or the parsed text is not the complete text of the input, the text is not touched: fallback.
2. Only the top-level nodes count (inside a lone wrapper element, when `descend` is on). A top-level node is
   counted when it is one of `anchors`, holds none of `block_children`, and has at least `min_text` visible
   characters (whitespace, no-break and zero-width spaces do not count).
3. The first position is `after`; with `repeat_every`, further positions follow every N paragraphs, up to `max`.
4. A position directly before an element of `not_before` (comments and whitespace are skipped when looking)
   moves on to the next counted paragraph.
5. With fewer than `min_paragraphs` counted paragraphs, a position outside the text, or no position left: the
   fallback.

Comments with a random token mark the positions in the tree; after `saveHTML()` they are replaced with the block
markup. Your markup is never parsed.

### What changes in the text

When a block is placed inline, the text is written back by the HTML serializer. Its meaning stays the same, its
bytes may not: named entities become characters (`&eacute;` becomes `é`), `<br />` becomes `<br>`, attribute
quoting may change, and invalid nesting is written the way browsers already read it (`<p><div>...</div></p>`
becomes `<p></p><div>...</div>`, exactly the tree a browser builds). Numeric references in the range `&#128;` to
`&#159;` are read as Windows-1252, as browsers do (`&#150;` is an en dash).

With a fallback the text is returned byte for byte.

## Block templates

A preset with `Template=design:...` renders that template for each placed block, in its own template namespace
(your template's variables are neither read nor changed). Variables:

| Variable | Value |
|---|---|
| `$index` | 1 for the first block, 2 for the second ... |
| `$preset` | the preset name |
| `$name` | the block name (preset name unless changed) |
| `$node` | the `node` hash value, if given |

The template is rendered only when its block is placed. A template that renders nothing (only whitespace) places
nothing. Templates are looked up through the design system, so a site overrides
`exp_richtext_inject/box/newsletter.tpl` in its own design.

Shipped templates:

- `box/newsletter.tpl`: heading, one line, a Subscribe link to `[BoxSettings] NewsletterUrl`.
- `box/related.tpl`: the newest siblings of `$node` (`[BoxSettings] RelatedLimit`), the current node left out.
- `box/ad_slot.tpl`: an empty `<div id="<AdSlotPrefix>-<index>" data-ad-slot="...">` for the site's ad script.

## The plan

`exp_inject_plan` returns a hash:

| Key | Value |
|---|---|
| `mode` | `inline`, `append`, `prepend` or `none` |
| `reason` | why the fallback was used (empty for inline) |
| `paragraphs` | number of counted paragraphs |
| `positions` | paragraph numbers a block was placed after |
| `blocks` | one entry per top-level node: `tag`, `anchor` (paragraph number or 0), `note` (why not counted), `text`, `inserted` |
| `output` | the result, as `exp_inject` returns it |

```smarty
{def $plan=$body|exp_inject_plan( 'ad_slot' )}
{if eq( $plan.mode, 'inline' )}{$plan.positions|count} ad slots{/if}
```

## The preview

`/exp_richtext_inject/preview/<NodeID>/(preset)/<name>/(attribute)/<identifier>` shows an object's rich text with
the blocks of a preset placed (outlined) and the plan table. It reads, never writes. Policy:
`exp_richtext_inject/preview`.

## Styling

`exp_richtext_inject.css` styles `.exp-inject` (the wrapper) and the shipped block templates with custom
properties. Change them in your site's stylesheet:

```css
:root {
    --exp-inject-bg: #fff8e6;
    --exp-inject-accent: #8a4b00;
}
```

| Property | Use |
|---|---|
| `--exp-inject-bg`, `--exp-inject-fg`, `--exp-inject-muted` | block background and text |
| `--exp-inject-border`, `--exp-inject-accent`, `--exp-inject-accent-fg` | borders, accent bar, button |
| `--exp-inject-radius`, `--exp-inject-gap` | corner radius, spacing |
| `--exp-inject-mark` | outline of placed blocks in the preview |

The administration's dark theme (`html[data-a4-theme="dark"]`) has its own values. A site with a dark mode of its
own sets the properties in its dark rules.

## Caching

The operator runs where the template runs. In a full view with view caching the result is cached with the page;
a block that must differ per visitor (a personalized offer) belongs in a part of the page that is not cached, or
is filled by a script after the page loads (the `ad_slot` template is built for that).

## Pitfalls

- Use `output_text`, not `attribute_view_gui`, or the operator receives nothing.
- A block placed by `exp_inject` is part of the page, not of the content: search engines index it, the RSS feed
  and the PDF export (which render the attribute) do not show it.
- Do not pass user input as `html` without washing it: the markup is placed as given.
- `max` only matters with `repeat_every`.
- Persistent PHP workers (Exponential Velocity, or any server that keeps PHP processes and their template
  engine between requests) build their template operator list when they start. After activating the extension,
  restart them (and clear the template cache), or `exp_inject` is an unknown operator there and prints nothing.
  PHP-FPM only needs a reload.
