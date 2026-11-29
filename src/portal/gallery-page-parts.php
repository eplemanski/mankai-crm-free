<?php
/**
 * Client gallery page parts: the photo viewer, the print shop window, the "send your picks"
 * dialog, and the data the page scripts read (assets/js/portal-gallery.js and
 * the shop, cart and rooms scripts). The page itself is src/portal/unified-gallery.php, which
 * loads this file.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The overlays mark their photo areas for the protect script (mankai_portal_gallery_protect_attr()).
require_once __DIR__ . '/gallery-protection.php';

/**
 * An icon for the gallery page: inline SVG markup, fixed strings only.
 *
 * @param string $name Icon name.
 * @return string
 */
function mankai_portal_gallery_icon( $name ) {
	$open  = '<svg class="cp-gv-ico" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';
	$paths = array(
		'heart'    => '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21.2l8.8-8.8a5.5 5.5 0 0 0 0-7.8z"/>',
		'note'     => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
		'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M7 10l5 5 5-5"/><path d="M12 15V3"/>',
		'share'    => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4"/>',
		'printer'  => '<path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v8H6z"/>',
		'cart'     => '<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/>',
		'close'    => '<path d="M18 6L6 18M6 6l12 12"/>',
		'prev'     => '<path d="M15 18l-6-6 6-6"/>',
		'next'     => '<path d="M9 18l6-6-6-6"/>',
	);
	return $open . ( $paths[ $name ] ?? '' ) . '</svg>';
}

/**
 * What the gallery page shows in place of the photos when none can be shown: the watermark is on
 * and its image can't be used, so no preview may go out (galleries/watermark-serve.php) and the
 * grid would be empty frames; or the client's picks are in and none of the proofs they chose from
 * is left to show (galleries/client-view.php). Clients get a plain sentence, staff the reason.
 *
 * @param array<string,mixed> $gallery  Gallery record.
 * @param bool                $is_staff Whether the viewer is staff looking at the client page.
 * @return string HTML, '' when the photos can be shown.
 */
function mankai_portal_gallery_no_photos_card( array $gallery, $is_staff ) {
	$notice = mankai_gallery_wm_client_notice( $gallery, $is_staff );
	$notice = '' === $notice && function_exists( 'mankai_gallery_frozen_empty_notice' ) ? mankai_gallery_frozen_empty_notice( $gallery, $is_staff ) : $notice;
	return '' === $notice ? '' : '<div class="cp-card"><p class="cp-muted">' . esc_html( $notice ) . '</p></div>';
}

/**
 * One button in the viewer's top bar: icon plus a label that hides on phones.
 *
 * @param string $id    Element id.
 * @param string $icon  Icon name.
 * @param string $label Visible label.
 * @param string $extra Extra attributes (already escaped).
 * @return string
 */
function mankai_portal_gallery_viewer_action( $id, $icon, $label, $extra = '' ) {
	return '<button type="button" class="cp-gv__act" id="' . esc_attr( $id ) . '"' . $extra . '>' . mankai_portal_gallery_icon( $icon )
		. '<span class="cp-gv__act-label">' . esc_html( $label ) . '</span></button>';
}

/**
 * The photo viewer: a top bar (counter, the photo's actions, close), the photo centered in the
 * stage with previous/next at the edges, a note popover, and a filmstrip of every photo.
 *
 * @param array<string,mixed> $args selection_on, locked, download, share_url, print, cart, protect.
 * @return string
 */
function mankai_portal_gallery_viewer_html( array $args ) {
	$args = wp_parse_args(
		$args,
		array(
			'selection_on' => false,
			'locked'       => false,
			'download'     => false,
			'share_url'    => '',
			'print'        => false,
			'cart'         => false,
			'protect'      => '',
		)
	);

	$html  = '<div class="cp-gv" id="cp-lb" role="dialog" aria-modal="true" aria-label="' . esc_attr__( 'Photo viewer', 'mankai-crm' ) . '"' . mankai_portal_gallery_protect_attr( (string) $args['protect'] ) . ' hidden>';
	$html .= '<div class="cp-gv__bar"><p class="cp-gv__count" id="cp-gv-count" aria-live="polite"></p><div class="cp-gv__actions">';
	if ( $args['selection_on'] && $args['locked'] ) {
		$html .= '<span class="cp-gv__picked" id="cp-gv-picked" hidden>' . mankai_portal_gallery_icon( 'heart' ) . '<span>' . esc_html__( 'Picked', 'mankai-crm' ) . '</span></span>';
	} elseif ( $args['selection_on'] ) {
		$html .= mankai_portal_gallery_viewer_action( 'cp-gv-heart', 'heart', __( 'Favorite', 'mankai-crm' ), ' aria-pressed="false"' );
	}
	if ( $args['selection_on'] ) {
		$html .= mankai_portal_gallery_viewer_action( 'cp-gv-note-btn', 'note', __( 'Note', 'mankai-crm' ), ' aria-expanded="false" aria-controls="cp-gv-note"' );
	}
	if ( $args['download'] ) {
		$html .= '<a class="cp-gv__act" id="cp-gv-dl" href="#" download>' . mankai_portal_gallery_icon( 'download' ) . '<span class="cp-gv__act-label">' . esc_html__( 'Download', 'mankai-crm' ) . '</span></a>';
	}
	if ( '' !== (string) $args['share_url'] ) {
		$html .= '<button type="button" class="cp-gv__act cp-ug-cmdbar__share" data-share-url="' . esc_attr( (string) $args['share_url'] ) . '">' . mankai_portal_gallery_icon( 'share' ) . '<span class="cp-gv__act-label">' . esc_html_x( 'Share', 'button: share a link', 'mankai-crm' ) . '</span></button>';
	}
	if ( $args['print'] ) {
		$html .= '<button type="button" class="cp-gv__buy" id="cp-gv-buy">' . mankai_portal_gallery_icon( 'printer' ) . '<span>' . esc_html__( 'Buy prints', 'mankai-crm' ) . '</span></button>';
	}
	if ( $args['cart'] ) {
		$html .= '<button type="button" class="cp-gv__act cp-gv__act--cart" id="cp-gv-cart" hidden aria-label="' . esc_attr__( 'Cart', 'mankai-crm' ) . '">' . mankai_portal_gallery_icon( 'cart' ) . '<span class="cp-gv__badge" id="cp-gv-cart-n">0</span></button>';
	}
	$html .= '</div><button type="button" class="cp-gv__close" id="cp-gv-close" aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">' . mankai_portal_gallery_icon( 'close' ) . '</button></div>';

	$html .= '<div class="cp-gv__stage" id="cp-gv-stage">';
	$html .= '<button type="button" class="cp-gv__nav cp-gv__nav--prev" id="cp-gv-prev" aria-label="' . esc_attr__( 'Previous photo', 'mankai-crm' ) . '">' . mankai_portal_gallery_icon( 'prev' ) . '</button>';
	$html .= '<figure class="cp-gv__photo" id="cp-gv-photo"><img class="cp-gv__img" id="cp-gv-img" src="" alt="" draggable="false" /></figure>';
	$html .= '<button type="button" class="cp-gv__nav cp-gv__nav--next" id="cp-gv-next" aria-label="' . esc_attr__( 'Next photo', 'mankai-crm' ) . '">' . mankai_portal_gallery_icon( 'next' ) . '</button>';
	if ( $args['selection_on'] ) {
		$html .= mankai_portal_gallery_note_html( (bool) $args['locked'] );
	}
	$html .= '</div>';
	$html .= '<div class="cp-gv__strip" id="cp-gv-strip" aria-label="' . esc_attr__( 'All photos', 'mankai-crm' ) . '"></div>';
	$html .= '</div>';
	return '' !== (string) $args['share_url'] ? $html . mankai_portal_gallery_share_html() : $html;
}

