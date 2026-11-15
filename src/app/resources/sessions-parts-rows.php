<?php
/**
 * Resource `sessions`, the session view's Booking details parts: the sentence at the top of the card and its rows
 * (Questionnaire, Golden hour, Session details), shaped for the browser (screens/sessions/view/row.js and lede.js).
 * Everything is the text the page shows, never entities or markup; an address goes through mankai_app_url(), attributes
 * through mankai_app_part_attrs() (src/app/workspace-parts.php).
 * Registered in ./sessions-parts.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The button or link of a row.
 *
 * @param mixed $cta mankai_portal_session_booking_cta_data(), or null.
 * @return array{tag:string,label:string,attrs:array<string,string>}|null
 */
function mankai_app_sessions_row_cta( $cta ) {
	if ( ! is_array( $cta ) ) {
		return null;
	}
	return array(
		'tag'   => 'a' === $cta['tag'] ? 'a' : 'button',
		'label' => mankai_app_sessions_text( esc_html( (string) $cta['label'] ) ),
		'attrs' => mankai_app_part_attrs( $cta['attrs'] ),
	);
}

/**
 * A Booking details row: the element, its attributes, and the text of each part.
 *
 * @param array<string,mixed> $data mankai_portal_session_booking_row_data().
 * @return array<string,mixed>
 */
function mankai_app_shape_sessions_part_row( array $data ) {
	$text  = static function ( $value ) {
		return mankai_app_sessions_text( esc_html( (string) $value ) );
	};
	$label = array(
		'title'      => $text( $data['label']['title'] ),
		'attr_title' => $text( $data['label']['attr_title'] ),
		'count'      => $text( $data['label']['count'] ),
		'small'      => $text( $data['label']['small'] ),
		'notes'      => array(),
	);
	foreach ( $data['label']['notes'] as $note ) {
		$label['notes'][] = array(
			'text'  => $text( $note['text'] ),
			'class' => trim( preg_replace( '/[^A-Za-z0-9 _\-]/', '', (string) $note['class'] ) ),
		);
	}
	$meta = array();
	if ( isset( $data['meta']['html'] ) ) {
		// Markup a caller already escaped (a row not yet drawn from data): only its words travel.
		$meta['text'] = mankai_app_sessions_text( wp_strip_all_tags( (string) $data['meta']['html'] ) );
	} elseif ( isset( $data['meta']['text'] ) ) {
		$meta['text'] = $text( $data['meta']['text'] );
		if ( isset( $data['meta']['href'] ) ) {
			$meta['href']  = mankai_app_url( (string) $data['meta']['href'] );
			$meta['class'] = trim( preg_replace( '/[^A-Za-z0-9 _\-]/', '', (string) $data['meta']['class'] ) );
			if ( ! empty( $data['meta']['in_app'] ) ) {
				$meta['in_app'] = true; // A link inside the CRM opens in the same tab.
			}
		}
	}
	$hit = null;
	if ( is_array( $data['hit'] ) ) {
		$hit = array(
			'tag'   => 'a' === $data['hit']['tag'] ? 'a' : 'button',
			'attrs' => mankai_app_part_attrs( $data['hit']['attrs'] ),
			'label' => $text( $data['hit']['label'] ),
		);
	}
	return array(
		'tag'    => in_array( $data['tag'], array( 'a', 'button' ), true ) ? $data['tag'] : 'div',
		'attrs'  => mankai_app_part_attrs( $data['attrs'] ),
		'icon'   => is_array( $data['icon'] ) ? array(
			'class' => trim( preg_replace( '/[^A-Za-z0-9 _\-]/', '', (string) $data['icon']['class'] ) ),
			'name'  => sanitize_html_class( (string) $data['icon']['name'] ),
		) : null,
		'label'  => $label,
		'cta'    => mankai_app_sessions_row_cta( $data['cta'] ),
		'meta'   => $meta,
		'status' => is_array( $data['status'] ) ? array(
			'class' => trim( preg_replace( '/[^A-Za-z0-9 _\-]/', '', (string) $data['status']['class'] ) ),
			'label' => $text( $data['status']['label'] ),
		) : null,
		'chev'   => $text( $data['chev'] ),
		'hit'    => $hit,
	);
}

/**
 * The Booking details sentence: the words around the facts and the facts.
 *
 * @param array<string,mixed> $data mankai_portal_session_booking_lede_data().
 * @return array{segments:array<int,array{text:string,fact:bool}>,empty:bool,panel:string}
 */
function mankai_app_shape_sessions_part_lede( array $data ) {
	$segments = array();
	foreach ( (array) $data['segments'] as $segment ) {
		$segments[] = array(
			'text' => mankai_app_sessions_text( esc_html( (string) $segment['text'] ) ),
			'fact' => (bool) $segment['fact'],
		);
	}
	return array(
		'segments' => $segments,
		'empty'    => (bool) $data['empty'],
		'panel'    => mankai_app_sessions_text( esc_html( (string) $data['panel'] ) ),
	);
}

/**
 * The Documents group: the header row, one row per document and the line shown when there are none.
 *
 * @param array<string,mixed> $data mankai_portal_session_documents_data().
 * @return array{label:string,head:array<string,mixed>,rows:array<int,array<string,mixed>>,empty:string}
 */
function mankai_app_shape_sessions_part_documents( array $data ) {
	return array(
		'label' => mankai_app_sessions_text( esc_html( (string) $data['label'] ) ),
		'head'  => mankai_app_shape_sessions_part_row( $data['head'] ),
		'rows'  => array_map( 'mankai_app_shape_sessions_part_row', array_values( $data['rows'] ) ),
		'empty' => mankai_app_sessions_text( esc_html( (string) $data['empty'] ) ),
	);
}

/**
 * The Balance group: the header row with what is owed (or paid) and its pill, and the rows under it. Every amount, word
 * and date is the text the page shows; the number the group carries as an attribute is the string the page prints. The
 * choice dialog's data (`dialog`) is not handed over here: the dialog is its own part (./sessions-parts-balance-choice.php).
 *
 * @param array<string,mixed> $data mankai_portal_session_balance_data().
 * @return array{label:string,calc_remaining:string,head:array<string,mixed>,rows:array<int,array<string,mixed>>}
 */
function mankai_app_shape_sessions_part_balance( array $data ) {
	return array(
		'label'          => mankai_app_sessions_text( esc_html( (string) $data['label'] ) ),
		'calc_remaining' => preg_replace( '/[^0-9.eE+\-]/', '', (string) $data['calc_remaining'] ),
		'head'           => mankai_app_shape_sessions_part_row( $data['head'] ),
		'rows'           => array_map( 'mankai_app_shape_sessions_part_row', array_values( $data['rows'] ) ),
	);
}
