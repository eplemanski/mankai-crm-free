<?php
/**
 * Resource `workflows`: the Workflows page (route `workflows`, src/features/workflows/workflows-page.php) as data.
 *
 * `list` reads through the page's own functions (workflows-list-parts.php, list-filters.php): the same pools, the same
 * filters with their counts and addresses, the same rows' words, pages and empty states for the same address. Its
 * arguments are the page's address arguments (wf_tab, cp_wf_search, cp_wf_enabled, cp_wf_issues, cp_wf_trigger,
 * cp_wf_page) and the old history link (cp_wf_hist), and the
 * remembered view applies as on the page. Given a builder address (cp_wf_edit, cp_wf_new) it answers the page the free
 * plugin makes of it instead (workflows-detail.php). `history` is the run history dialog's data, the one the dialog's
 * admin-ajax action sends.
 *
 * Each custom workflow's row has the free controls the PHP list prints (list-manage.php): Open where no workflow builder
 * is installed, Turn on / Turn off (a link to the free admin-post handler, a page load as on the PHP list) and Delete.
 * The one write is `row_action`: Delete runs here, through the free delete (delete-undo.php); a control a paid module
 * adds (the filter `mankai_app_workflows_actions`, Edit in place of Open) runs through `mankai_app_workflows_run_action`.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/list-pager.php';
require_once __DIR__ . '/workflows-strings.php';
require_once __DIR__ . '/workflows-detail.php';

if ( function_exists( 'mankai_portal_lazy_require' ) ) {
	mankai_portal_lazy_require( 'features/workflows/workflows-page.php' );
}

/**
 * Permission for every operation here: staff, which is the administrator (mankai_app_is_staff()), as the page and its handlers ask.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_workflows_may( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * The collection's version: every workflow, as stored.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return string
 */
function mankai_app_workflows_version( array $args = array() ) {
	unset( $args );
	return mankai_app_version_of( mankai_portal_wf_get_all() );
}

/**
 * One workflow's row, in the words the page prints.
 *
 * @param array<string,mixed> $wf            The workflow.
 * @param bool                $is_system_tab Whether the System tab is showing.
 * @param array<string,array> $run_stats     Run counts, last run and errors by workflow id.
 * @param array<string,mixed> $actions       The paid module's controls for it (mankai_app_workflows_row_actions()).
 * @return array<string,mixed>
 */
function mankai_app_shape_workflows_row( array $wf, $is_system_tab, array $run_stats, array $actions ) {
	$p = mankai_portal_admin_workflows_row_parts( $wf, $is_system_tab, $run_stats );
	return array(
		'id'          => $p['id'],
		'version'     => mankai_app_version_of( $wf ),
		'title'       => mankai_app_shown_text( $p['title'] ),
		'description' => mankai_app_shown_text( $p['description'] ),
		'type'        => $p['type'],
		'trigger'     => mankai_app_shown_text( $p['trigger'] ),
		'steps'       => $p['steps'],
		'enabled'     => array(
			'on'   => $p['enabled'],
			'text' => $p['enabled'] ? __( 'On', 'mankai-crm' ) : __( 'Off', 'mankai-crm' ),
		),
		'last'        => array(
			'never' => '' === $p['last'],
			'text'  => '' === $p['last'] ? __( 'Never', 'mankai-crm' ) : $p['last'],
		),
		'runs'        => (string) $p['runs'],
		'issues'      => array(
			'has'  => $p['errors'] > 0,
			'text' => $p['errors'] > 0 ? $p['issues'] : __( 'None', 'mankai-crm' ),
		),
		'open_url'    => $is_system_tab ? mankai_app_url( $p['open_url'] ) : '',
		'actions'     => $actions,
	);
}

/**
 * The empty state of the list: its words, and its drawing (or the icon where the drawing is missing).
 *
 * @param bool $filtered  Whether a search or filter is set.
 * @param bool $is_system Whether the System tab is showing.
 * @return array{title:string,text:string,icon:string,filtered:bool,art:array{src:string,placement:string,size:int}|null}
 */
