<?php
/**
 * Today's Tasks: finishing a card. One request asks the question a way of finishing needs
 * (`mankai_minibrain_preview`), one does the work (`mankai_minibrain_act`). Both check the nonce and that the viewer
 * manages the studio before they look at anything; the money kinds also need the finance permission.
 *
 * Nothing here is a second way of doing what the CRM already does: a status change is
 * mankai_portal_session_change_status_guarded() (the overlap guard and the announcement the session page uses), a
 * move is mankai_portal_session_guarded_move(), a reminder is mankai_portal_obligation_remind(), a message is
 * mankai_conv_post_message(), a quote goes out again through mankai_quote_resend_to_client().
 *
 * Whatever tells a client something refuses to run until the request says it was confirmed (`confirmed`=1): the
 * deck only sends that after showing the question from minibrain-previews.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/features/sessions/status-confirm.php';
require_once __DIR__ . '/minibrain-previews.php';

/**
 * What an item key names: the kind of work and the record it is about.
 *
 * @param string $item_id Item key (sess_status_12, comm_reply_3, fin_inv_overdue_9 ...).
 * @return array{kind:string,entity_id:int,type:string,id:string}|null Null for a key the deck does not make.
 */
function mankai_minibrain_parse_item( $item_id ) {
	$item_id = (string) $item_id;
	$map     = array(
		'/^sess_status_(\d+)$/'     => array( 'outcomes', 'session' ),
		'/^comm_reply_(\d+)$/'      => array( 'replies', 'conversation' ),
		'/^lead_new_(\d+)$/'        => array( 'inquiries', 'lead' ),
		'/^sess_prep_(\d+)$/'       => array( 'prep', 'session' ),
		'/^fin_overdue_(\d+)$/'     => array( 'payments', 'session' ),
		'/^fin_inv_overdue_(\d+)$/' => array( 'payments', 'invoice' ),
		'/^quote_changes_(\d+)$/'   => array( 'quotes', 'quote' ),
		'/^quote_wait_(\d+)$/'      => array( 'quote_waiting', 'quote' ),
		'/^gal_deliver_(\d+)$/'     => array( 'gallery', 'gallery' ),
		'/^gal_expiry_(\d+)$/'      => array( 'gallery', 'gallery' ),
		'/^gal_create_(\d+)$/'      => array( 'gallery', 'session' ),
		'/^lead_cold_(\d+)$/'       => array( 'lead_cold', 'lead' ),
	);
	foreach ( $map as $pattern => $found ) {
		if ( preg_match( $pattern, $item_id, $m ) ) {
			return array(
				'kind'      => $found[0],
				'entity_id' => absint( $m[1] ),
				'type'      => $found[1],
				'id'        => $item_id,
			);
		}
	}
	if ( 'pay_auto_offer' === $item_id ) {
		return array(
			'kind'      => 'offers',
			'entity_id' => 0,
			'type'      => 'setting',
			'id'        => $item_id,
		);
	}
	return null;
}

/**
 * Whether the record an item names is really that kind of record.
 *
 * @param array<string,mixed> $ref The item (mankai_minibrain_parse_item()).
 * @return bool
 */
function mankai_minibrain_ref_exists( array $ref ) {
	$types = array(
		'session' => defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : '',
		'invoice' => defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ? MANKAI_PORTAL_INVOICE_CPT : '',
		'lead'    => defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : '',
		'quote'   => defined( 'MANKAI_QUOTE_CPT' ) ? MANKAI_QUOTE_CPT : '',
		'gallery' => defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? MANKAI_PORTAL_GALLERY_CPT : '',
	);
	if ( 'setting' === $ref['type'] ) {
		return true;
	}
	if ( 'conversation' === $ref['type'] ) {
		return function_exists( 'mankai_conv_get' ) && null !== mankai_conv_get( $ref['entity_id'] );
	}
	return isset( $types[ $ref['type'] ] ) && '' !== $types[ $ref['type'] ] && get_post_type( $ref['entity_id'] ) === $types[ $ref['type'] ];
}

/**
 * The ways a card of each kind can be finished by a request: what its options (minibrain-options.php) can ask the
 * server to do. Anything else is refused, so a request cannot run work meant for another kind of card on this one.
 *
 * @param array<string,mixed> $ref The item (mankai_minibrain_parse_item()).
 * @return string[]
 */
