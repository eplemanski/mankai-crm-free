<?php
/**
 * The calendar's two outside services and the switches that turn them on.
 *
 * Both are off until the studio switches them on (Settings > Golden hour), on every site, including one that
 * used them before this release. Off, nothing is sent and no cached answer is read:
 *
 *  - Address lookups: the address or place text goes to OpenStreetMap Nominatim (nominatim.openstreetmap.org),
 *    which answers with coordinates. Used for the studio's home address and for a session's location.
 *  - Sun times: latitude, longitude and a date go to sunrise-sunset.org (api.sunrise-sunset.org), which answers
 *    with sunrise, sunset and twilight times. They become golden hour times on the calendar, the session page,
 *    the Overview and the public booking page's golden hour helper.
 *
 * Two switches, not one, because they send different things: sun times send only coordinates, which a studio can
 * type by hand, so sun times can run without any address ever leaving the site. With address lookups off, a
 * session's own location is not looked up and sun times use the studio's coordinates.
 *
 * Every request in the calendar module that leaves the site is in this file.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the studio has switched address lookups (OpenStreetMap Nominatim) on. Off unless the option is '1'.
 *
 * @return bool
 */
function mankai_cal_address_lookup_enabled() {
	return '1' === (string) get_option( 'mankai_cal_address_lookup', '0' );
}

/**
 * Whether the studio has switched sun times (sunrise-sunset.org) on. Off unless the option is '1'.
 *
 * @return bool
 */
function mankai_cal_sun_times_enabled() {
	return '1' === (string) get_option( 'mankai_cal_sun_times', '0' );
}

/**
 * Store both switches as off on a site that has none yet, a new site or one that already used the plugin.
 * add_option() never replaces a choice the studio already made.
 *
 * @return void
 */
function mankai_cal_location_tools_on_install_defaults() {
	add_option( 'mankai_cal_address_lookup', '0', '', true );
	add_option( 'mankai_cal_sun_times', '0', '', true );
}
add_action( 'mankai_portal_install_defaults', 'mankai_cal_location_tools_on_install_defaults' );

// The one-time note for a site that used either service before the switches.
require_once __DIR__ . '/location-services-notice.php';

/**
 * Where the two switches are: Settings > Golden hour.
 *
 * @return string URL, empty before the staff shell has loaded.
 */
function mankai_cal_location_settings_url() {
	$url = function_exists( 'mankai_admin_portal_get_settings_tab_url' ) ? mankai_admin_portal_get_settings_tab_url( 'cal-location' ) : '';
	return '' === $url ? '' : $url . '#cps-sec-cal-tools';
}

/**
 * The plain sentence shown where a switched-off service would have appeared.
 *
 * @param string $which 'sun_times' or 'address_lookup'.
 * @return string Text, no markup.
 */
function mankai_cal_location_off_message( $which ) {
	if ( 'address_lookup' === $which ) {
		return __( 'Address lookups are off, so places are not turned into coordinates. Turn them on under Settings, Golden hour, or type the coordinates yourself.', 'mankai-crm' );
	}
	return __( 'Sun times are off. Turn them on under Settings, Golden hour, to see golden hour here.', 'mankai-crm' );
}

/**
 * A booking form's settings with its golden hour helper forced off while sun times are switched off.
 *
 * The helper (a form setting, off by default) has the public booking page ask this site for a day's sun times,
 * and this site then asks sunrise-sunset.org. The studio's own switch for sun times has the last word, so the
 * helper, its sun button and its credit link do not appear and the booking page triggers no request.
 *
 * @param mixed $settings The form's settings.
 * @return mixed The same settings, helper off when sun times are off.
 */
function mankai_cal_booking_settings_with_sun_switch( $settings ) {
	if ( is_array( $settings ) && ! mankai_cal_sun_times_enabled() ) {
		$settings['golden_hour_helper_enabled'] = false;
	}
	return $settings;
}

/**
 * Save the two switches posted from Settings > Golden hour.
 *
 * Runs inside mankai_cal_handle_save_calendar_settings(), after its nonce and permission checks, and only for a
 * post that carries the marker field cp_cal_tools_present, so another form posting to the same handler leaves
 * the switches alone.
 *
 * @return void
 */
