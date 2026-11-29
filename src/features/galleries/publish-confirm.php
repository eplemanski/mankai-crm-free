<?php
/**
 * Publishing a gallery from its editor, and sending the photos-ready email again: what each will
 * do, said first.
 *
 * Publishing shows the gallery to its client, and a gallery that asks for picks emails them that it
 * is ready (proofs-ready.php). So the Published switch doesn't publish by itself: switching it on
 * opens a dialog that shows, for this gallery as it is at that moment, who sees what, whether they
 * are emailed (or why nobody is), which workflows start, and what can be taken back. It is drawn
 * like every confirm in the editor (confirm-dialog.php): a short question, the gallery in one row,
 * a few icon rows. When an email goes out the dialog has the note field (send-note.php). Resend
 * email / Email <client> under the switch asks the same way.
 *
 * AJAX, each with the editor's nonce (mankai_portal_gallery_nonce) and staff only
 * (mankai_gallery_ajax_request_gallery(), proofs-actions.php): mankai_gallery_publish_dialog sends the
 * dialog for what = publish or resend, or why it can't be done; mankai_gallery_publish_now publishes,
 * with the note. Sending the email again stays mankai_gallery_proofs_ready_resend (proofs-ready.php),
 * which takes the note too. Script: assets/js/gallery-editor-publish.js.
 *
 * Switching Published off tells the client nothing and stays the switch's own request
 * (visibility.php). That request no longer publishes: only the confirmed one here does.
 *
 * Loaded from proofs-ready.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_mankai_gallery_publish_dialog', 'mankai_gallery_ajax_publish_dialog' );
add_action( 'wp_ajax_mankai_gallery_publish_now', 'mankai_gallery_ajax_publish_now' );

/**
 * Whether switching Published on puts this gallery back to delivered instead of publishing it: it
 * was delivered before. The same rule as mankai_portal_gallery_set_published_flag() (visibility.php),
 * asked ahead of time.
 *
 * @param int $gallery_id Gallery post ID.
 * @return bool
 */
function mankai_gallery_publish_restores_delivered( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	return 'delivered' === (string) get_post_meta( $gallery_id, '_mankai_gallery_unpublished_from', true ) || '' !== (string) get_post_meta( $gallery_id, 'mankai_delivered_at', true );
}

/**
 * Whether publishing this gallery now emails its client, and when it doesn't, why, in a short
 * sentence. The checks are the ones the publish itself makes, in its order: emailed before, then
 * mankai_gallery_proofs_ready_blocker() for the gallery as it will be, then the email's own switch.
 *
 * @param array<string,mixed> $gallery Gallery record, not yet published.
 * @return array{0:bool,1:string} Whether an email goes out; why not ('' when it does).
 */
function mankai_gallery_publish_email_fact( array $gallery ) {
	$gallery_id = absint( $gallery['ID'] ?? 0 );
	$user       = get_userdata( absint( $gallery['client_user_id'] ?? 0 ) );
	if ( ! $user ) {
		return array( false, __( 'This gallery has no client.', 'mankai-crm' ) );
	}
	$name = mankai_gallery_first_name( $user );
	if ( ! is_email( $user->user_email ) ) {
		/* translators: %s: the client's first name */
		return array( false, sprintf( __( '%s has no email address.', 'mankai-crm' ), $name ) );
	}
	if ( mankai_gallery_publish_restores_delivered( $gallery_id ) ) {
		return array( false, __( 'It was delivered before.', 'mankai-crm' ) );
	}
	if ( ! mankai_portal_gallery_needs_client_selections( $gallery ) ) {
		return array( false, __( 'Only galleries that ask for picks email on publish.', 'mankai-crm' ) );
	}
	$sent = (string) get_post_meta( $gallery_id, '_mankai_proofs_ready_sent_at', true );
	if ( 'legacy' === $sent ) {
		/* translators: %s: the client's first name */
		return array( false, sprintf( __( 'It was published before, so %s isn’t emailed again.', 'mankai-crm' ), $name ) );
	}
	if ( '' !== $sent ) {
		/* translators: 1: the client's first name, 2: date, e.g. "Sep 28" */
		return array( false, sprintf( __( '%1$s was emailed on %2$s.', 'mankai-crm' ), $name, mankai_portal_client_date_wall( 'short', (int) mysql2date( 'U', $sent ) ) ) );
	}
	$why     = array(
		/* translators: %s: the client's first name */
		'picked'    => sprintf( __( '%s already sent their picks.', 'mankai-crm' ), $name ),
		'delivered' => __( 'It was delivered already.', 'mankai-crm' ),
		'expired'   => __( 'The gallery has closed. Give it more time first.', 'mankai-crm' ),
		'no_photos' => __( 'It has no photos yet.', 'mankai-crm' ),
	);
	$blocker = mankai_gallery_proofs_ready_blocker( array_merge( $gallery, array( 'gallery_status' => 'published' ) ) );
	if ( '' !== $blocker ) {
		return array( false, $why[ $blocker ] ?? '' );
	}
	if ( ! mankai_gallery_proofs_ready_email_on() ) {
		return array( false, __( 'That email is switched off in Emails.', 'mankai-crm' ) );
	}
	return array( true, '' );
}

