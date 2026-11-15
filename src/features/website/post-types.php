<?php
/**
 * Marketing website CPTs owned by the CRM (offerings, portfolio, testimonials).
 *
 * Same type names, rewrite slugs, and _mk_* meta keys as Photography Theme.
 * Editors and routes are later prompts. Public look stays in the theme.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether this plugin owns marketing CPT registration.
 *
 * Engine (Photography Theme) sites can return false via
 * `mankai_website_owns_marketing_cpts` so theme editors stay in charge.
 *
 * @return bool
 */
if ( ! function_exists( 'mankai_website_owns_marketing_cpts' ) ) {
	/**
	 * Returns whether this plugin owns marketing CPT registration.
	 *
	 * @return bool
	 */
	function mankai_website_owns_marketing_cpts() {
		$owns = true;
		if ( function_exists( 'apply_filters' ) ) {
			return (bool) apply_filters( 'mankai_website_owns_marketing_cpts', $owns );
		}
		return $owns;
	}
}

/**
 * Legacy theme mode: the live theme still renders offering and portfolio.
 *
 * True on the companion Photography Theme, on any theme declaring
 * `mankai-crm-website` support, and when MANKAI_KEEP_ENGINE_THEME or the
 * `mankai_website_legacy_theme_mode` filter forces it. D14: on every other
 * theme (any-theme mode) the CRM retires both singles — the types stay
 * registered for their data, but not publicly.
 *
 * @return bool
 */
function mankai_website_legacy_theme_mode() {
	if ( defined( 'MANKAI_KEEP_ENGINE_THEME' ) ) {
		$keep = (bool) MANKAI_KEEP_ENGINE_THEME;
	} else {
		$template   = function_exists( 'get_template' ) ? (string) get_template() : (string) get_option( 'template' );
		$stylesheet = function_exists( 'get_stylesheet' ) ? (string) get_stylesheet() : (string) get_option( 'stylesheet' );
		$keep       = false !== strpos( $template, 'mankai-photography' )
			|| false !== strpos( $stylesheet, 'mankai-photography' )
			|| ( function_exists( 'current_theme_supports' ) && current_theme_supports( 'mankai-crm-website' ) );
	}
	return (bool) apply_filters( 'mankai_website_legacy_theme_mode', $keep );
}

/**
 * Public-visibility args for the retired marketing types.
 *
 * Three states, legacy first.
 *
 * Legacy theme mode keeps today's public registration. Builder exposure (D15)
 * publishes the same public surface plus `show_in_nav_menus`, which is what
 * makes the types visible to Elementor Pro's Theme Builder conditions. Not
 * exposed is D14 unchanged: `show_ui` / `show_in_menu` / REST exactly as they
 * are (the MkPortal editors still work on the data) and only the public surface
 * taken away — no single URL, no archive, no nav menus, no search. `WP_Query`
 * with an explicit `post_type` is unaffected in every state, so staff screens
 * and public-query helpers keep working.
 *
 * `has_archive` stays false everywhere (D4 — archives are the theme's).
 *
 * @param string $rewrite_slug Rewrite slug used when the types are public.
 * @return array<string,mixed>
 */
function mankai_website_marketing_visibility_args( $rewrite_slug ) {
	if ( mankai_website_legacy_theme_mode() ) {
		return array(
			'public'              => true,
			'publicly_queryable'  => true,
			'exclude_from_search' => false,
			'show_ui'             => true,
			'show_in_nav_menus'   => false,
			'has_archive'         => false,
			'rewrite'             => array( 'slug' => (string) $rewrite_slug ),
		);
	}
	if ( function_exists( 'mankai_website_builder_exposure_enabled' ) && mankai_website_builder_exposure_enabled() ) {
		return array(
			'public'              => true,
			'publicly_queryable'  => true,
			'exclude_from_search' => false,
			'show_ui'             => true,
			// The load-bearing one: Elementor Pro's Theme Builder only offers a
			// post type that survives get_post_types(['show_in_nav_menus'=>true]).
			'show_in_nav_menus'   => true,
			'has_archive'         => false,
			'rewrite'             => array( 'slug' => (string) $rewrite_slug ),
		);
	}
	return array(
		'public'              => false,
		'publicly_queryable'  => false,
		'exclude_from_search' => true,
		// show_ui defaults to `public`; the MkPortal editors need it on.
		'show_ui'             => true,
		'show_in_nav_menus'   => false,
		'has_archive'         => false,
		'rewrite'             => false,
	);
}

