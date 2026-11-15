<?php
/**
 * Clients Workspace - data layer.
 *
 * Clients are WP users (plus email-only leads from the leads CPT), not posts,
 * so this file supplies the record-source callbacks the shared workspace shell
 * exposes: snapshot-backed paging, counts, grouping, and row rendering.
 *
 * The snapshot is a 60s transient combining the directory classification
 * (Client vs Lead), the batch list metrics (revenue / outstanding / activity /
 * risk flags), conversation attention, and upcoming-session lookups - one heavy
 * pass per minute serving both the navigator counts and every list page.
 * Invalidated via mankai_workspace_invalidate_counts('client') hooks.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Transient key for the clients list snapshot.
 */
const MANKAI_WS_CLIENT_SNAPSHOT_KEY = 'mankai_ws_client_snapshot_v1';

/**
 * Drop the cached snapshot (called from mankai_workspace_invalidate_counts).
 */
function mankai_workspace_clients_invalidate_snapshot() {
	delete_transient( MANKAI_WS_CLIENT_SNAPSHOT_KEY );
	unset( $GLOBALS['mankai_ws_client_snapshot'] );
	// The Overview's To do card keeps its New inquiries (people with a lead in the New stage) for ten minutes.
	if ( function_exists( 'mankai_dashboard_overview_todo_cache_clear' ) ) {
		mankai_dashboard_overview_todo_cache_clear();
	}
}

/**
 * Ordered client directory snapshot (alphabetical), cached 60s.
 *
 * Each record:
 *  - user rows: { t:'u', id, n(name), e(email), p(phone), type('client'|'lead'),
 *                 rev(float), due(float), ts(last activity), att(string[] ordered
 *                 attention keys), up('Y-m-d' next session or ''), overdue(bool) }
 *  - email-only lead rows: { t:'l', id(lead post ID), n, e }
 *
 * @param bool $force Skip the transient.
 * @return array{records:array<int,array>,built:int}
 */
