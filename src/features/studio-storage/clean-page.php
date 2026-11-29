<?php
/**
 * Files › Clean out (route studio-storage/clean): what could go, listed, and the way to delete it.
 *
 * Three lists, flat on the page under the full-page header (page-frame.php), each with the same columns:
 * folders left behind (nothing in the CRM points to them any more, and they have sat unchanged for a week);
 * copies the CRM can make again (watermark copies no gallery photo uses, uploads that never finished); and
 * closed galleries, which are the studio's to decide and are never deleted from here. The figures are the ones
 * the home's card shows (index-clean.php).
 *
 * A line of the first two lists has a tick box and opens the files behind it, so the studio can look first.
 * Ticking brings up a bar that says what is ticked; its Delete asks once more in the shared confirm dialog
 * (how many folders and files, how much room, and that it cannot be undone), then asks the server
 * (assets/js/files-clean.js). The server decides again for every line: clean-delete.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The screen.
 *
 * @return void
 */
function mankai_portal_storage_clean_page() {
	mankai_portal_storage_index_refresh( 1.0 );
	$clean = mankai_portal_storage_clean_summary();

	mankai_portal_storage_subpage_header(
		__( 'Clean out', 'mankai-crm' ),
		mankai_portal_storage_url(),
		array( mankai_portal_storage_header_help() ),
		mankai_studio_storage_format_bytes( (int) $clean['safe_bytes'] )
	);

	// With galleries that hold photos on the page, every list keeps room for their "Open gallery" (files-lists.css).
	echo '<div class="wrap admin-page-layout cp-admin-wrap cp-files-sub cp-files-clean-page' . ( mankai_portal_storage_held( 0 ) ? ' cp-files-clean-page--held' : '' ) . '">';
	echo '<h1 class="screen-reader-text">' . esc_html__( 'Clean out', 'mankai-crm' ) . '</h1>';
	mankai_portal_storage_echo_summary(
		array( array( __( 'Files', 'mankai-crm' ), mankai_portal_storage_url() ) ),
		array(
			/* translators: %s: a size, e.g. 64 MB */
			sprintf( esc_html__( '%s is left over and safe to clear', 'mankai-crm' ), '<b>' . esc_html( mankai_studio_storage_format_bytes( (int) $clean['safe_bytes'] ) ) . '</b>' ),
			esc_html__( 'Tick what should go; a line opens the files behind it. Nothing is deleted until you confirm, and galleries are never deleted from here.', 'mankai-crm' ),
		)
	);
	if ( (int) $clean['safe_bytes'] <= 0 && (int) $clean['closed']['galleries'] <= 0 && ! mankai_portal_storage_held( 0 ) ) {
		echo '<p class="cp-files-empty">' . esc_html__( 'Your files match your records. Nothing is left over.', 'mankai-crm' ) . '</p></div>';
		return;
	}
	mankai_portal_storage_clean_echo_left( $clean );
	mankai_portal_storage_clean_echo_copies( $clean );
	mankai_portal_storage_clean_echo_held();
	mankai_portal_storage_clean_echo_closed( $clean );
	mankai_portal_storage_clean_echo_tray();
	echo '</div>';
}

/**
 * The bar that says what is ticked, with Delete, and the script that runs it. Hidden until something is ticked.
 *
 * @return void
 */
