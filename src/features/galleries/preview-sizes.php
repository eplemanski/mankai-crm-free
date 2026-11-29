<?php
/**
 * The sizes a gallery photo's preview is served in, and how a tile asks for the right one.
 *
 * A photo keeps two clean previews in private storage: thumb.jpg (320 px on its long edge) and
 * preview.jpg (1600 px). A grid tile is drawn anywhere from about 150 px wide on a phone to 500 px
 * and more on a large monitor, twice or three times that in device pixels on a dense screen, so
 * the thumbnail alone looked soft in every grid and the 1600 px preview is far more than a tile
 * needs. In between there is now the "fit" preview: the photo at one of a few fixed widths, made
 * from the clean preview the first time it is asked for and kept beside it as fit-<width>.jpg.
 *
 * It is a preview like the other two, so every rule for previews holds (image-proxy.php): the
 * same signed address, the same checks on who may be sent the photo, and the same stamped copy
 * while the gallery's watermark applies (watermark-serve.php), kept as fit-<width>-wm-<mark>.jpg.
 * It is never made from the original and never wider than the 1600 px preview. The width is a
 * plain "w" on the address, not part of what is signed: whatever it says, the answer is one of the
 * widths below.
 *
 * A tile lists the sizes in its srcset and says how wide it is drawn in sizes, and the browser
 * picks the smallest one that covers the tile on that screen, its pixel density included
 * (measured in Chrome, Safari and Firefox, 2026-10-12).
 *
 * Loaded from image-proxy.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The widths a fit preview comes in, in pixels. Each step is at most a third wider than the one
 * before, so a tile's picture is never much larger than the tile needs.
 */
const MANKAI_GALLERY_FIT_WIDTHS = array( 360, 480, 640, 800, 1000, 1280 );

/**
 * JPEG quality of a fit preview: between the thumbnail's 70 and the 1600 px preview's 80, where a
 * tile-sized picture shows no difference and is about a tenth smaller than at 82.
 */
const MANKAI_GALLERY_FIT_QUALITY = 78;

/**
 * What a paced tile shows until its picture is asked for (mankai_gallery_tile_img_paced()): a transparent 1 by 1 GIF.
 * The tile keeps its shape from its width and height, and no request is made for it.
 */
const MANKAI_GALLERY_TILE_PLACEHOLDER = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

/**
 * Whether a variant is a preview (never the original): the thumbnail, the 1600 px preview, or a
 * fit preview in between.
 *
 * @param string $variant Variant.
 * @return bool
 */
function mankai_gallery_variant_is_preview( $variant ) {
	return in_array( (string) $variant, array( 'thumb', 'view', 'fit' ), true );
}

/**
 * The fit width a request gets: the smallest one that is at least what was asked for, the widest
 * for anything larger, the smallest for nothing or nonsense.
 *
 * @param mixed $requested The address's "w".
 * @return int One of MANKAI_GALLERY_FIT_WIDTHS.
 */
function mankai_gallery_fit_width( $requested ) {
	$requested = is_scalar( $requested ) ? absint( $requested ) : 0;
	foreach ( MANKAI_GALLERY_FIT_WIDTHS as $width ) {
		if ( $requested <= $width ) {
			return $width;
		}
	}
	return (int) max( MANKAI_GALLERY_FIT_WIDTHS );
}

/**
 * The width a stored file is a fit preview of, from its name ("fit-640.jpg"): 0 for any other file.
 *
 * @param string $basename File name.
 * @return int
 */
function mankai_gallery_fit_file_width( $basename ) {
	if ( ! preg_match( '/^fit-([0-9]{3,4})\.jpg$/', (string) $basename, $m ) ) {
		return 0;
	}
	return in_array( (int) $m[1], MANKAI_GALLERY_FIT_WIDTHS, true ) ? (int) $m[1] : 0;
}

/**
 * The clean fit preview for a width: fit-<width>.jpg beside the photo's clean preview, made from
 * it now when it isn't there or is older than the preview (which was made again since).
 *
 * Only a photo's own preview (preview.jpg, or a view.jpg standing in for it) is scaled. Anything
 * else comes back as it is: a preview no wider than the width asked for (nothing is scaled up), a
 * video's stand-in poster, the file staff are shown when no preview can be made.
 *
 * @param string $preview The clean preview chosen for the request.
 * @param int    $width   Width asked for.
 * @return string Absolute path; $preview when there is nothing to scale or it can't be done.
 */
