<?php
/**
 * expRichTextInjector: places one or more HTML blocks between the top-level blocks of rendered rich text.
 *
 * The rich text is parsed with DOMDocument, never matched with regular expressions. The blocks to insert are never
 * parsed: placeholders (HTML comments with a random token) go into the tree, the tree is written back with
 * saveHTML(), and only then are the placeholders replaced with the block markup. Whatever the block contains (an ad
 * tag with a script, a form, broken markup of a third party) reaches the page exactly as it was given.
 *
 * When the text cannot be handled safely (invalid UTF-8, unbalanced markup that would spill out of its container,
 * too few paragraphs, no usable position) the class falls back to plain string concatenation: the block is
 * appended (or prepended, or left out), and the rich text itself is returned byte for byte as it came in.
 *
 * This class needs no kernel: it runs in tests and in any PHP 7.4 to 8.6 script.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_richtext_inject
 */
class expRichTextInjector
{
    /** The positions were found between the blocks of the text. */
    const MODE_INLINE = 'inline';
    /** The block was added after the text (fallback). */
    const MODE_APPEND = 'append';
    /** The block was added before the text (fallback). */
    const MODE_PREPEND = 'prepend';
    /** Nothing was added. */
    const MODE_NONE = 'none';

    /** Wrapper elements a block may get; anything else means no wrapper. */
    const WRAPPER_TAGS = array( 'aside', 'div', 'section', 'figure' );

    /** @var array */
    protected $options;

    /** @var array the plan of the last run (see plan()) */
    protected $lastPlan = array();

    /**
     * @param array $options see defaults()
     */
    public function __construct( array $options = array() )
    {
        $this->options = self::normalize( array_merge( self::defaults(), $options ) );
    }

    /**
     * The options and their defaults. The INI file [InjectSettings] documents each of them.
     *
     * @return array
     */
    public static function defaults()
    {
        return array(
            // first position: a paragraph number (1 = after the first), a negative number counted from the end
            // (-1 = before the last paragraph) or 'middle'
            'after' => 3,
            // 0 = one block only; N = again after every N further paragraphs
            'repeat_every' => 0,
            // most blocks placed in one text (only matters with repeat_every)
            'max' => 3,
            // fewer counted paragraphs than this: fallback
            'min_paragraphs' => 0,
            // append, prepend or none
            'fallback' => self::MODE_APPEND,
            // elements counted as paragraphs (insertion happens after them)
            'anchors' => array( 'p' ),
            // never insert directly before one of these: the position moves on to the next paragraph
            'not_before' => array( 'ul', 'ol', 'dl', 'table' ),
            // a paragraph holding one of these is an embed wrapper, not a paragraph, and is not counted
            'block_children' => array( 'div', 'table', 'ul', 'ol', 'dl', 'figure', 'iframe', 'object', 'video',
                                       'audio', 'embed', 'blockquote', 'pre', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ),
            // a paragraph needs at least this many visible characters to be counted
            'min_text' => 1,
            // step into a lone wrapper element (div, section, article, main) around the whole text
            'descend' => true,
            // markup to insert: a string, or a list of strings used one after the other
            'html' => '',
            // callable( int $index ) returning the markup of block $index (1-based); wins over html
            'renderer' => null,
            // wrapper element (aside, div, section, figure) or '' for none
            'wrap' => 'aside',
            // wrapper class; the name is added as a modifier class
            'class' => 'exp-inject',
            // a short name of the block (preset name), used in the wrapper's class and data attribute
            'name' => '',
        );
    }

