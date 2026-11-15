<?php
/**
 * Settings > Gallery > Upselling (selling photos past a package, and the whole gallery) and Print shipping, built
 * as nodes (settings-nodes.php): the PHP page prints them, and the browser-drawn page draws the same list. Both post
 * their own fields outside `cps` (`cp_selection_pricing`, `cp_print_shipping`), saved in the `gallery` step of
 * settings-save.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Upselling page.
 *
 * @return void
 */
function mankai_admin_portal_settings_render_gallery_upsell() {
	mankai_settings_print( mankai_admin_portal_settings_gallery_upsell_nodes() );
}

/**
 * Upselling page, as nodes.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_gallery_upsell_nodes() {
	$p     = function_exists( 'mankai_portal_get_selection_pricing' ) ? mankai_portal_get_selection_pricing() : array();
	$money = function_exists( 'mankai_portal_get_currency_symbol' ) ? mankai_portal_get_currency_symbol() : '$';
	return array(
		mankai_admin_portal_settings_extra_photos_node( $p, $money ),
		mankai_admin_portal_settings_whole_gallery_node( $p, $money ),
	);
}

/**
 * A money box of the Upselling page: its currency before the amount.
 *
 * @param string $id    Input id.
 * @param string $name  Field name.
 * @param string $value Amount ('' for none).
 * @param string $money Currency symbol.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_upsell_money_node( $id, $name, $value, $money ) {
	return mankai_settings_n_input(
		array(
			'type'        => 'number',
			'id'          => $id,
			'name'        => $name,
			'value'       => $value,
			'prefix'      => $money,
			'placeholder' => '0.00',
			'size'        => 'short',
			'attrs'       => array(
				'min'              => 0,
				'step'             => 0.01,
				'inputmode'        => 'decimal',
				'aria-describedby' => $id . '-hint',
			),
		)
	);
}

/**
 * Upselling: the price per extra photo and the limit on extras.
 *
 * @param array<string,mixed> $p     Selection pricing (mankai_portal_get_selection_pricing()).
 * @param string              $money Currency symbol.
 * @return array<string,mixed> The card.
 */
function mankai_admin_portal_settings_extra_photos_node( array $p, $money ) {
	$rate = (float) ( $p['per_photo_rate'] ?? 0 ) > 0 ? (string) $p['per_photo_rate'] : '';
	$cap  = in_array( $p['extras_cap_mode'] ?? '', array( 'off', 'hard', 'warn' ), true ) ? $p['extras_cap_mode'] : 'off';

	return mankai_settings_n_card(
		'cps-sec-selection-pricing',
		__( 'Extra photos', 'mankai-crm' ),
		array(
			'desc' => __( 'What clients pay for photos past their package. These are the defaults; each session type can set its own.', 'mankai-crm' ),
			'icon' => 'trending',
			'tone' => 'rose',
		),
		array(
			mankai_settings_n_row(
				array(
					'label' => __( 'Price per extra photo', 'mankai-crm' ),
					'hint'  => __( 'Leave it empty to stop picks at the package.', 'mankai-crm' ),
					'for'   => 'cps-sel-add-rate',
				),
				array( mankai_admin_portal_settings_upsell_money_node( 'cps-sel-add-rate', 'cp_selection_pricing[per_photo_rate]', $rate, $money ) )
			),
			mankai_settings_n_row(
				array(
					'label' => __( 'Limit on extra photos', 'mankai-crm' ),
					'stack' => true,
				),
				array(
					mankai_settings_n_options(
						'cp_selection_pricing[extras_cap_mode]',
						$cap,
						array(
							'off'  => array(
								'title' => __( 'No limit', 'mankai-crm' ),
								'desc'  => __( 'Clients buy as many as they like.', 'mankai-crm' ),
							),
							'warn' => array(
								'title' => __( 'Warn at double', 'mankai-crm' ),
								'desc'  => __( 'A note shows once extras reach twice the package.', 'mankai-crm' ),
							),
							'hard' => array(
								'title' => __( 'Stop at double', 'mankai-crm' ),
								'desc'  => __( 'Extras stop at twice the package.', 'mankai-crm' ),
							),
						),
						array(
							'id'      => 'cps-sel-extras-cap',
							'label'   => __( 'Limit on extra photos', 'mankai-crm' ),
							'columns' => 3,
						)
					),
				)
			),
		)
	);
}

