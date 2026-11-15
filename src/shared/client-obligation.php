<?php
/**
 * One write API for asking a client to pay, sign, fill a questionnaire,
 * review a quote, select gallery photos, or do a custom task.
 *
 * Staff Remind / typed chat cards / sign+pay+quote+gallery cron call
 * `mankai_portal_obligation_remind()`. That ensures one chat card and sends one
 * Email Customizer event. Typed kinds never queue `conv_card_notify`.
 * Date and booking stay on card notify until a studio event exists.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/payment-reminder-ladder.php';
require_once __DIR__ . '/client-obligation-mail.php';
require_once __DIR__ . '/client-obligation-anchor.php';
require_once __DIR__ . '/questionnaire-emails.php';

/**
 * Obligation kinds the facade owns.
 *
 * Date / booking are omitted until they have a studio event.
 *
 * @return string[]
 */
function mankai_portal_obligation_kinds() {
	return array( 'sign', 'pay', 'questionnaire', 'custom', 'quote', 'gallery' );
}

/**
 * Stable fingerprint for unify / last-sent / cooldown.
 *
 * @param string               $kind      sign|pay|questionnaire|custom.
 * @param int                  $entity_id Session, invoice, or parent post ID.
 * @param array<string, mixed> $extra     item_id for custom.
 * @return string
 */
function mankai_portal_obligation_fingerprint( $kind, $entity_id, $extra = array() ) {
	$kind      = sanitize_key( (string) $kind );
	$entity_id = absint( $entity_id );
	$extra     = is_array( $extra ) ? $extra : array();
	if ( 'custom' === $kind ) {
		$item_id = sanitize_key( (string) ( $extra['item_id'] ?? '' ) );
		return '' !== $item_id ? 'custom:' . $item_id : '';
	}
	if ( 'sign' === $kind ) {
		return $entity_id ? 'sign:' . $entity_id : '';
	}
	if ( 'pay' === $kind ) {
		return $entity_id ? 'pay:' . $entity_id : '';
	}
	if ( 'questionnaire' === $kind ) {
		return $entity_id ? 'questionnaire:' . $entity_id : '';
	}
	if ( 'quote' === $kind ) {
		return $entity_id ? 'quote:' . $entity_id : '';
	}
	if ( 'gallery' === $kind ) {
		return $entity_id ? 'gallery:' . $entity_id : '';
	}
	return '';
}

/**
 * Map a chat card action_type to an obligation kind, or empty if untyped.
 *
 * @param string $action_type Card action_type.
 * @return string
 */
function mankai_portal_obligation_kind_from_action_type( $action_type ) {
	$type = sanitize_key( (string) $action_type );
	if ( 'sign_contract' === $type ) {
		return 'sign';
	}
	if ( in_array( $type, array( 'pay_invoice', 'pay_retainer', 'pay_balance' ), true ) ) {
		return 'pay';
	}
	if ( 'complete_questionnaire' === $type ) {
		return 'questionnaire';
	}
	if ( 'custom' === $type ) {
		return 'custom';
	}
	if ( 'approve_quote' === $type ) {
		return 'quote';
	}
	if ( 'select_photos' === $type ) {
		return 'gallery';
	}
	return '';
}

/**
 * Payment Email Customizer event for this ledger: overdue vs upcoming, honestly.
 *
 * @param int $entity_id Session or invoice post ID.
 * @return string
 */
function mankai_portal_obligation_payment_event_key( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( $entity_id && function_exists( 'mankai_portal_is_overdue' ) && mankai_portal_is_overdue( $entity_id ) ) {
		return 'overdue_payment_reminder';
	}
	return 'upcoming_payment_reminder';
}

/**
 * Card action_type for a kind (pay uses retainer / invoice / balance).
 *
 * @param string               $kind      Obligation kind.
 * @param int                  $entity_id Ledger entity.
 * @param array<string, mixed> $args      action_type, pay_type.
 * @return string
 */
function mankai_portal_obligation_action_type_for_kind( $kind, $entity_id = 0, $args = array() ) {
	$kind = sanitize_key( (string) $kind );
	$args = is_array( $args ) ? $args : array();
	if ( 'sign' === $kind ) {
		return 'sign_contract';
	}
	if ( 'questionnaire' === $kind ) {
		return 'complete_questionnaire';
	}
	if ( 'custom' === $kind ) {
		return 'custom';
	}
	if ( 'quote' === $kind ) {
		return 'approve_quote';
	}
	if ( 'gallery' === $kind ) {
		return 'select_photos';
	}
	if ( 'pay' !== $kind ) {
		return '';
	}

	$given = sanitize_key( (string) ( $args['action_type'] ?? '' ) );
	if ( in_array( $given, array( 'pay_invoice', 'pay_retainer', 'pay_balance' ), true ) ) {
		return $given;
	}

	$pay_type = sanitize_key( (string) ( $args['pay_type'] ?? '' ) );
	if ( 'retainer' === $pay_type ) {
		return 'pay_retainer';
	}
	if ( in_array( $pay_type, array( 'balance', 'remainder' ), true ) ) {
		return 'pay_balance';
	}

	$entity_id = absint( $entity_id );
	$tol       = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$retainer  = ( $entity_id && function_exists( 'mankai_portal_unpaid_retainer_amount' ) )
		? (float) mankai_portal_unpaid_retainer_amount( $entity_id )
		: 0.0;
	if ( $retainer > $tol ) {
		return 'pay_retainer';
	}
	return 'pay_invoice';
}

/**
 * Default card object_type for a kind.
 *
 * @param string $kind Obligation kind.
 * @return string
 */
function mankai_portal_obligation_object_type_for_kind( $kind ) {
	$kind = sanitize_key( (string) $kind );
	if ( 'sign' === $kind ) {
		return 'document';
	}
	if ( 'pay' === $kind ) {
		return 'invoice';
	}
	if ( 'questionnaire' === $kind ) {
		return 'questionnaire';
	}
	if ( 'custom' === $kind ) {
		return 'page';
	}
	if ( 'quote' === $kind ) {
		return 'quote';
	}
	if ( 'gallery' === $kind ) {
		return 'gallery';
	}
	return '';
}

/**
 * True when the client already did this work.
 *
 * @param string               $kind      Obligation kind.
 * @param int                  $entity_id Entity post ID.
 * @param array<string, mixed> $args      item for custom.
 * @return bool
 */
function mankai_portal_obligation_is_done( $kind, $entity_id, $args = array() ) {
	$kind      = sanitize_key( (string) $kind );
	$entity_id = absint( $entity_id );
	$args      = is_array( $args ) ? $args : array();

	if ( 'sign' === $kind ) {
		if ( ! $entity_id || ! function_exists( 'mankai_portal_doc_get_primary_unsigned_instance' ) ) {
			return true;
		}
		$inst = mankai_portal_doc_get_primary_unsigned_instance( $entity_id );
		return ! ( is_array( $inst ) && ! empty( $inst['instance_id'] ) );
	}

	if ( 'pay' === $kind ) {
		return mankai_portal_obligation_pay_is_done( $entity_id, $args ); // shared/payment-reminder-ladder.php.
	}

	if ( 'questionnaire' === $kind ) {
		if ( ! $entity_id ) {
			return true;
		}
		if ( function_exists( 'mankai_portal_is_session_questionnaire_done_for_ui' ) ) {
			return (bool) mankai_portal_is_session_questionnaire_done_for_ui( $entity_id );
		}
		return (bool) get_post_meta( $entity_id, 'mankai_questionnaire_completed', true );
	}

	if ( 'custom' === $kind ) {
		return true;
	}

	if ( 'quote' === $kind ) {
		if ( ! $entity_id ) {
			return true;
		}
		if ( function_exists( 'mankai_quote_get' ) ) {
			$quote = mankai_quote_get( $entity_id );
			if ( ! is_array( $quote ) ) {
				return true;
			}
			$status = sanitize_key( (string) ( $quote['quote_status'] ?? '' ) );
			return in_array( $status, array( 'approved', 'accepted' ), true );
		}
		$status = function_exists( 'get_post_meta' )
			? sanitize_key( (string) get_post_meta( $entity_id, 'mankai_quote_status', true ) )
			: '';
		return in_array( $status, array( 'approved', 'accepted' ), true );
	}

	if ( 'gallery' === $kind ) {
		if ( ! $entity_id || ! function_exists( 'get_post_meta' ) ) {
			return true;
		}
		return (bool) get_post_meta( $entity_id, 'mankai_selections_submitted', true );
	}

	return true;
}

/**
 * Ensure one card (and custom action item) for this fingerprint.
 *
 * @param string               $kind      Obligation kind.
 * @param int                  $entity_id Entity post ID.
 * @param array<string, mixed> $args      conversation_id, item_id, title, cta_url, pay_type.
 * @return array<string, mixed>
 */
function mankai_portal_obligation_ensure( $kind, $entity_id, $args = array() ) {
	$kind      = sanitize_key( (string) $kind );
	$entity_id = absint( $entity_id );
	$args      = is_array( $args ) ? $args : array();
	$item_id   = sanitize_key( (string) ( $args['item_id'] ?? '' ) );
	$fp        = mankai_portal_obligation_fingerprint( $kind, $entity_id, array( 'item_id' => $item_id ) );

	$empty = array(
		'ok'              => false,
		'fingerprint'     => $fp,
		'entity_id'       => $entity_id,
		'conversation_id' => 0,
		'card_id'         => 0,
		'item_id'         => $item_id,
		'created'         => false,
		'reason'          => 'invalid',
	);

	if ( ! in_array( $kind, mankai_portal_obligation_kinds(), true ) || 'custom' === $kind ) {
		return $empty;
	}
	if ( $entity_id < 1 || '' === $fp ) {
		return $empty;
	}

	$conversation_id = absint( $args['conversation_id'] ?? 0 );
	if ( $conversation_id < 1 ) {
		$conversation_id = mankai_portal_obligation_conversation_id( $entity_id, $args );
	}
	$empty['conversation_id'] = $conversation_id;
	if ( $conversation_id < 1 ) {
		$empty['reason'] = 'no_conversation';
		return $empty;
	}

	$card_id = absint( $args['card_id'] ?? 0 );
	if ( $card_id < 1 ) {
		$card_id = mankai_portal_obligation_find_open_card( $conversation_id, $kind, $entity_id, $args );
	}
	if ( $card_id > 0 ) {
		$empty['ok']      = true;
		$empty['card_id'] = $card_id;
		$empty['reason']  = '';
		return $empty;
	}

	if ( ! function_exists( 'mankai_conv_card_create' ) ) {
		$empty['reason'] = 'cards_unavailable';
		return $empty;
	}

	$create_args = mankai_portal_obligation_card_create_args( $kind, $entity_id, $args );
	$card_id     = (int) mankai_conv_card_create( $conversation_id, $create_args );
	if ( $card_id < 1 ) {
		$empty['reason'] = 'create_failed';
		return $empty;
	}

	$created = array(
		'ok'              => true,
		'fingerprint'     => $fp,
		'entity_id'       => $entity_id,
		'conversation_id' => $conversation_id,
		'card_id'         => $card_id,
		'item_id'         => $item_id,
		'created'         => true,
		'reason'          => '',
	);
	if ( isset( $args['item'] ) && is_array( $args['item'] ) ) {
		$created['item'] = $args['item'];
	}
	return $created;
}

