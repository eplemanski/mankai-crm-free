<?php
/**
 * Resource `sessions`, the rows of the session view's Actions menu and the tiles of its action sheet
 * (src/features/sessions/actions-menu-rows.php) shaped for the browser (screens/sessions/view/menu.js): the rows before the
 * ones a module adds, the rows after them, and the sheet's grids.
 * Words are the text the page shows; an address goes through mankai_app_url() and the attributes through
 * mankai_app_part_attrs(). Registered in ./sessions-parts.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The menu's rows.
 *
 * @param array<string,mixed> $data { rows } from mankai_portal_session_menu_rows_before() or ..._after().
 * @return array{rows:array<int,array<string,mixed>>}
 */
function mankai_app_shape_sessions_part_menu_rows( array $data ) {
	$rows = array();
	foreach ( (array) $data['rows'] as $row ) {
		if ( 'sep' === $row['kind'] ) {
			$rows[] = array( 'kind' => 'sep' );
			continue;
		}
		$rows[] = array(
			'kind'   => 'link' === $row['kind'] ? 'link' : 'button',
			'label'  => mankai_app_sessions_text( esc_html( (string) $row['label'] ) ),
			'icon'   => sanitize_html_class( (string) $row['icon'] ),
			'danger' => (bool) $row['danger'],
			'attrs'  => mankai_app_part_attrs( (array) $row['attrs'] ),
		);
	}
	return array( 'rows' => $rows );
}

/**
 * The action sheet's grids (Finance, Actions, the danger zone) and their tiles.
 *
 * @param array<string,mixed> $data { sections } from mankai_portal_session_sheet_sections().
 * @return array{sections:array<int,array<string,mixed>>}
 */
function mankai_app_shape_sessions_part_sheet( array $data ) {
	$sections = array();
	foreach ( (array) $data['sections'] as $section ) {
		$tiles = array();
		foreach ( (array) $section['tiles'] as $tile ) {
			$tiles[] = array(
				'tag'   => 'a' === $tile['tag'] ? 'a' : 'button',
				'class' => trim( (string) preg_replace( '/[^A-Za-z0-9 _\-]/', '', (string) $tile['class'] ) ),
				'icon'  => sanitize_html_class( (string) $tile['icon'] ),
				'label' => mankai_app_sessions_text( esc_html( (string) $tile['label'] ) ),
				'attrs' => mankai_app_part_attrs( (array) $tile['attrs'] ),
			);
		}
		$sections[] = array(
			'title'  => mankai_app_sessions_text( esc_html( (string) $section['title'] ) ),
			'label'  => mankai_app_sessions_text( esc_html( (string) $section['label'] ) ),
			'danger' => (bool) $section['danger'],
			'tiles'  => $tiles,
		);
	}
	return array( 'sections' => $sections );
}
