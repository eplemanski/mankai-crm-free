<?php
/**
 * Paying for photos beyond the package: the price of the client's extra picks (per photo) or of the
 * whole gallery (one flat price for every photo), the words on the payment, which checkout a payment
 * coming back paid for, and what it bought: every photo for the whole gallery, else exactly the
 * photos picked when that checkout started, so staff edit and deliver what was paid for.
 *
 * Prices are always worked out here from the gallery, its photos and the extra-photo rules
 * (mankai_portal_get_upsell_config(), mankai_portal_calc_upsell_charge()); the only thing taken from the
 * browser is which of the two the client chose. Loaded by gallery-view.php (the picks AJAX and the
 * payment returns) and unified-gallery.php (the offer on the page).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The whole-gallery offer, or array() when there is none. There is one when it's switched on with a
 * price, the package includes some photos and the gallery has more, and it's worth having: it costs
 * less than buying every other photo one by one, or it's the only way to get them all (photos aren't
 * sold one by one without a per-photo price, or a hard cap on extras stops them). Otherwise offering
 * it would only cost the client more for the same photos. There is none while no payment processor
 * is connected: it is a purchase, and only extra photos picked one by one are billed later.
 *
 * @param array<string,mixed> $config   Extra-photo rules (mankai_portal_get_upsell_config()).
 * @param int                 $included Photos the package includes.
 * @param int                 $total    Photos in the gallery.
 * @return array{price?:float,total?:int,extras?:int} Price, photos in the gallery, photos beyond the package.
 */
function mankai_portal_gallery_whole_offer( $config, $included, $total ) {
	$config   = is_array( $config ) ? $config : array();
	$price    = round( (float) ( $config['whole_gallery_price'] ?? 0 ), 2 );
	$included = (int) $included;
	$total    = (int) $total;
	$no_pay   = function_exists( 'mankai_portal_gallery_extras_bill_later' ) && mankai_portal_gallery_extras_bill_later();
	if ( $no_pay || empty( $config['whole_gallery_enabled'] ) || $price <= 0 || $included < 1 || $total <= $included ) {
		return array();
	}
	$extras     = $total - $included;
	$rate       = (float) ( $config['per_photo_rate'] ?? 0 );
	$one_by_one = round( $extras * $rate, 2 );
	$only_way   = $rate <= 0 || ( 'hard' === ( $config['extras_cap_mode'] ?? '' ) && function_exists( 'mankai_portal_get_selection_extras_max_count' )
		&& $extras > (int) mankai_portal_get_selection_extras_max_count( $included ) );
	if ( $price >= $one_by_one && ! $only_way ) {
		return array();
	}
	return array(
		'price'  => $price,
		'total'  => $total,
		'extras' => $extras,
	);
}

/**
 * What sending the picks costs, worked out on the server. 'per_photo' charges the picks beyond the
 * package at the per-photo rate (at least one pick, within a hard cap), and keeps which photos those
 * are: the payment pays for exactly them (mankai_portal_gallery_apply_purchase()). 'whole_gallery'
 * charges the flat price whatever was picked, and only when the offer stands; the photos are picked
 * only once that payment is captured.
 *
 * @param array<string,mixed>            $gallery Gallery record.
 * @param array<int,array<string,mixed>> $images  Its photos.
 * @param string                         $mode    The client's choice: whole_gallery, anything else is per_photo.
 * @return array{mode:string,extras:int,cost:float,error:string,picks:array<int,string>}
 */
