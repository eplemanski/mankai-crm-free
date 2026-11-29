<?php
/**
 * Print Shop workspace - data layer.
 *
 * Snapshot-based list source for the Print Shop workspace. Print orders are
 * mankai_crm_payment posts tagged payment_category=print_order; one cached scan
 * powers the production lanes (new / awaiting payment / in production /
 * ready / delivered), the problem + archived lanes, status and attention
 * filters, search, row rendering, and group labels.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_WS_PORDERS_SNAPSHOT_KEY' ) ) {
	define( 'MANKAI_WS_PORDERS_SNAPSHOT_KEY', 'mankai_ws_porders_snapshot' );
}

/**
 * Days an order may sit in a production lane untouched before it counts as slow.
 *
 * @return int
 */
function mankai_workspace_porders_stale_days() {
	return 7;
}

/**
 * Statuses that mean "in the production pipeline" (not yet out the door).
 *
 * @return array<string>
 */
function mankai_workspace_porders_production_statuses() {
	return array( 'paid', 'processing', 'printing', 'ready_to_ship', 'pickup' );
}

/**
 * Drop the cached print orders snapshot (called from mankai_workspace_invalidate_counts).
 */
function mankai_workspace_porders_invalidate_snapshot() {
	delete_transient( MANKAI_WS_PORDERS_SNAPSHOT_KEY );
	$GLOBALS['mankai_ws_porders_snapshot'] = null;
}

/**
 * Normalize one stored line item (legacy or unified catalog shape) into a
 * single render-ready shape.
 *
 * @param array $item       Raw stored item.
 * @param int   $order_id   Payment post ID (sign card URLs late).
 * @param int   $line_index 0-based fallback when print_line_id is missing.
 * @return array{name:string,size:string,qty:int,unit:float,total:float,thumb:string,aid:int,vars:string}|null
 */
function mankai_workspace_porders_normalize_item( $item, $order_id = 0, $line_index = 0 ) {
	if ( ! is_array( $item ) ) {
		return null;
	}

	$name = sanitize_text_field( (string) ( $item['product_name'] ?? '' ) );
	if ( '' === $name ) {
		$name = __( 'Print item', 'mankai-crm' );
	}

	$qty  = max( 1, absint( $item['qty'] ?? 1 ) );
	$unit = isset( $item['unit_price'] ) ? (float) $item['unit_price'] : (float) ( $item['price'] ?? 0 );
	// Legacy rows store the line total in `price`; unified rows store unit price + computed `price`.
	$total = isset( $item['price'] ) ? (float) $item['price'] : $unit * $qty;
	if ( $total <= 0 && $unit > 0 ) {
		$total = $unit * $qty;
	}

	$size = sanitize_text_field( (string) ( $item['size_label'] ?? '' ) );
	if ( '' === $size && ! empty( $item['size_w'] ) && ! empty( $item['size_h'] ) ) {
		$size = (float) $item['size_w'] . '" x ' . (float) $item['size_h'] . '"';
	}

	$vars = array();
	if ( ! empty( $item['options_label'] ) ) {
		// Names as ordered (orders from the print shops since 2026-09-24).
		$vars[] = sanitize_text_field( (string) $item['options_label'] );
	} elseif ( ! empty( $item['shop_id'] ) && function_exists( 'mankai_portal_print_shop_options_label' ) ) {
		// Earlier shop orders stored option ids: show their current names.
		$vars[] = mankai_portal_print_shop_options_label( (string) $item['shop_id'], (string) ( $item['variations']['finish'] ?? '' ), (string) ( $item['variations']['frame_type'] ?? '' ) );
	} elseif ( ! empty( $item['variations'] ) && is_array( $item['variations'] ) ) {
		foreach ( $item['variations'] as $vv ) {
			$vv = sanitize_text_field( (string) ( is_array( $vv ) ? ( $vv['label'] ?? '' ) : $vv ) );
			if ( '' !== $vv ) {
				$vars[] = $vv;
			}
		}
	}

	$aid   = absint( $item['attachment_id'] ?? 0 );
	$thumb = '';
	if ( $order_id && function_exists( 'mankai_print_item_card_url' ) ) {
		$thumb = (string) mankai_print_item_card_url( $order_id, $item, $line_index );
	}
	if ( '' === $thumb && $aid > 0 && function_exists( 'mankai_private_media_delivery_url' ) ) {
		$thumb = (string) mankai_private_media_delivery_url( $aid );
	} elseif ( '' === $thumb && $aid > 0 ) {
		$thumb = (string) wp_get_attachment_image_url( $aid, 'thumbnail' );
	}
	// Prefer attachment-bound delivery; ignore stored permanent upload paths for private media.
	if ( '' === $thumb && ! empty( $item['thumb_url'] ) ) {
		$stored = esc_url_raw( (string) $item['thumb_url'] );
		if ( $aid > 0 && function_exists( 'mankai_private_media_is_private' ) && mankai_private_media_is_private( $aid ) ) {
			$stored = '';
		}
		$thumb = $stored;
	}

	return array(
		'name'  => $name,
		'size'  => $size,
		'qty'   => $qty,
		'unit'  => $unit,
		'total' => $total,
		'thumb' => $thumb,
		'aid'   => $aid,
		'vars'  => implode( ', ', $vars ),
	);
}

