<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email layout builder — the PHP block renderer.
 *
 * [ELB-A] SCHEMA.md "Renderer seam":
 *
 *   mankai_portal_email_layout_render_body( $event_key, array $event_cfg, array $merge_data, array $tokens ) : string
 *
 * Returns the body region only — the markup that sits between the logo cell
 * and the footer cell in mankai_portal_email_build_html(). The card shell, logo,
 * footer, List-Unsubscribe footer line and the responsive <style> block stay
 * exactly where they are.
 *
 * Output is table-based, inline-styled, Outlook-safe. Rendering stays in PHP:
 * only the server knows the theme and the merge data.
 *
 * WHITESPACE IS PART OF THE CONTRACT. The default layout must reproduce the
 * old inline template byte for byte, and that template's blank lines and
 * indentation came out of PHP's alternative-syntax rules. The emission model
 * that reproduces it exactly is:
 *
 *   head      8sp "<!-- Body -->" NL, 8sp "<tr>" NL, 10sp "<td …>" NL, NL
 *   segment   12sp + <block markup> + NL           (once per block, always)
 *   tail      10sp "</td>" NL, 8sp "</tr>" NL
 *
 * A block that renders nothing still emits its segment — 12 spaces and a
 * newline — because the old template's leading indent sat outside its `if`.
 * A block that renders something ends its markup with NL + 12sp, because the
 * old template's `endif` line carried that indent inside the branch. Do not
 * "tidy" either of those away.
 */

require_once __DIR__ . '/note.php'; // The studio's note, a segment only a send that carries one has.

/**
 * Render the body region for one event.
 *
 * @param string               $event_key  Event key ('' when the caller has none).
 * @param array<string, mixed> $event_cfg  Stored event config.
 * @param array<string, mixed> $merge_data Resolved merge values.
 * @param array<string, mixed> $tokens     Resolved style tokens.
 * @param array<string, mixed> $context    Send context (event_key, palette_id, editor_preview).
 * @return string
 */
function mankai_portal_email_layout_render_body( $event_key, array $event_cfg, array $merge_data = array(), array $tokens = array(), array $context = array() ) {
	$rc = mankai_portal_email_layout_render_context( $event_key, $event_cfg, $merge_data, $tokens, $context );

	$pad  = mankai_portal_email_layout_tk( $rc, 'space.body_pad' );
	$out  = '        <!-- Body -->' . mankai_portal_email_layout_eol( $rc );
	$out .= '        <tr>' . mankai_portal_email_layout_eol( $rc );
	$out .= '          <td class="ee-body-cell" style="padding:' . $pad . ';">' . mankai_portal_email_layout_eol( $rc );
	$out .= mankai_portal_email_layout_eol( $rc );

	foreach ( mankai_portal_email_layout_segments( $rc ) as $segment ) {
		$out .= '            ' . $segment . mankai_portal_email_layout_eol( $rc );
	}

	$out .= '          </td>' . mankai_portal_email_layout_eol( $rc );
	$out .= '        </tr>' . mankai_portal_email_layout_eol( $rc );

	return $out;
}

/**
 * Everything the block renderers need, resolved once.
 *
 * @param string               $event_key  Event key.
 * @param array<string, mixed> $event_cfg  Stored event config.
 * @param array<string, mixed> $merge_data Resolved merge values.
 * @param array<string, mixed> $tokens     Resolved style tokens.
 * @param array<string, mixed> $context    Send context.
 * @return array<string, mixed>
 */
function mankai_portal_email_layout_render_context( $event_key, array $event_cfg, array $merge_data, array $tokens, array $context ) {
	$event_key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $event_key ) : strtolower( (string) $event_key );
	if ( '' === $event_key && ! empty( $context['event_key'] ) ) {
		$event_key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $context['event_key'] ) : strtolower( (string) $context['event_key'] );
	}

	$palette_id = isset( $context['palette_id'] ) ? (string) $context['palette_id'] : 'classic';
	if ( '' === $palette_id ) {
		$palette_id = 'classic';
	}

	// SCHEMA.md "Never touch": the five wp_* account and security templates do
	// not use the studio layout. They keep today's fixed rendering, which is
	// the shipped default, whatever the studio has dragged around.
	$fixed = ! empty( $context['layout_fixed'] )
		|| ( function_exists( 'mankai_portal_email_layout_event_bypasses' ) && mankai_portal_email_layout_event_bypasses( $event_key ) );

	// [ELB-M] PER-TEMPLATE.md: the event resolves its OWN blocks when it has
	// been edited, and the starter's when it has not. The theme is not resolved
	// here at all — it is overlaid on the tokens in the assembler, from the
	// starter layout, and stays global.
	$rc = array(
		'event_key'  => $event_key,
		'tokens'     => $tokens,
		'context'    => $context,
		'palette_id' => $palette_id,
		'layout'     => $fixed ? mankai_portal_email_layout_default() : mankai_portal_email_layout_get( $event_key ),
	);

	$rc = array_merge( $rc, mankai_portal_email_layout_resolve_content( $event_cfg, $merge_data, $tokens ) );

	$hero                = mankai_portal_email_layout_hero_pair( $event_key, $context, $tokens );
	$rc['hero_above']    = $hero[0];
	$rc['hero_below']    = $hero[1];
	$rc['hero_rendered'] = ( '' !== $hero[0] || '' !== $hero[1] );

	return $rc;
}

/**
 * One style token as a string.
 *
 * @param array<string, mixed> $rc  Render context.
 * @param string               $key Token key.
 * @return string
 */
function mankai_portal_email_layout_tk( array $rc, $key ) {
	$tokens = isset( $rc['tokens'] ) && is_array( $rc['tokens'] ) ? $rc['tokens'] : array();
	return isset( $tokens[ $key ] ) ? (string) $tokens[ $key ] : '';
}

/**
 * The line ending the surrounding card markup uses.
 *
 * The card, logo cell and footer are literal text inside a PHP file, so their
 * line endings are whatever the checkout wrote — git's autocrlf hands a
 * Windows working tree CRLF and a Linux one LF. The body region has to agree
 * with the card around it, and a byte-parity gate is exactly the thing that
 * catches a document that mixes the two. The seam therefore reads the line
 * ending off the output buffer it is writing into and passes it as
 * `$context['eol']`; LF is the fallback for callers that render standalone.
 *
 * @param array<string, mixed> $rc Render context.
 * @return string "\r\n" or "\n".
 */
function mankai_portal_email_layout_eol( array $rc = array() ) {
	if ( isset( $rc['context']['eol'] ) && is_string( $rc['context']['eol'] ) && '' !== $rc['context']['eol'] ) {
		return $rc['context']['eol'];
	}
	return "\n";
}

