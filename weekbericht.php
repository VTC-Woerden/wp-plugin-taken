<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * The weekbericht: every Monday each team gets one email with all its tasks of that week.
 * See PLAN-weekbericht.md.
 *
 * This file turns the tasks of a week into the text of the message.
 * The sending itself is done by the VTC Communicatie plugin (template 'weektaken').
 */

// The key of the template in Communicatie > Templates
define('VTC_TAKEN_WEEK_TEMPLATE', 'weektaken');

/*
 * ------------------------------------------------------------
 * The week
 * ------------------------------------------------------------
 */

/*
 * Monday and Sunday of a week, as 'Y-m-d'. The weeks are ISO weeks (Monday to Sunday),
 * the same week numbers as on the weekschema screen.
 * Returns array('start' => '2026-12-07', 'end' => '2026-12-13').
 */
function vtc_taken_week_range($year, $week) {
	$monday = new DateTime('now', wp_timezone());
	$monday->setISODate(intval($year), intval($week), 1);

	$sunday = clone $monday;
	$sunday->modify('+6 days');

	return array(
		'start' => $monday->format('Y-m-d'),
		'end' => $sunday->format('Y-m-d'),
	);
}

// The year and week number of today (site time zone): array('year' => 2026, 'week' => 50)
function vtc_taken_current_week() {
	$today = new DateTime('now', wp_timezone());

	// 'o' is the year the ISO week belongs to: 1 January can still be in week 53 of the year before
	return array(
		'year' => intval($today->format('o')),
		'week' => intval($today->format('W')),
	);
}

// '7 t/m 13 december', or '28 december t/m 3 januari' when the week crosses a month
function vtc_taken_week_period_text($year, $week) {
	$range = vtc_taken_week_range($year, $week);
	$months = array('januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december');

	$start = date_create($range['start']);
	$end = date_create($range['end']);

	$start_text = $start->format('j');
	if ($start->format('n') != $end->format('n')) {
		$start_text .= ' ' . $months[$start->format('n') - 1];
	}

	return $start_text . ' t/m ' . $end->format('j') . ' ' . $months[$end->format('n') - 1];
}

/*
 * ------------------------------------------------------------
 * The tasks
 * ------------------------------------------------------------
 */

/*
 * All tasks of a week, per team: array(team_id => array(task, task, ...)).
 * Only teams with at least one task are in it. Tasks without a date are left out.
 * The tasks are sorted by date and time.
 */
function vtc_taken_get_week_tasks_per_team($year, $week) {
	global $wpdb;
	$table = vtc_taken_table_name();
	$range = vtc_taken_week_range($year, $week);

	$tasks = $wpdb->get_results($wpdb->prepare(
		"SELECT * FROM $table WHERE task_date BETWEEN %s AND %s ORDER BY task_date ASC, end_time ASC, id ASC",
		$range['start'] . ' 00:00:00',
		$range['end'] . ' 23:59:59'
	));

	$per_team = array();
	foreach ($tasks as $task) {
		$per_team[intval($task->team_id)][] = $task;
	}

	return $per_team;
}

/*
 * ------------------------------------------------------------
 * The text
 * ------------------------------------------------------------
 */

/*
 * The task list as plain text, one block per day:
 *
 *   Zaterdag 12 december
 *   - 09:00 Tellen: VTC Woerden H1 - Taurus H2 (veld 2)
 *   - 14:00 - 17:00 Bardienst
 *
 * $tasks = the tasks of one team, sorted by date (from vtc_taken_get_week_tasks_per_team).
 */
function vtc_taken_week_tasks_text($tasks) {
	$blocks = array();

	foreach ($tasks as $task) {
		$day = vtc_taken_week_day_title($task->task_date);
		$blocks[$day][] = vtc_taken_week_task_line($task);
	}

	$text = array();
	foreach ($blocks as $day => $lines) {
		$text[] = $day . "\n" . implode("\n", $lines);
	}

	// An empty line between the days
	return implode("\n\n", $text);
}

// 'Zaterdag 12 december' (without the year: it is always this week)
function vtc_taken_week_day_title($task_date) {
	$text = vtc_taken_format_date($task_date);

	// vtc_taken_format_date gives 'zaterdag 12 december 2026': remove the year, capital first letter
	$text = preg_replace('/ \d{4}$/', '', $text);

	return ucfirst($text);
}

