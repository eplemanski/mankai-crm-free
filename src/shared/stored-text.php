<?php
/**
 * English text a writer stored in the database, shown in the reader's language.
 *
 * Some words are written when something happens ("Paid to Processing", "Task sent: Bring a blanket") and shown later
 * as stored. The stored text stays as it is. Where it is shown, it is matched against the formats the writers use
 * (English format => its translation, written as literals so the translation tools see them), the arguments are put
 * back, and a status word among them is read through the plugin's own label function. A text no format matches comes
 * back unchanged.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The regular expression a stored text made from an English format matches, and which argument each capture is.
 *
 * @param string $format English format ("Task sent: %s", "%1$s to %2$s").
 * @return array{0:string,1:int[]} Pattern, and for each capture the number of the argument it fills (1-based).
 */
function mankai_stored_text_pattern( $format ) {
	$parts   = preg_split( '/(%%|%(?:\d+\$)?[sd])/', (string) $format, -1, PREG_SPLIT_DELIM_CAPTURE );
	$pattern = '';
	$order   = array();
	$next    = 1;
	foreach ( (array) $parts as $part ) {
		if ( '%%' === $part ) {
			$pattern .= '%';
		} elseif ( 1 === preg_match( '/^%(?:(\d+)\$)?([sd])$/', $part, $m ) ) {
			$order[]  = '' !== $m[1] ? (int) $m[1] : $next++;
			$pattern .= 'd' === $m[2] ? '(\d+)' : '(.+?)';
		} else {
			$pattern .= preg_quote( $part, '/' );
		}
	}
	return array( '/^' . $pattern . '$/su', $order );
}

/**
 * A stored text read through a list of formats.
 *
 * @param string                                 $text    The stored text.
 * @param array<string,array{0:string,1?:array}> $formats English format => array( its translation, which kind of word
 *                                                        each argument is: number => kind, see mankai_stored_text_word() ).
 * @return string The translated text, or '' when no format matches.
 */
function mankai_stored_text_translate( $text, array $formats ) {
	$text = (string) $text;
	if ( '' === trim( $text ) ) {
		return '';
	}
	if ( isset( $formats[ $text ] ) ) {
		return $formats[ $text ][0] instanceof Closure ? (string) $formats[ $text ][0]() : (string) $formats[ $text ][0];
	}
	foreach ( $formats as $english => $entry ) {
		if ( false === strpos( $english, '%' ) ) {
			continue;
		}
		list( $pattern, $order ) = mankai_stored_text_pattern( $english );
		if ( 1 !== preg_match( $pattern, $text, $m ) ) {
			continue;
		}
		$args = array();
		foreach ( $order as $at => $number ) {
			$value           = (string) $m[ $at + 1 ];
			$kind            = $entry[1][ $number ] ?? '';
			$args[ $number ] = mankai_stored_text_argument( $kind, $value );
		}
		ksort( $args );
		return $entry[0] instanceof Closure ? (string) call_user_func_array( $entry[0], array_values( $args ) ) : vsprintf( (string) $entry[0], array_values( $args ) );
	}
	return '';
}

/**
 * One argument put back: as it was, through a function, or as a status word.
 *
 * @param string|Closure $kind  '' for as it was, a Closure that takes the value, or a kind of word (mankai_stored_text_word()).
 * @param string         $value The captured text.
 * @return string
 */
function mankai_stored_text_argument( $kind, $value ) {
	if ( $kind instanceof Closure ) {
		return (string) $kind( $value );
	}
	return '' !== (string) $kind ? mankai_stored_text_word( (string) $kind, $value ) : $value;
}

/**
 * The slug of a status word that was stored as its English label.
 *
 * @param string $kind  session_status, appointment_status, print_status, action_status or card_state.
 * @param string $value The stored English word ("Shoot completed").
 * @return string The slug, or '' when it is none of the known ones.
 */
