<?php
/**
 * The Session group page editor of the `website-editors` resource (src/features/website/offerings.php and
 * offering-edit-sections.php): what its four panels show, as the page prints it, and its words. Saving is
 * mankai_website_save_offering(), the function the editor's form handler calls.
 *
 * Read from website-editors.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A value as a form field shows it: the text of the attribute the PHP editor prints (entities already in it are read
 * once, as the browser reads them).
 *
 * @param mixed $value The stored value.
 * @return string
 */
function mankai_app_website_editor_attr( $value ) {
	return mankai_app_html_text( esc_attr( (string) $value ) );
}

/**
 * A value as a text area shows it: the text the PHP editor prints between its tags (the HTML parser drops one line
 * break at the start of a text area).
 *
 * @param mixed $value The stored value.
 * @return string
 */
function mankai_app_website_editor_area( $value ) {
	return (string) preg_replace( '/^\r?\n/', '', mankai_app_html_text( esc_textarea( (string) $value ) ) );
}

/**
 * The session type checkboxes: every term, with whether it is on this item.
 *
 * @param int $post_id Session post ID.
 * @return array<int,array{id:int,name:string,checked:bool}>
 */
function mankai_app_website_editor_session_types( $post_id ) {
	$terms = get_terms(
		array(
			'taxonomy'   => 'mankai_session_type',
			'hide_empty' => false,
		)
	);
	if ( is_wp_error( $terms ) || empty( $terms ) ) {
		return array();
	}
	$assigned = wp_get_post_terms( $post_id, 'mankai_session_type', array( 'fields' => 'ids' ) );
	$assigned = is_wp_error( $assigned ) ? array() : $assigned;
	$out      = array();
	foreach ( $terms as $term ) {
		if ( $term instanceof WP_Term ) {
			$out[] = array(
				'id'      => (int) $term->term_id,
				'name'    => mankai_app_html_text( esc_html( $term->name ) ),
				'checked' => in_array( $term->term_id, $assigned, true ),
			);
		}
	}
	return $out;
}

/**
 * The gallery's pictures as the panel prints them: only the ones that still have a thumbnail.
 *
 * @param string $raw The stored comma-separated attachment IDs.
 * @return array<int,array{id:int,url:string}>
 */
function mankai_app_website_editor_gallery( $raw ) {
	$out = array();
	foreach ( array_filter( array_map( 'absint', explode( ',', (string) $raw ) ) ) as $gid ) {
		$thumb = wp_get_attachment_image_url( $gid, 'thumbnail' );
		if ( $thumb ) {
			$out[] = array(
				'id'  => (int) $gid,
				'url' => mankai_app_url( $thumb ),
			);
		}
	}
	return $out;
}

/**
 * The portfolio select's options, as the editor words them.
 *
 * @return array<int,array{value:string,label:string}>
 */
function mankai_app_website_editor_portfolio_choices() {
	$out = array();
	foreach ( mankai_website_session_get_portfolio_gallery_choices() as $choice ) {
		$out[] = array(
			'value' => (string) $choice['id'],
			'label' => mankai_app_html_text( esc_html( mankai_website_session_portfolio_gallery_label( $choice ) ) ),
		);
	}
	return $out;
}

/**
 * The Session group page editor's model for an item: its form's fields as the PHP editor prints them, and what the
 * panels draw around them. `version` changes with anything the form can change, so a second tab's stale save is
 * refused.
 *
 * @param WP_Post $post The session group post.
 * @return array<string,mixed>
 */
