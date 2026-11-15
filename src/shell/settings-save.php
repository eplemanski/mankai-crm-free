<?php
/**
 * Settings: saving the shared settings form (admin-ajax action
 * mankai_admin_portal_save_settings).
 *
 * Every page posts `cps[_tab]` and only its own fields, so each save step
 * below touches a field only when the page posted it: saving one page never
 * resets another page's settings. Pages that share an option (the Billing &
 * Tax pages, the four Gallery pages, the two Testimonials pages)
 * share a step, and within it every field is guarded the same way.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The save step a posted page runs: pages that share an option share a step.
 *
 * @param string $tab Posted page slug.
 * @return string
 */
function mankai_admin_portal_settings_save_group( $tab ) {
	foreach ( array( 'invoicing', 'gallery', 'testimonials' ) as $prefix ) {
		if ( 0 === strpos( (string) $tab, $prefix . '-' ) ) {
			return $prefix;
		}
	}
	return (string) $tab;
}

/**
 * Save the posted Settings page, then return to it.
 *
 * Merges the page's `cps` fields into MANKAI_PORTAL_OPT_PORTAL_FOUNDATION and runs
 * mankai_portal_sanitize_portal_foundation_settings() over the whole option.
 * Settings kept in other options (login page, gallery protection and pricing,
 * print shipping, testimonials, email identity) are written by their steps.
 *
 * @return void
 */
function mankai_admin_portal_handle_save_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_admin_portal_settings', 'cp_admin_portal_settings_nonce' );

	$data  = isset( $_POST['cps'] ) && is_array( $_POST['cps'] ) ? wp_unslash( $_POST['cps'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitised where a save step reads it, and mankai_portal_sanitize_portal_foundation_settings() cleans the whole tree before it is saved.
	$extra = array();
	foreach ( mankai_admin_portal_settings_posted_extra_keys() as $key ) {
		if ( isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ) {
			$extra[ $key ] = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by the save step that reads it (mankai_portal_sanitize_upsell_pricing(), a fixed list and sanitize_textarea_field()).
		}
	}
	$tab = mankai_admin_portal_settings_save_posted( $data, $extra );

	$redirect = mankai_admin_portal_get_settings_tab_url( $tab, array( 'cp_settings_saved' => '1' ) );
	if ( function_exists( 'mankai_portal_safe_redirect_nocache' ) ) {
		mankai_portal_safe_redirect_nocache( $redirect );
	}
	wp_safe_redirect( $redirect );
	exit;
}

/**
 * Save one Settings page's posted fields: the work the form handler does after its nonce and permission checks,
 * shared with the browser-drawn page's save (src/app/resources/settings.php), so both leave every option the same.
 *
 * @param array<string,mixed> $data  The page's `cps` fields, unslashed (as a posted form holds them).
 * @param array<string,mixed> $extra The page's fields outside `cps`, unslashed (mankai_admin_portal_settings_posted_extra_keys()).
 * @return string The page that was saved.
 */
function mankai_admin_portal_settings_save_posted( array $data, array $extra = array() ) {
	$tab = sanitize_key( $data['_tab'] ?? 'general' );
	if ( ! in_array( $tab, mankai_admin_portal_settings_tabs_ordered(), true ) ) {
		$tab = 'general';
	}

	/**
	 * A module's Settings page saves its own option here: the page, the `cps` fields and the fields outside `cps`.
	 *
	 * @param string              $tab   Posted page slug.
	 * @param array<string,mixed> $data  The page's `cps` fields, unslashed.
	 * @param array<string,mixed> $extra The page's fields outside `cps`, unslashed.
	 */
	do_action( 'mankai_admin_portal_settings_page_save', $tab, $data, $extra );

	$opt_key  = defined( 'MANKAI_PORTAL_OPT_PORTAL_FOUNDATION' ) ? MANKAI_PORTAL_OPT_PORTAL_FOUNDATION : 'mankai_portal_portal_foundation_settings';
	$settings = get_option( $opt_key, array() );
	$settings = is_array( $settings ) ? $settings : array();
	foreach ( array( 'shell', 'routing', 'booking', 'features', 'support_page', 'invoicing' ) as $group ) {
		if ( ! isset( $settings[ $group ] ) || ! is_array( $settings[ $group ] ) ) {
			$settings[ $group ] = array();
		}
	}

	$steps = array(
		'general'         => 'mankai_admin_portal_settings_save_general',
		'portal'          => 'mankai_admin_portal_settings_save_portal',
		'login'           => 'mankai_admin_portal_settings_save_login',
		'routing'         => 'mankai_admin_portal_settings_save_links',
		'booking-page'    => 'mankai_admin_portal_settings_save_booking_page',
		'invoicing'       => 'mankai_admin_portal_settings_save_invoicing',
		'payments'        => 'mankai_admin_portal_settings_save_integrations',
		'gallery'         => 'mankai_admin_portal_settings_save_gallery',
		'testimonials'    => 'mankai_admin_portal_settings_save_testimonials',
		'data-management' => 'mankai_admin_portal_settings_save_data_management',
	);
	$step  = $steps[ mankai_admin_portal_settings_save_group( $tab ) ] ?? '';
	if ( '' !== $step ) {
		$settings = call_user_func( $step, $settings, $data, $extra );
	}

	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		$settings['currency'] = 'USD';
	}
	if ( function_exists( 'mankai_portal_sanitize_portal_foundation_settings' ) ) {
		$settings = mankai_portal_sanitize_portal_foundation_settings( $settings );
	}
	update_option( $opt_key, $settings, false );
	if ( function_exists( 'mankai_portal_invalidate_foundation_option_cache' ) ) {
		mankai_portal_invalidate_foundation_option_cache();
	}
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		mankai_portal_get_portal_foundation_settings( true );
	}
	return $tab;
}

