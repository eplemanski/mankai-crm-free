<?php
/**
 * The website content lists: one family of screens (docs/implementation/browser-app/screens/website-lists.md) drawn
 * by one browser module (`assets/js/src/app/screens/website-lists/`) from one resource, `website-lists`, that every
 * route of the family parameterizes with its own name. The routes it draws so far are the ones in
 * mankai_app_website_lists_routes(); each is registered here the same way.
 *
 * The cards routes share their address with their editors (`mk_post`, `mk_new`, `cp_view`), and every one of them is the
 * browser's too: `mk_post` is the page key of the editor screens (../resources/website-editors-registry.php), `mk_new`
 * makes its one draft in mankai_website_handle_website_hub_early_redirects() before any screen and sends the person to
 * the editor, and the Blog's `cp_view=trash` goes to its Archives screen (../old-links/website-lists.php). The testimonials
 * have no editor page: their `mk_post` and `mk_new` open the side panel through the same early action.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The request readers (unslashed and cleaned where they are read).
require_once dirname( __DIR__, 2 ) . '/core/request-input.php';

// The editors the lists open (mk_post) are read and saved through their own resource; its registration is read with the lists'.
require_once __DIR__ . '/../resources/website-editors-registry.php';

add_filter( 'mankai_app_screens', 'mankai_app_screen_website_lists' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_website_lists' );

/**
 * The routes of the family the browser draws, each with what makes it itself: its kind (which part of the family
 * draws it), the post type or taxonomy it lists, the list it closes to, and the capability its PHP page checks.
 *
 * @return array<string,array<string,mixed>> kind, post_type, list, gate (`gate` is '' for a category manager,
 *         whose permission is the page's own: mankai_website_user_can_manage_terms_for_category_route()), and
 *         scripts, the reused scripts its screen names (mankai_app_reused_scripts()).
 */
function mankai_app_website_lists_routes() {
	return array(
		'website-blog-archives'                => array(
			'kind'      => 'archives',
			'post_type' => 'post',
			'list'      => 'website-blog',
			'gate'      => 'edit_posts',
		),
		'website-session-offerings-archives'   => array(
			'kind'      => 'archives',
			'post_type' => 'mankai_session',
			'list'      => 'website-session-offerings',
			'gate'      => 'edit_posts',
		),
		'website-public-galleries-archives'    => array(
			'kind'      => 'archives',
			'post_type' => 'mankai_portfolio',
			'list'      => 'website-public-galleries',
			'gate'      => 'manage_options',
		),
		// Category managers: what they list and who may use them come from the page's own settings
		// (mankai_website_taxonomy_manage_route_args()) and permission check.
		'website-session-offerings-categories' => array(
			'kind'      => 'terms',
			'post_type' => '',
			'list'      => 'website-session-offerings',
			'gate'      => '',
		),
		// These two have a hero image field: WordPress's media library chooser loads with the page.
		'website-blog-categories'              => array(
			'kind'      => 'terms',
			'post_type' => '',
			'list'      => 'website-blog',
			'gate'      => '',
			'scripts'   => array( 'media' ),
		),
		'website-public-galleries-categories'  => array(
			'kind'      => 'terms',
			'post_type' => '',
			'list'      => 'website-public-galleries',
			'gate'      => '',
			'scripts'   => array( 'media' ),
		),
		// The Testimonials table and its side panel: the panel's photo field opens WordPress's media library chooser, and
		// the Status and Rating columns are the shared column filter with its option menu.
		'website-testimonials'                 => array(
			'kind'      => 'testimonials',
			'post_type' => 'mankai_testimonial',
			'list'      => '',
			'gate'      => 'edit_posts',
			'scripts'   => array( 'media', 'column-filter', 'filter-menu', 'more-menu' ),
		),
		// The card lists: their settings are mankai_website_card_list_route_args(); the gate is their page's.
		'website-blog'                         => array(
			'kind'      => 'cards',
			'post_type' => 'post',
			'list'      => '',
			'gate'      => 'edit_posts',
			'scripts'   => array( 'more-menu', 'filter-menu', 'website-card-media' ),
		),
		'website-public-galleries'             => array(
			'kind'      => 'cards',
			'post_type' => 'mankai_portfolio',
			'list'      => '',
			'gate'      => 'manage_options',
			'scripts'   => array( 'more-menu', 'filter-menu', 'website-card-media' ),
		),
		'website-session-offerings'            => array(
			'kind'      => 'cards',
			'post_type' => 'mankai_session',
			'list'      => '',
			'gate'      => 'edit_posts',
			'scripts'   => array( 'more-menu', 'filter-menu', 'website-card-media' ),
		),
	);
}