/**
 * Download all in the command bar: one button, or, when the photos come to more than 2 GB, a menu
 * of the parts with their sizes. '' when there is no photo to put in a ZIP. It says photos when the
 * gallery has videos too (they aren't in the ZIP).
 *
 * @param array<int,array{url:string,label:string,size:string}> $links       mankai_portal_gallery_zip_links().
 * @param bool                                                  $with_videos Whether the gallery has videos too.
 * @return string
 */
function mankai_portal_gallery_zip_button_html( array $links, $with_videos = false ) {
	if ( ! $links ) {
		return '';
	}
	$icon  = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>';
	$label = '<span class="cp-ug-cmdbar__label">' . ( $with_videos ? esc_html__( 'Download all photos', 'mankai-crm' ) : esc_html__( 'Download all', 'mankai-crm' ) ) . '</span>';
	if ( 1 === count( $links ) ) {
		return '<a class="cp-ug-cmdbar__btn cp-ug-cmdbar__zip" href="' . esc_url( $links[0]['url'] ) . '">' . $icon . $label . '</a>';
	}
	mankai_portal_downloads_enqueue_style();
	$html  = '<details class="cp-ug-zip-parts"><summary class="cp-ug-cmdbar__btn cp-ug-cmdbar__zip">' . $icon . $label . mankai_portal_gallery_icon( 'next' ) . '</summary>';
	$html .= '<div class="cp-ug-zip-parts__menu"><p class="cp-ug-zip-parts__note">' . esc_html__( 'Your photos come in parts, so each download stays a manageable size.', 'mankai-crm' ) . '</p>';
	foreach ( $links as $link ) {
		$html .= '<a class="cp-ug-zip-parts__item" href="' . esc_url( $link['url'] ) . '"><span>' . esc_html( $link['label'] ) . '</span><span class="cp-ug-zip-parts__size">' . esc_html( $link['size'] ) . '</span></a>';
	}
	return $html . '</div></details>';
}

/**
 * The share card: the gallery link in a field with Copy inside it (and the phone's own share
 * sheet where there is one). The page script opens it above the viewer or the page.
 *
 * @return string
 */
function mankai_portal_gallery_share_html() {
	$html  = '<div class="cp-sharecard" id="cp-sharecard" hidden><div class="cp-sharecard__backdrop" data-share-close></div>';
	$html .= '<div class="cp-sharecard__card" role="dialog" aria-modal="true" aria-labelledby="cp-sharecard-title">';
	$html .= '<div class="cp-sharecard__head"><h2 class="cp-sharecard__title" id="cp-sharecard-title">' . esc_html__( 'Share this gallery', 'mankai-crm' ) . '</h2>';
	$html .= '<button type="button" class="cp-sharecard__x" data-share-close aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">' . mankai_portal_gallery_icon( 'close' ) . '</button></div>';
	$html .= '<p class="cp-sharecard__text">' . esc_html__( 'Anyone with this link can view the photos.', 'mankai-crm' ) . '</p>';
	$html .= '<div class="cp-sharecard__field"><input type="text" class="cp-sharecard__url" id="cp-sharecard-url" readonly aria-label="' . esc_attr__( 'Gallery link', 'mankai-crm' ) . '" />';
	$html .= '<button type="button" class="cp-sharecard__copy" id="cp-sharecard-copy">' . esc_html__( 'Copy', 'mankai-crm' ) . '</button></div>';
	$html .= '<button type="button" class="cp-gv-btn cp-sharecard__native" id="cp-sharecard-native" hidden>' . mankai_portal_gallery_icon( 'share' ) . esc_html__( 'More ways to share', 'mankai-crm' ) . '</button>';
	$html .= '</div></div>';
	return $html;
}

