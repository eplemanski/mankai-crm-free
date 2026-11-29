<?php
/**
 * Gift Card system - data layer, CRUD, balance tracking, AJAX.
 *
 * Storage: wp_option  key = 'mankai_portal_gift_cards'
 * Each gift card:
 *   id             (string)  uniqid
 *   code           (string)  uppercase, unique, 16-char
 *   original_value (float)   face value
 *   balance        (float)   current remaining balance
 *   currency       (string)  USD
 *   purchased_by   (int)     user ID of buyer (0 = admin-created)
 *   purchased_for  (string)  recipient email
 *   bound_user     (int)     user ID once activated (0 = unbound)
 *   txn_id         (string)  PayPal transaction ID for purchase
 *   active         (bool)
 *   created_at     (string)
 *   activated_at   (string)  first use timestamp
 *   history        (array)   usage log entries
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MANKAI_PORTAL_GIFT_CARDS_OPT', 'mankai_portal_gift_cards' );

/** Token-bound reservations held against card balances during external checkout (PAY-004). */
if ( ! defined( 'MANKAI_PORTAL_GC_RESERVATIONS_OPT' ) ) {
	define( 'MANKAI_PORTAL_GC_RESERVATIONS_OPT', 'mankai_portal_gc_reservations' );
}

// Balance and reservation mutations need the atomic lock primitive (A7-02/A7-03).
if ( ! function_exists( 'mankai_portal_lock_acquire' ) && is_readable( dirname( __DIR__, 2 ) . '/shared/locks.php' ) ) {
	require_once dirname( __DIR__, 2 ) . '/shared/locks.php';
}

if ( ! defined( 'MANKAI_PI_LOADED' ) && is_readable( dirname( __DIR__ ) . '/payment-integrity/loader.php' ) ) {
	require_once dirname( __DIR__ ) . '/payment-integrity/loader.php';
}

require_once __DIR__ . '/store-lock.php';
require_once __DIR__ . '/staff-writes.php';

// ─── Read / Write ────────────────────────────────────────────

/**
 * Returns every stored gift card.
 *
 * @return array Gift cards, or an empty array when none are stored.
 */
function mankai_gc_get_all() {
	$raw = get_option( MANKAI_PORTAL_GIFT_CARDS_OPT, array() );
	return is_array( $raw ) ? $raw : array();
}

/**
 * Saves the full gift card list.
 *
 * @param array $cards Gift cards to store.
 * @return void The stored list is replaced.
 */
function mankai_gc_save_all( array $cards ) {
	update_option( MANKAI_PORTAL_GIFT_CARDS_OPT, $cards, false );
}

/**
 * Returns one gift card by its id.
 *
 * @param string $id Gift card id.
 * @return array|null The card, or null when no card has that id.
 */
function mankai_gc_get( string $id ) {
	foreach ( mankai_gc_get_all() as $c ) {
		if ( ( $c['id'] ?? '' ) === $id ) return $c;
	}
	return null;
}

/**
 * Returns the gift card whose code matches, ignoring dashes and case.
 *
 * @param string $code Gift card code.
 * @return array|null The card, or null when the code is empty or unknown.
 */
function mankai_gc_find_by_code( string $code ) {
	$code = strtoupper( str_replace( '-', '', trim( $code ) ) );
	if ( '' === $code ) return null;
	foreach ( mankai_gc_get_all() as $c ) {
		$stored = strtoupper( str_replace( '-', '', $c['code'] ?? '' ) );
		if ( $stored === $code ) return $c;
	}
	return null;
}

/**
 * Returns the active gift cards bound to one user.
 *
 * @param int $user_id User id.
 * @return array Active cards bound to that user.
 */
function mankai_gc_get_cards_for_user( int $user_id ) {
	$cards = array();
	foreach ( mankai_gc_get_all() as $c ) {
		if ( (int) ( $c['bound_user'] ?? 0 ) === $user_id && ! empty( $c['active'] ) ) {
			$cards[] = $c;
		}
	}
	return $cards;
}

// ─── Code Generation ─────────────────────────────────────────

/**
 * Builds a random gift card code, retrying while the code is already stored.
 *
 * Makes up to 50 attempts. If every attempt collides with a stored code, the
 * last code generated is returned anyway.
 *
 * @return string A code of 16 characters in four hyphen-separated groups of four.
 */
function mankai_gc_generate_code() {
	$chars    = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
	$len      = strlen( $chars ) - 1;
	$attempts = 0;
	do {
		$code = '';
		for ( $i = 0; $i < 16; $i++ ) {
			if ( $i > 0 && $i % 4 === 0 ) $code .= '-';
			$code                               .= $chars[ wp_rand( 0, $len ) ];
		}
		$exists = mankai_gc_find_by_code( str_replace( '-', '', $code ) );
		++$attempts;
	} while ( $exists && $attempts < 50 );
	return $code;
}

// ─── CRUD ────────────────────────────────────────────────────

/**
 * Stores a new gift card and returns its id.
 *
 * @param array $data Card fields, including value, currency, buyer, and recipient.
 * @return string New gift card id.
 */
function mankai_gc_create( array $data ) {
	$id  = uniqid( 'gc_', true );
	$val = max( 0, (float) ( $data['value'] ?? 0 ) );

	$entry = array(
		'id'             => $id,
		'code'           => $data['code'] ?? mankai_gc_generate_code(),
		'original_value' => $val,
		'balance'        => $val,
		'currency'       => mankai_portal_sanitize_currency_meta( $data['currency'] ?? '' ),
		'purchased_by'   => absint( $data['purchased_by'] ?? 0 ),
		'purchased_for'  => sanitize_email( $data['purchased_for'] ?? '' ),
		'bound_user'     => absint( $data['bound_user'] ?? 0 ),
		'txn_id'         => sanitize_text_field( $data['txn_id'] ?? '' ),
		'active'         => true,
		'created_at'     => current_time( 'mysql' ),
		'activated_at'   => '',
		'history'        => array(),
	);

	// Under the store lock, like every other write of the one option that holds all the cards (a card must exist once paid for).
	mankai_gc_with_store_lock(
		static function () use ( $entry ) {
			$all   = mankai_gc_get_all();
			$all[] = $entry;
			mankai_gc_save_all( $all );
		},
		true
	);
	return $id;
}

/**
 * Writes fields onto one gift card and saves the list.
 *
 * @param string $id   Gift card id.
 * @param array  $data Values to write onto the card.
 * @return bool True when the card was found and saved, false otherwise.
 */
function mankai_gc_update( string $id, array $data ) {
	return mankai_gc_with_store_lock(
		static function () use ( $id, $data ) {
			$all = mankai_gc_get_all();
			foreach ( $all as &$c ) {
				if ( ( $c['id'] ?? '' ) === $id ) {
					foreach ( $data as $k => $v ) {
						$c[ $k ] = $v;
					}
					mankai_gc_save_all( $all );
					return true;
				}
			}
			unset( $c );
			return false;
		},
		true
	);
}

/**
 * Marks one gift card inactive.
 *
 * @param string $id Gift card id.
 * @return bool True when the card was found and saved, false otherwise.
 */
function mankai_gc_deactivate( string $id ) {
	return mankai_gc_update( $id, array( 'active' => false ) );
}

// ─── Reservations (PAY-004, invariant I6) ────────────────────
//
// A reservation earmarks part of a card's balance for one external checkout
// (Stripe session or PayPal order) so parallel checkouts can never both spend
// the same dollars. Reservations are token-bound, expire on TTL, are released
// on cancel/failure, and are consumed exactly once at booking commit.
// Storage: option MANKAI_PORTAL_GC_RESERVATIONS_OPT =
// array<token, array{v:int, card_id:string, amount:float, user_id:int, expires:int}>

/**
 * Returns every stored gift card reservation.
 *
 * @return array<string,array> Active + expired reservation rows keyed by token.
 */
function mankai_gc_reservations_get_all() {
	$raw = get_option( MANKAI_PORTAL_GC_RESERVATIONS_OPT, array() );
	return is_array( $raw ) ? $raw : array();
}

/**
 * Saves the gift card reservation rows.
 *
 * @param array<string,array> $rows Reservation rows keyed by token.
 * @return void The stored rows are replaced.
 */
function mankai_gc_reservations_save_all( array $rows ) {
	update_option( MANKAI_PORTAL_GC_RESERVATIONS_OPT, $rows, false );
}

/**
 * Drop expired rows. Mutates and returns the array (bounded: option only ever
 * holds in-flight checkouts).
 *
 * @param array<string,array> $rows Reservation rows.
 * @return array<string,array>
 */
function mankai_gc_reservations_prune( array $rows ) {
	$now = time();
	foreach ( $rows as $token => $row ) {
		if ( ! is_array( $row ) || (int) ( $row['expires'] ?? 0 ) < $now ) {
			unset( $rows[ $token ] );
		}
	}
	return $rows;
}

/**
 * Sum of active reservations against one card.
 *
 * @param string $card_id       Card id.
 * @param string $exclude_token Reservation token to ignore (the caller's own).
 * @return float
 */
function mankai_gc_get_active_reserved_amount( string $card_id, string $exclude_token = '' ) {
	$sum = 0.0;
	$now = time();
	mankai_portal_option_cache_forget( MANKAI_PORTAL_GC_RESERVATIONS_OPT ); // Called under the balance lock: read what other checkouts have earmarked right now.
	foreach ( mankai_gc_reservations_get_all() as $token => $row ) {
		if ( ! is_array( $row ) || ( $row['card_id'] ?? '' ) !== $card_id ) {
			continue;
		}
		if ( '' !== $exclude_token && (string) $token === $exclude_token ) {
			continue;
		}
		if ( (int) ( $row['expires'] ?? 0 ) < $now ) {
			continue;
		}
		$sum += (float) ( $row['amount'] ?? 0 );
	}
	return round( $sum, 2 );
}

/**
 * Spendable balance right now: card balance minus active reservations.
 *
 * @param string $card_id       Card id.
 * @param string $exclude_token Reservation token to ignore.
 * @return float 0.0 when the card is missing/inactive.
 */
function mankai_gc_get_available_balance( string $card_id, string $exclude_token = '' ) {
	$card = mankai_gc_get( $card_id );
	if ( ! $card || empty( $card['active'] ) ) {
		return 0.0;
	}
	return round( max( 0.0, (float) ( $card['balance'] ?? 0 ) - mankai_gc_get_active_reserved_amount( $card_id, $exclude_token ) ), 2 );
}