/**
 * Public-visibility args for the `mankai_session_type` taxonomy.
 *
 * Same three-way split as the types it sits on, so term archives never disagree
 * with their posts. Exposed adds `show_in_nav_menus`: Elementor Pro's per-post
 * taxonomy sub-conditions need `public` and `show_in_nav_menus` on a taxonomy
 * before they will offer it as a filter.
 *
 * @param string $rewrite_slug Rewrite slug used when the taxonomy is public.
 * @return array<string,mixed>
 */
function mankai_website_marketing_taxonomy_visibility_args( $rewrite_slug ) {
	if ( mankai_website_legacy_theme_mode() ) {
		return array(
			'public'             => true,
			'publicly_queryable' => true,
			'show_ui'            => true,
			'show_in_nav_menus'  => false,
			'rewrite'            => array( 'slug' => (string) $rewrite_slug ),
		);
	}
	if ( function_exists( 'mankai_website_builder_exposure_enabled' ) && mankai_website_builder_exposure_enabled() ) {
		return array(
			'public'             => true,
			'publicly_queryable' => true,
			'show_ui'            => true,
			'show_in_nav_menus'  => true,
			'rewrite'            => array( 'slug' => (string) $rewrite_slug ),
		);
	}
	return array(
		'public'             => false,
		'publicly_queryable' => false,
		// show_ui defaults to `public`; the MkPortal category managers need it.
		'show_ui'            => true,
		'show_in_nav_menus'  => false,
		'rewrite'            => false,
	);
}

/**
 * Capability check for marketing post meta REST/auth.
 *
 * @return bool
 */
function mankai_website_marketing_meta_auth() {
	return current_user_can( 'edit_posts' );
}

/**
 * Sanitize testimonial quote HTML.
 *
 * @param mixed $meta_value Raw value.
 * @return string
 */
function mankai_website_sanitize_quote_text( $meta_value ) {
	return is_string( $meta_value ) ? wp_kses_post( $meta_value ) : '';
}

/**
 * Most `_mankai_project_facts` rows a portfolio item may carry.
 */
if ( ! defined( 'MANKAI_WEBSITE_PROJECT_FACTS_MAX' ) ) {
	define( 'MANKAI_WEBSITE_PROJECT_FACTS_MAX', 6 );
}

/**
 * Normalise `_mankai_project_facts` into label/value rows.
 *
 * Accepts the stored JSON string or an already-decoded array, so the editor,
 * the dynamic tag and REST all read the same shape. Rows with an empty label
 * and an empty value are dropped; at most MANKAI_WEBSITE_PROJECT_FACTS_MAX survive.
 *
 * @param mixed $value Raw meta value (JSON string or array).
 * @return array<int,array{label:string,value:string}>
 */
function mankai_website_project_facts_rows( $value ) {
	if ( is_string( $value ) ) {
		$value = ( '' === trim( $value ) ) ? array() : json_decode( $value, true );
	}
	if ( ! is_array( $value ) ) {
		return array();
	}

	$rows = array();
	foreach ( $value as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$label = isset( $row['label'] ) && is_scalar( $row['label'] ) ? (string) $row['label'] : '';
		$fact  = isset( $row['value'] ) && is_scalar( $row['value'] ) ? (string) $row['value'] : '';
		if ( function_exists( 'sanitize_text_field' ) ) {
			$label = sanitize_text_field( $label );
			$fact  = sanitize_text_field( $fact );
		}
		if ( '' === $label && '' === $fact ) {
			continue;
		}
		$rows[] = array(
			'label' => $label,
			'value' => $fact,
		);
		if ( count( $rows ) >= MANKAI_WEBSITE_PROJECT_FACTS_MAX ) {
			break;
		}
	}
	return $rows;
}

/**
 * Sanitize `_mankai_project_facts` back to its stored JSON form.
 *
 * @param mixed $value Raw value (JSON string or array).
 * @return string JSON array, or '' when there is nothing to store.
 */
