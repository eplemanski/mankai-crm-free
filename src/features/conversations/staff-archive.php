<?php
/**
 * Archived chats: a read-only records table.
 *
 * Archive is where ended guest chats go (see lifecycle.php). They are records,
 * not work, so they are not a bucket in the Messages rail; this page is the one
 * place they appear. Nothing here reopens or replies.
 *
 * It opens from the Messages dropdown, so it takes the shell's close-style
 * command bar, and its table mirrors the Session Types list.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- queries
// interpolate only table names built from $wpdb->prefix; values use prepare().

if ( ! defined( 'MANKAI_CONV_ARCHIVE_PAGE_ARG' ) ) {
	define( 'MANKAI_CONV_ARCHIVE_PAGE_ARG', 'cp_conv_archive_page' );
}

/**
 * URL of the archive page.
 *
 * @return string
 */
function mankai_conv_staff_archive_url() {
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		return (string) mankai_admin_portal_url( 'conversations-archive' );
	}
	return admin_url( 'admin.php?page=mankai&route=conversations-archive' );
}

/**
 * WHERE clause for the archive.
 *
 * The merge check is load-bearing: a guest thread folded into a client's thread
 * is tombstoned with status 'archived' too, and without it every merge would
 * show up here as a fake ended chat.
 *
 * @return string
 */
function mankai_conv_staff_archive_where() {
	return "status = 'archived' AND merged_into_conversation_id = 0 AND deleted_at IS NULL";
}

/**
 * Total archived chats.
 *
 * @return int
 */
function mankai_conv_staff_archive_count() {
	global $wpdb;

	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return 0;
	}

	$table = mankai_conv_table();
	$where = mankai_conv_staff_archive_where();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" );
}

/**
 * One page of archived chats, most recently ended first.
 *
 * @param int $paged    1-based page.
 * @param int $per_page Rows per page.
 * @return array<int, array<string,mixed>>
 */
function mankai_conv_staff_archive_rows( $paged, $per_page ) {
	global $wpdb;

	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return array();
	}

	$table    = mankai_conv_table();
	$where    = mankai_conv_staff_archive_where();
	$per_page = max( 1, absint( $per_page ) );
	$offset   = ( max( 1, absint( $paged ) ) - 1 ) * $per_page;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, subject, created_at, ended_at, updated_at, csat_score
			 FROM {$table}
			 WHERE {$where}
			 ORDER BY COALESCE(ended_at, updated_at) DESC, id DESC
			 LIMIT %d OFFSET %d",
			$per_page,
			$offset
		),
		ARRAY_A
	);

	return is_array( $rows ) ? $rows : array();
}

/**
 * Message count and the page each chat started on, for one page of rows.
 *
 * @param int[] $ids Conversation IDs.
 * @return array<int, array{count?:int,page?:string}>
 */
