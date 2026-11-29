<?php
/**
 * Coupon system - data layer, CRUD, validation, AJAX.
 *
 * Storage: wp_option  key = 'mankai_portal_coupons'
 * Each coupon is an associative array:
 *   id            (string)  uniqid
 *   code          (string)  uppercase alphanumeric
 *   discount_pct  (float)   1-100
 *   applies_to    (string)  retainer | session | both
 *   max_uses      (int)     0 = unlimited
 *   used_count    (int)
 *   assigned_user (int)     0 = anyone
 *   active        (bool)
 *   created_at    (string)  Y-m-d H:i:s
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/shared/option-cache.php';
require_once __DIR__ . '/delete-undo.php';
require_once __DIR__ . '/staff-writes.php';

if ( ! defined( 'MANKAI_PORTAL_COUPONS_OPT' ) ) {
	define( 'MANKAI_PORTAL_COUPONS_OPT', 'mankai_portal_coupons' );
}

// One lock for the whole coupon list (see mankai_coupon_acquire_lock()), and how long a held lock may live.
if ( ! defined( 'MANKAI_COUPON_LOCK_NAME' ) ) {
	define( 'MANKAI_COUPON_LOCK_NAME', 'coupon_list' );
}
if ( ! defined( 'MANKAI_COUPON_LOCK_TTL' ) ) {
	define( 'MANKAI_COUPON_LOCK_TTL', 10 );
}

if ( ! defined( 'MANKAI_PI_LOADED' ) && is_readable( dirname( __DIR__ ) . '/payment-integrity/loader.php' ) ) {
	require_once dirname( __DIR__ ) . '/payment-integrity/loader.php';
}

// ─── Read / Write ────────────────────────────────────────────

/**
 * Whether the "Applies To" coupon field is shown in admin.
 * Historical photographer chrome: Sessions module (retainer vs session vs both).
 * Projects-only stores applies_to = both (any eligible amount).
 *
 * @return bool
 */
function mankai_coupon_show_applies_to_field() {
	return ! function_exists( 'mankai_portal_module_enabled' ) || mankai_portal_module_enabled( 'sessions' );
}

/**
 * Returns every coupon row in the option, including one waiting to be deleted for good (see delete-undo.php).
 * Every writer reads and saves this list, so a row that is hidden for a few seconds is never lost by another save.
 *
 * @return array Stored coupon rows, or an empty array when the option is not a list.
 */
function mankai_coupon_get_all_stored() {
	$raw = get_option( MANKAI_PORTAL_COUPONS_OPT, array() );
	return is_array( $raw ) ? $raw : array();
}

/**
 * Returns every coupon the studio has: the lists, the code check and checkout read this. A coupon just deleted
 * (its Undo toast still counting down) is not in it, so it cannot be redeemed or listed.
 *
 * @return array Coupon rows, or an empty array when the option is not a list.
 */
function mankai_coupon_get_all() {
	return array_values(
		array_filter(
			mankai_coupon_get_all_stored(),
			static function ( $coupon ) {
				return empty( $coupon['deleted_at'] );
			}
		)
	);
}

/**
 * Saves the full coupon list.
 *
 * @param array $coupons Coupon rows to store.
 * @return void
 */
function mankai_coupon_save_all( array $coupons ) {
	update_option( MANKAI_PORTAL_COUPONS_OPT, $coupons, false );
}

/**
 * Returns one coupon by its id.
 *
 * @param string $id Coupon id.
 * @return array|null Coupon row, or null when the id is missing.
 */
function mankai_coupon_get( string $id ) {
	$all = mankai_coupon_get_all();
	foreach ( $all as $c ) {
		if ( ( $c['id'] ?? '' ) === $id ) {
			return $c;
		}
	}
	return null;
}

/**
 * Returns one coupon matching a code.
 *
 * @param string $code Coupon code.
 * @return array|null Coupon row, or null when the code is empty or unknown.
 */
function mankai_coupon_find_by_code( string $code ) {
	$code = strtoupper( trim( $code ) );
	if ( '' === $code ) {
		return null;
	}
	$all = mankai_coupon_get_all();
	foreach ( $all as $c ) {
		if ( strtoupper( $c['code'] ?? '' ) === $code ) {
			return $c;
		}
	}
	return null;
}

// ─── CRUD ────────────────────────────────────────────────────

/**
 * Creates a coupon and returns its id.
 *
 * @param array $data Coupon fields.
 * @return string New coupon id, or '' when the coupon list is busy.
 */
