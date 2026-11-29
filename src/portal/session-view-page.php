<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/session-view-page-data.php';
require_once __DIR__ . '/session-view-page-sections.php';

/**
 * Live client-portal session view (flat Home language).
 *
 * Three surfaces: a centered page head outside any card, one hero panel with
 * hairline bands, and one content panel wearing its tab pills on the rim.
 * Gallery and the old Deliverables tab are one "Your photos" tab. A completed
 * questionnaire gets its own tab; the signed contract stays in Documents.
 */
function mankai_portal_svp_tabs() {
	return array( 'info', 'photos', 'questionnaire', 'documents', 'payments' );
}

/**
 * Resolve the active tab. The pre-redesign gallery and deliverables tab names stay as aliases for photos:
 * those tabs were links the client page drew (?cp_sess_tab=deliverables), and CHANGELOG.md (1.1.0, "Session tabs
 * are four, not five") records that old links of both names still land on Your photos.
 *
 * @param string $raw Requested tab key.
 * @return string
 */
function mankai_portal_svp_active_tab( $raw ) {
	$raw = sanitize_key( (string) $raw );
	if ( in_array( $raw, array( 'gallery', 'deliverables' ), true ) ) {
		return 'photos';
	}
	return in_array( $raw, mankai_portal_svp_tabs(), true ) ? $raw : 'info';
}

/**
 * Plain-text distance between a session date and today.
 *
 * @param int $date_ts     Session date timestamp.
 * @param int $today_start Start of today.
 * @return string
 */
function mankai_portal_svp_relative( $date_ts, $today_start ) {
	$date_ts     = (int) $date_ts;
	$today_start = (int) $today_start;
	if ( ! $date_ts ) {
		return '';
	}

	$day_len = defined( 'DAY_IN_SECONDS' ) ? (int) DAY_IN_SECONDS : 86400;
	$diff    = (int) floor( ( $date_ts - $today_start ) / $day_len );

	if ( 0 === $diff ) {
		return __( 'Today', 'mankai-crm' );
	}
	if ( $diff > 0 ) {
		return sprintf(
			/* translators: %d: number of days until the session */
			_n( 'In %d day', 'In %d days', $diff, 'mankai-crm' ),
			$diff
		);
	}

	$ago = abs( $diff );
	return sprintf(
		/* translators: %d: number of days since the session */
		_n( '%d day ago', '%d days ago', $ago, 'mankai-crm' ),
		$ago
	);
}

/**
 * Next payment due date for progress and payments copy.
 *
 * @param int $session_id Session post ID.
 * @return array{due_date_lbl:string,due_overdue:bool,due_soon:bool}
 */
function mankai_portal_svp_payment_due( $session_id ) {
	$session_id = absint( $session_id );
	$out        = array(
		'due_date_lbl' => '',
		'due_overdue'  => false,
		'due_soon'     => false,
	);
	if ( ! $session_id ) {
		return $out;
	}

	$dt = null;
	if ( function_exists( 'mankai_portal_calc_next_due_date' ) ) {
		$next  = mankai_portal_calc_next_due_date( $session_id );
		$maybe = $next['date'] ?? null;
		if ( $maybe instanceof DateTimeInterface ) {
			$dt = $maybe;
		} else {
			$label = sanitize_text_field( (string) ( $next['label'] ?? '' ) );
			if ( '' !== $label && preg_match( '/\d/', $label ) ) {
				$out['due_date_lbl'] = $label;
			}
		}
	}

	if ( ! $dt instanceof DateTimeInterface ) {
		$raw = sanitize_text_field( (string) get_post_meta( $session_id, 'mankai_payment_due_date', true ) );
		if ( '' !== $raw && function_exists( 'mankai_portal_parse_date_ymd' ) ) {
			$parsed = mankai_portal_parse_date_ymd( $raw );
			if ( $parsed instanceof DateTimeInterface ) {
				$dt = $parsed;
			}
		} elseif ( '' !== $raw && preg_match( '/^\d{4}-\d{2}-\d{2}/', $raw ) ) {
			$parsed = date_create_immutable( substr( $raw, 0, 10 ) );
			if ( $parsed instanceof DateTimeInterface ) {
				$dt = $parsed;
			}
		}
	}

	$out['due_overdue'] = function_exists( 'mankai_portal_is_overdue' ) && mankai_portal_is_overdue( $session_id );
	$out['due_soon']    = ! $out['due_overdue'] && function_exists( 'mankai_portal_is_payment_due_soon' ) && mankai_portal_is_payment_due_soon( $session_id );

	if ( ! $dt instanceof DateTimeInterface ) {
		return $out;
	}

	$out['due_date_lbl'] = function_exists( 'mankai_portal_date_i18n' )
		? (string) mankai_portal_date_i18n( $dt )
		: mankai_portal_client_date( 'long', $dt->getTimestamp(), $dt->getTimezone() );

	return $out;
}

