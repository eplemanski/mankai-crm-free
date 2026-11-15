<?php
/**
 * The category screens' data (the blog, portfolio and session group categories, drawn by the browser:
 * src/app/resources/website-lists-terms.php): the settings read from a route's arguments, who may manage the
 * terms, the terms themselves, and one row's parts and payload.
 *
 * Loaded from blog.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The screen's settings from its arguments, with the defaults for any left out. The hero picker needs a taxonomy with a hero meta key.
 *
 * @param array<string,mixed> $args The screen arguments.
 * @return array<string,mixed> Keyed by the screen's variable names: route, taxonomy, list_route, list_label,
 *                             page_title, page_description, count_mode, count_post_type, new_button_label,
 *                             modal_add_title, modal_edit_title, shell_hub, hero_meta_key, and has_hero.
 */
function mankai_website_taxonomy_manage_args( $args ) {
	$route            = isset( $args['route'] ) ? sanitize_key( (string) $args['route'] ) : '';
	$taxonomy         = isset( $args['taxonomy'] ) ? sanitize_key( (string) $args['taxonomy'] ) : '';
	$list_route       = isset( $args['list_route'] ) ? sanitize_key( (string) $args['list_route'] ) : '';
	$list_label       = isset( $args['list_label'] ) ? (string) $args['list_label'] : __( 'Back to list', 'mankai-crm' );
	$page_title       = isset( $args['page_title'] ) ? (string) $args['page_title'] : '';
	$page_description = isset( $args['page_description'] ) ? (string) $args['page_description'] : '';
	$count_mode       = isset( $args['count_mode'] ) && 'session_split' === $args['count_mode'] ? 'session_split' : 'single';
	$count_post_type  = isset( $args['count_post_type'] ) ? sanitize_key( (string) $args['count_post_type'] ) : '';
	$new_button_label = isset( $args['new_button_label'] ) ? (string) $args['new_button_label'] : __( '+ New category', 'mankai-crm' );
	$modal_add_title  = isset( $args['modal_add_title'] ) ? (string) $args['modal_add_title'] : __( 'Add category', 'mankai-crm' );
	$modal_edit_title = isset( $args['modal_edit_title'] ) ? (string) $args['modal_edit_title'] : __( 'Edit category', 'mankai-crm' );
	$shell_hub        = isset( $args['shell_hub'] ) ? sanitize_key( (string) $args['shell_hub'] ) : '';
	$hero_meta_key    = mankai_website_term_hero_meta_key( $taxonomy );
	$has_hero         = ! empty( $args['has_hero'] ) || ( 'category' === $taxonomy && '' !== $hero_meta_key );
	$has_hero         = $has_hero && '' !== $hero_meta_key;

	return array(
		'route'            => $route,
		'taxonomy'         => $taxonomy,
		'list_route'       => $list_route,
		'list_label'       => $list_label,
		'page_title'       => $page_title,
		'page_description' => $page_description,
		'count_mode'       => $count_mode,
		'count_post_type'  => $count_post_type,
		'new_button_label' => $new_button_label,
		'modal_add_title'  => $modal_add_title,
		'modal_edit_title' => $modal_edit_title,
		'shell_hub'        => $shell_hub,
		'hero_meta_key'    => $hero_meta_key,
		'has_hero'         => $has_hero,
	);
}

/**
 * A category screen's settings (what mankai_website_render_taxonomy_manage_page() takes) by its route: the blog's,
 * the session groups' and the portfolio's category screens, which their route callbacks draw and the
 * browser-drawn category screens read (src/app/resources/website-lists-terms.php).
 *
 * @param string $route The category screen's route.
 * @return array<string,mixed> The screen arguments; empty for another route.
 */
