<?php
/**
 * Gallery expiry: setting a gallery's closing date, and keeping its reminders in step with it.
 *
 * - Delivery (mankai_portal_gallery_delivered, priority 5: before the other listeners; the delivered
 *   email, which doesn't read the date, has gone out by then): a gallery with no closing date gets the one its session's package
 *   promises, gallery_access_days counted from the delivery day. A date staff set wins while it
 *   is still ahead (one already past would close the gallery the moment it is delivered, so the
 *   package's replaces it), and so does staff choosing No expiry; a date that came from the
 *   package is worked out again when the gallery is delivered again. With no package date to
 *   give, a past date stays and the Access panel and the Deliver confirmation say so; a saved
 *   value that isn't a date and keeps the gallery closed always stays, for staff to replace.
 *   Nothing is set during proofing, and galleries delivered before this are left alone (Settings
 *   has an opt-in tool for them, expiry-backfill.php).
 * - Staff change the date in the gallery's Access panel: the date field saves with the panel
 *   (mankai_portal_gallery_save_expiry_field(), called from renderer.php), the +7 days, +30 days and
 *   No expiry pills over AJAX (mankai_gallery_set_expiry). With "Email the client" ticked, a change
 *   that gives the client more time sends the gallery_access_extended email.
 * - Any change of the date re-arms the gallery's reminders (expiry-cron.php).
 * - Once, on the first admin request after this update, dates saved in another format are
 *   rewritten as YYYY-MM-DD (mankai_portal_gallery_expiry_normalize_stored_dates()); values that
 *   aren't dates and days without a year stay as they are.
 *
 * The rule for when a gallery closes is expiry.php. Loaded from domain.php; loads the rest of the
 * feature.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/client-email.php';
require_once __DIR__ . '/expiry.php';
require_once __DIR__ . '/expiry-editor.php';
require_once __DIR__ . '/expiry-client.php';
require_once __DIR__ . '/expiry-cron.php';
require_once __DIR__ . '/expiry-backfill.php';

add_action( 'mankai_portal_gallery_delivered', 'mankai_portal_gallery_expiry_on_delivered', 5 );
add_action( 'added_post_meta', 'mankai_portal_gallery_expiry_rearm_reminders', 10, 3 );
add_action( 'updated_post_meta', 'mankai_portal_gallery_expiry_rearm_reminders', 10, 3 );
add_action( 'deleted_post_meta', 'mankai_portal_gallery_expiry_rearm_reminders', 10, 3 );
add_action( 'wp_ajax_mankai_gallery_set_expiry', 'mankai_portal_ajax_gallery_set_expiry' );
add_action( 'admin_init', 'mankai_portal_gallery_expiry_normalize_stored_dates' );

/**
 * Once: closing dates saved in another format ("10/28/2026") are rewritten as YYYY-MM-DD, so the
 * reminder query (a DATE comparison) and the Access panel's date field read them too. Left as
 * they are: a value that isn't a date (staff see it in the Access panel and set a new one), and
 * a day without its year, which goes on meaning that day this year, as it always did.
 *
 * @return void
 */
function mankai_portal_gallery_expiry_normalize_stored_dates() {
	if ( get_option( 'mankai_portal_gallery_expiry_dates_normalized' ) || ! defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ) {
		return;
	}
	$ids = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_GALLERY_CPT,
			'post_status'    => 'any',
			'posts_per_page' => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- once, IDs only.
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- runs once.
				array(
					'key'     => 'mankai_expiry_date',
					'value'   => '',
					'compare' => '!=',
				),
			),
		)
	);
	if ( $ids && function_exists( 'update_meta_cache' ) ) {
		update_meta_cache( 'post', $ids );
	}
	foreach ( $ids as $gallery_id ) {
		$raw   = (string) get_post_meta( (int) $gallery_id, 'mankai_expiry_date', true );
		$date  = mankai_portal_gallery_expiry_sanitize_date( $raw );
		$parts = date_parse( $raw );
		if ( '' !== $date && $date !== $raw && false !== $parts['year'] ) {
			update_post_meta( (int) $gallery_id, 'mankai_expiry_date', $date );
		}
	}
	update_option( 'mankai_portal_gallery_expiry_dates_normalized', 1 );
}

