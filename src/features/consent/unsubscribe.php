<?php
/**
 * The unsubscribe link of marketing email (RFC 8058 one-click), and the page behind it.
 *
 * A link carries one sealed token: the address, the stream and the time it was made, encrypted with the site's key
 * (the secretbox of src/core/secrets.php), or signed with it on a server without sodium. Only this site can make one,
 * so the token is the whole proof: no nonce, no cookie, no sign-in. Tokens never expire; a link keeps working for as
 * long as Mankai is installed, whatever add-on sent the email and whatever its licence says.
 *
 * - A mail client's one-click POST (body List-Unsubscribe=One-Click) suppresses at once and gets a short 200 page.
 * - A GET (a person who clicked the link, or a scanner that follows links) only shows the page with one button, so a
 *   link prefetcher never unsubscribes anyone; the button POSTs the same token.
 * - A POST with a link this site did not make is rate limited per IP, as the older reminder opt-out is. A verified
 *   token's POST never is: Gmail and Yahoo send one-click POSTs from a few shared addresses, they do not try again
 *   after a refusal, and a second unsubscribe for the same address changes nothing.
 *
 * The suppression goes through mankai_suppression_add() (reason unsubscribed), which writes the consent log's
 * `withdrawn` row and fires client.unsubscribed.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_nopriv_mankai_unsubscribe', 'mankai_unsubscribe_handle' );
add_action( 'admin_post_mankai_unsubscribe', 'mankai_unsubscribe_handle' );

/**
 * Base64 that travels in a URL as it is: - and _ for + and /, no padding.
 *
 * @param string $raw Bytes.
 * @return string
 */
