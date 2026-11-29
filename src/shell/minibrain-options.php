<?php
/**
 * Today's Tasks: the "Do it now" list of a card. Each kind of work offers a few ways to finish it, and each way has
 * a flow: `confirm` (the server says what the client will be told and the studio agrees), `compose` (a message is
 * written on the card), `times` (a new time is picked), `finish` (an internal change, undone from the toast),
 * `external` (a page opens), `gallery` (the delivery dialog) or `button` (the add-on checklist's own tick).
 *
 * The list only describes the ways; the words of a confirm and the work itself are made when one is chosen
 * (minibrain-previews.php, minibrain-actions.php), from the record as it is then.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One way to finish a card.
 *
 * @param string              $key   Key the server dispatches on.
 * @param string              $icon  Icon name the deck knows.
 * @param string              $tone  Colour of the icon circle.
 * @param string              $label Short name.
 * @param string              $desc  One line under it.
 * @param string              $flow  confirm, compose, times, finish, external, gallery or button.
 * @param array<string,mixed> $more  Anything else the flow needs (url, danger, undoable, button, gallery).
 * @return array<string,mixed>
 */
function mankai_minibrain_option( $key, $icon, $tone, $label, $desc, $flow, array $more = array() ) {
	return array_merge(
		array(
			'key'      => (string) $key,
			'icon'     => (string) $icon,
			'tone'     => (string) $tone,
			'label'    => (string) $label,
			'desc'     => (string) $desc,
			'flow'     => (string) $flow,
			'danger'   => false,
			'undoable' => 'finish' === $flow,
		),
		$more
	);
}

/**
 * A staff address for the surface it is shown on: the phone gets the phone version of an app page.
 *
 * @param string $url     Address ('' for none).
 * @param string $surface desk or phone.
 * @return string
 */
function mankai_minibrain_surface_url( $url, $surface ) {
	$url = (string) $url;
	return 'phone' === $surface && '' !== $url ? (string) add_query_arg( 'cp_surface', 'mobile', $url ) : $url;
}

/**
 * Where a conversation opens, on the surface it is shown on.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $surface         desk or phone.
 * @return string
 */
function mankai_minibrain_thread_url( $conversation_id, $surface ) {
	if ( 'phone' === $surface && function_exists( 'mankai_mobile_communications_thread_url' ) ) {
		return (string) mankai_mobile_communications_thread_url( $conversation_id );
	}
	return function_exists( 'mankai_conv_staff_thread_url' ) ? (string) mankai_conv_staff_thread_url( $conversation_id ) : '';
}

/**
 * Who a message from a card would go to: an existing conversation, or the contact a conversation would be opened for.
 *
 * @param string $kind      Source key.
 * @param int    $entity_id The record's post or conversation ID.
 * @return array{conversation_id:int,contact_id:int}
 */
function mankai_minibrain_message_target( $kind, $entity_id ) {
	$entity_id = absint( $entity_id );
	$target    = array(
		'conversation_id' => 0,
		'contact_id'      => 0,
	);
	if ( 'replies' === $kind ) {
		$target['conversation_id'] = $entity_id;
		return $target;
	}
	if ( ! function_exists( 'mankai_contact_for_wp_user' ) || ! function_exists( 'mankai_contact_for_lead' ) ) {
		return $target;
	}
	$is_lead = in_array( $kind, array( 'inquiries', 'lead_cold' ), true );
	$user_id = absint( get_post_meta( $entity_id, 'mankai_client_user_id', true ) );
	if ( $user_id < 1 && ! $is_lead ) {
		$user_id = absint( get_post_meta( $entity_id, 'mankai_quote_client_user_id', true ) );
	}
	$lead_id = $is_lead ? $entity_id : absint( get_post_meta( $entity_id, 'mankai_lead_id', true ) );
	$contact = $user_id ? (int) mankai_contact_for_wp_user( $user_id ) : 0;

	$target['contact_id'] = $contact ? $contact : ( $lead_id ? (int) mankai_contact_for_lead( $lead_id ) : 0 );
	return $target;
}