/**
 * General: studio name, email, time zone, legal details, logos, which
 * features are on and the WordPress changes switch.
 *
 * The name and email are also what invoices, quotes, contracts and emails
 * print (the email settings' business name and email, which the setup wizard
 * writes too), so changing them here changes them there. So are the legal
 * details: the name and tax ID go to `invoicing.business`, the address and
 * phone to the website identity.
 *
 * @param array<string,mixed> $settings Foundation settings.
 * @param array<string,mixed> $data     Posted `cps` fields, unslashed.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_save_general( array $settings, array $data ) {
	$identity = array();
	if ( isset( $data['brand_text'] ) ) {
		$name                            = sanitize_text_field( (string) $data['brand_text'] );
		$settings['shell']['brand_text'] = $name;
		if ( '' !== $name ) {
			$identity['email_business_name'] = $name;
		}
	}
	mankai_admin_portal_sync_general_tab_to_studio_identity( $data );
	$settings = mankai_admin_portal_settings_save_legal_details( $settings, $data );
	if ( isset( $data['studio_email'] ) ) {
		$email                                     = sanitize_email( (string) $data['studio_email'] );
		$email                                     = is_email( $email ) ? $email : '';
		$identity['admin_test_email']              = $email;
		$settings['support_page']['support_email'] = $email;
	}
	if ( $identity && function_exists( 'mankai_portal_setup_wizard_save_email_identity' ) ) {
		mankai_portal_setup_wizard_save_email_identity( $identity );
	}

	if ( isset( $data['timezone'] ) && function_exists( 'mankai_portal_setup_wizard_clean_timezone' ) ) {
		$timezone = mankai_portal_setup_wizard_clean_timezone( $data['timezone'] );
		if ( '' !== $timezone && get_option( 'timezone_string' ) !== $timezone ) {
			update_option( 'timezone_string', $timezone );
		}
	}

	foreach ( array( 'logo_url', 'logo_url_light' ) as $key ) {
		if ( isset( $data[ $key ] ) ) {
			$settings['shell'][ $key ] = esc_url_raw( (string) $data[ $key ] );
		}
	}

	if ( isset( $data['modules'] ) && is_array( $data['modules'] ) && function_exists( 'mankai_portal_modules_prepare_feature_update' ) ) {
		$flags    = array(
			'sessions'  => '1',
			'galleries' => ! empty( $data['modules']['galleries'] ) ? '1' : '0',
			'print'     => ! empty( $data['modules']['print'] ) ? '1' : '0',
		);
		$prepared = mankai_portal_modules_prepare_feature_update( $settings['features'], $flags );
		if ( ! empty( $prepared['ok'] ) && is_array( $prepared['features'] ?? null ) ) {
			$settings['features'] = $prepared['features'];
		}
	}

	if ( isset( $data['wp_changes'] ) ) {
		update_option( MANKAI_PORTAL_OPT_WP_CHANGES, ! empty( $data['wp_changes'] ) ? '1' : '0', true );
	}

	if ( isset( $data['login_credit'] ) ) {
		update_option( 'mankai_portal_login_credit', '1' === sanitize_key( (string) $data['login_credit'] ) ? '1' : '0', true );
	}

	return $settings;
}

/**
 * Mirror the General page's Business name, and the Legal details card's
 * address and phone, into the public-site identity row.
 *
 * The identity row (option `mankai_canvas_identity`, the name sites already store it
 * under) once had its own settings tab, which let the studio name drift from
 * `shell.brand_text`. Business name keeps posting as `cps[brand_text]` (the
 * portal, invoice and email consumers read `shell.brand_text`) and is copied
 * here into `studio_name`, so the `mankai_canvas_identity` row that the widgets
 * and the Photography Theme read does not go stale. The copy is one-directional and runs on a General save.
 * The address and phone (`cps[legal][address]`, `cps[legal][phone]`) have no
 * other home: this row is the one place they live, and invoices read them
 * from it (src/features/invoices/business-details.php).
 *
 * Every write goes through mankai_website_update_identity(), which merges over the
 * current row and runs mankai_website_sanitize_identity(), so keys General does not
 * expose (email, hours, social links, logo ids, the header CTA, the
 * newsletter URL) survive. A posted `identity[]` (the retired Contact details
 * and Social links fields) is never read.
 *
 * @param array<string,mixed> $data Unslashed `cps` payload from the General page.
 * @return void
 */
