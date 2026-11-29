<?php
/**
 * Sessions that already overlap are flagged, not blocked.
 *
 * Older saves let staff put one session on top of another, and a session can
 * still land there from outside the CRM's screens. Those can't be fixed
 * without someone deciding which one moves, so the session page says so, with
 * a link to the other session: a card at the top of the side column here, a
 * section on the phone's session page (src/mobile/session-overlap.php). The
 * calendar badges the same pairs (mankai_cal_attach_scheduling_conflicts()).
 *
 * The same goes for a session sitting in time the owner blocked off since: it
 * is named here with a link to the calendar on that day, where the block is
 * removed or shortened, and the calendar badges it as "blocked".
 *
 * Opening and editing such a session stays possible: the guard only stops a
 * save that takes new time (schedule-guard.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/view-parts.php'; // mankai_portal_session_view_part(): the card is a part the Sessions screen can draw itself.

/**
 * What a session sits on top of right now: other bookings, each keeping its own buffers (the pairs
 * the calendar badges as a conflict), and time the owner blocked off.
 *
 * @param int $session_id Session post ID.
 * @return array<int,array<string,mixed>> mankai_cal_slot_row_public() rows, earliest first (a time block has kind "block"); empty when it overlaps nothing.
 */
function mankai_portal_session_overlaps( $session_id ) {
	$want = mankai_portal_session_slot_want( mankai_portal_session_slot_now( $session_id ) );
	if ( null === $want ) {
		return array();
	}
	return array_map( 'mankai_cal_slot_row_public', mankai_cal_slot_staff_collisions( $want, false, 'own' ) );
}

/**
 * Whether every row is a time block: the session overlaps no other booking, only blocked time.
 *
 * @param array<int,array<string,mixed>> $rows mankai_portal_session_overlaps().
 * @return bool
 */
function mankai_portal_session_overlaps_only_blocks( array $rows ) {
	foreach ( $rows as $row ) {
		if ( 'block' !== ( $row['kind'] ?? '' ) ) {
			return false;
		}
	}
	return array() !== $rows;
}

/**
 * When an overlapping row is, in words: a booking's start and end, a time block's own span.
 *
 * @param array<string,mixed> $row mankai_cal_slot_row_public().
 * @return string
 */
function mankai_portal_session_overlap_when( array $row ) {
	if ( 'block' === ( $row['kind'] ?? '' ) ) {
		return (string) ( $row['when'] ?? '' );
	}
	/* translators: 1: start time, 2: end time. */
	return sprintf( _x( '%1$s to %2$s', 'a range from a start to an end', 'mankai-crm' ), (string) $row['start_label'], (string) $row['end_label'] );
}

/**
 * One overlapping booking or time block as a line: its name (linked to where staff open it, the other session or
 * the calendar on that day, when it has an address) and its time.
 *
 * @param array<string,mixed> $row mankai_cal_slot_row_public().
 * @return array{label:string,url:string,when:string} Plain text.
 */
function mankai_portal_session_overlap_line_data( array $row ) {
	return array(
		'label' => (string) $row['label'],
		'url'   => (string) $row['url'],
		'when'  => mankai_portal_session_overlap_when( $row ),
	);
}

/**
 * One overlapping booking or time block's line, as markup.
 *
 * @param array{label:string,url:string,when:string} $line mankai_portal_session_overlap_line_data().
 * @return string Escaped markup.
 */
function mankai_portal_session_overlap_line_html( array $line ) {
	$name = '' !== $line['url']
		? '<a href="' . esc_url( $line['url'] ) . '">' . esc_html( $line['label'] ) . '</a>'
		: '<strong>' . esc_html( $line['label'] ) . '</strong>';
	return $name . ' ' . esc_html( $line['when'] );
}

/**
 * The overlap card's data: who the session overlaps, when, and what to do.
 *
 * @param int $session_id Session post ID.
 * @return array{title:string,lines:array<int,array{label:string,url:string,when:string}>,note:string}|null Plain text; null when the session overlaps nothing.
 */
