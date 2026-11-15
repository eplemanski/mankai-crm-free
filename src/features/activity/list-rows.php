<?php
/**
 * The Activity list's markup: the records surface (the part a filter, a search or a page redraws in
 * place), a row for each event, the pages, and the empty states. Built like Payment records' list:
 * the shared table and its column filters, the shared pagination, the shared empty state.
 * The columns' filters: list-columns.php. What the rows read: list-query.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Who did an event, as the Who column shows it: a client (with the page they have), a member of the
 * studio, or an automation. The log's own actor decides, not the person the sentence puts in bold.
 *
 * @param array<string,mixed> $row A feed row with its `line`.
 * @return array{kind:string,name:string,id:int,url:string,label:string} kind is client, staff or system;
 *         label is "Client", "Studio" or "Automatic": who did it, in a word (the export's "Done by").
 */
function mankai_portal_activity_list_actor( array $row ) {
	$line = (array) ( $row['line'] ?? array() );
	$type = (string) ( $row['actor_type'] ?? '' );
	if ( 'client' === $type ) {
		$id = (int) ( $row['actor_user_id'] ?? 0 );
		if ( $id < 1 ) {
			$id = (int) ( $row['client_user_id'] ?? 0 );
		}
		$name = mankai_portal_activity_user_name( $id );
		// Only an account that is still there has a page to open.
		$url = '' !== $name ? mankai_admin_portal_url( 'users', array( 'cp_user_id' => $id ) ) : '';
		if ( '' === $name && 'client' === (string) ( $line['who_kind'] ?? '' ) ) {
			$name = (string) ( $line['who'] ?? '' ); // No account (a lead, or one that was deleted): the sentence has the name.
		}
		if ( '' === $url && 'lead' === (string) ( $row['object_type'] ?? '' ) && (int) ( $row['object_id'] ?? 0 ) > 0 ) {
			$url = mankai_admin_portal_url( 'users', array( 'cp_view_lead' => (int) $row['object_id'] ) );
		}
		return array(
			'kind'  => 'client',
			'name'  => '' !== $name ? $name : __( 'A client', 'mankai-crm' ),
			'id'    => $id,
			'url'   => $url,
			'label' => __( 'Client', 'mankai-crm' ),
		);
	}
	if ( 'user' === $type ) {
		$id   = (int) ( $row['actor_user_id'] ?? 0 );
		$name = mankai_portal_activity_user_name( $id );
		return array(
			'kind'  => 'staff',
			'name'  => '' !== $name ? $name : __( 'The studio', 'mankai-crm' ),
			'id'    => $id,
			'url'   => '',
			'label' => __( 'Studio', 'mankai-crm' ),
		);
	}
	return array(
		'kind'  => 'system',
		'name'  => __( 'Automatic', 'mankai-crm' ),
		'id'    => 0,
		'url'   => '',
		'label' => __( 'Automatic', 'mankai-crm' ),
	);
}

/**
 * The day an event happened as the When column writes it: Today, Yesterday, else "Oct 8, 2026".
 *
 * @param array<string,mixed> $row A feed row (its site-local `day` and Unix `timestamp`).
 * @return string
 */
function mankai_portal_activity_list_day_text( array $row ) {
	$day   = (string) ( $row['day'] ?? '' );
	$stamp = (int) ( $row['timestamp'] ?? 0 );
	if ( wp_date( 'Y-m-d' ) === $day ) {
		return __( 'Today', 'mankai-crm' );
	}
	if ( wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) === $day ) {
		return __( 'Yesterday', 'mankai-crm' );
	}
	return $stamp > 0 ? (string) wp_date( __( 'M j, Y', 'mankai-crm' ), $stamp ) : '';
}

/**
 * What the pages under the table are drawn from (the page, and the browser-drawn page through src/app/).
 *
 * @param array<string,mixed> $events  From mankai_portal_activity_list().
 * @param array<string,mixed> $filters The view's filters.
 * @return array<string,mixed> Arguments of mankai_ap_render_list_pagination_bar().
 */
function mankai_portal_activity_pages_args( array $events, array $filters ) {
	return array(
		'paged'            => (int) $events['paged'],
		'per_page'         => (int) $events['per_page'],
		'total_items'      => (int) $events['total'],
		'max_pages'        => (int) $events['max_pages'],
		'aria_label'       => __( 'Activity pagination', 'mankai-crm' ),
		'list_url'         => mankai_portal_activity_list_url( $filters ),
		'page_arg'         => mankai_portal_activity_list_args()['paged'],
		'show_when_single' => true,
		'item_label'       => __( 'events', 'mankai-crm' ),
	);
}

