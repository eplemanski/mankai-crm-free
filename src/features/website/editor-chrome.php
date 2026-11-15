<?php
/**
 * Shared Website list/edit chrome (copied from Photography Theme, W5).
 *
 * Markup classes stay `mk-theme-cpt-*` so theme-pages.css still boxes the screens.
 * Editors (testimonials/blog/portfolio/offerings) fill these in later prompts.
 * The card lists' status tabs, cards and category filter live in card-list.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/card-list.php';
require_once __DIR__ . '/list-query.php';
require_once __DIR__ . '/delete-posts.php';
require_once __DIR__ . '/testimonials-columns.php';
require_once __DIR__ . '/card-grid-sections.php';

/**
 * MkPortal URL for session offerings list or edit.
 *
 * @param array<string,string|int> $args Query args e.g. mk_post, mk_new.
 * @return string
 */
function mankai_website_session_offerings_url( $args = array() ) {
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'website-session-offerings', $args );
	}
	if ( isset( $args['mk_post'] ) ) {
		return admin_url( 'post.php?post=' . absint( $args['mk_post'] ) . '&action=edit' );
	}
	if ( isset( $args['mk_new'] ) ) {
		return admin_url( 'post-new.php?post_type=mankai_session' );
	}
	return admin_url( 'edit.php?post_type=mankai_session' );
}

/**
 * MkPortal URL for public galleries list or edit.
 *
 * @param array<string,string|int> $args Query args.
 * @return string
 */
function mankai_website_public_galleries_url( $args = array() ) {
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'website-public-galleries', $args );
	}
	if ( isset( $args['mk_post'] ) ) {
		return admin_url( 'post.php?post=' . absint( $args['mk_post'] ) . '&action=edit' );
	}
	if ( isset( $args['mk_new'] ) ) {
		return admin_url( 'post-new.php?post_type=mankai_portfolio' );
	}
	return admin_url( 'edit.php?post_type=mankai_portfolio' );
}

/**
 * MkPortal URL for testimonials list (module pane via mk_panel).
 *
 * @param array<string,string|int> $args Query args e.g. mk_panel, mk_post, mk_new.
 * @return string
 */
function mankai_website_testimonials_url( $args = array() ) {
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'website-testimonials', $args );
	}
	if ( isset( $args['mk_panel'] ) && 'new' !== (string) $args['mk_panel'] && absint( $args['mk_panel'] ) > 0 ) {
		return admin_url( 'post.php?post=' . absint( $args['mk_panel'] ) . '&action=edit' );
	}
	if ( isset( $args['mk_panel'] ) && 'new' === (string) $args['mk_panel'] ) {
		return admin_url( 'post-new.php?post_type=mankai_testimonial' );
	}
	if ( isset( $args['mk_post'] ) ) {
		return admin_url( 'post.php?post=' . absint( $args['mk_post'] ) . '&action=edit' );
	}
	if ( isset( $args['mk_new'] ) ) {
		return admin_url( 'post-new.php?post_type=mankai_testimonial' );
	}
	return admin_url( 'edit.php?post_type=mankai_testimonial' );
}

/**
 * MkPortal URL for testimonial incentive settings.
 *
 * @param array<string,string|int> $args Query args.
 * @return string
 */
function mankai_website_testimonial_incentives_url( $args = array() ) {
	$args = is_array( $args ) ? $args : array();
	if ( isset( $args['mk_saved'] ) ) {
		if ( '1' === (string) $args['mk_saved'] ) {
			$args['cp_settings_saved'] = '1';
		}
		unset( $args['mk_saved'] );
	}
	if ( function_exists( 'mankai_admin_portal_get_settings_tab_url' ) ) {
		return mankai_admin_portal_get_settings_tab_url( 'testimonials-incentives', $args );
	}
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'settings/testimonials-incentives', $args );
	}
	$q = array_merge(
		array(
			'page'    => 'mankai',
			'route'   => 'settings',
			'cps_tab' => 'testimonials-incentives',
		),
		$args
	);
	return admin_url( 'admin.php?' . http_build_query( $q ) );
}

