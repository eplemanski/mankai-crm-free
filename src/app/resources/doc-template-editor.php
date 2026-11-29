<?php
/**
 * Resource `doc-template-editor`: the document template editor (route `doc-templates` with `edit` or `new`,
 * src/features/doc-templates/renderer.php) as data.
 *
 * `editor` reads the template the address names (or the blank one a new template starts from, or the starter's when `new` carries `starter` and a module answers the seed filter) with the categories, the
 * tags and the words the page prints around the body; `save` stores it through mankai_portal_doc_store_template(), the
 * function the PHP editor's admin-post handler calls, after checking the template's version. The body is the studio's
 * own rich text: it travels as the HTML that is stored and is sanitized by the same function on the way in. Documents
 * already sent keep their own copy of the text (mankai_portal_doc_render_instance()), so a save here changes none.
 * The preview of a document stays server-made (src/features/doc-templates/pdf.php); the editor has none.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_portal_lazy_require( 'features/doc-templates/renderer.php' );

/**
 * Permission for every operation here: the page's, whoever manages the document templates.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_doc_editor_may_edit( array $args ) {
	unset( $args );
	return mankai_app_is_staff() && function_exists( 'mankai_portal_user_can_manage_document_templates' ) && mankai_portal_user_can_manage_document_templates();
}

/**
 * The template an editor address names: the stored one for a valid `edit`, a blank one for `new`, null for neither.
 *
 * @param array<string,mixed> $args edit and new.
 * @return array<string,mixed>|null Null: not an editor address (or an `edit` that names nothing and no `new`).
 */
function mankai_app_doc_editor_template( array $args ) {
	$edit = (string) ( $args['edit'] ?? '' );
	if ( '' !== $edit ) {
		$stored = mankai_portal_doc_get_template( $edit );
		if ( $stored ) {
			return $stored;
		}
	}
	if ( ! empty( $args['new'] ) && '' === $edit ) {
		return array();
	}
	return null;
}

/**
 * The address a page's Close goes to, and the hub's address for the session the page was opened for.
 *
 * @param int $entity The session's id (cp_doc_entity), 0 for none.
 * @return string
 */
function mankai_app_doc_editor_hub_url( $entity ) {
	$locked = mankai_portal_doc_locked_entity( (int) $entity );
	return mankai_admin_portal_url( 'doc-templates', $locked ? array( 'cp_doc_entity' => (string) $locked['id'] ) : array() );
}

/**
 * The tags a template may hold, each with the group the rail files it under.
 *
 * @return array<int,array{key:string,group:string}>
 */
function mankai_app_doc_editor_macros() {
	$out = array();
	foreach ( mankai_portal_doc_get_builtin_macros() as $macro ) {
		$out[] = array(
			'key'   => (string) $macro,
			'group' => mankai_portal_doc_macro_group( (string) $macro ),
		);
	}
	return $out;
}

/**
 * The editor's shape: the template as stored (the body untouched), what the rail lists, and the version a save carries.
 *
 * @param array<string,mixed> $tpl    The stored template, or array() for a new one.
 * @param int                 $entity The session the page was opened for (0 for none).
 * @param array<string,string> $start  What a new template starts with (title, body, category), from a starter; none for a blank one.
 * @return array<string,mixed>
 */
function mankai_app_shape_doc_editor( array $tpl, $entity, array $start = array() ) {
	$new        = array() === $tpl;
	$categories = array();
	foreach ( mankai_portal_doc_get_categories() as $key => $label ) {
		$categories[] = array(
			'key'   => (string) $key,
			'label' => (string) $label,
		);
	}
	$category = $new ? (string) ( $start['category'] ?? 'general' ) : (string) ( $tpl['category'] ?? 'general' );
	$locked   = mankai_portal_doc_locked_entity( (int) $entity );
	return array(
		'id'         => $new ? '' : (string) ( $tpl['id'] ?? '' ),
		'version'    => $new ? '' : mankai_portal_doc_template_version( $tpl ),
		'title'      => $new ? (string) ( $start['title'] ?? '' ) : (string) ( $tpl['title'] ?? '' ),
		'body'       => $new ? (string) ( $start['body'] ?? '' ) : (string) ( $tpl['body'] ?? '' ),
		'category'   => $category,
		'categories' => $categories,
		'macros'     => mankai_app_doc_editor_macros(),
		'created'    => $new ? '' : (string) ( $tpl['created_at'] ?? '' ),
		'updated'    => $new ? '' : (string) ( $tpl['updated_at'] ?? '' ),
		'entity'     => $locked ? (int) $locked['id'] : 0,
	);
}

