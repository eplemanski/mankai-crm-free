<?php
/**
 * Today dashboard work KPIs / next-up from module dimmers.
 *
 * Session counts stay labeled as sessions.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether Today should surface Sessions.
 *
 * @param array{sessions?:bool}|null $mods Optional override for tests.
 * @return array{sessions:bool}
 */
function mankai_dashboard_work_modules( $mods = null ) {
	if ( ! is_array( $mods ) ) {
		if ( function_exists( 'mankai_portal_module_enabled' ) ) {
			$mods = array( 'sessions' => (bool) mankai_portal_module_enabled( 'sessions' ) );
		} else {
			$mods = array( 'sessions' => true );
		}
	}

	return array( 'sessions' => ! empty( $mods['sessions'] ) );
}

/**
 * How many Coming up rows to show for a selected day.
 *
 * @return int
 */
function mankai_dashboard_coming_up_day_limit() {
	return 3;
}

/**
 * Group Coming up items by civil Y-m-d. Days with no items get an empty list.
 *
 * @param array<int, array<string, mixed>> $items Items with date_ymd.
 * @param array<int, string>               $ymds  Ordered day keys.
 * @return array<string, array<int, array<string, mixed>>>
 */
function mankai_dashboard_group_coming_up_by_day( array $items, array $ymds ) {
	$by = array();
	foreach ( $ymds as $ymd ) {
		$ymd = (string) $ymd;
		if ( '' === $ymd ) {
			continue;
		}
		$by[ $ymd ] = array();
	}
	foreach ( $items as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$ymd = (string) ( $item['date_ymd'] ?? '' );
		if ( '' === $ymd || ! isset( $by[ $ymd ] ) ) {
			continue;
		}
		$by[ $ymd ][] = $item;
	}
	return $by;
}

/**
 * First day that has sessions, otherwise today.
 *
 * @param array<string, array<int, mixed>> $by_day Grouped items.
 * @param string                           $today_ymd Today Y-m-d.
 * @return string
 */
function mankai_dashboard_coming_up_default_day( array $by_day, $today_ymd ) {
	$today_ymd = (string) $today_ymd;
	foreach ( $by_day as $ymd => $day_items ) {
		if ( ! empty( $day_items ) ) {
			return (string) $ymd;
		}
	}
	return $today_ymd;
}

/**
 * Compact caption for a Money bar. Empty when there is no amount.
 *
 * Target is 4 characters including the currency symbol (`$12`, `$1k`, `$33k`).
 * Hundreds of thousands become `$.1m` so they still fit.
 *
 * The bars are a site-wide income/expense aggregate rather than one entity's
 * money, so the figure is denominated in the site default currency. That default
 * is resolved here instead of assumed to be USD: the caption used to hardcode
 * '$', which reads correctly only while the default happens to be USD. A symbol
 * wider than one character (e.g. `CHF`) spends more of the 4-character budget,
 * which is preferable to naming the wrong currency.
 *
 * @param float|int|string $amount   Raw amount in currency units.
 * @param string           $currency ISO code; site default when omitted.
 * @return string
 */
function mankai_dashboard_money_bar_label( $amount, $currency = '' ) {
	$amount = (float) $amount;
	if ( $amount < 1 ) {
		return '';
	}

	// mankai_portal_admin_effective_display_currency() resolves '' to the site
	// default and pins everything to USD while the launch lock is on. Going
	// through it matters: under the lock the supported-currency table holds USD
	// alone, so handing mankai_portal_get_currency_symbol() an unpinned 'GBP' would
	// miss the table and return the bare ISO code as the "symbol".
	$currency = strtoupper( trim( (string) $currency ) );
	if ( function_exists( 'mankai_portal_admin_effective_display_currency' ) ) {
		$currency = (string) mankai_portal_admin_effective_display_currency( $currency );
	} elseif ( '' === $currency ) {
		$currency = function_exists( 'mankai_portal_get_default_currency' )
			? (string) mankai_portal_get_default_currency()
			: 'USD';
	}
	$symbol = function_exists( 'mankai_portal_get_currency_symbol' )
		? (string) mankai_portal_get_currency_symbol( $currency )
		: '$';
	// Same spacing rule the other compact money captions use, so an alphabetic
	// symbol does not run into the digits. '$' never takes a space, so every
	// USD caption is byte-identical to what this returned before.
	$sym = $symbol . (
		( function_exists( 'mankai_portal_currency_symbol_needs_space' ) && mankai_portal_currency_symbol_needs_space( $symbol ) )
			? ' '
			: ''
	);

	if ( $amount < 1000 ) {
		return $sym . (string) (int) round( $amount );
	}
	if ( $amount < 99500 ) {
		$k = (int) round( $amount / 1000 );
		if ( $k < 1 ) {
			return $sym . '999';
		}
		return $sym . $k . 'k';
	}
	if ( $amount < 950000 ) {
		$tenth = (int) round( $amount / 100000 );
		if ( $tenth < 1 ) {
			return $sym . '99k';
		}
		if ( $tenth > 9 ) {
			return $sym . '1m';
		}
		return $sym . '.' . $tenth . 'm';
	}
	$m = (int) round( $amount / 1000000 );
	if ( $m < 1 ) {
		return $sym . '1m';
	}
	if ( $m > 99 ) {
		return $sym . '99m';
	}
	return $sym . $m . 'm';
}
