<?php
/**
 * Messages workspace: the stylesheets and scripts of the staff page, and the scripts of the page the browser draws.
 *
 * The PHP page (`mankai_conv_staff_workspace_enqueue()`) loads them when it prints the workspace. The browser-drawn
 * app (src/app/screens/conversations.php) loads the scripts on every app page load without any conversation's data,
 * so a visit to Messages in place never fetches one; `assets/js/cp-conv-page-host.js` starts them on the markup the
 * `conversations` resource answers and stops them when the person leaves.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueue workspace CSS/JS and the poller (when a thread is selected).
 *
 * @param int $conversation_id Selected conversation, or 0.
 * @return void
 */
function mankai_conv_staff_workspace_enqueue( $conversation_id ) {
	if ( ! function_exists( 'wp_enqueue_style' ) || ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return;
	}
	$ver = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '1';
	if ( function_exists( 'mankai_portal_get_asset_version' ) ) {
		$ver = (string) mankai_portal_get_asset_version( 'assets/css/surfaces/conversations-workspace.css', $ver );
	}
	$css_in_head = function_exists( 'wp_style_is' )
		&& ( wp_style_is( 'mankai-surfaces-conversations-workspace', 'enqueued' ) || wp_style_is( 'mankai-conv-workspace', 'enqueued' ) );
	if ( ! $css_in_head && function_exists( 'mankai_portal_staff_css_bundles_active' ) && mankai_portal_staff_css_bundles_active() ) {
		$route       = ! empty( $GLOBALS['mankai_admin_portal_current_route'] )
			? (string) $GLOBALS['mankai_admin_portal_current_route']
			: mankai_request_get_text( 'route' );
		$base        = function_exists( 'mankai_admin_portal_route_first_segment' )
			? mankai_admin_portal_route_first_segment( $route )
			: strtok( trim( strtolower( $route ), '/' ), '/' );
		$map         = function_exists( 'mankai_portal_get_staff_css_bundle_config' ) ? mankai_portal_get_staff_css_bundle_config() : null;
		$chunk       = ( is_array( $map ) && is_array( $map['routes'][ $base ] ?? null ) ) ? $map['routes'][ $base ] : array();
		$css_in_head = in_array( 'mankai-surfaces-conversations-workspace', $chunk, true );
	}
	if ( ! $css_in_head ) {
		if ( function_exists( 'mankai_conv_ui_enqueue_style' ) ) {
			mankai_conv_ui_enqueue_style();
		}
		if ( function_exists( 'mankai_conv_context_enqueue_assets' ) ) {
			mankai_conv_context_enqueue_assets();
		}
		// The Add a task dialog's frame (the staff bundles carry it in staff-overlays.css; the phone app loads it here).
		wp_enqueue_style( 'mankai-popups-shell-popup', plugins_url( 'assets/css/popups/shell-popup.css', MANKAI_PORTAL_FILE ), array(), $ver );
		wp_enqueue_style(
			'mankai-conv-workspace',
			plugins_url( 'assets/css/surfaces/conversations-workspace.css', MANKAI_PORTAL_FILE ),
			array( 'mankai-conv-ui', 'mankai-conv-context', 'mankai-popups-shell-popup' ),
			$ver
		);
	}
	$conversation_id = absint( $conversation_id );
	if ( $conversation_id && function_exists( 'mankai_conv_enqueue_poll_script' ) ) {
		mankai_conv_enqueue_poll_script( $conversation_id );
	} elseif ( function_exists( 'wp_enqueue_script' ) ) {
		$js_ver = $ver;
		if ( function_exists( 'mankai_portal_get_asset_version' ) ) {
			$js_ver = (string) mankai_portal_get_asset_version( 'assets/js/cp-conversation-poll.js', $ver );
		}
		wp_enqueue_script(
			'mankai-conversation-poll',
			plugins_url( 'assets/js/cp-conversation-poll.js', MANKAI_PORTAL_FILE ),
			array( mankai_conv_thread_pops_handle() ),
			$js_ver,
			true
		);
		if ( function_exists( 'wp_scripts' ) ) {
			$scripts = wp_scripts();
			if ( is_object( $scripts ) && method_exists( $scripts, 'add_data' ) ) {
				$scripts->add_data( 'mankai-conversation-poll', 'data', '' );
			}
		}
		wp_localize_script(
			'mankai-conversation-poll',
			'mankaiConversationPoll',
			array(
				'conversationId' => 0,
				'restRoot'       => function_exists( 'rest_url' ) ? esc_url_raw( rest_url( 'mankai-crm/v1/' ) ) : '',
				'nonce'          => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '',
				'csrf'           => '',
			)
		);
	}
	mankai_conv_staff_workspace_enqueue_scripts( $ver );
}