/**
 * Resolve the event's stored fields: merge tags, kses, send-time inlining.
 *
 * Ported verbatim from mankai_portal_email_build_html(). EMAIL-003: merge VALUES
 * are substituted after the template was sanitized, so markup inside entity
 * data would become live HTML. Fields echoed raw into the body
 * (greeting/body/closing) use HTML-escaped merge values; fields escaped at
 * their output sink (next steps, CTA, data rows) keep raw values to avoid
 * double-escaping.
 *
 * @param array<string, mixed> $event_cfg  Stored event config.
 * @param array<string, mixed> $merge_data Resolved merge values.
 * @param array<string, mixed> $tokens     Resolved style tokens.
 * @return array<string, mixed>
 */
function mankai_portal_email_layout_resolve_content( array $event_cfg, array $merge_data, array $tokens ) {
	$mt = static function ( $str ) use ( $merge_data ) {
		return mankai_portal_email_events_replace_merge_tags( (string) $str, $merge_data );
	};

	$html_safe_merge_data = mankai_portal_email_events_escape_merge_values_for_html( $merge_data );
	$mt_html              = static function ( $str ) use ( $html_safe_merge_data ) {
		return mankai_portal_email_events_replace_merge_tags( (string) $str, $html_safe_merge_data );
	};

	$prose_kses   = static function ( $html ) {
		if ( function_exists( 'mankai_portal_email_sanitize_prose_html' ) ) {
			return mankai_portal_email_sanitize_prose_html( (string) $html );
		}
		return wp_kses_post( (string) $html );
	};
	$prose_inline = static function ( $html, $slot ) use ( $tokens ) {
		if ( function_exists( 'mankai_portal_email_inline_prose_styles' ) ) {
			return mankai_portal_email_inline_prose_styles( (string) $html, $tokens, $slot );
		}
		return (string) $html;
	};

	$data_rows = array();
	$rows_json = (string) ( $event_cfg['data_rows'] ?? '' );
	if ( '' !== trim( $rows_json ) ) {
		$decoded = json_decode( $rows_json, true );
		if ( is_array( $decoded ) ) {
			foreach ( $decoded as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$val = trim( esc_html( $mt( (string) ( $row['value'] ?? '' ) ) ) );
				if ( '' === $val ) {
					continue;
				}
				$data_rows[] = array(
					'label' => esc_html( $mt( (string) ( $row['label'] ?? '' ) ) ),
					'value' => $val,
				);
			}
		}
	}

	return array(
		'greeting'      => $prose_inline( $mt_html( $prose_kses( mankai_portal_email_events_greeting_for_merge( (string) ( $event_cfg['greeting'] ?? '' ), $merge_data ) ) ), 'greeting' ),
		'body_text'     => $prose_inline( $mt_html( $prose_kses( $event_cfg['body_text'] ?? '' ) ), 'body_text' ),
		'next_steps'    => $mt( sanitize_textarea_field( (string) ( $event_cfg['next_steps'] ?? '' ) ) ),
		'cta_label'     => $mt( sanitize_text_field( (string) ( $event_cfg['cta_label'] ?? '' ) ) ),
		'cta_url'       => $mt( mankai_portal_ee_sanitize_cta_url( (string) ( $event_cfg['cta_url'] ?? '' ) ) ),
		'closing_text'  => $prose_inline( $mt_html( $prose_kses( $event_cfg['closing_text'] ?? '' ) ), 'closing_text' ),
		// A4-12: block-level body slot. Never set by a stored template — only
		// by mankai_portal_email_wrap_fragment().
		'fragment_html' => wp_kses_post( (string) ( $event_cfg['_fragment_html'] ?? '' ) ),
		'data_rows'     => $data_rows,
		// The studio's own blocks (heading, text, image alt) fill their tags the same two ways.
		'merge_html'    => $html_safe_merge_data,
		'merge_raw'     => $merge_data,
	);
}

/**
 * The token-driven hero pair, using the rules already in style-hero.php.
 *
 * @param string               $event_key Event key.
 * @param array<string, mixed> $context   Send context.
 * @param array<string, mixed> $tokens    Resolved style tokens.
 * @return array{0:string,1:string} above_greeting, below_greeting.
 */
function mankai_portal_email_layout_hero_pair( $event_key, array $context, array $tokens ) {
	$tk = static function ( $key ) use ( $tokens ) {
		return isset( $tokens[ $key ] ) ? (string) $tokens[ $key ] : '';
	};

	$hero = array();
	if ( '' !== (string) $event_key && function_exists( 'mankai_portal_email_resolve_hero_image' ) ) {
		$hero = mankai_portal_email_resolve_hero_image( $event_key, $context );
	}
	if ( ! isset( $hero['url'], $hero['alt'] ) || '' === (string) $hero['url'] || '' === trim( (string) $hero['alt'] ) ) {
		return array( '', '' );
	}

	$block = mankai_portal_email_layout_hero_table( (string) $hero['url'], (string) $hero['alt'], (int) $tk( 'hero.max_h' ), $tokens );

	if ( 'above_greeting' === $tk( 'hero.position' ) ) {
		return array( $block, '' );
	}
	return array( '', $block );
}

/**
 * The hero image table. Same markup the assembler has always emitted.
 *
 * @param string               $url    Image URL.
 * @param string               $alt    Alt text.
 * @param int                  $max_h  Max height in px.
 * @param array<string, mixed> $tokens Resolved style tokens.
 * @return string
 */
function mankai_portal_email_layout_hero_table( $url, $alt, $max_h, array $tokens ) {
	$tk = static function ( $key ) use ( $tokens ) {
		return isset( $tokens[ $key ] ) ? (string) $tokens[ $key ] : '';
	};

	$max_w  = (int) $tk( 'width.card' );
	$radius = (int) $tk( 'radius.hero' );
	$gap    = $tk( 'space.block_gap' );
	$max_h  = (int) $max_h;

	$img = '<img src="' . esc_url( (string) $url ) . '" alt="' . esc_attr( (string) $alt ) . '" width="100%" style="display:block;width:100%;max-width:' . $max_w . 'px;height:auto;max-height:' . $max_h . 'px;border:0;outline:none;border-radius:' . $radius . 'px;" />';
	return '<table width="100%" cellpadding="0" cellspacing="0" border="0" class="ee-hero" style="margin:0 0 ' . $gap . 'px;"><tr><td>' . $img . '</td></tr></table>';
}

/**
 * The ordered list of body segments, one per block plus the system fragment,
 * and the studio's note when the send carries one.
 *
 * Every entry is emitted, empty or not: a blank segment is 12 spaces and a
 * newline, exactly as the old template produced.
 *
 * @param array<string, mixed> $rc Render context.
 * @return string[]
 */
