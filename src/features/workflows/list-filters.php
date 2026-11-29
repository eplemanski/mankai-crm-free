<?php
/**
 * The Workflows list's filters (route workflows): the workflows the search and the Trigger,
 * Enabled and Issues columns leave, and what the Type, Trigger, Enabled and Issues column filters
 * are made of (src/shell/column-filter.php), each option with the workflows it would show. The
 * browser-drawn list (src/app/resources/workflows.php) reads them.
 *
 * Loaded from workflows-page.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The triggers the workflows use, key => label, by label.
 *
 * @param array<int,array<string,mixed>> $pool One type's workflows.
 * @return array<string,string>
 */
function mankai_portal_admin_workflows_trigger_options( array $pool ) {
	$options = array();
	foreach ( $pool as $wf ) {
		$key = (string) ( $wf['trigger']['type'] ?? '' );
		if ( '' !== $key && ! isset( $options[ $key ] ) ) {
			$options[ $key ] = function_exists( 'mankai_portal_automation_get_trigger_label' ) ? (string) mankai_portal_automation_get_trigger_label( $key, $key ) : $key;
		}
	}
	asort( $options, SORT_NATURAL | SORT_FLAG_CASE );
	return $options;
}

/**
 * The list for a tab and filters: the pools, the run counts, the filters' arguments and the workflows they leave.
 * The page (workflows-page.php) and the browser-drawn list (src/app/resources/workflows.php) read it the same way.
 *
 * @param string $tab     The Type (wf_tab): custom or system.
 * @param string $search  The search text.
 * @param string $enabled The Enabled filter (on, off or '').
 * @param string $issues  The Issues filter (none, has or '').
 * @param string $trigger The Trigger filter (a trigger key or '').
 * @return array{fa:array<string,mixed>,rows:array<int,array<string,mixed>>,is_system_tab:bool,filters_active:bool,clear_list_url:string,builder:bool,run_stats:array<string,array>}
 */
function mankai_portal_admin_workflows_list_state( $tab, $search, $enabled, $issues, $trigger ) {
	list( $custom_wfs, $system_wfs ) = mankai_portal_admin_workflows_split_pools( mankai_portal_wf_get_all() );
	// A site with no custom workflow, and nothing to write one with, has no Custom tab: the list opens on System.
	$has_custom                      = (bool) $custom_wfs || mankai_portal_wf_builder_present();
	$tab                             = $has_custom ? $tab : 'system';
	$base                            = mankai_admin_portal_url( 'workflows' );
	$run_stats                       = function_exists( 'mankai_portal_wf_collect_run_stats' ) ? mankai_portal_wf_collect_run_stats() : array();
	$is_system_tab                   = ( 'system' === $tab );
	$trigger_options                 = mankai_portal_admin_workflows_trigger_options( $is_system_tab ? $system_wfs : $custom_wfs );
	if ( '' !== $trigger && ! isset( $trigger_options[ $trigger ] ) ) {
		$trigger = '';
	}
	$fa = array(
		'search_action'   => $base,
		'search'          => $search,
		'tab'             => $tab,
		'has_custom'      => $has_custom,
		'enabled'         => $enabled,
		'issues'          => $issues,
		'trigger'         => $trigger,
		'trigger_options' => $trigger_options,
		'clear_list_url'  => add_query_arg( array( 'wf_tab' => $tab ), $base ),
		'base_url'        => $base,
		'pools'           => array(
			'custom' => $custom_wfs,
			'system' => $system_wfs,
		),
		'run_stats'       => $run_stats,
	);
	return array(
		'fa'             => $fa,
		'rows'           => mankai_portal_admin_workflows_filter_rows( $is_system_tab ? $system_wfs : $custom_wfs, $fa, $run_stats ),
		'is_system_tab'  => $is_system_tab,
		'filters_active' => '' !== $search || '' !== $enabled || '' !== $issues || '' !== $trigger,
		'clear_list_url' => $fa['clear_list_url'],
		'run_stats'      => $run_stats,
	);
}

