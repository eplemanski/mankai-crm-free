<?php
/**
 * The workflows list screen, in pieces.
 *
 * What the browser-drawn list (src/app/resources/workflows.php) reads: the workflows sorted into the Custom and
 * System pools, the filters a request names, and each row's and the empty state's words and values as data
 * (_row_parts(), _empty_parts()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sorts the workflows into the Custom and System pools, leaving out those the studio's mode does not use.
 *
 * @param array $workflows Every workflow, from mankai_portal_wf_get_all().
 * @return array{0:array, 1:array} The Custom pool, then the System pool.
 */
function mankai_portal_admin_workflows_split_pools( $workflows ) {
	$wf_mod_scope = function_exists( 'mankai_portal_wf_scope_from_modules' )
		? mankai_portal_wf_scope_from_modules()
		: 'both';
	$event_defs   = function_exists( 'mankai_portal_email_events_get_event_definitions' )
		? mankai_portal_email_events_get_event_definitions()
		: array();

	$trigger_defs     = function_exists( 'mankai_portal_automation_get_trigger_types' ) ? mankai_portal_automation_get_trigger_types() : array();
	$all_trigger_defs = array_merge( $trigger_defs['event'] ?? array(), $trigger_defs['scheduled'] ?? array() );

	$custom_wfs = array();
	$system_wfs = array();
	foreach ( $workflows as $wf ) {
		if ( ! empty( $wf['_system'] ) ) {
			$event_key   = $wf['_event_key'] ?? '';
			$event_mode  = $event_defs[ $event_key ]['mode'] ?? '';
			$event_scope = function_exists( 'mankai_portal_wf_scope_from_legacy_mode' )
				? mankai_portal_wf_scope_from_legacy_mode( $event_mode )
				: 'both';
			if ( function_exists( 'mankai_portal_wf_scope_allows' ) && ! mankai_portal_wf_scope_allows( $event_scope, $wf_mod_scope ) ) {
				continue;
			}
			$system_wfs[] = $wf;
		} else {
			$wf_trig_type = $wf['trigger']['type'] ?? '';
			if ( $wf_trig_type && isset( $all_trigger_defs[ $wf_trig_type ] ) ) {
				$wf_trig_scope = $all_trigger_defs[ $wf_trig_type ]['scope'] ?? 'both';
				if ( function_exists( 'mankai_portal_wf_scope_allows' ) && ! mankai_portal_wf_scope_allows( $wf_trig_scope, $wf_mod_scope ) ) {
					continue;
				}
			}
			$wf_stored_scope = $wf['scope'] ?? 'both';
			if ( function_exists( 'mankai_portal_wf_scope_allows' ) && ! mankai_portal_wf_scope_allows( $wf_stored_scope, $wf_mod_scope ) ) {
				continue;
			}
			$custom_wfs[] = $wf;
		}
	}

	return array( $custom_wfs, $system_wfs );
}

/**
 * The list's tab and filters as the list reads them: a tab that is not Custom or System is Custom, and an
 * Enabled or Issues value that is not one of its choices is no filter. The trigger is not checked against the pool here.
 *
 * @param string $tab     The Type (wf_tab).
 * @param string $search  The search text.
 * @param string $enabled The Enabled filter (on, off or '').
 * @param string $issues  The Issues filter (none, has or '').
 * @param string $trigger The Trigger filter (a trigger key or '').
 * @return string[] The tab, the search text, the Enabled filter, the Issues filter and the trigger filter, in that order.
 */
function mankai_portal_admin_workflows_known_query( $tab, $search, $enabled, $issues, $trigger ) {
	if ( ! in_array( $tab, array( 'custom', 'system' ), true ) ) {
		$tab = 'custom';
	}
	if ( ! in_array( $enabled, array( 'on', 'off' ), true ) ) {
		$enabled = '';
	}
	if ( ! in_array( $issues, array( 'none', 'has' ), true ) ) {
		$issues = '';
	}
	return array( (string) $tab, (string) $search, (string) $enabled, (string) $issues, (string) $trigger );
}