function mankai_website_taxonomy_manage_route_args( $route ) {
	switch ( (string) $route ) {
		case 'website-blog-categories':
			return array(
				'route'            => 'website-blog-categories',
				'taxonomy'         => 'category',
				'list_route'       => 'website-blog',
				'list_label'       => __( 'Back to blog posts', 'mankai-crm' ),
				'page_title'       => __( 'Blog categories', 'mankai-crm' ),
				'page_description' => __( 'Add, edit, or remove categories used by your blog posts.', 'mankai-crm' ),
				'count_mode'       => 'single',
				'new_button_label' => __( '+ New blog category', 'mankai-crm' ),
				'modal_add_title'  => __( 'Add blog category', 'mankai-crm' ),
				'modal_edit_title' => __( 'Edit blog category', 'mankai-crm' ),
				'shell_hub'        => 'website-blog-categories',
			);
		case 'website-session-offerings-categories':
			return array(
				'route'            => 'website-session-offerings-categories',
				'taxonomy'         => 'mankai_session_type',
				'list_route'       => 'website-session-offerings',
				'list_label'       => __( 'Back to Session groups', 'mankai-crm' ),
				'page_title'       => __( 'Session group categories', 'mankai-crm' ),
				'page_description' => __( 'These categories apply to Session groups and portfolio items. Counts show usage per content type.', 'mankai-crm' ),
				'count_mode'       => 'session_split',
				'new_button_label' => __( '+ New session category', 'mankai-crm' ),
				'modal_add_title'  => __( 'Add session category', 'mankai-crm' ),
				'modal_edit_title' => __( 'Edit session category', 'mankai-crm' ),
				'shell_hub'        => 'website-session-offerings-categories',
			);
		case 'website-public-galleries-categories':
			return array(
				'route'            => 'website-public-galleries-categories',
				'taxonomy'         => 'mankai_session_type',
				'list_route'       => 'website-public-galleries',
				'list_label'       => __( 'Back to portfolio', 'mankai-crm' ),
				'page_title'       => __( 'Portfolio categories', 'mankai-crm' ),
				'page_description' => __( 'Add, edit, or remove categories used by your portfolio items.', 'mankai-crm' ),
				'count_mode'       => 'single',
				'count_post_type'  => 'mankai_portfolio',
				'has_hero'         => true,
				'new_button_label' => __( '+ New portfolio category', 'mankai-crm' ),
				'modal_add_title'  => __( 'Add portfolio category', 'mankai-crm' ),
				'modal_edit_title' => __( 'Edit portfolio category', 'mankai-crm' ),
				'shell_hub'        => 'website-public-galleries-categories',
			);
	}
	return array();
}

/**
 * Whether the current user may manage terms on a category MkPortal screen.
 *
 * @param string $route MkPortal categories route.
 * @param string $taxonomy Taxonomy slug.
 */
function mankai_website_user_can_manage_terms_for_category_route( $route, $taxonomy ) {
	$tax = get_taxonomy( $taxonomy );
	if ( ! $tax || ! current_user_can( $tax->cap->manage_terms ) ) {
		return false;
	}
	// A category screen manages its own taxonomy only: a request naming another screen's route cannot reach a
	// taxonomy through a screen with a lighter gate.
	if ( function_exists( 'mankai_website_taxonomy_manage_route_args' ) && ( mankai_website_taxonomy_manage_route_args( $route )['taxonomy'] ?? '' ) !== $taxonomy ) {
		return false;
	}
	switch ( $route ) {
		case 'website-public-galleries-categories':
			return current_user_can( 'manage_options' );
		case 'website-session-offerings-categories':
			return current_user_can( 'edit_posts' );
		case 'website-blog-categories':
		default:
			return true;
	}
}

/**
 * Every term of the taxonomy, empty ones included, by name (none when the query fails).
 *
 * @param string $taxonomy The taxonomy slug.
 * @return mixed The get_terms() result, or an empty array for a WP_Error.
 */
