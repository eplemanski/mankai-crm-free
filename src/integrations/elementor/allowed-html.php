<?php
/**
 * What the Elementor widgets and dynamic tags may print, and the one function that prints a renderer's markup.
 *
 * The renderers under src/website/render/ and the package cards build their own markup and escape every
 * value they put in it. The widgets print that markup through wp_kses() with the plugin's shared list
 * (src/shared/ui-markup.php), so what reaches the page is limited to the tags and attributes the renderers use.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/shared/ui-markup.php';

/**
 * The tags and attributes the widgets' markup uses: the shared base, which holds every tag the renderers write.
 *
 * @return array<string,array<string,bool>>
 */
function mankai_elementor_allowed_html() {
	return mankai_portal_ui_markup_base_html();
}

/**
 * Prints a renderer's markup through the list above, with the shared inline style properties.
 *
 * @param string $html Markup a Mankai renderer built (every value in it already escaped).
 * @return void
 */
function mankai_elementor_print_html( $html ) {
	mankai_portal_print_ui_markup( $html, mankai_elementor_allowed_html() );
}
