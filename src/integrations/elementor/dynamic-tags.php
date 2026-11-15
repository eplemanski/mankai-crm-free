<?php
/**
 * Mankai dynamic tags for Elementor (D15, 2026-09-16).
 *
 * Offerings and portfolio items are data, not layouts: the studio builds a
 * Theme Builder Single and binds Mankai's fields into their own widgets. Stock
 * tags already cover title, excerpt, featured image and permalink, and stock
 * "Post Custom Field" cannot reach a `_`-prefixed key from its dropdown, so
 * these six tags carry exactly the fields a builder cannot otherwise read:
 * the two image sets, the story pair, the display price and the project facts.
 *
 * Loaded only from mankai_elementor_on_loaded(); the tag classes themselves
 * live in tags/*.php and each bails when Elementor's base classes are absent.
 * The value helpers below stay plain functions so the data contract is
 * testable without Elementor in the process.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dynamic-tag group slug. Matches the widget category deliberately.
 *
 * @return string
 */
function mankai_elementor_tag_group() {
	return 'mankai';
}

/**
 * Tag class files, in load order.
 *
 * @return array<int,string>
 */
function mankai_elementor_dynamic_tag_files() {
	return array(
		'tags/gallery.php',
		'tags/gallery-image.php',
		'tags/offering-story.php',
		'tags/story-label.php',
		'tags/price-from.php',
		'tags/project-facts.php',
	);
}

/**
 * Tag classes to register, in panel order.
 *
 * @return array<int,string>
 */
function mankai_elementor_dynamic_tag_classes() {
	return array(
		'Mankai_Elementor_Tag_Gallery',
		'Mankai_Elementor_Tag_Gallery_Image',
		'Mankai_Elementor_Tag_Offering_Story',
		'Mankai_Elementor_Tag_Story_Label',
		'Mankai_Elementor_Tag_Price_From',
		'Mankai_Elementor_Tag_Project_Facts',
	);
}

/**
 * The post a tag reads. Zero outside a post context.
 *
 * In a Theme Builder template this is the previewed or the real post, because
 * Elementor renders the document inside the main loop either way.
 *
 * @return int
 */
function mankai_elementor_tag_post_id() {
	if ( function_exists( 'get_the_ID' ) ) {
		$id = absint( get_the_ID() );
		if ( $id > 0 ) {
			return $id;
		}
	}
	if ( function_exists( 'get_queried_object_id' ) ) {
		return absint( get_queried_object_id() );
	}
	return 0;
}

/**
 * Which CSV meta key holds this post's image set.
 *
 * @param int $post_id Post ID.
 * @return string Meta key, or '' for any other post type.
 */
function mankai_elementor_tag_gallery_meta_key( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 || ! function_exists( 'get_post_type' ) ) {
		return '';
	}
	$type = (string) get_post_type( $post_id );
	if ( 'mankai_portfolio' === $type ) {
		return '_mankai_gallery_images';
	}
	if ( 'mankai_session' === $type ) {
		return '_mankai_session_gallery';
	}
	return '';
}

/**
 * Attachment IDs of this post's image set, in stored order.
 *
 * @param int $post_id Post ID.
 * @return array<int,int>
 */
function mankai_elementor_tag_gallery_ids( $post_id ) {
	$post_id = absint( $post_id );
	$key     = mankai_elementor_tag_gallery_meta_key( $post_id );
	if ( '' === $key || ! function_exists( 'get_post_meta' ) ) {
		return array();
	}
	$csv = (string) get_post_meta( $post_id, $key, true );
	if ( '' === trim( $csv ) ) {
		return array();
	}
	return array_values( array_unique( array_filter( array_map( 'absint', explode( ',', $csv ) ) ) ) );
}

/**
 * Gallery-control value: the list of `['id' => int]` rows Elementor expects.
 *
 * @param int $post_id Post ID.
 * @return array<int,array{id:int}>
 */
function mankai_elementor_tag_gallery_value( $post_id ) {
	$value = array();
	foreach ( mankai_elementor_tag_gallery_ids( $post_id ) as $id ) {
		$value[] = array( 'id' => (int) $id );
	}
	return $value;
}

/**
 * Image-control value: featured image, else the first image of the set.
 *
 * Empty when the post carries neither, which is the tag's cue to fall back to
 * its own MEDIA control.
 *
 * @param int $post_id Post ID.
 * @return array{id?:int,url?:string}
 */
