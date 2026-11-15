<?php
/**
 * The file preview popup's stylesheet and script, printed on the staff pages that load answers over AJAX.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Print the shared file stylesheet and the preview popup's script where the call is (what
 * mankai_fu_viewer_assets() returns, printed instead of handed back). A function missing its pieces prints nothing.
 *
 * @return void
 */
function mankai_fb_print_file_viewer_assets() {
	if ( ! function_exists( 'mankai_fu_viewer_assets' ) ) {
		return;
	}
	$rel  = 'assets/css/file-uploads.css';
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( file_exists( $path ) ) {
		wp_register_style( 'mankai-file-uploads', trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), (string) filemtime( $path ) );
		wp_print_styles( 'mankai-file-uploads' );
	}
	mankai_portal_print_script_file(
		'mankai-file-viewer',
		'assets/js/file-viewer.js',
		array(
			'mankaiFileViewerI18n' => array(
				'download'  => __( 'Download', 'mankai-crm' ),
				'close'     => __( 'Close', 'mankai-crm' ),
				'noPreview' => __( 'There is no preview for this type of file. Use Download to open it.', 'mankai-crm' ),
			),
		)
	);
}
