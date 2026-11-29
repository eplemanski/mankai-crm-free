<?php
/**
 * The staff gallery editor's Selections tab: the client's picks, their status, the exports,
 * and the "Copy file names" side panel that turns the picks into a search for a photo editor.
 *
 * Once the picks are in, the tab and all three exports read the pick record (pick-record.php),
 * not the photos still in the gallery: a pick stays listed with its file name and note after its
 * proof is removed, and says where it stands (Proof, Finished file uploaded, Removed).
 *
 * Rendered by mankai_portal_admin_render_gallery_edit_screen() (renderer.php). The lists come from
 * pick-names.php; assets/js/gallery-pick-names.js switches editors and copies.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/pick-names.php';

/**
 * The Selections tab.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $gallery    mankai_portal_get_gallery() row.
 * @param array<int,array>    $images     All gallery images.
 * @return void
 */
function mankai_gallery_staff_selections_panel( $gallery_id, array $gallery, array $images ) {
	$gallery_id = absint( $gallery_id );
	$picks      = mankai_gallery_picks_with_status( $gallery_id, $images ); // The record's once the picks are in (pick-record.php).
	$n_sel      = count( $picks );
	$status     = (string) ( $gallery['gallery_status'] ?? '' );

	echo '<div class="cp-g-panel" id="cp-g-panel-selections">';
	mankai_gallery_staff_selection_banners( $gallery_id, $gallery, $n_sel );
	mankai_gallery_staff_selection_lost_note( $gallery_id );

	echo '<div class="cp-g-sel-records-surface">';
	if ( $n_sel > 0 ) {
		list( $sel_export_url, $sel_zip_url ) = mankai_gallery_staff_selection_export_urls( $gallery_id );

		echo '<div class="crm-table-wrap cp-ap-card-list-wrap cp-ap-card-list-wrap--with-toolbar cp-g-sel-table-wrap cp-g-sel-table-wrap--footer-bar">';
		echo '<div class="cp-ap-list-body cp-g-sel-list-body">';
		echo '<table class="crm-table crm-table--hover crm-table--responsive cp-ap-card-table cp-g-sel-table" id="cp-g-sel-table">';
		echo '<thead><tr>';
		echo '<th scope="col" class="cp-g-sel-col-photo">' . esc_html__( 'Photo', 'mankai-crm' ) . '</th>';
		echo '<th scope="col" class="cp-g-sel-col-file">' . esc_html__( 'Filename', 'mankai-crm' ) . '</th>';
		echo '<th scope="col" class="cp-g-sel-col-notes">' . esc_html__( 'Notes', 'mankai-crm' ) . '</th>';
		echo '<th scope="col" class="cp-g-sel-col-actions">' . esc_html__( 'Actions', 'mankai-crm' ) . '</th>';
		echo '</tr></thead><tbody>';
		mankai_gallery_staff_selection_rows( $gallery_id, $picks, 'delivered' === $status );
		echo '</tbody></table>';
		echo '</div>'; // list-body

		mankai_gallery_staff_selection_toolbar( $n_sel, $sel_export_url, $sel_zip_url );

		echo '</div>'; // table-wrap
	} else {
		echo '<div class="crm-empty crm-empty--ap-list cp-g-sel-empty" role="status">';
		echo function_exists( 'mankai_illust_empty_markup' ) ? mankai_illust_empty_markup( 'client-favorites' ) : '<span class="dashicons dashicons-heart crm-empty__icon-dash" aria-hidden="true"></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_illust_markup(); the fallback is a fixed string.
		echo '<p class="crm-empty__title">' . esc_html__( 'No selections yet', 'mankai-crm' ) . '</p>';
		echo '<p class="crm-empty__text">' . esc_html__( 'When the client favorites photos, they will show up here.', 'mankai-crm' ) . '</p>';
		$preview_url = function_exists( 'mankai_portal_gallery_get_preview_url' ) ? (string) mankai_portal_gallery_get_preview_url( $gallery_id ) : '';
		if ( '' !== $preview_url ) {
			echo '<a href="' . esc_url( $preview_url ) . '" class="crm-btn crm-btn--secondary crm-empty__cta" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Preview the client gallery', 'mankai-crm' ) . '</a>';
		}
		echo '</div>';
	}
	echo '</div>'; // records-surface

	echo '</div>'; // panel selections
}

