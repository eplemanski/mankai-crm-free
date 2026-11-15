<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/start-choice.php';
require_once __DIR__ . '/list-filters.php';
require_once __DIR__ . '/locked-entity.php';
require_once __DIR__ . '/save.php';

/**
 * The document templates route's PHP page: the editor (new or existing template), or a module's own surface. The hub is a
 * retired page (the browser draws it), so a request that resolves to it ends in the retired card.
 */
function mankai_portal_admin_document_templates_page() {
	if ( ! function_exists( 'mankai_portal_user_can_manage_document_templates' ) || ! mankai_portal_user_can_manage_document_templates() ) {
		return;
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display and routing flags from the URL; nothing is saved here.
	$categories = mankai_portal_doc_get_categories();
	$macros     = mankai_portal_doc_get_builtin_macros();
	$saved      = isset( $_GET['cp_portal_doc_saved'] );
	$deleted    = isset( $_GET['cp_portal_doc_deleted'] );

	$editing  = false;
	$edit_tpl = null;
	if ( ! empty( $_GET['edit'] ) ) {
		$edit_id  = sanitize_key( wp_unslash( (string) $_GET['edit'] ) );
		$edit_tpl = mankai_portal_doc_get_template( $edit_id );
		if ( $edit_tpl ) {
			$editing = true;
		}
	}

	$surface = function_exists( 'mankai_portal_doc_templates_resolve_surface' )
		? mankai_portal_doc_templates_resolve_surface( $_GET, $editing )
		: ( $editing ? 'edit' : 'hub' );

	if ( 'hub' === $surface ) {
		mankai_app_retired_page(); // The list has no PHP page (src/app/retired.php).
		return;
	}

	$is_module_surface = ! in_array( $surface, array( 'edit', 'new' ), true );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	$locked_entity = function_exists( 'mankai_portal_doc_locked_entity_from_request' ) ? mankai_portal_doc_locked_entity_from_request() : null;
	$hub_qargs     = array();
	if ( $locked_entity ) {
		$hub_qargs['cp_doc_entity'] = (string) $locked_entity['id'];
	}
	$page_url = mankai_admin_portal_url( 'doc-templates', $hub_qargs );

	$doc_page_classes = 'wrap cp-doc-page';
	if ( $is_module_surface ) {
		/**
		 * Filters the page classes of a module's own documents surface.
		 *
		 * @param string $classes Classes after the shared ones.
		 * @param string $surface The module's surface.
		 */
		$doc_page_classes .= ' admin-page-layout cp-admin-wrap ' . trim( (string) apply_filters( 'mankai_portal_doc_templates_surface_classes', '', $surface ) );
	} else {
		$doc_page_classes .= ' cp-doc-editor-page cp-pe-wrap cp-pe-edit cp-pe-edit-app cp-sv-form-shell';
	}
	$doc_guard = ! $is_module_surface;
	echo '<div class="' . esc_attr( $doc_page_classes ) . '"' . ( $doc_guard ? ' data-cp-unsaved-guard="1"' : '' ) . '>';

	if ( $saved ) {
		echo '<div class="cp-doc-toast cp-doc-toast--success cp-admin-notice cp-admin-notice--success" role="status"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg> ' . esc_html__( 'Template saved.', 'mankai-crm' ) . '</div>';
	}
	if ( $deleted ) {
		echo '<div class="cp-doc-toast cp-admin-notice cp-admin-notice--info" role="status"><span class="dashicons dashicons-info" aria-hidden="true"></span> ' . esc_html__( 'Template deleted.', 'mankai-crm' ) . '</div>';
	}

	if ( $is_module_surface ) {
		/**
		 * Draws a module's own documents surface (one it answered through mankai_portal_doc_templates_surface).
		 *
		 * @param string                   $surface       The surface.
		 * @param string                   $page_url      Documents hub URL.
		 * @param array<string,mixed>|null $locked_entity Locked session context.
		 */
		do_action( 'mankai_portal_doc_templates_render_surface', $surface, $page_url, $locked_entity );
	} else {
		mankai_portal_admin_render_template_editor( $edit_tpl, $categories, $macros, $page_url, $locked_entity );
	}

	echo '</div>';
}


// ====== LIST VIEW ======


// ====== EDITOR VIEW ======

/**
 * Shell-level context command bar for document template create/edit (MkPortal only).
 * Back | title | save, the shape the entity add and edit screens share.
 *
 * @param array<string, mixed> $args Command bar args: back_url (the templates hub), entity_panel_nonce, is_new,
 *                                   template_title (may be empty) and template_id ('' when new).
 */
function mankai_portal_admin_register_document_template_editor_shell_command_bar( array $args ) {
	$a = wp_parse_args(
		$args,
		array(
			'back_url'           => '',
			'entity_panel_nonce' => '',
			'is_new'             => true,
			'template_title'     => '',
			'template_id'        => '',
		)
	);

	$tid = sanitize_key( (string) $a['template_id'] );
	if ( '' === $tid ) {
		$tid = '0';
	}

	ob_start();

	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--has-mobile-action-sheet cp-projects-hub--shell-profile" id="cp-ap-context-command-bar" data-cp-shell-context="doc-template-editor" data-cp-entity-panel-nonce="' . esc_attr( $a['entity_panel_nonce'] ) . '" data-cp-entity-type="document-template" data-cp-entity-id="' . esc_attr( $tid ) . '">';
	mankai_admin_portal_echo_context_command_bar_motion_root_open();
	echo '<div class="cp-ap-context-command-bar__inner">';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left">';
	mankai_admin_portal_echo_context_command_bar_back_link(
		array(
			'url'     => $a['back_url'],
			'variant' => 'close',
		)
	);
	echo '</div>';

	if ( ! empty( $a['is_new'] ) ) {
		$center_heading = __( 'Create document template', 'mankai-crm' );
		$save_icon      = 'dashicons-plus-alt';
	} else {
		$tt = isset( $a['template_title'] ) ? trim( (string) $a['template_title'] ) : '';
		if ( '' === $tt ) {
			$tt = __( '(Untitled template)', 'mankai-crm' );
		}
		$center_heading = sprintf(
			/* translators: %s: template title */
			__( 'Editing: %s', 'mankai-crm' ),
			$tt
		);
		$save_icon = 'dashicons-saved';
	}

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading" role="status">';
	echo '<span class="cp-ap-context-command-bar__edit-heading-text">' . esc_html( $center_heading ) . '</span>';
	echo '</div>';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right cp-fb-shell-actions">';
	echo '<button type="submit" form="cp-doc-editor-form" class="crm-btn crm-btn--success cp-ap-context-command-bar__save-cta">';
	echo '<span class="dashicons ' . esc_attr( $save_icon ) . '" aria-hidden="true"></span><span class="cp-ap-context-command-bar__label">' . esc_html__( 'Save template', 'mankai-crm' ) . '</span></button>';
	echo '</div>';

	echo '</div>';
	mankai_admin_portal_echo_context_command_bar_motion_root_close();
	echo '</div>';

	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_work_mode_script' ) ) {
		mankai_admin_portal_echo_context_command_bar_work_mode_script();
	}

	mankai_admin_portal_set_context_command_bar( ob_get_clean() );
}

