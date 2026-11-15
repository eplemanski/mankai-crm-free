<?php
/**
 * The Booking pages of the `settings` resource (resources/settings.php): Availability and Golden hour. Each is its
 * own form with its own handler on the PHP page, so a save here does not go through the shared settings form's
 * mankai_admin_portal_settings_save_posted(): it calls the function that page's handler calls
 * (src/features/calendar/settings-save.php), after the door's nonce and manage_options checks.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The node builders of the Booking pages, by page slug.
 *
 * @return array<string,string>
 */
function mankai_app_settings_booking_builders() {
	return array(
		'cal-availability' => 'mankai_admin_portal_settings_cal_availability_nodes',
		'cal-location'     => 'mankai_admin_portal_settings_golden_hour_nodes',
	);
}

/**
 * Whether a page's save is one of these.
 *
 * @param string $page Page slug.
 * @return bool
 */
function mankai_app_settings_booking_owns( $page ) {
	return isset( mankai_app_settings_booking_builders()[ $page ] );
}

/**
 * What the PHP page's own toast says after its save: Availability's script and the redirect Golden hour's handler adds
 * (cp_cal_settings_saved, assets/js/cp-portal-toast.js). Other pages say the shared line.
 *
 * @param string $page Page slug.
 * @return string
 */
function mankai_app_settings_booking_saved_text( $page ) {
	$text = array(
		'cal-availability' => __( 'Your hours are saved. The calendar uses them now.', 'mankai-crm' ),
		'cal-location'     => __( 'Home location saved.', 'mankai-crm' ),
		// The line cp_conv_saved shows after the PHP page's save (assets/js/cp-portal-toast.js).
		'comm-chat'        => __( 'Chat settings saved.', 'mankai-crm' ),
	);
	return $text[ $page ] ?? '';
}

/**
 * Saves a Booking page's posted fields as its PHP page's handler saves them.
 *
 * @param string              $page Page slug (mankai_app_settings_booking_builders()).
 * @param array<string,mixed> $post The page's fields as `$_POST` would hold them (mankai_app_form_post()).
 * @return array<string,mixed>|null A refusal, or null when it was saved.
 */
function mankai_app_settings_booking_save( $page, array $post ) {
	if ( 'cal-location' === $page ) {
		// The location tools' switches first, as the PHP page's handler does: the address is looked up only when on.
		mankai_cal_store_location_switches( $post );
		mankai_cal_save_home_location( $post );
		return null;
	}
	$saved = mankai_cal_save_availability_request( mankai_app_settings_booking_days( is_array( $post['cps_avail'] ?? null ) ? $post['cps_avail'] : array() ) );
	if ( $saved['ok'] ) {
		return null;
	}
	return mankai_app_fail( 400 === $saved['status'] ? 'invalid' : 'server', $saved['message'] );
}

/**
 * The weekday rows Availability posted, as the PHP page's script sends them: a day without a time keeps the
 * script's own 09:00 and 17:00, a switch that is not posted is a closed day. A weekday the post does not carry is
 * left out, so a short post is refused by the save with the PHP page's words.
 *
 * @param array<string,mixed> $posted `cps_avail`: day => { on, start, end }.
 * @return array<int,array<string,mixed>>
 */
function mankai_app_settings_booking_days( array $posted ) {
	$days = array();
	foreach ( array_keys( mankai_admin_portal_settings_cal_availability_days() ) as $dow ) {
		if ( ! is_array( $posted[ $dow ] ?? null ) ) {
			continue;
		}
		$day    = $posted[ $dow ];
		$days[] = array(
			'day_of_week'  => $dow,
			'start_time'   => '' !== (string) ( $day['start'] ?? '' ) ? (string) $day['start'] : '09:00',
			'end_time'     => '' !== (string) ( $day['end'] ?? '' ) ? (string) $day['end'] : '17:00',
			'is_available' => ! empty( $day['on'] ) ? 1 : 0,
		);
	}
	return $days;
}

/**
 * A Booking page after a save: the page as it now is, with `meta.saved` (nothing around it changed, so no reload).
 *
 * @param string $page Page slug.
 * @return array<string,mixed>
 */
function mankai_app_settings_booking_saved( $page ) {
	mankai_app_settings_nodes( $page, true );
	$shape = mankai_app_shape_settings_page( $page );
	return mankai_app_ok(
		$shape['data'],
		array_merge(
			$shape['meta'],
			array(
				'saved'  => true,
				'reload' => '',
			)
		)
	);
}
