<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * The change emails. See PLAN-wijzigingen.md.
 *
 * When a task changes in a season (half year) that is marked "klaar", the change is saved here.
 * Later (step 2 and on) the changes of a team are combined into one email.
 *
 * This file only records. The three functions that write tasks (vtc_taken_add_task,
 * vtc_taken_update_task and vtc_taken_delete_task in database.php) call it, so every change
 * is caught: by hand, by assigning tellen / fluiten, and by the Nevobo update.
 */

// The key of the template in Communicatie > Templates
define('VTC_TAKEN_CHANGE_TEMPLATE', 'takenwijziging');

function vtc_taken_changes_table_name() {
	global $wpdb;
	return $wpdb->prefix . 'vtc_taken_changes';
}

/*
 * ------------------------------------------------------------
 * The seasons that are klaar
 * ------------------------------------------------------------
 *
 * Saved in the option 'vtc_taken_seasons_klaar': array('2026-2', '2027-1').
 * A season is half a year, the same as on the Wedstrijden page (see vtc_taken_season_of_date).
 */

function vtc_taken_get_klaar_seasons() {
	$seasons = get_option('vtc_taken_seasons_klaar', array());

	return is_array($seasons) ? $seasons : array();
}

function vtc_taken_season_is_klaar($season) {
	return in_array($season, vtc_taken_get_klaar_seasons(), true);
}

// Marks a season as klaar ($klaar = true) or not klaar any more ($klaar = false)
function vtc_taken_set_season_klaar($season, $klaar) {
	$seasons = array_diff(vtc_taken_get_klaar_seasons(), array($season));

	if ($klaar) {
		$seasons[] = $season;
	}

	sort($seasons);
	update_option('vtc_taken_seasons_klaar', array_values($seasons));
}

// The half year after this one: '2026-2' gives '2027-1', '2027-1' gives '2027-2'
function vtc_taken_next_season($season) {
	$parts = explode('-', $season);
	$year = intval($parts[0]);

	if (isset($parts[1]) && $parts[1] == '1') {
		return $year . '-2';
	}

	return ($year + 1) . '-1';
}

/*
 * The seasons to show on the Instellingen page: this one, the next one, and every later
 * season that already has tasks. Oldest first, for example array('2026-2', '2027-1').
 */
function vtc_taken_change_seasons() {
	global $wpdb;
	$table = vtc_taken_table_name();

	$current = vtc_taken_current_season();
	$seasons = array($current, vtc_taken_next_season($current));

	$dates = $wpdb->get_col($wpdb->prepare(
		"SELECT DISTINCT DATE_FORMAT(task_date, '%%Y-%%m-01') FROM $table WHERE task_date >= %s",
		current_time('Y-m-d') . ' 00:00:00'
	));

	foreach ($dates as $date) {
		$seasons[] = vtc_taken_season_of_date($date);
	}

	$seasons = array_unique($seasons);
	sort($seasons);

	return $seasons;
}

/*
 * True when a change to a task on this date must be reported:
 * the task has a date, the date is today or later, and its season is klaar.
 */
function vtc_taken_change_counts($task_date) {
	if (empty($task_date)) {
		return false;
	}

	if ($task_date < current_time('Y-m-d') . ' 00:00:00') {
		return false;
	}

	return vtc_taken_season_is_klaar(vtc_taken_season_of_date($task_date));
}

/*
 * ------------------------------------------------------------
 * Recording
 * ------------------------------------------------------------
 */

// Called by vtc_taken_add_task() after the task is saved
function vtc_taken_record_task_added($task) {
	if ($task && vtc_taken_change_counts($task->task_date)) {
		vtc_taken_save_change('nieuw', $task->team_id, null, $task);
	}
}

// Called by vtc_taken_delete_task() with the task as it was before it was deleted
function vtc_taken_record_task_deleted($task) {
	if ($task && vtc_taken_change_counts($task->task_date)) {
		vtc_taken_save_change('verwijderd', $task->team_id, $task, null);
	}
}

