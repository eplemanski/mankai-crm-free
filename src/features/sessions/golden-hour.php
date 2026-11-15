<?php
/**
 * Golden hour on the staff session view: whether the booked time falls in the
 * morning or evening golden hour where the session happens, shown as a row
 * under Booking details (photographer sessions only).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Golden hour for a booked session.
 *
 * @param int    $session_id       Session post ID.
 * @param string $session_date_raw Stored session_date.
 * @param string $session_time_raw Stored session_time.
 * @param int    $duration_min     Booked minutes.
 * @return array{state:string,time:string}|null State within|partial|outside and the golden hour it
 *                                              overlaps (or the day's sunrise and sunset); null when
 *                                              there is no date, place or sun data.
 */
function mankai_portal_session_golden_hour( $session_id, $session_date_raw, $session_time_raw, $duration_min ) {
	$is_photographer_portal = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
	if ( ! $is_photographer_portal
		|| ! function_exists( 'mankai_cal_resolve_session_coordinates' )
		|| ! function_exists( 'mankai_cal_get_cached_golden_hour_payload' )
		|| empty( $session_date_raw )
	) {
		return null;
	}
	$coords = mankai_cal_resolve_session_coordinates( $session_id );
	if ( ! is_array( $coords ) || ! isset( $coords['lat'], $coords['lng'] ) ) {
		return null;
	}
	$payload = mankai_cal_get_cached_golden_hour_payload( $session_date_raw, $coords['lat'], $coords['lng'] );
	if ( ! is_array( $payload ) || empty( $payload['sunrise'] ) ) {
		return null;
	}

	// WordPress forces PHP's default timezone to UTC, so a bare strtotime()
	// on the session's civil wall-clock time is off by the site's UTC offset
	// versus morning_start_ts/evening_start_ts below (real UTC instants from
	// sunrise-sunset.org). Build the instant in wp_timezone() instead — the
	// same fix calendar/domain.php:mankai_cal_session_local_bounds() uses.
	$civil_ymd     = function_exists( 'mankai_portal_normalize_stored_civil_ymd' )
		? mankai_portal_normalize_stored_civil_ymd( $session_date_raw )
		: ( preg_match( '/^(\d{4}-\d{2}-\d{2})/', (string) $session_date_raw, $ymd_m ) ? $ymd_m[1] : '' );
	$civil_hi      = function_exists( 'mankai_portal_normalize_stored_civil_hi' )
		? mankai_portal_normalize_stored_civil_hi( $session_date_raw, $session_time_raw )
		: '';
	$tz            = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	$start_dt      = ( '' !== $civil_ymd )
		? DateTimeImmutable::createFromFormat(
			'Y-m-d H:i:s',
			$civil_ymd . ' ' . ( '' !== $civil_hi ? $civil_hi : '00:00' ) . ':00',
			$tz
		)
		: false;
	$session_start = $start_dt ? $start_dt->getTimestamp() : 0;
	$session_end   = $session_start > 0 ? $session_start + ( max( 0, $duration_min ) * 60 ) : 0;

	$state = 'outside';
	$time  = '';
	if ( $session_start > 0 && $session_end >= $session_start ) {
		foreach ( array(
			array( (int) ( $payload['morning_start_ts'] ?? 0 ), (int) ( $payload['morning_end_ts'] ?? 0 ), (string) ( $payload['golden_hour_morning'] ?? '' ) ),
			array( (int) ( $payload['evening_start_ts'] ?? 0 ), (int) ( $payload['evening_end_ts'] ?? 0 ), (string) ( $payload['golden_hour_evening'] ?? '' ) ),
		) as $window ) {
			list( $ws, $we, $label ) = $window;
			if ( $ws < 1 || $we < 1 ) {
				continue;
			}
			if ( $session_start >= $ws && $session_end <= $we ) {
				$state = 'within';
				$time  = $label;
				break;
			}
			if ( $we > $session_start && $ws < $session_end ) {
				$state = 'partial';
				$time  = $label;
			}
		}
	}

	if ( '' === $time ) {
		$time = sprintf(
			/* translators: 1: sunrise time, 2: sunset time */
			__( 'Sunrise %1$s · Sunset %2$s', 'mankai-crm' ),
			(string) $payload['sunrise'],
			(string) $payload['sunset']
		);
	}

	return array(
		'state' => $state,
		'time'  => $time,
	);
}

