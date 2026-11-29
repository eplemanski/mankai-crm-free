<?php
/**
 * The pieces of the branded email shell: the style tokens, the footer and opt-out link, the responsive
 * style block and the four parts of the HTML card.
 *
 * Each helper is one part of mankai_portal_email_build_html() (mankai-crm-email-events.php), which joins
 * them in this order. The card parts return markup strings, so the body region can read the line ending the
 * card text was written with from the card built so far, as it always did.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The palette id and the style tokens a send resolves from the global email settings.
 *
 * @param array<string, mixed> $global Global email branding config.
 * @return array{palette_id: string, tokens: array<string, mixed>}
 */
function mankai_portal_email_html_style_tokens( array $global ) {
	// Resolve branding + style tokens (classic is byte-identical to the ESS `card` baseline).
	$resolved   = function_exists( 'mankai_portal_email_resolve_style' )
		? mankai_portal_email_resolve_style( $global )
		: array();
	$palette_id = (string) ( $resolved['palette_id'] ?? 'classic' );
	$tokens     = isset( $resolved['tokens'] ) && is_array( $resolved['tokens'] ) ? $resolved['tokens'] : array();
	if ( array() === $tokens ) {
		$requested = isset( $global['palette'] ) ? (string) $global['palette'] : '';
		if ( '' === $requested ) {
			$requested = function_exists( 'mankai_portal_email_active_palette_id' ) ? mankai_portal_email_active_palette_id() : 'classic';
		}
		$palette_id = function_exists( 'sanitize_key' ) ? sanitize_key( $requested ) : strtolower( $requested );
		$palettes   = function_exists( 'mankai_portal_email_palettes' ) ? mankai_portal_email_palettes() : array();
		if ( '' === $palette_id || ! isset( $palettes[ $palette_id ] ) ) {
			$palette_id = 'classic';
		}
		$palette = function_exists( 'mankai_portal_email_palette' ) ? mankai_portal_email_palette( $palette_id ) : array();
		$tokens  = function_exists( 'mankai_portal_email_style_tokens' ) ? mankai_portal_email_style_tokens( $palette, $global ) : array();
	}

	return array(
		'palette_id' => $palette_id,
		'tokens'     => $tokens,
	);
}

/**
 * The style tokens with the studio's layout theme laid over them.
 *
 * @param array<string, mixed> $tokens  The palette-resolved tokens.
 * @param array<string, mixed> $context Send context.
 * @return array<string, mixed> The tokens to render with.
 */
function mankai_portal_email_html_themed_tokens( array $tokens, array $context ) {
	// [ELB-D] THE THEME SEAM. The studio's layout theme, overlaid on the
	// palette-resolved tokens, above everything that reads them:
	//
	// shipped defaults -> the active palette -> the layout theme -> per-block props
	//
	// Overlaying here rather than inside the renderer is the whole point. The
	// card shell, the logo cell and the footer all read
	// $tokens through $tk() below, and the body region gets the same array
	// handed to it at the renderer seam — so one overlay themes the whole
	// email. A themed body inside an unthemed card is worse than not theming.
	//
	// Two guards, and the parity gate depends on both:
	// - no stored layout -> no overlay at all, so the shipped default still
	// renders byte-identical to docs/.../email-editor-v2/baseline/;
	// - the five wp_* account and security templates never read the studio
	// layout, so they never read its theme either.
	mankai_portal_email_events_ensure_layout_model();
	if ( mankai_portal_email_events_uses_studio_layout( $context )
		&& function_exists( 'mankai_portal_email_layout_is_stored' )
		&& function_exists( 'mankai_portal_email_layout_overlay_style_tokens' )
		&& mankai_portal_email_layout_is_stored() ) {
		$mankai_ee_stored_layout = mankai_portal_email_layout_get();
		$tokens                  = mankai_portal_email_layout_overlay_style_tokens(
			$tokens,
			isset( $mankai_ee_stored_layout['theme'] ) ? $mankai_ee_stored_layout['theme'] : null
		);
	}

	return $tokens;
}

/**
 * The inline style of the footer cell.
 *
 * @param callable $tk            Token reader.
 * @param string   $divider_style The divider token.
 * @param string   $footer_style  The footer token.
 * @return string CSS declarations.
 */
function mankai_portal_email_html_footer_cell_style( $tk, $divider_style, $footer_style ) {
	$footer_cell_style = '';
	if ( 'none' !== $divider_style ) {
		$footer_cell_style .= 'border-top:' . ( ( 'rule' === $divider_style ) ? '2px' : '1px' ) . ' solid ' . mankai_portal_email_css_value( $tk( 'surface.hairline' ) ) . ';';
	}
	if ( 'inset' === $footer_style ) {
		$footer_cell_style .= 'background:' . mankai_portal_email_css_value( $tk( 'surface.inset' ) ) . ';';
	}
	$footer_cell_style .= 'padding:' . mankai_portal_email_css_value( $tk( 'space.footer_pad' ) ) . ';text-align:center;';

	return $footer_cell_style;
}

