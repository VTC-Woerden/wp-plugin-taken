<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * Admin page: Taken > Weekbericht
 *
 * Shows, for one week, every team with tasks and who would get its weekbericht.
 * The ticked teams can be put in the queue of the VTC Communicatie plugin by hand,
 * for example to check a week, or after late changes. The automatic Monday run comes later.
 *
 * URL: admin.php?page=vtc-taken-weekbericht&jaar=2026&week=50 (without jaar/week: this week)
 */

function vtc_taken_weekbericht_menu() {
	add_submenu_page('vtc-taken', 'Weekbericht', 'Weekbericht', 'vtc_manage_tasks', 'vtc-taken-weekbericht', 'vtc_taken_page_weekbericht');
}

add_action('admin_menu', 'vtc_taken_weekbericht_menu');

function vtc_taken_weekbericht_url($year, $week) {
	return admin_url('admin.php?page=vtc-taken-weekbericht&jaar=' . intval($year) . '&week=' . intval($week));
}

/*
 * The chosen week from the URL, or this week.
 * Also gives the weeks before and after it, for the arrows.
 */
function vtc_taken_weekbericht_chosen_week() {
	$current = vtc_taken_current_week();

	$year = isset($_GET['jaar']) ? intval($_GET['jaar']) : $current['year'];
	$week = isset($_GET['week']) ? intval($_GET['week']) : $current['week'];

	// setISODate also handles week 0 or 54: it moves to the right week of the year before or after
	$monday = new DateTime('now', wp_timezone());
	$monday->setISODate($year, $week, 1);

	$previous = clone $monday;
	$previous->modify('-7 days');
	$next = clone $monday;
	$next->modify('+7 days');

	return array(
		'year' => intval($monday->format('o')),
		'week' => intval($monday->format('W')),
		'previous' => array('year' => intval($previous->format('o')), 'week' => intval($previous->format('W'))),
		'next' => array('year' => intval($next->format('o')), 'week' => intval($next->format('W'))),
		'is_current' => $monday->format('o-W') == sprintf('%04d-%02d', $current['year'], $current['week']),
	);
}