function mankai_admin_portal_sync_general_tab_to_studio_identity( $data ) {
	$data    = is_array( $data ) ? $data : array();
	$legal   = isset( $data['legal'] ) && is_array( $data['legal'] ) ? $data['legal'] : array();
	$partial = array();
	if ( isset( $data['brand_text'] ) ) {
		$partial['studio_name'] = (string) $data['brand_text'];
	}
	foreach ( array( 'address', 'phone' ) as $key ) {
		if ( isset( $legal[ $key ] ) ) {
			$partial[ $key ] = (string) $legal[ $key ];
		}
	}
	if ( ! $partial ) {
		return;
	}
	if ( ! function_exists( 'mankai_website_update_identity' ) ) {
		return;
	}

	$saved = mankai_website_update_identity( $partial );
	do_action( 'mankai_website_identity_saved', $saved );
}

/**
 * Legal details: the legal business name and the tax ID, into `invoicing.business`.
 *
 * Each field is written only when the page posted it. The address and phone
 * go to the website identity (mankai_admin_portal_sync_general_tab_to_studio_identity()).
 *
 * @param array<string,mixed> $settings Foundation settings.
 * @param array<string,mixed> $data     Posted `cps` fields, unslashed.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_save_legal_details( array $settings, array $data ) {
	if ( ! isset( $data['legal'] ) || ! is_array( $data['legal'] ) || ! function_exists( 'mankai_portal_sanitize_invoicing_business' ) ) {
		return $settings;
	}
	$business = is_array( $settings['invoicing']['business'] ?? null ) ? $settings['invoicing']['business'] : array();
	foreach ( array(
		'name'         => 'legal_name',
		'tax_id_label' => 'tax_id_label',
		'tax_id'       => 'tax_id',
	) as $field => $key ) {
		if ( isset( $data['legal'][ $field ] ) ) {
			$business[ $key ] = (string) $data['legal'][ $field ];
		}
	}
	$settings['invoicing']['business'] = mankai_portal_sanitize_invoicing_business( $business );
	return $settings;
}

/**
 * Client portal: who can register, and the portal menu's logout button.
 *
 * Allow registration is stored with the login page (the row
 * mankai_portal_login_registration_override() reads). The presence marker keeps
 * "switched off" apart from "not on this form".
 *
 * @param array<string,mixed> $settings Foundation settings.
 * @param array<string,mixed> $data     Posted `cps` fields, unslashed.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_save_portal( array $settings, array $data ) {
	if ( isset( $data['show_logout'] ) ) {
		$settings['shell']['show_logout'] = absint( $data['show_logout'] ) ? 1 : 0;
	}
	if ( ! empty( $data['login_registration_present'] ) ) {
		mankai_admin_portal_settings_update_login_row( array( 'registration_enabled' => ! empty( $data['login_registration'] ) ) );
	}
	return $settings;
}

/**
 * Merge keys into the login page's option row, leaving every other key alone.
 *
 * @param array<string,mixed> $values Keys to set.
 * @return void
 */
