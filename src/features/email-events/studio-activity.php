<?php
/**
 * Studio emails for client activity (booking, payment, contract, quote, print order).
 *
 * Hooks the same actions as task cards and the activity log; one send per record.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/definitions-studio-activity.php';

add_filter(
	'mankai_portal_email_events_definitions',
	static function ( $defs ) {
		if ( ! is_array( $defs ) ) {
			return $defs;
		}
		return array_merge( $defs, mankai_portal_email_events_studio_activity_definitions() );
	},
	10
);

/**
 * Send a studio notice once per record when the studio address is set.
 *
 * @param string              $event_key Event key.
 * @param int                 $record_id Post id that carries the dedup meta.
 * @param string              $meta_key  Meta key; written after send or intentional skip.
 * @param array<string,mixed> $context   Send context.
 * @return void
 */
function mankai_portal_studio_activity_send_once( $event_key, $record_id, $meta_key, array $context ) {
	if ( ! function_exists( 'mankai_portal_email_events_send_event' ) || ! function_exists( 'mankai_portal_studio_email' ) ) {
		return;
	}
	$record_id = absint( $record_id );
	$meta_key  = sanitize_key( (string) $meta_key );
	if ( ! $record_id || '' === $meta_key || get_post_meta( $record_id, $meta_key, true ) ) {
		return;
	}
	$studio = sanitize_email( (string) mankai_portal_studio_email() );
	if ( ! is_email( $studio ) ) {
		return;
	}
	$context['_override_recipient'] = $studio;
	$result                         = mankai_portal_email_events_send_event( sanitize_key( (string) $event_key ), $context );
	if ( ! empty( $result['ok'] ) || ( ! empty( $result['skipped'] ) && empty( $result['deduped'] ) ) ) {
		update_post_meta( $record_id, $meta_key, time() );
	}
}

/**
 * Client display fields for studio notices.
 *
 * @param int $user_id Client user id.
 * @return array{client_name:string,client_email:string,client_user_id:int}
 */
function mankai_portal_studio_activity_client_fields( $user_id ) {
	$user_id = absint( $user_id );
	$out     = array(
		'client_name'    => '',
		'client_email'   => '',
		'client_user_id' => $user_id,
	);
	if ( ! $user_id ) {
		return $out;
	}
	$user = get_userdata( $user_id );
	if ( ! $user ) {
		return $out;
	}
	$out['client_email'] = sanitize_email( (string) $user->user_email );
	$name                = trim( (string) ( $user->display_name ?? '' ) );
	if ( '' === $name ) {
		$name = trim( (string) ( $user->first_name ?? '' ) );
	}
	$out['client_name'] = sanitize_text_field( $name );
	/**
	 * Filters the client fields of a studio notice.
	 *
	 * @param array<string,mixed> $out     client_name, client_email, client_user_id.
	 * @param int                 $user_id Client user id.
	 */
	return apply_filters( 'mankai_portal_studio_activity_client_fields', $out, $user_id );
}

/**
 * Email the studio when a client completes an online booking.
 *
 * @param int $session_id Session post id.
 * @param int $user_id    Client user id.
 * @return void
 */
function mankai_portal_studio_activity_on_booking_submitted( $session_id, $user_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		return;
	}
	$mail = function_exists( 'mankai_portal_session_mail_values' ) ? mankai_portal_session_mail_values( $session_id ) : array();
	$ctx  = array_merge(
		is_array( $mail ) ? $mail : array(),
		mankai_portal_studio_activity_client_fields( $user_id ),
		array(
			'session_id'         => $session_id,
			'admin_url'          => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'sessions', array( 'cp_session_id' => $session_id ) ) : admin_url(),
			// The retainer (or total) a booking could not charge because no payment processor is connected; '' otherwise, which leaves the row out.
			'payment_to_collect' => function_exists( 'mankai_bf_pay_later_studio_note' ) ? mankai_bf_pay_later_studio_note( $session_id ) : '',
		)
	);
	mankai_portal_studio_activity_send_once( 'booking_studio_received', $session_id, '_mankai_studio_notice_booking_sent', $ctx );
}

/**
 * Email the studio when a payment is recorded (not print-order payments).
 *
 * @param int $payment_post_id Payment post id.
 * @param int $entity_id       Session or invoice id.
 * @param int $user_id         Client user id.
 * @return void
 */
