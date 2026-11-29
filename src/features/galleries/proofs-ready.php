<?php
/**
 * "Your photos are ready to pick": the email a client gets when their proofing gallery is
 * published.
 *
 * Publishing (mankai_portal_gallery_published, priority 25) sends gallery_proofs_ready once: only
 * while the gallery is in its picking phase (published and asking for picks,
 * mankai_portal_gallery_in_picking_phase()), before the client has sent their picks and before it
 * was ever delivered, when it has a client with an email address and at least one photo, and
 * was never emailed before. `_mankai_proofs_ready_sent_at` is written only after a send that worked,
 * so publishing the gallery again sends nothing new, while a publish that couldn't send (no
 * photos yet, the email off, a mail error) sends on the next one.
 *
 * Galleries that were published before this email existed count as told: once, on the first
 * admin request after the update, each gets `_mankai_proofs_ready_sent_at` = 'legacy'
 * (mankai_gallery_proofs_ready_mark_legacy()), so switching one off and on doesn't email a client
 * about photos they have had for months.
 *
 * The gallery editor says so under the Published switch ("Publishing emails Priya that their
 * photos are ready to pick"), then when it was emailed, with a Resend email pill (AJAX
 * mankai_gallery_proofs_ready_resend, nonce + staff); a gallery published before gets an "Email
 * Priya" pill instead. Publishing and the pill both ask first, in a dialog that takes a note from
 * the photographer for the top of the email (publish-confirm.php, send-note.php).
 * assets/js/gallery-proofs-ready.js keeps that line up to date (mankai_gallery_proofs_ready_status).
 *
 * Workflows list the email under Gallery Published (mankai_portal_wf_get_system_trigger_map()).
 *
 * Loaded from domain.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/client-email.php';
require_once __DIR__ . '/send-note.php'; // The photographer's note in the email.
require_once __DIR__ . '/publish-confirm.php'; // Publishing and sending again both ask first.

add_filter( 'mankai_portal_email_events_all_merge_tags', 'mankai_gallery_proofs_ready_merge_tags' );
add_filter( 'mankai_portal_email_events_live_merge_data', 'mankai_gallery_proofs_ready_merge_data', 10, 2 );
add_filter( 'mankai_portal_email_events_test_data', 'mankai_gallery_proofs_ready_test_data' );
add_action( 'mankai_portal_gallery_published', 'mankai_gallery_proofs_ready_on_publish', 25 );
add_action( 'wp_ajax_mankai_gallery_proofs_ready_resend', 'mankai_gallery_proofs_ready_ajax_resend' );
add_action( 'wp_ajax_mankai_gallery_proofs_ready_status', 'mankai_gallery_proofs_ready_ajax_status' );
// Before any AJAX handler runs, so it is done before the first gallery can be published.
add_action( 'admin_init', 'mankai_gallery_proofs_ready_mark_legacy', 5 );

/**
 * Once: every gallery its client has already seen counts as told, so the photos-ready email
 * never goes out for it by itself. Staff can still send it from the editor.
 *
 * @return void
 */
function mankai_gallery_proofs_ready_mark_legacy() {
	if ( get_option( 'mankai_portal_proofs_ready_legacy_marked' ) || ! defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ) {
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
					'key'     => '_mankai_proofs_ready_sent_at',
					'compare' => 'NOT EXISTS',
				),
			),
		)
	);
	if ( $ids && function_exists( 'update_meta_cache' ) ) {
		update_meta_cache( 'post', $ids );
	}
	foreach ( $ids as $gallery_id ) {
		if ( mankai_gallery_proofs_ready_was_published( (int) $gallery_id ) ) {
			update_post_meta( (int) $gallery_id, '_mankai_proofs_ready_sent_at', 'legacy' );
		}
	}
	update_option( 'mankai_portal_proofs_ready_legacy_marked', 1 );
}

/**
 * Whether the gallery's client has seen it: it is published or delivered now, or was published
 * or delivered before (published_at, delivered_at).
 *
 * @param int $gallery_id Gallery post ID.
 * @return bool
 */
