<?php
/**
 * A booking by a visitor who is not signed in, made with the email of an existing client: held until the client confirms.
 *
 * Nothing proves that a typed address belongs to the person typing it. When a guest books with the address of a client
 * account, the booking still goes through: the studio sees it at once and the payment and the calendar hold are taken
 * as for any guest. It is made under a placeholder account, so nothing is added to the client's own account, portal or
 * profile. The client is emailed a six-digit code (the sign-in code, login-code.php). Entering it on the booking's
 * confirmation screen, or signing in with it, moves the booking to the client's account. If it is never entered, the
 * booking stays with the studio under the placeholder.
 *
 * Lifetime: the placeholder is kept until its booking is claimed by the client or moved by staff (the session's Actions
 * menu, "Move to another client"). It is never deleted on a timer: the booking is real, the studio has it and the
 * calendar hold and payments stand, so removing the account would orphan them. What does expire is the way in. The client
 * can add the booking with a code for seven days (mankai_bf_claim_window(), filterable); after that the claim is marked
 * expired, its code stops working, no new code is sent for it, and only staff can move the booking. An expired claim
 * answers a guest the way a made-up token does, so the page still does not say whether an address has an account.
 *
 * The state is one user meta on the placeholder account (mankai_bf_claim_for_holder()): who may claim it, the typed
 * address, the code's selector and the records it holds. Moving the booking is mankai_bf_claim_attach().
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/booking-claim-confirm.php';
require_once __DIR__ . '/booking-claim-held-mail.php';

if ( ! defined( 'MANKAI_BF_CLAIM_DOMAIN' ) ) {
	define( 'MANKAI_BF_CLAIM_DOMAIN', 'claim.invalid' );
}

/**
 * What a placeholder account holds, or an empty array when the account is not one (or its booking has been claimed).
 *
 * @param int $holder_id Placeholder account.
 * @return array{client:int,email:string,status:string,selector:string,sent:bool,at:int,posts:int[],title:string,label:string}|array{}
 */
function mankai_bf_claim_for_holder( $holder_id ) {
	$claim = get_user_meta( absint( $holder_id ), '_mankai_claim', true );
	return is_array( $claim ) && ! empty( $claim['client'] ) ? $claim : array();
}

/**
 * Save a placeholder account's claim, with the code's selector in its own meta so a sign-in can find the claim by it, and
 * the typed address in its own meta so a privacy request can.
 *
 * @param int                 $holder_id Placeholder account.
 * @param array<string,mixed> $claim     The claim.
 * @return void
 */
function mankai_bf_claim_save( $holder_id, array $claim ) {
	update_user_meta( $holder_id, '_mankai_claim', wp_slash( $claim ) );
	update_user_meta( $holder_id, '_mankai_claim_selector', (string) ( $claim['selector'] ?? '' ) );
	// The typed address on its own key, so a privacy request for it finds the booking (privacy/held-bookings.php).
	update_user_meta( $holder_id, '_mankai_claim_email', strtolower( trim( (string) ( $claim['email'] ?? '' ) ) ) );
}

/**
 * Whether this account is a placeholder that holds a booking waiting for its client.
 *
 * @param int $user_id Account.
 * @return bool
 */
function mankai_bf_claim_is_holder( $user_id ) {
	return mankai_portal_user_is_unconfirmed_placeholder( $user_id );
}

/**
 * How long, in seconds, a client can add a held booking to their account with a code, counted from the booking.
 *
 * @return int
 */
function mankai_bf_claim_window() {
	/**
	 * Filters how long a held booking can be added to the client's account with a code.
	 *
	 * @param int $seconds Seven days by default. After it only staff can move the booking.
	 */
	return max( HOUR_IN_SECONDS, (int) apply_filters( 'mankai_bf_claim_window', 7 * DAY_IN_SECONDS ) );
}

/**
 * Whether a claim can still be answered: waiting for its client's code, and not older than the window.
 *
 * @param array<string,mixed> $claim A placeholder's claim (empty for none).
 * @return bool
 */
function mankai_bf_claim_is_open( array $claim ) {
	return $claim && 'pending' === ( $claim['status'] ?? '' ) && ( time() - (int) ( $claim['at'] ?? 0 ) ) <= mankai_bf_claim_window();
}