/**
 * The ways to answer a message from a card: write here (when there is someone to write to).
 *
 * @param string $kind      Source key.
 * @param int    $entity_id The record's ID.
 * @param string $label     What the option is called.
 * @param string $desc      The line under it.
 * @return array<int,array<string,mixed>>
 */
function mankai_minibrain_option_write( $kind, $entity_id, $label, $desc ) {
	$target = mankai_minibrain_message_target( $kind, $entity_id );
	if ( ! $target['conversation_id'] && ! $target['contact_id'] ) {
		return array();
	}
	return array( mankai_minibrain_option( 'write', 'edit', 'green', $label, $desc, 'compose' ) );
}

/**
 * The ways to finish "Did it happen?".
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_minibrain_options_outcomes() {
	return array(
		mankai_minibrain_option( 'shoot_completed', 'check', 'green', __( 'Shoot completed', 'mankai-crm' ), __( 'It took place. Gallery work starts next.', 'mankai-crm' ), 'confirm' ),
		mankai_minibrain_option( 'no_show', 'userx', 'red', __( 'No-show', 'mankai-crm' ), __( 'The client did not come.', 'mankai-crm' ), 'confirm', array( 'danger' => true ) ),
		mankai_minibrain_option( 'reschedule', 'calendar', 'blue', __( 'Reschedule', 'mankai-crm' ), __( 'Pick a new time. Only free times are offered.', 'mankai-crm' ), 'times' ),
		mankai_minibrain_option( 'cancelled', 'ban', 'slate', __( 'Cancelled', 'mankai-crm' ), __( 'It will not happen.', 'mankai-crm' ), 'confirm', array( 'danger' => true ) ),
	);
}

/**
 * The ways to finish a reply.
 *
 * @param array<string,mixed> $row     The card's row.
 * @param string              $surface desk or phone.
 * @return array<int,array<string,mixed>>
 */
function mankai_minibrain_options_replies( array $row, $surface ) {
	return array(
		mankai_minibrain_option( 'chat', 'msg', 'blue', __( 'Message in the chat', 'mankai-crm' ), __( 'Open the full thread in Messages', 'mankai-crm' ), 'external', array( 'url' => mankai_minibrain_thread_url( (int) $row['entity_id'], $surface ) ) ),
		mankai_minibrain_option( 'write', 'edit', 'green', __( 'Quick reply here', 'mankai-crm' ), __( 'Write it on this card, then straight to the next one', 'mankai-crm' ), 'compose' ),
		mankai_minibrain_option( 'no_reply', 'check', 'slate', __( 'No reply needed', 'mankai-crm' ), __( 'Closes the conversation. Nothing is sent.', 'mankai-crm' ), 'finish' ),
	);
}

/**
 * The ways to finish a new inquiry.
 *
 * @param array<string,mixed> $row     The card's row.
 * @param string              $surface desk or phone.
 * @return array<int,array<string,mixed>>
 */
function mankai_minibrain_options_inquiries( array $row, $surface ) {
	$first = mankai_minibrain_first_name( (string) ( $row['who'] ?? '' ) );
	$out   = mankai_minibrain_option_write( 'inquiries', (int) $row['entity_id'], __( 'Quick reply here', 'mankai-crm' ), sprintf( /* translators: %s: first name */ __( 'Write to %s without leaving the deck', 'mankai-crm' ), $first ) );
	$out[] = mankai_minibrain_option( 'contacted', 'check', 'indigo', __( 'Mark contacted', 'mankai-crm' ), sprintf( /* translators: %s: first name */ __( 'Moves %s out of New inquiries. Nothing is sent.', 'mankai-crm' ), $first ), 'finish' );
	if ( 'phone' !== $surface && function_exists( 'mankai_admin_portal_url' ) ) {
		$out[] = mankai_minibrain_option( 'quote', 'file', 'blue', __( 'Send a quote', 'mankai-crm' ), __( 'Start a quote for them', 'mankai-crm' ), 'external', array( 'url' => mankai_admin_portal_url( 'quotes', array( 'cp_quote_pick' => 1 ) ) ) );
	}
	return $out;
}

