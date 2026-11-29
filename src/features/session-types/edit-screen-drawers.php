<?php
/**
 * Session type editor (route session-types, ?cp_edit_st=): the slide-in drawers that hold its form fields.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The slide-in edit drawers, in their root. Every form field lives in one of them, so the whole form posts on save.
 *
 * @param array<string, mixed> $item Stored session type row.
 * @param string               $n    Form field name prefix (cp_st).
 * @param array<string, mixed> $view Editor values, with what the summary panels worked out.
 * @return void
 */
function mankai_portal_admin_session_type_edit_drawers( $item, $n, array $view ) {
	// Slide-in edit drawers (fields remain in the form for save).
	echo '<div class="cp-ste-drawer-root" id="cp-ste-drawer-root">';
	echo '<div class="cp-ste-drawer-backdrop" id="cp-ste-drawer-backdrop" hidden aria-hidden="true"></div>';

	mankai_portal_admin_session_type_edit_pricing_drawer( $item, $n, $view );
	mankai_portal_admin_session_type_edit_extras_drawer( $n, $view );
	mankai_portal_admin_session_type_edit_scheduling_drawer( $n, $view );
	mankai_portal_admin_session_type_edit_package_drawer( $n, $view );
	mankai_portal_admin_session_type_edit_addons_drawer( $n, $view );
	mankai_portal_admin_session_type_edit_client_drawer( $n, $view );
	do_action( 'mankai_portal_session_type_edit_after_client_drawer', $item, $n, $view ); // Client changes drawer (an add-on's self-service rules).
	mankai_portal_admin_session_type_edit_automation_drawer( $n, $view );
	mankai_portal_admin_session_type_edit_appearance_drawer( $n, $view );
	/**
	 * Fires after the editor's own drawers, inside the form, for a drawer a module adds (opened by
	 * a row from mankai_portal_session_type_editor_more_rows). Its fields post with the type's save.
	 *
	 * @param string               $key  The type's key ('' on the add screen).
	 * @param array<string, mixed> $item Stored session type row.
	 */
	do_action( 'mankai_portal_session_type_editor_drawers', (string) ( $view['key'] ?? '' ), is_array( $item ) ? $item : array() );

	echo '</div>'; // .cp-ste-drawer-root
}

/**
 * The Pricing & booking drawer: price and deposit, duration and delivery time, how clients pay, and the phase cards.
 *
 * @param array<string, mixed> $item Stored session type row.
 * @param string               $n    Form field name prefix.
 * @param array<string, mixed> $view Editor values.
 * @return void
 */