function mankai_coupon_create( array $data ) {
	if ( ! mankai_coupon_acquire_lock() ) {
		return '';
	}
	$all                 = mankai_coupon_get_all_stored();
	$id                  = uniqid( 'cpn_', true );
	$entry               = mankai_coupon_sanitize( $data );
	$entry['id']         = $id;
	$entry['used_count'] = 0;
	$entry['created_at'] = current_time( 'mysql' );
	$all[]               = $entry;
	mankai_coupon_save_all( $all );
	mankai_coupon_release_lock();
	return $id;
}

/**
 * Updates an existing coupon.
 *
 * @param string $id   Coupon id.
 * @param array  $data Coupon fields to store.
 * @return bool Whether a matching coupon was updated (false too when the list is busy).
 */
function mankai_coupon_update( string $id, array $data ) {
	if ( ! mankai_coupon_acquire_lock() ) {
		return false;
	}
	$all     = mankai_coupon_get_all_stored();
	$updated = false;
	foreach ( $all as &$c ) {
		if ( ( $c['id'] ?? '' ) === $id ) {
			$sanitized          = mankai_coupon_sanitize( $data );
			$c['code']          = $sanitized['code'];
			$c['discount_pct']  = $sanitized['discount_pct'];
			$c['applies_to']    = $sanitized['applies_to'];
			$c['max_uses']      = $sanitized['max_uses'];
			$c['assigned_user'] = $sanitized['assigned_user'];
			$c['active']        = $sanitized['active'];
			$updated            = true;
			break;
		}
	}
	unset( $c );
	if ( $updated ) {
		mankai_coupon_save_all( $all );
	}
	mankai_coupon_release_lock();
	return $updated;
}

/**
 * Deletes a coupon from the stored list.
 *
 * @param string $id Coupon id.
 * @return bool False when the coupon list is busy.
 */
function mankai_coupon_delete( string $id ) {
	if ( ! mankai_coupon_acquire_lock() ) {
		return false;
	}
	$all = mankai_coupon_get_all_stored();
	$new = array();
	foreach ( $all as $c ) {
		if ( ( $c['id'] ?? '' ) !== $id ) {
			$new[] = $c;
		}
	}
	mankai_coupon_save_all( $new );
	mankai_coupon_release_lock();
	return true;
}

/**
 * Acquire the coupon-list critical-section lock (shared/locks.php: atomic
 * INSERT IGNORE, or wp_cache_add under a persistent object cache; a lock left
 * by a request that died expires after MANKAI_COUPON_LOCK_TTL seconds).
 *
 * Every coupon lives in one option (MANKAI_PORTAL_COUPONS_OPT), and every write
 * reads the whole list and saves it back. A lock per coupon let two requests
 * for different coupons (or a staff edit and a checkout) save over each other,
 * losing a used_count bump, so there is one lock for the whole list.
 *
 * @return bool True when this request holds the lock.
 */
function mankai_coupon_acquire_lock() {
	$retries = 5;
	while ( $retries-- > 0 ) {
		if ( mankai_portal_lock_acquire( MANKAI_COUPON_LOCK_NAME, MANKAI_COUPON_LOCK_TTL ) ) {
			mankai_coupon_forget_cached_list();
			return true;
		}
		usleep( 50000 );
	}
	return false;
}

/**
 * Drops this request's cached copy of the coupon list, so the next read inside
 * the lock comes from the database. Without a persistent object cache,
 * get_option() would otherwise return the list as it was before the lock was
 * taken, and saving it would undo another request's used_count bump.
 *
 * @return void
 */
function mankai_coupon_forget_cached_list() {
	mankai_portal_option_cache_forget( MANKAI_PORTAL_COUPONS_OPT );
}

/**
 * Releases the coupon-list critical-section lock.
 *
 * @return void
 */
function mankai_coupon_release_lock() {
	mankai_portal_lock_release( MANKAI_COUPON_LOCK_NAME );
}

/**
 * Reserve one coupon use: re-read and enforce max_uses INSIDE the critical
 * section, then increment in the same section (PAY-005, invariant I5).
 *
 * Call before charging; compensate failed checkouts with
 * mankai_coupon_release_usage().
 *
 * @param string $id Coupon id.
 * @return true|WP_Error `cp_coupon_exhausted` when the redemption cap is
 *                       reached, `cp_coupon_lock_timeout` when busy.
 */
