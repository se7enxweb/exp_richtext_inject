<?php
/**
 * exp_richtext_inject tests that need no kernel and no database: the injector on tricky rich text (nested lists,
 * embeds, custom tags, empty paragraphs, entities, invalid UTF-8, unbalanced markup) and the operator's option
 * resolution from INI presets. Run: php tests/run.php (exit 1 on a failure).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_richtext_inject
 */
error_reporting( E_ALL );
ini_set( 'display_errors', '1' );

// Minimal stand-ins for the kernel classes the code under test reads
class eZINI
{
    public static $data = array();
    public static function instance( $file = 'site.ini' ) { return new self(); }
    public function hasVariable( $g, $n ) { return isset( self::$data[$g] ) && array_key_exists( $n, self::$data[$g] ); }
    public function variable( $g, $n ) { return self::$data[$g][$n]; }
    public function hasGroup( $g ) { return isset( self::$data[$g] ); }
    public function group( $g ) { return self::$data[$g]; }
}
class eZDebug
{
    public static $log = array();
    public static function writeNotice( $m, $l = '' ) { self::$log[] = $m; }
    public static function writeWarning( $m, $l = '' ) { self::$log[] = $m; }
    public static function writeError( $m, $l = '' ) { self::$log[] = $m; }
}

$root = dirname( __DIR__ );
require $root . '/classes/exprichtextinjector.php';
require $root . '/classes/exprichtextinjectsettings.php';

$fail = 0;
$n = 0;
function check( $name, $ok, $detail = '' )
{
    global $fail, $n;
    $n++;
    if ( !$ok )
    {
        $fail++;
        echo "FAIL: $name" . ( $detail !== '' ? "\n      $detail" : '' ) . "\n";
    }
}

/** Runs the injector and returns its plan. */
function run( $html, array $options )
{
    $injector = new expRichTextInjector( $options );
    $injector->inject( $html );
    return $injector->lastPlan();
}

/** The text of an HTML string as the browser would show it, for comparing before and after. */
function visibleText( $html )
{
    $doc = new DOMDocument();
    libxml_use_internal_errors( true );
    $doc->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>' );
    libxml_clear_errors();
    return trim( preg_replace( '/\s+/u', ' ', $doc->textContent ) );
}

/** Whether $html parses back into the same element structure (tag names and attributes in order). */
function shape( $html )
{
    $doc = new DOMDocument();
    libxml_use_internal_errors( true );
    $doc->loadHTML( '<?xml encoding="utf-8"?><div id="r">' . $html . '</div>' );
    libxml_clear_errors();
    $out = array();
    $walk = function ( $node ) use ( &$walk, &$out )
    {
        foreach ( $node->childNodes as $c )
        {
            if ( $c instanceof DOMElement )
            {
                $attrs = array();
                foreach ( $c->attributes as $a )
                    $attrs[] = $a->name . '=' . $a->value;
                $out[] = $c->nodeName . '[' . implode( ',', $attrs ) . ']';
                $walk( $c );
                $out[] = '/' . $c->nodeName;
            }
        }
    };
    $walk( $doc->getElementsByTagName( 'div' )->item( 0 ) );
    return implode( ' ', $out );
}

$box = '<div class="box">BOX</div>';

// --- 1. a plain article: after the 3rd paragraph
$text = '<p>One</p><p>Two</p><p>Three</p><p>Four</p><p>Five</p>';
$plan = run( $text, array( 'after' => 3, 'html' => $box, 'wrap' => '' ) );
check( 'plain: inline', $plan['mode'] === 'inline', $plan['reason'] );
check( 'plain: after three', $plan['output'] === '<p>One</p><p>Two</p><p>Three</p>' . $box . '<p>Four</p><p>Five</p>', $plan['output'] );
check( 'plain: five paragraphs', $plan['paragraphs'] === 5 );

// --- 2. wrapper element, class, name, data attributes
$plan = run( $text, array( 'after' => 1, 'html' => 'X', 'name' => 'News Letter!' ) );
check( 'wrap: aside with modifier', strpos( $plan['output'], '<aside class="exp-inject exp-inject--news-letter" data-exp-inject="news-letter" data-exp-inject-index="1">X</aside>' ) !== false, $plan['output'] );
$plan = run( $text, array( 'after' => 1, 'html' => 'X', 'wrap' => 'script' ) );
check( 'wrap: unknown tag means no wrapper', strpos( $plan['output'], '<p>One</p>X<p>Two</p>' ) === 0, $plan['output'] );
$plan = run( $text, array( 'after' => 1, 'html' => 'X', 'class' => 'a "onmouseover=x b' ) );
check( 'wrap: unsafe classes dropped', strpos( $plan['output'], 'class="a b' ) !== false && strpos( $plan['output'], 'onmouseover' ) === false, $plan['output'] );

