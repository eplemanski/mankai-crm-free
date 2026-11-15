<?php
/**
 * The pieces of a record pane (Invoices and Quotes) that are computed apart from their markup: the bar's Download link
 * and Actions menu, its Edit and next-step buttons, the quote's needs-attention banner and the "no longer available"
 * notice. Each has a data function in its own feature (workspace-provider.php, workspace-detail.php) and a function
 * here that prints markup from that data. The pane asks mankai_workspace_record_part() for each piece (view `record`
 * of mankai_workspace_view_part(), src/features/workspace/view-parts.php). The PHP page prints the markup; a screen
 * that draws a piece itself gets an empty placeholder in its place
 * (docs/implementation/browser-app/screens/invoice-quote-panes.md). Free code names no screen.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/view-parts.php'; // The shared part printer.
require_once __DIR__ . '/view-frame.php'; // The frame of a record view.

/**
 * The frame of a record pane's sheet: the stage and paper around the sheet's iframe (the one server-made piece), and
 * the quote's banner above them when it has one. The sheet's iframe and the banner's part are the slots' markup.
 *
 * @param string               $base   The pane's class (cp-ws-invd|cp-ws-qtv).
 * @param array<string,string> $slots  `sheet` (the iframe) and, for a quote, `alert`.
 * @return string Escaped markup.
 */
function mankai_workspace_record_frame( $base, array $slots ) {
	$kids = array();
	if ( isset( $slots['alert'] ) ) {
		$kids[] = mankai_workspace_frame_slot( 'alert' );
	}
	$kids[] = mankai_workspace_frame_el(
		'div',
		array( 'class' => $base . '__stage' ),
		array( mankai_workspace_frame_el( 'div', array( 'class' => $base . '__paper' ), array( mankai_workspace_frame_slot( 'sheet' ) ) ) )
	);
	return mankai_workspace_view_frame( 'record', 'record-frame', mankai_workspace_frame_el( 'div', array( 'class' => $base ), $kids ), $slots );
}

/**
 * Prints one piece of a record pane: its markup, or, for a screen that draws the piece itself, a placeholder.
 *
 * @param string              $kind   The piece (record-menu|record-buttons|record-alert|record-missing).
 * @param array<string,mixed> $data   Its data (the data function of the feature).
 * @param callable            $render ( array $data ): void, prints the piece's markup.
 * @return void
 */
function mankai_workspace_record_part( $kind, array $data, $render ) {
	echo mankai_workspace_view_part( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where the markup is made.
		'record',
		$kind,
		$data,
		static function ( array $data ) use ( $render ) {
			ob_start();
			call_user_func( $render, $data );
			return (string) ob_get_clean();
		}
	);
}

/**
 * One row of an Actions menu as data.
 *
 * @param string              $kind   link|button.
 * @param string              $label  Visible words.
 * @param string              $icon   Dashicon name without the prefix.
 * @param array<string,mixed> $attrs  Attributes in print order (href, target, rel, data-*).
 * @param bool                $danger Red item.
 * @return array{kind:string,label:string,icon:string,attrs:array<string,string>,danger:bool}
 */
function mankai_workspace_menu_row( $kind, $label, $icon, array $attrs = array(), $danger = false ) {
	return array(
		'kind'   => 'link' === $kind ? 'link' : 'button',
		'label'  => (string) $label,
		'icon'   => (string) $icon,
		'attrs'  => array_map( 'strval', $attrs ),
		'danger' => (bool) $danger,
	);
}

/**
 * The divider before the destructive rows.
 *
 * @return array{kind:string}
 */
function mankai_workspace_menu_sep() {
	return array( 'kind' => 'sep' );
}

/**
 * The bar's Download link and Actions menu as data.
 *
 * @param string                         $pdf_url The PDF address, or '' when there is none.
 * @param array<int,array<string,mixed>> $items   The menu's rows (mankai_workspace_menu_row(), mankai_workspace_menu_sep()).
 * @return array{download:array{url:string,label:string}|null,menu:array{label:string,items:array<int,array<string,mixed>>}}
 */
