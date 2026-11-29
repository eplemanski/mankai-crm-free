<?php
/**
 * Print Shop workspace provider (production lanes, list rows, counts,
 * detail render callables, fulfillment panel persist, flag actions).
 *
 * Print orders are mankai_crm_payment posts (payment_category=print_order);
 * money fields are a receipt of the client's purchase and stay read-only.
 * Editing here means fulfillment: stage, tracking, flags, shipping address,
 * internal notes. The list/data callbacks live in workspace-data.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/view-parts.php';
require_once dirname( __DIR__ ) . '/workspace/view-frame.php';
require_once __DIR__ . '/menu-parts.php';
require_once __DIR__ . '/history-text.php';
require_once __DIR__ . '/workspace-detail.php';
require_once __DIR__ . '/workspace-writes.php';

/**
 * Provider config for print orders.
 *
 * @return array
 */
function mankai_workspace_porders_provider() {
	return array(
		'entity'              => 'print_order',
		'route'               => 'print-orders',
		'cpt'                 => defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ? MANKAI_PORTAL_PAYMENT_CPT : 'mankai_crm_payment',
		'id_param'            => 'cp_print_order_id',
		'edit_param'          => 'cp_edit_print_order',
		'form_id'             => 'cp-pof-form',
		'nonce_action'        => 'cp_ws_porder_save',
		'nonce_field'         => 'cp_ws_porder_nonce',
		'save_id_param'       => 'cp_porder_id',
		'view_toolbar_edit'   => false,
		'default_view'        => 'new',
		'views'               => array(
			'new'        => __( 'New orders', 'mankai-crm' ),
			'awaiting'   => __( 'Awaiting payment', 'mankai-crm' ),
			'production' => __( 'In production', 'mankai-crm' ),
			'ready'      => __( 'Ready', 'mankai-crm' ),
			'delivered'  => __( 'Delivered', 'mankai-crm' ),
			'problems'   => __( 'Problem orders', 'mankai-crm' ),
			'archived'   => __( 'Archived', 'mankai-crm' ),
			'all'        => __( 'All orders', 'mankai-crm' ),
		),
		'view_aliases'        => array(
			'processing' => 'production',
			'printing'   => 'production',
			'pickup'     => 'ready',
		),
		'grouped_views'       => array( 'delivered', 'archived', 'all' ),
		'statuses'            => array(
			'pending'       => __( 'Awaiting payment', 'mankai-crm' ),
			'paid'          => __( 'New', 'mankai-crm' ),
			'processing'    => __( 'Processing', 'mankai-crm' ),
			'printing'      => __( 'Printing', 'mankai-crm' ),
			'ready_to_ship' => __( 'Ready to ship', 'mankai-crm' ),
			'pickup'        => __( 'Pickup', 'mankai-crm' ),
			'shipped'       => __( 'Shipped', 'mankai-crm' ),
			'delivered'     => __( 'Delivered', 'mankai-crm' ),
			'cancelled'     => __( 'Cancelled', 'mankai-crm' ),
		),
		'attention'           => array(
			'rush'  => __( 'Rush orders', 'mankai-crm' ),
			'stale' => __( 'Not moving', 'mankai-crm' ),
		),
		'hide_zero_attention' => true,
		'labels'              => array(
			'nav_aria'           => __( 'Print order lanes', 'mankai-crm' ),
			'list_aria'          => __( 'Print orders list', 'mankai-crm' ),
			'main_aria'          => __( 'Selected print order', 'mankai-crm' ),
			'new'                => __( 'Print catalog', 'mankai-crm' ),
			'search_placeholder' => __( 'Search orders…', 'mankai-crm' ),
			/* translators: %s: the order's title, e.g. "Order #123" */
			'editing'            => __( 'Editing order: %s', 'mankai-crm' ),
			'edit_this'          => __( 'Edit order', 'mankai-crm' ),
			'back_to_list'       => __( 'Back to orders list', 'mankai-crm' ),
			'empty_title'        => __( 'Select an order', 'mankai-crm' ),
			'empty_text'         => __( 'Pick an order from the list to see its products, shipping, payment, and production status.', 'mankai-crm' ),
			'empty_first_title'  => __( 'No print orders yet', 'mankai-crm' ),
			'empty_first_text'   => __( 'When clients buy prints from their galleries, the orders land here for production and fulfillment.', 'mankai-crm' ),
			'empty_first_cta'    => __( 'Set up your print catalog', 'mankai-crm' ),
			'list_empty_title'   => __( 'Nothing here', 'mankai-crm' ),
			'list_empty_text'    => __( 'No orders match this lane. Try another lane or clear the filters.', 'mankai-crm' ),
			'gone'               => __( 'This order is no longer available. It may have been deleted.', 'mankai-crm' ),
			'saved'              => __( 'Order updated.', 'mankai-crm' ),
		),
		'panel_titles'        => array(
			'notes'    => __( 'Internal notes', 'mankai-crm' ),
			'tracking' => __( 'Tracking', 'mankai-crm' ),
			'shipping' => __( 'Shipping address', 'mankai-crm' ),
			'problem'  => __( 'Flag a problem', 'mankai-crm' ),
		),
		'empty_icon'          => 'dashicons-cart',
		'empty_illustration'  => 'print-order',
		'new_url'             => 'mankai_workspace_porders_new_url',
		'validate_record'     => 'mankai_workspace_porders_validate_record',
		'record_title'        => 'mankai_workspace_porders_record_title',
		'query_page'          => 'mankai_workspace_porders_query_page',
		'row_group'           => 'mankai_workspace_porders_row_group',
		'render_row'          => 'mankai_workspace_porders_render_row',
		'counts'              => 'mankai_workspace_porders_counts',
		'render_detail'       => 'mankai_workspace_porders_render_detail',
		'render_edit'         => 'mankai_workspace_porders_render_edit',
		'header_meta'         => 'mankai_workspace_porders_header_meta',
		'action_sheet_args'   => 'mankai_workspace_porders_action_sheet_args',
		'action_sheet_render' => 'mankai_workspace_porders_action_sheet_render',
		'default_record'      => 'mankai_workspace_porders_default_record',
		'persist'             => 'mankai_workspace_porders_persist',
	);
}

