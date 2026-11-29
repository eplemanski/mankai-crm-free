<?php
/**
 * Resource `gift-cards`: the Gift cards page (route `gift-cards`, src/features/gift-cards/renderer.php) as data.
 *
 * `list` reads through the page's own functions, so the search, the column filters (Bound User with its people search,
 * Status), their counts and addresses, the rows' words and amounts and the pages are the page's for the same address.
 * Its arguments are the page's address arguments (cp_gc_search, cp_gc_status, cp_gc_bound, cp_gc_page) and the
 * remembered view applies as on the page. Every amount is formatted here, in the card's own currency.
 *
 * The writes are the page's own: `create` and `deactivate` go through mankai_gc_staff_create() and
 * mankai_gc_staff_deactivate() (src/features/gift-cards/staff-writes.php), the functions the page's admin-ajax
 * handlers go through, with their checks. `deactivate` carries the card's `version` from its row; an older one answers
 * `conflict` with the card as it now is. A create is real money: the dispatcher's `request_id` keeps a retried create
 * from issuing a second card. The screen asks for the list in the same request, after the write. Every operation is
 * refused without the finance permission.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/list-pager.php';
require_once __DIR__ . '/gift-cards-strings.php';

if ( function_exists( 'mankai_portal_lazy_require' ) ) {
	mankai_portal_lazy_require( 'features/gift-cards/renderer.php' );
}

/**
 * Permission for every operation here: whoever may manage the studio's money, as the page and its handlers ask.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_gift_cards_may( array $args ) {
	unset( $args );
	return mankai_portal_user_can_manage_finance();
}

/**
 * The collection's version: every card, as stored.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return string
 */
function mankai_app_gift_cards_version( array $args = array() ) {
	unset( $args );
	return mankai_app_version_of( mankai_gc_get_all() );
}

/**
 * The page's filter args for a view (mankai_portal_admin_gift_cards_page() builds the same from its address).
 *
 * @param array<string,mixed> $args The view's address arguments.
 * @return array<string,mixed>
 */
function mankai_app_gift_cards_view( array $args ) {
	$search                 = (string) ( $args['cp_gc_search'] ?? '' );
	$base                   = mankai_admin_portal_url( 'gift-cards' );
	list( $status, $bound ) = mankai_portal_admin_gift_cards_known_filters( (string) ( $args['cp_gc_status'] ?? '' ), (string) ( $args['cp_gc_bound'] ?? '' ) );
	return array(
		'search_action'         => $base,
		'search_use_admin_page' => false,
		'search'                => $search,
		'status'                => $status,
		'bound'                 => $bound,
		'clear_list_url'        => $base,
		'base_url'              => $base,
		'filters_active'        => '' !== $status || '' !== $search || '' !== $bound,
		'rows'                  => mankai_gc_get_all(),
	);
}

/**
 * A card's version: changes whenever anything stored on it does (its balance and history too).
 *
 * @param array<string,mixed> $card Gift card row.
 * @return string
 */
function mankai_app_gift_cards_row_version( array $card ) {
	return mankai_app_version_of( $card );
}

/**
 * A card's usage, newest first, as its History dialog shows it: the date as stored, the amount (a minus for what was
 * spent, a plus for what came back), the balance after it, and the note.
 *
 * @param array<int,array<string,mixed>> $history  The card's history entries.
 * @param string                         $currency The card's currency.
 * @return array<int,array<string,mixed>>
 */
function mankai_app_shape_gift_cards_history( array $history, $currency ) {
	$out = array();
	foreach ( array_reverse( $history ) as $h ) {
		$amount = (float) ( $h['amount'] ?? 0 );
		$money  = mankai_app_money( abs( $amount ), $currency );
		$out[]  = array(
			'date'    => '' !== (string) ( $h['date'] ?? '' ) ? (string) $h['date'] : '-',
			'credit'  => $amount < 0,
			'amount'  => array_merge( $money, array( 'text' => ( $amount < 0 ? '+' : '-' ) . $money['text'] ) ),
			'balance' => mankai_app_money( abs( (float) ( $h['balance'] ?? 0 ) ), $currency ),
			'note'    => function_exists( 'mankai_gc_history_text' ) ? mankai_gc_history_text( (string) ( $h['description'] ?? '' ) ) : (string) ( $h['description'] ?? '' ), // Stored in English: shown in the reader's language.
		);
	}
	return $out;
}

