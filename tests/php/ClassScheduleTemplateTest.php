<?php
/**
 * Dependency-free tests for ClassScheduleTemplate.php.
 *
 * WPM-119: render the template directly against fixture data and assert both
 * the ARIA-table structure the front-end depends on and that every interpolated
 * value is escaped before it reaches the markup. The template is normally reached
 * only through ClassSchedule::theHTML(); this suite requires and renders the
 * template file itself so its 189 lines get real executing coverage rather than
 * being credited to a comment match in a Jest test.
 *
 * Run from the plugin directory:
 *   docker run --rm -v "$PWD:/plugin" -w /plugin php:8.1-cli \
 *     php tests/php/ClassScheduleTemplateTest.php
 */

// esc_url in production strips javascript: URIs; mirror that so the escaping
// assertions exercise the same guard the front-end relies on.
function esc_url( $value ) {
	$value = esc_attr( $value );
	return preg_match( '/^javascript:/i', $value ) ? '' : $value;
}

// The template calls checked() for the column toggles; the shared harness does
// not stub it, so define our version before requiring the harness.
function checked( $checked, $current = true ) {
	if ( (string) $checked === (string) $current ) {
		echo 'checked="checked"';
	}
}

require __DIR__ . '/helpers/harness.php';

/**
 * Render ClassScheduleTemplate.php with the given variables in scope.
 * These are the exact locals ClassSchedule::theHTML() exposes to the template.
 */
function render_class_schedule_template( array $courses, $current_term, array $terms_data, array $attributes = array(), $cs_instance = null ) {
	ob_start();
	include __DIR__ . '/../../templates/ClassScheduleTemplate.php';
	return ob_get_clean();
}

function course_fixture( $overrides = array() ) {
	return array_merge(
		array(
			'subject'       => 'CSE',
			'catalog_nbr'   => '101',
			'title'         => 'Algorithms',
			'class_nbr'     => '12345',
			'enrl_capacity' => 100,
			'enrl_total'    => 90,
			'enrl_status'   => 'Open',
			'meeting_days'  => 'MWF',
			'start_time'    => '10:40 AM',
			'end_time'      => '11:45 AM',
			'location'      => 'Engineering 2 192',
			'instructors'   => array(
				array(
					'name'   => 'Ada Lovelace',
					'cruzid' => 'alovelace',
				),
			),
		),
		$overrides
	);
}

function terms_fixture() {
	return array(
		'terms' => array(
			array(
				'code'        => '2260',
				'description' => 'Summer 2026',
				'default'     => 'N',
			),
			array(
				'code'        => '2262',
				'description' => 'Fall 2026',
				'default'     => 'Y',
			),
		),
	);
}

echo "ClassScheduleTemplate rendering tests (WPM-119):\n\n";

// ---------------------------------------------------------------------------
// Table structure the front-end depends on
// ---------------------------------------------------------------------------
echo "table structure:\n";
$html = render_class_schedule_template(
	array(
		course_fixture( array( 'catalog_nbr' => '101', 'title' => 'Algorithms', 'class_nbr' => '12345' ) ),
		course_fixture( array( 'catalog_nbr' => '20', 'title' => 'Beginning Programming', 'class_nbr' => '54321' ) ),
	),
	'2262',
	terms_fixture(),
	array( 'subjectOrDept' => 'dept', 'department' => 'CSE' )
);
check( 'renders the block wrapper', false !== strpos( $html, 'id="classSchedule"' ) );
check( 'renders the ARIA table mount node', false !== strpos( $html, 'id="classScheduleTable"' ) );
check( 'marks the table container with role="table"', false !== strpos( $html, 'class="el-table" id="classScheduleTable" role="table"' ) );
check( 'renders the header rowgroup', false !== strpos( $html, 'class="el-table__header" role="rowgroup"' ) );
check( 'renders the body rowgroup', false !== strpos( $html, 'class="el-table__body" role="rowgroup"' ) );
check( 'renders one course row per course', 2 === substr_count( $html, 'class="el-table__row course-row"' ) );
check( 'renders the Course ID column header', false !== strpos( $html, '>Course ID<' ) );
check( 'renders the Title column header', false !== strpos( $html, '>Title<' ) );
check( 'renders the filter modal dialog', false !== strpos( $html, 'id="filterModal"' ) );
check( 'renders the displayed-class count from the course array', false !== strpos( $html, 'Displaying <strong>2</strong> classes' ) );