/**
 * Minimal provider slice for URL building.
 *
 * @return array
 */
function mankai_workspace_porders_provider_min() {
	return array(
		'entity' => 'print_order',
		'route'  => 'print-orders',
	);
}

/**
 * Primary navigator CTA: orders are placed by clients, so the studio-side
 * "new" action is managing the catalog they buy from.
 *
 * @return string
 */
function mankai_workspace_porders_new_url() {
	return mankai_workspace_url( array( 'route' => 'print-products' ) );
}

/**
 * The validate_record provider callback: published payment post tagged as a
 * print order.
 *
 * @param int    $id      Record ID.
 * @param string $context 'state' or 'ajax'.
 * @return bool
 */
function mankai_workspace_porders_validate_record( $id, $context = 'state' ) {
	unset( $context );
	$id = (int) $id;
	if ( $id <= 0 ) {
		return false;
	}
	if ( ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) || MANKAI_PORTAL_PAYMENT_CPT !== get_post_type( $id ) ) {
		return false;
	}
	if ( 'publish' !== get_post_status( $id ) ) {
		return false;
	}
	return 'print_order' === get_post_meta( $id, 'mankai_payment_category', true );
}

/**
 * The record_title provider callback.
 *
 * @param int $id Order ID.
 * @return string
 */
function mankai_workspace_porders_record_title( $id ) {
	return sprintf( /* translators: %d: order number */ __( 'Order #%d', 'mankai-crm' ), absint( $id ) );
}

