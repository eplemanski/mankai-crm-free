<?php
/**
 * The Offering editor's pieces (mankai_website_render_session_edit() in offerings.php): the values it shows, the page
 * head, the left rail's tabs and panels (Details, Gallery, Copy and Packages), the preview canvas and the editor
 * script. Each prints what the editor always printed, in the same order.
 *
 * Loaded from offerings.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything the Offering editor shows, read in the order the editor has always read it.
 *
 * @param WP_Post $post The session group post.
 * @return array<string,mixed> Keyed by the editor's variable names: back_url, save_url, status, pid, exposed,
 *                             admin_title, price_from, gallery_raw, featured, session_story, and story_label.
 */
function mankai_website_offering_edit_values( $post ) {
	$back_url = mankai_website_session_offerings_url();
	$save_url = admin_url( 'admin-post.php' );
	$status   = $post->post_status;
	$pid      = (int) $post->ID;
	/* D15: offerings/portfolio become builder-facing data once a page builder is present. */
	$exposed = function_exists( 'mankai_website_builder_exposure_enabled' ) && mankai_website_builder_exposure_enabled();

	$admin_title = (string) get_the_title( $post );
	$price_from  = (string) get_post_meta( $pid, '_mankai_price_from', true );
	if ( function_exists( 'mankai_website_session_format_price_from' ) ) {
		$price_from = mankai_website_session_format_price_from( $price_from );
	}
	$gallery_raw   = (string) get_post_meta( $pid, '_mankai_session_gallery', true );
	$featured      = get_post_meta( $pid, '_mankai_featured', true );
	$session_story = (string) get_post_meta( $pid, '_mankai_session_story', true );
	$story_label   = (string) get_post_meta( $pid, '_mankai_story_label', true );

	return array(
		'back_url'      => $back_url,
		'save_url'      => $save_url,
		'status'        => $status,
		'pid'           => $pid,
		'exposed'       => $exposed,
		'admin_title'   => $admin_title,
		'price_from'    => $price_from,
		'gallery_raw'   => $gallery_raw,
		'featured'      => $featured,
		'session_story' => $session_story,
		'story_label'   => $story_label,
	);
}

/**
 * The page head without the shell bar (Close, the title, Save changes); with it, the title for screen readers only.
 *
 * @param bool   $use_shell_cmd_bar Whether the shell command bar is in use.
 * @param string $back_url          The session group list URL.
 * @return void
 */
function mankai_website_offering_edit_echo_page_head( $use_shell_cmd_bar, $back_url ) {
	if ( $use_shell_cmd_bar ) {
		echo '<h1 class="screen-reader-text">' . esc_html__( 'Edit Session group page', 'mankai-crm' ) . '</h1>';
	} else {
		echo '<div class="crm-page-head cp-ap-list-page-head mk-session-offering-edit-page-head">';
		echo '<div class="mk-session-edit-head mk-session-offering-edit-page-head__inner">';
		echo '<div class="mk-session-edit-head__back"><div class="cp-page-back-row">';
		echo '<a href="' . esc_url( $back_url ) . '" class="crm-link-action cp-nav-back" id="mk-session-offering-cancel-back">' . esc_html__( 'Close', 'mankai-crm' ) . '</a>';
		echo '</div></div>';
		echo '<div class="cp-ap-list-title-line mk-session-offering-edit-page-head__title-row">';
		echo '<div class="cp-ap-list-title-stack">';
		echo '<h1 class="crm-page-head__title">' . esc_html__( 'Edit Session group page', 'mankai-crm' ) . '</h1>';
		echo '</div>';
		echo '<button type="submit" class="crm-btn crm-btn--success cp-ap-list-add-btn cp-ap-list-add-btn--title">' . esc_html__( 'Save changes', 'mankai-crm' ) . '</button>';
		echo '</div></div></div>';
	}
}

/**
 * Opens the left rail (closed by mankai_website_render_session_edit() after the panels) and prints its tabs: Details, Gallery, Copy and Packages.
 *
 * @return void
 */
