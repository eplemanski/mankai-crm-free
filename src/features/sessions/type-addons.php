<?php
/**
 * Structured session type add-ons (booking + display).
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/type-picker-keys.php';

/**
 * Whether a module supplies session add-ons on this site: the catalog editor on a session type, the booking step,
 * adding or changing add-ons on a session. The add-ons module (src/pro/session-addons/) answers yes while it is
 * loaded; without it none of those screens exist and nothing says they are missing. A stored catalog is never
 * deleted, and add-ons already booked keep showing and counting in the session's total.
 *
 * @return bool
 */
function mankai_session_addons_offered() {
	return true === apply_filters( 'mankai_portal_session_addons_offered', false );
}

/**
 * Keep a session type's stored add-on catalog when no module edits it.
 *
 * The catalog's editor is the add-ons module's, so without it the form posts no add-on rows. The save would read
 * that silence as "cleared" and wipe the catalog; this carries the stored one over instead.
 *
 * @param array<string, mixed> $clean  Sanitized row about to be written.
 * @param array<string, mixed> $stored Row currently on the option ( empty for a new type ).
 * @return array<string, mixed>
 */
function mankai_portal_session_type_carry_addon_catalog( array $clean, array $stored ) {
	if ( ! mankai_session_addons_offered() ) {
		$clean['addon_items'] = isset( $stored['addon_items'] ) && is_array( $stored['addon_items'] )
			? $stored['addon_items']
			: array();
	}
	return $clean;
}

/**
 * Slug a session-type display name the same way the editor JS does.
 *
 * @param string $label Display name.
 * @return string Non-empty sanitize_key slug (fallback session_type).
 */
function mankai_portal_session_type_key_from_label( $label ) {
	$slug = strtolower( (string) $label );
	$slug = (string) preg_replace( '/[^a-z0-9]+/', '_', $slug );
	$slug = trim( $slug, '_' );
	$key  = sanitize_key( $slug );
	return '' !== $key ? $key : 'session_type';
}

/**
 * Pick a session-type key that is not already used.
 *
 * @param string                           $desired         Preferred key or label.
 * @param array<int, array<string, mixed>> $existing_types  Current rows.
 * @param string                           $ignore_key      Key allowed to collide (the row being edited).
 * @return string
 */
function mankai_portal_session_type_unique_key( $desired, $existing_types, $ignore_key = '' ) {
	$base = sanitize_key( (string) $desired );
	if ( '' === $base ) {
		$base = mankai_portal_session_type_key_from_label( (string) $desired );
	}
	$ignore_key = sanitize_key( (string) $ignore_key );
	$used       = array();
	if ( is_array( $existing_types ) ) {
		foreach ( $existing_types as $t ) {
			if ( ! is_array( $t ) ) {
				continue;
			}
			$k = sanitize_key( (string) ( $t['key'] ?? '' ) );
			if ( '' === $k || $k === $ignore_key ) {
				continue;
			}
			$used[ $k ] = true;
		}
	}
	if ( ! isset( $used[ $base ] ) ) {
		return $base;
	}
	$i = 2;
	while ( isset( $used[ $base . '_' . $i ] ) ) {
		++$i;
	}
	return $base . '_' . $i;
}

/**
 * Insert or replace a session type. An empty $orig_key never matches a row
 * (create must append, even if a broken row has a blank key).
 *
 * @param array<int, array<string, mixed>> $types    Current rows.
 * @param array<string, mixed>             $row      Sanitized row to store.
 * @param string                           $orig_key Key of the row being edited, or empty on create.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_session_types_upsert( $types, $row, $orig_key = '' ) {
	$types    = is_array( $types ) ? array_values( $types ) : array();
	$row      = is_array( $row ) ? $row : array();
	$orig_key = sanitize_key( (string) $orig_key );
	if ( '' !== $orig_key ) {
		foreach ( $types as $i => $t ) {
			if ( ! is_array( $t ) ) {
				continue;
			}
			if ( sanitize_key( (string) ( $t['key'] ?? '' ) ) === $orig_key ) {
				$types[ $i ] = $row;
				return array_values( $types );
			}
		}
	}
	$types[] = $row;
	return array_values( $types );
}

/**
 * All configured session type rows (from portal foundation settings).
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_get_session_types_list() {
	if ( ! function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		return array();
	}
	$settings = mankai_portal_get_portal_foundation_settings();
	$types    = isset( $settings['session_types'] ) && is_array( $settings['session_types'] ) ? $settings['session_types'] : array();
	return array_values( $types );
}

/**
 * Look up a single session type row by its key.
 *
 * @param string $key Session type key/slug.
 * @return array<string,mixed>|null
 */
function mankai_portal_get_session_type_by_key( $key ) {
	$key = sanitize_key( (string) $key );
	if ( '' === $key ) {
		return null;
	}
	foreach ( mankai_portal_get_session_types_list() as $st ) {
		if ( is_array( $st ) && sanitize_key( (string) ( $st['key'] ?? '' ) ) === $key ) {
			return $st;
		}
	}
	return null;
}

/**
 * Merged "included images" for a session type, tolerant of the legacy split
 * between `included_images`, `preset_included_images`, and `max_gallery_images`.
 *
 * @param array<string,mixed> $st Session type row.
 * @return int
 */
function mankai_portal_session_type_included_images( $st ) {
	if ( ! is_array( $st ) ) {
		return 0;
	}
	foreach ( array( 'included_images', 'preset_included_images', 'max_gallery_images' ) as $k ) {
		if ( isset( $st[ $k ] ) && (int) $st[ $k ] > 0 ) {
			return (int) $st[ $k ];
		}
	}
	return 0;
}

/**
 * Included image count for a booked session: the count it kept from its type
 * when booked, or its own once changed in Edit session details. Editing the
 * type later changes new bookings only (features/sessions/package-lock.php).
 * The old per-session `included_images` meta stays unused.
 *
 * @param int $session_id Session post ID.
 * @return int Zero means unlimited or not set.
 */
function mankai_portal_session_included_images( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 ) {
		return 0;
	}
	if ( function_exists( 'mankai_portal_session_package' ) ) {
		$package = mankai_portal_session_package( $session_id );
		return (int) ( $package['included_images'] ?? 0 );
	}
	$type_key = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) );
	$st       = ( $type_key && function_exists( 'mankai_portal_get_session_type_by_key' ) ) ? mankai_portal_get_session_type_by_key( $type_key ) : null;
	return is_array( $st ) ? mankai_portal_session_type_included_images( $st ) : 0;
}

/**
 * Sanitize a session type's per-type upsell override.
 *
 * @param array<string,mixed> $raw Raw upsell sub-array.
 * @return array{override:int,per_photo_rate:float,whole_gallery_enabled:int,whole_gallery_price:float,extras_cap_mode:string}
 */
