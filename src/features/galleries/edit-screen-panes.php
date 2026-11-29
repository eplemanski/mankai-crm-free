<?php
/**
 * The gallery editor's module panes (route=galleries&cp_edit_gallery=<id>): Access, Gallery settings,
 * Booking details and Questionnaire, with the small scripts that sit beside them. Moved unchanged
 * out of mankai_portal_admin_render_gallery_edit_screen() (sweep 5).
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page script's strings (window.mankaiGalI18n).
 *
 * @param string $cur_status Gallery status.
 * @return array<string,string>
 */
function mankai_portal_gallery_editor_strings( $cur_status ) {
	return array(
		'copied'              => __( 'Copied!', 'mankai-crm' ),
		'copyLink'            => __( 'Copy Link', 'mankai-crm' ),
		'featuredHint'        => __( 'Hover over an image and click the star icon to select your featured image.', 'mankai-crm' ),
		'moduleAccess'        => __( 'Access', 'mankai-crm' ),
		'moduleSettings'      => __( 'Gallery', 'mankai-crm' ),
		'moduleBooking'       => __( 'Booking details', 'mankai-crm' ),
		'moduleQuestionnaire' => __( 'Questionnaire', 'mankai-crm' ),
		'publishedLabel'      => 'delivered' === $cur_status ? __( 'Delivered', 'mankai-crm' ) : __( 'Published', 'mankai-crm' ),
		'unpublishedLabel'    => __( 'Unpublished', 'mankai-crm' ),
		'error'               => __( 'Error', 'mankai-crm' ),
		'requestFailed'       => __( 'Request failed. Please try again.', 'mankai-crm' ),
		'unknownError'        => __( 'unknown error', 'mankai-crm' ),
		'confirmCancel'       => __( 'Cancel', 'mankai-crm' ),
		'saveFailed'          => __( 'Could not save. Please try again.', 'mankai-crm' ),
	);
}

/**
 * The words the gallery mode picker shows: the hint under it and its About gallery modes popup.
 *
 * @return array{hints:array<string,string>,popup:array<string,mixed>}
 */
function mankai_portal_gallery_editor_mode_words() {
	$mode_hints = array(
		'standard'   => __( 'Deliver finished, downloadable images. No client selections.', 'mankai-crm' ),
		'soft_proof' => __( 'The client picks first. You cannot deliver until their picks are in.', 'mankai-crm' ),
	);
	$mode_popup = array(
		'title' => __( 'Gallery modes', 'mankai-crm' ),
		'ok'    => __( 'Got it', 'mankai-crm' ),
		'defs'  => array(
			array(
				'term' => __( 'Proofing first', 'mankai-crm' ),
				'desc' => __( 'Upload previews for the client to choose from. They heart their favourites and submit; you then edit those files, upload them to this same gallery, and deliver it. Delivery stays blocked until their picks are in.', 'mankai-crm' ),
			),
			array(
				'term' => __( 'Finished photos only', 'mankai-crm' ),
				'desc' => __( 'You are uploading edited images and no selections are needed. Deliver whenever you are ready, and the client can download and order prints.', 'mankai-crm' ),
			),
		),
	);
	return array(
		'hints' => $mode_hints,
		'popup' => $mode_popup,
	);
}

/*
 * Removed (2026-10): mankai_portal_gallery_editor_print_deliver_script(), the inline script that put a
 * fixed sentence in front of Deliver (the client "will be emailed", whether or not an email went
 * out) and posted the editor form. Deliver now opens a dialog built for the gallery as it is
 * (deliver-confirm.php) and is sent by assets/js/gallery-editor-proofs.js. Its only caller was the
 * rail (edit-screen-sections.php); no lazy map or string names it, and GalleryExpiryTest now looks
 * for the closing-date sentence in deliver-confirm.php.
 */
