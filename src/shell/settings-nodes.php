<?php
/**
 * Settings pages as data: each page builds a list of nodes (cards, rows, switches, fields, and the few plain
 * elements a page draws itself), and one printer prints them with the parts in settings-kit.php. The browser draws
 * the same list with its own copy of those parts (assets/js/src/app/kit/settings-nodes.js), so the two pages are
 * built from one description: every label, line, placeholder, id and value is decided here.
 *
 * A node is an array with a `kind`:
 * - card:   id, title, desc, icon, tone, class, hidden, aside (nodes), body (nodes).
 * - row:    label, hint, for, stack, tag, id, class, hidden, control (nodes).
 * - switch: name, checked, id, value, off (string|null), label, tone, attrs.
 * - input:  the mankai_settings_input() arguments (type, id, name, value, placeholder, prefix, suffix, size,
 *           mono, button, attrs, rows).
 * - select: id, name, value, options (list of [ value, label ]), size, attrs.
 * - notice: text, tone, id, hidden.
 * - el:     tag, attrs, kids (nodes, or strings for text): an element a page prints itself.
 *
 * Any node may also carry `live` => true: it changes by itself while the page is open (a key shown once, how long ago
 * something happened), so the browser-drawn page leaves it out of the page's version, as it leaves out notices
 * (src/app/resources/settings.php).
 *
 * Attribute maps follow mankai_settings_attrs(): true prints the bare attribute, false and null leave it out.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Elements printed without a closing tag. */
const MANKAI_SETTINGS_VOID_TAGS = array( 'input', 'img', 'br', 'hr' );

/**
 * A card.
 *
 * @param string              $id    Element id.
 * @param string              $title Title.
 * @param array<string,mixed> $args  desc, icon, tone, class, hidden (mankai_settings_card_open()).
 * @param array<int,array>    $body  Nodes.
 * @param array<int,array>    $aside Nodes in the header's control area.
 * @return array<string,mixed>
 */
function mankai_settings_n_card( $id, $title, array $args, array $body, array $aside = array() ) {
	$tones = array( 'blue', 'green', 'amber', 'violet', 'rose', 'teal', 'slate', 'red' );
	return array(
		'kind'   => 'card',
		'id'     => (string) $id,
		'title'  => (string) $title,
		'desc'   => (string) ( $args['desc'] ?? '' ),
		'icon'   => (string) ( $args['icon'] ?? 'grid' ),
		'tone'   => in_array( $args['tone'] ?? '', $tones, true ) ? (string) $args['tone'] : 'blue',
		'class'  => trim( (string) ( $args['class'] ?? '' ) ),
		'hidden' => ! empty( $args['hidden'] ),
		'aside'  => $aside,
		'body'   => $body,
	);
}

/**
 * A row: its words, then its control.
 *
 * @param array<string,mixed> $args    label, hint, for, stack, tag, id, class, hidden (mankai_settings_row_open()).
 * @param array<int,array>    $control Nodes.
 * @return array<string,mixed>
 */
function mankai_settings_n_row( array $args, array $control ) {
	return array(
		'kind'    => 'row',
		'label'   => (string) ( $args['label'] ?? '' ),
		'hint'    => (string) ( $args['hint'] ?? '' ),
		'for'     => (string) ( $args['for'] ?? '' ),
		'stack'   => ! empty( $args['stack'] ),
		'tag'     => (string) ( $args['tag'] ?? '' ),
		'id'      => isset( $args['id'] ) ? (string) $args['id'] : null,
		'class'   => (string) ( $args['class'] ?? '' ),
		'hidden'  => ! empty( $args['hidden'] ),
		'control' => $control,
	);
}

/**
 * An on/off switch.
 *
 * @param string              $name    Field name.
 * @param bool                $checked On.
 * @param array<string,mixed> $args    id, value, off, label, tone, attrs (mankai_settings_switch()).
 * @return array<string,mixed>
 */
function mankai_settings_n_switch( $name, $checked, array $args = array() ) {
	return array(
		'kind'    => 'switch',
		'name'    => (string) $name,
		'checked' => (bool) $checked,
		'id'      => isset( $args['id'] ) ? (string) $args['id'] : null,
		'value'   => (string) ( $args['value'] ?? '1' ),
		'off'     => array_key_exists( 'off', $args ) ? ( null === $args['off'] ? null : (string) $args['off'] ) : '0',
		'label'   => isset( $args['label'] ) ? (string) $args['label'] : null,
		'tone'    => (string) ( $args['tone'] ?? '' ),
		'attrs'   => (array) ( $args['attrs'] ?? array() ),
	);
}