function mankai_portal_studio_activity_on_payment_recorded( $payment_post_id, $entity_id, $user_id ) {
	$payment_post_id = absint( $payment_post_id );
	// A payment staff record themselves (Record payment, the manual payment forms) is not news to the studio.
	if ( ! $payment_post_id || ( is_user_logged_in() && current_user_can( 'manage_options' ) ) ) {
		return;
	}
	if ( function_exists( 'mankai_portal_email_events_payment_has_own_confirmation' )
		&& mankai_portal_email_events_payment_has_own_confirmation( $payment_post_id ) ) {
		return;
	}
	$entity_id    = absint( $entity_id );
	$amount       = function_exists( 'mankai_portal_to_float' ) ? mankai_portal_to_float( get_post_meta( $payment_post_id, 'mankai_amount', true ) ) : (float) get_post_meta( $payment_post_id, 'mankai_amount', true );
	$currency     = function_exists( 'mankai_portal_get_currency' ) ? mankai_portal_get_currency( $payment_post_id ) : 'USD';
	$formatted    = function_exists( 'mankai_portal_format_money' )
		? mankai_portal_format_money( $amount, $currency )
		: (string) $amount;
	$session_name = $entity_id && function_exists( 'mankai_portal_session_mail_values' )
		? ( mankai_portal_session_mail_values( $entity_id )['session_name'] ?? '' )
		: '';
	$ctx          = array_merge(
		mankai_portal_studio_activity_client_fields( $user_id ),
		array(
			'payment_id'     => $payment_post_id,
			'entity_id'      => $entity_id,
			'session_id'     => $entity_id,
			'amount_paid'    => $formatted,
			'transaction_id' => sanitize_text_field( (string) get_post_meta( $payment_post_id, 'mankai_transaction_id', true ) ),
			'session_name'   => sanitize_text_field( (string) $session_name ),
			'admin_url'      => function_exists( 'mankai_admin_portal_url' )
				? mankai_admin_portal_url( 'payments', array( 'cp_payment_id' => $payment_post_id ) )
				: admin_url(),
			'_dedup_key'     => 'studio-payment-' . $payment_post_id,
		)
	);
	mankai_portal_studio_activity_send_once( 'payment_studio_received', $payment_post_id, '_mankai_studio_notice_payment_sent', $ctx );
}

/**
 * Email the studio when a client signs a document.
 *
 * @param string $instance_id Document instance id.
 * @param int    $project_id  Session or project id.
 * @param int    $user_id     Signer user id.
 * @return void
 */
function mankai_portal_studio_activity_on_document_signed( $instance_id, $project_id, $user_id ) {
	$project_id  = absint( $project_id );
	$instance_id = sanitize_key( (string) $instance_id );
	if ( ! $project_id || '' === $instance_id ) {
		return;
	}
	$title = __( 'Document', 'mankai-crm' );
	$type  = '';
	if ( function_exists( 'mankai_portal_doc_get_instance' ) ) {
		$instance = mankai_portal_doc_get_instance( $project_id, $instance_id );
		if ( is_array( $instance ) ) {
			$title = sanitize_text_field( (string) ( $instance['title'] ?? $title ) );
			$cat   = (string) ( $instance['category'] ?? '' );
			if ( $cat && function_exists( 'mankai_portal_doc_get_categories' ) ) {
				$cats = mankai_portal_doc_get_categories();
				$type = isset( $cats[ $cat ] ) ? sanitize_text_field( (string) $cats[ $cat ] ) : sanitize_key( $cat );
			}
		}
	}
	$ctx = array_merge(
		mankai_portal_studio_activity_client_fields( $user_id ),
		array(
			'project_id'    => $project_id,
			'session_id'    => $project_id,
			'document_name' => $title,
			'document_type' => $type,
			'admin_url'     => function_exists( 'mankai_admin_portal_url' )
				? mankai_admin_portal_url( 'sessions', array( 'cp_session_id' => $project_id ) )
				: admin_url(),
		)
	);
	mankai_portal_studio_activity_send_once(
		'document_studio_signed',
		$project_id,
		'_mankai_studio_notice_doc_' . $instance_id,
		$ctx
	);
}

/**
 * Email the studio when a client accepts a quote.
 *
 * @param int $quote_id Quote post id.
 * @return void
 */
