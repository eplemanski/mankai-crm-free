<?php
/**
 * Telling the studio: an email when a connected app's draft waits for approval or a new app asks to connect, and
 * "Approvals waiting" on the Overview's to-do list.
 *
 * - The emails go to the studio's address (Settings > Email), at most one an hour about drafts, and only while
 *   "Email me" is on under Settings > AI and apps (on unless turned off). They say what waits and link to the page;
 *   they never hold a client's words, only the draft's one-line summary.
 * - The to-do group reads only an autoloaded count until something waits (approvals.php).
 *
 * Read on every request (boot.php adds the hooks); everything here is small.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The address of a settings page.
 *
 * @param string $slug The page's slug.
 * @return string
 */
function mankai_api_settings_url( $slug ) {
	return function_exists( 'mankai_admin_portal_url' )
		? mankai_admin_portal_url( 'settings', array( 'cps_tab' => sanitize_key( (string) $slug ) ) )
		: admin_url( 'admin.php?page=mankai' );
}

/**
 * Whether the studio wants these emails, and where they go ('' for nowhere).
 *
 * @return string
 */
function mankai_api_notify_address() {
	if ( ! function_exists( 'mankai_api_permissions' ) || ! mankai_api_permissions()['emails'] ) {
		return '';
	}
	$to = function_exists( 'mankai_portal_studio_email' ) ? (string) mankai_portal_studio_email() : (string) get_option( 'admin_email', '' );
	return is_email( $to ) ? $to : '';
}

/**
 * A draft waits (`mankai_api_approval_waiting`): email the studio, at most once an hour.
 *
 * @param array<string,mixed> $item The draft.
 * @return bool Whether an email went.
 */
function mankai_api_notify_approval_waiting( $item ) {
	$to = mankai_api_notify_address();
	if ( '' === $to || ! is_array( $item ) || false !== get_transient( 'mankai_api_mail_approvals' ) ) {
		return false;
	}
	set_transient( 'mankai_api_mail_approvals', 1, HOUR_IN_SECONDS );
	$app = sanitize_text_field( (string) ( $item['app'] ?? '' ) );
	/* translators: %s: the connected app's name, such as "Claude". */
	$subject = sprintf( __( '%s is waiting for your approval', 'mankai-crm' ), $app );
	$body    = implode(
		"\n\n",
		array(
			/* translators: %s: the connected app's name. */
			sprintf( __( '%s wants to do something that needs your yes first:', 'mankai-crm' ), $app ),
			sanitize_text_field( (string) ( $item['summary'] ?? '' ) ),
			__( 'Nothing is sent until you approve it. Look it over, change it if you like, then send it or not:', 'mankai-crm' ),
			mankai_api_settings_url( 'approvals' ),
			__( 'You get at most one of these emails an hour. Turn them off under Settings > AI and apps.', 'mankai-crm' ),
		)
	);
	return (bool) wp_mail( $to, $subject, $body );
}

/**
 * A new app asks to connect (`mankai_api_connection_asked`): email the studio.
 *
 * @param array<string,mixed> $connection The connection, pending.
 * @return bool Whether an email went.
 */
function mankai_api_notify_connection_asked( $connection ) {
	$to = mankai_api_notify_address();
	if ( '' === $to || ! is_array( $connection ) ) {
		return false;
	}
	$name = sanitize_text_field( (string) ( $connection['name'] ?? '' ) );
	/* translators: %s: the app's name. */
	$subject = sprintf( __( '%s asks to connect to your studio', 'mankai-crm' ), $name );
	$body    = implode(
		"\n\n",
		array(
			/* translators: %s: the app's name. */
			sprintf( __( 'An app called "%s" asked to connect to Mankai. It can see and do nothing until you approve it and choose what it may touch.', 'mankai-crm' ), $name ),
			__( 'If you did not set this up, leave it waiting or remove it:', 'mankai-crm' ),
			mankai_api_settings_url( 'connected-apps' ),
		)
	);
	return (bool) wp_mail( $to, $subject, $body );
}

/**
 * "Approvals waiting" on the Overview's to-do list (`mankai_dashboard_overview_todo_groups`).
 *
 * @param mixed $groups The list's groups.
 * @param int   $limit  Rows each group is asked for.
 * @return array<string,array<string,mixed>>
 */
function mankai_api_todo_approvals( $groups, $limit = 0 ) {
	$groups = is_array( $groups ) ? $groups : array();
	if ( (int) get_option( 'mankai_api_approvals_waiting', 0 ) < 1 || ! current_user_can( 'manage_options' ) ) {
		return $groups;
	}
	mankai_api_load();
	$waiting = mankai_api_approvals_waiting();
	if ( ! $waiting ) {
		return $groups;
	}
	$rows = array();
	foreach ( array_slice( $waiting, 0, (int) $limit > 0 ? (int) $limit : 5 ) as $item ) {
		$rows[] = array(
			'id'          => 'approval_' . $item['id'],
			'entity_type' => 'approval',
			'entity_id'   => 0,
			'icon'        => 'message',
			'tone'        => 'violet',
			'title'       => (string) $item['summary'],
			/* translators: %s: the connected app's name. */
			'sub'         => sprintf( __( 'Drafted by %s', 'mankai-crm' ), $item['app'] ),
			'who'         => (string) $item['app'],
			'client_id'   => mankai_api_input_client_id( (array) $item['input'] ),
			'pill'        => array( 'amber', __( 'Waiting', 'mankai-crm' ) ),
			'url'         => mankai_api_settings_url( 'approvals' ),
		);
	}
	$groups['approvals'] = array(
		'key'      => 'approvals',
		'label'    => __( 'Approvals waiting', 'mankai-crm' ),
		'count'    => count( $waiting ),
		'rows'     => $rows,
		'more_url' => mankai_api_settings_url( 'approvals' ),
	);
	return $groups;
}

add_action( 'mankai_api_approval_waiting', 'mankai_api_notify_approval_waiting' );
add_action( 'mankai_api_connection_asked', 'mankai_api_notify_connection_asked' );
add_filter( 'mankai_dashboard_overview_todo_groups', 'mankai_api_todo_approvals', 20, 2 );
