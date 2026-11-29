<?php
/**
 * The galleries a client's own pages list (Galleries, the Overview, Activity): every gallery the
 * client gallery page would open for them, whether or not it belongs to one of their sessions. A
 * gallery made without a session, or kept on a session that is not theirs, used to appear nowhere.
 *
 * Loaded from gallery-list.php and dashboard.php; the Overview shows them.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The client's galleries in the given stages, newest first: the ones they are the client of, each
 * passed through the rule the client gallery page lets a viewer in by
 * (mankai_portal_gallery_user_can_act_as_client(), unified-gallery-data.php), so a list never shows a
 * gallery that page would refuse. Staff see only the galleries they are the client of here, as on
 * every other page of their own portal.
 *
 * @param int           $user_id  The signed-in client.
 * @param array<string> $statuses Gallery stages to include: published, delivered.
 * @param int           $limit    Most galleries returned.
 * @return array<int,array<string,mixed>> Gallery records (mankai_portal_get_gallery()).
 */
function mankai_portal_client_gallery_records( $user_id, array $statuses, $limit = 100 ) {
	$user_id = absint( $user_id );
	if ( ! $user_id || ! $statuses || ! function_exists( 'mankai_portal_list_galleries' ) || ! function_exists( 'mankai_portal_gallery_user_can_act_as_client' ) ) {
		return array();
	}
	$records = mankai_portal_list_galleries(
		array(
			'post_status'    => 'publish',
			'posts_per_page' => max( 1, absint( $limit ) ),
			'no_found_rows'  => true,
			'meta_query'     => array(
				array(
					'key'   => 'mankai_client_user_id',
					'value' => $user_id,
					'type'  => 'NUMERIC',
				),
				array(
					'key'     => 'mankai_gallery_status',
					'value'   => array_values( $statuses ),
					'compare' => 'IN',
				),
			),
		)
	);
	return array_values(
		array_filter(
			(array) $records,
			static function ( $gallery ) use ( $user_id ) {
				return mankai_portal_gallery_user_can_act_as_client( $gallery, $user_id );
			}
		)
	);
}
