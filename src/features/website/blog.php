<?php
/**
 * Website Blog list/edit + blog categories (core `post`). Copied from Photography Theme, W7.
 *
 * Forms post to `mankai_website_save_blog_post` / `mankai_website_save_term`. Gutenberg stays
 * on for wp-admin All Posts; MkPortal blog edit uses the classic/TipTap canvas.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/taxonomy-manage-sections.php';
require_once __DIR__ . '/term-requests.php';
require_once __DIR__ . '/blog-edit-sections.php';
require_once __DIR__ . '/blog-save.php';

/**
 * Force classic only while the MkPortal blog editor is the active screen.
 *
 * Does not disable Gutenberg for wp-admin `post.php` / pages.
 *
 * @param bool   $use       Whether to use the block editor.
 * @param string $post_type Post type.
 * @return bool
 */
function mankai_website_use_block_editor_for_post( $use, $post_type ) {
	if ( 'post' === $post_type && ! empty( $GLOBALS['mankai_website_blog_edit_active'] ) ) {
		return false;
	}
	return $use;
}
/**
 * MkPortal blog edit: TinyMCE content iframe styling (clean “document” surface; theme-only).
 *
 * @param array  $settings  TinyMCE settings.
 * @param string $editor_id Editor id (e.g. mk_blog_content).
 * @return array
 */
function mankai_website_blog_tinymce_document_skin( $settings, $editor_id ) {
	if ( empty( $GLOBALS['mankai_website_blog_document_editor'] ) || 'mk_blog_content' !== $editor_id ) {
		return $settings;
	}
	$doc = 'body.mce-content-body#tinymce,body.mce-content-body{background:#fff!important;color:#0f172a!important;font-family:Montserrat,"Segoe UI",system-ui,sans-serif!important;font-size:16px!important;line-height:1.65!important;padding:24px 28px 40px!important;min-height:400px!important;margin:0!important;box-sizing:border-box!important;}body.mce-content-body p{margin:0 0 1em 0;}body.mce-content-body h1,body.mce-content-body h2,body.mce-content-body h3,body.mce-content-body h4{font-weight:700;line-height:1.25;margin:1.1em 0 .4em;color:#0f172a;}body.mce-content-body h1{font-size:1.75em;}body.mce-content-body h2{font-size:1.4em;}body.mce-content-body h3{font-size:1.15em;}body.mce-content-body ul,body.mce-content-body ol{margin:0 0 1em 1.25em;padding:0;}body.mce-content-body blockquote{border-left:3px solid #cbd5e1;margin:1em 0;padding:.25em 0 .25em 1em;color:#475569;}body.mce-content-body a{color:#0f172a;text-decoration:underline;}body.mce-content-body img{max-width:100%;height:auto;}';
	if ( ! empty( $settings['content_style'] ) ) {
		$settings['content_style'] .= ' ' . $doc;
	} else {
		$settings['content_style'] = $doc;
	}
	// Match document template editor: Paragraph + H2/H3 only in format dropdown.
	$settings['block_formats'] = sprintf( '%1$s=p;%2$s=h2;%3$s=h3', __( 'Paragraph', 'mankai-crm' ), __( 'Heading 2', 'mankai-crm' ), __( 'Heading 3', 'mankai-crm' ) );
	return $settings;
}

/**
 * MkPortal blog body: same editor chrome as document templates (teeny, no Quicktags / code tab).
 *
 * @param array  $settings  Editor settings.
 * @param string $editor_id Editor id.
 * @return array
 */
function mankai_website_blog_wp_editor_settings( $settings, $editor_id ) {
	if ( 'mk_blog_content' !== $editor_id ) {
		return $settings;
	}
	$settings['teeny']     = true;
	$settings['quicktags'] = false;
	return $settings;
}

/**
 * Strip teeny second row for MkPortal blog body (single toolbar row, same as documents).
 *
 * @param array  $buttons   Button names.
 * @param string $editor_id Editor id.
 * @return array
 */
function mankai_website_blog_teeny_mce_plugin_buttons( $buttons, $editor_id ) {
	if ( 'mk_blog_content' !== $editor_id ) {
		return $buttons;
	}
	return array();
}

/**
 * Minimal teeny toolbar for MkPortal blog body (parity with document template body).
 *
 * @param array  $buttons   Default teeny button names.
 * @param string $editor_id Editor id.
 * @return array
 */
