<?php
/**
 * The portfolio editor's pieces (mankai_website_render_portfolio_edit() in portfolio.php): the values it shows,
 * the page head, the left rail's tabs and panels (Details, Gallery, and Page with its call to action and
 * project facts), the preview canvas and the editor script. Each prints what the editor always printed, in
 * the same order.
 *
 * Loaded from portfolio.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything the editor shows, read in the order the editor has always read it.
 *
 * @param WP_Post $post The portfolio post.
 * @return array<string,mixed> Keyed by the editor's variable names: back_url, save_url, status, pid,
 *                             show_theme_cta, show_facts, exposed, facts_rows, facts_max, admin_title,
 *                             gal_description, images_raw, layout, cta_eyebrow, cta_heading, cta_text,
 *                             cta_url, cta_image, image_ids, and close_icon.
 */
function mankai_website_portfolio_edit_values( $post ) {
	$back_url = mankai_website_public_galleries_url();
	$save_url = admin_url( 'admin-post.php' );
	$status   = $post->post_status;
	$pid      = (int) $post->ID;

	/*
	 * Page holds description. Layout lives on Gallery next to the images.
	 * The theme booking banner sits in Page when the companion theme renders
	 * the single.
	 * Project facts replaces that banner in any-theme / page-builder mode.
	 * Hidden sections stay in the DOM so posted values are not wiped.
	 */
	$legacy_mode    = function_exists( 'mankai_website_legacy_theme_mode' ) && mankai_website_legacy_theme_mode();
	$show_theme_cta = function_exists( 'mankai_website_portfolio_theme_cta_visible' ) ? mankai_website_portfolio_theme_cta_visible( $pid ) : $legacy_mode;
	$show_facts     = ! $legacy_mode;
	$exposed        = function_exists( 'mankai_website_builder_exposure_enabled' ) && mankai_website_builder_exposure_enabled();
	$facts_rows     = function_exists( 'mankai_website_project_facts_rows' ) ? mankai_website_project_facts_rows( get_post_meta( $pid, '_mankai_project_facts', true ) ) : array();
	$facts_max      = defined( 'MANKAI_WEBSITE_PROJECT_FACTS_MAX' ) ? MANKAI_WEBSITE_PROJECT_FACTS_MAX : 6;

	$admin_title     = (string) get_the_title( $post );
	$gal_description = (string) get_post_meta( $pid, '_mankai_gallery_description', true );
	$images_raw      = (string) get_post_meta( $pid, '_mankai_gallery_images', true );
	$layout          = (string) get_post_meta( $pid, '_mankai_gallery_layout', true );
	if ( ! in_array( $layout, array( 'masonry', 'grid' ), true ) ) {
		$layout = 'masonry';
	}
	$cta_eyebrow = (string) get_post_meta( $pid, '_mankai_gallery_cta_eyebrow', true );
	$cta_heading = (string) get_post_meta( $pid, '_mankai_gallery_cta_heading', true );
	$cta_text    = (string) get_post_meta( $pid, '_mankai_gallery_cta_text', true );
	$cta_url     = (string) get_post_meta( $pid, '_mankai_gallery_cta_url', true );
	$cta_image   = absint( get_post_meta( $pid, '_mankai_gallery_cta_image', true ) );
	$image_ids   = array_values( array_filter( array_map( 'absint', explode( ',', $images_raw ) ) ) );
	$close_icon  = function_exists( 'mankai_website_session_rail_close_icon_html' ) ? mankai_website_session_rail_close_icon_html() : '&times;';

	return array(
		'back_url'        => $back_url,
		'save_url'        => $save_url,
		'status'          => $status,
		'pid'             => $pid,
		'show_theme_cta'  => $show_theme_cta,
		'show_facts'      => $show_facts,
		'exposed'         => $exposed,
		'facts_rows'      => $facts_rows,
		'facts_max'       => $facts_max,
		'admin_title'     => $admin_title,
		'gal_description' => $gal_description,
		'images_raw'      => $images_raw,
		'layout'          => $layout,
		'cta_eyebrow'     => $cta_eyebrow,
		'cta_heading'     => $cta_heading,
		'cta_text'        => $cta_text,
		'cta_url'         => $cta_url,
		'cta_image'       => $cta_image,
		'image_ids'       => $image_ids,
		'close_icon'      => $close_icon,
	);
}