/**
 * Ownership-aware card validation by id (AUTH-001-safe: an anonymous user can
 * never spend a card bound to any account).
 *
 * @param string $card_id Card id (opaque, from a prior masked validate call).
 * @param int    $user_id Authenticated user id; 0 = anonymous.
 * @return array|WP_Error The card row, or cp_gc_not_found | cp_gc_inactive |
 *                        cp_gc_no_balance | cp_gc_login | cp_gc_owner.
 */
function mankai_gc_validate_for_user_by_id( string $card_id, int $user_id ) {
	$card = mankai_gc_get( $card_id );
	if ( ! $card ) {
		return new WP_Error( 'cp_gc_not_found', __( 'Gift card not found.', 'mankai-crm' ) );
	}
	if ( empty( $card['active'] ) ) {
		return new WP_Error( 'cp_gc_inactive', __( 'This gift card is no longer active.', 'mankai-crm' ) );
	}
	if ( (float) ( $card['balance'] ?? 0 ) <= 0 ) {
		return new WP_Error( 'cp_gc_no_balance', __( 'This gift card has no remaining balance.', 'mankai-crm' ) );
	}
	$bound = (int) ( $card['bound_user'] ?? 0 );
	if ( $bound > 0 && $user_id <= 0 ) {
		return new WP_Error( 'cp_gc_login', __( 'This gift card is tied to an account. Please log in to use it.', 'mankai-crm' ) );
	}
	if ( $bound > 0 && $bound !== $user_id ) {
		return new WP_Error( 'cp_gc_owner', __( 'This gift card is tied to a different account.', 'mankai-crm' ) );
	}
	return $card;
}

/**
 * Critical-section lock for the reservations option (a separate key from the
 * balance store, so the two never nest).
 *
 * Audit A7-03: this was a check-then-set transient - get_transient() then
 * set_transient() - so two requests could both observe "free" and both proceed.
 * Delegates to the atomic primitive in src/shared/locks.php.
 *
 * @return bool True when this request holds the lock.
 */
function mankai_gc_reservations_acquire_lock() {
	if ( ! function_exists( 'mankai_portal_lock_acquire' ) ) {
		return false;
	}
	$retries = 10;
	while ( $retries-- > 0 ) {
		if ( mankai_portal_lock_acquire( 'mankai_gc_reservations', 5 ) ) {
			mankai_portal_option_cache_forget( MANKAI_PORTAL_GC_RESERVATIONS_OPT ); // See mankai_gc_store_lock_acquire(): read the stored rows, not this request's copy.
			return true;
		}
		usleep( 50000 );
	}
	return false;
}

/**
 * Releases the lock that guards gift card reservations.
 *
 * @return void The lock is released when the lock helper is loaded.
 */
function mankai_gc_reservations_release_lock() {
	mankai_portal_lock_release( 'mankai_gc_reservations' );
}

/**
 * Reserve an exact amount of a card's balance for one checkout token.
 * All-or-nothing: fails when the available (unreserved) balance is short.
 *
 * Named for the Stripe booking flow that introduced it; the token is generic
 * (PayPal order ids and internal checkout tokens use the same reservation).
 *
 * @param string $card_id Card id.
 * @param float  $amount  Amount to earmark (> 0).
 * @param string $token   Checkout token / gateway order id (high entropy).
 * @param int    $user_id Resolved user (0 = anonymous, unbound cards only).
 * @param int    $ttl     Reservation lifetime in seconds.
 * @return true|WP_Error cp_gc_no_balance | ownership errors | cp_gc_lock_timeout.
 */
function mankai_gc_reserve_for_stripe_booking( string $card_id, float $amount, string $token, int $user_id, int $ttl = 3600 ) {
	$amount = round( (float) $amount, 2 );
	$token  = trim( $token );
	if ( $amount <= 0 || '' === $token ) {
		return new WP_Error( 'cp_gc_bad_reservation', __( 'Invalid gift card reservation.', 'mankai-crm' ) );
	}

	$card = mankai_gc_validate_for_user_by_id( $card_id, $user_id );
	if ( is_wp_error( $card ) ) {
		return $card;
	}

	if ( ! mankai_gc_reservations_acquire_lock() ) {
		return new WP_Error( 'cp_gc_lock_timeout', __( 'Could not reserve the gift card (busy). Please try again.', 'mankai-crm' ) );
	}
	mankai_portal_option_cache_forget( MANKAI_PORTAL_GIFT_CARDS_OPT ); // The balance is re-read below, under the lock.

	$rows      = mankai_gc_reservations_prune( mankai_gc_reservations_get_all() );
	$available = round( (float) ( mankai_gc_get( $card_id )['balance'] ?? 0 ), 2 ); // Re-read under the lock: a spend may have landed since validation.
	$now       = time();
	foreach ( $rows as $t => $row ) {
		if ( is_array( $row ) && ( $row['card_id'] ?? '' ) === $card_id && (string) $t !== $token && (int) ( $row['expires'] ?? 0 ) >= $now ) {
			$available -= (float) ( $row['amount'] ?? 0 );
		}
	}
	if ( $amount > round( $available, 2 ) + 0.001 ) {
		mankai_gc_reservations_release_lock();
		return new WP_Error( 'cp_gc_no_balance', __( 'This gift card does not have enough available balance (another checkout may be using it).', 'mankai-crm' ) );
	}

	$rows[ $token ] = array(
		'v'       => 1,
		'card_id' => $card_id,
		'amount'  => $amount,
		'user_id' => (int) $user_id,
		'expires' => $now + max( 60, (int) $ttl ),
	);
	mankai_gc_reservations_save_all( $rows );
	mankai_gc_reservations_release_lock();

	return true;
}

/**
 * Release a reservation (cancelled/failed checkout). Idempotent.
 *
 * @param string $token Reservation token.
 * @return bool True when a row was removed.
 */
function mankai_gc_release_stripe_booking_reservation( string $token ) {
	$token = trim( $token );
	if ( '' === $token || ! mankai_gc_reservations_acquire_lock() ) {
		return false;
	}
	$rows    = mankai_gc_reservations_get_all();
	$removed = false;
	if ( isset( $rows[ $token ] ) ) {
		unset( $rows[ $token ] );
		$removed = true;
	}
	$rows = mankai_gc_reservations_prune( $rows );
	mankai_gc_reservations_save_all( $rows );
	mankai_gc_reservations_release_lock();
	return $removed;
}

/**
 * Verify a reservation matches the checkout that is about to consume it.
 *
 * @param string $token   Reservation token.
 * @param string $card_id Expected card.
 * @param float  $amount  Expected earmarked amount.
 * @return true|WP_Error cp_gc_reservation_missing | cp_gc_reservation_mismatch | cp_gc_reservation_expired.
 */
function mankai_gc_verify_stripe_booking_reservation( string $token, string $card_id, float $amount ) {
	$rows = mankai_gc_reservations_get_all();
	$row  = isset( $rows[ trim( $token ) ] ) && is_array( $rows[ trim( $token ) ] ) ? $rows[ trim( $token ) ] : null;
	if ( ! $row ) {
		return new WP_Error( 'cp_gc_reservation_missing', __( 'Gift card reservation was not found. Please start checkout again.', 'mankai-crm' ) );
	}
	if ( ( $row['card_id'] ?? '' ) !== $card_id || abs( (float) ( $row['amount'] ?? 0 ) - round( (float) $amount, 2 ) ) > 0.009 ) {
		return new WP_Error( 'cp_gc_reservation_mismatch', __( 'Gift card reservation does not match this checkout.', 'mankai-crm' ) );
	}
	if ( (int) ( $row['expires'] ?? 0 ) < time() ) {
		return new WP_Error( 'cp_gc_reservation_expired', __( 'Gift card reservation expired. Please start checkout again.', 'mankai-crm' ) );
	}
	return true;
}

/**
 * Deduct from balance. Binds user on first use.
 *
 * Caps at the card's *available* balance (balance minus other checkouts'
 * active reservations). Pass the caller's own reservation token so a
 * reserved checkout can spend the amount it earmarked; the reservation is
 * removed in the same operation (consume-once).
 *
 * Audit B2-05: the history row used to carry the spent-against entity only
 * inside an English sentence ("Payment toward session #3930"), which differed
 * per call site and went through translation elsewhere, so "which sessions
 * consumed this card?" meant regex-scraping prose. The ids are in scope at
 * every call site, so they are stored structurally now. Existing rows keep
 * only the sentence; stored history is never rewritten.
 *
 * @param string $id                Card id.
 * @param float  $amount            Requested amount.
 * @param int    $user_id           Acting user.
 * @param string $description       History note.
 * @param string $reservation_token Own reservation to consume ('' = none).
 * @param int    $entity_id         Post id this spend is applied to (0 = none).
 * @param string $entity_type       'session'|'invoice'|'lead' ('' = none).
 * @param string $entity_currency   Currency the charge is denominated in. '' = resolve
 *                                  from $entity_id, so a call site cannot bypass the
 *                                  currency check by omitting the argument.
 * @return float|WP_Error Actual amount deducted, or WP_Error when the lock could not be
 *                        acquired (cp_gc_lock_timeout) or the card is denominated in a
 *                        different currency than the charge (cp_gc_currency_mismatch).
 */