function mankai_portal_storage_clean_echo_tray() {
	echo '<div class="cp-files-tray" id="cp-files-tray" role="region" aria-label="' . esc_attr__( 'What is ticked', 'mankai-crm' ) . '" hidden>';
	echo '<span class="cp-files-tray__say" id="cp-files-tray-say" role="status"></span>';
	echo '<button type="button" class="cp-files-tray__button" id="cp-files-tray-clear">' . esc_html__( 'Untick all', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="cp-files-tray__button cp-files-tray__button--delete" id="cp-files-tray-delete">' . mankai_portal_storage_icon( 'trash' ) . esc_html__( 'Delete…', 'mankai-crm' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
	echo '</div>';
	mankai_portal_print_script_file(
		'mankai-files-clean',
		'assets/js/files-clean.js',
		array(
			'mankaiFilesClean' => array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'mankai_portal_storage_clean' ),
				'action'  => 'mankai_portal_storage_clean_delete',
				'i18n'    => array(
					'folderOne'  => __( '1 folder', 'mankai-crm' ),
					/* translators: {n} is replaced by a number; keep it as it is */
					'folderMany' => __( '{n} folders', 'mankai-crm' ),
					'setOne'     => __( '1 set of copies', 'mankai-crm' ),
					/* translators: {n} is replaced by a number; keep it as it is */
					'setMany'    => __( '{n} sets of copies', 'mankai-crm' ),
					'fileOne'    => __( '1 file', 'mankai-crm' ),
					/* translators: {n} is replaced by a number; keep it as it is */
					'fileMany'   => __( '{n} files', 'mankai-crm' ),
					/* translators: {what} is what is ticked ("3 folders"), {files} a count with its word, {size} a size; keep all three as they are */
					'ticked'     => __( '{what} ticked: {files}, {size}', 'mankai-crm' ),
					/* translators: {what} is what is ticked ("3 folders"); keep it as it is */
					'title'      => __( 'Delete {what}?', 'mankai-crm' ),
					/* translators: {files} is a count with its word, {size} a size; keep both as they are */
					'message'    => __( '{files}, {size}, will be removed from private storage. This cannot be undone.', 'mankai-crm' ),
					/* translators: {n} is replaced by a number; keep it as it is */
					'more'       => __( 'and {n} more', 'mankai-crm' ),
					'confirm'    => __( 'Delete', 'mankai-crm' ),
					'cancel'     => __( 'Cancel', 'mankai-crm' ),
					'deleting'   => __( 'Deleting…', 'mankai-crm' ),
					'done'       => __( 'Clean out', 'mankai-crm' ),
					'notRemoved' => __( 'Not removed:', 'mankai-crm' ),
					'failed'     => __( 'The delete did not go through. Nothing was removed; reload the page and try again.', 'mankai-crm' ),
					'and'        => __( 'and', 'mankai-crm' ),
				),
			),
		)
	);
}

/**
 * The head of one list: its name, one line about it, and its total at the right.
 *
 * @param string $title The list's name.
 * @param string $desc  One plain line about it.
 * @param int    $bytes What the list adds up to.
 * @param string $count How many things, in words ("8 folders").
 * @return void
 */
function mankai_portal_storage_clean_echo_head( $title, $desc, $bytes, $count ) {
	echo '<header class="cp-files-section__head"><div class="cp-files-section__heading">';
	echo '<h2 class="cp-files-section__title">' . esc_html( $title ) . '</h2>';
	echo '<p class="cp-files-section__desc">' . esc_html( $desc ) . '</p></div>';
	echo '<p class="cp-files-section__total"><b>' . esc_html( mankai_studio_storage_format_bytes( (int) $bytes ) ) . '</b><span>' . esc_html( $count ) . '</span></p>';
	echo '</header>';
}

/**
 * The columns every list on this screen shares.
 *
 * @param string $name The first column's heading.
 * @param string $note The second column's heading.
 * @param string $when The third column's heading.
 * @param bool   $tick Whether the list's lines can be ticked (a tick box that ticks them all leads the row).
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_storage_clean_columns( $name, $note, $when, $tick = false ) {
	$first = $tick ? array( 'tick' => array( 'html' => '<input type="checkbox" class="cp-files-tick-all" aria-label="' . esc_attr__( 'Tick every line of this list', 'mankai-crm' ) . '" />' ) ) : array();
	return $first + array(
		'name'  => array( 'label' => $name ),
		'note'  => array( 'label' => $note ),
		'added' => array( 'label' => $when ),
		'size'  => array(
			'label' => __( 'Size', 'mankai-crm' ),
			'num'   => true,
		),
		'go'    => array( 'sr' => __( 'Open', 'mankai-crm' ) ),
	);
}

/**
 * One line of a list.
 *
 * @param array<string,mixed> $row area (the folder's colour), name, sub (what it holds), note, when (Unix time,
 *                                 0 for none), bytes, url (the files behind it; '' opens nothing), and for a
 *                                 line that can be ticked: tick (its key in the index), kind (folder or set)
 *                                 and files (how many it holds). go: words for the way in, in place of the
 *                                 chevron ("Open gallery").
 * @return void
 */
