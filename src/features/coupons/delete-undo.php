<?php
/**
 * Deleting a coupon, and taking it back (src/shared/undo-delete.php).
 *
 * Every coupon is a row in one option, with its used_count. Delete session-style would remove the row and lose that
 * count, so the row stays and is hidden instead: it gets a `deleted_at` stamp, and mankai_coupon_get_all() (the
 * lists, the code check, checkout) no longer returns it, so it cannot be listed or redeemed while the Undo toast
 * counts down. The writers read the whole stored list (mankai_coupon_get_all_stored()), so a checkout that was
 * already running still returns its reserved use to the same row, and no other save can drop it. Undo removes the
 * stamp: the coupon is back with its id, its code, its settings and its used count, exactly as it was, unless a
 * new coupon took its code meanwhile, which refuses the Undo. When the window closes the row is removed for good.
 * No message leaves the studio for a coupon delete, so there is nothing to hold back.
 *
 * Needs the finances permission, as the delete did.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_undo_kinds', 'mankai_coupon_undo_kinds' );

/**
 * Add the coupon kind to the kinds Undo can restore.
 *
 * @param array<string,array<string,mixed>> $kinds Registered kinds.
 * @return array<string,array<string,mixed>>
 */
function mankai_coupon_undo_kinds( $kinds ) {
	$kinds['coupon'] = array(
		'can'      => static function () {
			return mankai_portal_user_can_manage_finance();
		},
		'restore'  => 'mankai_coupon_undo_restore',
		'finalize' => 'mankai_coupon_undo_finalize',
	);
	return $kinds;
}

/**
 * Delete a coupon from the staff list: hidden for the Undo window where undo works, removed at once where it does not.
 *
 * @param string $id Coupon id.
 * @return array{ok:bool,undo:array<string,mixed>|null} Whether it is gone from the list, and the Undo offer.
 */
function mankai_coupon_delete_with_undo( $id ) {
	$id = (string) $id;
	if ( ! mankai_undo_available() ) {
		return array(
			'ok'   => mankai_coupon_delete( $id ),
			'undo' => null,
		);
	}
	if ( ! mankai_coupon_acquire_lock() ) {
		return array(
			'ok'   => false,
			'undo' => null,
		);
	}
	$all   = mankai_coupon_get_all_stored();
	$found = false;
	foreach ( $all as &$coupon ) {
		if ( ( $coupon['id'] ?? '' ) === $id && empty( $coupon['deleted_at'] ) ) {
			$coupon['deleted_at'] = time();
			$found                = true;
			break;
		}
	}
	unset( $coupon );
	if ( $found ) {
		mankai_coupon_save_all( $all );
	}
	mankai_coupon_release_lock();
	return array(
		'ok'   => true,
		'undo' => $found ? mankai_undo_register( 'coupon', array( $id ), array(), __( 'Coupon deleted', 'mankai-crm' ) ) : null,
	);
}

/**
 * Bring a deleted coupon back: the stamp comes off and the row, with its id, settings and used count, is listed again.
 *
 * @param array<string,mixed> $record The undo record.
 * @return array<string,mixed>|WP_Error
 */
function mankai_coupon_undo_restore( array $record ) {
	$id = (string) reset( $record['ids'] );
	if ( ! mankai_coupon_acquire_lock() ) {
		return new WP_Error( 'undo_busy', __( 'The coupon list is busy. Try again in a moment.', 'mankai-crm' ) );
	}
	$all   = mankai_coupon_get_all_stored();
	$index = null;
	foreach ( $all as $i => $coupon ) {
		if ( ( $coupon['id'] ?? '' ) === $id ) {
			$index = $i;
			break;
		}
	}
	$out = new WP_Error( 'undo_missing', __( 'This can’t be undone anymore.', 'mankai-crm' ) );
	if ( null !== $index && empty( $all[ $index ]['deleted_at'] ) ) {
		$out = array( 'message' => __( 'Coupon restored.', 'mankai-crm' ) ); // Already listed: nothing to do.
	} elseif ( null !== $index ) {
		$taken = mankai_coupon_find_by_code( (string) ( $all[ $index ]['code'] ?? '' ) );
		if ( null !== $taken ) {
			/* translators: %s: the coupon code. */
			$out = new WP_Error( 'undo_code_taken', sprintf( __( 'Can’t undo. Another coupon uses the code %s now.', 'mankai-crm' ), (string) $all[ $index ]['code'] ) );
		} else {
			unset( $all[ $index ]['deleted_at'] );
			mankai_coupon_save_all( $all );
			$out = array( 'message' => __( 'Coupon restored.', 'mankai-crm' ) );
		}
	}
	mankai_coupon_release_lock();
	return $out;
}

/**
 * The window closed: remove the hidden row for good (a coupon that was restored is left alone).
 *
 * @param array<string,mixed> $record The undo record.
 * @return false|null False when the list was busy: the core tries again at the next sweep.
 */
function mankai_coupon_undo_finalize( array $record ) {
	$id = (string) reset( $record['ids'] );
	if ( ! mankai_coupon_acquire_lock() ) {
		return false;
	}
	$kept = array();
	foreach ( mankai_coupon_get_all_stored() as $coupon ) {
		if ( ! ( ( $coupon['id'] ?? '' ) === $id && ! empty( $coupon['deleted_at'] ) ) ) {
			$kept[] = $coupon;
		}
	}
	mankai_coupon_save_all( $kept );
	mankai_coupon_release_lock();
	return null;
}
