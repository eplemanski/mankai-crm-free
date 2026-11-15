<?php
/**
 * X-CP-Offline on cacheable phone routes.
 *
 * Query keys can refuse a save; the nonce is not verified.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * First 16 characters of the per-user offline cache key, or ''.
 *
 * Empty when the visitor is logged out or wp_hash() returns nothing.
 *
 * @return string
 */
function mankai_portal_pro_offline_user_key() {
	if ( ! is_user_logged_in() ) {
		return '';
	}
	$hash = wp_hash( 'cp-offline|' . get_current_user_id() );
	if ( ! is_string( $hash ) || '' === $hash ) {
		return '';
	}
	return substr( $hash, 0, 16 );
}

/**
 * Send X-CP-Offline for a cacheable phone GET, or send nothing.
 *
 * @return void
 */
function mankai_portal_pro_offline_send_page_header() {
	if ( ! mankai_portal_pro_offline_request_may_cache() ) {
		return;
	}
	$key = mankai_portal_pro_offline_user_key();
	if ( 1 !== preg_match( '/^[A-Za-z0-9]{16}$/', $key ) ) {
		return;
	}
	if ( headers_sent() ) {
		return;
	}
	header( 'X-CP-Offline: ' . $key );
	// print_head_scripts() concatenates only when this is still unset.
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- script-loader.php says plugins may set this.
	$GLOBALS['concatenate_scripts'] = false;
}

/**
 * Whether this request may be stored for offline phone pages.
 *
 * @return bool
 */
function mankai_portal_pro_offline_request_may_cache() {
	if ( ! mankai_portal_pro_offline_is_get() ) {
		return false;
	}
	if ( ! function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) || ! mankai_admin_portal_is_mankai_admin_request() ) {
		return false;
	}
	if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	if ( ! function_exists( 'mankai_admin_portal_is_mobile_surface' ) || ! mankai_admin_portal_is_mobile_surface() ) {
		return false;
	}

	$route = mankai_portal_pro_offline_current_route();
	$base  = mankai_portal_pro_offline_route_base( $route );
	if ( ! mankai_portal_pro_offline_base_is_phone_route( $base ) ) {
		return false;
	}
	if ( ! mankai_portal_pro_offline_has_renderer( $route ) ) {
		return false;
	}

	if ( mankai_portal_pro_offline_is_interstitial( $base ) ) {
		return false;
	}
	if ( mankai_portal_pro_offline_query_refuses_save() ) {
		return false;
	}
	if ( ! mankai_portal_pro_offline_query_is_plain( $route ) ) {
		return false;
	}
	if ( mankai_portal_pro_offline_list_is_narrowed( $route ) ) {
		return false;
	}
	return true;
}

/**
 * The only query keys the address of a saved page may carry: the ones the worker files it under,
 * and the three that only say which app is asking. A list also keeps its own filter tab key
 * (mankai_portal_pro_offline_list_filters()).
 *
 * Two readers, one rule. A page is stored only when its address carries nothing else (below), and
 * the worker answers an address from a saved page only when it carries nothing else
 * (self.mankaiStaffSw.savedKeys, mankaiStaffAddressSavable()). Any other key asks the server for something a
 * saved page cannot stand for: an action link, a nonce, a search, a later page, another month, a
 * notice after a save. Those go to the server and nowhere else.
 *
 * @return string[]
 */
function mankai_portal_pro_offline_saved_keys() {
	return array( 'page', 'route', 'cp_surface', 'mankai_pwa', 'cp_pwa_allow_local', 'conversation', 'cp_session_id', 'cp_user_id', 'cp_view_lead' );
}

/**
 * Whether an address carries only keys a saved page may carry.
 *
 * @param string $route Route slug, slashes included.
 * @return bool
 */