    /**
     * Cleans one set of options: types, lower-case tag names, the allowed values.
     *
     * @param array $o
     * @return array
     */
    public static function normalize( array $o )
    {
        $after = $o['after'];
        if ( is_string( $after ) && strtolower( trim( $after ) ) === 'middle' )
            $o['after'] = 'middle';
        else
            $o['after'] = (int)$after;
        $o['repeat_every'] = max( 0, (int)$o['repeat_every'] );
        $o['max'] = max( 1, (int)$o['max'] );
        $o['min_paragraphs'] = max( 0, (int)$o['min_paragraphs'] );
        $o['min_text'] = max( 0, (int)$o['min_text'] );
        $fallback = strtolower( trim( (string)$o['fallback'] ) );
        $o['fallback'] = in_array( $fallback, array( self::MODE_APPEND, self::MODE_PREPEND, self::MODE_NONE ), true )
            ? $fallback : self::MODE_APPEND;
        foreach ( array( 'anchors', 'not_before', 'block_children' ) as $key )
            $o[$key] = self::tagList( $o[$key] );
        $o['descend'] = self::bool( $o['descend'] );
        $wrap = strtolower( trim( (string)$o['wrap'] ) );
        $o['wrap'] = in_array( $wrap, self::WRAPPER_TAGS, true ) ? $wrap : '';
        $o['class'] = self::cleanClassList( (string)$o['class'] );
        $o['name'] = self::cleanName( (string)$o['name'] );
        if ( $o['renderer'] !== null && !is_callable( $o['renderer'] ) )
            $o['renderer'] = null;
        return $o;
    }

    /**
     * Inserts the block(s) into $html and returns the result. The plan of the run is kept (lastPlan()).
     *
     * @param string $html rendered rich text
     * @return string
     */
    public function inject( $html )
    {
        $html = (string)$html;
        $plan = $this->plan( $html );
        $this->lastPlan = $plan;
        return $plan['output'];
    }

    /**
     * The plan of the last inject() call.
     *
     * @return array
     */
    public function lastPlan()
    {
        return $this->lastPlan;
    }

    /**
     * Works out where the block(s) go and builds the result.
     *
     * Returns an array with:
     * - mode: inline, append, prepend or none
     * - reason: why a fallback was taken ('' for inline)
     * - paragraphs: number of counted paragraphs
     * - positions: the paragraph numbers a block was placed after (inline mode)
     * - blocks: one entry per top-level node: tag, anchor (paragraph number or 0), note (why not counted), text
     *   (a short excerpt), inserted (block indexes placed after this node)
     * - output: the resulting HTML
     *
     * @param string $html
     * @return array
     */
    public function plan( $html )
    {
        $html = (string)$html;
        $plan = array( 'mode' => self::MODE_NONE, 'reason' => '', 'paragraphs' => 0, 'positions' => array(),
                       'blocks' => array(), 'output' => $html );
        $o = $this->options;

        if ( !$this->hasBlocks() )
        {
            $plan['reason'] = 'nothing to insert';
            return $plan;
        }
        if ( trim( $html ) === '' )
            return $this->fallback( $plan, $html, 'empty text' );
        if ( !self::isUtf8( $html ) )
            return $this->fallback( $plan, $html, 'text is not valid UTF-8' );

        $token = self::token( $html );
        $parsed = self::parse( self::repairCharacterReferences( $html ) );
        if ( $parsed === false )
            return $this->fallback( $plan, $html, 'markup could not be parsed without changing its structure' );
        list( $doc, $root ) = $parsed;

        $container = $o['descend'] ? self::descend( $root ) : $root;

        // classify the top-level nodes of the container
        $children = array();
        foreach ( $container->childNodes as $child )
            $children[] = $child;
        $anchorIndexes = array();
        foreach ( $children as $i => $child )
        {
            $info = $this->classify( $child );
            if ( $info['anchor'] )
            {
                $anchorIndexes[] = $i;
                $info['anchor'] = count( $anchorIndexes );
            }
            else
            {
                $info['anchor'] = 0;
            }
            $info['inserted'] = array();
            if ( $info['tag'] !== '#ws' )
                $plan['blocks'][$i] = $info;
        }
        $n = count( $anchorIndexes );
        $plan['paragraphs'] = $n;

        if ( $n === 0 )
            return $this->fallback( $plan, $html, 'no paragraph to anchor to' );
        if ( $n < $o['min_paragraphs'] )
            return $this->fallback( $plan, $html, sprintf( '%d paragraphs, fewer than the %d required', $n, $o['min_paragraphs'] ) );

        $first = $this->firstPosition( $n );
        if ( $first < 1 || $first > $n )
            return $this->fallback( $plan, $html, sprintf( 'position %s is outside the %d paragraphs', (string)$o['after'], $n ) );

        // the wanted paragraph numbers, then moved past positions directly before a list or table
        $wanted = array( $first );
        if ( $o['repeat_every'] > 0 )
        {
            for ( $k = $first + $o['repeat_every']; $k <= $n && count( $wanted ) < $o['max']; $k += $o['repeat_every'] )
                $wanted[] = $k;
        }
        $positions = array();
        $last = 0;
        foreach ( $wanted as $k )
        {
            $k = max( $k, $last + 1 );
            while ( $k <= $n && $this->blockedAfter( $children, $anchorIndexes[$k - 1] ) )
                $k++;
            if ( $k > $n )
                break;
            $positions[] = $k;
            $last = $k;
        }
        if ( !$positions )
            return $this->fallback( $plan, $html, 'every possible position is directly before a list or table' );

        // placeholders into the tree, the tree back to text, then the real markup in
        $replacements = array();
        foreach ( $positions as $index0 => $k )
        {
            $index = $index0 + 1;
            $childIndex = $anchorIndexes[$k - 1];
            $marker = 'exp-inject-' . $token . '-' . $index;
            $comment = $doc->createComment( $marker );
            $ref = $children[$childIndex]->nextSibling;
            if ( $ref )
                $container->insertBefore( $comment, $ref );
            else
                $container->appendChild( $comment );
            $replacements['<!--' . $marker . '-->'] = $this->block( $index );
            $plan['blocks'][$childIndex]['inserted'][] = $index;
        }

        $out = '';
        foreach ( $root->childNodes as $child )
            $out .= $doc->saveHTML( $child );
        $count = 0;
        $out = str_replace( array_keys( $replacements ), array_values( $replacements ), $out, $count );
        if ( $count !== count( $replacements ) )
        {
            $plan['blocks'] = array_map( array( __CLASS__, 'clearInserted' ), $plan['blocks'] );
            return $this->fallback( $plan, $html, 'the placeholders did not survive serialization' );
        }

        $plan['blocks'] = array_values( $plan['blocks'] );
        $plan['mode'] = self::MODE_INLINE;
        $plan['positions'] = $positions;
        $plan['output'] = $out;
        return $plan;
    }

