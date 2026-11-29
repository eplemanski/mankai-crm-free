<?php
/**
 * What the print shop editor (editor.php) shows for a shop's rows and words, as data: the values its inputs hold, the
 * names they are labelled with, the common sizes and the editor's script words. The PHP editor prints from these, and so
 * does the browser-drawn one (src/app/resources/print-shop-editor.php), so the two never differ.
 *
 * Loaded from editor.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a price input holds: the stored figure as the page prints it, or '' for none (zero shows its placeholder).
 *
 * @param mixed $value A stored price or extra.
 * @return string
 */
function mankai_portal_print_shop_editor_money_shown( $value ) {
	return ( is_numeric( $value ) && (float) $value > 0 ) ? (string) $value : '';
}

/**
 * A size row's values.
 *
 * @param mixed $row A stored size.
 * @return array{id:string,w:string,h:string,who:string,price:string,enabled:bool}
 */
function mankai_portal_print_shop_editor_size_data( $row ) {
	$row  = is_array( $row ) ? $row : array();
	$w    = isset( $row['w'] ) ? $row['w'] : ( $row['width'] ?? '' );
	$h    = isset( $row['h'] ) ? $row['h'] : ( $row['height'] ?? '' );
	$w_in = ( is_numeric( $w ) && (int) $w >= 1 ) ? (string) (int) $w : '';
	$h_in = ( is_numeric( $h ) && (int) $h >= 1 ) ? (string) (int) $h : '';
	return array(
		'id'      => isset( $row['id'] ) ? (string) $row['id'] : '',
		'w'       => $w_in,
		'h'       => $h_in,
		'who'     => mankai_portal_print_shop_editor_size_who( $w_in, $h_in ),
		'price'   => mankai_portal_print_shop_editor_money_shown( $row['price'] ?? '' ),
		'enabled' => ! empty( $row['enabled'] ),
	);
}

/**
 * A finish row's values.
 *
 * @param mixed $row A stored finish.
 * @return array{id:string,name:string,who:string,extra:string}
 */
function mankai_portal_print_shop_editor_finish_data( $row ) {
	$row  = is_array( $row ) ? $row : array();
	$name = isset( $row['name'] ) ? (string) $row['name'] : '';
	return array(
		'id'    => isset( $row['id'] ) ? (string) $row['id'] : '',
		'name'  => $name,
		'who'   => '' !== trim( $name ) ? $name : __( 'new finish', 'mankai-crm' ),
		'extra' => mankai_portal_print_shop_editor_money_shown( $row['extra'] ?? '' ),
	);
}

/**
 * A frame row's values: a colour that is not #rrggbb shows as the default, and the preview border stays in 0 to 20.
 *
 * @param mixed $row A stored frame.
 * @return array{id:string,name:string,who:string,extra:string,color:string,width:string}
 */
function mankai_portal_print_shop_editor_frame_data( $row ) {
	$row   = is_array( $row ) ? $row : array();
	$name  = isset( $row['name'] ) ? (string) $row['name'] : '';
	$color = isset( $row['color'] ) ? (string) $row['color'] : '#1a1a1a';
	if ( ! preg_match( '/^#[0-9a-fA-F]{6}$/', $color ) ) {
		$color = '#1a1a1a';
	}
	$width = isset( $row['width'] ) && is_numeric( $row['width'] ) ? (int) $row['width'] : 0;
	return array(
		'id'    => isset( $row['id'] ) ? (string) $row['id'] : '',
		'name'  => $name,
		'who'   => '' !== trim( $name ) ? $name : __( 'new frame', 'mankai-crm' ),
		'extra' => mankai_portal_print_shop_editor_money_shown( $row['extra'] ?? '' ),
		'color' => $color,
		'width' => (string) min( 20, max( 0, $width ) ),
	);
}

/**
 * The sizes the Common sizes menu offers (width, height in inches).
 *
 * @return array<int,array{0:int,1:int}>
 */
