<?php
/**
 * Delivering a gallery from the CRM: what it will do, said first, and the one question it asks.
 *
 * Delivery can't be taken back and it tells the client: it emails them, takes the watermark off
 * and lets them download. So Deliver opens a dialog that says, for this gallery as it is at that
 * moment, what the client gets, whether and where they are emailed, which workflows start, what
 * happens to the session and the closing date, and that it can't be undone.
 *
 * The question: once the picks are in, a gallery can hold both the proofs the client picked from
 * and the finished photos added since. Delivering it shows the client everything in it, so the
 * dialog first asks whether the proofs come out (they are kept, held-photos.php) or stay in.
 * mankai_portal_deliver_gallery() (domain.php) won't deliver such a gallery without an answer, and
 * won't deliver a gallery with nothing in it, wherever it is called from; the session page's
 * Deliver sends staff here.
 *
 * Loaded from pick-record.php. The dialog is printed by proofs-actions.php when the editor asks.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether Deliver has to ask what happens to the proofs: the client's view is frozen, proofs are
 * still in the gallery, and so is something added since (with nothing added, the proofs are what
 * is being delivered).
 *
 * @param int $gallery_id Gallery post ID.
 * @return bool
 */
function mankai_gallery_deliver_question_due( $gallery_id ) {
	if ( ! mankai_gallery_client_view_is_frozen( absint( $gallery_id ) ) ) {
		return false;
	}
	$counts = mankai_gallery_proof_counts( $gallery_id );
	return $counts['proofs'] > 0 && $counts['added'] > 0;
}

/**
 * Why this gallery can't be delivered as it is: it has nothing to show, or its proofs are still in
 * it and nobody has said whether they stay.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $proofs     The answer to the question: 'remove' or 'keep'; '' for none.
 * @return WP_Error|null
 */
function mankai_gallery_deliver_block( $gallery_id, $proofs = '' ) {
	$gallery_id = absint( $gallery_id );
	if ( ! mankai_gallery_visible_rows( (array) mankai_portal_get_gallery_images( $gallery_id ) ) ) {
		return new WP_Error(
			'nothing_to_deliver',
			mankai_gallery_held_rows( $gallery_id )
				? __( 'This gallery has no photos: its proofs were removed and nothing has been added. Upload the finished photos, or put the proofs back, before you deliver.', 'mankai-crm' )
				: __( 'This gallery has no photos. Upload them before you deliver.', 'mankai-crm' )
		);
	}
	if ( ! in_array( $proofs, array( 'remove', 'keep' ), true ) && mankai_gallery_deliver_question_due( $gallery_id ) ) {
		$count = mankai_gallery_proof_counts( $gallery_id )['proofs'];
		/* translators: %d: number of proofs still in the gallery */
		return new WP_Error( 'proofs_question', sprintf( _n( '%d proof is still in this gallery next to the photos you added. Deliver it from the gallery, where you choose whether the proof stays in.', '%d proofs are still in this gallery next to the photos you added. Deliver it from the gallery, where you choose whether the proofs stay in.', $count, 'mankai-crm' ), $count ) );
	}
	return null;
}

/**
 * The last step before a gallery is marked delivered: refuse what mankai_gallery_deliver_block()
 * refuses, and take the proofs out when that was the answer.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $proofs     'remove', 'keep' or ''.
 * @return bool Whether delivery goes ahead.
 */
function mankai_gallery_deliver_prepare( $gallery_id, $proofs = '' ) {
	if ( mankai_gallery_deliver_block( $gallery_id, $proofs ) ) {
		return false;
	}
	if ( 'remove' === $proofs && mankai_gallery_deliver_question_due( $gallery_id ) ) {
		mankai_gallery_remove_proofs( $gallery_id );
	}
	return true;
}

/**
 * Whether delivering emails the client, and the sentence that says so.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @param bool                $done    Say it as done ("was emailed") instead of ahead of time.
 * @return array{0:bool,1:string}
 */
