## ADDED Requirements

### Requirement: Seats cell shows the wait list count for wait-listed classes

When a class's enrollment status is Wait List and its wait list total is
greater than zero, the Seats cell SHALL show a second line under
"N open / M total" reading "W on wait list", where W is the wait list total.
The line SHALL appear whether or not the class still shows open seats. For any
other class, or when the wait list total is zero or missing, the Seats cell
SHALL be unchanged. No table column is added for the wait list count.

Sorting by Seats SHALL still order rows by the leading open-seat number. In a
CSV export, the Seats value SHALL include the wait list text, separated from
the seat counts by a space.

#### Scenario: Full class with a wait list

- **WHEN** a class has status Wait List, 0 open of 80 seats, and a wait list
  total of 14
- **THEN** its Seats cell reads "0 open / 80 total" with "14 on wait list" on
  the line below

#### Scenario: Wait-listed class that still shows open seats

- **WHEN** a class has status Wait List, 8 open of 80 seats, and a wait list
  total of 14
- **THEN** its Seats cell shows "14 on wait list" under "8 open / 80 total"

#### Scenario: Closed class with no wait list

- **WHEN** a class has status Closed, 0 open seats, and a wait list total
  of 0
- **THEN** its Seats cell shows only "0 open / M total"

#### Scenario: Open class

- **WHEN** a class has status Open
- **THEN** its Seats cell shows no wait list line, whatever its wait list
  total

#### Scenario: Wait list status with nobody waiting or no count

- **WHEN** a class has status Wait List and its wait list total is 0 or
  missing
- **THEN** its Seats cell shows no wait list line

#### Scenario: Seats sort ignores the wait list line

- **WHEN** a visitor sorts by Seats ascending with rows showing "0 open" (with
  14 on wait list), "5 open", and "2 open"
- **THEN** the order is 0, 2, 5

#### Scenario: CSV export includes the wait list text

- **WHEN** a visitor downloads CSV with the Seats column visible and a row
  showing 0 open of 80 seats and 14 on the wait list
- **THEN** that row's Seats value is "0 open / 80 total 14 on wait list"

#### Scenario: Wait list count is escaped

- **WHEN** the wait list total contains HTML markup
- **THEN** the markup is shown as escaped text and not rendered
