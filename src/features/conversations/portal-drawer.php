<?php
/**
 * Persistent portal conversation drawer.
 *
 * Available on every client-portal route except `/account/messages/`. The
 * drawer and the Messages page render the same canonical conversation
 * (shared components + the same poller). `openWith(ctx)` stores context for
 * Phase 08; this file does not put `ctx` on the wire.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_conv_allowed_html' ) ) {
	require_once __DIR__ . '/allowed-html.php';
}

/**
 * Routes that must not render the drawer.
 *
 * The Messages page is the full conversation; a second surface there would
 * start a second poller and hide the "view full conversation" destination.
 *
 * @return string[]
 */
function mankai_conv_portal_drawer_excluded_routes() {
	$excluded = array( 'messages' );
	if ( function_exists( 'apply_filters' ) ) {
		$filtered = apply_filters( 'mankai_conv_portal_drawer_excluded_routes', $excluded );
		if ( is_array( $filtered ) ) {
			$excluded = array();
			foreach ( $filtered as $key ) {
				$key = sanitize_key( (string) $key );
				if ( '' !== $key ) {
					$excluded[] = $key;
				}
			}
		}
	}
	return array_values( array_unique( $excluded ) );
}

/**
 * Current portal route key, or empty when not on a portal page.
 *
 * @return string
 */
function mankai_conv_portal_drawer_current_route() {
	// The `mankai_conv_pre_portal_route` filter may name the route in place of the lookup (test suite only: MANKAI_PHPUNIT_SEAMS).
	$pre = defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_portal_route', null ) : null;
	if ( null !== $pre ) {
		return sanitize_key( (string) $pre );
	}
	$route = '';
	if ( function_exists( 'mankai_portal_get_current_managed_route_context' ) ) {
		$ctx   = mankai_portal_get_current_managed_route_context();
		$route = sanitize_key( (string) ( $ctx['route_key'] ?? '' ) );
	}
	if ( '' === $route && function_exists( 'mankai_portal_get_current_portal_route_key' ) ) {
		$route = sanitize_key( (string) mankai_portal_get_current_portal_route_key() );
	}
	return $route;
}

/**
 * Whether this request is a client-portal page.
 *
 * @return bool
 */
function mankai_conv_portal_drawer_is_portal_request() {
	// The `mankai_conv_pre_is_portal_request` filter may answer in place of the checks (test suite only: MANKAI_PHPUNIT_SEAMS).
	$pre = defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_is_portal_request', null ) : null;
	if ( null !== $pre ) {
		return (bool) $pre;
	}
	if ( function_exists( 'mankai_portal_should_enqueue_frontend_assets' ) && mankai_portal_should_enqueue_frontend_assets() ) {
		return true;
	}
	if ( function_exists( 'mankai_portal_is_template_takeover_request' ) && mankai_portal_is_template_takeover_request() ) {
		return true;
	}
	if ( function_exists( 'mankai_conv_widget_is_portal_request' ) ) {
		return mankai_conv_widget_is_portal_request();
	}
	return false;
}

/**
 * Logged-in client or cookie-session viewer who may see a conversation.
 *
 * @return bool
 */
function mankai_conv_portal_drawer_viewer_ok() {
	// The `mankai_conv_pre_drawer_viewer` filter may answer in place of the checks (test suite only: MANKAI_PHPUNIT_SEAMS).
	$pre = defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_drawer_viewer', null ) : null;
	if ( null !== $pre ) {
		return (bool) $pre;
	}
	if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
		return true;
	}
	if ( function_exists( 'mankai_conv_rest_cookie_conversation_ids' ) ) {
		return (bool) mankai_conv_rest_cookie_conversation_ids();
	}
	return false;
}

/**
 * Whether the drawer should render on this request.
 *
 * @return bool
 */
