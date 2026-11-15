<?php
/**
 * What the two money lists (Payment Records and Expenses) send the same way: a column filter from the arguments their
 * PHP pages draw it from (mankai_admin_portal_column_filter_html() and the date range, src/shell/), the pages bar, and
 * the details dialog's parts. Read by resources/payment-records.php and resources/expenses.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A column filter as data, from the arguments the PHP list draws it from: its header, its menu's sections and, for a
 * `search` column, the people search panel; a `dates` column is mankai_app_finance_date_column().
 *
 * @param array<string,mixed> $args The arguments mankai_admin_portal_column_filter_html() takes.
 * @return array<string,mixed>
 */
function mankai_app_finance_column( array $args ) {
	$kind     = in_array( (string) ( $args['kind'] ?? '' ), array( 'search', 'dates' ), true ) ? (string) $args['kind'] : 'list';
	$sections = array();
	foreach ( (array) ( $args['sections'] ?? array() ) as $section ) {
		$section    = (array) $section;
		$options    = array();
		$sections[] = array(
			'label'   => (string) ( $section['label'] ?? '' ),
			'layout'  => (string) ( $section['layout'] ?? '' ),
			'limit'   => (int) ( $section['limit'] ?? 3 ),
			'options' => array_map(
				static function ( $o ) {
					$o = (array) $o;
					return array(
						'label'  => mankai_app_finance_text( $o['label'] ?? '' ),
						'count'  => isset( $o['count'] ) ? (int) $o['count'] : null,
						'active' => ! empty( $o['active'] ),
						'url'    => mankai_app_url( (string) ( $o['url'] ?? '' ) ),
					);
				},
				(array) ( $section['options'] ?? $options )
			),
		);
	}
	return array(
		'key'       => sanitize_key( (string) ( $args['key'] ?? '' ) ),
		'label'     => (string) ( $args['label'] ?? '' ),
		'display'   => mankai_app_finance_text( $args['display'] ?? ( $args['label'] ?? '' ) ),
		'active'    => ! empty( $args['active'] ),
		'kind'      => $kind,
		'find'      => (string) ( $args['find_placeholder'] ?? '' ),
		'sections'  => $sections,
		'clear_url' => mankai_app_url( (string) ( $args['clear_url'] ?? '' ) ),
		'search'    => 'search' === $kind ? mankai_app_finance_column_search( (array) ( $args['search'] ?? array() ) ) : null,
	);
}

/**
 * A column's people search panel (mankai_admin_portal_column_filter_search_html()): its source, the address a pick
 * goes to (`__ID__` stands for the one picked), its words, the picker's words as the attribute holds them, and the
 * one in force.
 *
 * @param array<string,mixed> $search The column's `search` argument.
 * @return array<string,mixed>
 */
function mankai_app_finance_column_search( array $search ) {
	$chosen = (array) ( $search['chosen'] ?? array() );
	$name   = (string) ( $chosen['name'] ?? '' );
	$id     = (int) ( $chosen['id'] ?? 0 );
	return array(
		'source'      => sanitize_key( (string) ( $search['source'] ?? '' ) ),
		'url'         => (string) ( $search['url'] ?? '' ),
		'label'       => (string) ( $search['label'] ?? '' ),
		'placeholder' => (string) ( $search['placeholder'] ?? __( 'Search by name or email…', 'mankai-crm' ) ),
		'list_label'  => (string) ( $search['list_label'] ?? __( 'People', 'mankai-crm' ) ),
		'strings'     => (string) wp_json_encode( mankai_admin_portal_client_picker_strings() ),
		'chosen'      => '' === $name ? null : array(
			'name'   => mankai_app_finance_text( $name ),
			'sub'    => mankai_app_finance_text( $chosen['sub'] ?? '' ),
			'url'    => mankai_app_url( (string) ( $chosen['url'] ?? '' ) ),
			'avatar' => mankai_app_shape_person_avatar( mankai_ui_person_avatar_parts( $name, $name . '#' . $id, 'sm', (string) ( $chosen['avatar_url'] ?? '' ) ) ),
		),
	);
}

