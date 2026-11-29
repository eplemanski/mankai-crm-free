<?php
/**
 * Resource `files`, Clean out (route `studio-storage/clean`): the screen src/features/studio-storage/clean-page.php and
 * held.php print, as data, from the same functions: the four lists (left behind, copies, held photos, closed
 * galleries), the figures of what is ticked, and the delete. Nothing here decides what may be deleted: the write calls
 * mankai_portal_storage_clean_delete() (clean-delete.php), the one function in Files that removes anything from the disk,
 * which checks every rule again at the moment of deleting, against the database and the disk, never against what the
 * page showed.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/files-subpage.php';

/**
 * `files-clean`: the lists of what could be cleaned out.
 *
 * @return array<string,mixed>
 */
function mankai_app_files_op_clean_view() {
	mankai_app_files_load();
	mankai_portal_storage_index_refresh( 1.0 );
	$data = mankai_app_files_clean_data();
	return mankai_app_ok( $data, array( 'version' => mankai_app_version_of( $data ) ) );
}

/**
 * The screen.
 *
 * @return array<string,mixed>
 */
function mankai_app_files_clean_data() {
	$clean = mankai_portal_storage_clean_summary();
	$held  = mankai_portal_storage_held( 0 );
	$empty = (int) $clean['safe_bytes'] <= 0 && (int) $clean['closed']['galleries'] <= 0 && ! $held;
	return array(
		'screen'   => 'clean',
		'title'    => __( 'Clean out', 'mankai-crm' ),
		'held'     => (bool) $held,
		'header'   => mankai_app_shape_files_header( __( 'Clean out', 'mankai-crm' ), mankai_portal_storage_url(), mankai_studio_storage_format_bytes( (int) $clean['safe_bytes'] ) ),
		'summary'  => mankai_app_shape_files_summary(
			array( array( __( 'Files', 'mankai-crm' ), mankai_portal_storage_url() ) ),
			array(
				/* translators: %s: a size, e.g. 64 MB */
				mankai_app_files_fact_text( __( '%s is left over and safe to clear', 'mankai-crm' ), array( array( 'bold' => mankai_studio_storage_format_bytes( (int) $clean['safe_bytes'] ) ) ) ),
				array( mankai_app_files_node( __( 'Tick what should go; a line opens the files behind it. Nothing is deleted until you confirm, and galleries are never deleted from here.', 'mankai-crm' ) ) ),
			)
		),
		'empty'    => $empty ? __( 'Your files match your records. Nothing is left over.', 'mankai-crm' ) : '',
		'sections' => $empty ? array() : array_values(
			array_filter(
				array(
					mankai_app_files_clean_left( $clean ),
					mankai_app_files_clean_copies( $clean ),
					mankai_app_files_clean_held(),
					mankai_app_files_clean_closed( $clean ),
				)
			)
		),
	);
}

/**
 * A list's columns: the file, why it is here, when, the size, and the way in; with a box that ticks the whole list.
 *
 * @param string $name The first column's heading.
 * @param string $note The second column's heading.
 * @param string $when The third column's heading.
 * @param bool   $tick Whether the list's lines can be ticked.
 * @return array<int,array<string,mixed>>
 */
function mankai_app_files_clean_columns( $name, $note, $when, $tick = false ) {
	$columns   = $tick ? array(
		array(
			'key'   => 'tick',
			'label' => __( 'Tick every line of this list', 'mankai-crm' ),
			'num'   => false,
			'sr'    => false,
			'sort'  => null,
			'tick'  => true,
		),
	) : array();
	$columns[] = mankai_app_files_column( 'name', $name );
	$columns[] = mankai_app_files_column( 'note', $note );
	$columns[] = mankai_app_files_column( 'added', $when );
	$columns[] = mankai_app_files_column( 'size', __( 'Size', 'mankai-crm' ), array( 'num' => true ) );
	$columns[] = mankai_app_files_column( 'go', __( 'Open', 'mankai-crm' ), array( 'sr' => true ) );
	return $columns;
}

