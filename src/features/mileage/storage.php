<?php
/**
 * Mileage log: the trips a studio drove for work, the rates it claims them at
 * and the deduction they add up to. Free code, so a studio whose Pro licence
 * lapses keeps its log, its rates and the deduction in the Money review; the
 * Mileage page, its forms and the phone pages are Pro (src/pro/mileage/).
 *
 * A trip is a private mankai_crm_trip post (no screens, no REST):
 *   trip_date      Y-m-d, the studio's own day
 *   from_label     where the drive started (the studio unless changed)
 *   to_label       where it went
 *   purpose        why (a tax office asks for it)
 *   distance       one way, in the trip's unit
 *   unit           mi|km: the studio's unit when the trip was logged
 *   round_trip     1 when the drive came back (the distance counts twice)
 *   rate_override  '' or a rate for this trip only
 *   session_id     the session it was for (0 for none)
 *   client_user_id that session's client (0 for none)
 *   notes          anything else
 *   source         manual|suggested (the distance came from the estimate)
 * The deduction is never stored. It is worked out when something asks for it
 * (the distance, twice for a round trip, times the rate for the trip's date),
 * so fixing a rate fixes every trip it covers. It is a deduction, never money
 * out: money out, Kept, the monthly figures and the Overview's Money card don't
 * change. Settings (option mankai_portal_mileage_settings): the unit, locked once a trip
 * exists, and the rates, each from a day on.
 *
 * Loaded from src/bootstrap.php (staff requests, admin-post, AJAX, cron, REST
 * and the CLI). Saving and deleting a trip: trip-input.php. The Money review's
 * use of it: reporting.php. The trip log as a CSV: trip-log-csv.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_TRIP_CPT' ) ) {
	define( 'MANKAI_PORTAL_TRIP_CPT', 'mankai_crm_trip' );
}

if ( ! defined( 'MANKAI_PORTAL_MILEAGE_OPTION' ) ) {
	// Under the cp_portal_ prefix, so the opt-in uninstall wipe (src/core/lifecycle.php) deletes it.
	define( 'MANKAI_PORTAL_MILEAGE_OPTION', 'mankai_portal_mileage_settings' );
}

if ( ! defined( 'MANKAI_PORTAL_MILEAGE_KM_PER_MILE' ) ) {
	define( 'MANKAI_PORTAL_MILEAGE_KM_PER_MILE', 1.609344 );
}

require_once __DIR__ . '/trip-input.php';
require_once __DIR__ . '/delete-undo.php';
require_once __DIR__ . '/reporting.php';
require_once __DIR__ . '/trip-log-csv.php';

/**
 * What changing trips through WordPress itself takes: its primitive caps all
 * resolve to manage_options. The meta caps (edit_post, read_post,
 * delete_post) keep names of their own (edit_cp_portal_trip...): WordPress
 * remembers each meta cap's name as a meta capability, so naming one
 * manage_options would turn every manage_options check into "which post?"
 * and deny it.
 *
 * @return array<string,string>
 */
function mankai_portal_mileage_post_type_caps() {
	$caps = array();
	foreach ( array( 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'create_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_published_posts', 'edit_private_posts' ) as $cap ) {
		$caps[ $cap ] = 'manage_options';
	}
	return $caps;
}

/**
 * Register the trip post type: private, no screens, not in REST. Only whoever
 * manages the site can change a trip through WordPress itself.
 *
 * @return void
 */
function mankai_portal_mileage_register_post_type() {
	if ( post_type_exists( MANKAI_PORTAL_TRIP_CPT ) ) {
		return;
	}
	register_post_type(
		MANKAI_PORTAL_TRIP_CPT,
		array(
			'labels'              => array(
				'name'          => __( 'Trips', 'mankai-crm' ),
				'singular_name' => __( 'Trip', 'mankai-crm' ),
			),
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_ui'             => false,
			'show_in_menu'        => false,
			'show_in_nav_menus'   => false,
			'show_in_admin_bar'   => false,
			'show_in_rest'        => false,
			'rewrite'             => false,
			'query_var'           => false,
			'has_archive'         => false,
			'hierarchical'        => false,
			'supports'            => array( 'title' ),
			'map_meta_cap'        => true,
			'capability_type'     => array( 'cp_portal_trip', 'cp_portal_trips' ),
			'capabilities'        => mankai_portal_mileage_post_type_caps(),
			'can_export'          => true,
			'delete_with_user'    => false,
		)
	);
}
add_action( 'init', 'mankai_portal_mileage_register_post_type' );