function mankai_gallery_fit_clean_path( $preview, $width ) {
	$preview = wp_normalize_path( (string) $preview );
	$width   = mankai_gallery_fit_width( $width );
	if ( '' === $preview || ! in_array( basename( $preview ), array( 'preview.jpg', 'view.jpg' ), true ) || ! is_file( $preview ) ) {
		return $preview;
	}
	$size = @getimagesize( $preview ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- false for a file that isn't an image.
	if ( ! is_array( $size ) || (int) $size[0] <= $width || (int) $size[1] < 1 ) {
		return $preview;
	}
	$fit   = dirname( $preview ) . '/fit-' . $width . '.jpg';
	$ready = static function () use ( $fit, $preview ) {
		clearstatcache( true, $fit );
		return is_file( $fit ) && filemtime( $fit ) >= filemtime( $preview );
	};
	// The long edge that makes it $width wide: the resizer fits a long edge.
	$edge  = (int) ceil( $width * max( (int) $size[0], (int) $size[1] ) / (int) $size[0] );
	$build = static function () use ( $fit, $preview, $edge ) {
		$part = dirname( $preview ) . '/.part-' . uniqid( '', true ) . '-fit.jpg';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged -- same-folder move of the file just written, so no request reads half a file.
		if ( ! mankai_gallery_ingest_resize_to_jpeg( $preview, $part, $edge, MANKAI_GALLERY_FIT_QUALITY ) || ! @rename( $part, $fit ) ) {
			wp_delete_file( $part );
		}
	};
	mankai_gallery_build_once( dirname( $preview ), $ready, $build );
	return is_file( $fit ) ? $fit : $preview;
}

/**
 * Make one of a photo's files that is missing, one request at a time per photo. A request that finds another one
 * making a file in the same photo's folder waits for it, then looks again and uses what it made instead of making the
 * same file a second time; the background job (preview-warm.php) takes the same turn. Where the server can't lock a
 * file, the file is made without waiting, as before.
 *
 * @param string   $dir   The photo's folder.
 * @param callable $ready () => bool: whether the file is there and current.
 * @param callable $build () => void: makes it.
 * @return void
 */
function mankai_gallery_build_once( $dir, callable $ready, callable $build ) {
	if ( $ready() ) {
		return;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged -- a lock file beside the photo's own files, never read or written; false where the folder can't take one.
	$lock = @fopen( rtrim( (string) $dir, '/' ) . '/.build.lock', 'c' );
	$held = $lock && flock( $lock, LOCK_EX );
	if ( ! $ready() ) {
		$build();
	}
	if ( $held ) {
		flock( $lock, LOCK_UN );
	}
	if ( $lock ) {
		fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- the lock file opened above.
	}
}

/**
 * The long edge to scale a Media Library photo to so that it comes out a given width (a gallery
 * from before private storage has no stored previews: each request scales the photo).
 *
 * @param int $attachment_id Attachment ID.
 * @param int $width         Width asked for.
 * @param int $cap           The longest edge a preview may have.
 * @return int
 */
function mankai_gallery_fit_attachment_edge( $attachment_id, $width, $cap ) {
	$width = mankai_gallery_fit_width( $width );
	$meta  = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( absint( $attachment_id ) ) : array();
	$w     = is_array( $meta ) ? (int) ( $meta['width'] ?? 0 ) : 0;
	$h     = is_array( $meta ) ? (int) ( $meta['height'] ?? 0 ) : 0;
	$edge  = ( $w > 0 && $h > $w ) ? (int) ceil( $width * $h / $w ) : $width;
	return (int) min( (int) $cap, $edge );
}

/**
 * The sizes a tile can be given, smallest first: the thumbnail, the fit widths narrower than the
 * 1600 px preview, and the preview itself. Each with the width its picture really has, worked out
 * from the photo's own size, because that is what the browser chooses by.
 *
 * @param int $photo_w The photo's width (0 when not known).
 * @param int $photo_h The photo's height (0 when not known).
 * @return array<int,array{variant:string,width:int}>
 */
function mankai_gallery_tile_candidates( $photo_w, $photo_h ) {
	$photo_w = (int) $photo_w;
	$photo_h = (int) $photo_h;
	if ( $photo_w < 1 || $photo_h < 1 ) {
		// Size not known: the fit widths alone, each of which is the width it says.
		return array_map(
			static function ( $width ) {
				return array(
					'variant' => 'fit',
					'width'   => (int) $width,
				);
			},
			MANKAI_GALLERY_FIT_WIDTHS
		);
	}
	$long    = max( $photo_w, $photo_h );
	$thumb   = max( 1, (int) round( $photo_w * min( 1, 320 / $long ) ) );
	$preview = max( 1, (int) round( $photo_w * min( 1, 1600 / $long ) ) );
	$out     = array(
		array(
			'variant' => 'thumb',
			'width'   => $thumb,
		),
	);
	foreach ( MANKAI_GALLERY_FIT_WIDTHS as $width ) {
		if ( $width > $thumb && $width < $preview ) {
			$out[] = array(
				'variant' => 'fit',
				'width'   => (int) $width,
			);
		}
	}
	if ( $preview > $thumb ) {
		$out[] = array(
			'variant' => 'view',
			'width'   => $preview,
		);
	}
	return $out;
}

/**
 * A tile's srcset: every size it can be given, as signed addresses with the width of each.
 *
 * @param array{thumb?:string,fit?:string,view?:string} $urls    Signed addresses for this viewer: the
 *                                                               thumbnail, the fit preview (no width yet)
 *                                                               and the 1600 px preview.
 * @param int                                           $photo_w The photo's width (0 when not known).
 * @param int                                           $photo_h The photo's height (0 when not known).
 * @return string Not yet escaped for HTML (it also goes out in JSON); '' when there is no fit
 *                address to build it from.
 */
function mankai_gallery_tile_srcset( array $urls, $photo_w, $photo_h ) {
	$fit = (string) ( $urls['fit'] ?? '' );
	if ( '' === $fit ) {
		return '';
	}
	$parts = array();
	foreach ( mankai_gallery_tile_candidates( $photo_w, $photo_h ) as $candidate ) {
		$url = 'fit' === $candidate['variant'] ? add_query_arg( 'w', $candidate['width'], $fit ) : (string) ( $urls[ $candidate['variant'] ] ?? '' );
		if ( '' !== $url ) {
			$parts[] = esc_url_raw( $url ) . ' ' . $candidate['width'] . 'w';
		}
	}
	return count( $parts ) > 1 ? implode( ', ', $parts ) : '';
}

/**
 * How wide a grid draws its tiles at each window width: a media condition ('' for the rest) and
 * the tile's width there as [ share of the window width in vw, pixels to add ]. Measured on the
 * pages (2026-10-12); each is the widest the tile gets in that range, so a picture is never chosen
 * too small.
 *
 * 'client' is the client gallery page (assets/css/portal-gallery.css: two columns to 768 px, then
 * three, four from 978 px). 'editor' is the staff gallery editor beside its 440 px rail
 * (assets/css/surfaces/galleries-edit.css).
 *
 * @param string $grid client|editor.
 * @return array<string,array{0:float,1:int}>
 */
function mankai_gallery_tile_grid_widths( $grid ) {
	if ( 'editor' === $grid ) {
		return array(
			'(max-width: 959px)'  => array( 0.0, 440 ),
			'(max-width: 1159px)' => array( 50.0, -245 ),
			'(max-width: 1389px)' => array( 33.4, -166 ),
			''                    => array( 25.0, -127 ),
		);
	}
	return array(
		'(max-width: 768px)' => array( 50.0, -4 ),
		'(max-width: 977px)' => array( 33.4, -8 ),
		''                   => array( 25.0, -7 ),
	);
}

/**
 * A tile's sizes: how wide its picture is drawn at each window width, for the browser to choose
 * from the srcset by.
 *
 * @param string $grid  client|editor.
 * @param float  $scale How much wider than the tile the picture is drawn (a landscape photo that
 *                      fills a square tile is drawn wider than the tile and cropped): 1 for none.
 * @return string
 */
function mankai_gallery_tile_sizes( $grid, $scale = 1.0 ) {
	$scale  = max( 1.0, (float) $scale );
	$widths = mankai_gallery_tile_grid_widths( $grid );
	$length = static function ( array $width, $by ) {
		$vw = round( $width[0] * $by, 2 );
		$px = (int) ( $width[1] * $by ); // Towards zero: a subtraction never grows, so the length never comes out too small.
		if ( $width[1] > 0 ) {
			$px = (int) ceil( $width[1] * $by );
		}
		if ( $vw <= 0 ) {
			return max( 1, $px ) . 'px';
		}
		return 0 === $px ? $vw . 'vw' : 'calc(' . $vw . 'vw ' . ( $px < 0 ? '- ' . abs( $px ) : '+ ' . $px ) . 'px)';
	};
	$parts  = array();
	foreach ( $widths as $condition => $width ) {
		$parts[] = trim( $condition . ' ' . $length( $width, $scale ) );
	}
	return implode( ', ', $parts );
}

/**
 * A client tile's picture, paced: a transparent placeholder as its src, and the thumbnail, srcset and sizes kept in
 * data attributes until assets/js/portal-gallery-pace.js moves them into place, a few tiles at a time, nearest the
 * screen first. Left to the browser, the first open of a 56-photo gallery asked for 34 pictures at once on a 1440
 * screen and 50 on a phone (crm-tester, 2026-11-25), each one a PHP request; on shared hosting that outruns the PHP
 * workers, and a host may block the visitor's address for it (a 114-photo gallery, 2026-11-15).
 *
 * @param string                                        $thumb   The thumbnail's signed address.
 * @param array{thumb?:string,fit?:string,view?:string} $urls    Signed addresses, as for mankai_gallery_tile_srcset().
 * @param int                                           $photo_w The photo's width (0 when not known).
 * @param int                                           $photo_h The photo's height (0 when not known).
 * @param string                                        $grid    client|editor.
 * @return string Attributes for the img tag, each with a leading space.
 */
function mankai_gallery_tile_img_paced( $thumb, array $urls, $photo_w, $photo_h, $grid = 'client' ) {
	$out    = ' src="' . esc_attr( MANKAI_GALLERY_TILE_PLACEHOLDER ) . '" data-cp-src="' . esc_url( (string) $thumb ) . '"';
	$srcset = mankai_gallery_tile_srcset( $urls, $photo_w, $photo_h );
	if ( '' !== $srcset ) {
		$out .= ' data-cp-srcset="' . esc_attr( $srcset ) . '" data-cp-sizes="' . esc_attr( mankai_gallery_tile_sizes( $grid ) ) . '"';
	}
	return $out;
}

/**
 * Queue the script that gives a client gallery's tiles their pictures a few at a time
 * (assets/js/portal-gallery-pace.js; see mankai_gallery_tile_img_paced()).
 *
 * @return void
 */
function mankai_gallery_tile_pace_enqueue() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || wp_script_is( 'mankai-portal-gallery-pace', 'enqueued' ) ) {
		return;
	}
	$rel = 'assets/js/portal-gallery-pace.js';
	$ver = function_exists( 'mankai_portal_get_asset_version' ) ? mankai_portal_get_asset_version( $rel, MANKAI_PORTAL_VERSION ) : MANKAI_PORTAL_VERSION;
	wp_enqueue_script( 'mankai-portal-gallery-pace', trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), $ver, true );
}