function mankai_stored_text_word_slug( $kind, $value ) {
	if ( ! function_exists( 'mankai_i18n_in_english' ) ) {
		return '';
	}
	$english = mankai_i18n_in_english(
		static function () use ( $kind ) {
			return mankai_stored_text_word_options( $kind );
		}
	);
	$slug    = array_search( $value, $english, true );
	return false === $slug ? '' : (string) $slug;
}

/**
 * A word that was stored as its English label, in the language in force.
 *
 * @param string $kind  session_status, appointment_status, print_status, action_status or card_state.
 * @param string $value The stored English word ("Shoot completed").
 * @return string The label now, or the word as it was when it is none of the known ones.
 */
function mankai_stored_text_word( $kind, $value ) {
	$slug = mankai_stored_text_word_slug( $kind, $value );
	$now  = '' === $slug ? array() : mankai_stored_text_word_options( $kind );
	return isset( $now[ $slug ] ) ? (string) $now[ $slug ] : $value;
}

/**
 * The labels of one kind of word, by slug, in the language in force.
 *
 * @param string $kind session_status, appointment_status, print_status, action_status, card_state or card_title.
 * @return array<string,string>
 */
function mankai_stored_text_word_options( $kind ) {
	switch ( $kind ) {
		case 'session_status':
			return function_exists( 'mankai_get_session_status_options' ) ? array_map( 'strval', (array) mankai_get_session_status_options() ) : array();
		case 'appointment_status':
			return function_exists( 'mankai_get_appointment_status_options' ) ? array_map( 'strval', (array) mankai_get_appointment_status_options() ) : array();
		case 'print_status':
			$out = array();
			foreach ( array( 'pending', 'paid', 'processing', 'printing', 'ready_to_ship', 'pickup', 'shipped', 'delivered', 'cancelled' ) as $slug ) {
				$out[ $slug ] = function_exists( 'mankai_get_print_order_status_label' ) ? (string) mankai_get_print_order_status_label( $slug ) : '';
			}
			return array_filter( $out );
		case 'action_status':
			return array(
				'pending'     => __( 'Pending', 'mankai-crm' ),
				'in_progress' => __( 'In progress', 'mankai-crm' ),
				'completed'   => __( 'Completed', 'mankai-crm' ),
				'archived'    => __( 'Archived', 'mankai-crm' ),
				'cancelled'   => __( 'Cancelled', 'mankai-crm' ),
				'reopened'    => __( 'Reopened', 'mankai-crm' ),
			);
		case 'card_state':
			return mankai_stored_text_card_states();
		case 'card_title':
			return mankai_stored_text_card_titles();
	}
	return array();
}

/**
 * The titles the plugin gives a task card of each kind when it makes one ("Select photos", "Sign contract"): the
 * card's own button words (mankai_conv_card_cta_label()), by kind. A task the studio titled itself is none of these.
 *
 * @return array<string,string>
 */
function mankai_stored_text_card_titles() {
	if ( ! function_exists( 'mankai_conv_card_cta_label' ) ) {
		return array();
	}
	$out = array();
	foreach ( array( 'sign_contract', 'approve_quote', 'pay_invoice', 'pay_retainer', 'pay_balance', 'complete_questionnaire', 'choose_date', 'finish_booking', 'select_photos' ) as $type ) {
		$out[ $type ] = (string) mankai_conv_card_cta_label( array( 'action_type' => $type ) );
	}
	return $out;
}

/**
 * The words a task card's state goes by, as mankai_conv_card_state_label() gives them, by a key that tells them apart.
 *
 * @return array<string,string>
 */
function mankai_stored_text_card_states() {
	if ( ! function_exists( 'mankai_conv_card_state_label' ) ) {
		return array();
	}
	$out = array();
	foreach ( array( 'completed', 'pending', 'viewed', 'in_progress', 'expired', 'cancelled', 'superseded' ) as $state ) {
		foreach ( array( '', 'sign_contract', 'approve_quote', 'pay_invoice' ) as $action ) {
			$out[ $state . '|' . $action ] = (string) mankai_conv_card_state_label( $state, $action );
		}
	}
	return $out;
}
