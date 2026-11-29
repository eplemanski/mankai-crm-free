<?php
/**
 * System Health - admin portal page renderer.
 *
 * Renders the results of mankai_portal_run_health_checks() (see health.php) grouped
 * by category, using admin chrome plus the scoped system-health surface CSS
 * (cp-surfaces-system-health).
 *
 * Read-only diagnostics: no destructive actions, no live integration network
 * calls on load (live connectivity tests are added in a later hardening pass).
 * The one write is the per-job Retry button under the background-queue check
 * (audit B5-24): an explicit POST handled by job-retry.php, never automatic.
 *
 * @package Mankai\SystemHealth
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Map a health status to the canonical admin status-pill modifier class.
 *
 * @param string $status ok|warn|fail.
 * @return string CSS class.
 */
function mankai_portal_health_status_pill_class( $status ) {
	switch ( $status ) {
		case MANKAI_HEALTH_FAIL:
			return 'cp-admin-status cp-admin-status--danger cp-admin-status--solid';
		case MANKAI_HEALTH_WARN:
			return 'cp-admin-status cp-admin-status--warning cp-admin-status--solid';
		default:
			return 'cp-admin-status cp-admin-status--success cp-admin-status--solid';
	}
}

/**
 * Human label for a status.
 *
 * @param string $status ok|warn|fail.
 * @return string
 */
function mankai_portal_health_status_label( $status ) {
	switch ( $status ) {
		case MANKAI_HEALTH_FAIL:
			return __( 'Fail', 'mankai-crm' );
		case MANKAI_HEALTH_WARN:
			return __( 'Warn', 'mankai-crm' );
		default:
			return _x( 'OK', 'status: a check passed', 'mankai-crm' );
	}
}

/**
 * Ordered group keys → human labels.
 *
 * @return array<string,string>
 */
function mankai_portal_health_group_labels() {
	return array(
		'environment'  => __( 'Environment', 'mankai-crm' ),
		'filesystem'   => __( 'Filesystem', 'mankai-crm' ),
		'routing'      => __( 'Routing', 'mankai-crm' ),
		'assets'       => __( 'Assets', 'mankai-crm' ),
		'integrations' => __( 'Integrations', 'mankai-crm' ),
		'database'     => __( 'Database', 'mankai-crm' ),
	);
}

/**
 * The checks cut into the page's groups, in the page's order; a group with no check is left out.
 *
 * @param array $checks Check rows (mankai_portal_run_health_checks()).
 * @return array<string,array{label:string,rows:array}> Group key => its label and its rows.
 */
function mankai_portal_health_grouped( array $checks ) {
	$out = array();
	foreach ( mankai_portal_health_group_labels() as $group_key => $group_label ) {
		$rows = array_values(
			array_filter(
				$checks,
				static function ( $c ) use ( $group_key ) {
					return ( $c['group'] ?? '' ) === $group_key;
				}
			)
		);
		if ( $rows ) {
			$out[ $group_key ] = array(
				'label' => $group_label,
				'rows'  => $rows,
			);
		}
	}
	return $out;
}

/**
 * The summary strip's two sentences.
 *
 * @param array $summary Summary counts (mankai_portal_health_summary()).
 * @return array{headline:string,counts:string}
 */
function mankai_portal_health_summary_words( array $summary ) {
	$attention = (int) $summary['warn'] + (int) $summary['fail'];
	return array(
		'headline' => MANKAI_HEALTH_OK === $summary['overall']
			? __( 'All systems healthy.', 'mankai-crm' )
			: sprintf(
				/* translators: %d: number of checks needing attention */
				_n( '%d issue needs attention.', '%d issues need attention.', $attention, 'mankai-crm' ),
				$attention
			),
		'counts'   => sprintf(
			/* translators: 1: ok count, 2: warn count, 3: fail count */
			__( 'OK %1$d · Warn %2$d · Fail %3$d', 'mankai-crm' ),
			(int) $summary['ok'],
			(int) $summary['warn'],
			(int) $summary['fail']
		),
	);
}

/**
 * The Force refresh link: clears the caches through admin-post, with its nonce.
 *
 * @return string
 */
function mankai_portal_health_refresh_url() {
	return wp_nonce_url( admin_url( 'admin-post.php?action=mankai_portal_force_refresh' ), 'mankai_portal_force_refresh' );
}

