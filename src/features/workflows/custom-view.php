<?php
/**
 * A custom workflow, opened from the list where no workflow builder is installed: a plain read-only summary of
 * what starts it and the steps it takes, with Turn on / Turn off and Delete (list-manage.php). Where a builder
 * is installed, the same link opens the workflow in the builder instead (workflows-page.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The steps a run of the workflow takes, in walking order, as plain labels.
 *
 * @param array<string, mixed> $workflow The workflow, from mankai_portal_wf_get().
 * @return string[]
 */
function mankai_portal_admin_workflows_custom_view_steps( array $workflow ) {
	$nodes   = mankai_portal_wf_sanitize_nodes( $workflow['nodes'] ?? array() );
	$edges   = mankai_portal_wf_sanitize_edges( $workflow['edges'] ?? array() );
	$trigger = '';
	foreach ( $nodes as $node ) {
		if ( 'trigger' === $node['type'] ) {
			$trigger = $node['id'];
			break;
		}
	}
	if ( '' === $trigger ) {
		return array();
	}
	$types = mankai_portal_wf_get_action_types();
	$steps = array();
	foreach ( mankai_portal_wf_reached_actions( $nodes, $edges, $trigger ) as $action ) {
		$type    = (string) ( $action['data']['action_type'] ?? '' );
		$steps[] = (string) ( $types[ $type ] ?? $type );
	}
	return $steps;
}

/**
 * What the read-only summary of a custom workflow says: its title, its description, whether it is on, what starts it
 * and the steps a run takes. The page prints it (mankai_portal_admin_workflows_render_custom_view()) and the
 * browser-drawn Workflows screen draws it from the same parts.
 *
 * @param array<string, mixed> $workflow The custom workflow, from mankai_portal_wf_get().
 * @return array{title:string,description:string,on:bool,state:string,starts:string,steps:string[],then:string,none:string}
 */
function mankai_portal_admin_workflows_custom_view_parts( array $workflow ) {
	$title = trim( (string) ( $workflow['title'] ?? '' ) );
	$on    = ! empty( $workflow['enabled'] );
	return array(
		'title'       => '' !== $title ? $title : __( 'Untitled', 'mankai-crm' ),
		'description' => trim( (string) ( $workflow['description'] ?? '' ) ),
		'on'          => $on,
		'state'       => $on ? __( 'This workflow is on.', 'mankai-crm' ) : __( 'This workflow is off.', 'mankai-crm' ),
		/* translators: %s: what starts the workflow, e.g. "Session Created". */
		'starts'      => sprintf( __( 'Starts when: %s', 'mankai-crm' ), mankai_portal_automation_get_trigger_label( mankai_portal_automation_get_workflow_trigger_type( $workflow ), __( 'Manual', 'mankai-crm' ) ) ),
		'steps'       => mankai_portal_admin_workflows_custom_view_steps( $workflow ),
		'then'        => __( 'Then:', 'mankai-crm' ),
		'none'        => __( 'It has no steps a run would reach.', 'mankai-crm' ),
	);
}

/**
 * Renders the read-only summary of a custom workflow.
 *
 * @param array<string, mixed> $workflow The custom workflow, from mankai_portal_wf_get().
 * @param string               $back_url Workflows list URL.
 * @return void
 */
function mankai_portal_admin_workflows_render_custom_view( array $workflow, $back_url ) {
	$parts = mankai_portal_admin_workflows_custom_view_parts( $workflow );
	$title = $parts['title'];

	mankai_portal_workflows_queue_builder_shell_bar( $back_url, $title, mankai_portal_workflows_readonly_shell_actions_html( __( 'Written with the workflow builder', 'mankai-crm' ), false ), $title, $title );
	?>
	<div class="wrap admin-page-layout cp-admin-wrap cp-wf-wrap cp-wf-system-view cp-wf-custom-view">
		<div class="crm-empty crm-empty--ap-list cp-wf-empty--in-card" role="status">
			<span class="dashicons dashicons-randomize crm-empty__icon-dash" aria-hidden="true"></span>
			<h1 class="crm-empty__title"><?php echo esc_html( $title ); ?></h1>
			<?php if ( '' !== $parts['description'] ) : ?>
				<p class="crm-empty__text"><?php echo esc_html( $parts['description'] ); ?></p>
			<?php endif; ?>
			<p class="crm-empty__text"><?php echo esc_html( $parts['state'] ); ?></p>
			<p class="crm-empty__text"><?php echo esc_html( $parts['starts'] ); ?></p>
			<?php if ( $parts['steps'] ) : ?>
				<p class="crm-empty__text"><?php echo esc_html( $parts['then'] ); ?></p>
				<ol class="cp-wf-custom-view__steps">
					<?php foreach ( $parts['steps'] as $step ) : ?>
						<li><?php echo esc_html( $step ); ?></li>
					<?php endforeach; ?>
				</ol>
			<?php else : ?>
				<p class="crm-empty__text"><?php echo esc_html( $parts['none'] ); ?></p>
			<?php endif; ?>
			<p class="cp-ap-row-actions cp-wf-actions-btns">
				<?php mankai_portal_wf_echo_row_manage_actions( $workflow ); ?>
				<a href="<?php echo esc_url( $back_url ); ?>" class="crm-btn crm-btn--secondary crm-btn--sm"><?php echo esc_html__( 'Back to workflows', 'mankai-crm' ); ?></a>
			</p>
		</div>
	</div>
	<?php
}