/**
 * Close the claims that waited past the window (a daily job): the claim is marked expired and the code that was sent for
 * it is cleared, so it cannot be used. The placeholder and the booking stay with the studio.
 *
 * @return int How many claims expired.
 */
function mankai_bf_claim_expire_old() {
	$holders = get_users(
		array(
			'meta_key'                    => '_mankai_claim_selector', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- every placeholder has this key, and there are few.
			'meta_compare'                => 'EXISTS',
			'number'                      => 200,
			'fields'                      => 'ID',
			'mankai_include_placeholders' => true,
		)
	);
	$count   = 0;
	foreach ( $holders as $holder_id ) {
		$claim = mankai_bf_claim_for_holder( (int) $holder_id );
		if ( ! $claim || 'pending' !== $claim['status'] || mankai_bf_claim_is_open( $claim ) ) {
			continue;
		}
		$client = get_userdata( (int) $claim['client'] );
		// The code sent for this booking, unless the client has asked for another since: theirs is not ours to clear.
		if ( $client && '' !== (string) $claim['selector'] && function_exists( 'mankai_portal_login_code_clear' ) && hash_equals( (string) $claim['selector'], (string) get_user_meta( $client->ID, 'mankai_login_code_selector', true ) ) ) {
			mankai_portal_login_code_clear( (int) $client->ID );
		}
		$claim['status']   = 'expired';
		$claim['selector'] = '';
		mankai_bf_claim_save( (int) $holder_id, $claim );
		++$count;
	}
	return $count;
}

/**
 * The token the booking's confirmation screen sends back to name its booking. It is derived, not stored: it only
 * says which placeholder, and the code is what proves the address.
 *
 * @param int $holder_id Placeholder account.
 * @return string
 */
function mankai_bf_claim_token( $holder_id ) {
	$holder_id = absint( $holder_id );
	return $holder_id . '.' . substr( hash_hmac( 'sha256', 'booking-claim|' . $holder_id, wp_salt( 'auth' ) ), 0, 32 );
}

/**
 * The placeholder account a token names, while its booking is still waiting.
 *
 * @param string $token Value of mankai_bf_claim_token().
 * @return int Placeholder account, or 0.
 */
function mankai_bf_claim_holder_from_token( $token ) {
	$holder_id = absint( strtok( (string) $token, '.' ) );
	if ( ! $holder_id || ! hash_equals( mankai_bf_claim_token( $holder_id ), (string) $token ) ) {
		return 0;
	}
	return mankai_bf_claim_for_holder( $holder_id ) ? $holder_id : 0;
}

/**
 * Create the placeholder account a guest's booking is made under. It has the guest's name and an address nobody can
 * receive mail at, and its password is not kept anywhere. The "Client added" line of the activity log is for real
 * clients, so it is not written for it.
 *
 * @param WP_User             $client The client account that owns the typed address.
 * @param array<string,mixed> $guest  The guest: email, fname, lname, name.
 * @return int|WP_Error Placeholder account.
 */
function mankai_bf_claim_open( WP_User $client, array $guest ) {
	$login    = 'unconfirmed_' . strtolower( wp_generate_password( 12, false, false ) );
	$email    = 'unconfirmed-' . strtolower( wp_generate_password( 12, false, false ) ) . '@' . MANKAI_BF_CLAIM_DOMAIN;
	$priority = has_action( 'user_register', 'mankai_portal_activity_on_user_register' );
	if ( false !== $priority ) {
		remove_action( 'user_register', 'mankai_portal_activity_on_user_register', $priority );
	}
	$holder_id = wp_create_user( $login, wp_generate_password( 24 ), $email );
	if ( false !== $priority ) {
		add_action( 'user_register', 'mankai_portal_activity_on_user_register', $priority, 1 );
	}
	if ( is_wp_error( $holder_id ) ) {
		return $holder_id;
	}
	// A public booking always makes a client, whatever default_role says.
	( new WP_User( $holder_id ) )->set_role( 'subscriber' );
	wp_update_user(
		array(
			'ID'           => $holder_id,
			'display_name' => $guest['name'],
			'first_name'   => $guest['fname'],
			'last_name'    => $guest['lname'],
		)
	);
	mankai_bf_claim_save(
		$holder_id,
		array(
			'client'   => (int) $client->ID,
			'email'    => (string) $guest['email'],
			'status'   => 'pending',
			'selector' => '',
			'sent'     => false,
			'at'       => time(),
			'posts'    => array(),
			'title'    => '',
			'label'    => '',
		)
	);
	return (int) $holder_id;
}

