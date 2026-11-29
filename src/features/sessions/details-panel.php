<?php
/**
 * Session details on the staff session view: a row under Booking details that
 * says what the session includes, and the side panel it opens. Everything in
 * it comes from the session type (the Package section's "What's included", the
 * included images, delivery days, gallery access and the notes clients read)
 * plus the add-ons booked on top. Nothing about the client or the money: those
 * have their own rows. When the photos are due also shows on the Client gallery
 * card (mankai_portal_session_render_gallery_due()).
 *
 * The panel loads through mankai_portal_ajax_entity_panel_html() (panel "details"),
 * which is manage_options + nonce gated.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a session includes, from its session type.
 *
 * @param int                 $session_id Session post ID.
 * @param array<string,mixed> $type_data  Session type row; looked up from the session when empty.
 * @return array{type:string,tagline:string,included:array<int,string>,image_count:int,images:string,delivery:array{label:string,short:string,note:string,late:bool},access:string,prints:bool,addons:array<int,array{label:string,hint:string}>,duration:string,when:string,notes:array<int,array{title:string,html:string}>,edit_url:string}
 */
function mankai_portal_session_details( $session_id, array $type_data = array() ) {
	$session_id = absint( $session_id );
	$type_key   = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) );
	// What the session was booked with (package-lock.php), not the type as it is now.
	if ( function_exists( 'mankai_portal_session_type_row' ) ) {
		$type_data = mankai_portal_session_type_row( $session_id );
	} elseif ( array() === $type_data && '' !== $type_key && function_exists( 'mankai_portal_get_session_type_by_key' ) ) {
		$type_data = (array) mankai_portal_get_session_type_by_key( $type_key );
	}

	$type = trim( (string) ( $type_data['label'] ?? '' ) );
	if ( '' === $type && '' !== $type_key && function_exists( 'mankai_get_session_type_label' ) ) {
		$type = (string) mankai_get_session_type_label( $type_key );
	}

	// The type's own "What's included" list: one line per item, as the editor says.
	$included = function_exists( 'mankai_session_type_inclusion_lines' )
		? mankai_session_type_inclusion_lines( $type_data )
		: array_values( array_filter( array_map( 'trim', preg_split( '/\R/', (string) ( $type_data['deliverables_included'] ?? '' ) ) ) ) );

	$images = '';
	$count  = 0;
	if ( array() !== $type_data ) {
		$count  = function_exists( 'mankai_portal_session_type_included_images' ) ? (int) mankai_portal_session_type_included_images( $type_data ) : 0;
		$images = $count > 0
			? sprintf(
				/* translators: %s: number of edited images included in the session. */
				_n( '%s edited image', '%s edited images', $count, 'mankai-crm' ),
				number_format_i18n( $count )
			)
			: __( 'Unlimited edited images', 'mankai-crm' );
	}

	$access_days = absint( $type_data['gallery_access_days'] ?? 0 );
	$access      = $access_days > 0
		? sprintf(
			/* translators: %s: how long the gallery stays open, e.g. "45 days" or "2 months". */
			__( 'Gallery open for %s after delivery', 'mankai-crm' ),
			mankai_portal_session_details_span( $access_days )
		)
		: '';

	$edit_url = '';
	if ( '' !== $type_key && array() !== $type_data && function_exists( 'mankai_admin_portal_url' ) ) {
		$edit_url = (string) mankai_admin_portal_url( 'session-types', array( 'cp_edit_st' => $type_key ) );
	}

	return array(
		'type'        => $type,
		'tagline'     => trim( (string) ( $type_data['tagline'] ?? '' ) ),
		'included'    => $included,
		'image_count' => $count,
		'images'      => $images,
		'delivery'    => mankai_portal_session_details_delivery( $session_id, absint( $type_data['turnaround_days'] ?? 0 ) ),
		'access'      => $access,
		'prints'      => mankai_portal_session_details_prints( $session_id, $type_data ),
		'addons'      => mankai_portal_session_details_addons( $session_id, $type_data ),
		'duration'    => mankai_portal_duration_words( absint( get_post_meta( $session_id, 'mankai_session_duration', true ) ) ),
		'when'        => mankai_portal_session_details_when( $session_id ),
		'notes'       => mankai_portal_session_details_notes( $type_data ),
		'edit_url'    => $edit_url,
	);
}

