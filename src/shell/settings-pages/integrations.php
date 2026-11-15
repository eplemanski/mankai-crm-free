<?php
/**
 * Settings > Integrations (slug `payments`): one grid, a card per service.
 * The payment processors and calendar sync each have a panel to set them up;
 * the add-ons other features bring link out to their own screens: email
 * through FluentSMTP, website analytics through Koko Analytics.
 *
 * The processors are one radio group (option MANKAI_PORTAL_OPT_PAYMENT_GATEWAY,
 * one live at a time). No secret is ever put in the page: the panels get
 * "is a secret stored?" only, and a blank secret field keeps the stored one.
 *
 * Built as nodes (integrations-nodes.php, integrations-panels.php): the PHP page prints them, and the
 * browser-drawn page draws the same list.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The FluentSMTP card answers the mankai_admin_portal_settings_integrations_card_nodes filter.
require_once dirname( __DIR__, 2 ) . '/features/comm-settings/fluent-addon.php';
require_once __DIR__ . '/integrations-nodes.php';
require_once __DIR__ . '/integrations-panels.php';

/**
 * Non-secret view data for the Integrations page.
 *
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_integrations_context() {
	$paypal_id     = (string) get_option( 'mankai_portal_paypal_client_id', '' );
	$paypal_secret = (string) get_option( defined( 'MANKAI_PORTAL_OPT_PAYPAL_SECRET' ) ? MANKAI_PORTAL_OPT_PAYPAL_SECRET : 'mankai_portal_paypal_secret', '' );
	$stripe_pk     = (string) get_option( MANKAI_PORTAL_OPT_STRIPE_PK, '' );
	$stripe_sk_set = '' !== (string) mankai_portal_gateway_secret_get( MANKAI_PORTAL_OPT_STRIPE_SK );
	$ics_url       = function_exists( 'mankai_cal_get_ics_subscribe_feed_url' ) ? (string) mankai_cal_get_ics_subscribe_feed_url() : '';

	return array(
		'paypal_client_id'          => $paypal_id,
		'paypal_mode'               => (string) get_option( 'mankai_portal_paypal_mode', 'sandbox' ),
		'paypal_webhook_id'         => (string) get_option( defined( 'MANKAI_PORTAL_OPT_PAYPAL_WEBHOOK_ID' ) ? MANKAI_PORTAL_OPT_PAYPAL_WEBHOOK_ID : 'mankai_portal_paypal_webhook_id', '' ),
		'paypal_secret_set'         => '' !== $paypal_secret,
		'paypal_secret_plain'       => (bool) mankai_portal_gateway_secrets_unencrypted( array( MANKAI_PORTAL_OPT_PAYPAL_SECRET ) ),
		'paypal_ready'              => '' !== $paypal_id,
		'stripe_pk'                 => $stripe_pk,
		'stripe_mode'               => (string) get_option( MANKAI_PORTAL_OPT_STRIPE_MODE, 'test' ),
		'stripe_sk_set'             => $stripe_sk_set,
		'stripe_webhook_secret_set' => '' !== (string) mankai_portal_gateway_secret_get( MANKAI_PORTAL_OPT_STRIPE_WEBHOOK_SECRET ),
		'stripe_secret_plain'       => (bool) mankai_portal_gateway_secrets_unencrypted( array( MANKAI_PORTAL_OPT_STRIPE_SK, MANKAI_PORTAL_OPT_STRIPE_WEBHOOK_SECRET ) ),
		'stripe_ready'              => '' !== $stripe_pk && $stripe_sk_set,
		'active_gateway'            => (string) get_option( MANKAI_PORTAL_OPT_PAYMENT_GATEWAY, 'paypal' ),
		'calendar_ics_feed_url'     => $ics_url,
		'calendar_ics_busy_only'    => (bool) get_option( 'mankai_cal_ics_busy_only', false ),
		'calendar_sync_ready'       => '' !== $ics_url,
	);
}

/**
 * The integrations set up here: one entry per card and panel, so adding one is one entry
 * and one panel: `nodes` (returns the panel's nodes, for the built-in ones) or `fields` (prints it, for one
 * another feature adds; kept as it prints).
 *
 * Entries that share a `group` are one radio group; `value` is written to the
 * group's option. An entry with no group is a standalone card. `kind` is the
 * small line over its name.
 *
 * @param array<string,mixed> $ctx Non-secret view data.
 * @return array<int,array<string,mixed>> Normalized definitions.
 */