/**
 * Where a gallery's closing date came from: 'package', 'staff', 'none' (staff chose No expiry),
 * or '' (nothing recorded: a date saved before this counts as one staff set).
 *
 * @param int $gallery_id Gallery post ID.
 * @return string
 */
function mankai_portal_gallery_expiry_source( $gallery_id ) {
	return sanitize_key( (string) get_post_meta( absint( $gallery_id ), '_mankai_gallery_expiry_source', true ) );
}

/**
 * Save a gallery's closing date and where it came from.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $date       YYYY-MM-DD, or '' for no expiry.
 * @param string $source     package | staff | none.
 * @return array{old:string,new:string} The value saved before (as it was, so a value that isn't a
 *                                      date shows as one) and the date after ('' = no expiry).
 */
function mankai_portal_gallery_write_expiry( $gallery_id, $date, $source ) {
	$gallery_id = absint( $gallery_id );
	$old        = trim( (string) get_post_meta( $gallery_id, 'mankai_expiry_date', true ) );
	$new        = mankai_portal_gallery_expiry_sanitize_date( $date );
	update_post_meta( $gallery_id, 'mankai_expiry_date', $new );
	update_post_meta( $gallery_id, '_mankai_gallery_expiry_source', sanitize_key( (string) $source ) );
	return array(
		'old' => $old,
		'new' => $new,
	);
}

/**
 * How many days the gallery's session package keeps a delivered gallery open (0 = no limit, or
 * no session).
 *
 * @param int $gallery_id Gallery post ID.
 * @return int
 */
function mankai_portal_gallery_package_access_days( $gallery_id ) {
	$session_id = absint( get_post_meta( absint( $gallery_id ), 'mankai_session_id', true ) );
	if ( ! $session_id || ! function_exists( 'mankai_portal_session_package' ) ) {
		return 0;
	}
	$package = mankai_portal_session_package( $session_id );
	return absint( $package['gallery_access_days'] ?? 0 );
}

/**
 * The closing date the gallery's package gives it: the day it was delivered (the site's date,
 * as delivered_at is stored) plus the package's gallery access days.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $from       Day to count from (YYYY-MM-DD); '' for the delivery day, else today.
 * @return string YYYY-MM-DD, or '' when the package sets no limit.
 */
function mankai_portal_gallery_package_expiry_date( $gallery_id, $from = '' ) {
	$days = mankai_portal_gallery_package_access_days( $gallery_id );
	if ( $days < 1 ) {
		return '';
	}
	$from = mankai_portal_gallery_expiry_sanitize_date( $from );
	if ( '' === $from ) {
		$from = mankai_portal_gallery_expiry_sanitize_date( substr( (string) get_post_meta( absint( $gallery_id ), 'mankai_delivered_at', true ), 0, 10 ) );
	}
	if ( '' === $from ) {
		$from = mankai_portal_gallery_expiry_today();
	}
	return mankai_portal_gallery_expiry_add_days( $from, $days );
}

/**
 * On delivery: give the gallery its package's closing date, unless staff chose No expiry or set a
 * date that is still ahead. A saved value that isn't a date and keeps the gallery closed is left
 * for staff to see and replace (the Access panel and the Deliver confirmation say so).
 *
 * @param int $gallery_id Gallery post ID.
 * @return void
 */
