<?php
/**
 * Builder exposure: when offerings and portfolio become builder-facing data.
 *
 * D15 (2026-09-16). D14 stands and is not reopened — Mankai never renders an
 * offering or portfolio single on a host theme. What D15 adds is permission for
 * somebody else to: when a page builder that can template a custom post type is
 * present (Elementor Pro, Bricks, JetEngine, a theme shipping its own single,
 * or the studio's own "Enable for my page builder" switch), both types register
 * public with `show_in_nav_menus` on, the D14 301s stand down, and the builder
 * owns the layout. With no consumer, registration is today's D14 values byte
 * for byte.
 *
 * Legacy theme mode (`mankai_website_legacy_theme_mode()`) is NOT a consumer, never
 * reads this gate, and keeps its own branch first everywhere it already
 * branches. It is the quiet compatibility path and is never named in UI.
 *
 * Loaded immediately before `features/website/post-types.php`: the visibility
 * args call `mankai_website_builder_exposure_enabled()` at `init` priority 11.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option name holding a **silent developer override**.
 *
 * Values `auto` (default) / `on` / `off`. Autoload no.
 *
 * 2026-09-16: nothing in the UI reads or writes this any more. The "Enable for
 * my page builder" switch and its `admin_post` handler are gone — exposure is
 * detected, never chosen, and `auto` is the only path a studio can reach. The
 * option is read-only from the product's point of view and exists so a
 * developer can pin a site while debugging:
 *
 *     wp option update mankai_website_builder_exposure on --autoload=no
 *
 * Anything that writes it must still run the raw value through
 * `mankai_website_builder_exposure_sanitize()`.
 */
if ( ! defined( 'MANKAI_WEBSITE_BUILDER_EXPOSURE_OPTION' ) ) {
	define( 'MANKAI_WEBSITE_BUILDER_EXPOSURE_OPTION', 'mankai_website_builder_exposure' );
}

/**
 * Coerce any raw input to one of the three stored values.
 *
 * Anything unrecognised is `auto` — the safe default, because `auto` is the
 * only value that can change its mind when a builder appears or leaves.
 *
 * @param mixed $raw Raw request/option value.
 * @return string `auto`, `on` or `off`.
 */
function mankai_website_builder_exposure_sanitize( $raw ) {
	if ( is_bool( $raw ) ) {
		return $raw ? 'on' : 'off';
	}
	$raw = is_scalar( $raw ) ? strtolower( trim( (string) $raw ) ) : '';

	if ( in_array( $raw, array( 'on', '1', 'yes', 'true', 'enabled' ), true ) ) {
		return 'on';
	}
	if ( in_array( $raw, array( 'off', '0', 'no', 'false', 'disabled' ), true ) ) {
		return 'off';
	}
	return 'auto';
}

/**
 * The stored exposure setting.
 *
 * @return string `auto`, `on` or `off`.
 */
function mankai_website_builder_exposure_setting() {
	if ( ! function_exists( 'get_option' ) ) {
		return 'auto';
	}
	return mankai_website_builder_exposure_sanitize( get_option( MANKAI_WEBSITE_BUILDER_EXPOSURE_OPTION, 'auto' ) );
}

/**
 * Is builder detection safe to freeze for the rest of the request?
 *
 * A builder's classes are not all in place until its own plugin has loaded —
 * Elementor Pro requires `plugin.php` on `plugins_loaded`, and its Theme
 * Builder module only exists after `elementor/init`. Anything that asks before
 * that would pin a **false negative** for the whole request, and the CPT args,
 * the nav badge and the screen banner would then disagree with reality.
 *
 * A positive answer is always safe to keep: a builder that has been detected
 * never un-detects inside one request. A negative answer is only safe once
 * `wp_loaded` has fired, which is after every plugin has booted and after the
 * `init` pass the CPTs register on. Until then the detectors simply re-run —
 * they are `defined()` / `class_exists()` / `locate_template()` and cheap.
 *
 * @return bool True when a negative answer may be memoised.
 */
function mankai_website_builder_detection_is_settled() {
	if ( ! function_exists( 'did_action' ) ) {
		return true;
	}
	return (bool) did_action( 'wp_loaded' );
}

/**
 * Page builders on this install that can template a custom post type.
 *
 * Ordered: the first entry is the one UI copy should name. Every check is
 * `defined()` / `class_exists()` / `locate_template()`, so this is safe at
 * `init` priority 11 — the hook the CPTs register on. Memoised per request,
 * but only once the answer can be trusted — see
 * {@see mankai_website_builder_detection_is_settled()}.
 * `mankai_website_builder_exposure_reset()` clears it.
 *
 * Legacy theme mode short-circuits to an empty list: the companion theme is
 * never a consumer and is never named anywhere.
 *
 * @return array<int,string> Consumer ids, empty when none.
 */