function mankai_portal_sanitize_session_type_upsell( $raw ) {
	$raw = is_array( $raw ) ? $raw : array();

	$cap_raw  = isset( $raw['extras_cap_mode'] ) ? sanitize_key( (string) $raw['extras_cap_mode'] ) : 'off';
	$cap_mode = in_array( $cap_raw, array( 'off', 'hard', 'warn' ), true ) ? $cap_raw : 'off';

	$per_photo = $raw['per_photo_rate'] ?? 0;

	return array(
		'override'              => empty( $raw['override'] ) ? 0 : 1,
		'per_photo_rate'        => max( 0.0, (float) $per_photo ),
		'whole_gallery_enabled' => empty( $raw['whole_gallery_enabled'] ) ? 0 : 1,
		'whole_gallery_price'   => max( 0.0, (float) ( $raw['whole_gallery_price'] ?? 0 ) ),
		'extras_cap_mode'       => $cap_mode,
	);
}

/**
 * Deposit due at booking for a session type.
 *
 * Phase billing: first phase amount (never pay-in-full). `-1` means pay the full
 * session total at booking (base + selected add-ons). Otherwise a non-negative
 * dollar amount: fixed deposit/retainer; add-ons increase `total_amount` only, not this charge.
 *
 * @param array<string, mixed> $st Session type row.
 * @return float -1.0 for pay-in-full-at-booking, or >= 0 for fixed deposit.
 */
function mankai_portal_session_type_get_deposit_at_booking( $st ) {
	if ( ! is_array( $st ) ) {
		return 0.0;
	}
	if ( function_exists( 'mankai_portal_session_type_uses_phase_billing' ) && mankai_portal_session_type_uses_phase_billing( $st ) ) {
		return mankai_portal_session_type_first_phase_amount( $st );
	}
	if ( isset( $st['deposit_at_booking'] ) ) {
		$s = trim( (string) $st['deposit_at_booking'] );
		if ( '-1' === $s ) {
			return -1.0;
		}
		$f = function_exists( 'mankai_portal_to_float' ) ? mankai_portal_to_float( $s ) : (float) $s;
		return max( 0.0, $f );
	}
	$bpm = sanitize_key( (string) ( $st['booking_payment_mode'] ?? 'retainer' ) );
	if ( 'pay_in_full' === $bpm ) {
		return -1.0;
	}
	return (float) ( $st['retainer_amount'] ?? 0 );
}

/**
 * Normalize deposit_at_booking, booking_payment_mode, and retainer_amount together.
 *
 * @param array<string, mixed> $row Session type row (partial ok).
 * @return array<string, mixed>
 */
function mankai_portal_session_type_normalize_deposit_fields( array $row ) {
	$dep_raw = isset( $row['deposit_at_booking'] ) ? trim( (string) $row['deposit_at_booking'] ) : '';
	if ( '' === $dep_raw ) {
		$bpm     = sanitize_key( (string) ( $row['booking_payment_mode'] ?? 'retainer' ) );
		$dep_raw = ( 'pay_in_full' === $bpm ) ? '-1' : (string) ( $row['retainer_amount'] ?? '0' );
	}
	if ( '-1' === $dep_raw || 'full' === strtolower( $dep_raw ) ) {
		$row['deposit_at_booking']   = '-1';
		$row['booking_payment_mode'] = 'pay_in_full';
		$row['retainer_amount']      = function_exists( 'mankai_portal_sanitize_decimal' ) ? mankai_portal_sanitize_decimal( '0' ) : '0';
		$row['retainer_required']    = 0;
		return $row;
	}
	$amt = function_exists( 'mankai_portal_sanitize_decimal' ) ? mankai_portal_sanitize_decimal( $dep_raw ) : $dep_raw;
	$fv  = function_exists( 'mankai_portal_to_float' ) ? mankai_portal_to_float( (string) $amt ) : (float) $amt;
	if ( $fv < 0 ) {
		$row['deposit_at_booking']   = '-1';
		$row['booking_payment_mode'] = 'pay_in_full';
		$row['retainer_amount']      = function_exists( 'mankai_portal_sanitize_decimal' ) ? mankai_portal_sanitize_decimal( '0' ) : '0';
		$row['retainer_required']    = 0;
		return $row;
	}
	$row['deposit_at_booking']   = $amt;
	$row['booking_payment_mode'] = 'retainer';
	$row['retainer_amount']      = $amt;
	if ( function_exists( 'mankai_portal_to_float' ) && mankai_portal_to_float( (string) $amt ) > 0 ) {
		$row['retainer_required'] = 1;
	}
	return $row;
}

/**
 * Booking payment strategy for a session type (deposit vs pay full price at booking).
 *
 * @param array<string, mixed> $st Session type row.
 * @return string 'retainer'|'pay_in_full'
 */
function mankai_portal_session_type_get_booking_payment_mode( $st ) {
	if ( ! is_array( $st ) ) {
		return 'retainer';
	}
	if ( function_exists( 'mankai_portal_session_type_uses_phase_billing' ) && mankai_portal_session_type_uses_phase_billing( $st ) ) {
		return 'retainer';
	}
	if ( function_exists( 'mankai_portal_session_type_get_deposit_at_booking' ) ) {
		$d = mankai_portal_session_type_get_deposit_at_booking( $st );
		if ( $d < 0 ) {
			return 'pay_in_full';
		}
	}
	$mode = sanitize_key( (string) ( $st['booking_payment_mode'] ?? 'retainer' ) );
	return 'pay_in_full' === $mode ? 'pay_in_full' : 'retainer';
}

/**
 * Whether a gift card may apply remaining balance to the session invoice in the same booking submit
 * (after the checkout/deposit leg). Retainer bookings only charge the deposit at checkout; do not
 * auto-apply further GC to the full session total in this request (ledger timing made that charge
 * deposit + full session). Pay-in-full can use carry when GC only partially covers checkout.
 *
 * @param string $booking_payment_mode 'retainer'|'pay_in_full' (session type or session meta).
 */
function mankai_portal_booking_gc_may_carry_to_session_balance( $booking_payment_mode ) {
	return 'pay_in_full' === sanitize_key( (string) $booking_payment_mode );
}

/**
 * Whether the session type has any add-on with a price > 0.
 *
 * @param array<string, mixed> $st Session type row.
 * @return bool
 */