function mankai_minibrain_allowed_keys( array $ref ) {
	$map = array(
		'outcomes'      => array( 'shoot_completed', 'no_show', 'cancelled', 'reschedule' ),
		'replies'       => array( 'write', 'no_reply' ),
		'inquiries'     => array( 'write', 'contacted' ),
		'lead_cold'     => array( 'write', 'archive' ),
		'prep'          => array( 'sign', 'questionnaire', 'pay' ),
		'payments'      => array( 'remind', 'stop' ),
		'offers'        => array( 'turn_on' ),
		'quotes'        => array( 'write' ),
		'quote_waiting' => array( 'resend', 'write' ),
		'gallery'       => 0 === strpos( (string) $ref['id'], 'gal_expiry_' ) ? array( 'extend' ) : array(),
	);
	return $map[ $ref['kind'] ] ?? array();
}

/**
 * Whether a way of finishing a card touches money, so it needs the finance permission: the money kinds, and the
 * retainer reminder on a session to prepare.
 *
 * @param array<string,mixed> $ref The item.
 * @param string              $key The way chosen.
 * @return bool
 */
function mankai_minibrain_way_is_money( array $ref, $key ) {
	return in_array( $ref['kind'], array( 'payments', 'offers', 'quotes', 'quote_waiting' ), true ) || ( 'prep' === $ref['kind'] && 'pay' === $key );
}

/**
 * The item a request names, checked: a kind the deck makes, a record that is that kind, a way of finishing that this
 * kind of card has, and a viewer who may do it (the money ways need the finance permission). Sends the error and stops
 * otherwise.
 *
 * @return array{kind:string,entity_id:int,type:string,id:string}
 */
function mankai_minibrain_request_ref() {
	mankai_minibrain_ajax_guard();
	$ref = mankai_minibrain_parse_item( mankai_minibrain_request_item_id() );
	if ( null === $ref || ! mankai_minibrain_ref_exists( $ref ) ) {
		wp_send_json_error( array( 'message' => __( 'That is no longer on your list.', 'mankai-crm' ) ), 404 );
	}
	$key = mankai_minibrain_request_option();
	if ( ! in_array( $key, mankai_minibrain_allowed_keys( $ref ), true ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'That is not something this card can do.', 'mankai-crm' ),
				'code'    => 'unknown',
			),
			400
		);
	}
	if ( mankai_minibrain_way_is_money( $ref, $key ) && ( ! function_exists( 'mankai_portal_user_can_manage_finance' ) || ! mankai_portal_user_can_manage_finance() ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'mankai-crm' ) ), 403 );
	}
	return $ref;
}

/**
 * The way of finishing a card a request names.
 *
 * @return string
 */
function mankai_minibrain_request_option() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the callers checked the nonce.
	return isset( $_POST['option'] ) ? sanitize_key( wp_unslash( $_POST['option'] ) ) : '';
}

/**
 * AJAX: the question a way of finishing a card asks, from the record as it is now.
 *
 * @return void
 */
function mankai_minibrain_ajax_preview() {
	$ref = mankai_minibrain_request_ref();
	$key = mankai_minibrain_request_option();
	$ask = mankai_minibrain_preview_for( $ref, $key );
	if ( is_wp_error( $ask ) ) {
		wp_send_json_error(
			array(
				'message' => $ask->get_error_message(),
				'code'    => (string) $ask->get_error_code(),
			),
			409
		);
	}
	if ( ! $ask ) {
		wp_send_json_error( array( 'message' => __( 'That does not ask anything.', 'mankai-crm' ) ), 400 );
	}
	wp_send_json_success( $ask );
}

/**
 * What a way of finishing a card answers with when it worked.
 *
 * @param string $message What the toast says.
 * @param string $tally   The line of the All clear summary it counts under.
 * @param bool   $undo    Whether the toast offers Undo (an internal change; nothing the client was told).
 * @return array<string,mixed>
 */
function mankai_minibrain_result( $message, $tally, $undo = false ) {
	mankai_dashboard_overview_todo_cache_clear();
	mankai_minibrain_invalidate_cache();
	return array(
		'message' => $message,
		'tally'   => $tally,
		'undo'    => $undo,
		'remove'  => true,
	);
}

/**
 * A failure as the request answers it: the message, its code, and for a time that was taken what the overlap
 * guard says.
 *
 * @param WP_Error $error The failure.
 * @return void
 */
