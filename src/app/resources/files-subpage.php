<?php
/**
 * Resource `files`: what every screen under the Files home shares (src/features/studio-storage/page-frame.php): the
 * full-page header (Close, the name, a size pill, the screen's actions), the line under it, the records table's
 * headings and the pages under it, as data. Each is built from the page's own functions, so a figure, a word or an
 * address is the PHP page's.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/shared/crm-list-pagination.php';

/**
 * A node of a sentence under the header: plain text, a bold figure, a link, or a status pill.
 *
 * @param string $text Its words.
 * @param array  $more bold (bool), url (string) for a link, tone (string) for a pill.
 * @return array{text:string,bold:bool,url:string,tone:string}
 */
function mankai_app_files_node( $text, array $more = array() ) {
	return array(
		'text' => (string) $text,
		'bold' => ! empty( $more['bold'] ),
		'url'  => mankai_app_url( (string) ( $more['url'] ?? '' ) ),
		'tone' => (string) ( $more['tone'] ?? '' ),
	);
}

/**
 * A sentence as nodes: the translated format with a node for each placeholder, in order.
 *
 * @param string $format A translated sentence with %s or %1$s placeholders.
 * @param array  $nodes  One per placeholder: a string is plain text, array( 'bold' => text ) a bold figure,
 *                       array( 'link' => text, 'url' => address ) a link.
 * @return array<int,array{text:string,bold:bool,url:string,tone:string}>
 */
function mankai_app_files_fact_text( $format, array $nodes ) {
	$marks = array();
	$made  = array();
	foreach ( array_values( $nodes ) as $i => $node ) {
		$marks[ $i ] = is_array( $node ) ? "\x01" . $i . "\x02" : (string) $node;
		$made[ $i ]  = $node;
	}
	$parts = array();
	foreach ( preg_split( '/(\x01[0-9]+\x02)/', vsprintf( (string) $format, $marks ), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY ) as $piece ) {
		if ( 0 !== strpos( $piece, "\x01" ) ) {
			$parts[] = mankai_app_files_node( $piece );
			continue;
		}
		$node    = $made[ (int) substr( $piece, 1, -1 ) ];
		$parts[] = isset( $node['link'] )
			? mankai_app_files_node( $node['link'], array( 'url' => $node['url'] ?? '' ) )
			: mankai_app_files_node( $node['bold'] ?? '', array( 'bold' => true ) );
	}
	return $parts;
}

/**
 * The header's own actions: a pill with an icon and a label, in the header's item look.
 *
 * @param string $label   The words.
 * @param string $url     Where it goes.
 * @param string $icon    An icon name ('' for none).
 * @param bool   $primary The blue main action.
 * @return array{label:string,url:string,icon:string,primary:bool}|null Null without an address.
 */
function mankai_app_shape_files_link( $label, $url, $icon = '', $primary = false ) {
	if ( '' === (string) $url ) {
		return null;
	}
	return array(
		'label'   => (string) $label,
		'url'     => mankai_app_url( $url ),
		'icon'    => (string) $icon,
		'primary' => (bool) $primary,
	);
}

/**
 * The full-page header of a screen under the home: Close (up one level), the name with a size pill, its actions.
 *
 * @param string                    $title    The name of what the screen shows.
 * @param string                    $close    Where Close goes.
 * @param string                    $pill     The size beside the name ('' for none).
 * @param array<int,array|null>     $links    Header links (mankai_app_shape_files_link()); nulls are dropped.
 * @param array<string,mixed>|null  $search   The screen's search: action, name, value, placeholder, carry.
 * @param array<string,string>|null $views    The list or grid switch: list, grid, view.
 * @return array<string,mixed>
 */
function mankai_app_shape_files_header( $title, $close, $pill, array $links = array(), $search = null, $views = null ) {
	return array(
		'title'  => (string) $title,
		'close'  => mankai_app_url( $close ),
		'pill'   => (string) $pill,
		'links'  => array_values( array_filter( $links ) ),
		'search' => is_array( $search ) ? array(
			'action'      => mankai_app_url( $search['action'] ),
			'name'        => (string) $search['name'],
			'value'       => (string) $search['value'],
			'placeholder' => (string) $search['placeholder'],
			'carry'       => (object) array_map( 'strval', (array) ( $search['carry'] ?? array() ) ),
		) : null,
		'views'  => is_array( $views ) ? array(
			'list' => mankai_app_url( $views['list'] ),
			'grid' => mankai_app_url( $views['grid'] ),
			'view' => (string) $views['view'],
		) : null,
	);
}

/**
 * The one calm line under the header: where you are, then what is here.
 *
 * @param array<int,array{0:string,1:string}> $path  The levels above this screen, top first: label and address.
 * @param array<int,array>                    $facts Each fact is a list of nodes (mankai_app_files_node()); empty ones are dropped.
 * @return array{path:array<int,array{label:string,url:string}>,facts:array<int,array>}
 */
function mankai_app_shape_files_summary( array $path, array $facts ) {
	return array(
		'path'  => array_map(
			static fn( $level ) => array(
				'label' => (string) $level[0],
				'url'   => mankai_app_url( $level[1] ),
			),
			$path
		),
		'facts' => array_values( array_filter( $facts ) ),
	);
}

/**
 * A column heading that sorts: the address that sorts by this column, or turns the order round when it already does.
 *
 * @param string $label    The heading.
 * @param string $key      The column's sort key.
 * @param string $order    The sort key in force.
 * @param string $dir      asc or desc, in force.
 * @param string $base_url The list's address without order and dir.
 * @return array{on:bool,dir:string,url:string}
 */
