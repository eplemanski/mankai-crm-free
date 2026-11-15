<?php
/**
 * The custom login page's styles (mankai_portal_login_enqueue() in domain.php): the fonts it enqueues, its
 * stylesheet (assets/css/portal-login.css), and the studio's settings handed to that stylesheet on the
 * page's shell: the button colours and fonts as custom properties, the button shape and form spacing as
 * classes.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The body and heading fonts the settings chose, each only if it is a family the login picker knows
 * (mankai_portal_login_font_catalog()): the names are printed inside a CSS value on a public page.
 * A known family whose files are absent comes back as Montserrat; the saved choice is not touched, so it is
 * drawn again when a later version ships the files.
 *
 * @param array $cfg Login page settings.
 * @return array{0:string,1:string} Body font, heading font; '' for the default.
 */
function mankai_portal_login_chosen_fonts( $cfg ) {
	$catalog = mankai_portal_login_font_catalog();
	$slugs   = mankai_portal_login_font_slugs();
	$out     = array();
	foreach ( array( (string) ( $cfg['font_body'] ?? '' ), (string) ( $cfg['font_heading'] ?? '' ) ) as $family ) {
		if ( isset( $catalog[ $family ] ) && ! isset( $slugs[ $family ] ) ) {
			$family = 'Montserrat';
		}
		$out[] = isset( $slugs[ $family ] ) ? $family : '';
	}
	return $out;
}

/**
 * Enqueue the self-hosted stylesheet of each chosen font family, once per family.
 *
 * @param string $font_body    Body font family (one mankai_portal_login_font_slugs() offers), or ''.
 * @param string $font_heading Heading font family (one it offers), or ''.
 * @return void
 */
function mankai_portal_login_enqueue_fonts( $font_body, $font_heading ) {
	$slugs = mankai_portal_login_font_slugs();
	foreach ( array_unique( array_filter( array( $font_body, $font_heading ) ) ) as $family ) {
		if ( empty( $slugs[ $family ] ) ) {
			continue;
		}
		$slug = $slugs[ $family ];
		$rel  = 'assets/css/foundation/fonts-' . $slug . '.css';
		$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
		if ( ! file_exists( $path ) ) {
			continue;
		}
		wp_enqueue_style(
			'mankai-login-font-' . $slug,
			trailingslashit( MANKAI_PORTAL_URL ) . $rel,
			array(),
			MANKAI_PORTAL_VERSION . '.' . (string) filemtime( $path )
		);
	}
}

/**
 * Enqueue the login page's stylesheet, after WordPress's own login styles.
 *
 * @return void
 */
function mankai_portal_login_enqueue_stylesheet() {
	$rel = 'assets/css/portal-login.css';
	wp_enqueue_style(
		'mankai-login',
		trailingslashit( MANKAI_PORTAL_URL ) . $rel,
		array( 'login' ),
		function_exists( 'mankai_portal_get_asset_version' ) ? mankai_portal_get_asset_version( $rel, MANKAI_PORTAL_VERSION ) : MANKAI_PORTAL_VERSION
	);
}

/**
 * The shell's classes for the saved button shape and form spacing (portal-login.css sizes each).
 *
 * @param array $cfg Login page settings.
 * @return string
 */
function mankai_portal_login_shell_setting_classes( $cfg ) {
	$shape   = sanitize_key( (string) ( $cfg['button_radius'] ?? '' ) );
	$spacing = sanitize_key( (string) ( $cfg['form_spacing'] ?? '' ) );
	$shape   = in_array( $shape, array( 'rounded', 'pill', 'square' ), true ) ? $shape : 'rounded';
	$spacing = in_array( $spacing, array( 'compact', 'comfortable', 'spacious' ), true ) ? $spacing : 'comfortable';
	return 'epl-shell--btn-' . $shape . ' epl-shell--space-' . $spacing;
}

/**
 * Whether white text reads on this colour (at least 3:1, the large-text contrast): the studio's button
 * colour takes white text and can mark links and fields on white; a lighter one takes near-black text.
 *
 * @param string $hex A #rgb or #rrggbb colour.
 * @return bool
 */
function mankai_portal_login_colour_is_dark( $hex ) {
	$hex = ltrim( (string) $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	$luminance = 0.0;
	foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
		$c          = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
		$luminance += $weight * ( $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4 );
	}
	return 1.05 / ( $luminance + 0.05 ) >= 3;
}

/**
 * The shell's custom properties: the button colours and the text on them, the accent for links and
 * fields, and the chosen fonts in front of the default stack (portal-login.css reads them).
 *
 * @param array $cfg Login page settings.
 * @return string Declarations for the shell's style attribute.
 */
function mankai_portal_login_shell_style( $cfg ) {
	$primary = sanitize_hex_color( (string) ( $cfg['color_primary'] ?? '' ) );
	$primary = $primary ? $primary : '#0a0a0a';
	$hover   = sanitize_hex_color( (string) ( $cfg['color_primary_hover'] ?? '' ) );
	$dark    = mankai_portal_login_colour_is_dark( $primary );
	$vars    = array(
		'--epl-primary'       => $primary,
		'--epl-primary-hover' => $hover ? $hover : '#262626',
		'--epl-on-primary'    => $dark ? '#fff' : '#0a0a0a',
		'--epl-accent'        => $dark ? $primary : '#0a0a0a',
	);

	list( $body, $heading ) = mankai_portal_login_chosen_fonts( $cfg );
	if ( '' !== $body ) {
		$vars['--epl-font-body'] = "'" . $body . "', var(--epl-font-stack)";
	}
	if ( '' !== $heading ) {
		$vars['--epl-font-heading'] = "'" . $heading . "', var(--epl-font-body)";
	}

	$style = '';
	foreach ( $vars as $name => $value ) {
		$style .= $name . ':' . $value . ';';
	}
	return $style;
}
