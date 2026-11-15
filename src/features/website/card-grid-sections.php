<?php
/**
 * The website card lists' pieces (mankai_website_render_post_type_card_grid() in editor-chrome.php, for blog
 * posts, portfolio, session groups and testimonials): the hub, its shell command bar, the wrapper classes,
 * the empty state, the testimonials table and the card grid. Each prints what the list always printed, in the
 * same order.
 *
 * Loaded from editor-chrome.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The list wrapper's classes for the hub.
 *
 * @param string $portal_hub             The hub.
 * @param bool   $use_portal_list_chrome Whether the list uses the portal chrome (any hub).
 * @param bool   $mk_portal_shell_bar    Whether the shell bar was registered.
 * @param bool   $use_tm_records_table   Whether the list is the testimonials records table.
 * @return string
 */
function mankai_website_card_grid_wrap_classes( $portal_hub, $use_portal_list_chrome, $mk_portal_shell_bar, $use_tm_records_table ) {
	$wrap_classes = 'wrap cp-admin-wrap mk-theme-cpt-wrap';
	if ( $use_portal_list_chrome ) {
		$wrap_classes .= ' admin-page-layout cp-ap-list-page';
		if ( 'testimonials' === $portal_hub ) {
			$wrap_classes .= ' mk-theme-cpt-wrap--website-testimonials';
		} elseif ( 'portfolio' === $portal_hub ) {
			$wrap_classes .= ' mk-theme-cpt-wrap--website-public-galleries';
		} elseif ( 'session-offerings' === $portal_hub ) {
			$wrap_classes .= ' mk-theme-cpt-wrap--website-session-offerings';
		} else {
			$wrap_classes .= ' mk-theme-cpt-wrap--website-blog';
		}
		if ( $mk_portal_shell_bar ) {
			if ( 'testimonials' === $portal_hub ) {
				$wrap_classes .= ' cp-testimonials-list-page--portal-shell';
			} elseif ( 'portfolio' === $portal_hub ) {
				$wrap_classes .= ' cp-portfolio-list-page--portal-shell';
			} elseif ( 'session-offerings' === $portal_hub ) {
				$wrap_classes .= ' cp-session-offerings-list-page--portal-shell';
			} else {
				$wrap_classes .= ' cp-blog-list-page--portal-shell';
			}
		}
		if ( $use_tm_records_table ) {
			$wrap_classes .= ' cp-ap-list-page--fullbleed cp-testimonials-list-page--fullbleed';
		}
	}
	return $wrap_classes;
}

/**
 * What one testimonial's row shows, worked out once: the PHP row prints it and the browser-drawn list draws it.
 *
 * @param WP_Post $post The testimonial.
 * @return array{id:int,status:string,modified:string,name:string,subtitle:string,quote:string,rating:int,stars:string,photo:string,initials:string}
 *         `quote` is the quote cut to 22 words ('' for none), `modified` the date the list prints ('' for none).
 */
function mankai_website_testimonial_row_parts( $post ) {
	$pid          = (int) $post->ID;
	$client_name  = get_post_meta( $pid, '_mankai_client_name', true );
	$display_name = $client_name ? (string) $client_name : get_the_title( $post );
	if ( function_exists( 'mankai_testimonial_get_quote_for_edit' ) ) {
		$quote_raw = mankai_testimonial_get_quote_for_edit( $post );
	} else {
		$quote_raw = get_post_meta( $pid, '_mankai_quote_text', true );
		if ( '' === (string) $quote_raw ) {
			$quote_raw = get_the_excerpt( $post );
		}
	}
	$quote  = wp_strip_all_tags( (string) $quote_raw );
	$rating = (int) get_post_meta( $pid, '_mankai_rating', true );
	if ( $rating < 1 || $rating > 5 ) {
		$rating = 5;
	}
	$photo_id = absint( get_post_meta( $pid, '_mankai_client_photo', true ) );
	$modified = get_the_modified_date( '', $post );
	return array(
		'id'       => $pid,
		'status'   => (string) get_post_status( $post ),
		'modified' => $modified ? (string) $modified : '',
		'name'     => (string) $display_name,
		'subtitle' => (string) get_post_meta( $pid, '_mankai_subtitle', true ),
		'quote'    => $quote ? wp_trim_words( $quote, 22 ) : '',
		'rating'   => $rating,
		'stars'    => str_repeat( '★', $rating ) . str_repeat( '☆', max( 0, 5 - $rating ) ),
		'photo'    => $photo_id ? (string) wp_get_attachment_image_url( $photo_id, 'thumbnail' ) : '',
		'initials' => mankai_website_testimonial_initials( $display_name ),
	);
}

/**
 * The rating's words for a screen reader.
 *
 * @param int $rating 1 to 5.
 * @return string
 */
function mankai_website_testimonial_rating_label( $rating ) {
	/* translators: %d: star rating 1-5 */
	return sprintf( __( '%d out of 5 stars', 'mankai-crm' ), (int) $rating );
}
