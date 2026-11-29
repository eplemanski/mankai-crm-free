<?php
/**
 * Sessions list data (mankai_sessions_get_list_data(), used by the mobile sessions list): its query, the
 * attention counts, the labels, the filter state and the rows, each read in the order the list has always
 * read them.
 *
 * Loaded from sessions-page.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The list query's arguments: published sessions, one row past the list limit (B5-21), in the chosen view
 * (mankai_workspace_view_meta_query(), the same per-view meaning the desktop sessions workspace uses) and,
 * for an attention filter, only sessions that have a client. The list runs them in session-date order
 * (mankai_portal_sessions_list_date_ordered_query()); newest booking first only orders undated ones.
 *
 * @param string $view          View slug (one of mankai_workspace_sessions_provider()'s views).
 * @param string $filter_action Attention filter key, or ''.
 * @param int    $list_limit    Rows the list shows.
 * @return array<string, mixed> WP_Query arguments.
 */
function mankai_portal_sessions_list_query_args( $view, $filter_action, $list_limit ) {
	$query_args = array(
		'post_type'      => MANKAI_PORTAL_SESSION_CPT,
		'post_status'    => 'publish',
		'posts_per_page' => $list_limit + 1,
		'no_found_rows'  => true,
		'orderby'        => 'date',
		'order'          => 'DESC',
	);

	$view_meta_query = mankai_workspace_view_meta_query( mankai_workspace_sessions_provider(), $view );
	if ( $view_meta_query ) {
		$query_args['meta_query'] = $view_meta_query;
	}

	$not_upcoming = function_exists( 'mankai_portal_session_status_slugs_not_upcoming' )
		? mankai_portal_session_status_slugs_not_upcoming()
		: array( 'cancelled', 'canceled', 'no_show', 'delivered', 'completed', 'shoot_completed' );
	$shoot_values = function_exists( 'mankai_portal_session_status_query_values' )
		? mankai_portal_session_status_query_values( 'shoot_completed' )
		: array( 'shoot_completed', 'completed', 'editing', 'culling', 'awaiting_gallery' );

	if ( $filter_action ) {
		if ( ! isset( $query_args['meta_query'] ) ) {
			$query_args['meta_query'] = array();
		}
		$query_args['meta_query'][] = array(
			'key'     => 'mankai_client_user_id',
			'value'   => '0',
			'compare' => '>',
			'type'    => 'NUMERIC',
		);

		$query_args = mankai_portal_sessions_list_action_query_args( $query_args, $filter_action, $not_upcoming, $shoot_values );
	}

	return $query_args;
}

/**
 * Narrows the list query to one attention filter: needs a contract, a payment, a questionnaire or a gallery
 * delivery, overdue, or waiting on the client.
 *
 * @param array<string, mixed> $query_args    WP_Query arguments so far.
 * @param string               $filter_action Attention filter key.
 * @param string[]             $not_upcoming  Status slugs that are no longer upcoming.
 * @param string[]             $shoot_values  Stored statuses that mean the shoot is done.
 * @return array<string, mixed>
 */