/**
 * One card, as its row prints it, with its History.
 *
 * @param array<string,mixed> $c Gift card row.
 * @return array<string,mixed>
 */
function mankai_app_shape_gift_cards_row( array $c ) {
	$p = mankai_portal_admin_gift_cards_row_parts( $c );
	return array(
		'id'      => (string) $c['id'],
		'version' => mankai_app_gift_cards_row_version( $c ),
		'code'    => mankai_app_shown_text( $c['code'] ),
		'value'   => mankai_app_money( $p['value'], $p['currency'] ),
		'balance' => mankai_app_money( $p['balance'], $p['currency'] ),
		'cells'   => array(
			'recipient' => mankai_app_shown_text( $p['recipient'] ),
			'bound'     => mankai_app_shown_text( $p['bound'] ),
			'created'   => mankai_app_shown_text( $p['created'] ),
		),
		'status'  => array(
			'key'     => $p['state'],
			'text'    => $p['status'],
			'classes' => $p['status_class'],
		),
		'history' => mankai_app_shape_gift_cards_history( is_array( $c['history'] ?? null ) ? $c['history'] : array(), $p['currency'] ),
		'may'     => array( 'deactivate' => $p['active'] ),
	);
}

/**
 * The picture over the empty list (mankai_illust_empty_markup()), or null where there is none: the search-miss
 * drawing when a filter is on, the gift card drawing otherwise.
 *
 * @param bool $filtered Whether the search or a filter is on.
 * @return array{src:string,placement:string,size:int}|null
 */
function mankai_app_gift_cards_art( $filtered ) {
	if ( ! function_exists( 'mankai_illust_url' ) ) {
		return null;
	}
	$placement = $filtered ? 'search' : 'empty';
	$src       = mankai_app_url( mankai_illust_url( $filtered ? 'no-search-results' : 'gift-card' ) );
	return '' === $src ? null : array(
		'src'       => $src,
		'placement' => $placement,
		'size'      => mankai_illust_placement_size( $placement ),
	);
}

/**
 * The list for a view, newest first, with what the page draws around it.
 *
 * @param array<string,mixed> $args The view's address arguments.
 * @return array<string,mixed>
 */
function mankai_app_gift_cards_answer( array $args ) {
	$fa   = mankai_app_gift_cards_view( $args );
	$view = mankai_portal_admin_gift_cards_filter_rows( $fa['rows'], $fa );
	$page = mankai_ap_paginate_items( array_reverse( $view ), 'cp_gc_page', 20, (int) ( $args['cp_gc_page'] ?? 0 ) );
	$rows = array_map( 'mankai_app_shape_gift_cards_row', $page['items'] );
	$meta = array(
		'may'      => array( 'add' => mankai_portal_user_can_manage_finance() ),
		'filtered' => (bool) $fa['filters_active'],
		'filters'  => array(
			'search' => $fa['search'],
			'status' => $fa['status'],
			'bound'  => $fa['bound'],
		),
		'base'     => mankai_app_url( $fa['base_url'] ),
		'columns'  => mankai_app_gift_cards_columns( $fa ),
		'pager'    => mankai_app_shape_list_pager( $page, mankai_portal_admin_gift_cards_list_url( $fa ), __( 'Gift card list pagination', 'mankai-crm' ), __( 'gift cards', 'mankai-crm' ) ),
		'art'      => $view ? null : mankai_app_gift_cards_art( (bool) $fa['filters_active'] ),
	);
	// The view this list is, as address arguments: the router writes them into the address (a remembered view too).
	$meta['params']  = (object) array_filter(
		array(
			'cp_gc_search' => $fa['search'],
			'cp_gc_status' => $fa['status'],
			'cp_gc_bound'  => $fa['bound'],
		),
		'strlen'
	);
	$meta['version'] = mankai_app_version_of( array( $rows, $meta['filters'], $page['paged'], count( $view ) ) );
	return mankai_app_ok( $rows, $meta );
}