/**
 * The ways to finish a session that lacks something: one reminder per missing thing.
 *
 * @param array<string,mixed> $row     The card's row.
 * @param string              $surface desk or phone.
 * @return array<int,array<string,mixed>>
 */
function mankai_minibrain_options_prep( array $row, $surface ) {
	$first = mankai_minibrain_first_name( (string) ( $row['who'] ?? '' ) );
	$out   = array();
	foreach ( mankai_minibrain_prep_missing( (int) $row['entity_id'] ) as $missing ) {
		if ( 'sign' === $missing['key'] ) {
			$out[] = mankai_minibrain_option( 'sign', 'mail', 'amber', __( 'Remind about the contract', 'mankai-crm' ), __( 'An email and a card in Messages', 'mankai-crm' ), 'confirm' );
		} elseif ( 'questionnaire' === $missing['key'] ) {
			$out[] = mankai_minibrain_option( 'questionnaire', 'clip', 'teal', __( 'Send the questionnaire again', 'mankai-crm' ), __( 'An email and a card in Messages', 'mankai-crm' ), 'confirm' );
		} elseif ( 'pay' === $missing['key'] ) {
			$out[] = mankai_minibrain_option( 'pay', 'dollar', 'green', __( 'Remind about the retainer', 'mankai-crm' ), __( 'An email and a Pay card in Messages', 'mankai-crm' ), 'confirm' );
		}
	}
	$out[] = mankai_minibrain_option( 'open', 'ext', 'blue', __( 'Open the session', 'mankai-crm' ), sprintf( /* translators: %s: first name */ __( 'See everything for %s’s session', 'mankai-crm' ), $first ), 'external', array( 'url' => mankai_minibrain_surface_url( mankai_dashboard_overview_todo_session_url( (int) $row['entity_id'] ), $surface ) ) );
	return $out;
}

/**
 * The ways to finish a payment past due, or the card for all the old balances.
 *
 * @param array<string,mixed> $row     The card's row.
 * @param string              $surface desk or phone.
 * @return array<int,array<string,mixed>>
 */
function mankai_minibrain_options_payments( array $row, $surface ) {
	if ( 'digest' === ( $row['entity_type'] ?? '' ) ) {
		if ( 'phone' === $surface ) {
			// The phone has no invoice pages: the sessions are where a balance can be chased from the phone.
			return array( mankai_minibrain_option( 'list', 'ext', 'blue', __( 'Open Sessions', 'mankai-crm' ), __( 'Find the sessions that still owe', 'mankai-crm' ), 'external', array( 'url' => mankai_minibrain_surface_url( function_exists( 'mankai_admin_portal_url' ) ? (string) mankai_admin_portal_url( 'sessions' ) : '', 'phone' ) ) ) );
		}
		return array( mankai_minibrain_option( 'list', 'ext', 'blue', __( 'Open the overdue list', 'mankai-crm' ), __( 'Chase them one by one', 'mankai-crm' ), 'external', array( 'url' => (string) ( $row['url'] ?? '' ) ) ) );
	}
	$is_session = 'session' === ( $row['entity_type'] ?? '' );
	$out        = array( mankai_minibrain_option( 'remind', 'mail', 'green', __( 'Send a reminder', 'mankai-crm' ), __( 'An email and a Pay card in Messages', 'mankai-crm' ), 'confirm' ) );
	if ( $is_session ) {
		$out[] = mankai_minibrain_option( 'record', 'dollar', 'blue', __( 'Record a payment', 'mankai-crm' ), __( 'Opens the payment form. Never one tap.', 'mankai-crm' ), 'external', array( 'url' => mankai_minibrain_surface_url( function_exists( 'mankai_portal_session_payment_panel_url' ) ? (string) mankai_portal_session_payment_panel_url( (int) $row['entity_id'] ) : (string) ( $row['url'] ?? '' ), $surface ) ) );
	} elseif ( 'phone' !== $surface ) {
		$out[] = mankai_minibrain_option( 'record', 'dollar', 'blue', __( 'Record a payment', 'mankai-crm' ), __( 'Opens the invoice, where the payment form is', 'mankai-crm' ), 'external', array( 'url' => (string) ( $row['url'] ?? '' ) ) );
	}
	if ( 'cap' === ( $row['reason'] ?? '' ) ) {
		$out[] = mankai_minibrain_option( 'stop', 'ban', 'slate', $is_session ? __( 'Stop reminders for this session', 'mankai-crm' ) : __( 'Stop reminders for this invoice', 'mankai-crm' ), __( 'You will chase this one yourself', 'mankai-crm' ), 'finish' );
	}
	return $out;
}

