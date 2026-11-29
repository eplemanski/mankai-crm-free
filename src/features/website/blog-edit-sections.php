<?php
/**
 * The blog post editor's pieces (mankai_website_render_blog_post_edit() in blog.php): the values it shows, the page head,
 * the left rail's tabs and panels (Details, Taxonomy and Meta), the canvas with its toolbar and the editor script.
 * Each prints what the editor always printed, in the same order.
 *
 * Loaded from blog.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything the blog post editor shows, read in the order the editor has always read it.
 *
 * @param WP_Post $post     The post.
 * @param string  $list_url The blog list URL (the back link).
 * @return array<string,mixed> Keyed by the editor's variable names: back_url, save_url, status, pid,
 *                             title_raw, paper_title, paper_is_ph, content, excerpt, slug, modified, st_opts,
 *                             schedule_local, tz_label, cats, post_cs, and tag_str.
 */
function mankai_website_blog_edit_values( $post, $list_url ) {
	$back_url = $list_url;
	$save_url = admin_url( 'admin-post.php' );
	$status   = $post->post_status;
	$pid      = (int) $post->ID;

	$title_raw   = (string) get_the_title( $post );
	$paper_title = '' !== trim( $title_raw ) ? $title_raw : __( '(Untitled post)', 'mankai-crm' );
	$paper_is_ph = '' === trim( $title_raw );
	$content     = (string) $post->post_content;
	$content = mankai_website_journal_article_html( $content );
	$excerpt  = (string) $post->post_excerpt;
	$slug     = (string) $post->post_name;
	$modified = get_the_modified_date( '', $post );

	$st_opts = array(
		'publish' => __( 'Published', 'mankai-crm' ),
		'draft'   => __( 'Draft', 'mankai-crm' ),
		'future'  => __( 'Scheduled', 'mankai-crm' ),
		'pending' => __( 'Pending review', 'mankai-crm' ),
		'private' => __( 'Private', 'mankai-crm' ),
	);

	$schedule_local = mankai_website_blog_default_schedule_local( $post );
	$tz_label       = function_exists( 'wp_timezone_string' ) ? (string) wp_timezone_string() : '';
	if ( '' === $tz_label ) {
		$tz_label = 'UTC';
	}

	$cats    = get_categories( array( 'hide_empty' => false ) );
	$post_cs = wp_get_post_categories( $pid );
	$tags    = get_the_terms( $pid, 'post_tag' );
	$tag_str = '';
	if ( $tags && ! is_wp_error( $tags ) ) {
		$tag_str = implode( ', ', wp_list_pluck( $tags, 'name' ) );
	}

	return array(
		'back_url'       => $back_url,
		'save_url'       => $save_url,
		'status'         => $status,
		'pid'            => $pid,
		'title_raw'      => $title_raw,
		'paper_title'    => $paper_title,
		'paper_is_ph'    => $paper_is_ph,
		'content'        => $content,
		'excerpt'        => $excerpt,
		'slug'           => $slug,
		'modified'       => $modified,
		'st_opts'        => $st_opts,
		'schedule_local' => $schedule_local,
		'tz_label'       => $tz_label,
		'cats'           => $cats,
		'post_cs'        => $post_cs,
		'tag_str'        => $tag_str,
	);
}

/**
 * The page head without the shell bar (Cancel and go back, the title, Save changes); with it, the title for screen readers only.
 *
 * @param bool   $use_shell_cmd_bar Whether the shell command bar is in use.
 * @param string $back_url          The blog list URL.
 * @return void
 */
