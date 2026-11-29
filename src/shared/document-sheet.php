<?php
/**
 * The document sheet: the blocks every client document the studio sends as a
 * PDF is built from (the invoice, src/features/invoices/sheet-html.php, and
 * the quote, src/features/quotes/sheet-html.php).
 *
 * A document is one complete HTML page, the same for its PDF (dompdf), its
 * staff view and its editor's live preview (an 816px iframe). Tables for
 * layout, no flex/grid, no CSS custom properties, so dompdf and a browser lay
 * it out the same way. The CSS is assets/css/document-sheet.css plus the
 * document's own file, read into the page's style element because dompdf
 * fetches nothing.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sheet's stylesheet without its comments, read once per request: the
 * shared document-sheet.css, then a document's own file. It ships inside every
 * PDF and every srcdoc.
 *
 * @param string $extra Plugin-relative path of the document's own CSS ('' for none).
 * @return string
 */
function mankai_portal_doc_sheet_css( $extra = '' ) {
	static $cache = array();
	$key          = (string) $extra;
	if ( ! isset( $cache[ $key ] ) ) {
		$root = dirname( __DIR__, 2 );
		$raw  = '';
		foreach ( array_filter( array( 'assets/css/document-sheet.css', $key ) ) as $rel ) {
			$path = $root . '/' . $rel;
			$raw .= is_readable( $path ) ? (string) file_get_contents( $path ) . "\n" : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		}
		$raw = (string) preg_replace( '#/\*.*?\*/#s', '', $raw );
		$raw = trim( (string) preg_replace( '/\n\s*\n+/', "\n", $raw ) );
		// It is printed inside a style element, so no markup in it may close that early.
		$cache[ $key ] = str_replace( '<', '', $raw );
	}
	return $cache[ $key ];
}

/**
 * A whole sheet document around its footer and its card.
 *
 * The markup is the same in every context. On 'screen' the card is a rounded,
 * bordered sheet with the page margin as its padding; in the PDF the page is
 * the card (dompdf takes the margin from @page). 'embed' is 'screen' without
 * the card's own outline: the client's document page (src/portal/sheet-page.php)
 * draws one round the sheet and its panel together. The card is a div, not
 * the body: a browser paints a body's background over the whole frame, square
 * corners and all. The footer comes first in the body, outside the card:
 * dompdf repeats a fixed element on every page only there.
 *
 * @param string $title   The page title.
 * @param string $context 'pdf', 'screen' or 'embed'.
 * @param string $footer  mankai_portal_doc_sheet_footer_html().
 * @param string $card    The document's blocks.
 * @param string $css     Extra stylesheet (plugin-relative) for this document's own blocks.
 * @return string
 */
function mankai_portal_doc_sheet_document( $title, $context, $footer, $card, $css = '' ) {
	$classes = 'cp-doc-sheet cp-doc-sheet--pdf';
	if ( in_array( $context, array( 'screen', 'embed' ), true ) ) {
		$classes = 'cp-doc-sheet cp-doc-sheet--screen' . ( 'embed' === $context ? ' cp-doc-sheet--embed' : '' );
	}
	$lang = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'language' ) : '';

	$sheet_css = mankai_portal_doc_sheet_css( $css );
	if ( 'pdf' === $context ) {
		// A language Helvetica and DejaVu can't draw (Chinese, Japanese, Korean) gets its own font first.
		require_once __DIR__ . '/pdf-fonts.php';
		$sheet_css = mankai_pdf_css_with_font( $sheet_css );
	}

	// rules-allow: inline-style dompdf needs the sheet's CSS inside the document; the CSS itself lives in assets/css/document-sheet.css
	$style = '<style>' . $sheet_css . '</style>';

	return '<!DOCTYPE html>' . "\n"
		. '<html lang="' . esc_attr( '' !== $lang ? $lang : 'en' ) . '"><head><meta charset="UTF-8">'
		. '<title>' . esc_html( $title ) . '</title>' . $style . '</head>'
		. '<body class="' . esc_attr( $classes ) . '">'
		. $footer
		. '<div class="cp-doc-sheet__card">' . $card . '</div></body></html>';
}