/**
 * Session progress steps: booking through delivery, including pre-session items.
 *
 * @param array<string, mixed> $snap      Session snapshot.
 * @param array<string, mixed> $type_data Session type config.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_svp_steps( $snap, $type_data ) {
	$session_id = absint( $snap['session_id'] ?? 0 );
	$tol        = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$total      = (float) ( $snap['total'] ?? 0 );
	$remaining  = (float) ( $snap['remaining'] ?? 0 );
	$retainer   = (float) ( $snap['retainer'] ?? 0 );
	$status     = sanitize_key( (string) ( $snap['status'] ?? '' ) );
	$gallery_id = absint( $snap['gallery_id'] ?? 0 );

	$paid_done = ( $remaining <= $tol )
		|| (bool) get_post_meta( $session_id, 'mankai_booking_paid_in_full', true )
		|| 'paid' === $status;

	$retainer_paid = (bool) get_post_meta( $session_id, 'mankai_retainer_paid', true )
		|| ( $retainer > 0 && (float) ( $snap['retainer_paid_amount'] ?? 0 ) >= ( $retainer - $tol ) );

	// The gallery step completes on delivery only - a published proof is not "ready".
	$gallery_delivered = $gallery_id
		&& 'delivered' === (string) get_post_meta( $gallery_id, 'mankai_gallery_status', true );

	$picks_wanted = $gallery_id
		&& function_exists( 'mankai_portal_gallery_needs_client_selections' )
		&& mankai_portal_gallery_needs_client_selections( $gallery_id );
	$picks_done   = $gallery_id && (bool) get_post_meta( $gallery_id, 'mankai_selections_submitted', true );

	$contract_attached = function_exists( 'mankai_portal_doc_entity_has_contract_instance' )
		? mankai_portal_doc_entity_has_contract_instance( $session_id )
		: false;
	if ( ! $contract_attached ) {
		foreach ( (array) get_post_meta( $session_id, '_mankai_doc_instances', true ) as $inst ) {
			if ( is_array( $inst ) && 'contract' === ( $inst['type'] ?? '' ) ) {
				$contract_attached = true;
				break;
			}
		}
	}

	$quest_ref = (string) get_post_meta( $session_id, '_mankai_questionnaire_form_id', true );

	$date_ts = 0;
	$raw_day = (string) ( $snap['session_date'] ?? '' );
	if ( '' !== $raw_day && function_exists( 'mankai_portal_session_date_local_timestamp' ) ) {
		$date_ts = (int) mankai_portal_session_date_local_timestamp( $raw_day );
	} elseif ( '' !== $raw_day ) {
		$date_ts = (int) strtotime( $raw_day );
	}
	$today            = function_exists( 'mankai_portal_sess_list_today_start' ) ? (int) mankai_portal_sess_list_today_start() : (int) strtotime( 'today' );
	$session_day_done = in_array( $status, array( 'completed', 'delivered' ), true )
		|| ( $date_ts > 0 && $date_ts < $today );

	$steps = array(
		array(
			'key'        => 'booked',
			'label'      => __( 'Booked', 'mankai-crm' ),
			'applicable' => true,
			'done'       => true,
		),
		array(
			'key'        => 'retainer',
			'label'      => __( 'Retainer', 'mankai-crm' ),
			'applicable' => ( $retainer > 0 || $retainer_paid ),
			'done'       => $retainer_paid,
		),
		array(
			'key'        => 'contract',
			'label'      => __( 'Contract', 'mankai-crm' ),
			'applicable' => ! empty( $snap['contract_signed'] ) || $contract_attached || ! empty( $type_data['contract_required'] ),
			'done'       => ! empty( $snap['contract_signed'] ),
		),
		array(
			'key'        => 'questionnaire',
			'label'      => __( 'Questionnaire', 'mankai-crm' ),
			'applicable' => ! empty( $snap['questionnaire_completed'] ) || ( '' !== $quest_ref && '0' !== $quest_ref ) || ! empty( $type_data['questionnaire_required'] ),
			'done'       => ! empty( $snap['questionnaire_completed'] ),
		),
		array(
			'key'        => 'paid',
			'label'      => __( 'Paid', 'mankai-crm' ),
			'applicable' => ( $total > $tol ),
			'done'       => $paid_done,
		),
		array(
			'key'        => 'complete',
			'label'      => __( 'Session day', 'mankai-crm' ),
			'applicable' => true,
			'done'       => $session_day_done,
		),
		array(
			'key'        => 'select_photos',
			'label'      => __( 'Choose photos', 'mankai-crm' ),
			'applicable' => ( $picks_wanted || $picks_done ),
			'done'       => $picks_done,
		),
		array(
			'key'        => 'delivered',
			'label'      => __( 'Gallery', 'mankai-crm' ),
			'applicable' => true,
			'done'       => $gallery_delivered,
		),
	);

	if ( function_exists( 'mankai_portal_journey_finalize_steps' ) ) {
		return (array) mankai_portal_journey_finalize_steps( $session_id, $steps );
	}

	return $steps;
}

/**
 * Count line and next-up sentence for the progress section.
 *
 * @param array<int, array<string, mixed>> $steps Finalized steps.
 * @return array{lead:string,count:string,pct:int}
 */
function mankai_portal_svp_progress_summary( $steps ) {
	$steps  = array_values( array_filter( (array) $steps, 'is_array' ) );
	$total  = count( $steps );
	$done_n = 0;
	$active = '';
	foreach ( $steps as $step ) {
		$state = sanitize_key( (string) ( $step['state'] ?? '' ) );
		if ( in_array( $state, array( 'done', 'waived' ), true ) ) {
			++$done_n;
		} elseif ( 'active' === $state && '' === $active ) {
			$active = (string) ( $step['label'] ?? '' );
		}
	}

	$pct = $total > 0 ? (int) round( ( 100 * $done_n ) / $total ) : 0;
	if ( $total > 0 && $done_n >= $total ) {
		$lead = __( 'You are all caught up on this session.', 'mankai-crm' );
	} elseif ( '' !== $active ) {
		$lead = sprintf(
			/* translators: %s: next milestone label */
			__( 'Up next is %s.', 'mankai-crm' ),
			strtolower( $active )
		);
	} else {
		$lead = __( 'Here is where things stand.', 'mankai-crm' );
	}

	return array(
		'lead'  => $lead,
		'count' => sprintf(
			/* translators: 1: completed steps, 2: total steps */
			__( '%1$d of %2$d complete', 'mankai-crm' ),
			$done_n,
			$total
		),
		'pct'   => $pct,
	);
}

/**
 * One-line status copy for a progress step.
 *
 * @param array<string, mixed> $step Step with key and state.
 * @param array<string, mixed> $ctx  when_line, relative, remaining_lbl.
 * @return string
 */
