<?php
/**
 * The phone Clients page's list data: the rows, the type tabs and the load-more address.
 *
 * Moved out of renderers.php (sweep 5, 2026-10) so each phone data builder there stays under 100 lines; the code is
 * the same code, in the same order.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the Clients list screen's data.
 *
 * @param bool   $use_portal            Whether MkPortal URLs are available.
 * @param string $mobile_base           The Clients page's phone address.
 * @param bool   $open_add_client_sheet Whether the request asked for the Add client sheet to open.
 * @return array<string, mixed>
 */
function mankai_mobile_users_list_data( $use_portal, $mobile_base, $open_add_client_sheet ) {
	$list = mankai_clients_get_list_data( mankai_mobile_view_query_args() );

	$comm_ok = function_exists( 'mankai_conv_schema_ready' ) && mankai_conv_schema_ready();

	$rows = mankai_mobile_users_list_rows( $list['classified'], $comm_ok );

	$type_chip_urls = mankai_mobile_users_type_chip_urls( $list, $use_portal );

	$actions = array(
		array(
			'id'              => 'add-client',
			'label'           => __( 'Add client', 'mankai-crm' ),
			'url'             => '#',
			'primary'         => true,
			'mobile_behavior' => 'sheet',
			'sheet_target'    => 'cpm-sheet-add-client',
			'surface'         => array( 'bar' => true ),
		),
	);

	$clients_per_page = 15;
	$clients_paged    = max( 1, mankai_request_get_int( 'cp_clients_paged', 1 ) );
	$clients_total    = count( $rows );
	$rows             = array_slice( $rows, 0, $clients_paged * $clients_per_page );
	$clients_has_more = $clients_total > count( $rows );

	$load_more_url = mankai_mobile_users_load_more_url( $list, $clients_paged, $mobile_base );

	return array(
		'view'                  => 'list',
		'route_slug'            => 'users',
		'route'                 => 'users',
		'title'                 => $list['hub_label'],
		'rows'                  => $rows,
		'type_filter'           => $list['type_filter'],
		'type_chip_urls'        => $type_chip_urls,
		'search_placeholder'    => __( 'Search clients', 'mankai-crm' ),
		'filters'               => array( 'search' => $list['search_term'] ),
		'search_action'         => $mobile_base,
		'list_sort_preserve'    => $list['sort_preserve'],
		'empty_message'         => __( 'No contacts match your search.', 'mankai-crm' ),
		'actions'               => $actions,
		'open_add_client_sheet' => $open_add_client_sheet,
		'clients_has_more'      => $clients_has_more,
		'clients_total'         => $clients_total,
		'load_more_url'         => $load_more_url,
		'add_client_sheet'      => array(
			'ajax_url'   => admin_url( 'admin-ajax.php' ),
			'nonce'      => wp_create_nonce( 'mankai_add_client' ),
			'sheet_mode' => true,
		),
	);
}

/**
 * Shapes the classified people into the phone's list rows.
 *
 * @param array<int, array<string, mixed>> $classified People from {@see mankai_clients_get_list_data()}.
 * @param bool                             $comm_ok    Whether Messages is ready (rows then carry a message address).
 * @return array<int, array<string, mixed>>
 */
