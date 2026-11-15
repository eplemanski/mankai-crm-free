<?php
/**
 * System Health - retry one failed background job (audit B5-24).
 *
 * The only write the System Health page can make, and only on an explicit
 * button press: re-queue ONE failed job whose queue handler is safe to run
 * again. The decision and the write live in core/jobs.php
 * (mankai_portal_jobs_retry_check() / mankai_portal_jobs_retry()), shared with
 * `wp mankai jobs-retry`, so this file is only capability, nonce, method and
 * redirect. Nothing retries automatically.
 *
 * Loaded from connectivity.php (eager) because admin-post.php requests never
 * route to the lazily loaded renderer.
 *
 * @package Mankai\SystemHealth
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Nonce action for retrying one job, scoped to its ID so a nonce minted for
 * one row cannot re-queue another.
 *
 * @param int $job_id Job ID.
 * @return string
 */
function mankai_portal_health_job_retry_nonce_action( $job_id ) {
	return 'mankai_portal_health_retry_job_' . absint( $job_id );
}

/**
 * Operator-facing notice for a retry result code.
 *
 * @param string $code   Result code from mankai_portal_jobs_retry().
 * @param int    $job_id Job ID.
 * @return array{tone:string,label:string,message:string} tone is ok|warn.
 */
function mankai_portal_health_job_retry_notice( $code, $job_id ) {
	$job_id = absint( $job_id );

	switch ( sanitize_key( (string) $code ) ) {
		case 'queued':
			return array(
				'tone'    => 'ok',
				'label'   => __( 'Queued', 'mankai-crm' ),
				/* translators: %d: job ID */
				'message' => sprintf( __( 'Job #%d re-queued. It runs on the next queue pass.', 'mankai-crm' ), $job_id ),
			);
		case 'already_queued':
			return array(
				'tone'    => 'ok',
				'label'   => __( 'No change', 'mankai-crm' ),
				/* translators: %d: job ID */
				'message' => sprintf( __( 'Job #%d is already queued. Nothing was changed.', 'mankai-crm' ), $job_id ),
			);
		case 'not_retryable':
			return array(
				'tone'    => 'warn',
				'label'   => __( 'Not retried', 'mankai-crm' ),
				/* translators: %d: job ID */
				'message' => sprintf( __( 'Job #%d was not retried: its queue cannot safely run it again.', 'mankai-crm' ), $job_id ),
			);
		case 'duplicate_live':
			return array(
				'tone'    => 'warn',
				'label'   => __( 'Not retried', 'mankai-crm' ),
				/* translators: %d: job ID */
				'message' => sprintf( __( 'Job #%d was not retried: the same work is already queued.', 'mankai-crm' ), $job_id ),
			);
		case 'not_failed':
			return array(
				'tone'    => 'warn',
				'label'   => __( 'Not retried', 'mankai-crm' ),
				/* translators: %d: job ID */
				'message' => sprintf( __( 'Job #%d was not retried: it is no longer a failed job.', 'mankai-crm' ), $job_id ),
			);
		case 'not_found':
			return array(
				'tone'    => 'warn',
				'label'   => __( 'Not retried', 'mankai-crm' ),
				/* translators: %d: job ID */
				'message' => sprintf( __( 'Job #%d no longer exists.', 'mankai-crm' ), $job_id ),
			);
	}

	return array(
		'tone'    => 'warn',
		'label'   => __( 'Not retried', 'mankai-crm' ),
		'message' => __( 'Retry is unavailable: the jobs table could not be reached.', 'mankai-crm' ),
	);
}

/**
 * Admin-post: re-queue one failed job, then return to System Health.
 *
 * Requires manage_options, POST only, per-job nonce. The policy is re-checked inside
 * mankai_portal_jobs_retry(), so a stale page or a hand-built request cannot
 * retry a job the list would not have offered.
 *
 * @return void
 */
function mankai_portal_health_handle_job_retry() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do this.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}

	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
	if ( 'POST' !== $method ) {
		wp_die( esc_html__( 'Retry must be submitted from the System Health page.', 'mankai-crm' ), '', array( 'response' => 405 ) );
	}

	$job_id = isset( $_POST['job_id'] ) ? absint( wp_unslash( $_POST['job_id'] ) ) : 0;
	check_admin_referer( mankai_portal_health_job_retry_nonce_action( $job_id ) );

	$result = function_exists( 'mankai_portal_jobs_retry' )
		? mankai_portal_jobs_retry(
			$job_id,
			array(
				'actor_user_id' => get_current_user_id(),
				'source'        => 'system_health',
			)
		)
		: array( 'code' => 'unavailable' );

	$base = function_exists( 'mankai_admin_portal_url' )
		? mankai_admin_portal_url( 'system-health' )
		: admin_url( 'admin.php?page=mankai' );

	wp_safe_redirect(
		add_query_arg(
			array(
				'cp_job_retry' => sanitize_key( (string) ( $result['code'] ?? 'unavailable' ) ),
				'cp_job_id'    => $job_id,
			),
			$base
		)
	);
	exit;
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'admin_post_mankai_portal_health_retry_job', 'mankai_portal_health_handle_job_retry' );
}
