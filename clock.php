<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * The clock of the plugin.
 *
 * Every place that means "now" or "today" (which matches are in the past, which changes count,
 * is it Monday, when something was saved) asks these functions instead of the real clock.
 * Normally they give the real time. The tests in the vtc-tests repo use the filter 'vtc_taken_now'
 * to move the clock, for example to "Monday 11 January 2027, 06:00".
 *
 * Not through this clock, on purpose:
 * - the lock of the Nevobo update (it measures how long a run really takes)
 * - planning the WP-Cron events (WP-Cron works with the real time; vtc_taken_next_daily_time()
 *   takes a $now for testing)
 */

// Now, as a DateTime in the time zone of the site
function vtc_taken_now() {
	$now = apply_filters('vtc_taken_now', new DateTime('now', wp_timezone()));

	// A copy, so a caller that changes it (modify, setTime) does not change the clock
	return clone $now;
}

/*
 * Now as a database value in site time, '2026-12-15 20:30:00'. The same as current_time('mysql').
 * $offset_seconds moves it: -YEAR_IN_SECONDS is a year ago.
 */
function vtc_taken_now_mysql($offset_seconds = 0) {
	return wp_date('Y-m-d H:i:s', vtc_taken_now()->getTimestamp() + $offset_seconds);
}

// Today in site time, '2026-12-15'
function vtc_taken_today() {
	return vtc_taken_now()->format('Y-m-d');
}