function mankai_workspace_clients_snapshot( $force = false ) {
	if ( ! $force && isset( $GLOBALS['mankai_ws_client_snapshot'] ) ) {
		return $GLOBALS['mankai_ws_client_snapshot'];
	}
	if ( ! $force ) {
		$cached = get_transient( MANKAI_WS_CLIENT_SNAPSHOT_KEY );
		if ( is_array( $cached ) && isset( $cached['records'] ) ) {
			$GLOBALS['mankai_ws_client_snapshot'] = $cached;
			return $cached;
		}
	}

	$classified = function_exists( 'mankai_admin_portal_classify_users' ) ? mankai_admin_portal_classify_users() : array();
	$classified = function_exists( 'mankai_admin_portal_append_email_only_leads' ) ? mankai_admin_portal_append_email_only_leads( $classified ) : $classified;

	$uids = array();
	foreach ( $classified as $row ) {
		if ( empty( $row['is_email_only_lead'] ) && ! empty( $row['user'] ) && $row['user'] instanceof WP_User ) {
			$uids[] = (int) $row['user']->ID;
		}
	}

	$metrics = ( function_exists( 'mankai_admin_portal_client_list_metrics_for_uids' ) && ! empty( $uids ) )
		? mankai_admin_portal_client_list_metrics_for_uids( $uids )
		: array();

	$upcoming = mankai_workspace_clients_upcoming_session_map();
	$convo    = mankai_workspace_clients_conversation_attention_map();

	$now          = current_time( 'timestamp' );
	$inactive_cut = strtotime( '-90 days', $now );

	$records = array();
	foreach ( $classified as $row ) {
		if ( ! empty( $row['is_email_only_lead'] ) ) {
			$lead_id     = (int) $row['lead_id'];
			$lead_status = sanitize_key( (string) get_post_meta( $lead_id, 'mankai_lead_status', true ) );
			if ( '' === $lead_status ) {
				$lead_status = 'new';
			}
			$records[] = array(
				't'      => 'l',
				'id'     => $lead_id,
				'n'      => (string) $row['lead_name'],
				'e'      => (string) $row['lead_email'],
				'status' => $lead_status,
			);
			continue;
		}
		if ( empty( $row['user'] ) || ! ( $row['user'] instanceof WP_User ) ) {
			continue;
		}
		$user = $row['user'];
		$uid  = (int) $user->ID;
		$m    = isset( $metrics[ $uid ] ) ? $metrics[ $uid ] : array();

		$name = trim( (string) $user->first_name . ' ' . (string) $user->last_name );
		if ( '' === $name ) {
			$name = (string) $user->display_name;
		}

		$ts  = isset( $m['last_activity_ts'] ) ? (int) $m['last_activity_ts'] : 0;
		$up  = isset( $upcoming[ $uid ] ) ? (string) $upcoming[ $uid ] : '';
		$att = array();
		if ( ! empty( $m['has_overdue'] ) ) {
			$att[] = 'overdue';
		}
		if ( ! empty( $convo[ $uid ] ) ) {
			$att[] = 'waiting_on_you';
		}
		if ( ! empty( $m['has_open_balance'] ) && empty( $m['has_overdue'] ) ) {
			$att[] = 'outstanding';
		}
		if ( '' !== $up ) {
			$att[] = 'upcoming_session';
		}
		if ( $ts > 0 && $ts < $inactive_cut ) {
			$att[] = 'inactive';
		}

		$records[] = array(
			't'    => 'u',
			'id'   => $uid,
			'n'    => $name,
			'e'    => (string) $user->user_email,
			'p'    => mankai_portal_user_phone( $uid ),
			'type' => ( 'Client' === ( $row['type'] ?? '' ) ) ? 'client' : 'lead',
			'rev'  => isset( $m['total_revenue'] ) ? (float) $m['total_revenue'] : 0.0,
			'due'  => isset( $m['outstanding'] ) ? (float) $m['outstanding'] : 0.0,
			'ts'   => $ts,
			'att'  => $att,
			'up'   => $up,
		);
	}

	usort(
		$records,
		static function ( $a, $b ) {
			return strcasecmp( (string) $a['n'], (string) $b['n'] );
		}
	);

	$snapshot = array(
		'records' => $records,
		'built'   => microtime( true ),
	);
	set_transient( MANKAI_WS_CLIENT_SNAPSHOT_KEY, $snapshot, 60 );
	$GLOBALS['mankai_ws_client_snapshot'] = $snapshot;

	return $snapshot;
}

/**
 * Maps each client user ID to the date (Y-m-d) of their next upcoming session.
 *
 * Cancelled and no-show sessions are skipped.
 *
 * @return array<int,string> Next session date, keyed by client user ID.
 */
function mankai_workspace_clients_upcoming_session_map() {
	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		return array();
	}
	$ids = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_SESSION_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 2000,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => 'mankai_session_date',
			'orderby'        => 'meta_value',
			'order'          => 'ASC',
			'meta_query'     => array(
				array(
					'key'     => 'mankai_session_date',
					'value'   => current_time( 'Y-m-d' ),
					'compare' => '>=',
					'type'    => 'DATE',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => 'mankai_session_status',
						'value'   => array( 'cancelled', 'canceled', 'no_show' ),
						'compare' => 'NOT IN',
					),
					array(
						'key'     => 'mankai_session_status',
						'compare' => 'NOT EXISTS',
					),
				),
			),
		)
	);
	if ( empty( $ids ) ) {
		return array();
	}
	update_meta_cache( 'post', $ids );

	$map = array();
	foreach ( $ids as $sid ) {
		$uid = absint( get_post_meta( $sid, 'mankai_client_user_id', true ) );
		if ( $uid && ! isset( $map[ $uid ] ) ) {
			$map[ $uid ] = (string) get_post_meta( $sid, 'mankai_session_date', true );
		}
	}
	return $map;
}

/**
 * Maps each client user ID to true when an open conversation is waiting on the photographer.
 *
 * @return array<int,bool> True, keyed by client user ID.
 */