/**
 * The footer line that pauses emails about a conversation, or nothing without a link.
 *
 * @param callable             $tk         Token reader.
 * @param array<string, mixed> $merge_data Resolved merge values.
 * @return string Markup, or an empty string.
 */
function mankai_portal_email_html_mute_link( $tk, array $merge_data ) {
	$conversation_mute_url  = esc_url_raw( (string) ( $merge_data['conversation_mute_url'] ?? '' ) );
	$conversation_mute_html = '';
	if ( '' !== $conversation_mute_url ) {
		$conversation_mute_label = function_exists( 'mankai_portal_email_conversation_opt_out_label' )
			? mankai_portal_email_conversation_opt_out_label()
			: __( 'Stop emails about this conversation. This pause lasts 30 days.', 'mankai-crm' );
		$conversation_mute_html  = "\n              <div style=\"font-size:" . mankai_portal_email_css_value( $tk( 'size.small' ) ) . 'px;color:' . mankai_portal_email_css_value( $tk( 'ink.muted' ) ) . ';margin:' . mankai_portal_email_css_value( $tk( 'space.fine_mt' ) ) . ' 0 0;text-align:center;"><a href="' . esc_url( $conversation_mute_url ) . '" style="color:' . mankai_portal_email_css_value( $tk( 'ink.muted' ) ) . ';">' . esc_html( $conversation_mute_label ) . '</a></div>';
	}

	return $conversation_mute_html;
}

/**
 * The responsive style block, printed in the head and again at the top of the body.
 *
 * @param callable $tk         Token reader.
 * @param string   $rows_style The rows token.
 * @return string CSS rules.
 */
function mankai_portal_email_html_responsive_css( $tk, $rows_style ) {
	// A4-12: this block used to live only in <head>. Clients that drop the head
	// (Gmail's web client with a non-Gmail address is the common one) then
	// rendered the card with the desktop padding on a phone. The same rules are
	// emitted again as the first node inside <body> below - clients that keep
	// only body styles pick them up there, clients that keep both apply
	// identical declarations, and a client that strips every <style> is no worse
	// off than before.
	$mankai_ee_responsive_css = '@media only screen and (max-width:' . mankai_portal_email_css_value( $tk( 'media.max_width' ) ) . "px){\n"
		. '  .ee-outer{padding:' . mankai_portal_email_css_value( $tk( 'space.mobile_outer' ) ) . " !important;}\n" // rules-allow: important email clients only let a media rule win over inline styles with it
		. '  .ee-card{border-radius:' . mankai_portal_email_css_value( $tk( 'radius.mobile_card' ) ) . "px !important;}\n" // rules-allow: important email clients only let a media rule win over inline styles with it
		. '  .ee-logo-cell{padding:' . mankai_portal_email_css_value( $tk( 'space.mobile_logo' ) ) . " !important;}\n" // rules-allow: important email clients only let a media rule win over inline styles with it
		. '  .ee-body-cell{padding:0 ' . mankai_portal_email_css_value( $tk( 'space.mobile_pad_x' ) ) . 'px ' . mankai_portal_email_css_value( $tk( 'space.mobile_pad_y' ) ) . "px !important;}\n" // rules-allow: important email clients only let a media rule win over inline styles with it
		. '  .ee-footer-cell{padding:' . mankai_portal_email_css_value( $tk( 'space.mobile_footer' ) ) . " !important;}\n" // rules-allow: important email clients only let a media rule win over inline styles with it
		. '  .ee-next-steps{padding:' . mankai_portal_email_css_value( $tk( 'space.mobile_next' ) ) . " !important;}\n" // rules-allow: important email clients only let a media rule win over inline styles with it
		. '  .ee-data-label,.ee-data-value{padding:' . mankai_portal_email_css_value( $tk( 'space.mobile_data' ) ) . " !important;}\n" // rules-allow: important email clients only let a media rule win over inline styles with it
		. "}\n";
	if ( 'bordered' === $rows_style ) {
		$mankai_ee_responsive_css .= "@media only screen and (max-width:480px){\n"
			. "  .ee-rows-bordered .ee-data-label,.ee-rows-bordered .ee-data-value{display:block !important;width:100% !important;box-sizing:border-box !important;}\n" // rules-allow: important email clients only let a media rule win over inline styles with it
			. "}\n";
	}

	return $mankai_ee_responsive_css;
}

