<?php
/**
 * Website Portfolio list/edit + portfolio categories (mankai_portfolio).
 * Copied from Photography Theme, W8. Not client proofing galleries.
 * The editor canvas iframes the real public page via builder-preview.php.
 *
 * Forms post to `mankai_website_save_portfolio`. Meta `_mankai_gallery_images` stays a
 * CSV of attachment IDs. Session type checkboxes stay on the editor.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/portfolio-edit-sections.php';
require_once __DIR__ . '/portfolio-save.php';

/**
 * Persist portfolio edit fields from the current request.
 * Caller must verify nonce and capabilities.
 *
 * @param int $post_id Portfolio post ID.
 * @return true|\WP_Error
 */
function mankai_website_persist_portfolio_from_request( $post_id ) {
	$kinds = array(
		'html' => array( 'post_content', '_mankai_session_story', '_mankai_gallery_description' ),
		'url'  => array( '_mankai_nudge_cta_url', '_mankai_gallery_cta_url' ),
	);
	return mankai_website_save_portfolio( $post_id, mankai_request_post_all( $kinds ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in mankai_website_handle_save_portfolio().
}

/**
 * Theme booking-banner fields belong on the companion theme's single.
 * Hide them in any-theme / page-builder mode, and when this gallery itself
 * is an Elementor document. Installing Elementor is not enough — the
 * photography theme still renders its own CTA until Elementor owns the page.
 *
 * @param int $post_id Portfolio post ID.
 * @return bool
 */
function mankai_website_portfolio_theme_cta_visible( $post_id = 0 ) {
	if ( ! function_exists( 'mankai_website_legacy_theme_mode' ) || ! mankai_website_legacy_theme_mode() ) {
		return false;
	}
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return true;
	}
	$mode = (string) get_post_meta( $post_id, '_elementor_edit_mode', true );
	if ( 'builder' !== $mode ) {
		return true;
	}
	$data = get_post_meta( $post_id, '_elementor_data', true );
	if ( is_array( $data ) ) {
		$data = wp_json_encode( $data );
	}
	$data = trim( (string) $data );
	return ( '' === $data || '[]' === $data );
}

/**
 * Push a per-gallery CTA background into the theme's booking-nudge override.
 * The single template already sets copy; the theme reads `background` from
 * the same `$GLOBALS['mankai_cta_override']` bag before the footer banner.
 */
function mankai_website_portfolio_apply_cta_background_override() {
	if ( ! function_exists( 'is_singular' ) || ! is_singular( 'mankai_portfolio' ) ) {
		return;
	}
	$post_id = function_exists( 'get_queried_object_id' ) ? (int) get_queried_object_id() : 0;
	if ( $post_id < 1 ) {
		return;
	}
	$img_id = absint( get_post_meta( $post_id, '_mankai_gallery_cta_image', true ) );
	if ( ! $img_id ) {
		return;
	}
	$url = wp_get_attachment_image_url( $img_id, 'full' );
	if ( ! $url ) {
		return;
	}
	if ( ! isset( $GLOBALS['mankai_cta_override'] ) || ! is_array( $GLOBALS['mankai_cta_override'] ) ) {
		$GLOBALS['mankai_cta_override'] = array();
	}
	$GLOBALS['mankai_cta_override']['background'] = $url;
}

/**
 * Save public gallery from MkPortal form (classic admin-post redirect).
 */
function mankai_website_handle_save_portfolio() {
	if ( ! isset( $_POST['cp_website_portfolio_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cp_website_portfolio_nonce'] ) ), 'mankai_website_portfolio_save' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'mankai-crm' ) );
	}
	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
	$result  = mankai_website_persist_portfolio_from_request( $post_id );
	if ( is_wp_error( $result ) ) {
		wp_die( esc_html( $result->get_error_message() ) );
	}

	$redirect = mankai_website_public_galleries_url(
		array(
			'mk_post'  => $post_id,
			'mk_saved' => '1',
		)
	);
	wp_safe_redirect( $redirect );
	exit;
}

/**
 * AJAX save for the full-page portfolio editor (no full reload).
 */
function mankai_website_ajax_save_portfolio() {
	if ( ! isset( $_POST['cp_website_portfolio_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cp_website_portfolio_nonce'] ) ), 'mankai_website_portfolio_save' ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'Security check failed.', 'mankai-crm' ),
			),
			403
		);
	}

	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
	$result  = mankai_website_persist_portfolio_from_request( $post_id );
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
		$title = __( '(Untitled portfolio post)', 'mankai-crm' );
	}

	wp_send_json_success(
		array(
			'post_id'    => $post_id,
			'title'      => $title,
			'status'     => get_post_status( $post_id ),
			'message'    => __( 'Saved successfully.', 'mankai-crm' ),
			'previewUrl' => function_exists( 'mankai_website_builder_preview_url' ) ? mankai_website_builder_preview_url( $post_id ) : '',
		)
	);
}

/**
 * Enqueue Filebase / media / sortable on the MkPortal portfolio editor.
 */
