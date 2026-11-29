<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the account page should flatten for the PWA surface.
 *
 * @return bool
 */
function mankai_portal_as_is_pwa_surface() {
	return function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface();
}

// Account settings is always on for portal users. It is not a mankai_portal_module_enabled dimmer.

/**
 * Returns an empty profile notice for the settings page.
 *
 * @return string Empty string.
 */
function mankai_portal_shortcode_settings_profile_notice() {
	return '';
}

/**
 * Cover image behind the account header. Same landscape for every
 * client so the page is never a blank fade.
 *
 * @param int $user_id Viewing user (unused; kept for call-site compatibility).
 * @return string <img> markup or '' if the asset is missing.
 */
function mankai_portal_account_settings_cover_img( $user_id ) {
	unset( $user_id );
	$rel  = 'assets/img/account-settings-cover.jpg';
	$path = ( defined( 'MANKAI_PORTAL_DIR' ) ? trailingslashit( MANKAI_PORTAL_DIR ) : '' ) . $rel;
	if ( '' === $path || ! file_exists( $path ) ) {
		return '';
	}
	$url = ( defined( 'MANKAI_PORTAL_URL' ) ? trailingslashit( MANKAI_PORTAL_URL ) : '' ) . $rel;
	if ( '' === $url ) {
		return '';
	}
	$ver = function_exists( 'mankai_portal_get_asset_version' )
		? mankai_portal_get_asset_version( $rel, defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '' )
		: (string) filemtime( $path );
	return '<img src="' . esc_url( add_query_arg( 'ver', $ver, $url ) ) . '" alt="" decoding="async" />';
}

/**
 * Gift cards tab: card chips in a slider plus the add-a-code form.
 * Reuses the mankai_gc_add_to_account AJAX action from the billing wallet.
 *
 * @param int    $user_id  Viewing user.
 * @param string $currency Display currency.
 * @return string
 */
function mankai_portal_account_settings_gift_cards_html( $user_id, $currency ) {
	$cards = function_exists( 'mankai_gc_get_cards_for_user' ) ? (array) mankai_gc_get_cards_for_user( $user_id ) : array();
	$live  = array();
	foreach ( $cards as $g ) {
		if ( (float) ( $g['balance'] ?? 0 ) > 0 ) {
			$live[] = $g;
		}
	}

	$fmt = static function ( $amount ) use ( $currency ) {
		return function_exists( 'mankai_portal_format_money' )
			? wp_kses_post( mankai_portal_format_money( $amount, $currency ) )
			: esc_html( ( function_exists( 'mankai_portal_get_currency_symbol' ) ? mankai_portal_get_currency_symbol( $currency ) : '$' ) . number_format( (float) $amount, 2 ) );
	};

	$html  = '<div class="cp-as-field">';
	$html .= '<label for="cp-as-gc-code">' . esc_html__( 'Gift card code', 'mankai-crm' ) . '</label>';
	$html .= '<div class="cp-as-gc-add">';
	$html .= '<input type="text" id="cp-as-gc-code" class="cp-as-gc-input" spellcheck="false" autocomplete="off" inputmode="text" maxlength="19" placeholder="XXXX-XXXX-XXXX-XXXX" />';
	$html .= '<button type="button" id="cp-as-gc-addbtn" class="cp-as-gc-addbtn">' . esc_html__( 'Add', 'mankai-crm' ) . '</button>';
	$html .= '</div>';
	$html .= '</div>';
	$html .= '<div id="cp-as-gc-msg" class="cp-as-msg" style="display:none;"></div>';

	if ( ! empty( $live ) ) {
		$html .= '<div class="cp-as-gc-grid">';
		foreach ( $live as $g ) {
			$html .= '<div class="cp-as-gc-card">';
			$html .= '<div class="cp-as-gc-code">' . esc_html( (string) ( $g['code'] ?? '' ) ) . '</div>';
			$html .= '<div class="cp-as-gc-bal">' . $fmt( (float) ( $g['balance'] ?? 0 ) ) . '</div>';
			$html .= '</div>';
		}
		$html .= '</div>';
	} else {
		$html .= '<div class="cp-as-gc-empty">' . esc_html__( 'None yet.', 'mankai-crm' ) . '</div>';
	}

	return $html;
}

/**
 * Renders the client portal account settings page.
 *
 * @return string Portal markup, or an empty string when the visitor is logged out.
 */
