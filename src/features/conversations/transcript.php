<?php
/**
 * Conversation transcript export (PDF, with a plain-text fallback).
 *
 * Exports the CLIENT-facing thread: internal staff notes (kind = 'note') are
 * excluded, because the common use for a downloaded transcript is handing it to
 * the client or filing it against the job, and a leaked internal note is the one
 * failure here that cannot be walked back.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every message in a conversation, oldest first.
 *
 * Because mankai_conv_get_messages() is capped at 100 rows per call, a long thread has to
 * be walked with the seq cursor rather than asked for in one go.
 *
 * @param int $conversation_id Conversation ID.
 * @return array<int, array<string,mixed>>
 */
function mankai_conv_transcript_messages( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_get_messages' ) ) {
		return array();
	}

	$all   = array();
	$after = 0;
	// Ceiling on pages, not on messages: a runaway cursor must not hang the request.
	$max_pages = 200;

	for ( $page = 0; $page < $max_pages; $page++ ) {
		$rows = mankai_conv_get_messages(
			$conversation_id,
			array(
				'audience'  => 'client',
				'after_seq' => $after,
				'limit'     => 100,
			)
		);

		if ( ! is_array( $rows ) || empty( $rows ) ) {
			break;
		}

		foreach ( $rows as $row ) {
			if ( is_array( $row ) ) {
				$all[]  = $row;
				$latest = absint( $row['seq'] ?? 0 );
				if ( $latest > $after ) {
					$after = $latest;
				}
			}
		}

		if ( count( $rows ) < 100 ) {
			break;
		}
	}

	return $all;
}

/**
 * Render a stored UTC timestamp in the site's timezone and formats.
 *
 * @param string $gmt_datetime 'Y-m-d H:i:s' in UTC.
 * @return string
 */
function mankai_conv_transcript_local_time( $gmt_datetime ) {
	$gmt_datetime = trim( (string) $gmt_datetime );
	if ( '' === $gmt_datetime ) {
		return '';
	}
	$ts = strtotime( $gmt_datetime . ' UTC' );
	if ( ! $ts ) {
		return $gmt_datetime;
	}
	return mankai_portal_client_date( 'long', $ts ) . ' ' . mankai_portal_client_date( 'time', $ts );
}

/**
 * Display name for a message author.
 *
 * @param array<string,mixed> $row Message row.
 * @return string
 */
function mankai_conv_transcript_author_label( array $row ) {
	$label = trim( (string) ( $row['author_label'] ?? '' ) );
	if ( '' !== $label ) {
		return $label;
	}

	switch ( sanitize_key( (string) ( $row['author_type'] ?? '' ) ) ) {
		case 'staff':
			return __( 'Studio', 'mankai-crm' );
		case 'client':
			return __( 'Client', 'mankai-crm' );
		case 'system':
		case 'automation':
			return __( 'System', 'mankai-crm' );
		default:
			return __( 'Unknown', 'mankai-crm' );
	}
}

/**
 * Filename stem for a conversation export (no extension).
 *
 * @param int $conversation_id Conversation ID.
 * @return string
 */
function mankai_conv_transcript_filename( $conversation_id ) {
	$name = 'conversation-' . absint( $conversation_id ) . '-' . wp_date( 'Ymd-His' );
	return (string) preg_replace( '/[^a-zA-Z0-9._-]/', '', $name );
}

/**
 * Table-based HTML for Dompdf. No flex/grid — Dompdf supports neither.
 *
 * @param array<string,mixed>             $conv     Conversation row.
 * @param array<int, array<string,mixed>> $messages Message rows.
 * @return string
 */