/**
 * The note popover under the viewer's Note button (read-only once the picks are sent).
 *
 * @param bool $locked Whether the picks were sent.
 * @return string
 */
function mankai_portal_gallery_note_html( $locked ) {
	$html  = '<div class="cp-gv__note" id="cp-gv-note" hidden>';
	$html .= '<p class="cp-gv__note-title">' . esc_html__( 'Note to your photographer', 'mankai-crm' ) . '</p>';
	if ( $locked ) {
		$html .= '<p class="cp-gv__note-text" id="cp-gv-note-ro"></p></div>';
		return $html;
	}
	$html .= '<textarea class="cp-gv__note-field" id="cp-gv-note-text" rows="4" placeholder="' . esc_attr__( 'Crop, retouching, anything about this photo', 'mankai-crm' ) . '"></textarea>';
	$html .= '<div class="cp-gv__note-actions"><button type="button" class="cp-gv-btn" id="cp-gv-note-cancel">' . esc_html__( 'Cancel', 'mankai-crm' ) . '</button>';
	$html .= '<button type="button" class="cp-gv-btn cp-gv-btn--save" id="cp-gv-note-save">' . esc_html__( 'Save note', 'mankai-crm' ) . '</button></div>';
	$html .= '</div>';
	return $html;
}

/**
 * The print shop window: a mockup of the photo on the left, the prints on the right (a list,
 * then one print with its options). The script fills both from the page data.
 *
 * @param string $protect Photo protection for this viewer (mankai_portal_gallery_protection_for_viewer()).
 * @return string
 */
function mankai_portal_gallery_shop_html( $protect = '' ) {
	$html  = '<div class="cp-shop" id="cp-shop"' . mankai_portal_gallery_protect_attr( $protect ) . ' hidden><div class="cp-shop__backdrop" data-shop-close></div>';
	$html .= '<div class="cp-shop__window" role="dialog" aria-modal="true" aria-labelledby="cp-shop-title">';
	$html .= '<header class="cp-shop__head">';
	$html .= '<button type="button" class="cp-shop__back" id="cp-shop-back" hidden>' . mankai_portal_gallery_icon( 'prev' ) . '<span>' . esc_html__( 'All prints', 'mankai-crm' ) . '</span></button>';
	$html .= '<h2 class="cp-shop__title" id="cp-shop-title">' . esc_html__( 'Order prints', 'mankai-crm' ) . '</h2>';
	$html .= '<div class="cp-shop__tools"><button type="button" class="cp-shop__cart" id="cp-shop-cart">' . mankai_portal_gallery_icon( 'cart' ) . '<span>' . esc_html__( 'Cart', 'mankai-crm' ) . '</span><span class="cp-shop__cart-n" id="cp-shop-cart-n">0</span></button>';
	$html .= '<button type="button" class="cp-shop__x" data-shop-close aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">' . mankai_portal_gallery_icon( 'close' ) . '</button></div>';
	$html .= '</header><div class="cp-shop__body">';
	$html .= '<section class="cp-shop__preview"><div class="cp-shop__stage" id="cp-shop-stage"></div>';
	$html .= '<div class="cp-shop__views" id="cp-shop-views" role="tablist" hidden></div></section>';
	$html .= '<section class="cp-shop__panel"><div class="cp-shop__list" id="cp-shop-list"></div><div class="cp-shop__detail" id="cp-shop-detail" hidden></div></section>';
	$html .= '</div></div></div>';
	return $html;
}

/**
 * The "send your picks" dialog: the picked photos, what happens next, and the button. With a
 * whole-gallery offer it also holds the choice between the extra photos and the whole gallery,
 * which the offer script shows once the picks go past the package.
 *
 * @param string              $protect  Photo protection for this viewer (mankai_portal_gallery_protection_for_viewer()).
 * @param array<string,mixed> $whole    The offer (mankai_portal_gallery_whole_offer()), or array().
 * @param string              $currency Currency code.
 * @return string
 */
function mankai_portal_gallery_send_dialog_html( $protect = '', $whole = array(), $currency = '' ) {
	$html  = '<div class="cp-send" id="cp-send"' . mankai_portal_gallery_protect_attr( $protect ) . ' hidden><div class="cp-send__backdrop" data-send-close></div>';
	$html .= '<div class="cp-send__card" role="dialog" aria-modal="true" aria-labelledby="cp-send-title">';
	$html .= '<h2 class="cp-send__title" id="cp-send-title"></h2><div class="cp-send__thumbs" id="cp-send-thumbs"></div>';
	$html .= '<p class="cp-send__text" id="cp-send-text">' . esc_html__( 'Your photographer edits these and delivers your finished photos. Once sent, your picks can’t be changed.', 'mankai-crm' ) . '</p>';
	$html .= '<p class="cp-send__cost" id="cp-send-cost" hidden></p>';
	$html .= empty( $whole['price'] ) ? '' : mankai_portal_gallery_send_choice_html( $whole, $currency );
	$html .= '<div class="cp-send__actions"><button type="button" class="cp-gv-btn" data-send-close>' . esc_html__( 'Keep choosing', 'mankai-crm' ) . '</button>';
	$html .= '<button type="button" class="cp-gv-btn cp-gv-btn--go" id="cp-send-go"></button></div>';
	$html .= '</div></div>';
	return $html;
}

