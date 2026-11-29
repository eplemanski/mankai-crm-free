<?php
/**
 * Client gallery page: the request, the access checks and the values mankai_portal_render_unified_gallery_page()
 * (unified-gallery.php) reads, gathered in the order the page always read them. The markup is in
 * unified-gallery-sections.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything the client gallery page reads before it prints: the request, then the gate (status, expiry,
 * password), then the photos, flags, extra-photo prices, picks, print shop, layout and hero values.
 *
 * @param array<string,mixed> $req  mankai_portal_ug_resolve_request().
 * @param array<string,mixed> $gate mankai_portal_ug_gate().
 * @return array<string,mixed> The page's values, keyed by the names the page gives them.
 */
function mankai_portal_ug_page_data( array $req, array $gate ) {
	$page  = $req + $gate;
	$page += mankai_portal_ug_page_images( $page );
	$page += mankai_portal_ug_page_flags( $page );
	$page += mankai_portal_ug_page_upsell( $page );
	$page += mankai_portal_ug_page_picks( $page );
	$page += mankai_portal_ug_page_print( $page );
	$page += mankai_portal_ug_page_layout( $page );
	$page += mankai_portal_ug_page_hero( $page );
	return $page;
}

/**
 * Who is asking for which gallery: the share-link token, the signed-in user, the gallery record, and
 * the checks that this visitor may see it at all.
 *
 * @return array<string,mixed> The request ('gallery', 'gallery_id', 'public_token', 'is_public_access',
 *                             'user_id', 'is_staff_preview'), or array( 'end' => value ) when the page
 *                             ends here with that value.
 */
function mankai_portal_ug_resolve_request() {
	$public_token     = mankai_request_get_text( 'cp_gallery_token' );
	$is_public_access = false;

	if ( $public_token && function_exists( 'mankai_portal_gallery_find_by_token' ) ) {
		$token_gallery_id = mankai_portal_gallery_find_by_token( $public_token );
		if ( $token_gallery_id ) {
			$gallery_id       = $token_gallery_id;
			$is_public_access = true;
		}
	}

	if ( ! $is_public_access && ! is_user_logged_in() ) {
		return array( 'end' => '' );
	}

	$user_id          = is_user_logged_in() ? get_current_user_id() : 0;
	$is_staff_preview = function_exists( 'mankai_portal_gallery_user_is_staff' ) && mankai_portal_gallery_user_is_staff( $user_id );

	if ( ! isset( $gallery_id ) ) {
		$gallery_id = mankai_request_get_int( 'gallery_id' );
	}

	if ( ! $gallery_id ) {
		return array( 'end' => '<div class="cp-card"><p class="cp-muted">' . esc_html__( 'No gallery was specified. Open a gallery from your list or use the link your photographer sent you.', 'mankai-crm' ) . '</p></div>' );
	}

	if ( ! function_exists( 'mankai_portal_get_gallery' ) ) {
		return array( 'end' => '<div class="cp-card"><p class="cp-muted">' . esc_html__( 'The gallery system is unavailable right now. Please try again later.', 'mankai-crm' ) . '</p></div>' );
	}

	$gallery = mankai_portal_get_gallery( $gallery_id );
	if ( empty( $gallery ) ) {
		return array( 'end' => '<div class="cp-card"><p class="cp-muted">' . esc_html__( 'We couldn’t find this gallery. It may have been removed or the link may be incorrect.', 'mankai-crm' ) . '</p></div>' );
	}

	// Its own client, or staff: the same rule decides which galleries the client's pages list (client-galleries.php).
	if ( ! $is_public_access && ! mankai_portal_gallery_user_can_act_as_client( $gallery, $user_id ) ) {
		return array( 'end' => '<div class="cp-card"><p class="cp-muted">' . esc_html__( 'You don’t have access to this gallery.', 'mankai-crm' ) . '</p></div>' );
	}

	return array(
		'gallery'          => $gallery,
		'gallery_id'       => $gallery_id,
		'public_token'     => $public_token,
		'is_public_access' => $is_public_access,
		'user_id'          => $user_id,
		'is_staff_preview' => $is_staff_preview,
	);
}

