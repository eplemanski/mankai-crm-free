<?php
/**
 * Settings > Booking > Availability and Golden hour, as nodes (settings-nodes.php): the PHP pages print them
 * (booking.php) and the browser-drawn pages draw the same list.
 *
 * Both pages are their own form: the page's nodes are the form element and everything inside it, so the Save
 * in the command bar (form="<id>") finds it on either side.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings > Booking > Availability, as nodes: the calendar's weekly hours.
 *
 * A second window onto the ONE weekly-availability record, never a copy: it reads
 * mankai_cal_get_availability( false ) (the seven rows, not the cached copy). The PHP page saves through admin-ajax
 * `mankai_cal_save_availability`, the browser-drawn page through the `settings` resource's `save`; both end in
 * mankai_cal_save_availability_request().
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_cal_availability_nodes() {
	if ( ! function_exists( 'mankai_cal_get_availability' ) ) {
		return array( mankai_settings_n_el( 'p', array( 'class' => 'cps-page__empty' ), array( __( 'The calendar isn’t loaded, so there are no hours to show.', 'mankai-crm' ) ) ) );
	}
	if ( function_exists( 'mankai_cal_maybe_create_tables' ) ) {
		mankai_cal_maybe_create_tables();
	}

	$by_day = array();
	foreach ( (array) mankai_cal_get_availability( false ) as $row ) {
		if ( is_array( $row ) && ! empty( $row['day_of_week'] ) ) {
			$by_day[ strtolower( (string) $row['day_of_week'] ) ] = $row;
		}
	}
	$rows = array();
	foreach ( mankai_admin_portal_settings_cal_availability_days() as $dow => $label ) {
		$rows[] = mankai_admin_portal_settings_cal_availability_day_node( $dow, $label, $by_day[ $dow ] ?? array() );
	}

	$kids     = array(
		mankai_settings_n_card(
			'cps-sec-cal-availability',
			__( 'Weekly hours', 'mankai-crm' ),
			array(
				'desc' => __( 'When clients can book you. The calendar uses the same hours, so a change here shows there too.', 'mankai-crm' ),
				'icon' => 'clock',
				'tone' => 'amber',
			),
			array_merge( array( mankai_settings_n_notice( '', 'info', array( 'id' => 'cps-cal-avail-feedback', 'hidden' => true ) ) ), $rows ) // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one short line.
		),
	);
	$calendar = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'calendar' ) : '';
	if ( $calendar ) {
		$kids[] = mankai_settings_n_el(
			'p',
			array( 'class' => 'cps-page__foot' ),
			array(
				__( 'Days off, holidays and one-off changes are set on the calendar itself.', 'mankai-crm' ) . ' ',
				mankai_settings_n_el( 'a', array( 'class' => 'cps-link', 'href' => esc_url_raw( $calendar ) ), array( __( 'Open the calendar', 'mankai-crm' ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one short line.
			)
		);
	}
	return array(
		mankai_settings_n_el(
			'form',
			array(
				'id'         => 'cp-portal-settings-cal-availability-form',
				'class'      => 'cps-cal-avail-form',
				'novalidate' => true,
			),
			$kids
		),
	);
}

/**
 * The weekdays Availability lists, in order.
 *
 * @return array<string,string> Day key => name.
 */
function mankai_admin_portal_settings_cal_availability_days() {
	return array(
		'monday'    => __( 'Monday', 'mankai-crm' ),
		'tuesday'   => __( 'Tuesday', 'mankai-crm' ),
		'wednesday' => __( 'Wednesday', 'mankai-crm' ),
		'thursday'  => __( 'Thursday', 'mankai-crm' ),
		'friday'    => __( 'Friday', 'mankai-crm' ),
		'saturday'  => __( 'Saturday', 'mankai-crm' ),
		'sunday'    => __( 'Sunday', 'mankai-crm' ),
	);
}