/**
 * Fresh (non-snapshot) fulfillment state for one order: status + flags.
 * Used by the pane header, detail render, and action sheet after mutations.
 *
 * @param int $pid Order ID.
 * @return array{st:string,rush:bool,prob:bool,pnote:string,arch:bool}
 */
function mankai_workspace_porders_live( $pid ) {
	$pid = absint( $pid );
	$st  = get_post_meta( $pid, 'mankai_print_order_status', true );
	$st  = sanitize_key( (string) ( $st ? $st : 'paid' ) );
	if ( ! isset( MANKAI_PRINT_ORDER_STATUSES[ $st ] ) ) {
		$st = 'paid';
	}
	return array(
		'st'    => $st,
		'rush'  => (bool) get_post_meta( $pid, MANKAI_PRINT_ORDER_RUSH_META, true ),
		'prob'  => (bool) get_post_meta( $pid, MANKAI_PRINT_ORDER_PROBLEM_META, true ),
		'pnote' => sanitize_text_field( (string) get_post_meta( $pid, MANKAI_PRINT_ORDER_PROBLEM_NOTE_META, true ) ),
		'arch'  => (bool) get_post_meta( $pid, MANKAI_PRINT_ORDER_ARCHIVED_META, true ),
	);
}

/**
 * Pane-header meta for a print order.
 *
 * @param int $pid Order ID.
 * @return array{title:string,status:string,status_label:string,can_edit:bool}
 */
function mankai_workspace_porders_header_meta( $pid ) {
	$pid    = absint( $pid );
	$live   = mankai_workspace_porders_live( $pid );
	$pill   = function_exists( 'mankai_workspace_porders_status_pill' ) ? mankai_workspace_porders_status_pill( $live['st'] ) : array( 'label' => $live['st'] );
	$crt_ts = (int) get_post_time( 'U', false, $pid );
	return array(
		'title'          => mankai_workspace_porders_record_title( $pid ),
		'status'         => $live['st'],
		'status_label'   => (string) ( $pill['label'] ?? $live['st'] ),
		'status_classes' => (string) ( $pill['classes'] ?? 'cp-admin-status' ),
		'subtitle'       => $crt_ts
			? sprintf( /* translators: %s: date */ __( 'Placed %s', 'mankai-crm' ), mankai_portal_client_date_wall( 'short_year', $crt_ts ) )
			: '',
		'can_edit'       => true,
	);
}

/**
 * Default order to open on workspace landing: oldest new order, else the
 * most recent order overall.
 *
 * @return int Order ID or 0.
 */
function mankai_workspace_porders_default_record() {
	$state = array(
		'id'        => 0,
		'mode'      => '',
		'view'      => 'new',
		'status'    => '',
		'attention' => '',
		'search'    => '',
	);
	$recs  = mankai_workspace_porders_filtered_records( $state );
	if ( ! empty( $recs ) ) {
		return (int) $recs[0]['id'];
	}
	$state['view'] = 'all';
	$recs          = mankai_workspace_porders_filtered_records( $state );
	return ! empty( $recs ) ? (int) $recs[0]['id'] : 0;
}

/**
 * The next production stage for a status (advance-stage quick action).
 * Ship-mode aware: intercept/direct move toward shipped; no address moves
 * toward pickup.
 *
 * @param string $st       Current status.
 * @param bool   $has_addr Whether the order has a shipping address.
 * @return array{key:string,label:string}|null Next stage, or null when terminal.
 */
function mankai_workspace_porders_next_stage( $st, $has_addr ) {
	$chain = array(
		'paid'          => 'processing',
		'processing'    => $has_addr ? 'ready_to_ship' : 'pickup',
		'printing'      => $has_addr ? 'ready_to_ship' : 'pickup',
		'ready_to_ship' => 'shipped',
		'pickup'        => 'delivered',
		'shipped'       => 'delivered',
	);
	if ( ! isset( $chain[ $st ] ) ) {
		return null;
	}
	$next   = $chain[ $st ];
	$labels = array(
		'processing'    => __( 'Start processing', 'mankai-crm' ),
		'printing'      => __( 'Start printing', 'mankai-crm' ),
		'ready_to_ship' => __( 'Mark ready to ship', 'mankai-crm' ),
		'pickup'        => __( 'Ready for pickup', 'mankai-crm' ),
		'shipped'       => __( 'Mark shipped', 'mankai-crm' ),
		'delivered'     => __( 'Mark delivered', 'mankai-crm' ),
	);
	return array(
		'key'   => $next,
		'label' => $labels[ $next ] ?? ucwords( str_replace( '_', ' ', $next ) ),
	);
}

