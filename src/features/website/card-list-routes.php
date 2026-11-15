<?php
/**
 * The website lists' settings by route (Blog posts, Portfolio, Session groups, and Testimonials' table): the search and filter
 * context mankai_website_cpt_list_prepare_ctx() takes, what the list queries, and the words and addresses
 * mankai_website_render_post_type_card_grid() prints. The route callbacks draw from them, and so do the
 * browser-drawn card lists (src/app/resources/website-lists-cards.php).
 *
 * Loaded from card-list.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A card list's settings.
 *
 * @param string $route The list's route.
 * @return array<string,mixed> ctx (prepare_ctx's arguments), post_type, taxonomy, title, description, add_label,
 *                             empty_title, empty_desc, hub, archives, categories; empty for another route.
 */
function mankai_website_card_list_route_args( $route ) {
	switch ( (string) $route ) {
		case 'website-blog':
			return array(
				'ctx'         => array(
					'id_base'            => 'website-blog',
					'url_fn'             => 'mankai_website_blog_posts_url',
					'search_placeholder' => __( 'Search posts…', 'mankai-crm' ),
					'search_aria'        => __( 'Search blog posts', 'mankai-crm' ),
					'filter_title'       => __( 'Filter blog posts', 'mankai-crm' ),
					'taxonomy'           => 'category',
				),
				'post_type'   => 'post',
				'taxonomy'    => 'category',
				'title'       => __( 'Blog posts', 'mankai-crm' ),
				'description' => __( 'Journal posts for your public site (standard WordPress posts).', 'mankai-crm' ),
				'add_label'   => __( '+ New post', 'mankai-crm' ),
				'empty_title' => __( 'No posts yet', 'mankai-crm' ),
				'empty_desc'  => __( 'Create a post to appear on your blog archive and home sections.', 'mankai-crm' ),
				'hub'         => 'blog',
				'archives'    => 'website-blog-archives',
				'categories'  => 'website-blog-categories',
			);
		case 'website-public-galleries':
			return array(
				'ctx'         => array(
					'id_base'            => 'website-public-galleries',
					'url_fn'             => 'mankai_website_public_galleries_url',
					'search_placeholder' => __( 'Search portfolio…', 'mankai-crm' ),
					'search_aria'        => __( 'Search portfolio posts', 'mankai-crm' ),
					'filter_title'       => __( 'Filter portfolio', 'mankai-crm' ),
					'taxonomy'           => 'mankai_session_type',
					'category_section'   => __( 'Session type', 'mankai-crm' ),
				),
				'post_type'   => 'mankai_portfolio',
				'taxonomy'    => 'mankai_session_type',
				'title'       => __( 'Portfolio', 'mankai-crm' ),
				'description' => __( 'Portfolio posts for your marketing site - not CRM client delivery galleries.', 'mankai-crm' ),
				'add_label'   => __( '+ Add portfolio post', 'mankai-crm' ),
				'empty_title' => __( 'No portfolio posts yet', 'mankai-crm' ),
				'empty_desc'  => __( 'Add a portfolio post to showcase work on your site.', 'mankai-crm' ),
				'hub'         => 'portfolio',
				'archives'    => 'website-public-galleries-archives',
				'categories'  => 'website-public-galleries-categories',
			);
		case 'website-session-offerings':
			return array(
				'ctx'         => array(
					'id_base'            => 'website-session-offerings',
					'url_fn'             => 'mankai_website_session_offerings_url',
					'search_placeholder' => __( 'Search session groups…', 'mankai-crm' ),
					'search_aria'        => __( 'Search session groups', 'mankai-crm' ),
					'filter_title'       => __( 'Filter session groups', 'mankai-crm' ),
					'taxonomy'           => 'mankai_session_type',
					'category_section'   => __( 'Session type', 'mankai-crm' ),
				),
				'post_type'   => 'mankai_session',
				'taxonomy'    => 'mankai_session_type',
				'title'       => __( 'Session groups', 'mankai-crm' ),
				'description' => __( 'Marketing session types for your public site - these are not CRM booking sessions. Edit content, packages, and images here in MkPortal.', 'mankai-crm' ),
				'add_label'   => __( '+ Add Session Group', 'mankai-crm' ),
				'empty_title' => __( 'No session groups yet', 'mankai-crm' ),
				'empty_desc'  => __( 'Create your first session group to show on the investment and homepage sections.', 'mankai-crm' ),
				'hub'         => 'session-offerings',
				'archives'    => 'website-session-offerings-archives',
				'categories'  => 'website-session-offerings-categories',
			);
		case 'website-testimonials':
			// The testimonials table is not a card grid, but its page, search and words come from the same settings.
			return array(
				'ctx'         => array(
					'id_base'            => 'website-testimonials',
					'url_fn'             => 'mankai_website_testimonials_url',
					'search_placeholder' => __( 'Search testimonials…', 'mankai-crm' ),
					'search_aria'        => __( 'Search testimonials', 'mankai-crm' ),
					'hide_shell_filters' => true,
				),
				'post_type'   => 'mankai_testimonial',
				'taxonomy'    => '',
				'title'       => __( 'Testimonials', 'mankai-crm' ),
				'description' => __( 'Quotes and ratings for sliders and shortcodes on your marketing site.', 'mankai-crm' ),
				'add_label'   => __( '+ New testimonial', 'mankai-crm' ),
				'empty_title' => __( 'No testimonials yet', 'mankai-crm' ),
				'empty_desc'  => __( 'Add a testimonial to feature in theme sections and blocks.', 'mankai-crm' ),
				'hub'         => 'testimonials',
				'archives'    => '',
				'categories'  => '',
			);
	}
	return array();
}
