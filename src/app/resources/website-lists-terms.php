<?php
/**
 * The category managers kind of the `website-lists` resource: the blog's, the session groups' and the portfolio's
 * category screens (src/features/website/blog.php, mankai_website_render_taxonomy_manage_page(), and
 * taxonomy-manage-sections.php), with Save (add or edit) and Delete.
 *
 * A screen's settings are the page's own (mankai_website_taxonomy_manage_route_args() through
 * mankai_website_taxonomy_manage_args()); a row is the page's own row data (mankai_website_taxonomy_manage_row_parts()).
 * Save and Delete go through mankai_website_save_term() and mankai_website_delete_term(), the functions the page's
 * admin-post handlers call, and answer the list as it now is with the flag the page's redirect leaves.
 *
 * Read from website-lists.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page's settings for a category route.
 *
 * @param array<string,string> $route The route (mankai_app_website_lists_route()).
 * @return array<string,mixed>
 */
function mankai_app_website_terms_view( array $route ) {
	return mankai_website_taxonomy_manage_args( mankai_website_taxonomy_manage_route_args( $route['route'] ) );
}

/**
 * The category list as it is now, with what the page draws around it.
 *
 * @param array<string,string> $route The route.
 * @param string               $flag  The address flag a write leaves (mk_saved, mk_deleted, mk_error), or ''.
 * @param string               $value Its value.
 * @return array<string,mixed>
 */
function mankai_app_website_terms_answer( array $route, $flag = '', $value = '1' ) {
	$view = mankai_app_website_terms_view( $route );
	$rows = array();
	foreach ( (array) mankai_website_taxonomy_manage_terms( $view['taxonomy'] ) as $term ) {
		if ( $term instanceof WP_Term ) {
			$rows[] = mankai_app_shape_website_term_row( $term, $view );
		}
	}
	return mankai_app_ok(
		$rows,
		array(
			'kind'       => 'terms',
			'close'      => mankai_app_url( mankai_admin_portal_url( $view['list_route'] ) ),
			'bar'        => mankai_app_website_terms_bar( $route['route'] ),
			'split'      => 'session_split' === $view['count_mode'],
			'hero'       => (bool) $view['has_hero'],
			'parents'    => mankai_app_website_terms_parents( $view['taxonomy'] ),
			'form'       => array(
				'action'   => mankai_app_url( admin_url( 'admin-post.php' ) ),
				'nonce'    => wp_create_nonce( 'mankai_website_term_save' ),
				'taxonomy' => (string) $view['taxonomy'],
			),
			// The page prints no notice for its flags; a write writes its flag back into the address.
			'notice'     => null,
			'flag'       => (string) $flag,
			'flag_value' => (string) $value,
			'flags'      => array( 'mk_saved', 'mk_deleted', 'mk_error' ),
		)
	);
}

/**
 * The close bar's shell context and own class, as each category page registers its bar (blog.php, offerings.php,
 * portfolio.php: the session group and portfolio contexts keep an old "-edit" that their stylesheets key on).
 *
 * @param string $route The route.
 * @return array{context:string,class:string}
 */
function mankai_app_website_terms_bar( $route ) {
	$bars = array(
		'website-blog-categories'              => array( 'website-blog-categories', 'cp-ap-context-command-bar--website-blog-categories-hub' ),
		'website-session-offerings-categories' => array( 'website-session-offerings-categories-edit', 'cp-ap-context-command-bar--website-session-offerings-categories-edit' ),
		'website-public-galleries-categories'  => array( 'website-public-galleries-categories-edit', 'cp-ap-context-command-bar--website-public-galleries-categories-edit' ),
	);
	$bar  = $bars[ (string) $route ] ?? array( (string) $route, '' );
	return array(
		'context' => $bar[0],
		'class'   => $bar[1],
	);
}

/**
 * The Parent dropdown's choices (none for a flat taxonomy, which has no Parent field).
 *
 * @param string $taxonomy The taxonomy.
 * @return array<int,array{value:string,label:string,level:int}>|null Null when the field is not shown.
 */