/**
 * The template editor: title, category and body, with the rail's macros and details.
 *
 * @param array|null            $tpl           The template, or null for a new one.
 * @param array<string, string> $categories    Category labels by key.
 * @param string[]              $macros        Macro keys the chips insert.
 * @param string                $page_url      The page's URL, for the back link.
 * @param array|null            $locked_entity The session the page was opened for (?cp_doc_entity), or null.
 */
function mankai_portal_admin_render_template_editor( $tpl, $categories, $macros, $page_url, $locked_entity = null ) {
	$is_new   = ( null === $tpl );
	$title    = $is_new ? '' : ( $tpl['title'] ?? '' );
	$body     = $is_new ? '' : ( $tpl['body'] ?? '' );
	$category = $is_new ? 'general' : ( $tpl['category'] ?? 'general' );
	$tpl_id   = $is_new ? '' : ( $tpl['id'] ?? '' );

	if ( $is_new ) {
		$seed_slug = isset( $_GET['starter'] ) ? sanitize_key( wp_unslash( (string) $_GET['starter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- starter to seed from, from the URL.
		$start     = mankai_portal_doc_new_template_start(
			$seed_slug,
			array(
				'title'    => $title,
				'body'     => $body,
				'category' => $category,
			)
		);
		$title     = $start['title'];
		$body      = $start['body'];
		$category  = $start['category'];
	}

	mankai_portal_admin_register_document_template_editor_shell_command_bar(
		array(
			'back_url'           => $page_url,
			'entity_panel_nonce' => wp_create_nonce( 'mankai_portal_entity_panel' ),
			'is_new'             => $is_new,
			'template_title'     => $title,
			'template_id'        => $tpl_id,
		)
	);

	echo '<h1 class="screen-reader-text">' . esc_html( $is_new ? __( 'Create document template', 'mankai-crm' ) : __( 'Edit document template', 'mankai-crm' ) ) . '</h1>';

	$category_label = isset( $categories[ $category ] ) ? (string) $categories[ $category ] : __( 'General', 'mankai-crm' );
	$eyebrow_text   = sprintf(
		/* translators: %s: category label (e.g. Contract) */
		__( '%s template', 'mankai-crm' ),
		$category_label
	);

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cp-pe-edit-main-form cp-doc-editor-form" id="cp-doc-editor-form">';
	echo '<input type="hidden" name="action" value="mankai_portal_save_doc_template" />';
	wp_nonce_field( 'mankai_portal_save_doc_template', 'cp_portal_doc_nonce' );
	echo '<input type="hidden" name="template_id" value="' . esc_attr( $tpl_id ) . '" />';
	if ( is_array( $locked_entity ) && ! empty( $locked_entity['id'] ) ) {
		echo '<input type="hidden" name="cp_doc_entity_ctx" value="' . esc_attr( (string) (int) $locked_entity['id'] ) . '" />';
	}

	echo '<div class="cp-doc-editor-shell">';

	// —— Left tool rail (Details / Tags / Info) ——
	echo '<aside class="cp-doc-editor-rail" aria-label="' . esc_attr__( 'Template tools', 'mankai-crm' ) . '">';
	echo '<div class="cp-doc-editor-rail__tabs" role="tablist" aria-label="' . esc_attr__( 'Template tool panels', 'mankai-crm' ) . '">';
	echo '<button type="button" class="cp-doc-editor-rail__tab is-active" role="tab" id="cp-doc-rail-tab-details" aria-selected="true" aria-controls="cp-doc-rail-panel-details" data-rail="details">' . esc_html__( 'Details', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="cp-doc-editor-rail__tab" role="tab" id="cp-doc-rail-tab-tags" aria-selected="false" aria-controls="cp-doc-rail-panel-tags" data-rail="tags">' . esc_html__( 'Tags', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="cp-doc-editor-rail__tab" role="tab" id="cp-doc-rail-tab-info" aria-selected="false" aria-controls="cp-doc-rail-panel-info" data-rail="info">' . esc_html__( 'Info', 'mankai-crm' ) . '</button>';
	echo '</div>';

	echo '<div class="cp-doc-editor-rail__panel is-active" id="cp-doc-rail-panel-details" role="tabpanel" aria-labelledby="cp-doc-rail-tab-details" data-panel="details">';
	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="cp-doc-title">' . esc_html__( 'Template title', 'mankai-crm' ) . '</label>';
	echo '<input type="text" id="cp-doc-title" name="title" class="cp-doc-editor-rail__control" value="' . esc_attr( $title ) . '" required placeholder="' . esc_attr__( 'e.g. Portrait Session Agreement', 'mankai-crm' ) . '" autocomplete="off" />';
	echo '</div>';
	echo '<div class="cp-doc-editor-rail__field">';
	echo '<label class="cp-doc-editor-rail__label" for="cp-doc-category">' . esc_html__( 'Category', 'mankai-crm' ) . '</label>';
	echo '<select id="cp-doc-category" name="category" class="cp-doc-editor-rail__control">';
	foreach ( $categories as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . ( $category === $key ? ' selected' : '' ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select>';
	echo '</div>';
	echo '</div>';

	echo '<div class="cp-doc-editor-rail__panel" id="cp-doc-rail-panel-tags" role="tabpanel" aria-labelledby="cp-doc-rail-tab-tags" data-panel="tags" hidden>';
	echo '<p class="cp-doc-editor-rail__hint">' . esc_html__( 'Click a tag to insert it at the cursor.', 'mankai-crm' ) . '</p>';
	echo '<div class="cp-doc-macro-list" id="cp-doc-macro-list">';
	foreach ( $macros as $m ) {
		$macro_key = (string) $m;
		$group     = mankai_portal_doc_macro_group( $macro_key );
		echo '<button type="button" class="cp-doc-macro-chip" data-macro="{{' . esc_attr( $macro_key ) . '}}" title="' . esc_attr__( 'Click to insert', 'mankai-crm' ) . '">';
		echo '<span>{{' . esc_html( $macro_key ) . '}}</span>';
		echo '<small>' . esc_html( $group ) . '</small>';
		echo '</button>';
	}
	echo '</div>';
	echo '</div>';

	echo '<div class="cp-doc-editor-rail__panel" id="cp-doc-rail-panel-info" role="tabpanel" aria-labelledby="cp-doc-rail-tab-info" data-panel="info" hidden>';
	if ( $is_new ) {
		echo '<p class="cp-doc-editor-rail__hint">' . esc_html__( 'Save this template to see created/updated timestamps and its ID.', 'mankai-crm' ) . '</p>';
	} else {
		echo '<div class="cp-doc-meta-rows">';
		if ( ! empty( $tpl['created_at'] ) ) {
			echo '<div class="cp-doc-meta-row"><span>' . esc_html__( 'Created', 'mankai-crm' ) . '</span><strong>' . esc_html( $tpl['created_at'] ) . '</strong></div>';
		}
		if ( ! empty( $tpl['updated_at'] ) ) {
			echo '<div class="cp-doc-meta-row"><span>' . esc_html__( 'Updated', 'mankai-crm' ) . '</span><strong>' . esc_html( $tpl['updated_at'] ) . '</strong></div>';
		}
		if ( '' !== $tpl_id ) {
			echo '<div class="cp-doc-meta-row"><span>' . esc_html__( 'ID', 'mankai-crm' ) . '</span><strong>' . esc_html( $tpl_id ) . '</strong></div>';
		}
		echo '</div>';
		echo '<button type="button" class="cp-doc-editor-copy-id" id="cp-doc-copy-id" data-template-id="' . esc_attr( $tpl_id ) . '">' . esc_html__( 'Copy template ID', 'mankai-crm' ) . '</button>';
	}
	echo '</div>';

	echo '</aside>';

	// —— Flat document canvas (TipTap) ——
	$paper_title_display = ( '' !== trim( (string) $title ) ) ? $title : __( 'Untitled template', 'mankai-crm' );
	$paper_title_is_ph   = ( '' === trim( (string) $title ) );
	echo '<main class="cp-doc-editor-canvas">';
	$macro_keys_json = wp_json_encode( array_values( array_map( 'strval', (array) $macros ) ) );
	echo '<div class="cp-doc-editor-wysiwyg cp-doc-tiptap is-paper-ready" data-cp-tiptap-root="1" data-cp-macros="' . esc_attr( (string) $macro_keys_json ) . '" data-cp-doc-eyebrow="' . esc_attr( $eyebrow_text ) . '" data-cp-doc-title="' . esc_attr( $paper_title_display ) . '" data-cp-body-label="' . esc_attr__( 'Document body', 'mankai-crm' ) . '" data-cp-link-prompt="' . esc_attr__( 'Enter URL', 'mankai-crm' ) . '" data-cp-label-bold="' . esc_attr__( 'Bold', 'mankai-crm' ) . '" data-cp-label-italic="' . esc_attr__( 'Italic', 'mankai-crm' ) . '" data-cp-label-link="' . esc_attr__( 'Link', 'mankai-crm' ) . '" data-cp-label-unlink="' . esc_attr__( 'Remove link', 'mankai-crm' ) . '" data-cp-label-bubble="' . esc_attr__( 'Selection formatting', 'mankai-crm' ) . '">';

	echo '<div class="cp-doc-tiptap-toolbar" data-cp-tiptap-toolbar role="toolbar" aria-label="' . esc_attr__( 'Formatting', 'mankai-crm' ) . '">';
	echo '<select id="cp-doc-tiptap-format" class="cp-doc-tiptap-format" data-cp-tiptap-format aria-label="' . esc_attr__( 'Paragraph format', 'mankai-crm' ) . '">';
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
	echo '</div>'; // toolbar

	echo '<div class="cp-doc-editor-canvas__scroll">';
	echo '<div class="cp-doc-editor-sheet">';
	echo '<div class="cp-doc-editor-paper-chrome">';
	echo '<p class="cp-doc-editor-paper__eyebrow" id="cp-doc-paper-eyebrow">' . esc_html( $eyebrow_text ) . '</p>';
	echo '<h1 class="cp-doc-editor-paper__title' . ( $paper_title_is_ph ? ' is-placeholder' : '' ) . '" id="cp-doc-paper-title">' . esc_html( $paper_title_display ) . '</h1>';
	echo '<hr class="cp-doc-editor-paper__rule" />';
	echo '</div>';
	echo '<div class="cp-doc-tiptap-surface" data-cp-tiptap-mount></div>';
	echo '</div>'; // sheet
	echo '</div>'; // canvas scroll

	echo '<textarea name="body" id="cp_doc_body_editor" class="cp-doc-tiptap-input" rows="12" hidden>' . esc_textarea( $body ) . '</textarea>';
	echo '</div>';
	echo '</main>';

	echo '</div>'; // shell

	echo '<div class="cp-doc-editor-sticky-save">';
	echo '<button type="submit" class="crm-btn crm-btn--success">' . esc_html__( 'Save template', 'mankai-crm' ) . '</button>';
	echo '</div>';

	echo '</form>';

	// Rail tabs + tag insert + title/category live sync + copy ID
	$eyebrow_tpl  = /* translators: %s: the template's category. */ __( '%s template', 'mankai-crm' );
	$editing_tpl  = /* translators: %s: the template's title. */ __( 'Editing: %s', 'mankai-crm' );
	$untitled_lbl = __( 'Untitled template', 'mankai-crm' );
	mankai_portal_print_script_file(
		'mankai-doc-templates-editor',
		'assets/js/doc-templates-editor.js',
		array(
			'cpDocTemplateEditor' => array(
				'i18n'        => array( 'copiedChip' => __( 'Copied!', 'mankai-crm' ) ),
				'eyebrowTpl'  => $eyebrow_tpl,
				'editingTpl'  => $editing_tpl,
				'untitledLbl' => $untitled_lbl,
				'isNew'       => (bool) $is_new,
			),
		)
	);
}


// ====== ADMIN POST HANDLERS ======

/**
 * Saves a template from the editor (admin-post), then returns to it.
 */
function mankai_portal_handle_save_doc_template() {
	if ( ! function_exists( 'mankai_portal_user_can_manage_document_templates' ) || ! mankai_portal_user_can_manage_document_templates() ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_portal_save_doc_template', 'cp_portal_doc_nonce' );

	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- mankai_portal_doc_store_template() sanitises every field.
	$data = mankai_portal_doc_store_template(
		array(
			'id'       => sanitize_key( (string) wp_unslash( $_POST['template_id'] ?? '' ) ),
			'title'    => (string) wp_unslash( $_POST['title'] ?? '' ),
			'body'     => (string) wp_unslash( $_POST['body'] ?? '' ),
			'category' => (string) wp_unslash( $_POST['category'] ?? 'general' ),
		)
	);
	// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

	$ctx_entity = isset( $_POST['cp_doc_entity_ctx'] ) ? absint( wp_unslash( $_POST['cp_doc_entity_ctx'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$redirect_q = mankai_portal_doc_saved_address_args( $data, mankai_portal_doc_saved_entity( $ctx_entity ) );

	wp_safe_redirect( mankai_admin_portal_url( 'doc-templates', $redirect_q ) );
	exit;
}

/**
 * Deletes a template from the hub's row action (admin-post), then returns to the hub.
 */
function mankai_portal_handle_delete_doc_template() {
	if ( ! function_exists( 'mankai_portal_user_can_manage_document_templates' ) || ! mankai_portal_user_can_manage_document_templates() ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_portal_doc_templates' );

	$template_id = sanitize_key( wp_unslash( (string) ( $_GET['template_id'] ?? '' ) ) );
	if ( '' === $template_id ) {
		wp_die( esc_html__( 'Missing template ID.', 'mankai-crm' ) );
	}

	$templates = mankai_portal_doc_get_templates();
	$templates = array_values(
		array_filter(
			$templates,
			function ( $t ) use ( $template_id ) {
				return strtolower( $t['id'] ?? '' ) !== strtolower( $template_id );
			}
		)
	);
	mankai_portal_doc_save_templates( $templates );

	wp_safe_redirect( mankai_admin_portal_url( 'doc-templates', array( 'cp_portal_doc_deleted' => '1' ) ) );
	exit;
}


/*
 * Removed (audit B4-07): cp_portal_ajax_doc_preview(), the wp_ajax_cp_portal_doc_preview
 * handler. Nothing posted that action - no .js file, PHP-rendered script or test named
 * it - and its only reference was the on-demand registration in
 * src/core/lazy-staff-map.php, which is removed alongside it. The shared
 * 'mankai_portal_doc_templates' nonce and the macro / body-format helpers it called stay:
 * each has other live callers.
 */


/**
 * Whether the request is the document templates editor (new or edit).
 */
function mankai_portal_doc_templates_is_editor_request() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only routing flags.
	$has_valid_edit = false;
	if ( ! empty( $_GET['edit'] ) ) {
		$edit_id = sanitize_key( wp_unslash( (string) $_GET['edit'] ) );
		if ( function_exists( 'mankai_portal_doc_get_template' ) ) {
			$has_valid_edit = (bool) mankai_portal_doc_get_template( $edit_id );
		} else {
			$has_valid_edit = '' !== $edit_id;
		}
	}
	if ( function_exists( 'mankai_portal_doc_templates_resolve_surface' ) ) {
		$surface = mankai_portal_doc_templates_resolve_surface( $_GET, $has_valid_edit );
		return ( 'edit' === $surface || 'new' === $surface );
	}
	return ( ! empty( $_GET['new'] ) || ! empty( $_GET['edit'] ) );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
}

/**
 * Document templates hub/editor screen: wp-admin page or MkPortal route.
 */
function mankai_portal_doc_templates_is_doc_templates_context() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	if ( 'cp-ledger-portal-doc-templates' === $page ) {
		return true;
	}
	$route = '';
	if ( ! empty( $GLOBALS['mankai_admin_portal_current_route'] ) ) {
		$route = (string) $GLOBALS['mankai_admin_portal_current_route'];
	} elseif ( isset( $_GET['page'] ) && 'mankai' === $page && isset( $_GET['route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$route = sanitize_text_field( wp_unslash( $_GET['route'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
	} elseif ( function_exists( 'get_query_var' ) ) {
		$route = (string) get_query_var( 'mankai_admin_route', '' );
	}
	$route = strtolower( trim( $route, '/' ) );
	if ( '' === $route ) {
		return false;
	}
	if ( 'doc-templates' === $route ) {
		return true;
	}
	return ( strlen( $route ) > 14 && 0 === strpos( $route, 'doc-templates/' ) );
}

/**
 * Enqueue TipTap editor script (shared by document templates + portfolio edit).
 *
 * @return bool True when the script was enqueued (or already enqueued).
 */
function mankai_portal_enqueue_tiptap_editor_script() {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return false;
	}
	if ( wp_script_is( 'mankai-doc-tiptap-editor', 'enqueued' ) ) {
		return true;
	}
	$rel  = 'assets/js/cp-doc-tiptap-editor.js';
	$path = plugin_dir_path( MANKAI_PORTAL_FILE ) . $rel;
	if ( ! file_exists( $path ) ) {
		return false;
	}
	$ver  = defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0.0';
	$ver .= '.' . (string) filemtime( $path );
	wp_enqueue_script(
		'mankai-doc-tiptap-editor',
		plugins_url( $rel, MANKAI_PORTAL_FILE ),
		array(),
		$ver,
		true
	);
	return true;
}

/**
 * Enqueue TipTap document body editor assets (MkPortal + wp-admin).
 */
function mankai_portal_doc_templates_enqueue_tiptap_assets() {
	if ( ! function_exists( 'mankai_portal_user_can_manage_document_templates' ) || ! mankai_portal_user_can_manage_document_templates() ) {
		return;
	}
	if ( ! mankai_portal_doc_templates_is_editor_request() || ! mankai_portal_doc_templates_is_doc_templates_context() ) {
		return;
	}
	mankai_portal_enqueue_tiptap_editor_script();
}


/**
 * MkPortal renders staff UI via template_redirect; admin_enqueue_scripts never runs. Call before wp_head().
 *
 * @param string $route_slug Full portal route (e.g. doc-templates).
 */
function mankai_portal_doc_templates_enqueue_tiptap_for_portal_shell( $route_slug ) {
	$route_slug = strtolower( trim( (string) $route_slug, '/' ) );
	$base       = '' === $route_slug ? '' : strtolower( trim( (string) explode( '/', $route_slug, 2 )[0], '/' ) );
	if ( 'doc-templates' !== $base ) {
		return;
	}
	mankai_portal_doc_templates_enqueue_tiptap_assets();
}

/**
 * The group the editor's rail files a tag under.
 *
 * @param string $macro_key A tag's key (without the braces).
 * @return string client, session, billing, studio or meta.
 */
function mankai_portal_doc_macro_group( $macro_key ) {
	if ( 0 === strpos( $macro_key, 'client_' ) ) {
		return 'client';
	}
	if ( 0 === strpos( $macro_key, 'session_' ) ) {
		return 'session';
	}
	if ( in_array( $macro_key, array( 'total', 'fee', 'deposit', 'retainer_amount', 'retainer', 'retainer_required', 'remaining', 'deliverables' ), true ) ) {
		return 'billing';
	}
	if ( in_array( $macro_key, array( 'site_name', 'business_name', 'business_email', 'studio_name', 'support_email' ), true ) ) {
		return 'studio';
	}
	return 'meta';
}
