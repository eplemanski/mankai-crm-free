<?php
/**
 * Payment-integrity module loader.
 *
 * Loaded via guarded `require_once` from the owned bootstrap-loaded files
 * (print-orders/renderer.php, coupons/domain.php, gift-cards/domain.php,
 * portal/booking-form.php, integrations/stripe.php) so no bootstrap manifest
 * edit is required. Safe to include any number of times in any order.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'MANKAI_PI_LOADED' ) ) {
	return;
}
define( 'MANKAI_PI_LOADED', 1 );

// The capture and reservation locks depend on the atomic primitive (A7-15).
if ( ! function_exists( 'mankai_portal_lock_acquire' ) && is_readable( dirname( __DIR__, 2 ) . '/shared/locks.php' ) ) {
	require_once dirname( __DIR__, 2 ) . '/shared/locks.php';
}

require_once __DIR__ . '/rate-limit.php';
require_once __DIR__ . '/slot-holds.php';
require_once __DIR__ . '/capture-locks.php';
require_once __DIR__ . '/paypal.php';
require_once __DIR__ . '/reconciliation.php';
require_once __DIR__ . '/stripe-pending.php';
// Paid booking payments that never became a booking and were never refunded are told to the studio, once.
require_once __DIR__ . '/stuck-payments.php';
