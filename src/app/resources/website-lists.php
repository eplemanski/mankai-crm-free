<?php
/**
 * Resource `website-lists`: the website content lists (src/features/website/) as data, one resource for the whole
 * family. Every operation names the route it serves (`route`); the route table
 * (mankai_app_website_lists_routes(), in ../screens/website-lists.php) says which kind of list it is, what it lists
 * and which capability its PHP page checks. Each kind's reads and writes are in a file of its own beside this one.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/website-lists-archives.php';
require_once __DIR__ . '/website-lists-terms.php';
require_once __DIR__ . '/website-lists-cards.php';
require_once __DIR__ . '/website-lists-testimonials.php';

/**
 * The route an operation serves, from the family's table.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return array{route:string,kind:string,post_type:string,list:string,gate:string}|null Null for a route not in it.
 */
function mankai_app_website_lists_route( array $args ) {
	$route  = (string) ( $args['route'] ?? '' );
	$routes = mankai_app_website_lists_routes();
	return isset( $routes[ $route ] ) ? array_merge( array( 'route' => $route ), $routes[ $route ] ) : null;
}

/**
 * Permission for every operation: staff, and the check the route's PHP page makes before it prints anything (a
 * capability, or for a category manager the page's own permission function). Each write checks its record again
 * (the restore checks `delete_post` on the item).
 *
 * @param array<string,mixed> $args The operation's arguments (`route`).
 * @return bool
 */
function mankai_app_website_lists_may( array $args ) {
	$route = mankai_app_website_lists_route( $args );
	if ( null === $route || ! mankai_app_is_staff() ) {
		return false;
	}
	if ( 'terms' === $route['kind'] ) {
		$view = mankai_website_taxonomy_manage_route_args( $route['route'] );
		return isset( $view['taxonomy'] ) && taxonomy_exists( $view['taxonomy'] ) && mankai_website_user_can_manage_terms_for_category_route( $route['route'], $view['taxonomy'] );
	}
	return current_user_can( $route['gate'] );
}

/**
 * `list`: the route's list as its page prints it.
 *
 * @param array<string,mixed> $args `route`, and the route's own address arguments.
 * @return array<string,mixed>
 */
function mankai_app_website_lists_op_list( array $args ) {
	$route = mankai_app_website_lists_route( $args );
	if ( null === $route ) {
		return mankai_app_fail( 'not_found' );
	}
	if ( 'terms' === $route['kind'] ) {
		return mankai_app_website_terms_answer( $route );
	}
	if ( 'cards' === $route['kind'] ) {
		return mankai_app_website_cards_answer( $route, $args );
	}
	if ( 'testimonials' === $route['kind'] ) {
		return mankai_app_website_testimonials_answer( $route, $args );
	}
	$notice = '';
	if ( array_key_exists( 'mk_restored', $args ) ) {
		$notice = 'restored';
	} elseif ( array_key_exists( 'mk_error', $args ) ) {
		$notice = 'error';
	}
	return mankai_app_website_archives_answer( $route, $notice );
}

/**
 * `restore` (archives): one deleted item back, through the function the Restore link's handler calls.
 *
 * @param array<string,mixed> $args `route`, `id`, `version`.
 * @return array<string,mixed>
 */
function mankai_app_website_lists_op_restore( array $args ) {
	$route = mankai_app_website_lists_route( $args );
	if ( null === $route || 'archives' !== $route['kind'] ) {
		return mankai_app_fail( 'not_found' );
	}
	return mankai_app_website_archives_restore( $route, (int) ( $args['id'] ?? 0 ), (string) ( $args['version'] ?? '' ) );
}

/**
 * `pane` (Testimonials): the side panel's form for a testimonial, server-made.
 *
 * @param array<string,mixed> $args `route`, `id` (0 for a new one).
 * @return array<string,mixed>
 */
function mankai_app_website_lists_op_pane( array $args ) {
	$route = mankai_app_website_lists_route( $args );
	if ( null === $route || 'testimonials' !== $route['kind'] ) {
		return mankai_app_fail( 'not_found' );
	}
	return mankai_app_website_testimonials_pane( $args );
}

/**
 * `save` (category managers, Testimonials): add a term or a testimonial (no id) or change one, through the
 * function the page's own save calls.
 *
 * @param array<string,mixed> $args `route`, `id`, `version`, the term's or the testimonial's fields.
 * @return array<string,mixed>
 */