/**
 * The page head without the shell bar (Close, the title, Save changes); with it, the title for screen
 * readers only.
 *
 * @param bool   $use_shell_cmd_bar Whether the shell command bar is in use.
 * @param string $back_url          The portfolio list URL.
 * @return void
 */
function mankai_website_portfolio_edit_echo_page_head( $use_shell_cmd_bar, $back_url ) {
	if ( $use_shell_cmd_bar ) {
		echo '<h1 class="screen-reader-text">' . esc_html__( 'Edit portfolio post', 'mankai-crm' ) . '</h1>';
	} else {
		echo '<div class="crm-page-head cp-ap-list-page-head mk-portfolio-edit-page-head">';
		echo '<div class="mk-session-edit-head mk-portfolio-edit-page-head__inner">';
		echo '<div class="mk-session-edit-head__back"><div class="cp-page-back-row">';
		echo '<a href="' . esc_url( $back_url ) . '" class="crm-link-action cp-nav-back" id="mk-public-gallery-cancel-back">' . esc_html__( 'Close', 'mankai-crm' ) . '</a>';
		echo '</div></div>';
		echo '<div class="cp-ap-list-title-line mk-portfolio-edit-page-head__title-row">';
		echo '<div class="cp-ap-list-title-stack">';
		echo '<h1 class="crm-page-head__title">' . esc_html__( 'Edit portfolio post', 'mankai-crm' ) . '</h1>';
		echo '</div>';
		echo '<button type="submit" class="crm-btn crm-btn--success cp-ap-list-add-btn cp-ap-list-add-btn--title">' . esc_html__( 'Save changes', 'mankai-crm' ) . '</button>';
		echo '</div></div></div>';
	}
}

/**
 * Opens the left rail (closed by mankai_website_render_portfolio_edit() after the panels) and prints its
 * tabs: Details, Gallery and Page.
 *
 * @return void
 */
