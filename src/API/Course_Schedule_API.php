<?php declare(strict_types=1);

/**
 * Course Schedule API
 *
 * Provides WordPress REST API endpoints for PeopleSoft course schedule data.
 *
 * @package ucsc-gutenberg-blocks
 */
class Course_Schedule_API {

	/**
	 * PeopleSoft REST API base URL
	 */
	private const PS_BASE_URL = 'https://my.ucsc.edu/PSIGW/RESTListeningConnector/PSFT_CSPRD';

	/**
	 * WordPress REST API namespace
	 */
	private const WP_NAMESPACE = 'ucsc/v1';

	/**
	 * Cache duration in seconds (15 minutes)
	 */
	private const CACHE_DURATION = 900;

	/**
	 * How long a failed PeopleSoft lookup is remembered, in seconds
	 */
	private const ERROR_CACHE_DURATION = 60;

	/**
	 * Suffix of the transient that remembers a failed lookup
	 */
	private const ERROR_CACHE_SUFFIX = '_error';

	/**
	 * PeopleSoft request timeout in seconds. Each lookup holds a PHP worker
	 * for up to this long, so keep it well under the 30s edge proxy timeout.
	 */
	private const PS_TIMEOUT = 10;

	/**
	 * Uncached PeopleSoft lookups one client may trigger per route per window
	 */
	private const MAX_UPSTREAM_PER_CLIENT = 8;

	/**
	 * Rate-limit window in seconds
	 */
	private const RATE_WINDOW = 300;

	/**
	 * Object cache group for rate-limit counters
	 */
	private const RATE_CACHE_GROUP = 'ucsc_ps_rate';

	/**
	 * Term codes are short numbers such as 2262.
	 */
	private const TERM_PATTERN = '[0-9]{1,4}';

	/**
	 * Class numbers are short numbers such as 50222.
	 */
	private const COURSE_PATTERN = '[0-9]{1,8}';

	/**
	 * Subject and department codes are short alphanumeric codes such as CSE.
	 */
	private const CODE_PATTERN = '[A-Za-z0-9]{1,8}';

	/**
	 * Initialize the API endpoints
	 */
	public function init(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register REST API routes
	 */
	public function register_routes(): void {
		// Terms endpoint
		register_rest_route(
			self::WP_NAMESPACE,
			'/terms',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_terms' ],
				'permission_callback' => '__return_true', // Public endpoint
			]
		);

		// Courses list endpoint
		register_rest_route(
			self::WP_NAMESPACE,
			'/courses/(?P<term>' . self::TERM_PATTERN . ')',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_courses' ],
				'permission_callback' => '__return_true',
				'args'                => [
					'term'    => [
						'required'          => true,
						'validate_callback' => function ( $param ) {
							return self::is_valid_term( $param );
						},
					],
					'subject' => [
						'required'          => false,
						'type'              => 'string',
						'validate_callback' => function ( $param ) {
							return self::is_valid_code_param( $param );
						},
					],
					'dept'    => [
						'required'          => false,
						'type'              => 'string',
						'validate_callback' => function ( $param ) {
							return self::is_valid_code_param( $param );
						},
					],
				],
			]
		);