/**
 * What mankai_bf_submit_resolve_account() answers for a guest whose typed address belongs to a client: the booking is
 * made under a placeholder account, not the client's, and nobody is told they have a new account.
 *
 * Ends the request with a JSON error when the placeholder cannot be made, so the failure compensations refund any charge.
 *
 * @param WP_User             $client The client account that owns the typed address.
 * @param array<string,mixed> $guest  The guest: email, fname, lname, name.
 * @return array{bf_notify_new_user:bool,user_id:int,coupon_user_id:int,user_email:string}
 */
function mankai_bf_claim_hold_account( WP_User $client, array $guest ) {
	$holder_id = mankai_bf_claim_open( $client, $guest );
	if ( is_wp_error( $holder_id ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'We could not create your account, so the booking was not completed. Any charge is being refunded automatically. Please try again or contact us.', 'mankai-crm' ),
			)
		);
	}
	return array(
		'bf_notify_new_user' => false,
		'user_id'            => $holder_id,
		'coupon_user_id'     => $holder_id,
		'user_email'         => (string) $guest['email'],
	);
}

/**
 * The committed booking is waiting for its client: note it for the studio and email the client the code.
 *
 * Runs once the booking exists. The code is the client's own sign-in code, issued within the same hourly budget as the
 * sign-in screen's, so a booking cannot be used to flood an address with codes: when the budget is spent, or sign-in
 * codes are off, no code goes out and the booking stays with the studio.
 *
 * @param int                 $holder_id Placeholder account the booking was made under.
 * @param int                 $post_id   The booking (session) or inquiry (lead).
 * @param string              $title     Its title.
 * @param array<string,mixed> $settings  Form settings (booking_label).
 * @param bool                $new_guest Whether this guest's address had no account, so the booking is under a new
 *                                       account of theirs: they get the same reply data, and no code.
 * @return array<string,mixed> The reply data for the confirmation screen (mankai_bf_claim_reply()), empty for anyone
 *                             who is not a guest.
 */
function mankai_bf_claim_begin( $holder_id, $post_id, $title = '', array $settings = array(), $new_guest = false ) {
	$claim = mankai_bf_claim_for_holder( $holder_id );
	if ( ! mankai_bf_claim_is_open( $claim ) ) {
		return $new_guest ? mankai_bf_claim_decoy( $holder_id ) : array();
	}
	$client = get_userdata( (int) $claim['client'] );
	$user   = function_exists( 'mankai_portal_login_code_user' ) ? mankai_portal_login_code_user( $claim['email'] ) : null;
	$codes  = $client && $user && $user->ID === $client->ID && mankai_portal_login_codes_enabled() && mankai_portal_login_code_budget( 'send', $claim['email'] );
	if ( $codes ) {
		$claim['selector'] = mankai_portal_login_code_deliver( $user, '', mankai_bf_claim_mail_copy( (int) $post_id ) );
	}
	$claim['sent']    = (bool) $codes;
	$claim['at']      = time();
	$claim['posts'][] = (int) $post_id;
	$claim['title']   = sanitize_text_field( (string) $title );
	$claim['label']   = sanitize_text_field( (string) ( $settings['booking_label'] ?? '' ) );
	mankai_bf_claim_save( $holder_id, $claim );

	mankai_bf_claim_log(
		'booking_claim_pending',
		(int) $post_id,
		(int) $holder_id,
		__( 'Booking waiting for the client to confirm', 'mankai-crm' ),
		sprintf(
			/* translators: 1: the client's name, 2: what happens next. */
			__( 'Booked without signing in, with the email address of the client %1$s. %2$s', 'mankai-crm' ),
			$client ? $client->display_name : '',
			$codes
				? __( 'A code was emailed to them. The booking joins their account when they enter it.', 'mankai-crm' )
				: __( 'No code could be sent. The booking stays with the studio.', 'mankai-crm' )
		)
	);
	return mankai_bf_claim_reply( $holder_id );
}