function mankai_coupon_increment_usage( string $id ) {
	if ( ! mankai_coupon_acquire_lock() ) {
		return new WP_Error(
			'cp_coupon_lock_timeout',
			__( 'Could not update coupon usage (busy). Please try again.', 'mankai-crm' )
		);
	}

	$all    = mankai_coupon_get_all_stored();
	$result = true;
	$dirty  = false;
	foreach ( $all as &$c ) {
		if ( ( $c['id'] ?? '' ) !== $id ) {
			continue;
		}
		$max  = (int) ( $c['max_uses'] ?? 0 );
		$used = (int) ( $c['used_count'] ?? 0 );
		if ( $max > 0 && $used >= $max ) {
			$result = new WP_Error(
				'cp_coupon_exhausted',
				__( 'This coupon has reached its maximum uses.', 'mankai-crm' )
			);
			break;
		}
		$c['used_count'] = $used + 1;
		$dirty           = true;
		break;
	}
	unset( $c );
	if ( $dirty ) {
		mankai_coupon_save_all( $all );
	}
	mankai_coupon_release_lock();

	return $result;
}

/**
 * Compensating transaction: return one reserved use after a failed checkout.
 * Never drops below zero.
 *
 * @param string $id Coupon id.
 * @return bool True when a use was returned.
 */
function mankai_coupon_release_usage( string $id ) {
	if ( ! mankai_coupon_acquire_lock() ) {
		return false;
	}
	$all      = mankai_coupon_get_all_stored();
	$released = false;
	foreach ( $all as &$c ) {
		if ( ( $c['id'] ?? '' ) !== $id ) {
			continue;
		}
		$used = (int) ( $c['used_count'] ?? 0 );
		if ( $used > 0 ) {
			$c['used_count'] = $used - 1;
			$released        = true;
		}
		break;
	}
	unset( $c );
	if ( $released ) {
		mankai_coupon_save_all( $all );
	}
	mankai_coupon_release_lock();

	return $released;
}

/**
 * Record one coupon redemption as a durable, queryable event.
 *
 * Audit B2-04 / B2-10. Before this, the entire trace of a redemption was
 * `used_count++` on the coupon option: no coupon-to-entity link, no client, no
 * timestamp, and - critically - no realised discount in currency. "What did
 * coupons cost us this quarter?" and "was this session discounted?" were both
 * unanswerable from stored data. Unlike a gift card, a coupon produces no
 * payment post, so there was no activity row for it either.
 *
 * The activity log is used rather than a new table: it is already durable,
 * already indexed on `session_id`, and the session detail's Recent activity
 * already reads it - so no migration and no new storage. The realised discount
 * is passed in by the caller, which is the only place that knows the money.
 *
 * MUST be called at the commit point, after the charge succeeded and the
 * booking was written - never next to mankai_coupon_increment_usage(), which only
 * RESERVES a use before capture and is compensated by mankai_coupon_release_usage()
 * when checkout fails. Logging there would record failed checkouts as
 * redemptions.
 *
 * @param array<string,mixed> $coupon Coupon row (id, code, discount_pct, applies_to).
 * @param array<string,mixed> $args   {
 *     Redemption context from the caller.
 *
 *     @type int    $entity_id              Session or lead post ID.
 *     @type string $entity_type            Either 'session' or 'lead'.
 *     @type float  $discount               Realised discount in currency (0 when it is unknown).
 *     @type float  $discount_session_total Amount the coupon took off the session price (0 when none).
 *     @type string $currency               Currency code. Defaults to the default currency.
 *     @type int    $user_id                Client user ID (0 = system).
 * }
 * @return int|false Activity row id, or false.
 */