function mankai_app_workflows_empty( $filtered, $is_system ) {
	$p         = mankai_portal_admin_workflows_empty_parts( $filtered, $is_system );
	$art       = function_exists( 'mankai_illust_parts' ) ? mankai_illust_parts(
		$filtered ? 'no-search-results' : 'workflow-running',
		array(
			'placement' => $filtered ? 'search' : 'empty',
			'class'     => 'crm-empty__illust',
		)
	) : null;
	$placement = $filtered ? 'search' : 'empty';
	return array(
		'title'    => $p['title'],
		'text'     => $p['text'],
		'icon'     => $p['icon'],
		'filtered' => $p['filtered'],
		'art'      => $art ? array(
			'src'       => mankai_app_url( $art['src'] ),
			'placement' => $placement,
			'size'      => (int) $art['width'],
		) : null,
	);
}

/**
 * The line the PHP list prints in the Custom list's region where no workflow builder is installed, from the same
 * mankai_portal_separate_pro_notice() and its filter, or '' for none.
 *
 * @param bool $is_system Whether the System tab is showing.
 * @return string
 */
function mankai_app_workflows_builder_note( $is_system ) {
	return ! $is_system && ! mankai_portal_wf_builder_present() ? mankai_portal_separate_pro_notice( 'workflows' ) : '';
}

/**
 * The free controls of a custom workflow's row, as the PHP list prints them (workflows-list-parts.php and
 * list-manage.php): Open before Run history where no builder is installed, Turn on / Turn off and Delete after it.
 *
 * @param array<string,mixed> $wf The workflow.
 * @return array{before:array<int,array<string,mixed>>,after:array<int,array<string,mixed>>}
 */
function mankai_app_workflows_free_actions( array $wf ) {
	$manage = mankai_portal_wf_row_manage_parts( $wf );
	$p      = mankai_portal_admin_workflows_row_parts( $wf, false, array() );
	return array(
		'before' => mankai_portal_wf_builder_present() ? array() : array(
			mankai_app_workflows_clean_action(
				array(
					'key'     => 'open',
					'label'   => __( 'Open', 'mankai-crm' ),
					'variant' => 'primary',
					'url'     => $p['open_url'],
				)
			),
		),
		'after'  => array(
			mankai_app_workflows_clean_action(
				array(
					'key'     => 'toggle',
					'label'   => $manage['toggle']['label'],
					'variant' => 'secondary',
					'url'     => $manage['toggle']['url'],
					'class'   => 'cp-wf-toggle-btn',
				)
			),
			mankai_app_workflows_clean_action(
				array(
					'key'     => 'delete',
					'label'   => $manage['delete']['label'],
					'variant' => 'danger',
					'url'     => $manage['delete']['url'],
					'run'     => true,
					'confirm' => mankai_portal_wf_delete_confirm(),
				)
			),
		),
	);
}

/**
 * The notice the PHP list prints after one of the free list's handlers sent the studio back (list-manage.php), from
 * the list's own address arguments, or null.
 *
 * @param array<string,mixed> $args The view's address arguments.
 * @return array{type:string,text:string}|null
 */
function mankai_app_workflows_manage_notice( array $args ) {
	return mankai_portal_wf_list_manage_notice_for(
		array(
			'deleted'   => absint( $args['cp_wf_deleted'] ?? 0 ),
			'toggled'   => sanitize_key( (string) ( $args['cp_wf_toggled'] ?? '' ) ),
			'cannot_id' => sanitize_key( (string) ( $args['cp_wf_cannot_run'] ?? '' ) ),
			'all_on'    => array_key_exists( 'cp_wf_paused_on', $args ) ? absint( $args['cp_wf_paused_on'] ) : -1,
		)
	);
}

/**
 * The notice about the workflows the update paused (paused-at-update.php), as the page prints it: server-made, or
 * null while there is none.
 *
 * @return array{html:string}|null
 */
