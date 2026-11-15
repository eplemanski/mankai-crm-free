<?php
/**
 * Quotes workspace - data layer.
 *
 * One cached scan of every quote powers the list (left pane of the quotes
 * route): the view counts, the views themselves, search, the row markup and
 * the headings. Quote volume is small (hundreds), so one snapshot avoids
 * per-filter SQL and keeps the worked-out states (expired, expiring, viewed)
 * consistent. The labels, headings and order live in list-labels.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_QUOTES_SNAPSHOT_KEY' ) ) {
	define( 'MANKAI_PORTAL_QUOTES_SNAPSHOT_KEY', 'mankai_quote_list_snapshot' );
}

/**
 * Drop the cached quotes snapshot (called from mankai_workspace_invalidate_counts).
 *
 * @return void
 */
function mankai_quote_workspace_invalidate_snapshot() {
	delete_transient( MANKAI_PORTAL_QUOTES_SNAPSHOT_KEY );
	$GLOBALS['mankai_quote_list_snapshot'] = null;
	// The Overview's To do card keeps its Quote changes requested from this snapshot for ten minutes.
	if ( function_exists( 'mankai_dashboard_overview_todo_cache_clear' ) ) {
		mankai_dashboard_overview_todo_cache_clear();
	}
}

/**
 * A site-local MySQL datetime as a Unix timestamp (0 when empty).
 *
 * @param string $local "Y-m-d H:i:s" in the site timezone.
 * @return int
 */
function mankai_quote_workspace_local_ts( $local ) {
	$local = trim( (string) $local );
	if ( '' === $local || 0 === strpos( $local, '0000' ) ) {
		return 0;
	}
	try {
		return ( new DateTimeImmutable( $local, wp_timezone() ) )->getTimestamp();
	} catch ( Exception $e ) {
		return 0;
	}
}

/**
 * One quote as a compact snapshot record.
 *
 * Keys: id, n (title), cn / ce (client name / email), lead (lead only, no account),
 * st (stored status), tot, cur, vu (end of the valid-until day, 0 = none),
 * sent / viewed / chg / app / dec / crt (timestamps, 0 = never).
 *
 * @param WP_Post $post Quote post.
 * @return array<string,mixed>
 */
function mankai_quote_workspace_snapshot_row( $post ) {
	$quote = mankai_quote_get( (int) $post->ID );
	$get   = static function ( $key ) use ( $quote ) {
		return is_array( $quote ) && isset( $quote[ $key ] ) && is_scalar( $quote[ $key ] ) ? (string) $quote[ $key ] : '';
	};
	$until = is_array( $quote ) ? mankai_quote_valid_until( $quote ) : '';
	$end   = '' !== $until ? mankai_quote_valid_until_end_timestamp( $until ) : null;

	return array(
		'id'     => (int) $post->ID,
		'n'      => html_entity_decode( (string) $post->post_title, ENT_QUOTES, 'UTF-8' ),
		'cn'     => $get( 'client_name' ),
		'ce'     => $get( 'client_email' ),
		'lead'   => absint( $get( 'lead_id' ) ) > 0 && absint( $get( 'client_user_id' ) ) < 1,
		'st'     => is_array( $quote ) ? mankai_quote_stored_status( $quote ) : 'draft',
		'tot'    => (float) $get( 'total_price' ),
		'cur'    => is_array( $quote ) ? mankai_quote_currency( $quote ) : 'USD',
		'vu'     => null === $end ? 0 : (int) $end,
		'sent'   => mankai_quote_workspace_local_ts( $get( 'sent_at' ) ),
		'viewed' => mankai_quote_workspace_local_ts( $get( 'viewed_at' ) ),
		'chg'    => mankai_quote_workspace_local_ts( $get( 'changes_requested_at' ) ),
		'app'    => mankai_quote_workspace_local_ts( $get( 'approved_at' ) ),
		'dec'    => mankai_quote_workspace_local_ts( $get( 'declined_at' ) ),
		'crt'    => mankai_quote_workspace_local_ts( (string) $post->post_date ),
	);
}

/**
 * Snapshot of every quote (cached for a minute; cleared when a quote changes).
 *
 * @return array{built:int,records:array<int,array>}
 */
