<?php
/**
 * Send marketing CPT and core Posts wp-admin screens into MkPortal (W10).
 *
 * Marketing types: mankai_session, mankai_portfolio, mankai_testimonial.
 * While the WordPress changes switch is on (Settings > General), core `post`
 * list/edit/new also land on website-blog so Gutenberg is never the blog
 * editor, and the Posts menu is hidden. Pages stay on wp-admin. + New → Post
 * stays in the admin bar and opens the CRM blog editor (including from the
 * public site).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hide marketing CPTs from the classic wp-admin menu and admin bar.
 *
 * Registration already sets show_in_menu false; this filter covers leftover
 * theme args or later register_post_type_args merges.
 *
 * `show_in_nav_menus` is not an admin-menu arg and is the one exception: D15
 * turns it on for the two builder-facing types, and Elementor Pro's Theme
 * Builder offers a post type only when it survives
 * `get_post_types( array( 'show_in_nav_menus' => true ) )`. Clobbering it here
 * would silently undo that, so the decision is left to
 * `mankai_website_marketing_visibility_args()`. Testimonials never expose, so they
 * stay pinned false.
 *
 * @param array<string,mixed> $args      Post type args.
 * @param string              $post_type Post type.
 * @return array<string,mixed>
 */
function mankai_website_hide_marketing_cpts_from_admin_menu( $args, $post_type ) {
	if ( ! function_exists( 'mankai_website_owns_marketing_cpts' ) || ! mankai_website_owns_marketing_cpts() ) {
		return $args;
	}
	if ( in_array( $post_type, array( 'mankai_session', 'mankai_portfolio', 'mankai_testimonial' ), true ) ) {
		$args['show_in_menu']      = false;
		$args['show_in_admin_bar'] = false;
		$args['has_archive']       = false;
		if ( 'mankai_testimonial' === $post_type ) {
			$args['show_in_nav_menus'] = false;
		}
	}
	return $args;
}
add_filter( 'register_post_type_args', 'mankai_website_hide_marketing_cpts_from_admin_menu', 20, 2 );

/**
 * Hide the shared session-type taxonomy from the wp-admin menu.
 *
 * @param array<string,mixed> $args     Taxonomy args.
 * @param string              $taxonomy Taxonomy name.
 * @return array<string,mixed>
 */
function mankai_website_hide_session_type_tax_from_menu( $args, $taxonomy ) {
	if ( ! function_exists( 'mankai_website_owns_marketing_cpts' ) || ! mankai_website_owns_marketing_cpts() ) {
		return $args;
	}
	if ( 'mankai_session_type' === $taxonomy ) {
		$args['show_in_menu'] = false;
	}
	return $args;
}
add_filter( 'register_taxonomy_args', 'mankai_website_hide_session_type_tax_from_menu', 20, 2 );

/**
 * Redirect post.php / post-new.php for marketing CPTs to Website routes.
 */