function mankai_gallery_deliver_email_fact( array $gallery, $done = false ) {
	$user  = get_userdata( absint( $gallery['client_user_id'] ?? 0 ) );
	$event = function_exists( 'mankai_portal_email_events_get_event_config' ) ? (array) mankai_portal_email_events_get_event_config( 'gallery_delivered' ) : array();
	if ( ! $user ) {
		return array( false, $done ? __( 'No email was sent: this gallery has no client.', 'mankai-crm' ) : __( 'No email is sent: this gallery has no client.', 'mankai-crm' ) );
	}
	$name = mankai_gallery_first_name( $user );
	if ( ! is_email( $user->user_email ) ) {
		/* translators: %s: the client's first name */
		return array( false, sprintf( $done ? __( 'No email was sent: %s has no email address.', 'mankai-crm' ) : __( 'No email is sent: %s has no email address.', 'mankai-crm' ), $name ) );
	}
	if ( empty( $event['enabled'] ) ) {
		return array( false, $done ? __( 'No email was sent: the Gallery Delivered email is switched off in your email settings.', 'mankai-crm' ) : __( 'No email is sent: the Gallery Delivered email is switched off in your email settings.', 'mankai-crm' ) );
	}
	/* translators: 1: the client's first name, 2: their email address */
	return array( true, sprintf( $done ? __( '%1$s was emailed at %2$s that the photos are ready.', 'mankai-crm' ) : __( '%1$s is emailed at %2$s that the photos are ready.', 'mankai-crm' ), $name, $user->user_email ) );
}

/**
 * The workflows that start when a gallery is delivered (or published), in a sentence. '' for none.
 *
 * @param string $event The workflow trigger: gallery_delivered or gallery_published.
 * @return string
 */
function mankai_gallery_deliver_workflows_line( $event = 'gallery_delivered' ) {
	$names = mankai_gallery_confirm_workflow_names( $event ); // confirm-dialog.php.
	if ( ! $names ) {
		return '';
	}
	/* translators: %s: the names of the workflows that start, e.g. "“Thank you” and “Ask for a review”" */
	return sprintf( _n( 'Your workflow %s starts, and may send its own email.', 'Your workflows %s start, and may send their own emails.', count( $names ), 'mankai-crm' ), mankai_gallery_join_words( array_map( static fn( $name ) => '“' . $name . '”', $names ) ) );
}

/**
 * What delivering this gallery does, a sentence each, the main one first: what the client gets;
 * then the proofs, the share link, the email, workflows, the session, print ordering, the closing
 * date, and that it can't be undone.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $proofs     'remove' to say it with the proofs taken out first; else as it is.
 * @return string[]
 */
