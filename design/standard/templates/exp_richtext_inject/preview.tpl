{* exp_richtext_inject/preview: where the blocks of one preset land in an object's rich text, and why.
   Variables: $node, $presets, $preset, $attribute_identifiers, $attribute_identifier, $attribute. *}
{def $base=concat( 'exp_richtext_inject/preview/', $node.node_id )
     $plan=false()}
<div class="exp-inject-preview">
<h1 class="exp-inject-preview__heading">{'Rich text blocks'|i18n( 'extension/exp_richtext_inject' )}: {$node.name|wash}</h1>

<p class="exp-inject-preview__intro">{'This page shows where the blocks of a preset are placed in the rich text of this object. Nothing is saved; the text itself is never changed.'|i18n( 'extension/exp_richtext_inject' )}</p>

<nav class="exp-inject-preview__choices" aria-label="{'Presets'|i18n( 'extension/exp_richtext_inject' )}">
    <span class="exp-inject-preview__choices-label">{'Preset'|i18n( 'extension/exp_richtext_inject' )}</span>
    {foreach $presets as $preset_name}
    <a class="exp-inject-preview__choice{if eq( $preset_name, $preset )} is-current{/if}" href={concat( $base, '/(preset)/', $preset_name, '/(attribute)/', $attribute_identifier )|ezurl}{if eq( $preset_name, $preset )} aria-current="page"{/if}>{$preset_name|wash}</a>
    {/foreach}
</nav>
{if gt( $attribute_identifiers|count, 1 )}
<nav class="exp-inject-preview__choices" aria-label="{'Rich text fields'|i18n( 'extension/exp_richtext_inject' )}">
    <span class="exp-inject-preview__choices-label">{'Field'|i18n( 'extension/exp_richtext_inject' )}</span>
    {foreach $attribute_identifiers as $identifier}
    <a class="exp-inject-preview__choice{if eq( $identifier, $attribute_identifier )} is-current{/if}" href={concat( $base, '/(preset)/', $preset, '/(attribute)/', $identifier )|ezurl}>{$identifier|wash}</a>
    {/foreach}
</nav>
{/if}

{if $attribute|not}
<p class="exp-inject-preview__notice">{'This object has no rich text with content.'|i18n( 'extension/exp_richtext_inject' )}</p>
{else}
{set $plan=$attribute.content.output.output_text|exp_inject_plan( $preset, hash( 'node', $node ) )}
<dl class="exp-inject-preview__summary">
    <div><dt>{'Result'|i18n( 'extension/exp_richtext_inject' )}</dt><dd><span class="exp-inject-preview__mode exp-inject-preview__mode--{$plan.mode|wash}">{$plan.mode|wash}</span></dd></div>
    <div><dt>{'Counted paragraphs'|i18n( 'extension/exp_richtext_inject' )}</dt><dd>{$plan.paragraphs}</dd></div>
    <div><dt>{'Blocks placed after paragraph'|i18n( 'extension/exp_richtext_inject' )}</dt><dd>{if $plan.positions|count}{$plan.positions|implode( ', ' )}{else}-{/if}</dd></div>
    {if $plan.reason}<div><dt>{'Why'|i18n( 'extension/exp_richtext_inject' )}</dt><dd>{$plan.reason|wash}</dd></div>{/if}
</dl>

<h2 class="exp-inject-preview__subheading">{'Top-level blocks of the text'|i18n( 'extension/exp_richtext_inject' )}</h2>
<div class="exp-inject-preview__scroll">
<table class="exp-inject-preview__table">
    <thead>
        <tr>
            <th scope="col">{'Element'|i18n( 'extension/exp_richtext_inject' )}</th>
            <th scope="col">{'Paragraph'|i18n( 'extension/exp_richtext_inject' )}</th>
            <th scope="col">{'Not counted because'|i18n( 'extension/exp_richtext_inject' )}</th>
            <th scope="col">{'Text'|i18n( 'extension/exp_richtext_inject' )}</th>
            <th scope="col">{'Block after it'|i18n( 'extension/exp_richtext_inject' )}</th>
        </tr>
    </thead>
    <tbody>
    {foreach $plan.blocks as $block}
        <tr{if $block.inserted|count} class="is-inserted"{/if}>
            <td><code>{$block.tag|wash}</code></td>
            <td>{if $block.anchor}{$block.anchor}{else}-{/if}</td>
            <td>{$block.note|wash}</td>
            <td>{$block.text|wash}</td>
            <td>{if $block.inserted|count}#{$block.inserted|implode( ', #' )}{/if}</td>
        </tr>
    {/foreach}
    </tbody>
</table>
</div>

<h2 class="exp-inject-preview__subheading">{'The text with the blocks'|i18n( 'extension/exp_richtext_inject' )}</h2>
<div class="exp-inject-preview__body">
{$plan.output}
</div>
{/if}
</div>
{undef $base $plan}