function mankai_portal_gallery_upsell_quote( $gallery, array $images, $mode ) {
	$gallery_id = absint( is_array( $gallery ) ? ( $gallery['ID'] ?? 0 ) : 0 );
	$config     = function_exists( 'mankai_portal_get_upsell_config' ) ? mankai_portal_get_upsell_config( (int) ( $gallery['session_id'] ?? 0 ), $gallery_id ) : array();
	$included   = function_exists( 'mankai_portal_resolve_included_images_for_gallery' ) ? (int) mankai_portal_resolve_included_images_for_gallery( $gallery ) : 0;
	$quote      = array(
		'mode'   => 'per_photo',
		'extras' => 0,
		'cost'   => 0.0,
		'error'  => '',
		'picks'  => array(),
	);

	if ( 'whole_gallery' === $mode ) {
		$offer = mankai_portal_gallery_whole_offer( $config, $included, function_exists( 'mankai_portal_gallery_photo_count' ) ? mankai_portal_gallery_photo_count( $images ) : count( $images ) ); // Photos only: videos aren't part of the whole gallery.
		if ( ! $offer ) {
			$quote['error'] = __( 'The price for the whole gallery isn’t available any more. Refresh the page to see your options.', 'mankai-crm' );
			return $quote;
		}
		$quote['mode']   = 'whole_gallery';
		$quote['extras'] = $offer['extras'];
		$quote['cost']   = function_exists( 'mankai_portal_calc_upsell_charge' ) ? (float) mankai_portal_calc_upsell_charge( $offer['extras'], $config, 'whole_gallery' ) : $offer['price'];
		return $quote;
	}

	// An empty submission gives staff nothing to edit, so it is not a submission.
	$picked = count( array_filter( array_column( $images, 'client_selected' ) ) );
	if ( $picked < 1 ) {
		$quote['error'] = __( 'Choose at least one photo before you submit.', 'mankai-crm' );
		return $quote;
	}
	$quote['extras'] = ( $included > 0 && $picked > $included ) ? $picked - $included : 0;

	$cap_mode = isset( $config['extras_cap_mode'] ) ? sanitize_key( (string) $config['extras_cap_mode'] ) : 'off';
	if ( 'hard' === $cap_mode && $included > 0 && function_exists( 'mankai_portal_get_selection_extras_max_count' ) ) {
		$max_extra = (int) mankai_portal_get_selection_extras_max_count( $included );
		if ( $quote['extras'] > $max_extra ) {
			$quote['error'] = sprintf(
				/* translators: 1: max extra photos, 2: max total selections */
				__( 'You can select at most %1$d extra photos beyond your included amount (%2$d total).', 'mankai-crm' ),
				$max_extra,
				$included + $max_extra
			);
			return $quote;
		}
	}

	$quote['cost']  = function_exists( 'mankai_portal_calc_upsell_charge' )
		? (float) mankai_portal_calc_upsell_charge( $quote['extras'], $config, 'per_photo' )
		: round( $quote['extras'] * (float) ( $config['per_photo_rate'] ?? 0 ), 2 );
	$quote['picks'] = mankai_portal_gallery_picked_keys( $images );
	return $quote;
}

/**
 * A photo's key in a snapshot of the picks: its attachment, else its blob (the row a heart changes,
 * mankai_gallery_set_image_selection()).
 *
 * @param array<string,mixed> $img Gallery image.
 * @return string
 */
function mankai_portal_gallery_pick_key( $img ) {
	$attachment_id = absint( $img['attachment_id'] ?? 0 );
	return $attachment_id ? 'a' . $attachment_id : 'b' . absint( $img['blob_id'] ?? 0 );
}

/**
 * The keys of the photos picked right now.
 *
 * @param array<int,array<string,mixed>> $images Gallery images.
 * @return array<int,string>
 */
function mankai_portal_gallery_picked_keys( array $images ) {
	$keys = array();
	foreach ( $images as $img ) {
		if ( ! empty( $img['client_selected'] ) ) {
			$keys[] = mankai_portal_gallery_pick_key( $img );
		}
	}
	return $keys;
}

/**
 * The name on the Stripe or PayPal payment.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $mode       per_photo or whole_gallery.
 * @return string
 */
function mankai_portal_sel_extras_item_name( $gallery_id, $mode ) {
	if ( 'whole_gallery' === $mode ) {
		/* translators: %s: gallery title */
		return sprintf( __( 'Whole gallery - %s', 'mankai-crm' ), get_the_title( $gallery_id ) );
	}
	/* translators: %s: gallery title */
	return sprintf( __( 'Additional image selections - %s', 'mankai-crm' ), get_the_title( $gallery_id ) );
}

/**
 * The payment record's title (staff see it in Payment records).
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $mode       per_photo or whole_gallery.
 * @return string
 */
function mankai_portal_sel_extras_record_title( $gallery_id, $mode ) {
	/* translators: %s: gallery title */
	$title = 'whole_gallery' === $mode ? __( 'Whole Gallery - %s', 'mankai-crm' ) : __( 'Additional Selections - %s', 'mankai-crm' );
	return sprintf( $title, get_the_title( $gallery_id ) );
}

/**
 * The payment record's note (the client sees it in their payments, staff in Payment records).
 *
 * @param int    $gallery_id Gallery post ID.
 * @param int    $count      Photos beyond the package.
 * @param string $mode       per_photo or whole_gallery.
 * @return string
 */