function mankai_portal_svp_progress_blurb( $step, $ctx = array() ) {
	$key      = sanitize_key( (string) ( $step['key'] ?? '' ) );
	$state    = sanitize_key( (string) ( $step['state'] ?? '' ) );
	$when     = sanitize_text_field( (string) ( $ctx['when_line'] ?? '' ) );
	$rel      = sanitize_text_field( (string) ( $ctx['relative'] ?? '' ) );
	$due      = sanitize_text_field( (string) ( $ctx['remaining_lbl'] ?? '' ) );
	$ret_lbl  = sanitize_text_field( (string) ( $ctx['retainer_lbl'] ?? '' ) );
	$due_on   = sanitize_text_field( (string) ( $ctx['due_date_lbl'] ?? '' ) );
	$overdue  = ! empty( $ctx['due_overdue'] );
	$due_soon = ! empty( $ctx['due_soon'] );

	if ( 'waived' === $state ) {
		return __( 'We skipped this one for your session.', 'mankai-crm' );
	}

	$done = ( 'done' === $state );
	$now  = ( 'active' === $state );

	switch ( $key ) {
		case 'booked':
			return __( 'You are reserved. This part is done.', 'mankai-crm' );
		case 'retainer':
			if ( $done ) {
				return __( 'The retainer is paid, so your date is held.', 'mankai-crm' );
			}
			if ( $now ) {
				return '' !== $ret_lbl
					? sprintf(
						/* translators: %s: retainer amount */
						__( 'This is the first payment of %s. It holds your date on the calendar.', 'mankai-crm' ),
						$ret_lbl
					)
					: __( 'This is the first payment. It holds your date on the calendar.', 'mankai-crm' );
			}
			return __( 'A small first payment holds the date. We will ask for it when it is time.', 'mankai-crm' );
		case 'contract':
			if ( $done ) {
				return __( 'You signed it. We have it on file.', 'mankai-crm' );
			}
			return $now
				? __( 'This is the agreement for the session. Please read it and sign when you can.', 'mankai-crm' )
				: __( 'If we need a signature, it will show up here.', 'mankai-crm' );
		case 'questionnaire':
			if ( $done ) {
				return __( 'We have your answers and will use them to plan the shoot.', 'mankai-crm' );
			}
			return $now
				? __( 'A short form about who is coming, what you want, and anything we should know.', 'mankai-crm' )
				: __( 'A few questions come after the earlier items, so we can plan the day.', 'mankai-crm' );
		case 'paid':
			if ( $done ) {
				return __( 'You are paid in full. Nothing else is owed on this session.', 'mankai-crm' );
			}
			$bits = array();
			if ( '' !== $due ) {
				$bits[] = sprintf(
					/* translators: %s: remaining balance */
					__( 'There is still %s left.', 'mankai-crm' ),
					$due
				);
			} else {
				$bits[] = __( 'There is still a balance on this session.', 'mankai-crm' );
			}
			if ( '' !== $due_on ) {
				if ( $overdue ) {
					$bits[] = sprintf(
						/* translators: %s: due date */
						__( 'It was due %s.', 'mankai-crm' ),
						$due_on
					);
				} elseif ( $due_soon ) {
					$bits[] = sprintf(
						/* translators: %s: due date */
						__( 'Payment is required soon. It is due %s.', 'mankai-crm' ),
						$due_on
					);
				} else {
					$bits[] = sprintf(
						/* translators: %s: due date */
						__( 'It is due %s.', 'mankai-crm' ),
						$due_on
					);
				}
			}
			return implode( ' ', $bits );
		case 'complete':
			if ( $done ) {
				return __( 'Session day already happened. Next we edit and get your photos ready.', 'mankai-crm' );
			}
			if ( __( 'Today', 'mankai-crm' ) === $rel ) {
				return $now
					? __( 'That is today. Show up as planned. We will take it from there.', 'mankai-crm' )
					: __( 'That is today, once the items above are done.', 'mankai-crm' );
			}
			return $now
				? __( 'This is the day we photograph you.', 'mankai-crm' )
				: __( 'This is the day we photograph you, after the items above.', 'mankai-crm' );
		case 'select_photos':
			if ( $done ) {
				return __( 'Your picks are in. We are editing them now.', 'mankai-crm' );
			}
			return $now
				? __( 'Open the gallery and heart the photos you want. Submit them and we will edit those.', 'mankai-crm' )
				: __( 'You will pick your favourites from the gallery once it is up.', 'mankai-crm' );
		case 'delivered':
			if ( $done ) {
				return __( 'Your photos are ready. Open the gallery whenever you want to look through them.', 'mankai-crm' );
			}
			return $now
				? __( 'We are editing now. We will email you when the gallery is up.', 'mankai-crm' )
				: __( 'After session day we edit, then your gallery shows up here.', 'mankai-crm' );
		default:
			return '';
	}
}

/**
 * Client-facing action on a step that still needs them.
 *
 * @param array<string, mixed> $step Step with key and state.
 * @param array<string, mixed> $ctx  contract_url, quest_url, pay_url, gallery_url.
 * @return array{label:string,url:string}
 */
function mankai_portal_svp_progress_cta( $step, $ctx = array() ) {
	if ( 'active' !== sanitize_key( (string) ( $step['state'] ?? '' ) ) ) {
		return array(
			'label' => '',
			'url'   => '',
		);
	}

	$key = sanitize_key( (string) ( $step['key'] ?? '' ) );
	$map = array(
		'contract'      => array( __( 'Sign now', 'mankai-crm' ), (string) ( $ctx['contract_url'] ?? '' ) ),
		'questionnaire' => array( _x( 'Start', 'button: start the questionnaire', 'mankai-crm' ), (string) ( $ctx['quest_url'] ?? '' ) ),
		'retainer'      => array( __( 'Pay now', 'mankai-crm' ), (string) ( $ctx['retainer_pay_url'] ?? $ctx['pay_url'] ?? '' ) ),
		'paid'          => array( __( 'Pay now', 'mankai-crm' ), (string) ( $ctx['pay_url'] ?? '' ) ),
		'select_photos' => array( __( 'Choose photos', 'mankai-crm' ), (string) ( $ctx['gallery_url'] ?? '' ) ),
		'delivered'     => array( __( 'Open gallery', 'mankai-crm' ), (string) ( $ctx['gallery_url'] ?? '' ) ),
	);
	if ( ! isset( $map[ $key ] ) || '' === $map[ $key ][1] ) {
		return array(
			'label' => '',
			'url'   => '',
		);
	}

	return array(
		'label' => $map[ $key ][0],
		'url'   => $map[ $key ][1],
	);
}

/**
 * Small inline icon for a details row.
 *
 * @param string $name cal|pin|clock|card|photo|chev.
 * @return string
 */
function mankai_portal_svp_prop_icon( $name ) {
	$name = sanitize_key( (string) $name );
	$svg  = array(
		'cal'   => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
		'pin'   => '<path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
		'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/>',
		'card'  => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
		'photo' => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/>',
		'chev'  => '<path d="M9 6l6 6-6 6"/>',
	);
	if ( ! isset( $svg[ $name ] ) ) {
		return '';
	}
	return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $svg[ $name ] . '</svg>';
}

/**
 * Details block: vertical progress plus fact rows in one section.
 *
 * @param array<int, array<string, mixed>> $steps Finalized steps.
 * @param array<string, mixed>             $ctx   Progress CTA context.
 * @param array<int, array<string, mixed>> $rows  Fact rows (label, value html, icon, go_url, go_label).
 * @return string
 */
