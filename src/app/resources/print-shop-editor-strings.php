<?php
/**
 * Resource `print-shop-editor`, its words: the editor's headings, labels, buttons and hints, each the same call the page
 * makes, and the words of its script (mankai_portal_print_shop_editor_words(), which the PHP editor hands its own script).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `strings`.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_print_shop_editor_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		mankai_portal_print_shop_editor_words() + array(
			'close'          => __( 'Close', 'mankai-crm' ),
			'save'           => __( 'Save', 'mankai-crm' ),
			'actions'        => __( 'Actions', 'mankai-crm' ),
			'delete_item'    => __( 'Delete print shop', 'mankai-crm' ),
			'name'           => __( 'Name', 'mankai-crm' ),
			'name_ph'        => _x( 'Print', 'a print product', 'mankai-crm' ),
			'eta'            => __( 'ETA', 'mankai-crm' ),
			'eta_ph'         => __( '7-10 business days', 'mankai-crm' ),
			'base'           => __( 'Base', 'mankai-crm' ),
			'note'           => __( 'Receipt note', 'mankai-crm' ),
			'note_ph'        => __( 'Shown on the receipt.', 'mankai-crm' ),
			'sizes'          => __( 'Sizes', 'mankai-crm' ),
			'sizes_hint'     => __( 'Print size in inches.', 'mankai-crm' ),
			'size'           => __( 'Size', 'mankai-crm' ),
			'price'          => __( 'Price', 'mankai-crm' ),
			'on'             => __( 'On', 'mankai-crm' ),
			'add_size'       => __( 'Add size', 'mankai-crm' ),
			'common_sizes'   => __( 'Common sizes', 'mankai-crm' ),
			'finishes'       => __( 'Finish', 'mankai-crm' ),
			'finishes_hint'  => __( 'Print surface, not the frame.', 'mankai-crm' ),
			'extra'          => __( 'Extra', 'mankai-crm' ),
			'add_finish'     => __( 'Add finish', 'mankai-crm' ),
			'frames'         => __( 'Frame', 'mankai-crm' ),
			'frames_hint'    => __( 'Optional. Works with any finish.', 'mankai-crm' ),
			'color'          => __( 'Color', 'mankai-crm' ),
			'preview_border' => __( 'Preview border', 'mankai-crm' ),
			'add_frame'      => __( 'Add frame', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'print-shop-editor' ) )
	);
}