function mankai_portal_sel_extras_record_note( $gallery_id, $count, $mode ) {
	if ( 'whole_gallery' === $mode ) {
		/* translators: %s: gallery title */
		return sprintf( __( 'Whole gallery: every image in "%s"', 'mankai-crm' ), get_the_title( $gallery_id ) );
	}
	/* translators: 1: number of extra images, 2: gallery title */
	return sprintf( __( '%1$d additional images for gallery "%2$s"', 'mankai-crm' ), (int) $count, get_the_title( $gallery_id ) );
}

/**
 * Makes the picks what a captured payment bought, before they are sent: every photo for the whole
 * gallery; for extra photos, exactly the photos picked when that checkout started ($paid). Photos
 * picked after it started (in another tab) are un-picked, and photos un-picked since are picked
 * again, since they were paid for; notes stay. What changed is kept on the gallery for the notice
 * after payment (mankai_portal_gallery_extras_paid_toast()). Runs only after the payment is recorded,
 * never when checkout starts, so a cancelled or failed payment leaves the picks as they were. A
 * checkout with no snapshot (started before 2026-09-27) leaves them as they are.
 *
 * @param int                    $gallery_id Gallery post ID.
 * @param string                 $mode       per_photo or whole_gallery.
 * @param array<int,string>|null $paid       Photo keys picked when the checkout started (mankai_portal_gallery_picked_keys()).
 * @return void
 */
function mankai_portal_gallery_apply_purchase( $gallery_id, $mode, $paid ) {
	if ( 'whole_gallery' === $mode ) {
		mankai_portal_gallery_set_picks( $gallery_id, null );
		update_post_meta( $gallery_id, 'mankai_selections_whole_gallery', 1 );
		return;
	}
	if ( ! is_array( $paid ) || ! $paid ) {
		return;
	}
	$changed = mankai_portal_gallery_set_picks( $gallery_id, $paid );
	if ( $changed['added'] || $changed['removed'] ) {
		update_post_meta(
			$gallery_id,
			'_mankai_sel_extras_adjusted',
			array(
				'dropped'  => $changed['removed'],
				'restored' => $changed['added'],
			)
		);
	}
}

/**
 * Sets which photos are picked, keeping the client's notes: every photo, or exactly the ones listed.
 *
 * @param int                    $gallery_id Gallery post ID.
 * @param array<int,string>|null $keys       Photo keys (mankai_portal_gallery_pick_key()) to pick, or null for every photo.
 * @return array{added:int,removed:int} Photos picked and un-picked.
 */
function mankai_portal_gallery_set_picks( $gallery_id, $keys ) {
	$gallery_id = absint( $gallery_id );
	$images     = $gallery_id && function_exists( 'mankai_portal_get_gallery_images' ) ? (array) mankai_portal_get_gallery_images( $gallery_id ) : array();
	// Same storage rule as a heart (mankai_portal_ajax_gallery_toggle_select()): migrated galleries change one row at a time.
	$by_row  = function_exists( 'mankai_gallery_is_migrated' ) && mankai_gallery_is_migrated( $gallery_id ) && function_exists( 'mankai_gallery_set_image_selection' );
	$keep    = null === $keys ? null : array_flip( array_map( 'strval', (array) $keys ) );
	$changed = array(
		'added'   => 0,
		'removed' => 0,
	);
	// Videos are never picked, the whole gallery included (media-kind.php).
	$videos = function_exists( 'mankai_gallery_images_split' ) ? array_column( mankai_gallery_images_split( $images )['videos'], 'blob_id' ) : array();
	foreach ( $images as $i => $img ) {
		$pick = ( null === $keep || isset( $keep[ mankai_portal_gallery_pick_key( $img ) ] ) ) && ! in_array( $img['blob_id'] ?? null, $videos, true );
		if ( ! empty( $img['client_selected'] ) === $pick ) {
			continue;
		}
		$images[ $i ]['client_selected'] = $pick ? 1 : 0;
		++$changed[ $pick ? 'added' : 'removed' ];
		if ( $by_row ) {
			mankai_gallery_set_image_selection( $gallery_id, absint( $img['attachment_id'] ?? 0 ), $pick, null, absint( $img['blob_id'] ?? 0 ) );
		}
	}
	if ( ( $changed['added'] || $changed['removed'] ) && ! $by_row && function_exists( 'mankai_portal_save_gallery_images' ) ) {
		mankai_portal_save_gallery_images( $gallery_id, $images );
	}
	return $changed;
}