/**
 * Whether clients can order prints: the gallery's own switch once there is a
 * gallery (it is set there), before that what the session was booked with.
 *
 * @param int                 $session_id Session post ID.
 * @param array<string,mixed> $type_data  The session's type row.
 * @return bool
 */
function mankai_portal_session_details_prints( $session_id, array $type_data ) {
	$gallery_id = absint( get_post_meta( $session_id, 'mankai_gallery_id', true ) );
	if ( $gallery_id ) {
		return ! empty( get_post_meta( $gallery_id, 'mankai_print_ordering_enabled', true ) );
	}
	return ! empty( $type_data['print_ordering_enabled'] );
}

/**
 * "2 weeks" rather than "14 days", the way the booking page says it.
 *
 * @param int $days Day count.
 * @return string
 */
function mankai_portal_session_details_span( $days ) {
	if ( function_exists( 'mankai_fb_booking_app_faq_duration_label' ) ) {
		return mankai_fb_booking_app_faq_duration_label( (int) $days );
	}
	return sprintf(
		/* translators: %d: number of days. */
		_n( '%d day', '%d days', (int) $days, 'mankai-crm' ),
		(int) $days
	);
}

/**
 * When the session starts and ends, from its own date, start time and length (not the type's):
 * "Wednesday, September 30 · 10:00 am - 5:55 pm", in the site's time format and timezone. The year
 * shows when it isn't this year; without a length it is the start time alone.
 *
 * @param int $session_id Session post ID.
 * @return string '' when the session has no date or no start time.
 */
function mankai_portal_session_details_when( $session_id ) {
	$date_raw = get_post_meta( $session_id, 'mankai_session_date', true );
	$ymd      = mankai_portal_normalize_stored_civil_ymd( $date_raw );
	$hi       = mankai_portal_normalize_stored_civil_hi( $date_raw, get_post_meta( $session_id, 'mankai_session_time', true ) );
	$start    = ( '' !== $ymd && '' !== $hi ) ? date_create_immutable( $ymd . ' ' . $hi, wp_timezone() ) : false;
	if ( ! $start ) {
		return '';
	}
	$start_ts = $start->getTimestamp();
	$times    = mankai_portal_client_date( 'time', $start_ts );
	$minutes  = absint( get_post_meta( $session_id, 'mankai_session_duration', true ) );
	if ( $minutes > 0 ) {
		$times .= ' - ' . mankai_portal_client_date( 'time', $start_ts + $minutes * MINUTE_IN_SECONDS );
	}
	$day_kind = wp_date( 'Y', $start_ts ) === wp_date( 'Y' ) ? 'weekday_month_day' : 'long_weekday';
	return mankai_portal_client_date( $day_kind, $start_ts ) . ' · ' . $times;
}

/**
 * When the photos are due: the session date plus the type's delivery days, or
 * when they went out once the gallery is delivered.
 *
 * @param int $session_id Session post ID.
 * @param int $days       The type's delivery days (0 = not set).
 * @return array{label:string,short:string,note:string,late:bool,delivered:bool} Label for the panel, short text
 *                                                                               for the Client gallery card; the
 *                                                                               note only comes with a due date.
 */