function mankai_quote_workspace_snapshot() {
	if ( isset( $GLOBALS['mankai_quote_list_snapshot'] ) && is_array( $GLOBALS['mankai_quote_list_snapshot'] ) ) {
		return $GLOBALS['mankai_quote_list_snapshot'];
	}

	$cached = get_transient( MANKAI_PORTAL_QUOTES_SNAPSHOT_KEY );
	if ( is_array( $cached ) && isset( $cached['records'], $cached['built'] ) ) {
		$GLOBALS['mankai_quote_list_snapshot'] = $cached;
		return $cached;
	}

	$posts = get_posts(
		array(
			'post_type'      => MANKAI_QUOTE_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		)
	);
	foreach ( array_chunk( wp_list_pluck( $posts, 'ID' ), 200 ) as $chunk ) {
		update_meta_cache( 'post', $chunk );
	}

	$records = array();
	foreach ( $posts as $post ) {
		$records[] = mankai_quote_workspace_snapshot_row( $post );
	}

	$snapshot = array(
		'built'   => time(),
		'records' => $records,
	);
	set_transient( MANKAI_PORTAL_QUOTES_SNAPSHOT_KEY, $snapshot, 60 );
	$GLOBALS['mankai_quote_list_snapshot'] = $snapshot;

	return $snapshot;
}

/**
 * One snapshot record by quote ID (index cached per snapshot build).
 *
 * @param int $qid Quote ID.
 * @return array|null
 */
function mankai_quote_workspace_snapshot_record( $qid ) {
	static $map   = null;
	static $built = 0;

	$snapshot = mankai_quote_workspace_snapshot();
	if ( null === $map || $built !== $snapshot['built'] ) {
		$map   = array();
		$built = $snapshot['built'];
		foreach ( $snapshot['records'] as $rec ) {
			$map[ $rec['id'] ] = $rec;
		}
	}

	return $map[ (int) $qid ] ?? null;
}

/**
 * Whether a record matches the list's search text.
 *
 * @param array  $rec    Snapshot record.
 * @param string $search Search text.
 * @return bool
 */
function mankai_quote_workspace_matches_search( array $rec, $search ) {
	$needle = strtolower( trim( (string) $search ) );
	if ( '' === $needle ) {
		return true;
	}
	$hay = strtolower( $rec['n'] . ' #' . $rec['id'] . ' ' . $rec['cn'] . ' ' . $rec['ce'] . ' ' . mankai_quote_status_label( $rec['st'] ) );
	return false !== strpos( $hay, $needle );
}

/**
 * Records in the current view, filtered by the search, in display order.
 *
 * @param array $state Workspace state.
 * @return array<int,array>
 */
function mankai_quote_workspace_filtered_records( array $state ) {
	$out = array();
	foreach ( mankai_quote_workspace_snapshot()['records'] as $rec ) {
		if ( ! mankai_quote_workspace_list_in_view( $rec, (string) $state['view'] ) ) {
			continue;
		}
		if ( '' !== (string) ( $state['status'] ?? '' ) && $rec['st'] !== $state['status'] ) {
			continue;
		}
		if ( ! mankai_quote_workspace_matches_search( $rec, (string) ( $state['search'] ?? '' ) ) ) {
			continue;
		}
		$out[] = $rec;
	}

	// One order per view, the same one its headings follow (list-labels.php).
	return mankai_quote_workspace_list_sort( $out, (string) $state['view'], time() );
}

/**
 * The provider's query_page: one page of matching quote IDs.
 *
 * @param array $state  Workspace state.
 * @param int   $limit  Page size.
 * @param int   $offset Offset.
 * @return array{ids:array<int>,has_more:bool}
 */
function mankai_quote_workspace_query_page( array $state, $limit, $offset ) {
	$page     = array_slice( mankai_quote_workspace_filtered_records( $state ), $offset, $limit + 1 );
	$has_more = count( $page ) > $limit;
	if ( $has_more ) {
		$page = array_slice( $page, 0, $limit );
	}

	return array(
		'ids'      => array_map( 'intval', array_column( $page, 'id' ) ),
		'has_more' => $has_more,
	);
}

/**
 * The provider's counts: how many quotes each view and status holds.
 *
 * @return array{views:array,statuses:array,attention:array}
 */