/**
 * The family's screens: one per route, all drawn by the same chunk.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_website_lists( $screens ) {
	$screens = is_array( $screens ) ? $screens : array();
	foreach ( mankai_app_website_lists_routes() as $route => $cfg ) {
		$screens[ $route ] = array(
			'chunk'   => 'website-lists',
			'scripts' => $cfg['scripts'] ?? array(),
			'first'   => array(
				array(
					'id'       => 'list',
					'resource' => 'website-lists',
					'op'       => 'list',
				),
				array(
					'id'       => 'strings',
					'resource' => 'website-lists',
					'op'       => 'strings',
				),
			),
		);
	}
	return $screens;
}

/**
 * The `website-lists` resource: every operation takes the route it serves (`route`, read from the address on a page
 * load); the callbacks are in ../resources/website-lists.php.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_website_lists( $resources ) {
	$resources                  = is_array( $resources ) ? $resources : array();
	$may                        = 'mankai_app_website_lists_may';
	$resources['website-lists'] = array(
		'file' => dirname( __DIR__ ) . '/resources/website-lists.php',
		'ops'  => array(
			'list'    => array(
				'callback'   => 'mankai_app_website_lists_op_list',
				'permission' => $may,
				'args'       => array(
					'route'              => 'key',
					'mk_restored'        => 'key',
					'mk_error'           => 'key',
					'mk_saved'           => 'key',
					'mk_deleted'         => 'key',
					'cp_search'          => 'text',
					'cp_filter_status'   => 'key',
					'cp_filter_category' => 'int',
					'cp_filter_rating'   => 'int',
					'cp_sort'            => 'key',
				),
			),
			'strings' => array(
				'callback'   => 'mankai_app_website_lists_op_strings',
				'permission' => $may,
				'args'       => array( 'route' => 'key' ),
			),
			'restore' => array(
				'callback'   => 'mankai_app_website_lists_op_restore',
				'permission' => $may,
				'write'      => true,
				'args'       => array(
					'route'   => 'key',
					'id'      => 'int',
					'version' => 'key',
				),
			),
			'pane'    => array(
				'callback'   => 'mankai_app_website_lists_op_pane',
				'permission' => $may,
				'args'       => array(
					'route' => 'key',
					'id'    => 'int',
				),
			),
			'save'    => array(
				'callback'   => 'mankai_app_website_lists_op_save',
				'permission' => $may,
				'write'      => true,
				'args'       => mankai_app_website_lists_save_args(),
			),
			'trash'   => array(
				'callback'   => 'mankai_app_website_lists_op_trash',
				'permission' => $may,
				'write'      => true,
				'args'       => array(
					'route'              => 'key',
					'ids'                => 'ints',
					'cp_search'          => 'text',
					'cp_filter_status'   => 'key',
					'cp_filter_category' => 'int',
					'cp_filter_rating'   => 'int',
					'cp_sort'            => 'key',
				),
			),
			'delete'  => array(
				'callback'   => 'mankai_app_website_lists_op_delete',
				'permission' => $may,
				'write'      => true,
				'args'       => array(
					'route'   => 'key',
					'id'      => 'int',
					'version' => 'key',
				),
			),
		),
	);
	return $resources;
}

/**
 * The arguments of the `save` operation: a category's fields, or a testimonial's (the Testimonials side panel's
 * form), with the address's filters the Testimonials list answers with.
 *
 * @return array<string,string>
 */
function mankai_app_website_lists_save_args() {
	return array(
		'route'            => 'key',
		'id'               => 'int',
		'name'             => 'text',
		'slug'             => 'text',
		'description'      => 'textarea',
		'parent'           => 'int',
		'hero'             => 'int',
		'version'          => 'key',
		'title'            => 'text',
		'status'           => 'key',
		'client_name'      => 'text',
		'subtitle'         => 'text',
		'source'           => 'text',
		'rating'           => 'int',
		'featured'         => 'bool',
		'quote'            => 'html',
		'photo'            => 'int',
		'cp_search'        => 'text',
		'cp_filter_status' => 'key',
		'cp_filter_rating' => 'int',
	);
}
