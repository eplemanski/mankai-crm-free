<?php
/**
 * The Clients list's cells that are more than text: the Type pill, the Status pill and the Last activity cell, each
 * as data (its words and classes) and as the markup the PHP pages print from that data. The clients hub, the
 * classic list and the profile print the markup; the browser-drawn hub (src/app/resources/clients.php) reads the data.
 *
 * Loaded from users-page.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The classes of a list pill: the shared status pill, its legacy variant, its design-system family, and solid for
 * the families that stand out on a hub list (success, danger, info).
 *
 * @param array{variant:string,v2:string} $row The pill's variant and family.
 * @return string
 */
function mankai_admin_portal_client_list_pill_class( array $row ) {
	$v2_solid = in_array( $row['v2'], array( 'success', 'danger', 'info' ), true ) ? ' cp-admin-status--solid' : '';
	return 'cp-admin-status'
		. ( $row['variant'] ? ' cp-admin-status--' . $row['variant'] : '' )
		. ' cp-admin-status--' . $row['v2']
		. $v2_solid;
}

/**
 * Clients list: the last activity date, or '' when there is none (the cell then says "No activity").
 *
 * @param array<string, mixed> $metrics Row from {@see mankai_admin_portal_client_list_metrics_for_uids()}.
 * @return string
 */
function mankai_admin_portal_client_list_last_activity_text( array $metrics ) {
	$ts = (int) ( $metrics['last_activity_ts'] ?? 0 );
	return $ts < 1 ? '' : (string) mankai_portal_client_date_wall( 'short_year', $ts );
}

/**
 * Clients list: last activity cell HTML (date text or plain muted “No activity” when none).
 *
 * @param array<string, mixed> $metrics Row from {@see mankai_admin_portal_client_list_metrics_for_uids()}.
 * @return string Safe HTML.
 */
function mankai_admin_portal_format_client_list_last_activity_cell_html( array $metrics ) {
	$text = mankai_admin_portal_client_list_last_activity_text( $metrics );
	if ( '' === $text ) {
		return '<span class="cp-users-last-activity--empty">' . esc_html__( 'No activity', 'mankai-crm' ) . '</span>';
	}
	return esc_html( $text );
}

/**
 * Client Type column pill as data. Email-only leads use key lead_no_account but the same Lead pill.
 *
 * @param string $key lead|client_visitor|lead_no_account (legacy: visitor|vip|active|past|client).
 * @return array{label:string,class:string}
 */
function mankai_admin_portal_client_segment_badge( $key ) {
	$key = sanitize_key( (string) $key );
	// Each map entry carries: 'label' (human text), 'variant' (legacy raw class kept for backward compat),
	// 'v2' (V2 design-system family from docs/V2-EXEC-DESIGN-SYSTEM.md §2).
	$lead  = array(
		'label'   => __( 'Lead', 'mankai-crm' ),
		'variant' => 'booked',
		'v2'      => 'info',
	);
	$visit = array(
		'label'   => __( 'Client Visitor', 'mankai-crm' ),
		'variant' => '',
		'v2'      => 'neutral',
	);
	$map   = array(
		'lead'            => $lead,
		'client_visitor'  => $visit,
		'lead_no_account' => $lead,
		// Legacy keys (older list logic).
		'visitor'         => $visit,
		'vip'             => $lead,
		'active'          => $lead,
		'past'            => $lead,
		'client'          => array(
			'label'   => __( 'Client', 'mankai-crm' ),
			'variant' => 'year_round',
			'v2'      => 'success',
		),
	);
	$row   = $map[ $key ] ?? array(
		'label'   => $key,
		'variant' => '',
		'v2'      => 'neutral',
	);
	return array(
		'label' => (string) $row['label'],
		'class' => mankai_admin_portal_client_list_pill_class( $row ),
	);
}

/**
 * Client Type column badge (Lead, Client Visitor). Email-only leads use key lead_no_account but the same Lead pill.
 *
 * @param string $key lead|client_visitor|lead_no_account (legacy: visitor|vip|active|past|client).
 * @return string Safe HTML.
 */
function mankai_admin_portal_get_client_segment_badge_html( $key ) {
	$pill = mankai_admin_portal_client_segment_badge( $key );
	return '<span class="' . esc_attr( $pill['class'] ) . '">' . esc_html( $pill['label'] ) . '</span>';
}

/**
 * Relationship Status column pill as data (Active, Completed, At Risk, or a soft "No status").
 *
 * @param string $key none|active|completed|at_risk.
 * @return array{label:string,class:string}
 */
function mankai_admin_portal_client_relationship_status_badge( $key ) {
	$key = sanitize_key( (string) $key );
	if ( '' === $key || 'none' === $key ) {
		// "No status" - soft neutral pill, not solid.
		return array(
			'label' => __( 'No status', 'mankai-crm' ),
			'class' => 'cp-admin-status cp-admin-status--muted cp-admin-status--neutral',
		);
	}
	$map = array(
		'active'    => array(
			'label'   => __( 'Active', 'mankai-crm' ),
			'variant' => 'confirmed',
			'v2'      => 'info',
		),
		'completed' => array(
			'label'   => __( 'Completed', 'mankai-crm' ),
			'variant' => 'completed',
			'v2'      => 'success',
		),
		'at_risk'   => array(
			'label'   => __( 'At Risk', 'mankai-crm' ),
			'variant' => 'overdue',
			'v2'      => 'danger',
		),
	);
	$row = $map[ $key ] ?? array(
		'label'   => $key,
		'variant' => '',
		'v2'      => 'neutral',
	);
	return array(
		'label' => (string) $row['label'],
		'class' => mankai_admin_portal_client_list_pill_class( $row ),
	);
}

/**
 * Relationship Status column (Active, Completed, At Risk, or muted empty state).
 *
 * @param string $key none|active|completed|at_risk.
 * @return string Safe HTML.
 */
function mankai_admin_portal_get_client_relationship_status_badge_html( $key ) {
	$pill = mankai_admin_portal_client_relationship_status_badge( $key );
	return '<span class="' . esc_attr( $pill['class'] ) . '">' . esc_html( $pill['label'] ) . '</span>';
}
