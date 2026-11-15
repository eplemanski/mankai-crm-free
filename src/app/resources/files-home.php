<?php
/**
 * Resource `files`, the home (route `studio-storage`): every figure and card the home page prints
 * (src/features/studio-storage/home-page.php and home-cards.php), as data, from the same functions: the index's
 * totals, the clean-out summary, the recent uploads and the folders. Like the page, it first lets the index catch
 * up with the disk for a moment (mankai_portal_storage_index_refresh()), which reads the folders and writes only
 * the index's own tables.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/files-shapes.php';

/**
 * `files-home`: the home's header facts, the counting strip, the tiles and the three cards.
 *
 * @return array<string,mixed>
 */
function mankai_app_files_op_home() {
	mankai_app_files_load();
	$progress = mankai_portal_storage_index_refresh( 1.5 );
	$totals   = mankai_portal_storage_totals();
	$data     = mankai_app_shape_files_home( $progress, $totals );
	return mankai_app_ok( $data, array( 'version' => mankai_app_version_of( $data ) ) );
}

/**
 * The home.
 *
 * @param array<string,mixed> $progress From mankai_portal_storage_index_refresh().
 * @param array<string,mixed> $totals   From mankai_portal_storage_totals().
 * @return array<string,mixed>
 */
function mankai_app_shape_files_home( array $progress, array $totals ) {
	$areas = mankai_portal_storage_areas();
	return array(
		'count'     => mankai_app_shape_files_progress( $progress ),
		'all_url'   => mankai_app_url( mankai_portal_storage_view_exists( 'all' ) ? mankai_portal_storage_url( 'all' ) : '' ),
		'clean_url' => mankai_app_url( mankai_portal_storage_url( 'clean' ) ),
		'plan'      => array(
			'set'   => mankai_portal_storage_plan_gb() > 0,
			'value' => mankai_portal_storage_plan_gb() > 0 ? (string) round( mankai_portal_storage_plan_gb(), 3 ) : '',
		),
		'storage'   => mankai_app_shape_files_storage( $totals ),
		'kinds'     => mankai_app_shape_files_kind_tiles( $totals ),
		'clean'     => mankai_app_shape_files_clean_card( mankai_portal_storage_clean_summary() ),
		'recent'    => array_map(
			static fn( $upload ) => mankai_app_shape_files_recent_row( $upload, $areas ),
			mankai_portal_storage_recent_uploads( 18 )
		),
		'folders'   => mankai_app_shape_files_folders_card( $totals, $areas ),
	);
}

/**
 * What the Storage tile says once a plan's size is known, as parts: what is left, or by how much it is passed.
 *
 * @param int $used Bytes the CRM stores.
 * @return array<int,array{text:string,bold:bool}> Empty when no plan's size was typed in.
 */
function mankai_app_files_plan_left( $used ) {
	$plan = mankai_portal_storage_plan_bytes();
	if ( $plan <= 0 ) {
		return array();
	}
	$used = (int) $used;
	$size = mankai_portal_storage_big_bytes( $plan );
	if ( $used > $plan ) {
		return mankai_app_files_sentence(
			/* translators: 1: how far over, e.g. 2.1 GB, 2: the plan's size, e.g. 50 GB */
			__( '%1$s over your %2$s plan', 'mankai-crm' ),
			array(
				array( 'bold' => mankai_portal_storage_big_bytes( $used - $plan ) ),
				$size,
			)
		);
	}
	return mankai_app_files_sentence(
		/* translators: 1: what is left, e.g. 49.5 GB, 2: the plan's size, e.g. 50 GB */
		__( '%1$s left of %2$s', 'mankai-crm' ),
		array(
			array( 'bold' => mankai_portal_storage_big_bytes( $plan - $used ) ),
			$size,
		)
	);
}

/**
 * The Storage tile: everything stored, a bar split by kind, what is left.
 *
 * @param array<string,mixed> $totals From mankai_portal_storage_totals().
 * @return array<string,mixed>
 */