function mankai_portal_gallery_expiry_on_delivered( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	$source     = mankai_portal_gallery_expiry_source( $gallery_id );
	$saved      = get_post_meta( $gallery_id, 'mankai_expiry_date', true );
	$current    = mankai_portal_gallery_expiry_sanitize_date( $saved );
	$staff_date = '' !== $current && 'package' !== $source && ! mankai_portal_gallery_is_expired( $gallery_id );
	if ( ! $gallery_id || 'none' === $source || $staff_date || mankai_portal_gallery_expiry_unreadable_is_closed( $saved ) ) {
		return;
	}
	$date = mankai_portal_gallery_package_expiry_date( $gallery_id );
	if ( '' !== $date ) {
		mankai_portal_gallery_write_expiry( $gallery_id, $date, 'package' );
	}
}

/**
 * A gallery's new closing date forgets the reminders sent for the old one.
 *
 * @param int|array<int> $meta_id   Meta row ID (IDs when deleted).
 * @param int            $object_id Post ID.
 * @param string         $meta_key  Meta key.
 * @return void
 */
function mankai_portal_gallery_expiry_rearm_reminders( $meta_id, $object_id, $meta_key ) {
	unset( $meta_id );
	if ( 'mankai_expiry_date' !== $meta_key || ! defined( 'MANKAI_PORTAL_GALLERY_CPT' ) || MANKAI_PORTAL_GALLERY_CPT !== get_post_type( $object_id ) ) {
		return;
	}
	delete_post_meta( $object_id, '_mankai_gallery_expiry_reminders' );
}

/**
 * Whether changing the closing date gives the client more time: a later date, or no date at all,
 * where there was one; any change of a saved value that isn't a date and kept the gallery closed.
 *
 * @param string $before Value saved before ('' = none).
 * @param string $after  Date after ('' = none).
 * @return bool
 */
function mankai_portal_gallery_expiry_extends( $before, $after ) {
	if ( mankai_portal_gallery_expiry_unreadable_is_closed( $before ) ) {
		return true;
	}
	$before = mankai_portal_gallery_expiry_sanitize_date( $before );
	$after  = mankai_portal_gallery_expiry_sanitize_date( $after );
	return '' !== $before && ( '' === $after || $after > $before );
}

/**
 * The Access panel's date field, saved with the panel (renderer.php). A value that isn't a real
 * date, or an unchanged one, leaves the stored date alone.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $raw        The editor form, unslashed.
 * @return bool Whether the date changed.
 */
function mankai_portal_gallery_save_expiry_field( $gallery_id, array $raw ) {
	if ( ! array_key_exists( 'expiry_date', $raw ) ) {
		return false;
	}
	$gallery_id = absint( $gallery_id );
	$posted     = is_scalar( $raw['expiry_date'] ) ? trim( (string) $raw['expiry_date'] ) : '';
	$date       = mankai_portal_gallery_expiry_posted_date( $posted );
	$old        = mankai_portal_gallery_expiry_sanitize_date( get_post_meta( $gallery_id, 'mankai_expiry_date', true ) );
	if ( ( '' !== $posted && '' === $date ) || $date === $old ) {
		return false;
	}
	$change = mankai_portal_gallery_write_expiry( $gallery_id, $date, '' === $date ? 'none' : 'staff' );
	if ( ! empty( $raw['expiry_notify'] ) && mankai_portal_gallery_expiry_extends( $change['old'], $change['new'] ) ) {
		mankai_portal_gallery_send_access_extended( $gallery_id, function_exists( 'mankai_gallery_send_note_clean' ) ? mankai_gallery_send_note_clean( $raw['expiry_note'] ?? '' ) : '' ); // With the note typed under Email the client.
	}
	return true;
}

/**
 * The closing date a staff action asks for.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $op         extend ($days more, from the current date while the gallery is open,
 *                           else from today), clear (No expiry) or set ($date).
 * @param int    $days       Days to extend by, 1 to 366.
 * @param string $date       Date for set (YYYY-MM-DD).
 * @return string|null The new date ('' = no expiry), or null when the request isn't valid.
 */
