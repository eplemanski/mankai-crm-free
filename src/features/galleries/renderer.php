<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/edit-screen-proofs.php'; // Loads staff-selections.php.
require_once __DIR__ . '/staff-stage.php';
require_once __DIR__ . '/list-view.php';
require_once __DIR__ . '/status-badge.php';
require_once __DIR__ . '/editor-data.php';
require_once __DIR__ . '/editor-status.php';
require_once __DIR__ . '/edit-screen-sections.php';
require_once __DIR__ . '/edit-screen-panes.php';
require_once __DIR__ . '/edit-screen-script.php';
require_once __DIR__ . '/create-deliver-flow.php';
require_once __DIR__ . '/delete-link.php';
require_once __DIR__ . '/new-gallery.php';

/**
 * The value when it isn't empty, else the fallback: `?:` without the shorthand.
 *
 * @param mixed $value    Value.
 * @param mixed $fallback Used when $value is empty ("", "0", 0, null).
 * @return mixed
 */
function mankai_gallery_nonempty_or( $value, $fallback ) {
	return ! empty( $value ) ? $value : $fallback;
}

// ============================================================
// Gallery Admin Page
// ============================================================

/**
 * EXPORT-001: neutralize spreadsheet-formula injection in gallery CSV cells.
 *
 * A leading =, +, -, @, tab, or CR lets Excel/Sheets treat an untrusted client note or
 * filename as a formula on open. Prefixing a single quote forces text interpretation.
 * Mirrors the bookkeeping exporter's cell guard; see integration manifest for the request
 * to consolidate both onto one shared helper (bookkeeping file is Agent 4-owned).
 *
 * @param mixed $value Cell value.
 * @return string
 */
function mankai_gallery_csv_escape_cell( $value ) {
	$s = is_scalar( $value ) ? (string) $value : '';
	if ( '' !== $s && preg_match( '/^[=+\-@\t\r]/u', $s ) ) {
		return "'" . $s;
	}
	return $s;
}

/**
 * Streams the picked photos of a gallery as CSV, on admin_init (staff only, nonce-checked).
 *
 * @return void Exits after sending the file.
 */
function mankai_portal_maybe_export_gallery_selections_csv() {
	if ( ! function_exists( 'mankai_admin_portal_is_legacy_page_or_staff_route' )
		|| ! mankai_admin_portal_is_legacy_page_or_staff_route( 'mankai-crm-menu-galleries', 'galleries' ) ) {
		return;
	}
	if ( empty( $_GET['cp_export_selections'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$gallery_id = absint( $_GET['cp_export_selections'] );
	if ( ! $gallery_id ) {
		return;
	}

	if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( (string) wp_unslash( $_GET['_wpnonce'] ) ), 'mankai_export_sels_' . $gallery_id ) ) {
		return;
	}

	// Stream CSV - no output has been sent yet at admin_init.
	if ( ! function_exists( 'mankai_portal_get_gallery' ) ) {
		return;
	}

	$gallery = mankai_portal_get_gallery( $gallery_id );
	if ( ! $gallery ) {
		return;
	}

	$filename = 'gallery-' . $gallery_id . '-selections-' . wp_date( 'Ymd' ) . '.csv';

	header( 'Content-Type: text/csv; charset=UTF-8' );
	header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
	header( 'Cache-Control: no-cache, no-store, must-revalidate' );
	header( 'Pragma: no-cache' );
	header( 'Expires: 0' );

	$out = fopen( 'php://output', 'w' );
	fprintf( $out, chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF ) ); // UTF-8 BOM.
	foreach ( mankai_gallery_selections_csv_rows( $gallery_id ) as $row ) { // The pick record's once the picks are in (staff-selections.php).
		fputcsv( $out, $row );
	}

	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the php://output stream.
	exit;
}

/**
 * Build and stream a ZIP of client-selected gallery images (full files from attachments).
 *
 * @param int $gallery_id Gallery post ID.
 */
