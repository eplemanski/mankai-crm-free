<?php
/**
 * The clickable session status in the Booking details header (session view): the pill that opens the list of statuses.
 * Picking one is saved through admin-ajax mankai_portal_session_quick_status on the PHP page
 * (assets/js/session-status-picker.js) and through the Sessions resource's `status` write in the browser-drawn screen;
 * both call mankai_portal_session_change_status_confirmed() (status-confirm.php), which asks first when the client
 * hears about the change. The data is plain text; the PHP page prints the markup from it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The tone (pill colour) a status carries.
 *
 * @param string $slug Status slug.
 * @return string
 */
function mankai_portal_session_status_picker_tone( $slug ) {
	return function_exists( 'mankai_session_status_to_v2_variant' ) ? (string) mankai_session_status_to_v2_variant( $slug ) : sanitize_key( (string) $slug );
}

/**
 * The status picker's data: the status now, in words and tone, and every status that can be picked.
 *
 * @param int $session_id Session post ID.
 * @return array{session_id:int,status:string,label:string,tone:string,aria:string,options:array<int,array{key:string,label:string,tone:string,selected:bool}>}|null Null when there is nothing to pick from.
 */
function mankai_portal_session_status_picker_data( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 ) {
		return null;
	}
	$current = function_exists( 'mankai_portal_session_status_display_slug' )
		? mankai_portal_session_status_display_slug( (string) get_post_meta( $session_id, 'mankai_session_status', true ) )
		: sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_status', true ) );
	if ( '' === $current ) {
		$current = 'booked';
	}
	$options = function_exists( 'mankai_get_session_status_options' ) ? mankai_get_session_status_options() : array();
	if ( empty( $options ) ) {
		return null;
	}
	$list = array();
	foreach ( $options as $slug => $opt_label ) {
		$list[] = array(
			'key'      => (string) $slug,
			'label'    => (string) $opt_label,
			'tone'     => mankai_portal_session_status_picker_tone( (string) $slug ),
			'selected' => (string) $slug === $current,
		);
	}
	return array(
		'session_id' => $session_id,
		'status'     => $current,
		'label'      => function_exists( 'mankai_get_session_status_label' ) ? (string) mankai_get_session_status_label( $current ) : $current,
		'tone'       => mankai_portal_session_status_picker_tone( $current ),
		'aria'       => __( 'Session status', 'mankai-crm' ),
		'options'    => $list,
	);
}

/**
 * The status picker's markup (the PHP page's).
 *
 * @param array<string,mixed> $data mankai_portal_session_status_picker_data().
 * @return string Escaped markup.
 */
function mankai_portal_session_render_status_picker( array $data ) {
	$nonce = wp_create_nonce( 'mankai_session_quick_' . $data['session_id'] );
	$html  = '<div class="cp-sv-status-bar" data-cp-session-status-picker data-session-id="' . esc_attr( (string) $data['session_id'] ) . '" data-nonce="' . esc_attr( $nonce ) . '" data-status="' . esc_attr( $data['status'] ) . '">';
	$html .= '<details class="cp-sv-status-picker">';
	$html .= '<summary class="cp-sv-status-picker__current" aria-label="' . esc_attr( $data['aria'] ) . '">';
	$html .= '<span class="cp-admin-status cp-admin-status--' . esc_attr( $data['tone'] ) . '">' . esc_html( $data['label'] ) . '</span><span class="cp-sv-status-picker__chevron" aria-hidden="true"><svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg></span>';
	$html .= '</summary>';
	$html .= '<ul class="cp-sv-status-picker__list" role="listbox">';
	foreach ( $data['options'] as $option ) {
		$html .= '<li>';
		$html .= '<button type="button" class="cp-sv-status-picker__opt" data-status="' . esc_attr( $option['key'] ) . '" role="option" aria-selected="' . ( $option['selected'] ? 'true' : 'false' ) . '">';
		$html .= '<span class="cp-admin-status cp-admin-status--' . esc_attr( $option['tone'] ) . '">' . esc_html( $option['label'] ) . '</span>';
		$html .= '</button>';
		$html .= '</li>';
	}
	return $html . '</ul></details></div>';
}