/**
 * The workflows the filters leave.
 *
 * @param array<int,array<string,mixed>> $pool      One type's workflows.
 * @param array<string,string>           $state     enabled ('on'|'off'), issues ('none'|'has'), trigger
 *                                                  (a trigger key) and search; '' leaves one out.
 * @param array<string,array>            $run_stats Workflow id => runs, errors, last_ts.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_admin_workflows_filter_rows( array $pool, array $state, array $run_stats ) {
	$enabled = (string) ( $state['enabled'] ?? '' );
	$issues  = (string) ( $state['issues'] ?? '' );
	$trigger = (string) ( $state['trigger'] ?? '' );
	$needle  = strtolower( (string) ( $state['search'] ?? '' ) );
	$rows    = array();
	foreach ( $pool as $wf ) {
		$key    = (string) ( $wf['trigger']['type'] ?? '' );
		$errors = (int) ( $run_stats[ (string) ( $wf['id'] ?? '' ) ]['errors'] ?? 0 );
		if ( ( '' !== $enabled && ( 'on' === $enabled ) !== ! empty( $wf['enabled'] ) )
			|| ( '' !== $issues && ( 'has' === $issues ) !== ( $errors > 0 ) )
			|| ( '' !== $trigger && $key !== $trigger ) ) {
			continue;
		}
		if ( '' !== $needle ) {
			$label = function_exists( 'mankai_portal_automation_get_trigger_label' ) ? mankai_portal_automation_get_trigger_label( $key, $key ) : $key;
			if ( false === strpos( strtolower( (string) ( $wf['title'] ?? '' ) . ' ' . (string) ( $wf['description'] ?? '' ) . ' ' . (string) $label ), $needle ) ) {
				continue;
			}
		}
		$rows[] = $wf;
	}
	return $rows;
}

/**
 * The list's address with its type, search and filters, and a change (a value of '' drops that
 * one; the Custom type is the list's default).
 *
 * @param array<string,mixed>  $fa     Filter args: base_url, tab, search, enabled, issues, trigger.
 * @param array<string,string> $change Query arg => value.
 * @return string
 */
function mankai_portal_admin_workflows_list_url( array $fa, array $change = array() ) {
	$query = array_merge(
		array(
			'wf_tab'        => (string) ( $fa['tab'] ?? '' ),
			'cp_wf_search'  => (string) ( $fa['search'] ?? '' ),
			'cp_wf_enabled' => (string) ( $fa['enabled'] ?? '' ),
			'cp_wf_issues'  => (string) ( $fa['issues'] ?? '' ),
			'cp_wf_trigger' => (string) ( $fa['trigger'] ?? '' ),
		),
		$change
	);
	$query = array_filter( $query, static fn( $value, $arg ) => '' !== (string) $value && ! ( 'wf_tab' === $arg && 'custom' === $value ), ARRAY_FILTER_USE_BOTH );
	return add_query_arg( array_map( 'rawurlencode', $query ), (string) ( $fa['base_url'] ?? '' ) );
}

/**
 * The filtered columns and their choices, each choice with the workflows it would show (every
 * count leaves out its own column's filter). Type drops the trigger: triggers belong to one type.
 *
 * @param array<string,mixed> $fa Filter args: tab, search, enabled, issues, trigger, trigger_options,
 *                                pools (type => workflows) and run_stats.
 * @return array<string,array<string,mixed>> Column => key, label, param, current, default, choices,
 *                                           counts, total and drops (args a choice also clears).
 */
