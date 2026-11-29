<?php
/**
 * The phone calendar's blocked time: what a blocked row in the day pop-up says about itself and what
 * deleting it takes away. Blocks are made by the Block off time sheet (partials/calendar/sheet-block-time.php)
 * and removed by the desktop's wp_ajax_mankai_cal_delete_blocked handler, which the pop-up's Delete button calls
 * (assets/js/mobile/calendar.js).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A calendar date as the pop-up writes it, like "Oct 5".
 *
 * @param string $ymd Y-m-d.
 * @return string The date, or $ymd as it came when it is not a date.
 */
function mankai_mobile_calendar_short_date( $ymd ) {
	$ymd = (string) $ymd;
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) ) {
		return $ymd;
	}
	try {
		$noon = new DateTimeImmutable( $ymd . ' 12:00:00', wp_timezone() );
	} catch ( Exception $e ) {
		return $ymd;
	}
	return mankai_portal_client_date( 'short', $noon->getTimestamp() );
}

/**
 * What a blocked row says about its block, and what the Delete button asks before removing it.
 *
 * A block is one row in the database whatever it covers, so deleting it from any of its days removes all of
 * it: every day of a span, every week of a weekly block. The question says so.
 *
 * @param array<string, mixed> $ev Blocked event from mankai_cal_get_all_events() (one day's copy of it).
 * @return array{id:int,title:string,note:string,confirm:string} The block's id, its name, a line about its span or repeat ('' for a single day), and the question.
 */
function mankai_mobile_calendar_block_fields( array $ev ) {
	$title = trim( (string) ( $ev['title'] ?? '' ) );
	$title = '' !== $title ? $title : __( 'Blocked', 'mankai-crm' );
	$first = (string) ( $ev['date'] ?? '' );
	$last  = (string) ( $ev['end_date'] ?? '' );
	$note  = '';
	if ( ! empty( $ev['is_recurring'] ) ) {
		$until = (string) ( $ev['repeat_until'] ?? '' );
		$note  = '' !== $until
			/* translators: %s: the last date of a weekly block, like "Dec 1". */
			? sprintf( __( 'Every week until %s', 'mankai-crm' ), mankai_mobile_calendar_short_date( $until ) )
			: __( 'Every week', 'mankai-crm' );
		/* translators: %s: the name of the blocked time. */
		$confirm = sprintf( __( 'Remove "%s"? It repeats every week, so every week of it is removed and those times open up for bookings again.', 'mankai-crm' ), $title );
	} elseif ( $last > $first && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $first ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $last ) ) {
		/* translators: 1: first date of a blocked span, 2: last date, like "Oct 5" and "Oct 7". */
		$note = sprintf( _x( '%1$s to %2$s', 'a range from a start to an end', 'mankai-crm' ), mankai_mobile_calendar_short_date( $first ), mankai_mobile_calendar_short_date( $last ) );
		/* translators: 1: the name of the blocked time, 2: its first date, 3: its last date. */
		$confirm = sprintf( __( 'Remove "%1$s" (%2$s to %3$s)? All of those days open up for bookings again.', 'mankai-crm' ), $title, mankai_mobile_calendar_short_date( $first ), mankai_mobile_calendar_short_date( $last ) );
	} else {
		/* translators: %s: the name of the blocked time. */
		$confirm = sprintf( __( 'Remove "%s"? That time opens up for bookings again.', 'mankai-crm' ), $title );
	}
	return array(
		'id'      => absint( $ev['id'] ?? 0 ),
		'title'   => $title,
		'note'    => $note,
		'confirm' => $confirm,
	);
}
