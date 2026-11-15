<?php
/**
 * The plugin's public widget kit: loader and asset hooks.
 *
 * What the Elementor widgets, the `/book/` services page and the package cards
 * draw with: studio details, request context, the design kit (tokens, fonts,
 * variants), the widget renderers and the stylesheets and scripts that style
 * them. Nothing here requires Elementor, and nothing here replaces the host
 * theme: a widget carries its own `.mk-scope` and paints nothing outside it.
 *
 * The Elementor widget layer in src/integrations/elementor/ loads after this.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kit files, relative to this folder. Order matters only for the few files
 * that require a sibling at load time.
 *
 * @return array<int,string>
 */
function mankai_website_module_files() {
	return array(
		'context.php',
		'robots.php',
		'identity.php',
		'kit/tokens.php',
		'kit/token-inherit.php',
		'kit/palettes.php',
		'kit/typography.php',
		'kit/buttons.php',
		'kit/edges.php',
		'kit/families.php',
		'kit/appearance.php',
		'kit/settings.php',
		'assets.php',
		'chrome.php',
		'render/helpers.php',
		'render/media.php',
		'kit/cards.php',
		'kit/widgets.php',
		'render/offering-view.php',
		'render/testimonials.php',
		'render/cta.php',
		'render/identity.php',
		'render/forms.php',
		'render/offerings.php',
		'render/portfolio.php',
	);
}

foreach ( mankai_website_module_files() as $mankai_website_module ) {
	require_once __DIR__ . '/' . $mankai_website_module;
}
unset( $mankai_website_module );

add_action( 'wp_enqueue_scripts', 'mankai_website_register_styles', 5 );
add_action( 'wp_enqueue_scripts', 'mankai_website_register_scripts', 5 );
add_action( 'wp_enqueue_scripts', 'mankai_website_enqueue_public_assets', 20 );
add_action( 'wp_enqueue_scripts', 'mankai_website_enqueue_appearance_fonts', 20 );
add_action( 'wp_print_styles', 'mankai_website_dequeue_forbidden_assets', 100 );
add_action( 'wp_head', 'mankai_website_print_css_vars', 8 );
add_action( 'wp_head', 'mankai_website_print_widget_css_vars', 9 );
