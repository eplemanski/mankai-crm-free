<?php
/**
 * Client gallery page: the pieces mankai_portal_render_unified_gallery_page() (unified-gallery.php) prints, top to
 * bottom: the print-order toast, the hero, the command bar with its picks row, the photo grid, the overlays,
 * the scripts and the portal wrap. The values come from unified-gallery-data.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The toast shown once after a print order is placed: "Your print order for $X was placed!".
 *
 * @return string HTML, '' when there is no order to confirm.
 */
function mankai_portal_ug_print_confirm_html() {
	$html          = '';
	$print_confirm = function_exists( 'mankai_portal_get_print_order_confirmation' ) ? mankai_portal_get_print_order_confirmation() : null;
	if ( $print_confirm ) {
		// Plain money: the bar escapes its text, so mankai_portal_format_money()'s markup showed as tags.
		$conf_amount = isset( $print_confirm['amount'] ) ? mankai_portal_format_money_plain( (float) $print_confirm['amount'], $print_confirm['currency'] ?? mankai_portal_get_default_currency() ) : '';
		$html       .= '<div class="cp-ug-toast-bar cp-ug-toast-bar--ok">';
		$html       .= '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>';
		if ( $conf_amount ) {
			$html .= esc_html(
				sprintf(
					/* translators: %s: formatted order total */
					__( 'Your print order for %s was placed!', 'mankai-crm' ),
					$conf_amount
				)
			);
		} else {
			$html .= esc_html__( 'Your print order was placed!', 'mankai-crm' );
		}
		$html .= '</div>';
	}

	return $html;
}

/**
 * The page's opening: the page root and the hero with the studio's logo and name, the gallery's title
 * and the Open gallery button.
 *
 * @param array<string,mixed> $page mankai_portal_ug_page_data().
 * @return string HTML.
 */
function mankai_portal_ug_hero_html( array $page ) {
	$hero_bg          = $page['hero_bg'];
	$hero_logo        = $page['hero_logo'];
	$hero_brand       = $page['hero_brand'];
	$protect          = $page['protect'];
	$title            = $page['title'];
	$is_public_access = $page['is_public_access'];

	// ── Hero + command bar (Pixieset-style) ───────────────────
	$hero_bg_style = $hero_bg ? 'background-image:url(' . esc_url( $hero_bg ) . ')' : '';
	$is_pwa        = ( ! $is_public_access && mankai_portal_ug_is_pwa_surface() );

	// No watermark is drawn by the page: a watermarked photo arrives with the mark in the file itself (galleries/watermark-serve.php).
	$html  = '<div class="cp-ug-page' . ( $is_pwa ? ' cp-ug-page--pwa' : '' ) . ( 'on' === $protect ? ' cp-ug-page--protected' : '' ) . '" id="cp-ug-page-root">';
	$html .= '<section class="cp-ug-hero"' . mankai_portal_gallery_protect_attr( $protect ) . ( $hero_bg_style ? ' style="' . $hero_bg_style . '"' : '' ) . '>';
	$html .= '<div class="cp-ug-hero__overlay" aria-hidden="true"></div>';
	$html .= '<div class="cp-ug-hero__content">';
	if ( $hero_logo ) {
		$html .= '<img class="cp-ug-hero__logo" src="' . esc_url( $hero_logo ) . '" alt="" />';
	}
	if ( $hero_brand ) {
		$html .= '<p class="cp-ug-hero__brand">' . esc_html( $hero_brand ) . '</p>';
	}
	if ( $is_pwa ) {
		$html .= '<p class="cp-ug-pwa-label">' . esc_html__( 'Gallery', 'mankai-crm' ) . '</p>';
	}
	$html .= '<h1 class="cp-ug-hero__title">' . esc_html( $title ) . '</h1>';
	$html .= '<button type="button" class="cp-ug-hero__open" id="cp-ug-hero-open">';
	$html .= '<span>' . esc_html__( 'Open gallery', 'mankai-crm' ) . '</span>';
	$html .= '<svg class="cp-ug-hero__open-arrow" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
	$html .= '</button>';
	$html .= '</div></section>';

	return $html;
}