function mankai_gallery_proofs_ready_was_published( $gallery_id ) {
	return in_array( (string) get_post_meta( $gallery_id, 'mankai_gallery_status', true ), array( 'published', 'delivered' ), true )
		|| '' !== (string) get_post_meta( $gallery_id, 'mankai_published_at', true )
		|| '' !== (string) get_post_meta( $gallery_id, 'mankai_delivered_at', true );
}

/**
 * The gallery's client, when they have an email address.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return WP_User|null
 */
function mankai_gallery_proofs_ready_client( $gallery ) {
	$user_id = absint( is_array( $gallery ) ? ( $gallery['client_user_id'] ?? 0 ) : 0 );
	$user    = $user_id ? get_userdata( $user_id ) : false;
	return ( $user instanceof WP_User && is_email( $user->user_email ) ) ? $user : null;
}

/**
 * Whether the gallery is past the point where "ready to pick" means anything: 'delivered' (it was
 * delivered, even if it shows as published again), 'picked' (the client sent their picks, or they
 * were locked), or ''.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return string
 */
function mankai_gallery_proofs_ready_past_picking( $gallery ) {
	if ( '' !== (string) ( $gallery['delivered_at'] ?? '' ) ) {
		return 'delivered';
	}
	if ( ! empty( $gallery['selections_locked'] ) || get_post_meta( absint( $gallery['ID'] ?? 0 ), 'mankai_selections_submitted', true ) ) {
		return 'picked';
	}
	return '';
}

/**
 * Why the photos-ready email can't go out for this gallery now: 'not_picking', 'delivered' or
 * 'picked' (mankai_gallery_proofs_ready_past_picking()), 'expired' (past its closing date, so picks
 * are closed), 'no_client', 'no_photos', or '' when it can.
 *
 * @param array<string,mixed>|false $gallery Gallery record.
 * @return string
 */
function mankai_gallery_proofs_ready_blocker( $gallery ) {
	if ( ! is_array( $gallery ) || ! function_exists( 'mankai_portal_gallery_in_picking_phase' ) || ! mankai_portal_gallery_in_picking_phase( $gallery ) ) {
		return 'not_picking';
	}
	$past = mankai_gallery_proofs_ready_past_picking( $gallery );
	if ( '' !== $past ) {
		return $past;
	}
	if ( function_exists( 'mankai_portal_gallery_is_expired' ) && mankai_portal_gallery_is_expired( $gallery ) ) {
		return 'expired';
	}
	if ( ! mankai_gallery_proofs_ready_client( $gallery ) ) {
		return 'no_client';
	}
	$images = function_exists( 'mankai_portal_get_gallery_images' ) ? (array) mankai_portal_get_gallery_images( absint( $gallery['ID'] ?? 0 ) ) : array();
	if ( function_exists( 'mankai_gallery_images_split' ) ) {
		$split  = mankai_gallery_images_split( $images );
		$photos = count( $split['photos'] );
		$videos = count( $split['videos'] );
		return ( $photos + $videos ) > 0 ? '' : 'no_photos';
	}
	return $images ? '' : 'no_photos';
}

/**
 * Whether the studio has the photos-ready email switched on (Emails).
 *
 * @return bool
 */
function mankai_gallery_proofs_ready_email_on() {
	if ( ! function_exists( 'mankai_portal_email_events_get_event_config' ) ) {
		return true;
	}
	$config = mankai_portal_email_events_get_event_config( 'gallery_proofs_ready' );
	return ! empty( $config['enabled'] );
}

/**
 * Email the client that their gallery is ready to pick, and remember that it went out: when, and
 * with which note (send-note.php).
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $note       A note from the photographer for the top of the email, already cleaned
 *                           (mankai_gallery_send_note_clean()); '' for none.
 * @return array{ok:bool,reason:string} reason: '' when sent, else a blocker, 'skipped' (the email
 *                                      is off, or the client unsubscribed), 'failed' or 'no_mailer'.
 */