/**
 * The ways to finish the offer to automate the payment reminders.
 *
 * @param string $surface desk or phone.
 * @return array<int,array<string,mixed>>
 */
function mankai_minibrain_options_offers( $surface ) {
	$out = array( mankai_minibrain_option( 'turn_on', 'power', 'green', __( 'Turn on automatic reminders', 'mankai-crm' ), __( 'Mankai sends them for you', 'mankai-crm' ), 'confirm' ) );
	if ( 'phone' !== $surface && function_exists( 'mankai_admin_portal_url' ) ) {
		$out[] = mankai_minibrain_option( 'schedule', 'ext', 'blue', __( 'See the schedule first', 'mankai-crm' ), __( 'Settings, Billing and Tax, Payment plans', 'mankai-crm' ), 'external', array( 'url' => mankai_admin_portal_url( 'settings' ) ) );
	}
	return $out;
}

/**
 * The ways to finish a gallery card.
 *
 * @param array<string,mixed> $row The card's row.
 * @return array<int,array<string,mixed>>
 */
function mankai_minibrain_options_gallery( array $row ) {
	$id   = (string) ( $row['id'] ?? '' );
	$open = mankai_minibrain_option( 'open', 'ext', 'blue', __( 'Open the gallery', 'mankai-crm' ), __( 'Check the photos first', 'mankai-crm' ), 'external', array( 'url' => (string) ( $row['url'] ?? '' ) ) );
	if ( 0 === strpos( $id, 'gal_deliver_' ) ) {
		return array(
			mankai_minibrain_option(
				'deliver',
				'image',
				'pink',
				__( 'Deliver now', 'mankai-crm' ),
				__( 'Sends the gallery to the client', 'mankai-crm' ),
				'gallery',
				array(
					'gallery' => array(
						'id'    => (int) $row['entity_id'],
						'nonce' => wp_create_nonce( 'mankai_portal_gallery_nonce' ),
					),
				)
			),
			$open,
		);
	}
	if ( 0 === strpos( $id, 'gal_expiry_' ) ) {
		return array( mankai_minibrain_option( 'extend', 'calendar', 'green', __( 'Give them 30 more days', 'mankai-crm' ), __( 'Moves the closing date and tells the client', 'mankai-crm' ), 'confirm' ), $open );
	}
	return array( mankai_minibrain_option( 'open', 'ext', 'blue', __( 'Open Galleries', 'mankai-crm' ), __( 'Create the gallery there', 'mankai-crm' ), 'external', array( 'url' => (string) ( $row['url'] ?? '' ) ) ) );
}

/**
 * The ways to finish a quote card (changes asked, or waiting).
 *
 * @param string              $kind Source key (quotes or quote_waiting).
 * @param array<string,mixed> $row  The card's row.
 * @return array<int,array<string,mixed>>
 */
function mankai_minibrain_options_quotes( $kind, array $row ) {
	$first = mankai_minibrain_first_name( (string) ( $row['who'] ?? '' ) );
	$open  = mankai_minibrain_option( 'open', 'ext', 'blue', __( 'Open the quote', 'mankai-crm' ), 'quotes' === $kind ? __( 'Edit it and send the new version', 'mankai-crm' ) : __( 'See what the client sees', 'mankai-crm' ), 'external', array( 'url' => (string) ( $row['url'] ?? '' ) ) );
	$write = mankai_minibrain_option_write( $kind, (int) $row['entity_id'], 'quotes' === $kind ? sprintf( /* translators: %s: first name */ __( 'Reply to %s', 'mankai-crm' ), $first ) : sprintf( /* translators: %s: first name */ __( 'Message %s', 'mankai-crm' ), $first ), 'quotes' === $kind ? __( 'Answer first, edit after', 'mankai-crm' ) : __( 'A personal nudge instead', 'mankai-crm' ) );
	if ( 'quotes' === $kind ) {
		return array_merge( array( $open ), $write );
	}
	return array_merge( array( mankai_minibrain_option( 'resend', 'mail', 'teal', __( 'Send the quote again', 'mankai-crm' ), __( 'The same quote, a fresh email', 'mankai-crm' ), 'confirm' ) ), $write, array( $open ) );
}

