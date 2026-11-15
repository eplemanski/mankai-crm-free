<?php
/**
 * Settings pages: the one set of cards, rows and controls every Settings page
 * is built from (assets/css/surfaces/settings-kit.css).
 *
 * A page is a column of cards. A card has a colored icon, a title, an optional
 * line under it and an optional control on the right of its header (an on/off
 * switch for a card that is a feature). Its body is a list of rows: the words
 * on the left, the control on the right, or under the words when the control
 * needs the width. Every on/off setting is a switch, every "pick one" is a set
 * of option cards, and every field is the same bordered box, with its unit or
 * its button (Copy, Upload, Send a test) inside it.
 *
 * Nothing here posts or saves; field names are the caller's.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/settings-nodes.php';
require_once __DIR__ . '/settings-nodes-drawers.php';

/**
 * Escaped HTML attributes from a name => value map.
 *
 * True prints the bare attribute, false and null leave it out.
 *
 * @param array<string,mixed> $attrs Attributes.
 * @return string Leading-space attribute string.
 */
function mankai_settings_attrs( array $attrs ) {
	$out = '';
	foreach ( $attrs as $name => $value ) {
		$name = preg_replace( '/[^a-zA-Z0-9_:\-]/', '', (string) $name );
		if ( '' === $name || null === $value || false === $value ) {
			continue;
		}
		$out .= true === $value ? ' ' . $name : ' ' . $name . '="' . esc_attr( (string) $value ) . '"';
	}
	return $out;
}

/**
 * Inner SVG markup for a card icon (24px grid, drawn in currentColor).
 *
 * @param string $key Icon key.
 * @return string
 */
function mankai_settings_icon_paths( $key ) {
	$map = array(
		'studio'   => '<path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 21v-6h6v6"/>',
		'image'    => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/>',
		'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
		'link'     => '<path d="M10 13a5 5 0 007.54.54l3-3a5 5 0 00-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 00-7.54-.54l-3 3a5 5 0 007.07 7.07l1.71-1.71"/>',
		'users'    => '<path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/>',
		'lock'     => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/>',
		'menu'     => '<path d="M3 6h18M3 12h18M3 18h18"/>',
		'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
		'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/>',
		'sun'      => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/>',
		'invoice'  => '<path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><path d="M14 2v6h6M9 13h6M9 17h4"/>',
		'quote'    => '<path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="M9 12h6M9 16h4"/>',
		'layers'   => '<path d="M12 2l10 5-10 5L2 7l10-5z"/><path d="M2 17l10 5 10-5M2 12l10 5 10-5"/>',
		'percent'  => '<path d="M19 5L5 19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/>',
		'currency' => '<path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/>',
		'card'     => '<rect x="1" y="4" width="22" height="16" rx="2"/><path d="M1 10h22"/>',
		'sync'     => '<path d="M23 4v6h-6M1 20v-6h6"/><path d="M3.51 9a9 9 0 0114.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0020.49 15"/>',
		'shield'   => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
		'droplet'  => '<path d="M12 2.69l5.66 5.66a8 8 0 11-11.31 0z"/>',
		'trending' => '<path d="M23 6l-9.5 9.5-5-5L1 18"/><path d="M17 6h6v6"/>',
		'truck'    => '<rect x="1" y="3" width="15" height="13"/><path d="M16 8h4l3 3v5h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>',
		'mail'     => '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><path d="M22 6l-10 7L2 6"/>',
		'list'     => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
		'chat'     => '<path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/>',
		'moon'     => '<path d="M21 12.79A9 9 0 1111.21 3 7 7 0 0021 12.79z"/>',
		'bell'     => '<path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 01-3.46 0"/>',
		'gift'     => '<path d="M20 12v10H4V12"/><path d="M2 7h20v5H2zM12 22V7"/><path d="M12 7H7.5a2.5 2.5 0 010-5C11 2 12 7 12 7zM12 7h4.5a2.5 2.5 0 000-5C13 2 12 7 12 7z"/>',
		'star'     => '<path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>',
		'send'     => '<path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/>',
		'eye'      => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
		'code'     => '<path d="M16 18l6-6-6-6M8 6l-6 6 6 6"/>',
		'database' => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>',
		'alert'    => '<path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><path d="M12 9v4M12 17h.01"/>',
		'upload'   => '<path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><path d="M17 8l-5-5-5 5M12 3v12"/>',
		'check'    => '<path d="M20 6L9 17l-5-5"/>',
		'info'     => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>',
		'type'     => '<path d="M4 7V4h16v3"/><path d="M9 20h6M12 4v16"/>',
		'search'   => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.35-4.35"/>',
		'globe'    => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10 15.3 15.3 0 014-10z"/>',
		'camera'   => '<path d="M23 19a2 2 0 01-2 2H3a2 2 0 01-2-2V8a2 2 0 012-2h4l2-3h6l2 3h4a2 2 0 012 2z"/><circle cx="12" cy="13" r="4"/>',
		'pin'      => '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/>',
		'tool'     => '<path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/>',
		'layout'   => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/>',
		'footer'   => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 15h18"/>',
		'monitor'  => '<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/>',
		'phone'    => '<rect x="5" y="2" width="14" height="20" rx="2"/><path d="M12 18h.01"/>',
		'zap'      => '<path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/>',
		'share'    => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.59 13.51l6.83 3.98M15.41 6.51l-6.82 3.98"/>',
	);
	return isset( $map[ $key ] ) ? $map[ $key ] : $map['grid'];
}