/**
 * MkPortal URL for blog posts list or edit shell.
 *
 * @param array<string,string|int> $args Query args.
 * @return string
 */
function mankai_website_blog_posts_url( $args = array() ) {
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'website-blog', $args );
	}
	if ( isset( $args['mk_post'] ) ) {
		return admin_url( 'post.php?post=' . absint( $args['mk_post'] ) . '&action=edit' );
	}
	if ( isset( $args['mk_new'] ) ) {
		return admin_url( 'post-new.php' );
	}
	return admin_url( 'edit.php' );
}

/**
 * MkPortal URL for blog categories (category taxonomy).
 *
 * @param array<string,string|int> $args Query args e.g. mk_term.
 * @return string
 */
function mankai_website_blog_categories_url( $args = array() ) {
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'website-blog-categories', $args );
	}
	return admin_url( 'edit-tags.php?taxonomy=category' );
}

/**
 * Allowed MkPortal routes for category management redirects (save/delete).
 *
 * @return string[]
 */
function mankai_website_category_portal_routes() {
	return array(
		'website-blog-categories',
		'website-session-offerings-categories',
		'website-public-galleries-categories',
	);
}

/**
 * A categories route that may receive redirects after a save or delete.
 *
 * @param string $route Raw route slug.
 * @return string Sanitized route or empty if not allowed.
 */
function mankai_website_sanitize_category_redirect_route( $route ) {
	$route = sanitize_key( (string) $route );
	return in_array( $route, mankai_website_category_portal_routes(), true ) ? $route : '';
}

/**
 * Count posts of a type assigned to a session type term (for split counts).
 *
 * @param int    $term_id   Term ID.
 * @param string $post_type Post type slug.
 * @return int
 */
function mankai_website_count_posts_in_term( $term_id, $post_type ) {
	$term_id = absint( $term_id );
	if ( $term_id < 1 ) {
		return 0;
	}
	$q = new WP_Query(
		array(
			'post_type'      => $post_type,
			'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => false,
			'tax_query'      => array(
				array(
					'taxonomy' => 'mankai_session_type',
					'field'    => 'term_id',
					'terms'    => $term_id,
				),
			),
		)
	);
	$n = (int) $q->found_posts;
	wp_reset_postdata();
	return $n;
}

/**
 * Term meta key for category / portfolio hero image pickers.
 *
 * @param string $taxonomy Taxonomy slug.
 * @return string Empty when the taxonomy does not support a hero image.
 */
function mankai_website_term_hero_meta_key( $taxonomy ) {
	$taxonomy = sanitize_key( (string) $taxonomy );
	if ( 'category' === $taxonomy ) {
		return '_mankai_category_hero_image';
	}
	if ( 'mankai_session_type' === $taxonomy ) {
		return '_mankai_session_type_hero_image';
	}
	return '';
}

/**
 * Theme-managed post types that can be edited and deleted from MkPortal,
 * mapped to the portal list route they belong to.
 *
 * @return array<string,string> post_type => portal route slug.
 */
function mankai_website_cpt_routes() {
	return array(
		'mankai_session'     => 'website-session-offerings',
		'mankai_portfolio'   => 'website-public-galleries',
		'mankai_testimonial' => 'website-testimonials',
		'post'               => 'website-blog',
	);
}

/**
 * Loads the media modal and prints the attachment image field's script file once per request, then hands it this
 * field's element ids, selectors and words (a page can hold several fields: featured image, call-to-action background).
 *
 * @param array<string, string> $cfg Element ids, selectors, labels and media-library words for one field.
 * @return void
 */
function mankai_website_print_attachment_field_script( array $cfg ) {
	wp_enqueue_media();
	mankai_portal_print_script_file( 'mankai-website-attachment-field', 'assets/js/website-attachment-field.js' );
	wp_print_inline_script_tag(
		'( window.cpWebsiteAttachmentFields = window.cpWebsiteAttachmentFields || [] ).push( ' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ' );'
	);
}