/**
 * Remind: ensure card, repost full card (staff) or nudge (cron), send one typed email.
 *
 * @param string               $kind      Obligation kind.
 * @param int                  $entity_id Entity post ID.
 * @param array<string, mixed> $args      See ensure(). Also force, skip_nudge, email_only (the email, no card or nudge).
 * @return array<string, mixed>
 */
function mankai_portal_obligation_remind( $kind, $entity_id, $args = array() ) {
	$kind      = sanitize_key( (string) $kind );
	$entity_id = absint( $entity_id );
	$args      = is_array( $args ) ? $args : array();
	$item_id   = sanitize_key( (string) ( $args['item_id'] ?? '' ) );
	$fp        = mankai_portal_obligation_fingerprint( $kind, $entity_id, array( 'item_id' => $item_id ) );

	$out = array(
		'ok'              => false,
		'fingerprint'     => $fp,
		'entity_id'       => $entity_id,
		'conversation_id' => 0,
		'card_id'         => 0,
		'item_id'         => $item_id,
		'emailed'         => false,
		'chatted'         => false,
		'created'         => false,
		'event'           => '',
		'message'         => '',
		'reason'          => 'invalid',
		'message_id'      => 0,
		'cooldown'        => false,
		'wait_mins'       => 0,
	);

	if ( ! in_array( $kind, mankai_portal_obligation_kinds(), true ) ) {
		$out['message'] = __( 'Unknown reminder type.', 'mankai-crm' );
		return $out;
	}

	if ( 'sign' === $kind && $entity_id && function_exists( 'get_post_meta' ) && '1' === (string) get_post_meta( $entity_id, '_mankai_contract_reminder_disabled', true ) ) {
		$out['reason']  = 'disabled';
		$out['message'] = __( 'Contract reminders are disabled for this session.', 'mankai-crm' );
		return $out;
	}

	if ( mankai_portal_obligation_is_done( $kind, $entity_id, $args ) ) {
		$out['reason']  = 'already_done';
		$out['message'] = __( 'This is already done.', 'mankai-crm' );
		return $out;
	}

	$ensured                = empty( $args['email_only'] ) ? mankai_portal_obligation_ensure( $kind, $entity_id, $args ) : array( 'reason' => 'email_only' );
	$out['fingerprint']     = (string) ( $ensured['fingerprint'] ?? $fp );
	$out['conversation_id'] = absint( $ensured['conversation_id'] ?? 0 );
	$out['card_id']         = absint( $ensured['card_id'] ?? 0 );
	$out['item_id']         = sanitize_key( (string) ( $ensured['item_id'] ?? $item_id ) );
	$out['created']         = ! empty( $ensured['created'] );
	$fp                     = $out['fingerprint'];
	$args['item_id']        = $out['item_id'];
	if ( ! empty( $ensured['item'] ) ) {
		$args['item'] = $ensured['item'];
	}

	$chat_soft = array( 'no_conversation', 'cards_unavailable', 'create_failed', 'email_only' );
	if ( empty( $ensured['ok'] ) && ! in_array( (string) ( $ensured['reason'] ?? '' ), $chat_soft, true ) ) {
		$out['reason']  = (string) ( $ensured['reason'] ?? 'ensure_failed' );
		$out['message'] = mankai_portal_obligation_ensure_error_message( $out['reason'] );
		return $out;
	}

	$out['chatted'] = ! empty( $ensured['ok'] );

	// An unresolved attempt counts as a send for cooldown purposes (A7-11).
	$attempt_at  = mankai_portal_obligation_attempt_at( $kind, $entity_id, $fp );
	$cooldown_at = mankai_portal_obligation_last_sent( $kind, $entity_id, $fp );
	if ( $attempt_at > $cooldown_at ) {
		$cooldown_at = $attempt_at;
	}
	$cooldown_sec  = mankai_portal_obligation_cooldown_seconds( $kind );
	$skip_cooldown = ! empty( $args['skip_cooldown'] ) || ! empty( $args['force'] );
	if ( ! $skip_cooldown && ! $out['created'] && $cooldown_at > 0 && ( time() - $cooldown_at ) < $cooldown_sec ) {
		$wait             = max( 1, (int) ceil( ( $cooldown_sec - ( time() - $cooldown_at ) ) / MINUTE_IN_SECONDS ) );
		$out['reason']    = 'cooldown';
		$out['cooldown']  = true;
		$out['wait_mins'] = $wait;
		$out['message']   = sprintf(
			/* translators: %d: minutes to wait */
			__( 'Please wait about %d minute(s) before sending another reminder.', 'mankai-crm' ),
			$wait
		);
		return $out;
	}

	if ( ! $out['created'] && empty( $args['skip_nudge'] ) && $out['card_id'] ) {
		$actor     = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
		$chat_opts = array(
			'notify'        => 0,
			'skip_interval' => true,
		);
		// Every reminder, by staff or by the schedule (no user), shows the whole card again.
		$chat = function_exists( 'mankai_conv_card_repost' ) ? mankai_conv_card_repost( $out['card_id'], $actor, $actor ? 'staff' : 'system', $chat_opts ) : array();
		if ( ! empty( $chat['ok'] ) ) {
			$out['message_id'] = absint( $chat['message_id'] ?? 0 );
		}
	}

	// A7-11: stamp before the transport call. See mark_attempt().
	mankai_portal_obligation_mark_attempt( $kind, $entity_id, $fp );

	$mail           = mankai_portal_obligation_send_mail( $kind, $entity_id, $args, $out['created'] );
	$out['event']   = (string) ( $mail['event'] ?? '' );
	$out['emailed'] = ! empty( $mail['ok'] );

	// Sent, or skipped (email off, opted out, no address): handled, so the ladder moves on. A mail error isn't.
	if ( $out['emailed'] || empty( $mail['retryable'] ) ) {
		mankai_portal_obligation_touch_last_sent( $kind, $entity_id, $fp );
	}
	mankai_portal_obligation_clear_attempt( $kind, $entity_id, $fp );

	if ( ! $out['emailed'] ) {
		$out['reason']  = empty( $mail['retryable'] ) ? 'skipped' : 'send_failed';
		$out['message'] = ! empty( $mail['message'] )
			? (string) $mail['message']
			: __( 'Could not send reminder.', 'mankai-crm' );
		return $out;
	}

	$out['ok']      = true;
	$out['reason']  = '';
	$out['message'] = __( 'Reminder sent.', 'mankai-crm' );
	return $out;
}

/**
 * Staff-manual cooldown in seconds (default 10 minutes).
 *
 * @param string $kind Obligation kind.
 * @return int
 */
function mankai_portal_obligation_cooldown_seconds( $kind ) {
	$kind    = sanitize_key( (string) $kind );
	$default = 10 * ( defined( 'MINUTE_IN_SECONDS' ) ? MINUTE_IN_SECONDS : 60 );
	if ( 'sign' === $kind && function_exists( 'apply_filters' ) ) {
		$default = (int) apply_filters( 'mankai_portal_contract_reminder_cooldown_seconds', $default );
	}
	$n = function_exists( 'apply_filters' )
		? (int) apply_filters( 'mankai_portal_obligation_remind_cooldown_seconds', $default, $kind )
		: $default;
	return max( 60, $n );
}

/**
 * Quote CPT slug (quotes domain vs portal alias).
 *
 * @return string
 */
function mankai_portal_obligation_quote_cpt() {
	if ( defined( 'MANKAI_QUOTE_CPT' ) ) {
		return (string) MANKAI_QUOTE_CPT;
	}
	if ( defined( 'MANKAI_PORTAL_QUOTE_CPT' ) ) {
		return (string) MANKAI_PORTAL_QUOTE_CPT;
	}
	return 'mankai_crm_quote';
}

/**
 * Portal URL for a quote.
 *
 * @param int $quote_id Quote post ID.
 * @return string
 */
function mankai_portal_obligation_quote_url( $quote_id ) {
	$quote_id = absint( $quote_id );
	if ( $quote_id < 1 || ! function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		return '';
	}
	$base = (string) mankai_portal_get_portal_route_url( 'quote_view' );
	return $base ? (string) add_query_arg( 'quote_id', $quote_id, $base ) : '';
}

/**
 * Portal URL for a gallery.
 *
 * @param int $gallery_id Gallery post ID.
 * @return string
 */
function mankai_portal_obligation_gallery_url( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( $gallery_id < 1 ) {
		return '';
	}
	if ( function_exists( 'mankai_portal_get_view_gallery_url' ) ) {
		$url = (string) mankai_portal_get_view_gallery_url( $gallery_id );
		if ( '' !== $url ) {
			return $url;
		}
	}
	if ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$base = (string) mankai_portal_get_portal_route_url( 'gallery_view' );
		return $base ? (string) add_query_arg( 'gallery_id', $gallery_id, $base ) : '';
	}
	return '';
}

/**
 * Recipient for a facade email (quote may be email-only).
 *
 * @param string $kind      Obligation kind.
 * @param int    $entity_id Entity post ID.
 * @return array{user_id:int,email:string,name:string}
 */