function mankai_portal_pro_offline_query_is_plain( $route ) {
	$keys    = mankai_portal_pro_offline_saved_keys();
	$parts   = explode( '/', strtolower( trim( (string) $route, '/' ) ) );
	$base    = 'conversations' === (string) $parts[0] ? 'communications' : (string) $parts[0];
	$filters = function_exists( 'mankai_portal_pro_offline_list_filters' ) ? mankai_portal_pro_offline_list_filters() : array();
	if ( isset( $filters[ $base ]['param'] ) ) {
		$keys[] = (string) $filters[ $base ]['param'];
	}
	foreach ( mankai_request_get_names() as $key ) {
		if ( ! in_array( (string) $key, $keys, true ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Query keys that narrow, page or move a list or the calendar and have no saved page of their own: a
 * search, a later page, a sort, an attention filter, another month.
 *
 * None of them is a saved key (above), so such a page is never stored and never answered from a saved
 * page. This list is for the phone page: offline, a list that could not load in place says it needs a
 * connection instead of reloading itself (mankaiOfflineStatus.unsavedKeys).
 *
 * @return string[]
 */
function mankai_portal_pro_offline_unsaved_keys() {
	return array( 'cp_search', 'csearch', 'cp_conv_search', 'cp_filter_action', 'cp_clients_paged', 'cp_comm_page', 'cp_users_sort', 'inbox', 'filter', 'cp_cal_month' );
}

/**
 * Whether this is a list or the calendar (not a session, client, lead or thread) shown through a search,
 * a later page, a sort, another month, or a filter that has no saved page of its own.
 *
 * The worker files every such page under its own address or one of its filter tabs
 * (mankai_portal_pro_offline_list_filters()). A narrowed list stored there would replace the real one.
 *
 * @param string $route Route slug, slashes included.
 * @return bool
 */
function mankai_portal_pro_offline_list_is_narrowed( $route ) {
	$parts = explode( '/', strtolower( trim( (string) $route, '/' ) ) );
	if ( isset( $parts[1] ) && absint( $parts[1] ) > 0 ) {
		return false;
	}
	foreach ( array( 'cp_session_id', 'cp_user_id', 'cp_view_lead', 'conversation' ) as $key ) {
		if ( mankai_request_get_int( $key ) > 0 ) {
			return false;
		}
	}
	foreach ( mankai_portal_pro_offline_unsaved_keys() as $key ) {
		if ( '' !== mankai_request_get_text( $key ) ) {
			return true;
		}
	}
	$base    = 'conversations' === (string) $parts[0] ? 'communications' : (string) $parts[0];
	$filters = function_exists( 'mankai_portal_pro_offline_list_filters' ) ? mankai_portal_pro_offline_list_filters() : array();
	if ( ! isset( $filters[ $base ] ) ) {
		return false;
	}
	$value = sanitize_key( mankai_request_get_text( $filters[ $base ]['param'] ) );
	return '' !== $value && $value !== $filters[ $base ]['fallback'] && ! in_array( $value, $filters[ $base ]['values'], true );
}

/**
 * Whether the request method is GET.
 *
 * @return bool
 */
function mankai_portal_pro_offline_is_get() {
	return 'GET' === mankai_request_method();
}

/**
 * Staff route slug for this request, slashes included.
 *
 * @return string
 */
function mankai_portal_pro_offline_current_route() {
	if ( ! isset( $GLOBALS['mankai_admin_portal_current_route'] ) ) {
		return '';
	}
	return (string) $GLOBALS['mankai_admin_portal_current_route'];
}

/**
 * First segment of a route. Home is the empty string.
 *
 * @param string $route Route slug.
 * @return string
 */
function mankai_portal_pro_offline_route_base( $route ) {
	$route = strtolower( trim( (string) $route, '/' ) );
	if ( '' === $route ) {
		return '';
	}
	$parts = explode( '/', $route );
	return (string) $parts[0];
}

/**
 * Phone routes that may be cached. Expenses is never included.
 *
 * @param string $base First route segment.
 * @return bool
 */
function mankai_portal_pro_offline_base_is_phone_route( $base ) {
	$allowed = array( '', 'sessions', 'users', 'communications', 'conversations', 'calendar', 'more' );
	return in_array( (string) $base, $allowed, true );
}

/**
 * Whether the phone renderer for this route is loaded and is an array.
 *
 * @param string $route Route slug.
 * @return bool
 */
function mankai_portal_pro_offline_has_renderer( $route ) {
	if ( function_exists( 'mankai_admin_portal_maybe_load_mobile_bootstrap' ) ) {
		mankai_admin_portal_maybe_load_mobile_bootstrap();
	}
	if ( ! function_exists( 'mankai_admin_portal_get_mobile_renderer_for' ) ) {
		return false;
	}
	return is_array( mankai_admin_portal_get_mobile_renderer_for( $route ) );
}

/**
 * Session or user sub-views are not phone screens. Home, calendar, and
 * communications are, whenever a renderer exists.
 *
 * @param string $base First route segment.
 * @return bool
 */
function mankai_portal_pro_offline_is_interstitial( $base ) {
	if ( 'sessions' === $base ) {
		return mankai_portal_pro_offline_sessions_interstitial();
	}
	if ( '' === $base ) {
		// Session edit links land on home and would be stored as the home page.
		return mankai_portal_pro_offline_sessions_interstitial()
			|| '' !== mankai_request_get_text( 'cp_quick_session' );
	}
	if ( 'users' === $base ) {
		return mankai_portal_pro_offline_users_interstitial();
	}
	return false;
}

/**
 * Session query args that open an interstitial instead of the phone screen.
 *
 * @return bool
 */
function mankai_portal_pro_offline_sessions_interstitial() {
	if ( '' !== mankai_request_get_text( 'cp_add_session' ) ) {
		return true;
	}
	if ( mankai_request_get_int( 'cp_edit_session' ) > 0 ) {
		return true;
	}
	if ( mankai_request_get_int( 'cp_doc_manage' ) > 0 ) {
		return true;
	}
	$view     = mankai_request_get_int( 'cp_doc_view' );
	$instance = mankai_request_get_text( 'cp_doc_instance' );
	if ( $view > 0 && '' !== $instance ) {
		return true;
	}
	if ( mankai_request_get_int( 'cp_session_payment' ) > 0 ) {
		return true;
	}
	$archive = sanitize_key( mankai_request_get_text( 'cp_session_archive' ) );
	if ( '' !== $archive && 'action_items' !== $archive ) {
		return true;
	}
	if ( mankai_request_get_int( 'cp_session_post_update' ) > 0 ) {
		return true;
	}
	return mankai_request_get_int( 'cp_manage_session' ) > 0;
}

/**
 * User query args that open an interstitial instead of the phone screen.
 *
 * @return bool
 */
function mankai_portal_pro_offline_users_interstitial() {
	if ( '' !== mankai_request_get_text( 'cp_edit_user' ) ) {
		return true;
	}
	if ( mankai_request_get_int( 'cp_edit_appointment' ) > 0 ) {
		return true;
	}
	if ( '' !== mankai_request_get_text( 'cp_convert_lead' ) ) {
		return true;
	}
	if ( '' !== mankai_request_get_text( 'cp_delete_lead' ) ) {
		return true;
	}
	$user_id = mankai_request_get_int( 'cp_user_id' );
	$archive = mankai_request_get_text( 'cp_user_archive' );
	return $user_id > 0 && '' !== $archive;
}

/**
 * Query key names that must not be stored. The nonce is not checked.
 *
 * @return bool
 */
function mankai_portal_pro_offline_query_refuses_save() {
	foreach ( mankai_request_get_names() as $key ) {
		$name = (string) $key;
		if ( '_wpnonce' === $name || 'action' === $name || 0 === strpos( $name, 'cp_delete_' ) ) {
			return true;
		}
		if ( in_array( $name, array( 'cp_conversation_id', 'thread', 'cp_thread_id' ), true ) ) {
			return true;
		}
	}
	return false;
}

add_action( 'admin_init', 'mankai_portal_pro_offline_send_page_header', 1 );
