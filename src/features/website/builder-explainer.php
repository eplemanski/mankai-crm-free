<?php
/**
 * The builder banner for Website → Session groups and Portfolio.
 *
 * D15 §6.3, revised 2026-09-16. `mankai_website_render_builder_banner( string
 * $type )` prints one full-bleed row flush under the top navigation and above
 * the page-header row. It replaced the full-screen explainer block and the D14
 * "Mankai no longer renders…" notice, which between them pushed the real work
 * off the screen.
 *
 * The banner is **purely informational**: there is no "Enable for my page
 * builder" switch and no `admin_post` handler any more. Exposure is detected,
 * never chosen — `MANKAI_WEBSITE_BUILDER_EXPOSURE_OPTION` survives only as a silent
 * developer override (see `builder-exposure.php`), and `auto` is the only path
 * the UI knows. What the banner does instead is say exactly what to do next:
 * activate Elementor Pro if it is sitting there inactive, or go and get it.
 *
 * Locked hides nothing: the card grid, the Add button and the editors all work,
 * minus the Design button and the preview iframe, which need real exposure. The
 * banner and the nav badge are the whole difference.
 *
 * Nothing here names the companion theme or any host theme by name — that path
 * is quiet, per D15 — and nothing prints an Elementor logo or mark.
 *
 * Listed in src/bootstrap.php after features/website/offerings.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Is a plugin's main file present on disk, whether or not it is active?
 *
 * The banner needs to tell "you own this, switch it on" apart from "you do not
 * have this yet", and those are very different next steps. `get_plugins()` is
 * the canonical answer but lives in an admin include that is not always loaded;
 * a plain file check on the known main file is enough and costs one stat.
 *
 * @param string $file Plugin file relative to the plugins directory.
 * @return bool
 */
function mankai_website_builder_plugin_installed( $file ) {
	$file = ltrim( (string) $file, '/' );

	if ( function_exists( 'get_plugins' ) ) {
		$plugins = get_plugins();
		if ( is_array( $plugins ) && isset( $plugins[ $file ] ) ) {
			return true;
		}
	}
	if ( ! defined( 'WP_PLUGIN_DIR' ) ) {
		return false;
	}
	return file_exists( WP_PLUGIN_DIR . '/' . $file );
}

/**
 * What the banner should say and offer, resolved once.
 *
 * Four outcomes, in the order a studio actually meets them:
 *
 *   `get`      — Elementor Pro is not on this install at all.
 *   `activate` — it (and possibly Elementor itself) is installed but inactive.
 *   `full`     — a consumer is doing the work; name it, offer Theme Builder
 *                when that consumer is Elementor Pro.
 *   `theme`    — the consumer is the theme's own template, or an override with
 *                no printable name. Nothing to install, nothing to link.
 *
 * @param string $type `mankai_session` or `mankai_portfolio`.
 * @return array{state:string,lead:string,body:string,action_label:string,action_url:string,action_external:bool}
 */
function mankai_website_builder_banner_content( $type ) {
	$is_portfolio = ( 'mankai_portfolio' === (string) $type );
	$consumers    = function_exists( 'mankai_website_builder_consumers' ) ? mankai_website_builder_consumers() : array();
	$locked       = function_exists( 'mankai_website_builder_section_state' )
		? ( 'locked' === mankai_website_builder_section_state( $type ) )
		: false;

	$out = array(
		'state'           => 'full',
		'lead'            => '',
		'body'            => __( 'Content is edited here.', 'mankai-crm' ),
		'action_label'    => '',
		'action_url'      => '',
		'action_external' => false,
	);

	// ---------------------------------------------------------- exposed.
	if ( ! $locked ) {
		$named = '';
		if ( function_exists( 'mankai_website_builder_consumer_label' ) ) {
			foreach ( $consumers as $consumer ) {
				$label = mankai_website_builder_consumer_label( $consumer );
				if ( '' !== $label ) {
					$named = $label;
					break;
				}
			}
		}

		if ( '' === $named ) {
			// The theme's own template, or a silent override. No product to
			// name, nothing to install, no button.
			$out['state'] = 'theme';
			$out['lead']  = $is_portfolio
				? __( 'Portfolio pages are designed by your theme.', 'mankai-crm' )
				: __( 'Session group pages are designed by your theme.', 'mankai-crm' );
			return $out;
		}

		$out['lead'] = $is_portfolio
			? sprintf(
				/* translators: %s: the page builder's product name, e.g. "Elementor Pro". */
				__( 'Portfolio pages are designed in %s.', 'mankai-crm' ),
				$named
			)
			: sprintf(
				/* translators: %s: the page builder's product name, e.g. "Elementor Pro". */
				__( 'Session group pages are designed in %s.', 'mankai-crm' ),
				$named
			);

		if ( in_array( 'elementor-pro', $consumers, true ) ) {
			$out['action_label'] = __( 'Open Theme Builder', 'mankai-crm' );
			$out['action_url']   = admin_url( 'edit.php?post_type=elementor_library' ) . '&tabs_group=theme';
		}
		return $out;
	}

	// ----------------------------------------------------------- locked.
	$pro_installed = mankai_website_builder_plugin_installed( 'elementor-pro/elementor-pro.php' );
	$free_active   = defined( 'ELEMENTOR_VERSION' );

	if ( ! $pro_installed ) {
		$out['state']           = 'get';
		$out['lead']            = __( 'Elementor Pro is needed to design these pages.', 'mankai-crm' );
		$out['body']            = __( 'Content is edited here; the page layout needs Elementor Pro.', 'mankai-crm' );
		$out['action_label']    = __( 'Get Elementor Pro', 'mankai-crm' );
		$out['action_url']      = 'https://elementor.com/pro/';
		$out['action_external'] = true;
		return $out;
	}

	$out['state'] = 'activate';
	$out['lead']  = $free_active
		? __( 'Elementor Pro is needed to design these pages.', 'mankai-crm' )
		: __( 'Elementor and Elementor Pro are needed to design these pages.', 'mankai-crm' );
	$out['body']  = $free_active
		? __( "It's installed but not active.", 'mankai-crm' )
		: __( "They're installed but not active.", 'mankai-crm' );

	$out['action_label'] = __( 'Activate it in Plugins', 'mankai-crm' );
	$out['action_url']   = admin_url( 'plugins.php?s=elementor+pro&plugin_status=all' );
	return $out;
}