function mankai_gallery_deliver_lines( $gallery_id, $proofs = 'keep' ) {
	$gallery_id = absint( $gallery_id );
	$gallery    = mankai_portal_get_gallery( $gallery_id );
	if ( ! $gallery ) {
		return array();
	}
	$record   = mankai_gallery_pick_record( $gallery_id );
	$is_proof = static fn( $row ) => $record && mankai_gallery_pick_record_has( $record, absint( $row['blob_id'] ?? 0 ), absint( $row['attachment_id'] ?? 0 ) );
	$live     = mankai_gallery_visible_rows( (array) mankai_portal_get_gallery_images( $gallery_id ) );
	$in_it    = array_values( array_filter( $live, $is_proof ) );
	$remove   = 'remove' === $proofs && mankai_gallery_deliver_question_due( $gallery_id );
	$after    = $remove ? array_values( array_filter( $live, static fn( $row ) => ! $is_proof( $row ) ) ) : $live;
	$user     = get_userdata( absint( $gallery['client_user_id'] ?? 0 ) );
	$has_link = '' !== (string) ( $gallery['gallery_public_token'] ?? '' );
	$subject  = $user ? mankai_gallery_first_name( $user ) : ( $has_link ? __( 'Anyone with the share link', 'mankai-crm' ) : '' );
	$session  = absint( $gallery['session_id'] ?? 0 );
	$expiry   = mankai_portal_gallery_expiry_past_note( $gallery_id, (array) $gallery ); // A closing date that has passed: what delivering does about it (expiry-editor.php).

	$lines = array(
		'' !== $subject
			/* translators: 1: the client's first name, or "Anyone with the share link", 2: what the gallery holds, e.g. "30 photos and 1 video" */
			? sprintf( __( '%1$s sees %2$s in the gallery, without the watermark, and can download all of it.', 'mankai-crm' ), $subject, mankai_gallery_media_count_text( $after ) )
			/* translators: %s: what the gallery holds, e.g. "30 photos and 1 video" */
			: sprintf( __( 'The gallery is marked delivered with %s in it. It has no client and no share link, so nobody is shown it.', 'mankai-crm' ), mankai_gallery_media_count_text( $after ) ),
		$user && $has_link ? __( 'So does anyone with the share link.', 'mankai-crm' ) : '',
	);
	if ( $remove ) {
		/* translators: 1: number of proofs, 2: the space they take, e.g. "1.4 GB" */
		$lines[] = sprintf( _n( '%1$d proof comes out of the gallery first. Its file stays on this site (%2$s) until you delete it.', '%1$d proofs come out of the gallery first. Their files stay on this site (%2$s) until you delete them.', count( $in_it ), 'mankai-crm' ), count( $in_it ), mankai_gallery_size_text( mankai_gallery_rows_bytes( $gallery_id, $in_it ) ) );
	} elseif ( $in_it && count( $in_it ) < count( $live ) ) {
		/* translators: %d: number of proofs that stay in the gallery */
		$lines[] = sprintf( _n( 'Among them is %d proof the picks were made from.', 'Among them are %d proofs the picks were made from.', count( $in_it ), 'mankai-crm' ), count( $in_it ) );
	}
	$lines[] = mankai_gallery_deliver_email_fact( $gallery )[1];
	$lines[] = mankai_gallery_deliver_workflows_line();
	$lines[] = $session && 'delivered' !== (string) get_post_meta( $session, 'mankai_session_status', true ) ? __( 'The session is marked delivered.', 'mankai-crm' ) : '';
	$lines[] = empty( $gallery['print_ordering_enabled'] ) ? __( 'Print ordering is switched on for this gallery.', 'mankai-crm' ) : '';
	$lines[] = '' !== $expiry ? $expiry : mankai_portal_gallery_expiry_package_note( $gallery_id, (array) $gallery );
	$lines[] = __( 'A delivered gallery stays delivered. This can’t be undone.', 'mankai-crm' );
	return array_values( array_filter( $lines, 'strlen' ) );
}

/**
 * Why delivering emails nobody, in a short sentence for the dialog's "No email goes out" row; ''
 * when the email goes out. The same three checks as mankai_gallery_deliver_email_fact().
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return string
 */
function mankai_gallery_deliver_email_why( array $gallery ) {
	$user = get_userdata( absint( $gallery['client_user_id'] ?? 0 ) );
	if ( ! $user ) {
		return __( 'This gallery has no client.', 'mankai-crm' );
	}
	if ( ! is_email( $user->user_email ) ) {
		/* translators: %s: the client's first name */
		return sprintf( __( '%s has no email address.', 'mankai-crm' ), mankai_gallery_first_name( $user ) );
	}
	return mankai_gallery_deliver_email_fact( $gallery )[0] ? '' : __( 'That email is switched off in Emails.', 'mankai-crm' );
}

/**
 * What delivering this gallery does, as the dialog's icon rows (confirm-dialog.php). The same
 * facts as mankai_gallery_deliver_lines(), which the session page still reads as sentences: what the
 * client gets, the proofs, the email, workflows, the session, print ordering, the closing date,
 * and that it can't be undone.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $proofs     'remove' to say it with the proofs taken out first; else as it is.
 * @return array<int,array<string,string>>
 */
