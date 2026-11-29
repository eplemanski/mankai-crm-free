<?php
/**
 * Coupons (route `coupons`): what the browser-drawn Coupons screen reads (src/app/resources/coupons.php): the
 * list's address, the search and the column filters (Applies To, Status), and a coupon's row. The page itself
 * is drawn by the browser.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The client accounts the dialog's "Assigned user" offers: the first 200 users, as "Name (email)".
 *
 * @return array<int,array{id:int,label:string}>
 */
function mankai_portal_admin_coupons_user_choices() {
	$users = array();
	$found = get_users(
		array(
			'fields' => array( 'ID', 'display_name', 'user_email' ),
			'number' => 200,
		)
	);
	foreach ( $found as $u ) {
		$users[] = array(
			'id'    => (int) $u->ID,
			'label' => $u->display_name . ' (' . $u->user_email . ')',
		);
	}
	return $users;
}

/**
 * The list's address with its search and column filters, changed by $change (a '' value drops
 * that one): the column filters' choices and Clear, and the pagination.
 *
 * @param array<string,mixed>  $fa     Filter args (base_url, search, status, applies).
 * @param array<string,string> $change Query arg => value.
 * @return string
 */
function mankai_portal_admin_coupons_list_url( array $fa, array $change = array() ) {
	$query = array_merge(
		array(
			'cp_cpn_search'  => (string) ( $fa['search'] ?? '' ),
			'cp_cpn_status'  => (string) ( $fa['status'] ?? '' ),
			'cp_cpn_applies' => (string) ( $fa['applies'] ?? '' ),
		),
		$change
	);
	return add_query_arg( array_map( 'rawurlencode', array_filter( $query, 'strlen' ) ), (string) ( $fa['base_url'] ?? '' ) );
}

/**
 * What a column filter compares on one coupon: its status ('active' or 'inactive') or what it
 * applies to ('retainer', 'session' or 'both').
 *
 * @param array<string,mixed> $coupon Coupon row.
 * @param string              $column 'status' or 'applies'.
 * @return string
 */
function mankai_portal_admin_coupons_row_value( array $coupon, $column ) {
	if ( 'status' === $column ) {
		return empty( $coupon['active'] ) ? 'inactive' : 'active';
	}
	return sanitize_key( (string) ( $coupon['applies_to'] ?? 'retainer' ) );
}

/**
 * The coupons the search (the code or the assigned user's name) and the column filters leave.
 *
 * @param array<int,array<string,mixed>> $coupons Coupon rows.
 * @param array<string,mixed>            $fa      Filter args (search, status, applies).
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_admin_coupons_filter_rows( array $coupons, array $fa ) {
	$search = strtolower( (string) ( $fa['search'] ?? '' ) );
	$view   = array();
	foreach ( $coupons as $coupon ) {
		foreach ( array( 'status', 'applies' ) as $column ) {
			$want = (string) ( $fa[ $column ] ?? '' );
			if ( '' !== $want && mankai_portal_admin_coupons_row_value( $coupon, $column ) !== $want ) {
				continue 2;
			}
		}
		if ( '' !== $search ) {
			$uid  = (int) ( $coupon['assigned_user'] ?? 0 );
			$user = $uid ? get_userdata( $uid ) : false;
			$hay  = strtolower( (string) ( $coupon['code'] ?? '' ) ) . ( $user ? ' ' . strtolower( $user->display_name ) : '' );
			if ( false === strpos( $hay, $search ) ) {
				continue;
			}
		}
		$view[] = $coupon;
	}
	return $view;
}

/**
 * One column's filter as the shared column filter's arguments: each choice with its count and address.
 *
 * @param array<string,mixed>  $fa      Filter args, with rows (every coupon).
 * @param string               $column  'status' or 'applies'; its query arg is cp_cpn_<column>.
 * @param string               $label   The column's name.
 * @param array<string,string> $choices Value => label.
 * @return array<string,mixed> For mankai_admin_portal_column_filter_html().
 */
