<?php
/**
 * The lead pipeline stages with their labels in the language staff read.
 *
 * MANKAI_LEAD_STATUSES (domain.php) holds the stage keys; its English words cannot be translated where a constant is
 * defined, so every screen that shows a stage name reads it from here.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The lead stages, key => label, in the current language.
 *
 * @return array<string,string> Same keys as MANKAI_LEAD_STATUSES.
 */
function mankai_fb_lead_status_labels() {
	return array(
		'new'       => __( 'New', 'mankai-crm' ),
		'contacted' => __( 'Contacted', 'mankai-crm' ),
		'qualified' => __( 'Qualified', 'mankai-crm' ),
		'quoted'    => __( 'Quoted', 'mankai-crm' ),
		'converted' => __( 'Converted', 'mankai-crm' ),
		'archived'  => __( 'Archived', 'mankai-crm' ),
	);
}

/**
 * One lead stage's label in the current language.
 *
 * @param string $status Stage key.
 * @return string The translated label, or '' when the key is not a stage.
 */
function mankai_fb_lead_status_label( $status ) {
	$labels = mankai_fb_lead_status_labels();
	return isset( $labels[ $status ] ) ? $labels[ $status ] : '';
}