function mankai_gallery_proofs_ready_send( $gallery_id, $note = '' ) {
	$gallery_id = absint( $gallery_id );
	$gallery    = function_exists( 'mankai_portal_get_gallery' ) ? mankai_portal_get_gallery( $gallery_id ) : false;
	$blocker    = mankai_gallery_proofs_ready_blocker( $gallery );
	if ( '' !== $blocker || ! function_exists( 'mankai_portal_email_events_send_event' ) ) {
		return array(
			'ok'     => false,
			'reason' => '' !== $blocker ? $blocker : 'no_mailer',
		);
	}
	$context = mankai_portal_gallery_client_email_context( $gallery_id ); // Who to write to and what about (client-email.php).
	if ( $context && function_exists( 'mankai_portal_get_gallery_images' ) && function_exists( 'mankai_gallery_media_count_text' ) ) {
		$context['gallery_media'] = mankai_gallery_media_count_text( (array) mankai_portal_get_gallery_images( $gallery_id ) );
	}
	if ( $context && '' !== (string) $note ) {
		$context['studio_note'] = (string) $note; // Shown near the top of the email (src/features/email-layout/note.php).
	}
	$result = $context ? mankai_portal_email_events_send_event( 'gallery_proofs_ready', $context ) : array( 'ok' => false );
	if ( empty( $result['ok'] ) ) {
		return array(
			'ok'     => false,
			'reason' => ! empty( $result['skipped'] ) ? 'skipped' : 'failed',
		);
	}
	update_post_meta( $gallery_id, '_mankai_proofs_ready_sent_at', current_time( 'mysql' ) );
	// For what this request says right after: the editor's message and the activity line (send-note.php).
	mankai_gallery_sent_emails_now(
		$gallery_id,
		array(
			'event' => 'gallery_proofs_ready',
			'to'    => (string) $context['client_email'],
			'note'  => (string) $note,
		)
	);
	return array(
		'ok'     => true,
		'reason' => '',
	);
}

/**
 * Make {{gallery_media}} a merge tag: what the gallery holds, in words ("24 photos and 2 videos").
 *
 * @param string[] $tags Merge tags.
 * @return string[]
 */
function mankai_gallery_proofs_ready_merge_tags( $tags ) {
	$tags   = (array) $tags;
	$tags[] = 'gallery_media';
	return array_values( array_unique( $tags ) );
}

/**
 * Fill {{gallery_media}} from the send's context (mankai_gallery_proofs_ready_send() sets it).
 *
 * @param array<string,mixed> $data    Live merge data.
 * @param array<string,mixed> $context Send context.
 * @return array<string,mixed>
 */
function mankai_gallery_proofs_ready_merge_data( $data, $context = array() ) {
	$data                  = (array) $data;
	$context               = (array) $context;
	$data['gallery_media'] = sanitize_text_field( (string) ( $context['gallery_media'] ?? '' ) );
	return $data;
}

/**
 * A sample {{gallery_media}} for previews and test sends.
 *
 * @param array<string,mixed> $data Test merge data.
 * @return array<string,mixed>
 */
function mankai_gallery_proofs_ready_test_data( $data ) {
	$data = (array) $data;
	if ( ! isset( $data['gallery_media'] ) ) {
		/* translators: %d: number of photos */
		$data['gallery_media'] = sprintf( _n( '%d photo', '%d photos', 24, 'mankai-crm' ), 24 );
	}
	return $data;
}

/**
 * On publish: email the client once, the first time the gallery can, with the note the publish
 * dialog was given (it waits in mankai_gallery_send_note_waiting(), publish-confirm.php).
 *
 * @param int $gallery_id Gallery post ID.
 * @return void
 */
function mankai_gallery_proofs_ready_on_publish( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id || '' !== (string) get_post_meta( $gallery_id, '_mankai_proofs_ready_sent_at', true ) ) {
		return;
	}
	mankai_gallery_proofs_ready_send( $gallery_id, mankai_gallery_send_note_waiting( $gallery_id ) );
}

/**
 * Plain words for why a send didn't happen.
 *
 * @param string $reason mankai_gallery_proofs_ready_send() reason.
 * @return string
 */