/**
 * Guided "next step" for the detail hero: the action button plus a short
 * explanation of what the photographer should physically do (and why), so the
 * CTA is self-explaining rather than a bare status verb.
 *
 * @param string $st       Current status.
 * @param bool   $has_addr Whether the order has a shipping address.
 * @param bool   $has_track Whether tracking is already recorded.
 * @return array{key:string,cta:string,lead:string,desc:string,icon:string}|null
 */
function mankai_workspace_porders_next_step( $st, $has_addr, $has_track = false ) {
	$next = mankai_workspace_porders_next_stage( $st, $has_addr );
	if ( ! $next ) {
		return null;
	}

	switch ( $st ) {
		case 'paid':
			return array(
				'key'  => $next['key'],
				'cta'  => __( 'Start processing', 'mankai-crm' ),
				'lead' => __( 'Send this order to your print lab', 'mankai-crm' ),
				'desc' => __( 'Download the print files below, place the order with your lab, then mark it processing so you know it is underway.', 'mankai-crm' ),
				'icon' => 'dashicons-download',
			);
		case 'processing':
		case 'printing':
			return $has_addr
				? array(
					'key'  => $next['key'],
					'cta'  => __( 'Mark ready to ship', 'mankai-crm' ),
					'lead' => __( 'Have the prints arrived?', 'mankai-crm' ),
					'desc' => __( 'When the finished prints are back from the lab and ready to pack, mark them ready to ship.', 'mankai-crm' ),
					'icon' => 'dashicons-yes-alt',
				)
				: array(
					'key'  => $next['key'],
					'cta'  => __( 'Ready for pickup', 'mankai-crm' ),
					'lead' => __( 'Have the prints arrived?', 'mankai-crm' ),
					'desc' => __( 'When the finished prints are ready for the client to collect, mark them ready for pickup and let the client know.', 'mankai-crm' ),
					'icon' => 'dashicons-yes-alt',
				);
		case 'ready_to_ship':
			return array(
				'key'  => $next['key'],
				'cta'  => __( 'Mark shipped', 'mankai-crm' ),
				'lead' => __( 'Shipped it out?', 'mankai-crm' ),
				'desc' => $has_track
					? __( 'Mark it shipped to let the client know their prints are on the way.', 'mankai-crm' )
					: __( 'Pack and ship the prints, add the tracking number from Actions, then mark it shipped so the client can follow along.', 'mankai-crm' ),
				'icon' => 'dashicons-airplane',
			);
		case 'pickup':
			return array(
				'key'  => $next['key'],
				'cta'  => __( 'Mark delivered', 'mankai-crm' ),
				'lead' => __( 'Did the client collect it?', 'mankai-crm' ),
				'desc' => __( 'Once the client has picked up their prints, mark the order delivered to close it out.', 'mankai-crm' ),
				'icon' => 'dashicons-saved',
			);
		case 'shipped':
			return array(
				'key'  => $next['key'],
				'cta'  => __( 'Mark delivered', 'mankai-crm' ),
				'lead' => __( 'Has it arrived?', 'mankai-crm' ),
				'desc' => __( 'When tracking shows the prints reached the client, mark it delivered to close out the order.', 'mankai-crm' ),
				'icon' => 'dashicons-saved',
			);
	}
	return array(
		'key'  => $next['key'],
		'cta'  => $next['label'],
		'lead' => __( 'Next step', 'mankai-crm' ),
		'desc' => '',
		'icon' => 'dashicons-controls-forward',
	);
}

