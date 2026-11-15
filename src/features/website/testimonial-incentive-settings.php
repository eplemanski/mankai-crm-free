<?php
/**
 * Settings > Testimonials > Thank-you reward. It posts `cps[tm_inc][...]` into the Settings form; each Testimonials
 * page posts only its own keys (mankai_website_testimonial_incentive_posted_settings()), and
 * mankai_testimonial_incentive_save_settings() merges them into one option. The Google review page is
 * testimonial-google-settings.php: it stays off the reward page on purpose, so it is never read as a reward.
 *
 * Built as nodes (src/shell/settings-nodes.php): the PHP page prints them, and the browser-drawn page draws the same
 * list. The reward cards' script is assets/js/testimonial-incentive-settings.js. Required by src/shell/settings.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings > Testimonials > Thank-you reward.
 *
 * @return void
 */
function mankai_website_render_testimonial_incentive_settings_tab() {
	mankai_settings_print( mankai_website_testimonial_incentive_nodes() );
	mankai_portal_print_script_file( 'mankai-testimonial-incentive-settings', 'assets/js/testimonial-incentive-settings.js' );
}

/**
 * Thank-you reward page, as nodes.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_website_testimonial_incentive_nodes() {
	$s      = mankai_testimonial_incentive_settings();
	$reward = (string) $s['reward'];
	$on     = ! empty( $s['enabled'] );
	// Clients see the default when the box is empty or still holds old stock wording
	// (mankai_testimonial_incentive_module_lede()), so the box shows only a message of your own.
	$lede    = function_exists( 'mankai_testimonial_incentive_module_lede' ) ? mankai_testimonial_incentive_module_lede( $s ) : (string) $s['blurb'];
	$default = function_exists( 'mankai_testimonial_incentive_module_lede' ) ? mankai_testimonial_incentive_module_lede( array() ) : '';

	return array(
		mankai_settings_n_card(
			'cps-sec-tm-offer',
			__( 'Thank-you reward', 'mankai-crm' ),
			array(
				'desc'  => __( 'Thank clients who leave a testimonial. The offer shows on their session page once the shoot is complete.', 'mankai-crm' ),
				'icon'  => 'gift',
				'tone'  => 'amber',
				'class' => $on ? '' : 'is-off',
			),
			array(
				mankai_settings_n_row(
					array(
						'label' => __( 'Message on the review form', 'mankai-crm' ),
						'hint'  => __( 'Tell clients what they get for sharing how it went.', 'mankai-crm' ),
						'for'   => 'cps-tm-inc-blurb',
						'stack' => true,
					),
					array(
						mankai_settings_n_input(
							array(
								'type'        => 'textarea',
								'id'          => 'cps-tm-inc-blurb',
								'name'        => 'cps[tm_inc][blurb]',
								'value'       => trim( (string) $s['blurb'] ) === $lede && $lede !== $default ? $lede : '',
								'placeholder' => $default,
								'rows'        => 2,
								'attrs'       => array( 'aria-describedby' => 'cps-tm-inc-blurb-hint' ),
							)
						),
					)
				),
				mankai_settings_n_switch_row(
					'cps[tm_inc][once_per_client]',
					! empty( $s['once_per_client'] ),
					__( 'Once per client', 'mankai-crm' ),
					__( 'Each client can earn it once. After their first review, the offer no longer shows on their other sessions.', 'mankai-crm' ),
					array( 'id' => 'cps-tm-inc-once' )
				),
			),
			array(
				mankai_settings_n_switch(
					'cps[tm_inc][enabled]',
					$on,
					array(
						'id'    => 'cps-tm-inc-enabled',
						'label' => __( 'Offer a thank-you reward', 'mankai-crm' ),
						'attrs' => array( 'data-cps-card-switch' => true ),
					)
				),
			)
		),
		mankai_website_testimonial_reward_node( $s, $reward ),
		mankai_settings_n_card(
			'cps-sec-tm-publish',
			__( 'When the reward is sent', 'mankai-crm' ),
			array(
				'icon' => 'send',
				'tone' => 'amber',
			),
			array(
				mankai_settings_n_row(
					array( 'stack' => true ),
					array(
						mankai_settings_n_options(
							'cps[tm_inc][approval]',
							'staff_publish' === (string) $s['approval'] ? 'staff_publish' : 'auto',
							array(
								'auto'          => array(
									'title' => __( 'As soon as they submit', 'mankai-crm' ),
									'desc'  => __( 'The review goes live and the reward goes out right away.', 'mankai-crm' ),
								),
								'staff_publish' => array(
									'title' => __( 'When you publish the review', 'mankai-crm' ),
									'desc'  => __( 'You read it first. The reward goes out when you publish it.', 'mankai-crm' ),
								),
							),
							array(
								'id'    => 'cps-tm-inc-approval',
								'label' => __( 'When the reward is sent', 'mankai-crm' ),
							)
						),
					)
				),
			)
		),
	);
}

/**
 * The reward: a gift card (its amount and currency) or extra gallery photos.
 *
 * @param array<string,mixed> $s      Incentive settings.
 * @param string              $reward Stored reward type.
 * @return array<string,mixed> The card.
 */
