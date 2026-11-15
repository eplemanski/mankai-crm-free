<?php
/**
 * Files: reading the private folders from the disk, for the count that fills the index (index-rows.php).
 *
 * Which folders are there (the numbered ones of galleries, print orders and conversations), the files under one
 * of them, what each stored file is from its name, and the files of one photo, video or print line as one group
 * with its original first. Nothing here writes, and no screen calls this: the screens read the index.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// What the page says about each item and about the folder as a whole.
require_once __DIR__ . '/item-facts.php';
require_once __DIR__ . '/folder-facts.php';

/**
 * Whether a directory name is a single integer id (no dots).
 *
 * @param string $name Basename.
 * @return bool
 */
function mankai_studio_storage_is_integer_name( $name ) {
	return (bool) preg_match( '/^[1-9][0-9]*$/', (string) $name );
}

/**
 * Integer child directories of a storage root.
 *
 * @param string $root Absolute root.
 * @return array<int, string> id => path
 */
function mankai_studio_storage_list_integer_dirs( $root ) {
	$root = function_exists( 'wp_normalize_path' ) ? wp_normalize_path( (string) $root ) : str_replace( '\\', '/', (string) $root );
	$root = rtrim( $root, '/' );
	$out  = array();
	if ( '' === $root || ! is_dir( $root ) ) {
		return $out;
	}
	$names = @scandir( $root ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	if ( ! is_array( $names ) ) {
		return $out;
	}
	foreach ( $names as $name ) {
		if ( ! mankai_studio_storage_is_integer_name( $name ) ) {
			continue;
		}
		$id   = (int) $name;
		$path = $root . '/' . $name;
		if ( ! is_dir( $path ) ) {
			continue;
		}
		if ( function_exists( 'mankai_gallery_path_is_safe' ) && ! mankai_gallery_path_is_safe( $path ) ) {
			continue;
		}
		$out[ $id ] = $path;
	}
	return $out;
}

/**
 * Whether $id is a live mankai_crm_gallery post.
 *
 * @param int $id Post ID.
 * @return bool
 */
function mankai_studio_storage_is_gallery_post( $id ) {
	$id = absint( $id );
	if ( ! $id || ! function_exists( 'get_post_type' ) ) {
		return false;
	}
	$cpt = defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? MANKAI_PORTAL_GALLERY_CPT : 'mankai_crm_gallery';
	return get_post_type( $id ) === $cpt;
}

/**
 * Whether $id is a living print order.
 *
 * @param int $id Payment post ID.
 * @return bool
 */
function mankai_studio_storage_is_print_order_post( $id ) {
	$id = absint( $id );
	if ( ! $id || ! function_exists( 'get_post_type' ) ) {
		return false;
	}
	if ( MANKAI_PORTAL_PAYMENT_CPT !== get_post_type( $id ) ) {
		return false;
	}
	return 'print_order' === (string) get_post_meta( $id, 'mankai_payment_category', true );
}

/**
 * Whether $path is jailed for a hub folder walk.
 *
 * @param string $path Absolute path.
 * @param string $jail gallery|conversation.
 * @return bool
 */
function mankai_studio_storage_collect_path_is_safe( $path, $jail ) {
	if ( 'conversation' === $jail ) {
		return ! function_exists( 'mankai_conv_path_is_safe' ) || mankai_conv_path_is_safe( $path );
	}
	return ! function_exists( 'mankai_gallery_path_is_safe' ) || mankai_gallery_path_is_safe( $path );
}

/**
 * Collect files under a jailed directory.
 *
 * @param string $dir  Absolute dir.
 * @param string $jail gallery|conversation.
 * @return array<int, array<string, mixed>> n (path from the folder), k (what it is), bytes and mtime.
 */
function mankai_studio_storage_collect_files( $dir, $jail = 'gallery' ) {
	$dir  = function_exists( 'wp_normalize_path' ) ? wp_normalize_path( (string) $dir ) : str_replace( '\\', '/', (string) $dir );
	$jail = ( 'conversation' === $jail ) ? 'conversation' : 'gallery';
	$out  = array();
	if ( '' === $dir || ! is_dir( $dir ) ) {
		return $out;
	}
	if ( ! mankai_studio_storage_collect_path_is_safe( $dir, $jail ) ) {
		return $out;
	}

	$skip = array( '.', '..', '.htaccess', 'index.php', 'README.txt' );
	try {
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::SELF_FIRST
		);
	} catch ( Exception $e ) {
		return $out;
	}

	foreach ( $it as $info ) {
		if ( ! $info instanceof SplFileInfo || ! $info->isFile() ) {
			continue;
		}
		$base = $info->getBasename();
		if ( in_array( $base, $skip, true ) ) {
			continue;
		}
		$path = function_exists( 'wp_normalize_path' ) ? wp_normalize_path( $info->getPathname() ) : str_replace( '\\', '/', $info->getPathname() );
		if ( ! mankai_studio_storage_collect_path_is_safe( $path, $jail ) ) {
			continue;
		}
		$bytes = (int) $info->getSize();
		$rel   = ltrim( substr( $path, strlen( $dir ) ), '/' );
		$kind  = mankai_studio_storage_file_stored_label( $base );
		$out[] = array(
			'n'     => $rel,
			'k'     => $kind,
			'bytes' => $bytes,
			'mtime' => (int) $info->getMTime(),
		);
	}

	return $out;
}

