<?php
/**
 * Session type editor (route session-types, ?cp_edit_st=): the values it shows, read from the stored type row
 * once, in the order the editor has always read them, into one array keyed by the editor's variable names.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything the session type editor shows about one stored row, read once and in the order the editor has
 * always read it.
 *
 * @param array<string, mixed> $item Stored session type row (empty for a new type).
 * @return array<string, mixed> Keyed by the editor's variable names (key, label, price, avail_source, ...).
 */
function mankai_portal_admin_session_type_edit_values( $item ) {
	$view = array_merge(
		mankai_portal_admin_session_type_edit_basics_values( $item ),
		mankai_portal_admin_session_type_edit_field_values( $item ),
		mankai_portal_admin_session_type_edit_availability_values( $item )
	);
	$view = array_merge( $view, mankai_portal_admin_session_type_edit_billing_values( $item, $view['price'] ) );

	$view['location_options'] = mankai_portal_admin_session_type_edit_location_options();

	return $view;
}

/**
 * The stored row the editor opens for an address: the row with that key (an archived one too, so a bookmarked edit
 * address still opens), or an empty row for `new` and for a key that names no type.
 *
 * @param string                              $edit_key      The address's cp_edit_st (sanitize_key()).
 * @param array<int,array<string,mixed>>|null $session_types Every stored type; read from the settings when null.
 * @return array<string, mixed>
 */
function mankai_portal_admin_session_type_edit_item( $edit_key, $session_types = null ) {
	if ( null === $session_types ) {
		$settings      = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
		$session_types = is_array( $settings['session_types'] ?? null ) ? array_values( $settings['session_types'] ) : array();
	}
	foreach ( $session_types as $st ) {
		if ( sanitize_key( (string) ( $st['key'] ?? '' ) ) === $edit_key ) {
			return $st;
		}
	}
	return array();
}

/**
 * The Basics panel's values: key, display name, tagline, category and portfolio link, and the choices the
 * category and portfolio selects offer.
 *
 * @param array<string, mixed> $item Stored session type row.
 * @return array<string, mixed>
 */
function mankai_portal_admin_session_type_edit_basics_values( $item ) {
	$key                  = sanitize_key( (string) ( $item['key'] ?? '' ) );
	$label                = sanitize_text_field( (string) ( $item['label'] ?? '' ) );
	$tagline              = sanitize_text_field( (string) ( $item['tagline'] ?? '' ) );
	$st_category          = function_exists( 'mankai_session_type_category_slug' ) ? mankai_session_type_category_slug( $item['category'] ?? '' ) : sanitize_key( (string) ( $item['category'] ?? '' ) );
	$st_portfolio_url     = function_exists( 'mankai_session_type_sanitize_portfolio_url' ) ? mankai_session_type_sanitize_portfolio_url( $item['portfolio_url'] ?? '' ) : '';
	$st_portfolio_post_id = function_exists( 'mankai_session_type_sanitize_portfolio_post_id' ) ? mankai_session_type_sanitize_portfolio_post_id( $item['portfolio_post_id'] ?? 0 ) : 0;
	$st_portfolio_mode    = function_exists( 'mankai_session_type_portfolio_link_mode' )
		? mankai_session_type_portfolio_link_mode( is_array( $item ) ? $item : array() )
		: ( $st_portfolio_post_id > 0 ? (string) $st_portfolio_post_id : ( '' !== $st_portfolio_url ? 'custom' : '' ) );
	$st_portfolio_choices = mankai_portal_admin_session_type_edit_portfolio_choices( $st_portfolio_post_id );
	$st_cat_options       = mankai_portal_admin_session_type_edit_category_options( $st_category );

	return array(
		'key'                  => $key,
		'label'                => $label,
		'tagline'              => $tagline,
		'st_category'          => $st_category,
		'st_portfolio_url'     => $st_portfolio_url,
		'st_portfolio_mode'    => $st_portfolio_mode,
		'st_portfolio_choices' => $st_portfolio_choices,
		'st_cat_options'       => $st_cat_options,
	);
}

