<?php
/**
 * Setup wizard: everything the steps show, read once per page load.
 *
 * Values the studio has not set yet are prefilled from WordPress (site name,
 * admin email, timezone), so most steps only need a check and a Continue.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * All wizard state, flat.
 *
 * @return array<string,mixed>
 */
function mankai_portal_setup_wizard_state() {
	$settings = mankai_portal_get_portal_foundation_settings();
	$settings = is_array( $settings ) ? $settings : array();

	return array_merge(
		mankai_portal_setup_wizard_state_general(),
		mankai_portal_setup_wizard_state_studio( $settings ),
		mankai_portal_setup_wizard_state_money( $settings ),
		mankai_portal_setup_wizard_state_payments(),
		mankai_portal_setup_wizard_state_links()
	);
}

/**
 * Who is setting up, first run or re-run, and the plan.
 *
 * @return array<string,mixed>
 */
function mankai_portal_setup_wizard_state_general() {
	$is_rerun = '1' === (string) get_option( MANKAI_PORTAL_OPT_WIZARD_DONE, '' );
	$user     = wp_get_current_user();
	$first    = $user ? trim( (string) $user->first_name ) : '';
	if ( '' === $first && $user ) {
		$first = trim( (string) $user->display_name );
	}
	/**
	 * Filters the plan the wizard's rail names. The free build names none; the separate Mankai Pro plugin names its own.
	 *
	 * @param array{active:bool,label:string} $plan Whether a paid plan is active, and its name.
	 */
	$plan = (array) apply_filters(
		'mankai_portal_setup_wizard_plan',
		array(
			'active' => false,
			'label'  => '',
		)
	);
	$crm  = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url() : admin_url( 'admin.php?page=mankai' );

	return array(
		'is_rerun'    => $is_rerun,
		'first_name'  => $first,
		'plan_active' => ! empty( $plan['active'] ),
		'plan_label'  => (string) ( $plan['label'] ?? '' ),
		// Until the wizard is finished every CRM page sends people back here.
		'exit_url'    => $is_rerun ? $crm : admin_url(),
	);
}

/**
 * Studio name, client-facing email, timezone, modules and logos.
 *
 * @param array<string,mixed> $settings Foundation settings.
 * @return array<string,mixed>
 */
function mankai_portal_setup_wizard_state_studio( array $settings ) {
	$shell  = is_array( $settings['shell'] ?? null ) ? $settings['shell'] : array();
	$config = function_exists( 'mankai_portal_email_events_get_config' ) ? mankai_portal_email_events_get_config() : array();
	$global = is_array( $config['global'] ?? null ) ? $config['global'] : array();

	$name = trim( (string) ( $shell['brand_text'] ?? '' ) );
	if ( '' === $name ) {
		$name = trim( (string) ( $global['email_business_name'] ?? '' ) );
	}
	if ( '' === $name ) {
		$name = (string) get_bloginfo( 'name' );
	}
	$email = sanitize_email( (string) ( $global['admin_test_email'] ?? '' ) );
	if ( '' === $email ) {
		$email = (string) get_option( 'admin_email', '' );
	}

	// First run offers everything on, as the stored defaults are.
	$is_rerun = '1' === (string) get_option( MANKAI_PORTAL_OPT_WIZARD_DONE, '' );
	$module   = static function ( $key ) use ( $is_rerun ) {
		return ! $is_rerun || ! function_exists( 'mankai_portal_module_enabled' ) || (bool) mankai_portal_module_enabled( $key );
	};

	return array(
		'studio_name'    => $name,
		'studio_email'   => $email,
		'timezone'       => (string) get_option( 'timezone_string', '' ),
		'galleries_on'   => $module( 'galleries' ),
		'print_on'       => $module( 'print' ),
		'logo_url'       => (string) ( $shell['logo_url'] ?? '' ),
		'logo_url_light' => (string) ( $shell['logo_url_light'] ?? '' ),
	);
}

/**
 * Currency, sales tax and balance due.
 *
 * The currency list is the same choke point every other currency picker reads
 * (mankai_portal_get_supported_currencies()), so any pick is one the save keeps.
 *
 * @param array<string,mixed> $settings Foundation settings.
 * @return array<string,mixed>
 */
