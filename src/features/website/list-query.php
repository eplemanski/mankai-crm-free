<?php
/**
 * The website lists' filter state, address and query (Blog posts, Portfolio, Session groups and
 * the Testimonials table): search, status, category, rating and order (?cp_sort=), read from the
 * URL, kept in links, and turned into the posts a list shows.
 *
 * Loaded from editor-chrome.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The orders a list can take, by ?cp_sort= value ('' is the default: the most recently edited
 * first), with their label and WP_Query order.
 *
 * @return array<string,array{label:string,orderby:string,order:string}>
 */
function mankai_website_cpt_list_orders() {
	return array(
		''       => array(
			'label'   => __( 'Last edited', 'mankai-crm' ),
			'orderby' => 'modified',
			'order'   => 'DESC',
		),
		'newest' => array(
			'label'   => __( 'Newest', 'mankai-crm' ),
			'orderby' => 'date',
			'order'   => 'DESC',
		),
		'title'  => array(
			'label'   => __( 'Title A–Z', 'mankai-crm' ),
			'orderby' => 'title',
			'order'   => 'ASC',
		),
	);
}

/**
 * Read list search/filter GET state for theme CPT hub pages.
 *
 * @param array<string,mixed>|null $get_args Optional GET-like array.
 * @return array{search:string,filter_status:string,filter_category:int,filter_rating:int,filters_active:bool}
 */
function mankai_website_cpt_list_get_filter_state( $get_args = null ) {
	if ( null === $get_args ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$get_args = mankai_request_get_source();
	}

	$search          = isset( $get_args['cp_search'] ) ? sanitize_text_field( wp_unslash( (string) $get_args['cp_search'] ) ) : '';
	$filter_status   = isset( $get_args['cp_filter_status'] ) ? sanitize_key( wp_unslash( (string) $get_args['cp_filter_status'] ) ) : '';
	$filter_category = isset( $get_args['cp_filter_category'] ) ? absint( $get_args['cp_filter_category'] ) : 0;
	$filter_rating   = isset( $get_args['cp_filter_rating'] ) ? absint( $get_args['cp_filter_rating'] ) : 0;
	$sort            = isset( $get_args['cp_sort'] ) ? sanitize_key( wp_unslash( (string) $get_args['cp_sort'] ) ) : '';

	$valid_statuses = array( 'publish', 'draft', 'pending', 'private', 'future' );
	if ( $filter_status && ! in_array( $filter_status, $valid_statuses, true ) ) {
		$filter_status = '';
	}
	if ( $filter_rating < 1 || $filter_rating > 5 ) {
		$filter_rating = 0;
	}
	if ( ! isset( mankai_website_cpt_list_orders()[ $sort ] ) ) {
		$sort = '';
	}

	return array(
		'search'          => $search,
		'filter_status'   => $filter_status,
		'filter_category' => $filter_category,
		'filter_rating'   => $filter_rating,
		'sort'            => $sort,
		'filters_active'  => ( '' !== $search || '' !== $filter_status || $filter_category > 0 || $filter_rating > 0 || '' !== $sort ),
	);
}

/**
 * Preserve active list filters in MkPortal URLs.
 *
 * @param array{search?:string,filter_status?:string,filter_category?:int,filter_rating?:int} $state Filter state.
 * @return array<string,int|string>
 */
function mankai_website_cpt_list_context_query( array $state ) {
	$q = array();
	if ( ! empty( $state['search'] ) ) {
		$q['cp_search'] = $state['search'];
	}
	if ( ! empty( $state['filter_status'] ) ) {
		$q['cp_filter_status'] = $state['filter_status'];
	}
	if ( ! empty( $state['filter_category'] ) ) {
		$q['cp_filter_category'] = (int) $state['filter_category'];
	}
	if ( ! empty( $state['filter_rating'] ) ) {
		$q['cp_filter_rating'] = (int) $state['filter_rating'];
	}
	if ( ! empty( $state['sort'] ) ) {
		$q['cp_sort'] = $state['sort'];
	}
	return $q;
}

/**
 * Query CPT posts for a theme hub list with search + filters.
 *
 * @param string              $post_type Post type slug.
 * @param array<string,mixed> $state     Output of mankai_website_cpt_list_get_filter_state().
 * @param string              $taxonomy  Optional taxonomy for category filter.
 * @return array<int,\WP_Post>
 */
function mankai_website_cpt_list_query_posts( $post_type, array $state, $taxonomy = '' ) {
	$query_args = array(
		'post_type'      => $post_type,
		'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
		'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- the card lists print every card so the status tabs can switch in place.
		'orderby'        => mankai_website_cpt_list_orders()[ (string) ( $state['sort'] ?? '' ) ]['orderby'] ?? 'modified',
		'order'          => mankai_website_cpt_list_orders()[ (string) ( $state['sort'] ?? '' ) ]['order'] ?? 'DESC',
		'no_found_rows'  => true,
	);

	if ( ! empty( $state['filter_status'] ) ) {
		$query_args['post_status'] = array( $state['filter_status'] );
	}
	if ( ! empty( $state['filter_category'] ) && $taxonomy && taxonomy_exists( $taxonomy ) ) {
		$query_args['tax_query'] = array(
			array(
				'taxonomy' => $taxonomy,
				'field'    => 'term_id',
				'terms'    => (int) $state['filter_category'],
			),
		);
	}

	$q     = new WP_Query( $query_args );
	$posts = $q->posts;
	wp_reset_postdata();

	if ( ! is_array( $posts ) ) {
		$posts = array();
	}

	if ( ! empty( $state['search'] ) ) {
		$posts = mankai_website_cpt_list_filter_posts_by_search( $posts, $post_type, (string) $state['search'] );
	}

	if ( 'mankai_testimonial' === $post_type && ! empty( $state['filter_rating'] ) ) {
		$want  = (int) $state['filter_rating'];
		$posts = array_values(
			array_filter(
				$posts,
				static function ( $post ) use ( $want ) {
					if ( ! ( $post instanceof WP_Post ) ) {
						return false;
					}
					$rating = (int) get_post_meta( $post->ID, '_mankai_rating', true );
					if ( $rating < 1 || $rating > 5 ) {
						$rating = 5;
					}
					return $rating === $want;
				}
			)
		);
	}

	return $posts;
}
