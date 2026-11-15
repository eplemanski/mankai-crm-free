<?php
/**
 * The Portfolio editor of the `website-editors` resource (src/features/website/portfolio.php and
 * portfolio-edit-sections.php): what its three panels show, as the page prints it, and its words. Saving is
 * mankai_website_save_portfolio(), the function the editor's form handler calls.
 *
 * Read from website-editors.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The gallery's pictures as the panel prints them: only the ones that still have a thumbnail, at the medium size
 * (else large, else thumbnail), with the shape each one is drawn in for the masonry layout.
 *
 * @param int[] $ids The stored attachment IDs.
 * @return array<int,array{id:int,url:string,ar:string}>
 */
function mankai_app_website_editor_portfolio_gallery( array $ids ) {
	$out = array();
	foreach ( $ids as $img_id ) {
		$thumb = wp_get_attachment_image_url( $img_id, 'medium' );
		if ( ! $thumb ) {
			$thumb = wp_get_attachment_image_url( $img_id, 'large' );
		}
		if ( ! $thumb ) {
			$thumb = wp_get_attachment_image_url( $img_id, 'thumbnail' );
		}
		if ( ! $thumb ) {
			continue;
		}
		$meta  = wp_get_attachment_metadata( $img_id );
		$aw    = isset( $meta['width'] ) ? (int) $meta['width'] : 0;
		$ah    = isset( $meta['height'] ) ? (int) $meta['height'] : 0;
		$out[] = array(
			'id'  => (int) $img_id,
			'url' => mankai_app_url( $thumb ),
			'ar'  => ( $aw > 0 && $ah > 0 ) ? (string) ( round( ( $aw / $ah ) * 10000 ) / 10000 ) : '1',
		);
	}
	return $out;
}

/**
 * A picture card's picture: the attachment and its medium-size address (empty when there is none).
 *
 * @param int $attachment_id Attachment ID (0 for none).
 * @return array{id:int,url:string}
 */
function mankai_app_website_editor_picture( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	$url           = $attachment_id ? wp_get_attachment_image_url( $attachment_id, 'medium' ) : '';
	return array(
		'id'  => $attachment_id,
		'url' => mankai_app_url( (string) $url ),
	);
}

/**
 * The project facts rows the panel prints: one per row the editor offers, empty ones included.
 *
 * @param array<int,array<string,mixed>> $rows The stored rows.
 * @param int                            $max  How many rows the editor offers.
 * @return array<int,array{label:string,value:string}>
 */
function mankai_app_website_editor_facts( array $rows, $max ) {
	$out = array();
	for ( $i = 0; $i < $max; $i++ ) {
		$row   = $rows[ $i ] ?? array();
		$out[] = array(
			'label' => mankai_app_website_editor_attr( (string) ( $row['label'] ?? '' ) ),
			'value' => mankai_app_website_editor_attr( (string) ( $row['value'] ?? '' ) ),
		);
	}
	return $out;
}

/**
 * The Portfolio editor's model for an item: its form's fields as the PHP editor prints them, and what the panels draw
 * around them. `version` changes with anything the form can change, so a second tab's stale save is refused.
 *
 * @param WP_Post $post The portfolio post.
 * @return array<string,mixed>
 */