function mankai_website_blog_edit_echo_page_head( $use_shell_cmd_bar, $back_url ) {
	if ( $use_shell_cmd_bar ) {
		echo '<h1 class="screen-reader-text">' . esc_html__( 'Edit post', 'mankai-crm' ) . '</h1>';
	} else {
		echo '<div class="crm-page-head cp-ap-list-page-head mk-blog-edit-page-head">';
		echo '<div class="mk-session-edit-head mk-blog-edit-page-head__inner">';
		echo '<div class="mk-session-edit-head__back"><div class="cp-page-back-row">';
		echo '<a href="' . esc_url( $back_url ) . '" class="crm-link-action cp-nav-back" id="mk-blog-cancel-back">' . esc_html__( 'Cancel and go back', 'mankai-crm' ) . '</a>';
		echo '</div></div>';
		echo '<div class="cp-ap-list-title-line mk-blog-edit-page-head__title-row">';
		echo '<div class="cp-ap-list-title-stack">';
		echo '<h1 class="crm-page-head__title">' . esc_html__( 'Edit post', 'mankai-crm' ) . '</h1>';
		echo '</div>';
		echo '<button type="submit" class="crm-btn crm-btn--success cp-ap-list-add-btn cp-ap-list-add-btn--title">' . esc_html__( 'Save changes', 'mankai-crm' ) . '</button>';
		echo '</div></div></div>';
	}
}

/**
 * Opens the left rail (closed by mankai_website_render_blog_post_edit() after the panels) and prints its tabs: Details, Taxonomy and Meta.
 *
 * @return void
 */