function mankai_website_sanitize_project_facts( $value ) {
	$rows = mankai_website_project_facts_rows( $value );
	if ( empty( $rows ) ) {
		return '';
	}
	$json = wp_json_encode( $rows );
	return is_string( $json ) ? $json : '';
}

/**
 * Clamp testimonial rating to 1–5.
 *
 * @param mixed $value Raw value.
 * @return int
 */
function mankai_website_sanitize_rating( $value ) {
	return max( 1, min( 5, absint( $value ) ) );
}

add_action( 'init', 'mankai_website_register_marketing_cpts', 11 );
add_action( 'init', 'mankai_website_register_marketing_meta', 11 );
add_action( 'init', 'mankai_website_insert_default_session_type_terms', 20 );
add_action( 'wp_loaded', 'mankai_website_register_marketing_cpts', 1 );
add_action( 'wp_loaded', 'mankai_website_remember_marketing_rewrite_slugs', 2 );

/**
 * Post type names this plugin registers for the public catalog.
 *
 * @return array<int,string>
 */
function mankai_website_marketing_post_type_names() {
	return array( 'mankai_session', 'mankai_portfolio', 'mankai_testimonial' );
}

/**
 * Whether another post type already claimed a rewrite slug or the same name.
 *
 * Themes often register `portfolio` / `gallery` / `testimonial`. We must not
 * steal those URLs. Pages at the same path are not a claim — a page at
 * `/gallery/` can sit beside CRM singles at `/gallery/slug/`.
 *
 * @param string $slug Preferred rewrite slug.
 * @return bool
 */
function mankai_website_rewrite_slug_claimed_by_foreign_type( $slug ) {
	$slug    = trim( (string) $slug, '/' );
	$claimed = false;
	if ( '' !== $slug && function_exists( 'get_post_types' ) ) {
		$ours = mankai_website_marketing_post_type_names();
		foreach ( get_post_types( array(), 'objects' ) as $name => $obj ) {
			if ( in_array( (string) $name, $ours, true ) ) {
				continue;
			}
			if ( (string) $name === $slug ) {
				$claimed = true;
				break;
			}
			$rewrite = isset( $obj->rewrite ) ? $obj->rewrite : false;
			if ( ! is_array( $rewrite ) || empty( $rewrite['slug'] ) ) {
				continue;
			}
			if ( $slug === trim( (string) $rewrite['slug'], '/' ) ) {
				$claimed = true;
				break;
			}
		}
	}
	if ( function_exists( 'apply_filters' ) ) {
		return (bool) apply_filters( 'mankai_website_rewrite_slug_claimed_by_foreign_type', $claimed, $slug );
	}
	return $claimed;
}

/**
 * Rewrite slug that does not collide with a theme CPT.
 *
 * @param string $preferred First-choice slug (`session`, `gallery`).
 * @param string $fallback  Prefixed slug when the theme already claimed it.
 * @return string
 */
function mankai_website_marketing_rewrite_slug( $preferred, $fallback ) {
	$preferred = trim( (string) $preferred, '/' );
	$fallback  = trim( (string) $fallback, '/' );
	if ( '' === $preferred ) {
		return $fallback;
	}
	if ( ! mankai_website_rewrite_slug_claimed_by_foreign_type( $preferred ) ) {
		return $preferred;
	}
	return '' !== $fallback ? $fallback : $preferred;
}

/**
 * Register offerings, portfolio, testimonials, and session-type taxonomy.
 *
 * Archives stay with the theme. Types are not offered to theme nav menus.
 * Registration runs after typical theme `init` (priority 10) and again on
 * `wp_loaded` so a late theme `portfolio` / `gallery` CPT keeps its slug.
 */
function mankai_website_register_marketing_cpts() {
	if ( function_exists( 'mankai_website_owns_marketing_cpts' ) && ! mankai_website_owns_marketing_cpts() ) {
		return;
	}

	mankai_website_register_marketing_session_cpt();
	mankai_website_register_marketing_portfolio_cpt();
	mankai_website_register_marketing_testimonial_cpt();
	mankai_website_register_marketing_session_type_taxonomy();
}

