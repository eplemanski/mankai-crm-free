<?php
/**
 * Pure calendar event-merge and blocked-time expansion helpers (Prompt 12).
 *
 * Session and lead rows are different CPTs / ids, so a union cannot emit the
 * same photographer session twice. Until Prompt 14 writes migrated_from_lead_id,
 * leftover dated leads are included as-is.
 *
 * Blocked-time rows are stored once and expanded at read time. Rendering,
 * conflict detection and booking occupancy all read them through the helpers
 * below so a weekly rule cannot mean three different things in three places.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Drop lead calendar rows that already have a session pointer.
 *
 * @param array<int, array<string, mixed>> $lead_events       Lead events (id = lead post ID).
 * @param array<int, int>                  $migrated_lead_ids Lead IDs already copied to a session.
 * @return array<int, array<string, mixed>>
 */
function mankai_cal_filter_unmigrated_lead_events( array $lead_events, array $migrated_lead_ids ) {
	if ( empty( $lead_events ) ) {
		return array();
	}
	$skip = array();
	foreach ( $migrated_lead_ids as $lid ) {
		$lid = absint( $lid );
		if ( $lid > 0 ) {
			$skip[ $lid ] = true;
		}
	}
	if ( empty( $skip ) ) {
		return array_values( $lead_events );
	}
	$out = array();
	foreach ( $lead_events as $ev ) {
		if ( ! is_array( $ev ) ) {
			continue;
		}
		$id = absint( $ev['id'] ?? 0 );
		if ( $id && isset( $skip[ $id ] ) ) {
			continue;
		}
		$out[] = $ev;
	}
	return $out;
}

/**
 * Union session events, leftover lead appointments, and extra rows (blocked time).
 *
 * @param array<int, array<string, mixed>> $session_events    Session events.
 * @param array<int, array<string, mixed>> $lead_events       Lead events.
 * @param array<int, array<string, mixed>> $extra_events      Blocked-time rows etc.
 * @param array<int, int>                  $migrated_lead_ids Lead IDs to omit from $lead_events.
 * @return array<int, array<string, mixed>>
 */
function mankai_cal_union_session_and_lead_events( array $session_events, array $lead_events, array $extra_events = array(), array $migrated_lead_ids = array() ) {
	$leads = mankai_cal_filter_unmigrated_lead_events( $lead_events, $migrated_lead_ids );
	return array_merge( array_values( $session_events ), $leads, array_values( $extra_events ) );
}

/**
 * Checks whether a value is a well-formed, non-zero Y-m-d date.
 *
 * @param mixed $date Raw value.
 * @return bool True for a well-formed, non-zero Y-m-d.
 */
function mankai_cal_is_civil_ymd( $date ) {
	$date = trim( (string) $date );
	return '0000-00-00' !== $date && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date );
}

/**
 * Weekday name for a civil date. A Y-m-d names the same weekday everywhere,
 * so this is deliberately timezone-free.
 *
 * @param mixed $date Y-m-d.
 * @return string monday..sunday, or '' when unparsable.
 */
function mankai_cal_weekday_name_for_date( $date ) {
	if ( ! mankai_cal_is_civil_ymd( $date ) ) {
		return '';
	}
	try {
		$dt = new DateTimeImmutable( trim( (string) $date ) . ' 00:00:00', new DateTimeZone( 'UTC' ) );
	} catch ( Exception $e ) {
		return '';
	}
	return strtolower( $dt->format( 'l' ) );
}

/**
 * Checks whether a blocked-time row repeats.
 *
 * @param array<string, mixed> $row Blocked-time row.
 */
function mankai_cal_blocked_row_is_recurring( array $row ) {
	return ! empty( $row['is_recurring'] );
}

/**
 * Weekday a weekly blocked row lands on.
 *
 * Falls back to the weekday of its own start_date: repeat_weekday is derived on
 * save, so the fallback only matters for a row written by an older build.
 *
 * @param array<string, mixed> $row Blocked-time row.
 * @return string monday..sunday, or ''.
 */
function mankai_cal_blocked_row_weekday( array $row ) {
	$dow = preg_replace( '/[^a-z]/', '', strtolower( (string) ( $row['repeat_weekday'] ?? '' ) ) );
	if ( in_array( $dow, array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ), true ) ) {
		return $dow;
	}
	return mankai_cal_weekday_name_for_date( $row['start_date'] ?? '' );
}

