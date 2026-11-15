<?php
/**
 * The Website analytics screen: what the browser needs to draw `route=website-analytics` (its chunk and its first
 * operations) and the `website-analytics` resource it reads (the walk-through for a range, its words). The resource's
 * callbacks are in ../resources/website-analytics.php, read only when one of its operations is asked for.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_website_analytics' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_website_analytics' );

/**
 * The Website analytics screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_website_analytics( $screens ) {
	$screens                      = is_array( $screens ) ? $screens : array();
	$screens['website-analytics'] = array(
		'chunk' => 'website-analytics',
		'early' => false,
		'first' => array(
			array(
				'id'       => 'deck',
				'resource' => 'website-analytics',
				'op'       => 'deck',
			),
			array(
				'id'       => 'strings',
				'resource' => 'website-analytics',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `website-analytics` resource: the walk-through and the screen's words, for staff.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_website_analytics( $resources ) {
	$resources                      = is_array( $resources ) ? $resources : array();
	$resources['website-analytics'] = array(
		'file' => dirname( __DIR__ ) . '/resources/website-analytics.php',
		'ops'  => array(
			'deck'    => array(
				'callback'   => 'mankai_app_analytics_op_deck',
				'permission' => 'mankai_app_analytics_may_view',
				'args'       => array( 'range' => 'int' ),
			),
			'strings' => array(
				'callback'   => 'mankai_app_analytics_op_strings',
				'permission' => 'mankai_app_analytics_may_view',
			),
		),
	);
	return $resources;
}