/**
 * The first row: who is shown the gallery once it is published, and what they can do there.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $gallery    Gallery record.
 * @return array<string,string> A row (mankai_gallery_confirm_row()).
 */
function mankai_gallery_publish_see_row( $gallery_id, array $gallery ) {
	$user  = get_userdata( absint( $gallery['client_user_id'] ?? 0 ) );
	$who   = $user ? mankai_gallery_first_name( $user ) : ( '' !== (string) ( $gallery['gallery_public_token'] ?? '' ) ? __( 'Anyone with the link', 'mankai-crm' ) : '' );
	$shown = mankai_gallery_visible_rows( (array) mankai_gallery_client_rows( $gallery_id, $gallery ) );
	if ( '' === $who ) {
		return mankai_gallery_confirm_row( 'hidden', 'amber', __( 'Nobody is shown it yet', 'mankai-crm' ), __( 'It has no client and no share link.', 'mankai-crm' ) );
	}
	if ( ! $shown ) {
		/* translators: %s: the client's first name, or "Anyone with the link" */
		return mankai_gallery_confirm_row( 'visibility', 'blue', sprintf( __( '%s sees an empty gallery', 'mankai-crm' ), $who ) );
	}
	if ( mankai_gallery_publish_restores_delivered( $gallery_id ) ) {
		/* translators: %s: the client's first name, or "Anyone with the link" */
		return mankai_gallery_confirm_row( 'yes', 'green', __( 'Goes back to delivered', 'mankai-crm' ), sprintf( __( '%s can see and download again.', 'mankai-crm' ), $who ) );
	}
	if ( mankai_portal_gallery_needs_client_selections( $gallery ) && '' === mankai_gallery_proofs_ready_past_picking( $gallery ) ) {
		/* translators: %s: the client's first name, or "Anyone with the link" */
		return mankai_gallery_confirm_row( 'visibility', 'blue', sprintf( __( '%s can see and pick favorites', 'mankai-crm' ), $who ) );
	}
	/* translators: %s: the client's first name, or "Anyone with the link" */
	return mankai_gallery_confirm_row( 'visibility', 'blue', sprintf( __( '%s can see the photos', 'mankai-crm' ), $who ), __( 'Downloads come when you deliver.', 'mankai-crm' ) );
}

/**
 * What publishing this gallery does, as rows, the main one first: who sees it; then the share
 * link, the watermark, the email, workflows, and what can be taken back.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array<int,array<string,string>>
 */
function mankai_gallery_publish_rows( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	$gallery    = mankai_portal_get_gallery( $gallery_id );
	if ( ! $gallery ) {
		return array();
	}
	$email    = mankai_gallery_publish_email_fact( $gallery );
	$restores = mankai_gallery_publish_restores_delivered( $gallery_id );
	$warning  = mankai_gallery_wm_staff_warning( $gallery ); // The watermark is on and isn't doing what its switch says (watermark-serve.php).
	$mark     = null;
	if ( '' !== $warning ) {
		$mark = mankai_gallery_confirm_row( 'warning', 'amber', __( 'Check your watermark', 'mankai-crm' ), $warning );
	} elseif ( ! $restores && mankai_gallery_wm_applies( $gallery, true ) ) {
		$mark = mankai_gallery_confirm_row( 'shield', 'grey', __( 'Photos carry your watermark', 'mankai-crm' ), __( 'Until you deliver.', 'mankai-crm' ) );
	}
	$rows = array(
		mankai_gallery_publish_see_row( $gallery_id, $gallery ),
		get_userdata( absint( $gallery['client_user_id'] ?? 0 ) ) && '' !== (string) ( $gallery['gallery_public_token'] ?? '' ) ? mankai_gallery_confirm_row( 'admin-links', 'blue', __( 'The share link opens it too', 'mankai-crm' ) ) : null,
		$mark,
		$email[0] ? mankai_gallery_confirm_row( 'email', 'green', __( 'An email tells them it’s ready', 'mankai-crm' ) ) : mankai_gallery_confirm_row( 'email', 'grey', __( 'No email goes out', 'mankai-crm' ), $email[1] ),
		$restores ? null : mankai_gallery_confirm_workflow_row( 'gallery_published' ),
		mankai_gallery_confirm_row( 'undo', 'grey', __( 'You can unpublish later', 'mankai-crm' ), $email[0] ? __( 'The email stays sent.', 'mankai-crm' ) : '' ),
	);
	return array_values( array_filter( $rows ) );
}

