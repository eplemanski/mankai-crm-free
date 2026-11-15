<?php
/**
 * Deleting a gallery: what goes, said before it goes, and the Media Library copies that galleries
 * from before private storage left behind.
 *
 * A gallery owns its private storage folder (its photos, videos and held proofs with their
 * previews), its rows in the photo tables, the client's picks and its post. Deleting it removes
 * all of that (cascade.php) from wherever it is deleted.
 *
 * A photo added before private storage is a Media Library item: the gallery's row points at it,
 * and a photo moved into private storage since may still have its library copy. Those copies used
 * to stay behind for good. Now a copy goes with its gallery when the media usage index
 * (features/filebase/usage.php: other galleries, featured images, post and page content, the
 * portfolio, site settings, print orders) shows nothing else uses it and it isn't attached to
 * another post; otherwise it stays, and the result says how many stayed and why.
 *
 * Loaded from cascade.php and held-photos.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/confirm-dialog.php'; // The rows the delete confirm is made of.

/**
 * The Media Library items a gallery's photos point at, in its list and among its held proofs.
 *
 * @param int $gallery_id Gallery post ID.
 * @return int[]
 */
function mankai_gallery_legacy_media_ids( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	$rows       = array_merge( (array) mankai_portal_get_gallery_images( $gallery_id ), function_exists( 'mankai_gallery_held_rows' ) ? mankai_gallery_held_rows( $gallery_id ) : array() );
	return array_values( array_unique( array_filter( array_map( 'absint', array_column( $rows, 'attachment_id' ) ) ) ) );
}

/**
 * Where else a Media Library item is used, in words. An empty list is the only answer that lets
 * it be deleted with its gallery, so anything that can't be checked counts as a use.
 *
 * @param int $attachment_id Attachment ID.
 * @param int $gallery_id    The gallery being deleted (its own use doesn't count).
 * @return string[]
 */
function mankai_gallery_legacy_media_uses( $attachment_id, $gallery_id ) {
	global $wpdb;
	$attachment_id = absint( $attachment_id );
	$gallery_id    = absint( $gallery_id );
	if ( ! function_exists( 'mankai_filebase_refs_table' ) || ! function_exists( 'mankai_filebase_usage_maybe_build' ) || ! function_exists( 'mankai_filebase_usage_describe' ) ) {
		return array( __( 'its use elsewhere couldn’t be checked', 'mankai-crm' ) );
	}
	mankai_filebase_usage_maybe_build();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own index table, asked once per photo of a gallery being deleted.
	$refs = $wpdb->get_results( $wpdb->prepare( 'SELECT source_type, source_key, source_id, context, is_url FROM %i WHERE attachment_id = %d', mankai_filebase_refs_table(), $attachment_id ) );
	if ( ! is_array( $refs ) ) {
		return array( __( 'its use elsewhere couldn’t be checked', 'mankai-crm' ) );
	}
	$uses = array();
	foreach ( $refs as $ref ) {
		if ( 'post' === (string) $ref->source_type && (int) $ref->source_id === $gallery_id ) {
			continue;
		}
		$uses[ (string) mankai_filebase_usage_describe( $ref )['label'] ] = true;
	}
	$parent = (int) wp_get_post_parent_id( $attachment_id );
	if ( $parent && $parent !== $gallery_id && get_post( $parent ) ) {
		/* translators: %s: the title of the post a photo was uploaded to */
		$uses[ sprintf( __( 'Uploaded to “%s”', 'mankai-crm' ), get_the_title( $parent ) ) ] = true;
	}
	return array_map( 'strval', array_keys( $uses ) );
}

/**
 * Delete the Media Library copies a gallery no longer needs: each one that nothing else uses.
 *
 * @param int   $gallery_id     The gallery they belonged to.
 * @param int[] $attachment_ids Attachment IDs.
 * @return array{deleted:int,kept:array<int,string[]>} How many went; for each that stayed, why.
 */
function mankai_gallery_delete_legacy_media( $gallery_id, array $attachment_ids ) {
	$out = array(
		'deleted' => 0,
		'kept'    => array(),
	);
	foreach ( array_unique( array_filter( array_map( 'absint', $attachment_ids ) ) ) as $attachment_id ) {
		if ( 'attachment' !== get_post_type( $attachment_id ) ) {
			continue;
		}
		$uses = mankai_gallery_legacy_media_uses( $attachment_id, $gallery_id );
		if ( $uses ) {
			$out['kept'][ $attachment_id ] = $uses;
		} elseif ( wp_delete_attachment( $attachment_id, true ) ) {
			++$out['deleted'];
		}
	}
	return $out;
}

