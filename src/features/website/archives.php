<?php
/**
 * Archives — one parameterized MkPortal screen for deleted Portfolio, Blog, and
 * Offerings items, plus the retention that keeps them from evaporating.
 *
 * "Delete" in MkPortal has always been a WordPress trash
 * ({@see mankai_website_trash_post()} in delete-posts.php, which Select uses), so the row was
 * never gone — but nothing queried or linked to it, and WordPress core's
 * wp_scheduled_delete() cron permanently removed it after EMPTY_TRASH_DAYS.
 * That constant is set before plugins load, so a plugin cannot raise it. What a
 * plugin *can* do is drop the `_wp_trash_meta_time` postmeta the purge query
 * selects on (`WHERE meta_key = '_wp_trash_meta_time'`): a trashed post without
 * that key is invisible to the sweep and is retained indefinitely.
 * wp_untrash_post() reads only post_status and `_wp_trash_meta_status`, never
 * the time key, so restore is unaffected.
 *
 * Scope is deliberately three post types (portfolio, offerings, blog posts), not
 * every theme CPT: testimonials and the CRM's own CPTs keep core behaviour.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post types with an Archives screen, mapped to their MkPortal archives route.
 *
 * Deliberately a subset of {@see mankai_website_cpt_routes()}: `mankai_testimonial`
 * is theme-managed and deletable, but out of scope here.
 *
 * @return array<string,string> post_type => archives route slug.
 */
function mankai_website_archives_routes() {
	return array(
		'mankai_portfolio' => 'website-public-galleries-archives',
		'mankai_session'   => 'website-session-offerings-archives',
		'post'             => 'website-blog-archives',
	);
}

/**
 * The capability each Archives screen checks before it prints anything, by post type: the same gate as the list
 * page it belongs to. A restore checks it too, so a link cannot restore what its screen would not show.
 *
 * @return array<string,string> post_type => capability.
 */
function mankai_website_archives_capabilities() {
	return array(
		'mankai_portfolio' => 'manage_options',
		'mankai_session'   => 'edit_posts',
		'post'             => 'edit_posts',
	);
}

/**
 * Keep a trashed Archives post out of WordPress core's 30-day purge.
 *
 * Drops `_wp_trash_meta_time`, the only column wp_scheduled_delete() selects on.
 * Idempotent and cheap, so it is safe to call again on rows that were already
 * trashed before this shipped (the Archives list does exactly that, which is how
 * pre-existing trash heals itself without a migration).
 *
 * @param int $post_id Post ID.
 * @return bool True when the post is one of ours and now carries no purge stamp.
 */
function mankai_website_archives_retain_trashed_post( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return false;
	}
	$post_type = get_post_type( $post_id );
	$routes    = mankai_website_archives_routes();
	if ( ! $post_type || ! isset( $routes[ $post_type ] ) ) {
		return false;
	}

	delete_post_meta( $post_id, '_wp_trash_meta_time' );

	return true;
}

/**
 * MkPortal URL for an archives screen.
 *
 * @param string                   $route Archives route slug.
 * @param array<string,string|int> $args  Extra query args (mk_restored, mk_error).
 * @return string
 */
function mankai_website_archives_url( $route, $args = array() ) {
	$route = sanitize_key( (string) $route );
	$args  = is_array( $args ) ? $args : array();
	if ( '' === $route || ! function_exists( 'mankai_admin_portal_url' ) ) {
		return '';
	}
	return mankai_admin_portal_url( $route, $args );
}

/**
 * Nonced restore-from-Archives URL, or '' when not permitted / not an Archives type.
 *
 * Like {@see mankai_website_trash_post()}: validate the post type against the
 * route map, then gate on the same per-post `delete_post` capability deleting
 * uses, so the link simply is not rendered for users who cannot act on it.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function mankai_website_archives_restore_url( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return '';
	}
	$routes = mankai_website_archives_routes();
	if ( ! isset( $routes[ get_post_type( $post_id ) ] ) ) {
		return '';
	}
	if ( ! current_user_can( 'delete_post', $post_id ) ) {
		return '';
	}

	return wp_nonce_url(
		admin_url( 'admin-post.php?action=mankai_website_restore_archived_post&post=' . $post_id ),
		'mankai_website_restore_archived_post_' . $post_id
	);
}

/**
 * Restore a deleted Portfolio / Offering / Blog item from its Archives screen.
 *
 * Restore only, deliberately: MkPortal's "Delete" trashes rather than permanently
 * deletes, so there is no pre-existing permanent-removal capability to mirror
 * with a second, "forever" action.
 */
function mankai_website_handle_restore_archived_post() {
	$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
	if ( $post_id < 1 ) {
		wp_die( esc_html__( 'Invalid request.', 'mankai-crm' ) );
	}
	if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'mankai_website_restore_archived_post_' . $post_id ) ) {
		wp_die( esc_html__( 'Security check failed. Please go back and try again.', 'mankai-crm' ) );
	}

	$restored = mankai_website_archives_restore( $post_id );
	if ( 'invalid' === $restored['code'] ) {
		wp_die( esc_html__( 'This item cannot be restored here.', 'mankai-crm' ) );
	}
	if ( 'forbidden' === $restored['code'] ) {
		wp_die( esc_html__( 'You do not have permission to restore this item.', 'mankai-crm' ) );
	}

	$redirect = mankai_website_archives_url(
		$restored['route'],
		'' === $restored['code'] ? array( 'mk_restored' => '1' ) : array( 'mk_error' => '1' )
	);
	if ( '' === $redirect ) {
		$redirect = admin_url( 'admin.php?page=mankai' );
	}

	wp_safe_redirect( $redirect );
	exit;
}
add_action( 'admin_post_mankai_website_restore_archived_post', 'mankai_website_handle_restore_archived_post' );