/**
 * The dialog that asks before publishing, or before sending the photos-ready email again (the
 * shared choice dialog, src/shell/choice-dialog.php, drawn by confirm-dialog.php): the question,
 * the gallery, what will happen, the note field when an email goes out, and the button that does it.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $what       publish|resend.
 * @return string HTML; '' without the gallery or the choice dialog.
 */
function mankai_gallery_publish_dialog_html( $gallery_id, $what ) {
	$gallery_id = absint( $gallery_id );
	$gallery    = mankai_portal_get_gallery( $gallery_id );
	if ( ! $gallery || ! function_exists( 'mankai_admin_portal_render_choice_dialog' ) ) {
		return '';
	}
	$resend = 'resend' === $what;
	$sent   = (string) get_post_meta( $gallery_id, '_mankai_proofs_ready_sent_at', true );
	$again  = '' !== $sent && 'legacy' !== $sent;
	if ( $resend ) {
		$title = $again ? __( 'Send the email again?', 'mankai-crm' ) : __( 'Send the email?', 'mankai-crm' );
		$rows  = array( mankai_gallery_confirm_row( 'email', 'green', $again ? __( 'The same email goes out again', 'mankai-crm' ) : __( 'An email tells them it’s ready', 'mankai-crm' ) ) );
	} else {
		$title = __( 'Publish this gallery?', 'mankai-crm' );
		$rows  = mankai_gallery_publish_rows( $gallery_id );
	}
	$example = $resend ? __( 'For example: just a nudge, your favorites are waiting.', 'mankai-crm' ) : '';
	$field   = ( $resend || mankai_gallery_publish_email_fact( $gallery )[0] ) ? mankai_gallery_send_note_field_html( $gallery, $what, 'note', $example ) : '';
	ob_start();
	mankai_admin_portal_render_choice_dialog(
		array(
			'id'    => 'cp-g-publish-dialog',
			'label' => $resend ? __( 'Email the client', 'mankai-crm' ) : __( 'Publish gallery', 'mankai-crm' ),
			'panes' => array(
				'confirm' => array(
					'title'  => $title,
					'body'   => static function () use ( $gallery_id, $gallery, $rows, $field ) {
						mankai_gallery_confirm_body( $gallery_id, $gallery, $rows, $field );
					},
					'footer' => static function () use ( $resend ) {
						echo '<button type="button" class="crm-btn crm-btn--secondary" data-cp-choice-dialog-close>' . esc_html__( 'Cancel', 'mankai-crm' ) . '</button>';
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the icon is a fixed SVG string.
						echo '<button type="button" class="crm-btn crm-btn--success" data-cp-g-publish-go="' . ( $resend ? 'resend' : 'publish' ) . '" data-busy="' . ( $resend ? esc_attr__( 'Sending…', 'mankai-crm' ) : esc_attr__( 'Publishing…', 'mankai-crm' ) ) . '">' . mankai_admin_portal_choice_dialog_icon( 'check' ) . '<span>' . ( $resend ? esc_html__( 'Send email', 'mankai-crm' ) : esc_html__( 'Publish gallery', 'mankai-crm' ) ) . '</span></button>';
					},
				),
			),
		)
	);
	return (string) ob_get_clean();
}

/**
 * AJAX: the dialog for publishing this gallery, or for sending its photos-ready email again, as
 * the gallery is now; or why that can't be done.
 *
 * @return void Sends JSON: html, or blocked (a sentence).
 */
function mankai_gallery_ajax_publish_dialog() {
	$gallery_id = mankai_gallery_ajax_request_gallery();
	$what       = 'resend' === sanitize_key( (string) wp_unslash( $_POST['what'] ?? '' ) ) ? 'resend' : 'publish'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- mankai_gallery_ajax_request_gallery() checked it.
	$gallery    = mankai_portal_get_gallery( $gallery_id );
	$blocked    = '';
	if ( 'resend' === $what ) {
		$blocker = mankai_gallery_proofs_ready_blocker( $gallery );
		$blocker = ( '' === $blocker && ! mankai_gallery_proofs_ready_email_on() ) ? 'skipped' : $blocker;
		$blocked = '' !== $blocker ? mankai_gallery_proofs_ready_reason_text( $blocker ) : '';
	} elseif ( in_array( (string) ( $gallery['gallery_status'] ?? '' ), array( 'published', 'delivered' ), true ) ) {
		$blocked = __( 'This gallery is already published. Reload the page to see it as it is now.', 'mankai-crm' );
	}
	wp_send_json_success( '' !== $blocked ? array( 'blocked' => $blocked ) : array( 'html' => mankai_gallery_publish_dialog_html( $gallery_id, $what ) ) );
}