function mankai_portal_obligation_mail_recipient( $kind, $entity_id ) {
	$kind      = sanitize_key( (string) $kind );
	$entity_id = absint( $entity_id );
	$email     = '';
	$name      = '';
	$uid       = 0;

	if ( $entity_id && function_exists( 'get_post_meta' ) ) {
		if ( 'quote' === $kind ) {
			$email = function_exists( 'sanitize_email' )
				? sanitize_email( (string) get_post_meta( $entity_id, 'mankai_client_email', true ) )
				: (string) get_post_meta( $entity_id, 'mankai_client_email', true );
			$name  = sanitize_text_field( (string) get_post_meta( $entity_id, 'mankai_client_name', true ) );
			$uid   = absint( get_post_meta( $entity_id, 'mankai_client_user_id', true ) );
			if ( $uid < 1 ) {
				$uid = absint( get_post_meta( $entity_id, 'mankai_quote_client_user_id', true ) );
			}
		} elseif ( 'gallery' === $kind ) {
			$uid = absint( get_post_meta( $entity_id, 'mankai_client_user_id', true ) );
			if ( $uid < 1 ) {
				$sid = absint( get_post_meta( $entity_id, 'mankai_session_id', true ) );
				if ( $sid ) {
					$uid = absint( get_post_meta( $sid, 'mankai_client_user_id', true ) );
				}
			}
		} else {
			$uid = absint( get_post_meta( $entity_id, 'mankai_client_user_id', true ) );
		}
	}

	if ( $uid && function_exists( 'get_userdata' ) ) {
		$user = get_userdata( $uid );
		if ( $user ) {
			if ( '' === $email && function_exists( 'is_email' ) && is_email( $user->user_email ) ) {
				$email = (string) $user->user_email;
			}
			if ( '' === $name ) {
				$name = $user->first_name
					? sanitize_text_field( (string) $user->first_name )
					: sanitize_text_field( (string) $user->display_name );
			}
		}
	}

	return array(
		'user_id' => $uid,
		'email'   => $email,
		'name'    => $name,
	);
}

/**
 * Conversation for this entity (session thread, or invoice client's thread).
 *
 * @param int                  $entity_id Entity post ID.
 * @param array<string, mixed> $args      conversation_id override.
 * @return int
 */
function mankai_portal_obligation_conversation_id( $entity_id, $args = array() ) {
	$args  = is_array( $args ) ? $args : array();
	$given = absint( $args['conversation_id'] ?? 0 );
	if ( $given > 0 ) {
		return $given;
	}

	$entity_id = absint( $entity_id );
	if ( $entity_id < 1 ) {
		return 0;
	}

	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$invoice_cpt = defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ? MANKAI_PORTAL_INVOICE_CPT : '';
	$gallery_cpt = defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? MANKAI_PORTAL_GALLERY_CPT : '';
	$quote_cpt   = mankai_portal_obligation_quote_cpt();
	$pt          = function_exists( 'get_post_type' ) ? (string) get_post_type( $entity_id ) : '';

	if ( $gallery_cpt && $gallery_cpt === $pt ) {
		$sid = absint( get_post_meta( $entity_id, 'mankai_session_id', true ) );
		if ( $sid && function_exists( 'mankai_conv_context_conversation_for_session' ) ) {
			$cid = absint( mankai_conv_context_conversation_for_session( $sid ) );
			if ( $cid > 0 ) {
				return $cid;
			}
		}
		$uid = absint( get_post_meta( $entity_id, 'mankai_client_user_id', true ) );
		return mankai_portal_obligation_conversation_for_client_user( $uid );
	}

	if ( $quote_cpt && $quote_cpt === $pt ) {
		$uid = absint( get_post_meta( $entity_id, 'mankai_client_user_id', true ) );
		if ( $uid < 1 ) {
			$uid = absint( get_post_meta( $entity_id, 'mankai_quote_client_user_id', true ) );
		}
		return mankai_portal_obligation_conversation_for_client_user( $uid );
	}

	$session_id = $entity_id;
	if ( $invoice_cpt && $invoice_cpt === $pt ) {
		$src = absint( get_post_meta( $entity_id, 'mankai_invoice_source_project_id', true ) );
		if ( $src < 1 ) {
			$src = absint( get_post_meta( $entity_id, 'mankai_project_id', true ) );
		}
		if ( $src > 0 ) {
			$session_id = $src;
		} else {
			return mankai_portal_obligation_conversation_for_client_user( absint( get_post_meta( $entity_id, 'mankai_client_user_id', true ) ) );
		}
	}

	if ( function_exists( 'mankai_conv_context_conversation_for_session' ) && in_array( $pt, array( $session_cpt, $invoice_cpt ), true ) ) {
		$cid = absint( mankai_conv_context_conversation_for_session( $session_id ) );
		if ( $cid > 0 ) {
			return $cid;
		}
	}

	return mankai_portal_obligation_conversation_for_client_user( absint( get_post_meta( $entity_id, 'mankai_client_user_id', true ) ) );
}

/**
 * The client's own conversation (made when they have none), or 0 without a contact.
 *
 * @param int $user_id WP user ID.
 * @return int
 */
function mankai_portal_obligation_conversation_for_client_user( $user_id ) {
	$user_id = absint( $user_id );
	if ( $user_id < 1 ) {
		return 0;
	}
	$contact_id = function_exists( 'mankai_contact_for_wp_user' ) ? absint( mankai_contact_for_wp_user( $user_id ) ) : 0;
	if ( $contact_id < 1 ) {
		return 0;
	}
	if ( function_exists( 'mankai_conv_get_or_create_for_contact' ) ) {
		return absint( mankai_conv_get_or_create_for_contact( $contact_id, array( 'origin' => 'manual' ) ) );
	}
	return function_exists( 'mankai_conv_get_for_contact' ) ? absint( mankai_conv_get_for_contact( $contact_id ) ) : 0;
}

/**
 * Open card for this kind + entity, or 0.
 *
 * @param int                  $conversation_id Conversation ID.
 * @param string               $kind            Obligation kind.
 * @param int                  $entity_id       Entity post ID.
 * @param array<string, mixed> $args            item_id for custom.
 * @return int
 */
function mankai_portal_obligation_find_open_card( $conversation_id, $kind, $entity_id, $args = array() ) {
	$conversation_id = absint( $conversation_id );
	$kind            = sanitize_key( (string) $kind );
	$entity_id       = absint( $entity_id );
	$args            = is_array( $args ) ? $args : array();
	if ( $conversation_id < 1 || ! function_exists( 'mankai_conv_card_find_open' ) ) {
		return 0;
	}

	if ( 'pay' === $kind && $entity_id ) {
		foreach ( array( 'pay_retainer', 'pay_invoice', 'pay_balance' ) as $type ) {
			$id = (int) mankai_conv_card_find_open( $conversation_id, $type, 'invoice', $entity_id );
			if ( $id ) {
				return $id;
			}
		}
		return 0;
	}

	if ( 'sign' === $kind && $entity_id ) {
		$id = (int) mankai_conv_card_find_open( $conversation_id, 'sign_contract', 'document', $entity_id );
		if ( $id ) {
			return $id;
		}
		return mankai_portal_obligation_find_open_card_by_project( $conversation_id, 'sign_contract', $entity_id );
	}

	if ( 'questionnaire' === $kind && $entity_id ) {
		return (int) mankai_conv_card_find_open( $conversation_id, 'complete_questionnaire', 'questionnaire', $entity_id );
	}

	if ( 'quote' === $kind && $entity_id ) {
		return (int) mankai_conv_card_find_open( $conversation_id, 'approve_quote', 'quote', $entity_id );
	}

	if ( 'gallery' === $kind && $entity_id ) {
		return (int) mankai_conv_card_find_open( $conversation_id, 'select_photos', 'gallery', $entity_id );
	}

	return 0;
}

/**
 * An open card of this type for the session, matched by its project or session, or 0.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $action_type     Card type.
 * @param int    $project_id      Session / project ID.
 * @return int
 */
function mankai_portal_obligation_find_open_card_by_project( $conversation_id, $action_type, $project_id ) {
	foreach ( mankai_portal_obligation_open_cards( $conversation_id ) as $card ) {
		if ( sanitize_key( (string) ( $card['action_type'] ?? '' ) ) !== sanitize_key( $action_type ) ) {
			continue;
		}
		if ( absint( $card['project_id'] ?? 0 ) === absint( $project_id ) || absint( $card['session_id'] ?? 0 ) === absint( $project_id ) ) {
			return absint( $card['id'] ?? 0 );
		}
	}
	return 0;
}

/**
 * Open cards on a conversation.
 *
 * @param int $conversation_id Conversation ID.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_obligation_open_cards( $conversation_id ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	if ( $conversation_id < 1 || ! function_exists( 'mankai_conv_cards_table' ) || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return array();
	}
	$table  = mankai_conv_cards_table();
	$states = function_exists( 'mankai_conv_card_open_states' ) ? mankai_conv_card_open_states() : array( 'pending' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT * FROM %i WHERE conversation_id = %d AND state IN (' . implode( ',', array_fill( 0, count( $states ), '%s' ) ) . ') ORDER BY id ASC',
			array_merge( array( $table, $conversation_id ), $states )
		),
		ARRAY_A
	);
	return is_array( $rows ) ? $rows : array();
}

/**
 * Numeric object_id for a custom card (stable from item_id).
 *
 * @param string $item_id Action item id.
 * @return int
 */
function mankai_portal_obligation_custom_object_id( $item_id ) {
	$item_id = sanitize_key( (string) $item_id );
	if ( '' === $item_id ) {
		return 0;
	}
	$oid = absint( sprintf( '%u', crc32( $item_id ) ) );
	return $oid ? $oid : 1;
}

/**
 * Args for `mankai_conv_card_create` (always notify=0).
 *
 * @param string               $kind      Obligation kind.
 * @param int                  $entity_id Entity post ID.
 * @param array<string, mixed> $args      Staff / remind args.
 * @return array<string, mixed>
 */
