<?php
/**
 * Settings > Integrations as nodes (settings-nodes.php, settings-nodes-drawers.php): the grid of cards, a slide-in
 * panel per integration, and the hidden form behind "Create a new link". The PHP page prints them and the
 * browser-drawn page draws the same list. No secret is ever in a node: a secret field is empty, and its placeholder
 * says whether one is stored. The cards other features add arrive as nodes through the
 * mankai_admin_portal_settings_integrations_card_nodes filter (FluentSMTP, Koko Analytics), followed by what a callback
 * still on the old mankai_admin_portal_settings_integrations_cards action prints, as a server-made piece; the panel of an integration
 * added through the mankai_admin_portal_settings_integrations filter is kept as it prints, as a server-made piece.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Integrations page, as nodes.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_integrations_nodes() {
	$ctx          = mankai_admin_portal_settings_integrations_context();
	$integrations = mankai_admin_portal_settings_integrations( $ctx );
	$gateways     = array();
	$others       = array();
	foreach ( $integrations as $integration ) {
		$card = mankai_admin_portal_settings_integration_card_node( $integration, $ctx );
		if ( 'payment_gateway' === $integration['group'] ) {
			$gateways[] = $card;
		} else {
			$others[] = $card;
		}
	}
	$grid = $others;
	if ( $gateways ) {
		array_unshift(
			$grid,
			mankai_settings_n_el(
				'div',
				array(
					'class'      => 'cps-intgs__group',
					'role'       => 'radiogroup',
					'aria-label' => __( 'Payment processor', 'mankai-crm' ),
				),
				$gateways
			)
		);
	}
	/**
	 * More cards in the Integrations grid, as nodes (mankai_admin_portal_settings_integration_link_card_node()).
	 *
	 * @param array<int,array<string,mixed>> $cards Nodes so far.
	 * @param array<string,mixed>            $ctx   Non-secret view data of the page.
	 */
	$more  = apply_filters( 'mankai_admin_portal_settings_integrations_card_nodes', array(), $ctx );
	$grid  = array_merge(
		$grid,
		is_array( $more ) ? array_values( $more ) : array(),
		mankai_settings_n_legacy_action( 'mankai_admin_portal_settings_integrations_cards', array( $ctx ) )
	);
	$nodes = array(
		mankai_settings_n_el( 'p', array( 'class' => 'cps-intgs__lead' ), array( __( 'Connect the services your studio runs on. One payment processor takes payments at a time: set it up, then choose it.', 'mankai-crm' ) ) ),
		mankai_settings_n_el(
			'div',
			array(
				'class' => 'cps-intgs',
				'id'    => 'cps-sec-integrations',
			),
			$grid
		),
	);
	foreach ( $integrations as $integration ) {
		$nodes[] = mankai_settings_n_drawer(
			$integration['panel_id'],
			$integration['label'],
			mankai_admin_portal_settings_integration_fields_nodes( $integration, $ctx ),
			array(
				'class'  => 'cps-drawer--integration',
				'lead'   => array( mankai_admin_portal_settings_integration_mark_node( $integration['mark_src'], $integration['label'] ) ),
				'status' => array( mankai_admin_portal_settings_integration_status_node() ),
			)
		);
	}
	return $nodes;
}

