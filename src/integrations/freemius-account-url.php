<?php
/**
 * Freemius Account and opt-in destinations.
 *
 * The leftover parent (`mankai-crm-menu`) and staff door (`mankai`) both
 * resolve to the dashboard, so they must never be used as the Account link.
 * Unregistered sites use `mankai-account` (the connect submenu) where the CRM
 * renders Freemius opt-in. Registered sites use `mankai-crm-menu-account`.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin `page` slug from a candidate URL.
 *
 * @param string $url Candidate admin URL.
 * @return string
 */
function mankai_portal_freemius_url_page_slug( $url ) {
	if ( ! is_string( $url ) || '' === trim( $url ) ) {
		return '';
	}

	$query = wp_parse_url( $url, PHP_URL_QUERY );
	if ( ! is_string( $query ) || '' === $query ) {
		return '';
	}

	$args = array();
	parse_str( $query, $args );
	$page = isset( $args['page'] ) ? (string) $args['page'] : '';

	return function_exists( 'sanitize_key' ) ? sanitize_key( $page ) : strtolower( $page );
}

/**
 * Whether a Freemius URL is a real Account or opt-in screen.
 *
 * @param string $url Candidate admin URL.
 * @return bool
 */
function mankai_portal_freemius_url_is_account_destination( $url ) {
	$page = mankai_portal_freemius_url_page_slug( $url );

	return in_array( $page, array( 'mankai-crm-menu-account', 'mankai-account' ), true );
}

/**
 * Unregistered Freemius still paints opt-in on the leftover parent slug.
 *
 * @return bool
 */
function mankai_portal_freemius_needs_parent_optin() {
	$fs = function_exists( 'mankai_fs' ) ? mankai_fs() : null;
	if ( ! $fs || ! is_object( $fs ) ) {
		return false;
	}
	if ( method_exists( $fs, 'is_registered' ) && $fs->is_registered() ) {
		return false;
	}

	return true;
}

/**
 * Keep leftover invert / HTML rewrite off the Freemius screens.
 *
 * @param string $page Admin `page` slug.
 * @return bool
 */
function mankai_portal_freemius_keep_admin_page( $page ) {
	$page = is_string( $page ) ? $page : '';
	if ( in_array( $page, array( 'mankai-crm-menu-account', 'mankai-account' ), true ) ) {
		return true;
	}

	return ( 'mankai-crm-menu' === $page && mankai_portal_freemius_needs_parent_optin() );
}

/**
 * Freemius Account / opt-in admin URL.
 *
 * Registered → Account submenu. Unregistered → connect submenu (opt-in).
 * Never the leftover parent or staff door.
 *
 * @return string
 */
function mankai_portal_freemius_account_url() {
	$account = function_exists( 'admin_url' )
		? admin_url( 'admin.php?page=mankai-crm-menu-account' )
		: 'admin.php?page=mankai-crm-menu-account';
	$connect = function_exists( 'admin_url' )
		? admin_url( 'admin.php?page=mankai-account' )
		: 'admin.php?page=mankai-account';

	$fs = function_exists( 'mankai_fs' ) ? mankai_fs() : null;
	if ( $fs && is_object( $fs ) && method_exists( $fs, 'is_registered' ) && $fs->is_registered() ) {
		if ( method_exists( $fs, 'get_account_url' ) ) {
			$url = $fs->get_account_url();
			if ( mankai_portal_freemius_url_is_account_destination( $url ) ) {
				return (string) $url;
			}
		}

		return $account;
	}

	return $connect;
}

/**
 * Point Freemius connect / opt-in at the connect submenu.
 *
 * @param string $url SDK connect URL.
 * @return string
 */
function mankai_portal_freemius_filter_connect_url( $url ) {
	if ( function_exists( 'admin_url' ) ) {
		return admin_url( 'admin.php?page=mankai-account' );
	}

	return is_string( $url ) ? $url : 'admin.php?page=mankai-account';
}