/**
 * A row whose control is an on/off switch (what mankai_settings_switch_row() prints).
 *
 * @param string              $name    Field name.
 * @param bool                $checked On.
 * @param string              $label   Label.
 * @param string              $hint    Line under the label.
 * @param array<string,mixed> $args    mankai_settings_switch() args, plus `row` (mankai_settings_row_open() args).
 * @return array<string,mixed>
 */
function mankai_settings_n_switch_row( $name, $checked, $label, $hint = '', array $args = array() ) {
	$id = (string) ( $args['id'] ?? ( 'cps-sw-' . sanitize_key( str_replace( array( '[', ']' ), '-', (string) $name ) ) ) );

	$args['id']    = $id;
	$args['attrs'] = array_merge( array( 'aria-describedby' => '' !== $hint ? $id . '-hint' : null ), (array) ( $args['attrs'] ?? array() ) );
	$row           = array_merge(
		array(
			'label' => $label,
			'hint'  => $hint,
			'for'   => $id,
		),
		(array) ( $args['row'] ?? array() )
	);
	unset( $args['row'] );
	return mankai_settings_n_row( $row, array( mankai_settings_n_switch( $name, $checked, $args ) ) );
}

/**
 * A field box (mankai_settings_input()). A number box with no placeholder of its own shows 0.
 *
 * @param array<string,mixed> $args mankai_settings_input() args.
 * @return array<string,mixed>
 */
function mankai_settings_n_input( array $args ) {
	$type   = (string) ( $args['type'] ?? 'text' );
	$button = ! empty( $args['button'] ) && is_array( $args['button'] ) ? $args['button'] : null;
	return array(
		'kind'        => 'input',
		'type'        => $type,
		'id'          => isset( $args['id'] ) ? (string) $args['id'] : null,
		'name'        => ! empty( $args['name'] ) ? (string) $args['name'] : null,
		'value'       => (string) ( $args['value'] ?? '' ),
		'placeholder' => isset( $args['placeholder'] ) ? (string) $args['placeholder'] : ( 'number' === $type ? '0' : null ),
		'prefix'      => (string) ( $args['prefix'] ?? '' ),
		'suffix'      => (string) ( $args['suffix'] ?? '' ),
		'size'        => in_array( $args['size'] ?? '', array( 'short', 'medium' ), true ) ? (string) $args['size'] : 'full',
		'mono'        => ! empty( $args['mono'] ),
		'button'      => $button ? array(
			'label' => (string) ( $button['label'] ?? '' ),
			'attrs' => (array) ( $button['attrs'] ?? array() ),
		) : null,
		'attrs'       => (array) ( $args['attrs'] ?? array() ),
		'rows'        => (int) ( $args['rows'] ?? 3 ),
	);
}

/**
 * A copy field: an address or embed code with Copy inside the box.
 *
 * @param array<string,mixed> $args id, value, name, prefix, mono, placeholder, describedby, template, attrs.
 * @return array<string,mixed>
 */
function mankai_settings_n_copy( array $args ) {
	$editable = ! empty( $args['name'] );
	return mankai_settings_n_input(
		array(
			'id'     => $args['id'] ?? null,
			'name'   => $editable ? $args['name'] : '',
			'value'  => (string) ( $args['value'] ?? '' ),
			'prefix' => (string) ( $args['prefix'] ?? '' ),
			'mono'   => ! empty( $args['mono'] ),
			'attrs'  => array_merge(
				array(
					'readonly'               => ! $editable,
					'data-cps-copy-source'   => true,
					'placeholder'            => $args['placeholder'] ?? null,
					'spellcheck'             => 'false',
					'autocomplete'           => 'off',
					'aria-describedby'       => $args['describedby'] ?? null,
					'data-cps-copy-template' => $args['template'] ?? null,
				),
				(array) ( $args['attrs'] ?? array() )
			),
			'button' => array(
				'label' => __( 'Copy', 'mankai-crm' ),
				'attrs' => array(
					'data-cps-copy'         => true,
					'data-cps-copy-label'   => __( 'Copy', 'mankai-crm' ),
					'data-cps-copied-label' => __( 'Copied', 'mankai-crm' ),
				),
			),
		)
	);
}

/**
 * A dropdown (what mankai_settings_select() prints).
 *
 * @param array<string,mixed> $args id, name, value, options (value => label, in order), size, attrs.
 * @return array<string,mixed>
 */
