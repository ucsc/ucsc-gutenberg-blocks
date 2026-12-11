## 1. Tests first

- [x] 1.1 In `tests/php/ClassScheduleTemplateTest.php`, add cases for the delta spec scenarios: full class with a wait list, wait-listed class with open seats, Closed with 0, Open, Wait List with 0 or missing, and escaping. Run them in Docker and confirm they fail before the template change.
- [x] 1.2 In `src/components/ClassSchedule/__tests__/classschedule.test.js`, add a Seats sort case and a CSV case where a row has the wait list line. Run them in Docker through the validate skill. They pass against current JS once the fixture has the markup.

## 2. Implementation

- [x] 2.1 In `templates/ClassScheduleTemplate.php`, render `<span class="waitlist-total"> W on wait list</span>` inside `.seats` when `$status_class === 'waitlist'` and `(int) waitlist_total > 0`, escaped with `esc_html`. Verify that the 1.1 tests pass.
- [x] 2.2 In `src/components/ClassSchedule/classschedule.css`, add `.seats .waitlist-total { display: block; }`, styled like the seat counts. Verify by building through the run driver.

## 3. Verification

- [x] 3.1 Mutation check: break the gate (drop the status check, then the `> 0` check) and confirm a 1.1 test fails each time. Then restore it.
- [x] 3.2 Run the full PHP and Jest tier in Docker once and confirm it passes.
- [ ] 3.3 In the running wp-dev.ucsc stack, view a Class Schedule block for a department with wait-listed classes. Confirm the line shows under the seat counts, sorting and CSV behave as specified, and Open and Closed rows are unchanged.
