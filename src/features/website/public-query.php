<?php
/**
 * Public (front-end) query helpers for the public widgets.
 *
 * Publish-only. Do not reuse the staff catalog list query (drafts / pending).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clamp a public catalog count (C24).
 *
 * @param mixed $count Requested count.
 * @return int 1–24.
 */
function mankai_website_public_clamp_count( $count ) {
	if ( is_numeric( $count ) && (int) $count < 1 ) {
		return 6;
	}
	$n = absint( $count );
	if ( $n < 1 ) {
		$n = 6;
	}
	if ( $n > 24 ) {
		$n = 24;
	}
	return $n;
}

/**
 * Shared public catalog WP_Query args.
 *
 * @param string              $post_type mankai_session|mankai_portfolio|mankai_testimonial|post.
 * @param array<string,mixed> $args      count, featured, type, category, orderby, order, ids, offset, exclude, exclude_current.
 * @return array<string,mixed>
 */
function mankai_website_public_catalog_query_args( $post_type, $args = array() ) {
	$args      = is_array( $args ) ? $args : array();
	$post_type = sanitize_key( (string) $post_type );
	$allowed   = array( 'mankai_session', 'mankai_portfolio', 'mankai_testimonial', 'post' );
	if ( ! in_array( $post_type, $allowed, true ) ) {
		// Never query a theme CPT (`portfolio`, `gallery`, `testimonial`).
		$post_type = 'post';
	}

	$default_orderby = in_array( $post_type, array( 'mankai_session', 'mankai_portfolio' ), true ) ? 'menu_order' : 'date';
	$orderby_raw     = isset( $args['orderby'] ) ? (string) $args['orderby'] : $default_orderby;
	$orderby         = in_array( $orderby_raw, array( 'menu_order', 'date', 'title' ), true ) ? $orderby_raw : $default_orderby;

	$order_raw = isset( $args['order'] ) ? strtoupper( (string) $args['order'] ) : '';
	if ( 'ASC' !== $order_raw && 'DESC' !== $order_raw ) {
		$order_raw = ( 'date' === $orderby ) ? 'DESC' : 'ASC';
	}

	$query = array(
		'post_type'           => $post_type,
		'post_status'         => 'publish',
		'posts_per_page'      => mankai_website_public_clamp_count( $args['count'] ?? 6 ),
		'orderby'             => $orderby,
		'order'               => $order_raw,
		'no_found_rows'       => true,
		'ignore_sticky_posts' => true,
	);

	$ids = array();
	if ( ! empty( $args['ids'] ) && is_array( $args['ids'] ) ) {
		foreach ( $args['ids'] as $id ) {
			$id = absint( $id );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		$ids = array_values( array_unique( $ids ) );
	}
	if ( $ids ) {
		$query['post__in'] = $ids;
	}

	if ( ! empty( $args['featured'] ) ) {
		$query['meta_query'] = array(
			array(
				'key'     => '_mankai_featured',
				'value'   => '1',
				'compare' => '=',
			),
		);
	}

	$type = isset( $args['type'] ) ? sanitize_title( (string) $args['type'] ) : '';
	if ( '' !== $type && in_array( $post_type, array( 'mankai_session', 'mankai_portfolio' ), true ) ) {
		$query['tax_query'] = array(
			array(
				'taxonomy' => 'mankai_session_type',
				'field'    => 'slug',
				'terms'    => $type,
			),
		);
	}

	$tax_query = isset( $query['tax_query'] ) && is_array( $query['tax_query'] ) ? $query['tax_query'] : array();

	$category = isset( $args['category'] ) ? sanitize_title( (string) $args['category'] ) : '';
	if ( '' !== $category && 'post' === $post_type ) {
		$tax_query[] = array(
			'taxonomy' => 'category',
			'field'    => 'slug',
			'terms'    => $category,
		);
	}

	$tag = isset( $args['tag'] ) ? sanitize_title( (string) $args['tag'] ) : '';
	if ( '' !== $tag && 'post' === $post_type ) {
		$tax_query[] = array(
			'taxonomy' => 'post_tag',
			'field'    => 'slug',
			'terms'    => $tag,
		);
	}

	if ( $tax_query ) {
		if ( count( $tax_query ) > 1 ) {
			$tax_query = array_merge( array( 'relation' => 'AND' ), $tax_query );
		}
		$query['tax_query'] = $tax_query;
	}

	$offset = isset( $args['offset'] ) ? absint( $args['offset'] ) : 0;
	if ( $offset > 0 ) {
		$query['offset'] = $offset;
	}

	$not_in = array();
	if ( ! empty( $args['exclude'] ) && is_array( $args['exclude'] ) ) {
		foreach ( $args['exclude'] as $ex ) {
			$ex = absint( $ex );
			if ( $ex > 0 ) {
				$not_in[] = $ex;
			}
		}
	}
	if ( ! empty( $args['exclude_current'] ) && function_exists( 'get_queried_object_id' ) ) {
		$current = absint( get_queried_object_id() );
		if ( $current > 0 ) {
			$not_in[] = $current;
		}
	}
	$not_in = array_values( array_unique( $not_in ) );
	if ( 'mankai_session' === $post_type && function_exists( 'mankai_website_public_hidden_offering_ids' ) ) {
		$not_in = array_values( array_unique( array_merge( $not_in, mankai_website_public_hidden_offering_ids() ) ) );
	}
	if ( $not_in ) {
		// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- the ids are the page being viewed and the studio's hidden offerings: a short list of integers the query must leave out.
		$query['post__not_in'] = $not_in;
	}

	return $query;
}

/**
 * Run a public catalog query.
 *
 * @param string              $post_type Post type.
 * @param array<string,mixed> $args      Query args.
 * @return WP_Query
 */
function mankai_website_public_catalog_query( $post_type, $args = array() ) {
	return new WP_Query( mankai_website_public_catalog_query_args( $post_type, $args ) );
}

/**
 * Public offerings query (mankai_session, publish only).
 *
 * @param array<string,mixed> $args count, featured, type, orderby, order, ids.
 * @return WP_Query
 */
function mankai_website_query_offerings( $args = array() ) {
	return mankai_website_public_catalog_query( 'mankai_session', $args );
}

/**
 * Public portfolio query (mankai_portfolio, publish only).
 *
 * @param array<string,mixed> $args count, featured, type, orderby, order, ids.
 * @return WP_Query
 */
function mankai_website_query_portfolio( $args = array() ) {
	return mankai_website_public_catalog_query( 'mankai_portfolio', $args );
}

/**
 * Public testimonials query — same filters as [mankai_testimonials] (count, featured).
 *
 * @param array<string,mixed> $args count, featured.
 * @return WP_Query
 */
function mankai_website_query_testimonials( $args = array() ) {
	$wrapped = array(
		'count'    => $args['count'] ?? 6,
		'featured' => ! empty( $args['featured'] ),
		'orderby'  => 'date',
		'order'    => 'DESC',
	);
	return mankai_website_public_catalog_query( 'mankai_testimonial', $wrapped );
}

/**
 * Term names for a public card.
 *
 * @param int    $post_id  Post ID.
 * @param string $taxonomy Taxonomy.
 * @return array<int,string>
 */
function mankai_website_public_term_names( $post_id, $taxonomy ) {
	$names = array();
	if ( ! function_exists( 'get_the_terms' ) ) {
		return $names;
	}
	$terms = get_the_terms( absint( $post_id ), $taxonomy );
	if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
		return $names;
	}
	foreach ( $terms as $term ) {
		if ( is_object( $term ) && isset( $term->name ) && '' !== (string) $term->name ) {
			$names[] = (string) $term->name;
		}
	}
	return $names;
}

