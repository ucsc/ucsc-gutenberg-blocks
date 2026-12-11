/**
 * Tests for the Class Schedule frontend script (search, sort, filter modal,
 * column visibility, CSV export) against a DOM fixture mirroring
 * templates/ClassScheduleTemplate.php.
 */

function headerCell(cls, label, { sortable = true, hidden = false } = {}) {
  const classes = [cls, sortable && 'is-sortable', hidden && 'hidden'].filter(Boolean).join(' ');
  const tabindex = hidden ? ' tabindex="-1"' : '';
  return `<div class="${classes}" role="columnheader"><button type="button" class="cell"${tabindex}>${label}</button></div>`;
}

function rowHTML({ status, courseId, title, seats, days, time, location, instructor, classNum, enrollment }) {
  return `
    <div class="el-table__row course-row" role="row" data-status="${status}">
      <div class="col-status" role="cell"><div class="cell"><span class="${status}"></span></div></div>
      <div class="col-course-id" role="cell"><div class="cell"><span>${courseId}</span></div></div>
      <div class="col-title" role="cell"><div class="cell"><a href="#">${title}</a></div></div>
      <div class="col-seats" role="cell"><div class="cell"><span>${seats}</span></div></div>
      <div class="col-days" role="cell"><div class="cell"><span>${days}</span></div></div>
      <div class="col-time hidden" role="cell"><div class="cell"><span>${time}</span></div></div>
      <div class="col-location hidden" role="cell"><div class="cell"><span>${location}</span></div></div>
      <div class="col-instructor hidden" role="cell"><div class="cell"><span>${instructor}</span></div></div>
      <div class="col-class-num hidden" role="cell"><div class="cell"><span>${classNum}</span></div></div>
      <div class="col-enrollment hidden" role="cell"><div class="cell"><span>${enrollment}</span></div></div>
    </div>`;
}

const FIXTURE_ROWS = [
  {
    status: 'open',
    courseId: 'CSE-20',
    title: 'Beginning Programming',
    seats: '80 open / 100 total',
    days: 'MWF',
    time: '10:40 AM - 11:45 AM',
    location: 'Kresge 1',
    instructor: 'Ada Lovelace',
    classNum: '54321',
    enrollment: '20',
  },
  {
    status: 'closed',
    courseId: 'CSE-101',
    title: 'Algo "Advanced"',
    seats: '0 open / 50 total',
    days: 'TTh',
    time: '1:20 PM - 2:55 PM',
    location: 'Engineering 2 192',
    instructor: 'Grace Hopper',
    classNum: '12345',
    enrollment: '50',
  },
  {
    status: 'waitlist',
    courseId: 'CSE-150',
    title: 'Compilers',
    seats: '5 open / 30 total',
    days: 'MW',
    time: '9:00 AM - 10:35 AM',
    location: 'Baskin Auditorium',
    instructor: 'Staff',
    classNum: '33333',
    enrollment: '25',
  },
];