function mankai_website_taxonomy_manage_terms( $taxonomy ) {
	$terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'orderby'    => 'name',
			'order'      => 'ASC',
		)
	);
	if ( is_wp_error( $terms ) ) {
		$terms = array();
	}
	return $terms;
}

/**
 * What one term's row shows, worked out once for the PHP row and the browser-drawn one
 * (src/app/resources/website-lists-terms.php): its name indented by depth, its description cut to 18 words, its
 * counts (sessions and portfolio, or one count), what Edit hands the modal, and the nonced Delete address.
 *
 * @param WP_Term             $term The term.
 * @param array<string,mixed> $view The screen's settings (mankai_website_taxonomy_manage_args()).
 * @return array{name:string,description:string,counts:int[],payload:array<string,mixed>,delete_url:string}
 */
function mankai_website_taxonomy_manage_row_parts( $term, array $view ) {
	$taxonomy = $view['taxonomy'];
	$depth    = count( get_ancestors( $term->term_id, $taxonomy ) );
	$pad      = $depth ? str_repeat( '— ', $depth ) : '';
	$desc     = term_description( $term );
	if ( 'session_split' === $view['count_mode'] ) {
		$counts = array(
			(int) mankai_website_count_posts_in_term( $term->term_id, 'mankai_session' ),
			(int) mankai_website_count_posts_in_term( $term->term_id, 'mankai_portfolio' ),
		);
	} else {
		$counts = array(
			( '' !== $view['count_post_type'] )
				? (int) mankai_website_count_posts_in_term( $term->term_id, $view['count_post_type'] )
				: (int) $term->count,
		);
	}
	return array(
		'name'        => $pad . $term->name,
		'description' => $desc ? wp_trim_words( wp_strip_all_tags( (string) $desc ), 18 ) : '',
		'counts'      => $counts,
		'payload'     => mankai_website_taxonomy_manage_term_payload( $term, $taxonomy, $view['has_hero'], $view['hero_meta_key'] ),
		'delete_url'  => wp_nonce_url(
			add_query_arg(
				array(
					'action'         => 'mankai_website_delete_term',
					'taxonomy'       => $taxonomy,
					'term_id'        => $term->term_id,
					'redirect_route' => $view['route'],
				),
				admin_url( 'admin-post.php' )
			),
			'mankai_website_delete_term_' . $term->term_id
		),
	);
}

/**
 * What the Edit button hands the modal: the term's id, name, slug, raw description and parent, the terms
 * it may not take as parent (itself and its descendants), and with a hero picker its hero image.
 *
 * @param WP_Term $term          The term.
 * @param string  $taxonomy      The taxonomy slug.
 * @param bool    $has_hero      Whether the screen has a hero picker.
 * @param string  $hero_meta_key The hero image term meta key.
 * @return array<string,mixed>
 */
function mankai_website_taxonomy_manage_term_payload( $term, $taxonomy, $has_hero, $hero_meta_key ) {
	$raw_desc        = isset( $term->description ) ? (string) $term->description : '';
	$exclude_parents = array( (int) $term->term_id );
	$child_ids       = get_term_children( $term->term_id, $taxonomy );
	if ( ! is_wp_error( $child_ids ) && ! empty( $child_ids ) ) {
		foreach ( $child_ids as $cid ) {
			$exclude_parents[] = (int) $cid;
		}
	}
	$payload = array(
		'id'             => (int) $term->term_id,
		'name'           => $term->name,
		'slug'           => $term->slug,
		'description'    => $raw_desc,
		'parent'         => (int) $term->parent,
		'excludeParents' => array_values( array_unique( $exclude_parents ) ),
	);
	if ( $has_hero ) {
		$hero_id                 = absint( get_term_meta( $term->term_id, $hero_meta_key, true ) );
		$payload['heroImageId']  = $hero_id;
		$payload['heroImageUrl'] = $hero_id ? wp_get_attachment_image_url( $hero_id, 'medium' ) : '';
	}
	return $payload;
}