/**
 * What happened to the Media Library copies of the gallery deleted last in this request, for
 * whoever reports the result. Kept by mankai_portal_gallery_purge_for_deleted_post() (cascade.php).
 *
 * @param int                                              $gallery_id Gallery post ID.
 * @param array{deleted:int,kept:array<int,string[]>}|null $report     The report to keep; null to read.
 * @return array{deleted:int,kept:array<int,string[]>}
 */
function mankai_gallery_delete_media_report( $gallery_id, $report = null ) {
	static $reports = array();
	$gallery_id     = absint( $gallery_id );
	if ( is_array( $report ) ) {
		$reports[ $gallery_id ] = $report;
	}
	return $reports[ $gallery_id ] ?? array(
		'deleted' => 0,
		'kept'    => array(),
	);
}

/**
 * What deleting some of a gallery's photos for good does to each of them. A privately stored photo
 * goes, and its Media Library copy with it unless something else uses the copy. A photo that is
 * only a Media Library item (from before private storage) goes when nothing else uses it;
 * otherwise it isn't deleted at all and only leaves the gallery.
 *
 * @param int                            $gallery_id Gallery post ID.
 * @param array<int,array<string,mixed>> $rows       Gallery image rows.
 * @return array{gone:array<int,array<string,mixed>>,stay:array<int,array<string,mixed>>,media_gone:int[],copies_kept:int[]}
 *         gone: the rows deleted for good; stay: the Media Library photos that are not deleted;
 *         media_gone: the Media Library items deleted; copies_kept: the library copies of privately
 *         stored photos that stay.
 */
function mankai_gallery_delete_fates( $gallery_id, array $rows ) {
	$out  = array(
		'gone'        => array(),
		'stay'        => array(),
		'media_gone'  => array(),
		'copies_kept' => array(),
	);
	$seen = array();
	foreach ( $rows as $row ) {
		$blob = absint( $row['blob_id'] ?? 0 );
		$att  = absint( $row['attachment_id'] ?? 0 );
		$att  = $att && ! isset( $seen[ $att ] ) && 'attachment' === get_post_type( $att ) ? $att : 0;
		$used = $att && mankai_gallery_legacy_media_uses( $att, $gallery_id );
		if ( $att ) {
			$seen[ $att ] = true;
		}
		if ( $used && ! $blob ) {
			$out['stay'][] = $row;
			continue;
		}
		$out['gone'][] = $row;
		if ( $att ) {
			$out[ $used ? 'copies_kept' : 'media_gone' ][] = $att;
		}
	}
	return $out;
}

/**
 * The space deleting those photos frees: the private folders of the ones that go and the Media
 * Library files that go with them.
 *
 * @param int                            $gallery_id Gallery post ID.
 * @param array<string,array<int,mixed>> $fates      From mankai_gallery_delete_fates().
 * @return int Bytes.
 */
function mankai_gallery_delete_fates_bytes( $gallery_id, array $fates ) {
	$bytes = 0;
	foreach ( $fates['gone'] as $row ) {
		$blob   = absint( $row['blob_id'] ?? 0 );
		$bytes += $blob ? mankai_gallery_folder_bytes( (string) mankai_gallery_blob_dir( $gallery_id, $blob ) ) : 0;
	}
	foreach ( $fates['media_gone'] as $attachment_id ) {
		$bytes += mankai_gallery_attachment_bytes( $attachment_id );
	}
	return $bytes;
}

/**
 * A sentence for the result of a delete: how many Media Library copies stayed and why. '' when
 * none stayed.
 *
 * @param array<int,string[]> $kept For each copy that stayed, where else it is used.
 * @return string
 */
function mankai_gallery_delete_kept_text( array $kept ) {
	$count = count( $kept );
	if ( ! $count ) {
		return '';
	}
	$why = array_slice( array_values( array_unique( array_merge( ...array_values( $kept ) ) ) ), 0, 3 );
	/* translators: 1: number of photos kept in the Media Library, 2: where they are used, e.g. "Featured image of “About”, Website: hero image" */
	return sprintf( _n( '%1$d Media Library photo was kept because it is used elsewhere: %2$s.', '%1$d Media Library photos were kept because they are used elsewhere: %2$s.', $count, 'mankai-crm' ), $count, implode( ', ', $why ) );
}

/**
 * What deleting these galleries removes and whom it affects, counted now.
 *
 * @param int[] $gallery_ids Gallery post IDs.
 * @return array{galleries:int,photos:int,videos:int,held:int,bytes:int,media_gone:int,copies_kept:int,photos_kept:int,picks:int,clients:string[],links:int,titles:string[]}
 *         photos, videos and held count what is deleted for good; photos_kept the Media Library
 *         photos that are not (something else uses them), and copies_kept the library copies of
 *         deleted photos that stay for the same reason. bytes is the size of what goes, counted as the
 *         editor's header counts a gallery (mankai_gallery_rows_file_bytes()). picks is how many of the galleries
 *         have picks from their client. clients are the first names of the clients who can open
 *         one of them now, and links how many of those galleries have a share link.
 */
