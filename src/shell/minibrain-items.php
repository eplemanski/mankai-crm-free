<?php
/**
 * Today's Tasks: what a card says about its task, beyond the title: the line under it, the client's message or the
 * facts, why it is the studio's to do, and the button that opens it. One function per kind of work; each takes the
 * row the Overview card's source made (src/features/dashboard/overview-todo*.php) and answers plain text.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The parts of a card that are the same for every kind, so a kind only names what it has.
 *
 * @return array<string,mixed>
 */
function mankai_minibrain_item_blank() {
	return array(
		'verb'       => __( 'Do it now', 'mankai-crm' ),
		'detail'     => '',
		'meta'       => '',
		'quote'      => null,
		'big'        => '',
		'facts'      => array(),
		'list'       => array(),
		'why'        => '',
		'flow_title' => '',
		'flow_sub'   => '',
		'removable'  => false,
	);
}

/**
 * The first name in a full name.
 *
 * @param string $name A person's name.
 * @return string
 */
function mankai_minibrain_first_name( $name ) {
	$name = trim( (string) $name );
	return '' === $name ? '' : (string) strtok( $name, ' ' );
}

/**
 * Whether one of the client emails is switched on.
 *
 * @param string $event_key Email event key.
 * @return bool
 */
function mankai_minibrain_email_is_on( $event_key ) {
	if ( ! function_exists( 'mankai_portal_email_events_get_event_config' ) ) {
		return false;
	}
	$config = mankai_portal_email_events_get_event_config( $event_key );
	return ! empty( $config['enabled'] );
}

/**
 * The words of a card whose task is to report how a session went.
 *
 * @param array<string,mixed> $row The card's row.
 * @return array<string,mixed>
 */
function mankai_minibrain_item_outcomes( array $row ) {
	$id    = (int) $row['entity_id'];
	$span  = mankai_dashboard_overview_todo_session_span( $id );
	$title = (string) get_the_title( $id );
	$when  = $span['start'] > 0 ? mankai_dashboard_overview_todo_when_text( $span['start'], $span['timed'] ) : '';
	$who   = (string) ( $row['who'] ?? '' );
	return array(
		'verb'       => __( 'Answer this', 'mankai-crm' ),
		/* translators: 1: the session's title, 2: when it was, e.g. "Sun, Nov 1 at 10:00 am" */
		'detail'     => sprintf( __( '%1$s was %2$s and is still marked Booked.', 'mankai-crm' ), '' !== $title ? $title : __( 'The session', 'mankai-crm' ), $when ),
		'facts'      => array_values(
			array_filter(
				array(
					'' !== $title ? array( __( 'Session', 'mankai-crm' ), $title ) : null,
					'' !== $when ? array( __( 'When', 'mankai-crm' ), $when ) : null,
					array( __( 'Status', 'mankai-crm' ), mankai_get_session_status_label( 'booked' ) ),
				)
			)
		),
		/* translators: %s: the client's first name */
		'why'        => sprintf( __( 'Only you know. Moving it on can tell %s and starts your gallery work.', 'mankai-crm' ), $who ),
		'flow_title' => __( 'So, what happened?', 'mankai-crm' ),
		'flow_sub'   => implode( ' · ', array_filter( array( $title, $when, __( 'still marked Booked', 'mankai-crm' ) ) ) ),
	);
}

/**
 * The words of a card whose task is to answer a client who wrote last.
 *
 * @param array<string,mixed> $row The card's row.
 * @return array<string,mixed>
 */