/**
 * Upselling: the whole gallery for one price, switched on in the card header.
 *
 * @param array<string,mixed> $p     Selection pricing (mankai_portal_get_selection_pricing()).
 * @param string              $money Currency symbol.
 * @return array<string,mixed> The card.
 */
function mankai_admin_portal_settings_whole_gallery_node( array $p, $money ) {
	$whole = ! empty( $p['whole_gallery_enabled'] );
	$price = (float) ( $p['whole_gallery_price'] ?? 0 ) > 0 ? (string) $p['whole_gallery_price'] : '';

	return mankai_settings_n_card(
		'cps-sec-whole-gallery',
		__( 'Whole gallery', 'mankai-crm' ),
		array(
			'desc'  => __( 'Offer every photo in the gallery for one price.', 'mankai-crm' ),
			'icon'  => 'image',
			'tone'  => 'rose',
			'class' => $whole ? '' : 'is-off',
		),
		array(
			mankai_settings_n_row(
				array(
					'label' => __( 'Price for the whole gallery', 'mankai-crm' ),
					'hint'  => __( 'Offered when a gallery has more photos than the package includes, and only when it’s cheaper than buying the rest one by one or the only way to get them all.', 'mankai-crm' ),
					'for'   => 'cps-sel-wg-price',
				),
				array( mankai_admin_portal_settings_upsell_money_node( 'cps-sel-wg-price', 'cp_selection_pricing[whole_gallery_price]', $price, $money ) )
			),
		),
		array(
			mankai_settings_n_switch(
				'cp_selection_pricing[whole_gallery_enabled]',
				$whole,
				array(
					'id'    => 'cps-sel-wg-enabled',
					'label' => __( 'Offer the whole gallery', 'mankai-crm' ),
					'attrs' => array( 'data-cps-card-switch' => true ),
				)
			),
		)
	);
}

/**
 * Print shipping page.
 *
 * @return void
 */
function mankai_admin_portal_settings_render_gallery_shipping() {
	mankai_settings_print( mankai_admin_portal_settings_gallery_shipping_nodes() );
}

/**
 * Print shipping page, as nodes.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_gallery_shipping_nodes() {
	$ship = get_option( 'mankai_portal_print_shipping', array() );
	$ship = is_array( $ship ) ? $ship : array();

	return array(
		mankai_settings_n_card(
			'cps-sec-print-shipping',
			__( 'Print shipping', 'mankai-crm' ),
			array(
				'desc' => __( 'How print orders get to your clients.', 'mankai-crm' ),
				'icon' => 'truck',
				'tone' => 'rose',
			),
			array(
				mankai_settings_n_row(
					array(
						'label' => __( 'Prints ship', 'mankai-crm' ),
						'stack' => true,
					),
					array(
						mankai_settings_n_options(
							'cp_print_shipping[mode]',
							'intercept' === ( $ship['mode'] ?? '' ) ? 'intercept' : 'direct',
							array(
								'direct'    => array(
									'title' => __( 'Straight to your client', 'mankai-crm' ),
									'desc'  => __( 'The print lab sends the prints to your client’s address.', 'mankai-crm' ),
								),
								'intercept' => array(
									'title' => __( 'To you first', 'mankai-crm' ),
									'desc'  => __( 'You check the prints, then send them on to your client.', 'mankai-crm' ),
								),
							),
							array(
								'id'    => 'cps-ship-mode',
								'label' => __( 'How prints ship', 'mankai-crm' ),
								'attrs' => array( 'data-cp-ship-opt' => true ),
							)
						),
					)
				),
				mankai_settings_n_row(
					array(
						'label' => __( 'Note for clients', 'mankai-crm' ),
						'hint'  => __( 'Shown at checkout and on the order page, like how long delivery takes.', 'mankai-crm' ),
						'for'   => 'cps-ship-note',
						'stack' => true,
						'tag'   => __( 'Optional', 'mankai-crm' ),
					),
					array(
						mankai_settings_n_input(
							array(
								'type'        => 'textarea',
								'id'          => 'cps-ship-note',
								'name'        => 'cp_print_shipping[client_note]',
								'value'       => (string) ( $ship['client_note'] ?? '' ),
								'placeholder' => __( 'Prints arrive in 7 to 10 business days.', 'mankai-crm' ),
								'rows'        => 3,
								'attrs'       => array( 'aria-describedby' => 'cps-ship-note-hint' ),
							)
						),
					)
				),
			)
		),
	);
}