function mankai_gc_deduct( string $id, float $amount, int $user_id, string $description = '', string $reservation_token = '', int $entity_id = 0, string $entity_type = '', string $entity_currency = '' ) {
	// 2026-09 multi-currency audit: what this charge is denominated in. Resolved
	// BEFORE the store lock is taken - it is a post-meta read, and the lock below
	// serialises every gift-card balance write on the site, so nothing that can be
	// done outside it should be done inside it.
	//
	// A caller that knows the figure passes it (the booking form charges in its
	// form's own payment_currency, and a lead post carries no `currency` meta at
	// all); otherwise it comes from the entity itself, so a call site cannot
	// bypass the check below just by omitting the argument.
	$charge_currency = strtoupper( trim( (string) $entity_currency ) );
	if ( '' === $charge_currency && $entity_id > 0 ) {
		$charge_currency = strtoupper( trim( (string) mankai_portal_get_currency( $entity_id ) ) );
	}
	// Legacy/absent currency is USD, never "whatever is configured right now"
	// ({@see mankai_portal_get_currency()}'s pinned fallback).
	if ( '' === $charge_currency ) {
		$charge_currency = 'USD';
	}

	// Audit A7-02: this was a check-then-set transient keyed per CARD. Two
	// problems at once - get_transient()/set_transient() is not atomic, so two
	// requests could both enter; and the write below is mankai_gc_save_all(), which
	// persists the whole option array, so even a perfect per-card lock let a
	// deduction on one card revert a concurrent deduction on another. The lock
	// now covers the storage that is actually written.
	if ( ! mankai_gc_store_lock_acquire() ) {
		return new WP_Error(
			'cp_gc_lock_timeout',
			__( 'Could not update gift card (busy). Please try again.', 'mankai-crm' )
		);
	}

	$all      = mankai_gc_get_all();
	$deducted = 0;
	$found    = false;
	foreach ( $all as &$c ) {
		if ( ( $c['id'] ?? '' ) !== $id ) continue;
		$found = true;
		if ( empty( $c['active'] ) ) break;

		// 2026-09 multi-currency audit: the deduction below is a pure scalar
		// min( $amount, $spendable ) and had NO currency check at all, so a card
		// minted in one currency paid a differently-denominated entity at FACE
		// VALUE - a $500 USD card clearing a EUR 500 invoice, real value moved
		// with no conversion and no warning. This needs no admin mistake to
		// trigger: cards mint in the site default as it stood on purchase day,
		// while a booking form prices in its own payment_currency, so once more
		// than one currency is live the mismatch is the normal case, not an edge.
		//
		// A card with no currency of its own is legacy data and legacy money is
		// USD - the same rule mankai_portal_ledger_payment_currency_counts() codifies
		// for a payment against an entity (blank counts on USD, mismatches
		// anything else). Both sides are normalised to 'USD' above/here first, so
		// this equality has that function's exact truth table without depending on
		// shared/ledger.php being loaded; USD-only data therefore never starts
		// failing a check it used to pass.
		$card_currency = strtoupper( trim( (string) ( $c['currency'] ?? '' ) ) );
		if ( '' === $card_currency ) {
			$card_currency = 'USD';
		}
		if ( $card_currency !== $charge_currency ) {
			// Same release the success path does below - the lock must not be held
			// across this early return.
			mankai_portal_lock_release( MANKAI_GC_STORE_LOCK );
			// Deliberately NOT consuming $reservation_token: the checkout did not
			// spend anything, so the earmark stays until it expires on TTL.
			return new WP_Error(
				'cp_gc_currency_mismatch',
				__( "This gift card is in a different currency than what's being charged and can't be applied here.", 'mankai-crm' )
			);
		}

		$bal = (float) ( $c['balance'] ?? 0 );
		// Invariant I6: never spend dollars another in-flight checkout reserved.
		$reserved_others = mankai_gc_get_active_reserved_amount( $id, $reservation_token );
		$spendable       = max( 0.0, round( $bal - $reserved_others, 2 ) );
		$deducted        = min( $amount, $spendable );
		$c['balance']    = round( $bal - $deducted, 2 );

		if ( empty( $c['activated_at'] ) ) {
			$c['activated_at'] = current_time( 'mysql' );
		}
		if ( ! (int) ( $c['bound_user'] ?? 0 ) && $user_id ) {
			$c['bound_user'] = $user_id;
		}

		$c['history'][] = array(
			'date'        => current_time( 'mysql' ),
			'amount'      => $deducted,
			'balance'     => $c['balance'],
			'description' => $description,
			'user_id'     => $user_id,
			// Audit B2-05: structured back-reference, not prose.
			'entity_id'   => $entity_id > 0 ? $entity_id : 0,
			'entity_type' => $entity_id > 0 ? sanitize_key( $entity_type ) : '',
		);

		if ( $c['balance'] <= 0 ) {
			$c['active'] = false;
		}
		break;
	}
	unset( $c );
	if ( $found ) {
		mankai_gc_save_all( $all );
	}
	mankai_portal_lock_release( MANKAI_GC_STORE_LOCK );

	// Consume-once: the reservation is spent together with the balance. A crash
	// between the save above and this release leaves the reservation to expire
	// on TTL — the safe direction (temporary under-spend, never over-spend).
	if ( '' !== $reservation_token && $found ) {
		mankai_gc_release_stripe_booking_reservation( $reservation_token );
	}

	return $deducted;
}

/**
 * Write one activity-log row for a successful gift-card redemption.
 *
 * Audit B2-10. Correction to the finding as written: a gift-card redemption
 * that produces a payment post DOES already get a generic `payment_received`
 * row via mankai_portal_payment_recorded. What was missing is any record that the
 * money came from a gift card, which card it was, or what is left on it - so
 * in the session feed a redemption was indistinguishable from a Stripe charge.
 * This row supplies exactly that and deliberately does not restate the amount
 * in its title. (Coupons had no row at all; see mankai_coupon_log_redemption().)
 *
 * Call this only AFTER the ledger payment post exists, so a redemption that
 * failed to record (and was reversed on the card) never logs as a success.
 *
 * Audit B2-09: the code is masked here and nowhere stored in full.
 *
 * @param array<string,mixed> $card        Card row.
 * @param float               $amount      Amount actually deducted.
 * @param int                 $entity_id   Session or invoice post id.
 * @param string              $entity_type 'session'|'invoice'|'lead'.
 * @param int                 $user_id     Acting user.
 * @param int                 $payment_id  Ledger payment post id (0 if none).
 * @return int|false Activity row id, or false.
 */
function mankai_gc_log_redemption_activity( $card, $amount, $entity_id, $entity_type, $user_id = 0, $payment_id = 0 ) {
	if ( ! function_exists( 'mankai_portal_log_activity' ) ) {
		return false;
	}

	$card   = is_array( $card ) ? $card : array();
	$amount = round( (float) $amount, 2 );
	if ( $amount <= 0 ) {
		return false;
	}

	$entity_id   = absint( $entity_id );
	$entity_type = sanitize_key( (string) $entity_type );
	$session_id  = ( 'session' === $entity_type ) ? $entity_id : 0;

	$masked   = mankai_gc_mask_code( (string) ( $card['code'] ?? '' ) );
	$currency = strtoupper( (string) ( $card['currency'] ?? mankai_portal_get_default_currency() ) );

	$money_fmt = static function ( $n ) use ( $currency ) {
		return mankai_portal_format_money_plain( (float) $n, $currency );
	};

	// The generic `payment_received` row that mankai_portal_payment_recorded already
	// fires carries the money; this row exists to say WHICH card was redeemed
	// and what is left on it, so the two do not restate the same figure.
	$title = sprintf(
		/* translators: %s: masked gift card code */
		__( 'Gift card redeemed (%s)', 'mankai-crm' ),
		$masked
	);
	$description = sprintf(
		/* translators: 1: money amount applied, 2: remaining balance on the card */
		__( 'Applied %1$s. Remaining on card: %2$s.', 'mankai-crm' ),
		$money_fmt( $amount ),
		$money_fmt( (float) ( $card['balance'] ?? 0 ) )
	);

	return mankai_portal_log_activity(
		array(
			'session_id'    => $session_id,
			'type'          => 'gift_card_redeemed',
			'title'         => $title,
			'description'   => $description,
			'actor_type'    => $user_id ? 'client' : 'system',
			'actor_user_id' => absint( $user_id ),
			'metadata'      => array(
				'gift_card_id'   => (string) ( $card['id'] ?? '' ),
				'gift_card_code' => $masked,
				'amount'         => $amount,
				'currency'       => $currency,
				'balance_after'  => round( (float) ( $card['balance'] ?? 0 ), 2 ),
				'entity_id'      => $entity_id,
				'entity_type'    => $entity_type,
				'payment_id'     => absint( $payment_id ),
			),
		)
	);
}

/**
 * Find a gift card previously created from a given gateway purchase transaction id.
 * Used to make gift-card purchase idempotent (one card per captured payment).
 *
 * @param string $txn_id Gateway transaction id stored at purchase time.
 * @return array|null The card, or null when no card was minted for this txn.
 */
function mankai_gc_find_purchase_by_txn_id( string $txn_id ) {
	$txn_id = trim( $txn_id );
	if ( '' === $txn_id ) {
		return null;
	}
	foreach ( mankai_gc_get_all() as $c ) {
		if ( (string) ( $c['txn_id'] ?? '' ) === $txn_id ) {
			return $c;
		}
	}
	return null;
}

/**
 * Credit (add back) balance to a card. Compensating transaction used when a deduction
 * succeeded but the matching payment record could not be saved, so a client is never
 * charged a gift card without a corresponding ledger payment.
 *
 * @param string $id     Card id.
 * @param float  $amount Amount to credit back (>0).
 * @return bool True when credited.
 */
function mankai_gc_credit_balance( string $id, float $amount ) {
	$amount = round( max( 0.0, (float) $amount ), 2 );
	if ( '' === $id || $amount <= 0 ) {
		return false;
	}

	// Audit A7-02, same defect as mankai_gc_deduct() and on the refund path: a
	// per-card check-then-set transient guarding a whole-array write. This one
	// never even tested whether it had the lock - it waited, then set it
	// regardless - so a credit-back could be silently reverted by a concurrent
	// write to any other card.
	if ( ! mankai_gc_store_lock_acquire() ) {
		// Never silently drop a reversal: the caller must be able to retry.
		return false;
	}

	$all   = mankai_gc_get_all();
	$found = false;
	foreach ( $all as &$c ) {
		if ( ( $c['id'] ?? '' ) !== $id ) {
			continue;
		}
		$found        = true;
		$bal          = (float) ( $c['balance'] ?? 0 );
		$c['balance'] = round( $bal + $amount, 2 );
		if ( $c['balance'] > 0 ) {
			$c['active'] = true;
		}
		$c['history'][] = array(
			'date'        => current_time( 'mysql' ),
			'amount'      => -$amount,
			'balance'     => $c['balance'],
			'description' => 'Reversal: payment record could not be saved',
			'user_id'     => 0,
		);
		break;
	}
	unset( $c );
	if ( $found ) {
		mankai_gc_save_all( $all );
	}
	mankai_portal_lock_release( MANKAI_GC_STORE_LOCK );
	return $found;
}

// ─── Validate (frontend) ────────────────────────────────────

