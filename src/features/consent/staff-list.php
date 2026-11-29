<?php
/**
 * Settings > Communications > Email delivery: who unsubscribed or bounced, when and why, and a way to take one
 * address off the list.
 *
 * The card is one more node on the Email delivery page (src/features/comm-settings/connection-form.php), so the PHP
 * page and the browser-drawn page show the same thing. It is there only once the list has a row: a studio that never
 * had an unsubscribe or a bounce sees the page as it was. Remove is a link to an admin-post action signed with a nonce
 * for that one row; it asks first, in the row itself (a details element, no script).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_mankai_suppression_remove', 'mankai_suppression_handle_remove' );

/**
 * How many rows the card shows, newest first.
 *
 * @return int
 */
function mankai_suppression_staff_page_size() {
	return 50;
}

/**
 * What each reason is called on the card. The row adds who did it from the source ("Stopped" + "by the studio" or
 * "by a connected app"), so a reason never names who.
 *
 * @return array<string,string>
 */
function mankai_suppression_reason_labels() {
	return array(
		'unsubscribed' => __( 'Unsubscribed', 'mankai-crm' ),
		'complained'   => __( 'Marked an email as spam', 'mankai-crm' ),
		'bounced'      => __( 'Email bounced', 'mankai-crm' ),
		'invalid'      => __( 'Address does not work', 'mankai-crm' ),
		'manual'       => __( 'Stopped', 'mankai-crm' ),
	);
}

/**
 * How each source is said on the card.
 *
 * @return array<string,string>
 */
function mankai_suppression_source_labels() {
	return array(
		'unsubscribe-link' => __( 'from the unsubscribe link', 'mankai-crm' ),
		'one-click'        => __( 'from their email app’s unsubscribe button', 'mankai-crm' ),
		'preference-page'  => __( 'on the email preferences page', 'mankai-crm' ),
		'sending-service'  => __( 'reported by the sending service', 'mankai-crm' ),
		'staff'            => __( 'by the studio', 'mankai-crm' ),
		'import'           => __( 'from an import', 'mankai-crm' ),
		'api'              => __( 'by a connected app', 'mankai-crm' ),
	);
}

/**
 * Where Remove takes a row off the list: the admin-post action with the row's hash and stream and a nonce for them.
 *
 * @param string $hash   The row's email_hash.
 * @param string $stream The row's stream.
 * @return string
 */
function mankai_suppression_remove_url( $hash, $stream ) {
	// The nonce goes in as a plain argument: WordPress's nonce-link helper returns the address HTML-escaped, and the node
	// is escaped where it is printed.
	return add_query_arg(
		array(
			'action'   => 'mankai_suppression_remove',
			'h'        => $hash,
			's'        => $stream,
			'_wpnonce' => wp_create_nonce( 'mankai_suppression_remove|' . $hash . '|' . $stream ),
		),
		admin_url( 'admin-post.php' )
	);
}

/**
 * The Email delivery page's address, where Remove comes back to.
 *
 * @return string
 */
function mankai_suppression_staff_page_url() {
	return function_exists( 'mankai_admin_portal_url' )
		? (string) mankai_admin_portal_url( 'settings', array( 'cps_tab' => 'comm-smtp' ) )
		: admin_url( 'admin.php?page=mankai&route=settings&cps_tab=comm-smtp' );
}

/**
 * The card, or null while the list is empty.
 *
 * @return array<string,mixed>|null
 */
function mankai_suppression_staff_card_node() {
	if ( ! function_exists( 'mankai_settings_n_card' ) ) {
		return null;
	}
	$found = mankai_suppression_query( array( 'per_page' => mankai_suppression_staff_page_size() ), true );
	if ( 0 === $found['total'] ) {
		return null;
	}
	$heads = array();
	foreach ( array( __( 'Address', 'mankai-crm' ), __( 'What happened', 'mankai-crm' ), __( 'Stops', 'mankai-crm' ), __( 'When', 'mankai-crm' ), '' ) as $label ) {
		$heads[] = mankai_settings_n_el(
			'th',
			array(
				'class' => 'cp-cs-suppress__th',
				'scope' => 'col',
			),
			'' === $label ? array() : array( $label )
		);
	}
	$rows = array();
	foreach ( $found['rows'] as $row ) {
		$rows[] = mankai_suppression_staff_row_node( $row );
	}
	$body = array(
		mankai_settings_n_el(
			'div',
			array( 'class' => 'cp-cs-suppress' ),
			array(
				mankai_settings_n_el(
					'table',
					array( 'class' => 'cp-cs-suppress__table' ),
					array(
						mankai_settings_n_el( 'thead', array( 'class' => 'cp-cs-suppress__head' ), array( mankai_settings_n_el( 'tr', array(), $heads ) ) ),
						mankai_settings_n_el( 'tbody', array(), $rows ),
					)
				),
			)
		),
	);
	$more = mankai_suppression_staff_more_line( $found['total'] );
	if ( '' !== $more ) {
		$body[] = mankai_settings_n_el( 'p', array( 'class' => 'cp-cs-suppress__more' ), array( $more ) );
	}
	return mankai_settings_n_card(
		'cps-sec-comm-suppression',
		__( 'Unsubscribes and bounces', 'mankai-crm' ),
		array(
			'desc' => __( 'Addresses Mankai sends no marketing email to, or no email at all after a bounce. Take one off only when the person asked to hear from you again.', 'mankai-crm' ),
			'icon' => 'shield',
			'tone' => 'rose',
		),
		$body
	);
}