// ─────────────────────────────────────────────────────────────────────────────
// Detail pane (read-only)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * The render_detail provider callback: production-first order overview.
 *
 * @param int $pid Order ID.
 */
function mankai_workspace_porders_render_detail( $pid ) {
	$pid = absint( $pid );
	if ( ! mankai_workspace_porders_validate_record( $pid ) ) {
		echo mankai_workspace_view_frame( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the frame's markup is escaped where it is made.
			'porder',
			'porder-frame',
			mankai_workspace_frame_el(
				'div',
				array( 'class' => 'cp-ws-pod' ),
				array( mankai_workspace_frame_el( 'p', array( 'class' => 'cp-ws-pod__missing' ), array( __( 'This order is no longer available.', 'mankai-crm' ) ) ) )
			),
			array()
		);
		return;
	}

	$view   = mankai_workspace_porders_detail_values( $pid );
	$view   = array_merge( $view, mankai_workspace_porders_detail_display( $pid, $view ) );
	$events = mankai_workspace_porders_detail_events( $pid, $view );

	// The frame (src/features/workspace/view-frame.php): each column's markup is buffered where it is made.
	ob_start();

	// ── Hero: client left, delivery nest right (session-summary shape) ──
	mankai_workspace_porders_detail_hero( $pid, $view );

	// ── Order items ──
	mankai_workspace_porders_detail_order_card( $pid, $view );

	if ( 'cancelled' === $view['st'] ) {
		echo mankai_workspace_porders_view_part( 'cancelled', mankai_workspace_porders_cancelled_note_data(), 'mankai_workspace_porders_render_cancelled_note' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where the markup is made.
	}

	$slots = array( 'main' => (string) ob_get_clean() );

	ob_start();
	mankai_workspace_porders_detail_next_card( $pid, $view );
	mankai_workspace_porders_detail_problem_card( $pid, $view['live'], $view['flag_nonce'] );
	mankai_workspace_porders_detail_notes_card( $view['notes_display'] );
	mankai_workspace_porders_detail_payment_card( $view );
	mankai_workspace_porders_detail_activity_card( $events );
	$slots['side'] = (string) ob_get_clean();

	echo mankai_workspace_view_frame( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the frame's markup is escaped where it is made, and each slot's where the view built it.
		'porder',
		'porder-frame',
		mankai_workspace_frame_el(
			'div',
			array( 'class' => 'cp-ws-pod cp-ws-pod--porder-view' ),
			array(
				mankai_workspace_frame_el(
					'div',
					array( 'class' => 'cp-po-layout' ),
					array(
						mankai_workspace_frame_el( 'div', array( 'class' => 'cp-po-layout__main' ), array( mankai_workspace_frame_slot( 'main' ) ) ),
						mankai_workspace_frame_el(
							'aside',
							array(
								'class'      => 'cp-po-layout__side',
								'aria-label' => __( 'Next step, problem, notes, payment and activity', 'mankai-crm' ),
							),
							array( mankai_workspace_frame_slot( 'side' ) )
						),
					)
				),
			)
		),
		$slots
	);
}

// ─────────────────────────────────────────────────────────────────────────────
// Edit pane (removed — fulfillment now lives in module panes)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * The render_edit provider callback. Print-order edit is module panes; leftover
 * edit-mode requests show the view (Actions) instead of a full-page form.
 *
 * @param int $pid Order ID.
 */
function mankai_workspace_porders_render_edit( $pid ) {
	mankai_workspace_porders_render_detail( $pid );
}

/**
 * Guard for per-panel persist helpers.
 *
 * @param int $pid Order ID.
 * @return true|WP_Error
 */
function mankai_workspace_porders_persist_can( $pid ) {
	$pid = absint( $pid );
	if ( ! current_user_can( 'manage_options' ) ) {
		return new WP_Error( 'forbidden', __( 'You are not allowed to manage print orders.', 'mankai-crm' ) );
	}
	if ( ! mankai_workspace_porders_validate_record( $pid ) ) {
		return new WP_Error( 'not_order', __( 'This is not a print order.', 'mankai-crm' ) );
	}
	return true;
}

/**
 * Session-style AJAX stage picker for the print-order view. Its data and markup are in view-parts.php; a screen that draws
 * the picker itself gets a placeholder here.
 *
 * @param int    $pid   Order ID.
 * @param string $st    Current status slug.
 * @param string $nonce Status AJAX nonce.
 * @return void
 */
function mankai_workspace_porders_render_status_picker( $pid, $st, $nonce ) {
	$data = mankai_workspace_porders_stage_picker_data( $pid, $st, $nonce );
	if ( empty( $data['options'] ) ) {
		return;
	}
	echo mankai_workspace_porders_view_part( 'stage', $data, 'mankai_workspace_porders_render_stage_picker' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where the markup is made.
}

/**
 * Persist tracking fields only.
 *
 * @param int                       $pid Order ID.
 * @param array<string,string>|null $in  The panel's fields (mankai_workspace_porders_panel_post()); null reads the request.
 * @return array|WP_Error
 */
function mankai_workspace_porders_persist_tracking( $pid, $in = null ) {
	$pid = absint( $pid );
	$ok  = mankai_workspace_porders_persist_can( $pid );
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}

	$in      = is_array( $in ) ? $in : mankai_workspace_porders_panel_post( 'tracking' );
	$raw_url = trim( (string) ( $in['cp_pof_tracking_url'] ?? '' ) );
	$url     = '';
	if ( '' !== $raw_url ) {
		// Only an http(s) address is kept as a link: esc_url_raw() would turn a carrier's number into "http://<number>".
		$url = preg_match( '#^https?://#i', $raw_url ) ? esc_url_raw( $raw_url ) : sanitize_text_field( $raw_url );
		if ( strlen( $url ) > 2000 ) {
			return new WP_Error( 'tracking_too_long', __( 'Tracking value is too long.', 'mankai-crm' ) );
		}
	}
	$tnote   = sanitize_text_field( (string) ( $in['cp_pof_tracking_note'] ?? '' ) );
	$old_trk = function_exists( 'mankai_portal_print_order_get_tracking' ) ? mankai_portal_print_order_get_tracking( $pid ) : array(
		'url'  => '',
		'note' => '',
	);
	if ( '' === $url ) {
		delete_post_meta( $pid, 'mankai_print_order_tracking_url' );
	} else {
		update_post_meta( $pid, 'mankai_print_order_tracking_url', $url );
	}
	if ( '' === $tnote ) {
		delete_post_meta( $pid, 'mankai_print_order_tracking_note' );
	} else {
		update_post_meta( $pid, 'mankai_print_order_tracking_note', $tnote );
	}
	if ( (string) $old_trk['url'] !== $url ) {
		mankai_portal_print_order_log_activity( $pid, 'tracking', '' !== $url ? __( 'Tracking added', 'mankai-crm' ) : __( 'Tracking removed', 'mankai-crm' ) );
		if ( function_exists( 'mankai_portal_print_order_maybe_send_tracking_updated_email' ) ) {
			mankai_portal_print_order_maybe_send_tracking_updated_email( $pid, (string) $old_trk['url'], $url );
		}
	}

	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'print_order' );
	}

	return array( 'notice' => __( 'Order updated.', 'mankai-crm' ) );
}