function mankai_app_files_sort( $label, $key, $order, $dir, $base_url ) {
	unset( $label );
	$on = ( (string) $key === (string) $order );
	return array(
		'on'  => $on,
		'dir' => 'asc' === $dir ? 'asc' : 'desc',
		'url' => mankai_app_url(
			add_query_arg(
				array(
					'order' => (string) $key,
					'dir'   => ( $on && 'desc' === $dir ) ? 'asc' : 'desc',
				),
				(string) $base_url
			)
		),
	);
}

/**
 * One column of a records table: its key, what it says, and whether it sorts or lines figures up.
 *
 * @param string                                $key   The column's key.
 * @param string                                $label The heading's words ('' with sr for a column only screen readers name).
 * @param array{num?:bool,sr?:bool,sort?:array} $more  num: right-aligned figures; sr: the label is screen-reader only; sort: from mankai_app_files_sort().
 * @return array{key:string,label:string,num:bool,sr:bool,sort:array|null}
 */
function mankai_app_files_column( $key, $label, array $more = array() ) {
	return array(
		'key'   => (string) $key,
		'label' => (string) $label,
		'num'   => ! empty( $more['num'] ),
		'sr'    => ! empty( $more['sr'] ),
		'sort'  => $more['sort'] ?? null,
	);
}

/**
 * The pages under a records table, in the shape the kit's pager draws: the sentence, the page numbers and the addresses.
 *
 * @param int    $total    Rows in all.
 * @param int    $per_page Rows a page.
 * @param int    $page     The page shown.
 * @param string $base_url The list's address with its filters and without the page.
 * @param string $noun     What the rows are, plural ("galleries").
 * @return array{aria_label:string,meta:string,prev:array|null,next:array|null,pages:array}
 */
function mankai_app_shape_files_pager( $total, $per_page, $page, $base_url, $noun ) {
	$total    = (int) $total;
	$per_page = max( 1, (int) $per_page );
	$max      = max( 1, (int) ceil( $total / $per_page ) );
	$paged    = min( $max, max( 1, (int) $page ) );
	$urls     = mankai_ap_list_page_urls( (string) $base_url, 'cp_files_page', $max );
	$from     = $total > 0 ? ( ( $paged - 1 ) * $per_page ) + 1 : 0;
	$to       = $total > 0 ? min( $total, $paged * $per_page ) : 0;
	$pages    = array();
	if ( $max > 1 ) {
		foreach ( mankai_ap_pagination_visible_pages( $paged, $max ) as $n ) {
			$pages[] = null === $n ? array(
				'gap'     => true,
				'n'       => 0,
				'url'     => '',
				'current' => false,
			) : array(
				'gap'     => false,
				'n'       => (int) $n,
				'url'     => mankai_app_url( (string) ( $urls[ (int) $n ] ?? '' ) ),
				'current' => (int) $n === $paged,
			);
		}
	}
	$meta = '';
	if ( $total > 0 ) {
		/* translators: 1: First item # on page, 2: Last item # on page, 3: Total items, 4: Item noun. */
		$meta = sprintf( __( 'Showing %1$s to %2$s of %3$s %4$s', 'mankai-crm' ), number_format_i18n( $from ), number_format_i18n( $to ), number_format_i18n( $total ), (string) $noun );
	}
	return array(
		'aria_label' => __( 'Pages', 'mankai-crm' ),
		'meta'       => $meta,
		'prev'       => ( $max > 1 && $paged > 1 ) ? array(
			'label' => __( 'Previous', 'mankai-crm' ),
			'url'   => mankai_app_url( (string) ( $urls[ $paged - 1 ] ?? '' ) ),
		) : null,
		'next'       => ( $max > 1 && $paged < $max ) ? array(
			'label' => __( 'Next', 'mankai-crm' ),
			'url'   => mankai_app_url( (string) ( $urls[ $paged + 1 ] ?? '' ) ),
		) : null,
		'pages'      => $pages,
	);
}

/**
 * A client in a table cell: the shared avatar and the name, a link to the client when there is one.
 *
 * @param int    $user_id The client (0 when unknown).
 * @param string $name    Display name ('' for no client).
 * @param string $url     The client's page.
 * @return array{name:string,url:string,avatar:array}|null Null prints "No client".
 */
function mankai_app_shape_files_client( $user_id, $name, $url = '' ) {
	$name = trim( (string) $name );
	if ( '' === $name ) {
		return null;
	}
	return array(
		'name'   => $name,
		'url'    => mankai_app_url( $url ),
		'avatar' => mankai_app_shape_person_avatar( mankai_ui_person_avatar_user_parts( (int) $user_id, $name, 'sm' ) ),
	);
}

/**
 * A status pill: its words and the tone the page gives it.
 *
 * @param string $label The words ('' for none).
 * @param string $tone  The tone.
 * @return array{label:string,tone:string}|null
 */
function mankai_app_shape_files_status( $label, $tone ) {
	return '' === (string) $label ? null : array(
		'label' => (string) $label,
		'tone'  => sanitize_html_class( (string) $tone ),
	);
}

/**
 * What can be off about a stored thing, and its colour: held in its gallery, or the flag the index keeps.
 *
 * @param array<string,mixed> $item An index row.
 * @return array{label:string,tone:string}|null
 */
function mankai_app_shape_files_note( array $item ) {
	$note = mankai_portal_storage_item_note( $item );
	return $note ? mankai_app_shape_files_status( (string) $note['text'], (string) $note['tone'] ) : null;
}