/*
 * Called by vtc_taken_update_task() with the task before and after the change.
 *
 * Seen from the team: a task that moves into a season that is klaar is new for them, and a task
 * that moves out of it (to the past, or to a season that is not klaar) is gone for them.
 * A task that moves to another team is gone for the old team and new for the new team.
 */
function vtc_taken_record_task_updated($old, $new) {
	if (!$old || !$new || !vtc_taken_task_really_changed($old, $new)) {
		return;
	}

	$old_counts = vtc_taken_change_counts($old->task_date);
	$new_counts = vtc_taken_change_counts($new->task_date);

	if ($old->team_id != $new->team_id) {
		if ($old_counts) {
			vtc_taken_save_change('verwijderd', $old->team_id, $old, null);
		}
		if ($new_counts) {
			vtc_taken_save_change('nieuw', $new->team_id, null, $new);
		}
		return;
	}

	if ($old_counts && $new_counts) {
		vtc_taken_save_change('gewijzigd', $new->team_id, $old, $new);
	} elseif ($new_counts) {
		vtc_taken_save_change('nieuw', $new->team_id, null, $new);
	} elseif ($old_counts) {
		vtc_taken_save_change('verwijderd', $old->team_id, $old, null);
	}
}

/*
 * True when something the team sees has changed. Saving a task without changing it
 * (for example the Wedstrijden page saves every match at once) is not a change.
 */
function vtc_taken_task_really_changed($old, $new) {
	foreach (array('team_id', 'title', 'description', 'task_date', 'end_time', 'task_type') as $field) {
		if ((string) $old->$field !== (string) $new->$field) {
			return true;
		}
	}

	return false;
}

/*
 * Saves one change. $old and $new are the task before and after (null when there is none).
 */
function vtc_taken_save_change($change_type, $team_id, $old, $new) {
	global $wpdb;

	// For sorting and for the Monday rule: the new date, or the old one when the task is gone
	$task = $new ? $new : $old;

	$wpdb->insert(vtc_taken_changes_table_name(), array(
		'task_id' => intval($task->id),
		'team_id' => intval($team_id),
		'change_type' => $change_type,
		'old_line' => $old ? vtc_taken_change_task_line($old) : '',
		'new_line' => $new ? vtc_taken_change_task_line($new) : '',
		'task_date' => $task->task_date,
		'created_at' => current_time('mysql'),
	));
}

/*
 * A task as one line for the email, with the day in front:
 * 'Zaterdag 12 december 09:00 Tellen: VTC Woerden H1 - Taurus H2 (veld 2)'.
 * Uses the same format as the weekbericht (see vtc_taken_week_task_line).
 */
function vtc_taken_change_task_line($task) {
	// vtc_taken_week_task_line() starts with '- '
	$line = substr(vtc_taken_week_task_line($task), 2);

	if (!empty($task->task_date)) {
		$line = vtc_taken_week_day_title($task->task_date) . ' ' . $line;
	}

	return $line;
}

/*
 * ------------------------------------------------------------
 * Reading
 * ------------------------------------------------------------
 */

// The open changes per team: array(team_id => array(row, row, ...)), oldest first
function vtc_taken_get_open_changes_per_team() {
	$per_team = array();

	foreach (vtc_taken_get_open_changes() as $row) {
		$per_team[intval($row->team_id)][] = $row;
	}

	return $per_team;
}

// The changes that are not in the queue yet, oldest first. $team_id = 0 for all teams.
function vtc_taken_get_open_changes($team_id = 0) {
	global $wpdb;
	$table = vtc_taken_changes_table_name();

	if ($team_id) {
		return $wpdb->get_results($wpdb->prepare(
			"SELECT * FROM $table WHERE queued_at IS NULL AND skipped = '' AND team_id = %d ORDER BY id ASC",
			$team_id
		));
	}

	return $wpdb->get_results("SELECT * FROM $table WHERE queued_at IS NULL AND skipped = '' ORDER BY id ASC");
}

/*
 * ------------------------------------------------------------
 * Combining the changes of one team
 * ------------------------------------------------------------
 *
 * The email shows the difference between the last email and now, not every step in between.
 * So all rows of one task are combined: the line before the first change against the line after
 * the last change.
 *
 *   added, later removed             -> nothing (before and after are both empty)
 *   added, later changed             -> nieuw, with the newest line
 *   changed several times            -> gewijzigd, from the first old line to the newest line
 *   changed, and changed back        -> nothing (before and after are the same)
 *   changed, later removed           -> verwijderd, with the line from before the first change
 */