function mankai_workspace_clients_conversation_attention_map() {
	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return array();
	}
	global $wpdb;
	$table = mankai_conv_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT contact_id FROM %i
			 WHERE deleted_at IS NULL AND merged_into_conversation_id = 0
			   AND status = 'open'
			   AND last_client_at IS NOT NULL
			   AND ( last_staff_at IS NULL OR last_client_at > last_staff_at )",
			$table
		)
	);
	$map  = array();
	foreach ( (array) $rows as $row ) {
		$contact = function_exists( 'mankai_contact_get' ) ? mankai_contact_get( (int) $row->contact_id ) : null;
		if ( ! is_array( $contact ) ) {
			continue;
		}
		$uid = absint( $contact['wp_user_id'] ?? 0 );
		if ( $uid > 0 ) {
			$map[ $uid ] = true;
		}
	}
	return $map;
}

/**
 * Look up one snapshot record by workspace row ID (positive = user, negative = email-only lead).
 *
 * @param int $id Row ID.
 * @return array|null
 */
function mankai_workspace_clients_snapshot_record( $id ) {
	static $map   = null;
	static $built = 0;

	$snapshot = mankai_workspace_clients_snapshot();
	if ( null === $map || $built !== $snapshot['built'] ) {
		$built = $snapshot['built'];
		$map   = array();
		foreach ( $snapshot['records'] as $rec ) {
			$key         = ( 'l' === $rec['t'] ) ? -absint( $rec['id'] ) : absint( $rec['id'] );
			$map[ $key ] = $rec;
		}
	}
	return isset( $map[ (int) $id ] ) ? $map[ (int) $id ] : null;
}

/**
 * Filter snapshot records for a workspace state.
 *
 * @param array $state Workspace state.
 * @return array<int,array>
 */
function mankai_workspace_clients_filtered_records( array $state ) {
	$snapshot = mankai_workspace_clients_snapshot();
	$records  = $snapshot['records'];

	$view = $state['view'];
	if ( 'clients' === $view ) {
		$records = array_filter(
			$records,
			static function ( $r ) {
				return 'u' === $r['t'] && 'client' === $r['type'];
			}
		);
	} elseif ( 'leads' === $view ) {
		$records = array_filter(
			$records,
			static function ( $r ) {
				return 'l' === $r['t'] || ( 'u' === $r['t'] && 'lead' === $r['type'] );
			}
		);
	}

	if ( '' !== $state['attention'] ) {
		$key     = $state['attention'];
		$records = array_filter(
			$records,
			static function ( $r ) use ( $key ) {
				return 'u' === $r['t'] && in_array( $key, (array) $r['att'], true );
			}
		);
	}

	if ( '' !== $state['search'] ) {
		$q       = function_exists( 'mb_strtolower' ) ? mb_strtolower( $state['search'] ) : strtolower( $state['search'] );
		$records = array_filter(
			$records,
			static function ( $r ) use ( $q ) {
				$hay = $r['n'] . ' ' . $r['e'] . ' ' . ( $r['p'] ?? '' );
				$hay = function_exists( 'mb_strtolower' ) ? mb_strtolower( $hay ) : strtolower( $hay );
				return false !== strpos( $hay, $q );
			}
		);
	}

	return array_values( $records );
}

/**
 * Workspace query_page callback: one page of row IDs (+ has_more).
 * User rows are positive user IDs; email-only lead rows are negative lead IDs.
 *
 * @param array $state  Workspace state.
 * @param int   $limit  Page size.
 * @param int   $offset Rows already shown.
 * @return array{ids:array<int>,has_more:bool}
 */