function mankai_portal_admin_workflows_filter_columns( array $fa ) {
	$state   = array(
		'search'  => (string) ( $fa['search'] ?? '' ),
		'enabled' => (string) ( $fa['enabled'] ?? '' ),
		'issues'  => (string) ( $fa['issues'] ?? '' ),
		'trigger' => (string) ( $fa['trigger'] ?? '' ),
	);
	$stats   = (array) ( $fa['run_stats'] ?? array() );
	$pools   = (array) ( $fa['pools'] ?? array() );
	$tab     = (string) ( $fa['tab'] ?? 'custom' );
	$without = static fn( $column, $type ) => mankai_portal_admin_workflows_filter_rows( (array) ( $pools[ $type ] ?? array() ), array_merge( $state, array( $column => '' ) ), $stats );
	$types   = array(
		'custom' => __( 'Custom', 'mankai-crm' ),
		'system' => __( 'System', 'mankai-crm' ),
	);
	if ( isset( $fa['has_custom'] ) && ! $fa['has_custom'] ) {
		unset( $types['custom'] ); // Nothing to show under it.
	}
	$by_type = array();
	foreach ( array_keys( $types ) as $type ) {
		$by_type[ $type ] = count( $without( 'trigger', $type ) );
	}
	$by_trig = $without( 'trigger', $tab );
	$by_on   = $without( 'enabled', $tab );
	$by_errs = $without( 'issues', $tab );
	$on      = count( array_filter( array_column( $by_on, 'enabled' ) ) );
	$has     = count( array_filter( $by_errs, static fn( $wf ) => (int) ( $stats[ (string) ( $wf['id'] ?? '' ) ]['errors'] ?? 0 ) > 0 ) );
	$columns = array(
		'type'    => array(
			'key'     => 'wf-type',
			'label'   => __( 'Type', 'mankai-crm' ),
			'param'   => 'wf_tab',
			'current' => $tab,
			'default' => 'custom',
			'drops'   => array( 'cp_wf_trigger' => '' ),
			'choices' => $types,
			'counts'  => $by_type,
			'total'   => array_sum( $by_type ),
		),
		'trigger' => array(
			'key'     => 'wf-trigger',
			'label'   => __( 'Trigger', 'mankai-crm' ),
			'param'   => 'cp_wf_trigger',
			'current' => $state['trigger'],
			'choices' => (array) ( $fa['trigger_options'] ?? array() ),
			'counts'  => array_count_values( array_map( static fn( $wf ) => (string) ( $wf['trigger']['type'] ?? '' ), $by_trig ) ),
			'total'   => count( $by_trig ),
		),
		'enabled' => array(
			'key'     => 'wf-enabled',
			'label'   => __( 'Enabled', 'mankai-crm' ),
			'param'   => 'cp_wf_enabled',
			'current' => $state['enabled'],
			'choices' => array(
				'on'  => __( 'On', 'mankai-crm' ),
				'off' => __( 'Off', 'mankai-crm' ),
			),
			'counts'  => array(
				'on'  => $on,
				'off' => count( $by_on ) - $on,
			),
			'total'   => count( $by_on ),
		),
		'issues'  => array(
			'key'     => 'wf-issues',
			'label'   => __( 'Issues', 'mankai-crm' ),
			'param'   => 'cp_wf_issues',
			'current' => $state['issues'],
			'choices' => array(
				'none' => __( 'None', 'mankai-crm' ),
				'has'  => __( 'Has issues', 'mankai-crm' ),
			),
			'counts'  => array(
				'none' => count( $by_errs ) - $has,
				'has'  => $has,
			),
			'total'   => count( $by_errs ),
		),
	);
	if ( count( $types ) < 2 ) {
		unset( $columns['type'] ); // One type is no choice.
	}
	return $columns;
}

/**
 * One filtered column's arguments for the shared column filter. The header shows the chosen choice; choosing it
 * again, or Clear, goes back to the column's default.
 *
 * @param array<string,mixed> $fa     Filter args (mankai_portal_admin_workflows_list_url()).
 * @param array<string,mixed> $column From mankai_portal_admin_workflows_filter_columns().
 * @return array<string,mixed> What mankai_admin_portal_column_filter_html() takes.
 */
function mankai_portal_admin_workflows_column_filter_args( array $fa, array $column ) {
	$param   = (string) $column['param'];
	$current = (string) $column['current'];
	$drops   = (array) ( $column['drops'] ?? array() );
	$options = array();
	foreach ( (array) $column['choices'] as $value => $label ) {
		$on        = (string) $value === $current;
		$options[] = array(
			'label'  => (string) $label,
			'count'  => (int) ( $column['counts'][ $value ] ?? 0 ),
			'active' => $on,
			'url'    => mankai_portal_admin_workflows_list_url( $fa, array_merge( $drops, array( $param => $on ? '' : (string) $value ) ) ),
		);
	}
	return array(
		'key'       => (string) $column['key'],
		'label'     => (string) $column['label'],
		'display'   => (string) ( $column['choices'][ $current ] ?? $column['label'] ),
		'active'    => (string) ( $column['default'] ?? '' ) !== $current,
		'sections'  => array(
			array(
				'total'   => (int) $column['total'],
				'limit'   => count( $options ),
				'options' => $options,
			),
		),
		'clear_url' => mankai_portal_admin_workflows_list_url( $fa, array_merge( $drops, array( $param => '' ) ) ),
	);
}
