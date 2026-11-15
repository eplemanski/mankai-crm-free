<?php
/**
 * Resource `sessions`: the Sessions workspace (route `sessions`, src/features/sessions/workspace-provider.php and
 * src/features/workspace/) as data. The rail's rows are the workspace's own (mankai_workspace_sessions_row_parts(),
 * what the PHP row prints), in its order, under its headings; the selected session's view, its side panels and the
 * panel root stay server-made (CONTRACT.md section 5e), the panels through the functions the entity panel endpoint
 * calls (src/features/clients/entity-panel-ajax.php).
 *
 * The writes are what the PHP workspace's script did on the session view, each through the function its handler
 * calls: the Notes panel's save, the gallery card's Deliver and the custom workflow panel's Run. Each names the
 * session and carries the version its view was drawn with; an older one answers `conflict`.
 *
 * The counts on the view tabs and the attention filters a link may carry follow different rules today
 * (mankai_workspace_sessions_counts() against the list's query): the answer gives what the PHP page shows, both.
 *
 * Read only when one of its operations is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The request readers (unslashed and cleaned where they are read).
require_once dirname( __DIR__, 2 ) . '/core/request-input.php';

/**
 * Permission for the list, the view and the words: staff.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_sessions_may_view( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * Permission for anything about one session: staff with access to it (a session that is not there is the
 * operation's own `not_found`).
 *
 * @param array<string,mixed> $args The operation's arguments (`id`).
 * @return bool
 */
function mankai_app_sessions_may_touch( array $args ) {
	$id = (int) ( $args['id'] ?? 0 );
	if ( ! mankai_app_is_staff() || $id < 1 ) {
		return false;
	}
	return ! mankai_app_sessions_post( $id ) || mankai_portal_user_can_staff_access_entity( get_current_user_id(), $id );
}

/**
 * The sessions workspace's provider.
 *
 * @return array<string,mixed>
 */
function mankai_app_sessions_provider() {
	// The parts of its pane the browser draws from data (src/app/workspace-parts.php).
	return array( 'part_shapers' => 'mankai_app_sessions_part_shapers' ) + (array) mankai_workspace_get_provider( 'session' );
}

/**
 * A session's post, when the ID is one.
 *
 * @param int $id Post ID.
 * @return WP_Post|null
 */
function mankai_app_sessions_post( $id ) {
	$post = get_post( (int) $id );
	return ( $post instanceof WP_Post && MANKAI_PORTAL_SESSION_CPT === $post->post_type ) ? $post : null;
}

/**
 * A session's version: changes whenever the post or any of its stored values does.
 *
 * @param int $id Session ID.
 * @return string
 */
function mankai_app_session_version( $id ) {
	$post = mankai_app_sessions_post( (int) $id );
	return $post ? mankai_app_version_of( array( $post->post_modified_gmt, $post->post_title, get_post_meta( (int) $id ) ) ) : '';
}

/**
 * Words PHP prints through esc_html(), which leaves the entities WordPress put in a title as they are: the text the
 * page shows.
 *
 * @param string $text Text that may hold entities (get_the_title()).
 * @return string
 */