function mankai_portal_storage_clean_echo_row( array $row ) {
	$url  = (string) $row['url'];
	$when = mankai_portal_storage_when_words( (int) $row['when'] );
	echo '<tr class="cp-records-table__row' . ( '' !== $url ? ' is-link' : '' ) . '">';
	if ( isset( $row['tick'] ) ) {
		/* translators: %s: what the line is ("Conversation 26") */
		$label = sprintf( __( 'Tick %s', 'mankai-crm' ), (string) $row['name'] );
		echo '<td class="cp-records-table__td--tick"><input type="checkbox" class="cp-files-tick" value="' . esc_attr( (string) $row['tick'] ) . '" data-kind="' . esc_attr( (string) ( $row['kind'] ?? 'folder' ) ) . '" data-files="' . esc_attr( (string) (int) ( $row['files'] ?? 0 ) ) . '" data-bytes="' . esc_attr( (string) (int) $row['bytes'] ) . '" data-name="' . esc_attr( (string) $row['name'] ) . '" aria-label="' . esc_attr( $label ) . '" /></td>';
	}
	echo '<td class="cp-records-table__td--name"><span class="cp-files-file">';
	echo mankai_portal_storage_folder_icon( (string) $row['area'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
	echo '<span class="cp-files-file__text">';
	echo '' !== $url
		? '<a class="cp-files-file__name cp-records-table__open" href="' . esc_url( $url ) . '">' . esc_html( (string) $row['name'] ) . '</a>'
		: '<span class="cp-files-file__name">' . esc_html( (string) $row['name'] ) . '</span>';
	echo '<span class="cp-files-file__sub">' . esc_html( (string) $row['sub'] ) . '</span>';
	echo '</span></span></td>';
	echo '<td class="cp-files-clean-note">' . esc_html( (string) $row['note'] ) . '</td>';
	echo '<td class="cp-files-nowrap">' . ( '' !== $when['day'] ? '<time datetime="' . esc_attr( gmdate( 'c', (int) $row['when'] ) ) . '" title="' . esc_attr( $when['full'] ) . '">' . esc_html( $when['day'] ) . '</time>' : '' ) . '</td>';
	echo '<td class="is-num cp-files-strong">' . esc_html( mankai_studio_storage_format_bytes( (int) $row['bytes'] ) ) . '</td>';
	$way = ( '' !== $url && ! empty( $row['go'] ) ) ? '<span class="cp-files-go">' . esc_html( (string) $row['go'] ) . '</span>' : '';
	echo '<td class="cp-records-table__td--go">' . $way . ( '' !== $url ? mankai_portal_storage_icon( 'chevron' ) : '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped words and a static SVG.
	echo '</tr>';
}

/**
 * Left behind: folders nothing in the CRM points to any more.
 *
 * @param array<string,mixed> $clean From mankai_portal_storage_clean_summary().
 * @return void
 */
function mankai_portal_storage_clean_echo_left( array $clean ) {
	$found = mankai_portal_storage_folders(
		array(
			'area'         => 'left',
			'quiet_before' => time() - MANKAI_PORTAL_STORAGE_LEFT_AFTER,
			'order'        => 'bytes',
			'per_page'     => 200,
		)
	);
	if ( ! $found['rows'] ) {
		return;
	}
	echo '<section class="cp-files-section">';
	mankai_portal_storage_clean_echo_head(
		__( 'Left behind', 'mankai-crm' ),
		__( 'Folders nothing in the CRM points to any more: the gallery, order, conversation or upload they belonged to was deleted more than a week ago.', 'mankai-crm' ),
		(int) $clean['left']['bytes'],
		/* translators: %s: number of folders */
		sprintf( _n( '%s folder', '%s folders', (int) $clean['left']['folders'], 'mankai-crm' ), number_format_i18n( (int) $clean['left']['folders'] ) )
	);
	mankai_portal_storage_table_open( mankai_portal_storage_clean_columns( __( 'Folder', 'mankai-crm' ), __( 'Why it is here', 'mankai-crm' ), __( 'Last changed', 'mankai-crm' ), true ), __( 'Left behind', 'mankai-crm' ) );
	foreach ( $found['rows'] as $folder ) {
		$who = mankai_portal_storage_folder_identity( $folder );
		mankai_portal_storage_clean_echo_row(
			array(
				'tick'  => (string) $folder['folder_key'],
				'kind'  => 'folder',
				'files' => (int) $folder['files'],
				'area'  => 'left',
				'name'  => $who['name'],
				'sub'   => mankai_portal_storage_count_words( (int) $folder['files'], 'other' ),
				'note'  => $who['note'],
				'when'  => (int) $folder['last_added'],
				'bytes' => (int) $folder['bytes'],
				'url'   => $who['url'],
			)
		);
	}
	mankai_portal_storage_table_close();
	echo '</section>';
}

/**
 * Copies the CRM can make again: watermark copies no gallery photo uses, and uploads that never finished.
 *
 * @param array<string,mixed> $clean From mankai_portal_storage_clean_summary().
 * @return void
 */
function mankai_portal_storage_clean_echo_copies( array $clean ) {
	$lines = array(
		's:watermarks' => array( $clean['copies'], __( 'Watermark copies not in use', 'mankai-crm' ), __( 'No gallery photo uses them. The CRM makes a new one whenever it needs it.', 'mankai-crm' ) ),
		's:tmp'        => array( $clean['unfinished'], __( 'Unfinished uploads', 'mankai-crm' ), __( 'Gallery uploads that were started more than a day ago and never finished.', 'mankai-crm' ) ),
	);
	$bytes = (int) $clean['copies']['bytes'] + (int) $clean['unfinished']['bytes'];
	$files = (int) $clean['copies']['files'] + (int) $clean['unfinished']['files'];
	if ( $files <= 0 ) {
		return;
	}
	echo '<section class="cp-files-section">';
	mankai_portal_storage_clean_echo_head( __( 'Copies and unfinished uploads', 'mankai-crm' ), __( 'Files the CRM made itself and no longer needs.', 'mankai-crm' ), $bytes, mankai_portal_storage_count_words( $files, 'other' ) );
	mankai_portal_storage_table_open( mankai_portal_storage_clean_columns( __( 'What', 'mankai-crm' ), __( 'Why it is here', 'mankai-crm' ), __( 'Last changed', 'mankai-crm' ), true ), __( 'Copies and unfinished uploads', 'mankai-crm' ) );
	foreach ( $lines as $key => $line ) {
		if ( (int) $line[0]['files'] <= 0 ) {
			continue;
		}
		$folder = mankai_portal_storage_folder( $key );
		mankai_portal_storage_clean_echo_row(
			array(
				'tick'  => (string) $key,
				'kind'  => 'set',
				'files' => (int) $line[0]['files'],
				'area'  => 'system',
				'name'  => $line[1],
				'sub'   => mankai_portal_storage_count_words( (int) $line[0]['files'], 'other' ),
				'note'  => $line[2],
				'when'  => $folder ? (int) $folder['last_added'] : 0,
				'bytes' => (int) $line[0]['bytes'],
				'url'   => $folder ? mankai_portal_storage_folder_url( $folder ) : '',
			)
		);
	}
	mankai_portal_storage_table_close();
	echo '</section>';
}

/**
 * Closed galleries: past their closing date, every photo still stored. The studio's to decide.
 *
 * @param array<string,mixed> $clean From mankai_portal_storage_clean_summary().
 * @return void
 */
function mankai_portal_storage_clean_echo_closed( array $clean ) {
	$ids = mankai_portal_storage_closed_gallery_ids();
	if ( ! $ids ) {
		return;
	}
	$found = mankai_portal_storage_folders(
		array(
			'area'     => 'gallery',
			'ids'      => $ids,
			'order'    => 'bytes',
			'per_page' => 200,
		)
	);
	if ( ! $found['rows'] ) {
		return;
	}
	echo '<section class="cp-files-section">';
	mankai_portal_storage_clean_echo_head(
		__( 'Closed galleries', 'mankai-crm' ),
		__( 'Past their closing date. Clients can no longer open them, and every photo is still stored. Galleries are never deleted from here: open one to decide.', 'mankai-crm' ),
		(int) $clean['closed']['bytes'],
		/* translators: %s: number of galleries */
		sprintf( _n( '%s gallery', '%s galleries', (int) $clean['closed']['galleries'], 'mankai-crm' ), number_format_i18n( (int) $clean['closed']['galleries'] ) )
	);
	mankai_portal_storage_table_open( mankai_portal_storage_clean_columns( __( 'Gallery', 'mankai-crm' ), _x( 'Closed', 'gallery status: closed to new uploads', 'mankai-crm' ), __( 'Last added', 'mankai-crm' ) ), __( 'Closed galleries', 'mankai-crm' ) );
	$kinds = mankai_portal_storage_folder_kind_counts( array_column( $found['rows'], 'folder_key' ) );
	foreach ( $found['rows'] as $folder ) {
		$who   = mankai_portal_storage_folder_identity( $folder );
		$holds = mankai_portal_storage_kinds_words( $kinds[ $folder['folder_key'] ] ?? array() );
		mankai_portal_storage_clean_echo_row(
			array(
				'area'  => 'gallery',
				'name'  => $who['name'],
				'sub'   => implode( ' · ', array_filter( array( $who['client_name'], $holds ) ) ),
				'note'  => $who['note'],
				'when'  => (int) $folder['last_added'],
				'bytes' => (int) $folder['bytes'],
				'url'   => $who['url'],
			)
		);
	}
	mankai_portal_storage_table_close();
	echo '</section>';
}
