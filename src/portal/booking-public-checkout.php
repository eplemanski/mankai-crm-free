<?php
/**
 * The steps of the server-side public checkout math, split out of mankai_bf_compute_public_checkout() (booking-form.php):
 * the session type's form and payment settings, the coupon, and the gift card.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/booking-pay-summary.php';

/**
 * Returns the session type row a booking checkout is priced against.
 *
 * With add-ons locked the catalog reads empty here, so a posted selection cannot add money.
 *
 * @param string $session_type_key Session type key.
 * @return array<string,mixed>|WP_Error The row as booking sells it, or the error for a missing or inactive type.
 */
function mankai_bf_checkout_session_type_row( $session_type_key ) {
	$pf_all   = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$pf_types = is_array( $pf_all['session_types'] ?? null ) ? $pf_all['session_types'] : array();
	$st_row   = null;
	foreach ( $pf_types as $_pf_st ) {
		if ( ( $_pf_st['key'] ?? '' ) === $session_type_key ) {
			$st_row = $_pf_st;
			break;
		}
	}
	if ( ! $st_row ) {
		return new WP_Error( 'cp_bf_type_missing', __( 'Session type not found.', 'mankai-crm' ) );
	}
	if ( function_exists( 'mankai_bf_session_type_is_active' ) && ! mankai_bf_session_type_is_active( $st_row ) ) {
		return new WP_Error( 'cp_bf_type_inactive', __( 'This session is not available.', 'mankai-crm' ) );
	}
	// Price against the row booking is allowed to sell. With add-ons locked
	// the catalog reads empty here, so a posted selection cannot add money.
	$st_row = mankai_bf_session_type_for_booking( $st_row );
	return $st_row;
}

/**
 * Sets the form's payment settings from what the session type sells.
 *
 * Pay in full charges the base price plus add-ons plus tax, a retainer charges the deposit plus tax, and
 * anything else turns payment off.
 *
 * @param array<string,mixed> $form             Form row for the session type.
 * @param array<string,mixed> $st_row           Session type row as booking sells it.
 * @param float               $addon_total      Validated add-on total.
 * @param string              $session_type_key Session type key.
 * @param float[]             $addon_lines      Each chosen add-on's line total (a coupon on the price is worked out line by line).
 * @return array<string,mixed> The form with its payment settings filled in.
 */
function mankai_bf_checkout_payment_settings( $form, array $st_row, $addon_total, $session_type_key, array $addon_lines = array() ) {
	$base_price = (float) ( $st_row['base_price'] ?? 0 );
	$dep_at     = mankai_portal_session_type_get_deposit_at_booking( $st_row );
	$ret_amt    = $dep_at < 0 ? 0.0 : max( 0.0, $dep_at );
	$def_curr   = mankai_portal_get_default_currency();

	$booking_payment_mode                     = mankai_portal_session_type_get_booking_payment_mode( $st_row );
	$form['settings']['booking_payment_mode'] = $booking_payment_mode;

	if ( 'pay_in_full' === $booking_payment_mode ) {
		$session_checkout                     = round( $base_price + $addon_total, 2 );
		$checkout_tax                         = mankai_portal_calc_booking_checkout_sales_tax( $session_checkout, $session_type_key );
		$form['settings']['payment_enabled']  = true;
		$form['settings']['payment_amount']   = max( 0, round( $session_checkout + $checkout_tax, 2 ) );
		$form['settings']['payment_label']    = __( 'Session total', 'mankai-crm' );
		$form['settings']['payment_currency'] = $form['settings']['payment_currency'] ?? $def_curr;
		$form['settings']                     = mankai_bf_session_coupon_price_inputs( $form['settings'], $base_price, $addon_lines, $session_type_key );
	} elseif ( 'retainer' === $booking_payment_mode && $ret_amt > 0 ) {
		$ret_tax                              = mankai_portal_calc_booking_checkout_sales_tax( $ret_amt, $session_type_key );
		$form['settings']['payment_enabled']  = true;
		$form['settings']['payment_amount']   = round( $ret_amt + $ret_tax, 2 );
		$form['settings']['payment_label']    = __( 'Retainer', 'mankai-crm' );
		$form['settings']['payment_currency'] = $form['settings']['payment_currency'] ?? $def_curr;
	} else {
		$form['settings']['payment_enabled'] = false;
		$form['settings']['payment_amount']  = 0.0;
	}
	return $form;
}

