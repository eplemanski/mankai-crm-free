<?php
/**
 * The rows of the session view's Actions menu (the work bar's menu on wide screens and the action sheet on narrow
 * ones) as plain data: what is offered, in which order, with the attributes the view's scripts read. The PHP page prints
 * the menu and the sheet from this data; a screen that draws them itself (the browser-drawn Sessions screen) turns the
 * parts on, receives the data and gets a placeholder in the markup's place
 * (mankai_portal_session_view_part(), src/features/sessions/view-parts.php).
 *
 * The menu is printed in three pieces: the rows before the hook, whatever modules add through the
 * `mankai_portal_session_actions_menu` action (they print their own row and the dialog it opens, so that stays
 * server-made, in its place), and the rows after it (the divider and Delete). Free code names no module.
 *
 * Used by mankai_workspace_render_sessions_split_menus() (src/features/workspace/workspace-shell.php) and
 * mankai_portal_admin_render_session_shell_mobile_action_sheet() (src/features/sessions/view-shell.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One row of the menu.
 *
 * @param string              $kind   link|button.
 * @param string              $label  Visible words.
 * @param string              $icon   Dashicon name without the prefix.
 * @param array<string,mixed> $attrs  Attributes in print order (href, class, data-*).
 * @param bool                $danger Red item.
 * @return array{kind:string,label:string,icon:string,attrs:array<string,string>,danger:bool}
 */
function mankai_portal_session_menu_row( $kind, $label, $icon, array $attrs = array(), $danger = false ) {
	return array(
		'kind'   => 'link' === $kind ? 'link' : 'button',
		'label'  => (string) $label,
		'icon'   => (string) $icon,
		'attrs'  => array_map( 'strval', $attrs ),
		'danger' => (bool) $danger,
	);
}

/**
 * The rows the edit modules add (Value, Add-ons, Basics, Reschedule, Package): each opens its side panel.
 *
 * @param string[] $slugs The modules wanted.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_session_menu_edit_rows( array $slugs ) {
	if ( ! function_exists( 'mankai_portal_session_edit_module_rows' ) ) {
		return array();
	}
	$rows = array();
	foreach ( mankai_portal_session_edit_module_rows( $slugs ) as $slug => $row ) {
		$rows[] = mankai_portal_session_menu_row(
			'button',
			(string) $row['label'],
			(string) $row['icon'],
			array(
				'class'               => 'cp-sv-panel-trigger',
				'data-cp-panel'       => (string) $slug,
				'data-cp-panel-title' => (string) $row['label'],
			)
		);
	}
	return $rows;
}

/**
 * Whether the gallery can be delivered from the menu: it is published, and, when the client has to send their picks
 * first, those are in.
 *
 * @param array<string,mixed> $a mankai_workspace_sessions_action_sheet_args().
 * @return bool
 */
function mankai_portal_session_menu_gallery_delivers( array $a ) {
	$soft = ! empty( $a['gallery_id'] ) && 'published' === (string) ( $a['gallery_status'] ?? '' );
	if ( $soft && function_exists( 'mankai_portal_gallery_requires_selection_submit_before_deliver' )
		&& mankai_portal_gallery_requires_selection_submit_before_deliver( absint( $a['gallery_id'] ?? 0 ) ) ) {
		$soft = false;
	}
	return $soft;
}