function mankai_unsubscribe_b64_encode( $raw ) {
	return rtrim( strtr( base64_encode( (string) $raw ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- transport encoding of a sealed token.
}

/**
 * Undo mankai_unsubscribe_b64_encode().
 *
 * @param string $text URL-safe base64.
 * @return string Bytes, or '' when it is not base64.
 */
function mankai_unsubscribe_b64_decode( $text ) {
	$text = (string) $text;
	if ( '' === $text || ! preg_match( '/^[A-Za-z0-9_-]+$/', $text ) ) {
		return '';
	}
	$raw = base64_decode( strtr( $text, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- transport encoding of a sealed token.
	return false === $raw ? '' : $raw;
}

/**
 * The key a token is signed with on a server without sodium.
 *
 * @return string
 */
function mankai_unsubscribe_sign_key() {
	$key = function_exists( 'mankai_portal_secret_key' ) ? (string) mankai_portal_secret_key() : '';
	if ( '' === $key ) {
		$key = function_exists( 'wp_salt' ) ? (string) wp_salt( 'auth' ) : '';
	}
	if ( '' === $key ) {
		$key = (string) get_option( 'siteurl', 'mankai' );
	}
	return 'mankai-unsubscribe|' . $key;
}

/**
 * A sealed token for an address and a stream.
 *
 * `s.<secretbox>` when sodium is there (the address cannot be read from the link), `h.<payload>.<signature>`
 * otherwise. URL-safe base64 throughout.
 *
 * @param string $email  Address.
 * @param string $stream `marketing` (default) or `all`.
 * @return string '' when the address is not one.
 */
function mankai_unsubscribe_token( $email, $stream = 'marketing' ) {
	$email = mankai_consent_clean_email( $email );
	if ( '' === $email ) {
		return '';
	}
	$payload = (string) wp_json_encode(
		array(
			'e' => $email,
			's' => 'all' === $stream ? 'all' : 'marketing',
			't' => time(),
		)
	);
	$sealed  = function_exists( 'mankai_portal_secret_seal' ) ? (string) mankai_portal_secret_seal( $payload ) : '';
	$prefix  = defined( 'MANKAI_PORTAL_SECRET_PREFIX' ) ? MANKAI_PORTAL_SECRET_PREFIX : 'cp1:';
	if ( '' !== $sealed && 0 === strpos( $sealed, $prefix ) ) {
		$raw = base64_decode( substr( $sealed, strlen( $prefix ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- re-encoded URL-safe below.
		if ( false !== $raw ) {
			return 's.' . mankai_unsubscribe_b64_encode( $raw );
		}
	}
	$body = mankai_unsubscribe_b64_encode( $payload );
	return 'h.' . $body . '.' . mankai_unsubscribe_b64_encode( hash_hmac( 'sha256', 'h.' . $body, mankai_unsubscribe_sign_key(), true ) );
}

/**
 * What a token says, when this site made it.
 *
 * @param string $token Token from a link.
 * @return array{email:string,stream:string,time:int}|null
 */
function mankai_unsubscribe_token_read( $token ) {
	$token   = (string) $token;
	$payload = '';
	if ( 0 === strpos( $token, 's.' ) && function_exists( 'mankai_portal_secret_reveal' ) ) {
		$raw = mankai_unsubscribe_b64_decode( substr( $token, 2 ) );
		// Always the sealed form: mankai_portal_secret_reveal() never reads this as an older unsealed value.
		$prefix  = defined( 'MANKAI_PORTAL_SECRET_PREFIX' ) ? MANKAI_PORTAL_SECRET_PREFIX : 'cp1:';
		$payload = '' !== $raw ? (string) mankai_portal_secret_reveal( $prefix . base64_encode( $raw ) ) : ''; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the stored form of a sealed value.
	} elseif ( 0 === strpos( $token, 'h.' ) ) {
		$parts = explode( '.', $token );
		if ( 3 === count( $parts ) ) {
			$want    = hash_hmac( 'sha256', 'h.' . $parts[1], mankai_unsubscribe_sign_key(), true );
			$payload = hash_equals( $want, mankai_unsubscribe_b64_decode( $parts[2] ) ) ? mankai_unsubscribe_b64_decode( $parts[1] ) : '';
		}
	}
	$data  = '' !== $payload ? json_decode( $payload, true ) : null;
	$email = is_array( $data ) ? mankai_consent_clean_email( (string) ( $data['e'] ?? '' ) ) : '';
	if ( '' === $email || ! in_array( $data['s'] ?? '', array( 'marketing', 'all' ), true ) ) {
		return null;
	}
	return array(
		'email'  => $email,
		'stream' => (string) $data['s'],
		'time'   => (int) ( $data['t'] ?? 0 ),
	);
}

/**
 * The unsubscribe link for an address.
 *
 * @param string $email  Address.
 * @param string $stream `marketing` (default) or `all`.
 * @return string admin-post.php?action=mankai_unsubscribe&t=<token>, or '' when the address is not one.
 */
function mankai_unsubscribe_url( $email, $stream = 'marketing' ) {
	$token = mankai_unsubscribe_token( $email, $stream );
	return '' === $token ? '' : admin_url( 'admin-post.php?action=mankai_unsubscribe&t=' . $token );
}

/**
 * The two header lines Gmail and Yahoo want on marketing email (RFC 2369 and RFC 8058).
 *
 * @param string $email  Address.
 * @param string $stream `marketing` (default) or `all`.
 * @return string[] [ 'List-Unsubscribe: <url>', 'List-Unsubscribe-Post: List-Unsubscribe=One-Click' ], or [].
 */
function mankai_unsubscribe_headers( $email, $stream = 'marketing' ) {
	$url = mankai_unsubscribe_url( $email, $stream );
	if ( '' === $url ) {
		return array();
	}
	return array( 'List-Unsubscribe: <' . $url . '>', 'List-Unsubscribe-Post: List-Unsubscribe=One-Click' );
}

/**
 * The endpoint: the page on a GET, the suppression on a POST.
 *
 * @return void
 */
function mankai_unsubscribe_handle() {
	// The sealed token is the proof (only this site can make one), so the request carries no nonce.
	$token = mankai_request_get_text( 't' );
	$data  = mankai_unsubscribe_token_read( $token );
	$post  = 'POST' === mankai_request_method();
	if ( null === $data ) {
		// Only a link this site did not make is rate limited. A verified one never is: a second unsubscribe changes
		// nothing, and mail services send one-click POSTs for many people from a few shared addresses, so a refused
		// one would be an unsubscribe lost (the service does not try again).
		if ( $post && function_exists( 'mankai_pi_rate_limit' ) && function_exists( 'mankai_pi_client_ip' ) ) {
			$limited = mankai_pi_rate_limit( 'unsubscribe', array( mankai_pi_client_ip() ), 60, 600 );
			if ( is_wp_error( $limited ) ) {
				wp_die( esc_html( $limited->get_error_message() ), '', array( 'response' => 429 ) );
				return;
			}
		}
		mankai_unsubscribe_die( mankai_unsubscribe_in_language( '', 'mankai_unsubscribe_bad_link_page' ), 400 );
		return;
	}
	if ( ! $post ) {
		mankai_unsubscribe_die( mankai_unsubscribe_in_language( $data['email'], 'mankai_unsubscribe_ask_page', $data, $token ), 200 );
		return;
	}
	mankai_suppression_add(
		$data['email'],
		'unsubscribed',
		array(
			'stream' => $data['stream'],
			'source' => mankai_unsubscribe_is_one_click() ? 'one-click' : 'unsubscribe-link',
		)
	);
	mankai_unsubscribe_die( mankai_unsubscribe_in_language( $data['email'], 'mankai_unsubscribe_done_page', $data ), 200 );
}

/**
 * Whether the POST is a mail client's one-click (RFC 8058: the body is List-Unsubscribe=One-Click).
 *
 * @return bool
 */
function mankai_unsubscribe_is_one_click() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the sealed token in the address is the proof; this only names the source.
	$value = isset( $_POST['List-Unsubscribe'] ) ? sanitize_text_field( wp_unslash( $_POST['List-Unsubscribe'] ) ) : '';
	return 'One-Click' === $value;
}

/**
 * Build a page in the language of the person the address belongs to: their account's language, else their inquiry's
 * (when Mankai knows a lead's language), else the studio's language for clients.
 *
 * @param string   $email   Address ('' for the studio's language).
 * @param callable $build   Returns the page: array{title:string,html:string}.
 * @param mixed    ...$args Its arguments.
 * @return array{title:string,html:string}
 */
function mankai_unsubscribe_in_language( $email, callable $build, ...$args ) {
	$run  = static function () use ( $build, $args ) {
		return call_user_func_array( $build, $args );
	};
	$user = '' !== $email ? get_user_by( 'email', $email ) : false;
	if ( $user && ! user_can( $user, 'manage_options' ) && function_exists( 'mankai_i18n_with' ) ) {
		return mankai_i18n_with( 'client', $run, (int) $user->ID );
	}
	$lead   = ( '' !== $email && function_exists( 'mankai_contact_find_unique_lead_id_by_email_ci' ) ) ? (int) mankai_contact_find_unique_lead_id_by_email_ci( $email ) : 0;
	$locale = ( $lead && function_exists( 'mankai_lead_locale' ) ) ? (string) mankai_lead_locale( $lead ) : '';
	if ( '' !== $locale && function_exists( 'mankai_i18n_with_locale' ) ) {
		return mankai_i18n_with_locale( $locale, $run );
	}
	return function_exists( 'mankai_i18n_with' ) ? mankai_i18n_with( 'client', $run, 0 ) : $run();
}

/**
 * The studio's name, for the page's words.
 *
 * @return string
 */
function mankai_unsubscribe_studio_name() {
	$name = function_exists( 'mankai_portal_get_studio_name' ) ? (string) mankai_portal_get_studio_name() : '';
	return '' !== $name ? $name : (string) get_bloginfo( 'name' );
}

/**
 * The link an add-on offers to a page where the person chooses what they get instead, or ''.
 *
 * @param string $email Address.
 * @return string
 */
function mankai_unsubscribe_preferences_url( $email ) {
	/**
	 * Where a person who unsubscribes can choose what they get instead (an add-on's preference page).
	 *
	 * @param string $url   '' (no such page).
	 * @param string $email The address the link was made for.
	 */
	$url = esc_url_raw( (string) apply_filters( 'mankai_unsubscribe_preferences_url', '', $email ) );
	return preg_match( '#^https?://#i', $url ) ? $url : '';
}

/**
 * What stops after an unsubscribe, in a sentence.
 *
 * @param string $stream `marketing` or `all`.
 * @return string
 */
function mankai_unsubscribe_outcome( $stream ) {
	$studio = mankai_unsubscribe_studio_name();
	return 'all' === $stream
		/* translators: %s: the studio's name. */
		? sprintf( __( 'You will not get any emails from %s any more.', 'mankai-crm' ), $studio )
		/* translators: %s: the studio's name. */
		: sprintf( __( 'You will not get marketing emails from %s any more.', 'mankai-crm' ), $studio );
}

/**
 * The page for a GET: what will stop, one button that POSTs the same token, and the add-on's preference link.
 *
 * @param array{email:string,stream:string} $data  What the token says.
 * @param string                            $token The token.
 * @return array{title:string,html:string}
 */
function mankai_unsubscribe_ask_page( array $data, $token ) {
	$html = '<p>' . esc_html( mankai_unsubscribe_outcome( $data['stream'] ) ) . '</p>'
		. ( 'all' === $data['stream'] ? '' : '<p>' . esc_html__( 'Emails about your bookings, payments and galleries still come.', 'mankai-crm' ) . '</p>' )
		. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php?action=mankai_unsubscribe&t=' . $token ) ) . '">'
		. '<p><button type="submit" class="button button-large">' . esc_html__( 'Unsubscribe', 'mankai-crm' ) . '</button></p></form>'
		. mankai_unsubscribe_preferences_link( $data['email'] );
	return array(
		'title' => __( 'Unsubscribe', 'mankai-crm' ),
		'html'  => $html,
	);
}

/**
 * The page after the suppression (the one-click POST's answer too).
 *
 * @param array{email:string,stream:string} $data What the token says.
 * @return array{title:string,html:string}
 */
function mankai_unsubscribe_done_page( array $data ) {
	return array(
		'title' => __( 'Unsubscribed', 'mankai-crm' ),
		'html'  => '<p>' . esc_html( mankai_unsubscribe_outcome( $data['stream'] ) ) . '</p>' . mankai_unsubscribe_preferences_link( $data['email'] ),
	);
}

/**
 * The page for a link this site did not make (cut short, or changed).
 *
 * @return array{title:string,html:string}
 */
function mankai_unsubscribe_bad_link_page() {
	return array(
		'title' => __( 'Unsubscribe', 'mankai-crm' ),
		'html'  => '<p>' . esc_html__( 'This unsubscribe link does not work. Use the link in your most recent email, or ask the studio to take you off their list.', 'mankai-crm' ) . '</p>',
	);
}

/**
 * The "Choose what you get instead" link, when an add-on offers one.
 *
 * @param string $email Address.
 * @return string
 */
function mankai_unsubscribe_preferences_link( $email ) {
	$url = mankai_unsubscribe_preferences_url( $email );
	return '' === $url ? '' : '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Choose what you get instead', 'mankai-crm' ) . '</a></p>';
}

/**
 * The tags and attributes the page may hold. `button` keeps its class so WordPress's own page styles it (its
 * `.button` rules), and the title is the page's heading.
 *
 * @return array<string,array<string,bool>>
 */
function mankai_unsubscribe_page_tags() {
	return array(
		'h1'     => array(),
		'p'      => array(),
		'a'      => array( 'href' => true ),
		'button' => array(
			'type'  => true,
			'class' => true,
		),
		'form'   => array(
			'method' => true,
			'action' => true,
		),
	);
}

/**
 * Send a page and stop: its title as the heading (the page WordPress draws shows it only in the tab), then its words.
 *
 * @param array{title:string,html:string} $page   The page.
 * @param int                             $status HTTP status.
 * @return void
 */
function mankai_unsubscribe_die( array $page, $status ) {
	wp_die(
		wp_kses( '<h1>' . esc_html( $page['title'] ) . '</h1>' . $page['html'], mankai_unsubscribe_page_tags() ),
		esc_html( $page['title'] ),
		array( 'response' => (int) $status )
	);
}
