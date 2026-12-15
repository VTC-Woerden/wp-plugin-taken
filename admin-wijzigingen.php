<?php

if (!defined('ABSPATH')) {
	exit;
}

/*
 * Admin page: Taken > Wijzigingen
 *
 * The changes to tasks that will go out with the next change email, per team, with a preview,
 * a test button and a button to not send them. Below: what was sent or skipped in the last 30 days.
 * See PLAN-wijzigingen.md.
 *
 * URL: admin.php?page=vtc-taken-wijzigingen
 */

// How many days back the list "Afgehandeld" goes
define('VTC_TAKEN_CHANGES_HISTORY_DAYS', 30);

function vtc_taken_wijzigingen_menu() {
	add_submenu_page('vtc-taken', 'Wijzigingen', 'Wijzigingen', 'vtc_manage_tasks', 'vtc-taken-wijzigingen', 'vtc_taken_page_wijzigingen');
}

add_action('admin_menu', 'vtc_taken_wijzigingen_menu');

function vtc_taken_wijzigingen_url() {
	return admin_url('admin.php?page=vtc-taken-wijzigingen');
}

/*
 * Every team with open changes: the combined changes and who would get the email.
 * Sorted by team name. Same shape as vtc_taken_week_overview():
 *   array('team_id' => 14, 'team' => 'Heren 1', 'combined' => array(...), 'count' => rows, 'check' => ...)
 */
function vtc_taken_changes_overview() {
	$rows = array();

	foreach (vtc_taken_get_open_changes_per_team() as $team_id => $changes) {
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
			'combined' => vtc_taken_combine_changes($changes),
			'check' => $check,
		);
	}

	usort($rows, 'vtc_taken_compare_team_rows');

	return $rows;
}

/*
 * ------------------------------------------------------------
 * The page
 * ------------------------------------------------------------
 */

function vtc_taken_page_wijzigingen() {
	$comm = vtc_taken_comm_available();
	$rows = vtc_taken_changes_overview();
	$can_test = $comm && vtc_taken_comm_can_test() && vtc_comm_template_exists(VTC_TAKEN_CHANGE_TEMPLATE);
	?>
	<div class="wrap">
		<h1>Wijzigingen</h1>
		<p>
			Verandert er iets aan een taak in een halfjaar dat <strong>klaar</strong> is, dan krijgt het team de volgende ochtend één e-mail met al zijn wijzigingen.
			Hieronder staan de wijzigingen die nog verstuurd moeten worden.
		</p>

		<?php vtc_taken_show_changes_result(); ?>
		<?php vtc_taken_show_changes_status($comm); ?>

		<?php if ($can_test) : ?>
			<p class="vtc-taken-muted">
				Met <strong>Test naar mij</strong> gaat de e-mail van dat team meteen naar <?php echo esc_html(wp_get_current_user()->user_email); ?>.
				Het team krijgt niets, en de wijzigingen blijven staan.
			</p>
		<?php endif; ?>

		<?php if (empty($rows)) : ?>
			<p>Er zijn geen wijzigingen die nog verstuurd moeten worden.</p>
		<?php else : ?>
			<table class="wp-list-table widefat striped vtc-taken-week-table">
				<thead>
					<tr>
						<th>Team</th>
						<th>Ontvangers</th>
						<th>Wijzigingen</th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($rows as $row) : ?>
						<tr>
							<td><strong><?php echo esc_html($row['team']); ?></strong></td>
							<td><?php vtc_taken_show_recipient_check($row['check']); ?></td>
							<td>
								<?php if (empty($row['combined'])) : ?>
									<span class="vtc-taken-muted">Niets meer over: de wijzigingen vallen tegen elkaar weg. Er gaat geen e-mail uit.</span>
								<?php else : ?>
									<pre class="vtc-taken-week-text"><?php echo esc_html(vtc_taken_changes_text($row['combined'])); ?></pre>
									<?php if ($can_test) : ?>
										<details>
											<summary>Bekijk de e-mail</summary>
											<iframe class="vtc-taken-week-preview" loading="lazy" title="Wijzigingsmail voor <?php echo esc_attr($row['team']); ?>"
												src="<?php echo esc_url(vtc_taken_changes_preview_url($row['team_id'])); ?>"></iframe>
										</details>
									<?php endif; ?>
								<?php endif; ?>
							</td>
							<td class="vtc-taken-changes-actions">
								<?php if ($can_test && !empty($row['combined'])) : ?>
									<?php vtc_taken_changes_button('vtc_taken_test_changes', $row['team_id'], 'Test naar mij', 'button'); ?>
								<?php endif; ?>
								<?php vtc_taken_changes_button('vtc_taken_skip_changes', $row['team_id'], 'Niet versturen', 'button-link button-link-delete',
									'De wijzigingen van ' . $row['team'] . ' niet versturen? Het team krijgt hier dan geen e-mail over.'); ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2>Afgehandeld in de laatste <?php echo intval(VTC_TAKEN_CHANGES_HISTORY_DAYS); ?> dagen</h2>
		<?php vtc_taken_show_changes_history(); ?>
	</div>
	<?php
}