/**
 * Attachment image picker field + wp.media script (featured image, CTA background, etc.).
 *
 * @param int                  $attachment_id Current attachment ID (0 = empty).
 * @param array<string, mixed> $args          Field options (ids, labels, layout).
 */
function mankai_website_render_attachment_image_field( $attachment_id, $args = array() ) {
	$args         = wp_parse_args(
		$args,
		array(
			'buttons'          => 'cp-admin',
			'layout'           => 'default', // default | card
			'input_name'       => '_thumbnail_id',
			'input_id'         => 'mk_thumbnail_id',
			'preview_id'       => 'mk-featured-preview',
			'set_id'           => 'mk-set-featured',
			'remove_id'        => 'mk-remove-featured',
			'card_attr'        => 'data-mk-featured-card',
			'cta_attr'         => 'data-mk-featured-cta',
			'empty_label'      => __( 'Add featured image', 'mankai-crm' ),
			'change_label'     => __( 'Change image', 'mankai-crm' ),
			'remove_label'     => __( 'Remove featured image', 'mankai-crm' ),
			'media_title'      => __( 'Featured image', 'mankai-crm' ),
			'media_button'     => __( 'Use image', 'mankai-crm' ),
			'set_button_label' => __( 'Set featured image', 'mankai-crm' ),
		)
	);
	$use_crm_btns = ( 'crm' === $args['buttons'] );
	$use_card     = ( 'card' === $args['layout'] );
	$thumb_id     = absint( $attachment_id );
	$img          = $thumb_id ? wp_get_attachment_image_url( $thumb_id, 'medium' ) : '';
	$img_class    = ( $use_crm_btns || $use_card ) ? ' mk-featured-preview-img' : '';
	$empty_label  = (string) $args['empty_label'];
	$change_label = (string) $args['change_label'];
	$set_label    = $thumb_id ? $change_label : $empty_label;
	$input_name   = (string) $args['input_name'];
	$input_id     = (string) $args['input_id'];
	$preview_id   = (string) $args['preview_id'];
	$set_id       = (string) $args['set_id'];
	$remove_id    = (string) $args['remove_id'];
	$card_attr    = preg_replace( '/[^a-z0-9_\-]/', '', (string) $args['card_attr'] );
	$cta_attr     = preg_replace( '/[^a-z0-9_\-]/', '', (string) $args['cta_attr'] );
	if ( '' === $card_attr ) {
		$card_attr = 'data-mk-featured-card';
	}
	if ( '' === $cta_attr ) {
		$cta_attr = 'data-mk-featured-cta';
	}

	echo '<input type="hidden" name="' . esc_attr( $input_name ) . '" id="' . esc_attr( $input_id ) . '" value="' . esc_attr( (string) $thumb_id ) . '" />';

	if ( $use_card ) {
		echo '<div class="mk-featured-card' . ( $img ? '' : ' is-empty' ) . '" ' . esc_attr( $card_attr ) . '>';
		echo '<button type="button" class="mk-featured-card__surface" id="' . esc_attr( $set_id ) . '" aria-label="' . esc_attr( $set_label ) . '">';
		echo '<span id="' . esc_attr( $preview_id ) . '" class="mk-featured-preview-wrap mk-featured-card__preview" data-mk-featured-img-class="mk-featured-preview-img">';
		if ( $img ) {
			echo '<img src="' . esc_url( $img ) . '" alt="" class="mk-featured-preview-img" />';
		} else {
			echo '<span class="mk-featured-card__empty" aria-hidden="true">';
			echo '<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="m21 16-4.5-4.5L9 19"/></svg>';
			echo '<span class="mk-featured-card__empty-label">' . esc_html( $empty_label ) . '</span>';
			echo '</span>';
		}
		echo '</span>';
		echo '<span class="mk-featured-card__cta">';
		echo '<span class="mk-featured-card__cta-label" ' . esc_attr( $cta_attr ) . '>' . esc_html( $set_label ) . '</span>';
		echo '</span>';
		echo '</button>';
		echo '<button type="button" class="mk-featured-card__remove" id="' . esc_attr( $remove_id ) . '" aria-label="' . esc_attr( (string) $args['remove_label'] ) . '"' . ( $thumb_id ? '' : ' hidden' ) . '>';
		echo '<svg viewBox="0 0 16 16" width="12" height="12" aria-hidden="true" focusable="false"><path fill="currentColor" d="M3.53 2.47 8 6.94l4.47-4.47 1.06 1.06L9.06 8l4.47 4.47-1.06 1.06L8 9.06l-4.47 4.47-1.06-1.06L6.94 8 2.47 3.53z"/></svg>';
		echo '</button>';
		echo '</div>';
	} else {
		$prev_attrs = 'id="' . esc_attr( $preview_id ) . '" class="mk-featured-preview-wrap"';
		if ( $use_crm_btns ) {
			$prev_attrs .= ' data-mk-featured-img-class="mk-featured-preview-img"';
		}
		echo '<div ' . $prev_attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attrs escaped above.
		if ( $img ) {
			$img_tag = '<img src="' . esc_url( $img ) . '" alt=""';
			if ( '' !== trim( $img_class ) ) {
				$img_tag .= ' class="' . esc_attr( trim( $img_class ) ) . '"';
			}
			$img_tag .= ' />';
			echo $img_tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with esc_url/esc_attr.
		}
		echo '</div>';
		if ( $use_crm_btns ) {
			echo '<p class="mk-featured-actions">';
			echo '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm" id="' . esc_attr( $set_id ) . '">' . esc_html( (string) $args['set_button_label'] ) . '</button>';
			echo '<button type="button" class="crm-btn crm-btn--sm crm-btn--danger crm-btn--icon" id="' . esc_attr( $remove_id ) . '" aria-label="' . esc_attr( (string) $args['remove_label'] ) . '" ' . ( $thumb_id ? '' : 'style="display:none;"' ) . '><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>';
			echo '</p>';
		} else {
			echo '<p style="display:flex;flex-wrap:wrap;gap:8px;margin:0;">';
			echo '<button type="button" class="cp-admin-btn cp-admin-btn--secondary" id="' . esc_attr( $set_id ) . '">' . esc_html( (string) $args['set_button_label'] ) . '</button>';
			echo '<button type="button" class="cp-admin-btn cp-admin-btn--sm" id="' . esc_attr( $remove_id ) . '" ' . ( $thumb_id ? '' : 'style="display:none;"' ) . '>' . esc_html__( 'Remove', 'mankai-crm' ) . '</button>';
			echo '</p>';
		}
	}
	mankai_website_print_attachment_field_script(
		array(
			'inputId'     => $input_id,
			'previewId'   => $preview_id,
			'setId'       => $set_id,
			'removeId'    => $remove_id,
			'cardSel'     => '[' . $card_attr . ']',
			'ctaSel'      => '[' . $cta_attr . ']',
			'labelEmpty'  => $empty_label,
			'labelChange' => $change_label,
			'emptyHtml'   => '<span class="mk-featured-card__empty" aria-hidden="true">'
				. '<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="m21 16-4.5-4.5L9 19"/></svg>'
				. '<span class="mk-featured-card__empty-label">' . esc_html( $empty_label ) . '</span>'
				. '</span>',
			'mediaTitle'  => (string) $args['media_title'],
			'mediaButton' => (string) $args['media_button'],
		)
	);
}

