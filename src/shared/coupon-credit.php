<?php
/**
 * Checkout coupons on the books: what a coupon taken at booking changes in
 * what a session owes, and how that is labelled wherever money is shown.
 *
 * The pure math (mankai_portal_coupon_checkout_discount(), mankai_portal_coupon_balance_parts())
 * lives in money-core.php with the other rounding rules; this file reads the
 * coupon snapshot a booking stored on the session and applies it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checkout coupon stored on a session, split into ledger effects.
 *
 * Reads the booking snapshot (_mankai_coupon_applies, _mankai_coupon_pct,
 * _mankai_coupon_original_retainer). The dollar discount is recomputed with the
 * same rounding the charge used, so a missing activity row cannot invent a
 * different credit.
 *
 * @param int $session_id Session or other entity post ID.
 * @return array{balance_credit:float,retainer_relief:float,applies:string}
 */
function mankai_portal_session_coupon_balance_parts( $session_id ) {
	$empty      = array(
		'balance_credit'  => 0.0,
		'retainer_relief' => 0.0,
		'applies'         => '',
	);
	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		return $empty;
	}
	$applies  = sanitize_key( (string) get_post_meta( $session_id, '_mankai_coupon_applies', true ) );
	$pct      = (float) get_post_meta( $session_id, '_mankai_coupon_pct', true );
	$original = (float) get_post_meta( $session_id, '_mankai_coupon_original_retainer', true );
	$discount = mankai_portal_coupon_checkout_discount( $original, $pct );
	if ( $original > 0 ) {
		$discount = min( $discount, mankai_portal_round_money( $original ) );
	}
	$parts            = mankai_portal_coupon_balance_parts( $applies, $discount );
	$parts['applies'] = $applies;
	return $parts;
}

/**
 * Dollars a checkout coupon took off what the session owes in total.
 *
 * @param int $session_id Session post ID.
 * @return float 0 when there is no coupon credit.
 */
function mankai_portal_session_coupon_credit( $session_id ) {
	$parts = mankai_portal_session_coupon_balance_parts( $session_id );
	return max( 0.0, (float) ( $parts['balance_credit'] ?? 0 ) );
}

/**
 * Dollars a checkout coupon took off the retainer the client had to pay to book.
 *
 * @param int $session_id Session post ID.
 * @return float 0 when there is no coupon relief.
 */
function mankai_portal_session_coupon_relief( $session_id ) {
	$parts = mankai_portal_session_coupon_balance_parts( $session_id );
	return max( 0.0, (float) ( $parts['retainer_relief'] ?? 0 ) );
}

/**
 * Whether the session was booked with a coupon that came off its price: a
 * session or "both" coupon. The booking wrote those into total_amount and the
 * add-on lines, so the stored price is already the discounted one.
 *
 * @param int $session_id Session post ID.
 * @return bool
 */
function mankai_portal_session_coupon_is_on_price( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		return false;
	}
	$pct = (float) get_post_meta( $session_id, '_mankai_coupon_pct', true );
	return $pct > 0 && $pct <= 100 && in_array( sanitize_key( (string) get_post_meta( $session_id, '_mankai_coupon_applies', true ) ), array( 'session', 'both' ), true );
}

/**
 * Dollars a session or "both" coupon took off the booked add-ons: their list
 * total (booking_addons_total) less what their invoice lines bill.
 *
 * @param int $session_id Session post ID.
 * @return float
 */
function mankai_portal_session_coupon_addon_discount( $session_id ) {
	$list = max( 0.0, (float) get_post_meta( $session_id, 'mankai_booking_addons_total', true ) );
	if ( $list <= 0 ) {
		return 0.0;
	}
	$rows   = mankai_portal_get_invoice_line_items( $session_id );
	$billed = 0.0;
	foreach ( (array) $rows as $row ) {
		if ( is_array( $row ) && ( 'booking_addon' === ( $row['source'] ?? '' ) || 0 === strpos( (string) ( $row['id'] ?? '' ), 'booking_addon_' ) ) ) {
			$billed += (float) ( $row['amount'] ?? 0 );
		}
	}
	return max( 0.0, mankai_portal_round_money( $list - $billed ) );
}