/**
 * What stands between this visitor and the photos: a gallery that is not published or delivered, one
 * that has closed, one behind a password, one whose protected previews cannot be made.
 *
 * @param array<string,mixed> $req mankai_portal_ug_resolve_request().
 * @return array<string,mixed> The gallery's 'status' and 'expired' state, or array( 'end' => value ) when
 *                             the page ends here with that value (a redirect ends the request).
 */
function mankai_portal_ug_gate( array $req ) {
	$gallery          = $req['gallery'];
	$gallery_id       = $req['gallery_id'];
	$public_token     = $req['public_token'];
	$is_public_access = $req['is_public_access'];
	$is_staff_preview = $req['is_staff_preview'];

	$status = (string) ( $gallery['gallery_status'] ?? 'draft' );
	if ( ! in_array( $status, array( 'published', 'delivered' ), true ) && ! current_user_can( 'manage_options' ) ) {
		if ( 'archived' === $status ) {
			$arc_session = (int) ( $gallery['session_id'] ?? 0 );
			if ( $arc_session && function_exists( 'mankai_portal_get_gallery_for_session' ) ) {
				$del_gal = mankai_portal_get_gallery_for_session( $arc_session );
				if ( ! empty( $del_gal['ID'] ) && 'delivered' === ( $del_gal['gallery_status'] ?? '' ) ) {
					$del_url = function_exists( 'mankai_portal_get_view_gallery_url' ) ? mankai_portal_get_view_gallery_url( (int) $del_gal['ID'] ) : '';
					if ( $del_url && ! headers_sent() ) {
						wp_safe_redirect( $del_url );
						exit;
					}
				}
			}
			return array( 'end' => '<div class="cp-card"><p class="cp-muted">' . esc_html__( 'This gallery is archived. Your delivered gallery will be available soon.', 'mankai-crm' ) . '</p></div>' );
		}
		return array( 'end' => '<div class="cp-card"><p class="cp-muted">' . esc_html__( 'This gallery is not available.', 'mankai-crm' ) . '</p></div>' );
	}

	$expired = mankai_portal_gallery_viewer_expiry_state( $gallery ); // Empty while the gallery is open or the viewer is staff, else the studio's expired mode: see galleries/expiry.php.
	if ( 'closed' === $expired ) {
		return array( 'end' => mankai_portal_gallery_closed_page( $gallery, $is_public_access ) );
	}

	$stored_pw = trim( (string) ( $gallery['gallery_password'] ?? '' ) );
	$locked    = $stored_pw && ! current_user_can( 'manage_options' ) && ( ! function_exists( 'mankai_portal_gallery_is_unlocked' ) || ! mankai_portal_gallery_is_unlocked( $gallery_id, $stored_pw ) );
	$no_photos = $locked ? '' : mankai_portal_gallery_no_photos_card( $gallery, $is_staff_preview ); // Watermark on, its image unusable: no preview may go out, so the page says so instead of showing empty frames (gallery-page-parts.php).
	if ( $locked || '' !== $no_photos ) {
		return array( 'end' => $locked ? mankai_portal_render_gallery_password_prompt( $gallery_id, $gallery, $is_public_access ? $public_token : '' ) : $no_photos );
	}

	return array(
		'status'  => $status,
		'expired' => $expired,
	);
}

/**
 * The photos the client sees, after the view is recorded for the studio's activity log.
 *
 * @param array<string,mixed> $page Page values so far (request and gate).
 * @return array<string,mixed> 'images'.
 */
