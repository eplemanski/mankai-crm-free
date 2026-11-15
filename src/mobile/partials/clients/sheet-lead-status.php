<?php
/**
 * Native mobile sheet body: where a lead is. A plain form to the lead's page that the Clients feature's
 * own status handler answers (mankai_portal_admin_handle_lead_panel_posts(), nonce mankai_lead_status); it saves
 * and comes back to the lead.
 *
 * @package Mankai_CRM
 *
 * @var array $mankai_person The page's model ({@see mankai_mobile_people_page()}).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_person  = isset( $mankai_person ) && is_array( $mankai_person ) ? $mankai_person : array();
$mankai_lead_id = absint( $mankai_person['lead_id'] ?? 0 );
if ( ! $mankai_lead_id || ! function_exists( 'mankai_admin_portal_url' ) ) {
	return;
}

$mankai_current = (string) ( $mankai_person['lead']['status'] ?? 'new' );
$mankai_stages  = array(
	'new'       => __( 'Just came in, not answered yet', 'mankai-crm' ),
	'contacted' => __( 'You have been in touch', 'mankai-crm' ),
	'qualified' => __( 'A good fit for your studio', 'mankai-crm' ),
	'quoted'    => __( 'They have a price from you', 'mankai-crm' ),
	'converted' => __( 'They became a client', 'mankai-crm' ),
	'archived'  => __( 'Not going any further', 'mankai-crm' ),
);
$mankai_form_to = mankai_admin_portal_url(
	'users',
	array(
		'cp_view_lead' => $mankai_lead_id,
		'cp_surface'   => 'mobile',
	)
);
?>
<form method="post" action="<?php echo esc_url( $mankai_form_to ); ?>" class="cpm-sheet-form" novalidate>
	<?php wp_nonce_field( 'mankai_lead_status', '_wpnonce' ); ?>
	<input type="hidden" name="cp_lead_id" value="<?php echo esc_attr( (string) $mankai_lead_id ); ?>" />
	<input type="hidden" name="cp_lead_status_update" value="1" />
	<div class="cpm-check-list" role="radiogroup" aria-label="<?php esc_attr_e( 'Lead status', 'mankai-crm' ); ?>">
		<?php foreach ( $mankai_stages as $mankai_stage => $mankai_hint ) : ?>
			<?php $mankai_stage_pill = mankai_mobile_people_lead_pill( $mankai_stage ); ?>
		<label class="cpm-check">
			<input class="cpm-check__input" type="radio" name="cp_new_status" value="<?php echo esc_attr( $mankai_stage ); ?>" <?php checked( $mankai_current, $mankai_stage ); ?> />
			<span class="cpm-check__mark" aria-hidden="true"></span>
			<span class="cpm-check__body">
				<span class="cpm-check__title"><?php echo esc_html( $mankai_stage_pill['label'] ); ?></span>
				<span class="cpm-check__hint"><?php echo esc_html( $mankai_hint ); ?></span>
			</span>
		</label>
		<?php endforeach; ?>
	</div>
	<?php
	mankai_mobile_sheet_footer(
		array(
			'sheet_id' => 'cpm-sheet-lead-status',
			'label'    => __( 'Save status', 'mankai-crm' ),
		)
	);
	?>
</form>
