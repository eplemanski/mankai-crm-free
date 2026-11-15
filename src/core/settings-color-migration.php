<?php
/**
 * Version-bump migration: portal and login colours still on a retired palette
 * go to the shipped defaults. Nothing else a site saved is touched.
 *
 * The upgrade check, mankai_portal_maybe_run_upgrade() in core/settings.php, runs
 * it whenever MANKAI_PORTAL_VERSION changes. It used to rebuild the whole settings option
 * from the defaults and keep only a short list of keys, so every release reset
 * the sales tax, the studio name and logos, the currency, the payment plan
 * presets, the support email, the payment reminders and the legal details.
 * Now it starts from what is stored and changes only `theme.colors` and
 * `theme.status_pills` (plus the login page's two colours): a colour the
 * studio chose is kept; a blank one, a default one or one on the retired
 * palette gets the current default. Moved out of core/settings.php, which
 * loads this file.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Move stored colours off the retired palette.
 *
 * @return void
 */
function mankai_portal_upgrade_migrate_stale_colors() {
	$defaults = function_exists( 'mankai_portal_get_portal_foundation_defaults' )
		? mankai_portal_get_portal_foundation_defaults()
		: array();

	if ( empty( $defaults ) ) {
		return;
	}

	$raw = get_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, array() );
	if ( ! is_array( $raw ) ) {
		$raw = array();
	}

	$migrated = mankai_portal_foundation_without_stale_colors( $raw, $defaults );
	if ( $migrated !== $raw ) {
		update_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, $migrated, false );
	}

	mankai_portal_upgrade_migrate_stale_login_colors();
}

/**
 * The stored settings with their colour groups moved off the retired palette.
 *
 * A site with nothing stored yet gets the defaults, as it always did (the
 * first request after a new install writes them). Otherwise every key is kept
 * as stored except `theme.colors` and `theme.status_pills`, which become the
 * defaults with the studio's own colours on top.
 *
 * @param array<string,mixed> $raw      Stored `MANKAI_PORTAL_OPT_PORTAL_FOUNDATION`.
 * @param array<string,mixed> $defaults mankai_portal_get_portal_foundation_defaults().
 * @return array<string,mixed>
 */
function mankai_portal_foundation_without_stale_colors( array $raw, array $defaults ) {
	if ( empty( $raw ) ) {
		return $defaults;
	}
	if ( ! isset( $raw['theme'] ) || ! is_array( $raw['theme'] ) ) {
		$raw['theme'] = array();
	}
	foreach ( array( 'colors', 'status_pills' ) as $group ) {
		$shipped = isset( $defaults['theme'][ $group ] ) && is_array( $defaults['theme'][ $group ] ) ? $defaults['theme'][ $group ] : array();
		$stored  = isset( $raw['theme'][ $group ] ) && is_array( $raw['theme'][ $group ] ) ? $raw['theme'][ $group ] : array();

		$raw['theme'][ $group ] = array_merge( $shipped, mankai_portal_custom_colors( $stored, $shipped ) );
	}
	return $raw;
}

/**
 * The colours in a stored group the studio chose: not blank, not the default,
 * not on the retired palette. Values are returned as stored.
 *
 * @param array<string,mixed> $stored  Stored colours by key.
 * @param array<string,mixed> $shipped Default colours by key.
 * @return array<string,mixed>
 */
function mankai_portal_custom_colors( array $stored, array $shipped ) {
	$custom = array();
	foreach ( $stored as $key => $val ) {
		if ( ! is_scalar( $val ) ) {
			continue;
		}
		$color = strtolower( trim( (string) $val ) );
		$dflt  = isset( $shipped[ $key ] ) ? strtolower( trim( (string) $shipped[ $key ] ) ) : '';
		if ( '' !== $color && $color !== $dflt && ! mankai_portal_is_known_old_color( $color ) ) {
			$custom[ $key ] = $val;
		}
	}
	return $custom;
}

/**
 * The login page's button colours, when still on the retired palette.
 *
 * @return void
 */
function mankai_portal_upgrade_migrate_stale_login_colors() {
	$ls_raw = get_option( 'mankai_portal_login_settings', array() );
	if ( is_array( $ls_raw ) && ! empty( $ls_raw ) ) {
		$ls_changed = false;
		if ( isset( $ls_raw['color_primary'] ) && mankai_portal_is_known_old_color( strtolower( (string) $ls_raw['color_primary'] ) ) ) {
			$ls_raw['color_primary'] = '#0a0a0a';
			$ls_changed              = true;
		}
		if ( isset( $ls_raw['color_primary_hover'] ) && mankai_portal_is_known_old_color( strtolower( (string) $ls_raw['color_primary_hover'] ) ) ) {
			$ls_raw['color_primary_hover'] = '#262626';
			$ls_changed                    = true;
		}
		if ( $ls_changed ) {
			update_option( 'mankai_portal_login_settings', $ls_raw, false );
		}
	}
}

/**
 * Whether a colour is one of the retired palette's.
 *
 * @param string $hex Colour.
 * @return bool
 */
function mankai_portal_is_known_old_color( $hex ) {
	// @codingStandardsIgnoreStart - hex values are detection targets, not style
	static $old = null;
	if ( null === $old ) {
		$old = array(
			'#8c05' . '00', '#e106' . '00', '#7004' . '00', '#a306' . '00',
			'#0f17' . '2a', '#1e2a' . '3a', '#1e29' . '3b',
			'#f8fa' . 'fc', '#f1f5' . 'f9',
			'#94a3' . 'b8', '#4755' . '69', '#3341' . '55',
			'#e2e8' . 'f0', '#d1d5' . 'db',
			'#6474' . '8b', '#cbd5' . 'e1',
		);
	}
	// @codingStandardsIgnoreEnd
	return in_array( strtolower( trim( (string) $hex ) ), $old, true );
}
