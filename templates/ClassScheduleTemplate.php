<?php
/**
 * Class Schedule block template.
 *
 * Variables available from ClassSchedule::theHTML():
 *   $courses       array   Course data from the API
 *   $current_term  string  Active term code
 *   $terms_data    array   Full terms response (terms_data['terms'])
 *   $attributes    array   Block attributes (department, subject, subjectOrDept)
 *   $cs_instance   int     1-based position of this block on the page (WPM-180)
 */
$terms = $terms_data['terms'] ?? [];

// Element IDs must be unique per page, so every block after the first gets a
// -N suffix. The script finds its elements by class inside .class-schedule.
$cs_instance = max(1, (int) ($cs_instance ?? 1));
$cs_suffix   = $cs_instance > 1 ? '-' . $cs_instance : '';

// Toggleable columns and the site-editor-configured defaults. Status, Course ID,
// and Title are always shown and are not configurable here. When the block has no
// saved preference, fall back to the original Seats + Days defaults.
$toggle_columns  = ['seats', 'days', 'time', 'location', 'instructor', 'class-num', 'enrollment'];
$default_columns = $attributes['defaultColumns'] ?? ['seats', 'days'];
if (!is_array($default_columns)) {
  $default_columns = ['seats', 'days'];
}
$default_columns = array_values(array_intersect($default_columns, $toggle_columns));

