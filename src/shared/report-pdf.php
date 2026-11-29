<?php
/**
 * The studio's PDF reports (Website analytics, Money review, the monthly
 * statement, the year-end summary): one branded look built like the pages
 * they come from. A cover in the studio's colour with its logo, the dates and
 * a one-line recap over the big numbers; then numbered sections that each
 * say one thing in plain words above the chart or table that shows it; the
 * studio's name and the page number at the foot of every page. Also the CSV
 * download that goes with each report.
 * Styles: assets/css/report-pdf.css (read into the document, because Dompdf
 * needs the CSS inside it). Engine: Dompdf, with the plugin's safe options.
 *
 * Every helper returns escaped HTML; arguments named *_html are markup the
 * caller built and escaped.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The studio as the reports show it: name, logo (a data URI Dompdf can draw
 * without fetching anything), colour (the email accent when the studio set
 * one it can read white text on, else Mankai blue) and its legal details for
 * the cover (mankai_portal_report_pdf_legal_lines(), empty when none are set).
 *
 * @return array{name:string,logo:string,accent:string,tint:string,soft:string,legal:array<int,string>}
 */
function mankai_portal_report_pdf_brand() {
	$name   = function_exists( 'mankai_portal_get_studio_name' ) ? (string) mankai_portal_get_studio_name() : '';
	$issuer = function_exists( 'mankai_portal_invoice_document_get_issuer' ) ? (array) mankai_portal_invoice_document_get_issuer() : array();
	$accent = '';
	if ( function_exists( 'mankai_portal_email_events_get_config' ) ) {
		$config = (array) mankai_portal_email_events_get_config();
		$accent = strtolower( (string) ( $config['global']['email_accent_color'] ?? '' ) );
	}
	if ( ! preg_match( '/^#[0-9a-f]{6}$/', $accent ) || '#262626' === $accent || mankai_portal_report_pdf_luminance( $accent ) > 0.45 ) {
		$accent = '#1d4ed8';
	}
	return array(
		'name'   => '' !== trim( $name ) ? $name : (string) get_bloginfo( 'name' ),
		'logo'   => mankai_portal_report_pdf_logo_data( (string) ( $issuer['logo_url'] ?? '' ) ),
		'accent' => $accent,
		'tint'   => mankai_portal_report_pdf_tint( $accent, 0.12 ),
		'soft'   => mankai_portal_report_pdf_tint( $accent, 0.32 ),
		'legal'  => mankai_portal_report_pdf_legal_lines( $issuer ),
	);
}

/**
 * The legal details under the cover's logo, one line each: the legal name,
 * the address lines, then the phone and the tax ID on one line. Only what is set.
 *
 * @param array<string,mixed> $issuer mankai_portal_invoice_document_get_issuer().
 * @return array<int,string>
 */
function mankai_portal_report_pdf_legal_lines( array $issuer ) {
	$contact = array_filter( array( (string) ( $issuer['phone'] ?? '' ), (string) ( $issuer['tax_line'] ?? '' ) ), 'strlen' );
	$lines   = array_merge(
		array( (string) ( $issuer['legal_name'] ?? '' ) ),
		(array) ( $issuer['address_lines'] ?? array() ),
		array( implode( ' · ', $contact ) )
	);
	return array_values( array_filter( array_map( 'strval', $lines ), 'strlen' ) );
}

/**
 * Relative luminance of a colour (0 black to 1 white).
 *
 * @param string $hex #rrggbb.
 * @return float
 */
function mankai_portal_report_pdf_luminance( $hex ) {
	$hex = ltrim( (string) $hex, '#' );
	if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
		return 0.0;
	}
	$lin = array();
	foreach ( str_split( $hex, 2 ) as $pair ) {
		$c     = hexdec( $pair ) / 255;
		$lin[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
	}
	return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
}

/**
 * The studio logo as a data URI, read from this site's own files (never
 * fetched over the network). '' when it isn't a local image.
 *
 * @param string $url Logo URL.
 * @return string
 */