function mankai_admin_portal_settings_integrations( array $ctx ) {
	$integrations = array(
		array(
			'id'          => 'paypal',
			'label'       => __( 'PayPal', 'mankai-crm' ),
			'kind'        => __( 'Online payments', 'mankai-crm' ),
			'tagline'     => __( 'Clients pay with PayPal or a card.', 'mankai-crm' ),
			'group'       => 'payment_gateway',
			'value'       => 'paypal',
			'panel_id'    => 'cps-paypal-section',
			'mark_src'    => mankai_admin_portal_settings_integration_mark_url( 'paypal.svg' ),
			'connected'   => ! empty( $ctx['paypal_ready'] ),
			'ready_input' => 'cps-paypal-id',
			'nodes'       => 'mankai_admin_portal_settings_integration_paypal_nodes',
		),
		array(
			'id'          => 'stripe',
			'label'       => __( 'Stripe', 'mankai-crm' ),
			'kind'        => __( 'Online payments', 'mankai-crm' ),
			'tagline'     => __( 'Clients pay by card through Stripe.', 'mankai-crm' ),
			'group'       => 'payment_gateway',
			'value'       => 'stripe',
			'panel_id'    => 'cps-stripe-section',
			'mark_src'    => mankai_admin_portal_settings_integration_mark_url( 'stripe.svg' ),
			'connected'   => ! empty( $ctx['stripe_ready'] ),
			'ready_input' => 'cps-stripe-pk',
			'nodes'       => 'mankai_admin_portal_settings_integration_stripe_nodes',
		),
		array(
			'id'          => 'calendar_sync',
			'label'       => __( 'Calendar sync', 'mankai-crm' ),
			'kind'        => __( 'Calendar', 'mankai-crm' ),
			'tagline'     => __( 'Your sessions and appointments in Google, Apple or Outlook Calendar.', 'mankai-crm' ),
			'panel_id'    => 'cps-calendar-sync-section',
			'mark_src'    => mankai_admin_portal_settings_integration_mark_url( 'calendar-sync.svg' ),
			'connected'   => ! empty( $ctx['calendar_sync_ready'] ),
			'ready_input' => 'cps-cal-ics-feed-url',
			'nodes'       => 'mankai_admin_portal_settings_integration_calendar_nodes',
		),
	);

	/**
	 * Filter the Settings > Integrations list.
	 *
	 * @param array<int,array<string,mixed>> $integrations Definitions.
	 * @param array<string,mixed>            $ctx          Non-secret view data.
	 */
	$integrations = apply_filters( 'mankai_admin_portal_settings_integrations', $integrations, $ctx );

	$clean = array();
	foreach ( (array) $integrations as $row ) {
		$id = is_array( $row ) ? sanitize_key( (string) ( $row['id'] ?? '' ) ) : '';
		if ( '' === $id || ! ( is_callable( $row['nodes'] ?? null ) || is_callable( $row['fields'] ?? null ) ) ) {
			continue;
		}
		$clean[] = array(
			'id'          => $id,
			'label'       => (string) ( $row['label'] ?? $id ),
			'kind'        => (string) ( $row['kind'] ?? '' ),
			'tagline'     => (string) ( $row['tagline'] ?? '' ),
			'group'       => sanitize_key( (string) ( $row['group'] ?? '' ) ),
			'value'       => (string) ( $row['value'] ?? $id ),
			'panel_id'    => (string) ( $row['panel_id'] ?? ( 'cps-int-panel-' . $id ) ),
			'mark_src'    => esc_url_raw( (string) ( $row['mark_src'] ?? '' ) ),
			'connected'   => ! empty( $row['connected'] ),
			'ready_input' => (string) ( $row['ready_input'] ?? '' ),
			'nodes'       => is_callable( $row['nodes'] ?? null ) ? $row['nodes'] : null,
			'fields'      => is_callable( $row['fields'] ?? null ) ? $row['fields'] : null,
		);
	}
	return $clean;
}

/**
 * URL of a bundled integration logo (assets/img/integrations/). Nothing is
 * fetched from a processor at runtime, so no page view leaks to a third party.
 *
 * @param string $file File name inside assets/img/integrations/.
 * @return string Absolute URL, or '' when the name is not a plain SVG.
 */