/**
 * The portfolio items the Portfolio link select offers. A type linked to an item the list leaves out (a draft,
 * say) keeps that item as a choice, so saving any other field does not drop the link.
 *
 * @param int $st_portfolio_post_id The type's portfolio post ID (0 when none).
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_admin_session_type_edit_portfolio_choices( $st_portfolio_post_id ) {
	$st_portfolio_choices = function_exists( 'mankai_session_type_portfolio_link_choices' )
		? mankai_session_type_portfolio_link_choices()
		: array();
	if ( $st_portfolio_post_id > 0 ) {
		$st_pf_known = false;
		foreach ( $st_portfolio_choices as $st_pf_choice ) {
			if ( (int) ( $st_pf_choice['id'] ?? 0 ) === $st_portfolio_post_id ) {
				$st_pf_known = true;
				break;
			}
		}
		if ( ! $st_pf_known ) {
			$st_pf_title            = function_exists( 'get_the_title' ) ? trim( (string) get_the_title( $st_portfolio_post_id ) ) : '';
			$st_portfolio_choices[] = array(
				'id'        => $st_portfolio_post_id,
				'title'     => ( '' !== $st_pf_title ) ? $st_pf_title : __( '(Portfolio item)', 'mankai-crm' ),
				'status'    => '',
				'term_name' => '',
			);
		}
	}
	return $st_portfolio_choices;
}

/**
 * The categories the Category select offers: the active ones, plus the type's own when it was switched off.
 *
 * @param string $st_category The type's category key ('' when uncategorised).
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_admin_session_type_edit_category_options( $st_category ) {
	$st_cat_options = function_exists( 'mankai_session_type_categories' ) ? mankai_session_type_categories( true ) : array();
	// A type parked on a category that was switched off must keep showing it,
	// or saving any other field on this screen would silently move the type to
	// uncategorised.
	if ( '' !== $st_category && function_exists( 'mankai_session_type_category' ) ) {
		$st_cat_known = false;
		foreach ( $st_cat_options as $st_cat_opt ) {
			if ( (string) $st_cat_opt['key'] === $st_category ) {
				$st_cat_known = true;
				break;
			}
		}
		if ( ! $st_cat_known ) {
			$st_cat_row = mankai_session_type_category( $st_category );
			if ( is_array( $st_cat_row ) ) {
				$st_cat_options[] = $st_cat_row;
			}
		}
	}
	return $st_cat_options;
}

/**
 * The type's appearance, price and deposit, package, and client values.
 *
 * @param array<string, mixed> $item Stored session type row.
 * @return array<string, mixed>
 */
function mankai_portal_admin_session_type_edit_field_values( $item ) {
	$color              = function_exists( 'mankai_portal_sanitize_session_type_color' ) ? mankai_portal_sanitize_session_type_color( $item['color'] ?? '' ) : sanitize_key( (string) ( $item['color'] ?? '' ) );
	$featured_image     = absint( $item['featured_image'] ?? 0 );
	$featured_image_url = mankai_portal_admin_session_type_edit_featured_image_url( $featured_image );
	$featured_images    = function_exists( 'mankai_portal_session_type_extra_image_ids' ) ? mankai_portal_session_type_extra_image_ids( $item ) : array();
	$desc               = wp_kses_post( (string) ( $item['description'] ?? '' ) );
	$dur                = isset( $item['default_duration'] ) ? (int) $item['default_duration'] : 60;
	$price              = (string) ( $item['base_price'] ?? '' );
	$ret_req            = ! empty( $item['retainer_required'] ) ? 1 : 0;
	$ret_amt            = (string) ( $item['retainer_amount'] ?? '' );
	$bpm_raw            = sanitize_key( (string) ( $item['booking_payment_mode'] ?? 'retainer' ) );
	$bpm                = 'pay_in_full' === $bpm_raw ? 'pay_in_full' : 'retainer';
	$dep_val            = function_exists( 'mankai_portal_session_type_get_deposit_at_booking' ) ? mankai_portal_session_type_get_deposit_at_booking( is_array( $item ) ? $item : array() ) : ( 'pay_in_full' === $bpm ? -1.0 : (float) $ret_amt );
	$deposit_is_full    = ( $dep_val < 0 );
	$deposit_fixed      = $deposit_is_full ? '' : (string) round( max( 0, $dep_val ), 2 );
	$dlv                = (string) ( $item['deliverables_included'] ?? '' );
	$addon_items        = isset( $item['addon_items'] ) && is_array( $item['addon_items'] ) ? array_values( $item['addon_items'] ) : array();
	$turnover           = isset( $item['turnaround_days'] ) ? (int) $item['turnaround_days'] : 0;
	$loc_type           = sanitize_key( (string) ( $item['location_type'] ?? 'any' ) );
	$loc_notes          = (string) ( $item['location_notes'] ?? '' );
	$what_expect        = (string) ( $item['what_to_expect'] ?? '' );
	$prep_notes         = (string) ( $item['preparation_notes'] ?? '' );
	$contract           = ! empty( $item['contract_required'] ) ? 1 : 0;
	$questionnaire      = ! empty( $item['questionnaire_required'] ) ? 1 : 0;
	$max_img            = isset( $item['max_gallery_images'] ) ? (int) $item['max_gallery_images'] : 0;
	$gallery_days       = isset( $item['gallery_access_days'] ) ? (int) $item['gallery_access_days'] : 30;
	$print_ordering     = ! empty( $item['print_ordering_enabled'] ) ? 1 : 0;
	$preset_images      = absint( $item['preset_included_images'] ?? 0 );
	$booking_notice     = isset( $item['booking_notice_days'] ) ? (int) $item['booking_notice_days'] : 1;
	$cancel_policy      = (string) ( $item['cancellation_policy'] ?? '' );
	$active             = ! isset( $item['active'] ) || ! empty( $item['active'] ) ? 1 : 0;

	return array(
		'color'              => $color,
		'featured_image'     => $featured_image,
		'featured_image_url' => $featured_image_url,
		'featured_images'    => $featured_images,
		'desc'               => $desc,
		'dur'                => $dur,
		'price'              => $price,
		'deposit_is_full'    => $deposit_is_full,
		'deposit_fixed'      => $deposit_fixed,
		'dlv'                => $dlv,
		'addon_items'        => $addon_items,
		'turnover'           => $turnover,
		'loc_type'           => $loc_type,
		'loc_notes'          => $loc_notes,
		'what_expect'        => $what_expect,
		'prep_notes'         => $prep_notes,
		'contract'           => $contract,
		'questionnaire'      => $questionnaire,
		'max_img'            => $max_img,
		'gallery_days'       => $gallery_days,
		'print_ordering'     => $print_ordering,
		'preset_images'      => $preset_images,
		'booking_notice'     => $booking_notice,
		'cancel_policy'      => $cancel_policy,
		'active'             => $active,
	);
}