function mankai_portal_stream_gallery_selections_zip( $gallery_id ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to download this file.', 'mankai-crm' ) );
	}

	$gallery_id = absint( $gallery_id );
	if ( ! function_exists( 'mankai_portal_gallery_build_selections_zip' ) ) {
		wp_die( esc_html__( 'Invalid gallery.', 'mankai-crm' ) );
	}

	$built = mankai_portal_gallery_build_selections_zip( $gallery_id );
	if ( empty( $built['ok'] ) ) {
		$err = (string) ( $built['error'] ?? '' );
		if ( 'zip_extension' === $err ) {
			wp_die( esc_html__( 'ZIP downloads need the PHP Zip extension enabled on your server.', 'mankai-crm' ) );
		}
		if ( 'no_selections' === $err ) {
			wp_die( esc_html__( 'This gallery has no client selections to download.', 'mankai-crm' ) );
		}
		if ( 'no_files' === $err ) {
			wp_die( esc_html__( 'No image files could be added to the ZIP. Check that gallery originals are still on disk.', 'mankai-crm' ) );
		}
		wp_die( esc_html__( 'Could not create the ZIP archive.', 'mankai-crm' ) );
	}

	$tmp           = (string) $built['path'];
	$download_name = 'gallery-' . $gallery_id . '-selections-' . wp_date( 'Ymd' ) . '.zip';
	$len           = filesize( $tmp );

	nocache_headers();
	header( 'Content-Type: application/zip' );
	header( 'Content-Disposition: attachment; filename="' . $download_name . '"' );
	header( 'Content-Length: ' . (string) (int) $len );
	header( 'Cache-Control: no-cache, no-store, must-revalidate' );

	readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streams the temporary ZIP to the browser.
	wp_delete_file( $tmp );
	exit;
}

/**
 * Streams a ZIP of the picked photos, on admin_init (staff only, nonce-checked).
 *
 * @return void
 */