function mankai_app_workflows_paused_notice() {
	if ( ! function_exists( 'mankai_portal_wf_paused_rows' ) || ! mankai_app_is_staff() || ! mankai_portal_wf_paused_rows() ) {
		return null; // Nothing waiting: the page prints nothing.
	}
	$made = mankai_app_pane_html( 'mankai_portal_wf_paused_notice_echo' );
	return null === $made || '' === trim( (string) $made['html'] ) ? null : array( 'html' => (string) $made['html'] );
}

/**
 * The lead workflows notice, as data, or null while there is nothing to say.
 *
 * @return array<string,mixed>|null
 */
function mankai_app_workflows_lead_notice() {
	$p = mankai_portal_wf_lead_notice_parts();
	if ( null === $p ) {
		return null;
	}
	$groups = array();
	foreach ( $p['groups'] as $group ) {
		$items = array();
		foreach ( $group['items'] as $item ) {
			$items[] = array(
				'title'   => $item['title'],
				'url'     => mankai_app_url( $item['url'] ),
				'trigger' => $item['trigger'],
			);
		}
		$groups[] = array(
			'intro' => $group['intro'],
			'items' => $items,
		);
	}
	return array(
		'title'   => $p['title'],
		'groups'  => $groups,
		'note'    => $p['note'],
		'dismiss' => array(
			'url'   => mankai_app_url( $p['dismiss']['url'] ),
			'label' => $p['dismiss']['label'],
		),
	);
}

/**
 * The view this list is, as address arguments: the router writes them into the address (a remembered view too), in
 * the order and with the omissions the page's own addresses have (the Custom type is the default).
 *
 * @param array<string,mixed> $fa The list's filter args.
 * @return object
 */
function mankai_app_workflows_params( array $fa ) {
	return (object) array_filter(
		array(
			'wf_tab'        => 'custom' === $fa['tab'] ? '' : $fa['tab'],
			'cp_wf_search'  => $fa['search'],
			'cp_wf_enabled' => $fa['enabled'],
			'cp_wf_issues'  => $fa['issues'],
			'cp_wf_trigger' => $fa['trigger'],
		),
		'strlen'
	);
}

/**
 * The four column filters.
 *
 * @param array<string,mixed> $fa The list's filter args.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_workflows_columns( array $fa ) {
	$out = array();
	foreach ( mankai_portal_admin_workflows_filter_columns( $fa ) as $name => $column ) {
		$out[ $name ] = mankai_app_shape_column_filter_args( mankai_portal_admin_workflows_column_filter_args( $fa, $column ) );
	}
	return $out;
}

/**
 * The list for a view, with what the page draws around it.
 *
 * @param array<string,mixed> $args The view's address arguments.
 * @return array<string,mixed>
 */
