<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * The log of the Nevobo updates. See PLAN-wijzigingen.md, section 6.
 *
 * Every time the matches are imported (with the button on Taken > Wedstrijden, or automatically)
 * one row is saved in the imports table, plus one row per home match that changed.
 * The Nevobo-updates page shows them.
 */

function vtc_taken_imports_table_name() {
	global $wpdb;
	return $wpdb->prefix . 'vtc_taken_imports';
}

function vtc_taken_import_changes_table_name() {
	global $wpdb;
	return $wpdb->prefix . 'vtc_taken_import_changes';
}

/*
 * ------------------------------------------------------------
 * Texts for the log
 * ------------------------------------------------------------
 */

/*
 * A match as one line: 'za 12 dec 10:30, veld 2, VTC Woerden H1 - Taurus H2'.
 * Away matches get the place instead of the field.
 * $match = a match from the database (object) or from Nevobo (array).
 */
function vtc_taken_match_log_text($match) {
	$match = (object) $match;

	$text = vtc_taken_format_date($match->match_date, true);

	$time = vtc_taken_format_time($match->match_date);
	if ($time != '') {
		$text .= ' ' . $time;
	}

	if (!empty($match->is_home) && !empty($match->field)) {
		$text .= ', veld ' . $match->field;
	} elseif (empty($match->is_home) && !empty($match->location)) {
		$text .= ', ' . $match->location;
	}

	return $text . ', ' . $match->home_team . ' - ' . $match->away_team;
}

/*
 * What a change does to the tellen / fluiten tasks of a match, for example
 * 'Tellen Heren 2 verwijderd, Fluiten Dames 1 verwijderd'. Empty when the match has no tasks.
 * Call it BEFORE the tasks are changed or removed.
 *
 * $action = 'verwijderd', 'verplaatst' or 'aangepast'
 */
function vtc_taken_match_tasks_log_text($match_id, $action) {
	$types = vtc_taken_task_types();
	$parts = array();

	foreach (array('tellen', 'fluiten') as $type) {
		$task = vtc_taken_get_match_task($match_id, $type);

		if ($task) {
			$parts[] = $types[$type] . ' ' . get_the_title($task->team_id) . ' ' . $action;
		}
	}

	return implode(', ', $parts);
}

/*
 * One change for the log. $old and $new are the match before and after (null when there is none).
 */
function vtc_taken_import_change($change_type, $match_id, $code, $old, $new, $tasks_text = '') {
	return array(
		'match_id' => intval($match_id),
		'code' => $code,
		'change_type' => $change_type,
		'old_text' => $old ? vtc_taken_match_log_text($old) : '',
		'new_text' => $new ? vtc_taken_match_log_text($new) : '',
		'tasks_text' => $tasks_text,
	);
}

/*
 * ------------------------------------------------------------
 * Saving
 * ------------------------------------------------------------
 */

/*
 * Saves one run with its changes. Returns the id of the run.
 *
 * $by         = 'automatisch' or the name of the user
 * $status     = 'ok', 'fout' or 'overgeslagen'
 * $error      = the error (status 'fout'), a warning (status 'ok'), or ''
 * $changes    = list of changes made with vtc_taken_import_change()
 * $count_away = number of away matches added or changed
 */
function vtc_taken_save_import_run($by, $status, $error, $changes = array(), $count_away = 0) {
	global $wpdb;

	$counts = array('nieuw' => 0, 'gewijzigd' => 0, 'vervallen' => 0, 'verplaatst' => 0);
	foreach ($changes as $change) {
		$counts[$change['change_type']]++;
	}

	$wpdb->insert(vtc_taken_imports_table_name(), array(
		'started_at' => current_time('mysql'),
		'run_by' => substr($by, 0, 100),
		'status' => $status,
		'error' => $error,
		'count_new' => $counts['nieuw'],
		'count_changed' => $counts['gewijzigd'],
		// 'verplaatst' (to another hall) means: not in our hall any more, the same as cancelled for us
		'count_cancelled' => $counts['vervallen'] + $counts['verplaatst'],
		'count_away' => intval($count_away),
	));

	$import_id = $wpdb->insert_id;

	foreach ($changes as $change) {
		$change['import_id'] = $import_id;
		$change['old_text'] = substr($change['old_text'], 0, 255);
		$change['new_text'] = substr($change['new_text'], 0, 255);
		$change['tasks_text'] = substr($change['tasks_text'], 0, 255);

		$wpdb->insert(vtc_taken_import_changes_table_name(), $change);
	}

	return $import_id;
}