// Helpers: is a toggleable column shown by default, and the class/tabindex that follow.
$cs_is_default   = function ($col) use ($default_columns) {
  return in_array($col, $default_columns, true);
};
$cs_hidden_class = function ($col) use ($default_columns) {
  return in_array($col, $default_columns, true) ? '' : ' hidden';
};
$cs_header_tabindex = function ($col) use ($default_columns) {
  return in_array($col, $default_columns, true) ? '' : ' tabindex="-1"';
};
?>
<div id="classSchedule<?php echo $cs_suffix; ?>" class="class-schedule" data-cs-instance="<?php echo $cs_instance; ?>">

  <div class="introText no-print">
    <!-- a11y (WPM-95): visible labels; the placeholder is only a hint -->
    <div class="input-with-select">
      <div class="term-select-wrap">
        <label for="quarterDropdown<?php echo $cs_suffix; ?>" class="cs-control-label">Select Quarter</label>
        <div class="term-select-row">
          <!-- a11y (WPM-111): choosing a quarter does not navigate; the Go button does (handled in classschedule.js) -->
          <select id="quarterDropdown<?php echo $cs_suffix; ?>" class="quarter-dropdown">
            <?php foreach ($terms as $term) : ?>
              <option value="<?php echo esc_attr($term['code']); ?>"
                <?php selected($term['code'], $current_term); ?>>
                <?php echo esc_html($term['description']); ?>
              </option>
            <?php endforeach; ?>
          </select>
          <button type="button" class="term-go">Go</button>
        </div>
      </div>
      <div class="search-wrap">
        <label for="courseSearch<?php echo $cs_suffix; ?>" class="cs-control-label">Search Schedule</label>
        <input type="text" id="courseSearch<?php echo $cs_suffix; ?>" class="course-search" placeholder="Course, title or instructor" onkeyup="classScheduleSearch(event)">
      </div>
    </div>

    <div class="button-group">
      <button id="filterButton<?php echo $cs_suffix; ?>" class="filter-button filter-button--filter" onclick="openFilterModal(this)" title="Filter Options">
        <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" class="icon-filter"><path fill="currentColor" d="M487.976 0H24.028C2.71 0-8.047 25.866 7.058 40.971L192 225.941V432c0 7.831 3.821 15.17 10.237 19.662l80 55.98C298.02 518.69 320 507.493 320 487.98V225.941l184.947-184.97C520.021 25.896 509.338 0 487.976 0z"/></svg>
        <span>Filter</span>
      </button>
      <button class="filter-button" onclick="classScheduleCopyUrl()" title="Copy URL" aria-label="Copy URL">
        <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512" class="icon-filter"><path fill="currentColor" d="M336 64h-80c0-35.3-28.7-64-64-64s-64 28.7-64 64H48C21.5 64 0 85.5 0 112v352c0 26.5 21.5 48 48 48h288c26.5 0 48-21.5 48-48V112c0-26.5-21.5-48-48-48zM192 40c13.3 0 24 10.7 24 24s-10.7 24-24 24-24-10.7-24-24 10.7-24 24-24zm144 418c0 3.3-2.7 6-6 6H54c-3.3 0-6-2.7-6-6V118c0-3.3 2.7-6 6-6h42v36c0 6.6 5.4 12 12 12h168c6.6 0 12-5.4 12-12v-36h42c3.3 0 6 2.7 6 6z"/></svg>
      </button>
      <button class="filter-button" onclick="classScheduleDownloadCSV(this)" title="Download CSV" aria-label="Download CSV">
        <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512" class="icon-filter"><path fill="currentColor" d="M224 136V0H24C10.7 0 0 10.7 0 24v464c0 13.3 10.7 24 24 24h336c13.3 0 24-10.7 24-24V160H248c-13.2 0-24-10.8-24-24zm76.45 211.36l-96.42 95.7c-6.65 6.61-17.39 6.61-24.04 0l-96.42-95.7C73.42 337.29 80.54 320 94.82 320H160v-80c0-8.84 7.16-16 16-16h32c8.84 0 16 7.16 16 16v80h65.18c14.28 0 21.4 17.29 11.27 27.36zM377 105L279.1 7c-4.5-4.5-10.6-7-17-7H256v128h128v-6.1c0-6.3-2.5-12.4-7-16.9z"/></svg>
      </button>
    </div>
  </div>

  <div id="filterModal<?php echo $cs_suffix; ?>" class="filter-modal" role="dialog" aria-modal="true" aria-labelledby="filterModalTitle<?php echo $cs_suffix; ?>">
    <div class="filter-modal-content">
      <div class="filter-modal-header">
        <h2 id="filterModalTitle<?php echo $cs_suffix; ?>">Filter Options</h2>
        <button type="button" class="filter-modal-close" onclick="closeFilterModal(this)" aria-label="Close">&times;</button>
      </div>
      <div class="divider">
        <strong>Display Columns</strong>
        <div class="column-toggles">
          <label><input type="checkbox" class="column-toggle" data-column="seats" <?php checked($cs_is_default('seats')); ?>> Seats</label>
          <label><input type="checkbox" class="column-toggle" data-column="days" <?php checked($cs_is_default('days')); ?>> Days</label>
          <label><input type="checkbox" class="column-toggle" data-column="time" <?php checked($cs_is_default('time')); ?>> Time</label>
          <label><input type="checkbox" class="column-toggle" data-column="location" <?php checked($cs_is_default('location')); ?>> Location</label>
          <label><input type="checkbox" class="column-toggle" data-column="instructor" <?php checked($cs_is_default('instructor')); ?>> Instructor</label>
          <label><input type="checkbox" class="column-toggle" data-column="class-num" <?php checked($cs_is_default('class-num')); ?>> Class #</label>
          <label><input type="checkbox" class="column-toggle" data-column="enrollment" <?php checked($cs_is_default('enrollment')); ?>> Enrollment</label>
        </div>
      </div>

      <div class="divider">
        <strong>Status</strong>
        <div class="status-filters">
          <label><input type="checkbox" class="status-filter" data-status="open" checked> Open</label>
          <label><input type="checkbox" class="status-filter" data-status="closed" checked> Closed</label>
          <label><input type="checkbox" class="status-filter" data-status="waitlist" checked> Wait List</label>
        </div>
      </div>

      <div class="advButtons">
        <button class="reset-filters" onclick="resetFilters(this)">Reset all filters</button>
        <div>
          <button class="apply-button" onclick="applyFilters(this)">Apply</button>
          <button class="cancel-button" onclick="closeFilterModal(this)">Cancel</button>
        </div>
      </div>
    </div>
  </div>

  <div class="display-key no-print">
    <div id="classCount<?php echo $cs_suffix; ?>" class="class-count" aria-live="polite">Displaying <strong><?php echo count($courses); ?></strong> classes</div>
    <div class="right">
      <span class="open" aria-hidden="true"></span>Open
      <span class="closed" aria-hidden="true"></span>Closed
      <span class="waitlist" aria-hidden="true"></span>Closed w/ Wait List
    </div>
  </div>

  <!-- a11y: uses divs with ARIA table roles instead of <table> elements to avoid "layout table" scanner warnings -->
  <div class="el-table" id="classScheduleTable<?php echo $cs_suffix; ?>" role="table" aria-label="Class Schedule" data-default-columns="<?php echo esc_attr(implode(',', $default_columns)); ?>">
    <div class="el-table__header" role="rowgroup">
      <div class="el-table__header-row" role="row">
        <div class="col-status" role="columnheader"><div class="cell"><span class="screen-reader-text">Status</span></div></div>
        <!-- a11y: inner button elements handle both mouse and keyboard activation natively -->
        <div class="col-course-id is-sortable" role="columnheader"><button type="button" class="cell" onclick="sortClassSchedule(1, this)">Course ID<span class="caret-wrapper"><i class="sort-caret ascending"></i><i class="sort-caret descending"></i></span></button></div>
        <div class="col-title is-sortable" role="columnheader"><button type="button" class="cell" onclick="sortClassSchedule(2, this)">Title<span class="caret-wrapper"><i class="sort-caret ascending"></i><i class="sort-caret descending"></i></span></button></div>
        <div class="col-seats is-sortable<?php echo $cs_hidden_class('seats'); ?>" role="columnheader"><button type="button" class="cell"<?php echo $cs_header_tabindex('seats'); ?> onclick="sortClassSchedule(3, this)">Seats<span class="caret-wrapper"><i class="sort-caret ascending"></i><i class="sort-caret descending"></i></span></button></div>
        <div class="col-days is-sortable<?php echo $cs_hidden_class('days'); ?>" role="columnheader"><button type="button" class="cell"<?php echo $cs_header_tabindex('days'); ?> onclick="sortClassSchedule(4, this)">Days<span class="caret-wrapper"><i class="sort-caret ascending"></i><i class="sort-caret descending"></i></span></button></div>
        <div class="col-time is-sortable<?php echo $cs_hidden_class('time'); ?>" role="columnheader"><button type="button" class="cell"<?php echo $cs_header_tabindex('time'); ?> onclick="sortClassSchedule(5, this)">Time<span class="caret-wrapper"><i class="sort-caret ascending"></i><i class="sort-caret descending"></i></span></button></div>
        <div class="col-location is-sortable<?php echo $cs_hidden_class('location'); ?>" role="columnheader"><button type="button" class="cell"<?php echo $cs_header_tabindex('location'); ?> onclick="sortClassSchedule(6, this)">Location<span class="caret-wrapper"><i class="sort-caret ascending"></i><i class="sort-caret descending"></i></span></button></div>
        <div class="col-instructor is-sortable<?php echo $cs_hidden_class('instructor'); ?>" role="columnheader"><button type="button" class="cell"<?php echo $cs_header_tabindex('instructor'); ?> onclick="sortClassSchedule(7, this)">Instructor<span class="caret-wrapper"><i class="sort-caret ascending"></i><i class="sort-caret descending"></i></span></button></div>
        <div class="col-class-num is-sortable<?php echo $cs_hidden_class('class-num'); ?>" role="columnheader"><button type="button" class="cell"<?php echo $cs_header_tabindex('class-num'); ?> onclick="sortClassSchedule(8, this)">Class #<span class="caret-wrapper"><i class="sort-caret ascending"></i><i class="sort-caret descending"></i></span></button></div>
        <div class="col-enrollment is-sortable<?php echo $cs_hidden_class('enrollment'); ?>" role="columnheader"><button type="button" class="cell"<?php echo $cs_header_tabindex('enrollment'); ?> onclick="sortClassSchedule(9, this)">Enrollment<span class="caret-wrapper"><i class="sort-caret ascending"></i><i class="sort-caret descending"></i></span></button></div>
      </div>
    </div>

    <div class="el-table__body" role="rowgroup">
      <?php foreach ($courses as $course) : ?>
        <?php
          $available        = max(0, $course['enrl_capacity'] - $course['enrl_total']);
          $waitlist_total   = (int) ($course['waitlist_total'] ?? 0);
          $status_text      = strtolower($course['enrl_status']);
          $status_class     = 'open';
          if (strpos($status_text, 'wait') !== false) {
            $status_class = 'waitlist';
          } elseif (strpos($status_text, 'closed') !== false) {
            $status_class = 'closed';
          }
          $is_cancelled     = strtolower(trim($course['meeting_days'] ?? '')) === 'cancelled';
          $course_id        = esc_html($course['subject'] . '-' . $course['catalog_nbr']);
          $course_url       = home_url('/course/' . $current_term . '/' . $course['class_nbr']);
          $instructor_html = '';
          if (!empty($course['instructors']) && is_array($course['instructors'])) {
            $inst_parts = [];
            foreach ($course['instructors'] as $inst) {
              $iname = $inst['name'] ?? '';
              $icruzid = $inst['cruzid'] ?? '';
              if ($iname === '') continue;
              if ($icruzid && $iname !== 'Staff') {
                $inst_parts[] = '<a href="' . esc_url(home_url('/directory/' . $icruzid)) . '">' . esc_html($iname) . '</a>';
              } else {
                $inst_parts[] = esc_html($iname);
              }
            }
            $instructor_html = implode(', ', $inst_parts);
          }
        ?>
        <div class="el-table__row course-row" role="row" data-status="<?php echo esc_attr($status_class); ?>">
          <?php
            $status_label = 'Open';
            if ($status_class === 'closed') $status_label = 'Closed';
            elseif ($status_class === 'waitlist') $status_label = 'Closed with Wait List';
          ?>
          <div class="col-status" role="cell"><div class="cell"><span class="<?php echo esc_attr($status_class); ?>" aria-label="<?php echo esc_attr($status_label); ?>" role="img"></span></div></div>
          <div class="col-course-id" role="cell"><div class="cell"><span><?php echo $course_id; ?></span></div></div>
          <div class="col-title" role="cell"><div class="cell">
            <a href="<?php echo esc_url($course_url); ?>"<?php if ($is_cancelled) echo ' class="cancelled"'; ?>><?php echo esc_html($course['title']); ?></a>
          </div></div>
          <div class="col-seats<?php echo $cs_hidden_class('seats'); ?>" role="cell"><div class="cell">
            <span class="seats"><span class="available"><?php echo esc_html($available); ?> open</span> / <?php echo esc_html($course['enrl_capacity']); ?> total<?php if ($status_class === 'waitlist' && $waitlist_total > 0) : ?><span class="waitlist-total"> <?php echo esc_html($waitlist_total); ?> on wait list</span><?php endif; ?></span>
          </div></div>
          <div class="col-days<?php echo $cs_hidden_class('days'); ?>" role="cell"><div class="cell"><span><?php echo $is_cancelled ? 'Cancelled' : esc_html($course['meeting_days']); ?></span></div></div>
          <div class="col-time<?php echo $cs_hidden_class('time'); ?>" role="cell"><div class="cell"><span><?php echo esc_html($course['start_time'] . ' - ' . $course['end_time']); ?></span></div></div>
          <div class="col-location<?php echo $cs_hidden_class('location'); ?>" role="cell"><div class="cell"><span><?php echo esc_html($course['location']); ?></span></div></div>
          <div class="col-instructor<?php echo $cs_hidden_class('instructor'); ?>" role="cell"><div class="cell"><span><?php echo $instructor_html; ?></span></div></div>
          <div class="col-class-num<?php echo $cs_hidden_class('class-num'); ?>" role="cell"><div class="cell"><span><?php echo esc_html($course['class_nbr']); ?></span></div></div>
          <div class="col-enrollment<?php echo $cs_hidden_class('enrollment'); ?>" role="cell"><div class="cell"><span><?php echo esc_html($course['enrl_total']); ?></span></div></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