function mankai_portal_sessions_list_action_query_args( $query_args, $filter_action, $not_upcoming, $shoot_values ) {
	switch ( $filter_action ) {
		case 'needs_contract':
			$query_args['meta_query'][] = array(
				'key'     => 'mankai_session_status',
				'value'   => $not_upcoming,
				'compare' => 'NOT IN',
			);
			$query_args['meta_query'][] = array(
				'relation' => 'OR',
				array(
					'key'     => 'mankai_contract_signed',
					'value'   => '0',
					'compare' => '=',
				),
				array(
					'key'     => 'mankai_contract_signed',
					'compare' => 'NOT EXISTS',
				),
			);
			break;
		case 'needs_payment':
			$query_args['meta_query'][] = array(
				'key'     => 'mankai_session_status',
				'value'   => $not_upcoming,
				'compare' => 'NOT IN',
			);
			$query_args['meta_query'][] = array(
				'relation' => 'OR',
				array(
					'key'     => 'mankai_retainer_paid',
					'value'   => '0',
					'compare' => '=',
				),
				array(
					'key'     => 'mankai_retainer_paid',
					'compare' => 'NOT EXISTS',
				),
			);
			$query_args['meta_query'][] = array(
				'key'     => 'mankai_retainer_amount',
				'value'   => '0',
				'compare' => '>',
				'type'    => 'NUMERIC',
			);
			break;
		case 'needs_questionnaire':
			$query_args['meta_query'][] = array(
				'key'     => 'mankai_session_status',
				'value'   => $not_upcoming,
				'compare' => 'NOT IN',
			);
			$query_args['meta_query'][] = array(
				'key'     => '_mankai_questionnaire_form_id',
				'compare' => 'EXISTS',
			);
			$query_args['meta_query'][] = array(
				'relation' => 'OR',
				array(
					'key'     => 'mankai_questionnaire_completed',
					'value'   => '0',
					'compare' => '=',
				),
				array(
					'key'     => 'mankai_questionnaire_completed',
					'compare' => 'NOT EXISTS',
				),
			);
			break;
		case 'overdue':
			$query_args['meta_query'][] = array(
				'key'     => '_mankai_fin_due',
				'value'   => '0',
				'compare' => '>',
				'type'    => 'NUMERIC',
			);
			break;
		case 'needs_gallery_delivery':
			$query_args['meta_query'][] = array(
				'key'     => 'mankai_session_status',
				'value'   => $shoot_values,
				'compare' => 'IN',
			);
			break;
		case 'pending_action_requests':
			$card_sids              = function_exists( 'mankai_portal_post_ids_with_open_custom_cards' )
				? mankai_portal_post_ids_with_open_custom_cards()
				: array();
			$query_args['post__in'] = $card_sids ? array_map( 'absint', $card_sids ) : array( 0 );
			break;
	}

	return $query_args;
}

/**
 * Narrows the list query to a search: sessions whose title matches or whose client's name or email does,
 * kept inside the ids an attention filter already chose.
 *
 * @param array<string, mixed> $query_args  WP_Query arguments so far.
 * @param string               $search_term Search text, or ''.
 * @return array<string, mixed>
 */