/**
 * Money on the sheet, as plain text; a negative amount with a real minus sign.
 *
 * @param float  $amount   Amount.
 * @param string $currency ISO code.
 * @return string
 */
function mankai_portal_doc_sheet_money( $amount, $currency ) {
	$amount = (float) $amount;
	$abs    = abs( $amount );
	if ( function_exists( 'mankai_portal_format_money' ) ) {
		$text = trim( html_entity_decode( wp_strip_all_tags( (string) mankai_portal_format_money( $abs, (string) $currency ) ), ENT_QUOTES, 'UTF-8' ) );
	} else {
		$text = number_format( $abs, 2 );
	}
	return $amount < 0 ? "\u{2212}" . $text : $text;
}

/**
 * A quantity without trailing zeros (1, 2.5).
 *
 * @param float $qty Quantity.
 * @return string
 */
function mankai_portal_doc_sheet_format_qty( $qty ) {
	return rtrim( rtrim( number_format( (float) $qty, 4, '.', '' ), '0' ), '.' );
}

/**
 * A percentage without trailing zeros (8.25%).
 *
 * @param float $pct Percent.
 * @return string
 */
function mankai_portal_doc_sheet_format_percent( $pct ) {
	return rtrim( rtrim( number_format( (float) $pct, 3, '.', '' ), '0' ), '.' ) . '%';
}

/**
 * Relative luminance of a colour (WCAG).
 *
 * @param string $hex #rgb or #rrggbb.
 * @return float 0 (black) to 1 (white).
 */
function mankai_portal_doc_sheet_luminance( $hex ) {
	$hex = ltrim( (string) $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	$lum = 0.0;
	foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
		$c    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
		$lum += $weight * ( $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ) );
	}
	return $lum;
}

/**
 * The class for text on the accent fill: black or white, whichever contrasts more (WCAG).
 *
 * @param string $hex #rgb or #rrggbb.
 * @return string
 */
function mankai_portal_doc_sheet_on_accent_class( $hex ) {
	$lum      = mankai_portal_doc_sheet_luminance( $hex );
	$on_black = ( $lum + 0.05 ) / 0.05;
	$on_white = 1.05 / ( $lum + 0.05 );
	return $on_black > $on_white ? 'cp-doc-sheet__on-accent--dark' : 'cp-doc-sheet__on-accent--light';
}

/**
 * The accent as a text colour on the white sheet: the accent itself when it
 * reads there (3:1, the WCAG bar for large bold text, which is all it colours),
 * otherwise the sheet's ink, so a pale brand colour never fades the amount due.
 *
 * @param string $hex #rgb or #rrggbb.
 * @return string
 */
function mankai_portal_doc_sheet_accent_ink( $hex ) {
	$on_white = 1.05 / ( mankai_portal_doc_sheet_luminance( $hex ) + 0.05 );
	return $on_white >= 3.0 ? (string) $hex : '#111827';
}

/**
 * An element's classes, plus cp-doc-sheet__fallback-font when its text has a
 * character the PDF's Helvetica lacks.
 *
 * Helvetica is a core PDF font with the Windows-1252 characters only; dompdf
 * draws any other one (₹, ₩, Ł, Cyrillic) from DejaVu Sans, next in the font
 * stack. dompdf sizes a line box from its fonts' ascender and descender, and
 * DejaVu's span 1.26 times Helvetica's, so that line's text would sit lower
 * than the cell beside it. The class gives it the line height that puts the
 * baseline back (document-sheet.css).
 *
 * @param string $classes Classes the element always has.
 * @param string $text    The element's text.
 * @return string
 */
function mankai_portal_doc_sheet_classes( $classes, $text ) {
	// Set in one CJK font throughout, there is no mixed line to put back on its baseline.
	require_once __DIR__ . '/pdf-fonts.php';
	if ( mankai_pdf_cjk_in_use() ) {
		return $classes;
	}
	return mankai_portal_doc_sheet_needs_fallback_font( $text ) ? $classes . ' cp-doc-sheet__fallback-font' : $classes;
}

/**
 * Whether text has a character the PDF's Helvetica (a core font: Windows-1252 only) lacks.
 *
 * @param string $text Text.
 * @return bool
 */