function mankai_website_portfolio_edit_open_rail() {
	// —— Left rail: Details / Gallery / Copy ——
	echo '<aside class="cp-doc-editor-rail mk-portfolio-editor-rail" aria-label="' . esc_attr__( 'Portfolio tools', 'mankai-crm' ) . '">';
	echo '<div class="cp-doc-editor-rail__tabs" role="tablist" aria-label="' . esc_attr__( 'Portfolio tool panels', 'mankai-crm' ) . '">';
	echo '<button type="button" class="cp-doc-editor-rail__tab is-active" role="tab" id="mk-pf-rail-tab-details" aria-selected="true" aria-controls="mk-pf-rail-panel-details" data-rail="details">' . esc_html__( 'Details', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="cp-doc-editor-rail__tab" role="tab" id="mk-pf-rail-tab-gallery" aria-selected="false" aria-controls="mk-pf-rail-panel-gallery" data-rail="gallery">' . esc_html__( 'Gallery', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="cp-doc-editor-rail__tab" role="tab" id="mk-pf-rail-tab-copy" aria-selected="false" aria-controls="mk-pf-rail-panel-copy" data-rail="copy">' . esc_html__( 'Page', 'mankai-crm' ) . '</button>';
	echo '</div>';
}

/**
 * The Details panel: status, cover image, title and session types.
 *
 * @param array<string,mixed> $view The editor's values (mankai_website_portfolio_edit_values()).
 * @return void
 */
function mankai_website_portfolio_edit_echo_details_panel( array $view ) {
	$status      = $view['status'];
	$pid         = $view['pid'];
	$admin_title = $view['admin_title'];

	echo '<div class="cp-doc-editor-rail__panel is-active" id="mk-pf-rail-panel-details" role="tabpanel" aria-labelledby="mk-pf-rail-tab-details" data-panel="details">';
	if ( function_exists( 'mankai_website_session_rail_status_switch' ) ) {
		mankai_website_session_rail_status_switch( $status, 'mk_pf_status' );
	} else {
		echo '<input type="hidden" name="post_status" id="mk_pf_status" value="' . esc_attr( $status ) . '" />';
	}
	echo '<div class="cp-doc-editor-rail__field mk-session-rail-image-card mk-portfolio-rail-featured">';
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
	echo '<label class="cp-doc-editor-rail__label" for="mk_pf_title">' . esc_html__( 'Title', 'mankai-crm' ) . '</label>';
	echo '<input type="text" name="post_title" id="mk_pf_title" class="cp-doc-editor-rail__control" value="' . esc_attr( $admin_title ) . '" placeholder="' . esc_attr__( 'e.g. Smith family - fall gallery', 'mankai-crm' ) . '" required autocomplete="off" />';
	echo '</div>';
	echo '<div class="cp-doc-editor-rail__field">';
	echo '<span class="cp-doc-editor-rail__label">' . esc_html__( 'Session type', 'mankai-crm' ) . '</span>';
	echo '<div class="mk-session-offering-session-types mk-session-rail-types">';
	mankai_website_render_session_type_checkboxes( $pid );
	echo '</div>';
	echo '</div>';
	echo '</div>'; // details panel
}

/**
 * The Gallery panel: layout, Add image and Clear, the hint, the image ids, and a thumbnail per image.
 *
 * @param array<string,mixed> $view The editor's values (mankai_website_portfolio_edit_values()).
 * @return void
 */
function mankai_website_portfolio_edit_echo_gallery_panel( array $view ) {
	$image_ids  = $view['image_ids'];
	$layout     = $view['layout'];
	$exposed    = $view['exposed'];
	$images_raw = $view['images_raw'];
	$close_icon = $view['close_icon'];

	$gallery_has = ! empty( $image_ids );
	echo '<div class="cp-doc-editor-rail__panel" id="mk-pf-rail-panel-gallery" role="tabpanel" aria-labelledby="mk-pf-rail-tab-gallery" data-panel="gallery" hidden>';
	echo '<div class="cp-doc-editor-rail__field mk-session-rail-gallery mk-portfolio-editor-gallery' . ( $gallery_has ? '' : ' is-empty' ) . '" data-mk-portfolio-gallery-card>';
	echo '<div class="mk-session-rail-gallery__head">';
	echo '<div class="mk-portfolio-rail-layout" id="mk-pf-rail-panel-display">';
	echo '<div class="mk-portfolio-layout-seg" role="radiogroup" aria-label="' . esc_attr__( 'Image arrangement', 'mankai-crm' ) . '">';
	echo '<label class="mk-portfolio-layout-seg__opt"><input type="radio" name="_mankai_gallery_layout" value="masonry" ' . checked( $layout, 'masonry', false ) . ' /><span>' . esc_html__( 'Masonry', 'mankai-crm' ) . '</span></label>';
	echo '<label class="mk-portfolio-layout-seg__opt"><input type="radio" name="_mankai_gallery_layout" value="grid" ' . checked( $layout, 'grid', false ) . ' /><span>' . esc_html__( 'Grid', 'mankai-crm' ) . '</span></label>';
	echo '</div>';
	echo '</div>';
	echo '<div class="mk-session-rail-gallery__actions">';
	echo '<button type="button" id="mk-gallery-add" class="mk-session-rail-gallery__btn">' . esc_html__( 'Add image', 'mankai-crm' ) . '</button>';
	echo '<button type="button" id="mk-gallery-clear" class="mk-session-rail-gallery__btn mk-session-rail-gallery__btn--muted"' . ( $gallery_has ? '' : ' hidden' ) . '>' . esc_html__( 'Clear', 'mankai-crm' ) . '</button>';
	echo '</div>';
	echo '</div>';
	if ( $exposed ) {
		echo '<p class="cp-doc-editor-rail__hint">' . esc_html__( "These images are what your page builder's gallery reads.", 'mankai-crm' ) . '</p>';
	} else {
		echo '<p class="cp-doc-editor-rail__hint">' . esc_html__( 'Available to the page. Drag to reorder.', 'mankai-crm' ) . '</p>';
	}
	echo '<input type="hidden" id="mk_gallery_images" name="_mankai_gallery_images" value="' . esc_attr( $images_raw ) . '" />';
	$thumbs_mod = ( 'grid' === $layout ) ? 'grid' : 'masonry';
	echo '<ul id="mk-gallery-thumbs" class="mk-gallery-thumbs mk-session-gallery-preview mk-gallery-thumbs--' . esc_attr( $thumbs_mod ) . '" data-mk-gallery-cols="3">';
	foreach ( $image_ids as $img_id ) {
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
		$meta = wp_get_attachment_metadata( $img_id );
		$aw   = isset( $meta['width'] ) ? (int) $meta['width'] : 0;
		$ah   = isset( $meta['height'] ) ? (int) $meta['height'] : 0;
		$ar   = ( $aw > 0 && $ah > 0 ) ? (string) ( round( ( $aw / $ah ) * 10000 ) / 10000 ) : '1';
		echo '<li class="mk-gallery-thumb" data-id="' . esc_attr( (string) (int) $img_id ) . '" style="--ar:' . esc_attr( $ar ) . '" draggable="true">';
		echo '<img src="' . esc_url( $thumb ) . '" alt="" loading="lazy" decoding="async" draggable="false" />';
		echo '<button type="button" class="mk-gallery-remove mk-session-rail-icon-btn" draggable="false" title="' . esc_attr__( 'Remove', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Remove image', 'mankai-crm' ) . '">' . $close_icon . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG helper.
		echo '</li>';
	}
	echo '</ul>';
	echo '<button type="button" class="mk-session-rail-gallery__empty" data-mk-gallery-empty-trigger>' . esc_html__( 'Add images', 'mankai-crm' ) . '</button>';
	echo '</div>';
	echo '</div>'; // gallery
}

/**
 * The Page panel: description, the call to action (theme mode) and the project facts (any-theme mode).
 * Hidden sections stay in the form so their saved values post back.
 *
 * @param array<string,mixed> $view The editor's values (mankai_website_portfolio_edit_values()).
 * @return void
 */
function mankai_website_portfolio_edit_echo_copy_panel( array $view ) {
	$gal_description = $view['gal_description'];

	echo '<div class="cp-doc-editor-rail__panel" id="mk-pf-rail-panel-copy" role="tabpanel" aria-labelledby="mk-pf-rail-tab-copy" data-panel="copy" hidden>';

	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="mk_gallery_description">' . esc_html__( 'Description', 'mankai-crm' ) . '</label>';
	echo '<textarea name="_mankai_gallery_description" id="mk_gallery_description" rows="6" class="cp-doc-editor-rail__control" placeholder="' . esc_attr__( 'Describe this gallery…', 'mankai-crm' ) . '">' . esc_textarea( $gal_description ) . '</textarea>';
	echo '</div>';

	mankai_website_portfolio_edit_echo_cta_block( $view );

	mankai_website_portfolio_edit_echo_facts_block( $view );

	echo '</div>'; // copy
}

/**
 * The Page panel's call to action: background image, eyebrow, headline, button and link.
 *
 * @param array<string,mixed> $view The editor's values (mankai_website_portfolio_edit_values()).
 * @return void
 */
function mankai_website_portfolio_edit_echo_cta_block( array $view ) {
	$show_theme_cta = $view['show_theme_cta'];
	$cta_image      = $view['cta_image'];
	$cta_eyebrow    = $view['cta_eyebrow'];
	$cta_heading    = $view['cta_heading'];
	$cta_text       = $view['cta_text'];
	$cta_url        = $view['cta_url'];

	echo '<div class="mk-portfolio-rail-block mk-portfolio-rail-cta" id="mk-pf-rail-panel-cta"' . ( $show_theme_cta ? '' : ' hidden' ) . '>';
	echo '<span class="mk-portfolio-rail-block__title">' . esc_html__( 'Call to action', 'mankai-crm' ) . '</span>';
	echo '<div class="cp-doc-editor-rail__field mk-session-rail-image-card mk-portfolio-rail-cta-image">';
	echo '<span class="cp-doc-editor-rail__label">' . esc_html__( 'Background', 'mankai-crm' ) . '</span>';
	if ( function_exists( 'mankai_website_render_attachment_image_field' ) ) {
		mankai_website_render_attachment_image_field(
			$cta_image,
			array(
				'buttons'          => 'crm',
				'layout'           => 'card',
				'input_name'       => '_mankai_gallery_cta_image',
				'input_id'         => 'mk_gallery_cta_image',
				'preview_id'       => 'mk-cta-image-preview',
				'set_id'           => 'mk-set-cta-image',
				'remove_id'        => 'mk-remove-cta-image',
				'card_attr'        => 'data-mk-cta-image-card',
				'cta_attr'         => 'data-mk-cta-image-cta',
				'empty_label'      => __( 'Add background', 'mankai-crm' ),
				'change_label'     => __( 'Change image', 'mankai-crm' ),
				'remove_label'     => __( 'Remove background', 'mankai-crm' ),
				'media_title'      => __( 'CTA background', 'mankai-crm' ),
				'media_button'     => __( 'Use image', 'mankai-crm' ),
				'set_button_label' => __( 'Set background', 'mankai-crm' ),
			)
		);
	} else {
		echo '<input type="hidden" name="_mankai_gallery_cta_image" id="mk_gallery_cta_image" value="' . esc_attr( (string) $cta_image ) . '" />';
	}
	echo '</div>';
	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="mk_gallery_cta_eyebrow">' . esc_html__( 'Eyebrow', 'mankai-crm' ) . '</label>';
	echo '<input type="text" id="mk_gallery_cta_eyebrow" name="_mankai_gallery_cta_eyebrow" class="cp-doc-editor-rail__control" value="' . esc_attr( $cta_eyebrow ) . '" placeholder="' . esc_attr__( 'Ready?', 'mankai-crm' ) . '" />';
	echo '</div>';
	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="mk_gallery_cta_heading">' . esc_html__( 'Headline', 'mankai-crm' ) . '</label>';
	echo '<input type="text" id="mk_gallery_cta_heading" name="_mankai_gallery_cta_heading" class="cp-doc-editor-rail__control" value="' . esc_attr( $cta_heading ) . '" placeholder="' . esc_attr__( 'Ready to book?', 'mankai-crm' ) . '" />';
	echo '</div>';
	echo '<div class="mk-portfolio-rail-field-row">';
	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="mk_gallery_cta_text">' . esc_html__( 'Button', 'mankai-crm' ) . '</label>';
	echo '<input type="text" id="mk_gallery_cta_text" name="_mankai_gallery_cta_text" class="cp-doc-editor-rail__control" value="' . esc_attr( $cta_text ) . '" placeholder="' . esc_attr__( 'Book a session', 'mankai-crm' ) . '" />';
	echo '</div>';
	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="mk_gallery_cta_url">' . esc_html__( 'Link', 'mankai-crm' ) . '</label>';
	echo '<input type="url" id="mk_gallery_cta_url" name="_mankai_gallery_cta_url" class="cp-doc-editor-rail__control" value="' . esc_attr( $cta_url ) . '" placeholder="' . esc_attr__( 'https://…', 'mankai-crm' ) . '" />';
	echo '</div>';
	echo '</div>';
	echo '</div>';
}

/**
 * The Page panel's project facts: a label and value pair per row.
 *
 * @param array<string,mixed> $view The editor's values (mankai_website_portfolio_edit_values()).
 * @return void
 */
function mankai_website_portfolio_edit_echo_facts_block( array $view ) {
	$show_facts = $view['show_facts'];
	$facts_rows = $view['facts_rows'];
	$facts_max  = $view['facts_max'];

	echo '<div class="mk-portfolio-rail-block mk-portfolio-rail-facts" id="mk-pf-rail-panel-facts"' . ( $show_facts ? '' : ' hidden' ) . '>';
	echo '<span class="mk-portfolio-rail-block__title">' . esc_html__( 'Project facts', 'mankai-crm' ) . '</span>';
	for ( $mk_pf_fact_i = 0; $mk_pf_fact_i < $facts_max; $mk_pf_fact_i++ ) {
		$mk_pf_fact_row   = $facts_rows[ $mk_pf_fact_i ] ?? array(
			'label' => '',
			'value' => '',
		);
		$mk_pf_fact_label = (string) ( $mk_pf_fact_row['label'] ?? '' );
		$mk_pf_fact_value = (string) ( $mk_pf_fact_row['value'] ?? '' );
		echo '<div class="mk-portfolio-rail-field-row">';
		echo '<div class="cp-doc-editor-rail__field">';
		echo '<label class="cp-doc-editor-rail__label" for="mk_pf_fact_label_' . esc_attr( (string) $mk_pf_fact_i ) . '">' . esc_html__( 'Label', 'mankai-crm' ) . '</label>';
		echo '<input type="text" id="mk_pf_fact_label_' . esc_attr( (string) $mk_pf_fact_i ) . '" name="_mankai_project_facts[' . esc_attr( (string) $mk_pf_fact_i ) . '][label]" class="cp-doc-editor-rail__control" value="' . esc_attr( $mk_pf_fact_label ) . '" placeholder="' . esc_attr__( 'e.g. Location', 'mankai-crm' ) . '" />';
		echo '</div>';
		echo '<div class="cp-doc-editor-rail__field">';
		echo '<label class="cp-doc-editor-rail__label" for="mk_pf_fact_value_' . esc_attr( (string) $mk_pf_fact_i ) . '">' . esc_html__( 'Value', 'mankai-crm' ) . '</label>';
		echo '<input type="text" id="mk_pf_fact_value_' . esc_attr( (string) $mk_pf_fact_i ) . '" name="_mankai_project_facts[' . esc_attr( (string) $mk_pf_fact_i ) . '][value]" class="cp-doc-editor-rail__control" value="' . esc_attr( $mk_pf_fact_value ) . '" placeholder="' . esc_attr__( 'e.g. Austin, TX', 'mankai-crm' ) . '" />';
		echo '</div>';
		echo '</div>';
	}
	echo '</div>';
}

/**
 * The preview canvas: the public page in an iframe, or a note when it has none to preview.
 *
 * @param int $pid The portfolio post ID.
 * @return void
 */
function mankai_website_portfolio_edit_echo_canvas( $pid ) {
	// One preview for every public surface: companion theme or page builder.
	$preview_url = function_exists( 'mankai_website_builder_preview_url' ) ? mankai_website_builder_preview_url( $pid ) : '';
	echo '<main class="cp-doc-editor-canvas mk-portfolio-editor-canvas">';
	echo '<div class="cp-doc-editor-canvas__scroll">';
	echo '<div class="mk-portfolio-editor-sheet">';
	echo '<div class="mk-portfolio-editor-canvas-frame mk-portfolio-editor-preview" data-mk-preview-frame>';
	if ( '' !== $preview_url ) {
		echo '<iframe src="' . esc_url( $preview_url ) . '" title="' . esc_attr__( 'Preview', 'mankai-crm' ) . '"></iframe>';
	} else {
		echo '<p class="cp-website-offering-preview-placeholder">' . esc_html__( 'This portfolio item has no public page to preview.', 'mankai-crm' ) . '</p>';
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
function mankai_website_portfolio_edit_print_script() {
	/* translators: %s: post title */
	$editing_tpl  = __( 'Editing: %s', 'mankai-crm' );
	$untitled_lbl = __( '(Untitled portfolio post)', 'mankai-crm' );
	$saving_lbl   = __( 'Saving…', 'mankai-crm' );
	$save_lbl     = __( 'Save changes', 'mankai-crm' );
	$saved_title  = __( 'Saved', 'mankai-crm' );
	$err_title    = __( 'Error', 'mankai-crm' );
	$generic_err  = __( 'Something went wrong. Please try again.', 'mankai-crm' );
	$ajax_cfg     = array(
		'url'           => admin_url( 'admin-ajax.php' ),
		'action'        => 'mankai_website_save_portfolio',
		'bpStateAction' => 'mankai_website_builder_preview_state',
	);

	mankai_portal_print_script_file(
		'mankai-website-portfolio-editor',
		'assets/js/website-portfolio-editor.js',
		array(
			'mankaiPortfolioEditor' => array(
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