function mankai_portal_email_layout_segments( array $rc ) {
	$layout = isset( $rc['layout'] ) && is_array( $rc['layout'] ) ? $rc['layout'] : mankai_portal_email_layout_default();
	$blocks = isset( $layout['blocks'] ) && is_array( $layout['blocks'] ) ? $layout['blocks'] : array();

	$segments  = array();
	$frag_done = false;
	$has_msg   = false;
	foreach ( $blocks as $block ) {
		if ( is_array( $block ) && 'msg' === (string) ( $block['type'] ?? '' ) ) {
			$has_msg = true;
			break;
		}
	}

	// The studio's note (note.php) is a system segment too, but one that only
	// exists when the send carries a note: directly after the greeting, or
	// first in the body when the layout has none. No note, no segment, so the
	// body is byte for byte what it has always been.
	$note = mankai_portal_email_layout_segment_note( $rc );
	if ( '' !== $note && ! in_array( 'greet', array_column( array_filter( $blocks, 'is_array' ), 'type' ), true ) ) {
		$segments[] = $note;
		$note       = '';
	}

	// `_fragment_html` has no editor representation and must never be
	// droppable, so it is a system segment: directly after `msg` when the
	// layout has one, otherwise first in the body.
	if ( ! $has_msg ) {
		$segments[] = mankai_portal_email_layout_segment_fragment( $rc );
		$frag_done  = true;
	}

	foreach ( $blocks as $block ) {
		if ( ! is_array( $block ) ) {
			continue;
		}
		$segments[] = mankai_portal_email_layout_segment( $block, $rc, '              ' );
		if ( '' !== $note && 'greet' === (string) ( $block['type'] ?? '' ) ) {
			$segments[] = $note;
			$note       = '';
		}
		if ( ! $frag_done && 'msg' === (string) ( $block['type'] ?? '' ) ) {
			$segments[] = mankai_portal_email_layout_segment_fragment( $rc );
			$frag_done  = true;
		}
	}

	return $segments;
}

/**
 * One block's segment: its markup plus the trailing indent the old template's
 * `endif` line carried, or '' when the block renders nothing.
 *
 * `greet` builds its own segment because the hero image sits outside that
 * trailing indent, exactly as it did in the old template.
 *
 * @param array<string, mixed> $block  Block.
 * @param array<string, mixed> $rc     Render context.
 * @param string               $indent Base indent for the block's markup.
 * @return string
 */
function mankai_portal_email_layout_segment( array $block, array $rc, $indent ) {
	if ( 'greet' === (string) ( $block['type'] ?? '' ) ) {
		return mankai_portal_email_layout_block_greet( $block, $rc, $indent );
	}
	$markup = mankai_portal_email_layout_block_markup( $block, $rc, $indent );
	if ( '' === $markup ) {
		return '';
	}
	return $markup . mankai_portal_email_layout_outdent( $indent );
}

/**
 * The system fragment segment.
 *
 * @param array<string, mixed> $rc Render context.
 * @return string
 */
function mankai_portal_email_layout_segment_fragment( array $rc ) {
	$indent = '              ';
	$frag   = (string) ( $rc['fragment_html'] ?? '' );
	if ( '' === $frag ) {
		return '';
	}
	$i0 = $indent;
	$i5 = $indent . '     ';

	$out  = $i0 . '<!-- A4-12: block-level fragment slot for callers that own their' . mankai_portal_email_layout_eol( $rc );
	$out .= $i5 . 'own body markup (see mankai_portal_email_wrap_fragment). It is a' . mankai_portal_email_layout_eol( $rc );
	$out .= $i5 . 'div, not the <p> above, so a fragment containing its own' . mankai_portal_email_layout_eol( $rc );
	$out .= $i5 . '<p>/<ul>/<blockquote> stays valid HTML. -->' . mankai_portal_email_layout_eol( $rc );
	$out .= $i0 . '<div style="font-size:' . mankai_portal_email_layout_tk( $rc, 'size.body' ) . 'px;line-height:' . mankai_portal_email_layout_tk( $rc, 'leading.body' ) . ';color:' . mankai_portal_email_layout_tk( $rc, 'ink.body' ) . ';margin:0 0 ' . mankai_portal_email_layout_tk( $rc, 'space.block_gap' ) . 'px;">' . $frag . '</div>' . mankai_portal_email_layout_eol( $rc );

	return $out . mankai_portal_email_layout_outdent( $i0 );
}

/**
 * Two spaces shallower than the given indent.
 *
 * @param string $indent Indent.
 * @return string
 */
function mankai_portal_email_layout_outdent( $indent ) {
	$n = strlen( (string) $indent ) - 2;
	return str_repeat( ' ', max( 0, $n ) );
}

/**
 * One block's markup, or '' when it renders nothing.
 *
 * @param array<string, mixed> $block  Block.
 * @param array<string, mixed> $rc     Render context.
 * @param string               $indent Base indent.
 * @return string
 */
function mankai_portal_email_layout_block_markup( array $block, array $rc, $indent ) {
	$types = mankai_portal_email_layout_block_types();
	$type  = (string) ( $block['type'] ?? '' );

	// Unknown types are skipped on render, never fatal.
	if ( '' === $type || ! isset( $types[ $type ] ) || ! empty( $types[ $type ]['system'] ) ) {
		return '';
	}

	switch ( $type ) {
		case 'greet':
			$inner = mankai_portal_email_layout_block_greet( $block, $rc, $indent );
			break;
		case 'msg':
			$inner = mankai_portal_email_layout_block_msg( $block, $rc, $indent );
			break;
		case 'rows':
			$inner = mankai_portal_email_layout_block_rows( $block, $rc, $indent );
			break;
		case 'next':
			$inner = mankai_portal_email_layout_block_next( $block, $rc, $indent );
			break;
		case 'cta':
			$inner = mankai_portal_email_layout_block_cta( $block, $rc, $indent );
			break;
		case 'sign':
			$inner = mankai_portal_email_layout_block_sign( $block, $rc, $indent );
			break;
		case 'hero':
			$inner = mankai_portal_email_layout_block_hero( $block, $rc, $indent );
			break;
		case 'head':
		case 'text':
			$inner = mankai_portal_email_layout_block_prose( $block, $rc, $indent, $type );
			break;
		case 'img':
			$inner = mankai_portal_email_layout_block_img( $block, $rc, $indent );
			break;
		case 'div':
			$inner = mankai_portal_email_layout_block_divider( $block, $rc, $indent );
			break;
		case 'space':
			$inner = mankai_portal_email_layout_block_space( $block, $rc, $indent );
			break;
		case 'cols':
			$inner = mankai_portal_email_layout_block_cols( $block, $rc, $indent );
			break;
		default:
			$inner = '';
			break;
	}

	if ( '' === $inner ) {
		return '';
	}
	return mankai_portal_email_layout_wrap_box( $inner, $block, $rc, $indent );
}