    /**
     * Number of counted paragraphs in $html with the current options (0 when it cannot be parsed).
     *
     * @param string $html
     * @return int
     */
    public function countParagraphs( $html )
    {
        $html = (string)$html;
        if ( trim( $html ) === '' || !self::isUtf8( $html ) )
            return 0;
        $parsed = self::parse( self::repairCharacterReferences( $html ) );
        if ( $parsed === false )
            return 0;
        $container = $this->options['descend'] ? self::descend( $parsed[1] ) : $parsed[1];
        $n = 0;
        foreach ( $container->childNodes as $child )
        {
            $info = $this->classify( $child );
            if ( $info['anchor'] )
                $n++;
        }
        return $n;
    }

    /**
     * The markup of block $index (1-based), wrapped.
     *
     * @param int $index
     * @return string
     */
    public function block( $index )
    {
        $o = $this->options;
        if ( $o['renderer'] !== null )
        {
            $markup = (string)call_user_func( $o['renderer'], $index );
        }
        elseif ( is_array( $o['html'] ) )
        {
            $list = array_values( $o['html'] );
            $markup = $list ? (string)$list[( $index - 1 ) % count( $list )] : '';
        }
        else
        {
            $markup = (string)$o['html'];
        }
        if ( trim( $markup ) === '' || $o['wrap'] === '' )
            return $markup;

        $classes = $o['class'];
        if ( $o['name'] !== '' )
            $classes = trim( $classes . ' ' . ( $o['class'] !== '' ? strtok( $o['class'], ' ' ) : 'exp-inject' ) . '--' . $o['name'] );
        $attr = '';
        if ( $classes !== '' )
            $attr .= ' class="' . htmlspecialchars( $classes, ENT_QUOTES, 'UTF-8' ) . '"';
        if ( $o['name'] !== '' )
            $attr .= ' data-exp-inject="' . htmlspecialchars( $o['name'], ENT_QUOTES, 'UTF-8' ) . '"';
        $attr .= ' data-exp-inject-index="' . (int)$index . '"';
        return '<' . $o['wrap'] . $attr . '>' . $markup . '</' . $o['wrap'] . '>';
    }

