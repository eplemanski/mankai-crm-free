<?php
/**
 * Who may use the print catalog resources (`print-products` and `print-shop-editor`): the permissions the PHP pages
 * and their handlers use. Read by both resources' files.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seeing the list and opening a shop: whoever may open the page, which any staff may.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_print_products_may_view( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * Saving, deleting one shop and deleting from Select: the administrator, like every other price
 * (mankai_portal_print_shop_editor_can(), the check of the editor's Save and Delete and the select bar's handler).
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_print_products_may_edit( array $args ) {
	unset( $args );
	return mankai_app_is_staff() && mankai_portal_print_shop_editor_can();
}
