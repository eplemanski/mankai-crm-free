<?php
/**
 * Theme chrome around the plugin's own public pages.
 *
 * The `/book/` services page opens and closes the host theme's header and
 * footer with these, on a classic theme (get_header / get_footer) and on a
 * block theme (the header and footer template parts).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Whether plugin-owned pages should print the block-theme header/footer parts.
 *
 * Classic themes keep get_header()/get_footer(). Block themes have no
 * header.php, so get_header() falls back to theme-compat and drops the
 * visitor-facing navigation.
 *
 * @return bool
 */
function mankai_website_chrome_uses_block_theme() {
	$use = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme()
		&& function_exists( 'block_template_part' );
	if ( function_exists( 'apply_filters' ) ) {
		return (bool) apply_filters( 'mankai_website_chrome_uses_block_theme', $use );
	}
	return $use;
}

/**
 * Header template-part slug the host uses on ordinary pages.
 *
 * Some block themes register a hero as `header` and a nav bar as `minimal`.
 * Match `page` / `single` so CRM views get the same chrome as inner pages.
 *
 * @return string
 */
function mankai_website_chrome_block_header_slug() {
	$slug = 'header';
	if ( function_exists( 'get_block_template' ) && function_exists( 'wp_get_theme' ) ) {
		$theme = wp_get_theme();
		$sheet = is_object( $theme ) && method_exists( $theme, 'get_stylesheet' )
			? (string) $theme->get_stylesheet()
			: '';
		if ( '' !== $sheet ) {
			foreach ( array( 'page', 'single' ) as $name ) {
				$tpl = get_block_template( $sheet . '//' . $name, 'wp_template' );
				if ( ! is_object( $tpl ) || empty( $tpl->content ) ) {
					continue;
				}
				if ( preg_match( '/<!--\s*wp:template-part\s+\{[^}]*"slug"\s*:\s*"([^"]+)"/', (string) $tpl->content, $match ) ) {
					$candidate = (string) $match[1];
					if ( '' !== $candidate && 'footer' !== $candidate ) {
						$slug = $candidate;
						break;
					}
				}
			}
		}
	}
	if ( function_exists( 'apply_filters' ) ) {
		return (string) apply_filters( 'mankai_website_chrome_block_header_slug', $slug );
	}
	return $slug;
}

/**
 * Open the host theme's chrome around a plugin-owned page.
 *
 * @return void
 */
function mankai_website_chrome_open() {
	if ( mankai_website_chrome_uses_block_theme() ) {
		echo '<!DOCTYPE html>';
		echo '<html ';
		if ( function_exists( 'language_attributes' ) ) {
			language_attributes();
		}
		echo '>';
		echo '<head>';
		$charset = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'charset' ) : 'UTF-8';
		if ( '' === $charset ) {
			$charset = 'UTF-8';
		}
		echo '<meta charset="' . esc_attr( $charset ) . '" />';
		if ( function_exists( 'wp_head' ) ) {
			wp_head();
		}
		echo '</head>';
		echo '<body ';
		if ( function_exists( 'body_class' ) ) {
			body_class();
		}
		echo '>';
		if ( function_exists( 'wp_body_open' ) ) {
			wp_body_open();
		}
		echo '<div class="wp-site-blocks">';
		block_template_part( mankai_website_chrome_block_header_slug() );
		mankai_website_chrome_print_block_support_styles();
		return;
	}
	if ( function_exists( 'get_header' ) ) {
		get_header();
	}
}

/**
 * Close the host theme's chrome around a plugin-owned page.
 *
 * @return void
 */
function mankai_website_chrome_close() {
	if ( mankai_website_chrome_uses_block_theme() ) {
		block_template_part( 'footer' );
		mankai_website_chrome_print_block_support_styles();
		echo '</div>';
		if ( function_exists( 'wp_footer' ) ) {
			wp_footer();
		}
		echo '</body></html>';
		return;
	}
	if ( function_exists( 'get_footer' ) ) {
		get_footer();
	}
}

/**
 * Print Style Engine rules collected while rendering theme template parts.
 *
 * `block_template_part()` runs after `wp_head()`, so header flex justification
 * (center the site title and nav) never reaches `core-block-supports-inline-css`
 * unless we flush it here.
 *
 * @return void
 */
function mankai_website_chrome_print_block_support_styles() {
	if ( ! function_exists( 'wp_style_engine_get_stylesheet_from_context' ) ) {
		return;
	}
	$css = trim( (string) wp_style_engine_get_stylesheet_from_context( 'block-supports' ) );
	if ( '' === $css ) {
		return;
	}
	static $printed = '';
	if ( $css === $printed ) {
		return;
	}
	$delta = $css;
	if ( '' !== $printed && 0 === strpos( $css, $printed ) ) {
		$delta = substr( $css, strlen( $printed ) );
	}
	$printed = $css;
	if ( '' === trim( $delta ) ) {
		return;
	}
	static $i = 0;
	++$i;
	mankai_portal_print_inline_style( 'mankai-owned-view-block-supports-' . (int) $i, $delta );
}