echo "\nterm dropdown:\n";
check( 'renders an option for every term', 2 === substr_count( $html, '<option value=' ) );
check( 'renders the term description text', false !== strpos( $html, 'Fall 2026' ) );
check( 'marks the current term selected', 1 === preg_match( '/value="2262"\s+selected="selected"/', $html ) );

echo "\ndefault columns:\n";
check( 'emits the default seats+days columns attribute', false !== strpos( $html, 'data-default-columns="seats,days"' ) );
check( 'shows the Seats column by default', false !== strpos( $html, 'col-seats is-sortable"' ) );
check( 'hides the Time column by default', false !== strpos( $html, 'col-time is-sortable hidden' ) );
check( 'checks the seats toggle for a default column', false !== strpos( $html, 'data-column="seats" checked="checked"' ) );
check( 'leaves the time toggle unchecked for a hidden column', false === strpos( $html, 'data-column="time" checked="checked"' ) );

$html_cols = render_class_schedule_template(
	array( course_fixture() ),
	'2262',
	terms_fixture(),
	array( 'subjectOrDept' => 'dept', 'department' => 'CSE', 'defaultColumns' => array( 'class-num', 'time' ) )
);
check( 'honors editor-configured default columns', false !== strpos( $html_cols, 'data-default-columns="class-num,time"' ) );
check( 'shows an editor-enabled column', false !== strpos( $html_cols, 'col-time is-sortable"' ) );
check( 'hides a column not in the editor defaults', false !== strpos( $html_cols, 'col-seats is-sortable hidden' ) );

$html_bad_cols = render_class_schedule_template(
	array( course_fixture() ),
	'2262',
	terms_fixture(),
	array( 'subjectOrDept' => 'dept', 'department' => 'CSE', 'defaultColumns' => 'seats' )
);
check( 'falls back to seats+days when defaultColumns is not an array', false !== strpos( $html_bad_cols, 'data-default-columns="seats,days"' ) );

echo "\ncell content and status:\n";
check( 'renders the course id in the row', false !== strpos( $html, '<span>CSE-101</span>' ) );
check( 'links the title to the course detail route', false !== strpos( $html, 'https://example.ucsc.edu/course/2262/54321' ) );
check( 'renders open seats and total', false !== strpos( $html, '10 open' ) && false !== strpos( $html, '/ 100 total' ) );
check( 'links instructors with a cruzid to the directory', false !== strpos( $html, 'https://example.ucsc.edu/directory/alovelace' ) );

$html_states = render_class_schedule_template(
	array(
		course_fixture( array( 'enrl_status' => 'Open' ) ),
		course_fixture( array( 'enrl_status' => 'Closed' ) ),
		course_fixture( array( 'enrl_status' => 'Closed with Wait List' ) ),
		course_fixture( array( 'meeting_days' => 'Cancelled', 'enrl_capacity' => 30, 'enrl_total' => 45 ) ),
	),
	'2262',
	terms_fixture(),
	array( 'subjectOrDept' => 'dept', 'department' => 'CSE' )
);
check( 'maps Open status to the open row', false !== strpos( $html_states, 'data-status="open"' ) );
check( 'maps Closed status to the closed row', false !== strpos( $html_states, 'data-status="closed"' ) );
check( 'maps wait list status to waitlist (wait wins over closed)', false !== strpos( $html_states, 'data-status="waitlist"' ) );
check( 'labels the wait list status icon for screen readers', false !== strpos( $html_states, 'aria-label="Closed with Wait List"' ) );
check( 'flags cancelled courses on the title link', false !== strpos( $html_states, 'class="cancelled"' ) );
check( 'shows Cancelled in the days column for cancelled courses', false !== strpos( $html_states, '<span>Cancelled</span>' ) );
check( 'clamps open seats at zero when over-enrolled', false !== strpos( $html_states, '0 open' ) );

