<?php
/**
 * Email opt-outs: the old unsubscribe link, its endpoint, and the stored list of opted-out addresses.
 *
 * New marketing email carries the unsubscribe link of src/features/consent/unsubscribe.php instead (streams.php
 * picks it). The old links already in clients' inboxes keep working here and keep writing this list.
 *
 * The list holds only a keyed hash of each address, never the address. A hash is added only for a request that
 * proves it holds a link this site made for that address (the link carries a second, signed token), or that names
 * the address itself so the hash can be recomputed; a made-up 64-character string is refused. Requests are rate
 * limited per IP and the list has a size cap, so the option cannot be grown by an anonymous visitor.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/shared/option-cache.php';
// Every event's stream and opt-out, and the link new email carries.
require_once __DIR__ . '/streams.php';

/**
 * Secret the opt-out handles and link tokens are keyed with.
 *
 * @return string
 */
function mankai_portal_email_events_optout_salt() {
	$salt = '';
	if ( function_exists( 'wp_salt' ) ) {
		$salt = (string) wp_salt( 'auth' );
	}
	if ( '' === $salt && defined( 'MANKAI_PORTAL_SECRET_KEY' ) ) {
		$salt = (string) MANKAI_PORTAL_SECRET_KEY;
	}
	if ( '' === $salt ) {
		$salt = (string) get_option( 'siteurl', 'mankai' );
	}
	return $salt;
}

/**
 * Unguessable, stable handle for a recipient address.
 *
 * The address itself never travels in the unsubscribe URL and is never
 * stored in the opt-out list - only this HMAC is - so a leaked link or a
 * leaked option row does not disclose who was mailed.
 *
 * @param string $email Recipient address.
 * @return string 64 hex chars, or '' for a non-address.
 */
function mankai_portal_email_events_optout_hash( $email ) {
	$email = strtolower( trim( (string) $email ) );
	if ( '' === $email || ! is_email( $email ) ) {
		return '';
	}

	return hash_hmac( 'sha256', $email, 'cp-portal-email-optout|' . mankai_portal_email_events_optout_salt() );
}

/**
 * The signed token an unsubscribe link carries beside the handle: only this site can make it, so it shows the link
 * was made for a real recipient.
 *
 * @param string $hash Opt-out handle from mankai_portal_email_events_optout_hash().
 * @return string 64 hex chars.
 */
function mankai_portal_email_events_optout_token( $hash ) {
	return hash_hmac( 'sha256', 'link|' . strtolower( trim( (string) $hash ) ), 'cp-portal-email-optout-link|' . mankai_portal_email_events_optout_salt() );
}

/**
 * Stored opt-out handles.
 *
 * @return array<string,int> hash => unix timestamp.
 */
function mankai_portal_email_events_optout_list() {
	$list = get_option( 'mankai_portal_email_optouts', array() );
	return is_array( $list ) ? $list : array();
}

/**
 * Whether an address has opted out of reminder and follow-up emails.
 *
 * @param string $email Recipient address.
 * @return bool
 */
function mankai_portal_email_events_is_opted_out( $email ) {
	$hash = mankai_portal_email_events_optout_hash( $email );
	if ( '' === $hash ) {
		return false;
	}
	return isset( mankai_portal_email_events_optout_list()[ $hash ] );
}

/**
 * Most handles the list keeps. Real opt-outs are far below this; when it is passed, the oldest are dropped.
 *
 * @return int
 */
function mankai_portal_email_events_optout_max_entries() {
	return max( 100, (int) apply_filters( 'mankai_portal_email_optout_max_entries', 20000 ) );
}

/**
 * Adds a handle to the opt-out list, dropping the oldest entries beyond the cap.
 *
 * @param string $hash Opt-out handle from mankai_portal_email_events_optout_hash().
 * @return bool True when the list changed.
 */