/**
 * Build the plaintext support report from check rows.
 *
 * @param array $checks  Check rows.
 * @param array $summary Summary counts.
 * @return string
 */
function mankai_portal_health_build_report( array $checks, array $summary ) {
	$lines   = array();
	$lines[] = __( 'Mankai CRM - System Health report', 'mankai-crm' );
	/* translators: %s: date and time in UTC. */
	$lines[] = sprintf( __( 'Generated: %s UTC', 'mankai-crm' ), gmdate( 'Y-m-d H:i:s' ) );
	/* translators: %s: plugin version number. */
	$lines[] = sprintf( __( 'Plugin: %s', 'mankai-crm' ), defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : __( 'unknown', 'mankai-crm' ) );
	/* translators: %s: site address. */
	$lines[] = sprintf( __( 'Site: %s', 'mankai-crm' ), home_url( '/' ) );
	/* translators: 1: overall status word, 2: number of checks ok, 3: number with warnings, 4: number failed. */
	$lines[] = sprintf( __( 'Overall: %1$s  (ok %2$d / warn %3$d / fail %4$d)', 'mankai-crm' ), strtoupper( $summary['overall'] ), $summary['ok'], $summary['warn'], $summary['fail'] );
	$lines[] = str_repeat( '-', 48 );

	$groups = mankai_portal_health_group_labels();
	foreach ( $groups as $group_key => $group_label ) {
		$group_rows = array_filter(
			$checks,
			static function ( $c ) use ( $group_key ) {
				return ( $c['group'] ?? '' ) === $group_key;
			}
		);
		if ( empty( $group_rows ) ) {
			continue;
		}
		$lines[] = '';
		$lines[] = '[' . $group_label . ']';
		foreach ( $group_rows as $c ) {
			$line = sprintf( '  %-5s  %s: %s', strtoupper( $c['status'] ), $c['label'], $c['value'] );
			if ( ! empty( $c['detail'] ) ) {
				$line .= ' - ' . $c['detail'];
			}
			$lines[] = $line;
		}
	}

	$report = implode( "\n", $lines );

	return function_exists( 'mankai_private_media_mask_text' ) ? mankai_private_media_mask_text( $report ) : $report;
}

/**
 * Failed background jobs, each with a Retry button or the reason it has none
 * (audit B5-24).
 *
 * The queue check says jobs died; this is where one can be re-queued. Retry is
 * a POST to admin-post.php (manage_options + a per-job nonce, job-retry.php)
 * and appears only when mankai_portal_jobs_retry_check() allows it; the handler
 * checks again, so a stale page cannot get past the policy. Payloads are never
 * shown - they can hold an address or a whole email body. Reuses the existing
 * test-row markup, so it needs no new CSS.
 *
 * @param int $limit Max jobs listed.
 * @return string HTML, or '' when nothing failed or the queue is unavailable.
 */
function mankai_portal_health_failed_jobs_html( $limit = 10 ) {
	$jobs = mankai_portal_health_failed_jobs( $limit );
	if ( empty( $jobs ) ) {
		return '';
	}

	$post_url = admin_url( 'admin-post.php' );
	$html     = '<span class="cp-syshealth-detail-note">' . esc_html( mankai_portal_health_failed_jobs_note() ) . '</span>';

	foreach ( $jobs as $job ) {
		$job_id = $job['id'];
		$html  .= '<div class="cp-syshealth-test">';
		$html  .= '<span class="cp-syshealth-test-result"><span class="description">' . esc_html( $job['summary'] ) . '</span></span>';
		if ( $job['retryable'] ) {
			$html .= '<form method="post" action="' . esc_url( $post_url ) . '">';
			$html .= '<input type="hidden" name="action" value="mankai_portal_health_retry_job" />';
			$html .= '<input type="hidden" name="job_id" value="' . esc_attr( (string) $job_id ) . '" />';
			$html .= wp_nonce_field( mankai_portal_health_job_retry_nonce_action( $job_id ), '_wpnonce', true, false );
			$html .= '<button type="submit" class="crm-btn crm-btn--secondary crm-btn--sm">' . esc_html__( 'Retry', 'mankai-crm' ) . '</button>';
			$html .= '</form>';
		} else {
			$html .= '<span class="cp-syshealth-test-result">';
			$html .= '<span class="cp-admin-status cp-admin-status--neutral">' . esc_html__( 'Not retryable', 'mankai-crm' ) . '</span>';
			$html .= '<span class="description">' . esc_html( $job['reason'] ) . '</span>';
			$html .= '</span>';
		}
		$html .= '</div>';
	}

	return $html;
}