echo "\ninstructor edge cases:\n";
$html_inst = render_class_schedule_template(
	array(
		course_fixture(
			array(
				'instructors' => array(
					array( 'name' => 'Ada Lovelace', 'cruzid' => 'alovelace' ),
					array( 'name' => 'Grace Hopper', 'cruzid' => '' ),
					array( 'name' => 'Staff', 'cruzid' => 'staff' ),
					array( 'name' => '', 'cruzid' => 'ghost' ),
				),
			)
		),
	),
	'2262',
	terms_fixture(),
	array( 'subjectOrDept' => 'dept', 'department' => 'CSE' )
);
check( 'joins multiple instructors with a comma', false !== strpos( $html_inst, '</a>, Grace Hopper' ) );
check( 'renders an instructor without a cruzid as plain text', false === strpos( $html_inst, '/directory/ghopper' ) && false !== strpos( $html_inst, 'Grace Hopper' ) );
check( 'does not link Staff instructors even with a cruzid', false === strpos( $html_inst, '/directory/staff' ) );
check( 'skips instructors with an empty name', false === strpos( $html_inst, '/directory/ghost' ) );

echo "\nempty course list:\n";
$html_empty = render_class_schedule_template(
	array(),
	'2262',
	terms_fixture(),
	array( 'subjectOrDept' => 'dept', 'department' => 'CSE' )
);
check( 'renders the table shell with no rows for an empty course list', false !== strpos( $html_empty, 'id="classScheduleTable"' ) && false === strpos( $html_empty, 'course-row' ) );
check( 'reports a zero class count for an empty course list', false !== strpos( $html_empty, 'Displaying <strong>0</strong> classes' ) );

// ---------------------------------------------------------------------------
// Escaping of every interpolated value
// ---------------------------------------------------------------------------
echo "\nescaping interpolated course values:\n";
$attack_text = '<script>alert(1)</script>';
$attack_attr = '"><img src=x onerror=alert(1)>';
$html_xss = render_class_schedule_template(
	array(
		course_fixture(
			array(
				'subject'      => $attack_text,
				'catalog_nbr'  => $attack_attr,
				'title'        => $attack_text,
				'class_nbr'    => $attack_attr,
				'meeting_days' => $attack_text,
				'start_time'   => $attack_text,
				'end_time'     => $attack_attr,
				'location'     => $attack_text,
				'enrl_status'  => $attack_text,
				'instructors'  => array(
					array( 'name' => $attack_text, 'cruzid' => $attack_attr ),
				),
			)
		),
	),
	'2262',
	terms_fixture(),
	array( 'subjectOrDept' => 'dept', 'department' => 'CSE' )
);
check( 'does not emit a raw script tag from any course field', false === strpos( $html_xss, '<script>alert(1)</script>' ) );
check( 'does not emit a raw image event handler from any course field', false === strpos( $html_xss, '<img src=x onerror=alert(1)>' ) );
check( 'escapes the course title', false !== strpos( $html_xss, '&lt;script&gt;alert(1)&lt;/script&gt;' ) );
check( 'escapes the instructor name', substr_count( $html_xss, '&lt;script&gt;alert(1)&lt;/script&gt;' ) >= 2 );
check( 'escapes attribute-breaking values', false !== strpos( $html_xss, '&quot;&gt;&lt;img src=x onerror=alert(1)&gt;' ) );
check( 'escapes the instructor cruzid inside the directory href', false === strpos( $html_xss, '/directory/"><img' ) );

