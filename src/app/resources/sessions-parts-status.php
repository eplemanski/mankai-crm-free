<?php
/**
 * Resource `sessions`, the session view's status picker (src/features/sessions/status-picker.php) shaped for the
 * browser (screens/sessions/view/status-picker.js). Registered in ./sessions-parts.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The status picker: the status now and every status that can be picked, as the text the page shows.
 *
 * @param array<string,mixed> $data mankai_portal_session_status_picker_data().
 * @return array{session:int,status:string,label:string,tone:string,aria:string,options:array<int,array<string,mixed>>}
 */
function mankai_app_shape_sessions_part_status_picker( array $data ) {
	$options = array();
	foreach ( (array) $data['options'] as $option ) {
		$options[] = array(
			'key'      => sanitize_key( (string) $option['key'] ),
			'label'    => mankai_app_sessions_text( esc_html( (string) $option['label'] ) ),
			'tone'     => sanitize_html_class( (string) $option['tone'] ),
			'selected' => (bool) $option['selected'],
		);
	}
	return array(
		'session' => (int) $data['session_id'],
		'status'  => sanitize_key( (string) $data['status'] ),
		'label'   => mankai_app_sessions_text( esc_html( (string) $data['label'] ) ),
		'tone'    => sanitize_html_class( (string) $data['tone'] ),
		'aria'    => mankai_app_sessions_text( esc_html( (string) $data['aria'] ) ),
		'options' => $options,
	);
}