function mankai_gallery_deliver_rows( $gallery_id, $proofs = 'keep' ) {
	$gallery_id = absint( $gallery_id );
	$gallery    = mankai_portal_get_gallery( $gallery_id );
	if ( ! $gallery ) {
		return array();
	}
	$record   = mankai_gallery_pick_record( $gallery_id );
	$live     = mankai_gallery_visible_rows( (array) mankai_portal_get_gallery_images( $gallery_id ) );
	$in_it    = array_values( array_filter( $live, static fn( $row ) => $record && mankai_gallery_pick_record_has( $record, absint( $row['blob_id'] ?? 0 ), absint( $row['attachment_id'] ?? 0 ) ) ) );
	$remove   = 'remove' === $proofs && mankai_gallery_deliver_question_due( $gallery_id );
	$user     = get_userdata( absint( $gallery['client_user_id'] ?? 0 ) );
	$has_link = '' !== (string) ( $gallery['gallery_public_token'] ?? '' );
	$session  = absint( $gallery['session_id'] ?? 0 );
	$past     = mankai_portal_gallery_expiry_past_note( $gallery_id, (array) $gallery ); // A closing date that has passed (expiry-editor.php).
	$why      = mankai_gallery_deliver_email_why( $gallery );
	$get      = $user ? ( $has_link ? __( 'The share link gets them too.', 'mankai-crm' ) : '' ) : __( 'For anyone with the share link.', 'mankai-crm' );
	$proof    = null;
	if ( $remove ) {
		/* translators: %s: the space the files take, e.g. "1.4 GB" */
		$kept = sprintf( __( 'Kept on this site (%s) until you delete them.', 'mankai-crm' ), mankai_gallery_size_text( mankai_gallery_rows_bytes( $gallery_id, $in_it ) ) );
		/* translators: %d: number of proofs taken out of the gallery */
		$proof = mankai_gallery_confirm_row( 'images-alt2', 'grey', sprintf( _n( '%d proof comes out first', '%d proofs come out first', count( $in_it ), 'mankai-crm' ), count( $in_it ) ), $kept );
	} elseif ( $in_it && count( $in_it ) < count( $live ) ) {
		/* translators: %d: number of proofs that stay in the gallery */
		$proof = mankai_gallery_confirm_row( 'images-alt2', 'grey', sprintf( _n( '%d proof stays in', '%d proofs stay in', count( $in_it ), 'mankai-crm' ), count( $in_it ) ), __( 'The ones the picks were made from.', 'mankai-crm' ) );
	}
	$rows = array(
		( $user || $has_link ) ? mankai_gallery_confirm_row( 'download', 'green', __( 'Full downloads, no watermark', 'mankai-crm' ), $get ) : mankai_gallery_confirm_row( 'hidden', 'amber', __( 'Nobody is shown it yet', 'mankai-crm' ), __( 'It has no client and no share link.', 'mankai-crm' ) ),
		$proof,
		'' === $why ? mankai_gallery_confirm_row( 'email', 'green', __( 'An email says the photos are ready', 'mankai-crm' ) ) : mankai_gallery_confirm_row( 'email', 'grey', __( 'No email goes out', 'mankai-crm' ), $why ),
		mankai_gallery_confirm_workflow_row( 'gallery_delivered' ),
		$session && 'delivered' !== (string) get_post_meta( $session, 'mankai_session_status', true ) ? mankai_gallery_confirm_row( 'calendar-alt', 'blue', __( 'The session is marked delivered', 'mankai-crm' ) ) : null,
		empty( $gallery['print_ordering_enabled'] ) ? mankai_gallery_confirm_row( 'cart', 'blue', __( 'Print ordering turns on', 'mankai-crm' ) ) : null,
		'' !== $past ? mankai_gallery_confirm_row( 'clock', 'amber', __( 'Its closing date has passed', 'mankai-crm' ), $past ) : mankai_gallery_confirm_row( 'clock', 'grey', mankai_portal_gallery_expiry_package_note( $gallery_id, (array) $gallery ) ),
		mankai_gallery_confirm_row( 'lock', 'amber', __( 'Can’t be undone', 'mankai-crm' ) ),
	);
	return array_values( array_filter( $rows, static fn( $row ) => is_array( $row ) && '' !== $row['line'] ) );
}

/**
 * The Deliver dialog (the shared choice dialog, src/shell/choice-dialog.php): the question about
 * the proofs when it is due, then what delivering does and the button that does it.
 *
 * @param int $gallery_id Gallery post ID.
 * @return string HTML; '' without the choice dialog.
 */
function mankai_gallery_deliver_dialog_html( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	$gallery    = mankai_portal_get_gallery( $gallery_id );
	if ( ! $gallery || ! function_exists( 'mankai_admin_portal_render_choice_dialog' ) ) {
		return '';
	}
	$panes = array();
	if ( mankai_gallery_deliver_question_due( $gallery_id ) ) {
		$panes['proofs'] = mankai_gallery_deliver_question_pane( $gallery_id, $gallery );
		$panes['remove'] = mankai_gallery_deliver_confirm_pane( $gallery_id, $gallery, 'remove', true );
	}
	$panes['keep'] = mankai_gallery_deliver_confirm_pane( $gallery_id, $gallery, 'keep', isset( $panes['proofs'] ) );
	ob_start();
	mankai_admin_portal_render_choice_dialog(
		array(
			'id'    => 'cp-g-deliver-dialog',
			'label' => __( 'Deliver gallery', 'mankai-crm' ),
			'panes' => $panes,
		)
	);
	return (string) ob_get_clean();
}