function mankai_website_blog_teeny_mce_buttons( $buttons, $editor_id ) {
	if ( 'mk_blog_content' !== $editor_id ) {
		return $buttons;
	}
	// Image alignment lives on the floating per-image toolbar (mk-blog-editor.js),
	// so the redundant TinyMCE align buttons are intentionally omitted here.
	return array( 'formatselect', 'bold', 'italic', 'bullist', 'numlist', 'link', 'unlink', 'removeformat' );
}

/**
 * Guarantee WordPress's native image editing view (align/edit/remove + drag) is
 * loaded for the MkPortal blog body, regardless of the WP teeny plugin defaults.
 * This is the single alignment control for images — no custom toolbar is added.
 *
 * @param array  $plugins   TinyMCE plugin slugs for the teeny editor.
 * @param string $editor_id Editor id.
 * @return array
 */
function mankai_website_blog_teeny_mce_plugins( $plugins, $editor_id = '' ) {
	if ( 'mk_blog_content' !== $editor_id ) {
		return $plugins;
	}
	$plugins = is_array( $plugins ) ? $plugins : array();
	foreach ( array( 'image', 'wpeditimage', 'wplink', 'lists' ) as $needed ) {
		if ( ! in_array( $needed, $plugins, true ) ) {
			$plugins[] = $needed;
		}
	}
	return $plugins;
}

/**
 * In-editor styling for the MkPortal blog body: give inserted images a slight
 * rounding and clean alignment so the editor preview matches the front end.
 *
 * @param array  $init      TinyMCE init settings.
 * @param string $editor_id Editor id.
 * @return array
 */
function mankai_website_blog_tinymce_content_style( $init, $editor_id = '' ) {
	if ( 'mk_blog_content' !== $editor_id ) {
		return $init;
	}

	$img_css = 'img{max-width:100%;height:auto;border-radius:8px;}'
		. 'img.aligncenter{display:block;float:none;margin-left:auto;margin-right:auto;}'
		. 'img.alignnone{display:block;float:none;}'
		. 'img.alignleft{float:left;margin:0.2em 1.25em 1em 0;max-width:50%;}'
		. 'img.alignright{float:right;margin:0.2em 0 1em 1.25em;max-width:50%;}'
		. 'figure{margin:1.5em 0;}figure img{margin:0;}'
		. 'figure.alignleft{float:left;margin:0.2em 1.25em 1em 0;max-width:50%;}'
		. 'figure.alignright{float:right;margin:0.2em 0 1em 1.25em;max-width:50%;}'
		. 'figure.aligncenter{margin-left:auto;margin-right:auto;}'
		. 'figcaption{text-align:center;font-size:.85em;color:#64748b;margin-top:.4em;}'
		// WYSIWYG parity for the inline gallery block.
		. '.mk-blog-gallery{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:1.5em 0;clear:both;}'
		. '.mk-blog-gallery--cols-2{grid-template-columns:repeat(2,1fr);}'
		. '.mk-blog-gallery--cols-4{grid-template-columns:repeat(4,1fr);}'
		. '.mk-blog-gallery__item{margin:0;border-radius:8px;overflow:hidden;}'
		. '.mk-blog-gallery__item img{display:block;width:100%;aspect-ratio:1/1;object-fit:cover;margin:0;border-radius:8px;}'
		// Keep section headings below floated media so the editor mirrors the front end.
		. 'h2,h3{clear:both;}'
		. '.mk-blog-clear{clear:both;height:0;margin:0;}';

	$existing              = isset( $init['content_style'] ) ? (string) $init['content_style'] : '';
	$init['content_style'] = trim( $existing . ' ' . $img_css );

	return $init;
}

/**
 * Enqueue blog editor + Filebase assets on wp_footer (MkPortal renders before footer).
 */
