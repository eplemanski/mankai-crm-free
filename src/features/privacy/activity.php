<?php
/**
 * The studio's activity history about a person.
 *
 * The activity log is the feed behind the Overview and the Activity page: one row each time
 * something happened with a client (an email was sent, a gallery was opened, a payment arrived).
 * Rows name the client by account number, and some carry a name in their wording.
 *
 * Export lists the rows (when, what). Erase keeps the rows, so the feed's history and counts stay
 * true, and takes the person out of them: the account number comes off, and the person's name is
 * replaced in the wording. They read "A client" from then on, as rows of a deleted account do.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_privacy_load( 'subject.php' );
mankai_privacy_load( 'export-format.php' );

/**
 * Rows handled per request.
 *
 * @return int
 */
function mankai_privacy_activity_page_size() {
	return 200;
}

/**
 * The activity table when it is there with the client column, else ''.
 *
 * @return string
 */
function mankai_privacy_activity_table() {
	if ( ! function_exists( 'mankai_portal_activity_log_table_name' ) || ! function_exists( 'mankai_portal_activity_log_schema_ready' ) || ! mankai_portal_activity_log_schema_ready() ) {
		return '';
	}
	return mankai_portal_activity_log_table_name();
}

/**
 * A row's title and description as plain text: the feed's wording carries links and bold.
 *
 * @param array<string,mixed> $row Activity row.
 * @return string
 */
function mankai_privacy_activity_text( array $row ) {
	$text = trim( (string) $row['title'] ) . ( '' !== trim( (string) $row['description'] ) ? ' - ' . trim( (string) $row['description'] ) : '' );
	return trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) );
}

/**
 * The activity export: the person's rows, a page of them per item.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page, from 1.
 * @return array{data:array<int,array<string,mixed>>,done:bool}
 */
function mankai_privacy_export_activity( $email, $page ) {
	global $wpdb;
	$subject = mankai_privacy_subject( $email );
	$table   = mankai_privacy_activity_table();
	$size    = mankai_privacy_activity_page_size();
	if ( '' === $table || ! $subject['user_id'] ) {
		return array(
			'data' => array(),
			'done' => true,
		);
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT created_at, title, description FROM %i WHERE client_user_id = %d OR actor_user_id = %d OR ( object_type = 'client' AND object_id = %d ) ORDER BY id ASC LIMIT %d OFFSET %d", $table, $subject['user_id'], $subject['user_id'], $subject['user_id'], $size, ( $page - 1 ) * $size ), ARRAY_A );
	$data = array();
	foreach ( $rows as $row ) {
		$data[] = array(
			'name'  => mankai_privacy_export_time( (string) $row['created_at'] ),
			'value' => mankai_privacy_activity_text( $row ),
		);
	}
	$items = $data ? array(
		array(
			'group_id'    => 'mankai-activity',
			'group_label' => __( 'Mankai activity history', 'mankai-crm' ),
			'item_id'     => 'mankai-activity-' . (int) $page,
			'data'        => $data,
		),
	) : array();
	return array(
		'data' => $items,
		'done' => count( $rows ) < $size,
	);
}

/**
 * The activity erase.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page, from 1 (only the first carries the message).
 * @return array<string,mixed>
 */
function mankai_privacy_erase_activity( $email, $page ) {
	global $wpdb;
	$subject = mankai_privacy_subject( $email );
	if ( $subject['staff'] ) {
		return mankai_privacy_refuse_staff();
	}
	$table = mankai_privacy_activity_table();
	$user  = $subject['user_id'];
	if ( '' === $table || ! $user ) {
		return mankai_privacy_erase_result( false, false, array(), true );
	}
	$size = 100;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, title, description, metadata FROM %i WHERE client_user_id = %d OR actor_user_id = %d OR ( object_type = 'client' AND object_id = %d ) ORDER BY id ASC LIMIT %d", $table, $user, $user, $user, $size ), ARRAY_A );
	foreach ( $rows as $row ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET title = %s, description = %s, metadata = %s, client_user_id = IF( client_user_id = %d, 0, client_user_id ), actor_user_id = IF( actor_user_id = %d, 0, actor_user_id ), object_id = IF( object_type = 'client' AND object_id = %d, 0, object_id ) WHERE id = %d",
				$table,
				mankai_privacy_scrub_names( (string) $row['title'], $subject['names'] ),
				mankai_privacy_scrub_names( (string) $row['description'], $subject['names'] ),
				mankai_privacy_scrub_names( (string) $row['metadata'], $subject['names'] ),
				$user,
				$user,
				$user,
				(int) $row['id']
			)
		);
	}
	$message = 1 === $page && $rows ? __( 'Activity history was kept, with the person\'s account number and name taken out. It reads "A client" from now on.', 'mankai-crm' ) : '';
	return mankai_privacy_erase_result( (bool) $rows, false, array( $message ), count( $rows ) < $size || $page > 400 );
}