/**
 * The version string of one of the workspace's script files.
 *
 * @param string $rel Path from the plugin folder.
 * @param string $ver The plugin's version, when the file has none of its own.
 * @return string
 */
function mankai_conv_staff_workspace_asset_ver( $rel, $ver ) {
	return function_exists( 'mankai_portal_get_asset_version' ) ? (string) mankai_portal_get_asset_version( $rel, $ver ) : $ver;
}

/**
 * The scripts that run the workspace once its poller is queued: the host that starts and stops them, and the workspace
 * script itself (its draft scripts are queued by staff-draft.php, which waits for this one).
 *
 * @param string $ver The plugin's version.
 * @return void
 */
function mankai_conv_staff_workspace_enqueue_scripts( $ver ) {
	$host = 'assets/js/cp-conv-page-host.js';
	$work = 'assets/js/cp-conv-staff-workspace.js';
	wp_enqueue_script( 'mankai-conv-page-host', plugins_url( $host, MANKAI_PORTAL_FILE ), array(), mankai_conv_staff_workspace_asset_ver( $host, $ver ), true );
	wp_enqueue_script(
		'mankai-conv-staff-workspace',
		plugins_url( $work, MANKAI_PORTAL_FILE ),
		array( 'mankai-conversation-poll', 'mankai-conv-page-host' ),
		mankai_conv_staff_workspace_asset_ver( $work, $ver ),
		true
	);
}

/**
 * Loads the workspace's scripts on a page the browser draws (the `conversations` reused script, src/app/screen-data.php):
 * the poller without a conversation, the workspace script and its draft scripts, and the host, so that a visit in
 * place has them all. The staff listener (cp-conv-listener.js) stays queued, as on every CRM screen: it keeps the
 * badge and the new-message cards while Messages shows, as it does on the PHP page when a thread is opened in place.
 *
 * @return void
 */
function mankai_conv_staff_workspace_enqueue_app() {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) || ! function_exists( 'mankai_conv_user_is_staff' ) || ! mankai_conv_user_is_staff() ) {
		return;
	}
	$ver  = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '1';
	$poll = 'assets/js/cp-conversation-poll.js';
	wp_enqueue_script( 'mankai-conversation-poll', plugins_url( $poll, MANKAI_PORTAL_FILE ), array( mankai_conv_thread_pops_handle() ), mankai_conv_staff_workspace_asset_ver( $poll, $ver ), true );
	wp_localize_script( 'mankai-conversation-poll', 'mankaiConversationPoll', mankai_conv_staff_workspace_poll_data( 0 ) );
	mankai_conv_staff_workspace_enqueue_scripts( $ver );
	if ( function_exists( 'mankai_conv_staff_draft_enqueue' ) ) {
		mankai_conv_staff_draft_enqueue();
	}
}

/**
 * What the poller is given: the REST address and nonce, and the open conversation's number and token (0 and none
 * while the list shows).
 *
 * @param int $conversation_id The conversation, or 0.
 * @return array<string,mixed>
 */
function mankai_conv_staff_workspace_poll_data( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	return array(
		'conversationId' => $conversation_id,
		'restRoot'       => esc_url_raw( rest_url( 'mankai-crm/v1/' ) ),
		'nonce'          => wp_create_nonce( 'wp_rest' ),
		'csrf'           => $conversation_id && function_exists( 'mankai_conv_csrf_token' ) ? mankai_conv_csrf_token( $conversation_id ) : '',
		'surface'        => '',
	);
}
