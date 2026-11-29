<?php
/**
 * Session type editor (route session-types, ?cp_edit_st=): the strings and settings its live preview script reads
 * (window.mankaiStEditor.strings, printed by mankai_portal_admin_session_type_print_editor_script()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The live preview's strings and settings (window.mankaiStEditor.strings), in the order the script has always
 * received them.
 *
 * @param array<string, mixed> $view Editor values, with what the summary panels worked out.
 * @return array<string, mixed>
 */
function mankai_portal_admin_session_type_edit_preview_strings( array $view ) {
	$ste_prev_color_map = mankai_portal_admin_session_type_edit_preview_color_map( $view['color_options'] );

	return array_merge(
		mankai_portal_admin_session_type_edit_preview_sentence_strings(),
		mankai_portal_admin_session_type_edit_preview_fact_strings( $view, $ste_prev_color_map ),
		mankai_portal_admin_session_type_edit_preview_calendar_strings()
	);
}

/**
 * Hex and label of each color choice for the preview's color swatch ("No color" left out).
 *
 * @param array<string, array<string, string>> $color_options Color choices (mankai_portal_session_type_color_options()).
 * @return array<string, array<string, string>>
 */
function mankai_portal_admin_session_type_edit_preview_color_map( $color_options ) {
	$ste_prev_color_map = array();
	foreach ( $color_options as $ckey => $cdef ) {
		if ( '' === $ckey ) {
			continue;
		}
		$ste_prev_color_map[ $ckey ] = array(
			'hex'   => (string) ( $cdef['hex'] ?? '' ),
			'label' => (string) ( $cdef['label'] ?? '' ),
		);
	}

	return $ste_prev_color_map;
}

/**
 * The preview's sentence parts (offer window, availability, requirements, payment, add-ons, delivery, images,
 * gallery access, extra photos, print ordering) and its deposit, phase and price fact formats.
 *
 * @return array<string, mixed>
 */
function mankai_portal_admin_session_type_edit_preview_sentence_strings() {
	return array(
		'dash'          => __( '-', 'mankai-crm' ),
		'offering'      => mankai_portal_session_type_offering_window_labels(),
		'availGlobal'   => __( 'Global calendar', 'mankai-crm' ),
		'availCustom'   => __( 'Custom schedule', 'mankai-crm' ),
		'active'        => __( 'Active', 'mankai-crm' ),
		'inactive'      => __( 'Inactive', 'mankai-crm' ),
		'reqY'          => __( 'required', 'mankai-crm' ),
		'reqN'          => __( 'optional', 'mankai-crm' ),
		'payFull'       => __( 'the full amount', 'mankai-crm' ),
		/* translators: %s: deposit amount, with currency symbol */
		'payDep'        => __( 'a %s deposit', 'mankai-crm' ),
		'payNone'       => __( 'nothing up front', 'mankai-crm' ),
		'addon0'        => __( 'No add-ons', 'mankai-crm' ),
		/* translators: %d: add-on count */
		'addon1'        => __( '%d add-on', 'mankai-crm' ),
		/* translators: %d: add-on count */
		'addonN'        => __( '%d add-ons', 'mankai-crm' ),
		'delivery0'     => __( 'a few days', 'mankai-crm' ),
		/* translators: %d: delivery time in days */
		'delivery1'     => __( '%d day', 'mankai-crm' ),
		/* translators: %d: delivery time in days */
		'deliveryN'     => __( '%d days', 'mankai-crm' ),
		'incUnlimited'  => __( 'every image', 'mankai-crm' ),
		/* translators: %d: included image count */
		'inc1'          => __( '%d image', 'mankai-crm' ),
		/* translators: %d: included image count */
		'incN'          => __( '%d images', 'mankai-crm' ),
		'gaNone'        => __( 'with no expiry', 'mankai-crm' ),
		/* translators: %d: gallery access in days */
		'ga1'           => __( 'for %d day', 'mankai-crm' ),
		/* translators: %d: gallery access in days */
		'gaN'           => __( 'for %d days', 'mankai-crm' ),
		'upIncluded'    => __( 'already included', 'mankai-crm' ),
		// No JS reads these three today, but they are filled by steFmtMoney()
		// like every other money string in this bag, which now supplies the
		// currency symbol itself - so they must not carry their own '$'.
		/* translators: %s: price per extra photo, with currency symbol */
		'upEach'        => __( '%s each', 'mankai-crm' ),
		/* translators: %s: whole-gallery price, with currency symbol */
		'upUnlock'      => __( 'or %s to unlock all', 'mankai-crm' ),
		/* translators: %s: whole-gallery price, with currency symbol */
		'upUnlockOnly'  => __( '%s to unlock the whole gallery', 'mankai-crm' ),
		'upNone'        => __( 'free', 'mankai-crm' ),
		'printOn'       => __( 'available', 'mankai-crm' ),
		'printOff'      => __( 'not offered', 'mankai-crm' ),
		'depFull'       => __( 'Full amount', 'mankai-crm' ),
		'depNone'       => __( 'None', 'mankai-crm' ),
		'depPayFull'    => __( 'Pay in full at booking', 'mankai-crm' ),
		'phaseBilling'  => __( 'Phase billing', 'mankai-crm' ),
		/* translators: %s: deposit amount, with currency symbol */
		'depAmtFact'    => __( '%s deposit', 'mankai-crm' ),
		'depNoneFact'   => __( 'No deposit', 'mankai-crm' ),
		/* translators: %d: delivery days */
		'deliveryFact'  => __( '%d-day delivery', 'mankai-crm' ),
		// Bare placeholder: steFmtMoney() supplies the currency symbol, so there
		// is no longer any translatable text here to hand a translator.
		'priceFact'     => '%s',
		/* translators: %s: first-phase amount due at booking, with currency symbol */
		'phaseBookFact' => __( '%s at booking', 'mankai-crm' ),
		'colorNone'     => __( 'No color', 'mankai-crm' ),
		'slugAuto'      => __( 'auto from name', 'mankai-crm' ),
	);
}