/**
 * Registers the Session group post type (mankai_session).
 *
 * @return void
 */
function mankai_website_register_marketing_session_cpt() {
	register_post_type(
		'mankai_session',
		array(
			'labels'            => array(
				'name'               => _x( 'Session groups', 'post type general name', 'mankai-crm' ),
				'singular_name'      => _x( 'Session group', 'post type singular name', 'mankai-crm' ),
				'menu_name'          => __( 'Session groups', 'mankai-crm' ),
				'add_new'            => __( 'Add New', 'mankai-crm' ),
				'add_new_item'       => __( 'Add New Session group', 'mankai-crm' ),
				'edit_item'          => __( 'Edit Session group', 'mankai-crm' ),
				'new_item'           => __( 'New Session group', 'mankai-crm' ),
				'view_item'          => __( 'View Session group', 'mankai-crm' ),
				'search_items'       => __( 'Search Session groups', 'mankai-crm' ),
				'not_found'          => __( 'No session groups found.', 'mankai-crm' ),
				'not_found_in_trash' => __( 'No session groups found in Trash.', 'mankai-crm' ),
				'all_items'          => __( 'All Session groups', 'mankai-crm' ),
			),
			'show_in_rest'      => true,
			'show_in_menu'      => false,
			'show_in_admin_bar' => false,
			'menu_icon'         => 'dashicons-calendar-alt',
			'supports'          => array( 'title', 'editor', 'thumbnail', 'excerpt', 'page-attributes' ),
		) + mankai_website_marketing_visibility_args( mankai_website_marketing_rewrite_slug( 'session', 'mk-session' ) )
	);
}

/**
 * Registers the Gallery (portfolio) post type (mankai_portfolio).
 *
 * @return void
 */
function mankai_website_register_marketing_portfolio_cpt() {
	register_post_type(
		'mankai_portfolio',
		array(
			'labels'            => array(
				'name'               => _x( 'Galleries', 'post type general name', 'mankai-crm' ),
				'singular_name'      => _x( 'Gallery', 'post type singular name', 'mankai-crm' ),
				'menu_name'          => __( 'Galleries', 'mankai-crm' ),
				'add_new'            => __( 'Add New', 'mankai-crm' ),
				'add_new_item'       => __( 'Add New Gallery', 'mankai-crm' ),
				'edit_item'          => __( 'Edit Gallery', 'mankai-crm' ),
				'new_item'           => __( 'New Gallery', 'mankai-crm' ),
				'view_item'          => __( 'View Gallery', 'mankai-crm' ),
				'search_items'       => __( 'Search Galleries', 'mankai-crm' ),
				'not_found'          => __( 'No galleries found.', 'mankai-crm' ),
				'not_found_in_trash' => __( 'No galleries found in Trash.', 'mankai-crm' ),
				'all_items'          => __( 'All Galleries', 'mankai-crm' ),
			),
			'show_in_rest'      => true,
			'show_in_menu'      => false,
			'show_in_admin_bar' => false,
			'menu_icon'         => 'dashicons-format-gallery',
			'supports'          => array( 'title', 'thumbnail' ),
		) + mankai_website_marketing_visibility_args( mankai_website_marketing_rewrite_slug( 'gallery', 'mk-gallery' ) )
	);
}

/**
 * Registers the Testimonial post type (mankai_testimonial).
 *
 * @return void
 */
function mankai_website_register_marketing_testimonial_cpt() {
	register_post_type(
		'mankai_testimonial',
		array(
			'labels'            => array(
				'name'               => _x( 'Testimonials', 'post type general name', 'mankai-crm' ),
				'singular_name'      => _x( 'Testimonial', 'post type singular name', 'mankai-crm' ),
				'menu_name'          => __( 'Testimonials', 'mankai-crm' ),
				'add_new'            => __( 'Add New', 'mankai-crm' ),
				'add_new_item'       => __( 'Add New Testimonial', 'mankai-crm' ),
				'edit_item'          => __( 'Edit Testimonial', 'mankai-crm' ),
				'new_item'           => __( 'New Testimonial', 'mankai-crm' ),
				'view_item'          => __( 'View Testimonial', 'mankai-crm' ),
				'search_items'       => __( 'Search Testimonials', 'mankai-crm' ),
				'not_found'          => __( 'No testimonials found.', 'mankai-crm' ),
				'not_found_in_trash' => __( 'No testimonials found in Trash.', 'mankai-crm' ),
				'all_items'          => __( 'All Testimonials', 'mankai-crm' ),
			),
			'public'            => true,
			'has_archive'       => false,
			'show_in_rest'      => true,
			'show_in_menu'      => false,
			'show_in_nav_menus' => false,
			'show_in_admin_bar' => false,
			'menu_icon'         => 'dashicons-format-quote',
			'supports'          => array( 'title' ),
			'rewrite'           => array(
				'slug' => mankai_website_marketing_rewrite_slug( 'testimonial', 'mk-testimonial' ),
			),
		)
	);
}