/**
 * Featured image field + wp.media script (shared by session / gallery edit).
 *
 * @param int                  $post_id Post ID.
 * @param array<string, mixed> $args {
 *     Field options.
 *
 *     @type string $buttons `cp-admin` (default) or `crm` for MkPortal gold buttons on blog edit only.
 *     @type string $layout  `default` or `card`.
 * }
 */
function mankai_website_render_featured_image_field( $post_id, $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'buttons' => 'cp-admin',
			'layout'  => 'default',
		)
	);
	mankai_website_render_attachment_image_field(
		(int) get_post_thumbnail_id( $post_id ),
		array(
			'buttons'          => $args['buttons'],
			'layout'           => $args['layout'],
			'input_name'       => '_thumbnail_id',
			'input_id'         => 'mk_thumbnail_id',
			'preview_id'       => 'mk-featured-preview',
			'set_id'           => 'mk-set-featured',
			'remove_id'        => 'mk-remove-featured',
			'card_attr'        => 'data-mk-featured-card',
			'cta_attr'         => 'data-mk-featured-cta',
			'empty_label'      => __( 'Add featured image', 'mankai-crm' ),
			'change_label'     => __( 'Change image', 'mankai-crm' ),
			'remove_label'     => __( 'Remove featured image', 'mankai-crm' ),
			'media_title'      => __( 'Featured image', 'mankai-crm' ),
			'media_button'     => __( 'Use image', 'mankai-crm' ),
			'set_button_label' => __( 'Set featured image', 'mankai-crm' ),
		)
	);
}