function mankai_website_redirect_marketing_cpt_editor_to_portal() {
	if ( ! is_admin() || wp_doing_ajax() || ! function_exists( 'mankai_admin_portal_url' ) ) {
		return;
	}
	if ( ! function_exists( 'mankai_website_owns_marketing_cpts' ) || ! mankai_website_owns_marketing_cpts() ) {
		return;
	}
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}

	global $pagenow;

	if ( 'post.php' === $pagenow && isset( $_GET['post'] ) && isset( $_GET['action'] ) && 'edit' === sanitize_key( wp_unslash( $_GET['action'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_id = absint( wp_unslash( $_GET['post'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: the post id only picks which Website screen to redirect to; nothing is saved, and each branch checks current_user_can().
		if ( $post_id < 1 ) {
			return;
		}
		$pt = get_post_type( $post_id );
		if ( 'mankai_session' === $pt && current_user_can( 'edit_post', $post_id ) ) {
			wp_safe_redirect( mankai_admin_portal_url( 'website-session-offerings', array( 'mk_post' => $post_id ) ) );
			exit;
		}
		if ( 'mankai_portfolio' === $pt && current_user_can( 'manage_options' ) ) {
			wp_safe_redirect( mankai_admin_portal_url( 'website-public-galleries', array( 'mk_post' => $post_id ) ) );
			exit;
		}
		if ( 'mankai_testimonial' === $pt && current_user_can( 'edit_post', $post_id ) ) {
			wp_safe_redirect( mankai_admin_portal_url( 'website-testimonials', array( 'mk_panel' => (string) $post_id ) ) );
			exit;
		}
		return;
	}

	if ( 'post-new.php' === $pagenow && isset( $_GET['post_type'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$pt = sanitize_key( wp_unslash( $_GET['post_type'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: the post type only picks which Website screen to redirect to; nothing is saved, and each branch checks current_user_can().
		if ( 'mankai_session' === $pt && current_user_can( 'edit_posts' ) ) {
			wp_safe_redirect( mankai_admin_portal_url( 'website-session-offerings', array( 'mk_new' => '1' ) ) );
			exit;
		}
		if ( 'mankai_portfolio' === $pt && current_user_can( 'manage_options' ) ) {
			wp_safe_redirect( mankai_admin_portal_url( 'website-public-galleries', array( 'mk_new' => '1' ) ) );
			exit;
		}
		if ( 'mankai_testimonial' === $pt && current_user_can( 'edit_posts' ) ) {
			wp_safe_redirect( mankai_admin_portal_url( 'website-testimonials', array( 'mk_panel' => 'new' ) ) );
			exit;
		}
	}
}
add_action( 'admin_init', 'mankai_website_redirect_marketing_cpt_editor_to_portal', 0 );

/**
 * Whether the CRM owns core Posts (sidebar hidden, Gutenberg redirected).
 *
 * That is a change to WordPress's own screens, so it follows the WordPress changes switch
 * (Settings > General): off on a new site, on for a site that already had the plugin.
 *
 * @return bool
 */
function mankai_website_crm_owns_core_posts() {
	return defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && mankai_portal_wp_changes_enabled();
}

/**
 * Keep + New → Post in the admin bar; hide Posts from the wp-admin menu.
 *
 * WordPress registers Posts in wp-admin/menu.php, so show_in_menu alone is not
 * enough — remove_menu_page( 'edit.php' ) is the real hide.
 *
 * @param array<string,mixed> $args      Post type args.
 * @param string              $post_type Post type.
 * @return array<string,mixed>
 */
function mankai_website_hide_core_posts_from_admin_menu( $args, $post_type ) {
	if ( 'post' !== $post_type || ! mankai_website_crm_owns_core_posts() ) {
		return $args;
	}
	$args['show_in_menu']      = false;
	$args['show_in_admin_bar'] = true;
	return $args;
}
add_filter( 'register_post_type_args', 'mankai_website_hide_core_posts_from_admin_menu', 20, 2 );

/**
 * Remove the hardcoded Posts item from the left wp-admin menu.
 *
 * @return void
 */
function mankai_website_remove_posts_admin_menu() {
	if ( ! mankai_website_crm_owns_core_posts() ) {
		return;
	}
	if ( function_exists( 'remove_menu_page' ) ) {
		remove_menu_page( 'edit.php' );
	}
}
add_action( 'admin_menu', 'mankai_website_remove_posts_admin_menu', 999 );

/**
 * CRM blog editor URL for a new post.
 *
 * @return string
 */
function mankai_website_core_post_new_url() {
	if ( function_exists( 'mankai_website_blog_posts_url' ) ) {
		return mankai_website_blog_posts_url( array( 'mk_new' => '1' ) );
	}
	return admin_url( 'admin.php?page=mankai&route=website-blog&mk_new=1' );
}

/**
 * Point leftover Gutenberg URLs at the CRM blog editor.
 *
 * @return void
 */
function mankai_website_redirect_core_posts_to_portal() {
	if ( ! is_admin() || wp_doing_ajax() || ! function_exists( 'mankai_admin_portal_url' ) ) {
		return;
	}
	if ( ! mankai_website_crm_owns_core_posts() ) {
		return;
	}
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}

	global $pagenow;

	if ( 'post.php' === $pagenow && isset( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'edit'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'edit' !== $action ) {
			return;
		}
		$post_id = absint( wp_unslash( $_GET['post'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $post_id < 1 ) {
			return;
		}
		$pt = get_post_type( $post_id );
		if ( 'post' === $pt && current_user_can( 'edit_post', $post_id ) && function_exists( 'mankai_website_blog_posts_url' ) ) {
			wp_safe_redirect( mankai_website_blog_posts_url( array( 'mk_post' => $post_id ) ) );
			exit;
		}
		return;
	}

	if ( 'post-new.php' === $pagenow ) {
		$pt = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'post'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'post' === $pt ) {
			wp_safe_redirect( mankai_website_core_post_new_url() );
			exit;
		}
		return;
	}

	if ( 'edit.php' === $pagenow ) {
		if ( isset( $_GET['page'] ) && '' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		// Audit A6-06: website deletes trash rather than delete so staff can
		// restore (mankai_website_trash_post() in delete-posts.php), and the old
		// delete handler's docblock said this list redirect "lets the Trash
		// view through for that purpose". It did
		// not - there was no post_status check anywhere, so
		// edit.php?post_type=post&post_status=trash bounced to the MkPortal
		// blog list before the Trash table could render. That list has no
		// trash concept either (its status filter is publish/draft/future/
		// pending/private), so a trashed blog post was unreachable from every
		// UI in the product: trashed, invisible, and unrestorable. wp-admin's
		// Trash view is the only restore surface that exists, so it must be
		// allowed to render.
		$post_status = isset( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'trash' === $post_status ) {
			return;
		}
		$pt = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'post'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'post' === $pt && function_exists( 'mankai_website_blog_posts_url' ) ) {
			wp_safe_redirect( mankai_website_blog_posts_url() );
			exit;
		}
		return;
	}

	if ( ( 'edit-tags.php' === $pagenow || 'term.php' === $pagenow ) && isset( $_GET['taxonomy'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tax = sanitize_key( wp_unslash( $_GET['taxonomy'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'category' !== $tax || ! current_user_can( 'manage_categories' ) || ! function_exists( 'mankai_website_blog_categories_url' ) ) {
			return;
		}
		$args = array();
		if ( isset( $_GET['tag_ID'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$tid = absint( wp_unslash( $_GET['tag_ID'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $tid > 0 ) {
				$args['mk_term'] = $tid;
			}
		}
		wp_safe_redirect( mankai_website_blog_categories_url( $args ) );
		exit;
	}
}
add_action( 'admin_init', 'mankai_website_redirect_core_posts_to_portal', 0 );

/**
 * Rewrite Edit Post links (admin bar, dashboard, lists) to website-blog.
 *
 * @param string $link    Default edit URL.
 * @param int    $post_id Post ID.
 * @param string $context Filter context.
 * @return string
 */
function mankai_website_filter_core_post_edit_link( $link, $post_id, $context = 'display' ) {
	unset( $context );
	if ( ! mankai_website_crm_owns_core_posts() ) {
		return $link;
	}
	$post_id = absint( $post_id );
	if ( $post_id < 1 || ! function_exists( 'get_post_type' ) || 'post' !== get_post_type( $post_id ) ) {
		return $link;
	}
	if ( ! function_exists( 'mankai_website_blog_posts_url' ) ) {
		return $link;
	}
	return mankai_website_blog_posts_url( array( 'mk_post' => $post_id ) );
}
add_filter( 'get_edit_post_link', 'mankai_website_filter_core_post_edit_link', 10, 3 );

/**
 * Point + New and New Post at the CRM blog editor (admin and public site).
 *
 * @param WP_Admin_Bar $wp_admin_bar Admin bar.
 * @return void
 */
function mankai_website_point_admin_bar_post_links_to_crm( $wp_admin_bar ) {
	if ( ! mankai_website_crm_owns_core_posts() ) {
		return;
	}
	if ( ! is_object( $wp_admin_bar ) || ! method_exists( $wp_admin_bar, 'get_node' ) || ! method_exists( $wp_admin_bar, 'add_node' ) ) {
		return;
	}
	if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'edit_posts' ) ) {
		return;
	}

	$new_href = mankai_website_core_post_new_url();

	if ( $wp_admin_bar->get_node( 'new-post' ) ) {
		$wp_admin_bar->add_node(
			array(
				'id'   => 'new-post',
				'href' => $new_href,
			)
		);
	}

	$parent = $wp_admin_bar->get_node( 'new-content' );
	if ( $parent ) {
		$href = isset( $parent->href ) ? (string) $parent->href : '';
		if ( '' === $href || false !== strpos( $href, 'post-new.php' ) ) {
			$wp_admin_bar->add_node(
				array(
					'id'   => 'new-content',
					'href' => $new_href,
				)
			);
		}
	}
}
add_action( 'admin_bar_menu', 'mankai_website_point_admin_bar_post_links_to_crm', 81 );