function mankai_portal_sessions_list_search_query_args( $query_args, $search_term ) {
	if ( $search_term ) {
		$title_ids = get_posts(
			array(
				'post_type'      => MANKAI_PORTAL_SESSION_CPT,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				's'              => $search_term,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		$client_ids    = array();
		$user_search   = new WP_User_Query(
			array(
				'search'         => '*' . $search_term . '*',
				'search_columns' => array( 'display_name', 'user_email' ),
				'fields'         => 'ID',
				'number'         => 20,
			)
		);
		$matched_users = $user_search->get_results();
		if ( ! empty( $matched_users ) ) {
			$client_ids = get_posts(
				array(
					'post_type'      => MANKAI_PORTAL_SESSION_CPT,
					'post_status'    => 'publish',
					'posts_per_page' => 100,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_query'     => array(
						array(
							'key'     => 'mankai_client_user_id',
							'value'   => array_map( 'intval', $matched_users ),
							'compare' => 'IN',
							'type'    => 'NUMERIC',
						),
					),
				)
			);
		}

		$merged_ids = array_unique( array_merge( $title_ids, $client_ids ) );
		if ( ! empty( $query_args['post__in'] ) ) {
			$merged_ids = array_values( array_intersect( array_map( 'absint', $merged_ids ), array_map( 'absint', $query_args['post__in'] ) ) );
		}
		if ( empty( $merged_ids ) ) {
			$merged_ids = array( 0 );
		}
		$query_args['post__in'] = $merged_ids;
	}

	return $query_args;
}

/**
 * Runs the list query in session-date order: upcoming sessions soonest first, then past ones most recent
 * first, then the ones with no date (newest booking first). Each part asks only for the rows still
 * missing, so the look-ahead row (B5-21) still tells whether sessions were left out.
 *
 * @param array<string, mixed> $query_args WP_Query arguments (status tab, attention filter, search).
 * @param int                  $list_limit Rows the list shows.
 * @return WP_Query The first part's query, holding every part's posts in list order.
 */
function mankai_portal_sessions_list_date_ordered_query( $query_args, $list_limit ) {
	$today = current_time( 'Y-m-d' );
	$parts = array(
		array(
			'clause' => array(
				'key'     => 'mankai_session_date',
				'value'   => $today,
				'compare' => '>=',
				'type'    => 'DATE',
			),
			'order'  => 'ASC',
		),
		array(
			'clause' => array(
				'key'     => 'mankai_session_date',
				'value'   => $today,
				'compare' => '<',
				'type'    => 'DATE',
			),
			'order'  => 'DESC',
		),
		array(
			'clause' => array(
				'relation' => 'OR',
				array(
					'key'     => 'mankai_session_date',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => 'mankai_session_date',
					'value'   => '^[0-9]{4}-[0-9]{2}-[0-9]{2}',
					'compare' => 'NOT REGEXP',
				),
			),
			'order'  => '',
		),
	);

	$q     = null;
	$posts = array();
	foreach ( $parts as $part ) {
		$want = $list_limit + 1 - count( $posts );
		if ( $want < 1 ) {
			break;
		}
		$args                               = $query_args;
		$args['posts_per_page']             = $want;
		$args['meta_query']                 = isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array();
		$args['meta_query']['cp_list_date'] = $part['clause'];
		if ( '' !== $part['order'] ) {
			$args['orderby'] = array(
				'cp_list_date' => $part['order'],
				'ID'           => $part['order'],
			);
		}
		$part_q = new WP_Query( $args );
		$q      = $q ? $q : $part_q;
		$posts  = array_merge( $posts, mankai_portal_sessions_list_sort_by_time( $part_q->posts, $part['order'] ) );
	}

	$q->posts      = $posts;
	$q->post_count = count( $posts );
	return $q;
}

/**
 * Puts one part's sessions in time order within each day (its query sorts by day only), in the part's
 * direction: soonest first for upcoming, most recent first for past.
 *
 * @param WP_Post[] $posts Sessions of one part.
 * @param string    $order 'ASC', 'DESC', or '' to keep the order they came in.
 * @return WP_Post[]
 */
function mankai_portal_sessions_list_sort_by_time( $posts, $order ) {
	if ( '' === $order || count( $posts ) < 2 ) {
		return $posts;
	}
	$keys = array();
	foreach ( $posts as $p ) {
		$date_raw       = get_post_meta( $p->ID, 'mankai_session_date', true );
		$keys[ $p->ID ] = mankai_portal_normalize_stored_civil_ymd( $date_raw ) . ' '
			. mankai_portal_normalize_stored_civil_hi( $date_raw, get_post_meta( $p->ID, 'mankai_session_time', true ) );
	}
	usort(
		$posts,
		static function ( $a, $b ) use ( $keys, $order ) {
			$cmp = strcmp( $keys[ $a->ID ], $keys[ $b->ID ] );
			$cmp = 0 !== $cmp ? $cmp : $a->ID <=> $b->ID;
			return 'DESC' === $order ? -$cmp : $cmp;
		}
	);
	return $posts;
}

/**
 * Runs the list query (mankai_portal_sessions_list_date_ordered_query()), drops the look-ahead row (B5-21),
 * then applies the attention filters a meta query can't express (overdue, gallery delivery, waiting on
 * the client).
 *
 * @param array<string, mixed> $query_args    WP_Query arguments.
 * @param int                  $list_limit    Rows the list shows.
 * @param string               $filter_action Attention filter key, or ''.
 * @return array{0: WP_Query, 1: bool} The query, and whether older sessions exist past the limit.
 */
function mankai_portal_sessions_list_query( $query_args, $list_limit, $filter_action ) {
	$q = mankai_portal_sessions_list_date_ordered_query( $query_args, $list_limit );

	// B5-21: drop the look-ahead row before any post-filter, row or count reads $q.
	$truncated = is_array( $q->posts ) && count( $q->posts ) > $list_limit;
	if ( $truncated ) {
		$q->posts      = array_slice( $q->posts, 0, $list_limit );
		$q->post_count = count( $q->posts );
	}

	if ( 'overdue' === $filter_action && ! empty( $q->posts ) && function_exists( 'mankai_portal_is_overdue' ) ) {
		$q->posts      = array_values(
			array_filter(
				$q->posts,
				function ( $p ) {
					return mankai_portal_is_overdue( $p->ID );
				}
			)
		);
		$q->post_count = count( $q->posts );
	}

	if ( 'needs_gallery_delivery' === $filter_action && ! empty( $q->posts ) ) {
		$q->posts      = array_filter(
			$q->posts,
			function ( $p ) {
				$gid = (int) get_post_meta( $p->ID, 'mankai_gallery_id', true );
				if ( ! $gid ) {
					return false; }
				if ( 'delivered' === (string) get_post_meta( $gid, 'mankai_gallery_status', true ) ) {
					return false;
				}
				return ! ( function_exists( 'mankai_portal_gallery_requires_selection_submit_before_deliver' )
				&& mankai_portal_gallery_requires_selection_submit_before_deliver( $gid ) );
			}
		);
		$q->post_count = count( $q->posts );
	}

	if ( 'pending_action_requests' === $filter_action && ! empty( $q->posts ) && function_exists( 'mankai_portal_post_has_open_custom_card' ) ) {
		$q->posts      = array_values(
			array_filter(
				$q->posts,
				function ( $p ) {
					return mankai_portal_post_has_open_custom_card( $p->ID );
				}
			)
		);
		$q->post_count = count( $q->posts );
	}

	return array( $q, $truncated );
}

/**
 * The studio's session types (from the portal foundation settings, and keyed by type) and the status colours.
 *
 * @return array<string, mixed> settings, session_types, type_data_map and status_color_map.
 */
function mankai_portal_sessions_list_type_data() {
	$settings      = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$session_types = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
	$type_data_map = array();
	foreach ( $session_types as $st ) {
		$stkey = sanitize_key( (string) ( $st['key'] ?? '' ) );
		if ( $stkey ) {
			$type_data_map[ $stkey ] = $st;
		}
	}

	$status_color_map = array(
		'payment_pending' => '#b45309',
		'booked'          => '#1d4ed8',
		'shoot_completed' => '#0f766e',
		'delivered'       => '#166534',
		'cancelled'       => '#dc2626',
		'no_show'         => '#b45309',
	);

	return array(
		'settings'         => $settings,
		'session_types'    => $session_types,
		'type_data_map'    => $type_data_map,
		'status_color_map' => $status_color_map,
	);
}

/**
 * The list's links: new quote, new session (the quick session hub when sessions are on), the list itself and
 * the search form's action.
 *
 * @return array<string, mixed> quote_url, is_photo_list, add_session_q, add_session_url, base_url,
 *                              search_use_portal and search_action.
 */
function mankai_portal_sessions_list_urls() {
	$quote_url         = function_exists( 'mankai_quote_portal_new_quote_url' )
		? esc_url( mankai_quote_portal_new_quote_url() )
		: ( ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
			? esc_url( mankai_admin_portal_url( 'quotes', array( 'cp_quote_pick' => 1 ) ) )
			: esc_url(
				add_query_arg(
					array(
						'page'          => 'mankai-crm-menu-quotes',
						'cp_quote_pick' => 1,
					),
					admin_url( 'admin.php' )
				)
			) );
	$is_photo_list     = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
	$add_session_q     = $is_photo_list ? array( 'cp_quick_session' => '1' ) : array( 'cp_add_session' => '1' );
	$add_session_url   = esc_url( mankai_admin_portal_url( 'sessions', $add_session_q ) );
	$base_url          = mankai_admin_portal_url( 'sessions' );
	$search_use_portal = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );
	$search_action     = $search_use_portal ? mankai_admin_portal_url( 'sessions' ) : admin_url( 'admin.php' );

	return array(
		'quote_url'         => $quote_url,
		'is_photo_list'     => $is_photo_list,
		'add_session_q'     => $add_session_q,
		'add_session_url'   => $add_session_url,
		'base_url'          => $base_url,
		'search_use_portal' => $search_use_portal,
		'search_action'     => $search_action,
	);
}