// --- 3. short body falls back to appending, untouched
$short = '<p>Only &amp; one &eacute;</p><p>Two</p>';
$plan = run( $short, array( 'after' => 3, 'min_paragraphs' => 5, 'html' => $box, 'wrap' => '' ) );
check( 'short: append', $plan['mode'] === 'append' );
check( 'short: text byte for byte', $plan['output'] === $short . $box, $plan['output'] );
$plan = run( $short, array( 'after' => 3, 'html' => $box, 'wrap' => '', 'fallback' => 'none' ) );
check( 'short: none leaves it alone', $plan['mode'] === 'none' && $plan['output'] === $short );
$plan = run( $short, array( 'after' => 3, 'html' => $box, 'wrap' => '', 'fallback' => 'prepend' ) );
check( 'short: prepend', $plan['output'] === $box . $short );
$plan = run( $short, array( 'after' => 3, 'html' => $box, 'wrap' => '', 'fallback' => 'bogus' ) );
check( 'short: unknown fallback is append', $plan['mode'] === 'append' );

// --- 4. nested lists: never inside, never directly before
$text = '<p>Intro one</p><p>Intro two, the following:</p><ul><li>a<ul><li>a1</li><li><p>a2 para</p></li></ul></li><li>b</li></ul>'
      . '<p>After list</p><ol><li><p>step</p></li></ol><p>Closing</p>';
$plan = run( $text, array( 'after' => 2, 'html' => $box, 'wrap' => '' ) );
check( 'lists: two-level list is one block', $plan['paragraphs'] === 4, 'got ' . $plan['paragraphs'] );
check( 'lists: moved past the paragraph before the list', $plan['positions'] === array( 4 ), json_encode( $plan['positions'] ) );
check( 'lists: block after closing paragraph', substr( $plan['output'], -strlen( '<p>Closing</p>' . $box ) ) === '<p>Closing</p>' . $box, $plan['output'] );
check( 'lists: nested paragraph untouched', strpos( $plan['output'], '<li><p>a2 para</p></li>' ) !== false );
$plan = run( $text, array( 'after' => 2, 'html' => $box, 'wrap' => '', 'not_before' => array() ) );
check( 'lists: not_before empty allows it', $plan['positions'] === array( 2 ) );

// --- 5. embeds: paragraphs that only wrap an embed are not counted
$text = '<p>First</p><p><div class="object-center"><div class="content-view-embed"><img src="/a.jpg" alt="A &quot;quoted&quot; alt"></div></div></p>'
      . '<p>Second</p><div class="object-right"><img src="/b.jpg" alt=""></div><p>Third</p><p>Fourth</p>';
$plan = run( $text, array( 'after' => 2, 'html' => $box, 'wrap' => '' ) );
check( 'embeds: four counted paragraphs', $plan['paragraphs'] === 4, 'got ' . $plan['paragraphs'] );
check( 'embeds: after the second real paragraph', strpos( $plan['output'], '<p>Second</p>' . $box ) !== false, $plan['output'] );
check( 'embeds: attributes kept', strpos( $plan['output'], 'alt=\'A "quoted" alt\'' ) !== false || strpos( $plan['output'], 'alt="A &quot;quoted&quot; alt"' ) !== false, $plan['output'] );
check( 'embeds: same text', visibleText( $plan['output'] ) === visibleText( $text . 'BOX' ) || visibleText( str_replace( $box, '', $plan['output'] ) ) === visibleText( $text ) );

// --- 6. custom tags and headings are not anchors; tables are skipped
$text = '<h2>Title</h2><p>One</p><div class="factbox"><p>Inside custom tag</p><p>Second inside</p></div><p>Two</p>'
      . '<custom-quote data-x="1">Quote</custom-quote><table class="list"><tr><td><p>cell</p></td></tr></table><p>Three</p>';
$plan = run( $text, array( 'after' => 3, 'html' => $box, 'wrap' => '' ) );
check( 'custom: three paragraphs', $plan['paragraphs'] === 3, 'got ' . $plan['paragraphs'] );
check( 'custom: unknown element kept with attribute', strpos( $plan['output'], '<custom-quote data-x="1">Quote</custom-quote>' ) !== false, $plan['output'] );
check( 'custom: placed at end after third', substr( $plan['output'], -strlen( $box ) ) === $box );
$plan = run( $text, array( 'after' => 1, 'html' => $box, 'wrap' => '', 'anchors' => 'p h2' ) );
check( 'custom: headings as anchors when configured', strpos( $plan['output'], '<h2>Title</h2>' . $box ) === 0, $plan['output'] );

