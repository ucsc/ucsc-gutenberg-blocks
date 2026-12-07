<?php
/**
 * Course catalog fields from the PeopleSoft feed must be plain text.
 *
 * CourseCatalog::theHTML() is the ucscblocks/coursecatalog render callback.
 * It prints subject, catalog number, title, level, units, and description
 * from the parsed feed. simplexml_load_string decodes XML entities and
 * CDATA, and the same body is stored in a transient for eight hours.
 * These tests fail while any of those fields is concatenated into the
 * table unescaped, including on a later view that reads the transient
 * and does not call the feed again.
 *
 * Run from the plugin directory:
 *   php tests/php/CourseCatalogXssTest.php
 *
 * The same file is part of the PHP suite:
 *   bash tests/php/run-php-tests.sh
 */

define( 'HOUR_IN_SECONDS', 3600 );

$actions            = array();
$registered_blocks  = array();
$transients         = array();
$remote_requests    = array();
$remote_response    = array(
	'response' => array(
		'code'    => 200,
		'message' => 'OK',
	),
	'body'     => '',
);

function add_action( $hook, $callback ) {
	global $actions;
	$actions[ $hook ] = $callback;
}

function register_block_type( $name, $args ) {
	global $registered_blocks;
	$registered_blocks[ $name ] = $args;
}

function wp_enqueue_script() {}
function wp_register_script() {}
function wp_enqueue_style() {}
function wp_register_style() {}
function plugins_url( $path ) {
	return 'https://example.ucsc.edu/wp-content/plugins/ucsc-gutenberg-blocks/' . $path;
}
function plugin_dir_path( $file ) {
	return dirname( $file ) . '/';
}

function get_transient( $key ) {
	global $transients;
	if ( ! isset( $transients[ $key ] ) ) {
		return false;
	}
	return $transients[ $key ]['value'];
}

function set_transient( $key, $value, $expiration ) {
	global $transients;
	$transients[ $key ] = array(
		'value'      => $value,
		'expiration' => $expiration,
	);
	return true;
}

function wp_remote_post( $url, $args ) {
	global $remote_requests, $remote_response;
	$remote_requests[] = array(
		'url'  => $url,
		'args' => $args,
	);
	return $remote_response;
}

function wp_remote_retrieve_response_code( $response ) {
	if ( is_wp_error( $response ) || ! isset( $response['response'] ) || ! is_array( $response['response'] ) ) {
		return '';
	}
	return $response['response']['code'];
}

function wp_remote_retrieve_body( $response ) {
	if ( is_wp_error( $response ) || ! isset( $response['body'] ) ) {
		return '';
	}
	return $response['body'];
}

function get_block_wrapper_attributes( $attributes = array() ) {
	$id = isset( $attributes['id'] ) ? $attributes['id'] : '';
	return 'id="' . $id . '"';
}

require __DIR__ . '/helpers/harness.php';
require __DIR__ . '/../../classes/CourseCatalog.php';

/**
 * XML text node. simplexml_load_string turns these entities back into characters.
 */
