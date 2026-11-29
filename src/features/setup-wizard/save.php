<?php
/**
 * Setup wizard: storing what the steps post.
 *
 * The step autosave (AJAX) and the Finish submit (admin-post) both go through
 * mankai_portal_wizard_persist_from_post(), so a step is stored the moment the
 * studio moves past it. Loaded on every wp-admin request (the staff files in
 * src/bootstrap.php) because admin-ajax.php and admin-post.php need the handlers.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The Chat assistant step stores its own fields (mankai_portal_setup_wizard_save_chat()).
require_once __DIR__ . '/chat.php';

add_action( 'wp_ajax_mankai_portal_wizard_save_step', 'mankai_portal_ajax_wizard_save_step' );
add_action( 'wp_ajax_mankai_portal_wizard_test_email', 'mankai_portal_ajax_wizard_test_email' );
add_action( 'wp_ajax_mankai_portal_wizard_addons', 'mankai_portal_ajax_wizard_addons' );
add_action( 'admin_post_mankai_portal_complete_wizard', 'mankai_portal_handle_complete_wizard' );

/**
 * Store every wizard field the current request carries.
 *
 * Callers check the nonce and the capability first.
 *
 * @return void
 */
function mankai_portal_wizard_persist_from_post() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- callers verify the nonce; each field is sanitized where it is read.
	$post = mankai_request_post_all( array( 'url' => array( 'cp_setup_logo_url', 'cp_setup_logo_url_light' ) ) ); // Callers verify the nonce and the capability first; each field is cleaned again where it is used.
	$post = is_array( $post ) ? $post : array();

	$settings  = mankai_portal_get_portal_foundation_settings();
	$first_run = '1' !== (string) get_option( MANKAI_PORTAL_OPT_WIZARD_DONE, '' );

	$settings = mankai_portal_setup_wizard_apply_modules( $settings, $post, $first_run );
	$settings = mankai_portal_setup_wizard_apply_studio( $settings, $post );
	$settings = mankai_portal_setup_wizard_apply_brand( $settings, $post );
	$settings = mankai_portal_setup_wizard_apply_money( $settings, $post );
	mankai_portal_setup_wizard_save_payments( $post );
	if ( function_exists( 'mankai_portal_setup_wizard_save_chat' ) ) {
		mankai_portal_setup_wizard_save_chat( $post );
	}

	$settings = mankai_portal_sanitize_portal_foundation_settings( $settings );
	update_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, $settings, false );
	mankai_portal_invalidate_foundation_option_cache();

	if ( function_exists( 'mankai_portal_mark_portal_routes_dirty' ) ) {
		mankai_portal_mark_portal_routes_dirty();
	}
}

/**
 * Galleries and Print on or off. Sessions cannot be turned off.
 *
 * @param array<string,mixed> $settings  Foundation settings.
 * @param array<string,mixed> $post      Unslashed request.
 * @param bool                $first_run Whether the wizard has never been finished.
 * @return array<string,mixed>
 */
function mankai_portal_setup_wizard_apply_modules( array $settings, array $post, $first_run ) {
	if ( function_exists( 'mankai_onboarding_merge_wizard_features' ) ) {
		$merged = mankai_onboarding_merge_wizard_features(
			is_array( $settings['features'] ?? null ) ? $settings['features'] : array(),
			$post,
			$first_run
		);
		if ( ! empty( $merged['ok'] ) ) {
			$settings['features'] = $merged['features'];
		}
	} elseif ( $first_run && function_exists( 'mankai_portal_get_mode_feature_defaults' ) ) {
		$settings['features'] = mankai_portal_get_mode_feature_defaults( 'photographer' );
	}
	return $settings;
}

/**
 * Studio name, the email clients see, and the site timezone.
 *
 * The name goes everywhere clients read it: the portal and booking page
 * (shell.brand_text), invoices, contracts and emails (the email settings'
 * business name) and the public-site identity row.
 *
 * @param array<string,mixed> $settings Foundation settings.
 * @param array<string,mixed> $post     Unslashed request.
 * @return array<string,mixed>
 */
