<?php
/**
 * The blog post editor of the `website-editors` resource (src/features/website/blog.php, blog-edit-sections.php and
 * blog-save.php): what its three panels and its paper show, as the page prints them, and its words. Saving is
 * mankai_website_save_blog_post(), the function the editor's form handler calls.
 *
 * Read from website-editors.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The status choices the editor offers, in its order, as { value, label } (the words are PHP's).
 *
 * @param array<string,string> $labels The editor's status names keyed by status.
 * @return array<int,array{value:string,label:string}>
 */
function mankai_app_website_editor_blog_statuses( array $labels ) {
	$out = array();
	foreach ( $labels as $value => $label ) {
		$out[] = array(
			'value' => (string) $value,
			'label' => (string) $label,
		);
	}
	return $out;
}

/**
 * The category checkboxes: every category, with whether it is on this post.
 *
 * @param WP_Term[] $cats    The site's categories.
 * @param int[]     $checked The post's category IDs.
 * @return array<int,array{id:int,name:string,checked:bool}>
 */
function mankai_app_website_editor_blog_categories( array $cats, array $checked ) {
	$out = array();
	foreach ( $cats as $cat ) {
		if ( $cat instanceof WP_Term ) {
			$out[] = array(
				'id'      => (int) $cat->term_id,
				'name'    => mankai_app_html_text( esc_html( $cat->name ) ),
				'checked' => in_array( $cat->term_id, $checked, true ),
			);
		}
	}
	return $out;
}

/**
 * The words under the schedule field.
 *
 * @param array<string,mixed> $view The values from mankai_website_blog_edit_values().
 * @return string The hint.
 */
function mankai_app_website_editor_blog_schedule_hint( array $view ) {
	return sprintf(
		/* translators: %s: timezone string, e.g. America/Chicago */
		__( 'Uses your site timezone (%s).', 'mankai-crm' ),
		$view['tz_label']
	);
}

/**
 * The blog post editor's model for a post: its form's fields as the PHP editor prints them, and what the panels and
 * the paper draw around them. `version` changes with anything the form can change, so a second tab's stale save is
 * refused.
 *
 * @param WP_Post $post The post.
 * @return array<string,mixed>
 */
function mankai_app_shape_website_editor_blog( WP_Post $post ) {
	$list_url = mankai_website_blog_posts_url( mankai_website_cpt_list_context_query( mankai_website_cpt_list_get_filter_state() ) );
	$view     = mankai_website_blog_edit_values( $post, $list_url );
	$pid      = (int) $view['pid'];
	$status   = sanitize_key( (string) $view['status'] );
	$status   = in_array( $status, array( 'publish', 'draft', 'pending', 'private', 'future' ), true ) ? $status : 'draft';
	$thumb    = (int) get_post_thumbnail_id( $pid );
	$labels   = (array) $view['st_opts'];

	$fields = array(
		'post_title'    => mankai_app_website_editor_attr( $view['title_raw'] ),
		'post_status'   => $status,
		'post_schedule' => mankai_app_website_editor_attr( $view['schedule_local'] ),
		'post_name'     => mankai_app_website_editor_attr( $view['slug'] ),
		'_thumbnail_id' => (string) $thumb,
		'tags_input'    => mankai_app_website_editor_attr( $view['tag_str'] ),
		'post_excerpt'  => mankai_app_website_editor_area( $view['excerpt'] ),
		'post_content'  => mankai_app_website_editor_area( $view['content'] ),
	);
	$cats   = mankai_app_website_editor_blog_categories( (array) $view['cats'], array_map( 'intval', (array) $view['post_cs'] ) );
	// The publish date field of a post that is not scheduled shows the hour from now, which moves every minute: it is no part of what the form holds, so it is no part of the version.
	$held                  = $fields;
	$held['post_schedule'] = 'future' === $status ? $fields['post_schedule'] : '';
	$state                 = array(
		'fields' => $held,
		'cats'   => array_values( wp_list_pluck( array_filter( $cats, static fn( $c ) => $c['checked'] ), 'id' ) ),
	);

	return array(
		'id'            => $pid,
		'kind'          => 'blog',
		'fields'        => $fields,
		'statuses'      => mankai_app_website_editor_blog_statuses( $labels ),
		'status_label'  => isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( $status ),
		'schedule_hint' => mankai_app_website_editor_blog_schedule_hint( $view ),
		'scheduled_at'  => mankai_website_blog_scheduled_at_label( $pid ),
		'categories'    => $cats,
		'cover'         => mankai_app_website_editor_picture( $thumb ),
		'paper'         => array(
			'title'       => (string) $view['paper_title'],
			'placeholder' => (bool) $view['paper_is_ph'],
			'updated'     => $view['modified'] ? sprintf(
				/* translators: %s: date */
				__( 'Updated %s', 'mankai-crm' ),
				$view['modified']
			) : '',
			'slug'        => $view['slug'] ? (string) $view['slug'] : 'untitled',
		),
		'heading'       => '' === trim( (string) $view['title_raw'] ) ? __( '(Untitled post)', 'mankai-crm' ) : (string) $view['title_raw'],
		'urls'          => array( 'back' => mankai_app_url( $list_url ) ),
		'version'       => mankai_app_version_of( $state ),
	);
}

/**
 * The blog post editor's words (blog-edit-sections.php, blog.php and the editor script's labels).
 *
 * @return array<string,string>
 */