function mankai_portal_ug_page_images( array $page ) {
	$gallery          = $page['gallery'];
	$gallery_id       = $page['gallery_id'];
	$public_token     = $page['public_token'];
	$is_public_access = $page['is_public_access'];
	$user_id          = $page['user_id'];

	function_exists( 'mankai_portal_gallery_record_view' ) && mankai_portal_gallery_record_view( $gallery_id, $user_id ); // The client's first look, for the studio's activity log: never staff, never a share link visitor (galleries/views.php).
	$images = mankai_gallery_visible_rows( mankai_gallery_client_rows( $gallery_id, $gallery ) ); // What the client sees: frozen from picks in until delivery (galleries/client-view.php); videos only while the video module shows them.
	if ( function_exists( 'mankai_portal_gallery_images_for_client_ui' ) ) {
		$images = mankai_portal_gallery_images_for_client_ui( $images, $gallery_id, $gallery, $is_public_access, $is_public_access ? $public_token : '' );
	}

	return array( 'images' => $images );
}

/**
 * What this visitor may do on the page: view only, pick, see protected photos, order prints, download.
 *
 * @param array<string,mixed> $page Page values so far.
 * @return array<string,mixed> 'is_view_only', 'selection_on', 'protect', 'print_on', 'title', 'is_delivered'
 *                             and 'allow_downloads'.
 */
function mankai_portal_ug_page_flags( array $page ) {
	$gallery          = $page['gallery'];
	$status           = $page['status'];
	$expired          = $page['expired'];
	$is_public_access = $page['is_public_access'];

	$is_view_only = $is_public_access || '' !== $expired; // Past its date in view-only mode: look, but no downloads, picks or prints.
	// Hearts, notes and Submit belong to the picking phase: a delivered gallery is past it,
	// whatever its settings say. Public link visitors never pick.
	$selection_on    = ! $is_view_only && function_exists( 'mankai_portal_gallery_in_picking_phase' ) && mankai_portal_gallery_in_picking_phase( $gallery );
	$protect         = mankai_portal_gallery_protection_for_viewer( $gallery ); // on, staff (never blocked) or '' (gallery-protection.php).
	$print_on        = $is_view_only ? false : (bool) ( $gallery['print_ordering_enabled'] ?? false );
	$title           = $gallery['post_title'] ? $gallery['post_title'] : __( 'Gallery', 'mankai-crm' );
	$is_delivered    = ( 'delivered' === $status );
	$allow_downloads = ( $is_delivered && ! $is_view_only );

	if ( ! $is_delivered ) {
		$print_on = false;
	}
	// The print module off, or no payment processor to pay with: no print shop (galleries/image-proxy.php).
	if ( function_exists( 'mankai_portal_print_shop_open_to_clients' ) && ! mankai_portal_print_shop_open_to_clients() ) {
		$print_on = false;
	}

	return array(
		'is_view_only'    => $is_view_only,
		'selection_on'    => $selection_on,
		'protect'         => $protect,
		'print_on'        => $print_on,
		'title'           => $title,
		'is_delivered'    => $is_delivered,
		'allow_downloads' => $allow_downloads,
	);
}

/**
 * The session the gallery belongs to and its extra-photo terms: photos included, price per extra photo,
 * the cap mode and limit, and the currency.
 *
 * @param array<string,mixed> $page Page values so far.
 * @return array<string,mixed> 'session_id', 'session_title', 'included_images', 'upsell_cfg', 'extra_rate',
 *                             'extras_cap_mode', 'extras_max' and 'currency_code'.
 */
