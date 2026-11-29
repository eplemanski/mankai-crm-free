<?php
/**
 * The booking form's scripts: the engine (assets/js/booking-form.js) and the data it reads, printed from the
 * form's wp_footer hook (or at shutdown when a theme never calls wp_footer()) by
 * mankai_fb_render_booking_form_shortcode() in booking-form.php, and the PayPal JS SDK the engine uses when PayPal
 * is the studio's processor.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The engine's data as window properties: the form's config (decoded to objects, not arrays, so it prints as
 * the same JSON it was built as), the currency symbol and, on a return from Stripe Checkout, the paid booking
 * to submit (MANKAI_BF_STRIPE_POST_DATA) or the notice to show once (MANKAI_BF_STRIPE_NOTICE; its transient is
 * deleted as it is read).
 *
 * @param string $js_config Config JSON from wp_json_encode().
 * @param string $curr_sym  Currency symbol.
 * @return array<string, mixed>
 */
function mankai_bf_script_data( $js_config, $curr_sym ) {
	$data = array(
		'MANKAI_BF'          => json_decode( (string) $js_config ),
		'MANKAI_BF_CURR_SYM' => (string) $curr_sym,
	);
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a return from Stripe Checkout; the token is checked against the stored payment below.
	$stripe_token = mankai_request_get_text( 'cp_stripe_token' );
	if ( ! $stripe_token || ! mankai_request_get_filled( 'cp_stripe_booking_success' ) ) {
		return $data;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$completed = mankai_pi_stripe_booking_completed_id( $stripe_token );
	if ( $completed ) {
		return $data;
	}
	$payment_data = mankai_pi_stripe_booking_paid_payload( $stripe_token );
	if ( $payment_data && ! empty( $payment_data['post_data'] ) ) {
		// Only the server's own replay reads the signer context and the signed agreement back.
		$server_only                    = array_fill_keys( array( '_cp_signer', '_cp_contract' ), true );
		$data['MANKAI_BF_STRIPE_POST_DATA'] = array_diff_key( $payment_data['post_data'], $server_only );
		return $data;
	}
	$stripe_notice = get_transient( 'mankai_stripe_booking_notice_' . $stripe_token );
	if ( $stripe_notice && ! empty( $stripe_notice['message'] ) ) {
		delete_transient( 'mankai_stripe_booking_notice_' . $stripe_token );
		$data['MANKAI_BF_STRIPE_NOTICE'] = $stripe_notice;
	}
	return $data;
}

/**
 * Prints the booking form engine (assets/js/booking-form.js) with its data just before it, after the
 * plain-words length script its contract preview uses, the payment step's figures (assets/js/booking-pay-summary.js),
 * the amounts' format (assets/js/booking-money.js), the rejected-answers marker (assets/js/booking-field-errors.js)
 * and the availability add-on's script when it adds one
 * (filter `mankai_bf_script_dependencies`). Prints once per request.
 *
 * @param array<string, mixed> $data Window property => data (mankai_bf_script_data()).
 * @return void
 */
function mankai_bf_render_script( array $data = array() ) {
	/**
	 * Filters the scripts the booking form engine waits for.
	 *
	 * @param string[] $deps Script handles.
	 */
	$deps = apply_filters( 'mankai_bf_script_dependencies', array( mankai_portal_duration_words_script() ) );
	mankai_portal_print_script_file( 'mankai-booking-claim', 'assets/js/booking-claim.js' );
	mankai_portal_print_script_file( 'mankai-booking-pay-summary', 'assets/js/booking-pay-summary.js' ); // The payment step's figures (booking-pay-summary.php's twin).
	mankai_portal_print_script_file( 'mankai-booking-money', 'assets/js/booking-money.js' ); // "$2,165.00", as the form's markup prints amounts.
	mankai_portal_print_script_file( 'mankai-booking-field-errors', 'assets/js/booking-field-errors.js' ); // Marks the answers the server rejected and names the first step holding one.
	mankai_portal_print_script_file( 'mankai-booking-locale', 'assets/js/booking-locale.js' ); // The page's language, calendar and clock.
	mankai_portal_print_script_file( 'mankai-booking-words', 'assets/js/booking-words.js' ); // The form's words in English, for a page that brings none of its own.
	mankai_portal_print_script_file( 'mankai-booking-form', 'assets/js/booking-form.js', $data, $deps );
	mankai_portal_print_script_file( 'mankai-booking-contract', 'assets/js/booking-contract.js' ); // The agreement as the server draws it; reads window.MANKAI_BF, printed above.
}

/**
 * Handle of the PayPal JS SDK the booking form loads when PayPal is the processor.
 *
 * @return string
 */
function mankai_bf_paypal_sdk_handle() {
	return 'mankai-portal-booking-paypal-sdk';
}

/**
 * Queues the PayPal JS SDK for the page footer. It loads under its own namespace (data-namespace, added by
 * mankai_bf_paypal_sdk_script_tag()) so it cannot clash with the gift card form's copy, and it prints before the
 * engine, which reads window.mankaiBfPayPal when the buyer pays.
 *
 * @param string $client_id PayPal client ID.
 * @param string $currency  Currency code the SDK is initialised with.
 * @return void
 */
function mankai_bf_enqueue_paypal_sdk( $client_id, $currency ) {
	add_filter( 'script_loader_tag', 'mankai_bf_paypal_sdk_script_tag', 10, 2 );
	$args = array(
		'client-id' => $client_id,
		'currency'  => $currency,
	);
	// PayPal's own buttons speak the page's language (language_REGION, e.g. de_DE); English is its default.
	$locale = implode( '_', array_slice( explode( '_', mankai_i18n_wanted_locale() ), 0, 2 ) );
	if ( preg_match( '/^[a-z]{2}_[A-Z]{2}$/', $locale ) && 'en_US' !== $locale ) {
		$args['locale'] = $locale;
	}
	$src = add_query_arg( $args, 'https://www.paypal.com/sdk/js' );
	// The version is null on purpose: PayPal serves the SDK from this URL and a ?ver= suffix would only fragment its cache.
	wp_enqueue_script( mankai_bf_paypal_sdk_handle(), $src, array(), null, array( 'in_footer' => true ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- a remote SDK, versioned by PayPal.
}

/**
 * Adds the SDK's namespace attribute to its script tag.
 *
 * @param string $tag    The script tag.
 * @param string $handle The script handle.
 * @return string
 */
function mankai_bf_paypal_sdk_script_tag( $tag, $handle ) {
	if ( mankai_bf_paypal_sdk_handle() !== $handle || false !== strpos( $tag, 'data-namespace=' ) ) {
		return $tag;
	}
	return str_replace( ' src=', ' data-namespace="mankaiBfPayPal" src=', $tag );
}