function mankai_portal_svp_render_details( $steps, $ctx = array(), $rows = array() ) {
	unset( $rows );
	$progress = mankai_portal_svp_render_progress( $steps, $ctx );
	if ( '' === $progress ) {
		return '';
	}

	$sum   = mankai_portal_svp_progress_summary( $steps );
	$html  = '<section class="cp-svp-details" aria-labelledby="cp-svp-details-title">';
	$html .= '<div class="cp-svp-sect-head">';
	$html .= '<h2 id="cp-svp-details-title" class="cp-svp-label">' . esc_html__( 'Details', 'mankai-crm' ) . '</h2>';
	$html .= '<span class="cp-svp-count">' . esc_html( $sum['count'] ) . '</span>';
	$html .= '</div>';
	$html .= '<div class="cp-svp-progress">' . $progress . '</div>';
	$html .= '</section>';
	return $html;
}

/**
 * Render the vertical session progress list (no separate heading).
 *
 * @param array<int, array<string, mixed>> $steps Finalized steps.
 * @param array<string, mixed>             $ctx   Copy and CTA context.
 * @return string
 */
function mankai_portal_svp_render_progress( $steps, $ctx = array() ) {
	$steps = array_values( array_filter( (array) $steps, 'is_array' ) );
	if ( empty( $steps ) ) {
		return '';
	}

	$html = '<ol class="cp-svp-track">';

	foreach ( $steps as $step ) {
		$state = sanitize_key( (string) ( $step['state'] ?? 'pending' ) );
		$cls   = 'is-wait';
		if ( 'done' === $state ) {
			$cls = 'is-done';
		} elseif ( 'active' === $state ) {
			$cls = 'is-now';
		} elseif ( 'waived' === $state ) {
			$cls = 'is-skip';
		}

		$cta   = mankai_portal_svp_progress_cta( $step, $ctx );
		$blurb = mankai_portal_svp_progress_blurb( $step, $ctx );

		$html .= '<li class="' . esc_attr( $cls ) . '">';
		$html .= '<span class="cp-svp-track-mark" aria-hidden="true"></span>';
		$html .= '<div class="cp-svp-track-copy">';
		$html .= '<strong>' . esc_html( (string) ( $step['label'] ?? '' ) ) . '</strong>';
		if ( '' !== $blurb ) {
			$html .= '<p>' . esc_html( $blurb ) . '</p>';
		}
		$html .= '</div>';
		if ( '' !== $cta['url'] ) {
			$html .= '<a class="cp-svp-track-go" href="' . esc_url( $cta['url'] ) . '">' . esc_html( $cta['label'] ) . '</a>';
		}
		$html .= '</li>';
	}

	$html .= '</ol>';
	return $html;
}

/**
 * Gallery facts for the photos tab.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array<string, mixed>
 */
function mankai_portal_svp_gallery( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id || ! function_exists( 'mankai_portal_get_gallery' ) ) {
		return array();
	}

	$gallery = mankai_portal_get_gallery( $gallery_id );
	if ( empty( $gallery ) ) {
		return array();
	}

	$status = sanitize_key( (string) ( $gallery['gallery_status'] ?? '' ) );
	if ( ! in_array( $status, array( 'published', 'delivered' ), true ) ) {
		return array();
	}

	$images   = function_exists( 'mankai_gallery_client_rows' ) ? mankai_gallery_photo_rows( mankai_gallery_client_rows( $gallery_id, $gallery ) ) : array(); // What the client sees (galleries/client-view.php). The strip shows photos: no posters, none of a hidden video.
	$selected = 0;
	foreach ( $images as $image ) {
		if ( ! empty( $image['client_selected'] ) ) {
			++$selected;
		}
	}

	$context = function_exists( 'mankai_portal_gallery_build_image_context' ) ? (array) mankai_portal_gallery_build_image_context( $gallery_id, $gallery, false, '' ) : array();

	$previews = array();
	foreach ( array_slice( $images, 0, 12 ) as $image ) {
		$att_id  = absint( $image['attachment_id'] ?? 0 );
		$blob_id = absint( $image['blob_id'] ?? 0 );
		if ( ! $att_id && ! $blob_id ) {
			continue;
		}
		$url = '';
		$ctx = $context;
		if ( $blob_id ) {
			$ctx['blob_id'] = $blob_id;
		}
		if ( function_exists( 'mankai_portal_gallery_client_image_url' ) ) {
			$url = (string) mankai_portal_gallery_client_image_url( $gallery_id, $att_id, 'view', $ctx );
		}
		if ( '' === $url && $blob_id && function_exists( 'mankai_portal_gallery_client_display_urls' ) ) {
			$urls = mankai_portal_gallery_client_display_urls( $image );
			$url  = (string) ( ! empty( $urls['view'] ) ? $urls['view'] : $urls['thumb'] );
		}
		if ( '' === $url && $att_id && ! $blob_id && function_exists( 'wp_get_attachment_image_url' ) ) {
			$url = (string) wp_get_attachment_image_url( $att_id, 'medium_large' );
			$url = '' !== $url ? $url : (string) wp_get_attachment_image_url( $att_id, 'large' );
		}
		if ( '' === $url && ! $blob_id ) {
			$url = (string) ( $image['watermarked_url'] ?? $image['original_url'] ?? $image['thumbnail_url'] ?? '' );
		}
		if ( '' !== $url && ( ! $blob_id || ! function_exists( 'mankai_portal_gallery_url_is_public_upload' ) || ! mankai_portal_gallery_url_is_public_upload( $url ) ) ) {
			$previews[] = $url;
		}
	}

	return array(
		'id'        => $gallery_id,
		'status'    => $status,
		// The strip shows gallery photos, so it gets the gallery's photo protection (portal/gallery-protection.php).
		'protect'   => function_exists( 'mankai_portal_gallery_protect_photos' ) ? mankai_portal_gallery_protect_photos( $gallery, (bool) $previews ) : '',
		'count'     => mankai_portal_gallery_photo_count( $images ), // "Photos to browse": videos aren't photos (client-picks.php).
		'selected'  => $selected,
		'included'  => function_exists( 'mankai_portal_resolve_included_images_for_gallery' )
			? absint( mankai_portal_resolve_included_images_for_gallery( $gallery ) )
			: 0,
		'submitted' => (bool) get_post_meta( $gallery_id, 'mankai_selections_submitted', true ),
		'stage'     => mankai_portal_gallery_client_stage( $gallery )['key'],
		// The closing date as the gallery's own pill words it: "Available until Oct 28", or closed after it.
		'expiry'    => function_exists( 'mankai_portal_gallery_until_text' ) ? mankai_portal_gallery_until_text( $gallery ) : '',
		'previews'  => $previews,
		'url'       => function_exists( 'mankai_portal_get_view_gallery_url' ) ? (string) mankai_portal_get_view_gallery_url( $gallery_id ) : '',
	);
}

