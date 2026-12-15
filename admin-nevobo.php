<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * Admin page: Taken > Nevobo-updates
 *
 * Every Nevobo update (automatic at 05:45 or with a button) and what it changed.
 * See PLAN-wijzigingen.md, section 6.
 *
 * URL: admin.php?page=vtc-taken-nevobo
 *   &filter=1&met_wijzigingen=1  only runs with changes (the default)
 *   &paged=2                     page 2 of the list
 */

define('VTC_TAKEN_NEVOBO_RUNS_PER_PAGE', 30);

// How many changes of one run are shown before "Toon alle"
define('VTC_TAKEN_NEVOBO_CHANGES_SHOWN', 20);

function vtc_taken_nevobo_menu() {
	// A red number when the updates since the last good one failed, like WordPress does for updates
	$failed = vtc_taken_count_failed_import_runs();
	$bubble = $failed > 0 ? ' <span class="awaiting-mod">' . intval($failed) . '</span>' : '';

	add_submenu_page('vtc-taken', 'Nevobo-updates', 'Nevobo-updates' . $bubble, 'vtc_manage_tasks', 'vtc-taken-nevobo', 'vtc_taken_page_nevobo');
}

add_action('admin_menu', 'vtc_taken_nevobo_menu');

/*
 * The same red number on the main Taken menu, so you see it with the menu closed.
 * Added afterwards to the label: when it is in add_menu_page() itself, WordPress uses the number
 * in the names of all Taken pages (for example 'taken-1_page_vtc-taken-matches').
 */
function vtc_taken_nevobo_menu_bubble() {
	global $menu;

	$failed = vtc_taken_count_failed_import_runs();
	if ($failed == 0 || !is_array($menu)) {
		return;
	}

	foreach ($menu as $key => $item) {
		if (isset($item[2]) && $item[2] == 'vtc-taken') {
			$menu[$key][0] .= ' <span class="awaiting-mod">' . intval($failed) . '</span>';
		}
	}
}

add_action('admin_menu', 'vtc_taken_nevobo_menu_bubble', 99);

function vtc_taken_nevobo_url($extra = array()) {
	return add_query_arg($extra, admin_url('admin.php?page=vtc-taken-nevobo'));
}

/*
 * ------------------------------------------------------------
 * The page
 * ------------------------------------------------------------
 */

function vtc_taken_page_nevobo() {
	// The checkbox: without 'filter' in the URL the page was just opened, then it is on
	$only_changes = !isset($_GET['filter']) || !empty($_GET['met_wijzigingen']);
	$page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;

	$runs = vtc_taken_get_import_runs($only_changes, $page, VTC_TAKEN_NEVOBO_RUNS_PER_PAGE);
	$total = vtc_taken_count_import_runs($only_changes);
	$changes = vtc_taken_get_import_changes_for_runs($runs);
	?>
	<div class="wrap">
		<h1>Nevobo-updates</h1>
		<p>Elke update haalt de wedstrijden op bij Nevobo. Verschuift of vervalt een wedstrijd, dan veranderen de taken voor tellen en fluiten mee.</p>

		<?php vtc_taken_show_import_result(); ?>
		<?php vtc_taken_show_nevobo_failed(); ?>
		<?php vtc_taken_show_nevobo_status(); ?>

		<form method="get" class="vtc-taken-nevobo-filter">
			<input type="hidden" name="page" value="vtc-taken-nevobo">
			<input type="hidden" name="filter" value="1">
			<label>
				<input type="checkbox" name="met_wijzigingen" value="1" <?php checked($only_changes); ?> onchange="this.form.submit()">
				Alleen updates met wijzigingen
			</label>
			<noscript><button type="submit" class="button">Toon</button></noscript>
		</form>

		<?php if (empty($runs)) : ?>
			<p><?php echo $only_changes ? 'Nog geen updates met wijzigingen.' : 'Nog geen updates.'; ?></p>
		<?php else : ?>
			<table class="wp-list-table widefat striped vtc-taken-nevobo-table">
				<thead>
					<tr>
						<th class="col-when">Wanneer</th>
						<th class="col-by">Door</th>
						<th class="col-status">Status</th>
						<th>Wijzigingen</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($runs as $run) : ?>
						<tr>
							<td><?php echo esc_html(vtc_taken_nevobo_when_text($run->started_at)); ?></td>
							<td><?php echo esc_html($run->run_by); ?></td>
							<td><?php vtc_taken_show_nevobo_run_status($run); ?></td>
							<td><?php vtc_taken_show_nevobo_run_changes($run, isset($changes[$run->id]) ? $changes[$run->id] : array()); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php vtc_taken_show_nevobo_pagination($total, $page, $only_changes); ?>
		<?php endif; ?>
	</div>
	<?php
}

