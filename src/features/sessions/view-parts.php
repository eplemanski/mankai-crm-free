<?php
/**
 * The session view's parts that are computed apart from their markup: each has a function that reads its data and a
 * function that prints markup from that data, and the view asks mankai_portal_session_view_part() for it. The PHP
 * page prints the markup; a screen that draws a part itself gets an empty placeholder in its place. The printer is the
 * shared one for view `session` (mankai_workspace_view_part(), src/features/workspace/view-parts.php).
 *
 * Moved so far: the Notes card and the Activity card (the side column). The plan for the rest is
 * docs/implementation/browser-app/screens/sessions-view-data.md.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/workspace/view-parts.php'; // The shared part printer.

/**
 * One part of the session view: its markup, or, for a screen that draws the part itself, a placeholder.
 *
 * @param string              $kind  The part (session-notes, session-activity, gallery, ...).
 * @param array<string,mixed> $data  The part's data (its data function).
 * @param callable            $render ( array $data ): string, the part's markup.
 * @return string Escaped markup.
 */
function mankai_portal_session_view_part( $kind, array $data, $render ) {
	return mankai_workspace_view_part( 'session', $kind, $data, $render );
}

/**
 * The Notes card's data: the note's text with its tags stripped, '' when there is none (a whitespace-only note counts
 * as none).
 *
 * @param array<string,mixed> $meta The session's meta (mankai_portal_admin_session_view_record_urls()).
 * @return array{text:string}
 */
function mankai_portal_session_notes_card_data( array $meta ) {
	$raw = (string) ( $meta['session_notes'] ?? $meta['internal_notes'] ?? '' );
	return array( 'text' => trim( wp_strip_all_tags( $raw ) ) );
}

/**
 * The Notes card's markup.
 *
 * @param array{text:string} $data mankai_portal_session_notes_card_data().
 * @return string Escaped markup.
 */
function mankai_portal_session_render_notes_card( array $data ) {
	$text  = (string) $data['text'];
	$html  = '<section class="cp-sv-side-card cp-sv-side-card--notes" aria-labelledby="cp-sv-side-notes-heading">';
	$html .= '<div class="cp-sv-side-card__head">';
	$html .= '<h2 id="cp-sv-side-notes-heading" class="cp-sv-side-card__title">' . esc_html__( 'Notes', 'mankai-crm' ) . '</h2>';
	$html .= '' !== $text ? mankai_admin_portal_edit_pill( __( 'Edit', 'mankai-crm' ), 'cp-sv-panel-trigger', array( 'data-cp-panel' => 'notes' ) ) : '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm cp-sv-panel-trigger" data-cp-panel="notes">' . esc_html__( '+ Add a note', 'mankai-crm' ) . '</button>';
	$html .= '</div>';
	$html .= '<div class="cp-sv-side-card__body">';
	if ( '' !== $text ) {
		// esc_html() then nl2br(), which only ever adds <br> tags.
		$html .= '<p class="cp-sv-side-notes__text">' . nl2br( esc_html( $text ) ) . '</p>';
	} else {
		$html .= '<p class="cp-sv-side-card__muted">' . esc_html__( 'No notes yet.', 'mankai-crm' ) . '</p>';
	}
	return $html . '</div></section>';
}

/**
 * Drop low-signal system events from the activity log (creation, status changes, quote approvals).
 *
 * @param array<int,array<string,mixed>> $rows Activity rows.
 * @return array<int,array<string,mixed>>
 */
function mankai_sv_activity_filter_noise( array $rows ) {
	$drop = array(
		'project_created',
		'session_created',
		'project_status_changed',
		'session_status_changed',
		'quote_created',
		'quote_approved',
	);
	return array_values(
		array_filter(
			$rows,
			static function ( $row ) use ( $drop ) {
				$t = isset( $row['type'] ) ? (string) $row['type'] : '';
				return ! in_array( $t, $drop, true );
			}
		)
	);
}

/**
 * Colour family for an activity row's icon circle. Keys off the activity
 * type slug itself (payment_received, document_signed, …) rather than the
 * dashicon mankai_portal_activity_type_dashicon() picks for it, so two types that
 * happen to share a glyph (e.g. every *_status_changed row uses the same
 * "admin-post" icon) can still land in different colours.
 *
 * @param string $type Raw activity type slug.
 * @return string One of money|document|gallery|schedule|message|task|default.
 */