function mankai_app_shape_website_editor_session( WP_Post $post ) {
	$view   = mankai_website_offering_edit_values( $post );
	$pid    = (int) $view['pid'];
	$status = sanitize_key( (string) $view['status'] );
	$status = in_array( $status, array( 'publish', 'draft', 'pending', 'private', 'future' ), true ) ? $status : 'draft';
	$thumb  = (int) get_post_thumbnail_id( $pid );
	$cover  = $thumb ? wp_get_attachment_image_url( $thumb, 'medium' ) : '';
	$rows   = mankai_website_session_get_st_package_rows( $pid );
	$design = mankai_website_offering_design_link();
	$title  = trim( (string) get_the_title( $post ) );

	$fields = array(
		'post_title'                   => mankai_app_website_editor_attr( $view['admin_title'] ),
		'post_status'                  => $status,
		'_mankai_featured'             => ! empty( $view['featured'] ),
		'_thumbnail_id'                => (string) $thumb,
		'_mankai_price_from'           => mankai_app_website_editor_attr( $view['price_from'] ),
		'_mankai_portfolio_gallery_id' => (string) mankai_website_session_get_portfolio_gallery_id( $pid ),
		'_mankai_session_gallery'      => mankai_app_website_editor_attr( $view['gallery_raw'] ),
		'post_excerpt'                 => mankai_app_website_editor_area( $post->post_excerpt ),
		'post_content'                 => mankai_app_website_editor_area( $post->post_content ),
		'_mankai_story_label'          => mankai_app_website_editor_attr( $view['story_label'] ),
		'_mankai_session_story'        => mankai_app_website_editor_area( $view['session_story'] ),
	);
	$types  = mankai_app_website_editor_session_types( $pid );
	$state  = array(
		'fields'   => $fields,
		'types'    => array_values( wp_list_pluck( array_filter( $types, static fn( $t ) => $t['checked'] ), 'id' ) ),
		'packages' => $rows,
	);

	return array(
		'id'              => $pid,
		'kind'            => 'session',
		'fields'          => $fields,
		'types'           => $types,
		'packages'        => $rows,
		'package_options' => mankai_website_session_crm_type_options_for_select(),
		'package_max'     => mankai_website_session_st_packages_max(),
		'portfolio'       => mankai_app_website_editor_portfolio_choices(),
		'cover'           => array(
			'id'  => $thumb,
			'url' => mankai_app_url( (string) $cover ),
		),
		'gallery'         => mankai_app_website_editor_gallery( $view['gallery_raw'] ),
		'exposed'         => (bool) $view['exposed'],
		'heading'         => '' === $title ? __( '(Untitled Session group page)', 'mankai-crm' ) : $title,
		'urls'            => array(
			'back'    => mankai_app_url( $view['back_url'] ),
			'preview' => mankai_app_url( mankai_website_builder_preview_url( $pid ) ),
			'design'  => $design ? mankai_app_url( $design['url'] ) : '',
		),
		'design_label'    => $design ? $design['label'] : '',
		'version'         => mankai_app_version_of( $state ),
	);
}

/**
 * The Session group page editor's words (offering-edit-sections.php, session-packages.php and the editor script's
 * labels).
 *
 * @return array<string,string>
 */