/*
 * One task as a line:
 * - tellen / fluiten: '- 09:00 Tellen: VTC Woerden H1 - Taurus H2 (veld 2, tweede scheidsrechter)'
 * - bardienst:        '- 14:00 - 17:00 Bardienst'
 * - algemeen:         '- 11:00 Zaal opruimen' with the description on the next line
 */
function vtc_taken_week_task_line($task) {
	$types = vtc_taken_task_types();
	$type = isset($types[$task->task_type]) ? $types[$task->task_type] : $task->task_type;
	$time = vtc_taken_format_time_range($task);
	$description = trim((string) $task->description);

	$line = '- ' . ($time != '' ? $time . ' ' : '');

	if ($task->task_type == 'tellen' || $task->task_type == 'fluiten') {
		$line .= $type . ': ' . $task->title;

		// The description of a match task is 'Veld 2' and maybe 'Tweede scheidsrechter', each on a line
		if ($description != '') {
			$parts = array_map('lcfirst', array_filter(array_map('trim', explode("\n", $description))));
			$line .= ' (' . implode(', ', $parts) . ')';
		}

		return $line;
	}

	if ($task->task_type == 'bardienst') {
		$line .= $type;

		// A bar shift has a title too; only show it when it says more than 'Bardienst'
		if ($task->title != '' && strtolower($task->title) != 'bardienst') {
			$line .= ': ' . $task->title;
		}
	} else {
		$line .= $task->title;
	}

	// Algemeen and bardienst: the description on the next line(s), indented
	if ($description != '') {
		foreach (explode("\n", $description) as $description_line) {
			if (trim($description_line) != '') {
				$line .= "\n  " . trim($description_line);
			}
		}
	}

	return $line;
}

/*
 * ------------------------------------------------------------
 * The data for the message
 * ------------------------------------------------------------
 */

/*
 * Everything the template 'weektaken' can use, for one team. Passed to vtc_comm_queue().
 * {{team}}, {{groep}}, {{naam}} and {{email}} are filled in by Communicatie itself.
 */
function vtc_taken_week_message_data($team_id, $tasks, $year, $week) {
	return array(
		'inhoud' => vtc_taken_week_tasks_text($tasks),
		'week' => $week,
		'periode' => vtc_taken_week_period_text($year, $week),
		'aantal' => count($tasks),
		'link' => vtc_taken_team_page_url($team_id),
	);
}

/*
 * The team page with all tasks of the team, for example https://vtcwoerden.nl/teams/?team=heren-1
 * (the page with the [vtc_taken] shortcode, which reads ?team=).
 */
function vtc_taken_team_page_url($team_id) {
	$team = get_post($team_id);

	if (!$team) {
		return home_url('/');
	}

	return add_query_arg('team', $team->post_name, home_url('/teams/'));
}

/*
 * ------------------------------------------------------------
 * Sending through the VTC Communicatie plugin
 * ------------------------------------------------------------
 */

// True when the Communicatie plugin is active (its public functions are in its api.php)
function vtc_taken_comm_available() {
	return defined('VTC_COMM_API_VERSION') && VTC_COMM_API_VERSION >= 1;
}

// True when Communicatie can show a preview and send a test (its public functions of version 2)
function vtc_taken_comm_can_test() {
	return defined('VTC_COMM_API_VERSION') && VTC_COMM_API_VERSION >= 2;
}

/*
 * The data of the weekbericht for one team, as it would be passed to vtc_comm_queue().
 * Null when the team has no tasks in this week.
 */
function vtc_taken_week_team_data($year, $week, $team_id) {
	$per_team = vtc_taken_get_week_tasks_per_team($year, $week);
	$team_id = intval($team_id);

	if (empty($per_team[$team_id])) {
		return null;
	}

	return vtc_taken_week_message_data($team_id, $per_team[$team_id], $year, $week);
}

/*
 * Sends the weekbericht of one team right now to one address, as a test.
 * The team gets nothing, and it is not saved in the log, so the Monday run still sends this week.
 * Returns true or a WP_Error.
 */
function vtc_taken_send_week_test($year, $week, $team_id, $email_address) {
	if (!vtc_taken_comm_can_test()) {
		return new WP_Error('vtc_taken_comm', 'De plugin VTC Communicatie is niet actief of te oud om een test te versturen.');
	}

	$data = vtc_taken_week_team_data($year, $week, $team_id);
	if ($data === null) {
		return new WP_Error('vtc_taken_week', 'Dit team heeft geen taken in deze week.');
	}

	return vtc_comm_send_test(VTC_TAKEN_WEEK_TEMPLATE, 'team:' . intval($team_id), $data, $email_address);
}

