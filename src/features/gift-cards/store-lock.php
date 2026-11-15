<?php
/**
 * The lock around the gift-card store.
 *
 * Every gift card lives in ONE option, and every write loads the whole list and saves it back, so a write that
 * does not hold this lock can overwrite the new balance a concurrent spend just saved. Spends and credits
 * (mankai_gc_deduct(), mankai_gc_credit_balance()) take it, and so do the writers that create, change, bind or
 * deactivate a card, through mankai_gc_with_store_lock().
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/shared/option-cache.php';

/**
 * Lock key covering the whole gift-card option array.
 *
 * Audit A7-02: the balance lock used to be keyed per card, but mankai_gc_get_all()
 * and mankai_gc_save_all() read and write ONE option holding every card. Two
 * deductions against DIFFERENT cards therefore each loaded the full array,
 * changed their own card, and wrote the whole thing back - so the second save
 * silently reverted the first card's new balance. A per-card lock cannot see
 * that; the lock has to cover the storage that is actually written.
 */
const MANKAI_GC_STORE_LOCK = 'mankai_gc_store';

/**
 * Takes the store lock, waiting a moment for whoever holds it, and forgets this request's cached copy of the card
 * list: code that ran before the lock (a code lookup, a validation) has read the list, and saving a change made to
 * that cached copy would write over what a spend that finished in the meantime saved.
 *
 * @param int $retries How many times to try, 50 ms apart (two seconds by default: spends, credits and card writes all
 *                     queue on this one lock, and a checkout told "busy" has to start over).
 * @return bool True when this request now holds the lock.
 */
function mankai_gc_store_lock_acquire( $retries = 40 ) {
	if ( ! function_exists( 'mankai_portal_lock_acquire' ) ) {
		return false;
	}
	for ( $try = 0; $try < $retries; $try++ ) {
		if ( mankai_portal_lock_acquire( MANKAI_GC_STORE_LOCK, 15 ) ) {
			mankai_portal_option_cache_forget( MANKAI_PORTAL_GIFT_CARDS_OPT );
			return true;
		}
		usleep( 50000 );
	}
	return false;
}

/**
 * Runs a write of the gift-card store while holding the store lock.
 *
 * The callback must read the cards itself (mankai_gc_get_all()) once it runs, so it sees what a spend that finished
 * just before saved.
 *
 * @param callable $write         Reads, changes and saves the cards; its return value is returned.
 * @param bool     $must_complete True for a write that cannot be lost (a card that was paid for): when the lock stays
 *                                busy for several seconds it runs anyway. False writes give up and return false.
 * @return mixed What the callback returned, or false when the lock could not be taken and the write was not run.
 */
function mankai_gc_with_store_lock( callable $write, $must_complete = false ) {
	$held = mankai_gc_store_lock_acquire( $must_complete ? 100 : 40 );
	if ( ! $held && ! $must_complete && function_exists( 'mankai_portal_lock_acquire' ) ) {
		return false;
	}
	if ( ! $held && function_exists( 'mankai_portal_option_cache_forget' ) ) {
		mankai_portal_option_cache_forget( MANKAI_PORTAL_GIFT_CARDS_OPT ); // A write that goes ahead without the lock still starts from the stored list.
	}
	try {
		return $write();
	} finally {
		if ( $held ) {
			mankai_portal_lock_release( MANKAI_GC_STORE_LOCK );
		}
	}
}