/**
 * Persist shipping address fields only.
 *
 * @param int                       $pid Order ID.
 * @param array<string,string>|null $in  The panel's fields (mankai_workspace_porders_panel_post()); null reads the request.
 * @return array|WP_Error
 */
function mankai_workspace_porders_persist_shipping( $pid, $in = null ) {
	$pid = absint( $pid );
	$ok  = mankai_workspace_porders_persist_can( $pid );
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}

	$in   = is_array( $in ) ? $in : mankai_workspace_porders_panel_post( 'shipping' );
	$addr = array();
	foreach ( array( 'line1', 'line2', 'city', 'state', 'zip', 'country' ) as $part ) {
		$addr[ $part ] = sanitize_text_field( (string) ( $in[ 'cp_pof_addr_' . $part ] ?? '' ) );
	}
	if ( '' === implode( '', $addr ) ) {
		delete_post_meta( $pid, 'mankai_print_order_shipping_address' );
	} else {
		update_post_meta( $pid, 'mankai_print_order_shipping_address', $addr );
	}

	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'print_order' );
	}

	return array( 'notice' => __( 'Order updated.', 'mankai-crm' ) );
}

/**
 * The persist provider callback: leftover full-form save is gone. Only a named
 * panel slice may write, so a stale POST cannot blank other fields.
 *
 * @param int $pid Order ID.
 * @return array|WP_Error
 */