function mankai_portal_session_overlap_card_data( $session_id ) {
	$rows = mankai_portal_session_overlaps( $session_id );
	if ( ! $rows ) {
		return null;
	}
	$blocks = mankai_portal_session_overlaps_only_blocks( $rows );
	return array(
		'title' => $blocks ? __( 'On blocked time', 'mankai-crm' ) : __( 'Overlaps another session', 'mankai-crm' ),
		'lines' => array_values( array_map( 'mankai_portal_session_overlap_line_data', $rows ) ),
		'note'  => $blocks ? __( 'This session is on time you blocked off. Move it, or remove or shorten the block on the calendar.', 'mankai-crm' ) : __( 'Both are on the calendar at the same time. Move one of them so they no longer overlap.', 'mankai-crm' ),
	);
}

/**
 * The overlap card's markup.
 *
 * @param array{title:string,lines:array<int,array<string,string>>,note:string} $data mankai_portal_session_overlap_card_data().
 * @return string Escaped markup.
 */
function mankai_portal_session_render_overlap_card( array $data ) {
	$html  = '<section class="cp-sv-side-card cp-sv-side-card--overlap" role="alert" aria-labelledby="cp-sv-side-overlap-heading">';
	$html .= '<div class="cp-sv-side-card__head"><h2 id="cp-sv-side-overlap-heading" class="cp-sv-side-card__title">' . esc_html( $data['title'] ) . '</h2>';
	$html .= '<span class="cp-admin-status cp-admin-status--solid cp-admin-status--danger">' . esc_html__( 'Conflict', 'mankai-crm' ) . '</span></div>';
	$html .= '<div class="cp-sv-side-card__body">';
	foreach ( $data['lines'] as $line ) {
		$html .= '<p class="cp-sv-side-card__lede">' . mankai_portal_session_overlap_line_html( $line ) . '</p>';
	}
	$html .= '<p class="cp-sv-side-card__muted">' . esc_html( $data['note'] ) . '</p>';
	$html .= '<div class="cp-sv-side-card__acts"><button type="button" class="crm-btn crm-btn--secondary crm-btn--sm cp-sv-panel-trigger" data-cp-panel="reschedule" data-cp-panel-title="' . esc_attr__( 'Reschedule session', 'mankai-crm' ) . '">' . esc_html__( 'Move this session', 'mankai-crm' ) . '</button></div>';
	return $html . '</div></section>';
}

/**
 * The session page's card for a session that overlaps another: who with, when, and the way out.
 *
 * @param int $session_id Session post ID.
 * @return string Escaped markup; '' when the session overlaps nothing.
 */
function mankai_portal_session_overlap_card_html( $session_id ) {
	$data = mankai_portal_session_overlap_card_data( $session_id );
	return $data ? mankai_portal_session_render_overlap_card( $data ) : '';
}

/**
 * Why a session has no time yet: the one it asked for was taken (an accepted quote whose time went
 * while it waited, mankai_portal_session_slot_begin_or_unschedule()).
 *
 * @param int $session_id Session post ID.
 * @return string The sentence staff read; '' once the session has a time, or never lacked one.
 */
function mankai_portal_session_wanted_slot_text( $session_id ) {
	$session_id = absint( $session_id );
	$wanted     = get_post_meta( $session_id, '_mankai_slot_wanted', true );
	$now        = mankai_portal_session_slot_now( $session_id );
	if ( ! is_array( $wanted ) || empty( $wanted['date'] ) || ( '' !== $now['date'] && '' !== $now['time'] ) ) {
		return '';
	}
	$day  = mankai_portal_client_date_wall( 'long', (int) strtotime( (string) $wanted['date'] . ' 12:00:00' ) );
	$time = mankai_cal_slot_clock_label( (string) ( $wanted['time'] ?? '' ) );
	$when = '' !== $time
		/* translators: 1: date, 2: time. */
		? sprintf( __( '%1$s at %2$s', 'mankai-crm' ), $day, $time )
		: $day;
	if ( '' !== (string) ( $wanted['other'] ?? '' ) && 'block' === ( $wanted['kind'] ?? '' ) ) {
		/* translators: 1: the date and time the session asked for, 2: the time block that covers it. */
		return sprintf( __( 'It was meant for %1$s, but that time is blocked off (%2$s). Give it a time that is free.', 'mankai-crm' ), $when, (string) $wanted['other'] );
	}
	if ( '' !== (string) ( $wanted['other'] ?? '' ) ) {
		/* translators: 1: the date and time the session asked for, 2: the session that holds that time. */
		return sprintf( __( 'It was meant for %1$s, but %2$s was booked then. Give it a time that is free.', 'mankai-crm' ), $when, (string) $wanted['other'] );
	}
	/* translators: %s: the date and time the session asked for. */
	return sprintf( __( 'It was meant for %s, but that time was taken. Give it a time that is free.', 'mankai-crm' ), $when );
}