function mankai_app_shape_files_storage( array $totals ) {
	$bytes = (int) $totals['bytes'];
	$left  = mankai_app_files_plan_left( $bytes );
	$whole = max( $bytes, mankai_portal_storage_plan_bytes() );
	$bars  = array();
	foreach ( $totals['kinds'] as $kind => $sum ) {
		if ( (int) $sum['bytes'] > 0 ) {
			$bars[] = array(
				'kind'  => (string) $kind,
				'share' => mankai_portal_storage_share_width( (int) $sum['bytes'], $whole ),
			);
		}
	}
	$free = $left ? 0 : mankai_portal_storage_disk_free();
	if ( $left ) {
		$foot = $left;
	} elseif ( $free > 0 ) {
		/* translators: %s: free space on the server's disk, e.g. 1.3 TB */
		$foot = mankai_app_files_sentence( __( 'Server disk: %s free', 'mankai-crm' ), array( array( 'bold' => mankai_portal_storage_big_bytes( $free ) ) ) );
	} else {
		$foot = array(
			array(
				'text' => mankai_portal_storage_count_words( (int) $totals['items'], 'other' ),
				'bold' => false,
			),
		);
	}
	return array(
		'value' => mankai_studio_storage_format_bytes( $bytes ),
		'bars'  => $bars,
		'meter' => (bool) $left,
		'foot'  => $foot,
	);
}

/**
 * The kind tiles: Photos, Videos, Documents, Other.
 *
 * @param array<string,mixed> $totals From mankai_portal_storage_totals().
 * @return array<int,array<string,string>>
 */
function mankai_app_shape_files_kind_tiles( array $totals ) {
	$tiles = array();
	foreach ( mankai_portal_storage_kinds() as $kind => $label ) {
		$sum     = $totals['kinds'][ $kind ] ?? array(
			'items' => 0,
			'bytes' => 0,
		);
		$tiles[] = array(
			'kind'  => (string) $kind,
			'label' => (string) $label,
			'url'   => mankai_app_url( mankai_portal_storage_view_exists( 'all' ) ? mankai_portal_storage_url( 'all', array( 'kind' => $kind ) ) : '' ),
			'size'  => mankai_studio_storage_format_bytes( (int) $sum['bytes'] ),
			'share' => mankai_portal_storage_share_width( (int) $sum['bytes'], (int) $totals['bytes'] ),
			'count' => mankai_portal_storage_count_words( (int) $sum['items'], $kind ),
			'words' => mankai_portal_storage_share_words( (int) $sum['bytes'], (int) $totals['bytes'] ),
		);
	}
	return $tiles;
}

/**
 * The clean-out card: a question when something is left over, else a quiet "nothing to clean out".
 *
 * @param array<string,mixed> $clean From mankai_portal_storage_clean_summary().
 * @return array{empty:bool,parts:array<int,array{text:string,bold:bool}>}
 */
function mankai_app_shape_files_clean_card( array $clean ) {
	$safe   = (int) $clean['safe_bytes'];
	$closed = (int) $clean['closed']['galleries'];
	$held   = mankai_portal_storage_held_summary();
	if ( $safe <= 0 && $closed <= 0 && $held['photos'] <= 0 ) {
		return array(
			'empty' => true,
			'parts' => array(),
		);
	}
	$sentences = array();
	if ( $safe > 0 ) {
		/* translators: %s: a size, e.g. 64 MB */
		$sentences[] = mankai_app_files_sentence( __( '%s is left over and safe to clear.', 'mankai-crm' ), array( array( 'bold' => mankai_studio_storage_format_bytes( $safe ) ) ) );
	}
	if ( $closed > 0 ) {
		$sentences[] = mankai_app_files_sentence(
			/* translators: 1: number of galleries past their closing date, 2: their size, e.g. 65 MB */
			_n( '%1$s closed gallery holds %2$s.', '%1$s closed galleries hold %2$s.', $closed, 'mankai-crm' ),
			array( number_format_i18n( $closed ), array( 'bold' => mankai_studio_storage_format_bytes( (int) $clean['closed']['bytes'] ) ) )
		);
	}
	if ( $held['photos'] > 0 ) {
		$sentences[] = mankai_app_files_sentence(
			/* translators: 1: number of held photos, 2: their size, e.g. 12 MB */
			_n( '%1$s held photo takes %2$s.', '%1$s held photos take %2$s.', $held['photos'], 'mankai-crm' ),
			array( number_format_i18n( $held['photos'] ), array( 'bold' => mankai_studio_storage_format_bytes( $held['bytes'] ) ) )
		);
	}
	// One space after each sentence but the last, as the page prints them.
	$parts = array();
	foreach ( $sentences as $i => $sentence ) {
		if ( $i < count( $sentences ) - 1 ) {
			$sentence[] = array(
				'text' => ' ',
				'bold' => false,
			);
		}
		$parts = array_merge( $parts, $sentence );
	}
	return array(
		'empty' => false,
		'parts' => $parts,
	);
}

/**
 * One upload of the Recent files card.
 *
 * @param array<string,mixed>               $upload One entry of mankai_portal_storage_recent_uploads().
 * @param array<string,array<string,mixed>> $areas  mankai_portal_storage_areas().
 * @return array<string,mixed>
 */