function mankai_conv_staff_archive_details( array $ids ) {
	global $wpdb;

	$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	$out = array();
	if ( ! $ids || ! function_exists( 'mankai_conv_messages_table' ) ) {
		return $out;
	}

	$msgs = mankai_conv_messages_table();
	$in   = implode( ',', $ids ); // Integers only: every value passed through absint() above.

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$counts = $wpdb->get_results(
		"SELECT conversation_id, COUNT(*) AS n FROM {$msgs}
		 WHERE conversation_id IN ({$in}) AND kind = 'message' AND deleted_at IS NULL
		 GROUP BY conversation_id",
		ARRAY_A
	);
	foreach ( (array) $counts as $r ) {
		$out[ absint( $r['conversation_id'] ) ]['count'] = absint( $r['n'] );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$first = $wpdb->get_results(
		"SELECT m.conversation_id, m.ctx_title, m.ctx_path
		 FROM {$msgs} m
		 INNER JOIN (
			SELECT conversation_id, MIN(seq) AS s FROM {$msgs}
			WHERE conversation_id IN ({$in}) AND kind = 'message' AND author_type = 'client' AND deleted_at IS NULL
			GROUP BY conversation_id
		 ) f ON f.conversation_id = m.conversation_id AND f.s = m.seq",
		ARRAY_A
	);
	foreach ( (array) $first as $r ) {
		$title = trim( (string) ( $r['ctx_title'] ?? '' ) );
		$path  = trim( (string) ( $r['ctx_path'] ?? '' ) );
		$out[ absint( $r['conversation_id'] ) ]['page'] = '' !== $title ? $title : $path;
	}

	return $out;
}

/**
 * Site-local display of a stored UTC time.
 *
 * @param string $gmt 'Y-m-d H:i:s' UTC.
 * @return string
 */
function mankai_conv_staff_archive_when( $gmt ) {
	if ( function_exists( 'mankai_conv_transcript_local_time' ) ) {
		return mankai_conv_transcript_local_time( (string) $gmt );
	}
	return (string) $gmt;
}

/**
 * The archive's empty state: when chats land here, and the way back to Messages.
 *
 * @param string $messages_url The Messages list.
 * @return void
 */
function mankai_conv_staff_archive_echo_empty( $messages_url ) {
	echo '<div class="crm-empty crm-empty--ap-list cp-conv-archive-empty" role="status">';
	echo '<span class="dashicons dashicons-archive crm-empty__icon-dash" aria-hidden="true"></span>';
	echo '<p class="crm-empty__title">' . esc_html__( 'No archived chats', 'mankai-crm' ) . '</p>';
	echo '<p class="crm-empty__text">' . esc_html__( 'Guest chats land here when the guest ends them, or after a day with no new messages.', 'mankai-crm' ) . '</p>';
	echo '<a href="' . esc_url( $messages_url ) . '" class="crm-btn crm-btn--secondary crm-empty__cta">' . esc_html__( 'Back to Messages', 'mankai-crm' ) . '</a>';
	echo '</div>';
}

/**
 * What the archive shows for a page: the page asked for (kept inside the pages there are), the total, and the rows with
 * their message counts and first pages. The browser-drawn screen asks for the same thing (src/app/resources/
 * conversations-archive.php).
 *
 * @param int $asked The page asked for.
 * @return array{per_page:int,total:int,max_pages:int,paged:int,rows:array<int,array<string,mixed>>,details:array<int,array<string,mixed>>,scale:int}
 */
function mankai_conv_staff_archive_view( $asked ) {
	$per_page  = 20;
	$total     = mankai_conv_staff_archive_count();
	$max_pages = max( 1, (int) ceil( $total / $per_page ) );
	$paged     = min( max( 1, (int) $asked ), $max_pages );
	$rows      = mankai_conv_staff_archive_rows( $paged, $per_page );

	return array(
		'per_page'  => $per_page,
		'total'     => $total,
		'max_pages' => $max_pages,
		'paged'     => $paged,
		'rows'      => $rows,
		'details'   => mankai_conv_staff_archive_details( array_column( $rows, 'id' ) ),
		'scale'     => function_exists( 'mankai_conv_csat_scale_max' ) ? mankai_conv_csat_scale_max() : 5,
	);
}

/**
 * The Messages list: where the archive's Close and its empty state's button go.
 *
 * @return string
 */
function mankai_conv_staff_archive_messages_url() {
	return function_exists( 'mankai_admin_portal_url' )
		? (string) mankai_admin_portal_url( 'conversations' )
		: admin_url( 'admin.php?page=mankai&route=conversations' );
}

/**
 * One archived chat as the table prints it.
 *
 * @param array<string,mixed> $row    The chat's row.
 * @param array<string,mixed> $detail Its message count and first page (mankai_conv_staff_archive_details()).
 * @param int                 $scale  The highest rating.
 * @return array{id:int,label:string,page:string,started:string,ended:string,count:int,rating:string,download:string}
 */
function mankai_conv_staff_archive_row_text( array $row, array $detail, $scale ) {
	$id      = absint( $row['id'] ?? 0 );
	$subject = trim( (string) ( $row['subject'] ?? '' ) );
	$ended   = '' !== (string) ( $row['ended_at'] ?? '' ) ? (string) $row['ended_at'] : (string) ( $row['updated_at'] ?? '' );
	$score   = ( isset( $row['csat_score'] ) && '' !== (string) $row['csat_score'] ) ? absint( $row['csat_score'] ) : 0;

	return array(
		'id'       => $id,
		'label'    => '' !== $subject
			? $subject
			: sprintf(
				/* translators: %d: conversation ID */
				__( 'Website chat #%d', 'mankai-crm' ),
				$id
			),
		'page'     => (string) ( $detail['page'] ?? '' ),
		'started'  => mankai_conv_staff_archive_when( (string) ( $row['created_at'] ?? '' ) ),
		'ended'    => mankai_conv_staff_archive_when( $ended ),
		'count'    => absint( $detail['count'] ?? 0 ),
		'rating'   => $score
			? sprintf(
				/* translators: 1: score given, 2: highest possible score */
				__( '%1$d / %2$d', 'mankai-crm' ),
				$score,
				$scale
			)
			: '',
		'download' => function_exists( 'mankai_conv_transcript_download_url' ) ? mankai_conv_transcript_download_url( $id, 'pdf' ) : '',
	);
}

/**
 * The archive table's column names.
 *
 * @return array<string,string> Column key => name.
 */
function mankai_conv_staff_archive_columns() {
	return array(
		'chat'     => __( 'Chat', 'mankai-crm' ),
		'page'     => __( 'Started on', 'mankai-crm' ),
		'started'  => __( 'Started', 'mankai-crm' ),
		'ended'    => __( 'Ended', 'mankai-crm' ),
		'messages' => __( 'Messages', 'mankai-crm' ),
		'rating'   => __( 'Rating', 'mankai-crm' ),
		'actions'  => __( 'Actions', 'mankai-crm' ),
	);
}

/**
 * One row of the archive table.
 *
 * @param array<string,string> $columns Column key => name.
 * @param array<string,mixed>  $text    From mankai_conv_staff_archive_row_text().
 * @return void
 */
function mankai_conv_staff_archive_echo_row( array $columns, array $text ) {
	echo '<tr data-id="' . esc_attr( (string) $text['id'] ) . '">';
	echo '<td class="cp-conv-archive-col-chat" data-label="' . esc_attr( $columns['chat'] ) . '"><span class="cp-conv-archive-chat">' . esc_html( $text['label'] ) . '</span></td>';
	echo '<td class="cp-conv-archive-col-page" data-label="' . esc_attr( $columns['page'] ) . '">';
	echo '' !== $text['page']
		? esc_html( $text['page'] )
		: '<span class="cp-conv-archive-muted">' . esc_html__( 'Unknown page', 'mankai-crm' ) . '</span>';
	echo '</td>';
	echo '<td class="cp-conv-archive-col-started" data-label="' . esc_attr( $columns['started'] ) . '">' . esc_html( $text['started'] ) . '</td>';
	echo '<td class="cp-conv-archive-col-ended" data-label="' . esc_attr( $columns['ended'] ) . '">' . esc_html( $text['ended'] ) . '</td>';
	echo '<td class="cp-conv-archive-col-messages" data-label="' . esc_attr( $columns['messages'] ) . '">' . esc_html( (string) $text['count'] ) . '</td>';
	echo '<td class="cp-conv-archive-col-rating" data-label="' . esc_attr( $columns['rating'] ) . '">';
	echo '' !== $text['rating']
		? esc_html( $text['rating'] )
		: '<span class="cp-conv-archive-muted">' . esc_html__( 'Not rated', 'mankai-crm' ) . '</span>';
	echo '</td>';
	echo '<td class="cp-conv-archive-col-actions" data-label="' . esc_attr( $columns['actions'] ) . '"><div class="cp-ap-row-actions cp-conv-archive-actions">';
	if ( '' !== $text['download'] ) {
		echo '<a class="crm-btn crm-btn--secondary crm-btn--sm" href="' . esc_url( $text['download'] ) . '">' . esc_html__( 'Download transcript', 'mankai-crm' ) . '</a>';
	}
	echo '</div></td>';
	echo '</tr>';
}

/**
 * Route callback: the archive page.
 *
 * @return void
 */
function mankai_conv_staff_archive_page() {
	if ( ! mankai_conv_user_is_staff() ) {
		echo '<p>' . esc_html__( 'You do not have permission to access this page.', 'mankai-crm' ) . '</p>';
		return;
	}

	$view         = mankai_conv_staff_archive_view( mankai_request_get_int( MANKAI_CONV_ARCHIVE_PAGE_ARG, 1 ) );
	$messages_url = mankai_conv_staff_archive_messages_url();

	echo '<div class="wrap admin-page-layout cp-admin-wrap cp-ap-list-page cp-conv-archive-page cp-conv-archive-page--fullbleed">';

	// The close bar replaces the main navigation header; Close returns to Messages.
	$close_bar = function_exists( 'mankai_admin_portal_register_close_command_bar' )
		&& mankai_admin_portal_register_close_command_bar( $messages_url, __( 'Archived chats', 'mankai-crm' ), 'conversations-archive', array( 'replaces_nav' => true ) );
	if ( ! $close_bar && function_exists( 'mankai_portal_render_back_link' ) ) {
		mankai_portal_render_back_link( esc_html__( 'Close', 'mankai-crm' ), $messages_url );
	}

	echo '<div class="crm-page-head cp-ap-list-page-head cp-conv-archive-head">';
	echo '<h1 class="crm-page-head__title screen-reader-text">' . esc_html__( 'Archived chats', 'mankai-crm' ) . '</h1>';
	echo '</div>';

	echo '<div class="cp-conv-archive-records">';

	if ( 0 === $view['total'] ) {
		mankai_conv_staff_archive_echo_empty( $messages_url );
		echo '</div>';
		echo '</div>';
		return;
	}

	$columns = mankai_conv_staff_archive_columns();

	echo '<table class="crm-table crm-table--hover crm-table--responsive cp-conv-archive-table">';
	echo '<thead><tr>';
	foreach ( $columns as $key => $label ) {
		echo '<th scope="col" class="cp-conv-archive-th cp-conv-archive-col-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</th>';
	}
	echo '</tr></thead>';
	echo '<tbody>';

	foreach ( $view['rows'] as $row ) {
		$id = absint( $row['id'] ?? 0 );
		mankai_conv_staff_archive_echo_row( $columns, mankai_conv_staff_archive_row_text( $row, (array) ( $view['details'][ $id ] ?? array() ), $view['scale'] ) );
	}

	echo '</tbody></table>';

	if ( function_exists( 'mankai_ap_echo_list_pagination' ) ) {
		mankai_ap_echo_list_pagination(
			array(
				'items'     => $view['rows'],
				'paged'     => $view['paged'],
				'per_page'  => $view['per_page'],
				'total'     => $view['total'],
				'max_pages' => $view['max_pages'],
				'page_arg'  => MANKAI_CONV_ARCHIVE_PAGE_ARG,
			),
			mankai_conv_staff_archive_url(),
			array(
				'aria_label' => __( 'Archived chats pagination', 'mankai-crm' ),
				'item_label' => __( 'archived chats', 'mankai-crm' ),
				'page_arg'   => MANKAI_CONV_ARCHIVE_PAGE_ARG,
			)
		);
	}

	echo '</div>';
	echo '</div>';
}