/**
 * One list: what it is, what it adds up to, its columns and lines.
 *
 * @param string                         $key     left, copies, held or closed.
 * @param string                         $title   The list's name.
 * @param string                         $desc    One plain line about it.
 * @param int                            $bytes   What the list adds up to.
 * @param string                         $count   How many things, in words.
 * @param array<int,array<string,mixed>> $columns From mankai_app_files_clean_columns().
 * @param array<int,array<string,mixed>> $rows    From mankai_app_shape_files_clean_row().
 * @return array<string,mixed>
 */
function mankai_app_files_clean_section( $key, $title, $desc, $bytes, $count, array $columns, array $rows ) {
	return array(
		'key'     => (string) $key,
		'title'   => (string) $title,
		'desc'    => (string) $desc,
		'size'    => mankai_studio_storage_format_bytes( (int) $bytes ),
		'count'   => (string) $count,
		'columns' => $columns,
		'rows'    => $rows,
	);
}

/**
 * One line of a list.
 *
 * @param array<string,mixed> $row area, name, sub, note, when (Unix time, 0 for none), bytes, url, go; and for a line that
 *                                 can be ticked: tick (its key in the index), kind (folder or set) and files.
 * @return array<string,mixed>
 */
function mankai_app_shape_files_clean_row( array $row ) {
	return array(
		'area' => (string) $row['area'],
		'name' => (string) $row['name'],
		'sub'  => (string) $row['sub'],
		'note' => (string) $row['note'],
		'when' => mankai_app_shape_files_when( (int) $row['when'] ),
		'size' => mankai_studio_storage_format_bytes( (int) $row['bytes'] ),
		'url'  => mankai_app_url( (string) $row['url'] ),
		'go'   => (string) ( $row['go'] ?? '' ),
		'tick' => isset( $row['tick'] ) ? array(
			'key'   => (string) $row['tick'],
			'kind'  => (string) ( $row['kind'] ?? 'folder' ),
			'files' => (int) ( $row['files'] ?? 0 ),
			'bytes' => (int) $row['bytes'],
			/* translators: %s: what the line is ("Conversation 26") */
			'label' => sprintf( __( 'Tick %s', 'mankai-crm' ), (string) $row['name'] ),
		) : null,
	);
}

/**
 * Left behind: folders nothing in the CRM points to any more.
 *
 * @param array<string,mixed> $clean From mankai_portal_storage_clean_summary().
 * @return array<string,mixed>|null
 */