/**
 * The command bar: the session's name and closing date, Share, Download all, Track print orders and the
 * cart button, then, while the client is picking, the picks row.
 *
 * @param array<string,mixed> $page mankai_portal_ug_page_data().
 * @return string HTML.
 */
function mankai_portal_ug_cmdbar_html( array $page ) {
	$html = mankai_portal_ug_cmdbar_main_html( $page );

	// Selection row (inside command bar).
	if ( $page['selection_on'] ) {
		$html .= mankai_portal_ug_selection_row_html( $page );
	}

	$html .= '</div>'; // .cp-ug-cmdbar

	return $html;
}

/**
 * The command bar's top row: the session's name and closing date on the left, the buttons on the right.
 *
 * @param array<string,mixed> $page mankai_portal_ug_page_data().
 * @return string HTML, with the command bar still open.
 */
function mankai_portal_ug_cmdbar_main_html( array $page ) {
	$gallery         = $page['gallery'];
	$images          = $page['images'];
	$title           = $page['title'];
	$session_title   = $page['session_title'];
	$share_link      = $page['share_link'];
	$zip_links       = $page['zip_links'];
	$print_track_url = $page['print_track_url'];
	$print_on        = $page['print_on'];
	$is_delivered    = $page['is_delivered'];
	$is_view_only    = $page['is_view_only'];

	$cmd_session    = $session_title ? $session_title : $title;
	$html           = '<div class="cp-ug-cmdbar" id="cp-ug-gallery-main">';
	$html          .= '<div class="cp-ug-cmdbar__row cp-ug-cmdbar__row--main">';
	$html          .= '<div class="cp-ug-cmdbar__left">';
	$session_kicker = ( ! function_exists( 'mankai_portal_module_enabled' ) || mankai_portal_module_enabled( 'sessions' ) )
		? __( 'Sessions', 'mankai-crm' )
		: __( 'Session', 'mankai-crm' );
	$html          .= '<div class="cp-ug-cmdbar__session"><span class="cp-ug-cmdbar__session-label">' . esc_html( $session_kicker ) . '</span> ';
	$html          .= '<span class="cp-ug-cmdbar__session-name">' . esc_html( $cmd_session ) . '</span></div>' . mankai_portal_gallery_until_pill( $gallery );
	$html          .= '</div>';
	$html          .= '<div class="cp-ug-cmdbar__right">';
	if ( $share_link ) {
		$html .= '<button type="button" class="cp-ug-cmdbar__btn cp-ug-cmdbar__share" data-share-url="' . esc_attr( $share_link ) . '">';
		$html .= '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>';
		$html .= '<span class="cp-ug-cmdbar__label">' . esc_html_x( 'Share', 'button: share a link', 'mankai-crm' ) . '</span></button>';
	}
	$html .= mankai_portal_gallery_zip_button_html( $zip_links, count( mankai_gallery_photo_rows( $images ) ) < count( $images ) ); // One button, or a menu of parts (gallery-page-parts.php); "photos" when there are videos too.
	if ( $print_track_url && ! $is_view_only ) { // The client's latest print order from this gallery (unified-gallery-data.php).
		$html .= '<a class="cp-ug-cmdbar__btn cp-ug-cmdbar__btn--track" href="' . esc_url( $print_track_url ) . '">';
		$html .= '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1" ry="1"/></svg>';
		$html .= '<span class="cp-ug-cmdbar__label">' . esc_html__( 'Track your print order', 'mankai-crm' ) . '</span></a>';
	}
	if ( $print_on && $is_delivered && ! $is_view_only ) {
		$html .= '<button type="button" class="cp-ug-cmdbar__btn cp-ug-cmdbar__cart" id="cp-ug-bar-cart" hidden>';
		$html .= '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>';
		$html .= '<span class="cp-ug-bar-cart-count" id="cp-ug-bar-cart-count">0</span></button>';
	}
	$html .= '</div></div>';

	return $html;
}