    /**
     * Whether there is anything to insert at all.
     *
     * @return bool
     */
    protected function hasBlocks()
    {
        $o = $this->options;
        if ( $o['renderer'] !== null )
            return true;
        if ( is_array( $o['html'] ) )
        {
            foreach ( $o['html'] as $item )
            {
                if ( trim( (string)$item ) !== '' )
                    return true;
            }
            return false;
        }
        return trim( (string)$o['html'] ) !== '';
    }

    /**
     * The first paragraph number from the 'after' option.
     *
     * @param int $n counted paragraphs
     * @return int
     */
    protected function firstPosition( $n )
    {
        $after = $this->options['after'];
        if ( $after === 'middle' )
            return max( 1, (int)ceil( $n / 2 ) );
        if ( $after < 0 )
            return $n + $after;
        return $after;
    }

    /**
     * Whether the next meaningful sibling after child $index is an element listed in not_before.
     *
     * @param DOMNode[] $children
     * @param int $index
     * @return bool
     */
    protected function blockedAfter( array $children, $index )
    {
        $count = count( $children );
        for ( $i = $index + 1; $i < $count; $i++ )
        {
            $node = $children[$i];
            if ( $node->nodeType === XML_COMMENT_NODE )
                continue;
            if ( $node->nodeType === XML_TEXT_NODE && self::visibleLength( $node->textContent ) === 0 )
                continue;
            return $node->nodeType === XML_ELEMENT_NODE
                && in_array( strtolower( $node->nodeName ), $this->options['not_before'], true );
        }
        return false;
    }

    /**
     * Describes one top-level node: tag, whether it is a counted paragraph, and why not.
     *
     * @param DOMNode $node
     * @return array
     */
    protected function classify( DOMNode $node )
    {
        $info = array( 'tag' => '', 'anchor' => false, 'note' => '', 'text' => '' );
        if ( $node->nodeType === XML_COMMENT_NODE )
        {
            $info['tag'] = '#comment';
            $info['note'] = 'comment';
            return $info;
        }
        if ( $node->nodeType !== XML_ELEMENT_NODE )
        {
            $length = self::visibleLength( $node->textContent );
            $info['tag'] = $length === 0 ? '#ws' : '#text';
            $info['note'] = 'loose text';
            $info['text'] = self::excerpt( $node->textContent );
            return $info;
        }
        $tag = strtolower( $node->nodeName );
        $info['tag'] = $tag;
        $info['text'] = self::excerpt( $node->textContent );
        $classAttr = $node instanceof DOMElement ? trim( $node->getAttribute( 'class' ) ) : '';
        if ( $classAttr !== '' )
            $info['tag'] .= '.' . implode( '.', preg_split( '/\s+/', $classAttr ) );
        if ( !in_array( $tag, $this->options['anchors'], true ) )
        {
            $info['note'] = 'not a paragraph element';
            return $info;
        }
        foreach ( $this->options['block_children'] as $blockTag )
        {
            if ( $node->getElementsByTagName( $blockTag )->length > 0 )
            {
                $info['note'] = 'holds a ' . $blockTag . ' (embed or block)';
                return $info;
            }
        }
        if ( self::visibleLength( $node->textContent ) < max( 1, $this->options['min_text'] ) )
        {
            $info['note'] = 'too little text';
            return $info;
        }
        $info['anchor'] = true;
        return $info;
    }

    /**
     * The fallback: concatenation only, the text itself untouched.
     *
     * @param array $plan
     * @param string $html
     * @param string $reason
     * @return array
     */
    protected function fallback( array $plan, $html, $reason )
    {
        $plan['blocks'] = array_values( $plan['blocks'] );
        $plan['reason'] = $reason;
        $plan['positions'] = array();
        $mode = $this->options['fallback'];
        $plan['mode'] = $mode;
        if ( $mode === self::MODE_APPEND )
            $plan['output'] = $html . $this->block( 1 );
        elseif ( $mode === self::MODE_PREPEND )
            $plan['output'] = $this->block( 1 ) . $html;
        else
            $plan['output'] = $html;
        return $plan;
    }