/**
 * Normalized line items for one order.
 *
 * @param int $pid Order (payment post) ID.
 * @return array<int,array>
 */
function mankai_workspace_porders_items( $pid ) {
	$raw = get_post_meta( absint( $pid ), 'mankai_print_order_items', true );
	$out = array();
	foreach ( (array) $raw as $idx => $item ) {
		$norm = mankai_workspace_porders_normalize_item( $item, absint( $pid ), (int) $idx );
		if ( $norm ) {
			$out[] = $norm;
		}
	}
	return $out;
}

/**
 * Short product summary for list rows: first item (+ size), then "+N more".
 *
 * @param array<int,array> $items Normalized items.
 * @return string
 */
function mankai_workspace_porders_product_summary( array $items ) {
	if ( empty( $items ) ) {
		return __( 'No items', 'mankai-crm' );
	}
	$first = $items[0]['name'] . ( '' !== $items[0]['size'] ? ' ' . $items[0]['size'] : '' );
	$extra = count( $items ) - 1;
	if ( $extra > 0 ) {
		return sprintf(
			/* translators: 1: first product name, 2: number of additional items */
			__( '%1$s +%2$d more', 'mankai-crm' ),
			$first,
			$extra
		);
	}
	if ( $items[0]['qty'] > 1 ) {
		return $first . ' x' . $items[0]['qty'];
	}
	return $first;
}

/**
 * Ordered snapshot of all print orders (compact per-record arrays).
 *
 * Record shape:
 * id, uid, cn (client name), ce (client email), st (status slug),
 * amt (net paid), ref (refund total), cur, gal (gallery id), galn (gallery
 * title), ic (item count), ps (product summary), pn (product names, search),
 * th (thumb URL), rush, prob, pnote, arch (0/1 flags), sm (ship mode),
 * sa (ship-to summary), trk (has tracking), paidts, crt, mod (timestamps).
 *
 * @return array{built:int,records:array<int,array>}
 */
