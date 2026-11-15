<?php
/**
 * Resource `session-types`, operation `editor`: the Session type editor (route `session-types` with `cp_edit_st`,
 * src/features/session-types/renderer.php, edit-screen-panels.php and header-actions.php) as data, read side only.
 *
 * It answers what the PHP editor prints, from the functions the PHP editor prints from: the header bar's words and
 * Actions menu, the Basics fields with their words, and the summary rows of the Pricing, Package and More panels
 * (each row's title and its facts, already worded and formatted by PHP). A paid module's rows (the ones it adds
 * through the editor's two row hooks) arrive in the same shape, collected through
 * mankai_portal_admin_session_type_module_rows_sink() instead of printed; free code names no module. The drawers
 * and Save are not drawn yet (screens/session-types-edit.md).
 *
 * `fields` is the form's state: every field the PHP page's form posts for the type, unedited (names as the form posts
 * them, brackets and all). The app posts the whole of it back on Save (the `save` operation), the Basics fields
 * replacing their own.
 *
 * Read only when the operation is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/session-types-editor-guard.php';
require_once __DIR__ . '/session-types-editor-drawers.php';

/**
 * Module rows as data: the facts' texts as the page shows them.
 *
 * @param array<int,array<string,mixed>> $modules Rows: id, title, facts (icon, text).
 * @return array<int,array<string,mixed>>
 */
function mankai_app_session_types_editor_modules( array $modules ) {
	$out = array();
	foreach ( $modules as $module ) {
		$facts = array();
		foreach ( (array) $module['facts'] as $fact ) {
			if ( is_array( $fact ) && '' !== (string) ( $fact['text'] ?? '' ) ) {
				$facts[] = array(
					'icon' => sanitize_key( (string) ( $fact['icon'] ?? 'yes-alt' ) ),
					'text' => mankai_app_shown_text( (string) $fact['text'] ),
				);
			}
		}
		$out[] = array(
			'id'    => sanitize_key( (string) $module['id'] ),
			'title' => mankai_app_shown_text( (string) $module['title'] ),
			'facts' => $facts,
		);
	}
	return $out;
}

/**
 * The rows a paid module adds through one of the More settings hooks, as the editor would print them.
 *
 * @param string               $which after_client or more_rows (mankai_portal_admin_session_type_edit_more_hook()).
 * @param array<string, mixed> $item  Stored session type row.
 * @param array<string, mixed> $view  Editor values.
 * @return array<int,array<string,mixed>>
 */
function mankai_app_session_types_editor_hook_rows( $which, $item, array $view ) {
	mankai_portal_admin_session_type_module_rows_sink( 'start' );
	ob_start();
	mankai_portal_admin_session_type_edit_more_hook( $which, $item, $view );
	ob_end_clean(); // A hook that prints anything but a module row is not drawn (screens/session-types-edit.md, section 8).
	return mankai_portal_admin_session_type_module_rows_sink( 'take' );
}

/**
 * The summary panels, in the order the page prints them: Basics (its fields are `basics`), Pricing & booking,
 * Package & add-ons and More settings.
 *
 * @param array<string, mixed> $item Stored session type row.
 * @param array<string, mixed> $view Editor values.
 * @param array<string, mixed> $worked Out: the view with what the panels worked out (the rules' strings read it).
 * @return array<int,array<string,mixed>> Each: id, title, desc, pill and modules.
 */
function mankai_app_session_types_editor_panels( $item, array $view, array &$worked = array() ) {
	$pricing = mankai_portal_admin_session_type_edit_pricing_work( $item, $view );
	$view    = array_merge( $view, $pricing['worked'] );
	$package = mankai_portal_admin_session_type_edit_package_work( $view );
	$presets = mankai_portal_admin_session_type_edit_preset_values( $item );
	$worked  = array_merge( $view, $presets ); // As the page's view is when it words the rules' strings.
	$more    = mankai_portal_admin_session_type_edit_more_modules( $view, $presets );
	$rows    = array_merge(
		array( $more['client'] ),
		mankai_app_session_types_editor_hook_rows( 'after_client', $item, $view ),
		array( $more['automation'], $more['appearance'] ),
		mankai_app_session_types_editor_hook_rows( 'more_rows', $item, $view )
	);
	$modules = array(
		'cp-ste-acc-basics'  => array(),
		'cp-ste-acc-pricing' => $pricing['modules'],
		'cp-ste-acc-package' => $package['modules'],
		'cp-ste-acc-more'    => $rows,
	);
	$panels  = array();
	foreach ( $modules as $id => $list ) {
		$head     = mankai_portal_admin_session_type_edit_panel_head( $id, $view );
		$panels[] = array(
			'id'      => $id,
			'title'   => mankai_app_shown_text( $head['title'] ),
			'desc'    => mankai_app_shown_text( $head['desc'] ),
			'pill'    => mankai_app_shown_text( $head['pill'] ),
			'modules' => mankai_app_session_types_editor_modules( $list ),
		);
	}
	return $panels;
}

