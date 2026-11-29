<?php
/**
 * The galleries list (route `galleries`): its search and filters, the stage tabs above the cards
 * (the shared list tabs, src/shell/list-tabs.php), and one card per gallery. Each card says where
 * the gallery is: its status pill beside the name, and the client's picks as a pill on the cover
 * (mankai_portal_gallery_staff_stage(), staff-stage.php). Select in the command bar picks cards to
 * delete (bulk-delete.php). mankai_portal_admin_render_galleries_list() (renderer.php) lays the page out.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The list's search, stage, filters and sort from raw values (the address's, or a browser-drawn list's
 * arguments): each sanitized, and a stage, mode or sort the list does not know dropped.
 *
 * @param array<string,mixed> $raw search, stage, mode, type and sort, unslashed.
 * @return array{search:string,stage:string,mode:string,type:string,sort:string,filters_active:bool}
 */
function mankai_portal_galleries_list_filter_state_from( array $raw ) {
	$search = sanitize_text_field( (string) ( $raw['search'] ?? '' ) );
	$stage  = sanitize_key( (string) ( $raw['stage'] ?? '' ) );
	$mode   = sanitize_key( (string) ( $raw['mode'] ?? '' ) );
	$type   = sanitize_key( (string) ( $raw['type'] ?? '' ) );
	$sort   = sanitize_key( (string) ( $raw['sort'] ?? '' ) );

	if ( ! array_key_exists( $stage, mankai_portal_gallery_staff_stage_groups() ) ) {
		$stage = '';
	}
	if ( ! in_array( $mode, array( 'standard', 'soft_proof' ), true ) ) {
		$mode = '';
	}
	if ( ! in_array( $sort, array( 'oldest', 'name' ), true ) ) {
		$sort = '';
	}

	return array(
		'search'         => $search,
		'stage'          => $stage,
		'mode'           => $mode,
		'type'           => $type,
		'sort'           => $sort,
		// Search and the filters panel's choices; the stage tabs show their own.
		'filters_active' => ( '' !== $search || '' !== $mode || '' !== $type || '' !== $sort ),
	);
}

/**
 * Filter gallery rows for the list (search, mode and session type), in the chosen order.
 *
 * @param array<int,array<string,mixed>> $galleries Gallery records.
 * @param array<string,mixed>            $state     Output of mankai_portal_galleries_list_get_filter_state().
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_galleries_list_filter_galleries( array $galleries, array $state ) {
	$search_lc = ( '' !== (string) ( $state['search'] ?? '' ) ) ? strtolower( (string) $state['search'] ) : '';
	$mode      = (string) ( $state['mode'] ?? '' );
	$type      = (string) ( $state['type'] ?? '' );
	$view      = array();

	foreach ( $galleries as $gallery ) {
		if ( ! is_array( $gallery ) ) {
			continue;
		}

		if ( '' !== $mode && mankai_portal_galleries_list_mode( $gallery ) !== $mode ) {
			continue;
		}
		if ( '' !== $type && mankai_portal_galleries_list_session_type_key( $gallery ) !== $type ) {
			continue;
		}

		if ( '' !== $search_lc ) {
			$haystack  = strtolower( (string) ( $gallery['post_title'] ?? '' ) );
			$client_id = (int) ( $gallery['client_user_id'] ?? 0 );
			if ( $client_id ) {
				$client = get_userdata( $client_id );
				if ( $client ) {
					$haystack .= ' ' . strtolower( $client->display_name );
				}
			}
			$session_id = (int) ( $gallery['session_id'] ?? 0 );
			if ( $session_id ) {
				$haystack .= ' ' . strtolower( (string) get_the_title( $session_id ) );
			}
			if ( false === strpos( $haystack, $search_lc ) ) {
				continue;
			}
		}

		$view[] = $gallery;
	}

	return mankai_portal_galleries_list_sort( $view, (string) ( $state['sort'] ?? '' ) );
}

/**
 * The gallery's session type (the key the session type settings use), or '' without a session.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return string
 */
function mankai_portal_galleries_list_session_type_key( array $gallery ) {
	$session_id = (int) ( $gallery['session_id'] ?? 0 );
	return $session_id ? sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) ) : '';
}