// 'Heren 1 coaches (3 personen)', or the problem in red
function vtc_taken_show_recipient_check($check) {
	if (!$check) {
		echo '<span class="vtc-taken-muted">Communicatie is niet actief</span>';
	} elseif ($check['ok']) {
		echo esc_html($check['name']) . ' <span class="vtc-taken-muted">(' . intval($check['count']) . ' ' . ($check['count'] == 1 ? 'persoon' : 'personen') . ')</span>';
	} else {
		echo '<span class="vtc-taken-problem">' . esc_html($check['problem']) . '</span>';
	}
}

// A small form with one button for one team (each button is its own form)
function vtc_taken_changes_button($action, $team_id, $label, $class, $confirm = '') {
	?>
	<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
		<?php if ($confirm != '') : ?>onsubmit="return confirm(<?php echo esc_attr(wp_json_encode($confirm)); ?>);"<?php endif; ?>>
		<input type="hidden" name="action" value="<?php echo esc_attr($action); ?>">
		<input type="hidden" name="team_id" value="<?php echo intval($team_id); ?>">
		<?php wp_nonce_field($action); ?>
		<button type="submit" class="<?php echo esc_attr($class); ?>"><?php echo esc_html($label); ?></button>
	</form>
	<?php
}

/*
 * Warnings at the top: Communicatie not active, the template does not exist, no season klaar.
 */
function vtc_taken_show_changes_status($comm) {
	if (!$comm) {
		echo '<div class="notice notice-error"><p>De plugin <strong>VTC Communicatie</strong> is niet actief. Zonder die plugin kunnen de wijzigingen niet verstuurd worden.</p></div>';
	} elseif (!vtc_comm_template_exists(VTC_TAKEN_CHANGE_TEMPLATE)) {
		echo '<div class="notice notice-warning"><p>De template <code>' . esc_html(VTC_TAKEN_CHANGE_TEMPLATE) . '</code> bestaat nog niet. Maak die bij Communicatie &gt; Templates, anders wordt er niets verstuurd. '
			. 'Je kunt daarin <code>{{inhoud}}</code> (de lijst met wijzigingen), <code>{{aantal}}</code> en <code>{{link}}</code> gebruiken.</p></div>';
	}

	$klaar = array();
	foreach (vtc_taken_change_seasons() as $season) {
		if (vtc_taken_season_is_klaar($season)) {
			$klaar[] = vtc_taken_season_label($season);
		}
	}

	$settings = '<a href="' . esc_url(admin_url('admin.php?page=vtc-taken-settings')) . '">Instellingen</a>';

	if (empty($klaar)) {
		echo '<div class="notice notice-info"><p>Nog geen enkel halfjaar staat op <strong>klaar</strong>, dus er worden geen wijzigingen bijgehouden. Zet dat aan bij ' . $settings . ' als de planning af is.</p></div>';
	} else {
		echo '<p><strong>Wijzigingen worden gemeld voor:</strong> ' . esc_html(implode(', ', $klaar)) . ' (aan te passen bij ' . $settings . ').</p>';
	}
}

