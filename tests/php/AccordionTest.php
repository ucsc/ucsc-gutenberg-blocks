<?php
/**
 * Dependency-free tests for the Accordion render callback.
 *
 * Run from the plugin directory:
 *   docker run --rm -v "$PWD:/plugin" -w /plugin php:8.1-cli \
 *     php tests/php/AccordionTest.php
 */

require_once __DIR__ . '/helpers/harness.php';
require_once __DIR__ . '/../../classes/Accordion.php';

$accordion = new Accordion();

echo "title escaping:\n";

$html = $accordion->theHTML( array( 'title' => '<img src=x onerror=alert(1)>', 'openOnPageLoad' => false ), '<p>Body</p>' );
check( 'title markup is escaped, not rendered', false === strpos( $html, '<img' ) );
check( 'escaped title text is rendered in the summary', false !== strpos( $html, '<summary>&lt;img src=x onerror=alert(1)&gt;</summary>' ) );
check( 'inner block content is rendered unchanged', false !== strpos( $html, '<p>Body</p>' ) );

echo "open on page load:\n";

$html = $accordion->theHTML( array( 'title' => 'FAQ', 'openOnPageLoad' => true ), '' );
check( 'openOnPageLoad renders a space-separated open attribute', false !== strpos( $html, '<details class="ucsc-block-accordion" open>' ) );

$html = $accordion->theHTML( array( 'title' => 'FAQ', 'openOnPageLoad' => false ), '' );
check( 'openOnPageLoad false renders a closed details element', false !== strpos( $html, '<details class="ucsc-block-accordion">' ) );

$warnings = array();
set_error_handler( function ( $errno, $errstr ) use ( &$warnings ) {
	$warnings[] = $errstr;
	return true;
} );
$html = $accordion->theHTML( array(), '' );
restore_error_handler();
check( 'a block saved without attributes raises no PHP warnings', array() === $warnings );
check( 'a block saved without attributes renders closed with an empty summary', false !== strpos( $html, '<details class="ucsc-block-accordion">' ) && false !== strpos( $html, '<summary></summary>' ) );

finish_tests();
