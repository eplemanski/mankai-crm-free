<?php
/**
 * What the booking and session emails print about a session: its name, its type's name, and its date
 * and start time in the site's own formats.
 *
 * The booking confirmation (mankai_bf_send_confirmation_email()) and the session status, reschedule and
 * cancel emails (mankai-crm-email-events.php) read them here, so a start time reads "3:30 pm" on a site
 * set to that format instead of the stored "15:30". Names are plain text (mankai_mail_plain_text()): an
 * "&" a client's title was saved with reaches the subject as itself, not as "&amp;".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/core/mail-text.php';

/**
 * A stored session date and start time as the site writes them, in its own date and time formats
 * ("October 20, 2026" and "3:30 pm" with the WordPress defaults), with the end time after the start
 * when the length is known ("3:30 pm - 4:30 pm").
 *
 * The stored values are the studio's wall-clock date and time, so they are read in the site's time
 * zone and wp_date() prints them back in it.
 *
 * @param string $date    Stored date (Y-m-d, or Y-m-d H:i:s), or ''.
 * @param string $time    Stored start time (H:i or H:i:s), or ''.
 * @param int    $minutes Length in minutes, 0 when unknown.
 * @return array{date:string,time:string} '' for an empty part; a part that isn't a date or a clock time
 *                                        comes back as stored.
 */
function mankai_portal_session_mail_when( $date, $time = '', $minutes = 0 ) {
	$out = array(
		'date' => sanitize_text_field( (string) $date ),
		'time' => sanitize_text_field( (string) $time ),
	);
	$ymd = mankai_portal_normalize_stored_civil_ymd( $out['date'] );
	$hi  = mankai_portal_normalize_stored_civil_hi( $out['date'], $out['time'] );
	// A date on its own is read at noon, so a daylight-saving change can't move it to another day.
	$at = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', ( '' !== $ymd ? $ymd : wp_date( 'Y-m-d' ) ) . ' ' . ( '' !== $hi ? $hi : '12:00' ), wp_timezone() );
	if ( ! $at ) {
		return $out;
	}
	if ( '' !== $ymd ) {
		$out['date'] = wp_date( (string) get_option( 'date_format', 'F j, Y' ), $at->getTimestamp() );
	}
	if ( '' !== $hi ) {
		$format      = (string) get_option( 'time_format', 'g:i a' );
		$out['time'] = wp_date( $format, $at->getTimestamp() );
		if ( absint( $minutes ) > 0 ) {
			$out['time'] .= ' - ' . wp_date( $format, $at->getTimestamp() + 60 * absint( $minutes ) );
		}
	}
	return $out;
}

/**
 * What the booking and session emails print about a session or an inquiry: its name and its type's
 * name as plain text, and its date and time in the site's formats, the time running start to end when
 * its length is known (session_duration, or an inquiry's appointment_duration). An inquiry (a lead) has no
 * type of its own, and its appointment gives the date and time.
 *
 * @param int $post_id Session or lead post ID.
 * @return array{session_name:string,session_type:string,session_date:string,session_time:string}
 */
function mankai_portal_session_mail_values( $post_id ) {
	$post_id = absint( $post_id );
	$values  = array_fill_keys( array( 'session_name', 'session_type', 'session_date', 'session_time' ), '' );
	if ( ! $post_id ) {
		return $values;
	}
	// The first of the keys that holds a value.
	$meta = static function ( array $keys ) use ( $post_id ) {
		foreach ( $keys as $key ) {
			$value = trim( (string) get_post_meta( $post_id, mankai_portal_meta_key( $key ), true ) );
			if ( '' !== $value ) {
				return $value;
			}
		}
		return '';
	};

	// An inquiry's appointment; the booking form once kept its date as _mankai_bf_appt_date.
	$when = mankai_portal_session_mail_when( $meta( array( 'session_date', '_mankai_bf_appt_date', 'appointment_date' ) ), $meta( array( 'session_time', 'appointment_time' ) ), absint( $meta( array( 'session_duration', 'appointment_duration' ) ) ) );
	$type = sanitize_key( $meta( array( 'session_type' ) ) );

	// The raw title: get_the_title() would texturize " - " into "&#8211;".
	$values['session_name'] = mankai_mail_plain_text( get_post_field( 'post_title', $post_id, 'raw' ) );
	if ( '' !== $type && function_exists( 'mankai_get_session_type_label' ) ) {
		$values['session_type'] = mankai_mail_plain_text( mankai_get_session_type_label( $type ) );
	}
	$values['session_date'] = $when['date'];
	$values['session_time'] = $when['time'];
	return $values;
}