function mankai_mobile_users_list_rows( $classified, $comm_ok ) {
	$rows = array();
	foreach ( $classified as $entry ) {
		if ( ! empty( $entry['is_email_only_lead'] ) ) {
			$name  = (string) ( $entry['lead_name'] ?? '' );
			$email = (string) ( $entry['lead_email'] ?? '' );

			$rows[] = array(
				'name'               => $name,
				'email'              => $email,
				'phone'              => '',
				'user_id'            => 0,
				'lead_id'            => (int) ( $entry['lead_id'] ?? 0 ),
				'is_email_only_lead' => true,
				'type_label'         => __( 'Lead', 'mankai-crm' ),
				'type_raw'           => 'lead',
				'message_url'        => $comm_ok ? mankai_mobile_clients_message_url( $email, 0 ) : '',
			);
			continue;
		}

		$user = $entry['user'] ?? null;
		if ( ! $user instanceof WP_User ) {
			continue;
		}
		$uid  = (int) $user->ID;
		$name = mankai_i18n_full_name( $user->first_name, $user->last_name );
		if ( '' === $name ) {
			$name = $user->display_name;
		}
		$phone = mankai_portal_user_phone( $uid );

		$entry_type     = (string) ( $entry['type'] ?? 'Lead' );
		$entry_type_raw = sanitize_key( strtolower( $entry_type ) );

		$user_email = (string) $user->user_email;

		$rows[] = array(
			'name'               => $name,
			'email'              => $user_email,
			'phone'              => $phone,
			'user_id'            => $uid,
			'is_email_only_lead' => false,
			'type_label'         => function_exists( 'mankai_admin_portal_translate_user_type_label' ) ? mankai_admin_portal_translate_user_type_label( $entry_type ) : $entry_type,
			'type_raw'           => $entry_type_raw,
			'message_url'        => $comm_ok ? mankai_mobile_clients_message_url( $user_email, $uid ) : '',
		);
	}

	return $rows;
}

/**
 * Builds the All, Clients and Leads tabs with their addresses.
 *
 * @param array<string, mixed> $list       List data from {@see mankai_clients_get_list_data()}.
 * @param bool                 $use_portal Whether MkPortal URLs are available.
 * @return array<int, array{key: string, label: string, url: string}>
 */
function mankai_mobile_users_type_chip_urls( $list, $use_portal ) {
	$base_for_chips = $use_portal ? mankai_admin_portal_url( 'users' ) : admin_url( 'admin.php?page=mankai-crm-menu-users' );
	$type_chips     = array(
		array(
			'key'   => '',
			'label' => __( 'All', 'mankai-crm' ),
		),
		array(
			'key'   => 'client',
			'label' => __( 'Clients', 'mankai-crm' ),
		),
		array(
			'key'   => 'lead',
			'label' => __( 'Leads', 'mankai-crm' ),
		),
	);
	$type_chip_urls = array();
	foreach ( $type_chips as $chip ) {
		$k                = (string) ( $chip['key'] ?? '' );
		$type_chip_urls[] = array(
			'key'   => $k,
			'label' => (string) ( $chip['label'] ?? '' ),
			'url'   => add_query_arg(
				'cp_surface',
				'mobile',
				mankai_clients_users_list_build_type_url( $base_for_chips, $k, $list['search_term'], $list['sort_preserve'] )
			),
		);
	}

	return $type_chip_urls;
}

/**
 * Builds the address of the next page of the Clients list, keeping the type, search and sort.
 *
 * @param array<string, mixed> $list          List data from {@see mankai_clients_get_list_data()}.
 * @param int                  $clients_paged The page being shown.
 * @param string               $mobile_base   The Clients page's phone address.
 * @return string
 */
function mankai_mobile_users_load_more_url( $list, $clients_paged, $mobile_base ) {
	$load_more_args = array(
		'cp_surface'       => 'mobile',
		'cp_clients_paged' => $clients_paged + 1,
	);
	if ( $list['type_filter'] && in_array( $list['type_filter'], array( 'client', 'lead' ), true ) ) {
		$load_more_args['cp_type'] = $list['type_filter'];
	}
	if ( $list['search_term'] ) {
		$load_more_args['cp_search'] = $list['search_term'];
	}
	if ( ! empty( $list['sort_preserve']['cp_users_sort'] ) && 'last_activity' === $list['sort_preserve']['cp_users_sort'] ) {
		$load_more_args['cp_users_sort']  = 'last_activity';
		$load_more_args['cp_users_order'] = $list['sort_preserve']['cp_users_order'] ?? 'desc';
	}
	$load_more_url = add_query_arg( $load_more_args, $mobile_base );

	return $load_more_url;
}