/**
 * An icon as an inline SVG.
 *
 * @param string $key   Icon key (mankai_settings_icon_paths()).
 * @param string $class Class on the svg.
 * @return string
 */
function mankai_settings_icon( $key, $class = '' ) {
	return '<svg' . mankai_settings_attrs( array( 'class' => $class ? $class : null ) ) . ' viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
		. mankai_settings_icon_paths( $key ) . '</svg>';
}

/**
 * Open a card: icon, title, the line under it, and an optional header control.
 *
 * $args keys:
 * - desc (string): Line under the title.
 * - icon (string): Icon key.
 * - tone (string): blue|green|amber|violet|rose|teal|slate|red.
 * - aside (callable): Prints the header control (a switch, a status pill).
 * - class (string): Extra classes.
 * - hidden (bool): Start hidden (a step a script reveals).
 *
 * @param string              $id    Element id (also the post-save anchor).
 * @param string              $title Title.
 * @param array<string,mixed> $args Options, listed above.
 * @return void
 */
function mankai_settings_card_open( $id, $title, array $args = array() ) {
	$tones = array( 'blue', 'green', 'amber', 'violet', 'rose', 'teal', 'slate', 'red' );
	$tone  = in_array( $args['tone'] ?? '', $tones, true ) ? $args['tone'] : 'blue';
	$class = trim( 'cps-card ' . (string) ( $args['class'] ?? '' ) );
	$desc  = (string) ( $args['desc'] ?? '' );

	echo '<section class="' . esc_attr( $class ) . '" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id . '-title' ) . '"' . ( ! empty( $args['hidden'] ) ? ' hidden' : '' ) . '>';
	echo '<header class="cps-card__head">';
	echo '<span class="cps-card__icon cps-card__icon--' . esc_attr( $tone ) . '">' . mankai_settings_icon( (string) ( $args['icon'] ?? 'grid' ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup from mankai_settings_icon_paths().
	echo '<div class="cps-card__heading">';
	echo '<h2 class="cps-card__title" id="' . esc_attr( $id . '-title' ) . '">' . esc_html( $title ) . '</h2>';
	if ( '' !== $desc ) {
		echo '<p class="cps-card__desc">' . esc_html( $desc ) . '</p>';
	}
	echo '</div>';
	if ( isset( $args['aside'] ) && is_callable( $args['aside'] ) ) {
		echo '<div class="cps-card__aside">';
		call_user_func( $args['aside'] );
		echo '</div>';
	}
	echo '</header>';
	echo '<div class="cps-card__body">';
}

/**
 * Close a card opened with mankai_settings_card_open().
 *
 * @return void
 */
function mankai_settings_card_close() {
	echo '</div></section>';
}

/**
 * Open a row: its words, then the control area (closed by mankai_settings_row_close()).
 *
 * $args keys:
 * - label (string): Label.
 * - hint (string): Line under the label.
 * - for (string): Id of the control the label names ('' prints a span).
 * - stack (bool): Control under the words, full width.
 * - tag (string): Small grey tag after the label, e.g. "Optional".
 * - id (string): Row id.
 * - class (string): Extra classes.
 * - hidden (bool): Start hidden (a row a switch reveals).
 *
 * @param array<string,mixed> $args Options, listed above.
 * @return void
 */
function mankai_settings_row_open( array $args = array() ) {
	$class = 'cps-row' . ( ! empty( $args['stack'] ) ? ' cps-row--stack' : '' );
	$class = trim( $class . ' ' . (string) ( $args['class'] ?? '' ) );
	$for   = (string) ( $args['for'] ?? '' );
	$label = (string) ( $args['label'] ?? '' );
	$hint  = (string) ( $args['hint'] ?? '' );
	$tag   = (string) ( $args['tag'] ?? '' );

	echo '<div' . mankai_settings_attrs( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_settings_attrs() escapes.
		array(
			'class'  => $class,
			'id'     => $args['id'] ?? null,
			'hidden' => ! empty( $args['hidden'] ),
		)
	) . '>';
	if ( '' !== $label || '' !== $hint ) {
		echo '<div class="cps-row__text">';
		if ( '' !== $label ) {
			$tag_html = '' !== $tag ? ' <span class="cps-tag">' . esc_html( $tag ) . '</span>' : '';
			if ( '' !== $for ) {
				echo '<label class="cps-row__label" for="' . esc_attr( $for ) . '">' . esc_html( $label ) . $tag_html . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $tag_html is escaped above.
			} else {
				echo '<span class="cps-row__label">' . esc_html( $label ) . $tag_html . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $tag_html is escaped above.
			}
		}
		if ( '' !== $hint ) {
			echo '<p class="cps-row__hint"' . ( '' !== $for ? ' id="' . esc_attr( $for . '-hint' ) . '"' : '' ) . '>' . esc_html( $hint ) . '</p>';
		}
		echo '</div>';
	}
	echo '<div class="cps-row__control">';
}

/**
 * Close a row opened with mankai_settings_row_open().
 *
 * @return void
 */
function mankai_settings_row_close() {
	echo '</div></div>';
}

/**
 * An on/off switch.
 *
 * $args keys:
 * - id (string): Input id.
 * - value (string): Posted value when on. Default '1'.
 * - off (string|null): Value a hidden input posts when off. Default '0'; null posts nothing.
 * - label (string): Accessible name when no visible label points at it.
 * - tone (string): 'danger' turns it red when on.
 * - attrs (array): Extra input attributes.
 *
 * @param string              $name    Field name.
 * @param bool                $checked On.
 * @param array<string,mixed> $args Options, listed above.
 * @return void
 */
function mankai_settings_switch( $name, $checked, array $args = array() ) {
	$off   = array_key_exists( 'off', $args ) ? $args['off'] : '0';
	$class = 'cps-switch' . ( 'danger' === ( $args['tone'] ?? '' ) ? ' cps-switch--danger' : '' );

	echo '<label class="' . esc_attr( $class ) . '">';
	if ( null !== $off && '' !== (string) $name ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $off ) . '"' . mankai_settings_attrs( array( 'form' => $args['attrs']['form'] ?? null ) ) . ' />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_settings_attrs() escapes.
	}
	$attrs = array_merge(
		array(
			'type'       => 'checkbox',
			'class'      => 'cps-switch__input',
			'role'       => 'switch',
			'id'         => $args['id'] ?? null,
			'name'       => '' !== (string) $name ? $name : null,
			'value'      => (string) ( $args['value'] ?? '1' ),
			'checked'    => (bool) $checked,
			'aria-label' => $args['label'] ?? null,
		),
		(array) ( $args['attrs'] ?? array() )
	);
	echo '<input' . mankai_settings_attrs( $attrs ) . ' />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_settings_attrs() escapes.
	echo '<span class="cps-switch__track" aria-hidden="true"></span>';
	echo '</label>';
}

/**
 * A row whose control is an on/off switch.
 *
 * @param string              $name    Field name.
 * @param bool                $checked On.
 * @param string              $label   Label.
 * @param string              $hint    Line under the label.
 * @param array<string,mixed> $args    mankai_settings_switch() args, plus `row` (mankai_settings_row_open() args).
 * @return void
 */
function mankai_settings_switch_row( $name, $checked, $label, $hint = '', array $args = array() ) {
	mankai_settings_print( array( mankai_settings_n_switch_row( $name, $checked, $label, $hint, $args ) ) );
}

/**
 * A field: a bordered box holding the input, its prefix or unit, and its button.
 *
 * $args keys:
 * - type (string): text|email|url|number|password|textarea.
 * - id (string): Input id.
 * - name (string): Field name ('' for a read-only display).
 * - value (string): Value.
 * - placeholder (string): Placeholder.
 * - prefix (string): Text inside the box before the input ("$", "site.com/").
 * - suffix (string): Text inside the box after the input ("days").
 * - size (string): short|medium|full. Default full.
 * - mono (bool): Monospace (shortcodes, keys).
 * - button (array): A pill button inside the box: label, attrs.
 * - attrs (array): Extra input attributes (min, max, step, readonly, ...).
 * - rows (int): Textarea rows.
 *
 * @param array<string,mixed> $args Options, listed above.
 * @return void
 */
function mankai_settings_input( array $args ) {
	$type  = (string) ( $args['type'] ?? 'text' );
	$size  = in_array( $args['size'] ?? '', array( 'short', 'medium' ), true ) ? $args['size'] : 'full';
	$class = 'cps-ctl cps-ctl--' . $size . ( 'textarea' === $type ? ' cps-ctl--area' : '' ) . ( 'number' === $type ? ' cps-ctl--num' : '' ) . ( ! empty( $args['mono'] ) ? ' cps-ctl--mono' : '' );
	// A web address prefix ("site.com/") runs straight into the slug.
	$class .= '/' === substr( (string) ( $args['prefix'] ?? '' ), -1 ) ? ' cps-ctl--path' : '';
	// Every box shows what goes in it: a number box with no hint of its own shows 0.
	$attrs = array_merge(
		array(
			'class'       => 'cps-ctl__input',
			'id'          => $args['id'] ?? null,
			'name'        => ! empty( $args['name'] ) ? $args['name'] : null,
			'placeholder' => $args['placeholder'] ?? ( 'number' === $type ? '0' : null ),
		),
		(array) ( $args['attrs'] ?? array() )
	);

	echo '<div class="' . esc_attr( $class ) . '">';
	if ( ! empty( $args['prefix'] ) ) {
		echo '<span class="cps-ctl__prefix" aria-hidden="true">' . esc_html( (string) $args['prefix'] ) . '</span>';
	}
	if ( 'textarea' === $type ) {
		$attrs['rows'] = (int) ( $args['rows'] ?? 3 );
		echo '<textarea' . mankai_settings_attrs( $attrs ) . '>' . esc_textarea( (string) ( $args['value'] ?? '' ) ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_settings_attrs() escapes.
	} else {
		$attrs = array_merge(
			array(
				'type'  => $type,
				'value' => (string) ( $args['value'] ?? '' ),
			),
			$attrs
		);
		echo '<input' . mankai_settings_attrs( $attrs ) . ' />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_settings_attrs() escapes.
	}
	if ( ! empty( $args['suffix'] ) ) {
		echo '<span class="cps-ctl__suffix" aria-hidden="true">' . esc_html( (string) $args['suffix'] ) . '</span>';
	}
	if ( ! empty( $args['button'] ) && is_array( $args['button'] ) ) {
		$btn = array_merge(
			array(
				'type'  => 'button',
				'class' => 'cps-ctl__btn',
			),
			(array) ( $args['button']['attrs'] ?? array() )
		);
		echo '<button' . mankai_settings_attrs( $btn ) . '>' . esc_html( (string) ( $args['button']['label'] ?? '' ) ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_settings_attrs() escapes.
	}
	echo '</div>';
}

/**
 * A dropdown in the same box as every other field, with a chevron.
 *
 * $args keys:
 * - id (string): Select id.
 * - name (string): Field name.
 * - value (string): Selected value.
 * - options (array<string,string>): Value => label.
 * - size (string): short|medium|full. Default medium.
 * - attrs (array): Extra select attributes.
 *
 * @param array<string,mixed> $args Options, listed above.
 * @return void
 */
function mankai_settings_select( array $args ) {
	$size  = in_array( $args['size'] ?? '', array( 'short', 'full' ), true ) ? $args['size'] : 'medium';
	$attrs = array_merge(
		array(
			'class' => 'cps-ctl__input',
			'id'    => $args['id'] ?? null,
			'name'  => ! empty( $args['name'] ) ? $args['name'] : null,
		),
		(array) ( $args['attrs'] ?? array() )
	);
	$value = (string) ( $args['value'] ?? '' );

	echo '<div class="cps-ctl cps-ctl--select cps-ctl--' . esc_attr( $size ) . '">';
	echo '<select' . mankai_settings_attrs( $attrs ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_settings_attrs() escapes.
	foreach ( (array) ( $args['options'] ?? array() ) as $opt_value => $opt_label ) {
		echo '<option value="' . esc_attr( (string) $opt_value ) . '"' . selected( $value, (string) $opt_value, false ) . '>' . esc_html( (string) $opt_label ) . '</option>';
	}
	echo '</select>';
	echo '<svg class="cps-ctl__chevron" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 9l6 6 6-6"/></svg>';
	echo '</div>';
}

/**
 * A color field: the swatch (a native color picker), its hex code, and Reset.
 * assets/js/settings.js keeps the three in step.
 *
 * $args keys:
 * - name (string): Field name, on the color picker.
 * - value (string): Hex color.
 * - default (string): The color Reset goes back to, and the hex box's placeholder.
 * - id (string): Color picker id.
 * - label (string): Accessible name of the color picker.
 * - attrs (array): Extra color picker attributes.
 *
 * @param array<string,mixed> $args Options, listed above.
 * @return void
 */
function mankai_settings_color( array $args ) {
	$value   = (string) ( $args['value'] ?? '' );
	$default = (string) ( $args['default'] ?? '' );
	$attrs   = array_merge(
		array(
			'type'           => 'color',
			'id'             => $args['id'] ?? null,
			'name'           => ! empty( $args['name'] ) ? $args['name'] : null,
			'value'          => $value,
			'data-cps-color' => true,
			'data-default'   => $default,
			'aria-label'     => $args['label'] ?? __( 'Pick a color', 'mankai-crm' ),
		),
		(array) ( $args['attrs'] ?? array() )
	);

	echo '<div class="cps-ctl cps-ctl--color cps-cp" style="' . esc_attr( '--cps-swatch:' . $value . ';' ) . '">';
	echo '<span class="cps-cp__swatch"><input' . mankai_settings_attrs( $attrs ) . ' /></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_settings_attrs() escapes.
	echo '<input type="text" class="cps-ctl__input cps-cp__hex" value="' . esc_attr( $value ) . '" data-cps-hex spellcheck="false" placeholder="' . esc_attr( $default ) . '" aria-label="' . esc_attr__( 'Hex color code', 'mankai-crm' ) . '" />';
	echo '<button type="button" class="cps-ctl__btn" data-cps-reset="' . esc_attr( $default ) . '">' . esc_html__( 'Reset', 'mankai-crm' ) . '</button>';
	echo '</div>';
}

/**
 * "Pick one" as option cards: a radio, a title and a line under it.
 *
 * $args keys:
 * - id (string): Prefix for the radio ids.
 * - label (string): Accessible name of the group.
 * - columns (int): 1, 2 or 3. Default 2.
 * - attrs (array): Attributes on every radio.
 *
 * @param string                            $name    Field name.
 * @param string                            $current Selected value.
 * @param array<string,array<string,mixed>> $options Value => { title, desc, attrs }.
 * @param array<string,mixed>               $args Options, listed above.
 * @return void
 */
function mankai_settings_options( $name, $current, array $options, array $args = array() ) {
	mankai_settings_print( array( mankai_settings_n_options( $name, $current, $options, $args ) ) );
}

/**
 * A picture that is its own button: click it to choose or change it. A solid
 * pill on it says so, an empty one is a dashed tile, and a red button on its
 * corner removes it. Choosing and removing are the caller's (its classes and
 * attributes on the parts), so the picture can stand for an address or a
 * media library item.
 *
 * The Photography theme's Website pages call it (`mankai_kit_picture()`) and
 * fall back to their old screen when mankai_settings_picture() is missing, so a
 * search of this plugin alone finds no caller.
 *
 * $args keys:
 * - src (string): Picture address ('' for none).
 * - shape (string): wide (16:9) | banner (1.91:1, a link preview) | square. Default wide.
 * - empty (string): Words on the empty tile.
 * - change (string): Words on the pill.
 * - label (string): Accessible name of the picture button.
 * - class (string): Extra classes on the wrapper.
 * - pick (array): Extra attributes on the picture button; a class adds to the kit's.
 * - img (array): Extra attributes on the picture.
 * - remove (array): Extra attributes on the remove button.
 *
 * @param array<string,mixed> $args Options, listed above.
 * @return void
 */
function mankai_settings_picture( array $args ) {
	$src   = (string) ( $args['src'] ?? '' );
	$shape = in_array( $args['shape'] ?? '', array( 'banner', 'square' ), true ) ? $args['shape'] : 'wide';
	$part  = static function ( $base, $extra ) {
		$extra = (array) $extra;
		if ( isset( $extra['class'] ) ) {
			$extra['class'] = $base . ' ' . $extra['class'];
		}
		return array_merge( array( 'class' => $base ), $extra );
	};

	$pick   = array_merge( array( 'type' => 'button' ), $part( 'cps-pic__pick', $args['pick'] ?? array() ), array( 'aria-label' => (string) ( $args['label'] ?? __( 'Choose or change the picture', 'mankai-crm' ) ) ) );
	$img    = array_merge( $part( 'cps-pic__img', $args['img'] ?? array() ), array( 'src' => '' !== $src ? $src : null ) );
	$remove = array_merge( array( 'type' => 'button' ), $part( 'cps-pic__remove', $args['remove'] ?? array() ), array( 'aria-label' => __( 'Remove the picture', 'mankai-crm' ) ) );

	echo '<div class="' . esc_attr( trim( 'cps-pic cps-pic--' . $shape . ( '' === $src ? ' is-empty' : '' ) . ' ' . (string) ( $args['class'] ?? '' ) ) ) . '">';
	echo '<button' . mankai_settings_attrs( $pick ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_settings_attrs() escapes.
	// No src while empty: the attribute is left out rather than left blank.
	echo '<img' . mankai_settings_attrs( $img ) . ' alt="" />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_settings_attrs() escapes.
	echo '<span class="cps-pic__empty" aria-hidden="true">' . mankai_settings_icon( 'image' ) . '<span>' . esc_html( (string) ( $args['empty'] ?? __( 'Choose a picture', 'mankai-crm' ) ) ) . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup.
	echo '<span class="cps-pic__change" aria-hidden="true">' . esc_html( (string) ( $args['change'] ?? __( 'Change', 'mankai-crm' ) ) ) . '</span>';
	echo '</button>';
	echo '<button' . mankai_settings_attrs( $remove ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_settings_attrs() escapes.
	echo '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M18 6L6 18M6 6l12 12"/></svg>';
	echo '</button>';
	echo '</div>';
}

/**
 * Open a slide-in panel (assets/js/settings-drawers.js opens it from any
 * [data-cps-drawer-open="<id>"] button, and from #<id> in the address).
 *
 * The panel sits inside the page's form, so its fields post with the page
 * and its Save button saves the whole page.
 *
 * $args keys:
 * - lead (callable): Prints a mark left of the title (a logo tile).
 * - status (callable): Prints a status pill after the title.
 * - class (string): Extra classes.
 *
 * @param string              $id    Panel id.
 * @param string              $title Title.
 * @param array<string,mixed> $args Options, listed above.
 * @return void
 */
function mankai_settings_drawer_open( $id, $title, array $args = array() ) {
	$class = trim( 'cps-drawer ' . (string) ( $args['class'] ?? '' ) );
	echo '<aside class="' . esc_attr( $class ) . '" id="' . esc_attr( $id ) . '" role="dialog" aria-modal="true" aria-labelledby="' . esc_attr( $id . '-title' ) . '" hidden>';
	echo '<header class="cps-drawer__head">';
	if ( isset( $args['lead'] ) && is_callable( $args['lead'] ) ) {
		call_user_func( $args['lead'] );
	}
	echo '<div class="cps-drawer__heading">';
	echo '<h2 class="cps-drawer__title" id="' . esc_attr( $id . '-title' ) . '">' . esc_html( $title ) . '</h2>';
	if ( isset( $args['status'] ) && is_callable( $args['status'] ) ) {
		call_user_func( $args['status'] );
	}
	echo '</div>';
	echo '<button type="button" class="cps-drawer__close" data-cps-drawer-close aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">';
	echo '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M18 6L6 18M6 6l12 12"/></svg>';
	echo '</button>';
	echo '</header>';
	echo '<div class="cps-drawer__body">';
}

/**
 * Close a panel opened with mankai_settings_drawer_open(), with its Save button.
 *
 * @param string $form Id of the form Save submits.
 * @return void
 */
function mankai_settings_drawer_close( $form = 'cp-portal-settings-form' ) {
	echo '</div>';
	echo '<footer class="cps-drawer__foot">';
	echo '<button type="submit" class="crm-btn crm-btn--success cps-drawer__save" form="' . esc_attr( $form ) . '">';
	echo '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
	echo esc_html__( 'Save', 'mankai-crm' ) . '</button>';
	echo '</footer>';
	echo '</aside>';
}

/**
 * A heading inside a panel, splitting its fields into groups.
 *
 * @param string $text Heading.
 * @param string $hint Line under it.
 * @return void
 */
function mankai_settings_drawer_section( $text, $hint = '' ) {
	echo '<div class="cps-drawer__section">';
	echo '<h3 class="cps-drawer__section-title">' . esc_html( $text ) . '</h3>';
	if ( '' !== $hint ) {
		echo '<p class="cps-drawer__section-hint">' . esc_html( $hint ) . '</p>';
	}
	echo '</div>';
}

/**
 * A labelled field inside a panel: the label, the control, and the line under it.
 *
 * @param string   $label   Label.
 * @param string   $for     Control id ('' prints a span).
 * @param callable $control Prints the control.
 * @param string   $hint    Line under the control.
 * @return void
 */
function mankai_settings_drawer_field( $label, $for, callable $control, $hint = '' ) {
	echo '<div class="cps-dfield">';
	if ( '' !== $for ) {
		echo '<label class="cps-dfield__label" for="' . esc_attr( $for ) . '">' . esc_html( $label ) . '</label>';
	} else {
		echo '<span class="cps-dfield__label">' . esc_html( $label ) . '</span>';
	}
	call_user_func( $control );
	if ( '' !== $hint ) {
		echo '<p class="cps-dfield__hint"' . ( '' !== $for ? ' id="' . esc_attr( $for . '-hint' ) . '"' : '' ) . '>' . esc_html( $hint ) . '</p>';
	}
	echo '</div>';
}

/**
 * An on/off switch inside a panel: its label and the line under it on the
 * left, the switch on the right.
 *
 * @param string              $name    Field name.
 * @param bool                $checked On.
 * @param string              $label   Label.
 * @param string              $hint    Line under the label.
 * @param array<string,mixed> $args    mankai_settings_switch() args.
 * @return void
 */
function mankai_settings_drawer_switch( $name, $checked, $label, $hint = '', array $args = array() ) {
	$id = (string) ( $args['id'] ?? ( 'cps-dsw-' . sanitize_key( str_replace( array( '[', ']' ), '-', (string) $name ) ) ) );

	$args['id']    = $id;
	$args['attrs'] = array_merge( array( 'aria-describedby' => '' !== $hint ? $id . '-hint' : null ), (array) ( $args['attrs'] ?? array() ) );
	echo '<div class="cps-drow">';
	echo '<div class="cps-drow__text"><label class="cps-dfield__label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
	if ( '' !== $hint ) {
		echo '<p class="cps-dfield__hint" id="' . esc_attr( $id . '-hint' ) . '">' . esc_html( $hint ) . '</p>';
	}
	echo '</div>';
	mankai_settings_switch( $name, $checked, $args );
	echo '</div>';
}

/**
 * A short note inside a card: a solid light fill with dark text.
 *
 * @param string $text Text.
 * @param string $tone info|warn|danger.
 * @param array  $args id, hidden.
 * @return void
 */
function mankai_settings_notice( $text, $tone = 'info', array $args = array() ) {
	$tone = in_array( $tone, array( 'info', 'warn', 'danger' ), true ) ? $tone : 'info';
	$icon = 'info' === $tone ? 'info' : 'alert';
	echo '<p' . mankai_settings_attrs( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_settings_attrs() escapes.
		array(
			'class'  => 'cps-notice cps-notice--' . $tone,
			'id'     => $args['id'] ?? null,
			'role'   => 'status',
			'hidden' => ! empty( $args['hidden'] ),
		)
	) . '>';
	echo mankai_settings_icon( $icon, 'cps-notice__icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup.
	echo '<span class="cps-notice__text">' . esc_html( $text ) . '</span>';
	echo '</p>';
}