/**
 * A date range column as data, from the arguments mankai_admin_portal_date_range_filter_html() takes: its header in
 * words, the range's form (where it goes, the names, the filters it carries, the two days and their words, the quick
 * choices on the studio's clock, the first day of the week) and, for Payment records, the which-date choice.
 *
 * @param array<string,mixed> $args The date range's arguments.
 * @return array<string,mixed>
 */
function mankai_app_finance_date_column( array $args ) {
	$from  = mankai_admin_portal_date_range_day( $args['from'] ?? '' );
	$to    = mankai_admin_portal_date_range_day( $args['to'] ?? '' );
	$words = mankai_admin_portal_date_range_words( $from, $to );
	$label = (string) ( $args['label'] ?? '' );
	$day   = static function ( $ymd ) {
		return '' !== $ymd ? (string) date_i18n( __( 'M j, Y', 'mankai-crm' ), (int) strtotime( $ymd . ' 12:00:00' ) ) : '';
	};
	$quick = array();
	foreach ( mankai_admin_portal_date_range_quick_choices( (string) wp_date( 'Y-m-d' ) ) as $choice ) {
		$quick[] = array(
			'label' => (string) $choice['label'],
			'from'  => (string) $choice['from'],
			'to'    => (string) $choice['to'],
		);
	}
	$field        = (array) ( $args['field'] ?? array() );
	$col          = mankai_app_finance_column(
		array(
			'key'       => $args['key'] ?? '',
			'label'     => $label,
			'display'   => '' !== $words ? $words : (string) ( $args['idle'] ?? $label ),
			'active'    => '' !== $words || ! empty( $args['active'] ),
			'kind'      => 'dates',
			'clear_url' => (string) ( $args['clear_url'] ?? '' ),
		)
	);
	$col['dates'] = array(
		'key'       => sanitize_key( (string) ( $args['key'] ?? '' ) ),
		'action'    => mankai_app_url( (string) ( $args['action'] ?? '' ) ),
		'names'     => array_merge(
			array(
				'from' => 'from',
				'to'   => 'to',
			),
			(array) ( $args['names'] ?? array() )
		),
		'from'      => $from,
		'to'        => $to,
		'from_text' => $day( $from ),
		'to_text'   => $day( $to ),
		'carry'     => (object) array_map( 'strval', (array) ( $args['carry'] ?? array() ) ),
		'quick'     => $quick,
		'today'     => (string) wp_date( 'Y-m-d' ),
		'week'      => (int) get_option( 'start_of_week', 0 ),
		'field'     => empty( $field['options'] ) ? null : array(
			'name'    => (string) $field['name'],
			'label'   => (string) ( $field['label'] ?? '' ),
			'value'   => (string) ( $field['value'] ?? '' ),
			'options' => mankai_app_finance_choices( (array) $field['options'] ),
		),
	);
	return $col;
}

/**
 * An amount as the money lists print it (mankai_portal_format_money(): the symbol in bold, then the figure): raw in
 * minor units and the currency (mankai_app_money()), text, and the two printed parts.
 *
 * @param float|int|string $amount   Major units.
 * @param string           $currency ISO code.
 * @return array{raw:int,currency:string,text:string,symbol:string,figure:string}
 */
function mankai_app_finance_money( $amount, $currency ) {
	$money           = mankai_app_money( $amount, $currency );
	$parts           = mankai_portal_format_money_parts( $amount, $currency );
	$money['text']   = $parts['symbol'] . $parts['figure'];
	$money['symbol'] = $parts['symbol'];
	$money['figure'] = $parts['figure'];
	return $money;
}

/**
 * Words as the page shows them after printing them with esc_html(): a title WordPress gave as HTML text (its dashes and
 * quotes as entities) reads as the characters, the way the browser shows the PHP page's.
 *
 * @param string $text Text, possibly with entities.
 * @return string
 */