function mankai_workspace_porders_snapshot() {
	if ( isset( $GLOBALS['mankai_ws_porders_snapshot'] ) && is_array( $GLOBALS['mankai_ws_porders_snapshot'] ) ) {
		return $GLOBALS['mankai_ws_porders_snapshot'];
	}

	$cached = get_transient( MANKAI_WS_PORDERS_SNAPSHOT_KEY );
	if ( is_array( $cached ) && isset( $cached['records'], $cached['built'] ) ) {
		$GLOBALS['mankai_ws_porders_snapshot'] = $cached;
		return $cached;
	}

	global $wpdb;
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT p.ID
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} m ON (m.post_id = p.ID AND m.meta_key = 'mankai_payment_category' AND m.meta_value = 'print_order')
			WHERE p.post_type = %s AND p.post_status = 'publish'
			ORDER BY p.post_date DESC
			LIMIT 2000",
			MANKAI_PORTAL_PAYMENT_CPT
		)
	);
	$ids = array_map( 'absint', (array) $ids );

	foreach ( array_chunk( $ids, 200 ) as $chunk ) {
		update_meta_cache( 'post', $chunk );
	}

	// Batch client users for names/emails.
	$uids = array();
	foreach ( $ids as $pid ) {
		$uid = (int) get_post_meta( $pid, 'mankai_client_user_id', true );
		if ( $uid > 0 ) {
			$uids[] = $uid;
		}
	}
	$users_by_id = array();
	if ( ! empty( $uids ) ) {
		$uq = new WP_User_Query(
			array(
				'include' => array_unique( $uids ),
				'fields'  => 'all',
			)
		);
		foreach ( (array) $uq->get_results() as $u ) {
			$users_by_id[ (int) $u->ID ] = $u;
		}
	}

	$rush_key  = defined( 'MANKAI_PRINT_ORDER_RUSH_META' ) ? MANKAI_PRINT_ORDER_RUSH_META : 'mankai_print_order_rush';
	$prob_key  = defined( 'MANKAI_PRINT_ORDER_PROBLEM_META' ) ? MANKAI_PRINT_ORDER_PROBLEM_META : 'mankai_print_order_problem';
	$pnote_key = defined( 'MANKAI_PRINT_ORDER_PROBLEM_NOTE_META' ) ? MANKAI_PRINT_ORDER_PROBLEM_NOTE_META : 'mankai_print_order_problem_note';
	$arch_key  = defined( 'MANKAI_PRINT_ORDER_ARCHIVED_META' ) ? MANKAI_PRINT_ORDER_ARCHIVED_META : 'mankai_print_order_archived';

	$records = array();

	foreach ( $ids as $pid ) {
		$post = get_post( $pid );
		if ( ! $post instanceof WP_Post ) {
			continue;
		}

		$st = sanitize_key( (string) ( get_post_meta( $pid, 'mankai_print_order_status', true ) ? get_post_meta( $pid, 'mankai_print_order_status', true ) : 'paid' ) );
		if ( ! isset( MANKAI_PRINT_ORDER_STATUSES[ $st ] ) ) {
			$st = 'paid';
		}

		$uid  = (int) get_post_meta( $pid, 'mankai_client_user_id', true );
		$user = $uid > 0 && isset( $users_by_id[ $uid ] ) ? $users_by_id[ $uid ] : null;

		$items = mankai_workspace_porders_items( $pid );
		$names = array();
		$thumb = '';
		foreach ( $items as $it ) {
			$names[] = $it['name'];
			if ( '' === $thumb && '' !== $it['thumb'] ) {
				$thumb = $it['thumb'];
			}
		}

		$amount = function_exists( 'mankai_portal_payment_get_net_applied_amount' )
			? (float) mankai_portal_payment_get_net_applied_amount( $pid )
			: (float) get_post_meta( $pid, 'mankai_amount', true );

		$stripe_ref = (float) get_post_meta( $pid, defined( 'MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META' ) ? MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META : 'mankai_stripe_refund_total', true );
		$paypal_ref = (float) get_post_meta( $pid, defined( 'MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META' ) ? MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META : 'mankai_paypal_refund_total', true );

		$ship_addr = (array) get_post_meta( $pid, 'mankai_print_order_shipping_address', true );
		$ship_sum  = '';
		if ( ! empty( $ship_addr['city'] ) || ! empty( $ship_addr['state'] ) ) {
			$ship_sum = trim( (string) ( $ship_addr['city'] ?? '' ) . ( ! empty( $ship_addr['state'] ) ? ', ' . (string) $ship_addr['state'] : '' ) );
		} elseif ( ! empty( $ship_addr['line1'] ) ) {
			$ship_sum = (string) $ship_addr['line1'];
		}

		$paid_at = (string) get_post_meta( $pid, 'mankai_paid_at', true );
		$track   = trim( (string) get_post_meta( $pid, 'mankai_print_order_tracking_url', true ) );

		$records[] = array(
			'id'     => $pid,
			'uid'    => $uid,
			'cn'     => $user ? (string) $user->display_name : ( $uid > 0 ? sprintf( /* translators: %d: user ID */ __( 'User #%d', 'mankai-crm' ), $uid ) : '' ),
			'ce'     => $user ? (string) $user->user_email : '',
			'st'     => $st,
			'amt'    => $amount,
			'ref'    => $stripe_ref + $paypal_ref,
			'cur'    => strtoupper( (string) ( get_post_meta( $pid, 'mankai_currency', true ) ? get_post_meta( $pid, 'mankai_currency', true ) : ( function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD' ) ) ),
			'gal'    => (int) get_post_meta( $pid, 'mankai_print_order_gallery_id', true ),
			'galn'   => '',
			'ic'     => count( $items ),
			'ps'     => mankai_workspace_porders_product_summary( $items ),
			'pn'     => implode( ' ', array_unique( $names ) ),
			'th'     => $thumb,
			'rush'   => get_post_meta( $pid, $rush_key, true ) ? 1 : 0,
			'prob'   => get_post_meta( $pid, $prob_key, true ) ? 1 : 0,
			'pnote'  => sanitize_text_field( (string) get_post_meta( $pid, $pnote_key, true ) ),
			'arch'   => get_post_meta( $pid, $arch_key, true ) ? 1 : 0,
			'sm'     => sanitize_key( (string) get_post_meta( $pid, 'mankai_print_order_shipping_mode', true ) ),
			'sa'     => $ship_sum,
			'trk'    => '' !== $track ? 1 : 0,
			'paidts' => $paid_at ? (int) strtotime( $paid_at ) : 0,
			'crt'    => (int) strtotime( $post->post_date ),
			'mod'    => (int) strtotime( $post->post_modified ),
		);
	}

	// Gallery titles in one batched pass.
	$gal_ids = array_unique( array_filter( wp_list_pluck( $records, 'gal' ) ) );
	if ( ! empty( $gal_ids ) ) {
		update_meta_cache( 'post', $gal_ids );
		$titles = array();
		foreach ( $gal_ids as $gid ) {
			$titles[ $gid ] = html_entity_decode( (string) get_the_title( $gid ), ENT_QUOTES, 'UTF-8' );
		}
		foreach ( $records as &$rec ) {
			if ( $rec['gal'] > 0 && isset( $titles[ $rec['gal'] ] ) ) {
				$rec['galn'] = $titles[ $rec['gal'] ];
			}
		}
		unset( $rec );
	}

	$snapshot = array(
		'built'   => time(),
		'records' => $records,
	);

	set_transient( MANKAI_WS_PORDERS_SNAPSHOT_KEY, $snapshot, 60 );
	$GLOBALS['mankai_ws_porders_snapshot'] = $snapshot;

	return $snapshot;
}

/**
 * One snapshot record by order ID (index cached per snapshot build).
 *
 * @param int $pid Order ID.
 * @return array|null
 */
function mankai_workspace_porders_snapshot_record( $pid ) {
	static $map   = null;
	static $built = 0;

	$snapshot = mankai_workspace_porders_snapshot();
	if ( null === $map || $built !== $snapshot['built'] ) {
		$map   = array();
		$built = $snapshot['built'];
		foreach ( $snapshot['records'] as $rec ) {
			$map[ $rec['id'] ] = $rec;
		}
	}

	return $map[ (int) $pid ] ?? null;
}

// ─────────────────────────────────────────────────────────────────────────────
// Derived state helpers
// ─────────────────────────────────────────────────────────────────────────────

/**
 * True for orders sitting in a production lane with no activity for the
 * stale window.
 *
 * @param array $rec Snapshot record.
 * @return bool
 */
function mankai_workspace_porders_rec_stale( array $rec ) {
	if ( $rec['arch'] || ! in_array( $rec['st'], mankai_workspace_porders_production_statuses(), true ) ) {
		return false;
	}
	return ( time() - max( (int) $rec['mod'], (int) $rec['crt'] ) ) >= ( mankai_workspace_porders_stale_days() * DAY_IN_SECONDS );
}

/**
 * Whether a record matches an attention key.
 *
 * @param array  $rec Snapshot record.
 * @param string $key Attention key.
 * @return bool
 */
function mankai_workspace_porders_rec_attention( array $rec, $key ) {
	switch ( $key ) {
		case 'rush':
			return $rec['rush'] && ! $rec['arch'] && ! in_array( $rec['st'], array( 'delivered', 'cancelled' ), true );
		case 'stale':
			return mankai_workspace_porders_rec_stale( $rec );
	}
	return false;
}

/**
 * File a cancelled order into Archived. Does not unarchive other stages.
 *
 * @param int    $pid        Order ID.
 * @param string $new_status Status being saved.
 * @return void
 */
function mankai_workspace_porders_archive_if_cancelled( $pid, $new_status ) {
	$pid = absint( $pid );
	if ( $pid < 1 || 'cancelled' !== sanitize_key( (string) $new_status ) ) {
		return;
	}
	if ( (int) get_post_meta( $pid, MANKAI_PRINT_ORDER_ARCHIVED_META, true ) === 1 ) {
		return;
	}
	update_post_meta( $pid, MANKAI_PRINT_ORDER_ARCHIVED_META, 1 );
	if ( function_exists( 'mankai_portal_print_order_log_activity' ) ) {
		mankai_portal_print_order_log_activity( $pid, 'archived', __( 'Archived', 'mankai-crm' ) );
	}
}

/**
 * Whether money has already cleared on this print order.
 *
 * @param int $pid Order ID.
 * @return bool
 */
function mankai_workspace_porders_payment_cleared( $pid ) {
	$pid = absint( $pid );
	if ( $pid < 1 ) {
		return false;
	}
	$pay = sanitize_key( (string) get_post_meta( $pid, 'mankai_payment_status', true ) );
	if ( in_array( $pay, array( 'completed', 'refunded', 'partially_refunded' ), true ) ) {
		return true;
	}
	return '' !== trim( (string) get_post_meta( $pid, 'mankai_paid_at', true ) );
}

/**
 * Stage slugs the on-page picker may offer. Paid orders cannot go back to
 * awaiting payment.
 *
 * @param int    $pid     Order ID.
 * @param string $current Current stage slug.
 * @return array<string, string>
 */
function mankai_workspace_porders_picker_statuses( $pid, $current = '' ) {
	$statuses = function_exists( 'mankai_get_print_order_statuses_translated' )
		? mankai_get_print_order_statuses_translated()
		: ( defined( 'MANKAI_PRINT_ORDER_STATUSES' ) ? MANKAI_PRINT_ORDER_STATUSES : array() );
	$current  = sanitize_key( (string) $current );
	if ( isset( $statuses['pending'] ) && 'pending' !== $current && mankai_workspace_porders_payment_cleared( $pid ) ) {
		unset( $statuses['pending'] );
	}
	return $statuses;
}

/**
 * Whether a record belongs in a workspace lane (view).
 *
 * Problem-flagged orders stay in their production lane (with a badge) and
 * also appear in the problems lane. Archived orders only appear in archived.
 *
 * @param array  $rec  Snapshot record.
 * @param string $view Lane key.
 * @return bool
 */
function mankai_workspace_porders_rec_in_view( array $rec, $view ) {
	if ( 'archived' === $view ) {
		return (bool) $rec['arch'];
	}
	if ( $rec['arch'] ) {
		return false;
	}

	switch ( $view ) {
		case 'new':
			return 'paid' === $rec['st'];
		case 'awaiting':
			return 'pending' === $rec['st'];
		case 'production':
		case 'processing':
		case 'printing':
			return in_array( $rec['st'], array( 'processing', 'printing' ), true );
		case 'ready':
		case 'pickup':
			return in_array( $rec['st'], array( 'ready_to_ship', 'pickup' ), true );
		case 'delivered':
			return in_array( $rec['st'], array( 'shipped', 'delivered' ), true );
		case 'problems':
			return (bool) $rec['prob'];
		case 'all':
			return true;
	}
	return true;
}

// ─────────────────────────────────────────────────────────────────────────────
// Filtering + paging (query_page provider callback)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Snapshot records matching the current workspace state, in display order.
 *
 * @param array $state Workspace state.
 * @return array<int,array>
 */
function mankai_workspace_porders_filtered_records( array $state ) {
	$snapshot = mankai_workspace_porders_snapshot();

	$out = array();
	foreach ( $snapshot['records'] as $rec ) {
		if ( ! mankai_workspace_porders_rec_in_view( $rec, $state['view'] ) ) {
			continue;
		}
		if ( '' !== $state['status'] && $rec['st'] !== $state['status'] ) {
			continue;
		}
		if ( '' !== $state['attention'] && ! mankai_workspace_porders_rec_attention( $rec, $state['attention'] ) ) {
			continue;
		}
		if ( '' !== $state['search'] ) {
			$needle = strtolower( $state['search'] );
			$hay    = strtolower( $rec['cn'] . ' ' . $rec['ce'] . ' #' . $rec['id'] . ' ' . $rec['id'] . ' ' . $rec['galn'] . ' ' . $rec['pn'] . ' ' . $rec['st'] );
			if ( false === strpos( $hay, $needle ) ) {
				continue;
			}
		}
		$out[] = $rec;
	}

	$production_lanes = array( 'new', 'awaiting', 'production', 'processing', 'printing', 'ready', 'pickup', 'problems' );

	if ( in_array( $state['view'], $production_lanes, true ) ) {
		// Production queue: rush first, then oldest first (FIFO).
		usort(
			$out,
			static function ( $a, $b ) {
				if ( $a['rush'] !== $b['rush'] ) {
					return $b['rush'] <=> $a['rush'];
				}
				return $a['crt'] <=> $b['crt'];
			}
		);
	} elseif ( 'delivered' === $state['view'] ) {
		// In-transit (shipped) first, then delivered, newest first inside each.
		usort(
			$out,
			static function ( $a, $b ) {
				$ra = 'shipped' === $a['st'] ? 0 : 1;
				$rb = 'shipped' === $b['st'] ? 0 : 1;
				if ( $ra !== $rb ) {
					return $ra <=> $rb;
				}
				return $b['mod'] <=> $a['mod'];
			}
		);
	} elseif ( 'archived' === $state['view'] ) {
		usort(
			$out,
			static function ( $a, $b ) {
				return $b['mod'] <=> $a['mod'];
			}
		);
	} else {
		// All orders: newest first.
		usort(
			$out,
			static function ( $a, $b ) {
				return $b['crt'] <=> $a['crt'];
			}
		);
	}

	return $out;
}

/**
 * Provider callback `query_page`: returns one page of matching order IDs.
 *
 * @param array $state  Workspace state.
 * @param int   $limit  Page size.
 * @param int   $offset Offset.
 * @return array{ids:array<int>,has_more:bool}
 */
function mankai_workspace_porders_query_page( array $state, $limit, $offset ) {
	$records = mankai_workspace_porders_filtered_records( $state );
	$page    = array_slice( $records, $offset, $limit + 1 );

	$has_more = count( $page ) > $limit;
	if ( $has_more ) {
		$page = array_slice( $page, 0, $limit );
	}

	return array(
		'ids'      => array_map(
			static function ( $rec ) {
				return $rec['id']; },
			$page
		),
		'has_more' => $has_more,
	);
}

// ─────────────────────────────────────────────────────────────────────────────
// Counts (navigator)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Provider callback `counts`: returns lane / status / attention counts from the snapshot.
 *
 * @return array{views:array,statuses:array,attention:array}
 */
function mankai_workspace_porders_counts() {
	$snapshot = mankai_workspace_porders_snapshot();

	$views     = array(
		'new'        => 0,
		'awaiting'   => 0,
		'production' => 0,
		'ready'      => 0,
		'delivered'  => 0,
		'problems'   => 0,
		'archived'   => 0,
		'all'        => 0,
	);
	$statuses  = array_fill_keys( array_keys( MANKAI_PRINT_ORDER_STATUSES ), 0 );
	$attention = array(
		'rush'  => 0,
		'stale' => 0,
	);

	foreach ( $snapshot['records'] as $rec ) {
		foreach ( array_keys( $views ) as $view ) {
			if ( mankai_workspace_porders_rec_in_view( $rec, $view ) ) {
				++$views[ $view ];
			}
		}
		if ( ! $rec['arch'] && isset( $statuses[ $rec['st'] ] ) ) {
			++$statuses[ $rec['st'] ];
		}
		foreach ( array_keys( $attention ) as $key ) {
			if ( mankai_workspace_porders_rec_attention( $rec, $key ) ) {
				++$attention[ $key ];
			}
		}
	}

	return compact( 'views', 'statuses', 'attention' );
}

// ─────────────────────────────────────────────────────────────────────────────
// Rows (group labels, story line, row HTML)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Provider callback `row_group`: returns transit/month headings for delivered, month
 * headings for all/archived. Production lanes are ungrouped FIFO queues.
 *
 * @param array $provider Provider config (unused).
 * @param array $state    Workspace state.
 * @param int   $pid      Order ID.
 * @return string
 */
function mankai_workspace_porders_row_group( array $provider, array $state, $pid ) {
	unset( $provider );
	$rec = mankai_workspace_porders_snapshot_record( $pid );
	if ( ! $rec ) {
		return '';
	}

	if ( 'delivered' === $state['view'] ) {
		if ( 'shipped' === $rec['st'] ) {
			return __( 'In transit', 'mankai-crm' );
		}
		return mankai_portal_client_date_wall( 'month_year', $rec['mod'] );
	}
	if ( 'all' === $state['view'] ) {
		return mankai_portal_client_date_wall( 'month_year', $rec['crt'] );
	}
	if ( 'archived' === $state['view'] ) {
		return mankai_portal_client_date_wall( 'month_year', $rec['mod'] );
	}
	return '';
}

/**
 * One-line story for an order row: problem note first, then the most useful
 * fulfillment context for its stage.
 *
 * @param array $rec Snapshot record.
 * @return array{text:string,tone:string}
 */
function mankai_workspace_porders_row_story( array $rec ) {
	if ( $rec['prob'] ) {
		return array(
			'text' => '' !== $rec['pnote'] ? $rec['pnote'] : __( 'Needs attention', 'mankai-crm' ),
			'tone' => 'danger',
		);
	}

	switch ( $rec['st'] ) {
		case 'pending':
			return array(
				'text' => __( 'Waiting on payment', 'mankai-crm' ),
				'tone' => 'warn',
			);
		case 'paid':
			$days = (int) floor( ( time() - $rec['crt'] ) / DAY_IN_SECONDS );
			if ( $days >= 2 ) {
				return array(
					'text' => sprintf( /* translators: %d: number of days */ _n( 'Waiting %d day to start', 'Waiting %d days to start', $days, 'mankai-crm' ), $days ),
					'tone' => 'warn',
				);
			}
			return array(
				'text' => __( 'Ready to start production', 'mankai-crm' ),
				'tone' => 'info',
			);
		case 'processing':
		case 'printing':
			if ( mankai_workspace_porders_rec_stale( $rec ) ) {
				return array(
					'text' => __( 'No movement this week', 'mankai-crm' ),
					'tone' => 'warn',
				);
			}
			return array(
				'text' => __( 'In production', 'mankai-crm' ),
				'tone' => 'info',
			);
		case 'ready_to_ship':
			if ( '' !== $rec['sa'] ) {
				return array(
					'text' => sprintf( /* translators: %s: city/state */ __( 'Ships to %s', 'mankai-crm' ), $rec['sa'] ),
					'tone' => 'info',
				);
			}
			return array(
				'text' => __( 'Awaiting shipment', 'mankai-crm' ),
				'tone' => 'info',
			);
		case 'pickup':
			return array(
				'text' => __( 'Waiting for client pickup', 'mankai-crm' ),
				'tone' => 'info',
			);
		case 'shipped':
			return array(
				'text' => $rec['trk'] ? __( 'In transit, tracking shared', 'mankai-crm' ) : __( 'In transit, no tracking', 'mankai-crm' ),
				'tone' => $rec['trk'] ? 'info' : 'warn',
			);
		case 'delivered':
			return array(
				'text' => __( 'Delivered', 'mankai-crm' ),
				'tone' => 'ok',
			);
		case 'cancelled':
			return array(
				'text' => __( 'Cancelled', 'mankai-crm' ),
				'tone' => 'muted',
			);
	}
	return array(
		'text' => '',
		'tone' => 'muted',
	);
}

/**
 * Status pill for a print order slug (workspace vocabulary: paid reads "New").
 *
 * @param string $st Status slug.
 * @return array{label:string,classes:string}
 */
function mankai_workspace_porders_status_pill( $st ) {
	$labels  = array(
		'pending'       => __( 'Awaiting payment', 'mankai-crm' ),
		'paid'          => __( 'New', 'mankai-crm' ),
		'processing'    => __( 'Processing', 'mankai-crm' ),
		'printing'      => __( 'Printing', 'mankai-crm' ),
		'ready_to_ship' => __( 'Ready to ship', 'mankai-crm' ),
		'pickup'        => __( 'Pickup', 'mankai-crm' ),
		'shipped'       => __( 'Shipped', 'mankai-crm' ),
		'delivered'     => __( 'Delivered', 'mankai-crm' ),
		'cancelled'     => __( 'Cancelled', 'mankai-crm' ),
	);
	$variant = function_exists( 'mankai_print_order_status_to_v2_variant' ) ? mankai_print_order_status_to_v2_variant( $st ) : 'neutral';
	$solid   = in_array( $variant, array( 'success', 'danger' ), true ) ? ' cp-admin-status--solid' : '';

	return array(
		'label'   => $labels[ $st ] ?? ucwords( str_replace( '_', ' ', (string) $st ) ),
		'classes' => 'cp-admin-status cp-admin-status--' . sanitize_html_class( (string) $st ) . ' cp-admin-status--' . $variant . $solid,
	);
}

/**
 * What one print order row shows, as data: its address, the client's words, the money, the line under it, the date,
 * the status pill, the flags and the story line. mankai_workspace_porders_render_row() prints it; the browser-drawn
 * list (src/app/resources/print-orders.php) sends it.
 *
 * @param array $rec   Snapshot record.
 * @param array $state Workspace state.
 * @return array{id:int,url:string,thumb:string,client:string,gross:float,money:string,sub:string,date:string,pill:array,flags:array<string,string>,story:array}
 */
function mankai_workspace_porders_row_parts( array $rec, array $state ) {
	$pid                       = (int) $rec['id'];
	$args                      = mankai_workspace_state_query_args( array( 'default_view' => 'new' ), $state );
	$args['cp_print_order_id'] = $pid;
	// Row money = order value (gross); refunds surface in the detail pane.
	$gross = (float) $rec['amt'] + (float) $rec['ref'];
	$sub   = $rec['ps'];
	if ( $rec['ic'] > 1 ) {
		$sub = sprintf( /* translators: 1: item count, 2: product summary */ _n( '%1$d item · %2$s', '%1$d items · %2$s', (int) $rec['ic'], 'mankai-crm' ), $rec['ic'], $rec['ps'] );
	}
	$flags = array();
	if ( $rec['rush'] ) {
		$flags['rush'] = __( 'Rush', 'mankai-crm' );
	}
	if ( $rec['prob'] ) {
		$flags['problem'] = __( 'Problem', 'mankai-crm' );
	}
	if ( 'intercept' === $rec['sm'] && in_array( $rec['st'], mankai_workspace_porders_production_statuses(), true ) ) {
		$flags['ship'] = __( 'QC & ship', 'mankai-crm' );
	}
	return array(
		'id'     => $pid,
		'url'    => mankai_workspace_url( mankai_workspace_porders_provider_min(), $args ),
		'thumb'  => (string) $rec['th'],
		'client' => '' !== $rec['cn'] ? $rec['cn'] : ( '' !== $rec['ce'] ? $rec['ce'] : __( 'No client', 'mankai-crm' ) ),
		'gross'  => $gross,
		'money'  => function_exists( 'mankai_workspace_money_short' ) ? mankai_workspace_money_short( $gross, $rec['cur'] ) : number_format_i18n( $gross, 2 ),
		'sub'    => $sub,
		'date'   => $rec['paidts'] > 0 ? mankai_portal_client_date_wall( 'short', $rec['paidts'] ) : mankai_portal_client_date_wall( 'short', $rec['crt'] ),
		'pill'   => mankai_workspace_porders_status_pill( $rec['st'] ),
		'flags'  => $flags,
		'story'  => mankai_workspace_porders_row_story( $rec ),
	);
}

/**
 * Provider callback `render_row`: returns one print order list row (production card).
 *
 * @param int   $pid   Order ID.
 * @param array $state Workspace state.
 * @return string
 */
function mankai_workspace_porders_render_row( $pid, array $state ) {
	$pid = absint( $pid );
	$rec = mankai_workspace_porders_snapshot_record( $pid );
	if ( ! $rec ) {
		return '';
	}

	$row      = mankai_workspace_porders_row_parts( $rec, $state );
	$selected = ( (int) $state['id'] === $pid );
	$pill     = $row['pill'];
	$story    = $row['story'];

	$html = '<a class="cp-ws-row cp-ws-row--porder' . ( $selected ? ' is-active' : '' ) . '" role="listitem" href="' . esc_url( $row['url'] ) . '" data-ws-row="' . esc_attr( (string) $pid ) . '"' . ( $selected ? ' aria-current="true"' : '' ) . '>';

	// Thumbnail (first product image; package glyph fallback).
	if ( '' !== $row['thumb'] ) {
		$html .= '<span class="cp-ws-row__thumb" aria-hidden="true"><img src="' . esc_url( $row['thumb'] ) . '" alt="" loading="lazy" /></span>';
	} else {
		$html .= '<span class="cp-ws-row__thumb cp-ws-row__thumb--empty" aria-hidden="true"><span class="dashicons dashicons-format-image"></span></span>';
	}

	$html .= '<span class="cp-ws-row__body">';
	$html .= '<span class="cp-ws-row__titlerow"><span class="cp-ws-row__title">' . esc_html( $row['client'] ) . ' <span class="cp-ws-row__ref">#' . esc_html( (string) $pid ) . '</span></span>';
	$html .= '<span class="cp-ws-row__amount">' . esc_html( $row['money'] ) . '</span></span>';

	$html .= '<span class="cp-ws-row__sub"><span class="cp-ws-row__client">' . esc_html( $row['sub'] ) . '</span>';
	$html .= '<span class="cp-ws-row__time">' . esc_html( $row['date'] ) . '</span></span>';

	$html .= '<span class="cp-ws-row__bottom">';
	$html .= '<span class="' . esc_attr( $pill['classes'] ) . '">' . esc_html( $pill['label'] ) . '</span>';
	foreach ( $row['flags'] as $flag => $label ) {
		$html .= '<span class="cp-ws-row__flag cp-ws-row__flag--' . esc_attr( $flag ) . '">' . esc_html( $label ) . '</span>';
	}
	$html .= '<span class="cp-ws-row__story cp-ws-row__story--' . esc_attr( $story['tone'] ) . '">' . esc_html( $story['text'] ) . '</span>';
	$html .= '</span>';

	$html .= '</span>';
	$html .= '</a>';

	return $html;
}