function mankai_portal_session_details_delivery( $session_id, $days ) {
	$out        = array(
		'label'     => '',
		'short'     => '',
		'note'      => '',
		'late'      => false,
		'delivered' => false,
	);
	$gallery_id = absint( get_post_meta( $session_id, 'mankai_gallery_id', true ) );
	$sent_raw   = $gallery_id ? (string) get_post_meta( $gallery_id, 'mankai_delivered_at', true ) : '';
	$sent_ts    = '' !== $sent_raw ? strtotime( $sent_raw ) : false;
	if ( $sent_ts ) {
		$out['label'] = sprintf(
			/* translators: %s: date the gallery was delivered. */
			__( 'Delivered %s', 'mankai-crm' ),
			mankai_portal_client_date_wall( 'long_weekday', $sent_ts )
		);
		$out['short']     = __( 'Photos delivered', 'mankai-crm' );
		$out['delivered'] = true;
		return $out;
	}
	if ( 'delivered' === sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_status', true ) ) ) {
		$out['label']     = __( 'Delivered', 'mankai-crm' );
		$out['short']     = __( 'Photos delivered', 'mankai-crm' );
		$out['delivered'] = true;
		return $out;
	}

	$due    = mankai_portal_session_photos_due( $session_id, $days );
	$due_ts = $due['ts'];
	if ( ! $due_ts ) {
		if ( $days < 1 ) {
			return $out;
		}
		$span         = mankai_portal_session_details_span( $days );
		$out['label'] = sprintf(
			/* translators: %s: delivery time, e.g. "2 weeks". */
			__( 'Within %s of the session', 'mankai-crm' ),
			$span
		);
		$out['short'] = sprintf(
			/* translators: %s: delivery time, e.g. "2 weeks". */
			__( 'Photos within %s', 'mankai-crm' ),
			$span
		);
		return $out;
	}

	if ( ! $due['set'] ) {
		$out['note'] = sprintf(
			/* translators: %s: delivery time, e.g. "2 weeks". */
			__( '%s after the session', 'mankai-crm' ),
			mankai_portal_session_details_span( $days )
		);
	}
	$out['late']  = wp_date( 'Y-m-d', $due_ts ) < wp_date( 'Y-m-d' );
	$out['label'] = sprintf(
		/* translators: %s: date the photos are due. */
		$out['late'] ? __( 'Was due %s', 'mankai-crm' ) : __( 'Due %s', 'mankai-crm' ),
		mankai_portal_client_date( 'long_weekday', $due_ts )
	);
	$out['short'] = sprintf(
		/* translators: %s: date the photos are due, e.g. "Sep 28". */
		$out['late'] ? __( 'Photos were due %s', 'mankai-crm' ) : __( 'Photos due %s', 'mankai-crm' ),
		wp_date( wp_date( 'Y', $due_ts ) === wp_date( 'Y' ) ? 'M j' : 'M j, Y', $due_ts )
	);
	return $out;
}

/**
 * When the photos are due, at noon site time: the date set for this session in
 * Edit session details, else the session date plus the delivery days.
 *
 * @param int $session_id Session post ID.
 * @param int $days       Delivery days (0 = not set).
 * @return array{ts:int,set:bool} ts 0 when neither gives a date; set when the date was set by hand.
 */
function mankai_portal_session_photos_due( $session_id, $days ) {
	$package = function_exists( 'mankai_portal_session_package' ) ? mankai_portal_session_package( $session_id ) : array();
	$set     = (string) ( $package['photos_due'] ?? '' );
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $set ) ) {
		$due = date_create_immutable( $set . ' 12:00:00', wp_timezone() );
		return array(
			'ts'  => $due ? $due->getTimestamp() : 0,
			'set' => (bool) $due,
		);
	}
	$ymd = function_exists( 'mankai_portal_normalize_stored_civil_ymd' )
		? mankai_portal_normalize_stored_civil_ymd( get_post_meta( $session_id, 'mankai_session_date', true ) )
		: '';
	$due = ( $days > 0 && '' !== $ymd ) ? date_create_immutable( $ymd . ' 12:00:00', wp_timezone() ) : false;
	return array(
		'ts'  => $due ? $due->modify( '+' . absint( $days ) . ' days' )->getTimestamp() : 0,
		'set' => false,
	);
}