/**
 * The sentence above the failed jobs.
 *
 * @return string
 */
function mankai_portal_health_failed_jobs_note() {
	return __( 'Newest failed jobs. Retry re-queues one job, and is offered only where its queue can safely run it again. Nothing retries on its own.', 'mankai-crm' );
}

/**
 * The newest failed background jobs as data: the sentence that names each, and whether Retry is offered or why not.
 * The page's markup (mankai_portal_health_failed_jobs_html()) and the app's resource are both built from this.
 *
 * @param int $limit Max jobs listed.
 * @return array<int,array{id:int,summary:string,retryable:bool,reason:string}> None when nothing failed or the queue is unavailable.
 */
function mankai_portal_health_failed_jobs( $limit = 10 ) {
	if ( ! function_exists( 'mankai_portal_jobs_recent_failed' )
		|| ! function_exists( 'mankai_portal_jobs_retry_check' )
		|| ! function_exists( 'mankai_portal_health_job_retry_nonce_action' ) ) {
		return array();
	}

	$jobs = array();
	foreach ( (array) mankai_portal_jobs_recent_failed( $limit ) as $row ) {
		$job_id = (int) $row['id'];
		$error  = trim( (string) ( $row['last_error'] ?? '' ) );
		if ( '' === $error ) {
			$error = __( 'no error recorded', 'mankai-crm' );
		}
		if ( strlen( $error ) > 140 ) {
			$error = substr( $error, 0, 137 ) . '...';
		}
		$summary = sprintf(
			/* translators: 1: queue, 2: job ID, 3: attempts, 4: max attempts, 5: entity ID, 6: UTC date-time, 7: last error */
			__( '%1$s #%2$d - attempts %3$d/%4$d - entity %5$d - failed %6$s UTC - %7$s', 'mankai-crm' ),
			sanitize_key( (string) $row['queue'] ),
			$job_id,
			(int) $row['attempts'],
			(int) $row['max_attempts'],
			(int) $row['entity_id'],
			(string) ( $row['updated_at'] ?? '' ),
			$error
		);
		$check  = mankai_portal_jobs_retry_check( $row );
		$jobs[] = array(
			'id'        => $job_id,
			'summary'   => $summary,
			'retryable' => ! empty( $check['retryable'] ),
			'reason'    => (string) ( $check['reason'] ?? '' ),
		);
	}

	return $jobs;
}

/**
 * What some rows show under their result: the failed jobs with Retry (job_queues, audit B5-24), and
 * the move of the private folder into uploads (private_media_root, private-media/storage-move-admin.php).
 *
 * @param string $check_id Check id.
 * @return void
 */
function mankai_portal_health_row_extras( $check_id ) {
	if ( 'job_queues' === $check_id ) {
		echo mankai_portal_health_failed_jobs_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped as built.
	}
	if ( 'private_media_root' === $check_id && function_exists( 'mankai_private_media_move_panel' ) ) {
		mankai_private_media_move_panel();
	}
	$link = mankai_portal_health_row_link( $check_id );
	if ( $link ) {
		echo '<div class="cp-syshealth-test"><a href="' . esc_url( $link['url'] ) . '" class="crm-btn crm-btn--secondary crm-btn--sm">' . esc_html( $link['label'] ) . '</a></div>';
	}
}

