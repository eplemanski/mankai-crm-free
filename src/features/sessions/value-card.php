<?php
/**
 * The session view's value card (the client on the left, what the session is worth on the right): its data, apart
 * from its markup. The PHP page prints the card from the data (mankai_portal_session_render_value_card()), and a
 * screen that draws it itself takes the same data (view `session`, part `session-value`,
 * src/features/sessions/view-parts.php; the browser's shaper is src/app/resources/sessions-parts-value.php). Every
 * amount is text formatted here, in the session's currency: nothing downstream adds, rounds or formats a figure.
 *
 * The money lives in ./value-summary.php (the rows, the headline, the invoice link), ./addon-billing.php (the add-ons
 * the session never billed) and the tone in ./next-action.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The client half of the card: who the session is for and how to reach them.
 *
 * @param int $session_id Session post ID.
 * @param int $client_id  The client's user ID.
 * @return array<string,mixed> name, avatar (initials, palette, size, photo, or null), profile_url, email, phone, tel
 *                            (the number a call link dials), message_url.
 */
function mankai_portal_session_value_client_data( $session_id, $client_id ) {
	$identity = function_exists( 'mankai_workspace_sessions_chat_identity' ) ? mankai_workspace_sessions_chat_identity( $session_id ) : array();
	$name     = ! empty( $identity['name'] )
		? (string) $identity['name']
		: sprintf(
			/* translators: %d: WordPress user ID */
			__( 'User #%d', 'mankai-crm' ),
			$client_id
		);
	$phone   = isset( $identity['phone'] ) ? (string) $identity['phone'] : '';
	$tel     = isset( $identity['phone_tel'] ) ? (string) $identity['phone_tel'] : '';
	$thread  = function_exists( 'mankai_workspace_sessions_conversation_id' )
		? absint( mankai_workspace_sessions_conversation_id( $session_id ) )
		: ( function_exists( 'mankai_portal_admin_project_view_flat_conversation_id' ) ? absint( mankai_portal_admin_project_view_flat_conversation_id( $session_id ) ) : 0 );
	$message = ( $thread > 0 && function_exists( 'mankai_conv_staff_thread_url' ) ) ? (string) mankai_conv_staff_thread_url( $thread ) : '';
	if ( '' !== $message && function_exists( 'add_query_arg' ) ) {
		// The Messages page opens on this session's conversation, in a new tab (the session view has no chat of its own).
		$message = (string) add_query_arg( 'cp_session_id', $session_id, $message );
	}
	return array(
		'name'        => $name,
		'avatar'      => function_exists( 'mankai_ui_person_avatar_user_parts' ) ? mankai_ui_person_avatar_user_parts( $client_id, $name, 'lg' ) : null,
		'profile_url' => function_exists( 'mankai_portal_client_profile_url' ) ? (string) mankai_portal_client_profile_url( $client_id ) : '',
		'email'       => isset( $identity['email'] ) ? (string) $identity['email'] : '',
		'phone'       => $phone,
		'tel'         => '' !== $tel ? $tel : (string) preg_replace( '/[^0-9+]/', '', $phone ),
		'message_url' => $message,
	);
}

/**
 * The value half of the card: the headline amount and its pill, how the session is billed, the lines that add up to
 * it, the invoice link and the add-ons not yet billed. Every figure is finished text.
 *
 * @param int    $session_id Session post ID.
 * @param float  $total      Billable total.
 * @param float  $paid       Paid to date.
 * @param float  $remaining  Ledger remaining.
 * @param string $currency   Display currency.
 * @return array<string,mixed> tone, amount, pill (label, class), mode, invoice_url, rows, unbilled.
 */