/**
 * How many sessions each attention filter would show, counted over up to 200 active sessions that have a
 * client.
 *
 * @return array<string, mixed> all_active_ids and action_counts.
 */
function mankai_portal_sessions_list_action_counts() {
	// Filter counts (rendered inside page toolbar below).
	$all_active_ids = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_SESSION_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 200,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array(
				array(
					'key'     => 'mankai_session_status',
					'value'   => function_exists( 'mankai_portal_session_status_slugs_not_upcoming' )
						? mankai_portal_session_status_slugs_not_upcoming()
						: array( 'cancelled', 'canceled', 'no_show', 'delivered', 'completed', 'shoot_completed' ),
					'compare' => 'NOT IN',
				),
				array(
					'key'     => 'mankai_client_user_id',
					'value'   => '0',
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
			),
		)
	);
	if ( ! empty( $all_active_ids ) ) {
		update_meta_cache( 'post', $all_active_ids );
	}
	$action_counts   = array(
		'needs_contract'          => 0,
		'needs_payment'           => 0,
		'needs_questionnaire'     => 0,
		'overdue'                 => 0,
		'needs_gallery_delivery'  => 0,
		'pending_action_requests' => 0,
	);
	$open_card_posts = function_exists( 'mankai_portal_post_ids_with_open_custom_cards' )
		? array_fill_keys( mankai_portal_post_ids_with_open_custom_cards(), true )
		: array();
	foreach ( $all_active_ids as $aid ) {
		$signed = get_post_meta( $aid, 'mankai_contract_signed', true );
		if ( ( empty( $signed ) || '0' === (string) $signed )
			&& ( ! function_exists( 'mankai_portal_session_is_contract_required' ) || mankai_portal_session_is_contract_required( $aid ) ) ) {
			++$action_counts['needs_contract'];
		}
		$ret_amt = (float) get_post_meta( $aid, 'mankai_retainer_amount', true );
		if ( $ret_amt > 0 ) {
			$ret_paid = get_post_meta( $aid, 'mankai_retainer_paid', true );
			if ( empty( $ret_paid ) || '0' === (string) $ret_paid ) {
				++$action_counts['needs_payment'];
			}
		}
		$q_form = get_post_meta( $aid, '_mankai_questionnaire_form_id', true );
		if ( $q_form ) {
			$q_done = get_post_meta( $aid, 'mankai_questionnaire_completed', true );
			if ( empty( $q_done ) || '0' === (string) $q_done ) {
				++$action_counts['needs_questionnaire'];
			}
		}
		if ( isset( $open_card_posts[ (int) $aid ] ) ) {
			++$action_counts['pending_action_requests'];
		}
	}
	$action_counts = mankai_portal_sessions_list_overdue_and_delivery_counts( $action_counts );

	return array(
		'all_active_ids' => $all_active_ids,
		'action_counts'  => $action_counts,
	);
}