function mankai_admin_portal_settings_update_login_row( array $values ) {
	$key = defined( 'MANKAI_PORTAL_OPT_LOGIN' ) ? MANKAI_PORTAL_OPT_LOGIN : 'mankai_portal_login_settings';
	$row = get_option( $key, array() );
	$row = is_array( $row ) ? $row : array();
	update_option( $key, array_merge( $row, $values ), false );
}

/**
 * Login page: the login row, from the page's panels and its header switch.
 *
 * Free saves its own keys (on or off, address, logo, button colors, sign-in codes) and carries
 * every other key of the row forward untouched, so a studio's saved look (layout, fonts, button
 * shape, spacing, screen text, background photos) is never wiped by a save, whether or not the
 * advanced design is available. The filter is where Mankai Pro writes those keys
 * (src/pro/login-design/settings-save.php).
 *
 * The login address (Links & embeds) and Allow registration (Client portal)
 * are edited on other pages, so they carry forward.
 *
 * @param array<string,mixed> $settings Foundation settings.
 * @param array<string,mixed> $data     Posted `cps` fields, unslashed.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_save_login( array $settings, array $data ) {
	$key    = defined( 'MANKAI_PORTAL_OPT_LOGIN' ) ? MANKAI_PORTAL_OPT_LOGIN : 'mankai_portal_login_settings';
	$stored = get_option( $key, array() );
	$stored = is_array( $stored ) ? $stored : array();
	$color  = static function ( $field, $fallback ) use ( $data ) {
		$hex = sanitize_hex_color( (string) ( $data[ $field ] ?? '' ) );
		return $hex ? $hex : $fallback;
	};

	$row = array_merge(
		$stored,
		array(
			'enabled'              => ! empty( $data['login_enabled'] ),
			'login_slug'           => isset( $data['login_slug'] ) ? mankai_portal_login_save_slug( (string) $data['login_slug'], (string) ( $stored['login_slug'] ?? '' ), (string) ( $settings['routing']['base_slug'] ?? 'account' ), (string) ( $settings['booking']['base_slug'] ?? 'book' ) ) : sanitize_title( (string) ( $stored['login_slug'] ?? 'access' ) ),
			'registration_enabled' => ! empty( $stored['registration_enabled'] ),
			'logo_url'             => esc_url_raw( (string) ( $data['login_logo_url'] ?? '' ) ),
			'logo_id'              => absint( $data['login_logo_id'] ?? 0 ),
			'color_primary'        => $color( 'login_color_primary', '#0a0a0a' ),
			'color_primary_hover'  => $color( 'login_color_primary_hover', '#262626' ),
			'email_codes'          => isset( $data['login_email_codes'] ) ? ! empty( $data['login_email_codes'] ) : ( ! array_key_exists( 'email_codes', $stored ) || ! empty( $stored['email_codes'] ) ),
		)
	);

	/**
	 * Filters the login row before the Login page saves it: Mankai Pro writes the advanced design keys
	 * (layout, fonts, button shape, spacing, screen text, background photos) from the posted fields.
	 *
	 * @param array<string,mixed> $row    The row to save: what is stored, with this save's free keys on top.
	 * @param array<string,mixed> $data   Posted `cps` fields, unslashed.
	 * @param array<string,mixed> $stored The row as stored before this save.
	 */
	$row = apply_filters( 'mankai_admin_portal_settings_login_row', $row, $data, $stored );
	update_option( $key, $row, false );
	return $settings;
}

