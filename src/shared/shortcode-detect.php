<?php
/**
 * Precise shortcode-call detection for stored content.
 *
 * Audit A2-10. Several surfaces decide whether a page "is ours" by looking for
 * one of our shortcodes in `post_content` or in a page builder's serialised
 * data. Those tests used `stripos( $text, '[' . $tag )` - and, for
 * `_elementor_data`, the BARE tag name anywhere in the JSON. Both match text
 * that merely mentions a shortcode rather than calling it: a documentation
 * page, a code sample, an escaped `[[mankai_dashboard]]` that WordPress renders as
 * literal text, a CSS class, or an image named `mankai_dashboard.jpg`.
 *
 * A false positive is not cosmetic. It triggers the portal theme-stripper, and
 * the host theme loses every one of its own stylesheets.
 *
 * This lives in shared/ rather than in the enqueue file that first needed it
 * because it is a pure string predicate with no WordPress dependency, so it is
 * callable - and testable - anywhere, with no hooks and no side effects.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_portal_text_has_shortcode_call' ) ) {
	/**
	 * Whether $text contains a real `[tag …]` call, not just the tag's name.
	 *
	 * A genuine call is the tag name followed by a delimiter (`]`, whitespace,
	 * or a self-closing slash), with the opening bracket not doubled - `[[tag]]`
	 * is WordPress's own escape for "print this literally, do not run it".
	 *
	 * Note this deliberately does NOT replace has_shortcode(). That remains the
	 * first test wherever it is available; this covers the cases has_shortcode()
	 * cannot see, such as a builder's serialised payload, and the window before
	 * a tag has been registered.
	 *
	 * @param string $text Content or serialised builder data.
	 * @param string $tag  Shortcode tag.
	 * @return bool
	 */
	function mankai_portal_text_has_shortcode_call( $text, $tag ) {
		$text = (string) $text;
		$tag  = (string) $tag;
		if ( '' === $text || '' === $tag ) {
			return false;
		}
		$pattern = '/(?<!\[)\[' . preg_quote( $tag, '/' ) . '(?=[\s\]\/])/i';
		return 1 === preg_match( $pattern, $text );
	}
}