/**
 * Registers the Session Type taxonomy (mankai_session_type) on portfolio and session posts.
 *
 * @return void
 */
function mankai_website_register_marketing_session_type_taxonomy() {
	$tax_slug = mankai_website_marketing_rewrite_slug( 'session-type', 'mk-session-type' );
	register_taxonomy(
		'mankai_session_type',
		array( 'mankai_portfolio', 'mankai_session' ),
		array(
			'labels'            => array(
				'name'              => _x( 'Session Types', 'taxonomy general name', 'mankai-crm' ),
				'singular_name'     => _x( 'Session Type', 'taxonomy singular name', 'mankai-crm' ),
				'search_items'      => __( 'Search Session Types', 'mankai-crm' ),
				'all_items'         => __( 'All Session Types', 'mankai-crm' ),
				'parent_item'       => __( 'Parent Session Type', 'mankai-crm' ),
				'parent_item_colon' => __( 'Parent Session Type:', 'mankai-crm' ),
				'edit_item'         => __( 'Edit Session Type', 'mankai-crm' ),
				'update_item'       => __( 'Update Session Type', 'mankai-crm' ),
				'add_new_item'      => __( 'Add New Session Type', 'mankai-crm' ),
				'new_item_name'     => __( 'New Session Type Name', 'mankai-crm' ),
				'menu_name'         => __( 'Session Types', 'mankai-crm' ),
			),
			'hierarchical'      => true,
			'show_admin_column' => true,
			'show_in_rest'      => true,
		) + mankai_website_marketing_taxonomy_visibility_args( $tax_slug )
	);
}

/**
 * Persist rewrite slugs and flush once when a theme CPT forced a fallback.
 *
 * D15 rides the same latch: flipping builder exposure turns `rewrite` from
 * false into a slug array (or back), so the rules must be rebuilt exactly once.
 * The state is one more key in the stored array — a flip makes the arrays
 * differ, the existing flush fires, and no new hook is needed.
 *
 * @return void
 */
function mankai_website_remember_marketing_rewrite_slugs() {
	if ( function_exists( 'mankai_website_owns_marketing_cpts' ) && ! mankai_website_owns_marketing_cpts() ) {
		return;
	}
	if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
		return;
	}
	$slugs  = array(
		'mankai_session'      => mankai_website_marketing_rewrite_slug( 'session', 'mk-session' ),
		'mankai_portfolio'    => mankai_website_marketing_rewrite_slug( 'gallery', 'mk-gallery' ),
		'mankai_testimonial'  => mankai_website_marketing_rewrite_slug( 'testimonial', 'mk-testimonial' ),
		'mankai_session_type' => mankai_website_marketing_rewrite_slug( 'session-type', 'mk-session-type' ),
		// Not a slug: the exposure state, so a flip flushes through this latch.
		'_builder_exposure'   => ( function_exists( 'mankai_website_builder_exposure_enabled' ) && mankai_website_builder_exposure_enabled() ) ? 'on' : 'off',
	);
	$stored = get_option( 'mankai_website_marketing_rewrite_slugs', array() );
	if ( $stored === $slugs ) {
		return;
	}
	update_option( 'mankai_website_marketing_rewrite_slugs', $slugs, false );
	if ( function_exists( 'flush_rewrite_rules' ) ) {
		flush_rewrite_rules( false );
	}
}

/**
 * Register the same _mk_* post meta as Photography Theme.
 */