/**
 * The gallery's mode for the filters: 'soft_proof' (the client picks), else 'standard', as the
 * client's gallery treats it (older galleries can still hold "proofing" or "final").
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return string
 */
function mankai_portal_galleries_list_mode( array $gallery ) {
	return 'soft_proof' === (string) ( $gallery['gallery_mode'] ?? '' ) ? 'soft_proof' : 'standard';
}

/**
 * The name a card shows: the gallery's client, else the session's client, else the gallery title.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return string
 */
function mankai_portal_galleries_list_display_name( array $gallery ) {
	foreach ( array( (int) ( $gallery['client_user_id'] ?? 0 ), (int) get_post_meta( (int) ( $gallery['session_id'] ?? 0 ), 'mankai_client_user_id', true ) ) as $uid ) {
		$user = $uid ? get_userdata( $uid ) : false;
		if ( $user ) {
			return (string) $user->display_name;
		}
	}
	/* translators: %d: gallery ID */
	return ! empty( $gallery['post_title'] ) ? (string) $gallery['post_title'] : sprintf( __( 'Gallery #%d', 'mankai-crm' ), (int) ( $gallery['ID'] ?? 0 ) );
}

/**
 * The galleries in the chosen order: newest first as they come (the default), oldest first, or
 * by the name on the card.
 *
 * @param array<int,array<string,mixed>> $galleries Gallery records, newest first.
 * @param string                         $sort      '', 'oldest' or 'name'.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_galleries_list_sort( array $galleries, $sort ) {
	if ( 'oldest' === $sort ) {
		return array_reverse( $galleries );
	}
	if ( 'name' === $sort ) {
		$names = array_map( 'mankai_portal_galleries_list_display_name', $galleries );
		uksort( $galleries, static fn( $a, $b ) => strnatcasecmp( $names[ $a ], $names[ $b ] ) );
	}
	return array_values( $galleries );
}

/**
 * The list's URL with the current search, filters and order, changed by $change (a '' value
 * drops that one). The stage tab is left out: the tabs switch in place.
 *
 * @param string               $base   The list's URL.
 * @param array<string,mixed>  $state  From mankai_portal_galleries_list_get_filter_state().
 * @param array<string,string> $change Query key => value.
 * @return string
 */
function mankai_portal_galleries_list_url( $base, array $state, array $change = array() ) {
	$query = array_merge(
		array(
			'cp_gal_search' => (string) ( $state['search'] ?? '' ),
			'cp_gal_mode'   => (string) ( $state['mode'] ?? '' ),
			'cp_gal_type'   => (string) ( $state['type'] ?? '' ),
			'cp_gal_sort'   => (string) ( $state['sort'] ?? '' ),
		),
		$change
	);
	return add_query_arg( array_map( 'rawurlencode', array_filter( $query, 'strlen' ) ), $base );
}

/**
 * The filters panel's counts: galleries per session type and per mode, among those the search
 * and the other filter leave (each count ignores its own filter, so the other choices stay in
 * view).
 *
 * @param array<int,array<string,mixed>> $galleries All galleries.
 * @param array<string,mixed>            $state     Filter state.
 * @return array{types: array<string,int>, modes: array<string,int>, type_total: int, mode_total: int}
 */
function mankai_portal_galleries_list_facets( array $galleries, array $state ) {
	$by_type = mankai_portal_galleries_list_filter_galleries( $galleries, array_merge( $state, array( 'type' => '' ) ) );
	$by_mode = mankai_portal_galleries_list_filter_galleries( $galleries, array_merge( $state, array( 'mode' => '' ) ) );
	$types   = array_count_values( array_filter( array_map( 'mankai_portal_galleries_list_session_type_key', $by_type ), 'strlen' ) );
	$modes   = array_count_values( array_map( 'mankai_portal_galleries_list_mode', $by_mode ) );
	return array(
		'types'      => $types,
		'modes'      => $modes,
		'type_total' => count( $by_type ),
		'mode_total' => count( $by_mode ),
	);
}

/**
 * Each gallery with its photos and its stage, in list order.
 *
 * @param array<int,array<string,mixed>> $galleries Gallery records.
 * @return array<int,array{gallery: array<string,mixed>, images: array<int,array<string,mixed>>, stage: array<string,mixed>}>
 */