function mankai_portal_setup_wizard_apply_studio( array $settings, array $post ) {
	$email_identity = array();

	if ( isset( $post['cp_setup_studio_name'] ) ) {
		$name                            = sanitize_text_field( (string) $post['cp_setup_studio_name'] );
		$settings['shell']['brand_text'] = $name;
		if ( '' !== $name ) {
			$email_identity['email_business_name'] = $name;
			mankai_portal_setup_wizard_sync_site_identity( $name );
		}
	}

	if ( isset( $post['cp_setup_studio_email'] ) ) {
		$email = sanitize_email( (string) $post['cp_setup_studio_email'] );
		if ( '' !== $email && is_email( $email ) ) {
			$email_identity['admin_test_email'] = $email;
		}
	}
	mankai_portal_setup_wizard_save_email_identity( $email_identity );

	if ( isset( $post['cp_setup_timezone'] ) ) {
		$timezone = mankai_portal_setup_wizard_clean_timezone( $post['cp_setup_timezone'] );
		if ( '' !== $timezone && get_option( 'timezone_string' ) !== $timezone ) {
			update_option( 'timezone_string', $timezone );
		}
	}

	return $settings;
}

/**
 * Write keys into the email settings' `global` group, which invoices,
 * contracts, the booking form and emails read the business name and email from.
 *
 * @param array<string,string> $values Keys of `global` to set.
 * @return void
 */
function mankai_portal_setup_wizard_save_email_identity( array $values ) {
	if ( ! $values || ! defined( 'MANKAI_PORTAL_OPT_EMAIL_EVENTS' ) ) {
		return;
	}
	$saved  = get_option( MANKAI_PORTAL_OPT_EMAIL_EVENTS, array() );
	$saved  = is_array( $saved ) ? $saved : array();
	$global = is_array( $saved['global'] ?? null ) ? $saved['global'] : array();
	// The From name, From address, Reply-To and footer address that followed the old name or email follow the new one.
	$follow          = function_exists( 'mankai_portal_email_events_studio_identity_follow' ) ? mankai_portal_email_events_studio_identity_follow( $global, $values ) : array();
	$saved['global'] = array_merge( $global, $follow, $values );
	update_option( MANKAI_PORTAL_OPT_EMAIL_EVENTS, $saved );
}

/**
 * Copy the studio name into the public-site identity row, as Settings > General
 * does (mankai_admin_portal_sync_general_tab_to_studio_identity()).
 *
 * @param string $name Studio name.
 * @return void
 */
function mankai_portal_setup_wizard_sync_site_identity( $name ) {
	if ( ! function_exists( 'mankai_website_update_identity' ) ) {
		return;
	}
	$saved = mankai_website_update_identity( array( 'studio_name' => (string) $name ) );
	do_action( 'mankai_website_identity_saved', $saved );
}

/**
 * The two logo URLs: `logo_url` for light backgrounds, `logo_url_light` for dark.
 *
 * @param array<string,mixed> $settings Foundation settings.
 * @param array<string,mixed> $post     Unslashed request.
 * @return array<string,mixed>
 */
function mankai_portal_setup_wizard_apply_brand( array $settings, array $post ) {
	$fields = array(
		'cp_setup_logo_url'       => 'logo_url',
		'cp_setup_logo_url_light' => 'logo_url_light',
	);
	foreach ( $fields as $field => $key ) {
		if ( isset( $post[ $field ] ) ) {
			$settings['shell'][ $key ] = esc_url_raw( (string) $post[ $field ] );
		}
	}
	return $settings;
}

/**
 * Currency, sales tax and when a session's balance is due.
 *
 * @param array<string,mixed> $settings Foundation settings.
 * @param array<string,mixed> $post     Unslashed request.
 * @return array<string,mixed>
 */
function mankai_portal_setup_wizard_apply_money( array $settings, array $post ) {
	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		$settings['currency'] = 'USD';
	} elseif ( isset( $post['cp_setup_currency'] ) ) {
		$settings['currency'] = function_exists( 'mankai_portal_sanitize_currency_meta' )
			? mankai_portal_sanitize_currency_meta( (string) $post['cp_setup_currency'] )
			: sanitize_text_field( (string) $post['cp_setup_currency'] );
	}

	$invoicing   = is_array( $settings['invoicing'] ?? null ) ? $settings['invoicing'] : array();
	$tax_enabled = isset( $post['cp_setup_tax_enabled'] ) ? sanitize_key( (string) $post['cp_setup_tax_enabled'] ) : '';
	if ( 'no' === $tax_enabled ) {
		$invoicing['sales_tax_rate_percent'] = '0';
	} elseif ( isset( $post['cp_setup_tax_rate'] ) ) {
		$invoicing['sales_tax_rate_percent'] = mankai_portal_setup_wizard_clean_tax_rate(
			$post['cp_setup_tax_rate'],
			(string) ( $invoicing['sales_tax_rate_percent'] ?? '0' )
		);
	}
	if ( isset( $post['cp_setup_tax_label'] ) ) {
		$label = sanitize_text_field( (string) $post['cp_setup_tax_label'] );
		if ( '' !== $label ) {
			$invoicing['sales_tax_label'] = $label;
		}
	}
	$settings['invoicing'] = $invoicing;

	if ( isset( $post['cp_setup_balance_days'] ) ) {
		$booking = is_array( $settings['booking'] ?? null ) ? $settings['booking'] : array();

		$booking['pay_in_full_balance_due_days_before_session'] = mankai_portal_setup_wizard_clean_days(
			$post['cp_setup_balance_days'],
			(int) ( $booking['pay_in_full_balance_due_days_before_session'] ?? 14 )
		);
		$settings['booking']                                    = $booking;
	}

	return $settings;
}

