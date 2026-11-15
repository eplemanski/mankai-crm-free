<?php
/**
 * Mankai Story Label — the offering's `_mankai_story_label` section heading.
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
 * Plain-text label for the story section.
 */
class Mankai_Elementor_Tag_Story_Label extends \Elementor\Core\DynamicTags\Tag {

	/**
	 * Returns the mankai-story-label dynamic tag slug.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'mankai-story-label';
	}

	/**
	 * Returns the translated Mankai Story Label panel title.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Mankai Story Label', 'mankai-crm' );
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
	 * Prints the current offering's plain-text story section label.
	 *
	 * @return void
	 */
	public function render() {
		echo esc_html( mankai_elementor_tag_story_label( mankai_elementor_tag_post_id() ) );
	}
}