function mankai_settings_n_select( array $args ) {
	$options = array();
	foreach ( (array) ( $args['options'] ?? array() ) as $value => $label ) {
		$options[] = array( (string) $value, (string) $label );
	}
	return array(
		'kind'    => 'select',
		'id'      => isset( $args['id'] ) ? (string) $args['id'] : null,
		'name'    => ! empty( $args['name'] ) ? (string) $args['name'] : null,
		'value'   => (string) ( $args['value'] ?? '' ),
		'options' => $options,
		'size'    => in_array( $args['size'] ?? '', array( 'short', 'full' ), true ) ? (string) $args['size'] : 'medium',
		'attrs'   => (array) ( $args['attrs'] ?? array() ),
	);
}

/**
 * "Pick one" as option cards (what mankai_settings_options() prints): each choice with its radio's id and attributes
 * worked out here.
 *
 * @param string                            $name    Field name.
 * @param string                            $current Selected value.
 * @param array<string,array<string,mixed>> $options Value => { title, desc, attrs }.
 * @param array<string,mixed>               $args    id, label, columns, attrs (mankai_settings_options()).
 * @return array<string,mixed>
 */
function mankai_settings_n_options( $name, $current, array $options, array $args = array() ) {
	$prefix = (string) ( $args['id'] ?? ( 'cps-opt-' . sanitize_key( str_replace( array( '[', ']' ), '-', (string) $name ) ) ) );
	$items  = array();
	foreach ( $options as $value => $opt ) {
		$items[] = array(
			'value' => (string) $value,
			'title' => (string) ( $opt['title'] ?? $value ),
			'desc'  => (string) ( $opt['desc'] ?? '' ),
			'attrs' => array_merge(
				array(
					'type'    => 'radio',
					'class'   => 'cps-option__input',
					'id'      => $prefix . '-' . sanitize_key( (string) $value ),
					'name'    => (string) $name,
					'value'   => (string) $value,
					'checked' => (string) $current === (string) $value,
				),
				(array) ( $args['attrs'] ?? array() ),
				(array) ( $opt['attrs'] ?? array() )
			),
		);
	}
	return array(
		'kind'    => 'options',
		'name'    => (string) $name,
		'label'   => isset( $args['label'] ) ? (string) $args['label'] : null,
		'columns' => in_array( (int) ( $args['columns'] ?? 2 ), array( 1, 2, 3 ), true ) ? (int) ( $args['columns'] ?? 2 ) : 2,
		'items'   => $items,
	);
}

/**
 * Print an option cards node: the same markup mankai_settings_options() prints.
 *
 * @param array<string,mixed> $node The node.
 * @return void
 */