function mankai_portal_doc_sheet_needs_fallback_font( $text ) {
	// Latin-1 and the Windows-1252 extras dompdf maps for its core fonts (CPDF::font_supports_char()).
	$core = '\s\x{20}-\x{7E}\x{A0}-\x{FF}\x{152}\x{153}\x{160}\x{161}\x{178}\x{17D}\x{17E}\x{192}\x{2C6}\x{2DC}'
		. '\x{2013}\x{2014}\x{2018}-\x{201A}\x{201C}-\x{201E}\x{2020}-\x{2022}\x{2026}\x{2030}\x{2039}\x{203A}\x{20AC}\x{2122}';
	return (bool) preg_match( '/[^' . $core . ']/u', (string) $text );
}

/**
 * One element with its text, escaped, and the fallback-font class when the text needs it.
 *
 * @param string $tag     div, span or td.
 * @param string $classes Classes.
 * @param string $text    Plain text.
 * @param string $attrs   Extra attributes, already escaped (e.g. a style).
 * @return string
 */
function mankai_portal_doc_sheet_text( $tag, $classes, $text, $attrs = '' ) {
	return '<' . $tag . ' class="' . esc_attr( mankai_portal_doc_sheet_classes( $classes, $text ) ) . '"' . $attrs . '>'
		. esc_html( $text ) . '</' . $tag . '>';
}

/**
 * The status pill: a solid fill with black or white text. With no modifier it
 * wears the accent (an open invoice, a sent quote).
 *
 * @param string $label    Label.
 * @param string $modifier Chip modifier (document-sheet.css), '' for the accent.
 * @param string $accent   #hex accent.
 * @return string
 */
function mankai_portal_doc_sheet_chip_html( $label, $modifier, $accent ) {
	if ( '' === (string) $modifier ) {
		return '<span class="cp-doc-sheet__chip ' . esc_attr( mankai_portal_doc_sheet_on_accent_class( $accent ) ) . '" style="background-color:' . esc_attr( $accent ) . '">' . esc_html( $label ) . '</span>';
	}
	return '<span class="cp-doc-sheet__chip cp-doc-sheet__chip--' . esc_attr( $modifier ) . '">' . esc_html( $label ) . '</span>';
}

/**
 * Header row: the studio logo (or its name) left, the status pill right, over a hairline.
 *
 * @param array<string,string> $issuer name, logo_url.
 * @param string               $chip   mankai_portal_doc_sheet_chip_html().
 * @return string
 */
function mankai_portal_doc_sheet_head_html( array $issuer, $chip ) {
	$name = (string) ( $issuer['name'] ?? '' );
	$logo = (string) ( $issuer['logo_url'] ?? '' );

	$brand = '' !== $logo
		? '<img class="cp-doc-sheet__logo" src="' . esc_url( $logo ) . '" alt="' . esc_attr( $name ) . '">'
		: mankai_portal_doc_sheet_text( 'div', 'cp-doc-sheet__brand-name', $name );

	return '<table class="cp-doc-sheet__grid cp-doc-sheet__head"><tr>'
		. '<td class="cp-doc-sheet__brand">' . $brand . '</td>'
		. '<td class="cp-doc-sheet__status">' . $chip . '</td>'
		. '</tr></table>';
}

/**
 * "{Document} from {studio}" with its reference under it; on the right the
 * facts (dates, and what the document asks for, set larger).
 *
 * @param string                                      $from  "Invoice from Golden Light".
 * @param string                                      $ref   Number and title ('' for none).
 * @param array<int,array{0:string,1:string,2?:bool}> $facts Label, value, and whether it is the amount.
 * @return string
 */
function mankai_portal_doc_sheet_intro_html( $from, $ref, array $facts ) {
	$lines = '';
	foreach ( $facts as $fact ) {
		if ( '' === (string) $fact[1] ) {
			continue;
		}
		$extra  = ! empty( $fact[2] ) ? ' cp-doc-sheet__fact--amount' : '';
		$lines .= '<div class="cp-doc-sheet__fact' . esc_attr( $extra ) . '">' . mankai_portal_doc_sheet_text( 'span', 'cp-doc-sheet__fact-label', (string) $fact[0] )
			. ' ' . mankai_portal_doc_sheet_text( 'span', 'cp-doc-sheet__fact-value', (string) $fact[1] ) . '</div>';
	}

	return '<table class="cp-doc-sheet__grid cp-doc-sheet__intro"><tr>'
		. '<td class="cp-doc-sheet__intro-main">' . mankai_portal_doc_sheet_text( 'div', 'cp-doc-sheet__from', $from )
		. ( '' !== (string) $ref ? mankai_portal_doc_sheet_text( 'div', 'cp-doc-sheet__ref', $ref ) : '' ) . '</td>'
		. '<td class="cp-doc-sheet__intro-facts">' . $lines . '</td>'
		. '</tr></table>';
}

