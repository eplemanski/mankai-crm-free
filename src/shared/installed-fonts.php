<?php
/**
 * Which of the bundled font families are actually installed.
 *
 * Every family a picker offers has a folder under assets/fonts/<slug>/ and a stylesheet,
 * assets/css/foundation/fonts-<slug>.css, whose @font-face rules name the files in that folder. A build can
 * leave a folder out (the zip uploaded to WordPress.org leaves three families out to stay under its size
 * limit; see build/build-zip.ps1, -Submission). A family counts as installed only when its stylesheet is there
 * and every file that stylesheet names is there, so no @font-face rule, stylesheet link or picker choice ever
 * points at a file that is missing (a 404 on a font).
 *
 * The lists that offer or load families (the website kit's and the login page's) go through here. A family
 * a studio chose earlier stays saved untouched while its files are absent: the page draws the default
 * family instead, and the choice is used again by itself the day a later version ships the files.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a bundled family's stylesheet and every font file it names are present.
 *
 * Read once per request per family.
 *
 * @param string $slug Family slug (the folder name under assets/fonts/).
 * @return bool
 */
function mankai_portal_font_installed( $slug ) {
	static $memo = array();
	$slug        = (string) $slug;
	if ( isset( $memo[ $slug ] ) ) {
		return $memo[ $slug ];
	}
	$memo[ $slug ] = false;
	if ( ! preg_match( '/^[a-z0-9-]+$/', $slug ) || ! defined( 'MANKAI_PORTAL_DIR' ) ) {
		return false;
	}
	$base  = trailingslashit( MANKAI_PORTAL_DIR );
	$sheet = $base . 'assets/css/foundation/fonts-' . $slug . '.css';
	if ( ! is_readable( $sheet ) || ! is_dir( $base . 'assets/fonts/' . $slug ) ) {
		return false;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local stylesheet of this plugin.
	$css = (string) file_get_contents( $sheet );
	if ( ! preg_match_all( '#url\(\s*[\'"]?\.\./\.\./fonts/([^\'")]+)[\'"]?\s*\)#', $css, $m ) ) {
		return false;
	}
	foreach ( $m[1] as $file ) {
		if ( ! is_file( $base . 'assets/fonts/' . $file ) ) {
			return false;
		}
	}
	$memo[ $slug ] = true;
	return true;
}

/**
 * The part of a family list whose files are installed.
 *
 * @param array<string,string> $catalog Display name => slug, every family the plugin knows.
 * @return array<string,string> The same pairs, without the families that are not installed.
 */
function mankai_portal_installed_font_slugs( array $catalog ) {
	return array_filter( $catalog, 'mankai_portal_font_installed' );
}

/**
 * The family to draw for a stored choice: the choice itself, or Montserrat while its files are absent.
 *
 * A name outside the catalog comes back unchanged (it never had a bundle). Nothing here changes what is
 * saved: the choice stays in the database and is drawn again when its files are back.
 *
 * @param string               $family  Stored family name.
 * @param array<string,string> $catalog Display name => slug, every family the plugin knows.
 * @return string
 */
function mankai_portal_font_family_to_draw( $family, array $catalog ) {
	$family = (string) $family;
	if ( isset( $catalog[ $family ] ) && ! mankai_portal_font_installed( $catalog[ $family ] ) ) {
		return 'Montserrat';
	}
	return $family;
}