/**
 * Checks whether a gift card code can be used by this user.
 *
 * @param string $code    Gift card code, with or without dashes.
 * @param int    $user_id User id to check against a bound card; 0 is a guest, who cannot use a bound card.
 * @return array Valid flag and error text, or the card when it can be used.
 */
function mankai_gc_validate( string $code, int $user_id = 0 ) {
	$card = mankai_gc_find_by_code( $code );
	if ( ! $card ) {
		return array(
			'valid' => false,
			'error' => __( 'Gift card not found.', 'mankai-crm' ),
		);
	}
	if ( empty( $card['active'] ) ) {
		return array(
			'valid' => false,
			'error' => __( 'This gift card is no longer active.', 'mankai-crm' ),
		);
	}
	if ( (float) ( $card['balance'] ?? 0 ) <= 0 ) {
		return array(
			'valid' => false,
			'error' => __( 'This gift card has no remaining balance.', 'mankai-crm' ),
		);
	}
	$bound = (int) ( $card['bound_user'] ?? 0 );
	if ( $bound > 0 && $bound !== $user_id ) { // The submit's own test and words (mankai_gc_validate_for_user_by_id()).
		return array(
			'valid' => false,
			'error' => $user_id > 0 ? __( 'This gift card is tied to a different account.', 'mankai-crm' ) : __( 'This gift card is tied to an account. Please log in to use it.', 'mankai-crm' ),
		);
	}
	return array(
		'valid' => true,
		'card'  => $card,
	);
}

/**
 * Redact any gift-card code appearing inside free text.
 *
 * Audit B2-09: the full code was written verbatim into payment_note at four
 * sites and then rendered unmasked on at least seven surfaces - the invoice
 * payment history, the client transactions page, the client dashboard feed, the
 * staff client archive and the calendar payment strip among them. Masking only
 * at the point of writing would leave every existing row exposed, so this runs
 * on READ as well, which covers notes already stored.
 *
 * Codes are 16 characters from a deliberately unambiguous alphabet (no I, O, 0
 * or 1) grouped in fours, so the pattern cannot collide with ordinary prose.
 *
 * @param string $text Free text that may embed a code.
 * @return string Text with any code masked to ****-****-****-LAST4.
 */
function mankai_gc_redact_codes_in_text( $text ) {
	$text = (string) $text;
	if ( '' === $text ) {
		return '';
	}

	return (string) preg_replace_callback(
		'/\b[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}-([A-HJ-NP-Z2-9]{4})\b/',
		static function ( $m ) {
			return '****-****-****-' . $m[1];
		},
		$text
	);
}

/**
 * Masks a gift card code so only the last four characters show.
 *
 * @param string $code Full code, with optional dashes.
 * @return string Masked code, or four asterisks when fewer than four characters remain.
 */
function mankai_gc_mask_code( string $code ): string {
	$clean = strtoupper( (string) preg_replace( '/[^A-Z0-9]/', '', $code ) );
	if ( strlen( $clean ) < 4 ) {
		return '****';
	}
	$last = substr( $clean, -4 );

	return '****-****-****-' . $last;
}

// ─── Email: Remaining Balance ────────────────────────────────

/**
 * Emails the remaining gift card balance when the card still has funds.
 *
 * @param string $card_id         Gift card id.
 * @param string $recipient_email Address to send to. Empty uses the bound user's email.
 * @return void The email is sent when a card, a balance, and an address exist.
 */
function mankai_gc_send_balance_email( string $card_id, string $recipient_email = '' ) {
	$card = mankai_gc_get( $card_id );
	if ( ! $card ) return;

	$balance = (float) ( $card['balance'] ?? 0 );
	if ( $balance <= 0 ) return;

	$email = $recipient_email;
	if ( ! $email ) {
		$u     = get_userdata( (int) ( $card['bound_user'] ?? 0 ) );
		$email = $u ? $u->user_email : '';
	}
	if ( ! $email || mankai_gc_balance_email_is_held( $card_id, $card, $recipient_email ) ) {
		return;
	}

	$curr = strtoupper( (string) ( $card['currency'] ?? mankai_portal_get_default_currency() ) );

	// The email events module loads before this file (src/bootstrap.php), so there is no plain-text fallback.
	mankai_portal_email_events_send_event(
		'gift_card_balance_update',
		array(
			'_override_recipient' => $email,
			'gc_code'             => $card['code'],
			'gc_balance'          => mankai_portal_email_events_format_money_plain( $balance, $curr ),
		)
	);
}

// ─── Email: New Gift Card ────────────────────────────────────

/**
 * Email a new gift card to the person it is for, with the buyer's own note
 * when they wrote one ({{message}}: the stock template shows it only then).
 *
 * The email events module loads on every request before this file
 * (src/bootstrap.php, integrations/email-events-loader.php), so the themed
 * email is the only path: the plain-text copy that stood here never ran.
 *
 * @param string $card_id    Gift card ID.
 * @param string $buyer_name Who bought it; '' names the studio.
 * @return void
 */
function mankai_gc_send_gift_email( string $card_id, string $buyer_name = '' ) {
	$card  = mankai_gc_get( $card_id );
	$email = $card ? (string) ( $card['purchased_for'] ?? '' ) : '';
	if ( '' === $email || ! function_exists( 'mankai_portal_email_events_send_event' ) ) {
		return;
	}
	$value = (float) ( $card['original_value'] ?? 0 );
	$curr  = strtoupper( (string) ( $card['currency'] ?? mankai_portal_get_default_currency() ) );

	mankai_portal_email_events_send_event(
		'gift_card_purchased',
		array(
			'_override_recipient' => $email,
			'gc_code'             => (string) $card['code'],
			'gc_value'            => mankai_portal_email_events_format_money_plain( $value, $curr ),
			'buyer_name'          => '' !== $buyer_name ? $buyer_name : ( function_exists( 'mankai_portal_email_events_studio_site_name' ) ? mankai_portal_email_events_studio_site_name() : get_bloginfo( 'name' ) ),
			'message'             => (string) ( $card['gift_message'] ?? '' ),
		)
	);
}

// ─── AJAX: Validate gift card (frontend) ─────────────────────

add_action( 'wp_ajax_mankai_gc_validate', 'mankai_gc_ajax_validate' );
add_action( 'wp_ajax_nopriv_mankai_gc_validate', 'mankai_gc_ajax_validate' );

/**
 * Answers the booking form's gift card check with a JSON result.
 *
 * @return void Sends a JSON response and stops.
 */
function mankai_gc_ajax_validate() {
	if ( ! check_ajax_referer( 'mankai_bf_submit', 'nonce', false ) ) {
		// JSON with a fresh token (not a bare -1): the booking page retries once.
		wp_send_json_error(
			array(
				'message' => __( 'This page was open for a while, so its security check expired. Please try again.', 'mankai-crm' ),
				'code'    => 'cp_bf_nonce',
				'nonce'   => wp_create_nonce( 'mankai_bf_submit' ),
			),
			403
		);
	}

	// SEC-003: bounded per-IP budget against gift-card-code brute force.
	$rl = mankai_pi_rate_limit( 'gc_validate', array( mankai_pi_client_ip() ), 15, 60 );
	if ( is_wp_error( $rl ) ) {
		wp_send_json_error( array( 'message' => $rl->get_error_message() ), 429 );
	}

	$code    = sanitize_text_field( wp_unslash( $_POST['gc_code'] ?? '' ) );
	$user_id = is_user_logged_in() ? get_current_user_id() : 0;

	$result = mankai_gc_validate( $code, $user_id );

	if ( $result['valid'] ) {
		$c = $result['card'];

		// 2026-09 multi-currency audit: this preview endpoint has no session/entity
		// context to resolve currency from, unlike mankai_gc_deduct() at real
		// submission - so the client tells us what it's checking out in (the same
		// C.settings.payment_currency already driving the displayed prices). This
		// check is advisory only: it cannot be spoofed into crediting real value,
		// because mankai_gc_deduct() independently re-resolves and re-checks currency
		// server-side from the entity at deduction time regardless of what this
		// endpoint decides. Its only job is to stop the client from being shown a
		// misleading "paid in full" preview for a card that will actually be
		// rejected the moment the booking is submitted.
		$card_currency     = strtoupper( trim( (string) ( $c['currency'] ?? '' ) ) ) ?: 'USD';
		$expected_currency = strtoupper( trim( sanitize_text_field( wp_unslash( $_POST['expected_currency'] ?? '' ) ) ) );
		if ( ! $expected_currency ) {
			$expected_currency = mankai_portal_get_default_currency();
		}
		if ( $card_currency !== $expected_currency ) {
			wp_send_json_error(
				array(
					'message' => __( 'This gift card is in a different currency than what\'s being charged and can\'t be applied here.', 'mankai-crm' ),
					'code'    => 'cp_gc_currency_mismatch',
				)
			);
		}

		// Spendable = balance minus other in-flight checkout reservations (I6).
		$available = mankai_gc_get_available_balance( (string) $c['id'] );
		if ( $available <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'This gift card is currently in use by another checkout. Please try again in a few minutes.', 'mankai-crm' ) ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_send_json_success(
				array(
					'valid'   => true,
					'card_id' => $c['id'],
					'code'    => mankai_gc_mask_code( $c['code'] ),
					// Spendable amount, so the booking total is right before paying.
					// Holding the code already grants spending it.
					'balance' => $available,
				)
			);
		} else {
			wp_send_json_success(
				array(
					'card_id'  => $c['id'],
					'code'     => $c['code'],
					'balance'  => $available,
					'currency' => $c['currency'] ?? mankai_portal_get_default_currency(),
				)
			);
		}
	} else {
		wp_send_json_error( array( 'message' => $result['error'] ) );
	}
}

// ─── Bind card to user (wallet) without deducting ────────────

/**
 * Binds an active gift card to a user without spending its balance.
 *
 * @param string $card_id Gift card id.
 * @param int    $user_id User id to bind.
 * @return bool True when the card was bound, false when it is missing, inactive, or bound to someone else.
 */