/**
 * The line under the table: how many the card leaves out, and how many unsubscribed through the reminder emails'
 * older links (that list keeps no address, so it cannot be shown).
 *
 * @param int $total Rows on the list.
 * @return string
 */
function mankai_suppression_staff_more_line( $total ) {
	$parts = array();
	$size  = mankai_suppression_staff_page_size();
	if ( $total > $size ) {
		/* translators: 1: rows shown, 2: rows on the list. */
		$parts[] = sprintf( __( 'Showing the newest %1$d of %2$d.', 'mankai-crm' ), $size, $total );
	}
	$old = function_exists( 'mankai_portal_email_events_optout_list' ) ? count( mankai_portal_email_events_optout_list() ) : 0;
	if ( $old > 0 ) {
		/* translators: %d: how many addresses. */
		$parts[] = sprintf( _n( '%d more address unsubscribed from reminder emails through an older link; Mankai keeps no address for it.', '%d more addresses unsubscribed from reminder emails through older links; Mankai keeps no address for them.', $old, 'mankai-crm' ), $old );
	}
	return implode( ' ', $parts );
}

/**
 * One row of the card.
 *
 * @param array<string,mixed> $row A stored suppression row.
 * @return array<string,mixed>
 */
function mankai_suppression_staff_row_node( array $row ) {
	$reasons = mankai_suppression_reason_labels();
	$sources = mankai_suppression_source_labels();
	$reason  = (string) ( $reasons[ (string) $row['reason'] ] ?? $row['reason'] );
	$source  = (string) ( $sources[ (string) $row['source'] ] ?? '' );
	$what    = array( mankai_settings_n_el( 'span', array(), array( '' !== $source ? $reason . ' ' . $source : $reason ) ) );
	if ( '' !== (string) $row['detail'] ) {
		$what[] = mankai_settings_n_el( 'span', array( 'class' => 'cp-cs-suppress__detail' ), array( (string) $row['detail'] ) );
	}
	$email = (string) $row['email'];
	$time  = strtotime( (string) $row['created_at'] . ' UTC' );
	$cell  = static function ( $more, array $kids ) {
		return mankai_settings_n_el( 'td', array( 'class' => trim( 'cp-cs-suppress__td ' . $more ) ), $kids );
	};
	return mankai_settings_n_el(
		'tr',
		array( 'class' => 'cp-cs-suppress__row' ),
		array(
			$cell( 'cp-cs-suppress__address', array( '' !== $email ? $email : __( 'Address erased on request', 'mankai-crm' ) ) ),
			$cell( '', $what ),
			$cell( '', array( 'all' === $row['stream'] ? __( 'Every email', 'mankai-crm' ) : __( 'Marketing emails', 'mankai-crm' ) ) ),
			$cell( 'cp-cs-suppress__when', array( $time ? wp_date( (string) get_option( 'date_format', 'Y-m-d' ), $time ) : '' ) ),
			$cell( 'cp-cs-suppress__actions', array( mankai_suppression_staff_remove_node( $row ) ) ),
		)
	);
}

/**
 * Remove, asked first: the row's details element opens to one sentence and the signed link.
 *
 * @param array<string,mixed> $row A stored suppression row.
 * @return array<string,mixed>
 */
function mankai_suppression_staff_remove_node( array $row ) {
	$ask = 'all' === $row['stream']
		? __( 'Emails to this address go out again, the studio’s own too.', 'mankai-crm' )
		: __( 'Marketing emails to this address go out again.', 'mankai-crm' );
	return mankai_settings_n_el(
		'details',
		array( 'class' => 'cp-cs-suppress__remove' ),
		array(
			mankai_settings_n_el( 'summary', array( 'class' => 'crm-btn crm-btn--secondary crm-btn--sm cp-cs-suppress__ask' ), array( __( 'Remove', 'mankai-crm' ) ) ),
			mankai_settings_n_el(
				'div',
				array( 'class' => 'cp-cs-suppress__confirm' ),
				array(
					mankai_settings_n_el( 'p', array( 'class' => 'cp-cs-suppress__confirm-text' ), array( $ask ) ),
					mankai_settings_n_el(
						'a',
						array(
							'class' => 'crm-btn crm-btn--danger crm-btn--sm',
							'href'  => esc_url_raw( mankai_suppression_remove_url( (string) $row['email_hash'], (string) $row['stream'] ) ),
						),
						array( __( 'Yes, take it off the list', 'mankai-crm' ) )
					),
				)
			),
		)
	);
}

/**
 * The admin-post action behind Remove: nonce for that row, then staff only, then back to Email delivery.
 *
 * @return void
 */
function mankai_suppression_handle_remove() {
	$hash   = strtolower( mankai_request_get_text( 'h' ) );
	$stream = mankai_request_get_key( 's' );
	check_admin_referer( 'mankai_suppression_remove|' . $hash . '|' . $stream );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to change this list.', 'mankai-crm' ), '', array( 'response' => 403 ) );
		return;
	}
	if ( preg_match( '/^[a-f0-9]{64}$/', $hash ) && in_array( $stream, mankai_suppression_streams(), true ) ) {
		mankai_suppression_remove_hash( $hash, $stream );
	}
	wp_safe_redirect( mankai_suppression_staff_page_url() );
	exit;
}