function mankai_portal_obligation_card_create_args( $kind, $entity_id, $args ) {
	$kind        = sanitize_key( (string) $kind );
	$entity_id   = absint( $entity_id );
	$args        = is_array( $args ) ? $args : array();
	$action_type = mankai_portal_obligation_action_type_for_kind( $kind, $entity_id, $args );
	$object_type = mankai_portal_obligation_object_type_for_kind( $kind );
	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$pt          = $entity_id && function_exists( 'get_post_type' ) ? (string) get_post_type( $entity_id ) : '';
	$session_id  = absint( $args['session_id'] ?? 0 );
	if ( $session_id < 1 && $session_cpt === $pt ) {
		$session_id = $entity_id;
	}
	if ( $session_id < 1 && 'gallery' === $kind && $entity_id && function_exists( 'get_post_meta' ) ) {
		$session_id = absint( get_post_meta( $entity_id, 'mankai_session_id', true ) );
	}

	$object_id = $entity_id;
	$meta      = array(
		'fingerprint' => mankai_portal_obligation_fingerprint( $kind, $entity_id, $args ),
		'kind'        => $kind,
	);

	$title = sanitize_text_field( (string) ( $args['title'] ?? '' ) );
	if ( '' === $title && function_exists( 'mankai_conv_card_cta_label' ) ) {
		$title = sanitize_text_field( (string) mankai_conv_card_cta_label( array( 'action_type' => $action_type ) ) );
	}

	$create = array(
		'action_type'     => $action_type,
		'object_type'     => $object_type,
		'object_id'       => $object_id,
		'project_id'      => $session_id ? $session_id : $entity_id,
		'session_id'      => $session_id,
		'title'           => $title,
		'notify'          => 0,
		'created_by_type' => 'staff',
		'created_by_id'   => function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0,
		'auth_required'   => function_exists( 'mankai_conv_card_auth_required_for_type' )
			? mankai_conv_card_auth_required_for_type( $action_type )
			: 'wp_login',
	);

	if ( 'custom' === $kind ) {
		$item_id             = sanitize_key( (string) ( $args['item_id'] ?? '' ) );
		$create['object_id'] = mankai_portal_obligation_custom_object_id( $item_id );
		$create['cta_url']   = mankai_portal_obligation_custom_cta_url( $entity_id, $args );
		$meta['item_id']     = $item_id;
		if ( '' === $create['title'] && isset( $args['item']['title'] ) ) {
			$create['title'] = sanitize_text_field( (string) $args['item']['title'] );
		}
	}

	if ( 'sign' === $kind && function_exists( 'mankai_portal_doc_get_primary_unsigned_instance' ) ) {
		$inst = mankai_portal_doc_get_primary_unsigned_instance( $entity_id );
		if ( is_array( $inst ) && ! empty( $inst['title'] ) && '' === (string) ( $args['title'] ?? '' ) ) {
			$create['title'] = sanitize_text_field( (string) $inst['title'] );
		}
		if ( is_array( $inst ) && ! empty( $inst['instance_id'] ) ) {
			$meta['instance_id'] = sanitize_key( (string) $inst['instance_id'] );
		}
	}

	$create['meta'] = $meta;
	return $create;
}

/**
 * Portal URL for a custom card.
 *
 * @param int                  $entity_id Parent post ID.
 * @param array<string, mixed> $args      Optional cta_url.
 * @return string
 */
function mankai_portal_obligation_custom_cta_url( $entity_id, $args = array() ) {
	$args = is_array( $args ) ? $args : array();
	if ( ! empty( $args['cta_url'] ) && function_exists( 'mankai_conv_card_sanitize_cta_url' ) ) {
		$clean = mankai_conv_card_sanitize_cta_url( (string) $args['cta_url'] );
		if ( '' !== $clean ) {
			return $clean;
		}
	}
	$entity_id = absint( $entity_id );
	if ( $entity_id && function_exists( 'mankai_portal_get_view_session_url' ) ) {
		$url = (string) mankai_portal_get_view_session_url( $entity_id );
		if ( '' !== $url ) {
			return $url;
		}
	}
	if ( function_exists( 'home_url' ) ) {
		return home_url( '/' );
	}
	return '';
}

/**
 * Send the typed Email Customizer event. Never conversation_action_card.
 *
 * @param string               $kind      Obligation kind.
 * @param int                  $entity_id Entity post ID.
 * @param array<string, mixed> $args      Remind args.
 * @param bool                 $created   True when ensure just created the card.
 * @return array{ok:bool,event:string,message:string,retryable:bool}
 */
function mankai_portal_obligation_send_mail( $kind, $entity_id, $args, $created ) {
	unset( $created );
	$kind      = sanitize_key( (string) $kind );
	$entity_id = absint( $entity_id );
	$args      = is_array( $args ) ? $args : array();
	$force     = ! empty( $args['force'] );

	if ( ! function_exists( 'mankai_portal_email_events_trigger' ) ) {
		return array(
			'ok'      => false,
			'event'   => '',
			'message' => __( 'Email events are not available.', 'mankai-crm' ),
		);
	}

	$event   = '';
	$context = array(
		'project_id' => $entity_id,
		'entity_id'  => $entity_id,
	);

	// The per-kind merge values are in shared/client-obligation-mail.php.
	if ( 'sign' === $kind ) {
		$event   = mankai_portal_obligation_sign_event( $entity_id, $args );
		$context = mankai_portal_obligation_sign_mail_context( $entity_id, $args, $context );
	} elseif ( 'pay' === $kind ) {
		$event = mankai_portal_obligation_payment_event_key( $entity_id );
	} elseif ( 'questionnaire' === $kind ) {
		$event   = 'questionnaire_reminder';
		$context = mankai_portal_obligation_questionnaire_mail_context( $entity_id, $context );
	} elseif ( 'custom' === $kind ) {
		$event = 'conversation_action_card';
		$item  = ( isset( $args['item'] ) && is_array( $args['item'] ) ) ? $args['item'] : null;
		$title = sanitize_text_field( (string) ( $args['title'] ?? ( is_array( $item ) ? ( $item['title'] ?? '' ) : '' ) ) );
		$desc  = '';
		if ( is_array( $item ) ) {
			$raw  = (string) ( $item['description'] ?? '' );
			$desc = function_exists( 'wp_kses_post' ) ? wp_kses_post( $raw ) : $raw;
		} elseif ( ! empty( $args['body'] ) ) {
			$raw  = (string) $args['body'];
			$desc = function_exists( 'wp_kses_post' ) ? wp_kses_post( $raw ) : $raw;
		}
		$context['card_title']   = '' !== $title ? $title : __( 'Action needed', 'mankai-crm' );
		$context['message']      = $desc;
		$context['contact_name'] = sanitize_text_field( (string) ( $args['client_name'] ?? '' ) );
		$cta                     = sanitize_text_field( (string) ( $args['cta_url'] ?? '' ) );
		if ( '' === $cta && function_exists( 'mankai_portal_get_dashboard_url' ) ) {
			$cta = (string) mankai_portal_get_dashboard_url();
		}
		$context['conversation_url'] = $cta;
	} elseif ( 'quote' === $kind ) {
		$event   = 'quote_follow_up';
		$context = mankai_portal_obligation_quote_mail_context( $entity_id, $context );
	} elseif ( 'gallery' === $kind ) {
		$event   = 'gallery_selection_reminder';
		$context = mankai_portal_obligation_gallery_mail_context( $entity_id, $context );
	}

	$recipient = mankai_portal_obligation_mail_recipient( $kind, $entity_id );
	if ( ! empty( $recipient['email'] ) && function_exists( 'is_email' ) && is_email( $recipient['email'] ) ) {
		$context['_override_recipient'] = $recipient['email'];
		$context['client_name']         = sanitize_text_field( (string) ( $recipient['name'] ?? '' ) );
		if ( ! empty( $recipient['user_id'] ) ) {
			$context['user_id'] = absint( $recipient['user_id'] );
		}
	}

	// The studio's template as saved: a field it emptied stays empty (the defaults are never written back).
	$result = $event
		? mankai_portal_obligation_deliver( $event, $context, $force )
		: array(
			'ok'      => false,
			'message' => __( 'Unknown email event.', 'mankai-crm' ),
		);

	return array(
		'ok'        => ! empty( $result['ok'] ),
		'event'     => $event,
		'message'   => (string) ( $result['message'] ?? '' ),
		'retryable' => ! empty( $result['retryable'] ), // A mail error, worth trying again; anything else is a skip.
	);
}

/**
 * Post meta key for the fingerprint last-sent map.
 *
 * @return string
 */
function mankai_portal_obligation_last_sent_meta_key() {
	return '_mankai_obligation_last_reminded';
}

/**
 * Parse a unix timestamp or mysql datetime into a unix timestamp.
 *
 * @param mixed $raw Meta value.
 * @return int
 */
function mankai_portal_obligation_parse_time( $raw ) {
	if ( is_numeric( $raw ) && (int) $raw > 10000 ) {
		return (int) $raw;
	}
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return 0;
	}
	$ts = strtotime( $raw );
	return $ts ? (int) $ts : 0;
}

/**
 * Unix timestamp of last successful remind for this fingerprint, or 0.
 *
 * Canonical store is `_mankai_obligation_last_reminded[fingerprint]`. Legacy
 * metas are read so staff / cron share one clock.
 *
 * @param string $kind        Obligation kind.
 * @param int    $entity_id   Entity post ID.
 * @param string $fingerprint Fingerprint.
 * @return int
 */
function mankai_portal_obligation_last_sent( $kind, $entity_id, $fingerprint ) {
	$kind        = sanitize_key( (string) $kind );
	$entity_id   = absint( $entity_id );
	$fingerprint = (string) $fingerprint;
	$last        = 0;
	if ( $entity_id && $fingerprint && function_exists( 'get_post_meta' ) ) {
		$map = get_post_meta( $entity_id, mankai_portal_obligation_last_sent_meta_key(), true );
		if ( is_array( $map ) && isset( $map[ $fingerprint ] ) ) {
			$last = absint( $map[ $fingerprint ] );
		}
	}
	if ( 'sign' === $kind && $entity_id ) {
		$last = max( $last, absint( get_post_meta( $entity_id, '_mankai_contract_reminder_last_at', true ) ) );
		$last = max( $last, mankai_portal_obligation_parse_time( get_post_meta( $entity_id, '_mankai_doc_sign_reminder_sent', true ) ) );
	}
	if ( 'pay' === $kind && $entity_id ) {
		if ( function_exists( 'mankai_portal_invoice_account_get_last_reminder_sent' ) ) {
			$last = max( $last, absint( mankai_portal_invoice_account_get_last_reminder_sent( $entity_id ) ) );
		}
		$last = max( $last, absint( get_post_meta( $entity_id, 'mankai_email_events_upcoming_sent_at', true ) ) );
		$last = max( $last, absint( get_post_meta( $entity_id, 'mankai_email_events_overdue_sent_at', true ) ) );
	}
	if ( 'quote' === $kind && $entity_id ) {
		$last = max( $last, mankai_portal_obligation_parse_time( get_post_meta( $entity_id, '_mankai_quote_followup_sent', true ) ) );
	}
	if ( 'gallery' === $kind && $entity_id ) {
		$last = max( $last, mankai_portal_obligation_parse_time( get_post_meta( $entity_id, '_mankai_sel_reminder_sent', true ) ) );
	}
	return $last;
}

