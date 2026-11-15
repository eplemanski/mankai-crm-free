<?php
/**
 * The website lists: the Blog's old Archives address goes to the Archives screen the browser draws, before anything is
 * printed.
 *
 * `cp_view=trash` on the Blog list was the retired Blog-only Trash view; the PHP page kept it working by printing the
 * Archives page at the list's address (mankai_website_render_blog_posts_page()). The Archives screen is its own
 * address, `website-blog-archives`, and takes the two notice flags a restore leaves. The other list addresses are not
 * here: `mk_post` is the editor screens' own page key (src/app/resources/website-editors-registry.php), and `mk_new`
 * is answered before any screen by mankai_website_handle_website_hub_early_redirects(), which makes the one draft and
 * sends the person to the editor.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', 'mankai_app_old_link_website_lists', 6 );

/**
 * Early action: the Blog list's `cp_view=trash` goes to the Blog Archives screen.
 *
 * It follows the PHP page's own test: the key is read as a key and only `trash` counts, whatever else the address
 * carries. The person goes with the notice flag the Archives page prints a toast for (`mk_restored`, `mk_error`).
 *
 * @return void
 */
function mankai_app_old_link_website_lists() {
	if ( 'website-blog' !== mankai_app_old_link_route() || 'trash' !== mankai_request_get_key( 'cp_view' ) ) {
		return;
	}
	if ( ! mankai_app_old_link_goes_to( 'website-blog-archives' ) ) {
		return;
	}
	// The page tests that a flag is there, not its value (a flag with none is carried as 1).
	$flags = array();
	foreach ( array( 'mk_restored', 'mk_error' ) as $flag ) {
		if ( mankai_request_has_get( $flag ) ) {
			$value          = mankai_request_get_key( $flag );
			$flags[ $flag ] = '' !== $value ? $value : '1';
		}
	}
	mankai_app_old_link_go( 'website-blog-archives', $flags );
}