function mankai_gallery_delete_facts( array $gallery_ids ) {
	$facts = array(
		'galleries'   => 0,
		'photos'      => 0,
		'videos'      => 0,
		'held'        => 0,
		'bytes'       => 0,
		'media_gone'  => 0,
		'copies_kept' => 0,
		'photos_kept' => 0,
		'picks'       => 0,
		'clients'     => array(),
		'links'       => 0,
		'titles'      => array(),
	);
	foreach ( array_unique( array_filter( array_map( 'absint', $gallery_ids ) ) ) as $gallery_id ) {
		$gallery = mankai_portal_get_gallery( $gallery_id );
		if ( ! $gallery ) {
			continue;
		}
		$images = (array) mankai_portal_get_gallery_images( $gallery_id );
		$split  = mankai_gallery_images_split( $images );
		++$facts['galleries'];
		$facts['titles'][] = '' !== (string) $gallery['post_title'] ? (string) $gallery['post_title'] : __( 'Untitled gallery', 'mankai-crm' );
		$facts['picks']   += mankai_portal_gallery_picks_sent( $gallery_id, count( array_filter( array_column( $images, 'client_selected' ) ) ) ) ? 1 : 0;
		$kinds             = array(
			'photos' => $split['photos'],
			'videos' => $split['videos'],
			'held'   => mankai_gallery_held_rows( $gallery_id ),
		);
		foreach ( $kinds as $kind => $rows ) {
			$fates                 = mankai_gallery_delete_fates( $gallery_id, $rows );
			$facts[ $kind ]       += count( $fates['gone'] );
			$facts['photos_kept'] += count( $fates['stay'] );
			$facts['copies_kept'] += count( $fates['copies_kept'] );
			$facts['media_gone']  += count( $fates['media_gone'] );
			$facts['bytes']       += mankai_gallery_rows_file_bytes( $fates['gone'] );
		}
		if ( in_array( (string) $gallery['gallery_status'], array( 'published', 'delivered' ), true ) && ! mankai_portal_gallery_is_expired( $gallery ) ) { // Published and not past its closing date: someone can open it.
			$user = get_userdata( absint( $gallery['client_user_id'] ?? 0 ) );
			if ( $user ) {
				$facts['clients'][] = mankai_gallery_first_name( $user );
			}
			$facts['links'] += '' !== (string) ( $gallery['gallery_public_token'] ?? '' ) ? 1 : 0;
		}
	}
	$facts['clients'] = array_values( array_unique( $facts['clients'] ) );
	return $facts;
}

/**
 * What to call a client in a sentence: their first name, else the name they show.
 *
 * @param WP_User $user The client.
 * @return string
 */
function mankai_gallery_first_name( $user ) {
	return '' !== trim( (string) $user->first_name ) ? trim( (string) $user->first_name ) : (string) $user->display_name;
}

/**
 * What deleting these galleries does, as the confirm dialog's rows (confirm-dialog.php): how many
 * files and how much space go for good, what the clients lose, that nobody is emailed, what
 * happens to Media Library copies, and that it can't be undone.
 *
 * @param array<string,mixed> $facts From mankai_gallery_delete_facts().
 * @return array<int,array<string,string>>
 */