function mankai_app_shape_website_editor_portfolio( WP_Post $post ) {
	$view   = mankai_website_portfolio_edit_values( $post );
	$pid    = (int) $view['pid'];
	$status = sanitize_key( (string) $view['status'] );
	$status = in_array( $status, array( 'publish', 'draft', 'pending', 'private', 'future' ), true ) ? $status : 'draft';
	$thumb  = (int) get_post_thumbnail_id( $pid );
	$title  = trim( (string) get_the_title( $post ) );
	$design = mankai_website_offering_design_link();
	$facts  = mankai_app_website_editor_facts( (array) $view['facts_rows'], (int) $view['facts_max'] );

	$fields = array(
		'post_title'                  => mankai_app_website_editor_attr( $view['admin_title'] ),
		'post_status'                 => $status,
		'_thumbnail_id'               => (string) $thumb,
		'_mankai_gallery_images'      => mankai_app_website_editor_attr( $view['images_raw'] ),
		'_mankai_gallery_layout'      => (string) $view['layout'],
		'_mankai_gallery_description' => mankai_app_website_editor_area( $view['gal_description'] ),
		'_mankai_gallery_cta_image'   => (string) (int) $view['cta_image'],
		'_mankai_gallery_cta_eyebrow' => mankai_app_website_editor_attr( $view['cta_eyebrow'] ),
		'_mankai_gallery_cta_heading' => mankai_app_website_editor_attr( $view['cta_heading'] ),
		'_mankai_gallery_cta_text'    => mankai_app_website_editor_attr( $view['cta_text'] ),
		'_mankai_gallery_cta_url'     => mankai_app_website_editor_attr( $view['cta_url'] ),
	);
	$types  = mankai_app_website_editor_session_types( $pid );
	$state  = array(
		'fields' => $fields,
		'types'  => array_values( wp_list_pluck( array_filter( $types, static fn( $t ) => $t['checked'] ), 'id' ) ),
		'facts'  => $facts,
	);

	return array(
		'id'             => $pid,
		'kind'           => 'portfolio',
		'fields'         => $fields,
		'types'          => $types,
		'facts'          => $facts,
		'cover'          => mankai_app_website_editor_picture( $thumb ),
		'cta_image'      => mankai_app_website_editor_picture( $view['cta_image'] ),
		'gallery'        => mankai_app_website_editor_portfolio_gallery( (array) $view['image_ids'] ),
		'show_theme_cta' => (bool) $view['show_theme_cta'],
		'show_facts'     => (bool) $view['show_facts'],
		'exposed'        => (bool) $view['exposed'],
		'heading'        => '' === $title ? __( '(Untitled portfolio post)', 'mankai-crm' ) : $title,
		'actions'        => mankai_app_website_editors_portfolio_bar_actions( $pid ),
		'urls'           => array(
			'back'    => mankai_app_url( $view['back_url'] ),
			'preview' => mankai_app_url( mankai_website_builder_preview_url( $pid ) ),
			'design'  => $design ? mankai_app_url( $design['url'] ) : '',
		),
		'design_label'   => $design ? $design['label'] : '',
		'version'        => mankai_app_version_of( $state ),
	);
}

/**
 * What a paid module adds to the editor's command bar, as data: the filter's answers, each { id, label, href, icon }
 * with the address made absolute. Free code names no module; a module answers
 * `mankai_app_website_portfolio_bar_actions` with the same buttons its `mankai_website_portfolio_edit_command_bar_actions`
 * action prints on the PHP page.
 *
 * @param int $pid Portfolio post ID.
 * @return array<int,array{id:string,label:string,href:string,icon:string}>
 */
function mankai_app_website_editors_portfolio_bar_actions( $pid ) {
	$given = apply_filters( 'mankai_app_website_portfolio_bar_actions', array(), (int) $pid );
	$out   = array();
	foreach ( is_array( $given ) ? $given : array() as $one ) {
		if ( ! is_array( $one ) || empty( $one['href'] ) || empty( $one['label'] ) ) {
			continue;
		}
		$out[] = array(
			'id'    => sanitize_key( (string) ( $one['id'] ?? '' ) ),
			'label' => (string) $one['label'],
			'href'  => mankai_app_url( (string) $one['href'] ),
			'icon'  => sanitize_html_class( (string) ( $one['icon'] ?? '' ) ),
		);
	}
	return $out;
}

/**
 * The Portfolio editor's words (portfolio-edit-sections.php, portfolio.php and the editor script's labels).
 *
 * @return array<string,string>
 */
