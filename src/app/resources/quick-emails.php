<?php
/**
 * Resource `quick-emails`: the Quick responses page (route `quick-emails`, src/features/quick-emails/renderer.php)
 * as data.
 *
 * `list` reads what the page prints, through the page's own functions (the search, the pages, the preview).
 * The two writes are the page's own: `save` calls the function the page's save handler calls
 * (mankai_comm_quick_email_save(), which holds the rule that a name and a message are both needed) and `delete`
 * the one its delete handler calls (mankai_comm_quick_email_delete()). A write to a template carries that
 * template's `version`; an older one answers `conflict` with the template as it now is. A write answers the list
 * for the view it was made from (`cp_qe_search`, `cp_qe_page`), so the screen redraws without asking again.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_portal_lazy_require( 'features/quick-emails/renderer.php' );

/**
 * Permission for every operation here: the page's and its handlers', whoever manages the studio.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_quick_emails_may_manage( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * A template's version: changes whenever what the page shows of it does.
 *
 * @param array<string,mixed> $qe A stored template.
 * @return string
 */
function mankai_app_quick_emails_row_version( array $qe ) {
	return mankai_app_version_of( array( (string) ( $qe['id'] ?? '' ), (string) ( $qe['title'] ?? '' ), (string) ( $qe['body'] ?? '' ) ) );
}

/**
 * One template, as the page prints its row (and fills its Edit dialog).
 *
 * @param array<string,mixed> $qe A stored template.
 * @return array<string,mixed>
 */
function mankai_app_shape_quick_email( array $qe ) {
	$staff = mankai_app_is_staff();
	$body  = (string) ( $qe['body'] ?? '' );
	return array(
		'id'      => (string) ( $qe['id'] ?? '' ),
		'version' => mankai_app_quick_emails_row_version( $qe ),
		'title'   => (string) ( $qe['title'] ?? '' ),
		'body'    => $body,
		'preview' => mankai_comm_quick_email_preview( $body ),
		'may'     => array(
			'edit'   => $staff,
			'delete' => $staff,
		),
	);
}

/**
 * A number the way the page's pager prints it.
 *
 * @param int $n The number.
 * @return array{raw:int,text:string}
 */
function mankai_app_quick_emails_number( $n ) {
	return array(
		'raw'  => (int) $n,
		'text' => (string) number_format_i18n( (int) $n ),
	);
}

/**
 * The pages: the first and last template shown and the total, and the first page's address with the argument a
 * page number goes in (page n > 1 is `list_url + '&' + page_arg + '=' + n`).
 *
 * @param array<string,mixed> $page   From mankai_comm_quick_emails_page().
 * @param string              $search The words searched.
 * @return array<string,mixed>
 */
function mankai_app_shape_quick_emails_pager( array $page, $search ) {
	$list = mankai_admin_portal_url( 'quick-emails' );
	if ( '' !== $search ) {
		$list = add_query_arg( 'cp_qe_search', $search, $list );
	}
	$urls = mankai_ap_list_page_urls( $list, (string) $page['page_arg'], 1 );
	$per  = (int) $page['per_page'];
	return array(
		'from'     => mankai_app_quick_emails_number( ( ( (int) $page['paged'] - 1 ) * $per ) + 1 ),
		'to'       => mankai_app_quick_emails_number( min( (int) $page['total'], (int) $page['paged'] * $per ) ),
		'total'    => mankai_app_quick_emails_number( (int) $page['total'] ),
		'list_url' => mankai_app_url( (string) $urls[1] ),
		'page_arg' => (string) $page['page_arg'],
	);
}

/**
 * The bar's heading: the page's title with the number of saved templates.
 *
 * @param int $count How many templates are saved.
 * @return string
 */
function mankai_app_quick_emails_heading( $count ) {
	if ( $count < 1 ) {
		return __( 'Quick responses', 'mankai-crm' );
	}
	return sprintf(
		/* translators: %d: number of saved templates */
		__( 'Quick responses (%d)', 'mankai-crm' ),
		$count
	);
}