/**
 * Wrap a block in an alignment / spacing box — only when it asks for one.
 *
 * A block with neither prop emits exactly what it emitted before the builder
 * existed. That is what the parity gate checks.
 *
 * @param string               $inner  Block markup.
 * @param array<string, mixed> $block  Block.
 * @param array<string, mixed> $rc     Render context.
 * @param string               $indent Base indent.
 * @return string
 */
function mankai_portal_email_layout_wrap_box( $inner, array $block, array $rc, $indent ) {
	$props = isset( $block['props'] ) && is_array( $block['props'] ) ? $block['props'] : array();
	$align = isset( $props['align'] ) ? (string) $props['align'] : '';
	$space = isset( $props['space_below'] ) ? (string) $props['space_below'] : '';

	if ( '' === $align && '' === $space ) {
		return $inner;
	}

	$style = '';
	if ( '' !== $align ) {
		$style .= 'text-align:' . $align . ';';
	}
	if ( '' !== $space ) {
		$gap    = (int) mankai_portal_email_layout_tk( $rc, 'space.block_gap' );
		$gap    = $gap > 0 ? $gap : 20;
		$scale  = array(
			'tight'  => 0.5,
			'normal' => 1.0,
			'loose'  => 1.75,
		);
		$factor = isset( $scale[ $space ] ) ? $scale[ $space ] : 1.0;
		$style .= 'margin-bottom:' . (int) round( $gap * $factor ) . 'px;';
	}

	return $indent . '<div style="' . $style . '">' . mankai_portal_email_layout_eol( $rc ) . $inner . $indent . '</div>' . mankai_portal_email_layout_eol( $rc );
}

/*
-------------------------------------------------------------------------
 * Content blocks
 * ----------------------------------------------------------------------
 */

/**
 * Greeting, plus the token-driven hero pair. Returns a complete segment.
 *
 * The hero sits inside this block, above or below the greeting per
 * `hero.position`, exactly as the assembler has always placed it — so a studio
 * that never opens the builder keeps today's behaviour. An explicit `hero`
 * block in the layout takes over and this one stands down.
 *
 * Shape (the old template's, preserved):
 *   hero_above . [ greeting markup NL . outdent ] . hero_below
 * The trailing outdent belongs to the greeting branch, not to the segment, so
 * an empty greeting emits neither it nor anything else.
 *
 * @param array<string, mixed> $block  Block.
 * @param array<string, mixed> $rc     Render context.
 * @param string               $indent Base indent.
 * @return string
 */
function mankai_portal_email_layout_block_greet( array $block, array $rc, $indent ) {
	$ctx      = isset( $rc['context'] ) && is_array( $rc['context'] ) ? $rc['context'] : array();
	$greeting = (string) ( $rc['greeting'] ?? '' );

	$explicit_hero = in_array( 'hero', mankai_portal_email_layout_content_types( is_array( $rc['layout'] ?? null ) ? $rc['layout'] : array() ), true );
	$above         = $explicit_hero ? '' : (string) ( $rc['hero_above'] ?? '' );
	$below         = $explicit_hero ? '' : (string) ( $rc['hero_below'] ?? '' );

	$inner = '';
	if ( '' !== $greeting && ! ( function_exists( 'mankai_portal_email_prose_has_blocks' ) && mankai_portal_email_prose_has_blocks( $greeting ) ) ) {
		$head_font = '';
		if ( mankai_portal_email_layout_tk( $rc, 'font.head_stack' ) !== mankai_portal_email_layout_tk( $rc, 'font.body_stack' ) ) {
			$head_font = 'font-family:' . mankai_portal_email_layout_tk( $rc, 'font.head_stack' ) . ';line-height:' . mankai_portal_email_layout_tk( $rc, 'leading.head' ) . ';';
		}
		$inner = $indent . '<p style="font-size:' . mankai_portal_email_layout_tk( $rc, 'size.h1' ) . 'px;font-weight:' . mankai_portal_email_layout_tk( $rc, 'weight.head' ) . ';color:' . mankai_portal_email_layout_tk( $rc, 'ink.strong' ) . ';margin:0 0 ' . mankai_portal_email_layout_tk( $rc, 'space.greet_mb' ) . ';' . $head_font . '"' . mankai_portal_email_slot_attr( 'greeting', $ctx ) . '>' . $greeting . '</p>' . mankai_portal_email_layout_eol( $rc );
	} elseif ( '' !== $greeting ) {
		$inner = $indent . '<div style="margin:0;"' . mankai_portal_email_slot_attr( 'greeting', $ctx ) . '>' . $greeting . '</div>' . mankai_portal_email_layout_eol( $rc );
	}

	if ( '' !== $inner ) {
		$inner = mankai_portal_email_layout_wrap_box( $inner, $block, $rc, $indent ) . mankai_portal_email_layout_outdent( $indent );
	}

	return $above . $inner . $below;
}

/**
 * Message (`body_text`).
 *
 * @param array<string, mixed> $block  Block.
 * @param array<string, mixed> $rc     Render context.
 * @param string               $indent Base indent.
 * @return string
 */
function mankai_portal_email_layout_block_msg( array $block, array $rc, $indent ) {
	$ctx  = isset( $rc['context'] ) && is_array( $rc['context'] ) ? $rc['context'] : array();
	$body = (string) ( $rc['body_text'] ?? '' );
	if ( '' === $body ) {
		return '';
	}

	if ( ! ( function_exists( 'mankai_portal_email_prose_has_blocks' ) && mankai_portal_email_prose_has_blocks( $body ) ) ) {
		return $indent . '<p style="font-size:' . mankai_portal_email_layout_tk( $rc, 'size.body' ) . 'px;line-height:' . mankai_portal_email_layout_tk( $rc, 'leading.body' ) . ';color:' . mankai_portal_email_layout_tk( $rc, 'ink.body' ) . ';margin:0 0 ' . mankai_portal_email_layout_tk( $rc, 'space.block_gap' ) . 'px;"' . mankai_portal_email_slot_attr( 'body_text', $ctx ) . '>' . $body . '</p>' . mankai_portal_email_layout_eol( $rc );
	}
	return $indent . '<div style="margin:0;"' . mankai_portal_email_slot_attr( 'body_text', $ctx ) . '>' . $body . '</div>' . mankai_portal_email_layout_eol( $rc );
}

/**
 * Detail rows. `props.style` overrides the palette's `rows.style`.
 *
 * @param array<string, mixed> $block  Block.
 * @param array<string, mixed> $rc     Render context.
 * @param string               $indent Base indent.
 * @return string
 */