/**
 * Adds the overdue count (up to 200 sessions with a balance due) and the gallery delivery count (up to 100
 * shot sessions whose gallery is not delivered and waits on no client selection).
 *
 * @param array<string, int> $action_counts Sessions per attention filter so far.
 * @return array<string, int>
 */
function mankai_portal_sessions_list_overdue_and_delivery_counts( $action_counts ) {
	$unpaid_ids = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_SESSION_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 200,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array(
				array(
					'key'     => '_mankai_fin_due',
					'value'   => '0',
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
				array(
					'key'     => 'mankai_client_user_id',
					'value'   => '0',
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
			),
		)
	);
	foreach ( $unpaid_ids as $uid ) {
		if ( function_exists( 'mankai_portal_is_overdue' ) && mankai_portal_is_overdue( $uid ) ) {
			++$action_counts['overdue'];
		}
	}
	$completed_ids = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_SESSION_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array(
				array(
					'key'     => 'mankai_session_status',
					'value'   => function_exists( 'mankai_portal_session_status_query_values' )
						? mankai_portal_session_status_query_values( 'shoot_completed' )
						: array( 'shoot_completed', 'completed', 'editing', 'culling', 'awaiting_gallery' ),
					'compare' => 'IN',
				),
				array(
					'key'     => 'mankai_client_user_id',
					'value'   => '0',
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
			),
		)
	);
	foreach ( $completed_ids as $cid ) {
		$gid = (int) get_post_meta( $cid, 'mankai_gallery_id', true );
		if ( $gid ) {
			$gs = (string) get_post_meta( $gid, 'mankai_gallery_status', true );
			if ( 'delivered' !== $gs
				&& ! ( function_exists( 'mankai_portal_gallery_requires_selection_submit_before_deliver' )
					&& mankai_portal_gallery_requires_selection_submit_before_deliver( $gid ) ) ) {
				++$action_counts['needs_gallery_delivery'];
			}
		}
	}

	return $action_counts;
}

