<?php
/**
 * The font families the login page can draw, and which of them are installed.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every font family the login picker can offer, whether or not its files are installed.
 *
 * Kept local rather than reusing mankai_website_appearance_font_catalog() — the
 * login screen (wp-login.php) is a minimal bootstrap context that may not
 * have the widget kit loaded, and this is small, stable data, not logic.
 * Same 9 families/bundles as the kit (assets/fonts/<slug>/ +
 * assets/css/foundation/fonts-<slug>.css) — no fonts.googleapis.com request.
 *
 * @return array<string,string> Display name => slug.
 */
function mankai_portal_login_font_catalog() {
	return array(
		'Montserrat'         => 'montserrat',
		'Jost'               => 'jost',
		'Source Sans 3'      => 'source-sans-3',
		'Cormorant Garamond' => 'cormorant-garamond',
		'Fraunces'           => 'fraunces',
		'Oswald'             => 'oswald',
		'Syne'               => 'syne',
		'DM Sans'            => 'dm-sans',
		'Manrope'            => 'manrope',
	);
}

/**
 * Self-hosted stylesheet slug for each font the login picker offers: the catalog's families whose files are
 * installed (a build may leave a family out, see src/shared/installed-fonts.php). A choice saved for a family
 * that is not installed stays saved; the page draws Montserrat meanwhile (mankai_portal_login_chosen_fonts()).
 *
 * @return array<string,string> Display name => slug.
 */
function mankai_portal_login_font_slugs() {
	return mankai_portal_installed_font_slugs( mankai_portal_login_font_catalog() );
}