/*
 * $rows = the open changes of ONE team, oldest first (from vtc_taken_get_open_changes).
 *
 * Returns a list, sorted by the date of the task:
 *   array(
 *       'type'      => 'nieuw', 'gewijzigd' or 'verwijderd',
 *       'old_line'  => the line before ('' for nieuw),
 *       'new_line'  => the line after ('' for verwijderd),
 *       'task_date' => the new date (the old one for verwijderd), for sorting and the Monday rule,
 *       'row_ids'   => the ids of the rows that were combined into this line,
 *   )
 * Tasks whose changes cancel each other out are not in it.
 */
function vtc_taken_combine_changes($rows) {
	// The rows per task, in the order they happened
	$per_task = array();
	foreach ($rows as $row) {
		$per_task[intval($row->task_id)][] = $row;
	}

	$combined = array();

	foreach ($per_task as $task_rows) {
		$first = $task_rows[0];
		$last = $task_rows[count($task_rows) - 1];

		$before = (string) $first->old_line;
		$after = (string) $last->new_line;

		if ($before == $after) {
			// Both empty (added and removed again), or changed back to how it was
			continue;
		}

		if ($before == '') {
			$type = 'nieuw';
		} elseif ($after == '') {
			$type = 'verwijderd';
		} else {
			$type = 'gewijzigd';
		}

		$row_ids = array();
		foreach ($task_rows as $row) {
			$row_ids[] = intval($row->id);
		}

		$combined[] = array(
			'type' => $type,
			'old_line' => $before,
			'new_line' => $after,
			'task_date' => (string) $last->task_date,
			'row_ids' => $row_ids,
		);
	}

	usort($combined, 'vtc_taken_compare_changes');

	return $combined;
}

function vtc_taken_compare_changes($a, $b) {
	return strcmp($a['task_date'], $b['task_date']);
}

/*
 * ------------------------------------------------------------
 * The text of the email
 * ------------------------------------------------------------
 */

/*
 * The combined changes as plain text, in three groups. A group without lines is left out.
 *
 *   Nieuw
 *   - Zaterdag 12 december 09:00 Tellen: VTC Woerden H1 - Taurus H2 (veld 2)
 *
 *   Gewijzigd
 *   - Zaterdag 19 december 14:00 - 17:00 Bardienst
 *     was: Zaterdag 12 december 14:00 - 17:00 Bardienst
 *
 *   Vervallen
 *   - Zondag 13 december 11:00 Zaal opruimen na toernooi
 */
function vtc_taken_changes_text($combined) {
	$groups = array(
		'nieuw' => array('title' => 'Nieuw', 'lines' => array()),
		'gewijzigd' => array('title' => 'Gewijzigd', 'lines' => array()),
		'verwijderd' => array('title' => 'Vervallen', 'lines' => array()),
	);

	foreach ($combined as $change) {
		if ($change['type'] == 'nieuw') {
			$line = '- ' . $change['new_line'];
		} elseif ($change['type'] == 'verwijderd') {
			$line = '- ' . $change['old_line'];
		} else {
			// The old line under the new one. A description on its own line moves along with it.
			$line = '- ' . $change['new_line'] . "\n  was: " . str_replace("\n", "\n  ", $change['old_line']);
		}

		$groups[$change['type']]['lines'][] = $line;
	}

	$text = array();
	foreach ($groups as $group) {
		if (!empty($group['lines'])) {
			$text[] = $group['title'] . "\n" . implode("\n", $group['lines']);
		}
	}

	// An empty line between the groups
	return implode("\n\n", $text);
}

/*
 * Everything the template 'takenwijziging' (VTC_TAKEN_CHANGE_TEMPLATE) can use, for one team. Passed to vtc_comm_queue().
 * {{team}}, {{groep}}, {{naam}} and {{email}} are filled in by Communicatie itself.
 */
