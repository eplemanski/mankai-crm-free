<?php
/**
 * The gallery editor's confirm dialogs, in one look: a short question, the gallery in one row, what
 * will happen as a few icon rows, the note for the email when one goes out, and the buttons (the
 * shared choice dialog draws the frame, src/shell/choice-dialog.php).
 *
 * Publish and Send the email again (publish-confirm.php), Deliver (deliver-confirm.php) and the
 * asks about proofs, held photos and deleting (proofs-words.php, gallery-delete.php) say what they
 * will do as rows; this file draws them. A row is one short line beside a round badge, with a
 * second, quieter line only where the first can't say it all. The summary row stands for what the
 * dialogs used to spell out in sentences: which gallery, how much is in it, whose it is and where
 * their email goes.
 *
 * CSS: assets/css/popups/gallery-confirm-dialog.css. Loaded from send-note.php, proofs-words.php
 * and gallery-delete.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One "what happens" row.
 *
 * @param string $icon A Dashicons name without its prefix (the staff pages' own icon font):
 *                     visibility, email, undo, download, randomize, cart, lock ...
 * @param string $tone The badge's colour: blue, green, amber, purple, grey or red.
 * @param string $line What happens, in a few words.
 * @param string $more A second, quieter line, only where it is needed.
 * @return array{icon:string,tone:string,line:string,more:string}
 */
function mankai_gallery_confirm_row( $icon, $tone, $line, $more = '' ) {
	return array(
		'icon' => (string) $icon,
		'tone' => (string) $tone,
		'line' => (string) $line,
		'more' => (string) $more,
	);
}

/**
 * The rows as a list: a solid round badge with a white icon, then the words.
 *
 * @param array<int,array<string,string>|null> $rows Rows from mankai_gallery_confirm_row(); empty ones are left out.
 * @return string HTML, '' for no rows.
 */
function mankai_gallery_confirm_rows_html( array $rows ) {
	$html = '';
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) || '' === (string) ( $row['line'] ?? '' ) ) {
			continue;
		}
		$html .= '<li class="cp-g-confirm__row"><span class="cp-g-confirm__badge cp-g-confirm__badge--' . esc_attr( sanitize_key( (string) ( $row['tone'] ?? 'grey' ) ) ) . '" aria-hidden="true"><span class="dashicons dashicons-' . esc_attr( sanitize_key( (string) ( $row['icon'] ?? 'yes' ) ) ) . '"></span></span>';
		$html .= '<span class="cp-g-confirm__words"><span class="cp-g-confirm__line">' . esc_html( (string) $row['line'] ) . '</span>';
		if ( '' !== (string) ( $row['more'] ?? '' ) ) {
			$html .= '<span class="cp-g-confirm__more">' . esc_html( (string) $row['more'] ) . '</span>';
		}
		$html .= '</span></li>';
	}
	return '' === $html ? '' : '<ul class="cp-g-confirm__rows">' . $html . '</ul>';
}

/**
 * The rows as plain sentences, for anywhere that can only show text (the list's Select confirm,
 * the browser's own confirm when the shell's dialogs are missing).
 *
 * @param array<int,array<string,string>|null> $rows Rows from mankai_gallery_confirm_row().
 * @return string
 */
function mankai_gallery_confirm_rows_text( array $rows ) {
	$said = array();
	foreach ( $rows as $row ) {
		foreach ( array( 'line', 'more' ) as $part ) {
			$text = is_array( $row ) ? trim( (string) ( $row[ $part ] ?? '' ) ) : '';
			if ( '' === $text ) {
				continue;
			}
			/* translators: %s: a few words that say what happens, with no full stop yet */
			$said[] = preg_match( '/[.!?…]$/u', $text ) ? $text : sprintf( __( '%s.', 'mankai-crm' ), $text );
		}
	}
	return implode( ' ', $said );
}

/**
 * A small picture of one of the gallery's photos, for the staff member looking.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $gallery    Gallery record.
 * @param array<string,mixed> $row        The photo's row.
 * @return string Signed thumbnail address; '' without the image proxy.
 */