/**
 * Keeps the photos a Stripe checkout for extra photos pays for with the gallery's pending row, by
 * checkout session: a client can start more than one, and the one paid is the one that counts. The
 * latest five are kept (an older one paid then leaves the picks as they are); the row goes once the
 * payment is recorded (mankai_pi_stripe_done_set()).
 *
 * @param string            $token Pending-row token (gallery id _ client id).
 * @param string            $cs_id Checkout Session id.
 * @param array<int,string> $picks Photo keys picked now.
 * @return void
 */
function mankai_portal_sel_extras_stripe_keep_picks( $token, $cs_id, array $picks ) {
	if ( '' === (string) $cs_id || ! $picks || ! function_exists( 'mankai_pi_stripe_pending_get' ) || ! function_exists( 'mankai_pi_stripe_pending_put' ) ) {
		return;
	}
	$row                     = mankai_pi_stripe_pending_get( 'sel_extras', $token );
	$kept                    = is_array( $row['picks_by_session'] ?? null ) ? $row['picks_by_session'] : array();
	$kept[ (string) $cs_id ] = array_values( $picks );
	mankai_pi_stripe_pending_put( 'sel_extras', $token, array( 'picks_by_session' => array_slice( $kept, -5, null, true ) ) );
}

/**
 * What a paid Stripe checkout for photos beyond the package bought: the choice, photo count, price
 * and currency the session was created with (its metadata, which mankai_pi_stripe_session_is_for() ties
 * to this gallery and client), and the photos picked when it started (kept by session in the
 * pending row, mankai_portal_sel_extras_stripe_keep_picks()). A client can start more than one checkout,
 * and the pending row and the checkout hint remember only the latest numbers, so they stand in only
 * for a session made without them.
 *
 * @param array<string,mixed>      $session Checkout Session from the Stripe API.
 * @param array<string,mixed>|null $pending The gallery's pending row (mankai_pi_stripe_pending_get()).
 * @param mixed                    $hint    The checkout hint transient.
 * @return array<string,mixed>|null upsell_mode, extras_count, extras_cost, currency and picks (null when
 *                                  the session has no snapshot); null when nothing has the numbers.
 */
function mankai_portal_sel_extras_stripe_paid_for( $session, $pending, $hint ) {
	$meta = is_array( $session['metadata'] ?? null ) ? $session['metadata'] : array();
	$rows = array(
		array(
			'upsell_mode'  => sanitize_key( (string) ( $meta['upsell_mode'] ?? '' ) ),
			'extras_count' => absint( $meta['extras_count'] ?? 0 ),
			'extras_cost'  => (float) ( $meta['extras_cost'] ?? 0 ),
			'currency'     => $meta['currency'] ?? ( $session['currency'] ?? mankai_portal_get_default_currency() ),
		),
		$pending,
		$hint,
	);
	foreach ( $rows as $row ) {
		if ( is_array( $row ) && absint( $row['extras_count'] ?? 0 ) > 0 && (float) ( $row['extras_cost'] ?? 0 ) > 0 ) {
			$row['picks'] = $pending['picks_by_session'][ (string) ( $session['id'] ?? '' ) ] ?? null;
			return $row;
		}
	}
	return null;
}

/**
 * The PayPal order context that lets a payment already recorded for an order finish unlocking this
 * gallery, or null. That's needed when the request that recorded it stopped before the unlock: the
 * next return or webhook for the order finishes it. The order id comes from the return URL, and any
 * PayPal payment has one (an invoice's too), so only this client's payment for extra photos counts,
 * and only while its order's context still names this gallery and client. The context is deleted
 * only after a finished unlock.
 *
 * @param int    $payment_id Payment record found for the order.
 * @param string $order_id   PayPal order id.
 * @param int    $gallery_id Gallery from the request.
 * @param int    $user_id    Client.
 * @return array<string,mixed>|null The order's context, which says what was bought.
 */
function mankai_portal_sel_extras_paypal_recovery_ctx( $payment_id, $order_id, $gallery_id, $user_id ) {
	$payment_id = absint( $payment_id );
	if ( ! $payment_id || 'selection_extras' !== (string) get_post_meta( $payment_id, 'mankai_payment_category', true )
		|| absint( get_post_meta( $payment_id, 'mankai_client_user_id', true ) ) !== absint( $user_id )
		|| ! function_exists( 'mankai_pi_paypal_order_ctx_get' ) || ! function_exists( 'mankai_portal_sel_extras_paypal_assert_ctx_for_request' ) ) {
		return null;
	}
	$ctx = mankai_pi_paypal_order_ctx_get( $order_id );
	return true === mankai_portal_sel_extras_paypal_assert_ctx_for_request( $ctx, $order_id, $gallery_id, $user_id ) ? $ctx : null;
}
