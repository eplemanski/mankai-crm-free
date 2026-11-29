<?php
/**
 * Resource `doc-templates`: the Documents list (route `doc-templates`, src/features/doc-templates/renderer.php) as
 * data.
 *
 * `list` reads through the page's own functions: the templates a search and a category leave
 * (mankai_portal_admin_document_templates_view()), a row's words and links
 * (mankai_portal_admin_document_template_row()), the Category column filter's options and addresses
 * (mankai_portal_admin_document_templates_category_filter_args()), twenty to a page (mankai_ap_paginate_items()), and
 * the New template dialog's cards (mankai_portal_doc_start_choice_spec()): Start from scratch and the starts a module
 * adds, or no dialog where no module adds one, as the page's function answers it; nothing here depends on which add-ons are active. The list has no write: a row's Edit link opens the
 * editor and its Delete link is the page's own admin-post link with its nonce and the CRM's confirm.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_portal_lazy_require( 'features/doc-templates/renderer.php' );

/**
 * Permission for every operation here: the page's, whoever manages the document templates.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_doc_templates_may_view( array $args ) {
	unset( $args );
	return mankai_app_is_staff() && function_exists( 'mankai_portal_user_can_manage_document_templates' ) && mankai_portal_user_can_manage_document_templates();
}

/**
 * A word the page prints through esc_html(), as the browser shows it: a stored "&amp;" is read once, as the page's
 * own markup is, so the screen can set it as text.
 *
 * @param mixed $text What the page escapes.
 * @return string
 */
function mankai_app_doc_templates_text( $text ) {
	return mankai_app_html_text( esc_html( (string) $text ) );
}

/**
 * One template, as its row prints it.
 *
 * @param array<string,mixed>  $tpl        A saved template.
 * @param array<string,string> $categories Category labels by key.
 * @param string               $page_url   The hub's address.
 * @param string               $nonce      The delete link's nonce.
 * @return array<string,mixed>
 */
function mankai_app_shape_doc_template( array $tpl, array $categories, $page_url, $nonce ) {
	$row = mankai_portal_admin_document_template_row( $tpl, $categories, $page_url, $nonce );
	return array(
		'id'       => (string) $row['id'],
		'title'    => mankai_app_doc_templates_text( $row['title'] ),
		'snippet'  => mankai_app_doc_templates_text( $row['snippet'] ),
		'category' => array(
			'key'   => (string) $row['cat_key'],
			'label' => mankai_app_doc_templates_text( $row['cat_label'] ),
		),
		'updated'  => mankai_app_doc_templates_text( $row['updated'] ),
		'urls'     => array(
			'edit'   => mankai_app_url( $row['edit_url'] ),
			'delete' => mankai_app_url( $row['delete_url'] ),
		),
	);
}

/**
 * A number the way the page's pager prints it.
 *
 * @param int $n The number.
 * @return array{raw:int,text:string}
 */
function mankai_app_doc_templates_number( $n ) {
	return array(
		'raw'  => (int) $n,
		'text' => (string) number_format_i18n( (int) $n ),
	);
}

/**
 * The pages: the first and last template shown and the total, and the first page's address with the argument a page
 * number goes in (page n > 1 is `list_url + '&' + page_arg + '=' + n`).
 *
 * @param array<string,mixed> $page     From mankai_ap_paginate_items().
 * @param string              $list_url The list's address with its filters.
 * @return array<string,mixed>
 */
function mankai_app_shape_doc_templates_pager( array $page, $list_url ) {
	$per  = max( 1, (int) $page['per_page'] );
	$urls = mankai_ap_list_page_urls( $list_url, (string) $page['page_arg'], 1 );
	return array(
		'from'     => mankai_app_doc_templates_number( ( ( (int) $page['paged'] - 1 ) * $per ) + 1 ),
		'to'       => mankai_app_doc_templates_number( min( (int) $page['total'], (int) $page['paged'] * $per ) ),
		'total'    => mankai_app_doc_templates_number( (int) $page['total'] ),
		'list_url' => mankai_app_url( (string) $urls[1] ),
		'page_arg' => (string) $page['page_arg'],
	);
}

/**
 * The Category column's filter as the page makes it, when the page shows one (more than one category in use): the
 * header's words, and the options with the templates each leaves and the address that chooses it.
 *
 * @param array<string,mixed> $fa Filter args (mankai_portal_admin_document_templates_category_filter_args()).
 * @return array<string,mixed>|null
 */