function mankai_app_files_clean_left( array $clean ) {
	$found = mankai_portal_storage_folders(
		array(
			'area'         => 'left',
			'quiet_before' => time() - MANKAI_PORTAL_STORAGE_LEFT_AFTER,
			'order'        => 'bytes',
			'per_page'     => 200,
		)
	);
	if ( ! $found['rows'] ) {
		return null;
	}
	$rows = array();
	foreach ( $found['rows'] as $folder ) {
		$who    = mankai_portal_storage_folder_identity( $folder );
		$rows[] = mankai_app_shape_files_clean_row(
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
	return mankai_app_files_clean_section(
		'left',
		__( 'Left behind', 'mankai-crm' ),
		__( 'Folders nothing in the CRM points to any more: the gallery, order, conversation or upload they belonged to was deleted more than a week ago.', 'mankai-crm' ),
		(int) $clean['left']['bytes'],
		/* translators: %s: number of folders */
		sprintf( _n( '%s folder', '%s folders', (int) $clean['left']['folders'], 'mankai-crm' ), number_format_i18n( (int) $clean['left']['folders'] ) ),
		mankai_app_files_clean_columns( __( 'Folder', 'mankai-crm' ), __( 'Why it is here', 'mankai-crm' ), __( 'Last changed', 'mankai-crm' ), true ),
		$rows
	);
}

/**
 * Copies the CRM can make again: watermark copies no gallery photo uses, and uploads that never finished.
 *
 * @param array<string,mixed> $clean From mankai_portal_storage_clean_summary().
 * @return array<string,mixed>|null
 */
function mankai_app_files_clean_copies( array $clean ) {
	$lines = array(
		's:watermarks' => array( $clean['copies'], __( 'Watermark copies not in use', 'mankai-crm' ), __( 'No gallery photo uses them. The CRM makes a new one whenever it needs it.', 'mankai-crm' ) ),
		's:tmp'        => array( $clean['unfinished'], __( 'Unfinished uploads', 'mankai-crm' ), __( 'Gallery uploads that were started more than a day ago and never finished.', 'mankai-crm' ) ),
	);
	$bytes = (int) $clean['copies']['bytes'] + (int) $clean['unfinished']['bytes'];
	$files = (int) $clean['copies']['files'] + (int) $clean['unfinished']['files'];
	if ( $files <= 0 ) {
		return null;
	}
	$rows = array();
	foreach ( $lines as $key => $line ) {
		if ( (int) $line[0]['files'] <= 0 ) {
			continue;
		}
		$folder = mankai_portal_storage_folder( $key );
		$rows[] = mankai_app_shape_files_clean_row(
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
	return mankai_app_files_clean_section(
		'copies',
		__( 'Copies and unfinished uploads', 'mankai-crm' ),
		__( 'Files the CRM made itself and no longer needs.', 'mankai-crm' ),
		$bytes,
		mankai_portal_storage_count_words( $files, 'other' ),
		mankai_app_files_clean_columns( __( 'What', 'mankai-crm' ), __( 'Why it is here', 'mankai-crm' ), __( 'Last changed', 'mankai-crm' ), true ),
		$rows
	);
}

/**
 * Held photos: the galleries that hold photos, listed with the way to the gallery; nothing to tick.
 *
 * @return array<string,mixed>|null
 */
function mankai_app_files_clean_held() {
	$held = array();
	foreach ( mankai_portal_storage_held( 0 ) as $id => $one ) {
		if ( $one['count'] > 0 ) {
			$held[ (int) $id ] = $one;
		}
	}
	if ( ! $held ) {
		return null;
	}
	$rows = array();
	foreach ( $held as $id => $one ) {
		// Every gallery that holds something is listed, counted into the index yet or not.
		$who = mankai_portal_storage_folder_identity(
			array(
				'folder_key' => 'g:' . $id,
				'area'       => 'gallery',
				'folder_id'  => $id,
			)
		);
		/* translators: %s: number of photos with the word ("3 photos") */
		$sub    = sprintf( __( '%s held', 'mankai-crm' ), mankai_portal_storage_count_words( (int) $one['count'], 'photo' ) );
		$rows[] = mankai_app_shape_files_clean_row(
			array(
				'area'  => 'gallery',
				'name'  => $who['name'],
				'sub'   => implode( ' · ', array_filter( array( $who['client_name'], $sub ) ) ),
				'note'  => mankai_portal_storage_held_when_words( $one ),
				'when'  => (int) $one['held_at'],
				'bytes' => (int) $one['bytes'],
				'url'   => '' !== $who['record_url'] ? $who['record_url'] : $who['url'],
				'go'    => __( 'Open gallery', 'mankai-crm' ),
			)
		);
	}
	return mankai_app_files_clean_section(
		'held',
		__( 'Held photos', 'mankai-crm' ),
		__( 'Proofs taken out of a gallery after the client picked. They are still stored. Open the gallery to put them back or delete them: they are never deleted from here.', 'mankai-crm' ),
		(int) array_sum( array_column( $held, 'bytes' ) ),
		mankai_portal_storage_count_words( (int) array_sum( array_column( $held, 'count' ) ), 'photo' ),
		mankai_app_files_clean_columns( __( 'Gallery', 'mankai-crm' ), __( 'When they go', 'mankai-crm' ), __( 'Taken out', 'mankai-crm' ) ),
		$rows
	);
}

/**
 * Closed galleries: past their closing date, every photo still stored. The studio's to decide.
 *
 * @param array<string,mixed> $clean From mankai_portal_storage_clean_summary().
 * @return array<string,mixed>|null
 */
function mankai_app_files_clean_closed( array $clean ) {
	$ids = mankai_portal_storage_closed_gallery_ids();
	if ( ! $ids ) {
		return null;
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
		return null;
	}
	$kinds = mankai_portal_storage_folder_kind_counts( array_column( $found['rows'], 'folder_key' ) );
	$rows  = array();
	foreach ( $found['rows'] as $folder ) {
		$who    = mankai_portal_storage_folder_identity( $folder );
		$holds  = mankai_portal_storage_kinds_words( $kinds[ $folder['folder_key'] ] ?? array() );
		$rows[] = mankai_app_shape_files_clean_row(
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
	return mankai_app_files_clean_section(
		'closed',
		__( 'Closed galleries', 'mankai-crm' ),
		__( 'Past their closing date. Clients can no longer open them, and every photo is still stored. Galleries are never deleted from here: open one to decide.', 'mankai-crm' ),
		(int) $clean['closed']['bytes'],
		/* translators: %s: number of galleries */
		sprintf( _n( '%s gallery', '%s galleries', (int) $clean['closed']['galleries'], 'mankai-crm' ), number_format_i18n( (int) $clean['closed']['galleries'] ) ),
		mankai_app_files_clean_columns( __( 'Gallery', 'mankai-crm' ), _x( 'Closed', 'gallery status: closed to new uploads', 'mankai-crm' ), __( 'Last added', 'mankai-crm' ) ),
		$rows
	);
}

/**
 * The keys the browser sends (a key's colon travels as a dash, which the argument sanitizer keeps) as the index knows them.
 *
 * @param array<int,string> $sent Keys as sent, such as lg-12 or s-tmp.
 * @return string[] Keys such as lg:12 or s:tmp; anything else is dropped.
 */
function mankai_app_files_clean_keys( array $sent ) {
	$keys = array();
	foreach ( $sent as $one ) {
		$key = (string) preg_replace( '/^(l[gcpu]|s)-/', '$1:', (string) $one );
		if ( '' !== mankai_portal_storage_clean_kind( $key ) ) {
			$keys[] = $key;
		}
	}
	return array_slice( array_values( array_unique( $keys ) ), 0, MANKAI_PORTAL_STORAGE_CLEAN_MAX );
}

/**
 * `files-ticked`: what is ticked in figures and in words, for the bar and the confirm: how many folders and sets of
 * copies, how many files and how much room, each formatted here, from the index.
 *
 * @param array<string,mixed> $args `keys`: the lines ticked.
 * @return array<string,mixed>
 */
function mankai_app_files_op_ticked( array $args ) {
	mankai_app_files_load();
	$figures = array(
		'folders' => 0,
		'sets'    => 0,
		'files'   => 0,
		'bytes'   => 0,
		'names'   => array(),
	);
	$clean   = mankai_portal_storage_clean_summary();
	foreach ( mankai_app_files_clean_keys( (array) ( $args['keys'] ?? array() ) ) as $key ) {
		if ( 'copies' === mankai_portal_storage_clean_kind( $key ) || 'unfinished' === mankai_portal_storage_clean_kind( $key ) ) {
			$set = 's:watermarks' === $key ? $clean['copies'] : $clean['unfinished'];
			++$figures['sets'];
			$figures['files'] += (int) $set['files'];
			$figures['bytes'] += (int) $set['bytes'];
			$figures['names'][ 's:watermarks' === $key ? 'copies' : 'tmp' ] = 's:watermarks' === $key ? __( 'Watermark copies not in use', 'mankai-crm' ) : __( 'Unfinished uploads', 'mankai-crm' );
			continue;
		}
		$folder = mankai_portal_storage_folder( $key );
		if ( ! $folder ) {
			continue;
		}
		++$figures['folders'];
		$figures['files']        += (int) $folder['files'];
		$figures['bytes']        += (int) $folder['bytes'];
		$figures['names'][ $key ] = mankai_portal_storage_folder_identity( $folder )['name'];
	}
	return mankai_app_ok( mankai_app_shape_files_ticked( $figures ) );
}

/**
 * What is ticked, said.
 *
 * @param array<string,mixed> $figures folders, sets, files, bytes and names.
 * @return array<string,mixed>
 */
function mankai_app_shape_files_ticked( array $figures ) {
	$folders = (int) $figures['folders'];
	$sets    = (int) $figures['sets'];
	/* translators: %d: a number of folders */
	$folders_words = sprintf( _n( '%d folder', '%d folders', $folders, 'mankai-crm' ), $folders );
	/* translators: %d: a number of sets of copies */
	$sets_words = sprintf( _n( '%d set of copies', '%d sets of copies', $sets, 'mankai-crm' ), $sets );
	$what       = $folders ? $folders_words : '';
	if ( $folders && $sets ) {
		/* translators: 1: a count of folders, for example "3 folders", 2: a count of sets of copies, for example "2 sets of copies" */
		$what = sprintf( __( '%1$s and %2$s', 'mankai-crm' ), $folders_words, $sets_words );
	} elseif ( $sets ) {
		$what = $sets_words;
	}
	$files = (int) $figures['files'];
	/* translators: %d: a number of files */
	$words = sprintf( _n( '%d file', '%d files', $files, 'mankai-crm' ), $files );
	$fill  = static fn( $template ) => str_replace( array( '{what}', '{files}', '{size}' ), array( $what, $words, mankai_studio_storage_format_bytes( (int) $figures['bytes'] ) ), $template );
	$names = array_values( $figures['names'] );
	return array(
		'any'     => ( $figures['folders'] + $figures['sets'] ) > 0,
		/* translators: {what} is what is ticked ("3 folders"), {files} a count with its word, {size} a size; keep all three as they are */
		'ticked'  => $fill( __( '{what} ticked: {files}, {size}', 'mankai-crm' ) ),
		/* translators: {what} is what is ticked ("3 folders"); keep it as it is */
		'title'   => $fill( __( 'Delete {what}?', 'mankai-crm' ) ),
		/* translators: {files} is a count with its word, {size} a size; keep both as they are */
		'message' => $fill( __( '{files}, {size}, will be removed from private storage. This cannot be undone.', 'mankai-crm' ) ),
		'detail'  => mankai_app_files_detail_list( $names ),
	);
}

/**
 * The names of what is about to go, as the confirm dialog lists them: up to six, then "and N more". Every name is
 * escaped here, so the dialog (which takes its list as markup) never holds anything but text in a plain list.
 *
 * @param string[] $names The names.
 * @return string An escaped list; '' for no names.
 */
function mankai_app_files_detail_list( array $names ) {
	if ( ! $names ) {
		return '';
	}
	$html = '<ul>';
	foreach ( array_slice( $names, 0, 6 ) as $name ) {
		$html .= '<li>' . esc_html( (string) $name ) . '</li>';
	}
	if ( count( $names ) > 6 ) {
		/* translators: {n} is replaced by a number; keep it as it is */
		$html .= '<li>' . esc_html( str_replace( '{n}', (string) ( count( $names ) - 6 ), __( 'and {n} more', 'mankai-crm' ) ) ) . '</li>';
	}
	return $html . '</ul>';
}

/**
 * `clean`: delete what was ticked. Every line is checked again by clean-delete.php; what went and what did not, and
 * why, is the answer.
 *
 * @param array<string,mixed> $args `keys`: the lines ticked.
 * @return array<string,mixed>
 */
function mankai_app_files_op_clean( array $args ) {
	mankai_app_files_load();
	$keys = mankai_app_files_clean_keys( (array) ( $args['keys'] ?? array() ) );
	if ( ! $keys ) {
		return mankai_app_fail( 'invalid', __( 'Nothing was ticked.', 'mankai-crm' ), array( 'keys' => __( 'Nothing was ticked.', 'mankai-crm' ) ) );
	}
	$done = mankai_portal_storage_clean_delete( $keys );
	return mankai_app_ok(
		array(
			'message' => (string) $done['message'],
			'skipped' => array_map(
				static fn( $one ) => array(
					'name' => (string) $one['name'],
					'why'  => (string) $one['why'],
				),
				(array) $done['skipped']
			),
		)
	);
}