// One block's markup. Instance 1 keeps the bare IDs; later instances get a -N
// suffix, as templates/ClassScheduleTemplate.php renders them (WPM-180).
function scheduleHTML(instance = 1, rows = FIXTURE_ROWS, termLabel = 'Fall 2026') {
  const sfx = instance > 1 ? `-${instance}` : '';
  return `
    <div id="classSchedule${sfx}" class="class-schedule" data-cs-instance="${instance}">
      <select id="quarterDropdown${sfx}" class="quarter-dropdown">
        <option value="2260">Summer 2026</option>
        <option value="2262" selected>${termLabel}</option>
      </select>
      <button type="button" class="term-go">Go</button>
      <input type="text" id="courseSearch${sfx}" class="course-search">
      <div id="filterModal${sfx}" class="filter-modal">
        <label><input type="checkbox" class="column-toggle" data-column="seats" checked> Seats</label>
        <label><input type="checkbox" class="column-toggle" data-column="days" checked> Days</label>
        <label><input type="checkbox" class="column-toggle" data-column="time"> Time</label>
        <label><input type="checkbox" class="column-toggle" data-column="location"> Location</label>
        <label><input type="checkbox" class="column-toggle" data-column="instructor"> Instructor</label>
        <label><input type="checkbox" class="column-toggle" data-column="class-num"> Class #</label>
        <label><input type="checkbox" class="column-toggle" data-column="enrollment"> Enrollment</label>
        <label><input type="checkbox" class="status-filter" data-status="open" checked> Open</label>
        <label><input type="checkbox" class="status-filter" data-status="closed" checked> Closed</label>
        <label><input type="checkbox" class="status-filter" data-status="waitlist" checked> Wait List</label>
        <button class="apply-button">Apply</button>
      </div>
      <div id="classCount${sfx}" class="class-count" aria-live="polite">Displaying <strong>${rows.length}</strong> classes</div>
      <div class="el-table" id="classScheduleTable${sfx}" role="table">
        <div class="el-table__header" role="rowgroup">
          <div class="el-table__header-row" role="row">
            <div class="col-status" role="columnheader"><div class="cell">Status</div></div>
            ${headerCell('col-course-id', 'Course ID')}
            ${headerCell('col-title', 'Title')}
            ${headerCell('col-seats', 'Seats')}
            ${headerCell('col-days', 'Days')}
            ${headerCell('col-time', 'Time', { hidden: true })}
            ${headerCell('col-location', 'Location', { hidden: true })}
            ${headerCell('col-instructor', 'Instructor', { hidden: true })}
            ${headerCell('col-class-num', 'Class #', { hidden: true })}
            ${headerCell('col-enrollment', 'Enrollment', { hidden: true })}
          </div>
        </div>
        <div class="el-table__body" role="rowgroup">
          ${rows.map(rowHTML).join('')}
        </div>
      </div>
    </div>`;
}

function buildFixture() {
  document.body.innerHTML = scheduleHTML();
}

function visibleCourseIds() {
  return Array.from(document.querySelectorAll('.course-row'))
    .filter((row) => row.style.display !== 'none')
    .map((row) => row.querySelector('.col-course-id').textContent.trim());
}

function bodyCourseIds() {
  return Array.from(document.querySelectorAll('.el-table__body .course-row')).map((row) =>
    row.querySelector('.col-course-id').textContent.trim()
  );
}

function classCountText() {
  return document.getElementById('classCount').textContent;
}

// Replace one row's Seats cell content with the markup the template renders.
function setSeatsHTML(courseId, html) {
  Array.from(document.querySelectorAll('.course-row'))
    .find((row) => row.querySelector('.col-course-id').textContent.trim() === courseId)
    .querySelector('.col-seats .cell').innerHTML = html;
}

function readBlob(blob) {
  return new Promise((resolve) => {
    const reader = new FileReader();
    reader.onload = () => resolve(reader.result);
    reader.readAsText(blob);
  });
}

