<?php
/**
 * The template operators of exp_richtext_inject: exp_inject, exp_inject_plan and exp_inject_count
 * (expRichTextInjectOperator).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_richtext_inject
 */

$eZTemplateOperatorArray = array();
// 'script' as well as the class: a long-running PHP worker started before the extension was activated has an
// autoload map without these classes, and still finds the operator
$eZTemplateOperatorArray[] = array( 'script' => 'extension/exp_richtext_inject/classes/exprichtextinjectoperator.php',
                                    'class' => 'expRichTextInjectOperator',
                                    'operator_names' => array( 'exp_inject', 'exp_inject_plan', 'exp_inject_count' ) );
