<?php
/**
 * Signed document PDF export.
 *
 * Server-side Dompdf letter (same family as the invoice PDF). Not the browser
 * print dialog — no URL/date chrome, no “print page” look.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/pdf-audit.php';

/**
 * Whether Dompdf can generate a document PDF.
 *
 * @return bool
 */
function mankai_portal_doc_pdf_available() {
	if ( function_exists( 'mankai_portal_invoice_pdf_available' ) ) {
		return (bool) mankai_portal_invoice_pdf_available();
	}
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
 * Whether the current user may view/download this document.
 *
 * @param int $project_id Session / entity ID.
 * @return bool
 */
function mankai_portal_user_can_view_document( $project_id ) {
	$project_id = absint( $project_id );
	if ( ! $project_id || ! get_post( $project_id ) ) {
		return false;
	}
	if ( current_user_can( 'manage_options' ) ) {
		return true;
	}
	// Delegated staff: the registered cp_portal_staff_access_* capabilities, not
	// the never-defined cp_portal_current_user_is_staff() this used to call (A6-15).
	if ( function_exists( 'mankai_portal_user_can_staff_access_entity' )
		&& mankai_portal_user_can_staff_access_entity( get_current_user_id(), $project_id ) ) {
		return true;
	}
	$owner = (int) get_post_meta( $project_id, 'mankai_client_user_id', true );
	return $owner && get_current_user_id() === $owner;
}

/**
 * Whether the current user may download the staff copy of a document PDF.
 *
 * Staff only: administrators, or delegated staff with access to the entity.
 * Record ownership is not enough - clients only ever get the signed copy.
 *
 * @param int $project_id Session / entity ID.
 * @return bool
 */
function mankai_portal_doc_pdf_user_is_staff( $project_id ) {
	$project_id = absint( $project_id );
	if ( ! $project_id || ! get_post( $project_id ) ) {
		return false;
	}
	if ( current_user_can( 'manage_options' ) ) {
		return true;
	}
	return function_exists( 'mankai_portal_user_can_staff_access_entity' )
		&& mankai_portal_user_can_staff_access_entity( get_current_user_id(), $project_id );
}

/**
 * Normalize the PDF copy flag: '' (the client's signed copy) or 'staff'.
 *
 * @param mixed $copy Raw flag.
 * @return string
 */
function mankai_portal_doc_pdf_copy( $copy ) {
	return 'staff' === $copy ? 'staff' : '';
}

/**
 * Nonce action for a document PDF link. The staff copy has its own action, so
 * a client's signed-copy link can never be turned into the staff variant.
 *
 * @param int    $project_id  Session / entity ID.
 * @param string $instance_id Document instance key.
 * @param string $copy        '' or 'staff'.
 * @return string
 */
function mankai_portal_doc_pdf_nonce_action( $project_id, $instance_id, $copy = '' ) {
	$prefix = 'staff' === mankai_portal_doc_pdf_copy( $copy ) ? 'cp_portal_doc_pdf_staff_' : 'cp_portal_doc_pdf_';
	return $prefix . absint( $project_id ) . '_' . sanitize_key( (string) $instance_id );
}

/**
 * Signed download URL for a signed document PDF.
 *
 * Pass `array( 'staff' => true )` for the staff copy: any document on the
 * session (the contract signed during booking included), signed or not. An
 * unsigned staff copy is marked "Awaiting signature" and has no receipt. The
 * default (client) link is unchanged: signed instances only.
 *
 * @param int                  $project_id  Session / entity ID.
 * @param string               $instance_id Document instance key.
 * @param array<string, mixed> $args        Optional. `staff` (bool).
 * @return string Empty when the document is unsigned or PDF is unavailable.
 */
function mankai_portal_doc_pdf_url( $project_id, $instance_id, $args = array() ) {
	$project_id  = absint( $project_id );
	$instance_id = sanitize_key( (string) $instance_id );
	if ( ! $project_id || '' === $instance_id || ! mankai_portal_doc_pdf_available() ) {
		return '';
	}
	if ( is_array( $args ) && ! empty( $args['staff'] ) ) {
		if ( ! function_exists( 'mankai_portal_doc_get_session_document' ) || ! mankai_portal_doc_get_session_document( $project_id, $instance_id ) ) {
			return '';
		}
		return wp_nonce_url(
			admin_url( 'admin-post.php?action=mankai_portal_doc_pdf&project=' . $project_id . '&instance=' . rawurlencode( $instance_id ) . '&copy=staff' ),
			mankai_portal_doc_pdf_nonce_action( $project_id, $instance_id, 'staff' )
		);
	}
	if ( ! function_exists( 'mankai_portal_doc_get_instance' ) ) {
		return '';
	}
	$inst = mankai_portal_doc_get_instance( $project_id, $instance_id );
	if ( ! $inst || ! function_exists( 'mankai_portal_doc_is_signed' ) || ! mankai_portal_doc_is_signed( $inst ) ) {
		return '';
	}
	return wp_nonce_url(
		admin_url( 'admin-post.php?action=mankai_portal_doc_pdf&project=' . $project_id . '&instance=' . rawurlencode( $instance_id ) ),
		mankai_portal_doc_pdf_nonce_action( $project_id, $instance_id )
	);
}

/**
 * Download filename for a document PDF.
 *
 * @param string $title Document title.
 * @return string
 */
function mankai_portal_doc_pdf_filename( $title ) {
	$slug = sanitize_title( (string) $title );
	if ( '' === $slug ) {
		$slug = 'document';
	}
	return $slug . '.pdf';
}

/**
 * Build letter HTML for Dompdf (tables + inline styles, no flex/grid).
 *
 * @param array<string,mixed> $model Prepared document fields.
 * @return string
 */
function mankai_portal_doc_build_pdf_html( $model ) {
	$model = is_array( $model ) ? $model : array();

	$ink    = '#191919';
	$muted  = '#525252';
	$soft   = '#737373';
	$line   = '#e5e5e5';
	$accent = '#0a0a0a';
	if ( function_exists( 'mankai_portal_invoice_pdf_accent' ) ) {
		$accent = (string) mankai_portal_invoice_pdf_accent();
	}

	$title         = esc_html( (string) ( $model['title'] ?? __( 'Document', 'mankai-crm' ) ) );
	$type_label    = esc_html( (string) ( $model['type_label'] ?? __( 'Document', 'mankai-crm' ) ) );
	$project_title = esc_html( (string) ( $model['project_title'] ?? '' ) );
	$studio        = esc_html( (string) ( $model['studio'] ?? '' ) );
	$logo_url      = (string) ( $model['logo_url'] ?? '' );
	$sent_lbl      = esc_html( (string) ( $model['sent_label'] ?? '' ) );
	$body_html     = (string) ( $model['body_html'] ?? '' );
	$signer_name   = esc_html( (string) ( $model['signer_name'] ?? '' ) );
	$signer_email  = esc_html( (string) ( $model['signer_email'] ?? '' ) );
	$signed_date   = esc_html( (string) ( $model['signed_date'] ?? '' ) );
	// Staff copies of unsigned documents: same letter, marked as awaiting a
	// signature, with no signing receipt. Models without the key are signed.
	$is_signed   = ! array_key_exists( 'signed', $model ) || ! empty( $model['signed'] );
	$state_plain = $is_signed ? __( 'Signed', 'mankai-crm' ) : __( 'Awaiting signature', 'mankai-crm' );
	$signed_word = esc_html( $state_plain );
	$state_color = $is_signed ? '#047857' : '#b45309';

	$logo_cell = '';
	if ( '' !== $logo_url ) {
		$logo_cell = '<img src="' . esc_url( $logo_url ) . '" alt="" width="34" height="34" style="width:34px;height:34px;border-radius:8px;display:block;" />';
	}

	$lead_bits = array_filter(
		array(
			(string) ( $model['project_title'] ?? '' ),
			(string) ( $model['sent_label'] ?? '' ),
			$state_plain,
		)
	);
	$lead      = esc_html( implode( ' · ', $lead_bits ) );

	$receipt_rows = '';
	if ( $signer_name ) {
		$receipt_rows .= '<div style="margin:0 0 8px;"><div style="font-size:10px;color:' . $soft . ';">' . esc_html__( 'Signed by', 'mankai-crm' ) . '</div><div style="font-size:13px;font-weight:bold;color:' . $ink . ';margin-top:2px;">' . $signer_name . '</div></div>';
	}
	if ( $signer_email ) {
		$receipt_rows .= '<div style="margin:0 0 8px;"><div style="font-size:10px;color:' . $soft . ';">' . esc_html__( 'Email', 'mankai-crm' ) . '</div><div style="font-size:13px;font-weight:bold;color:' . $ink . ';margin-top:2px;">' . $signer_email . '</div></div>';
	}
	if ( $signed_date ) {
		$receipt_rows .= '<div style="margin:0;"><div style="font-size:10px;color:' . $soft . ';">' . esc_html__( 'Date', 'mankai-crm' ) . '</div><div style="font-size:13px;font-weight:bold;color:' . $ink . ';margin-top:2px;">' . $signed_date . '</div></div>';
	}

	$receipt = '';
	if ( $is_signed ) {
		$receipt = '<table style="width:100%;border-collapse:collapse;margin-top:28px;border:1px solid ' . $line . ';page-break-inside:avoid;">
<tr>
	<td style="vertical-align:middle;padding:22px 24px;width:50%;">
		<div style="font-size:10px;font-weight:bold;color:#047857;">' . $signed_word . '</div>
		<div style="font-size:16px;font-weight:bold;letter-spacing:-.02em;color:' . $ink . ';margin-top:4px;">' . esc_html__( 'Document signed', 'mankai-crm' ) . '</div>
	</td>
	<td style="vertical-align:middle;padding:22px 24px;text-align:right;">' . $receipt_rows . '</td>
</tr>
</table>';
	}

	$html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>' . $title . '</title>
<style>
@page { margin: 0; }
body { margin:0; padding:0; font-family: ' . ( function_exists( 'mankai_pdf_font_stack' ) ? mankai_pdf_font_stack( 'sans' ) : 'DejaVu Sans, sans-serif' ) . '; color:' . $ink . '; background:#ffffff; }
.page { padding: 48px 52px 40px; }
h1,h2,h3,h4 { color:' . $ink . '; font-weight:700; letter-spacing:-0.02em; line-height:1.25; margin:18px 0 8px; page-break-after:avoid; }
h1 { font-size:20px; }
h2 { font-size:16px; }
h3,h4 { font-size:13px; }
.body h1:first-child,.body h2:first-child,.body p:first-child { margin-top:0; }
p { margin:0 0 11px; }
ul,ol { margin:0 0 12px 18px; padding:0; }
li { margin:0 0 5px; }
strong,b { font-weight:700; }
a { color:' . $ink . '; text-decoration:none; }
table { border-collapse:collapse; }
.body table { width:100%; margin:0 0 12px; }
.body td,.body th { padding:6px 0; border-top:1px solid ' . $line . '; text-align:left; vertical-align:top; }
</style>
</head><body><div class="page">

<div style="text-align:center;margin:0 0 36px;">
	<div style="font-size:24px;font-weight:bold;letter-spacing:-.03em;color:' . $ink . ';line-height:1.15;">' . $title . '</div>
	<div style="font-size:11px;color:' . $muted . ';margin-top:10px;">' . $lead . '</div>
</div>

<table style="width:100%;border-collapse:collapse;border-bottom:1px solid ' . $line . ';padding-bottom:4px;">
<tr>
	<td style="vertical-align:middle;width:62%;padding:0 12px 16px 0;">
		<table style="border-collapse:collapse;"><tr>'
			. ( $logo_cell ? '<td style="vertical-align:middle;padding:0 10px 0 0;width:34px;">' . $logo_cell . '</td>' : '' )
			. '<td style="vertical-align:middle;padding:0;">'
			. '<div style="font-size:14px;font-weight:bold;letter-spacing:-.02em;color:' . $accent . ';">' . ( $studio ? $studio : '&nbsp;' ) . '</div>'
			. ( $project_title ? '<div style="font-size:11px;color:' . $muted . ';margin-top:2px;">' . $project_title . '</div>' : '' )
			. '</td></tr></table>
	</td>
	<td style="vertical-align:middle;text-align:right;padding:0 0 16px;">
		<div style="font-size:11px;color:' . $muted . ';">' . $type_label . '</div>
		<div style="font-size:15px;font-weight:bold;letter-spacing:-.02em;color:' . $state_color . ';margin-top:2px;">' . $signed_word . '</div>'
		. ( $sent_lbl ? '<div style="font-size:11px;color:' . $muted . ';margin-top:4px;">' . $sent_lbl . '</div>' : '' ) . '
	</td>
</tr>
</table>

<div class="body" style="margin-top:22px;font-size:12.5px;line-height:1.65;color:' . $ink . ';">' . $body_html . '</div>

' . $receipt . mankai_portal_doc_pdf_audit_html( $model ) . '

<div style="margin-top:32px;padding-top:12px;border-top:1px solid ' . $line . ';font-size:10px;color:' . $soft . ';">'
		. ( $studio ? $studio : '' )
		. ( $studio && $project_title ? ' · ' : '' )
		. $project_title
		. '</div>

</div></body></html>';

	return $html;
}

/**
 * Collect letter fields for a signed document instance.
 *
 * The staff copy ($copy = 'staff') resolves any document on the session,
 * signed or not; callers must have checked mankai_portal_doc_pdf_user_is_staff().
 *
 * @param int    $project_id  Session / entity ID.
 * @param string $instance_id Document instance key.
 * @param string $copy        '' (signed client copy) or 'staff'.
 * @return array<string,mixed>|null
 */
function mankai_portal_doc_pdf_model( $project_id, $instance_id, $copy = '' ) {
	$project_id  = absint( $project_id );
	$instance_id = sanitize_key( (string) $instance_id );
	$staff       = 'staff' === mankai_portal_doc_pdf_copy( $copy );
	if ( ! $project_id || '' === $instance_id || ! function_exists( 'mankai_portal_doc_get_instance' ) || ! function_exists( 'mankai_portal_doc_is_signed' ) ) {
		return null;
	}
	if ( $staff ) {
		$instance = function_exists( 'mankai_portal_doc_get_session_document' )
			? mankai_portal_doc_get_session_document( $project_id, $instance_id )
			: null;
		if ( ! $instance ) {
			return null;
		}
	} else {
		$instance = mankai_portal_doc_get_instance( $project_id, $instance_id );
		if ( ! $instance || ! mankai_portal_doc_is_signed( $instance ) ) {
			return null;
		}
	}
	// A contract signed while booking shows what its booking copy recorded of the signing: IP address, browser, method.
	$instance = function_exists( 'mankai_portal_doc_with_booking_evidence' ) ? mankai_portal_doc_with_booking_evidence( $project_id, $instance ) : $instance;
	$title    = ( $staff && function_exists( 'mankai_portal_doc_instance_label' ) )
		? mankai_portal_doc_instance_label( $instance, __( 'Document', 'mankai-crm' ) )
		: (string) ( $instance['title'] ?? __( 'Document', 'mankai-crm' ) );

	$body = mankai_portal_doc_signing_content( $project_id, $instance )['body_html']; // What the client is shown and the fingerprint covers.
	if ( function_exists( 'mankai_portal_doc_format_body_html' ) ) {
		$body = mankai_portal_doc_format_body_html( $body );
	}
	$body = wp_kses_post( $body );

	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$shell    = is_array( $settings['shell'] ?? null ) ? $settings['shell'] : array();
	$studio   = function_exists( 'mankai_portal_get_resolved_shell_brand_text' )
		? (string) mankai_portal_get_resolved_shell_brand_text( $shell )
		: sanitize_text_field( (string) ( $shell['brand_text'] ?? get_bloginfo( 'name' ) ) );
	$logo     = function_exists( 'mankai_portal_get_client_logo_url' )
		? (string) mankai_portal_get_client_logo_url( 'light' )
		: (string) ( $shell['logo_url'] ?? '' );
	if ( '' === $studio ) {
		$studio = (string) get_bloginfo( 'name' );
	}

	$type_label = function_exists( 'mankai_portal_hub_get_type_label_for_instance' )
		? (string) mankai_portal_hub_get_type_label_for_instance( $instance )
		: __( 'Document', 'mankai-crm' );

	$sent_lbl = '';
	$sent_raw = function_exists( 'mankai_portal_doc_sent_at_raw' ) ? mankai_portal_doc_sent_at_raw( $instance ) : (string) ( $instance['rendered_at'] ?? '' );
	if ( '' !== $sent_raw ) {
		$sent_lbl = sprintf(
			/* translators: %s: formatted date */
			__( 'Sent %s', 'mankai-crm' ),
			mankai_portal_client_date_wall( 'long', strtotime( $sent_raw ) )
		);
	}

	$signed_ts   = ! empty( $instance['signed_at'] ) ? strtotime( (string) $instance['signed_at'] ) : false;
	$signed_date = $signed_ts
		? mankai_portal_client_date_wall( 'long', $signed_ts ) . ' ' . mankai_portal_client_date_wall( 'time', $signed_ts )
		: '';

	$model = array(
		'title'         => sanitize_text_field( $title ),
		'signed'        => mankai_portal_doc_is_signed( $instance ),
		'type_label'    => $type_label,
		'project_title' => sanitize_text_field( wp_strip_all_tags( (string) get_the_title( $project_id ) ) ),
		'studio'        => $studio,
		'logo_url'      => $logo,
		'sent_label'    => $sent_lbl,
		'body_html'     => $body,
		'signer_name'   => sanitize_text_field( (string) ( $instance['signature'] ?? '' ) ),
		'signer_email'  => sanitize_text_field( (string) ( $instance['signer_email'] ?? '' ) ),
		'signed_date'   => $signed_date,
	);
	return array_merge( $model, mankai_portal_doc_pdf_audit_fields( $project_id, $instance ) ); // Signed documents add their signing record.
}

/**
 * Render a signed document to PDF bytes.
 *
 * @param int    $project_id  Session / entity ID.
 * @param string $instance_id Document instance key.
 * @param string $copy        '' (signed client copy) or 'staff'.
 * @return array{bytes:string,filename:string}|null
 */
function mankai_portal_doc_generate_pdf( $project_id, $instance_id, $copy = '' ) {
	return mankai_i18n_with(
		'client',
		static function () use ( $project_id, $instance_id, $copy ) {
			return mankai_portal_doc_render_pdf( $project_id, $instance_id, $copy );
		},
		mankai_i18n_record_client_id( $project_id )
	);
}

/**
 * Render a signed document to PDF bytes, in the words the studio's clients read (mankai_portal_doc_generate_pdf()).
 *
 * @param int    $project_id  Session / entity ID.
 * @param string $instance_id Document instance key.
 * @param string $copy        '' (signed client copy) or 'staff'.
 * @return array{bytes:string,filename:string}|null
 */
function mankai_portal_doc_render_pdf( $project_id, $instance_id, $copy = '' ) {
	$model = mankai_portal_doc_pdf_model( $project_id, $instance_id, $copy );
	if ( ! $model || ! mankai_portal_doc_pdf_available() ) {
		return null;
	}

	require_once trailingslashit( MANKAI_PORTAL_DIR ) . 'src/features/private-media/pdf-security.php';
	$html = mankai_portal_doc_build_pdf_html( $model );

	if ( function_exists( 'mankai_pdf_inline_local_images' ) ) {
		$html = mankai_pdf_inline_local_images( $html );
	}

	try {
		$dompdf = new \Dompdf\Dompdf( mankai_pdf_safe_dompdf_options() );
		$html = mankai_pdf_prepare_html( $html );
		mankai_pdf_register_fonts( $dompdf );
		$dompdf->loadHtml( $html );
		$dompdf->setPaper( 'letter', 'portrait' );
		$dompdf->render();
		return array(
			'bytes'    => (string) $dompdf->output(),
			'filename' => mankai_portal_doc_pdf_filename( (string) ( $model['title'] ?? 'document' ) ),
		);
	} catch ( \Throwable $e ) {
		mankai_log( 'Mankai document PDF error: ' . $e->getMessage() );
		return null;
	}
}

/**
 * Stream a signed document PDF.
 *
 * @param int    $project_id  Session / entity ID.
 * @param string $instance_id Document instance key.
 * @param string $disposition attachment|inline.
 * @param string $copy        '' (signed client copy) or 'staff' (staff only).
 * @return void
 */
function mankai_portal_doc_pdf_stream( $project_id, $instance_id, $disposition = 'attachment', $copy = '' ) {
	$project_id  = absint( $project_id );
	$instance_id = sanitize_key( (string) $instance_id );
	$copy        = mankai_portal_doc_pdf_copy( $copy );
	if ( ! $project_id || '' === $instance_id ) {
		wp_die( esc_html__( 'Invalid document.', 'mankai-crm' ), '', array( 'response' => 400 ) );
	}

	$allowed = 'staff' === $copy
		? mankai_portal_doc_pdf_user_is_staff( $project_id )
		: mankai_portal_user_can_view_document( $project_id );
	if ( ! $allowed ) {
		wp_die( esc_html__( 'You do not have permission to view this document.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}

	$pdf = mankai_portal_doc_generate_pdf( $project_id, $instance_id, $copy );
	if ( ! $pdf || '' === $pdf['bytes'] ) {
		wp_die( esc_html__( 'PDF export is not available for this document.', 'mankai-crm' ), '', array( 'response' => 500 ) );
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
 * Admin-post handler: download a signed document PDF.
 *
 * @return void
 */
function mankai_portal_doc_pdf_download() {
	$project_id  = isset( $_GET['project'] ) ? absint( wp_unslash( $_GET['project'] ) ) : 0;
	$instance_id = isset( $_GET['instance'] ) ? sanitize_key( (string) wp_unslash( $_GET['instance'] ) ) : '';
	$nonce       = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
	// The copy flag is part of the nonce action, so it cannot be added to a
	// signed-copy link; the stream re-checks that the user is staff.
	$copy = isset( $_GET['copy'] ) ? mankai_portal_doc_pdf_copy( sanitize_key( (string) wp_unslash( $_GET['copy'] ) ) ) : '';
	if ( ! $project_id || '' === $instance_id || ! wp_verify_nonce( $nonce, mankai_portal_doc_pdf_nonce_action( $project_id, $instance_id, $copy ) ) ) {
		wp_die( esc_html__( 'Security check failed.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}
	mankai_portal_doc_pdf_stream( $project_id, $instance_id, 'attachment', $copy );
}
add_action( 'admin_post_mankai_portal_doc_pdf', 'mankai_portal_doc_pdf_download' );