/**
 * Meta key holding in-flight reminder attempts.
 *
 * @return string
 */
function mankai_portal_obligation_attempt_meta_key() {
	return '_mankai_obligation_attempt';
}

/**
 * How long an unresolved attempt suppresses a retry.
 *
 * @return int Seconds.
 */
function mankai_portal_obligation_attempt_window() {
	$window = defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600;
	return (int) apply_filters( 'mankai_portal_obligation_attempt_window', $window );
}

/**
 * Record that a reminder send is about to be attempted.
 *
 * Audit A7-11: the "already sent" marker was written only AFTER the mail call
 * returned. Any fatal, PHP timeout or killed WP-Cron request between the send
 * and that write left the client emailed and the site unaware, so the one-shot
 * kinds re-sent on the next three-hourly tick. Stamping the attempt first means
 * an interrupted send is treated as "unknown, do not repeat" rather than "never
 * happened" - the safe direction for something already in a client's inbox.
 *
 * @param string $kind        Obligation kind.
 * @param int    $entity_id   Entity post ID.
 * @param string $fingerprint Reminder fingerprint.
 * @return void
 */
function mankai_portal_obligation_mark_attempt( $kind, $entity_id, $fingerprint ) {
	$entity_id   = absint( $entity_id );
	$fingerprint = (string) $fingerprint;
	if ( ! $entity_id || '' === $fingerprint ) {
		return;
	}
	$map = get_post_meta( $entity_id, mankai_portal_obligation_attempt_meta_key(), true );
	if ( ! is_array( $map ) ) {
		$map = array();
	}
	$now = time();
	// Drop anything already past its window so the map cannot grow without end.
	foreach ( $map as $key => $ts ) {
		if ( ( $now - (int) $ts ) > mankai_portal_obligation_attempt_window() ) {
			unset( $map[ $key ] );
		}
	}
	$map[ $fingerprint ] = $now;
	update_post_meta( $entity_id, mankai_portal_obligation_attempt_meta_key(), $map );
}

/**
 * Clear an attempt marker once its outcome is known either way.
 *
 * @param string $kind        Obligation kind.
 * @param int    $entity_id   Entity post ID.
 * @param string $fingerprint Reminder fingerprint.
 * @return void
 */
function mankai_portal_obligation_clear_attempt( $kind, $entity_id, $fingerprint ) {
	$entity_id   = absint( $entity_id );
	$fingerprint = (string) $fingerprint;
	if ( ! $entity_id || '' === $fingerprint ) {
		return;
	}
	$map = get_post_meta( $entity_id, mankai_portal_obligation_attempt_meta_key(), true );
	if ( ! is_array( $map ) || ! array_key_exists( $fingerprint, $map ) ) {
		return;
	}
	unset( $map[ $fingerprint ] );
	update_post_meta( $entity_id, mankai_portal_obligation_attempt_meta_key(), $map );
}

/**
 * Timestamp of an unresolved attempt, or 0.
 *
 * @param string $kind        Obligation kind.
 * @param int    $entity_id   Entity post ID.
 * @param string $fingerprint Reminder fingerprint.
 * @return int
 */
function mankai_portal_obligation_attempt_at( $kind, $entity_id, $fingerprint ) {
	$entity_id   = absint( $entity_id );
	$fingerprint = (string) $fingerprint;
	if ( ! $entity_id || '' === $fingerprint ) {
		return 0;
	}
	$map = get_post_meta( $entity_id, mankai_portal_obligation_attempt_meta_key(), true );
	if ( ! is_array( $map ) || empty( $map[ $fingerprint ] ) ) {
		return 0;
	}
	$ts = (int) $map[ $fingerprint ];
	if ( ( time() - $ts ) > mankai_portal_obligation_attempt_window() ) {
		return 0;
	}
	return $ts;
}

/**
 * Record last-sent on the fingerprint map and legacy metas.
 *
 * @param string $kind        Obligation kind.
 * @param int    $entity_id   Entity post ID.
 * @param string $fingerprint Fingerprint.
 * @return void
 */
