<?php
/**
 * Front-end preview mode for the MkPortal Offering/Portfolio editors.
 *
 * D15 follow-up (owner live review, 2026-09-16). The editor's canvas iframes
 * the real front-end page (see `offerings.php` / `portfolio.php`). This file
 * is what makes that iframe show the studio's UNSAVED edits and hide the
 * chrome that has no place inside an editor preview:
 *
 * - A request for the real permalink plus `?mk_preview=1&mk_preview_nonce=…`
 *   is honoured only when the nonce is valid, the request is a singular of
 *   `mankai_session`/`mankai_portfolio`, the post has a public surface
 *   (legacy companion theme **or** D15 builder exposure), and the current
 *   user can edit that specific post — see
 *   `mankai_website_builder_preview_active_post_id()`.
 * - In that mode: no admin bar, the conversations chat widget suppressed, and
 *   body class `mk-builder-preview`. Nothing else about the page changes —
 *   the real theme/Elementor template renders exactly as it would live.
 * - The editor POSTs its current (unsaved) field values to
 *   `wp_ajax_mankai_website_builder_preview_state`, which sanitizes them through
 *   the SAME functions the real save path uses and stores them in a
 *   short-lived transient keyed by post + user. Nothing is written to the
 *   post itself — Save is still the only thing that persists.
 * - While preview mode is active, `get_post_metadata` / `the_title` /
 *   `get_the_excerpt` / `post_thumbnail_id` are short-circuited for that one
 *   post so the page reflects the transient instead of the database.
 * - Title, excerpt and story are overridden as plain values. Themes (and
 *   Elementor tags) routinely run `esc_html()` on them, so wrapping the
 *   override in a `<span data-mk-live>` used to print the markup as literal
 *   text. The editor still posts title changes over `postMessage`; the
 *   preview script updates the page `h1` in place. Everything else,
 *   including excerpt/story/images, updates on the quiet iframe refresh.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How long an unsaved-preview snapshot survives without another edit. */
if ( ! defined( 'MANKAI_WEBSITE_BUILDER_PREVIEW_TTL' ) ) {
	define( 'MANKAI_WEBSITE_BUILDER_PREVIEW_TTL', 900 ); // 15 minutes. A literal, not MINUTE_IN_SECONDS, so this file stays loadable without WordPress.
}

/**
 * Post types preview mode may activate on.
 *
 * @return array<int,string>
 */
function mankai_website_builder_preview_post_types() {
	return array( 'mankai_session', 'mankai_portfolio' );
}

/**
 * Nonce action tying a preview link to one specific post.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function mankai_website_builder_preview_nonce_action( $post_id ) {
	return 'mankai_website_builder_preview_' . absint( $post_id );
}

/**
 * Whether this install actually renders a public session-group / portfolio page.
 *
 * Same two-way stand-down as the D14 redirects: the companion theme paints
 * the single itself, and builder exposure lets Elementor (or another
 * consumer) paint it. With neither, the URL 301s and there is nothing to
 * iframe.
 *
 * @return bool
 */
function mankai_website_builder_preview_surface_available() {
	if ( function_exists( 'mankai_website_legacy_theme_mode' ) && mankai_website_legacy_theme_mode() ) {
		return true;
	}
	return function_exists( 'mankai_website_builder_exposure_enabled' ) && mankai_website_builder_exposure_enabled();
}

/**
 * Whether the current user may preview this specific post at all.
 *
 * Same three gates as the rest of the preview stack: a supported type, a
 * public surface (legacy theme or builder exposure), and edit capability
 * for this exact post (not a blanket "edit_posts").
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function mankai_website_builder_preview_capable( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return false;
	}
	if ( ! in_array( get_post_type( $post_id ), mankai_website_builder_preview_post_types(), true ) ) {
		return false;
	}
	if ( ! mankai_website_builder_preview_surface_available() ) {
		return false;
	}
	return current_user_can( 'edit_post', $post_id );
}

/**
 * The editor's preview iframe URL: the real permalink, plus the query args
 * that unlock preview mode for this user on this post.
 *
 * `preview=true` is WordPress's own draft-visibility switch, so an
 * unpublished session group still loads for the editor who can edit it.
 *
 * @param int $post_id Post ID.
 * @return string URL, or '' when preview is not available for this post/user.
 */
