<?php
/**
 * Resource `sessions`, the Actions menu's Move to another client row and its dialog (src/features/sessions/
 * reassign-client.php, mankai_session_reassign_data()) shaped for the browser (screens/sessions/view/reassign.js). The
 * words are the text the page shows; the clients and the picker's words are the JSON text the client picker reads
 * (staff only, as on the page). Registered in ./sessions-parts.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The row and the dialog.
 *
 * @param array<string,mixed> $data mankai_session_reassign_data().
 * @return array<string,mixed>
 */
function mankai_app_shape_sessions_part_reassign( array $data ) {
	$text = static function ( $value ) {
		return mankai_app_sessions_text( esc_html( (string) $value ) );
	};
	// What a browser reads from an attribute PHP prints with esc_attr(): an entity already in a name stays as it is there.
	$attr     = static function ( $value ) {
		return html_entity_decode( esc_attr( (string) $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	};
	$question = array();
	foreach ( (array) $data['confirm']['question'] as $piece ) {
		$question[] = array(
			'text'   => $text( $piece['text'] ),
			'strong' => (bool) $piece['strong'],
			'to'     => (bool) $piece['to'],
		);
	}
	$picker = (array) $data['pick']['picker'];
	return array(
		'id'         => sanitize_key( (string) $data['id'] ),
		'session_id' => (int) $data['session_id'],
		'form_url'   => mankai_app_url( (string) $data['form_url'] ),
		'row'        => array(
			'label' => $text( $data['row']['label'] ),
			'icon'  => sanitize_html_class( (string) $data['row']['icon'] ),
		),
		'close'      => __( 'Close', 'mankai-crm' ),
		'pick'       => array(
			'title'  => $text( $data['pick']['title'] ),
			'lede'   => $text( $data['pick']['lede'] ),
			'cancel' => $text( $data['pick']['cancel'] ),
			'next'   => $text( $data['pick']['next'] ),
			'picker' => array(
				'id'          => sanitize_html_class( (string) $picker['id'] ),
				'name'        => sanitize_key( (string) $picker['name'] ),
				'placeholder' => $text( $picker['placeholder'] ),
				'label'       => $text( $picker['label'] ),
				'list_label'  => $text( $picker['list_label'] ),
				'strings'     => $attr( $picker['strings'] ),
				'people'      => $attr( $picker['people'] ),
			),
		),
		'confirm'    => array(
			'title'    => $text( $data['confirm']['title'] ),
			'question' => $question,
			'note'     => $text( $data['confirm']['note'] ),
			'email'    => $text( $data['confirm']['email'] ),
			'email_on' => (bool) $data['confirm']['email_on'],
			'back'     => $text( $data['confirm']['back'] ),
			'move'     => $text( $data['confirm']['move'] ),
			'busy'     => $text( $data['confirm']['busy'] ),
			'error'    => $text( $data['confirm']['error'] ),
		),
	);
}