function mankai_portal_obligation_touch_last_sent( $kind, $entity_id, $fingerprint ) {
	$kind        = sanitize_key( (string) $kind );
	$entity_id   = absint( $entity_id );
	$fingerprint = (string) $fingerprint;
	if ( ! $entity_id || '' === $fingerprint ) {
		return;
	}
	$map = get_post_meta( $entity_id, mankai_portal_obligation_last_sent_meta_key(), true );
	if ( ! is_array( $map ) ) {
		$map = array();
	}
	$now                 = time();
	$map[ $fingerprint ] = $now;
	update_post_meta( $entity_id, mankai_portal_obligation_last_sent_meta_key(), $map );

	if ( 'sign' === $kind ) {
		update_post_meta( $entity_id, '_mankai_contract_reminder_last_at', $now );
		update_post_meta( $entity_id, '_mankai_doc_sign_reminder_sent', function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' ) );
	}
	if ( 'pay' === $kind ) {
		if ( function_exists( 'mankai_portal_invoice_account_record_last_reminder_sent' ) ) {
			mankai_portal_invoice_account_record_last_reminder_sent( $entity_id );
		}
		// Count this reminder against the current due date so the automatic
		// ladder can be bounded (A7-10).
		$run_overdue    = function_exists( 'mankai_portal_is_overdue' ) && mankai_portal_is_overdue( $entity_id );
		$run_count_meta = $run_overdue ? 'mankai_email_events_overdue_run_count' : 'mankai_email_events_upcoming_run_count';
		update_post_meta( $entity_id, $run_count_meta, (int) get_post_meta( $entity_id, $run_count_meta, true ) + 1 );
		$overdue = function_exists( 'mankai_portal_is_overdue' ) && mankai_portal_is_overdue( $entity_id );
		update_post_meta( $entity_id, $overdue ? 'mankai_email_events_overdue_sent_at' : 'mankai_email_events_upcoming_sent_at', $now );
		$due_key = '';
		if ( function_exists( 'mankai_portal_calc_next_due_date' ) ) {
			$next = mankai_portal_calc_next_due_date( $entity_id );
			if ( is_array( $next ) && ! empty( $next['date'] ) && $next['date'] instanceof DateTimeImmutable ) {
				$due_key = $next['date']->format( 'Y-m-d' );
			}
		}
		if ( '' !== $due_key ) {
			update_post_meta( $entity_id, $overdue ? 'mankai_email_events_overdue_due_key' : 'mankai_email_events_upcoming_due_key', $due_key );
		}
	}
	if ( 'quote' === $kind ) {
		update_post_meta( $entity_id, '_mankai_quote_followup_sent', function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' ) );
	}
	if ( 'gallery' === $kind ) {
		update_post_meta( $entity_id, '_mankai_sel_reminder_sent', function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' ) );
	}

	mankai_portal_obligation_touch_first_sent( $entity_id, $fingerprint, $now );
}

/**
 * Post meta key for the fingerprint first-sent map (Messages task posted).
 *
 * @return string
 */
function mankai_portal_obligation_first_sent_meta_key() {
	return '_mankai_obligation_first_reminded';
}

/**
 * Record the first time an obligation was posted to Messages for this fingerprint.
 *
 * @param int    $entity_id   Entity post ID.
 * @param string $fingerprint Fingerprint.
 * @param int    $ts          Unix timestamp.
 * @return void
 */
function mankai_portal_obligation_touch_first_sent( $entity_id, $fingerprint, $ts = 0 ) {
	$entity_id   = absint( $entity_id );
	$fingerprint = (string) $fingerprint;
	if ( ! $entity_id || '' === $fingerprint || ! function_exists( 'get_post_meta' ) ) {
		return;
	}
	$key = mankai_portal_obligation_first_sent_meta_key();
	$map = get_post_meta( $entity_id, $key, true );
	if ( ! is_array( $map ) ) {
		$map = array();
	}
	if ( isset( $map[ $fingerprint ] ) && absint( $map[ $fingerprint ] ) > 0 ) {
		return;
	}
	$map[ $fingerprint ] = $ts > 0 ? absint( $ts ) : time();
	update_post_meta( $entity_id, $key, $map );
}

/**
 * When the obligation task first appeared in Messages (card created or first remind).
 *
 * @param string               $kind      Obligation kind.
 * @param int                  $entity_id Entity post ID.
 * @param array<string, mixed> $args      Optional item_id / pay_type.
 * @return int Unix timestamp or 0.
 */
function mankai_portal_obligation_posted_ts( $kind, $entity_id, $args = array() ) {
	$kind        = sanitize_key( (string) $kind );
	$entity_id   = absint( $entity_id );
	$args        = is_array( $args ) ? $args : array();
	$fingerprint = mankai_portal_obligation_fingerprint( $kind, $entity_id, $args );
	$posted      = 0;

	if ( $entity_id && $fingerprint && function_exists( 'get_post_meta' ) ) {
		$map = get_post_meta( $entity_id, mankai_portal_obligation_first_sent_meta_key(), true );
		if ( is_array( $map ) && ! empty( $map[ $fingerprint ] ) ) {
			$posted = absint( $map[ $fingerprint ] );
		}
	}

	$conversation_id = mankai_portal_obligation_conversation_id( $entity_id, $args );
	if ( $conversation_id > 0 ) {
		$card_id = mankai_portal_obligation_find_open_card( $conversation_id, $kind, $entity_id, $args );
		if ( $card_id && function_exists( 'mankai_conv_card_get' ) ) {
			$card = mankai_conv_card_get( $card_id );
			if ( is_array( $card ) && ! empty( $card['created_at'] ) ) {
				$card_ts = mankai_portal_obligation_parse_time( $card['created_at'] );
				if ( $card_ts > 0 ) {
					$posted = $posted > 0 ? min( $posted, $card_ts ) : $card_ts;
				}
			}
		}
	}

	return $posted;
}

/**
 * Staff-facing recommendation interval before another nudge (default 5 days).
 *
 * @param string $kind Obligation kind.
 * @return int Seconds.
 */
function mankai_portal_obligation_recommend_remind_interval_seconds( $kind = '' ) {
	$default = 5 * ( defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400 );
	$n       = function_exists( 'apply_filters' )
		? (int) apply_filters( 'mankai_portal_obligation_recommend_remind_interval_seconds', $default, sanitize_key( (string) $kind ) )
		: $default;
	return max( DAY_IN_SECONDS, $n );
}

/**
 * Booking-detail / staff CTA copy for obligation reminders.
 *
 * @param string               $kind      Obligation kind.
 * @param int                  $entity_id Entity post ID.
 * @param array<string, mixed> $args      Optional item_id / pay_type.
 * @return array<string, mixed>
 */
function mankai_portal_obligation_reminder_cta_state( $kind, $entity_id, $args = array() ) {
	$kind        = sanitize_key( (string) $kind );
	$entity_id   = absint( $entity_id );
	$args        = is_array( $args ) ? $args : array();
	$fingerprint = mankai_portal_obligation_fingerprint( $kind, $entity_id, $args );
	$last_ts     = mankai_portal_obligation_last_sent( $kind, $entity_id, $fingerprint );
	$posted_ts   = mankai_portal_obligation_posted_ts( $kind, $entity_id, $args );
	$interval    = mankai_portal_obligation_recommend_remind_interval_seconds( $kind );
	$now         = time();
	$date_fmt    = get_option( 'date_format' );
	$time_fmt    = get_option( 'time_format' );
	$dt_fmt      = trim( $date_fmt . ' ' . $time_fmt );

	$state = array(
		'label'             => __( 'Send reminder', 'mankai-crm' ),
		'hint'              => '',
		'posted_line'       => '',
		'recommend_line'    => '',
		'last_ts'           => $last_ts,
		'posted_ts'         => $posted_ts,
		'sent_before'       => false,
		'recommend_now'     => false,
		'next_recommend_ts' => 0,
	);

	if ( $last_ts > 0 ) {
		$state['sent_before']       = true;
		$state['label']             = __( 'Send again', 'mankai-crm' );
		$state['next_recommend_ts'] = $last_ts + $interval;
		$state['recommend_now']     = $now >= $state['next_recommend_ts'];
		$state['hint']              = sprintf(
			/* translators: %s: localized date/time of last reminder */
			__( 'Last reminded %s', 'mankai-crm' ),
			date_i18n( $dt_fmt, $last_ts )
		);
		if ( $state['recommend_now'] ) {
			$state['recommend_line'] = __( 'Follow-up suggested', 'mankai-crm' );
		}
	} elseif ( $posted_ts > 0 ) {
		$state['hint'] = sprintf(
			/* translators: %s: localized date/time task posted to Messages */
			__( 'In Messages since %s', 'mankai-crm' ),
			date_i18n( $dt_fmt, $posted_ts )
		);
	} else {
		$state['hint'] = __( 'Posts in Messages and emails the client', 'mankai-crm' );
	}

	return $state;
}

/**
 * Merge reminder guidance into booking-detail row subcopy.
 *
 * @param string               $base_sub Base row description.
 * @param array<string, mixed> $state    Output from mankai_portal_obligation_reminder_cta_state().
 * @return string
 */
function mankai_portal_obligation_reminder_row_sub( $base_sub, array $state ) {
	$date_fmt = get_option( 'date_format' );
	$last_ts  = absint( $state['last_ts'] ?? 0 );
	if ( $last_ts > 0 ) {
		$line = sprintf(
			/* translators: %s: localized date */
			__( 'Last reminded %s', 'mankai-crm' ),
			date_i18n( $date_fmt, $last_ts )
		);
		if ( ! empty( $state['recommend_now'] ) && ! empty( $state['recommend_line'] ) ) {
			$line .= ' · ' . (string) $state['recommend_line'];
		}
		return $line;
	}
	$posted_ts = absint( $state['posted_ts'] ?? 0 );
	if ( $posted_ts > 0 ) {
		return sprintf(
			/* translators: %s: localized date */
			__( 'In Messages since %s', 'mankai-crm' ),
			date_i18n( $date_fmt, $posted_ts )
		);
	}
	return trim( (string) $base_sub );
}

/**
 * Apply reminder CTA labels/hints for session booking-detail rows.
 *
 * @param array<string, mixed> $cta         CTA array (by ref).
 * @param string               $kind        Obligation kind.
 * @param int                  $session_id  Session post ID.
 * @param array<string, mixed> $args        Optional pay_type / item_id.
 * @return array<string, mixed> Reminder state for row subcopy.
 */
function mankai_portal_session_apply_reminder_cta( array &$cta, $kind, $session_id, $args = array() ) {
	if ( ! function_exists( 'mankai_portal_obligation_reminder_cta_state' ) ) {
		return array();
	}
	$state = mankai_portal_obligation_reminder_cta_state( $kind, absint( $session_id ), $args );
	if ( ! empty( $state['label'] ) ) {
		$cta['label'] = (string) $state['label'];
	}
	if ( ! empty( $state['hint'] ) ) {
		$cta['hint']  = (string) $state['hint'];
		$cta['title'] = (string) $state['hint'];
	}
	if ( ! empty( $state['sent_before'] ) ) {
		$cta['class'] = trim( (string) ( $cta['class'] ?? '' ) . ' cp-sv-bd-row__cta--sent' );
	}
	return $state;
}

/**
 * Cron cadence: sign / quote / gallery are one-shot; pay skips if mailed within 24 hours.
 *
 * @param string $kind      Obligation kind.
 * @param int    $entity_id Entity post ID.
 * @return bool True when cron should not send.
 */
function mankai_portal_obligation_cron_should_skip( $kind, $entity_id ) {
	$kind      = sanitize_key( (string) $kind );
	$entity_id = absint( $entity_id );
	$fp        = mankai_portal_obligation_fingerprint( $kind, $entity_id );
	if ( ! $entity_id || '' === $fp ) {
		return true;
	}
	$last = mankai_portal_obligation_last_sent( $kind, $entity_id, $fp );

	// An attempt whose outcome was never recorded blocks cron too (A7-11).
	$attempt = mankai_portal_obligation_attempt_at( $kind, $entity_id, $fp );
	if ( $attempt > $last ) {
		$last = $attempt;
	}

	if ( $last < 1 ) {
		return false;
	}
	if ( in_array( $kind, array( 'sign', 'quote', 'gallery' ), true ) ) {
		return true;
	}

	$window = defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400;
	if ( ( time() - $last ) < $window ) {
		return true;
	}

	// Audit A7-10: for 'pay' the 24-hour window was the ONLY guard, so a client
	// with an open balance received a dunning email every single day, forever,
	// with no cap and no escalation - and the studio had no way to see why.
	// The per-due-date marker that was meant to bound this
	// (mankai_email_events_overdue_due_key) was written but never read by anything.
	// It is read here, and the run is capped per due date.
	if ( 'pay' === $kind ) {
		return mankai_portal_obligation_pay_run_is_exhausted( $entity_id ); // shared/payment-reminder-ladder.php.
	}

	return false;
}

/**
 * Cron entry: same write API as staff Remind, without force; a refused email is tried again on
 * the next runs (shared/client-obligation-mail.php).
 *
 * @param string               $kind      Obligation kind.
 * @param int                  $entity_id Entity post ID.
 * @param array<string, mixed> $args      Extra remind args.
 * @return array<string, mixed>
 */
function mankai_portal_obligation_remind_from_cron( $kind, $entity_id, $args = array() ) {
	$args           = is_array( $args ) ? $args : array();
	$args['source'] = 'cron';
	$args['force']  = false;
	return mankai_portal_obligation_remind_with_mail_retry( $kind, $entity_id, $args );
}

/**
 * What to tell staff when the Messages card couldn't be posted.
 *
 * @param string $reason Ensure/remind reason key.
 * @return string
 */
function mankai_portal_obligation_ensure_error_message( $reason ) {
	$reason = sanitize_key( (string) $reason );
	$map    = array(
		'no_conversation'    => __( 'No client conversation is available for this record.', 'mankai-crm' ),
		'create_failed'      => __( 'Could not post the reminder in Messages.', 'mankai-crm' ),
		'cards_unavailable'  => __( 'Messages are not available.', 'mankai-crm' ),
		'item_create_failed' => __( 'Could not create the client task.', 'mankai-crm' ),
		'item_not_found'     => __( 'Task not found.', 'mankai-crm' ),
	);
	return isset( $map[ $reason ] ) ? $map[ $reason ] : __( 'Could not send reminder.', 'mankai-crm' );
}

/**
 * True when the session is cancelled or a no-show (not shown on the client list).
 *
 * @param int $session_id Session post ID.
 * @return bool
 */
function mankai_portal_obligation_session_is_cancelled( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 || ! function_exists( 'get_post_meta' ) ) {
		return false;
	}
	$status = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_status', true ) );
	return in_array( $status, array( 'cancelled', 'canceled', 'no_show' ), true );
}

/**
 * True when a questionnaire form is attached to the session.
 *
 * @param int $session_id Session post ID.
 * @return bool
 */
function mankai_portal_obligation_questionnaire_is_assigned( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 || ! function_exists( 'get_post_meta' ) ) {
		return false;
	}
	$ref = (string) get_post_meta( $session_id, '_mankai_questionnaire_form_id', true );
	return '' !== $ref && '0' !== $ref;
}

/**
 * Session title for list subs.
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_portal_obligation_session_title( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 || ! function_exists( 'get_the_title' ) ) {
		return '';
	}
	return sanitize_text_field( (string) get_the_title( $session_id ) );
}

/**
 * Short session date for list subs (M j).
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_portal_obligation_session_when( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 || ! function_exists( 'get_post_meta' ) ) {
		return '';
	}
	$raw = sanitize_text_field( (string) get_post_meta( $session_id, 'mankai_session_date', true ) );
	if ( '' === $raw ) {
		return '';
	}
	$ts = strtotime( $raw );
	if ( ! $ts ) {
		return '';
	}
	return function_exists( 'date_i18n' ) ? (string) date_i18n( 'M j', $ts ) : gmdate( 'M j', $ts );
}

/**
 * Primary gallery ID for a session, or 0.
 *
 * @param int $session_id Session post ID.
 * @return int
 */
function mankai_portal_obligation_gallery_id_for_session( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 ) {
		return 0;
	}
	if ( function_exists( 'get_post_meta' ) ) {
		$gid = absint( get_post_meta( $session_id, 'mankai_gallery_id', true ) );
		if ( $gid ) {
			return $gid;
		}
	}
	if ( function_exists( 'mankai_portal_get_gallery_for_session' ) ) {
		$gal = mankai_portal_get_gallery_for_session( $session_id );
		if ( is_array( $gal ) ) {
			return absint( $gal['ID'] ?? ( $gal['id'] ?? 0 ) );
		}
	}
	return 0;
}