/**
 * Featured-image id + medium_large URL for a card (widgets should prefer the id).
 *
 * @param int $post_id Post ID.
 * @return array{thumb_id:int,thumb_url:string}
 */
function mankai_website_public_thumb_pair( $post_id ) {
	$post_id  = absint( $post_id );
	$thumb_id = 0;
	if ( $post_id && function_exists( 'get_post_thumbnail_id' ) ) {
		$thumb_id = absint( get_post_thumbnail_id( $post_id ) );
	}
	$thumb_url = '';
	if ( $thumb_id > 0 && function_exists( 'wp_get_attachment_image_url' ) ) {
		$url       = wp_get_attachment_image_url( $thumb_id, 'medium_large' );
		$thumb_url = is_string( $url ) ? $url : '';
	}
	return array(
		'thumb_id'  => $thumb_id,
		'thumb_url' => $thumb_url,
	);
}

if ( ! function_exists( 'mankai_website_offering_card_data' ) ) {
	/**
	 * Offering card fields for the public widgets. No HTML.
	 *
	 * Guarded because tests/CanvasSessionCardBlockTest.php declares this symbol
	 * at parse time; PHPUnit parses that file even when it is filtered out.
	 *
	 * @param int $post_id mankai_session ID.
	 * @return array<string,mixed>
	 */
	function mankai_website_offering_card_data( $post_id ) {
		$empty = array(
			'id'         => 0,
			'title'      => '',
			'url'        => '',
			'excerpt'    => '',
			'thumb_id'   => 0,
			'thumb_url'  => '',
			'price_from' => '',
			'icon'       => '',
			'types'      => array(),
			'featured'   => false,
		);

		$post_id = absint( $post_id );
		if ( $post_id < 1 || 'mankai_session' !== get_post_type( $post_id ) ) {
			return $empty;
		}

		$thumb = mankai_website_public_thumb_pair( $post_id );
		$raw   = get_post_meta( $post_id, '_mankai_price_from', true );
		$price = function_exists( 'mankai_website_session_format_price_from' )
			? mankai_website_session_format_price_from( $raw )
			: ( is_scalar( $raw ) ? (string) $raw : '' );

		$excerpt = '';
		$post    = function_exists( 'get_post' ) ? get_post( $post_id ) : null;
		if ( function_exists( 'get_the_excerpt' ) ) {
			$excerpt = is_object( $post ) ? (string) get_the_excerpt( $post ) : (string) get_the_excerpt( $post_id );
		} elseif ( is_object( $post ) && isset( $post->post_excerpt ) ) {
			$excerpt = (string) $post->post_excerpt;
		}

		$feat = get_post_meta( $post_id, '_mankai_featured', true );

		return array(
			'id'         => $post_id,
			'title'      => function_exists( 'get_the_title' ) ? (string) get_the_title( $post_id ) : '',
			'url'        => function_exists( 'get_permalink' ) ? (string) get_permalink( $post_id ) : '',
			'excerpt'    => $excerpt,
			'thumb_id'   => $thumb['thumb_id'],
			'thumb_url'  => $thumb['thumb_url'],
			'price_from' => $price,
			'icon'       => (string) get_post_meta( $post_id, '_mankai_session_icon', true ),
			'types'      => mankai_website_public_term_names( $post_id, 'mankai_session_type' ),
			'featured'   => ( '1' === (string) $feat || 1 === $feat || true === $feat ),
		);
	}
}