echo "\nescaping term and status values:\n";
$html_term_xss = render_class_schedule_template(
	array( course_fixture( array( 'enrl_status' => $attack_attr ) ) ),
	$attack_attr,
	array(
		'terms' => array(
			array( 'code' => $attack_attr, 'description' => $attack_text, 'default' => 'Y' ),
		),
	),
	array( 'subjectOrDept' => 'dept', 'department' => 'CSE' )
);
check( 'escapes the term option value attribute', false === strpos( $html_term_xss, 'value="">' ) );
check( 'escapes the term description text', false !== strpos( $html_term_xss, '&lt;script&gt;alert(1)&lt;/script&gt;' ) );
check( 'escapes the current_term interpolated into the course href', false === strpos( $html_term_xss, '/course/"><img' ) );

echo "\nescaping the default-columns attribute:\n";
$html_attr_xss = render_class_schedule_template(
	array( course_fixture() ),
	'2262',
	terms_fixture(),
	array( 'subjectOrDept' => 'dept', 'department' => 'CSE', 'defaultColumns' => array( 'seats', $attack_attr ) )
);
// The unknown column is filtered out by array_intersect, so the attribute is safe
// by construction; assert no attribute-breaking payload survives regardless.
check( 'never emits an attribute-breaking default-columns value', false === strpos( $html_attr_xss, 'data-default-columns="seats,"><img' ) );

// ---------------------------------------------------------------------------
// Unique element IDs per block instance (WPM-180)
// ---------------------------------------------------------------------------
echo "\nper-instance element IDs (WPM-180):\n";
$args = array( array( course_fixture() ), '2262', terms_fixture(), array( 'subjectOrDept' => 'dept', 'department' => 'CSE' ) );

$html_one = render_class_schedule_template( ...$args );
check( 'defaults to instance 1 when no instance number is passed', false !== strpos( $html_one, 'id="classSchedule" class="class-schedule" data-cs-instance="1"' ) );
check( 'keeps the original unsuffixed IDs on the first block', false !== strpos( $html_one, 'id="courseSearch"' ) && false !== strpos( $html_one, 'id="filterModal"' ) && false !== strpos( $html_one, 'id="classCount"' ) );

$html_two = render_class_schedule_template( ...array_merge( $args, array( 2 ) ) );
preg_match_all( '/\bid="([^"]+)"/', $html_two, $id_matches );
$unsuffixed = array_filter(
	$id_matches[1],
	function ( $id ) {
		return '-2' !== substr( $id, -2 );
	}
);
check( 'suffixes every element ID with -2 on the second block', count( $id_matches[1] ) >= 8 && array() === array_values( $unsuffixed ) );
check( 'shares no element ID between the first and second block', array() === array_intersect( $id_matches[1], ( preg_match_all( '/\bid="([^"]+)"/', $html_one, $one_matches ) ? $one_matches[1] : array() ) ) );
check( 'marks the second block root with its instance number', false !== strpos( $html_two, 'class="class-schedule" data-cs-instance="2"' ) );
check( 'points the second block labels at its own controls', false !== strpos( $html_two, 'for="quarterDropdown-2"' ) && false !== strpos( $html_two, 'for="courseSearch-2"' ) );
check( 'labels the second block modal by its own title', false !== strpos( $html_two, 'aria-labelledby="filterModalTitle-2"' ) && false !== strpos( $html_two, '<h2 id="filterModalTitle-2">' ) );
check( 'gives the script class hooks for the dropdown, search, and count', false !== strpos( $html_two, 'class="quarter-dropdown"' ) && false !== strpos( $html_two, 'class="course-search"' ) && false !== strpos( $html_two, 'class="class-count"' ) );
check( 'passes the clicked element to every block-scoped handler', 1 === substr_count( $html_two, 'openFilterModal(this)' ) && 2 === substr_count( $html_two, 'closeFilterModal(this)' ) && 1 === substr_count( $html_two, 'applyFilters(this)' ) && 1 === substr_count( $html_two, 'resetFilters(this)' ) && 1 === substr_count( $html_two, 'classScheduleDownloadCSV(this)' ) && 9 === substr_count( $html_two, ', this)"' ) );