function mankai_sv_activity_icon_family( $type ) {
	$type  = sanitize_key( (string) $type );
	$rules = array(
		'money'    => array( 'payment', 'invoice', 'refund', 'gift_card', 'coupon', 'print_order' ),
		'document' => array( 'document', 'contract', 'questionnaire', 'intake', 'contact_form', 'quote' ),
		'gallery'  => array( 'gallery' ),
		'schedule' => array( 'session', 'appointment', 'booking' ),
		'message'  => array( 'conversation', 'email', 'support_request' ),
		'task'     => array( 'action_item', 'milestone', 'lead', 'project', 'manual_update', 'task' ),
	);
	foreach ( $rules as $family => $needles ) {
		foreach ( $needles as $needle ) {
			if ( '' !== $type && false !== strpos( $type, $needle ) ) {
				return $family;
			}
		}
	}
	return 'default';
}

/**
 * The Activity card's data: the five newest rows that matter (the log without its low-signal events) and, when there
 * are more, the label of the button that opens them all.
 *
 * @param int $session_id Session post ID.
 * @return array{rows:array<int,array<string,string>>,all_label:string} Each row: title, time (as the log shows it),
 *                                                                       desc (tags stripped, at most 40 words),
 *                                                                       icon (a dashicon class), family.
 */
function mankai_portal_session_activity_card_data( $session_id ) {
	$raw  = function_exists( 'mankai_portal_get_session_activity' ) ? mankai_portal_get_session_activity( $session_id, 200 ) : array();
	$all  = mankai_sv_activity_filter_noise( $raw );
	$rows = array();
	foreach ( array_slice( $all, 0, 5 ) as $act ) {
		$desc = isset( $act['description'] ) ? trim( wp_strip_all_tags( (string) $act['description'] ) ) : '';
		if ( '' !== $desc ) {
			$desc = wp_trim_words( $desc, 40, '…' );
		}
		$type   = isset( $act['type'] ) ? (string) $act['type'] : '';
		$rows[] = array(
			'title'  => isset( $act['title'] ) ? (string) $act['title'] : '',
			'time'   => isset( $act['relative_time'] ) ? (string) $act['relative_time'] : '',
			'desc'   => $desc,
			'icon'   => function_exists( 'mankai_portal_activity_type_dashicon' ) ? mankai_portal_activity_type_dashicon( $type ) : 'dashicons-marker',
			'family' => mankai_sv_activity_icon_family( $type ),
		);
	}
	return array(
		'rows'      => $rows,
		/* translators: %d: total number of activity entries */
		'all_label' => count( $all ) > 5 ? sprintf( __( 'View all (%d)', 'mankai-crm' ), count( $all ) ) : '',
	);
}

/**
 * The Activity card's markup.
 *
 * @param array{rows:array<int,array<string,string>>,all_label:string} $data mankai_portal_session_activity_card_data().
 * @return string Escaped markup.
 */
function mankai_portal_session_render_activity_card( array $data ) {
	$html  = '<section class="cp-sv-side-card cp-sv-side-card--activity" aria-labelledby="cp-sv-side-activity-heading">';
	$html .= '<div class="cp-sv-side-card__head">';
	$html .= '<h2 id="cp-sv-side-activity-heading" class="cp-sv-side-card__title">' . esc_html__( 'Activity', 'mankai-crm' ) . '</h2>';
	if ( '' !== $data['all_label'] ) {
		$html .= '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm cp-sv-panel-trigger" data-cp-panel="activity" data-cp-panel-title="' . esc_attr__( 'Activity', 'mankai-crm' ) . '">' . esc_html( $data['all_label'] ) . '</button>';
	}
	$html .= '</div>';
	$html .= '<div class="cp-sv-side-card__body">';
	if ( empty( $data['rows'] ) ) {
		$html .= '<p class="cp-sv-side-card__muted">' . esc_html__( 'No activity yet.', 'mankai-crm' ) . '</p>';
	} else {
		$html .= '<ul class="cp-sv-side-activity" role="list">';
		foreach ( $data['rows'] as $row ) {
			$html .= '<li class="cp-sv-side-activity__row">';
			$html .= '<span class="cp-sv-side-activity__icon cp-sv-side-activity__icon--' . esc_attr( $row['family'] ) . '" aria-hidden="true"><span class="dashicons ' . esc_attr( $row['icon'] ) . '"></span></span>';
			$html .= '<div class="cp-sv-side-activity__main">';
			$html .= '<p class="cp-sv-side-activity__title">' . esc_html( $row['title'] ) . '</p>';
			if ( '' !== $row['time'] ) {
				$html .= '<p class="cp-sv-side-activity__time">' . esc_html( $row['time'] ) . '</p>';
			}
			if ( '' !== $row['desc'] ) {
				$html .= '<p class="cp-sv-side-activity__desc">' . esc_html( $row['desc'] ) . '</p>';
			}
			$html .= '</div></li>';
		}
		$html .= '</ul>';
	}
	return $html . '</div></section>';
}