/**
 * One weekday as a node: the day's switch, then its opening and closing times.
 *
 * @param string              $dow   Day key.
 * @param string              $label Day name.
 * @param array<string,mixed> $row   Stored availability row.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_cal_availability_day_node( $dow, $label, array $row ) {
	$normalize = static function ( $raw, $fallback ) {
		return function_exists( 'mankai_cal_normalize_time_hhmm' ) ? mankai_cal_normalize_time_hhmm( (string) $raw, $fallback ) : $fallback;
	};
	$open      = ! empty( $row['is_available'] );
	$id        = 'cps-cal-avail-on-' . $dow;
	$times     = array( mankai_settings_n_el( 'span', array( 'class' => 'cps-avail__closed' ), array( _x( 'Closed', 'calendar: a day with no bookable hours', 'mankai-crm' ) ) ) );
	$set       = array(
		array( 'start', $normalize( $row['start_time'] ?? '09:00', '09:00' ), __( 'Opens at', 'mankai-crm' ) ),
		array( 'end', $normalize( $row['end_time'] ?? '17:00', '17:00' ), __( 'Closes at', 'mankai-crm' ) ),
	);
	foreach ( $set as $t ) {
		$times[] = mankai_settings_n_input(
			array(
				'type'  => 'time',
				'id'    => 'cps-cal-avail-' . $t[0] . '-' . $dow,
				'name'  => 'cps_avail[' . $dow . '][' . $t[0] . ']',
				'value' => $t[1],
				'size'  => 'short',
				'attrs' => array(
					'data-cps-cal-avail-field' => $t[0],
					/* translators: 1: weekday, 2: "Opens at" or "Closes at". */
					'aria-label'               => sprintf( __( '%1$s, %2$s', 'mankai-crm' ), $label, $t[2] ),
				),
			)
		);
		if ( 'start' === $t[0] ) {
			$times[] = mankai_settings_n_el( 'span', array( 'class' => 'cps-avail__to', 'aria-hidden' => 'true' ), array( __( 'to', 'mankai-crm' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one short line.
		}
	}
	return mankai_settings_n_el(
		'div',
		array(
			'class'                  => 'cps-row cps-avail' . ( $open ? ' is-open' : '' ),
			'data-cps-cal-avail-row' => $dow,
		),
		array(
			mankai_settings_n_el(
				'div',
				array( 'class' => 'cps-row__text cps-avail__day' ),
				array(
					mankai_settings_n_switch(
						'cps_avail[' . $dow . '][on]',
						$open,
						array(
							'id'    => $id,
							'off'   => null,
							'attrs' => array(
								'data-cps-cal-avail-field' => 'on',
								'aria-labelledby'          => $id . '-label',
							),
						)
					),
					mankai_settings_n_el( 'span', array( 'class' => 'cps-avail__name', 'id' => $id . '-label' ), array( $label ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one short line.
				)
			),
			mankai_settings_n_el( 'div', array( 'class' => 'cps-row__control cps-avail__times' ), $times ),
		)
	);
}

/**
 * Golden hour's one card: the home location's name, address and coordinates.
 *
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_golden_hour_card() {
	$lat = get_option( 'mankai_cal_home_lat', '' );
	$lng = get_option( 'mankai_cal_home_lng', '' );
	$lat = ( '' !== $lat && is_numeric( $lat ) ) ? (string) (float) $lat : '';
	$lng = ( '' !== $lng && is_numeric( $lng ) ) ? (string) (float) $lng : '';

	$pair = array();
	foreach ( array( array( 'lat', $lat, __( 'Latitude', 'mankai-crm' ), '40.7128' ), array( 'lng', $lng, __( 'Longitude', 'mankai-crm' ), '-74.0060' ) ) as $c ) {
		$pair[] = mankai_settings_n_input(
			array(
				'id'          => 'cps-cal-home-' . $c[0],
				'name'        => 'cp_cal_home_' . $c[0],
				'value'       => $c[1],
				'prefix'      => $c[2],
				'placeholder' => $c[3],
				'attrs'       => array( 'inputmode' => 'decimal' ),
			)
		);
	}
	return mankai_settings_n_card(
		'cps-sec-cal-home',
		__( 'Home location', 'mankai-crm' ),
		array(
			'desc' => __( 'Sunrise, sunset and golden hour times on your calendar and sessions use this place when a session has no location of its own.', 'mankai-crm' ),
			'icon' => 'sun',
			'tone' => 'amber',
		),
		array(
			mankai_settings_n_row(
				array(
					'label' => __( 'Name', 'mankai-crm' ),
					'hint'  => __( 'What the calendar calls it.', 'mankai-crm' ),
					'for'   => 'cps-cal-home-label',
				),
				array(
					mankai_settings_n_input(
						array(
							'id'          => 'cps-cal-home-label',
							'name'        => 'mankai_cal_home_label',
							'value'       => (string) get_option( 'mankai_cal_home_label', '' ),
							'placeholder' => __( 'Studio', 'mankai-crm' ),
							'size'        => 'medium',
							'attrs'       => array( 'aria-describedby' => 'cps-cal-home-label-hint' ),
						)
					),
				)
			),
			mankai_settings_n_row(
				array(
					'label' => __( 'Address', 'mankai-crm' ),
					'hint'  => mankai_cal_address_lookup_enabled()
						? __( 'A city, a neighborhood or a full address. Its coordinates are looked up when you save.', 'mankai-crm' )
						: __( 'A city, a neighborhood or a full address. It is not looked up while address lookups are off, so type the coordinates below.', 'mankai-crm' ),
					'for'   => 'cps-cal-home-address',
					'stack' => true,
				),
				array(
					mankai_settings_n_input(
						array(
							'id'          => 'cps-cal-home-address',
							'name'        => 'mankai_cal_home_address',
							'value'       => (string) get_option( 'mankai_cal_home_address', '' ),
							'placeholder' => __( 'City, region or full address', 'mankai-crm' ),
							'attrs'       => array( 'aria-describedby' => 'cps-cal-home-address-hint' ),
						)
					),
				)
			),
			mankai_settings_n_row(
				array(
					'label' => __( 'Coordinates', 'mankai-crm' ),
					'hint'  => mankai_cal_address_lookup_enabled()
						? __( 'Filled in from the address. Change them only to fine-tune the spot.', 'mankai-crm' )
						: __( 'Type them in. They are what sun times use while address lookups are off.', 'mankai-crm' ),
					'stack' => true,
				),
				array( mankai_settings_n_el( 'div', array( 'class' => 'cps-pair' ), $pair ) )
			),
		)
	);
}

/**
 * Settings > Booking > Golden hour, as nodes: the home location sun times fall back to.
 *
 * The PHP page posts the form to admin-post action mankai_cal_save_calendar_settings; cp_cal_home_present tells
 * that handler the calendar sync options are not on this form, so they are left alone. The browser-drawn page
 * saves through the `settings` resource's `save`, which ends in the same mankai_cal_save_home_location().
 *
 * @param array<string,string> $request `nonce` and `referer`: what only the PHP page's own post needs (the nonce is
 *                                      minted per load, so it is not part of what a page's version hashes).
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_golden_hour_nodes( array $request = array() ) {
	$hidden = static function ( $name, $value, $id = null ) {
		return mankai_settings_n_el(
			'input',
			array(
				'type'  => 'hidden',
				'id'    => $id,
				'name'  => $name,
				'value' => $value,
			)
		);
	};
	return array(
		mankai_settings_n_el(
			'form',
			array(
				'method' => 'post',
				'action' => esc_url_raw( admin_url( 'admin-post.php' ) ),
				'id'     => 'cp-portal-settings-calendar-form',
				'class'  => 'cps-cal-settings-form',
			),
			array(
				$hidden( 'cp_cal_save_calendar_settings_nonce', (string) ( $request['nonce'] ?? '' ), 'cp_cal_save_calendar_settings_nonce' ),
				$hidden( '_wp_http_referer', (string) ( $request['referer'] ?? '' ) ),
				$hidden( 'action', 'mankai_cal_save_calendar_settings' ),
				$hidden( 'cp_cal_home_present', '1' ),
				$hidden( 'cp_cal_return_url', mankai_admin_portal_get_settings_tab_url( 'cal-location' ) ),
				...mankai_cal_location_switches_nodes(),
				mankai_admin_portal_settings_golden_hour_card(),
			)
		),
	);
}