function mankai_gc_bind_to_user( string $card_id, int $user_id ) {
	return mankai_gc_with_store_lock(
		static function () use ( $card_id, $user_id ) {
			$all    = mankai_gc_get_all();
			$result = false;
			foreach ( $all as &$c ) {
				if ( ( $c['id'] ?? '' ) !== $card_id ) {
					continue;
				}
				$existing = (int) ( $c['bound_user'] ?? 0 );
				if ( empty( $c['active'] ) || ( $existing && $existing !== $user_id ) ) {
					break;
				}
				$c['bound_user'] = $user_id;
				if ( empty( $c['activated_at'] ) ) {
					$c['activated_at'] = current_time( 'mysql' );
				}
				$result = true;
				break;
			}
			unset( $c );
			if ( $result ) {
				mankai_gc_save_all( $all );
			}
			return $result;
		}
	);
}

// ─── AJAX: Add gift card to account (wallet) ─────────────────

add_action( 'wp_ajax_mankai_gc_add_to_account', 'mankai_gc_ajax_add_to_account' );

/**
 * Adds a gift card to the logged-in user's account.
 *
 * @return void Sends a JSON response and stops.
 */
function mankai_gc_ajax_add_to_account() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => __( 'Not logged in.', 'mankai-crm' ) ) );
	}
	check_ajax_referer( 'mankai_portal_billing', '_nonce' );

	$user_id = get_current_user_id();
	$code    = sanitize_text_field( wp_unslash( $_POST['gc_code'] ?? '' ) );

	if ( ! $code ) {
		wp_send_json_error( array( 'message' => __( 'Please enter a gift card code.', 'mankai-crm' ) ) );
	}

	$result = mankai_gc_validate( $code, $user_id );
	if ( ! $result['valid'] ) {
		wp_send_json_error( array( 'message' => $result['error'] ) );
	}

	$card  = $result['card'];
	$bound = mankai_gc_bind_to_user( $card['id'], $user_id );
	if ( ! $bound ) {
		wp_send_json_error( array( 'message' => __( 'This card is already tied to a different account.', 'mankai-crm' ) ) );
	}

	wp_send_json_success(
		array(
			'message' => __( 'Gift card added to your account!', 'mankai-crm' ),
			'code'    => $card['code'],
			'balance' => (float) $card['balance'],
		)
	);
}

// ─── AJAX: Apply gift card from billing page ─────────────────

add_action( 'wp_ajax_mankai_gc_apply_to_session', 'mankai_gc_ajax_apply_to_session' );

/**
 * Applies gift card balance toward a session and records the payment.
 *
 * @return void Sends a JSON response and stops.
 */
function mankai_gc_ajax_apply_to_session() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => __( 'Not logged in.', 'mankai-crm' ) ) );
	}
	check_ajax_referer( 'mankai_portal_billing', '_nonce' );

	$user_id    = get_current_user_id();
	$card_code  = sanitize_text_field( wp_unslash( $_POST['gc_code'] ?? '' ) );
	$session_id = absint( wp_unslash( $_POST['session_id'] ?? 0 ) );
	$amount     = floatval( wp_unslash( $_POST['amount'] ?? 0 ) );

	if ( ! $session_id || $amount <= 0 ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'mankai-crm' ) ) );
	}

	if ( ! mankai_gc_session_apply_target_ok( $user_id, $session_id ) || ! mankai_portal_invoice_is_client_visible( $session_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Access denied.', 'mankai-crm' ) ) );
	}

	$result = mankai_gc_validate( $card_code, $user_id );
	if ( ! $result['valid'] ) {
		wp_send_json_error( array( 'message' => $result['error'] ) );
	}

	$card = $result['card'];
	mankai_gc_bind_to_user( $card['id'], $user_id );

	$server_max = mankai_gc_apply_max_amount( $session_id, $amount, (float) $card['balance'] );
	if ( $server_max <= 0 ) {
		wp_send_json_error( array( 'message' => __( 'No applicable balance. The session may already be fully paid.', 'mankai-crm' ) ) );
	}
	$max_applicable = $server_max;

	// Audit B2-06: this path deliberately does NOT mirror the booking form's
	// `_cp_gc_*` session meta. Those keys duplicate money that the payment post
	// below already holds canonically (`amount`, `session_id`, `_mankai_gc_id`), and
	// a second scalar cannot represent a second redemption against the same
	// session anyway. The payment post is the single source of truth.
	$deducted = mankai_gc_deduct( $card['id'], $max_applicable, $user_id, 'Payment toward session #' . $session_id, '', $session_id, 'session' );

	if ( is_wp_error( $deducted ) ) {
		wp_send_json_error( array( 'message' => $deducted->get_error_message() ) );
	}

	if ( $deducted > 0 ) {
		$title  = mankai_i18n_payment_title( 'gift_card', get_the_title( $session_id ) );
		$pay_id = wp_insert_post(
			array(
				'post_type'   => MANKAI_PORTAL_PAYMENT_CPT,
				'post_status' => 'publish',
				'post_title'  => $title,
			),
			true
		);

		if ( ! is_wp_error( $pay_id ) ) {
			$currency = get_post_meta( $session_id, 'mankai_currency', true ) ? get_post_meta( $session_id, 'mankai_currency', true ) : mankai_portal_get_default_currency();
			update_post_meta( $pay_id, 'mankai_project_id', $session_id );
			update_post_meta( $pay_id, 'mankai_session_id', $session_id );
			update_post_meta( $pay_id, 'mankai_client_user_id', $user_id );
			update_post_meta( $pay_id, 'mankai_amount', round( $deducted, 2 ) );
			update_post_meta( $pay_id, 'mankai_payment_amount', round( $deducted, 2 ) );
			update_post_meta( $pay_id, 'mankai_currency', $currency );
			update_post_meta( $pay_id, 'mankai_paid_at', current_time( 'mysql' ) );
			update_post_meta( $pay_id, 'mankai_payment_status', 'completed' );
			update_post_meta( $pay_id, 'mankai_payment_method', 'gift_card' );
			update_post_meta( $pay_id, 'mankai_payment_type', 'session_payment' );
			update_post_meta( $pay_id, 'mankai_payment_category', 'session_payment' );
			update_post_meta( $pay_id, 'mankai_gateway_provider', 'gift_card' );
			update_post_meta( $pay_id, 'mankai_gateway_transaction_id', mankai_gc_apply_txn_id( (string) $card['id'], (int) $pay_id ) );
			// Audit B2-09: masked, never the full code. The structured link below is
			// what makes the redemption traceable (B2-05/B2-06).
			update_post_meta( $pay_id, 'mankai_payment_note', 'Gift card ' . mankai_gc_mask_code( (string) $card['code'] ) );
			update_post_meta( $pay_id, '_mankai_gc_id', (string) ( $card['id'] ?? '' ) );
			update_post_meta( $pay_id, 'mankai_applies_to_project_balance', 1 );

			mankai_gc_announce_payment( (int) $pay_id, (int) $session_id, (int) $user_id );

			// Audit B2-10: after the ledger payment exists, never before.
			mankai_gc_log_redemption_activity( mankai_gc_get( $card['id'] ) ?: $card, (float) $deducted, $session_id, 'session', $user_id, (int) $pay_id );
		} else {
			// Payment record failed after the card was charged: reverse the deduction so the client is never
			// debited without a corresponding ledger payment.
			mankai_gc_credit_balance( $card['id'], (float) $deducted );
			wp_send_json_error( array( 'message' => __( 'Could not record the gift card payment. Your gift card was not charged.', 'mankai-crm' ) ) );
		}

		$updated_card = mankai_gc_get( $card['id'] );
		$new_balance  = (float) ( $updated_card['balance'] ?? 0 );
		if ( $new_balance > 0 ) {
			mankai_gc_send_balance_email( $card['id'] );
		}

		wp_send_json_success(
			array(
				'message'      => mankai_gc_applied_message( $deducted ),
				'amount'       => $deducted,
				'card_balance' => $new_balance,
			)
		);
	}

	wp_send_json_error( array( 'message' => __( 'Could not process gift card.', 'mankai-crm' ) ) );
}

add_action( 'wp_ajax_mankai_gc_apply_to_invoice', 'mankai_gc_ajax_apply_to_invoice' );

/**
 * Apply gift card balance toward a standalone invoice (mankai_crm_invoice), including milestone-linked invoices.
 */