function vtc_taken_page_weekbericht() {
	$chosen = vtc_taken_weekbericht_chosen_week();
	$year = $chosen['year'];
	$week = $chosen['week'];
	$range = vtc_taken_week_range($year, $week);

	$comm = vtc_taken_comm_available();
	$rows = vtc_taken_week_overview($year, $week);
	$log = vtc_taken_week_log($year, $week);
	$is_past = $range['end'] < current_time('Y-m-d');
	?>
	<div class="wrap">
		<h1>Weekbericht</h1>
		<p>Elk team krijgt één e-mail met al zijn taken van de week. Het bericht gaat naar de groep die in Communicatie aan het team gekoppeld is, en wordt om <?php echo esc_html(vtc_taken_weekbericht_send_hour()); ?> verstuurd.</p>
		<p>
			<?php if (vtc_taken_weekbericht_auto_enabled()) : ?>
				<strong>Automatisch versturen staat aan:</strong> elke maandag om <?php echo esc_html(VTC_TAKEN_WEEK_CHECK_TIME); ?> wordt de week in de wachtrij gezet, tenzij die week al eerder is verstuurd.
			<?php else : ?>
				<strong>Automatisch versturen staat uit.</strong> Zet het aan bij <a href="<?php echo esc_url(admin_url('admin.php?page=vtc-taken-settings')); ?>">Instellingen</a>, of zet een week hieronder met de hand in de wachtrij.
			<?php endif; ?>
		</p>

		<?php vtc_taken_show_weekbericht_result(); ?>
		<?php vtc_taken_show_weekbericht_status($comm); ?>

		<div class="vtc-taken-toolbar">
			<a class="button" href="<?php echo esc_url(vtc_taken_weekbericht_url($chosen['previous']['year'], $chosen['previous']['week'])); ?>">&larr; Vorige week</a>
			<strong>Week <?php echo intval($week); ?>: <?php echo esc_html(vtc_taken_week_period_text($year, $week) . ' ' . substr($range['end'], 0, 4)); ?></strong>
			<a class="button" href="<?php echo esc_url(vtc_taken_weekbericht_url($chosen['next']['year'], $chosen['next']['week'])); ?>">Volgende week &rarr;</a>
			<?php if (!$chosen['is_current']) : ?>
				<?php $current = vtc_taken_current_week(); ?>
				<a href="<?php echo esc_url(vtc_taken_weekbericht_url($current['year'], $current['week'])); ?>">Deze week</a>
			<?php endif; ?>
		</div>

		<?php vtc_taken_show_week_log($log); ?>

		<?php $can_test = $comm && vtc_taken_comm_can_test() && vtc_comm_template_exists(VTC_TAKEN_WEEK_TEMPLATE); ?>
		<?php if ($can_test) : ?>
			<p class="vtc-taken-muted">
				Met <strong>Test naar mij</strong> gaat het bericht van dat team meteen naar <?php echo esc_html(wp_get_current_user()->user_email); ?>.
				Het team krijgt niets, en de week telt daarna niet als verstuurd.
			</p>
		<?php endif; ?>

		<?php if (empty($rows)) : ?>
			<p>Geen enkel team heeft taken in deze week.</p>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
				<?php if (!empty($log)) : ?>onsubmit="return confirm('Het weekbericht van deze week is al eerder in de wachtrij gezet. Nog een keer versturen?');"<?php endif; ?>>
				<input type="hidden" name="action" value="vtc_taken_queue_week">
				<input type="hidden" name="jaar" value="<?php echo intval($year); ?>">
				<input type="hidden" name="week" value="<?php echo intval($week); ?>">
				<?php wp_nonce_field('vtc_taken_queue_week'); ?>

				<table class="wp-list-table widefat striped vtc-taken-week-table">
					<thead>
						<tr>
							<td class="check-column"><input type="checkbox" aria-label="Alle teams" onclick="vtcTakenToggleTeams(this)"></td>
							<th>Team</th>
							<th>Taken</th>
							<th>Ontvangers</th>
							<th>Bericht</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($rows as $row) : ?>
							<?php $ok = $row['check'] && $row['check']['ok']; ?>
							<tr>
								<th class="check-column">
									<input type="checkbox" name="team_ids[]" value="<?php echo intval($row['team_id']); ?>" <?php checked($ok); ?> <?php disabled(!$ok); ?> aria-label="<?php echo esc_attr($row['team']); ?>">
								</th>
								<td><strong><?php echo esc_html($row['team']); ?></strong></td>
								<td><?php echo count($row['tasks']); ?></td>
								<td>
									<?php if (!$row['check']) : ?>
										<span class="vtc-taken-muted">Communicatie is niet actief</span>
									<?php elseif ($ok) : ?>
										<?php echo esc_html($row['check']['name']); ?>
										<span class="vtc-taken-muted">(<?php echo intval($row['check']['count']); ?> <?php echo $row['check']['count'] == 1 ? 'persoon' : 'personen'; ?>)</span>
									<?php else : ?>
										<span class="vtc-taken-problem"><?php echo esc_html($row['check']['problem']); ?></span>
									<?php endif; ?>
								</td>
								<td>
									<details>
										<summary>Bekijken</summary>
										<?php if ($can_test) : ?>
											<iframe class="vtc-taken-week-preview" loading="lazy" title="Weekbericht voor <?php echo esc_attr($row['team']); ?>"
												src="<?php echo esc_url(vtc_taken_week_preview_url($year, $week, $row['team_id'])); ?>"></iframe>
										<?php else : ?>
											<pre class="vtc-taken-week-text"><?php echo esc_html(vtc_taken_week_tasks_text($row['tasks'])); ?></pre>
										<?php endif; ?>
									</details>
									<?php if ($can_test) : ?>
										<button type="submit" class="button button-small" form="vtc-taken-test-form" name="team_id" value="<?php echo intval($row['team_id']); ?>">Test naar mij</button>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php if ($comm) : ?>
					<p class="submit">
						<button type="submit" class="button button-primary">In wachtrij zetten</button>
						<span class="vtc-taken-muted">Gaat uit op <?php echo esc_html(vtc_taken_weekbericht_next_send_text()); ?>.</span>
						<?php if ($is_past) : ?>
							<br><span class="vtc-taken-problem">Let op: deze week is al voorbij.</span>
						<?php endif; ?>
					</p>
				<?php endif; ?>
			</form>

			<?php if ($can_test) : ?>
				<form id="vtc-taken-test-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
					<input type="hidden" name="action" value="vtc_taken_test_week">
					<input type="hidden" name="jaar" value="<?php echo intval($year); ?>">
					<input type="hidden" name="week" value="<?php echo intval($week); ?>">
					<?php wp_nonce_field('vtc_taken_test_week'); ?>
				</form>
			<?php endif; ?>
		<?php endif; ?>
	</div>

	<script>
	// The checkbox in the header ticks or unticks all teams that can be sent to
	function vtcTakenToggleTeams(box) {
		document.querySelectorAll('.vtc-taken-week-table input[name="team_ids[]"]:not(:disabled)').forEach(function (input) {
			input.checked = box.checked;
		});
	}
	</script>
	<?php
}