/**
 * The menu's rows before the modules' own: Record payment, the documents, the questionnaire, the edit modules,
 * Deliver gallery and Run custom workflow.
 *
 * @param int                 $session_id Session post ID.
 * @param array<string,mixed> $a          mankai_workspace_sessions_action_sheet_args().
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_session_menu_rows_before( $session_id, array $a ) {
	$session_id = absint( $session_id );
	$terminal   = ! empty( $a['is_session_terminal'] );
	// Same finance gate as the entity panel's `payment` panel.
	$can_pay = ! function_exists( 'mankai_portal_user_can_manage_finance' ) || mankai_portal_user_can_manage_finance();
	$rows    = array();
	if ( $can_pay && ! empty( $a['payment_url'] ) ) {
		$rows[] = mankai_portal_session_menu_row(
			'link',
			__( 'Record payment', 'mankai-crm' ),
			'money-alt',
			array(
				'href'          => (string) $a['payment_url'],
				'class'         => 'cp-sv-panel-trigger cp-sv-quick-payment',
				'data-cp-panel' => 'payment',
			)
		);
	}
	$rows[]  = mankai_portal_session_menu_row(
		'link',
		__( 'Attach contract', 'mankai-crm' ),
		'media-document',
		array(
			'href'          => (string) ( $a['doc_manage_url'] ?? '#' ),
			'class'         => 'cp-sv-panel-trigger',
			'data-cp-panel' => 'documents',
		)
	);
	$q_label = ! empty( $a['sv_questionnaire_panel_title'] ) ? (string) $a['sv_questionnaire_panel_title'] : __( 'Attach questionnaire', 'mankai-crm' );
	$rows[]  = mankai_portal_session_menu_row(
		'button',
		$q_label,
		'clipboard',
		array(
			'class'               => 'cp-sv-panel-trigger',
			'data-cp-panel'       => 'questionnaire',
			'data-cp-panel-title' => $q_label,
		)
	);
	if ( function_exists( 'mankai_portal_session_edit_module_rows' ) ) {
		// Add-ons only when the session's type offers any.
		$addons = function_exists( 'mankai_portal_session_type_row' ) && mankai_portal_session_type_has_addon_catalog( mankai_portal_session_type_row( $session_id ) );
		$rows   = array_merge(
			$rows,
			mankai_portal_session_menu_edit_rows( $addons ? array( 'value', 'addons' ) : array( 'value' ) ),
			mankai_portal_session_menu_edit_rows( array( 'basics', 'reschedule', 'package' ) )
		);
	}
	// Create gallery and Open gallery are on the Client gallery card; delivering the gallery stays here.
	if ( ! empty( $a['gallery_id'] ) && ! $terminal && mankai_portal_session_menu_gallery_delivers( $a ) ) {
		$rows[] = mankai_portal_session_menu_row(
			'button',
			__( 'Deliver gallery', 'mankai-crm' ),
			'download',
			array(
				'class'         => 'cp-sv-panel-trigger',
				'data-cp-panel' => 'deliver_gallery',
			)
		);
	}
	if ( ! empty( $a['wf_list'] ) ) {
		$rows[] = mankai_portal_session_menu_row(
			'button',
			__( 'Run custom workflow', 'mankai-crm' ),
			'controls-repeat',
			array(
				'data-cp-wf-trigger' => '1',
				'data-wf-pid'        => (string) $session_id,
				'data-wf-entity'     => 'session',
			)
		);
	}
	return $rows;
}

/**
 * The menu's rows after the modules' own: the divider, then Delete session.
 *
 * @param array<string,mixed> $a mankai_workspace_sessions_action_sheet_args().
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_session_menu_rows_after( array $a ) {
	$rows = array( array( 'kind' => 'sep' ) );
	if ( ! empty( $a['delete_url'] ) ) {
		$rows[] = mankai_portal_session_menu_row(
			'link',
			__( 'Delete session', 'mankai-crm' ),
			'trash',
			array(
				'href'  => (string) $a['delete_url'],
				'class' => 'cp-sv-quick-delete',
			),
			true
		);
	}
	return $rows;
}

/**
 * Prints menu rows from their data.
 *
 * @param array<string,mixed> $data { rows }: mankai_portal_session_menu_rows_before() or ..._after().
 * @return string Escaped markup.
 */
function mankai_portal_session_render_menu_rows( array $data ) {
	ob_start();
	foreach ( (array) $data['rows'] as $row ) {
		if ( 'sep' === $row['kind'] ) {
			echo '<div class="cp-ws-menupop__sep"></div>';
			continue;
		}
		mankai_workspace_render_sessions_menupop_item( 'link' === $row['kind'] ? 'a' : 'button', $row['label'], $row['icon'], $row['attrs'], $row['danger'] );
	}
	return (string) ob_get_clean();
}

/**
 * One tile of the action sheet.
 *
 * @param string              $tag   a|button.
 * @param string              $mods  The classes after the tile's own (cp-ap-action-sheet__row--panel, ...).
 * @param string              $icon  Dashicon name without the prefix.
 * @param string              $label Visible words.
 * @param array<string,mixed> $attrs Attributes in print order (an address first for a link, then data-*).
 * @return array{tag:string,class:string,icon:string,label:string,attrs:array<string,string>}
 */
function mankai_portal_session_sheet_tile( $tag, $mods, $icon, $label, array $attrs = array() ) {
	return array(
		'tag'   => 'a' === $tag ? 'a' : 'button',
		'class' => trim( 'cp-ap-action-sheet__row cp-ap-action-sheet__tile ' . $mods ),
		'icon'  => (string) $icon,
		'label' => (string) $label,
		'attrs' => array_map( 'strval', $attrs ),
	);
}

/**
 * The tile that opens one of the session's side panels.
 *
 * @param string $tag   a|button.
 * @param string $label Visible words.
 * @param string $icon  Dashicon name.
 * @param string $panel The panel (data-cp-panel).
 * @param string $href  A link's address ('' for a button).
 * @param string $title The panel's title when it differs from the panel's own ('' for none).
 * @param string $mods  More classes.
 * @return array<string,mixed>
 */
