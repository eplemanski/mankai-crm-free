<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Narrow kses + send-time inline styles for greeting / body_text / closing_text.
 *
 * TipTap emits bare <p>, <a>, <strong>, <em>, <br>. Email clients need styles
 * on the tags. This is a fixed map over that tag list, not a general inliner.
 */

/**
 * Allowed tags for the three prose slots.
 *
 * @return array<string, array<string, bool>>
 */
function mankai_portal_email_prose_allowed_html() {
	return array(
		'p'      => array(),
		'br'     => array(),
		'strong' => array(),
		'em'     => array(),
		'a'      => array(
			'href' => true,
		),
	);
}

/**
 * Protocols allowed on prose <a href>.
 *
 * @return string[]
 */
function mankai_portal_email_prose_href_protocols() {
	return array( 'http', 'https', 'mailto' );
}

/**
 * Whether an href is http / https / mailto.
 *
 * @param string $href Raw href.
 * @return bool
 */
function mankai_portal_email_prose_href_is_allowed( $href ) {
	$href = trim( (string) $href );
	if ( '' === $href ) {
		return false;
	}
	if ( preg_match( '/^(javascript|data|vbscript)\s*:/i', $href ) ) {
		return false;
	}
	foreach ( mankai_portal_email_prose_href_protocols() as $proto ) {
		if ( 0 === stripos( $href, $proto . ':' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Strip tags outside the prose allowlist and lock <a href> to http/https/mailto.
 *
 * @param string $html Raw slot HTML.
 * @return string
 */
function mankai_portal_email_sanitize_prose_html( $html ) {
	$html = (string) $html;
	if ( '' === trim( $html ) ) {
		return '';
	}

	if ( function_exists( 'wp_kses' ) ) {
		$html = wp_kses( $html, mankai_portal_email_prose_allowed_html() );
	}

	$html = preg_replace( '/<\/?(script|iframe|object|embed|svg|img|div|span|table|thead|tbody|tr|td|th|h[1-6]|ul|ol|li|blockquote|video|audio|form|style)\b[^>]*>/i', '', (string) $html );
	$html = (string) $html;

	$html = preg_replace_callback(
		'/<a\b([^>]*)>/i',
		static function ( $m ) {
			$attrs = (string) $m[1];
			if ( preg_match( '/\bhref\s*=\s*(["\'])(.*?)\1/i', $attrs, $hm ) ) {
				if ( ! mankai_portal_email_prose_href_is_allowed( $hm[2] ) ) {
					$attrs = (string) preg_replace( '/\s*href\s*=\s*(["\']).*?\1/i', '', $attrs );
				}
			} elseif ( preg_match( '/\bhref\s*=\s*([^\s>]+)/i', $attrs, $hm ) ) {
				if ( ! mankai_portal_email_prose_href_is_allowed( $hm[1] ) ) {
					$attrs = (string) preg_replace( '/\s*href\s*=\s*[^\s>]+/i', '', $attrs );
				}
			}
			return '<a' . $attrs . '>';
		},
		$html
	);

	return (string) $html;
}

/**
 * Token-driven style string for one prose tag in one slot.
 *
 * @param string               $tag    p|a|strong|em.
 * @param array<string, mixed> $tokens Resolved style tokens.
 * @param string               $slot   greeting|body_text|closing_text.
 * @return string
 */
function mankai_portal_email_prose_tag_style( $tag, array $tokens, $slot = 'body_text' ) {
	$tk   = static function ( $key ) use ( $tokens ) {
		return isset( $tokens[ $key ] ) ? (string) $tokens[ $key ] : '';
	};
	$slot = sanitize_key( (string) $slot );
	$tag  = strtolower( (string) $tag );

	if ( 'a' === $tag ) {
		$color = $tk( 'accent' );
		return '' !== $color ? 'color:' . $color . ';text-decoration:underline;' : 'text-decoration:underline;';
	}
	if ( 'strong' === $tag ) {
		$weight = $tk( 'weight.emphasis' );
		$color  = $tk( 'ink.strong' );
		$out    = '';
		if ( '' !== $weight ) {
			$out .= 'font-weight:' . $weight . ';';
		}
		if ( '' !== $color ) {
			$out .= 'color:' . $color . ';';
		}
		return $out;
	}
	if ( 'em' === $tag ) {
		return 'font-style:italic;';
	}
	if ( 'p' !== $tag ) {
		return '';
	}

	if ( 'greeting' === $slot ) {
		$out = 'font-size:' . $tk( 'size.h1' ) . 'px;font-weight:' . $tk( 'weight.head' ) . ';color:' . $tk( 'ink.strong' ) . ';margin:0 0 ' . $tk( 'space.greet_mb' ) . ';';
		if ( $tk( 'font.head_stack' ) !== $tk( 'font.body_stack' ) && '' !== $tk( 'font.head_stack' ) ) {
			$out .= 'font-family:' . $tk( 'font.head_stack' ) . ';line-height:' . $tk( 'leading.head' ) . ';';
		}
		return $out;
	}
	if ( 'closing_text' === $slot ) {
		return 'font-size:' . $tk( 'size.closing' ) . 'px;line-height:' . $tk( 'leading.body' ) . ';color:' . $tk( 'ink.meta' ) . ';margin:0;';
	}

	return 'font-size:' . $tk( 'size.body' ) . 'px;line-height:' . $tk( 'leading.body' ) . ';color:' . $tk( 'ink.body' ) . ';margin:0 0 ' . $tk( 'space.block_gap' ) . 'px;';
}

/**
 * Apply the fixed tag-to-style map. Leaves plain text untouched.
 *
 * @param string               $html   Sanitized slot HTML.
 * @param array<string, mixed> $tokens Resolved style tokens.
 * @param string               $slot   greeting|body_text|closing_text.
 * @return string
 */
function mankai_portal_email_inline_prose_styles( $html, $tokens, $slot = 'body_text' ) {
	$html = (string) $html;
	if ( '' === trim( $html ) || ! is_array( $tokens ) ) {
		return $html;
	}

	foreach ( array( 'p', 'a', 'strong', 'em' ) as $tag ) {
		$style = mankai_portal_email_prose_tag_style( $tag, $tokens, $slot );
		if ( '' === $style ) {
			continue;
		}
		$html = preg_replace_callback(
			'/<(' . $tag . ')\b([^>]*)>/i',
			static function ( $m ) use ( $style ) {
				$name  = $m[1];
				$attrs = $m[2];
				if ( preg_match( '/\sstyle\s*=\s*(["\'])(.*?)\1/i', $attrs, $sm ) ) {
					$attrs = preg_replace( '/\sstyle\s*=\s*(["\']).*?\1/i', '', $attrs );
					$style = rtrim( (string) $sm[2], ';' ) . ';' . $style;
				}
				$safe = htmlspecialchars( $style, ENT_QUOTES, 'UTF-8' );
				return '<' . $name . $attrs . ' style="' . $safe . '">';
			},
			(string) $html
		);
		$html = (string) $html;
	}

	return $html;
}

/**
 * Whether slot HTML already contains block tags (do not wrap in another <p>).
 *
 * @param string $html Slot HTML after inline.
 * @return bool
 */
function mankai_portal_email_prose_has_blocks( $html ) {
	return (bool) preg_match( '/<(p|ul|ol|li)\b/i', (string) $html );
}