function mankai_portal_email_layout_block_rows( array $block, array $rc, $indent ) {
	$rows = isset( $rc['data_rows'] ) && is_array( $rc['data_rows'] ) ? $rc['data_rows'] : array();
	if ( array() === $rows ) {
		return '';
	}

	$style = (string) mankai_portal_email_layout_prop( $block, 'style', mankai_portal_email_layout_tk( $rc, 'rows.style' ) );
	if ( ! in_array( $style, array( 'filled', 'bordered', 'lines' ), true ) ) {
		return '';
	}

	$ctx  = isset( $rc['context'] ) && is_array( $rc['context'] ) ? $rc['context'] : array();
	$i0   = $indent;
	$i1   = $indent . '  ';
	$i2   = $indent . '    ';
	$slot = mankai_portal_email_slot_attr( 'data_rows', $ctx );

	$gap   = mankai_portal_email_layout_tk( $rc, 'space.block_gap' );
	$inset = mankai_portal_email_layout_tk( $rc, 'surface.inset' );
	$hair  = mankai_portal_email_layout_tk( $rc, 'surface.hairline' );
	$pad   = mankai_portal_email_layout_tk( $rc, 'space.data_pad' );
	$lsize = mankai_portal_email_layout_tk( $rc, 'size.label' );
	$vsize = mankai_portal_email_layout_tk( $rc, 'size.data_value' );
	$lw    = mankai_portal_email_layout_tk( $rc, 'weight.label' );
	$track = mankai_portal_email_layout_tk( $rc, 'tracking.label' );

	$out = $i0 . '<!-- Data table block -->' . mankai_portal_email_layout_eol( $rc );

	if ( 'filled' === $style ) {
		$out .= $i0 . '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:' . $inset . ';border-radius:' . mankai_portal_email_layout_tk( $rc, 'radius.data' ) . 'px;margin-bottom:' . $gap . 'px;overflow:hidden;"' . $slot . '>' . mankai_portal_email_layout_eol( $rc );
		$out .= $i1;
		foreach ( $rows as $row ) {
			$out .= $i1 . '<tr style="background-color:' . esc_attr( $inset ) . ';">' . mankai_portal_email_layout_eol( $rc );
			$out .= $i2 . '<td class="ee-data-label" style="padding:' . $pad . ';font-size:' . $lsize . 'px;color:' . mankai_portal_email_layout_tk( $rc, 'ink.meta' ) . ';font-weight:' . $lw . ';letter-spacing:' . $track . ';white-space:nowrap;width:40%;">' . $row['label'] . '</td>' . mankai_portal_email_layout_eol( $rc );
			$out .= $i2 . '<td class="ee-data-value" style="padding:' . $pad . ';font-size:' . $vsize . 'px;color:' . mankai_portal_email_layout_tk( $rc, 'ink.strong' ) . ';font-weight:' . $lw . ';">' . $row['value'] . '</td>' . mankai_portal_email_layout_eol( $rc );
			$out .= $i1 . '</tr>' . mankai_portal_email_layout_eol( $rc );
			$out .= $i1;
		}
		$out .= $i0 . '</table>' . mankai_portal_email_layout_eol( $rc );
		return $out;
	}

	if ( 'bordered' === $style ) {
		$out .= $i0 . '<table width="100%" cellpadding="0" cellspacing="0" border="0" class="ee-rows-bordered" style="border:1px solid ' . $hair . ';border-collapse:collapse;margin-bottom:' . $gap . 'px;"' . $slot . '>' . mankai_portal_email_layout_eol( $rc );
		$out .= $i1;
		foreach ( $rows as $row ) {
			$out .= $i1 . '<tr>' . mankai_portal_email_layout_eol( $rc );
			$out .= $i2 . '<td class="ee-data-label" style="border:1px solid ' . $hair . ';padding:' . $pad . ';font-size:' . $lsize . 'px;color:' . mankai_portal_email_layout_tk( $rc, 'ink.strong' ) . ';font-weight:' . $lw . ';letter-spacing:' . $track . ';width:40%;">' . $row['label'] . '</td>' . mankai_portal_email_layout_eol( $rc );
			$out .= $i2 . '<td class="ee-data-value" style="border:1px solid ' . $hair . ';padding:' . $pad . ';font-size:' . $vsize . 'px;color:' . mankai_portal_email_layout_tk( $rc, 'ink.strong' ) . ';font-weight:' . $lw . ';">' . $row['value'] . '</td>' . mankai_portal_email_layout_eol( $rc );
			$out .= $i1 . '</tr>' . mankai_portal_email_layout_eol( $rc );
			$out .= $i1;
		}
		$out .= $i0 . '</table>' . mankai_portal_email_layout_eol( $rc );
		return $out;
	}

	$out .= $i0 . '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-bottom:' . $gap . 'px;"' . $slot . '>' . mankai_portal_email_layout_eol( $rc );
	$out .= $i1;
	foreach ( $rows as $row ) {
		$out .= $i1 . '<tr>' . mankai_portal_email_layout_eol( $rc );
		$out .= $i2 . '<td class="ee-data-label" style="border-bottom:1px solid ' . $hair . ';padding:8px 0;font-size:' . $lsize . 'px;color:' . mankai_portal_email_layout_tk( $rc, 'ink.muted' ) . ';font-weight:' . $lw . ';letter-spacing:' . $track . ';width:40%;">' . $row['label'] . '</td>' . mankai_portal_email_layout_eol( $rc );
		$out .= $i2 . '<td class="ee-data-value" style="border-bottom:1px solid ' . $hair . ';padding:8px 0;font-size:' . $vsize . 'px;color:' . mankai_portal_email_layout_tk( $rc, 'ink.strong' ) . ';font-weight:' . $lw . ';">' . $row['value'] . '</td>' . mankai_portal_email_layout_eol( $rc );
		$out .= $i1 . '</tr>' . mankai_portal_email_layout_eol( $rc );
		$out .= $i1;
	}
	$out .= $i0 . '</table>' . mankai_portal_email_layout_eol( $rc );
	return $out;
}

/**
 * The "What happens next" panel (`next_steps`): a solid inset fill with even corners and its heading in the
 * strong ink, no accent bar down its side or accent-coloured heading.
 *
 * @param array<string, mixed> $block  Block.
 * @param array<string, mixed> $rc     Render context.
 * @param string               $indent Base indent.
 * @return string
 */