/**
 * Submission and extras-payment banners above the picks.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $gallery    Gallery row.
 * @param int                 $n_sel      Number of picks.
 * @return void
 */
function mankai_gallery_staff_selection_banners( $gallery_id, array $gallery, $n_sel ) {
	$sel_submitted    = (bool) get_post_meta( $gallery_id, 'mankai_selections_submitted', true );
	$sel_submitted_at = sanitize_text_field( (string) get_post_meta( $gallery_id, 'mankai_selections_submitted_at', true ) );
	$extras_paid      = (bool) get_post_meta( $gallery_id, 'mankai_selections_extras_paid', true );
	$extras_paid_at   = sanitize_text_field( (string) get_post_meta( $gallery_id, 'mankai_selections_extras_paid_at', true ) );
	$alert_icon       = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';

	// Payment / submission status banner.
	if ( ! $sel_submitted && ! empty( $gallery['selection_enabled'] ) && 'delivered' !== (string) ( $gallery['gallery_status'] ?? '' ) ) {
		echo '<div class="cp-g-banner cp-g-banner--warning" role="status">';
		echo $alert_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG above.
		echo esc_html__( 'Delivery stays locked until the client submits their selections for edits.', 'mankai-crm' );
		echo '</div>';
	}
	if ( $sel_submitted ) {
		$submitted_date = mankai_portal_local_date_label( $sel_submitted_at, 'M j, Y g:ia' );
		echo '<div class="cp-g-banner cp-g-banner--success" role="status">';
		echo '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';
		/* translators: %s: date and time the client submitted their picks */
		echo esc_html( $submitted_date ? sprintf( __( 'Selections submitted on %s', 'mankai-crm' ), $submitted_date ) : __( 'Selections submitted', 'mankai-crm' ) );
		echo '</div>';
	}

	// Extra photos sent while no payment processor was connected: the studio bills them (client-picks.php).
	$billed = mankai_portal_gallery_extras_billed_later( $gallery_id );
	if ( $billed ) {
		mankai_gallery_staff_bill_later_banner( $billed );
		return;
	}

	// Extras payment status: the client's included photos (the number they see), and only when extras cost money.
	$included_imgs = (int) mankai_portal_resolve_included_images_for_gallery( $gallery );
	$extras_free   = ! $extras_paid && mankai_portal_gallery_extras_owed( $gallery, $n_sel ) <= 0;
	if ( $included_imgs <= 0 || $n_sel <= $included_imgs || $extras_free ) {
		return;
	}
	$extras_count = $n_sel - $included_imgs;
	if ( $extras_paid ) {
		$paid_date = mankai_portal_local_date_label( $extras_paid_at, 'M j, Y g:ia' );
		echo '<div class="cp-g-banner cp-g-banner--info" role="status">';
		echo '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>';
		echo esc_html(
			$paid_date
				? sprintf(
					/* translators: 1: number of additional images, 2: payment date */
					_n( '%1$d additional image, extras paid %2$s', '%1$d additional images, extras paid %2$s', $extras_count, 'mankai-crm' ),
					$extras_count,
					$paid_date
				)
				: sprintf(
					/* translators: %d: number of additional images */
					_n( '%d additional image, extras paid', '%d additional images, extras paid', $extras_count, 'mankai-crm' ),
					$extras_count
				)
		);
		echo '</div>';
		return;
	}
	echo '<div class="cp-g-banner cp-g-banner--warning" role="status">';
	echo $alert_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG above.
	echo wp_kses_post(
		sprintf(
			/* translators: %d: number of additional images */
			_n(
				'%d additional image selected beyond package limit. <strong>Extras payment pending</strong>',
				'%d additional images selected beyond package limit. <strong>Extras payment pending</strong>',
				$extras_count,
				'mankai-crm'
			),
			$extras_count
		)
	);
	echo '</div>';
}

