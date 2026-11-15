<?php
/**
 * Mankai Image — featured image, else the first image of the set.
 *
 * Mirrors Elementor Pro's own Featured Image tag: an `['id','url']` pair, with
 * a MEDIA control as the fallback when the post carries no image at all, so an
 * Image widget bound to this never renders a broken frame.
 *
 * Load only from mankai_elementor_register_dynamic_tags().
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
 * One image from an offering or portfolio item.
 */
class Mankai_Elementor_Tag_Gallery_Image extends \Elementor\Core\DynamicTags\Data_Tag {

	/**
	 * Returns the mankai-gallery-image dynamic tag slug.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'mankai-gallery-image';
	}

	/**
	 * Returns the translated Mankai Image panel title.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Mankai Image', 'mankai-crm' );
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
	 * Returns the image and media categories this tag belongs to.
	 *
	 * @return array<int,string>
	 */
	public function get_categories() {
		return array(
			\Elementor\Modules\DynamicTags\Module::IMAGE_CATEGORY,
			\Elementor\Modules\DynamicTags\Module::MEDIA_CATEGORY,
		);
	}

	/**
	 * Registers the fallback media control.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->add_control(
			'fallback',
			array(
				'label' => esc_html__( 'Fallback', 'mankai-crm' ),
				'type'  => \Elementor\Controls_Manager::MEDIA,
			)
		);
	}

	/**
	 * Returns the post image when it has an id, otherwise the fallback media.
	 *
	 * @param array<string,mixed> $options Elementor options.
	 * @return array<string,mixed>
	 */
	protected function get_value( array $options = array() ) {
		unset( $options );
		$image = mankai_elementor_tag_gallery_image_value( mankai_elementor_tag_post_id() );
		if ( ! empty( $image['id'] ) ) {
			return $image;
		}
		$fallback = $this->get_settings( 'fallback' );
		return is_array( $fallback ) ? $fallback : array();
	}
}