function mankai_app_finance_text( $text ) {
	return mankai_app_html_text( esc_html( (string) $text ) );
}

/**
 * Choices as { value, label }, in order.
 *
 * @param array<string,string> $choices Value => label.
 * @return array<int,array{value:string,label:string}>
 */
function mankai_app_finance_choices( array $choices ) {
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
 * The pages bar as data, from the arguments mankai_ap_render_list_pagination_bar() takes in its numbered form (a
 * list address and a page argument, shown even for one page): the words over the pages, Previous and Next, and each
 * page number or gap with its address, all made by PHP's own helpers.
 *
 * @param array<string,mixed> $args paged, per_page, total_items, max_pages, aria_label, list_url, page_arg, item_label.
 * @return array<string,mixed>|null Null when nothing matches (the bar is not printed).
 */
function mankai_app_finance_pager( array $args ) {
	$total = (int) ( $args['total_items'] ?? 0 );
	if ( $total < 1 ) {
		return null;
	}
	$paged = max( 1, (int) ( $args['paged'] ?? 1 ) );
	$per   = max( 1, (int) ( $args['per_page'] ?? 20 ) );
	$max   = max( 1, (int) ( $args['max_pages'] ?? 1 ) );
	$urls  = mankai_ap_list_page_urls( (string) ( $args['list_url'] ?? '' ), (string) ( $args['page_arg'] ?? '' ), $max );
	$link  = static function ( $n, $label ) use ( $urls ) {
		return array(
			'label' => $label,
			'url'   => mankai_app_url( (string) ( $urls[ $n ] ?? '' ) ),
		);
	};
	$pages = array();
	if ( $max > 1 ) {
		foreach ( mankai_ap_pagination_visible_pages( $paged, $max ) as $n ) {
			$pages[] = null === $n ? array( 'gap' => true ) : array(
				'gap'     => false,
				'n'       => (int) $n,
				'url'     => mankai_app_url( (string) ( $urls[ (int) $n ] ?? '' ) ),
				'current' => (int) $n === $paged,
			);
		}
	}
	return array(
		'aria_label' => (string) ( $args['aria_label'] ?? '' ),
		'meta'       => sprintf(
			/* translators: 1: First item # on page, 2: Last item # on page, 3: Total items, 4: Item noun. */
			__( 'Showing %1$s to %2$s of %3$s %4$s', 'mankai-crm' ),
			number_format_i18n( ( ( $paged - 1 ) * $per ) + 1 ),
			number_format_i18n( min( $total, $paged * $per ) ),
			number_format_i18n( $total ),
			trim( (string) ( $args['item_label'] ?? '' ) )
		),
		'prev'       => $max > 1 && $paged > 1 ? $link( $paged - 1, __( 'Previous', 'mankai-crm' ) ) : null,
		'next'       => $max > 1 && $paged < $max ? $link( $paged + 1, __( 'Next', 'mankai-crm' ) ) : null,
		'pages'      => $pages,
	);
}

/**
 * The details dialog's frame words (the footer shell, payment-records/ajax.php): its first title, Close and the
 * loading line.
 *
 * @return array<string,string>
 */
function mankai_app_finance_dialog_words() {
	return array(
		'detail_title'   => __( 'Payment details', 'mankai-crm' ),
		'detail_close'   => __( 'Close', 'mankai-crm' ),
		'detail_loading' => __( 'Loading…', 'mankai-crm' ),
	);
}

/**
 * A details dialog's link: the text and its address, '' when there is none.
 *
 * @param string $text Text.
 * @param string $url  Address, or ''.
 * @return array{text:string,url:string}
 */
function mankai_app_finance_link( $text, $url ) {
	return array(
		'text' => mankai_app_finance_text( $text ),
		'url'  => mankai_app_url( (string) $url ),
	);
}