/**
 * The attention filters' and status tabs' labels, and whether any attention filter has sessions.
 *
 * @param array<string, int> $action_counts Sessions per attention filter.
 * @return array<string, mixed> action_labels, has_action_counts and pill_statuses, in the list data's order.
 */
function mankai_portal_sessions_list_labels( $action_counts ) {
	$has_action_counts = array_sum( $action_counts ) > 0;
	$action_labels     = array(
		'needs_contract'          => __( 'Needs contract', 'mankai-crm' ),
		'needs_payment'           => __( 'Awaiting payment', 'mankai-crm' ),
		'needs_questionnaire'     => __( 'Questionnaire pending', 'mankai-crm' ),
		'overdue'                 => __( 'Overdue', 'mankai-crm' ),
		'needs_gallery_delivery'  => __( 'Needs gallery delivery', 'mankai-crm' ),
		'pending_action_requests' => __( 'Waiting on client', 'mankai-crm' ),
	);

	$pill_statuses = array(
		''                => __( 'All', 'mankai-crm' ),
		'payment_pending' => __( 'Payment pending', 'mankai-crm' ),
		'booked'          => __( 'Booked', 'mankai-crm' ),
		'shoot_completed' => __( 'Shoot completed', 'mankai-crm' ),
		'delivered'       => __( 'Delivered', 'mankai-crm' ),
		'cancelled'       => __( 'Cancelled', 'mankai-crm' ),
		'no_show'         => __( 'No-shows', 'mankai-crm' ),
	);

	return array(
		'action_labels'     => $action_labels,
		'has_action_counts' => $has_action_counts,
		'pill_statuses'     => $pill_statuses,
	);
}

/**
 * The filters panel's state: which filters are on, how many, its label, and whether the shell command bar
 * carries the list's controls.
 *
 * @param string $filter_status     Status tab, or ''.
 * @param string $search_term       Search text, or ''.
 * @param string $filter_action     Attention filter key, or ''.
 * @param bool   $search_use_portal Whether the list runs inside the admin portal.
 * @return array<string, mixed>
 */
