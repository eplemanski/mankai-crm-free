<?php
/**
 * The workspace screens (Quotes, Invoices, Print orders, Sessions: src/features/workspace/) as data: what each
 * resource's `list`, `pane`, `panels` and `strings` operations share. The list is the workspace's own query and
 * order (mankai_workspace_query_page(), the provider's row headings and counts), so a browser-drawn list answers the
 * same records in the same order as the PHP page for the same address. The record's pane and the panel root stay
 * server-made (CONTRACT.md section 5e): mankai_app_pane_html() is the one function that captures them.
 *
 * A resource names its provider (mankai_workspace_get_provider()) and its row shape; nothing here knows an entity.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/pane-scripts.php';
require_once __DIR__ . '/workspace-parts.php';

/**
 * The arguments a workspace `list` and `pane` read: the page address's filters and record, plus, for `list`, where
 * a further page starts (Load more) and whether the list asked for itself (`from_list`, list-memory.php).
 *
 * @param string $id_param The provider's record argument (cp_quote_id, …).
 * @return array<string,string> Name => type.
 */
function mankai_app_ws_args( $id_param ) {
	return array(
		'cp_view'          => 'key',
		'cp_filter_status' => 'key',
		'cp_filter_action' => 'key',
		'cp_search'        => 'text',
		(string) $id_param => 'int',
		'offset'           => 'int',
		'last_group'       => 'text',
		'from_list'        => 'bool',
	);
}

/**
 * Loads what a provider's callbacks need on a request that is not its page (as mankai_workspace_ajax_guard() does).
 *
 * @param array<string,mixed> $provider Provider config.
 * @return void
 */
function mankai_app_ws_prepare( array $provider ) {
	if ( function_exists( 'mankai_portal_lazy_require_for_route' ) && ! empty( $provider['route'] ) ) {
		mankai_portal_lazy_require_for_route( (string) $provider['route'] );
	}
}

/**
 * The workspace state an address gives (mankai_workspace_get_state()), with the record it opens on when it names
 * none (mankai_workspace_apply_default_selection()), as the PHP page works it out.
 *
 * @param array<string,mixed> $provider Provider config.
 * @param array<string,mixed> $args     Sanitized arguments (unslashed).
 * @return array{id:int,mode:string,view:string,status:string,attention:string,search:string}
 */
function mankai_app_ws_state( array $provider, array $args ) {
	$src = array();
	foreach ( array( 'cp_view', 'cp_filter_status', 'cp_filter_action', 'cp_search', (string) $provider['id_param'] ) as $key ) {
		if ( isset( $args[ $key ] ) && '' !== (string) $args[ $key ] ) {
			$src[ $key ] = (string) $args[ $key ];
		}
	}
	// mankai_workspace_get_state() unslashes, as it reads $_GET; the arguments are unslashed already.
	$state = mankai_workspace_get_state( $provider, wp_slash( $src ) );
	return mankai_workspace_apply_default_selection( $provider, $state );
}

/**
 * A count as the rail prints it: the number, and its words ("200+" above 200).
 *
 * @param int $count Count.
 * @return array{raw:int,text:string}
 */
function mankai_app_ws_count( $count ) {
	$count = (int) $count;
	return array(
		'raw'  => $count,
		'text' => $count > 200 ? '200+' : (string) $count,
	);
}

/**
 * The rail's views (its tabs), in order, with their counts and which one is lit.
 *
 * @param array<string,mixed> $provider Provider config.
 * @param array<string,mixed> $state    Workspace state.
 * @param array<string,mixed> $counts   mankai_workspace_get_counts().
 * @return array<int,array{key:string,label:string,count:array{raw:int,text:string},active:bool}>
 */
function mankai_app_ws_views( array $provider, array $state, array $counts ) {
	$out = array();
	foreach ( mankai_workspace_view_defs( $provider ) as $key => $label ) {
		$out[] = array(
			'key'    => (string) $key,
			'label'  => (string) $label,
			'count'  => mankai_app_ws_count( (int) ( $counts['views'][ $key ] ?? 0 ) ),
			'active' => $state['view'] === $key && '' === $state['status'] && '' === $state['attention'],
		);
	}
	return $out;
}

