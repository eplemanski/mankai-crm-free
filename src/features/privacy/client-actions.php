<?php
/**
 * The personal-data tools in the Clients pane: export a client's data and erase it, from the client's own
 * pane, through WordPress's privacy requests.
 *
 * What the owner sees: an Actions menu on the client (or lead) pane with Export personal data and Erase
 * personal data, a "Personal data" section with where each request stands, and a confirm that says what will
 * happen before anything is sent or done. The pane's script is assets/js/client-privacy.js.
 *
 * Every handler checks the nonce, then who may use it (manage_options plus WordPress's own privacy
 * capabilities), then reads the client's address from the client's own record: the id is the only thing taken
 * from the browser. The export and erase steps run only for a request the person confirmed.
 *
 * Loaded on the Clients and Leads routes and for the actions below (src/core/lazy-staff-map.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_privacy_load( 'client-requests.php' );
mankai_privacy_load( 'client-copy.php' );
mankai_privacy_load( 'client-steps.php' );

/**
 * The gate every handler goes through: the nonce, then the permission for this kind of request.
 * Anything refused is answered here, so the handler only runs for an allowed request. Whom the request is about is
 * not looked up here: the steps of a confirmed request are authorised by the request (a lead's record is gone by the
 * last step of its erase), and the handlers that start or resend one look the person up with
 * mankai_privacy_client_ajax_subject().
 *
 * @param string $type export or erase when the handler is for one kind only; '' reads it from the request.
 * @return array{type:string,kind:string,id:int} The kind of request and the record the pane posted (user or lead, and its id).
 */
function mankai_privacy_client_ajax_gate( $type = '' ) {
	check_ajax_referer( 'mankai_privacy_client', 'nonce' );
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce was checked on the line above.
	$type = '' !== $type ? $type : ( isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '' );
	$kind = isset( $_POST['kind'] ) && 'lead' === sanitize_key( wp_unslash( $_POST['kind'] ) ) ? 'lead' : 'user';
	$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	if ( ! isset( mankai_privacy_client_types()[ $type ] ) ) {
		wp_send_json_error( array( 'message' => __( 'That is not a request Mankai can work on.', 'mankai-crm' ) ) );
	}
	if ( ! mankai_privacy_client_user_can( $type ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'mankai-crm' ) ), 403 );
	}
	return array(
		'type' => $type,
		'kind' => $kind,
		'id'   => $id,
	);
}

/**
 * The person a gate's record is: their own address and name, read from the record (never from the request).
 * A person the tools cannot serve (no email, a staff address, already erased) is answered here.
 *
 * @param array $gate From mankai_privacy_client_ajax_gate().
 * @return array From mankai_privacy_client_subject().
 */
function mankai_privacy_client_ajax_subject( array $gate ) {
	$subject = mankai_privacy_client_subject( $gate['kind'], $gate['id'] );
	if ( is_wp_error( $subject ) ) {
		wp_send_json_error( array( 'message' => $subject->get_error_message() ) );
	}
	return $subject;
}

/**
 * Answers a handler with the person's refreshed status lines (or the reason it failed).
 *
 * @param array<string,mixed>|WP_Error $result What the handler did: an array to send with the status, or an error.
 * @param array                        $gate   From mankai_privacy_client_ajax_gate().
 * @return void
 */
function mankai_privacy_client_ajax_reply( $result, array $gate ) {
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}
	$payload = mankai_privacy_client_status_payload( $gate['kind'], $gate['id'] );
	wp_send_json_success(
		array_merge(
			(array) $result,
			array( 'privacy' => is_wp_error( $payload ) ? null : $payload )
		)
	);
}

/**
 * AJAX: where this person's export and erase requests stand (the pane asks when it opens a person).
 *
 * @return void
 */
function mankai_privacy_ajax_client_status() {
	check_ajax_referer( 'mankai_privacy_client', 'nonce' );
	if ( ! mankai_privacy_client_user_can( 'export' ) && ! mankai_privacy_client_user_can( 'erase' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'mankai-crm' ) ), 403 );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce was checked above.
	$kind = isset( $_POST['kind'] ) && 'lead' === sanitize_key( wp_unslash( $_POST['kind'] ) ) ? 'lead' : 'user';
	$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	$payload = mankai_privacy_client_status_payload( $kind, $id );
	if ( is_wp_error( $payload ) ) {
		// Not an error: this person has nothing to export or erase (no email, a staff account, already erased). The pane says why.
		wp_send_json_success(
			array(
				'privacy' => null,
				'message' => $payload->get_error_message(),
			)
		);
	}
	wp_send_json_success( array( 'privacy' => $payload ) );
}

/**
 * AJAX: start an export or an erase: WordPress's request, and the confirmation link emailed to the person.
 *
 * @return void
 */
function mankai_privacy_ajax_client_request() {
	$gate   = mankai_privacy_client_ajax_gate();
	$result = mankai_privacy_client_start( $gate['type'], mankai_privacy_client_ajax_subject( $gate ) );
	mankai_privacy_client_ajax_reply( is_wp_error( $result ) ? $result : array( 'request' => $result ), $gate );
}

/**
 * AJAX: email the confirmation link again.
 *
 * @return void
 */
function mankai_privacy_ajax_client_resend() {
	$gate   = mankai_privacy_client_ajax_gate();
	$result = mankai_privacy_client_resend( $gate['type'], mankai_privacy_client_ajax_subject( $gate ) );
	mankai_privacy_client_ajax_reply( is_wp_error( $result ) ? $result : array( 'request' => $result ), $gate );
}

/**
 * AJAX: run one page of the export (the pane calls it until it says it is finished).
 *
 * @return void
 */
function mankai_privacy_ajax_client_export_step() {
	mankai_privacy_client_ajax_step( 'export' );
}

/**
 * AJAX: run one page of the erase (the pane calls it until it says it is finished).
 *
 * @return void
 */
function mankai_privacy_ajax_client_erase_step() {
	mankai_privacy_client_ajax_step( 'erase' );
}

/**
 * The shared body of the two step handlers: the gate, then the confirmed request, then one page.
 *
 * @param string $type export or erase.
 * @return void
 */
function mankai_privacy_client_ajax_step( $type ) {
	$gate = mankai_privacy_client_ajax_gate( $type );
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the gate checked the nonce.
	$request_id = isset( $_POST['request'] ) ? absint( $_POST['request'] ) : 0;
	$index      = isset( $_POST['index'] ) ? absint( $_POST['index'] ) : 0;
	$page       = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 0;
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	$request = mankai_privacy_client_confirmed_request( $request_id, $type, $gate['kind'], $gate['id'] );
	if ( is_wp_error( $request ) ) {
		wp_send_json_error( array( 'message' => $request->get_error_message() ) );
	}
	$step = 'export' === $type
		? mankai_privacy_client_export_step( $request, $index, $page )
		: mankai_privacy_client_erase_step( $request, $index, $page );
	if ( is_wp_error( $step ) ) {
		wp_send_json_error( array( 'message' => $step->get_error_message() ) );
	}
	if ( empty( $step['finished'] ) ) {
		wp_send_json_success( $step );
	}
	// The last step: the request now reads completed, and the pane gets the new status lines.
	mankai_privacy_client_ajax_reply( $step, $gate );
}
