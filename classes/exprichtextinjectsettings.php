<?php
/**
 * expRichTextInjectSettings: the options of one injection, from exp_richtext_inject.ini and the template.
 *
 * Order, last one wins: [InjectSettings] defaults, then the [Preset_<name>] group, then the hash given in the
 * template. A preset can be named as the operator's first parameter ('newsletter') or as hash( 'preset', ... ).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_richtext_inject
 */
class expRichTextInjectSettings
{
    /** INI setting name => option key, for [InjectSettings] and every [Preset_<name>] group. */
    const INI_MAP = array(
        'Enabled' => 'enabled',
        'After' => 'after',
        'RepeatEvery' => 'repeat_every',
        'MaxInsertions' => 'max',
        'MinParagraphs' => 'min_paragraphs',
        'Fallback' => 'fallback',
        'Anchors' => 'anchors',
        'NotBefore' => 'not_before',
        'BlockChildren' => 'block_children',
        'MinTextLength' => 'min_text',
        'Descend' => 'descend',
        'Wrapper' => 'wrap',
        'WrapperClass' => 'class',
        'Template' => 'template',
        'Html' => 'html',
    );

    /** Option keys a template may set in the hash (besides preset and node). */
    const HASH_KEYS = array( 'enabled', 'after', 'repeat_every', 'max', 'min_paragraphs', 'fallback', 'anchors',
                             'not_before', 'block_children', 'min_text', 'descend', 'wrap', 'class', 'template',
                             'html', 'name' );

    /**
     * @return eZINI
     */
    public static function ini()
    {
        return eZINI::instance( 'exp_richtext_inject.ini' );
    }

    /**
     * The options for one call of the operator.
     *
     * @param string|array|null $first a preset name or an option hash
     * @param array|null $second an option hash that wins over the first parameter
     * @return array the injector options plus enabled (bool), error (string), template (string), preset (string),
     *               node (mixed)
     */
    public static function resolve( $first, $second = null )
    {
        $hash = array();
        $preset = '';
        if ( is_string( $first ) )
            $preset = trim( $first );
        elseif ( is_array( $first ) )
            $hash = $first;
        if ( is_array( $second ) )
            $hash = array_merge( $hash, $second );
        if ( isset( $hash['preset'] ) && is_string( $hash['preset'] ) && trim( $hash['preset'] ) !== '' )
            $preset = trim( $hash['preset'] );

        $options = array_merge( expRichTextInjector::defaults(),
                                array( 'enabled' => true, 'error' => '', 'template' => '', 'preset' => '', 'node' => null ) );
        $ini = self::ini();
        $options = self::applyGroup( $ini, 'InjectSettings', $options );

        if ( $preset !== '' )
        {
            $group = 'Preset_' . $preset;
            if ( !preg_match( '/^[A-Za-z0-9_-]+$/', $preset ) || !$ini->hasGroup( $group ) )
            {
                $options['enabled'] = false;
                $options['error'] = 'unknown preset "' . $preset . '" (no [' . $group . '] in exp_richtext_inject.ini)';
                return $options;
            }
            $options = self::applyGroup( $ini, $group, $options );
            $options['preset'] = $preset;
            $options['name'] = $preset;
        }

        foreach ( self::HASH_KEYS as $key )
        {
            if ( array_key_exists( $key, $hash ) )
                $options[$key] = $hash[$key];
        }
        if ( array_key_exists( 'node', $hash ) )
            $options['node'] = $hash['node'];

        $options['enabled'] = expRichTextInjector::bool( $options['enabled'] );
        $options['template'] = trim( (string)$options['template'] );
        if ( $options['template'] !== '' && !self::isSafeTemplate( $options['template'] ) )
        {
            $options['error'] = 'template "' . $options['template'] . '" is not a design: template path';
            $options['template'] = '';
        }
        return array_merge( $options, expRichTextInjector::normalize( $options ) );
    }

    /**
     * Applies one INI group over $options.
     *
     * @param eZINI $ini
     * @param string $group
     * @param array $options
     * @return array
     */
    protected static function applyGroup( $ini, $group, array $options )
    {
        foreach ( self::INI_MAP as $setting => $key )
        {
            if ( !$ini->hasVariable( $group, $setting ) )
                continue;
            $value = $ini->variable( $group, $setting );
            if ( in_array( $key, array( 'anchors', 'not_before', 'block_children' ), true ) )
                $value = expRichTextInjector::tagList( is_array( $value ) ? $value : array( $value ) );
            $options[$key] = $value;
        }
        return $options;
    }

    /**
     * Only design: templates below the design tree, ending in .tpl, without parent steps.
     *
     * @param string $uri
     * @return bool
     */
    public static function isSafeTemplate( $uri )
    {
        $uri = (string)$uri;
        return strpos( $uri, 'design:' ) === 0
            && substr( $uri, -4 ) === '.tpl'
            && strpos( $uri, '..' ) === false
            && strpos( $uri, "\0" ) === false
            && preg_match( '#^design:[A-Za-z0-9_./-]+$#', $uri ) === 1;
    }

    /**
     * The names of all presets in exp_richtext_inject.ini.
     *
     * @return string[]
     */
    public static function presetNames()
    {
        $ini = self::ini();
        $names = array();
        if ( method_exists( $ini, 'groups' ) )
        {
            foreach ( array_keys( $ini->groups() ) as $group )
            {
                if ( strpos( $group, 'Preset_' ) === 0 )
                    $names[] = substr( $group, 7 );
            }
        }
        sort( $names );
        return $names;
    }
}