/**
 * The words of the code email for a waiting booking: it says what was booked, that it joins the account only when
 * the code is entered, and that nothing happens otherwise. Never the guest's own text, only the booking's type and time.
 *
 * @param int $post_id The booking or inquiry.
 * @return array<string,string> subject, intro, expiry, note and cta_label for mankai_portal_login_code_mail().
 */
function mankai_bf_claim_mail_copy( $post_id ) {
	$studio = wp_specialchars_decode( function_exists( 'mankai_portal_get_studio_name' ) ? (string) mankai_portal_get_studio_name() : (string) get_bloginfo( 'name' ), ENT_QUOTES );
	$values = function_exists( 'mankai_portal_session_mail_values' ) ? mankai_portal_session_mail_values( $post_id ) : array();
	$kind   = (string) ( $values['session_type'] ?? '' );
	$date   = (string) ( $values['session_date'] ?? '' );
	$time   = (string) ( $values['session_time'] ?? '' );
	if ( '' !== $date && '' !== $time ) {
		/* translators: 1: a date, 2: a time of day. */
		$date = sprintf( __( '%1$s at %2$s', 'mankai-crm' ), $date, $time );
	}
	$intro = '' !== $kind && '' !== $date
		/* translators: 1: the kind of session, 2: the date and time. */
		? sprintf( __( 'A booking for %1$s on %2$s was made with this email address. If that was you, here is the code to add it to your account:', 'mankai-crm' ), $kind, $date )
		: __( 'A booking was made with this email address. If that was you, here is the code to add it to your account:', 'mankai-crm' );
	return array(
		/* translators: %s: studio name. */
		'subject'   => sprintf( __( 'Confirm your booking with %s', 'mankai-crm' ), $studio ),
		'intro'     => $intro,
		'expiry'    => __( 'It works once, for the next 15 minutes. You can also use the button to sign in and add the booking.', 'mankai-crm' ),
		'note'      => __( 'If this was not you, ignore this email. The booking is not added to your account.', 'mankai-crm' ),
		'cta_label' => __( 'Sign in and add the booking', 'mankai-crm' ),
	);
}

/**
 * One line in the activity log about a waiting or claimed booking, on the booking's own page and the Activity page.
 *
 * @param string $slug    booking_claim_pending or booking_claimed.
 * @param int    $post_id The booking (session) or inquiry (lead).
 * @param int    $user_id The account the booking is under now.
 * @param string $title   Headline.
 * @param string $text    Detail.
 * @return void
 */
function mankai_bf_claim_log( $slug, $post_id, $user_id, $title, $text = '' ) {
	if ( ! function_exists( 'mankai_portal_log_activity' ) ) {
		return;
	}
	$is_session = defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $post_id );
	// A line about the booking is for its session or inquiry only: a payment is neither, and is not logged as one.
	if ( ! $is_session && ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || MANKAI_PORTAL_LEAD_CPT !== get_post_type( $post_id ) ) ) {
		return;
	}
	mankai_portal_log_activity(
		array(
			'type'           => $slug,
			'title'          => $title,
			'description'    => $text,
			'session_id'     => $is_session ? (int) $post_id : 0,
			'actor_type'     => 'system',
			'client_user_id' => (int) $user_id,
			'object_type'    => $is_session ? 'session' : 'lead',
			'object_id'      => (int) $post_id,
		)
	);
}

/**
 * The words for the confirmation screen of a guest's booking. The same for every guest, a brand-new email or one that
 * already has an account: nothing on the page says which, so the page cannot be used to find out whether an address has
 * an account.
 *
 * @return array<string,string>
 */
function mankai_bf_claim_text() {
	return array(
		'title'     => __( 'Have a 6-digit code?', 'mankai-crm' ),
		'lede'      => __( 'If this email already has an account with us, we’ve emailed you a 6-digit code. Enter it here to finish your booking: it is added to your account and your confirmation email is sent once you do. No code in your email? Then there is nothing more to do here.', 'mankai-crm' ),
		'next'      => __( 'Check your email. If it holds a 6-digit code, enter it below to finish your booking. If it does not, there is nothing more to do here.', 'mankai-crm' ),
		'next_done' => __( 'A confirmation email is on its way to you.', 'mankai-crm' ),
		'label'     => __( '6-digit code', 'mankai-crm' ),
		'button'    => __( 'Add booking', 'mankai-crm' ),
		'resend'    => __( 'Send a new code', 'mankai-crm' ),
		'done'      => __( 'Done. This booking is on your account now. Sign in to see it.', 'mankai-crm' ),
		'network'   => __( 'We could not reach the website. Check your connection and try again.', 'mankai-crm' ),
	);
}