/**
 * Links & embeds: the portal, login and booking page addresses.
 *
 * @param array<string,mixed> $settings Foundation settings.
 * @param array<string,mixed> $data     Posted `cps` fields, unslashed.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_save_links( array $settings, array $data ) {
	if ( isset( $data['base_slug'] ) ) {
		$slug = sanitize_title( trim( (string) $data['base_slug'], '/' ) );
		if ( '' !== $slug ) {
			$settings['routing']['base_slug'] = $slug;
		}
	}
	if ( isset( $data['booking']['base_slug'] ) ) {
		$slug = sanitize_title( trim( (string) $data['booking']['base_slug'], '/' ) );
		if ( '' !== $slug ) {
			$settings['booking']['base_slug'] = $slug;
		}
	}
	// Blank falls back to wp-login.php. One that would hide the portal or booking page, or that WordPress answers first, isn't saved.
	if ( isset( $data['login_slug'] ) ) {
		$login = mankai_portal_login_get_settings();
		$slug  = mankai_portal_login_save_slug( (string) $data['login_slug'], (string) ( $login['login_slug'] ?? '' ), (string) ( $settings['routing']['base_slug'] ?? 'account' ), (string) ( $settings['booking']['base_slug'] ?? 'book' ) );
		mankai_admin_portal_settings_update_login_row( array( 'login_slug' => $slug ) );
	}
	return $settings;
}

/**
 * Booking page: its heading and intro, and where clients go after booking.
 *
 * @param array<string,mixed> $settings Foundation settings.
 * @param array<string,mixed> $data     Posted `cps` fields, unslashed.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_save_booking_page( array $settings, array $data ) {
	$raw = isset( $data['booking'] ) && is_array( $data['booking'] ) ? $data['booking'] : array();
	if ( isset( $raw['services_title'] ) ) {
		$settings['booking']['services_title'] = sanitize_text_field( (string) $raw['services_title'] );
	}
	if ( isset( $raw['services_intro'] ) ) {
		$settings['booking']['services_intro'] = sanitize_textarea_field( (string) $raw['services_intro'] );
	}
	if ( isset( $raw['default_redirect'] ) ) {
		$settings['booking']['default_redirect'] = esc_url_raw( (string) $raw['default_redirect'] );
	}
	/**
	 * The Booking page was saved: cards added through mankai_admin_portal_settings_booking_card_nodes save their
	 * own fields here. The handler checked the nonce and manage_options.
	 *
	 * @param array<string,mixed> $data Posted `cps` fields, unslashed.
	 */
	do_action( 'mankai_admin_portal_settings_booking_page_saved', $data );
	return $settings;
}

