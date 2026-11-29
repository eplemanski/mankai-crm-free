<?php
/**
 * Shared person avatar — same initials + palette as Messages.
 *
 * Custom uploaded photos overlay the initials. Gravatar / mystery-person
 * silhouettes are never used as a fallback.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Custom uploaded profile photo only (never Gravatar).
 *
 * @param int $user_id WP user ID.
 * @return string URL or ''.
 */
function mankai_ui_person_photo_url( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id || ! function_exists( 'mankai_portal_get_user_profile_picture_url' ) ) {
		return '';
	}
	return (string) mankai_portal_get_user_profile_picture_url( $user_id );
}

/**
 * Initials circle. Deterministic palette from the seed so the same person
 * keeps the same colour everywhere.
 *
 * @param string $name      Display name ('' renders a neutral mark).
 * @param string $seed      Stable seed (defaults to the name).
 * @param string $size      '' (default 34px) | 'sm' | 'lg' | 'xl'.
 * @param string $extra     Extra class names.
 * @param string $photo_url Optional custom photo URL; initials stay as the fallback.
 * @return string
 */
function mankai_ui_person_avatar_html( $name, $seed = '', $size = '', $extra = '', $photo_url = '' ) {
	return mankai_ui_person_avatar_html_from_parts( mankai_ui_person_avatar_parts( $name, $seed, $size, $photo_url ), $extra );
}

/**
 * The initials circle's markup from the parts mankai_ui_person_avatar_parts() works out.
 *
 * @param array{initials:string,palette:int,size:string,photo:string} $parts Its initials, palette slot, size and photo.
 * @param string                                                      $extra Extra class names.
 * @return string
 */
function mankai_ui_person_avatar_html_from_parts( array $parts, $extra = '' ) {
	$classes = array( 'cp-conv-av', 'cp-conv-av--p' . $parts['palette'] );
	if ( '' !== $parts['size'] ) {
		$classes[] = 'cp-conv-av--' . $parts['size'];
	}
	if ( '' !== trim( (string) $extra ) ) {
		$classes[] = trim( (string) $extra );
	}

	$esc_h = function_exists( 'esc_html' ) ? 'esc_html' : static function ( $s ) {
		return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
	};
	$esc_a = function_exists( 'esc_attr' ) ? 'esc_attr' : static function ( $s ) {
		return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
	};

	$inner = '<span class="cp-conv-av__txt">' . $esc_h( $parts['initials'] ) . '</span>';
	$photo = $parts['photo'];
	if ( '' !== $photo ) {
		$safe = function_exists( 'esc_url' ) ? esc_url( $photo ) : htmlspecialchars( $photo, ENT_QUOTES, 'UTF-8' );
		if ( '' !== $safe ) {
			$inner .= '<img class="cp-conv-av__img" src="' . $safe . '" alt="" />';
		}
	}

	return '<span class="' . $esc_a( implode( ' ', $classes ) ) . '" aria-hidden="true">' . $inner . '</span>';
}

/**
 * What an avatar is drawn from: its initials, its palette slot, its size and its photo. The markup above and the
 * browser-drawn pages (src/app/) both draw from it.
 *
 * @param string $name      Display name ('' gives the neutral mark).
 * @param string $seed      Stable seed (defaults to the name).
 * @param string $size      '' | 'sm' | 'lg' | 'xl'; anything else is ''.
 * @param string $photo_url Optional custom photo URL.
 * @return array{initials:string,palette:int,size:string,photo:string}
 */
function mankai_ui_person_avatar_parts( $name, $seed = '', $size = '', $photo_url = '' ) {
	$name = trim( (string) $name );
	$seed = '' !== trim( (string) $seed ) ? trim( (string) $seed ) : $name;

	$initials = '';
	if ( '' !== $name ) {
		$words = preg_split( '/\s+/u', $name );
		$words = is_array( $words ) ? $words : array();
		$first = isset( $words[0] ) ? (string) $words[0] : '';
		$last  = count( $words ) > 1 ? (string) $words[ count( $words ) - 1 ] : '';
		if ( function_exists( 'mb_substr' ) ) {
			$initials = mb_substr( $first, 0, 1, 'UTF-8' ) . ( '' !== $last ? mb_substr( $last, 0, 1, 'UTF-8' ) : '' );
			$initials = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $initials, 'UTF-8' ) : strtoupper( $initials );
		} else {
			$initials = strtoupper( substr( $first, 0, 1 ) . ( '' !== $last ? substr( $last, 0, 1 ) : '' ) );
		}
	}
	if ( '' === $initials ) {
		$initials = '•';
	}

	return array(
		'initials' => $initials,
		'palette'  => absint( crc32( strtolower( $seed ) ) % 8 ),
		'size'     => in_array( $size, array( 'sm', 'lg', 'xl' ), true ) ? (string) $size : '',
		'photo'    => trim( (string) $photo_url ),
	);
}