function mankai_portal_ug_page_upsell( array $page ) {
	$gallery    = $page['gallery'];
	$gallery_id = $page['gallery_id'];

	$session_id    = (int) ( $gallery['session_id'] ?? 0 );
	$session_title = $session_id ? get_the_title( $session_id ) : '';

	$included_images = function_exists( 'mankai_portal_resolve_included_images_for_gallery' )
		? mankai_portal_resolve_included_images_for_gallery( $gallery )
		: 0;
	$upsell_cfg      = function_exists( 'mankai_portal_get_upsell_config' )
		? mankai_portal_get_upsell_config( $session_id, $gallery_id )
		: array(
			'per_photo_rate'        => 0,
			'whole_gallery_enabled' => 0,
			'whole_gallery_price'   => 0,
			'extras_cap_mode'       => 'off',
		);
	$extra_rate      = (float) ( $upsell_cfg['per_photo_rate'] ?? 0 );
	$extras_cap_mode = isset( $upsell_cfg['extras_cap_mode'] ) ? sanitize_key( (string) $upsell_cfg['extras_cap_mode'] ) : 'off';
	if ( ! in_array( $extras_cap_mode, array( 'off', 'hard', 'warn' ), true ) ) {
		$extras_cap_mode = 'off';
	}
	$extras_max    = ( $included_images > 0 && function_exists( 'mankai_portal_get_selection_extras_max_count' ) )
		? mankai_portal_get_selection_extras_max_count( $included_images )
		: 0;
	$currency_code = $session_id ? mankai_portal_get_currency( $session_id ) : mankai_portal_get_default_currency();
	if ( function_exists( 'mankai_portal_gateway_paypal_currency_code' ) ) {
		$currency_code = mankai_portal_gateway_paypal_currency_code( $currency_code );
	}

	return array(
		'session_id'      => $session_id,
		'session_title'   => $session_title,
		'included_images' => $included_images,
		'upsell_cfg'      => $upsell_cfg,
		'extra_rate'      => $extra_rate,
		'extras_cap_mode' => $extras_cap_mode,
		'extras_max'      => $extras_max,
		'currency_code'   => $currency_code,
	);
}

/**
 * The client's picks: how many photos, how many are picked and sent, whether the picks are submitted or
 * locked, and the whole-gallery offer while they are still picking.
 *
 * @param array<string,mixed> $page Page values so far.
 * @return array<string,mixed> 'total_count', 'selections_submitted', 'selections_locked', 'selected_count'
 *                             and 'whole'.
 */
function mankai_portal_ug_page_picks( array $page ) {
	$gallery_id      = $page['gallery_id'];
	$images          = $page['images'];
	$selection_on    = $page['selection_on'];
	$upsell_cfg      = $page['upsell_cfg'];
	$included_images = $page['included_images'];

	$selected_images      = array_filter(
		$images,
		function ( $img ) {
			return ! empty( $img['client_selected'] );
		}
	);
	$total_count          = mankai_portal_gallery_photo_count( $images ); // Photos: videos aren't picked or sold (client-picks.php).
	$selections_submitted = (bool) get_post_meta( $gallery_id, 'mankai_selections_submitted', true );

	// Submitted with nothing owed locks the picks (and heals galleries that free extras left open).
	$selections_locked = function_exists( 'mankai_portal_gallery_lock_selections_if_settled' ) ? mankai_portal_gallery_lock_selections_if_settled( $gallery_id ) : (bool) get_post_meta( $gallery_id, 'mankai_selections_locked', true );
	$selected_count    = mankai_portal_gallery_picks_sent( $gallery_id, count( $selected_images ) ); // Once sent, the number sent, whatever proofs staff have removed since (galleries/pick-record.php).
	// The whole gallery at one price, while the client is still picking (gallery-upsell.php).
	$whole = $selection_on && ! $selections_locked && ! $selections_submitted ? mankai_portal_gallery_whole_offer( $upsell_cfg, $included_images, $total_count ) : array();

	return array(
		'total_count'          => $total_count,
		'selections_submitted' => $selections_submitted,
		'selections_locked'    => $selections_locked,
		'selected_count'       => $selected_count,
		'whole'                => $whole,
	);
}

/**
 * The print shop's catalog for the page, and whether any shop is offered at all.
 *
 * @param array<string,mixed> $page Page values so far.
 * @return array<string,mixed> 'print_catalog' and 'print_has_offered'.
 */
function mankai_portal_ug_page_print( array $page ) {
	$print_on = $page['print_on'];

	$print_catalog     = array();
	$print_has_offered = function_exists( 'mankai_portal_print_offered_shops' ) && count( mankai_portal_print_offered_shops() ) > 0;
	if ( $print_on && function_exists( 'mankai_portal_print_shops_for_frontend' ) ) {
		$print_catalog = mankai_portal_print_shops_for_frontend();
	}

	return array(
		'print_catalog'     => $print_catalog,
		'print_has_offered' => $print_has_offered,
	);
}