/**
 * Document rows for the documents tab.
 *
 * @param int $session_id Session post ID.
 * @return array<int, array<string, string>>
 */
function mankai_portal_svp_documents( $session_id ) {
	$session_id = absint( $session_id );
	$rows       = array();

	$instances  = function_exists( 'mankai_portal_doc_get_project_instances' )
		? (array) mankai_portal_doc_get_project_instances( $session_id )
		: array();
	$categories = function_exists( 'mankai_portal_doc_get_categories' ) ? (array) mankai_portal_doc_get_categories() : array();

	foreach ( $instances as $instance ) {
		if ( ! is_array( $instance ) ) {
			continue;
		}
		$signed      = function_exists( 'mankai_portal_doc_is_signed' ) && mankai_portal_doc_is_signed( $instance );
		$instance_id = sanitize_key( (string) ( $instance['instance_id'] ?? '' ) );
		$category    = sanitize_text_field( (string) ( $instance['category'] ?? '' ) );
		$cat_label   = '' !== $category ? (string) ( $categories[ $category ] ?? ucfirst( $category ) ) : '';

		$meta = $signed ? __( 'Signed', 'mankai-crm' ) : __( 'Needs your signature', 'mankai-crm' );
		if ( '' !== $cat_label ) {
			$meta = $cat_label . ' · ' . $meta;
		}

		$rows[] = array(
			'title'  => sanitize_text_field( (string) ( $instance['title'] ?? __( 'Untitled document', 'mankai-crm' ) ) ),
			'meta'   => $meta,
			'state'  => $signed ? 'ok' : 'wait',
			'url'    => function_exists( 'mankai_portal_doc_get_view_url' ) ? (string) mankai_portal_doc_get_view_url( $session_id, $instance_id ) : '',
			'cta'    => $signed ? __( 'View', 'mankai-crm' ) : __( 'Review and sign', 'mankai-crm' ),
			'strong' => ! $signed,
			'blank'  => false,
		);
	}

	$external = array(
		array( __( 'Initial intake summary', 'mankai-crm' ), (string) get_post_meta( $session_id, 'mankai_intake_summary_url', true ) ),
		array( __( 'Pricing guide', 'mankai-crm' ), (string) get_post_meta( $session_id, 'mankai_project_pricing_guide', true ) ),
		array( __( 'Work contract', 'mankai-crm' ), (string) get_post_meta( $session_id, 'mankai_contract_url', true ) ),
	);
	foreach ( $external as $item ) {
		if ( '' === trim( (string) $item[1] ) ) {
			continue;
		}
		$rows[] = array(
			'title'  => (string) $item[0],
			'meta'   => __( 'Opens in a new tab', 'mankai-crm' ),
			'state'  => '',
			'url'    => (string) $item[1],
			'cta'    => __( 'Open', 'mankai-crm' ),
			'strong' => false,
			'blank'  => true,
		);
	}

	return $rows;
}

/**
 * Human answers to the session questionnaire, keyed by field label.
 *
 * @param array<string, mixed> $snap Session snapshot.
 * @return array<int, array{label:string,value:string}>
 */
function mankai_portal_svp_answers( $snap ) {
	$session_id = absint( $snap['session_id'] ?? 0 );
	$answers    = function_exists( 'mankai_fb_get_questionnaire_answers' )
		? mankai_fb_get_questionnaire_answers( $session_id )
		: get_post_meta( $session_id, '_mankai_questionnaire_answers', true );
	if ( ! is_array( $answers ) || empty( $answers ) ) {
		return array();
	}

	$form = null;
	$type = sanitize_key( (string) ( $snap['session_type'] ?? '' ) );
	if ( '' !== $type && function_exists( 'mankai_fb_get_session_type_form' ) ) {
		$form = mankai_fb_get_session_type_form( $type );
	}
	if ( ( ! $form || empty( $form['steps'] ) ) && function_exists( 'mankai_fb_get_form_for_post' ) ) {
		$form = mankai_fb_get_form_for_post( $session_id );
	}

	$fields = array();
	if ( is_array( $form ) && function_exists( 'mankai_fb_flatten_form_fields' ) ) {
		$fields = mankai_fb_flatten_form_fields( $form );
	} elseif ( is_array( $form ) && ! empty( $form['steps'] ) ) {
		foreach ( (array) $form['steps'] as $step ) {
			foreach ( (array) ( $step['fields'] ?? array() ) as $field ) {
				$fields[] = $field;
			}
		}
	}

	$skip      = array( 'heading', 'html', 'content', 'divider', 'section', 'page_break' );
	$from_form = array();
	$seen      = array();
	$had_real  = false;

	foreach ( $fields as $field ) {
		if ( ! is_array( $field ) ) {
			continue;
		}
		$type_key = sanitize_key( (string) ( $field['type'] ?? 'text' ) );
		if ( in_array( $type_key, $skip, true ) ) {
			continue;
		}
		$fid = (string) ( $field['id'] ?? '' );
		if ( '' === $fid ) {
			continue;
		}
		$seen[ $fid ] = true;
		$raw          = $answers[ $fid ] ?? '';
		if ( function_exists( 'mankai_fb_format_answer_value' ) ) {
			$display = trim( wp_strip_all_tags( (string) mankai_fb_format_answer_value( $raw, $field, 'text' ) ) );
		} else {
			$display = is_array( $raw ) ? implode( ', ', array_map( 'strval', $raw ) ) : (string) $raw;
			$display = trim( wp_strip_all_tags( $display ) );
		}
		$row      = array(
			'label' => (string) ( $field['label'] ?? $type_key ),
			'value' => '' !== $display ? $display : __( 'Not answered', 'mankai-crm' ),
		);
		$filtered = apply_filters( 'mankai_portal_svp_answer_row', $row, $raw, $field );
		if ( is_array( $filtered ) ) {
			$row = $filtered;
		}
		if ( '' !== $display || ! empty( $row['html'] ) ) {
			$had_real = true;
		}
		$from_form[] = $row;
	}

	if ( $had_real ) {
		foreach ( $answers as $field_id => $value ) {
			if ( isset( $seen[ (string) $field_id ] ) ) {
				continue;
			}
			$display = is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : (string) $value;
			$display = trim( wp_strip_all_tags( $display ) );
			if ( '' === $display ) {
				continue;
			}
			$from_form[] = array(
				'label' => preg_match( '/^f_[a-z0-9]{6,}$/i', (string) $field_id )
					? __( 'Response', 'mankai-crm' )
					: ucwords( str_replace( array( '_', '-' ), ' ', (string) $field_id ) ),
				'value' => $display,
			);
		}
		return $from_form;
	}

	$out = array();
	foreach ( $answers as $field_id => $value ) {
		$display = is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : (string) $value;
		$display = trim( wp_strip_all_tags( $display ) );
		if ( '' === $display ) {
			continue;
		}
		$label = preg_match( '/^f_[a-z0-9]{6,}$/i', (string) $field_id )
			? __( 'Response', 'mankai-crm' )
			: ucwords( str_replace( array( '_', '-' ), ' ', (string) $field_id ) );
		$out[] = array(
			'label' => $label,
			'value' => $display,
		);
	}

	return $out;
}