/**
 * The two column filters: Bound User (Unbound, and a search over the users cards are bound to) and Status.
 *
 * @param array<string,mixed> $fa The view's filter args.
 * @return array{bound:array<string,mixed>,status:array<string,mixed>}
 */
function mankai_app_gift_cards_columns( array $fa ) {
	$args   = mankai_portal_admin_gift_cards_bound_filter_args( $fa );
	$bound  = mankai_app_shape_column_filter_args( $args );
	$search = (array) $args['search'];
	$chosen = (array) ( $search['chosen'] ?? array() );
	// The person in force, as the panel's chosen row draws them (mankai_admin_portal_column_filter_chosen_html()).
	$bound['search'] = array(
		'source'      => (string) $search['source'],
		'url'         => mankai_app_url( (string) $search['url'] ),
		'label'       => (string) $search['label'],
		'placeholder' => (string) $search['placeholder'],
		'list_label'  => (string) $search['list_label'],
		'chosen'      => empty( $chosen['name'] ) ? null : array(
			'name'   => mankai_app_shown_text( $chosen['name'] ),
			'sub'    => mankai_app_shown_text( $chosen['sub'] ?? '' ),
			'url'    => mankai_app_url( (string) ( $chosen['url'] ?? '' ) ),
			'avatar' => mankai_app_shape_person_avatar( mankai_ui_person_avatar_parts( (string) $chosen['name'], $chosen['name'] . '#' . (int) $chosen['id'], 'sm', (string) ( $chosen['avatar_url'] ?? '' ) ) ),
		),
	);
	return array(
		'bound'  => $bound,
		'status' => mankai_app_shape_column_filter_args( mankai_portal_admin_gift_cards_column_filter_args( $fa, 'status', __( 'Status', 'mankai-crm' ), mankai_portal_admin_gift_cards_status_choices() ) ),
	);
}

/**
 * `list`: one page of the cards the view leaves, newest first.
 *
 * @param array<string,mixed> $args Address arguments (declared in ../screens/gift-cards.php).
 * @return array<string,mixed>
 */
function mankai_app_gift_cards_op_list( array $args ) {
	$spec = (array) ( mankai_app_resources()['gift-cards']['ops']['list']['args'] ?? array() );
	return mankai_app_gift_cards_answer( mankai_app_list_memory_args( 'gift-cards', $args, $spec ) );
}

/**
 * `create`: issue a card for an amount in the studio's currency (emailed when a recipient is given), through the page's
 * create.
 *
 * @param array<string,mixed> $args amount (text, read as the handler reads it), recipient_email.
 * @return array<string,mixed>
 */
function mankai_app_gift_cards_op_create( array $args ) {
	$res = mankai_gc_staff_create( floatval( (string) ( $args['amount'] ?? '0' ) ), (string) ( $args['recipient_email'] ?? '' ) );
	if ( ! $res['ok'] ) {
		return mankai_app_fail( 'invalid', $res['message'], array( 'amount' => $res['message'] ) );
	}
	return mankai_app_ok( array( 'id' => $res['id'] ), array( 'message' => $res['message'] ) );
}

/**
 * `deactivate`: one card (its id and `version`), through the page's deactivate.
 *
 * @param array<string,mixed> $args id, version.
 * @return array<string,mixed>
 */
function mankai_app_gift_cards_op_deactivate( array $args ) {
	$card = mankai_gc_get( (string) ( $args['id'] ?? '' ) );
	if ( null === $card ) {
		return mankai_app_fail( 'not_found' );
	}
	$version = (string) ( $args['version'] ?? '' );
	if ( '' === $version ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	if ( mankai_app_gift_cards_row_version( $card ) !== $version ) {
		return mankai_app_fail( 'conflict', '', array(), array( 'current' => mankai_app_shape_gift_cards_row( $card ) ) );
	}
	$res = mankai_gc_staff_deactivate( (string) $card['id'] );
	if ( ! $res['ok'] ) {
		return mankai_app_fail( 'invalid', $res['message'] );
	}
	return mankai_app_ok( array( 'id' => (string) $card['id'] ), array( 'message' => $res['message'] ) );
}
