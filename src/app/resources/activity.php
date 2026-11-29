<?php
/**
 * Resource `activity`: the Activity page's list (route `activity`, src/features/activity/) as data.
 *
 * `list` reads through the page's own functions, so the filters, paging and order are the page's for the same
 * address: mankai_portal_activity_list_filters() over the arguments, mankai_portal_activity_list() for the events.
 * Its arguments are the page's address arguments (cp_act_q, cp_act_from, cp_act_to, cp_act_kind, cp_act_by,
 * cp_act_client, cp_act_page). The columns, the search and the pages come from the same argument builders the PHP
 * page draws them from. `strings` holds the page's own words.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Permission for every operation here: whoever may open the page.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_activity_may_view( array $args ) {
	unset( $args );
	return function_exists( 'mankai_portal_activity_can_view' ) && mankai_portal_activity_can_view();
}

/**
 * `list`: one page of the events, newest first, with what the page draws around them.
 *
 * @param array<string,mixed> $args Address arguments (declared in dispatch.php).
 * @return array<string,mixed>
 */
function mankai_app_activity_op_list( array $args ) {
	$args    = mankai_app_list_memory_args( 'activity', $args, (array) ( mankai_app_resources()['activity']['ops']['list']['args'] ?? array() ) );
	$filters = mankai_portal_activity_list_filters( $args );
	$events  = mankai_portal_activity_list( $filters );
	$rows    = array();
	foreach ( (array) $events['rows'] as $row ) {
		$rows[] = mankai_app_shape_activity_row( (array) $row );
	}
	// The version covers what was found, not the links around it (the export's nonce changes on its own).
	$meta            = mankai_app_shape_activity_meta( $events, $filters );
	$meta['version'] = mankai_app_version_of( array( $rows, $meta['total'], $meta['page'], $meta['filters'] ) );
	// The view this list is, as address arguments: the router writes them into the address (a remembered view too).
	$meta['params'] = (object) array_map( 'strval', mankai_portal_activity_list_query( $filters ) );
	return mankai_app_ok( $rows, $meta );
}

/**
 * `people`: the clients the Who column's search offers, from the same source the PHP page's column filter asks
 * (`activity-clients`): with fewer than two letters typed, the most recently active; otherwise those found.
 *
 * @param array<string,mixed> $args `q`, what was typed.
 * @return array<string,mixed>
 */
function mankai_app_activity_op_people( array $args ) {
	$term      = mb_substr( (string) ( $args['q'] ?? '' ), 0, 80 );
	$searching = mb_strlen( $term ) >= 2;
	$rows      = $searching ? mankai_portal_activity_find_clients( $term, 6 ) : mankai_portal_activity_recent_clients( 5 );
	return mankai_app_ok(
		array_values( array_map( 'mankai_app_shape_activity_person', array_filter( (array) $rows ) ) ),
		array(
			'mode'  => $searching ? 'search' : 'recent',
			'label' => $searching ? '' : __( 'Recently active', 'mankai-crm' ),
		)
	);
}

/**
 * One person the Who column's search offers (mankai_admin_portal_column_filter_person_row()).
 *
 * @param array<string,mixed> $row A picker row.
 * @return array{id:int,name:string,email:string,avatar_url:string,palette:int}
 */
function mankai_app_shape_activity_person( $row ) {
	$row = (array) $row;
	return array(
		'id'         => (int) ( $row['id'] ?? 0 ),
		'name'       => (string) ( $row['name'] ?? '' ),
		'email'      => (string) ( $row['email'] ?? '' ),
		'avatar_url' => mankai_app_url( (string) ( $row['avatar_url'] ?? '' ) ),
		'palette'    => (int) ( $row['palette'] ?? 0 ),
	);
}