function mankai_app_shape_doc_templates_category( array $fa ) {
	if ( count( (array) $fa['cat_options'] ) < 2 ) {
		return null;
	}
	$args    = mankai_portal_admin_document_templates_category_filter_args( $fa );
	$options = array();
	foreach ( (array) $args['sections'][0]['options'] as $option ) {
		$options[] = array(
			'label'      => mankai_app_doc_templates_text( $option['label'] ),
			'count'      => (int) $option['count'],
			'count_text' => (string) number_format_i18n( (int) $option['count'] ),
			'active'     => (bool) $option['active'],
			'url'        => mankai_app_url( (string) $option['url'] ),
		);
	}
	return array(
		'key'       => (string) $args['key'],
		'label'     => (string) $args['label'],
		'display'   => mankai_app_doc_templates_text( $args['display'] ),
		'active'    => (bool) $args['active'],
		'limit'     => (int) $args['sections'][0]['limit'],
		'options'   => $options,
		'clear_url' => mankai_app_url( (string) $args['clear_url'] ),
	);
}

/**
 * The New template dialog: the page's cards as data (mankai_app_shape_choice_dialog()), with a card's badge and link
 * where a module's card carries them; null where no module offers a start (the page then has no dialog).
 *
 * @param string $page_url The hub's address.
 * @return array<string,mixed>|null
 */
function mankai_app_shape_doc_templates_start( $page_url ) {
	$spec = mankai_portal_doc_start_choice_spec( $page_url );
	if ( null === $spec ) {
		return null; // No module offers a start besides a blank document: no dialog (start-choice.php).
	}
	$dialog = mankai_app_shape_choice_dialog( $spec );
	foreach ( array_values( (array) $spec['panes']['pick']['cards'] ) as $i => $card ) {
		if ( ! empty( $card['badge'] ) ) {
			$dialog['panes'][0]['cards'][ $i ]['badge'] = (string) $card['badge'];
		}
		if ( ! empty( $card['cta']['url'] ) && ! empty( $card['cta']['label'] ) ) {
			$dialog['panes'][0]['cards'][ $i ]['cta'] = array(
				'label' => (string) $card['cta']['label'],
				'url'   => mankai_app_url( (string) $card['cta']['url'] ),
			);
		}
	}
	return $dialog;
}

/**
 * What a view's arguments say, as the page's address arguments: the router writes them into the address (a
 * remembered view too).
 *
 * @param array<string,mixed> $filters search, cat, paged and entity.
 * @return array<string,string>
 */
function mankai_app_doc_templates_params( array $filters ) {
	$params = array(
		'cp_doc_search' => (string) $filters['search'],
		'cp_doc_cat'    => (string) $filters['cat'],
		'cp_dt_page'    => $filters['paged'] > 1 ? (string) $filters['paged'] : '',
		'cp_doc_entity' => (string) $filters['entity'],
	);
	return array_filter(
		$params,
		static function ( $value ) {
			return '' !== $value;
		}
	);
}

/**
 * `list`: one page of the templates, with what the page draws around them.
 *
 * @param array<string,mixed> $args Address arguments (declared in screens/doc-templates.php).
 * @return array<string,mixed>
 */