/**
 * The send dialog's choice: just the picks (the extras at the per-photo rate; the script fills
 * the count and price) or the whole gallery at its flat price.
 *
 * @param array<string,mixed> $whole    The offer (mankai_portal_gallery_whole_offer()).
 * @param string              $currency Currency code.
 * @return string
 */
function mankai_portal_gallery_send_choice_html( $whole, $currency ) {
	$html  = '<fieldset class="cp-send__choice" id="cp-send-choice" hidden><legend class="cp-send__choice-title">' . esc_html__( 'Choose what you get', 'mankai-crm' ) . '</legend>';
	$html .= '<label class="cp-send__option"><input type="radio" class="cp-send__radio" name="cp-send-mode" value="per_photo" checked />';
	$html .= '<span class="cp-send__option-body"><span class="cp-send__option-name">' . esc_html__( 'Just my picks', 'mankai-crm' ) . '</span>';
	$html .= '<span class="cp-send__option-note" id="cp-send-per-note"></span></span><span class="cp-send__option-price" id="cp-send-per-price"></span></label>';
	$html .= '<label class="cp-send__option"><input type="radio" class="cp-send__radio" name="cp-send-mode" value="whole_gallery" />';
	$html .= '<span class="cp-send__option-body"><span class="cp-send__option-name">' . esc_html__( 'The whole gallery', 'mankai-crm' );
	$html .= ' <span class="cp-gv-deal" id="cp-send-deal" hidden>' . esc_html__( 'Better deal', 'mankai-crm' ) . '</span></span>';
	/* translators: %d: number of photos in the gallery */
	$html .= '<span class="cp-send__option-note">' . esc_html( sprintf( __( 'All %d photos, edited and delivered', 'mankai-crm' ), (int) $whole['total'] ) ) . '</span></span>';
	$html .= '<span class="cp-send__option-price">' . esc_html( mankai_portal_format_money_plain( (float) $whole['price'], $currency ) ) . '</span></label>';
	$html .= '</fieldset>';
	return $html;
}

/**
 * The whole-gallery offer in the selection bar, "All 30 photos for $250". The offer script shows it
 * once the picks go past the package (or reach it, when photos aren't sold one by one) and marks it
 * the better deal when the extras cost as much.
 *
 * @param array<string,mixed> $whole    The offer (mankai_portal_gallery_whole_offer()), or array().
 * @param string              $currency Currency code.
 * @return string
 */
function mankai_portal_gallery_whole_chip_html( $whole, $currency ) {
	if ( empty( $whole['price'] ) ) {
		return '';
	}
	$price = mankai_portal_format_money_plain( (float) $whole['price'], $currency );
	$html  = '<button type="button" class="cp-gv-whole-chip" id="cp-gv-whole-chip" hidden>';
	$html .= '<span class="cp-gv-deal" hidden>' . esc_html__( 'Better deal', 'mankai-crm' ) . '</span>';
	/* translators: 1: number of photos in the gallery, 2: price */
	$html .= '<span class="cp-gv-whole-chip__text">' . esc_html( sprintf( __( 'All %1$d photos for %2$s', 'mankai-crm' ), (int) $whole['total'], $price ) ) . '</span>';
	$html .= mankai_portal_gallery_icon( 'next' ) . '</button>';
	return $html;
}

/**
 * The bar confirming a paid extras or whole-gallery payment, shown once after the payment returns.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $photos     Photos in the gallery.
 * @return string HTML, or '' when there's nothing to confirm on this gallery.
 */
function mankai_portal_gallery_extras_paid_toast( $gallery_id, $photos ) {
	$key     = 'mankai_sel_extras_confirm_' . get_current_user_id();
	$confirm = get_transient( $key );
	if ( ! is_array( $confirm ) || (int) ( $confirm['gallery_id'] ?? 0 ) !== (int) $gallery_id ) {
		return '';
	}
	delete_transient( $key );
	// Plain money: the bar escapes its text, so mankai_portal_format_money()'s markup showed as tags.
	$amount = isset( $confirm['amount'] ) ? mankai_portal_format_money_plain( (float) $confirm['amount'], $confirm['currency'] ?? mankai_portal_get_default_currency() ) : '';
	$count  = (int) ( $confirm['count'] ?? 0 );
	if ( get_post_meta( $gallery_id, 'mankai_selections_whole_gallery', true ) ) {
		/* translators: 1: number of photos in the gallery, 2: amount paid */
		$text = sprintf( __( 'Payment received! The whole gallery is yours: all %1$d photos (%2$s).', 'mankai-crm' ), (int) $photos, $amount );
	} elseif ( '' !== $amount ) {
		/* translators: 1: number of additional paid selections, 2: formatted amount */
		$text = sprintf( _n( 'Payment received! Your %1$d additional selection has been confirmed (%2$s).', 'Payment received! Your %1$d additional selections have been confirmed (%2$s).', $count, 'mankai-crm' ), $count, $amount );
	} else {
		/* translators: %d: number of additional paid selections */
		$text = sprintf( _n( 'Payment received! Your %d additional selection has been confirmed.', 'Payment received! Your %d additional selections have been confirmed.', $count, 'mankai-crm' ), $count );
	}
	$text .= mankai_portal_gallery_paid_picks_note( get_post_meta( $gallery_id, '_mankai_sel_extras_adjusted', true ) );
	return '<div class="cp-ug-toast-bar cp-ug-toast-bar--ok"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>' . esc_html( $text ) . '</div>';
}

/**
 * What the payment notice adds when the picks changed to what was paid for
 * (mankai_portal_gallery_apply_purchase()): photos picked after checkout started aren't in, and photos
 * removed since are back. The picks are with the photographer by then, so the client asks them.
 *
 * @param mixed $changed array{dropped:int,restored:int} from the gallery, or ''.
 * @return string Leading space and sentences, or ''.
 */