function mankai_portal_email_layout_block_next( array $block, array $rc, $indent ) {
	$next = (string) ( $rc['next_steps'] ?? '' );
	if ( '' === $next ) {
		return '';
	}

	$ctx       = isset( $rc['context'] ) && is_array( $rc['context'] ) ? $rc['context'] : array();
	$title_ink = mankai_portal_email_layout_tk( $rc, 'ink.strong' );
	$radius    = mankai_portal_email_layout_tk( $rc, 'radius.inset' );

	$i0 = $indent;
	$i1 = $indent . '  ';

	$out  = $i0 . '<!-- What happens next block -->' . mankai_portal_email_layout_eol( $rc );
	$out .= $i0 . '<div class="ee-next-steps" style="background:' . mankai_portal_email_layout_tk( $rc, 'surface.next_steps' ) . ';padding:' . mankai_portal_email_layout_tk( $rc, 'space.next_pad' ) . ';border-radius:' . $radius . 'px;margin-bottom:' . mankai_portal_email_layout_tk( $rc, 'space.block_gap' ) . 'px;"' . mankai_portal_email_slot_attr( 'next_steps', $ctx ) . '>' . mankai_portal_email_layout_eol( $rc );
	$out .= $i1 . '<p style="font-size:' . mankai_portal_email_layout_tk( $rc, 'size.small' ) . 'px;font-weight:' . mankai_portal_email_layout_tk( $rc, 'weight.emphasis' ) . ';letter-spacing:' . mankai_portal_email_layout_tk( $rc, 'tracking.next' ) . ';color:' . $title_ink . ';margin:0 0 ' . mankai_portal_email_layout_tk( $rc, 'space.next_title_mb' ) . ';">' . esc_html__( 'What happens next', 'mankai-crm' ) . '</p>' . mankai_portal_email_layout_eol( $rc );
	$out .= $i1 . '<p style="font-size:' . mankai_portal_email_layout_tk( $rc, 'size.next_body' ) . 'px;line-height:' . mankai_portal_email_layout_tk( $rc, 'leading.body' ) . ';color:' . mankai_portal_email_layout_tk( $rc, 'ink.body' ) . ';margin:0;">' . nl2br( esc_html( $next ) ) . '</p>' . mankai_portal_email_layout_eol( $rc );
	$out .= $i0 . '</div>' . mankai_portal_email_layout_eol( $rc );

	return $out;
}

/**
 * The CTA button. `props.style` / `props.width` / `props.color` override the
 * palette's `button.fill` / `button.width` / accent.
 *
 * @param array<string, mixed> $block  Block.
 * @param array<string, mixed> $rc     Render context.
 * @param string               $indent Base indent.
 * @return string
 */
function mankai_portal_email_layout_block_cta( array $block, array $rc, $indent ) {
	$label = (string) ( $rc['cta_label'] ?? '' );
	$url   = (string) ( $rc['cta_url'] ?? '' );
	if ( '' === $label || '' === $url ) {
		return '';
	}

	$ctx   = isset( $rc['context'] ) && is_array( $rc['context'] ) ? $rc['context'] : array();
	$fill  = (string) mankai_portal_email_layout_prop( $block, 'style', mankai_portal_email_layout_tk( $rc, 'button.fill' ) );
	$width = (string) mankai_portal_email_layout_prop( $block, 'width', mankai_portal_email_layout_tk( $rc, 'button.width' ) );
	$full  = ( 'full' === $width );

	$accent = mankai_portal_email_layout_tk( $rc, 'accent' );
	$over   = mankai_portal_email_layout_sanitize_hex( (string) mankai_portal_email_layout_prop( $block, 'color', '' ) );
	if ( null !== $over && '' !== $over ) {
		$accent = $over;
	}

	$href   = esc_url( $url );
	$radius = mankai_portal_email_layout_tk( $rc, 'radius.button' );
	$gap    = mankai_portal_email_layout_tk( $rc, 'space.block_gap' );
	$slot   = mankai_portal_email_slot_attr( 'cta_label', $ctx );

	$i0 = $indent;
	$i1 = $indent . '  ';
	$i2 = $indent . '    ';
	$i3 = $indent . '      ';

	$out = $i0 . '<!-- CTA button -->' . mankai_portal_email_layout_eol( $rc );

	if ( 'link' === $fill ) {
		$out .= $i0 . '<table cellpadding="0" cellspacing="0" border="0" style="margin-bottom:' . $gap . 'px;width:100%;"' . $slot . '>' . mankai_portal_email_layout_eol( $rc );
		$out .= $i1 . '<tr>' . mankai_portal_email_layout_eol( $rc );
		$out .= $i2 . '<td align="left" style="border-bottom:1px solid ' . mankai_portal_email_layout_tk( $rc, 'surface.hairline' ) . ';padding:0 0 10px;">' . mankai_portal_email_layout_eol( $rc );
		$out .= $i3 . '<a href="' . $href . '" style="display:inline-block;font-size:' . mankai_portal_email_layout_tk( $rc, 'size.body' ) . 'px;font-weight:' . mankai_portal_email_layout_tk( $rc, 'weight.emphasis' ) . ';color:' . mankai_portal_email_css_value( $accent ) . ';text-decoration:none;">' . esc_html( $label ) . '</a>' . mankai_portal_email_layout_eol( $rc );
		$out .= $i2 . '</td>' . mankai_portal_email_layout_eol( $rc );
		$out .= $i1 . '</tr>' . mankai_portal_email_layout_eol( $rc );
		$out .= $i0 . '</table>' . mankai_portal_email_layout_eol( $rc );
		return $out;
	}

	$out .= $i0 . '<table cellpadding="0" cellspacing="0" border="0" style="margin-bottom:' . $gap . 'px;' . ( $full ? 'width:100%;' : '' ) . '"' . $slot . '>' . mankai_portal_email_layout_eol( $rc );
	$out .= $i1 . '<tr>' . mankai_portal_email_layout_eol( $rc );

	if ( 'outline' === $fill ) {
		$out .= $i2 . '<td align="left" style="' . ( $full ? 'width:100%;' : '' ) . 'border-radius:' . $radius . 'px;border:1px solid ' . mankai_portal_email_css_value( $accent ) . ';background-color:transparent;">' . mankai_portal_email_layout_eol( $rc );
		$out .= $i3 . '<a href="' . $href . '" style="display:' . ( $full ? 'block;text-align:center;' : 'inline-block;' ) . 'padding:' . mankai_portal_email_layout_tk( $rc, 'space.cta_pad' ) . ';font-size:' . mankai_portal_email_layout_tk( $rc, 'size.body' ) . 'px;font-weight:' . mankai_portal_email_layout_tk( $rc, 'weight.emphasis' ) . ';color:' . mankai_portal_email_css_value( $accent ) . ';text-decoration:none;border-radius:' . $radius . 'px;background-color:transparent;">' . esc_html( $label ) . '</a>' . mankai_portal_email_layout_eol( $rc );
	} else {
		$out .= $i2 . '<td align="left" style="' . ( $full ? 'width:100%;' : '' ) . 'border-radius:' . $radius . 'px;background-color:' . mankai_portal_email_css_value( $accent ) . ';">' . mankai_portal_email_layout_eol( $rc );
		$out .= $i3 . '<a href="' . $href . '" style="display:' . ( $full ? 'block;text-align:center;' : 'inline-block;' ) . 'padding:' . mankai_portal_email_layout_tk( $rc, 'space.cta_pad' ) . ';font-size:' . mankai_portal_email_layout_tk( $rc, 'size.body' ) . 'px;font-weight:' . mankai_portal_email_layout_tk( $rc, 'weight.emphasis' ) . ';color:' . mankai_portal_email_layout_tk( $rc, 'accent.ink' ) . ';text-decoration:none;border-radius:' . $radius . 'px;background-color:' . mankai_portal_email_css_value( $accent ) . ';">' . esc_html( $label ) . '</a>' . mankai_portal_email_layout_eol( $rc );
	}

	$out .= $i2 . '</td>' . mankai_portal_email_layout_eol( $rc );
	$out .= $i1 . '</tr>' . mankai_portal_email_layout_eol( $rc );
	$out .= $i0 . '</table>' . mankai_portal_email_layout_eol( $rc );

	return $out;
}

