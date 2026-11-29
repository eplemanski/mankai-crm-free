<?php
/**
 * Staff print-shop split editor (print-products-edit).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The Products list's Select deletes shops in bulk; its AJAX handler loads with this file.
require_once __DIR__ . '/delete-shops.php';
require_once __DIR__ . '/editor-rows.php';

add_action( 'admin_init', 'mankai_portal_print_shop_editor_redirect_unknown', 5 );
add_action( 'template_redirect', 'mankai_portal_print_shop_editor_redirect_unknown', 1 );

add_action( 'wp_ajax_mankai_portal_save_print_shop', 'mankai_portal_ajax_save_print_shop' );
add_action( 'wp_ajax_mankai_portal_delete_print_shop', 'mankai_portal_ajax_delete_print_shop' );

/**
 * Whether the current user may edit print shops: admins only, like every other price. Editors,
 * Authors and Contributors (edit_posts) never change print prices (owner decision, 2026-09-24).
 *
 * @return bool
 */
function mankai_portal_print_shop_editor_can() {
	return current_user_can( 'manage_options' );
}

/**
 * Grid URL for Close / unknown-id redirect.
 *
 * @return string
 */
function mankai_portal_print_shop_editor_grid_url() {
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'print-products' );
	}
	return admin_url( 'admin.php?page=mankai&route=print-products' );
}

/**
 * Editor URL for a shop id or `new`.
 *
 * @param string $shop_id Shop id or `new`.
 * @return string
 */
function mankai_portal_print_shop_editor_url( $shop_id ) {
	$shop_id = (string) $shop_id;
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'print-products-edit', array( 'shop' => $shop_id ) );
	}
	return admin_url( 'admin.php?page=mankai&route=print-products-edit&shop=' . rawurlencode( $shop_id ) );
}

/**
 * `shop` query value.
 *
 * @return string
 */