function mankai_quote_workspace_counts() {
	$views    = array_fill_keys( array_keys( mankai_quote_workspace_list_views() ), 0 );
	$statuses = array_fill_keys( array_keys( MANKAI_QUOTE_STATUSES ), 0 );

	foreach ( mankai_quote_workspace_snapshot()['records'] as $rec ) {
		foreach ( array_keys( $views ) as $view ) {
			if ( mankai_quote_workspace_list_in_view( $rec, $view ) ) {
				++$views[ $view ];
			}
		}
		if ( isset( $statuses[ $rec['st'] ] ) ) {
			++$statuses[ $rec['st'] ];
		}
	}

	return array(
		'views'     => $views,
		'statuses'  => $statuses,
		'attention' => array(),
	);
}

/**
 * The provider's row_group: the heading a row sits under.
 *
 * @param array $provider Provider config (unused).
 * @param array $state    Workspace state.
 * @param int   $qid      Quote ID.
 * @return string
 */
function mankai_quote_workspace_row_group( array $provider, array $state, $qid ) {
	unset( $provider );
	$rec = mankai_quote_workspace_snapshot_record( $qid );
	return $rec ? mankai_quote_workspace_list_group( $rec, (string) $state['view'], time() )['label'] : '';
}

/**
 * What one quote list row shows: its address, title, total, client, status
 * line and tile date. The row's markup (below) and the browser-drawn list
 * (src/app/resources/quotes.php) are both made from it.
 *
 * @param array $rec   Snapshot record.
 * @param array $state Workspace state.
 * @param int   $now   Timestamp for "now".
 * @return array{id:int,url:string,selected:bool,title:string,client:string,money:string,status:array{text:string,tone:string},tile:int}
 */
function mankai_quote_workspace_row_parts( array $rec, array $state, $now ) {
	$qid                 = (int) $rec['id'];
	$args                = mankai_workspace_state_query_args( array( 'default_view' => mankai_quote_workspace_list_default_view() ), $state );
	$args['cp_quote_id'] = $qid;

	return array(
		'id'       => $qid,
		'url'      => mankai_workspace_url( mankai_quote_workspace_provider_min(), $args ),
		'selected' => ( (int) $state['id'] === $qid ),
		'title'    => '' !== $rec['n'] ? $rec['n'] : __( '(untitled quote)', 'mankai-crm' ),
		'client'   => '' !== $rec['cn'] ? $rec['cn'] : ( '' !== $rec['ce'] ? $rec['ce'] : __( 'No client yet', 'mankai-crm' ) ),
		'money'    => function_exists( 'mankai_workspace_money_short' ) ? mankai_workspace_money_short( $rec['tot'], $rec['cur'] ) : number_format_i18n( $rec['tot'], 2 ),
		'status'   => mankai_quote_workspace_list_status( $rec, $now ),
		'tile'     => mankai_quote_workspace_list_tile_ts( $rec ),
	);
}

/**
 * The provider's render_row: one quote list row, shaped like an invoice
 * row (date tile, title and total, client and one status line).
 *
 * @param int   $qid   Quote ID.
 * @param array $state Workspace state.
 * @return string
 */
function mankai_quote_workspace_render_row( $qid, array $state ) {
	$rec = mankai_quote_workspace_snapshot_record( absint( $qid ) );
	if ( ! $rec ) {
		return '';
	}
	$now  = time();
	$row  = mankai_quote_workspace_row_parts( $rec, $state, $now );
	$tone = '' !== $row['status']['tone'] ? ' cp-ws-row__time--' . $row['status']['tone'] : '';

	$html  = '<a class="cp-ws-row cp-ws-row--quote' . ( $row['selected'] ? ' is-active' : '' ) . '" role="listitem" href="' . esc_url( $row['url'] ) . '" data-ws-row="' . esc_attr( (string) $row['id'] ) . '"' . ( $row['selected'] ? ' aria-current="true"' : '' ) . '>';
	$html .= mankai_quote_workspace_list_tile_html( $row['tile'], $now );
	$html .= '<span class="cp-ws-row__body">';
	$html .= '<span class="cp-ws-row__titlerow"><span class="cp-ws-row__title">' . esc_html( $row['title'] ) . '</span><span class="cp-ws-row__amount">' . esc_html( $row['money'] ) . '</span></span>';
	$html .= '<span class="cp-ws-row__sub"><span class="cp-ws-row__client">' . esc_html( $row['client'] ) . '</span><span class="' . esc_attr( 'cp-ws-row__time' . $tone ) . '">' . esc_html( $row['status']['text'] ) . '</span></span>';
	$html .= '</span>';
	$html .= '</a>';

	return $html;
}