/**
 * Sign-off (`closing_text`).
 *
 * @param array<string, mixed> $block  Block.
 * @param array<string, mixed> $rc     Render context.
 * @param string               $indent Base indent.
 * @return string
 */
function mankai_portal_email_layout_block_sign( array $block, array $rc, $indent ) {
	$ctx     = isset( $rc['context'] ) && is_array( $rc['context'] ) ? $rc['context'] : array();
	$closing = (string) ( $rc['closing_text'] ?? '' );
	if ( '' === $closing ) {
		return '';
	}

	if ( ! ( function_exists( 'mankai_portal_email_prose_has_blocks' ) && mankai_portal_email_prose_has_blocks( $closing ) ) ) {
		return $indent . '<p style="font-size:' . mankai_portal_email_layout_tk( $rc, 'size.closing' ) . 'px;line-height:' . mankai_portal_email_layout_tk( $rc, 'leading.body' ) . ';color:' . mankai_portal_email_layout_tk( $rc, 'ink.meta' ) . ';margin:0;"' . mankai_portal_email_slot_attr( 'closing_text', $ctx ) . '>' . $closing . '</p>' . mankai_portal_email_layout_eol( $rc );
	}
	return $indent . '<div style="margin:0;"' . mankai_portal_email_slot_attr( 'closing_text', $ctx ) . '>' . $closing . '</div>' . mankai_portal_email_layout_eol( $rc );
}

/**
 * An explicit hero block: the session-type image, or an uploaded one.
 *
 * @param array<string, mixed> $block  Block.
 * @param array<string, mixed> $rc     Render context.
 * @param string               $indent Base indent.
 * @return string
 */
function mankai_portal_email_layout_block_hero( array $block, array $rc, $indent ) {
	$tokens = isset( $rc['tokens'] ) && is_array( $rc['tokens'] ) ? $rc['tokens'] : array();
	$source = (string) mankai_portal_email_layout_prop( $block, 'source', 'session_type' );
	$max_h  = (int) mankai_portal_email_layout_prop( $block, 'max_h', (int) mankai_portal_email_layout_tk( $rc, 'hero.max_h' ) );

	$url = '';
	$alt = '';

	if ( 'upload' === $source ) {
		$id = (int) mankai_portal_email_layout_prop( $block, 'attachment_id', 0 );
		if ( $id > 0 && function_exists( 'wp_get_attachment_image_url' ) ) {
			$candidate = (string) wp_get_attachment_image_url( $id, 'large' );
			// Never emit a private-media URL or a placeholder (MEDIA_CONTRACT).
			if ( '' !== $candidate
				&& function_exists( 'mankai_portal_email_hero_url_is_public_uploads' )
				&& mankai_portal_email_hero_url_is_public_uploads( $candidate )
				&& function_exists( 'mankai_portal_email_hero_attachment_is_private' )
				&& ! mankai_portal_email_hero_attachment_is_private( $id ) ) {
				$url = $candidate;
				$alt = function_exists( 'get_post_meta' ) ? (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) : '';
			}
		}
		if ( '' === trim( $alt ) ) {
			$url = '';
		}
	} else {
		$ctx  = isset( $rc['context'] ) && is_array( $rc['context'] ) ? $rc['context'] : array();
		$hero = array();
		if ( '' !== (string) ( $rc['event_key'] ?? '' ) && function_exists( 'mankai_portal_email_resolve_hero_image' ) ) {
			$hero = mankai_portal_email_resolve_hero_image( (string) $rc['event_key'], $ctx );
		}
		$url = isset( $hero['url'] ) ? (string) $hero['url'] : '';
		$alt = isset( $hero['alt'] ) ? (string) $hero['alt'] : '';
	}

	if ( '' === $url || '' === trim( $alt ) ) {
		return '';
	}

	return $indent . mankai_portal_email_layout_hero_table( $url, $alt, $max_h, $tokens ) . mankai_portal_email_layout_eol( $rc );
}

/*
-------------------------------------------------------------------------
 * Layout blocks — identical in every email
 * ----------------------------------------------------------------------
 */

/**
 * `head` / `text`: studio prose that is the same in every email.
 *
 * @param array<string, mixed> $block  Block.
 * @param array<string, mixed> $rc     Render context.
 * @param string               $indent Base indent.
 * @param string               $type   'head' or 'text'.
 * @return string
 */
function mankai_portal_email_layout_block_prose( array $block, array $rc, $indent, $type ) {
	$html = (string) mankai_portal_email_layout_prop( $block, 'html', '' );
	if ( function_exists( 'mankai_portal_email_sanitize_prose_html' ) ) {
		$html = mankai_portal_email_sanitize_prose_html( $html );
	}
	// Tags are filled after the prose was sanitized, with HTML-escaped values, as the greeting is.
	$html = mankai_portal_email_events_replace_merge_tags( $html, (array) ( $rc['merge_html'] ?? array() ) );
	if ( '' === trim( wp_strip_all_tags( $html ) ) && false === strpos( $html, '<img' ) ) {
		return '';
	}

	$tokens = isset( $rc['tokens'] ) && is_array( $rc['tokens'] ) ? $rc['tokens'] : array();
	$slot   = ( 'head' === $type ) ? 'greeting' : 'body_text';
	if ( function_exists( 'mankai_portal_email_inline_prose_styles' ) ) {
		$html = mankai_portal_email_inline_prose_styles( $html, $tokens, $slot );
	}

	if ( 'head' === $type ) {
		$head_font = '';
		if ( mankai_portal_email_layout_tk( $rc, 'font.head_stack' ) !== mankai_portal_email_layout_tk( $rc, 'font.body_stack' ) ) {
			$head_font = 'font-family:' . mankai_portal_email_layout_tk( $rc, 'font.head_stack' ) . ';line-height:' . mankai_portal_email_layout_tk( $rc, 'leading.head' ) . ';';
		}
		$style = 'font-size:' . mankai_portal_email_layout_tk( $rc, 'size.h1' ) . 'px;font-weight:' . mankai_portal_email_layout_tk( $rc, 'weight.head' ) . ';color:' . mankai_portal_email_layout_tk( $rc, 'ink.strong' ) . ';margin:0 0 ' . mankai_portal_email_layout_tk( $rc, 'space.greet_mb' ) . ';' . $head_font;
	} else {
		$style = 'font-size:' . mankai_portal_email_layout_tk( $rc, 'size.body' ) . 'px;line-height:' . mankai_portal_email_layout_tk( $rc, 'leading.body' ) . ';color:' . mankai_portal_email_layout_tk( $rc, 'ink.body' ) . ';margin:0 0 ' . mankai_portal_email_layout_tk( $rc, 'space.block_gap' ) . 'px;';
	}

	return $indent . '<div style="' . $style . '">' . $html . '</div>' . mankai_portal_email_layout_eol( $rc );
}