/**
 * The command bar's picks row: how many photos are picked (of how many included), the extra-photo cost,
 * the over-the-limit warning, the status of locked picks, and the Submit button.
 *
 * @param array<string,mixed> $page mankai_portal_ug_page_data().
 * @return string HTML.
 */
function mankai_portal_ug_selection_row_html( array $page ) {
	$gallery_id           = $page['gallery_id'];
	$included_images      = $page['included_images'];
	$selected_count       = $page['selected_count'];
	$extra_rate           = $page['extra_rate'];
	$extras_cap_mode      = $page['extras_cap_mode'];
	$extras_max           = $page['extras_max'];
	$currency_code        = $page['currency_code'];
	$selections_locked    = $page['selections_locked'];
	$selections_submitted = $page['selections_submitted'];
	$whole                = $page['whole'];

	$html            = '';
	$extras_count    = ( $included_images > 0 && $selected_count > $included_images ) ? $selected_count - $included_images : 0;
	$extras_cost     = $extras_count * $extra_rate;
	$extras_cost_fmt = $extra_rate > 0 ? mankai_portal_format_money( $extras_cost, $currency_code ) : '';
	$rate_fmt        = $extra_rate > 0 ? mankai_portal_format_money( $extra_rate, $currency_code ) : '';

	list( $status_title, $status_msg ) = $selections_locked ? mankai_portal_gallery_locked_status( $gallery_id, $selected_count ) : array( '', '' );

	$sel_bar_classes = 'cp-gv-sel-bar' . ( $status_title ? ' cp-gv-sel-bar--has-status' : '' );
	$html           .= '<div class="cp-ug-cmdbar__row cp-ug-cmdbar__row--sel"><div class="' . esc_attr( $sel_bar_classes ) . '" id="cp-gv-sel-bar">';
	$html           .= '<div class="cp-gv-sel-bar__left">';
	$html           .= '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z"/></svg>';
	$count_html      = '<span class="cp-gv-sel-bar__num" id="cp-gv-sel-count">' . esc_html( (string) $selected_count ) . '</span>';
	$html           .= '<span class="cp-gv-sel-bar__count"><span class="cp-gv-sel-bar__label">';
	if ( $included_images > 0 ) {
		/* translators: 1: how many photos are picked (a number that changes as the client picks), 2: how many photos the package includes */
		$html .= sprintf( esc_html__( '%1$s of %2$s selected', 'mankai-crm' ), $count_html, esc_html( (string) $included_images ) );
	} else {
		/* translators: %s: how many photos are picked (a number that changes as the client picks) */
		$html .= sprintf( esc_html__( '%s selected', 'mankai-crm' ), $count_html );
	}
	$html .= '</span></span>';
	if ( $included_images > 0 && $extra_rate > 0 ) {
		$extras_hidden = $extras_count > 0 ? '' : ' hidden';
		$html         .= '<span class="cp-gv-sel-bar__extras" id="cp-gv-extras-notice"' . $extras_hidden . '>';
		$html         .= '<span id="cp-gv-extras-count">' . esc_html( (string) $extras_count ) . '</span> ' . esc_html__( 'extra', 'mankai-crm' ) . ' &middot; ' . wp_kses_post( $rate_fmt ) . esc_html__( '/photo', 'mankai-crm' ) . ' &middot; <strong id="cp-gv-extras-total">' . wp_kses_post( $extras_cost_fmt ) . '</strong>';
		$html         .= '</span>';
	}
	if ( 'warn' === $extras_cap_mode && $included_images > 0 && $extras_max > 0 ) {
		$over_cap_now = $extras_count > $extras_max;
		$cap_hidden   = $over_cap_now ? '' : ' hidden';
		$html        .= '<div class="cp-gv-sel-bar__cap-warn" id="cp-gv-extras-cap-warn"' . $cap_hidden . ' role="status">';
		$html        .= esc_html__( 'You are over the recommended extra-photo limit for your package.', 'mankai-crm' );
		$html        .= '</div>';
	}
	$html .= '</div>';
	if ( $status_title ) {
		$html .= '<div class="cp-gv-sel-bar__center">';
		$html .= '<span class="cp-gv-sel-bar__status-title">' . esc_html( $status_title ) . '</span>';
		$html .= '<span class="cp-gv-sel-bar__status-msg">' . esc_html( $status_msg ) . '</span>';
		$html .= '</div>';
	}
	$html .= '<div class="cp-gv-sel-bar__right">';
	if ( $selections_locked ) {
		$html .= '<span class="cp-gv-submitted-badge"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg> ' . esc_html__( 'Images chosen', 'mankai-crm' ) . '</span>';
	} elseif ( $selections_submitted ) {
		$html .= '<span class="cp-gv-submitted-badge"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg> ' . esc_html__( 'Selections submitted', 'mankai-crm' ) . '</span>';
	}
	if ( ! $selections_locked ) {
		// Extras are paid when the picks are sent, unless no payment processor is connected (billed later).
		$pay_now     = $extras_count > 0 && $extras_cost > 0 && ! ( function_exists( 'mankai_portal_gallery_extras_bill_later' ) && mankai_portal_gallery_extras_bill_later() );
		$_ug_gw      = function_exists( 'mankai_portal_get_active_gateway' ) ? mankai_portal_get_active_gateway() : 'paypal';
		$_ug_pay_cls = ( $pay_now && ! $selections_submitted )
			? ( 'stripe' === $_ug_gw ? ' cp-gv-submit-btn--stripe' : ' cp-gv-submit-btn--paypal' )
			: '';
		if ( $pay_now ) {
			$amt_plain     = wp_strip_all_tags( wp_kses_post( $extras_cost_fmt ) );
			$btn_label_php = esc_html__( 'Submit and pay', 'mankai-crm' ) . ' ' . esc_html( $amt_plain );
		} else {
			// One label for every gallery mode.
			$btn_label_php = esc_html__( 'Submit selections', 'mankai-crm' );
		}
		$html .= mankai_portal_gallery_whole_chip_html( $whole, $currency_code );
		$html .= '<button class="cp-gv-submit-btn' . esc_attr( $_ug_pay_cls ) . '" id="cp-gv-submit-btn" type="button">' . $btn_label_php . '</button>';
	}
	$html .= '</div>';
	$html .= '</div>';
	$html .= '</div>';

	return $html;
}