/**
 * What a guest's booking reply carries so the confirmation screen can show the code box (assets/js/booking-claim.js):
 * the booking's token, the address as typed, a security token, the endpoint and the words. The same fields, the same
 * words and the same status for every guest. Only the token's value differs, and it says nothing: it names an account
 * and signs the name, whether the account is a placeholder or a new one.
 *
 * @param int    $user_id The account the booking is under (a placeholder, or the guest's new account).
 * @param string $email   The address the guest typed.
 * @return array<string,mixed>
 */
function mankai_bf_claim_reply_data( $user_id, $email ) {
	return array(
		'token' => mankai_bf_claim_token( $user_id ),
		'email' => (string) $email,
		'nonce' => wp_create_nonce( 'mankai_bf_submit' ),
		'ajax'  => admin_url( 'admin-ajax.php' ),
		'text'  => mankai_bf_claim_text(),
	);
}

/**
 * The reply data of a placeholder's booking.
 *
 * @param int $holder_id Placeholder account.
 * @return array<string,mixed> Empty when the account holds no waiting claim.
 */
function mankai_bf_claim_reply( $holder_id ) {
	$claim = mankai_bf_claim_for_holder( $holder_id );
	if ( ! mankai_bf_claim_is_open( $claim ) ) {
		return array();
	}
	return mankai_bf_claim_reply_data( $holder_id, (string) $claim['email'] );
}

/**
 * The reply for a guest whose address has no account: the same data as a waiting booking's, and the same budget spent
 * (one code send for that address), but no code is made and nothing is emailed. Doing the same here as for a client's
 * address keeps what the page says, and how many codes it may ask for, the same for both.
 *
 * @param int $user_id The guest's new account.
 * @return array<string,mixed>
 */
function mankai_bf_claim_decoy( $user_id ) {
	$user  = get_userdata( absint( $user_id ) );
	$email = $user ? (string) $user->user_email : '';
	mankai_portal_login_code_budget( 'send', $email );
	return mankai_bf_claim_reply_data( $user_id, $email );
}

/**
 * The same data for a booking already made (a replayed submit, a return from the payment page), for a visitor who is
 * not signed in: a waiting booking's own, or the same-looking data for any other.
 *
 * @param int $post_id The booking (session) or inquiry (lead).
 * @return array<string,mixed> Empty for a signed-in visitor.
 */
function mankai_bf_claim_reply_for_post( $post_id ) {
	if ( is_user_logged_in() ) {
		return array();
	}
	$owner = absint( get_post_meta( absint( $post_id ), 'mankai_client_user_id', true ) );
	$reply = mankai_bf_claim_reply( $owner );
	if ( $reply ) {
		return $reply;
	}
	$user = get_userdata( $owner );
	return $user ? mankai_bf_claim_reply_data( $owner, (string) $user->user_email ) : array();
}

/**
 * The line a payment page's static confirmation adds for a guest: the same words for every guest, and the sign-in
 * link that takes a code.
 *
 * @param int $post_id The booking (session) or inquiry (lead).
 * @return string HTML, empty for a signed-in visitor.
 */
function mankai_bf_claim_notice_html( $post_id ) {
	if ( is_user_logged_in() || ! absint( get_post_meta( absint( $post_id ), 'mankai_client_user_id', true ) ) ) {
		return '';
	}
	$text  = mankai_bf_claim_text();
	$html  = '<p class="cp-bf-claim-note"><strong>' . esc_html( $text['title'] ) . '.</strong> ' . esc_html( $text['lede'] );
	$html .= ' <a href="' . esc_url( add_query_arg( 'action', 'mankai-code', wp_login_url() ) ) . '">' . esc_html__( 'Enter the code', 'mankai-crm' ) . '</a>';
	return $html . '</p>';
}
