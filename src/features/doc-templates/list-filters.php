<?php
/**
 * The document templates list's filters (route doc-templates): the templates a search and a
 * category leave, a row's facts, and what the Category column filter is made of. The browser-drawn list
 * (src/app/resources/doc-templates.php) reads them.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A template's category key.
 *
 * @param array<string,mixed> $tpl A saved template.
 * @return string
 */
function mankai_portal_admin_document_templates_category( $tpl ) {
	return (string) ( $tpl['category'] ?? 'general' );
}

/**
 * What the hub's list shows for a search and a category: the categories in use (key => label, in the order they first
 * appear), the category when it is one of them (else ''), and the templates they leave.
 *
 * @param array<int|string,array<string,mixed>> $templates  Saved templates.
 * @param array<string,string>                  $categories Category labels by key.
 * @param string                                $cat        The category asked for, or ''.
 * @param string                                $search     Search words, or ''.
 * @return array{cat:string,cat_options:array<string,string>,view:array<int,array<string,mixed>>}
 */
function mankai_portal_admin_document_templates_view( array $templates, array $categories, $cat, $search ) {
	$used = array();
	foreach ( $templates as $tpl ) {
		$used[ $tpl['category'] ?? 'general' ] = true;
	}
	$cat_options = array();
	foreach ( array_keys( $used ) as $cat_key ) {
		$cat_options[ $cat_key ] = $categories[ $cat_key ] ?? ucfirst( (string) $cat_key );
	}
	$cat = (string) $cat;
	if ( '' !== $cat && ! isset( $cat_options[ $cat ] ) ) {
		$cat = '';
	}
	return array(
		'cat'         => $cat,
		'cat_options' => $cat_options,
		'view'        => mankai_portal_admin_document_templates_filter( $templates, $cat, $search ),
	);
}

/**
 * What a template's row shows, and where its links go.
 *
 * @param array<string,mixed>  $tpl        A saved template.
 * @param array<string,string> $categories Category labels by key.
 * @param string               $page_url   The hub's address (the edit link's base).
 * @param string               $nonce      The delete link's nonce.
 * @return array<string,string> id, title, cat_key, cat_label, snippet, updated (the cell's words), edit_url, delete_url.
 */
function mankai_portal_admin_document_template_row( array $tpl, array $categories, $page_url, $nonce ) {
	$id           = esc_attr( $tpl['id'] ?? '' );
	$cat_key      = $tpl['category'] ?? 'general';
	$display_date = ! empty( $tpl['updated_at'] ) ? $tpl['updated_at'] : ( $tpl['created_at'] ?? '' );
	return array(
		'id'         => $id,
		'title'      => $tpl['title'] ?? __( '(Untitled)', 'mankai-crm' ),
		'cat_key'    => $cat_key,
		'cat_label'  => $categories[ $cat_key ] ?? ucfirst( $cat_key ),
		'snippet'    => mb_strimwidth( wp_strip_all_tags( $tpl['body'] ?? '' ), 0, 120, '…' ),
		/* translators: %s: the date the template was last saved. */
		'updated'    => $display_date ? sprintf( __( 'Updated %s', 'mankai-crm' ), $display_date ) : '-',
		'edit_url'   => add_query_arg( 'edit', $id, $page_url ),
		'delete_url' => admin_url( 'admin-post.php?action=mankai_portal_delete_doc_template&template_id=' . $id . '&_wpnonce=' . $nonce ),
	);
}

/**
 * The templates in a category whose title or text holds the search words.
 *
 * @param array<int|string,array<string,mixed>> $templates Saved templates.
 * @param string                                $cat       Category key, or '' for every category.
 * @param string                                $search    Search words, or ''.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_admin_document_templates_filter( array $templates, $cat, $search ) {
	$lower  = static fn( $text ) => function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
	$needle = $lower( (string) $search );
	$out    = array();
	foreach ( $templates as $tpl ) {
		if ( '' !== (string) $cat && mankai_portal_admin_document_templates_category( $tpl ) !== (string) $cat ) {
			continue;
		}
		$text = (string) ( $tpl['title'] ?? '' ) . ' ' . wp_strip_all_tags( (string) ( $tpl['body'] ?? '' ) );
		if ( '' !== $needle && false === strpos( $lower( $text ), $needle ) ) {
			continue;
		}
		$out[] = $tpl;
	}
	return $out;
}

/**
 * The list's address with the search and category, and a change (a value of '' drops that one).
 *
 * @param array<string,mixed>  $fa     Filter args: base_url, search, cat.
 * @param array<string,string> $change Query arg => value.
 * @return string
 */
function mankai_portal_admin_document_templates_list_url( array $fa, array $change = array() ) {
	$query = array_merge(
		array(
			'cp_doc_search' => (string) ( $fa['search'] ?? '' ),
			'cp_doc_cat'    => (string) ( $fa['cat'] ?? '' ),
		),
		$change
	);
	$query = array_filter( $query, static fn( $value ) => '' !== (string) $value );
	return add_query_arg( array_map( 'rawurlencode', $query ), (string) ( $fa['base_url'] ?? '' ) );
}

/**
 * What the Category header's column filter is made of: one option per category in use with the templates the search
 * leaves in it. The header shows the chosen category; choosing it again, or Clear, drops it.
 *
 * @param array<string,mixed> $fa Filter args: base_url, search, cat, cat_options (key => label) and
 *                                templates (every template, for the counts).
 * @return array<string,mixed> The arguments of mankai_admin_portal_column_filter_html().
 */
function mankai_portal_admin_document_templates_category_filter_args( array $fa ) {
	$cat      = (string) ( $fa['cat'] ?? '' );
	$labels   = (array) ( $fa['cat_options'] ?? array() );
	$searched = mankai_portal_admin_document_templates_filter( (array) ( $fa['templates'] ?? array() ), '', (string) ( $fa['search'] ?? '' ) );
	$counts   = array_count_values( array_map( 'mankai_portal_admin_document_templates_category', $searched ) );
	$options  = array();
	foreach ( $labels as $key => $label ) {
		$on        = (string) $key === $cat;
		$options[] = array(
			'label'  => (string) $label,
			'count'  => (int) ( $counts[ $key ] ?? 0 ),
			'active' => $on,
			'url'    => mankai_portal_admin_document_templates_list_url( $fa, array( 'cp_doc_cat' => $on ? '' : (string) $key ) ),
		);
	}
	return array(
		'key'       => 'doc-category',
		'label'     => __( 'Category', 'mankai-crm' ),
		'display'   => (string) ( $labels[ $cat ] ?? __( 'Category', 'mankai-crm' ) ),
		'active'    => '' !== $cat,
		'sections'  => array(
			array(
				'total'   => count( $searched ),
				'limit'   => count( $options ),
				'options' => $options,
			),
		),
		'clear_url' => mankai_portal_admin_document_templates_list_url( $fa, array( 'cp_doc_cat' => '' ) ),
	);
}