function mankai_elementor_tag_gallery_image_value( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return array();
	}

	$id = 0;
	if ( function_exists( 'get_post_thumbnail_id' ) ) {
		$id = absint( get_post_thumbnail_id( $post_id ) );
	}
	if ( $id < 1 ) {
		$ids = mankai_elementor_tag_gallery_ids( $post_id );
		$id  = $ids ? (int) $ids[0] : 0;
	}
	if ( $id < 1 ) {
		return array();
	}

	$url = '';
	if ( function_exists( 'wp_get_attachment_image_src' ) ) {
		$src = wp_get_attachment_image_src( $id, 'full' );
		if ( is_array( $src ) && ! empty( $src[0] ) ) {
			$url = (string) $src[0];
		}
	}
	if ( '' === $url && function_exists( 'wp_get_attachment_url' ) ) {
		$url = (string) wp_get_attachment_url( $id );
	}

	return array(
		'id'  => (int) $id,
		'url' => $url,
	);
}

/**
 * `_mankai_session_story`, through wp_kses_post().
 *
 * @param int $post_id Post ID.
 * @return string
 */
function mankai_elementor_tag_offering_story( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 || ! function_exists( 'get_post_meta' ) ) {
		return '';
	}
	$raw = (string) get_post_meta( $post_id, '_mankai_session_story', true );
	if ( '' === trim( $raw ) ) {
		return '';
	}
	if ( function_exists( 'wp_kses_post' ) ) {
		return (string) wp_kses_post( $raw );
	}
	return function_exists( 'wp_strip_all_tags' ) ? (string) wp_strip_all_tags( $raw ) : strip_tags( $raw ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- WordPress is absent on this branch.
}

/**
 * `_mankai_story_label`, plain text.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function mankai_elementor_tag_story_label( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 || ! function_exists( 'get_post_meta' ) ) {
		return '';
	}
	$label = (string) get_post_meta( $post_id, '_mankai_story_label', true );
	return function_exists( 'sanitize_text_field' ) ? (string) sanitize_text_field( $label ) : trim( $label );
}

/**
 * `_mankai_price_from`, normalised the same way the MkPortal editor stores it.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function mankai_elementor_tag_price_from( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 || ! function_exists( 'get_post_meta' ) ) {
		return '';
	}
	$raw = get_post_meta( $post_id, '_mankai_price_from', true );
	if ( function_exists( 'mankai_website_session_format_price_from' ) ) {
		return (string) mankai_website_session_format_price_from( $raw );
	}
	return is_scalar( $raw ) ? trim( (string) $raw ) : '';
}

/**
 * `_mankai_project_facts` as a definition list. Empty string when there are none.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function mankai_elementor_tag_project_facts_html( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 || ! function_exists( 'get_post_meta' ) || ! function_exists( 'mankai_website_project_facts_rows' ) ) {
		return '';
	}
	$rows = mankai_website_project_facts_rows( get_post_meta( $post_id, '_mankai_project_facts', true ) );
	if ( ! $rows ) {
		return '';
	}

	$out = '<dl class="mk-project-facts">';
	foreach ( $rows as $row ) {
		$out .= '<dt class="mk-project-facts__label">' . esc_html( (string) $row['label'] ) . '</dt>';
		$out .= '<dd class="mk-project-facts__value">' . esc_html( (string) $row['value'] ) . '</dd>';
	}
	$out .= '</dl>';
	return $out;
}

/**
 * Register the Mankai tag group and its six tags.
 *
 * @param object $manager Elementor dynamic tags manager.
 * @return void
 */
function mankai_elementor_register_dynamic_tags( $manager ) {
	if ( ! class_exists( '\Elementor\Core\DynamicTags\Data_Tag' ) || ! class_exists( '\Elementor\Core\DynamicTags\Tag' ) ) {
		return;
	}

	foreach ( mankai_elementor_dynamic_tag_files() as $file ) {
		$path = __DIR__ . '/' . $file;
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}

	if ( ! is_object( $manager ) || ! method_exists( $manager, 'register' ) ) {
		return;
	}
	if ( method_exists( $manager, 'register_group' ) ) {
		$manager->register_group(
			mankai_elementor_tag_group(),
			array( 'title' => esc_html__( 'Mankai', 'mankai-crm' ) )
		);
	}
	foreach ( mankai_elementor_dynamic_tag_classes() as $class ) {
		if ( class_exists( $class ) ) {
			$manager->register( new $class() );
		}
	}
}