/**
 * Billing & Tax (Invoices & quotes, Payment plans, Tax & currency; Tips saves through its own hook).
 *
 * @param array<string,mixed> $settings Foundation settings.
 * @param array<string,mixed> $data     Posted `cps` fields, unslashed.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_save_invoicing( array $settings, array $data ) {
	if ( isset( $data['invoicing'] ) && is_array( $data['invoicing'] ) ) {
		$settings['invoicing'] = mankai_admin_portal_settings_merge_posted_invoicing( $settings['invoicing'], $data['invoicing'] );
		// The Payment reminders switch is the studio's answer (the Overview offers "Turn on" while it's off).
		if ( isset( $data['invoicing']['reminders']['enabled'] ) && function_exists( 'mankai_portal_pay_reminders_record_choice' ) ) {
			mankai_portal_pay_reminders_record_choice( ! empty( $data['invoicing']['reminders']['enabled'] ) );
		}
		if ( isset( $data['invoicing']['reminders']['late_days'] ) && function_exists( 'mankai_admin_portal_settings_note_late_days' ) ) {
			mankai_admin_portal_settings_note_late_days( $data['invoicing']['reminders']['late_days'] );
		}
	}
	// Stored under `booking` (pay-in-full and deposit balance), edited on Payment plans.
	if ( isset( $data['booking']['pay_in_full_balance_due_days_before_session'] ) ) {
		$settings['booking']['pay_in_full_balance_due_days_before_session'] = min( 365, max( 0, absint( $data['booking']['pay_in_full_balance_due_days_before_session'] ) ) );
	}
	if ( isset( $data['currency'] ) ) {
		$currency  = strtoupper( sanitize_text_field( (string) $data['currency'] ) );
		$supported = function_exists( 'mankai_portal_get_supported_currencies' ) ? mankai_portal_get_supported_currencies() : array( $currency => true );
		if ( isset( $supported[ $currency ] ) ) {
			$settings['currency'] = $currency;
		}
	}
	// The presence marker tells "every preset removed" apart from "not on this
	// page"; an empty list comes back as the defaults from the sanitizer.
	if ( ! empty( $data['payment_plan_presets_present'] ) ) {
		$settings['payment_plan_presets'] = isset( $data['payment_plan_presets'] ) && is_array( $data['payment_plan_presets'] )
			? array_values( $data['payment_plan_presets'] )
			: array();
	}
	return $settings;
}

/**
 * Integrations: the payment processor keys and which one is live, and the
 * calendar feed's privacy mode (option mankai_cal_ics_busy_only).
 *
 * @param array<string,mixed> $settings Foundation settings.
 * @param array<string,mixed> $data     Posted `cps` fields, unslashed.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_save_integrations( array $settings, array $data ) {
	if ( function_exists( 'mankai_portal_persist_payment_gateway_options_from_flat' ) ) {
		mankai_portal_persist_payment_gateway_options_from_flat( $data );
	}
	if ( ! empty( $data['cal_ics_present'] ) ) {
		if ( ! empty( $data['cal_ics_busy_only'] ) ) {
			update_option( 'mankai_cal_ics_busy_only', '1', false );
		} else {
			delete_option( 'mankai_cal_ics_busy_only' );
		}
	}
	return $settings;
}

/**
 * Gallery (Image protection, Upselling, Print shipping, Uploads). Each writes
 * its own option, and only when its page posted it: saving Print shipping used
 * to turn image protection off and zero the upsell prices. Image protection also
 * holds what a gallery shows after its closing date
 * (mankai_portal_gallery_expired_mode: closed, the default, or view_only); Uploads
 * the largest photo (mankai_portal_gallery_max_photo_mb).
 *
 * @param array<string,mixed> $settings Foundation settings.
 * @param array<string,mixed> $data     Posted `cps` fields, unslashed.
 * @param array<string,mixed> $extra    Posted fields outside `cps`, unslashed (mankai_admin_portal_settings_posted_extra_keys()).
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_save_gallery( array $settings, array $data, array $extra = array() ) {
	if ( isset( $data['gallery_expired_mode'] ) ) {
		update_option( 'mankai_portal_gallery_expired_mode', 'view_only' === $data['gallery_expired_mode'] ? 'view_only' : 'closed', false );
	}
	if ( isset( $data['gallery_max_photo_mb'] ) ) {
		// Uploads: the largest photo, in MB (galleries/ingest-types.php reads it). Empty keeps 200.
		$mb = absint( $data['gallery_max_photo_mb'] );
		update_option( 'mankai_portal_gallery_max_photo_mb', $mb > 0 ? min( $mb, 4096 ) : 200, false );
	}
	if ( isset( $data['gal_protect'] ) || isset( $data['gal_devtools'] ) ) {
		$legacy = get_option( 'mankai_portal_foundation', array() );
		$legacy = is_array( $legacy ) ? $legacy : array();
		if ( isset( $data['gal_protect'] ) ) {
			$legacy['gallery_global_protection'] = ! empty( $data['gal_protect'] ) ? '1' : '0';
		}
		if ( isset( $data['gal_devtools'] ) ) {
			$legacy['gallery_devtools_protection'] = ! empty( $data['gal_devtools'] ) ? '1' : '0';
		}
		update_option( 'mankai_portal_foundation', $legacy, false );
	}
	if ( isset( $data['wm'] ) && is_array( $data['wm'] ) && function_exists( 'mankai_portal_save_watermark_settings' ) ) {
		mankai_portal_save_watermark_settings( $data['wm'] );
	}

	if ( isset( $extra['cp_selection_pricing'] ) && is_array( $extra['cp_selection_pricing'] ) && function_exists( 'mankai_portal_sanitize_upsell_pricing' ) ) {
		update_option( 'mankai_portal_selection_pricing', mankai_portal_sanitize_upsell_pricing( $extra['cp_selection_pricing'] ), false );
	}
	if ( isset( $extra['cp_print_shipping'] ) && is_array( $extra['cp_print_shipping'] ) ) {
		$ship = $extra['cp_print_shipping'];
		update_option(
			'mankai_portal_print_shipping',
			array(
				'mode'        => in_array( $ship['mode'] ?? '', array( 'direct', 'intercept' ), true ) ? $ship['mode'] : 'direct',
				'client_note' => sanitize_textarea_field( (string) ( $ship['client_note'] ?? '' ) ),
			),
			false
		);
	}
	/**
	 * The Gallery pages were saved: cards added through mankai_admin_portal_settings_gallery_uploads_card_nodes save
	 * their own fields here. The handler checked the nonce and manage_options.
	 *
	 * @param array<string,mixed> $extra Posted fields outside `cps`, unslashed.
	 */
	do_action( 'mankai_admin_portal_settings_gallery_uploads_saved', $extra );

	return $settings;
}