function mankai_website_builder_preview_url( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id || ! mankai_website_builder_preview_capable( $post_id ) ) {
		return '';
	}
	$permalink = get_permalink( $post_id );
	if ( ! $permalink ) {
		return '';
	}
	return add_query_arg(
		array(
			'mk_preview'       => '1',
			'mk_preview_nonce' => wp_create_nonce( mankai_website_builder_preview_nonce_action( $post_id ) ),
			'preview'          => 'true',
		),
		$permalink
	);
}

/**
 * Resolve preview mode for the CURRENT front-end request. Every gate must
 * pass: the query var, a singular of the two types, a nonce tied to THIS
 * post, and `mankai_website_builder_preview_capable()`.
 *
 * @return int Post ID, or 0 when preview mode is not active this request.
 */
function mankai_website_builder_preview_resolve_active_post_id() {
	if ( ! isset( $_GET['mk_preview'] ) || '1' !== $_GET['mk_preview'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce itself is verified below; this is just the mode switch.
		return 0;
	}
	if ( ! function_exists( 'is_singular' ) || ! is_singular( mankai_website_builder_preview_post_types() ) ) {
		return 0;
	}
	$candidate = (int) get_queried_object_id();
	if ( $candidate < 1 ) {
		return 0;
	}
	$nonce = isset( $_GET['mk_preview_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['mk_preview_nonce'] ) ) : '';
	if ( '' === $nonce || ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( $nonce, mankai_website_builder_preview_nonce_action( $candidate ) ) ) {
		return 0;
	}
	if ( ! mankai_website_builder_preview_capable( $candidate ) ) {
		return 0;
	}
	return $candidate;
}

/**
 * Memoised per request. `mankai_website_builder_preview_reset()` clears it (tests,
 * and mirrors the reset pattern `builder-exposure.php` already uses).
 *
 * @return int
 */
function mankai_website_builder_preview_active_post_id() {
	if ( ! isset( $GLOBALS['mankai_website_builder_preview_post_id_cache'] ) ) {
		$GLOBALS['mankai_website_builder_preview_post_id_cache'] = mankai_website_builder_preview_resolve_active_post_id();
	}
	return (int) $GLOBALS['mankai_website_builder_preview_post_id_cache'];
}

/**
 * Returns whether a builder preview is active for this request.
 *
 * @return bool
 */
function mankai_website_builder_preview_active() {
	return mankai_website_builder_preview_active_post_id() > 0;
}

/**
 * Drop the per-request memo. Tests use it between cases.
 *
 * @return void
 */
function mankai_website_builder_preview_reset() {
	unset( $GLOBALS['mankai_website_builder_preview_post_id_cache'] );
}

/**
 * Transient key for one post + one viewer's unsaved preview snapshot.
 *
 * @param int $post_id Post ID.
 * @param int $user_id User ID.
 * @return string
 */
function mankai_website_builder_preview_state_key( $post_id, $user_id ) {
	return 'mankai_bp_' . absint( $post_id ) . '_' . absint( $user_id );
}

/**
 * Read a viewer's unsaved snapshot for a post.
 *
 * @param int $post_id Post ID.
 * @param int $user_id Optional. Defaults to the current user.
 * @return array<string,mixed>
 */
function mankai_website_builder_preview_get_state( $post_id, $user_id = 0 ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return array();
	}
	$user_id = $user_id ? absint( $user_id ) : ( function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0 );
	if ( ! $user_id ) {
		return array();
	}
	$key = mankai_website_builder_preview_state_key( $post_id, $user_id );

	// The `mankai_website_pre_builder_preview_state` filter may give the snapshot in place of the transient (test
	// suite only: MANKAI_PHPUNIT_SEAMS; the shared test process can't say which get_transient() stub wins).
	$pre = defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_website_pre_builder_preview_state', null, $key ) : null;
	if ( null !== $pre ) {
		return is_array( $pre ) ? $pre : array();
	}

	if ( ! function_exists( 'get_transient' ) ) {
		return array();
	}
	$state = get_transient( $key );
	return is_array( $state ) ? $state : array();
}

/**
 * Store a viewer's unsaved snapshot for a post.
 *
 * @param int                 $post_id Post ID.
 * @param int                 $user_id User ID.
 * @param array<string,mixed> $clean   Already-sanitized state.
 * @return bool
 */
function mankai_website_builder_preview_set_state( $post_id, $user_id, array $clean ) {
	$post_id = absint( $post_id );
	$user_id = absint( $user_id );
	if ( ! $post_id || ! $user_id ) {
		return false;
	}
	$key = mankai_website_builder_preview_state_key( $post_id, $user_id );

	// The `mankai_website_pre_set_builder_preview_state` filter may keep the snapshot in place of the transient
	// (test suite only: MANKAI_PHPUNIT_SEAMS; see mankai_website_builder_preview_get_state()).
	if ( null !== ( defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_website_pre_set_builder_preview_state', null, $key, $clean ) : null ) ) {
		return true;
	}

	if ( ! function_exists( 'set_transient' ) ) {
		return false;
	}
	return set_transient( $key, $clean, MANKAI_WEBSITE_BUILDER_PREVIEW_TTL );
}

/**
 * Sanitize a posted form snapshot into preview-state shape.
 *
 * Deliberately reads the SAME `$_POST` keys, and runs them through the SAME
 * sanitisers, as `mankai_website_persist_offering_meta()` /
 * `mankai_website_persist_portfolio_meta()` — the editor posts its whole
 * form (`new FormData(form)`), unchanged, to this endpoint too. `$raw` must
 * already be `wp_unslash()`d.
 *
 * @param string              $post_type `mankai_session` or `mankai_portfolio`.
 * @param array<string,mixed> $raw       Unslashed posted values.
 * @return array<string,mixed>
 */
function mankai_website_builder_preview_sanitize_state( $post_type, array $raw ) {
	$clean = array();

	if ( isset( $raw['post_title'] ) ) {
		$clean['title'] = sanitize_text_field( (string) $raw['post_title'] );
	}
	if ( isset( $raw['post_excerpt'] ) ) {
		$clean['excerpt'] = sanitize_textarea_field( (string) $raw['post_excerpt'] );
	}
	if ( isset( $raw['post_content'] ) ) {
		$clean['content'] = wp_kses_post( (string) $raw['post_content'] );
	}
	if ( isset( $raw['_thumbnail_id'] ) ) {
		$clean['featured_image_id'] = absint( $raw['_thumbnail_id'] );
	}

	if ( 'mankai_session' === $post_type ) {
		if ( isset( $raw['_mankai_price_from'] ) ) {
			$clean['price_from'] = function_exists( 'mankai_website_session_format_price_from' )
				? mankai_website_session_format_price_from( sanitize_text_field( (string) $raw['_mankai_price_from'] ) )
				: sanitize_text_field( (string) $raw['_mankai_price_from'] );
		}
		if ( isset( $raw['_mankai_story_label'] ) ) {
			$clean['story_label'] = sanitize_text_field( (string) $raw['_mankai_story_label'] );
		}
		if ( isset( $raw['_mankai_session_story'] ) ) {
			$clean['story'] = wp_kses_post( (string) $raw['_mankai_session_story'] );
		}
		if ( isset( $raw['_mankai_session_gallery'] ) ) {
			$ids                  = array_filter( array_map( 'absint', explode( ',', sanitize_text_field( (string) $raw['_mankai_session_gallery'] ) ) ) );
			$clean['gallery_ids'] = implode( ',', $ids );
		}
		if ( isset( $raw['_mankai_portfolio_gallery_id'] ) ) {
			$gid                   = absint( $raw['_mankai_portfolio_gallery_id'] );
			$clean['portfolio_id'] = ( $gid && 'mankai_portfolio' === get_post_type( $gid ) ) ? $gid : 0;
		}
		if ( isset( $raw['_mankai_st_packages'] ) && is_array( $raw['_mankai_st_packages'] ) ) {
			$clean['packages'] = function_exists( 'mankai_website_sanitize_st_package_rows' )
				? mankai_website_sanitize_st_package_rows( $raw['_mankai_st_packages'] )
				: array();
		}
	} elseif ( 'mankai_portfolio' === $post_type ) {
		if ( isset( $raw['_mankai_gallery_images'] ) ) {
			$ids                  = array_filter( array_map( 'absint', explode( ',', sanitize_text_field( (string) $raw['_mankai_gallery_images'] ) ) ) );
			$clean['gallery_ids'] = implode( ',', $ids );
		}
		if ( isset( $raw['_mankai_gallery_description'] ) ) {
			$clean['portfolio_description'] = wp_kses_post( (string) $raw['_mankai_gallery_description'] );
		}
		if ( isset( $raw['_mankai_gallery_layout'] ) ) {
			$layout                  = sanitize_text_field( (string) $raw['_mankai_gallery_layout'] );
			$clean['gallery_layout'] = in_array( $layout, array( 'masonry', 'grid' ), true ) ? $layout : 'masonry';
		}
		if ( isset( $raw['_mankai_gallery_cta_eyebrow'] ) ) {
			$clean['cta_eyebrow'] = sanitize_text_field( (string) $raw['_mankai_gallery_cta_eyebrow'] );
		}
		if ( isset( $raw['_mankai_gallery_cta_heading'] ) ) {
			$clean['cta_heading'] = sanitize_text_field( (string) $raw['_mankai_gallery_cta_heading'] );
		}
		if ( isset( $raw['_mankai_gallery_cta_text'] ) ) {
			$clean['cta_text'] = sanitize_text_field( (string) $raw['_mankai_gallery_cta_text'] );
		}
		if ( isset( $raw['_mankai_gallery_cta_url'] ) ) {
			$clean['cta_url'] = esc_url_raw( (string) $raw['_mankai_gallery_cta_url'] );
		}
		if ( isset( $raw['_mankai_gallery_cta_image'] ) ) {
			$clean['cta_image_id'] = absint( $raw['_mankai_gallery_cta_image'] );
		}
		if ( isset( $raw['_mankai_project_facts'] ) && is_array( $raw['_mankai_project_facts'] ) ) {
			$clean['project_facts'] = function_exists( 'mankai_website_sanitize_project_facts' )
				? mankai_website_sanitize_project_facts( $raw['_mankai_project_facts'] )
				: '';
		}
	}

	return $clean;
}

/**
 * Admin-ajax: save one viewer's unsaved snapshot for one post.
 *
 * Reuses the EXISTING per-editor save nonce (`mankai_website_offering_save` /
 * `mankai_website_portfolio_save`) rather than minting a third one — the editor
 * form already carries it, so a plain `new FormData(form)` POST here needs no
 * extra hidden field.
 */
function mankai_website_builder_preview_ajax_save_state() {
	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
	if ( ! $post_id ) {
		wp_send_json_error( array( 'message' => __( 'Missing page.', 'mankai-crm' ) ), 400 );
		return;
	}

	$post_type = get_post_type( $post_id );
	if ( 'mankai_session' === $post_type ) {
		$nonce_field  = 'cp_website_offering_nonce';
		$nonce_action = 'mankai_website_offering_save';
	} elseif ( 'mankai_portfolio' === $post_type ) {
		$nonce_field  = 'cp_website_portfolio_nonce';
		$nonce_action = 'mankai_website_portfolio_save';
	} else {
		wp_send_json_error( array( 'message' => __( 'Unsupported page type.', 'mankai-crm' ) ), 400 );
		return;
	}

	$nonce = isset( $_POST[ $nonce_field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $nonce_field ] ) ) : '';
	if ( '' === $nonce || ! wp_verify_nonce( $nonce, $nonce_action ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'mankai-crm' ) ), 403 );
		return;
	}

	if ( ! mankai_website_builder_preview_capable( $post_id ) ) {
		wp_send_json_error( array( 'message' => __( 'You cannot preview this page.', 'mankai-crm' ) ), 403 );
		return;
	}

	$user_id = get_current_user_id();
	if ( ! $user_id ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'mankai-crm' ) ), 403 );
		return;
	}

	$kinds = array(
		'html' => array( 'post_content', '_mankai_session_story', '_mankai_gallery_description' ),
		'url'  => array( '_mankai_nudge_cta_url', '_mankai_gallery_cta_url' ),
	);
	mankai_website_builder_preview_store_state( $post_id, $user_id, mankai_request_post_all( $kinds ) );

	wp_send_json_success( array( 'saved' => true ) );
}