function mankai_cal_save_location_switches() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the only caller, mankai_cal_handle_save_calendar_settings(), has checked the nonce and manage_options.
	$posted = array();
	foreach ( array( 'cp_cal_tools_present', 'mankai_cal_address_lookup', 'mankai_cal_sun_times' ) as $name ) {
		if ( isset( $_POST[ $name ] ) ) {
			$posted[ $name ] = sanitize_key( wp_unslash( $_POST[ $name ] ) );
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	mankai_cal_store_location_switches( $posted );
}

/**
 * Store the two switches from a Golden hour post: the PHP page's (mankai_cal_save_location_switches()) or the
 * browser-drawn page's (the `settings` resource, after the door's nonce and manage_options checks). Only a post that
 * carries the marker field cp_cal_tools_present changes them.
 *
 * @param array<string,mixed> $posted Unslashed form values.
 * @return void
 */
function mankai_cal_store_location_switches( array $posted ) {
	if ( empty( $posted['cp_cal_tools_present'] ) ) {
		return;
	}
	foreach ( array( 'mankai_cal_address_lookup', 'mankai_cal_sun_times' ) as $name ) {
		$value = isset( $posted[ $name ] ) && is_scalar( $posted[ $name ] ) ? sanitize_key( (string) $posted[ $name ] ) : '0';
		update_option( $name, '1' === $value ? '1' : '0', true );
	}
}

/**
 * Settings > Golden hour: the two switches, with what each one sends, as settings nodes (the marker field the save
 * looks for, then the card). The page prints them inside the calendar settings form
 * (mankai_admin_portal_settings_golden_hour_nodes()), and the browser-drawn page draws the same nodes.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_cal_location_switches_nodes() {
	return array(
		mankai_settings_n_el(
			'input',
			array(
				'type'  => 'hidden',
				'name'  => 'cp_cal_tools_present',
				'value' => '1',
			)
		),
		mankai_settings_n_card(
			'cps-sec-cal-tools',
			__( 'Location tools', 'mankai-crm' ),
			array(
				'desc' => __( 'Both are off until you turn them on. Each one sends data to a website outside your own, and nothing is sent while it is off.', 'mankai-crm' ),
				'icon' => 'globe',
				'tone' => 'amber',
			),
			array(
				mankai_settings_n_switch_row(
					'mankai_cal_address_lookup',
					mankai_cal_address_lookup_enabled(),
					__( 'Look up addresses', 'mankai-crm' ),
					__( "Sends the address or place you type (the home address here, and a session's location) to OpenStreetMap Nominatim to find its coordinates. Nothing else is sent. A place that was found is kept on your site for four weeks.", 'mankai-crm' ),
					array( 'id' => 'cps-cal-address-lookup' )
				),
				mankai_settings_n_switch_row(
					'mankai_cal_sun_times',
					mankai_cal_sun_times_enabled(),
					__( 'Show sun times and golden hour', 'mankai-crm' ),
					__( 'Sends a latitude, a longitude and a date to sunrise-sunset.org to get sunrise, sunset and golden hour. No names or client details are sent. Shown on the calendar, on session pages and on the Overview, and on your booking page when its golden hour helper is on.', 'mankai-crm' ),
					array( 'id' => 'cps-cal-sun-times' )
				),
			)
		),
	);
}

/**
 * The User-Agent of the two location lookups: the plugin's name and version. WordPress's own default carries the
 * site's address, which neither service is sent.
 *
 * @return string
 */
function mankai_cal_location_user_agent() {
	return 'MankaiCRM/' . ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0' );
}

/**
 * Geocode a free-text address or place via Nominatim (cached). Returns lat/lng or null.
 *
 * Sends the address text to nominatim.openstreetmap.org, and only while the studio has switched address
 * lookups on (Settings > Golden hour). The User-Agent names the plugin and its version, never the site.
 *
 * @param string $query Address or place name.
 * @return array{lat:float,lng:float}|null
 */
function mankai_cal_geocode_address( $query ) {
	// Off until the studio switches address lookups on: no cache read, no request.
	if ( ! mankai_cal_address_lookup_enabled() ) {
		return null;
	}
	$query = trim( wp_strip_all_tags( (string) $query ) );
	if ( strlen( $query ) < 2 ) {
		return null;
	}
	$cache_key = 'mankai_cal_geocode_' . md5( strtolower( $query ) );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) && isset( $cached['lat'], $cached['lng'] ) ) {
		return array(
			'lat' => (float) $cached['lat'],
			'lng' => (float) $cached['lng'],
		);
	}
	$url  = add_query_arg(
		array(
			'format' => 'json',
			'limit'  => 1,
			'q'      => $query,
		),
		'https://nominatim.openstreetmap.org/search'
	);
	$resp = wp_remote_get(
		$url,
		array(
			'timeout' => 12,
			'headers' => array(
				'User-Agent' => mankai_cal_location_user_agent(),
			),
		)
	);
	if ( is_wp_error( $resp ) ) {
		return null;
	}
	if ( (int) wp_remote_retrieve_response_code( $resp ) !== 200 ) {
		return null;
	}
	$rows = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
	if ( ! is_array( $rows ) || empty( $rows[0] ) ) {
		return null;
	}
	$row = $rows[0];
	$lat = isset( $row['lat'] ) ? (float) $row['lat'] : 0.0;
	$lng = isset( $row['lon'] ) ? (float) $row['lon'] : ( isset( $row['lng'] ) ? (float) $row['lng'] : 0.0 );
	if ( abs( $lat ) < 0.0001 && abs( $lng ) < 0.0001 ) {
		return null;
	}
	if ( $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 ) {
		return null;
	}
	set_transient(
		$cache_key,
		array(
			'lat' => $lat,
			'lng' => $lng,
		),
		WEEK_IN_SECONDS * 4
	);
	return array(
		'lat' => $lat,
		'lng' => $lng,
	);
}