function mankai_gallery_confirm_thumb_url( $gallery_id, array $gallery, array $row ) {
	if ( ! function_exists( 'mankai_portal_gallery_client_image_url' ) ) {
		return '';
	}
	return (string) mankai_portal_gallery_client_image_url(
		$gallery_id,
		absint( $row['attachment_id'] ?? 0 ),
		'thumb',
		array(
			'user_id'      => get_current_user_id(),
			'blob_id'      => absint( $row['blob_id'] ?? 0 ),
			'is_delivered' => 'delivered' === (string) ( $gallery['gallery_status'] ?? '' ),
			'public_token' => '',
		)
	);
}

/**
 * A small picture for the gallery: its cover, else its first photo. '' when it has neither.
 *
 * @param int                            $gallery_id Gallery post ID.
 * @param array<string,mixed>            $gallery    Gallery record.
 * @param array<int,array<string,mixed>> $rows       Its photos, in order.
 * @return string Signed thumbnail address for the staff member looking.
 */
function mankai_gallery_confirm_cover_url( $gallery_id, array $gallery, array $rows ) {
	$url = function_exists( 'mankai_portal_gallery_cover_image_url' ) ? (string) mankai_portal_gallery_cover_image_url( $gallery_id, $gallery, 'thumb', false, '' ) : '';
	return ( '' !== $url || ! $rows ) ? $url : mankai_gallery_confirm_thumb_url( $gallery_id, $gallery, (array) reset( $rows ) );
}

/**
 * The summary row's frame: a small picture (else an icon tile), a bold name with a line under it,
 * and on the right the gallery's client (the client picker's avatar, name and address,
 * src/shell/client-picker.php).
 *
 * @param array<string,mixed> $gallery Gallery record, for its client.
 * @param string              $picture Address of the small picture; '' for the icon tile.
 * @param string              $name    The bold line.
 * @param string              $about   The line under it.
 * @param string              $icon    The icon tile's Dashicons name, without its prefix.
 * @return string HTML.
 */
function mankai_gallery_confirm_summary_frame_html( array $gallery, $picture, $name, $about, $icon = 'format-gallery' ) {
	$user  = get_userdata( absint( $gallery['client_user_id'] ?? 0 ) );
	$html  = '<div class="cp-g-confirm__summary">';
	$html .= '' !== (string) $picture
		? '<span class="cp-g-confirm__cover"><img src="' . esc_url( (string) $picture ) . '" alt="" width="40" height="40" decoding="async" /></span>'
		: '<span class="cp-g-confirm__cover cp-g-confirm__cover--none" aria-hidden="true"><span class="dashicons dashicons-' . esc_attr( sanitize_key( (string) $icon ) ) . '"></span></span>';
	$html .= '<span class="cp-g-confirm__gallery"><span class="cp-g-confirm__name">' . esc_html( (string) $name ) . '</span><span class="cp-g-confirm__meta">' . esc_html( (string) $about ) . '</span></span>';
	if ( $user ) {
		$avatar = function_exists( 'mankai_ui_person_avatar_html' ) ? mankai_ui_person_avatar_html( (string) $user->display_name, '', 'sm', 'cp-client-picker__avatar' ) : '';
		$html  .= '<span class="cp-g-confirm__client">' . $avatar . '<span class="cp-client-picker__text"><span class="cp-client-picker__name">' . esc_html( mankai_gallery_first_name( $user ) ) . '</span><span class="cp-client-picker__email">' . esc_html( (string) $user->user_email ) . '</span></span></span>';
	}
	return $html . '</div>';
}

/**
 * The summary row for the gallery: its picture, its name and what it holds, and its client.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $gallery    Gallery record.
 * @param string              $count      What it holds, when that isn't what the client is shown
 *                                        now ("3 photos" once the proofs come out); '' to count it.
 * @return string HTML.
 */
