<?php
/**
 * Invoice PDF export.
 *
 * Generates a professional, branded PDF invoice server-side via dompdf (already
 * vendored for the quote system) instead of relying on the browser print
 * dialog. Falls back gracefully (button hidden) when dompdf is unavailable.
 *
 * The document is the invoice sheet (sheet.php, sheet-html.php): table-based,
 * because dompdf does not support flexbox/grid, so the PDF and the on-screen
 * sheet look the same.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether server-side PDF generation is available (dompdf autoloadable).
 *
 * @return bool
 */
function mankai_portal_invoice_pdf_available() {
	if ( class_exists( 'Dompdf\\Dompdf' ) ) {
		return true;
	}
	$autoload = trailingslashit( MANKAI_PORTAL_DIR ) . 'vendor/autoload.php';
	if ( is_readable( $autoload ) ) {
		require_once $autoload;
	}
	return class_exists( 'Dompdf\\Dompdf' );
}

/**
 * Whether the current user may view/download this invoice.
 *
 * @param int $entity_id Invoice/project/session post ID.
 * @return bool
 */
function mankai_portal_user_can_view_invoice( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || ! get_post( $entity_id ) ) {
		return false;
	}
	if ( current_user_can( 'manage_options' ) ) {
		return true;
	}
	// Delegated staff: the registered cp_portal_staff_access_* capabilities, not
	// the never-defined cp_portal_current_user_is_staff() this used to call (A6-15).
	if ( mankai_portal_user_can_staff_access_entity( get_current_user_id(), $entity_id ) ) {
		return true;
	}
	$owner = (int) get_post_meta( $entity_id, 'mankai_client_user_id', true );
	if ( ! $owner || get_current_user_id() !== $owner ) {
		return false;
	}
	// The client never sees a standalone invoice before it is sent or after it is canceled.
	return mankai_portal_invoice_is_client_visible( $entity_id );
}

/**
 * Signed download URL for an invoice PDF.
 *
 * @param int $entity_id Invoice/project/session post ID.
 * @return string Empty when PDF export is unavailable.
 */
function mankai_portal_invoice_pdf_url( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || ! mankai_portal_invoice_pdf_available() ) {
		return '';
	}
	return wp_nonce_url(
		admin_url( 'admin-post.php?action=mankai_portal_invoice_pdf&invoice=' . $entity_id ),
		'mankai_portal_invoice_pdf_' . $entity_id
	);
}

/**
 * Download filename for an invoice PDF.
 *
 * @param array<string,mixed> $model Invoice model.
 * @return string
 */
function mankai_portal_invoice_pdf_filename( $model ) {
	$no = isset( $model['inv_no'] ) ? (string) $model['inv_no'] : '';
	$no = preg_replace( '/[^A-Za-z0-9_-]+/', '', str_replace( '#', '', $no ) );
	if ( '' === $no ) {
		$no = (string) absint( $model['entity_id'] ?? 0 );
	}
	return 'Invoice-' . $no . '.pdf';
}

/**
 * Accent color for the PDF (portal foundation primary, else near-black).
 *
 * @return string Hex color.
 */
function mankai_portal_invoice_pdf_accent() {
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		$s      = mankai_portal_get_portal_foundation_settings();
		$colors = is_array( $s['colors'] ?? null ) ? $s['colors'] : array();
		$hex    = sanitize_hex_color( (string) ( $colors['primary'] ?? '' ) );
		if ( $hex ) {
			return $hex;
		}
	}
	return '#0f172a';
}

/**
 * Build the full PDF HTML document for an invoice.
 *
 * The PDF is the invoice sheet (src/features/invoices/sheet-html.php), the same
 * document the staff invoice view and the editor preview show.
 *
 * @param array<string,mixed> $model From mankai_portal_invoice_document_get_model(), or an
 *                                   invoice sheet model (mankai_portal_invoice_sheet_model()).
 * @return string
 */
function mankai_portal_invoice_build_pdf_html( $model ) {
	$model = is_array( $model ) ? $model : array();
	if ( ! isset( $model['lines'] ) ) {
		$model = mankai_portal_invoice_sheet_model( absint( $model['entity_id'] ?? 0 ) );
	}
	return mankai_portal_invoice_sheet_html( $model, 'pdf' );
}

