<?php
/**
 * A note from the photographer in a gallery's email.
 *
 * Four things staff do in the gallery editor email the client: publishing a gallery that asks for
 * picks, sending that photos-ready email again (both proofs-ready.php), delivering
 * (client-email.php), and giving more time with "Email the client" ticked (expiry-hooks.php). The
 * first three ask first (publish-confirm.php, deliver-confirm.php), the fourth is its own tick; and
 * where an email goes out there is one optional field: a few lines of the photographer's own. The
 * email shows them near its top as "A note from <studio>" (src/features/email-layout/note.php, which
 * works in every design and needs no template edited). No note, and the email is the one the studio
 * always sends.
 *
 * The note is plain text typed by staff. The handler that reads it unslashes it and cleans it here
 * (mankai_gallery_send_note_from_request()): multi-line text, at most MANKAI_GALLERY_SEND_NOTE_MAX
 * characters. It is kept as it was typed, "<" and "&" included, because it is never printed as
 * markup: the email escapes it.
 *
 * Nothing about the email is kept on the gallery: the CRM's own email records have it. A request
 * only remembers what it sent itself (mankai_gallery_sent_emails_now()), for what is said right after:
 * the editor's message, and the activity line for a publish or a delivery, which says when a note
 * went with it (mankai_gallery_send_note_activity_meta()), not what the note said.
 *
 * Loaded from proofs-ready.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/confirm-dialog.php'; // How the dialogs that carry the note are drawn.

/**
 * The longest a note may be, in characters: room for a few short paragraphs, and what the dialogs
 * tell staff.
 */
const MANKAI_GALLERY_SEND_NOTE_MAX = 1000;

/**
 * A note as it is kept and sent: plain multi-line text, one kind of line ending, no trailing
 * spaces, no more than one blank line in a row, at most MANKAI_GALLERY_SEND_NOTE_MAX characters.
 *
 * Nothing that can be read is taken out. sanitize_textarea_field() would be the usual choice, but
 * it strips whatever looks like a tag, so "<ask me>" or "a < b > c" would lose words from a message
 * meant for a client. Only what isn't text goes: invalid UTF-8 and control characters.
 *
 * @param mixed $raw What was typed, already unslashed.
 * @return string '' for none.
 */
function mankai_gallery_send_note_clean( $raw ) {
	$note = wp_check_invalid_utf8( is_scalar( $raw ) ? (string) $raw : '', true );
	$note = str_replace( array( "\r\n", "\r" ), "\n", $note );
	$note = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $note ); // Tabs and line breaks stay.
	$note = (string) preg_replace( "/[ \t]+\n/", "\n", $note );
	$note = trim( (string) preg_replace( "/\n{3,}/", "\n\n", $note ) );
	if ( mb_strlen( $note ) > MANKAI_GALLERY_SEND_NOTE_MAX ) { // WordPress supplies mb_strlen() and mb_substr() where PHP has no mbstring.
		$note = rtrim( mb_substr( $note, 0, MANKAI_GALLERY_SEND_NOTE_MAX ) );
	}
	return $note;
}

/**
 * The note a request carries ("note"). Call after the handler's nonce and permission checks.
 *
 * @return string
 */
function mankai_gallery_send_note_from_request() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every caller checks its nonce first; the note is plain text kept as typed, cleaned by mankai_gallery_send_note_clean() (which says why not sanitize_textarea_field()) and escaped wherever it is printed.
	return isset( $_POST['note'] ) ? mankai_gallery_send_note_clean( wp_unslash( $_POST['note'] ) ) : '';
}

/**
 * The notes waiting to go out in this request, by gallery. Publishing reaches the photos-ready
 * email through an action that only carries the gallery's ID, so the note waits here.
 *
 * @param int         $gallery_id Gallery post ID.
 * @param string|null $note       A note to keep; null to take the one kept (it is gone after).
 * @return string The note taken, '' when keeping one or when there is none.
 */
function mankai_gallery_send_note_waiting( $gallery_id, $note = null ) {
	static $waiting = array();
	$gallery_id     = absint( $gallery_id );
	if ( null !== $note ) {
		$waiting[ $gallery_id ] = (string) $note;
		return '';
	}
	$taken = (string) ( $waiting[ $gallery_id ] ?? '' );
	unset( $waiting[ $gallery_id ] );
	return $taken;
}

