<?php
/**
 * More activity log listeners: what the log used to miss (a quote opened, resent or extended,
 * a gallery opened or about to close, tips, late payments, appointments, chat ratings, edited
 * session details, new clients), and the cleanup when a user is deleted.
 *
 * Rows keep ids only. Never kept: message or comment text, single favourites, repeat views,
 * file downloads, settings, sign-ins.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The client opened their quote for the first time.
 *
 * @param int $quote_id Quote post ID.
 * @return void
 */
function mankai_portal_activity_on_quote_viewed( $quote_id ) {
	$quote_id = absint( $quote_id );
	mankai_portal_activity_log_dispatch(
		'quote_viewed',
		__( 'Quote opened by the client', 'mankai-crm' ),
		0,
		0,
		'',
		array( 'quote_id' => $quote_id ),
		mankai_portal_activity_actor_args( mankai_portal_activity_quote_client( $quote_id ), true )
	);
}

/**
 * A quote was sent to its client again.
 *
 * @param int $quote_id Quote post ID.
 * @return void
 */
function mankai_portal_activity_on_quote_resent( $quote_id ) {
	mankai_portal_activity_log_dispatch( 'quote_resent', __( 'Quote sent again', 'mankai-crm' ), 0, 0, '', array( 'quote_id' => absint( $quote_id ) ) );
}

/**
 * A quote's valid-until day was moved out.
 *
 * @param int    $quote_id Quote post ID.
 * @param string $until    New last day (Y-m-d), or '' for no end.
 * @return void
 */
function mankai_portal_activity_on_quote_extended( $quote_id, $until ) {
	$until = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $until ) ? (string) $until : '';
	mankai_portal_activity_log_dispatch(
		'quote_extended',
		__( 'Quote extended', 'mankai-crm' ),
		0,
		0,
		'',
		array_filter(
			array(
				'quote_id' => absint( $quote_id ),
				'until'    => $until,
			)
		)
	);
}

/**
 * The client opened their gallery for the first time (galleries/views.php).
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $user_id    The client.
 * @return void
 */
function mankai_portal_activity_on_gallery_viewed( $gallery_id, $user_id ) {
	$gallery_id = absint( $gallery_id );
	mankai_portal_activity_log_dispatch(
		'gallery_viewed',
		__( 'Gallery opened by the client', 'mankai-crm' ),
		0,
		absint( get_post_meta( $gallery_id, 'mankai_session_id', true ) ),
		'',
		array( 'gallery_id' => $gallery_id ),
		mankai_portal_activity_actor_args( $user_id, true )
	);
}

/**
 * The client was emailed that their gallery closes soon.
 *
 * @param int    $gallery_id  Gallery post ID.
 * @param string $expiry_date Closing day, Y-m-d.
 * @param int    $days_left   Whole days until then.
 * @return void
 */
function mankai_portal_activity_on_gallery_expiring( $gallery_id, $expiry_date, $days_left ) {
	$gallery_id = absint( $gallery_id );
	mankai_portal_activity_log_dispatch(
		'gallery_expiring',
		__( 'Gallery closing reminder sent', 'mankai-crm' ),
		0,
		absint( get_post_meta( $gallery_id, 'mankai_session_id', true ) ),
		'',
		array(
			'gallery_id' => $gallery_id,
			'expiry'     => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $expiry_date ) ? (string) $expiry_date : '',
			'days_left'  => max( 0, (int) $days_left ),
		),
		array( 'actor_type' => 'system' )
	);
}

/**
 * A client left a tip.
 *
 * @param int $tip_id     The tip's payment post ID.
 * @param int $project_id Session or invoice it was left on.
 * @param int $user_id    The client.
 * @return void
 */
