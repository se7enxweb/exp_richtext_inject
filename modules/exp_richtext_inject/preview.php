<?php
/**
 * exp_richtext_inject/preview: shows an object's rich text with the blocks of one preset placed, and the plan
 * (which top-level blocks count as paragraphs, and why the others do not). Read only, GET (and HEAD) only: other
 * methods get 405 Method Not Allowed. Needs the policy exp_richtext_inject/preview and read access to the node.
 *
 * URL: /exp_richtext_inject/preview/<NodeID>/(preset)/<name>/(attribute)/<identifier>
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_richtext_inject
 */
// the classes, for runtimes whose autoload map predates the extension
if ( !class_exists( 'expRichTextInjectSettings', true ) )
    require_once __DIR__ . '/../../classes/exprichtextinjectsettings.php';
if ( !class_exists( 'expRichTextInjector', true ) )
    require_once __DIR__ . '/../../classes/exprichtextinjector.php';

$Module = $Params['Module'];

// read only: a view that changes nothing answers GET (and HEAD) and refuses every other method
$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string)$_SERVER['REQUEST_METHOD'] ) : 'GET';
if ( $method !== 'GET' && $method !== 'HEAD' )
{
    if ( !headers_sent() )
    {
        header( 'HTTP/1.1 405 Method Not Allowed' );
        header( 'Allow: GET, HEAD' );
        header( 'Content-Type: text/plain; charset=utf-8' );
    }
    echo "Method Not Allowed\n";
    eZExecution::cleanExit();
}

$nodeId = (int)$Params['NodeID'];
$userParameters = isset( $Params['UserParameters'] ) && is_array( $Params['UserParameters'] ) ? $Params['UserParameters'] : array();

$node = $nodeId > 0 ? eZContentObjectTreeNode::fetch( $nodeId ) : null;
if ( !$node instanceof eZContentObjectTreeNode )
    return $Module->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );
if ( !$node->canRead() )
    return $Module->handleError( eZError::KERNEL_ACCESS_DENIED, 'kernel' );

$presets = expRichTextInjectSettings::presetNames();
$preset = isset( $userParameters['preset'] ) ? (string)$userParameters['preset'] : '';
if ( !in_array( $preset, $presets, true ) )
    $preset = $presets ? $presets[0] : '';

// the rich text attributes of the object; the one asked for, or the one with the most text (the body, usually)
$attributes = array();
foreach ( $node->dataMap() as $identifier => $attribute )
{
    if ( $attribute->attribute( 'data_type_string' ) === 'ezxmltext' )
        $attributes[$identifier] = $attribute;
}
$wanted = isset( $userParameters['attribute'] ) ? (string)$userParameters['attribute'] : '';
$current = null;
if ( $wanted !== '' && isset( $attributes[$wanted] ) )
    $current = $wanted;
if ( $current === null )
{
    $longest = 0;
    foreach ( $attributes as $identifier => $attribute )
    {
        $length = strlen( (string)$attribute->attribute( 'data_text' ) );
        if ( $attribute->attribute( 'has_content' ) && $length > $longest )
        {
            $longest = $length;
            $current = $identifier;
        }
    }
}

$tpl = eZTemplate::factory();
$tpl->setVariable( 'node', $node );
$tpl->setVariable( 'presets', $presets );
$tpl->setVariable( 'preset', $preset );
$tpl->setVariable( 'attribute_identifiers', array_keys( $attributes ) );
$tpl->setVariable( 'attribute_identifier', $current === null ? '' : $current );
$tpl->setVariable( 'attribute', $current === null ? false : $attributes[$current] );

$Result = array();
$Result['content'] = $tpl->fetch( 'design:exp_richtext_inject/preview.tpl' );
$Result['path'] = array(
    array( 'url' => false, 'text' => ezpI18n::tr( 'extension/exp_richtext_inject', 'Rich text blocks' ) ),
    array( 'url' => false, 'text' => $node->attribute( 'name' ) ),
);