/**
 * Two parties side by side ("Bill from:" / "Bill to:"), each a grey label over
 * the name and its lines (mankai_portal_doc_sheet_party_lines()). The studio's
 * party bills under its legal name when it has one.
 *
 * @param array<int,array{0:string,1:array<string,mixed>}> $parties Label and {name, email}, the issuer also its legal details.
 * @return string
 */
function mankai_portal_doc_sheet_parties_html( array $parties ) {
	$blocks = '';
	foreach ( $parties as $pair ) {
		$party = (array) $pair[1];
		$lines = '';
		foreach ( mankai_portal_doc_sheet_party_lines( $party ) as $line ) {
			$lines .= mankai_portal_doc_sheet_text( 'div', 'cp-doc-sheet__party-line', $line );
		}
		$blocks .= '<td class="cp-doc-sheet__party">' . mankai_portal_doc_sheet_text( 'div', 'cp-doc-sheet__label', (string) $pair[0] )
			. mankai_portal_doc_sheet_text( 'div', 'cp-doc-sheet__party-name', mankai_portal_doc_sheet_legal_name( $party ) ) . $lines . '</td>';
	}
	return '<table class="cp-doc-sheet__grid cp-doc-sheet__parties"><tr>' . $blocks . '</tr></table>';
}

/**
 * A party's lines under its name, each only when set: the address lines, the
 * phone, the email, then the tax ID. A party with only an email gets just that.
 *
 * @param array<string,mixed> $party {name, email}, the issuer also address_lines, phone, tax_line.
 * @return array<int,string>
 */
function mankai_portal_doc_sheet_party_lines( array $party ) {
	$lines = array_merge(
		(array) ( $party['address_lines'] ?? array() ),
		array( (string) ( $party['phone'] ?? '' ), (string) ( $party['email'] ?? '' ), (string) ( $party['tax_line'] ?? '' ) )
	);
	return array_values( array_filter( array_map( 'strval', $lines ), 'strlen' ) );
}

/**
 * The name a party is printed under: its legal name when it has one, else its name.
 *
 * @param array<string,mixed> $party The issuer (mankai_portal_invoice_document_get_issuer()) or the client.
 * @return string
 */
function mankai_portal_doc_sheet_legal_name( array $party ) {
	$legal = (string) ( $party['legal_name'] ?? '' );
	return '' !== $legal ? $legal : (string) ( $party['name'] ?? '' );
}

/**
 * One row of the items table.
 *
 * @param array<string,mixed> $line     label, note, qty, unit_price, amount.
 * @param string              $currency ISO code.
 * @param string              $tag      Extra text after the label (e.g. "Add-on"), '' for none.
 * @return string
 */