// --- 7. empty paragraphs are not counted
$text = "<p></p><p>&nbsp;</p><p> \n </p><p>\xE2\x80\x8B</p><p>Real one</p><p><br></p><p>Real two</p>";
$plan = run( $text, array( 'after' => 1, 'html' => $box, 'wrap' => '' ) );
check( 'empty: two counted', $plan['paragraphs'] === 2, 'got ' . $plan['paragraphs'] );
check( 'empty: after the first real one', strpos( $plan['output'], '<p>Real one</p>' . $box ) !== false, $plan['output'] );
$plan = run( '<p>ab</p><p>abcdef</p><p>abcdefgh</p>', array( 'after' => 1, 'html' => $box, 'wrap' => '', 'min_text' => 5 ) );
check( 'empty: min_text', $plan['paragraphs'] === 2 && strpos( $plan['output'], '<p>abcdef</p>' . $box ) !== false, $plan['output'] );

// --- 8. entities, non-ASCII, numeric references
$text = '<p>Caf&eacute; &amp; cr&egrave;me &lt;b&gt; &#8211; &#x2014; &#150; &copy;</p><p>Z&uuml;rich &quot;q&quot; '
      . "\xC3\xA9t\xC3\xA9 \xE4\xB8\xAD\xE6\x96\x87</p><p>Third &nbsp;space</p>";
$plan = run( $text, array( 'after' => 1, 'html' => $box, 'wrap' => '' ) );
check( 'entities: inline', $plan['mode'] === 'inline' );
$expected = visibleText( expRichTextInjector::repairCharacterReferences( $text ) );
check( 'entities: same visible text as a browser shows', visibleText( str_replace( $box, '', $plan['output'] ) ) === $expected,
       visibleText( str_replace( $box, '', $plan['output'] ) ) . ' <> ' . $expected );
check( 'entities: &#150; read as the en dash a browser shows', substr_count( visibleText( $plan['output'] ), "\xE2\x80\x93" ) === 2 );
check( 'entities: references repaired', expRichTextInjector::repairCharacterReferences( '&#147;q&#148; &#0; &#xD800; &#8211; &#65;' )
       === '&#8220;q&#8221; &#65533; &#65533; &#8211; &#65;' );
check( 'entities: markup-like text stays text', strpos( $plan['output'], '&lt;b&gt;' ) !== false, $plan['output'] );
check( 'entities: no new element', shape( str_replace( $box, '', $plan['output'] ) ) === shape( $text ) );
check( 'entities: UTF-8 kept', strpos( $plan['output'], "\xE4\xB8\xAD\xE6\x96\x87" ) !== false, $plan['output'] );

// --- 9. not UTF-8 (Latin-1 bytes): text is never parsed, block appended
$latin = "<p>Caf\xE9 one</p><p>two</p><p>three</p><p>four</p>";
$plan = run( $latin, array( 'after' => 2, 'html' => $box, 'wrap' => '' ) );
check( 'latin1: append fallback', $plan['mode'] === 'append' && $plan['output'] === $latin . $box, $plan['reason'] );

// --- 10. unbalanced markup (text the parser would drop must never be lost)
$plan = run( '<p>One</p></body></html><p>Two</p>', array( 'after' => 1, 'html' => $box, 'wrap' => '' ) );
check( 'unbalanced: text after </html> kept', strpos( $plan['output'], '<p>Two</p>' ) !== false && $plan['mode'] === 'append', $plan['output'] );
// a stray closing tag: no spill, fallback
$broken = '<p>One</p></div><p>Two</p><p>Three</p>';
$plan = run( $broken, array( 'after' => 1, 'html' => $box, 'wrap' => '' ) );
check( 'unbalanced: fallback, untouched', $plan['mode'] === 'append' && $plan['output'] === $broken . $box, $plan['mode'] . ' ' . $plan['reason'] );
$plan = run( '<p>One</p></body></html><p>Two</p>', array( 'after' => 1, 'html' => $box, 'wrap' => '' ) );
check( 'unbalanced: closing body tolerated or fallback', strpos( $plan['output'], $box ) !== false );