function mankai_conv_transcript_build_html( array $conv, array $messages ) {
	$conversation_id = absint( $conv['id'] ?? 0 );
	$subject         = trim( (string) ( $conv['subject'] ?? '' ) );
	if ( '' === $subject ) {
		$subject = sprintf(
			/* translators: %d: conversation ID */
			__( 'Conversation #%d', 'mankai-crm' ),
			$conversation_id
		);
	}

	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

	$html  = '<html><head><meta charset="utf-8" /></head><body style="font-family:' . mankai_pdf_font_stack( 'sans' ) . ';font-size:11pt;color:#1a1a1a;">';
	$html .= '<h1 style="font-size:16pt;margin:0 0 4pt 0;">' . esc_html( $subject ) . '</h1>';
	$html .= '<p style="font-size:9pt;color:#666;margin:0 0 14pt 0;">' . esc_html( $site ) . '</p>';

	$html .= '<table style="width:100%;border-collapse:collapse;margin:0 0 16pt 0;font-size:9pt;color:#444;">';
	$html .= '<tr><td style="padding:2pt 8pt 2pt 0;">' . esc_html__( 'Started', 'mankai-crm' ) . '</td>';
	$html .= '<td style="padding:2pt 0;">' . esc_html( mankai_conv_transcript_local_time( (string) ( $conv['created_at'] ?? '' ) ) ) . '</td></tr>';
	$html .= '<tr><td style="padding:2pt 8pt 2pt 0;">' . esc_html__( 'Status', 'mankai-crm' ) . '</td>';
	$html .= '<td style="padding:2pt 0;">' . esc_html( (string) ( $conv['status'] ?? '' ) ) . '</td></tr>';
	$html .= '<tr><td style="padding:2pt 8pt 2pt 0;">' . esc_html__( 'Messages', 'mankai-crm' ) . '</td>';
	$html .= '<td style="padding:2pt 0;">' . esc_html( (string) count( $messages ) ) . '</td></tr>';

	if ( function_exists( 'mankai_conv_csat_get' ) ) {
		$csat = mankai_conv_csat_get( $conversation_id );
		if ( is_array( $csat ) ) {
			$rating = sprintf(
				/* translators: 1: score, 2: highest possible score */
				__( '%1$d of %2$d', 'mankai-crm' ),
				(int) $csat['score'],
				function_exists( 'mankai_conv_csat_scale_max' ) ? mankai_conv_csat_scale_max() : 5
			);
			$html .= '<tr><td style="padding:2pt 8pt 2pt 0;">' . esc_html__( 'Rating', 'mankai-crm' ) . '</td>';
			$html .= '<td style="padding:2pt 0;">' . esc_html( $rating ) . '</td></tr>';
		}
	}
	$html .= '</table>';

	if ( empty( $messages ) ) {
		$html .= '<p style="color:#666;">' . esc_html__( 'This conversation has no messages.', 'mankai-crm' ) . '</p>';
	}

	foreach ( $messages as $row ) {
		$is_staff = 'staff' === sanitize_key( (string) ( $row['author_type'] ?? '' ) );
		$bg       = $is_staff ? '#f4f6f8' : '#ffffff';

		$html .= '<table style="width:100%;border-collapse:collapse;margin:0 0 8pt 0;background:' . $bg . ';">';
		$html .= '<tr><td style="padding:6pt 8pt;border-left:2pt solid ' . ( $is_staff ? '#8a94a6' : '#c9d2e0' ) . ';">';
		$html .= '<div style="font-size:9pt;color:#666;margin:0 0 3pt 0;">';
		$html .= '<strong>' . esc_html( mankai_conv_transcript_author_label( $row ) ) . '</strong> &middot; ';
		$html .= esc_html( mankai_conv_transcript_local_time( (string) ( $row['created_at'] ?? '' ) ) );
		$html .= '</div>';
		$html .= '<div style="font-size:10.5pt;line-height:1.45;">' . nl2br( esc_html( (string) ( $row['body_text'] ?? '' ) ) ) . '</div>';
		$html .= '</td></tr></table>';
	}

	$html .= '</body></html>';

	return $html;
}

/**
 * Plain-text transcript, used as the fallback when Dompdf is unavailable.
 *
 * @param array<string,mixed>             $conv     Conversation row.
 * @param array<int, array<string,mixed>> $messages Message rows.
 * @return string
 */
function mankai_conv_transcript_build_text( array $conv, array $messages ) {
	$conversation_id = absint( $conv['id'] ?? 0 );
	$subject         = trim( (string) ( $conv['subject'] ?? '' ) );
	if ( '' === $subject ) {
		$subject = sprintf(
			/* translators: %d: conversation ID */
			__( 'Conversation #%d', 'mankai-crm' ),
			$conversation_id
		);
	}

	$lines   = array();
	$lines[] = $subject;
	$lines[] = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	/* translators: %s: the date and time the conversation started */
	$lines[] = sprintf( __( 'Started: %s', 'mankai-crm' ), mankai_conv_transcript_local_time( (string) ( $conv['created_at'] ?? '' ) ) );
	/* translators: %s: the conversation's status, e.g. open or archived */
	$lines[] = sprintf( __( 'Status: %s', 'mankai-crm' ), (string) ( $conv['status'] ?? '' ) );
	$lines[] = str_repeat( '-', 60 );
	$lines[] = '';

	foreach ( $messages as $row ) {
		$lines[] = mankai_conv_transcript_author_label( $row ) . ' · ' . mankai_conv_transcript_local_time( (string) ( $row['created_at'] ?? '' ) );
		$lines[] = (string) ( $row['body_text'] ?? '' );
		$lines[] = '';
	}

	return implode( "\r\n", $lines );
}

/**
 * Whether Dompdf can be loaded.
 *
 * @return bool
 */