function mankai_portal_report_pdf_logo_data( $url ) {
	$url = (string) $url;
	if ( '' === $url ) {
		return '';
	}
	$uploads = wp_get_upload_dir();
	$map     = array(
		(string) ( $uploads['baseurl'] ?? '' ) => (string) ( $uploads['basedir'] ?? '' ),
	);
	if ( defined( 'MANKAI_PORTAL_URL' ) && defined( 'MANKAI_PORTAL_DIR' ) ) {
		$map[ untrailingslashit( MANKAI_PORTAL_URL ) ] = untrailingslashit( MANKAI_PORTAL_DIR );
	}
	$path = '';
	foreach ( $map as $base_url => $base_dir ) {
		$base_url = set_url_scheme( $base_url );
		if ( '' !== $base_url && 0 === strpos( set_url_scheme( $url ), $base_url . '/' ) ) {
			$path = $base_dir . substr( set_url_scheme( $url ), strlen( $base_url ) );
			break;
		}
	}
	$path = (string) strtok( $path, '?' );
	if ( '' === $path || false !== strpos( $path, '..' ) || ! is_readable( $path ) || filesize( $path ) > 2 * MB_IN_BYTES ) {
		return '';
	}
	$types = array(
		'png'  => 'image/png',
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'gif'  => 'image/gif',
	);
	$ext   = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
	if ( ! isset( $types[ $ext ] ) ) {
		return '';
	}
	return 'data:' . $types[ $ext ] . ';base64,' . base64_encode( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the local logo as a data URI, so Dompdf never fetches anything.
}

/**
 * A light tint of a colour (mixed with white), for soft panels.
 *
 * @param string $hex   #rrggbb.
 * @param float  $share How much of the colour to keep (0-1).
 * @return string #rrggbb.
 */
function mankai_portal_report_pdf_tint( $hex, $share ) {
	$hex = ltrim( (string) $hex, '#' );
	if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
		return '#e8eefc';
	}
	$out = '#';
	foreach ( str_split( $hex, 2 ) as $pair ) {
		$out .= str_pad( dechex( (int) round( 255 - ( 255 - hexdec( $pair ) ) * (float) $share ) ), 2, '0', STR_PAD_LEFT );
	}
	return $out;
}

/**
 * The stylesheet in the studio's colour, ready to sit inside a style element.
 *
 * @param array{accent:string,tint:string,soft:string} $brand From mankai_portal_report_pdf_brand().
 * @return string
 */