function mankai_gc_ajax_apply_to_invoice() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => __( 'Not logged in.', 'mankai-crm' ) ) );
	}
	check_ajax_referer( 'mankai_portal_billing', '_nonce' );

	$user_id    = get_current_user_id();
	$card_code  = sanitize_text_field( wp_unslash( $_POST['gc_code'] ?? '' ) );
	$invoice_id = absint( wp_unslash( $_POST['invoice_id'] ?? 0 ) );
	$amount     = floatval( wp_unslash( $_POST['amount'] ?? 0 ) );

	if ( ! $invoice_id || $amount <= 0 ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'mankai-crm' ) ) );
	}

	if ( ! mankai_portal_user_can_pay_toward_entity( $user_id, $invoice_id ) || ! mankai_portal_invoice_is_client_visible( $invoice_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Access denied.', 'mankai-crm' ) ) );
	}

	$result = mankai_gc_validate( $card_code, $user_id );
	if ( ! $result['valid'] ) {
		wp_send_json_error( array( 'message' => $result['error'] ) );
	}

	$card = $result['card'];
	mankai_gc_bind_to_user( $card['id'], $user_id );

	$server_max = mankai_gc_apply_max_amount( $invoice_id, $amount, (float) $card['balance'] );
	if ( $server_max <= 0 ) {
		wp_send_json_error( array( 'message' => __( 'No applicable balance. The invoice may already be fully paid.', 'mankai-crm' ) ) );
	}

	$deducted = mankai_gc_deduct( $card['id'], $server_max, $user_id, 'Payment toward invoice #' . $invoice_id, '', $invoice_id, 'invoice' );

	if ( is_wp_error( $deducted ) ) {
		wp_send_json_error( array( 'message' => $deducted->get_error_message() ) );
	}

	if ( $deducted > 0 && defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		$title  = mankai_i18n_payment_title( 'gift_card', get_the_title( $invoice_id ) );
		$pay_id = wp_insert_post(
			array(
				'post_type'   => MANKAI_PORTAL_PAYMENT_CPT,
				'post_status' => 'publish',
				'post_title'  => $title,
			),
			true
		);

		if ( ! is_wp_error( $pay_id ) ) {
			$currency = get_post_meta( $invoice_id, 'mankai_currency', true ) ? get_post_meta( $invoice_id, 'mankai_currency', true ) : mankai_portal_get_default_currency();
			$ptype    = mankai_portal_calc_payment_type( $invoice_id, $deducted );

			// Audit B2-07: `project_id` on this payment holds the invoice ACCOUNT
			// id, and an account can itself be a session post, or a milestone
			// invoice raised from one. The old code wrote no
			// back-reference at all, so gift-card spend against a job was
			// unreachable from that job by any query. Resolve the originating
			// entity and persist it.
			//
			// `session_id` is only written when the account IS the session - the
			// same key the booking path and mankai_gc_apply_to_session already write.
			// A milestone invoice keeps its own account and records the parent in
			// clearly namespaced meta instead, so no ledger total can pick it up
			// twice. Neither key is read by src/shared/ledger.php.
			$gc_src_id     = $invoice_id;
			$gc_src_type   = 'invoice';
			$gc_account_pt = get_post_type( $invoice_id );
			if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $gc_account_pt ) {
				$gc_src_type = 'session';
			} else {
				$gc_parent    = absint( get_post_meta( $invoice_id, 'mankai_invoice_source_project_id', true ) );
				$gc_parent_pt = $gc_parent ? get_post_type( $gc_parent ) : '';
				if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $gc_parent_pt ) {
					$gc_src_id   = $gc_parent;
					$gc_src_type = 'session';
				}
			}

			update_post_meta( $pay_id, 'mankai_project_id', $invoice_id );
			if ( 'session' === $gc_src_type && $gc_src_id === $invoice_id ) {
				update_post_meta( $pay_id, 'mankai_session_id', $gc_src_id );
			} elseif ( $gc_src_id !== $invoice_id ) {
				update_post_meta( $pay_id, '_mankai_gc_source_entity_id', $gc_src_id );
				update_post_meta( $pay_id, '_mankai_gc_source_entity_type', $gc_src_type );
			}
			update_post_meta( $pay_id, 'mankai_client_user_id', $user_id );
			update_post_meta( $pay_id, 'mankai_amount', round( $deducted, 2 ) );
			update_post_meta( $pay_id, 'mankai_payment_amount', round( $deducted, 2 ) );
			update_post_meta( $pay_id, 'mankai_currency', $currency );
			update_post_meta( $pay_id, 'mankai_paid_at', current_time( 'mysql' ) );
			update_post_meta( $pay_id, 'mankai_payment_status', 'completed' );
			update_post_meta( $pay_id, 'mankai_payment_method', 'gift_card' );
			update_post_meta( $pay_id, 'mankai_payment_type', $ptype );
			update_post_meta( $pay_id, 'mankai_gateway_provider', 'gift_card' );
			update_post_meta( $pay_id, 'mankai_gateway_transaction_id', mankai_gc_apply_txn_id( (string) $card['id'], (int) $pay_id ) );
			// Audit B2-09: masked, never the full code. The structured link below is
			// what makes the redemption traceable (B2-05/B2-06).
			update_post_meta( $pay_id, 'mankai_payment_note', 'Gift card ' . mankai_gc_mask_code( (string) $card['code'] ) );
			update_post_meta( $pay_id, '_mankai_gc_id', (string) ( $card['id'] ?? '' ) );
			update_post_meta( $pay_id, 'mankai_applies_to_project_balance', 1 );

			mankai_gc_announce_payment( (int) $pay_id, (int) $invoice_id, (int) $user_id );

			// Audit B2-10: after the ledger payment exists, never before.
			mankai_gc_log_redemption_activity( mankai_gc_get( $card['id'] ) ?: $card, (float) $deducted, $gc_src_id, $gc_src_type, $user_id, (int) $pay_id );
		} else {
			mankai_gc_credit_balance( $card['id'], (float) $deducted );
			wp_send_json_error( array( 'message' => __( 'Could not record the gift card payment. Your gift card was not charged.', 'mankai-crm' ) ) );
		}

		$updated_card = mankai_gc_get( $card['id'] );
		$new_balance  = (float) ( $updated_card['balance'] ?? 0 );
		if ( $new_balance > 0 ) {
			mankai_gc_send_balance_email( $card['id'] );
		}

		wp_send_json_success(
			array(
				'message'      => mankai_gc_applied_message( $deducted ),
				'amount'       => $deducted,
				'card_balance' => $new_balance,
			)
		);
	}

	wp_send_json_error( array( 'message' => __( 'Could not process gift card.', 'mankai-crm' ) ) );
}

// ─── AJAX: Purchase gift card (frontend public page) ─────────

add_action( 'wp_ajax_mankai_gc_pp_create_order', 'mankai_gc_ajax_pp_create_order' );
add_action( 'wp_ajax_nopriv_mankai_gc_pp_create_order', 'mankai_gc_ajax_pp_create_order' );

/**
 * Server-created PayPal order for gift-card purchase (PAY-001 binding).
 * Integration Request IR-1: the purchase page's inline JS should call this
 * instead of actions.order.create so the order is bound server-side.
 */
function mankai_gc_ajax_pp_create_order() {
	check_ajax_referer( 'mankai_gc_purchase', 'nonce' );

	$rl = mankai_pi_rate_limit( 'gc_pp_order', array( mankai_pi_client_ip() ), 10, 600 );
	if ( is_wp_error( $rl ) ) {
		wp_send_json_error( array( 'message' => $rl->get_error_message() ), 429 );
	}

	$amount = floatval( wp_unslash( $_POST['amount'] ?? 0 ) );
	if ( $amount < 10 || $amount > 5000 ) {
		wp_send_json_error( array( 'message' => mankai_gc_amount_range_message() ) );
	}

	$for     = sanitize_email( wp_unslash( $_POST['recipient_email'] ?? '' ) );
	$from    = sanitize_text_field( wp_unslash( $_POST['buyer_name'] ?? '' ) );
	$message = sanitize_textarea_field( wp_unslash( $_POST['gift_message'] ?? '' ) );
	if ( ! $for ) {
		wp_send_json_error( array( 'message' => __( 'Recipient email is required.', 'mankai-crm' ) ) );
	}

	$currency = mankai_portal_get_default_currency();
	$currency = mankai_portal_gateway_paypal_currency_code( $currency );

	$result = mankai_pi_paypal_create_bound_order(
		round( $amount, 2 ),
		$currency,
		__( 'Gift Card Purchase', 'mankai-crm' ),
		array(
			'purpose'   => 'gift_card',
			'recipient' => $for,
			'buyer'     => $from,
			'message'   => $message,
			'buyer_id'  => is_user_logged_in() ? get_current_user_id() : 0,
		)
	);

	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}
	wp_send_json_success( array( 'order_id' => $result['order_id'] ) );
}

add_action( 'wp_ajax_mankai_gc_purchase', 'mankai_gc_ajax_purchase' );
add_action( 'wp_ajax_nopriv_mankai_gc_purchase', 'mankai_gc_ajax_purchase' );

/**
 * Captures a PayPal gift card payment, issues the card, and emails it.
 *
 * @return void Sends a JSON response and stops.
 */
function mankai_gc_ajax_purchase() {
	check_ajax_referer( 'mankai_gc_purchase', 'nonce' );

	// SEC-003: bounded per-IP and per-recipient budgets.
	$rl = mankai_pi_rate_limit( 'gc_purchase', array( mankai_pi_client_ip() ), 8, 3600 );
	if ( is_wp_error( $rl ) ) {
		wp_send_json_error( array( 'message' => $rl->get_error_message() ), 429 );
	}

	$amount  = floatval( wp_unslash( $_POST['amount'] ?? 0 ) );
	$for     = sanitize_email( wp_unslash( $_POST['recipient_email'] ?? '' ) );
	$from    = sanitize_text_field( wp_unslash( $_POST['buyer_name'] ?? '' ) );
	$message = sanitize_textarea_field( wp_unslash( $_POST['gift_message'] ?? '' ) );
	$txn_id  = sanitize_text_field( wp_unslash( $_POST['txn_id'] ?? '' ) );

	if ( $amount < 10 || $amount > 5000 ) {
		wp_send_json_error( array( 'message' => mankai_gc_amount_range_message() ) );
	}
	if ( ! $for ) {
		wp_send_json_error( array( 'message' => __( 'Recipient email is required.', 'mankai-crm' ) ) );
	}
	if ( ! $txn_id ) {
		wp_send_json_error( array( 'message' => __( 'Payment is required.', 'mankai-crm' ) ) );
	}

	// PAY-001 / invariant I1: exact ISO currency + amount. A USD gift card can
	// never be minted from a low-value foreign-currency capture again.
	$expected_currency = mankai_portal_get_default_currency();
	$expected_currency = mankai_portal_gateway_paypal_currency_code( $expected_currency );

	// Binding is enforced whenever the order was created through
	// mankai_gc_pp_create_order; legacy client-created orders (purchase page
	// pending IR-1) are still verified for currency/amount/state, and a
	// mismatched capture is refunded automatically.
	$require_binding = null !== mankai_pi_paypal_order_ctx_get( $txn_id );
	$capture         = mankai_pi_paypal_capture_order_verified(
		$txn_id,
		array(
			'currency' => $expected_currency,
			'amount'   => round( $amount, 2 ),
			'purpose'  => 'gift_card',
		),
		$require_binding
	);

	if ( is_wp_error( $capture ) ) {
		wp_send_json_error( array( 'message' => $capture->get_error_message() ) );
	}
	$txn_id = $capture['txn_id'];

	// Idempotency: PayPal returns the same completed capture for a replayed order id. Without this guard a
	// double-click or replayed AJAX call would mint a second full-value card for a single charge.
	$existing_card = mankai_gc_find_purchase_by_txn_id( $txn_id );
	if ( $existing_card ) {
		wp_send_json_success(
			array(
				'message'   => __( 'Gift card already issued for this payment.', 'mankai-crm' ),
				'code'      => $existing_card['code'] ?? '',
				'duplicate' => true,
			)
		);
	}

	// Atomic guard against two concurrent requests both passing the check above before either creates a card.
	$purchase_lock = 'mankai_gc_purchase_' . md5( $txn_id );
	if ( ! add_option( $purchase_lock, microtime( true ), '', false ) ) {
		$existing_card = mankai_gc_find_purchase_by_txn_id( $txn_id );
		wp_send_json_success(
			array(
				'message'   => __( 'Gift card already issued for this payment.', 'mankai-crm' ),
				'code'      => $existing_card['code'] ?? '',
				'duplicate' => true,
			)
		);
	}

	$buyer_id = is_user_logged_in() ? get_current_user_id() : 0;
	$card_id  = mankai_gc_create(
		array(
			'value'         => $amount,
			'currency'      => mankai_portal_get_default_currency(),
			'purchased_by'  => $buyer_id,
			'purchased_for' => $for,
			'txn_id'        => $txn_id,
		)
	);

	$card = mankai_gc_get( $card_id );
	if ( $message ) {
		mankai_gc_update( $card_id, array( 'gift_message' => $message ) );
	}

	mankai_gc_send_gift_email( $card_id, $from );

	wp_send_json_success(
		array(
			'message' => __( 'Gift card purchased and sent!', 'mankai-crm' ),
			'code'    => $card ? $card['code'] : '',
		)
	);
}