function mankai_portal_email_events_record_optout( $hash ) {
	$hash = strtolower( trim( (string) $hash ) );
	if ( ! preg_match( '/^[a-f0-9]{64}$/', $hash ) ) {
		return false;
	}
	// The list is one option that every opt-out reads and saves back, so two opt-outs that arrive together must not
	// both start from the same copy. An opt-out is never dropped for want of the lock: after about a second it is
	// written anyway.
	$locked = false;
	if ( function_exists( 'mankai_portal_lock_acquire' ) ) {
		for ( $try = 0; $try < 20 && ! $locked; $try++ ) {
			$locked = mankai_portal_lock_acquire( 'mankai_email_optout_list', 10 );
			if ( ! $locked ) {
				usleep( 50000 );
			}
		}
	}
	try {
		if ( function_exists( 'mankai_portal_option_cache_forget' ) ) {
			mankai_portal_option_cache_forget( 'mankai_portal_email_optouts' );
		}
		$list = mankai_portal_email_events_optout_list();
		if ( isset( $list[ $hash ] ) ) {
			return false;
		}
		$list[ $hash ] = time();
		$max           = mankai_portal_email_events_optout_max_entries();
		if ( count( $list ) > $max ) {
			asort( $list );
			$list = array_slice( $list, count( $list ) - $max, null, true );
		}
		update_option( 'mankai_portal_email_optouts', $list, false );
		return true;
	} finally {
		if ( $locked ) {
			mankai_portal_lock_release( 'mankai_email_optout_list' );
		}
	}
}

/**
 * One-click opt-out endpoint for a recipient.
 *
 * @param string $email Recipient address.
 * @return string URL, or '' when the address is unusable.
 */
function mankai_portal_email_events_unsubscribe_url( $email ) {
	$hash = mankai_portal_email_events_optout_hash( $email );
	if ( '' === $hash ) {
		return '';
	}
	return esc_url_raw(
		add_query_arg(
			array(
				'action' => 'mankai_email_optout',
				'h'      => $hash,
				'k'      => mankai_portal_email_events_optout_token( $hash ),
			),
			admin_url( 'admin-post.php' )
		)
	);
}

/**
 * The handle a request may record, or '' when it proves nothing.
 *
 * A link made by this site carries the handle and its signed token. A link from an email sent before the token
 * existed has only the handle, so the visitor types the address and the handle is recomputed from it: a made-up
 * handle never matches an address.
 *
 * @param string $hash  Handle from the request.
 * @param string $token Signed token from the request, may be empty.
 * @param string $email Address typed by the visitor, may be empty.
 * @return string The handle to record, or ''.
 */
function mankai_portal_email_events_optout_proven_hash( $hash, $token, $email ) {
	$hash  = strtolower( trim( (string) $hash ) );
	$token = strtolower( trim( (string) $token ) );
	if ( ! preg_match( '/^[a-f0-9]{64}$/', $hash ) ) {
		return '';
	}
	if ( preg_match( '/^[a-f0-9]{64}$/', $token ) && hash_equals( mankai_portal_email_events_optout_token( $hash ), $token ) ) {
		return $hash;
	}
	$typed = mankai_portal_email_events_optout_hash( $email );
	return ( '' !== $typed && hash_equals( $typed, $hash ) ) ? $hash : '';
}

/**
 * Where the confirmation form posts: the endpoint with the handle (and the signed token, when the link has one) in
 * the address, the same shape the unsubscribe link and the List-Unsubscribe header use.
 *
 * @param string $hash  Opt-out handle.
 * @param string $token Signed token, or '' for a link from an older email.
 * @return string
 */
function mankai_portal_email_events_optout_form_action( $hash, $token ) {
	$args = array(
		'action' => 'mankai_email_optout',
		'h'      => $hash,
	);
	if ( '' !== $token ) {
		$args['k'] = $token;
	}
	return add_query_arg( $args, admin_url( 'admin-post.php' ) );
}

/**
 * The address a visitor typed on the confirmation form, read only when the form's nonce checks out. A link from
 * an older email has no signed token, so the typed address is what proves the handle; the one-click POST sends
 * neither a nonce nor an address and is proven by the token alone.
 *
 * @return string The address, or '' when none was typed or the form's nonce is missing or wrong.
 */
function mankai_portal_email_events_optout_typed_address() {
	if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mankai_email_optout' ) ) {
		return '';
	}
	return isset( $_POST['e'] ) ? sanitize_email( wp_unslash( $_POST['e'] ) ) : '';
}