/**
 * The banner for extra photos the client sent while no payment processor was connected: how many,
 * the amount they were shown and that it is not paid. Nothing bills it by itself; the studio sends
 * the client an invoice for it.
 *
 * @param array{count:int,amount:float,currency:string,at:string} $billed From mankai_portal_gallery_extras_billed_later().
 * @return void
 */
function mankai_gallery_staff_bill_later_banner( array $billed ) {
	$amount = function_exists( 'mankai_portal_format_money' ) ? wp_strip_all_tags( (string) mankai_portal_format_money( $billed['amount'], $billed['currency'] ) ) : number_format( $billed['amount'], 2 );
	echo '<div class="cp-g-banner cp-g-banner--warning" role="status">';
	echo '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>';
	echo '<span>' . wp_kses_post(
		sprintf(
			/* translators: 1: number of extra photos, 2: the amount to bill */
			_n(
				'%1$d extra photo beyond the package. <strong>%2$s to bill, not paid</strong>: no payment processor was connected when the picks were sent, so send the client an invoice for it.',
				'%1$d extra photos beyond the package. <strong>%2$s to bill, not paid</strong>: no payment processor was connected when the picks were sent, so send the client an invoice for them.',
				$billed['count'],
				'mankai-crm'
			),
			$billed['count'],
			esc_html( $amount )
		)
	) . '</span>';
	echo '</div>';
}

/**
 * Nonce'd links for the CSV and ZIP of the picks.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array{0:string,1:string} CSV URL, ZIP URL.
 */
function mankai_gallery_staff_selection_export_urls( $gallery_id ) {
	$export_base = mankai_admin_portal_url( 'galleries', array( 'cp_export_selections' => $gallery_id ) );
	$zip_base    = mankai_admin_portal_url( 'galleries', array( 'cp_download_selections_zip' => $gallery_id ) );
	return array(
		wp_nonce_url( $export_base, 'mankai_export_sels_' . $gallery_id ),
		wp_nonce_url( $zip_base, 'mankai_zip_sels_' . $gallery_id ),
	);
}

/**
 * A photo's addresses for staff: its thumbnail, its preview and (a media-library photo only) its
 * original. A privately stored photo's are signed; they work for a held proof too.
 *
 * @param int                 $gallery_id   Gallery post ID.
 * @param array<string,mixed> $img          Gallery image row.
 * @param bool                $is_delivered Whether the gallery is delivered.
 * @return array{thumb:string,view:string,original:string}
 */
function mankai_gallery_staff_row_urls( $gallery_id, array $img, $is_delivered ) {
	$att_id  = (int) ( $img['attachment_id'] ?? 0 );
	$blob_id = (int) ( $img['blob_id'] ?? 0 );
	$orig    = (string) ( $img['original_url'] ?? '' );
	$urls    = array(
		'thumb'    => ! empty( $img['thumbnail_url'] ) ? (string) $img['thumbnail_url'] : $orig,
		'view'     => ! empty( $img['watermarked_url'] ) ? (string) $img['watermarked_url'] : $orig,
		'original' => $orig,
	);
	if ( $blob_id && function_exists( 'mankai_portal_gallery_client_image_url' ) ) {
		$sel_ctx          = array(
			'user_id'      => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
			'blob_id'      => $blob_id,
			'is_delivered' => (bool) $is_delivered,
			'public_token' => '',
		);
		$signed_thumb     = (string) mankai_portal_gallery_client_image_url( $gallery_id, $att_id, 'thumb', $sel_ctx );
		$signed_view      = (string) mankai_portal_gallery_client_image_url( $gallery_id, $att_id, 'view', $sel_ctx );
		$urls['thumb']    = $signed_thumb ? $signed_thumb : $urls['thumb'];
		$urls['view']     = $signed_view ? $signed_view : $urls['view'];
		$urls['original'] = '';
	}
	return $urls;
}