function mankai_portal_session_value_money_data( $session_id, $total, $paid, $remaining, $currency ) {
	$tol                               = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$tone                              = function_exists( 'mankai_portal_session_value_card_tone' )
		? mankai_portal_session_value_card_tone( $session_id, $remaining, $tol )
		: ( ( $remaining > $tol ) ? 'due' : 'paid' );
	list( $state, $hero, $tone_class ) = mankai_portal_session_value_headline( $tone, $total, $remaining, $paid, $tol );
	return array(
		'tone'        => $tone,
		'amount'      => mankai_portal_session_format_workspace_money( $hero, $currency ),
		'pill'        => array(
			'label' => $state,
			'class' => $tone_class,
		),
		'mode'        => mankai_portal_session_value_mode_label( $session_id ),
		'invoice_url' => mankai_portal_session_value_invoice_url( $session_id ),
		'rows'        => mankai_portal_session_value_rows_data( $session_id, $total, $paid, $currency, $tol ),
		'unbilled'    => mankai_portal_session_unbilled_card_data( $session_id, $currency ),
	);
}

/**
 * The card's data. A session with no money shows "No session value yet" (`value` is null); a session a coupon made
 * free still has a value to show, its price and that coupon.
 *
 * @param int $session_id Session post ID.
 * @return array{id:int, client:array<string,mixed>|null, value:array<string,mixed>|null}
 */
function mankai_portal_session_value_card_data( $session_id ) {
	$session_id = absint( $session_id );
	$tol        = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$total      = function_exists( 'mankai_portal_get_billable_total_amount' ) ? (float) mankai_portal_get_billable_total_amount( $session_id ) : 0.0;
	$paid       = function_exists( 'mankai_portal_calc_paid_to_date' ) ? (float) mankai_portal_calc_paid_to_date( $session_id ) : 0.0;
	$remaining  = function_exists( 'mankai_portal_calc_remaining' ) ? max( 0.0, (float) mankai_portal_calc_remaining( $session_id ) ) : max( 0.0, $total - $paid );
	$has_money  = ( $total > $tol || $paid > $tol || $remaining > $tol || mankai_portal_session_coupon_is_on_price( $session_id ) );
	$currency   = function_exists( 'mankai_portal_get_currency' ) ? (string) mankai_portal_get_currency( $session_id ) : 'USD';
	if ( function_exists( 'mankai_portal_sessions_admin_effective_currency' ) ) {
		$currency = (string) mankai_portal_sessions_admin_effective_currency( $currency );
	} elseif ( function_exists( 'mankai_portal_admin_effective_display_currency' ) ) {
		$currency = (string) mankai_portal_admin_effective_display_currency( $currency );
	}
	$client_id = (int) get_post_meta( $session_id, 'mankai_client_user_id', true );
	return array(
		'id'     => $session_id,
		'client' => $client_id > 0 ? mankai_portal_session_value_client_data( $session_id, $client_id ) : null,
		'value'  => $has_money ? mankai_portal_session_value_money_data( $session_id, $total, $paid, $remaining, $currency ) : null,
	);
}

/**
 * The client half's markup.
 *
 * @param array<string,mixed>|null $client mankai_portal_session_value_client_data(), null for no client.
 * @return string Escaped markup.
 */