function mankai_website_enqueue_portfolio_edit_footer_assets() {
	if ( empty( $GLOBALS['mankai_website_portfolio_edit_active'] ) ) {
		return;
	}

	if ( function_exists( 'mankai_enqueue_filebase_media_stack' ) ) {
		mankai_enqueue_filebase_media_stack();
	} elseif ( function_exists( 'wp_enqueue_media' ) ) {
		wp_enqueue_media();
	}
	if ( function_exists( 'wp_enqueue_script' ) ) {
		wp_enqueue_script( 'jquery-ui-sortable' );
	}
}

/**
 * Print gallery/sortable JS after wp.media and jQuery are available.
 */
function mankai_website_portfolio_footer_gallery_scripts() {
	$post_id = 0;
	if ( ! empty( $GLOBALS['mankai_website_portfolio_edit_post_id'] ) ) {
		$post_id = (int) $GLOBALS['mankai_website_portfolio_edit_post_id'];
	}
	if ( ! $post_id ) {
		return;
	}
	mankai_website_portfolio_print_gallery_sortable_scripts();
}

/**
 * Inline scripts for sortable gallery (admin or MkPortal edit).
 */
function mankai_website_portfolio_print_gallery_sortable_scripts() {
	mankai_portal_print_script_file(
		'mankai-website-portfolio-gallery',
		'assets/js/website-portfolio-gallery.js',
		array(
			'mankaiPortfolioGallery' => array(
				'i18n' => array(
					'remove'      => esc_attr__( 'Remove', 'mankai-crm' ),
					'removeImage' => esc_attr__( 'Remove image', 'mankai-crm' ),
					'pickTitle'   => __( 'Select Gallery Images', 'mankai-crm' ),
					'pickButton'  => __( 'Add to Gallery', 'mankai-crm' ),
				),
			),
		)
	);
}

/**
 * Session type taxonomy checkboxes (mankai_session_type).
 *
 * @param int $post_id Post ID.
 */
function mankai_website_render_session_type_checkboxes( $post_id ) {
	$post_id = absint( $post_id );
	$terms   = get_terms(
		array(
			'taxonomy'   => 'mankai_session_type',
			'hide_empty' => false,
		)
	);
	if ( is_wp_error( $terms ) || empty( $terms ) ) {
		echo '<p class="cp-doc-editor-rail__hint">' . esc_html__( 'No session types defined yet.', 'mankai-crm' ) . '</p>';
		return;
	}
	$assigned = wp_get_post_terms( $post_id, 'mankai_session_type', array( 'fields' => 'ids' ) );
	if ( is_wp_error( $assigned ) ) {
		$assigned = array();
	}
	echo '<div class="mk-session-rail-checkboxes" role="group">';
	foreach ( $terms as $term ) {
		if ( ! ( $term instanceof WP_Term ) ) {
			continue;
		}
		$id = 'mk_tax_st_' . $term->term_id;
		echo '<label class="mk-session-rail-check" for="' . esc_attr( $id ) . '">';
		echo '<input type="checkbox" name="tax_mankai_session_type[]" id="' . esc_attr( $id ) . '" value="' . esc_attr( (string) $term->term_id ) . '" ' . checked( in_array( $term->term_id, $assigned, true ), true, false ) . ' />';
		echo '<span class="mk-session-rail-check__text">' . esc_html( $term->name ) . '</span>';
		echo '</label>';
	}
	echo '</div>';
}

/**
 * MkPortal: edit screen for a public gallery (portfolio).
 *
 * @param \WP_Post $post Post object.
 */
function mankai_website_render_portfolio_edit( $post ) {
	if ( ! ( $post instanceof WP_Post ) ) {
		return;
	}

	// Gallery sortable JS prints on wp_footer (inline scripts run too early in MkPortal).
	$GLOBALS['mankai_website_portfolio_edit_post_id'] = (int) $post->ID;
	$GLOBALS['mankai_website_portfolio_edit_active']  = true;

	$view     = mankai_website_portfolio_edit_values( $post );
	$back_url = $view['back_url'];
	$save_url = $view['save_url'];
	$pid      = $view['pid'];

	$use_shell_cmd_bar = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_set_context_command_bar' );
	if ( $use_shell_cmd_bar ) {
		mankai_website_register_portfolio_edit_shell_command_bar( $post, $back_url );
	}

	echo '<div class="wrap admin-page-layout cp-admin-wrap mk-theme-cpt-edit mk-theme-cpt-wrap mk-theme-cpt-wrap--website-public-galleries mk-theme-cpt-wrap--portfolio mk-portfolio-editor-page cp-doc-editor-page cp-sv-form-shell">';
	echo '<form method="post" action="' . esc_url( $save_url ) . '" class="cp-doc-editor-form mk-portfolio-editor-form" id="cp-website-portfolio-form"' . mankai_portal_unsaved_guard_ajax_form_attrs() . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_unsaved_guard_attrs().
	wp_nonce_field( 'mankai_website_portfolio_save', 'cp_website_portfolio_nonce' );
	echo '<input type="hidden" name="action" value="mankai_website_save_portfolio" />';
	echo '<input type="hidden" name="post_id" value="' . esc_attr( (string) $pid ) . '" />';

	mankai_website_portfolio_edit_echo_page_head( $use_shell_cmd_bar, $back_url );

	echo '<div class="cp-doc-editor-shell mk-portfolio-editor-shell">';

	mankai_website_portfolio_edit_open_rail();
	mankai_website_portfolio_edit_echo_details_panel( $view );
	mankai_website_portfolio_edit_echo_gallery_panel( $view );
	mankai_website_portfolio_edit_echo_copy_panel( $view );

	echo '</aside>';

	mankai_website_portfolio_edit_echo_canvas( $pid );

	echo '</div>'; // shell

	echo '</form>';

	mankai_website_portfolio_edit_print_script();

	echo '</div>';
}