function mankai_portal_gallery_paid_picks_note( $changed ) {
	$dropped  = is_array( $changed ) ? (int) ( $changed['dropped'] ?? 0 ) : 0;
	$restored = is_array( $changed ) ? (int) ( $changed['restored'] ?? 0 ) : 0;
	$note     = '';
	if ( $dropped > 0 ) {
		/* translators: %d: number of photos picked after the client started paying */
		$note .= ' ' . sprintf( _n( '%d photo you picked after starting payment wasn’t included. Ask your photographer if you’d like it too.', '%d photos you picked after starting payment weren’t included. Ask your photographer if you’d like them too.', $dropped, 'mankai-crm' ), $dropped );
	}
	if ( $restored > 0 ) {
		/* translators: %d: number of photos the client removed after starting to pay */
		$note .= ' ' . sprintf( _n( '%d photo you removed after starting payment is still in your picks, since the payment covered it.', '%d photos you removed after starting payment are still in your picks, since the payment covered them.', $restored, 'mankai-crm' ), $restored );
	}
	return $note;
}

/**
 * What the selection bar says once the picks are sent and paid for: staff are editing them.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $picked     Photos picked.
 * @return array{0:string,1:string} Title and message.
 */
function mankai_portal_gallery_locked_status( $gallery_id, $picked ) {
	// Submitting never delivers - staff edit the picks, then deliver.
	if ( (int) $picked < 1 ) {
		// Picks sent before their number was kept, with every picked proof since removed (galleries/pick-record.php).
		$message = __( 'Your photographer is editing the photos you chose. We’ll email you when your gallery is ready to download.', 'mankai-crm' );
	} elseif ( get_post_meta( $gallery_id, 'mankai_selections_whole_gallery', true ) ) {
		/* translators: %d: number of photos in the gallery */
		$message = sprintf( __( 'You chose the whole gallery, so your photographer is editing all %d photos. We’ll email you when your gallery is ready to download.', 'mankai-crm' ), (int) $picked );
	} else {
		/* translators: %d: number of selected images */
		$message = sprintf( _n( 'Your photographer is editing the %d image you chose. We’ll email you when your gallery is ready to download.', 'Your photographer is editing the %d images you chose. We’ll email you when your gallery is ready to download.', (int) $picked, 'mankai-crm' ), (int) $picked );
	}
	// Extra photos sent while no payment processor was connected: the studio bills them (client-picks.php).
	$later = function_exists( 'mankai_portal_gallery_bill_later_sentence' ) ? mankai_portal_gallery_bill_later_sentence( $gallery_id ) : '';
	return array( __( 'We’re editing your photos', 'mankai-crm' ), trim( $message . ' ' . $later ) );
}

/**
 * The photos (and videos) as the page script needs them: display, thumbnail and download URLs,
 * size, file name, kind, the client's heart and note. Listed in grid order (tiles carry their
 * index). The video module adds a video's stream and length (mankai_portal_gallery_page_images).
 *
 * @param array<int,array<string,mixed>> $images   Images with _w/_h dimensions.
 * @param bool                           $download Whether full-resolution downloads are offered.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_gallery_page_images( array $images, $download ) {
	$out = array();
	foreach ( array_values( $images ) as $img ) {
		$urls  = function_exists( 'mankai_portal_gallery_client_display_urls' ) ? mankai_portal_gallery_client_display_urls( $img ) : array();
		$out[] = array(
			'att'    => (int) ( $img['attachment_id'] ?? 0 ),
			'blob'   => (int) ( $img['blob_id'] ?? 0 ),
			'kind'   => function_exists( 'mankai_gallery_image_is_video' ) && mankai_gallery_image_is_video( $img ) ? 'video' : 'photo',
			'view'   => (string) ( $urls['view'] ?? '' ),
			'thumb'  => (string) ( $urls['thumb'] ?? '' ),
			// The viewer asks for the size the screen shows (assets/js/portal-gallery-view-size.js), the width added to this.
			'fit'    => (string) ( $img['client_fit_url'] ?? '' ),
			'dl'     => $download ? (string) ( $img['client_download_url'] ?? '' ) : '',
			'fn'     => (string) ( $img['filename'] ?? '' ),
			'w'      => (int) ( $img['_w'] ?? 0 ),
			'h'      => (int) ( $img['_h'] ?? 0 ),
			'picked' => ! empty( $img['client_selected'] ),
			'note'   => (string) ( $img['client_notes'] ?? '' ),
		);
	}
	return (array) apply_filters( 'mankai_portal_gallery_page_images', $out, array_values( $images ), (bool) $download );
}

/**
 * One tile of the gallery grid: the photo (masonry, at its own shape), its hover actions (order
 * prints, download), and its heart while the client is picking. A video's tile comes from the video
 * module (mankai_gallery_tile_markup); without it no video row reaches the grid.
 *
 * @param int                 $index Tile index (the page script's image index).
 * @param array<string,mixed> $img   Prepared image row with _w/_h.
 * @param array<string,mixed> $ctx   protect, print_btn, allow_downloads, selection_on, selections_locked.
 * @return string
 */
