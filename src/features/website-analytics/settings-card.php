<?php
/**
 * Website analytics on Settings › Integrations: the Koko Analytics card in the
 * page's grid (its logo, what it does, status, and the one button that moves it
 * along: install, activate, update, its cookie setting, then See analytics),
 * and a word about any other analytics plugin it found. Added through the
 * `mankai_admin_portal_settings_integrations_card_nodes` filter, as a node.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Koko Analytics card for each state.
 *
 * @param string $state From mankai_portal_analytics_koko_state().
 * @return array<string,mixed> Card for mankai_admin_portal_settings_integration_link_card_node().
 */
function mankai_portal_analytics_settings_koko_card( $state ) {
	$cta   = mankai_portal_analytics_install_cta( $state );
	$short = array(
		'missing'  => __( 'Install', 'mankai-crm' ),
		'inactive' => __( 'Activate', 'mankai-crm' ),
		'outdated' => _x( 'Update', 'button: update the plugin', 'mankai-crm' ),
	);
	$card  = array(
		'mark'    => trailingslashit( MANKAI_PORTAL_URL ) . 'assets/img/integrations/koko-analytics.svg',
		'kind'    => __( 'Website analytics', 'mankai-crm' ),
		'name'    => 'Koko Analytics',
		'tagline' => __( 'Free plugin that counts your visitors and keeps the numbers on your own site.', 'mankai-crm' ),
		'status'  => __( 'Not set up', 'mankai-crm' ),
		'on'      => false,
		// The name is on the card, so the button only says what it does.
		'button'  => array(
			'label' => $short[ $state ] ?? $cta['label'],
			'aria'  => $cta['label'],
			'url'   => $cta['url'],
		),
	);
	if ( 'inactive' === $state ) {
		$card['tagline'] = __( 'Installed but switched off. Turn it on and visits start counting.', 'mankai-crm' );
		$card['status']  = __( 'Switched off', 'mankai-crm' );
	} elseif ( 'outdated' === $state ) {
		/* translators: %s: minimum Koko Analytics version */
		$card['tagline'] = sprintf( __( 'Mankai reads version %s or newer.', 'mankai-crm' ), MANKAI_PORTAL_ANALYTICS_KOKO_MIN_VERSION );
		$card['status']  = __( 'Needs an update', 'mankai-crm' );
	} elseif ( 'active' === $state ) {
		$cookieless      = (bool) mankai_portal_analytics_koko_cookieless();
		$card['tagline'] = $cookieless
			? __( 'Counting visits without cookies, so your site needs no cookie banner.', 'mankai-crm' )
			: __( 'Counting visits. It sets a cookie right now: pick Cookieless in its tracking settings and you need no cookie banner.', 'mankai-crm' );
		$card['status']  = __( 'Connected', 'mankai-crm' );
		$card['on']      = true;
		$card['button']  = $cookieless
			? array(
				'label' => __( 'See analytics', 'mankai-crm' ),
				'url'   => mankai_portal_analytics_page_url(),
			)
			: array(
				'label' => __( 'Tracking settings', 'mankai-crm' ),
				'url'   => mankai_portal_analytics_koko_settings_url(),
			);
	}

	$other = mankai_portal_analytics_other_active();
	if ( '' !== $other ) {
		/* translators: %s: another analytics plugin's name, e.g. Site Kit by Google. */
		$card['tagline'] .= ' ' . sprintf( __( '%s is active too. Mankai reads Koko Analytics only, and the two run fine side by side.', 'mankai-crm' ), $other );
	}
	return $card;
}

/**
 * Filter mankai_admin_portal_settings_integrations_card_nodes: the card, after the ones the grid already has.
 *
 * @param mixed $cards Nodes the grid has so far.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_analytics_settings_card_nodes( $cards ) {
	$cards = is_array( $cards ) ? $cards : array();
	if ( ! function_exists( 'mankai_admin_portal_settings_integration_link_card_node' ) || ! current_user_can( 'manage_options' ) ) {
		return $cards;
	}
	$cards[] = mankai_admin_portal_settings_integration_link_card_node( mankai_portal_analytics_settings_koko_card( mankai_portal_analytics_koko_state() ) );
	return $cards;
}
add_filter( 'mankai_admin_portal_settings_integrations_card_nodes', 'mankai_portal_analytics_settings_card_nodes' );
