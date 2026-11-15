<?php
/**
 * What clicking Balance due (session view > Booking details) asks: send the
 * client a payment reminder, or record a payment. A reminder can't be taken
 * back, so it is never one click away: the reminder card opens a confirm step,
 * and the Booking details row carries no reminder button.
 *
 * Built on the shared choice dialog (src/shell/choice-dialog.php). The confirm
 * button carries the booking reminder attributes, so the existing reminder
 * handler (mankai_portal_admin_print_session_booking_reminder_script()) sends it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Balance due choice dialog for one session, printed.
 *
 * @param int                  $session_id    Session post ID.
 * @param array<string, mixed> $reminder      The payment reminder from mankai_portal_session_booking_row_actions() (kind pay_reminder), or array() when none is due.
 * @param string               $last_reminded The row's reminder note ("Last reminded Sep 2"), or ''.
 * @return void
 */
function mankai_portal_session_render_balance_choice( $session_id, array $reminder, $last_reminded ) {
	if ( ! function_exists( 'mankai_admin_portal_render_choice_dialog' ) ) {
		return;
	}
	mankai_portal_session_render_balance_choice_data( mankai_portal_session_balance_choice_data( $session_id, $reminder, $last_reminded ) );
}

/**
 * What the Balance due dialog says, as plain text: the two cards of the first pane and, when a reminder is due, the
 * confirm pane (what will happen, the note and the buttons' words). The PHP page prints the dialog from this, and a
 * screen that draws it itself gets the same data.
 *
 * @param int                  $session_id    Session post ID.
 * @param array<string, mixed> $reminder      The pay_reminder row action, or array() when none is due.
 * @param string               $last_reminded The row's reminder note, or ''.
 * @return array<string, mixed> id, label, session_id, pick (title, lede, cards), remind (null, or title, sentence, note, back, send, reminder).
 */
function mankai_portal_session_balance_choice_data( $session_id, array $reminder, $last_reminded ) {
	$session_id = absint( $session_id );
	$client     = get_userdata( absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) ) );
	$first      = $client ? trim( (string) $client->first_name ) : '';
	$first      = '' !== $first ? $first : ( $client ? (string) $client->display_name : __( 'your client', 'mankai-crm' ) );
	$due        = mankai_portal_session_balance_choice_reminder_facts( $session_id, $reminder );
	$remind     = null;
	if ( $due ) {
		$remind = array(
			'title'    => __( 'Send a payment reminder?', 'mankai-crm' ),
			'sentence' => mankai_portal_session_balance_choice_confirm_sentence( $client ? (string) $client->display_name : $first, $due ),
			'note'     => (string) $last_reminded,
			'back'     => __( 'Back', 'mankai-crm' ),
			'send'     => __( 'Send reminder', 'mankai-crm' ),
			'reminder' => $reminder,
		);
	}
	return array(
		'id'         => 'cp-sv-balance-choice',
		'label'      => __( 'Balance due', 'mankai-crm' ),
		'session_id' => $session_id,
		'pick'       => array(
			'title' => __( 'What do you want to do?', 'mankai-crm' ),
			'lede'  => __( 'A reminder is only sent after you confirm it.', 'mankai-crm' ),
			'cards' => array(
				array(
					'title'    => __( 'Send a payment reminder', 'mankai-crm' ),
					/* translators: 1: client first name, 2: amount, 3: "retainer" or "balance" */
					'text'     => $due ? sprintf( __( 'Email %1$s a reminder about the %2$s %3$s.', 'mankai-crm' ), $first, $due['amount'], $due['what'] ) : __( 'Nothing is due right now, so there is nothing to remind about.', 'mankai-crm' ),
					'illust'   => 'session-reminder',
					'tone'     => 'remind',
					'go'       => $due ? 'remind' : '',
					'disabled' => ! $due,
					'panel'    => '',
				),
				array(
					'title'    => __( 'Record a payment', 'mankai-crm' ),
					'text'     => __( 'Log a payment you received: cash, check, card or a transfer.', 'mankai-crm' ),
					'illust'   => 'payment-received',
					'tone'     => 'pay',
					'go'       => '',
					'disabled' => false,
					'panel'    => __( 'Record payment', 'mankai-crm' ),
				),
			),
		),
		'remind'     => $remind,
	);
}

/**
 * Prints the Balance due dialog from its data.
 *
 * @param array<string, mixed> $data mankai_portal_session_balance_choice_data().
 * @return void
 */