// 'di 15 dec 05:45'
function vtc_taken_nevobo_when_text($datetime) {
	return vtc_taken_format_date($datetime, true) . ' ' . substr($datetime, 11, 5);
}

/*
 * The box at the top: the last update, the next automatic one, and the button.
 */
function vtc_taken_show_nevobo_status() {
	$last = vtc_taken_get_last_import_run();
	$next = wp_next_scheduled('vtc_taken_nevobo_import');
	?>
	<div class="vtc-taken-nevobo-status">
		<p>
			<strong>Laatste update:</strong>
			<?php if ($last) : ?>
				<?php echo esc_html(vtc_taken_nevobo_when_text($last->started_at) . ' (' . $last->run_by . ')'); ?>,
				<?php vtc_taken_show_nevobo_run_status($last, false); ?>
			<?php else : ?>
				nog nooit.
			<?php endif; ?>
		</p>
		<p>
			<strong>Volgende automatische update:</strong>
			<?php if (!vtc_taken_nevobo_auto_enabled()) : ?>
				staat uit. Zet hem aan bij <a href="<?php echo esc_url(admin_url('admin.php?page=vtc-taken-settings')); ?>">Instellingen</a>.
			<?php elseif ($next) : ?>
				<?php echo esc_html(vtc_taken_format_date(wp_date('Y-m-d H:i:s', $next), true) . ' ' . wp_date('H:i', $next)); ?>
			<?php else : ?>
				wordt bij het volgende bezoek aan de site gepland (elke dag om <?php echo esc_html(VTC_TAKEN_NEVOBO_TIME); ?>).
			<?php endif; ?>
		</p>
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
			<input type="hidden" name="action" value="vtc_taken_nevobo_update">
			<?php wp_nonce_field('vtc_taken_nevobo_update'); ?>
			<button type="submit" class="button button-primary">Nu bijwerken</button>
		</form>
	</div>
	<?php
}

// A red notice when the updates since the last good one failed
function vtc_taken_show_nevobo_failed() {
	$failed = vtc_taken_get_last_failed_import_run();

	if (!$failed) {
		return;
	}

	$count = vtc_taken_count_failed_import_runs();
	$text = $count == 1 ? 'De laatste update van Nevobo is mislukt' : 'De laatste ' . $count . ' updates van Nevobo zijn mislukt';

	echo '<div class="notice notice-error"><p><strong>' . esc_html($text) . '.</strong> '
		. esc_html(vtc_taken_nevobo_when_text($failed->started_at) . ': ' . $failed->error) . '</p>'
		. '<p>De wedstrijden en de taken voor tellen en fluiten zijn dus misschien niet actueel. Probeer het met <strong>Nu bijwerken</strong>.</p></div>';
}

/*
 * Gelukt / Mislukt / Overgeslagen, with the error or the warning.
 * $full = false only gives the word (for the box at the top).
 */
function vtc_taken_show_nevobo_run_status($run, $full = true) {
	if ($run->status == 'fout') {
		echo '<span class="vtc-taken-problem">Mislukt</span>';
	} elseif ($run->status == 'overgeslagen') {
		echo '<span class="vtc-taken-muted">Overgeslagen</span>';
	} else {
		echo 'Gelukt';
	}

	if ($full && $run->error != '') {
		$class = $run->status == 'ok' ? 'vtc-taken-problem' : 'vtc-taken-muted';
		echo '<br><span class="' . $class . ' vtc-taken-nevobo-error">' . esc_html($run->error) . '</span>';
	}
}

/*
 * '2 nieuw, 1 gewijzigd, 1 vervallen. 3 uitwedstrijden bijgewerkt.' and, when there are changes,
 * the list of matches that opens with a click.
 */