function mankai_app_website_terms_parents( $taxonomy ) {
	if ( ! is_taxonomy_hierarchical( $taxonomy ) ) {
		return null;
	}
	$terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'orderby'    => 'name',
		)
	);
	require_once __DIR__ . '/website-lists-term-parents.php';
	$walker = new Mankai_App_Term_Parents();
	if ( ! is_wp_error( $terms ) && $terms ) {
		$walker->walk( $terms, 0 );
	}
	return $walker->rows;
}

/**
 * One term, as its row prints it.
 *
 * @param WP_Term             $term The term.
 * @param array<string,mixed> $view The page's settings.
 * @return array{id:int,version:string,name:string,slug:string,description:string,counts:int[],edit:array<string,mixed>,urls:array{delete:string},may:array{edit:bool,delete:bool}}
 */
function mankai_app_shape_website_term_row( WP_Term $term, array $view ) {
	$parts = mankai_website_taxonomy_manage_row_parts( $term, $view );
	return array(
		'id'          => (int) $term->term_id,
		'version'     => mankai_app_version_of( $parts['payload'] ),
		// The text the page shows: WordPress keeps a term's name with its special characters as entities, and
		// the page prints it through esc_html(), which leaves them as they are.
		'name'        => mankai_app_html_text( esc_html( (string) $parts['name'] ) ),
		'slug'        => mankai_app_html_text( esc_html( (string) $term->slug ) ),
		'description' => mankai_app_html_text( esc_html( (string) $parts['description'] ) ),
		'counts'      => array_map( 'intval', $parts['counts'] ),
		// What Edit fills the popup with: the term's own name, slug, raw description, parent, the parents it may
		// not take (itself and its children) and, with a hero field, its hero image.
		'edit'        => $parts['payload'],
		'urls'        => array( 'delete' => mankai_app_url( $parts['delete_url'] ) ),
		'may'         => array(
			'edit'   => true,
			'delete' => true,
		),
	);
}

/**
 * A term of the route's taxonomy at the version the screen showed, or the refusal.
 *
 * @param array<string,mixed> $view    The page's settings.
 * @param int                 $id      The term.
 * @param string              $version Its version from its row.
 * @return WP_Term|array<string,mixed> The term, or a refusal.
 */
