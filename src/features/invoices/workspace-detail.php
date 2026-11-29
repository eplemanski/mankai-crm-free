<?php
/**
 * The invoice view: the right pane of the invoices workspace.
 *
 * The pane shows the invoice itself and nothing else: the invoice sheet
 * (mankai_portal_invoice_sheet_html(), the same document as the PDF and the
 * editor's preview) in an 816px iframe that assets/js/invoice-sheet-frame.js
 * scales to the pane. The client's record and the session it bills are in
 * the Actions menu (Open client, Open session).
 *
 * Standalone invoices are edited on the full-screen editor (route
 * invoices-edit, editor.php). The action bar is in workspace-provider.php;
 * the CSS is assets/css/surfaces/invoices-workspace.css.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_enqueue_scripts', 'mankai_workspace_invoices_enqueue_sheet_frame' );

/**
 * Enqueue the sheet-fitting script on the two screens that show the invoice
 * sheet in an iframe: the invoices workspace (this view, also when it is
 * swapped in over AJAX) and the invoice editor, whose script calls it.
 *
 * @return void
 */
function mankai_workspace_invoices_enqueue_sheet_frame() {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) || ! function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) || ! mankai_admin_portal_is_mankai_admin_request() ) {
		return;
	}
	$route = function_exists( 'mankai_portal_invoice_editor_current_route' ) ? mankai_portal_invoice_editor_current_route() : '';
	if ( ! in_array( $route, array( 'invoices', 'invoices-edit' ), true ) ) {
		return;
	}
	$rel  = 'assets/js/invoice-sheet-frame.js';
	$path = trailingslashit( dirname( MANKAI_PORTAL_FILE ) ) . $rel;
	$ver  = file_exists( $path ) ? (string) filemtime( $path ) : ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0' );
	// Enqueued before the page renders, so it prints ahead of invoice-editor.js.
	wp_enqueue_script( 'mankai-invoice-sheet-frame', plugins_url( $rel, MANKAI_PORTAL_FILE ), array(), $ver, true );
}

/**
 * The render_detail provider callback: the invoice sheet.
 *
 * @param int $pid Account ID (standalone invoice, session or project).
 * @return void
 */
function mankai_workspace_invoices_render_detail( $pid ) {
	$pid   = absint( $pid );
	$model = ( get_post( $pid ) && function_exists( 'mankai_portal_invoice_sheet_model' ) ) ? mankai_portal_invoice_sheet_model( $pid ) : array();
	if ( empty( $model ) ) {
		mankai_workspace_record_part(
			'record-missing',
			array(
				'entity' => 'invoice',
				'text'   => __( 'This invoice is no longer available.', 'mankai-crm' ),
			),
			'mankai_workspace_render_record_missing'
		);
		return;
	}

	ob_start();
	mankai_workspace_invoices_render_sheet( $model );
	echo mankai_workspace_record_frame( 'cp-ws-invd', array( 'sheet' => (string) ob_get_clean() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where the markup is made.
}

/**
 * The invoice sheet in a sandboxed iframe (the stage and paper around it are the record frame,
 * mankai_workspace_record_frame()).
 *
 * The sandbox allows no scripts; allow-same-origin only lets this page read
 * the sheet's height. srcdoc holds a whole HTML document, so it is encoded
 * once more for the attribute: esc_attr() alone keeps the entities already in
 * the document (a client's "&lt;") as they are, and the browser would decode
 * them into markup.
 *
 * @param array<string,mixed> $model mankai_portal_invoice_sheet_model().
 * @return void
 */
function mankai_workspace_invoices_render_sheet( array $model ) {
	$sheet = mankai_portal_invoice_sheet_html( $model, 'screen' );
	/* translators: %s: invoice number */
	$title = '' !== (string) ( $model['inv_no'] ?? '' ) ? sprintf( __( 'Invoice #%s', 'mankai-crm' ), (string) $model['inv_no'] ) : __( 'Invoice', 'mankai-crm' );

	echo '<iframe class="cp-ws-invd__frame" data-cp-invoice-sheet-frame title="' . esc_attr( $title ) . '" sandbox="allow-same-origin" srcdoc="' . esc_attr( htmlspecialchars( $sheet, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) ) . '"></iframe>';
}
