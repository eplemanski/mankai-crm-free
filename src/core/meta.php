<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Meta registration and sanitizers.

/**
 * Return the allowlist of meta keys a client (record owner) may write via REST/meta caps.
 *
 * SEC-001: previously clients could write every project/session/payment meta key except a
 * hand-maintained denylist (finance-charge %, plan months, etc.). That is fail-open: any
 * key added later is client-writable by default. This flips the policy to deny-by-default
 * — only keys explicitly present here (empty by default) are client-writable. Integrators
 * can extend it via the `mankai_portal_client_writable_meta_keys` filter, but must opt in.
 *
 * Note: the first-party client portal performs all of its writes through capability- and
 * nonce-guarded AJAX handlers that call update_post_meta() directly, which bypasses this
 * auth_callback entirely, so an empty allowlist does not regress any shipped portal flow.
 *
 * @param int    $object_id Post the meta belongs to.
 * @param string $meta_key  Meta key being evaluated.
 * @return string[]
 */
function mankai_portal_client_writable_meta_keys( $object_id, $meta_key ) {
	/**
	 * Filter the meta keys a record owner (client) may write over REST/meta caps.
	 *
	 * @param string[] $keys      Allowlisted meta keys (deny-by-default: empty).
	 * @param int      $object_id Post ID.
	 * @param string   $meta_key  Meta key under evaluation.
	 */
	$keys = apply_filters( 'mankai_portal_client_writable_meta_keys', array(), (int) $object_id, (string) $meta_key );
	return is_array( $keys ) ? array_map( 'strval', $keys ) : array();
}

/**
 * Checks whether a user may write a post meta key.
 *
 * @param bool   $allowed   Unused by this function.
 * @param string $meta_key  Meta key being written.
 * @param int    $object_id Post ID the meta belongs to.
 * @param int    $user_id   User attempting the write.
 * @param string $cap       Unused by this function.
 * @param array  $caps      Unused by this function.
 * @return bool True when the user may write the key.
 */
function mankai_portal_meta_auth_check( $allowed, $meta_key, $object_id, $user_id, $cap, $caps ) {
	// Staff/admin retain full meta write capability.
	if ( user_can( $user_id, 'manage_options' ) ) {
		return true;
	}

	$post = get_post( $object_id );
	if ( ! $post ) {
		return false;
	}

	// Record owner (client) may write ONLY explicitly allowlisted keys. Deny-by-default.
	$owner_id = (int) get_post_meta( $object_id, 'mankai_client_user_id', true );
	if ( $owner_id && $owner_id === (int) $user_id ) {
		$writable = mankai_portal_client_writable_meta_keys( $object_id, $meta_key );
		return in_array( (string) $meta_key, $writable, true );
	}

	return false;
}

add_action( 'init', 'mankai_portal_register_meta_keys', 20 );
/**
 * Registers payment, session, gallery, and invoice post meta keys.
 *
 * None of them is shown in the REST API: they hold client money, contact and session details,
 * and nothing in the plugin reads them over REST (staff screens use admin-ajax).
 *
 * @return void
 */
function mankai_portal_register_meta_keys() {
	$groups = array(
		MANKAI_PORTAL_PAYMENT_CPT => MANKAI_PAYMENT_META_KEYS,
		MANKAI_PORTAL_SESSION_CPT => MANKAI_SESSION_META_KEYS,
		MANKAI_PORTAL_GALLERY_CPT => MANKAI_GALLERY_META_KEYS,
	);
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && post_type_exists( MANKAI_PORTAL_INVOICE_CPT ) ) {
		$groups[ MANKAI_PORTAL_INVOICE_CPT ] = MANKAI_INVOICE_META_KEYS;
	}

	foreach ( $groups as $post_type => $keys ) {
		foreach ( $keys as $key => $type ) {
			register_post_meta(
				$post_type,
				$key,
				array(
					'type'              => $type,
					'single'            => true,
					'sanitize_callback' => 'mankai_portal_sanitize_meta',
					'show_in_rest'      => false,
					'auth_callback'     => 'mankai_portal_meta_auth_check',
				)
			);
		}
	}
}

/**
 * Sanitizes a registered post meta value according to its key.
 *
 * @param mixed  $value       Raw meta value.
 * @param string $meta_key    Meta key being saved.
 * @param string $object_type Unused by this function.
 * @return mixed Sanitized value, with arrays left unchanged.
 */
function mankai_portal_sanitize_meta( $value, $meta_key, $object_type ) {
	$meta_key = mankai_portal_meta_field( $meta_key ); // The rules below name the fields; the keys are stored with the prefix (core/stored-names.php).
	// Repeater-like fields are stored as arrays/serialized arrays. Never coerce arrays into strings.
	// Escape on output instead.
	if ( is_array( $value ) ) {
		return $value;
	}

	if ( 'currency' === $meta_key && function_exists( 'mankai_portal_sanitize_currency_meta' ) ) {
		return mankai_portal_sanitize_currency_meta( $value );
	}

	// Integer keys
	if ( in_array( $meta_key, array( 'client_user_id', 'project_id', 'plan_months', 'billing_due_day', 'applies_to_project_balance', 'mankai_invoice_source_project_id' ), true ) ) {
		return absint( $value );
	}

	if ( 'mankai_invoice_milestone_id' === $meta_key ) {
		return sanitize_key( trim( is_scalar( $value ) ? (string) $value : '' ) );
	}

	// Decimal keys (note deposit_percent may be integer-like but keep decimal-safe)
	if ( in_array( $meta_key, array( 'total_amount', 'amount', 'original_monthly_amount', 'finance_charge_percent', 'deposit_percent' ), true ) ) {
		return mankai_portal_sanitize_decimal( $value );
	}

	// HTML key
	if ( 'payment_note' === $meta_key ) {
		return wp_kses_post( (string) ( $value ?? '' ) );
	}

	return sanitize_text_field( (string) ( $value ?? '' ) );
}

/**
 * Strips a value to digits, dots, and minus signs.
 *
 * @param mixed $val Raw value. Non-scalars become an empty string.
 * @return string Characters left after the strip.
 */
function mankai_portal_sanitize_decimal( $val ) {
	$val = is_scalar( $val ) ? (string) $val : '';
	$val = preg_replace( '/[^0-9\.\-]/', '', $val );
	return $val;
}

//
// ====== STYLES (minimal, neutral) ======
//