function mankai_gallery_proofs_ready_reason_text( $reason ) {
	$texts = array(
		'not_picking' => __( 'Publish the gallery for picking first.', 'mankai-crm' ),
		'delivered'   => __( 'The gallery was delivered already.', 'mankai-crm' ),
		'picked'      => __( 'The client already sent their picks.', 'mankai-crm' ),
		'expired'     => __( 'The gallery has closed. Give it more time in Access first.', 'mankai-crm' ),
		'no_client'   => __( 'Link a client with an email address first.', 'mankai-crm' ),
		'no_photos'   => __( 'Add photos first.', 'mankai-crm' ),
		'skipped'     => __( 'The email is off in Emails, or the client unsubscribed.', 'mankai-crm' ),
	);
	return $texts[ $reason ] ?? __( 'The email didn’t send. Check Email delivery in Settings.', 'mankai-crm' );
}

/**
 * The line under the Published switch: what publishing will do, or when the client was emailed,
 * with a Resend email pill (Email Priya for a gallery published before the email existed). ''
 * for galleries that don't ask for picks, and once delivered.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return string HTML.
 */
function mankai_gallery_proofs_ready_hint_html( $gallery ) {
	$status = (string) ( is_array( $gallery ) ? ( $gallery['gallery_status'] ?? '' ) : '' );
	if ( 'delivered' === $status || ! function_exists( 'mankai_portal_gallery_needs_client_selections' ) || ! mankai_portal_gallery_needs_client_selections( $gallery ) ) {
		return '';
	}
	$user   = mankai_gallery_proofs_ready_client( $gallery );
	$name   = $user ? ( $user->first_name ? $user->first_name : $user->display_name ) : '';
	$sent   = (string) get_post_meta( absint( $gallery['ID'] ?? 0 ), '_mankai_proofs_ready_sent_at', true );
	$past   = mankai_gallery_proofs_ready_past_picking( $gallery );
	$button = '';
	if ( ! $user ) {
		$text = __( 'No client is linked yet, so publishing won’t email anyone.', 'mankai-crm' );
	} elseif ( 'picked' === $past ) {
		/* translators: %s: client's name */
		$text = sprintf( __( '%s already sent their picks, so they won’t get the photos-ready email.', 'mankai-crm' ), $name );
	} elseif ( 'delivered' === $past ) {
		/* translators: %s: client's name */
		$text = sprintf( __( 'This gallery was delivered already, so %s won’t get the photos-ready email.', 'mankai-crm' ), $name );
	} elseif ( function_exists( 'mankai_portal_gallery_is_expired' ) && mankai_portal_gallery_is_expired( $gallery ) ) {
		/* translators: %s: client's name */
		$text = sprintf( __( 'This gallery has closed, so %s won’t be emailed. Give it more time in Access first.', 'mankai-crm' ), $name );
	} elseif ( ! mankai_gallery_proofs_ready_email_on() ) {
		/* translators: %s: client's name */
		$text = sprintf( __( 'The photos-ready email is off in Emails, so publishing won’t email %s.', 'mankai-crm' ), $name );
	} elseif ( 'legacy' === $sent ) {
		/* translators: %s: client's name */
		$text = sprintf( __( 'This gallery was published before the photos-ready email, so %s isn’t emailed about it by itself.', 'mankai-crm' ), $name );
		/* translators: %s: client's name */
		$button = 'published' === $status ? sprintf( __( 'Email %s', 'mankai-crm' ), $name ) : '';
	} elseif ( '' !== $sent ) {
		/* translators: 1: client's name, 2: date, e.g. "Sep 28" */
		$text   = sprintf( __( 'Emailed %1$s on %2$s that their gallery is ready to pick from.', 'mankai-crm' ), $name, mankai_portal_client_date_wall( 'short', (int) mysql2date( 'U', $sent ) ) );
		$button = __( 'Resend email', 'mankai-crm' );
	} elseif ( 'published' === $status ) {
		/* translators: %s: client's name */
		$text = sprintf( __( '%s hasn’t been emailed that their gallery is ready yet.', 'mankai-crm' ), $name );
		/* translators: %s: client's name */
		$button = sprintf( __( 'Email %s', 'mankai-crm' ), $name );
	} else {
		/* translators: %s: client's name */
		$text = sprintf( __( 'Publishing emails %s that their gallery is ready to pick from.', 'mankai-crm' ), $name );
	}
	$html = '<div class="cp-g-proofs" data-cp-proofs><p class="cp-g-proofs__text">' . esc_html( $text ) . '</p>';
	if ( '' !== $button ) {
		$html .= '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm cp-g-proofs__send" data-cp-proofs-send>' . esc_html( $button ) . '</button>';
	}
	return $html . '</div>';
}

