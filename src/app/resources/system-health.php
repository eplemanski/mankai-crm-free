<?php
/**
 * Resource `system-health`: the System Health page (route `system-health`, src/features/system-health/) as data.
 *
 * `list` runs the page's own checks (mankai_portal_run_health_checks()) on the server and sends each row's
 * status and words, grouped as the page groups them, with the summary strip, the plain-text report the Copy
 * button copies, the failed background jobs, and the notices the page's address asks for. The browser decides
 * nothing: a row's status, its pill and every sentence come from the page's own functions. `test` is the
 * Test connection button: it calls the function the page's admin-ajax handler calls
 * (mankai_portal_health_test_connection()), one live call to one integration, only when it is pressed.
 * Force refresh and a job's Retry stay the links and the form the PHP page prints: the list sends their
 * addresses and nonces, and their handlers (admin-post) are the page's.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_portal_lazy_require( 'features/system-health/renderer.php' );

/**
 * Permission for every operation here: the page's and its handlers', whoever manages the studio.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_system_health_may_manage( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * A row's status: the key, the word and the pill's classes, all from the page's functions.
 *
 * @param string $status ok, warn or fail.
 * @return array<string,string>
 */
function mankai_app_shape_health_status( $status ) {
	return array(
		'key'  => (string) $status,
		'text' => mankai_portal_health_status_label( $status ),
		'pill' => mankai_portal_health_status_pill_class( $status ),
	);
}

/**
 * One check, as the page prints its row.
 *
 * @param array<string,mixed> $c       A check row.
 * @param array<string,mixed> $testable Integrations with a Test connection button (id => label).
 * @param array<int,array>    $jobs    The failed background jobs (data), shown under the queue check.
 * @return array<string,mixed>
 */
function mankai_app_shape_health_row( array $c, array $testable, array $jobs ) {
	$id = (string) ( $c['id'] ?? '' );
	return array(
		'id'     => $id,
		'label'  => (string) $c['label'],
		'status' => mankai_app_shape_health_status( (string) $c['status'] ),
		'value'  => (string) $c['value'],
		'detail' => (string) $c['detail'],
		'test'   => isset( $testable[ $id ] ),
		'jobs'   => 'job_queues' === $id ? $jobs : array(),
	);
}

/**
 * One failed job: its sentence, and Retry (the form's job id and nonce) or why there is none.
 *
 * @param array<string,mixed> $job From mankai_portal_health_failed_jobs().
 * @return array<string,mixed>
 */
function mankai_app_shape_health_job( array $job ) {
	return array(
		'summary' => $job['summary'],
		'retry'   => $job['retryable']
			? array(
				'job_id' => $job['id'],
				'nonce'  => wp_create_nonce( mankai_portal_health_job_retry_nonce_action( $job['id'] ) ),
			)
			: null,
		'reason'  => $job['reason'],
	);
}

/**
 * The notices the page's address asks for: caches cleared after Force refresh (`cp_cache=flushed`) and the result
 * of a job's Retry (`cp_job_retry`, `cp_job_id`).
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return array<int,array<string,string>> Each `kind` (cache or retry), `tone` (ok or warn), `label`, `message`.
 */
function mankai_app_system_health_notices( array $args ) {
	$notices = array();
	if ( 'flushed' === (string) ( $args['cp_cache'] ?? '' ) ) {
		$notices[] = array(
			'kind'    => 'cache',
			'tone'    => 'ok',
			'label'   => __( 'Done', 'mankai-crm' ),
			'message' => __( 'Caches cleared. Reload any open CRM tab to see the latest build.', 'mankai-crm' ),
		);
	}
	if ( '' !== (string) ( $args['cp_job_retry'] ?? '' ) ) {
		$notice    = mankai_portal_health_job_retry_notice( (string) $args['cp_job_retry'], (int) ( $args['cp_job_id'] ?? 0 ) );
		$notices[] = array(
			'kind'    => 'retry',
			'tone'    => (string) $notice['tone'],
			'label'   => (string) $notice['label'],
			'message' => (string) $notice['message'],
		);
	}
	return $notices;
}

/**
 * `list`: every check, run now, grouped as the page groups them.
 *
 * @param array<string,mixed> $args `cp_cache`, `cp_job_retry`, `cp_job_id`: the page's notice arguments.
 * @return array<string,mixed>
 */