function mankai_workspace_record_menu_data( $pdf_url, array $items ) {
	return array(
		'download' => '' !== (string) $pdf_url ? array(
			'url'   => (string) $pdf_url,
			'label' => __( 'Download', 'mankai-crm' ),
		) : null,
		'menu'     => array(
			'label' => __( 'Actions', 'mankai-crm' ),
			'items' => $items,
		),
	);
}

/**
 * The bar's Download link and Actions menu, from their data.
 *
 * @param array<string,mixed> $data mankai_workspace_record_menu_data().
 * @return void
 */
function mankai_workspace_render_record_menu( array $data ) {
	if ( is_array( $data['download'] ) ) {
		echo '<a href="' . esc_url( (string) $data['download']['url'] ) . '" class="crm-btn crm-btn--secondary crm-btn--sm cp-ws-invd-download">';
		echo '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 4v11"/><polyline points="7 10 12 15 17 10"/><path d="M5 20h14"/></svg>';
		echo '<span>' . esc_html( (string) $data['download']['label'] ) . '</span></a>';
	}
	mankai_workspace_render_menupop_open( (string) $data['menu']['label'] );
	foreach ( (array) $data['menu']['items'] as $row ) {
		if ( 'sep' === $row['kind'] ) {
			echo '<div class="cp-ws-menupop__sep"></div>';
			continue;
		}
		mankai_workspace_render_sessions_menupop_item( 'link' === $row['kind'] ? 'a' : 'button', $row['label'], $row['icon'], $row['attrs'], $row['danger'] );
	}
	mankai_workspace_render_menupop_close();
}

/**
 * One bar button as data: Edit, or the quote's next step.
 *
 * @param string              $label   Words.
 * @param string              $variant primary|secondary.
 * @param array<string,mixed> $attrs   Attributes in print order: an href (a link) or the data-* of a button.
 * @return array{label:string,variant:string,attrs:array<string,string>}
 */
function mankai_workspace_bar_button( $label, $variant, array $attrs ) {
	return array(
		'label'   => (string) $label,
		'variant' => 'secondary' === $variant ? 'secondary' : 'primary',
		'attrs'   => array_map( 'strval', $attrs ),
	);
}

/**
 * The bar's Edit and next-step buttons, from their data (either may be null).
 *
 * @param array<string,mixed> $data { edit, next }.
 * @return void
 */
function mankai_workspace_render_record_buttons( array $data ) {
	$classes_of = array(
		'edit' => 'cp-ws-edit-btn',
		'next' => 'cp-ws-quote-next',
	);
	foreach ( $classes_of as $key => $class ) {
		$button = $data[ $key ] ?? null;
		if ( ! is_array( $button ) ) {
			continue;
		}
		$classes = 'crm-btn crm-btn--' . $button['variant'] . ' crm-btn--sm ' . $class;
		if ( isset( $button['attrs']['href'] ) ) {
			echo '<a href="' . esc_url( $button['attrs']['href'] ) . '" class="' . esc_attr( $classes ) . '">' . esc_html( $button['label'] ) . '</a>';
			continue;
		}
		echo '<button type="button" class="' . esc_attr( $classes ) . '"';
		foreach ( $button['attrs'] as $name => $value ) {
			echo ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
		}
		echo '>' . esc_html( $button['label'] ) . '</button>';
	}
}

/**
 * The notice a record pane shows when the record is gone, from its data.
 *
 * @param array{entity:string,text:string} $data The record kind and the words.
 * @return void
 */
function mankai_workspace_render_record_missing( array $data ) {
	$class = 'quote' === $data['entity'] ? 'cp-ws-qtv__missing' : 'cp-ws-invd__missing';
	echo '<p class="' . esc_attr( $class ) . '">' . esc_html( $data['text'] ) . '</p>';
}