function mankai_website_blog_edit_open_rail() {
	// —— Left rail: Details / Taxonomy / Meta ——
	echo '<aside class="cp-doc-editor-rail mk-blog-editor-rail" aria-label="' . esc_attr__( 'Post settings', 'mankai-crm' ) . '">';
	echo '<div class="cp-doc-editor-rail__tabs" role="tablist" aria-label="' . esc_attr__( 'Post tool panels', 'mankai-crm' ) . '">';
	echo '<button type="button" class="cp-doc-editor-rail__tab is-active" role="tab" id="mk-blog-rail-tab-details" aria-selected="true" aria-controls="mk-blog-rail-panel-details" data-rail="details">' . esc_html__( 'Details', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="cp-doc-editor-rail__tab" role="tab" id="mk-blog-rail-tab-taxonomy" aria-selected="false" aria-controls="mk-blog-rail-panel-taxonomy" data-rail="taxonomy">' . esc_html__( 'Taxonomy', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="cp-doc-editor-rail__tab" role="tab" id="mk-blog-rail-tab-meta" aria-selected="false" aria-controls="mk-blog-rail-panel-meta" data-rail="meta">' . esc_html__( 'Meta', 'mankai-crm' ) . '</button>';
	echo '</div>';
}

/**
 * The Details panel: title, status, publish date, URL slug and featured image.
 *
 * @param array $view The values from mankai_website_blog_edit_values().
 * @return void
 */
function mankai_website_blog_edit_echo_details_panel( array $view ) {
	$status         = $view['status'];
	$pid            = $view['pid'];
	$title_raw      = $view['title_raw'];
	$st_opts        = $view['st_opts'];
	$schedule_local = $view['schedule_local'];
	$tz_label       = $view['tz_label'];
	$slug           = $view['slug'];

	echo '<div class="cp-doc-editor-rail__panel is-active" id="mk-blog-rail-panel-details" role="tabpanel" aria-labelledby="mk-blog-rail-tab-details" data-panel="details">';
	echo '<p class="cp-doc-editor-rail__hint">' . esc_html__( 'Publishing controls stay here. Write the article on the canvas.', 'mankai-crm' ) . '</p>';
	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="mk_blog_title">' . esc_html__( 'Title', 'mankai-crm' ) . '</label>';
	echo '<input type="text" name="post_title" id="mk_blog_title" class="cp-doc-editor-rail__control" value="' . esc_attr( $title_raw ) . '" placeholder="' . esc_attr__( 'Post headline', 'mankai-crm' ) . '" required autocomplete="off" />';
	echo '</div>';
	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="mk_blog_status">' . esc_html__( 'Status', 'mankai-crm' ) . '</label>';
	echo '<select name="post_status" id="mk_blog_status" class="cp-doc-editor-rail__control" title="' . esc_attr__( 'Publishing status', 'mankai-crm' ) . '">';
	foreach ( $st_opts as $sk => $sl ) {
		echo '<option value="' . esc_attr( $sk ) . '" ' . selected( $status, $sk, false ) . '>' . esc_html( $sl ) . '</option>';
	}
	echo '</select>';
	echo '</div>';
	$schedule_hidden = ( 'future' === $status ) ? '' : ' hidden';
	echo '<div class="cp-doc-editor-rail__field mk-blog-schedule-field"' . $schedule_hidden . ' id="mk-blog-schedule-field">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $schedule_hidden is '' or ' hidden', a literal chosen on the line above.
	echo '<label class="cp-doc-editor-rail__label" for="mk_blog_schedule">' . esc_html__( 'Publish on', 'mankai-crm' ) . '</label>';
	echo '<input type="datetime-local" name="post_schedule" id="mk_blog_schedule" class="cp-doc-editor-rail__control" value="' . esc_attr( $schedule_local ) . '" autocomplete="off" />';
	echo '<p class="cp-doc-editor-rail__hint mk-blog-schedule-hint">' . esc_html(
		sprintf(
			/* translators: %s: timezone string, e.g. America/Chicago */
			__( 'Uses your site timezone (%s).', 'mankai-crm' ),
			$tz_label
		)
	) . '</p>';
	echo '</div>';
	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="mk_blog_name">' . esc_html__( 'URL slug', 'mankai-crm' ) . '</label>';
	echo '<input type="text" name="post_name" id="mk_blog_name" class="cp-doc-editor-rail__control mk-blog-edit-slug mk-blog-slug-field" value="' . esc_attr( $slug ) . '" placeholder="' . esc_attr__( 'my-post-url (optional)', 'mankai-crm' ) . '" autocomplete="off" />';
	echo '</div>';
	echo '<div class="cp-doc-editor-rail__field mk-blog-rail-featured">';
	echo '<span class="cp-doc-editor-rail__label" id="mk-blog-featured-label">' . esc_html__( 'Featured image', 'mankai-crm' ) . '</span>';
	mankai_website_render_featured_image_field(
		$pid,
		array(
			'buttons' => 'crm',
			'layout'  => 'card',
		)
	);
	echo '</div>';
	echo '</div>';
}

/**
 * The Taxonomy panel: the category checkboxes and the tags field.
 *
 * @param array $view The values from mankai_website_blog_edit_values().
 * @return void
 */
function mankai_website_blog_edit_echo_taxonomy_panel( array $view ) {
	$cats    = $view['cats'];
	$post_cs = $view['post_cs'];
	$tag_str = $view['tag_str'];

	echo '<div class="cp-doc-editor-rail__panel" id="mk-blog-rail-panel-taxonomy" role="tabpanel" aria-labelledby="mk-blog-rail-tab-taxonomy" data-panel="taxonomy" hidden>';
	echo '<p class="cp-doc-editor-rail__hint">' . esc_html__( 'Organize where this post appears on the public site.', 'mankai-crm' ) . '</p>';
	echo '<div class="cp-doc-editor-rail__field">';
	echo '<span class="cp-doc-editor-rail__label">' . esc_html__( 'Categories', 'mankai-crm' ) . '</span>';
	if ( ! empty( $cats ) ) {
		echo '<div class="mk-blog-rail-cat-list" role="group">';
		foreach ( $cats as $cat ) {
			if ( ! ( $cat instanceof WP_Term ) ) {
				continue;
			}
			$cid = 'mk_blog_cat_' . $cat->term_id;
			echo '<label class="mk-blog-rail-check" for="' . esc_attr( $cid ) . '">';
			echo '<input type="checkbox" name="post_category[]" id="' . esc_attr( $cid ) . '" value="' . esc_attr( (string) $cat->term_id ) . '" ' . checked( in_array( $cat->term_id, $post_cs, true ), true, false ) . ' />';
			echo '<span>' . esc_html( $cat->name ) . '</span>';
			echo '</label>';
		}
		echo '</div>';
	} else {
		echo '<p class="cp-doc-editor-rail__hint">' . esc_html__( 'No categories yet.', 'mankai-crm' ) . '</p>';
	}
	echo '</div>';
	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="mk_tags_input">' . esc_html_x( 'Tags', 'blog post tags', 'mankai-crm' ) . '</label>';
	echo '<input type="text" name="tags_input" id="mk_tags_input" class="cp-doc-editor-rail__control" value="' . esc_attr( $tag_str ) . '" placeholder="' . esc_attr__( 'Separate tags with commas', 'mankai-crm' ) . '" />';
	echo '</div>';
	echo '</div>';
}

/**
 * The Meta panel: the excerpt.
 *
 * @param array $view The values from mankai_website_blog_edit_values().
 * @return void
 */
function mankai_website_blog_edit_echo_meta_panel( array $view ) {
	$excerpt = $view['excerpt'];

	echo '<div class="cp-doc-editor-rail__panel" id="mk-blog-rail-panel-meta" role="tabpanel" aria-labelledby="mk-blog-rail-tab-meta" data-panel="meta" hidden>';
	echo '<p class="cp-doc-editor-rail__hint">' . esc_html__( 'Optional summary used in lists, cards, and SEO snippets.', 'mankai-crm' ) . '</p>';
	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="mk_blog_excerpt">' . esc_html__( 'Excerpt', 'mankai-crm' ) . '</label>';
	echo '<textarea name="post_excerpt" id="mk_blog_excerpt" rows="5" class="cp-doc-editor-rail__control" placeholder="' . esc_attr__( 'Short summary for archive cards and search results…', 'mankai-crm' ) . '">' . esc_textarea( $excerpt ) . '</textarea>';
	echo '</div>';
	echo '</div>';
}

/**
 * The canvas: the formatting toolbar, the paper with its title, status and slug, and the content field.
 *
 * @param array $view The values from mankai_website_blog_edit_values().
 * @return void
 */
function mankai_website_blog_edit_echo_canvas( array $view ) {
	$status      = $view['status'];
	$paper_title = $view['paper_title'];
	$paper_is_ph = $view['paper_is_ph'];
	$content     = $view['content'];
	$slug        = $view['slug'];
	$modified    = $view['modified'];
	$st_opts     = $view['st_opts'];

	// —— Canvas: TipTap format bar + paper ——
	$status_lbl = isset( $st_opts[ $status ] ) ? $st_opts[ $status ] : ucfirst( (string) $status );

	echo '<main class="cp-doc-editor-canvas">';
	echo '<div class="cp-doc-editor-wysiwyg cp-doc-tiptap is-paper-ready mk-blog-tiptap" data-cp-tiptap-root="1" data-cp-macros="[]" data-cp-placeholder="' . esc_attr__( 'Start typing…', 'mankai-crm' ) . '" data-cp-body-label="' . esc_attr__( 'Post content', 'mankai-crm' ) . '" data-cp-link-prompt="' . esc_attr__( 'Enter URL', 'mankai-crm' ) . '" data-cp-label-bold="' . esc_attr__( 'Bold', 'mankai-crm' ) . '" data-cp-label-italic="' . esc_attr__( 'Italic', 'mankai-crm' ) . '" data-cp-label-link="' . esc_attr__( 'Link', 'mankai-crm' ) . '" data-cp-label-unlink="' . esc_attr__( 'Remove link', 'mankai-crm' ) . '" data-cp-label-bubble="' . esc_attr__( 'Selection formatting', 'mankai-crm' ) . '">';

	mankai_website_blog_edit_echo_toolbar();

	echo '<div class="cp-doc-editor-canvas__scroll">';
	echo '<div class="cp-doc-editor-sheet mk-blog-editor-sheet">';
	echo '<div class="cp-doc-editor-paper-chrome">';
	echo '<p class="cp-doc-editor-paper__eyebrow">' . esc_html__( 'Blog post', 'mankai-crm' ) . '</p>';
	echo '<h1 class="cp-doc-editor-paper__title mk-blog-paper-heading' . ( $paper_is_ph ? ' is-placeholder' : '' ) . '" id="mk-blog-paper-title">' . esc_html( $paper_title ) . '</h1>';
	echo '<div class="mk-blog-paper-meta">';
	echo '<span class="mk-blog-paper-meta__status" id="mk-blog-paper-status" data-mk-status="' . esc_attr( $status ) . '">' . esc_html( $status_lbl ) . '</span>';
	if ( $modified ) {
		echo '<span class="mk-blog-paper-meta__updated">' . esc_html( sprintf( /* translators: %s: date */ __( 'Updated %s', 'mankai-crm' ), $modified ) ) . '</span>';
	}
	echo '<span class="mk-blog-paper-meta__slug">/<span id="mk-blog-paper-slug">' . esc_html( $slug ? $slug : 'untitled' ) . '</span>/</span>';
	echo '</div>';
	echo '<hr class="cp-doc-editor-paper__rule" />';
	echo '</div>';
	echo '<div class="cp-doc-tiptap-surface mk-blog-tiptap-surface" data-cp-tiptap-mount></div>';
	echo '</div>'; // sheet
	echo '</div>'; // canvas scroll

	echo '<textarea name="post_content" id="mk_blog_content" class="cp-doc-tiptap-input screen-reader-text" rows="12" aria-hidden="true" tabindex="-1">' . esc_textarea( $content ) . '</textarea>';
	echo '</div>'; // tiptap root
	echo '</main>';
}

/**
 * The formatting toolbar: paragraph format, bold, italic, lists, links, clear formatting and the image and gallery buttons.
 *
 * @return void
 */
function mankai_website_blog_edit_echo_toolbar() {
	echo '<div class="cp-doc-tiptap-toolbar" data-cp-tiptap-toolbar role="toolbar" aria-label="' . esc_attr__( 'Formatting', 'mankai-crm' ) . '">';
	echo '<select id="mk-blog-tiptap-format" class="cp-doc-tiptap-format" data-cp-tiptap-format aria-label="' . esc_attr__( 'Paragraph format', 'mankai-crm' ) . '">';
	echo '<option value="p">' . esc_html__( 'Paragraph', 'mankai-crm' ) . '</option>';
	echo '<option value="h2">' . esc_html__( 'Heading 2', 'mankai-crm' ) . '</option>';
	echo '<option value="h3">' . esc_html__( 'Heading 3', 'mankai-crm' ) . '</option>';
	echo '</select>';
	echo '<span class="cp-doc-tiptap-sep" aria-hidden="true"></span>';
	echo '<button type="button" class="cp-doc-tiptap-btn" data-cmd="bold" aria-pressed="false" title="' . esc_attr__( 'Bold', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Bold', 'mankai-crm' ) . '">';
	echo '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 5h6a3.5 3.5 0 0 1 0 7H7z"/><path d="M7 12h7a3.5 3.5 0 0 1 0 7H7z"/></svg>';
	echo '</button>';
	echo '<button type="button" class="cp-doc-tiptap-btn" data-cmd="italic" aria-pressed="false" title="' . esc_attr__( 'Italic', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Italic', 'mankai-crm' ) . '">';
	echo '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 4h8"/><path d="M6 20h8"/><path d="m14 4-4 16"/></svg>';
	echo '</button>';
	echo '<span class="cp-doc-tiptap-sep" aria-hidden="true"></span>';
	echo '<button type="button" class="cp-doc-tiptap-btn" data-cmd="bulletList" aria-pressed="false" title="' . esc_attr__( 'Bullet list', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Bullet list', 'mankai-crm' ) . '">';
	echo '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6h11"/><path d="M9 12h11"/><path d="M9 18h11"/><circle cx="4.5" cy="6" r="1" fill="currentColor" stroke="none"/><circle cx="4.5" cy="12" r="1" fill="currentColor" stroke="none"/><circle cx="4.5" cy="18" r="1" fill="currentColor" stroke="none"/></svg>';
	echo '</button>';
	echo '<button type="button" class="cp-doc-tiptap-btn" data-cmd="orderedList" aria-pressed="false" title="' . esc_attr__( 'Numbered list', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Numbered list', 'mankai-crm' ) . '">';
	echo '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 6h11"/><path d="M10 12h11"/><path d="M10 18h11"/><path d="M4 5v4"/><path d="M4 7h2"/><path d="M4 15h2.2a1.2 1.2 0 0 1 0 2.4H4"/><path d="M6.2 17.4H4"/></svg>';
	echo '</button>';
	echo '<span class="cp-doc-tiptap-sep" aria-hidden="true"></span>';
	echo '<button type="button" class="cp-doc-tiptap-btn" data-cmd="link" aria-pressed="false" title="' . esc_attr__( 'Link', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Link', 'mankai-crm' ) . '">';
	echo '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>';
	echo '</button>';
	echo '<button type="button" class="cp-doc-tiptap-btn" data-cmd="unlink" aria-pressed="false" title="' . esc_attr__( 'Remove link', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Remove link', 'mankai-crm' ) . '">';
	echo '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18.84 12.25 20.5 10.6a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M5.17 11.75 3.5 13.4a5 5 0 0 0 7.07 7.07l1.71-1.71"/><path d="M8 12h8"/><path d="m2 2 20 20"/></svg>';
	echo '</button>';
	echo '<span class="cp-doc-tiptap-sep" aria-hidden="true"></span>';
	echo '<button type="button" class="cp-doc-tiptap-btn" data-cmd="clear" aria-pressed="false" title="' . esc_attr__( 'Clear formatting', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Clear formatting', 'mankai-crm' ) . '">';
	echo '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16"/><path d="M10 7V4h4v3"/><path d="m6 7 1.2 12h9.6L18 7"/><path d="M9 11h6"/></svg>';
	echo '</button>';
	echo '<span class="cp-doc-tiptap-sep mk-blog-tiptap-toolbar-spacer" aria-hidden="true"></span>';
	echo '<button type="button" id="mk-blog-filebase-trigger" class="cp-doc-tiptap-btn mk-blog-tiptap-media-btn" title="' . esc_attr__( 'Add image', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Add image', 'mankai-crm' ) . '">';
	echo '<span class="mk-blog-tiptap-media-btn__label">' . esc_html__( '+ Image', 'mankai-crm' ) . '</span>';
	echo '</button>';
	echo '<button type="button" id="mk-blog-gallery-trigger" class="cp-doc-tiptap-btn mk-blog-tiptap-media-btn" title="' . esc_attr__( 'Add gallery', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Add gallery', 'mankai-crm' ) . '">';
	echo '<span class="mk-blog-tiptap-media-btn__label">' . esc_html__( '+ Gallery', 'mankai-crm' ) . '</span>';
	echo '</button>';
	echo '</div>';
}

/**
 * The editor script, with its labels, the save AJAX settings and the status names.
 *
 * @param array<string,string> $st_opts The status names, keyed by status.
 * @return void
 */
function mankai_website_blog_edit_print_script( $st_opts ) {
	/* translators: %s: post title. */
	$editing_tpl  = __( 'Editing: %s', 'mankai-crm' );
	$untitled_lbl = __( '(Untitled post)', 'mankai-crm' );
	$saving_lbl   = __( 'Saving…', 'mankai-crm' );
	$save_lbl     = __( 'Save changes', 'mankai-crm' );
	$saved_title  = __( 'Saved', 'mankai-crm' );
	$err_title    = __( 'Error', 'mankai-crm' );
	$generic_err  = __( 'Something went wrong. Please try again.', 'mankai-crm' );
	$status_i18n  = $st_opts;
	$ajax_cfg     = array(
		'url'    => admin_url( 'admin-ajax.php' ),
		'action' => 'mankai_website_save_blog_post',
	);

	mankai_portal_print_script_file(
		'mankai-website-blog-editor',
		'assets/js/website-blog-editor.js',
		array(
			'mankaiBlogPostEditor' => array(
				'cfg'         => $ajax_cfg,
				'editingTpl'  => $editing_tpl,
				'untitledLbl' => $untitled_lbl,
				'savingLbl'   => $saving_lbl,
				'saveLbl'     => $save_lbl,
				'savedTitle'  => $saved_title,
				'errTitle'    => $err_title,
				'genericErr'  => $generic_err,
				'statusI18n'  => $status_i18n,
			),
		)
	);
}