/**
 * A sales tax percentage from the form, or the fallback when it isn't a number.
 *
 * Accepts "8.25", "8,25" and "8.25%". Clamped to 0-100, at most four decimals,
 * no trailing zeros ("8.25", "8.875", "0").
 *
 * @param mixed  $raw      Posted value.
 * @param string $fallback Value to keep when the input is not a number.
 * @return string
 */
function mankai_portal_setup_wizard_clean_tax_rate( $raw, $fallback ) {
	$value = str_replace( array( '%', ' ' ), '', trim( (string) $raw ) );
	if ( false === strpos( $value, '.' ) ) {
		$value = str_replace( ',', '.', $value );
	}
	if ( '' === $value || ! is_numeric( $value ) ) {
		return (string) $fallback;
	}
	$rate = min( 100.0, max( 0.0, round( (float) $value, 4 ) ) );
	return rtrim( rtrim( number_format( $rate, 4, '.', '' ), '0' ), '.' );
}

/**
 * Whole days from the form, 0-365, or the fallback when it isn't a number.
 *
 * @param mixed $raw      Posted value.
 * @param int   $fallback Value to keep when the input is not a number.
 * @return int
 */
function mankai_portal_setup_wizard_clean_days( $raw, $fallback ) {
	$value = trim( (string) $raw );
	if ( '' === $value || ! is_numeric( $value ) ) {
		return min( 365, max( 0, (int) $fallback ) );
	}
	return min( 365, max( 0, (int) round( (float) $value ) ) );
}

/**
 * A timezone city (e.g. "America/Chicago") the server knows, or ''.
 *
 * Manual offsets ("UTC+5") are refused: they ignore daylight saving, which is
 * why the wizard asks for a city.
 *
 * @param mixed $raw Posted value.
 * @return string
 */
function mankai_portal_setup_wizard_clean_timezone( $raw ) {
	$timezone = sanitize_text_field( (string) $raw );
	return in_array( $timezone, timezone_identifiers_list(), true ) ? $timezone : '';
}

/**
 * Payment provider choice and keys. "Not now" leaves stored keys alone.
 *
 * Secrets are never sent to the page; a blank secret field keeps the stored one.
 *
 * @param array<string,mixed> $post Unslashed request.
 * @return void
 */
function mankai_portal_setup_wizard_save_payments( array $post ) {
	$choice = isset( $post['cp_setup_payment_gateway'] ) ? sanitize_key( (string) $post['cp_setup_payment_gateway'] ) : '';
	if ( '' === $choice ) {
		return;
	}
	if ( 'skip' === $choice ) {
		mankai_portal_setup_wizard_mark_payment_skipped();
		return;
	}

	$data    = array( 'payment_gateway' => $choice );
	$fields  = array(
		'cp_setup_stripe_pk'             => 'stripe_pk',
		'cp_setup_stripe_mode'           => 'stripe_mode',
		'cp_setup_paypal_client_id'      => 'paypal_client_id',
		'cp_setup_paypal_mode'           => 'paypal_mode',
		'cp_setup_stripe_sk'             => 'stripe_sk',
		'cp_setup_stripe_webhook_secret' => 'stripe_webhook_secret',
		'cp_setup_paypal_secret'         => 'paypal_secret',
	);
	$secrets = array( 'stripe_sk', 'stripe_webhook_secret', 'paypal_secret' );
	foreach ( $fields as $field => $key ) {
		if ( ! isset( $post[ $field ] ) ) {
			continue;
		}
		$value = sanitize_text_field( (string) $post[ $field ] );
		if ( '' === $value && in_array( $key, $secrets, true ) ) {
			continue;
		}
		$data[ $key ] = $value;
	}

	if ( function_exists( 'mankai_portal_persist_payment_gateway_options_from_flat' ) ) {
		mankai_portal_persist_payment_gateway_options_from_flat( $data );
	}
}

