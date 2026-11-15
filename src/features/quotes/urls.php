<?php
/**
 * Where quotes live in the staff screens: the quote editor (route
 * quotes-edit) and a quote's view in the quotes workspace.
 *
 * Always loaded with the quote domain, so links built on any staff screen
 * (a client, a lead, a session's source quote, the dashboard, the command
 * palette) work, not only on the quotes route.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The quote editor for one quote, or for a new one.
 *
 * @param int                 $quote_id Quote post ID, 0 for a new quote.
 * @param array<string,mixed> $query    More query values (client, lead, from).
 * @return string
 */
function mankai_quote_editor_url( $quote_id = 0, array $query = array() ) {
	$quote_id = absint( $quote_id );
	$query    = array_merge( array( 'quote' => $quote_id ? $quote_id : 'new' ), $query );
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		return (string) mankai_admin_portal_url( 'quotes-edit', $query );
	}
	return add_query_arg(
		array_merge(
			array(
				'page'  => 'mankai',
				'route' => 'quotes-edit',
			),
			$query
		),
		admin_url( 'admin.php' )
	);
}

/**
 * URL to start a new quote in the editor, for a client or a lead when known.
 *
 * @param int $mankai_user_id WordPress user ID (client, or lead with an account), or 0.
 * @param int $mankai_lead_id Lead post ID (email-only lead), or 0.
 * @return string
 */
function mankai_quote_portal_new_quote_url( $mankai_user_id = 0, $mankai_lead_id = 0 ) {
	$query = array();
	if ( absint( $mankai_user_id ) ) {
		$query['client'] = absint( $mankai_user_id );
	} elseif ( absint( $mankai_lead_id ) ) {
		$query['lead'] = absint( $mankai_lead_id );
	}
	return mankai_quote_editor_url( 0, $query );
}

/**
 * A quote's view in the quotes workspace (the list when the ID is 0).
 *
 * @param int $quote_id Quote post ID.
 * @return string
 */
function mankai_quote_portal_view_url( $quote_id ) {
	$quote_id = absint( $quote_id );
	$query    = $quote_id ? array( 'cp_quote_id' => $quote_id ) : array();
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		return (string) mankai_admin_portal_url( 'quotes', $query );
	}
	return add_query_arg(
		array_merge(
			array(
				'page'  => 'mankai',
				'route' => 'quotes',
			),
			$query
		),
		admin_url( 'admin.php' )
	);
}