/**
 * MkPortal shell: the shared Settings command bar, carrying System Health's two
 * page actions (Force refresh, Copy report).
 *
 * System Health is a Settings-rail tab, not a slide-over, so it renders the very
 * same bar every sibling tab renders — mankai_portal_admin_register_settings_shell_command_bar()
 * in shell/settings-tabs.php. That bar is `--hub-list`, which shell/top-nav.css
 * flattens into an in-flow page row inside the content column: left-aligned
 * title, actions at the end, mobile back-to-dashboard lead, profile toggle. No
 * close affordance, because there is nothing to close out of.
 *
 * It used to hand-roll a three-column bar of its own, and that caused both of
 * the bugs this replaces:
 *
 * 1. The "✕ Close" control. The left column called
 *    mankai_admin_portal_echo_context_command_bar_back_link(), whose `variant`
 *    DEFAULTS to `close` (shell/shell.php) — so despite being handed
 *    "Back to Settings" labels it rendered a dashicons-no-alt ✕ + "Close",
 *    the chrome of a standalone/modal admin page.
 * 2. The clipped top of the page. That bar carried neither `--hub-list` nor
 *    `--portal-settings-hub`, so the flattening rule in shell/top-nav.css never
 *    matched it and the unified-chrome rule left it `position: fixed`, full
 *    viewport width, over the settings rail. A fixed bar is paid for by
 *    `.cp-admin-portal-content { padding-top: var(--cpa-chrome-height) }` — and
 *    surfaces/system-health.css sets `padding: 0 !important` on that same
 *    element, which wins. Nothing reserved the 60px, so the page's first card
 *    (the red summary strip on a failing site) rendered underneath the bar with
 *    only a sliver showing.
 *
 * @param array<string, string> $args Optional. `back_url` is accepted and
 *                                    ignored: an in-rail tab has no Back/Close.
 */
function mankai_portal_admin_register_system_health_shell_command_bar( array $args = array() ) {
	unset( $args );

	if ( ! defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) || ! MANKAI_ADMIN_PORTAL_ACTIVE
		|| ! function_exists( 'mankai_portal_admin_register_settings_shell_command_bar' ) ) {
		return;
	}

	// Rendered in the actions rail, where a sibling tab puts its Save.
	$refresh_url = mankai_portal_health_refresh_url();

	$actions  = '<a href="' . esc_url( $refresh_url ) . '" class="cp-ap-context-command-bar__item" title="' . esc_attr__( 'Clears OPcache, object and asset caches so a new build takes effect. No data is lost.', 'mankai-crm' ) . '">';
	$actions .= '<span class="dashicons dashicons-update" aria-hidden="true"></span><span class="cp-ap-context-command-bar__label">' . esc_html__( 'Force refresh', 'mankai-crm' ) . '</span></a>';
	$actions .= '<button type="button" id="cp-syshealth-copy" class="cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary cp-ap-context-command-bar__save-cta" data-copied-label="' . esc_attr__( 'Copied!', 'mankai-crm' ) . '">';
	$actions .= '<span class="dashicons dashicons-clipboard" aria-hidden="true"></span><span class="cp-ap-context-command-bar__label">' . esc_html__( 'Copy report', 'mankai-crm' ) . '</span></button>';

	/*
	 * `portal-settings`, not `system-health`, is deliberate. The white band,
	 * hairline, 64px height, left-aligned 22px title and end-aligned actions of
	 * the Settings bar are granted by one id-specificity block in
	 * shell/command-bar.css keyed on
	 * #cp-ap-context-command-bar:is([data-cp-shell-context="portal-settings"],[data-cp-shell-context="website"]).
	 * A private slug would fall through to the generic --hub-list flattening
	 * (transparent, 68px, 22px top padding) and this tab would sit a few pixels
	 * off from its siblings. It is also the slug that opts the bar into scroll
	 * work mode (mankai_admin_portal_get_context_command_bar_work_mode_contexts).
	 * Nothing keys behaviour off `system-health` here; the route still does.
	 */
	mankai_portal_admin_register_settings_shell_command_bar(
		array(

			/*
			System Health is a pageless rail parent now; this is its Diagnostics
				child, and the bar title matches the rail row the way every other
				settings child page does. The route and browser title stay
				`system-health` / "System Health".
			*/
			'tab_label'     => __( 'Diagnostics', 'mankai-crm' ),
			'show_save'     => false,
			'context'       => 'portal-settings',
			'pre_save_html' => $actions,
		)
	);
}

/**
 * The data assets/js/system-health.js reads (the connection test's address, nonce and words).
 *
 * @return array<string, string>
 */