/**
 * `strings`: the words the page prints that are not in the data, the column filters', the client picker's, the
 * date range's and the pages' included, each the same call the PHP part makes.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_activity_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'title'                => __( 'Activity', 'mankai-crm' ),
			'search'               => __( 'Search', 'mankai-crm' ),
			'search_label'         => __( 'Search activity', 'mankai-crm' ),
			'search_placeholder'   => __( 'Search people or records…', 'mankai-crm' ),
			'export'               => __( 'Export CSV', 'mankai-crm' ),
			'export_short'         => __( 'CSV', 'mankai-crm' ),
			'export_title'         => __( 'Download a CSV of what the list shows', 'mankai-crm' ),
			'col_when'             => __( 'When', 'mankai-crm' ),
			'col_who'              => __( 'Who', 'mankai-crm' ),
			'col_what'             => __( 'What happened', 'mankai-crm' ),
			'col_kind'             => __( 'Kind', 'mankai-crm' ),
			'col_open'             => __( 'Open', 'mankai-crm' ),
			'col_record'           => __( 'Record', 'mankai-crm' ),
			'open'                 => __( 'Open', 'mankai-crm' ),
			'clear'                => __( 'Clear', 'mankai-crm' ),
			'who_did'              => __( 'Who did it', 'mankai-crm' ),
			'about_client'         => __( 'About a client', 'mankai-crm' ),
			'search_clients'       => __( 'Search clients…', 'mankai-crm' ),
			'clients'              => __( 'Clients', 'mankai-crm' ),
			'picker_empty'         => __( 'No clients yet. Add them on the Clients page.', 'mankai-crm' ),
			'picker_no_match'      => __( 'No matches. Try a different spelling.', 'mankai-crm' ),
			/* translators: %d: how many more clients match */
			'picker_more'          => __( '%d more. Keep typing to narrow.', 'mankai-crm' ),
			'picker_change'        => __( 'Change', 'mankai-crm' ),
			'picker_clear'         => __( 'Choose someone else', 'mankai-crm' ),
			'prev_month'           => __( 'Previous month', 'mankai-crm' ),
			'next_month'           => __( 'Next month', 'mankai-crm' ),
			'quick_choices'        => __( 'Quick choices', 'mankai-crm' ),
			'from'                 => __( 'From', 'mankai-crm' ),
			'to'                   => _x( 'To', 'end of a date range', 'mankai-crm' ),
			'start_date'           => __( 'Start date', 'mankai-crm' ),
			'end_date'             => __( 'End date', 'mankai-crm' ),
			'date_error'           => __( 'Use a date like Oct 1, 2026.', 'mankai-crm' ),
			'apply'                => __( 'Apply', 'mankai-crm' ),
			'pagination_label'     => __( 'Activity pagination', 'mankai-crm' ),
			/* translators: 1: First item # on page, 2: Last item # on page, 3: Total items, 4: Item noun. */
			'showing'              => __( 'Showing %1$s to %2$s of %3$s %4$s', 'mankai-crm' ),
			'events'               => __( 'events', 'mankai-crm' ),
			'previous'             => __( 'Previous', 'mankai-crm' ),
			'next'                 => __( 'Next', 'mankai-crm' ),
			'empty_filtered_title' => __( 'No activity matches your filters', 'mankai-crm' ),
			'empty_filtered_text'  => __( 'Try a different search or clear the filters.', 'mankai-crm' ),
			'clear_filters'        => __( 'Clear filters', 'mankai-crm' ),
			'empty_title'          => __( 'Nothing has happened yet', 'mankai-crm' ),
			'empty_text'           => __( 'Bookings, payments, messages and everything else your clients do show up here as they happen.', 'mankai-crm' ),
			'error_title'          => __( 'The list did not load', 'mankai-crm' ),
			'retry'                => __( 'Try again', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'activity' ) )
	);
}

/**
 * One event, as the row prints it: when, who, what happened, its kind, the record to open.
 *
 * @param array<string,mixed> $row A feed row with its `line` (mankai_portal_activity_list()).
 * @return array{id:int,when:array<string,string>,who:array<string,mixed>,what:array{html:string,text:string},kind:array{key:string,text:string},url:string}
 */
function mankai_app_shape_activity_row( array $row ) {
	$line  = (array) ( $row['line'] ?? array() );
	$kinds = mankai_portal_activity_kind_labels();
	$kind  = (string) ( '' !== (string) ( $row['kind'] ?? '' ) ? $row['kind'] : ( $line['kind'] ?? '' ) );
	return array(
		'id'   => (int) ( $row['id'] ?? 0 ),
		'when' => mankai_app_shape_activity_when( $row ),
		'who'  => mankai_app_shape_activity_who( $row ),
		'what' => mankai_app_shape_activity_what( $row ),
		'kind' => array(
			'key'  => $kind,
			'text' => (string) ( $kinds[ $kind ] ?? '' ),
		),
		'url'  => mankai_app_url( (string) ( $line['url'] ?? '' ) ),
	);
}

/**
 * When it happened: raw is ISO 8601 (the cell's `datetime`), text the full date and time it shows on hover, day
 * (Today, Yesterday or the date) and clock (the time of day) what it prints. All '' when the row has no time (the
 * cell then prints a dash).
 *
 * @param array<string,mixed> $row A feed row.
 * @return array{raw:string,text:string,day:string,clock:string}
 */
