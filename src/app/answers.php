<?php
/**
 * The parts of an answer: one operation's result, a refusal with its code and translated message, and a date or an
 * amount of money as { raw, text }, where text comes from the plugin's own formatters and raw is for sorting. The
 * browser never formats either.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every code a refusal may carry, with the message it shows when the operation gives none.
 *
 * @return array<string,string> Code => display-ready message.
 */
function mankai_app_error_messages() {
	return array(
		'signed_out'  => __( 'You are signed out. Sign in again to carry on.', 'mankai-crm' ),
		'bad_nonce'   => __( 'This page has been open a long time. Reload it to carry on.', 'mankai-crm' ),
		'stale_build' => __( 'Mankai was updated. Reload this page to carry on.', 'mankai-crm' ),
		'forbidden'   => __( 'You are not allowed to do that.', 'mankai-crm' ),
		'not_found'   => __( 'That item is not there any more.', 'mankai-crm' ),
		'invalid'     => __( 'Check the highlighted fields.', 'mankai-crm' ),
		'conflict'    => __( 'This changed while you were working on it. Reload to see the latest.', 'mankai-crm' ),
		'unknown_op'  => __( 'That request is not one this page knows.', 'mankai-crm' ),
		'too_many'    => __( 'Too many requests at once.', 'mankai-crm' ),
		'in_progress' => __( 'This change is still being saved. Try again in a moment.', 'mankai-crm' ),
		'skipped'     => __( 'Not done, because the change before it failed.', 'mankai-crm' ),
		'server'      => __( 'Something went wrong. Try again.', 'mankai-crm' ),
	);
}

/**
 * A refusal: `{ ok: false, error: { code, message[, fields] } }`.
 *
 * @param string               $code    One of mankai_app_error_messages()'s codes; any other is `server`.
 * @param string               $message Display-ready message; the code's own when empty.
 * @param array<string,string> $fields  Field name => message, for `invalid`.
 * @param array<string,mixed>  $extra   For `conflict`: `current`, the record as it now is (its shape).
 * @return array{ok:false,error:array<string,mixed>}
 */
function mankai_app_fail( $code, $message = '', array $fields = array(), array $extra = array() ) {
	$messages = mankai_app_error_messages();
	$code     = isset( $messages[ $code ] ) ? (string) $code : 'server';
	$error    = array(
		'code'    => $code,
		'message' => '' !== (string) $message ? (string) $message : $messages[ $code ],
	);
	if ( 'invalid' === $code ) {
		// An object in JSON even when no single field is to blame.
		$error['fields'] = $fields ? array_map( 'strval', $fields ) : new stdClass();
	}
	if ( 'conflict' === $code && array_key_exists( 'current', $extra ) ) {
		$error['current'] = $extra['current'];
	}
	return array(
		'ok'    => false,
		'error' => $error,
	);
}

/**
 * A result: `{ ok: true, data, meta }`.
 *
 * @param mixed               $data What the shape functions built.
 * @param array<string,mixed> $meta version, may, totals and the like.
 * @return array{ok:true,data:mixed,meta:array<string,mixed>}
 */
function mankai_app_ok( $data, array $meta = array() ) {
	return array(
		'ok'   => true,
		'data' => $data,
		'meta' => $meta,
	);
}

/**
 * Whether a result is a refusal.
 *
 * @param mixed $result An operation's result.
 * @return bool
 */
function mankai_app_is_fail( $result ) {
	return ! is_array( $result ) || empty( $result['ok'] );
}

/**
 * A moment as { raw, text }: raw is ISO 8601 with the site's offset, text the given format (the site's date and time
 * formats by default) in the site's time zone.
 *
 * @param int    $stamp  Unix time; 0 or less for none.
 * @param string $format PHP date format; the site's date and time formats when empty.
 * @return array{raw:string,text:string}
 */
function mankai_app_date( $stamp, $format = '' ) {
	$stamp = (int) $stamp;
	if ( $stamp < 1 ) {
		return array(
			'raw'  => '',
			'text' => '',
		);
	}
	if ( '' === (string) $format ) {
		$format = (string) get_option( 'date_format', 'F j, Y' ) . ' ' . (string) get_option( 'time_format', 'g:i a' );
	}
	return array(
		'raw'  => (string) wp_date( 'c', $stamp ),
		'text' => (string) wp_date( (string) $format, $stamp ),
	);
}