/**
 * Dollars a checkout coupon took off the session's price itself, before tax:
 * session and "both" coupons.
 *
 * They are already out of total_amount and the add-on lines, so this is only
 * for showing the price before the coupon next to the coupon; nothing is owed
 * differently because of it. The add-ons' part is exact
 * (mankai_portal_session_coupon_addon_discount()). The package's part is the stored
 * total_amount put back at the coupon's percent, or what the booking's own
 * redemption record says when the two agree to the cent or the percent cannot
 * be undone (100% off leaves nothing to put back).
 *
 * @param int $session_id Session post ID.
 * @return float 0 for a retainer coupon, no coupon, phase billing, or a 100% coupon whose booking left no record.
 */
function mankai_portal_session_coupon_price_discount( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! mankai_portal_session_coupon_is_on_price( $session_id ) ) {
		return 0.0;
	}
	if ( mankai_portal_project_entity_uses_milestone_billing( $session_id ) ) {
		return 0.0;
	}

	$pct    = (float) get_post_meta( $session_id, '_mankai_coupon_pct', true );
	$addons = mankai_portal_session_coupon_addon_discount( $session_id );
	$raw    = get_post_meta( $session_id, 'mankai_total_amount', true );
	$base   = max( 0.0, (float) mankai_portal_to_float( $raw ) );
	$booked = (float) mankai_coupon_redeemed_price_discount( $session_id );
	$record = $booked > 0 ? max( 0.0, mankai_portal_round_money( $booked - $addons ) ) : null;

	if ( $pct >= 100 ) {
		$package = null !== $record ? $record : 0.0;
	} else {
		$package = mankai_portal_round_money( $base / ( 1 - $pct / 100 ) - $base );
		if ( null !== $record && abs( $record - $package ) <= 0.02 ) {
			$package = $record;
		}
	}
	return mankai_portal_round_money( $package + $addons );
}

/**
 * Dollars the coupon line shows wherever a session's money is laid out: the
 * balance credit of a retainer coupon, or what a session or "both" coupon took
 * off the price. A coupon is one or the other, never both.
 *
 * @param int $session_id Session post ID.
 * @return float 0 when there is no coupon line to show.
 */
function mankai_portal_session_coupon_line_amount( $session_id ) {
	$credit = mankai_portal_session_coupon_credit( $session_id );
	return $credit > 0 ? $credit : mankai_portal_session_coupon_price_discount( $session_id );
}

/**
 * Retainer figure after the coupon that reduced what had to be paid to book.
 *
 * The coupon's dollars were worked out on the checkout amount: the retainer plus any sales tax. A
 * figure shown before tax gets the coupon's percentage of that figure instead, so the tax part of the
 * discount isn't taken off an amount that never included the tax ($40 retainer, 8% tax, 10% coupon:
 * $36.00 before tax and $38.88 with it, never $35.68).
 *
 * @param int   $entity_id        Session post ID.
 * @param float $retainer_display List retainer.
 * @param bool  $with_tax         Whether $retainer_display includes sales tax, as the checkout amount did.
 * @return float
 */
function mankai_portal_apply_retainer_coupon_relief( $entity_id, $retainer_display, $with_tax = true ) {
	$retainer_display = max( 0.0, (float) $retainer_display );
	if ( $retainer_display <= 0 ) {
		return mankai_portal_round_money( $retainer_display );
	}
	$relief = mankai_portal_session_coupon_relief( $entity_id );
	if ( $relief <= 0 ) {
		return mankai_portal_round_money( $retainer_display );
	}
	if ( ! $with_tax ) {
		$relief = min( $relief, mankai_portal_coupon_checkout_discount( $retainer_display, (float) get_post_meta( absint( $entity_id ), '_mankai_coupon_pct', true ) ) );
	}
	return max( 0.0, mankai_portal_round_money( $retainer_display - $relief ) );
}

/**
 * Billable total after a retainer-only coupon.
 *
 * Session and "both" coupons are already inside total_amount. Subtracting
 * them again would discount the package twice. The snapshot stays the gross
 * locked total; this credit is applied on read so bookings made before the
 * credit existed are not still asked for the forgiven dollars.
 *
 * @param int   $project_id Entity post ID.
 * @param float $total      Gross billable total.
 * @return float
 */
