<?php
/**
 * The Money review screen: what the browser needs to draw `route=money-review` (its chunk and its first operations)
 * and the `money-review` resource it reads (the walk-through for a range, its words). The resource's callbacks are in
 * ../resources/money-review.php, read only when one of its operations is asked for.
 *
 * The page is only for someone who may see the studio's money. For anyone the finance check refuses, the resource
 * answers `forbidden` to every operation, and the first two carry the words the PHP page prints for them
 * (the old PHP page's: "You do not have permission to view this page."); the screen draws them
 * (kit/refusal.js).
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_money_review' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_money_review' );

/**
 * The Money review screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_money_review( $screens ) {
	$screens                 = is_array( $screens ) ? $screens : array();
	$screens['money-review'] = array(
		'chunk' => 'money-review',
		'early' => false,
		'first' => array(
			array(
				'id'       => 'deck',
				'resource' => 'money-review',
				'op'       => 'deck',
			),
			array(
				'id'       => 'strings',
				'resource' => 'money-review',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `money-review` resource: the walk-through and the screen's words, both for staff who may see the money.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_money_review( $resources ) {
	$resources = is_array( $resources ) ? $resources : array();
	// What the PHP page prints for a person the finance check refuses (its wp_die message), sent with `forbidden`.
	$refusal                   = __( 'You do not have permission to view this page.', 'mankai-crm' );
	$resources['money-review'] = array(
		'file' => dirname( __DIR__ ) . '/resources/money-review.php',
		'ops'  => array(
			'deck'    => array(
				'callback'   => 'mankai_app_money_review_op_deck',
				'permission' => 'mankai_app_money_review_may_view',
				'refusal'    => $refusal,
				'args'       => array( 'range' => 'int' ),
			),
			'strings' => array(
				'callback'   => 'mankai_app_money_review_op_strings',
				'permission' => 'mankai_app_money_review_may_view',
				'refusal'    => $refusal,
			),
		),
	);
	return $resources;
}