function mankai_portal_session_type_has_priced_addons( $st ) {
	if ( ! is_array( $st ) || empty( $st['addon_items'] ) || ! is_array( $st['addon_items'] ) ) {
		return false;
	}
	foreach ( $st['addon_items'] as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		if ( (float) ( $row['price'] ?? 0 ) > 0 ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether the session type defines any catalog add-on (labelled rows).
 *
 * @param array<string, mixed> $st Session type row.
 * @return bool
 */
function mankai_portal_session_type_has_addon_catalog( $st ) {
	if ( ! is_array( $st ) || empty( $st['addon_items'] ) || ! is_array( $st['addon_items'] ) ) {
		return false;
	}
	foreach ( $st['addon_items'] as $row ) {
		if ( is_array( $row ) && '' !== trim( (string) ( $row['label'] ?? '' ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Session type add-on catalog indexed by id.
 *
 * @param array<string, mixed>|null $st Session type row.
 * @return array<string, array<string, mixed>>
 */
function mankai_portal_session_type_addon_catalog_by_id( $st ) {
	$by_id = array();
	if ( ! is_array( $st ) || empty( $st['addon_items'] ) || ! is_array( $st['addon_items'] ) ) {
		return $by_id;
	}
	foreach ( $st['addon_items'] as $it ) {
		if ( ! is_array( $it ) || empty( $it['id'] ) ) {
			continue;
		}
		$by_id[ sanitize_key( (string) $it['id'] ) ] = $it;
	}
	return $by_id;
}

/**
 * Short effect hint for a booked add-on line (+30 min, +1 location, etc.).
 *
 * @param array<string, mixed> $catalog_row Type catalog row.
 * @param int                  $qty         Booked quantity.
 * @return string Empty when money-only or unknown.
 */
function mankai_portal_session_addon_effect_hint( $catalog_row, $qty ) {
	if ( ! is_array( $catalog_row ) ) {
		return '';
	}
	$qty    = max( 1, (int) $qty );
	$effect = mankai_portal_sanitize_session_type_addon_effect( $catalog_row['effect'] ?? '' );
	if ( 'extra_time' === $effect ) {
		$mins = max( 0, (int) ( $catalog_row['extra_minutes'] ?? 0 ) ) * $qty;
		if ( $mins <= 0 ) {
			return '';
		}
		$dur_lbl = function_exists( 'mankai_portal_st_duration_label' )
			? (string) mankai_portal_st_duration_label( $mins )
			: sprintf( '%d min', $mins );
		return '+' . $dur_lbl;
	}
	if ( 'extra_location' === $effect ) {
		return sprintf( '+%d location%s', $qty, $qty > 1 ? 's' : '' );
	}
	if ( 'extra_shooter' === $effect ) {
		return sprintf( '+%d shooter%s', $qty, $qty > 1 ? 's' : '' );
	}
	return '';
}

/**
 * Saved booking add-ons as display rows (label, qty, price, effect hint).
 *
 * @param int                       $session_id Session post ID.
 * @param array<string, mixed>|null $st         Session type row (for effect hints).
 * @param string                    $currency   Currency code; resolved from session when empty.
 * @return array<int, array{label:string,qty:int,price_fmt:string,effect_hint:string,line_total:float}>
 */
function mankai_portal_session_booking_addon_display_rows( $session_id, $st = null, $currency = '' ) {
	$session_id = absint( $session_id );
	if ( $session_id <= 0 ) {
		return array();
	}
	$raw = get_post_meta( $session_id, 'mankai_booking_addons', true );
	if ( ! $raw ) {
		return array();
	}
	$lines = json_decode( (string) $raw, true );
	if ( ! is_array( $lines ) ) {
		return array();
	}

	$by_id    = is_array( $st ) ? mankai_portal_session_type_addon_catalog_by_id( $st ) : array();
	$currency = '' !== (string) $currency ? (string) $currency : (string) get_post_meta( $session_id, 'mankai_currency', true );
	if ( '' === $currency ) {
		$currency = 'USD';
	}

	$rows = array();
	foreach ( $lines as $line ) {
		if ( ! is_array( $line ) ) {
			continue;
		}
		$label = trim( (string) ( $line['label'] ?? '' ) );
		if ( '' === $label ) {
			continue;
		}
		$qty        = max( 1, (int) ( $line['qty'] ?? 1 ) );
		$line_total = (float) ( $line['line_total'] ?? 0 );
		$id         = sanitize_key( (string) ( $line['id'] ?? '' ) );
		$catalog    = isset( $by_id[ $id ] ) ? $by_id[ $id ] : null;
		$effect     = $catalog ? mankai_portal_session_addon_effect_hint( $catalog, $qty ) : '';

		if ( $line_total > 0 ) {
			$price_fmt = function_exists( 'mankai_portal_format_money' )
				? mankai_portal_format_money( $line_total, $currency )
				: $currency . ' ' . number_format( $line_total, 2 );
		} else {
			$price_fmt = __( 'Included', 'mankai-crm' );
		}

		$rows[] = array(
			'label'       => $label,
			'qty'         => $qty,
			'price_fmt'   => $price_fmt,
			'effect_hint' => $effect,
			'line_total'  => $line_total,
		);
	}
	return $rows;
}

/**
 * Client portal fact rows for saved booking add-ons.
 *
 * @param int                       $session_id Session post ID.
 * @param array<string, mixed>|null $st         Session type row.
 * @param callable                  $money_fn   fn( float ): string formatted amount.
 * @return array<int, array{0:string,1:string}>
 */
function mankai_portal_session_booking_addon_portal_facts( $session_id, $st, $money_fn ) {
	$rows  = mankai_portal_session_booking_addon_display_rows( $session_id, $st );
	$facts = array();
	foreach ( $rows as $row ) {
		$label = (string) $row['label'];
		if ( (int) $row['qty'] > 1 ) {
			$qty_lbl = function_exists( 'number_format_i18n' )
				? number_format_i18n( (int) $row['qty'] )
				: (string) (int) $row['qty'];
			$label  .= ' × ' . $qty_lbl;
		}
		$value = (float) $row['line_total'] > 0 ? (string) call_user_func( $money_fn, (float) $row['line_total'] ) : __( 'Included', 'mankai-crm' );
		if ( '' !== (string) $row['effect_hint'] ) {
			$value .= ' · ' . (string) $row['effect_hint'];
		}
		$facts[] = array( $label, $value );
	}
	return $facts;
}

/**
 * Staff session view: list saved add-ons or empty-state link to the Add-ons panel.
 *
 * @param int                       $session_id Session post ID.
 * @param array<string, mixed>|null $st         Session type row.
 * @param string                    $currency   Currency code.
 * @return void
 */
function mankai_portal_session_render_booking_addons_block( $session_id, $st, $currency = '' ) {
	if ( ! mankai_portal_session_type_has_addon_catalog( $st ) ) {
		return;
	}

	$rows = mankai_portal_session_booking_addon_display_rows( $session_id, $st, $currency );

	// Without the add-ons module: what the client booked, and no way to change it. With nothing booked, no card.
	$addons_offered = mankai_session_addons_offered();
	if ( ! $addons_offered && empty( $rows ) ) {
		return;
	}

	echo '<div class="cp-sv-addons-card">';
	if ( empty( $rows ) ) {
		// Only while add-ons are offered (the return above): the Pro module's note and "Add add-ons" button.
		do_action( 'mankai_portal_session_addons_card_empty' );
	} else {
		echo '<ul class="cp-sv-addons-list" aria-label="' . esc_attr__( 'Add-ons on this booking', 'mankai-crm' ) . '">';
		foreach ( $rows as $row ) {
			echo '<li class="cp-sv-addons-item">';
			echo '<span class="cp-sv-addons-item__name">';
			echo esc_html( (string) $row['label'] );
			if ( (int) $row['qty'] > 1 ) {
				echo ' <span class="cp-sv-addons-item__qty">× ' . esc_html( number_format_i18n( (int) $row['qty'] ) ) . '</span>';
			}
			echo '</span>';
			echo '<span class="cp-sv-addons-item__meta">';
			if ( '' !== (string) $row['effect_hint'] ) {
				echo '<span class="cp-sv-addons-item__hint">' . esc_html( (string) $row['effect_hint'] ) . '</span>';
			}
			echo '<span class="cp-sv-addons-item__price">' . wp_kses_post( (string) $row['price_fmt'] ) . '</span>';
			echo '</span>';
			echo '</li>';
		}
		echo '</ul>';
		if ( $addons_offered ) {
			// The Pro module's Edit button.
			do_action( 'mankai_portal_session_addons_card_actions' );
		}
	}
	echo '</div>';
}

/**
 * Preset color codes available to tag session types for organisation/sorting.
 *
 * Keys are stable identifiers stored on the session type; values carry a label
 * and a display hex. The empty key represents "no color".
 *
 * @return array<string, array{label:string,hex:string}>
 */
function mankai_portal_session_type_color_options() {
	return array(
		''       => array(
			'label' => __( 'No color', 'mankai-crm' ),
			'hex'   => '',
		),
		'red'    => array(
			'label' => __( 'Red', 'mankai-crm' ),
			'hex'   => '#e5484d',
		),
		'orange' => array(
			'label' => __( 'Orange', 'mankai-crm' ),
			'hex'   => '#f5a623',
		),
		'amber'  => array(
			'label' => __( 'Amber', 'mankai-crm' ),
			'hex'   => '#eab308',
		),
		'green'  => array(
			'label' => __( 'Green', 'mankai-crm' ),
			'hex'   => '#2ec27e',
		),
		'teal'   => array(
			'label' => __( 'Teal', 'mankai-crm' ),
			'hex'   => '#14b8a6',
		),
		'blue'   => array(
			'label' => __( 'Blue', 'mankai-crm' ),
			'hex'   => '#3b82f6',
		),
		'purple' => array(
			'label' => __( 'Purple', 'mankai-crm' ),
			'hex'   => '#8b5cf6',
		),
		'pink'   => array(
			'label' => __( 'Pink', 'mankai-crm' ),
			'hex'   => '#ec4899',
		),
		'gray'   => array(
			'label' => __( 'Gray', 'mankai-crm' ),
			'hex'   => '#8a8a8a',
		),
	);
}

/**
 * Sanitize a session type color code against the preset palette.
 *
 * @param mixed $raw Raw value.
 * @return string Allowed color key, or '' for none.
 */
function mankai_portal_sanitize_session_type_color( $raw ) {
	$key = sanitize_key( (string) $raw );
	return in_array( $key, mankai_portal_session_type_color_keys(), true ) ? $key : '';
}

/**
 * Allowed session-type add-on effects. Keys are stored; values are editor labels.
 *
 * Effects:
 * none            — money / invoice line only
 * extra_time      — adds extra_minutes × qty to booked duration
 * extra_location  — raises location count (does not add travel time)
 * extra_shooter   — raises second-shooter count (does not book their calendar)
 *
 * @return array<string, string>
 */
function mankai_portal_session_type_addon_effect_options() {
	return array(
		'none'           => __( 'Money only', 'mankai-crm' ),
		'extra_time'     => __( 'Extra time', 'mankai-crm' ),
		'extra_location' => __( 'Extra location', 'mankai-crm' ),
		'extra_shooter'  => __( 'Extra shooter', 'mankai-crm' ),
	);
}

/**
 * Sanitize an add-on effect key. Missing or unknown values become none.
 *
 * @param mixed $raw Raw value.
 * @return string none|extra_time|extra_location|extra_shooter
 */
function mankai_portal_sanitize_session_type_addon_effect( $raw ) {
	$key = sanitize_key( (string) $raw );
	return in_array( $key, mankai_portal_session_type_addon_effect_keys(), true ) ? $key : 'none';
}

/**
 * Minutes added per qty when the effect is extra_time. Always 0 otherwise.
 *
 * @param mixed  $raw    Raw minutes.
 * @param string $effect Sanitized effect key.
 * @return int
 */
function mankai_portal_sanitize_session_type_addon_extra_minutes( $raw, $effect ) {
	if ( 'extra_time' !== sanitize_key( (string) $effect ) ) {
		return 0;
	}
	$n = is_numeric( $raw ) ? (int) $raw : 0;
	return max( 0, min( 24 * 60, $n ) );
}

/**
 * Sanitize addon_items array from session type save.
 *
 * @param mixed $raw Raw POST array.
 * @return array<int, array{id:string,label:string,description:string,price:string,max_qty:int,effect:string,extra_minutes:int}>
 */
function mankai_portal_sanitize_session_type_addon_items( $raw ) {
	$out = array();
	if ( ! is_array( $raw ) ) {
		return $out;
	}
	foreach ( $raw as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$label = sanitize_text_field( (string) ( $row['label'] ?? '' ) );
		if ( '' === $label ) {
			continue;
		}
		$id = sanitize_key( (string) ( $row['id'] ?? '' ) );
		if ( '' === $id ) {
			$id = sanitize_key( preg_replace( '/[^a-z0-9]+/i', '_', strtolower( $label ) ) );
		}
		if ( '' === $id ) {
			continue;
		}
		$price = isset( $row['price'] ) ? mankai_portal_sanitize_decimal( $row['price'] ) : '0';
		if ( (float) $price < 0 ) {
			$price = '0';
		}
		$max_qty = isset( $row['max_qty'] ) ? max( 1, min( 99, absint( $row['max_qty'] ) ) ) : 1;

		$description = sanitize_text_field( (string) ( $row['description'] ?? '' ) );
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $description ) > 160 ) {
			$description = function_exists( 'mb_substr' ) ? mb_substr( $description, 0, 160 ) : substr( $description, 0, 160 );
		} elseif ( strlen( $description ) > 160 ) {
			$description = substr( $description, 0, 160 );
		}

		$effect        = mankai_portal_sanitize_session_type_addon_effect( $row['effect'] ?? '' );
		$extra_minutes = mankai_portal_sanitize_session_type_addon_extra_minutes( $row['extra_minutes'] ?? 0, $effect );

		$out[] = array(
			'id'            => $id,
			'label'         => $label,
			'description'   => $description,
			'price'         => $price,
			'max_qty'       => $max_qty,
			'effect'        => $effect,
			'extra_minutes' => $extra_minutes,
		);
	}
	$seen  = array();
	$dedup = array();
	foreach ( $out as $o ) {
		$base_id = $o['id'];
		if ( isset( $seen[ $base_id ] ) ) {
			$o['id'] = $base_id . '_' . wp_rand( 100, 999 );
		}
		$seen[ $o['id'] ] = true;
		$dedup[]          = $o;
	}
	return $dedup;
}

/**
 * Empty add-on effect totals (type default duration, no extras).
 *
 * @param int $base_minutes Session type default_duration.
 * @return array{effective_duration_minutes:int,extra_location_count:int,extra_shooter_count:int}
 */
function mankai_portal_session_type_addon_effect_totals_empty( $base_minutes = 0 ) {
	return array(
		'effective_duration_minutes' => max( 0, (int) $base_minutes ),
		'extra_location_count'       => 0,
		'extra_shooter_count'        => 0,
	);
}

/**
 * Catalog default session length in minutes.
 *
 * @param mixed $st Session type row.
 * @return int
 */
function mankai_portal_session_type_default_duration_minutes( $st ) {
	if ( ! is_array( $st ) ) {
		return 0;
	}
	return max( 0, (int) ( $st['default_duration'] ?? 0 ) );
}

/**
 * Normalize a booking add-on selection to {id, qty} rows.
 *
 * Accepts the same shapes as {@see mankai_portal_validate_booking_addon_selection()}:
 * a JSON string, a list of {id, qty}, or stored `booking_addons` invoice lines.
 * Unknown / empty ids and qty < 1 are dropped. Catalog lookup happens later.
 *
 * @param mixed $raw_selection JSON string or list.
 * @return array<int, array{id:string,qty:int}>
 */
function mankai_portal_normalize_booking_addon_selection( $raw_selection ) {
	$sel = $raw_selection;
	if ( is_string( $sel ) ) {
		$trim = trim( $sel );
		$sel  = ( '' === $trim ) ? array() : json_decode( $trim, true );
	}
	if ( ! is_array( $sel ) ) {
		return array();
	}
	$out = array();
	foreach ( $sel as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$id  = sanitize_key( (string) ( $row['id'] ?? '' ) );
		$qty = isset( $row['qty'] ) ? absint( $row['qty'] ) : 0;
		if ( '' === $id || $qty < 1 ) {
			continue;
		}
		$out[] = array(
			'id'  => $id,
			'qty' => $qty,
		);
	}
	return $out;
}

/**
 * Duration and extra counts from a session type plus a {id, qty} selection.
 *
 * Source of truth for length is the type `default_duration` plus
 * extra_minutes × qty on extra_time add-ons. This does not read session
 * `session_duration` meta — that is persisted occupancy (booking still writes
 * the type default until a later step). Using the type default here means
 * extra time is not double-counted once occupancy is updated.
 *
 * Extra location raises extra_location_count only (no travel minutes).
 * Extra shooter raises extra_shooter_count only (no second calendar).
 * Money-only add-ons and unknown ids do not change these numbers.
 * Qty is clamped to each add-on's max_qty, matching validation.
 *
 * @param array<string, mixed>|null $st         Session type row.
 * @param mixed                     $selection  JSON or list of {id, qty}.
 * @return array{effective_duration_minutes:int,extra_location_count:int,extra_shooter_count:int}
 */
function mankai_portal_session_type_addon_effect_totals( $st, $selection ) {
	$base   = mankai_portal_session_type_default_duration_minutes( $st );
	$totals = mankai_portal_session_type_addon_effect_totals_empty( $base );
	if ( ! is_array( $st ) ) {
		return $totals;
	}

	$items = isset( $st['addon_items'] ) && is_array( $st['addon_items'] ) ? $st['addon_items'] : array();
	$by_id = array();
	foreach ( $items as $it ) {
		if ( ! is_array( $it ) || empty( $it['id'] ) ) {
			continue;
		}
		$by_id[ sanitize_key( (string) $it['id'] ) ] = $it;
	}
	if ( empty( $by_id ) ) {
		return $totals;
	}

	$extra_time = 0;
	foreach ( mankai_portal_normalize_booking_addon_selection( $selection ) as $row ) {
		$id = $row['id'];
		if ( ! isset( $by_id[ $id ] ) ) {
			continue;
		}
		$def     = $by_id[ $id ];
		$max_qty = max( 1, (int) ( $def['max_qty'] ?? 1 ) );
		$qty     = min( $row['qty'], $max_qty );
		$effect  = function_exists( 'mankai_portal_sanitize_session_type_addon_effect' )
			? mankai_portal_sanitize_session_type_addon_effect( $def['effect'] ?? '' )
			: 'none';
		if ( 'extra_time' === $effect ) {
			$mins        = function_exists( 'mankai_portal_sanitize_session_type_addon_extra_minutes' )
				? mankai_portal_sanitize_session_type_addon_extra_minutes( $def['extra_minutes'] ?? 0, $effect )
				: max( 0, (int) ( $def['extra_minutes'] ?? 0 ) );
			$extra_time += $mins * $qty;
		} elseif ( 'extra_location' === $effect ) {
			$totals['extra_location_count'] += $qty;
		} elseif ( 'extra_shooter' === $effect ) {
			$totals['extra_shooter_count'] += $qty;
		}
	}

	$totals['effective_duration_minutes'] = $base + $extra_time;
	return $totals;
}

/**
 * Minutes a public booking should occupy (type default + extra_time add-ons).
 *
 * Accepts a raw {id, qty} list, stored booking_addons JSON, or a validate()
 * payload that already includes effective_duration_minutes.
 *
 * @param array<string, mixed>|null $st         Session type row.
 * @param mixed                     $selection  Selection, lines, or validate payload.
 * @return int
 */
function mankai_portal_booking_effective_duration_minutes( $st, $selection = array() ) {
	if ( is_array( $selection ) && isset( $selection['effective_duration_minutes'] ) ) {
		return max( 0, (int) $selection['effective_duration_minutes'] );
	}
	if ( is_array( $selection ) && isset( $selection['lines'] ) && is_array( $selection['lines'] ) ) {
		$selection = $selection['lines'];
	}
	$totals = mankai_portal_session_type_addon_effect_totals( $st, $selection );
	return (int) $totals['effective_duration_minutes'];
}

/**
 * Duration override for slot engines (0 = keep type slot/default occupancy).
 *
 * Only extra_time raises this above the type default. Money, location, and
 * shooter add-ons return 0 so the grid does not change.
 *
 * @param array<string, mixed>|null $st         Session type row.
 * @param mixed                     $selection  Same as {@see mankai_portal_booking_effective_duration_minutes()}.
 * @return int
 */
function mankai_portal_booking_slot_duration_override( $st, $selection = array() ) {
	$effective = mankai_portal_booking_effective_duration_minutes( $st, $selection );
	$base      = mankai_portal_session_type_default_duration_minutes( $st );
	return ( $effective > $base ) ? $effective : 0;
}

/**
 * Validate payload: invoice lines plus effect totals (one pass).
 *
 * @param array<string, mixed>|null        $st    Session type row.
 * @param array<int, array<string, mixed>> $lines Validated lines.
 * @param float                            $total Add-on money total.
 * @return array{lines:array<int,array<string,mixed>>,total:float,effective_duration_minutes:int,extra_location_count:int,extra_shooter_count:int}
 */
function mankai_portal_booking_addon_validated_payload( $st, $lines, $total ) {
	$totals = mankai_portal_session_type_addon_effect_totals( $st, $lines );
	return array(
		'lines'                      => is_array( $lines ) ? $lines : array(),
		'total'                      => round( (float) $total, 2 ),
		'effective_duration_minutes' => $totals['effective_duration_minutes'],
		'extra_location_count'       => $totals['extra_location_count'],
		'extra_shooter_count'        => $totals['extra_shooter_count'],
	);
}

/**
 * Validate client add-on selection against session type definition.
 *
 * @param array<string, mixed>    $st_data Session type row.
 * @param string|array<int,mixed> $raw_selection JSON string or list of {id, qty}.
 * @return array{lines: array<int, array<string, mixed>>, total: float, effective_duration_minutes: int, extra_location_count: int, extra_shooter_count: int}|\WP_Error
 */
function mankai_portal_validate_booking_addon_selection( $st_data, $raw_selection ) {
	$items = isset( $st_data['addon_items'] ) && is_array( $st_data['addon_items'] ) ? $st_data['addon_items'] : array();
	$by_id = array();
	foreach ( $items as $it ) {
		if ( is_array( $it ) && ! empty( $it['id'] ) ) {
			$by_id[ sanitize_key( (string) $it['id'] ) ] = $it;
		}
	}

	$sel = $raw_selection;
	if ( is_string( $sel ) ) {
		$sel = json_decode( $sel, true );
	}
	if ( ! is_array( $sel ) ) {
		$sel = array();
	}

	if ( empty( $by_id ) ) {
		if ( empty( $sel ) ) {
			return mankai_portal_booking_addon_validated_payload( $st_data, array(), 0.0 );
		}
		return new WP_Error( 'invalid_addons', __( 'This session type does not offer add-ons.', 'mankai-crm' ) );
	}

	$lines = array();
	$total = 0.0;

	foreach ( $sel as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$id  = sanitize_key( (string) ( $row['id'] ?? '' ) );
		$qty = isset( $row['qty'] ) ? absint( $row['qty'] ) : 0;
		if ( $qty < 1 || ! isset( $by_id[ $id ] ) ) {
			continue;
		}
		$def     = $by_id[ $id ];
		$max_qty = max( 1, (int) ( $def['max_qty'] ?? 1 ) );
		if ( $qty > $max_qty ) {
			$qty = $max_qty;
		}
		$unit       = (float) ( $def['price'] ?? 0 );
		$line_total = round( $unit * $qty, 2 );
		$lines[]    = array(
			'id'         => $id,
			'label'      => (string) ( $def['label'] ?? '' ),
			'qty'        => $qty,
			'unit_price' => $unit,
			'line_total' => $line_total,
		);
		$total     += $line_total;
	}

	return mankai_portal_booking_addon_validated_payload( $st_data, $lines, $total );
}

/**
 * Split the booked package total into a base figure (stored as session `total_amount`) and per-add-on
 * rows for `mankai_invoice_line_items` so invoices list each add-on on its own line.
 *
 * @param array|null $addon_validation Result of {@see mankai_portal_validate_booking_addon_selection()}.
 * @param float      $base_raw         Session type base price (pre-coupon).
 * @param float      $combined_target  Final package total after coupon (matches legacy single `total_amount`).
 * @param bool       $discount_session Whether the coupon applies to the session (applies_to session or both).
 * @param float      $coupon_pct       0–100.
 * @return array{base_amount:float,invoice_lines:array<int,array<string,mixed>>}
 */
function mankai_portal_session_invoice_split_package_and_addon_lines( $addon_validation, $base_raw, $combined_target, $discount_session, $coupon_pct ) {
	$base_raw        = max( 0.0, (float) $base_raw );
	$combined_target = max( 0.0, (float) $combined_target );
	$coupon_pct      = max( 0.0, min( 100.0, (float) $coupon_pct ) );
	$factor          = ( $discount_session && $coupon_pct > 0.0 ) ? ( 1.0 - $coupon_pct / 100.0 ) : 1.0;
	$round           = static function ( $v ) {
		return function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $v ) : round( (float) $v, 2 );
	};

	$lines_in = ( is_array( $addon_validation ) && ! empty( $addon_validation['lines'] ) && is_array( $addon_validation['lines'] ) )
		? $addon_validation['lines']
		: array();

	$base_part     = $round( $base_raw * $factor );
	$invoice_lines = array();

	foreach ( $lines_in as $idx => $ln ) {
		if ( ! is_array( $ln ) ) {
			continue;
		}
		$lt = (float) ( $ln['line_total'] ?? 0 );
		if ( $lt <= 0 ) {
			continue;
		}
		$amt = $round( $lt * $factor );
		if ( $amt <= 0 ) {
			continue;
		}
		$label = sanitize_text_field( (string) ( $ln['label'] ?? '' ) );
		if ( '' === $label ) {
			$label = __( 'Add-on', 'mankai-crm' );
		}
		$qty = max( 1, (int) ( $ln['qty'] ?? 1 ) );
		if ( $qty > 1 ) {
			$label = $label . ' × ' . $qty;
		}
		$aid             = sanitize_key( (string) ( $ln['id'] ?? '' ) );
		$lid             = 'booking_addon_' . ( '' !== $aid ? $aid : 'i' . (string) (int) $idx );
		$invoice_lines[] = array(
			'id'          => $lid,
			'label'       => $label,
			'amount'      => $amt,
			'source'      => 'booking_addon',
			'group'       => 'booking_addons',
			'group_label' => __( 'Add-ons', 'mankai-crm' ),
		);
	}

	$sum = (float) $base_part;
	foreach ( $invoice_lines as $row ) {
		$sum += (float) ( $row['amount'] ?? 0 );
	}
	$sum  = $round( $sum );
	$diff = $round( $combined_target - $sum );

	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.02;
	if ( abs( $diff ) > $tol ) {
		if ( ! empty( $invoice_lines ) ) {
			$last                             = count( $invoice_lines ) - 1;
			$invoice_lines[ $last ]['amount'] = $round( (float) $invoice_lines[ $last ]['amount'] + $diff );
		} else {
			$base_part = $round( (float) $base_part + $diff );
		}
	}

	return array(
		'base_amount'   => $base_part,
		'invoice_lines' => $invoice_lines,
	);
}

/**
 * Pending catalog selection held until a longer block has a non-overlapping start.
 *
 * Safer than writing extra time (or its money) onto a slot that no longer fits.
 */
function mankai_portal_session_pending_booking_addons_meta_key() {
	return '_mankai_pending_booking_addons';
}

/**
 * What a save of add-ons answers when no module saves them: nothing was written.
 *
 * @return WP_Error
 */
function mankai_portal_session_addons_unchanged_error() {
	return new WP_Error( 'addons_unchanged', __( 'Nothing was saved. The add-ons on this session are unchanged.', 'mankai-crm' ) );
}

/**
 * Staff Add-ons save, the add-ons module's (src/pro/session-addons/save.php): extra time that would run the session
 * into another one is refused ("slot_conflict"). With no module to save them nothing is written, so an empty
 * selection can never strip add-ons the client already booked and paid for.
 *
 * @param int  $session_id Session post ID.
 * @param bool $dry_run    Only answer whether the save would go through; write nothing.
 * @return array<string, mixed>|WP_Error
 */
function mankai_portal_persist_session_addons_from_post( $session_id, $dry_run = false ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 ) {
		return new WP_Error( 'invalid_session', __( 'Session not found.', 'mankai-crm' ) );
	}
	$unchanged = mankai_portal_session_addons_unchanged_error();
	if ( ! mankai_session_addons_offered() ) {
		return $unchanged;
	}
	$result = apply_filters( 'mankai_portal_session_addons_persist', $unchanged, $session_id, (bool) $dry_run );
	return is_wp_error( $result ) || is_array( $result ) ? $result : $unchanged;
}

/**
 * If extra-time add-ons are pending, force that duration onto the reschedule POST (the Pro module's, with the
 * add-ons that come with the reschedule form). True when there is nothing to carry.
 *
 * @param int $session_id Session post ID.
 * @return true|array<string,mixed>|WP_Error
 */
function mankai_portal_session_reschedule_prepare_pending_addons( $session_id ) {
	$session_id = absint( $session_id );
	// Without the add-ons module the reschedule goes through on the base duration and the queued selection stays
	// stored on the session, untouched.
	if ( ! mankai_session_addons_offered() ) {
		return true;
	}
	$prepared = apply_filters( 'mankai_portal_session_addons_reschedule_prepare', true, $session_id );
	return is_wp_error( $prepared ) || is_array( $prepared ) ? $prepared : true;
}

/**
 * After a successful reschedule persist, commit pending add-ons (duration already written): the Pro module's.
 *
 * @param int   $session_id Session post ID.
 * @param mixed $prepared Result of {@see mankai_portal_session_reschedule_prepare_pending_addons()}.
 * @return void
 */
function mankai_portal_session_commit_pending_booking_addons_after_reschedule( $session_id, $prepared ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 || ! is_array( $prepared ) ) {
		return;
	}
	do_action( 'mankai_portal_session_addons_commit_reschedule', $session_id, $prepared );
}

/**
 * Template-only phase list for a session type (no invoice_id).
 *
 * @param mixed $raw Posted or stored rows.
 * @return array<int, array{id:string,title:string,description:string,amount:string,sort:int}>
 */
function mankai_portal_session_type_sanitize_milestones( $raw ) {
	if ( is_string( $raw ) && '' !== trim( $raw ) ) {
		$dec = json_decode( $raw, true );
		$raw = is_array( $dec ) ? $dec : $raw;
	}
	if ( is_array( $raw ) ) {
		$i = 0;
		foreach ( $raw as $k => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( ! isset( $row['sort'] ) || '' === (string) $row['sort'] ) {
				$raw[ $k ]['sort'] = $i * 10;
			}
			++$i;
		}
	}
	if ( function_exists( 'mankai_portal_sanitize_project_milestones' ) ) {
		$rows = mankai_portal_sanitize_project_milestones( $raw, false );
	} elseif ( is_array( $raw ) ) {
		$rows = $raw;
	} elseif ( is_string( $raw ) && '' !== trim( $raw ) ) {
		$dec  = json_decode( $raw, true );
		$rows = is_array( $dec ) ? $dec : array();
	} else {
		$rows = array();
	}

	$out  = array();
	$sort = 0;
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$title = sanitize_text_field( (string) ( $row['title'] ?? '' ) );
		if ( '' === $title ) {
			continue;
		}
		$id = sanitize_key( (string) ( $row['id'] ?? '' ) );
		if ( '' === $id ) {
			$id = 'ms_' . ( function_exists( 'wp_generate_password' ) ? wp_generate_password( 12, false, false ) : bin2hex( random_bytes( 6 ) ) );
			$id = sanitize_key( $id );
		}
		$amount = isset( $row['amount'] ) ? (string) $row['amount'] : '0.00';
		if ( function_exists( 'mankai_portal_sanitize_decimal' ) ) {
			$amount = mankai_portal_sanitize_decimal( $amount );
		} elseif ( function_exists( 'mankai_portal_to_float' ) ) {
			$rounded = function_exists( 'mankai_portal_round_money' )
				? mankai_portal_round_money( max( 0.0, mankai_portal_to_float( $amount ) ) )
				: round( max( 0.0, mankai_portal_to_float( $amount ) ), 2 );
			$amount  = number_format( (float) $rounded, 2, '.', '' );
		}
		$desc = (string) ( $row['description'] ?? '' );
		if ( function_exists( 'mankai_portal_project_milestone_sanitize_description' ) ) {
			$desc = mankai_portal_project_milestone_sanitize_description( $desc );
		} elseif ( function_exists( 'sanitize_textarea_field' ) ) {
			$desc = sanitize_textarea_field( $desc );
		}
		$out[] = array(
			'id'          => $id,
			'title'       => $title,
			'description' => $desc,
			'amount'      => $amount,
			'sort'        => $sort,
		);
		++$sort;
	}
	return $out;
}

/**
 * Dollar amount of the first titled phase (due at booking).
 *
 * @param mixed $st Session type row.
 * @return float
 */
function mankai_portal_session_type_first_phase_amount( $st ) {
	if ( ! is_array( $st ) ) {
		return 0.0;
	}
	$rows = isset( $st['milestones'] ) && is_array( $st['milestones'] ) ? $st['milestones'] : array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$title = sanitize_text_field( (string) ( $row['title'] ?? '' ) );
		if ( '' === $title ) {
			continue;
		}
		$raw = isset( $row['amount'] ) ? (string) $row['amount'] : '0';
		$f   = function_exists( 'mankai_portal_to_float' ) ? mankai_portal_to_float( $raw ) : (float) $raw;
		return max( 0.0, $f );
	}
	return 0.0;
}

/**
 * Normalize session-type billing_mode + milestones. Never stores legacy_plan.
 * Phase billing hides Price in the editor: base_price and deposit_at_booking
 * are filled from the first phase (what they pay at booking).
 *
 * @param array<string, mixed> $row Session type row (partial ok).
 * @return array<string, mixed>
 */
function mankai_portal_session_type_normalize_billing_fields( array $row ) {
	$mode = sanitize_key( (string) ( $row['billing_mode'] ?? 'pay_in_full' ) );
	if ( 'milestones' !== $mode ) {
		$mode = 'pay_in_full';
	}
	$row['billing_mode'] = $mode;
	$row['milestones']   = ( 'milestones' === $mode )
		? mankai_portal_session_type_sanitize_milestones( $row['milestones'] ?? array() )
		: array();
	if ( 'milestones' === $mode ) {
		$first = isset( $row['milestones'][0]['amount'] ) ? (string) $row['milestones'][0]['amount'] : '0';
		if ( function_exists( 'mankai_portal_sanitize_decimal' ) ) {
			$first = mankai_portal_sanitize_decimal( $first );
		}
		if ( '' === $first ) {
			$first = '0';
		}
		$row['base_price']           = $first;
		$row['deposit_at_booking']   = $first;
		$row['retainer_amount']      = $first;
		$row['booking_payment_mode'] = 'retainer';
		$fv                          = function_exists( 'mankai_portal_to_float' ) ? mankai_portal_to_float( $first ) : (float) $first;
		$row['retainer_required']    = $fv > 0 ? 1 : 0;
	}
	return $row;
}

/**
 * Whether a session type uses phase billing (template).
 *
 * @param mixed $st Session type row.
 * @return bool
 */
function mankai_portal_session_type_uses_phase_billing( $st ) {
	if ( ! is_array( $st ) ) {
		return false;
	}
	$norm = mankai_portal_session_type_normalize_billing_fields( $st );
	return 'milestones' === $norm['billing_mode'];
}

/**
 * Copy session-type phase templates onto a session. New ids; invoice_id stays 0.
 *
 * @param int                       $session_id Session post ID.
 * @param array<string, mixed>|null $type_row   Type row, or null to look up from session_type meta.
 * @param array<string, mixed>      $args       `persist` creates the phase invoices (staff create; not on a
 *                                              public booking); `force` replaces phase billing already there.
 * @return bool True when templates were written.
 */
function mankai_portal_apply_session_type_phase_billing( $session_id, $type_row = null, $args = array() ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 ) {
		return false;
	}
	$persist = ! empty( $args['persist'] );
	$force   = ! empty( $args['force'] );

	if ( ! is_array( $type_row ) ) {
		$key      = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) );
		$type_row = function_exists( 'mankai_portal_get_session_type_by_key' )
			? mankai_portal_get_session_type_by_key( $key )
			: null;
	}
	if ( ! is_array( $type_row ) || ! mankai_portal_session_type_uses_phase_billing( $type_row ) ) {
		return false;
	}

	$existing = sanitize_key( (string) get_post_meta( $session_id, 'mankai_project_billing_mode', true ) );
	if ( ! $force && 'milestones' === $existing ) {
		$have = function_exists( 'mankai_portal_get_project_milestones' )
			? (array) mankai_portal_get_project_milestones( $session_id )
			: array();
		if ( ! empty( $have ) ) {
			return false;
		}
	}

	$norm   = mankai_portal_session_type_normalize_billing_fields( $type_row );
	$copied = array();
	$sort   = 0;
	foreach ( $norm['milestones'] as $m ) {
		if ( ! is_array( $m ) ) {
			continue;
		}
		$new_id   = 'ms_' . ( function_exists( 'wp_generate_password' ) ? wp_generate_password( 12, false, false ) : bin2hex( random_bytes( 6 ) ) );
		$copied[] = array(
			'id'            => sanitize_key( $new_id ),
			'title'         => (string) ( $m['title'] ?? '' ),
			'description'   => (string) ( $m['description'] ?? '' ),
			'amount'        => (string) ( $m['amount'] ?? '0.00' ),
			'invoice_id'    => 0,
			'work_complete' => '0',
			'sort'          => $sort,
		);
		++$sort;
	}

	update_post_meta( $session_id, 'mankai_project_billing_mode', 'milestones' );
	if ( $persist && function_exists( 'mankai_portal_persist_session_milestone_billing_from_raw' ) ) {
		mankai_portal_persist_session_milestone_billing_from_raw(
			$session_id,
			array(
				'mankai_project_billing_mode' => 'milestones',
				'mankai_project_milestones'   => $copied,
			)
		);
		return true;
	}
	if ( function_exists( 'mankai_portal_project_persist_milestones_meta' ) ) {
		mankai_portal_project_persist_milestones_meta( $session_id, $copied );
	} else {
		update_post_meta( $session_id, 'mankai_project_milestones', $copied );
	}
	return true;
}

add_action(
	'mankai_portal_session_created',
	static function ( $post_id, $source = '' ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return;
		}
		$existing = sanitize_key( (string) get_post_meta( $post_id, 'mankai_project_billing_mode', true ) );
		if ( '' !== $existing ) {
			return;
		}
		$persist = ( 'booking' !== (string) $source );
		if ( function_exists( 'mankai_portal_apply_session_type_phase_billing' ) ) {
			mankai_portal_apply_session_type_phase_billing(
				$post_id,
				null,
				array( 'persist' => $persist )
			);
		}
	},
	30,
	2
);