/**
 * The Basics panel's fields: each value, the choices of the two selects, and the words around them.
 *
 * @param array<string, mixed> $view Editor values.
 * @return array<string,mixed>
 */
function mankai_app_session_types_editor_basics( array $view ) {
	$categories = array();
	foreach ( $view['st_cat_options'] as $option ) {
		$categories[] = array(
			'value' => (string) $option['key'],
			'label' => mankai_app_shown_text( (string) $option['name'] ),
		);
	}
	$portfolio = array();
	foreach ( $view['st_portfolio_choices'] as $choice ) {
		$portfolio[] = array(
			'value' => (string) (int) ( $choice['id'] ?? 0 ),
			'label' => mankai_app_shown_text( mankai_portal_admin_session_type_edit_portfolio_choice_label( $choice ) ),
		);
	}
	$words = array();
	foreach ( mankai_portal_admin_session_type_edit_basics_words() as $name => $text ) {
		$words[ $name ] = mankai_app_shown_text( $text );
	}
	return array(
		'label'      => mankai_app_shown_text( $view['label'] ),
		'key'        => (string) $view['key'],
		'tagline'    => mankai_app_shown_text( $view['tagline'] ),
		'desc'       => (string) $view['desc'],
		'category'   => (string) $view['st_category'],
		'categories' => $categories,
		'portfolio'  => array(
			'mode'    => (string) $view['st_portfolio_mode'],
			'choices' => $portfolio,
			'url'     => (string) $view['st_portfolio_url'],
		),
		'words'      => $words,
	);
}

/**
 * The header bar: the way back, the heading, the Actions menu and Save (Save is not live yet).
 *
 * @param array<string, mixed> $view   Editor values.
 * @param bool                 $is_new Whether this is the add screen.
 * @return array<string,mixed>
 */
function mankai_app_session_types_editor_bar( array $view, $is_new ) {
	$label = trim( (string) $view['label'] );
	if ( $is_new ) {
		$title = __( 'New session type', 'mankai-crm' );
	} else {
		$title = sprintf(
			/* translators: %s: session type display name */
			__( 'Editing: %s', 'mankai-crm' ),
			'' === $label ? __( '(Untitled type)', 'mankai-crm' ) : $label
		);
	}
	$items = array();
	if ( ! $is_new && '' !== (string) $view['key'] ) {
		foreach ( mankai_portal_session_type_editor_header_items( (string) $view['key'] ) as $item ) {
			$attrs = array();
			foreach ( (array) ( $item['attrs'] ?? array() ) as $name => $value ) {
				$attrs[ (string) $name ] = 'href' === $name ? mankai_app_url( (string) $value ) : (string) $value;
			}
			$items[] = array(
				'tag'    => 'a' === ( $item['tag'] ?? '' ) ? 'a' : 'button',
				'label'  => mankai_app_shown_text( (string) $item['label'] ),
				'icon'   => sanitize_key( (string) ( $item['icon'] ?? 'admin-generic' ) ),
				'danger' => ! empty( $item['danger'] ),
				'attrs'  => (object) $attrs,
			);
		}
	}
	$contexts = mankai_admin_portal_get_context_command_bar_work_mode_contexts();
	return array(
		'close'         => array(
			'url'   => mankai_app_url( mankai_admin_portal_url( 'session-types' ) ),
			'label' => __( 'Close', 'mankai-crm' ),
			'aria'  => __( 'Back to session types', 'mankai-crm' ),
		),
		'title'         => mankai_app_shown_text( $title ),
		'context'       => $is_new ? 'session-type-add' : 'session-type-edit',
		'entity'        => '' !== (string) $view['key'] && ! $is_new ? (string) $view['key'] : '0',
		'actions'       => $items,
		'actions_label' => __( 'Actions', 'mankai-crm' ),
		'save'          => array(
			'label' => $is_new ? __( 'Create session type', 'mankai-crm' ) : __( 'Save session type', 'mankai-crm' ),
			'icon'  => $is_new ? 'plus-alt' : 'saved',
		),
		'work_mode'     => ! empty( $contexts[ $is_new ? 'session-type-add' : 'session-type-edit' ] ),
	);
}