// '08:00', the send time of the Communicatie plugin
function vtc_taken_weekbericht_send_hour() {
	return defined('VTC_COMM_SEND_TIME') ? VTC_COMM_SEND_TIME : '08:00';
}

// 'maandag 7 december om 08:00': when a message queued now goes out
function vtc_taken_weekbericht_next_send_text() {
	$time = vtc_comm_next_send_time();
	$date = vtc_taken_format_date($time);

	return preg_replace('/ \d{4}$/', '', $date) . ' om ' . substr($time, 11, 5);
}

/*
 * Warnings at the top: Communicatie is not active, or the template does not exist yet.
 */
function vtc_taken_show_weekbericht_status($comm) {
	if (!$comm) {
		echo '<div class="notice notice-error"><p>De plugin <strong>VTC Communicatie</strong> is niet actief. Zonder die plugin kan het weekbericht niet verstuurd worden.</p></div>';
		return;
	}

	if (!vtc_comm_template_exists(VTC_TAKEN_WEEK_TEMPLATE)) {
		echo '<div class="notice notice-warning"><p>De template <code>' . esc_html(VTC_TAKEN_WEEK_TEMPLATE) . '</code> bestaat nog niet. Maak die bij Communicatie &gt; Templates, anders wordt er niets verstuurd. '
			. 'Je kunt berichten al wel in de wachtrij zetten: ze gaan pas om ' . esc_html(vtc_taken_weekbericht_send_hour()) . ' uit.</p></div>';
	}
}

// When this week was sent before: when, by whom, and to how many teams
function vtc_taken_show_week_log($log) {
	if (empty($log)) {
		return;
	}

	echo '<div class="vtc-taken-week-log"><strong>Al in de wachtrij gezet:</strong><ul>';

	foreach ($log as $entry) {
		$when = vtc_taken_format_date($entry['time'], true) . ' ' . substr($entry['time'], 11, 5);
		$text = $when . ' door ' . $entry['by'] . ': ' . count($entry['sent']) . ' team(s)';

		if (!empty($entry['skipped'])) {
			$text .= ', ' . count($entry['skipped']) . ' overgeslagen (' . implode(', ', array_keys($entry['skipped'])) . ')';
		}

		echo '<li>' . esc_html($text) . '</li>';
	}

	echo '</ul></div>';
}

/*
 * ------------------------------------------------------------
 * The button
 * ------------------------------------------------------------
 */

function vtc_taken_handle_queue_week() {
	if (!current_user_can('vtc_manage_tasks')) {
		wp_die('Je hebt geen toegang tot deze pagina.');
	}

	check_admin_referer('vtc_taken_queue_week');

	$year = isset($_POST['jaar']) ? intval($_POST['jaar']) : 0;
	$week = isset($_POST['week']) ? intval($_POST['week']) : 0;
	$team_ids = isset($_POST['team_ids']) && is_array($_POST['team_ids']) ? array_map('intval', $_POST['team_ids']) : array();

	if (empty($team_ids)) {
		$result = array('sent' => array(), 'skipped' => array(), 'error' => 'Kies minstens één team.');
	} else {
		$result = vtc_taken_queue_week($year, $week, $team_ids, wp_get_current_user()->display_name);
	}

	// Shown once on the page after the redirect, per user
	set_transient('vtc_taken_weekbericht_result_' . get_current_user_id(), $result, MINUTE_IN_SECONDS);

	wp_safe_redirect(vtc_taken_weekbericht_url($year, $week));
	exit;
}

add_action('admin_post_vtc_taken_queue_week', 'vtc_taken_handle_queue_week');

