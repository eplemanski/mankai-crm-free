<?php
/**
 * Email layout: a note from the studio, shown near the top of an email.
 *
 * Staff can add a few lines of their own to an email they send by hand (a gallery published or
 * delivered, src/features/galleries/send-note.php). The caller passes the text in the send context
 * as `studio_note`; the email then shows it as its own panel, headed "A note from <studio>", directly
 * after the greeting (first in the body when the layout has no greeting).
 *
 * It is a system segment, like the fragment slot in renderer.php: it has no block in the editor, a
 * studio can't drag it away, and a template the studio customized shows it without being edited. It
 * is drawn with the same theme tokens as the "What happens next" panel, so it follows whichever
 * design the studio chose. With no note the segment is not emitted at all (not even its blank
 * line), so every email without one is byte for byte what it was.
 *
 * The note is plain text. It is escaped here, where it is printed, with its line breaks kept.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The most a note may hold, in characters. Callers keep their own, lower limit and say it to staff;
 * this one only stops a caller from handing an email a whole document.
 */
const MANKAI_PORTAL_EMAIL_NOTE_MAX = 4000;

/**
 * The note a send carries, as plain text: no control characters, one kind of line ending, no blank
 * lines at either end.
 *
 * @param array<string, mixed> $context Send context.
 * @return string '' for none.
 */
function mankai_portal_email_layout_note_text( array $context ) {
	$note = isset( $context['studio_note'] ) && is_scalar( $context['studio_note'] ) ? (string) $context['studio_note'] : '';
	$note = str_replace( array( "\r\n", "\r" ), "\n", $note );
	$note = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $note );
	$note = trim( $note );
	if ( '' === $note ) {
		return '';
	}
	return function_exists( 'mb_substr' ) ? mb_substr( $note, 0, MANKAI_PORTAL_EMAIL_NOTE_MAX ) : substr( $note, 0, MANKAI_PORTAL_EMAIL_NOTE_MAX );
}

/**
 * The line above the note: whose it is. The studio's name is the one its emails are signed with
 * (Settings, falling back to the site's name).
 *
 * @return string Plain text.
 */
function mankai_portal_email_layout_note_heading() {
	$config = function_exists( 'mankai_portal_email_events_get_config' ) ? (array) mankai_portal_email_events_get_config() : array();
	$name   = sanitize_text_field( (string) ( $config['global']['email_business_name'] ?? '' ) );
	if ( '' === $name ) {
		$name = sanitize_text_field( (string) get_bloginfo( 'name' ) );
	}
	if ( '' === $name ) {
		return __( 'A note from us', 'mankai-crm' );
	}
	/* translators: %s: the studio's name */
	return sprintf( __( 'A note from %s', 'mankai-crm' ), $name );
}

/**
 * The note's segment: a panel with its heading and the text, or '' when the send carries no note.
 *
 * Shape: the same as the fragment segment (markup, newline, then the indent the next segment's
 * line starts with), so the email's source stays tidy around it.
 *
 * @param array<string, mixed> $rc Render context.
 * @return string
 */
function mankai_portal_email_layout_segment_note( array $rc ) {
	$note = mankai_portal_email_layout_note_text( isset( $rc['context'] ) && is_array( $rc['context'] ) ? $rc['context'] : array() );
	if ( '' === $note ) {
		return '';
	}

	// The same panel as "What happens next": a solid inset fill, its heading in the strong ink.
	$ink    = mankai_portal_email_layout_tk( $rc, 'ink.strong' );
	$radius = mankai_portal_email_layout_tk( $rc, 'radius.inset' );
	$eol    = mankai_portal_email_layout_eol( $rc );
	$i0     = '              ';
	$i1     = $i0 . '  ';

	$out  = $i0 . '<!-- A note from the studio -->' . $eol;
	$out .= $i0 . '<div class="ee-next-steps ee-studio-note" style="background:' . mankai_portal_email_layout_tk( $rc, 'surface.next_steps' ) . ';padding:' . mankai_portal_email_layout_tk( $rc, 'space.next_pad' ) . ';border-radius:' . $radius . 'px;margin-bottom:' . mankai_portal_email_layout_tk( $rc, 'space.block_gap' ) . 'px;">' . $eol;
	$out .= $i1 . '<p style="font-size:' . mankai_portal_email_layout_tk( $rc, 'size.small' ) . 'px;font-weight:' . mankai_portal_email_layout_tk( $rc, 'weight.emphasis' ) . ';letter-spacing:' . mankai_portal_email_layout_tk( $rc, 'tracking.next' ) . ';color:' . $ink . ';margin:0 0 ' . mankai_portal_email_layout_tk( $rc, 'space.next_title_mb' ) . ';">' . esc_html( mankai_portal_email_layout_note_heading() ) . '</p>' . $eol;
	$out .= $i1 . '<p style="font-size:' . mankai_portal_email_layout_tk( $rc, 'size.body' ) . 'px;line-height:' . mankai_portal_email_layout_tk( $rc, 'leading.body' ) . ';color:' . mankai_portal_email_layout_tk( $rc, 'ink.body' ) . ';margin:0;">' . str_replace( "\n", '<br />' . $eol, esc_html( $note ) ) . '</p>' . $eol; // Each line break kept, in the document's own line ending.
	$out .= $i0 . '</div>' . $eol;

	return $out . mankai_portal_email_layout_outdent( $i0 );
}