/**
 * The list for a view, with what the page draws around it.
 *
 * @param array<string,mixed> $args  `cp_qe_search` and `cp_qe_page`.
 * @param string              $saved What a write just did (added, saved, deleted), or ''.
 * @param string              $id    The template a write touched, or ''.
 * @return array<string,mixed>
 */
function mankai_app_quick_emails_answer( array $args, $saved = '', $id = '' ) {
	$all             = mankai_comm_quick_emails_follow_stock( mankai_comm_quick_emails_all() );
	$search         = (string) ( $args['cp_qe_search'] ?? '' );
	$found           = mankai_comm_quick_emails_found( $all, $search );
	$page            = mankai_comm_quick_emails_page( $found, (int) ( $args['cp_qe_page'] ?? 1 ) );
	$rows            = array_map( 'mankai_app_shape_quick_email', $page['items'] );
	$meta            = array(
		'may'      => array( 'add' => mankai_app_is_staff() ),
		'heading'  => mankai_app_quick_emails_heading( count( $all ) ),
		'close'    => mankai_app_url( mankai_admin_portal_url( 'conversations' ) ),
		'total'    => count( $found ),
		'page'     => (int) $page['paged'],
		'pages'    => (int) $page['max_pages'],
		'filtered' => '' !== $search,
		'pager'    => $found ? mankai_app_shape_quick_emails_pager( $page, $search ) : null,
		'filters'  => array(
			'search' => $search,
			'paged'  => (int) $page['paged'],
		),
		'saved'    => (string) $saved,
		'key'      => (string) $id,
	);
	$meta['version'] = mankai_app_version_of( array( $rows, $meta['heading'], $meta['total'], $meta['page'], $meta['filters'] ) );
	return mankai_app_ok( $rows, $meta );
}

/**
 * `list`.
 *
 * @param array<string,mixed> $args `cp_qe_search`, `cp_qe_page`.
 * @return array<string,mixed>
 */
function mankai_app_quick_emails_op_list( array $args ) {
	return mankai_app_quick_emails_answer( $args );
}

/**
 * Check a write's id and version against the template it names.
 *
 * @param array<string,mixed> $args The operation's arguments (`id`, `version`).
 * @return array<string,mixed>|null A refusal, or null when the write may go ahead.
 */