/**
 * An amount as a workspace row prints it ("$800", "EUR 1,200"): mankai_workspace_money_short() for the words, with
 * the raw minor units and currency the contract's money has.
 *
 * @param float|int|string $amount   Amount in major units.
 * @param string           $currency ISO code.
 * @return array{raw:int,currency:string,text:string}
 */
function mankai_app_money_short( $amount, $currency ) {
	$money         = mankai_app_money( $amount, (string) $currency );
	$money['text'] = (string) mankai_workspace_money_short( (float) $amount, (string) $currency );
	return $money;
}

/**
 * A row's date tile as data: the calendar day and the words its tile shows.
 *
 * @param int                                                  $ts   Timestamp (0 = no date).
 * @param array{none:bool,month:string,day:string,year:string} $tile The tile's parts (the entity's tile helper).
 * @return array{raw:string,month:string,day:string,year:string} raw '' when the row has no date.
 */
function mankai_app_ws_tile( $ts, array $tile ) {
	return array(
		'raw'   => empty( $tile['none'] ) ? (string) wp_date( 'Y-m-d', (int) $ts ) : '',
		'month' => (string) ( $tile['month'] ?? '' ),
		'day'   => (string) ( $tile['day'] ?? '' ),
		'year'  => (string) ( $tile['year'] ?? '' ),
	);
}

/**
 * The list's empty state, as mankai_workspace_render_rows() prints it.
 *
 * @param array<string,mixed> $provider Provider config.
 * @return array{title:string,text:string,image:array<string,mixed>|null}
 */
function mankai_app_ws_empty( array $provider ) {
	$image = function_exists( 'mankai_illust_parts' )
		? mankai_illust_parts(
			'no-search-results',
			array(
				'placement' => 'search',
				'class'     => 'crm-empty__illust',
			)
		)
		: null;
	if ( is_array( $image ) ) {
		$image['src'] = mankai_app_url( (string) $image['src'] );
	}
	return array(
		'title' => (string) $provider['labels']['list_empty_title'],
		'text'  => (string) $provider['labels']['list_empty_text'],
		'image' => $image,
	);
}

/**
 * One page of a workspace list: the rows the PHP page prints for this address, in its order, each with the heading
 * it sits under ('' outside a grouped view), and what the rail around them shows.
 *
 * @param array<string,mixed> $provider Provider config.
 * @param array<string,mixed> $args     Sanitized arguments (mankai_app_ws_args()).
 * @param callable            $shape    ( int $id, array $state ): array|null, the entity's row shape.
 * @return array<string,mixed> mankai_app_ok( rows, meta ).
 */
function mankai_app_ws_list( array $provider, array $args, $shape ) {
	mankai_app_ws_prepare( $provider );
	$spec   = mankai_app_ws_args( (string) $provider['id_param'] );
	$asked  = $args;
	$args   = mankai_app_list_memory_args( (string) $provider['route'], $args, $spec );
	$state  = mankai_app_ws_state( $provider, $args );
	$offset = max( 0, (int) ( $args['offset'] ?? 0 ) );
	$page   = mankai_workspace_query_page( $provider, $state, mankai_workspace_list_page_size(), $offset );
	$rows   = mankai_app_ws_rows( $provider, $state, (array) $page['ids'], (string) ( $args['last_group'] ?? '' ), $shape );
	$counts = mankai_workspace_get_counts( $provider );
	$new    = (string) call_user_func( $provider['new_url'] );
	return mankai_app_ok(
		$rows['rows'],
		array(
			'view'         => (string) $state['view'],
			'default_view' => (string) $provider['default_view'],
			'status'       => (string) $state['status'],
			'attention'    => (string) $state['attention'],
			'search'       => (string) $state['search'],
			'selected'     => (int) $state['id'],
			'views'        => mankai_app_ws_views( $provider, $state, $counts ),
			'has_more'     => ! empty( $page['has_more'] ),
			'next_offset'  => $offset + count( (array) $page['ids'] ),
			'last_group'   => $rows['last_group'],
			'compose'      => array(
				'url'   => mankai_app_url( $new ),
				'label' => (string) mankai_workspace_list_rail_compose_label( $provider ),
			),
			'empty'        => mankai_app_ws_empty( $provider ),
			// The remembered view the list applied (list-memory.php), for the address; empty when none was.
			'params'       => (object) array_diff_assoc( array_map( 'strval', array_intersect_key( $args, array( 'cp_view' => 1 ) ) ), array_map( 'strval', $asked ) ),
		)
	);
}