/**
 * Fetch sunrise-sunset.org JSON for a date (formatted=0, UTC in response).
 *
 * Sends latitude, longitude and the date to api.sunrise-sunset.org, and only while the studio has switched
 * sun times on (Settings > Golden hour). Callers go through mankai_cal_get_cached_golden_hour_payload().
 *
 * @param string $date_ymd Date as Y-m-d.
 * @param float  $lat      Latitude.
 * @param float  $lng      Longitude.
 * @return array|WP_Error
 */
function mankai_cal_fetch_sunrise_sunset_results( $date_ymd, $lat, $lng ) {
	if ( ! mankai_cal_sun_times_enabled() ) {
		return new WP_Error( 'sun_times_off', mankai_cal_location_off_message( 'sun_times' ) );
	}
	$url  = 'https://api.sunrise-sunset.org/json?lat=' . rawurlencode( (string) $lat ) . '&lng=' . rawurlencode( (string) $lng ) . '&date=' . rawurlencode( $date_ymd ) . '&formatted=0';
	$resp = wp_remote_get(
		$url,
		array(
			'timeout' => 10,
			'headers' => array(
				'User-Agent' => mankai_cal_location_user_agent(),
			),
		)
	);
	if ( is_wp_error( $resp ) ) {
		return $resp;
	}
	$code = (int) wp_remote_retrieve_response_code( $resp );
	$body = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
	if ( 200 !== $code || empty( $body['status'] ) || 'OK' !== $body['status'] ) {
		return new WP_Error( 'sun_api', __( 'Sun API error.', 'mankai-crm' ) );
	}
	$res = $body['results'] ?? array();
	if ( empty( $res['sunrise'] ) || empty( $res['sunset'] ) ) {
		return new WP_Error( 'sun_parse', __( 'Sun API returned incomplete results.', 'mankai-crm' ) );
	}
	return $res;
}

/**
 * Blue hour (civil twilight to sunrise, sunset to civil twilight), when sunrise-sunset.org supplies it.
 *
 * @param array             $res           The API's results.
 * @param DateTimeZone      $tz            Site timezone.
 * @param callable          $fmt           Formats a DateTimeImmutable as a site time.
 * @param DateTimeImmutable $sunrise_local Sunrise in the site timezone.
 * @param DateTimeImmutable $sunset_local  Sunset in the site timezone.
 * @return array<string,string> blue_hour_morning and blue_hour_evening, each only when present and valid.
 */
