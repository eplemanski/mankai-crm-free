<?php
/**
 * The phone calendar's month grid: what each day tile shows (its sessions, its blocked time, and whether
 * the studio is closed that weekday), worked out from the month's events. The page is
 * src/mobile/partials/calendar/index.php, its tiles src/mobile/partials/calendar/day-tile.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Black or white, whichever reads better on a chip colour.
 *
 * @param string $hex Colour, #rgb or #rrggbb.
 * @return string '#ffffff' or '#111827'.
 */
function mankai_mobile_calendar_ink( $hex ) {
	$hex = ltrim( (string) $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	if ( ! preg_match( '/^[0-9a-f]{6}$/i', $hex ) ) {
		return '#ffffff';
	}
	$lum = 0.0;
	foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
		$c    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
		$lum += $weight * ( $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ) );
	}
	// WCAG contrast: 1.05 / ( lum + 0.05 ) against white, ( lum + 0.05 ) / 0.0592 against the dark ink (#111827).
	return ( 1.05 / ( $lum + 0.05 ) ) >= ( ( $lum + 0.05 ) / 0.0592 ) ? '#ffffff' : '#111827';
}

/**
 * Weekdays the studio is closed: the ones with no available hours, once any hours are saved.
 *
 * Reads the way the desktop month grid does (assets/js/cp-cal-month-grid.js): with no hours saved nothing is closed.
 *
 * @param array<int, array<string, mixed>> $availability Rows from mankai_cal_get_availability().
 * @return string[] Lowercase weekday names, like 'sunday'.
 */
