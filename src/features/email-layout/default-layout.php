<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email layout builder — the shipped default layout.
 *
 * [ELB-A] This is the parity target. It is a faithful reproduction of today's
 * card body: greeting, message, detail rows, what-happens-next, button,
 * sign-off, on the `classic` theme. Rendered through renderer.php it must
 * reproduce the body region of `mankai_portal_email_build_html()` byte for byte
 * for all 43 registered events.
 *
 * Every block ships with an EMPTY props array on purpose. An absent prop means
 * "take it from the resolved style tokens", which is exactly what the old
 * template did (`rows.style`, `button.fill`, `button.width`, `hero.position`
 * all came from the palette). The moment a prop is written here the block
 * stops following the palette and parity breaks.
 *
 * `frag` is not listed: it is a system segment emitted by the renderer right
 * after `msg` (see schema.php). `hero` is not listed either — the `greet`
 * block carries the existing token-driven hero rules from style-hero.php, so
 * that a studio who never opens the builder keeps today's hero behaviour.
 */

/**
 * The shipped default layout.
 *
 * @return array<string, mixed>
 */
function mankai_portal_email_layout_default() {
	return array(
		'version'  => MANKAI_PORTAL_EMAIL_LAYOUT_VERSION,
		'theme_id' => 'classic',
		'theme'    => mankai_portal_email_layout_sanitize_theme( mankai_portal_email_layout_classic_tokens() ),
		'blocks'   => array(
			array(
				'id'    => 'b1',
				'type'  => 'greet',
				'props' => array(),
			),
			array(
				'id'    => 'b2',
				'type'  => 'msg',
				'props' => array(),
			),
			array(
				'id'    => 'b3',
				'type'  => 'rows',
				'props' => array(),
			),
			array(
				'id'    => 'b4',
				'type'  => 'next',
				'props' => array(),
			),
			array(
				'id'    => 'b5',
				'type'  => 'cta',
				'props' => array(),
			),
			array(
				'id'    => 'b6',
				'type'  => 'sign',
				'props' => array(),
			),
		),
	);
}