function mankai_portal_doc_sheet_item_row( array $line, $currency, $tag = '' ) {
	$note = trim( (string) ( $line['note'] ?? '' ) );
	$qty  = (float) ( $line['qty'] ?? 1 );
	// "2 × $50.00": shown only on a phone-width screen, where the Qty and Rate columns fold away (document-sheet.css).
	$each = 1.0 !== $qty ? mankai_portal_doc_sheet_format_qty( $qty ) . ' × ' . mankai_portal_doc_sheet_money( $line['unit_price'] ?? 0, $currency ) : '';
	return '<tr class="cp-doc-sheet__row">'
		. '<td class="cp-doc-sheet__cell cp-doc-sheet__cell--desc">' . mankai_portal_doc_sheet_text( 'div', 'cp-doc-sheet__item', (string) ( $line['label'] ?? '' ) )
		. ( '' !== $tag ? mankai_portal_doc_sheet_text( 'div', 'cp-doc-sheet__note', $tag ) : '' )
		. ( '' !== $note ? '<div class="cp-doc-sheet__note">' . nl2br( esc_html( $note ) ) . '</div>' : '' )
		. ( '' !== $each ? mankai_portal_doc_sheet_text( 'div', 'cp-doc-sheet__note cp-doc-sheet__each', $each ) : '' ) . '</td>'
		. '<td class="cp-doc-sheet__cell cp-doc-sheet__cell--qty">' . esc_html( mankai_portal_doc_sheet_format_qty( $qty ) ) . '</td>'
		. mankai_portal_doc_sheet_text( 'td', 'cp-doc-sheet__cell cp-doc-sheet__cell--rate', mankai_portal_doc_sheet_money( $line['unit_price'] ?? 0, $currency ) )
		. mankai_portal_doc_sheet_text( 'td', 'cp-doc-sheet__cell cp-doc-sheet__cell--amount', mankai_portal_doc_sheet_money( $line['amount'] ?? 0, $currency ) )
		. '</tr>';
}

/**
 * An items table: description (note under it), qty, rate, amount. Its header
 * repeats on every PDF page.
 *
 * @param string $rows       mankai_portal_doc_sheet_item_row() rows ('' for none).
 * @param string $empty_text Text for a table with no rows.
 * @param string $heading    The description column's heading.
 * @param string $extra      Extra class on the table.
 * @return string
 */
function mankai_portal_doc_sheet_items_html( $rows, $empty_text, $heading = '', $extra = '' ) {
	if ( '' === $rows ) {
		$rows = '<tr><td class="cp-doc-sheet__cell cp-doc-sheet__cell--empty" colspan="4">' . esc_html( $empty_text ) . '</td></tr>';
	}
	$heading = '' !== $heading ? $heading : __( 'Description', 'mankai-crm' );

	return '<table class="cp-doc-sheet__grid cp-doc-sheet__table cp-doc-sheet__items' . esc_attr( '' !== $extra ? ' ' . $extra : '' ) . '"><thead><tr>'
		. '<th class="cp-doc-sheet__th cp-doc-sheet__th--desc">' . esc_html( $heading ) . '</th>'
		. '<th class="cp-doc-sheet__th cp-doc-sheet__th--qty">' . esc_html__( 'Qty', 'mankai-crm' ) . '</th>'
		. '<th class="cp-doc-sheet__th cp-doc-sheet__th--rate">' . esc_html_x( 'Rate', 'price per unit on a document line', 'mankai-crm' ) . '</th>'
		. '<th class="cp-doc-sheet__th cp-doc-sheet__th--amount">' . esc_html__( 'Amount', 'mankai-crm' ) . '</th>'
		. '</tr></thead><tbody>' . $rows . '</tbody></table>';
}

/**
 * Terms (a label over text) on the left, the totals block on the right; kept on one page.
 *
 * @param string $terms_label "Payment terms:" ('' for no terms).
 * @param string $terms_text  The terms.
 * @param string $totals      mankai_portal_doc_sheet_totals_html().
 * @return string
 */
function mankai_portal_doc_sheet_summary_html( $terms_label, $terms_text, $totals ) {
	$terms = '' !== (string) $terms_text
		? mankai_portal_doc_sheet_text( 'div', 'cp-doc-sheet__label', $terms_label ) . mankai_portal_doc_sheet_text( 'div', 'cp-doc-sheet__terms-text', (string) $terms_text )
		: '';

	return '<table class="cp-doc-sheet__grid cp-doc-sheet__summary"><tr>'
		. '<td class="cp-doc-sheet__terms">' . $terms . '</td>'
		. '<td class="cp-doc-sheet__totals-cell">' . $totals . '</td>'
		. '</tr></table>';
}

/**
 * The totals block around its rows.
 *
 * @param string $rows mankai_portal_doc_sheet_total_row() rows.
 * @return string
 */
function mankai_portal_doc_sheet_totals_html( $rows ) {
	return '<table class="cp-doc-sheet__grid cp-doc-sheet__totals">' . $rows . '</table>';
}

/**
 * One label/amount row of the totals block.
 *
 * @param string $label  Label.
 * @param string $amount Formatted amount.
 * @param string $extra  Extra class for both cells.
 * @return string
 */
