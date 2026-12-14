<?php /* #?ini charset="utf-8"?

# exp_richtext_inject: blocks between the paragraphs of rendered rich text.
#
# Template use (the output of an ezxmltext attribute):
#
#   {$node.data_map.body.content.output.output_text|exp_inject( 'newsletter', hash( 'node', $node ) )}
#   {$node.data_map.body.content.output.output_text|exp_inject( hash( 'after', 3, 'html', $box_html ) )}
#
# Order, last one wins: [InjectSettings], then [Preset_<name>], then the hash given in the template. Every setting
# below can be used in a preset group, and every one has a hash key (in brackets).

[InjectSettings]
# Master switch (enabled). false returns the text unchanged everywhere, for example in one siteaccess.
Enabled=true

# First position (after): a paragraph number (3 = after the third counted paragraph), a negative number counted
# from the end (-1 = before the last paragraph), or middle.
After=3

# Again after every N further paragraphs (repeat_every); 0 = one block only.
RepeatEvery=0

# Most blocks placed in one text (max); only matters with RepeatEvery.
MaxInsertions=3

# With fewer counted paragraphs than this, the fallback is used (min_paragraphs); 0 = no minimum.
MinParagraphs=0

# When there is no position (short text, too few paragraphs, markup that cannot be handled safely)
# (fallback): append = after the text, prepend = before it, none = leave the block out. The text itself is never
# changed by a fallback.
Fallback=append

# Elements that count as paragraphs (anchors); a block is placed after one of them. Only top-level elements of
# the text count: a paragraph inside a list, table or custom tag never does. Add h2 to place blocks after headings.
Anchors[]
Anchors[]=p

# Never place a block directly before one of these (not_before): the position moves on to the next paragraph,
# so a sentence like "the following:" stays with its list.
NotBefore[]
NotBefore[]=ul
NotBefore[]=ol
NotBefore[]=dl
NotBefore[]=table

# A paragraph that holds one of these is an embed or block wrapper, not running text, and is not counted
# (block_children).
BlockChildren[]
BlockChildren[]=div
BlockChildren[]=table
BlockChildren[]=ul
BlockChildren[]=ol
BlockChildren[]=dl
BlockChildren[]=figure
BlockChildren[]=iframe
BlockChildren[]=object
BlockChildren[]=video
BlockChildren[]=audio
BlockChildren[]=embed
BlockChildren[]=blockquote
BlockChildren[]=pre
BlockChildren[]=h1
BlockChildren[]=h2
BlockChildren[]=h3
BlockChildren[]=h4
BlockChildren[]=h5
BlockChildren[]=h6

# Visible characters a paragraph needs to count (min_text). Whitespace, no-break spaces and zero-width characters
# do not count, so empty paragraphs (<p></p>, <p>&nbsp;</p>, <p><br /></p>) never do.
MinTextLength=1

# Step into a single wrapper element (div, section, article, main) around the whole text (descend).
Descend=enabled

# Wrapper element around each block (wrap): aside, div, section, figure, or empty for none. The wrapper gets the
# class below, a modifier class with the preset name (exp-inject--newsletter), data-exp-inject="<name>" and
# data-exp-inject-index="<n>".
Wrapper=aside
WrapperClass=exp-inject

# Markup of the block (html). Usually given in the template; a preset may set a fixed snippet.
Html=

# Template rendered for each placed block (template), only design: paths ending in .tpl. It runs in its own
# namespace with $index (1, 2, ...), $preset, $name and $node (the 'node' hash key, if given). Used when no html
# is given. The template is only rendered when the block is actually placed.
Template=

# Values the shipped block templates read.
[BoxSettings]
# Where the newsletter box links to (a path of this site or a full URL).
NewsletterUrl=/newsletter/subscribe
# Prefix of the ad slot identifiers: <prefix>-1, <prefix>-2, ...
AdSlotPrefix=article-inline
# Number of items in the "related" box.
RelatedLimit=3

# Presets: [Preset_<name>], used as {$text|exp_inject( '<name>' )}. Every [InjectSettings] setting may be set.

# A newsletter sign-up box after the third paragraph, only in articles with at least five; shorter ones get it
# at the end.
[Preset_newsletter]
After=3
MinParagraphs=5
Fallback=append
Template=design:exp_richtext_inject/box/newsletter.tpl

# The newest siblings of the article, in the middle of the text; left out of short texts. Pass the node:
# hash( 'node', $node ).
[Preset_related]
After=middle
MinParagraphs=4
Fallback=none
Template=design:exp_richtext_inject/box/related.tpl

# An ad slot after the fourth paragraph and again every six, at most three per article; none in short texts.
[Preset_ad_slot]
After=4
RepeatEvery=6
MaxInsertions=3
MinParagraphs=6
Fallback=none
Wrapper=div
Template=design:exp_richtext_inject/box/ad_slot.tpl

*/ ?>