/**
 * The photos with their pixel sizes, and whether the print button shows.
 *
 * @param array<string,mixed> $page Page values so far.
 * @return array<string,mixed> 'images_with_dims' and 'print_btn'.
 */
function mankai_portal_ug_page_layout( array $page ) {
	$images_with_dims = mankai_portal_ug_images_with_dims( $page['images'] );

	return array(
		'images_with_dims' => $images_with_dims,
		'print_btn'        => ! empty( $images_with_dims ) && $page['print_on'] && $page['print_has_offered'], // An empty gallery has nothing to print.
	);
}

/**
 * Each photo with its width and height ('_w', '_h'): the media library's size, else the image row's,
 * else the blob record's.
 *
 * @param array<int,array<string,mixed>> $images Photo rows.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_ug_images_with_dims( array $images ) {
	// Collect image dimensions for layout and aspect ratio checks.
	$blob_ids_for_dims = array();
	foreach ( $images as $img ) {
		if ( empty( $img ) ) {
			continue;
		}
		$blob_id = (int) ( $img['blob_id'] ?? 0 );
		if ( $blob_id > 0 ) {
			$blob_ids_for_dims[] = $blob_id;
		}
	}
	$blob_dims_map = ( $blob_ids_for_dims && function_exists( 'mankai_gallery_blob_dimensions_map' ) )
		? mankai_gallery_blob_dimensions_map( $blob_ids_for_dims )
		: array();

	$images_with_dims = array();
	foreach ( $images as $img ) {
		if ( empty( $img ) ) {
			continue;
		}
		$att_id  = (int) ( $img['attachment_id'] ?? 0 );
		$meta    = $att_id ? wp_get_attachment_metadata( $att_id ) : array();
		$img_w   = (int) ( $meta['width'] ?? $img['width'] ?? 0 );
		$img_h   = (int) ( $meta['height'] ?? $img['height'] ?? 0 );
		$blob_id = (int) ( $img['blob_id'] ?? 0 );
		if ( ( $img_w < 1 || $img_h < 1 ) && $blob_id && isset( $blob_dims_map[ $blob_id ] ) ) {
			$img_w = $img_w > 0 ? $img_w : (int) ( $blob_dims_map[ $blob_id ]['width'] ?? 0 );
			$img_h = $img_h > 0 ? $img_h : (int) ( $blob_dims_map[ $blob_id ]['height'] ?? 0 );
		}
		$img['_w']          = $img_w;
		$img['_h']          = $img_h;
		$images_with_dims[] = $img;
	}

	return $images_with_dims;
}

/**
 * The hero cover, the studio's logo and brand name, the share link, the Download all links and the
 * client's latest print order from this gallery ('' when they have none: the button stays hidden).
 *
 * @param array<string,mixed> $page Page values so far.
 * @return array<string,mixed> 'hero_bg', 'hero_logo', 'hero_brand', 'share_link', 'zip_links' and
 *                             'print_track_url'.
 */
function mankai_portal_ug_page_hero( array $page ) {
	$gallery_id   = $page['gallery_id'];
	$images       = $page['images'];
	$is_delivered = $page['is_delivered'];
	$is_view_only = $page['is_view_only'];

	// Hero cover, branding, share link, ZIP (full-bleed layout).
	$hero_bg     = mankai_portal_ug_hero_cover_url( $page );
	$pf_settings = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$hero_logo   = function_exists( 'mankai_portal_get_client_logo_url' ) ? mankai_portal_get_client_logo_url( 'light' ) : '';
	$shell_pf    = is_array( $pf_settings['shell'] ?? null ) ? $pf_settings['shell'] : array();
	$hero_brand  = function_exists( 'mankai_portal_get_resolved_shell_brand_text' )
		? mankai_portal_get_resolved_shell_brand_text( $shell_pf )
		: sanitize_text_field( (string) ( $pf_settings['shell']['brand_text'] ?? get_bloginfo( 'name' ) ) );
	$share_link  = mankai_portal_ug_share_link( $page );
	// Download all: the photos (never videos) in one ZIP, or in parts past 2 GB (gallery-zip-download.php).
	$zip_links       = ( $is_delivered && ! $is_view_only ) ? mankai_portal_gallery_zip_links( $gallery_id, $images ) : array();
	$print_order     = function_exists( 'mankai_portal_prints_latest_order_for_gallery' ) ? mankai_portal_prints_latest_order_for_gallery( (int) $page['user_id'], (int) $gallery_id ) : 0;
	$print_track_url = $print_order && function_exists( 'mankai_portal_get_print_order_url' ) ? mankai_portal_get_print_order_url( $print_order ) : '';

	return array(
		'hero_bg'         => $hero_bg,
		'hero_logo'       => $hero_logo,
		'hero_brand'      => $hero_brand,
		'share_link'      => $share_link,
		'zip_links'       => $zip_links,
		'print_track_url' => $print_track_url,
	);
}