function mankai_portal_admin_session_type_edit_pricing_drawer( $item, $n, array $view ) {
	$st_billing_mode = $view['st_billing_mode'];
	$deposit_is_full = $view['deposit_is_full'];
	$price           = $view['price'];
	$ret_req_hidden  = $view['ret_req_hidden'];
	$deposit_fixed   = $view['deposit_fixed'];
	$dur             = $view['dur'];
	$turnover        = $view['turnover'];
	$dep_hidden_val  = $view['dep_hidden_val'];

	// ── Pricing & booking ──
	mankai_portal_admin_session_type_drawer_open( 'pricing', __( 'Pricing & booking', 'mankai-crm' ) );
	$st_pay_ui        = ( 'milestones' === $st_billing_mode ) ? 'phases' : ( $deposit_is_full ? 'full' : 'fixed' );
	$ret_block_hidden = ( 'fixed' !== $st_pay_ui );
	$price_row_hidden = ( 'phases' === $st_pay_ui );
	echo '<div class="cp-ste-grid ' . ( $ret_block_hidden ? 'cp-ste-grid--1' : 'cp-ste-grid--2' ) . '" id="cp-st-price-deposit-row"' . ( $price_row_hidden ? ' style="display:none;"' : '' ) . '>';
	echo '<div class="cp-ste-field" id="cp-st-price-field">';
	echo '<label for="cp-st-price">' . esc_html( sprintf( /* translators: %s: currency symbol */ __( 'Price (%s)', 'mankai-crm' ), trim( (string) $view['st_ed_sym'] ) ) ) . '</label>';
	echo '<input id="cp-st-price" type="number" min="0" step="0.01" name="' . esc_attr( $n ) . '[base_price]" value="' . esc_attr( $price ) . '" placeholder="0.00" />';
	echo '</div>';
	echo '<div id="cp-st-retainer-deposit-block" class="cp-ste-field cp-ste-deposit-amt"' . ( $ret_block_hidden ? ' style="display:none;"' : '' ) . '>';
	echo '<input type="hidden" id="cp-st-retainer-required-val" name="' . esc_attr( $n ) . '[retainer_required]" value="' . (int) $ret_req_hidden . '" />';
	echo '<div class="cp-ste-retainer-legacy-cb" style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;" aria-hidden="true">';
	echo '<input type="checkbox" id="cp-st-retainer-required-legacy" tabindex="-1" ' . checked( 1, $ret_req_hidden, false ) . ' />';
	echo '</div>';
	echo '<label for="cp-st-ret-amt">' . esc_html( sprintf( /* translators: %s: currency symbol */ __( 'Deposit (%s)', 'mankai-crm' ), trim( (string) $view['st_ed_sym'] ) ) ) . '</label>';
	echo '<input id="cp-st-ret-amt" type="number" min="0" step="0.01" value="' . esc_attr( '' !== $deposit_fixed ? $deposit_fixed : '0' ) . '" placeholder="0.00" />';
	echo '</div>';
	echo '</div>';

	echo '<div class="cp-ste-grid cp-ste-grid--2">';
	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-dur">' . esc_html__( 'Duration (min)', 'mankai-crm' ) . '</label>';
	echo '<input id="cp-st-dur" type="number" min="0" step="1" name="' . esc_attr( $n ) . '[default_duration]" value="' . esc_attr( (string) $dur ) . '" />';
	echo '</div>';
	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-turnover">' . esc_html__( 'Delivery (days)', 'mankai-crm' ) . '</label>';
	echo '<input id="cp-st-turnover" type="number" min="0" step="1" name="' . esc_attr( $n ) . '[turnaround_days]" value="' . esc_attr( (string) $turnover ) . '" placeholder="14" />';
	echo '</div>';
	echo '</div>';

	echo '<div class="cp-ste-drawer-section">';
	echo '<div class="cp-ste-quiet-label">' . esc_html__( 'How they pay', 'mankai-crm' ) . '</div>';
	echo '<input type="hidden" id="cp-st-deposit-at-booking" name="' . esc_attr( $n ) . '[deposit_at_booking]" value="' . esc_attr( $dep_hidden_val ) . '" />';
	echo '<div class="cp-ste-grid cp-ste-grid--1 cp-ste-deposit-options cp-ste-pay-options">';
	echo '<div class="cp-ste-field cp-ste-field--switch-only">';
	echo '<label class="cp-ste-option" for="cp-st-deposit-ui-fixed">';
	echo '<input class="cp-ste-option__input" type="radio" name="cp_st_deposit_ui" id="cp-st-deposit-ui-fixed" value="fixed"' . checked( $st_pay_ui, 'fixed', false ) . ' />';
	echo '<span class="cp-ste-option__check" aria-hidden="true"><span class="cp-ste-option__tick"></span></span>';
	echo '<span class="cp-ste-option__body"><span class="cp-ste-option__title">' . esc_html__( 'Deposit', 'mankai-crm' ) . '</span><span class="cp-ste-option__hint">' . esc_html__( 'Collect a set amount now; balance later.', 'mankai-crm' ) . '</span></span>';
	echo '</label>';
	echo '</div>';
	echo '<div class="cp-ste-field cp-ste-field--switch-only">';
	echo '<label class="cp-ste-option" for="cp-st-deposit-ui-full">';
	echo '<input class="cp-ste-option__input" type="radio" name="cp_st_deposit_ui" id="cp-st-deposit-ui-full" value="full"' . checked( $st_pay_ui, 'full', false ) . ' />';
	echo '<span class="cp-ste-option__check" aria-hidden="true"><span class="cp-ste-option__tick"></span></span>';
	echo '<span class="cp-ste-option__body"><span class="cp-ste-option__title">' . esc_html__( 'Pay in full', 'mankai-crm' ) . '</span><span class="cp-ste-option__hint">' . esc_html__( 'Price + add-ons at checkout.', 'mankai-crm' ) . '</span></span>';
	echo '</label>';
	echo '</div>';
	echo '<div class="cp-ste-field cp-ste-field--switch-only">';
	echo '<label class="cp-ste-option" for="cp-st-deposit-ui-phases">';
	echo '<input class="cp-ste-option__input" type="radio" name="cp_st_deposit_ui" id="cp-st-deposit-ui-phases" value="phases"' . checked( $st_pay_ui, 'phases', false ) . ' />';
	echo '<span class="cp-ste-option__check" aria-hidden="true"><span class="cp-ste-option__tick"></span></span>';
	echo '<span class="cp-ste-option__body"><span class="cp-ste-option__title">' . esc_html__( 'Phase billing', 'mankai-crm' ) . '</span><span class="cp-ste-option__hint">' . esc_html__( 'Split into invoices: booking, gallery, and later.', 'mankai-crm' ) . '</span></span>';
	echo '</label>';
	echo '</div>';
	echo '</div>';
	if ( function_exists( 'mankai_portal_admin_session_type_render_phase_billing_fields' ) ) {
		mankai_portal_admin_session_type_render_phase_billing_fields( is_array( $item ) ? $item : array() );
	}
	echo '</div>'; // drawer section
	mankai_portal_admin_session_type_drawer_close();
}

/**
 * The Extra photos drawer: custom per-photo and whole-gallery rates for this type, and their limit.
 *
 * @param string               $n    Form field name prefix.
 * @param array<string, mixed> $view Editor values.
 * @return void
 */