function mankai_app_website_editors_portfolio_strings() {
	return array(
		'page_title'        => __( 'Edit portfolio post', 'mankai-crm' ),
		/* translators: %s: post title */
		'editing'           => __( 'Editing: %s', 'mankai-crm' ),
		'untitled'          => __( '(Untitled portfolio post)', 'mankai-crm' ),
		'close'             => __( 'Close', 'mankai-crm' ),
		'save'              => __( 'Save changes', 'mankai-crm' ),
		'saving'            => __( 'Saving…', 'mankai-crm' ),
		'saved_title'       => __( 'Saved', 'mankai-crm' ),
		'saved_text'        => __( 'Saved successfully.', 'mankai-crm' ),
		'rail_label'        => __( 'Portfolio tools', 'mankai-crm' ),
		'tabs_label'        => __( 'Portfolio tool panels', 'mankai-crm' ),
		'tab_details'       => __( 'Details', 'mankai-crm' ),
		'tab_gallery'       => __( 'Gallery', 'mankai-crm' ),
		'tab_copy'          => __( 'Page', 'mankai-crm' ),
		'published'         => __( 'Published', 'mankai-crm' ),
		'unpublished'       => __( 'Unpublished', 'mankai-crm' ),
		'publishing_status' => __( 'Publishing status', 'mankai-crm' ),
		'cover'             => __( 'Cover image', 'mankai-crm' ),
		'cover_add'         => __( 'Add featured image', 'mankai-crm' ),
		'cover_change'      => __( 'Change image', 'mankai-crm' ),
		'cover_remove'      => __( 'Remove featured image', 'mankai-crm' ),
		'cover_media_title' => __( 'Featured image', 'mankai-crm' ),
		'cover_media_btn'   => __( 'Use image', 'mankai-crm' ),
		'title'             => __( 'Title', 'mankai-crm' ),
		'title_placeholder' => __( 'e.g. Smith family - fall gallery', 'mankai-crm' ),
		'session_type'      => __( 'Session type', 'mankai-crm' ),
		'no_types'          => __( 'No session types defined yet.', 'mankai-crm' ),
		'arrangement'       => __( 'Image arrangement', 'mankai-crm' ),
		'masonry'           => __( 'Masonry', 'mankai-crm' ),
		'grid'              => __( 'Grid', 'mankai-crm' ),
		'add'               => __( 'Add image', 'mankai-crm' ),
		'clear'             => __( 'Clear', 'mankai-crm' ),
		'gallery_hint'      => __( 'Available to the page. Drag to reorder.', 'mankai-crm' ),
		'gallery_hint_on'   => __( "These images are what your page builder's gallery reads.", 'mankai-crm' ),
		'add_images'        => __( 'Add images', 'mankai-crm' ),
		'remove'            => __( 'Remove', 'mankai-crm' ),
		'remove_image'      => __( 'Remove image', 'mankai-crm' ),
		'pick_title'        => __( 'Select Gallery Images', 'mankai-crm' ),
		'pick_button'       => __( 'Add to Gallery', 'mankai-crm' ),
		'description'       => __( 'Description', 'mankai-crm' ),
		'description_ph'    => __( 'Describe this gallery…', 'mankai-crm' ),
		'cta'               => __( 'Call to action', 'mankai-crm' ),
		'cta_background'    => __( 'Background', 'mankai-crm' ),
		'cta_add'           => __( 'Add background', 'mankai-crm' ),
		'cta_change'        => __( 'Change image', 'mankai-crm' ),
		'cta_remove'        => __( 'Remove background', 'mankai-crm' ),
		'cta_media_title'   => __( 'CTA background', 'mankai-crm' ),
		'cta_media_btn'     => __( 'Use image', 'mankai-crm' ),
		'cta_eyebrow'       => __( 'Eyebrow', 'mankai-crm' ),
		'cta_eyebrow_ph'    => __( 'Ready?', 'mankai-crm' ),
		'cta_heading'       => __( 'Headline', 'mankai-crm' ),
		'cta_heading_ph'    => __( 'Ready to book?', 'mankai-crm' ),
		'cta_button'        => __( 'Button', 'mankai-crm' ),
		'cta_button_ph'     => __( 'Book a session', 'mankai-crm' ),
		'cta_link'          => __( 'Link', 'mankai-crm' ),
		'cta_link_ph'       => __( 'https://…', 'mankai-crm' ),
		'facts'             => __( 'Project facts', 'mankai-crm' ),
		'fact_label'        => __( 'Label', 'mankai-crm' ),
		'fact_label_ph'     => __( 'e.g. Location', 'mankai-crm' ),
		'fact_value'        => __( 'Value', 'mankai-crm' ),
		'fact_value_ph'     => __( 'e.g. Austin, TX', 'mankai-crm' ),
		'preview'           => __( 'Preview', 'mankai-crm' ),
		'no_preview'        => __( 'This portfolio item has no public page to preview.', 'mankai-crm' ),
		'not_found'         => __( 'Gallery not found or you cannot edit it.', 'mankai-crm' ),
		'back_to_list'      => __( 'Back to list', 'mankai-crm' ),
		'error_title'       => __( 'Error', 'mankai-crm' ),
		'error_text'        => __( 'Something went wrong. Please try again.', 'mankai-crm' ),
	);
}
