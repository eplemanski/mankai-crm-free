<?php
/**
 * The shapes the Files screens share (resource `files`, files.php): a sentence with its bold parts, the small
 * picture of a row, a moment as the lists say it, and a folder's place. Each names every key it sends.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A sentence the pages print with a few bold figures, as parts: the browser draws each part as text, a bold part in
 * a `b`. Adjacent plain text is one part.
 *
 * @param string $format A translated sentence with %s or %1$s placeholders (the page's own words).
 * @param array  $values One per placeholder, in order: a string is plain text, array( 'bold' => text ) goes in bold.
 * @return array<int,array{text:string,bold:bool}>
 */
function mankai_app_files_sentence( $format, array $values ) {
	$marked = array();
	foreach ( array_values( $values ) as $value ) {
		$marked[] = is_array( $value ) ? "\x01" . (string) ( $value['bold'] ?? '' ) . "\x02" : (string) $value;
	}
	$parts = array();
	foreach ( preg_split( '/(\x01[^\x02]*\x02)/', vsprintf( (string) $format, $marked ), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY ) as $piece ) {
		$is_bold = 0 === strpos( $piece, "\x01" );
		$parts[] = array(
			'text' => $is_bold ? substr( $piece, 1, -1 ) : $piece,
			'bold' => $is_bold,
		);
	}
	return $parts;
}

/**
 * The small picture of an index row: which tone and icon the tile wears, the file type letters a document shows
 * instead of its icon, and the row's number when a small picture can be fetched for it.
 *
 * @param array<string,mixed> $item An index row.
 * @return array{kind:string,ext:string,id:int}
 */
function mankai_app_shape_files_thumb( array $item ) {
	$kind = in_array( (string) ( $item['kind'] ?? '' ), array( 'photo', 'video', 'document' ), true ) ? (string) $item['kind'] : 'other';
	$ext  = strtoupper( (string) preg_replace( '/[^a-z0-9]/i', '', (string) ( $item['ext'] ?? '' ) ) );
	return array(
		'kind' => $kind,
		'ext'  => ( 'document' === $kind && '' !== $ext && strlen( $ext ) <= 4 ) ? $ext : '',
		'id'   => ( mankai_portal_storage_has_preview( $item ) && ! empty( $item['id'] ) ) ? (int) $item['id'] : 0,
	);
}

/**
 * A moment as the lists say it: the day ("Today", "Oct 7"), the time, and the whole date for the hover.
 *
 * @param int $stamp Unix time; 0 for none.
 * @return array{raw:string,text:string,day:string,time:string}
 */
function mankai_app_shape_files_when( $stamp ) {
	$stamp = (int) $stamp;
	$when  = mankai_portal_storage_when_words( $stamp );
	return array(
		'raw'  => $stamp > 0 ? gmdate( 'c', $stamp ) : '',
		'text' => $when['full'],
		'day'  => $when['day'],
		'time' => $when['time'],
	);
}

/**
 * One line about a folder as the home's Folders card prints it.
 *
 * @param string $area   The area whose colour the folder wears.
 * @param string $name   The folder's name.
 * @param string $count  What it holds, always shown.
 * @param string $detail More about it, shown where there is room.
 * @param int    $bytes  Its size.
 * @param string $url    Where it opens; '' for a line that opens nothing.
 * @return array{area:string,name:string,count:string,detail:string,size:string,url:string}
 */
function mankai_app_shape_files_folder_line( $area, $name, $count, $detail, $bytes, $url ) {
	return array(
		'area'   => (string) $area,
		'name'   => (string) $name,
		'count'  => (string) $count,
		'detail' => (string) $detail,
		'size'   => mankai_studio_storage_format_bytes( (int) $bytes ),
		'url'    => mankai_app_url( (string) $url ),
	);
}
