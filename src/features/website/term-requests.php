<?php
/**
 * The category screens' writes (blog, portfolio and session group categories): save (add or edit) and delete a
 * term. The admin-post handlers read and check the request (nonce, route, taxonomy, permission) and then save
 * through mankai_website_save_term() / mankai_website_delete_term(), which the browser-drawn category screens call
 * too (src/app/resources/website-lists-terms.php), so the two share every rule after the request is read.
 *
 * Loaded from blog.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Save one term: add it (no id) or change it, with its hero image when the screen has one.
 *
 * @param string              $taxonomy The taxonomy (checked by the caller).
 * @param array<string,mixed> $term     {
 *     The term as the form sends it, already sanitized.
 *
 *     @type int      $id          The term (0 to add one).
 *     @type string   $name        Its name (required).
 *     @type string   $slug        Its slug ('' to keep it, or to make one from the name).
 *     @type string   $description Its description.
 *     @type int      $parent      Its parent (hierarchical taxonomies only; below 1 is none).
 *     @type int|null $hero        Its hero image id, or null when the form has no hero field.
 * }
 * @return array{code:string,term_id:int} `code`: '' saved, `empty_name`, `not_found` (no such term), `invalid_term`
 *                                        (the term found is another), `invalid_parent` (the parent is not a term of this
 *                                        taxonomy), or `failed` (WordPress refused the save).
 */
function mankai_website_save_term( $taxonomy, array $term ) {
	$term_id = (int) ( $term['id'] ?? 0 );
	$name    = (string) ( $term['name'] ?? '' );
	if ( '' === $name ) {
		return array(
			'code'    => 'empty_name',
			'term_id' => $term_id,
		);
	}
	$args = array( 'description' => (string) ( $term['description'] ?? '' ) );
	if ( '' !== (string) ( $term['slug'] ?? '' ) ) {
		$args['slug'] = (string) $term['slug'];
	}
	if ( is_taxonomy_hierarchical( $taxonomy ) ) {
		$parent = max( 0, (int) ( $term['parent'] ?? 0 ) );
		if ( $parent && ! ( get_term( $parent, $taxonomy ) instanceof WP_Term ) ) {
			return array(
				'code'    => 'invalid_parent',
				'term_id' => $term_id,
			);
		}
		$args['parent'] = $parent;
	}
	if ( $term_id > 0 ) {
		$existing = get_term( $term_id, $taxonomy );
		if ( ! $existing || is_wp_error( $existing ) ) {
			return array(
				'code'    => 'not_found',
				'term_id' => $term_id,
			);
		}
		if ( (int) $existing->term_id !== $term_id ) {
			return array(
				'code'    => 'invalid_term',
				'term_id' => $term_id,
			);
		}
		$result = wp_update_term( $term_id, $taxonomy, array( 'name' => $name ) + $args );
	} else {
		$result = wp_insert_term( $name, $taxonomy, $args );
	}
	if ( is_wp_error( $result ) ) {
		return array(
			'code'    => 'failed',
			'term_id' => $term_id,
		);
	}
	$saved = is_array( $result ) && isset( $result['term_id'] ) ? (int) $result['term_id'] : $term_id;
	if ( isset( $term['hero'] ) && null !== $term['hero'] ) {
		$hero_meta_key = mankai_website_term_hero_meta_key( $taxonomy );
		if ( '' !== $hero_meta_key ) {
			update_term_meta( $saved, $hero_meta_key, absint( $term['hero'] ) );
		}
	}
	return array(
		'code'    => '',
		'term_id' => $saved,
	);
}

/**
 * Delete one term. The blog's default category is never deleted.
 *
 * @param string $taxonomy The taxonomy (checked by the caller).
 * @param int    $term_id  The term.
 * @return string '' deleted, `default_cat` (the default blog category), or `failed`.
 */
function mankai_website_delete_term( $taxonomy, $term_id ) {
	$term_id = (int) $term_id;
	if ( 'category' === $taxonomy ) {
		$default_cat = (int) get_option( 'default_category' );
		if ( $default_cat && $term_id === $default_cat ) {
			return 'default_cat';
		}
	}
	$result = wp_delete_term( $term_id, $taxonomy );
	return ( false === $result || is_wp_error( $result ) ) ? 'failed' : '';
}