/**
 * `img`: a fixed image, the same in every email.
 *
 * @param array<string, mixed> $block  Block.
 * @param array<string, mixed> $rc     Render context.
 * @param string               $indent Base indent.
 * @return string
 */
function mankai_portal_email_layout_block_img( array $block, array $rc, $indent ) {
	$id = (int) mankai_portal_email_layout_prop( $block, 'attachment_id', 0 );
	if ( $id < 1 || ! function_exists( 'wp_get_attachment_image_url' ) ) {
		return '';
	}
	$url = (string) wp_get_attachment_image_url( $id, 'large' );
	if ( '' === $url
		|| ! function_exists( 'mankai_portal_email_hero_url_is_public_uploads' )
		|| ! mankai_portal_email_hero_url_is_public_uploads( $url )
		|| ( function_exists( 'mankai_portal_email_hero_attachment_is_private' ) && mankai_portal_email_hero_attachment_is_private( $id ) ) ) {
		return '';
	}

	$alt   = mankai_portal_email_events_replace_merge_tags( (string) mankai_portal_email_layout_prop( $block, 'alt', '' ), (array) ( $rc['merge_raw'] ?? array() ) );
	$max_h = (int) mankai_portal_email_layout_prop( $block, 'max_h', 220 );
	$max_w = (int) mankai_portal_email_layout_tk( $rc, 'width.card' );
	$gap   = mankai_portal_email_layout_tk( $rc, 'space.block_gap' );
	$align = (string) mankai_portal_email_layout_prop( $block, 'align', 'left' );

	$img = '<img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" style="display:block;max-width:100%;width:auto;height:auto;max-height:' . $max_h . 'px;border:0;outline:none;" />';
	$td  = '<td align="' . esc_attr( $align ) . '">' . $img . '</td>';

	return $indent . '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 ' . $gap . 'px;max-width:' . $max_w . 'px;"><tr>' . $td . '</tr></table>' . mankai_portal_email_layout_eol( $rc );
}

/**
 * `div`: a hairline rule.
 *
 * @param array<string, mixed> $block  Block.
 * @param array<string, mixed> $rc     Render context.
 * @param string               $indent Base indent.
 * @return string
 */
function mankai_portal_email_layout_block_divider( array $block, array $rc, $indent ) {
	$gap  = mankai_portal_email_layout_tk( $rc, 'space.block_gap' );
	$hair = mankai_portal_email_layout_tk( $rc, 'surface.hairline' );
	return $indent . '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 ' . $gap . 'px;"><tr><td style="border-top:1px solid ' . $hair . ';font-size:0;line-height:0;height:1px;">&nbsp;</td></tr></table>' . mankai_portal_email_layout_eol( $rc );
}

/**
 * `space`: vertical air.
 *
 * @param array<string, mixed> $block  Block.
 * @param array<string, mixed> $rc     Render context.
 * @param string               $indent Base indent.
 * @return string
 */
function mankai_portal_email_layout_block_space( array $block, array $rc, $indent ) {
	$sizes = array(
		's' => 8,
		'm' => 16,
		'l' => 32,
	);
	$size  = (string) mankai_portal_email_layout_prop( $block, 'size', 'm' );
	$h     = isset( $sizes[ $size ] ) ? $sizes[ $size ] : 16;
	return $indent . '<table width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td height="' . $h . '" style="font-size:0;line-height:0;height:' . $h . 'px;">&nbsp;</td></tr></table>' . mankai_portal_email_layout_eol( $rc );
}

/**
 * `cols`: two columns, stacking on mobile via the ee-col class.
 *
 * One nesting level, enforced here as well as on save: a `cols` inside a
 * `cols` is skipped on render.
 *
 * @param array<string, mixed> $block  Block.
 * @param array<string, mixed> $rc     Render context.
 * @param string               $indent Base indent.
 * @return string
 */
function mankai_portal_email_layout_block_cols( array $block, array $rc, $indent ) {
	$children = isset( $block['children'] ) && is_array( $block['children'] ) ? array_values( $block['children'] ) : array();
	$left     = isset( $children[0] ) && is_array( $children[0] ) ? $children[0] : array();
	$right    = isset( $children[1] ) && is_array( $children[1] ) ? $children[1] : array();

	$split = (string) mankai_portal_email_layout_prop( $block, 'split', '50' );
	$map   = array(
		'50' => array( 50, 50 ),
		'60' => array( 60, 40 ),
		'40' => array( 40, 60 ),
	);
	$w     = isset( $map[ $split ] ) ? $map[ $split ] : $map['50'];

	$i0 = $indent;
	$i1 = $indent . '  ';
	$i2 = $indent . '    ';
	$i3 = $indent . '      ';

	$cells = '';
	foreach ( array( array( $left, $w[0] ), array( $right, $w[1] ) ) as $col ) {
		$inner = '';
		foreach ( $col[0] as $child ) {
			if ( ! is_array( $child ) ) {
				continue;
			}
			// One nesting level: a nested `cols` never renders.
			if ( 'cols' === (string) ( $child['type'] ?? '' ) ) {
				continue;
			}
			$inner .= mankai_portal_email_layout_block_markup( $child, $rc, $i3 );
		}
		$cells .= $i2 . '<td class="ee-col" width="' . (int) $col[1] . '%" valign="top" style="width:' . (int) $col[1] . '%;padding:0;">' . mankai_portal_email_layout_eol( $rc );
		$cells .= $inner;
		$cells .= $i2 . '</td>' . mankai_portal_email_layout_eol( $rc );
	}

	$gap  = mankai_portal_email_layout_tk( $rc, 'space.block_gap' );
	$out  = $i0 . '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 ' . $gap . 'px;"><tr>' . mankai_portal_email_layout_eol( $rc );
	$out .= $cells;
	$out .= $i1 . '</tr></table>' . mankai_portal_email_layout_eol( $rc );

	return $out;
}