		// Course details endpoint
		register_rest_route(
			self::WP_NAMESPACE,
			'/course/(?P<term>' . self::TERM_PATTERN . ')/(?P<course>' . self::COURSE_PATTERN . ')',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_course_details' ],
				'permission_callback' => '__return_true',
				'args'                => [
					'term'   => [
						'required'          => true,
						'validate_callback' => function ( $param ) {
							return self::is_valid_term( $param );
						},
					],
					'course' => [
						'required'          => true,
						'validate_callback' => function ( $param ) {
							return self::is_valid_course( $param );
						},
					],
				],
			]
		);
	}

	/**
	 * Get available terms
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_terms( WP_REST_Request $request ) {
		return $this->fetch_cached(
			'ucsc_ps_terms',
			self::PS_BASE_URL . '/SCX_CLASS_TERMS.v1',
			'terms',
			null
		);
	}

	/**
	 * Get courses for a term
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_courses( WP_REST_Request $request ) {
		$term = $request->get_param( 'term' );
		if ( ! self::is_valid_term( $term ) ) {
			return self::invalid_param_error( 'term' );
		}
		$term = (string) $term;

		// Build query string
		$query_params = [];
		foreach ( [ 'subject', 'dept' ] as $name ) {
			$value = $request->get_param( $name );
			if ( null === $value || '' === $value ) {
				continue;
			}
			$code = self::normalize_code( $value );
			if ( null === $code ) {
				return self::invalid_param_error( $name );
			}
			$query_params[ $name ] = $code;
		}
		$query_string = http_build_query( $query_params );

		$url = self::PS_BASE_URL . '/SCX_CLASS_LIST.v1/' . $term;
		if ( $query_string ) {
			$url .= '?' . $query_string;
		}

		return $this->fetch_cached(
			'ucsc_ps_courses_' . md5( $term . $query_string ),
			$url,
			'courses',
			'list'
		);
	}

	/**
	 * Get course details
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_course_details( WP_REST_Request $request ) {
		$term   = $request->get_param( 'term' );
		$course = $request->get_param( 'course' );

		if ( ! self::is_valid_term( $term ) ) {
			return self::invalid_param_error( 'term' );
		}
		if ( ! self::is_valid_course( $course ) ) {
			return self::invalid_param_error( 'course' );
		}
		$term   = (string) $term;
		$course = (string) $course;

		return $this->fetch_cached(
			'ucsc_ps_course_' . $term . '_' . $course,
			self::PS_BASE_URL . '/SCX_CLASS_DETAIL.v1/' . $term . '/' . $course,
			'course details',
			'detail'
		);
	}

	/**
	 * Serve a PeopleSoft lookup from cache, or fetch and cache it.
	 *
	 * Successful payloads are cached for CACHE_DURATION and failures for
	 * ERROR_CACHE_DURATION, so neither can be re-fetched on demand. A cache
	 * miss on a rate-limited bucket spends one of the client's lookups first.
	 *
	 * @param string      $cache_key   Transient key for the payload.
	 * @param string      $url         PeopleSoft URL.
	 * @param string      $label       Human-readable label for error messages.
	 * @param string|null $rate_bucket Rate-limit bucket, or null for none.
	 * @return WP_REST_Response|WP_Error
	 */
	private function fetch_cached( string $cache_key, string $url, string $label, ?string $rate_bucket ) {
		$cached = get_transient( $cache_key );
		if ( false !== $cached ) {
			return rest_ensure_response( $cached );
		}

		$error_key = $cache_key . self::ERROR_CACHE_SUFFIX;
		$failure   = get_transient( $error_key );
		if ( is_array( $failure ) ) {
			return new WP_Error(
				(string) ( $failure['code'] ?? 'api_error' ),
				(string) ( $failure['message'] ?? 'PeopleSoft API is temporarily unavailable' ),
				[ 'status' => (int) ( $failure['status'] ?? 502 ) ]
			);
		}

		if ( null !== $rate_bucket && ! $this->claim_upstream_slot( $rate_bucket ) ) {
			return new WP_Error(
				'rate_limited',
				'Too many uncached course lookups. Please try again later.',
				[ 'status' => 429 ]
			);
		}

		$response = wp_remote_get( $url, [
			'timeout' => self::PS_TIMEOUT,
		] );

		$data = $this->decode_remote_response( $response, $label );
		if ( is_wp_error( $data ) ) {
			$error_data = $data->get_error_data();
			set_transient(
				$error_key,
				[
					'code'    => $data->get_error_code(),
					'message' => $data->get_error_message(),
					'status'  => is_array( $error_data ) && isset( $error_data['status'] ) ? (int) $error_data['status'] : 502,
				],
				self::ERROR_CACHE_DURATION
			);
			return $data;
		}

		set_transient( $cache_key, $data, self::CACHE_DURATION );

		return rest_ensure_response( $data );
	}

	/**
	 * Validate a wp_remote_get response and decode its JSON body.
	 *
	 * @param array|WP_Error $response Response from wp_remote_get.
	 * @param string         $label    Human-readable label for error messages.
	 * @return array|WP_Error Decoded payload, or WP_Error on failure.
	 */
	private function decode_remote_response( $response, string $label ) {
		$error = $this->validate_remote_response( $response, $label );
		if ( is_wp_error( $error ) ) {
			return $error;
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $data ) ) {
			return new WP_Error(
				'json_error',
				'Invalid JSON response from PeopleSoft API',
				[ 'status' => 500 ]
			);
		}

		return $data;
	}

	/**
	 * Validate a wp_remote_get response — checks for WP_Error and non-2xx HTTP status.
	 *
	 * @param array|WP_Error $response Response from wp_remote_get.
	 * @param string         $label    Human-readable label for error messages.
	 * @return WP_Error|null WP_Error on failure, null on success.
	 */
	private function validate_remote_response( $response, string $label ) {
		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'api_error',
				'Failed to fetch ' . $label . ' from PeopleSoft API',
				[ 'status' => 500 ]
			);
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		if ( $status_code < 200 || $status_code >= 300 ) {
			return new WP_Error(
				'api_error',
				'PeopleSoft API returned HTTP ' . $status_code . ' for ' . $label,
				[ 'status' => $status_code >= 400 ? $status_code : 502 ]
			);
		}

		return null;
	}

	/**
	 * Spend one of the current client's uncached lookups for this window.
	 *
	 * @param string $bucket Rate-limit bucket.
	 * @return bool True when the client is still within its budget.
	 */
	private function claim_upstream_slot( string $bucket ): bool {
		$window = (int) floor( time() / self::RATE_WINDOW );
		$key    = 'ucsc_ps_rl_' . $bucket . '_' . md5( self::client_id() ) . '_' . $window;

		return $this->increment_rate_counter( $key ) <= self::MAX_UPSTREAM_PER_CLIENT;
	}

	/**
	 * Atomically increment a rate-limit counter and return its new value.
	 *
	 * Parallel requests must not all read the same count, so this uses an
	 * atomic increment: the persistent object cache when one is configured,
	 * otherwise a single INSERT ... ON DUPLICATE KEY UPDATE on the options
	 * table. The counter is stored as an expiring transient so WordPress's
	 * expired-transient cleanup removes it.
	 *
	 * @param string $key Counter key.
	 * @return int Counter value after the increment.
	 */
	private function increment_rate_counter( string $key ): int {
		if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) {
			wp_cache_add( $key, 0, self::RATE_CACHE_GROUP, self::RATE_WINDOW );
			$count = wp_cache_incr( $key, 1, self::RATE_CACHE_GROUP );
			if ( false !== $count ) {
				return (int) $count;
			}
		}

		global $wpdb;
		if ( $wpdb instanceof wpdb ) {
			$wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
					'_transient_timeout_' . $key,
					(string) ( time() + self::RATE_WINDOW )
				)
			);
			$updated = $wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no') ON DUPLICATE KEY UPDATE option_value = LAST_INSERT_ID(option_value + 1)",
					'_transient_' . $key
				)
			);
			if ( 1 === $updated ) {
				return 1;
			}
			if ( false !== $updated ) {
				return (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' );
			}
		}

		$count = (int) get_transient( $key ) + 1;
		set_transient( $key, $count, self::RATE_WINDOW );

		return $count;
	}

	/**
	 * Identify the requesting client for rate limiting.
	 *
	 * IPv6 clients are grouped by /64, the smallest block an end user is
	 * normally assigned, so rotating addresses within it does not reset the
	 * budget.
	 *
	 * @return string
	 */
	private static function client_id(): string {
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
		if ( false === filter_var( $address, FILTER_VALIDATE_IP ) ) {
			return 'unknown';
		}

		$packed = inet_pton( $address );
		if ( false === $packed ) {
			return 'unknown';
		}

		if ( 16 === strlen( $packed ) ) {
			$v4_mapped_prefix = str_repeat( "\0", 10 ) . "\xff\xff";
			$packed           = 0 === strncmp( $packed, $v4_mapped_prefix, 12 )
				? substr( $packed, 12 )
				: substr( $packed, 0, 8 );
		}

		return bin2hex( $packed );
	}

	/**
	 * @param mixed $value Term parameter.
	 */
	private static function is_valid_term( $value ): bool {
		return self::matches( $value, self::TERM_PATTERN );
	}

	/**
	 * @param mixed $value Course (class number) parameter.
	 */
	private static function is_valid_course( $value ): bool {
		return self::matches( $value, self::COURSE_PATTERN );
	}

	/**
	 * Route validation for an optional subject or dept parameter.
	 *
	 * @param mixed $value Parameter value.
	 */
	private static function is_valid_code_param( $value ): bool {
		return '' === $value || null !== self::normalize_code( $value );
	}

	/**
	 * Sanitize and uppercase a subject or dept code.
	 *
	 * @param mixed $value Parameter value.
	 * @return string|null The normalized code, or null when it is not a short alphanumeric code.
	 */
	private static function normalize_code( $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}

		$code = strtoupper( (string) sanitize_text_field( $value ) );

		return self::matches( $code, self::CODE_PATTERN ) ? $code : null;
	}

	/**
	 * @param mixed  $value   Value to test.
	 * @param string $pattern Regex body without delimiters or anchors.
	 */
	private static function matches( $value, string $pattern ): bool {
		if ( is_int( $value ) ) {
			$value = (string) $value;
		}

		return is_string( $value ) && 1 === preg_match( '/\A' . $pattern . '\z/', $value );
	}

	/**
	 * @param string $name Parameter name.
	 */
	private static function invalid_param_error( string $name ): WP_Error {
		return new WP_Error(
			'rest_invalid_param',
			'Invalid parameter: ' . $name,
			[ 'status' => 400 ]
		);
	}
}