function mankai_portal_setup_wizard_state_money( array $settings ) {
	$options = function_exists( 'mankai_portal_get_supported_currencies' )
		? mankai_portal_get_supported_currencies()
		: array(
			'USD' => array(
				'name'     => __( 'US Dollar', 'mankai-crm' ),
				'symbol'   => '$',
				'decimals' => 2,
			),
		);

	// A stored code the list doesn't offer would leave the browser showing the first option.
	$currency = (string) ( $settings['currency'] ?? 'USD' );
	if ( ! isset( $options[ $currency ] ) ) {
		$currency = isset( $options['USD'] ) ? 'USD' : (string) array_key_first( $options );
	}

	$paypal = array();
	foreach ( array_keys( $options ) as $code ) {
		if ( ! function_exists( 'mankai_portal_gateway_paypal_currency_supported' ) || mankai_portal_gateway_paypal_currency_supported( $code ) ) {
			$paypal[] = (string) $code;
		}
	}

	$invoicing = is_array( $settings['invoicing'] ?? null ) ? $settings['invoicing'] : array();
	$booking   = is_array( $settings['booking'] ?? null ) ? $settings['booking'] : array();
	$rate      = (string) ( $invoicing['sales_tax_rate_percent'] ?? '0' );
	$label     = trim( (string) ( $invoicing['sales_tax_label'] ?? '' ) );

	return array(
		'currency'          => $currency,
		'currency_options'  => $options,
		'usd_lock'          => function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only(),
		'paypal_currencies' => $paypal,
		'tax_on'            => (float) $rate > 0,
		'tax_rate'          => (float) $rate > 0 ? $rate : '',
		'tax_label'         => '' !== $label ? $label : __( 'Sales tax', 'mankai-crm' ),
		'balance_days'      => (int) ( $booking['pay_in_full_balance_due_days_before_session'] ?? 14 ),
	);
}

/**
 * Which provider is connected, the public keys, and which secrets are stored.
 *
 * Secrets never reach the page: only whether one is saved.
 *
 * @return array<string,mixed>
 */
function mankai_portal_setup_wizard_state_payments() {
	$gateway = (string) get_option( MANKAI_PORTAL_OPT_PAYMENT_GATEWAY, 'paypal' );
	$gateway = in_array( $gateway, array( 'stripe', 'paypal' ), true ) ? $gateway : 'paypal';

	$stripe_pk     = (string) get_option( MANKAI_PORTAL_OPT_STRIPE_PK, '' );
	$paypal_client = (string) get_option( MANKAI_PORTAL_OPT_PAYPAL_CLIENT_ID, '' );
	$has_stripe_sk = '' !== (string) mankai_portal_gateway_secret_get( MANKAI_PORTAL_OPT_STRIPE_SK );
	$has_keys      = ( '' !== $stripe_pk && $has_stripe_sk ) || '' !== $paypal_client;

	return array(
		'gateway'            => $has_keys ? $gateway : 'skip',
		'stripe_pk'          => $stripe_pk,
		'stripe_mode'        => 'live' === get_option( MANKAI_PORTAL_OPT_STRIPE_MODE, 'test' ) ? 'live' : 'test',
		'has_stripe_sk'      => $has_stripe_sk,
		'has_stripe_wh'      => '' !== (string) mankai_portal_gateway_secret_get( MANKAI_PORTAL_OPT_STRIPE_WEBHOOK_SECRET ),
		'stripe_webhook_url' => mankai_portal_stripe_webhook_url(),
		'paypal_client_id'   => $paypal_client,
		'paypal_mode'        => 'live' === get_option( MANKAI_PORTAL_OPT_PAYPAL_MODE, 'sandbox' ) ? 'live' : 'sandbox',
		'has_paypal_secret'  => '' !== (string) mankai_portal_gateway_secret_get( MANKAI_PORTAL_OPT_PAYPAL_SECRET ),
	);
}

/**
 * The links the studio shares, and where Email delivery is set up.
 *
 * @return array<string,mixed>
 */
function mankai_portal_setup_wizard_state_links() {
	$slug = function_exists( 'mankai_portal_get_portal_base_slug_setting' ) ? mankai_portal_get_portal_base_slug_setting() : 'account';
	$crm  = mankai_portal_setup_wizard_crm_urls();

	return array(
		'booking_url'        => function_exists( 'mankai_fb_get_booking_page_permalink' ) ? mankai_fb_get_booking_page_permalink() : home_url( '/book/' ),
		'portal_url'         => home_url( '/' . $slug . '/' ),
		'permalinks_ok'      => '' !== (string) get_option( 'permalink_structure', '' ),
		'permalinks_url'     => admin_url( 'options-permalink.php' ),
		'email_delivery_url' => $crm['email'] ?? $crm['home'],
	);
}
