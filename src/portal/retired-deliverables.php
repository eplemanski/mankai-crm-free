<?php
/**
 * The retired client Deliverables page: where its old addresses go, and its leftovers on sites that had it.
 *
 * A client sees their galleries on the Overview, on their session's slide or on a slide of their own (owner,
 * 2026-11-15); there is no Galleries list page, and nothing makes or draws a Deliverables page any more. What
 * stays here is small:
 *
 * - The redirect. Emails already sent to clients, bookmarks and the phone app's old tile still carry the old
 *   addresses (/<portal base>/deliverables/ and /<portal base>/galleries/, or the pages the plugin once made for
 *   them), so they open the Overview. A real redirect before any output: the page the plugin made for the old
 *   Galleries list is an ordinary WordPress page, so it answers 200 and is redirected like any other request.
 * - A one-time clean-up of that page. It moves to the Trash (never deleted) when it is still exactly what the
 *   plugin made: it carries the plugin's route stamp and holds nothing but the plugin's own shortcode. A page the
 *   studio edited is left alone; the redirect still covers it.
 * - The old shortcode prints nothing. The tag is no longer registered, so a studio-edited page that still holds it
 *   would otherwise show the raw tag.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_OPT_DELIVERABLES_PAGE_RETIRED' ) ) {
	define( 'MANKAI_PORTAL_OPT_DELIVERABLES_PAGE_RETIRED', 'mankai_portal_deliverables_page_retired' );
}

/**
 * Whether this request is for the retired Deliverables page: the page the plugin made for it (it keeps
 * its route stamp) or /<portal base>/deliverables/. Galleries is the one place a client sees their galleries now.
 *
 * @return bool
 */
function mankai_portal_request_is_retired_deliverables() {
	if ( is_page() && 'deliverables' === sanitize_key( (string) get_post_meta( (int) get_queried_object_id(), '_mankai_portal_managed_route', true ) ) ) {
		return true;
	}
	$base = function_exists( 'mankai_portal_get_portal_base_slug' ) ? trim( (string) mankai_portal_get_portal_base_slug(), '/' ) : 'account';
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$path = trim( strtolower( (string) wp_parse_url( $uri, PHP_URL_PATH ) ), '/' );
	return '' !== $path && ltrim( strtolower( ( '' !== $base ? $base : 'account' ) . '/deliverables' ), '/' ) === $path;
}

/**
 * Whether this request is for the retired Galleries list: the page the plugin made for it (route stamp
 * galleries) or /<portal base>/galleries/ exactly. The single gallery page, /<portal base>/galleries/view/, is not.
 *
 * @return bool
 */
function mankai_portal_request_is_retired_galleries_list() {
	if ( is_page() && 'galleries' === sanitize_key( (string) get_post_meta( (int) get_queried_object_id(), '_mankai_portal_managed_route', true ) ) ) {
		return true;
	}
	$base = function_exists( 'mankai_portal_get_portal_base_slug' ) ? trim( (string) mankai_portal_get_portal_base_slug(), '/' ) : 'account';
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$path = trim( strtolower( (string) wp_parse_url( $uri, PHP_URL_PATH ) ), '/' );
	return '' !== $path && ltrim( strtolower( ( '' !== $base ? $base : 'account' ) . '/galleries' ), '/' ) === $path;
}

/**
 * Old Deliverables and Galleries list links (emails sent before, bookmarks, the phone app's old tiles) open the
 * Overview, keeping the phone app's view and a gallery_id the old link carried.
 *
 * @return void
 */
