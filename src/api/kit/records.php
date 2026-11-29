<?php
/**
 * The add-on kit: small things every add-on needs from Mankai (docs/api/kit.md lists them all): a lock, dates and
 * names written as a client reads them, the private-file mark, a record check, and the names Mankai's data is kept
 * under.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Take a lock, so only one request does something at a time.
 *
 * @param string $key Lock name, the add-on's own.
 * @param int    $ttl Seconds after which a lock nobody let go of may be taken.
 * @return bool True only for the request that now holds it; true too where Mankai has no locks.
 */
function mankai_api_lock( $key, $ttl = 30 ) {
	return function_exists( 'mankai_portal_lock_acquire' ) ? (bool) mankai_portal_lock_acquire( (string) $key, (int) $ttl ) : true;
}

/**
 * Let go of a lock taken with mankai_api_lock().
 *
 * @param string $key Lock name.
 * @return void
 */
function mankai_api_unlock( $key ) {
	if ( function_exists( 'mankai_portal_lock_release' ) ) {
		mankai_portal_lock_release( (string) $key );
	}
}

/**
 * Whether Mankai's locks are there (without them, mankai_api_lock() always says yes).
 *
 * @return bool
 */
function mankai_api_locks_ready() {
	return function_exists( 'mankai_portal_lock_acquire' );
}

/**
 * A moment written as a client reads it, in the language in force.
 *
 * @param string   $kind      `long`, `short`, `month_name` and the other kinds Mankai writes.
 * @param int|null $timestamp Unix time; now when null.
 * @return string
 */
function mankai_api_date( $kind = 'long', $timestamp = null ) {
	if ( function_exists( 'mankai_portal_client_date' ) ) {
		return (string) mankai_portal_client_date( (string) $kind, $timestamp );
	}
	return (string) wp_date( get_option( 'date_format' ), null === $timestamp ? time() : (int) $timestamp );
}

/**
 * A wall-clock moment (the site's local time held as if it were UTC) written as a client reads it.
 *
 * @param string   $kind      As mankai_api_date().
 * @param int|null $timestamp The wall clock read as UTC; now when null.
 * @return string
 */
function mankai_api_date_wall( $kind = 'long', $timestamp = null ) {
	if ( function_exists( 'mankai_portal_client_date_wall' ) ) {
		return (string) mankai_portal_client_date_wall( (string) $kind, $timestamp );
	}
	return (string) gmdate( get_option( 'date_format' ), null === $timestamp ? time() : (int) $timestamp );
}

/**
 * A person's full name in the order their language writes it.
 *
 * @param string $first First name.
 * @param string $last  Last name.
 * @return string
 */
function mankai_api_full_name( $first, $last ) {
	if ( function_exists( 'mankai_i18n_full_name' ) ) {
		return (string) mankai_i18n_full_name( (string) $first, (string) $last );
	}
	return trim( (string) $first . ' ' . (string) $last );
}

/**
 * Whether a Media Library file is a client's private file. Those are never shown or sent outside the client's own
 * pages.
 *
 * @param int $attachment Attachment id.
 * @return bool
 */
function mankai_api_media_is_private( $attachment ) {
	return function_exists( 'mankai_private_media_is_private' ) && (bool) mankai_private_media_is_private( (int) $attachment );
}

/**
 * Whether a staff member may open a record (a gallery, a session, an invoice, a project).
 *
 * @param int $user_id   The person.
 * @param int $record_id The record's post id.
 * @return bool
 */
function mankai_api_user_can_open( $user_id, $record_id ) {
	if ( function_exists( 'mankai_portal_user_can_staff_access_entity' ) ) {
		return (bool) mankai_portal_user_can_staff_access_entity( (int) $user_id, (int) $record_id );
	}
	return (int) $user_id > 0 && (int) $record_id > 0 && user_can( (int) $user_id, 'manage_options' );
}

/**
 * The post type client galleries are kept as.
 *
 * @return string
 */
function mankai_api_gallery_post_type() {
	return defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? (string) MANKAI_PORTAL_GALLERY_CPT : 'mankai_gallery';
}