function mankai_app_shape_activity_when( array $row ) {
	$time = mankai_portal_activity_row_time( $row );
	$on   = '' !== $time['clock'];
	return array(
		'raw'   => $time['iso'],
		'text'  => $time['full'],
		'day'   => $on ? mankai_portal_activity_list_day_text( $row ) : '',
		'clock' => $time['clock'],
	);
}

/**
 * Who did it: their name, their page when they have one, the word under the name ('' for an automation, which is
 * named "Automatic" already), and their avatar as the shared helper draws it.
 *
 * @param array<string,mixed> $row A feed row with its `line`.
 * @return array{name:string,url:string,role:string,avatar:array{initials:string,tone:string,size:string,photo:string}}
 */
function mankai_app_shape_activity_who( array $row ) {
	$actor = mankai_portal_activity_list_actor( $row );
	// The same choice as the Who cell (list-rows.php): the account's avatar, else one from the name.
	$parts = $actor['id'] > 0
		? mankai_ui_person_avatar_user_parts( $actor['id'], $actor['name'], 'sm' )
		: mankai_ui_person_avatar_parts( 'client' === $actor['kind'] ? $actor['name'] : '', $actor['name'], 'sm' );
	return array(
		'name'   => (string) $actor['name'],
		'url'    => mankai_app_url( (string) $actor['url'] ),
		'role'   => 'system' !== $actor['kind'] ? (string) $actor['label'] : '',
		'avatar' => mankai_app_shape_person_avatar( $parts ),
	);
}

/**
 * What happened: the sentence as the cell prints it (the person in bold, its dates kept whole), as server-made markup
 * through mankai_app_html(), and as text. The cell wraps it in a link to the row's `url` when it has one.
 *
 * @param array<string,mixed> $row A feed row with its `line`.
 * @return array{html:string,text:string}
 */
function mankai_app_shape_activity_what( array $row ) {
	$line = (array) ( $row['line'] ?? array() );
	$html = mankai_portal_activity_keep_dates_whole( (string) ( $line['html'] ?? '' ) );
	if ( '' === $html ) {
		$labels = mankai_portal_activity_type_labels();
		$html   = esc_html( $labels[ (string) ( $row['activity_type'] ?? '' ) ] ?? __( 'Activity', 'mankai-crm' ) );
	}
	return array(
		'html' => mankai_app_html( $html ),
		'text' => mankai_app_html_text( $html ),
	);
}

/**
 * Choices as { value, label }.
 *
 * @param array<string,string> $choices Value => label.
 * @return array<int,array{value:string,label:string}>
 */
function mankai_app_activity_choices( array $choices ) {
	$out = array();
	foreach ( $choices as $value => $label ) {
		$out[] = array(
			'value' => (string) $value,
			'label' => (string) $label,
		);
	}
	return $out;
}

/**
 * What the page draws around the rows, from the functions the PHP page draws it from: the totals and the pages, the
 * filters in force with the words the When and Who columns show for them, the client chosen in the Who column, the
 * Kind and Who choices, the date range's quick choices, today and the first day of the week, the export link.
 *
 * @param array<string,mixed> $events  From mankai_portal_activity_list().
 * @param array<string,mixed> $filters From mankai_portal_activity_list_filters().
 * @return array<string,mixed>
 */
function mankai_app_shape_activity_meta( array $events, array $filters ) {
	$who   = mankai_portal_activity_who_filter_args( $filters );
	$quick = array();
	foreach ( mankai_admin_portal_date_range_quick_choices() as $choice ) {
		$quick[] = array(
			'label' => (string) $choice['label'],
			'from'  => (string) $choice['from'],
			'to'    => (string) $choice['to'],
		);
	}
	$total = (int) $events['total'];
	return array(
		'may'        => array( 'export' => mankai_portal_activity_can_view() ),
		'total'      => $total,
		'page'       => (int) $events['paged'],
		'pages'      => (int) $events['max_pages'],
		'per_page'   => (int) $events['per_page'],
		'filtered'   => mankai_portal_activity_list_is_filtered( $filters ),
		'export_url' => mankai_app_url( mankai_portal_activity_report_url( $filters ) ),
		'pager'      => $total > 0 ? mankai_app_shape_activity_pager( $events, $filters ) : null,
		'filters'    => mankai_app_shape_activity_filters( $filters, (string) $who['display'] ),
		'chosen'     => mankai_app_shape_activity_chosen( (array) ( $who['search']['chosen'] ?? array() ) ),
		'kinds'      => mankai_app_activity_choices( mankai_portal_activity_kind_labels() ),
		'who'        => mankai_app_activity_choices( mankai_portal_activity_who_choices() ),
		'quick'      => $quick,
		'today'      => (string) wp_date( 'Y-m-d' ),
		'week'       => mankai_portal_week_start(),
	);
}