describe('classschedule.js frontend', () => {
  beforeEach(() => {
    jest.resetModules();
    sessionStorage.clear();
    buildFixture();
    require('../classschedule');
  });

  describe('search', () => {
    it('filters rows by title and updates the live count', () => {
      window.classScheduleSearch({ target: { value: 'compilers' } });
      expect(visibleCourseIds()).toEqual(['CSE-150']);
      expect(classCountText()).toContain('1');
    });

    it('matches course id, location, instructor, class number, and status', () => {
      window.classScheduleSearch({ target: { value: 'cse-20' } });
      expect(visibleCourseIds()).toEqual(['CSE-20']);

      window.classScheduleSearch({ target: { value: 'kresge' } });
      expect(visibleCourseIds()).toEqual(['CSE-20']);

      window.classScheduleSearch({ target: { value: 'hopper' } });
      expect(visibleCourseIds()).toEqual(['CSE-101']);

      window.classScheduleSearch({ target: { value: '33333' } });
      expect(visibleCourseIds()).toEqual(['CSE-150']);

      window.classScheduleSearch({ target: { value: 'waitlist' } });
      expect(visibleCourseIds()).toEqual(['CSE-150']);
    });

    it('shows every row again when the search is cleared', () => {
      window.classScheduleSearch({ target: { value: 'compilers' } });
      window.classScheduleSearch({ target: { value: '' } });
      expect(visibleCourseIds()).toEqual(['CSE-20', 'CSE-101', 'CSE-150']);
      expect(classCountText()).toContain('3');
    });

    it('respects active status filters while searching', () => {
      document.querySelector('.status-filter[data-status="open"]').checked = false;
      window.classScheduleSearch({ target: { value: 'cse' } });
      expect(visibleCourseIds()).toEqual(['CSE-101', 'CSE-150']);
    });
  });

  describe('status filters', () => {
    it('hides rows whose status is unchecked and re-runs the search', () => {
      document.getElementById('courseSearch').value = 'cse';
      document.querySelector('.status-filter[data-status="closed"]').checked = false;
      document.querySelector('.status-filter[data-status="waitlist"]').checked = false;
      window.applyFilters();
      expect(visibleCourseIds()).toEqual(['CSE-20']);
      expect(classCountText()).toContain('1');
    });
  });

  describe('sort', () => {
    it('sorts course numbers numerically ascending, then toggles to descending (WPM-248)', () => {
      window.sortClassSchedule(1);
      expect(bodyCourseIds()).toEqual(['CSE-20', 'CSE-101', 'CSE-150']);

      window.sortClassSchedule(1);
      expect(bodyCourseIds()).toEqual(['CSE-150', 'CSE-101', 'CSE-20']);
    });

    it('sorts the seats column numerically by open seats', () => {
      window.sortClassSchedule(3);
      expect(bodyCourseIds()).toEqual(['CSE-101', 'CSE-150', 'CSE-20']);
    });

    it('sorts seats by open seats when a row carries the wait list line (WPM-263)', () => {
      setSeatsHTML('CSE-150', '<span class="seats"><span class="available">0 open</span> / 30 total<span class="waitlist-total"> 14 on wait list</span></span>');
      setSeatsHTML('CSE-101', '<span class="seats"><span class="available">2 open</span> / 50 total</span>');
      window.sortClassSchedule(3);
      expect(bodyCourseIds()).toEqual(['CSE-150', 'CSE-101', 'CSE-20']);
    });

    it('marks only the sorted column with aria-sort', () => {
      window.sortClassSchedule(2);
      const headers = document.querySelectorAll('.el-table__header-row > [role="columnheader"]');
      expect(headers[2].getAttribute('aria-sort')).toBe('ascending');
      expect(headers[2].classList.contains('ascending')).toBe(true);
      expect(headers[1].hasAttribute('aria-sort')).toBe(false);

      window.sortClassSchedule(2);
      expect(headers[2].getAttribute('aria-sort')).toBe('descending');
    });
  });

  describe('filter modal and column visibility', () => {
    it('applies column toggles to header and body cells and the grid template', () => {
      document.querySelector('.column-toggle[data-column="days"]').checked = false;
      document.querySelector('.column-toggle[data-column="time"]').checked = true;
      window.applyFilters();

      document.querySelectorAll('#classScheduleTable .col-days').forEach((cell) => {
        expect(cell.classList.contains('hidden')).toBe(true);
      });
      document.querySelectorAll('#classScheduleTable .col-time').forEach((cell) => {
        expect(cell.classList.contains('hidden')).toBe(false);
      });

      const grid = document.querySelector('.el-table__header-row').style.gridTemplateColumns;
      expect(grid).toBe(
        '45px minmax(108px, 1.35fr) minmax(175px, 2.19fr) minmax(145px, 1.81fr) 0px minmax(150px, 1.88fr) 0px 0px 0px 0px'
      );
    });

    it('moves keyboard focus stops off hidden sortable headers', () => {
      document.querySelector('.column-toggle[data-column="days"]').checked = false;
      document.querySelector('.column-toggle[data-column="time"]').checked = true;
      window.applyFilters();

      expect(document.querySelector('.col-days.is-sortable button').getAttribute('tabindex')).toBe('-1');
      expect(document.querySelector('.col-time.is-sortable button').getAttribute('tabindex')).toBe('0');
    });

    it('persists applied column choices to sessionStorage', () => {
      document.querySelector('.column-toggle[data-column="instructor"]').checked = true;
      window.applyFilters();
      const saved = JSON.parse(sessionStorage.getItem('cs_columns'));
      expect(saved.instructor).toBe(true);
      expect(saved.time).toBe(false);
      expect(document.getElementById('filterModal').classList.contains('active')).toBe(false);
    });

    it('restores the pre-open checkbox states on cancel (Escape)', () => {
      window.openFilterModal();
      const days = document.querySelector('.column-toggle[data-column="days"]');
      const open = document.querySelector('.status-filter[data-status="open"]');
      days.checked = false;
      open.checked = false;

      document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));

      expect(days.checked).toBe(true);
      expect(open.checked).toBe(true);
      expect(document.getElementById('filterModal').classList.contains('active')).toBe(false);
    });

    it('resets columns to defaults, statuses on, and clears search', () => {
      document.querySelectorAll('.column-toggle').forEach((t) => (t.checked = true));
      document.querySelector('.status-filter[data-status="open"]').checked = false;
      document.getElementById('courseSearch').value = 'algo';
      sessionStorage.setItem('cs_columns', '{"time":true}');

      window.resetFilters();

      const checked = Array.from(document.querySelectorAll('.column-toggle'))
        .filter((t) => t.checked)
        .map((t) => t.dataset.column);
      expect(checked).toEqual(['seats', 'days']);
      document.querySelectorAll('.status-filter').forEach((f) => expect(f.checked).toBe(true));
      expect(document.getElementById('courseSearch').value).toBe('');
    });

    // WPM-112: "Reset all filters" cleared the search box's value but never
    // re-ran the row filter, so the table stayed hidden by a search term the
    // user could no longer see and the aria-live count lied about it.
    it('un-hides rows and refreshes the live count when reset clears an active search', () => {
      window.classScheduleSearch({ target: { value: 'compilers' } });
      expect(visibleCourseIds()).toEqual(['CSE-150']);

      window.resetFilters();

      expect(visibleCourseIds()).toEqual(['CSE-20', 'CSE-101', 'CSE-150']);
      expect(classCountText()).toContain('3');
    });

    it('un-hides rows filtered out by status when reset re-checks all statuses', () => {
      document.querySelector('.status-filter[data-status="closed"]').checked = false;
      window.applyFilters();
      expect(visibleCourseIds()).toEqual(['CSE-20', 'CSE-150']);

      window.resetFilters();

      expect(visibleCourseIds()).toEqual(['CSE-20', 'CSE-101', 'CSE-150']);
      expect(classCountText()).toContain('3');
    });

    // WPM-224: reset re-filters immediately (WPM-112), so Cancel must re-filter
    // too, or the table keeps the reset rows while the checkboxes are restored.
    it('re-hides status-filtered rows when reset is cancelled', () => {
      document.querySelector('.status-filter[data-status="closed"]').checked = false;
      window.applyFilters();
      window.openFilterModal();

      window.resetFilters();
      window.closeFilterModal();

      expect(document.querySelector('.status-filter[data-status="closed"]').checked).toBe(false);
      expect(visibleCourseIds()).toEqual(['CSE-20', 'CSE-150']);
      expect(classCountText()).toContain('2');
    });

    it('restores saved column choices on DOMContentLoaded', () => {
      sessionStorage.setItem('cs_columns', JSON.stringify({ time: true, seats: false }));
      document.dispatchEvent(new Event('DOMContentLoaded'));

      expect(document.querySelector('.column-toggle[data-column="time"]').checked).toBe(true);
      expect(document.querySelector('.column-toggle[data-column="seats"]').checked).toBe(false);
      expect(document.querySelector('.col-time.is-sortable').classList.contains('hidden')).toBe(false);
      document.querySelectorAll('#classScheduleTable .col-seats').forEach((cell) => {
        expect(cell.classList.contains('hidden')).toBe(true);
      });
    });
  });

  describe('default columns (data-default-columns attribute)', () => {
    it('when #classScheduleTable has NO data-default-columns attr, resetFilters() resets to [seats, days]', () => {
      // Fixture has no data-default-columns — getDefaultColumns() falls back to ['seats', 'days']
      // First check all columns, then reset
      document.querySelectorAll('.column-toggle').forEach((t) => (t.checked = true));

      window.resetFilters();

      const checked = Array.from(document.querySelectorAll('.column-toggle'))
        .filter((t) => t.checked)
        .map((t) => t.dataset.column);
      expect(checked).toEqual(['seats', 'days']);
    });

    it('when data-default-columns="seats,time", resetFilters() checks seats+time and unchecks others', () => {
      document.getElementById('classScheduleTable').setAttribute('data-default-columns', 'seats,time');

      // Make all checked first so we can confirm only the right ones survive
      document.querySelectorAll('.column-toggle').forEach((t) => (t.checked = true));

      window.resetFilters();

      const checked = Array.from(document.querySelectorAll('.column-toggle'))
        .filter((t) => t.checked)
        .map((t) => t.dataset.column);
      expect(checked).toEqual(['seats', 'time']);
    });

    it('when data-default-columns="" (empty), resetFilters() unchecks all columns', () => {
      document.getElementById('classScheduleTable').setAttribute('data-default-columns', '');

      document.querySelectorAll('.column-toggle').forEach((t) => (t.checked = true));

      window.resetFilters();

      const checked = Array.from(document.querySelectorAll('.column-toggle'))
        .filter((t) => t.checked)
        .map((t) => t.dataset.column);
      expect(checked).toEqual([]);
    });
  });

  describe('CSV export', () => {
    let capturedBlob;

    beforeEach(() => {
      capturedBlob = null;
      URL.createObjectURL = jest.fn((blob) => {
        capturedBlob = blob;
        return 'blob:mock';
      });
      URL.revokeObjectURL = jest.fn();
      jest.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
    });

    it('exports only visible columns and rows, with CSV quoting', async () => {
      window.classScheduleSearch({ target: { value: 'cse-101' } });
      window.classScheduleDownloadCSV();

      const csv = await readBlob(capturedBlob);
      const lines = csv.split('\n');
      expect(lines[0]).toBe('"Course ID","Title","Seats","Days"');
      expect(lines).toHaveLength(2);
      expect(lines[1]).toBe('"CSE-101","Algo ""Advanced""","0 open / 50 total","TTh"');
    });

    it('neutralizes cells that would run as spreadsheet formulas (WPM-249)', async () => {
      window.classScheduleSearch({ target: { value: 'cse-101' } });
      const title = Array.from(document.querySelectorAll('.course-row'))
        .find((row) => row.querySelector('.col-course-id').textContent.trim() === 'CSE-101')
        .querySelector('.col-title a');
      title.textContent = '=HYPERLINK("http://x","y")';
      window.classScheduleDownloadCSV();

      const lines = (await readBlob(capturedBlob)).split('\n');
      expect(lines[1]).toBe('"CSE-101","\'=HYPERLINK(""http://x"",""y"")","0 open / 50 total","TTh"');
    });

    it('exports the wait list line as part of the Seats value (WPM-263)', async () => {
      setSeatsHTML('CSE-101', '<span class="seats"><span class="available">0 open</span> / 50 total<span class="waitlist-total"> 14 on wait list</span></span>');
      window.classScheduleSearch({ target: { value: 'cse-101' } });
      window.classScheduleDownloadCSV();

      const lines = (await readBlob(capturedBlob)).split('\n');
      expect(lines[1]).toBe('"CSE-101","Algo ""Advanced""","0 open / 50 total 14 on wait list","TTh"');
    });

    it('names the file after the selected term', () => {
      const anchors = [];
      const originalCreate = document.createElement.bind(document);
      jest.spyOn(document, 'createElement').mockImplementation((tag) => {
        const el = originalCreate(tag);
        if (tag === 'a') anchors.push(el);
        return el;
      });

      window.classScheduleDownloadCSV();

      expect(anchors).toHaveLength(1);
      expect(anchors[0].download).toBe('Fall_2026.csv');
      expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:mock');
    });
  });

  describe('Copy URL', () => {
    const TEST_URL = 'http://localhost/test-page';

    beforeEach(() => {
      // jsdom doesn't define document.execCommand; mock it
      document.execCommand = jest.fn();
      // Set a predictable location.href
      Object.defineProperty(window, 'location', {
        value: { href: TEST_URL },
        writable: true,
        configurable: true,
      });
    });

    afterEach(() => {
      // Remove any toasts left over
      document.querySelectorAll('.cs-toast').forEach((el) => el.remove());
      // Restore navigator.clipboard to undefined between tests
      Object.defineProperty(navigator, 'clipboard', {
        value: undefined,
        writable: true,
        configurable: true,
      });
    });

    it('calls clipboard.writeText with the page URL and shows a toast on success', async () => {
      Object.defineProperty(navigator, 'clipboard', {
        value: { writeText: jest.fn().mockResolvedValue(undefined) },
        writable: true,
        configurable: true,
      });

      window.classScheduleCopyUrl();

      expect(navigator.clipboard.writeText).toHaveBeenCalledWith(TEST_URL);

      // Flush the resolved promise so the .then() callback runs
      await Promise.resolve();

      const toast = document.querySelector('.cs-toast');
      expect(toast).not.toBeNull();
      expect(toast.querySelector('strong').textContent).toBe('Copied ');
      expect(toast.querySelector('em').textContent).toBe(TEST_URL);
    });

    it('falls back to textarea+execCommand and shows a toast when clipboard.writeText rejects', async () => {
      Object.defineProperty(navigator, 'clipboard', {
        value: { writeText: jest.fn().mockRejectedValue(new Error('denied')) },
        writable: true,
        configurable: true,
      });

      window.classScheduleCopyUrl();

      // Flush the rejected promise so the error callback runs
      await Promise.resolve();

      expect(document.execCommand).toHaveBeenCalledWith('copy');
      const toast = document.querySelector('.cs-toast');
      expect(toast).not.toBeNull();
      expect(toast.querySelector('em').textContent).toBe(TEST_URL);
    });

    it('uses textarea+execCommand and shows a toast when clipboard API is absent', () => {
      // Ensure clipboard is unavailable (jsdom default)
      Object.defineProperty(navigator, 'clipboard', {
        value: undefined,
        writable: true,
        configurable: true,
      });

      window.classScheduleCopyUrl();

      expect(document.execCommand).toHaveBeenCalledWith('copy');

      // textarea should have been removed from body
      expect(document.querySelector('textarea')).toBeNull();

      const toast = document.querySelector('.cs-toast');
      expect(toast).not.toBeNull();
      expect(toast.querySelector('em').textContent).toBe(TEST_URL);
    });

    it('toast initially lacks cs-toast-visible, gains it after 10 ms, and is removed after 3 s', () => {
      jest.useFakeTimers();

      window.classScheduleShowCopyToast(TEST_URL);

      const toast = document.querySelector('.cs-toast');
      expect(toast).not.toBeNull();
      expect(toast.classList.contains('cs-toast-visible')).toBe(false);

      // After 10 ms the visibility class should be added
      jest.advanceTimersByTime(10);
      expect(toast.classList.contains('cs-toast-visible')).toBe(true);

      // At 3 000 ms it should be removed (3000 + 300 = 3300 for full removal)
      jest.advanceTimersByTime(3000);
      expect(toast.classList.contains('cs-toast-visible')).toBe(false);

      // After the fade-out delay (300 ms more) the element is gone from the DOM
      jest.advanceTimersByTime(300);
      expect(document.querySelector('.cs-toast')).toBeNull();

      jest.useRealTimers();
    });
  });

  describe('term dropdown (WPM-159)', () => {
    // classScheduleChangeTerm() is exposed on window so it can be called directly;
    // the tests below also drive it the way the page does (fire DOMContentLoaded,
    // pick a quarter, press Go) to cover the listener wiring (WPM-111).
    function setLocation(href) {
      Object.defineProperty(window, 'location', {
        value: { href },
        writable: true,
        configurable: true,
      });
    }

    function selectTerm(value) {
      const dropdown = document.getElementById('quarterDropdown');
      dropdown.value = value;
      dropdown.dispatchEvent(new Event('change'));
    }

    function changeTermTo(value) {
      selectTerm(value);
      document.querySelector('#classSchedule .term-go').click();
    }

    describe('classScheduleChangeTerm (direct)', () => {
      it('sets class_schedule_term to the select value', () => {
        setLocation('http://localhost/classes/');

        window.classScheduleChangeTerm({ value: '2260' });

        expect(window.location.href).toBe('http://localhost/classes/?class_schedule_term=2260');
      });

      it('keeps the path and other params and replaces an existing term', () => {
        setLocation('http://localhost/classes/?dept=CSE&class_schedule_term=2262');

        window.classScheduleChangeTerm({ value: '2260' });

        const url = new URL(window.location.href);
        expect(url.pathname).toBe('/classes/');
        expect(url.searchParams.get('dept')).toBe('CSE');
        expect(url.searchParams.getAll('class_schedule_term')).toEqual(['2260']);
      });
    });

    it('navigates with the chosen term as the class_schedule_term param', () => {
      setLocation('http://localhost/classes/');
      document.dispatchEvent(new Event('DOMContentLoaded'));

      changeTermTo('2260');

      expect(new URL(window.location.href).searchParams.get('class_schedule_term')).toBe('2260');
    });

    it('preserves unrelated query params already on the URL', () => {
      setLocation('http://localhost/classes/?dept=CSE&open=1');
      document.dispatchEvent(new Event('DOMContentLoaded'));

      changeTermTo('2260');

      const params = new URL(window.location.href).searchParams;
      expect(params.get('dept')).toBe('CSE');
      expect(params.get('open')).toBe('1');
      expect(params.get('class_schedule_term')).toBe('2260');
    });

    it('replaces an existing class_schedule_term instead of appending a duplicate', () => {
      setLocation('http://localhost/classes/?class_schedule_term=2262');
      document.dispatchEvent(new Event('DOMContentLoaded'));

      changeTermTo('2260');

      expect(new URL(window.location.href).searchParams.getAll('class_schedule_term')).toEqual(['2260']);
    });

    // WPM-111: choosing a quarter must not change the page by itself (WCAG 3.2.2).
    it('does not navigate when a quarter is selected without pressing Go', () => {
      setLocation('http://localhost/classes/');
      document.dispatchEvent(new Event('DOMContentLoaded'));

      selectTerm('2260');

      expect(window.location.href).toBe('http://localhost/classes/');
    });

    it('does not throw on DOMContentLoaded when the term dropdown is absent', () => {
      document.getElementById('quarterDropdown').remove();
      expect(() => document.dispatchEvent(new Event('DOMContentLoaded'))).not.toThrow();
    });
  });
});

