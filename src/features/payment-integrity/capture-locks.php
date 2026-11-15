<?php
/**
 * Atomic gateway capture / finalize locks (payment-integrity I8).
 *
 * Uses MySQL unique `option_name` via add_option() as the decider — the same
 * primitive as print-order PayPal return, quote convert claims, and slot holds.
 * Transient/meta check-then-set is NOT used here.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Default stale-lock takeover window (seconds). */
const MANKAI_PI_CAPTURE_LOCK_STALE = 600;

/**
 * Option name for a capture/finalize lock.
 *
 * @param string $lock_key Stable gateway transaction identity (e.g. sel_pp:{order_id}).
 * @return string
 */
function mankai_pi_capture_lock_option_name( $lock_key ) {
	$lock_key = sanitize_text_field( (string) $lock_key );
	if ( '' === $lock_key ) {
		return '';
	}
	return 'mankai_pi_pcap_lock_' . md5( $lock_key );
}

/**
 * Acquire an exclusive finalize/capture claim.
 *
 * @param string $lock_key    Stable unique key (PayPal order id / purpose-prefixed id).
 * @param int    $stale_after Seconds after which a dead holder may be taken over.
 * @return bool True when this request owns the claim.
 */
function mankai_pi_capture_lock_acquire( $lock_key, $stale_after = MANKAI_PI_CAPTURE_LOCK_STALE ) {
	$lock_key = sanitize_text_field( (string) $lock_key );
	$opt      = mankai_pi_capture_lock_option_name( $lock_key );
	if ( '' === $opt ) {
		return false;
	}

	$stale_after = max( 60, (int) $stale_after );

	// Prefer object-cache add when an external OC is active (same pattern as quote/stripe).
	if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() && function_exists( 'wp_cache_add' ) ) {
		if ( wp_cache_add( $opt, time(), 'mankai_pi_pcap', $stale_after ) ) {
			return true;
		}
		$lock_ts = (int) wp_cache_get( $opt, 'mankai_pi_pcap' );
		if ( $lock_ts && ( time() - $lock_ts ) > $stale_after ) {
			wp_cache_delete( $opt, 'mankai_pi_pcap' );
			return (bool) wp_cache_add( $opt, time(), 'mankai_pi_pcap', $stale_after );
		}
		return false;
	}

	// Audit A7-15: add_option() is not a decider - WordPress 7.1 issues
	// INSERT ... ON DUPLICATE KEY UPDATE, so both racers were told they held the
	// lock. The delete-then-add stale takeover below it was racy in the same
	// way: two callers could both delete and both add. The shared primitive
	// uses INSERT IGNORE plus a conditional UPDATE, which MySQL serialises.
	if ( function_exists( 'mankai_portal_lock_acquire' ) ) {
		return mankai_portal_lock_acquire( 'pi_capture:' . $opt, $stale_after );
	}

	// Fail closed rather than promise exclusivity we cannot deliver.
	return false;
}

/**
 * Release a previously acquired capture/finalize claim.
 *
 * @param string $lock_key Same key passed to acquire.
 * @return void
 */
function mankai_pi_capture_lock_release( $lock_key ) {
	$opt = mankai_pi_capture_lock_option_name( $lock_key );
	if ( '' === $opt ) {
		return;
	}
	if ( function_exists( 'mankai_portal_lock_release' ) ) {
		mankai_portal_lock_release( 'pi_capture:' . $opt );
	}
	// Legacy rows written by the pre-A7-15 implementation.
	if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() && function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( $opt, 'mankai_pi_pcap' );
	}
	delete_option( $opt );
}

/**
 * Whether a capture/finalize claim currently exists (held, possibly stale).
 *
 * @param string $lock_key Lock key.
 * @return bool
 */
function mankai_pi_capture_lock_held( $lock_key ) {
	$opt = mankai_pi_capture_lock_option_name( $lock_key );
	if ( '' === $opt ) {
		return false;
	}
	if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() && function_exists( 'wp_cache_get' ) ) {
		return false !== wp_cache_get( $opt, 'mankai_pi_pcap' );
	}
	return false !== get_option( $opt, false );
}