/**
 * The photo grid (or the "No images yet" note) inside its panel, and the close of the page root.
 *
 * @param array<string,mixed> $page mankai_portal_ug_page_data().
 * @return string HTML.
 */
function mankai_portal_ug_panel_html( array $page ) {
	$images_with_dims  = $page['images_with_dims'];
	$protect           = $page['protect'];
	$print_btn         = $page['print_btn'];
	$allow_downloads   = $page['allow_downloads'];
	$selection_on      = $page['selection_on'];
	$selections_locked = $page['selections_locked'];

	// Masonry-only layout (no grid / justified switcher).
	$layout = 'masonry';

	// ── Gallery panel ─────────────────────────────────────────
	$html = '<div class="cp-ug-panel is-active" id="cp-ug-panel-gallery">';

	// ── Image grid ───────────────────────────────────────────
	if ( empty( $images_with_dims ) ) {
		$html .= '<div class="cp-ug-empty">';
		$html .= '<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>';
		$html .= '<h3>' . esc_html__( 'No images yet', 'mankai-crm' ) . '</h3>';
		$html .= '<p>' . esc_html__( 'Images will appear here once your photographer uploads them.', 'mankai-crm' ) . '</p>';
		$html .= '</div>';
	} else {
		$layout_class = 'cp-ug-grid cp-ug-grid--' . esc_attr( $layout );
		$html        .= '<div class="' . $layout_class . '" id="cp-ug-grid" data-layout="' . esc_attr( $layout ) . '"' . mankai_portal_gallery_protect_attr( $protect ) . '>';

		foreach ( $images_with_dims as $index => $img ) { // One tile per photo; a video's comes from the video module (gallery-page-parts.php).
			$html .= mankai_portal_gallery_tile_html( (int) $index, $img, compact( 'protect', 'print_btn', 'allow_downloads', 'selection_on', 'selections_locked' ) );
		}

		$html .= '</div>';
	}

	$html .= '</div>'; // panel-gallery
	$html .= '</div>'; // .cp-ug-page

	return $html;
}