/**
 * Add-ons booked on this session: name and what each adds, no prices.
 *
 * @param int                 $session_id Session post ID.
 * @param array<string,mixed> $type_data  Session type row (for the extra-time hints).
 * @return array<int,array{label:string,hint:string}>
 */
function mankai_portal_session_details_addons( $session_id, array $type_data ) {
	if ( ! function_exists( 'mankai_portal_session_booking_addon_display_rows' ) ) {
		return array();
	}
	$out = array();
	foreach ( mankai_portal_session_booking_addon_display_rows( $session_id, $type_data ) as $row ) {
		$label = (string) $row['label'];
		if ( (int) $row['qty'] > 1 ) {
			$label .= ' × ' . number_format_i18n( (int) $row['qty'] );
		}
		$out[] = array(
			'label' => $label,
			'hint'  => (string) $row['effect_hint'],
		);
	}
	return $out;
}

/**
 * The session type's notes for clients, in the order the booking page shows them.
 *
 * @param array<string,mixed> $type_data Session type row.
 * @return array<int,array{title:string,html:string}> Escaped HTML paragraphs.
 */
function mankai_portal_session_details_notes( array $type_data ) {
	$text = static function ( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}
		return function_exists( 'mankai_fb_booking_app_faq_text_block' ) ? mankai_fb_booking_app_faq_text_block( $raw ) : '<p>' . nl2br( esc_html( $raw ) ) . '</p>';
	};

	$about = trim( (string) ( $type_data['description'] ?? '' ) );
	$where = '';
	$place = function_exists( 'mankai_fb_booking_app_faq_location_label' ) ? mankai_fb_booking_app_faq_location_label( (string) ( $type_data['location_type'] ?? '' ) ) : '';
	if ( '' !== $place ) {
		$where .= '<p><strong>' . esc_html( $place ) . '</strong></p>';
	}
	$where .= $text( $type_data['location_notes'] ?? '' );

	$notes = array(
		array( __( 'About this session', 'mankai-crm' ), function_exists( 'mankai_fb_booking_app_faq_rich_block' ) ? mankai_fb_booking_app_faq_rich_block( $about ) : $text( wp_strip_all_tags( $about ) ) ),
		array( __( 'What to expect', 'mankai-crm' ), $text( $type_data['what_to_expect'] ?? '' ) ),
		array( __( 'How to prepare', 'mankai-crm' ), $text( $type_data['preparation_notes'] ?? '' ) ),
		array( __( 'Location', 'mankai-crm' ), $where ),
		array( __( 'Cancellation policy', 'mankai-crm' ), $text( $type_data['cancellation_policy'] ?? '' ) ),
	);

	$out = array();
	foreach ( $notes as $note ) {
		if ( '' !== $note[1] ) {
			$out[] = array(
				'title' => (string) $note[0],
				'html'  => (string) $note[1],
			);
		}
	}
	return $out;
}

/**
 * The Session details row under Booking details: the type and the photos,
 * opening the panel. When they're due is on the Client gallery card.
 *
 * @param int                 $session_id Session post ID.
 * @param array<string,mixed> $type_data  Session type row.
 * @return array<string,mixed>|null Row spec for mankai_portal_session_render_booking_detail_row(); null without a session type.
 */
function mankai_portal_session_details_row( $session_id, array $type_data = array() ) {
	if ( '' === sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) ) ) {
		return null;
	}
	$details = mankai_portal_session_details( $session_id, $type_data );
	$sub     = array_filter( array( $details['type'], $details['images'] ) );
	return array(
		'icon'        => 'dashicons-camera',
		'icon_mod'    => 'cp-sv-bd-row__icon--details',
		'title'       => __( 'Session details', 'mankai-crm' ),
		'sub'         => implode( ' · ', $sub ),
		'panel'       => 'details',
		'panel_title' => __( 'Session details', 'mankai-crm' ),
	);
}

