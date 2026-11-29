<?php
/**
 * Gift cards and coupons that belong to a person.
 *
 * Both live in one option each (a list of arrays). A gift card is tied to a person three ways: the
 * account that bought it, the account it is bound to, and the email address it was bought for. A
 * coupon is tied to the account it is assigned to.
 *
 * Export lists them (the gift card code is masked). Erase keeps every gift card with its balance,
 * because that balance is money the studio owes, and removes only the person's own details on it:
 * the recipient address when it is theirs, and the gift message when they bought the card. A card
 * can belong to two people (one bought it for the other), and the other person's address or message
 * stays. A coupon assigned to the person is switched off rather than unassigned, since an
 * unassigned coupon is open to everyone.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_privacy_load( 'subject.php' );
mankai_privacy_load( 'export-format.php' );

/**
 * Whether a gift card is the person's: bought by them, bound to them or bought for their address.
 *
 * @param array<string,mixed> $card    Stored card.
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @return bool
 */
function mankai_privacy_gift_card_is_theirs( array $card, array $subject ) {
	$user = (int) $subject['user_id'];
	if ( $user > 0 && ( (int) ( $card['purchased_by'] ?? 0 ) === $user || (int) ( $card['bound_user'] ?? 0 ) === $user ) ) {
		return true;
	}
	return '' !== $subject['email'] && strtolower( trim( (string) ( $card['purchased_for'] ?? '' ) ) ) === $subject['email'];
}

/**
 * The fields of a gift card that are the person's own: the recipient address when it is theirs, and
 * the gift message when they bought the card (the buyer wrote it). The other person's field is not.
 *
 * @param array<string,mixed> $card    Stored card.
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @return string[] Field names.
 */
function mankai_privacy_gift_card_own_fields( array $card, array $subject ) {
	$fields = array();
	if ( '' !== $subject['email'] && strtolower( trim( (string) ( $card['purchased_for'] ?? '' ) ) ) === $subject['email'] ) {
		$fields[] = 'purchased_for';
	}
	if ( $subject['user_id'] > 0 && (int) ( $card['purchased_by'] ?? 0 ) === (int) $subject['user_id'] ) {
		$fields[] = 'gift_message';
	}
	return $fields;
}

/**
 * A gift card code with all but the last four characters hidden.
 *
 * @param string $code Card code.
 * @return string
 */
function mankai_privacy_mask_code( $code ) {
	$code = (string) $code;
	return strlen( $code ) <= 4 ? $code : str_repeat( '*', strlen( $code ) - 4 ) . substr( $code, -4 );
}

/**
 * The gift cards and coupons export.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page; everything fits on the first.
 * @return array{data:array<int,array<string,mixed>>,done:bool}
 */
function mankai_privacy_export_gift_cards( $email, $page ) {
	unset( $page );
	$subject = mankai_privacy_subject( $email );
	$items   = array();
	foreach ( (array) get_option( 'mankai_portal_gift_cards', array() ) as $card ) {
		if ( ! is_array( $card ) || ! mankai_privacy_gift_card_is_theirs( $card, $subject ) ) {
			continue;
		}
		$card['code'] = mankai_privacy_mask_code( (string) ( $card['code'] ?? '' ) );
		$history      = array();
		foreach ( (array) ( $card['history'] ?? array() ) as $use ) {
			$history[] = trim( ( $use['date'] ?? '' ) . ' ' . ( $use['amount'] ?? '' ) . ' ' . ( function_exists( 'mankai_gc_history_text' ) ? mankai_gc_history_text( (string) ( $use['description'] ?? '' ) ) : (string) ( $use['description'] ?? '' ) ) );
		}
		$card['history'] = implode( '; ', $history );
		$items[]         = array(
			'group_id'    => 'mankai-gift-cards',
			'group_label' => __( 'Mankai gift cards', 'mankai-crm' ),
			'item_id'     => 'mankai-gift-card-' . (string) ( $card['id'] ?? count( $items ) ),
			'data'        => mankai_privacy_row_rows(
				$card,
				array(
					'code'           => __( 'Card', 'mankai-crm' ),
					'original_value' => __( 'Original value', 'mankai-crm' ),
					'balance'        => __( 'Balance', 'mankai-crm' ),
					'currency'       => __( 'Currency', 'mankai-crm' ),
					'purchased_for'  => __( 'Bought for', 'mankai-crm' ),
					'gift_message'   => __( 'Message', 'mankai-crm' ),
					'created_at'     => __( 'Created', 'mankai-crm' ),
					'activated_at'   => __( 'First used', 'mankai-crm' ),
					'history'        => __( 'Uses', 'mankai-crm' ),
				),
				array(
					'created_at'   => false,
					'activated_at' => false,
				)
			),
		);
	}
	foreach ( (array) get_option( 'mankai_portal_coupons', array() ) as $coupon ) {
		if ( ! is_array( $coupon ) || ! $subject['user_id'] || (int) ( $coupon['assigned_user'] ?? 0 ) !== $subject['user_id'] ) {
			continue;
		}
		$items[] = array(
			'group_id'    => 'mankai-coupons',
			'group_label' => __( 'Mankai coupons', 'mankai-crm' ),
			'item_id'     => 'mankai-coupon-' . (string) ( $coupon['id'] ?? count( $items ) ),
			'data'        => mankai_privacy_row_rows(
				$coupon,
				array(
					'code'         => __( 'Code', 'mankai-crm' ),
					'discount_pct' => __( 'Discount (%)', 'mankai-crm' ),
					'applies_to'   => __( 'Applies to', 'mankai-crm' ),
					'used_count'   => __( 'Times used', 'mankai-crm' ),
					'created_at'   => __( 'Created', 'mankai-crm' ),
				),
				array( 'created_at' => false )
			),
		);
	}
	return array(
		'data' => $items,
		'done' => true,
	);
}