function mankai_portal_activity_on_tip_recorded( $tip_id, $project_id, $user_id ) {
	$tip_id            = absint( $tip_id );
	$project_id        = absint( $project_id );
	list( $pid, $sid ) = mankai_portal_activity_scope_from_entity( $project_id );
	$amount            = function_exists( 'mankai_portal_payment_get_ledger_gross_amount' ) ? (float) mankai_portal_payment_get_ledger_gross_amount( $tip_id ) : (float) get_post_meta( $tip_id, 'mankai_amount', true );
	$currency          = strtoupper( (string) get_post_meta( $tip_id, 'mankai_currency', true ) );
	if ( '' === $currency ) {
		$currency = function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD';
	}
	mankai_portal_activity_log_dispatch(
		'tip_payment_received',
		sprintf(
			/* translators: %s: formatted money */
			__( 'Tip received (%s)', 'mankai-crm' ),
			function_exists( 'mankai_portal_format_money_plain' ) ? mankai_portal_format_money_plain( $amount, $currency ) : (string) $amount
		),
		$pid,
		$sid,
		'',
		array(
			'payment_id' => $tip_id,
			'entity_id'  => $project_id,
			'amount'     => $amount,
			'currency'   => $currency,
		),
		mankai_portal_activity_actor_args( $user_id, true )
	);
}

/**
 * An overdue payment reminder went out: the balance is late.
 *
 * @param int    $entity_id Session or invoice post ID.
 * @param string $stage     late_N (days late) or now.
 * @return void
 */
function mankai_portal_activity_on_invoice_overdue( $entity_id, $stage ) {
	$entity_id         = absint( $entity_id );
	list( $pid, $sid ) = mankai_portal_activity_scope_from_entity( $entity_id );
	$is_invoice        = defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === get_post_type( $entity_id );
	mankai_portal_activity_log_dispatch(
		'invoice_overdue',
		__( 'Payment overdue', 'mankai-crm' ),
		$pid,
		$sid,
		'',
		array_filter(
			array(
				'invoice_id' => $is_invoice ? $entity_id : 0,
				'stage'      => sanitize_key( (string) $stage ),
			)
		),
		array( 'actor_type' => 'system' )
	);
}

/**
 * A public form booked an appointment on an inquiry.
 *
 * @param int $lead_id Lead post ID.
 * @param int $user_id Client user ID, or 0 when the lead has none.
 * @return void
 */
function mankai_portal_activity_on_appointment_booked( $lead_id, $user_id ) {
	mankai_portal_activity_log_dispatch(
		'appointment_booked',
		__( 'Appointment booked', 'mankai-crm' ),
		0,
		0,
		'',
		array( 'lead_id' => absint( $lead_id ) ),
		mankai_portal_activity_actor_args( $user_id, true )
	);
}

/**
 * A lead's appointment was moved, cancelled or marked.
 *
 * @param int    $lead_id Lead post ID.
 * @param string $status  New appointment status.
 * @return void
 */
function mankai_portal_activity_on_appointment_status_changed( $lead_id, $status ) {
	$lead_id = absint( $lead_id );
	if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || MANKAI_PORTAL_LEAD_CPT !== get_post_type( $lead_id ) ) {
		return; // A session's status has its own row.
	}
	$status = sanitize_key( (string) $status );
	$label  = function_exists( 'mankai_get_appointment_status_label' ) ? mankai_get_appointment_status_label( $status ) : ucwords( str_replace( '_', ' ', $status ) );
	mankai_portal_activity_log_dispatch(
		'appointment_status_changed',
		/* translators: %s: appointment status, e.g. "Rescheduled" */
		sprintf( __( 'Appointment status: %s', 'mankai-crm' ), $label ),
		0,
		0,
		'',
		array(
			'lead_id' => $lead_id,
			'status'  => $status,
		)
	);
}

/**
 * A client rated a chat. The score is kept; their comment is not.
 *
 * @param int    $conversation_id Conversation ID.
 * @param int    $score           1 up to the scale's top.
 * @param string $comment         Their comment. Not kept.
 * @return void
 */
function mankai_portal_activity_on_conversation_rated( $conversation_id, $score, $comment ) {
	list( $project_id, $session_id ) = mankai_portal_activity_conversation_context( $conversation_id );
	$client                          = function_exists( 'mankai_portal_activity_conversation_client' ) ? mankai_portal_activity_conversation_client( $conversation_id ) : 0;
	mankai_portal_activity_log_dispatch(
		'conversation_rated',
		__( 'Chat rated', 'mankai-crm' ),
		$project_id,
		$session_id,
		'',
		array(
			'conversation_id' => absint( $conversation_id ),
			'score'           => absint( $score ),
			'max'             => function_exists( 'mankai_conv_csat_scale_max' ) ? absint( mankai_conv_csat_scale_max() ) : 5,
			'commented'       => '' !== trim( (string) $comment ) ? 1 : 0,
		),
		mankai_portal_activity_actor_args( $client, true )
	);
}

