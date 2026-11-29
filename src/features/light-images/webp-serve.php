<?php
/**
 * Printing the WebP copies (webp.php) in the pages a browser opens, and nowhere else.
 *
 * The swap is positive: it happens only while a front-end page is being drawn for a browser (a GET of a page, after
 * WordPress has chosen it; mankai_light_webp_serving()). The staff screens, AJAX, REST, cron, feeds, embeds, PDF
 * downloads (admin-post) and every POST are outside it, so they print the JPEG copies as before. Email never calls the
 * image functions swapped here (it prints plain URLs), and still: a send is wrapped in mankai_light_images_without_webp()
 * where the plugin builds it, and a last check on wp_mail turns any WebP address of the uploads folder that has a JPEG
 * beside it back into the JPEG.
 *
 * Swapped: the srcset of every image printed through WordPress's image functions, the src they print, and the src of
 * the images inside a post's content. Only an address WordPress made (a resized copy with a recorded WebP) changes.
 *
 * Loaded from light-images.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'wp_calculate_image_srcset', 'mankai_light_webp_srcset', 20, 5 );
add_filter( 'wp_get_attachment_image_attributes', 'mankai_light_webp_attributes', 20, 2 );
add_filter( 'wp_content_img_tag', 'mankai_light_webp_content_img', 20, 3 );
add_filter( 'wp_mail', 'mankai_light_webp_mail_back_to_jpeg', 5 );

/**
 * How many callers have asked for JPEG for now (a nest of sends counts up and down).
 *
 * @param int $change Added to the count (+1 to ask, -1 to give back).
 * @return int The count.
 */
function mankai_light_webp_suspended( $change = 0 ) {
	static $count = 0;
	$count        = max( 0, $count + (int) $change );
	return $count;
}

/**
 * Run a callback with the WebP swap off: for code that builds markup that will leave the browser (email).
 *
 * @param callable $callback What to run.
 * @return mixed What it returns.
 */
function mankai_light_images_without_webp( $callback ) {
	mankai_light_webp_suspended( 1 );
	try {
		return call_user_func( $callback );
	} finally {
		mankai_light_webp_suspended( -1 );
	}
}

/**
 * Whether a front-end page is being drawn for a browser, so a WebP address may be printed.
 *
 * @return bool
 */
function mankai_light_webp_serving() {
	if ( mankai_light_webp_suspended() > 0 || ! mankai_light_webp_enabled() ) {
		return false;
	}
	$method  = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
	$outside = is_admin() || wp_doing_ajax() || wp_doing_cron()
		|| ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( function_exists( 'wp_is_serving_rest_request' ) && wp_is_serving_rest_request() )
		|| ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI );
	if ( $outside || ! in_array( $method, array( 'GET', 'HEAD' ), true ) || ! did_action( 'template_redirect' ) ) {
		return false;
	}
	return ! is_feed() && ! is_embed();
}

/**
 * An address with its file name changed to the WebP copy, when the file is a JPEG copy that has one.
 *
 * @param string               $url   Address of an image.
 * @param array<string,string> $files JPEG file name => WebP file name.
 * @return string
 */
function mankai_light_webp_swap_url( $url, $files ) {
	$url  = (string) $url;
	$cut  = strcspn( $url, '?#' );
	$head = substr( $url, 0, $cut );
	$name = wp_basename( $head );
	if ( '' === $name || ! isset( $files[ $name ] ) ) {
		return $url;
	}
	return substr( $head, 0, strlen( $head ) - strlen( $name ) ) . $files[ $name ] . substr( $url, $cut );
}

/**
 * The srcset WordPress builds for an image: each copy that has a WebP is listed as the WebP.
 *
 * @param array<int,array<string,mixed>>|mixed $sources       The candidates, by width.
 * @param array<int,int>                       $size_array    Width and height asked for.
 * @param string                               $image_src     The src.
 * @param array<string,mixed>                  $image_meta    The attachment metadata.
 * @param int                                  $attachment_id Attachment ID (0 when not known).
 * @return array<int,array<string,mixed>>|mixed
 */