function mankai_cal_blue_hour_fields( array $res, DateTimeZone $tz, callable $fmt, DateTimeImmutable $sunrise_local, DateTimeImmutable $sunset_local ) {
	$out = array();
	try {
		if ( ! empty( $res['civil_twilight_begin'] ) ) {
			$begin                    = ( new DateTimeImmutable( (string) $res['civil_twilight_begin'] ) )->setTimezone( $tz );
			$out['blue_hour_morning'] = $fmt( $begin ) . ' - ' . $fmt( $sunrise_local );
		}
		if ( ! empty( $res['civil_twilight_end'] ) ) {
			$end                      = ( new DateTimeImmutable( (string) $res['civil_twilight_end'] ) )->setTimezone( $tz );
			$out['blue_hour_evening'] = $fmt( $sunset_local ) . ' - ' . $fmt( $end );
		}
	} catch ( Exception $e ) {
		return $out;
	}
	return $out;
}

/**
 * Build cached golden-hour payload (sunrise/sunset, golden windows, optional blue hour from civil twilight).
 * Aligns with common solar/golden-hour tooling (e.g. libraries under https://github.com/topics/golden-hour).
 *
 * @param string $date_ymd Date as Y-m-d.
 * @param float  $lat      Latitude.
 * @param float  $lng      Longitude.
 * @return array|WP_Error
 */
function mankai_cal_get_cached_golden_hour_payload( $date_ymd, $lat, $lng ) {
	if ( ! mankai_cal_sun_times_enabled() ) {
		return new WP_Error( 'sun_times_off', mankai_cal_location_off_message( 'sun_times' ) );
	}
	$lat = (float) $lat;
	$lng = (float) $lng;
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $date_ymd ) ) {
		return new WP_Error( 'bad_date', __( 'Invalid date.', 'mankai-crm' ) );
	}
	if ( $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 ) {
		return new WP_Error( 'bad_coords', __( 'Invalid coordinates.', 'mankai-crm' ) );
	}
	// The times are written in the language in force ("7:42 PM", "19:42"), and the calendar and the booking page may differ.
	$lang      = function_exists( 'mankai_i18n_wanted_locale' ) ? (string) mankai_i18n_wanted_locale() : '';
	$cache_key = 'mankai_cal_gh_' . md5( $date_ymd . '|' . $lat . '|' . $lng . '|' . $lang );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) && ! empty( $cached['available'] ) ) {
		return $cached;
	}
	$res = mankai_cal_fetch_sunrise_sunset_results( $date_ymd, $lat, $lng );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$tz  = wp_timezone();
	$fmt = static function ( DateTimeImmutable $dt ) {
		return mankai_portal_client_date( 'time', $dt->getTimestamp() );
	};
	try {
		$sunrise_utc = new DateTimeImmutable( (string) $res['sunrise'] );
		$sunset_utc  = new DateTimeImmutable( (string) $res['sunset'] );
	} catch ( Exception $e ) {
		return new WP_Error( 'sun_parse', __( 'Could not parse sun times.', 'mankai-crm' ) );
	}
	$sunrise_local = $sunrise_utc->setTimezone( $tz );
	$sunset_local  = $sunset_utc->setTimezone( $tz );
	$morning_end   = $sunrise_local->modify( '+60 minutes' );
	$evening_start = $sunset_local->modify( '-60 minutes' );

	$out = array(
		'available'           => true,
		'sunrise'             => $fmt( $sunrise_local ),
		'sunset'              => $fmt( $sunset_local ),
		'golden_hour_morning' => $fmt( $sunrise_local ) . ' - ' . $fmt( $morning_end ),
		'golden_hour_evening' => $fmt( $evening_start ) . ' - ' . $fmt( $sunset_local ),
		'morning_start_ts'    => $sunrise_local->getTimestamp(),
		'morning_end_ts'      => $morning_end->getTimestamp(),
		'evening_start_ts'    => $evening_start->getTimestamp(),
		'evening_end_ts'      => $sunset_local->getTimestamp(),
	);

	$out += mankai_cal_blue_hour_fields( $res, $tz, $fmt, $sunrise_local, $sunset_local );

	set_transient( $cache_key, $out, HOUR_IN_SECONDS * 6 );
	return $out;
}