function vtc_taken_change_message_data($team_id, $combined) {
	return array(
		'inhoud' => vtc_taken_changes_text($combined),
		'aantal' => count($combined),
		'link' => vtc_taken_team_page_url($team_id),
	);
}

/*
 * ------------------------------------------------------------
 * Handled changes
 * ------------------------------------------------------------
 *
 * A change is handled when it was put in the queue, or was not sent on purpose.
 * Both set queued_at (the moment it was handled); 'skipped' says why it was not sent, or is '' when it was.
 * All rows of one team with the same queued_at belong to one email.
 */

/*
 * Marks the open changes of one team as handled without sending them.
 * $reason, for example 'handmatig' (the button Niet versturen) or 'weekbericht'.
 * Returns the number of rows.
 */
function vtc_taken_skip_open_changes($team_id, $reason) {
	global $wpdb;
	$table = vtc_taken_changes_table_name();

	return intval($wpdb->query($wpdb->prepare(
		"UPDATE $table SET queued_at = %s, skipped = %s WHERE team_id = %d AND queued_at IS NULL AND skipped = ''",
		current_time('mysql'),
		$reason,
		$team_id
	)));
}

/*
 * What was handled in the last $days days, newest first. One item per email (or per skip):
 *   array('time' => '2027-01-11 06:00:00', 'team_id' => 14, 'skipped' => '', 'combined' => array(...))
 * 'combined' is what the email showed (see vtc_taken_combine_changes).
 */
function vtc_taken_get_handled_changes($days) {
	global $wpdb;
	$table = vtc_taken_changes_table_name();

	$since = date('Y-m-d H:i:s', strtotime(current_time('mysql')) - $days * DAY_IN_SECONDS);

	$rows = $wpdb->get_results($wpdb->prepare(
		"SELECT * FROM $table WHERE queued_at IS NOT NULL AND queued_at >= %s ORDER BY queued_at DESC, team_id ASC, id ASC",
		$since
	));

	$groups = array();
	foreach ($rows as $row) {
		$key = $row->queued_at . '|' . $row->team_id . '|' . $row->skipped;
		$groups[$key][] = $row;
	}

	$handled = array();
	foreach ($groups as $group) {
		$handled[] = array(
			'time' => $group[0]->queued_at,
			'team_id' => intval($group[0]->team_id),
			'skipped' => $group[0]->skipped,
			'combined' => vtc_taken_combine_changes($group),
		);
	}

	return $handled;
}

// Why changes were not sent, as text for the page
function vtc_taken_skipped_reason_text($reason) {
	$texts = array(
		'handmatig' => 'niet verstuurd (Niet versturen)',
		'weekbericht' => 'niet verstuurd (stond al in het weekbericht)',
		'niets' => 'niet verstuurd (de wijzigingen vielen tegen elkaar weg)',
		'geen-ontvangers' => 'niet verstuurd (het team is niet gekoppeld of de groep is leeg)',
	);

	return isset($texts[$reason]) ? $texts[$reason] : 'niet verstuurd (' . $reason . ')';
}

/*
 * ------------------------------------------------------------
 * Sending: every morning
 * ------------------------------------------------------------
 */

/*
 * Puts the change email of every team with open changes in the Communicatie queue.
 * Runs every morning at 06:00, right after the weekbericht check (see vtc_taken_cron_weekly_check),
 * so Communicatie sends it at 08:00.
 *
 * Per team:
 * - nothing left after combining           -> handled, skipped 'niets'
 * - Monday rule: a new or changed task in this week, when the weekbericht of this week was queued
 *   today, is already in the weekbericht   -> handled, skipped 'weekbericht'
 * - the team reaches nobody                -> handled, skipped 'geen-ontvangers'
 * - otherwise                              -> one email, handled
 * When Communicatie is not active, nothing happens and the changes stay open for the next morning.
 *
 * $now is only for testing: a DateTime to use instead of the current time.
 *
 * Returns array('sent' => array('Heren 1', ...), 'skipped' => array('Dames 1' => 'weekbericht', ...), 'error' => '').
 */