/**
 * The editor's meta.
 *
 * @param array<string,mixed> $data  The shape.
 * @param bool                $saved Whether the page shows the "Template saved." notice.
 * @return array<string,mixed>
 */
function mankai_app_doc_editor_meta( array $data, $saved ) {
	$hub = mankai_app_doc_editor_hub_url( (int) $data['entity'] );
	return array(
		'may'       => array( 'save' => true ),
		'saved'     => (bool) $saved,
		'urls'      => array(
			'close' => mankai_app_url( $hub ),
			'page'  => mankai_app_url( mankai_admin_portal_url( 'doc-templates' ) ),
		),
		'work_mode' => ! empty( mankai_admin_portal_get_context_command_bar_work_mode_contexts()['doc-template-editor'] ),
		'version'   => (string) $data['version'],
	);
}

/**
 * What a new template starts with: the blank document, or the starter an address names (the free seed filter, answered by
 * a module that has starters; nothing answers without one, and the template is blank).
 *
 * @param string $slug The `starter` of the address.
 * @return array<string,string> title, body and category.
 */
function mankai_app_doc_editor_start( $slug ) {
	return mankai_portal_doc_new_template_start(
		$slug,
		array(
			'title'    => '',
			'body'     => '',
			'category' => 'general',
		)
	);
}

/**
 * `editor`: the template an editor address names, or null data for an address that is not an editor's.
 *
 * @param array<string,mixed> $args edit, new, starter, cp_doc_entity and cp_portal_doc_saved.
 * @return array<string,mixed>
 */
function mankai_app_doc_editor_op_editor( array $args ) {
	$tpl = mankai_app_doc_editor_template( $args );
	if ( null === $tpl ) {
		return mankai_app_ok( null, array( 'version' => 'none' ) );
	}
	// A new template starts blank, or from the starter the address names when a module answers for it (the PHP editor's rule).
	$start = array() === $tpl ? mankai_app_doc_editor_start( (string) ( $args['starter'] ?? '' ) ) : array();
	$data  = mankai_app_shape_doc_editor( $tpl, (int) ( $args['cp_doc_entity'] ?? 0 ), $start );
	$saved = isset( $args['cp_portal_doc_saved'] ) && '' !== $args['cp_portal_doc_saved'];
	return mankai_app_ok( $data, mankai_app_doc_editor_meta( $data, $saved ) );
}

/**
 * `save`: store the template (a new one when `id` is empty) through the function the PHP editor's handler calls. A
 * stored template is saved only from the version the person was editing.
 *
 * @param array<string,mixed> $args id, title, body, category, version and cp_doc_entity.
 * @return array<string,mixed>
 */
function mankai_app_doc_editor_op_save( array $args ) {
	$id = (string) ( $args['id'] ?? '' );
	if ( '' !== $id ) {
		$stored = mankai_portal_doc_get_template( $id );
		if ( null === $stored ) {
			return mankai_app_fail( 'not_found' );
		}
		if ( '' === (string) ( $args['version'] ?? '' ) ) {
			return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
		}
		if ( mankai_portal_doc_template_version( $stored ) !== (string) $args['version'] ) {
			$now = mankai_app_shape_doc_editor( $stored, (int) ( $args['cp_doc_entity'] ?? 0 ) );
			return mankai_app_fail( 'conflict', '', array(), array( 'current' => $now ) );
		}
	}
	$data   = mankai_portal_doc_store_template(
		array(
			'id'       => $id,
			'title'    => (string) ( $args['title'] ?? '' ),
			'body'     => (string) ( $args['body'] ?? '' ),
			'category' => (string) ( $args['category'] ?? 'general' ),
		)
	);
	$entity = mankai_portal_doc_saved_entity( (int) ( $args['cp_doc_entity'] ?? 0 ) );
	$shape  = mankai_app_shape_doc_editor( $data, $entity );
	$meta   = mankai_app_doc_editor_meta( $shape, true );

	$meta['address'] = mankai_app_url( mankai_admin_portal_url( 'doc-templates', mankai_portal_doc_saved_address_args( $data, $entity ) ) );
	return mankai_app_ok( $shape, $meta );
}

