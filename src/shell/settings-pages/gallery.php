<?php
/**
 * Settings > Gallery > Uploads: the largest photo, and the video add-on's Videos card through its hook.
 * Image protection is gallery-protection.php and gallery-watermark.php; Upselling and Print shipping are
 * gallery-sales.php. All four save in the `gallery` step of settings-save.php, each only when its own fields are
 * on the form.
 *
 * Built as nodes (settings-nodes.php): the PHP page prints them, and the browser-drawn page draws the same list.
 * What a module prints on the uploads-cards action is kept as a server-made piece.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Uploads page: the largest photo staff may upload (option mankai_portal_gallery_max_photo_mb, 200 MB by
 * default), then the video module's Videos card when it is on (mankai_admin_portal_settings_gallery_uploads_card_nodes
 * filter).
 *
 * @return void
 */
function mankai_admin_portal_settings_render_gallery_uploads() {
	mankai_settings_print( mankai_admin_portal_settings_gallery_uploads_nodes() );
}

/**
 * Uploads page, as nodes: the Uploads card, then the cards a module adds through the
 * mankai_admin_portal_settings_gallery_uploads_card_nodes filter (as nodes), then what a callback still on the old
 * mankai_admin_portal_settings_gallery_uploads_cards action prints, as a server-made piece.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_gallery_uploads_nodes() {
	$mb    = function_exists( 'mankai_gallery_ingest_max_bytes' ) ? max( 1, (int) round( mankai_gallery_ingest_max_bytes( 'photo' ) / 1048576 ) ) : 200;
	$piece = function_exists( 'mankai_gallery_upload_chunk_size' ) ? mankai_gallery_upload_chunk_size() : 0;
	$rows  = array(
		mankai_settings_n_row(
			array(
				'label' => __( 'Largest photo', 'mankai-crm' ),
				'hint'  => __( 'Photos bigger than this are turned away. Camera JPEGs are usually under 50 MB; large TIFFs can be several hundred.', 'mankai-crm' ),
				'for'   => 'cps-gal-max-photo',
			),
			array(
				mankai_settings_n_input(
					array(
						'type'        => 'number',
						'id'          => 'cps-gal-max-photo',
						'name'        => 'cps[gallery_max_photo_mb]',
						'value'       => (string) $mb,
						'suffix'      => 'MB',
						'placeholder' => '200',
						'size'        => 'short',
						'attrs'       => array(
							'min'              => 1,
							'max'              => 4096,
							'step'             => 1,
							'inputmode'        => 'numeric',
							'aria-describedby' => 'cps-gal-max-photo-hint',
						),
					)
				),
			)
		),
	);
	if ( $piece > 0 ) {
		$rows[] = mankai_settings_n_row(
			array(
				'label' => __( 'Piece size', 'mankai-crm' ),
				/* translators: %s: a file size, e.g. "8 MB" */
				'hint'  => sprintf( __( 'This server takes %s per request, so bigger files are sent in pieces of that size.', 'mankai-crm' ), size_format( $piece ) ),
			),
			array( mankai_settings_n_el( 'span', array( 'class' => 'cps-field-status' ), array( size_format( $piece ) ) ) )
		);
	}
	$nodes = array(
		mankai_settings_n_card(
			'cps-sec-gallery-uploads',
			__( 'Uploads', 'mankai-crm' ),
			array(
				'desc' => __( 'Files you add to a gallery. Big ones go up in pieces and carry on where they stopped if the connection drops.', 'mankai-crm' ),
				'icon' => 'upload',
				'tone' => 'rose',
			),
			$rows
		),
	);
	/**
	 * More cards on the Uploads page (the video add-on's Videos card), as nodes. Their fields post with the page's form.
	 *
	 * @param array<int,array<string,mixed>> $cards Nodes, empty without a module.
	 */
	$cards = apply_filters( 'mankai_admin_portal_settings_gallery_uploads_card_nodes', array() );
	return array_merge(
		$nodes,
		is_array( $cards ) ? array_values( $cards ) : array(),
		mankai_settings_n_legacy_action( 'mankai_admin_portal_settings_gallery_uploads_cards' )
	);
}