/**
 * Render an invoice to PDF bytes.
 *
 * @param int $entity_id Invoice/project/session post ID.
 * @return array{bytes:string,filename:string}|null
 */
function mankai_portal_invoice_generate_pdf( $entity_id ) {
	return mankai_i18n_with(
		'client',
		static function () use ( $entity_id ) {
			return mankai_portal_invoice_render_pdf( $entity_id );
		},
		mankai_i18n_record_client_id( $entity_id )
	);
}

/**
 * Render an invoice to PDF bytes, in the words the studio's clients read (mankai_portal_invoice_generate_pdf()).
 *
 * @param int $entity_id Invoice/project/session post ID.
 * @return array{bytes:string,filename:string}|null
 */
function mankai_portal_invoice_render_pdf( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return null;
	}
	$model = mankai_portal_invoice_document_get_model( $entity_id, 0 );
	if ( ! $model ) {
		return null;
	}
	if ( ! mankai_portal_invoice_pdf_available() ) {
		return null;
	}

	$html = mankai_portal_invoice_build_pdf_html( $model );

	// SEC-007: harden Dompdf (no remote fetch) and pre-inline same-site branding images.
	require_once trailingslashit( MANKAI_PORTAL_DIR ) . 'src/features/private-media/pdf-security.php';
	$html = mankai_pdf_inline_local_images( $html );

	try {
		$dompdf = new \Dompdf\Dompdf( mankai_pdf_safe_dompdf_options() );
		$html = mankai_pdf_prepare_html( $html );
		mankai_pdf_register_fonts( $dompdf );
		$dompdf->loadHtml( $html );
		$dompdf->render();
		mankai_portal_invoice_pdf_page_numbers( $dompdf );
		return array(
			'bytes'    => (string) $dompdf->output(),
			'filename' => mankai_portal_invoice_pdf_filename( $model ),
		);
	} catch ( \Throwable $e ) {
		mankai_log( 'Mankai invoice PDF error: ' . $e->getMessage() );
		return null;
	}
}

/**
 * Draws "Page 1 of 3" in the footer of every page, when the PDF has more than one.
 *
 * @param \Dompdf\Dompdf $dompdf A rendered invoice sheet.
 * @return void
 */
function mankai_portal_invoice_pdf_page_numbers( $dompdf ) {
	mankai_portal_doc_sheet_pdf_page_numbers( $dompdf );
}

/**
 * Stream a generated invoice PDF to the browser.
 *
 * @param int    $entity_id   Invoice post ID.
 * @param string $disposition attachment|inline.
 * @return void
 */
function mankai_portal_invoice_pdf_stream( $entity_id, $disposition = 'attachment' ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		wp_die( esc_html__( 'Invalid invoice.', 'mankai-crm' ), '', array( 'response' => 400 ) );
	}

	if ( ! mankai_portal_user_can_view_invoice( $entity_id ) ) {
		wp_die( esc_html__( 'You do not have permission to view this invoice.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}

	$pdf = mankai_portal_invoice_generate_pdf( $entity_id );
	if ( ! $pdf || '' === $pdf['bytes'] ) {
		wp_die( esc_html__( 'PDF export is not available on this server.', 'mankai-crm' ), '', array( 'response' => 500 ) );
	}

	$disposition = ( 'inline' === $disposition ) ? 'inline' : 'attachment';

	nocache_headers();
	header( 'Content-Type: application/pdf' );
	header( 'Content-Disposition: ' . $disposition . '; filename="' . $pdf['filename'] . '"' );
	header( 'Content-Length: ' . strlen( $pdf['bytes'] ) );
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF payload.
	echo $pdf['bytes'];
	exit;
}

/**
 * Admin-post handler: stream an invoice PDF as a download.
 *
 * @return void
 */
function mankai_portal_invoice_pdf_download() {
	$entity_id = isset( $_GET['invoice'] ) ? absint( wp_unslash( $_GET['invoice'] ) ) : 0;
	$nonce     = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'mankai_portal_invoice_pdf_' . $entity_id ) ) {
		wp_die( esc_html__( 'Security check failed.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}
	mankai_portal_invoice_pdf_stream( $entity_id, 'attachment' );
}
add_action( 'admin_post_mankai_portal_invoice_pdf', 'mankai_portal_invoice_pdf_download' );