function mankai_app_website_terms_current( array $view, $id, $version ) {
	$term = $id > 0 ? get_term( $id, $view['taxonomy'] ) : null;
	if ( ! ( $term instanceof WP_Term ) ) {
		return mankai_app_fail( 'not_found' );
	}
	if ( '' === $version ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	$now = mankai_app_shape_website_term_row( $term, $view );
	if ( $now['version'] !== $version ) {
		return mankai_app_fail( 'conflict', '', array(), array( 'current' => $now ) );
	}
	return $term;
}

/**
 * Save: add a term (no id) or change one, at the version the screen showed.
 *
 * @param array<string,string> $route The route.
 * @param array<string,mixed>  $args  The operation's arguments.
 * @return array<string,mixed>
 */
function mankai_app_website_terms_save( array $route, array $args ) {
	$view = mankai_app_website_terms_view( $route );
	$id   = (int) ( $args['id'] ?? 0 );
	if ( $id > 0 ) {
		$term = mankai_app_website_terms_current( $view, $id, (string) ( $args['version'] ?? '' ) );
		if ( ! ( $term instanceof WP_Term ) ) {
			return $term;
		}
	}
	$saved = mankai_website_save_term(
		$view['taxonomy'],
		array(
			'id'          => $id,
			'name'        => (string) ( $args['name'] ?? '' ),
			'slug'        => sanitize_title( (string) ( $args['slug'] ?? '' ) ),
			'description' => (string) ( $args['description'] ?? '' ),
			'parent'      => (int) ( $args['parent'] ?? 0 ),
			'hero'        => $view['has_hero'] && array_key_exists( 'hero', $args ) ? absint( $args['hero'] ) : null,
		)
	);
	if ( 'empty_name' === $saved['code'] ) {
		return mankai_app_fail( 'invalid', '', array( 'name' => __( 'Enter a name.', 'mankai-crm' ) ) );
	}
	if ( 'invalid_parent' === $saved['code'] ) {
		return mankai_app_fail( 'invalid', '', array( 'parent' => __( 'Choose a parent from the list.', 'mankai-crm' ) ) );
	}
	if ( in_array( $saved['code'], array( 'not_found', 'invalid_term' ), true ) ) {
		return mankai_app_fail( 'not_found' );
	}
	return mankai_app_website_terms_answer( $route, '' === $saved['code'] ? 'mk_saved' : 'mk_error' );
}

/**
 * Delete: one term, at the version the screen showed.
 *
 * @param array<string,string> $route   The route.
 * @param int                  $id      The term.
 * @param string               $version Its version.
 * @return array<string,mixed>
 */
function mankai_app_website_terms_delete( array $route, $id, $version ) {
	$view = mankai_app_website_terms_view( $route );
	$term = mankai_app_website_terms_current( $view, $id, $version );
	if ( ! ( $term instanceof WP_Term ) ) {
		return $term;
	}
	$code = mankai_website_delete_term( $view['taxonomy'], $id );
	if ( 'default_cat' === $code ) {
		return mankai_app_website_terms_answer( $route, 'mk_error', 'default_cat' );
	}
	return mankai_app_website_terms_answer( $route, '' === $code ? 'mk_deleted' : 'mk_error' );
}

/**
 * The category managers' own words (the table, the popup and its fields), as the page prints them.
 *
 * @return array<string,string>
 */
function mankai_app_website_terms_words() {
	return array(
		'col_name'                => __( 'Name', 'mankai-crm' ),
		'col_slug'                => __( 'Slug', 'mankai-crm' ),
		'col_description'         => __( 'Description', 'mankai-crm' ),
		'col_count'               => __( 'Count', 'mankai-crm' ),
		'col_sessions'            => __( 'Sessions', 'mankai-crm' ),
		'col_portfolio'           => __( 'Portfolio', 'mankai-crm' ),
		'edit'                    => __( 'Edit', 'mankai-crm' ),
		'delete'                  => __( 'Delete', 'mankai-crm' ),
		'delete_title'            => __( 'Delete category?', 'mankai-crm' ),
		'delete_confirm'          => __( 'Delete this category? Posts may be unassigned from it.', 'mankai-crm' ),
		'empty_title'             => __( 'No categories yet', 'mankai-crm' ),
		'empty_text'              => __( 'Add a category to start organizing.', 'mankai-crm' ),
		'lede'                    => __( 'The name shows on your site. Leave the slug blank and one is made from the name.', 'mankai-crm' ),
		'name'                    => __( 'Name', 'mankai-crm' ),
		'name_placeholder'        => __( 'Term name as shown on the site', 'mankai-crm' ),
		'slug'                    => __( 'Slug', 'mankai-crm' ),
		'slug_placeholder'        => __( 'Leave blank to auto-generate', 'mankai-crm' ),
		'parent'                  => __( 'Parent', 'mankai-crm' ),
		'parent_none'             => __( 'None', 'mankai-crm' ),
		'parent_title'            => __( 'Optional parent term (leave as None for a top-level term)', 'mankai-crm' ),
		'description_label'       => __( 'Description', 'mankai-crm' ),
		'description_placeholder' => __( 'Optional; may appear in admin or on the site depending on theme', 'mankai-crm' ),
		'cancel'                  => __( 'Cancel', 'mankai-crm' ),
		'save'                    => __( 'Save', 'mankai-crm' ),
		'hero_label'              => __( 'Hero image', 'mankai-crm' ),
		'hero_empty'              => __( 'Add hero image', 'mankai-crm' ),
		'hero_change'             => __( 'Change image', 'mankai-crm' ),
		'hero_remove'             => __( 'Remove hero image', 'mankai-crm' ),
		'hero_hint'               => __( 'Archive hero background.', 'mankai-crm' ),
		'hero_title'              => __( 'Select hero image', 'mankai-crm' ),
		'hero_use'                => __( 'Use image', 'mankai-crm' ),
	);
}

/**
 * A category route's own words: its title, description, add button and popup titles (the page's settings).
 *
 * @param string $route The route.
 * @return array<string,string>
 */
function mankai_app_website_terms_route_words( $route ) {
	$view = mankai_website_taxonomy_manage_args( mankai_website_taxonomy_manage_route_args( $route ) );
	return array(
		'title'       => (string) $view['page_title'],
		'description' => (string) $view['page_description'],
		'new'         => (string) $view['new_button_label'],
		'add_title'   => (string) $view['modal_add_title'],
		'edit_title'  => (string) $view['modal_edit_title'],
	);
}