/**
 * Stores one viewer's unsaved snapshot of a post for its preview frame: the values the editor's form holds, cleaned
 * for the post's type. The caller has checked who may preview the post. The item itself is never written.
 *
 * Shared by the admin-ajax action above and the `website-editors` resource's `preview_state` operation.
 *
 * @param int                 $post_id The previewed post.
 * @param int                 $user_id The viewer.
 * @param array<string,mixed> $raw     The form's fields, not slashed.
 * @return void
 */
function mankai_website_builder_preview_store_state( $post_id, $user_id, array $raw ) {
	$clean = mankai_website_builder_preview_sanitize_state( get_post_type( $post_id ), $raw );
	mankai_website_builder_preview_set_state( $post_id, $user_id, $clean );
}
add_action( 'wp_ajax_mankai_website_builder_preview_state', 'mankai_website_builder_preview_ajax_save_state' );

/**
 * Meta key => preview-state key, for the `get_post_metadata` short-circuit.
 * `_mankai_session_story` is handled separately as a plain HTML override;
 * everything here is override-only ("quiet refresh" territory).
 *
 * @return array<string,string>
 */
function mankai_website_builder_preview_meta_map() {
	return array(
		'_mankai_price_from'           => 'price_from',
		'_mankai_story_label'          => 'story_label',
		'_mankai_session_gallery'      => 'gallery_ids',
		'_mankai_gallery_images'       => 'gallery_ids',
		'_mankai_st_packages'          => 'packages',
		'_mankai_portfolio_gallery_id' => 'portfolio_id',
		'_mankai_project_facts'        => 'project_facts',
		'_mankai_gallery_description'  => 'portfolio_description',
		'_mankai_gallery_layout'       => 'gallery_layout',
		'_mankai_gallery_cta_eyebrow'  => 'cta_eyebrow',
		'_mankai_gallery_cta_heading'  => 'cta_heading',
		'_mankai_gallery_cta_text'     => 'cta_text',
		'_mankai_gallery_cta_url'      => 'cta_url',
		'_mankai_gallery_cta_image'    => 'cta_image_id',
	);
}