    /**
     * Parses $html into a document and returns array( DOMDocument, root element ), or false when the markup would
     * not stay inside its container (stray closing tags, a whole document, a frameset).
     *
     * @param string $html
     * @return array|false
     */
    protected static function parse( $html )
    {
        if ( !class_exists( 'DOMDocument' ) )
            return false;
        $rootId = 'exp-inject-root';
        $source = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8">'
                . '</head><body><div id="' . $rootId . '">' . $html . '</div></body></html>';

        $previous = libxml_use_internal_errors( true );
        $doc = new DOMDocument( '1.0', 'UTF-8' );
        $doc->preserveWhiteSpace = true;
        $flags = LIBXML_NONET;
        if ( defined( 'LIBXML_PARSEHUGE' ) )
            $flags |= LIBXML_PARSEHUGE;
        $ok = $doc->loadHTML( $source, $flags );
        libxml_clear_errors();
        libxml_use_internal_errors( $previous );
        if ( !$ok )
            return false;

        $body = $doc->getElementsByTagName( 'body' )->item( 0 );
        if ( !$body )
            return false;
        $root = null;
        foreach ( $body->childNodes as $child )
        {
            if ( $child->nodeType === XML_TEXT_NODE && self::visibleLength( $child->textContent ) === 0 )
                continue;
            if ( $root === null && $child instanceof DOMElement && $child->getAttribute( 'id' ) === $rootId )
            {
                $root = $child;
                continue;
            }
            // something spilled out of the wrapper: the markup is unbalanced
            return false;
        }
        if ( $root === null )
            return false;
        // the parser drops what it cannot place (text after a stray </html>, for one): the text must be complete
        if ( self::textFingerprint( $root->textContent ) !== self::textFingerprint( self::sourceText( $html ) ) )
            return false;
        return array( $doc, $root );
    }