/**
 * Whether the current user may see and change the mileage log: whoever
 * manages the studio's finances.
 *
 * @return bool
 */
function mankai_portal_mileage_can_manage() {
	return function_exists( 'mankai_portal_user_can_manage_finance' ) ? mankai_portal_user_can_manage_finance() : current_user_can( 'manage_options' );
}

/**
 * The IRS standard mileage rates a US-dollar studio starts from (irs.gov,
 * Standard mileage rates). 2026 changed on July 1.
 *
 * @return array<int,array{from:string,rate:float}>
 */
function mankai_portal_mileage_irs_rates() {
	return array(
		array(
			'from' => '2025-01-01',
			'rate' => 0.70,
		),
		array(
			'from' => '2026-01-01',
			'rate' => 0.725,
		),
		array(
			'from' => '2026-07-01',
			'rate' => 0.76,
		),
	);
}

/**
 * The site's currency (the one the Money review adds up in).
 *
 * @return string ISO code.
 */
function mankai_portal_mileage_site_currency() {
	return function_exists( 'mankai_portal_rollup_default_currency' ) ? strtoupper( (string) mankai_portal_rollup_default_currency() ) : 'USD';
}

/**
 * The unit a studio starts with: miles where the currency is the US dollar or
 * the pound, kilometers everywhere else.
 *
 * @param string $currency ISO code.
 * @return string mi|km
 */
function mankai_portal_mileage_default_unit( $currency ) {
	return in_array( strtoupper( (string) $currency ), array( 'USD', 'GBP' ), true ) ? 'mi' : 'km';
}

/**
 * The settings a studio starts with: its currency's unit, and the IRS rates
 * for a US-dollar studio (every other currency starts with none: the studio
 * types its tax office's rate). Nothing is fetched from the internet.
 *
 * @param string $currency ISO code.
 * @return array{unit:string,currency:string,rates:array<int,array{from:string,rate:float}>}
 */
function mankai_portal_mileage_default_settings( $currency ) {
	$currency = strtoupper( (string) $currency );
	return array(
		'unit'     => mankai_portal_mileage_default_unit( $currency ),
		'currency' => $currency,
		'rates'    => 'USD' === $currency ? mankai_portal_mileage_irs_rates() : array(),
	);
}

/**
 * The studio's unit and rates: what it saved, or the defaults for its currency.
 * Settings kept when the first trip was saved hold only the unit and the
 * currency: their rates are still that currency's defaults.
 *
 * @return array{unit:string,currency:string,rates:array<int,array{from:string,rate:float}>}
 */
function mankai_portal_mileage_settings() {
	$currency = mankai_portal_mileage_site_currency();
	$saved    = get_option( MANKAI_PORTAL_MILEAGE_OPTION, null );
	if ( ! is_array( $saved ) ) {
		return mankai_portal_mileage_default_settings( $currency );
	}
	if ( ! array_key_exists( 'rates', $saved ) ) {
		$saved['rates'] = mankai_portal_mileage_default_settings( (string) ( $saved['currency'] ?? $currency ) )['rates'];
	}
	return mankai_portal_mileage_clean_settings( $saved, $currency );
}

/**
 * With the first trip, keep the unit (and the currency its rates are in), so
 * a later change of the site's currency can't switch the unit the log is kept
 * in. Settings the studio saved are left as they are.
 *
 * @return void
 */
function mankai_portal_mileage_keep_unit() {
	if ( null !== get_option( MANKAI_PORTAL_MILEAGE_OPTION, null ) ) {
		return;
	}
	$now = mankai_portal_mileage_settings();
	update_option(
		MANKAI_PORTAL_MILEAGE_OPTION,
		array(
			'unit'     => $now['unit'],
			'currency' => $now['currency'],
		),
		false
	);
}

/**
 * Settings in their one shape: unit mi|km, a currency code, and the rates in
 * the order of the day each starts (one per day, the later row wins; rates
 * from 0 to 100; rows with no day or no rate dropped).
 *
 * @param array<string,mixed> $settings Settings as stored or sent.
 * @param string              $currency Currency when the settings name none.
 * @return array{unit:string,currency:string,rates:array<int,array{from:string,rate:float}>}
 */