function mankai_portal_gallery_tile_html( $index, array $img, array $ctx ) {
	if ( function_exists( 'mankai_gallery_image_is_video' ) && mankai_gallery_image_is_video( $img ) ) {
		return (string) apply_filters( 'mankai_gallery_tile_markup', '', (int) $index, $img, $ctx );
	}
	$protect  = (string) ( $ctx['protect'] ?? '' );
	$filename = (string) ( $img['filename'] ?? '' );
	$is_sel   = ! empty( $img['client_selected'] );
	$urls     = mankai_portal_gallery_client_display_urls( $img );
	$iw       = (int) ( $img['_w'] ?? 0 );
	$ih       = (int) ( $img['_h'] ?? 0 );
	$has_ar   = ( $iw > 1 && $ih > 1 );
	$idx      = esc_attr( (string) $index );

	$ar_style = $has_ar ? ' style="--ar:' . esc_attr( (string) round( $iw / $ih, 4 ) ) . '"' : '';
	$html     = '<div class="cp-ug-item' . ( $is_sel ? ' is-selected' : '' ) . '" data-index="' . $idx . '" data-selected="' . ( $is_sel ? '1' : '0' ) . '"' . $ar_style . '>';
	$html    .= '<div class="cp-ug-img-wrap" data-open="' . $idx . '">';
	if ( 'on' === $protect ) {
		$html .= '<div class="cp-gv-protect-overlay" draggable="false"></div>';
	}
	$img_wh = $has_ar ? ' width="' . esc_attr( (string) $iw ) . '" height="' . esc_attr( (string) $ih ) . '"' : '';
	// The browser picks a picture as large as the tile is drawn on this screen, and the page asks for a few tiles' pictures at a time (galleries/preview-sizes.php).
	$thumb = (string) ( $urls['thumb'] ?? '' );
	$pic   = function_exists( 'mankai_gallery_tile_img_paced' ) ? mankai_gallery_tile_img_paced( $thumb, $urls + array( 'fit' => (string) ( $img['client_fit_url'] ?? '' ) ), $iw, $ih, 'client' ) : ' src="' . esc_url( $thumb ) . '"';
	$html .= '<img' . $pic . ' alt="' . esc_attr( $filename ) . '" class="cp-ug-img is-loaded loaded"' . $img_wh . ( 'on' === $protect ? ' draggable="false"' : '' ) . ' decoding="async" />';

	// Hover actions: order prints, download.
	$html .= '<div class="cp-ug-hover"><div class="cp-ug-hover__actions">';
	if ( ! empty( $ctx['print_btn'] ) ) {
		$html .= '<button type="button" class="cp-ug-hover__btn cp-ug-hover__print" data-print="' . $idx . '" title="' . esc_attr__( 'Order prints', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Order prints', 'mankai-crm' ) . '">' . mankai_portal_gallery_icon( 'printer' ) . '</button>';
	}
	$dl_url = (string) ( $img['client_download_url'] ?? '' );
	if ( ! empty( $ctx['allow_downloads'] ) && $dl_url ) {
		$html .= '<a class="cp-ug-hover__btn cp-ug-hover__dl" href="' . esc_url( $dl_url ) . '" download="' . esc_attr( $filename ) . '" title="' . esc_attr__( 'Download', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Download', 'mankai-crm' ) . '">' . mankai_portal_gallery_icon( 'download' ) . '</a>';
	}
	$html .= '</div></div></div>'; // hover, img-wrap

	// The heart stays on the tile so picking is obvious without a hover; sent picks keep a heart badge.
	if ( ! empty( $ctx['selection_on'] ) && empty( $ctx['selections_locked'] ) ) {
		$html .= '<button type="button" class="cp-ug-heart-fab' . ( $is_sel ? ' is-selected' : '' ) . '" data-heart="' . $idx . '" aria-label="' . esc_attr__( 'Favorite', 'mankai-crm' ) . '" aria-pressed="' . ( $is_sel ? 'true' : 'false' ) . '">' . mankai_portal_gallery_icon( 'heart' ) . '</button>';
	} elseif ( ! empty( $ctx['selection_on'] ) && $is_sel ) {
		$html .= '<span class="cp-ug-sel-check" title="' . esc_attr__( 'Picked', 'mankai-crm' ) . '">' . mankai_portal_gallery_icon( 'heart' ) . '</span>';
	}

	return $html . '</div>'; // item
}

/**
 * Enqueue the page scripts with their data (window.mankaiPortalGallery): the page, the cart when
 * prints are on, the shop when a print shop is open.
 *
 * @param array<string,mixed> $config    From mankai_portal_gallery_page_config().
 * @param bool                $with_shop Whether prints are on sale here.
 * @return void
 */
function mankai_portal_gallery_enqueue_scripts( array $config, $with_shop ) {
	$scripts = array(
		'mankai-portal-gallery-view-size' => array(),
		'mankai-portal-gallery'           => array( 'mankai-portal-gallery-view-size' ),
	);
	if ( ! empty( $config['printOn'] ) ) {
		$scripts['mankai-portal-gallery-cart'] = array( 'mankai-portal-gallery' );
	}
	if ( $with_shop ) {
		$scripts['mankai-portal-gallery-rooms'] = array( 'mankai-portal-gallery' );
		$scripts['mankai-portal-gallery-shop']  = array( 'mankai-portal-gallery', 'mankai-portal-gallery-cart', 'mankai-portal-gallery-rooms' );
	}
	if ( ! empty( $config['whole'] ) ) {
		$scripts['mankai-portal-gallery-offer'] = array( 'mankai-portal-gallery' );
	}
	foreach ( $scripts as $handle => $deps ) {
		$rel = 'assets/js/' . substr( $handle, strlen( 'mankai-' ) ) . '.js';
		$ver = function_exists( 'mankai_portal_get_asset_version' ) ? mankai_portal_get_asset_version( $rel, MANKAI_PORTAL_VERSION ) : MANKAI_PORTAL_VERSION;
		wp_enqueue_script( $handle, trailingslashit( MANKAI_PORTAL_URL ) . $rel, $deps, $ver, true );
	}
	wp_add_inline_script( 'mankai-portal-gallery', 'window.mankaiPortalGallery = ' . wp_json_encode( $config ) . ';', 'before' );
	if ( function_exists( 'mankai_gallery_tile_retry_enqueue' ) ) {
		mankai_gallery_tile_retry_enqueue(); // A picture that fails to load asks again (galleries/preview-sizes.php).
		mankai_gallery_tile_pace_enqueue(); // The tiles get their pictures a few at a time (the same file).
	}
	// The video module adds its player here (it plugs into window.mankaiGallery.media).
	do_action( 'mankai_portal_gallery_scripts_enqueued', $config );
}

/**
 * Everything the page scripts read, as window.mankaiPortalGallery.
 *
 * @param array<string,mixed> $p The page's state (see mankai_portal_render_unified_gallery_page()).
 * @return array<string,mixed>
 */
function mankai_portal_gallery_page_config( array $p ) {
	$catalog = is_array( $p['catalog'] ?? null ) ? $p['catalog'] : array();
	foreach ( (array) ( $catalog['shops'] ?? array() ) as $i => $shop ) {
		$catalog['shops'][ $i ]['kind'] = mankai_portal_gallery_shop_kind( (string) ( $shop['id'] ?? '' ) );
	}
	return array(
		'galleryId'      => (int) $p['gallery_id'],
		'nonce'          => wp_create_nonce( 'mankai_gallery_frontend' ),
		'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
		'selectionOn'    => (bool) $p['selection_on'],
		'locked'         => (bool) $p['locked'],
		'included'       => (int) $p['included'],
		'extraRate'      => round( (float) $p['extra_rate'], 2 ),
		'extrasCapMode'  => (string) $p['extras_cap_mode'],
		'extrasMax'      => (int) $p['extras_max'],
		'delivered'      => (bool) $p['delivered'],
		'publicAccess'   => (bool) $p['public_access'],
		'printOn'        => (bool) $p['print_on'],
		'staffPreview'   => is_user_logged_in() && function_exists( 'mankai_portal_gallery_user_is_staff' ) && mankai_portal_gallery_user_is_staff( get_current_user_id() ),
		'gateway'        => function_exists( 'mankai_portal_get_active_gateway' ) ? (string) mankai_portal_get_active_gateway() : 'paypal',
		// No payment processor: extra photos are sent with the picks and billed by the studio later.
		'billLater'      => function_exists( 'mankai_portal_gallery_extras_bill_later' ) && mankai_portal_gallery_extras_bill_later(),
		'studio'         => function_exists( 'mankai_portal_get_studio_name' ) ? mankai_portal_get_studio_name() : get_bloginfo( 'name' ),
		'currency'       => (string) $p['currency'],
		'currencySymbol' => (string) $p['currency_symbol'],
		'taxPct'         => function_exists( 'mankai_portal_get_sales_tax_rate_percent' ) ? round( (float) mankai_portal_get_sales_tax_rate_percent(), 4 ) : 0,
		'images'         => mankai_portal_gallery_page_images( (array) $p['images'], (bool) $p['download'] ),
		'fitWidths'      => defined( 'MANKAI_GALLERY_FIT_WIDTHS' ) ? array_values( MANKAI_GALLERY_FIT_WIDTHS ) : array(),
		'catalog'        => $catalog,
		// The whole-gallery offer (gallery-upsell.php): price, photos in the gallery, photos beyond the package.
		'whole'          => empty( $p['whole'] ) ? null : $p['whole'],
		'i18n'           => mankai_portal_gallery_page_i18n(),
	);
}

/**
 * The page scripts' words (JS strings can't be translated otherwise yet).
 *
 * @return array<string,string>
 */
function mankai_portal_gallery_page_i18n() {
	return mankai_portal_gallery_extra_cost_words() + array(
		/* translators: 1: this photo's number, 2: number of photos */
		'photoOf'      => __( '%1$d / %2$d', 'mankai-crm' ),
		'favorite'     => __( 'Favorite', 'mankai-crm' ),
		'favorited'    => __( 'Favorited', 'mankai-crm' ),
		'noteSaved'    => __( 'Note saved', 'mankai-crm' ),
		'noNote'       => __( 'No note for this photo.', 'mankai-crm' ),
		'failed'       => __( 'That didn’t work. Please try again.', 'mankai-crm' ),
		'copy'         => __( 'Copy', 'mankai-crm' ),
		'copiedShort'  => __( 'Copied', 'mankai-crm' ),
		'copyFailed'   => __( 'Select the link and copy it.', 'mankai-crm' ),
		/* translators: %d: number of photos picked */
		'sendTitle'    => __( 'Send your %d picks?', 'mankai-crm' ),
		'sendTitleOne' => __( 'Send your pick?', 'mankai-crm' ),
		/* translators: %d: number of photos picked */
		'send'         => __( 'Send %d picks', 'mankai-crm' ),
		'sendOne'      => __( 'Send 1 pick', 'mankai-crm' ),
		/* translators: %s: amount */
		'sendPay'      => __( 'Send and pay %s', 'mankai-crm' ),
		/* translators: 1: number of extra photos, 2: price of one */
		'perNote'      => __( '%1$d extra photos at %2$s each', 'mankai-crm' ),
		/* translators: %s: price of one extra photo */
		'perNoteOne'   => __( '1 extra photo at %s', 'mankai-crm' ),
		/* translators: %d: number of extra photos */
		'perFree'      => __( '%d extra photos at no charge', 'mankai-crm' ),
		'free'         => __( 'Free', 'mankai-crm' ),
		'perIncluded'  => __( 'The photos your package includes', 'mankai-crm' ),
		'included'     => __( 'Included', 'mankai-crm' ),
		/* translators: %d: number of photos in the gallery */
		'wholeTitle'   => __( 'Get all %d photos?', 'mankai-crm' ),
		'wholeText'    => __( 'Your photographer edits every photo in the gallery and delivers them all. Once sent, this can’t be changed.', 'mankai-crm' ),
		/* translators: 1: number of photos in the gallery, 2: price */
		'wholePay'     => __( 'Get all %1$d and pay %2$s', 'mankai-crm' ),
		'sending'      => __( 'Sending…', 'mankai-crm' ),
		'pickOne'      => __( 'Heart at least one photo first.', 'mankai-crm' ),
		/* translators: 1: max extra photos, 2: max total picks */
		'capHard'      => __( 'You can select at most %1$d extra photos beyond your included amount (%2$d total).', 'mankai-crm' ),
		'submitPay'    => __( 'Submit and pay', 'mankai-crm' ),
		'submit'       => __( 'Submit selections', 'mankai-crm' ),
		'print'        => _x( 'Print', 'button: order prints of the selected photos', 'mankai-crm' ),
		'canvas'       => __( 'Canvas', 'mankai-crm' ),
		'framed'       => __( 'Framed', 'mankai-crm' ),
		/* translators: %s: a length in inches */
		'inch'         => __( '%s in', 'mankai-crm' ),
		/* translators: 1: outside width, 2: outside height, in inches */
		'withFrame'    => __( '%1$s × %2$s in with the frame', 'mankai-crm' ),
		/* translators: %s: the sofa's width in inches */
		'sofa'         => __( '%s in sofa', 'mankai-crm' ),
		/* translators: %s: the bed's width in inches */
		'queenBed'     => __( '%s in queen bed', 'mankai-crm' ),
		'staffCart'    => __( 'You’re viewing as staff, so nothing is added. Your client adds prints to their own cart here.', 'mankai-crm' ),
		'livingRoom'   => __( 'Living room', 'mankai-crm' ),
		'bedroom'      => __( 'Bedroom', 'mankai-crm' ),
		'all'          => __( 'All', 'mankai-crm' ),
		/* translators: %s: lowest price */
		'from'         => __( 'from %s', 'mankai-crm' ),
		'finish'       => __( 'Finish', 'mankai-crm' ),
		'frame'        => __( 'Frame', 'mankai-crm' ),
		'noFrame'      => __( 'No frame', 'mankai-crm' ),
		'quantity'     => __( 'Quantity', 'mankai-crm' ),
		'less'         => __( 'Fewer', 'mankai-crm' ),
		'more'         => __( 'More', 'mankai-crm' ),
		'total'        => __( 'Total', 'mankai-crm' ),
		'addToCart'    => __( 'Add to cart', 'mankai-crm' ),
		'adding'       => __( 'Adding…', 'mankai-crm' ),
		'added'        => __( 'Added to your cart', 'mankai-crm' ),
		'viewCart'     => __( 'View cart', 'mankai-crm' ),
		'keepShopping' => __( 'Keep shopping', 'mankai-crm' ),
		'dragHint'     => __( 'Drag the photo to position it', 'mankai-crm' ),
		'notFit'       => __( 'Doesn’t fit this photo’s shape', 'mankai-crm' ),
		/* translators: 1: width, 2: height (inches) */
		'inches'       => __( '%1$s × %2$s in', 'mankai-crm' ),
		'cartEmpty'    => __( 'Your cart is empty.', 'mankai-crm' ),
		'checkoutFail' => __( 'Checkout failed.', 'mankai-crm' ),
		'redirecting'  => __( 'Redirecting…', 'mankai-crm' ),
		'noReach'      => __( 'Could not reach checkout. Try again.', 'mankai-crm' ),
		'qtyMore'      => __( 'Increase quantity', 'mankai-crm' ),
		'qtyLess'      => __( 'Decrease quantity', 'mankai-crm' ),
		'remove'       => __( 'Remove', 'mankai-crm' ),
	);
}

/**
 * The send dialog's line about the extra photos, one and many: their price, or, with no payment
 * processor to pay with, that the studio bills them later (client-picks.php).
 *
 * @return array{extraCostOne:string,extraCost:string}
 */
function mankai_portal_gallery_extra_cost_words() {
	if ( function_exists( 'mankai_portal_gallery_extras_bill_later' ) && mankai_portal_gallery_extras_bill_later() ) {
		return mankai_portal_gallery_bill_later_words();
	}
	return array(
		/* translators: 1: number of extra photos (1), 2: their price */
		'extraCostOne' => __( '%1$d extra photo: %2$s', 'mankai-crm' ),
		/* translators: 1: number of extra photos, 2: their price */
		'extraCost'    => __( '%1$d extra photos: %2$s', 'mankai-crm' ),
	);
}

/**
 * What a print shop sells, for the client's mockup: print, canvas or framed. Migrated shops say
 * so in legacy_type; shops made in the editor are read by name.
 *
 * @param string $shop_id Shop id.
 * @return string print|canvas|framed
 */
function mankai_portal_gallery_shop_kind( $shop_id ) {
	$shop   = function_exists( 'mankai_portal_print_shop' ) ? mankai_portal_print_shop( (string) $shop_id ) : null;
	$legacy = is_array( $shop ) ? sanitize_key( (string) ( $shop['legacy_type'] ?? '' ) ) : '';
	$name   = is_array( $shop ) ? strtolower( (string) ( $shop['name'] ?? '' ) ) : '';
	if ( 'canvas' === $legacy || false !== strpos( $name, 'canvas' ) ) {
		return 'canvas';
	}
	if ( 'framed_print' === $legacy || false !== strpos( $name, 'frame' ) ) {
		return 'framed';
	}
	return 'print';
}