function mankai_website_offering_edit_open_rail() {
	// —— Left rail: Details / Gallery / Copy / Packages ——
	echo '<aside class="cp-doc-editor-rail mk-session-editor-rail" aria-label="' . esc_attr__( 'Session group tools', 'mankai-crm' ) . '">';
	echo '<div class="cp-doc-editor-rail__tabs" role="tablist" aria-label="' . esc_attr__( 'Session group tool panels', 'mankai-crm' ) . '">';
	echo '<button type="button" class="cp-doc-editor-rail__tab is-active" role="tab" id="mk-sg-rail-tab-details" aria-selected="true" aria-controls="mk-sg-rail-panel-details" data-rail="details">' . esc_html__( 'Details', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="cp-doc-editor-rail__tab" role="tab" id="mk-sg-rail-tab-gallery" aria-selected="false" aria-controls="mk-sg-rail-panel-gallery" data-rail="gallery">' . esc_html__( 'Gallery', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="cp-doc-editor-rail__tab" role="tab" id="mk-sg-rail-tab-story" aria-selected="false" aria-controls="mk-sg-rail-panel-story" data-rail="story">' . esc_html__( 'Copy', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="cp-doc-editor-rail__tab" role="tab" id="mk-sg-rail-tab-packages" aria-selected="false" aria-controls="mk-sg-rail-panel-packages" data-rail="packages">' . esc_html__( 'Packages', 'mankai-crm' ) . '</button>';
	echo '</div>';
}

/**
 * The Details panel: visibility and featured switches, cover image, title, starting price, portfolio and session types.
 *
 * @param array $view The values from mankai_website_offering_edit_values().
 * @return void
 */
function mankai_website_offering_edit_echo_details_panel( array $view ) {
	$status      = $view['status'];
	$featured    = $view['featured'];
	$pid         = $view['pid'];
	$admin_title = $view['admin_title'];
	$price_from  = $view['price_from'];
	$exposed     = $view['exposed'];

	echo '<div class="cp-doc-editor-rail__panel is-active" id="mk-sg-rail-panel-details" role="tabpanel" aria-labelledby="mk-sg-rail-tab-details" data-panel="details">';

	echo '<div class="cp-doc-editor-rail__field mk-session-rail-vis-card">';
	echo '<div class="mk-session-rail-vis-card__inner">';
	mankai_website_session_rail_status_switch( $status, 'mk_post_status', array( 'wrap' => false ) );
	echo '<div class="mk-session-rail-featured-flag">';
	mankai_website_session_rail_switch(
		array(
			'id'      => 'mk_featured',
			'name'    => '_mankai_featured',
			'checked' => $featured,
			'title'   => __( 'Featured session group', 'mankai-crm' ),
			'hint'    => __( 'Pin this group first on featured homepage spots.', 'mankai-crm' ),
		)
	);
	echo '</div>';
	echo '</div></div>';

	echo '<div class="cp-doc-editor-rail__field mk-session-rail-image-card mk-session-rail-featured">';
	echo '<span class="cp-doc-editor-rail__label">' . esc_html__( 'Cover image', 'mankai-crm' ) . '</span>';
	mankai_website_render_featured_image_field(
		$pid,
		array(
			'buttons' => 'crm',
			'layout'  => 'card',
		)
	);
	echo '</div>';

	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="mk_post_title">' . esc_html__( 'Title', 'mankai-crm' ) . '</label>';
	echo '<input type="text" name="post_title" id="mk_post_title" class="cp-doc-editor-rail__control" value="' . esc_attr( $admin_title ) . '" placeholder="' . esc_attr__( 'e.g. Newborn Sessions', 'mankai-crm' ) . '" required autocomplete="off" />';
	echo '</div>';

	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="mk_price_from">' . esc_html__( 'Starting price', 'mankai-crm' ) . '</label>';
	echo '<input type="text" id="mk_price_from" name="_mankai_price_from" class="cp-doc-editor-rail__control" value="' . esc_attr( $price_from ) . '" placeholder="' . esc_attr__( 'e.g. $450', 'mankai-crm' ) . '" />';
	echo '</div>';

	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="mk_portfolio_gallery_id">' . esc_html__( 'Portfolio', 'mankai-crm' ) . '</label>';
	if ( function_exists( 'mankai_website_session_render_portfolio_gallery_field' ) ) {
		mankai_website_session_render_portfolio_gallery_field(
			$pid,
			'cp-doc-editor-rail__control',
			array(
				'hint' => $exposed
					? __( "Linked from this session group's page and from See portfolio on its package cards.", 'mankai-crm' )
					: __( 'Used by the See Portfolio link.', 'mankai-crm' ),
			)
		);
	}
	echo '</div>';

	echo '<div class="cp-doc-editor-rail__field">';
	echo '<span class="cp-doc-editor-rail__label">' . esc_html__( 'Session types', 'mankai-crm' ) . '</span>';
	echo '<div class="mk-session-offering-session-types mk-session-rail-types">';
	mankai_website_render_session_type_checkboxes( $pid );
	echo '</div>';
	echo '</div>';
	echo '</div>'; // details
}

/**
 * The Gallery panel: Add and Clear, the hint, the image ids, and a thumbnail per image.
 *
 * @param array $view The values from mankai_website_offering_edit_values().
 * @return void
 */
function mankai_website_offering_edit_echo_gallery_panel( array $view ) {
	$gallery_raw = $view['gallery_raw'];

	echo '<div class="cp-doc-editor-rail__panel" id="mk-sg-rail-panel-gallery" role="tabpanel" aria-labelledby="mk-sg-rail-tab-gallery" data-panel="gallery" hidden>';
	$gallery_ids = $gallery_raw ? array_filter( array_map( 'absint', explode( ',', $gallery_raw ) ) ) : array();
	$gallery_has = ! empty( $gallery_ids );
	echo '<div class="cp-doc-editor-rail__field mk-session-rail-gallery' . ( $gallery_has ? '' : ' is-empty' ) . '" data-mk-session-gallery-card>';
	echo '<div class="mk-session-rail-gallery__head">';
	echo '<span class="cp-doc-editor-rail__label">' . esc_html__( 'Images', 'mankai-crm' ) . '</span>';
	echo '<div class="mk-session-rail-gallery__actions">';
	echo '<button type="button" id="mk-gallery-select" class="mk-session-rail-gallery__btn">' . esc_html__( 'Add', 'mankai-crm' ) . '</button>';
	echo '<button type="button" id="mk-gallery-clear" class="mk-session-rail-gallery__btn mk-session-rail-gallery__btn--muted"' . ( $gallery_has ? '' : ' hidden' ) . '>' . esc_html__( 'Clear', 'mankai-crm' ) . '</button>';
	echo '</div>';
	echo '</div>';
	echo '<p class="cp-doc-editor-rail__hint">' . esc_html__( 'Available to the page. Drag to reorder.', 'mankai-crm' ) . '</p>';
	echo '<input type="hidden" id="mk_session_gallery" name="_mankai_session_gallery" value="' . esc_attr( $gallery_raw ) . '" />';
	echo '<div id="mk-gallery-preview" class="mk-gallery-thumbs mk-session-gallery-preview">';
	foreach ( $gallery_ids as $gid ) {
		$thumb = wp_get_attachment_image_url( $gid, 'thumbnail' );
		if ( ! $thumb ) {
			continue;
		}
		echo '<div class="mk-gallery-thumb" data-id="' . esc_attr( (string) $gid ) . '" draggable="true">';
		echo '<img src="' . esc_url( $thumb ) . '" alt="" loading="lazy" decoding="async" draggable="false" />';
		echo '<button type="button" class="mk-gallery-remove mk-session-rail-icon-btn" draggable="false" title="' . esc_attr__( 'Remove', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Remove image', 'mankai-crm' ) . '">' . mankai_website_session_rail_close_icon_html() . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG string.
		echo '</div>';
	}
	echo '</div>';
	echo '<button type="button" class="mk-session-rail-gallery__empty" data-mk-gallery-empty-trigger>' . esc_html__( 'Add images', 'mankai-crm' ) . '</button>';
	echo '</div>';
	echo '</div>'; // gallery
}

/**
 * The Copy panel: summary, description, and the secondary heading and text.
 *
 * @param WP_Post $post The session group post.
 * @param array   $view The values from mankai_website_offering_edit_values().
 * @return void
 */
function mankai_website_offering_edit_echo_story_panel( $post, array $view ) {
	$story_label   = $view['story_label'];
	$session_story = $view['session_story'];

	echo '<div class="cp-doc-editor-rail__panel" id="mk-sg-rail-panel-story" role="tabpanel" aria-labelledby="mk-sg-rail-tab-story" data-panel="story" hidden>';

	echo '<p class="cp-doc-editor-rail__hint mk-session-rail-copy-intro">' . esc_html__( 'Available to the page. Place these wherever you want in the theme or page builder.', 'mankai-crm' ) . '</p>';
	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="mk_post_excerpt">' . esc_html__( 'Summary', 'mankai-crm' ) . '</label>';
	echo '<textarea name="post_excerpt" id="mk_post_excerpt" rows="2" class="cp-doc-editor-rail__control" placeholder="' . esc_attr__( 'Short text for listings and intros…', 'mankai-crm' ) . '">' . esc_textarea( $post->post_excerpt ) . '</textarea>';
	echo '</div>';
	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="mk_post_content">' . esc_html__( 'Description', 'mankai-crm' ) . '</label>';
	echo '<textarea name="post_content" id="mk_post_content" rows="6" class="cp-doc-editor-rail__control" placeholder="' . esc_attr__( 'Main written description…', 'mankai-crm' ) . '">' . esc_textarea( $post->post_content ) . '</textarea>';
	echo '</div>';
	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="mk_story_label">' . esc_html__( 'Secondary heading', 'mankai-crm' ) . '</label>';
	echo '<input type="text" id="mk_story_label" name="_mankai_story_label" class="cp-doc-editor-rail__control" value="' . esc_attr( $story_label ) . '" placeholder="' . esc_attr__( 'Optional heading', 'mankai-crm' ) . '" />';
	echo '</div>';
	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="mk_session_story">' . esc_html__( 'Secondary text', 'mankai-crm' ) . '</label>';
	echo '<textarea id="mk_session_story" name="_mankai_session_story" rows="4" class="cp-doc-editor-rail__control" placeholder="' . esc_attr__( 'Optional extra passage…', 'mankai-crm' ) . '">' . esc_textarea( $session_story ) . '</textarea>';
	echo '</div>';

	echo '</div>'; // story
}

/**
 * The Packages panel: the flag that tells the save the panel was on the page, then the packages list.
 *
 * @param WP_Post $post The session group post.
 * @return void
 */
function mankai_website_offering_edit_echo_packages_panel( $post ) {
	echo '<div class="cp-doc-editor-rail__panel" id="mk-sg-rail-panel-packages" role="tabpanel" aria-labelledby="mk-sg-rail-tab-packages" data-panel="packages" hidden>';
	echo '<input type="hidden" name="_mankai_st_packages_active" value="1" />';
	mankai_website_render_offering_packages_panel( $post );
	echo '</div>';
}

/**
 * The preview canvas: the public page in an iframe, or a note when it has none to preview.
 *
 * @param int $pid The session group post ID.
 * @return void
 */
function mankai_website_offering_edit_echo_canvas( $pid ) {
	// One preview for every public surface: the companion theme (legacy) or
	// a page builder (D15 exposure). Drafts load through WordPress preview
	// so the canvas shows the real page as you edit — minus the admin bar.
	$preview_url = function_exists( 'mankai_website_builder_preview_url' ) ? mankai_website_builder_preview_url( $pid ) : '';
	echo '<main class="cp-doc-editor-canvas mk-session-editor-canvas">';
	echo '<div class="cp-doc-editor-canvas__scroll">';
	echo '<div class="mk-session-editor-sheet">';
	echo '<div class="mk-session-editor-canvas-frame" data-mk-preview-frame>';
	if ( '' !== $preview_url ) {
		echo '<iframe src="' . esc_url( $preview_url ) . '" title="' . esc_attr__( 'Preview', 'mankai-crm' ) . '"></iframe>';
	} else {
		echo '<p class="cp-website-offering-preview-placeholder">' . esc_html__( 'This session group has no public page to preview.', 'mankai-crm' ) . '</p>';
	}
	echo '</div>';
	echo '</div>';
	echo '</div>';
	echo '</main>';
}

/**
 * The editor script, with its labels and the save and preview-state AJAX settings.
 *
 * @return void
 */
function mankai_website_offering_edit_print_script() {
	/* translators: %s: session group page title. */
	$editing_tpl  = __( 'Editing: %s', 'mankai-crm' );
	$untitled_lbl = __( '(Untitled Session group page)', 'mankai-crm' );
	$saving_lbl   = __( 'Saving…', 'mankai-crm' );
	$save_lbl     = __( 'Save changes', 'mankai-crm' );
	$saved_title  = __( 'Saved', 'mankai-crm' );
	$err_title    = __( 'Error', 'mankai-crm' );
	$generic_err  = __( 'Something went wrong. Please try again.', 'mankai-crm' );
	$ajax_cfg     = array(
		'url'           => admin_url( 'admin-ajax.php' ),
		'saveAction'    => 'mankai_website_save_offering',
		'bpStateAction' => 'mankai_website_builder_preview_state',
	);

	mankai_portal_print_script_file(
		'mankai-website-offering-editor',
		'assets/js/website-offering-editor.js',
		array(
			'mankaiOfferingEditor' => array(
				'cfg'         => $ajax_cfg,
				'editingTpl'  => $editing_tpl,
				'untitledLbl' => $untitled_lbl,
				'savingLbl'   => $saving_lbl,
				'saveLbl'     => $save_lbl,
				'savedTitle'  => $saved_title,
				'errTitle'    => $err_title,
				'genericErr'  => $generic_err,
			),
		)
	);
}