/**
 * Runs a change to one of the option lists while holding the lock the checkout code uses.
 *
 * @param string   $lock     Lock name.
 * @param callable $callback Does the work.
 * @return bool Whether the work ran.
 */
function mankai_privacy_with_lock( $lock, $callback ) {
	if ( ! function_exists( 'mankai_portal_lock_acquire' ) ) {
		call_user_func( $callback );
		return true;
	}
	for ( $try = 0; $try < 10; $try++ ) {
		if ( mankai_portal_lock_acquire( $lock, 15 ) ) {
			try {
				call_user_func( $callback );
			} finally {
				mankai_portal_lock_release( $lock );
			}
			return true;
		}
		usleep( 50000 );
	}
	return false;
}

/**
 * Takes the person's own details (see mankai_privacy_gift_card_own_fields()) off their gift cards.
 *
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @return array{matched:int,changed:int}
 */
function mankai_privacy_erase_gift_card_rows( array $subject ) {
	$counts = array(
		'matched' => 0,
		'changed' => 0,
	);
	mankai_privacy_with_lock(
		defined( 'MANKAI_GC_STORE_LOCK' ) ? MANKAI_GC_STORE_LOCK : 'mankai_gc_store',
		static function () use ( $subject, &$counts ) {
			wp_cache_delete( 'mankai_portal_gift_cards', 'options' );
			$cards = (array) get_option( 'mankai_portal_gift_cards', array() );
			foreach ( $cards as $i => $card ) {
				if ( ! is_array( $card ) || ! mankai_privacy_gift_card_is_theirs( $card, $subject ) ) {
					continue;
				}
				++$counts['matched'];
				$changed = false;
				foreach ( mankai_privacy_gift_card_own_fields( $card, $subject ) as $field ) {
					if ( '' !== (string) ( $card[ $field ] ?? '' ) ) {
						$cards[ $i ][ $field ] = '';
						$changed               = true;
					}
				}
				$counts['changed'] += $changed ? 1 : 0;
			}
			if ( $counts['changed'] ) {
				update_option( 'mankai_portal_gift_cards', $cards, false );
			}
		}
	);
	return $counts;
}

/**
 * Switches off the coupons assigned to the person.
 *
 * @param int $user_id Account id.
 * @return int Coupons switched off.
 */
function mankai_privacy_erase_coupon_rows( $user_id ) {
	$switched = 0;
	if ( ! $user_id ) {
		return 0;
	}
	mankai_privacy_with_lock(
		defined( 'MANKAI_COUPON_LOCK_NAME' ) ? MANKAI_COUPON_LOCK_NAME : 'coupon_list',
		static function () use ( $user_id, &$switched ) {
			wp_cache_delete( 'mankai_portal_coupons', 'options' );
			$coupons = (array) get_option( 'mankai_portal_coupons', array() );
			foreach ( $coupons as $i => $coupon ) {
				if ( is_array( $coupon ) && (int) ( $coupon['assigned_user'] ?? 0 ) === $user_id && ! empty( $coupon['active'] ) ) {
					$coupons[ $i ]['active'] = false;
					++$switched;
				}
			}
			if ( $switched ) {
				update_option( 'mankai_portal_coupons', $coupons, false );
			}
		}
	);
	return $switched;
}

/**
 * The gift cards and coupons erase.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page; everything is done on the first.
 * @return array<string,mixed>
 */
function mankai_privacy_erase_gift_cards( $email, $page ) {
	unset( $page );
	$subject = mankai_privacy_subject( $email );
	if ( $subject['staff'] ) {
		return mankai_privacy_refuse_staff();
	}
	$cards    = mankai_privacy_erase_gift_card_rows( $subject );
	$switched = mankai_privacy_erase_coupon_rows( $subject['user_id'] );
	$messages = array();
	if ( $cards['matched'] ) {
		$messages[] = __( 'Gift cards were kept with their balances, because a balance is money the studio owes. This person\'s own details on them were removed: the recipient email address when it was theirs, and the gift message when they bought the card. Another person\'s address or message on the same card was left.', 'mankai-crm' );
	}
	if ( $switched ) {
		$messages[] = __( 'Coupons assigned to this person were switched off.', 'mankai-crm' );
	}
	return mankai_privacy_erase_result( (bool) ( $cards['changed'] || $switched ), (bool) $cards['matched'], $messages, true );
}
