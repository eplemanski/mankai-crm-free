<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/client-galleries.php';
require_once __DIR__ . '/gallery-list-cards.php';
require_once __DIR__ . '/gallery-list-files.php';

// ============================================================
// Client-facing Gallery List Page
// ============================================================

/**
 * HMAC for gallery unlock cookie (no plaintext password; invalidates if password changes).
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $stored_pw  Password as stored in gallery meta (trimmed).
 * @return string 64-char hex
 */
function mankai_portal_gallery_unlock_cookie_hmac( $gallery_id, $stored_pw ) {
	return hash_hmac( 'sha256', absint( $gallery_id ) . '|' . (string) $stored_pw, wp_salt( 'cp_gallery_unlock_v1' ) );
}

/**
 * Set HTTP-only cookie so unlock survives without PHP sessions (often broken/disabled on WP hosts).
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $stored_pw  Password as stored in gallery meta (trimmed).
 * @return void
 */
function mankai_portal_gallery_set_unlock_cookie( $gallery_id, $stored_pw ) {
	$gallery_id = absint( $gallery_id );
	$stored_pw  = (string) $stored_pw;
	if ( ! $gallery_id || '' === $stored_pw ) {
		return;
	}
	$name   = 'mankai_gu_' . $gallery_id;
	$token  = mankai_portal_gallery_unlock_cookie_hmac( $gallery_id, $stored_pw );
	$expire = time() + (int) apply_filters( 'mankai_portal_gallery_unlock_cookie_ttl', 30 * DAY_IN_SECONDS );
	$path   = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
	$domain = defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '';
	$secure = is_ssl();

	// Audit A7-31: the cookie set HttpOnly and Secure but no SameSite, so it
	// rode along on cross-site requests. The HMAC is keyed on the stored
	// password hash, so a password change already invalidates it; SameSite=Lax
	// closes the cross-site path while still allowing the top-level navigation
	// a shared gallery link actually is.
	setcookie(
		$name,
		$token,
		array(
			'expires'  => $expire,
			'path'     => $path,
			'domain'   => $domain,
			'secure'   => $secure,
			'httponly' => true,
			'samesite' => 'Lax',
		)
	);
	$_COOKIE[ $name ] = $token;
}

add_action( 'init', 'mankai_portal_maybe_handle_gallery_password_submit' );

/**
 * Handle gallery password submission.
 * Stores the unlock in a signed cookie, the only unlock record.
 *
 * @return void
 */