/**
 * The dialog's first pane when the proofs are still in the gallery: take them out, or leave them.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $gallery    Gallery record.
 * @return array<string,mixed> A choice dialog pane.
 */
function mankai_gallery_deliver_question_pane( $gallery_id, array $gallery ) {
	$record = mankai_gallery_pick_record( $gallery_id );
	$live   = mankai_gallery_visible_rows( (array) mankai_portal_get_gallery_images( $gallery_id ) );
	$added  = array_values( array_filter( $live, static fn( $row ) => ! mankai_gallery_pick_record_has( $record, absint( $row['blob_id'] ?? 0 ), absint( $row['attachment_id'] ?? 0 ) ) ) );
	$count  = count( $live ) - count( $added );
	$user   = get_userdata( absint( $gallery['client_user_id'] ?? 0 ) );
	$who    = $user ? mankai_gallery_first_name( $user ) : __( 'Your client', 'mankai-crm' );
	return array(
		/* translators: %d: number of proofs still in the gallery */
		'title' => sprintf( _n( '%d proof is still in this gallery', '%d proofs are still in this gallery', $count, 'mankai-crm' ), $count ),
		'lede'  => __( 'So is what you added since the picks came in. What should be in the gallery when you deliver it?', 'mankai-crm' ),
		'cards' => array(
			array(
				'title'  => __( 'Only what I added', 'mankai-crm' ),
				/* translators: 1: number of proofs, 2: the client's first name, or "Your client", 3: what was added, e.g. "30 photos" */
				'text'   => sprintf( _n( 'The %1$d proof comes out first and is kept on this site. %2$s gets %3$s.', 'The %1$d proofs come out first and are kept on this site. %2$s gets %3$s.', $count, 'mankai-crm' ), $count, $who, mankai_gallery_media_count_text( $added ) ),
				'illust' => 'culling-photos',
				'tone'   => 'sand',
				'go'     => 'remove',
			),
			array(
				'title'  => __( 'Everything in it', 'mankai-crm' ),
				/* translators: 1: the client's first name, or "Your client", 2: what the gallery holds, e.g. "42 photos" */
				'text'   => sprintf( __( 'Nothing comes out. %1$s gets all of it: %2$s.', 'mankai-crm' ), $who, mankai_gallery_media_count_text( $live ) ),
				'illust' => 'gallery-ready',
				'tone'   => 'sage',
				'go'     => 'keep',
			),
		),
	);
}

/**
 * The dialog's last pane: what delivering does, and Deliver.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $gallery    Gallery record.
 * @param string              $proofs     'remove' or 'keep': what the Deliver button sends.
 * @param bool                $has_back   Whether the question came first (Back instead of Cancel).
 * @return array<string,mixed> A choice dialog pane.
 */
