## Why

Advisors use the Class Schedule block to judge a student's chances of getting into a full class. The block shows that a class has a wait list, but not how many students are on it. One person waiting and 35 people waiting call for very different advice (WPM-263, requested by moonr@ucsc.edu on 2026-12-09). PeopleSoft already sends the count, so showing it needs no new data.

## What Changes

- The Seats cell adds a second line, under "N open / M total", reading "W on wait list". It appears only when the class status is Wait List and at least one student is waiting.
- No new table column. The Default Visible Columns options, the visitor column toggles and the column layout stay the same.
- Nothing changes for classes that are Open or Closed, or that have a Wait List status with nobody waiting.
- The course detail page is out of scope.

## Capabilities

### New Capabilities

(none)

### Modified Capabilities

- `class-schedule/frontend-render`: adds a requirement that the Seats cell shows the wait list count for classes with a wait list.

## Impact

- Seats cell markup in `templates/ClassScheduleTemplate.php`, which reads the `waitlist_total` field already in the class list response.
- Styling for the new line in `src/components/ClassSchedule/classschedule.css`.
- No change to the REST API, the PeopleSoft request, block attributes, the editor or saved posts.
- Sorting by Seats still uses the leading open-seat number. In a CSV export, the Seats value includes the wait list text.