/**
 * "Not now" on payments: mark the setup guide's payment task as skipped, once.
 *
 * @return void
 */
function mankai_portal_setup_wizard_mark_payment_skipped() {
	$state = get_option( 'mankai_portal_onboarding_state', array() );
	$state = is_array( $state ) ? $state : array();
	if ( ! isset( $state['skipped'] ) || ! is_array( $state['skipped'] ) ) {
		$state['skipped'] = array();
	}
	if ( isset( $state['skipped']['payment_provider'] ) ) {
		return;
	}
	$state['skipped']['payment_provider'] = time();
	update_option( 'mankai_portal_onboarding_state', $state, false );
}

/**
 * AJAX: store the wizard as it stands (runs on every step change).
 *
 * @return void
 */
function mankai_portal_ajax_wizard_save_step() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ), 403 );
	}
	check_ajax_referer( 'mankai_portal_wizard_step_save', 'step_nonce' );

	mankai_portal_wizard_persist_from_post();

	wp_send_json_success();
}

/**
 * AJAX: send a test email so the studio knows the site can reach clients.
 *
 * @return void
 */
function mankai_portal_ajax_wizard_test_email() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ), 403 );
	}
	check_ajax_referer( 'mankai_portal_wizard_test_email', 'nonce' );

	$to = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
	if ( '' === $to || ! is_email( $to ) ) {
		wp_send_json_error( array( 'message' => __( 'Enter a valid email address first.', 'mankai-crm' ) ), 400 );
	}
	$studio = isset( $_POST['studio'] ) ? sanitize_text_field( wp_unslash( $_POST['studio'] ) ) : '';
	$studio = '' !== $studio ? $studio : ( function_exists( 'mankai_portal_email_events_studio_site_name' ) ? mankai_portal_email_events_studio_site_name() : (string) get_bloginfo( 'name' ) );

	$subject = sprintf(
		/* translators: %s: studio name. */
		__( 'Test email from %s', 'mankai-crm' ),
		$studio
	);
	$body    = __( 'This is a test from your Mankai CRM setup. If it reached your inbox, your site can email your clients.', 'mankai-crm' );
	$config  = function_exists( 'mankai_portal_email_events_get_config' ) ? mankai_portal_email_events_get_config() : array();
	$config  = is_array( $config ) ? $config : array();
	$global  = is_array( $config['global'] ?? null ) ? $config['global'] : array();
	$headers = function_exists( 'mankai_portal_email_events_send_headers' )
		? mankai_portal_email_events_send_headers( array(), $global, array() )
		: array();
	if ( function_exists( 'mankai_mail' ) ) {
		$sent = mankai_mail(
			$to,
			$subject,
			$body,
			array(
				'headers' => $headers,
				'retry'   => false,
			)
		);
	} else {
		$sent = wp_mail( $to, $subject, $body, $headers );
	}

	if ( ! $sent ) {
		wp_send_json_error( array( 'message' => __( 'Your site couldn’t send it. Set up FluentSMTP (Settings > Email delivery shows how), then try again.', 'mankai-crm' ) ) );
	}
	wp_send_json_success(
		array(
			/* translators: %s: email address. */
			'message' => sprintf( __( 'Sent to %s. Check that it arrived, and look in spam if it didn’t.', 'mankai-crm' ), $to ),
		)
	);
}

/**
 * AJAX: where each add-on stands now. The studio installs an add-on in another
 * tab, and the wizard asks again when it comes back. Reads only.
 *
 * @return void
 */
function mankai_portal_ajax_wizard_addons() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ), 403 );
	}
	check_ajax_referer( 'mankai_portal_wizard_addons', 'nonce' );

	require_once __DIR__ . '/steps.php';
	require_once __DIR__ . '/addons.php';

	wp_send_json_success( array( 'addons' => mankai_portal_setup_wizard_addon_payload() ) );
}

/**
 * Finish: store everything, mark the wizard done and open the CRM.
 *
 * @return void
 */
function mankai_portal_handle_complete_wizard() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_portal_complete_wizard', 'cp_portal_wizard_nonce' );

	mankai_portal_wizard_persist_from_post();

	if ( '1' !== (string) get_option( MANKAI_PORTAL_OPT_WIZARD_DONE, '' ) ) {
		mankai_portal_setup_wizard_finish_without_processor();
	}
	update_option( MANKAI_PORTAL_OPT_WIZARD_DONE, '1', false );

	// "Or finish and go straight to" buttons post where to land.
	$urls = mankai_portal_setup_wizard_crm_urls();
	$next = isset( $_POST['cp_setup_next'] ) ? sanitize_key( wp_unslash( $_POST['cp_setup_next'] ) ) : '';
	wp_safe_redirect( $urls[ $next ] ?? $urls['home'] );
	exit;
}

