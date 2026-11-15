<?php
/**
 * The phone app's notification devices in WordPress's privacy tools.
 *
 * The plugin's own tools (src/features/privacy/) answer Tools > Export Personal Data and Tools > Erase Personal
 * Data for everything else it keeps. This adds the devices registered for notifications (push.php), through the
 * same two WordPress filters and under the same rules: the person is found by the exact email address on the
 * request, a staff account is never erased, and a second run changes nothing. A removed account's devices go with
 * it (mankai_phone_app_privacy_forget_user()).
 *
 * It only registers; push.php loads when WordPress first calls it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'wp_privacy_personal_data_exporters', 'mankai_phone_app_privacy_register_exporter' );
// Before the plugin's other erasers (priority 10): they end with the account, which this one finds the person through.
add_filter( 'wp_privacy_personal_data_erasers', 'mankai_phone_app_privacy_register_eraser', 5 );
add_action( 'deleted_user', 'mankai_phone_app_privacy_forget_user' );

/**
 * Whether the plugin's privacy tools are there to find the person (src/features/privacy/), and push.php is loaded.
 *
 * @return bool
 */
function mankai_phone_app_privacy_ready() {
	if ( ! function_exists( 'mankai_privacy_load' ) ) {
		return false;
	}
	require_once __DIR__ . '/push.php';
	return true;
}

/**
 * Adds the devices exporter to WordPress's list.
 *
 * @param array<string,array<string,mixed>> $exporters Registered exporters.
 * @return array<string,array<string,mixed>>
 */
function mankai_phone_app_privacy_register_exporter( $exporters ) {
	$exporters                    = is_array( $exporters ) ? $exporters : array();
	$exporters['mankai-crm-push'] = array(
		'exporter_friendly_name' => __( 'Mankai notification devices', 'mankai-crm' ),
		'callback'               => 'mankai_phone_app_privacy_export',
	);
	return $exporters;
}

/**
 * Adds the devices eraser to WordPress's list.
 *
 * @param array<string,array<string,mixed>> $erasers Registered erasers.
 * @return array<string,array<string,mixed>>
 */
function mankai_phone_app_privacy_register_eraser( $erasers ) {
	$erasers                    = is_array( $erasers ) ? $erasers : array();
	$erasers['mankai-crm-push'] = array(
		'eraser_friendly_name' => __( 'Mankai notification devices', 'mankai-crm' ),
		'callback'             => 'mankai_phone_app_privacy_erase',
	);
	return $erasers;
}

/**
 * The devices exporter WordPress calls.
 *
 * @param string $email_address Address on the request.
 * @param int    $page          Page, starting at 1.
 * @return array{data:array<int,array<string,mixed>>,done:bool}
 */
function mankai_phone_app_privacy_export( $email_address, $page = 1 ) {
	if ( ! mankai_phone_app_privacy_ready() ) {
		return array(
			'data' => array(),
			'done' => true,
		);
	}
	return mankai_portal_pro_privacy_export_push( (string) $email_address, max( 1, (int) $page ) );
}

/**
 * The devices eraser WordPress calls.
 *
 * @param string $email_address Address on the request.
 * @param int    $page          Page, starting at 1.
 * @return array<string,mixed>
 */
function mankai_phone_app_privacy_erase( $email_address, $page = 1 ) {
	if ( ! mankai_phone_app_privacy_ready() ) {
		return array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
	return mankai_portal_pro_privacy_erase_push( (string) $email_address, max( 1, (int) $page ) );
}

/**
 * Deletes the notification devices of an account that was deleted in Users.
 *
 * WordPress's own tools never delete a staff account (the plugin's erasers refuse one and say to remove it in
 * Users), so this is where a removed team member's devices go.
 *
 * @param int $user_id The account that was deleted.
 * @return void
 */
function mankai_phone_app_privacy_forget_user( $user_id ) {
	if ( mankai_phone_app_privacy_ready() ) {
		mankai_portal_pro_privacy_delete_devices( (int) $user_id );
	}
}
