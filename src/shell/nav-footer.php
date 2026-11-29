<?php
/**
 * The top bar's footer group: the Settings gear the bar's utility zone prints beside search and the account menu.
 *
 * {@see mankai_admin_portal_get_shell_workspaces_for_context()} hands it out after the flat top-nav group, and
 * mankai_admin_portal_render_sidebar() splits it off as the bar's footer items
 * ({@see mankai_admin_portal_sidebar_split_footer_sections()}).
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The footer group: one Settings entry. The website hub is a group inside the shared Settings rail
 * (mankai_admin_portal_get_combined_settings_panel_tree()), so it has no row of its own here.
 *
 * Group shape: array( 'key' => 'footer', 'label' => '', 'items' => array ).
 *
 * @return array{key:string,label:string,items:array<int, array<string, mixed>>}
 */
function mankai_admin_portal_get_shell_footer_group() {
	$icon = mankai_admin_portal_get_nav_icon_set();

	return array(
		'key'   => 'footer',
		'label' => '',
		'items' => array(
			array(
				'label'       => __( 'Settings', 'mankai-crm' ),
				'route'       => 'settings',
				'icon'        => $icon['settings'],
				'peer_routes' => array( 'system-health' ),
				'side_panel'  => 'studio',
			),
		),
	);
}
