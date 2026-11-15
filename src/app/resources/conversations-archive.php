<?php
/**
 * Resource `conversations-archive`: the Archived chats page (route `conversations-archive`,
 * src/features/conversations/staff-archive.php) as data.
 *
 * `list` answers what the page prints for the page asked for, from the page's own functions
 * (mankai_conv_staff_archive_view(), mankai_conv_staff_archive_row_text()): twenty ended chats, newest first, with
 * the words each cell shows (the chat's name, the page it started on, when it started and ended, how many messages,
 * its rating) and the page's pager numbers. It sends no message text and no email address: the page prints none.
 * The page has no writes. Its Download transcript link is the PHP handler's own address, which checks the nonce and
 * the permission itself.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( function_exists( 'mankai_portal_lazy_require' ) ) {
	mankai_portal_lazy_require( 'features/conversations/staff-archive.php' );
}

/**
 * Permission for every operation here: the page's own, Messages staff.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_conversations_archive_may_view( array $args ) {
	unset( $args );
	return function_exists( 'mankai_conv_user_is_staff' ) && mankai_conv_user_is_staff();
}

/**
 * A number the way the page's pager prints it.
 *
 * @param int $n The number.
 * @return array{raw:int,text:string}
 */
function mankai_app_conversations_archive_number( $n ) {
	return array(
		'raw'  => (int) $n,
		'text' => (string) number_format_i18n( (int) $n ),
	);
}

/**
 * One ended chat, as the page prints its row.
 *
 * @param array<string,mixed> $text From mankai_conv_staff_archive_row_text().
 * @return array<string,mixed>
 */
function mankai_app_shape_conversations_archive_row( array $text ) {
	return array(
		'id'       => (int) $text['id'],
		'label'    => (string) $text['label'],
		'page'     => (string) $text['page'],
		'started'  => (string) $text['started'],
		'ended'    => (string) $text['ended'],
		'messages' => (int) $text['count'],
		'rating'   => (string) $text['rating'],
		'download' => mankai_app_url( (string) $text['download'] ),
	);
}

/**
 * The pager: the first and last chat shown, the total, and the first page's address with the argument a page number
 * goes in (page n > 1 is `list_url + '&' + page_arg + '=' + n`).
 *
 * @param array<string,mixed> $view From mankai_conv_staff_archive_view().
 * @return array<string,mixed>
 */
function mankai_app_shape_conversations_archive_pager( array $view ) {
	$urls = mankai_ap_list_page_urls( mankai_conv_staff_archive_url(), MANKAI_CONV_ARCHIVE_PAGE_ARG, 1 );
	$per  = (int) $view['per_page'];
	return array(
		'from'     => mankai_app_conversations_archive_number( ( ( (int) $view['paged'] - 1 ) * $per ) + 1 ),
		'to'       => mankai_app_conversations_archive_number( min( (int) $view['total'], (int) $view['paged'] * $per ) ),
		'total'    => mankai_app_conversations_archive_number( (int) $view['total'] ),
		'list_url' => mankai_app_url( (string) $urls[1] ),
		'page_arg' => MANKAI_CONV_ARCHIVE_PAGE_ARG,
	);
}

/**
 * `list`.
 *
 * @param array<string,mixed> $args `cp_conv_archive_page`.
 * @return array<string,mixed>
 */
function mankai_app_conversations_archive_op_list( array $args ) {
	$view = mankai_conv_staff_archive_view( (int) ( $args[ MANKAI_CONV_ARCHIVE_PAGE_ARG ] ?? 1 ) );
	$rows = array();
	foreach ( $view['rows'] as $row ) {
		$id     = absint( $row['id'] ?? 0 );
		$rows[] = mankai_app_shape_conversations_archive_row( mankai_conv_staff_archive_row_text( $row, (array) ( $view['details'][ $id ] ?? array() ), $view['scale'] ) );
	}
	$meta            = array(
		'close' => mankai_app_url( mankai_conv_staff_archive_messages_url() ),
		'total' => (int) $view['total'],
		'page'  => (int) $view['paged'],
		'pages' => (int) $view['max_pages'],
		'pager' => $view['total'] > 0 ? mankai_app_shape_conversations_archive_pager( $view ) : null,
	);
	$meta['version'] = mankai_app_version_of( array( $rows, $meta['total'], $meta['page'] ) );
	return mankai_app_ok( $rows, $meta );
}

/**
 * `strings`: the words the page prints.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_conversations_archive_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'title'            => __( 'Archived chats', 'mankai-crm' ),
			'close'            => __( 'Close', 'mankai-crm' ),
			'col_chat'         => __( 'Chat', 'mankai-crm' ),
			'col_page'         => __( 'Started on', 'mankai-crm' ),
			'col_started'      => __( 'Started', 'mankai-crm' ),
			'col_ended'        => __( 'Ended', 'mankai-crm' ),
			'col_messages'     => __( 'Messages', 'mankai-crm' ),
			'col_rating'       => __( 'Rating', 'mankai-crm' ),
			'col_actions'      => __( 'Actions', 'mankai-crm' ),
			'unknown_page'     => __( 'Unknown page', 'mankai-crm' ),
			'not_rated'        => __( 'Not rated', 'mankai-crm' ),
			'download'         => __( 'Download transcript', 'mankai-crm' ),
			'empty_title'      => __( 'No archived chats', 'mankai-crm' ),
			'empty_text'       => __( 'Guest chats land here when the guest ends them, or after a day with no new messages.', 'mankai-crm' ),
			'back_to_messages' => __( 'Back to Messages', 'mankai-crm' ),
			'pagination_label' => __( 'Archived chats pagination', 'mankai-crm' ),
			/* translators: 1: First item # on page, 2: Last item # on page, 3: Total items, 4: Item noun. */
			'showing'          => __( 'Showing %1$s to %2$s of %3$s %4$s', 'mankai-crm' ),
			'chats'            => __( 'archived chats', 'mankai-crm' ),
			'previous'         => __( 'Previous', 'mankai-crm' ),
			'next'             => __( 'Next', 'mankai-crm' ),
			'load_failed'      => __( 'Archived chats could not be loaded.', 'mankai-crm' ),
		)
	);
}