/**
 * Last civil date a weekly blocked row may land on.
 *
 * @param array<string, mixed> $row Blocked-time row.
 * @return string Y-m-d, or '' for open ended.
 */
function mankai_cal_blocked_row_repeat_until( array $row ) {
	$until = trim( (string) ( $row['repeat_until'] ?? '' ) );
	return mankai_cal_is_civil_ymd( $until ) ? $until : '';
}

/**
 * Whether a blocked-time row occupies a civil date.
 *
 * A one-off row covers its stored start_date..end_date span. A weekly row
 * covers every matching weekday from start_date on, stopping after
 * repeat_until when one was set.
 *
 * @param array<string, mixed> $row  Blocked-time row.
 * @param mixed                $date Y-m-d.
 */
function mankai_cal_blocked_row_covers_date( array $row, $date ) {
	if ( ! mankai_cal_is_civil_ymd( $date ) ) {
		return false;
	}
	$date  = trim( (string) $date );
	$start = trim( (string) ( $row['start_date'] ?? '' ) );
	if ( ! mankai_cal_is_civil_ymd( $start ) || $date < $start ) {
		return false;
	}
	if ( ! mankai_cal_blocked_row_is_recurring( $row ) ) {
		$end = trim( (string) ( $row['end_date'] ?? '' ) );
		if ( ! mankai_cal_is_civil_ymd( $end ) ) {
			$end = $start;
		}
		return $date <= $end;
	}
	$until = mankai_cal_blocked_row_repeat_until( $row );
	if ( '' !== $until && $date > $until ) {
		return false;
	}
	$dow = mankai_cal_blocked_row_weekday( $row );
	return '' !== $dow && $dow === mankai_cal_weekday_name_for_date( $date );
}

/**
 * Civil dates a blocked-time row occupies inside a window.
 *
 * The window is what bounds the walk: an open-ended weekly rule has no stored
 * end of its own, so without a range end there is nothing to stop at and the
 * row expands to nothing rather than guessing a horizon.
 *
 * @param array<string, mixed> $row         Blocked-time row.
 * @param mixed                $range_start Y-m-d window start, or ''.
 * @param mixed                $range_end   Y-m-d window end, or ''.
 * @return list<string> Y-m-d, ascending.
 */
function mankai_cal_expand_blocked_row_dates( array $row, $range_start = '', $range_end = '' ) {
	$start = trim( (string) ( $row['start_date'] ?? '' ) );
	if ( ! mankai_cal_is_civil_ymd( $start ) ) {
		return array();
	}
	$recurring = mankai_cal_blocked_row_is_recurring( $row );

	$from = $start;
	if ( mankai_cal_is_civil_ymd( $range_start ) && trim( (string) $range_start ) > $from ) {
		$from = trim( (string) $range_start );
	}

	if ( $recurring ) {
		$to = mankai_cal_blocked_row_repeat_until( $row );
	} else {
		$to = trim( (string) ( $row['end_date'] ?? '' ) );
		if ( ! mankai_cal_is_civil_ymd( $to ) ) {
			$to = $start;
		}
	}
	if ( mankai_cal_is_civil_ymd( $range_end ) ) {
		$range_end = trim( (string) $range_end );
		if ( '' === $to || $range_end < $to ) {
			$to = $range_end;
		}
	}
	if ( '' === $to || $to < $from ) {
		return array();
	}

	try {
		$cur  = new DateTimeImmutable( $from . ' 00:00:00', new DateTimeZone( 'UTC' ) );
		$last = new DateTimeImmutable( $to . ' 00:00:00', new DateTimeZone( 'UTC' ) );
	} catch ( Exception $e ) {
		return array();
	}
	$dow = $recurring ? mankai_cal_blocked_row_weekday( $row ) : '';
	if ( $recurring && '' === $dow ) {
		return array();
	}
	$out = array();
	while ( $cur <= $last ) {
		if ( ! $recurring || strtolower( $cur->format( 'l' ) ) === $dow ) {
			$out[] = $cur->format( 'Y-m-d' );
		}
		$cur = $cur->modify( '+1 day' );
	}
	return $out;
}