function mankai_website_enqueue_blog_edit_footer_assets() {
	if ( empty( $GLOBALS['mankai_website_blog_edit_active'] ) ) {
		return;
	}

	if ( function_exists( 'mankai_enqueue_filebase_media_stack' ) ) {
		mankai_enqueue_filebase_media_stack();
	} elseif ( function_exists( 'wp_enqueue_media' ) ) {
		wp_enqueue_media();
	}

	$deps = array( 'jquery' );
	$tt   = 'assets/js/cp-doc-tiptap-editor.js';
	$base = defined( 'MANKAI_PORTAL_FILE' ) ? MANKAI_PORTAL_FILE : '';
	$path = ( $base && function_exists( 'plugin_dir_path' ) ) ? plugin_dir_path( $base ) . $tt : '';
	if ( $base && $path && is_readable( $path ) ) {
		$ver = ( defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '1' ) . '.' . (string) filemtime( $path );
		wp_enqueue_script(
			'mankai-doc-tiptap-editor',
			plugins_url( $tt, $base ),
			array(),
			$ver,
			true
		);
		$deps[] = 'mankai-doc-tiptap-editor';
	} elseif ( function_exists( 'mankai_portal_enqueue_tiptap_editor_script' ) && mankai_portal_enqueue_tiptap_editor_script() ) {
		$deps[] = 'mankai-doc-tiptap-editor';
	}

	$rel = 'assets/js/cp-website-blog-editor.js';
	$ver = function_exists( 'mankai_portal_get_asset_version' )
		? mankai_portal_get_asset_version( $rel, defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '' )
		: ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : false );
	wp_enqueue_script(
		'mankai-website-blog-picker',
		trailingslashit( defined( 'MANKAI_PORTAL_URL' ) ? MANKAI_PORTAL_URL : '' ) . $rel,
		$deps,
		$ver,
		true
	);
	wp_localize_script(
		'mankai-website-blog-picker',
		'mankaiBlogEditor',
		array(
			'galleryColumns' => 3,
			'i18n'           => array(
				'addImage'          => __( 'Add image', 'mankai-crm' ),
				'pickerTitle'       => __( 'Select images', 'mankai-crm' ),
				'galleryTitle'      => __( 'Select images for the gallery', 'mankai-crm' ),
				'insert'            => __( 'Insert', 'mankai-crm' ),
				'alignLeft'         => __( 'Align left (wrap text)', 'mankai-crm' ),
				'alignCenter'       => __( 'Center', 'mankai-crm' ),
				'alignRight'        => __( 'Align right (wrap text)', 'mankai-crm' ),
				'alignNone'         => __( 'Full width', 'mankai-crm' ),
				'imageToolbarLabel' => __( 'Image alignment', 'mankai-crm' ),
			),
		)
	);
}

/**
 * MkPortal: blog post edit — full-width meta boxes + TinyMCE for content.
 *
 * @param \WP_Post $post     Post object.
 * @param string   $list_url Back link.
 */
function mankai_website_render_blog_post_edit( $post, $list_url ) {
	if ( ! ( $post instanceof WP_Post ) ) {
		return;
	}

	$GLOBALS['mankai_website_blog_edit_active'] = true;

	$view     = mankai_website_blog_edit_values( $post, $list_url );
	$back_url = $view['back_url'];
	$save_url = $view['save_url'];
	$pid      = $view['pid'];

	$use_shell_cmd_bar = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_set_context_command_bar' );
	if ( $use_shell_cmd_bar ) {
		mankai_website_register_blog_edit_shell_command_bar( $post, $back_url );
	}

	echo '<div class="wrap admin-page-layout cp-admin-wrap mk-theme-cpt-edit mk-theme-cpt-wrap mk-theme-cpt-wrap--website-blog mk-theme-cpt-wrap--blog mk-blog-editor-page cp-doc-editor-page cp-sv-form-shell">';
	echo '<form method="post" action="' . esc_url( $save_url ) . '" class="cp-doc-editor-form mk-blog-editor-form" id="cp-website-blog-form"' . mankai_portal_unsaved_guard_ajax_form_attrs() . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_unsaved_guard_attrs().
	wp_nonce_field( 'mankai_website_blog_save', 'cp_website_blog_nonce' );
	echo '<input type="hidden" name="action" value="mankai_website_save_blog_post" />';
	echo '<input type="hidden" name="post_id" value="' . esc_attr( (string) $pid ) . '" />';

	mankai_website_blog_edit_echo_page_head( $use_shell_cmd_bar, $back_url );

	echo '<div class="cp-doc-editor-shell mk-blog-editor-shell">';

	mankai_website_blog_edit_open_rail();
	mankai_website_blog_edit_echo_details_panel( $view );
	mankai_website_blog_edit_echo_taxonomy_panel( $view );
	mankai_website_blog_edit_echo_meta_panel( $view );

	echo '</aside>';

	mankai_website_blog_edit_echo_canvas( $view );

	echo '</div>'; // shell
	echo '</form>';

	mankai_website_blog_edit_print_script( $view['st_opts'] );

	echo '</div>';
}