/**
 * Save or create a term from MkPortal category screens (admin-post.php).
 */
function mankai_website_handle_save_term() {
	if ( ! isset( $_POST['cp_website_term_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cp_website_term_nonce'] ) ), 'mankai_website_term_save' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'mankai-crm' ) );
	}
	$redirect_route = isset( $_POST['redirect_route'] ) ? mankai_website_sanitize_category_redirect_route( wp_unslash( $_POST['redirect_route'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_key() + route whitelist in mankai_website_sanitize_category_redirect_route().
	$taxonomy       = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';
	if ( '' === $redirect_route || ! $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
		wp_die( esc_html__( 'Invalid request.', 'mankai-crm' ) );
	}
	if ( ! mankai_website_user_can_manage_terms_for_category_route( $redirect_route, $taxonomy ) ) {
		wp_die( esc_html__( 'You do not have permission to manage these categories.', 'mankai-crm' ) );
	}

	$saved = mankai_website_save_term(
		$taxonomy,
		array(
			'id'          => isset( $_POST['term_id'] ) ? absint( $_POST['term_id'] ) : 0,
			'name'        => isset( $_POST['term_name'] ) ? sanitize_text_field( wp_unslash( $_POST['term_name'] ) ) : '',
			'slug'        => isset( $_POST['term_slug'] ) ? sanitize_title( wp_unslash( $_POST['term_slug'] ) ) : '',
			'description' => isset( $_POST['term_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['term_description'] ) ) : '',
			'parent'      => isset( $_POST['term_parent'] ) ? intval( wp_unslash( $_POST['term_parent'] ) ) : 0,
			'hero'        => isset( $_POST['term_hero_image'] ) ? absint( wp_unslash( $_POST['term_hero_image'] ) ) : null,
		)
	);
	if ( 'not_found' === $saved['code'] ) {
		wp_die( esc_html__( 'Term not found.', 'mankai-crm' ) );
	}
	if ( 'invalid_term' === $saved['code'] ) {
		wp_die( esc_html__( 'Invalid term.', 'mankai-crm' ) );
	}

	wp_safe_redirect( mankai_admin_portal_url( $redirect_route, '' === $saved['code'] ? array( 'mk_saved' => '1' ) : array( 'mk_error' => '1' ) ) );
	exit;
}

/**
 * Delete a term from MkPortal category screens.
 */
function mankai_website_handle_delete_term() {
	if ( ! isset( $_GET['_wpnonce'], $_GET['term_id'], $_GET['taxonomy'], $_GET['redirect_route'] ) ) {
		wp_die( esc_html__( 'Invalid request.', 'mankai-crm' ) );
	}
	$term_id        = absint( wp_unslash( $_GET['term_id'] ) );
	$taxonomy       = sanitize_key( wp_unslash( $_GET['taxonomy'] ) );
	$redirect_route = mankai_website_sanitize_category_redirect_route( wp_unslash( $_GET['redirect_route'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_key() + route whitelist in mankai_website_sanitize_category_redirect_route().
	if ( $term_id < 1 || ! $taxonomy || ! taxonomy_exists( $taxonomy ) || '' === $redirect_route ) {
		wp_die( esc_html__( 'Invalid request.', 'mankai-crm' ) );
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'mankai_website_delete_term_' . $term_id ) ) {
		wp_die( esc_html__( 'Security check failed.', 'mankai-crm' ) );
	}
	if ( ! mankai_website_user_can_manage_terms_for_category_route( $redirect_route, $taxonomy ) ) {
		wp_die( esc_html__( 'You do not have permission to delete this term.', 'mankai-crm' ) );
	}

	$code  = mankai_website_delete_term( $taxonomy, $term_id );
	$flags = array(
		''            => array( 'mk_deleted' => '1' ),
		'default_cat' => array( 'mk_error' => 'default_cat' ),
	);
	wp_safe_redirect( mankai_admin_portal_url( $redirect_route, $flags[ $code ] ?? array( 'mk_error' => '1' ) ) );
	exit;
}

add_action( 'admin_post_mankai_website_save_term', 'mankai_website_handle_save_term' );
add_action( 'admin_post_mankai_website_delete_term', 'mankai_website_handle_delete_term' );
