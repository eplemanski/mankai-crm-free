<?php
/**
 * This request's cached copy of an option.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Forgets this request's cached copy of an option, so the next get_option() reads the stored value.
 *
 * A request that holds a lock for an option it will read and save back must call this right after taking the lock:
 * without a persistent object cache, get_option() returns the copy cached earlier in the request (by the code that
 * ran before the lock was taken), and saving a change made to that copy writes over what a concurrent request saved
 * in between. It also clears a "no such option" note and an autoloaded copy, which would be served the same way.
 *
 * @param string $name Option name.
 * @return void
 */
function mankai_portal_option_cache_forget( $name ) {
	$name = (string) $name;
	if ( '' === $name || ! function_exists( 'wp_cache_delete' ) ) {
		return;
	}
	wp_cache_delete( $name, 'options' );
	foreach ( array( 'notoptions', 'alloptions' ) as $group_key ) {
		$cached = wp_cache_get( $group_key, 'options' );
		if ( is_array( $cached ) && isset( $cached[ $name ] ) ) {
			unset( $cached[ $name ] );
			wp_cache_set( $group_key, $cached, 'options' );
		}
	}
}
