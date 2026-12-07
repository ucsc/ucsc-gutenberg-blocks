<?php
/**
 * Spec tests for unauthenticated resource exhaustion on the class schedule API.
 *
 * An anonymous GET of /wp-json/ucsc/v1/courses/{term}?subject={value} (and the
 * dept, course-detail, and terms siblings) must not be able to pin a PHP
 * worker on a slow PeopleSoft call, or add one options-table transient per
 * invented query. These tests fail while that behavior is present and pass
 * once it is fixed.
 *
 * Run from the plugin directory:
 *   php tests/php/CourseScheduleApiDosTest.php
 *
 * The dispatcher below follows WordPress 6.5.5 (the wordpress:6.5.5 image
 * pinned by ucsc/wp-dev.ucsc): route match, permission_callback,
 * validate_callback, then schema maxLength/pattern/sanitize_callback, then
 * the endpoint. get_param() checks GET before URL, which is the value
 * get_courses() and get_course_details() actually send upstream.
 *
 * Bounds this file requires, per $_SERVER['REMOTE_ADDR']:
 *   - subject and dept are short alphanumeric codes: [A-Za-z0-9]{1,8}
 *     after the endpoint's own sanitization. Longer values and anything
 *     else never reach PeopleSoft and never create a transient.
 *   - term is at most 4 decimal digits (the codes this plugin uses: 2258,
 *     2260, 2262, 2268), including a term passed in the query string.
 *   - course id is at most 8 decimal digits (class numbers here are 5,
 *     such as 50222), including a course id passed in the query string.
 *   - at most 8 distinct PeopleSoft class-list calls, 8 class-detail calls,
 *     and the single terms call per client. A different client is not
 *     blocked by someone else's budget.
 *   - a transport error, a non-2xx response, or a 200 that is not JSON is
 *     remembered so the same query does not call PeopleSoft again.
 *   - every PeopleSoft wp_remote_get blocks (WordPress default) and waits
 *     at most 10 seconds (the bound already used for the class-dept feed).
 *
 * Not covered here, because they do not take an anonymous query string:
 *   - CourseCatalog::getCachedCourses() uses saved block attributes.
 *   - ClassSchedule::theHTML() only forwards class_schedule_term when it
 *     equals a code the terms payload already returned.
 */

// ── WordPress stand-ins (default site: no external object cache) ────────────

$transients         = array();
$option_rows        = array();
$remote_calls       = array();
$remote_get_response = null;
$registered_routes  = array();

function __return_true() {
	return true;
}

function add_action() {}

function register_rest_route( $namespace, $route, $args ) {
	global $registered_routes;
	$registered_routes[] = array(
		'pattern' => '/' . trim( (string) $namespace, '/' ) . '/' . trim( (string) $route, '/' ),
		'args'    => $args,
	);
}

/**
 * sanitize_text_field() with no sanitize_text_field filter registered.
 * Mirrors _sanitize_text_fields( $str, false ) for scalar strings.
 */
function sanitize_text_field( $value ) {
	if ( is_object( $value ) || is_array( $value ) ) {
		return '';
	}

	$filtered = (string) $value;
	if ( str_contains( $filtered, '<' ) ) {
		$filtered = strip_tags( $filtered );
	}
	$filtered = preg_replace( '/[\r\n\t ]+/', ' ', $filtered );
	$filtered = trim( $filtered );

	$found = false;
	while ( preg_match( '/%[a-f0-9]{2}/i', $filtered, $match ) ) {
		$filtered = str_replace( $match[0], '', $filtered );
		$found    = true;
	}
	if ( $found ) {
		$filtered = trim( preg_replace( '/ +/', ' ', $filtered ) );
	}

	return $filtered;
}

function get_transient( $key ) {
	global $transients;
	return array_key_exists( $key, $transients ) ? $transients[ $key ] : false;
}

/**
 * Default set_transient() when external object cache is off and WordPress
 * is not installing: an expiring transient inserts two options rows.
 */
