<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the Activity hub should flatten for the PWA surface.
 *
 * @return bool
 */
function mankai_portal_act_is_pwa_surface() {
	return function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface();
}

/**
 * Returns the label text before the first separator.
 *
 * @param string $text Label that may include a suffix after a separator.
 * @return string First segment, or the original text when that segment is empty.
 */
function mankai_portal_act_list_plain( $text ) {
	$text = trim( (string) $text );
	if ( '' === $text ) {
		return '';
	}
	$parts = preg_split( '/\s*(?:·|—|–|›|&rsaquo;| - )\s*/u', $text );
	$first = trim( (string) ( $parts[0] ?? $text ) );
	return '' !== $first ? $first : $text;
}

/**
 * Formats an activity timestamp as a short date.
 *
 * @param int $ts Unix timestamp.
 * @return string Month, day, and year, or an empty string when the timestamp is empty.
 */
function mankai_portal_act_list_date_text( $ts ) {
	$ts = (int) $ts;
	if ( ! $ts ) {
		return '';
	}
	if ( function_exists( 'date_i18n' ) ) {
		return wp_date( 'M j, Y', $ts );
	}
	return gmdate( 'M j, Y', $ts );
}

/**
 * Builds the display fields for one activity entry.
 *
 * @param array $entry     Update entry from the user updates list.
 * @param int   $last_seen Unix time the user last saw activity.
 * @return array Title, secondary text, URL, unread flag, and date.
 */
function mankai_portal_act_list_row_data( $entry, $last_seen ) {
	$entry   = is_array( $entry ) ? $entry : array();
	$title   = sanitize_text_field( (string) ( $entry['title'] ?? '' ) );
	$project = sanitize_text_field( (string) ( $entry['project'] ?? '' ) );
	$message = wp_strip_all_tags( (string) ( $entry['message'] ?? '' ) );
	$due     = sanitize_text_field( (string) ( $entry['due'] ?? '' ) );
	$ts      = absint( $entry['ts'] ?? 0 );
	$url     = (string) ( $entry['action_url'] ?? '' );
	if ( '' === $url ) {
		$url = (string) ( $entry['project_url'] ?? '' );
	}
	if ( '' === $url && ! empty( $entry['project_id'] ) && function_exists( 'mankai_portal_get_project_view_url' ) ) {
		$url = (string) mankai_portal_get_project_view_url( absint( $entry['project_id'] ) );
	}

	$title   = mankai_portal_act_list_plain( $title );
	$project = mankai_portal_act_list_plain( $project );

	if ( '' === $title ) {
		$title = $project ? $project : __( 'Update', 'mankai-crm' );
	}

	$need = '';
	if ( $project && 0 !== strcasecmp( $project, $title ) ) {
		$need = $project;
	} elseif ( $due && 0 !== strcasecmp( $due, $title ) ) {
		$need = mankai_portal_act_list_plain( $due );
	} elseif ( $message && 0 !== strcasecmp( $message, $title ) ) {
		$need = mankai_portal_act_list_plain( $message );
	}

	return array(
		'title'  => $title,
		'need'   => $need,
		'url'    => $url,
		'unread' => $last_seen > 0 && $ts > $last_seen,
		'date'   => mankai_portal_act_list_date_text( $ts ),
	);
}

/**
 * Renders one activity row as HTML.
 *
 * @param array $row Row fields from the activity list.
 * @return string Link or block markup for the row.
 */
function mankai_portal_act_list_render_row( $row ) {
	$row = is_array( $row ) ? $row : array();
	$url = (string) ( $row['url'] ?? '' );
	$cls = 'cp-act-row';
	if ( ! empty( $row['unread'] ) ) {
		$cls .= ' is-unread';
	}

	$tag  = $url ? 'a' : 'div';
	$html = '<' . $tag . ' class="' . esc_attr( $cls ) . '"';
	if ( $url ) {
		$html .= ' href="' . esc_url( $url ) . '"';
	}
	$html .= '>';
	if ( ! empty( $row['date'] ) ) {
		$html .= '<div class="cp-act-when">' . esc_html( (string) $row['date'] ) . '</div>';
	}
	$html .= '<div class="cp-act-copy">';
	$html .= '<div class="cp-act-what">' . esc_html( (string) ( $row['title'] ?? '' ) ) . '</div>';
	if ( ! empty( $row['need'] ) ) {
		$html .= '<div class="cp-act-need">' . esc_html( (string) $row['need'] ) . '</div>';
	}
	$html .= '</div>';
	$html .= '<span class="cp-act-chevron" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg></span>';
	$html .= '</' . $tag . '>';
	return $html;
}

/**
 * Renders the client activity page.
 *
 * @param int $user_id   User whose updates are shown.
 * @param int $last_seen Unix time of the last seen update.
 * @return string Activity page HTML.
 */
function mankai_portal_render_activity_list( $user_id, $last_seen = 0 ) {
	$user_id   = absint( $user_id );
	$last_seen = (int) $last_seen;
	$updates   = function_exists( 'mankai_portal_get_user_updates' ) ? mankai_portal_get_user_updates( $user_id, 0 ) : array();
	$rows      = array();

	foreach ( (array) $updates as $entry ) {
		if ( ! is_array( $entry ) ) {
			continue;
		}
		$row = mankai_portal_act_list_row_data( $entry, $last_seen );
		if ( empty( $row['title'] ) ) {
			continue;
		}
		$rows[] = $row;
	}

	$is_pwa = mankai_portal_act_is_pwa_surface();

	$html  = '<div class="cp-act' . ( $is_pwa ? ' cp-act--pwa' : '' ) . '">';
	$html .= '<div class="cp-act-page">';
	$html .= '<header class="cp-act-intro">';
	$html .= '<h1 id="cp-act-title" class="cp-act-title">' . esc_html__( 'Activity', 'mankai-crm' ) . '</h1>';
	$html .= '<p class="cp-act-lead">' . esc_html__( 'What moved on your account.', 'mankai-crm' ) . '</p>';
	$html .= '</header>';

	if ( empty( $rows ) ) {
		$html .= '<div class="cp-act-empty">';
		$html .= '<p>' . esc_html__( 'No updates yet.', 'mankai-crm' ) . '</p>';
		$html .= '<p>' . esc_html__( 'Session changes and documents will show up here.', 'mankai-crm' ) . '</p>';
		$html .= '</div></div></div>';
		return $html;
	}

	$html .= '<div class="cp-act-list" aria-labelledby="cp-act-title">';
	foreach ( $rows as $row ) {
		$html .= mankai_portal_act_list_render_row( $row );
	}
	$html .= '</div>';

	$support_url = function_exists( 'mankai_portal_get_support_page_url' ) ? (string) mankai_portal_get_support_page_url() : '';
	$html       .= '<p class="cp-act-foot">';
	if ( $support_url ) {
		$html .= sprintf(
			/* translators: %s: contact support link */
			__( 'Need something from a session? %s.', 'mankai-crm' ),
			'<a href="' . esc_url( $support_url ) . '">' . esc_html__( 'Message us', 'mankai-crm' ) . '</a>'
		);
	} else {
		$html .= esc_html__( 'Need something from a session? Get in touch with the studio.', 'mankai-crm' );
	}
	$html .= '</p></div></div>';

	return $html;
}