function mankai_minibrain_item_replies( array $row ) {
	$who  = (string) ( $row['who'] ?? '' );
	$pill = isset( $row['pill'] ) && is_array( $row['pill'] ) ? (string) ( $row['pill'][1] ?? '' ) : '';
	return array(
		'verb'       => __( 'Reply', 'mankai-crm' ),
		'quote'      => '' !== (string) ( $row['sub'] ?? '' ) ? array(
			'text' => (string) $row['sub'],
			'who'  => implode( ' · ', array_filter( array( $who, $pill ) ) ),
		) : null,
		/* translators: %s: the client's first name */
		'why'        => sprintf( __( '%s wrote last. Nothing sends this one for you.', 'mankai-crm' ), mankai_minibrain_first_name( $who ) ),
		'flow_title' => $who,
		'flow_sub'   => __( 'How do you want to answer?', 'mankai-crm' ),
	);
}

/**
 * The inquiry's own words, from the answers the form kept: the longest answer, which is the message.
 *
 * @param int $lead_id Lead post ID.
 * @return string
 */
function mankai_minibrain_lead_message( $lead_id ) {
	$answers = get_post_meta( absint( $lead_id ), 'mankai_form_answers', true );
	$best    = '';
	foreach ( is_array( $answers ) ? $answers : array() as $value ) {
		$text = is_scalar( $value ) ? trim( wp_strip_all_tags( (string) $value ) ) : '';
		if ( strlen( $text ) > strlen( $best ) ) {
			$best = $text;
		}
	}
	return strlen( $best ) >= 12 ? mb_substr( $best, 0, 400 ) : '';
}

/**
 * The words of a card whose task is to reach out to a new inquiry.
 *
 * @param array<string,mixed> $row The card's row.
 * @return array<string,mixed>
 */
function mankai_minibrain_item_inquiries( array $row ) {
	$who     = (string) ( $row['who'] ?? '' );
	$first   = mankai_minibrain_first_name( $who );
	$message = mankai_minibrain_lead_message( (int) $row['entity_id'] );
	$pill    = isset( $row['pill'] ) && is_array( $row['pill'] ) ? (string) ( $row['pill'][1] ?? '' ) : '';
	return array(
		'verb'       => __( 'Reply', 'mankai-crm' ),
		'detail'     => (string) ( $row['sub'] ?? '' ),
		'quote'      => '' !== $message ? array(
			'text' => $message,
			'who'  => implode( ' · ', array_filter( array( $who, $pill ) ) ),
		) : null,
		'why'        => mankai_minibrain_email_is_on( 'lead_auto_reply' )
			/* translators: %s: the person's first name */
			? sprintf( __( '%s already got the automatic confirmation of the inquiry. A personal reply is still yours.', 'mankai-crm' ), $first )
			/* translators: %s: the person's first name */
			: sprintf( __( '%s has not heard from you yet.', 'mankai-crm' ), $first ),
		'removable'  => true,
		'flow_title' => sprintf( /* translators: %s: the person's first name */ __( 'Reach out to %s', 'mankai-crm' ), $first ),
		'flow_sub'   => (string) ( $row['sub'] ?? '' ),
	);
}

/**
 * The words of a card whose task is a step of a session's checklist.
 *
 * @param array<string,mixed> $row The card's row.
 * @return array<string,mixed>
 */
function mankai_minibrain_item_tasks( array $row ) {
	$session = trim( (string) ( $row['sub'] ?? '' ) );
	return array(
		'verb'       => __( 'Mark it done', 'mankai-crm' ),
		'detail'     => '' !== $session
			/* translators: %s: the session the checklist belongs to, e.g. "Family session – Emma Carlson" */
			? sprintf( __( 'It is a step on your checklist for %s. Once you have done it, mark it done here.', 'mankai-crm' ), $session )
			: __( 'It is a step on one of your session checklists. Once you have done it, mark it done here.', 'mankai-crm' ),
		'why'        => __( 'Only you see this checklist. Nothing is sent to the client.', 'mankai-crm' ),
		'flow_title' => __( 'Mark this step done?', 'mankai-crm' ),
		'flow_sub'   => (string) ( $row['title'] ?? '' ),
	);
}

/**
 * What the kept read of upcoming sessions says one session still lacks.
 *
 * @param int $session_id Session post ID.
 * @return array<int,array{key:string,text:string}>
 */