/**
 * What a stored file is, from its name: original, thumb, preview (view is the older name for it), poster, lab file,
 * order card, or file.
 *
 * @param string $basename File name.
 * @return string
 */
function mankai_studio_storage_file_stored_label( $basename ) {
	$base = strtolower( (string) $basename );
	if ( 0 === strpos( $base, 'thumb.' ) ) {
		return 'thumb';
	}
	if ( 0 === strpos( $base, 'preview.' ) ) {
		return 'preview';
	}
	if ( 0 === strpos( $base, 'view.' ) ) {
		return 'view';
	}
	if ( 0 === strpos( $base, 'poster.' ) ) {
		return 'poster';
	}
	if ( 0 === strpos( $base, 'original.' ) ) {
		return 'original';
	}
	if ( false !== strpos( $base, 'fulfill' ) ) {
		return 'lab file';
	}
	if ( false !== strpos( $base, 'card.' ) ) {
		return 'order card';
	}
	return 'file';
}

/**
 * A size in words: 1.2 GB, 340 MB, 12 KB.
 *
 * @param int $bytes Size.
 * @return string
 */
function mankai_studio_storage_format_bytes( $bytes ) {
	$bytes = (int) $bytes;
	if ( $bytes >= 1073741824 ) {
		return (string) ( round( $bytes / 1073741824, 1 ) ) . ' GB';
	}
	if ( $bytes >= 1048576 ) {
		return (string) (int) round( $bytes / 1048576 ) . ' MB';
	}
	if ( $bytes >= 1024 ) {
		return (string) (int) round( $bytes / 1024 ) . ' KB';
	}
	return $bytes . ' B';
}

/**
 * Whether $rel looks like a browser-previewable image.
 *
 * @param string $rel Relative path or basename.
 * @return bool
 */
function mankai_studio_storage_is_preview_ext( $rel ) {
	$ext = strtolower( (string) pathinfo( (string) $rel, PATHINFO_EXTENSION ) );
	return in_array( $ext, array( 'jpg', 'jpeg', 'png', 'webp', 'gif' ), true );
}

/**
 * Group blob/line files so original (or fulfill) is the parent.
 *
 * @param array<int, array<string, mixed>> $items Flat disk files.
 * @return array<int, array<string, mixed>>
 */
function mankai_studio_storage_group_items( array $items ) {
	$buckets = array();
	foreach ( $items as $it ) {
		if ( ! is_array( $it ) ) {
			continue;
		}
		$rel   = (string) ( $it['n'] ?? '' );
		$parts = explode( '/', $rel );
		$key   = ( count( $parts ) >= 2 && mankai_studio_storage_is_integer_name( $parts[0] ) )
			? $parts[0]
			: $rel;
		if ( ! isset( $buckets[ $key ] ) ) {
			$buckets[ $key ] = array();
		}
		$buckets[ $key ][] = $it;
	}

	$out = array();
	foreach ( $buckets as $key => $files ) {
		$packed = mankai_studio_storage_pack_group( (string) $key, $files );
		if ( $packed ) {
			$out[] = $packed;
		}
	}
	return $out;
}

/**
 * One group of files (a photo or video and its smaller copies), its original first.
 *
 * @param string                           $key   Blob/line id or standalone path.
 * @param array<int, array<string, mixed>> $files Files in that group.
 * @return array<string, mixed>|null
 */
function mankai_studio_storage_pack_group( $key, array $files ) {
	if ( ! $files ) {
		return null;
	}

	$rank = array(
		'original'   => 0,
		'lab file'   => 1,
		'order card' => 2,
		'thumb'      => 3,
		'preview'    => 4,
		'view'       => 4,
	);
	usort(
		$files,
		static function ( $a, $b ) use ( $rank ) {
			$ra = $rank[ (string) ( $a['k'] ?? '' ) ] ?? 50;
			$rb = $rank[ (string) ( $b['k'] ?? '' ) ] ?? 50;
			if ( $ra !== $rb ) {
				return $ra - $rb;
			}
			return strcmp( (string) ( $a['n'] ?? '' ), (string) ( $b['n'] ?? '' ) );
		}
	);

	$primary = $files[0];
	foreach ( $files as $f ) {
		$k = (string) ( $f['k'] ?? '' );
		if ( 'original' === $k || 'lab file' === $k ) {
			$primary = $f;
			break;
		}
	}

	$children = array();
	$bytes    = 0;
	foreach ( $files as $f ) {
		$bytes += (int) ( $f['bytes'] ?? 0 );
		if ( (string) ( $f['n'] ?? '' ) === (string) ( $primary['n'] ?? '' ) ) {
			continue;
		}
		$children[] = array(
			'n'     => (string) ( $f['n'] ?? '' ),
			'k'     => (string) ( $f['k'] ?? '' ),
			'bytes' => (int) ( $f['bytes'] ?? 0 ),
		);
	}

	return array(
		'id'         => (string) $key,
		'n'          => (string) ( $primary['n'] ?? '' ),
		'k'          => (string) ( $primary['k'] ?? '' ),
		'bytes'      => (int) ( $primary['bytes'] ?? 0 ),
		'ts'         => (int) ( $primary['mtime'] ?? 0 ),
		'groupBytes' => $bytes,
		'children'   => $children,
	);
}