/**
 * The parts of a WP user's avatar, or a name-only lead's when $user_id is 0, as mankai_ui_person_avatar() draws it.
 *
 * @param int    $user_id WP user ID (0 = name-only).
 * @param string $name    Display name (resolved from the user when empty).
 * @param string $size    '' | 'sm' | 'lg' | 'xl'.
 * @return array{initials:string,palette:int,size:string,photo:string}
 */
function mankai_ui_person_avatar_user_parts( $user_id = 0, $name = '', $size = '' ) {
	list( $name, $seed ) = mankai_ui_person_avatar_name_seed( $user_id, $name );
	return mankai_ui_person_avatar_parts( $name, $seed, $size, mankai_ui_person_photo_url( $user_id ) );
}

/**
 * The name and seed a user's avatar is drawn with: the given name, else their first and last name, else their
 * display name; the seed carries the user ID so two people with one name keep their own colours.
 *
 * @param int    $user_id WP user ID (0 = name-only).
 * @param string $name    Display name, or '' to read it.
 * @return array{0:string,1:string} Name, seed.
 */
function mankai_ui_person_avatar_name_seed( $user_id, $name ) {
	$user_id = absint( $user_id );
	$name    = trim( (string) $name );
	if ( '' === $name && $user_id && function_exists( 'get_userdata' ) ) {
		$user = get_userdata( $user_id );
		if ( $user ) {
			$name = mankai_i18n_full_name( (string) $user->first_name, (string) $user->last_name );
			if ( '' === $name ) {
				$name = (string) $user->display_name;
			}
		}
	}
	return array( $name, $name . ( $user_id ? '#' . $user_id : '' ) );
}

/**
 * Avatar for a WP user, or a name-only lead when $user_id is 0.
 *
 * @param int    $user_id WP user ID (0 = name-only).
 * @param string $name    Display name (resolved from the user when empty).
 * @param string $size    '' | 'sm' | 'lg' | 'xl'.
 * @param string $extra   Extra class names.
 * @return string
 */
function mankai_ui_person_avatar( $user_id = 0, $name = '', $size = '', $extra = '' ) {
	list( $name, $seed ) = mankai_ui_person_avatar_name_seed( $user_id, $name );
	return mankai_ui_person_avatar_html( $name, $seed, $size, $extra, mankai_ui_person_photo_url( $user_id ) );
}

/**
 * Enqueue the shared avatar stylesheet (mobile / portal; desktop staff-core already includes it).
 *
 * @param string[] $deps Style handles.
 * @return void
 */
function mankai_ui_person_avatar_enqueue_style( $deps = array() ) {
	if ( ! function_exists( 'wp_enqueue_style' ) || ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return;
	}
	if ( function_exists( 'wp_style_is' ) && wp_style_is( 'mankai-person-avatar', 'enqueued' ) ) {
		return;
	}
	$rel = 'assets/css/components/person-avatar.css';
	$url = function_exists( 'plugins_url' ) ? plugins_url( $rel, MANKAI_PORTAL_FILE ) : '/' . $rel;
	$ver = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '1';
	if ( defined( 'MANKAI_PORTAL_DIR' ) ) {
		$path = rtrim( (string) MANKAI_PORTAL_DIR, '/\\' ) . '/' . $rel;
		if ( is_readable( $path ) ) {
			$ver .= '.' . (string) filemtime( $path );
		}
	}
	wp_enqueue_style( 'mankai-person-avatar', $url, is_array( $deps ) ? $deps : array(), $ver );
}
