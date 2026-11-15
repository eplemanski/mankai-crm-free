<?php
/**
 * Resource `sessions`, the session view's value card shaped for the browser (screens/sessions/view/value.js and
 * value-bill.js): the client on the left and what the session is worth on the right. Everything is the text the page
 * shows, never entities or markup; an address goes through mankai_app_url(); every amount (the headline, each row's
 * figure, the sentence the Add to balance dialog asks about) is the finished text PHP formatted in the session's
 * currency, so the browser adds, rounds and formats nothing. The data is mankai_portal_session_value_card_data()
 * (src/features/sessions/value-card.php). Registered in ./sessions-parts.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The client half: the name, the avatar, how to reach them and the two links.
 *
 * @param mixed $client mankai_portal_session_value_client_data(), or null.
 * @return array<string,mixed>|null
 */
function mankai_app_shape_sessions_value_client( $client ) {
	if ( ! is_array( $client ) ) {
		return null;
	}
	return array(
		'name'        => mankai_app_sessions_text( esc_html( (string) $client['name'] ) ),
		'avatar'      => is_array( $client['avatar'] ) ? mankai_app_shape_person_avatar( $client['avatar'] ) : null,
		'profile_url' => mankai_app_url( (string) $client['profile_url'] ),
		'email'       => mankai_app_sessions_text( esc_html( (string) $client['email'] ) ),
		'phone'       => mankai_app_sessions_text( esc_html( (string) $client['phone'] ) ),
		'tel_url'     => '' !== (string) $client['phone'] ? mankai_app_url( 'tel:' . (string) $client['tel'] ) : '',
		'message_url' => mankai_app_url( (string) $client['message_url'] ),
	);
}

/**
 * The value half: the headline and its pill, how it is billed, the rows, the invoice link and the add-ons to bill.
 *
 * @param mixed $value mankai_portal_session_value_money_data(), or null.
 * @return array<string,mixed>|null
 */
function mankai_app_shape_sessions_value_money( $value ) {
	if ( ! is_array( $value ) ) {
		return null;
	}
	$text = static function ( $words ) {
		return mankai_app_sessions_text( esc_html( (string) $words ) );
	};
	$rows = array();
	foreach ( (array) $value['rows'] as $row ) {
		$rows[] = array(
			'label'  => $text( $row['label'] ),
			'figure' => $text( $row['figure'] ),
			'note'   => $text( $row['note'] ),
		);
	}
	return array(
		'tone'        => sanitize_key( (string) $value['tone'] ),
		'amount'      => $text( $value['amount'] ),
		'pill'        => array(
			'tone'  => sanitize_html_class( (string) preg_replace( '/^cp-admin-status--/', '', (string) $value['pill']['class'] ) ),
			'label' => $text( $value['pill']['label'] ),
		),
		'mode'        => $text( $value['mode'] ),
		'invoice_url' => mankai_app_url( (string) $value['invoice_url'] ),
		'rows'        => $rows,
		'unbilled'    => is_array( $value['unbilled'] ) ? array(
			'dialog' => sanitize_key( (string) $value['unbilled']['dialog'] ),
			'text'   => $text( $value['unbilled']['text'] ),
		) : null,
	);
}

/**
 * The value card.
 *
 * @param array<string,mixed> $data mankai_portal_session_value_card_data().
 * @return array{client:array<string,mixed>|null,value:array<string,mixed>|null}
 */
function mankai_app_shape_sessions_part_value( array $data ) {
	return array(
		'client' => mankai_app_shape_sessions_value_client( $data['client'] ),
		'value'  => mankai_app_shape_sessions_value_money( $data['value'] ),
	);
}

/**
 * The words the value card and its Add to balance dialog say (the page prints the same through __()).
 *
 * @return array<string,string>
 */
function mankai_app_sessions_value_words() {
	return array(
		'value_label'         => __( 'Client and session value', 'mankai-crm' ),
		'value_no_client'     => __( 'No client linked', 'mankai-crm' ),
		'value_view_client'   => __( 'View client', 'mankai-crm' ),
		'value_message'       => __( 'Message client', 'mankai-crm' ),
		'value_message_label' => __( 'Message client (opens in a new tab)', 'mankai-crm' ),
		'value_none'          => __( 'No session value yet', 'mankai-crm' ),
		'value_edit'          => __( 'Edit value', 'mankai-crm' ),
		'value_invoice'       => __( 'Invoice', 'mankai-crm' ),
		'value_invoice_label' => __( 'Open invoice in a new tab', 'mankai-crm' ),
		'bill_button'         => __( 'Add to balance', 'mankai-crm' ),
		'bill_title'          => __( 'Add this to what the client owes?', 'mankai-crm' ),
		'bill_note'           => __( 'The client is not emailed now. Their invoice and the next payment reminder show the new balance.', 'mankai-crm' ),
		'close'               => __( 'Close', 'mankai-crm' ),
	);
}
