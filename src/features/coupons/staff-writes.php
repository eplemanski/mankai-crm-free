<?php
/**
 * A coupon saved or deleted from the staff screens: the checks and the writes that the admin-ajax handlers
 * (mankai_coupon_ajax_save() and mankai_coupon_ajax_delete(), domain.php) and the browser-drawn Coupons screen's
 * resource (src/app/resources/coupons.php) both run, so the two can never save differently. Each caller checks the
 * finance permission and its own nonce first, and reads its request into the fields below with its own sanitizers.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Create a coupon (no id) or change one: on a studio without the Sessions module every coupon applies to "both"; a
 * code another coupon already has is refused; the list's lock being busy is refused.
 *
 * @param string              $id   The coupon's id, or '' for a new one.
 * @param array<string,mixed> $data code, discount_pct (float), applies_to, max_uses, assigned_user (int), active (bool).
 * @return array{ok:bool,message:string,id:string,created:bool,reason:string} The handler's message; id is the
 *                                                                          coupon's; reason, when refused: `code` (no
 *                                                                          letter or digit in it), `taken` (the code)
 *                                                                          or `busy` (the list's lock).
 */
function mankai_coupon_staff_save( $id, array $data ) {
	$id = (string) $id;
	// Developer mode: no per-target restriction; store as "both" so discounts apply regardless of payment mode.
	if ( ! mankai_coupon_show_applies_to_field() ) {
		$data['applies_to'] = 'both';
	}
	$out = array(
		'ok'      => false,
		'message' => __( 'Could not save the coupon. Please try again.', 'mankai-crm' ),
		'id'      => $id,
		'created' => '' === $id,
		'reason'  => 'busy',
	);
	// The code as it is stored: letters, digits, - and _ only. One made of anything else would be stored empty.
	$data['code'] = mankai_coupon_sanitize( $data )['code'];
	if ( '' === $data['code'] ) {
		$out['message'] = __( 'Use letters, numbers, - or _ in the coupon code.', 'mankai-crm' );
		$out['reason']  = 'code';
		return $out;
	}
	$existing_code = mankai_coupon_find_by_code( $data['code'] );
	if ( $existing_code && ( $existing_code['id'] ?? '' ) !== $id ) {
		$out['message'] = __( 'A coupon with that code already exists.', 'mankai-crm' );
		$out['reason']  = 'taken';
		return $out;
	}
	if ( '' !== $id ) {
		$out['ok'] = mankai_coupon_update( $id, $data );
	} else {
		$out['id'] = mankai_coupon_create( $data );
		$out['ok'] = '' !== $out['id'];
	}
	if ( $out['ok'] ) {
		$out['message'] = $out['created'] ? __( 'Coupon created.', 'mankai-crm' ) : __( 'Coupon updated.', 'mankai-crm' );
		$out['reason']  = '';
	}
	return $out;
}

/**
 * Delete a coupon from the staff list: hidden for the Undo window where Undo works (delete-undo.php).
 *
 * @param string $id The coupon's id.
 * @return array{ok:bool,message:string,undo:array<string,mixed>|null} The handler's message, and the Undo offer.
 */
function mankai_coupon_staff_delete( $id ) {
	$id = (string) $id;
	if ( '' === $id ) {
		return array(
			'ok'      => false,
			'message' => __( 'Missing coupon ID.', 'mankai-crm' ),
			'undo'    => null,
		);
	}
	$result = mankai_coupon_delete_with_undo( $id );
	return array(
		'ok'      => (bool) $result['ok'],
		'message' => $result['ok'] ? __( 'Coupon deleted.', 'mankai-crm' ) : __( 'Could not delete the coupon. Please try again.', 'mankai-crm' ),
		'undo'    => $result['ok'] ? $result['undo'] : null,
	);
}