/**
 * The session page's tabs and photo slider script (assets/js/portal-session-view-tabs.js), as HTML for
 * the page string.
 *
 * @return string
 */
function mankai_portal_svp_tab_script() {
	ob_start();
	mankai_portal_print_script_file( 'mankai-portal-session-view-tabs', 'assets/js/portal-session-view-tabs.js' );
	return (string) ob_get_clean();
}

/**
 * Icon markup for a document row state.
 *
 * @param string $state ok|wait|empty.
 * @return string
 */
function mankai_portal_svp_doc_icon( $state ) {
	if ( 'ok' === $state ) {
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4 12 14.01l-3-3"/></svg>';
	}
	if ( 'wait' === $state ) {
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/></svg>';
	}
	return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/></svg>';
}

/**
 * Renders a definition list of session fact rows.
 *
 * @param array $rows Fact rows. Each row is a label, a value, and an optional raw HTML flag.
 * @return string Definition list markup, or an empty string when there are no rows.
 */
function mankai_portal_svp_render_facts( $rows ) {
	$rows = array_values( array_filter( (array) $rows ) );
	if ( empty( $rows ) ) {
		return '';
	}

	$html = '<dl class="cp-svp-facts">';
	foreach ( $rows as $row ) {
		$html .= '<dt>' . esc_html( (string) ( $row[0] ?? '' ) ) . '</dt>';
		$html .= '<dd>' . ( empty( $row[2] ) ? esc_html( (string) ( $row[1] ?? '' ) ) : (string) $row[1] ) . '</dd>';
	}
	$html .= '</dl>';
	return $html;
}

/**
 * Client link for a session to-do card. Object CTA first, then session messages.
 *
 * @param array<string, mixed> $card       Card row.
 * @param int                  $session_id Session post ID.
 * @return string
 */
function mankai_portal_svp_session_todo_url( array $card, $session_id ) {
	$session_id = absint( $session_id );
	if ( function_exists( 'mankai_conv_card_cta_url' ) ) {
		$url = (string) mankai_conv_card_cta_url( $card );
		if ( '' !== $url ) {
			return $url;
		}
	}
	$cid = absint( $card['conversation_id'] ?? 0 );
	if ( $cid && function_exists( 'mankai_conv_portal_messages_url' ) ) {
		return (string) mankai_conv_portal_messages_url( $cid );
	}
	if ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$base = (string) mankai_portal_get_portal_route_url( 'session_view' );
		$url  = $session_id ? (string) add_query_arg( 'session_id', $session_id, $base ) : $base;
		return $url ? $url . '#cp-svp-todos' : $url;
	}
	return '';
}

/**
 * Session portal “Things for you to do” band from the shared obligation list.
 *
 * Does not read retired request meta and does not use the old checkbox block.
 *
 * @param int $session_id Session post ID.
 * @return string Empty when the unified list is empty.
 */
function mankai_portal_svp_render_session_todos( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 || ! function_exists( 'mankai_portal_obligation_client_list' ) ) {
		return '';
	}

	$list = mankai_portal_obligation_client_list( $session_id );
	if ( ! is_array( $list ) || array() === $list ) {
		return '';
	}

	$rows = '';
	foreach ( $list as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$title = sanitize_text_field( (string) ( $row['title'] ?? '' ) );
		if ( '' === $title ) {
			continue;
		}

		$due = sanitize_text_field( (string) ( $row['due'] ?? '' ) );
		$url = (string) ( $row['url'] ?? '' );
		$cta = sanitize_text_field( (string) ( $row['cta'] ?? '' ) );
		if ( '' === $cta ) {
			$cta = __( 'Open', 'mankai-crm' );
		}

		$rows .= '<li class="cp-svp-todos__row">';
		if ( '' !== $url ) {
			$rows .= '<a class="cp-svp-todos__link" href="' . esc_url( $url ) . '">';
		} else {
			$rows .= '<div class="cp-svp-todos__link">';
		}
		$rows .= '<span class="cp-svp-todos__title">' . esc_html( $title ) . '</span>';
		if ( '' !== $due ) {
			$rows .= '<span class="cp-svp-todos__due">' . esc_html(
				sprintf(
					/* translators: %s: due date */
					__( 'Due %s', 'mankai-crm' ),
					$due
				)
			) . '</span>';
		}
		if ( '' !== $cta && '' !== $url ) {
			$rows .= '<span class="cp-svp-todos__cta">' . esc_html( $cta ) . '</span>';
		}
		$rows .= ( '' !== $url ) ? '</a>' : '</div>';
		$rows .= '</li>';
	}

	if ( '' === $rows ) {
		return '';
	}

	$html  = '<div class="cp-svp-band cp-svp-band--tasks" id="cp-svp-todos">';
	$html .= '<section class="cp-svp-todos" aria-labelledby="cp-svp-todos-title">';
	$html .= '<h2 id="cp-svp-todos-title" class="cp-svp-label">' . esc_html__( 'Things for you to do', 'mankai-crm' ) . '</h2>';
	$html .= '<ul class="cp-svp-todos__list">' . $rows . '</ul>';
	$html .= '</section></div>';
	return $html;
}