/**
 * Queue the script that asks again for a gallery picture that failed to load, and settles for the
 * tile's thumbnail when the sharper size doesn't come (assets/js/portal-gallery-tiles.js). Every
 * picture is answered by PHP and a size is made the first time it is asked for, so on a small host
 * a first view can outrun its PHP workers; without this such a tile stays broken.
 *
 * @return void
 */
function mankai_gallery_tile_retry_enqueue() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || wp_script_is( 'mankai-portal-gallery-tiles', 'enqueued' ) ) {
		return;
	}
	$rel = 'assets/js/portal-gallery-tiles.js';
	$ver = function_exists( 'mankai_portal_get_asset_version' ) ? mankai_portal_get_asset_version( $rel, MANKAI_PORTAL_VERSION ) : MANKAI_PORTAL_VERSION;
	wp_enqueue_script( 'mankai-portal-gallery-tiles', trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), $ver, true );
}

/**
 * A staff editor tile's picture for a privately stored photo: its thumbnail's address, and the
 * srcset and sizes that let the browser pick a sharper one. The editor's tile is a box the photo
 * fills (a square, unless the tile knows the photo's shape), so a photo wider than its box is drawn
 * wider than the tile and cropped, and its picture is chosen for that width.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $context    Signing context: the staff user and the blob.
 * @param int                 $photo_w    The photo's width (0 when not known).
 * @param int                 $photo_h    The photo's height (0 when not known).
 * @param float               $box_ratio  The tile's box, width over height (1 for a square).
 * @return array{src:string,srcset:string,sizes:string} srcset is '' when the tile has only its thumbnail.
 */
function mankai_gallery_editor_tile_sources( $gallery_id, array $context, $photo_w, $photo_h, $box_ratio = 1.0 ) {
	$urls = array();
	foreach ( array( 'thumb', 'fit', 'view' ) as $variant ) {
		$urls[ $variant ] = (string) mankai_portal_gallery_client_image_url( $gallery_id, 0, $variant, $context );
	}
	$photo_w   = (int) $photo_w;
	$photo_h   = (int) $photo_h;
	$box_ratio = (float) $box_ratio > 0 ? (float) $box_ratio : 1.0;
	// Not known: as for a 3:2 landscape, the widest common shape.
	$scale = max( 1.0, ( ( $photo_w > 0 && $photo_h > 0 ) ? $photo_w / $photo_h : 1.5 ) / $box_ratio );
	return array(
		'src'    => $urls['thumb'],
		'srcset' => mankai_gallery_tile_srcset( $urls, $photo_w, $photo_h ),
		'sizes'  => mankai_gallery_tile_sizes( 'editor', $scale ),
	);
}