function mankai_app_quick_emails_refusal( array $args ) {
	$id = (string) ( $args['id'] ?? '' );
	if ( '' === $id ) {
		return mankai_app_fail( 'invalid', '', array( 'id' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	foreach ( mankai_comm_quick_emails_follow_stock( mankai_comm_quick_emails_all() ) as $qe ) {
		if ( (string) ( $qe['id'] ?? '' ) !== $id ) {
			continue;
		}
		$now = mankai_app_shape_quick_email( $qe );
		if ( '' === (string) ( $args['version'] ?? '' ) ) {
			return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
		}
		return $now['version'] === (string) $args['version'] ? null : mankai_app_fail( 'conflict', '', array(), array( 'current' => $now ) );
	}
	return mankai_app_fail( 'not_found' );
}

/**
 * `save`: adds a template (no `id`), or changes the one named by `id` and `version`.
 *
 * @param array<string,mixed> $args id, version, title, body and the view.
 * @return array<string,mixed>
 */
function mankai_app_quick_emails_op_save( array $args ) {
	$id = (string) ( $args['id'] ?? '' );
	if ( '' !== $id ) {
		$refused = mankai_app_quick_emails_refusal( $args );
		if ( $refused ) {
			return $refused;
		}
	}
	$saved = mankai_comm_quick_email_save( (string) ( $args['title'] ?? '' ), (string) ( $args['body'] ?? '' ), $id );
	if ( 'invalid' === $saved['status'] ) {
		return mankai_app_fail( 'invalid', __( 'Please fill in both fields.', 'mankai-crm' ), array( 'title' => __( 'Please fill in both fields.', 'mankai-crm' ) ) );
	}
	if ( 'not_found' === $saved['status'] ) {
		return mankai_app_fail( 'not_found' );
	}
	return mankai_app_quick_emails_answer( $args, $saved['status'], $saved['id'] );
}

/**
 * `delete`: the template named by `id` and `version`.
 *
 * @param array<string,mixed> $args id, version and the view.
 * @return array<string,mixed>
 */
function mankai_app_quick_emails_op_delete( array $args ) {
	$refused = mankai_app_quick_emails_refusal( $args );
	if ( $refused ) {
		return $refused;
	}
	$id = (string) $args['id'];
	return 'deleted' === mankai_comm_quick_email_delete( $id )
		? mankai_app_quick_emails_answer( $args, 'deleted', $id )
		: mankai_app_fail( 'not_found' );
}

/**
 * `strings`: the words the page prints.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_quick_emails_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'title'                => __( 'Quick responses', 'mankai-crm' ),
			'search'               => __( 'Search templates', 'mankai-crm' ),
			'search_placeholder'   => __( 'Search templates…', 'mankai-crm' ),
			'new'                  => __( 'New template', 'mankai-crm' ),
			'new_short'            => __( '+ New', 'mankai-crm' ),
			'close'                => __( 'Close', 'mankai-crm' ),
			'col_template'         => __( 'Template', 'mankai-crm' ),
			'col_preview'          => __( 'Preview', 'mankai-crm' ),
			'col_actions'          => __( 'Actions', 'mankai-crm' ),
			'edit'                 => __( 'Edit', 'mankai-crm' ),
			'delete'               => __( 'Delete', 'mankai-crm' ),
			'empty_title'          => __( 'No templates yet', 'mankai-crm' ),
			'empty_text'           => __( 'Save common responses you send often, then insert them from the Templates dropdown.', 'mankai-crm' ),
			'empty_filtered_title' => __( 'No templates match your search', 'mankai-crm' ),
			'empty_filtered_text'  => __( 'Try a different search or clear the filter.', 'mankai-crm' ),
			'clear_search'         => __( 'Clear search', 'mankai-crm' ),
			'pagination_label'     => __( 'Quick response pagination', 'mankai-crm' ),
			/* translators: 1: First item # on page, 2: Last item # on page, 3: Total items, 4: Item noun. */
			'showing'              => __( 'Showing %1$s to %2$s of %3$s %4$s', 'mankai-crm' ),
			'templates'            => __( 'templates', 'mankai-crm' ),
			'previous'             => __( 'Previous', 'mankai-crm' ),
			'next'                 => __( 'Next', 'mankai-crm' ),
			'new_title'            => __( 'New template', 'mankai-crm' ),
			'edit_title'           => __( 'Edit template', 'mankai-crm' ),
			'template_name'        => __( 'Template name', 'mankai-crm' ),
			'name_placeholder'     => __( 'e.g. Thank You Response', 'mankai-crm' ),
			'message_body'         => __( 'Message body', 'mankai-crm' ),
			'body_placeholder'     => __( 'Type your template message here...', 'mankai-crm' ),
			'cancel'               => __( 'Cancel', 'mankai-crm' ),
			'save_template'        => __( 'Save template', 'mankai-crm' ),
			'saving'               => __( 'Saving…', 'mankai-crm' ),
			'toast_saved'          => __( 'Saved', 'mankai-crm' ),
			'saved_message'        => __( 'Quick response template saved.', 'mankai-crm' ),
			'toast_deleted'        => __( 'Deleted', 'mankai-crm' ),
			'deleted_message'      => __( 'Quick response deleted.', 'mankai-crm' ),
			'toast_error'          => __( 'Error', 'mankai-crm' ),
			'delete_title'         => __( 'Delete quick response', 'mankai-crm' ),
			'delete_message'       => __( 'Delete this quick response template?', 'mankai-crm' ),
			'load_failed'          => __( 'Quick responses could not be loaded.', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'quick-emails' ) )
	);
}