/*
 * ------------------------------------------------------------
 * Reading
 * ------------------------------------------------------------
 */

function vtc_taken_get_import_run($id) {
	global $wpdb;
	$table = vtc_taken_imports_table_name();

	return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $id));
}

// The newest run, or null when there never was one
function vtc_taken_get_last_import_run() {
	global $wpdb;
	$table = vtc_taken_imports_table_name();

	return $wpdb->get_row("SELECT * FROM $table ORDER BY id DESC LIMIT 1");
}

// The changes of one run, in the order they were found
function vtc_taken_get_import_changes($import_id) {
	global $wpdb;
	$table = vtc_taken_import_changes_table_name();

	return $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE import_id = %d ORDER BY id ASC", $import_id));
}

/*
 * ------------------------------------------------------------
 * The list on the Nevobo-updates page
 * ------------------------------------------------------------
 */

/*
 * The WHERE part for "only runs with changes". A run that failed, was skipped or has a warning
 * is always shown: that is something to see too.
 */
function vtc_taken_import_runs_where($only_changes) {
	if (!$only_changes) {
		return '1 = 1';
	}

	return "(count_new + count_changed + count_cancelled > 0 OR status != 'ok' OR (error IS NOT NULL AND error != ''))";
}

// One page of runs, newest first
function vtc_taken_get_import_runs($only_changes, $page, $per_page) {
	global $wpdb;
	$table = vtc_taken_imports_table_name();
	$where = vtc_taken_import_runs_where($only_changes);

	return $wpdb->get_results($wpdb->prepare(
		"SELECT * FROM $table WHERE $where ORDER BY id DESC LIMIT %d OFFSET %d",
		$per_page,
		max(0, ($page - 1) * $per_page)
	));
}

function vtc_taken_count_import_runs($only_changes) {
	global $wpdb;
	$table = vtc_taken_imports_table_name();
	$where = vtc_taken_import_runs_where($only_changes);

	return intval($wpdb->get_var("SELECT COUNT(*) FROM $table WHERE $where"));
}

/*
 * The changes of several runs in one query: array(import_id => array(change, change, ...)).
 * Runs without changes are not in it.
 */
function vtc_taken_get_import_changes_for_runs($runs) {
	global $wpdb;
	$table = vtc_taken_import_changes_table_name();

	if (empty($runs)) {
		return array();
	}

	// intval() makes sure only numbers end up in the SQL
	$ids = array();
	foreach ($runs as $run) {
		$ids[] = intval($run->id);
	}

	$rows = $wpdb->get_results("SELECT * FROM $table WHERE import_id IN (" . implode(',', $ids) . ") ORDER BY id ASC");

	$per_run = array();
	foreach ($rows as $row) {
		$per_run[intval($row->import_id)][] = $row;
	}

	return $per_run;
}

/*
 * The number of failed runs since the last run that went fine. 0 when the last run went fine.
 * Used for the red number in the menu.
 */
function vtc_taken_count_failed_import_runs() {
	global $wpdb;
	$table = vtc_taken_imports_table_name();

	$last_ok = intval($wpdb->get_var("SELECT MAX(id) FROM $table WHERE status = 'ok'"));

	return intval($wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE status = 'fout' AND id > %d", $last_ok)));
}

// The newest failed run since the last run that went fine, or null
function vtc_taken_get_last_failed_import_run() {
	global $wpdb;
	$table = vtc_taken_imports_table_name();

	$last_ok = intval($wpdb->get_var("SELECT MAX(id) FROM $table WHERE status = 'ok'"));

	return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE status = 'fout' AND id > %d ORDER BY id DESC LIMIT 1", $last_ok));
}