function mankai_app_workflows_list_answer( array $args ) {
	$state = mankai_portal_admin_workflows_list_state(
		...mankai_portal_admin_workflows_known_query(
			(string) ( $args['wf_tab'] ?? 'custom' ),
			(string) ( $args['cp_wf_search'] ?? '' ),
			(string) ( $args['cp_wf_enabled'] ?? '' ),
			(string) ( $args['cp_wf_issues'] ?? '' ),
			(string) ( $args['cp_wf_trigger'] ?? '' )
		)
	);
	$fa    = $state['fa'];
	$page  = mankai_ap_paginate_items( $state['rows'], 'cp_wf_page', 20, (int) ( $args['cp_wf_page'] ?? 0 ) );
	$paid  = mankai_app_workflows_paid_actions( $state['is_system_tab'] ? array() : $page['items'] );
	$rows  = array();
	foreach ( $page['items'] as $wf ) {
		$cell = $paid['rows'][ (string) ( $wf['id'] ?? '' ) ] ?? array();
		if ( ! $state['is_system_tab'] ) {
			$free = mankai_app_workflows_free_actions( $wf );
			$cell = array(
				'before' => array_merge( (array) ( $cell['before'] ?? array() ), $free['before'] ),
				'after'  => array_merge( (array) ( $cell['after'] ?? array() ), $free['after'] ),
			);
		}
		$rows[] = mankai_app_shape_workflows_row( $wf, $state['is_system_tab'], $state['run_stats'], $cell );
	}
	$meta            = array(
		'view'     => 'list',
		'filtered' => (bool) $state['filters_active'],
		'system'   => (bool) $state['is_system_tab'],
		'filters'  => array(
			'tab'     => $fa['tab'],
			'search'  => $fa['search'],
			'enabled' => $fa['enabled'],
			'issues'  => $fa['issues'],
			'trigger' => $fa['trigger'],
		),
		'base'     => mankai_app_url( $fa['base_url'] ),
		'clear'    => mankai_app_url( $state['clear_list_url'] ),
		'columns'  => mankai_app_workflows_columns( $fa ),
		'pager'    => mankai_app_shape_list_pager( $page, mankai_portal_admin_workflows_list_url( $fa ), __( 'Workflow list pagination', 'mankai-crm' ), __( 'workflows', 'mankai-crm' ) ),
		'empty'    => mankai_app_workflows_empty( (bool) $state['filters_active'], (bool) $state['is_system_tab'] ),
		'note'     => mankai_app_workflows_builder_note( (bool) $state['is_system_tab'] ),
		'bar'      => $paid['bar'] ?? array(),
		'done'     => mankai_app_workflows_manage_notice( $args ),
		'paused'   => mankai_app_workflows_paused_notice(),
		'notice'   => mankai_app_workflows_lead_notice(),
		'history'  => (string) ( $args['cp_wf_hist'] ?? '' ),
		'params'   => mankai_app_workflows_params( $fa ),
	);
	$meta['version'] = mankai_app_version_of( array( $rows, $meta['filters'], $page['paged'], count( $state['rows'] ), $meta['bar'] ) );
	return mankai_app_ok( $rows, $meta );
}

/**
 * `list`: one page of the workflows the view leaves, or, for a builder address, the page the free plugin makes of it.
 *
 * @param array<string,mixed> $args Address arguments (declared in ../screens/workflows.php).
 * @return array<string,mixed>
 */
function mankai_app_workflows_op_list( array $args ) {
	$edit = (string) ( $args['cp_wf_edit'] ?? '' );
	if ( '' !== $edit || array_key_exists( 'cp_wf_new', $args ) ) {
		return mankai_app_workflows_detail_answer( $edit );
	}
	$spec = (array) ( mankai_app_resources()['workflows']['ops']['list']['args'] ?? array() );
	return mankai_app_workflows_list_answer( mankai_app_list_memory_args( 'workflows', $args, $spec ) );
}

/**
 * `history`: the run history dialog's data for one workflow (the answer of the page's admin-ajax action), with the
 * heading and the note formatted here.
 *
 * @param array<string,mixed> $args id.
 * @return array<string,mixed>
 */
function mankai_app_workflows_op_history( array $args ) {
	$id = (string) ( $args['id'] ?? '' );
	if ( '' === $id ) {
		return mankai_app_fail( 'invalid', __( 'Missing workflow.', 'mankai-crm' ), array( 'id' => __( 'Missing workflow.', 'mankai-crm' ) ) );
	}
	$d    = mankai_portal_wf_run_history_data( $id );
	$rows = array();
	foreach ( $d['rows'] as $r ) {
		$rows[] = array(
			'when'         => (string) ( $r['when'] ?? '-' ),
			'outcome'      => (string) ( $r['outcome'] ?? '' ),
			'had_error'    => ! empty( $r['had_error'] ),
			'record_title' => (string) ( $r['record_title'] ?? '' ),
			'record_url'   => mankai_app_url( (string) ( $r['record_url'] ?? '' ) ),
			'results_line' => (string) ( $r['results_line'] ?? '' ),
		);
	}
	$total = (int) $d['total'];
	$note  = '';
	if ( $rows ) {
		/* translators: %d: total run count. */
		$note = $total > 5 ? sprintf( __( 'Showing the 5 most recent of %d runs.', 'mankai-crm' ), $total ) : __( 'Showing the 5 most recent runs.', 'mankai-crm' );
	}
	return mankai_app_ok(
		array(
			/* translators: %s: workflow title. */
			'heading' => sprintf( __( 'Run history · %s', 'mankai-crm' ), $d['title'] ),
			'note'    => $note,
			'rows'    => $rows,
			'csv_url' => mankai_app_url( $d['csv_url'] ),
		),
		array( 'version' => mankai_app_version_of( array( $rows, $total ) ) )
	);
}

