<?php
/**
 * Calendar schedule PDF — Dompdf download (no browser print dialog).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether Dompdf can generate a calendar PDF.
 *
 * @return bool
 */
function mankai_cal_pdf_available() {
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
 * Signed download URL for the visible calendar range.
 *
 * @param string $start Y-m-d.
 * @param string $end   Y-m-d.
 * @return string Empty when PDF export is unavailable.
 */
function mankai_cal_pdf_download_url( $start, $end ) {
	$start = is_string( $start ) ? $start : '';
	$end   = is_string( $end ) ? $end : '';
	if ( ! mankai_cal_pdf_ymd_valid( $start ) || ! mankai_cal_pdf_ymd_valid( $end ) || ! mankai_cal_pdf_available() ) {
		return '';
	}
	return add_query_arg(
		array(
			'action'           => 'mankai_cal_pdf_download',
			'start'            => $start,
			'end'              => $end,
			'cp_cal_pdf_nonce' => wp_create_nonce( 'mankai_cal_pdf' ),
		),
		admin_url( 'admin-post.php' )
	);
}

/**
 * Checks whether a value is a Y-m-d date string.
 *
 * @param string $ymd Candidate date.
 * @return bool
 */
function mankai_cal_pdf_ymd_valid( $ymd ) {
	return is_string( $ymd ) && (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd );
}

/**
 * Midpoint of a visible calendar range (month-grid fetches include spillover days).
 *
 * @param string $start Y-m-d.
 * @param string $end   Y-m-d.
 * @return DateTimeImmutable|null
 */
function mankai_cal_pdf_range_midpoint( $start, $end ) {
	$a = DateTimeImmutable::createFromFormat( '!Y-m-d', $start );
	$b = DateTimeImmutable::createFromFormat( '!Y-m-d', $end );
	if ( ! $a || ! $b ) {
		return null;
	}
	$delta = (int) floor( ( $b->getTimestamp() - $a->getTimestamp() ) / 2 );
	return $a->modify( '+' . max( 0, $delta ) . ' seconds' );
}

/**
 * First and last civil days of the month the PDF represents.
 *
 * @param string $start Y-m-d.
 * @param string $end   Y-m-d.
 * @return array{0:string,1:string}|null
 */
function mankai_cal_pdf_month_span( $start, $end ) {
	$mid = mankai_cal_pdf_range_midpoint( $start, $end );
	if ( ! $mid ) {
		return null;
	}
	return array(
		$mid->modify( 'first day of this month' )->format( 'Y-m-d' ),
		$mid->modify( 'last day of this month' )->format( 'Y-m-d' ),
	);
}

/**
 * Heading for the PDF (month of the range midpoint — not a “week” sheet).
 *
 * @param string $start Y-m-d.
 * @param string $end   Y-m-d.
 * @return string
 */
function mankai_cal_pdf_range_heading( $start, $end ) {
	$mid = mankai_cal_pdf_range_midpoint( $start, $end );
	if ( ! $mid ) {
		return __( 'Calendar', 'mankai-crm' );
	}
	if ( function_exists( 'wp_date' ) ) {
		return (string) mankai_portal_client_date( 'month_year', $mid->getTimestamp() );
	}
	return $mid->format( 'F Y' );
}

/**
 * Download filename for a calendar PDF.
 *
 * @param string $start Y-m-d.
 * @param string $end   Y-m-d.
 * @return string
 */
function mankai_cal_pdf_filename( $start, $end ) {
	$heading = mankai_cal_pdf_range_heading( $start, $end );
	$slug    = preg_replace( '/[^A-Za-z0-9]+/', '-', $heading );
	$slug    = trim( (string) $slug, '-' );
	if ( '' === $slug ) {
		$slug = $start . '-to-' . $end;
	}
	return 'Calendar-' . $slug . '.pdf';
}

/**
 * Display title for one calendar event row.
 *
 * @param array<string,mixed> $ev Event payload from {@see mankai_cal_get_all_events()}.
 * @return string
 */
function mankai_cal_pdf_event_detail( array $ev ) {
	$type = (string) ( $ev['type'] ?? '' );
	if ( 'session' === $type ) {
		$stl = trim( (string) ( $ev['session_type_label'] ?? $ev['session_type'] ?? '' ) );
		$cn  = trim( (string) ( $ev['client_name'] ?? '' ) );
		if ( $stl && $cn ) {
			return $stl . ' · ' . $cn;
		}
		if ( $stl ) {
			return $stl;
		}
		if ( $cn ) {
			return $cn;
		}
	}
	return trim( (string) ( $ev['title'] ?? '' ) );
}

/**
 * Time cell for one event.
 *
 * @param array<string,mixed> $ev Event payload.
 * @return string
 */
function mankai_cal_pdf_event_time( array $ev ) {
	if ( ! empty( $ev['all_day'] ) ) {
		return __( 'All day', 'mankai-crm' );
	}
	$start = trim( (string) ( $ev['start_time'] ?? '' ) );
	$end   = trim( (string) ( $ev['end_time'] ?? '' ) );
	if ( $start && $end ) {
		return $start . ' - ' . $end;
	}
	return '' !== $start ? $start : '-';
}

/**
 * Rows to print: sessions and appointments, not blocked/cancelled.
 *
 * @param array<int,array<string,mixed>> $events Events.
 * @return array<int,array<string,mixed>>
 */
function mankai_cal_pdf_filter_rows( array $events ) {
	$rows = array();
	foreach ( $events as $ev ) {
		if ( ! is_array( $ev ) ) {
			continue;
		}
		$type = (string) ( $ev['type'] ?? '' );
		if ( 'session' !== $type && 'lead' !== $type ) {
			continue;
		}
		$status = strtolower( (string) ( $ev['status'] ?? '' ) );
		if ( in_array( $status, array( 'cancelled', 'canceled' ), true ) ) {
			continue;
		}
		$rows[] = $ev;
	}
	usort(
		$rows,
		static function ( $a, $b ) {
			$c = strcmp( (string) ( $a['date'] ?? '' ), (string) ( $b['date'] ?? '' ) );
			if ( 0 !== $c ) {
				return $c;
			}
			return strcmp( (string) ( $a['start_time'] ?? '' ), (string) ( $b['start_time'] ?? '' ) );
		}
	);
	return $rows;
}

/**
 * Studio / business name for the PDF masthead.
 *
 * @return string
 */
function mankai_cal_pdf_business_name() {
	$business = function_exists( 'get_option' ) ? (string) get_option( 'blogname', '' ) : '';
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		$s     = mankai_portal_get_portal_foundation_settings();
		$shell = is_array( $s['shell'] ?? null ) ? $s['shell'] : array();
		$brand = sanitize_text_field( (string) ( $shell['brand_text'] ?? '' ) );
		if ( '' !== $brand ) {
			$business = $brand;
		}
	}
	$business = trim( $business );
	return '' !== $business ? $business : __( 'Calendar', 'mankai-crm' );
}