/**
 * The head, the page table and the card's opening, as markup.
 *
 * Every dynamic piece is cleaned where it joins the string: the subject with esc_html(), the card width with
 * esc_attr(), every style value with mankai_portal_email_css_value() (a whitelist of the characters a style value
 * may hold, which keeps apostrophes in font names as they are written).
 *
 * @param string   $subject               The resolved subject, for the title.
 * @param string   $mankai_ee_responsive_css The responsive style block.
 * @param callable $tk                    Token reader.
 * @return string Markup.
 */
function mankai_portal_email_html_open( $subject, $mankai_ee_responsive_css, $tk ) {
	// The card markup is written as it is sent, so its indentation and line endings are part of the email.
	$css = static function ( $key ) use ( $tk ) {
		return mankai_portal_email_css_value( $tk( $key ) );
	};

	return '<!doctype html>
<html lang="' . esc_attr( mankai_i18n_language_tag( mankai_i18n_wanted_locale() ) ) . '">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width,initial-scale=1" />
<title>' . esc_html( $subject ) . '</title>
<style type="text/css">
' . $mankai_ee_responsive_css . '</style>
</head>
<body style="margin:0;padding:0;background-color:' . $css( 'surface.page' ) . ';font-family:' . $css( 'font.body_stack' ) . ';">
<style type="text/css">
' . $mankai_ee_responsive_css . '</style>
<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:' . $css( 'surface.page' ) . ';">
  <tr>
    <td class="ee-outer" align="center" style="padding:' . $css( 'space.outer_pad' ) . ';">
      <table width="' . esc_attr( $tk( 'width.card' ) ) . '" cellpadding="0" cellspacing="0" border="0" class="ee-card" style="max-width:' . $css( 'width.card' ) . 'px;width:100%;background:' . $css( 'surface.card' ) . ';border-radius:' . $css( 'radius.card' ) . 'px;overflow:hidden;box-shadow:' . $css( 'shadow.card' ) . ';">
';
}

/**
 * The card's logo cell, with its band or the rule under it, as markup. No header draws an accent bar above the
 * logo any more: the stripe header mode is the plain one, so the logo opens the card.
 *
 * @param callable $tk            Token reader.
 * @param string   $header_mode   The header token.
 * @param string   $accent        The accent colour.
 * @param string   $logo_align    left or center.
 * @param bool     $use_logo_img  Whether the logo image shows.
 * @param string   $logo_url      The logo address.
 * @param string   $business_name The business name.
 * @return string Markup.
 */
function mankai_portal_email_html_header_rows( $tk, $header_mode, $accent, $logo_align, $use_logo_img, $logo_url, $business_name ) {
	// The card markup is written as it is sent, so its indentation and line endings are part of the email.
	$css = static function ( $key ) use ( $tk ) {
		return mankai_portal_email_css_value( $tk( $key ) );
	};

	$cell_band = ( 'band' === $header_mode ) ? 'background-color:' . mankai_portal_email_css_value( $accent ) . ';' : '';
	$logo      = '              <span style="font-size:' . $css( 'size.wordmark' ) . 'px;font-weight:' . $css( 'weight.wordmark' ) . ';color:' . mankai_portal_email_css_value( 'band' === $header_mode ? $tk( 'accent.ink' ) : $tk( 'ink.strong' ) ) . ';letter-spacing:' . $css( 'tracking.wordmark' ) . ';">' . esc_html( $business_name ) . '</span>
            ';
	if ( $use_logo_img ) {
		$logo = '              <img src="' . esc_url( $logo_url ) . '" alt="' . esc_attr( $business_name ) . '" height="' . esc_attr( $tk( 'logo.max_h' ) ) . '" style="display:block;height:' . $css( 'logo.max_h' ) . 'px;width:auto;max-width:' . $css( 'width.logo_max' ) . 'px;background:transparent;" />
            ';
	}
	$rule = '';
	if ( 'rule' === $header_mode ) {
		$rule = '        <tr>
          <td style="border-top:1px solid ' . $css( 'surface.hairline' ) . ';font-size:0;line-height:0;height:1px;">&nbsp;</td>
        </tr>
';
	}

	return '
        <!-- Logo / Brand header -->
        <tr>
          <td class="ee-logo-cell" align="' . esc_attr( $logo_align ) . '" style="padding:' . $css( 'space.logo_pad' ) . ';' . $cell_band . '">
            ' . $logo . '          </td>
        </tr>
' . $rule . '
';
}

/**
 * The body region as markup: the layout renderer's output between the logo cell and the footer.
 *
 * @param string               $palette_id The palette id.
 * @param array<string, mixed> $event_cfg  Structured event config.
 * @param array<string, mixed> $merge_data Resolved merge values.
 * @param array<string, mixed> $tokens     The tokens the card was rendered with.
 * @param array<string, mixed> $context    Send context.
 * @param string               $card_so_far The card markup built so far, for its line ending.
 * @return string Markup.
 */