/**
 * An integration's panel body: the built-in ones as nodes, one another feature adds as it prints.
 *
 * @param array<string,mixed> $integration The integration (mankai_admin_portal_settings_integrations()).
 * @param array<string,mixed> $ctx         Non-secret view data.
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_integration_fields_nodes( array $integration, array $ctx ) {
	if ( null !== $integration['nodes'] ) {
		return (array) call_user_func( $integration['nodes'], $ctx );
	}
	$fields = $integration['fields'];
	return array(
		mankai_settings_n_piece(
			static function () use ( $fields, $ctx ) {
				call_user_func( $fields, $ctx );
			}
		),
	);
}

/**
 * An integration's logo tile, or its initials when it has no logo.
 *
 * @param string $src  Logo URL, or ''.
 * @param string $name Integration name.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_integration_mark_node( $src, $name ) {
	$kids = array( strtoupper( substr( (string) $name, 0, 2 ) ) );
	if ( '' !== (string) $src ) {
		$kids = array(
			mankai_settings_n_el(
				'img',
				array(
					'src'      => esc_url_raw( (string) $src ),
					'alt'      => '',
					'width'    => '30',
					'height'   => '30',
					'loading'  => 'lazy',
					'decoding' => 'async',
				)
			),
		);
	}
	return mankai_settings_n_el(
		'span',
		array(
			'class'       => 'cps-intg__mark',
			'aria-hidden' => 'true',
		),
		$kids
	);
}

/**
 * An integration's "Connected" / "Not set up" line (kept live by settings.js).
 *
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_integration_status_node() {
	return mankai_settings_n_el(
		'span',
		array(
			'class'               => 'cps-intg__status',
			'data-cps-int-status' => true,
		),
		array(
			mankai_settings_n_el( 'span', array( 'class' => 'cps-intg__status-on' ), array( __( 'Connected', 'mankai-crm' ) ) ),
			mankai_settings_n_el( 'span', array( 'class' => 'cps-intg__status-off' ), array( __( 'Not set up', 'mankai-crm' ) ) ),
		)
	);
}

/**
 * The words on an integration card: what kind of service, its name, what it does.
 *
 * @param string $kind    Kind of service ('' for none).
 * @param string $name    Integration name.
 * @param string $tagline One sentence on what it does.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_integration_card_text_node( $kind, $name, $tagline ) {
	$kids = array();
	if ( '' !== (string) $kind ) {
		$kids[] = mankai_settings_n_el( 'span', array( 'class' => 'cps-intg__kind' ), array( (string) $kind ) );
	}
	$kids[] = mankai_settings_n_el( 'span', array( 'class' => 'cps-intg__name' ), array( (string) $name ) );
	$kids[] = mankai_settings_n_el( 'span', array( 'class' => 'cps-intg__tagline' ), array( (string) $tagline ) );
	return mankai_settings_n_el( 'span', array( 'class' => 'cps-intg__text' ), $kids );
}

/**
 * A card for an integration set up in a panel here: logo, what it is, what it does, then its status and Set up /
 * Edit. A processor card is also a radio: the checked one takes the payments.
 *
 * @param array<string,mixed> $integration The integration.
 * @param array<string,mixed> $ctx         Non-secret view data.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_integration_card_node( array $integration, array $ctx ) {
	$radio  = 'payment_gateway' === $integration['group'];
	$active = $radio && (string) ( $ctx['active_gateway'] ?? '' ) === (string) $integration['value'];
	$input  = 'cps-int-select-' . $integration['id'];
	$top    = array( mankai_admin_portal_settings_integration_mark_node( $integration['mark_src'], $integration['label'] ) );
	if ( $radio ) {
		$top[] = mankai_settings_n_el(
			'span',
			array( 'class' => 'cps-intg__pick' ),
			array(
				mankai_settings_n_el( 'span', array( 'class' => 'cps-intg__in-use' ), array( __( 'In use', 'mankai-crm' ) ) ),
				mankai_settings_n_el( 'span', array( 'class' => 'cps-intg__use' ), array( __( 'Use for payments', 'mankai-crm' ) ) ),
			)
		);
	}
	$main = array(
		mankai_settings_n_el( 'span', array( 'class' => 'cps-intg__top' ), $top ),
		mankai_admin_portal_settings_integration_card_text_node( $integration['kind'], $integration['label'], $integration['tagline'] ),
	);
	$kids = array();
	if ( $radio ) {
		$kids[] = mankai_settings_n_el(
			'input',
			array(
				'type'               => 'radio',
				'class'              => 'cps-intg__radio',
				'name'               => 'cps[payment_gateway]',
				'id'                 => $input,
				'value'              => $integration['value'],
				'checked'            => $active ? 'checked' : null,
				'data-cps-int-radio' => $integration['id'],
			)
		);
		$kids[] = mankai_settings_n_el(
			'label',
			array(
				'class' => 'cps-intg__main',
				'for'   => $input,
			),
			$main
		);
	} else {
		$kids[] = mankai_settings_n_el( 'div', array( 'class' => 'cps-intg__main' ), $main );
	}
	$kids[] = mankai_settings_n_el(
		'div',
		array( 'class' => 'cps-intg__foot' ),
		array(
			mankai_admin_portal_settings_integration_status_node(),
			mankai_settings_n_el(
				'button',
				array(
					'type'                 => 'button',
					'class'                => 'crm-btn crm-btn--secondary crm-btn--sm cps-intg__edit',
					'data-cps-drawer-open' => $integration['panel_id'],
				),
				array(
					mankai_settings_n_el( 'span', array( 'class' => 'cps-intg__edit-on' ), array( __( 'Edit', 'mankai-crm' ) ) ),
					mankai_settings_n_el( 'span', array( 'class' => 'cps-intg__edit-off' ), array( __( 'Set up', 'mankai-crm' ) ) ),
				)
			),
		)
	);
	return mankai_settings_n_el(
		'div',
		array(
			'class'                    => 'cps-intg' . ( $active ? ' is-active' : '' ) . ( $integration['connected'] ? ' is-connected' : '' ) . ( $radio ? '' : ' cps-intg--standalone' ),
			'data-cps-int-card'        => $integration['id'],
			'data-cps-int-ready-input' => $integration['ready_input'],
		),
		$kids
	);
}