function mankai_coupon_log_redemption( $coupon, $args = array() ) {
	if ( ! function_exists( 'mankai_portal_log_activity' ) ) {
		return false;
	}

	$coupon = is_array( $coupon ) ? $coupon : array();
	$code   = sanitize_text_field( (string) ( $coupon['code'] ?? '' ) );
	if ( '' === $code ) {
		return false;
	}

	$args                   = is_array( $args ) ? $args : array();
	$entity_id              = isset( $args['entity_id'] ) ? absint( $args['entity_id'] ) : 0;
	$entity_type            = isset( $args['entity_type'] ) ? sanitize_key( (string) $args['entity_type'] ) : '';
	$discount               = isset( $args['discount'] ) ? round( (float) $args['discount'], 2 ) : 0.0;
	$discount_session_total = isset( $args['discount_session_total'] ) ? round( (float) $args['discount_session_total'], 2 ) : 0.0;
	$user_id                = isset( $args['user_id'] ) ? absint( $args['user_id'] ) : 0;
	$currency               = isset( $args['currency'] ) && '' !== (string) $args['currency']
		? strtoupper( sanitize_text_field( (string) $args['currency'] ) )
		: mankai_portal_get_default_currency();

	$session_id = ( 'session' === $entity_type ) ? $entity_id : 0;

	$pct = (float) ( $coupon['discount_pct'] ?? 0 );

	$title = sprintf(
		/* translators: 1: coupon code, 2: discount percent */
		__( 'Coupon applied: %1$s (%2$s%% off)', 'mankai-crm' ),
		$code,
		rtrim( rtrim( number_format( $pct, 2, '.', '' ), '0' ), '.' )
	);

	$description = '';
	if ( $discount > 0 ) {
		$description = sprintf(
			/* translators: %s: money amount the coupon took off */
			__( 'Discount applied: %s.', 'mankai-crm' ),
			mankai_portal_format_money_plain( $discount, $currency )
		);
	}

	return mankai_portal_log_activity(
		array(
			'session_id'    => $session_id,
			'type'          => 'coupon_redeemed',
			'title'         => $title,
			'description'   => $description,
			'actor_type'    => $user_id ? 'client' : 'system',
			'actor_user_id' => $user_id,
			'metadata'      => array(
				'coupon_id'              => (string) ( $coupon['id'] ?? '' ),
				'coupon_code'            => $code,
				'discount_pct'           => $pct,
				'applies_to'             => sanitize_key( (string) ( $coupon['applies_to'] ?? '' ) ),
				'discount'               => $discount,
				// The session-total leg, when the coupon also took money off the
				// session price. Kept separate from `discount` on purpose: for a
				// pay-in-full booking the two describe the same money.
				'discount_session_total' => $discount_session_total,
				'currency'               => $currency,
				'entity_id'              => $entity_id,
				'entity_type'            => $entity_type,
			),
		)
	);
}

/**
 * What a coupon took off a session's price when it was booked: the session-total
 * leg of its redemption record (mankai_coupon_log_redemption()), before tax.
 *
 * Only session and "both" coupons have one, and those dollars are already out
 * of the session's total_amount. This is for showing the price before the
 * coupon; it never changes what is owed.
 *
 * @param int $session_id Session post ID.
 * @return float 0 when the booking left no record, or the coupon took nothing off the price.
 */
function mankai_coupon_redeemed_price_discount( $session_id ) {
	static $found = array();

	$session_id = absint( $session_id );
	if ( $session_id < 1 || ! function_exists( 'mankai_portal_activity_log_table_name' ) ) {
		return 0.0;
	}
	if ( isset( $found[ $session_id ] ) ) {
		return $found[ $session_id ];
	}

	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one indexed row (session_id), kept for the request in $found.
	$raw  = $wpdb->get_var( $wpdb->prepare( 'SELECT metadata FROM %i WHERE session_id = %d AND activity_type = %s ORDER BY id DESC LIMIT 1', mankai_portal_activity_log_table_name(), $session_id, 'coupon_redeemed' ) );
	$meta = is_string( $raw ) ? json_decode( $raw, true ) : null;

	$found[ $session_id ] = is_array( $meta ) ? max( 0.0, round( (float) ( $meta['discount_session_total'] ?? 0 ), 2 ) ) : 0.0;
	return $found[ $session_id ];
}

/**
 * Validate a coupon by ID at booking submit (does not change used_count).
 *
 * Usage is incremented only after payment succeeds - see mankai_coupon_increment_usage()
 * in the booking completion path. Name retained for backward compatibility.
 *
 * @param string $id      Coupon id.
 * @param int    $user_id Client the coupon is checked for (0 = a guest).
 * @return array{valid:bool, coupon?:array, error?:string}
 */
function mankai_coupon_check_and_reserve( string $id, int $user_id = 0 ) {
	$coupon = mankai_coupon_get( $id );
	if ( ! $coupon || empty( $coupon['active'] ) ) {
		return array(
			'valid' => false,
			'error' => __( 'Coupon is no longer active.', 'mankai-crm' ),
		);
	}
	$max  = (int) ( $coupon['max_uses'] ?? 0 );
	$used = (int) ( $coupon['used_count'] ?? 0 );
	if ( $max > 0 && $used >= $max ) {
		return array(
			'valid' => false,
			'error' => __( 'This coupon has reached its maximum uses.', 'mankai-crm' ),
		);
	}
	$assigned = (int) ( $coupon['assigned_user'] ?? 0 );
	if ( $assigned > 0 && $user_id !== $assigned ) {
		return array(
			'valid' => false,
			'error' => __( 'This coupon is not valid for your account.', 'mankai-crm' ),
		);
	}

	return array(
		'valid'  => true,
		'coupon' => $coupon,
	);
}

