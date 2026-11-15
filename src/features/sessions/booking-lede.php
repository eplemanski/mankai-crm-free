<?php
/**
 * The sentence at the top of the session view's Booking details card ("This session is 1 hour on Saturday, ... at ..."),
 * which opens the Reschedule panel. Its data is the sentence cut into the words around the facts and the facts
 * themselves; the PHP page prints the button from that data, and a screen that draws it itself gets the same data.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The lede's sentence as segments: the words around the facts, and each fact (the length in plain words, the date, the
 * location) in the order the translated sentence puts them.
 *
 * @param string $date_fmt     Localized date, or '-' / empty.
 * @param int    $duration_min Duration in minutes.
 * @param string $location     Location text, or '-' / empty.
 * @return array{segments:array<int,array{text:string,fact:bool}>,empty:bool,panel:string} `panel` is the title of the panel the button opens.
 */
function mankai_portal_session_booking_lede_data( $date_fmt, $duration_min, $location ) {
	$date         = ( $date_fmt && '-' !== $date_fmt ) ? (string) $date_fmt : '';
	$location     = ( $location && '-' !== $location ) ? (string) $location : '';
	$duration_min = absint( $duration_min );
	$has_date     = '' !== $date;
	$has_dur      = $duration_min > 0;
	$has_loc      = '' !== $location;
	if ( ! $has_date && ! $has_dur && ! $has_loc ) {
		return array(
			'segments' => array(
				array(
					'text' => __( 'When and where have not been set yet.', 'mankai-crm' ),
					'fact' => false,
				),
			),
			'empty'    => true,
			'panel'    => __( 'Reschedule session', 'mankai-crm' ),
		);
	}
	$dur = $has_dur ? mankai_portal_duration_words( $duration_min ) : '';
	if ( $has_date && $has_dur && $has_loc ) {
		/* translators: 1: duration, 2: date, 3: location */
		$template = __( 'This session is %1$s on %2$s at %3$s.', 'mankai-crm' );
		$facts    = array( $dur, $date, $location );
	} elseif ( $has_date && $has_dur ) {
		/* translators: 1: duration, 2: date */
		$template = __( 'This session is %1$s on %2$s.', 'mankai-crm' );
		$facts    = array( $dur, $date );
	} elseif ( $has_date && $has_loc ) {
		/* translators: 1: date, 2: location */
		$template = __( 'This session is on %1$s at %2$s.', 'mankai-crm' );
		$facts    = array( $date, $location );
	} elseif ( $has_dur && $has_loc ) {
		/* translators: 1: duration, 2: location */
		$template = __( 'This session is %1$s at %2$s.', 'mankai-crm' );
		$facts    = array( $dur, $location );
	} elseif ( $has_date ) {
		/* translators: %s: date */
		$template = __( 'This session is on %s.', 'mankai-crm' );
		$facts    = array( $date );
	} elseif ( $has_dur ) {
		/* translators: %s: duration */
		$template = __( 'This session is %s.', 'mankai-crm' );
		$facts    = array( $dur );
	} else {
		/* translators: %s: location */
		$template = __( 'This session is at %s.', 'mankai-crm' );
		$facts    = array( $location );
	}
	// Each fact goes into the translated sentence as a marker, so the words around it can be cut from it.
	$marked = array();
	foreach ( array_keys( $facts ) as $i ) {
		$marked[] = "\x1e" . $i . "\x1f";
	}
	$pieces   = preg_split( '/\x1e(\d+)\x1f/', vsprintf( $template, $marked ), -1, PREG_SPLIT_DELIM_CAPTURE );
	$segments = array();
	foreach ( $pieces as $n => $piece ) {
		if ( 1 === $n % 2 ) {
			$segments[] = array(
				'text' => (string) $facts[ (int) $piece ],
				'fact' => true,
			);
		} elseif ( '' !== $piece ) {
			$segments[] = array(
				'text' => $piece,
				'fact' => false,
			);
		}
	}
	return array(
		'segments' => $segments,
		'empty'    => false,
		'panel'    => __( 'Reschedule session', 'mankai-crm' ),
	);
}

/**
 * The lede's button, as markup: the sentence with each fact in its span.
 *
 * @param array{segments:array<int,array{text:string,fact:bool}>,empty:bool,panel:string} $data mankai_portal_session_booking_lede_data().
 * @return string Escaped markup.
 */
function mankai_portal_session_render_booking_lede( array $data ) {
	$html = '<button type="button" class="cp-sv-booking-lede cp-sv-panel-trigger' . ( $data['empty'] ? ' cp-sv-booking-lede--empty' : '' ) . '" data-cp-panel="reschedule" data-cp-panel-title="' . esc_attr( $data['panel'] ) . '">';
	foreach ( $data['segments'] as $segment ) {
		$html .= $segment['fact'] ? '<span class="cp-sv-booking-lede__fact">' . esc_html( $segment['text'] ) . '</span>' : esc_html( $segment['text'] );
	}
	return $html . '</button>';
}

/**
 * The lede as it was: the sentence as markup and as plain text.
 *
 * @param string $date_fmt     Localized date, or '-' / empty.
 * @param int    $duration_min Duration in minutes.
 * @param string $location     Location text, or '-' / empty.
 * @return array{html:string,plain:string,empty:bool}
 */
function mankai_portal_session_booking_lede_copy( $date_fmt, $duration_min, $location ) {
	$data  = mankai_portal_session_booking_lede_data( $date_fmt, $duration_min, $location );
	$html  = '';
	$plain = '';
	foreach ( $data['segments'] as $segment ) {
		$html  .= $segment['fact'] ? '<span class="cp-sv-booking-lede__fact">' . esc_html( $segment['text'] ) . '</span>' : esc_html( $segment['text'] );
		$plain .= $segment['text'];
	}
	return array(
		'html'  => $html,
		'plain' => trim( $plain ),
		'empty' => $data['empty'],
	);
}