/**
 * Staff edited what a session includes (the Edit session details panel).
 *
 * @param int                 $session_id Session post ID.
 * @param array<string,mixed> $raw        The posted fields. Not kept.
 * @return void
 */
function mankai_portal_activity_on_session_details_edited( $session_id, $raw ) {
	unset( $raw );
	mankai_portal_activity_log_dispatch( 'session_details_edited', __( 'Session details edited', 'mankai-crm' ), 0, absint( $session_id ) );
}

/**
 * A client account was created. Staff accounts are not activity.
 *
 * @param int $user_id New user ID.
 * @return void
 */
function mankai_portal_activity_on_user_register( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id || user_can( $user_id, 'edit_posts' ) || user_can( $user_id, 'manage_options' ) ) {
		return;
	}
	mankai_portal_activity_log_dispatch(
		'client_added',
		__( 'Client added', 'mankai-crm' ),
		0,
		0,
		'',
		array( 'user_id' => $user_id ),
		array(
			'client_user_id' => $user_id,
			'object_type'    => 'client',
			'object_id'      => $user_id,
		)
	);
}

/**
 * A user was deleted: their id comes off every row, as who did it and as whose it was. The
 * rows stay, and read "A client" from then on.
 *
 * @param int $user_id Deleted user ID.
 * @return void
 */
function mankai_portal_activity_on_deleted_user( $user_id ) {
	global $wpdb;
	$user_id = absint( $user_id );
	if ( ! $user_id || ! function_exists( 'mankai_portal_activity_log_table_name' ) ) {
		return;
	}
	$table = mankai_portal_activity_log_table_name();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET actor_user_id = 0 WHERE actor_user_id = %d', $table, $user_id ) );
	if ( function_exists( 'mankai_portal_activity_log_schema_ready' ) && mankai_portal_activity_log_schema_ready() ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET client_user_id = 0 WHERE client_user_id = %d', $table, $user_id ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET object_id = 0 WHERE object_type = 'client' AND object_id = %d", $table, $user_id ) );
	}
}

/**
 * Register the listeners.
 *
 * @return void
 */
function mankai_portal_activity_log_register_more_hooks() {
	add_action( 'mankai_quote_viewed', 'mankai_portal_activity_on_quote_viewed', 30, 1 );
	add_action( 'mankai_quote_resent', 'mankai_portal_activity_on_quote_resent', 30, 1 );
	add_action( 'mankai_quote_extended', 'mankai_portal_activity_on_quote_extended', 30, 2 );
	add_action( 'mankai_portal_gallery_viewed', 'mankai_portal_activity_on_gallery_viewed', 30, 2 );
	add_action( 'mankai_portal_gallery_expiring', 'mankai_portal_activity_on_gallery_expiring', 30, 3 );
	add_action( 'mankai_portal_tip_recorded', 'mankai_portal_activity_on_tip_recorded', 30, 3 );
	add_action( 'mankai_portal_invoice_overdue', 'mankai_portal_activity_on_invoice_overdue', 30, 2 );
	add_action( 'mankai_portal_lead_appointment_booked', 'mankai_portal_activity_on_appointment_booked', 30, 2 );
	add_action( 'mankai_appointment_status_changed', 'mankai_portal_activity_on_appointment_status_changed', 30, 2 );
	add_action( 'mankai_conversation_csat_submitted', 'mankai_portal_activity_on_conversation_rated', 30, 3 );
	add_action( 'mankai_portal_session_details_edit_saved', 'mankai_portal_activity_on_session_details_edited', 30, 2 );
	add_action( 'user_register', 'mankai_portal_activity_on_user_register', 30, 1 );
	add_action( 'deleted_user', 'mankai_portal_activity_on_deleted_user', 30, 1 );
}

add_action( 'plugins_loaded', 'mankai_portal_activity_log_register_more_hooks', 20 );