/**
 * Default datetime-local value for the blog schedule field.
 *
 * @param \WP_Post|null $post Post when editing; null for new defaults.
 * @return string Y-m-d\TH:i in site timezone.
 */
function mankai_website_blog_default_schedule_local( $post = null ) {
	$tz = wp_timezone();
	if ( $post instanceof WP_Post && 'future' === $post->post_status && ! empty( $post->post_date ) && '0000-00-00 00:00:00' !== $post->post_date ) {
		$pdt = date_create_immutable( $post->post_date, $tz );
		if ( $pdt instanceof DateTimeImmutable ) {
			return $pdt->format( 'Y-m-d\TH:i' );
		}
	}
	$soon = ( new DateTimeImmutable( 'now', $tz ) )->modify( '+1 hour' );
	return $soon instanceof DateTimeImmutable ? $soon->format( 'Y-m-d\TH:i' ) : gmdate( 'Y-m-d\TH:i', time() + HOUR_IN_SECONDS );
}

/**
 * Parse a datetime-local value into local + GMT MySQL datetimes (site timezone).
 *
 * @param string $raw Raw `Y-m-d\TH:i` (or with seconds) value.
 * @return array{local:string,gmt:string}|\WP_Error
 */
function mankai_website_blog_parse_schedule_datetime( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return new WP_Error( 'schedule_required', __( 'Pick a publish date and time.', 'mankai-crm' ) );
	}
	$raw = str_replace( ' ', 'T', $raw );
	$tz  = wp_timezone();
	$dt  = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $raw, $tz );
	if ( ! ( $dt instanceof DateTimeImmutable ) ) {
		$dt = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i:s', $raw, $tz );
	}
	if ( ! ( $dt instanceof DateTimeImmutable ) ) {
		return new WP_Error( 'schedule_invalid', __( 'That publish date and time is not valid.', 'mankai-crm' ) );
	}
	$now = new DateTimeImmutable( 'now', $tz );
	if ( $dt <= $now ) {
		return new WP_Error( 'schedule_past', __( 'Pick a future date and time.', 'mankai-crm' ) );
	}
	$local = $dt->format( 'Y-m-d H:i:s' );
	return array(
		'local' => $local,
		'gmt'   => get_gmt_from_date( $local ),
	);
}

/**
 * Persist blog post fields from the current request.
 * Caller must verify nonce and capabilities.
 *
 * @param int $post_id Post ID.
 * @return true|\WP_Error
 */
function mankai_website_persist_blog_from_request( $post_id ) {
	$kinds = array(
		'html' => array( 'post_content', '_mankai_session_story', '_mankai_gallery_description' ),
		'url'  => array( '_mankai_nudge_cta_url', '_mankai_gallery_cta_url' ),
	);
	return mankai_website_save_blog_post( $post_id, mankai_request_post_all( $kinds ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in mankai_website_handle_save_blog_post().
}

/**
 * Save blog post from MkPortal form (classic admin-post redirect).
 */
function mankai_website_handle_save_blog_post() {
	if ( ! isset( $_POST['cp_website_blog_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cp_website_blog_nonce'] ) ), 'mankai_website_blog_save' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'mankai-crm' ) );
	}
	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
	$result  = mankai_website_persist_blog_from_request( $post_id );
	if ( is_wp_error( $result ) ) {
		wp_die( esc_html( $result->get_error_message() ) );
	}

	$redirect = mankai_website_blog_posts_url(
		array(
			'mk_post'  => $post_id,
			'mk_saved' => '1',
		)
	);
	wp_safe_redirect( $redirect );
	exit;
}

/**
 * AJAX save for the full-page blog editor (no full reload).
 */
function mankai_website_ajax_save_blog_post() {
	if ( ! isset( $_POST['cp_website_blog_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cp_website_blog_nonce'] ) ), 'mankai_website_blog_save' ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'Security check failed.', 'mankai-crm' ),
			),
			403
		);
	}

	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
	$result  = mankai_website_persist_blog_from_request( $post_id );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error(
			array(
				'message' => $result->get_error_message(),
			),
			403
		);
	}

	$title = get_the_title( $post_id );
	if ( '' === trim( (string) $title ) ) {
		$title = __( '(Untitled post)', 'mankai-crm' );
	}
	$post = get_post( $post_id );

	$status       = get_post_status( $post_id );
	$schedule_val = '';
	if ( $post instanceof WP_Post && 'future' === $status ) {
		$schedule_val = mankai_website_blog_default_schedule_local( $post );
	}

	wp_send_json_success(
		array(
			'post_id'      => $post_id,
			'title'        => $title,
			'slug'         => $post instanceof WP_Post ? (string) $post->post_name : '',
			'status'       => $status,
			'schedule'     => $schedule_val,
			'scheduled_at' => mankai_website_blog_scheduled_at_label( $post_id ),
			'message'      => __( 'Saved successfully.', 'mankai-crm' ),
		)
	);
}