/**
 * Featured session (or session-type) image for the full-bleed cover.
 *
 * @param int                  $session_id Session post ID.
 * @param array<string, mixed> $type_data  Session type row.
 * @return int Attachment ID, or 0.
 */
function mankai_portal_svp_cover_attachment_id( $session_id, $type_data = array() ) {
	$session_id = absint( $session_id );
	if ( $session_id && function_exists( 'get_post_thumbnail_id' ) ) {
		$att = absint( get_post_thumbnail_id( $session_id ) );
		if ( $att ) {
			return $att;
		}
	}
	$type_data = is_array( $type_data ) ? $type_data : array();
	return absint( $type_data['featured_image'] ?? 0 );
}

/**
 * Whether Session view should flatten for the PWA surface.
 *
 * @return bool
 */
function mankai_portal_svp_is_pwa_surface() {
	return function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface();
}

/**
 * Consult-like: no bill at all (not merely paid in full).
 *
 * @param float $total     Session total.
 * @param float $remaining Remaining balance.
 * @return bool
 */
function mankai_portal_svp_is_consult_like( $total, $remaining ) {
	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	return ( (float) $total <= $tol && (float) $remaining <= $tol );
}

/**
 * One PWA divider row (Needs you / Documents).
 *
 * @param string $title Row title.
 * @param string $sub   Supporting line.
 * @param string $cta   Trailing action label.
 * @param string $url   Destination.
 * @param string $tone  Optional mark tone (pay|form|doc|ok).
 * @return string
 */
function mankai_portal_svp_render_pwa_row( $title, $sub, $cta, $url, $tone = '' ) {
	$title = sanitize_text_field( (string) $title );
	$sub   = sanitize_text_field( (string) $sub );
	$cta   = sanitize_text_field( (string) $cta );
	$url   = (string) $url;
	$tone  = sanitize_key( (string) $tone );
	if ( '' === $title ) {
		return '';
	}

	$tag  = ( '' !== $url ) ? 'a' : 'div';
	$href = ( '' !== $url ) ? ' href="' . esc_url( $url ) . '"' : '';
	$mark = ( '' !== $tone ) ? ' cp-svp-pwa-mark--' . $tone : '';

	$html  = '<' . $tag . ' class="cp-svp-pwa-row"' . $href . '>';
	$html .= '<span class="cp-svp-pwa-mark' . esc_attr( $mark ) . '" aria-hidden="true">';
	$html .= function_exists( 'mankai_portal_pwa_row_mark_svg' ) ? mankai_portal_pwa_row_mark_svg( $tone ) : '';
	$html .= '</span>';
	$html .= '<span class="cp-svp-pwa-copy"><strong>' . esc_html( $title ) . '</strong>';
	if ( '' !== $sub ) {
		$html .= '<em>' . esc_html( $sub ) . '</em>';
	}
	$html .= '</span>';
	if ( '' !== $cta ) {
		$html .= '<span class="cp-svp-pwa-go">' . esc_html( $cta ) . '</span>';
	}
	$html .= '</' . $tag . '>';
	return $html;
}

/**
 * Pay + questionnaire rows for the PWA Needs you list.
 *
 * @param array<string, mixed> $ctx Pay / form context.
 * @return array<int, array<string, string>>
 */
function mankai_portal_svp_pwa_needs_rows( $ctx ) {
	$ctx = is_array( $ctx ) ? $ctx : array();
	$sid = absint( $ctx['session_id'] ?? 0 );
	if ( $sid && function_exists( 'mankai_portal_obligation_client_list' ) ) {
		$rows = array();
		foreach ( mankai_portal_obligation_client_list( $sid ) as $row ) {
			if ( ! is_array( $row ) || '' === (string) ( $row['title'] ?? '' ) ) {
				continue;
			}
			$kind = sanitize_key( (string) ( $row['display_kind'] ?? ( $row['kind'] ?? '' ) ) );
			$tone = 'form';
			if ( 0 === strpos( $kind, 'pay' ) ) {
				$tone = 'pay';
			} elseif ( 'sign' === $kind ) {
				$tone = 'doc';
			} elseif ( 'questionnaire' === $kind ) {
				$tone = 'form';
			}
			$rows[] = array(
				'title' => (string) $row['title'],
				'sub'   => (string) ( $row['sub'] ?? '' ),
				'cta'   => (string) ( $row['cta'] ?? __( 'Open', 'mankai-crm' ) ),
				'url'   => (string) ( $row['url'] ?? '' ),
				'tone'  => $tone,
			);
		}
		return $rows;
	}

	$rows            = array();
	$pay             = (string) ( $ctx['pay_url'] ?? '' );
	$due             = (string) ( $ctx['remaining_lbl'] ?? '' );
	$session_for_pay = absint( $ctx['session_id'] ?? 0 );
	$pay_urgency     = ( $session_for_pay && function_exists( 'mankai_portal_session_balance_urgency' ) )
		? mankai_portal_session_balance_urgency( $session_for_pay )
		: 'due_now';
	if ( '' !== $pay && '' !== $due && in_array( $pay_urgency, array( 'due_now', 'due_soon', 'overdue' ), true ) ) {
		$rows[] = array(
			'title' => __( 'Make a payment', 'mankai-crm' ),
			'sub'   => sprintf(
				/* translators: %s: remaining money */
				__( '%s still due', 'mankai-crm' ),
				$due
			),
			'cta'   => __( 'Pay', 'mankai-crm' ),
			'url'   => $pay,
			'tone'  => 'pay',
		);
	}
	$quest = (string) ( $ctx['quest_url'] ?? '' );
	if ( '' !== $quest && ! empty( $ctx['quest_open'] ) ) {
		$before = (string) ( $ctx['when_line'] ?? '' );
		$rows[] = array(
			'title' => __( 'Questionnaire', 'mankai-crm' ),
			'sub'   => $before,
			'cta'   => _x( 'Start', 'button: start the questionnaire', 'mankai-crm' ),
			'url'   => $quest,
			'tone'  => 'form',
		);
	}
	return $rows;
}

/**
 * Flat PWA body: Needs you, Documents, optional consult note.
 *
 * @param array<int, array<string, mixed>> $docs Document rows.
 * @param array<string, mixed>             $ctx  Pay / form / consult context.
 * @return string
 */