/**
 * Initials for testimonial card avatar fallback.
 *
 * @param string $name Client or display name.
 * @return string
 */
function mankai_website_testimonial_initials( $name ) {
	$name = trim( wp_strip_all_tags( (string) $name ) );
	if ( '' === $name ) {
		return '?';
	}
	$parts = preg_split( '/\s+/u', $name );
	$parts = array_filter( array_map( 'trim', $parts ) );
	if ( empty( $parts ) ) {
		return '?';
	}
	$initials = '';
	$slice    = array_slice( $parts, 0, 2 );
	foreach ( $slice as $p ) {
		if ( function_exists( 'mb_substr' ) ) {
			$initials .= mb_strtoupper( mb_substr( $p, 0, 1 ) );
		} else {
			$initials .= strtoupper( substr( $p, 0, 1 ) );
		}
	}
	return $initials ? $initials : '?';
}

/**
 * Human-readable schedule label for AJAX / UI sync.
 *
 * @param int|\WP_Post $post Post ID or object.
 * @return string
 */
function mankai_website_blog_scheduled_at_label( $post ) {
	$post = get_post( $post );
	if ( ! ( $post instanceof WP_Post ) || 'future' !== $post->post_status ) {
		return '';
	}
	$format    = trim( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
	$formatted = get_the_date( $format ? $format : '', $post );
	if ( '' === trim( (string) $formatted ) ) {
		return '';
	}
	return sprintf(
		/* translators: %s: localized date/time */
		__( 'Goes live %s', 'mankai-crm' ),
		$formatted
	);
}

/**
 * Build a lowercase search haystack for a theme CPT list card (title, body, meta, terms).
 *
 * @param \WP_Post $post      Post object.
 * @param string   $post_type Post type slug.
 * @return string
 */
function mankai_website_cpt_list_post_search_haystack( WP_Post $post, $post_type ) {
	$parts = array(
		get_the_title( $post ),
		$post->post_content,
		$post->post_excerpt,
	);

	if ( 'mankai_testimonial' === $post_type ) {
		$parts[] = get_post_meta( $post->ID, '_mankai_client_name', true );
		$parts[] = get_post_meta( $post->ID, '_mankai_subtitle', true );
		if ( function_exists( 'mankai_testimonial_get_quote_for_edit' ) ) {
			$parts[] = mankai_testimonial_get_quote_for_edit( $post );
		} else {
			$parts[] = get_post_meta( $post->ID, '_mankai_quote_text', true );
		}
	} elseif ( 'mankai_session' === $post_type ) {
		$parts[] = get_post_meta( $post->ID, '_mankai_price_from', true );
		$parts[] = get_post_meta( $post->ID, '_mankai_session_story', true );
		$parts[] = get_post_meta( $post->ID, '_mankai_story_label', true );
	} elseif ( 'mankai_portfolio' === $post_type ) {
		$parts[] = get_post_meta( $post->ID, '_mankai_gallery_heading', true );
		$parts[] = get_post_meta( $post->ID, '_mankai_gallery_description', true );
	}

	$taxonomies = array();
	if ( 'post' === $post_type ) {
		$taxonomies[] = 'category';
	} elseif ( in_array( $post_type, array( 'mankai_session', 'mankai_portfolio' ), true ) ) {
		$taxonomies[] = 'mankai_session_type';
	}

	foreach ( $taxonomies as $tax ) {
		if ( ! taxonomy_exists( $tax ) ) {
			continue;
		}
		$terms = get_the_terms( $post->ID, $tax );
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( $term instanceof WP_Term ) {
					$parts[] = $term->name;
					$parts[] = $term->slug;
				}
			}
		}
	}

	$blob = implode( ' ', array_map( 'strval', $parts ) );
	$blob = wp_strip_all_tags( $blob );
	$blob = html_entity_decode( $blob, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

	return function_exists( 'mb_strtolower' ) ? mb_strtolower( $blob, 'UTF-8' ) : strtolower( $blob );
}

