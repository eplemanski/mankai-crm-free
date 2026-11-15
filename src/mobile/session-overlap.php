<?php
/**
 * Phone app: two sessions never overlap.
 *
 * The session page says when the session sits on top of another one (older saves allowed it), or has
 * no time because the one it asked for was taken, with a row to open the other session; and the phone's
 * sheets ask before they save (assets/js/mobile/session-slot-conflict.js). The rule and the guard are in
 * the free code: src/features/calendar/slot-conflicts.php and src/features/sessions/schedule-guard.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'mankai_portal_mobile_session_detail_after_details', 'mankai_mobile_session_overlap_section', 5 );

/**
 * Prints the phone script that asks before a session sheet is sent. Once per page, wherever one of
 * those sheets is (a session's page, and every page with the New session sheet).
 *
 * @return void
 */
function mankai_mobile_slot_conflict_script() {
	mankai_portal_print_script_file( 'mankai-mobile-session-slot-conflict', 'assets/js/mobile/session-slot-conflict.js' );
}

/**
 * The session page's section for a session that overlaps another one or still needs a time.
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_mobile_session_overlap_section( $session_id ) {
	$session_id = absint( $session_id );
	mankai_mobile_slot_conflict_script();
	$rows   = mankai_portal_session_overlaps( $session_id );
	$wanted = mankai_portal_session_wanted_slot_text( $session_id );
	if ( ! $rows && '' === $wanted ) {
		return;
	}
	$blocks  = mankai_portal_session_overlaps_only_blocks( $rows );
	$heading = $blocks ? __( 'On blocked time', 'mankai-crm' ) : __( 'Overlaps another session', 'mankai-crm' );
	$why     = $blocks ? __( 'It is on time you blocked off.', 'mankai-crm' ) : __( 'Both are on the calendar at the same time.', 'mankai-crm' );
	echo '<section class="cpd-section cpd-section--overlap" role="alert">';
	echo '<h3 class="cpd-section__heading">' . esc_html( $rows ? $heading : __( 'This session needs a time', 'mankai-crm' ) );
	echo ' <span class="cpd-badge cpd-badge--danger">' . esc_html( $rows ? __( 'Conflict', 'mankai-crm' ) : __( 'Not scheduled', 'mankai-crm' ) ) . '</span></h3>';
	echo '<div class="cpd-list">';
	foreach ( $rows as $row ) {
		mankai_mobile_session_overlap_row( $row );
	}
	echo '<button type="button" class="cpd-row cpd-row--link cpd-pw-row" data-sheet-target="cpm-sheet-reschedule">';
	echo '<div class="cpd-row__icon">';
	mankai_mobile_print_icon( 'calendar', 15 );
	echo '</div>';
	echo '<div class="cpd-row__info"><span class="cpd-row__title">' . esc_html( $rows ? __( 'Move this session', 'mankai-crm' ) : __( 'Pick a time', 'mankai-crm' ) ) . '</span>';
	echo '<span class="cpd-row__meta">' . esc_html( $rows ? $why : $wanted ) . '</span></div>';
	mankai_mobile_print_icon( 'chevron-right', 14 );
	echo '</button></div></section>';
}

/**
 * One overlapping booking as a row that opens it; a time block's row opens the calendar on that day.
 *
 * @param array<string,mixed> $row mankai_cal_slot_row_public().
 * @return void
 */
function mankai_mobile_session_overlap_row( array $row ) {
	$when = mankai_portal_session_overlap_when( $row );
	$url  = '' !== (string) $row['url'] ? add_query_arg( 'cp_surface', 'mobile', (string) $row['url'] ) : '';
	echo '' !== $url ? '<a class="cpd-row cpd-row--link" href="' . esc_url( $url ) . '">' : '<div class="cpd-row">';
	echo '<div class="cpd-row__icon">';
	mankai_mobile_print_icon( 'clock', 15 );
	echo '</div>';
	echo '<div class="cpd-row__info"><span class="cpd-row__title">' . esc_html( (string) $row['label'] ) . '</span>';
	echo '<span class="cpd-row__meta">' . esc_html( $when ) . '</span></div>';
	if ( '' !== $url ) {
		mankai_mobile_print_icon( 'chevron-right', 14 );
	}
	echo '' !== $url ? '</a>' : '</div>';
}