function mankai_website_testimonial_reward_node( array $s, $reward ) {
	$currency   = strtoupper( (string) $s['currency'] );
	$currencies = array();
	foreach ( array_keys( function_exists( 'mankai_portal_get_supported_currencies' ) ? mankai_portal_get_supported_currencies() : array() ) as $code ) {
		$currencies[ $code ] = $code;
	}
	if ( '' !== $currency && ! isset( $currencies[ $currency ] ) ) {
		$currencies = array( $currency => $currency ) + $currencies;
	}
	$amount = mankai_website_testimonial_reward_amount_node( $s, $currencies );
	$photos = mankai_website_testimonial_reward_photos_node( $s );
	return mankai_settings_n_card(
		'cps-sec-tm-reward',
		__( 'Reward', 'mankai-crm' ),
		array(
			'icon' => 'star',
			'tone' => 'amber',
		),
		array(
			mankai_settings_n_row(
				array( 'stack' => true ),
				array(
					mankai_settings_n_options(
						'cps[tm_inc][reward]',
						'extra_photos' === $reward ? 'extra_photos' : 'gift_card',
						array(
							'gift_card'    => array(
								'title' => __( 'Gift card', 'mankai-crm' ),
								'desc'  => __( 'Added to their account and emailed to them.', 'mankai-crm' ),
							),
							'extra_photos' => array(
								'title' => __( 'Extra photos', 'mankai-crm' ),
								'desc'  => __( 'Added to that session’s gallery.', 'mankai-crm' ),
							),
						),
						array(
							'id'    => 'cps-tm-inc-reward',
							'label' => __( 'Reward', 'mankai-crm' ),
							'attrs' => array( 'data-cps-tm-reward' => true ),
						)
					),
				)
			),
			mankai_settings_n_el(
				'div',
				array(
					'id'     => 'cps-tm-inc-credit-fields',
					'class'  => 'cps-reveal',
					'hidden' => ! mankai_testimonial_incentive_reward_is_credit( $reward ),
				),
				array( $amount )
			),
			mankai_settings_n_el(
				'div',
				array(
					'id'     => 'cps-tm-inc-photos-field',
					'class'  => 'cps-reveal',
					'hidden' => 'extra_photos' !== $reward,
				),
				array( $photos )
			),
		)
	);
}

/**
 * The gift card amount and its currency.
 *
 * @param array<string,mixed>  $s          Incentive settings.
 * @param array<string,string> $currencies Currency codes offered.
 * @return array<string,mixed> The row.
 */
function mankai_website_testimonial_reward_amount_node( array $s, array $currencies ) {
	$currency = strtoupper( (string) $s['currency'] );
	return mankai_settings_n_row(
		array(
			'label' => __( 'Gift card amount', 'mankai-crm' ),
			'for'   => 'cps-tm-inc-amount',
		),
		array(
			mankai_settings_n_input(
				array(
					'type'        => 'number',
					'id'          => 'cps-tm-inc-amount',
					'name'        => 'cps[tm_inc][amount]',
					'value'       => (string) $s['amount'],
					'placeholder' => '25',
					'size'        => 'short',
					'attrs'       => array(
						'min'       => 0,
						'step'      => 0.01,
						'inputmode' => 'decimal',
					),
				)
			),
			mankai_settings_n_select(
				array(
					'id'      => 'cps-tm-inc-currency',
					'name'    => 'cps[tm_inc][currency]',
					'value'   => $currency,
					'options' => $currencies,
					'size'    => 'short',
					'attrs'   => array( 'aria-label' => __( 'Currency', 'mankai-crm' ) ),
				)
			),
		)
	);
}

/**
 * How many extra photos.
 *
 * @param array<string,mixed> $s Incentive settings.
 * @return array<string,mixed> The row.
 */
function mankai_website_testimonial_reward_photos_node( array $s ) {
	return mankai_settings_n_row(
		array(
			'label' => __( 'Extra photos', 'mankai-crm' ),
			'hint'  => __( 'How many more photos they can pick from the gallery.', 'mankai-crm' ),
			'for'   => 'cps-tm-inc-photos',
		),
		array(
			mankai_settings_n_input(
				array(
					'type'        => 'number',
					'id'          => 'cps-tm-inc-photos',
					'name'        => 'cps[tm_inc][extra_photos]',
					'value'       => (string) $s['extra_photos'],
					'placeholder' => '5',
					'suffix'      => __( 'photos', 'mankai-crm' ),
					'size'        => 'short',
					'attrs'       => array(
						'min'              => 0,
						'step'             => 1,
						'aria-describedby' => 'cps-tm-inc-photos-hint',
					),
				)
			),
		)
	);
}