function mankai_portal_maybe_download_gallery_selections_zip() {
	if ( empty( $_GET['cp_download_selections_zip'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$gallery_id = absint( $_GET['cp_download_selections_zip'] );
	if ( ! $gallery_id || ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( (string) wp_unslash( $_GET['_wpnonce'] ) ), 'mankai_zip_sels_' . $gallery_id ) ) {
		return;
	}

	if ( ! function_exists( 'mankai_admin_portal_is_legacy_page_or_staff_route' )
		|| ! mankai_admin_portal_is_legacy_page_or_staff_route( 'mankai-crm-menu-galleries', 'galleries' ) ) {
		return;
	}

	mankai_portal_stream_gallery_selections_zip( $gallery_id );
}

/**
 * Handles the add-gallery and deliver-gallery form posts on admin_init, then redirects.
 *
 * @return void
 */
function mankai_portal_maybe_handle_gallery_create_redirect() {
	if ( ! function_exists( 'mankai_admin_portal_is_legacy_page_or_staff_route' )
		|| ! mankai_admin_portal_is_legacy_page_or_staff_route( 'mankai-crm-menu-galleries', 'galleries' ) ) {
		return;
	}
	if ( empty( $_GET['cp_add_gallery'] ) && empty( $_GET['cp_deliver_gallery'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( empty( $_POST['cp_gallery_create'] ) ) {
		mankai_portal_gallery_legacy_link_redirect();
		return;
	}

	check_admin_referer( 'mankai_portal_gallery_create', 'cp_gallery_create_nonce' );

	$session_id     = absint( wp_unslash( $_POST['session_id'] ?? 0 ) );
	$title          = sanitize_text_field( (string) wp_unslash( $_POST['gallery_title'] ?? '' ) );
	$deliver_gal_id = absint( wp_unslash( $_POST['deliver_gallery_id'] ?? 0 ) );
	$client_user_id = absint( wp_unslash( $_POST['client_user_id'] ?? 0 ) );
	$posted_mode    = sanitize_key( (string) wp_unslash( $_POST['gallery_mode'] ?? '' ) );

	if ( $deliver_gal_id ) {
		mankai_portal_gallery_deliver_in_place( $deliver_gal_id, $title );
		return;
	}

	if ( ! function_exists( 'mankai_portal_create_gallery' ) ) {
		return;
	}

	$create_args = array(
		'session_id'    => $session_id,
		'gallery_title' => $title,
		'gallery_mode'  => in_array( $posted_mode, array( 'standard', 'soft_proof' ), true ) ? $posted_mode : 'soft_proof',
	);
	if ( $client_user_id && ! $session_id ) {
		// Only someone on the Clients list, as the New gallery picker offers (new-gallery.php): never staff or a made-up ID.
		if ( ! mankai_portal_gallery_new_is_client( $client_user_id ) ) {
			set_transient( 'mankai_gallery_create_error', __( 'That client isn’t on your Clients list. Pick one from the list and try again.', 'mankai-crm' ), 30 );
			return;
		}
		$create_args['client_user_id'] = $client_user_id;
	}

	// Buffer output to catch stray warnings from other plugins' save_post hooks.
	ob_start();
	$result = mankai_portal_create_gallery( $create_args );
	ob_end_clean();

	if ( is_wp_error( $result ) ) {
		set_transient( 'mankai_gallery_create_error', $result->get_error_message(), 30 );
		return;
	}

	$redirect_url = mankai_admin_portal_url(
		'galleries',
		array(
			'cp_edit_gallery'    => $result,
			'cp_gallery_created' => '1',
		)
	);

	if ( ! headers_sent() ) {
		wp_safe_redirect( $redirect_url );
		exit;
	}

	// Fallback: store the redirect URL for the render function to handle via JS.
	set_transient( 'mankai_gallery_create_redirect', $redirect_url, 30 );
}

/**
 * Session view URL with a slide-over panel key (used after legacy gallery flow redirects).
 *
 * @param int    $session_id Session post ID.
 * @param string $panel_key  Panel key, e.g. deliver_gallery.
 * @return string
 */
function mankai_portal_admin_session_view_url_with_panel( $session_id, $panel_key ) {
	$session_id = absint( $session_id );
	$panel_key  = sanitize_key( (string) $panel_key );
	if ( ! $session_id || '' === $panel_key ) {
		return '';
	}
	return mankai_admin_portal_url(
		'sessions',
		array(
			'cp_session_id' => $session_id,
			'cp_open_panel' => $panel_key,
		)
	);
}

/**
 * POST target for the New gallery dialog's Standalone form (new-gallery.php).
 *
 * @return string
 */
function mankai_portal_admin_get_gallery_add_form_action_url() {
	return mankai_admin_portal_url( 'galleries', array( 'cp_add_gallery' => '1' ) );
}

/**
 * POST target for deliver-final-gallery create form.
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_portal_admin_get_gallery_deliver_form_action_url( $session_id ) {
	return mankai_admin_portal_url( 'galleries', array( 'cp_deliver_gallery' => absint( $session_id ) ) );
}

/**
 * Deliver-final-gallery form (session slide panel or full card).
 *
 * @param int   $session_id Session post ID.
 * @param bool  $wrap_card  Wrap in card (default true).
 * @param array $args {
 *   Optional settings.
 *
 *   @type bool $entity_panel_embed Session slide-over: skip duplicate session row; A6 footer; compact warn spacing.
 * }
 */
function mankai_portal_admin_render_deliver_gallery_form_inner( $session_id, $wrap_card = true, $args = array() ) {
	$args               = wp_parse_args(
		$args,
		array(
			'entity_panel_embed' => false,
		)
	);
	$entity_panel_embed = (bool) $args['entity_panel_embed'];

	$session_id = absint( $session_id );
	$session    = $session_id ? get_post( $session_id ) : null;

	if ( ! $session || MANKAI_PORTAL_SESSION_CPT !== $session->post_type ) {
		echo '<p class="description">' . esc_html__( 'Session not found.', 'mankai-crm' ) . '</p>';
		return;
	}

	$existing_gal_id     = absint( get_post_meta( $session_id, 'mankai_gallery_id', true ) );
	$existing_gal_title  = $existing_gal_id ? mankai_gallery_nonempty_or( get_the_title( $existing_gal_id ), sprintf( /* translators: %d: gallery ID */ __( 'Gallery #%d', 'mankai-crm' ), $existing_gal_id ) ) : '';
	$existing_gal_status = $existing_gal_id ? (string) get_post_meta( $existing_gal_id, 'mankai_gallery_status', true ) : '';
	$session_title       = $session->post_title ? $session->post_title : sprintf( /* translators: %d: session ID */ __( 'Session #%d', 'mankai-crm' ), $session_id );
	$gal_edit_url        = ( $existing_gal_id && function_exists( 'mankai_admin_portal_url' ) )
		? mankai_admin_portal_url( 'galleries', array( 'cp_edit_gallery' => $existing_gal_id ) )
		: '';
	$block               = ( $existing_gal_id && function_exists( 'mankai_portal_gallery_staff_deliver_block_reason' ) )
		? mankai_portal_gallery_staff_deliver_block_reason( $existing_gal_id )
		: true;

	$deliver_form_action = mankai_portal_admin_get_gallery_deliver_form_action_url( $session_id );

	$dg_sid = 'cp-dg-' . (string) $session_id;

	ob_start();

	// Nothing to deliver yet, or the gate says no. Explain, don't offer a button.
	if ( ! $existing_gal_id || is_wp_error( $block ) ) {
		if ( ! $existing_gal_id ) {
			echo '<p class="cp-form-section__desc">' . esc_html__( 'This session has no gallery yet. Create one, upload the photos, then deliver it from here.', 'mankai-crm' ) . '</p>';
		} else {
			echo '<p class="cp-form-section__desc">' . esc_html( $block->get_error_message() ) . '</p>';
			if ( $gal_edit_url ) {
				echo '<p class="cp-form-section__desc"><a href="' . esc_url( $gal_edit_url ) . '">' . esc_html__( 'Open gallery', 'mankai-crm' ) . '</a></p>';
			}
		}
		$form_html = (string) ob_get_clean();
		if ( $wrap_card ) {
			echo '<div class="cp-admin-card cp-deliver-gallery-card">' . $form_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $form_html is the buffered form above, whose every value is escaped where it is printed.
			return;
		}
		echo $form_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $form_html is the buffered form above, whose every value is escaped where it is printed.
		return;
	}

	// The send asks first, and the flag rides in the form: the shell's dialog re-sends it without the button (deliver-confirm.php).
	echo '<form method="post" action="' . esc_url( $deliver_form_action ) . '" class="cp-deliver-gallery-form-inner"' . mankai_gallery_deliver_form_confirm_attrs( $existing_gal_id ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the helper escapes each attribute.
	wp_nonce_field( 'mankai_portal_gallery_create', 'cp_gallery_create_nonce' );
	echo '<input type="hidden" name="session_id" value="' . esc_attr( (string) $session_id ) . '" /><input type="hidden" name="cp_gallery_create" value="1" />';
	echo '<input type="hidden" name="deliver_gallery_id" value="' . esc_attr( (string) $existing_gal_id ) . '" />';

	echo '<div class="cp-pe-edit-stack">';

	echo '<section class="cp-sv-section cp-pe-edit-section cp-dg-section--details" aria-labelledby="' . esc_attr( $dg_sid ) . '-details-title">';
	echo '<h3 id="' . esc_attr( $dg_sid ) . '-details-title" class="cp-sv-section__title">' . esc_html__( 'Gallery details', 'mankai-crm' ) . '</h3>';
	echo '<div class="cp-sv-section__body">';
	echo '<div class="cp-pe-field cp-pe-field--full cp-deliver-gallery-field">';
	echo '<label for="cp-dg-title-embed">' . esc_html__( 'Gallery title', 'mankai-crm' ) . '</label>';
	echo '<input id="cp-dg-title-embed" class="cp-deliver-gallery-input cp-pe-field__input" type="text" name="gallery_title" value="' . esc_attr( $existing_gal_title ) . '" />';
	echo '<span class="crm-field__hint">' . esc_html__( 'This is the name the client sees.', 'mankai-crm' ) . '</span>';
	echo '</div>';
	echo '</div></section>';
	echo '<section class="cp-sv-section cp-pe-edit-section cp-dg-section--facts"><h3 class="cp-sv-section__title">' . esc_html__( 'What delivering does', 'mankai-crm' ) . '</h3><div class="cp-sv-section__body">';
	mankai_gallery_deliver_panel_facts( $existing_gal_id ); // For this gallery as it is now: what the client gets, the email, the rest.
	echo '</div></section>';

	if ( ! $entity_panel_embed ) {
		echo '<section class="cp-sv-section cp-pe-edit-section cp-dg-section--session" aria-labelledby="' . esc_attr( $dg_sid ) . '-session-title">';
		echo '<h3 id="' . esc_attr( $dg_sid ) . '-session-title" class="cp-sv-section__title">' . esc_html__( 'Session', 'mankai-crm' ) . '</h3>';
		echo '<div class="cp-sv-section__body">';
		echo '<p class="cp-dg-session-readonly"><strong>' . esc_html( $session_title ) . '</strong></p>';
		echo '<p class="cp-form-section__desc">' . esc_html(
			sprintf(
				/* translators: %s: gallery status label */
				__( 'Gallery status: %s', 'mankai-crm' ),
				function_exists( 'mankai_get_gallery_status_label' ) ? mankai_get_gallery_status_label( $existing_gal_status ) : $existing_gal_status
			)
		) . '</p>';
		echo '</div></section>';
	}

	echo '</div>';

	if ( $entity_panel_embed ) {
		echo '<div class="cp-deliver-gallery-actions cp-pu-form-actions cp-ep-panel-footer">';
	} else {
		echo '<div class="cp-deliver-gallery-actions cp-deliver-gallery-actions--standalone">';
	}
	echo '<button type="submit" class="crm-btn crm-btn--primary">';
	echo '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:inline-block;vertical-align:middle;margin-right:5px;" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>';
	echo esc_html__( 'Deliver gallery', 'mankai-crm' );
	echo '</button>';
	echo '</div>';
	echo '</form>';

	$form_html = (string) ob_get_clean();

	if ( $wrap_card ) {
		echo '<div class="cp-admin-card cp-deliver-gallery-card">' . $form_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $form_html is the buffered form above, whose every value is escaped where it is printed.
		return;
	}
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $form_html is the buffered form above, whose every value is escaped where it is printed.
	echo $form_html;
}

/**
 * The New gallery dialog on the galleries list (new-gallery.php), printed once per page. The
 * quick-create registry prints it by this name (src/shared/quick-create-modules-registry.php).
 *
 * @return void
 */
function mankai_portal_admin_render_gallery_add_modal_assets() {
	static $printed = false;
	if ( $printed ) {
		return;
	}
	$printed = true;
	mankai_portal_gallery_new_render_dialog();
}

// ── Main dispatcher ──────────────────────────────────────────

// ── Shared header ─────────────────────────────────────────────

// ── Galleries List ────────────────────────────────────────────

/**
 * Persist one gallery editor module from POST.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param string              $section    Module: access or settings.
 * @param array<string,mixed> $raw        Unslashed POST.
 * @return bool True if a known section was saved.
 */
function mankai_portal_admin_save_gallery_section( $gallery_id, $section, array $raw ) {
	$gallery_id = absint( $gallery_id );
	$section    = sanitize_key( $section );
	if ( ! $gallery_id ) {
		return false;
	}

	if ( 'access' === $section ) {
		mankai_portal_gallery_save_expiry_field( $gallery_id, $raw ); // A real date or none; Email the client (expiry-hooks.php).

		$new_session_id = absint( $raw['gallery_session_id'] ?? 0 );
		$old_session_id = (int) get_post_meta( $gallery_id, 'mankai_session_id', true );
		if ( $new_session_id !== $old_session_id ) {
			if ( $old_session_id ) {
				delete_post_meta( $old_session_id, 'mankai_gallery_id' );
			}
			update_post_meta( $gallery_id, 'mankai_session_id', $new_session_id );
			if ( $new_session_id ) {
				update_post_meta( $new_session_id, 'mankai_gallery_id', $gallery_id );
				$new_client = absint( get_post_meta( $new_session_id, 'mankai_client_user_id', true ) );
				if ( $new_client ) {
					update_post_meta( $gallery_id, 'mankai_client_user_id', $new_client );
				}
			}
		}

		if ( ! empty( $raw['gallery_password_clear'] ) ) {
			delete_post_meta( $gallery_id, 'mankai_gallery_password' );
		} else {
			$new_pw = isset( $raw['gallery_password_new'] ) ? trim( (string) $raw['gallery_password_new'] ) : '';
			if ( '' !== $new_pw ) {
				update_post_meta( $gallery_id, 'mankai_gallery_password', wp_hash_password( $new_pw ) );
			}
		}
		return true;
	}

	if ( 'settings' === $section ) {
		$title = sanitize_text_field( (string) ( $raw['gallery_title'] ?? '' ) );
		if ( $title ) {
			wp_update_post(
				array(
					'ID'         => $gallery_id,
					'post_title' => $title,
				)
			);
			update_post_meta( $gallery_id, 'mankai_gallery_title', $title );
		}
		// Never silently drop the mode: it decides whether delivery is gated on
		// client selections, so an absent field keeps whatever is stored.
		$saved_mode = '';
		if ( in_array( $raw['gallery_mode'] ?? '', array( 'standard', 'soft_proof' ), true ) ) {
			$saved_mode = (string) $raw['gallery_mode'];
			update_post_meta( $gallery_id, 'mankai_gallery_mode', $saved_mode );
		} else {
			$saved_mode = (string) get_post_meta( $gallery_id, 'mankai_gallery_mode', true );
		}
		update_post_meta( $gallery_id, 'mankai_watermark_enabled', ! empty( $raw['watermark_enabled'] ) ? 1 : 0 );
		update_post_meta( $gallery_id, 'mankai_protection_enabled', ! empty( $raw['protection_enabled'] ) ? 1 : 0 );
		// Proofing galleries always offer hearts. The toggle cannot hide them.
		$selection_on = ! empty( $raw['selection_enabled'] ) ? 1 : 0;
		if ( 'soft_proof' === $saved_mode ) {
			$selection_on = 1;
		}
		update_post_meta( $gallery_id, 'mankai_selection_enabled', $selection_on );
		update_post_meta( $gallery_id, 'mankai_print_ordering_enabled', ! empty( $raw['print_ordering_enabled'] ) ? 1 : 0 );
		update_post_meta( $gallery_id, 'mankai_selection_limit', absint( $raw['selection_limit'] ?? 0 ) );
		update_post_meta( $gallery_id, 'mankai_additional_photo_rate', max( 0, (float) ( $raw['additional_photo_rate'] ?? 0 ) ) );
		return true; // Nothing to rebuild: the watermark switch shows on the next photo request (watermark-serve.php).
	}

	return false;
}

/**
 * Read-only booking facts for the gallery editor Booking details pane.
 *
 * @param int                 $session_id Session post ID.
 * @param array<string,mixed> $gallery    Gallery row.
 * @return array<string,mixed>
 */
function mankai_portal_gallery_editor_booking_facts( $session_id, array $gallery ) {
	$session_id = absint( $session_id );
	$empty      = array(
		'has_session'       => false,
		'client'            => '',
		'client_email'      => '',
		'client_phone'      => '',
		'client_url'        => '',
		'session_title'     => '',
		'session_type'      => '',
		'status_label'      => '',
		'status_class'      => 'cp-admin-status--neutral',
		'day'               => '',
		'day_short'         => '',
		'time'              => '',
		'duration'          => '',
		'location'          => '',
		'notes'             => '',
		'paid_label'        => '',
		'paid_class'        => 'cp-admin-status--neutral',
		'total_fmt'         => '',
		'paid_fmt'          => '',
		'remaining_fmt'     => '',
		'has_questionnaire' => false,
		'q_title'           => '',
		'q_status'          => '',
		'q_status_class'    => 'cp-admin-status--warning',
		'q_done'            => false,
		'q_html'            => '',
		'has_contract'      => false,
		'contract_status'   => '',
		'contract_class'    => 'cp-admin-status--neutral',
		'contract_sub'      => '',
		'session_url'       => '',
		'included_images'   => 0,
		'included_label'    => '',
		'preview'           => __( 'No session linked', 'mankai-crm' ),
	);
	if ( $session_id < 1 || ! get_post( $session_id ) ) {
		return $empty;
	}

	$out                  = $empty;
	$out['has_session']   = true;
	$out['session_title'] = mankai_gallery_nonempty_or( get_the_title( $session_id ), sprintf( /* translators: %d: session ID */ __( 'Session #%d', 'mankai-crm' ), $session_id ) );

	$client_uid = absint( $gallery['client_user_id'] ?? 0 );
	if ( ! $client_uid ) {
		$client_uid = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	}
	if ( $client_uid ) {
		$user = get_userdata( $client_uid );
		if ( $user ) {
			$out['client']       = (string) $user->display_name;
			$out['client_email'] = (string) $user->user_email;
		}
		$phone = mankai_portal_user_phone( $client_uid );
		$out['client_phone'] = $phone;
		if ( function_exists( 'mankai_admin_portal_url' ) ) {
			$out['client_url'] = (string) mankai_admin_portal_url( 'users', array( 'cp_user_id' => $client_uid ) );
		}
	}

	$type_key = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) );
	if ( $type_key && function_exists( 'mankai_get_session_type_label' ) ) {
		$out['session_type'] = (string) mankai_get_session_type_label( $type_key );
	}

	$date_raw = (string) get_post_meta( $session_id, 'mankai_session_date', true );
	$time_raw = (string) get_post_meta( $session_id, 'mankai_session_time', true );
	$duration = absint( get_post_meta( $session_id, 'mankai_session_duration', true ) );
	$ts       = $date_raw ? strtotime( $date_raw ) : false;
	if ( $ts ) {
		$out['day']       = mankai_portal_client_date_wall( 'long_weekday', $ts );
		$out['day_short'] = mankai_portal_client_date_wall( 'short_year', $ts );
	}
	if ( $time_raw && function_exists( 'mankai_portal_format_session_time_range' ) ) {
		$out['time'] = (string) mankai_portal_format_session_time_range( $time_raw, $duration, $date_raw );
	} elseif ( $time_raw ) {
		$out['time'] = $time_raw;
	}
	if ( $duration > 0 ) {
		$out['duration'] = mankai_portal_duration_words( $duration );
	}
	$out['location'] = sanitize_text_field( (string) get_post_meta( $session_id, 'mankai_session_location', true ) );
	$notes_raw       = (string) get_post_meta( $session_id, 'mankai_session_notes', true );
	if ( '' === trim( $notes_raw ) ) {
		$notes_raw = (string) get_post_meta( $session_id, 'mankai_internal_notes', true );
	}
	$notes_plain = trim( wp_strip_all_tags( $notes_raw ) );
	if ( '' !== $notes_plain ) {
		$out['notes'] = $notes_plain;
	}

	$status_key          = mankai_gallery_nonempty_or( sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_status', true ) ), 'booked' );
	$out['status_label'] = function_exists( 'mankai_get_session_status_label' )
		? (string) mankai_get_session_status_label( $status_key )
		: $status_key;
	$status_variant      = function_exists( 'mankai_session_status_to_v2_variant' )
		? (string) mankai_session_status_to_v2_variant( $status_key )
		: 'neutral';
	$out['status_class'] = 'cp-admin-status--' . $status_variant;

	$tol       = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$total     = function_exists( 'mankai_portal_get_billable_total_amount' ) ? (float) mankai_portal_get_billable_total_amount( $session_id ) : 0.0;
	$paid      = function_exists( 'mankai_portal_calc_paid_to_date' ) ? (float) mankai_portal_calc_paid_to_date( $session_id ) : 0.0;
	$remaining = function_exists( 'mankai_portal_calc_remaining' )
		? max( 0.0, (float) mankai_portal_calc_remaining( $session_id ) )
		: max( 0.0, $total - $paid );
	if ( $total <= $tol && $paid <= $tol ) {
		$out['paid_label'] = __( 'No charge', 'mankai-crm' );
		$out['paid_class'] = 'cp-admin-status--neutral';
	} elseif ( $remaining <= $tol ) {
		$out['paid_label'] = __( 'Paid', 'mankai-crm' );
		$out['paid_class'] = 'cp-admin-status--success';
	} elseif ( $paid > $tol ) {
		$out['paid_label'] = __( 'Partial', 'mankai-crm' );
		$out['paid_class'] = 'cp-admin-status--warning';
	} else {
		$out['paid_label'] = __( 'Unpaid', 'mankai-crm' );
		$out['paid_class'] = 'cp-admin-status--danger';
	}
	$currency = function_exists( 'mankai_portal_get_currency' ) ? (string) mankai_portal_get_currency( $session_id ) : 'USD';
	if ( function_exists( 'mankai_portal_sessions_admin_effective_currency' ) ) {
		$currency = (string) mankai_portal_sessions_admin_effective_currency( $currency );
	}
	$fmt_money            = static function ( $amount ) use ( $currency ) {
		if ( function_exists( 'mankai_portal_format_money_plain' ) ) {
			return (string) mankai_portal_format_money_plain( $amount, $currency );
		}
		return $currency . ' ' . number_format( (float) $amount, 2 );
	};
	$out['total_fmt']     = $fmt_money( $total );
	$out['paid_fmt']      = $fmt_money( $paid );
	$out['remaining_fmt'] = $fmt_money( $remaining );

	$contract_req = function_exists( 'mankai_portal_session_is_contract_required' )
		&& mankai_portal_session_is_contract_required( $session_id );
	$signed_meta  = get_post_meta( $session_id, 'mankai_contract_signed', true );
	$is_signed    = ( $signed_meta && '0' !== (string) $signed_meta );
	if ( $is_signed ) {
		$out['has_contract']    = true;
		$out['contract_status'] = __( 'Signed', 'mankai-crm' );
		$out['contract_class']  = 'cp-admin-status--success';
		$out['contract_sub']    = __( 'Contract on file', 'mankai-crm' );
	} elseif ( $contract_req ) {
		$out['has_contract']    = true;
		$out['contract_status'] = __( 'Pending', 'mankai-crm' );
		$out['contract_class']  = 'cp-admin-status--warning';
		$out['contract_sub']    = __( 'Waiting for client signature', 'mankai-crm' );
	}

	$q_ref = (string) get_post_meta( $session_id, '_mankai_questionnaire_form_id', true );
	if ( '' !== $q_ref && '0' !== $q_ref ) {
		$out['has_questionnaire'] = true;
		$out['q_done']            = function_exists( 'mankai_portal_is_session_questionnaire_done_for_ui' )
			? (bool) mankai_portal_is_session_questionnaire_done_for_ui( $session_id )
			: false;
		$form                     = function_exists( 'mankai_fb_get_form_for_post' ) ? mankai_fb_get_form_for_post( $session_id ) : null;
		$q_title                  = ( is_array( $form ) && ! empty( $form['title'] ) ) ? (string) $form['title'] : '';
		$out['q_title']           = '' !== $q_title ? $q_title : __( 'Questionnaire', 'mankai-crm' );
		if ( $out['q_done'] ) {
			$out['q_status']       = __( 'Completed', 'mankai-crm' );
			$out['q_status_class'] = 'cp-admin-status--success';
		} else {
			$out['q_status']       = __( 'Pending', 'mankai-crm' );
			$out['q_status_class'] = 'cp-admin-status--warning';
		}

		$can_view = ! function_exists( 'mankai_fb_current_user_can_view_questionnaire_answers' )
			|| mankai_fb_current_user_can_view_questionnaire_answers( $session_id );
		$answers  = function_exists( 'mankai_fb_get_questionnaire_answers' ) ? mankai_fb_get_questionnaire_answers( $session_id ) : array();
		if ( $can_view && ! empty( $answers ) && function_exists( 'mankai_fb_render_questionnaire_view' ) ) {
			$out['q_html'] = (string) mankai_fb_render_questionnaire_view( $session_id, true );
		}
	}

	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		$out['session_url'] = (string) mankai_admin_portal_url( 'sessions', array( 'cp_session_id' => $session_id ) );
	}

	$included               = function_exists( 'mankai_portal_session_included_images' )
		? (int) mankai_portal_session_included_images( $session_id )
		: (int) get_post_meta( $session_id, 'mankai_included_images', true );
	$out['included_images'] = $included;
	$out['included_label']  = $included > 0
		? sprintf(
			/* translators: %d: included image count from the session */
			_n( '%d image', '%d images', $included, 'mankai-crm' ),
			$included
		)
		: __( 'Unlimited', 'mankai-crm' );

	$preview_bits   = array_filter(
		array(
			$out['client'],
			$out['session_type'] ? $out['session_type'] : $out['session_title'],
			$out['day_short'],
			$out['included_label'],
		)
	);
	$out['preview'] = $preview_bits ? implode( ' · ', $preview_bits ) : $out['session_title'];

	return $out;
}

// ── Gallery Edit Screen ────────────────────────────────────────

