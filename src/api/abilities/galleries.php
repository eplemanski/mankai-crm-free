<?php
/**
 * Abilities: galleries (`galleries.get`, `galleries.photos`).
 *
 * Photo addresses are the gallery's own signed addresses, made as clean staff previews for the person the call runs
 * as, and windowed: an address stays the same for six hours, so a browser asks for each photo once in that time. Videos
 * are never listed or counted. Whether the studio may use a gallery's photos in marketing is the marketing add-on's
 * own mark, not part of these answers.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the gallery abilities.
 *
 * @return void
 */
function mankai_api_register_gallery_abilities() {
	$input = array(
		'required'   => array( 'gallery_id' ),
		'properties' => array(
			'gallery_id' => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
		),
	);
	mankai_register_ability(
		'galleries.get',
		array(
			'label'               => __( 'One gallery', 'mankai-crm' ),
			'description'         => __( 'One client gallery by its id: whose it is (the client\'s user id, 0 for none), its title, how many photos it holds (videos are not counted), the session type it belongs to, and its cover (the cover the studio chose, the one kept while the client\'s view is frozen, else the first photo). It changes nothing.', 'mankai-crm' ),
			'scope'               => 'galleries.read',
			'permission_callback' => 'mankai_api_gallery_allowed',
			'input_schema'        => $input,
			'output_schema'       => mankai_api_gallery_schema(),
			'execute_callback'    => 'mankai_api_galleries_get',
			'stability'           => 'stable',
		)
	);
	mankai_register_ability(
		'galleries.photos',
		array(
			'label'               => __( 'A gallery\'s photos', 'mankai-crm' ),
			'description'         => __( 'Every photo of one client gallery, in the gallery\'s order, with a large, a middle and a small address, its size in pixels when known, and whether the client picked it as a favorite (for a pick the studio has delivered a finished file for, the finished file is the favorite, never its proof). Videos are left out. It changes nothing.', 'mankai-crm' ),
			'scope'               => 'galleries.read',
			'permission_callback' => 'mankai_api_gallery_allowed',
			'input_schema'        => $input,
			'output_schema'       => array(
				'type'       => 'object',
				'required'   => array( 'gallery_id', 'client_id', 'photos' ),
				'properties' => array(
					'gallery_id' => array( 'type' => 'integer' ),
					'client_id'  => array( 'type' => 'integer' ),
					'photos'     => array(
						'type'  => 'array',
						'items' => mankai_api_gallery_photo_schema(),
					),
				),
			),
			'execute_callback'    => 'mankai_api_galleries_photos',
			'stability'           => 'stable',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_gallery_abilities', 5 );

/**
 * A gallery as `galleries.get` answers it.
 *
 * @return array<string,mixed>
 */
function mankai_api_gallery_schema() {
	$text = array( 'type' => 'string' );
	return array(
		'type'       => 'object',
		'required'   => array( 'id', 'client_id', 'title', 'photo_count', 'session_type', 'cover' ),
		'properties' => array(
			'id'           => array( 'type' => 'integer' ),
			'client_id'    => array( 'type' => 'integer' ),
			'title'        => $text,
			'photo_count'  => array( 'type' => 'integer' ),
			'session_type' => array(
				'type'       => 'object',
				'properties' => array(
					'key'   => $text,
					'label' => $text,
				),
			),
			'cover'        => array(
				'type'       => 'object',
				'properties' => array(
					'from'          => array(
						'type' => 'string',
						'enum' => array( 'chosen', 'first', '' ),
					),
					'attachment_id' => array( 'type' => 'integer' ),
					'blob_id'       => array( 'type' => 'integer' ),
					'thumb'         => $text,
					'photo'         => array( 'type' => array( 'object', 'null' ) ),
				),
			),
		),
	);
}

/**
 * One photo as `galleries.photos` lists it.
 *
 * @return array<string,mixed>
 */
function mankai_api_gallery_photo_schema() {
	$text = array( 'type' => 'string' );
	return array(
		'type'       => 'object',
		'required'   => array( 'id', 'url', 'thumb', 'mid' ),
		'properties' => array(
			'id'            => array( 'type' => 'integer' ),
			'attachment_id' => array( 'type' => 'integer' ),
			'blob_id'       => array( 'type' => 'integer' ),
			'filename'      => $text,
			'url'           => $text,
			'mid'           => $text,
			'thumb'         => $text,
			'width'         => array( 'type' => 'integer' ),
			'height'        => array( 'type' => 'integer' ),
			'favorite'      => array( 'type' => 'boolean' ),
		),
	);
}

/**
 * Whether the person may open this gallery (the record check). Anything that is not a gallery is let through, and
 * the ability answers that it is not found.
 *
 * @param array<string,mixed> $input Clean input.
 * @return bool
 */
function mankai_api_gallery_allowed( array $input ) {
	$id = (int) ( $input['gallery_id'] ?? 0 );
	if ( ! mankai_api_is_gallery( $id ) ) {
		return true;
	}
	return mankai_portal_user_can_staff_access_entity( get_current_user_id(), $id );
}

/**
 * Whether a post is a client gallery.
 *
 * @param int $id Post id.
 * @return bool
 */
function mankai_api_is_gallery( $id ) {
	return $id > 0 && mankai_api_gallery_post_type() === get_post_type( $id );
}

/**
 * The answer for a gallery that is not there.
 *
 * @return WP_Error
 */
function mankai_api_gallery_not_found() {
	return new WP_Error( 'mankai_api_not_found', __( 'There is no gallery with this id.', 'mankai-crm' ), array( 'status' => 404 ) );
}

/**
 * `galleries.get`.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_galleries_get( array $input ) {
	$id = (int) $input['gallery_id'];
	if ( ! mankai_api_is_gallery( $id ) ) {
		return mankai_api_gallery_not_found();
	}
	$gallery = function_exists( 'mankai_portal_get_gallery' ) ? mankai_portal_get_gallery( $id ) : false;
	return array(
		'id'           => $id,
		'client_id'    => mankai_api_gallery_client_id( $id ),
		'title'        => (string) get_the_title( $id ),
		'photo_count'  => mankai_api_gallery_photo_count( $id ),
		'session_type' => mankai_api_gallery_session_type( $gallery ),
		'cover'        => mankai_api_gallery_cover( $id, $gallery ),
	);
}

/**
 * `galleries.photos`.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_galleries_photos( array $input ) {
	$id = (int) $input['gallery_id'];
	if ( ! mankai_api_is_gallery( $id ) ) {
		return mankai_api_gallery_not_found();
	}
	$all   = (array) mankai_portal_get_gallery_images( $id );
	$rows  = function_exists( 'mankai_gallery_photo_rows' ) ? mankai_gallery_photo_rows( $all ) : $all;
	$blobs = array();
	foreach ( $rows as $row ) {
		$blobs[] = (int) ( $row['blob_id'] ?? 0 );
	}
	$dims   = function_exists( 'mankai_gallery_blob_dimensions_map' ) ? mankai_gallery_blob_dimensions_map( $blobs ) : array();
	$favs   = mankai_api_gallery_favorite_ids( $id, $all );
	$photos = array();
	foreach ( $rows as $row ) {
		$photos[] = mankai_api_gallery_photo( $id, (array) $row, $dims, $favs );
	}
	return array(
		'gallery_id' => $id,
		'client_id'  => mankai_api_gallery_client_id( $id ),
		'photos'     => $photos,
	);
}

/**
 * Whose a gallery is (0 for none). Named in every gallery answer, so an AI assistant is told a gallery of a client
 * kept away from AI is not there (privacy.php). A gallery made without its own client is its session's client's.
 *
 * @param int $gallery_id Gallery post id.
 * @return int
 */
function mankai_api_gallery_client_id( $gallery_id ) {
	return mankai_api_record_client_id( 'gallery', (int) $gallery_id );
}

/**
 * How many photos a gallery holds, without reading them: one count query for a gallery kept in the images table, else
 * the length of its stored list. Videos are not counted.
 *
 * @param int $gallery_id Gallery post id.
 * @return int
 */
function mankai_api_gallery_photo_count( $gallery_id ) {
	if ( function_exists( 'mankai_gallery_is_migrated' ) && function_exists( 'mankai_gallery_images_table' ) && mankai_gallery_is_migrated( $gallery_id ) ) {
		global $wpdb;
		if ( function_exists( 'mankai_gallery_blobs_has_media_columns' ) && mankai_gallery_blobs_has_media_columns() ) {
			// Photos only: a row whose blob is a video is not counted, as the photo list leaves it out.
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i i LEFT JOIN %i b ON b.id = i.blob_id WHERE i.gallery_id = %d AND ( b.kind IS NULL OR b.kind <> 'video' )", mankai_gallery_images_table(), mankai_gallery_blobs_table(), $gallery_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a count on the gallery's own table, per request.
		}
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE gallery_id = %d', mankai_gallery_images_table(), $gallery_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a count on the gallery's own table, per request.
	}
	$raw = get_post_meta( $gallery_id, 'mankai_gallery_images', true );
	if ( ! is_array( $raw ) ) {
		return 0;
	}
	return function_exists( 'mankai_gallery_photo_rows' ) ? count( mankai_gallery_photo_rows( $raw ) ) : count( $raw );
}

/**
 * The session type a gallery belongs to: its key and its name ('' each when it has none).
 *
 * @param array<string,mixed>|false $gallery The gallery (mankai_portal_get_gallery()).
 * @return array{key:string,label:string}
 */
function mankai_api_gallery_session_type( $gallery ) {
	$out = array(
		'key'   => '',
		'label' => '',
	);
	if ( ! is_array( $gallery ) || ! function_exists( 'mankai_portal_galleries_list_session_type_key' ) || ! function_exists( 'mankai_portal_galleries_list_session_type_map' ) ) {
		return $out;
	}
	$key          = (string) mankai_portal_galleries_list_session_type_key( $gallery );
	$map          = mankai_portal_galleries_list_session_type_map();
	$out['key']   = $key;
	$out['label'] = isset( $map[ $key ]['label'] ) ? (string) $map[ $key ]['label'] : '';
	return $out;
}

/**
 * A gallery's cover: the cover the studio chose (the one kept while the client's view is frozen, as the gallery's own
 * cover address picks it), else its first photo, read from the first rows only.
 *
 * @param int                       $gallery_id Gallery post id.
 * @param array<string,mixed>|false $gallery    The gallery.
 * @return array<string,mixed> `from` (chosen, first or ''), `attachment_id`, `blob_id`, `thumb`, and `photo` (the
 *                             first photo, as galleries.photos lists it) when it is the first photo.
 */
function mankai_api_gallery_cover( $gallery_id, $gallery ) {
	if ( is_array( $gallery ) && function_exists( 'mankai_portal_gallery_client_image_url' ) ) {
		$att    = absint( $gallery['gallery_cover_image'] ?? 0 );
		$blob   = function_exists( 'mankai_portal_gallery_cover_blob_id' ) ? (int) mankai_portal_gallery_cover_blob_id( $gallery_id, $gallery ) : 0;
		$frozen = function_exists( 'mankai_gallery_frozen_cover' ) ? mankai_gallery_frozen_cover( $gallery_id, $gallery ) : null;
		if ( $frozen ) {
			list( $att, $blob ) = $frozen;
		}
		$thumb = $att || $blob ? (string) mankai_portal_gallery_client_image_url( $gallery_id, $att, 'thumb', mankai_api_gallery_sign_context( (int) $blob ) ) : '';
		if ( '' !== $thumb ) {
			return array(
				'from'          => 'chosen',
				'attachment_id' => (int) $att,
				'blob_id'       => (int) $blob,
				'thumb'         => $thumb,
				'photo'         => null,
			);
		}
	}
	return mankai_api_gallery_first_cover( $gallery_id );
}

/**
 * A gallery's first photo as its cover, or an empty cover.
 *
 * @param int $gallery_id Gallery post id.
 * @return array<string,mixed>
 */
function mankai_api_gallery_first_cover( $gallery_id ) {
	$none = array(
		'from'          => '',
		'attachment_id' => 0,
		'blob_id'       => 0,
		'thumb'         => '',
		'photo'         => null,
	);
	if ( ! function_exists( 'mankai_gallery_images_get_page' ) || ! function_exists( 'mankai_gallery_is_migrated' ) || ! mankai_gallery_is_migrated( $gallery_id ) ) {
		return $none;
	}
	$rows = function_exists( 'mankai_gallery_photo_rows' ) ? mankai_gallery_photo_rows( mankai_gallery_images_get_page( $gallery_id, 1, 6 ) ) : mankai_gallery_images_get_page( $gallery_id, 1, 1 );
	if ( ! $rows ) {
		return $none;
	}
	$photo = mankai_api_gallery_photo( $gallery_id, (array) reset( $rows ), array(), array() );
	return array(
		'from'          => 'first',
		'attachment_id' => $photo['attachment_id'],
		'blob_id'       => $photo['blob_id'],
		'thumb'         => '' !== $photo['thumb'] ? $photo['thumb'] : $photo['url'],
		'photo'         => $photo,
	);
}

/**
 * How a gallery photo's address is signed here: for the person the call runs as, as a clean staff preview, windowed.
 *
 * @param int $blob The photo's blob id (0 for a Media Library row).
 * @return array<string,mixed>
 */
function mankai_api_gallery_sign_context( $blob ) {
	return array(
		'user_id'      => (int) get_current_user_id(),
		'blob_id'      => (int) $blob,
		'is_delivered' => false,
		'public_token' => '',
		'window'       => true,
	);
}

/**
 * The id a gallery photo is known by: its blob id, else its attachment id.
 *
 * @param array<string,mixed> $row Gallery image row.
 * @return int
 */
function mankai_api_gallery_row_id( array $row ) {
	return (int) ( ! empty( $row['blob_id'] ) ? $row['blob_id'] : ( $row['attachment_id'] ?? 0 ) );
}

/**
 * The ids of the photos the client picked, as the studio would show them: the finished file when one has been
 * delivered for a pick, never its proof.
 *
 * @param int                            $gallery_id Gallery post id.
 * @param array<int,array<string,mixed>> $rows       The gallery's rows.
 * @return array<int,bool> Photo id => true.
 */
function mankai_api_gallery_favorite_ids( $gallery_id, array $rows ) {
	$ids = array();
	if ( ! function_exists( 'mankai_gallery_picks_with_status' ) ) {
		return $ids;
	}
	foreach ( mankai_gallery_picks_with_status( $gallery_id, $rows ) as $pick ) {
		$row = is_array( $pick['final'] ?? null ) ? $pick['final'] : ( 'proof' === ( $pick['status'] ?? '' ) ? $pick['row'] : null );
		$id  = is_array( $row ) ? mankai_api_gallery_row_id( $row ) : 0;
		if ( $id > 0 ) {
			$ids[ $id ] = true;
		}
	}
	return $ids;
}

/**
 * One photo as galleries.photos lists it. An address the gallery cannot give is ''.
 *
 * @param int                 $gallery_id Gallery post id.
 * @param array<string,mixed> $row        Gallery image row.
 * @param array<int,array>    $dims       Blob id => width, height.
 * @param array<int,bool>     $favs       Ids of the favorites.
 * @return array<string,mixed>
 */
function mankai_api_gallery_photo( $gallery_id, array $row, array $dims, array $favs ) {
	$att  = (int) ( $row['attachment_id'] ?? 0 );
	$blob = (int) ( $row['blob_id'] ?? 0 );
	$ctx  = mankai_api_gallery_sign_context( $blob );
	$id   = mankai_api_gallery_row_id( $row );
	return array(
		'id'            => $id,
		'attachment_id' => $att,
		'blob_id'       => $blob,
		'filename'      => (string) ( $row['filename'] ?? '' ),
		'url'           => (string) mankai_portal_gallery_client_image_url( $gallery_id, $att, 'view', $ctx ),
		'mid'           => mankai_api_gallery_mid_url( $gallery_id, $att, $ctx ),
		'thumb'         => (string) mankai_portal_gallery_client_image_url( $gallery_id, $att, 'thumb', $ctx ),
		'width'         => (int) ( $dims[ $blob ]['width'] ?? 0 ),
		'height'        => (int) ( $dims[ $blob ]['height'] ?? 0 ),
		'favorite'      => isset( $favs[ $id ] ),
	);
}

/**
 * A gallery photo's middle address: the signed fit preview at the width nearest 1000 px on the gallery's own list of
 * fit widths, or '' when the photo cannot give one.
 *
 * @param int                 $gallery_id Gallery post id.
 * @param int                 $att        Attachment id (0 for a blob row).
 * @param array<string,mixed> $ctx        Signing context.
 * @return string
 */
function mankai_api_gallery_mid_url( $gallery_id, $att, array $ctx ) {
	$url = (string) mankai_portal_gallery_client_image_url( $gallery_id, $att, 'fit', $ctx );
	if ( '' === $url || ! function_exists( 'mankai_gallery_fit_width' ) ) {
		return '';
	}
	return add_query_arg( array( 'w' => mankai_gallery_fit_width( 1000 ) ), $url );
}