function mankai_app_sessions_text( $text ) {
	return html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/**
 * One row of the rail, from what the PHP row prints (mankai_workspace_sessions_row_parts()).
 *
 * @param int                 $id    Session ID.
 * @param array<string,mixed> $state Workspace state.
 * @return array<string,mixed>|null
 */
function mankai_app_shape_sessions_row( $id, array $state ) {
	if ( ! mankai_app_sessions_post( (int) $id ) ) {
		return null;
	}
	$row = mankai_workspace_sessions_row_parts( (int) $id, $state );
	return array(
		'id'     => (int) $row['id'],
		'url'    => mankai_app_url( $row['url'] ),
		'title'  => mankai_app_sessions_text( $row['title'] ),
		'client' => mankai_app_sessions_text( $row['client'] ),
		'time'   => (string) $row['time'],
		'dot'    => (string) $row['dot'],
		'date'   => mankai_workspace_row_date_col_parts( $row['date'] ),
	);
}

/**
 * `list`: one page of the rail.
 *
 * @param array<string,mixed> $args mankai_app_ws_args().
 * @return array<string,mixed>
 */
function mankai_app_sessions_op_list( array $args ) {
	return mankai_app_ws_list( mankai_app_sessions_provider(), $args, 'mankai_app_shape_sessions_row' );
}

/**
 * The work chrome's words for the open session: its title (the route's title with none), and its status pill
 * (mankai_workspace_render_sessions_work_chrome()).
 *
 * @param int $id Session ID (0: none open).
 * @return array{title:string,status:array{key:string,label:string,tone:string}}
 */
function mankai_app_shape_sessions_chrome( $id ) {
	$route = (string) mankai_admin_portal_get_route_title( 'sessions' );
	$out   = array(
		'title'  => $route,
		'status' => array(
			'key'   => '',
			'label' => '',
			'tone'  => '',
		),
	);
	if ( $id < 1 ) {
		return $out;
	}
	$meta  = mankai_workspace_sessions_header_meta( (int) $id );
	$title = (string) mankai_workspace_record_title( mankai_app_sessions_provider(), (int) $id );
	$key   = sanitize_key( (string) ( $meta['status'] ?? '' ) );

	$out['title']  = '' !== $title ? mankai_app_sessions_text( $title ) : $route;
	$out['status'] = array(
		'key'   => $key,
		'label' => trim( (string) ( $meta['status_label'] ?? '' ) ),
		'tone'  => '' !== $key ? (string) mankai_session_status_to_v2_variant( $key ) : '',
	);
	return $out;
}

/**
 * `pane`: the selected session's view (or the first-run welcome), server-made, with the chrome's words.
 *
 * @param array<string,mixed> $args mankai_app_ws_args().
 * @return array<string,mixed>
 */
function mankai_app_sessions_op_pane( array $args ) {
	// The view's links carry the list's filters as the AJAX detail's do (mankai_portal_sessions_list_context_query()
	// reads them from the request): the address's filters stand in for the request while the view is drawn.
	$put = array();
	foreach ( array( 'cp_view', 'cp_filter_status', 'cp_filter_action', 'cp_search' ) as $key ) {
		if ( '' !== (string) ( $args[ $key ] ?? '' ) ) {
			$put[ $key ] = wp_slash( (string) $args[ $key ] );
		}
	}
	$keep = mankai_request_get_swap( $put );
	// A read never forgets a one-time banner (the post-sign banner, src/features/doc-templates/post-sign-banner.php):
	// the screen forgets it with `notices_seen` once it has drawn it.
	$GLOBALS['mankai_app_sessions_reading'] = true;
	try {
		$answer = mankai_app_ws_pane( mankai_app_sessions_provider(), $args, 'mankai_app_session_version' );
	} finally {
		mankai_request_get_restore( $keep ); // The request as it was.
		unset( $GLOBALS['mankai_app_sessions_reading'] );
	}
	if ( ! empty( $answer['ok'] ) ) {
		$answer['meta']['chrome'] = mankai_app_shape_sessions_chrome( (int) $answer['data']['id'] );
	}
	return $answer;
}

/**
 * `panels`: the panel root, server-made.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_sessions_op_panels( array $args ) {
	unset( $args );
	return mankai_app_ws_panels( mankai_app_sessions_provider() );
}

/**
 * `panel`: one of the session's side panels, as the entity panel endpoint prints it, for the same panels it allows.
 *
 * @param array<string,mixed> $args id, panel, panel_arg.
 * @return array<string,mixed> `{ id, html, scripts }`, or the refusal.
 */
function mankai_app_sessions_op_panel( array $args ) {
	$id = (int) ( $args['id'] ?? 0 );
	mankai_app_ws_prepare( mankai_app_sessions_provider() );
	if ( ! mankai_app_sessions_post( $id ) ) {
		return mankai_app_fail( 'not_found' );
	}
	return mankai_app_ws_side_panel( 'session', $id, (string) ( $args['panel'] ?? '' ), (string) ( $args['panel_arg'] ?? '' ) );
}

/**
 * `strings`: the rail's words, the panel titles and what the view's actions say (the words cp-workspace.js shows).
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_sessions_op_strings( array $args ) {
	unset( $args );
	$provider = mankai_app_sessions_provider();
	$words    = mankai_app_ws_strings( $provider ) + mankai_app_sessions_action_words() + mankai_app_sessions_view_words() + mankai_app_sessions_value_words() + mankai_app_sessions_new_words();
	foreach ( (array) $provider['panel_titles'] as $key => $title ) {
		$words[ 'panel_' . $key ] = (string) $title;
	}
	return mankai_app_ok(
		$words,
		array(
			'writes' => mankai_app_resource_writes( 'sessions' ),
			'panels' => array_keys( (array) $provider['panel_titles'] ),
			'choice' => mankai_app_sessions_new_choice(),
		)
	);
}

require_once __DIR__ . '/sessions-parts.php';
require_once __DIR__ . '/sessions-parts-rows.php';
require_once __DIR__ . '/sessions-parts-orders.php';
require_once __DIR__ . '/sessions-parts-value.php';
require_once __DIR__ . '/sessions-parts-balance-choice.php';
require_once __DIR__ . '/sessions-parts-status.php';
require_once __DIR__ . '/sessions-parts-menu.php';
require_once __DIR__ . '/sessions-parts-reassign.php';
require_once __DIR__ . '/sessions-words.php';
require_once __DIR__ . '/sessions-writes.php';
