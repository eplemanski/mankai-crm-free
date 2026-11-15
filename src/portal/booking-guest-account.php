<?php
/**
 * Which existing account a booking by a visitor who is not signed in may attach to.
 *
 * A guest types an email address and nothing proves it is theirs. A studio account is never booked under. A client
 * account is not either: the booking is made under a placeholder account and moves to the client's account only when
 * the client confirms with the emailed sign-in code (booking-claim.php). mankai_bf_guest_may_attach_to_client() is the
 * one place to switch that off, which refuses the booking instead.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a booking by a visitor who is not signed in may wait for the client account that owns the typed email to
 * confirm it.
 *
 * Today it may. A site that wants the guest to sign in first returns false from the filter.
 *
 * @param WP_User $user Client account that owns the typed email.
 * @return bool
 */
function mankai_bf_guest_may_attach_to_client( $user ) {
	return (bool) apply_filters( 'mankai_bf_guest_may_attach_to_client', true, $user );
}

/**
 * The account that owns the email a visitor who is not signed in typed, and whether the booking may attach to it.
 *
 * @param string $email Typed email.
 * @return array{user:WP_User|false,allowed:bool} The account, or false when none owns the address; allowed is true
 *                                                 when there is none, or when it is a client the booking may attach to.
 */
function mankai_bf_guest_account_for_email( $email ) {
	$user = get_user_by( 'email', $email );
	if ( ! $user ) {
		return array(
			'user'    => false,
			'allowed' => true,
		);
	}
	return array(
		'user'    => $user,
		'allowed' => ! mankai_portal_user_is_studio_account( $user ) && mankai_bf_guest_may_attach_to_client( $user ),
	);
}

/**
 * Returns the account a guest's typed email belongs to, and ends the request with a JSON error when the booking may
 * not attach to it, so no payment is taken for a booking that could not be completed.
 *
 * @param string $email Typed email.
 * @return WP_User|false The account to attach to, or false when none owns the address.
 */
function mankai_bf_guest_require_attachable_email( $email ) {
	$found = mankai_bf_guest_account_for_email( $email );
	if ( ! $found['allowed'] ) {
		wp_send_json_error(
			array(
				'message' => __( 'This email address cannot be used to book without signing in. Please sign in, or use a different email address.', 'mankai-crm' ),
				'code'    => 'cp_bf_email_account',
			),
			409
		);
	}
	return $found['user'];
}