/**
 * The featured image's preview URL: its large size, else its full size, else ''.
 *
 * @param int $featured_image Attachment ID (0 when none).
 * @return string
 */
function mankai_portal_admin_session_type_edit_featured_image_url( $featured_image ) {
	if ( ! $featured_image ) {
		return '';
	}
	$url = wp_get_attachment_image_url( $featured_image, 'large' );
	if ( ! $url ) {
		$url = wp_get_attachment_image_url( $featured_image, 'full' );
	}
	return (string) $url;
}

/**
 * When the type can be booked: its offer window, its saved availability mode with a plain summary of it, slot
 * rules, and whether a module supplies the add-on catalog. The Pro availability module adds the type's own days,
 * hours and dates for its editor (filter `mankai_portal_session_type_edit_availability_values`).
 *
 * @param array<string, mixed> $item Stored session type row.
 * @return array<string, mixed>
 */
function mankai_portal_admin_session_type_edit_availability_values( $item ) {
	$offering_window  = mankai_portal_session_type_normalize_offering_window( $item['offering_window'] ?? '' );
	$st_addons_module = function_exists( 'mankai_session_addons_offered' ) && mankai_session_addons_offered();
	$slot_duration    = isset( $item['slot_duration'] ) ? (int) $item['slot_duration'] : 0;
	$buffer_before    = isset( $item['buffer_before'] ) ? (int) $item['buffer_before'] : 0;
	$buffer_after     = isset( $item['buffer_after'] ) ? (int) $item['buffer_after'] : 0;
	$max_bookings     = isset( $item['max_bookings_per_day'] ) ? (int) $item['max_bookings_per_day'] : 2;

	$values = array(
		'offering_window'  => $offering_window,
		'avail_source'     => function_exists( 'mankai_bf_resolve_availability_source' ) ? mankai_bf_resolve_availability_source( is_array( $item ) ? $item : array() ) : 'global',
		'avail_summary'    => mankai_portal_session_type_availability_summary( is_array( $item ) ? $item : array() ),
		'st_addons_module' => $st_addons_module,
		'slot_duration'    => $slot_duration,
		'buffer_before'    => $buffer_before,
		'buffer_after'     => $buffer_after,
		'max_bookings'     => $max_bookings,
	);

	/**
	 * Filters the scheduling values of the session type editor.
	 *
	 * @param array<string, mixed> $values The values above; `avail_source` is the saved mode (global, weekly or limited).
	 * @param array<string, mixed> $item   Stored session type row.
	 */
	return apply_filters( 'mankai_portal_session_type_edit_availability_values', $values, is_array( $item ) ? $item : array() );
}

