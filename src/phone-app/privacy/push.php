<?php
/**
 * The phone devices registered for an account's notifications.
 *
 * One row per browser or phone in the mankai_portal_push_subscriptions table (src/phone-app/push/store.php):
 * which account it belongs to, a name for the device, when it was added and last used, and the push
 * service address and keys a notification is sent to. Only staff register a device, so these rows
 * are about the studio's own team. They matter here for two reasons: a person who was on the team
 * and is now a client leaves their devices behind, and a removed team member's devices must go with
 * the account.
 *
 * Export lists each device by name and date. The address and the keys are secrets that let anyone
 * who holds them send to that device, so they are never exported. Erase deletes the devices of a
 * client's account; a staff account is never erased (the free tools refuse it and say to remove the
 * account in Users, which mankai_phone_app_privacy_forget_user() answers by deleting its devices).
 *
 * This file does not use the push module's own functions: it loads only when WordPress's privacy tools call it,
 * and reads the table directly.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_privacy_load( 'subject.php' );
mankai_privacy_load( 'export-format.php' );

/**
 * Devices per page of the export.
 *
 * @return int
 */
function mankai_portal_pro_privacy_push_page_size() {
	return 50;
}

/**
 * The subscriptions table when it exists, else ''.
 *
 * @return string
 */
function mankai_portal_pro_privacy_push_table() {
	global $wpdb;
	$table = $wpdb->prefix . 'mankai_portal_push_subscriptions';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a schema check on the plugin's own table.
	return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ? $table : '';
}

/**
 * Deletes every device registered to an account.
 *
 * @param int $user_id Account id.
 * @return int Devices deleted.
 */
function mankai_portal_pro_privacy_delete_devices( $user_id ) {
	global $wpdb;
	$table = mankai_portal_pro_privacy_push_table();
	if ( '' === $table || $user_id < 1 ) {
		return 0;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d', $table, $user_id ) );
}

/**
 * The devices export: one item per device.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page, from 1.
 * @return array{data:array<int,array<string,mixed>>,done:bool}
 */
function mankai_portal_pro_privacy_export_push( $email, $page ) {
	global $wpdb;
	$subject = mankai_privacy_subject( $email );
	$table   = mankai_portal_pro_privacy_push_table();
	$size    = mankai_portal_pro_privacy_push_page_size();
	if ( '' === $table || ! $subject['user_id'] ) {
		return array(
			'data' => array(),
			'done' => true,
		);
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table. The address and keys are not selected on purpose.
	$rows  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, label, created_at, last_seen_at, last_success_at FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d', $table, $subject['user_id'], $size, ( $page - 1 ) * $size ), ARRAY_A );
	$items = array();
	foreach ( $rows as $row ) {
		$items[] = array(
			'group_id'    => 'mankai-push-devices',
			'group_label' => __( 'Mankai notification devices', 'mankai-crm' ),
			'item_id'     => 'mankai-push-device-' . (int) $row['id'],
			'data'        => mankai_privacy_row_rows(
				$row,
				array(
					'label'           => __( 'Device', 'mankai-crm' ),
					'created_at'      => __( 'Added', 'mankai-crm' ),
					'last_seen_at'    => __( 'Last seen', 'mankai-crm' ),
					'last_success_at' => __( 'Last notification sent', 'mankai-crm' ),
				)
			),
		);
	}
	return array(
		'data' => $items,
		'done' => count( $rows ) < $size,
	);
}

/**
 * The devices erase.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page; everything is done on the first.
 * @return array<string,mixed>
 */
function mankai_portal_pro_privacy_erase_push( $email, $page ) {
	unset( $page );
	$subject = mankai_privacy_subject( $email );
	if ( $subject['staff'] ) {
		return mankai_privacy_refuse_staff();
	}
	$deleted = $subject['user_id'] ? mankai_portal_pro_privacy_delete_devices( $subject['user_id'] ) : 0;
	$message = $deleted ? __( 'Phone notification devices still registered to the account were deleted.', 'mankai-crm' ) : '';
	return mankai_privacy_erase_result( (bool) $deleted, false, array( $message ), true );
}