/*
 * ------------------------------------------------------------ A6-06: Trash view
 *
 * Retired. The Blog-only "Trash (N)" link plus its one-off restore handler
 * (cp_website_blog_trash_count/_url/_restore_post_url, cp_website_handle_restore_blog_post,
 * cp_website_render_blog_trash_view) are replaced by the generic Archives screen
 * in features/website/archives.php, which serves Portfolio, Offerings, and Blog
 * from one renderer and additionally keeps deleted rows out of WordPress core's
 * EMPTY_TRASH_DAYS purge. The old `?cp_view=trash` URL still resolves — see
 * src/app/old-links/website-lists.php — so existing bookmarks land on Archives.
 */

/**
 * MkPortal: shell command bar for blog post edit (project-edit / testimonial-edit parity).
 *
 * @param \WP_Post $post     Post being edited.
 * @param string   $list_url Blog posts list URL.
 */
function mankai_website_register_blog_edit_shell_command_bar( $post, $list_url ) {
	if ( ! ( $post instanceof WP_Post ) ) {
		return;
	}
	if ( ! defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) || ! MANKAI_ADMIN_PORTAL_ACTIVE || ! function_exists( 'mankai_admin_portal_set_context_command_bar' ) ) {
		return;
	}

	$list_url = (string) $list_url;
	$pid      = (int) $post->ID;
	$t        = trim( (string) get_the_title( $post ) );
	if ( '' === $t ) {
		$t = __( '(Untitled post)', 'mankai-crm' );
	}
	$heading = sprintf(
		/* translators: %s: post title */
		__( 'Editing: %s', 'mankai-crm' ),
		$t
	);

	ob_start();

	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--has-mobile-action-sheet cp-ap-context-command-bar--website-blog-edit" id="cp-ap-context-command-bar" data-cp-shell-context="website-blog-edit" data-cp-entity-type="post" data-cp-entity-id="' . esc_attr( (string) $pid ) . '">';
	echo '<div class="cp-ap-context-command-bar__inner">';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left">';
	echo '<a href="' . esc_url( $list_url ) . '" class="cp-ap-context-command-bar__back" aria-label="' . esc_attr__( 'Cancel and go back', 'mankai-crm' ) . '">';
	echo '<span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>';
	echo '<span class="cp-ap-context-command-bar__back-label"><span class="cp-ap-context-command-bar__back-text cp-ap-context-command-bar__back-text--full">' . esc_html__( 'Cancel and go back', 'mankai-crm' ) . '</span><span class="cp-ap-context-command-bar__back-text cp-ap-context-command-bar__back-text--short">' . esc_html__( 'Cancel', 'mankai-crm' ) . '</span></span></a>';
	echo '</div>';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading" role="status">';
	echo '<span class="cp-ap-context-command-bar__edit-heading-text">' . esc_html( $heading ) . '</span>';
	echo '</div>';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right">';
	echo '<button type="submit" form="cp-website-blog-form" class="crm-btn crm-btn--success cp-ap-context-command-bar__save-cta">';
	echo '<span class="dashicons dashicons-saved" aria-hidden="true"></span><span class="cp-ap-context-command-bar__label">' . esc_html__( 'Save changes', 'mankai-crm' ) . '</span></button>';
	echo '</div>';

	echo '</div></div>';

	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_work_mode_script' ) ) {
		mankai_admin_portal_echo_context_command_bar_work_mode_script();
	}

	mankai_admin_portal_set_context_command_bar( ob_get_clean() );
}

/**
 * Blog posts (post): the editor page. The list is drawn by the browser (the route is retired), so this prints the editor of `mk_post` when the editor is not.
 */