function mankai_light_webp_srcset( $sources, $size_array, $image_src, $image_meta, $attachment_id ) {
	if ( ! is_array( $sources ) || ! $attachment_id || ! mankai_light_webp_serving() ) {
		return $sources;
	}
	$files = mankai_light_webp_files( $attachment_id );
	if ( ! $files ) {
		return $sources;
	}
	foreach ( $sources as $width => $source ) {
		if ( is_array( $source ) && isset( $source['url'] ) ) {
			$sources[ $width ]['url'] = mankai_light_webp_swap_url( $source['url'], $files );
		}
	}
	return $sources;
}

/**
 * The src of an image printed with wp_get_attachment_image(): the WebP when the copy has one. This runs after the
 * srcset is made, which matches the src against WordPress's own copies, so it is the last thing changed.
 *
 * @param array<string,mixed>|mixed $attr       The attributes.
 * @param WP_Post|mixed             $attachment The attachment.
 * @return array<string,mixed>|mixed
 */
function mankai_light_webp_attributes( $attr, $attachment ) {
	if ( ! is_array( $attr ) || empty( $attr['src'] ) || ! is_object( $attachment ) || empty( $attachment->ID ) || ! mankai_light_webp_serving() ) {
		return $attr;
	}
	$files = mankai_light_webp_files( $attachment->ID );
	if ( $files ) {
		$attr['src'] = mankai_light_webp_swap_url( $attr['src'], $files );
	}
	return $attr;
}

/**
 * The src of an image inside a post's content (its srcset was made by WordPress, above).
 *
 * @param string|mixed $html          The img tag.
 * @param string       $context       Where the content is from.
 * @param int          $attachment_id Attachment ID (0 when not known).
 * @return string|mixed
 */
function mankai_light_webp_content_img( $html, $context, $attachment_id ) {
	if ( ! is_string( $html ) || ! $attachment_id || ! mankai_light_webp_serving() ) {
		return $html;
	}
	$files = mankai_light_webp_files( $attachment_id );
	if ( ! $files ) {
		return $html;
	}
	return (string) preg_replace_callback(
		'/(\ssrc=)(["\'])([^"\']+)\2/',
		static function ( $m ) use ( $files ) {
			$swapped = mankai_light_webp_swap_url( $m[3], $files );
			// the_content is printed as returned: an address that changed goes back into the tag escaped.
			return $swapped === $m[3] ? $m[0] : $m[1] . $m[2] . esc_url( $swapped ) . $m[2];
		},
		$html,
		1
	);
}

/**
 * The last check on an email: a WebP address in the uploads folder that has a JPEG beside it goes back to the JPEG.
 * A WebP the studio uploaded itself (no JPEG beside it) stays.
 *
 * @param array<string,mixed>|mixed $args The wp_mail arguments.
 * @return array<string,mixed>|mixed
 */
function mankai_light_webp_mail_back_to_jpeg( $args ) {
	if ( ! is_array( $args ) || ! isset( $args['message'] ) || ! is_string( $args['message'] ) || false === stripos( $args['message'], '.webp' ) ) {
		return $args;
	}
	$uploads = wp_get_upload_dir();
	if ( empty( $uploads['baseurl'] ) || empty( $uploads['basedir'] ) ) {
		return $args;
	}
	$base_url        = (string) $uploads['baseurl'];
	$base_dir        = untrailingslashit( wp_normalize_path( (string) $uploads['basedir'] ) );
	$args['message'] = (string) preg_replace_callback(
		'~' . preg_quote( $base_url, '~' ) . '/([^\s"\'<>()?#]+?)\.webp~i',
		static function ( $m ) use ( $base_url, $base_dir ) {
			foreach ( array( 'jpg', 'jpeg' ) as $ext ) {
				if ( false === strpos( $m[1], '..' ) && is_file( $base_dir . '/' . $m[1] . '.' . $ext ) ) {
					return $base_url . '/' . $m[1] . '.' . $ext;
				}
			}
			return $m[0];
		},
		$args['message']
	);
	return $args;
}

/**
 * For code that prints a bare image address (wp_get_attachment_image_url() and the like) in a page: the address of a
 * resized copy, as its WebP when the page is drawn for a browser and the copy has one. Anything else comes back as given.
 *
 * @param string $url           Address of an image (a resized copy WordPress made).
 * @param int    $attachment_id Attachment ID.
 * @return string
 */
function mankai_light_images_webp_url( $url, $attachment_id ) {
	$files = mankai_light_webp_serving() ? mankai_light_webp_files( $attachment_id ) : array();
	return $files ? mankai_light_webp_swap_url( $url, $files ) : (string) $url;
}