/**
 * True while the gallery is in its picking phase (published, asking for picks) and not submitted.
 *
 * @param int $gallery_id Gallery post ID.
 * @return bool
 */
function mankai_portal_obligation_gallery_needs_selection( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( $gallery_id < 1 || ! function_exists( 'get_post_meta' ) ) {
		return false;
	}
	if ( mankai_portal_obligation_is_done( 'gallery', $gallery_id ) ) {
		return false;
	}
	$status = sanitize_key( (string) get_post_meta( $gallery_id, 'mankai_gallery_status', true ) );
	if ( 'published' !== $status ) {
		return false;
	}
	return function_exists( 'mankai_portal_gallery_needs_client_selections' ) ? mankai_portal_gallery_needs_client_selections( $gallery_id ) : (bool) get_post_meta( $gallery_id, 'mankai_selection_enabled', true );
}

/**
 * Sent quotes still waiting on the client (user-level, not session-scoped).
 *
 * @param int $user_id Client user ID.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_obligation_open_quotes_for_user( $user_id ) {
	$user_id = absint( $user_id );
	if ( $user_id < 1 || ! function_exists( 'get_posts' ) ) {
		return array();
	}

	$ids = get_posts(
		array(
			'post_type'      => mankai_portal_obligation_quote_cpt(),
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array(
				array(
					'key'   => 'mankai_client_user_id',
					'value' => $user_id,
					'type'  => 'NUMERIC',
				),
				array(
					'key'   => 'mankai_quote_status',
					'value' => 'sent',
				),
			),
		)
	);

	$out = array();
	foreach ( (array) $ids as $qid ) {
		$qid = absint( $qid );
		if ( $qid < 1 || mankai_portal_obligation_is_done( 'quote', $qid ) ) {
			continue;
		}
		$norm = mankai_portal_obligation_normalize_list_row(
			array(
				'title'       => __( 'Review quote', 'mankai-crm' ),
				'object_id'   => $qid,
				'project_id'  => 0,
				'kind'        => 'quote',
				'action_type' => 'approve_quote',
			),
			0
		);
		if ( ! empty( $norm['title'] ) ) {
			$out[] = $norm;
		}
	}
	return $out;
}

/**
 * One client-facing list for a session. Cards win; custom tasks fill holes;
 * unsigned / unpaid / questionnaire facts fill the rest (D-3).
 *
 * @param int $session_id Session post ID.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_obligation_client_list( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 || mankai_portal_obligation_session_is_cancelled( $session_id ) ) {
		return array();
	}

	$cards     = array();
	$has_kind  = array();
	$raw_cards = function_exists( 'mankai_portal_session_open_action_cards' )
		? mankai_portal_session_open_action_cards( $session_id )
		: array();
	foreach ( (array) $raw_cards as $card ) {
		if ( ! is_array( $card ) ) {
			continue;
		}
		$type = sanitize_key( (string) ( $card['action_type'] ?? '' ) );
		$kind = mankai_portal_obligation_kind_from_action_type( $type );
		if ( '' === $kind ) {
			continue;
		}
		$meta              = function_exists( 'mankai_conv_card_meta_array' ) ? mankai_conv_card_meta_array( $card ) : array();
		$card['item_id']   = sanitize_key( (string) ( $meta['item_id'] ?? ( $card['item_id'] ?? '' ) ) );
		$card['kind']      = $kind;
		$cards[]           = $card;
		$has_kind[ $kind ] = true;
	}

	$synthesized = array();
	if ( empty( $has_kind['sign'] ) && ! mankai_portal_obligation_is_done( 'sign', $session_id ) ) {
		$synthesized[] = array(
			'title'       => __( 'Sign contract', 'mankai-crm' ),
			'object_id'   => $session_id,
			'project_id'  => $session_id,
			'kind'        => 'sign',
			'action_type' => 'sign_contract',
			'tab'         => 'documents',
		);
	}
	if ( empty( $has_kind['pay'] ) && ! mankai_portal_obligation_is_done( 'pay', $session_id ) ) {
		$pay_type      = mankai_portal_obligation_action_type_for_kind( 'pay', $session_id );
		$synthesized[] = array(
			'title'       => ( 'pay_retainer' === $pay_type ) ? __( 'Pay retainer', 'mankai-crm' ) : __( 'Pay balance', 'mankai-crm' ),
			'object_id'   => $session_id,
			'project_id'  => $session_id,
			'kind'        => 'pay',
			'action_type' => $pay_type,
			'pay'         => true,
		);
	}
	if ( empty( $has_kind['questionnaire'] ) && mankai_portal_obligation_questionnaire_is_assigned( $session_id ) && ! mankai_portal_obligation_is_done( 'questionnaire', $session_id ) ) {
		$synthesized[] = array(
			'title'       => __( 'Questionnaire', 'mankai-crm' ),
			'object_id'   => $session_id,
			'project_id'  => $session_id,
			'kind'        => 'questionnaire',
			'action_type' => 'complete_questionnaire',
		);
	}
	$gallery_id = mankai_portal_obligation_gallery_id_for_session( $session_id );
	if ( empty( $has_kind['gallery'] ) && $gallery_id && mankai_portal_obligation_gallery_needs_selection( $gallery_id ) ) {
		$synthesized[] = array(
			'title'       => __( 'Select photos', 'mankai-crm' ),
			'object_id'   => $gallery_id,
			'project_id'  => $session_id,
			'kind'        => 'gallery',
			'action_type' => 'select_photos',
		);
	}

	$unified = function_exists( 'mankai_conv_client_tasks_unify' )
		? mankai_conv_client_tasks_unify( $cards, array(), $synthesized )
		: array_merge( $cards, $synthesized );

	$out = array();
	foreach ( $unified as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$norm = mankai_portal_obligation_normalize_list_row( $row, $session_id );
		if ( ! empty( $norm['title'] ) ) {
			$out[] = $norm;
		}
	}
	return $out;
}

/**
 * Merge per-session lists for a client. Fingerprints are session-scoped.
 *
 * @param int $user_id Client user ID.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_obligation_client_list_for_user( $user_id ) {
	$user_id = absint( $user_id );
	if ( $user_id < 1 ) {
		return array();
	}

	$sessions = array();
	if ( function_exists( 'mankai_portal_get_sessions_for_user' ) ) {
		$got      = mankai_portal_get_sessions_for_user( $user_id, 50 );
		$sessions = (array) ( $got['posts'] ?? array() );
	}

	$out  = array();
	$seen = array();
	foreach ( $sessions as $post ) {
		$sid = ( $post instanceof WP_Post ) ? absint( $post->ID ) : absint( $post );
		if ( $sid < 1 ) {
			continue;
		}
		foreach ( mankai_portal_obligation_client_list( $sid ) as $row ) {
			$fp = (string) ( $row['fingerprint'] ?? '' );
			if ( '' !== $fp ) {
				$seen[ $fp ] = true;
			}
			$out[] = $row;
		}
	}

	foreach ( mankai_portal_obligation_open_quotes_for_user( $user_id ) as $row ) {
		$fp = (string) ( $row['fingerprint'] ?? '' );
		if ( '' !== $fp && isset( $seen[ $fp ] ) ) {
			continue;
		}
		if ( '' !== $fp ) {
			$seen[ $fp ] = true;
		}
		$out[] = $row;
	}

	usort(
		$out,
		static function ( $a, $b ) {
			return ( (int) ( $a['priority'] ?? 99 ) ) <=> ( (int) ( $b['priority'] ?? 99 ) );
		}
	);
	return $out;
}

/**
 * Display kind for home copy (pay_retainer / pay_balance / sign / …).
 *
 * @param string               $kind      Obligation kind.
 * @param array<string, mixed> $row       Unify row.
 * @param int                  $session_id Session post ID.
 * @return string
 */
function mankai_portal_obligation_list_display_kind( $kind, $row, $session_id ) {
	$kind = sanitize_key( (string) $kind );
	$row  = is_array( $row ) ? $row : array();
	if ( 'pay' !== $kind ) {
		return $kind;
	}
	$type = sanitize_key( (string) ( $row['action_type'] ?? '' ) );
	if ( in_array( $type, array( 'pay_retainer', 'pay_balance', 'pay_invoice' ), true ) ) {
		return $type;
	}
	return ( 'pay_retainer' === mankai_portal_obligation_action_type_for_kind( 'pay', $session_id, $row ) )
		? 'pay_retainer'
		: 'pay_balance';
}

/**
 * Whether a stored CTA still points at the hub instead of the record.
 *
 * Session-view tabs and `#cp-svp-todos` hashes died when those lists moved
 * onto the slider. A documents URL without an instance 302s back to Overview.
 *
 * @param string $url Candidate URL.
 * @return bool
 */
function mankai_portal_obligation_url_is_stale_record( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url || '#' === $url ) {
		return true;
	}
	if ( false !== strpos( $url, '#cp-svp-todos' ) || false !== strpos( $url, '#cp-portal-action-items' ) ) {
		return true;
	}
	if ( false !== strpos( $url, 'cp_sess_tab=' ) ) {
		return true;
	}

	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) ) {
		return false;
	}
	$path  = strtolower( (string) ( $parts['path'] ?? '' ) );
	$query = array();
	if ( ! empty( $parts['query'] ) ) {
		parse_str( (string) $parts['query'], $query );
	}
	if ( ! empty( $query['questionnaire_id'] ) && false === strpos( $path, 'questionnaire' ) ) {
		return true;
	}
	if ( false !== strpos( $path, '/documents' ) && empty( $query['cp_doc_project'] ) ) {
		return true;
	}

	return false;
}