    /**
     * The text of the source markup without a parser: tags and comments removed, entities decoded. Only used as a
     * checksum against the parsed tree; when the two disagree the text is not touched.
     *
     * @param string $html
     * @return string
     */
    protected static function sourceText( $html )
    {
        return html_entity_decode( strip_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    }

    /**
     * Rewrites numeric character references the way an HTML5 browser reads them, before the text is parsed:
     * &#128; to &#159; are Windows-1252 characters (text pasted from word processors into older installs is full of
     * &#150; and &#147;), and &#0;, surrogates and numbers past U+10FFFF become U+FFFD. Without this the parser
     * would turn &#150; into an invisible control character where the browser showed an en dash. Only the
     * references change; they stay references.
     *
     * @param string $html
     * @return string
     */
    public static function repairCharacterReferences( $html )
    {
        if ( strpos( $html, '&#' ) === false )
            return $html;
        $result = preg_replace_callback( '/&#(?:([0-9]{1,8})|[xX]([0-9A-Fa-f]{1,7}));?/', array( __CLASS__, 'repairReference' ), $html );
        return $result === null ? $html : $result;
    }

    /**
     * @param array $m
     * @return string
     */
    protected static function repairReference( array $m )
    {
        $code = ( isset( $m[2] ) && $m[2] !== '' ) ? hexdec( $m[2] ) : (int)$m[1];
        $windows1252 = array(
            0x80 => 0x20AC, 0x82 => 0x201A, 0x83 => 0x0192, 0x84 => 0x201E, 0x85 => 0x2026, 0x86 => 0x2020,
            0x87 => 0x2021, 0x88 => 0x02C6, 0x89 => 0x2030, 0x8A => 0x0160, 0x8B => 0x2039, 0x8C => 0x0152,
            0x8E => 0x017D, 0x91 => 0x2018, 0x92 => 0x2019, 0x93 => 0x201C, 0x94 => 0x201D, 0x95 => 0x2022,
            0x96 => 0x2013, 0x97 => 0x2014, 0x98 => 0x02DC, 0x99 => 0x2122, 0x9A => 0x0161, 0x9B => 0x203A,
            0x9C => 0x0153, 0x9E => 0x017E, 0x9F => 0x0178,
        );
        if ( isset( $windows1252[$code] ) )
            return '&#' . $windows1252[$code] . ';';
        if ( $code === 0 || ( $code >= 0xD800 && $code <= 0xDFFF ) || $code > 0x10FFFF )
            return '&#65533;';
        return $m[0];
    }

    /**
     * A text reduced to its visible characters, for comparing two texts.
     *
     * @param string $text
     * @return string
     */
    protected static function textFingerprint( $text )
    {
        $text = preg_replace( '/[\s\p{C}\x{00A0}]+/u', '', (string)$text );
        return $text === null ? '' : $text;
    }

    /**
     * Steps into a lone wrapper (div, section, article, main) that holds the whole text.
     *
     * @param DOMElement $root
     * @return DOMElement
     */
    protected static function descend( DOMElement $root )
    {
        $container = $root;
        for ( $depth = 0; $depth < 5; $depth++ )
        {
            $only = null;
            foreach ( $container->childNodes as $child )
            {
                if ( $child->nodeType === XML_COMMENT_NODE )
                    continue;
                if ( $child->nodeType === XML_TEXT_NODE && self::visibleLength( $child->textContent ) === 0 )
                    continue;
                if ( $only !== null || !( $child instanceof DOMElement ) )
                    return $container;
                $only = $child;
            }
            if ( $only === null || !in_array( strtolower( $only->nodeName ), array( 'div', 'section', 'article', 'main' ), true ) )
                return $container;
            $container = $only;
        }
        return $container;
    }

    /**
     * Visible characters of a text: whitespace, no-break spaces and zero-width characters do not count.
     *
     * @param string $text
     * @return int
     */
    public static function visibleLength( $text )
    {
        $text = preg_replace( '/[\s\x{00A0}\x{200B}\x{200C}\x{200D}\x{2060}\x{FEFF}]+/u', '', (string)$text );
        if ( $text === null )
            return 0;
        return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : (int)preg_match_all( '/./us', $text );
    }

    /**
     * Whether $text is valid UTF-8.
     *
     * @param string $text
     * @return bool
     */
    public static function isUtf8( $text )
    {
        return preg_match( '//u', (string)$text ) === 1;
    }

    /**
     * A token that does not occur in $html, for the placeholders.
     *
     * @param string $html
     * @return string
     */
    protected static function token( $html )
    {
        do
        {
            $token = bin2hex( random_bytes( 8 ) );
        }
        while ( strpos( $html, $token ) !== false );
        return $token;
    }

    /**
     * @param array $block
     * @return array
     */
    protected static function clearInserted( array $block )
    {
        $block['inserted'] = array();
        return $block;
    }

    /**
     * A short excerpt of a text for the plan.
     *
     * @param string $text
     * @return string
     */
    protected static function excerpt( $text )
    {
        $text = trim( (string)preg_replace( '/\s+/u', ' ', (string)$text ) );
        if ( function_exists( 'mb_substr' ) )
            return mb_strlen( $text, 'UTF-8' ) > 60 ? mb_substr( $text, 0, 57, 'UTF-8' ) . '...' : $text;
        return strlen( $text ) > 60 ? substr( $text, 0, 57 ) . '...' : $text;
    }

    /**
     * A list of tag names from an array or a space/comma separated string, lower case, letters and digits only.
     *
     * @param mixed $value
     * @return string[]
     */
    public static function tagList( $value )
    {
        if ( !is_array( $value ) )
            $value = preg_split( '/[\s,;]+/', (string)$value );
        $out = array();
        foreach ( $value as $tag )
        {
            $tag = strtolower( trim( (string)$tag ) );
            if ( $tag !== '' && preg_match( '/^[a-z][a-z0-9-]*$/', $tag ) && !in_array( $tag, $out, true ) )
                $out[] = $tag;
        }
        return $out;
    }

    /**
     * @param mixed $value
     * @return bool
     */
    public static function bool( $value )
    {
        if ( is_bool( $value ) )
            return $value;
        return in_array( strtolower( trim( (string)$value ) ), array( '1', 'true', 'enabled', 'yes', 'on' ), true );
    }

    /**
     * Class names safe for an attribute: letters, digits, dash and underscore.
     *
     * @param string $classes
     * @return string
     */
    public static function cleanClassList( $classes )
    {
        $out = array();
        foreach ( preg_split( '/\s+/', trim( $classes ) ) as $class )
        {
            if ( $class !== '' && preg_match( '/^[A-Za-z_][A-Za-z0-9_-]*$/', $class ) )
                $out[] = $class;
        }
        return implode( ' ', $out );
    }

    /**
     * A block name safe for a class modifier: lower case letters, digits, dash and underscore.
     *
     * @param string $name
     * @return string
     */
    public static function cleanName( $name )
    {
        return trim( (string)preg_replace( '/[^a-z0-9_-]+/', '-', strtolower( trim( $name ) ) ), '-' );
    }
}