/**
 * The address of the hero's background picture: the gallery's cover, else its first photo.
 *
 * @param array<string,mixed> $page Page values so far.
 * @return string
 */
function mankai_portal_ug_hero_cover_url( array $page ) {
	$gallery          = $page['gallery'];
	$gallery_id       = $page['gallery_id'];
	$public_token     = $page['public_token'];
	$is_public_access = $page['is_public_access'];
	$images_with_dims = $page['images_with_dims'];

	$hero_bg = '';
	if ( function_exists( 'mankai_portal_gallery_cover_image_url' ) ) {
		$hero_bg = mankai_portal_gallery_cover_image_url( $gallery_id, $gallery, 'view', $is_public_access, $is_public_access ? $public_token : '' );
	} else {
		$cover_id = (int) ( $gallery['gallery_cover_image'] ?? 0 );
		if ( $cover_id && function_exists( 'mankai_portal_gallery_client_image_url' ) && function_exists( 'mankai_portal_gallery_build_image_context' ) ) {
			$hero_ctx = mankai_portal_gallery_build_image_context( $gallery_id, $gallery, $is_public_access, $is_public_access ? $public_token : '' );
			$hero_bg  = mankai_portal_gallery_client_image_url( $gallery_id, $cover_id, 'view', $hero_ctx );
		} elseif ( $cover_id && function_exists( 'mankai_private_media_delivery_url' ) ) {
			$hero_bg = mankai_private_media_delivery_url( $cover_id );
		}
	}
	if ( '' === $hero_bg && ! empty( $images_with_dims[0] ) && function_exists( 'mankai_portal_gallery_client_display_urls' ) ) {
		$hero_urls = mankai_portal_gallery_client_display_urls( $images_with_dims[0] );
		$hero_bg   = (string) ( $hero_urls['view'] ?? '' );
	} elseif ( '' === $hero_bg && ! empty( $images_with_dims[0]['original_url'] ?? '' ) ) {
		$hero_bg = (string) $images_with_dims[0]['original_url'];
	}

	return $hero_bg;
}

/**
 * The link the Share button copies: the gallery's public address, else this visit's own share link.
 *
 * @param array<string,mixed> $page Page values so far.
 * @return string '' when the gallery has no public link.
 */
function mankai_portal_ug_share_link( array $page ) {
	$gallery_id       = $page['gallery_id'];
	$public_token     = $page['public_token'];
	$is_public_access = $page['is_public_access'];

	$share_link = '';
	$pub_tok    = (string) get_post_meta( $gallery_id, 'mankai_gallery_public_token', true );
	if ( '' !== $pub_tok && function_exists( 'mankai_portal_gallery_get_public_url' ) ) {
		$share_link = (string) mankai_portal_gallery_get_public_url( $gallery_id );
	} elseif ( $is_public_access && ! empty( $public_token ) && function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$share_link = add_query_arg(
			array(
				'gallery_id'       => absint( $gallery_id ),
				'cp_gallery_token' => sanitize_text_field( (string) $public_token ),
			),
			mankai_portal_get_portal_route_url( 'gallery_view' )
		);
	}

	return $share_link;
}