/**
 * The Golden hour row while sun times are switched off: one plain line that says so and links to the switch.
 *
 * Only a studio that has set its home coordinates (so it has used golden hour) sees it; a studio that never
 * set a place sees no row, as before. Nothing is sent to sunrise-sunset.org to make it.
 *
 * @return array<string,mixed>|null Row spec for mankai_portal_session_render_booking_detail_row(), or null.
 */
function mankai_portal_session_golden_hour_off_row() {
	if ( ! function_exists( 'mankai_cal_sun_times_enabled' )
		|| mankai_cal_sun_times_enabled()
		|| ! function_exists( 'mankai_portal_module_enabled' )
		|| ! mankai_portal_module_enabled( 'sessions' )
		|| ! mankai_cal_get_sun_coordinates()
	) {
		return null;
	}
	$url = mankai_cal_location_settings_url();
	return array(
		'icon'         => 'dashicons-lightbulb',
		'icon_mod'     => 'cp-sv-bd-row__icon--golden-hour',
		'title'        => __( 'Golden hour', 'mankai-crm' ),
		'sub'          => __( 'Off. Turn on sun times to see it here.', 'mankai-crm' ),
		// A link inside the CRM, as data (the page and the app draw it the same way), opened in the same tab.
		'meta'         => '' !== $url ? array(
			'text'   => __( 'Open the setting', 'mankai-crm' ),
			'href'   => $url,
			'class'  => 'cp-sv-bd-row__credit',
			'in_app' => true,
		) : '',
		'status_class' => '',
		'status_label' => '',
		'static'       => true,
	);
}

/**
 * The Golden hour row under Booking details. Golden hour is information, not a
 * problem: outside reads neutral, and the status is the small Within / Partial / Outside pill the calendar's
 * event pane shows (the owner's 2026-10-05 call), not a large one.
 *
 * @param int    $session_id       Session post ID.
 * @param string $session_date_raw Stored session_date.
 * @param string $session_time_raw Stored session_time.
 * @param int    $duration_min     Booked minutes.
 * @return array<string,mixed>|null Row spec for mankai_portal_session_render_booking_detail_row(), or null.
 */
function mankai_portal_session_golden_hour_row( $session_id, $session_date_raw, $session_time_raw, $duration_min ) {
	$golden = mankai_portal_session_golden_hour( $session_id, $session_date_raw, $session_time_raw, $duration_min );
	if ( null === $golden ) {
		return mankai_portal_session_golden_hour_off_row();
	}
	$labels = array(
		'within'  => _x( 'Within', 'golden hour', 'mankai-crm' ),
		'partial' => _x( 'Partial', 'golden hour', 'mankai-crm' ),
		'outside' => _x( 'Outside', 'golden hour', 'mankai-crm' ),
	);
	$class  = 'cp-admin-status--warning';
	if ( 'within' === $golden['state'] ) {
		$class = 'cp-admin-status--success';
	} elseif ( 'outside' === $golden['state'] ) {
		$class = 'cp-admin-status--neutral';
	}
	return array(
		'icon'         => 'dashicons-lightbulb',
		'icon_mod'     => 'cp-sv-bd-row__icon--golden-hour',
		'title'        => __( 'Golden hour', 'mankai-crm' ),
		'sub'          => $golden['time'],
		// sunrise-sunset.org's terms ask for this link beside its times.
		'meta'         => mankai_cal_sun_times_credit_data( 'cp-sv-bd-row__credit' ),
		'status_class' => $class . ' cp-admin-status--sm',
		'status_label' => $labels[ $golden['state'] ] ?? '',
		'static'       => true,
	);
}
