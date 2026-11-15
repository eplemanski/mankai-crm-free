<?php
/**
 * The Archives kind of the `website-lists` resource: deleted blog posts, portfolio posts and session groups
 * (src/features/website/archives.php), and Restore.
 *
 * The list is the page's own query, mankai_website_archives_query_posts(), which also drops the purge stamp of
 * each row it lists (the page does that on every visit, so a page load drawn by the browser does it too). Restore
 * goes through mankai_website_archives_restore(), the function the page's Restore link handler calls, and answers
 * the list as it now is with the page's notice.
 *
 * Read from website-lists.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Archives list as it is now, with what the page draws around it.
 *
 * @param array<string,string> $route  The route (mankai_app_website_lists_route()).
 * @param string               $notice `restored`, `error` or '' (the page's mk_restored and mk_error).
 * @return array<string,mixed>
 */
function mankai_app_website_archives_answer( array $route, $notice ) {
	$rows = array();
	foreach ( mankai_website_archives_query_posts( $route['post_type'] ) as $row ) {
		if ( isset( $row['post'] ) && $row['post'] instanceof WP_Post ) {
			$rows[] = mankai_app_shape_website_archives_row( $row['post'], (int) ( $row['trashed_at'] ?? 0 ) );
		}
	}
	return mankai_app_ok(
		$rows,
		array(
			'kind'   => 'archives',
			'close'  => mankai_app_url( mankai_admin_portal_url( $route['list'] ) ),
			'notice' => mankai_app_website_archives_notice( $notice ),
			// The flag the page's redirect puts in the address after a restore ('' for none), and every flag the
			// list's address can carry (the redirect leaves only the new one).
			'flag'   => array(
				'restored' => 'mk_restored',
				'error'    => 'mk_error',
			)[ (string) $notice ] ?? '',
			'flags'  => array( 'mk_restored', 'mk_error' ),
		)
	);
}

/**
 * The notice the page prints for its address flag.
 *
 * @param string $notice `restored`, `error` or ''.
 * @return array{tone:string,text:string}|null
 */
function mankai_app_website_archives_notice( $notice ) {
	if ( 'restored' === $notice ) {
		return array(
			'tone' => 'success',
			'text' => __( 'Item restored. You will find it back in the list as a draft or with its previous status.', 'mankai-crm' ),
		);
	}
	if ( 'error' === $notice ) {
		return array(
			'tone' => 'error',
			'text' => __( 'That item could not be restored.', 'mankai-crm' ),
		);
	}
	return null;
}

/**
 * One deleted item, as its row prints it.
 *
 * @param WP_Post $post       The trashed post.
 * @param int     $trashed_at Its purge stamp as the list read it (0 once dropped).
 * @return array{id:int,version:string,title:string,deleted:array{raw:string,text:string},urls:array{restore:string},may:array{restore:bool}}
 */
function mankai_app_shape_website_archives_row( WP_Post $post, $trashed_at ) {
	$title   = (string) get_the_title( $post );
	$restore = mankai_website_archives_restore_url( (int) $post->ID );
	$raw     = mankai_website_archives_row_date( $post, $trashed_at, 'Y-m-d' );
	return array(
		'id'      => (int) $post->ID,
		'version' => mankai_app_website_archives_row_version( $post ),
		'title'   => '' !== trim( $title ) ? $title : __( '(Untitled)', 'mankai-crm' ),
		'deleted' => array(
			'raw'  => 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ? $raw : '',
			'text' => mankai_website_archives_row_date( $post, $trashed_at ),
		),
		'urls'    => array( 'restore' => mankai_app_url( $restore ) ),
		'may'     => array( 'restore' => '' !== $restore ),
	);
}

/**
 * An item's version: changes when it is restored, deleted again or edited.
 *
 * @param WP_Post $post The post.
 * @return string
 */
function mankai_app_website_archives_row_version( WP_Post $post ) {
	return mankai_app_version_of( array( (int) $post->ID, (string) $post->post_status, (string) $post->post_modified_gmt ) );
}

/**
 * Restore one item of the route's type, at the version the screen showed.
 *
 * @param array<string,string> $route   The route.
 * @param int                  $id      The item.
 * @param string               $version The version from its row.
 * @return array<string,mixed> The list as it now is, with the page's notice; or a refusal.
 */
function mankai_app_website_archives_restore( array $route, $id, $version ) {
	$post = $id > 0 ? get_post( $id ) : null;
	if ( ! ( $post instanceof WP_Post ) || $route['post_type'] !== $post->post_type ) {
		return mankai_app_fail( 'not_found' );
	}
	if ( '' === $version ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	if ( 'trash' !== $post->post_status || mankai_app_website_archives_row_version( $post ) !== $version ) {
		$now = 'trash' === $post->post_status ? mankai_app_shape_website_archives_row( $post, 0 ) : null;
		return null === $now ? mankai_app_fail( 'not_found' ) : mankai_app_fail( 'conflict', '', array(), array( 'current' => $now ) );
	}
	$done = mankai_website_archives_restore( $id );
	if ( 'forbidden' === $done['code'] ) {
		return mankai_app_fail( 'forbidden' );
	}
	if ( 'invalid' === $done['code'] ) {
		return mankai_app_fail( 'not_found' );
	}
	return mankai_app_website_archives_answer( $route, '' === $done['code'] ? 'restored' : 'error' );
}
