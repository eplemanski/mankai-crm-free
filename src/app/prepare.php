<?php
/**
 * What the browser fetches in the background once the first screen is usable, so no click after that waits on a
 * download (CONTRACT.md section 3, "Getting ready"): every screen chunk that is on, the chunks they share, every
 * screen's stylesheets, and last a small file only that step fetches, which tells the next page load of the same
 * browser that all of it is in the browser's HTTP cache (assets/js/src/app/shell/prepare.js).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `window.mankaiApp.prepare`.
 *
 * @param array<string,array<string,mixed>> $screens The screens printed for the browser (mankai_app_browser_screens()).
 * @return array{ready?:string,files?:string[]} Nothing when the build has no ready file (the step is then skipped).
 */
function mankai_app_prepare_data( array $screens ) {
	$manifest = mankai_app_manifest();
	if ( '' === $manifest['ready'] ) {
		return array();
	}
	$files = array();
	foreach ( $manifest['chunks'] as $rel ) {
		$files[] = mankai_app_dist_url() . $rel;
	}
	foreach ( $screens as $screen ) {
		$files[] = (string) $screen['chunk'];
		foreach ( (array) $screen['css'] as $css ) {
			$files[] = (string) $css;
		}
	}
	return array(
		'ready' => mankai_app_dist_url() . $manifest['ready'],
		'files' => array_values( array_unique( array_filter( $files ) ) ),
	);
}