function mankai_mobile_calendar_closed_weekdays( array $availability ) {
	if ( ! $availability ) {
		return array();
	}
	$open = array();
	foreach ( $availability as $row ) {
		if ( is_array( $row ) && ! empty( $row['is_available'] ) ) {
			$open[] = strtolower( (string) ( $row['day_of_week'] ?? '' ) );
		}
	}
	return array_values( array_diff( array( 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday' ), $open ) );
}

/**
 * One event as a mark on a day tile: a coloured chip for a session or appointment, a grey one for blocked time.
 *
 * @param array<string, mixed> $ev Event from mankai_cal_get_all_events() (a blocked one is one day's copy of it).
 * @return array{kind:string,label:string,color:string,ink:string}
 */
function mankai_mobile_calendar_tile_mark( array $ev ) {
	if ( 'blocked' === ( $ev['type'] ?? '' ) ) {
		$label = trim( (string) ( $ev['title'] ?? '' ) );
		return array(
			'kind'  => 'block',
			'label' => '' !== $label ? $label : __( 'Blocked', 'mankai-crm' ),
			'color' => '',
			'ink'   => '',
		);
	}
	$label = trim( (string) ( $ev['client_name'] ?? '' ) );
	if ( '' === $label ) {
		$label = trim( (string) ( $ev['title'] ?? '' ) );
	}
	$color = sanitize_hex_color( (string) ( $ev['color'] ?? '' ) );
	$color = $color ? $color : '#2563eb';
	return array(
		'kind'  => 'session',
		'label' => $label,
		'color' => $color,
		'ink'   => mankai_mobile_calendar_ink( $color ),
	);
}

/**
 * What every tile of the month grid shows. Sessions and appointments come first, in time order, then the
 * blocked time; a day blocked all day is marked so its tile reads as unavailable, like a closed one.
 *
 * @param array<string, array<int, array<string, mixed>>> $by_day       Events by Y-m-d in time order (mankai_mobile_calendar_group_events_by_day()).
 * @param array<int, array<string, mixed>>                $month_grid   Grid cells: ymd and other_month.
 * @param array<int, array<string, mixed>>                $availability Weekly hours (mankai_cal_get_availability()).
 * @return array<string, array{marks:array<int, array<string, string>>,sessions:int,blocks:int,blocked_all_day:bool,closed:bool}> By Y-m-d.
 */
function mankai_mobile_calendar_month_tiles( array $by_day, array $month_grid, array $availability ) {
	$closed_days = mankai_mobile_calendar_closed_weekdays( $availability );
	$tiles       = array();
	foreach ( $month_grid as $cell ) {
		$ymd = (string) ( $cell['ymd'] ?? '' );
		if ( '' === $ymd ) {
			continue;
		}
		$sessions = array();
		$blocks   = array();
		$all_day  = false;
		foreach ( (array) ( $by_day[ $ymd ] ?? array() ) as $ev ) {
			if ( ! is_array( $ev ) ) {
				continue;
			}
			if ( 'blocked' === ( $ev['type'] ?? '' ) ) {
				$blocks[] = mankai_mobile_calendar_tile_mark( $ev );
				$all_day  = $all_day || ! empty( $ev['all_day'] );
			} else {
				$sessions[] = mankai_mobile_calendar_tile_mark( $ev );
			}
		}
		$weekday       = strtolower( gmdate( 'l', (int) strtotime( $ymd . ' 12:00:00 UTC' ) ) );
		$tiles[ $ymd ] = array(
			'marks'           => array_merge( $sessions, $blocks ),
			'sessions'        => count( $sessions ),
			'blocks'          => count( $blocks ),
			'blocked_all_day' => $all_day,
			'closed'          => empty( $cell['other_month'] ) && in_array( $weekday, $closed_days, true ),
		);
	}
	return $tiles;
}

/**
 * A day tile read out loud: the date, then what is on it.
 *
 * @param string               $date_label The day, like "October 4, 2026".
 * @param array<string, mixed> $tile       One entry of mankai_mobile_calendar_month_tiles().
 * @return string
 */
function mankai_mobile_calendar_tile_label( $date_label, array $tile ) {
	$parts    = array( (string) $date_label );
	$sessions = (int) ( $tile['sessions'] ?? 0 );
	$blocks   = (int) ( $tile['blocks'] ?? 0 );
	if ( $sessions ) {
		/* translators: %d: how many sessions are on that day. */
		$parts[] = sprintf( _n( '%d session', '%d sessions', $sessions, 'mankai-crm' ), $sessions );
	}
	if ( $blocks ) {
		/* translators: %d: how many blocked times are on that day. */
		$parts[] = sprintf( _n( '%d blocked time', '%d blocked times', $blocks, 'mankai-crm' ), $blocks );
	}
	if ( ! empty( $tile['closed'] ) ) {
		$parts[] = _x( 'Closed', 'calendar: a day with no bookable hours', 'mankai-crm' );
	}
	return implode( ', ', $parts );
}

/**
 * The months either side of the one on screen with their names, for the page title: a swipe has to show
 * the new month's name at once, before that month's days have arrived. Full and short, like "October 2026"
 * and "Oct 2026" (the short one is for when the Today pill needs the room).
 *
 * @param string $ym   The month on screen, Y-m.
 * @param int    $span How many months to give either side.
 * @return array<string, array{0:string,1:string}> Y-m => full name, short name. Empty when $ym is not a month.
 */
function mankai_mobile_calendar_month_labels( $ym, $span = 12 ) {
	if ( ! preg_match( '/^\d{4}-\d{2}$/', (string) $ym ) ) {
		return array();
	}
	try {
		$base = new DateTimeImmutable( $ym . '-01 12:00:00', wp_timezone() );
	} catch ( Exception $e ) {
		return array();
	}
	$labels = array();
	for ( $i = -$span; $i <= $span; $i++ ) {
		$month                             = $base->modify( sprintf( '%+d months', $i ) );
		$labels[ $month->format( 'Y-m' ) ] = array(
			mankai_portal_client_date( 'month_year', $month->getTimestamp() ),
			mankai_portal_client_date( 'month_abbr_year', $month->getTimestamp() ),
		);
	}
	return $labels;
}

/**
 * Which weekdays the studio is closed, as day numbers (0 is Sunday), read off a month's tiles. A month
 * has every weekday at least four times, so its tiles say it all. The page's script draws the days of a
 * month that has not arrived yet with these days gray.
 *
 * @param array<string, array<string, mixed>> $tiles Entries of mankai_mobile_calendar_month_tiles(), by Y-m-d.
 * @return int[] Ascending day numbers.
 */
function mankai_mobile_calendar_closed_weekday_indexes( array $tiles ) {
	$days = array();
	foreach ( $tiles as $ymd => $tile ) {
		if ( ! empty( $tile['closed'] ) ) {
			$days[ (int) gmdate( 'w', (int) strtotime( $ymd . ' 12:00:00 UTC' ) ) ] = true;
		}
	}
	$days = array_keys( $days );
	sort( $days );
	return $days;
}

/**
 * The month's day data as the JSON the page's script and ajax-nav.js read from #cpm-cal-data. The rows are
 * markup with quotes in it: esc_html() would turn those into entities that read back as raw quotes inside the
 * JSON strings, so the HEX flags leave no character that needs escaping instead.
 *
 * @param array<string, array<int, string>> $day_events  Each day's rows as markup, by Y-m-d.
 * @param array<string, string>             $day_labels  Each day's heading, by Y-m-d.
 * @param array<string, string>             $date_labels Each day's date, by Y-m-d.
 * @return string JSON, safe inside an element.
 */
function mankai_mobile_calendar_data_json( array $day_events, array $day_labels, array $date_labels ) {
	return (string) wp_json_encode(
		mankai_mobile_calendar_data( $day_events, $day_labels, $date_labels ),
		JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
	);
}

/**
 * The month's day data, as the array that mankai_mobile_calendar_data_json() encodes.
 *
 * @param array<string, array<int, string>> $day_events  Each day's rows as markup, by Y-m-d.
 * @param array<string, string>             $day_labels  Each day's heading, by Y-m-d.
 * @param array<string, string>             $date_labels Each day's date, by Y-m-d.
 * @return array<string, mixed>
 */
function mankai_mobile_calendar_data( array $day_events, array $day_labels, array $date_labels ) {
	return array(
		'dayEvents'  => $day_events,
		'dayLabels'  => $day_labels,
		'dateLabels' => $date_labels,
	);
}

/**
 * The short weekday and month names the phone's day pickers show, in the language of the page.
 *
 * @return array{dayNames:string[],monthNames:string[],weekStart:int,clock24:bool} Weekdays from Sunday, months from January, the day a week starts on (0 is Sunday) and whether times are on a 24-hour clock.
 */
function mankai_mobile_short_date_names() {
	global $wp_locale;
	$days   = array();
	$months = array();
	for ( $i = 0; $i < 7; $i++ ) {
		$days[] = $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $i ) );
	}
	for ( $m = 1; $m <= 12; $m++ ) {
		$months[] = $wp_locale->get_month_abbrev( $wp_locale->get_month( $m ) );
	}
	return array(
		'dayNames'   => $days,
		'monthNames' => $months,
		'weekStart'  => mankai_cal_week_start(),
		'clock24'    => mankai_cal_clock_is_24_hour(),
	);
}
