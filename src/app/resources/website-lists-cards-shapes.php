<?php
/**
 * The card lists' shapes (website-lists-cards.php): one card, and what the page draws around the cards (the bar's
 * search, filters, More and + New, the status tabs, the select bar's words, the empty states, the builder banner).
 * Every value comes from the function the PHP page prints it from.
 *
 * Read from website-lists-cards.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The text a page shows for a value it prints through esc_html().
 *
 * @param string $value The value.
 * @return string
 */
function mankai_app_website_shown( $value ) {
	return mankai_app_html_text( esc_html( (string) $value ) );
}

/**
 * One card.
 *
 * @param WP_Post             $post  The post.
 * @param string              $route The list's route.
 * @param array<string,mixed> $query The active filters (kept on the editor's address).
 * @param string              $hub   blog, portfolio or session-offerings.
 * @return array{id:int,version:string,title:string,status:array,urls:array{edit:string,view:string},thumb:string,excerpt:string,meta:string,select_label:string,actions?:array}
 */
function mankai_app_shape_website_card( WP_Post $post, $route, array $query, $hub ) {
	$c     = mankai_website_cpt_list_card_view( $post, $route, $query );
	$words = mankai_website_cpt_list_card_words( $post, $c + array( 'hub' => $hub ) );
	$title = (string) get_the_title( $post );
	$row   = array(
		'id'           => (int) $post->ID,
		'version'      => mankai_app_version_of( array( (int) $post->ID, (string) $post->post_status, (string) $post->post_modified_gmt ) ),
		'title'        => mankai_app_website_shown( $title ),
		'status'       => mankai_website_post_status_pill_parts( $c['status'] ),
		'urls'         => array(
			'edit' => mankai_app_url( $c['edit'] ),
			'view' => ( 'publish' === $c['status'] && '' !== $c['view'] ) ? mankai_app_url( $c['view'] ) : '',
		),
		'thumb'        => mankai_app_url( $c['thumb'] ),
		'excerpt'      => mankai_app_website_shown( $words['excerpt'] ),
		'meta'         => mankai_app_website_shown( $words['meta'] ),
		'select_label' => mankai_admin_portal_list_select_check_label( $title ),
	);
	$extra = mankai_app_website_card_actions( (int) $post->ID, (string) $hub );
	if ( $extra ) {
		$row['actions'] = $extra;
	}
	return $row;
}

/**
 * What a paid module adds to a card's buttons, as data: the filter's answers, each { label, href } with the address
 * made absolute. Free code names no module; a module answers `mankai_app_website_card_actions` with the same buttons
 * its `mankai_website_cpt_list_card_actions` action prints on the PHP card. Nothing answering leaves the card as it is.
 *
 * @param int    $post_id The post.
 * @param string $hub     blog, portfolio or session-offerings.
 * @return array<int,array{label:string,href:string}>
 */
function mankai_app_website_card_actions( $post_id, $hub ) {
	$given = apply_filters( 'mankai_app_website_card_actions', array(), (int) $post_id, (string) $hub );
	$out   = array();
	foreach ( is_array( $given ) ? $given : array() as $one ) {
		if ( is_array( $one ) && ! empty( $one['href'] ) && ! empty( $one['label'] ) ) {
			$out[] = array(
				'label' => (string) $one['label'],
				'href'  => mankai_app_url( (string) $one['href'] ),
			);
		}
	}
	return $out;
}

/**
 * The status tabs as data: each tab, its count as PHP formats it, and its address.
 *
 * @param array<int,WP_Post>  $posts    The listed posts.
 * @param array<string,mixed> $list_ctx The list's context.
 * @return array<string,mixed>|null
 */
