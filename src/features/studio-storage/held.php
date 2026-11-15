<?php
/**
 * Files: the photos a gallery holds.
 *
 * A held photo is a proof taken out of a gallery after the client's picks came in: it has left the gallery's
 * list, and its files are still in the gallery's folder until the studio deletes them, puts them back, or the
 * gallery has been closed long enough for them to go by themselves. The galleries feature owns all of that
 * (src/features/galleries/held-photos.php); Files only shows them where they are stored: on the gallery's own
 * screen each one is marked Held, and Clean out lists the galleries that hold some, with the way to the
 * gallery. Files never deletes a held photo.
 *
 * Everything here reads mankai_gallery_held_files() (what is held, its size, and when it goes by itself: 30 days
 * after a delivered gallery's closing date, never for a gallery that is not delivered or has no closing
 * date); where that function is not loaded, Files shows nothing held. When held photos are deleted, in the
 * gallery or by themselves, the index follows at once: mankai_portal_storage_on_held_changed() in index-scan.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What is held, for one gallery or for every gallery that holds something.
 *
 * @param int $gallery_id A gallery; 0 for all of them.
 * @return array<int,array{count:int,bytes:int,purgeable_at:int,delivered:bool,held_at:int,ids:array<string,bool>}>
 *         By gallery. purgeable_at is when they are deleted by themselves (0: never by themselves); delivered
 *         says why not, when it is 0; held_at is when the last of them was taken out of the gallery; ids are
 *         the held photos' numbers in the gallery's folder (an index row's item_key).
 */
function mankai_portal_storage_held( $gallery_id = 0 ) {
	static $known = array();
	$gallery_id   = absint( $gallery_id );
	if ( ! function_exists( 'mankai_gallery_held_files' ) ) {
		return array();
	}
	if ( ! isset( $known[ $gallery_id ] ) ) {
		$known[ $gallery_id ] = array();
		foreach ( (array) mankai_gallery_held_files( $gallery_id ) as $id => $held ) {
			$ids  = array();
			$last = 0;
			foreach ( (array) ( $held['files'] ?? array() ) as $file ) {
				if ( ! empty( $file['blob_id'] ) ) {
					$ids[ (string) (int) $file['blob_id'] ] = true;
				}
				$last = max( $last, mankai_portal_storage_held_time( (string) ( $file['held_at'] ?? '' ) ) );
			}
			$known[ $gallery_id ][ (int) $id ] = array(
				'count'        => (int) ( $held['count'] ?? 0 ),
				'bytes'        => (int) ( $held['bytes'] ?? 0 ),
				'purgeable_at' => (int) ( $held['purgeable_at'] ?? 0 ),
				'delivered'    => function_exists( 'mankai_gallery_was_delivered' ) && mankai_gallery_was_delivered( (int) $id ),
				'held_at'      => $last,
				'ids'          => $ids,
			);
		}
	}
	return $known[ $gallery_id ];
}

/**
 * How many photos the galleries hold and what they take, for the Files home. Kept for up to an hour and
 * dropped whenever a gallery's list of held photos changes (mankai_portal_storage_on_held_changed() in
 * index-scan.php), so the home does not read the galleries' folders each time it is opened.
 *
 * @return array{photos:int,bytes:int,galleries:int}
 */
function mankai_portal_storage_held_summary() {
	$kept = get_transient( 'mankai_portal_storage_held_sum' );
	if ( is_array( $kept ) && isset( $kept['photos'], $kept['bytes'], $kept['galleries'] ) ) {
		return array(
			'photos'    => (int) $kept['photos'],
			'bytes'     => (int) $kept['bytes'],
			'galleries' => (int) $kept['galleries'],
		);
	}
	$held = mankai_portal_storage_held( 0 );
	$sum  = array(
		'photos'    => (int) array_sum( array_column( $held, 'count' ) ),
		'bytes'     => (int) array_sum( array_column( $held, 'bytes' ) ),
		'galleries' => count( $held ),
	);
	set_transient( 'mankai_portal_storage_held_sum', $sum, HOUR_IN_SECONDS );
	return $sum;
}

/**
 * When a photo was taken out of its gallery, from the site's own date and time the gallery keeps.
 *
 * @param string $held_at "2026-10-11 14:05:00" in the site's time; '' when unknown.
 * @return int Unix time; 0 when unknown.
 */
function mankai_portal_storage_held_time( $held_at ) {
	$held_at = trim( (string) $held_at );
	if ( '' === $held_at || 0 === strpos( $held_at, '0000' ) ) {
		return 0;
	}
	$when = date_create_immutable( $held_at, wp_timezone() );
	return $when ? max( 0, (int) $when->getTimestamp() ) : 0;
}

/**
 * Whether an index row is a photo its gallery holds.
 *
 * @param array<string,mixed> $item An index row.
 * @return bool
 */