function mankai_portal_maybe_handle_gallery_password_submit() {
	if ( ! isset( $_POST['cp_gallery_pw_submit'] ) ) {
		return;
	}

	// The form's nonce belongs to the gallery it unlocks, so it is checked before anything else is read.
	if ( ! isset( $_POST['cp_gal_pw_nonce'], $_POST['cp_gallery_id'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cp_gal_pw_nonce'] ) ), 'mankai_gallery_pw_' . absint( wp_unslash( $_POST['cp_gallery_id'] ) ) ) ) {
		return;
	}

	// Public token access allows anonymous password submission.
	$public_token  = sanitize_text_field( (string) wp_unslash( $_POST['cp_gallery_public_token'] ?? '' ) );
	$has_pub_token = (bool) $public_token;

	if ( ! is_user_logged_in() && ! $has_pub_token ) {
		return;
	}

	$gallery_id = absint( wp_unslash( $_POST['cp_gallery_id'] ?? 0 ) );
	// Do not use sanitize_text_field() on passwords - it strips characters users may legitimately use.
	$password = trim( (string) wp_unslash( $_POST['cp_gallery_password'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- password, only checked by mankai_portal_gallery_password_verify() (wp_check_password / hash_equals).

	if ( ! $gallery_id || '' === $password ) {
		return;
	}

	// Audit A7-17: anyone holding a public gallery link could POST unlimited
	// password guesses against a photographer-chosen (typically weak) password.
	// mankai_pi_rate_limit() is wired into 24 other endpoints but was absent here.
	// The nonce is no defence: for a logged-out visitor a WordPress nonce is
	// identical for every anonymous client and valid for hours.
	if ( function_exists( 'mankai_pi_rate_limit' ) && function_exists( 'mankai_pi_client_ip' ) ) {
		$gallery_pw_limited = mankai_pi_rate_limit(
			'gallery_pw',
			array( mankai_pi_client_ip(), 'g' . $gallery_id ),
			10,
			900
		);
		if ( is_wp_error( $gallery_pw_limited ) ) {
			$GLOBALS['mankai_portal_gallery_pw_error'] = __( 'Too many attempts. Please wait a few minutes and try again.', 'mankai-crm' );
			return;
		}
	}

	if ( ! function_exists( 'mankai_portal_get_gallery' ) ) {
		return;
	}

	$gallery = mankai_portal_get_gallery( $gallery_id );
	if ( ! $gallery ) {
		return;
	}

	// Ownership check - skip for valid public token holders.
	if ( ! $has_pub_token ) {
		$owner_id = (int) ( $gallery['client_user_id'] ?? 0 );
		if ( ( ! $owner_id || get_current_user_id() !== $owner_id ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
	} else {
		$meta_token = (string) get_post_meta( $gallery_id, 'mankai_gallery_public_token', true );
		if ( '' === $meta_token || ! hash_equals( $meta_token, $public_token ) ) {
			return;
		}
	}

	$stored_pw = trim( (string) ( $gallery['gallery_password'] ?? '' ) );

	if ( '' !== $stored_pw && mankai_portal_gallery_password_verify( $password, $stored_pw, $gallery_id ) ) {
		$stored_pw = trim( (string) get_post_meta( $gallery_id, 'mankai_gallery_password', true ) );
		mankai_portal_gallery_set_unlock_cookie( $gallery_id, $stored_pw );
	}

	// Redirect — public token holders stay on the public URL; logged-in clients return to the gallery.
	if ( $has_pub_token && function_exists( 'mankai_portal_gallery_get_public_url' ) ) {
		$redirect = mankai_portal_gallery_get_public_url( $gallery_id );
		if ( ! $redirect ) {
			$redirect = home_url();
		}
	} else {
		$redirect = function_exists( 'mankai_portal_get_view_gallery_url' )
			? mankai_portal_get_view_gallery_url( $gallery_id )
			: home_url( '/galleries/view/?gallery_id=' . $gallery_id );
	}

	wp_safe_redirect( $redirect );
	exit;
}

/**
 * Check whether a gallery is unlocked for the current visitor.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $stored_pw  The stored password from gallery meta.
 * @return bool
 */
function mankai_portal_gallery_is_unlocked( $gallery_id, $stored_pw ) {
	$stored_pw = trim( (string) $stored_pw );
	if ( '' === $stored_pw ) {
		return true;
	}
	if ( current_user_can( 'manage_options' ) ) {
		return true;
	}
	$gallery_id = absint( $gallery_id );
	$name       = 'mankai_gu_' . $gallery_id;
	$expected   = mankai_portal_gallery_unlock_cookie_hmac( $gallery_id, $stored_pw );
	return isset( $_COOKIE[ $name ] ) && is_string( $_COOKIE[ $name ] ) && hash_equals( $expected, sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) ) );
}

/**
 * The client's Galleries page: every gallery they may open, proofing and delivered (each opens on the
 * gallery page, with Download all and each photo's download once delivered), then any files staff
 * attached to a session before galleries (gallery-list-files.php).
 *
 * @return string  HTML wrapped with mankai_portal_wrap_portal().
 */
function mankai_portal_render_galleries_list_page() {
	if ( ! is_user_logged_in() ) {
		return '';
	}

	$user_id = get_current_user_id();
	$html    = '<div class="cp-gal-list-page">';

	// Page title.
	$html .= '<div class="cp-page-head">';
	$html .= '<h2 class="cp-section-title cp-page-title cp-gal-list-page__title">' . esc_html__( 'Galleries', 'mankai-crm' ) . '</h2>';
	$html .= '<p class="cp-muted cp-page-note">' . esc_html__( 'Your galleries. Open one to pick your favorites, or to download your photos once they are ready.', 'mankai-crm' ) . '</p>';
	$html .= '</div>';

	if ( ! function_exists( 'mankai_portal_list_galleries' ) ) {
		return mankai_portal_wrap_portal( $html . '<div class="cp-card"><p class="cp-muted">' . esc_html__( 'The gallery system is unavailable right now. Please try again later.', 'mankai-crm' ) . '</p></div></div>', 0, 'galleries' );
	}

	$galleries = mankai_portal_gal_list_galleries( $user_id );
	$files     = mankai_portal_gal_list_files_html( $user_id );

	if ( empty( $galleries ) ) {
		$html .= '' !== $files ? $files : mankai_portal_gal_list_empty_html();
		$html .= '</div>';
		return mankai_portal_wrap_portal( $html, 0, 'galleries' );
	}

	// A watermarked cover arrives with the mark in the file itself (galleries/watermark-serve.php): nothing is drawn over it here.
	$html .= '<ul class="cp-doc-hub-grid cp-gal-list" role="list">';

	foreach ( $galleries as $g ) {
		if ( ! $g ) {
			continue;
		}

		$html .= mankai_portal_gal_list_item_html( $g );
	}

	$html .= '</ul>';

	$html .= $files . '</div>';

	return mankai_portal_wrap_portal( $html, 0, 'galleries' );
}