function mankai_portal_studio_activity_on_quote_approved( $quote_id ) {
	$quote_id = absint( $quote_id );
	if ( ! $quote_id || ! function_exists( 'mankai_quote_get' ) ) {
		return;
	}
	$quote = mankai_quote_get( $quote_id );
	if ( ! is_array( $quote ) ) {
		return;
	}
	$total = '';
	if ( function_exists( 'mankai_quote_format_currency' ) && function_exists( 'mankai_quote_currency' ) ) {
		$total = mankai_quote_format_currency( $quote['total_price'] ?? 0, mankai_quote_currency( $quote ) );
	}
	$ctx = array_merge(
		array(
			'client_name'  => sanitize_text_field( (string) ( $quote['client_name'] ?? '' ) ),
			'client_email' => sanitize_email( (string) ( $quote['client_email'] ?? '' ) ),
			'quote_title'  => sanitize_text_field( (string) ( $quote['title'] ?? '' ) ),
			'quote_total'  => $total,
			'admin_url'    => function_exists( 'mankai_admin_portal_url' )
				? mankai_admin_portal_url( 'quotes', array( 'cp_quote_id' => $quote_id ) )
				: admin_url(),
		)
	);
	mankai_portal_studio_activity_send_once( 'quote_studio_accepted', $quote_id, '_mankai_studio_notice_quote_accepted_sent', $ctx );
}

/**
 * Email the studio when a client places a print order.
 *
 * @param int $payment_post_id Print payment post id.
 * @param int $gallery_id      Gallery id.
 * @param int $user_id         Client user id.
 * @return void
 */
function mankai_portal_studio_activity_on_print_order_placed( $payment_post_id, $gallery_id, $user_id ) {
	$payment_post_id = absint( $payment_post_id );
	$gallery_id      = absint( $gallery_id );
	if ( ! $payment_post_id ) {
		return;
	}
	$amount        = function_exists( 'mankai_portal_to_float' ) ? mankai_portal_to_float( get_post_meta( $payment_post_id, 'mankai_amount', true ) ) : (float) get_post_meta( $payment_post_id, 'mankai_amount', true );
	$curr          = function_exists( 'mankai_portal_get_currency' ) ? mankai_portal_get_currency( $payment_post_id ) : 'USD';
	$paid          = function_exists( 'mankai_portal_format_money' ) ? mankai_portal_format_money( $amount, $curr ) : (string) $amount;
	$gallery_title = $gallery_id ? get_the_title( $gallery_id ) : '';
	$order_num     = sanitize_text_field( (string) get_post_meta( $payment_post_id, 'mankai_print_order_number', true ) );
	$ctx           = array_merge(
		mankai_portal_studio_activity_client_fields( $user_id ),
		array(
			'gallery_id'         => $gallery_id,
			'gallery_title'      => sanitize_text_field( (string) $gallery_title ),
			'amount_paid'        => $paid,
			'print_order_number' => $order_num,
			'admin_url'          => function_exists( 'mankai_admin_portal_url' )
				? mankai_admin_portal_url( 'print-orders', array( 'cp_payment_id' => $payment_post_id ) )
				: admin_url(),
			'_dedup_key'         => 'studio-print-' . $payment_post_id,
		)
	);
	mankai_portal_studio_activity_send_once( 'print_studio_order_placed', $payment_post_id, '_mankai_studio_notice_print_order_sent', $ctx );
}

/**
 * Register studio activity listeners.
 *
 * @return void
 */
function mankai_portal_studio_activity_register_hooks() {
	add_action( 'mankai_portal_booking_submitted', 'mankai_portal_studio_activity_on_booking_submitted', 35, 2 );
	add_action( 'mankai_portal_payment_recorded', 'mankai_portal_studio_activity_on_payment_recorded', 35, 3 );
	add_action( 'mankai_portal_document_signed', 'mankai_portal_studio_activity_on_document_signed', 35, 3 );
	add_action( 'mankai_quote_approved', 'mankai_portal_studio_activity_on_quote_approved', 35 );
	add_action( 'mankai_portal_print_order_placed', 'mankai_portal_studio_activity_on_print_order_placed', 35, 3 );
}

add_action( 'plugins_loaded', 'mankai_portal_studio_activity_register_hooks', 25 );
