# Class Schedule / Rest Api Specification

## Purpose

Proxies PeopleSoft's course-schedule feed through a WordPress REST namespace
so every consumer — the block render, the course-detail page, and the
document title — shares one cache and one error contract instead of each
calling PeopleSoft directly.

## Requirements

### Requirement: Public REST routes for terms, courses, and course detail

The system SHALL register three public, unauthenticated GET routes under the
`ucsc/v1` namespace:

- `/terms` — all available academic terms
- `/courses/{term}` — the course list for a numeric term, optionally filtered
  by a `subject` or `dept` query parameter
- `/course/{term}/{course}` — full detail for one numeric course within a term

`term` MUST be 1–4 decimal digits and `course` MUST be 1–8 decimal digits;
any other value MUST NOT reach the PeopleSoft fetch. The route patterns
(`[0-9]{1,4}` and `[0-9]{1,8}`) enforce this for path values, and the
per-argument validators and the route callbacks re-check the value
`get_param()` returns, so a `term` or `course` passed in the query string
(which overrides the path) is held to the same bound.

`subject` and `dept` query values SHALL be sanitized and upper-cased before
they are sent upstream or used in a cache key, and MUST then be 1–8 ASCII
letters or digits. Any other value is rejected with HTTP 400 and no
PeopleSoft call is made.

All PeopleSoft requests SHALL target the production environment
(`PSFT_CSPRD`) with a 10-second timeout; there is no QA override.

#### Scenario: Non-numeric term is rejected

- **WHEN** `/wp-json/ucsc/v1/courses/abc` is requested
- **THEN** no route matches (404 `rest_no_route`) and no PeopleSoft call is
  made

#### Scenario: Out-of-range codes are rejected

- **WHEN** `/wp-json/ucsc/v1/courses/2262?subject=NOT%20A%20CODE` or
  `/wp-json/ucsc/v1/courses/2262?term=12345678901234567890` is requested
- **THEN** the request is rejected and no PeopleSoft call or transient write
  is made

#### Scenario: Course list can be filtered by subject or department

- **WHEN** `/wp-json/ucsc/v1/courses/2262?dept=cse` is requested
- **THEN** the upstream PeopleSoft query is scoped to department `CSE`

### Requirement: Transient caching per route

Each route SHALL cache its upstream response in a WordPress transient for 15
minutes (900 seconds), keyed so that different terms and different
subject/department filters do not collide:

- Terms: fixed key `ucsc_ps_terms`
- Courses: `ucsc_ps_courses_<md5(term + normalized query string)>`
- Course detail: `ucsc_ps_course_<term>_<course>`

A cache hit MUST short-circuit before any upstream request is made.

#### Scenario: Cached response skips the upstream call

- **WHEN** a courses request is repeated within 15 minutes with the same term
  and filter
- **THEN** the cached transient is returned and no new PeopleSoft request is
  made

#### Scenario: Different filters use different cache entries

- **WHEN** `/courses/2262?dept=CSE` and `/courses/2262?subject=CMPM` are both
  requested
- **THEN** each is cached and served independently

### Requirement: Uniform upstream error handling

Every route SHALL treat a `wp_remote_get` failure or a non-2xx HTTP response
from PeopleSoft as a `WP_Error`, and SHALL treat a response body that fails to
decode as JSON as a distinct `WP_Error`, so no caller ever receives a
malformed or partial payload as if it were valid data.

An error response MUST NOT be cached as the route's payload. Instead the
failure is remembered for 60 seconds under `<cache key>_error`, and a repeat
of the same query within that time returns the same error without calling
PeopleSoft again.

**Known defect (CS-D1, WPM-210):** internal callers
(`ClassSchedule::theHTML()`, `getCachedCourses()`, `course_detail_title()`,
`CourseDetailTemplate.php`) reach these routes via `rest_do_request()`, which
returns the error as a `WP_REST_Response` with the error's status and a
`{code, message, data}` body, never as a `WP_Error`. The callers check only
`is_wp_error()`, so they treat the error body as data and their dedicated
error branches are unreachable. The PHP test stubs return a raw `WP_Error`,
so the suites pass on branches real WordPress never reaches.

#### Scenario: Upstream failure surfaces as a REST error

- **WHEN** the PeopleSoft endpoint is unreachable
- **THEN** the WordPress REST route returns an error response
- **AND** nothing is written to the payload transient for that request
- **AND** an immediate retry of the same request returns the remembered
  error without calling PeopleSoft

#### Scenario: Invalid JSON is not treated as valid data

- **WHEN** PeopleSoft returns a 200 response with a non-JSON body
- **THEN** the route returns a JSON-decode error
- **AND** the invalid body is not cached

### Requirement: Per-client limit on uncached PeopleSoft lookups

The courses and course-detail routes SHALL each allow one client at most 8
cache misses that call PeopleSoft per 5-minute window. Further misses in that
window return HTTP 429 `rate_limited` without calling PeopleSoft; cache hits
are never limited. A client is its `REMOTE_ADDR`, with IPv6 addresses grouped
by /64. The counter is incremented atomically (persistent object cache
increment, or a single `INSERT ... ON DUPLICATE KEY UPDATE` on the options
table) so parallel requests cannot all pass the check.

Internal callers that use `rest_do_request()` during a page render are
counted against the visitor who requested the page.

#### Scenario: One client cannot fan out uncached lookups

- **WHEN** one client requests 40 different subjects for the same term
- **THEN** at most 8 of them call PeopleSoft and the rest return 429
- **AND** another client can still fetch an uncached subject

#### Scenario: Internal caller receives the error as a response object (known defect CS-D1)

- **WHEN** `ClassSchedule::theHTML()` calls the courses route through
  `rest_do_request()` and PeopleSoft is unreachable
- **THEN** it receives a `WP_REST_Response` with an error status, not a
  `WP_Error`, and its `is_wp_error()` branch is not taken