function mankai_minibrain_send_error( WP_Error $error ) {
	$payload = function_exists( 'mankai_portal_session_slot_error_payload' ) ? mankai_portal_session_slot_error_payload( $error ) : array(
		'message' => $error->get_error_message(),
		'code'    => (string) $error->get_error_code(),
	);
	wp_send_json_error( $payload, in_array( $error->get_error_code(), array( 'confirm_required', 'cannot_undo' ), true ) ? 400 : 409 );
}

/**
 * Keep a card off the viewer's list for three days (after a reminder, which does not settle it by itself).
 *
 * @param string $item_id Item key.
 * @return void
 */
function mankai_minibrain_rest_three_days( $item_id ) {
	$uid                 = get_current_user_id();
	$snoozed             = mankai_minibrain_get_snoozed( $uid );
	$snoozed[ $item_id ] = time() + ( 3 * DAY_IN_SECONDS );
	update_user_meta( $uid, MANKAI_MINIBRAIN_SNOOZE_META, $snoozed );
}

/**
 * The session outcomes: Shoot completed, No-show and Cancelled, through the guarded status change.
 *
 * @param array<string,mixed> $ref    The item.
 * @param string              $status The status to move to.
 * @return array<string,mixed>|WP_Error
 */
function mankai_minibrain_do_outcome( array $ref, $status ) {
	$now = mankai_portal_session_status_display_slug( (string) get_post_meta( $ref['entity_id'], 'mankai_session_status', true ) );
	if ( 'booked' !== $now ) {
		return new WP_Error( 'not_booked', __( 'That session is no longer marked Booked. Nothing was changed.', 'mankai-crm' ) );
	}
	$changed = mankai_portal_session_change_status_guarded( $ref['entity_id'], $status );
	if ( is_wp_error( $changed ) ) {
		return $changed;
	}
	/* translators: %s: the session status it was changed to */
	$message = 'cancelled' === $status ? __( 'Session cancelled.', 'mankai-crm' ) : sprintf( __( 'Session marked as %s.', 'mankai-crm' ), $changed['label'] );
	return mankai_minibrain_result( $message, __( 'Sessions updated', 'mankai-crm' ) );
}

/**
 * Move a session to a free time the viewer picked, through the guarded move (it refuses a time that was taken).
 *
 * @param array<string,mixed> $ref The item.
 * @return array<string,mixed>|WP_Error
 */