function mankai_app_website_cards_tabs( array $posts, array $list_ctx ) {
	$spec = mankai_website_cpt_list_tabs_spec( $posts, $list_ctx );
	if ( null === $spec ) {
		return null;
	}
	$param  = $spec['args']['param'];
	$base   = $spec['args']['base_url'];
	$counts = array( '' => array_sum( array_map( 'intval', $spec['counts'] ) ) ) + $spec['counts'];
	$out    = array();
	$urls   = array();
	foreach ( $counts as $key => $n ) {
		$out[ $key ] = array(
			'raw'  => (int) $n,
			'text' => number_format_i18n( (int) $n ),
		);
	}
	foreach ( array_merge( array( '' ), array_keys( $spec['tabs'] ) ) as $key ) {
		$urls[ $key ] = mankai_app_url( '' === $key ? remove_query_arg( $param, $base ) : add_query_arg( $param, $key, $base ) );
	}
	return array(
		'tabs'   => $spec['tabs'],
		'counts' => $out,
		'args'   => array_merge(
			$spec['args'],
			array(
				'urls'      => $urls,
				'all_label' => __( 'All', 'mankai-crm' ),
			)
		),
		'shown'  => $spec['shown'],
		'empty'  => $spec['empty'],
	);
}

/**
 * What the page draws around the cards.
 *
 * @param array<string,string> $route    The route.
 * @param array<string,mixed>  $a        The list's settings (mankai_website_card_list_route_args()).
 * @param array<string,mixed>  $list_ctx The list's context.
 * @param array<int,WP_Post>   $posts    The listed posts.
 * @return array<string,mixed>
 */
function mankai_app_website_cards_meta( array $route, array $a, array $list_ctx, array $posts ) {
	$state = $list_ctx['state'];
	$menu  = mankai_website_cpt_list_filter_menu_spec( $list_ctx );
	$carry = array_diff_key( mankai_website_cpt_list_context_query( $state ), array( 'cp_search' => 1 ) );
	return array(
		'kind'         => 'cards',
		'hub'          => $a['hub'],
		'id_base'      => $list_ctx['id_base'],
		'wrap_classes' => (string) preg_replace( '/^wrap /', '', mankai_website_card_grid_wrap_classes( $a['hub'], true, true, false ) ),
		'banner'       => mankai_app_website_cards_banner( $a['post_type'] ),
		'search'       => array(
			'action'      => mankai_app_url( $list_ctx['base_url'] ),
			'carry'       => array_map( 'strval', $carry ),
			'value'       => (string) $state['search'],
			'placeholder' => $list_ctx['search_placeholder'],
			'aria'        => $list_ctx['search_aria'],
		),
		'filters'      => array(
			'active'     => ! empty( $state['filters_active'] ),
			'active_any' => ! empty( $state['filters_active'] ),
			'title'      => $list_ctx['filter_title'],
			'aria'       => $list_ctx['filter_aria'],
			'menu'       => array(
				'sections'  => $menu['sections'],
				'clear_url' => mankai_app_url( $menu['args']['clear_url'] ),
				'active'    => (bool) $menu['args']['active'],
			),
		),
		'more'         => array_map( static fn( $l ) => array_merge( $l, array( 'url' => mankai_app_url( $l['url'] ) ) ), mankai_website_cpt_list_shell_sub_links( $a['archives'], $a['categories'] ) ),
		'add'          => array(
			'url'   => mankai_app_url( call_user_func( $a['ctx']['url_fn'], array( 'mk_new' => '1' ) ) ),
			'label' => $a['add_label'],
		),
		'has_items'    => (bool) $posts,
		'tabs'         => mankai_app_website_cards_tabs( $posts, $list_ctx ),
		'select'       => array( 'data' => mankai_admin_portal_list_select_bar_data( mankai_website_list_select_bar_args( $a['post_type'], $list_ctx['id_base'] ) ) ),
		'flag'         => '',
		'flags'        => array(),
	);
}

/**
 * The builder banner the shell shows above a portfolio or session group list, or null (blog posts, or legacy
 * theme mode, where the page shows none).
 *
 * @param string $post_type The list's post type.
 * @return array<string,mixed>|null
 */
function mankai_app_website_cards_banner( $post_type ) {
	$legacy = function_exists( 'mankai_website_legacy_theme_mode' ) && mankai_website_legacy_theme_mode();
	if ( 'post' === $post_type || $legacy || ! function_exists( 'mankai_website_builder_banner_content' ) ) {
		return null;
	}
	$c = mankai_website_builder_banner_content( $post_type );
	return array(
		'state'           => (string) $c['state'],
		'lead'            => (string) $c['lead'],
		'body'            => (string) $c['body'],
		'action_label'    => (string) $c['action_label'],
		'action_url'      => mankai_app_url( (string) $c['action_url'] ),
		'action_external' => ! empty( $c['action_external'] ),
	);
}
