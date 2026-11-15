<?php
/**
 * Mankai Price From — the offering's `_mankai_price_from` display price.
 *
 * A display string, not a number: the studio types it and the CRM only
 * normalises a leading currency symbol onto it.
 *
 * Load only from mankai_elementor_register_dynamic_tags().
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\Elementor\Core\DynamicTags\Tag' ) || ! class_exists( '\Elementor\Modules\DynamicTags\Module' ) ) {
	return;
}

/**
 * Starting price, formatted exactly as the MkPortal editor stores it.
 */
class Mankai_Elementor_Tag_Price_From extends \Elementor\Core\DynamicTags\Tag {

	/**
	 * Returns the mankai-price-from dynamic tag slug.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'mankai-price-from';
	}

	/**
	 * Returns the translated Mankai Price From panel title.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Mankai Price From', 'mankai-crm' );
	}

	/**
	 * Returns the Mankai dynamic tag group.
	 *
	 * @return string
	 */
	public function get_group() {
		return mankai_elementor_tag_group();
	}

	/**
	 * Returns the text category this tag belongs to.
	 *
	 * @return array<int,string>
	 */
	public function get_categories() {
		return array( \Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY );
	}

	/**
	 * Prints the current offering's stored starting price.
	 *
	 * @return void
	 */
	public function render() {
		echo esc_html( mankai_elementor_tag_price_from( mankai_elementor_tag_post_id() ) );
	}
}
