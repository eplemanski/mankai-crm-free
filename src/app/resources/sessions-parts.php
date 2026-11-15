<?php
/**
 * Resource `sessions`: the parts of the session's view the browser draws from data (docs/implementation/browser-app/
 * screens/sessions-view-data.md), view `session`. The provider names these shapers (`part_shapers`,
 * mankai_app_sessions_provider()); mankai_app_ws_pane() captures them (mankai_app_capture_parts(),
 * src/app/workspace-parts.php): the view prints each part through mankai_portal_session_view_part()
 * (src/features/sessions/view-parts.php), which hands its data over and prints a placeholder; the answer's `parts`
 * holds the shaped data, and the browser fills the placeholders (kit/pane-host.js).
 *
 * Read with ./sessions.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The parts drawn from data, and the function that shapes each one's data for the browser.
 *
 * @return array<string,array<string,callable>> View => kind => shaper.
 */
function mankai_app_sessions_part_shapers() {
	return array(
		'session' => array(
			'session-frame'       => 'mankai_app_shape_ws_part_frame',
			'session-notice'      => 'mankai_app_shape_sessions_part_notice',
			'session-banner'      => 'mankai_app_shape_sessions_part_banner',
			'session-notes'       => 'mankai_app_shape_sessions_part_notes',
			'session-activity'    => 'mankai_app_shape_sessions_part_activity',
			'gallery'             => 'mankai_app_shape_sessions_part_gallery',
			'overlap'             => 'mankai_app_shape_sessions_part_overlap',
			'wanted-slot'         => 'mankai_app_shape_sessions_part_wanted_slot',
			'booking-lede'        => 'mankai_app_shape_sessions_part_lede',
			'questionnaire'       => 'mankai_app_shape_sessions_part_row',
			'documents'           => 'mankai_app_shape_sessions_part_documents',
			'balance'             => 'mankai_app_shape_sessions_part_balance',
			'balance-choice'      => 'mankai_app_shape_sessions_part_balance_choice',
			'status-picker'       => 'mankai_app_shape_sessions_part_status_picker',
			'session-menu-before' => 'mankai_app_shape_sessions_part_menu_rows',
			'session-menu-after'  => 'mankai_app_shape_sessions_part_menu_rows',
			'session-sheet'       => 'mankai_app_shape_sessions_part_sheet',
			'session-reassign'    => 'mankai_app_shape_sessions_part_reassign',
			'print-orders'        => 'mankai_app_shape_sessions_part_print_orders',
			'golden-hour'         => 'mankai_app_shape_sessions_part_row',
			'session-details'     => 'mankai_app_shape_sessions_part_row',
			'session-value'       => 'mankai_app_shape_sessions_part_value',
		),
	);
}

/**
 * The CRM's own banner a redirect asked for (`cp_native_notice`): its tone and words.
 *
 * @param array<string,mixed> $data mankai_portal_admin_native_notice_data().
 * @return array{error:bool,text:string,extra:string}
 */
function mankai_app_shape_sessions_part_notice( array $data ) {
	return array(
		'error' => (bool) $data['error'],
		'text'  => (string) $data['text'],
		'extra' => sanitize_html_class( (string) $data['extra'] ),
	);
}

/**
 * The one-time banner after a client signs: its sentence and the one next step it offers.
 *
 * @param array<string,mixed> $data mankai_portal_doc_post_sign_banner_data().
 * @return array{text:string,url:string,label:string}
 */
function mankai_app_shape_sessions_part_banner( array $data ) {
	return array(
		'text'  => (string) $data['text'],
		'url'   => mankai_app_url( (string) $data['cta_url'] ),
		'label' => (string) $data['cta_label'],
	);
}

/**
 * The Notes card: the text the page shows (the browser puts the line breaks back).
 *
 * @param array<string,mixed> $data mankai_portal_session_notes_card_data().
 * @return array{text:string}
 */
function mankai_app_shape_sessions_part_notes( array $data ) {
	return array( 'text' => mankai_app_sessions_text( esc_html( (string) $data['text'] ) ) );
}

/**
 * The Activity card: the rows and the button's label, as text.
 *
 * @param array<string,mixed> $data mankai_portal_session_activity_card_data().
 * @return array{rows:array<int,array<string,string>>,all_label:string}
 */
function mankai_app_shape_sessions_part_activity( array $data ) {
	$rows = array();
	foreach ( (array) $data['rows'] as $row ) {
		$rows[] = array(
			'title'  => mankai_app_sessions_text( esc_html( (string) $row['title'] ) ),
			'time'   => mankai_app_sessions_text( esc_html( (string) $row['time'] ) ),
			'desc'   => mankai_app_sessions_text( esc_html( (string) $row['desc'] ) ),
			'icon'   => sanitize_html_class( (string) $row['icon'] ),
			'family' => sanitize_key( (string) $row['family'] ),
		);
	}
	return array(
		'rows'      => $rows,
		'all_label' => mankai_app_sessions_text( esc_html( (string) $data['all_label'] ) ),
	);
}

/**
 * The Client gallery card: the text and the addresses the page shows.
 *
 * @param array<string,mixed> $data mankai_portal_session_gallery_card_data().
 * @return array<string,mixed>
 */
function mankai_app_shape_sessions_part_gallery( array $data ) {
	$pill = is_array( $data['pill'] ) ? array(
		'class' => sanitize_html_class( (string) $data['pill']['class'] ),
		'label' => mankai_app_sessions_text( esc_html( (string) $data['pill']['label'] ) ),
	) : null;
	$due  = is_array( $data['due'] ) ? array(
		'text' => mankai_app_sessions_text( esc_html( (string) $data['due']['text'] ) ),
		'late' => (bool) $data['due']['late'],
	) : null;
	return array(
		'has'         => (bool) $data['has'],
		'pill'        => $pill,
		'name'        => mankai_app_sessions_text( esc_html( (string) $data['name'] ) ),
		'url'         => mankai_app_url( (string) $data['url'] ),
		'meta'        => mankai_app_sessions_text( esc_html( (string) $data['meta'] ) ),
		'due'         => $due,
		'create_url'  => mankai_app_url( (string) $data['create_url'] ),
		'deliver_url' => mankai_app_url( (string) $data['deliver_url'] ),
	);
}

/**
 * The Overlap card: the title, each overlapping booking or block (its name, where it opens, its time) and the note.
 *
 * @param array<string,mixed> $data mankai_portal_session_overlap_card_data().
 * @return array<string,mixed>
 */
function mankai_app_shape_sessions_part_overlap( array $data ) {
	$lines = array();
	foreach ( (array) $data['lines'] as $line ) {
		$lines[] = array(
			'label' => mankai_app_sessions_text( esc_html( (string) $line['label'] ) ),
			'url'   => mankai_app_url( (string) $line['url'] ),
			'when'  => mankai_app_sessions_text( esc_html( (string) $line['when'] ) ),
		);
	}
	return array(
		'title' => mankai_app_sessions_text( esc_html( (string) $data['title'] ) ),
		'lines' => $lines,
		'note'  => mankai_app_sessions_text( esc_html( (string) $data['note'] ) ),
	);
}

/**
 * The "needs a time" card: the sentence staff read.
 *
 * @param array<string,mixed> $data mankai_portal_session_wanted_slot_card_data().
 * @return array{text:string}
 */
function mankai_app_shape_sessions_part_wanted_slot( array $data ) {
	return array( 'text' => mankai_app_sessions_text( esc_html( (string) $data['text'] ) ) );
}