/**
 * The page a visitor sees before the opt-out is recorded: one button for a link this site signed, and an address
 * box for a link from an older email.
 *
 * @param string $hash   Handle from the request.
 * @param string $token  Signed token from the request, valid or not.
 * @param bool   $signed Whether the token is valid.
 * @return void
 */
function mankai_portal_email_events_optout_confirm_page( $hash, $token, $signed ) {
	$form = '<p>' . esc_html__( 'Stop receiving reminder and follow-up emails from this site?', 'mankai-crm' ) . '</p>'
		. '<form method="post" action="' . esc_url( mankai_portal_email_events_optout_form_action( $hash, $signed ? $token : '' ) ) . '">'
		. '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'mankai_email_optout' ) ) . '" />';
	if ( ! $signed ) {
		$form .= '<p><label>' . esc_html__( 'Type the email address this message was sent to:', 'mankai-crm' )
			. '<br /><input type="email" name="e" required placeholder="' . esc_attr__( 'you@example.com', 'mankai-crm' ) . '" /></label></p>';
	}
	$form .= '<p><button type="submit">' . esc_html__( 'Yes, unsubscribe me', 'mankai-crm' ) . '</button></p></form>';

	wp_die(
		wp_kses(
			$form,
			array(
				'p'      => array(),
				'br'     => array(),
				'label'  => array(),
				'button' => array( 'type' => true ),
				'form'   => array(
					'method' => true,
					'action' => true,
				),
				'input'  => array(
					'type'        => true,
					'name'        => true,
					'value'       => true,
					'required'    => true,
					'placeholder' => true,
				),
			)
		),
		esc_html__( 'Unsubscribe', 'mankai-crm' ),
		array( 'response' => 200 )
	);
}

/**
 * Handle the unsubscribe endpoint.
 *
 * GET renders a one-button confirmation rather than acting, so a mail
 * client's link prefetcher cannot unsubscribe someone who never clicked.
 * POST is the RFC 8058 one-click target and records the opt-out, but only for a handle the request proves
 * (mankai_portal_email_events_optout_proven_hash()), and within a per-IP budget.
 *
 * @return void
 */
function mankai_portal_email_events_handle_optout() {
	// The signed link token is the capability, so the request carries no nonce: the handle and the token come in the
	// address and are checked below (mankai_portal_email_events_optout_proven_hash()) before anything is recorded.
	$hash  = strtolower( mankai_request_get_text( 'h' ) );
	$token = strtolower( mankai_request_get_text( 'k' ) );
	if ( ! preg_match( '/^[a-f0-9]{64}$/', $hash ) ) {
		wp_die( esc_html__( 'This unsubscribe link is no longer valid.', 'mankai-crm' ), '', array( 'response' => 400 ) );
	}

	$is_post = ( 'POST' === mankai_request_method() );
	$signed  = '' !== $token && '' !== mankai_portal_email_events_optout_proven_hash( $hash, $token, '' );

	if ( ! $is_post ) {
		mankai_portal_email_events_optout_confirm_page( $hash, $token, $signed );
		return;
	}

	if ( function_exists( 'mankai_pi_rate_limit' ) ) {
		$limited = mankai_pi_rate_limit( 'email_optout', array( mankai_pi_client_ip() ), 60, 600 );
		if ( is_wp_error( $limited ) ) {
			wp_die( esc_html( $limited->get_error_message() ), '', array( 'response' => 429 ) );
		}
	}
	$typed  = mankai_portal_email_events_optout_typed_address();
	$proven = mankai_portal_email_events_optout_proven_hash( $hash, $token, $typed );
	if ( '' === $proven ) {
		wp_die( esc_html__( 'This unsubscribe link is no longer valid. Use the link in your most recent email, or ask the studio to remove you.', 'mankai-crm' ), '', array( 'response' => 400 ) );
	}

	mankai_portal_email_events_record_optout( $proven );
	wp_die(
		esc_html__( 'You have been unsubscribed from these reminders. Receipts, invoices and documents that need your signature will still be delivered.', 'mankai-crm' ),
		esc_html__( 'Unsubscribed', 'mankai-crm' ),
		array( 'response' => 200 )
	);
}
add_action( 'admin_post_nopriv_mankai_email_optout', 'mankai_portal_email_events_handle_optout' );
add_action( 'admin_post_mankai_email_optout', 'mankai_portal_email_events_handle_optout' );