function mankai_portal_admin_session_type_edit_extras_drawer( $n, array $view ) {
	$up_override  = $view['up_override'];
	$global_hint  = $view['global_hint'];
	$settings_url = $view['settings_url'];
	$up_pp        = $view['up_pp'];
	$up_wg_on     = $view['up_wg_on'];
	$up_wg_price  = $view['up_wg_price'];
	$up_cap       = $view['up_cap'];

	// ── Extra photos ──
	mankai_portal_admin_session_type_drawer_open( 'extras', __( 'Extra photos', 'mankai-crm' ) );
	echo '<div class="cp-ste-field cp-ste-field--switch-only">';
	echo '<label class="cp-ste-option">';
	echo '<input type="hidden" name="' . esc_attr( $n ) . '[upsell][override]" value="0" />';
	echo '<input type="checkbox" class="cp-ste-option__input" id="cp-st-upsell-override" name="' . esc_attr( $n ) . '[upsell][override]" value="1"' . checked( 1, $up_override, false ) . ' />';
	echo '<span class="cp-ste-option__check" aria-hidden="true"><span class="cp-ste-option__tick"></span></span>';
	echo '<span class="cp-ste-option__body">';
	echo '<span class="cp-ste-option__title">' . esc_html__( 'Custom pricing for this type', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-ste-option__hint">' . esc_html( $global_hint ) . ' · <a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Studio defaults', 'mankai-crm' ) . '</a></span>';
	echo '</span>';
	echo '</label>';
	echo '</div>';
	echo '<div id="cp-st-upsell-custom"' . ( $up_override ? '' : ' style="display:none;"' ) . '>';
	echo '<div class="cp-ste-grid cp-ste-grid--2">';
	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-upsell-pp">' . esc_html( sprintf( /* translators: %s: currency symbol */ __( 'Per photo (%s)', 'mankai-crm' ), trim( (string) $view['st_ed_sym'] ) ) ) . '</label>';
	echo '<input id="cp-st-upsell-pp" type="number" min="0" step="0.01" name="' . esc_attr( $n ) . '[upsell][per_photo_rate]" value="' . esc_attr( $up_pp ) . '" placeholder="0.00" />';
	echo '</div>';
	echo '<div class="cp-ste-field" id="cp-st-upsell-wg-amt">';
	echo '<label for="cp-st-upsell-wg-price">' . esc_html( sprintf( /* translators: %s: currency symbol */ __( 'Whole gallery (%s)', 'mankai-crm' ), trim( (string) $view['st_ed_sym'] ) ) ) . '</label>';
	echo '<input type="hidden" name="' . esc_attr( $n ) . '[upsell][whole_gallery_enabled]" value="0" />';
	echo '<input type="checkbox" class="screen-reader-text" id="cp-st-upsell-wg-toggle" name="' . esc_attr( $n ) . '[upsell][whole_gallery_enabled]" value="1"' . checked( 1, $up_wg_on, false ) . ' tabindex="-1" aria-hidden="true" />';
	echo '<input id="cp-st-upsell-wg-price" type="number" min="0" step="0.01" name="' . esc_attr( $n ) . '[upsell][whole_gallery_price]" value="' . esc_attr( $up_wg_price ) . '" placeholder="' . esc_attr__( 'Leave blank = off', 'mankai-crm' ) . '" />';
	echo '</div>';
	echo '<div class="cp-ste-field cp-ste-field--full">';
	echo '<label for="cp-st-upsell-cap">' . esc_html__( 'Limit', 'mankai-crm' ) . '</label>';
	echo '<select id="cp-st-upsell-cap" name="' . esc_attr( $n ) . '[upsell][extras_cap_mode]">';
	echo '<option value="off"' . selected( 'off', $up_cap, false ) . '>' . esc_html__( 'No limit', 'mankai-crm' ) . '</option>';
	echo '<option value="warn"' . selected( 'warn', $up_cap, false ) . '>' . esc_html__( 'Warn', 'mankai-crm' ) . '</option>';
	echo '<option value="hard"' . selected( 'hard', $up_cap, false ) . '>' . esc_html__( 'Block', 'mankai-crm' ) . '</option>';
	echo '</select>';
	echo '</div>';
	echo '</div>';
	echo '</div>'; // #cp-st-upsell-custom
	mankai_portal_admin_session_type_drawer_close();
}

/**
 * The Scheduling drawer: the availability mode and the slot rules. The availability module adds its modes (filter
 * `mankai_portal_session_type_edit_availability_modes`) and prints their weekdays, hours and dates (action
 * `mankai_portal_session_type_edit_availability_fields`); without it the studio calendar is the one mode to choose.
 * A type saved with weekly hours or limited dates keeps that mode (booking honours it) until the studio chooses the
 * studio calendar here.
 *
 * @param string               $n    Form field name prefix.
 * @param array<string, mixed> $view Editor values.
 * @return void
 */
function mankai_portal_admin_session_type_edit_scheduling_drawer( $n, array $view ) {
	$avail_source = $view['avail_source'];

	// ── Scheduling ──
	mankai_portal_admin_session_type_drawer_open( 'scheduling', __( 'Scheduling', 'mankai-crm' ) );
	/**
	 * Filters the availability modes the Availability select offers.
	 *
	 * @param array<string, string> $modes Mode value => label. Free: the studio calendar.
	 * @param array<string, mixed>  $view  Editor values.
	 */
	$modes = apply_filters( 'mankai_portal_session_type_edit_availability_modes', array( 'global' => __( 'Studio calendar', 'mankai-crm' ) ), $view );
	/**
	 * Filters the help line under the Availability select.
	 *
	 * @param string $help         The help line.
	 * @param string $avail_source The type's mode.
	 */
	$avail_help = apply_filters( 'mankai_portal_session_type_edit_availability_help', __( 'Follows your studio hours. Blocked time and other sessions still take those slots.', 'mankai-crm' ), $avail_source );
	if ( ! isset( $modes[ $avail_source ] ) ) {
		// A mode saved with the add-on editor, which is not here: booking still honours it. Say what it is, and let the
		// studio keep it or go back to the studio calendar.
		echo '<div class="cp-ste-field">';
		echo '<label for="cp-st-avail-source">' . esc_html__( 'Availability', 'mankai-crm' ) . '</label>';
		echo '<select id="cp-st-avail-source" name="' . esc_attr( $n ) . '[availability_source]">';
		echo '<option value="keep" selected="selected">' . esc_html( rtrim( (string) ( $view['avail_summary'] ?? '' ), '.' ) ) . '</option>';
		echo '<option value="global">' . esc_html__( 'Studio calendar', 'mankai-crm' ) . '</option>';
		echo '</select>';
		echo '<span class="cp-ste-help" id="cp-st-avail-help">' . esc_html__( 'Booking keeps following these times until you choose the studio calendar.', 'mankai-crm' ) . '</span>';
		echo '</div>';
	} else {
		echo '<div class="cp-ste-field">';
		echo '<label for="cp-st-avail-source">' . esc_html__( 'Availability', 'mankai-crm' ) . '</label>';
		echo '<select id="cp-st-avail-source" name="' . esc_attr( $n ) . '[availability_source]">';
		foreach ( $modes as $mode_value => $mode_label ) {
			echo '<option value="' . esc_attr( $mode_value ) . '"' . selected( $avail_source, $mode_value, false ) . '>' . esc_html( $mode_label ) . '</option>';
		}
		echo '</select>';
		echo '<span class="cp-ste-help" id="cp-st-avail-help">' . esc_html( $avail_help ) . '</span>';
		echo '</div>';
	}
	/**
	 * Fires after the Availability select, where a mode prints its own fields.
	 *
	 * @param string               $n    Form field name prefix.
	 * @param array<string, mixed> $view Editor values.
	 */
	do_action( 'mankai_portal_session_type_edit_availability_fields', $n, $view );
	mankai_portal_admin_session_type_edit_slot_rule_fields( $n, $view );
	mankai_portal_admin_session_type_drawer_close();
}

/**
 * The Slot rules section: slot length, bookings per day, buffers and booking notice.
 *
 * @param string               $n    Form field name prefix.
 * @param array<string, mixed> $view Editor values.
 * @return void
 */
function mankai_portal_admin_session_type_edit_slot_rule_fields( $n, array $view ) {
	$slot_duration  = $view['slot_duration'];
	$max_bookings   = $view['max_bookings'];
	$buffer_before  = $view['buffer_before'];
	$buffer_after   = $view['buffer_after'];
	$booking_notice = $view['booking_notice'];

	echo '<div class="cp-ste-drawer-section">';
	echo '<div class="cp-ste-quiet-label">' . esc_html__( 'Slot rules', 'mankai-crm' ) . '</div>';
	echo '<div class="cp-ste-grid cp-ste-grid--2">';
	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-slot-dur">' . esc_html__( 'Slot (min)', 'mankai-crm' ) . '</label>';
	echo '<input id="cp-st-slot-dur" type="number" min="0" step="1" name="' . esc_attr( $n ) . '[slot_duration]" value="' . esc_attr( (string) $slot_duration ) . '" placeholder="' . esc_attr__( 'Same as duration', 'mankai-crm' ) . '" />';
	echo '</div>';
	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-max-book">' . esc_html__( 'Max / day', 'mankai-crm' ) . '</label>';
	echo '<input id="cp-st-max-book" type="number" min="0" step="1" name="' . esc_attr( $n ) . '[max_bookings_per_day]" value="' . esc_attr( (string) $max_bookings ) . '" placeholder="' . esc_attr__( 'Unlimited', 'mankai-crm' ) . '" />';
	echo '</div>';
	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-buffer-before">' . esc_html__( 'Buffer before', 'mankai-crm' ) . '</label>';
	echo '<input id="cp-st-buffer-before" type="number" min="0" step="5" name="' . esc_attr( $n ) . '[buffer_before]" value="' . esc_attr( (string) $buffer_before ) . '" placeholder="0" />';
	echo '</div>';
	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-buffer-after">' . esc_html__( 'Buffer after', 'mankai-crm' ) . '</label>';
	echo '<input id="cp-st-buffer-after" type="number" min="0" step="5" name="' . esc_attr( $n ) . '[buffer_after]" value="' . esc_attr( (string) $buffer_after ) . '" placeholder="0" />';
	echo '</div>';
	echo '<div class="cp-ste-field cp-ste-field--full">';
	echo '<label for="cp-st-notice">' . esc_html__( 'Notice (days)', 'mankai-crm' ) . '</label>';
	echo '<input id="cp-st-notice" type="number" min="0" step="1" name="' . esc_attr( $n ) . '[booking_notice_days]" value="' . esc_attr( (string) $booking_notice ) . '" />';
	echo '</div>';
	echo '</div>';
	echo '</div>'; // .cp-ste-drawer-section
}

/**
 * The Package drawer: what is included, how many images, and print ordering.
 *
 * @param string               $n    Form field name prefix.
 * @param array<string, mixed> $view Editor values.
 * @return void
 */
function mankai_portal_admin_session_type_edit_package_drawer( $n, array $view ) {
	$dlv                 = $view['dlv'];
	$included_images_val = $view['included_images_val'];
	$print_ordering      = $view['print_ordering'];

	// ── Package ──
	mankai_portal_admin_session_type_drawer_open( 'package', __( 'Package', 'mankai-crm' ) );
	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-dlv">' . esc_html__( 'What’s included', 'mankai-crm' ) . '</label>';
	echo '<textarea id="cp-st-dlv" name="' . esc_attr( $n ) . '[deliverables_included]" class="cp-ste-tall" rows="5" placeholder="' . esc_attr__( 'e.g. Online gallery', 'mankai-crm' ) . '">' . esc_textarea( $dlv ) . '</textarea>';
	echo '<span class="cp-ste-help">' . esc_html__( 'One item per line. Each shows as a bullet.', 'mankai-crm' ) . '</span>';
	echo '</div>';
	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-included-images">' . esc_html__( 'Included images', 'mankai-crm' ) . '</label>';
	echo '<input id="cp-st-included-images" type="number" min="0" step="1" name="' . esc_attr( $n ) . '[included_images]" value="' . esc_attr( (string) $included_images_val ) . '" placeholder="' . esc_attr__( '0 = unlimited', 'mankai-crm' ) . '" />';
	echo '</div>';
	echo '<div class="cp-ste-field cp-ste-field--switch-only">';
	echo '<label class="cp-ste-option">';
	echo '<input type="hidden" name="' . esc_attr( $n ) . '[print_ordering_enabled]" value="0" />';
	echo '<input type="checkbox" class="cp-ste-option__input" id="cp-st-print-ordering" name="' . esc_attr( $n ) . '[print_ordering_enabled]" value="1"' . checked( 1, $print_ordering, false ) . ' />';
	echo '<span class="cp-ste-option__check" aria-hidden="true"><span class="cp-ste-option__tick"></span></span>';
	echo '<span class="cp-ste-option__body"><span class="cp-ste-option__title">' . esc_html__( 'Print ordering', 'mankai-crm' ) . '</span></span>';
	echo '</label>';
	echo '</div>';
	mankai_portal_admin_session_type_drawer_close();
}

/**
 * The Add-ons drawer, when the add-ons module supplies it: its add-on rows and clone template. Without the module
 * there is no drawer (and no row opens one); nothing posts a catalog, and the stored one is carried on save
 * (mankai_portal_session_type_carry_addon_catalog()).
 *
 * @param string               $n    Form field name prefix.
 * @param array<string, mixed> $view Editor values.
 * @return void
 */
function mankai_portal_admin_session_type_edit_addons_drawer( $n, array $view ) {
	if ( empty( $view['st_addons_module'] ) ) {
		return;
	}

	// ── Add-ons ──
	mankai_portal_admin_session_type_drawer_open( 'addons', __( 'Add-ons', 'mankai-crm' ) );
	// The repeater, its clone template and its add button: the add-on's.
	do_action( 'mankai_portal_session_type_addons_editor', $n, $view );
	mankai_portal_admin_session_type_drawer_close();
}

/**
 * The Client experience drawer: contract and questionnaire requirements, the checkout contract, gallery access,
 * location, and the texts clients read before the session.
 *
 * @param string               $n    Form field name prefix.
 * @param array<string, mixed> $view Editor values.
 * @return void
 */
function mankai_portal_admin_session_type_edit_client_drawer( $n, array $view ) {
	$contract          = $view['contract'];
	$all_doc_templates = $view['all_doc_templates'];
	$preset_contract   = $view['preset_contract'];
	$questionnaire     = $view['questionnaire'];
	$gallery_days      = $view['gallery_days'];
	$location_options  = $view['location_options'];
	$loc_type          = $view['loc_type'];
	$loc_notes         = $view['loc_notes'];
	$what_expect       = $view['what_expect'];
	$prep_notes        = $view['prep_notes'];
	$cancel_policy     = $view['cancel_policy'];

	// ── Client experience ──
	mankai_portal_admin_session_type_drawer_open( 'client', __( 'Client experience', 'mankai-crm' ) );
	echo '<div class="cp-ste-drawer-section">';
	echo '<div class="cp-ste-quiet-label">' . esc_html__( 'Requirements', 'mankai-crm' ) . '</div>';
	echo '<div class="cp-ste-field cp-ste-field--switch-only">';
	echo '<label class="cp-ste-option">';
	echo '<input type="hidden" name="' . esc_attr( $n ) . '[contract_required]" value="0" />';
	echo '<input type="checkbox" class="cp-ste-option__input" id="cp-st-contract-req" name="' . esc_attr( $n ) . '[contract_required]" value="1"' . checked( 1, $contract, false ) . ' />';
	echo '<span class="cp-ste-option__check" aria-hidden="true"><span class="cp-ste-option__tick"></span></span>';
	echo '<span class="cp-ste-option__body"><span class="cp-ste-option__title">' . esc_html__( 'Require contract', 'mankai-crm' ) . '</span><span class="cp-ste-option__hint">' . esc_html__( 'Must be signed before the session. Choosing a checkout contract turns this on.', 'mankai-crm' ) . '</span></span>';
	echo '</label>';
	echo '</div>';
	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-preset-contract">' . esc_html__( 'Contract', 'mankai-crm' ) . '</label>';
	echo '<select id="cp-st-preset-contract" name="' . esc_attr( $n ) . '[preset_contract_template_id]">';
	echo '<option value="">' . esc_html__( 'None', 'mankai-crm' ) . '</option>';
	foreach ( $all_doc_templates as $dt ) {
		echo '<option value="' . esc_attr( $dt['id'] ?? '' ) . '"' . selected( $preset_contract, $dt['id'] ?? '', false ) . '>' . esc_html( $dt['title'] ?? __( 'Untitled', 'mankai-crm' ) ) . '</option>';
	}
	echo '</select>';
	echo '<span class="cp-ste-option__hint">' . esc_html__( 'Clients sign this during booking checkout, before payment. It is not sent again after they book.', 'mankai-crm' ) . '</span>';
	echo '</div>';
	echo '<div class="cp-ste-field cp-ste-field--switch-only">';
	echo '<label class="cp-ste-option">';
	echo '<input type="hidden" name="' . esc_attr( $n ) . '[questionnaire_required]" value="0" />';
	echo '<input type="checkbox" class="cp-ste-option__input" id="cp-st-questionnaire-req" name="' . esc_attr( $n ) . '[questionnaire_required]" value="1"' . checked( 1, $questionnaire, false ) . ' />';
	echo '<span class="cp-ste-option__check" aria-hidden="true"><span class="cp-ste-option__tick"></span></span>';
	echo '<span class="cp-ste-option__body"><span class="cp-ste-option__title">' . esc_html__( 'Require questionnaire', 'mankai-crm' ) . '</span><span class="cp-ste-option__hint">' . esc_html__( 'Must be completed before the session.', 'mankai-crm' ) . '</span></span>';
	echo '</label>';
	echo '</div>';
	echo '</div>';
	echo '<div class="cp-ste-grid cp-ste-grid--2">';
	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-gallery-days">' . esc_html__( 'Gallery access (days)', 'mankai-crm' ) . '</label>';
	echo '<input id="cp-st-gallery-days" type="number" min="0" step="1" name="' . esc_attr( $n ) . '[gallery_access_days]" value="' . esc_attr( (string) $gallery_days ) . '" />';
	echo '</div>';
	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-loc-type">' . esc_html__( 'Location type', 'mankai-crm' ) . '</label>';
	echo '<select id="cp-st-loc-type" name="' . esc_attr( $n ) . '[location_type]">';
	foreach ( $location_options as $lk => $ll ) {
		echo '<option value="' . esc_attr( $lk ) . '"' . selected( $loc_type, $lk, false ) . '>' . esc_html( $ll ) . '</option>';
	}
	echo '</select>';
	echo '</div>';
	echo '</div>';
	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-loc-notes">' . esc_html__( 'Location notes', 'mankai-crm' ) . '</label>';
	echo '<textarea id="cp-st-loc-notes" name="' . esc_attr( $n ) . '[location_notes]" rows="3" placeholder="' . esc_attr__( 'e.g. Held at studio in downtown. Travel up to 30 miles included.', 'mankai-crm' ) . '">' . esc_textarea( $loc_notes ) . '</textarea>';
	echo '</div>';
	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-expect">' . esc_html__( 'What to expect', 'mankai-crm' ) . '</label>';
	echo '<textarea id="cp-st-expect" name="' . esc_attr( $n ) . '[what_to_expect]" class="cp-ste-tall" rows="5" placeholder="' . esc_attr__( 'Walk clients through the session experience.', 'mankai-crm' ) . '">' . esc_textarea( $what_expect ) . '</textarea>';
	echo '</div>';
	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-prep">' . esc_html__( 'Preparation tips', 'mankai-crm' ) . '</label>';
	echo '<textarea id="cp-st-prep" name="' . esc_attr( $n ) . '[preparation_notes]" class="cp-ste-tall" rows="5" placeholder="' . esc_attr__( 'What should clients wear, bring, or do beforehand?', 'mankai-crm' ) . '">' . esc_textarea( $prep_notes ) . '</textarea>';
	echo '</div>';
	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-cancel">' . esc_html__( 'Cancellation policy', 'mankai-crm' ) . '</label>';
	echo '<textarea id="cp-st-cancel" name="' . esc_attr( $n ) . '[cancellation_policy]" rows="3" placeholder="' . esc_attr__( 'e.g. Deposit is non-refundable. Reschedule with 48-hour notice.', 'mankai-crm' ) . '">' . esc_textarea( $cancel_policy ) . '</textarea>';
	echo '</div>';
	mankai_portal_admin_session_type_drawer_close();
}

/**
 * The Automation drawer: the workflow to apply and whether new sessions get a draft gallery.
 *
 * @param string               $n    Form field name prefix.
 * @param array<string, mixed> $view Editor values.
 * @return void
 */
function mankai_portal_admin_session_type_edit_automation_drawer( $n, array $view ) {
	$preset_form    = $view['preset_form'];
	$all_workflows  = $view['all_workflows'];
	$preset_wf      = $view['preset_wf'];
	$preset_gallery = $view['preset_gallery'];

	// ── Automation ──
	mankai_portal_admin_session_type_drawer_open( 'automation', __( 'Automation', 'mankai-crm' ) );
	echo '<input type="hidden" name="' . esc_attr( $n ) . '[preset_form_id]" value="' . esc_attr( $preset_form ) . '" />';
	echo '<div class="cp-ste-grid cp-ste-grid--2">';
	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-preset-wf">' . esc_html__( 'Auto-apply workflow', 'mankai-crm' ) . '</label>';
	echo '<select id="cp-st-preset-wf" name="' . esc_attr( $n ) . '[preset_workflow_id]">';
	echo '<option value="">' . esc_html__( 'None', 'mankai-crm' ) . '</option>';
	foreach ( $all_workflows as $wf ) {
		echo '<option value="' . esc_attr( $wf['id'] ?? '' ) . '"' . selected( $preset_wf, $wf['id'] ?? '', false ) . '>' . esc_html( $wf['title'] ?? __( 'Untitled', 'mankai-crm' ) ) . '</option>';
	}
	echo '</select></div>';
	echo '</div>';
	echo '<div class="cp-ste-field cp-ste-field--switch-only">';
	echo '<label class="cp-ste-option">';
	echo '<input type="hidden" name="' . esc_attr( $n ) . '[preset_gallery_enabled]" value="0" />';
	echo '<input type="checkbox" class="cp-ste-option__input" id="cp-st-preset-gallery" name="' . esc_attr( $n ) . '[preset_gallery_enabled]" value="1"' . checked( 1, $preset_gallery, false ) . ' />';
	echo '<span class="cp-ste-option__check" aria-hidden="true"><span class="cp-ste-option__tick"></span></span>';
	echo '<span class="cp-ste-option__body"><span class="cp-ste-option__title">' . esc_html__( 'Auto-create gallery', 'mankai-crm' ) . '</span><span class="cp-ste-option__hint">' . esc_html__( 'Adds a draft gallery for new sessions of this type.', 'mankai-crm' ) . '</span></span>';
	echo '</label>';
	echo '</div>';
	mankai_portal_admin_session_type_drawer_close();
}

/**
 * The Appearance & status drawer: color label, featured image, offer window and active switch.
 *
 * @param string               $n    Form field name prefix.
 * @param array<string, mixed> $view Editor values.
 * @return void
 */
function mankai_portal_admin_session_type_edit_appearance_drawer( $n, array $view ) {
	$color_options      = $view['color_options'];
	$color              = $view['color'];
	$featured_image_url = $view['featured_image_url'];
	$featured_image     = $view['featured_image'];
	$ow_labels          = $view['ow_labels'];
	$offering_window    = $view['offering_window'];
	$active             = $view['active'];

	// ── Appearance & status ──
	mankai_portal_admin_session_type_drawer_open( 'appearance', __( 'Appearance & status', 'mankai-crm' ) );
	if ( ! empty( $color_options ) ) {
		echo '<div class="cp-ste-field">';
		echo '<label>' . esc_html__( 'Color label', 'mankai-crm' ) . '</label>';
		echo '<div class="cp-st-color-picker" role="radiogroup" aria-label="' . esc_attr__( 'Color label', 'mankai-crm' ) . '">';
		foreach ( $color_options as $ckey => $cdef ) {
			$is_none  = ( '' === $ckey );
			$opt_id   = 'cp-st-color-' . ( $is_none ? 'none' : $ckey );
			$sw_style = $is_none ? '' : ' style="background-color:' . esc_attr( $cdef['hex'] ) . ';"';
			echo '<label class="cp-st-color-picker__opt' . ( $is_none ? ' cp-st-color-picker__opt--none' : '' ) . '" for="' . esc_attr( $opt_id ) . '" title="' . esc_attr( $cdef['label'] ) . '">';
			echo '<input type="radio" id="' . esc_attr( $opt_id ) . '" name="' . esc_attr( $n ) . '[color]" value="' . esc_attr( $ckey ) . '"' . checked( $color, $ckey, false ) . ' />';
			echo '<span class="cp-st-color-picker__swatch' . ( $is_none ? '' : ' cp-st-color-picker__swatch--' . esc_attr( $ckey ) ) . '"' . $sw_style . ' aria-hidden="true"></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $sw_style is '' or a style attribute built with esc_attr() at the top of this loop.
			echo '<span class="screen-reader-text">' . esc_html( $cdef['label'] ) . '</span>';
			echo '</label>';
		}
		echo '</div>';
		echo '</div>';
	}
	echo '<div class="cp-ste-field cp-st-featured">';
	echo '<span class="cp-st-featured__label">' . esc_html__( 'Featured image', 'mankai-crm' ) . '</span>';
	$feat_add_lbl    = __( 'Add image', 'mankai-crm' );
	$feat_change_lbl = __( 'Change image', 'mankai-crm' );
	echo '<div class="cp-st-featured__tile' . ( $featured_image_url ? ' is-filled' : ' is-empty' ) . '" id="cp-st-featured-tile">';
	echo '<div class="cp-st-featured__preview" id="cp-st-featured-preview">';
	if ( $featured_image_url ) {
		echo '<img src="' . esc_url( $featured_image_url ) . '" alt="" />';
	}
	echo '</div>';
	echo '<button type="button" class="cp-st-featured__select" id="cp-st-featured-select">';
	echo '<span class="cp-st-featured__select-label" id="cp-st-featured-select-label">' . esc_html( $featured_image_url ? $feat_change_lbl : $feat_add_lbl ) . '</span>';
	echo '</button>';
	echo '<button type="button" class="cp-st-featured__remove" id="cp-st-featured-remove" aria-label="' . esc_attr__( 'Remove featured image', 'mankai-crm' ) . '"' . ( $featured_image_url ? '' : ' hidden' ) . '>';
	echo '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>';
	echo '</button>';
	echo '</div>';
	echo '<input type="hidden" id="cp-st-featured-id" name="' . esc_attr( $n ) . '[featured_image]" value="' . esc_attr( (string) $featured_image ) . '" />';
	echo '</div>';
	if ( function_exists( 'mankai_portal_admin_session_type_extra_images_field' ) ) {
		mankai_portal_admin_session_type_extra_images_field( $n, isset( $view['featured_images'] ) ? $view['featured_images'] : array() );
	}
	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-offering-window">' . esc_html__( 'When is this available?', 'mankai-crm' ) . '</label>';
	echo '<select id="cp-st-offering-window" name="' . esc_attr( $n ) . '[offering_window]">';
	foreach ( $ow_labels as $ow_key => $ow_lbl ) {
		echo '<option value="' . esc_attr( $ow_key ) . '"' . selected( $offering_window, $ow_key, false ) . '>' . esc_html( $ow_lbl ) . '</option>';
	}
	echo '</select>';
	echo '<span class="cp-ste-help">' . esc_html__( 'Shown on the session types list. First and last dates in Scheduling control the website calendar.', 'mankai-crm' ) . '</span>';
	echo '</div>';
	echo '<div class="cp-ste-field cp-ste-field--switch-only">';
	echo '<label class="cp-ste-option">';
	echo '<input type="hidden" name="' . esc_attr( $n ) . '[active]" value="0" />';
	echo '<input type="checkbox" class="cp-ste-option__input" id="cp-st-active" name="' . esc_attr( $n ) . '[active]" value="1"' . checked( 1, $active, false ) . ' />';
	echo '<span class="cp-ste-option__check" aria-hidden="true"><span class="cp-ste-option__tick"></span></span>';
	echo '<span class="cp-ste-option__body"><span class="cp-ste-option__title">' . esc_html__( 'This session type is active', 'mankai-crm' ) . '</span><span class="cp-ste-option__hint">' . esc_html__( 'When off, clients will not see this in booking forms.', 'mankai-crm' ) . '</span></span>';
	echo '</label>';
	echo '</div>';
	mankai_portal_admin_session_type_drawer_close();
}

/**
 * The hooks through which a module prints a piece of the editor (a drawer, its fields or its script): each one that has
 * a callback needs an answer in the browser-drawn editor before the editor may draw instead of the PHP page
 * (src/app/screens/session-types.php).
 *
 * @return array<int,array{0:string,1:string}> [ kind (action or filter), hook name ].
 */
function mankai_portal_session_type_editor_piece_hooks() {
	return array(
		array( 'action', 'mankai_portal_session_type_edit_after_client_drawer' ),
		array( 'action', 'mankai_portal_session_type_editor_drawers' ),
		array( 'action', 'mankai_portal_session_type_edit_availability_fields' ),
		array( 'action', 'mankai_portal_session_type_addons_editor' ),
		array( 'action', 'mankai_portal_session_type_editor_scripts' ),
		array( 'filter', 'mankai_portal_session_type_editor_script_deps' ),
	);
}