/**
 * Table-based HTML for Dompdf.
 *
 * @param string                         $start  Y-m-d.
 * @param string                         $end    Y-m-d.
 * @param array<int,array<string,mixed>> $events Events in range.
 * @return string
 */
function mankai_cal_pdf_build_html( $start, $end, array $events ) {
	$span = mankai_cal_pdf_month_span( $start, $end );
	if ( $span ) {
		$start = $span[0];
		$end   = $span[1];
	}
	$heading  = mankai_cal_pdf_range_heading( $start, $end );
	$business = mankai_cal_pdf_business_name();
	$rows     = mankai_cal_pdf_filter_rows( $events );
	$by_day   = array();
	foreach ( $rows as $ev ) {
		$ymd = (string) ( $ev['date'] ?? '' );
		if ( $ymd < $start || $ymd > $end ) {
			continue;
		}
		if ( ! isset( $by_day[ $ymd ] ) ) {
			$by_day[ $ymd ] = array();
		}
		$by_day[ $ymd ][] = $ev;
	}

	$weekdays = array(
		__( 'Sun', 'mankai-crm' ),
		__( 'Mon', 'mankai-crm' ),
		__( 'Tue', 'mankai-crm' ),
		__( 'Wed', 'mankai-crm' ),
		__( 'Thu', 'mankai-crm' ),
		__( 'Fri', 'mankai-crm' ),
		__( 'Sat', 'mankai-crm' ),
	);
	$first    = DateTimeImmutable::createFromFormat( '!Y-m-d', $start );
	$last     = DateTimeImmutable::createFromFormat( '!Y-m-d', $end );
	$cells    = array();
	if ( $first && $last ) {
		$pad = (int) $first->format( 'w' );
		for ( $i = 0; $i < $pad; $i++ ) {
			$cells[] = null;
		}
		$cursor = $first;
		while ( $cursor <= $last ) {
			$cells[] = $cursor;
			$cursor  = $cursor->modify( '+1 day' );
		}
		while ( count( $cells ) % 7 !== 0 ) {
			$cells[] = null;
		}
	}

	ob_start();
	?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( mankai_portal_document_lang_tag() ); ?>">
<head>
<meta charset="utf-8" />
<title><?php echo esc_html( $heading ); ?></title>
<style>
body.cp-cal-pdf{margin:0;padding:0;font-family:<?php echo esc_html( function_exists( 'mankai_pdf_font_stack' ) ? mankai_pdf_font_stack( 'sans', 'DejaVu Sans,Helvetica,Arial,sans-serif' ) : 'DejaVu Sans,Helvetica,Arial,sans-serif' ); ?>;color:#0a0a0a;font-size:11px;line-height:1.35;}
.cp-cal-pdf__wrap{padding:22px 24px 18px;}
.cp-cal-pdf__brand{margin:0 0 4px;font-size:10px;color:#64748b;}
.cp-cal-pdf__title{margin:0 0 14px;font-size:22px;font-weight:700;letter-spacing:-0.03em;color:#0a0a0a;}
.cp-cal-pdf__grid{width:100%;border-collapse:collapse;table-layout:fixed;}
.cp-cal-pdf__grid th{padding:0 6px 8px;text-align:left;font-size:9px;color:#64748b;font-weight:700;border-bottom:1px solid #e5e7eb;}
.cp-cal-pdf__grid td{width:14.28%;height:92px;padding:6px 6px 7px;vertical-align:top;border:1px solid #e8edf2;background:#fff;}
.cp-cal-pdf__grid td.cp-cal-pdf__pad{background:#f8fafc;border-color:#eef2f6;}
.cp-cal-pdf__num{display:block;margin:0 0 4px;font-size:11px;font-weight:700;color:#0f172a;}
.cp-cal-pdf__ev{margin:0 0 3px;font-size:8px;line-height:1.25;color:#334155;}
.cp-cal-pdf__ev-time{font-weight:700;color:#0f172a;}
.cp-cal-pdf__more{margin:0;font-size:8px;color:#64748b;}
.cp-cal-pdf__empty{margin:8px 0 0;color:#64748b;}
</style>
</head>
<body class="cp-cal-pdf">
<div class="cp-cal-pdf__wrap">
	<p class="cp-cal-pdf__brand"><?php echo esc_html( $business ); ?></p>
	<h1 class="cp-cal-pdf__title"><?php echo esc_html( $heading ); ?></h1>
	<?php if ( ! $cells ) : ?>
	<p class="cp-cal-pdf__empty"><?php echo esc_html__( 'Nothing scheduled in this range.', 'mankai-crm' ); ?></p>
	<?php else : ?>
	<table class="cp-cal-pdf__grid" role="table">
		<thead>
			<tr>
			<?php foreach ( $weekdays as $wd ) : ?>
				<th><?php echo esc_html( $wd ); ?></th>
			<?php endforeach; ?>
			</tr>
		</thead>
		<tbody>
		<?php
		$chunks = array_chunk( $cells, 7 );
		foreach ( $chunks as $week ) {
			echo '<tr>';
			foreach ( $week as $day ) {
				if ( ! $day instanceof DateTimeImmutable ) {
					echo '<td class="cp-cal-pdf__pad">&nbsp;</td>';
					continue;
				}
				$ymd        = $day->format( 'Y-m-d' );
				$day_events = isset( $by_day[ $ymd ] ) ? $by_day[ $ymd ] : array();
				$shown      = array_slice( $day_events, 0, 4 );
				$extra      = count( $day_events ) - count( $shown );
				echo '<td>';
				echo '<span class="cp-cal-pdf__num">' . esc_html( $day->format( 'j' ) ) . '</span>';
				foreach ( $shown as $ev ) {
					$time = mankai_cal_pdf_event_time( $ev );
					$det  = mankai_cal_pdf_event_detail( $ev );
					echo '<p class="cp-cal-pdf__ev">';
					if ( '' !== $time && '-' !== $time ) {
						echo '<span class="cp-cal-pdf__ev-time">' . esc_html( $time ) . '</span> ';
					}
					echo esc_html( $det );
					echo '</p>';
				}
				if ( $extra > 0 ) {
					echo '<p class="cp-cal-pdf__more">+' . esc_html( (string) $extra ) . '</p>';
				}
				echo '</td>';
			}
			echo '</tr>';
		}
		?>
		</tbody>
	</table>
	<?php endif; ?>
</div>
</body>
</html>
	<?php
	return (string) ob_get_clean();
}

/**
 * Render PDF bytes for a date range.
 *
 * @param string $start Y-m-d.
 * @param string $end   Y-m-d.
 * @return array{bytes:string,filename:string}|null
 */
function mankai_cal_pdf_generate( $start, $end ) {
	if ( ! mankai_cal_pdf_ymd_valid( $start ) || ! mankai_cal_pdf_ymd_valid( $end ) || ! mankai_cal_pdf_available() ) {
		return null;
	}
	if ( ! function_exists( 'mankai_cal_get_session_and_unmigrated_lead_events' ) ) {
		return null;
	}
	$span = mankai_cal_pdf_month_span( $start, $end );
	if ( $span ) {
		$start = $span[0];
		$end   = $span[1];
	}
	require_once trailingslashit( MANKAI_PORTAL_DIR ) . 'src/features/private-media/pdf-security.php';
	$events = mankai_cal_get_session_and_unmigrated_lead_events( $start, $end );
	$html   = mankai_cal_pdf_build_html( $start, $end, is_array( $events ) ? $events : array() );

	if ( function_exists( 'mankai_pdf_inline_local_images' ) ) {
		$html = mankai_pdf_inline_local_images( $html );
	}

	try {
		$opts   = function_exists( 'mankai_pdf_safe_dompdf_options' )
			? mankai_pdf_safe_dompdf_options(
				array(
					'defaultPaperOrientation' => 'landscape',
				)
			)
			: array();
		$dompdf = new \Dompdf\Dompdf( $opts );
		$html = mankai_pdf_prepare_html( $html );
		mankai_pdf_register_fonts( $dompdf );
		$dompdf->loadHtml( $html );
		$dompdf->render();
		return array(
			'bytes'    => (string) $dompdf->output(),
			'filename' => mankai_cal_pdf_filename( $start, $end ),
		);
	} catch ( Throwable $e ) {
		mankai_log( 'Mankai calendar PDF error: ' . $e->getMessage() );
		return null;
	}
}

/**
 * Streams the calendar PDF as a download.
 *
 * @return void
 */
function mankai_cal_handle_pdf_download() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permission denied.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}
	$nonce = isset( $_GET['cp_cal_pdf_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['cp_cal_pdf_nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'mankai_cal_pdf' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}
	$start = isset( $_GET['start'] ) ? sanitize_text_field( wp_unslash( $_GET['start'] ) ) : '';
	$end   = isset( $_GET['end'] ) ? sanitize_text_field( wp_unslash( $_GET['end'] ) ) : '';
	$pdf   = mankai_cal_pdf_generate( $start, $end );
	if ( ! $pdf || '' === $pdf['bytes'] ) {
		wp_die( esc_html__( 'PDF export is not available on this server.', 'mankai-crm' ), '', array( 'response' => 500 ) );
	}

	nocache_headers();
	header( 'Content-Type: application/pdf' );
	header( 'Content-Disposition: attachment; filename="' . $pdf['filename'] . '"' );
	header( 'Content-Length: ' . strlen( $pdf['bytes'] ) );
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF payload.
	echo $pdf['bytes'];
	exit;
}
add_action( 'admin_post_mankai_cal_pdf_download', 'mankai_cal_handle_pdf_download' );
