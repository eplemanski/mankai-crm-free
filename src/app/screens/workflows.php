<?php
/**
 * The Workflows screen: what the browser needs to draw `route=workflows` (its chunk, its first operations, the
 * addresses it is drawn in place for) and the `workflows` resource it reads and writes (the list, a workflow's run
 * history, the system workflow view, its words, and a row's paid action). The resource's callbacks are in
 * ../resources/workflows.php, read only when one of its operations is asked for.
 *
 * The route is also the workflow builder (`cp_wf_edit`, `cp_wf_new`) and takes the old run-history links (`cp_wf_activity`,
 * `wf_id`, which redirect before anything is drawn: src/app/old-links/workflows.php). The browser draws the two pages of
 * those the free plugin makes (a system workflow's summary, and the page that says where the builder comes from); where a
 * builder add-on is attached, its own screen (workflows-edit, a module's) takes the address, and the PHP builder is what
 * mankai_app=0 or a build that is not on disk gets. Those addresses are editors, a page of their own: they are not in the
 * screen's `params`, so a link to one is a page load. A custom workflow the studio's mode does not use goes back to the list
 * (mankai_app_workflows_scope_redirects(), src/app/old-links/workflows.php).
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen", and screens/workflows.md.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The request readers (unslashed and cleaned where they are read).
require_once dirname( __DIR__, 2 ) . '/core/request-input.php';

add_filter( 'mankai_app_screens', 'mankai_app_screen_workflows' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_workflows' );

/**
 * The Workflows screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_workflows( $screens ) {
	$screens              = is_array( $screens ) ? $screens : array();
	$screens['workflows'] = array(
		'chunk'   => 'workflows',
		// The column filters keep their own scripts (CONTRACT.md 5c). The remembered view is applied by the list operation.
		'scripts' => array( 'column-filter', 'filter-menu' ),
		'early'   => false,
		'params'  => array( 'wf_tab', 'cp_wf_search', 'cp_wf_enabled', 'cp_wf_issues', 'cp_wf_trigger', 'cp_wf_page' ),
		'first'   => array(
			array(
				'id'       => 'list',
				'resource' => 'workflows',
				'op'       => 'list',
			),
			array(
				'id'       => 'strings',
				'resource' => 'workflows',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `workflows` resource. Every operation is the administrator's, as the page and its handlers are.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_workflows( $resources ) {
	$resources              = is_array( $resources ) ? $resources : array();
	$may                    = 'mankai_app_workflows_may';
	$resources['workflows'] = array(
		'file'    => dirname( __DIR__ ) . '/resources/workflows.php',
		'version' => 'mankai_app_workflows_version',
		'ops'     => array(
			'list'       => array(
				'callback'   => 'mankai_app_workflows_op_list',
				'permission' => $may,
				'args'       => array(
					'wf_tab'           => 'key',
					'cp_wf_search'     => 'text',
					'cp_wf_enabled'    => 'key',
					'cp_wf_issues'     => 'key',
					'cp_wf_trigger'    => 'key',
					'cp_wf_page'       => 'int',
					'cp_wf_hist'       => 'key',
					'cp_wf_edit'       => 'key',
					'cp_wf_new'        => 'text',
					'from_list'        => 'bool',
					// What the free list's handlers (list-manage.php) say they did, on the list they send the studio back to.
					'cp_wf_deleted'    => 'int',
					'cp_wf_toggled'    => 'key',
					'cp_wf_cannot_run' => 'key',
					'cp_wf_paused_on'  => 'int',
				),
			),
			'history'    => array(
				'callback'   => 'mankai_app_workflows_op_history',
				'permission' => $may,
				'args'       => array(
					'id' => array(
						'type'     => 'key',
						'required' => true,
					),
				),
			),
			'strings'    => array(
				'callback'   => 'mankai_app_workflows_op_strings',
				'permission' => $may,
			),
			'row_action' => array(
				'callback'   => 'mankai_app_workflows_op_row_action',
				'permission' => $may,
				'write'      => true,
				'args'       => array(
					'id'      => 'text',
					'action'  => 'key',
					'version' => 'key',
				),
			),
		),
	);
	return $resources;
}

/**
 * Whether the PHP page would send this workflow's address back to the list: a custom workflow the studio's mode does
 * not use (mankai_portal_admin_workflows_render_detail()).
 *
 * @param string $edit_id The workflow id asked for ('' for a new one).
 * @return bool
 */
function mankai_app_workflows_scope_redirects( $edit_id ) {
	if ( '' === $edit_id || ! function_exists( 'mankai_portal_wf_get' ) || ! function_exists( 'mankai_portal_wf_scope_allows' ) ) {
		return false;
	}
	$workflow = mankai_portal_wf_get( $edit_id );
	if ( ! $workflow || ! empty( $workflow['_system'] ) ) {
		return false;
	}
	$mode_scope = function_exists( 'mankai_portal_wf_scope_from_modules' ) ? mankai_portal_wf_scope_from_modules() : 'both';
	return ! mankai_portal_wf_scope_allows( $workflow['scope'] ?? 'both', $mode_scope );
}