function mankai_workspace_porders_persist( $pid ) {
	$panel = isset( $_POST['cp_pof_panel'] ) ? sanitize_key( wp_unslash( (string) $_POST['cp_pof_panel'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- caller verified nonce.
	if ( 'tracking' === $panel ) {
		return mankai_workspace_porders_persist_tracking( $pid );
	}
	if ( 'shipping' === $panel ) {
		return mankai_workspace_porders_persist_shipping( $pid );
	}
	if ( 'problem' === $panel ) {
		return mankai_workspace_porders_persist_problem( $pid );
	}
	return new WP_Error( 'use_panels', __( 'Use Actions to edit this order.', 'mankai-crm' ) );
}

/**
 * Persist problem note and turn the problem flag on.
 *
 * @param int                       $pid Order ID.
 * @param array<string,string>|null $in  The panel's fields (mankai_workspace_porders_panel_post()); null reads the request.
 * @return array|WP_Error
 */
function mankai_workspace_porders_persist_problem( $pid, $in = null ) {
	$pid = absint( $pid );
	$ok  = mankai_workspace_porders_persist_can( $pid );
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}

	$in    = is_array( $in ) ? $in : mankai_workspace_porders_panel_post( 'problem' );
	$old   = mankai_workspace_porders_live( $pid );
	$pnote = sanitize_text_field( (string) ( $in['cp_pof_problem_note'] ?? '' ) );
	if ( empty( $old['prob'] ) ) {
		update_post_meta( $pid, MANKAI_PRINT_ORDER_PROBLEM_META, 1 );
		mankai_portal_print_order_log_activity( $pid, 'problem', '' !== $pnote ? $pnote : __( 'Flagged as problem', 'mankai-crm' ) );
	} elseif ( $pnote !== (string) $old['pnote'] ) {
		mankai_portal_print_order_log_activity( $pid, 'problem', '' !== $pnote ? $pnote : __( 'Problem note updated', 'mankai-crm' ) );
	}
	if ( '' !== $pnote ) {
		update_post_meta( $pid, MANKAI_PRINT_ORDER_PROBLEM_NOTE_META, $pnote );
	} else {
		delete_post_meta( $pid, MANKAI_PRINT_ORDER_PROBLEM_NOTE_META );
	}

	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'print_order' );
	}

	return array( 'notice' => __( 'Order updated.', 'mankai-crm' ) );
}

// ─────────────────────────────────────────────────────────────────────────────
// Action sheet
// ─────────────────────────────────────────────────────────────────────────────

/**
 * The action_sheet_args provider callback.
 *
 * @param int $pid Order ID.
 * @return array
 */