/*
 * Every team with tasks in this week, with who would get the message. For the Weekbericht page.
 * Returns a list of arrays, sorted by team name:
 *   array(
 *       'team_id' => 14,
 *       'team'    => 'Heren 1',
 *       'tasks'   => array(task, ...),
 *       'check'   => from vtc_comm_check_recipient(): 'name', 'count', 'ok', 'problem'
 *                    (null when Communicatie is not active)
 *   )
 */
function vtc_taken_week_overview($year, $week) {
	$rows = array();

	foreach (vtc_taken_get_week_tasks_per_team($year, $week) as $team_id => $tasks) {
		$check = null;
		if (vtc_taken_comm_available()) {
			$check = vtc_comm_check_recipient('team:' . $team_id);
			if (is_wp_error($check)) {
				$check = array('name' => '', 'count' => 0, 'ok' => false, 'problem' => $check->get_error_message());
			}
		}

		$rows[] = array(
			'team_id' => $team_id,
			'team' => get_the_title($team_id),
			'tasks' => $tasks,
			'check' => $check,
		);
	}

	usort($rows, 'vtc_taken_compare_team_rows');

	return $rows;
}

function vtc_taken_compare_team_rows($a, $b) {
	return strnatcasecmp($a['team'], $b['team']);
}

/*
 * Puts the weekbericht of these teams in the Communicatie queue. It goes out at the next 08:00.
 *
 * $team_ids = the teams to send to (only teams with tasks in this week are used)
 * $by       = who did it: 'automatisch' or the name of the user
 *
 * Teams that would reach nobody (no linked group, group without members) are skipped.
 * The result is saved in the log (see vtc_taken_week_log) and returned:
 *   array('sent' => array('Heren 1', ...), 'skipped' => array('Dames 1' => 'reason', ...), 'error' => '')
 */
function vtc_taken_queue_week($year, $week, $team_ids, $by) {
	$result = array('sent' => array(), 'skipped' => array(), 'error' => '');

	if (!vtc_taken_comm_available()) {
		$result['error'] = 'De plugin VTC Communicatie is niet actief.';
		return $result;
	}

	$team_ids = array_map('intval', (array) $team_ids);

	foreach (vtc_taken_week_overview($year, $week) as $row) {
		if (!in_array($row['team_id'], $team_ids, true)) {
			continue;
		}

		if (!$row['check']['ok']) {
			$result['skipped'][$row['team']] = $row['check']['problem'];
			continue;
		}

		$data = vtc_taken_week_message_data($row['team_id'], $row['tasks'], $year, $week);
		$queued = vtc_comm_queue(VTC_TAKEN_WEEK_TEMPLATE, 'team:' . $row['team_id'], $data, 'taken');

		if (is_wp_error($queued)) {
			$result['skipped'][$row['team']] = $queued->get_error_message();
		} else {
			$result['sent'][] = $row['team'];
		}
	}

	vtc_taken_add_to_week_log($year, $week, $by, $result);

	return $result;
}

/*
 * ------------------------------------------------------------
 * The log: which weeks were sent, when and by whom
 * ------------------------------------------------------------
 *
 * Saved in the option 'vtc_taken_weekbericht_log':
 *   array('2026-W50' => array(
 *       array('time' => '2026-12-07 06:00:00', 'by' => 'automatisch', 'sent' => array(...), 'skipped' => array(...)),
 *   ))
 * Only the last 20 weeks are kept.
 */

// '2026-W50'
function vtc_taken_week_key($year, $week) {
	return sprintf('%04d-W%02d', $year, $week);
}

// The log entries of one week, oldest first. Empty when it was never sent.
function vtc_taken_week_log($year, $week) {
	$log = get_option('vtc_taken_weekbericht_log', array());
	$key = vtc_taken_week_key($year, $week);

	return isset($log[$key]) ? $log[$key] : array();
}

function vtc_taken_add_to_week_log($year, $week, $by, $result) {
	$log = get_option('vtc_taken_weekbericht_log', array());
	if (!is_array($log)) {
		$log = array();
	}

	$log[vtc_taken_week_key($year, $week)][] = array(
		'time' => current_time('mysql'),
		'by' => $by,
		'sent' => $result['sent'],
		'skipped' => $result['skipped'],
	);

	// Keep the newest 20 weeks. The keys sort correctly as text ('2026-W09' before '2026-W10').
	ksort($log);
	$log = array_slice($log, -20, null, true);

	update_option('vtc_taken_weekbericht_log', $log, false);
}

