<?php
/**
 * Resource `mail-log`: the Delivery log (Settings > Communications > Delivery log, `settings/comm-log`,
 * src/features/comm-settings/settings-pages.php) as data.
 *
 * `list` reads through the page's own functions, so the search, the two column filters with their counts and
 * addresses, each row's words and the pages are the page's for the same address. Its arguments are the page's
 * address arguments (cp_mail_status, cp_mail_event, cp_mail_q, cp_mail_page). Nothing here writes: the log has no
 * row action. Recipient addresses arrive masked, as the page prints them: the query never selects an address
 * unmasked, and a row logged before addresses were masked is masked while its words are made.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/list-pager.php';

/**
 * Permission for every operation here: manage_options, which is the one definition of staff, as the page asks.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_mail_log_may( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * The log's code: the page's functions (the Settings route loads them, the dispatcher does not).
 *
 * @return void
 */
function mankai_app_mail_log_load() {
	if ( function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'features/comm-settings/renderer.php' );
	}
}

/**
 * The empty state's drawing (mankai_illust_empty_markup( 'no-messages', $filtered )) as the image's attributes, or
 * null when the catalog has none (the page then prints a dashicon).
 *
 * @param bool $filtered Whether filters are on.
 * @return array{src:string,placement:string,size:int}|null
 */
function mankai_app_mail_log_art( $filtered ) {
	$url = function_exists( 'mankai_illust_url' ) ? (string) mankai_illust_url( $filtered ? 'no-search-results' : 'no-messages' ) : '';
	if ( '' === $url ) {
		return null;
	}
	$placement = $filtered ? 'search' : 'empty';
	return array(
		'src'       => mankai_app_url( $url ),
		'placement' => $placement,
		'size'      => (int) mankai_illust_placement_size( $placement ),
	);
}

/**
 * One message's row: its words as the page prints them through esc_html().
 *
 * @param array<string,mixed>  $row    A mankai_mail_log row.
 * @param array<string,string> $labels Status => label.
 * @return array<string,string>
 */
function mankai_app_mail_log_shape_row( array $row, array $labels ) {
	$parts = mankai_comm_settings_log_row_parts( $row, $labels );
	foreach ( array( 'date', 'time', 'to', 'more', 'subject', 'error', 'hint', 'kind', 'cause', 'pill', 'attempts', 'transport', 'from' ) as $key ) {
		$parts[ $key ] = mankai_app_shown_text( $parts[ $key ] );
	}
	return $parts;
}

/**
 * A column filter of the log, as data, with the find box's words (the Kind filter's differ from the kit's).
 *
 * @param string               $key   'event' or 'status'.
 * @param array<string,string> $state Current filters.
 * @return array<string,mixed>
 */
function mankai_app_mail_log_column( $key, array $state ) {
	$args  = mankai_comm_settings_log_column_filter_args( $key, $state );
	$shape = mankai_app_shape_column_filter_args( $args );

	$shape['find'] = (string) $args['find_placeholder'];
	return $shape;
}

/**
 * `list`: one page of the messages the view leaves.
 *
 * @param array<string,mixed> $args Address arguments (declared in ../screens/settings-comm.php).
 * @return array<string,mixed>
 */
function mankai_app_mail_log_op_list( array $args ) {
	mankai_app_mail_log_load();
	$state    = mankai_comm_settings_log_read_state( $args );
	$per_page = 25;
	$result   = mankai_comm_settings_log_query( $state['status'], $state['event'], $state['paged'], $per_page, $state['search'] );
	$total    = (int) $result['total'];
	$max      = max( 1, (int) ceil( $total / $per_page ) );
	$paged    = min( $state['paged'], $max );
	$filters  = array(
		'status' => $state['status'],
		'event'  => $state['event'],
		'search' => $state['search'],
	);
	$filtered = '' !== $state['status'] || '' !== $state['event'] || '' !== $state['search'];
	$labels   = mankai_comm_settings_log_status_labels();
	$rows     = array();
	foreach ( $result['rows'] as $row ) {
		if ( is_array( $row ) ) {
			$rows[] = mankai_app_mail_log_shape_row( $row, $labels );
		}
	}
	$meta = array(
		'filters'  => $filters,
		'filtered' => $filtered,
		'base'     => mankai_app_url( mankai_comm_settings_log_url() ),
		'columns'  => array(
			'event'  => mankai_app_mail_log_column( 'event', $filters ),
			'status' => mankai_app_mail_log_column( 'status', $filters ),
		),
		'pager'    => mankai_app_shape_list_pager(
			array(
				'total'     => $total,
				'paged'     => $paged,
				'per_page'  => $per_page,
				'max_pages' => $max,
				'page_arg'  => 'cp_mail_page',
			),
			mankai_comm_settings_log_url( $state['status'], $state['event'], 1, $state['search'] ),
			__( 'Delivery log pagination', 'mankai-crm' ),
			__( 'messages', 'mankai-crm' )
		),
		'art'      => mankai_app_mail_log_art( $filtered ),
		'back'     => mankai_app_url( mankai_admin_portal_url() ),
		// The view this list is, as address arguments.
		'params'   => (object) array_filter(
			array(
				'cp_mail_status' => $state['status'],
				'cp_mail_event'  => $state['event'],
				'cp_mail_q'      => $state['search'],
			),
			'strlen'
		),
	);

	$meta['version'] = mankai_app_version_of( array( $rows, $filters, $paged, $total ) );
	return mankai_app_ok( $rows, $meta );
}

/**
 * `strings`: the words the page prints that are not in a row or a column filter, each the same call the page makes.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_mail_log_op_strings( array $args ) {
	unset( $args );
	mankai_app_mail_log_load();
	$empty = mankai_comm_settings_log_empty_words();
	return mankai_app_ok(
		array(
			'title'              => __( 'Delivery log', 'mankai-crm' ),
			'lead'               => __( 'Every email this site has tried to send, newest first, kept for 90 days. Addresses are partly hidden; search by a full address to find someone.', 'mankai-crm' ),
			'search_label'       => __( 'Search by recipient or subject', 'mankai-crm' ),
			'search_placeholder' => __( 'Recipient email or subject…', 'mankai-crm' ),
			'search'             => __( 'Search', 'mankai-crm' ),
			'col_when'           => __( 'When', 'mankai-crm' ),
			'col_to'             => _x( 'To', 'email recipient', 'mankai-crm' ),
			'col_subject'        => __( 'Subject', 'mankai-crm' ),
			'col_kind'           => __( 'Kind', 'mankai-crm' ),
			'col_status'         => __( 'Status', 'mankai-crm' ),
			'col_transport'      => __( 'Sent through', 'mankai-crm' ),
			'empty_title'        => $empty['title'],
			'empty_text'         => $empty['text'],
			'empty_filtered'     => $empty['filtered_title'],
			'clear_filters'      => $empty['clear'],
			'load_failed'        => __( 'The delivery log could not be loaded.', 'mankai-crm' ),
			'back'               => __( 'Back to dashboard', 'mankai-crm' ),
			'back_short'         => __( 'Back', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'mail-log' ) )
	);
}