function mankai_portal_email_html_body_region( $palette_id, array $event_cfg, array $merge_data, array $tokens, array $context, $card_so_far ) {
	// [ELB-A] THE SEAM. The body region - everything that used to sit between the
	// logo cell and the footer cell - is now one call into the layout renderer.
	// Everything else in this assembler is untouched: the card shell, the logo
	// cell, the footer, the List-Unsubscribe footer line and the responsive
	// <style> block all stay exactly where they are. That is what keeps the
	// byte-parity gate meaningful.
	//
	// The five wp_* account and security templates never read the studio layout -
	// the renderer holds them to the shipped default (SCHEMA.md "Never touch").
	// Nobody drags the button out of a password reset.
	mankai_portal_email_events_ensure_layout_model();
	//
	// The card above is literal text in this file, so its line endings are
	// whatever the checkout wrote - git's autocrlf hands a Windows working tree
	// CRLF and a Linux one LF. The body has to agree with the card around it, so
	// the line ending is read straight off the card built so far rather than
	// guessed.
	$mankai_ee_layout_event_key             = isset( $context['event_key'] ) ? (string) $context['event_key'] : '';
	$mankai_ee_layout_context               = $context;
	$mankai_ee_layout_context['palette_id'] = $palette_id;
	$mankai_ee_layout_context['eol']        = ( false !== strpos( (string) $card_so_far, "\r\n" ) ) ? "\r\n" : "\n";
	return mankai_portal_email_layout_render_body( $mankai_ee_layout_event_key, $event_cfg, $merge_data, $tokens, $mankai_ee_layout_context );
}

/**
 * The footer cell, and the closing of the card, the page and the document, as markup.
 *
 * @param callable $tk                     Token reader.
 * @param string   $footer_cell_style      The footer cell's inline style.
 * @param string   $footer_text            The footer text.
 * @param string   $support_email          The support address.
 * @param string   $unsubscribe_url        The opt-out link, or an empty string.
 * @param string   $conversation_mute_html The mute link markup, or an empty string.
 * @param string   $business_name          The business name.
 * @return string Markup.
 */
function mankai_portal_email_html_footer_rows( $tk, $footer_cell_style, $footer_text, $support_email, $unsubscribe_url, $conversation_mute_html, $business_name ) {
	// The card markup is written as it is sent, so its indentation and line endings are part of the email.
	$css = static function ( $key ) use ( $tk ) {
		return mankai_portal_email_css_value( $tk( $key ) );
	};

	$text_line = '';
	if ( $footer_text ) {
		$text_line = '              <div style="font-size:' . $css( 'size.small' ) . 'px;color:' . $css( 'ink.meta' ) . ';margin:0 0 ' . $css( 'space.footer_text_mb' ) . ';text-align:center;">' . esc_html( $footer_text ) . '</div>
            ';
	}
	$support_line = '';
	if ( is_email( $support_email ) ) {
		$support_line = '              <div style="font-size:' . $css( 'size.small' ) . 'px;color:' . $css( 'ink.meta' ) . ';margin:0;text-align:center;"><a href="mailto:' . esc_attr( $support_email ) . '" style="color:' . $css( 'ink.meta' ) . ';">' . esc_html( $support_email ) . '</a></div>
            ';
	}
	$unsubscribe_line = '';
	if ( '' !== $unsubscribe_url ) {
		$unsubscribe_line = '              <div style="font-size:' . $css( 'size.fine' ) . 'px;color:' . $css( 'ink.muted' ) . ';margin:' . $css( 'space.fine_mt' ) . ' 0 0;text-align:center;"><a href="' . esc_url( $unsubscribe_url ) . '" style="color:' . $css( 'ink.muted' ) . ';">' . esc_html__( 'Unsubscribe from these reminders', 'mankai-crm' ) . '</a></div>
            ';
	}

	// $conversation_mute_html is the finished mute link from mankai_portal_email_html_mute_link(), cleaned there.
	return '
        <!-- Footer -->
        <tr>
          <td class="ee-footer-cell" align="center" style="' . esc_attr( $footer_cell_style ) . '">
            <center>
            <table width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" style="text-align:center;">
            ' . $text_line . '            ' . $support_line . '            ' . $unsubscribe_line . '            <div style="font-size:' . $css( 'size.fine' ) . 'px;color:' . $css( 'ink.copyright' ) . ';margin:' . $css( 'space.fine_mt' ) . ' 0 0;text-align:center;">' . sprintf( /* translators: 1: the year, 2: the studio's name */ esc_html__( '&copy; %1$s %2$s. All rights reserved.', 'mankai-crm' ), esc_html( gmdate( 'Y' ) ), esc_html( $business_name ) ) . '</div>' . $conversation_mute_html . '
            </td></tr></table>
            </center>
          </td>
        </tr>

      </table>
    </td>
  </tr>
</table>
</body>
</html>
	';
}