function mankai_portal_storage_item_is_held( array $item ) {
	$key = (string) ( $item['folder_key'] ?? '' );
	if ( 0 !== strpos( $key, 'g:' ) ) {
		return false;
	}
	$id   = absint( substr( $key, 2 ) );
	$held = mankai_portal_storage_held( $id );
	return isset( $held[ $id ]['ids'][ (string) ( $item['item_key'] ?? '' ) ] );
}

/**
 * When a gallery's held photos go, in a sentence (worded for one photo or for several).
 *
 * @param array<string,mixed> $held One gallery's entry from mankai_portal_storage_held(): count, purgeable_at,
 *                                  delivered.
 * @return string
 */
function mankai_portal_storage_held_when_words( array $held ) {
	$at    = (int) ( $held['purgeable_at'] ?? 0 );
	$count = max( 1, (int) ( $held['count'] ?? 1 ) );
	if ( $at <= 0 ) {
		// Never by themselves. Until the gallery is delivered they are what the client is looking at, and the
		// gallery does not offer to delete them; delivered, they wait for the studio.
		return empty( $held['delivered'] )
			? _n( 'Kept until the gallery is delivered; after that you can delete it in the gallery.', 'Kept until the gallery is delivered; after that you can delete them in the gallery.', $count, 'mankai-crm' )
			: _n( 'Kept until you delete it in the gallery, which has no closing date.', 'Kept until you delete them in the gallery, which has no closing date.', $count, 'mankai-crm' );
	}
	if ( $at <= time() ) {
		return _n( 'Due to be deleted by itself: the gallery has stayed closed.', 'Due to be deleted by themselves: the gallery has stayed closed.', $count, 'mankai-crm' );
	}
	$day = wp_date( wp_date( 'Y', $at ) === wp_date( 'Y' ) ? 'M j' : 'M j, Y', $at );
	/* translators: %s: a date, e.g. Oct 20 (with the year when it is not this year) */
	return sprintf( _n( 'Deleted by itself on %s, unless the gallery\'s closing date is moved.', 'Deleted by themselves on %s, unless the gallery\'s closing date is moved.', $count, 'mankai-crm' ), $day );
}

/**
 * What the line under a gallery's name says about its held photos, for mankai_portal_storage_echo_summary().
 *
 * @param array<string,mixed> $folder The folder's row.
 * @return string An escaped fact; '' when the folder is not a gallery's or holds nothing.
 */
function mankai_portal_storage_held_fact( array $folder ) {
	if ( 'gallery' !== (string) ( $folder['area'] ?? '' ) ) {
		return '';
	}
	$id   = absint( $folder['folder_id'] ?? 0 );
	$held = mankai_portal_storage_held( $id )[ $id ] ?? null;
	if ( ! $held || $held['count'] <= 0 ) {
		return '';
	}
	/* translators: 1: number of held photos, 2: their size, e.g. 12 MB */
	$said = sprintf( esc_html( _n( '%1$s held photo, %2$s.', '%1$s held photos, %2$s.', (int) $held['count'], 'mankai-crm' ) ), '<b>' . esc_html( number_format_i18n( $held['count'] ) ) . '</b>', esc_html( mankai_studio_storage_format_bytes( $held['bytes'] ) ) );
	return $said . ' ' . esc_html( mankai_portal_storage_held_when_words( $held ) );
}

/**
 * Clean out: the galleries that hold photos. Listed, with the way to the gallery; nothing to tick.
 *
 * @return void
 */
function mankai_portal_storage_clean_echo_held() {
	$held = array();
	foreach ( mankai_portal_storage_held( 0 ) as $id => $one ) {
		if ( $one['count'] > 0 ) {
			$held[ (int) $id ] = $one;
		}
	}
	if ( ! $held ) {
		return;
	}
	echo '<section class="cp-files-section cp-files-section--held">';
	mankai_portal_storage_clean_echo_head(
		__( 'Held photos', 'mankai-crm' ),
		__( 'Proofs taken out of a gallery after the client picked. They are still stored. Open the gallery to put them back or delete them: they are never deleted from here.', 'mankai-crm' ),
		(int) array_sum( array_column( $held, 'bytes' ) ),
		mankai_portal_storage_count_words( (int) array_sum( array_column( $held, 'count' ) ), 'photo' )
	);
	mankai_portal_storage_table_open( mankai_portal_storage_clean_columns( __( 'Gallery', 'mankai-crm' ), __( 'When they go', 'mankai-crm' ), __( 'Taken out', 'mankai-crm' ) ), __( 'Held photos', 'mankai-crm' ) );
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
		$sub = sprintf( __( '%s held', 'mankai-crm' ), mankai_portal_storage_count_words( (int) $one['count'], 'photo' ) );
		mankai_portal_storage_clean_echo_row(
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
	mankai_portal_storage_table_close();
	echo '</section>';
}