// The result of the button, after the redirect
function vtc_taken_show_weekbericht_result() {
	$key = 'vtc_taken_weekbericht_result_' . get_current_user_id();
	$result = get_transient($key);

	if (!$result) {
		return;
	}

	delete_transient($key);

	if (!empty($result['test'])) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($result['test']) . '</p></div>';
	}

	if ($result['error'] != '') {
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html($result['error']) . '</p></div>';
		return;
	}

	if (!empty($result['sent'])) {
		echo '<div class="notice notice-success is-dismissible"><p>In de wachtrij gezet voor ' . esc_html(implode(', ', $result['sent'])) . '. '
			. 'Gaat uit op ' . esc_html(vtc_taken_weekbericht_next_send_text()) . '.</p></div>';
	}

	if (!empty($result['skipped'])) {
		echo '<div class="notice notice-warning is-dismissible"><p><strong>Niet verstuurd:</strong></p><ul>';
		foreach ($result['skipped'] as $team => $reason) {
			echo '<li>' . esc_html($team . ': ' . $reason) . '</li>';
		}
		echo '</ul></div>';
	}
}

/*
 * ------------------------------------------------------------
 * Preview and test of one team
 * ------------------------------------------------------------
 */

// The URL of the preview of one team: the complete email, for the iframe
function vtc_taken_week_preview_url($year, $week, $team_id) {
	$url = add_query_arg(array(
		'action' => 'vtc_taken_preview_week',
		'jaar' => intval($year),
		'week' => intval($week),
		'team' => intval($team_id),
	), admin_url('admin-post.php'));

	return wp_nonce_url($url, 'vtc_taken_preview_week');
}

// Shows the email of one team, made by Communicatie with the real tasks
function vtc_taken_handle_preview_week() {
	if (!current_user_can('vtc_manage_tasks')) {
		wp_die('Je hebt geen toegang tot deze pagina.');
	}

	check_admin_referer('vtc_taken_preview_week');

	if (!vtc_taken_comm_can_test()) {
		wp_die('De plugin VTC Communicatie is niet actief of te oud voor een voorbeeld.');
	}

	$year = isset($_GET['jaar']) ? intval($_GET['jaar']) : 0;
	$week = isset($_GET['week']) ? intval($_GET['week']) : 0;
	$team_id = isset($_GET['team']) ? intval($_GET['team']) : 0;

	$data = vtc_taken_week_team_data($year, $week, $team_id);
	if ($data === null) {
		wp_die('Dit team heeft geen taken in deze week.');
	}

	$email = vtc_comm_preview(VTC_TAKEN_WEEK_TEMPLATE, 'team:' . $team_id, $data);
	if (is_wp_error($email)) {
		wp_die(esc_html($email->get_error_message()));
	}

	header('Content-Type: text/html; charset=utf-8');
	echo $email['body']; // The complete email, made by Communicatie with escaped values
	exit;
}

add_action('admin_post_vtc_taken_preview_week', 'vtc_taken_handle_preview_week');

// The button 'Test naar mij': sends the email of one team to the logged-in user
function vtc_taken_handle_test_week() {
	if (!current_user_can('vtc_manage_tasks')) {
		wp_die('Je hebt geen toegang tot deze pagina.');
	}

	check_admin_referer('vtc_taken_test_week');

	$year = isset($_POST['jaar']) ? intval($_POST['jaar']) : 0;
	$week = isset($_POST['week']) ? intval($_POST['week']) : 0;
	$team_id = isset($_POST['team_id']) ? intval($_POST['team_id']) : 0;
	$address = wp_get_current_user()->user_email;

	$sent = vtc_taken_send_week_test($year, $week, $team_id, $address);

	if (is_wp_error($sent)) {
		$result = array('sent' => array(), 'skipped' => array(), 'error' => 'De test is niet verstuurd: ' . $sent->get_error_message());
	} else {
		$result = array('sent' => array(), 'skipped' => array(), 'error' => '', 'test' => 'Test van ' . get_the_title($team_id) . ' verstuurd naar ' . $address . '.');
	}

	set_transient('vtc_taken_weekbericht_result_' . get_current_user_id(), $result, MINUTE_IN_SECONDS);

	wp_safe_redirect(vtc_taken_weekbericht_url($year, $week));
	exit;
}

add_action('admin_post_vtc_taken_test_week', 'vtc_taken_handle_test_week');