function mankai_conv_portal_drawer_should_render() {
	if ( true === ( defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_is_admin', null ) : null ) ) {
		return false;
	}
	if ( function_exists( 'is_admin' ) && is_admin() && ( ! function_exists( 'wp_doing_ajax' ) || ! wp_doing_ajax() ) ) {
		return false;
	}
	// MANKAI_ADMIN_PORTAL_ACTIVE is defined on every request at load time, so it
	// cannot distinguish staff mkportal pages. Detect them from the URI.
	if ( function_exists( 'mankai_admin_portal_detect_route_from_request_uri' ) ) {
		$uri = mankai_request_server_uri(); // Path inspection only.
		if ( '' !== $uri && null !== mankai_admin_portal_detect_route_from_request_uri( $uri ) ) {
			return false;
		}
	}
	if ( function_exists( 'mankai_portal_is_embed_mode' ) && mankai_portal_is_embed_mode() ) {
		return false;
	}
	if ( ! mankai_conv_portal_drawer_is_portal_request() ) {
		return false;
	}
	if ( ! mankai_conv_portal_drawer_viewer_ok() ) {
		return false;
	}
	$route = mankai_conv_portal_drawer_current_route();
	if ( '' !== $route && in_array( $route, mankai_conv_portal_drawer_excluded_routes(), true ) ) {
		return false;
	}
	// Staff client-view gallery preview is look-only — no floating chat.
	if ( function_exists( 'mankai_portal_gallery_user_is_staff' ) && mankai_portal_gallery_user_is_staff() ) {
		if ( 'gallery_view' === $route || ! in_array( mankai_request_get_text( 'cp_staff_preview' ), array( '', '0' ), true ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Unread count for the launcher — staff/system messages after last_read_seq.
 *
 * @return int
 */
function mankai_conv_portal_client_unread_count() {
	// The `mankai_conv_pre_client_unread` filter may give the count in place of the query (test suite only: MANKAI_PHPUNIT_SEAMS).
	$pre = defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_client_unread', null ) : null;
	if ( null !== $pre ) {
		return absint( $pre );
	}
	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return 0;
	}
	$ids = function_exists( 'mankai_conv_client_visible_conversation_ids' )
		? array_values( array_filter( array_map( 'absint', (array) mankai_conv_client_visible_conversation_ids() ) ) )
		: array();
	if ( ! $ids ) {
		return 0;
	}

	global $wpdb;
	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return 0;
	}

	$uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	$msg = function_exists( 'mankai_conv_messages_table' ) ? mankai_conv_messages_table() : '';
	$par = function_exists( 'mankai_conv_participants_table' ) ? mankai_conv_participants_table() : '';
	if ( '' === $msg || '' === $par ) {
		return 0;
	}

	$in     = implode( ',', $ids );
	$where  = array( 'p.party_type = %s', 'p.revoked_at IS NULL' );
	$params = array( 'client' );
	if ( $uid ) {
		$contact_id = function_exists( 'mankai_contact_for_wp_user' ) ? absint( mankai_contact_for_wp_user( $uid ) ) : 0;
		if ( $contact_id ) {
			$where[]  = '(p.user_id = %d OR p.contact_id = %d)';
			$params[] = $uid;
			$params[] = $contact_id;
		} else {
			$where[]  = 'p.user_id = %d';
			$params[] = $uid;
		}
	}

	$sql = "SELECT COUNT(*) FROM {$msg} m
		INNER JOIN {$par} p ON p.conversation_id = m.conversation_id
		WHERE m.conversation_id IN ({$in})
		  AND m.deleted_at IS NULL
		  AND m.kind <> 'note'
		  AND m.author_type <> 'client'
		  AND m.seq > p.last_read_seq
		  AND " . implode( ' AND ', $where );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
	$n = $wpdb->get_var( $wpdb->prepare( $sql, ...$params ) );
	return absint( $n );
}

/**
 * Conversation the drawer should open — the authorized canonical thread.
 *
 * Logged-in portal viewers (including staff in Client view) get a contact and
 * canonical thread created lazily so the drawer composer always works.
 * Anonymous and cookie-only viewers never trigger a write.
 *
 * @return array<string, mixed>|null
 */
function mankai_conv_portal_drawer_conversation() {
	if ( ! function_exists( 'mankai_conv_portal_authorized_conversations' ) ) {
		return null;
	}
	$rows    = mankai_conv_portal_authorized_conversations();
	$ensured = 0;
	if ( ! $rows && function_exists( 'mankai_conv_portal_ensure_client_conversation' ) ) {
		$ensured = absint( mankai_conv_portal_ensure_client_conversation() );
		if ( $ensured ) {
			$rows = mankai_conv_portal_authorized_conversations();
		}
	}
	if ( $rows ) {
		$selected = function_exists( 'mankai_conv_portal_selected_conversation_id' )
			? mankai_conv_portal_selected_conversation_id( $rows )
			: 0;
		if ( $selected ) {
			foreach ( $rows as $row ) {
				if ( is_array( $row ) && absint( $row['id'] ?? 0 ) === $selected ) {
					return $row;
				}
			}
		}
		return is_array( $rows[0] ) ? $rows[0] : null;
	}
	if ( $ensured && function_exists( 'mankai_conv_get' ) ) {
		$conversation = mankai_conv_get( $ensured );
		if ( is_array( $conversation ) ) {
			return $conversation;
		}
	}
	return null;
}

/**
 * Clear sessionStorage on the next page after logout.
 *
 * @return void
 */
function mankai_conv_portal_drawer_on_logout() {
	$path   = defined( 'COOKIEPATH' ) ? (string) COOKIEPATH : '/';
	$domain = defined( 'COOKIE_DOMAIN' ) ? (string) COOKIE_DOMAIN : '';
	mankai_portal_set_display_cookie( 'mankai_conv_portal_clear', '1', time() + 300, $path, $domain );
}

/**
 * Drawer bootstrap config for JS.
 *
 * @param array<string, mixed>|null $conversation Conversation row.
 * @return array<string, mixed>
 */
function mankai_conv_portal_drawer_js_config( $conversation ) {
	$id     = is_array( $conversation ) ? absint( $conversation['id'] ?? 0 ) : 0;
	$uid    = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	$status = is_array( $conversation ) ? sanitize_key( (string) ( $conversation['status'] ?? 'open' ) ) : '';
	$pid    = ( $id && function_exists( 'mankai_conv_portal_viewer_participant_id' ) )
		? mankai_conv_portal_viewer_participant_id( $id )
		: 0;
	$muted  = '';
	$read   = 0;
	if ( $pid && function_exists( 'mankai_conv_get_participant' ) ) {
		$part = mankai_conv_get_participant( $pid );
		if ( is_array( $part ) ) {
			$read  = absint( $part['last_read_seq'] ?? 0 );
			$muted = (string) ( $part['muted_until'] ?? '' );
		}
	}

	$messages_url = function_exists( 'mankai_conv_portal_messages_url' )
		? mankai_conv_portal_messages_url( $id )
		: '/account/messages/';

	return array(
		'conversationId'   => $id,
		'viewerKey'        => $uid ? ( 'u' . $uid ) : 'cookie',
		'unread'           => mankai_conv_portal_client_unread_count(),
		'status'           => $status,
		'mutedUntil'       => $muted,
		'lastReadSeq'      => $read,
		'messagesUrl'      => $messages_url,
		'restRoot'         => function_exists( 'rest_url' ) ? esc_url_raw( rest_url( 'mankai-crm/v1/' ) ) : '',
		'nonce'            => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '',
		'csrf'             => ( $id && function_exists( 'mankai_conv_csrf_token' ) ) ? mankai_conv_csrf_token( $id ) : '',
		'route'            => mankai_conv_portal_drawer_current_route(),
		'pageCtx'          => function_exists( 'mankai_conv_context_page_assertion' ) ? mankai_conv_context_page_assertion() : array(),
		'storagePrefix'    => 'cp_conv_portal',
		'dockHiddenRoutes' => array( 'gallery_view', 'questionnaire_fill' ),
		'strings'          => array(
			'launcher'     => function_exists( '__' ) ? __( 'Messages', 'mankai-crm' ) : 'Messages',
			'open'         => function_exists( '__' ) ? __( 'Open messages', 'mankai-crm' ) : 'Open messages',
			'close'        => function_exists( '__' ) ? __( 'Close messages', 'mankai-crm' ) : 'Close messages',
			'full'         => function_exists( '__' ) ? __( 'View full conversation', 'mankai-crm' ) : 'View full conversation',
			'offline'      => function_exists( '__' ) ? __( 'You are offline. Your draft is saved.', 'mankai-crm' ) : '',
			'reconnecting' => function_exists( '__' ) ? __( 'Reconnecting…', 'mankai-crm' ) : '',
			'sending'      => function_exists( '__' ) ? __( 'Sending', 'mankai-crm' ) : 'Sending',
			'newMessage'   => function_exists( '__' ) ? __( 'New message', 'mankai-crm' ) : 'New message',
			'image'        => function_exists( '__' ) ? __( 'Image', 'mankai-crm' ) : 'Image',
		),
	);
}

/**
 * Enqueue drawer CSS/JS after the portal theme stripper (priority 9999).
 *
 * @return bool
 */
function mankai_conv_portal_drawer_enqueue() {
	if ( ! mankai_conv_portal_drawer_should_render() ) {
		return false;
	}
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return false;
	}

	$conversation = mankai_conv_portal_drawer_conversation();
	$id           = is_array( $conversation ) ? absint( $conversation['id'] ?? 0 ) : 0;
	if ( $id && function_exists( 'mankai_conv_enqueue_poll_script' ) ) {
		mankai_conv_enqueue_poll_script( $id, 'portal' );
	}

	$css_rel = 'assets/css/portal-conversation-drawer.css';
	$js_rel  = 'assets/js/cp-conv-portal-drawer.js';
	$ver     = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '1.0';
	if ( function_exists( 'mankai_portal_get_asset_version' ) ) {
		$css_ver = mankai_portal_get_asset_version( $css_rel, $ver );
		$js_ver  = mankai_portal_get_asset_version( $js_rel, $ver );
	} else {
		$css_ver = $ver;
		$js_ver  = $ver;
	}

	$asset_url = static function ( $path ) {
		if ( function_exists( 'plugins_url' ) ) {
			return plugins_url( $path, MANKAI_PORTAL_FILE );
		}
		return '/' . ltrim( (string) $path, '/' );
	};

	if ( function_exists( 'mankai_conv_ui_enqueue_style' ) ) {
		mankai_conv_ui_enqueue_style( array( 'mankai-portal-messages' ) );
	}
	$style_deps = array( 'mankai-conv-ui', 'mankai-portal-messages' );
	if ( function_exists( 'mankai_portal_enqueue_montserrat_google_font' ) ) {
		$style_deps[] = mankai_portal_enqueue_montserrat_google_font();
	}
	if ( function_exists( 'wp_enqueue_style' ) ) {
		wp_enqueue_style(
			'mankai-portal-conversation-drawer',
			$asset_url( $css_rel ),
			function_exists( 'mankai_conv_ui_registered_style_deps' ) ? mankai_conv_ui_registered_style_deps( $style_deps ) : $style_deps,
			$css_ver
		);
	}
	if ( function_exists( 'wp_enqueue_script' ) ) {
		wp_enqueue_script(
			'mankai-conv-portal-drawer',
			$asset_url( $js_rel ),
			array(),
			$js_ver,
			true
		);
		if ( function_exists( 'wp_localize_script' ) ) {
			if ( function_exists( 'wp_scripts' ) ) {
				$scripts = wp_scripts();
				if ( is_object( $scripts ) && method_exists( $scripts, 'add_data' ) ) {
					$scripts->add_data( 'mankai-conv-portal-drawer', 'data', '' );
				}
			}
			wp_localize_script(
				'mankai-conv-portal-drawer',
				'mankaiConvPortalDrawer',
				mankai_conv_portal_drawer_js_config( $conversation )
			);
		}
	}

	$GLOBALS['mankai_conv_portal_drawer_enqueued'] = array(
		'handle' => 'mankai-conv-portal-drawer',
		'src'    => $asset_url( $js_rel ),
		'css'    => $asset_url( $css_rel ),
	);
	return true;
}

/**
 * Everything the drawer shows, gathered once: the conversation, who is viewing, what was read and said.
 *
 * @return array<string,mixed> id, closed, studio, viewer_pid, last_read, muted_active, messages, last_seq.
 */
function mankai_conv_portal_drawer_state() {
	$conversation = mankai_conv_portal_drawer_conversation();
	$id           = is_array( $conversation ) ? absint( $conversation['id'] ?? 0 ) : 0;
	$status       = is_array( $conversation ) ? sanitize_key( (string) ( $conversation['status'] ?? 'open' ) ) : '';
	$viewer_pid   = ( $id && function_exists( 'mankai_conv_portal_viewer_participant_id' ) )
		? mankai_conv_portal_viewer_participant_id( $id )
		: 0;
	$last_read    = 0;
	$muted        = '';
	if ( $viewer_pid && function_exists( 'mankai_conv_get_participant' ) ) {
		$part = mankai_conv_get_participant( $viewer_pid );
		if ( is_array( $part ) ) {
			$last_read = absint( $part['last_read_seq'] ?? 0 );
			$muted     = (string) ( $part['muted_until'] ?? '' );
		}
	}

	$messages = array();
	$last_seq = 0;
	if ( $id && function_exists( 'mankai_conv_get_messages' ) ) {
		$messages = mankai_conv_get_messages(
			$id,
			array(
				'audience' => 'client',
				'limit'    => 40,
			)
		);
		foreach ( $messages as $msg ) {
			$seq = absint( is_array( $msg ) ? ( $msg['seq'] ?? 0 ) : 0 );
			if ( $seq > $last_seq ) {
				$last_seq = $seq;
			}
		}
	}

	return array(
		'id'           => $id,
		'closed'       => ( 'closed' === $status ),
		'studio'       => function_exists( 'mankai_conv_portal_studio_name' ) ? mankai_conv_portal_studio_name() : '',
		'viewer_pid'   => $viewer_pid,
		'last_read'    => $last_read,
		'muted_active' => ( '' !== $muted && strtotime( $muted . ' UTC' ) > time() ),
		'messages'     => $messages,
		'last_seq'     => $last_seq,
	);
}

/**
 * Print the launcher button with its unread badge.
 *
 * @return void
 */
function mankai_conv_portal_drawer_echo_launcher() {
	$unread = mankai_conv_portal_client_unread_count();

	echo '<button type="button" class="cp-conv-drawer-launcher" data-cp-conv-drawer-launch="1" aria-expanded="false" aria-controls="cp-conv-drawer-panel">';
	echo '<span class="cp-conv-drawer-launcher__icon" aria-hidden="true">';
	echo '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>';
	echo '</span>';
	echo '<span class="screen-reader-text">' . esc_html__( 'Open messages', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-conv-drawer-launcher__badge" data-cp-conv-unread-badge="1"' . ( $unread < 1 ? ' hidden' : '' ) . '>' . esc_html( (string) $unread ) . '</span>';
	echo '</button>';
}

/**
 * Print the panel's header: avatar, studio name, reply-time line, link to the full page and the close button.
 *
 * @param string $title Panel title (the studio name, or Messages).
 * @param string $full  URL of the full conversation.
 * @return void
 */
function mankai_conv_portal_drawer_echo_header( $title, $full ) {
	$logo = '';
	if ( function_exists( 'mankai_portal_get_client_logo_url' ) ) {
		$logo = (string) mankai_portal_get_client_logo_url( 'dark' );
		if ( '' === $logo ) {
			$logo = (string) mankai_portal_get_client_logo_url( 'light' );
		}
	}

	echo '<div class="cp-conv-drawer-panel__chrome thread-header">';
	echo '<span class="cp-conv-drawer-panel__avwrap">';
	if ( function_exists( 'mankai_conv_ui_avatar_html' ) ) {
		echo wp_kses( mankai_conv_ui_avatar_html( $title, 'studio:' . $title, 'sm', 'cp-conv-drawer-panel__av', $logo ), mankai_conv_allowed_html() );
	}
	echo '</span>';
	echo '<div class="cp-conv-drawer-panel__id">';
	echo '<h2 class="cp-conv-drawer-panel__title" id="cp-conv-drawer-title">' . esc_html( $title ) . '</h2>';
	echo '<p class="cp-conv-drawer-panel__lead">' . esc_html__( 'Usually replies in a few hours', 'mankai-crm' ) . '</p>';
	echo '</div>';
	echo '<a class="cp-conv-drawer-panel__full screen-reader-text" href="' . esc_url( $full ) . '">' . esc_html__( 'View full conversation', 'mankai-crm' ) . '</a>';
	echo '<button type="button" class="cp-conv-drawer-panel__close" data-cp-conv-drawer-close="1" aria-label="' . esc_attr__( 'Close messages', 'mankai-crm' ) . '">';
	echo '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>';
	echo '</button>';
	echo '</div>';
}

/**
 * Print the panel's banners: closed, muted, offline and reconnecting.
 *
 * @param bool $closed       Whether the conversation is closed.
 * @param bool $muted_active Whether the viewer has muted it.
 * @return void
 */
function mankai_conv_portal_drawer_echo_banners( $closed, $muted_active ) {
	$allowed = mankai_conv_allowed_html();

	echo '<div class="cp-conv-drawer-live" id="cp-conv-drawer-live" aria-live="polite" aria-atomic="true"></div>';
	echo '<div class="cp-conv-drawer-banners">';
	if ( $closed ) {
		echo wp_kses( mankai_conv_portal_state_markup( 'closed-conversation' ), $allowed );
	}
	if ( $muted_active ) {
		echo wp_kses( mankai_conv_portal_state_markup( 'muted-state' ), $allowed );
	}
	echo '<div data-cp-conv-offline-banner hidden>' . wp_kses( mankai_conv_portal_state_markup( 'offline-state' ), $allowed ) . '</div>';
	echo '<div data-cp-conv-reconnect-banner hidden>' . wp_kses( mankai_conv_portal_state_markup( 'loading-state', __( 'Reconnecting…', 'mankai-crm' ) ), $allowed ) . '</div>';
	echo '</div>';
}

/**
 * Print the thread (log and composer) for a conversation, or the empty state when there is none.
 *
 * @param array<string,mixed> $state Drawer state from mankai_conv_portal_drawer_state().
 * @param string              $full  URL of the full conversation.
 * @return void
 */
function mankai_conv_portal_drawer_echo_thread( array $state, $full ) {
	$allowed = mankai_conv_allowed_html();
	$id      = (int) $state['id'];

	if ( ! $id ) {
		echo '<div class="cp-conv-thread cp-conv-surface">';
		echo wp_kses( mankai_conv_portal_state_markup( 'empty-state' ), $allowed );
		echo '</div>';
		return;
	}

	echo '<div';
	$root = mankai_conv_portal_thread_root_attr_values(
		array(
			'conversation_id' => $id,
			'last_seq'        => $state['last_seq'],
			'last_read_seq'   => $state['last_read'],
			'poll'            => 'manual',
		)
	);
	foreach ( $root as $name => $value ) {
		echo ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
	}
	echo '>';
	echo wp_kses(
		mankai_conv_portal_thread_log_markup(
			array(
				'messages'        => $state['messages'],
				'conversation_id' => $id,
				'viewer_pid'      => $state['viewer_pid'],
				'studio'          => $state['studio'],
				'last_read_seq'   => $state['last_read'],
			)
		),
		$allowed
	);
	mankai_conv_portal_echo_composer(
		array(
			'conversation_id' => $id,
			'action'          => $full,
			'disabled'        => $state['closed'],
		)
	);
	echo '</div>';
}

/**
 * Print the shell markup: launcher + panel. Same thread components as the full page.
 *
 * @return void
 */
function mankai_conv_portal_drawer_echo_markup() {
	$state = mankai_conv_portal_drawer_state();
	$full  = function_exists( 'mankai_conv_portal_messages_url' ) ? mankai_conv_portal_messages_url( $state['id'] ) : '/account/messages/';
	$title = '' !== $state['studio'] ? $state['studio'] : __( 'Messages', 'mankai-crm' );

	echo '<div class="cp-conv-drawer-host" data-cp-conv-drawer="1" data-cp-conv-drawer-state="closed">';
	mankai_conv_portal_drawer_echo_launcher();
	echo '<div class="cp-conv-drawer-panel" id="cp-conv-drawer-panel" role="dialog" aria-modal="true" aria-labelledby="cp-conv-drawer-title" hidden>';
	mankai_conv_portal_drawer_echo_header( $title, $full );
	mankai_conv_portal_drawer_echo_banners( $state['closed'], $state['muted_active'] );
	mankai_conv_portal_drawer_echo_thread( $state, $full );
	echo '</div></div>';
}

/**
 * Print the drawer in the footer when this request should have it.
 *
 * @return void
 */
function mankai_conv_portal_drawer_footer() {
	if ( ! empty( $GLOBALS['mankai_conv_portal_drawer_printed'] ) ) {
		return;
	}
	if ( ! mankai_conv_portal_drawer_should_render() ) {
		return;
	}
	mankai_conv_portal_drawer_enqueue();
	$GLOBALS['mankai_conv_portal_drawer_printed'] = true;
	mankai_conv_portal_drawer_echo_markup();
}

/**
 * Hook placement.
 *
 * @return void
 */
function mankai_conv_portal_drawer_register() {
	if ( ! function_exists( 'add_action' ) ) {
		return;
	}
	add_action( 'wp_enqueue_scripts', 'mankai_conv_portal_drawer_enqueue', 10000 );
	add_action( 'wp_footer', 'mankai_conv_portal_drawer_footer', 25 );
	add_action( 'wp_logout', 'mankai_conv_portal_drawer_on_logout' );
}
if ( function_exists( 'add_action' ) ) {
	mankai_conv_portal_drawer_register();
}