/**
 * A relative moment ("3 hours ago"): the moment, with `relative: true` so the screen asks again for it when it shows
 * it from memory.
 *
 * @param int    $stamp Unix time.
 * @param string $text  The words, from the plugin's own helper.
 * @return array{raw:string,text:string,relative:bool}
 */
function mankai_app_relative( $stamp, $text ) {
	return array(
		'raw'      => mankai_app_date( $stamp )['raw'],
		'text'     => (string) $text,
		'relative' => true,
	);
}

/**
 * A calendar day (a due date, a session day) as { raw: YYYY-MM-DD, text }.
 *
 * @param string $ymd    The day.
 * @param string $format PHP date format; the site's date format when empty.
 * @return array{raw:string,text:string}
 */
function mankai_app_day( $ymd, $format = '' ) {
	$ymd = (string) $ymd;
	$day = 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) ? date_create_immutable( $ymd . ' 12:00:00', wp_timezone() ) : false;
	if ( ! $day || $day->format( 'Y-m-d' ) !== $ymd ) {
		return array(
			'raw'  => '',
			'text' => '',
		);
	}
	return array(
		'raw'  => $ymd,
		'text' => (string) wp_date( '' !== (string) $format ? (string) $format : (string) get_option( 'date_format', 'F j, Y' ), $day->getTimestamp() ),
	);
}

/**
 * An amount of money as { raw, currency, text }: raw in the currency's minor units (cents), an integer; text from
 * the plugin's money formatter.
 *
 * @param float|int|string $amount   Amount in major units, as the plugin stores it.
 * @param string           $currency ISO code; the studio's default when empty.
 * @return array{raw:int,currency:string,text:string}
 */
function mankai_app_money( $amount, $currency = '' ) {
	$currency = strtoupper( (string) $currency );
	if ( '' === $currency && function_exists( 'mankai_portal_get_default_currency' ) ) {
		$currency = strtoupper( (string) mankai_portal_get_default_currency() );
	}
	$places = function_exists( 'mankai_portal_money_decimals' ) ? (int) mankai_portal_money_decimals( $currency ) : 2;
	$major  = round( (float) $amount, $places );
	return array(
		'raw'      => (int) round( $major * ( 10 ** $places ) ),
		'currency' => $currency,
		'text'     => function_exists( 'mankai_portal_format_money_plain' ) ? (string) mankai_portal_format_money_plain( $major, $currency ) : number_format( $major, $places ),
	);
}

/**
 * The translated forms of a string the browser counts itself (selected rows), for tn(): every plural form the
 * site's language has, in its order. The page sends the language's Plural-Forms expression beside them
 * (mankai_app_plural_rule()).
 *
 * @param string $single Singular, as in _n().
 * @param string $plural Plural, as in _n().
 * @return string[]
 */
function mankai_app_forms( $single, $plural ) {
	$forms = array( (string) $single, (string) $plural );
	if ( function_exists( 'get_translations_for_domain' ) && class_exists( 'Translation_Entry' ) ) {
		$entry = new Translation_Entry(
			array(
				'singular' => (string) $single,
				'plural'   => (string) $plural,
			)
		);
		$found = get_translations_for_domain( 'mankai-crm' )->translate_entry( $entry );
		if ( $found && ! empty( $found->translations ) ) {
			$forms = array_map( 'strval', $found->translations );
		}
	}
	return $forms;
}

/**
 * The site language's plural rule, as its Plural-Forms header writes it (English's when none is loaded).
 *
 * @return string
 */
function mankai_app_plural_rule() {
	$rule = '';
	if ( function_exists( 'get_translations_for_domain' ) ) {
		$translations = get_translations_for_domain( 'mankai-crm' );
		$rule         = method_exists( $translations, 'get_header' ) ? (string) $translations->get_header( 'Plural-Forms' ) : '';
	}
	return '' !== $rule ? $rule : 'nplurals=2; plural=(n != 1);';
}