function mankai_workspace_clients_query_page( array $state, $limit, $offset ) {
	$records = mankai_workspace_clients_filtered_records( $state );
	$slice   = array_slice( $records, $offset, $limit + 1 );

	$has_more = count( $slice ) > $limit;
	if ( $has_more ) {
		$slice = array_slice( $slice, 0, $limit );
	}

	$ids   = array();
	$prime = array();
	foreach ( $slice as $rec ) {
		if ( 'l' === $rec['t'] ) {
			$ids[] = -absint( $rec['id'] );
		} else {
			$ids[]   = absint( $rec['id'] );
			$prime[] = absint( $rec['id'] );
		}
	}
	if ( ! empty( $prime ) ) {
		get_users(
			array(
				'include' => $prime,
				'fields'  => 'all',
			)
		);
	}

	return array(
		'ids'      => $ids,
		'has_more' => $has_more,
	);
}

/**
 * Navigator counts for the clients workspace (derived from the snapshot).
 *
 * @return array{views:array,statuses:array,attention:array,attention_distinct:int}
 */
function mankai_workspace_clients_counts() {
	$snapshot = mankai_workspace_clients_snapshot();

	$views              = array(
		'all'     => 0,
		'clients' => 0,
		'leads'   => 0,
	);
	$attention          = array(
		'overdue'          => 0,
		'waiting_on_you'   => 0,
		'outstanding'      => 0,
		'upcoming_session' => 0,
		'inactive'         => 0,
	);
	$attention_distinct = 0;

	foreach ( $snapshot['records'] as $rec ) {
		++$views['all'];
		if ( 'l' === $rec['t'] ) {
			++$views['leads'];
			continue;
		}
		if ( 'client' === $rec['type'] ) {
			++$views['clients'];
		} else {
			++$views['leads'];
		}
		$flagged = false;
		foreach ( (array) $rec['att'] as $key ) {
			if ( isset( $attention[ $key ] ) ) {
				++$attention[ $key ];
				$flagged = true;
			}
		}
		if ( $flagged ) {
			++$attention_distinct;
		}
	}

	$statuses = array();
	return compact( 'views', 'statuses', 'attention', 'attention_distinct' );
}

/**
 * Alphabet group label for client rows ("A", "B", … "#").
 *
 * @param array $provider Provider config (unused).
 * @param array $state    Workspace state (unused).
 * @param int   $id       Row ID.
 * @return string
 */
function mankai_workspace_clients_row_group( array $provider, array $state, $id ) {
	unset( $provider, $state );
	$rec = mankai_workspace_clients_snapshot_record( $id );
	if ( ! $rec ) {
		return '';
	}
	$first = function_exists( 'mb_substr' ) ? mb_substr( trim( (string) $rec['n'] ), 0, 1 ) : substr( trim( (string) $rec['n'] ), 0, 1 );
	$first = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $first ) : strtoupper( $first );
	if ( '' === $first || ! preg_match( '/\p{L}/u', $first ) ) {
		return '#';
	}
	return $first;
}

/**
 * Relative "last activity" label ("2d ago" style, coarse).
 *
 * @param int $ts Timestamp (site time).
 * @return string
 */
function mankai_workspace_clients_activity_label( $ts ) {
	$ts = (int) $ts;
	if ( $ts <= 0 ) {
		return '';
	}
	return sprintf(
		/* translators: %s: human time diff */
		__( '%s ago', 'mankai-crm' ),
		human_time_diff( $ts, current_time( 'timestamp' ) )
	);
}

/**
 * Avatar / initials cell for a client row.
 *
 * @param int    $uid  User ID (0 for email-only leads).
 * @param string $name Display name for initials.
 * @return string
 */
function mankai_workspace_clients_render_avatar( $uid, $name ) {
	$inner = function_exists( 'mankai_ui_person_avatar' )
		? mankai_ui_person_avatar( (int) $uid, (string) $name )
		: '';
	return '<span class="cp-ws-row__avatar" aria-hidden="true">' . $inner . '</span>';
}

/**
 * One-line answer to "what is going on with this person overall?".
 *
 * @param array $rec Snapshot record.
 * @return array{text:string,tone:string} Tone: danger|warn|info|ok|muted.
 */