/**
 * Returns the checkout form for a session type request, priced from the catalog.
 *
 * @param string              $session_type_key Session type key.
 * @param array<string,mixed> $req              Request fields; reads booking_addons.
 * @return array<string,mixed>|WP_Error The form with its payment settings, or the first error.
 */
function mankai_bf_checkout_session_type_form( $session_type_key, array $req ) {
	$form = mankai_fb_get_session_type_form( $session_type_key );
	if ( ! $form ) {
		return new WP_Error( 'cp_bf_form_missing', __( 'Form not found.', 'mankai-crm' ) );
	}
	$st_row = mankai_bf_checkout_session_type_row( $session_type_key );
	if ( $st_row instanceof WP_Error ) {
		return $st_row;
	}

	$booking_addons_raw = (string) ( $req['booking_addons'] ?? '' );
	$addon_validation   = array(
		'lines' => array(),
		'total' => 0.0,
	);
	$addon_validation = mankai_portal_validate_booking_addon_selection( $st_row, $booking_addons_raw );
	if ( is_wp_error( $addon_validation ) ) {
		return $addon_validation;
	}
	$addon_total = (float) ( $addon_validation['total'] ?? 0 );
	return mankai_bf_checkout_payment_settings( $form, $st_row, $addon_total, $session_type_key, array_map( 'floatval', array_column( (array) ( $addon_validation['lines'] ?? array() ), 'line_total' ) ) );
}

/**
 * Keeps on the form settings what a coupon on the session price needs to be worked out: the price, each add-on's line and the sales tax rate.
 *
 * @param array<string,mixed> $settings         Form settings.
 * @param float               $base_price       Session type price.
 * @param float[]             $addon_lines      Each chosen add-on's line total.
 * @param string              $session_type_key Session type key (whether its sessions are taxed).
 * @return array<string,mixed> The settings with coupon_price_base, coupon_price_addons and coupon_price_rate.
 */
function mankai_bf_session_coupon_price_inputs( array $settings, $base_price, array $addon_lines, $session_type_key ) {
	$taxed                           = mankai_portal_session_type_taxes_enabled( $session_type_key );
	$settings['coupon_price_base']   = (float) $base_price;
	$settings['coupon_price_addons'] = array_values( $addon_lines );
	$settings['coupon_price_rate']   = $taxed ? (float) mankai_portal_get_sales_tax_rate_percent() : 0.0;
	return $settings;
}

/**
 * What a paid-in-full booking charges with a coupon on the session price: exactly what the session will bill.
 *
 * The price is discounted before tax, the package and each add-on line on its own, and every line is taxed on its
 * own, as the booking stores the session and its invoice bills it (mankai_portal_booking_pay_summary()). Taking the
 * percent off the taxed price instead lands a cent away from the session's total on about one price in three.
 *
 * @param array<string,mixed> $settings Form settings (booking_payment_mode, coupon_price_*).
 * @param float|int           $pct      Coupon percent.
 * @return float|null The amount to charge, or null when the settings do not describe a paid-in-full price.
 */
function mankai_bf_session_coupon_checkout_amount( array $settings, $pct ) {
	if ( 'pay_in_full' !== ( $settings['booking_payment_mode'] ?? '' ) || ! isset( $settings['coupon_price_base'] ) ) {
		return null;
	}
	$sum = mankai_portal_booking_pay_summary(
		array(
			'mode'    => 'pay_in_full',
			'base'    => (float) $settings['coupon_price_base'],
			'addons'  => (array) ( $settings['coupon_price_addons'] ?? array() ),
			'rate'    => (float) ( $settings['coupon_price_rate'] ?? 0 ),
			'pct'     => (float) $pct,
			'applies' => 'session',
		)
	);
	return (float) $sum['session_total'];
}