/**
 * The pages: the first and last event shown and the total, each { raw, text } (text as the pages print the numbers),
 * and the first page's address with the argument a page number goes in: page n > 1 is
 * `list_url + '&' + page_arg + '=' + n`, as the PHP pages build it.
 *
 * @param array<string,mixed> $events  From mankai_portal_activity_list().
 * @param array<string,mixed> $filters The view's filters.
 * @return array<string,mixed>
 */
function mankai_app_shape_activity_pager( array $events, array $filters ) {
	$args = mankai_portal_activity_pages_args( $events, $filters );
	$per  = max( 1, (int) $args['per_page'] );
	$num  = static function ( $n ) {
		return array(
			'raw'  => (int) $n,
			'text' => (string) number_format_i18n( (int) $n ),
		);
	};
	$urls = mankai_ap_list_page_urls( (string) $args['list_url'], (string) $args['page_arg'], 1 );
	return array(
		'from'     => $num( ( ( (int) $args['paged'] - 1 ) * $per ) + 1 ),
		'to'       => $num( min( (int) $args['total_items'], (int) $args['paged'] * $per ) ),
		'total'    => $num( (int) $args['total_items'] ),
		'list_url' => mankai_app_url( (string) ( $urls[1] ?? '' ) ),
		'page_arg' => (string) $args['page_arg'],
	);
}

/**
 * The filters in force, as the list read them, with the words the columns show: the When column's range in words
 * (its header) and the two days as its inputs print them, and the Who column's header.
 *
 * @param array<string,mixed> $filters From mankai_portal_activity_list_filters().
 * @param string              $who     The Who column's header (mankai_portal_activity_who_filter_args()).
 * @return array<string,mixed>
 */
function mankai_app_shape_activity_filters( array $filters, $who ) {
	$day  = static function ( $ymd ) {
		return '' !== (string) $ymd ? mankai_portal_client_date_wall( 'short_year', (int) strtotime( $ymd . ' 12:00:00' ) ) : '';
	};
	$from = (string) ( $filters['from'] ?? '' );
	$to   = (string) ( $filters['to'] ?? '' );
	return array(
		'search'     => (string) ( $filters['search'] ?? '' ),
		'from'       => $from,
		'to'         => $to,
		'kind'       => (string) ( $filters['kind'] ?? '' ),
		'by'         => (string) ( $filters['by'] ?? '' ),
		'client'     => (int) ( $filters['client'] ?? 0 ),
		'paged'      => (int) ( $filters['paged'] ?? 1 ),
		'dates_text' => (string) mankai_admin_portal_date_range_words( $from, $to ),
		'from_text'  => $day( $from ),
		'to_text'    => $day( $to ),
		'who_text'   => (string) $who,
	);
}

/**
 * The client chosen in the Who column, as its search panel shows them, or null. Their avatar is the shape the rows
 * use, drawn from the parts the panel's avatar is drawn from (the name, `name#id` as its seed, their photo).
 *
 * @param array<string,mixed> $chosen From mankai_portal_activity_who_filter_args().
 * @return array{id:int,name:string,sub:string,avatar_url:string,avatar:array<string,string>,clear_url:string}|null
 */
function mankai_app_shape_activity_chosen( array $chosen ) {
	if ( empty( $chosen['id'] ) ) {
		return null;
	}
	return array(
		'id'         => (int) $chosen['id'],
		'name'       => (string) ( $chosen['name'] ?? '' ),
		'sub'        => (string) ( $chosen['sub'] ?? '' ),
		'avatar_url' => mankai_app_url( (string) ( $chosen['avatar_url'] ?? '' ) ),
		'avatar'     => mankai_app_shape_person_avatar( mankai_ui_person_avatar_parts( (string) ( $chosen['name'] ?? '' ), (string) ( $chosen['name'] ?? '' ) . '#' . (int) $chosen['id'], 'sm', (string) ( $chosen['avatar_url'] ?? '' ) ) ),
		'clear_url'  => mankai_app_url( (string) ( $chosen['url'] ?? '' ) ),
	);
}
