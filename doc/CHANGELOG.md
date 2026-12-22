# Changelog

## 1.0.1

Updated: the preview view answers GET and HEAD only, other methods get 405 Method Not Allowed. The operator's
description names the block template variables the code sets ($index, $preset, $name, $node).

## 1.0.0

Added: template operator `exp_inject` that places blocks between the top-level paragraphs of rendered rich text,
using DOM (never regular expressions), with a fallback (append, prepend or none) for short or unsafe text.

Added: template operators `exp_inject_plan` (where the blocks go, and why each top-level block counts or not) and
`exp_inject_count` (number of counted paragraphs).

Added: presets in `exp_richtext_inject.ini` (`newsletter`, `related`, `ad_slot`) with settings for the position
(number, from the end, middle), repetition, minimum length, elements counted as paragraphs, elements a block may
not precede, embed detection, minimum text, wrapper element and class, fixed markup or a block template.

Added: block templates for a newsletter sign-up box, the newest articles of the section and an empty ad slot.

Added: preview view `exp_richtext_inject/preview` (policy `exp_richtext_inject/preview`) showing the text with the
blocks of a preset and the plan table.

Added: kernel-free tests (`php tests/run.php`) on nested lists, embeds, custom tags, empty paragraphs, entities,
legacy numeric references, invalid UTF-8 and unbalanced markup.