function catalog_xml_text( $text ) {
	return htmlspecialchars( $text, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
}

/**
 * What esc_html() emits for ASCII text (WordPress 7.1.5 formatting.php esc_html
 * delegates to htmlspecialchars with ENT_QUOTES).
 */
function catalog_expected_html( $text ) {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

function catalog_course_xml( $fields, $mode = 'entities' ) {
	$xml = '<course>';
	foreach ( $fields as $name => $value ) {
		if ( 'cdata' === $mode ) {
			$xml .= '<' . $name . '><![CDATA[' . str_replace( ']]>', ']]]]><![CDATA[>', $value ) . ']]></' . $name . '>';
		} elseif ( 'numeric' === $mode ) {
			$xml .= '<' . $name . '>' . $value . '</' . $name . '>';
		} else {
			$xml .= '<' . $name . '>' . catalog_xml_text( $value ) . '</' . $name . '>';
		}
	}
	$xml .= '</course>';
	return $xml;
}

function catalog_feed( $courses_xml ) {
	return '<?xml version="1.0"?><catalog>' . $courses_xml . '</catalog>';
}

function catalog_live_elements( $html ) {
	$dom  = new DOMDocument();
	$prev = libxml_use_internal_errors( true );
	$dom->loadHTML( '<!DOCTYPE html><meta charset="UTF-8">' . $html );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );

	$found = array();
	foreach ( array( 'script', 'img', 'svg', 'iframe' ) as $tag ) {
		if ( $dom->getElementsByTagName( $tag )->length > 0 ) {
			$found[] = $tag;
		}
	}
	return $found;
}

function catalog_render( $catalog, $attributes ) {
	global $registered_blocks;
	$callback = $registered_blocks['ucscblocks/coursecatalog']['render_callback'];
	return call_user_func( $callback, $attributes );
}

$entity_fields = array(
	'subject'      => 'subj</td><script>catalogxss-subject</script>',
	'catalog_nbr'  => '1</span><script>catalogxss-number</script>',
	'title'        => "it's </td><script>catalogxss-title</script>",
	'level'        => 'level</td><script>catalogxss-level</script>',
	'units'        => '5</td><script>catalogxss-units</script>',
	'description'  => 'desc</p><script>catalogxss-description</script><img src=x onerror=catalogxss-description>',
);

$cdata_fields = array(
	'subject'     => 'LIT',
	'catalog_nbr' => '2',
	'title'       => 'cdata</td><script>catalogxss-cdata-title</script>',
	'level'       => 'Lower Division',
	'units'       => '5',
	'description' => 'cdata</p><script>catalogxss-cdata-description</script>',
);

$numeric_fields = array(
	'subject'     => 'LIT',
	'catalog_nbr' => '3',
	'title'       => '&#60;script&#62;catalogxss-numeric&#60;/script&#62;',
	'level'       => 'Upper Division',
	'units'       => '5',
	'description' => 'Numeric title',
);

$img_fields = array(
	'subject'     => 'LIT',
	'catalog_nbr' => '4',
	'title'       => '"><img src=x onerror=catalogxss-img>',
	'level'       => 'Graduate',
	'units'       => '5',
	'description' => 'Image title',
);

$feed = catalog_feed(
	catalog_course_xml( $entity_fields, 'entities' )
	. catalog_course_xml( $cdata_fields, 'cdata' )
	. catalog_course_xml( $numeric_fields, 'numeric' )
	. catalog_course_xml( $img_fields, 'entities' )
);

$plain_values = array(
	'entity subject'           => $entity_fields['subject'],
	'entity catalog number'    => $entity_fields['catalog_nbr'],
	'entity title'             => $entity_fields['title'],
	'entity level'             => $entity_fields['level'],
	'entity units'             => $entity_fields['units'],
	'entity description'       => $entity_fields['description'],
	'cdata title'              => $cdata_fields['title'],
	'cdata description'        => $cdata_fields['description'],
	'numeric character title'  => '<script>catalogxss-numeric</script>',
	'image handler title'      => $img_fields['title'],
);

$dept_attributes = array(
	'subjectOrDept' => 'dept',
	'department'    => 'lit',
	'subject'       => '',
);

$remote_response['body'] = $feed;
$catalog                 = new CourseCatalog();
$catalog->renderFrontend();

echo "fresh PeopleSoft feed rendered by the course catalog block:\n";

$html = catalog_render( $catalog, $dept_attributes );

check( 'department block issues one feed request', 1 === count( $remote_requests ) );
check(
	'feed body is cached for eight hours',
	isset( $transients['course-catalog-prod-lit-dept'] )
	&& 28800 === $transients['course-catalog-prod-lit-dept']['expiration']
	&& $feed === $transients['course-catalog-prod-lit-dept']['value']
);

foreach ( $plain_values as $label => $plain ) {
	$escaped = catalog_expected_html( $plain );
	$present = false !== strpos( $html, $escaped );
	$raw     = false !== strpos( $html, $plain );
	if ( ! $present || $raw ) {
		echo "    $label escaped present: " . ( $present ? 'yes' : 'no' ) . ', raw payload present: ' . ( $raw ? 'yes' : 'no' ) . "\n";
	}
	check( $label . ' is escaped as plain text', $present && ! $raw );
}

$live = catalog_live_elements( $html );
if ( $live ) {
	echo '    parser created elements: ' . implode( ', ', $live ) . "\n";
}
check( 'catalog markup contains no script, img, svg, or iframe elements from course fields', array() === $live );

echo "cached feed on a later view, with no new PeopleSoft request:\n";

$remote_response['body'] = catalog_feed(
	catalog_course_xml(
		array(
			'subject'     => 'SAFE',
			'catalog_nbr' => '9',
			'title'       => 'Benign replacement',
			'level'       => 'Lower Division',
			'units'       => '5',
			'description' => 'This body must not be fetched while the transient is warm.',
		)
	)
);

$cached_html = catalog_render( $catalog, $dept_attributes );
check( 'warm transient does not call the feed again', 1 === count( $remote_requests ) );
check( 'warm transient still renders the cached course', false === strpos( $cached_html, 'Benign replacement' ) && false !== strpos( $cached_html, 'catalogxss-title' ) );

foreach ( $plain_values as $label => $plain ) {
	$escaped = catalog_expected_html( $plain );
	$present = false !== strpos( $cached_html, $escaped );
	$raw     = false !== strpos( $cached_html, $plain );
	if ( ! $present || $raw ) {
		echo "    cached $label escaped present: " . ( $present ? 'yes' : 'no' ) . ', raw payload present: ' . ( $raw ? 'yes' : 'no' ) . "\n";
	}
	check( 'cached ' . $label . ' is escaped as plain text', $present && ! $raw );
}

$cached_live = catalog_live_elements( $cached_html );
if ( $cached_live ) {
	echo '    cached parser created elements: ' . implode( ', ', $cached_live ) . "\n";
}
check( 'cached catalog markup contains no script, img, svg, or iframe elements from course fields', array() === $cached_live );

echo "subject query uses the same render callback:\n";

$transients      = array();
$remote_requests = array();
$remote_response['body'] = $feed;
$subject_html            = catalog_render(
	$catalog,
	array(
		'subjectOrDept' => 'subject',
		'department'    => '',
		'subject'       => 'LIT',
	)
);
$subject_live = catalog_live_elements( $subject_html );
check( 'subject query escapes the course title', false !== strpos( $subject_html, catalog_expected_html( $entity_fields['title'] ) ) && false === strpos( $subject_html, $entity_fields['title'] ) );
check( 'subject query escapes the course description', false !== strpos( $subject_html, catalog_expected_html( $entity_fields['description'] ) ) && false === strpos( $subject_html, $entity_fields['description'] ) );
check( 'subject query markup contains no script, img, svg, or iframe elements from course fields', array() === $subject_live );

finish_tests();
