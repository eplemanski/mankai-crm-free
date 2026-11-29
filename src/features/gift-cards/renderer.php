<?php
/**
 * Gift cards (route `gift-cards`): what the browser-drawn Gift cards screen reads (src/app/resources/gift-cards.php):
 * the list's address, the search and the column filters (Bound User, Status), and a card's row. The page itself
 * is drawn by the browser.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The list's address with its search and column filters, changed by $change (a '' value drops
 * that one): the column filters' choices and Clear, and the pagination.
 *
 * @param array<string,mixed>  $fa     Filter args (base_url, search, status, bound).
 * @param array<string,string> $change Query arg => value.
 * @return string
 */
function mankai_portal_admin_gift_cards_list_url( array $fa, array $change = array() ) {
	$query = array_merge(
		array(
			'cp_gc_search' => (string) ( $fa['search'] ?? '' ),
			'cp_gc_status' => (string) ( $fa['status'] ?? '' ),
			'cp_gc_bound'  => (string) ( $fa['bound'] ?? '' ),
		),
		$change
	);
	return add_query_arg( array_map( 'rawurlencode', array_filter( $query, 'strlen' ) ), (string) ( $fa['base_url'] ?? '' ) );
}

/**
 * What a column filter compares on one gift card: its status ('active' while it has a balance,
 * 'depleted' or 'inactive') or the ID of the user it's bound to ('0' when unbound).
 *
 * @param array<string,mixed> $card   Gift card row.
 * @param string              $column 'status' or 'bound'.
 * @return string
 */
function mankai_portal_admin_gift_cards_row_value( array $card, $column ) {
	if ( 'bound' === $column ) {
		return (string) (int) ( $card['bound_user'] ?? 0 );
	}
	if ( empty( $card['active'] ) ) {
		return 'inactive';
	}
	return (float) ( $card['balance'] ?? 0 ) > 0 ? 'active' : 'depleted';
}

/**
 * The gift cards the search (the code, the recipient or the bound user's name) and the column
 * filters leave.
 *
 * @param array<int,array<string,mixed>> $cards Gift card rows.
 * @param array<string,mixed>            $fa    Filter args (search, status, bound).
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_admin_gift_cards_filter_rows( array $cards, array $fa ) {
	$search = strtolower( (string) ( $fa['search'] ?? '' ) );
	$view   = array();
	foreach ( $cards as $card ) {
		foreach ( array( 'status', 'bound' ) as $column ) {
			$want = (string) ( $fa[ $column ] ?? '' );
			if ( '' !== $want && mankai_portal_admin_gift_cards_row_value( $card, $column ) !== $want ) {
				continue 2;
			}
		}
		if ( '' !== $search ) {
			$uid  = (int) ( $card['bound_user'] ?? 0 );
			$user = $uid ? get_userdata( $uid ) : false;
			$hay  = strtolower( (string) ( $card['code'] ?? '' ) ) . ' ' . strtolower( (string) ( $card['purchased_for'] ?? '' ) ) . ( $user ? ' ' . strtolower( $user->display_name ) : '' );
			if ( false === strpos( $hay, $search ) ) {
				continue;
			}
		}
		$view[] = $card;
	}
	return $view;
}

/**
 * The Bound User column's filter as the shared column filter's arguments (see the function above).
 *
 * @param array<string,mixed> $fa Filter args: base_url, search, status, bound and rows.
 * @return array<string,mixed> For mankai_admin_portal_column_filter_html().
 */
function mankai_portal_admin_gift_cards_bound_filter_args( array $fa ) {
	$bound   = (string) ( $fa['bound'] ?? '' );
	$label   = __( 'Bound User', 'mankai-crm' );
	$clear   = mankai_portal_admin_gift_cards_list_url( $fa, array( 'cp_gc_bound' => '' ) );
	$display = $label;
	$chosen  = array();
	if ( '0' === $bound ) {
		$display = __( 'Unbound', 'mankai-crm' );
	} elseif ( '' !== $bound ) {
		$person = mankai_admin_portal_column_filter_person( (int) $bound );
		/* translators: %d: WordPress user ID */
		$display = $person ? $person['name'] : sprintf( __( 'User #%d', 'mankai-crm' ), (int) $bound );
		$chosen  = array(
			'id'         => (int) $bound,
			'name'       => $display,
			'sub'        => $person ? $person['email'] : '',
			'avatar_url' => $person ? $person['avatar_url'] : '',
			'url'        => $clear,
		);
	}
	$unbound = count(
		array_filter(
			mankai_portal_admin_gift_cards_filter_rows( (array) ( $fa['rows'] ?? array() ), array_merge( $fa, array( 'bound' => '' ) ) ),
			static function ( $card ) {
				return 0 === (int) ( $card['bound_user'] ?? 0 );
			}
		)
	);
	return array(
		'key'       => 'gc-bound',
		'label'     => $label,
		'display'   => $display,
		'active'    => '' !== $bound,
		'kind'      => 'search',
		'sections'  => array(
			array(
				'total'   => $unbound,
				'limit'   => 1,
				'options' => array(
					array(
						'label'  => __( 'Unbound', 'mankai-crm' ),
						'count'  => $unbound,
						'active' => '0' === $bound,
						'url'    => mankai_portal_admin_gift_cards_list_url( $fa, array( 'cp_gc_bound' => '0' === $bound ? '' : '0' ) ),
					),
				),
			),
		),
		'search'    => array(
			'source'      => 'gift-card-users',
			'url'         => mankai_portal_admin_gift_cards_list_url( $fa, array( 'cp_gc_bound' => '__ID__' ) ),
			'label'       => __( 'Find a user', 'mankai-crm' ),
			'placeholder' => __( 'Search users…', 'mankai-crm' ),
			'list_label'  => __( 'Users', 'mankai-crm' ),
			'chosen'      => $chosen,
		),
		'clear_url' => $clear,
	);
}