/**
 * What the value rules (assets/js/session-type-editor-rules.js) need to word the summary rows while the person edits:
 * the strings and settings the PHP page's script gets (window.cpStEditor.strings) and the words of a length. The
 * browser formats money for display from the symbol and decimals in them; the save recomputes everything.
 *
 * @param array<string, mixed> $worked The editor values with what the panels worked out.
 * @return array<string,mixed> strings, duration.
 */
function mankai_app_session_types_editor_rules( array $worked ) {
	return array(
		'strings'  => mankai_portal_admin_session_type_edit_preview_strings( $worked ),
		'duration' => mankai_portal_duration_words_l10n(),
	);
}

/**
 * The question the editor asks before it archives a type, where Undo cannot take it back: the words the PHP page's
 * script gets (mankai_portal_session_type_editor_script_data()).
 *
 * @return array<string,string> title, message, confirm, cancel.
 */
function mankai_app_session_types_editor_archive_words() {
	$words = mankai_portal_session_type_editor_script_data( array() );
	return array(
		'title'   => mankai_app_shown_text( (string) $words['archiveTitle'] ),
		'message' => mankai_app_shown_text( (string) $words['archiveMessage'] ),
		'confirm' => mankai_app_shown_text( (string) $words['archiveConfirm'] ),
		'cancel'  => mankai_app_shown_text( (string) $words['archiveCancel'] ),
	);
}

/**
 * `editor`: the Session type editor for an address, as the PHP editor shows it.
 *
 * @param array<string,mixed> $args cp_edit_st: a type's key, or `new`.
 * @return array<string,mixed> data: the record (key, is_new, version), bar, form, fields (the whole form, as the page's form
 *                             posts it unedited), basics, panels, words and notice.
 */
function mankai_app_session_types_op_editor( array $args ) {
	$edit = sanitize_key( (string) ( $args['cp_edit_st'] ?? '' ) );
	if ( '' === $edit ) {
		// The list's page load asks too (the screen's first operations are the same for both); there is nothing to open.
		return mankai_app_ok( null, array( 'version' => 'none' ) );
	}
	$item    = mankai_portal_admin_session_type_edit_item( $edit );
	$is_new  = 'new' === $edit || empty( $item );
	$view    = mankai_portal_admin_session_type_edit_values( $item );
	$key     = (string) $view['key'];
	$saved   = isset( $args['cp_st_saved'] ) && 'deleted' !== (string) $args['cp_st_saved'] && '' !== (string) $args['cp_st_saved'];
	$bar     = mankai_app_session_types_editor_bar( $view, $is_new );
	$drawers = mankai_app_session_types_editor_drawer_data( $item );
	if ( null === $drawers ) {
		return mankai_app_fail( 'server' ); // A drawer holds what the drawers may not: the PHP page stays the way to edit.
	}
	$worked = array();
	$panels = mankai_app_session_types_editor_panels( $item, $view, $worked );
	$data   = array(
		'key'     => $key,
		'is_new'  => $is_new,
		'version' => mankai_app_session_types_row_version( $item ),
		'bar'     => $bar,
		'form'    => array(
			'heading'       => $is_new ? __( 'New session type', 'mankai-crm' ) : __( 'Edit session type', 'mankai-crm' ),
			'action_url'    => mankai_app_url( admin_url( 'admin-post.php' ) ),
			'nonce'         => wp_create_nonce( 'mankai_portal_save_session_type' ),
			'archive_nonce' => wp_create_nonce( 'mankai_portal_archive_session_type' ),
			'original_key'  => $key,
			'return_url'    => $key && function_exists( 'mankai_portal_admin_session_type_edit_url' ) ? mankai_app_url( mankai_portal_admin_session_type_edit_url( $key ) ) : '',
		),
		'notice'  => $saved ? array(
			'tone' => 'success',
			'text' => __( 'Session type saved.', 'mankai-crm' ),
		) : null,
		'fields'  => (object) mankai_portal_session_type_editor_form_fields( $item ),
		'basics'  => mankai_app_session_types_editor_basics( $view ),
		'panels'  => $panels,
		'rules'   => mankai_app_session_types_editor_rules( $worked ),
		'drawers' => $drawers,
		'words'   => array(
			'edit'    => __( 'Edit', 'mankai-crm' ),
			'archive' => mankai_app_session_types_editor_archive_words(),
		),
	);
	return mankai_app_ok( $data, array( 'version' => $data['version'] ) );
}