function mankai_portal_session_value_client_markup( $client ) {
	if ( ! is_array( $client ) ) {
		return '<div class="cp-sv-summary__client"><p class="cp-sv-summary__empty">' . esc_html__( 'No client linked', 'mankai-crm' ) . '</p></div>';
	}
	$html  = '<div class="cp-sv-summary__client"><div class="cp-sv-summary__avatar">';
	$html .= is_array( $client['avatar'] ) ? mankai_ui_person_avatar_html_from_parts( $client['avatar'] ) : '';
	$html .= '</div><div class="cp-sv-summary__client-body">';
	$html .= '' !== $client['profile_url']
		? '<a class="cp-sv-summary__name" href="' . esc_url( $client['profile_url'] ) . '">' . esc_html( $client['name'] ) . '</a>'
		: '<p class="cp-sv-summary__name">' . esc_html( $client['name'] ) . '</p>';
	$bits  = array();
	if ( '' !== $client['email'] ) {
		$bits[] = '<span>' . esc_html( $client['email'] ) . '</span>';
	}
	if ( '' !== $client['phone'] ) {
		$bits[] = '<a href="' . esc_url( 'tel:' . $client['tel'] ) . '">' . esc_html( $client['phone'] ) . '</a>';
	}
	if ( $bits ) {
		$html .= '<p class="cp-sv-summary__contact">' . implode( ' <span class="cp-sv-summary__sep" aria-hidden="true">·</span> ', $bits ) . '</p>';
	}
	if ( '' !== $client['profile_url'] || '' !== $client['message_url'] ) {
		$html .= '<div class="cp-sv-summary__client-actions">';
		if ( '' !== $client['profile_url'] ) {
			$html .= '<a class="crm-btn crm-btn--secondary crm-btn--sm" href="' . esc_url( $client['profile_url'] ) . '">' . esc_html__( 'View client', 'mankai-crm' ) . '</a>';
		}
		if ( '' !== $client['message_url'] ) {
			$html .= '<a class="crm-btn crm-btn--secondary crm-btn--sm cp-sv-summary__message-btn" href="' . esc_url( $client['message_url'] ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr__( 'Message client (opens in a new tab)', 'mankai-crm' ) . '">' . esc_html__( 'Message client', 'mankai-crm' ) . '</a>';
		}
		$html .= '</div>';
	}
	return $html . '</div></div>';
}

/**
 * The value half's markup. Edit value sits top-right, level with the amount and pill; Record payment lives in the
 * Actions menu instead.
 *
 * @param array<string,mixed>|null $value      mankai_portal_session_value_money_data(), null for no money.
 * @param int                      $session_id Session post ID (the add-ons dialog's form names it).
 * @return string Escaped markup.
 */
function mankai_portal_session_value_money_markup( $value, $session_id ) {
	if ( ! is_array( $value ) ) {
		return '<div class="cp-sv-summary__value"><div class="cp-sv-summary__value-top"><p class="cp-sv-summary__empty">' . esc_html__( 'No session value yet', 'mankai-crm' ) . '</p>'
			. '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm cp-sv-panel-trigger cp-sv-summary__edit-btn" data-cp-panel="value" data-cp-panel-title="' . esc_attr__( 'Edit value', 'mankai-crm' ) . '">' . esc_html__( 'Edit value', 'mankai-crm' ) . '</button></div></div>';
	}
	$html  = '<div class="cp-sv-summary__value"><div class="cp-sv-summary__value-top"><div class="cp-sv-summary__value-main">';
	$html .= '<p class="cp-sv-summary__amount">' . esc_html( $value['amount'] ) . '</p>';
	$html .= '<span class="cp-admin-status ' . esc_attr( $value['pill']['class'] ) . '" data-cp-value-tone="' . esc_attr( $value['tone'] ) . '">' . esc_html( $value['pill']['label'] ) . '</span></div>';
	$html .= mankai_portal_session_value_action_buttons_markup( $value['invoice_url'] ) . '</div>';
	if ( '' !== $value['mode'] ) {
		$html .= '<p class="cp-sv-summary__mode">' . esc_html( $value['mode'] ) . '</p>';
	}
	$html .= mankai_portal_session_value_rows_markup( $value['rows'] );
	$html .= mankai_portal_session_unbilled_markup( $session_id, $value['unbilled'] );
	return $html . '</div>';
}

/**
 * The card's markup.
 *
 * @param array{id:int, client:array<string,mixed>|null, value:array<string,mixed>|null} $data mankai_portal_session_value_card_data().
 * @return string Escaped markup.
 */
function mankai_portal_session_render_value_card( array $data ) {
	return '<section class="cp-sv-summary" aria-label="' . esc_attr__( 'Client and session value', 'mankai-crm' ) . '">'
		. mankai_portal_session_value_client_markup( $data['client'] )
		. mankai_portal_session_value_money_markup( $data['value'], (int) $data['id'] )
		. '</section>';
}