function mankai_portal_mileage_clean_settings( array $settings, $currency ) {
	$cur = strtoupper( (string) ( $settings['currency'] ?? '' ) );
	$cur = preg_match( '/^[A-Z]{3}$/', $cur ) ? $cur : strtoupper( (string) $currency );
	$by  = array();
	foreach ( (array) ( $settings['rates'] ?? array() ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$from = mankai_portal_mileage_date( (string) ( $row['from'] ?? '' ) );
		$rate = mankai_portal_mileage_number( $row['rate'] ?? '' );
		if ( '' === $from || null === $rate || $rate > 100 ) {
			continue;
		}
		$by[ $from ] = round( $rate, 4 );
	}
	ksort( $by );
	$rates = array();
	foreach ( $by as $from => $rate ) {
		$rates[] = array(
			'from' => (string) $from,
			'rate' => (float) $rate,
		);
	}
	$unit = (string) ( $settings['unit'] ?? '' );
	return array(
		'unit'     => in_array( $unit, array( 'mi', 'km' ), true ) ? $unit : mankai_portal_mileage_default_unit( $cur ),
		'currency' => $cur,
		'rates'    => $rates,
	);
}

/**
 * Settings from the Rates and units form: the unit (kept as it is while any
 * trip exists) and the rate rows (rate_from[] and rate_value[], in pairs).
 *
 * @param array<string,mixed> $raw     Posted fields, unslashed.
 * @param array<string,mixed> $current The settings now (mankai_portal_mileage_settings()).
 * @param bool                $locked  Whether a trip exists (the unit can't change).
 * @return array{unit:string,currency:string,rates:array<int,array{from:string,rate:float}>}
 */
function mankai_portal_mileage_sanitize_settings( array $raw, array $current, $locked ) {
	$unit = is_string( $raw['unit'] ?? null ) ? (string) $raw['unit'] : '';
	if ( $locked || ! in_array( $unit, array( 'mi', 'km' ), true ) ) {
		$unit = (string) $current['unit'];
	}
	$values = is_array( $raw['rate_value'] ?? null ) ? array_values( $raw['rate_value'] ) : array();
	$rates  = array();
	foreach ( ( is_array( $raw['rate_from'] ?? null ) ? array_values( $raw['rate_from'] ) : array() ) as $i => $from ) {
		$rates[] = array(
			'from' => is_scalar( $from ) ? (string) $from : '',
			'rate' => isset( $values[ $i ] ) && is_scalar( $values[ $i ] ) ? (string) $values[ $i ] : '',
		);
	}
	return mankai_portal_mileage_clean_settings(
		array(
			'unit'     => $unit,
			'currency' => (string) $current['currency'],
			'rates'    => $rates,
		),
		(string) $current['currency']
	);
}

/**
 * Keep the studio's unit and rates.
 *
 * @param array<string,mixed> $settings From mankai_portal_mileage_sanitize_settings().
 * @return void
 */
function mankai_portal_mileage_save_settings( array $settings ) {
	update_option( MANKAI_PORTAL_MILEAGE_OPTION, mankai_portal_mileage_clean_settings( $settings, mankai_portal_mileage_site_currency() ), false );
}

/**
 * A typed number: "12.5", "12,5", "1,240", "0,725", "1,234.5" or "1.234,5"
 * (mankai_portal_mileage_number_marks()). Null when it's empty, not a number or
 * below zero.
 *
 * @param mixed $raw Typed or stored value.
 * @return float|null
 */
function mankai_portal_mileage_number( $raw ) {
	if ( is_int( $raw ) || is_float( $raw ) ) {
		return $raw >= 0 ? (float) $raw : null;
	}
	$text = str_replace( ' ', '', trim( is_scalar( $raw ) ? (string) $raw : '' ) );
	if ( '' === $text ) {
		return null;
	}
	$text = mankai_portal_mileage_number_marks( $text );
	if ( null === $text || ! is_numeric( $text ) || (float) $text < 0 ) {
		return null;
	}
	return (float) $text;
}

/**
 * A typed number with its marks read, as a plain "1234.5". When both . and ,
 * appear, the last one is the decimal mark and the other groups thousands;
 * one mark repeated only groups thousands ("1.234.567"); a single comma is a
 * decimal comma ("12,5", "0,725") unless it groups thousands ("1,240"); a
 * single point is a decimal point. Null when the grouping can't be thousands
 * ("1,2,3", "12,34.5").
 *
 * @param string $text Typed number, no spaces.
 * @return string|null
 */
function mankai_portal_mileage_number_marks( $text ) {
	$commas = substr_count( $text, ',' );
	$points = substr_count( $text, '.' );
	if ( $commas && $points ) {
		$decimal  = strrpos( $text, ',' ) > strrpos( $text, '.' ) ? ',' : '.';
		$thousand = ',' === $decimal ? '.' : ',';
		if ( 1 !== substr_count( $text, $decimal ) ) {
			return null;
		}
		list( $whole, $fraction ) = explode( $decimal, $text );
		return mankai_portal_mileage_thousands( $whole, $thousand ) ? str_replace( $thousand, '', $whole ) . '.' . $fraction : null;
	}
	$mark = $commas ? ',' : '.';
	if ( $commas + $points > 1 ) {
		return mankai_portal_mileage_thousands( $text, $mark ) ? str_replace( $mark, '', $text ) : null;
	}
	if ( ! $commas ) {
		return $text;
	}
	list( $whole, $fraction ) = explode( ',', $text );
	return ( '0' === $whole || 3 !== strlen( $fraction ) ) ? $whole . '.' . $fraction : $whole . $fraction;
}

/**
 * Whether a whole number is grouped in thousands by a mark: "1,234", "12.345.678".
 *
 * @param string $whole Digits and marks.
 * @param string $mark  , or .
 * @return bool
 */
function mankai_portal_mileage_thousands( $whole, $mark ) {
	return 1 === preg_match( '/^\d{1,3}(' . preg_quote( $mark, '/' ) . '\d{3})+$/', (string) $whole );
}

/**
 * A day as Y-m-d, or '' when it isn't a real one.
 *
 * @param string $raw Typed or stored day.
 * @return string
 */
function mankai_portal_mileage_date( $raw ) {
	$raw = trim( (string) $raw );
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $raw, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
		return '';
	}
	return $m[1] . '-' . $m[2] . '-' . $m[3];
}

