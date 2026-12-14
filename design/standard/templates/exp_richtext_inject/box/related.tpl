{* exp_richtext_inject: the newest siblings of the article. Needs hash( 'node', $node ); renders nothing without
   it (and the block is then left out). Number of items: exp_richtext_inject.ini [BoxSettings] RelatedLimit. *}
{if and( is_set( $node ), is_object( $node ) )}
{def $related_limit=ezini( 'BoxSettings', 'RelatedLimit', 'exp_richtext_inject.ini' )|int
     $related_items=fetch( 'content', 'list', hash( 'parent_node_id', $node.parent_node_id,
                                                     'limit', sum( $related_limit, 1 ),
                                                     'sort_by', array( 'published', false() ),
                                                     'main_node_only', true() ) )
     $related_shown=0}
{if gt( $related_items|count, 1 )}
<p class="exp-inject__title">{'Also in this section'|i18n( 'extension/exp_richtext_inject' )}</p>
<ul class="exp-inject__list">
{foreach $related_items as $related_item}{if and( ne( $related_item.node_id, $node.node_id ), lt( $related_shown, $related_limit ) )}
    <li><a href={$related_item.url_alias|ezurl}>{$related_item.name|wash}</a></li>{set $related_shown=inc( $related_shown )}
{/if}{/foreach}
</ul>
{/if}
{undef $related_limit $related_items $related_shown}
{/if}