function mankai_app_website_editors_session_strings() {
	return array(
		'page_title'        => __( 'Edit Session group page', 'mankai-crm' ),
		/* translators: %s: session group page title. */
		'editing'           => __( 'Editing: %s', 'mankai-crm' ),
		'untitled'          => __( '(Untitled Session group page)', 'mankai-crm' ),
		'back'              => __( 'Back', 'mankai-crm' ),
		'close'             => __( 'Close', 'mankai-crm' ),
		'save'              => __( 'Save changes', 'mankai-crm' ),
		'saving'            => __( 'Saving…', 'mankai-crm' ),
		'saved_title'       => __( 'Saved', 'mankai-crm' ),
		'saved_text'        => __( 'Session group page saved.', 'mankai-crm' ),
		'rail_label'        => __( 'Session group tools', 'mankai-crm' ),
		'tabs_label'        => __( 'Session group tool panels', 'mankai-crm' ),
		'tab_details'       => __( 'Details', 'mankai-crm' ),
		'tab_gallery'       => __( 'Gallery', 'mankai-crm' ),
		'tab_story'         => __( 'Copy', 'mankai-crm' ),
		'tab_packages'      => __( 'Packages', 'mankai-crm' ),
		'published'         => __( 'Published', 'mankai-crm' ),
		'unpublished'       => __( 'Unpublished', 'mankai-crm' ),
		'publishing_status' => __( 'Publishing status', 'mankai-crm' ),
		'featured'          => __( 'Featured session group', 'mankai-crm' ),
		'featured_hint'     => __( 'Pin this group first on featured homepage spots.', 'mankai-crm' ),
		'cover'             => __( 'Cover image', 'mankai-crm' ),
		'cover_add'         => __( 'Add featured image', 'mankai-crm' ),
		'cover_change'      => __( 'Change image', 'mankai-crm' ),
		'cover_remove'      => __( 'Remove featured image', 'mankai-crm' ),
		'cover_media_title' => __( 'Featured image', 'mankai-crm' ),
		'cover_media_btn'   => __( 'Use image', 'mankai-crm' ),
		'title'             => __( 'Title', 'mankai-crm' ),
		'title_placeholder' => __( 'e.g. Newborn Sessions', 'mankai-crm' ),
		'price'             => __( 'Starting price', 'mankai-crm' ),
		'price_placeholder' => __( 'e.g. $450', 'mankai-crm' ),
		'portfolio'         => __( 'Portfolio', 'mankai-crm' ),
		'portfolio_none'    => __( '- None -', 'mankai-crm' ),
		'portfolio_title'   => __( 'Choose a portfolio gallery', 'mankai-crm' ),
		'portfolio_hint'    => __( 'Used by the See Portfolio link.', 'mankai-crm' ),
		'portfolio_hint_on' => __( "Linked from this session group's page and from See portfolio on its package cards.", 'mankai-crm' ),
		'session_types'     => __( 'Session types', 'mankai-crm' ),
		'no_types'          => __( 'No session types defined yet.', 'mankai-crm' ),
		'images'            => __( 'Images', 'mankai-crm' ),
		'add'               => __( 'Add', 'mankai-crm' ),
		'clear'             => __( 'Clear', 'mankai-crm' ),
		'gallery_hint'      => __( 'Available to the page. Drag to reorder.', 'mankai-crm' ),
		'add_images'        => __( 'Add images', 'mankai-crm' ),
		'remove'            => __( 'Remove', 'mankai-crm' ),
		'remove_image'      => __( 'Remove image', 'mankai-crm' ),
		'pick_title'        => __( 'Select Gallery Images', 'mankai-crm' ),
		'pick_button'       => __( 'Add to Gallery', 'mankai-crm' ),
		'copy_intro'        => __( 'Available to the page. Place these wherever you want in the theme or page builder.', 'mankai-crm' ),
		'summary'           => __( 'Summary', 'mankai-crm' ),
		'summary_ph'        => __( 'Short text for listings and intros…', 'mankai-crm' ),
		'description'       => __( 'Description', 'mankai-crm' ),
		'description_ph'    => __( 'Main written description…', 'mankai-crm' ),
		'heading2'          => __( 'Secondary heading', 'mankai-crm' ),
		'heading2_ph'       => __( 'Optional heading', 'mankai-crm' ),
		'text2'             => __( 'Secondary text', 'mankai-crm' ),
		'text2_ph'          => __( 'Optional extra passage…', 'mankai-crm' ),
		'packages'          => __( 'Packages', 'mankai-crm' ),
		'no_session_types'  => __( 'No session types yet. Add them under Booking setup → Session Types.', 'mankai-crm' ),
		/* translators: %d: maximum package rows. */
		'max_packages'      => __( 'Max %d', 'mankai-crm' ),
		'add_package'       => __( 'Add a package', 'mankai-crm' ),
		'session_type'      => __( 'Session type', 'mankai-crm' ),
		'select_type'       => __( '- Select session type -', 'mankai-crm' ),
		'remove_package'    => __( 'Remove package', 'mankai-crm' ),
		'highlight'         => __( 'Highlight', 'mankai-crm' ),
		'preview'           => __( 'Preview', 'mankai-crm' ),
		'no_preview'        => __( 'This session group has no public page to preview.', 'mankai-crm' ),
		'not_found'         => __( 'Session group page not found or you cannot edit it.', 'mankai-crm' ),
		'back_to_list'      => __( 'Back to list', 'mankai-crm' ),
		'error_title'       => __( 'Error', 'mankai-crm' ),
		'error_text'        => __( 'Something went wrong. Please try again.', 'mankai-crm' ),
	);
}
