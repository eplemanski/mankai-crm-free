<?php
/**
 * The print order view's Actions menu as a part (view `porder`, kind `porder-menu`): its rows are decided apart from
 * their markup, the PHP page prints the menu from them, and a screen that draws the menu itself gets the same rows
 * (src/app/resources/print-orders-parts.php) and an empty placeholder in the menu's place. A row is a link, a button or
 * a divider, with the attributes the view's scripts and the screen's actions read.
 *
 * Loaded from workspace-provider.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The rows that open the order's side panels (Tracking, Shipping address, Internal notes), then a divider; none when the
 * edit modules are not loaded.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_workspace_porders_menu_panel_rows() {
	if ( ! function_exists( 'mankai_portal_print_order_edit_module_rows' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'features/print-orders/edit-panels.php' );
	}
	if ( ! function_exists( 'mankai_portal_print_order_edit_module_rows' ) ) {
		return array();
	}
	$rows = array();
	foreach ( mankai_portal_print_order_edit_module_rows() as $slug => $row ) {
		$rows[] = mankai_workspace_menu_row(
			'button',
			(string) $row['label'],
			(string) $row['icon'],
			array(
				'class'               => 'cp-sv-panel-trigger',
				'data-cp-panel'       => $slug,
				'data-cp-panel-title' => (string) $row['label'],
			)
		);
	}
	$rows[] = mankai_workspace_menu_sep();
	return $rows;
}

/**
 * A flag row (rush, problem, archived) that turns the flag on or off.
 *
 * @param array<string,mixed> $a     mankai_workspace_porders_action_sheet_args().
 * @param string              $flag  rush|problem|archived.
 * @param string              $label Visible words.
 * @param string              $icon  Dashicon name.
 * @param bool                $on    Whether the flag is on now (the row turns it off).
 * @return array<string,mixed>
 */
function mankai_workspace_porders_menu_flag_row( array $a, $flag, $label, $icon, $on ) {
	return mankai_workspace_menu_row(
		'button',
		$label,
		$icon,
		array(
			'data-cp-ws-porder-flag' => $flag,
			'data-cp-flag-value'     => $on ? '0' : '1',
			'data-cp-porder'         => (string) (int) ( $a['order_id'] ?? 0 ),
			'data-cp-nonce'          => (string) ( $a['action_nonce'] ?? '' ),
		)
	);
}

/**
 * The Actions menu's data: its label and its rows in print order.
 *
 * @param array<string,mixed> $a mankai_workspace_porders_action_sheet_args().
 * @return array{label:string,items:array<int,array<string,mixed>>}
 */
function mankai_workspace_porders_actions_menu_data( array $a ) {
	$pid   = (string) (int) ( $a['order_id'] ?? 0 );
	$items = mankai_workspace_porders_menu_panel_rows();
	if ( ! empty( $a['zip_url'] ) ) {
		$items[] = mankai_workspace_menu_row( 'link', __( 'Download print files (ZIP)', 'mankai-crm' ), 'download', array( 'href' => (string) $a['zip_url'] ) );
	}
	if ( ! empty( $a['receipt_url'] ) ) {
		$items[] = mankai_workspace_menu_row(
			'link',
			__( 'View receipt', 'mankai-crm' ),
			'media-text',
			array(
				'href'   => (string) $a['receipt_url'],
				'target' => '_blank',
				'rel'    => 'noopener',
			)
		);
	}
	$items[] = mankai_workspace_porders_menu_flag_row( $a, 'rush', empty( $a['rush'] ) ? __( 'Mark as rush', 'mankai-crm' ) : __( 'Clear rush flag', 'mankai-crm' ), 'superhero-alt', ! empty( $a['rush'] ) );
	if ( empty( $a['problem'] ) ) {
		$items[] = mankai_workspace_menu_row(
			'button',
			__( 'Flag a problem', 'mankai-crm' ),
			'warning',
			array(
				'class'               => 'cp-sv-panel-trigger',
				'data-cp-panel'       => 'problem',
				'data-cp-panel-title' => __( 'Flag a problem', 'mankai-crm' ),
			)
		);
	} else {
		$items[] = mankai_workspace_porders_menu_flag_row( $a, 'problem', __( 'Resolve problem', 'mankai-crm' ), 'warning', true );
	}
	$items[] = mankai_workspace_porders_menu_flag_row( $a, 'archived', empty( $a['archived'] ) ? __( 'Archive order', 'mankai-crm' ) : __( 'Unarchive order', 'mankai-crm' ), 'archive', ! empty( $a['archived'] ) );
	if ( ! empty( $a['gallery_url'] ) ) {
		$items[] = mankai_workspace_menu_row( 'link', __( 'Open gallery', 'mankai-crm' ), 'format-gallery', array( 'href' => (string) $a['gallery_url'] ) );
	}
	if ( ! empty( $a['can_cancel'] ) ) {
		$items[] = mankai_workspace_menu_sep();
		$items[] = mankai_workspace_menu_row(
			'button',
			__( 'Cancel order', 'mankai-crm' ),
			'dismiss',
			array(
				'data-cp-ws-porder-stage' => 'cancelled',
				'data-cp-porder'          => $pid,
				'data-cp-nonce'           => (string) ( $a['status_nonce'] ?? '' ),
			),
			true
		);
	}
	return array(
		'label' => __( 'Actions', 'mankai-crm' ),
		'items' => $items,
	);
}

/**
 * The Actions menu's markup, from its data.
 *
 * @param array{label:string,items:array<int,array<string,mixed>>} $data mankai_workspace_porders_actions_menu_data().
 * @return string Escaped markup.
 */
function mankai_workspace_porders_render_actions_menu( array $data ) {
	ob_start();
	mankai_workspace_render_menupop_open( (string) $data['label'] );
	foreach ( $data['items'] as $row ) {
		if ( 'sep' === $row['kind'] ) {
			echo '<div class="cp-ws-menupop__sep"></div>';
			continue;
		}
		mankai_workspace_render_sessions_menupop_item( 'link' === $row['kind'] ? 'a' : 'button', $row['label'], $row['icon'], $row['attrs'], $row['danger'] );
	}
	mankai_workspace_render_menupop_close();
	return (string) ob_get_clean();
}