function mankai_portal_system_health_conn_data() {
	return array(
		'url'           => admin_url( 'admin-ajax.php' ),
		'nonce'         => wp_create_nonce( 'mankai_portal_health_test' ),
		'ok'            => _x( 'OK', 'status: a check passed', 'mankai-crm' ),
		'fail'          => __( 'Fail', 'mankai-crm' ),
		'requestFailed' => __( 'Request failed.', 'mankai-crm' ),
		'networkError'  => __( 'Network error.', 'mankai-crm' ),
	);
}

/**
 * Render the System Health portal page (route: system-health).
 *
 * Echoes the page body; the portal shell wraps it.
 */
function mankai_portal_admin_system_health_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		echo '<p>' . esc_html__( 'You do not have permission to access this page.', 'mankai-crm' ) . '</p>';
		return;
	}

	if ( ! function_exists( 'mankai_portal_run_health_checks' ) ) {
		echo '<div class="wrap admin-page-layout cp-admin-wrap cp-syshealth-page cp-syshealth-page--flat"><div class="cp-syshealth-stack"><p class="cps-hint">' . esc_html__( 'Health-check engine is unavailable.', 'mankai-crm' ) . '</p></div></div>';
		return;
	}

	$checks  = mankai_portal_run_health_checks();
	$summary = mankai_portal_health_summary( $checks );
	$report  = mankai_portal_health_build_report( $checks, $summary );
	$words   = mankai_portal_health_summary_words( $summary );

	// Integrations that expose an explicit, button-gated live connectivity test.
	$testable = function_exists( 'mankai_portal_health_testable_integrations' )
		? mankai_portal_health_testable_integrations()
		: array();

	$banner_pill_class = mankai_portal_health_status_pill_class( $summary['overall'] );

	$portal_shell = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_set_context_command_bar' );

	if ( $portal_shell ) {
		mankai_portal_admin_register_system_health_shell_command_bar();
	}

	echo '<div class="wrap admin-page-layout cp-admin-wrap cp-syshealth-page cp-syshealth-page--flat' . ( $portal_shell ? ' cp-syshealth-page--shell-command-bar' : '' ) . '">';
	echo '<div class="cp-syshealth-stack">';

	// Confirmation after a manual Force refresh.
	if ( isset( $_GET['cp_cache'] ) && 'flushed' === sanitize_key( wp_unslash( $_GET['cp_cache'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a notice flag in the address; it changes nothing.
		echo '<div class="cp-syshealth-summary cp-syshealth-summary--ok" role="status">';
		echo '<div class="cp-syshealth-summary__main">';
		echo '<span class="cp-admin-status cp-admin-status--success">' . esc_html__( 'Done', 'mankai-crm' ) . '</span>';
		echo '<span class="cp-syshealth-summary__headline">' . esc_html__( 'Caches cleared. Reload any open CRM tab to see the latest build.', 'mankai-crm' ) . '</span>';
		echo '</div></div>';
	}

	// Result of a per-job Retry press (job-retry.php redirects back here).
	if ( isset( $_GET['cp_job_retry'] ) && function_exists( 'mankai_portal_health_job_retry_notice' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a notice flag in the address; it changes nothing.
		$retry_notice = mankai_portal_health_job_retry_notice(
			sanitize_key( wp_unslash( $_GET['cp_job_retry'] ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- as above.
			isset( $_GET['cp_job_id'] ) ? absint( wp_unslash( $_GET['cp_job_id'] ) ) : 0 // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- as above.
		);
		$retry_ok     = ( 'ok' === $retry_notice['tone'] );
		echo '<div class="cp-syshealth-summary cp-syshealth-summary--' . ( $retry_ok ? 'ok' : 'warn' ) . '" role="status">';
		echo '<div class="cp-syshealth-summary__main">';
		echo '<span class="cp-admin-status ' . ( $retry_ok ? 'cp-admin-status--success' : 'cp-admin-status--warning' ) . '">' . esc_html( $retry_notice['label'] ) . '</span>';
		echo '<span class="cp-syshealth-summary__headline">' . esc_html( $retry_notice['message'] ) . '</span>';
		echo '</div></div>';
	}

	// Summary strip.
	$summary_tone = in_array( $summary['overall'], array( MANKAI_HEALTH_OK, MANKAI_HEALTH_WARN, MANKAI_HEALTH_FAIL ), true )
		? $summary['overall']
		: MANKAI_HEALTH_OK;
	echo '<div class="cp-syshealth-summary cp-syshealth-summary--' . esc_attr( $summary_tone ) . '">';
	echo '<div class="cp-syshealth-summary__main">';
	echo '<span class="' . esc_attr( $banner_pill_class ) . '">' . esc_html( mankai_portal_health_status_label( $summary['overall'] ) ) . '</span>';
	echo '<span class="cp-syshealth-summary__headline">' . esc_html( $words['headline'] ) . '</span>';
	echo '<span class="cp-syshealth-summary__counts">' . esc_html( $words['counts'] ) . '</span>';
	if ( ! $portal_shell ) {
		$refresh_url = mankai_portal_health_refresh_url();
		echo '<a href="' . esc_url( $refresh_url ) . '" class="crm-btn crm-btn--secondary crm-btn--sm cp-syshealth-summary__refresh" title="' . esc_attr__( 'Clears OPcache, object and asset caches so a new build takes effect. No data is lost.', 'mankai-crm' ) . '">' . esc_html__( 'Force refresh', 'mankai-crm' ) . '</a>';
		echo '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm cp-syshealth-summary__copy" id="cp-syshealth-copy" data-copied-label="' . esc_attr__( 'Copied!', 'mankai-crm' ) . '">' . esc_html__( 'Copy report', 'mankai-crm' ) . '</button>';
	}
	echo '</div>';
	echo '</div>';
	echo '<textarea id="cp-syshealth-report" class="cp-syshealth-report-source" readonly aria-hidden="true" tabindex="-1">' . esc_textarea( $report ) . '</textarea>';

	// One flat panel per group (no repeated column headers).
	foreach ( mankai_portal_health_grouped( $checks ) as $group ) {
		$group_rows = $group['rows'];

		echo '<fieldset class="cp-syshealth-panel">';
		echo '<legend class="cp-syshealth-panel__header"><span class="cp-syshealth-panel__title">' . esc_html( $group['label'] ) . '</span></legend>';
		echo '<div class="cp-syshealth-panel__body">';
		echo '<ul class="cp-syshealth-list">';
		foreach ( $group_rows as $c ) {
			$pill = mankai_portal_health_status_pill_class( $c['status'] );
			echo '<li class="cp-syshealth-row">';
			echo '<div class="cp-syshealth-row__check"><span class="cp-syshealth-check-label">' . esc_html( $c['label'] ) . '</span></div>';
			echo '<div class="cp-syshealth-row__status"><span class="' . esc_attr( $pill ) . '">' . esc_html( mankai_portal_health_status_label( $c['status'] ) ) . '</span></div>';
			echo '<div class="cp-syshealth-row__detail">';
			if ( '' !== (string) $c['value'] ) {
				echo '<span class="cp-syshealth-detail-value">' . esc_html( $c['value'] ) . '</span>';
			}
			if ( '' !== (string) $c['detail'] ) {
				echo '<span class="cp-syshealth-detail-note">' . esc_html( $c['detail'] ) . '</span>';
			}

			$check_id = (string) ( $c['id'] ?? '' );
			if ( isset( $testable[ $check_id ] ) ) {
				echo '<div class="cp-syshealth-test">';
				echo '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm cp-syshealth-test-btn" data-cp-conn-test="' . esc_attr( $check_id ) . '" data-busy-label="' . esc_attr__( 'Testing…', 'mankai-crm' ) . '">' . esc_html__( 'Test connection', 'mankai-crm' ) . '</button>';
				echo '<span class="cp-syshealth-test-result" data-for="' . esc_attr( $check_id ) . '" aria-live="polite"></span>';
				echo '</div>';
			}
			mankai_portal_health_row_extras( $check_id );
			echo '</div>';
			echo '</li>';
		}
		echo '</ul>';
		echo '</div>'; // .cp-syshealth-panel__body
		echo '</fieldset>';
	}

	echo '</div>'; // .cp-syshealth-stack

	// Live connectivity tests (button-gated; no calls on page load) and copy-to-clipboard.
	$health_globals = array();
	if ( ! empty( $testable ) ) {
		$health_globals['mankaiSysHealthConn'] = mankai_portal_system_health_conn_data();
	}
	mankai_portal_print_script_file( 'mankai-system-health', 'assets/js/system-health.js', $health_globals );

	echo '</div>'; // .cp-syshealth-page
}
