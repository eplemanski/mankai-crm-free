<?php
/**
 * A system workflow, opened from the System tab: a plain read-only summary of what starts it and what it does.
 *
 * A system workflow only mirrors one of the emails the plugin sends on its own, so this is all the list shows
 * without a workflow builder. Where one is installed, the same link opens its read-only graph in the builder.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the read-only summary of a system workflow says: its title, description, what starts it and the email it sends.
 *
 * @param array<string, mixed> $workflow The system workflow, from mankai_portal_wf_get().
 * @return array{title:string,description:string,starts:string,then:string}
 */
function mankai_portal_workflows_system_view_parts( $workflow ) {
	require_once __DIR__ . '/stock-text.php';
	$workflow = mankai_portal_wf_follow_stock( (array) $workflow );
	$title    = trim( (string) ( $workflow['title'] ?? '' ) );
	if ( '' === $title ) {
		$title = __( 'Workflow', 'mankai-crm' );
	}
	$trigger_type  = (string) ( $workflow['trigger']['type'] ?? '' );
	$trigger_label = mankai_portal_automation_get_trigger_label( $trigger_type, __( 'Email Event', 'mankai-crm' ) );
	$event_key     = (string) ( $workflow['_event_key'] ?? '' );
	$definitions   = function_exists( 'mankai_portal_email_events_get_event_definitions' ) ? mankai_portal_email_events_get_event_definitions() : array();
	$email_label   = (string) ( $definitions[ $event_key ]['label'] ?? $title );
	return array(
		'title'       => $title,
		'description' => trim( (string) ( $workflow['description'] ?? '' ) ),
		/* translators: %s: what starts the workflow, e.g. "Session Created". */
		'starts'      => sprintf( __( 'Starts when: %s', 'mankai-crm' ), $trigger_label ),
		/* translators: %s: the name of the email the workflow sends. */
		'then'        => sprintf( __( 'Then: sends the "%s" email.', 'mankai-crm' ), $email_label ),
	);
}

/**
 * Renders the read-only summary of a system workflow: its trigger and the email it sends.
 *
 * @param array<string, mixed> $workflow The system workflow, from mankai_portal_wf_get().
 * @param string               $back_url Workflows list URL.
 * @return void
 */
function mankai_portal_admin_workflows_render_system_view( $workflow, $back_url ) {
	$parts = mankai_portal_workflows_system_view_parts( $workflow );
	$title = $parts['title'];

	mankai_portal_workflows_queue_builder_shell_bar( $back_url, $title, mankai_portal_workflows_readonly_shell_actions_html(), $title, $title );

	$description = $parts['description'];
	?>
	<div class="wrap admin-page-layout cp-admin-wrap cp-wf-wrap cp-wf-system-view">
		<div class="crm-empty crm-empty--ap-list cp-wf-empty--in-card" role="status">
			<span class="dashicons dashicons-email-alt crm-empty__icon-dash" aria-hidden="true"></span>
			<h1 class="crm-empty__title"><?php echo esc_html( $title ); ?></h1>
			<?php if ( '' !== $description ) : ?>
				<p class="crm-empty__text"><?php echo esc_html( $description ); ?></p>
			<?php endif; ?>
				<p class="crm-empty__text"><?php echo esc_html( $parts['starts'] ); ?></p>
			<p class="crm-empty__text"><?php echo esc_html( $parts['then'] ); ?></p>
			<a href="<?php echo esc_url( $back_url ); ?>" class="crm-btn crm-btn--secondary crm-empty__cta"><?php echo esc_html__( 'Back to workflows', 'mankai-crm' ); ?></a>
		</div>
	</div>
	<?php
}