function mankai_portal_session_sheet_panel_tile( $tag, $label, $icon, $panel, $href = '', $title = '', $mods = '' ) {
	$attrs                  = 'a' === $tag ? array( 'href' => $href ) : array();
	$attrs['data-cp-panel'] = $panel;
	if ( '' !== $title ) {
		$attrs['data-cp-panel-title'] = $title;
	}
	return mankai_portal_session_sheet_tile( $tag, trim( 'cp-ap-action-sheet__row--panel ' . $mods . ' cp-sv-panel-trigger' ), $icon, $label, $attrs );
}

/**
 * The tile that goes to another page.
 *
 * @param string $label Visible words.
 * @param string $icon  Dashicon name.
 * @param string $href  The address.
 * @return array<string,mixed>
 */
function mankai_portal_session_sheet_nav_tile( $label, $icon, $href ) {
	return mankai_portal_session_sheet_tile( 'a', 'cp-ap-action-sheet__row--nav', $icon, $label, array( 'href' => $href ) );
}

/**
 * The Finance grid of the action sheet: Record payment, View invoice, Log expense.
 *
 * @param array<string,mixed> $a mankai_workspace_sessions_action_sheet_args().
 * @return array<int,array<string,mixed>> Tiles.
 */
function mankai_portal_session_sheet_finance_tiles( array $a ) {
	$tiles = array( mankai_portal_session_sheet_panel_tile( 'a', __( 'Record payment', 'mankai-crm' ), 'money-alt', 'payment', (string) ( $a['payment_url'] ?? '' ), '', 'cp-sv-quick-payment' ) );
	if ( ! empty( $a['invoice_url'] ) ) {
		$tiles[] = mankai_portal_session_sheet_nav_tile( __( 'View invoice', 'mankai-crm' ), 'media-spreadsheet', (string) $a['invoice_url'] );
	}
	if ( ! empty( $a['expense_add_url'] ) ) {
		$tiles[] = mankai_portal_session_sheet_panel_tile( 'button', __( 'Log expense', 'mankai-crm' ), 'chart-area', 'expense' );
	}
	return $tiles;
}

/**
 * The tiles of the edit modules.
 *
 * @param string[] $slugs The modules wanted.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_session_sheet_edit_tiles( array $slugs ) {
	$tiles = array();
	foreach ( function_exists( 'mankai_portal_session_edit_module_rows' ) ? mankai_portal_session_edit_module_rows( $slugs ) : array() as $slug => $row ) {
		$tiles[] = mankai_portal_session_sheet_panel_tile( 'button', (string) $row['label'], (string) $row['icon'], (string) $slug, '', (string) $row['label'] );
	}
	return $tiles;
}

/**
 * The gallery's tile: Create gallery, Deliver gallery or Open gallery, whichever applies.
 *
 * @param array<string,mixed> $a          mankai_workspace_sessions_action_sheet_args().
 * @param int                 $session_id Session post ID.
 * @return array<string,mixed>|null
 */
function mankai_portal_session_sheet_gallery_tile( array $a, $session_id ) {
	$terminal = ! empty( $a['is_session_terminal'] );
	if ( empty( $a['gallery_id'] ) ) {
		// Creates an unpublished proofing gallery and opens its editor; no panel.
		$url = function_exists( 'mankai_portal_session_create_gallery_url' ) ? (string) mankai_portal_session_create_gallery_url( (int) $session_id ) : '';
		return '' !== $url ? mankai_portal_session_sheet_nav_tile( __( 'Create gallery', 'mankai-crm' ), 'format-gallery', $url ) : null;
	}
	if ( ! $terminal && mankai_portal_session_menu_gallery_delivers( $a ) ) {
		return mankai_portal_session_sheet_panel_tile( 'button', __( 'Deliver gallery', 'mankai-crm' ), 'download', 'deliver_gallery' );
	}
	if ( ! $terminal && ! empty( $a['gallery_url'] ) ) {
		return mankai_portal_session_sheet_nav_tile( __( 'Open gallery', 'mankai-crm' ), 'format-gallery', (string) $a['gallery_url'] );
	}
	return null;
}

/**
 * The Actions grid of the action sheet.
 *
 * @param array<string,mixed> $a          mankai_workspace_sessions_action_sheet_args().
 * @param int                 $session_id Session post ID.
 * @return array<int,array<string,mixed>> Tiles.
 */
