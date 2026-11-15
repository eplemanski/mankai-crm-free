<?php
/**
 * Activity (route `activity`): every event clients and the studio made. The browser draws the page (the route is
 * retired, src/app/retired.php); this file says who may open it.
 *
 * What the screen reads: list-query.php (the filters: list-request.php), list-columns.php and list-rows.php for the
 * columns' choices and the actor and day words. Export: report.php. Styles: assets/css/surfaces/activity.css.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Who may open the page: whoever manages the studio.
 *
 * @return bool
 */
function mankai_portal_activity_can_view() {
	return current_user_can( 'manage_options' );
}