function mankai_gallery_confirm_summary_html( $gallery_id, array $gallery, $count = '' ) {
	$gallery_id = absint( $gallery_id );
	$title      = '' !== trim( (string) ( $gallery['post_title'] ?? '' ) ) ? (string) $gallery['post_title'] : __( 'Untitled gallery', 'mankai-crm' );
	$rows       = mankai_gallery_visible_rows( (array) mankai_gallery_client_rows( $gallery_id, $gallery ) );
	$mode       = 'soft_proof' === (string) ( $gallery['gallery_mode'] ?? '' ) ? __( 'Proofing first', 'mankai-crm' ) : __( 'Finished photos only', 'mankai-crm' );
	if ( '' === (string) $count ) {
		$count = $rows ? mankai_gallery_media_count_text( $rows ) : __( 'No photos yet', 'mankai-crm' );
	}
	/* translators: 1: what the gallery holds, e.g. "6 photos", 2: its mode, e.g. "Proofing first" */
	return mankai_gallery_confirm_summary_frame_html( $gallery, mankai_gallery_confirm_cover_url( $gallery_id, $gallery, $rows ), $title, sprintf( __( '%1$s · %2$s', 'mankai-crm' ), (string) $count, $mode ) );
}

/**
 * The summary row for one photo or video of the gallery: its picture, its file name and a line
 * about it, and the gallery's client.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $gallery    Gallery record.
 * @param array<string,mixed> $row        The photo's row.
 * @param string              $about      The line under its name, e.g. "4.2 MB · Proof".
 * @param bool                $is_video   Whether it is a video: an icon stands for it.
 * @return string HTML.
 */
function mankai_gallery_confirm_photo_summary_html( $gallery_id, array $gallery, array $row, $about, $is_video = false ) {
	$name = (string) ( $row['filename'] ?? '' );
	if ( '' === $name ) {
		$name = $is_video ? __( 'This video', 'mankai-crm' ) : __( 'This photo', 'mankai-crm' );
	}
	return mankai_gallery_confirm_summary_frame_html( $gallery, $is_video ? '' : mankai_gallery_confirm_thumb_url( absint( $gallery_id ), $gallery, $row ), $name, $about, $is_video ? 'format-video' : 'format-image' );
}

/**
 * Echo a confirm pane's body: the summary row, what will happen, and the note field when the pane
 * has one.
 *
 * @param int                                  $gallery_id Gallery post ID.
 * @param array<string,mixed>                  $gallery    Gallery record.
 * @param array<int,array<string,string>|null> $rows       What will happen (mankai_gallery_confirm_row()).
 * @param string                               $field      The note field's HTML (mankai_gallery_send_note_field_html()), '' for none.
 * @param string                               $count      See mankai_gallery_confirm_summary_html().
 * @return void
 */
function mankai_gallery_confirm_body( $gallery_id, array $gallery, array $rows, $field = '', $count = '' ) {
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- each of the three builds its markup from escaped parts.
	echo mankai_gallery_confirm_summary_html( $gallery_id, $gallery, $count );
	echo mankai_gallery_confirm_rows_html( $rows );
	echo $field;
	// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
}

/**
 * The names of the workflows that start on a gallery event.
 *
 * @param string $event The workflow trigger: gallery_published or gallery_delivered.
 * @return string[]
 */
function mankai_gallery_confirm_workflow_names( $event ) {
	$names = array();
	foreach ( function_exists( 'mankai_portal_automation_match_workflows' ) ? (array) mankai_portal_automation_match_workflows( (string) $event ) : array() as $workflow ) {
		$name = trim( (string) ( $workflow['title'] ?? ( $workflow['name'] ?? '' ) ) );
		if ( '' !== $name ) {
			$names[] = $name;
		}
	}
	return $names;
}

/**
 * The row for the workflows an action starts: the workflow's name, or how many, and that they may
 * email the client themselves. Null when none starts.
 *
 * @param string $event The workflow trigger.
 * @return array<string,string>|null
 */