function mankai_portal_galleries_list_with_stages( array $galleries ) {
	$items = array();
	foreach ( $galleries as $gallery ) {
		if ( ! is_array( $gallery ) || empty( $gallery['ID'] ) ) {
			continue;
		}
		$images  = function_exists( 'mankai_portal_get_gallery_images' ) ? (array) mankai_portal_get_gallery_images( (int) $gallery['ID'] ) : array();
		$items[] = array(
			'gallery' => $gallery,
			'images'  => $images,
			'stage'   => mankai_portal_gallery_staff_stage( $gallery, $images ),
		);
	}
	return $items;
}

/**
 * The filters panel's sections and head (mankai_admin_portal_filter_menu_html()'s two arguments): session
 * type, mode and order, each choice with its count and its address.
 *
 * @param array<string,mixed> $ctx base_url (the list), state, galleries (all of them).
 * @return array{0:array<int,array<string,mixed>>,1:array<string,mixed>} Sections, then the head's arguments.
 */
function mankai_portal_galleries_list_filter_menu( array $ctx ) {
	$base   = (string) ( $ctx['base_url'] ?? '' );
	$state  = isset( $ctx['state'] ) && is_array( $ctx['state'] ) ? $ctx['state'] : array();
	$facets = mankai_portal_galleries_list_facets( (array) ( $ctx['galleries'] ?? array() ), $state );
	$toggle = static function ( $label, $count, $key, $value ) use ( $base, $state ) {
		$on = (string) ( $state[ $key ] ?? '' ) === $value;
		return array(
			'label'  => $label,
			'count'  => $count,
			'active' => $on,
			'url'    => mankai_portal_galleries_list_url( $base, $state, array( 'cp_gal_' . $key => $on ? '' : $value ) ),
		);
	};
	$order  = static fn( $label, $value ) => array(
		'label'  => $label,
		'count'  => null,
		'active' => (string) ( $state['sort'] ?? '' ) === $value,
		'url'    => mankai_portal_galleries_list_url( $base, $state, array( 'cp_gal_sort' => $value ) ),
	);

	$types = array();
	$map   = mankai_portal_galleries_list_session_type_map();
	$keys  = array_keys( $facets['types'] + ( '' !== (string) ( $state['type'] ?? '' ) ? array( $state['type'] => 0 ) : array() ) );
	foreach ( $keys as $key ) {
		$label   = (string) ( $map[ $key ]['label'] ?? '' );
		$label   = '' === $label && function_exists( 'mankai_get_session_type_label' ) ? (string) mankai_get_session_type_label( $key ) : $label;
		$types[] = array( 'color' => mankai_portal_galleries_list_session_type_color( (string) $key, $map ) )
			+ $toggle( '' !== $label ? $label : (string) $key, (int) ( $facets['types'][ $key ] ?? 0 ), 'type', (string) $key );
	}
	// The most-used types first: the menu shows three before "Show N more".
	usort(
		$types,
		static function ( $a, $b ) {
			$by_count = $b['count'] <=> $a['count'];
			return 0 !== $by_count ? $by_count : strnatcasecmp( $a['label'], $b['label'] );
		}
	);

	$sections = array(
		array(
			'label'   => __( 'Session type', 'mankai-crm' ),
			'total'   => $facets['type_total'],
			'dots'    => true,
			'options' => $types,
		),
		array(
			'label'   => __( 'Mode', 'mankai-crm' ),
			'total'   => $facets['mode_total'],
			'options' => array(
				$toggle( __( 'Proofing', 'mankai-crm' ), (int) ( $facets['modes']['soft_proof'] ?? 0 ), 'mode', 'soft_proof' ),
				$toggle( __( 'Finished photos only', 'mankai-crm' ), (int) ( $facets['modes']['standard'] ?? 0 ), 'mode', 'standard' ),
			),
		),
		array(
			'label'   => _x( 'Order', 'sort order', 'mankai-crm' ),
			'layout'  => 'pills',
			'options' => array(
				$order( __( 'Newest', 'mankai-crm' ), '' ),
				$order( __( 'Oldest', 'mankai-crm' ), 'oldest' ),
				$order( __( 'Name A–Z', 'mankai-crm' ), 'name' ),
			),
		),
	);
	$args     = array(
		'clear_url' => mankai_portal_galleries_list_url( $base, array( 'search' => (string) ( $state['search'] ?? '' ) ) ),
		'active'    => '' !== (string) ( $state['mode'] ?? '' ) || '' !== (string) ( $state['type'] ?? '' ) || '' !== (string) ( $state['sort'] ?? '' ),
		'region'    => 'galleries-filters',
	);
	return array( $sections, $args );
}