function mankai_website_builder_consumers() {
	if ( isset( $GLOBALS['mankai_website_builder_consumer_cache'] ) && is_array( $GLOBALS['mankai_website_builder_consumer_cache'] ) ) {
		return $GLOBALS['mankai_website_builder_consumer_cache'];
	}

	$consumers = array();

	if ( function_exists( 'mankai_website_legacy_theme_mode' ) && mankai_website_legacy_theme_mode() ) {
		if ( mankai_website_builder_detection_is_settled() ) {
			$GLOBALS['mankai_website_builder_consumer_cache'] = $consumers;
		}
		return $consumers;
	}

	// Verified end to end. Both checks: the constant alone is set by the free
	// plugin's loader in some builds, the Theme Builder module is what matters.
	if ( defined( 'ELEMENTOR_PRO_VERSION' ) && class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ) {
		$consumers[] = 'elementor-pro';
	}
	// Detection only — see §4 of the plan. No Bricks integration ships yet.
	if ( defined( 'BRICKS_VERSION' ) ) {
		$consumers[] = 'bricks';
	}
	// Detection only — see §4 of the plan. No JetEngine integration ships yet.
	if ( defined( 'JET_ENGINE_VERSION' ) ) {
		$consumers[] = 'jetengine';
	}
	if ( function_exists( 'locate_template' ) ) {
		$found = locate_template( array( 'single-mankai_session.php', 'single-mankai_portfolio.php' ) );
		if ( '' !== (string) $found ) {
			$consumers[] = 'theme-template';
		}
	}
	if ( 'on' === mankai_website_builder_exposure_setting() ) {
		$consumers[] = 'manual';
	}

	if ( function_exists( 'apply_filters' ) ) {
		$filtered = apply_filters( 'mankai_website_builder_consumers', $consumers );
		if ( is_array( $filtered ) ) {
			$consumers = array_values( array_unique( array_map( 'strval', $filtered ) ) );
		}
	}

	// Never freeze "no builder here" before every plugin has booted.
	if ( ! empty( $consumers ) || mankai_website_builder_detection_is_settled() ) {
		$GLOBALS['mankai_website_builder_consumer_cache'] = $consumers;
	}
	return $consumers;
}

/**
 * Human name for a consumer id, for UI copy that names the builder.
 *
 * Empty for `theme-template` and `manual` on purpose: neither has a name we may
 * print, and the companion theme is never named. Callers walk
 * `mankai_website_builder_consumers()` and take the first non-empty label, falling
 * back to "your page builder".
 *
 * @param string $id Consumer id.
 * @return string Product name, or '' when there is nothing printable.
 */
function mankai_website_builder_consumer_label( $id ) {
	switch ( (string) $id ) {
		case 'elementor-pro':
			return 'Elementor Pro';
		case 'bricks':
			return 'Bricks';
		case 'jetengine':
			return 'JetEngine';
	}
	return '';
}

/**
 * The one gate: are offerings and portfolio exposed as builder-facing data?
 *
 * `on` / `off` are the studio's explicit answer. `auto` follows detection.
 * Filterable through `mankai_website_builder_exposure_enabled` and memoised per
 * request, because registration, the redirect stand-down and every MkPortal
 * surface must agree within one request.
 *
 * @return bool
 */
function mankai_website_builder_exposure_enabled() {
	if ( isset( $GLOBALS['mankai_website_builder_exposure_cache'] ) ) {
		return (bool) $GLOBALS['mankai_website_builder_exposure_cache'];
	}

	$setting = mankai_website_builder_exposure_setting();
	if ( 'on' === $setting ) {
		$enabled = true;
	} elseif ( 'off' === $setting ) {
		$enabled = false;
	} else {
		$enabled = ! empty( mankai_website_builder_consumers() );
	}

	if ( function_exists( 'apply_filters' ) ) {
		$enabled = (bool) apply_filters( 'mankai_website_builder_exposure_enabled', $enabled );
	}

	// Same rule as the consumer list: a false answer taken before `wp_loaded`
	// may simply be too early, so it is recomputed rather than pinned.
	if ( $enabled || mankai_website_builder_detection_is_settled() ) {
		$GLOBALS['mankai_website_builder_exposure_cache'] = $enabled;
	}
	return $enabled;
}

/**
 * How much of a MkPortal Website section this install may show.
 *
 * `full` — the editors. `needs_builder` — the explainer plus a "Needs a page
 * builder" badge. Legacy theme mode is always `full` and never sees a badge.
 *
 * @param string $type `mankai_session` or `mankai_portfolio`. Accepted so call
 *                     sites read straight and the two can diverge later.
 * @return string `full` or `needs_builder`.
 */
function mankai_website_builder_section_state( $type = '' ) {
	$type = (string) $type;

	if ( function_exists( 'mankai_website_legacy_theme_mode' ) && mankai_website_legacy_theme_mode() ) {
		return 'full';
	}

	$state = mankai_website_builder_exposure_enabled() ? 'full' : 'needs_builder';

	if ( function_exists( 'apply_filters' ) ) {
		$state = (string) apply_filters( 'mankai_website_builder_section_state', $state, $type );
	}
	return ( 'full' === $state ) ? 'full' : 'needs_builder';
}

/**
 * Drop the per-request memo.
 *
 * Saving the setting changes the answer mid-request, and the nav, the editors
 * and the rewrite latch are all built after that. Tests use it too.
 *
 * @return void
 */
function mankai_website_builder_exposure_reset() {
	unset(
		$GLOBALS['mankai_website_builder_consumer_cache'],
		$GLOBALS['mankai_website_builder_exposure_cache']
	);
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'update_option_' . MANKAI_WEBSITE_BUILDER_EXPOSURE_OPTION, 'mankai_website_builder_exposure_reset' );
	add_action( 'add_option_' . MANKAI_WEBSITE_BUILDER_EXPOSURE_OPTION, 'mankai_website_builder_exposure_reset' );
}
