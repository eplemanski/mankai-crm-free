<?php
/**
 * Mankai Project Facts — the portfolio item's `_mankai_project_facts` rows.
 *
 * One JSON meta rather than flat `_mk_fact_<slug>` keys: an unbounded key space
 * would be hidden from every builder's custom-field dropdown by the `_` prefix
 * anyway, so one tag printing one `<dl>` is the whole feature.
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
 * Up to six label/value rows as a definition list.
 */
class Mankai_Elementor_Tag_Project_Facts extends \Elementor\Core\DynamicTags\Tag {

	/**
	 * Returns the mankai-project-facts dynamic tag slug.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'mankai-project-facts';
	}

	/**
	 * Returns the translated Mankai Project Facts panel title.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Mankai Project Facts', 'mankai-crm' );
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
	 * Prints the current portfolio item's fact rows as a definition list.
	 *
	 * @return void
	 */
	public function render() {
		mankai_elementor_print_html( mankai_elementor_tag_project_facts_html( mankai_elementor_tag_post_id() ) );
	}
}
