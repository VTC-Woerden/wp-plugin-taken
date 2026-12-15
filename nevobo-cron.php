<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * The daily Nevobo update. See PLAN-wijzigingen.md, section 6.
 *
 * Every day at 05:45 (site time zone) the matches are imported from Nevobo, the same import as the
 * button on Taken > Wedstrijden. 05:45 is just before the change emails are put in the queue (06:00),
 * so a match that Nevobo moved during the night reaches the team the same morning.
 *
 * Why a single event and not a WP-Cron 'daily' event: 'daily' repeats every 24 hours, so after the
 * change to summer or winter time it would run at 04:45 or 06:45. Each run plans the next one at the
 * next 05:45 site time instead, so it stays at 05:45 all year.
 */

define('VTC_TAKEN_NEVOBO_TIME', '05:45');

// How long the lock holds when an update crashes halfway (normally it is removed right after the update)
define('VTC_TAKEN_NEVOBO_LOCK_SECONDS', 10 * MINUTE_IN_SECONDS);

// True when "Nevobo elke dag automatisch bijwerken" is on. On until someone switches it off:
// the update itself sends no emails.
function vtc_taken_nevobo_auto_enabled() {
	return (bool) get_option('vtc_taken_nevobo_auto', 1);
}

/*
 * ------------------------------------------------------------
 * Running an update (automatic or with the button)
 * ------------------------------------------------------------
 */

/*
 * Imports the matches, unless another update is running right now. Used by the cron and the button.
 *
 * $by = 'automatisch' or the name of the user
 *
 * Returns the same as vtc_taken_import_matches(): array('error' => '', 'messages' => array(...)).
 * When another update is running, it does nothing, saves the run as 'overgeslagen' and returns an error.
 */
function vtc_taken_run_nevobo_import($by) {
	if (!vtc_taken_get_nevobo_lock()) {
		$error = 'Er liep al een update van Nevobo. Probeer het over een paar minuten opnieuw.';
		vtc_taken_save_import_run($by, 'overgeslagen', $error);

		return array('error' => $error, 'messages' => array());
	}

	$result = vtc_taken_import_matches($by);

	vtc_taken_release_nevobo_lock();

	return $result;
}

/*
 * The lock is an option. add_option() only adds it when it does not exist yet, and the database
 * makes sure only one of two updates at the same moment gets it.
 * Returns true when we got the lock.
 */
function vtc_taken_get_nevobo_lock() {
	// A lock that is older than 10 minutes is from an update that crashed: remove it
	$since = get_option('vtc_taken_nevobo_lock');
	if ($since && time() - intval($since) > VTC_TAKEN_NEVOBO_LOCK_SECONDS) {
		delete_option('vtc_taken_nevobo_lock');
	}

	return add_option('vtc_taken_nevobo_lock', time(), '', false);
}

function vtc_taken_release_nevobo_lock() {
	delete_option('vtc_taken_nevobo_lock');
}

/*
 * ------------------------------------------------------------
 * The cron event
 * ------------------------------------------------------------
 */

// The next 05:45 in the site time zone, as a timestamp. $now: see vtc_taken_next_daily_time().
function vtc_taken_next_nevobo_time($now = null) {
	return vtc_taken_next_daily_time(VTC_TAKEN_NEVOBO_TIME, $now);
}

/*
 * The next time this clock time ('05:45') comes, in the site time zone, as a timestamp.
 * Always later than $now. Also the 05:45 on the clock on the days summer or winter time starts.
 * Used for the Nevobo update and for the morning run of the weekbericht and change emails.
 *
 * $now is only for testing: a DateTime to use instead of the current time.
 */
function vtc_taken_next_daily_time($clock_time, $now = null) {
	if (!$now instanceof DateTime) {
		$now = new DateTime('now', wp_timezone());
	}

	list($hour, $minute) = explode(':', $clock_time);

	$next = clone $now;
	$next->setTime(intval($hour), intval($minute), 0);

	if ($next <= $now) {
		$next->modify('+1 day');
		// modify() keeps the time on the clock (05:45), also on the day the clock changes
		$next->setTime(intval($hour), intval($minute), 0);
	}

	return $next->getTimestamp();
}

/*
 * Plans the next run, when none is planned. Runs on every page load (cheap: one lookup), so the event
 * also exists after a plugin update, and comes back when a run was missed.
 */
function vtc_taken_schedule_nevobo_import() {
	if (wp_next_scheduled('vtc_taken_nevobo_import')) {
		return;
	}

	wp_schedule_single_event(vtc_taken_next_nevobo_time(), 'vtc_taken_nevobo_import');
}

add_action('init', 'vtc_taken_schedule_nevobo_import');

/*
 * Runs every day at 05:45. Returns what it did, so it can be tested: 'off' or 'ran'.
 * The event keeps running when the setting is off; it then only cleans up the log.
 */
function vtc_taken_nevobo_daily() {
	// Plan tomorrow first, so a crash in the import does not stop the next runs
	wp_schedule_single_event(vtc_taken_next_nevobo_time(), 'vtc_taken_nevobo_import');

	vtc_taken_clean_import_log();

	if (!vtc_taken_nevobo_auto_enabled()) {
		return 'off';
	}

	vtc_taken_run_nevobo_import('automatisch');

	return 'ran';
}

// WP-Cron calls the hook with no arguments
function vtc_taken_cron_nevobo_import() {
	vtc_taken_nevobo_daily();
}

add_action('vtc_taken_nevobo_import', 'vtc_taken_cron_nevobo_import');

// Removes the planned event (when the plugin is deactivated)
function vtc_taken_unschedule_nevobo_import() {
	wp_clear_scheduled_hook('vtc_taken_nevobo_import');
}

/*
 * ------------------------------------------------------------
 * Cleaning up
 * ------------------------------------------------------------
 */

// Removes runs (and their changes) older than a year
function vtc_taken_clean_import_log() {
	global $wpdb;
	$imports = vtc_taken_imports_table_name();
	$changes = vtc_taken_import_changes_table_name();

	$before = date('Y-m-d H:i:s', strtotime(current_time('mysql')) - YEAR_IN_SECONDS);

	$wpdb->query($wpdb->prepare(
		"DELETE c FROM $changes c JOIN $imports i ON i.id = c.import_id WHERE i.started_at < %s",
		$before
	));
	$wpdb->query($wpdb->prepare("DELETE FROM $imports WHERE started_at < %s", $before));
}