function mankai_portal_doc_sheet_total_row( $label, $amount, $extra = '' ) {
	$extra = '' !== $extra ? ' ' . $extra : '';
	return '<tr>' . mankai_portal_doc_sheet_text( 'td', 'cp-doc-sheet__t-label' . $extra, $label )
		. mankai_portal_doc_sheet_text( 'td', 'cp-doc-sheet__t-amount' . $extra, $amount ) . '</tr>';
}

/**
 * The totals block's last row: the amount the document asks for, in the
 * accent ("Balance due", "Due to book").
 *
 * @param string $label  Label.
 * @param string $amount Formatted amount.
 * @param string $accent #hex accent.
 * @return string
 */
function mankai_portal_doc_sheet_due_row( $label, $amount, $accent ) {
	$paint = ' style="color:' . esc_attr( mankai_portal_doc_sheet_accent_ink( $accent ) ) . '"';
	return '<tr>' . mankai_portal_doc_sheet_text( 'td', 'cp-doc-sheet__t-balance', $label )
		. mankai_portal_doc_sheet_text( 'td', 'cp-doc-sheet__t-balance cp-doc-sheet__t-balance--amount', $amount, $paint ) . '</tr>';
}

/**
 * Footer: thanks, the studio name and the document's own year. It sits at the
 * foot of every PDF page and of the sheet on screen (document-sheet.css).
 *
 * @param string $name  Studio name.
 * @param string $year  The document's year.
 * @param string $thanks The left-hand line.
 * @return string
 */
function mankai_portal_doc_sheet_footer_html( $name, $year, $thanks = '' ) {
	$line   = implode( ' · ', array_filter( array( (string) $name, (string) $year ), 'strlen' ) );
	$thanks = '' !== $thanks ? $thanks : __( 'Thank you for your business', 'mankai-crm' );
	return '<div class="cp-doc-sheet__footer"><table class="cp-doc-sheet__grid"><tr>'
		. mankai_portal_doc_sheet_text( 'td', 'cp-doc-sheet__thanks', $thanks )
		. mankai_portal_doc_sheet_text( 'td', 'cp-doc-sheet__colophon', $line )
		. '</tr></table></div>';
}

/**
 * Draws "Page 1 of 3" centred in the footer of every page, when the PDF has more than one.
 *
 * The sheet's footer (document-sheet.css: @page bottom margin 88px, footer
 * fixed at bottom -52px, 12px text) puts its text's baseline 29.75pt above
 * the paper's edge. This sits on that baseline in the footer's size and grey,
 * between the thanks and the studio line. dompdf's CSS can't count pages, so
 * it is drawn on the canvas after render().
 *
 * @param \Dompdf\Dompdf $dompdf A rendered sheet.
 * @return void
 */
function mankai_portal_doc_sheet_pdf_page_numbers( $dompdf ) {
	$canvas = $dompdf->getCanvas();
	$pages  = (int) $canvas->get_page_count();
	if ( $pages < 2 ) {
		return;
	}

	/* translators: 1: page number, 2: number of pages */
	$label   = sprintf( __( 'Page %1$s of %2$s', 'mankai-crm' ), '{PAGE_NUM}', '{PAGE_COUNT}' );
	$metrics = $dompdf->getFontMetrics();
	// Helvetica, as the footer; DejaVu Sans when a translation needs a glyph Helvetica lacks.
	require_once __DIR__ . '/pdf-fonts.php';
	$font = $metrics->getFont( mankai_pdf_canvas_font_name( 'Helvetica', mankai_portal_doc_sheet_needs_fallback_font( $label ) ) );
	$size = 9.0; // Points: the footer's 12px.

	$width = $metrics->getTextWidth( str_replace( array( '{PAGE_NUM}', '{PAGE_COUNT}' ), (string) $pages, $label ), $font, $size );
	$x     = ( (float) $canvas->get_width() - $width ) / 2;
	$y     = (float) $canvas->get_height() - 29.75 - $metrics->getFontBaseline( $font, $size );
	$canvas->page_text( $x, $y, $label, $font, $size, array( 107 / 255, 114 / 255, 128 / 255 ) ); // #6b7280, the footer's grey.
}