/**
 * Portal URL for a list row.
 *
 * @param string               $kind       Obligation kind.
 * @param int                  $session_id Session post ID.
 * @param array<string, mixed> $row        Unify / card row.
 * @return string
 */
function mankai_portal_obligation_list_row_url( $kind, $session_id, $row ) {
	$kind       = sanitize_key( (string) $kind );
	$session_id = absint( $session_id );
	$row        = is_array( $row ) ? $row : array();

	foreach ( array( 'cta_url', 'url' ) as $key ) {
		$url = trim( (string) ( $row[ $key ] ?? '' ) );
		if ( '' !== $url && ! mankai_portal_obligation_url_is_stale_record( $url ) ) {
			return $url;
		}
	}
	if ( function_exists( 'mankai_conv_card_cta_url' ) && ! empty( $row['action_type'] ) ) {
		$url = (string) mankai_conv_card_cta_url( $row );
		if ( '' !== $url && ! mankai_portal_obligation_url_is_stale_record( $url ) ) {
			return $url;
		}
	}

	if ( 'custom' === $kind ) {
		$title = strtolower( (string) ( $row['title'] ?? '' ) );
		if ( preg_match( '/questionnaire|intake/', $title ) ) {
			$kind = 'questionnaire';
		} elseif ( preg_match( '/sign|contract|agreement/', $title ) ) {
			$kind = 'sign';
		}
	}

	if ( 'sign' === $kind ) {
		if ( function_exists( 'mankai_portal_home_sign_url' ) ) {
			$url = (string) mankai_portal_home_sign_url( $session_id );
			if ( '' !== $url ) {
				return $url;
			}
		}
		if ( function_exists( 'mankai_portal_doc_get_primary_unsigned_instance' ) && function_exists( 'mankai_portal_doc_get_view_url' ) ) {
			$inst = mankai_portal_doc_get_primary_unsigned_instance( $session_id );
			if ( is_array( $inst ) && ! empty( $inst['instance_id'] ) ) {
				$url = (string) mankai_portal_doc_get_view_url( $session_id, $inst['instance_id'] );
				if ( '' !== $url ) {
					return $url;
				}
			}
		}
		return '';
	}

	if ( 'pay' === $kind && function_exists( 'mankai_portal_entity_pay_url' ) ) {
		$pay_type = ( 'pay_retainer' === sanitize_key( (string) ( $row['action_type'] ?? '' ) ) ) ? 'retainer' : '';
		return (string) mankai_portal_entity_pay_url( $session_id, $pay_type );
	}

	if ( 'questionnaire' === $kind ) {
		if ( function_exists( 'mankai_portal_home_questionnaire_url' ) ) {
			$url = (string) mankai_portal_home_questionnaire_url( $session_id );
			if ( '' !== $url ) {
				return $url;
			}
		}
		if ( function_exists( 'mankai_fb_get_session_questionnaire_fill_url' ) ) {
			return (string) mankai_fb_get_session_questionnaire_fill_url( $session_id );
		}
		return '';
	}

	if ( 'quote' === $kind ) {
		$qid = absint( $row['object_id'] ?? 0 );
		return $qid ? mankai_portal_obligation_quote_url( $qid ) : '';
	}

	if ( 'gallery' === $kind ) {
		$gid = absint( $row['object_id'] ?? 0 );
		return $gid ? mankai_portal_obligation_gallery_url( $gid ) : '';
	}

	$view = function_exists( 'mankai_portal_get_view_session_url' ) ? (string) mankai_portal_get_view_session_url( $session_id ) : '';
	return $view ? $view . '#cp-svp-todos' : '';
}

/**
 * Normalize a unify row for Home / session todos / staff client-requests.
 *
 * @param array<string, mixed> $row        Unify row.
 * @param int                  $session_id Session post ID.
 * @return array<string, mixed>
 */
function mankai_portal_obligation_normalize_list_row( $row, $session_id ) {
	$row        = is_array( $row ) ? $row : array();
	$session_id = absint( $session_id );
	$type       = sanitize_key( (string) ( $row['action_type'] ?? ( $row['kind'] ?? '' ) ) );
	$kind       = mankai_portal_obligation_kind_from_action_type( $type );
	if ( '' === $kind && in_array( $type, mankai_portal_obligation_kinds(), true ) ) {
		$kind = $type;
	}
	if ( '' === $kind && ! empty( $row['pay'] ) ) {
		$kind = 'pay';
	}
	if ( '' === $kind ) {
		$kind = 'custom';
	}

	$display_kind = mankai_portal_obligation_list_display_kind( $kind, $row, $session_id );
	$source       = sanitize_key( (string) ( $row['source'] ?? '' ) );
	$item_id      = sanitize_key( (string) ( $row['item_id'] ?? '' ) );
	$card_id      = absint( $row['id'] ?? ( $row['card_id'] ?? 0 ) );
	$entity       = mankai_portal_obligation_session_title( $session_id );
	$when         = mankai_portal_obligation_session_when( $session_id );
	if ( 'quote' === $kind ) {
		$qid = absint( $row['object_id'] ?? 0 );
		if ( $qid && function_exists( 'get_the_title' ) ) {
			$entity = sanitize_text_field( (string) get_the_title( $qid ) );
		}
		$when = '';
	}
	$sub    = implode( ' · ', array_filter( array( $entity, $when ) ) );
	$amount = sanitize_text_field( (string) ( $row['amount'] ?? '' ) );
	$due    = sanitize_text_field( (string) ( $row['due'] ?? ( $row['due_label'] ?? '' ) ) );

	if ( 'card' === $source && function_exists( 'mankai_conv_card_view_model' ) ) {
		$view = mankai_conv_card_view_model( $row, 'client' );
		if ( '' === $due ) {
			$due = sanitize_text_field( (string) ( $view['due_label'] ?? '' ) );
		}
		if ( '' === (string) ( $row['cta_url'] ?? '' ) && ! empty( $view['cta_url'] ) ) {
			$row['cta_url'] = (string) $view['cta_url'];
		}
	}

	if ( 'pay' === $kind && '' === $amount && function_exists( 'mankai_portal_calc_remaining' ) && function_exists( 'mankai_portal_format_money' ) ) {
		$remaining = (float) mankai_portal_calc_remaining( $session_id );
		$tol       = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
		if ( $remaining > $tol ) {
			$currency = function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : '';
			$raw      = (string) mankai_portal_format_money( $remaining, $currency );
			$amount   = wp_strip_all_tags( $raw );
		}
	}

	$title = '';
	$cta   = __( 'Open', 'mankai-crm' );
	if ( 'sign' === $kind ) {
		$title = __( 'Sign contract', 'mankai-crm' );
		$cta   = __( 'Sign', 'mankai-crm' );
	} elseif ( 'pay_retainer' === $display_kind ) {
		$title = __( 'Pay retainer', 'mankai-crm' );
		$cta   = __( 'Pay', 'mankai-crm' );
	} elseif ( 'pay' === $kind ) {
		$title = '' !== $amount
			? sprintf(
				/* translators: %s: formatted money amount */
				__( 'Pay %s', 'mankai-crm' ),
				$amount
			)
			: __( 'Pay balance', 'mankai-crm' );
		$cta = __( 'Pay', 'mankai-crm' );
	} elseif ( 'questionnaire' === $kind ) {
		$title = __( 'Questionnaire', 'mankai-crm' );
	} elseif ( 'quote' === $kind ) {
		$title = __( 'Review quote', 'mankai-crm' );
		$cta   = __( 'Review', 'mankai-crm' );
	} elseif ( 'gallery' === $kind ) {
		$title = __( 'Select photos', 'mankai-crm' );
		$cta   = __( 'Select', 'mankai-crm' );
	} else {
		$title = sanitize_text_field( (string) ( $row['title'] ?? '' ) );
		if ( '' === $title && 'card' === $source && function_exists( 'mankai_conv_card_view_model' ) ) {
			$view  = mankai_conv_card_view_model( $row, 'client' );
			$title = sanitize_text_field( (string) ( $view['title'] ?? ( $view['heading'] ?? '' ) ) );
		}
	}

	$priorities = array(
		'pay_retainer'  => 15,
		'pay_balance'   => 15,
		'pay_invoice'   => 15,
		'quote'         => 25,
		'sign'          => 35,
		'gallery'       => 40,
		'questionnaire' => 45,
		'custom'        => 50,
	);

	$entity_id = $session_id;
	if ( in_array( $kind, array( 'quote', 'gallery' ), true ) ) {
		$entity_id = absint( $row['object_id'] ?? 0 );
	}

	$fp = '';
	if ( function_exists( 'mankai_conv_client_task_fingerprint' ) ) {
		$fp = mankai_conv_client_task_fingerprint(
			array(
				'action_type' => $type ? $type : $kind,
				'object_id'   => $row['object_id'] ?? $entity_id,
				'project_id'  => $row['project_id'] ?? $session_id,
				'title'       => $row['title'] ?? $title,
				'item_id'     => $item_id,
				'kind'        => $kind,
			)
		);
	}
	if ( '' === $fp ) {
		$fp = mankai_portal_obligation_fingerprint( $kind, $entity_id ? $entity_id : $session_id, array( 'item_id' => $item_id ) );
	}

	return array(
		'fingerprint'  => $fp,
		'kind'         => $kind,
		'display_kind' => $display_kind,
		'title'        => $title,
		'sub'          => $sub,
		'url'          => mankai_portal_obligation_list_row_url( $kind, $session_id, $row ),
		'cta'          => $cta,
		'due'          => $due,
		'source'       => $source,
		'session_id'   => $session_id,
		'entity_id'    => $entity_id ? $entity_id : $session_id,
		'entity'       => $entity,
		'when'         => $when,
		'amount'       => $amount,
		'card_id'      => $card_id,
		'item_id'      => $item_id,
		'priority'     => (int) ( $priorities[ $display_kind ] ?? 50 ),
		'action_type'  => $type,
	);
}