/**
 * Delete from the browser-drawn list: what the free admin-post handler does for the same workflow
 * (mankai_portal_wf_handle_delete(), list-manage.php), through the same delete, in place.
 *
 * @param array<string,mixed> $wf The workflow (checked: it exists, it is not a system one, it is the version on screen).
 * @return array<string,mixed> { ok, message, undo (the Undo offer or null), deleted (the "Workflow deleted." notice applies) }.
 */
function mankai_app_workflows_delete( array $wf ) {
	$deleted = mankai_portal_wf_delete_offer( $wf );
	if ( ! $deleted['ok'] ) {
		return array(
			'ok'      => false,
			'message' => __( 'Workflow could not be deleted.', 'mankai-crm' ),
		);
	}
	return array(
		'ok'      => true,
		'message' => __( 'Workflow deleted.', 'mankai-crm' ),
		'undo'    => $deleted['undo'],
		'deleted' => null === $deleted['undo'],
	);
}

/**
 * `row_action`: a control on a custom workflow's row. The workflow is checked (it exists, it is not a system one, it
 * is the version the screen had); Delete is the free list's own (mankai_app_workflows_delete()), and a control a paid
 * module added runs through its answer to `mankai_app_workflows_run_action`. With no answer the action is unknown.
 *
 * @param array<string,mixed> $args id, action, version.
 * @return array<string,mixed> meta.undo: the Undo offer for cpUndo.offer(), or null; meta.deleted: the page's "Workflow deleted." notice applies.
 */
function mankai_app_workflows_op_row_action( array $args ) {
	$wf = function_exists( 'mankai_portal_wf_get' ) ? mankai_portal_wf_get( (string) ( $args['id'] ?? '' ) ) : null;
	if ( ! $wf ) {
		return mankai_app_fail( 'not_found' );
	}
	if ( '' === (string) ( $args['version'] ?? '' ) ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	if ( mankai_app_version_of( $wf ) !== (string) $args['version'] ) {
		return mankai_app_fail( 'conflict' );
	}
	if ( ! empty( $wf['_system'] ) ) {
		return mankai_app_fail( 'forbidden', __( 'System workflows cannot be deleted.', 'mankai-crm' ) );
	}
	$action = (string) ( $args['action'] ?? '' );
	/**
	 * Runs a control the module added to a custom workflow's row (see mankai_app_workflows_actions).
	 *
	 * @param array|null          $result null until a module answers; then { ok, message, undo (the Undo offer or null), deleted (bool) }.
	 * @param string              $action The control's key.
	 * @param array<string,mixed> $wf     The workflow.
	 */
	$result = 'delete' === $action ? mankai_app_workflows_delete( $wf ) : apply_filters( 'mankai_app_workflows_run_action', null, $action, $wf );
	if ( ! is_array( $result ) ) {
		return mankai_app_fail( 'unknown_op' );
	}
	if ( empty( $result['ok'] ) ) {
		return mankai_app_fail( 'server', (string) ( $result['message'] ?? '' ) );
	}
	return mankai_app_ok(
		array( 'id' => (string) $wf['id'] ),
		array(
			'message' => (string) ( $result['message'] ?? '' ),
			'undo'    => isset( $result['undo'] ) && is_array( $result['undo'] ) ? $result['undo'] : null,
			'deleted' => ! empty( $result['deleted'] ),
		)
	);
}
