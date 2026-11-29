<?php
/**
 * A session keeps its session type's details from the moment it gets that type.
 *
 * The type's package, prices and client notes (what's included, included
 * images, extra-photo pricing, add-ons and their prices, the base length,
 * payment terms, delivery and gallery-access days, location, what to expect,
 * how to prepare, the cancellation policy, ...) are copied onto the session
 * when it is booked or when staff switch it to another type. Editing the type
 * afterwards changes new bookings and the booking page, never sessions already
 * booked; staff change one session's copy from its Session details panel.
 *
 * Left to follow the type on purpose: its name, colour and cover photo, the
 * contract and questionnaire switches, and the calendar rules (buffers, slots).
 *
 * Readers use mankai_portal_session_type_row() (the type row with the session's
 * copy laid over it) or mankai_portal_session_package() (just the copy).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_SESSION_PACKAGE_META' ) ) {
	define( 'MANKAI_PORTAL_SESSION_PACKAGE_META', '_mankai_session_package' );
}

// Moving a session to a new date or time, the check that no save puts it on top of another one, staff forms
// opened before a change, the client self-service rules a session keeps from its type, and WordPress's own
// session editor retired.
require_once __DIR__ . '/reschedule.php';
require_once __DIR__ . '/schedule-guard.php';
require_once __DIR__ . '/stale-forms.php';
require_once __DIR__ . '/self-service-rules.php';
require_once __DIR__ . '/classic-editor-guard.php';

/**
 * The session type fields a session keeps as booked.
 *
 * @return array<string,string> Field => kind (text|int|bool|list).
 */
function mankai_portal_session_package_fields() {
	return array(
		'tagline'                => 'text',
		'description'            => 'text',
		'deliverables_included'  => 'text',
		'included_images'        => 'int',
		'upsell'                 => 'list',
		'turnaround_days'        => 'int',
		'gallery_access_days'    => 'int',
		'print_ordering_enabled' => 'bool',
		'location_type'          => 'text',
		'location_notes'         => 'text',
		'what_to_expect'         => 'text',
		'preparation_notes'      => 'text',
		'cancellation_policy'    => 'text',
		'add_ons'                => 'text',
		'addon_items'            => 'list',
		'default_duration'       => 'int',
		'billing_mode'           => 'text',
		'milestones'             => 'list',
		'deposit_at_booking'     => 'text',
		'booking_payment_mode'   => 'text',
		'retainer_amount'        => 'text',
		'self_service'           => 'list',
	);
}

/**
 * A session's copy of a type row: only the kept fields, typed.
 *
 * @param array<string,mixed> $type Session type row.
 * @return array<string,mixed>
 */
function mankai_portal_session_package_from_type( array $type ) {
	$out = array();
	foreach ( mankai_portal_session_package_fields() as $field => $kind ) {
		if ( 'included_images' === $field ) {
			// The type editor's count, tolerant of the legacy keys it replaced.
			$out[ $field ] = function_exists( 'mankai_portal_session_type_included_images' )
				? (int) mankai_portal_session_type_included_images( $type )
				: absint( $type['included_images'] ?? 0 );
			continue;
		}
		$out[ $field ] = mankai_portal_session_package_value( $kind, $type[ $field ] ?? '' );
	}
	return $out;
}

/**
 * One kept value, typed.
 *
 * @param string $kind  text|int|bool|list.
 * @param mixed  $value Raw value.
 * @return string|int|array<mixed>
 */
function mankai_portal_session_package_value( $kind, $value ) {
	if ( 'list' === $kind ) {
		return is_array( $value ) ? $value : array();
	}
	if ( 'int' === $kind ) {
		return absint( $value );
	}
	if ( 'bool' === $kind ) {
		return empty( $value ) ? 0 : 1;
	}
	return is_scalar( $value ) ? (string) $value : '';
}