function mankai_app_website_editors_blog_strings() {
	return array(
		'page_title'        => __( 'Edit post', 'mankai-crm' ),
		/* translators: %s: post title */
		'editing'           => __( 'Editing: %s', 'mankai-crm' ),
		'untitled'          => __( '(Untitled post)', 'mankai-crm' ),
		'close'             => __( 'Cancel and go back', 'mankai-crm' ),
		'close_short'       => __( 'Cancel', 'mankai-crm' ),
		'save'              => __( 'Save changes', 'mankai-crm' ),
		'saving'            => __( 'Saving…', 'mankai-crm' ),
		'saved_title'       => __( 'Saved', 'mankai-crm' ),
		'saved_text'        => __( 'Saved successfully.', 'mankai-crm' ),
		'rail_label'        => __( 'Post settings', 'mankai-crm' ),
		'tabs_label'        => __( 'Post tool panels', 'mankai-crm' ),
		'tab_details'       => __( 'Details', 'mankai-crm' ),
		'tab_taxonomy'      => __( 'Taxonomy', 'mankai-crm' ),
		'tab_meta'          => __( 'Meta', 'mankai-crm' ),
		'details_hint'      => __( 'Publishing controls stay here. Write the article on the canvas.', 'mankai-crm' ),
		'title'             => __( 'Title', 'mankai-crm' ),
		'title_placeholder' => __( 'Post headline', 'mankai-crm' ),
		'status'            => __( 'Status', 'mankai-crm' ),
		'status_title'      => __( 'Publishing status', 'mankai-crm' ),
		'schedule'          => __( 'Publish on', 'mankai-crm' ),
		'slug'              => __( 'URL slug', 'mankai-crm' ),
		'slug_placeholder'  => __( 'my-post-url (optional)', 'mankai-crm' ),
		'featured'          => __( 'Featured image', 'mankai-crm' ),
		'cover_add'         => __( 'Add featured image', 'mankai-crm' ),
		'cover_change'      => __( 'Change image', 'mankai-crm' ),
		'cover_remove'      => __( 'Remove featured image', 'mankai-crm' ),
		'cover_media_title' => __( 'Featured image', 'mankai-crm' ),
		'cover_media_btn'   => __( 'Use image', 'mankai-crm' ),
		'taxonomy_hint'     => __( 'Organize where this post appears on the public site.', 'mankai-crm' ),
		'categories'        => __( 'Categories', 'mankai-crm' ),
		'no_categories'     => __( 'No categories yet.', 'mankai-crm' ),
		'tags'              => _x( 'Tags', 'blog post tags', 'mankai-crm' ),
		'tags_placeholder'  => __( 'Separate tags with commas', 'mankai-crm' ),
		'meta_hint'         => __( 'Optional summary used in lists, cards, and SEO snippets.', 'mankai-crm' ),
		'excerpt'           => __( 'Excerpt', 'mankai-crm' ),
		'excerpt_ph'        => __( 'Short summary for archive cards and search results…', 'mankai-crm' ),
		'eyebrow'           => __( 'Blog post', 'mankai-crm' ),
		'canvas_ph'         => __( 'Start typing…', 'mankai-crm' ),
		'body_label'        => __( 'Post content', 'mankai-crm' ),
		'not_found'         => __( 'Post not found or you cannot edit it.', 'mankai-crm' ),
		'back_to_list'      => __( 'Back to list', 'mankai-crm' ),
		'error_title'       => __( 'Error', 'mankai-crm' ),
		'error_text'        => __( 'Something went wrong. Please try again.', 'mankai-crm' ),
	) + mankai_app_website_editors_blog_canvas_strings();
}

/**
 * The words on the canvas: the formatting toolbar, the media buttons and their pickers (blog-edit-sections.php and
 * blog.php).
 *
 * @return array<string,string>
 */
function mankai_app_website_editors_blog_canvas_strings() {
	return array(
		'formatting'      => __( 'Formatting', 'mankai-crm' ),
		'paragraph_fmt'   => __( 'Paragraph format', 'mankai-crm' ),
		'paragraph'       => __( 'Paragraph', 'mankai-crm' ),
		'heading_2'       => __( 'Heading 2', 'mankai-crm' ),
		'heading_3'       => __( 'Heading 3', 'mankai-crm' ),
		'bold'            => __( 'Bold', 'mankai-crm' ),
		'italic'          => __( 'Italic', 'mankai-crm' ),
		'bullet_list'     => __( 'Bullet list', 'mankai-crm' ),
		'numbered_list'   => __( 'Numbered list', 'mankai-crm' ),
		'link'            => __( 'Link', 'mankai-crm' ),
		'unlink'          => __( 'Remove link', 'mankai-crm' ),
		'clear'           => __( 'Clear formatting', 'mankai-crm' ),
		'link_prompt'     => __( 'Enter URL', 'mankai-crm' ),
		'bubble'          => __( 'Selection formatting', 'mankai-crm' ),
		'add_image'       => __( 'Add image', 'mankai-crm' ),
		'add_image_btn'   => __( '+ Image', 'mankai-crm' ),
		'add_gallery'     => __( 'Add gallery', 'mankai-crm' ),
		'add_gallery_btn' => __( '+ Gallery', 'mankai-crm' ),
		'picker_title'    => __( 'Select images', 'mankai-crm' ),
		'gallery_title'   => __( 'Select images for the gallery', 'mankai-crm' ),
		'insert'          => __( 'Insert', 'mankai-crm' ),
	);
}