/**
 * MkPortal: shell command bar for portfolio post edit (blog-edit / project-edit parity).
 *
 * @param \WP_Post $post     Post being edited.
 * @param string   $list_url Portfolio list URL.
 */
function mankai_website_register_portfolio_edit_shell_command_bar( $post, $list_url ) {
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
		$t = __( '(Untitled portfolio post)', 'mankai-crm' );
	}
	$heading = sprintf(
		/* translators: %s: post title */
		__( 'Editing: %s', 'mankai-crm' ),
		$t
	);

	ob_start();

	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--has-mobile-action-sheet cp-ap-context-command-bar--website-public-galleries-edit" id="cp-ap-context-command-bar" data-cp-shell-context="website-public-galleries-edit" data-cp-entity-type="post" data-cp-entity-id="' . esc_attr( (string) $pid ) . '">';
	echo '<div class="cp-ap-context-command-bar__inner">';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left">';
	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_back_link' ) ) {
		mankai_admin_portal_echo_context_command_bar_back_link(
			array(
				'url' => $list_url,
			)
		);
	}
	echo '</div>';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading" role="status">';
	echo '<span class="cp-ap-context-command-bar__edit-heading-text">' . esc_html( $heading ) . '</span>';
	echo '</div>';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right">';
	if ( function_exists( 'mankai_website_render_offering_design_button' ) ) {
		mankai_website_render_offering_design_button();
	}
	/**
	 * Fires in the portfolio editor's command bar, before Save changes.
	 *
	 * @param int $pid Portfolio post ID.
	 */
	do_action( 'mankai_website_portfolio_edit_command_bar_actions', $pid );
	echo '<button type="submit" form="cp-website-portfolio-form" class="crm-btn crm-btn--success cp-ap-context-command-bar__save-cta">';
	echo '<span class="dashicons dashicons-saved" aria-hidden="true"></span><span class="cp-ap-context-command-bar__label">' . esc_html__( 'Save changes', 'mankai-crm' ) . '</span></button>';
	echo '</div>';

	echo '</div></div>';

	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_work_mode_script' ) ) {
		mankai_admin_portal_echo_context_command_bar_work_mode_script();
	}

	mankai_admin_portal_set_context_command_bar( ob_get_clean() );
}

/**
 * Public galleries (mankai_portfolio).
 */
function mankai_website_render_portfolio_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		echo '<div class="wrap cp-admin-wrap admin-page-layout mk-theme-cpt-wrap mk-theme-cpt-wrap--website-public-galleries"><div class="crm-card"><div class="crm-card__body"><p>' . esc_html__( 'You do not have permission to manage galleries.', 'mankai-crm' ) . '</p></div></div></div>';
		return;
	}

	$mk_post = isset( $_GET['mk_post'] ) ? absint( wp_unslash( $_GET['mk_post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $mk_post > 0 ) {
		$post = get_post( $mk_post );
		if ( $post && 'mankai_portfolio' === $post->post_type && current_user_can( 'edit_post', $mk_post ) ) {
			mankai_website_render_portfolio_edit( $post );
			return;
		}
		echo '<div class="wrap cp-admin-wrap admin-page-layout mk-theme-cpt-wrap mk-theme-cpt-wrap--website-public-galleries"><div class="crm-card"><div class="crm-card__body"><p>' . esc_html__( 'Gallery not found or you cannot edit it.', 'mankai-crm' ) . '</p>';
		echo '<p><a href="' . esc_url( mankai_website_public_galleries_url() ) . '" class="crm-link-action">' . esc_html__( 'Back to list', 'mankai-crm' ) . '</a></p></div></div></div>';
		return;
	}

	mankai_app_retired_page(); // The list is the browser's: the door gets here only for an editor address.
}

add_action( 'wp_footer', 'mankai_website_enqueue_portfolio_edit_footer_assets', 5 );
add_action( 'admin_footer', 'mankai_website_enqueue_portfolio_edit_footer_assets', 5 );
add_action( 'wp_footer', 'mankai_website_portfolio_footer_gallery_scripts', 99 );
add_action( 'admin_footer', 'mankai_website_portfolio_footer_gallery_scripts', 99 );
add_action( 'get_footer', 'mankai_website_portfolio_apply_cta_background_override', 1 );
add_action( 'admin_post_mankai_website_save_portfolio', 'mankai_website_handle_save_portfolio' );
add_action( 'wp_ajax_mankai_website_save_portfolio', 'mankai_website_ajax_save_portfolio' );