/**
 * Copy the session's type onto the session.
 *
 * Nothing happens when the session already holds a copy of this same type,
 * unless $force: a booking or a switch to another type always copies.
 *
 * @param int  $session_id Session post ID.
 * @param bool $force      Replace an existing copy.
 * @return bool Whether a copy was written.
 */
function mankai_portal_session_lock_package( $session_id, $force = false ) {
	$session_id = absint( $session_id );
	$type_key   = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) );
	if ( $session_id < 1 || '' === $type_key ) {
		return false;
	}
	$held     = get_post_meta( $session_id, MANKAI_PORTAL_SESSION_PACKAGE_META, true );
	$held_key = is_array( $held ) ? (string) ( $held['type_key'] ?? '' ) : '';
	if ( ! $force && $held_key === $type_key ) {
		return false;
	}
	$type    = function_exists( 'mankai_portal_get_session_type_by_key' ) ? mankai_portal_get_session_type_by_key( $type_key ) : null;
	$package = is_array( $type ) ? mankai_portal_session_package_from_type( $type ) : array( 'type_missing' => 1 );

	$package['type_key']  = $type_key;
	$package['locked_at'] = time();
	// update_post_meta() unslashes what it stores: slash first so typed backslashes survive.
	update_post_meta( $session_id, MANKAI_PORTAL_SESSION_PACKAGE_META, wp_slash( $package ) );
	return true;
}

/**
 * The session's kept copy of its type.
 *
 * A session booked before copies existed, and not yet reached by the one-time
 * copy (mankai_portal_maybe_lock_existing_session_packages()), reads its live type,
 * and so does a field added to the copy after the session's copy was made.
 *
 * @param int $session_id Session post ID.
 * @return array<string,mixed> Kept fields plus type_key; empty without a type.
 */
function mankai_portal_session_package( $session_id ) {
	$session_id = absint( $session_id );
	$type_key   = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) );
	if ( '' === $type_key ) {
		return array();
	}
	$held     = get_post_meta( $session_id, MANKAI_PORTAL_SESSION_PACKAGE_META, true );
	$held_key = is_array( $held ) ? (string) ( $held['type_key'] ?? '' ) : '';
	$type     = function_exists( 'mankai_portal_get_session_type_by_key' ) ? mankai_portal_get_session_type_by_key( $type_key ) : null;
	$live     = is_array( $type ) ? mankai_portal_session_package_from_type( $type ) : array();
	if ( $held_key !== $type_key || ! empty( $held['type_missing'] ) ) {
		return array( 'type_key' => $type_key ) + $live;
	}
	$out = array( 'type_key' => $type_key );
	foreach ( mankai_portal_session_package_fields() as $field => $kind ) {
		if ( array_key_exists( $field, $held ) ) {
			$out[ $field ] = mankai_portal_session_package_value( $kind, $held[ $field ] );
		} elseif ( array_key_exists( $field, $live ) ) {
			$out[ $field ] = $live[ $field ];
		}
	}
	if ( '' !== (string) ( $held['photos_due'] ?? '' ) ) {
		$out['photos_due'] = (string) $held['photos_due'];
	}
	return $out;
}

/**
 * The session's type row with the session's kept copy laid over it: what a
 * screen showing an existing session reads instead of the live type.
 *
 * @param int $session_id Session post ID.
 * @return array<string,mixed> Empty when the session has no type, or when its
 *                             type is gone and the session holds no copy.
 */
function mankai_portal_session_type_row( $session_id ) {
	$package = mankai_portal_session_package( $session_id );
	if ( count( $package ) < 2 ) {
		return array();
	}
	$live = function_exists( 'mankai_portal_get_session_type_by_key' ) ? mankai_portal_get_session_type_by_key( $package['type_key'] ) : null;
	$type = is_array( $live ) ? $live : array( 'key' => $package['type_key'] );
	foreach ( array_keys( mankai_portal_session_package_fields() ) as $field ) {
		if ( array_key_exists( $field, $package ) ) {
			$type[ $field ] = $package[ $field ];
		}
	}
	$type['addon_items'] = mankai_portal_session_addon_items_with_new( (array) ( $type['addon_items'] ?? array() ), is_array( $live ) ? (array) ( $live['addon_items'] ?? array() ) : array() );
	// Every legacy spelling of the photo count says the kept one.
	$type['preset_included_images'] = $type['included_images'] ?? 0;
	$type['max_gallery_images']     = $type['included_images'] ?? 0;
	return $type;
}

