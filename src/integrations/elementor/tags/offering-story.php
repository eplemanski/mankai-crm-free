<?php
/**
 * Mankai Story — the offering's `_mankai_session_story` body.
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
 * Story HTML, through wp_kses_post() on the way out as well as on the way in.
 */
class Mankai_Elementor_Tag_Offering_Story extends \Elementor\Core\DynamicTags\Tag {

	/**
	 * Returns the mankai-offering-story dynamic tag slug.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'mankai-offering-story';
	}

	/**
	 * Returns the translated Mankai Story panel title.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Mankai Story', 'mankai-crm' );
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
	 * Prints the current offering's story HTML.
	 *
	 * @return void
	 */
	public function render() {
		echo wp_kses_post( mankai_elementor_tag_offering_story( mankai_elementor_tag_post_id() ) );
	}
}
