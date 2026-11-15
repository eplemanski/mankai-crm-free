<?php
/**
 * The one list of tags and attributes the plugin's ready-made markup may print, and the one function that prints it.
 *
 * Messages, the client portal pages, the phone app, the guided chat settings and the Elementor widgets build their
 * markup as strings with every value escaped inside them. Where such a string is printed it passes wp_kses() with
 * the base list below, or with the base plus the few tags one area really needs on top (the portal's quote and
 * invoice sheet frame, the phone's post content). Scripts, styles and event handlers are on no list.
 *
 * wp_kses() matches attribute names in lower case and knows only `data-*` as a wildcard, so every aria attribute
 * is named one by one.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The attributes any allowed tag may carry.
 *
 * @return array<string, bool>
 */
function mankai_portal_ui_markup_global_attrs() {
	$global = array(
		'class'    => true,
		'id'       => true,
		'style'    => true,
		'role'     => true,
		'title'    => true,
		'hidden'   => true,
		'tabindex' => true,
		'lang'     => true,
		'dir'      => true,
		'data-*'   => true,
	);
	$aria   = array( 'activedescendant', 'atomic', 'autocomplete', 'busy', 'checked', 'controls', 'current', 'describedby', 'details', 'disabled', 'expanded', 'haspopup', 'hidden', 'invalid', 'keyshortcuts', 'label', 'labelledby', 'level', 'live', 'modal', 'multiselectable', 'orientation', 'posinset', 'pressed', 'readonly', 'relevant', 'required', 'roledescription', 'selected', 'setsize', 'sort', 'valuemax', 'valuemin', 'valuenow', 'valuetext' );
	foreach ( $aria as $name ) {
		$global[ 'aria-' . $name ] = true;
	}
	return $global;
}

/**
 * The structure, text, list, table, link and image tags.
 *
 * @return array<string, array<string, bool>>
 */
function mankai_portal_ui_markup_text_tags() {
	$tags = array();
	foreach ( array( 'address', 'article', 'aside', 'b', 'br', 'caption', 'cite', 'dd', 'div', 'dl', 'dt', 'em', 'figcaption', 'figure', 'footer', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'i', 'li', 'mark', 'nav', 'p', 'picture', 'q', 'section', 'small', 'span', 'strong', 'sub', 'summary', 'sup', 'table', 'tbody', 'tfoot', 'thead', 'tr', 'ul' ) as $tag ) {
		$tags[ $tag ] = array();
	}
	$tags['ol']         = array(
		'start'    => true,
		'reversed' => true,
	);
	$tags['blockquote'] = array( 'cite' => true );
	$tags['details']    = array( 'open' => true );
	$tags['time']       = array( 'datetime' => true );
	$tags['th']         = array(
		'scope'   => true,
		'colspan' => true,
		'rowspan' => true,
	);
	$tags['td']         = array(
		'colspan' => true,
		'rowspan' => true,
	);
	$tags['a']          = array(
		'href'     => true,
		'target'   => true,
		'rel'      => true,
		'download' => true,
	);
	$tags['img']        = array(
		'src'           => true,
		'srcset'        => true,
		'sizes'         => true,
		'alt'           => true,
		'width'         => true,
		'height'        => true,
		'loading'       => true,
		'decoding'      => true,
		'fetchpriority' => true,
	);
	$tags['source']     = array(
		'srcset' => true,
		'sizes'  => true,
		'media'  => true,
		'type'   => true,
	);
	return $tags;
}

/**
 * The form tags.
 *
 * @return array<string, array<string, bool>>
 */
function mankai_portal_ui_markup_form_tags() {
	$field = array(
		'name'         => true,
		'value'        => true,
		'form'         => true,
		'disabled'     => true,
		'required'     => true,
		'readonly'     => true,
		'autofocus'    => true,
		'autocomplete' => true,
		'placeholder'  => true,
	);
	return array(
		'form'     => array(
			'action'         => true,
			'method'         => true,
			'enctype'        => true,
			'novalidate'     => true,
			'target'         => true,
			'autocomplete'   => true,
			'accept-charset' => true,
		),
		'fieldset' => array( 'disabled' => true ),
		'legend'   => array(),
		'label'    => array( 'for' => true ),
		'button'   => $field + array( 'type' => true ),
		'input'    => $field + array(
			'type'         => true,
			'checked'      => true,
			'accept'       => true,
			'multiple'     => true,
			'min'          => true,
			'max'          => true,
			'step'         => true,
			'minlength'    => true,
			'maxlength'    => true,
			'pattern'      => true,
			'size'         => true,
			'inputmode'    => true,
			'spellcheck'   => true,
			'list'         => true,
			'capture'      => true,
			'enterkeyhint' => true,
		),
		'textarea' => $field + array(
			'rows'      => true,
			'cols'      => true,
			'minlength' => true,
			'maxlength' => true,
			'wrap'      => true,
		),
		'select'   => $field + array(
			'multiple' => true,
			'size'     => true,
		),
		'option'   => array(
			'value'    => true,
			'selected' => true,
			'disabled' => true,
			'label'    => true,
		),
		'optgroup' => array(
			'label'    => true,
			'disabled' => true,
		),
	);
}