function mankai_minibrain_prep_missing( $session_id ) {
	foreach ( mankai_dashboard_overview_todo_sessions_kept()['prep'] as $rec ) {
		if ( (int) $rec['id'] === (int) $session_id ) {
			return (array) $rec['missing'];
		}
	}
	return array();
}

/**
 * The words of a card for a session that is close and still lacks something.
 *
 * @param array<string,mixed> $row The card's row.
 * @return array<string,mixed>
 */
function mankai_minibrain_item_prep( array $row ) {
	$id      = (int) $row['entity_id'];
	$span    = mankai_dashboard_overview_todo_session_span( $id );
	$missing = mankai_minibrain_prep_missing( $id );
	return array(
		'verb'       => __( 'Send reminder', 'mankai-crm' ),
		/* translators: 1: the session's title, 2: when it is, e.g. "Mon, Nov 9 at 9:30 am" */
		'detail'     => sprintf( __( '%1$s is on %2$s. Still missing:', 'mankai-crm' ), (string) get_the_title( $id ), mankai_dashboard_overview_todo_when_text( $span['start'], $span['timed'] ) ),
		'list'       => array_column( $missing, 'text' ),
		'why'        => __( 'The automatic reminders go first. This is what they have not settled.', 'mankai-crm' ),
		'flow_title' => (string) ( $row['title'] ?? '' ),
		'flow_sub'   => __( 'What do you want to do?', 'mankai-crm' ),
	);
}

/**
 * Why a past due payment is the studio's, in a sentence.
 *
 * @param string $reason off, skipped or cap (mankai_dashboard_overview_todo_payment_reason()).
 * @return string
 */
function mankai_minibrain_payment_why( $reason ) {
	if ( 'skipped' === $reason ) {
		return __( 'Automatic reminders skip this one (they are stopped for it, or it has no client to email), so it is yours.', 'mankai-crm' );
	}
	if ( 'cap' === $reason ) {
		return __( 'The automatic reminders already sent all they will for this due date, so the next one is yours.', 'mankai-crm' );
	}
	return __( 'Automatic reminders are off, so this one is yours.', 'mankai-crm' );
}

/**
 * The words of a card for a payment past due, or for all the balances too old to chase.
 *
 * @param array<string,mixed> $row The card's row.
 * @return array<string,mixed>
 */
function mankai_minibrain_item_payments( array $row ) {
	if ( 'digest' === ( $row['entity_type'] ?? '' ) ) {
		$list = array();
		foreach ( (array) ( $row['list'] ?? array() ) as $old ) {
			$list[] = $old['who'] . ': ' . $old['amount'] . ', ' . $old['late'];
		}
		return array(
			'verb'       => __( 'Review them', 'mankai-crm' ),
			'big'        => (string) ( $row['sub'] ?? '' ),
			'list'       => $list,
			'why'        => __( 'Too old for the automatic reminders. Open the list to chase them or let them go.', 'mankai-crm' ),
			'flow_title' => (string) ( $row['title'] ?? '' ),
			'flow_sub'   => __( 'What do you want to do?', 'mankai-crm' ),
		);
	}
	$who = (string) ( $row['who'] ?? '' );
	return array(
		'verb'       => __( 'Follow up', 'mankai-crm' ),
		'detail'     => (string) ( $row['sub'] ?? '' ) === (string) ( $row['amount'] ?? '' ) ? '' : preg_replace( '/^[^·]*· /u', '', (string) ( $row['sub'] ?? '' ) ),
		'big'        => (string) ( $row['amount'] ?? '' ),
		'why'        => mankai_minibrain_payment_why( (string) ( $row['reason'] ?? '' ) ),
		'flow_title' => '' !== $who ? sprintf( /* translators: %s: the client's name */ __( '%s’s payment', 'mankai-crm' ), $who ) : (string) ( $row['title'] ?? '' ),
		'flow_sub'   => implode( ' · ', array_filter( array( (string) ( $row['amount'] ?? '' ), (string) ( $row['pill'][1] ?? '' ) ) ) ),
	);
}