/**
 * How clients pay (in full or by phases), the phases, and the price the editor shows: with phase billing that is
 * the first phase's amount.
 *
 * @param array<string, mixed> $item  Stored session type row.
 * @param string               $price The stored base price.
 * @return array<string, mixed> st_billing_mode, st_milestones and price.
 */
function mankai_portal_admin_session_type_edit_billing_values( $item, $price ) {
	$st_billing_norm = function_exists( 'mankai_portal_session_type_normalize_billing_fields' )
		? mankai_portal_session_type_normalize_billing_fields( is_array( $item ) ? $item : array() )
		: array(
			'billing_mode' => 'pay_in_full',
			'milestones'   => array(),
		);
	$st_billing_mode = ( 'milestones' === ( $st_billing_norm['billing_mode'] ?? '' ) ) ? 'milestones' : 'pay_in_full';
	$st_milestones   = isset( $st_billing_norm['milestones'] ) && is_array( $st_billing_norm['milestones'] ) ? $st_billing_norm['milestones'] : array();
	if ( 'milestones' === $st_billing_mode && isset( $st_billing_norm['base_price'] ) ) {
		$price = (string) $st_billing_norm['base_price'];
	}

	return array(
		'st_billing_mode' => $st_billing_mode,
		'st_milestones'   => $st_milestones,
		'price'           => $price,
	);
}

/**
 * The location types the Location type select offers.
 *
 * @return array<string, string>
 */
function mankai_portal_admin_session_type_edit_location_options() {
	$location_options = array(
		'studio'  => __( 'Studio', 'mankai-crm' ),
		'outdoor' => __( 'Outdoor', 'mankai-crm' ),
		'on_site' => __( 'On-site / Client\'s Location', 'mankai-crm' ),
		'both'    => __( 'Studio + Outdoor', 'mankai-crm' ),
		'any'     => __( 'Flexible / Any', 'mankai-crm' ),
		'virtual' => __( 'Virtual / Remote', 'mankai-crm' ),
	);

	return $location_options;
}

/**
 * The site currency's symbol and decimals, and the short money format the summary facts use.
 *
 * @return array<string, mixed> st_ed_sym, st_ed_dec and fmt_money_short (a callable that formats one amount).
 */
function mankai_portal_admin_session_type_edit_money_format() {
	// Every figure in this editor is a session-type price, and session types are
	// stored in the portal foundation settings beside the site currency setting
	// itself - so they are denominated in the site default currency and there is
	// no per-entity currency to resolve. The symbol used to be a literal '$'
	// glued on at each of the nine call sites below (and baked into their
	// translatable strings, where no translator could move it), which reads
	// correctly only while the default is USD.
	$st_ed_cur = function_exists( 'mankai_portal_get_default_currency' ) ? (string) mankai_portal_get_default_currency() : 'USD';
	$st_ed_raw = function_exists( 'mankai_portal_get_currency_symbol' ) ? (string) mankai_portal_get_currency_symbol( $st_ed_cur ) : '$';
	$st_ed_sym = $st_ed_raw . (
		( function_exists( 'mankai_portal_currency_symbol_needs_space' ) && mankai_portal_currency_symbol_needs_space( $st_ed_raw ) )
			? ' '
			: ''
	);
	$st_ed_dec = function_exists( 'mankai_portal_get_currency_decimals' ) ? (int) mankai_portal_get_currency_decimals( $st_ed_cur ) : 2;

	$fmt_money_short = static function ( $n ) use ( $st_ed_sym, $st_ed_dec ) {
		$n   = (float) $n;
		$out = number_format( $n, $st_ed_dec );
		// The facts rows have always trimmed trailing zeros so "1200.00" reads
		// "1200". Only trim when there is a decimal point to trim back to: a
		// zero-decimal currency (JPY) formats as "500" and an unguarded rtrim
		// would eat the zeros and show "5".
		if ( false !== strpos( $out, '.' ) ) {
			$out = rtrim( rtrim( $out, '0' ), '.' );
		}
		return $st_ed_sym . $out;
	};

	return array(
		'st_ed_sym'       => $st_ed_sym,
		'st_ed_dec'       => $st_ed_dec,
		'fmt_money_short' => $fmt_money_short,
	);
}

/**
 * Extra-photo pricing: the type's own override, the studio defaults it falls back to, the defaults' one-line
 * hint and the link to where they are set.
 *
 * @param array<string, mixed> $item            Stored session type row.
 * @param callable             $fmt_money_short Short money format (mankai_portal_admin_session_type_edit_money_format()).
 * @return array<string, mixed>
 */