/**
 * Mint a gift card from a paid PayPal order (browser AJAX or webhook).
 *
 * @param string $order_id PayPal order id.
 * @return true|WP_Error
 */
function mankai_gc_paypal_fulfill_paid_order( $order_id ) {
	$order_id = sanitize_text_field( (string) $order_id );
	if ( '' === $order_id ) {
		return new WP_Error( 'skipped', 'Missing PayPal gift-card order' );
	}
	$ctx = mankai_pi_paypal_order_ctx_get( $order_id );
	if ( ! is_array( $ctx ) ) {
		return new WP_Error( 'retry', 'Gift-card PayPal context missing' );
	}
	$for     = sanitize_email( (string) ( $ctx['recipient'] ?? '' ) );
	$from    = sanitize_text_field( (string) ( $ctx['buyer'] ?? '' ) );
	$message = sanitize_textarea_field( (string) ( $ctx['message'] ?? '' ) );
	$amount  = round( (float) ( $ctx['amount'] ?? 0 ), 2 );
	if ( ! $for || $amount < 10 ) {
		return new WP_Error( 'skipped', 'Gift-card PayPal payload incomplete' );
	}

	$expected_currency = isset( $ctx['currency'] ) ? (string) $ctx['currency'] : mankai_portal_get_default_currency();
	$expected_currency = mankai_portal_gateway_paypal_currency_code( $expected_currency );

	$capture = mankai_pi_paypal_capture_order_verified(
		$order_id,
		array(
			'currency' => $expected_currency,
			'amount'   => $amount,
			'purpose'  => 'gift_card',
		),
		true
	);
	if ( is_wp_error( $capture ) ) {
		return new WP_Error( 'retry', $capture->get_error_message() );
	}
	$txn_id = (string) ( $capture['txn_id'] ?? '' );
	if ( '' === $txn_id ) {
		return new WP_Error( 'retry', 'Missing gift-card capture id' );
	}

	$existing_card = mankai_gc_find_purchase_by_txn_id( $txn_id );
	if ( $existing_card ) {
		return true;
	}

	$purchase_lock = 'mankai_gc_purchase_' . md5( $txn_id );
	if ( ! add_option( $purchase_lock, microtime( true ), '', false ) ) {
		return mankai_gc_find_purchase_by_txn_id( $txn_id ) ? true : new WP_Error( 'retry', 'Gift-card purchase lock held' );
	}

	$buyer_id = absint( $ctx['buyer_id'] ?? 0 );
	$card_id  = mankai_gc_create(
		array(
			'value'         => $amount,
			'currency'      => mankai_portal_get_default_currency(),
			'purchased_by'  => $buyer_id,
			'purchased_for' => $for,
			'txn_id'        => $txn_id,
		)
	);
	if ( ! $card_id ) {
		delete_option( $purchase_lock );
		return new WP_Error( 'retry', 'Gift card create failed' );
	}
	if ( $message ) {
		mankai_gc_update( $card_id, array( 'gift_message' => $message ) );
	}
	mankai_gc_send_gift_email( $card_id, $from );
	return true;
}

// ─── Stripe: gift-card checkout (hosted Stripe Checkout redirect) ─────────────
//
// Mirrors the public booking Stripe flow (mankai_portal_stripe_booking_checkout +
// return handler): guest-capable, server-computed amount, a per-purchase token
// stored in a transient, hosted redirect to Stripe, then verify + mint on return.
// Uses the shared Stripe helpers from src/integrations/stripe.php.

add_action( 'wp_ajax_mankai_gc_stripe_checkout', 'mankai_gc_ajax_stripe_checkout' );
add_action( 'wp_ajax_nopriv_mankai_gc_stripe_checkout', 'mankai_gc_ajax_stripe_checkout' );

/**
 * Create a Stripe Checkout Session for a gift-card purchase and return its URL.
 */
function mankai_gc_ajax_stripe_checkout() {
	check_ajax_referer( 'mankai_gc_purchase', 'nonce' );

	$rl = mankai_pi_rate_limit( 'gc_stripe_checkout', array( mankai_pi_client_ip() ), 10, 600 );
	if ( is_wp_error( $rl ) ) {
		wp_send_json_error( array( 'message' => $rl->get_error_message() ), 429 );
	}

	if ( ! mankai_portal_stripe_is_configured() ) {
		wp_send_json_error( array( 'message' => __( 'Card payments are not configured.', 'mankai-crm' ) ) );
	}

	$amount  = round( floatval( wp_unslash( $_POST['amount'] ?? 0 ) ), 2 );
	$for     = sanitize_email( wp_unslash( $_POST['recipient_email'] ?? '' ) );
	$from    = sanitize_text_field( wp_unslash( $_POST['buyer_name'] ?? '' ) );
	$message = sanitize_textarea_field( wp_unslash( $_POST['gift_message'] ?? '' ) );

	if ( $amount < 10 || $amount > 5000 ) {
		wp_send_json_error( array( 'message' => mankai_gc_amount_range_message() ) );
	}
	if ( ! $for ) {
		wp_send_json_error( array( 'message' => __( 'Please enter a valid recipient email.', 'mankai-crm' ) ) );
	}

	// Return to the page the buyer came from (validated), stripped of our own flags.
	$return_url = isset( $_POST['return_url'] ) ? esc_url_raw( wp_unslash( $_POST['return_url'] ) ) : '';
	if ( ! $return_url || ! wp_validate_redirect( $return_url, '' ) ) {
		$return_url = home_url( '/' );
	}
	$return_url = remove_query_arg(
		array( 'cp_gc_stripe_success', 'cp_gc_stripe_cancelled', 'cp_gc_token', 'cp_stripe_session' ),
		$return_url
	);

	$currency = mankai_portal_get_default_currency();
	$currency = mankai_portal_gateway_stripe_currency_lower( $currency );
	$amount_cents = mankai_portal_stripe_amount_to_minor_units( $amount, $currency );

	$token = wp_generate_password( 32, false );
	$ttl   = mankai_portal_stripe_checkout_ttl();

	$gc_pending = array(
		'status'    => 'pending_payment',
		'amount'    => $amount,
		'currency'  => $currency,
		'recipient' => $for,
		'buyer'     => $from,
		'message'   => $message,
		'buyer_id'  => is_user_logged_in() ? get_current_user_id() : 0,
	);
	mankai_pi_stripe_pending_put( 'gift_card', $token, $gc_pending );
	set_transient(
		'mankai_gc_stripe_' . $token,
		$gc_pending,
		$ttl
	);

	$success_url = add_query_arg(
		array(
			'cp_gc_stripe_success' => '1',
			'cp_gc_token'          => $token,
			'cp_stripe_session'    => '{CHECKOUT_SESSION_ID}',
		),
		$return_url
	);
	$success_url = str_replace( '%7BCHECKOUT_SESSION_ID%7D', '{CHECKOUT_SESSION_ID}', $success_url );
	$cancel_url  = add_query_arg( array( 'cp_gc_stripe_cancelled' => '1' ), $return_url );

	$session_data = array(
		'mode'                                          => 'payment',
		'success_url'                                   => $success_url,
		'cancel_url'                                    => $cancel_url,
		'line_items[0][price_data][currency]'           => $currency ?: 'usd',
		'line_items[0][price_data][product_data][name]' => __( 'Gift Card Purchase', 'mankai-crm' ),
		// Stripe expects a url-encoded string body; send numeric fields as strings.
		'line_items[0][price_data][unit_amount]'        => (string) $amount_cents,
		'line_items[0][quantity]'                       => '1',
		'metadata[gift_token]'                          => $token,
		'metadata[purpose]'                             => 'gift_card',
		'metadata[amount]'                              => number_format( $amount, 2, '.', '' ),
		'metadata[currency]'                            => $currency,
		'metadata[recipient]'                           => $for,
		'metadata[buyer_id]'                            => (string) ( is_user_logged_in() ? get_current_user_id() : 0 ),
		'metadata[buyer]'                               => substr( $from, 0, 120 ),
		'metadata[gift_message]'                        => substr( $message, 0, 450 ),
	);

	if ( is_user_logged_in() ) {
		$u = wp_get_current_user();
		if ( $u && $u->user_email ) {
			$session_data['customer_email'] = $u->user_email;
		}
	}

	$result = mankai_portal_stripe_api_request( 'checkout/sessions', $session_data );
	if ( is_wp_error( $result ) || empty( $result['url'] ) ) {
		delete_transient( 'mankai_gc_stripe_' . $token );
		mankai_pi_stripe_pending_delete( 'gift_card', $token );
		wp_send_json_error(
			array(
				'message' => is_wp_error( $result ) ? $result->get_error_message() : __( 'Could not start card checkout.', 'mankai-crm' ),
			)
		);
	}

	if ( ! empty( $result['id'] ) ) {
		mankai_pi_stripe_pending_bind_session( 'gift_card', $token, (string) $result['id'] );
	}

	wp_send_json_success( array( 'checkout_url' => $result['url'] ) );
}

add_action( 'template_redirect', 'mankai_gc_stripe_return_handler', 6 );

/**
 * Verify a returning Stripe gift-card Checkout Session and mint the card once.
 *
 * Idempotent (dedup by txn + capture lock), currency/amount verified against the
 * server-stored expected values. Stashes the resulting code (or an error) in a
 * short-lived transient keyed by the purchase token so the page can render the
 * "Gift Card Sent!" done state on the redirect back.
 */
