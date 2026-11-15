<?php
/**
 * Messages page: the two links at the bottom of the conversation list.
 *
 * "Chat assistant" opens the chat settings (the topics and what the assistant says) and "Quick responses" opens the
 * saved replies. The links sit under the list, pinned to the bottom of the pane, on screens wide enough for the three
 * panes (assets/css/surfaces/conversations-workspace-links.css hides them where the panes collapse).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The links under the conversation list.
 *
 * @return array<int,array{url:string,label:string,icon:string}> Only the links this person can use.
 */
function mankai_conv_staff_workspace_links() {
	$links = array();
	if ( current_user_can( 'manage_options' ) && function_exists( 'mankai_admin_portal_get_settings_tab_url' ) ) {
		$links[] = array(
			'url'   => (string) mankai_admin_portal_get_settings_tab_url( 'comm-chat' ),
			'label' => __( 'Chat assistant', 'mankai-crm' ),
			'icon'  => '<path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8z"/>',
		);
	}
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		$links[] = array(
			'url'   => (string) mankai_admin_portal_url( 'quick-emails' ),
			'label' => __( 'Quick responses', 'mankai-crm' ),
			'icon'  => '<path d="M13 2 3 14h9l-1 8 10-12h-9z"/>',
		);
	}
	return array_values(
		array_filter(
			$links,
			static function ( $link ) {
				return '' !== $link['url'];
			}
		)
	);
}

/**
 * The footer of the conversation list pane, as HTML (empty when there is no link to show).
 *
 * @return string Escaped markup.
 */
function mankai_conv_staff_workspace_links_html() {
	$links = mankai_conv_staff_workspace_links();
	if ( ! $links ) {
		return '';
	}
	$html = '<nav class="cp-conv-workspace__links" aria-label="' . esc_attr__( 'Messages tools', 'mankai-crm' ) . '">';
	foreach ( $links as $link ) {
		$html .= '<a class="cp-conv-workspace__link" href="' . esc_url( $link['url'] ) . '">';
		$html .= '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $link['icon'] . '</svg>';
		$html .= '<span>' . esc_html( $link['label'] ) . '</span></a>';
	}
	return $html . '</nav>';
}