/**
 * One table row per pick: photo, file name, where it stands, the client's note, View / Download.
 * The photo is the proof while its file is on this site, else the finished file that has its name.
 *
 * @param int                            $gallery_id   Gallery post ID.
 * @param array<int,array<string,mixed>> $picks        From mankai_gallery_picks_with_status().
 * @param bool                           $is_delivered Whether the gallery is delivered.
 * @return void
 */
function mankai_gallery_staff_selection_rows( $gallery_id, array $picks, $is_delivered ) {
	$picks_in = mankai_portal_gallery_picks_are_in( $gallery_id );
	$tones    = array(
		'final'   => 'success',
		'proof'   => 'neutral',
		'removed' => 'warning',
	);
	foreach ( $picks as $pick ) {
		$img     = (array) $pick['row'];
		$att_id  = (int) ( $img['attachment_id'] ?? 0 );
		$blob_id = (int) ( $img['blob_id'] ?? 0 );
		/* translators: %d: image number */
		$filename = ! empty( $img['filename'] ) ? (string) $img['filename'] : sprintf( __( 'Image #%d', 'mankai-crm' ), $blob_id ? $blob_id : $att_id );
		$notes    = trim( (string) ( $img['client_notes'] ?? '' ) );
		$shown    = ! empty( $pick['stored'] ) ? $img : (array) $pick['final'];
		$urls     = $shown ? mankai_gallery_staff_row_urls( $gallery_id, $shown, $is_delivered ) : array_fill_keys( array( 'thumb', 'view', 'original' ), '' );

		echo '<tr data-att-id="' . esc_attr( (string) $att_id ) . '"' . ( $blob_id ? ' data-blob-id="' . esc_attr( (string) $blob_id ) . '"' : '' ) . ' data-pick-status="' . esc_attr( (string) $pick['status'] ) . '">';
		echo '<td class="cp-g-sel-col-photo" data-label="' . esc_attr__( 'Photo', 'mankai-crm' ) . '">';
		if ( $urls['thumb'] ) {
			echo '<img class="cp-g-sel-photo" src="' . esc_url( $urls['thumb'] ) . '" alt="" width="44" height="44" loading="lazy" />';
		} else {
			echo '<span class="cp-g-sel-photo cp-g-sel-photo--empty" aria-hidden="true"></span>';
		}
		echo '</td>';
		echo '<td class="cp-g-sel-col-file" data-label="' . esc_attr__( 'Filename', 'mankai-crm' ) . '"><span class="cp-g-sel-filename">' . esc_html( $filename ) . '</span>';
		if ( $picks_in ) {
			$final_name = $pick['final'] ? (string) ( $pick['final']['filename'] ?? '' ) : '';
			echo ' <span class="cp-admin-status cp-admin-status--' . esc_attr( $tones[ $pick['status'] ] ?? 'neutral' ) . ' cp-g-sel-status"' . ( '' !== $final_name ? ' title="' . esc_attr( $final_name ) . '"' : '' ) . '>' . esc_html( mankai_gallery_pick_status_text( $pick ) ) . '</span>';
		}
		echo '</td>';
		echo '<td class="cp-g-sel-col-notes" data-label="' . esc_attr__( 'Notes', 'mankai-crm' ) . '">';
		echo '' !== $notes
			? '<span class="cp-g-sel-notes">' . esc_html( $notes ) . '</span>'
			: '<span class="cp-g-sel-notes cp-g-sel-notes--empty"></span>';
		echo '</td>';
		echo '<td class="cp-g-sel-col-actions" data-label="' . esc_attr__( 'Actions', 'mankai-crm' ) . '">';
		echo '<span class="cp-ap-row-actions">';
		if ( $urls['view'] ) {
			echo '<a class="crm-btn crm-btn--secondary crm-btn--sm" href="' . esc_url( $urls['view'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'View', 'mankai-crm' ) . '</a>';
		}
		if ( $urls['original'] ) {
			echo '<a class="crm-btn crm-btn--secondary crm-btn--sm" href="' . esc_url( $urls['original'] ) . '" download target="_blank" rel="noopener">' . esc_html__( 'Download', 'mankai-crm' ) . '</a>';
		}
		echo '</span>';
		echo '</td>';
		echo '</tr>';
	}
}

/**
 * Says, above the picks, when some can't be listed: a gallery whose picks came in before picks
 * were recorded, with photos the client picked already removed by then (pick-record.php).
 *
 * @param int $gallery_id Gallery post ID.
 * @return void
 */
function mankai_gallery_staff_selection_lost_note( $gallery_id ) {
	$record = mankai_portal_gallery_picks_are_in( $gallery_id ) ? mankai_gallery_pick_record( $gallery_id ) : null;
	$lost   = $record ? (int) $record['lost'] : 0;
	if ( $lost < 1 ) {
		return;
	}
	echo '<div class="cp-g-banner cp-g-banner--warning" role="status">';
	/* translators: %d: number of picked photos that can't be listed */
	echo esc_html( sprintf( _n( '%d more pick can’t be listed: its photo was removed before picks were recorded.', '%d more picks can’t be listed: their photos were removed before picks were recorded.', $lost, 'mankai-crm' ), $lost ) );
	echo '</div>';
}

/**
 * The picks as CSV rows, heading first. The first six columns are as they always were; the last
 * two say where each pick stands now and name the finished file that took its place.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array<int,array<int,int|string>>
 */
function mankai_gallery_selections_csv_rows( $gallery_id ) {
	$rows = array(
		array(
			__( 'Attachment ID', 'mankai-crm' ),
			__( 'Blob ID', 'mankai-crm' ),
			__( 'Filename', 'mankai-crm' ),
			__( 'Original URL', 'mankai-crm' ),
			__( 'Sort Order', 'mankai-crm' ),
			__( 'Client Notes', 'mankai-crm' ),
			__( 'Status', 'mankai-crm' ),
			__( 'Finished File', 'mankai-crm' ),
		),
	);
	foreach ( mankai_gallery_picks_with_status( $gallery_id ) as $pick ) {
		$img    = (array) $pick['row'];
		$rows[] = array(
			(int) ( $img['attachment_id'] ?? 0 ),
			(int) ( $img['blob_id'] ?? 0 ),
			mankai_gallery_csv_escape_cell( $img['filename'] ?? '' ),
			mankai_gallery_csv_escape_cell( mankai_gallery_staff_csv_original_locator( $img ) ),
			(int) ( $img['sort_order'] ?? 0 ),
			mankai_gallery_csv_escape_cell( $img['client_notes'] ?? '' ),
			mankai_gallery_pick_status_text( $pick ),
			mankai_gallery_csv_escape_cell( $pick['final'] ? (string) ( $pick['final']['filename'] ?? '' ) : '' ),
		);
	}
	return $rows;
}

/**
 * The footer under the picks: the count, Copy file names, Export CSV and Download ZIP.
 *
 * @param int    $n_sel          Number of picks.
 * @param string $sel_export_url CSV link.
 * @param string $sel_zip_url    ZIP link.
 * @return void
 */
function mankai_gallery_staff_selection_toolbar( $n_sel, $sel_export_url, $sel_zip_url ) {
	echo '<div class="cp-ap-list-toolbar cp-g-sel-toolbar cp-g-sel-toolbar--footer" role="region" aria-label="' . esc_attr__( 'Selection exports', 'mankai-crm' ) . '">';
	echo '<div class="cp-ap-list-toolbar__lead">';
	echo '<span class="cp-g-sel-toolbar__count">' . esc_html(
		sprintf(
			/* translators: %d: number of images */
			_n( '%d selection', '%d selections', $n_sel, 'mankai-crm' ),
			$n_sel
		)
	) . '</span>';
	echo '</div>';
	echo '<div class="cp-ap-list-toolbar__actions">';
	echo '<button type="button" class="crm-btn crm-btn--primary crm-btn--sm cp-g-names-open" data-cp-g-open="picknames">';
	echo '<span class="dashicons dashicons-clipboard" aria-hidden="true"></span> ';
	echo esc_html__( 'Copy file names', 'mankai-crm' );
	echo '</button>';
	if ( $sel_export_url ) {
		echo '<a class="crm-btn crm-btn--secondary crm-btn--sm" href="' . esc_url( $sel_export_url ) . '">';
		echo '<span class="dashicons dashicons-media-spreadsheet" aria-hidden="true"></span> ';
		echo esc_html__( 'Export CSV', 'mankai-crm' );
		echo '</a>';
	}
	if ( $sel_zip_url ) {
		echo '<a class="crm-btn crm-btn--secondary crm-btn--sm" href="' . esc_url( $sel_zip_url ) . '">';
		echo '<span class="dashicons dashicons-download" aria-hidden="true"></span> ';
		echo esc_html__( 'Download ZIP', 'mankai-crm' );
		echo '</a>';
	}
	echo '</div>';
	echo '</div>'; // toolbar footer
}

/**
 * The "Copy file names" side-panel pane, parked in the editor's module host until opened. The
 * names are the picks': the pick record's once the picks are in, so a pick whose proof has been
 * removed is still in the list.
 *
 * @param int              $gallery_id Gallery post ID.
 * @param array<int,array> $images     All gallery images.
 * @return void
 */
function mankai_gallery_pick_names_pane( $gallery_id, array $images ) {
	$selected = array_column( mankai_gallery_picks_with_status( $gallery_id, $images ), 'row' );
	if ( ! $selected ) {
		return;
	}
	$picked  = mankai_gallery_pick_names( $selected );
	$lists   = mankai_gallery_pick_name_lists( $picked['names'] );
	$editors = mankai_gallery_pick_name_editors();
	$first   = (string) array_key_first( $editors );
	$count   = count( $picked['names'] );

	echo '<div class="cp-g-insp-pane cp-g-names" id="cp-g-insp-picknames" data-pane="picknames" data-title="' . esc_attr__( 'Copy file names', 'mankai-crm' ) . '">';
	echo '<div class="cp-g-insp-pane__main">';

	echo '<div class="cp-g-insp-section">';
	echo '<h3 class="cp-g-insp-section__title"><label for="cp-g-names-editor">' . esc_html__( 'Your editor', 'mankai-crm' ) . '</label></h3>';
	echo '<div class="cp-g-insp-section__body">';
	echo '<select id="cp-g-names-editor" class="widefat" data-cp-g-names-select>';
	foreach ( $editors as $key => $editor ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $key, $first, false ) . '>' . esc_html( $editor['label'] ) . '</option>';
	}
	echo '</select>';
	echo '<p class="cp-g-desc">' . esc_html__( 'Using Photoshop, Bridge or another editor? Choose Finder or File Explorer.', 'mankai-crm' ) . '</p>';
	echo '</div>';
	echo '</div>';

	echo '<div class="cp-g-insp-section">';
	echo '<h3 class="cp-g-insp-section__title">' . esc_html(
		sprintf(
			/* translators: %d: number of file names */
			_n( '%d file name', '%d file names', $count, 'mankai-crm' ),
			$count
		)
	) . '</h3>';
	echo '<div class="cp-g-insp-section__body">';
	if ( $count ) {
		foreach ( $editors as $key => $editor ) {
			mankai_gallery_pick_names_block( (string) $key, $editor, $lists[ $key ] ?? array(), $key === $first );
		}
	}
	if ( $picked['skipped'] ) {
		echo '<p class="cp-g-desc cp-g-names__skipped">' . esc_html(
			sprintf(
				/* translators: %d: number of picked photos without a stored file name */
				_n( '%d picked photo has no file name, so it isn’t in the list.', '%d picked photos have no file name, so they aren’t in the list.', $picked['skipped'], 'mankai-crm' ),
				$picked['skipped']
			)
		) . '</p>';
	}
	echo '<p class="cp-g-desc">' . esc_html__( 'Names match when your proofs kept their camera file names, like IMG_0001.jpg for IMG_0001.CR3.', 'mankai-crm' ) . '</p>';
	echo '</div>';
	echo '</div>';

	echo '<p class="screen-reader-text" role="status" aria-live="polite" data-cp-g-names-status></p>';
	echo '</div>';
	echo '</div>';

	mankai_gallery_pick_names_enqueue();
}