function mankai_website_render_blog_posts_page() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		echo '<div class="wrap cp-admin-wrap admin-page-layout mk-theme-cpt-wrap mk-theme-cpt-wrap--website-blog"><div class="crm-card"><div class="crm-card__body"><p>' . esc_html__( 'You do not have permission to manage posts.', 'mankai-crm' ) . '</p></div></div></div>';
		return;
	}

	$list_url = mankai_website_blog_posts_url( mankai_website_cpt_list_context_query( mankai_website_cpt_list_get_filter_state() ) );

	$mk_post = isset( $_GET['mk_post'] ) ? absint( wp_unslash( $_GET['mk_post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $mk_post > 0 ) {
		$post = get_post( $mk_post );
		if ( $post && 'post' === $post->post_type && current_user_can( 'edit_post', $mk_post ) ) {
			mankai_website_render_blog_post_edit( $post, $list_url );
			return;
		}
		echo '<div class="wrap cp-admin-wrap admin-page-layout mk-theme-cpt-wrap mk-theme-cpt-wrap--website-blog"><div class="crm-card"><div class="crm-card__body"><p>' . esc_html__( 'Post not found or you cannot edit it.', 'mankai-crm' ) . '</p>';
		echo '<p><a href="' . esc_url( $list_url ) . '" class="crm-link-action">' . esc_html__( 'Back to list', 'mankai-crm' ) . '</a></p></div></div></div>';
		return;
	}


	mankai_app_retired_page(); // The list is the browser's: the door gets here only for an editor address.
}

/**
 * Route callback registered in routes.php.
 */
function mankai_website_render_blog_page() {
	mankai_website_render_blog_posts_page();
}

/**
 * Convert MkPortal `.mk-blog-gallery` chrome to a core `[gallery]` shortcode
 * so the public post is styled by the host theme.
 *
 * @param string $content Post HTML.
 * @return string
 */
function mankai_website_blog_public_gallery_markup( $content ) {
	if ( ! is_string( $content ) || '' === $content || false === strpos( $content, 'mk-blog-gallery' ) ) {
		return $content;
	}
	return (string) preg_replace_callback(
		'/<div\b[^>]*\bmk-blog-gallery\b[^>]*>.*?<\/div>/is',
		static function ( $match ) {
			$html = isset( $match[0] ) ? (string) $match[0] : '';
			$cols = 3;
			if ( preg_match( '/mk-blog-gallery--cols-(\d+)/', $html, $cm ) ) {
				$n = (int) $cm[1];
				if ( $n >= 1 && $n <= 9 ) {
					$cols = $n;
				}
			}
			$ids = array();
			if ( preg_match_all( '/wp-image-(\d+)/', $html, $im ) ) {
				foreach ( $im[1] as $id ) {
					$id = (int) $id;
					if ( $id > 0 ) {
						$ids[] = $id;
					}
				}
			}
			$ids = array_values( array_unique( $ids ) );
			if ( ! $ids ) {
				return $html;
			}
			return '[gallery ids="' . implode( ',', $ids ) . '" columns="' . $cols . '"]';
		},
		$content
	);
}

add_filter( 'the_content', 'mankai_website_blog_public_gallery_markup', 8 );
add_filter( 'use_block_editor_for_post_type', 'mankai_website_use_block_editor_for_post', 10, 2 );
add_filter( 'tiny_mce_before_init', 'mankai_website_blog_tinymce_document_skin', 20, 2 );
add_filter( 'wp_editor_settings', 'mankai_website_blog_wp_editor_settings', 10, 2 );
add_filter( 'teeny_mce_plugin_buttons', 'mankai_website_blog_teeny_mce_plugin_buttons', 10, 2 );
add_filter( 'teeny_mce_buttons', 'mankai_website_blog_teeny_mce_buttons', 10, 2 );
add_filter( 'teeny_mce_plugins', 'mankai_website_blog_teeny_mce_plugins', 10, 2 );
add_filter( 'tiny_mce_before_init', 'mankai_website_blog_tinymce_content_style', 10, 2 );
add_filter( 'teeny_mce_before_init', 'mankai_website_blog_tinymce_content_style', 10, 2 );
add_action( 'wp_footer', 'mankai_website_enqueue_blog_edit_footer_assets', 5 );
add_action( 'admin_footer', 'mankai_website_enqueue_blog_edit_footer_assets', 5 );
add_action( 'admin_post_mankai_website_save_blog_post', 'mankai_website_handle_save_blog_post' );
add_action( 'wp_ajax_mankai_website_save_blog_post', 'mankai_website_ajax_save_blog_post' );
