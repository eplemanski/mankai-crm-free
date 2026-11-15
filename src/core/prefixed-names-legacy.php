<?php
/**
 * What keeps an older site's outside contracts working after the plugin prefixed its names (src/core/prefixed-names.php):
 * the cookies its visitors' browsers already hold, the shortcode tags already in its pages, and the REST addresses already
 * in emails, installed phone apps and PayPal's dashboard. A new install never had them and registers none of this.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * On an older site, the cookies its visitors' browsers still hold under an old name (a conversation's access, an
 * unlocked gallery, the phone app's mark ...) are read under the new one. They are rewritten under the new name the
 * next time the plugin sets them.
 *
 * @return void
 */
function mankai_portal_prefixed_adopt_cookies() {
	if ( empty( $_COOKIE ) || ! mankai_portal_prefixed_names_legacy_site() ) {
		return;
	}
	foreach ( $_COOKIE as $name => $value ) {
		$new = mankai_portal_prefixed_new_name( (string) $name );
		if ( '' !== $new && ! isset( $_COOKIE[ $new ] ) ) {
			$_COOKIE[ $new ] = $value; // Copied under its new name, unread here; each reader sanitizes it as before.
		}
	}
}

/**
 * On an older site, the old shortcode tags its pages hold stay registered, on the plugin's own callbacks, unless a
 * theme or another plugin owns the tag.
 *
 * @return void
 */
function mankai_portal_prefixed_register_legacy_shortcodes() {
	global $shortcode_tags;
	if ( ! mankai_portal_prefixed_names_legacy_site() || ! is_array( $shortcode_tags ) ) {
		return;
	}
	foreach ( mankai_portal_prefixed_names() as $old => $new ) {
		if ( isset( $shortcode_tags[ $new ] ) && ! isset( $shortcode_tags[ $old ] ) && 0 === strpos( $old, 'cp_' ) ) {
			add_shortcode( $old, $shortcode_tags[ $new ] );
		}
	}
}
add_action( 'init', 'mankai_portal_prefixed_register_legacy_shortcodes', 99 );

/**
 * On an older site, the REST routes also answer under the old namespace: links already emailed, the phone app and
 * service workers already installed, and PayPal's webhook address use it.
 *
 * @param array<string,mixed> $endpoints Routes.
 * @return array<string,mixed>
 */
function mankai_portal_prefixed_rest_aliases( $endpoints ) {
	if ( ! is_array( $endpoints ) || ! mankai_portal_prefixed_names_legacy_site() ) {
		return $endpoints;
	}
	$new = '/' . MANKAI_PORTAL_REST_NAMESPACE;
	$old = '/' . MANKAI_PORTAL_LEGACY_REST_NAMESPACE;
	foreach ( $endpoints as $route => $handlers ) {
		if ( 0 === strpos( (string) $route, $new ) ) {
			$alias = $old . substr( (string) $route, strlen( $new ) );
			if ( ! isset( $endpoints[ $alias ] ) ) {
				$endpoints[ $alias ] = $handlers;
			}
		}
	}
	return $endpoints;
}
add_filter( 'rest_endpoints', 'mankai_portal_prefixed_rest_aliases' );

/**
 * On an older site, the Stripe webhook keeps answering at the address it already gave Stripe (/cp-stripe-webhook/).
 *
 * @return void
 */
function mankai_portal_prefixed_legacy_rewrites() {
	if ( mankai_portal_prefixed_names_legacy_site() ) {
		add_rewrite_rule( '^cp-stripe-webhook/?$', 'index.php?mankai_stripe_webhook=1', 'top' );
	}
}
add_action( 'init', 'mankai_portal_prefixed_legacy_rewrites' );

/**
 * The query variables an older site's addresses may carry under their old names: the Stripe webhook address a site on
 * Plain permalinks gave Stripe (/?cp_stripe_webhook=1), the staff app's routes and install files, and the client
 * portal's install files.
 *
 * @return string[]
 */
function mankai_portal_prefixed_legacy_query_vars() {
	return array( 'cp_stripe_webhook', 'cp_admin_portal', 'cp_admin_route', 'cp_mkportal_pwa_manifest', 'cp_mkportal_pwa_sw', 'cp_portal_pwa_manifest', 'cp_portal_pwa_sw', 'cp_pwa' );
}

/**
 * On an older site, WordPress also reads the old query variables.
 *
 * @param string[] $vars Public query variables.
 * @return string[]
 */
function mankai_portal_prefixed_register_legacy_query_vars( $vars ) {
	if ( is_array( $vars ) && mankai_portal_prefixed_names_legacy_site() ) {
		$vars = array_merge( $vars, mankai_portal_prefixed_legacy_query_vars() );
	}
	return $vars;
}
add_filter( 'query_vars', 'mankai_portal_prefixed_register_legacy_query_vars' );

/**
 * An old query variable answers as its prefixed one, so the same handler serves both addresses, and the old one is
 * set beside the new one for code that still reads it (an older Photography theme).
 *
 * @param array<string,mixed> $vars The request's query variables.
 * @return array<string,mixed>
 */
function mankai_portal_prefixed_map_legacy_query_vars( $vars ) {
	if ( ! is_array( $vars ) || ! mankai_portal_prefixed_names_legacy_site() ) {
		return $vars;
	}
	foreach ( mankai_portal_prefixed_legacy_query_vars() as $old ) {
		$new = mankai_portal_prefixed_name( $old );
		if ( isset( $vars[ $old ] ) && ! isset( $vars[ $new ] ) ) {
			$vars[ $new ] = $vars[ $old ];
		} elseif ( isset( $vars[ $new ] ) && ! isset( $vars[ $old ] ) ) {
			$vars[ $old ] = $vars[ $new ]; // An older theme still asks for the staff app by its old query variable.
		}
	}
	return $vars;
}
add_filter( 'request', 'mankai_portal_prefixed_map_legacy_query_vars' );