/**
 * Filter list posts by cp_search (substring match on visible card fields, like Clients list).
 *
 * @param array<int,\WP_Post> $posts     Posts from WP_Query.
 * @param string              $post_type Post type slug.
 * @param string              $search    Search string.
 * @return array<int,\WP_Post>
 */
function mankai_website_cpt_list_filter_posts_by_search( array $posts, $post_type, $search ) {
	$search = trim( (string) $search );
	if ( '' === $search || empty( $posts ) ) {
		return $posts;
	}

	$needle = function_exists( 'mb_strtolower' ) ? mb_strtolower( $search, 'UTF-8' ) : strtolower( $search );

	return array_values(
		array_filter(
			$posts,
			static function ( $post ) use ( $post_type, $needle ) {
				if ( ! ( $post instanceof WP_Post ) ) {
					return false;
				}
				$haystack = mankai_website_cpt_list_post_search_haystack( $post, $post_type );
				return ( '' !== $haystack && false !== strpos( $haystack, $needle ) );
			}
		)
	);
}

/**
 * Build list toolbar context for a theme CPT hub. On the card lists the chosen status becomes the
 * status tab (mankai_website_cpt_list_with_status_tabs(), card-list.php).
 *
 * @param array<string,mixed> $args Hub config (id_base, url_fn, search_placeholder, search_aria, filter_title, taxonomy).
 * @return array<string,mixed>
 */
function mankai_website_cpt_list_prepare_ctx( array $args ) {
	$state    = mankai_website_cpt_list_get_filter_state( $args['query'] ?? null );
	$url_fn   = isset( $args['url_fn'] ) && is_callable( $args['url_fn'] ) ? $args['url_fn'] : null;
	$base_url = $url_fn ? call_user_func( $url_fn ) : '';

	$ctx = array(
		'id_base'            => sanitize_key( (string) ( $args['id_base'] ?? '' ) ),
		'base_url'           => $base_url,
		'state'              => $state,
		'taxonomy'           => sanitize_key( (string) ( $args['taxonomy'] ?? '' ) ),
		'search_placeholder' => (string) ( $args['search_placeholder'] ?? __( 'Search…', 'mankai-crm' ) ),
		'search_aria'        => (string) ( $args['search_aria'] ?? __( 'Search', 'mankai-crm' ) ),
		'filter_title'       => (string) ( $args['filter_title'] ?? __( 'Filters', 'mankai-crm' ) ),
		'filter_aria'        => (string) ( $args['filter_aria'] ?? __( 'Filter list', 'mankai-crm' ) ),
		'category_section'   => (string) ( $args['category_section'] ?? __( 'Category', 'mankai-crm' ) ),
		'hide_shell_filters' => ! empty( $args['hide_shell_filters'] ),
	);
	return mankai_website_cpt_list_with_status_tabs( $ctx );
}