function mankai_website_register_marketing_meta() {
	mankai_website_register_marketing_session_meta();
	mankai_website_register_marketing_session_story_meta();
	mankai_website_register_marketing_portfolio_meta();
	mankai_website_register_marketing_testimonial_meta();
	mankai_website_register_marketing_testimonial_status_meta();
}

/**
 * Registers the Session group meta: text fields, the package blobs, the featured flag.
 *
 * @return void
 */
function mankai_website_register_marketing_session_meta() {
	$session_strings = array(
		'_mankai_price_from',
		'_mankai_portfolio_tab',
		'_mankai_session_icon',
		'_mankai_session_gallery',
		'_mankai_nudge_cta_eyebrow',
		'_mankai_nudge_cta_heading',
		'_mankai_nudge_cta_label',
		'_mankai_nudge_cta_url',
	);
	foreach ( $session_strings as $key ) {
		register_post_meta(
			'mankai_session',
			$key,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'sanitize_text_field',
				'auth_callback'     => 'mankai_website_marketing_meta_auth',
			)
		);
	}

	register_post_meta(
		'mankai_session',
		'_mankai_packages',
		array(
			'type'          => 'string',
			'single'        => true,
			'show_in_rest'  => true,
			'auth_callback' => 'mankai_website_marketing_meta_auth',
		)
	);
	register_post_meta(
		'mankai_session',
		'_mankai_st_packages',
		array(
			'type'          => 'string',
			'single'        => true,
			'show_in_rest'  => true,
			'auth_callback' => 'mankai_website_marketing_meta_auth',
		)
	);
	register_post_meta(
		'mankai_session',
		'_mankai_featured',
		array(
			'type'         => 'boolean',
			'single'       => true,
			'show_in_rest' => true,
			'default'      => false,
		)
	);
}

/**
 * Registers the Session group meta for the linked gallery, the nudge image and the story.
 *
 * @return void
 */
function mankai_website_register_marketing_session_story_meta() {
	register_post_meta(
		'mankai_session',
		'_mankai_portfolio_gallery_id',
		array(
			'type'              => 'integer',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'absint',
			'auth_callback'     => 'mankai_website_marketing_meta_auth',
		)
	);
	register_post_meta(
		'mankai_session',
		'_mankai_nudge_cta_image',
		array(
			'type'              => 'integer',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'absint',
			'auth_callback'     => 'mankai_website_marketing_meta_auth',
		)
	);
	register_post_meta(
		'mankai_session',
		'_mankai_session_story',
		array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'wp_kses_post',
			'auth_callback'     => 'mankai_website_marketing_meta_auth',
		)
	);
	register_post_meta(
		'mankai_session',
		'_mankai_story_label',
		array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'sanitize_text_field',
			'auth_callback'     => 'mankai_website_marketing_meta_auth',
		)
	);
}

/**
 * Registers the Gallery (portfolio) meta: text fields, the call to action image, the description and the project facts.
 *
 * @return void
 */
function mankai_website_register_marketing_portfolio_meta() {
	$portfolio_fields = array(
		'_mankai_gallery_images',
		'_mankai_gallery_layout',
		'_mankai_gallery_cta_text',
		'_mankai_gallery_cta_url',
		'_mankai_gallery_cta_heading',
		'_mankai_gallery_cta_eyebrow',
		'_mankai_gallery_heading',
	);
	foreach ( $portfolio_fields as $key ) {
		register_post_meta(
			'mankai_portfolio',
			$key,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'sanitize_text_field',
				'auth_callback'     => 'mankai_website_marketing_meta_auth',
			)
		);
	}
	register_post_meta(
		'mankai_portfolio',
		'_mankai_gallery_cta_image',
		array(
			'type'              => 'integer',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'absint',
			'auth_callback'     => 'mankai_website_marketing_meta_auth',
		)
	);

	// Body HTML, not a text field: portfolio.php has always persisted it through
	// wp_kses_post, so a REST or update_post_meta() write — exactly the path a
	// builder's own field UI takes — must not strip the markup the editor keeps.
	register_post_meta(
		'mankai_portfolio',
		'_mankai_gallery_description',
		array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'wp_kses_post',
			'auth_callback'     => 'mankai_website_marketing_meta_auth',
		)
	);
	// D15: up to six {label, value} rows, stored as JSON.
	register_post_meta(
		'mankai_portfolio',
		'_mankai_project_facts',
		array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'mankai_website_sanitize_project_facts',
			'auth_callback'     => 'mankai_website_marketing_meta_auth',
		)
	);
}