/**
 * Echo the Published switch's photos-ready line and queue its script.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return void
 */
function mankai_gallery_proofs_ready_editor_hint( $gallery ) {
	$html = mankai_gallery_proofs_ready_hint_html( $gallery );
	if ( '' === $html ) {
		return;
	}
	mankai_gallery_proofs_ready_enqueue_script( absint( $gallery['ID'] ?? 0 ) );
	echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_gallery_proofs_ready_hint_html() escapes every part.
}

/**
 * Queue the photos-ready line's script for the page footer, with its data.
 *
 * @param int $gallery_id Gallery post ID.
 * @return void
 */
function mankai_gallery_proofs_ready_enqueue_script( $gallery_id ) {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) || wp_script_is( 'mankai-gallery-proofs-ready', 'enqueued' ) ) {
		return;
	}
	$rel  = 'assets/js/gallery-proofs-ready.js';
	$path = trailingslashit( dirname( MANKAI_PORTAL_FILE ) ) . $rel;
	$ver  = file_exists( $path ) ? (string) filemtime( $path ) : ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0' );
	$data = array(
		'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
		'nonce'     => wp_create_nonce( 'mankai_gallery_proofs_ready' ),
		'galleryId' => absint( $gallery_id ),
	);
	wp_enqueue_script( 'mankai-gallery-proofs-ready', plugins_url( $rel, MANKAI_PORTAL_FILE ), array(), $ver, true );
	wp_add_inline_script( 'mankai-gallery-proofs-ready', 'window.mankaiGalleryProofsReady = ' . wp_json_encode( $data ) . ';', 'before' );
}

/**
 * The gallery an AJAX request names, for staff only (nonce first). Ends the request otherwise.
 *
 * @return array<string,mixed> Gallery record.
 */
function mankai_gallery_proofs_ready_ajax_gallery() {
	check_ajax_referer( 'mankai_gallery_proofs_ready', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to email this client.', 'mankai-crm' ) ), 403 );
	}
	$gallery_id = absint( wp_unslash( $_POST['gallery_id'] ?? 0 ) );
	$gallery    = $gallery_id && function_exists( 'mankai_portal_get_gallery' ) ? mankai_portal_get_gallery( $gallery_id ) : false;
	if ( ! is_array( $gallery ) ) {
		wp_send_json_error( array( 'message' => __( 'Gallery not found.', 'mankai-crm' ) ), 404 );
	}
	return $gallery;
}

/**
 * AJAX (staff): send the photos-ready email again, or for the first time, with the note the
 * dialog was given (publish-confirm.php asks first).
 *
 * @return void Sends JSON: message, html (the refreshed line).
 */
function mankai_gallery_proofs_ready_ajax_resend() {
	$gallery_id = absint( mankai_gallery_proofs_ready_ajax_gallery()['ID'] ?? 0 );
	$note       = mankai_gallery_send_note_from_request();
	$result     = mankai_gallery_proofs_ready_send( $gallery_id, $note );
	$html       = mankai_gallery_proofs_ready_hint_html( mankai_portal_get_gallery( $gallery_id ) );
	if ( empty( $result['ok'] ) ) {
		wp_send_json_error(
			array(
				'message' => mankai_gallery_proofs_ready_reason_text( $result['reason'] ) . ( '' !== $note ? ' ' . __( 'Your note was not sent.', 'mankai-crm' ) : '' ),
				'html'    => $html,
			)
		);
	}
	wp_send_json_success(
		array(
			'message' => '' !== $note ? __( 'Email sent, with your note.', 'mankai-crm' ) : __( 'Email sent.', 'mankai-crm' ),
			'html'    => $html,
		)
	);
}

/**
 * AJAX (staff): the line under the Published switch as it is now.
 *
 * @return void Sends JSON: html.
 */
function mankai_gallery_proofs_ready_ajax_status() {
	$gallery = mankai_gallery_proofs_ready_ajax_gallery();
	wp_send_json_success( array( 'html' => mankai_gallery_proofs_ready_hint_html( $gallery ) ) );
}