// What was sent (or not) in the last 30 days
function vtc_taken_show_changes_history() {
	$handled = vtc_taken_get_handled_changes(VTC_TAKEN_CHANGES_HISTORY_DAYS);

	if (empty($handled)) {
		echo '<p class="vtc-taken-muted">Nog niets.</p>';
		return;
	}
	?>
	<table class="wp-list-table widefat striped vtc-taken-changes-history">
		<thead>
			<tr>
				<th>Wanneer</th>
				<th>Team</th>
				<th>Wijzigingen</th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($handled as $item) : ?>
				<tr>
					<td><?php echo esc_html(vtc_taken_format_date($item['time'], true) . ' ' . substr($item['time'], 11, 5)); ?></td>
					<td><?php echo esc_html(get_the_title($item['team_id'])); ?></td>
					<td>
						<?php $count = count($item['combined']); ?>
						<?php if ($count > 0) : ?>
							<details>
								<summary>
									<?php echo intval($count) . ' ' . ($count == 1 ? 'wijziging' : 'wijzigingen'); ?>
									<?php if ($item['skipped'] != '') : ?>
										<span class="vtc-taken-muted"><?php echo esc_html(vtc_taken_skipped_reason_text($item['skipped'])); ?></span>
									<?php endif; ?>
								</summary>
								<pre class="vtc-taken-week-text"><?php echo esc_html(vtc_taken_changes_text($item['combined'])); ?></pre>
							</details>
						<?php else : ?>
							<span class="vtc-taken-muted"><?php echo esc_html(vtc_taken_skipped_reason_text($item['skipped'] != '' ? $item['skipped'] : 'niets')); ?></span>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/*
 * ------------------------------------------------------------
 * Preview, test and Niet versturen
 * ------------------------------------------------------------
 */

// The combined changes of one team as data for the template, or null when nothing is left
function vtc_taken_team_change_data($team_id) {
	$combined = vtc_taken_combine_changes(vtc_taken_get_open_changes($team_id));

	if (empty($combined)) {
		return null;
	}

	return vtc_taken_change_message_data($team_id, $combined);
}

function vtc_taken_changes_preview_url($team_id) {
	$url = add_query_arg(array('action' => 'vtc_taken_preview_changes', 'team' => intval($team_id)), admin_url('admin-post.php'));

	return wp_nonce_url($url, 'vtc_taken_preview_changes');
}

// The email of one team as Communicatie makes it, for the iframe
function vtc_taken_handle_preview_changes() {
	if (!current_user_can('vtc_manage_tasks')) {
		wp_die('Je hebt geen toegang tot deze pagina.');
	}

	check_admin_referer('vtc_taken_preview_changes');

	if (!vtc_taken_comm_can_test()) {
		wp_die('De plugin VTC Communicatie is niet actief of te oud voor een voorbeeld.');
	}

	$team_id = isset($_GET['team']) ? intval($_GET['team']) : 0;
	$data = vtc_taken_team_change_data($team_id);

	if ($data === null) {
		wp_die('Dit team heeft geen wijzigingen die verstuurd moeten worden.');
	}

	$email = vtc_comm_preview(VTC_TAKEN_CHANGE_TEMPLATE, 'team:' . $team_id, $data);
	if (is_wp_error($email)) {
		wp_die(esc_html($email->get_error_message()));
	}

	header('Content-Type: text/html; charset=utf-8');
	echo $email['body']; // The complete email, made by Communicatie with escaped values
	exit;
}

add_action('admin_post_vtc_taken_preview_changes', 'vtc_taken_handle_preview_changes');

// 'Test naar mij': the email of one team to the logged-in user. The changes stay open.
function vtc_taken_handle_test_changes() {
	if (!current_user_can('vtc_manage_tasks')) {
		wp_die('Je hebt geen toegang tot deze pagina.');
	}

	check_admin_referer('vtc_taken_test_changes');

	$team_id = isset($_POST['team_id']) ? intval($_POST['team_id']) : 0;
	$address = wp_get_current_user()->user_email;
	$data = vtc_taken_team_change_data($team_id);

	if (!vtc_taken_comm_can_test()) {
		$notice = array('error', 'De plugin VTC Communicatie is niet actief of te oud om een test te versturen.');
	} elseif ($data === null) {
		$notice = array('error', 'Dit team heeft geen wijzigingen die verstuurd moeten worden.');
	} else {
		$sent = vtc_comm_send_test(VTC_TAKEN_CHANGE_TEMPLATE, 'team:' . $team_id, $data, $address);

		if (is_wp_error($sent)) {
			$notice = array('error', 'De test is niet verstuurd: ' . $sent->get_error_message());
		} else {
			$notice = array('success', 'Test van ' . get_the_title($team_id) . ' verstuurd naar ' . $address . '.');
		}
	}

	set_transient('vtc_taken_changes_result_' . get_current_user_id(), $notice, MINUTE_IN_SECONDS);

	wp_safe_redirect(vtc_taken_wijzigingen_url());
	exit;
}

add_action('admin_post_vtc_taken_test_changes', 'vtc_taken_handle_test_changes');

// 'Niet versturen': the open changes of one team are marked as handled, the team gets nothing
function vtc_taken_handle_skip_changes() {
	if (!current_user_can('vtc_manage_tasks')) {
		wp_die('Je hebt geen toegang tot deze pagina.');
	}

	check_admin_referer('vtc_taken_skip_changes');

	$team_id = isset($_POST['team_id']) ? intval($_POST['team_id']) : 0;
	vtc_taken_skip_open_changes($team_id, 'handmatig');

	set_transient('vtc_taken_changes_result_' . get_current_user_id(), array('success', 'De wijzigingen van ' . get_the_title($team_id) . ' worden niet verstuurd.'), MINUTE_IN_SECONDS);

	wp_safe_redirect(vtc_taken_wijzigingen_url());
	exit;
}

add_action('admin_post_vtc_taken_skip_changes', 'vtc_taken_handle_skip_changes');

// The notice after one of the buttons, shown once
function vtc_taken_show_changes_result() {
	$key = 'vtc_taken_changes_result_' . get_current_user_id();
	$notice = get_transient($key);

	if (!is_array($notice)) {
		return;
	}

	delete_transient($key);

	$class = $notice[0] == 'error' ? 'notice-error' : 'notice-success';
	echo '<div class="notice ' . $class . ' is-dismissible"><p>' . esc_html($notice[1]) . '</p></div>';
}