// --- 11. attributes with odd values survive
$text = '<p class="a" data-json=\'{"k":"<v>"}\' title="x &amp; y">One <a href="/x?a=1&amp;b=2" target="_blank">link</a></p><p>Two</p>';
$plan = run( $text, array( 'after' => 1, 'html' => $box, 'wrap' => '' ) );
check( 'attributes: same shape', shape( str_replace( $box, '', $plan['output'] ) ) === shape( $text ), shape( $plan['output'] ) );
check( 'attributes: href kept', strpos( $plan['output'], 'href="/x?a=1&amp;b=2"' ) !== false, $plan['output'] );

// --- 12. the inserted markup is never parsed or changed
$ad = '<div id="ad"></div><script>document.write("</div><p>not real</p>");</script><!-- c -->';
$plan = run( '<p>One</p><p>Two</p>', array( 'after' => 1, 'html' => $ad, 'wrap' => '' ) );
check( 'raw block: byte for byte', $plan['output'] === '<p>One</p>' . $ad . '<p>Two</p>', $plan['output'] );
check( 'raw block: script did not count as paragraph', $plan['paragraphs'] === 2 );

// --- 13. repeat_every, max, list of blocks
$text = str_repeat( '<p>x</p>', 12 );
$plan = run( $text, array( 'after' => 2, 'repeat_every' => 3, 'max' => 3, 'html' => array( 'A', 'B' ), 'wrap' => '' ) );
check( 'repeat: positions', $plan['positions'] === array( 2, 5, 8 ), json_encode( $plan['positions'] ) );
check( 'repeat: cycles blocks', substr_count( $plan['output'], 'A' ) === 2 && substr_count( $plan['output'], 'B' ) === 1, $plan['output'] );
$plan = run( $text, array( 'after' => 4, 'repeat_every' => 4, 'max' => 10, 'html' => 'A', 'wrap' => '' ) );
check( 'repeat: stops at the end', $plan['positions'] === array( 4, 8, 12 ), json_encode( $plan['positions'] ) );

// --- 14. middle and negative positions
$text = str_repeat( '<p>x</p>', 7 );
$plan = run( $text, array( 'after' => 'middle', 'html' => 'M', 'wrap' => '' ) );
check( 'middle: 4 of 7', $plan['positions'] === array( 4 ), json_encode( $plan['positions'] ) );
$plan = run( $text, array( 'after' => -1, 'html' => 'M', 'wrap' => '' ) );
check( 'negative: before the last', $plan['positions'] === array( 6 ) && substr( $plan['output'], -9 ) === 'M<p>x</p>', $plan['output'] );
$plan = run( $text, array( 'after' => -9, 'html' => 'M', 'wrap' => '' ) );
check( 'negative: too far is fallback', $plan['mode'] === 'append' );
$plan = run( $text, array( 'after' => 0, 'html' => 'M', 'wrap' => '' ) );
check( 'zero: fallback', $plan['mode'] === 'append' );

// --- 15. a lone wrapper around everything is stepped into
$text = '<div class="ezxmltext-field"><p>One</p><p>Two</p><p>Three</p></div>';
$plan = run( $text, array( 'after' => 2, 'html' => $box, 'wrap' => '' ) );
check( 'descend: inside wrapper', $plan['output'] === '<div class="ezxmltext-field"><p>One</p><p>Two</p>' . $box . '<p>Three</p></div>', $plan['output'] );
$plan = run( $text, array( 'after' => 2, 'html' => $box, 'wrap' => '', 'descend' => 'disabled' ) );
check( 'descend: off means no anchors', $plan['mode'] === 'append' );

// --- 16. nothing to insert, empty text
$plan = run( '<p>a</p>', array( 'html' => '  ' ) );
check( 'empty block: untouched', $plan['mode'] === 'none' && $plan['output'] === '<p>a</p>' );
$plan = run( '', array( 'html' => 'X', 'wrap' => '' ) );
check( 'empty text: block only', $plan['output'] === 'X' );
$plan = run( '', array( 'html' => array( '', '' ) ) );
check( 'empty list: untouched', $plan['mode'] === 'none' );

// --- 17. whitespace and comments between blocks (ezxmltext output has newlines)
$text = "<p>One</p>\n\n<!-- note -->\n<p>Two</p>\n<p>Three</p>\n";
$plan = run( $text, array( 'after' => 1, 'html' => $box, 'wrap' => '' ) );
check( 'whitespace: placed right after the paragraph', strpos( $plan['output'], '<p>One</p>' . $box . "\n\n<!-- note -->" ) === 0, json_encode( $plan['output'] ) );