function vtc_taken_queue_changes($now = null) {
	$result = array('sent' => array(), 'skipped' => array(), 'error' => '');

	if (!vtc_taken_comm_available()) {
		$result['error'] = 'De plugin VTC Communicatie is niet actief.';
		return $result;
	}

	if (!$now instanceof DateTime) {
		$now = new DateTime('now', wp_timezone());
	}

	$week_range = vtc_taken_weekbericht_range_sent_today($now);

	foreach (vtc_taken_get_open_changes_per_team() as $team_id => $rows) {
		$team = get_the_title($team_id);
		$combined = vtc_taken_combine_changes($rows);

		// The rows that cancelled each other out
		$used = array();
		foreach ($combined as $change) {
			$used = array_merge($used, $change['row_ids']);
		}
		$cancelled = array();
		foreach ($rows as $row) {
			if (!in_array(intval($row->id), $used, true)) {
				$cancelled[] = intval($row->id);
			}
		}
		vtc_taken_mark_changes($cancelled, 'niets');

		// The Monday rule: what the weekbericht of today already shows is left out
		if ($week_range) {
			$keep = array();
			foreach ($combined as $change) {
				$in_week = $change['type'] != 'verwijderd'
					&& $change['task_date'] >= $week_range['start'] . ' 00:00:00'
					&& $change['task_date'] <= $week_range['end'] . ' 23:59:59';

				if ($in_week) {
					vtc_taken_mark_changes($change['row_ids'], 'weekbericht');
				} else {
					$keep[] = $change;
				}
			}

			if (empty($keep) && !empty($combined)) {
				$result['skipped'][$team] = 'weekbericht';
			}
			$combined = $keep;
		}

		if (empty($combined)) {
			continue;
		}

		$row_ids = array();
		foreach ($combined as $change) {
			$row_ids = array_merge($row_ids, $change['row_ids']);
		}

		$check = vtc_comm_check_recipient('team:' . $team_id);
		if (is_wp_error($check) || !$check['ok']) {
			vtc_taken_mark_changes($row_ids, 'geen-ontvangers');
			$result['skipped'][$team] = is_wp_error($check) ? $check->get_error_message() : $check['problem'];
			continue;
		}

		$queued = vtc_comm_queue(VTC_TAKEN_CHANGE_TEMPLATE, 'team:' . $team_id, vtc_taken_change_message_data($team_id, $combined), 'taken');

		if (is_wp_error($queued)) {
			// Stays open, so it is tried again tomorrow
			$result['skipped'][$team] = $queued->get_error_message();
			continue;
		}

		vtc_taken_mark_changes($row_ids, '');
		$result['sent'][] = $team;
	}

	return $result;
}

/*
 * When the weekbericht of this week was put in the queue today: the Monday and Sunday of
 * this week, array('start' => '2027-01-11', 'end' => '2027-01-17'). Otherwise null.
 */
function vtc_taken_weekbericht_range_sent_today($now) {
	$year = intval($now->format('o'));
	$week = intval($now->format('W'));
	$today = $now->format('Y-m-d');

	foreach (vtc_taken_week_log($year, $week) as $entry) {
		if (substr($entry['time'], 0, 10) == $today && !empty($entry['sent'])) {
			return vtc_taken_week_range($year, $week);
		}
	}

	return null;
}

// Marks these rows as handled now. $skipped = '' when they were sent, otherwise the reason.
function vtc_taken_mark_changes($row_ids, $skipped) {
	global $wpdb;
	$table = vtc_taken_changes_table_name();

	$row_ids = array_map('intval', (array) $row_ids);
	if (empty($row_ids)) {
		return;
	}

	$wpdb->query($wpdb->prepare(
		"UPDATE $table SET queued_at = %s, skipped = %s WHERE id IN (" . implode(',', $row_ids) . ")",
		current_time('mysql'),
		$skipped
	));
}

// Removes handled changes older than a year
function vtc_taken_clean_changes() {
	global $wpdb;
	$table = vtc_taken_changes_table_name();

	$before = date('Y-m-d H:i:s', strtotime(current_time('mysql')) - YEAR_IN_SECONDS);

	$wpdb->query($wpdb->prepare("DELETE FROM $table WHERE queued_at IS NOT NULL AND queued_at < %s", $before));
}