/**
 * The rows of a page with their headings, by the rule mankai_workspace_render_rows() prints them with: in a grouped
 * view, a heading wherever a row's heading differs from the one before it (across pages too, from `last_group`).
 *
 * @param array<string,mixed> $provider   Provider config.
 * @param array<string,mixed> $state      Workspace state.
 * @param int[]               $ids        The page's record IDs, in order.
 * @param string              $prev_group The heading the previous page ended under.
 * @param callable            $shape      ( int $id, array $state ): array|null.
 * @return array{rows:array<int,array<string,mixed>>,last_group:string}
 */
function mankai_app_ws_rows( array $provider, array $state, array $ids, $prev_group, $shape ) {
	$grouped  = in_array( $state['view'], (array) ( $provider['grouped_views'] ?? array( 'upcoming', 'past' ) ), true );
	$group_cb = ( ! empty( $provider['row_group'] ) && is_callable( $provider['row_group'] ) ) ? $provider['row_group'] : 'mankai_workspace_row_group_label';
	$last     = (string) $prev_group;
	$rows     = array();
	foreach ( $ids as $id ) {
		$row = call_user_func( $shape, (int) $id, $state );
		if ( ! is_array( $row ) ) {
			continue;
		}
		$row['group'] = '';
		if ( $grouped ) {
			$label = (string) call_user_func( $group_cb, $provider, $state, (int) $id );
			if ( '' !== $label && $label !== $last ) {
				$row['group'] = $label;
				$last         = $label;
			}
		}
		$rows[] = $row;
	}
	return array(
		'rows'       => $rows,
		'last_group' => $last,
	);
}

/**
 * The record pane for an address: the selected record's detail (the fragment `mankai_workspace_detail` answers with)
 * or, with no record, the first-run welcome. The caller has checked the person may see the record.
 *
 * @param array<string,mixed> $provider Provider config.
 * @param array<string,mixed> $args     Sanitized arguments (mankai_app_ws_args()).
 * @param callable            $version  ( int $id ): string, the record's version for its writes.
 * @return array<string,mixed> mankai_app_ok( { id, title, html }, { record: { id, version } } ) or a refusal.
 */
function mankai_app_ws_pane( array $provider, array $args, $version ) {
	mankai_app_ws_prepare( $provider );
	$state = mankai_app_ws_state( $provider, $args );
	$id    = (int) $state['id'];
	if ( $id > 0 && ! mankai_portal_user_can_staff_access_entity( get_current_user_id(), $id ) ) {
		return mankai_app_fail( 'forbidden' );
	}
	$render = static function () use ( $provider, $state, $id ) {
		return mankai_app_pane_html(
			static function () use ( $provider, $state, $id ) {
				if ( $id > 0 ) {
					mankai_workspace_render_detail_fragment( $provider, $id );
				} else {
					mankai_workspace_render_empty_state( $provider, $state );
				}
			}
		);
	};
	// A provider that names its shapers has parts of its pane the browser draws from data (workspace-parts.php).
	$parts   = array();
	$shapers = mankai_app_provider_part_shapers( $provider );
	if ( $shapers ) {
		list( $pane, $parts ) = mankai_app_capture_parts( $shapers, $render );
	} else {
		$pane = $render();
	}
	if ( null === $pane ) {
		return mankai_app_fail( 'server' );
	}
	return mankai_app_ok(
		array(
			'id'      => $id,
			'title'   => $id > 0 ? (string) mankai_workspace_record_title( $provider, $id ) : '',
			'html'    => $pane['html'],
			'scripts' => $pane['scripts'],
			'parts'   => $parts,
		),
		array(
			'record' => array(
				'id'      => $id,
				'version' => $id > 0 ? (string) call_user_func( $version, $id ) : '',
			),
		)
	);
}