function mankai_portal_print_shop_editor_common_sizes() {
	return array(
		array( 4, 6 ),
		array( 5, 7 ),
		array( 8, 10 ),
		array( 11, 14 ),
		array( 16, 20 ),
		array( 18, 24 ),
		array( 24, 36 ),
	);
}

/**
 * The editor's heading: "New print shop", the shop's name, or "Edit print shop" when it has none.
 *
 * @param bool   $is_new Whether the shop is a new one.
 * @param string $name   The shop's name.
 * @return string
 */
function mankai_portal_print_shop_editor_heading( $is_new, $name ) {
	return $is_new ? __( 'New print shop', 'mankai-crm' ) : ( '' !== $name ? $name : __( 'Edit print shop', 'mankai-crm' ) );
}

/**
 * The words the editor's script uses (assets/js/print-shop-editor.js reads them as mankaiPrintShopEditor.i18n).
 *
 * @return array<string,string>
 */
function mankai_portal_print_shop_editor_words() {
	return array(
		'closeWithoutSaving' => __( 'Close without saving?', 'mankai-crm' ),
		'savedTitle'         => __( 'Saved', 'mankai-crm' ),
		'savedMessage'       => __( 'Print shop saved.', 'mankai-crm' ),
		'saveFailedTitle'    => __( 'Not saved', 'mankai-crm' ),
		'saveFailed'         => __( 'Save failed.', 'mankai-crm' ),
		'deleteTitle'        => __( 'Delete this print shop?', 'mankai-crm' ),
		'deleteConfirm'      => __( 'This print shop will be removed. You cannot undo this.', 'mankai-crm' ),
		'deleteLabel'        => __( 'Delete', 'mankai-crm' ),
		'deleteFailedTitle'  => __( 'Not deleted', 'mankai-crm' ),
		'deleteFailed'       => __( 'Delete failed.', 'mankai-crm' ),
		'cancel'             => __( 'Cancel', 'mankai-crm' ),
		'addImage'           => __( 'Add image', 'mankai-crm' ),
		'newSize'            => __( 'new size', 'mankai-crm' ),
		'newFinish'          => __( 'new finish', 'mankai-crm' ),
		'newFrame'           => __( 'new frame', 'mankai-crm' ),
		'widthFor'           => /* translators: %s: size label */ __( 'Width for %s', 'mankai-crm' ),
		'heightFor'          => /* translators: %s: size label */ __( 'Height for %s', 'mankai-crm' ),
		'priceFor'           => /* translators: %s: size label */ __( 'Price for %s', 'mankai-crm' ),
		'onFor'              => /* translators: %s: size label */ __( 'On for %s', 'mankai-crm' ),
		'finishNameFor'      => /* translators: %s: finish name */ __( 'Finish name for %s', 'mankai-crm' ),
		'extraFor'           => /* translators: %s: finish or frame name */ __( 'Extra for %s', 'mankai-crm' ),
		'frameNameFor'       => /* translators: %s: frame name */ __( 'Frame name for %s', 'mankai-crm' ),
		'colorFor'           => /* translators: %s: frame name */ __( 'Color for %s', 'mankai-crm' ),
		'previewFor'         => /* translators: %s: frame name */ __( 'Preview border for %s', 'mankai-crm' ),
		'removeFor'          => /* translators: %s: row label */ __( 'Remove %s', 'mankai-crm' ),
		'mediaTitle'         => __( 'Print shop image', 'mankai-crm' ),
		'mediaButton'        => __( 'Use image', 'mankai-crm' ),
		'added'              => __( 'Added', 'mankai-crm' ),
		'add'                => __( 'Add', 'mankai-crm' ),
		'moneyPlaceholder'   => '0.00',
		'finishPlaceholder'  => __( 'Matte', 'mankai-crm' ),
		'framePlaceholder'   => __( 'Wood', 'mankai-crm' ),
		'active'             => __( 'Active', 'mankai-crm' ),
		'inactive'           => __( 'Inactive', 'mankai-crm' ),
	);
}
