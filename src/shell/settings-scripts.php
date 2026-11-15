<?php
/**
 * Settings page (route settings): its scripts (assets/js/settings*.js) and their data. Each prints
 * where the page needs it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The weekly hours form's script (Booking > Availability), after the form.
 *
 * @return void
 */
function mankai_admin_portal_settings_print_availability_script() {
	mankai_portal_print_script_file(
		'mankai-settings-availability',
		'assets/js/settings-availability.js',
		array(
			'cpSettingsAvailability' => array(
				'ajaxUrl'    => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
				'nonce'      => wp_create_nonce( 'mankai_cal_nonce' ),
				'savedTitle' => __( 'Saved', 'mankai-crm' ),
				'saved'      => __( 'Your hours are saved. The calendar uses them now.', 'mankai-crm' ),
				'failed'     => __( 'Your hours couldn’t be saved. Try again.', 'mankai-crm' ),
			),
		)
	);
}

/**
 * The watermark's script (Gallery > Image protection): the live preview. It starts only when its
 * data is on the page, so the data just says so. ("Update galleries" is gone: a saved change shows
 * on the next photo anyone opens, galleries/watermark-serve.php.)
 *
 * @return void
 */
function mankai_admin_portal_settings_print_watermark_script() {
	mankai_portal_print_script_file(
		'mankai-settings-watermark',
		'assets/js/settings-watermark.js',
		array(
			'cpSettingsWatermark' => array( 'live' => true ),
		)
	);
}

/**
 * Gallery > Image protection's "Apply package access" button (assets/js/gallery-expiry.js, shared
 * with the gallery editor's closing-date pills).
 *
 * @return void
 */
function mankai_admin_portal_settings_print_gallery_expiry_script() {
	if ( function_exists( 'mankai_portal_gallery_expiry_script_data' ) ) {
		mankai_portal_print_script_file( 'mankai-gallery-expiry', 'assets/js/gallery-expiry.js', array( 'cpGalleryExpiry' => mankai_portal_gallery_expiry_script_data() ) );
	}
}

/**
 * The login page's script (the live preview), after its panels.
 *
 * @param string $not_set          What the summary shows for an empty heading.
 * @param bool   $registration_on  Whether clients can create their own account.
 * @param string $registration_off What the summary shows for Create account while it is off.
 * @return void
 */
function mankai_admin_portal_settings_print_login_script( $not_set, $registration_on, $registration_off ) {
	mankai_portal_print_script_file(
		'mankai-settings-login',
		'assets/js/settings-login.js',
		array(
			'cpSettingsLogin' => array(
				'logo'     => __( 'Logo', 'mankai-crm' ),
				// What the login page shows while its own Logo box is empty.
				'mainLogo' => function_exists( 'mankai_portal_get_client_logo_url' ) ? esc_url_raw( (string) mankai_portal_get_client_logo_url( 'light' ) ) : '',
			),
		)
	);
	/**
	 * Fires right after the login page's script: Mankai Pro prints the script that keeps the preview
	 * in step with its panels (src/pro/login-design/).
	 *
	 * @param string $not_set          What the summary shows for an empty heading.
	 * @param bool   $registration_on  Whether clients can create their own account.
	 * @param string $registration_off What the summary shows for Create account while it is off.
	 */
	do_action( 'mankai_admin_portal_settings_login_scripts', $not_set, $registration_on, $registration_off );
}

/**
 * The scripts every Settings page uses, at the end of the page: the slide-in
 * panels, then everything else (settings.js).
 *
 * @return void
 */
function mankai_admin_portal_settings_print_script() {
	wp_enqueue_media(); // The logo, watermark and login photo pickers open the media modal.
	mankai_portal_print_script_file( 'mankai-settings-drawers', 'assets/js/settings-drawers.js' );
	mankai_portal_print_script_file( 'mankai-settings', 'assets/js/settings.js', array( 'cpSettings' => mankai_admin_portal_settings_script_data() ) );
}
