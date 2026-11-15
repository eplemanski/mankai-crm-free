<?php
/**
 * The address a studio gives Stripe for payment updates.
 *
 * The address /mankai-stripe-webhook/ is a rewrite rule, which exists only where WordPress has pretty permalinks. On
 * WordPress's default "Plain" permalinks that address is a 404 and Stripe's updates would never arrive, so the
 * studio is shown the query form instead, which the handler (mankai_portal_stripe_handle_webhook()) reads on any
 * permalink setting.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Stripe webhook address for this site, as the studio pastes it into Stripe.
 *
 * @return string
 */
function mankai_portal_stripe_webhook_url() {
	// A site that had the plugin before its names were prefixed keeps the address it already gave Stripe; both answer there.
	$legacy = function_exists( 'mankai_portal_prefixed_names_legacy_site' ) && mankai_portal_prefixed_names_legacy_site();
	if ( '' === (string) get_option( 'permalink_structure', '' ) ) {
		return add_query_arg( $legacy ? 'cp_stripe_webhook' : 'mankai_stripe_webhook', '1', home_url( '/' ) );
	}
	return home_url( $legacy ? '/cp-stripe-webhook/' : '/mankai-stripe-webhook/' );
}