/**
 * The rate for a day: the row that started on or before it, latest first.
 * Null when no row covers the day. Rates must be in day order
 * (mankai_portal_mileage_clean_settings() keeps them so).
 *
 * @param string                                   $date  Y-m-d.
 * @param array<int,array{from:string,rate:float}> $rates Rates.
 * @return float|null
 */
function mankai_portal_mileage_rate_for( $date, array $rates ) {
	$found = null;
	foreach ( $rates as $row ) {
		if ( (string) $row['from'] <= (string) $date ) {
			$found = (float) $row['rate'];
		}
	}
	return $found;
}

/**
 * A trip with what it's worth: total (the distance, twice for a round trip,
 * in the studio's unit), rate (its own, or the one for its day; null when
 * none covers it), amount (the deduction, to the cent) and has_rate.
 *
 * @param array<string,mixed> $trip     From mankai_portal_mileage_trip_row().
 * @param array<string,mixed> $settings From mankai_portal_mileage_settings().
 * @return array<string,mixed>
 */
function mankai_portal_mileage_compute( array $trip, array $settings ) {
	$unit      = (string) $settings['unit'];
	$trip_unit = in_array( (string) ( $trip['unit'] ?? '' ), array( 'mi', 'km' ), true ) ? (string) $trip['unit'] : $unit;
	$distance  = max( 0.0, (float) ( $trip['distance'] ?? 0 ) ) * ( empty( $trip['round_trip'] ) ? 1 : 2 );
	if ( $trip_unit !== $unit ) {
		$distance = 'km' === $unit ? $distance * MANKAI_PORTAL_MILEAGE_KM_PER_MILE : $distance / MANKAI_PORTAL_MILEAGE_KM_PER_MILE;
	}
	$override         = (string) ( $trip['rate_override'] ?? '' );
	$rate             = '' !== $override ? (float) $override : mankai_portal_mileage_rate_for( (string) ( $trip['date'] ?? '' ), (array) $settings['rates'] );
	$trip['total']    = round( $distance, 2 );
	$trip['rate']     = $rate;
	$trip['amount']   = null === $rate ? 0.0 : round( $distance * $rate, 2 );
	$trip['has_rate'] = null !== $rate;
	return $trip;
}

/**
 * Trips added up: how many, the distance, the deduction, how many have no
 * rate for their day, and how many different rates they used.
 *
 * @param array<int,array<string,mixed>> $rows From mankai_portal_mileage_compute().
 * @return array{count:int,distance:float,amount:float,no_rate:int,rates:int}
 */
function mankai_portal_mileage_totals( array $rows ) {
	$out   = array(
		'count'    => 0,
		'distance' => 0.0,
		'amount'   => 0.0,
		'no_rate'  => 0,
		'rates'    => 0,
	);
	$rates = array();
	foreach ( $rows as $row ) {
		++$out['count'];
		$out['distance'] += (float) $row['total'];
		$out['amount']   += (float) $row['amount'];
		if ( empty( $row['has_rate'] ) ) {
			++$out['no_rate'];
		} else {
			$rates[ (string) $row['rate'] ] = true;
		}
	}
	$out['distance'] = round( $out['distance'], 2 );
	$out['amount']   = round( $out['amount'], 2 );
	$out['rates']    = count( $rates );
	return $out;
}