/**
 * Session-type labels and colours for the cards (one settings read).
 *
 * @return array<string,array{label:string,color:string}> Keyed by session type.
 */
function mankai_portal_galleries_list_session_type_map() {
	$map        = array();
	$color_opts = function_exists( 'mankai_portal_session_type_color_options' ) ? mankai_portal_session_type_color_options() : array();
	if ( ! function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		return $map;
	}
	$settings = mankai_portal_get_portal_foundation_settings();
	foreach ( (array) ( $settings['session_types'] ?? array() ) as $st ) {
		$st_key = sanitize_key( (string) ( $st['key'] ?? '' ) );
		if ( '' === $st_key ) {
			continue;
		}
		$raw_color = (string) ( $st['color'] ?? ( $st['color_code'] ?? '' ) );
		$color_key = function_exists( 'mankai_portal_sanitize_session_type_color' )
			? mankai_portal_sanitize_session_type_color( $raw_color )
			: sanitize_key( $raw_color );
		$hex       = '';
		if ( $color_key && ! empty( $color_opts[ $color_key ]['hex'] ) ) {
			$hex = (string) $color_opts[ $color_key ]['hex'];
		} elseif ( 0 === strpos( $raw_color, '#' ) ) {
			$hex = (string) sanitize_hex_color( $raw_color );
		}
		$map[ $st_key ] = array(
			'label' => sanitize_text_field( (string) ( $st['label'] ?? '' ) ),
			'color' => $hex,
		);
	}
	return $map;
}

/**
 * A session type's colour for its dot: the one set on the type, else the built-in colour for
 * its key (mankai_portal_session_type_color_hex()), else '' (a grey dot).
 *
 * @param string                                         $key    Session type key.
 * @param array<string,array{label:string,color:string}> $st_map From mankai_portal_galleries_list_session_type_map().
 * @return string Hex colour or ''.
 */
function mankai_portal_galleries_list_session_type_color( $key, array $st_map ) {
	$color = (string) ( $st_map[ $key ]['color'] ?? '' );
	if ( '' === $color && '' !== $key && function_exists( 'mankai_portal_session_type_color_hex' ) ) {
		$color = mankai_portal_session_type_color_hex( $key );
	}
	return $color;
}

/**
 * The card's cover: the gallery cover, else its first photo, at a size that fills a 4:3 card.
 *
 * @param array<string,mixed>            $g       Gallery record.
 * @param array<int,array<string,mixed>> $gimages Its photos.
 * @return string URL, or '' for the placeholder.
 */
function mankai_portal_galleries_list_cover_src( array $g, array $gimages ) {
	$gid        = (int) $g['ID'];
	$gcover_id  = (int) ( $g['gallery_cover_image'] ?? 0 );
	$gcover_src = '';
	if ( function_exists( 'mankai_portal_gallery_cover_blob_id' ) && empty( $g['gallery_cover_blob_id'] ) ) {
		$g['gallery_cover_blob_id'] = mankai_portal_gallery_cover_blob_id( $gid, $g );
	}
	if ( function_exists( 'mankai_portal_gallery_cover_image_url' ) ) {
		$gcover_src = (string) mankai_portal_gallery_cover_image_url( $gid, $g, 'fit', false, '', true );
	}
	if ( ! $gcover_id && ! empty( $gimages[0]['attachment_id'] ) ) {
		$gcover_id = (int) $gimages[0]['attachment_id'];
	}
	if ( '' === $gcover_src && ! $gcover_id && ! empty( $gimages[0]['blob_id'] ) && function_exists( 'mankai_portal_gallery_client_image_url' ) ) {
		$gcover_src = (string) mankai_portal_gallery_client_image_url(
			$gid,
			(int) ( $gimages[0]['attachment_id'] ?? 0 ),
			'fit',
			array(
				'user_id'      => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
				'window'       => true,
				'blob_id'      => (int) $gimages[0]['blob_id'],
				'is_delivered' => ( 'delivered' === (string) $g['gallery_status'] ),
				'public_token' => '',
			)
		);
	}
	if ( '' === $gcover_src && $gcover_id ) {
		$gcover_src = mankai_portal_galleries_list_attachment_cover( $gcover_id, (string) ( $gimages[0]['thumbnail_url'] ?? '' ) );
	}
	if ( '' === $gcover_src && ! empty( $gimages[0]['thumbnail_url'] ) ) {
		$gcover_src = (string) $gimages[0]['thumbnail_url'];
	}
	return mankai_portal_galleries_list_cover_width( $gcover_src, 640 );
}