/**
 * When the photos are due, for the Client gallery card: nothing once they're
 * delivered (the card says when) or when the type sets no delivery days; late
 * once the date has passed.
 *
 * @param int                 $session_id Session post ID.
 * @param array<string,mixed> $type_data  Session type row.
 * @return array{text:string,late:bool}|null Null when there is no line to show.
 */
function mankai_portal_session_gallery_due_data( $session_id, array $type_data ) {
	if ( function_exists( 'mankai_portal_session_type_row' ) ) {
		$type_data = mankai_portal_session_type_row( $session_id );
	}
	$due = mankai_portal_session_details_delivery( absint( $session_id ), absint( $type_data['turnaround_days'] ?? 0 ) );
	if ( '' === $due['short'] || $due['delivered'] ) {
		return null;
	}
	return array(
		'text' => '' !== $due['note'] ? $due['short'] . ' · ' . $due['note'] : $due['short'],
		'late' => (bool) $due['late'],
	);
}

/**
 * The due line's markup: a button that opens Edit session details, where the date is changed.
 *
 * @param array{text:string,late:bool} $due mankai_portal_session_gallery_due_data().
 * @return string Escaped markup.
 */
function mankai_portal_session_gallery_due_html( array $due ) {
	$html  = '<button type="button" class="cp-sv-side-gallery__due cp-sv-panel-trigger' . ( $due['late'] ? ' cp-sv-side-gallery__due--late' : '' ) . '" data-cp-panel="package" data-cp-panel-title="' . esc_attr__( 'Edit session details', 'mankai-crm' ) . '" title="' . esc_attr__( 'Change the due date', 'mankai-crm' ) . '">';
	$html .= '<span class="cp-sv-side-gallery__due-ico">' . mankai_portal_session_details_icon( 'calendar' ) . '</span>'; // Fixed SVG markup from mankai_portal_session_details_icon().
	return $html . '<span class="cp-sv-side-gallery__due-text">' . esc_html( $due['text'] ) . '</span></button>';
}

/**
 * Prints the due line on the Client gallery card (nothing when there is none).
 *
 * @param int                 $session_id Session post ID.
 * @param array<string,mixed> $type_data  Session type row.
 * @return void
 */