function mankai_app_doc_templates_op_list( array $args ) {
	$args       = mankai_app_list_memory_args( 'doc-templates', $args, (array) ( mankai_app_resources()['doc-templates']['ops']['list']['args'] ?? array() ) );
	$templates  = mankai_portal_doc_get_templates();
	$categories = mankai_portal_doc_get_categories();
	$entity     = mankai_portal_doc_locked_entity( (int) ( $args['cp_doc_entity'] ?? 0 ) );
	$page_url   = mankai_admin_portal_url( 'doc-templates', $entity ? array( 'cp_doc_entity' => (string) $entity['id'] ) : array() );
	$view       = mankai_portal_admin_document_templates_view( $templates, $categories, (string) ( $args['cp_doc_cat'] ?? '' ), (string) ( $args['cp_doc_search'] ?? '' ) );
	$search     = (string) ( $args['cp_doc_search'] ?? '' );
	$fa         = array(
		'search_action'  => $page_url,
		'base_url'       => $page_url,
		'clear_list_url' => remove_query_arg( array( 'cp_doc_cat', 'cp_doc_search' ), $page_url ),
		'search'         => $search,
		'cat'            => $view['cat'],
		'cat_options'    => $view['cat_options'],
		'templates'      => $templates,
		'entity_id'      => $entity ? (string) $entity['id'] : '',
	);
	$page       = mankai_ap_paginate_items( $view['view'], 'cp_dt_page', 20, (int) ( $args['cp_dt_page'] ?? 1 ) );
	$list_url   = mankai_portal_admin_document_templates_list_url( $fa );
	$nonce      = wp_create_nonce( 'mankai_portal_doc_templates' );
	$rows       = array();
	foreach ( $page['items'] as $tpl ) {
		$rows[] = mankai_app_shape_doc_template( (array) $tpl, $categories, $page_url, $nonce );
	}
	$notices = array();
	foreach ( array(
		'saved'   => 'cp_portal_doc_saved',
		'deleted' => 'cp_portal_doc_deleted',
	) as $name => $arg ) {
		if ( '' !== (string) ( $args[ $arg ] ?? '' ) ) {
			$notices[] = $name;
		}
	}
	$filters         = array(
		'search' => $search,
		'cat'    => $view['cat'],
		'paged'  => (int) $page['paged'],
		'entity' => $entity ? (string) $entity['id'] : '',
	);
	$meta            = array(
		'may'      => array( 'add' => true ),
		'total'    => (int) $page['total'],
		'all'      => count( $templates ),
		'page'     => (int) $page['paged'],
		'pages'    => (int) $page['max_pages'],
		'filtered' => '' !== $search || '' !== $view['cat'],
		'pager'    => $page['total'] > 0 ? mankai_app_shape_doc_templates_pager( $page, $list_url ) : null,
		'filters'  => $filters,
		'category' => mankai_app_shape_doc_templates_category( $fa ),
		'urls'     => array(
			'page'  => mankai_app_url( $page_url ),
			'new'   => mankai_app_url( add_query_arg( 'new', '1', $page_url ) ),
			'clear' => mankai_app_url( (string) $fa['clear_list_url'] ),
		),
		'carry'    => array_filter(
			array(
				'cp_doc_cat'    => $view['cat'],
				'cp_doc_entity' => $filters['entity'],
			),
			static function ( $value ) {
				return '' !== $value;
			}
		),
		'notices'  => $notices,
		'start'    => mankai_app_shape_doc_templates_start( $page_url ),
		'params'   => (object) mankai_app_doc_templates_params( $filters ),
	);
	$meta['version'] = mankai_app_version_of( array( $rows, $meta['total'], $meta['all'], $meta['page'], $meta['filters'], $meta['category'], $meta['notices'] ) );
	return mankai_app_ok( $rows, $meta );
}

/**
 * `strings`: the words the page prints that are not in the data.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_doc_templates_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'title'                => __( 'Documents', 'mankai-crm' ),
			'description'          => __( 'Reusable contracts and agreements-edit a template, then send from a session. Templates are one site-wide library: every staff member with document access sees and edits the same set.', 'mankai-crm' ),
			'search'               => __( 'Search', 'mankai-crm' ),
			'search_label'         => __( 'Search documents', 'mankai-crm' ),
			'search_placeholder'   => __( 'Search documents…', 'mankai-crm' ),
			'new'                  => __( 'New template', 'mankai-crm' ),
			'new_short'            => __( '+ New', 'mankai-crm' ),
			'col_template'         => __( 'Template', 'mankai-crm' ),
			'col_category'         => __( 'Category', 'mankai-crm' ),
			'col_updated'          => __( 'Updated', 'mankai-crm' ),
			'col_actions'          => __( 'Actions', 'mankai-crm' ),
			'edit'                 => __( 'Edit', 'mankai-crm' ),
			'delete'               => __( 'Delete', 'mankai-crm' ),
			'delete_confirm'       => __( 'Delete this template? Existing rendered documents are not affected.', 'mankai-crm' ),
			'delete_title'         => __( 'Delete template', 'mankai-crm' ),
			'saved'                => __( 'Template saved.', 'mankai-crm' ),
			'deleted'              => __( 'Template deleted.', 'mankai-crm' ),
			'empty_title'          => __( 'No document templates yet', 'mankai-crm' ),
			'empty_text'           => __( 'Write a contract or agreement once, then send it to any client for e-signature - names, dates, and amounts fill in automatically.', 'mankai-crm' ),
			'empty_cta'            => __( 'Create your first template', 'mankai-crm' ),
			'empty_filtered_title' => __( 'No templates match these filters', 'mankai-crm' ),
			'empty_filtered_text'  => __( 'Try clearing search or category filters to see all templates.', 'mankai-crm' ),
			'clear_filters'        => __( 'Clear filters', 'mankai-crm' ),
			'pagination_label'     => __( 'Document template pagination', 'mankai-crm' ),
			/* translators: 1: First item # on page, 2: Last item # on page, 3: Total items, 4: Item noun. */
			'showing'              => __( 'Showing %1$s to %2$s of %3$s %4$s', 'mankai-crm' ),
			'templates'            => __( 'templates', 'mankai-crm' ),
			'previous'             => __( 'Previous', 'mankai-crm' ),
			'next'                 => __( 'Next', 'mankai-crm' ),
			'load_failed'          => __( 'The templates could not be loaded.', 'mankai-crm' ),
			'retry'                => __( 'Try again', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'doc-templates' ) )
	);
}