/**
 * One column's filter as the shared column filter's arguments: each choice with its count and address.
 *
 * @param array<string,mixed>      $fa      Filter args, with rows (every card).
 * @param string                   $column  'status' or 'bound'; its query arg is cp_gc_<column>.
 * @param string                   $label   The column's name.
 * @param array<string|int,string> $choices Value => label.
 * @return array<string,mixed> For mankai_admin_portal_column_filter_html().
 */
function mankai_portal_admin_gift_cards_column_filter_args( array $fa, $column, $label, array $choices ) {
	$param   = 'cp_gc_' . $column;
	$current = (string) ( $fa[ $column ] ?? '' );
	$rows    = mankai_portal_admin_gift_cards_filter_rows( (array) ( $fa['rows'] ?? array() ), array_merge( $fa, array( $column => '' ) ) );
	$counts  = array_count_values(
		array_map(
			static function ( $card ) use ( $column ) {
				return mankai_portal_admin_gift_cards_row_value( $card, $column );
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
			'url'    => mankai_portal_admin_gift_cards_list_url( $fa, array( $param => $on ? '' : (string) $value ) ),
		);
	}
	return array(
		'key'       => 'gc-' . $column,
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
		'clear_url' => mankai_portal_admin_gift_cards_list_url( $fa, array( $param => '' ) ),
	);
}

/**
 * The Status column's choices.
 *
 * @return array<string,string> Value => label.
 */
function mankai_portal_admin_gift_cards_status_choices() {
	return array(
		'active'   => __( 'Active', 'mankai-crm' ),
		'depleted' => __( 'Depleted', 'mankai-crm' ),
		'inactive' => __( 'Inactive', 'mankai-crm' ),
	);
}

/**
 * A gift card's created date the way the rest of the CRM writes a date, in the site's own date format.
 *
 * The card keeps the moment it was made as the site's local clock reading (2026-11-03 22:50:43).
 *
 * @param mixed $created_at The stored value.
 * @return string The date, or the stored text when it can't be read as one; '' for none.
 */
function mankai_portal_admin_gift_cards_created_text( $created_at ) {
	$raw = trim( (string) $created_at );
	if ( '' === $raw ) {
		return '';
	}
	$stamp = (int) mysql2date( 'U', $raw );
	$text  = $stamp > 0 ? mankai_portal_client_date_wall( 'long', $stamp ) : '';
	return '' !== $text ? $text : $raw;
}

/**
 * What one gift card's row shows: its value and balance (amounts in the card's own currency), the recipient, who it
 * is bound to, its status with the pill's classes, and its created date.
 *
 * A gift card is minted in its own currency and keeps it for life - that is what mankai_gc_deduct() enforces before
 * letting a card pay an entity. A legacy card with no currency is USD, the same rule the ledger uses. The card's real
 * currency is shown rather than the admin display lock's USD, for the same reason
 * mankai_portal_sanitize_currency_meta() refuses to relabel stored money: the launch lock stops new non-USD
 * transactions, it does not rewrite what is already on the books.
 *
 * @param array<string,mixed> $c Gift card row.
 * @return array{value:float,balance:float,currency:string,recipient:string,bound:string,active:bool,state:string,status:string,status_class:string,created:string}
 */
function mankai_portal_admin_gift_cards_row_parts( array $c ) {
	$bound = (int) ( $c['bound_user'] ?? 0 );
	$user  = $bound ? get_userdata( $bound ) : false;
	$state = mankai_portal_admin_gift_cards_row_value( $c, 'status' );
	$pills = array(
		'active'   => 'cp-admin-status--active cp-admin-status--success cp-admin-status--solid',
		'depleted' => 'cp-admin-status--depleted cp-admin-status--warning',
		'inactive' => 'cp-admin-status--inactive cp-admin-status--neutral',
	);
	$cur   = strtoupper( trim( (string) ( $c['currency'] ?? '' ) ) );
	return array(
		'value'        => (float) ( $c['original_value'] ?? 0 ),
		'balance'      => (float) ( $c['balance'] ?? 0 ),
		'currency'     => '' === $cur ? 'USD' : $cur,
		'recipient'    => (string) ( $c['purchased_for'] ?? '-' ),
		/* translators: %d: WordPress user ID */
		'bound'        => $user ? $user->display_name : ( $bound ? sprintf( __( 'User #%d', 'mankai-crm' ), $bound ) : __( 'Unbound', 'mankai-crm' ) ),
		'active'       => ! empty( $c['active'] ),
		'state'        => $state,
		'status'       => mankai_portal_admin_gift_cards_status_choices()[ $state ],
		'status_class' => $pills[ $state ],
		'created'      => mankai_portal_admin_gift_cards_created_text( $c['created_at'] ?? '' ),
	);
}

/**
 * The list's column filters as the list reads them: a status it does not know is no filter; Bound User is '' (any),
 * '0' (unbound) or a user ID.
 *
 * @param string $status 'active', 'depleted' or 'inactive'.
 * @param string $bound  As asked.
 * @return array{0:string,1:string} [ status, bound ].
 */
function mankai_portal_admin_gift_cards_known_filters( $status, $bound ) {
	$status = in_array( (string) $status, array( 'active', 'depleted', 'inactive' ), true ) ? (string) $status : '';
	return array( $status, '' === (string) $bound ? '' : (string) absint( $bound ) );
}