function mankai_app_system_health_op_list( array $args ) {
	if ( ! function_exists( 'mankai_portal_run_health_checks' ) ) {
		return mankai_app_fail( 'server', __( 'Health-check engine is unavailable.', 'mankai-crm' ) );
	}
	$checks   = mankai_portal_run_health_checks();
	$summary  = mankai_portal_health_summary( $checks );
	$words    = mankai_portal_health_summary_words( $summary );
	$testable = function_exists( 'mankai_portal_health_testable_integrations' ) ? mankai_portal_health_testable_integrations() : array();
	$jobs     = array_map( 'mankai_app_shape_health_job', mankai_portal_health_failed_jobs() );
	$groups   = array();
	foreach ( mankai_portal_health_grouped( $checks ) as $key => $group ) {
		$groups[] = array(
			'key'   => (string) $key,
			'label' => $group['label'],
			'rows'  => array_map(
				static function ( $c ) use ( $testable, $jobs ) {
					return mankai_app_shape_health_row( $c, $testable, $jobs );
				},
				$group['rows']
			),
		);
	}
	$tone            = in_array( $summary['overall'], array( MANKAI_HEALTH_OK, MANKAI_HEALTH_WARN, MANKAI_HEALTH_FAIL ), true ) ? $summary['overall'] : MANKAI_HEALTH_OK;
	$meta            = array(
		'may'         => array( 'test' => (bool) $testable ),
		'fail'        => mankai_app_shape_health_status( MANKAI_HEALTH_FAIL ),
		'summary'     => array(
			'tone'     => (string) $tone,
			'status'   => mankai_app_shape_health_status( (string) $summary['overall'] ),
			'headline' => $words['headline'],
			'counts'   => $words['counts'],
		),
		'notices'     => mankai_app_system_health_notices( $args ),
		'report'      => mankai_portal_health_build_report( $checks, $summary ),
		'back'        => mankai_app_url( mankai_admin_portal_url() ),
		'refresh_url' => mankai_app_url( mankai_portal_health_refresh_url() ),
		'post_url'    => mankai_app_url( admin_url( 'admin-post.php' ) ),
		'jobs_note'   => mankai_portal_health_failed_jobs_note(),
		'move'        => mankai_app_system_health_move_panel(),
		'switch'      => mankai_app_system_health_switch_link(),
	);
	$meta['version'] = mankai_app_version_of( array( $groups, $meta['summary'], $meta['notices'], $meta['move'], $meta['switch'] ) );
	return mankai_app_ok( $groups, $meta );
}

/**
 * The link under the Browser-drawn screens row (Turn off or Turn on), as the page prints it: its words and its
 * admin-post address with the nonce.
 *
 * @return array{label:string,url:string}|null
 */
function mankai_app_system_health_switch_link() {
	$link = mankai_portal_health_row_link( 'app_screens' );
	return $link ? array(
		'label' => $link['label'],
		'url'   => mankai_app_url( $link['url'] ),
	) : null;
}

/**
 * The private folder's Move panel the page prints under that check (mankai_portal_health_row_extras()): its markup and
 * its script, as the pane model carries server-made markup (mankai_app_pane_html() refuses anything that could run
 * code), or null when the panel has nothing to show or could not be carried.
 *
 * @return array{html:string,scripts:array<int,array<string,mixed>>}|null
 */
function mankai_app_system_health_move_panel() {
	if ( ! function_exists( 'mankai_private_media_move_panel' ) || ! function_exists( 'mankai_app_pane_html' ) ) {
		return null;
	}
	$made = mankai_app_pane_html( 'mankai_private_media_move_panel' );
	if ( null === $made || '' === trim( (string) $made['html'] ) ) {
		return null;
	}
	return array(
		'html'    => (string) $made['html'],
		'scripts' => array_values( (array) $made['scripts'] ),
	);
}

/**
 * `test`: one live connection test, on request.
 *
 * @param array<string,mixed> $args `which`: stripe, paypal or smtp.
 * @return array<string,mixed> `data` { ok, message, status }.
 */
function mankai_app_system_health_op_test( array $args ) {
	$which = (string) ( $args['which'] ?? '' );
	if ( ! array_key_exists( $which, mankai_portal_health_testable_integrations() ) ) {
		return mankai_app_fail( 'invalid', __( 'Unknown integration.', 'mankai-crm' ), array( 'which' => __( 'Unknown integration.', 'mankai-crm' ) ) );
	}
	$result = mankai_portal_health_test_connection( $which );
	$ok     = ! empty( $result['ok'] );
	return mankai_app_ok(
		array(
			'which'   => $which,
			'ok'      => $ok,
			'message' => (string) ( $result['message'] ?? '' ),
			'status'  => array(
				'text' => $ok ? _x( 'OK', 'status: a check passed', 'mankai-crm' ) : __( 'Fail', 'mankai-crm' ),
				'pill' => mankai_portal_health_status_pill_class( $ok ? MANKAI_HEALTH_OK : MANKAI_HEALTH_FAIL ),
			),
		)
	);
}

/**
 * `strings`: the words the page prints that are not in a check.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_system_health_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'title'         => __( 'System Health', 'mankai-crm' ),
			'tab'           => __( 'Diagnostics', 'mankai-crm' ),
			'back'          => __( 'Back to dashboard', 'mankai-crm' ),
			'back_short'    => __( 'Back', 'mankai-crm' ),
			'refresh'       => __( 'Force refresh', 'mankai-crm' ),
			'refresh_title' => __( 'Clears OPcache, object and asset caches so a new build takes effect. No data is lost.', 'mankai-crm' ),
			'copy'          => __( 'Copy report', 'mankai-crm' ),
			'copied'        => __( 'Copied!', 'mankai-crm' ),
			'test'          => __( 'Test connection', 'mankai-crm' ),
			'testing'       => __( 'Testing…', 'mankai-crm' ),
			'test_failed'   => __( 'Request failed.', 'mankai-crm' ),
			'network_error' => __( 'Network error.', 'mankai-crm' ),
			'retry_job'     => __( 'Retry', 'mankai-crm' ),
			'not_retryable' => __( 'Not retryable', 'mankai-crm' ),
			'load_failed'   => __( 'System health could not be loaded.', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'system-health' ) )
	);
}
