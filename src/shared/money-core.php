<?php
/**
 * Core money helpers (loaded before formatting.php; safe for PHPUnit without full WP).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A money value as a float: markup and every character but digits, the dot and the minus sign are dropped.
 *
 * @param mixed $val Value.
 * @return float
 */
function mankai_portal_to_float( $val ) {
	if ( is_numeric( $val ) ) {
		return (float) $val;
	}
	$val = (string) $val;
	// Strip tags first: mankai_portal_format_money() returns HTML (e.g. `<span
	// class="cp-money">...`), and the hyphen in that class name would otherwise
	// survive the digit/dot/hyphen strip below and be read back as a minus sign.
	$val = preg_replace( '/<[^>]*>/', '', $val );
	$val = preg_replace( '/[^0-9\.\-]/', '', $val );
	return (float) $val;
}

/**
 * Round to two decimals, unconditionally.
 *
 * Kept exactly as-is on purpose. ~165 call sites across the plugin read this as
 * "the house rounding", and every currency currently reachable is 2-decimal (the
 * launch allowlist in formatting.php drops the rest), so two decimals is the right
 * answer for all of them. Widening the signature here would change behaviour under
 * every one of those callers at once; {@see mankai_portal_round_money_for_currency()} is
 * the explicit, opt-in sibling for code that genuinely holds a currency code.
 *
 * @param mixed $val Value.
 * @return float
 */
function mankai_portal_round_money( $val ) {
	return round( (float) $val, 2 );
}

/**
 * Dollars a percent coupon takes off a checkout amount.
 *
 * Same rounding as booking: discount the charge first, then the difference
 * is the credit. 10% of $40 is $4.00, not a second pass over the session price.
 *
 * @param mixed $original Amount before the coupon.
 * @param mixed $pct      Percent off, 0–100.
 * @return float
 */
function mankai_portal_coupon_checkout_discount( $original, $pct ) {
	$original = max( 0.0, (float) $original );
	$pct      = (float) $pct;
	if ( $original <= 0 || $pct <= 0 || $pct > 100 ) {
		return 0.0;
	}
	$net = round( $original * ( 1 - ( $pct / 100 ) ), 2 );
	return max( 0.0, round( $original - $net, 2 ) );
}

/**
 * How a realized checkout coupon changes the books.
 *
 * A retainer-only coupon is not written into total_amount. balance_credit is
 * that missing reduction: the client does not owe those dollars later.
 * retainer_relief is how far the deposit obligation drops (retainer-only, and
 * also "both", where the package price is already discounted but the deposit
 * they had to pay was the discounted one).
 *
 * A session-only coupon is already inside total_amount, and pay-in-full
 * bookings store no retainer, so neither figure moves.
 *
 * @param mixed $applies            retainer|session|both|''.
 * @param mixed $checkout_discount  Dollars not charged at booking.
 * @return array{balance_credit:float,retainer_relief:float}
 */
function mankai_portal_coupon_balance_parts( $applies, $checkout_discount ) {
	$applies  = is_string( $applies ) ? strtolower( trim( $applies ) ) : '';
	$checkout = max( 0.0, round( (float) $checkout_discount, 2 ) );
	$none     = array(
		'balance_credit'  => 0.0,
		'retainer_relief' => 0.0,
	);
	if ( $checkout <= 0 ) {
		return $none;
	}
	if ( 'retainer' === $applies ) {
		return array(
			'balance_credit'  => $checkout,
			'retainer_relief' => $checkout,
		);
	}
	if ( 'both' === $applies ) {
		return array(
			'balance_credit'  => 0.0,
			'retainer_relief' => $checkout,
		);
	}
	return $none;
}

/**
 * Decimal places a currency's minor unit actually has.
 *
 * Safe to call before formatting.php has loaded (PHPUnit, early boot): with no
 * currency table available it answers 2, which is what the hardcoded literals it
 * replaces already assumed. An out-of-range table value also falls back to 2 rather
 * than propagating nonsense into a rounding precision or an input `step`.
 *
 * @param string $currency ISO code; empty means "unknown", i.e. the 2-decimal default.
 * @return int 0-4.
 */
function mankai_portal_money_decimals( $currency = '' ) {
	$code = is_string( $currency ) ? strtoupper( trim( $currency ) ) : '';
	if ( '' === $code ) {
		return 2;
	}
	$decimals = (int) mankai_portal_get_currency_decimals( $code );
	return ( $decimals >= 0 && $decimals <= 4 ) ? $decimals : 2;
}

/**
 * Round to the currency's own minor unit.
 *
 * The opt-in counterpart to {@see mankai_portal_round_money()}, for the call sites that
 * have a real currency code in hand - gateway-confirmed capture amounts, booking
 * checkout totals - where "two decimals" is an assumption rather than a fact.
 *
 * @param mixed  $val      Value.
 * @param string $currency ISO code; empty rounds to two decimals.
 * @return float
 */
function mankai_portal_round_money_for_currency( $val, $currency = '' ) {
	return round( (float) $val, mankai_portal_money_decimals( $currency ) );
}

/**
 * The "close enough" tolerance for comparing two amounts in a given currency.
 *
 * MANKAI_PORTAL_TOLERANCE is 0.01 - one cent, i.e. exactly one minor unit of a
 * 2-decimal currency. Used as a raw absolute against a zero-decimal currency it
 * means one hundredth of the smallest unit that currency can even express, which is
 * 100x tighter than intended: a legitimate one-yen rounding difference reads as an
 * amount mismatch, and the strict gates that use this tolerance respond to a
 * mismatch by refunding the customer.
 *
 * So the constant is scaled by the currency's decimal count rather than replaced:
 * a 2-decimal currency gets 0.01 exactly as before, JPY gets 1.0, a 3-decimal
 * currency gets 0.001. One minor unit in every currency - the same rule the
 * constant has always encoded for USD.
 *
 * (Deliberately NOT half a minor unit. Gateways report amounts in integer minor
 * units, so a genuine rounding difference in a zero-decimal currency is a whole
 * unit; half a unit would reject it and trigger the very auto-refund this fixes.)
 *
 * @param string $currency ISO code; empty returns the 2-decimal default.
 * @return float
 */
function mankai_portal_money_tolerance( $currency = '' ) {
	$default = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$code    = is_string( $currency ) ? strtoupper( trim( $currency ) ) : '';
	if ( '' === $code ) {
		return $default;
	}
	$decimals = mankai_portal_money_decimals( $code );
	if ( 2 === $decimals ) {
		return $default;
	}
	return $default * pow( 10, 2 - $decimals );
}

/**
 * Whether two amounts in the same currency are equal to within one minor unit.
 *
 * Replaces `abs( $a - $b ) > MANKAI_PORTAL_TOLERANCE` at the strict verification gates.
 *
 * @param mixed  $a        First amount in major units.
 * @param mixed  $b        Second amount in major units.
 * @param string $currency ISO code both amounts are denominated in.
 * @return bool
 */
function mankai_portal_amounts_match( $a, $b, $currency = '' ) {
	return abs( (float) $a - (float) $b ) <= mankai_portal_money_tolerance( $currency );
}