/**
 * The workspace's panel root (the side panel and the workflow panel the record views open), printed once per page.
 *
 * @param array<string,mixed> $provider Provider config.
 * @return array<string,mixed> mankai_app_ok( { html } ) or a refusal.
 */
function mankai_app_ws_panels( array $provider ) {
	mankai_app_ws_prepare( $provider );
	$pane = mankai_app_pane_html(
		static function () use ( $provider ) {
			mankai_workspace_render_panel_root( $provider );
		}
	);
	return null === $pane ? mankai_app_fail( 'server' ) : mankai_app_ok( $pane );
}

/**
 * One side panel of a record (`.cp-sv-panel-trigger` opens it into the panel root's `#cp-sv-side-panel`, kit/side-
 * panel.js), for every workspace screen: the panels the `mankai_portal_entity_panel_html` handler allows for the
 * record's kind and the person (mankai_portal_entity_panel_allowed()), printed by the same function the handler
 * prints with (mankai_portal_entity_panel_render()) and captured with its scripts (mankai_app_pane_html()). Refused
 * when it prints nothing, as that handler does. The caller has checked the record exists and the person may see it.
 *
 * @param string $type      session|print_order.
 * @param int    $id        Record ID.
 * @param string $panel     Panel key.
 * @param string $panel_arg The trigger's argument (the `document` panel's document).
 * @return array<string,mixed> mankai_app_ok( { id, html, scripts } ) or a refusal.
 */
function mankai_app_ws_side_panel( $type, $id, $panel, $panel_arg = '' ) {
	if ( ! in_array( (string) $panel, mankai_portal_entity_panel_allowed( (string) $type ), true ) ) {
		return mankai_app_fail( 'invalid', __( 'Invalid request.', 'mankai-crm' ), array( 'panel' => __( 'Invalid request.', 'mankai-crm' ) ) );
	}
	mankai_portal_entity_panel_lazy_require( (string) $type, (string) $panel );
	$pane = mankai_app_pane_html(
		static function () use ( $type, $id, $panel, $panel_arg ) {
			mankai_portal_entity_panel_render( (string) $type, (int) $id, (string) $panel, (string) $panel_arg );
		}
	);
	if ( null === $pane ) {
		return mankai_app_fail( 'server' );
	}
	if ( '' === trim( $pane['html'] ) ) {
		return mankai_app_fail( 'invalid', __( 'Nothing to display.', 'mankai-crm' ) );
	}
	return mankai_app_ok(
		array(
			'id'      => (int) $id,
			'html'    => $pane['html'],
			'scripts' => $pane['scripts'],
		)
	);
}

/**
 * The words every workspace screen prints around its rows, from the provider's labels and the route's title.
 *
 * @param array<string,mixed> $provider Provider config.
 * @return array<string,string>
 */
function mankai_app_ws_strings( array $provider ) {
	$labels = (array) $provider['labels'];
	$title  = function_exists( 'mankai_admin_portal_get_route_title' ) ? (string) mankai_admin_portal_get_route_title( (string) $provider['route'] ) : '';
	return array(
		'title'         => '' !== $title ? $title : (string) $labels['list_aria'],
		'search'        => (string) $labels['search_placeholder'],
		'list_label'    => (string) $labels['list_aria'],
		'main_label'    => (string) $labels['main_aria'],
		'back_to_list'  => (string) ( $labels['back_to_list'] ?? __( 'Back to list', 'mankai-crm' ) ),
		'select_prompt' => (string) $labels['empty_text'],
		'gone'          => (string) $labels['gone'],
	);
}
