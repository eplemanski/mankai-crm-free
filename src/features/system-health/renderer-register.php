<?php
/**
 * System Health page registrar (eager). Body stays in renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( function_exists( 'mankai_portal_lazy_register' ) ) {
	mankai_portal_lazy_register(
		'features/system-health/renderer.php',
		array(
			'routes' => array( 'system-health' ),
		)
	);
}