/**
 * The words of the one-time offer to turn the payment reminders on.
 *
 * @param array<string,mixed> $row The card's row.
 * @return array<string,mixed>
 */
function mankai_minibrain_item_offers( array $row ) {
	$cfg  = function_exists( 'mankai_portal_pay_reminders_settings' ) ? mankai_portal_pay_reminders_settings() : array();
	$late = array_map( 'intval', (array) ( $cfg['late_days'] ?? array( 3, 7, 14 ) ) );
	$days = (int) ( $cfg['days_before'] ?? 3 );
	return array(
		'verb'       => __( 'Turn on', 'mankai-crm' ),
		'detail'     => (string) ( $row['sub'] ?? '' ),
		'facts'      => array(
			array( __( 'Before the due date', 'mankai-crm' ), $days > 0 ? sprintf( /* translators: %d: days */ _n( '%d day', '%d days', $days, 'mankai-crm' ), $days ) : __( 'None', 'mankai-crm' ) ),
			array( __( 'On the due date', 'mankai-crm' ), __( 'Yes', 'mankai-crm' ) ),
			array( __( 'After', 'mankai-crm' ), $late ? implode( ', ', $late ) . ' ' . __( 'days', 'mankai-crm' ) : __( 'None', 'mankai-crm' ) ),
		),
		'why'        => __( 'Never more than 30 days late. You can change it in Settings.', 'mankai-crm' ),
		'removable'  => true,
		'flow_title' => __( 'Automatic payment reminders', 'mankai-crm' ),
		'flow_sub'   => __( 'Off right now, so every reminder is yours to send', 'mankai-crm' ),
	);
}

/**
 * The words of a card for a quote the client asked changes to.
 *
 * @param array<string,mixed> $row The card's row.
 * @return array<string,mixed>
 */
function mankai_minibrain_item_quotes( array $row ) {
	return array(
		'verb'       => __( 'Answer', 'mankai-crm' ),
		'detail'     => (string) ( $row['sub'] ?? '' ),
		'why'        => __( 'Needs your edit. Nothing sends this one for you.', 'mankai-crm' ),
		'flow_title' => (string) ( $row['title'] ?? '' ),
		'flow_sub'   => (string) ( $row['sub'] ?? '' ),
	);
}

/**
 * The words of a card for a gallery to create, deliver or extend.
 *
 * @param array<string,mixed> $row The card's row.
 * @return array<string,mixed>
 */
function mankai_minibrain_item_gallery( array $row ) {
	$id   = (string) ( $row['id'] ?? '' );
	$name = (string) ( $row['sub'] ?? '' );
	$pill = isset( $row['pill'] ) && is_array( $row['pill'] ) ? (string) ( $row['pill'][1] ?? '' ) : '';
	if ( 0 === strpos( $id, 'gal_deliver_' ) ) {
		return array(
			'verb'       => __( 'Deliver', 'mankai-crm' ),
			'detail'     => $name,
			'facts'      => array(
				array( __( 'Gallery', 'mankai-crm' ), $name ),
				array( __( 'Status', 'mankai-crm' ), __( 'Not delivered', 'mankai-crm' ) ),
				array( __( 'Ready', 'mankai-crm' ), $pill ),
			),
			'why'        => __( 'Delivering sends the Gallery delivered email. Nothing goes out before you confirm.', 'mankai-crm' ),
			'flow_title' => (string) ( $row['title'] ?? '' ),
			'flow_sub'   => $name,
		);
	}
	if ( 0 === strpos( $id, 'gal_expiry_' ) ) {
		return array(
			'verb'       => __( 'Extend', 'mankai-crm' ),
			'detail'     => $name,
			'facts'      => array(
				array( __( 'Gallery', 'mankai-crm' ), $name ),
				array( __( 'Access', 'mankai-crm' ), $pill ),
			),
			'why'        => __( 'The client is reminded by email as it closes. Extending gives them more time.', 'mankai-crm' ),
			'flow_title' => (string) ( $row['title'] ?? '' ),
			'flow_sub'   => $name,
		);
	}
	return array(
		'verb'       => __( 'Open galleries', 'mankai-crm' ),
		'detail'     => $name,
		'facts'      => array(
			array( __( 'Session', 'mankai-crm' ), $name ),
			array( __( 'Shoot', 'mankai-crm' ), $pill ),
			array( __( 'Gallery', 'mankai-crm' ), __( 'Not created yet', 'mankai-crm' ) ),
		),
		'why'        => __( 'The shoot is done and the photos have nowhere to go yet.', 'mankai-crm' ),
		'flow_title' => (string) ( $row['title'] ?? '' ),
		'flow_sub'   => $name,
	);
}