function mankai_portal_report_pdf_css( array $brand ) {
	static $raw = null;
	if ( null === $raw ) {
		$path = dirname( __DIR__, 2 ) . '/assets/css/report-pdf.css';
		$raw  = is_readable( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		$raw  = trim( (string) preg_replace( '#/\*.*?\*/#s', '', $raw ) );
	}
	$css = str_ireplace( array( '#1d4ed8', '#e8eefc', '#b9cbf5' ), array( $brand['accent'], $brand['tint'], $brand['soft'] ), $raw );
	require_once __DIR__ . '/pdf-fonts.php';
	$css = mankai_pdf_css_with_font( $css );
	// It is printed inside a style element, so nothing in it may close that early.
	return str_replace( '<', '', $css );
}

/**
 * The cover: studio (with its legal details under the logo when set), title,
 * dates, the recap line and the big numbers.
 *
 * @param array<string,mixed> $brand      From mankai_portal_report_pdf_brand().
 * @param string              $kicker     Small line above the title.
 * @param string              $title      Report title.
 * @param string              $range_text The dates it covers.
 * @param string              $recap_html One-line recap (escaped, may hold <b>).
 * @param string              $stats_html From mankai_portal_report_pdf_stats().
 * @return string
 */
function mankai_portal_report_pdf_cover( array $brand, $kicker, $title, $range_text, $recap_html, $stats_html ) {
	$logo = '' !== (string) $brand['logo'] ? '<img class="rp-top__logo" src="' . esc_attr( (string) $brand['logo'] ) . '" alt="">' : '<span class="rp-top__studio">' . esc_html( (string) $brand['name'] ) . '</span>';
	if ( ! empty( $brand['legal'] ) ) {
		$logo .= '<p class="rp-top__legal">' . implode( '<br>', array_map( 'esc_html', (array) $brand['legal'] ) ) . '</p>';
	}
	/* translators: %s: date the report was made */
	$made  = sprintf( __( 'Made %s', 'mankai-crm' ), mankai_portal_client_date( 'long' ) );
	$html  = '<table class="rp-top"><tr><td>' . $logo . '</td><td class="rp-top__made">' . esc_html( $made ) . '</td></tr></table>';
	$html .= '<div class="rp-cover"><p class="rp-cover__kicker">' . esc_html( $kicker ) . '</p><h1>' . esc_html( $title ) . '</h1><p class="rp-cover__range">' . esc_html( $range_text ) . '</p></div>';
	if ( '' !== $recap_html ) {
		$html .= '<p class="rp-recap">' . $recap_html . '</p>';
	}
	return $html . $stats_html;
}

/**
 * Big numbers, four to a row.
 *
 * @param array<int,array{value:string,label:string,note?:string,down?:bool}> $stats Numbers.
 * @return string
 */
function mankai_portal_report_pdf_stats( array $stats ) {
	$html = '<table class="rp-stats">';
	foreach ( array_chunk( $stats, 4 ) as $chunk ) {
		$html .= '<tr>';
		for ( $i = 0; $i < 4; $i++ ) {
			// The outer cells sit flush with the recap above them.
			$html .= '<td class="rp-stats__cell' . ( 0 === $i ? ' rp-stats__cell--first' : '' ) . ( 3 === $i ? ' rp-stats__cell--last' : '' ) . '">';
			if ( isset( $chunk[ $i ] ) ) {
				$stat  = $chunk[ $i ];
				$note  = (string) ( $stat['note'] ?? '' );
				$html .= '<div class="rp-stat"><b>' . esc_html( (string) $stat['value'] ) . '</b><span>' . esc_html( (string) $stat['label'] ) . '</span>' . ( '' !== $note ? '<em' . ( ! empty( $stat['down'] ) ? ' class="rp-down"' : '' ) . '>' . esc_html( $note ) . '</em>' : '' ) . '</div>';
			}
			$html .= '</td>';
		}
		$html .= '</tr>';
	}
	return $html . '</table>';
}

/**
 * One numbered section: step, headline, line, then what shows it.
 *
 * @param int    $number    Step number.
 * @param string $step      Step name.
 * @param string $headline  The finding, in words.
 * @param string $line      One line that explains it ('' for none).
 * @param string $body_html Chart, table or note.
 * @param bool   $new_page  Start on a new page.
 * @param bool   $long      A long list that may run on to the next pages.
 * @return string
 */
function mankai_portal_report_pdf_section( $number, $step, $headline, $line, $body_html, $new_page = false, $long = false ) {
	$html  = '<div class="rp-section' . ( $new_page ? ' rp-break' : '' ) . ( $long ? ' rp-section--long' : '' ) . '"><p class="rp-step"><span class="rp-step__num">' . esc_html( (string) $number ) . '</span>' . esc_html( $step ) . '</p>';
	$html .= '<h2>' . esc_html( $headline ) . '</h2>';
	if ( '' !== $line ) {
		$html .= '<p class="rp-line">' . esc_html( $line ) . '</p>';
	}
	return $html . $body_html . '</div>';
}

/**
 * The dates a report covers, in words: "September 1 to September 30, 2026".
 *
 * @param string $start First day, Y-m-d.
 * @param string $end   Last day, Y-m-d.
 * @return string
 */
function mankai_portal_report_pdf_dates( $start, $end ) {
	if ( $start === $end ) {
		return mankai_portal_deck_day( $start, 'F j, Y' );
	}
	$same_year = substr( (string) $start, 0, 4 ) === substr( (string) $end, 0, 4 );
	/* translators: 1: first day, 2: last day */
	return sprintf( _x( '%1$s to %2$s', 'a range from a start to an end', 'mankai-crm' ), mankai_portal_deck_day( $start, $same_year ? 'F j' : 'F j, Y' ), mankai_portal_deck_day( $end, 'F j, Y' ) );
}

/**
 * A soft box with a sentence in it.
 *
 * @param string $text Text.
 * @return string
 */
function mankai_portal_report_pdf_note( $text ) {
	return '<p class="rp-note">' . esc_html( $text ) . '</p>';
}

/**
 * A horizontal bar for a table cell.
 *
 * @param float  $share 0-100.
 * @param string $tone  ''|teal|green|red|amber.
 * @return string
 */
function mankai_portal_report_pdf_bar( $share, $tone = '' ) {
	$share = max( 0.0, min( 100.0, (float) $share ) );
	return '<div class="rp-track"><div class="rp-fill' . ( '' !== $tone ? ' rp-fill--' . esc_attr( $tone ) : '' ) . '" style="width: ' . esc_attr( (string) round( $share, 1 ) ) . '%"></div></div>';
}

/**
 * A table. Cells are escaped here; a cell given as array( 'html' => ... ) is
 * markup made by these helpers (the bars).
 *
 * @param array<int,string>       $heads   Column headings.
 * @param array<int,array<mixed>> $rows    Rows.
 * @param array<int,string>       $classes Column classes (num|bar|muted|'').
 * @param array<int,mixed>|null   $total   A last, bold row.
 * @param bool                    $dense   Tighter rows, for long lists at the back.
 * @return string
 */
function mankai_portal_report_pdf_table( array $heads, array $rows, array $classes = array(), $total = null, $dense = false ) {
	$html = '<table class="rp-table' . ( $dense ? ' rp-table--dense' : '' ) . '"><thead><tr>';
	foreach ( $heads as $i => $head ) {
		$html .= '<th class="' . esc_attr( $classes[ $i ] ?? '' ) . '">' . esc_html( $head ) . '</th>';
	}
	$html .= '</tr></thead><tbody>';
	if ( is_array( $total ) ) {
		$rows[] = array_merge( array( '__total' ), $total );
	}
	foreach ( $rows as $row ) {
		$row    = array_values( $row );
		$is_sum = isset( $row[0] ) && '__total' === $row[0];
		if ( $is_sum ) {
			array_shift( $row );
		}
		$html .= '<tr' . ( $is_sum ? ' class="rp-total"' : '' ) . '>';
		foreach ( $row as $i => $cell ) {
			$html .= '<td class="' . esc_attr( $classes[ $i ] ?? '' ) . '">' . ( is_array( $cell ) ? (string) $cell['html'] : esc_html( (string) $cell ) ) . '</td>';
		}
		$html .= '</tr>';
	}
	return $html . '</tbody></table>';
}

/**
 * A column chart: one or two bars per column, the amount over each bar when
 * there is room, the label under it.
 *
 * @param array<int,array{label:string,bars:array<int,array{value:float,tone:string,text?:string}>}> $cols   Columns.
 * @param array<string,string>                                                                       $legend Tone => label ('' for none).
 * @return string
 */
function mankai_portal_report_pdf_chart( array $cols, array $legend = array() ) {
	$max = 0.0;
	foreach ( $cols as $col ) {
		foreach ( $col['bars'] as $bar ) {
			$max = max( $max, (float) $bar['value'] );
		}
	}
	$max   = max( $max, 0.01 );
	$many  = count( $cols ) > 14;
	$width = $many ? 9 : ( count( $cols ) > 8 ? 16 : 22 );
	$html  = '<table class="rp-chart"><tr>';
	foreach ( $cols as $col ) {
		// Each column is a small table: Dompdf lays out bottom-aligned cells reliably.
		$html .= '<td class="rp-chart__col"><table class="rp-bars"><tr>';
		foreach ( $col['bars'] as $bar ) {
			$height = (float) $bar['value'] > 0 ? max( 2, (int) round( 120 * (float) $bar['value'] / $max ) ) : 0;
			$text   = (string) ( $bar['text'] ?? '' );
			$html  .= '<td class="rp-bars__cell">';
			if ( ! $many && '' !== $text ) {
				$html .= '<span class="rp-chart__amt">' . esc_html( $text ) . '</span>';
			}
			// An empty step keeps its width but draws nothing.
			$class = $height > 0 ? 'rp-col' . ( '' !== (string) $bar['tone'] ? ' rp-col--' . (string) $bar['tone'] : '' ) : 'rp-gap';
			$html .= '<div class="' . esc_attr( $class ) . '" style="width: ' . esc_attr( (string) $width ) . 'px; height: ' . esc_attr( (string) max( 1, $height ) ) . 'px"></div></td>';
		}
		$html .= '</tr></table></td>';
	}
	$html .= '</tr><tr class="rp-chart__base">';
	foreach ( $cols as $col ) {
		$html .= '<td>' . esc_html( (string) $col['label'] ) . '</td>';
	}
	$html .= '</tr></table>';
	if ( $legend ) {
		$html .= '<p class="rp-legend">';
		foreach ( $legend as $tone => $label ) {
			$html .= '<i class="rp-legend__key' . ( '' !== (string) $tone ? ' rp-legend__key--' . esc_attr( (string) $tone ) : '' ) . '"></i>' . esc_html( $label );
		}
		$html .= '</p>';
	}
	return $html;
}

/**
 * The whole document around a cover and its sections.
 *
 * @param array<string,mixed> $brand     From mankai_portal_report_pdf_brand().
 * @param string              $title     Document title.
 * @param string              $body_html Cover and sections.
 * @param string              $foot      Last line (where the numbers come from).
 * @return string
 */
function mankai_portal_report_pdf_document( array $brand, $title, $body_html, $foot = '' ) {
	$lang = (string) get_bloginfo( 'language' );
	// rules-allow: inline-style Dompdf needs the report's CSS inside the document; the CSS itself lives in assets/css/report-pdf.css
	$style = '<style>' . mankai_portal_report_pdf_css( $brand ) . '</style>';
	return '<!DOCTYPE html><html lang="' . esc_attr( '' !== $lang ? $lang : 'en' ) . '"><head><meta charset="UTF-8"><title>' . esc_html( $title ) . '</title>' . $style . '</head><body>'
		. $body_html
		. ( '' !== $foot ? '<p class="rp-note">' . esc_html( $foot ) . '</p>' : '' )
		. '</body></html>';
}

/**
 * Render a document to PDF bytes, with the studio and page numbers at the foot
 * of every page. '' when Dompdf isn't available.
 *
 * @param string $html      From mankai_portal_report_pdf_document().
 * @param string $foot_left Left side of the page foot (studio · report).
 * @return string
 */
function mankai_portal_report_pdf_render( $html, $foot_left ) {
	if ( ! class_exists( 'Dompdf\\Dompdf' ) && defined( 'MANKAI_PORTAL_DIR' ) && is_readable( trailingslashit( MANKAI_PORTAL_DIR ) . 'vendor/autoload.php' ) ) {
		require_once trailingslashit( MANKAI_PORTAL_DIR ) . 'vendor/autoload.php';
	}
	if ( ! class_exists( 'Dompdf\\Dompdf' ) || ! defined( 'MANKAI_PORTAL_DIR' ) ) {
		return '';
	}
	require_once trailingslashit( MANKAI_PORTAL_DIR ) . 'src/features/private-media/pdf-security.php';
	try {
		$dompdf = new \Dompdf\Dompdf( function_exists( 'mankai_pdf_safe_dompdf_options' ) ? mankai_pdf_safe_dompdf_options() : array() );
		$html = mankai_pdf_prepare_html( $html );
		mankai_pdf_register_fonts( $dompdf );
		$dompdf->loadHtml( $html );
		$dompdf->render();
		$canvas = $dompdf->getCanvas();
		$font   = $dompdf->getFontMetrics()->getFont( mankai_pdf_canvas_font_name( 'Helvetica', false ) );
		$grey   = array( 0.58, 0.64, 0.72 );
		$canvas->page_text( 42, $canvas->get_height() - 34, (string) $foot_left, $font, 7.5, $grey );
		/* translators: 1: page number placeholder, 2: page count placeholder (keep both as they are) */
		$canvas->page_text( $canvas->get_width() - 92, $canvas->get_height() - 34, sprintf( __( 'Page %1$s of %2$s', 'mankai-crm' ), '{PAGE_NUM}', '{PAGE_COUNT}' ), $font, 7.5, $grey );
		return (string) $dompdf->output();
	} catch ( Throwable $e ) {
		mankai_log( 'Mankai report PDF error: ' . $e->getMessage() );
		return '';
	}
}

/**
 * Send PDF bytes as a download and stop.
 *
 * @param string $bytes    PDF.
 * @param string $filename File name without extension (a-z, 0-9 and dashes).
 * @return void
 */
function mankai_portal_report_pdf_send( $bytes, $filename ) {
	$filename = (string) preg_replace( '/[^a-z0-9-]+/i', '-', (string) $filename );
	nocache_headers();
	header( 'Content-Type: application/pdf' );
	header( 'Content-Disposition: attachment; filename="' . $filename . '.pdf"' );
	header( 'Content-Length: ' . strlen( (string) $bytes ) );
	echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF payload.
	exit;
}

/**
 * A CSV cell a spreadsheet won't run as a formula.
 *
 * @param mixed $value Cell value.
 * @return string|int|float
 */
function mankai_portal_report_csv_cell( $value ) {
	if ( is_int( $value ) || is_float( $value ) ) {
		return $value;
	}
	$value = (string) $value;
	return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
}

/**
 * Send rows as a CSV download (UTF-8 with a byte-order mark, so Excel reads
 * names with accents right) and stop.
 *
 * @param array<int,array<int,mixed>> $rows     Rows; an empty row is a blank line.
 * @param string                      $filename File name without extension (a-z, 0-9 and dashes).
 * @return void
 */
function mankai_portal_report_csv_send( array $rows, $filename ) {
	$filename = (string) preg_replace( '/[^a-z0-9-]+/i', '-', (string) $filename );
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $filename . '.csv"' );
	$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the download.
	if ( false === $out ) {
		exit;
	}
	fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- streaming the download.
	foreach ( $rows as $row ) {
		fputcsv( $out, array_map( 'mankai_portal_report_csv_cell', (array) $row ), ',', '"', '\\' );
	}
	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming the download.
	exit;
}