/**
 * The shipped sample session types, saved without their deposit.
 *
 * A deposit is charged on the booking page through the studio's payment processor. A type the visitor cannot pay
 * the deposit for cannot be booked: the Payment step ends at "is not configured". A type with no deposit at booking
 * skips that step, and the booking goes through. Only a sample that still holds the shipped deposit changes; a type
 * the studio made or priced itself is left alone. A shipped cancellation policy that opens with a sentence about the
 * retainer loses that sentence, since the booking page would otherwise promise a retainer it does not ask for.
 *
 * @param array<int,mixed>               $types   The stored session type rows.
 * @param array<int,array<string,mixed>> $samples The shipped rows (mankai_portal_get_default_session_types()).
 * @return array<int,mixed> The rows, with the shipped deposits taken off.
 */
function mankai_portal_setup_wizard_samples_without_deposit( array $types, array $samples ) {
	$shipped = array();
	foreach ( $samples as $sample ) {
		$shipped[ (string) ( $sample['key'] ?? '' ) ] = $sample;
	}
	foreach ( $types as $i => $row ) {
		$key = is_array( $row ) ? (string) ( $row['key'] ?? '' ) : '';
		if ( '' === $key || (float) ( $shipped[ $key ]['retainer_amount'] ?? 0 ) <= 0 ) {
			continue;
		}
		if ( 'pay_in_full' === ( $row['booking_payment_mode'] ?? 'retainer' ) || abs( (float) ( $row['retainer_amount'] ?? 0 ) - (float) $shipped[ $key ]['retainer_amount'] ) > 0.004 ) {
			continue;
		}
		$types[ $i ]['deposit_at_booking'] = '0.00';
		$types[ $i ]['retainer_amount']    = '0.00';
		$types[ $i ]['retainer_required']  = 0;
		$policy                            = (string) ( $shipped[ $key ]['cancellation_policy'] ?? '' );
		if ( '' !== $policy && (string) ( $row['cancellation_policy'] ?? '' ) === $policy ) {
			$types[ $i ]['cancellation_policy'] = trim( (string) preg_replace( '/^Retainer is non-refundable( and secures your date)?\.\s*/', '', $policy ) );
		}
	}
	return $types;
}

/**
 * Finishing the wizard for the first time with no payment processor connected: the sample session types are saved
 * without a deposit, so a fresh site's booking page never ends at "is not configured". Connecting a processor later
 * is the studio's own step; so is pricing a deposit again (Session types).
 *
 * @return void
 */
function mankai_portal_setup_wizard_finish_without_processor() {
	if ( ! function_exists( 'mankai_portal_gateway_is_ready' ) || mankai_portal_gateway_is_ready() || ! function_exists( 'mankai_portal_get_default_session_types' ) ) {
		return;
	}
	$settings = mankai_portal_get_portal_foundation_settings();
	if ( empty( $settings['session_types'] ) || ! is_array( $settings['session_types'] ) ) {
		return;
	}
	$settings['session_types'] = mankai_portal_setup_wizard_samples_without_deposit( $settings['session_types'], mankai_portal_get_default_session_types() );
	$settings                  = mankai_portal_sanitize_portal_foundation_settings( $settings );
	update_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, $settings, false );
	mankai_portal_invalidate_foundation_option_cache();
}

/**
 * CRM pages the wizard links to or lands on after Finish.
 *
 * @return array<string,string> Key => URL.
 */
function mankai_portal_setup_wizard_crm_urls() {
	if ( ! defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) || ! MANKAI_ADMIN_PORTAL_ACTIVE || ! function_exists( 'mankai_admin_portal_url' ) ) {
		return array( 'home' => admin_url( 'admin.php?page=mankai-crm-menu' ) );
	}
	return array(
		'home'     => mankai_admin_portal_url(),
		'packages' => mankai_admin_portal_url( 'session-types' ),
		'hours'    => mankai_admin_portal_url( 'settings', array( 'cps_tab' => 'cal-availability' ) ),
		'clients'  => mankai_admin_portal_url( 'users' ),
		'email'    => mankai_admin_portal_url( 'settings', array( 'cps_tab' => 'comm-smtp' ) ),
	);
}