/**
 * What one row of the workflows table says, in the words and values it prints.
 *
 * @param array $wf            The workflow.
 * @param bool  $is_system_tab Whether the System tab is showing.
 * @param array $wf_run_stats  Run counts, last run and errors for each workflow id.
 * @return array{id:string,title:string,description:string,type:string,trigger:string,steps:string,enabled:bool,last:string,runs:int,errors:int,issues:string,open_url:string}
 */
function mankai_portal_admin_workflows_row_parts( $wf, $is_system_tab, $wf_run_stats ) {
	require_once __DIR__ . '/stock-text.php';
	$wf            = mankai_portal_wf_follow_stock( (array) $wf );
	$act_count     = count( $wf['actions'] ?? array() );
	$trigger_key   = $wf['trigger']['type'] ?? '';
	$default_trig  = $is_system_tab ? __( 'Email Event', 'mankai-crm' ) : __( 'Manual', 'mankai-crm' );
	$trigger_label = function_exists( 'mankai_portal_automation_get_trigger_label' )
		? mankai_portal_automation_get_trigger_label( $trigger_key, $default_trig )
		: ( '' !== (string) $trigger_key ? $trigger_key : $default_trig );
	$wid_raw       = (string) ( $wf['id'] ?? '' );
	$st            = $wf_run_stats[ $wid_raw ] ?? null;
	$last_ts       = (int) ( $st['last_ts'] ?? 0 );
	$err_count     = (int) ( $st['errors'] ?? 0 );
	return array(
		'id'          => $wid_raw,
		'title'       => (string) ( $wf['title'] ?? __( 'Untitled', 'mankai-crm' ) ),
		'description' => ! empty( $wf['description'] ) ? (string) $wf['description'] : '',
		'type'        => $is_system_tab ? __( 'System', 'mankai-crm' ) : __( 'Custom', 'mankai-crm' ),
		'trigger'     => (string) $trigger_label,
		/* translators: %d: number of actions */
		'steps'       => sprintf( _n( '%d action', '%d actions', $act_count, 'mankai-crm' ), $act_count ),
		'enabled'     => ! empty( $wf['enabled'] ),
		'last'        => $last_ts > 0 ? mankai_portal_client_date( 'long', $last_ts ) . ' ' . mankai_portal_client_date( 'time', $last_ts ) : '',
		'runs'        => (int) ( $st['runs'] ?? 0 ),
		'errors'      => $err_count,
		/* translators: %d: failed step count */
		'issues'      => $err_count > 0 ? sprintf( _n( '%d failed step', '%d failed steps', $err_count, 'mankai-crm' ), $err_count ) : '',
		'open_url'    => mankai_admin_portal_url( 'workflows', array( 'cp_wf_edit' => esc_attr( $wf['id'] ?? '' ) ) ),
	);
}

/**
 * What the empty state of the list says: no match for the filters, no system workflows or no custom ones yet.
 *
 * @param bool $wf_filters_active Whether a search or filter is set.
 * @param bool $is_system_tab      Whether the System tab is showing.
 * @return array{filtered:bool,icon:string,title:string,text:string}
 */
function mankai_portal_admin_workflows_empty_parts( $wf_filters_active, $is_system_tab ) {
	if ( $wf_filters_active ) {
		return array(
			'filtered' => true,
			'icon'     => 'search',
			'title'    => __( 'No workflows match your filters', 'mankai-crm' ),
			'text'     => __( 'Try a different search or clear the filters.', 'mankai-crm' ),
		);
	}
	if ( $is_system_tab ) {
		return array(
			'filtered' => false,
			'icon'     => 'admin-settings',
			'title'    => __( 'No system workflows match this mode yet', 'mankai-crm' ),
			'text'     => __( 'Built-in system workflows for your mode will appear here.', 'mankai-crm' ),
		);
	}
	return array(
		'filtered' => false,
		'icon'     => 'randomize',
		'title'    => __( 'No custom workflows yet', 'mankai-crm' ),
		'text'     => __( 'Workflows do the busywork for you. They send reminders, follow up on contracts, and update statuses automatically when something happens.', 'mankai-crm' ),
	);
}