/*
 * ------------------------------------------------------------
 * Automatic: every morning at 06:00
 * ------------------------------------------------------------
 *
 * A WP-Cron event every day at 06:00 (site time zone), after the Nevobo update of 05:45.
 * It does two things, in this order, so Communicatie sends both at 08:00:
 * 1. the weekbericht (only on Monday, see below)
 * 2. the change emails (every day, see vtc_taken_queue_changes in wijzigingen.php)
 *
 * Like the Nevobo update it is a single event that plans the next one at the next 06:00 site time,
 * so it stays at 06:00 after summer and winter time (a WP 'daily' event would move to 05:00 or 07:00,
 * and 05:00 is before the Nevobo update).
 *
 * The weekbericht: on Monday it puts the weekbericht of that week in the queue. It does nothing when:
 * - the setting "Weekbericht automatisch versturen" is off (Taken > Instellingen),
 * - today is not Monday,
 * - this week is already in the log (sent automatically or by hand), so nobody gets it twice.
 *
 * Why daily and not weekly: see PLAN-weekbericht.md.
 */

// The time of the daily check. Must be before the send time of Communicatie (08:00).
define('VTC_TAKEN_WEEK_CHECK_TIME', '06:00');

// True when "Weekbericht automatisch versturen" is on. Off until someone switches it on.
function vtc_taken_weekbericht_auto_enabled() {
	return (bool) get_option('vtc_taken_weekbericht_auto', 0);
}

/*
 * Runs every day at about 06:00. Returns what it did, so it can be tested:
 * 'off', 'not-monday', 'already-sent', 'no-communicatie' or 'sent'.
 *
 * $now is only for testing: a DateTime to use instead of the current time.
 */
function vtc_taken_weekly_check($now = null) {
	if (!vtc_taken_weekbericht_auto_enabled()) {
		return 'off';
	}

	if (!$now instanceof DateTime) {
		$now = new DateTime('now', wp_timezone());
	}

	// 'N' = day of the week, 1 = Monday
	if ($now->format('N') != 1) {
		return 'not-monday';
	}

	$year = intval($now->format('o'));
	$week = intval($now->format('W'));

	if (!empty(vtc_taken_week_log($year, $week))) {
		return 'already-sent';
	}

	if (!vtc_taken_comm_available()) {
		return 'no-communicatie';
	}

	// All teams with tasks this week. Teams that reach nobody are skipped and noted in the log.
	$team_ids = array_keys(vtc_taken_get_week_tasks_per_team($year, $week));
	vtc_taken_queue_week($year, $week, $team_ids, 'automatisch');

	return 'sent';
}

// The morning run. WP-Cron calls the hook with no arguments.
function vtc_taken_cron_weekly_check() {
	// Plan tomorrow first, so a crash below does not stop the next runs
	wp_schedule_single_event(vtc_taken_next_daily_time(VTC_TAKEN_WEEK_CHECK_TIME), 'vtc_taken_weekly_check');

	// The weekbericht first: on Monday the change emails leave out what it already shows
	vtc_taken_weekly_check();
	vtc_taken_queue_changes();
	vtc_taken_clean_changes();
}

add_action('vtc_taken_weekly_check', 'vtc_taken_cron_weekly_check');

/*
 * Plans the next run, when none is planned. Runs on every page load (cheap: one lookup),
 * so the event also exists after a plugin update, without deactivating and activating.
 */
function vtc_taken_schedule_weekly_check() {
	// Earlier versions planned a repeating 'daily' event. Replace it by the single event.
	$event = wp_get_scheduled_event('vtc_taken_weekly_check');
	if ($event && $event->schedule) {
		wp_clear_scheduled_hook('vtc_taken_weekly_check');
		$event = false;
	}

	if ($event) {
		return;
	}

	wp_schedule_single_event(vtc_taken_next_daily_time(VTC_TAKEN_WEEK_CHECK_TIME), 'vtc_taken_weekly_check');
}

add_action('init', 'vtc_taken_schedule_weekly_check');

// Removes the daily event (when the plugin is deactivated)
function vtc_taken_unschedule_weekly_check() {
	wp_clear_scheduled_hook('vtc_taken_weekly_check');
}
