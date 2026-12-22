<?php
/**
 * Template operators of exp_richtext_inject:
 *
 *   {$html|exp_inject( 'newsletter' )}                           a preset of exp_richtext_inject.ini
 *   {$html|exp_inject( 'newsletter', hash( 'node', $node ) )}    a preset, some options changed
 *   {$html|exp_inject( hash( 'after', 3, 'html', $box ) )}       options only
 *   {def $plan=$html|exp_inject_plan( 'newsletter' )}            where the blocks would go, and why
 *   {$html|exp_inject_count()}                                   how many paragraphs count as positions
 *
 * The options are described in settings/exp_richtext_inject.ini.append.php. A block comes from 'html' (a string,
 * or an array used one after the other) or from 'template' (a design: template rendered once per placed block, with
 * $index, $preset, $name and $node set; see renderer()).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_richtext_inject
 */
// the helpers, for runtimes whose autoload map predates the extension (see autoloads/eztemplateautoload.php)
if ( !class_exists( 'expRichTextInjector', true ) )
    require_once __DIR__ . '/exprichtextinjector.php';
if ( !class_exists( 'expRichTextInjectSettings', true ) )
    require_once __DIR__ . '/exprichtextinjectsettings.php';

class expRichTextInjectOperator
{
    /** The template namespace the block templates run in. */
    const TEMPLATE_NAMESPACE = 'exp_richtext_inject';

    public function operatorList()
    {
        return array( 'exp_inject', 'exp_inject_plan', 'exp_inject_count' );
    }

    public function namedParameterPerOperator()
    {
        return true;
    }

    public function namedParameterList()
    {
        $params = array( 'options' => array( 'type' => 'mixed', 'required' => false, 'default' => false ),
                         'overrides' => array( 'type' => 'array', 'required' => false, 'default' => false ) );
        return array( 'exp_inject' => $params, 'exp_inject_plan' => $params, 'exp_inject_count' => $params );
    }

    public function modify( $tpl, $operatorName, $operatorParameters, $rootNamespace, $currentNamespace, &$operatorValue, $namedParameters )
    {
        $html = is_scalar( $operatorValue ) ? (string)$operatorValue : '';
        $first = $namedParameters['options'];
        $second = is_array( $namedParameters['overrides'] ) ? $namedParameters['overrides'] : null;

        try
        {
            $options = expRichTextInjectSettings::resolve( ( is_string( $first ) || is_array( $first ) ) ? $first : null, $second );
        }
        catch ( Exception $e )
        {
            eZDebug::writeError( $e->getMessage(), __METHOD__ );
            $operatorValue = $operatorName === 'exp_inject_count' ? 0 : ( $operatorName === 'exp_inject_plan' ? array() : $html );
            return;
        }
        if ( $options['error'] !== '' )
            eZDebug::writeWarning( $options['error'], $operatorName );

        if ( $options['template'] !== '' && !$this->hasHtml( $options['html'] ) )
            $options['renderer'] = $this->renderer( $tpl, $options );

        $injector = new expRichTextInjector( $options );
        if ( $operatorName === 'exp_inject_count' )
        {
            $operatorValue = $injector->countParagraphs( $html );
            return;
        }
        if ( !$options['enabled'] )
        {
            $operatorValue = $operatorName === 'exp_inject_plan'
                ? array( 'mode' => 'none', 'reason' => $options['error'] !== '' ? $options['error'] : 'disabled',
                         'paragraphs' => $injector->countParagraphs( $html ), 'positions' => array(), 'blocks' => array(),
                         'output' => $html )
                : $html;
            return;
        }

        $plan = $injector->plan( $html );
        if ( $plan['mode'] !== expRichTextInjector::MODE_INLINE && $plan['reason'] !== '' )
            eZDebug::writeNotice( 'exp_inject' . ( $options['preset'] !== '' ? ' ' . $options['preset'] : '' ) . ': ' . $plan['mode'] . ', ' . $plan['reason'], __METHOD__ );
        $operatorValue = $operatorName === 'exp_inject_plan' ? $plan : $plan['output'];
    }

    /**
     * Whether an html option holds any markup.
     *
     * @param mixed $html
     * @return bool
     */
    protected function hasHtml( $html )
    {
        if ( is_array( $html ) )
        {
            foreach ( $html as $item )
            {
                if ( trim( (string)$item ) !== '' )
                    return true;
            }
            return false;
        }
        return trim( (string)$html ) !== '';
    }

    /**
     * A callable that renders the block template for block $index, in its own namespace so the calling template's
     * variables are neither read nor changed.
     *
     * @param eZTemplate $tpl
     * @param array $options
     * @return callable
     */
    protected function renderer( $tpl, array $options )
    {
        $uri = $options['template'];
        $variables = array( 'preset' => $options['preset'], 'node' => $options['node'], 'name' => $options['name'] );
        return function ( $index ) use ( $tpl, $uri, $variables )
        {
            $ns = expRichTextInjectOperator::TEMPLATE_NAMESPACE;
            $variables['index'] = (int)$index;
            foreach ( $variables as $name => $value )
                $tpl->setVariable( $name, $value, $ns );
            $textElements = array();
            $templateUri = $uri;
            eZTemplateIncludeFunction::handleInclude( $textElements, $templateUri, $tpl, '', $ns );
            foreach ( array_keys( $variables ) as $name )
                $tpl->unsetVariable( $name, $ns );
            return is_array( $textElements ) ? implode( '', $textElements ) : '';
        };
    }
}