function vtc_taken_show_nevobo_run_changes($run, $changes) {
	$parts = array();
	if ($run->count_new > 0) {
		$parts[] = $run->count_new . ' nieuw';
	}
	if ($run->count_changed > 0) {
		$parts[] = $run->count_changed . ' gewijzigd';
	}
	if ($run->count_cancelled > 0) {
		$parts[] = $run->count_cancelled . ' vervallen';
	}

	$text = empty($parts) ? '' : implode(', ', $parts) . '.';
	if ($run->count_away > 0) {
		$text .= ' ' . $run->count_away . ' ' . ($run->count_away == 1 ? 'uitwedstrijd' : 'uitwedstrijden') . ' bijgewerkt.';
	}

	if ($run->status != 'ok') {
		echo '<span class="vtc-taken-muted">&ndash;</span>';
		return;
	}

	if (trim($text) == '') {
		echo '<span class="vtc-taken-muted">Geen wijzigingen</span>';
		return;
	}

	if (empty($changes)) {
		echo esc_html(trim($text));
		return;
	}

	$shown = array_slice($changes, 0, VTC_TAKEN_NEVOBO_CHANGES_SHOWN);
	$rest = array_slice($changes, VTC_TAKEN_NEVOBO_CHANGES_SHOWN);
	?>
	<details>
		<summary><?php echo esc_html(trim($text)); ?></summary>
		<?php vtc_taken_show_nevobo_changes_table($shown); ?>
		<?php if (!empty($rest)) : ?>
			<details class="vtc-taken-nevobo-rest">
				<summary>Toon alle <?php echo count($changes); ?></summary>
				<?php vtc_taken_show_nevobo_changes_table($rest); ?>
			</details>
		<?php endif; ?>
	</details>
	<?php
}

function vtc_taken_show_nevobo_changes_table($changes) {
	$labels = array(
		'nieuw' => 'Nieuw',
		'gewijzigd' => 'Gewijzigd',
		'vervallen' => 'Vervallen',
		'verplaatst' => 'Andere zaal',
	);
	?>
	<table class="vtc-taken-nevobo-changes">
		<thead>
			<tr>
				<th>Soort</th>
				<th>Was</th>
				<th>Nu</th>
				<th>Taken</th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($changes as $change) : ?>
				<tr class="vtc-taken-nevobo-<?php echo esc_attr($change->change_type); ?>">
					<td><?php echo esc_html(isset($labels[$change->change_type]) ? $labels[$change->change_type] : $change->change_type); ?></td>
					<td><?php echo $change->old_text != '' ? esc_html($change->old_text) : '<span class="vtc-taken-muted">&ndash;</span>'; ?></td>
					<td><?php echo esc_html($change->new_text); ?></td>
					<td><?php echo $change->tasks_text != '' ? esc_html($change->tasks_text) : '<span class="vtc-taken-muted">geen taken</span>'; ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

function vtc_taken_show_nevobo_pagination($total, $page, $only_changes) {
	$pages = (int) ceil($total / VTC_TAKEN_NEVOBO_RUNS_PER_PAGE);

	if ($pages <= 1) {
		return;
	}

	$links = paginate_links(array(
		'base' => vtc_taken_nevobo_url(array('filter' => 1, 'met_wijzigingen' => $only_changes ? 1 : 0, 'paged' => '%#%')),
		'format' => '',
		'current' => $page,
		'total' => $pages,
	));

	echo '<div class="tablenav"><div class="tablenav-pages">' . $links . '</div></div>';
}

/*
 * ------------------------------------------------------------
 * The button
 * ------------------------------------------------------------
 */

function vtc_taken_handle_nevobo_update() {
	if (!current_user_can('vtc_manage_tasks')) {
		wp_die('Je hebt geen toegang tot deze pagina.');
	}

	check_admin_referer('vtc_taken_nevobo_update');

	$result = vtc_taken_run_nevobo_import(wp_get_current_user()->display_name);

	// Shown once after the redirect, the same notice as on the Wedstrijden page
	set_transient('vtc_taken_import_result_' . get_current_user_id(), $result, MINUTE_IN_SECONDS);

	wp_safe_redirect(vtc_taken_nevobo_url());
	exit;
}

add_action('admin_post_vtc_taken_nevobo_update', 'vtc_taken_handle_nevobo_update');