/**
 * Restore one deleted item: the checks and the restore the Restore link's handler makes after its nonce, shared with
 * the browser-drawn Archives screens (src/app/resources/website-lists.php).
 *
 * @param int $post_id Post ID.
 * @return array{code:string,route:string} `code`: '' restored, `invalid` (not an Archives type), `forbidden` (not
 *                                         its Archives screen's capability, or no `delete_post` on it) or `failed` (WordPress did not restore it); `route`:
 *                                         its Archives route ('' when invalid).
 */
function mankai_website_archives_restore( $post_id ) {
	$post_id   = (int) $post_id;
	$post_type = get_post_type( $post_id );
	$routes    = mankai_website_archives_routes();
	if ( ! $post_type || ! isset( $routes[ $post_type ] ) ) {
		return array(
			'code'  => 'invalid',
			'route' => '',
		);
	}
	if ( ! current_user_can( mankai_website_archives_capabilities()[ $post_type ] ) || ! current_user_can( 'delete_post', $post_id ) ) {
		return array(
			'code'  => 'forbidden',
			'route' => $routes[ $post_type ],
		);
	}
	return array(
		'code'  => wp_untrash_post( $post_id ) ? '' : 'failed',
		'route' => $routes[ $post_type ],
	);
}

/**
 * Trashed posts for an Archives list, healing the purge stamp as it goes.
 *
 * The mankai_website_cpt_list_query_posts() function hardcodes the live status array and excludes
 * trash on purpose, so this is a small dedicated query rather than a new branch
 * inside that one.
 *
 * @param string $post_type Post type slug.
 * @return array<int,array{post:\WP_Post,trashed_at:int}>
 */
function mankai_website_archives_query_posts( $post_type ) {
	$post_type = sanitize_key( (string) $post_type );
	$routes    = mankai_website_archives_routes();
	if ( ! isset( $routes[ $post_type ] ) ) {
		return array();
	}

	/*
	 * The get_posts() function defaults to suppress_filters, which is what an internal admin
	 * list wants: no pre_get_posts / posts_* rewriting of a trash query.
	 */
	$posts = get_posts(
		array(
			'post_type'      => $post_type,
			'post_status'    => 'trash',
			'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- the whole Archives list on one page, as before.
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		)
	);
	if ( ! is_array( $posts ) ) {
		return array();
	}

	$rows = array();
	foreach ( $posts as $post ) {
		if ( ! ( $post instanceof WP_Post ) ) {
			continue;
		}
		$pid   = (int) $post->ID;
		$stamp = get_post_meta( $pid, '_wp_trash_meta_time', true );

		/*
		 * Read the stamp for display first, then drop it: rows trashed before
		 * this feature shipped still carry one, and would otherwise be purged on
		 * the old 30-day clock. Doing it here makes the fix self-healing — every
		 * visit to an Archives page sweeps what it lists, no migration needed.
		 * Guarded, so once a list is swept the steady state costs no writes at all
		 * (get_posts has already primed the meta cache these reads hit).
		 */
		if ( '' !== (string) $stamp ) {
			mankai_website_archives_retain_trashed_post( $pid );
		}

		$rows[] = array(
			'post'       => $post,
			'trashed_at' => is_numeric( $stamp ) ? (int) $stamp : 0,
		);
	}

	return $rows;
}

/**
 * Human date for an Archives row.
 *
 * `_wp_trash_meta_time` is the precise answer but is deleted by the retention
 * above, so post_modified — which wp_trash_post() writes regardless — is the
 * durable fallback for everything trashed from now on.
 *
 * @param \WP_Post $post       Trashed post.
 * @param int      $trashed_at Purge stamp read before retention dropped it, or 0.
 * @param string   $format     A date format: '' for the site's own (what the list prints); the browser-drawn list
 *                             also asks for `Y-m-d`.
 * @return string
 */
function mankai_website_archives_row_date( WP_Post $post, $trashed_at = 0, $format = '' ) {
	$trashed_at = (int) $trashed_at;
	$format     = (string) $format;
	if ( $trashed_at > 0 ) {
		$label = '' === $format ? mankai_portal_client_date( 'long', $trashed_at ) : wp_date( $format, $trashed_at );
		if ( $label ) {
			return (string) $label;
		}
	}
	if ( '' === $format ) {
		$modified_ts = (int) get_post_timestamp( $post, 'modified' );
		return $modified_ts > 0 ? mankai_portal_client_date( 'long', $modified_ts ) : '-';
	}
	$modified = get_the_modified_date( $format, $post );
	return $modified ? (string) $modified : '-';
}
