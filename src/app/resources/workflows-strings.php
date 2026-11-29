<?php
/**
 * Resource `workflows`, its words: everything the Workflows page, its run history dialog and its two other pages
 * print that is not in the data, each the same call the page makes.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `strings`.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_workflows_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'title'              => __( 'Workflows', 'mankai-crm' ),
			'search'             => __( 'Search', 'mankai-crm' ),
			'search_label'       => __( 'Search workflows', 'mankai-crm' ),
			'search_placeholder' => __( 'Search workflows…', 'mankai-crm' ),
			'col_workflow'       => __( 'Workflow', 'mankai-crm' ),
			'col_type'           => __( 'Type', 'mankai-crm' ),
			'col_trigger'        => __( 'Trigger', 'mankai-crm' ),
			'col_steps'          => __( 'Steps', 'mankai-crm' ),
			'col_enabled'        => __( 'Enabled', 'mankai-crm' ),
			'col_last'           => __( 'Last run', 'mankai-crm' ),
			'col_runs'           => __( 'Runs', 'mankai-crm' ),
			'col_issues'         => __( 'Issues', 'mankai-crm' ),
			'col_actions'        => __( 'Actions', 'mankai-crm' ),
			'open'               => __( 'Open', 'mankai-crm' ),
			'run_history'        => __( 'Run history', 'mankai-crm' ),
			'clear_filters'      => __( 'Clear filters', 'mankai-crm' ),
			'load_failed'        => __( 'The workflows could not be loaded.', 'mankai-crm' ),
			'deleted_title'      => __( 'Deleted', 'mankai-crm' ),
			'cancel'             => __( 'Cancel', 'mankai-crm' ),
			'done_title'         => __( 'Done', 'mankai-crm' ),
			'error_title'        => __( 'Error', 'mankai-crm' ),
			'hist_close'         => __( 'Close', 'mankai-crm' ),
			'hist_csv'           => __( 'Download full CSV', 'mankai-crm' ),
			'hist_loading'       => __( 'Loading recent runs…', 'mankai-crm' ),
			'hist_empty'         => __( 'No runs recorded yet.', 'mankai-crm' ),
			'hist_empty_hint'    => __( 'When this workflow runs on a session or lead, the latest entries will appear here.', 'mankai-crm' ),
			'hist_failed'        => __( 'Could not load run history.', 'mankai-crm' ),
			'back_close'         => __( 'Close', 'mankai-crm' ),
			'back_aria'          => __( 'Back to workflows', 'mankai-crm' ),
			'back_to'            => __( 'Back to workflows', 'mankai-crm' ),
			'readonly'           => __( 'System workflow (view only)', 'mankai-crm' ),
			'readonly_custom'    => __( 'Written with the workflow builder', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'workflows' ) )
	);
}