// WPM-180: every lookup used to be a document-global ID, so a second Class
// Schedule block on the page drove the first block's table, count and modal.
describe('classschedule.js with two blocks on one page (WPM-180)', () => {
  const SECOND_ROWS = [
    { ...FIXTURE_ROWS[0], status: 'open', courseId: 'MATH-19A', title: 'Calculus', classNum: '70001', seats: '9 open / 10 total' },
    { ...FIXTURE_ROWS[1], status: 'closed', courseId: 'MATH-100', title: 'Proofs', classNum: '70002', seats: '0 open / 10 total' },
  ];

  let first;
  let second;

  const within = (root, sel) => root.querySelector(sel);
  const idsIn = (root) =>
    Array.from(root.querySelectorAll('.course-row'))
      .filter((row) => row.style.display !== 'none')
      .map((row) => row.querySelector('.col-course-id').textContent.trim());
  const orderIn = (root) =>
    Array.from(root.querySelectorAll('.el-table__body .course-row')).map((row) =>
      row.querySelector('.col-course-id').textContent.trim()
    );
  const countIn = (root) => within(root, '.class-count').textContent;

  beforeEach(() => {
    jest.resetModules();
    sessionStorage.clear();
    document.body.innerHTML = scheduleHTML(1) + scheduleHTML(2, SECOND_ROWS, 'Winter 2027');
    require('../classschedule');
    [first, second] = document.querySelectorAll('.class-schedule');
  });

  it('searching in the second block filters only its own rows and count', () => {
    const input = within(second, '.course-search');
    input.value = 'proofs';
    window.classScheduleSearch({ target: input });

    expect(idsIn(second)).toEqual(['MATH-100']);
    expect(countIn(second)).toContain('1');
    expect(idsIn(first)).toEqual(['CSE-20', 'CSE-101', 'CSE-150']);
    expect(countIn(first)).toContain('3');
  });

  it('sorting one block leaves the other block and its sort state alone', () => {
    const firstHeader = within(first, '.col-course-id button');
    const secondHeader = within(second, '.col-course-id button');

    window.sortClassSchedule(1, secondHeader);
    expect(orderIn(second)).toEqual(['MATH-19A', 'MATH-100']);
    expect(orderIn(first)).toEqual(['CSE-20', 'CSE-101', 'CSE-150']);
    expect(first.querySelector('[aria-sort]')).toBeNull();

    // A fresh sort on the first block starts ascending rather than toggling
    // the second block's direction.
    window.sortClassSchedule(1, firstHeader);
    expect(orderIn(first)).toEqual(['CSE-20', 'CSE-101', 'CSE-150']);
    expect(orderIn(second)).toEqual(['MATH-19A', 'MATH-100']);
  });

  it('applying filters in the second block changes only that block and saves under its own key', () => {
    within(second, '.status-filter[data-status="closed"]').checked = false;
    within(second, '.column-toggle[data-column="days"]').checked = false;
    window.applyFilters(within(second, '.apply-button'));

    expect(idsIn(second)).toEqual(['MATH-19A']);
    second.querySelectorAll('.col-days').forEach((cell) => expect(cell.classList.contains('hidden')).toBe(true));

    expect(idsIn(first)).toEqual(['CSE-20', 'CSE-101', 'CSE-150']);
    first.querySelectorAll('.col-days').forEach((cell) => expect(cell.classList.contains('hidden')).toBe(false));

    expect(JSON.parse(sessionStorage.getItem('cs_columns_2')).days).toBe(false);
    expect(sessionStorage.getItem('cs_columns')).toBeNull();
  });

  it('opens and cancels the second block\'s modal without touching the first', () => {
    window.openFilterModal(within(second, '.apply-button'));
    expect(within(second, '.filter-modal').classList.contains('active')).toBe(true);
    expect(within(first, '.filter-modal').classList.contains('active')).toBe(false);

    const days = within(second, '.column-toggle[data-column="days"]');
    days.checked = false;
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));

    expect(days.checked).toBe(true);
    expect(within(second, '.filter-modal').classList.contains('active')).toBe(false);
  });

  it('closes the second block\'s modal on a backdrop click', () => {
    window.openFilterModal(within(second, '.apply-button'));
    expect(within(second, '.filter-modal').classList.contains('active')).toBe(true);
    within(second, '.filter-modal').dispatchEvent(new MouseEvent('click', { bubbles: true }));
    expect(within(second, '.filter-modal').classList.contains('active')).toBe(false);
  });

  it('resetting the second block keeps the first block\'s search', () => {
    const firstInput = within(first, '.course-search');
    firstInput.value = 'compilers';
    window.classScheduleSearch({ target: firstInput });

    window.resetFilters(within(second, '.apply-button'));

    expect(firstInput.value).toBe('compilers');
    expect(idsIn(first)).toEqual(['CSE-150']);
  });

  it('exports the second block\'s rows under its own term name', async () => {
    let capturedBlob = null;
    URL.createObjectURL = jest.fn((blob) => {
      capturedBlob = blob;
      return 'blob:mock';
    });
    URL.revokeObjectURL = jest.fn();
    let downloadName = null;
    jest.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function () {
      downloadName = this.download;
    });

    window.classScheduleDownloadCSV(within(second, '.apply-button'));

    const csv = await new Promise((resolve) => {
      const reader = new FileReader();
      reader.onload = () => resolve(reader.result);
      reader.readAsText(capturedBlob);
    });
    expect(csv).toContain('MATH-19A');
    expect(csv).not.toContain('CSE-20');
    expect(downloadName).toBe('Winter_2027.csv');
  });

  it('restores each block\'s saved columns from its own key on DOMContentLoaded', () => {
    sessionStorage.setItem('cs_columns', JSON.stringify({ time: true }));
    sessionStorage.setItem('cs_columns_2', JSON.stringify({ seats: false }));
    document.dispatchEvent(new Event('DOMContentLoaded'));

    expect(within(first, '.column-toggle[data-column="time"]').checked).toBe(true);
    expect(within(first, '.column-toggle[data-column="seats"]').checked).toBe(true);
    expect(within(second, '.column-toggle[data-column="time"]').checked).toBe(false);
    expect(within(second, '.column-toggle[data-column="seats"]').checked).toBe(false);
  });
});