function mankai_portal_session_sheet_action_tiles( array $a, $session_id ) {
	$q_label = ! empty( $a['sv_questionnaire_panel_title'] ) ? (string) $a['sv_questionnaire_panel_title'] : __( 'Attach questionnaire', 'mankai-crm' );
	$tiles   = array_merge(
		array(
			mankai_portal_session_sheet_panel_tile( 'a', __( 'Attach contract', 'mankai-crm' ), 'media-document', 'documents', (string) ( $a['doc_manage_url'] ?? '' ) ),
			mankai_portal_session_sheet_panel_tile( 'button', $q_label, 'clipboard', 'questionnaire', '', $q_label ),
		),
		mankai_portal_session_sheet_edit_tiles( array( 'value', 'addons' ) ),
		mankai_portal_session_sheet_edit_tiles( array( 'basics', 'reschedule' ) )
	);
	$gallery = mankai_portal_session_sheet_gallery_tile( $a, $session_id );
	if ( $gallery ) {
		$tiles[] = $gallery;
	}
	if ( ! empty( $a['wf_list'] ) ) {
		$tiles[] = mankai_portal_session_sheet_tile(
			'button',
			'cp-ap-action-sheet__row--wf',
			'controls-repeat',
			__( 'Run custom workflow', 'mankai-crm' ),
			array(
				'data-cp-wf-trigger' => '',
				'data-wf-pid'        => (string) absint( $session_id ),
				'data-wf-entity'     => 'session',
			)
		);
	}
	if ( ! empty( $a['source_quote_view_url'] ) ) {
		$tiles[] = mankai_portal_session_sheet_nav_tile( __( 'View quote', 'mankai-crm' ), 'clipboard', (string) $a['source_quote_view_url'] );
	}
	return $tiles;
}

/**
 * The action sheet's grids: Finance, Actions and the danger zone.
 *
 * @param array<string,mixed> $a mankai_workspace_sessions_action_sheet_args().
 * @return array<int,array{title:string,label:string,danger:bool,tiles:array<int,array<string,mixed>>}>
 */
function mankai_portal_session_sheet_sections( array $a ) {
	$session_id = absint( $a['session_id'] ?? 0 );
	return array(
		array(
			'title'  => __( 'Finance', 'mankai-crm' ),
			'label'  => __( 'Finance', 'mankai-crm' ),
			'danger' => false,
			'tiles'  => mankai_portal_session_sheet_finance_tiles( $a ),
		),
		array(
			'title'  => __( 'Actions', 'mankai-crm' ),
			'label'  => __( 'Actions', 'mankai-crm' ),
			'danger' => false,
			'tiles'  => mankai_portal_session_sheet_action_tiles( $a, $session_id ),
		),
		array(
			'title'  => '',
			'label'  => __( 'Danger zone', 'mankai-crm' ),
			'danger' => true,
			'tiles'  => array(
				mankai_portal_session_sheet_tile( 'a', 'cp-ap-action-sheet__tile--danger cp-ap-action-sheet__row--nav cp-ap-action-sheet__row--danger cp-sv-quick-delete', 'trash', __( 'Delete session', 'mankai-crm' ), array( 'href' => (string) ( $a['delete_url'] ?? '' ) ) ),
			),
		),
	);
}

/**
 * Prints the sheet's grids from their data.
 *
 * @param array<string,mixed> $data { sections }: mankai_portal_session_sheet_sections().
 * @return string Escaped markup.
 */
function mankai_portal_session_render_sheet_sections( array $data ) {
	$html = '';
	foreach ( (array) $data['sections'] as $section ) {
		if ( '' !== $section['title'] ) {
			$html .= '<p class="cp-ap-action-sheet__grid-section-title">' . esc_html( $section['title'] ) . '</p>';
		}
		$html .= '<ul class="cp-ap-action-sheet__grid' . ( $section['danger'] ? ' cp-ap-action-sheet__grid--danger' : '' ) . '" role="list" aria-label="' . esc_attr( $section['label'] ) . '">';
		foreach ( $section['tiles'] as $tile ) {
			$html .= '<li class="cp-ap-action-sheet__grid-item"><' . $tile['tag'] . ( 'button' === $tile['tag'] ? ' type="button"' : '' );
			foreach ( $tile['attrs'] as $name => $value ) {
				if ( 'href' === $name ) {
					$html .= ' href="' . esc_url( $value ) . '"';
				}
			}
			$html .= ' class="' . esc_attr( $tile['class'] ) . '"';
			foreach ( $tile['attrs'] as $name => $value ) {
				if ( 'href' !== $name ) {
					$html .= ' ' . esc_attr( $name ) . ( '' === $value ? '' : '="' . esc_attr( $value ) . '"' );
				}
			}
			$html .= '><span class="dashicons dashicons-' . esc_attr( $tile['icon'] ) . '" aria-hidden="true"></span><span class="cp-ap-action-sheet__row-text">' . esc_html( $tile['label'] ) . '</span></' . $tile['tag'] . '></li>';
		}
		$html .= '</ul>';
	}
	return $html;
}
