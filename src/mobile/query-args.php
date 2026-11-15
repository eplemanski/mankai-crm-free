<?php
/**
 * The address-bar values the phone pages read, gathered once by name.
 *
 * Several phone functions take a GET-like array (which view to draw, a list's search and filters). They
 * get one built here from the readers in src/core/request-input.php: only the names a phone page uses, each
 * value cleaned where it is read. Nothing here changes data.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The named address values that are present, as plain text.
 *
 * @param string[] $names Query keys to look for.
 * @return array<string, string> Key => cleaned text, only for keys the address carries.
 */
function mankai_mobile_query_args( array $names ) {
	$args = array();
	foreach ( $names as $name ) {
		$value = mankai_request_get_text( $name, null );
		if ( null !== $value ) {
			$args[ $name ] = $value;
		}
	}
	return $args;
}

/**
 * Every query key the phone's view resolvers, its lists and its dashboard deep links read.
 *
 * @return string[]
 */
function mankai_mobile_view_query_names() {
	return array(
		'bucket',
		'conversation',
		'cp_action_items',
		'cp_add_session',
		'cp_compose',
		'cp_conversation_id',
		'cp_convert_lead',
		'cp_delete_lead',
		'cp_delete_session',
		'cp_doc_instance',
		'cp_doc_manage',
		'cp_doc_view',
		'cp_edit_appointment',
		'cp_edit_session',
		'cp_edit_user',
		'cp_manage_session',
		'cp_open_add_client',
		'cp_quick_session',
		'cp_search',
		'cp_session_archive',
		'cp_session_id',
		'cp_session_payment',
		'cp_session_post_update',
		'cp_thread_id',
		'cp_type',
		'cp_user_archive',
		'cp_user_id',
		'cp_users_order',
		'cp_users_sort',
		'cp_view_lead',
		'cp_view_user',
		'filter',
		'inbox',
		'mankai_add_client',
		'thread',
	);
}

/**
 * The address values the phone's view resolvers and lists read.
 *
 * @return array<string, string>
 */
function mankai_mobile_view_query_args() {
	return mankai_mobile_query_args( mankai_mobile_view_query_names() );
}

/**
 * The address values the phone's expenses list reads (its search, period, client, account and page).
 *
 * @return array<string, string>
 */
function mankai_mobile_expense_query_args() {
	return mankai_mobile_query_args(
		array(
			'cp_ex_account',
			'cp_ex_cat',
			'cp_ex_client',
			'cp_ex_df',
			'cp_ex_dt',
			'cp_ex_page',
			'cp_ex_search',
		)
	);
}