function mankai_workspace_clients_row_story( array $rec ) {
	$currency = function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD';
	$tol      = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;

	// Email-only lead: pipeline stage.
	if ( 'l' === $rec['t'] ) {
		$status = isset( $rec['status'] ) ? (string) $rec['status'] : 'new';
		$label  = ( defined( 'MANKAI_LEAD_STATUSES' ) && isset( MANKAI_LEAD_STATUSES[ $status ] ) )
			? MANKAI_LEAD_STATUSES[ $status ]
			: ucwords( str_replace( '_', ' ', $status ) );
		return array(
			'text' => sprintf( /* translators: %s: lead pipeline stage */ __( '%s lead · No account yet', 'mankai-crm' ), $label ),
			'tone' => 'new' === $status ? 'info' : 'muted',
		);
	}

	$att = (array) $rec['att'];
	$due = (float) $rec['due'];
	$rev = (float) $rec['rev'];

	$due_lbl = $due > $tol
		? sprintf( /* translators: %s: money amount */ __( '%s due', 'mankai-crm' ), mankai_workspace_money_short( $due, $currency ) )
		: '';

	if ( in_array( 'overdue', $att, true ) ) {
		return array(
			'text' => $due_lbl
				? sprintf( /* translators: %s: money due */ __( 'Payment overdue · %s', 'mankai-crm' ), $due_lbl )
				: __( 'Payment overdue', 'mankai-crm' ),
			'tone' => 'danger',
		);
	}
	if ( in_array( 'waiting_on_you', $att, true ) ) {
		return array(
			'text' => $due_lbl
				? sprintf( /* translators: %s: money due */ __( 'Waiting on your reply · %s', 'mankai-crm' ), $due_lbl )
				: __( 'Waiting on your reply', 'mankai-crm' ),
			'tone' => 'warn',
		);
	}
	if ( in_array( 'upcoming_session', $att, true ) && '' !== $rec['up'] ) {
		$when = date_i18n( 'M j', strtotime( $rec['up'] ) );
		return array(
			'text' => $due_lbl
				? sprintf( /* translators: 1: date, 2: money due */ __( 'Session %1$s · %2$s', 'mankai-crm' ), $when, $due_lbl )
				: sprintf( /* translators: %s: date */ __( 'Session %s coming up', 'mankai-crm' ), $when ),
			'tone' => 'info',
		);
	}
	if ( in_array( 'outstanding', $att, true ) && $due_lbl ) {
		return array(
			'text' => sprintf( /* translators: %s: money due */ __( 'Open balance · %s', 'mankai-crm' ), $due_lbl ),
			'tone' => 'warn',
		);
	}

	if ( 'client' === $rec['type'] ) {
		if ( $rev > $tol ) {
			return array(
				'text' => sprintf( /* translators: %s: lifetime revenue */ __( 'Nothing pending · %s lifetime', 'mankai-crm' ), mankai_workspace_money_short( $rev, $currency ) ),
				'tone' => 'ok',
			);
		}
		return array(
			'text' => __( 'Nothing pending', 'mankai-crm' ),
			'tone' => 'ok',
		);
	}

	return array(
		'text' => __( 'No work yet', 'mankai-crm' ),
		'tone' => 'muted',
	);
}

/**
 * One client list row. Positive IDs are WP users; negative IDs are email-only
 * leads - both open inside the workspace pane.
 *
 * @param int   $id    Row ID.
 * @param array $state Workspace state.
 * @return string
 */
