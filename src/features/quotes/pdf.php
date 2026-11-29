<?php
/**
 * The quote as a PDF: the quote sheet (sheet-html.php) rendered by dompdf.
 *
 * One document for both uses: the copy attached to the "Quote sent" email
 * (mankai_quote_generate_pdf(), stored in the private folder, outside the
 * website where the host allows it: src/features/private-media/) and the
 * download staff and the client get (mankai_portal_quote_pdf_url(), a signed
 * admin-post link that checks who is asking, rendered fresh each time). The
 * copies older versions kept in uploads/quote-pdfs, which any visitor could
 * fetch on nginx, are moved in by pdf-migrate.php.
 *
 * To enable PDFs: composer require dompdf/dompdf (vendor/autoload.php is
 * detected automatically). Without it, quotes still send, with no attachment.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The folder the email copies go to: quote-pdfs in the private folder, never the uploads folder. A quote PDF
 * holds the client's name and prices, and a deny file in uploads protects nothing on nginx.
 *
 * @return string '' when the private folder can't be used (the email then goes without the PDF).
 */
function mankai_quote_get_pdf_dir() {
	if ( ! function_exists( 'mankai_private_media_storage_root' ) ) {
		return '';
	}
	if ( function_exists( 'mankai_private_media_ensure_protected_dir' ) ) {
		mankai_private_media_ensure_protected_dir();
	}
	$root = (string) mankai_private_media_storage_root();
	if ( '' === $root ) {
		return '';
	}
	$dir = $root . '/quote-pdfs';
	if ( ! is_dir( $dir ) ) {
		mankai_private_media_mkdir( $dir );
	}
	return is_dir( $dir ) ? $dir : '';
}

/**
 * Whether dompdf is there to render a quote.
 *
 * @return bool
 */
function mankai_portal_quote_pdf_available() {
	return (bool) mankai_portal_invoice_pdf_available();
}

/**
 * Render a quote to PDF bytes.
 *
 * @param int $quote_id Quote post ID.
 * @return array{bytes:string,filename:string}|null Null when dompdf is missing or rendering fails.
 */
function mankai_quote_pdf_render( $quote_id ) {
	return mankai_i18n_with(
		'client',
		static function () use ( $quote_id ) {
			return mankai_quote_pdf_render_sheet( $quote_id );
		},
		mankai_i18n_record_client_id( $quote_id )
	);
}

/**
 * Render a quote to PDF bytes, in the words the studio's clients read (mankai_quote_pdf_render()).
 *
 * @param int $quote_id Quote post ID.
 * @return array{bytes:string,filename:string}|null Null when dompdf is missing or rendering fails.
 */
function mankai_quote_pdf_render_sheet( $quote_id ) {
	$model = mankai_quote_sheet_model( absint( $quote_id ) );
	if ( empty( $model ) || ! mankai_portal_quote_pdf_available() ) {
		return null;
	}

	// SEC-007: harden dompdf (no remote fetch) and inline same-site branding images first.
	require_once trailingslashit( MANKAI_PORTAL_DIR ) . 'src/features/private-media/pdf-security.php';
	$html = mankai_pdf_inline_local_images( mankai_quote_sheet_html( $model, 'pdf' ) );

	try {
		$dompdf = new \Dompdf\Dompdf( mankai_pdf_safe_dompdf_options() );
		$html = mankai_pdf_prepare_html( $html );
		mankai_pdf_register_fonts( $dompdf );
		$dompdf->loadHtml( $html );
		$dompdf->render();
		mankai_portal_doc_sheet_pdf_page_numbers( $dompdf );
		return array(
			'bytes'    => (string) $dompdf->output(),
			'filename' => mankai_portal_quote_pdf_filename( (string) $model['title'] ),
		);
	} catch ( \Throwable $e ) {
		mankai_log( 'Mankai quote PDF error: ' . $e->getMessage() );
		return null;
	}
}

/**
 * Where a quote's stored PDF lives. The name carries 32 hex characters of a keyed hash, so it
 * cannot be guessed on hosts where the folder's deny file is ignored (nginx).
 *
 * @param int  $quote_id Quote post ID.
 * @param bool $legacy   The short name older versions used (8 hex characters), for clean-up.
 * @return string '' when there is no private folder to keep it in.
 */
function mankai_quote_pdf_file_path( $quote_id, $legacy = false ) {
	$quote_id = absint( $quote_id );
	$dir      = mankai_quote_get_pdf_dir();
	$tag      = $legacy ? substr( md5( $quote_id . wp_salt() ), 0, 8 ) : substr( hash_hmac( 'sha256', 'quote-pdf-' . $quote_id, wp_salt() ), 0, 32 );
	return '' === $dir ? '' : $dir . '/quote-' . $quote_id . '-' . $tag . '.pdf';
}

/**
 * Store the PDF for the "Quote sent" email and return its path.
 *
 * @param int $quote_id Quote post ID.
 * @return string '' when there is no PDF (dompdf missing or rendering failed).
 */