/**
 * The preview's module-row fact formats (the wording the summary panels print), the color choices, the studio's
 * extra-photo defaults and the site currency.
 *
 * @param array<string, mixed>                 $view               Editor values, with what the summary panels worked out.
 * @param array<string, array<string, string>> $ste_prev_color_map Hex and label of each color choice.
 * @return array<string, mixed>
 */
function mankai_portal_admin_session_type_edit_preview_fact_strings( array $view, array $ste_prev_color_map ) {
	$g_pp        = $view['g_pp'];
	$g_wg_on     = $view['g_wg_on'];
	$g_wg_price  = $view['g_wg_price'];
	$st_ed_sym   = $view['st_ed_sym'];
	$st_ed_dec   = $view['st_ed_dec'];
	$global_hint = $view['global_hint'];

	return array(
		'colors'             => $ste_prev_color_map,
		'gPerPhoto'          => (float) ( $g_pp ?? 0 ),
		'gWgOn'              => ! empty( $g_wg_on ),
		'gWgPrice'           => (float) ( $g_wg_price ?? 0 ),
		'studioDefaults'     => __( 'Studio defaults', 'mankai-crm' ),
		'customPricing'      => __( 'Custom pricing', 'mankai-crm' ),
		'customUnset'        => __( 'Rates not set yet', 'mankai-crm' ),
		/* translators: %s: this type's price per extra photo, with currency symbol */
		'perPhoto'           => __( '%s / photo', 'mankai-crm' ),
		/* translators: %s: the studio's default price per extra photo, with currency symbol */
		'perPhotoExtra'      => __( '%s / extra photo', 'mankai-crm' ),
		'noPerPhoto'         => __( 'No per-photo charge', 'mankai-crm' ),
		/* translators: %s: whole-gallery price, with currency symbol */
		'wholeGal'           => __( '%s whole gallery', 'mankai-crm' ),
		// Currency symbol (with the separator an alphabetic symbol needs) for
		// the live-preview money helper, so the preview pane names the same
		// currency the saved page will render instead of a hardcoded '$'.
		'curSym'             => $st_ed_sym,
		'curDec'             => $st_ed_dec,
		'lang'               => function_exists( 'mankai_portal_document_lang_tag' ) ? mankai_portal_document_lang_tag() : 'en-US',
		'availStudio'        => __( 'Studio calendar', 'mankai-crm' ),
		/* translators: %d: minutes */
		'slotMins'           => __( '%d min slots', 'mankai-crm' ),
		/* translators: 1: buffer before minutes, 2: buffer after minutes */
		'buffersLbl'         => __( 'Buffers %1$d / %2$d min', 'mankai-crm' ),
		/* translators: %d: included image count */
		'imgN'               => __( '%d images', 'mankai-crm' ),
		'imgUnlimited'       => __( 'Unlimited images', 'mankai-crm' ),
		'printOnLbl'         => __( 'Print ordering on', 'mankai-crm' ),
		'printOffLbl'        => __( 'Print ordering off', 'mankai-crm' ),
		'globalHint'         => $global_hint,
		'contractReq'        => __( 'Contract required', 'mankai-crm' ),
		'contractOpt'        => __( 'Contract optional', 'mankai-crm' ),
		'questReq'           => __( 'Questionnaire required', 'mankai-crm' ),
		'questOpt'           => __( 'Questionnaire optional', 'mankai-crm' ),
		/* translators: %d: gallery access days */
		'galleryDays'        => __( '%d-day gallery', 'mankai-crm' ),
		'noWorkflow'         => __( 'No workflow', 'mankai-crm' ),
		'noContractTpl'      => __( 'No contract', 'mankai-crm' ),
		/* translators: %s: contract template title */
		'checkoutContract'   => __( 'Checkout contract: %s', 'mankai-crm' ),
		'noCheckoutContract' => __( 'No checkout contract', 'mankai-crm' ),
		'autoGalOn'          => __( 'Auto gallery on', 'mankai-crm' ),
		'autoGalOff'         => __( 'Auto gallery off', 'mankai-crm' ),
		'featSet'            => __( 'Featured image set', 'mankai-crm' ),
		'featNone'           => __( 'No featured image', 'mankai-crm' ),
		'noAddons'           => __( 'No add-ons', 'mankai-crm' ),
		'addon1Short'        => __( '1 add-on', 'mankai-crm' ),
		/* translators: %d: add-on count */
		'addonNShort'        => __( '%d add-ons', 'mankai-crm' ),
	);
}

/**
 * The preview's phase count formats.
 *
 * @return array<string, mixed>
 */
function mankai_portal_admin_session_type_edit_preview_calendar_strings() {
	return array(
		'phase1' => __( '1 phase', 'mankai-crm' ),
		/* translators: %d: phase count */
		'phaseN' => __( '%d phases', 'mankai-crm' ),
	);
}