function mankai_gallery_deliver_confirm_pane( $gallery_id, array $gallery, $proofs, $has_back ) {
	$rows = mankai_gallery_deliver_rows( $gallery_id, $proofs );
	// A note for the email, when delivering sends one (send-note.php).
	$field = mankai_gallery_deliver_email_fact( $gallery )[0] ? mankai_gallery_send_note_field_html( $gallery, 'deliver-' . $proofs, 'note', __( 'For example: thank you, these were a joy to make.', 'mankai-crm' ) ) : '';
	// What the client gets: everything in the gallery now (their own view may still be frozen on the proofs), less the proofs when those come out first.
	$gets = mankai_gallery_visible_rows( (array) mankai_portal_get_gallery_images( $gallery_id ) );
	if ( 'remove' === $proofs && mankai_gallery_deliver_question_due( $gallery_id ) ) {
		$record = mankai_gallery_pick_record( $gallery_id );
		$gets   = array_values( array_filter( $gets, static fn( $row ) => ! mankai_gallery_pick_record_has( $record, absint( $row['blob_id'] ?? 0 ), absint( $row['attachment_id'] ?? 0 ) ) ) );
	}
	$count = $gets ? mankai_gallery_media_count_text( $gets ) : '';
	return array(
		'title'  => __( 'Deliver this gallery?', 'mankai-crm' ),
		'body'   => static function () use ( $gallery_id, $gallery, $rows, $field, $count ) {
			mankai_gallery_confirm_body( $gallery_id, $gallery, $rows, $field, $count ); // confirm-dialog.php.
		},
		'footer' => static function () use ( $proofs, $has_back ) {
			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- the icons are fixed SVG strings.
			if ( $has_back ) {
				echo '<button type="button" class="crm-btn crm-btn--secondary" data-cp-choice-dialog-go="proofs">' . mankai_admin_portal_choice_dialog_icon( 'chevron-left' ) . '<span>' . esc_html__( 'Back', 'mankai-crm' ) . '</span></button>';
			} else {
				echo '<button type="button" class="crm-btn crm-btn--secondary" data-cp-choice-dialog-close>' . esc_html__( 'Cancel', 'mankai-crm' ) . '</button>';
			}
			echo '<button type="button" class="crm-btn crm-btn--success" data-cp-g-deliver="' . esc_attr( $proofs ) . '" data-busy="' . esc_attr__( 'Delivering…', 'mankai-crm' ) . '">' . mankai_admin_portal_choice_dialog_icon( 'check' ) . '<span>' . esc_html__( 'Deliver gallery', 'mankai-crm' ) . '</span></button>';
			// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		},
	);
}

/**
 * The session page's Deliver panel (renderer.php): what delivering does, a paragraph each, above
 * its button. The panel is drawn when it is opened, so the counts are current.
 *
 * @param int $gallery_id Gallery post ID.
 * @return void
 */
function mankai_gallery_deliver_panel_facts( $gallery_id ) {
	foreach ( mankai_gallery_deliver_lines( $gallery_id, 'keep' ) as $line ) {
		echo '<p class="cp-form-section__desc">' . esc_html( $line ) . '</p>';
	}
}

/**
 * The attributes that make the Deliver panel's form ask before it is sent (the shell's dialog reads
 * them, assets/js/cp-portal-dialog.js): what the client gets, the email, and that it can't be undone.
 *
 * @param int $gallery_id Gallery post ID.
 * @return string Escaped attributes with a leading space; '' for no gallery.
 */
function mankai_gallery_deliver_form_confirm_attrs( $gallery_id ) {
	$gallery = mankai_portal_get_gallery( $gallery_id );
	$lines   = mankai_gallery_deliver_lines( $gallery_id, 'keep' );
	if ( ! $gallery || ! $lines ) {
		return '';
	}
	$title = '' !== trim( (string) ( $gallery['post_title'] ?? '' ) ) ? (string) $gallery['post_title'] : __( 'Untitled gallery', 'mankai-crm' );
	$words = array( (string) $lines[0], mankai_gallery_deliver_email_fact( $gallery )[1], (string) end( $lines ) );
	/* translators: %s: gallery title */
	return ' data-cp-confirm="' . esc_attr( implode( ' ', array_unique( $words ) ) ) . '" data-cp-confirm-title="' . esc_attr( sprintf( __( 'Deliver “%s”?', 'mankai-crm' ), $title ) ) . '" data-cp-confirm-ok="' . esc_attr__( 'Deliver gallery', 'mankai-crm' ) . '"';
}

/**
 * What the editor says after a delivery: that it is delivered, whether the client was emailed, and
 * that the note went with the email when the delivery this request made sent one (send-note.php;
 * only the Deliver dialog takes a note, and its request is the one that says this).
 *
 * @param int $gallery_id Gallery post ID.
 * @return string Plain text.
 */
function mankai_gallery_delivered_notice_text( $gallery_id ) {
	$gallery = mankai_portal_get_gallery( $gallery_id );
	if ( ! $gallery ) {
		return '';
	}
	$note = mankai_gallery_send_note_went( $gallery_id, 'gallery_delivered' ) ? ' ' . __( 'Your note went with it.', 'mankai-crm' ) : '';
	return mankai_gallery_deliver_email_fact( $gallery, true )[1] . $note;
}