function mankai_gallery_delete_rows( array $facts ) {
	$one   = 1 === $facts['galleries'];
	$who   = mankai_gallery_join_words( $facts['clients'] );
	$parts = array(
		/* translators: %d: number of photos */
		$facts['photos'] ? sprintf( _n( '%d photo', '%d photos', $facts['photos'], 'mankai-crm' ), $facts['photos'] ) : '',
		/* translators: %d: number of videos */
		$facts['videos'] ? sprintf( _n( '%d video', '%d videos', $facts['videos'], 'mankai-crm' ), $facts['videos'] ) : '',
		/* translators: %d: number of held proofs (removed from the gallery but kept) */
		$facts['held'] ? sprintf( _n( '%d held proof', '%d held proofs', $facts['held'], 'mankai-crm' ), $facts['held'] ) : '',
	);
	$goes  = mankai_gallery_join_words( $parts );
	if ( $facts['clients'] ) {
		/* translators: %s: the client's first name, or first names, e.g. "Jane and Omar" */
		$opens = mankai_gallery_confirm_row( 'hidden', 'amber', sprintf( $one ? __( '%s can no longer open it', 'mankai-crm' ) : __( '%s can no longer open theirs', 'mankai-crm' ), $who ) );
	} else {
		$opens = mankai_gallery_confirm_row( 'hidden', 'grey', $one ? __( 'No client can open it now', 'mankai-crm' ) : __( 'No client can open them now', 'mankai-crm' ) );
	}
	$link = null;
	if ( $facts['links'] ) {
		/* translators: %d: number of share links that stop working */
		$link = mankai_gallery_confirm_row( 'admin-links', 'amber', $one ? __( 'Its share link stops working', 'mankai-crm' ) : sprintf( _n( '%d share link stops working', '%d share links stop working', $facts['links'], 'mankai-crm' ), $facts['links'] ) );
	}
	$rows = array(
		'' !== $goes
			/* translators: 1: what is deleted, e.g. "212 photos, 2 videos and 40 held proofs", 2: their size, e.g. "14.2 GB" */
			? mankai_gallery_confirm_row( 'trash', 'red', __( 'Deleted from this site for good', 'mankai-crm' ), sprintf( __( '%1$s (%2$s).', 'mankai-crm' ), $goes, mankai_gallery_size_text( $facts['bytes'] ) ) )
			: mankai_gallery_confirm_row( 'images-alt2', 'grey', __( 'There are no photos to delete', 'mankai-crm' ) ),
		$facts['picks'] ? mankai_gallery_confirm_row( 'heart', 'amber', $one ? __( 'The client’s picks go with it', 'mankai-crm' ) : __( 'The clients’ picks go with them', 'mankai-crm' ) ) : null,
		$opens,
		mankai_gallery_confirm_row( 'email', 'grey', __( 'Nobody is emailed', 'mankai-crm' ) ),
		$link,
		/* translators: %d: number of Media Library copies deleted */
		$facts['media_gone'] ? mankai_gallery_confirm_row( 'admin-media', 'red', sprintf( _n( '%d Media Library copy is deleted too', '%d Media Library copies are deleted too', $facts['media_gone'], 'mankai-crm' ), $facts['media_gone'] ) ) : null,
		/* translators: %d: number of Media Library copies kept */
		$facts['copies_kept'] ? mankai_gallery_confirm_row( 'admin-media', 'blue', sprintf( _n( '%d Media Library copy stays', '%d Media Library copies stay', $facts['copies_kept'], 'mankai-crm' ), $facts['copies_kept'] ), _n( 'It is used elsewhere.', 'They are used elsewhere.', $facts['copies_kept'], 'mankai-crm' ) ) : null,
		/* translators: %d: number of Media Library photos that are not deleted */
		$facts['photos_kept'] ? mankai_gallery_confirm_row( 'admin-media', 'blue', sprintf( _n( '%d Media Library photo is not deleted', '%d Media Library photos are not deleted', $facts['photos_kept'], 'mankai-crm' ), $facts['photos_kept'] ), _n( 'It is used elsewhere, and only leaves the gallery.', 'They are used elsewhere, and only leave the gallery.', $facts['photos_kept'], 'mankai-crm' ) ) : null,
		mankai_gallery_confirm_row( 'lock', 'amber', __( 'Can’t be undone', 'mankai-crm' ) ),
	);
	return array_values( array_filter( $rows ) );
}

/**
 * The question and the account of what deleting these galleries does, for the confirm dialog: its
 * rows, and the same as plain sentences for the list's Select confirm.
 *
 * @param int[] $gallery_ids Gallery post IDs.
 * @return array{title:string,message:string,rows:array<int,array<string,string>>,confirm:string}
 */
function mankai_gallery_delete_confirm( array $gallery_ids ) {
	$facts = mankai_gallery_delete_facts( $gallery_ids );
	$one   = 1 === $facts['galleries'];
	$rows  = mankai_gallery_delete_rows( $facts );
	return array(
		/* translators: %s: gallery title */
		'title'   => $one ? sprintf( __( 'Delete “%s”?', 'mankai-crm' ), $facts['titles'][0] ) : sprintf( /* translators: %d: how many galleries */ __( 'Delete %d galleries?', 'mankai-crm' ), $facts['galleries'] ),
		'message' => mankai_gallery_confirm_rows_text( $rows ),
		'rows'    => $rows,
		'confirm' => $one ? __( 'Delete gallery', 'mankai-crm' ) : __( 'Delete galleries', 'mankai-crm' ),
	);
}

/**
 * A list in words: "a", "a and b", "a, b and c".
 *
 * @param string[] $parts Parts.
 * @return string
 */
function mankai_gallery_join_words( array $parts ) {
	$parts = array_values( array_filter( array_map( 'strval', $parts ), 'strlen' ) );
	if ( count( $parts ) < 2 ) {
		return (string) ( $parts[0] ?? '' );
	}
	$last = array_pop( $parts );
	/* translators: 1: a list joined by commas, 2: its last item, as in "photos, videos and proofs" */
	return sprintf( __( '%1$s and %2$s', 'mankai-crm' ), implode( ', ', $parts ), $last );
}