/**
 * The Client gallery card's head pill: the outcome-toned classes this route's own CSS styles (success, warning, info,
 * neutral), never the gallery's own domain-slug classes, which have no rule here. Waiting on the client folds into the
 * pill itself.
 *
 * @param string $status        Gallery status (draft|published|delivered|archived).
 * @param string $status_label  The status in words.
 * @param bool   $awaiting_sels Whether the client's picks are still to come.
 * @return array{class:string,label:string}
 */
function mankai_portal_session_gallery_pill( $status, $status_label, $awaiting_sels ) {
	if ( 'delivered' === $status ) {
		return array(
			'class' => 'success',
			'label' => $status_label,
		);
	}
	if ( 'published' === $status ) {
		return $awaiting_sels
			? array(
				'class' => 'warning',
				'label' => __( 'Awaiting selections', 'mankai-crm' ),
			)
			: array(
				'class' => 'info',
				'label' => $status_label,
			);
	}
	// Draft, archived, or anything else yet to exist: a calm neutral pill, never a blank one.
	return array(
		'class' => 'neutral',
		'label' => $status_label,
	);
}

/**
 * The Client gallery card's one quiet meta line, true for the gallery's actual state.
 *
 * @param int    $gallery_id   Gallery post ID.
 * @param string $status       Gallery status.
 * @param string $delivered_at The stored delivery time ('' when not delivered).
 * @return string
 */
function mankai_portal_session_gallery_meta_text( $gallery_id, $status, $delivered_at ) {
	// Real photo count, never the gallery's `image_count` meta (nothing writes it, and a blob-stored image has no
	// attachment, so counting thumbnails undercounts). No hidden videos (media-kind.php).
	$images = function_exists( 'mankai_gallery_visible_rows' ) ? mankai_gallery_visible_rows( (array) mankai_portal_get_gallery_images( $gallery_id ) ) : array();
	if ( count( $images ) < 1 ) {
		return __( 'No photos uploaded yet.', 'mankai-crm' );
	}
	$count = function_exists( 'mankai_gallery_media_count_text' ) ? mankai_gallery_media_count_text( $images ) : ''; // "12 photos and 2 videos".
	if ( $delivered_at ) {
		/* translators: 1: what the gallery holds, e.g. "12 photos and 2 videos", 2: delivered date */
		return sprintf( __( '%1$s · Delivered %2$s', 'mankai-crm' ), $count, mankai_portal_client_date_wall( 'short_year', strtotime( $delivered_at ) ) );
	}
	$published_at = (string) get_post_meta( $gallery_id, 'mankai_published_at', true );
	$published    = ( '' !== $published_at && function_exists( 'mankai_portal_format_relative_time' ) ) ? mankai_portal_format_relative_time( $published_at ) : '';
	if ( 'published' === $status && '' !== $published ) {
		/* translators: 1: what the gallery holds, e.g. "12 photos and 2 videos", 2: relative time since publish, e.g. "2 days ago" */
		return sprintf( __( '%1$s · Published %2$s', 'mankai-crm' ), $count, $published );
	}
	/* translators: %s: what the gallery holds so far, e.g. "12 photos and 2 videos" */
	return sprintf( __( '%s uploaded', 'mankai-crm' ), $count );
}

/**
 * The Client gallery card's data.
 *
 * @param int                 $session_id Session post ID.
 * @param array<string,mixed> $view       The view's values: gallery_id, gallery_status, gallery_title, gallery_delivered_at,
 *                                        gallery_url, shell_terminal (the session is over) and type_data.
 * @return array{has:bool,pill:?array{class:string,label:string},name:string,url:string,meta:string,due:?array{text:string,late:bool},create_url:string,deliver_url:string}
 *         Plain text (nothing escaped). With no gallery only `due` and `create_url` are set.
 */