function mankai_workspace_clients_render_row( $id, array $state ) {
	$rec = mankai_workspace_clients_snapshot_record( $id );
	if ( ! $rec ) {
		return '';
	}

	$min   = array(
		'entity' => 'client',
		'route'  => 'users',
	);
	$story = mankai_workspace_clients_row_story( $rec );

	// ── Email-only lead: workspace selection in the negative namespace. ──
	if ( 'l' === $rec['t'] ) {
		$lead_id              = absint( $rec['id'] );
		$args                 = mankai_workspace_state_query_args( array( 'default_view' => 'all' ), $state );
		$args['cp_view_lead'] = $lead_id;
		$url                  = mankai_workspace_url( $min, $args );
		$selected             = ( (int) $state['id'] === -$lead_id );

		$html  = '<a class="cp-ws-row cp-ws-row--client cp-ws-row--lead-noaccount' . ( $selected ? ' is-active' : '' ) . '" role="listitem" href="' . esc_url( $url ) . '" data-ws-row="' . esc_attr( (string) ( -$lead_id ) ) . '"' . ( $selected ? ' aria-current="true"' : '' ) . '>';
		$html .= mankai_workspace_clients_render_avatar( 0, $rec['n'] );
		$html .= '<span class="cp-ws-row__body">';
		$html .= '<span class="cp-ws-row__titlerow"><span class="cp-ws-row__title">' . esc_html( $rec['n'] ) . '</span>';
		$html .= '<span class="cp-ws-typepill cp-ws-typepill--lead">' . esc_html__( 'Lead', 'mankai-crm' ) . '</span></span>';
		$html .= '<span class="cp-ws-row__sub"><span class="cp-ws-row__client">' . esc_html( $rec['e'] ) . '</span></span>';
		$html .= '<span class="cp-ws-row__story cp-ws-row__story--' . esc_attr( $story['tone'] ) . '">' . esc_html( $story['text'] ) . '</span>';
		$html .= '</span>';
		$html .= '</a>';
		return $html;
	}

	// ── WP-user row (client or lead with an account). ──
	$uid                = absint( $rec['id'] );
	$args               = mankai_workspace_state_query_args( array( 'default_view' => 'all' ), $state );
	$args['cp_user_id'] = $uid;
	$url                = mankai_workspace_url( $min, $args );

	$selected = ( (int) $state['id'] === $uid );

	$is_client  = ( 'client' === $rec['type'] );
	$type_label = $is_client ? __( 'Client', 'mankai-crm' ) : __( 'Lead', 'mankai-crm' );

	$sub_right = mankai_workspace_clients_activity_label( $rec['ts'] );

	$html  = '<a class="cp-ws-row cp-ws-row--client' . ( $selected ? ' is-active' : '' ) . '" role="listitem" href="' . esc_url( $url ) . '" data-ws-row="' . esc_attr( (string) $uid ) . '"' . ( $selected ? ' aria-current="true"' : '' ) . '>';
	$html .= mankai_workspace_clients_render_avatar( $uid, $rec['n'] );
	$html .= '<span class="cp-ws-row__body">';
	$html .= '<span class="cp-ws-row__titlerow"><span class="cp-ws-row__title">' . esc_html( $rec['n'] ) . '</span>';
	$html .= '<span class="cp-ws-typepill cp-ws-typepill--' . ( $is_client ? 'client' : 'lead' ) . '">' . esc_html( $type_label ) . '</span></span>';
	$html .= '<span class="cp-ws-row__sub"><span class="cp-ws-row__client">' . esc_html( '' !== $rec['e'] ? $rec['e'] : $rec['p'] ) . '</span>';
	if ( '' !== $sub_right ) {
		$html .= '<span class="cp-ws-row__time">' . esc_html( $sub_right ) . '</span>';
	}
	$html .= '</span>';
	$html .= '<span class="cp-ws-row__story cp-ws-row__story--' . esc_attr( $story['tone'] ) . '">' . esc_html( $story['text'] ) . '</span>';
	$html .= '</span>';
	$html .= '</a>';

	return $html;
}

/**
 * Default record when landing without a selection: most recently active client.
 *
 * @return int User ID or 0.
 */
function mankai_workspace_clients_default_record() {
	$snapshot = mankai_workspace_clients_snapshot();
	$best     = 0;
	$best_ts  = -1;
	foreach ( $snapshot['records'] as $rec ) {
		if ( 'u' !== $rec['t'] ) {
			continue;
		}
		if ( (int) $rec['ts'] > $best_ts ) {
			$best_ts = (int) $rec['ts'];
			$best    = (int) $rec['id'];
		}
	}
	return $best;
}