function mankai_portal_session_render_balance_choice_data( array $data ) {
	if ( ! function_exists( 'mankai_admin_portal_render_choice_dialog' ) ) {
		return;
	}
	$cards = array();
	foreach ( $data['pick']['cards'] as $card ) {
		$spec = array(
			'title'    => $card['title'],
			'text'     => $card['text'],
			'illust'   => $card['illust'],
			'tone'     => $card['tone'],
			'go'       => $card['go'],
			'disabled' => $card['disabled'],
		);
		if ( '' !== $card['panel'] ) {
			$spec['attrs'] = array(
				'class'                       => 'cp-sv-panel-trigger',
				'data-cp-panel'               => 'payment',
				'data-cp-panel-title'         => $card['panel'],
				'data-cp-choice-dialog-close' => '',
			);
		}
		$cards[] = $spec;
	}
	$panes = array(
		'pick' => array(
			'title' => $data['pick']['title'],
			'lede'  => $data['pick']['lede'],
			'cards' => $cards,
		),
	);
	if ( is_array( $data['remind'] ) ) {
		$remind          = $data['remind'];
		$panes['remind'] = array(
			'title'  => $remind['title'],
			'lede'   => static function () use ( $remind ) {
				echo esc_html( $remind['sentence'] );
			},
			'body'   => static function () use ( $remind ) {
				if ( '' !== $remind['note'] ) {
					echo '<p class="cp-choice-dialog__note">' . esc_html( $remind['note'] ) . '</p>';
				}
			},
			'footer' => static function () use ( $remind ) {
				mankai_portal_session_render_balance_choice_confirm_footer( $remind['reminder'] );
			},
		);
	}
	mankai_admin_portal_render_choice_dialog(
		array(
			'id'    => $data['id'],
			'label' => $data['label'],
			// The dialog opens from <body>: the session context lets Record a payment open its panel from there.
			'attrs' => array(
				'data-cp-ws-entity-ctx'      => '',
				'data-cp-entity-type'        => 'session',
				'data-cp-entity-id'          => (string) $data['session_id'],
				'data-cp-entity-panel-nonce' => wp_create_nonce( 'mankai_portal_entity_panel' ),
			),
			'panes' => $panes,
		)
	);
}

/**
 * The dialog as a part of the session view: its markup, or (for a screen that draws it) the placeholder in its place.
 *
 * @param array<string, mixed> $data mankai_portal_session_balance_choice_data().
 * @return string Escaped markup.
 */
function mankai_portal_session_render_balance_choice_part( array $data ) {
	ob_start();
	mankai_portal_session_render_balance_choice_data( $data );
	return (string) ob_get_clean();
}

/**
 * What the payment reminder is about: the amount, the part and when it's due.
 *
 * @param int                  $session_id Session post ID.
 * @param array<string, mixed> $reminder   The pay_reminder row action, or array().
 * @return array{amount:string, what:string, when:string}|null Null when no reminder is due.
 */
function mankai_portal_session_balance_choice_reminder_facts( $session_id, array $reminder ) {
	if ( 'pay_reminder' !== ( $reminder['kind'] ?? '' ) || empty( $reminder['nonce'] ) ) {
		return null;
	}
	$stored   = strtoupper( sanitize_text_field( (string) get_post_meta( $session_id, 'mankai_currency', true ) ) );
	$currency = mankai_portal_sessions_admin_effective_currency( '' !== $stored ? $stored : mankai_portal_get_default_currency() );
	$retainer = 'retainer' === ( $reminder['pay_type'] ?? '' );
	$parts    = mankai_portal_session_payment_parts( $session_id );
	$amount   = $retainer && isset( $parts['retainer'] ) ? $parts['retainer']['left'] : (float) mankai_portal_calc_remaining( $session_id );
	$statuses = function_exists( 'mankai_portal_session_payment_part_statuses' ) ? mankai_portal_session_payment_part_statuses( $session_id, $currency ) : array();
	return array(
		'amount' => mankai_portal_session_format_workspace_money( $amount, $currency ),
		'what'   => $retainer ? __( 'retainer', 'mankai-crm' ) : __( 'balance', 'mankai-crm' ),
		'when'   => (string) ( $statuses[ $retainer ? 'retainer' : 'remainder' ]['label'] ?? '' ),
	);
}

/**
 * What the confirm step says will happen: who gets what, and when it is due.
 *
 * @param string                $name Client's name.
 * @param array<string, string> $due  From mankai_portal_session_balance_choice_reminder_facts(): amount, what, when.
 * @return string
 */
function mankai_portal_session_balance_choice_confirm_sentence( $name, array $due ) {
	$when = '' !== $due['when'] ? ' (' . $due['when'] . ')' : '';
	return sprintf(
		/* translators: 1: client name, 2: amount, 3: "retainer" or "balance", 4: when it's due in brackets, e.g. " (Due now)", or '' */
		__( '%1$s gets an email and a message in their portal about the %2$s %3$s%4$s.', 'mankai-crm' ),
		$name,
		$due['amount'],
		$due['what'],
		$when
	);
}

/**
 * The confirm step's footer bar: Back, then Send reminder (the button carries the booking reminder attributes).
 *
 * @param array<string, mixed> $reminder The pay_reminder row action.
 * @return void
 */
function mankai_portal_session_render_balance_choice_confirm_footer( array $reminder ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the icon is a fixed SVG string.
	echo '<button type="button" class="crm-btn crm-btn--secondary" data-cp-choice-dialog-go="pick">' . mankai_admin_portal_choice_dialog_icon( 'chevron-left' ) . '<span>' . esc_html__( 'Back', 'mankai-crm' ) . '</span></button>';
	echo '<button type="button" class="crm-btn crm-btn--primary" data-cp-bd-cta="pay_reminder" data-cp-na-pay-reminder="1" data-cp-sv-booking-reminder="1" data-cp-na-entity-type="session"';
	echo ' data-cp-na-entity-id="' . esc_attr( (string) absint( $reminder['entity_id'] ?? 0 ) ) . '"';
	echo ' data-cp-na-pay-type="' . esc_attr( sanitize_key( (string) ( $reminder['pay_type'] ?? '' ) ) ) . '"';
	echo ' data-cp-na-nonce="' . esc_attr( (string) ( $reminder['nonce'] ?? '' ) ) . '">' . esc_html__( 'Send reminder', 'mankai-crm' ) . '</button>';
}