function mankai_app_shape_files_recent_row( array $upload, array $areas ) {
	$sample = (array) $upload['sample'];
	$one    = 1 === (int) $upload['items'] && $sample;
	$names  = array();
	foreach ( $sample as $item ) {
		$names[] = (string) $item['name'];
	}
	$title = $one ? (string) $sample[0]['name'] : mankai_portal_storage_kinds_words( (array) $upload['kinds'] );
	$more  = (int) $upload['items'] - min( 2, count( $names ) );
	$sub   = implode( ', ', array_slice( $names, 0, 2 ) );
	if ( $one ) {
		$sub = mankai_portal_storage_item_about( $sample[0] );
	} elseif ( $more > 0 ) {
		/* translators: 1: the first file names of an upload, 2: how many more files it holds */
		$sub = sprintf( __( '%1$s and %2$s more', 'mankai-crm' ), $sub, number_format_i18n( $more ) );
	}
	$folder = mankai_portal_storage_folder_identity( $upload );
	$where  = ( 'message' === $upload['area'] && '' !== $folder['client_name'] )
		/* translators: %s: a client's name */
		? sprintf( __( 'Chat with %s', 'mankai-crm' ), $folder['client_name'] )
		: $folder['name'];
	$stack = array_values( array_filter( $sample, 'mankai_portal_storage_has_preview' ) );
	$stack = $stack ? $stack : array_slice( $sample, 0, 1 );
	return array(
		'thumbs' => array_map( 'mankai_app_shape_files_thumb', $stack ),
		'title'  => $title,
		'sub'    => $sub,
		'where'  => array(
			'name' => $where,
			'url'  => mankai_app_url( $folder['url'] ),
		),
		'area'   => array(
			'key'   => (string) $upload['area'],
			'label' => (string) ( $areas[ $upload['area'] ]['label'] ?? '' ),
		),
		'size'   => mankai_studio_storage_format_bytes( (int) $upload['bytes'] ),
		'when'   => mankai_app_shape_files_when( (int) $upload['newest'] ),
	);
}

/**
 * The Folders card: the four areas with what they hold, the biggest folders, and the note about what is outside.
 *
 * @param array<string,mixed>               $totals From mankai_portal_storage_totals().
 * @param array<string,array<string,mixed>> $areas  mankai_portal_storage_areas().
 * @return array<string,mixed>
 */
function mankai_app_shape_files_folders_card( array $totals, array $areas ) {
	$lines = array();
	foreach ( array( 'gallery', 'print', 'message', 'upload' ) as $area ) {
		$sum = $totals['areas'][ $area ];
		/* translators: 1: a count, 2: what is counted ("12", "galleries") */
		$count   = sprintf( __( '%1$s %2$s', 'mankai-crm' ), number_format_i18n( (int) $sum['folders'] ), 1 === (int) $sum['folders'] ? $areas[ $area ]['one'] : $areas[ $area ]['many'] );
		$lines[] = mankai_app_shape_files_folder_line(
			$area,
			(string) $areas[ $area ]['label'],
			'upload' === $area ? mankai_portal_storage_count_words( (int) $sum['items'], 'other' ) : $count,
			'upload' === $area ? __( 'forms, receipts and more', 'mankai-crm' ) : mankai_portal_storage_count_words( (int) $sum['items'], 'other' ),
			(int) $sum['bytes'],
			mankai_portal_storage_url( 'folders', array( 'in' => $area ) )
		);
	}
	$biggest = array();
	$found   = mankai_portal_storage_folders(
		array(
			'area'     => array( 'gallery', 'print', 'message' ),
			'order'    => 'bytes',
			'per_page' => 10,
		)
	);
	foreach ( $found['rows'] as $folder ) {
		$who       = mankai_portal_storage_folder_identity( $folder );
		$biggest[] = mankai_app_shape_files_folder_line(
			(string) $folder['area'],
			$who['name'],
			'' !== $who['client_name'] ? $who['client_name'] : mankai_portal_storage_count_words( (int) $folder['items'], 'other' ),
			'' !== $who['client_name'] ? mankai_portal_storage_count_words( (int) $folder['items'], 'other' ) : '',
			(int) $folder['bytes'],
			$who['url']
		);
	}
	$outside = (int) $totals['areas']['left']['bytes'] + (int) $totals['areas']['system']['bytes'];
	return array(
		'areas'   => $lines,
		'biggest' => $biggest,
		'note'    => $outside > 0
			/* translators: %s: a size, e.g. 72 MB */
			? sprintf( __( 'Another %s sits outside these folders: leftovers and copies the CRM made.', 'mankai-crm' ), mankai_studio_storage_format_bytes( $outside ) )
			: '',
	);
}