/**
 * The posted fields some Settings pages carry outside `cps` (Upselling's `cp_selection_pricing`, Print shipping's
 * `cp_print_shipping`): their names.
 *
 * @return string[]
 */
function mankai_admin_portal_settings_posted_extra_keys() {
	/**
	 * Filters the names of the fields a Settings page posts outside `cps`: a module that adds a card to a page
	 * names the fields of its card here, so both the form's handler and the browser-drawn page's save hand them on.
	 *
	 * @param string[] $keys Field names.
	 */
	$keys = apply_filters( 'mankai_admin_portal_settings_posted_extra_keys', array( 'cp_selection_pricing', 'cp_print_shipping' ) );
	return array_values( array_filter( (array) $keys, 'is_string' ) );
}

/**
 * Testimonials (Thank-you reward, Google review): one option, each page posts a part.
 *
 * @param array<string,mixed> $settings Foundation settings.
 * @param array<string,mixed> $data     Posted `cps` fields, unslashed.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_save_testimonials( array $settings, array $data ) {
	if ( isset( $data['tm_inc'] ) && is_array( $data['tm_inc'] ) && function_exists( 'mankai_testimonial_incentive_save_settings' ) && function_exists( 'mankai_website_testimonial_incentive_posted_settings' ) ) {
		mankai_testimonial_incentive_save_settings( mankai_website_testimonial_incentive_posted_settings( $data['tm_inc'] ) );
	}
	return $settings;
}

/**
 * Data management: delete all data when the plugin is deleted.
 *
 * @param array<string,mixed> $settings Foundation settings.
 * @param array<string,mixed> $data     Posted `cps` fields, unslashed.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_save_data_management( array $settings, array $data ) {
	if ( isset( $data['wipe_on_uninstall'] ) ) {
		update_option( 'mankai_portal_wipe_on_uninstall', ! empty( $data['wipe_on_uninstall'] ) ? 1 : 0 );
	}
	return $settings;
}
