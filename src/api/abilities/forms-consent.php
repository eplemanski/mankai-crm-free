<?php
/**
 * Abilities: the marketing box on Mankai's forms (`forms.consent-box-get`, `forms.consent-box-set`). The unticked
 * "Send me ideas and offers by email" box the inquiry and booking forms can show, kept by the forms
 * (mankai_consent_box_settings(), mankai_consent_box_save()); staff turn it on in Settings, an app through these.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the marketing box abilities.
 *
 * @return void
 */
function mankai_api_register_consent_box_abilities() {
	mankai_register_ability(
		'forms.consent-box-get',
		array(
			'label'            => __( 'Marketing box on the forms', 'mankai-crm' ),
			'description'      => __( 'How the marketing email box on the inquiry and booking forms is set: on or off, on which forms, its words (empty for the stock words, given as `stock_label` and `stock_notice`), whether the opt-out notice shows under it, and the version of the words (it changes on every save, and each consent records the one the person saw). It changes nothing.', 'mankai-crm' ),
			'scope'            => 'forms.read',
			'output_schema'    => mankai_api_consent_box_schema(),
			'execute_callback' => 'mankai_api_consent_box_get',
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
	mankai_register_ability(
		'forms.consent-box-set',
		array(
			'label'            => __( 'Set the marketing box on the forms', 'mankai-crm' ),
			'description'      => __( 'Turns the marketing email box on the inquiry and booking forms on or off, and sets its words and its opt-out notice. Only what is sent changes; empty words mean the stock words. The box is never ticked for the person and never required.', 'mankai-crm' ),
			'scope'            => 'forms.write',
			'risk'             => 'write',
			'input_schema'     => array(
				'properties' => array(
					'enabled'     => array( 'type' => 'boolean' ),
					'label'       => array(
						'type'      => 'string',
						'maxLength' => 200,
					),
					'notice'      => array(
						'type'      => 'string',
						'format'    => 'textarea-field',
						'maxLength' => 500,
					),
					'show_notice' => array( 'type' => 'boolean' ),
					'forms'       => array(
						'type'       => 'object',
						'properties' => array(
							'inquiry' => array( 'type' => 'boolean' ),
							'booking' => array( 'type' => 'boolean' ),
						),
					),
				),
			),
			'output_schema'    => mankai_api_consent_box_schema(),
			'execute_callback' => 'mankai_api_consent_box_set',
			'dry_run_callback' => 'mankai_api_consent_box_set_dry',
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_consent_box_abilities', 5 );

/**
 * The marketing box's settings as the abilities answer them.
 *
 * @return array<string,mixed>
 */
function mankai_api_consent_box_schema() {
	$text = array( 'type' => 'string' );
	$bool = array( 'type' => 'boolean' );
	return array(
		'type'       => 'object',
		'required'   => array( 'enabled', 'label', 'notice', 'show_notice', 'forms', 'wording_version', 'stock_label', 'stock_notice' ),
		'properties' => array(
			'enabled'         => $bool,
			'label'           => $text,
			'notice'          => $text,
			'show_notice'     => $bool,
			'forms'           => array(
				'type'       => 'object',
				'properties' => array(
					'inquiry' => $bool,
					'booking' => $bool,
				),
			),
			'wording_version' => $text,
			'stock_label'     => $text,
			'stock_notice'    => $text,
		),
	);
}

/**
 * The answer when the forms on this site have no marketing box.
 *
 * @return WP_Error
 */
function mankai_api_consent_box_unavailable() {
	return new WP_Error( 'mankai_api_unavailable', __( 'The marketing box is not available on this site.', 'mankai-crm' ), array( 'status' => 503 ) );
}

/**
 * The box's settings as stored, cleaned to the answer's shape, with the stock words.
 *
 * @param array<string,mixed> $stored As stored.
 * @return array<string,mixed>
 */
function mankai_api_consent_box_answer( array $stored ) {
	$forms  = is_array( $stored['forms'] ?? null ) ? $stored['forms'] : array();
	$studio = function_exists( 'mankai_portal_get_studio_name' ) ? (string) mankai_portal_get_studio_name() : '';
	return array(
		'enabled'         => ! empty( $stored['enabled'] ),
		'label'           => (string) ( $stored['label'] ?? '' ),
		'notice'          => (string) ( $stored['notice'] ?? '' ),
		'show_notice'     => ! empty( $stored['show_notice'] ),
		'forms'           => array(
			'inquiry' => ! empty( $forms['inquiry'] ),
			'booking' => ! empty( $forms['booking'] ),
		),
		'wording_version' => (string) ( $stored['wording_version'] ?? '' ),
		/* translators: %s: the studio's name. */
		'stock_label'     => sprintf( __( 'Send me ideas and offers from %s by email', 'mankai-crm' ), $studio ),
		'stock_notice'    => __( 'We may email you about our photography. You can say no here or unsubscribe any time.', 'mankai-crm' ),
	);
}

/**
 * `forms.consent-box-get`.
 *
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_consent_box_get() {
	if ( ! function_exists( 'mankai_consent_box_settings' ) ) {
		return mankai_api_consent_box_unavailable();
	}
	return mankai_api_consent_box_answer( (array) mankai_consent_box_settings() );
}

/**
 * The settings `forms.consent-box-set` would store: today's, with what was sent.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>
 */
function mankai_api_consent_box_merged( array $input ) {
	$now = function_exists( 'mankai_consent_box_settings' ) ? (array) mankai_consent_box_settings() : array();
	foreach ( array( 'enabled', 'label', 'notice', 'show_notice' ) as $key ) {
		if ( array_key_exists( $key, $input ) ) {
			$now[ $key ] = $input[ $key ];
		}
	}
	if ( isset( $input['forms'] ) && is_array( $input['forms'] ) ) {
		$now['forms'] = array_merge( is_array( $now['forms'] ?? null ) ? $now['forms'] : array(), $input['forms'] );
	}
	return $now;
}

/**
 * `forms.consent-box-set`: what it would change.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_consent_box_set_dry( array $input ) {
	if ( ! function_exists( 'mankai_consent_box_settings' ) || ! function_exists( 'mankai_consent_box_save' ) ) {
		return mankai_api_consent_box_unavailable();
	}
	$after = mankai_api_consent_box_merged( $input );
	return array(
		'summary' => ! empty( $after['enabled'] )
			? __( 'Would show the marketing box on the forms, with these settings.', 'mankai-crm' )
			: __( 'Would keep the marketing box off the forms.', 'mankai-crm' ),
		'changes' => array_keys( $input ),
	);
}

/**
 * `forms.consent-box-set`.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_consent_box_set( array $input ) {
	if ( ! function_exists( 'mankai_consent_box_settings' ) || ! function_exists( 'mankai_consent_box_save' ) ) {
		return mankai_api_consent_box_unavailable();
	}
	return mankai_api_consent_box_answer( (array) mankai_consent_box_save( mankai_api_consent_box_merged( $input ) ) );
}