function mankai_workspace_porders_action_sheet_args( $pid ) {
	$pid  = absint( $pid );
	$live = mankai_workspace_porders_live( $pid );

	$uid  = (int) get_post_meta( $pid, 'mankai_client_user_id', true );
	$user = $uid > 0 ? get_userdata( $uid ) : null;

	$inbox_url    = '';
	$email_mailto = '';
	if ( $user && is_email( (string) $user->user_email ) ) {
		$subject      = sprintf( /* translators: %d: order number */ __( 'Re: your print order #%d', 'mankai-crm' ), $pid );
		$email_mailto = 'mailto:' . rawurlencode( (string) $user->user_email ) . '?subject=' . rawurlencode( $subject );
		if ( function_exists( 'mankai_crm_ux_get_inbox_conversation_url' ) ) {
			$inbox_url = (string) mankai_crm_ux_get_inbox_conversation_url( (string) $user->user_email, $uid );
		}
	}

	$gal_id    = (int) get_post_meta( $pid, 'mankai_print_order_gallery_id', true );
	$ship_addr = (array) get_post_meta( $pid, 'mankai_print_order_shipping_address', true );
	$has_addr  = ! empty( $ship_addr['line1'] ) || ! empty( $ship_addr['city'] );
	$next      = mankai_workspace_porders_next_stage( $live['st'], $has_addr );

	return array(
		'order_id'        => $pid,
		'status'          => $live['st'],
		'rush'            => $live['rush'],
		'problem'         => $live['prob'],
		'archived'        => $live['arch'],
		'next_stage'      => $next,
		'can_cancel'      => ! in_array( $live['st'], array( 'cancelled', 'delivered' ), true ),
		'zip_url'         => add_query_arg(
			array(
				'cp_po_download' => $pid,
				'_nonce'         => wp_create_nonce( 'mankai_po_download_' . $pid ),
			),
			admin_url()
		),
		'receipt_url'     => add_query_arg(
			array(
				'cp_po_receipt' => $pid,
				'_nonce'        => wp_create_nonce( 'mankai_po_receipt_' . $pid ),
			),
			admin_url()
		),
		'gallery_url'     => $gal_id > 0 ? mankai_admin_portal_url( 'galleries', array( 'cp_edit_gallery' => $gal_id ) ) : '',
		'open_client_url' => $uid > 0 ? mankai_workspace_url(
			array(
				'entity' => 'client',
				'route'  => 'users',
			),
			array( 'cp_user_id' => $uid )
		) : '',
		'inbox_url'       => $inbox_url,
		'email_mailto'    => $email_mailto,
		'status_nonce'    => wp_create_nonce( 'mankai_print_order_status' ),
		'action_nonce'    => wp_create_nonce( 'mankai_ws_porder_action' ),
	);
}

/**
 * The action_sheet_render provider callback (same chrome as the other workspaces).
 *
 * @param array $a Args from mankai_workspace_porders_action_sheet_args().
 */
function mankai_workspace_porders_action_sheet_render( array $a ) {
	echo mankai_workspace_porders_view_part( 'porder-menu', mankai_workspace_porders_actions_menu_data( $a ), 'mankai_workspace_porders_render_actions_menu' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where the markup is made.
}

// ─────────────────────────────────────────────────────────────────────────────
// Flag AJAX (rush / problem / archived quick toggles)
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'wp_ajax_mankai_ws_porder_flag', 'mankai_workspace_porders_ajax_flag' );
/**
 * Toggle a fulfillment flag from the workspace (action sheet / hero buttons).
 */
function mankai_workspace_porders_ajax_flag() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( __( 'Unauthorized.', 'mankai-crm' ) );
	}
	if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'mankai_ws_porder_action' ) ) {
		wp_send_json_error( __( 'Security check failed.', 'mankai-crm' ) );
	}

	$outcome = mankai_workspace_porders_set_flag(
		absint( wp_unslash( $_POST['order_id'] ?? 0 ) ),
		sanitize_key( wp_unslash( $_POST['flag'] ?? '' ) ),
		! empty( $_POST['value'] ),
		isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : ''
	);
	if ( is_wp_error( $outcome ) ) {
		wp_send_json_error( $outcome->get_error_message() );
	}
	wp_send_json_success( $outcome );
}
