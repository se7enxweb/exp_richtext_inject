<?php
/**
 * exp_richtext_inject module: a preview of where the blocks of a preset land in an object's rich text.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_richtext_inject
 */
$Module = array( 'name' => 'exp_richtext_inject', 'variable_params' => false );

$ViewList = array();
// /exp_richtext_inject/preview/<NodeID>/(preset)/<name>/(attribute)/<identifier>
$ViewList['preview'] = array(
    'script' => 'preview.php',
    'functions' => array( 'preview' ),
    'params' => array( 'NodeID' ),
    'unordered_params' => array(),
    'default_navigation_part' => 'ezcontentnavigationpart',
);

$FunctionList = array();
$FunctionList['preview'] = array();