function mankai_gc_stripe_return_handler() {
	if ( empty( $_GET['cp_gc_stripe_success'] ) || empty( $_GET['cp_stripe_session'] ) || empty( $_GET['cp_gc_token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Stripe return for a gift-card purchase: the random purchase token and the paid Session (fetched from Stripe) are checked before a card is minted.
		return;
	}

	$token      = sanitize_text_field( wp_unslash( (string) $_GET['cp_gc_token'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Stripe return for a gift-card purchase: the random purchase token and the paid Session (fetched from Stripe) are checked before a card is minted.
	$session_id = mankai_portal_stripe_checkout_session_id( sanitize_text_field( wp_unslash( (string) $_GET['cp_stripe_session'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Stripe return for a gift-card purchase: the random purchase token and the paid Session (fetched from Stripe) are checked before a card is minted.
	mankai_gc_stripe_fulfill_paid_session( $token, $session_id );
}

/**
 * Mint a gift card from a paid Stripe Checkout Session (browser return or webhook).
 *
 * @param string                   $token      Purchase token.
 * @param string                   $session_id Checkout Session id.
 * @param array<string,mixed>|null $checkout   Optional session object already fetched.
 * @return true|WP_Error
 */
function mankai_gc_stripe_fulfill_paid_session( $token, $session_id, $checkout = null ) {
	$token      = sanitize_text_field( (string) $token );
	$session_id = sanitize_text_field( (string) $session_id );
	$result_key = 'mankai_gc_stripe_result_' . $token;
	$result_ttl = defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600;

	$existing_done = mankai_pi_stripe_done_id( 'gift_card', $token );
	if ( $existing_done ) {
		return true;
	}

	$existing_result = get_transient( $result_key );
	if ( is_array( $existing_result ) && ! empty( $existing_result['code'] ) ) {
		return true;
	}

	$pending = mankai_pi_stripe_pending_get( 'gift_card', $token );
	if ( ! is_array( $pending ) ) {
		$pending = get_transient( 'mankai_gc_stripe_' . $token );
	}

	if ( ! function_exists( 'mankai_portal_stripe_api_request' ) ) {
		return new WP_Error( 'cp_gc_stripe_api', 'Stripe API unavailable' );
	}

	if ( ! is_array( $checkout ) ) {
		$checkout = mankai_portal_stripe_api_request( 'checkout/sessions/' . $session_id, array(), 'GET' );
	}
	if ( is_wp_error( $checkout ) || 'paid' !== ( $checkout['payment_status'] ?? '' ) ) {
		set_transient( $result_key, array( 'error' => __( 'We could not confirm your payment. If you were charged, contact support.', 'mankai-crm' ) ), 10 * MINUTE_IN_SECONDS );
		return new WP_Error( 'cp_gc_stripe_unpaid', 'Checkout is not paid' );
	}

	$meta_token = isset( $checkout['metadata']['gift_token'] ) ? (string) $checkout['metadata']['gift_token'] : '';
	if ( $meta_token !== $token ) {
		set_transient( $result_key, array( 'error' => __( 'Payment could not be matched to this purchase.', 'mankai-crm' ) ), 10 * MINUTE_IN_SECONDS );
		return new WP_Error( 'cp_gc_stripe_mismatch', 'Token mismatch' );
	}

	if ( ! is_array( $pending ) ) {
		$meta      = isset( $checkout['metadata'] ) && is_array( $checkout['metadata'] ) ? $checkout['metadata'] : array();
		$recipient = sanitize_email( (string) ( $meta['recipient'] ?? '' ) );
		$amount_m  = isset( $meta['amount'] ) ? (float) $meta['amount'] : 0.0;
		if ( $recipient && $amount_m > 0 ) {
			$pending = array(
				'amount'    => $amount_m,
				'currency'  => strtolower( (string) ( $meta['currency'] ?? ( $checkout['currency'] ?? '' ) ) ),
				'recipient' => $recipient,
				'buyer'     => sanitize_text_field( (string) ( $meta['buyer'] ?? '' ) ),
				'message'   => sanitize_textarea_field( (string) ( $meta['gift_message'] ?? '' ) ),
				'buyer_id'  => absint( $meta['buyer_id'] ?? 0 ),
			);
		}
	}

	if ( ! is_array( $pending ) ) {
		set_transient( $result_key, array( 'error' => __( 'Your checkout session expired. Please try again.', 'mankai-crm' ) ), 10 * MINUTE_IN_SECONDS );
		return new WP_Error( 'cp_gc_stripe_expired', 'Gift-card payload expired' );
	}

	$expected_currency = strtoupper( (string) $pending['currency'] );
	$got_currency      = isset( $checkout['currency'] ) ? strtoupper( (string) $checkout['currency'] ) : '';
	$amount_total      = isset( $checkout['amount_total'] )
		? mankai_portal_stripe_minor_units_to_amount( (int) $checkout['amount_total'], $got_currency ?: 'usd' )
		: 0;
	// Tolerance scaled to the currency's minor unit: the raw 0.01 constant is one
	// cent, which against a zero-decimal currency is 1/100 of the smallest unit it
	// can express, so a one-unit rounding difference read as a mismatch.
	$amount_ok = mankai_portal_amounts_match( $amount_total, (float) $pending['amount'], $got_currency );
	if ( '' === $expected_currency || '' === $got_currency || $got_currency !== $expected_currency
		|| ! $amount_ok ) {
		set_transient( $result_key, array( 'error' => __( 'Payment verification failed. If you were charged, contact support.', 'mankai-crm' ) ), 10 * MINUTE_IN_SECONDS );
		return new WP_Error( 'cp_gc_stripe_mismatch', 'Amount or currency mismatch' );
	}

	$pi_id  = mankai_portal_stripe_normalize_payment_intent_id( $checkout['payment_intent'] ?? null );
	$txn_id = $pi_id ?: $session_id;

	mankai_pi_stripe_pending_put(
		'gift_card',
		$token,
		array(
			'status' => 'paid',
			'cs_id'  => $session_id,
			'txn_id' => $txn_id,
		)
	);

	$existing = mankai_gc_find_purchase_by_txn_id( $txn_id );
	if ( $existing ) {
		set_transient( $result_key, array( 'code' => $existing['code'] ?? '' ), $result_ttl );
		delete_transient( 'mankai_gc_stripe_' . $token );
		mankai_pi_stripe_done_set(
			'gift_card',
			$token,
			1,
			array(
				'code'   => (string) ( $existing['code'] ?? '' ),
				'txn_id' => $txn_id,
			)
		);
		return true;
	}

	$lock_id = mankai_portal_stripe_capture_lock_id( $pi_id, $session_id );
	$locked  = mankai_portal_stripe_acquire_capture_lock( $lock_id );
	if ( ! $locked ) {
		$existing = mankai_gc_find_purchase_by_txn_id( $txn_id );
		if ( $existing ) {
			set_transient( $result_key, array( 'code' => $existing['code'] ?? '' ), $result_ttl );
			mankai_pi_stripe_done_set(
				'gift_card',
				$token,
				1,
				array(
					'code'   => (string) ( $existing['code'] ?? '' ),
					'txn_id' => $txn_id,
				)
			);
			return true;
		}
		return new WP_Error( 'retry', 'Could not acquire gift-card capture lock' );
	}

	try {
		$existing = mankai_gc_find_purchase_by_txn_id( $txn_id );
		if ( $existing ) {
			set_transient( $result_key, array( 'code' => $existing['code'] ?? '' ), $result_ttl );
			delete_transient( 'mankai_gc_stripe_' . $token );
			mankai_pi_stripe_done_set(
				'gift_card',
				$token,
				1,
				array(
					'code'   => (string) ( $existing['code'] ?? '' ),
					'txn_id' => $txn_id,
				)
			);
			return true;
		}

		$card_id = mankai_gc_create(
			array(
				'value'         => (float) $pending['amount'],
				'currency'      => mankai_portal_get_default_currency(),
				'purchased_by'  => (int) $pending['buyer_id'],
				'purchased_for' => (string) $pending['recipient'],
				'txn_id'        => $txn_id,
			)
		);

		if ( ! $card_id ) {
			return new WP_Error( 'retry', 'Gift card create failed' );
		}

		$card = mankai_gc_get( $card_id );
		if ( ! empty( $pending['message'] ) ) {
			mankai_gc_update( $card_id, array( 'gift_message' => (string) $pending['message'] ) );
		}
		mankai_gc_send_gift_email( $card_id, (string) $pending['buyer'] );

		set_transient( $result_key, array( 'code' => $card ? $card['code'] : '' ), $result_ttl );
		delete_transient( 'mankai_gc_stripe_' . $token );
		mankai_pi_stripe_done_set(
			'gift_card',
			$token,
			1,
			array(
				'code'   => $card ? (string) $card['code'] : '',
				'txn_id' => $txn_id,
			)
		);
		return true;
	} finally {
		mankai_portal_stripe_release_capture_lock( $lock_id );
	}
}

// ─── AJAX: Admin CRUD ────────────────────────────────────────

add_action( 'wp_ajax_mankai_gc_admin_create', 'mankai_gc_ajax_admin_create' );
/**
 * Issues a gift card from the staff form and emails it when a recipient is set.
 *
 * @return void Sends a JSON response and stops.
 */
function mankai_gc_ajax_admin_create() {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}
	check_ajax_referer( 'mankai_gc_admin', 'nonce' );

	$amount = floatval( wp_unslash( $_POST['amount'] ?? 0 ) );
	$email  = sanitize_email( wp_unslash( $_POST['recipient_email'] ?? '' ) );
	$res    = mankai_gc_staff_create( $amount, $email ); // The staff screens' one create (staff-writes.php).
	if ( ! $res['ok'] ) {
		wp_send_json_error( array( 'message' => $res['message'] ) );
	}
	wp_send_json_success(
		array(
			'message' => $res['message'],
			'id'      => $res['id'],
		)
	);
}

add_action( 'wp_ajax_mankai_gc_admin_deactivate', 'mankai_gc_ajax_admin_deactivate' );
/**
 * Deactivates a gift card from the staff form.
 *
 * @return void Sends a JSON response and stops.
 */
function mankai_gc_ajax_admin_deactivate() {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}
	check_ajax_referer( 'mankai_gc_admin', 'nonce' );

	$res = mankai_gc_staff_deactivate( sanitize_text_field( wp_unslash( $_POST['card_id'] ?? '' ) ) );
	if ( ! $res['ok'] ) {
		wp_send_json_error( array( 'message' => $res['message'] ) );
	}
	wp_send_json_success( array( 'message' => $res['message'] ) );
}