/**
 * The inline SVG tags (icons).
 *
 * @return array<string, array<string, bool>>
 */
function mankai_portal_ui_markup_svg_tags() {
	// Every drawing tag takes the paint and box attributes (the Elementor renderers put the root's on its parts).
	$shape = array(
		'width'               => true,
		'height'              => true,
		'viewbox'             => true,
		'xmlns'               => true,
		'focusable'           => true,
		'preserveaspectratio' => true,
		'fill'                => true,
		'stroke'              => true,
		'stroke-width'        => true,
		'stroke-linecap'      => true,
		'stroke-linejoin'     => true,
		'stroke-dasharray'    => true,
		'stroke-miterlimit'   => true,
		'fill-rule'           => true,
		'clip-rule'           => true,
		'transform'           => true,
		'opacity'             => true,
	);
	return array(
		'svg'      => $shape,
		'g'        => $shape,
		'path'     => $shape + array( 'd' => true ),
		'polyline' => $shape + array( 'points' => true ),
		'polygon'  => $shape + array( 'points' => true ),
		'circle'   => $shape + array(
			'cx' => true,
			'cy' => true,
			'r'  => true,
		),
		'ellipse'  => $shape + array(
			'cx' => true,
			'cy' => true,
			'rx' => true,
			'ry' => true,
		),
		'rect'     => $shape + array(
			'x'  => true,
			'y'  => true,
			'rx' => true,
			'ry' => true,
		),
		'line'     => $shape + array(
			'x1' => true,
			'y1' => true,
			'x2' => true,
			'y2' => true,
		),
	);
}

/**
 * The shared base: every tag the plugin's ready-made markup uses, each with the global attributes.
 *
 * @return array<string, array<string, bool>>
 */
function mankai_portal_ui_markup_base_html() {
	static $base = null;
	if ( null === $base ) {
		$global = mankai_portal_ui_markup_global_attrs();
		$base   = array();
		foreach ( array_merge( mankai_portal_ui_markup_text_tags(), mankai_portal_ui_markup_form_tags(), mankai_portal_ui_markup_svg_tags() ) as $tag => $attrs ) {
			$base[ $tag ] = array_merge( $attrs, $global );
		}
	}
	return $base;
}

/**
 * The base list with an area's own additions merged in, tag by tag.
 *
 * @param array<string, array<string, bool>> $additions Tags (with their attributes) an area prints that the base lacks.
 * @return array<string, array<string, bool>>
 */
function mankai_portal_ui_markup_with( array $additions ) {
	$allowed = mankai_portal_ui_markup_base_html();
	$global  = mankai_portal_ui_markup_global_attrs();
	foreach ( $additions as $tag => $attrs ) {
		$known           = isset( $allowed[ $tag ] ) ? $allowed[ $tag ] : array();
		$allowed[ $tag ] = array_merge( $known, is_array( $attrs ) ? $attrs : array(), $global );
	}
	return $allowed;
}

/**
 * One sentence of server-made markup inside the browser-drawn screens' data (src/app/shapes.php, mankai_app_html()):
 * an Activity line or the Overview's Activity card. Narrower than the base on purpose: a few inline tags, and a link
 * with its address only, which mankai_app_html() then keeps only when it points at this site (any other attribute
 * would let a link slip past that check).
 *
 * @return array<string, array<string, bool>>
 */
function mankai_portal_ui_markup_sentence_html() {
	return array(
		'strong' => array(),
		'em'     => array(),
		'a'      => array( 'href' => true ),
		'span'   => array( 'class' => true ),
		'br'     => array(),
	);
}

/**
 * The client portal's quote and invoice pages: the base plus the sheet's frame.
 *
 * @return array<string, array<string, bool>>
 */
function mankai_portal_ui_markup_allowed_html() {
	return mankai_portal_ui_markup_with(
		array(
			'iframe' => array(
				'src'     => true,
				'srcdoc'  => true,
				'sandbox' => true,
				'width'   => true,
				'height'  => true,
				'loading' => true,
			),
		)
	);
}

/**
 * Print ready-made markup, limited to an allowlist (the portal pages' list when none is given).
 *
 * @param string                                  $html    Markup with its values already escaped.
 * @param array<string, array<string, bool>>|null $allowed The area's list (the base or the base with additions).
 * @return void
 */
function mankai_portal_print_ui_markup( $html, $allowed = null ) {
	add_filter( 'safe_style_css', 'mankai_portal_ui_markup_safe_styles' );
	echo wp_kses( (string) $html, is_array( $allowed ) ? $allowed : mankai_portal_ui_markup_allowed_html() );
	remove_filter( 'safe_style_css', 'mankai_portal_ui_markup_safe_styles' );
}

/**
 * The inline style properties the markup uses that WordPress does not list as safe: the composer hides its file
 * input with clip(), and the Elementor renderers set CSS variables, positions and sizes.
 *
 * @param string[] $properties Safe style properties.
 * @return string[]
 */
function mankai_portal_ui_markup_safe_styles( $properties ) {
	return array_merge( (array) $properties, array( 'clip', '--*', 'position', 'left', 'top', 'overflow', 'height', 'width' ) );
}