function mankai_app_website_lists_op_save( array $args ) {
	$route = mankai_app_website_lists_route( $args );
	if ( null !== $route && 'testimonials' === $route['kind'] ) {
		return mankai_app_website_testimonials_save( $route, $args );
	}
	if ( null === $route || 'terms' !== $route['kind'] ) {
		return mankai_app_fail( 'not_found' );
	}
	return mankai_app_website_terms_save( $route, $args );
}

/**
 * `trash` (card lists): the picked posts to Archives, through the select bar handler's own function.
 *
 * @param array<string,mixed> $args `route`, `ids`, and the address's filters.
 * @return array<string,mixed>
 */
function mankai_app_website_lists_op_trash( array $args ) {
	$route = mankai_app_website_lists_route( $args );
	if ( null !== $route && 'testimonials' === $route['kind'] ) {
		return mankai_app_website_testimonials_trash( $route, $args );
	}
	if ( null === $route || 'cards' !== $route['kind'] ) {
		return mankai_app_fail( 'not_found' );
	}
	return mankai_app_website_cards_trash( $route, $args );
}

/**
 * `delete` (category managers): one term, through the function the page's Delete link handler calls.
 *
 * @param array<string,mixed> $args `route`, `id`, `version`.
 * @return array<string,mixed>
 */
function mankai_app_website_lists_op_delete( array $args ) {
	$route = mankai_app_website_lists_route( $args );
	if ( null === $route || 'terms' !== $route['kind'] ) {
		return mankai_app_fail( 'not_found' );
	}
	return mankai_app_website_terms_delete( $route, (int) ( $args['id'] ?? 0 ), (string) ( $args['version'] ?? '' ) );
}

/**
 * `strings`: the family's words, with the route's own title and description.
 *
 * @param array<string,mixed> $args `route`.
 * @return array<string,mixed>
 */
function mankai_app_website_lists_op_strings( array $args ) {
	$route = mankai_app_website_lists_route( $args );
	if ( null === $route ) {
		return mankai_app_fail( 'not_found' );
	}
	return mankai_app_ok(
		array_merge(
			array(
				'close'       => __( 'Close', 'mankai-crm' ),
				'col_title'   => __( 'Title', 'mankai-crm' ),
				'col_deleted' => __( 'Deleted', 'mankai-crm' ),
				'col_actions' => __( 'Actions', 'mankai-crm' ),
				'restore'     => __( 'Restore', 'mankai-crm' ),
				'empty'       => __( 'Nothing deleted yet. Items you delete are kept here so you can bring them back.', 'mankai-crm' ),
			),
			'terms' === $route['kind'] ? mankai_app_website_terms_words() : array(),
			'cards' === $route['kind'] || 'testimonials' === $route['kind'] ? mankai_app_website_cards_words() : array(),
			'testimonials' === $route['kind'] ? mankai_app_website_testimonials_words() : array(),
			mankai_app_website_lists_route_words( $route['route'] )
		),
		array( 'writes' => mankai_app_resource_writes( 'website-lists' ) )
	);
}

/**
 * A route's own title and description (and a category manager's button and popup titles), the words its PHP
 * page prints.
 *
 * @param string $route Route name.
 * @return array<string,string>
 */
function mankai_app_website_lists_route_words( $route ) {
	$kind = mankai_app_website_lists_routes()[ $route ]['kind'] ?? '';
	if ( 'cards' === $kind || 'testimonials' === $kind ) {
		$a = mankai_website_card_list_route_args( $route );
		return array(
			'title'       => $a['title'],
			'description' => $a['description'],
			'empty_title' => $a['empty_title'],
			'empty_text'  => $a['empty_desc'],
		);
	}
	if ( 'terms' === $kind ) {
		return mankai_app_website_terms_route_words( $route );
	}
	switch ( $route ) {
		case 'website-public-galleries-archives':
			return array(
				'title'       => __( 'Portfolio Archives', 'mankai-crm' ),
				'description' => __( 'Portfolio posts you deleted. They are kept here until you restore them.', 'mankai-crm' ),
			);
		case 'website-session-offerings-archives':
			return array(
				'title'       => __( 'Session Groups Archives', 'mankai-crm' ),
				'description' => __( 'Session groups you deleted. They are kept here until you restore them.', 'mankai-crm' ),
			);
		case 'website-blog-archives':
			return array(
				'title'       => __( 'Blog Archives', 'mankai-crm' ),
				'description' => __( 'Blog posts you deleted. They are kept here until you restore them.', 'mankai-crm' ),
			);
	}
	return array(
		'title'       => '',
		'description' => '',
	);
}