function mankai_portal_sessions_list_filter_state( $filter_status, $search_term, $filter_action, $search_use_portal ) {
	$filters_query_active = ( '' !== (string) $filter_status ) || ( '' !== (string) $filter_action );
	$filters_open_attr    = ( $filters_query_active || ( '' !== (string) $search_term ) ) ? ' open' : '';
	$n_filter_dims        = ( '' !== (string) $filter_status ? 1 : 0 ) + ( '' !== (string) $filter_action ? 1 : 0 );
	$filters_notice_count = $n_filter_dims + ( '' !== (string) $search_term ? 1 : 0 );
	$show_clear_row       = $filters_query_active || ( '' !== (string) $search_term );
	$filters_summary_aria = ( $filters_notice_count > 0 )
		? sprintf(
			/* translators: %d: number of active list filters (e.g. status + attention + search). */
			__( 'Filters, %d active', 'mankai-crm' ),
			$filters_notice_count
		)
		: __( 'Filters', 'mankai-crm' );

	$sessions_shell_bar_active = $search_use_portal && function_exists( 'mankai_admin_portal_set_context_command_bar' );

	return array(
		'filters_query_active'      => $filters_query_active,
		'filters_open_attr'         => $filters_open_attr,
		'n_filter_dims'             => $n_filter_dims,
		'filters_notice_count'      => $filters_notice_count,
		'show_clear_row'            => $show_clear_row,
		'filters_summary_aria'      => $filters_summary_aria,
		'sessions_shell_bar_active' => $sessions_shell_bar_active,
	);
}

/**
 * The list's filters as query args, carried into each row's link so its Back returns to the same list.
 *
 * @param string $view          View slug, or '' (the default view, 'upcoming', is left off the URL).
 * @param string $search_term   Search text, or ''.
 * @param string $filter_action Attention filter key, or ''.
 * @return array<string, string>
 */
function mankai_portal_sessions_list_ctx( $view, $search_term, $filter_action ) {
	$list_ctx = array();
	if ( $view && 'upcoming' !== $view ) {
		$list_ctx['cp_view'] = $view;
	}
	if ( $search_term ) {
		$list_ctx['cp_search'] = $search_term;
	}
	if ( $filter_action ) {
		$list_ctx['cp_filter_action'] = $filter_action;
	}

	return $list_ctx;
}

/**
 * One row per listed session: its title, client, date and time, status and link.
 *
 * @param WP_Query              $q        The list query.
 * @param array<string, string> $list_ctx The list's filters, for each row's link.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_sessions_list_rows( $q, $list_ctx ) {
	$rows = array();
	foreach ( $q->posts as $p ) {
		$sid            = (int) $p->ID;
		$client_id      = (int) get_post_meta( $sid, 'mankai_client_user_id', true );
		$client         = $client_id ? get_user_by( 'id', $client_id ) : null;
		$client_display = $client ? (string) $client->display_name : __( 'Unassigned', 'mankai-crm' );
		$raw_status     = function_exists( 'mankai_portal_session_status_display_slug' )
			// phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- moved unchanged (sweep 5).
			? mankai_portal_session_status_display_slug( (string) ( get_post_meta( $sid, 'mankai_session_status', true ) ?: 'booked' ) )
			// phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- moved unchanged (sweep 5).
			: sanitize_key( (string) ( get_post_meta( $sid, 'mankai_session_status', true ) ?: 'booked' ) );
		$status_lbl  = mankai_get_session_status_label( $raw_status );
		$sdate_raw   = (string) get_post_meta( $sid, 'mankai_session_date', true );
		$stime_raw   = (string) get_post_meta( $sid, 'mankai_session_time', true );
		$sdur_raw    = absint( get_post_meta( $sid, 'mankai_session_duration', true ) );
		$sdate_lbl   = $sdate_raw ? mankai_portal_client_date_wall( 'short_year', strtotime( $sdate_raw ) ) : '-';
		$stime_range = function_exists( 'mankai_portal_format_session_time_range' ) ? mankai_portal_format_session_time_range( $stime_raw, $sdur_raw ) : '';
		if ( $stime_range && $sdate_raw ) {
			$sdate_lbl .= ' · ' . $stime_range;
		}
		$view_url = mankai_admin_portal_url( 'sessions', array_merge( $list_ctx, array( 'cp_session_id' => $sid ) ) );
		$rows[]   = array(
			'id'           => $sid,
			'title'        => get_the_title( $sid ),
			'client_name'  => $client_display,
			'date_display' => $sdate_lbl,
			'status_raw'   => $raw_status,
			'status_label' => $status_lbl,
			'url'          => $view_url,
		);
	}

	return $rows;
}