function mankai_portal_redirect_retired_client_pages() {
	if ( is_admin() || wp_doing_ajax() || is_feed() || is_preview() || is_embed() || is_trackback() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	if ( ! ( mankai_portal_request_is_retired_deliverables() || mankai_portal_request_is_retired_galleries_list() ) || ! function_exists( 'mankai_portal_get_overview_url' ) ) {
		return;
	}
	$gallery = isset( $_GET['gallery_id'] ) ? absint( wp_unslash( $_GET['gallery_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- an old link's gallery, only picks the Overview's slide.
	$url     = (string) mankai_portal_get_overview_url( $gallery );
	$surface = isset( $_GET['mankai_portal_surface'] ) ? sanitize_key( wp_unslash( $_GET['mankai_portal_surface'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- keeps the phone app's view on the redirect.
	if ( '' === $url ) {
		return;
	}
	wp_safe_redirect( '' !== $surface ? add_query_arg( 'mankai_portal_surface', $surface, $url ) : $url, 302 );
	exit;
}
add_action( 'template_redirect', 'mankai_portal_redirect_retired_client_pages', -1 );

/**
 * The tags the retired page's shortcode went by: the one the plugin put on the page and the longer one it also
 * answered to (which a studio may have typed), each with, on an older site, its name before the move to prefixed names.
 *
 * @return string[]
 */
function mankai_portal_retired_deliverables_tags() {
	return array_merge( mankai_portal_shortcode_tags( 'mankai_deliverables' ), mankai_portal_shortcode_tags( 'mankai_portal_deliverables' ) );
}

/**
 * Drops the retired shortcode from page text before WordPress would run it, so a page that still holds it prints
 * nothing where the tag was.
 *
 * @param string $content Page content.
 * @return string
 */
function mankai_portal_strip_retired_deliverables_tag( $content ) {
	$content = (string) $content;
	if ( false === strpos( $content, '_deliverables' ) ) {
		return $content;
	}
	$tags = implode( '|', array_map( 'preg_quote', mankai_portal_retired_deliverables_tags() ) );
	$out  = preg_replace( '/\[(?:' . $tags . ')(?:\s[^\]]*)?\/?\]/i', '', $content );
	return is_string( $out ) ? $out : $content;
}
add_filter( 'the_content', 'mankai_portal_strip_retired_deliverables_tag', 9 );

/**
 * Whether page content is nothing but the retired page's own shortcode: the tag alone, or the tag in the shortcode
 * block the block editor wraps it in. Any other word, block or tag means the studio wrote on the page.
 *
 * @param string $content Page content.
 * @return bool
 */
function mankai_portal_retired_deliverables_content_untouched( $content ) {
	$tags = implode( '|', array_map( 'preg_quote', mankai_portal_retired_deliverables_tags() ) );
	return 1 === preg_match( '/^(?:<!--\s*wp:shortcode\s*-->\s*)?\[(?:' . $tags . ')\]\s*(?:<!--\s*\/wp:shortcode\s*-->)?$/', trim( (string) $content ) );
}

/**
 * The pages the plugin once made for Deliverables: every page still carrying the route stamp.
 *
 * @return int[] Page IDs.
 */
function mankai_portal_retired_deliverables_page_ids() {
	$found = get_posts(
		array(
			'post_type'              => 'page',
			'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'meta_key'               => '_mankai_portal_managed_route', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one pass, once.
			'meta_value'             => 'deliverables', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one pass, once.
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	return array_values( array_filter( array_map( 'absint', (array) $found ) ) );
}

/**
 * Removes the menu items that point at a page, so a trashed page leaves no dead link in a menu.
 *
 * @param int $page_id Page ID.
 * @return int How many menu items went.
 */
function mankai_portal_retired_deliverables_drop_menu_items( $page_id ) {
	$items = get_posts(
		array(
			'post_type'              => 'nav_menu_item',
			'post_status'            => 'any',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one pass, once.
				array(
					'key'   => '_menu_item_object_id',
					'value' => (string) absint( $page_id ),
				),
				array(
					'key'   => '_menu_item_object',
					'value' => 'page',
				),
			),
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	$gone  = 0;
	foreach ( (array) $items as $item_id ) {
		if ( wp_delete_post( absint( $item_id ), true ) ) {
			++$gone;
		}
	}
	return $gone;
}

/**
 * Once: moves the page the plugin made for Deliverables to the Trash when the studio never edited it.
 *
 * The page needs both the plugin's route stamp and nothing but the plugin's shortcode as its content. A page the
 * studio wrote on stays, and the redirect still sends its address to Galleries. The Trash keeps the page for
 * thirty days; nothing is deleted outright. Menu items that pointed at a trashed page go with it, and the page
 * leaves the plugin's own page list.
 *
 * @return bool True when this request ran the clean-up.
 */
function mankai_portal_maybe_retire_deliverables_page() {
	if ( ! empty( get_option( MANKAI_PORTAL_OPT_DELIVERABLES_PAGE_RETIRED ) ) ) {
		return false;
	}
	if ( function_exists( 'wp_installing' ) && wp_installing() ) {
		return false;
	}
	// An older site's pages still carry the stamp under its old name until the move to prefixed names has reached them.
	if ( function_exists( 'mankai_portal_prefixed_names_done' ) && ! mankai_portal_prefixed_names_done() ) {
		return false;
	}

	$trashed = array();
	foreach ( mankai_portal_retired_deliverables_page_ids() as $page_id ) {
		$page = get_post( $page_id );
		if ( ! ( $page instanceof WP_Post ) || ! mankai_portal_retired_deliverables_content_untouched( (string) $page->post_content ) ) {
			continue;
		}
		if ( wp_trash_post( $page_id ) ) {
			mankai_portal_retired_deliverables_drop_menu_items( $page_id );
			$trashed[] = $page_id;
		}
	}

	$managed = get_option( MANKAI_PORTAL_OPT_MANAGED_PAGES, array() );
	if ( is_array( $managed ) && isset( $managed['deliverables'] ) && in_array( absint( $managed['deliverables'] ), $trashed, true ) ) {
		unset( $managed['deliverables'] );
		update_option( MANKAI_PORTAL_OPT_MANAGED_PAGES, $managed, false );
	}

	update_option( MANKAI_PORTAL_OPT_DELIVERABLES_PAGE_RETIRED, '1' );
	return true;
}
add_action( 'init', 'mankai_portal_maybe_retire_deliverables_page', 5 );