function mankai_minibrain_do_reschedule( array $ref ) {
	$slot = isset( $_POST['slot'] ) ? sanitize_text_field( wp_unslash( $_POST['slot'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checked the nonce.
	if ( ! preg_match( '/^(\d{4}-\d{2}-\d{2})\|(\d{2}:\d{2})$/', $slot, $m ) ) {
		return new WP_Error( 'no_slot', __( 'Pick a time first.', 'mankai-crm' ) );
	}
	if ( 'booked' !== mankai_portal_session_status_display_slug( (string) get_post_meta( $ref['entity_id'], 'mankai_session_status', true ) ) ) {
		return new WP_Error( 'not_booked', __( 'That session is no longer marked Booked. Nothing was changed.', 'mankai-crm' ) );
	}
	$moved = mankai_portal_session_guarded_move( $ref['entity_id'], $m[1], $m[2], 'tasks' );
	if ( is_wp_error( $moved ) ) {
		return $moved;
	}
	return mankai_minibrain_result( __( 'Session moved.', 'mankai-crm' ), __( 'Sessions updated', 'mankai-crm' ) );
}

/**
 * Note that someone has just dealt with a lead, so it does not count as gone quiet from the day it was created (a
 * lead goes cold by how long ago its post last changed).
 *
 * @param int $lead_id Lead post ID.
 * @return void
 */
function mankai_minibrain_touch_lead( $lead_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- only the last-changed time, with no save hooks to run.
	$wpdb->update(
		$wpdb->posts,
		array(
			'post_modified'     => current_time( 'mysql' ),
			'post_modified_gmt' => current_time( 'mysql', true ),
		),
		array( 'ID' => absint( $lead_id ) )
	);
	clean_post_cache( absint( $lead_id ) );
}

/**
 * Post the viewer's reply in the conversation with the client the card is about, opening one for a contact who has
 * none. It only goes when it reaches them (the conversation has a client who can be written to, or one is made from
 * the contact's address or account); an inquiry moves to Contacted only after that.
 *
 * @param array<string,mixed> $ref The item.
 * @return array<string,mixed>|WP_Error
 */
function mankai_minibrain_do_write( array $ref ) {
	$body = isset( $_POST['body'] ) ? mankai_conv_clean_body_text( wp_unslash( $_POST['body'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the caller checked the nonce; cleaned by the Messages send path's own cleaner.
	if ( '' === $body ) {
		return new WP_Error( 'empty', __( 'Write something first.', 'mankai-crm' ) );
	}
	$ask = mankai_minibrain_preview_compose( $ref );
	if ( is_wp_error( $ask ) ) {
		return $ask;
	}
	$reach = mankai_minibrain_reply_reach( $ref['kind'], $ref['entity_id'] );
	$cid   = $reach['conversation_id'];
	if ( ! $cid && $reach['contact_id'] && function_exists( 'mankai_conv_get_or_create_for_contact' ) ) {
		$cid = absint( mankai_conv_get_or_create_for_contact( $reach['contact_id'], array( 'origin' => 'manual' ) ) );
	}
	if ( ! $cid || ! mankai_conv_user_is_staff() ) {
		return new WP_Error( 'no_target', __( 'There is nobody to write to here. Open the record instead.', 'mankai-crm' ) );
	}
	// The client has to be in the conversation, or the message is only ever seen by the studio.
	if ( ! mankai_conv_card_ensure_client_participant_from_contact( $cid ) ) {
		return new WP_Error( 'unreachable', __( 'This conversation has no client who can be written to, so nothing was sent.', 'mankai-crm' ) );
	}
	$pid = function_exists( 'mankai_conv_staff_ensure_self_participant' ) ? absint( mankai_conv_staff_ensure_self_participant( $cid ) ) : 0;
	$mid = mankai_conv_post_message(
		$cid,
		array(
			'kind'                  => 'message',
			'author_type'           => 'staff',
			'author_user_id'        => get_current_user_id(),
			'author_participant_id' => $pid,
			'author_label'          => sanitize_text_field( (string) wp_get_current_user()->display_name ),
			'body_text'             => $body,
			'client_msg_uuid'       => wp_generate_uuid4(),
			'ctx_auth'              => 'staff',
			'ctx_surface'           => 'staff_workspace',
		)
	);
	if ( ! $mid ) {
		return new WP_Error( 'send_failed', __( 'The message could not be sent. Please try again.', 'mankai-crm' ) );
	}
	if ( 'inquiries' === $ref['kind'] && function_exists( 'mankai_fb_update_lead' ) ) {
		mankai_fb_update_lead( $ref['entity_id'], array( 'lead_status' => 'contacted' ) );
		mankai_minibrain_touch_lead( $ref['entity_id'] );
	} elseif ( 'lead_cold' === $ref['kind'] ) {
		mankai_minibrain_touch_lead( $ref['entity_id'] );
	}
	/* translators: %s: the person's first name */
	return mankai_minibrain_result( sprintf( __( 'Reply sent to %s.', 'mankai-crm' ), $ask['to'] ), __( 'Replies sent', 'mankai-crm' ) );
}

/**
 * Remind a client about a contract, a questionnaire, a retainer or a payment, through the Remind facade, and keep the
 * card off the list for three days (a reminder does not settle what it is about).
 *
 * The studio's email settings are respected: with the email switched off only the card goes (the confirm said so), and
 * a reminder that would reach nobody (a guest who has not confirmed, no chat and no address) is refused before it runs.
 * The confirm was the pause before sending, so the facade's wait between reminders is skipped.
 *
 * @param array<string,mixed> $ref  The item.
 * @param string              $what sign, questionnaire or pay.
 * @return array<string,mixed>|WP_Error
 */
function mankai_minibrain_do_remind( array $ref, $what ) {
	$event   = 'pay' === $what ? mankai_portal_obligation_payment_event_key( $ref['entity_id'] ) : ( 'sign' === $what ? 'document_sign_reminder' : 'questionnaire_reminder' );
	$blocked = mankai_minibrain_reminder_blocker( $what, $ref['entity_id'], $event, 'pay' === $what ? __( 'a Pay card in Messages', 'mankai-crm' ) : __( 'a card in Messages', 'mankai-crm' ) );
	if ( $blocked ) {
		return $blocked;
	}
	$result = mankai_portal_obligation_remind( $what, $ref['entity_id'], array( 'skip_cooldown' => true ) );
	if ( empty( $result['emailed'] ) && empty( $result['chatted'] ) ) {
		return new WP_Error( 'remind_failed', mankai_minibrain_send_reason( (string) ( $result['message'] ?? '' ), __( 'The reminder could not be sent.', 'mankai-crm' ) ) );
	}
	mankai_minibrain_rest_three_days( $ref['id'] );
	$message = ! empty( $result['emailed'] ) ? __( 'Reminder sent.', 'mankai-crm' ) : __( 'Reminder posted in Messages. No email went out.', 'mankai-crm' );
	return mankai_minibrain_result( $message, __( 'Reminders sent', 'mankai-crm' ) );
}

/**
 * The internal changes: nothing is sent to anyone, and each can be taken back.
 *
 * @param array<string,mixed> $ref  The item.
 * @param string              $key  The way chosen.
 * @param bool                $undo Whether this takes the change back.
 * @return array<string,mixed>|WP_Error
 */
function mankai_minibrain_do_internal( array $ref, $key, $undo ) {
	$id = $ref['entity_id'];
	if ( 'no_reply' === $key ) {
		$ok = mankai_conv_set_status( $id, $undo ? 'open' : 'closed', get_current_user_id() );
		return $ok ? mankai_minibrain_result( $undo ? __( 'Conversation reopened.', 'mankai-crm' ) : __( 'Closed. No reply was sent.', 'mankai-crm' ), __( 'Other changes', 'mankai-crm' ), ! $undo ) : new WP_Error( 'failed', __( 'That could not be changed.', 'mankai-crm' ) );
	}
	if ( 'contacted' === $key ) {
		$ok = mankai_fb_update_lead( $id, array( 'lead_status' => $undo ? 'new' : 'contacted' ) );
		mankai_minibrain_touch_lead( $id );
		return true === $ok ? mankai_minibrain_result( $undo ? __( 'Back in New inquiries.', 'mankai-crm' ) : __( 'Moved to Contacted.', 'mankai-crm' ), __( 'Other changes', 'mankai-crm' ), ! $undo ) : new WP_Error( 'failed', __( 'That could not be changed.', 'mankai-crm' ) );
	}
	if ( 'archive' === $key ) {
		if ( $undo ) {
			$was = sanitize_key( (string) get_post_meta( $id, '_mankai_minibrain_prev_status', true ) );
			mankai_fb_update_lead( $id, array( 'lead_status' => '' !== $was ? $was : 'contacted' ) );
		} else {
			update_post_meta( $id, '_mankai_minibrain_prev_status', sanitize_key( (string) get_post_meta( $id, 'mankai_lead_status', true ) ) );
			mankai_fb_update_lead( $id, array( 'lead_status' => 'archived' ) );
		}
		return mankai_minibrain_result( $undo ? __( 'Lead back on your lists.', 'mankai-crm' ) : __( 'Lead archived.', 'mankai-crm' ), __( 'Other changes', 'mankai-crm' ), ! $undo );
	}
	if ( 'stop' === $key ) {
		if ( $undo ) {
			delete_post_meta( $id, '_mankai_pay_reminders_off' );
		} else {
			update_post_meta( $id, '_mankai_pay_reminders_off', 1 );
		}
		return mankai_minibrain_result( $undo ? __( 'Reminders are back on for this one.', 'mankai-crm' ) : __( 'Reminders stopped for this one.', 'mankai-crm' ), __( 'Other changes', 'mankai-crm' ), ! $undo );
	}
	return new WP_Error( 'unknown', __( 'That is not something the deck can do.', 'mankai-crm' ) );
}

/**
 * The work that tells a client something or changes how the studio is set up: sending a quote again, turning the
 * payment reminders on, giving a gallery more time.
 *
 * @param array<string,mixed> $ref The item.
 * @param string              $key The way chosen.
 * @return array<string,mixed>|WP_Error
 */
function mankai_minibrain_do_studio( array $ref, $key ) {
	if ( 'turn_on' === $key ) {
		mankai_portal_pay_reminders_save_enabled( true );
		mankai_portal_pay_reminders_record_choice( true );
		return mankai_minibrain_result( __( 'Automatic payment reminders are on.', 'mankai-crm' ), __( 'Other changes', 'mankai-crm' ) );
	}
	if ( 'resend' === $key ) {
		$blocked = mankai_minibrain_quote_blocker( $ref['entity_id'] );
		if ( $blocked ) {
			return $blocked;
		}
		$sent = mankai_quote_resend_to_client( $ref['entity_id'] );
		return is_wp_error( $sent ) ? $sent : mankai_minibrain_result( __( 'Quote sent again.', 'mankai-crm' ), __( 'Reminders sent', 'mankai-crm' ) );
	}
	if ( 'extend' === $key ) {
		$date = mankai_portal_gallery_expiry_target( $ref['entity_id'], 'extend', 30, '' );
		if ( null === $date ) {
			return new WP_Error( 'failed', __( 'That could not be changed.', 'mankai-crm' ) );
		}
		mankai_portal_gallery_write_expiry( $ref['entity_id'], $date, 'staff' );
		$emailed = mankai_portal_gallery_send_access_extended( $ref['entity_id'] );
		return mankai_minibrain_result(
			$emailed ? __( 'Access extended by 30 days. The client was emailed.', 'mankai-crm' ) : __( 'Access extended by 30 days. No email went out.', 'mankai-crm' ),
			__( 'Other changes', 'mankai-crm' )
		);
	}
	return new WP_Error( 'unknown', __( 'That is not something the deck can do.', 'mankai-crm' ) );
}

/**
 * Do what a way of finishing a card says, for the item.
 *
 * @param array<string,mixed> $ref  The item.
 * @param string              $key  The way chosen.
 * @param bool                $undo Whether the request takes an internal change back.
 * @return array<string,mixed>|WP_Error
 */
function mankai_minibrain_run( array $ref, $key, $undo ) {
	$kind = $ref['kind'];
	if ( 'outcomes' === $kind && in_array( $key, array( 'shoot_completed', 'no_show', 'cancelled' ), true ) ) {
		return mankai_minibrain_do_outcome( $ref, $key );
	}
	if ( 'outcomes' === $kind && 'reschedule' === $key ) {
		return mankai_minibrain_do_reschedule( $ref );
	}
	if ( 'write' === $key ) {
		return mankai_minibrain_do_write( $ref );
	}
	if ( 'prep' === $kind && in_array( $key, array( 'sign', 'questionnaire', 'pay' ), true ) ) {
		return mankai_minibrain_do_remind( $ref, $key );
	}
	if ( 'payments' === $kind && 'remind' === $key ) {
		return mankai_minibrain_do_remind( $ref, 'pay' );
	}
	if ( in_array( $key, array( 'no_reply', 'contacted', 'archive', 'stop' ), true ) ) {
		return mankai_minibrain_do_internal( $ref, $key, $undo );
	}
	if ( in_array( $key, array( 'turn_on', 'resend', 'extend' ), true ) ) {
		return mankai_minibrain_do_studio( $ref, $key );
	}
	return new WP_Error( 'unknown', __( 'That is not something the deck can do.', 'mankai-crm' ) );
}

/**
 * The ways of finishing a card that change only the studio's own records: nothing is sent to anyone, so they need no
 * confirm and each can be taken back.
 *
 * @return string[]
 */
function mankai_minibrain_internal_keys() {
	return array( 'no_reply', 'contacted', 'archive', 'stop' );
}

/**
 * AJAX: finish a card in the way the viewer chose.
 *
 * A way that tells the client something, or sets the studio up, refuses to run without `confirmed`: the deck sends
 * it only after the question from the preview was answered yes. Taking a change back is for the internal ones only
 * and never sends anything: Undo on any other way is refused, with or without `confirmed`.
 *
 * @return void
 */
function mankai_minibrain_ajax_act() {
	$ref      = mankai_minibrain_request_ref();
	$key      = mankai_minibrain_request_option();
	$undo     = isset( $_POST['undo'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['undo'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by the request guard.
	$ok       = isset( $_POST['confirmed'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['confirmed'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by the request guard.
	$internal = in_array( $key, mankai_minibrain_internal_keys(), true );
	if ( $undo && ! $internal ) {
		mankai_minibrain_send_error( new WP_Error( 'cannot_undo', __( 'That cannot be taken back: the client was already told.', 'mankai-crm' ) ) );
	}
	if ( ! $internal && ! $ok ) {
		mankai_minibrain_send_error( new WP_Error( 'confirm_required', __( 'This needs your confirmation first.', 'mankai-crm' ) ) );
	}
	$result = mankai_minibrain_run( $ref, $key, $undo );
	if ( is_wp_error( $result ) ) {
		mankai_minibrain_send_error( $result );
	}
	wp_send_json_success( $result );
}