$html_bad = render_class_schedule_template( ...array_merge( $args, array( '2" onclick="alert(1)' ) ) );
check( 'casts the instance number to an integer before it reaches the markup', false === strpos( $html_bad, 'alert(1)' ) && false !== strpos( $html_bad, 'data-cs-instance="2"' ) );

// ---------------------------------------------------------------------------
// Wait list count in the Seats cell (WPM-263)
// ---------------------------------------------------------------------------
echo "\nwait list count in the Seats cell (WPM-263):\n";
function render_one_seats_row( array $overrides ) {
	return render_class_schedule_template(
		array( course_fixture( $overrides ) ),
		'2270',
		terms_fixture(),
		array( 'subjectOrDept' => 'dept', 'department' => 'CSE' )
	);
}

$html_wl_full = render_one_seats_row( array( 'enrl_status' => 'Wait List', 'enrl_capacity' => 80, 'enrl_total' => 80, 'waitlist_total' => '14' ) );
check( 'shows the wait list count under the seats of a full wait-listed class', 1 === preg_match( '/0 open<\/span> \/ 80 total<span class="waitlist-total"> 14 on wait list<\/span><\/span>/', $html_wl_full ) );

$html_wl_open = render_one_seats_row( array( 'enrl_status' => 'Wait List', 'enrl_capacity' => 80, 'enrl_total' => 72, 'waitlist_total' => '14' ) );
check( 'shows the wait list count even when the wait-listed class still shows open seats', false !== strpos( $html_wl_open, '8 open' ) && false !== strpos( $html_wl_open, '<span class="waitlist-total"> 14 on wait list</span>' ) );

$html_wl_closed = render_one_seats_row( array( 'enrl_status' => 'Closed', 'enrl_capacity' => 80, 'enrl_total' => 80, 'waitlist_total' => '0' ) );
check( 'shows no wait list line for a closed class with no wait list', false === strpos( $html_wl_closed, 'waitlist-total' ) );

$html_wl_status_open = render_one_seats_row( array( 'enrl_status' => 'Open', 'waitlist_total' => '5' ) );
check( 'shows no wait list line for an open class whatever its count', false === strpos( $html_wl_status_open, 'waitlist-total' ) );

$html_wl_zero = render_one_seats_row( array( 'enrl_status' => 'Wait List', 'waitlist_total' => '0' ) );
check( 'shows no wait list line when nobody is waiting', false === strpos( $html_wl_zero, 'waitlist-total' ) );

$html_wl_missing = render_one_seats_row( array( 'enrl_status' => 'Wait List' ) );
check( 'shows no wait list line when the count is missing', false === strpos( $html_wl_missing, 'waitlist-total' ) );

$html_wl_xss = render_one_seats_row( array( 'enrl_status' => 'Wait List', 'waitlist_total' => '3<script>alert(1)</script>' ) );
check( 'never renders markup from the wait list count', false === strpos( $html_wl_xss, '<script>' ) && false === strpos( $html_wl_xss, 'alert(1)' ) );

// ---------------------------------------------------------------------------
// Visible control labels (WPM-95) and the quarter Go button (WPM-111)
// ---------------------------------------------------------------------------
echo "\ntoolbar labels and Go button (WPM-95, WPM-111):\n";
check( 'shows the quarter and search labels instead of hiding them for screen readers only', 1 === preg_match( '/<label for="quarterDropdown" class="cs-control-label">Select Quarter<\/label>/', $html_one ) && 1 === preg_match( '/<label for="courseSearch" class="cs-control-label">Search Schedule<\/label>/', $html_one ) && 0 === preg_match( '/<label for="(quarterDropdown|courseSearch)" class="screen-reader-text"/', $html_one ) );
check( 'does not repeat the search label as its placeholder', false === strpos( $html_one, 'placeholder="Search Schedule"' ) );
check( 'gives the quarter dropdown a Go button and no inline change handler', 1 === substr_count( $html_one, '<button type="button" class="term-go">Go</button>' ) && false === strpos( $html_one, 'onchange' ) );

finish_tests();