/**
 * The meta a trip keeps, in the order the forms send it.
 *
 * @return array<int,string>
 */
function mankai_portal_mileage_meta_keys() {
	return array( 'trip_date', 'from_label', 'to_label', 'purpose', 'distance', 'unit', 'round_trip', 'rate_override', 'session_id', 'client_user_id', 'notes', 'source' );
}

/**
 * One trip as stored (the deduction isn't: mankai_portal_mileage_compute()).
 *
 * @param int $id Trip post ID.
 * @return array<string,mixed>
 */
function mankai_portal_mileage_trip_row( $id ) {
	$meta     = array();
	$override = null;
	foreach ( mankai_portal_mileage_meta_keys() as $key ) {
		$meta[ $key ] = (string) get_post_meta( (int) $id, mankai_portal_meta_key( $key ), true );
	}
	if ( '' !== $meta['rate_override'] ) {
		$override = mankai_portal_mileage_number( $meta['rate_override'] );
	}
	return array(
		'id'             => (int) $id,
		'date'           => mankai_portal_mileage_date( $meta['trip_date'] ),
		'from'           => $meta['from_label'],
		'to'             => $meta['to_label'],
		'purpose'        => $meta['purpose'],
		'distance'       => (float) mankai_portal_mileage_number( $meta['distance'] ),
		'unit'           => in_array( $meta['unit'], array( 'mi', 'km' ), true ) ? $meta['unit'] : '',
		'round_trip'     => '1' === $meta['round_trip'],
		'rate_override'  => null === $override ? '' : (string) $override,
		'session_id'     => absint( $meta['session_id'] ),
		'client_user_id' => absint( $meta['client_user_id'] ),
		'notes'          => $meta['notes'],
		'source'         => 'suggested' === $meta['source'] ? 'suggested' : 'manual',
	);
}

/**
 * Every trip, as stored, read once per request (a batch at a time, so a long
 * log is never cut short).
 *
 * @param bool $fresh Read again (after a save or a delete).
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_mileage_all_trips( $fresh = false ) {
	static $rows = null;
	if ( null !== $rows && ! $fresh ) {
		return $rows;
	}
	$rows   = array();
	$offset = 0;
	do {
		$ids = (array) get_posts(
			array(
				'post_type'              => MANKAI_PORTAL_TRIP_CPT,
				'post_status'            => 'publish',
				'posts_per_page'         => 400,
				'offset'                 => $offset,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
			)
		);
		foreach ( $ids as $id ) {
			$rows[] = mankai_portal_mileage_trip_row( (int) $id );
		}
		$offset += 400;
		$more    = 400 === count( $ids );
	} while ( $more );
	return $rows;
}

/**
 * Whether the studio has logged any trip (the unit is locked from then on).
 *
 * @return bool
 */
function mankai_portal_mileage_has_trips() {
	return array() !== mankai_portal_mileage_all_trips();
}

/**
 * The trips on the days from $start to $end (both included), with what each
 * is worth, oldest first.
 *
 * @param string $start First day, Y-m-d.
 * @param string $end   Last day, Y-m-d.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_mileage_trips_between( $start, $end ) {
	$settings = mankai_portal_mileage_settings();
	$out      = array();
	foreach ( mankai_portal_mileage_all_trips() as $trip ) {
		if ( '' === $trip['date'] || $trip['date'] < (string) $start || $trip['date'] > (string) $end ) {
			continue;
		}
		$out[] = mankai_portal_mileage_compute( $trip, $settings );
	}
	usort(
		$out,
		static function ( $a, $b ) {
			return $a['date'] !== $b['date'] ? strcmp( (string) $a['date'], (string) $b['date'] ) : (int) $a['id'] <=> (int) $b['id'];
		}
	);
	return $out;
}

/**
 * How many trips each year holds, newest year first; a year without trips
 * isn't in it.
 *
 * @return array<int,int> Year => trips.
 */
function mankai_portal_mileage_year_counts() {
	$counts = array();
	foreach ( mankai_portal_mileage_all_trips() as $trip ) {
		if ( '' !== $trip['date'] ) {
			$year            = (int) substr( (string) $trip['date'], 0, 4 );
			$counts[ $year ] = ( $counts[ $year ] ?? 0 ) + 1;
		}
	}
	krsort( $counts );
	return $counts;
}