function mankai_quote_generate_pdf( $quote_id ) {
	$quote_id = absint( $quote_id );
	$path     = mankai_quote_pdf_file_path( $quote_id );
	$pdf      = '' !== $path ? mankai_quote_pdf_render( $quote_id ) : null;
	if ( ! $pdf || '' === $pdf['bytes'] ) {
		return '';
	}
	if ( file_exists( mankai_quote_pdf_file_path( $quote_id, true ) ) ) {
		wp_delete_file( mankai_quote_pdf_file_path( $quote_id, true ) );
	}
	file_put_contents( $path, $pdf['bytes'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a generated file in the plugin's private folder.
	return file_exists( $path ) ? $path : '';
}

/**
 * Whether the current user may see this quote's PDF: staff who may see the
 * quote, or the client it is for once it has been sent (never a draft or a
 * quote a newer one replaced).
 *
 * @param int $quote_id Quote post ID.
 * @return bool
 */
function mankai_portal_user_can_view_quote( $quote_id ) {
	$quote = mankai_quote_get( absint( $quote_id ) );
	if ( ! $quote ) {
		return false;
	}
	if ( current_user_can( 'manage_options' ) ) {
		return true;
	}
	// Delegated staff: the registered cp_portal_staff_access_* capabilities (A6-15).
	if ( mankai_portal_user_can_staff_access_entity( get_current_user_id(), (int) $quote['id'] ) ) {
		return true;
	}
	$owner = absint( $quote['client_user_id'] ?? 0 );
	return $owner && get_current_user_id() === $owner && mankai_quote_client_can_see( $quote );
}

/**
 * Signed download URL for a quote PDF.
 *
 * @param int $quote_id Quote post ID.
 * @return string Empty when PDF export is unavailable.
 */
function mankai_portal_quote_pdf_url( $quote_id ) {
	$quote_id = absint( $quote_id );
	if ( ! $quote_id || ! mankai_portal_quote_pdf_available() || ! mankai_quote_get( $quote_id ) ) {
		return '';
	}
	return wp_nonce_url(
		admin_url( 'admin-post.php?action=mankai_portal_quote_pdf&quote=' . $quote_id ),
		'mankai_portal_quote_pdf_' . $quote_id
	);
}

/**
 * Download filename for a quote PDF.
 *
 * @param string $title Quote title.
 * @return string
 */
function mankai_portal_quote_pdf_filename( $title ) {
	$slug = sanitize_title( (string) $title );
	return ( '' !== $slug ? $slug : 'quote' ) . '.pdf';
}

/**
 * Render a quote to PDF bytes for download.
 *
 * @param int $quote_id Quote post ID.
 * @return array{bytes:string,filename:string}|null
 */
function mankai_portal_quote_generate_pdf( $quote_id ) {
	return mankai_quote_pdf_render( $quote_id );
}

/**
 * Stream a quote PDF to someone who may see it.
 *
 * @param int    $quote_id    Quote post ID.
 * @param string $disposition attachment|inline.
 * @return void
 */
function mankai_portal_quote_pdf_stream( $quote_id, $disposition = 'attachment' ) {
	$quote_id = absint( $quote_id );
	if ( ! $quote_id ) {
		wp_die( esc_html__( 'Invalid quote.', 'mankai-crm' ), '', array( 'response' => 400 ) );
	}
	if ( ! mankai_portal_user_can_view_quote( $quote_id ) ) {
		wp_die( esc_html__( 'You do not have permission to view this quote.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}
	$pdf = mankai_portal_quote_generate_pdf( $quote_id );
	if ( ! $pdf || '' === $pdf['bytes'] ) {
		wp_die( esc_html__( 'PDF export is not available for this quote.', 'mankai-crm' ), '', array( 'response' => 500 ) );
	}
	$disposition = ( 'inline' === $disposition ) ? 'inline' : 'attachment';
	$filename    = preg_replace( '/[^A-Za-z0-9._-]+/', '-', (string) $pdf['filename'] );

	nocache_headers();
	header( 'Content-Type: application/pdf' );
	header( 'Content-Disposition: ' . $disposition . '; filename="' . $filename . '"' );
	header( 'Content-Length: ' . strlen( $pdf['bytes'] ) );
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF payload.
	echo $pdf['bytes'];
	exit;
}

/**
 * The admin-post handler: download a quote PDF.
 *
 * @return void
 */
function mankai_portal_quote_pdf_download() {
	$quote_id = isset( $_GET['quote'] ) ? absint( wp_unslash( $_GET['quote'] ) ) : 0;
	$nonce    = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
	if ( ! $quote_id || ! wp_verify_nonce( $nonce, 'mankai_portal_quote_pdf_' . $quote_id ) ) {
		wp_die( esc_html__( 'Security check failed.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}
	mankai_portal_quote_pdf_stream( $quote_id, 'attachment' );
}
add_action( 'admin_post_mankai_portal_quote_pdf', 'mankai_portal_quote_pdf_download' );