function mankai_conv_transcript_pdf_available() {
	if ( class_exists( 'Dompdf\\Dompdf' ) ) {
		return true;
	}
	if ( defined( 'MANKAI_PORTAL_DIR' ) ) {
		$autoload = trailingslashit( MANKAI_PORTAL_DIR ) . 'vendor/autoload.php';
		if ( is_readable( $autoload ) ) {
			require_once $autoload;
		}
	}
	return class_exists( 'Dompdf\\Dompdf' );
}

/**
 * Build a transcript in the requested format.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $format          pdf|txt. Falls back to txt when Dompdf is missing.
 * @return array{bytes:string,filename:string,mime:string}|null
 */
function mankai_conv_transcript_generate( $conversation_id, $format = 'pdf' ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_get' ) ) {
		return null;
	}

	$conv = mankai_conv_get( $conversation_id );
	if ( ! is_array( $conv ) ) {
		return null;
	}

	$messages = mankai_conv_transcript_messages( $conversation_id );
	$stem     = mankai_conv_transcript_filename( $conversation_id );
	$format   = ( 'txt' === $format ) ? 'txt' : 'pdf';

	if ( 'pdf' === $format && ! mankai_conv_transcript_pdf_available() ) {
		$format = 'txt';
	}

	if ( 'txt' === $format ) {
		return array(
			'bytes'    => mankai_conv_transcript_build_text( $conv, $messages ),
			'filename' => $stem . '.txt',
			'mime'     => 'text/plain; charset=UTF-8',
		);
	}

	if ( defined( 'MANKAI_PORTAL_DIR' ) ) {
		require_once trailingslashit( MANKAI_PORTAL_DIR ) . 'src/features/private-media/pdf-security.php';
	}

	$html = mankai_conv_transcript_build_html( $conv, $messages );

	try {
		$opts   = function_exists( 'mankai_pdf_safe_dompdf_options' ) ? mankai_pdf_safe_dompdf_options() : array();
		$dompdf = new \Dompdf\Dompdf( $opts );
		$html = mankai_pdf_prepare_html( $html );
		mankai_pdf_register_fonts( $dompdf );
		$dompdf->loadHtml( $html );
		$dompdf->setPaper( 'letter', 'portrait' );
		$dompdf->render();
		return array(
			'bytes'    => (string) $dompdf->output(),
			'filename' => $stem . '.pdf',
			'mime'     => 'application/pdf',
		);
	} catch ( Throwable $e ) {
		mankai_log( 'Mankai conversation transcript PDF error: ' . $e->getMessage() );
		return null;
	}
}

/**
 * Nonce-signed download URL for a conversation transcript.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $format          pdf|txt.
 * @return string Empty when the ID is invalid.
 */
function mankai_conv_transcript_download_url( $conversation_id, $format = 'pdf' ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id ) {
		return '';
	}
	$format = ( 'txt' === $format ) ? 'txt' : 'pdf';

	return wp_nonce_url(
		add_query_arg(
			array(
				'action'       => 'mankai_conv_transcript',
				'conversation' => $conversation_id,
				'format'       => $format,
			),
			admin_url( 'admin-post.php' )
		),
		'mankai_conv_transcript_' . $conversation_id
	);
}

/**
 * Admin-post handler: stream a transcript as a download.
 *
 * @return void
 */
function mankai_conv_transcript_handle_download() {
	if ( ! mankai_conv_user_is_staff() ) {
		wp_die( esc_html__( 'Permission denied.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}

	$conversation_id = mankai_request_get_int( 'conversation' );
	$nonce           = mankai_request_get_text( '_wpnonce' );
	if ( ! $conversation_id || ! wp_verify_nonce( $nonce, 'mankai_conv_transcript_' . $conversation_id ) ) {
		wp_die( esc_html__( 'Security check failed.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}

	$format = mankai_request_get_key( 'format', 'pdf' );

	$file = mankai_conv_transcript_generate( $conversation_id, $format );
	if ( ! is_array( $file ) || '' === $file['bytes'] ) {
		wp_die( esc_html__( 'That transcript could not be generated.', 'mankai-crm' ), '', array( 'response' => 500 ) );
	}

	nocache_headers();
	header( 'Content-Type: ' . $file['mime'] );
	header( 'Content-Disposition: attachment; filename="' . $file['filename'] . '"' );
	header( 'Content-Length: ' . strlen( $file['bytes'] ) );
	header( 'X-Content-Type-Options: nosniff' );
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the generated file itself (a PDF or plain text, sent as an attachment): escaping would corrupt it.
	echo $file['bytes'];
	exit;
}
add_action( 'admin_post_mankai_conv_transcript', 'mankai_conv_transcript_handle_download' );