function set_transient( $key, $value, $expiration = 0 ) {
	global $transients, $option_rows;
	$transients[ $key ] = $value;
	$expiration         = (int) $expiration;
	if ( $expiration ) {
		$option_rows[ '_transient_timeout_' . $key ] = time() + $expiration;
	}
	$option_rows[ '_transient_' . $key ] = $value;
	return true;
}

function wp_remote_get( $url, $args = array() ) {
	global $remote_calls, $remote_get_response;
	$remote_calls[] = array(
		'url'      => (string) $url,
		'timeout'  => array_key_exists( 'timeout', $args ) ? $args['timeout'] : 5,
		'blocking' => array_key_exists( 'blocking', $args ) ? $args['blocking'] : true,
	);
	return $remote_get_response;
}

function wp_remote_retrieve_body( $response ) {
	return is_array( $response ) && isset( $response['body'] ) ? $response['body'] : '';
}

function wp_remote_retrieve_response_code( $response ) {
	return is_array( $response ) && isset( $response['code'] ) ? $response['code'] : 0;
}

function rest_ensure_response( $data ) {
	return $data;
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code;
		public $message;
		public $data;
		public function __construct( $code = '', $message = '', $data = array() ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}
		public function get_error_code() {
			return $this->code;
		}
		public function get_error_message() {
			return $this->message;
		}
		public function get_error_data() {
			return $this->data;
		}
	}
}

function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

/**
 * Enough of WP_REST_Request for get_param(): GET, then URL, then defaults.
 */
class WP_REST_Request {
	public $params = array(
		'GET'      => array(),
		'URL'      => array(),
		'defaults' => array(),
	);
	public $attributes = array();

	public function set_attributes( $attributes ) {
		$this->attributes = $attributes;
	}

	public function get_attributes() {
		return $this->attributes;
	}

	public function get_param( $key ) {
		foreach ( array( 'GET', 'URL', 'defaults' ) as $source ) {
			if ( isset( $this->params[ $source ][ $key ] ) ) {
				return $this->params[ $source ][ $key ];
			}
		}
		return null;
	}

	public function set_param_in( $source, $key, $value ) {
		$this->params[ $source ][ $key ] = $value;
	}

	public function param_source( $key ) {
		foreach ( array( 'GET', 'URL', 'defaults' ) as $source ) {
			if ( isset( $this->params[ $source ][ $key ] ) ) {
				return $source;
			}
		}
		return null;
	}
}

require_once __DIR__ . '/../../src/API/Course_Schedule_API.php';
require_once __DIR__ . '/helpers/harness.php';

// ── Dispatch ────────────────────────────────────────────────────────────────

const MAX_DISTINCT_UPSTREAM = 8;
const MAX_PEOPLESOFT_TIMEOUT = 10;
const PEOPLESOFT_HOST = 'https://my.ucsc.edu/PSIGW/RESTListeningConnector/PSFT_CSPRD';

function reset_schedule_state() {
	global $transients, $option_rows, $remote_calls, $remote_get_response;
	$transients          = array();
	$option_rows         = array();
	$remote_calls        = array();
	$remote_get_response = null;
}

function ok_schedule_response( $body ) {
	return array(
		'code' => 200,
		'body' => $body,
	);
}

function http_schedule_response( $code ) {
	return array(
		'code' => $code,
		'body' => '',
	);
}

/**
 * Match a public GET the way WP_REST_Server::dispatch() does, then call the
 * route callback only if permission and argument checks accept it.
 *
 * @return array{result:mixed,rejected:bool}
 */