/**
 * AJAX: publish the gallery, with the note for its email. Answers with the switches as they are
 * now, what to tell staff, and the line under the Published switch, brought up to date.
 *
 * @return void Sends JSON: visibility, message, emailed, line.
 */
function mankai_gallery_ajax_publish_now() {
	$gallery_id = mankai_gallery_ajax_request_gallery();
	$note       = mankai_gallery_send_note_from_request();
	$before     = mankai_portal_get_gallery( $gallery_id );
	if ( in_array( (string) ( $before['gallery_status'] ?? '' ), array( 'published', 'delivered' ), true ) ) {
		wp_send_json_error( array( 'message' => __( 'This gallery is already published. Reload the page to see it as it is now.', 'mankai-crm' ) ), 409 );
	}
	$expected = mankai_gallery_publish_email_fact( $before )[0];
	$earlier  = count( mankai_gallery_sent_emails_now( $gallery_id ) );
	mankai_gallery_send_note_waiting( $gallery_id, $note ); // The photos-ready email picks it up (mankai_gallery_proofs_ready_on_publish()).
	mankai_portal_gallery_set_published_flag( $gallery_id, true );
	mankai_gallery_send_note_waiting( $gallery_id ); // No email went out: the note doesn't wait for a later one.

	$sent = array_slice( mankai_gallery_sent_emails_now( $gallery_id ), $earlier ); // What this publish sent, and nothing from before it.
	$said = array( 'delivered' === (string) get_post_meta( $gallery_id, 'mankai_gallery_status', true ) ? __( 'The gallery is delivered again.', 'mankai-crm' ) : __( 'The gallery is published.', 'mankai-crm' ) );
	if ( $sent ) {
		/* translators: %s: the client's email address */
		$said[] = sprintf( __( 'An email went to %s.', 'mankai-crm' ), (string) $sent[0]['to'] );
		$said[] = '' !== (string) $sent[0]['note'] ? __( 'Your note went with it.', 'mankai-crm' ) : '';
	} else {
		$said[] = $expected ? __( 'The email didn’t send. Check Email delivery in Settings.', 'mankai-crm' ) : __( 'No email was sent.', 'mankai-crm' );
		$said[] = '' !== $note ? __( 'Your note was not sent.', 'mankai-crm' ) : '';
	}
	wp_send_json_success(
		array(
			'visibility' => mankai_portal_gallery_visibility_payload( $gallery_id ),
			'message'    => implode( ' ', array_filter( $said, 'strlen' ) ),
			'emailed'    => (bool) $sent,
			'line'       => mankai_gallery_proofs_ready_hint_html( mankai_portal_get_gallery( $gallery_id ) ),
		)
	);
}

/**
 * Queue the script that asks before publishing (and before the photos-ready email is sent again),
 * with its data, and the dialog's own script: the dialog arrives by AJAX.
 *
 * @param int $gallery_id Gallery post ID.
 * @return void
 */
function mankai_gallery_publish_confirm_enqueue( $gallery_id ) {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || wp_script_is( 'mankai-gallery-editor-publish', 'enqueued' ) ) {
		return;
	}
	if ( function_exists( 'mankai_admin_portal_choice_dialog_enqueue' ) ) {
		mankai_admin_portal_choice_dialog_enqueue();
	}
	$js   = 'assets/js/gallery-editor-publish.js';
	$data = array(
		'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
		'nonce'     => wp_create_nonce( 'mankai_portal_gallery_nonce' ),
		'galleryId' => absint( $gallery_id ),
		'i18n'      => array(
			'done'        => __( 'Done', 'mankai-crm' ),
			'error'       => __( 'Error', 'mankai-crm' ),
			'ok'          => _x( 'OK', 'button: close the message', 'mankai-crm' ),
			'failed'      => __( 'That didn’t work. Check your connection and try again.', 'mankai-crm' ),
			'published'   => __( 'Published', 'mankai-crm' ),
			'unpublished' => __( 'Unpublished', 'mankai-crm' ),
		),
	);
	wp_enqueue_script( 'mankai-gallery-editor-publish', trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js ), true );
	wp_add_inline_script( 'mankai-gallery-editor-publish', 'window.mankaiGalleryEditorPublish = ' . wp_json_encode( $data ) . ';', 'before' );
}