function mankai_portal_billable_total_after_coupon( $project_id, $total ) {
	$total  = (float) $total;
	$credit = mankai_portal_session_coupon_credit( $project_id );
	if ( $credit <= 0 ) {
		return mankai_portal_round_money( max( 0.0, $total ) );
	}
	return max( 0.0, mankai_portal_round_money( $total - $credit ) );
}

/**
 * Name of the coupon line: the code, and for a retainer, session or "both"
 * coupon what its percent came off ("Coupon FALL · 10% off the session").
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_portal_session_coupon_credit_label( $session_id ) {
	$session_id = absint( $session_id );
	$code       = $session_id ? sanitize_text_field( (string) get_post_meta( $session_id, '_mankai_coupon_code', true ) ) : '';
	$pct        = $session_id ? (float) get_post_meta( $session_id, '_mankai_coupon_pct', true ) : 0.0;
	$applies    = $session_id ? sanitize_key( (string) get_post_meta( $session_id, '_mankai_coupon_applies', true ) ) : '';
	$pct_txt    = rtrim( rtrim( number_format( $pct, 2, '.', '' ), '0' ), '.' );
	if ( '' !== $code && $pct > 0 && in_array( $applies, array( 'retainer', 'session', 'both' ), true ) ) {
		return sprintf(
			/* translators: 1: coupon code, 2: what it took off, e.g. "10% off the retainer" */
			__( 'Coupon %1$s · %2$s', 'mankai-crm' ),
			$code,
			mankai_portal_coupon_percent_text( $pct_txt, $applies )
		);
	}
	if ( '' !== $code ) {
		return sprintf(
			/* translators: %s: coupon code */
			__( 'Coupon %s', 'mankai-crm' ),
			$code
		);
	}
	return __( 'Coupon', 'mankai-crm' );
}

/**
 * "10% off the retainer": a coupon percent and what it applied to.
 *
 * @param string $pct_txt Percent as display text, e.g. "10" or "12.5".
 * @param string $applies retainer|session|both, anything else for a plain "% off".
 * @return string Plain text; escape on output.
 */
function mankai_portal_coupon_percent_text( $pct_txt, $applies ) {
	$scopes = array(
		'retainer' => __( 'off the retainer', 'mankai-crm' ),
		'session'  => __( 'off the session', 'mankai-crm' ),
		'both'     => __( 'off the retainer and the session', 'mankai-crm' ),
	);
	if ( isset( $scopes[ $applies ] ) ) {
		return sprintf(
			/* translators: 1: discount percentage, 2: what the percent applies to */
			__( '%1$s%% %2$s', 'mankai-crm' ),
			$pct_txt,
			$scopes[ $applies ]
		);
	}
	return sprintf(
		/* translators: %s: discount percentage */
		__( '%s%% off', 'mankai-crm' ),
		$pct_txt
	);
}

/**
 * The lines a coupon adds above the amount owed: the session price before
 * the coupon, then the coupon itself.
 *
 * Each caller renders them in its own markup; `sign` is the prefix shown
 * before the formatted amount. Session price is before tax and fees too: pass
 * what $owed already includes of those so it isn't lumped into the price
 * (pair the return with their own lines, e.g. mankai_portal_session_value_tax_line()).
 *
 * @param int   $session_id Session post ID.
 * @param float $owed       Billable total after the coupon.
 * @param float $off        Dollars the coupon line shows (mankai_portal_session_coupon_line_amount()).
 * @param float $tax        Sales tax and fees already included in $owed, if any.
 * @return array<int, array{label:string, amount:float, sign:string}>
 */
function mankai_portal_session_coupon_summary_lines( $session_id, $owed, $off, $tax = 0.0 ) {
	$code = sanitize_text_field( (string) get_post_meta( absint( $session_id ), '_mankai_coupon_code', true ) );
	return array(
		array(
			'label'  => __( 'Session price', 'mankai-crm' ),
			'amount' => (float) $owed + (float) $off - (float) $tax,
			'sign'   => '',
		),
		array(
			'label'  => mankai_portal_session_coupon_credit_label( $session_id ),
			/* translators: %s: coupon code. The short name of the coupon line, where a row has no room for what it took off. */
			'short'  => '' !== $code ? sprintf( __( 'Coupon %s', 'mankai-crm' ), $code ) : __( 'Coupon', 'mankai-crm' ),
			'amount' => (float) $off,
			'sign'   => '−',
		),
	);
}