/**
 * Shape a preview-state value back into what a raw (unfiltered) `get_post_meta()`
 * call would have returned, so every consumer — Mankai's own or a studio's
 * dynamic tag — sees the same type it always sees.
 *
 * @param string $meta_key Meta key being overridden.
 * @param mixed  $value    Preview-state value.
 * @return string
 */
function mankai_website_builder_preview_shape_meta_override( $meta_key, $value ) {
	if ( '_mankai_st_packages' === $meta_key ) {
		// Stored (and read back) as a PHP serialize() string - see
		// session-packages.php. Never json_encode this one.
		return serialize( is_array( $value ) ? $value : array() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- matches the real column shape this key is stored in.
	}
	if ( '_mankai_portfolio_gallery_id' === $meta_key || '_mankai_gallery_cta_image' === $meta_key ) {
		return (string) absint( $value );
	}
	return (string) $value;
}

/**
 * `get_post_metadata` short-circuit for the previewed post.
 *
 * @param mixed  $value     Existing filtered value (always null this early).
 * @param int    $object_id Post ID being read.
 * @param string $meta_key  Meta key.
 * @param bool   $single    Whether a single value was requested.
 * @return mixed
 */
function mankai_website_builder_preview_filter_meta( $value, $object_id, $meta_key, $single ) {
	$preview_id = mankai_website_builder_preview_active_post_id();
	if ( ! $preview_id || (int) $object_id !== $preview_id ) {
		return $value;
	}

	$state = mankai_website_builder_preview_get_state( $preview_id );

	if ( '_mankai_session_story' === $meta_key ) {
		if ( ! array_key_exists( 'story', $state ) ) {
			return $value;
		}
		$html = wp_kses_post( (string) $state['story'] );
		return $single ? $html : array( $html );
	}

	$map = mankai_website_builder_preview_meta_map();
	if ( ! isset( $map[ $meta_key ] ) || ! array_key_exists( $map[ $meta_key ], $state ) ) {
		return $value;
	}

	$override = mankai_website_builder_preview_shape_meta_override( $meta_key, $state[ $map[ $meta_key ] ] );
	return $single ? $override : array( $override );
}

/**
 * `post_thumbnail_id` filter for the previewed post's featured image.
 *
 * @param int|false        $thumbnail_id Existing thumbnail ID.
 * @param int|WP_Post|null $post         Post.
 * @return int|false
 */
function mankai_website_builder_preview_filter_thumbnail_id( $thumbnail_id, $post ) {
	$preview_id = mankai_website_builder_preview_active_post_id();
	$pid        = ( $post instanceof WP_Post ) ? (int) $post->ID : absint( $post );
	if ( ! $preview_id || $pid !== $preview_id ) {
		return $thumbnail_id;
	}
	$state = mankai_website_builder_preview_get_state( $preview_id );
	if ( ! array_key_exists( 'featured_image_id', $state ) ) {
		return $thumbnail_id;
	}
	$override = absint( $state['featured_image_id'] );
	return $override > 0 ? $override : false;
}

/**
 * `the_title` filter: override only, no markup. Themes escape this.
 *
 * @param string $title   Title.
 * @param int    $post_id Post ID.
 * @return string
 */
function mankai_website_builder_preview_filter_title( $title, $post_id = 0 ) {
	$preview_id = mankai_website_builder_preview_active_post_id();
	if ( ! $preview_id || (int) $post_id !== $preview_id ) {
		return $title;
	}
	if ( ! function_exists( 'in_the_loop' ) || ! in_the_loop() || ! is_main_query() ) {
		return $title;
	}
	$state = mankai_website_builder_preview_get_state( $preview_id );
	$value = array_key_exists( 'title', $state ) ? (string) $state['title'] : $title;
	if ( '' === trim( $value ) ) {
		$value = $title;
	}
	return wp_kses_post( $value );
}

/**
 * `get_the_excerpt` filter: override only, no markup.
 *
 * @param string       $excerpt Excerpt.
 * @param WP_Post|null $post    Post.
 * @return string
 */
function mankai_website_builder_preview_filter_excerpt( $excerpt, $post = null ) {
	$preview_id = mankai_website_builder_preview_active_post_id();
	$pid        = ( $post instanceof WP_Post ) ? (int) $post->ID : (int) get_the_ID();
	if ( ! $preview_id || $pid !== $preview_id ) {
		return $excerpt;
	}
	if ( ! function_exists( 'in_the_loop' ) || ! in_the_loop() || ! is_main_query() ) {
		return $excerpt;
	}
	$state = mankai_website_builder_preview_get_state( $preview_id );
	if ( ! array_key_exists( 'excerpt', $state ) ) {
		return $excerpt;
	}
	// Escaped on the way out like the body (the_content filter below): the excerpt is printed as the filter returns it.
	return wp_kses_post( (string) $state['excerpt'] );
}

/**
 * `the_content` filter: override the body with the unsaved snapshot.
 *
 * Priority 8, before the D15 empty-state sentence (9). Unclaimed Elementor
 * singles still print that sentence — this only swaps content when the
 * editor actually posted `post_content`, which a theme template (or a
 * claimed builder template) will then render as the real page.
 *
 * @param string $content Post content.
 * @return string
 */
function mankai_website_builder_preview_filter_content( $content ) {
	$preview_id = mankai_website_builder_preview_active_post_id();
	if ( ! $preview_id ) {
		return $content;
	}
	$pid = function_exists( 'get_the_ID' ) ? (int) get_the_ID() : 0;
	if ( $pid !== $preview_id ) {
		return $content;
	}
	if ( ! function_exists( 'in_the_loop' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	$state = mankai_website_builder_preview_get_state( $preview_id );
	if ( ! array_key_exists( 'content', $state ) ) {
		return $content;
	}
	return wp_kses_post( (string) $state['content'] );
}

/**
 * Append the preview body class.
 *
 * @param array<int,string> $classes Body classes.
 * @return array<int,string>
 */
function mankai_website_builder_preview_body_class( $classes ) {
	$classes[] = 'mk-builder-preview';
	return $classes;
}

/**
 * Enqueue the tiny postMessage listener that updates the live-text markers.
 * Public-side only, and only on the one previewed request.
 */
function mankai_website_builder_preview_enqueue_script() {
	if ( ! function_exists( 'wp_enqueue_script' ) ) {
		return;
	}
	$rel      = 'assets/js/builder-preview.js';
	$base     = defined( 'MANKAI_PORTAL_FILE' ) ? MANKAI_PORTAL_FILE : '';
	$url_base = defined( 'MANKAI_PORTAL_URL' ) ? MANKAI_PORTAL_URL : ( ( $base && function_exists( 'plugins_url' ) ) ? plugins_url( '/', $base ) : '' );
	if ( '' === $url_base ) {
		return;
	}
	$ver = function_exists( 'mankai_portal_get_asset_version' )
		? mankai_portal_get_asset_version( $rel, defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '' )
		: ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : false );
	wp_enqueue_script(
		'mankai-builder-preview',
		trailingslashit( $url_base ) . $rel,
		array(),
		$ver,
		true
	);
}

/**
 * Turn preview mode on for this request: strip the chrome that has no place
 * in an editor preview, and wire the DB overrides. Runs at `template_redirect`
 * priority 0 so `show_admin_bar` is filtered well before anything renders.
 */
function mankai_website_builder_preview_maybe_activate() {
	if ( ! mankai_website_builder_preview_active() ) {
		return;
	}

	add_filter( 'show_admin_bar', '__return_false' );
	add_filter( 'body_class', 'mankai_website_builder_preview_body_class' );
	// mankai_conv_widget_should_render() ends in this exact filter - see
	// src/features/conversations/widget.php. No conversations file touched.
	add_filter( 'mankai_conv_widget_should_render', '__return_false' );

	add_filter( 'the_title', 'mankai_website_builder_preview_filter_title', 10, 2 );
	add_filter( 'get_the_excerpt', 'mankai_website_builder_preview_filter_excerpt', 10, 2 );
	add_filter( 'the_content', 'mankai_website_builder_preview_filter_content', 8 );
	add_filter( 'get_post_metadata', 'mankai_website_builder_preview_filter_meta', 10, 4 );
	add_filter( 'post_thumbnail_id', 'mankai_website_builder_preview_filter_thumbnail_id', 10, 2 );

	add_action( 'wp_enqueue_scripts', 'mankai_website_builder_preview_enqueue_script' );
	add_action( 'wp_head', 'mankai_website_builder_preview_print_chrome_css', 1 );
}

/**
 * Kill leftover admin-bar spacing so the iframe shows the page, not a
 * WordPress toolbar gap. `show_admin_bar` is already false; this covers
 * themes that still print the margin.
 */
function mankai_website_builder_preview_print_chrome_css() {
	$css = 'html{margin-top:0!important;}'
		. '#wpadminbar{display:none!important;}'
		. 'html.wp-toolbar,body.admin-bar{padding-top:0!important;margin-top:0!important;}'
		. 'body.mk-builder-preview .mk-single-gallery{columns:3!important;column-count:3!important;}'
		. 'body.mk-builder-preview .mk-single-gallery--grid{display:grid!important;columns:auto!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;}';
	echo mankai_portal_inline_style_markup( 'mankai-builder-preview-chrome', $css ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the style element WordPress builds from the fixed CSS above.
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'template_redirect', 'mankai_website_builder_preview_maybe_activate', 0 );
}