/**
 * The "needs a time" card's data: the sentence staff read.
 *
 * @param int $session_id Session post ID.
 * @return array{text:string}|null Plain text; null when there is nothing to say.
 */
function mankai_portal_session_wanted_slot_card_data( $session_id ) {
	$text = mankai_portal_session_wanted_slot_text( $session_id );
	return '' === $text ? null : array( 'text' => $text );
}

/**
 * The "needs a time" card's markup.
 *
 * @param array{text:string} $data mankai_portal_session_wanted_slot_card_data().
 * @return string Escaped markup.
 */
function mankai_portal_session_render_wanted_slot_card( array $data ) {
	$html  = '<section class="cp-sv-side-card cp-sv-side-card--overlap" role="alert" aria-labelledby="cp-sv-side-wanted-heading">';
	$html .= '<div class="cp-sv-side-card__head"><h2 id="cp-sv-side-wanted-heading" class="cp-sv-side-card__title">' . esc_html__( 'This session needs a time', 'mankai-crm' ) . '</h2>';
	$html .= '<span class="cp-admin-status cp-admin-status--solid cp-admin-status--warning">' . esc_html__( 'Not scheduled', 'mankai-crm' ) . '</span></div>';
	$html .= '<div class="cp-sv-side-card__body"><p class="cp-sv-side-card__lede">' . esc_html( $data['text'] ) . '</p>';
	$html .= '<div class="cp-sv-side-card__acts"><button type="button" class="crm-btn crm-btn--secondary crm-btn--sm cp-sv-panel-trigger" data-cp-panel="reschedule" data-cp-panel-title="' . esc_attr__( 'Reschedule session', 'mankai-crm' ) . '">' . esc_html__( 'Pick a time', 'mankai-crm' ) . '</button></div>';
	return $html . '</div></section>';
}

/**
 * The session page's card for a session made without a time because the one it asked for was taken.
 *
 * @param int $session_id Session post ID.
 * @return string Escaped markup; '' when there is nothing to say.
 */
function mankai_portal_session_wanted_slot_card_html( $session_id ) {
	$data = mankai_portal_session_wanted_slot_card_data( $session_id );
	return $data ? mankai_portal_session_render_wanted_slot_card( $data ) : '';
}

/**
 * Puts the overlap card (or the "needs a time" card) first in the session page's side column.
 *
 * @param array<string,string> $cards      Side cards in order, escaped markup.
 * @param int                  $session_id Session post ID.
 * @return array<string,string>
 */
function mankai_portal_session_overlap_side_card( $cards, $session_id ) {
	$cards      = is_array( $cards ) ? $cards : array();
	$session_id = absint( $session_id );
	$html       = '';
	$overlap    = mankai_portal_session_overlap_card_data( $session_id );
	if ( $overlap ) {
		$html .= mankai_portal_session_view_part( 'overlap', $overlap, 'mankai_portal_session_render_overlap_card' );
	}
	$wanted = mankai_portal_session_wanted_slot_card_data( $session_id );
	if ( $wanted ) {
		$html .= mankai_portal_session_view_part( 'wanted-slot', $wanted, 'mankai_portal_session_render_wanted_slot_card' );
	}
	return '' === $html ? $cards : array( 'overlap' => $html ) + $cards;
}
add_filter( 'mankai_portal_session_side_cards', 'mankai_portal_session_overlap_side_card', 5, 2 );