function mankai_settings_print_options( array $node ) {
	echo '<div class="cps-options cps-options--' . esc_attr( (string) $node['columns'] ) . '" role="radiogroup"' . mankai_settings_attrs( array( 'aria-label' => $node['label'] ) ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_settings_attrs() escapes.
	foreach ( $node['items'] as $item ) {
		echo '<label class="cps-option" for="' . esc_attr( (string) $item['attrs']['id'] ) . '">';
		echo '<input' . mankai_settings_attrs( $item['attrs'] ) . ' />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_settings_attrs() escapes.
		echo '<span class="cps-option__text">';
		echo '<span class="cps-option__title">' . esc_html( $item['title'] ) . '</span>';
		if ( '' !== $item['desc'] ) {
			echo '<span class="cps-option__desc">' . esc_html( $item['desc'] ) . '</span>';
		}
		echo '</span>';
		echo '</label>';
	}
	echo '</div>';
}

/**
 * A short note inside a card.
 *
 * @param string              $text Text.
 * @param string              $tone info|warn|danger.
 * @param array<string,mixed> $args id, hidden.
 * @return array<string,mixed>
 */
function mankai_settings_n_notice( $text, $tone = 'info', array $args = array() ) {
	return array(
		'kind'   => 'notice',
		'text'   => (string) $text,
		'tone'   => in_array( $tone, array( 'info', 'warn', 'danger' ), true ) ? $tone : 'info',
		'id'     => isset( $args['id'] ) ? (string) $args['id'] : null,
		'hidden' => ! empty( $args['hidden'] ),
	);
}

/**
 * A plain element a page prints itself.
 *
 * @param string                  $tag   Tag name.
 * @param array<string,mixed>     $attrs Attributes.
 * @param array<int,array|string> $kids  Nodes, or strings for text.
 * @return array<string,mixed>
 */
function mankai_settings_n_el( $tag, array $attrs = array(), array $kids = array() ) {
	return array(
		'kind'  => 'el',
		'tag'   => (string) $tag,
		'attrs' => $attrs,
		'kids'  => $kids,
	);
}

/**
 * Print a list of nodes.
 *
 * @param array<int,array|string> $nodes Nodes (strings print as text).
 * @return void
 */
function mankai_settings_print( array $nodes ) {
	foreach ( $nodes as $node ) {
		if ( is_string( $node ) ) {
			echo esc_html( $node );
			continue;
		}
		$printer = 'mankai_settings_print_' . (string) ( $node['kind'] ?? '' );
		if ( is_array( $node ) && function_exists( $printer ) ) {
			$printer( $node );
		}
	}
}

/**
 * Print a card node.
 *
 * @param array<string,mixed> $node The node.
 * @return void
 */
function mankai_settings_print_card( array $node ) {
	$args = array(
		'desc'   => $node['desc'],
		'icon'   => $node['icon'],
		'tone'   => $node['tone'],
		'class'  => $node['class'],
		'hidden' => $node['hidden'],
	);
	if ( ! empty( $node['aside'] ) ) {
		$args['aside'] = static function () use ( $node ) {
			mankai_settings_print( $node['aside'] );
		};
	}
	mankai_settings_card_open( $node['id'], $node['title'], $args );
	mankai_settings_print( $node['body'] );
	mankai_settings_card_close();
}

/**
 * Print a row node.
 *
 * @param array<string,mixed> $node The node.
 * @return void
 */
function mankai_settings_print_row( array $node ) {
	mankai_settings_row_open( $node );
	mankai_settings_print( $node['control'] );
	mankai_settings_row_close();
}

/**
 * Print a switch node.
 *
 * @param array<string,mixed> $node The node.
 * @return void
 */
function mankai_settings_print_switch( array $node ) {
	mankai_settings_switch( $node['name'], $node['checked'], $node );
}

/**
 * Print a field node.
 *
 * @param array<string,mixed> $node The node.
 * @return void
 */
function mankai_settings_print_input( array $node ) {
	mankai_settings_input( $node );
}

/**
 * Print a dropdown node.
 *
 * @param array<string,mixed> $node The node.
 * @return void
 */
function mankai_settings_print_select( array $node ) {
	$options = array();
	foreach ( (array) $node['options'] as $option ) {
		$options[ (string) $option[0] ] = (string) $option[1];
	}
	mankai_settings_select( array_merge( $node, array( 'options' => $options ) ) );
}

/**
 * Print a notice node.
 *
 * @param array<string,mixed> $node The node.
 * @return void
 */
function mankai_settings_print_notice( array $node ) {
	mankai_settings_notice( $node['text'], $node['tone'], $node );
}

/**
 * Print a plain element node.
 *
 * @param array<string,mixed> $node The node.
 * @return void
 */
function mankai_settings_print_el( array $node ) {
	$tag = strtolower( preg_replace( '/[^a-zA-Z0-9]/', '', (string) $node['tag'] ) );
	echo '<' . $tag . mankai_settings_attrs( (array) $node['attrs'] ) . ( in_array( $tag, MANKAI_SETTINGS_VOID_TAGS, true ) ? ' />' : '>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the tag is letters and digits only; mankai_settings_attrs() escapes.
	if ( in_array( $tag, MANKAI_SETTINGS_VOID_TAGS, true ) ) {
		return;
	}
	mankai_settings_print( (array) $node['kids'] );
	echo '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- letters and digits only.
}

/**
 * A card icon as data: its SVG shapes ([ tag, attributes ] each), read from the kit's fixed icon markup, for the
 * browser's copy of the card.
 *
 * @param string $key Icon key (mankai_settings_icon_paths()).
 * @return array<int,array{0:string,1:array<string,string>}>
 */
function mankai_settings_icon_shapes( $key ) {
	$shapes = array();
	$tags   = new WP_HTML_Tag_Processor( mankai_settings_icon_paths( (string) $key ) );
	while ( $tags->next_tag() ) {
		$attrs = array();
		foreach ( (array) $tags->get_attribute_names_with_prefix( '' ) as $name ) {
			$attrs[ $name ] = (string) $tags->get_attribute( $name );
		}
		$shapes[] = array( strtolower( (string) $tags->get_tag() ), $attrs );
	}
	return $shapes;
}