/**
 * The words of a card for a quote that still waits after the automatic follow-up.
 *
 * @param array<string,mixed> $row The card's row.
 * @return array<string,mixed>
 */
function mankai_minibrain_item_quote_waiting( array $row ) {
	$rec  = array();
	$data = function_exists( 'mankai_dashboard_overview_todo_followups_kept' ) ? mankai_dashboard_overview_todo_followups_kept()['quotes'] : array();
	foreach ( $data as $quote ) {
		if ( (int) $quote['id'] === (int) $row['entity_id'] ) {
			$rec = $quote;
		}
	}
	$facts = array( array( _x( 'Quote', 'price quote document', 'mankai-crm' ), (string) ( $row['sub'] ?? '' ) ) );
	if ( $rec ) {
		$facts[] = array( __( 'Sent', 'mankai-crm' ), mankai_portal_client_date( 'short', (int) $rec['sent'] ) );
		$facts[] = array( __( 'Automatic follow-up', 'mankai-crm' ), (int) $rec['auto'] > 0 ? mankai_portal_client_date( 'short', (int) $rec['auto'] ) : __( 'Off', 'mankai-crm' ) );
	}
	return array(
		'verb'       => __( 'Send again', 'mankai-crm' ),
		'detail'     => (string) ( $row['sub'] ?? '' ),
		'facts'      => $facts,
		'why'        => __( 'The automatic nudge went already, so another one is up to you.', 'mankai-crm' ),
		'flow_title' => (string) ( $row['title'] ?? '' ),
		'flow_sub'   => (string) ( $row['sub'] ?? '' ),
	);
}

/**
 * The words of a card for a lead that has gone quiet.
 *
 * @param array<string,mixed> $row The card's row.
 * @return array<string,mixed>
 */
function mankai_minibrain_item_lead_cold( array $row ) {
	$first = mankai_minibrain_first_name( (string) ( $row['who'] ?? '' ) );
	return array(
		'verb'       => __( 'Follow up', 'mankai-crm' ),
		'detail'     => (string) ( $row['sub'] ?? '' ),
		'why'        => __( 'Nobody has touched this lead for a while.', 'mankai-crm' ),
		'removable'  => true,
		'flow_title' => sprintf( /* translators: %s: the lead's first name */ __( 'Follow up with %s', 'mankai-crm' ), $first ),
		'flow_sub'   => (string) ( $row['sub'] ?? '' ),
	);
}

/**
 * What a card says besides its title, for the kind of work it is.
 *
 * @param string              $kind Source key.
 * @param array<string,mixed> $row  The card's row.
 * @return array<string,mixed> The parts of mankai_minibrain_item_blank().
 */
function mankai_minibrain_item_body( $kind, array $row ) {
	$fn   = 'mankai_minibrain_item_' . sanitize_key( (string) $kind );
	$body = function_exists( $fn ) ? (array) $fn( $row ) : array();
	return array_merge( mankai_minibrain_item_blank(), $body );
}