/**
 * A fit-preview cover address at one of the fit widths; any other address as it is.
 *
 * @param string $src   Cover address.
 * @param int    $width One of MANKAI_GALLERY_FIT_WIDTHS.
 * @return string
 */
function mankai_portal_galleries_list_cover_width( $src, $width ) {
	return false === strpos( $src, 'cp_gallery_img=1' ) || false === strpos( $src, 'v=fit' ) ? $src : add_query_arg( 'w', (int) $width, $src );
}

/**
 * The card cover's srcset and sizes values. The grid has five columns, four to 1400 px, three to 1100,
 * two to 800, one to 520 (surfaces/galleries-list.css); a column's width here is the whole window over
 * the count, which is a little more than the card (never less), so a cover is never chosen too small.
 *
 * @param string $src Cover address as mankai_portal_galleries_list_cover_src() returns it.
 * @return array{srcset:string,sizes:string}|null Null for a cover that is not a fit address.
 */
function mankai_portal_galleries_list_cover_srcset( $src ) {
	if ( false === strpos( $src, 'cp_gallery_img=1' ) || false === strpos( $src, 'v=fit' ) ) {
		return null;
	}
	$parts = array();
	foreach ( MANKAI_GALLERY_FIT_WIDTHS as $width ) {
		$parts[] = esc_url_raw( mankai_portal_galleries_list_cover_width( $src, $width ) ) . ' ' . $width . 'w';
	}
	return array(
		'srcset' => implode( ', ', $parts ),
		'sizes'  => '(max-width: 520px) 100vw, (max-width: 800px) 50vw, (max-width: 1100px) 33.4vw, (max-width: 1400px) 25vw, 20vw',
	);
}

/**
 * The smallest size of a media-library cover that still fills a 1024×768 card, else its largest.
 *
 * @param int    $attachment_id Cover attachment.
 * @param string $thumb_url     The first photo's thumbnail, for the staff preview fallback.
 * @return string
 */
function mankai_portal_galleries_list_attachment_cover( $attachment_id, $thumb_url ) {
	$cover_picks = array();
	foreach ( array( 'medium_large', 'large', '1536x1536', '2048x2048', 'full' ) as $cover_size ) {
		$cover_try = wp_get_attachment_image_src( $attachment_id, $cover_size );
		if ( ! $cover_try || empty( $cover_try[0] ) ) {
			continue;
		}
		$cw = (int) $cover_try[1];
		$ch = (int) $cover_try[2];
		if ( $cw < 1 || $ch < 1 ) {
			continue;
		}
		$cover_picks[] = array(
			'url'    => (string) $cover_try[0],
			'area'   => $cw * $ch,
			'used_w' => min( $cw, (int) round( $ch * 4 / 3 ) ),
			'used_h' => min( $ch, (int) round( $cw * 3 / 4 ) ),
		);
	}
	usort( $cover_picks, static fn( $a, $b ) => $a['area'] <=> $b['area'] );
	foreach ( $cover_picks as $cover_pick ) {
		if ( $cover_pick['used_w'] >= 1024 && $cover_pick['used_h'] >= 768 ) {
			return $cover_pick['url'];
		}
	}
	if ( $cover_picks ) {
		return (string) $cover_picks[ count( $cover_picks ) - 1 ]['url'];
	}
	if ( function_exists( 'mankai_portal_gallery_staff_preview' ) ) {
		$preview = mankai_portal_gallery_staff_preview( $attachment_id, $thumb_url );
		return (string) ( $preview['src'] ?? '' );
	}
	return '';
}

