<?php
/**
 * Where a print shop stands, for the studio: whether clients can order from it, and if not, why.
 * One reader for the Products list's tabs and its cards (list-view.php). It follows
 * mankai_portal_print_offered_shops() (shops.php) rule for rule, so a shop is Active exactly when the
 * client's print chooser offers it.
 *
 * States ('key'), the list tab they fall in ('group'), their pill and why:
 *   off       inactive  Inactive         Switched off in the editor.
 *   no_sizes  setup     Needs sizes      Switched on, but no size is on with a price.
 *   currency  setup     Re-enter prices  Its prices aren't in the site's currency any more.
 *   active    active    Active           Clients can order from it.
 * Each pill wears its tab's tone: amber for setup, green for active, grey for inactive.
 *
 * Loaded from list-view.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The list tabs in workflow order, with the status-pill tone each one's count and cards wear.
 *
 * @return array<string,array{label: string, tone: string}>
 */
function mankai_portal_print_shop_staff_state_groups() {
	return array(
		'setup'    => array(
			'label' => __( 'Needs setup', 'mankai-crm' ),
			'tone'  => 'warning',
		),
		'active'   => array(
			'label' => __( 'Active', 'mankai-crm' ),
			'tone'  => 'success',
		),
		'inactive' => array(
			'label' => __( 'Inactive', 'mankai-crm' ),
			'tone'  => 'neutral',
		),
	);
}

/**
 * One state record; the tone comes from its tab.
 *
 * @param string $key   State key.
 * @param string $group List tab.
 * @param string $label Pill text.
 * @param string $next  Why, and what to do (the pill's tooltip).
 * @return array{key: string, group: string, label: string, tone: string, next: string}
 */
function mankai_portal_print_shop_staff_state_make( $key, $group, $label, $next ) {
	$groups = mankai_portal_print_shop_staff_state_groups();
	return array(
		'key'   => $key,
		'group' => $group,
		'label' => $label,
		'tone'  => $groups[ $group ]['tone'],
		'next'  => $next,
	);
}

/**
 * A shop's state for the studio.
 *
 * @param array<string,mixed> $shop A print shop from mankai_portal_print_shops().
 * @return array{key: string, group: string, label: string, tone: string, next: string}
 */
function mankai_portal_print_shop_staff_state( array $shop ) {
	if ( ! mankai_portal_print_shop_is_enabled( $shop ) ) {
		return mankai_portal_print_shop_staff_state_make( 'off', 'inactive', __( 'Inactive', 'mankai-crm' ), __( 'Switched off, so clients don’t see it.', 'mankai-crm' ) );
	}
	if ( ! mankai_portal_print_shop_offered_sizes( $shop ) ) {
		return mankai_portal_print_shop_staff_state_make( 'no_sizes', 'setup', __( 'Needs sizes', 'mankai-crm' ), __( 'No size is on with a price, so clients don’t see it yet.', 'mankai-crm' ) );
	}
	if ( ! mankai_portal_print_shop_currency_ok( $shop ) ) {
		$next = sprintf(
			/* translators: %s: the site's currency code, like USD */
			__( 'Its prices aren’t in %s, the site’s currency, so clients don’t see it until you re-enter them.', 'mankai-crm' ),
			mankai_portal_print_catalog_entry_currency()
		);
		return mankai_portal_print_shop_staff_state_make( 'currency', 'setup', __( 'Re-enter prices', 'mankai-crm' ), $next );
	}
	return mankai_portal_print_shop_staff_state_make( 'active', 'active', __( 'Active', 'mankai-crm' ), __( 'Clients can order from it.', 'mankai-crm' ) );
}

/**
 * Every shop that has an id, with its state, and how many shops each tab holds.
 *
 * @param array<int,mixed> $shops From mankai_portal_print_shops().
 * @return array{items: array<int,array{shop: array<string,mixed>, state: array<string,string>}>, counts: array<string,int>}
 */
function mankai_portal_print_shops_staff_states( array $shops ) {
	$items  = array();
	$counts = array();
	foreach ( $shops as $shop ) {
		if ( ! is_array( $shop ) || '' === (string) ( $shop['id'] ?? '' ) ) {
			continue;
		}
		$state                     = mankai_portal_print_shop_staff_state( $shop );
		$items[]                   = array(
			'shop'  => $shop,
			'state' => $state,
		);
		$counts[ $state['group'] ] = ( $counts[ $state['group'] ] ?? 0 ) + 1;
	}
	return array(
		'items'  => $items,
		'counts' => $counts,
	);
}