function mankai_portal_svp_render_pwa_body( $docs, $ctx ) {
	$docs  = is_array( $docs ) ? $docs : array();
	$ctx   = is_array( $ctx ) ? $ctx : array();
	$needs = mankai_portal_svp_pwa_needs_rows( $ctx );
	$html  = '';

	if ( ! empty( $needs ) ) {
		$html .= '<section class="cp-svp-pwa-sec" aria-labelledby="cp-svp-pwa-needs">';
		$html .= '<div class="cp-svp-pwa-head"><h2 id="cp-svp-pwa-needs">' . esc_html__( 'Needs you', 'mankai-crm' ) . '</h2></div>';
		$html .= '<div class="cp-svp-pwa-rows">';
		foreach ( $needs as $row ) {
			$html .= mankai_portal_svp_render_pwa_row(
				(string) ( $row['title'] ?? '' ),
				(string) ( $row['sub'] ?? '' ),
				(string) ( $row['cta'] ?? '' ),
				(string) ( $row['url'] ?? '' ),
				(string) ( $row['tone'] ?? '' )
			);
		}
		$html .= '</div></section>';
	}

	if ( ! empty( $docs ) ) {
		$html .= '<section class="cp-svp-pwa-sec" aria-labelledby="cp-svp-pwa-docs">';
		$html .= '<div class="cp-svp-pwa-head"><h2 id="cp-svp-pwa-docs">' . esc_html__( 'Documents', 'mankai-crm' ) . '</h2></div>';
		$html .= '<div class="cp-svp-pwa-rows">';
		foreach ( $docs as $doc ) {
			if ( ! is_array( $doc ) ) {
				continue;
			}
			$tone  = ( 'ok' === ( $doc['state'] ?? '' ) ) ? 'ok' : 'doc';
			$html .= mankai_portal_svp_render_pwa_row(
				(string) ( $doc['title'] ?? '' ),
				(string) ( $doc['meta'] ?? '' ),
				(string) ( $doc['cta'] ?? '' ),
				(string) ( $doc['url'] ?? '' ),
				$tone
			);
		}
		$html .= '</div></section>';
	}

	if ( ! empty( $ctx['consult'] ) && empty( $needs ) ) {
		$html .= '<p class="cp-svp-pwa-note">' . esc_html__( 'No balance on this consult.', 'mankai-crm' ) . '</p>';
	}

	return $html;
}

/**
 * Full-width cover <img> (original file + srcset), or empty.
 *
 * @param int                  $session_id Session post ID.
 * @param array<string, mixed> $type_data  Session type row.
 * @return string
 */
function mankai_portal_svp_cover_img( $session_id, $type_data = array() ) {
	$att = mankai_portal_svp_cover_attachment_id( $session_id, $type_data );
	if ( $att && function_exists( 'wp_get_attachment_image' ) ) {
		return (string) wp_get_attachment_image(
			$att,
			'full',
			false,
			array(
				'alt'      => '',
				'decoding' => 'async',
				'sizes'    => '100vw',
			)
		);
	}
	$url = '';
	if ( $att && function_exists( 'wp_get_attachment_image_url' ) ) {
		$url = (string) wp_get_attachment_image_url( $att, 'full' );
	} elseif ( $session_id && function_exists( 'get_the_post_thumbnail_url' ) ) {
		$url = (string) get_the_post_thumbnail_url( absint( $session_id ), 'full' );
	}
	if ( '' === $url ) {
		return '';
	}
	return '<img src="' . esc_url( $url ) . '" alt="" decoding="async" />';
}

/**
 * Render the client-facing session view page.
 *
 * @param int $session_id Session post ID.
 * @param int $user_id    Viewing user.
 * @return string
 */
function mankai_portal_render_session_view( $session_id, $user_id ) {
	$session_id = absint( $session_id );
	$user_id    = absint( $user_id );
	$snap       = function_exists( 'mankai_portal_get_session_snapshot' ) ? mankai_portal_get_session_snapshot( $session_id ) : array();
	if ( empty( $snap ) ) {
		return '';
	}

	$view        = mankai_portal_svp_view_data( $session_id, $user_id, $snap );
	$is_pwa      = $view['is_pwa'];
	$answers     = $view['answers'];
	$active_tab  = $view['active_tab'];
	$docs        = $view['docs'];
	$support_url = $view['support_url'];

	$html  = '<div class="cp-svp' . ( $is_pwa ? ' cp-svp--pwa' : '' ) . '">';
	$html .= mankai_portal_svp_render_cover( $view );

	$view += mankai_portal_svp_view_intro( $view );

	$html .= '<div class="cp-svp-page">';
	$html .= mankai_portal_svp_render_intro( $view );

	if ( $is_pwa ) {
		$html .= mankai_portal_svp_render_pwa_view( $view );
		$html .= '</div></div>';
		return $html;
	}

	// ── One panel. Photo, date, and milestones live in Session info. ──
	$tabs = mankai_portal_svp_tab_labels( $answers );
	if ( 'questionnaire' === $active_tab && empty( $answers ) ) {
		$active_tab = 'info';
	}

	$html .= '<section class="cp-svp-panel" data-cp-svp-tabs>';
	$html .= mankai_portal_svp_render_rim( $tabs, $active_tab, $view );

	$body_open = static function ( $key ) use ( $active_tab ) {
		return '<div class="cp-svp-body" id="cp-svp-body-' . esc_attr( $key ) . '" role="tabpanel"'
			. ' aria-labelledby="cp-svp-tab-' . esc_attr( $key ) . '" tabindex="0"'
			. ( $key === $active_tab ? '' : ' hidden' ) . '>';
	};

	$html .= mankai_portal_svp_render_info_tab( $view, $body_open );
	$html .= mankai_portal_svp_render_photos_tab( $view, $body_open );

	// ── Tab: questionnaire (only when the client has answered) ──
	if ( ! empty( $answers ) ) {
		$html .= mankai_portal_svp_render_questionnaire_tab( $answers, $body_open );
	}

	$html .= mankai_portal_svp_render_documents_tab( $docs, $body_open );
	$html .= mankai_portal_svp_render_payments_tab( $view, $body_open );

	$html .= '</section>';

	if ( '' !== $support_url ) {
		$html .= '<p class="cp-svp-foot">' . sprintf(
			/* translators: %s: contact support link */
			esc_html__( 'Need to move a date or ask about something? %s.', 'mankai-crm' ),
			'<a href="' . esc_url( $support_url ) . '">' . esc_html__( 'Message us', 'mankai-crm' ) . '</a>'
		) . '</p>';
	}

	$html .= '</div></div>';
	$html .= mankai_portal_svp_tab_script();

	return $html;
}