function mankai_admin_portal_settings_integration_mark_url( $file ) {
	$file = (string) $file;
	if ( ! preg_match( '/^[a-z0-9_-]+\.svg$/', $file ) ) {
		return '';
	}
	$base = defined( 'MANKAI_PORTAL_URL' ) ? trailingslashit( MANKAI_PORTAL_URL ) : plugins_url( '/', defined( 'MANKAI_PORTAL_FILE' ) ? MANKAI_PORTAL_FILE : __FILE__ );
	return $base . 'assets/img/integrations/' . $file;
}


/**
 * Integrations page: one grid, a card per service. The processors come first (one "pick one" group), then
 * calendar sync, then the cards other features add (email, website analytics). The panels follow the grid.
 *
 * @return void
 */
function mankai_admin_portal_settings_render_integrations() {
	mankai_settings_print( mankai_admin_portal_settings_integrations_nodes() );
}

/**
 * Print a link card (mankai_admin_portal_settings_integration_link_card_node()): what a callback still on the old
 * mankai_admin_portal_settings_integrations_cards action calls.
 *
 * @param array<string,mixed> $card See mankai_admin_portal_settings_integration_link_card_node().
 * @return void
 */
function mankai_admin_portal_settings_integration_link_card( array $card ) {
	mankai_settings_print( array( mankai_admin_portal_settings_integration_link_card_node( $card ) ) );
}

/**
 * A card for an add-on set up somewhere else (another plugin's own screens): the same card, with a link instead
 * of a panel. No data-cps-int-card: settings.js would mark it "not set up" (no key field).
 *
 * @param array<string,mixed> $card mark (image URL or ''), kind, name, tagline, status, on,
 *                                  button (label, url, and aria when the label is short).
 * @return array<string,mixed> The card as a node.
 */
function mankai_admin_portal_settings_integration_link_card_node( array $card ) {
	$button = is_array( $card['button'] ?? null ) ? $card['button'] : array();
	$aria   = (string) ( $button['aria'] ?? '' );
	$foot   = array( mankai_settings_n_el( 'span', array( 'class' => 'cps-intg__status' ), array( (string) $card['status'] ) ) );
	if ( '' !== (string) ( $button['url'] ?? '' ) ) {
		$foot[] = mankai_settings_n_el(
			'a',
			array(
				'class'      => 'crm-btn crm-btn--secondary crm-btn--sm cps-intg__edit',
				'href'       => esc_url_raw( (string) $button['url'] ),
				'aria-label' => '' !== $aria ? $aria : null,
			),
			array( (string) ( $button['label'] ?? '' ) )
		);
	}
	return mankai_settings_n_el(
		'div',
		array( 'class' => 'cps-intg cps-intg--standalone' . ( ! empty( $card['on'] ) ? ' is-connected' : '' ) ),
		array(
			mankai_settings_n_el(
				'div',
				array( 'class' => 'cps-intg__main' ),
				array(
					mankai_settings_n_el( 'span', array( 'class' => 'cps-intg__top' ), array( mankai_admin_portal_settings_integration_mark_node( (string) ( $card['mark'] ?? '' ), (string) $card['name'] ) ) ),
					mankai_admin_portal_settings_integration_card_text_node( (string) ( $card['kind'] ?? '' ), (string) $card['name'], (string) $card['tagline'] ),
				)
			),
			mankai_settings_n_el( 'div', array( 'class' => 'cps-intg__foot' ), $foot ),
		)
	);
}

/**
 * The form behind "Create a new link", printed after the settings form.
 *
 * @return void
 */
function mankai_admin_portal_settings_render_calendar_regen_form() {
	$form = mankai_admin_portal_settings_calendar_regen_form_data();
	if ( null === $form ) {
		return;
	}
	echo '<form method="post" action="' . esc_url( $form['url'] ) . '" id="cps-cal-ics-regen-form" hidden data-cp-confirm="' . esc_attr( $form['confirm'] ) . '" data-cp-confirm-title="' . esc_attr( $form['title'] ) . '" data-cp-confirm-ok="' . esc_attr( $form['ok'] ) . '">';
	wp_nonce_field( 'mankai_cal_regenerate_ics_token', 'cp_cal_regenerate_ics_token_nonce' );
	echo '<input type="hidden" name="action" value="' . esc_attr( $form['action'] ) . '" />';
	echo '<input type="hidden" name="cp_cal_return_url" value="' . esc_attr( $form['return'] ) . '" />';
	echo '</form>';
}