/**
 * `strings`: the words the page prints that are not in the data.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_doc_editor_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'title_new'      => __( 'Create document template', 'mankai-crm' ),
			'title_edit'     => __( 'Edit document template', 'mankai-crm' ),
			'untitled_bar'   => __( '(Untitled template)', 'mankai-crm' ),
			/* translators: %s: template title */
			'editing'        => __( 'Editing: %s', 'mankai-crm' ),
			/* translators: %s: the template's category. */
			'eyebrow'        => __( '%s template', 'mankai-crm' ),
			'close'          => __( 'Close', 'mankai-crm' ),
			'save'           => __( 'Save template', 'mankai-crm' ),
			'saved'          => __( 'Template saved.', 'mankai-crm' ),
			'tools'          => __( 'Template tools', 'mankai-crm' ),
			'tool_panels'    => __( 'Template tool panels', 'mankai-crm' ),
			'tab_details'    => __( 'Details', 'mankai-crm' ),
			'tab_tags'       => _x( 'Tags', 'merge tags: placeholders filled in later', 'mankai-crm' ),
			'tab_info'       => __( 'Info', 'mankai-crm' ),
			'field_title'    => __( 'Template title', 'mankai-crm' ),
			'title_hint'     => __( 'e.g. Portrait Session Agreement', 'mankai-crm' ),
			'field_category' => __( 'Category', 'mankai-crm' ),
			'tags_hint'      => __( 'Click a tag to insert it at the cursor.', 'mankai-crm' ),
			'tag_insert'     => __( 'Click to insert', 'mankai-crm' ),
			'copied'         => __( 'Copied!', 'mankai-crm' ),
			'info_new'       => __( 'Save this template to see created/updated timestamps and its ID.', 'mankai-crm' ),
			'info_created'   => __( 'Created', 'mankai-crm' ),
			'info_updated'   => __( 'Updated', 'mankai-crm' ),
			'info_id'        => __( 'ID', 'mankai-crm' ),
			'copy_id'        => __( 'Copy template ID', 'mankai-crm' ),
			'untitled'       => __( 'Untitled template', 'mankai-crm' ),
			'general'        => __( 'General', 'mankai-crm' ),
			'body_label'     => __( 'Document body', 'mankai-crm' ),
			'link_prompt'    => __( 'Enter URL', 'mankai-crm' ),
			'bold'           => __( 'Bold', 'mankai-crm' ),
			'italic'         => __( 'Italic', 'mankai-crm' ),
			'link'           => __( 'Link', 'mankai-crm' ),
			'unlink'         => __( 'Remove link', 'mankai-crm' ),
			'bubble'         => __( 'Selection formatting', 'mankai-crm' ),
			'formatting'     => __( 'Formatting', 'mankai-crm' ),
			'paragraph_fmt'  => __( 'Paragraph format', 'mankai-crm' ),
			'paragraph'      => __( 'Paragraph', 'mankai-crm' ),
			'heading_2'      => __( 'Heading 2', 'mankai-crm' ),
			'heading_3'      => __( 'Heading 3', 'mankai-crm' ),
			'bullet_list'    => __( 'Bullet list', 'mankai-crm' ),
			'numbered_list'  => __( 'Numbered list', 'mankai-crm' ),
			'clear'          => __( 'Clear formatting', 'mankai-crm' ),
			'editor_failed'  => __( 'The editor could not start.', 'mankai-crm' ),
			'done_title'     => __( 'Done', 'mankai-crm' ),
			'error_title'    => __( 'Error', 'mankai-crm' ),
			'retry'          => __( 'Try again', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'doc-template-editor' ) )
	);
}