/**
 * The overlays: the photo viewer, the print shop and cart, the "send your picks" dialog.
 *
 * @param array<string,mixed> $page mankai_portal_ug_page_data().
 * @return string HTML.
 */
function mankai_portal_ug_overlays_html( array $page ) {
	$protect           = $page['protect'];
	$print_btn         = $page['print_btn'];
	$print_on          = $page['print_on'];
	$selection_on      = $page['selection_on'];
	$selections_locked = $page['selections_locked'];
	$whole             = $page['whole'];
	$currency_code     = $page['currency_code'];

	// Overlays: the photo viewer, the print shop and cart, the "send your picks" dialog.
	$html = mankai_portal_gallery_viewer_html(
		array(
			'selection_on' => $selection_on,
			'locked'       => $selections_locked,
			'download'     => $page['allow_downloads'],
			'share_url'    => $page['share_link'],
			'print'        => $print_btn,
			'cart'         => $print_on,
			'protect'      => $protect,
		)
	);
	if ( $print_btn ) {
		$html .= mankai_portal_gallery_shop_html( $protect );
	}
	if ( $print_on ) {
		$html .= mankai_portal_unified_cart_html( $protect );
	}
	if ( $selection_on && ! $selections_locked ) {
		$html .= mankai_portal_gallery_send_dialog_html( $protect, $whole, $currency_code );
	}

	return $html;
}

/**
 * Queues the page's scripts and the photo-protection script, with the page's data.
 *
 * @param array<string,mixed> $page mankai_portal_ug_page_data().
 * @return void
 */
function mankai_portal_ug_enqueue( array $page ) {
	$currency_code = $page['currency_code'];

	mankai_portal_gallery_protect_enqueue( $page['protect'], $page['allow_downloads'] );
	mankai_portal_gallery_enqueue_scripts(
		mankai_portal_gallery_page_config(
			array(
				'gallery_id'      => $page['gallery_id'],
				'selection_on'    => $page['selection_on'],
				'locked'          => $page['selections_locked'],
				'included'        => $page['included_images'],
				'extra_rate'      => $page['extra_rate'],
				'extras_cap_mode' => $page['extras_cap_mode'],
				'extras_max'      => $page['extras_max'],
				'delivered'       => $page['is_delivered'],
				'public_access'   => $page['is_public_access'],
				'print_on'        => $page['print_on'],
				'currency'        => $currency_code,
				'currency_symbol' => function_exists( 'mankai_portal_get_currency_symbol' ) ? mankai_portal_get_currency_symbol( $currency_code ) : '$',
				'images'          => $page['images_with_dims'],
				'download'        => $page['allow_downloads'],
				'catalog'         => $page['print_catalog'],
				'whole'           => $page['whole'],
			)
		),
		$page['print_btn']
	);
}

/**
 * Hands the page back: wrapped in the staff preview bar for staff, then returned as is to a share-link
 * visitor, or wrapped in the client portal for a signed-in client.
 *
 * @param string              $html The page.
 * @param array<string,mixed> $page mankai_portal_ug_page_data().
 * @return string
 */
function mankai_portal_ug_finish( $html, array $page ) {
	$gallery_id = $page['gallery_id'];
	$session_id = $page['session_id'];

	if ( $page['is_staff_preview'] && function_exists( 'mankai_portal_gallery_wrap_staff_preview' ) ) {
		// Managed routes already add the Client view bar in wrap_portal.
		if ( ! function_exists( 'mankai_portal_is_shell_wrap_bypass' ) || ! mankai_portal_is_shell_wrap_bypass() ) {
			$html = mankai_portal_gallery_wrap_staff_preview( $html, $gallery_id );
		}
	}
	if ( $page['is_public_access'] ) {
		return $html;
	}
	return mankai_portal_wrap_portal( $html, $session_id ? $session_id : $gallery_id, 'gallery_view' );
}