function mankai_portal_session_render_gallery_due( $session_id, array $type_data ) {
	$due = mankai_portal_session_gallery_due_data( $session_id, $type_data );
	if ( null !== $due ) {
		echo mankai_portal_session_gallery_due_html( $due ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
}

/**
 * A small line icon for the panel's facts.
 *
 * @param string $name clock|date|image|calendar|gallery|print|check|plus.
 * @return string SVG markup (fixed paths only).
 */
function mankai_portal_session_details_icon( $name ) {
	$paths = array(
		'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		'date'     => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
		'image'    => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/>',
		'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="m9 16 2 2 4-4"/>',
		'gallery'  => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0"/>',
		'print'    => '<path d="M6 9V2h12v7"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M6 14h12v8H6z"/>',
		'check'    => '<path d="M20 6 9 17l-5-5"/>',
		'plus'     => '<path d="M12 5v14M5 12h14"/>',
	);
	return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ( $paths[ $name ] ?? '' ) . '</svg>';
}

/**
 * Whether the "What's included" lines already state the photo count
 * ("35 edited images"), so the Photos list doesn't say it twice. A line with a
 * different number stays visible next to the count, which shows the mismatch.
 *
 * @param array<int,string> $lines Included lines.
 * @param int               $count Included images.
 * @return bool
 */
function mankai_portal_session_details_lists_count( array $lines, $count ) {
	if ( $count < 1 ) {
		return false;
	}
	foreach ( $lines as $line ) {
		if ( preg_match( '/(?<![\d.,])' . (int) $count . '(?![\d.,])[^.;]{0,40}\b(image|photo|picture|edit|shot|file)/i', $line ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The Photos facts: how many, when they're due, how long the gallery stays
 * open, and prints.
 *
 * @param array<string,mixed> $details mankai_portal_session_details() result.
 * @return array<int,array{0:string,1:string,2:string}> Icon, text, modifier class.
 */
function mankai_portal_session_details_photo_rows( array $details ) {
	$rows = array();
	if ( '' !== $details['images'] && ! mankai_portal_session_details_lists_count( $details['included'], (int) $details['image_count'] ) ) {
		$rows[] = array( 'image', $details['images'], '' );
	}
	$delivery = $details['delivery'];
	if ( '' !== $delivery['label'] ) {
		$when   = '' !== $delivery['note'] ? $delivery['label'] . ' · ' . $delivery['note'] : $delivery['label'];
		$rows[] = array( 'calendar', $when, $delivery['late'] ? 'cp-sv-details__fact--late' : '' );
	}
	if ( '' !== $details['access'] ) {
		$rows[] = array( 'gallery', $details['access'], '' );
	}
	if ( $details['prints'] ) {
		$rows[] = array( 'print', __( 'Clients can order prints', 'mankai-crm' ), '' );
	}
	return $rows;
}

/**
 * One titled section of the panel.
 *
 * @param string $id    Section key (heading id suffix).
 * @param string $title Heading.
 * @param string $body  Section markup, already escaped.
 * @return void
 */
function mankai_portal_session_details_section( $id, $title, $body ) {
	echo '<section class="cp-sv-details__group" aria-labelledby="cp-sv-details-' . esc_attr( $id ) . '">';
	echo '<h3 class="cp-sv-details__label" id="cp-sv-details-' . esc_attr( $id ) . '">' . esc_html( $title ) . '</h3>';
	echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by mankai_portal_admin_session_render_details_panel() from escaped parts.
	echo '</section>';
}

/**
 * A list of lines, each behind a solid icon: a check for what's included, a
 * plus for add-ons.
 *
 * @param array<int,array{0:string,1:string}> $items Line text and an optional hint shown on the right.
 * @param string                              $icon  check|plus.
 * @return string
 */
function mankai_portal_session_details_items( array $items, $icon ) {
	$html = '<ul class="cp-sv-details__list">';
	foreach ( $items as $item ) {
		$html .= '<li class="cp-sv-details__item"><span class="cp-sv-details__tick cp-sv-details__tick--' . esc_attr( $icon ) . '">' . mankai_portal_session_details_icon( $icon ) . '</span>';
		$html .= '<span class="cp-sv-details__text">' . esc_html( $item[0] ) . '</span>';
		if ( '' !== (string) ( $item[1] ?? '' ) ) {
			$html .= '<span class="cp-sv-details__hint">' . esc_html( (string) $item[1] ) . '</span>';
		}
		$html .= '</li>';
	}
	return $html . '</ul>';
}

/**
 * The Session details side panel: the type, its length and when it starts and
 * ends, what's included, the photos, the add-ons booked on top and the type's
 * notes for clients.
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_admin_session_render_details_panel( $session_id ) {
	$details = mankai_portal_session_details( absint( $session_id ) );

	echo '<div class="cp-entity-panel-embed cp-entity-panel-embed--details">';
	// The session context lets the Edit session details button open its panel from here.
	echo '<div class="cp-pu-update-shell cp-pu-update-shell--embed cp-sv-details" data-cp-ws-entity-ctx data-cp-entity-type="session" data-cp-entity-id="' . esc_attr( (string) absint( $session_id ) ) . '" data-cp-entity-panel-nonce="' . esc_attr( wp_create_nonce( 'mankai_portal_entity_panel' ) ) . '">';

	echo '<div class="cp-sv-details__head">';
	echo '<p class="cp-sv-details__type">' . esc_html( '' !== $details['type'] ? $details['type'] : __( 'No session type', 'mankai-crm' ) ) . '</p>';
	if ( '' !== $details['tagline'] ) {
		echo '<p class="cp-sv-details__tagline">' . esc_html( $details['tagline'] ) . '</p>';
	}
	if ( '' !== $details['duration'] ) {
		echo '<p class="cp-sv-details__length"><span class="cp-sv-details__fact-ico">' . mankai_portal_session_details_icon( 'clock' ) . '</span>' . esc_html( $details['duration'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup from mankai_portal_session_details_icon().
	}
	if ( '' !== $details['when'] ) {
		echo '<p class="cp-sv-details__length cp-sv-details__when"><span class="cp-sv-details__fact-ico">' . mankai_portal_session_details_icon( 'date' ) . '</span>' . esc_html( $details['when'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup from mankai_portal_session_details_icon().
	}
	echo '</div>';

	$included = array();
	foreach ( $details['included'] as $line ) {
		$included[] = array( $line, '' );
	}
	mankai_portal_session_details_section(
		'included',
		__( 'What’s included', 'mankai-crm' ),
		! empty( $included )
			? mankai_portal_session_details_items( $included, 'check' )
			: '<p class="cp-sv-details__empty">' . esc_html__( 'Nothing is listed yet. Add it in Edit session details.', 'mankai-crm' ) . '</p>'
	);

	$photos = mankai_portal_session_details_photo_rows( $details );
	if ( ! empty( $photos ) ) {
		$facts = '<ul class="cp-sv-details__facts">';
		foreach ( $photos as $row ) {
			$facts .= '<li class="cp-sv-details__fact' . ( '' !== $row[2] ? ' ' . esc_attr( $row[2] ) : '' ) . '">';
			$facts .= '<span class="cp-sv-details__fact-ico">' . mankai_portal_session_details_icon( $row[0] ) . '</span>';
			$facts .= '<span>' . esc_html( $row[1] ) . '</span></li>';
		}
		mankai_portal_session_details_section( 'photos', __( 'Photos', 'mankai-crm' ), $facts . '</ul>' );
	}

	if ( ! empty( $details['addons'] ) ) {
		$addons = array();
		foreach ( $details['addons'] as $addon ) {
			$addons[] = array( $addon['label'], $addon['hint'] );
		}
		mankai_portal_session_details_section( 'addons', __( 'Add-ons on this booking', 'mankai-crm' ), mankai_portal_session_details_items( $addons, 'plus' ) );
	}

	if ( ! empty( $details['notes'] ) ) {
		$notes = '<div class="cp-sv-details__notes">';
		foreach ( $details['notes'] as $note ) {
			$notes .= '<details class="cp-sv-details__note"><summary>' . esc_html( $note['title'] ) . '<span class="cp-sv-details__chev" aria-hidden="true"></span></summary>';
			$notes .= '<div class="cp-sv-details__prose">' . wp_kses_post( $note['html'] ) . '</div></details>';
		}
		mankai_portal_session_details_section( 'client', __( 'Client experience', 'mankai-crm' ), $notes . '</div>' );
	}

	// This session's own copy, or the type (which changes new bookings only; package-lock.php).
	echo '<div class="cp-pu-form-actions cp-ep-panel-footer cp-ep-panel-footer--row">';
	echo '<button type="button" class="crm-btn crm-btn--primary cp-sv-panel-trigger" data-cp-panel="package" data-cp-panel-title="' . esc_attr__( 'Edit session details', 'mankai-crm' ) . '">' . esc_html__( 'Edit this session', 'mankai-crm' ) . '</button>';
	if ( '' !== $details['edit_url'] ) {
		echo '<a class="crm-btn crm-btn--secondary" href="' . esc_url( $details['edit_url'] ) . '">' . esc_html__( 'Edit session type', 'mankai-crm' ) . '</a>';
	}
	echo '</div>';

	echo '</div></div>';
}