function mankai_portal_admin_session_type_edit_upsell_values( $item, callable $fmt_money_short ) {
	$upsell_cfg   = ( isset( $item['upsell'] ) && is_array( $item['upsell'] ) ) ? $item['upsell'] : array();
	$up_override  = ! empty( $upsell_cfg['override'] ) ? 1 : 0;
	$up_pp        = ( isset( $upsell_cfg['per_photo_rate'] ) && (float) $upsell_cfg['per_photo_rate'] > 0 ) ? (string) $upsell_cfg['per_photo_rate'] : '';
	$up_wg_on     = ! empty( $upsell_cfg['whole_gallery_enabled'] ) ? 1 : 0;
	$up_wg_price  = ( isset( $upsell_cfg['whole_gallery_price'] ) && (float) $upsell_cfg['whole_gallery_price'] > 0 ) ? (string) $upsell_cfg['whole_gallery_price'] : '';
	$up_cap       = isset( $upsell_cfg['extras_cap_mode'] ) && in_array( $upsell_cfg['extras_cap_mode'], array( 'off', 'warn', 'hard' ), true ) ? $upsell_cfg['extras_cap_mode'] : 'off';
	$global_up    = function_exists( 'mankai_portal_get_selection_pricing' ) ? mankai_portal_get_selection_pricing() : array();
	$g_pp         = (float) ( $global_up['per_photo_rate'] ?? 0 );
	$g_wg_on      = ! empty( $global_up['whole_gallery_enabled'] );
	$g_wg_price   = (float) ( $global_up['whole_gallery_price'] ?? 0 );
	$settings_url = mankai_admin_portal_get_settings_tab_url( 'gallery' );

	$global_summary   = array();
	$global_summary[] = $g_pp > 0
		/* translators: %s: the studio's default price per extra photo, with currency symbol */
		? sprintf( __( '%s / extra photo', 'mankai-crm' ), $fmt_money_short( $g_pp ) )
		: __( 'no per-photo charge', 'mankai-crm' );
	if ( $g_wg_on && $g_wg_price > 0 ) {
		/* translators: %s: the studio's default whole-gallery price, with currency symbol */
		$global_summary[] = sprintf( __( '%s whole gallery', 'mankai-crm' ), $fmt_money_short( $g_wg_price ) );
	}
	$global_hint = implode( ' · ', $global_summary );

	return array(
		'up_override'  => $up_override,
		'up_pp'        => $up_pp,
		'up_wg_on'     => $up_wg_on,
		'up_wg_price'  => $up_wg_price,
		'up_cap'       => $up_cap,
		'g_pp'         => $g_pp,
		'g_wg_on'      => $g_wg_on,
		'g_wg_price'   => $g_wg_price,
		'settings_url' => $settings_url,
		'global_hint'  => $global_hint,
	);
}

/**
 * The workflows and contract templates to choose from, the type's automation presets, and the color and offer
 * window choices.
 *
 * Only the studio's own workflows are offered: a system workflow sends one of the emails the CRM already sends
 * by itself, so choosing "Booking Confirmed" here sent every booking confirmation twice.
 *
 * @param array<string, mixed> $item Stored session type row.
 * @return array<string, mixed>
 */
function mankai_portal_admin_session_type_edit_preset_values( $item ) {
	$all_workflows     = function_exists( 'mankai_portal_wf_get_custom' ) ? mankai_portal_wf_get_custom() : array();
	$all_doc_templates = function_exists( 'mankai_portal_doc_get_templates' ) ? mankai_portal_doc_get_templates() : array();
	$preset_wf         = $item['preset_workflow_id'] ?? '';
	$preset_contract   = $item['preset_contract_template_id'] ?? '';
	$preset_form       = $item['preset_form_id'] ?? '';
	$preset_gallery    = ! empty( $item['preset_gallery_enabled'] );
	$color_options     = function_exists( 'mankai_portal_session_type_color_options' ) ? mankai_portal_session_type_color_options() : array();
	$ow_labels         = mankai_portal_session_type_offering_window_labels();

	return array(
		'all_workflows'     => $all_workflows,
		'all_doc_templates' => $all_doc_templates,
		'preset_wf'         => $preset_wf,
		'preset_contract'   => $preset_contract,
		'preset_form'       => $preset_form,
		'preset_gallery'    => $preset_gallery,
		'color_options'     => $color_options,
		'ow_labels'         => $ow_labels,
	);
}