/**
 * The field a note is typed in: the question with an "Optional" tag beside it, a box that grows with
 * what is typed and counts it against the limit, and one short line saying where the note goes.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @param string              $key     Which dialog pane it is in (its id's ending).
 * @param string              $name    The field's name: "note" for a dialog's own request; the
 *                                     Access panel's is posted with the editor form too, so it has
 *                                     a name of its own.
 * @param string              $example What the empty box suggests ('' for the usual example).
 * @return string HTML.
 */
function mankai_gallery_send_note_field_html( array $gallery, $key, $name = 'note', $example = '' ) {
	$user    = get_userdata( absint( $gallery['client_user_id'] ?? 0 ) );
	$client  = $user ? mankai_gallery_first_name( $user ) : __( 'your client', 'mankai-crm' );
	$id      = 'cp-g-send-note-' . sanitize_key( (string) $key );
	$example = '' !== (string) $example ? (string) $example : __( 'For example: you can choose 5 more photos for $20 each.', 'mankai-crm' );
	$max     = number_format_i18n( MANKAI_GALLERY_SEND_NOTE_MAX );

	/* translators: %s: the client's first name */
	$html = '<div class="cp-g-send-note"><div class="cp-g-send-note__head"><label class="cp-g-send-note__label" for="' . esc_attr( $id ) . '">' . esc_html( sprintf( __( 'Anything you want to tell %s?', 'mankai-crm' ), $client ) ) . '</label><span class="cp-g-send-note__tag">' . esc_html__( 'Optional', 'mankai-crm' ) . '</span></div>';
	// The script grows the box with what is typed and shows the count once typing starts (assets/js/gallery-editor-publish.js).
	$html .= '<div class="cp-g-send-note__box"><textarea class="crm-field__input cp-g-send-note__text" id="' . esc_attr( $id ) . '" name="' . esc_attr( sanitize_key( (string) $name ) ) . '" rows="3" maxlength="' . esc_attr( (string) MANKAI_GALLERY_SEND_NOTE_MAX ) . '" data-cp-g-send-note aria-describedby="' . esc_attr( $id . '-hint' ) . '" placeholder="' . esc_attr( $example ) . '"></textarea>';
	$html .= '<span class="cp-g-send-note__count" data-cp-g-note-count data-max="' . esc_attr( $max ) . '" aria-hidden="true" hidden></span></div>';
	$html .= '<span class="cp-g-send-note__hint" id="' . esc_attr( $id . '-hint' ) . '">' . esc_html__( 'Shows at the top of the email.', 'mankai-crm' ) . '</span></div>';
	return $html;
}

/**
 * The emails this request has sent for a gallery, for what is said right after (the editor's
 * message, the activity line). Remembered until the request ends, and nowhere else.
 *
 * @param int                      $gallery_id Gallery post ID.
 * @param array<string,mixed>|null $entry      An email that went out, to remember: event (its email
 *                                             event key), to (the address) and note ('' for none);
 *                                             null to read. Pass one only after the send worked.
 * @return array<int,array{event:string,to:string,note:string}> What this request sent for the gallery.
 */
function mankai_gallery_sent_emails_now( $gallery_id, $entry = null ) {
	static $sent = array();
	$gallery_id  = absint( $gallery_id );
	if ( is_array( $entry ) ) {
		$sent[ $gallery_id ][] = array(
			'event' => sanitize_key( (string) ( $entry['event'] ?? '' ) ),
			'to'    => sanitize_email( (string) ( $entry['to'] ?? '' ) ),
			'note'  => (string) ( $entry['note'] ?? '' ),
		);
	}
	return $sent[ $gallery_id ] ?? array();
}

/**
 * Whether an email this request sent for the gallery carried a note.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $event_key  Which email: its email event key.
 * @return bool
 */
function mankai_gallery_send_note_went( $gallery_id, $event_key ) {
	foreach ( mankai_gallery_sent_emails_now( $gallery_id ) as $entry ) {
		if ( (string) $event_key === $entry['event'] && '' !== $entry['note'] ) {
			return true;
		}
	}
	return false;
}

/**
 * For the activity line of a publish or a delivery: whether this request's email carried a note
 * (mankai_portal_activity_sentence_gallery_noted() then ends the line with "with a note in the
 * email"). Only that it did: an activity row keeps ids and flags, never what someone typed.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $event_key  The email the action sends.
 * @return array{note?:int} Details to add to the activity row.
 */
function mankai_gallery_send_note_activity_meta( $gallery_id, $event_key ) {
	return mankai_gallery_send_note_went( $gallery_id, $event_key ) ? array( 'note' => 1 ) : array();
}
