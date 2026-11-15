<?php
/**
 * The one-time note for a site that used golden hour or address lookups before they became switches.
 *
 * Both services start off on every site (location-services.php). A site updated from an earlier version, where the
 * studio had set a home address or coordinates, used them without a switch, and would lose golden hour without being
 * told. Once, on the first request after the update, such a site is marked; the Overview then shows people who can
 * change settings a short note with a button to the switches and a Dismiss. The note goes away when either switch is
 * turned on or it is dismissed. A new install, and an updated site that never used either service, see nothing.
 * Nothing here turns a service on.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The note's record: 'show' (the site used a service before the switches), 'none', or 'dismissed'. */
const MANKAI_CAL_LOCATION_NOTICE_OPTION = 'mankai_cal_location_off_notice';

add_action( 'init', 'mankai_cal_location_notice_decide', 20 );
add_action( 'mankai_dashboard_overview_coming_up_footer', 'mankai_cal_location_notice_echo' );
add_action( 'admin_post_mankai_cal_location_notice_dismiss', 'mankai_cal_location_notice_handle_dismiss' );

/**
 * Whether the studio had set what golden hour and address lookups worked from: a home address or coordinates.
 *
 * @return bool
 */
function mankai_cal_location_services_were_used() {
	foreach ( array( 'mankai_cal_home_address', 'mankai_cal_home_lat', 'mankai_cal_sun_lat' ) as $name ) {
		if ( '' !== trim( (string) get_option( $name, '' ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Once per site: mark a site updated from before the switches that used either service, and store both switches as
 * off where they were never stored. A site that has the switches already (a new install writes them, a studio that
 * saved Settings has them) was not updated from before them, so it gets no note.
 *
 * @return void
 */
function mankai_cal_location_notice_decide() {
	if ( false !== get_option( MANKAI_CAL_LOCATION_NOTICE_OPTION, false ) ) {
		return;
	}
	$before_switches = false === get_option( 'mankai_cal_address_lookup', false ) && false === get_option( 'mankai_cal_sun_times', false );
	$show            = $before_switches && mankai_cal_location_services_were_used();
	add_option( MANKAI_CAL_LOCATION_NOTICE_OPTION, $show ? 'show' : 'none', '', false );
	if ( $before_switches ) {
		add_option( 'mankai_cal_address_lookup', '0', '', true );
		add_option( 'mankai_cal_sun_times', '0', '', true );
	}
}

/**
 * Whether the note is due for the person looking: marked, not dismissed, both services still off, and someone who
 * can change settings.
 *
 * @return bool
 */
function mankai_cal_location_notice_due() {
	return 'show' === get_option( MANKAI_CAL_LOCATION_NOTICE_OPTION, '' )
		&& ! mankai_cal_sun_times_enabled()
		&& ! mankai_cal_address_lookup_enabled()
		&& current_user_can( 'manage_options' );
}

/**
 * What the note at the bottom of the Overview's Coming up card says, while it is due: its title, its one line, the
 * Golden hour settings button (its label and address, '' before the staff shell has loaded) and the Dismiss button
 * (its label and address). Null when it is not due. The page prints it (mankai_cal_location_notice_echo()) and the
 * browser-drawn Overview draws it from the same parts.
 *
 * @return array{title:string,desc:string,settings_label:string,settings_url:string,dismiss_label:string,dismiss_url:string}|null
 */
function mankai_cal_location_notice_parts() {
	if ( ! mankai_cal_location_notice_due() ) {
		return null;
	}
	return array(
		'title'          => __( 'Golden hour and address lookups are now off', 'mankai-crm' ),
		'desc'           => __( 'They stay off until you switch them on, because they send dates and places to outside services.', 'mankai-crm' ),
		'settings_label' => __( 'Golden hour settings', 'mankai-crm' ),
		'settings_url'   => mankai_cal_location_settings_url(),
		'dismiss_label'  => __( 'Dismiss', 'mankai-crm' ),
		'dismiss_url'    => wp_nonce_url( add_query_arg( array( 'action' => 'mankai_cal_location_notice_dismiss' ), admin_url( 'admin-post.php' ) ), 'mankai_cal_location_notice_dismiss' ),
	);
}

/**
 * The note: the last row of the Overview's Coming up card (the mankai_dashboard_overview_coming_up_footer action),
 * in the look of the payment reminders row under Quick actions.
 *
 * @return void
 */
function mankai_cal_location_notice_echo() {
	$note = mankai_cal_location_notice_parts();
	if ( null === $note || ! function_exists( 'mankai_dashboard_overview_render_remind_row' ) ) {
		return;
	}
	mankai_dashboard_overview_render_remind_row(
		array(
			'id'    => 'cp-ov-golden-hour',
			'icon'  => 'sun',
			'title' => $note['title'],
			'desc'  => $note['desc'],
		),
		static function () use ( $note ) {
			echo '<div class="cp-ov-remind__actions">';
			if ( '' !== $note['settings_url'] ) {
				echo '<a class="crm-btn crm-btn--primary crm-btn--sm" href="' . esc_url( $note['settings_url'] ) . '">' . esc_html( $note['settings_label'] ) . '</a>';
			}
			echo '<a class="crm-btn crm-btn--ghost crm-btn--sm" href="' . esc_url( $note['dismiss_url'] ) . '">' . esc_html( $note['dismiss_label'] ) . '</a>';
			echo '</div>';
		}
	);
}

/**
 * Dismiss: the note is not shown again.
 *
 * @return void
 */
function mankai_cal_location_notice_handle_dismiss() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 403 ) );
	}
	check_admin_referer( 'mankai_cal_location_notice_dismiss' );
	update_option( MANKAI_CAL_LOCATION_NOTICE_OPTION, 'dismissed', false );
	wp_safe_redirect( function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( '' ) : admin_url() );
	exit;
}