function dispatch_public_get( $path, $query_string, $remote_addr ) {
	global $registered_routes;

	$_SERVER['REMOTE_ADDR'] = $remote_addr;
	unset( $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CLIENT_IP'] );

	$path = untrailingslashit_path( $path );
	$get  = array();
	parse_str( (string) $query_string, $get );

	$handler    = null;
	$url_params = array();
	foreach ( $registered_routes as $route ) {
		if ( preg_match( '@^' . $route['pattern'] . '$@i', $path, $matches ) ) {
			$handler = $route['args'];
			foreach ( $matches as $key => $value ) {
				if ( ! is_int( $key ) ) {
					$url_params[ $key ] = $value;
				}
			}
			break;
		}
	}

	if ( null === $handler ) {
		return array(
			'result'   => new WP_Error( 'rest_no_route', 'No route', array( 'status' => 404 ) ),
			'rejected' => true,
		);
	}

	$request = new WP_REST_Request();
	foreach ( $get as $key => $value ) {
		$request->set_param_in( 'GET', $key, $value );
	}
	foreach ( $url_params as $key => $value ) {
		$request->set_param_in( 'URL', $key, $value );
	}
	$request->set_attributes( $handler );

	$permission = call_user_func( $handler['permission_callback'], $request );
	if ( is_wp_error( $permission ) || false === $permission || null === $permission ) {
		return array(
			'result'   => $permission,
			'rejected' => true,
		);
	}

	$args = isset( $handler['args'] ) && is_array( $handler['args'] ) ? $handler['args'] : array();
	foreach ( $args as $key => $arg ) {
		if ( ! is_array( $arg ) ) {
			continue;
		}
		$param = $request->get_param( $key );
		if ( null === $param ) {
			continue;
		}

		if ( ! empty( $arg['validate_callback'] ) ) {
			$valid = call_user_func( $arg['validate_callback'], $param, $request, $key );
			if ( false === $valid || is_wp_error( $valid ) ) {
				return array(
					'result'   => is_wp_error( $valid ) ? $valid : new WP_Error( 'rest_invalid_param', $key, array( 'status' => 400 ) ),
					'rejected' => true,
				);
			}
		}

		$schema_error = schema_rejects_string( $param, $arg );
		if ( is_wp_error( $schema_error ) ) {
			return array(
				'result'   => $schema_error,
				'rejected' => true,
			);
		}

		if ( ! empty( $arg['sanitize_callback'] ) ) {
			$sanitized = call_user_func( $arg['sanitize_callback'], $param, $request, $key );
			if ( is_wp_error( $sanitized ) ) {
				return array(
					'result'   => $sanitized,
					'rejected' => true,
				);
			}
			$source = $request->param_source( $key );
			if ( null !== $source ) {
				$request->set_param_in( $source, $key, $sanitized );
			}
		} elseif ( isset( $arg['type'] ) && 'string' === $arg['type'] ) {
			$source = $request->param_source( $key );
			if ( null !== $source ) {
				$request->set_param_in( $source, $key, (string) $param );
			}
		}
	}

	return array(
		'result'   => call_user_func( $handler['callback'], $request ),
		'rejected' => false,
	);
}

function untrailingslashit_path( $path ) {
	$path = (string) $path;
	return strlen( $path ) > 1 ? rtrim( $path, '/' ) : $path;
}

/**
 * The string limits WP applies in rest_validate_string_value_from_schema
 * when the route args define them. Absent limits do not reject.
 *
 * @return true|WP_Error
 */
function schema_rejects_string( $param, $arg ) {
	$limited = isset( $arg['minLength'] ) || isset( $arg['maxLength'] ) || isset( $arg['pattern'] );
	if ( ! $limited ) {
		return true;
	}
	if ( ! is_string( $param ) ) {
		return new WP_Error( 'rest_invalid_type', 'string', array( 'status' => 400 ) );
	}
	if ( isset( $arg['minLength'] ) && strlen( $param ) < (int) $arg['minLength'] ) {
		return new WP_Error( 'rest_too_short', 'minLength', array( 'status' => 400 ) );
	}
	if ( isset( $arg['maxLength'] ) && strlen( $param ) > (int) $arg['maxLength'] ) {
		return new WP_Error( 'rest_too_long', 'maxLength', array( 'status' => 400 ) );
	}
	if ( isset( $arg['pattern'] ) && 1 !== preg_match( '#' . str_replace( '#', '\\#', $arg['pattern'] ) . '#u', $param ) ) {
		return new WP_Error( 'rest_invalid_pattern', 'pattern', array( 'status' => 400 ) );
	}
	return true;
}

function calls_during( $callback ) {
	global $remote_calls;
	$before = count( $remote_calls );
	$result = $callback();
	return array(
		'result' => $result,
		'calls'  => array_slice( $remote_calls, $before ),
	);
}

function calls_touching( $calls, $fragment ) {
	return array_values(
		array_filter(
			$calls,
			function ( $call ) use ( $fragment ) {
				return false !== strpos( $call['url'], $fragment );
			}
		)
	);
}

function payload_rows( $marker ) {
	global $option_rows;
	$count = 0;
	foreach ( $option_rows as $name => $value ) {
		if ( 0 === strpos( $name, '_transient_timeout_' ) ) {
			continue;
		}
		if ( is_array( $value ) && array_key_exists( $marker, $value ) ) {
			$count++;
		}
	}
	return $count;
}

function every_call_is_short_and_blocking( $calls ) {
	foreach ( $calls as $call ) {
		if ( true !== $call['blocking'] || ! is_numeric( $call['timeout'] ) || (float) $call['timeout'] > MAX_PEOPLESOFT_TIMEOUT ) {
			return false;
		}
	}
	return true;
}

function blocking_seconds( $calls ) {
	$total = 0.0;
	foreach ( $calls as $call ) {
		if ( true === $call['blocking'] ) {
			$total += (float) $call['timeout'];
		}
	}
	return $total;
}

$next_client = 1;
function fresh_client() {
	global $next_client;
	$octet = $next_client++;
	return '203.0.113.' . (string) $octet;
}

// ── Register the real routes once ───────────────────────────────────────────

reset_schedule_state();
$api = new Course_Schedule_API();
$api->register_routes();

$remote_get_response = ok_schedule_response( json_encode( array( 'classes' => array( array( 'id' => 1 ) ) ) ) );

// ── A normal anonymous read still works ─────────────────────────────────────

echo "Allowed anonymous reads:\n";

$client = fresh_client();
$first  = calls_during(
	function () use ( $client ) {
		return dispatch_public_get( '/ucsc/v1/courses/2262', 'subject=HIS', $client );
	}
);
check(
	'anonymous HIS query is served from PeopleSoft',
	empty( $first['result']['rejected'] )
		&& is_array( $first['result']['result'] )
		&& isset( $first['result']['result']['classes'] )
		&& 1 === count( calls_touching( $first['calls'], 'SCX_CLASS_LIST.v1/2262' ) )
		&& false !== strpos( $first['calls'][0]['url'], 'subject=HIS' )
		&& 0 === strpos( $first['calls'][0]['url'], PEOPLESOFT_HOST )
);
$second = calls_during(
	function () use ( $client ) {
		return dispatch_public_get( '/ucsc/v1/courses/2262', 'subject=HIS', $client );
	}
);
check(
	'a repeated HIS query is served from the transient',
	empty( $second['calls'] ) && is_array( $second['result']['result'] )
);

reset_schedule_state();
$remote_get_response = ok_schedule_response( json_encode( array( 'classes' => array( array( 'id' => 1 ) ) ) ) );
$client = fresh_client();
$split  = calls_during(
	function () use ( $client ) {
		dispatch_public_get( '/ucsc/v1/courses/2262', 'subject=HIS', $client );
		dispatch_public_get( '/ucsc/v1/courses/2262', 'subject=CMPS', $client );
		dispatch_public_get( '/ucsc/v1/courses/2262', 'dept=CMPS', $client );
	}
);
$split_urls = array_column( calls_touching( $split['calls'], 'SCX_CLASS_LIST.v1' ), 'url' );
check(
	'distinct short subject and dept codes are not collapsed into one fetch',
	3 === count( $split_urls ) && count( array_unique( $split_urls ) ) === 3
);

$client  = fresh_client();
$detail  = calls_during(
	function () use ( $client ) {
		return dispatch_public_get( '/ucsc/v1/course/2262/50222', '', $client );
	}
);
check(
	'anonymous 5-digit class number is served from PeopleSoft',
	1 === count( calls_touching( $detail['calls'], 'SCX_CLASS_DETAIL.v1/2262/50222' ) )
);

$client = fresh_client();
$remote_get_response = ok_schedule_response( json_encode( array( 'terms' => array( array( 'code' => '2262', 'default' => 'Y' ) ) ) ) );
$terms  = calls_during(
	function () use ( $client ) {
		return dispatch_public_get( '/ucsc/v1/terms', '', $client );
	}
);
check(
	'anonymous terms query is served from PeopleSoft once',
	1 === count( calls_touching( $terms['calls'], 'SCX_CLASS_TERMS.v1' ) )
);
$terms_again = calls_during(
	function () use ( $client ) {
		return dispatch_public_get( '/ucsc/v1/terms', '', $client );
	}
);
check(
	'a repeated terms query is served from the transient',
	empty( $terms_again['calls'] )
);

// ── Timeout on every PeopleSoft call this class makes ───────────────────────

echo "\nPeopleSoft timeout:\n";

reset_schedule_state();
$remote_get_response = ok_schedule_response( json_encode( array( 'classes' => array() ) ) );
$client = fresh_client();
$timed  = calls_during(
	function () use ( $client ) {
		dispatch_public_get( '/ucsc/v1/courses/2262', 'subject=HIS', $client );
		dispatch_public_get( '/ucsc/v1/courses/2262', 'dept=HIS', $client );
		dispatch_public_get( '/ucsc/v1/course/2262/50222', '', $client );
		$GLOBALS['remote_get_response'] = ok_schedule_response( json_encode( array( 'terms' => array() ) ) );
		dispatch_public_get( '/ucsc/v1/terms', '', $client );
	}
);
check(
	'every PeopleSoft call blocks the worker for at most 10 seconds (saw '
		. blocking_seconds( $timed['calls'] ) . 's across ' . count( $timed['calls'] ) . ' calls)',
	count( $timed['calls'] ) >= 4 && every_call_is_short_and_blocking( $timed['calls'] )
);

// ── Failures must not be retried immediately ────────────────────────────────

echo "\nUpstream errors are not retried:\n";

/**
 * @param callable $dispatch
 */
function same_query_is_not_refetched( $label, $response, $dispatch ) {
	global $remote_get_response;
	reset_schedule_state();
	$remote_get_response = $response;
	$client              = fresh_client();
	$seen                = calls_during(
		function () use ( $dispatch, $client ) {
			$dispatch( $client );
			$dispatch( $client );
		}
	);
	$peoplesoft = array();
	foreach ( $seen['calls'] as $call ) {
		if ( false !== strpos( $call['url'], PEOPLESOFT_HOST ) ) {
			$peoplesoft[] = $call;
		}
	}
	check(
		$label . ' (saw ' . count( $peoplesoft ) . ' PeopleSoft calls)',
		1 === count( $peoplesoft )
	);
}

$courses = function ( $query ) {
	return function ( $client ) use ( $query ) {
		dispatch_public_get( '/ucsc/v1/courses/2262', $query, $client );
	};
};
$detail_query = function ( $client ) {
	dispatch_public_get( '/ucsc/v1/course/2262/50222', '', $client );
};
$terms_query = function ( $client ) {
	dispatch_public_get( '/ucsc/v1/terms', '', $client );
};

same_query_is_not_refetched(
	'courses subject transport error is not fetched twice',
	new WP_Error( 'http_request_failed', 'timeout' ),
	$courses( 'subject=HIS' )
);
same_query_is_not_refetched(
	'courses subject HTTP 503 is not fetched twice',
	http_schedule_response( 503 ),
	$courses( 'subject=HIS' )
);
same_query_is_not_refetched(
	'courses subject non-JSON 200 is not fetched twice',
	ok_schedule_response( 'not-json' ),
	$courses( 'subject=HIS' )
);
same_query_is_not_refetched(
	'courses dept transport error is not fetched twice',
	new WP_Error( 'http_request_failed', 'timeout' ),
	$courses( 'dept=CMPS' )
);
same_query_is_not_refetched(
	'course detail transport error is not fetched twice',
	new WP_Error( 'http_request_failed', 'timeout' ),
	$detail_query
);
same_query_is_not_refetched(
	'course detail HTTP 404 is not fetched twice',
	http_schedule_response( 404 ),
	$detail_query
);
same_query_is_not_refetched(
	'course detail non-JSON 200 is not fetched twice',
	ok_schedule_response( 'not-json' ),
	$detail_query
);
same_query_is_not_refetched(
	'terms transport error is not fetched twice',
	new WP_Error( 'http_request_failed', 'timeout' ),
	$terms_query
);
same_query_is_not_refetched(
	'terms HTTP 502 is not fetched twice',
	http_schedule_response( 502 ),
	$terms_query
);
same_query_is_not_refetched(
	'terms non-JSON 200 is not fetched twice',
	ok_schedule_response( 'not-json' ),
	$terms_query
);

// ── Invented query strings never reach PeopleSoft ───────────────────────────

echo "\nUnbounded query strings:\n";

reset_schedule_state();
$remote_get_response = ok_schedule_response( json_encode( array( 'classes' => array() ) ) );

function rejected_without_side_effects( $label, $path, $query ) {
	global $option_rows;
	$before = count( $option_rows );
	$client = fresh_client();
	$seen   = calls_during(
		function () use ( $path, $query, $client ) {
			return dispatch_public_get( $path, $query, $client );
		}
	);
	$after = count( $option_rows );
	check(
		$label . ' (saw ' . count( $seen['calls'] ) . ' calls, ' . ( $after - $before ) . ' new option rows)',
		0 === count( $seen['calls'] ) && $after === $before
	);
}

rejected_without_side_effects(
	'64-character subject is not forwarded',
	'/ucsc/v1/courses/2262',
	'subject=' . str_repeat( 'Z', 64 )
);
rejected_without_side_effects(
	'subject longer than 8 characters is not forwarded',
	'/ucsc/v1/courses/2262',
	'subject=ABCDEFGHI'
);
rejected_without_side_effects(
	'subject with spaces is not forwarded',
	'/ucsc/v1/courses/2262',
	'subject=NOT%20A%20CODE'
);
rejected_without_side_effects(
	'subject with punctuation is not forwarded',
	'/ucsc/v1/courses/2262',
	'subject=HIS-101'
);
rejected_without_side_effects(
	'64-character dept is not forwarded',
	'/ucsc/v1/courses/2262',
	'dept=' . str_repeat( 'Q', 64 )
);
rejected_without_side_effects(
	'dept longer than 8 characters is not forwarded',
	'/ucsc/v1/courses/2262',
	'dept=ABCDEFGHI'
);
rejected_without_side_effects(
	'dept with punctuation is not forwarded',
	'/ucsc/v1/courses/2262',
	'dept=CMPS%2FDROP'
);
rejected_without_side_effects(
	'a legal subject does not forward an illegal dept',
	'/ucsc/v1/courses/2262',
	'subject=HIS&dept=BAD%20CODE'
);
rejected_without_side_effects(
	'5-digit term in the path is not forwarded',
	'/ucsc/v1/courses/22621',
	'subject=HIS'
);
rejected_without_side_effects(
	'40-digit term in the path is not forwarded',
	'/ucsc/v1/courses/' . str_repeat( '9', 40 ),
	'subject=HIS'
);
rejected_without_side_effects(
	'query-string term overrides the path and a 20-digit term is not forwarded',
	'/ucsc/v1/courses/2262',
	'term=12345678901234567890&subject=HIS'
);
rejected_without_side_effects(
	'numeric term in scientific notation is not forwarded',
	'/ucsc/v1/courses/2262',
	'term=1e20&subject=HIS'
);
rejected_without_side_effects(
	'decimal term is not forwarded',
	'/ucsc/v1/courses/2262',
	'term=22.62&subject=HIS'
);
rejected_without_side_effects(
	'9-digit class number is not forwarded',
	'/ucsc/v1/course/2262/123456789',
	''
);
rejected_without_side_effects(
	'query-string class number overrides the path and 16 digits are not forwarded',
	'/ucsc/v1/course/2262/50222',
	'course=1234567890123456'
);
rejected_without_side_effects(
	'query-string term on course detail is not forwarded when it is 12 digits',
	'/ucsc/v1/course/2262/50222',
	'term=123456789012'
);

// ── Distinct well-formed queries are capped per client ──────────────────────

echo "\nPer-client cap:\n";

reset_schedule_state();
$remote_get_response = ok_schedule_response( json_encode( array( 'classes' => array( 'ok' => true ) ) ) );
$attacker            = fresh_client();
$burst               = calls_during(
	function () use ( $attacker ) {
		for ( $i = 0; $i < 40; $i++ ) {
			dispatch_public_get( '/ucsc/v1/courses/2262', 'subject=S' . sprintf( '%02d', $i ), $attacker );
		}
	}
);
$list_calls = calls_touching( $burst['calls'], 'SCX_CLASS_LIST.v1' );
check(
	'40 distinct short subjects from one client cause at most 8 class-list fetches (saw ' . count( $list_calls ) . ')',
	count( $list_calls ) <= MAX_DISTINCT_UPSTREAM
);
check(
	'those fetches add at most 8 class-list payloads to the options table (saw ' . payload_rows( 'classes' ) . ')',
	payload_rows( 'classes' ) <= MAX_DISTINCT_UPSTREAM
);
check(
	'the class-list burst blocks at most 80 worker-seconds (saw ' . blocking_seconds( $list_calls ) . ')',
	blocking_seconds( $list_calls ) <= MAX_DISTINCT_UPSTREAM * MAX_PEOPLESOFT_TIMEOUT
		&& every_call_is_short_and_blocking( $list_calls )
);

$dept_attacker = fresh_client();
$dept_burst    = calls_during(
	function () use ( $dept_attacker ) {
		for ( $i = 0; $i < 40; $i++ ) {
			dispatch_public_get( '/ucsc/v1/courses/2262', 'dept=D' . sprintf( '%02d', $i ), $dept_attacker );
		}
	}
);
$dept_calls = calls_touching( $dept_burst['calls'], 'SCX_CLASS_LIST.v1' );
check(
	'40 distinct short dept codes from one client cause at most 8 class-list fetches (saw ' . count( $dept_calls ) . ')',
	count( $dept_calls ) <= MAX_DISTINCT_UPSTREAM
);

$remote_get_response = ok_schedule_response( json_encode( array( 'title' => 'Algorithms' ) ) );
$detail_attacker     = fresh_client();
$detail_before       = payload_rows( 'title' );
$detail_burst        = calls_during(
	function () use ( $detail_attacker ) {
		for ( $i = 0; $i < 40; $i++ ) {
			dispatch_public_get( '/ucsc/v1/course/2262/' . (string) ( 50000 + $i ), '', $detail_attacker );
		}
	}
);
$detail_calls = calls_touching( $detail_burst['calls'], 'SCX_CLASS_DETAIL.v1' );
check(
	'40 distinct class numbers from one client cause at most 8 detail fetches (saw ' . count( $detail_calls ) . ')',
	count( $detail_calls ) <= MAX_DISTINCT_UPSTREAM
);
check(
	'those detail fetches add at most 8 payloads to the options table (saw ' . ( payload_rows( 'title' ) - $detail_before ) . ')',
	( payload_rows( 'title' ) - $detail_before ) <= MAX_DISTINCT_UPSTREAM
);

$remote_get_response = ok_schedule_response( json_encode( array( 'classes' => array( 'id' => 1 ) ) ) );
$other               = fresh_client();
$other_seen          = calls_during(
	function () use ( $other ) {
		return dispatch_public_get( '/ucsc/v1/courses/2262', 'subject=HIS', $other );
	}
);
check(
	'a different client can still fetch a short subject after another client used the cap',
	1 === count( calls_touching( $other_seen['calls'], 'subject=HIS' ) )
);

finish_tests();
