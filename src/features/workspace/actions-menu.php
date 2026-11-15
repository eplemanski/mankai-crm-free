<?php
/**
 * The Actions menu: a pill that opens a short list of a record's secondary actions, with the destructive one
 * last, after a divider, in red. The record workspaces (Sessions, Quotes, Invoices, Print orders) print it in
 * their detail toolbar; the editors (session type, gallery, print shop) print it in their page header
 * (mankai_workspace_header_actions_menu()). Its rules are assets/css/components/actions-menu.css, and the
 * script that closes it on a click elsewhere or on Escape, where the workspace script is not loaded, is
 * assets/js/cp-actions-menu.js.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One native details menu item (panel, URL, or workflow). Existing handlers only.
 *
 * @param string               $tag     a|button.
 * @param string               $label   Visible label.
 * @param string               $icon    Dashicon class without prefix.
 * @param array<string,string> $attrs   Extra attributes.
 * @param bool                 $danger  Danger styling.
 */
function mankai_workspace_render_sessions_menupop_item( $tag, $label, $icon, array $attrs = array(), $danger = false ) {
	$tag   = ( 'button' === $tag ) ? 'button' : 'a';
	$class = 'cp-ws-menupop__item' . ( $danger ? ' cp-ws-menupop__item--danger' : '' );
	if ( isset( $attrs['class'] ) ) {
		$class .= ' ' . $attrs['class'];
		unset( $attrs['class'] );
	}
	echo '<' . tag_escape( $tag );
	if ( 'button' === $tag && ! isset( $attrs['type'] ) ) {
		echo ' type="button"';
	}
	echo ' class="' . esc_attr( $class ) . '" role="menuitem"';
	foreach ( $attrs as $k => $v ) {
		echo ' ' . esc_attr( (string) $k ) . '="' . esc_attr( (string) $v ) . '"';
	}
	echo '>';
	echo '<span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>';
	echo esc_html( $label );
	echo '</' . tag_escape( $tag ) . '>';
}

/**
 * Native details summary for the Actions menu.
 *
 * @param string $label Visible label.
 * @param string $classes The pill's classes: the toolbar's gray pill by default, a page header's own item class there.
 * @return void
 */
function mankai_workspace_render_sessions_menupop_summary( $label, $classes = 'crm-btn crm-btn--accent crm-btn--sm' ) {
	echo '<summary class="' . esc_attr( $classes ) . '">';
	echo esc_html( $label );
	echo '<span class="cp-ws-menupop__chevron" aria-hidden="true"><svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg></span>';
	echo '</summary>';
}

/**
 * Open the shared Actions menupop wrapper.
 *
 * @param string|null $label         Summary label.
 * @param string      $summary_class The pill's classes (see mankai_workspace_render_sessions_menupop_summary()).
 * @return void
 */
function mankai_workspace_render_menupop_open( $label = null, $summary_class = 'crm-btn crm-btn--accent crm-btn--sm' ) {
	echo '<div class="cp-ws-split-menus" data-cp-ws-split-menus="1">';
	echo '<details class="cp-ws-menupop">';
	mankai_workspace_render_sessions_menupop_summary( null !== $label ? $label : __( 'Actions', 'mankai-crm' ), $summary_class );
	echo '<div class="cp-ws-menupop__panel" role="menu">';
}

/**
 * Close the shared Actions menupop wrapper.
 *
 * @return void
 */
function mankai_workspace_render_menupop_close() {
	echo '</div></details></div>';
}

/**
 * The Actions menu of an editor's page header, as markup: the pill left of the primary button, with the items
 * in the order given, then, after a divider, the destructive ones (red). Nothing when there are no items.
 *
 * @param array<int,array<string,mixed>> $items Each: label, icon (dashicon without prefix), tag (a|button, default
 *                                              button), attrs (extra attributes; class, id, href, data-*) and
 *                                              danger (true for a destructive item).
 * @return string Escaped markup.
 */
function mankai_workspace_header_actions_menu( array $items ) {
	if ( ! $items ) {
		return '';
	}
	mankai_workspace_enqueue_actions_menu_script();
	ob_start();
	mankai_workspace_render_menupop_open( __( 'Actions', 'mankai-crm' ), 'cp-ap-context-command-bar__item' );
	foreach ( array( false, true ) as $danger ) {
		$group = array_filter(
			$items,
			static function ( $item ) use ( $danger ) {
				return ! empty( $item['danger'] ) === $danger;
			}
		);
		if ( $danger && $group && count( $group ) !== count( $items ) ) {
			echo '<div class="cp-ws-menupop__sep"></div>';
		}
		foreach ( $group as $item ) {
			mankai_workspace_render_sessions_menupop_item(
				'a' === ( $item['tag'] ?? '' ) ? 'a' : 'button',
				(string) ( $item['label'] ?? '' ),
				(string) ( $item['icon'] ?? 'admin-generic' ),
				(array) ( $item['attrs'] ?? array() ),
				$danger
			);
		}
	}
	mankai_workspace_render_menupop_close();
	return (string) ob_get_clean();
}

/**
 * Loads the script that closes an Actions menu on a click elsewhere or on Escape, on a page that does not load the
 * workspace script. Once per request.
 *
 * @return void
 */
function mankai_workspace_enqueue_actions_menu_script() {
	$js = 'assets/js/cp-actions-menu.js';
	wp_enqueue_script( 'mankai-actions-menu', trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js ), true );
}