function mankai_gallery_confirm_workflow_row( $event ) {
	$names = mankai_gallery_confirm_workflow_names( $event );
	if ( ! $names ) {
		return null;
	}
	if ( 1 === count( $names ) ) {
		/* translators: %s: a workflow's name */
		return mankai_gallery_confirm_row( 'randomize', 'purple', sprintf( __( 'Starts %s', 'mankai-crm' ), $names[0] ), __( 'It may send its own email.', 'mankai-crm' ) );
	}
	/* translators: %d: number of workflows */
	return mankai_gallery_confirm_row( 'randomize', 'purple', sprintf( __( 'Starts %d workflows', 'mankai-crm' ), count( $names ) ), mankai_gallery_join_words( $names ) . '. ' . __( 'They may send their own emails.', 'mankai-crm' ) );
}

/**
 * The dialog for one of the editor's asks (proofs-words.php, gallery-delete.php): the question, the
 * summary row, what will happen as rows, and Cancel beside the button that goes ahead (red when
 * going ahead deletes something for good).
 *
 * @param array<string,mixed> $answer  title, rows, confirm, danger (mankai_gallery_ask_answer()).
 * @param string              $summary The summary row's HTML.
 * @return string HTML; '' without rows or the choice dialog.
 */
function mankai_gallery_ask_dialog_html( array $answer, $summary ) {
	$rows = isset( $answer['rows'] ) && is_array( $answer['rows'] ) ? $answer['rows'] : array();
	if ( ! $rows || ! function_exists( 'mankai_admin_portal_render_choice_dialog' ) ) {
		return '';
	}
	$title   = (string) ( $answer['title'] ?? '' );
	$confirm = (string) ( $answer['confirm'] ?? '' );
	$danger  = ! empty( $answer['danger'] );
	ob_start();
	mankai_admin_portal_render_choice_dialog(
		array(
			'id'    => 'cp-g-ask-dialog',
			'label' => $title,
			'attrs' => array( 'data-cp-g-ask' => '1' ), // It can be asked from inside the editor's side pane: the stylesheet lifts it above the pane.
			'panes' => array(
				'ask' => array(
					'title'  => $title,
					'body'   => static function () use ( $summary, $rows ) {
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- both build their markup from escaped parts.
						echo $summary . mankai_gallery_confirm_rows_html( $rows );
					},
					'footer' => static function () use ( $confirm, $danger ) {
						echo '<button type="button" class="crm-btn crm-btn--secondary" data-cp-choice-dialog-close>' . esc_html__( 'Cancel', 'mankai-crm' ) . '</button>';
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the icon is a fixed SVG string.
						echo '<button type="button" class="crm-btn crm-btn--' . ( $danger ? 'danger' : 'success' ) . '" data-cp-g-ask-go>' . ( $danger ? '' : mankai_admin_portal_choice_dialog_icon( 'check' ) ) . '<span>' . esc_html( $confirm ) . '</span></button>';
					},
				),
			),
		)
	);
	return (string) ob_get_clean();
}

/**
 * The dialog for an ask about this gallery, with the right summary row: the one photo the ask is
 * about, else the gallery as it is now.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $answer     From mankai_gallery_ask_answer(), with 'photo' (row, about, video)
 *                                        when it is about one photo.
 * @param string              $title      A shorter question for the dialog, when the summary row
 *                                        already names what the answer's own title names.
 * @return string HTML; '' when the answer has nothing to ask.
 */
function mankai_gallery_ask_dialog_for( $gallery_id, array $answer, $title = '' ) {
	$gallery_id = absint( $gallery_id );
	$gallery    = (array) mankai_portal_get_gallery( $gallery_id );
	$photo      = isset( $answer['photo'] ) && is_array( $answer['photo'] ) ? $answer['photo'] : array();
	if ( ! empty( $photo['row'] ) ) {
		$summary = mankai_gallery_confirm_photo_summary_html( $gallery_id, $gallery, (array) $photo['row'], (string) ( $photo['about'] ?? '' ), ! empty( $photo['video'] ) );
	} else {
		$live    = mankai_gallery_visible_rows( (array) mankai_portal_get_gallery_images( $gallery_id ) );
		$summary = mankai_gallery_confirm_summary_html( $gallery_id, $gallery, $live ? mankai_gallery_media_count_text( $live ) : '' );
	}
	return mankai_gallery_ask_dialog_html( ( '' !== (string) $title ? array( 'title' => (string) $title ) : array() ) + $answer, $summary );
}
