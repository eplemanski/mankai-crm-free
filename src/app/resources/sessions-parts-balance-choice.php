<?php
/**
 * Resource `sessions`, the session view's Balance due dialog (src/features/sessions/balance-choice.php) shaped for the
 * browser (screens/sessions/view/balance-choice.js): the two cards of the first pane and, when a reminder is due, the
 * confirm pane. Every word is the text the page shows; the reminder's own key (a nonce, the account) is not handed
 * over, because sending it is the resource's `remind` write. Registered in ./sessions-parts.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One card of the dialog's first pane.
 *
 * @param array<string,mixed> $card A card of mankai_portal_session_balance_choice_data().
 * @return array{title:string,text:string,img:string,tone:string,go:string,disabled:bool,panel:string}
 */
function mankai_app_shape_sessions_balance_choice_card( array $card ) {
	$img = '' !== (string) $card['illust'] && function_exists( 'mankai_illust_url' ) ? mankai_app_url( (string) mankai_illust_url( (string) $card['illust'] ) ) : '';
	return array(
		'title'    => mankai_app_sessions_text( esc_html( (string) $card['title'] ) ),
		'text'     => mankai_app_sessions_text( esc_html( (string) $card['text'] ) ),
		'img'      => $img,
		'tone'     => sanitize_key( (string) $card['tone'] ),
		'go'       => sanitize_key( (string) $card['go'] ),
		'disabled' => (bool) $card['disabled'],
		'panel'    => mankai_app_sessions_text( esc_html( (string) $card['panel'] ) ),
	);
}

/**
 * The Balance due dialog.
 *
 * @param array<string,mixed> $data mankai_portal_session_balance_choice_data().
 * @return array<string,mixed> id, label, close, session_id, pick (title, lede, cards), remind (null, or title, sentence, note, back, send, pay_type).
 */
function mankai_app_shape_sessions_part_balance_choice( array $data ) {
	$text   = static function ( $value ) {
		return mankai_app_sessions_text( esc_html( (string) $value ) );
	};
	$remind = null;
	if ( is_array( $data['remind'] ) ) {
		$remind = array(
			'title'    => $text( $data['remind']['title'] ),
			'sentence' => $text( $data['remind']['sentence'] ),
			'note'     => $text( $data['remind']['note'] ),
			'back'     => $text( $data['remind']['back'] ),
			'send'     => $text( $data['remind']['send'] ),
			'pay_type' => sanitize_key( (string) ( $data['remind']['reminder']['pay_type'] ?? '' ) ),
		);
	}
	return array(
		'id'         => sanitize_key( (string) $data['id'] ),
		'label'      => $text( $data['label'] ),
		'close'      => __( 'Close', 'mankai-crm' ),
		'session_id' => (int) $data['session_id'],
		'pick'       => array(
			'title' => $text( $data['pick']['title'] ),
			'lede'  => $text( $data['pick']['lede'] ),
			'cards' => array_map( 'mankai_app_shape_sessions_balance_choice_card', array_values( $data['pick']['cards'] ) ),
		),
		'remind'     => $remind,
	);
}
