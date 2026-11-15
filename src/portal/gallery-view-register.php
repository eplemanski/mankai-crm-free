<?php
/**
 * Client gallery-view registrar (eager). Body stays in gallery-view.php.
 *
 * Architecture (SLS-08): selection AJAX and gated extras-return init hooks
 * register here. The page itself is unified-gallery.php (eager), which loads
 * gallery-view.php for the password prompt and protection helpers. Do not
 * edit routing.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_portal_lazy_register' ) ) {
	return;
}

mankai_portal_lazy_register(
	'portal/gallery-view.php',
	array(
		'ajax'  => array(
			'mankai_gallery_toggle_select'     => 'mankai_portal_ajax_gallery_toggle_select',
			'mankai_gallery_submit_selections' => 'mankai_portal_ajax_gallery_submit_selections',
		),
		'hooks' => array(
			array(
				'hook'       => 'init',
				'callback'   => 'mankai_portal_maybe_capture_selection_extras_return',
				'priority'   => 4,
				'if_request' => array( 'cp_sel_capture' ),
			),
			array(
				'hook'       => 'init',
				'callback'   => 'mankai_portal_maybe_capture_selection_extras_stripe_return',
				'priority'   => 4,
				'if_request' => array( 'cp_sel_stripe_capture' ),
			),
		),
	)
);