/**
 * Applies the request's coupon to the checkout amount when it is valid and applies to this payment.
 *
 * A coupon for the retainer does not apply to a pay-in-full booking, and one for the session does not apply to
 * a retainer; the same rule the submit step uses.
 *
 * @param array<string,mixed> $req      Request fields; reads coupon_code.
 * @param array<string,mixed> $settings Form settings.
 * @param int                 $user_id  Resolved user, 0 for a visitor.
 * @param float               $amount   Amount before the coupon.
 * @return array{amount:float,coupon:array<string,mixed>|null} The amount after the coupon and the coupon used.
 */
function mankai_bf_checkout_apply_coupon( array $req, array $settings, $user_id, $amount ) {
	$coupon_row  = null;
	$coupon_code = sanitize_text_field( (string) ( $req['coupon_code'] ?? '' ) );
	if ( $coupon_code ) {
		$coupon_result = mankai_coupon_validate( $coupon_code, (int) $user_id );
		if ( ! empty( $coupon_result['valid'] ) && ! empty( $coupon_result['coupon'] ) ) {
			$applies_to = $coupon_result['coupon']['applies_to'] ?? 'both';
			$bpm_c      = $settings['booking_payment_mode'] ?? 'retainer';
			$apply      = false;
			if ( 'both' === $applies_to ) {
				$apply = true;
			} elseif ( 'retainer' === $applies_to && 'pay_in_full' !== $bpm_c ) {
				$apply = true;
			} elseif ( 'session' === $applies_to && 'pay_in_full' === $bpm_c ) {
				$apply = true;
			}
			if ( $apply ) {
				$on_price   = in_array( $applies_to, array( 'session', 'both' ), true ) ? mankai_bf_session_coupon_checkout_amount( $settings, (float) ( $coupon_result['coupon']['discount_pct'] ?? 0 ) ) : null;
				$amount     = null !== $on_price ? $on_price : mankai_coupon_apply_discount( $coupon_result['coupon'], $amount );
				$coupon_row = $coupon_result['coupon'];
			}
		}
	}
	return array(
		'amount' => $amount,
		'coupon' => $coupon_row,
	);
}

/**
 * Applies the request's gift card to the checkout amount, capped at its available (unreserved) balance.
 *
 * @param array<string,mixed> $req              Request fields; reads gc_id.
 * @param int                 $user_id          Resolved user, 0 for a visitor.
 * @param string              $gc_exclude_token Own reservation token to leave out of the available balance.
 * @param float               $amount           Amount before the gift card.
 * @param string              $currency         Upper-case currency code the amounts are rounded in.
 * @return array{amount:float,gc_card:array<string,mixed>|null,gc_deduct:float}|WP_Error The amount after the card,
 *         the card and the part it covers, or the error for a card this user may not use.
 */
function mankai_bf_checkout_apply_gift_card( array $req, $user_id, $gc_exclude_token, $amount, $currency ) {
	$gc_card   = null;
	$gc_deduct = 0.0;
	$gc_id     = sanitize_text_field( (string) ( $req['gc_id'] ?? '' ) );
	if ( $gc_id ) {
		$gc_check = mankai_gc_validate_for_user_by_id( $gc_id, (int) $user_id );
		if ( is_wp_error( $gc_check ) ) {
			return $gc_check;
		}
		$gc_card   = $gc_check;
		$available = mankai_gc_get_available_balance( $gc_id, (string) $gc_exclude_token );
		$gc_deduct = mankai_portal_round_money_for_currency( min( $available, $amount ), $currency );
		$amount    = mankai_portal_round_money_for_currency( $amount - $gc_deduct, $currency );
	}
	return array(
		'amount'    => $amount,
		'gc_card'   => $gc_card,
		'gc_deduct' => $gc_deduct,
	);
}