function mankai_portal_admin_coupons_column_filter_args( array $fa, $column, $label, array $choices ) {
	$param   = 'cp_cpn_' . $column;
	$current = (string) ( $fa[ $column ] ?? '' );
	$rows    = mankai_portal_admin_coupons_filter_rows( (array) ( $fa['rows'] ?? array() ), array_merge( $fa, array( $column => '' ) ) );
	$counts  = array_count_values(
		array_map(
			static function ( $coupon ) use ( $column ) {
				return mankai_portal_admin_coupons_row_value( $coupon, $column );
			},
			$rows
		)
	);
	$options = array();
	foreach ( $choices as $value => $name ) {
		$on        = (string) $value === $current;
		$options[] = array(
			'label'  => $name,
			'count'  => (int) ( $counts[ $value ] ?? 0 ),
			'active' => $on,
			'url'    => mankai_portal_admin_coupons_list_url( $fa, array( $param => $on ? '' : (string) $value ) ),
		);
	}
	return array(
		'key'       => 'cpn-' . $column,
		'label'     => $label,
		'display'   => $choices[ $current ] ?? $label,
		'active'    => '' !== $current,
		'sections'  => array(
			array(
				'total'   => count( $rows ),
				'limit'   => count( $options ),
				'options' => $options,
			),
		),
		'clear_url' => mankai_portal_admin_coupons_list_url( $fa, array( $param => '' ) ),
	);
}

/**
 * A column filter's choices: what a coupon applies to, or its status.
 *
 * @param string $column 'applies' or 'status'.
 * @return array<string,string> Value => label.
 */
function mankai_portal_admin_coupons_filter_choices( $column ) {
	if ( 'applies' === $column ) {
		return array(
			'retainer' => __( 'Retainer', 'mankai-crm' ),
			'session'  => __( 'Session', 'mankai-crm' ),
			'both'     => __( 'Both', 'mankai-crm' ),
		);
	}
	return array(
		'active'   => __( 'Active', 'mankai-crm' ),
		'inactive' => __( 'Inactive', 'mankai-crm' ),
	);
}

/**
 * What one coupon's row shows, as text: the discount ("10%"), what it applies to, the usage ("2 / 5" or "2 / ∞"),
 * who it is for, and its status with the pill's classes.
 *
 * @param array<string,mixed> $c Coupon row.
 * @return array{discount:string,applies:string,usage:string,who:string,active:bool,status:string,status_class:string}
 */
function mankai_portal_admin_coupons_row_parts( array $c ) {
	$max  = (int) ( $c['max_uses'] ?? 0 );
	$au   = (int) ( $c['assigned_user'] ?? 0 );
	$user = $au ? get_userdata( $au ) : false;
	$on   = ! empty( $c['active'] );
	return array(
		'discount'     => (string) $c['discount_pct'] . '%',
		'applies'      => mankai_portal_admin_coupons_filter_choices( 'applies' )[ (string) ( $c['applies_to'] ?? 'retainer' ) ] ?? ucfirst( (string) ( $c['applies_to'] ?? 'retainer' ) ),
		'usage'        => (string) (int) ( $c['used_count'] ?? 0 ) . ' / ' . ( $max ? (string) $max : '∞' ),
		/* translators: %d: WordPress user ID */
		'who'          => $user ? $user->display_name : ( $au ? sprintf( __( 'User #%d', 'mankai-crm' ), $au ) : __( 'Anyone', 'mankai-crm' ) ),
		'active'       => $on,
		'status'       => $on ? __( 'Active', 'mankai-crm' ) : __( 'Inactive', 'mankai-crm' ),
		'status_class' => $on ? 'cp-admin-status--active cp-admin-status--success cp-admin-status--solid' : 'cp-admin-status--inactive cp-admin-status--neutral',
	);
}

/**
 * The list's two column filters as the list reads them: a value it does not know is no filter, and Applies To is no
 * filter where its column does not show.
 *
 * @param string $status  'active' or 'inactive'.
 * @param string $applies 'retainer', 'session' or 'both'.
 * @return array{0:string,1:string} [ status, applies ].
 */
function mankai_portal_admin_coupons_known_filters( $status, $applies ) {
	$status  = in_array( (string) $status, array( 'active', 'inactive' ), true ) ? (string) $status : '';
	$applies = in_array( (string) $applies, array( 'retainer', 'session', 'both' ), true ) ? (string) $applies : '';
	return array( $status, mankai_coupon_show_applies_to_field() ? $applies : '' );
}