// ─── Sanitize ────────────────────────────────────────────────

/**
 * Normalizes coupon fields for storage.
 *
 * @param array $data Raw coupon fields.
 * @return array Sanitized coupon fields.
 */
function mankai_coupon_sanitize( array $data ) {
	$code = strtoupper( preg_replace( '/[^A-Za-z0-9_\-]/', '', trim( $data['code'] ?? '' ) ) );
	$pct  = (float) ( $data['discount_pct'] ?? 0 );
	if ( $pct < 1 ) {
		$pct = 1;
	}
	if ( $pct > 100 ) {
		$pct = 100;
	}

	$applies = sanitize_key( $data['applies_to'] ?? 'retainer' );
	if ( ! in_array( $applies, array( 'retainer', 'session', 'both' ), true ) ) {
		$applies = 'retainer';
	}

	return array(
		'code'          => $code,
		'discount_pct'  => $pct,
		'applies_to'    => $applies,
		'max_uses'      => max( 0, (int) ( $data['max_uses'] ?? 0 ) ),
		'assigned_user' => absint( $data['assigned_user'] ?? 0 ),
		'active'        => ! empty( $data['active'] ),
	);
}

// ─── Validate (frontend) ────────────────────────────────────

/**
 * Returns array with 'valid' (bool) and 'coupon' or detailed 'error' (admin / server-side use).
 *
 * @param string $code    Coupon code.
 * @param int    $user_id Client the coupon is checked for (0 = a guest).
 * @return array{valid:bool, coupon?:array, error?:string} Validity result for the code.
 */
function mankai_coupon_validate( string $code, int $user_id = 0 ) {
	$coupon = mankai_coupon_find_by_code( $code );
	if ( ! $coupon ) {
		return array(
			'valid' => false,
			'error' => __( 'Coupon code not found.', 'mankai-crm' ),
		);
	}
	if ( empty( $coupon['active'] ) ) {
		return array(
			'valid' => false,
			'error' => __( 'This coupon is no longer active.', 'mankai-crm' ),
		);
	}
	$max  = (int) ( $coupon['max_uses'] ?? 0 );
	$used = (int) ( $coupon['used_count'] ?? 0 );
	if ( $max > 0 && $used >= $max ) {
		return array(
			'valid' => false,
			'error' => __( 'This coupon has reached its maximum uses.', 'mankai-crm' ),
		);
	}
	$assigned = (int) ( $coupon['assigned_user'] ?? 0 );
	if ( $assigned > 0 && $user_id !== $assigned ) {
		return array(
			'valid' => false,
			'error' => __( 'This coupon is not valid for your account.', 'mankai-crm' ),
		);
	}
	return array(
		'valid'  => true,
		'coupon' => $coupon,
	);
}

/**
 * Public/frontend validation: same validity as mankai_coupon_validate() but a single generic error string
 * on failure (avoids coupon enumeration). Use mankai_coupon_validate() when you need the specific reason.
 *
 * @param string $code    Coupon code.
 * @param int    $user_id Client the coupon is checked for (0 = a guest).
 * @return array{valid:bool, coupon?:array, error?:string}
 */
function mankai_coupon_validate_public( string $code, int $user_id = 0 ) {
	$result = mankai_coupon_validate( $code, $user_id );
	if ( ! empty( $result['valid'] ) ) {
		return $result;
	}
	$detail = isset( $result['error'] ) ? (string) $result['error'] : '';
	$log    = apply_filters(
		'mankai_coupon_should_log_public_validation_failure',
		( defined( 'WP_DEBUG' ) && WP_DEBUG ),
		$code,
		$user_id,
		$detail
	);
	if ( $log && '' !== $detail ) {
		mankai_log( 'Mankai CRM: mankai_coupon_validate failed: ' . $detail, 'debug' ); // A wrong code is routine input, not a failure.
	}
	return array(
		'valid' => false,
		'error' => __( 'This code can\'t be applied.', 'mankai-crm' ),
	);
}