/**
 * The ways to finish a lead going cold.
 *
 * @param array<string,mixed> $row The card's row.
 * @return array<int,array<string,mixed>>
 */
function mankai_minibrain_options_lead_cold( array $row ) {
	$first = mankai_minibrain_first_name( (string) ( $row['who'] ?? '' ) );
	$out   = mankai_minibrain_option_write( 'lead_cold', (int) $row['entity_id'], sprintf( /* translators: %s: first name */ __( 'Message %s', 'mankai-crm' ), $first ), __( 'Write a few words from this card', 'mankai-crm' ) );
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		$out[] = mankai_minibrain_option( 'quote', 'file', 'blue', __( 'Send a quote', 'mankai-crm' ), __( 'Start a quote for them', 'mankai-crm' ), 'external', array( 'url' => mankai_admin_portal_url( 'quotes', array( 'cp_quote_pick' => 1 ) ) ) );
	}
	$out[] = mankai_minibrain_option( 'archive', 'ban', 'slate', __( 'Archive lead', 'mankai-crm' ), __( 'Takes them off your lists. Nothing is sent.', 'mankai-crm' ), 'finish' );
	return $out;
}

/**
 * The ways to finish a session's checklist step: the checklist's own tick, and the session.
 *
 * @param array<string,mixed> $row     The card's row.
 * @param string              $surface desk or phone.
 * @return array<int,array<string,mixed>>
 */
function mankai_minibrain_options_tasks( array $row, $surface ) {
	$out    = array();
	$button = mankai_minibrain_todo_button( 'tasks', $row );
	if ( $button ) {
		$out[] = mankai_minibrain_option( 'tick', 'check', 'green', __( 'Mark done', 'mankai-crm' ), __( 'Ticks it off the session’s list. Nothing is sent to the client.', 'mankai-crm' ), 'button', array( 'button' => $button ) );
	}
	$out[] = mankai_minibrain_option( 'open', 'ext', 'blue', __( 'Open the session', 'mankai-crm' ), __( 'See the whole to do list', 'mankai-crm' ), 'external', array( 'url' => mankai_minibrain_surface_url( (string) ( $row['url'] ?? '' ), $surface ) ) );
	return $out;
}

/**
 * The "Do it now" list of a card.
 *
 * @param string              $kind    Source key.
 * @param array<string,mixed> $row     The card's row.
 * @param string              $surface desk or phone.
 * @return array<int,array<string,mixed>>
 */
function mankai_minibrain_item_options( $kind, array $row, $surface = 'desk' ) {
	switch ( $kind ) {
		case 'outcomes':
			return mankai_minibrain_options_outcomes();
		case 'replies':
			return mankai_minibrain_options_replies( $row, $surface );
		case 'inquiries':
			return mankai_minibrain_options_inquiries( $row, $surface );
		case 'prep':
			return mankai_minibrain_options_prep( $row, $surface );
		case 'payments':
			return mankai_minibrain_options_payments( $row, $surface );
		case 'offers':
			return mankai_minibrain_options_offers( $surface );
		case 'gallery':
			return mankai_minibrain_options_gallery( $row );
		case 'quotes':
		case 'quote_waiting':
			return mankai_minibrain_options_quotes( $kind, $row );
		case 'lead_cold':
			return mankai_minibrain_options_lead_cold( $row );
		case 'tasks':
			return mankai_minibrain_options_tasks( $row, $surface );
	}
	return array( mankai_minibrain_option( 'open', 'ext', 'blue', __( 'Open', 'mankai-crm' ), '', 'external', array( 'url' => mankai_minibrain_surface_url( (string) ( $row['url'] ?? '' ), $surface ) ) ) );
}