function mankai_portal_shortcode_settings_page() {
	mankai_portal_set_active_route_hint( 'settings' );
	if ( ! is_user_logged_in() ) {
		return '';
	}

	$user        = wp_get_current_user();
	$user_id     = $user->ID;
	$first_name  = sanitize_text_field( (string) $user->first_name );
	$last_name   = sanitize_text_field( (string) $user->last_name );
	$email       = esc_html( $user->user_email );
	$username    = esc_html( $user->user_login );
	$phone       = sanitize_text_field( mankai_portal_user_phone( $user_id ) );
	$avatar_url  = mankai_portal_get_user_profile_picture_url( $user_id );
	$nonce       = wp_create_nonce( 'mankai_portal_profile' );
	$ajax_url    = admin_url( 'admin-ajax.php' );
	$support_url = mankai_portal_get_support_page_url();

	$member_since = '';
	if ( ! empty( $user->user_registered ) ) {
		$reg_ts = strtotime( $user->user_registered );
		if ( $reg_ts ) {
			$member_since = mankai_portal_client_date_wall( 'month_year', $reg_ts );
		}
	}

	$currency = function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD';

	$display_name = mankai_i18n_full_name( $first_name, $last_name );
	if ( '' === $display_name ) {
		$display_name = $username;
	}
	$initial = strtoupper( function_exists( 'mb_substr' ) ? mb_substr( $display_name, 0, 1 ) : substr( $display_name, 0, 1 ) );

	$hero_avatar = function_exists( 'mankai_ui_person_avatar' )
		? mankai_ui_person_avatar( $user_id, $display_name, 'xl' )
		: '<span class="cp-as-ava__initial">' . esc_html( $initial ) . '</span>';
	if ( ! function_exists( 'mankai_ui_person_avatar' ) && $avatar_url ) {
		$hero_avatar = '<img src="' . esc_url( $avatar_url ) . '" alt="" decoding="async" />';
	}

	$cover_img = mankai_portal_account_settings_cover_img( $user_id );

	$addr         = (array) get_user_meta( $user_id, '_mankai_portal_shipping_address', true );
	$addr_line1   = sanitize_text_field( (string) ( $addr['line1'] ?? '' ) );
	$addr_line2   = sanitize_text_field( (string) ( $addr['line2'] ?? '' ) );
	$addr_city    = sanitize_text_field( (string) ( $addr['city'] ?? '' ) );
	$addr_state   = sanitize_text_field( (string) ( $addr['state'] ?? '' ) );
	$addr_zip     = sanitize_text_field( (string) ( $addr['zip'] ?? '' ) );
	$addr_country = sanitize_text_field( (string) ( $addr['country'] ?? '' ) );

	$is_pwa = mankai_portal_as_is_pwa_surface();

	$html  = '<div class="cp-as' . ( $is_pwa ? ' cp-as--pwa' : '' ) . '">';
	$html .= '<div class="cp-as-cover' . ( '' === $cover_img ? ' cp-as-cover--none' : '' ) . '" aria-hidden="true">' . $cover_img . '</div>';

	$html .= '<div class="cp-as-page">';

	$html .= '<header class="cp-as-intro">';
	$html .= '<button type="button" class="cp-as-ava cp-as-ava--btn" data-cp-avatar-hero aria-label="' . esc_attr__( 'Change profile picture', 'mankai-crm' ) . '">';
	$html .= $hero_avatar;
	$html .= '<span class="cp-as-ava__hint" aria-hidden="true">' . esc_html__( 'Change photo', 'mankai-crm' ) . '</span>';
	$html .= '</button>';
	$html .= '<label for="cp-set-avatar" class="cp-as-sr">' . esc_html__( 'Photo', 'mankai-crm' ) . '</label>';
	$html .= '<input type="file" id="cp-set-avatar" accept="image/*" class="cp-as-upload__real" data-cp-avatar-input aria-label="' . esc_attr__( 'Profile picture file', 'mankai-crm' ) . '" />';
	$html .= '<h1 class="cp-as-title">' . esc_html( $display_name ) . '</h1>';
	$sub   = $email;
	if ( $member_since ) {
		/* translators: %s: month and year the account was created */
		$sub .= ' · ' . esc_html( sprintf( __( 'Since %s', 'mankai-crm' ), $member_since ) );
	}
	$html .= '<p class="cp-as-sub">' . $sub . '</p>';
	$html .= '</header>';

	$tabs = array(
		'profile'   => __( 'Profile', 'mankai-crm' ),
		'shipping'  => __( 'Shipping address', 'mankai-crm' ),
		'giftcards' => __( 'Gift cards', 'mankai-crm' ),
	);

	$html .= '<div class="cp-as-tabs" data-cp-as-tabs>';
	$html .= '<div class="cp-as-rim" role="tablist" aria-label="' . esc_attr__( 'Account sections', 'mankai-crm' ) . '">';
	$first = true;
	foreach ( $tabs as $key => $label ) {
		$html .= '<button type="button" class="cp-as-tab' . ( $first ? ' is-on' : '' ) . '" data-cp-as-tab="' . esc_attr( $key ) . '"';
		$html .= ' id="cp-as-tab-' . esc_attr( $key ) . '" role="tab" aria-controls="cp-as-body-' . esc_attr( $key ) . '"';
		$html .= ' aria-selected="' . ( $first ? 'true' : 'false' ) . '">' . esc_html( $label ) . '</button>';
		$first = false;
	}
	$html .= '</div>';

	$body_open = static function ( $key, $hidden ) {
		return '<div class="cp-as-body" id="cp-as-body-' . esc_attr( $key ) . '" role="tabpanel"'
			. ' aria-labelledby="cp-as-tab-' . esc_attr( $key ) . '" tabindex="0" data-cp-as-body="' . esc_attr( $key ) . '"'
			. ( $hidden ? ' hidden' : '' ) . '>';
	};

	$savebar = '<div class="cp-as-savebar">'
		. '<button type="submit" class="cp-settings-save cp-as-save" data-cp-settings-btn>' . esc_html__( 'Save', 'mankai-crm' ) . '</button>'
		. '<div class="cp-as-msg" data-cp-settings-msg></div>'
		. '</div>';

	$html .= '<form id="cp-settings-form" class="cp-as-form" enctype="multipart/form-data"' . mankai_portal_unsaved_guard_ajax_form_attrs() . '>';
	$html .= '<input type="hidden" name="_nonce" value="' . esc_attr( $nonce ) . '" />';

	$html .= $body_open( 'profile', false );
	$html .= '<div class="cp-as-inner">';
	$html .= '<div class="cp-as-row">';
	$html .= '<div class="cp-as-field"><label for="cp-set-fn">' . esc_html__( 'First Name', 'mankai-crm' ) . '</label><input type="text" id="cp-set-fn" name="first_name" value="' . esc_attr( $first_name ) . '" placeholder="' . esc_attr__( 'Jane', 'mankai-crm' ) . '" /></div>';
	$html .= '<div class="cp-as-field"><label for="cp-set-ln">' . esc_html__( 'Last Name', 'mankai-crm' ) . '</label><input type="text" id="cp-set-ln" name="last_name" value="' . esc_attr( $last_name ) . '" placeholder="' . esc_attr__( 'Smith', 'mankai-crm' ) . '" /></div>';
	$html .= '</div>';
	$html .= '<div class="cp-as-field"><label for="cp-set-ph">' . esc_html__( 'Phone', 'mankai-crm' ) . '</label><input type="tel" id="cp-set-ph" name="phone" value="' . esc_attr( $phone ) . '" placeholder="' . esc_attr__( '(555) 123-4567', 'mankai-crm' ) . '" /></div>' . mankai_i18n_portal_language_field( $user_id );

	$html .= '<hr class="cp-as-divider" />';
	$html .= '<h3 class="cp-as-h">' . esc_html__( 'Sign-in', 'mankai-crm' ) . '</h3>';
	$html .= '<div class="cp-as-readonly"><label>' . esc_html__( 'Email', 'mankai-crm' ) . '</label><div class="cp-as-readonly__val">' . $email . '</div></div>';
	$html .= '<div class="cp-as-readonly"><label>' . esc_html__( 'Username', 'mankai-crm' ) . '</label><div class="cp-as-readonly__val">' . $username . '</div></div>';
	$html .= '<p class="cp-as-note">' . sprintf(
		/* translators: %s: support page link */
		wp_kses_post( __( 'Need a change? <a href="%s">Message us</a>', 'mankai-crm' ) ),
		esc_url( $support_url )
	) . '</p>';

	$html .= $savebar;
	$html .= '</div>';
	$html .= '</div>';

	$html .= $body_open( 'shipping', true );
	$html .= '<div class="cp-as-inner">';
	$html .= '<div class="cp-as-field"><label for="cp-set-addr1">' . esc_html__( 'Address Line 1', 'mankai-crm' ) . '</label><input type="text" id="cp-set-addr1" name="shipping_line1" value="' . esc_attr( $addr_line1 ) . '" placeholder="' . esc_attr__( '123 Main St', 'mankai-crm' ) . '" /></div>';
	$html .= '<div class="cp-as-field"><label for="cp-set-addr2">' . esc_html__( 'Address Line 2', 'mankai-crm' ) . '</label><input type="text" id="cp-set-addr2" name="shipping_line2" value="' . esc_attr( $addr_line2 ) . '" placeholder="' . esc_attr__( 'Apt, Suite, Unit (optional)', 'mankai-crm' ) . '" /></div>';
	$html .= '<div class="cp-as-row">';
	$html .= '<div class="cp-as-field"><label for="cp-set-city">' . esc_html__( 'City', 'mankai-crm' ) . '</label><input type="text" id="cp-set-city" name="shipping_city" value="' . esc_attr( $addr_city ) . '" placeholder="' . esc_attr__( 'Minneapolis', 'mankai-crm' ) . '" /></div>';
	$html .= '<div class="cp-as-field"><label for="cp-set-state">' . esc_html__( 'State / Province', 'mankai-crm' ) . '</label><input type="text" id="cp-set-state" name="shipping_state" value="' . esc_attr( $addr_state ) . '" placeholder="' . esc_attr__( 'MN', 'mankai-crm' ) . '" /></div>';
	$html .= '</div>';
	$html .= '<div class="cp-as-row">';
	$html .= '<div class="cp-as-field"><label for="cp-set-zip">' . esc_html__( 'ZIP / Postal Code', 'mankai-crm' ) . '</label><input type="text" id="cp-set-zip" name="shipping_zip" value="' . esc_attr( $addr_zip ) . '" placeholder="' . esc_attr__( '55401', 'mankai-crm' ) . '" /></div>';
	$html .= '<div class="cp-as-field"><label for="cp-set-country">' . esc_html__( 'Country', 'mankai-crm' ) . '</label><input type="text" id="cp-set-country" name="shipping_country" value="' . esc_attr( $addr_country ) . '" placeholder="' . esc_attr__( 'United States', 'mankai-crm' ) . '" /></div>';
	$html .= '</div>';

	$html .= $savebar;
	$html .= '</div>';
	$html .= '</div>';

	$html .= '</form>';

	$html .= $body_open( 'giftcards', true );
	$html .= '<div class="cp-as-inner">';
	$html .= mankai_portal_account_settings_gift_cards_html( $user_id, $currency );
	$html .= '</div>';
	$html .= '</div>';

	$html .= '</div>';
	$html .= '</div>';

	$html .= '<div class="cp-as-photo-overlay" data-cp-as-photo-overlay hidden>';
	$html .= '<div class="cp-as-photo-backdrop" data-cp-as-photo-dismiss></div>';
	$html .= '<div class="cp-as-photo-modal" role="dialog" aria-modal="true" aria-labelledby="cp-as-photo-title">';
	$html .= '<div class="cp-as-photo-preview"><img data-cp-as-photo-preview alt="" /></div>';
	$html .= '<h2 id="cp-as-photo-title" class="cp-as-photo-title">' . esc_html__( 'Use this photo?', 'mankai-crm' ) . '</h2>';
	$html .= '<p class="cp-as-photo-name">' . esc_html( $display_name ) . '</p>';
	$html .= '<div class="cp-as-photo-actions">';
	$html .= '<button type="button" class="cp-as-photo-cancel" data-cp-as-photo-dismiss>' . esc_html__( 'Cancel', 'mankai-crm' ) . '</button>';
	$html .= '<button type="button" class="cp-as-photo-save" data-cp-as-photo-save>' . esc_html__( 'Save photo', 'mankai-crm' ) . '</button>';
	$html .= '</div>';
	$html .= '<div class="cp-as-msg" data-cp-as-photo-msg style="display:none;"></div>';
	$html .= '</div>';
	$html .= '</div>';

	$gc_nonce = wp_create_nonce( 'mankai_portal_billing' );

	ob_start();
	mankai_portal_print_script_file(
		'mankai-portal-account-settings',
		'assets/js/portal-account-settings.js',
		array(
			'mankaiPortalAccount' => array(
				'giftNonce' => $gc_nonce,
				'ajaxUrl'   => $ajax_url,
				'nonce'     => $nonce,
				'i18n'      => array(
					'enterCode'    => __( 'Enter a code.', 'mankai-crm' ),
					'adding'       => __( 'Adding…', 'mankai-crm' ),
					'added'        => __( 'Added.', 'mankai-crm' ),
					'add'          => __( 'Add', 'mankai-crm' ),
					'couldNotAdd'  => __( 'Could not add.', 'mankai-crm' ),
					'wentWrong'    => __( 'Something went wrong.', 'mankai-crm' ),
					'tryAgain'     => __( 'Try again.', 'mankai-crm' ),
					'savePhoto'    => __( 'Save photo', 'mankai-crm' ),
					'saving'       => __( 'Saving…', 'mankai-crm' ),
					'finishing'    => __( 'Finishing…', 'mankai-crm' ),
					'uploading'    => __( 'Uploading', 'mankai-crm' ),
					'couldNotSave' => __( 'Could not save.', 'mankai-crm' ),
					'save'         => __( 'Save', 'mankai-crm' ),
					'saved'        => __( 'Saved.', 'mankai-crm' ),
				),
			),
		)
	);
	$html .= (string) ob_get_clean();

	$html .= '</div>';

	return mankai_portal_wrap_portal( $html, 0, 'settings' );
}