// --- 18. renderer callable, rendered lazily only when placed
$calls = array();
$renderer = function ( $i ) use ( &$calls ) { $calls[] = $i; return "R$i"; };
$plan = run( str_repeat( '<p>x</p>', 6 ), array( 'after' => 2, 'repeat_every' => 2, 'max' => 2, 'renderer' => $renderer, 'wrap' => '' ) );
check( 'renderer: called per block', $calls === array( 1, 2 ) && strpos( $plan['output'], 'R1' ) !== false && strpos( $plan['output'], 'R2' ) !== false, json_encode( $calls ) );

// --- 19. the placeholder token never collides with the text
$text = '<p><!--exp-inject-aaaa-1--></p><p>Two</p>';
$plan = run( $text, array( 'after' => 1, 'html' => $box, 'wrap' => '' ) );
check( 'token: comment in text kept', strpos( $plan['output'], '<!--exp-inject-aaaa-1-->' ) !== false && substr_count( $plan['output'], $box ) === 1 );

// --- 20. HTML5 elements in the text
$text = '<p>One</p><figure><img src="/i.jpg" alt=""><figcaption>Cap</figcaption></figure><section><p>In section</p></section><p>Two</p>';
$plan = run( $text, array( 'after' => 1, 'html' => $box, 'wrap' => '', 'not_before' => array() ) );
check( 'html5: figure kept', strpos( $plan['output'], '<figure><img src="/i.jpg" alt=""><figcaption>Cap</figcaption></figure>' ) !== false, $plan['output'] );
check( 'html5: two anchors', $plan['paragraphs'] === 2 );

// --- 21. countParagraphs
$injector = new expRichTextInjector( array( 'html' => 'x' ) );
check( 'count: paragraphs', $injector->countParagraphs( '<p>a</p><p></p><ul><li>b</li></ul><p>c</p>' ) === 2 );

// --- 22. settings: defaults < preset < hash, INI list and switch values
eZINI::$data = array(
    'InjectSettings' => array( 'Enabled' => 'true', 'After' => '3', 'RepeatEvery' => '0', 'MaxInsertions' => '3',
                               'MinParagraphs' => '0', 'Fallback' => 'append', 'Anchors' => array( 'p' ),
                               'NotBefore' => array( 'ul', 'ol', 'dl', 'table' ), 'MinTextLength' => '1',
                               'Descend' => 'enabled', 'Wrapper' => 'aside', 'WrapperClass' => 'exp-inject' ),
    'Preset_newsletter' => array( 'After' => '4', 'MinParagraphs' => '6', 'Template' => 'design:exp_richtext_inject/box/newsletter.tpl',
                                  'Fallback' => 'none', 'NotBefore' => array( '' ) ),
    'Preset_off' => array( 'Enabled' => 'false', 'Html' => 'x' ),
);
$o = expRichTextInjectSettings::resolve( 'newsletter', array( 'after' => 5 ) );
check( 'settings: hash wins', $o['after'] === 5 );
check( 'settings: preset wins over defaults', $o['min_paragraphs'] === 6 && $o['fallback'] === 'none' );
check( 'settings: name from preset', $o['name'] === 'newsletter' );
check( 'settings: template from preset', $o['template'] === 'design:exp_richtext_inject/box/newsletter.tpl' );
check( 'settings: empty INI list clears', $o['not_before'] === array(), json_encode( $o['not_before'] ) );
$o = expRichTextInjectSettings::resolve( array( 'preset' => 'newsletter', 'min_paragraphs' => 2 ), array() );
check( 'settings: preset inside hash', $o['min_paragraphs'] === 2 && $o['after'] === 4 );
$o = expRichTextInjectSettings::resolve( 'off', array() );
check( 'settings: disabled preset', $o['enabled'] === false );
$o = expRichTextInjectSettings::resolve( 'missing', array() );
check( 'settings: unknown preset reported', $o['enabled'] === false && $o['error'] !== '' );
$o = expRichTextInjectSettings::resolve( array( 'html' => 'H', 'anchors' => 'p,h3' ), array() );
check( 'settings: no preset is fine', $o['enabled'] === true && $o['anchors'] === array( 'p', 'h3' ) && $o['name'] === '' );
check( 'settings: template must be design:', expRichTextInjectSettings::isSafeTemplate( 'design:exp_richtext_inject/box/x.tpl' )
       && !expRichTextInjectSettings::isSafeTemplate( 'file:/etc/passwd' )
       && !expRichTextInjectSettings::isSafeTemplate( 'design:../../x.tpl' )
       && !expRichTextInjectSettings::isSafeTemplate( 'design:x.php' ) );

echo ( $fail ? "FAIL" : "PASS" ) . ": $n checks, $fail failed (PHP " . PHP_VERSION . ")\n";
exit( $fail ? 1 : 0 );