function mankai_portal_gallery_expiry_target( $gallery_id, $op, $days, $date ) {
	if ( 'clear' === $op ) {
		return '';
	}
	if ( 'set' === $op ) {
		$date = mankai_portal_gallery_expiry_posted_date( $date );
		return '' === $date ? null : $date;
	}
	$days = (int) $days;
	if ( 'extend' !== $op || $days < 1 || $days > 366 ) {
		return null;
	}
	$today   = mankai_portal_gallery_expiry_today();
	$current = mankai_portal_gallery_expiry_sanitize_date( get_post_meta( absint( $gallery_id ), 'mankai_expiry_date', true ) );
	return mankai_portal_gallery_expiry_add_days( ( '' !== $current && $current >= $today ) ? $current : $today, $days );
}

/**
 * AJAX (staff): change a gallery's closing date from its Access panel pills.
 *
 * Posts nonce (mankai_gallery_expiry), gallery_id, op (extend|clear|set), days, date, notify.
 *
 * @return void Sends JSON.
 */
function mankai_portal_ajax_gallery_set_expiry() {
	check_ajax_referer( 'mankai_gallery_expiry', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to change this gallery.', 'mankai-crm' ) ), 403 );
	}
	$gallery_id = absint( wp_unslash( $_POST['gallery_id'] ?? 0 ) );
	if ( ! $gallery_id || ! function_exists( 'mankai_portal_get_gallery' ) || ! mankai_portal_get_gallery( $gallery_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Gallery not found.', 'mankai-crm' ) ), 404 );
	}
	$date = mankai_portal_gallery_expiry_target(
		$gallery_id,
		sanitize_key( wp_unslash( $_POST['op'] ?? '' ) ),
		absint( wp_unslash( $_POST['days'] ?? 0 ) ),
		sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) )
	);
	if ( null === $date ) {
		wp_send_json_error( array( 'message' => __( 'Choose a real date.', 'mankai-crm' ) ), 400 );
	}
	$change  = mankai_portal_gallery_write_expiry( $gallery_id, $date, '' === $date ? 'none' : 'staff' );
	$note    = function_exists( 'mankai_gallery_send_note_from_request' ) ? mankai_gallery_send_note_from_request() : ''; // For the top of the email (send-note.php).
	$emailed = ! empty( $_POST['notify'] ) && mankai_portal_gallery_expiry_extends( $change['old'], $change['new'] ) && mankai_portal_gallery_send_access_extended( $gallery_id, $note );
	wp_send_json_success( mankai_portal_gallery_expiry_state_payload( $gallery_id, $emailed ) );
}

/**
 * What the gallery's expiry emails know about it: what every email to its client knows
 * (client-email.php), and its closing date in words.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array<string,mixed> Email event context; empty when the gallery has no client with an email.
 */
function mankai_portal_gallery_expiry_email_context( $gallery_id ) {
	$context = mankai_portal_gallery_client_email_context( $gallery_id );
	if ( ! $context ) {
		return array();
	}
	$date                   = mankai_portal_gallery_expiry_sanitize_date( get_post_meta( absint( $gallery_id ), 'mankai_expiry_date', true ) );
	$context['expiry_date'] = '' !== $date ? mankai_portal_gallery_expiry_label( $date, true ) : __( 'No end date', 'mankai-crm' );
	return $context;
}

/**
 * Email the client that they have more time with their gallery (gallery_access_extended), with the
 * photographer's note when the Access panel was given one, and keep that it went out
 * (send-note.php).
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $note       A note for the top of the email, already cleaned; '' for none.
 * @return bool Whether the email went out.
 */
function mankai_portal_gallery_send_access_extended( $gallery_id, $note = '' ) {
	$context = mankai_portal_gallery_expiry_email_context( $gallery_id );
	if ( ! $context || ! function_exists( 'mankai_portal_email_events_send_event' ) ) {
		return false;
	}
	if ( '' !== (string) $note ) {
		$context['studio_note'] = (string) $note; // Shown near the top of the email (src/features/email-layout/note.php).
	}
	$result = mankai_portal_email_events_send_event( 'gallery_access_extended', $context );
	return ! empty( $result['ok'] );
}