/**
 * The card's session type: the session's type label and colour, else the session title, the
 * gallery title or "Standalone".
 *
 * @param array<string,mixed>                            $g        Gallery record.
 * @param array<string,array{label:string,color:string}> $st_map   From mankai_portal_galleries_list_session_type_map().
 * @param string                                         $gtitle   Gallery title.
 * @param string                                         $gdisplay Card heading (client name or title).
 * @return array{0:string,1:string} Label and colour.
 */
function mankai_portal_galleries_list_session_type( array $g, array $st_map, $gtitle, $gdisplay ) {
	$gsession_id  = (int) $g['session_id'];
	$gstype_label = '';
	$gstype_color = '';
	if ( $gsession_id ) {
		$stype_key = sanitize_key( (string) get_post_meta( $gsession_id, 'mankai_session_type', true ) );
		if ( $stype_key && isset( $st_map[ $stype_key ] ) ) {
			$gstype_label = (string) $st_map[ $stype_key ]['label'];
			if ( '' === $gstype_label && function_exists( 'mankai_get_session_type_label' ) ) {
				$gstype_label = (string) mankai_get_session_type_label( $stype_key );
			}
		} elseif ( $stype_key && function_exists( 'mankai_get_session_type_label' ) ) {
			$gstype_label = (string) mankai_get_session_type_label( $stype_key );
		}
		$gstype_color = $stype_key ? mankai_portal_galleries_list_session_type_color( $stype_key, $st_map ) : '';
		if ( '' === $gstype_label ) {
			$gstype_label = (string) get_the_title( $gsession_id );
		}
	}
	if ( '' === $gstype_label && $gdisplay !== $gtitle ) {
		$gstype_label = $gtitle;
	}
	if ( '' === $gstype_label ) {
		$gstype_label = __( 'Standalone', 'mankai-crm' );
	}
	return array( $gstype_label, $gstype_color );
}

/**
 * Everything one card shows.
 *
 * @param array<string,mixed>                            $item   From mankai_portal_galleries_list_with_stages().
 * @param array<string,array{label:string,color:string}> $st_map From mankai_portal_galleries_list_session_type_map().
 * @return array<string,mixed>
 */
function mankai_portal_galleries_list_card_row( array $item, array $st_map ) {
	$g        = $item['gallery'];
	$gid      = (int) $g['ID'];
	$gtitle   = $g['post_title'] ? (string) $g['post_title'] : sprintf( /* translators: %d: gallery ID */ __( 'Gallery #%d', 'mankai-crm' ), $gid );
	$gdisplay = mankai_portal_galleries_list_display_name( $g );

	list( $gstype_label, $gstype_color ) = mankai_portal_galleries_list_session_type( $g, $st_map, $gtitle, $gdisplay );

	return array(
		'gid'          => $gid,
		'gtitle'       => $gtitle,
		'gdisplay'     => $gdisplay,
		'gstatus'      => (string) $g['gallery_status'],
		'gstage'       => $item['stage'],
		'gimg_count'   => count( $item['images'] ),
		'gimg_text'    => mankai_gallery_media_count_text( $item['images'] ), // "8 photos and 4 videos"; hidden videos (no video add-on) aren't counted.
		'gcover_src'   => mankai_portal_galleries_list_cover_src( $g, $item['images'] ),
		'gstype_label' => $gstype_label,
		'gstype_color' => $gstype_color,
		'gprimary_url' => mankai_admin_portal_url( 'galleries', array( 'cp_edit_gallery' => $gid ) ),
	);
}

/**
 * A card link's accessible name: the gallery, then where it is.
 *
 * @param array<string,mixed> $r From mankai_portal_galleries_list_card_row().
 * @return string
 */
function mankai_portal_galleries_list_card_label( array $r ) {
	/* translators: 1: gallery or client name, 2: where the gallery is, like "Priya has picked 2 of 20 and hasn't sent them yet." */
	return sprintf( __( 'Open gallery: %1$s. %2$s', 'mankai-crm' ), $r['gtitle'], $r['gstage']['next'] );
}