function mankai_portal_session_gallery_card_data( $session_id, array $view ) {
	$gallery_id = absint( $view['gallery_id'] ?? 0 );
	$status     = (string) ( $view['gallery_status'] ?? '' );
	$due        = function_exists( 'mankai_portal_session_gallery_due_data' )
		? mankai_portal_session_gallery_due_data( $session_id, is_array( $view['type_data'] ?? null ) ? $view['type_data'] : array() )
		: null;
	$data       = array(
		'has'         => (bool) $gallery_id,
		'pill'        => null,
		'name'        => '',
		'url'         => '',
		'meta'        => '',
		'due'         => $due,
		'create_url'  => '',
		'deliver_url' => '',
	);
	if ( ! $gallery_id ) {
		$data['create_url'] = function_exists( 'mankai_portal_session_create_gallery_url' ) ? (string) mankai_portal_session_create_gallery_url( $session_id ) : '';
		return $data;
	}
	$label    = function_exists( 'mankai_get_gallery_status_label' ) ? mankai_get_gallery_status_label( $status ) : $status;
	$awaiting = function_exists( 'mankai_portal_gallery_requires_selection_submit_before_deliver' ) && mankai_portal_gallery_requires_selection_submit_before_deliver( $gallery_id );
	$pill     = mankai_portal_session_gallery_pill( $status, (string) $label, $awaiting );
	$url      = (string) ( $view['gallery_url'] ?? '' );

	$data['pill'] = '' !== $pill['label'] ? $pill : null;
	$data['name'] = (string) ( $view['gallery_title'] ?? '' );
	$data['url']  = $url;
	$data['meta'] = mankai_portal_session_gallery_meta_text( $gallery_id, $status, (string) ( $view['gallery_delivered_at'] ?? '' ) );
	// Proofing galleries deliver in place too, once the client's picks are in.
	$data['deliver_url'] = ( empty( $view['shell_terminal'] ) && 'published' === $status && ! $awaiting ) ? $url . '#deliver' : '';
	return $data;
}

/**
 * The Client gallery card's markup.
 *
 * @param array<string,mixed> $data mankai_portal_session_gallery_card_data().
 * @return string Escaped markup.
 */
function mankai_portal_session_render_gallery_card( array $data ) {
	$html  = '<section class="cp-sv-side-card cp-sv-side-card--gallery" aria-labelledby="cp-sv-sess-gal-heading">';
	$html .= '<div class="cp-sv-side-card__head">';
	$html .= '<h2 id="cp-sv-sess-gal-heading" class="cp-sv-side-card__title">' . esc_html__( 'Client gallery', 'mankai-crm' ) . '</h2>';
	if ( $data['pill'] ) {
		$html .= '<span class="cp-admin-status cp-admin-status--' . esc_attr( $data['pill']['class'] ) . '">' . esc_html( $data['pill']['label'] ) . '</span>';
	}
	$html .= '</div><div class="cp-sv-side-card__body">';
	$due   = $data['due'] ? mankai_portal_session_gallery_due_html( $data['due'] ) : '';
	if ( ! $data['has'] ) {
		$html .= '<p class="cp-sv-side-card__lede">' . esc_html__( 'Deliver the finished photos in a private gallery.', 'mankai-crm' ) . '</p>' . $due;
		if ( $data['create_url'] ) {
			// Create gallery makes the gallery and opens its editor: a link, no panel.
			$html .= '<div class="cp-sv-side-card__acts"><a class="crm-btn crm-btn--primary crm-btn--sm" href="' . esc_url( $data['create_url'] ) . '">' . esc_html__( 'Create gallery', 'mankai-crm' ) . '</a></div>';
		}
		return $html . '</div></section>';
	}
	// Primary line: just the name, linked; the pill is in the head.
	$html .= '<p class="cp-sv-side-gallery__title-row">';
	$html .= $data['url'] ? '<a class="cp-sv-side-gallery__name" href="' . esc_url( $data['url'] ) . '">' . esc_html( $data['name'] ) . '</a>' : '<span class="cp-sv-side-gallery__name">' . esc_html( $data['name'] ) . '</span>';
	$html .= '</p><p class="cp-sv-side-card__muted">' . esc_html( $data['meta'] ) . '</p>' . $due;
	// Actions last: Open gallery always, Deliver only when it is available (it opens the gallery's Deliver dialog).
	$html .= '<div class="cp-sv-side-card__acts"><a class="crm-btn crm-btn--secondary crm-btn--sm" href="' . esc_url( $data['url'] ) . '">' . esc_html__( 'Open gallery', 'mankai-crm' ) . '</a>';
	if ( $data['deliver_url'] ) {
		$html .= '<a href="' . esc_url( $data['deliver_url'] ) . '" class="crm-btn crm-btn--primary crm-btn--sm cp-sv-gallery-deliver-btn">' . esc_html__( 'Deliver', 'mankai-crm' ) . '</a>';
	}
	return $html . '</div></div></section>';
}