/**
 * One editor's list (or its parts) with a Copy button inside each field, then how to use it.
 *
 * @param string                                         $key     Editor key.
 * @param array{label:string,steps:string[],note:string} $editor  Editor from mankai_gallery_pick_name_editors().
 * @param string[]                                       $parts   Lists to paste.
 * @param bool                                           $visible Shown before the page script runs.
 * @return void
 */
function mankai_gallery_pick_names_block( $key, array $editor, array $parts, $visible ) {
	$total = count( $parts );
	echo '<div class="cp-g-names__format" data-cp-g-names-editor="' . esc_attr( $key ) . '"' . ( $visible ? '' : ' hidden' ) . '>';
	foreach ( array_values( $parts ) as $i => $text ) {
		$id    = 'cp-g-names-' . $key . '-' . ( $i + 1 );
		$label = $total > 1
			/* translators: 1: editor name, 2: part number, 3: number of parts */
			? sprintf( __( 'File names for %1$s, search %2$d of %3$d', 'mankai-crm' ), $editor['label'], $i + 1, $total )
			/* translators: %s: editor name */
			: sprintf( __( 'File names for %s', 'mankai-crm' ), $editor['label'] );
		if ( $total > 1 ) {
			/* translators: 1: part number, 2: number of parts */
			echo '<p class="cp-g-names__part">' . esc_html( sprintf( __( 'Search %1$d of %2$d', 'mankai-crm' ), $i + 1, $total ) ) . '</p>';
		}
		echo '<div class="cp-g-names__field">';
		echo '<textarea class="cp-g-names__text" id="' . esc_attr( $id ) . '" rows="3" readonly spellcheck="false" aria-label="' . esc_attr( $label ) . '">' . esc_textarea( $text ) . '</textarea>';
		echo '<button type="button" class="cp-g-names__copy" data-cp-g-names-copy="' . esc_attr( $id ) . '" aria-controls="' . esc_attr( $id ) . '" data-copied="' . esc_attr__( 'Copied', 'mankai-crm' ) . '" data-manual="' . esc_attr__( 'Selected. Press Ctrl+C (Cmd+C on a Mac).', 'mankai-crm' ) . '">' . esc_html__( 'Copy', 'mankai-crm' ) . '</button>';
		echo '</div>';
	}
	if ( $editor['steps'] ) {
		echo '<p class="cp-g-names__how">' . esc_html__( 'How to find them', 'mankai-crm' ) . '</p>';
		echo '<ol class="cp-g-names__steps">';
		foreach ( $editor['steps'] as $step ) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}
		echo '</ol>';
	}
	if ( '' !== $editor['note'] ) {
		echo '<p class="cp-g-desc">' . esc_html( $editor['note'] ) . '</p>';
	}
	echo '</div>';
}

/**
 * The pane's script: switches the editor, copies, and remembers the editor on this computer.
 *
 * @return void
 */
function mankai_gallery_pick_names_enqueue() {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return;
	}
	$rel  = 'assets/js/gallery-pick-names.js';
	$path = trailingslashit( dirname( MANKAI_PORTAL_FILE ) ) . $rel;
	$ver  = file_exists( $path ) ? (string) filemtime( $path ) : ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0' );
	wp_enqueue_script( 'mankai-gallery-pick-names', plugins_url( $rel, MANKAI_PORTAL_FILE ), array(), $ver, true );
}
