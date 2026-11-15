<?php
/**
 * Mankai Gallery — the offering or portfolio image set, for any gallery control.
 *
 * Elementor's GALLERY control accepts only `gallery`-category tags and wants a
 * list of `[ 'id' => <attachment ID> ]` rows, which is why this exists at all:
 * stock "Post Custom Field" carries no gallery category and cannot read a
 * `_`-prefixed key. Load only from mankai_elementor_register_dynamic_tags().
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\Elementor\Core\DynamicTags\Data_Tag' ) || ! class_exists( '\Elementor\Modules\DynamicTags\Module' ) ) {
	return;
}

/**
 * `_mankai_gallery_images` on a portfolio item, `_mankai_session_gallery` on an offering.
 */
class Mankai_Elementor_Tag_Gallery extends \Elementor\Core\DynamicTags\Data_Tag {

	/**
	 * Returns the mankai-gallery dynamic tag slug.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'mankai-gallery';
	}

	/**
	 * Returns the translated Mankai Gallery panel title.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Mankai Gallery', 'mankai-crm' );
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
	 * Returns the gallery category this tag belongs to.
	 *
	 * @return array<int,string>
	 */
	public function get_categories() {
		return array( \Elementor\Modules\DynamicTags\Module::GALLERY_CATEGORY );
	}

	/**
	 * Returns the current post's gallery rows for an Elementor gallery control.
	 *
	 * @param array<string,mixed> $options Elementor options.
	 * @return array<int,array{id:int}>
	 */
	protected function get_value( array $options = array() ) {
		unset( $options );
		return mankai_elementor_tag_gallery_value( mankai_elementor_tag_post_id() );
	}
}
