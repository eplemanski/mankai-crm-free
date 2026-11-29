<?php
/**
 * The bridge to WordPress's Abilities API (WordPress 6.9 and later): every ability in Mankai's catalog is also a
 * WordPress ability, `mankai/clients-find` for `clients.find` (WordPress allows no dot in the name), in the category
 * `mankai-crm`. WordPress then lists them at `/wp-json/wp-abilities/v1/`, and its MCP adapter offers those marked
 * `meta.mcp.public` to AI assistants.
 *
 * Running one goes through mankai_api_run() with the channel `wp-abilities`, so the same permission, scope, risk and
 * logging rules apply as for every other door. Called without a key (the MCP adapter over WP-CLI, as the person who
 * runs it), the caller is an AI assistant with that person's rights and an assistant's limits: never money, never
 * deletes, and nothing that reaches a client without the studio's approval.
 *
 * On WordPress before 6.9 none of this runs: the hooks it is read on never fire.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The WordPress ability category Mankai's abilities are in.
 *
 * @return string
 */
function mankai_api_wp_category() {
	return 'mankai-crm';
}

/**
 * Register the category (on `wp_abilities_api_categories_init`).
 *
 * @return void
 */
function mankai_api_wp_register_category() {
	if ( ! function_exists( 'wp_register_ability_category' ) ) {
		return;
	}
	wp_register_ability_category(
		mankai_api_wp_category(),
		array(
			'label'       => __( 'Mankai CRM', 'mankai-crm' ),
			'description' => __( 'The photography studio\'s clients, sessions, galleries, money and messages, run by Mankai CRM.', 'mankai-crm' ),
		)
	);
}

/**
 * Register every ability in the catalog as a WordPress ability (on `wp_abilities_api_init`).
 *
 * @return void
 */
function mankai_api_wp_register_abilities() {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}
	mankai_api_load();
	foreach ( mankai_api_abilities() as $ability ) {
		wp_register_ability( $ability['wp_name'], mankai_api_wp_args( $ability ) );
	}
}

/**
 * One ability as wp_register_ability() takes it.
 *
 * @param array<string,mixed> $ability The ability.
 * @return array<string,mixed>
 */
function mankai_api_wp_args( array $ability ) {
	$name = $ability['name'];
	$risk = $ability['risk'];
	return array(
		'label'               => $ability['label'],
		'description'         => $ability['description'],
		'category'            => mankai_api_wp_category(),
		'input_schema'        => $ability['input_schema'],
		'output_schema'       => $ability['output_schema'],
		'execute_callback'    => static function ( $input = null ) use ( $name ) {
			return mankai_api( $name, is_array( $input ) ? $input : array(), array( 'channel' => 'wp-abilities' ) );
		},
		'permission_callback' => static function () use ( $name ) {
			return mankai_api_wp_permission( $name );
		},
		'meta'                => array(
			'show_in_rest' => true,
			'annotations'  => array(
				'readonly'    => 'read' === $risk,
				'destructive' => 'destructive' === $risk,
				'idempotent'  => 'read' === $risk,
			),
			'mcp'          => array( 'public' => (bool) $ability['assistants'] ),
		),
	);
}

/**
 * Whether the caller may run an ability through WordPress's Abilities API. The record check and the input check
 * happen when it runs.
 *
 * @param string $name Ability name.
 * @return true|WP_Error
 */
function mankai_api_wp_permission( $name ) {
	$ability = mankai_api_ability( $name );
	if ( null === $ability ) {
		return new WP_Error( 'mankai_api_unknown_ability', __( 'There is no ability with this name.', 'mankai-crm' ) );
	}
	$caller = mankai_api_caller( array( 'channel' => 'wp-abilities' ) );
	if ( is_wp_error( $caller ) ) {
		return $caller;
	}
	$refusal = mankai_api_refusal( $ability, $caller );
	return is_wp_error( $refusal ) ? $refusal : true;
}