/**
 * Registers the Testimonial meta for the client, the quote, the photo and the rating.
 *
 * @return void
 */
function mankai_website_register_marketing_testimonial_meta() {
	foreach ( array( '_mankai_client_name', '_mankai_subtitle', '_mankai_source' ) as $key ) {
		register_post_meta(
			'mankai_testimonial',
			$key,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'sanitize_text_field',
				'auth_callback'     => 'mankai_website_marketing_meta_auth',
			)
		);
	}
	register_post_meta(
		'mankai_testimonial',
		'_mankai_quote_text',
		array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'mankai_website_sanitize_quote_text',
			'auth_callback'     => 'mankai_website_marketing_meta_auth',
		)
	);
	register_post_meta(
		'mankai_testimonial',
		'_mankai_client_photo',
		array(
			'type'              => 'integer',
			'single'            => true,
			'show_in_rest'      => true,
			'default'           => 0,
			'sanitize_callback' => 'absint',
			'auth_callback'     => 'mankai_website_marketing_meta_auth',
		)
	);
	register_post_meta(
		'mankai_testimonial',
		'_mankai_rating',
		array(
			'type'              => 'integer',
			'single'            => true,
			'show_in_rest'      => true,
			'default'           => 5,
			'sanitize_callback' => 'mankai_website_sanitize_rating',
			'auth_callback'     => 'mankai_website_marketing_meta_auth',
		)
	);
}

/**
 * Registers the Testimonial meta for the featured flag, the linked client and session, and the incentive.
 *
 * @return void
 */
function mankai_website_register_marketing_testimonial_status_meta() {
	register_post_meta(
		'mankai_testimonial',
		'_mankai_featured',
		array(
			'type'              => 'boolean',
			'single'            => true,
			'show_in_rest'      => true,
			'default'           => false,
			'sanitize_callback' => 'rest_sanitize_boolean',
			'auth_callback'     => 'mankai_website_marketing_meta_auth',
		)
	);
	register_post_meta(
		'mankai_testimonial',
		'_mankai_client_user_id',
		array(
			'type'              => 'integer',
			'single'            => true,
			'show_in_rest'      => true,
			'default'           => 0,
			'sanitize_callback' => 'absint',
			'auth_callback'     => 'mankai_website_marketing_meta_auth',
		)
	);
	register_post_meta(
		'mankai_testimonial',
		'_mankai_session_id',
		array(
			'type'              => 'integer',
			'single'            => true,
			'show_in_rest'      => true,
			'default'           => 0,
			'sanitize_callback' => 'absint',
			'auth_callback'     => 'mankai_website_marketing_meta_auth',
		)
	);
	register_post_meta(
		'mankai_testimonial',
		'_mankai_incentivized',
		array(
			'type'              => 'boolean',
			'single'            => true,
			'show_in_rest'      => true,
			'default'           => false,
			'sanitize_callback' => 'rest_sanitize_boolean',
			'auth_callback'     => 'mankai_website_marketing_meta_auth',
		)
	);
	register_post_meta(
		'mankai_testimonial',
		'_mankai_incentive_grant',
		array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'sanitize_text_field',
			'auth_callback'     => 'mankai_website_marketing_meta_auth',
		)
	);
}

/**
 * Seed Seasonal / Full Sessions once (same names as the theme).
 */
function mankai_website_insert_default_session_type_terms() {
	if ( ! function_exists( 'term_exists' ) || ! function_exists( 'wp_insert_term' ) ) {
		return;
	}
	if ( ! taxonomy_exists( 'mankai_session_type' ) ) {
		return;
	}
	foreach ( array( 'Seasonal', 'Full Sessions' ) as $term ) {
		if ( ! term_exists( $term, 'mankai_session_type' ) ) {
			wp_insert_term( $term, 'mankai_session_type' );
		}
	}
}