function mankai_portal_print_shop_editor_query_shop() {
	if ( ! isset( $_GET['shop'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return '';
	}
	return sanitize_text_field( wp_unslash( $_GET['shop'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

/**
 * Redirect unknown / missing shop ids to the grid. `shop=new` stays.
 *
 * @return void
 */
function mankai_portal_print_shop_editor_redirect_unknown() {
	$route = '';
	if ( isset( $GLOBALS['mankai_admin_portal_current_route'] ) ) {
		$route = (string) $GLOBALS['mankai_admin_portal_current_route'];
	} elseif ( isset( $_GET['route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$route = sanitize_text_field( wp_unslash( $_GET['route'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
	if ( 'print-products-edit' !== $route ) {
		return;
	}
	$key = mankai_portal_print_shop_editor_query_shop();
	if ( 'new' === $key ) {
		return;
	}
	if ( '' !== $key && function_exists( 'mankai_portal_print_shop' ) && is_array( mankai_portal_print_shop( $key ) ) ) {
		return;
	}
	wp_safe_redirect( mankai_portal_print_shop_editor_grid_url() );
	exit;
}

/**
 * Blank shop used for `shop=new`. Not persisted.
 *
 * @return array<string,mixed>
 */
function mankai_portal_print_shop_editor_blank() {
	$payload = function_exists( 'mankai_portal_print_shops_payload' )
		? mankai_portal_print_shops_payload()
		: array(
			'shops'       => array(),
			'retired_ids' => array(),
		);
	$used    = function_exists( 'mankai_portal_print_shop_reserved_ids' )
		? mankai_portal_print_shop_reserved_ids( $payload )
		: array();
	$id      = function_exists( 'mankai_portal_print_shop_fresh_id' )
		? mankai_portal_print_shop_fresh_id( 'shop_', $used )
		: ( 'shop_' . bin2hex( random_bytes( 4 ) ) );

	return array(
		'id'       => $id,
		'name'     => '',
		'logo'     => '',
		'eta'      => '',
		'base'     => 0,
		'note'     => '',
		'enabled'  => true,
		'sizes'    => array(),
		'finishes' => array(),
		'frames'   => array(),
	);
}

/**
 * Size-row aria who-label (`8x10` or `new size`).
 *
 * @param mixed $w Width.
 * @param mixed $h Height.
 * @return string
 */
function mankai_portal_print_shop_editor_size_who( $w, $h ) {
	if ( is_numeric( $w ) && is_numeric( $h ) && (int) $w >= 1 && (int) $h >= 1 ) {
		return (int) $w . 'x' . (int) $h;
	}
	return __( 'new size', 'mankai-crm' );
}

/**
 * Table money input: prefix + padding that survives the table input rule.
 *
 * @param string $data_k     data-k value (price|extra).
 * @param mixed  $value      Numeric value.
 * @param string $aria_label Row-specific aria-label.
 * @return void
 */
function mankai_portal_print_shop_editor_echo_money( $data_k, $value, $aria_label ) {
	$sym   = function_exists( 'mankai_portal_get_currency_symbol' ) ? (string) mankai_portal_get_currency_symbol() : '$';
	$shown = mankai_portal_print_shop_editor_money_shown( $value );
	echo '<span class="cp-print-catalog-editor__money">';
	echo '<span class="crm-field__money-prefix" aria-hidden="true">' . esc_html( $sym ) . '</span>';
	echo '<input type="number" min="0" step="0.01" data-k="' . esc_attr( $data_k ) . '" value="' . esc_attr( $shown ) . '" placeholder="0.00" aria-label="' . esc_attr( $aria_label ) . '" />';
	echo '</span>';
}

/**
 * Size-row On switch.
 *
 * @param string $who Aria who-label.
 * @param bool   $on  Checked.
 * @return void
 */
function mankai_portal_print_shop_editor_echo_on_switch( $who, $on ) {
	echo '<label class="cp-print-catalog-editor__switch">';
	echo '<input type="checkbox" data-k="enabled"' . ( $on ? ' checked' : '' ) . ' aria-label="' . esc_attr( sprintf( /* translators: %s: size label */ __( 'On for %s', 'mankai-crm' ), $who ) ) . '" />';
	echo '<span class="cp-print-catalog-editor__switch-track"></span>';
	echo '</label>';
}

/**
 * Square trash control for a table row.
 *
 * @param string $kind size|finish|frame.
 * @param string $who  Aria who-label.
 * @return void
 */
function mankai_portal_print_shop_editor_echo_remove( $kind, $who ) {
	echo '<button type="button" class="cp-print-catalog-editor__remove" data-remove="' . esc_attr( $kind ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: row label */ __( 'Remove %s', 'mankai-crm' ), $who ) ) . '">';
	echo '<span class="dashicons dashicons-trash" aria-hidden="true"></span>';
	echo '</button>';
}

/**
 * One size table row.
 *
 * @param array<string,mixed> $row Size row.
 * @return void
 */
function mankai_portal_print_shop_editor_echo_size_row( $row ) {
	$data = mankai_portal_print_shop_editor_size_data( $row );
	$id   = $data['id'];
	$w_in = $data['w'];
	$h_in = $data['h'];
	$who  = $data['who'];
	$on   = $data['enabled'];

	echo '<tr data-kind="size" data-id="' . esc_attr( $id ) . '">';
	echo '<td class="cp-print-catalog-editor__size-cell">';
	echo '<span class="cp-print-catalog-editor__wh">';
	echo '<input type="number" min="1" step="1" data-k="w" value="' . esc_attr( $w_in ) . '" placeholder="W" aria-label="' . esc_attr( sprintf( /* translators: %s: size label */ __( 'Width for %s', 'mankai-crm' ), $who ) ) . '" />';
	echo '<span class="cp-print-catalog-editor__wh-x" aria-hidden="true">x</span>';
	echo '<input type="number" min="1" step="1" data-k="h" value="' . esc_attr( $h_in ) . '" placeholder="H" aria-label="' . esc_attr( sprintf( /* translators: %s: size label */ __( 'Height for %s', 'mankai-crm' ), $who ) ) . '" />';
	echo '</span></td>';
	echo '<td>';
	mankai_portal_print_shop_editor_echo_money( 'price', $data['price'], sprintf( /* translators: %s: size label */ __( 'Price for %s', 'mankai-crm' ), $who ) );
	echo '</td>';
	echo '<td class="cp-print-catalog-editor__on-cell">';
	mankai_portal_print_shop_editor_echo_on_switch( $who, $on );
	echo '</td>';
	echo '<td>';
	mankai_portal_print_shop_editor_echo_remove( 'size', $who );
	echo '</td>';
	echo '</tr>';
}

/**
 * One finish table row.
 *
 * @param array<string,mixed> $row Finish row.
 * @return void
 */
function mankai_portal_print_shop_editor_echo_finish_row( $row ) {
	$data = mankai_portal_print_shop_editor_finish_data( $row );
	$id   = $data['id'];
	$name = $data['name'];
	$who  = $data['who'];

	echo '<tr data-kind="finish" data-id="' . esc_attr( $id ) . '">';
	echo '<td><input type="text" data-k="name" value="' . esc_attr( $name ) . '" placeholder="' . esc_attr__( 'Matte', 'mankai-crm' ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: finish name */ __( 'Finish name for %s', 'mankai-crm' ), $who ) ) . '" /></td>';
	echo '<td>';
	mankai_portal_print_shop_editor_echo_money( 'extra', $data['extra'], sprintf( /* translators: %s: finish name */ __( 'Extra for %s', 'mankai-crm' ), $who ) );
	echo '</td>';
	echo '<td>';
	mankai_portal_print_shop_editor_echo_remove( 'finish', $who );
	echo '</td>';
	echo '</tr>';
}

/**
 * One frame table row.
 *
 * @param array<string,mixed> $row Frame row.
 * @return void
 */
function mankai_portal_print_shop_editor_echo_frame_row( $row ) {
	$data  = mankai_portal_print_shop_editor_frame_data( $row );
	$id    = $data['id'];
	$name  = $data['name'];
	$who   = $data['who'];
	$color = $data['color'];
	$width = $data['width'];

	echo '<tr data-kind="frame" data-id="' . esc_attr( $id ) . '">';
	echo '<td><input type="text" data-k="name" value="' . esc_attr( $name ) . '" placeholder="' . esc_attr__( 'Wood', 'mankai-crm' ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: frame name */ __( 'Frame name for %s', 'mankai-crm' ), $who ) ) . '" /></td>';
	echo '<td>';
	mankai_portal_print_shop_editor_echo_money( 'extra', $data['extra'], sprintf( /* translators: %s: frame name */ __( 'Extra for %s', 'mankai-crm' ), $who ) );
	echo '</td>';
	echo '<td class="cp-print-catalog-editor__color-cell">';
	echo '<input type="color" data-k="color" value="' . esc_attr( $color ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: frame name */ __( 'Color for %s', 'mankai-crm' ), $who ) ) . '" />';
	echo '</td>';
	echo '<td class="cp-print-catalog-editor__preview-cell">';
	echo '<input type="number" min="0" max="20" step="1" data-k="width" value="' . esc_attr( $width ) . '" placeholder="0" aria-label="' . esc_attr( sprintf( /* translators: %s: frame name */ __( 'Preview border for %s', 'mankai-crm' ), $who ) ) . '" />';
	echo '</td>';
	echo '<td>';
	mankai_portal_print_shop_editor_echo_remove( 'frame', $who );
	echo '</td>';
	echo '</tr>';
}

/**
 * AJAX: sanitize + validate + persist a shop.
 *
 * @return void
 */
function mankai_portal_ajax_save_print_shop() {
	if ( ! mankai_portal_print_shop_editor_can() ) {
		wp_send_json_error( __( 'Unauthorized.', 'mankai-crm' ), 403 );
	}
	check_ajax_referer( 'mankai_portal_print_shop_nonce', 'nonce' );

	$raw_str = isset( $_POST['shop'] ) ? sanitize_textarea_field( wp_unslash( $_POST['shop'] ) ) : ''; // JSON of plain text and numbers; decoded below and sanitized field by field in mankai_portal_print_shop_sanitize() (via mankai_portal_print_shop_save()).
	if ( ! is_string( $raw_str ) || '' === $raw_str ) {
		wp_send_json_error( __( 'No shop data received.', 'mankai-crm' ) );
	}
	$raw = mankai_request_sanitize_decoded( json_decode( $raw_str, true ), true ); // Every string cleaned as it is decoded; mankai_portal_print_shop_sanitize() then shapes each field.
	if ( ! is_array( $raw ) ) {
		wp_send_json_error( __( 'Invalid shop data.', 'mankai-crm' ) );
	}

	$saved = mankai_portal_print_shop_save( $raw );
	if ( is_wp_error( $saved ) ) {
		$messages = $saved->get_error_data();
		if ( ! is_array( $messages ) || array() === $messages ) {
			$messages = array( $saved->get_error_message() );
		}
		wp_send_json_error( array( 'messages' => array_values( $messages ) ) );
	}

	wp_send_json_success( array( 'id' => (string) ( $saved['id'] ?? '' ) ) );
}

/**
 * AJAX: delete a shop (id is retired).
 *
 * @return void
 */
function mankai_portal_ajax_delete_print_shop() {
	if ( ! mankai_portal_print_shop_editor_can() ) {
		wp_send_json_error( __( 'Unauthorized.', 'mankai-crm' ), 403 );
	}
	check_ajax_referer( 'mankai_portal_print_shop_nonce', 'nonce' );

	$id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
	if ( '' === $id || ! function_exists( 'mankai_portal_print_shop_delete' ) || ! mankai_portal_print_shop_delete( $id ) ) {
		wp_send_json_error( __( 'Could not delete that print shop.', 'mankai-crm' ) );
	}

	wp_send_json_success();
}

/**
 * The editor header's Actions menu, as markup: Delete print shop, the destructive item. The click asks first
 * (assets/js/print-shop-editor.js), then deletes the shop and returns to the list.
 *
 * @return string Escaped markup.
 */
function mankai_portal_print_shop_editor_header_actions() {
	return mankai_workspace_header_actions_menu(
		array(
			array(
				'label'  => __( 'Delete print shop', 'mankai-crm' ),
				'icon'   => 'trash',
				'danger' => true,
				'attrs'  => array( 'id' => 'psp-delete' ),
			),
		)
	);
}

/**
 * Route callback: split editor.
 *
 * @return void
 */
function mankai_admin_portal_print_products_edit_page() {
	$key    = mankai_portal_print_shop_editor_query_shop();
	$grid   = mankai_portal_print_shop_editor_grid_url();
	$is_new = ( 'new' === $key );
	$shop   = null;

	if ( $is_new ) {
		$shop = mankai_portal_print_shop_editor_blank();
	} elseif ( '' !== $key && function_exists( 'mankai_portal_print_shop' ) ) {
		$found = mankai_portal_print_shop( $key );
		$shop  = is_array( $found ) ? $found : null;
	}

	if ( ! is_array( $shop ) ) {
		wp_safe_redirect( $grid );
		exit;
	}

	$name       = isset( $shop['name'] ) ? (string) $shop['name'] : '';
	$heading    = mankai_portal_print_shop_editor_heading( $is_new, $name );
	$logo       = $shop['logo'] ?? '';
	$logo_id    = ( is_numeric( $logo ) && (int) $logo > 0 ) ? (int) $logo : 0;
	$thumb      = ( $logo_id && function_exists( 'wp_get_attachment_image_url' ) )
		? (string) wp_get_attachment_image_url( $logo_id, 'medium' )
		: '';
	$eta        = isset( $shop['eta'] ) ? (string) $shop['eta'] : '';
	$base       = isset( $shop['base'] ) ? (float) $shop['base'] : 0;
	$note       = isset( $shop['note'] ) ? (string) $shop['note'] : '';
	$enabled    = function_exists( 'mankai_portal_print_shop_is_enabled' )
		? mankai_portal_print_shop_is_enabled( $shop )
		: ( ! array_key_exists( 'enabled', $shop ) || ! empty( $shop['enabled'] ) );
	$sizes      = isset( $shop['sizes'] ) && is_array( $shop['sizes'] ) ? $shop['sizes'] : array();
	$finishes   = isset( $shop['finishes'] ) && is_array( $shop['finishes'] ) ? $shop['finishes'] : array();
	$frames     = isset( $shop['frames'] ) && is_array( $shop['frames'] ) ? $shop['frames'] : array();
	$sym        = function_exists( 'mankai_portal_get_currency_symbol' ) ? (string) mankai_portal_get_currency_symbol() : '$';
	$save_html  = $is_new ? '' : mankai_portal_print_shop_editor_header_actions();
	$save_html .= '<button type="button" id="psp-save" class="crm-btn crm-btn--success cp-ap-context-command-bar__save-cta" disabled>';
	$save_html .= '<span class="cp-ap-context-command-bar__label">' . esc_html__( 'Save', 'mankai-crm' ) . '</span>';
	$save_html .= '</button>';

	if ( function_exists( 'mankai_admin_portal_register_close_command_bar' ) ) {
		mankai_admin_portal_register_close_command_bar(
			$grid,
			$heading,
			'print-products-edit',
			array(
				'replaces_nav' => true,
				'right_html'   => $save_html,
			)
		);
	}

	if ( defined( 'MANKAI_PORTAL_FILE' ) ) {
		wp_enqueue_media(); // The shop's image pickers open the media modal.
		$js_rel  = 'assets/js/print-shop-editor.js';
		$js_path = trailingslashit( dirname( MANKAI_PORTAL_FILE ) ) . $js_rel;
		$js_ver  = file_exists( $js_path ) ? (string) filemtime( $js_path ) : ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0' );
		$js_deps = array( 'jquery' );
		foreach ( array( 'mankai-portal-toast', 'mankai-portal-dialog', 'mankai-portal-unsaved-guard' ) as $dep ) {
			if ( wp_script_is( $dep, 'registered' ) || wp_script_is( $dep, 'enqueued' ) ) {
				$js_deps[] = $dep;
			}
		}
		wp_enqueue_script(
			'mankai-print-shop-editor',
			plugins_url( $js_rel, MANKAI_PORTAL_FILE ),
			$js_deps,
			$js_ver,
			true
		);
		wp_localize_script(
			'mankai-print-shop-editor',
			'mankaiPrintShopEditor',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'mankai_portal_print_shop_nonce' ),
				'gridUrl'     => $grid,
				'editUrl'     => mankai_portal_print_shop_editor_url( 'SHOP_ID' ),
				'isNew'       => $is_new,
				'currency'    => $sym,
				'commonSizes' => mankai_portal_print_shop_editor_common_sizes(),
				'i18n'        => mankai_portal_print_shop_editor_words(),
			)
		);
	}

	echo '<div class="wrap cp-print-catalog-editor" id="psp-editor">';
	echo '<input type="hidden" id="psp-id" name="id" value="' . esc_attr( (string) ( $shop['id'] ?? '' ) ) . '" />';
	echo '<input type="hidden" id="psp-is-new" value="' . ( $is_new ? '1' : '0' ) . '" />';
	echo '<input type="hidden" id="psp-logo" name="logo" value="' . esc_attr( $logo_id ? (string) $logo_id : '' ) . '" />';

	echo '<aside class="cp-print-catalog-editor__aside">';
	echo '<div class="cp-print-catalog-editor__pane">';
	echo '<label class="cp-print-catalog-editor__toggle" for="psp-enabled">';
	echo '<span class="cp-print-catalog-editor__pill' . ( $enabled ? ' is-on' : '' ) . '" id="psp-enabled-pill">' . esc_html( $enabled ? __( 'Active', 'mankai-crm' ) : __( 'Inactive', 'mankai-crm' ) ) . '</span>';
	echo '<span class="cp-print-catalog-editor__switch">';
	echo '<input type="checkbox" id="psp-enabled" name="enabled"' . ( $enabled ? ' checked' : '' ) . ' />';
	echo '<span class="cp-print-catalog-editor__switch-track"></span>';
	echo '</span>';
	echo '</label>';

	echo '<button type="button" class="cp-print-catalog-editor__logo' . ( $thumb ? '' : ' is-empty' ) . '" id="psp-logo-btn" aria-label="' . esc_attr__( 'Add image', 'mankai-crm' ) . '">';
	if ( $thumb ) {
		echo '<img src="' . esc_url( $thumb ) . '" alt="" />';
	}
	echo '<span class="cp-print-catalog-editor__logo-cap">' . esc_html__( 'Add image', 'mankai-crm' ) . '</span>';
	echo '</button>';

	echo '<div class="crm-field">';
	echo '<label for="psp-name">' . esc_html__( 'Name', 'mankai-crm' ) . '</label>';
	echo '<input type="text" class="crm-field__input" id="psp-name" name="name" value="' . esc_attr( $name ) . '" placeholder="' . esc_attr_x( 'Print', 'a print product', 'mankai-crm' ) . '" />';
	echo '</div>';

	echo '<div class="crm-field">';
	echo '<label for="psp-eta">' . esc_html__( 'ETA', 'mankai-crm' ) . '</label>';
	echo '<input type="text" class="crm-field__input" id="psp-eta" name="eta" value="' . esc_attr( $eta ) . '" placeholder="' . esc_attr__( '7-10 business days', 'mankai-crm' ) . '" />';
	echo '</div>';

	echo '<div class="crm-field">';
	echo '<label for="psp-base">' . esc_html__( 'Base', 'mankai-crm' ) . '</label>';
	echo '<span class="crm-field__money">';
	echo '<span class="crm-field__money-prefix" aria-hidden="true">' . esc_html( $sym ) . '</span>';
	echo '<input type="number" class="crm-field__input" id="psp-base" name="base" min="0" step="0.01" value="' . esc_attr( $base > 0 ? (string) $base : '' ) . '" placeholder="0.00" />';
	echo '</span></div>';

	echo '<div class="crm-field">';
	echo '<label for="psp-note">' . esc_html__( 'Receipt note', 'mankai-crm' ) . '</label>';
	echo '<textarea class="crm-field__input" id="psp-note" name="note" rows="3" placeholder="' . esc_attr__( 'Shown on the receipt.', 'mankai-crm' ) . '">' . esc_textarea( $note ) . '</textarea>';
	echo '</div>';
	echo '</div>';

	echo '</aside>';

	echo '<div class="cp-print-catalog-editor__main">';
	echo '<div id="psp-errors" class="cp-print-catalog-editor__errors" hidden role="alert"></div>';

	echo '<section class="cp-print-catalog-editor__block">';
	echo '<h2>' . esc_html__( 'Sizes', 'mankai-crm' ) . '</h2>';
	echo '<p class="cp-print-catalog-editor__hint">' . esc_html__( 'Print size in inches.', 'mankai-crm' ) . '</p>';
	echo '<table class="cp-print-catalog-editor__table" data-psp-table="sizes"><thead><tr>';
	echo '<th>' . esc_html__( 'Size', 'mankai-crm' ) . '</th>';
	echo '<th>' . esc_html__( 'Price', 'mankai-crm' ) . '</th>';
	echo '<th class="cp-print-catalog-editor__on-cell">' . esc_html__( 'On', 'mankai-crm' ) . '</th>';
	echo '<th></th>';
	echo '</tr></thead><tbody id="psp-sizes">';
	foreach ( $sizes as $row ) {
		mankai_portal_print_shop_editor_echo_size_row( $row );
	}
	echo '</tbody></table>';
	echo '<div class="cp-print-catalog-editor__actions">';
	echo '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm" id="psp-add-size">' . esc_html__( 'Add size', 'mankai-crm' ) . '</button>';
	echo '<div class="cp-print-catalog-editor__common">';
	echo '<button type="button" class="crm-btn crm-btn--ghost crm-btn--sm" id="psp-add-common" aria-expanded="false">' . esc_html__( 'Common sizes', 'mankai-crm' ) . '</button>';
	echo '<div class="cp-print-catalog-editor__common-menu" id="psp-common-menu" hidden></div>';
	echo '</div></div></section>';

	echo '<section class="cp-print-catalog-editor__block">';
	echo '<h2>' . esc_html__( 'Finish', 'mankai-crm' ) . '</h2>';
	echo '<p class="cp-print-catalog-editor__hint">' . esc_html__( 'Print surface, not the frame.', 'mankai-crm' ) . '</p>';
	echo '<table class="cp-print-catalog-editor__table" data-psp-table="finishes"><thead><tr>';
	echo '<th>' . esc_html__( 'Finish', 'mankai-crm' ) . '</th>';
	echo '<th>' . esc_html__( 'Extra', 'mankai-crm' ) . '</th>';
	echo '<th></th>';
	echo '</tr></thead><tbody id="psp-finishes">';
	foreach ( $finishes as $row ) {
		mankai_portal_print_shop_editor_echo_finish_row( $row );
	}
	echo '</tbody></table>';
	echo '<div class="cp-print-catalog-editor__actions">';
	echo '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm" id="psp-add-finish">' . esc_html__( 'Add finish', 'mankai-crm' ) . '</button>';
	echo '</div></section>';

	echo '<section class="cp-print-catalog-editor__block">';
	echo '<h2>' . esc_html__( 'Frame', 'mankai-crm' ) . '</h2>';
	echo '<p class="cp-print-catalog-editor__hint">' . esc_html__( 'Optional. Works with any finish.', 'mankai-crm' ) . '</p>';
	echo '<table class="cp-print-catalog-editor__table" data-psp-table="frames"><thead><tr>';
	echo '<th>' . esc_html__( 'Frame', 'mankai-crm' ) . '</th>';
	echo '<th>' . esc_html__( 'Extra', 'mankai-crm' ) . '</th>';
	echo '<th class="cp-print-catalog-editor__color-cell">' . esc_html__( 'Color', 'mankai-crm' ) . '</th>';
	echo '<th class="cp-print-catalog-editor__preview-cell">' . esc_html__( 'Preview border', 'mankai-crm' ) . '</th>';
	echo '<th></th>';
	echo '</tr></thead><tbody id="psp-frames">';
	foreach ( $frames as $row ) {
		mankai_portal_print_shop_editor_echo_frame_row( $row );
	}
	echo '</tbody></table>';
	echo '<div class="cp-print-catalog-editor__actions">';
	echo '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm" id="psp-add-frame">' . esc_html__( 'Add frame', 'mankai-crm' ) . '</button>';
	echo '</div></section>';

	echo '</div></div>';
}
