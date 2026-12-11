## Context

`Course_Schedule_API::get_courses` passes the PeopleSoft `SCX_CLASS_LIST.v1` JSON through unchanged and caches it. Each class carries `waitlist_total` as a numeric string. A live check on 2026-12-10 (term 2270, subject CSE) found 74 classes. 21 had Wait List status, with totals from 1 to 21, and 9 of those still showed open seats. 4 were Closed with a total of 0.

The template already sets `$status_class = 'waitlist'` when `enrl_status` contains "wait". The Seats cell is `<span class="seats"><span class="available">N open</span> / M total</span>`.

## Goals / Non-Goals

**Goals:**
- Show the wait list count in the Seats cell, following the rule in the delta spec.

**Non-Goals:**
- A new column, block attribute or editor control.
- The course detail page.
- Wait list counts on the status icon or in search.

## Decisions

- **Gate on the template's existing `$status_class === 'waitlist'` plus `(int) waitlist_total > 0`.** This reuses the status detection that already drives the icon and status filter, so the line and the icon always agree. Gating on open seats = 0 was rejected: live data has Wait List classes that still show open seats, and the rule would hide their counts.
- **Render the line as a block-level `<span class="waitlist-total">` inside `.seats`, with a leading space in the text.** `textContent` then reads "0 open / 80 total 14 on wait list", so the CSV export and sorting keep working unchanged. `display: block` puts the line under the seat counts without changing the layout of rows that don't have it.
- **Escape with `esc_html()` after casting to int.** This matches the other cells in the template and covers the escaping scenario.
- **Change nothing in the JS.** Sorting uses `parseFloat` on the cell text, which still reads the leading open-seat number.

## Risks / Trade-offs

- [Cached transients hold the old response shape] → None needed. `waitlist_total` is already in the cached JSON.
- [PeopleSoft drops or renames the field] → A missing value casts to 0 and the line doesn't appear, which matches the "missing" scenario.
- [Rows with the extra line are taller] → This only affects wait-listed rows, the ones advisors care about. Accepted.