/**
 * The session's kept add-ons, plus any the type gained since: those were never
 * part of what the session was booked with, so staff can still add them.
 *
 * @param array<int,mixed> $kept Add-on rows the session holds.
 * @param array<int,mixed> $live The type's add-on rows now.
 * @return array<int,mixed>
 */
function mankai_portal_session_addon_items_with_new( array $kept, array $live ) {
	$ids = array();
	foreach ( $kept as $row ) {
		if ( is_array( $row ) && ! empty( $row['id'] ) ) {
			$ids[ sanitize_key( (string) $row['id'] ) ] = true;
		}
	}
	foreach ( $live as $row ) {
		if ( is_array( $row ) && ! empty( $row['id'] ) && ! isset( $ids[ sanitize_key( (string) $row['id'] ) ] ) ) {
			$kept[] = $row;
		}
	}
	return $kept;
}

/**
 * A new type on a session (a booking, or staff switching the type) brings that
 * type's details with it.
 *
 * @param int    $meta_id    Meta row ID.
 * @param int    $object_id  Post ID.
 * @param string $meta_key   Meta key.
 * @return void
 */
function mankai_portal_session_package_on_type_set( $meta_id, $object_id, $meta_key ) {
	if ( 'mankai_session_type' !== $meta_key || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $object_id ) ) {
		return;
	}
	mankai_portal_session_lock_package( $object_id, true );
	do_action( 'mankai_portal_session_type_set', (int) $object_id ); // Every path that gives a session a type; the add-on checklists copy its to-do list.
}
add_action( 'added_post_meta', 'mankai_portal_session_package_on_type_set', 10, 3 );
add_action( 'updated_post_meta', 'mankai_portal_session_package_on_type_set', 10, 3 );

/**
 * A session restored from the trash after the one-time copy ran (which skips
 * the trash) gets its copy then; one that already holds a copy keeps it.
 *
 * @param int $post_id Post ID.
 * @return void
 */
function mankai_portal_session_package_on_untrash( $post_id ) {
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $post_id ) ) {
		mankai_portal_session_lock_package( $post_id );
	}
}
add_action( 'untrashed_post', 'mankai_portal_session_package_on_untrash' );

/**
 * One-time copy for sessions booked before copies existed: 200 per admin page
 * load until none are left, then never again.
 *
 * @return void
 */
function mankai_portal_maybe_lock_existing_session_packages() {
	if ( '1' === (string) get_option( 'mankai_portal_session_packages_locked', '' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$ids = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_SESSION_CPT,
			'post_status'    => 'any',
			'posts_per_page' => 200,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one-time copy, 200 rows per admin load.
				array(
					'key'     => 'mankai_session_type',
					'compare' => 'EXISTS',
				),
				array(
					'key'     => MANKAI_PORTAL_SESSION_PACKAGE_META,
					'compare' => 'NOT EXISTS',
				),
			),
		)
	);
	foreach ( $ids as $id ) {
		if ( ! mankai_portal_session_lock_package( $id ) ) {
			// No type key to copy: mark it so the query stops finding it.
			update_post_meta( $id, MANKAI_PORTAL_SESSION_PACKAGE_META, array( 'type_missing' => 1 ) );
		}
	}
	if ( count( $ids ) < 200 ) {
		update_option( 'mankai_portal_session_packages_locked', '1', false );
	}
}
add_action( 'admin_init', 'mankai_portal_maybe_lock_existing_session_packages', 14 );