/**
 * Calculates the discounted amount.
 *
 * @param array $coupon          Coupon row.
 * @param float $original_amount Amount before the discount.
 * @return float Discounted amount.
 */
function mankai_coupon_apply_discount( array $coupon, float $original_amount ) {
	$pct = (float) ( $coupon['discount_pct'] ?? 0 );
	if ( $pct <= 0 || $pct > 100 ) {
		return $original_amount;
	}
	return round( $original_amount * ( 1 - $pct / 100 ), 2 );
}

// ─── AJAX: Validate coupon (frontend, both logged-in and guest) ──

add_action( 'wp_ajax_mankai_coupon_validate', 'mankai_coupon_ajax_validate' );
add_action( 'wp_ajax_nopriv_mankai_coupon_validate', 'mankai_coupon_ajax_validate' );

/**
 * Validates a booking-form coupon code and sends JSON.
 *
 * @return void
 */
function mankai_coupon_ajax_validate() {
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

	// SEC-003: bounded per-IP budget against coupon-code brute force.
	$rl = mankai_pi_rate_limit( 'coupon_validate', array( mankai_pi_client_ip() ), 15, 60 );
	if ( is_wp_error( $rl ) ) {
		wp_send_json_error( array( 'message' => $rl->get_error_message() ), 429 );
	}

	$code    = sanitize_text_field( wp_unslash( $_POST['coupon_code'] ?? '' ) );
	$user_id = is_user_logged_in() ? get_current_user_id() : 0;

	$result = mankai_coupon_validate_public( $code, $user_id );

	if ( $result['valid'] ) {
		$c = $result['coupon'];
		// Success: return id and discount fields for booking UI (amounts are still recomputed server-side on submit).
		wp_send_json_success(
			array(
				'coupon_id'    => $c['id'],
				'code'         => $c['code'],
				'discount_pct' => (float) $c['discount_pct'],
				'applies_to'   => $c['applies_to'],
			)
		);
	} else {
		wp_send_json_error( array( 'message' => $result['error'] ) );
	}
}

// ─── AJAX: Admin CRUD ────────────────────────────────────────

add_action( 'wp_ajax_mankai_coupon_save', 'mankai_coupon_ajax_save' );
/**
 * Creates or updates a coupon from the admin request.
 *
 * @return void
 */
function mankai_coupon_ajax_save() {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}
	check_ajax_referer( 'mankai_coupon_admin', 'nonce' );

	$id = sanitize_text_field( wp_unslash( (string) ( $_POST['coupon_id'] ?? '' ) ) );

	$data = array(
		'code'          => sanitize_text_field( wp_unslash( (string) ( $_POST['code'] ?? '' ) ) ),
		'discount_pct'  => floatval( wp_unslash( (string) ( $_POST['discount_pct'] ?? '10' ) ) ),
		'applies_to'    => sanitize_key( wp_unslash( (string) ( $_POST['applies_to'] ?? 'retainer' ) ) ),
		'max_uses'      => absint( wp_unslash( (string) ( $_POST['max_uses'] ?? '0' ) ) ),
		'assigned_user' => absint( wp_unslash( (string) ( $_POST['assigned_user'] ?? '0' ) ) ),
		'active'        => boolval( wp_unslash( $_POST['active'] ?? '' ) ),
	);

	// The checks and the write are the staff screens' one save (staff-writes.php).
	$res = mankai_coupon_staff_save( $id, $data );
	if ( ! $res['ok'] ) {
		wp_send_json_error( array( 'message' => $res['message'] ) );
	}
	$reply = array( 'message' => $res['message'] );
	if ( $res['created'] ) {
		$reply['id'] = $res['id'];
	}
	wp_send_json_success( $reply );
}

add_action( 'wp_ajax_mankai_coupon_delete', 'mankai_coupon_ajax_delete' );
/**
 * Deletes a coupon from the admin request.
 *
 * @return void
 */
function mankai_coupon_ajax_delete() {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}
	check_ajax_referer( 'mankai_coupon_admin', 'nonce' );

	$id     = sanitize_text_field( wp_unslash( $_POST['coupon_id'] ?? '' ) );
	$result = mankai_coupon_staff_delete( $id );
	if ( ! $result['ok'] ) {
		wp_send_json_error( array( 'message' => $result['message'] ) );
	}
	wp_send_json_success(
		array(
			'message' => $result['message'],
			'undo'    => $result['undo'],
		)
	);
}
