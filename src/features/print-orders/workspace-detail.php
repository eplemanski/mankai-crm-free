<?php
/**
 * The print order detail pane: what mankai_workspace_porders_render_detail() (workspace-provider.php) reads and
 * prints. Its values are read once, in the order the pane has always read them, into one array keyed by the
 * pane's variable names, and the activity list is built from them. Each card then prints from those values:
 * the hero and the Order card in the main column; the next step, Problem, Notes, Payment and Activity cards in
 * the side column.
 *
 * Loaded from workspace-provider.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the pane shows about one order, read in the order the pane has always read it: the live stage and
 * flags, the line items, the amounts and a money formatter in the order's currency, the client, the gallery,
 * shipping and tracking, the payment record, the internal notes, and the stage and flag nonces.
 *
 * @param int $pid Order ID (a published print order).
 * @return array<string, mixed> Keyed by the pane's variable names (live, st, items, money, gross, refunded, ...).
 */
function mankai_workspace_porders_detail_values( $pid ) {
	$live  = mankai_workspace_porders_live( $pid );
	$st    = $live['st'];
	$items = mankai_workspace_porders_items( $pid );

	$currency = get_post_meta( $pid, 'mankai_currency', true );
	$currency = strtoupper( (string) ( $currency ? $currency : ( function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD' ) ) );
	$money    = static function ( $amount ) use ( $currency ) {
		return function_exists( 'mankai_portal_format_money' )
			? wp_strip_all_tags( mankai_portal_format_money( (float) $amount, $currency ) )
			: number_format_i18n( (float) $amount, 2 );
	};

	$amount   = function_exists( 'mankai_portal_payment_get_net_applied_amount' ) ? (float) mankai_portal_payment_get_net_applied_amount( $pid ) : (float) get_post_meta( $pid, 'mankai_amount', true );
	$gross    = function_exists( 'mankai_portal_payment_get_ledger_gross_amount' ) ? (float) mankai_portal_payment_get_ledger_gross_amount( $pid ) : $amount;
	$refunded = max( 0.0, $gross - $amount );

	$uid   = (int) get_post_meta( $pid, 'mankai_client_user_id', true );
	$user  = $uid > 0 ? get_userdata( $uid ) : null;
	$cname = $user ? (string) $user->display_name : __( 'No client', 'mankai-crm' );
	$cmail = $user ? (string) $user->user_email : '';

	$gal_id    = (int) get_post_meta( $pid, 'mankai_print_order_gallery_id', true );
	$gal_title = $gal_id ? html_entity_decode( (string) get_the_title( $gal_id ), ENT_QUOTES, 'UTF-8' ) : '';

	$ship_addr = (array) get_post_meta( $pid, 'mankai_print_order_shipping_address', true );
	$has_addr  = ! empty( $ship_addr['line1'] ) || ! empty( $ship_addr['city'] );
	$ship_mode = sanitize_key( (string) get_post_meta( $pid, 'mankai_print_order_shipping_mode', true ) );
	$tracking  = function_exists( 'mankai_portal_print_order_get_tracking' ) ? mankai_portal_print_order_get_tracking( $pid ) : array(
		'url'  => '',
		'note' => '',
	);

	$paid_at = (string) get_post_meta( $pid, 'mankai_paid_at', true );
	$paid_ts = $paid_at ? (int) strtotime( $paid_at ) : 0;
	$crt_ts  = (int) get_post_time( 'U', false, $pid );
	$gateway = sanitize_text_field( (string) get_post_meta( $pid, 'mankai_gateway_provider', true ) );
	$method  = sanitize_text_field( (string) get_post_meta( $pid, 'mankai_payment_method', true ) );
	$txn     = sanitize_text_field( (string) get_post_meta( $pid, 'mankai_gateway_transaction_id', true ) );
	$notes   = trim( (string) get_post_meta( $pid, MANKAI_PRINT_ORDER_NOTES_META, true ) );

	$method_label = '' !== $method ? ucwords( str_replace( '_', ' ', $method ) ) : ( '' !== $gateway ? ucwords( $gateway ) : '' );

	$status_nonce = wp_create_nonce( 'mankai_print_order_status' );
	$flag_nonce   = wp_create_nonce( 'mankai_ws_porder_action' );

	return array(
		'live'         => $live,
		'st'           => $st,
		'items'        => $items,
		'money'        => $money,
		'gross'        => $gross,
		'refunded'     => $refunded,
		'uid'          => $uid,
		'cname'        => $cname,
		'cmail'        => $cmail,
		'gal_id'       => $gal_id,
		'gal_title'    => $gal_title,
		'ship_addr'    => $ship_addr,
		'has_addr'     => $has_addr,
		'ship_mode'    => $ship_mode,
		'tracking'     => $tracking,
		'paid_ts'      => $paid_ts,
		'crt_ts'       => $crt_ts,
		'txn'          => $txn,
		'notes'        => $notes,
		'method_label' => $method_label,
		'status_nonce' => $status_nonce,
		'flag_nonce'   => $flag_nonce,
	);
}

/**
 * What the pane derives from those values for display: the hero's tone, the guided next step, how the order
 * reaches the client, the address lines, whether tracking is a link, the notes as shown, and the receipt link.
 *
 * @param int                  $pid  Order ID.
 * @param array<string, mixed> $view The pane's values (mankai_workspace_porders_detail_values()).
 * @return array<string, mixed> tone, step, mode_label, addr_lines, track_is_link, notes_display and receipt_url.
 */
function mankai_workspace_porders_detail_display( $pid, array $view ) {
	$live      = $view['live'];
	$st        = $view['st'];
	$ship_addr = $view['ship_addr'];
	$has_addr  = $view['has_addr'];
	$ship_mode = $view['ship_mode'];
	$tracking  = $view['tracking'];
	$notes     = $view['notes'];

	// Tone follows the same visual language as the invoice hero.
	$tone = 'info';
	if ( $live['prob'] ) {
		$tone = 'danger';
	} elseif ( 'pending' === $st ) {
		$tone = 'warn';
	} elseif ( 'delivered' === $st ) {
		$tone = 'ok';
	} elseif ( 'cancelled' === $st ) {
		$tone = 'neutral';
	}

	$step = ( ! $live['arch'] && 'pending' !== $st )
		? mankai_workspace_porders_next_step( $st, $has_addr, '' !== $tracking['url'] )
		: null;

	$mode_label = __( 'Ships direct to client', 'mankai-crm' );
	if ( 'intercept' === $ship_mode ) {
		$mode_label = __( 'QC & ship (via studio)', 'mankai-crm' );
	}
	if ( ! $has_addr ) {
		$mode_label = __( 'Studio pickup', 'mankai-crm' );
	}

	$addr_lines = array();
	if ( $has_addr ) {
		$addr_lines[] = trim( (string) ( $ship_addr['line1'] ?? '' ) . ' ' . (string) ( $ship_addr['line2'] ?? '' ) );
		$addr_lines[] = trim( (string) ( $ship_addr['city'] ?? '' ) . ( ! empty( $ship_addr['state'] ) ? ', ' . (string) $ship_addr['state'] : '' ) . ' ' . (string) ( $ship_addr['zip'] ?? '' ) );
		if ( ! empty( $ship_addr['country'] ) ) {
			$addr_lines[] = (string) $ship_addr['country'];
		}
		$addr_lines = array_filter( array_map( 'trim', $addr_lines ) );
	}
	$track_is_link = '' !== $tracking['url'] && (bool) wp_http_validate_url( $tracking['url'] );
	$notes_display = trim( wp_strip_all_tags( $notes ) );

	$receipt_url = add_query_arg(
		array(
			'cp_po_receipt' => $pid,
			'_nonce'        => wp_create_nonce( 'mankai_po_receipt_' . $pid ),
		),
		admin_url()
	);

	return array(
		'tone'          => $tone,
		'step'          => $step,
		'mode_label'    => $mode_label,
		'addr_lines'    => $addr_lines,
		'track_is_link' => $track_is_link,
		'notes_display' => $notes_display,
		'receipt_url'   => $receipt_url,
	);
}

/**
 * The pane's activity list, newest first: order placed, payment received, every logged fulfillment event, and
 * the refund when there is one (it has no time, so it sorts to the top).
 *
 * @param int                  $pid  Order ID.
 * @param array<string, mixed> $view The pane's values (mankai_workspace_porders_detail_values()).
 * @return array<int, array<string, mixed>> Events: t (time), label, detail and type.
 */
function mankai_workspace_porders_detail_events( $pid, array $view ) {
	$crt_ts       = $view['crt_ts'];
	$paid_ts      = $view['paid_ts'];
	$money        = $view['money'];
	$gross        = $view['gross'];
	$refunded     = $view['refunded'];
	$method_label = $view['method_label'];

	$events   = array();
	$events[] = array(
		't'      => $crt_ts,
		'label'  => __( 'Order placed', 'mankai-crm' ),
		'detail' => '',
		'type'   => 'default',
	);
	if ( $paid_ts > 0 ) {
		$events[] = array(
			't'      => $paid_ts,
			'label'  => __( 'Payment received', 'mankai-crm' ),
			'detail' => trim( $money( $gross ) . ( '' !== $method_label ? ' · ' . $method_label : '' ) ),
			'type'   => 'payment',
		);
	}
	$events = array_merge( $events, mankai_workspace_porders_detail_log_events( $pid ) );
	if ( $refunded > 0.009 ) {
		$events[] = array(
			't'      => 0,
			'label'  => __( 'Refund issued', 'mankai-crm' ),
			'detail' => $money( $refunded ),
			'type'   => 'problem',
		);
	}
	usort(
		$events,
		static function ( $a, $b ) {
			$at = (int) ( $a['t'] ?? 0 );
			$bt = (int) ( $b['t'] ?? 0 );
			if ( 0 === $at && 0 === $bt ) {
				return 0;
			}
			if ( 0 === $at ) {
				return -1;
			}
			if ( 0 === $bt ) {
				return 1;
			}
			return $bt <=> $at;
		}
	);
	return $events;
}

/**
 * The order's activity log (MANKAI_PRINT_ORDER_ACTIVITY_META) as pane events: each stored entry that has a time,
 * labelled and typed by its kind.
 *
 * @param int $pid Order ID.
 * @return array<int, array<string, mixed>> Events: t (time), label, detail and type, in log order.
 */
function mankai_workspace_porders_detail_log_events( $pid ) {
	$events = array();

	$log = get_post_meta( $pid, MANKAI_PRINT_ORDER_ACTIVITY_META, true );
	foreach ( ( is_array( $log ) ? $log : array() ) as $ev ) {
		if ( ! is_array( $ev ) || empty( $ev['t'] ) ) {
			continue;
		}
		$k        = sanitize_key( (string) ( $ev['k'] ?? '' ) );
		$labels   = array(
			'status'   => __( 'Stage changed', 'mankai-crm' ),
			'tracking' => __( 'Tracking updated', 'mankai-crm' ),
			'problem'  => __( 'Problem flag', 'mankai-crm' ),
			'rush'     => __( 'Rush flag', 'mankai-crm' ),
			'archived' => _x( 'Archive', 'name of the archive area, tab or badge', 'mankai-crm' ),
			'note'     => __( 'Notes updated', 'mankai-crm' ),
		);
		$type_map = array(
			'status'   => 'status',
			'tracking' => 'tracking',
			'problem'  => 'problem',
			'rush'     => 'default',
			'archived' => 'default',
			'note'     => 'default',
		);
		$events[] = array(
			't'      => (int) $ev['t'],
			'label'  => $labels[ $k ] ?? ucwords( str_replace( '_', ' ', $k ) ),
			'detail' => mankai_workspace_porders_history_text( $k, sanitize_text_field( (string) ( $ev['d'] ?? '' ) ) ), // Stored in English: shown in the reader's language.
			'type'   => $type_map[ $k ] ?? 'default',
		);
	}
	return $events;
}

/**
 * Prints the hero card, toned by the order's state: the client on the left, how the order reaches them on the
 * right.
 *
 * @param int                  $pid  Order ID.
 * @param array<string, mixed> $view The pane's values (mankai_workspace_porders_detail_values() and _display()).
 * @return void
 */
function mankai_workspace_porders_detail_hero( $pid, array $view ) {
	$tone = $view['tone'];

	echo '<div class="crm-card cp-ws-pod__hero cp-ws-pod__hero--' . esc_attr( $tone ) . '"><div class="crm-card__body">';

	echo '<div class="cp-po-identity">';
	mankai_workspace_porders_detail_hero_client( $pid, $view );

	mankai_workspace_porders_detail_hero_delivery( $view );
	echo '</div>';

	echo '</div></div>'; // hero
}

/**
 * Prints the hero's client half: avatar, name (a link to the client when there is one), email, and the Rush
 * toggle and Archived chips.
 *
 * @param int                  $pid  Order ID.
 * @param array<string, mixed> $view The pane's values (mankai_workspace_porders_detail_values()).
 * @return void
 */
function mankai_workspace_porders_detail_hero_client( $pid, array $view ) {
	echo mankai_workspace_porders_view_part( 'client', mankai_workspace_porders_hero_client_data( $pid, $view ), 'mankai_workspace_porders_render_hero_client' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where the markup is made.
}

/**
 * Prints the hero's delivery half: how the order reaches the client, the shipping address, and tracking (a
 * link when it is a valid URL, else the text), with the tracking note.
 *
 * @param array<string, mixed> $view The pane's values (mankai_workspace_porders_detail_values() and _display()).
 * @return void
 */
function mankai_workspace_porders_detail_hero_delivery( array $view ) {
	echo mankai_workspace_porders_view_part( 'delivery', mankai_workspace_porders_delivery_box_data( $view ), 'mankai_workspace_porders_render_delivery_box' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where the markup is made.
}

/**
 * Prints the Order card: its head (item count, the session or gallery link, the stage picker) and its body
 * (the line items and total, or a note when the order has none).
 *
 * @param int                  $pid  Order ID.
 * @param array<string, mixed> $view The pane's values (mankai_workspace_porders_detail_values()).
 * @return void
 */
function mankai_workspace_porders_detail_order_card( $pid, array $view ) {
	$st           = $view['st'];
	$items        = $view['items'];
	$money        = $view['money'];
	$gross        = $view['gross'];
	$gal_id       = $view['gal_id'];
	$gal_title    = $view['gal_title'];
	$status_nonce = $view['status_nonce'];

	$item_count = is_array( $items ) ? count( $items ) : 0;
	echo '<div class="crm-card cp-ws-pod__card cp-ws-pod__card--order">';
	echo '<div class="crm-card__header"><h3 class="crm-card__title">' . esc_html_x( 'Order', 'print order', 'mankai-crm' );
	if ( $item_count > 0 ) {
		echo ' <span class="cp-ws-pod__order-count">' . esc_html( (string) $item_count ) . '</span>';
	}
	echo '</h3>';
	echo '<div class="cp-po-order-head-end">';
	$session_id    = $gal_id > 0 ? absint( get_post_meta( $gal_id, 'mankai_session_id', true ) ) : 0;
	$session_title = $session_id ? html_entity_decode( (string) get_the_title( $session_id ), ENT_QUOTES, 'UTF-8' ) : '';
	if ( $session_id > 0 ) {
		echo '<a class="cp-ws-pod__gal-link" href="' . esc_url( mankai_admin_portal_url( 'sessions', array( 'cp_session_id' => $session_id ) ) ) . '">' . esc_html( '' !== $session_title ? $session_title : __( 'Open session', 'mankai-crm' ) ) . '</a>';
	} elseif ( $gal_id > 0 ) {
		echo '<a class="cp-ws-pod__gal-link" href="' . esc_url( mankai_admin_portal_url( 'galleries', array( 'cp_edit_gallery' => $gal_id ) ) ) . '">' . esc_html( '' !== $gal_title ? $gal_title : __( 'Open gallery', 'mankai-crm' ) ) . '</a>';
	}
	mankai_workspace_porders_render_status_picker( $pid, $st, $status_nonce );
	echo '</div>';
	echo '</div><div class="crm-card__body">';
	mankai_workspace_porders_detail_items( $items, $money, $gross );
	echo '</div></div>';
}

/**
 * Prints the Order card's line items (thumbnail, name, size, options and quantity, line price) and the order
 * total.
 *
 * @param array<int, array<string, mixed>> $items Line items (mankai_workspace_porders_items()), at least one.
 * @param callable                         $money Formats an amount in the order's currency.
 * @param float                            $gross The order total.
 * @return void
 */
function mankai_workspace_porders_detail_items( array $items, $money, $gross ) {
	echo mankai_workspace_porders_view_part( 'items', mankai_workspace_porders_items_card_data( $items, $money, $gross ), 'mankai_workspace_porders_render_items_card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where the markup is made.
}

/**
 * Prints the side column's next-step card, unless the order is archived: "Waiting on payment" while it is
 * pending, else the guided next step and its button (nothing when the order has no next stage).
 *
 * @param int                  $pid  Order ID.
 * @param array<string, mixed> $view The pane's values (mankai_workspace_porders_detail_values() and _display()).
 * @return void
 */
function mankai_workspace_porders_detail_next_card( $pid, array $view ) {
	$data = mankai_workspace_porders_next_card_data( $pid, $view['live'], $view['step'], $view['status_nonce'] );
	if ( '' !== $data['kind'] ) {
		echo mankai_workspace_porders_view_part( 'next', $data, 'mankai_workspace_porders_render_next_card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where the markup is made.
	}
}

/**
 * Prints the side column's Problem card: the problem note with Edit and Resolve when the order is flagged,
 * else "No problem flagged" and the button that opens the Flag a problem panel.
 *
 * @param int                  $pid        Order ID.
 * @param array<string, mixed> $live       The order's live stage and flags (mankai_workspace_porders_live()).
 * @param string               $flag_nonce Nonce for the flag toggles (mankai_ws_porder_action).
 * @return void
 */
function mankai_workspace_porders_detail_problem_card( $pid, array $live, $flag_nonce ) {
	echo mankai_workspace_porders_view_part( 'problem', mankai_workspace_porders_problem_card_data( $pid, $live, $flag_nonce ), 'mankai_workspace_porders_render_problem_card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where the markup is made.
}

/**
 * Prints the side column's Notes card: the internal notes (line breaks kept) and an Edit or "+ Add a note"
 * button that opens the notes panel. Its data and markup are in view-parts.php; a screen that draws the card itself
 * gets a placeholder here.
 *
 * @param string $notes_display The internal notes as shown (tags stripped, trimmed).
 * @return void
 */
function mankai_workspace_porders_detail_notes_card( $notes_display ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo mankai_workspace_porders_view_part( 'porder-notes', mankai_workspace_porders_notes_card_data( $notes_display ), 'mankai_workspace_porders_render_notes_card' );
}

/**
 * Prints the side column's Payment card: the receipt link, the amount, any refund, when it was paid, the
 * method and the gateway's transaction ID.
 *
 * @param array<string, mixed> $view The pane's values (mankai_workspace_porders_detail_values() and _display()).
 * @return void
 */
function mankai_workspace_porders_detail_payment_card( array $view ) {
	echo mankai_workspace_porders_view_part( 'payment', mankai_workspace_porders_payment_card_data( $view ), 'mankai_workspace_porders_render_payment_card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where the markup is made.
}

/**
 * Prints the side column's Activity card: each event with its icon, title, when it happened and its detail. Its data
 * and markup are in view-parts.php; a screen that draws the card itself gets a placeholder here.
 *
 * @param array<int, array<string, mixed>> $events The pane's events (mankai_workspace_porders_detail_events()).
 * @return void
 */
function mankai_workspace_porders_detail_activity_card( array $events ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo mankai_workspace_porders_view_part( 'porder-activity', mankai_workspace_porders_activity_card_data( $events ), 'mankai_workspace_porders_render_activity_card' );
}
