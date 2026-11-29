<?php
/**
 * The add-on kit: the site's copies of static files (docs/api/kit.md). Mankai no longer keeps copies of any code in
 * the uploads folder (since 1.2.1): every stylesheet and script loads from its own plugin's folder. These functions
 * stay so an add-on written for an earlier version keeps working: the copies are never ready, so an add-on loads its
 * files from its own folder.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether an add-on may write and serve its own copies: never, since 1.2.1.
 *
 * @return bool Always false.
 */
function mankai_api_mirror_ready() {
	return false;
}

/**
 * Where the copies would live: nowhere, since 1.2.1.
 *
 * @return array{dir?:string,url?:string} Always empty.
 */
function mankai_api_mirror_base() {
	return array();
}

/**
 * The folder, under the base, of this version of Mankai's copies: none, since 1.2.1.
 *
 * @return string Always ''.
 */
function mankai_api_mirror_key() {
	return '';
}

/**
 * A stylesheet as it would be made ready for its copy: returned as it is, since 1.2.1.
 *
 * @param string $css      The stylesheet.
 * @param string $dir_url  The address of the stylesheet's own folder, ending in a slash.
 * @return string
 */
function mankai_api_mirror_css( $css, $dir_url ) {
	unset( $dir_url );
	return (string) $css;
}

/**
 * Write a copy: never written, since 1.2.1.
 *
 * @param string $target  Its full path.
 * @param string $content Its content.
 * @return bool Always false.
 */
function mankai_api_mirror_put( $target, $content ) {
	unset( $target, $content );
	return false;
}
