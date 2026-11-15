<?php
/**
 * Settings page nodes (settings-nodes.php) for the slide-in panels, and for server-made pieces:
 *
 * - drawer:         id, title, class, lead (nodes), status (nodes), body (nodes), form.
 * - drawer_section: text, hint.
 * - drawer_field:   label, for, control (nodes), hint.
 * - drawer_switch:  id, label, hint, switch (a switch node).
 * - color:          id, name, value, default, label, attrs, hex (the text box's label), reset: the colour picker with its
 *                   hex box and Reset button (mankai_settings_color()).
 * - piece:          html: markup PHP printed that is kept as it is (another feature's card, a translated line with a
 *                   link); the browser puts it in through kit/pane-host.js after PHP checked it
 *                   (mankai_app_pane_html_refusal()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A slide-in panel (mankai_settings_drawer_open() and _close()).
 *
 * @param string              $id    Panel id.
 * @param string              $title Title.
 * @param array<int,array>    $body  Nodes.
 * @param array<string,mixed> $args  class, lead (nodes), status (nodes), form.
 * @return array<string,mixed>
 */
function mankai_settings_n_drawer( $id, $title, array $body, array $args = array() ) {
	return array(
		'kind'   => 'drawer',
		'id'     => (string) $id,
		'title'  => (string) $title,
		'class'  => trim( (string) ( $args['class'] ?? '' ) ),
		'lead'   => (array) ( $args['lead'] ?? array() ),
		'status' => (array) ( $args['status'] ?? array() ),
		'body'   => $body,
		'form'   => (string) ( $args['form'] ?? 'cp-portal-settings-form' ),
		'close'  => __( 'Close', 'mankai-crm' ),
		'save'   => __( 'Save', 'mankai-crm' ),
	);
}

/**
 * A heading inside a panel.
 *
 * @param string $text Heading.
 * @param string $hint Line under it.
 * @return array<string,mixed>
 */
function mankai_settings_n_drawer_section( $text, $hint = '' ) {
	return array(
		'kind' => 'drawer_section',
		'text' => (string) $text,
		'hint' => (string) $hint,
	);
}

/**
 * A labelled field inside a panel.
 *
 * @param string           $label      Label.
 * @param string           $control_id Control id ('' prints a span).
 * @param array<int,array> $control    Nodes.
 * @param string           $hint       Line under the control.
 * @return array<string,mixed>
 */
function mankai_settings_n_drawer_field( $label, $control_id, array $control, $hint = '' ) {
	return array(
		'kind'    => 'drawer_field',
		'label'   => (string) $label,
		'for'     => (string) $control_id,
		'control' => $control,
		'hint'    => (string) $hint,
	);
}

/**
 * An on/off switch inside a panel (what mankai_settings_drawer_switch() prints).
 *
 * @param string              $name    Field name.
 * @param bool                $checked On.
 * @param string              $label   Label.
 * @param string              $hint    Line under the label.
 * @param array<string,mixed> $args    mankai_settings_switch() args.
 * @return array<string,mixed>
 */
function mankai_settings_n_drawer_switch( $name, $checked, $label, $hint = '', array $args = array() ) {
	$id            = (string) ( $args['id'] ?? ( 'cps-dsw-' . sanitize_key( str_replace( array( '[', ']' ), '-', (string) $name ) ) ) );
	$args['id']    = $id;
	$args['attrs'] = array_merge( array( 'aria-describedby' => '' !== $hint ? $id . '-hint' : null ), (array) ( $args['attrs'] ?? array() ) );
	return array(
		'kind'   => 'drawer_switch',
		'id'     => $id,
		'label'  => (string) $label,
		'hint'   => (string) $hint,
		'switch' => mankai_settings_n_switch( $name, $checked, $args ),
	);
}

/**
 * A colour picker: the swatch, its hex box and Reset (what mankai_settings_color() prints).
 *
 * @param array<string,mixed> $args id, name, value, default, label, attrs.
 * @return array<string,mixed>
 */
function mankai_settings_n_color( array $args ) {
	return array(
		'kind'    => 'color',
		'id'      => isset( $args['id'] ) ? (string) $args['id'] : null,
		'name'    => ! empty( $args['name'] ) ? (string) $args['name'] : null,
		'value'   => (string) ( $args['value'] ?? '' ),
		'default' => (string) ( $args['default'] ?? '' ),
		'label'   => (string) ( $args['label'] ?? __( 'Pick a color', 'mankai-crm' ) ),
		'attrs'   => (array) ( $args['attrs'] ?? array() ),
		'hex'     => __( 'Hex color code', 'mankai-crm' ),
		'reset'   => __( 'Reset', 'mankai-crm' ),
	);
}

/**
 * A server-made piece: what a callback prints, kept as it is.
 *
 * @param callable $render Prints the piece.
 * @return array<string,mixed>
 */
function mankai_settings_n_piece( callable $render ) {
	ob_start();
	try {
		call_user_func( $render );
	} finally {
		$html = (string) ob_get_clean();
	}
	return array(
		'kind' => 'piece',
		'html' => $html,
	);
}

/**
 * What callbacks still listening on a Settings action that is now a filter of nodes under another name print
 * (the six card and panel hooks, CHANGELOG.md): the action fires with its old arguments in their old
 * order, only when something listens on it, and what it prints becomes one server-made piece the page puts where
 * the action used to print. Nothing listening, or nothing printed: no node.
 *
 * @param string           $hook The old action's name.
 * @param array<int,mixed> $args Its old arguments, in order.
 * @return array<int,array<string,mixed>> Zero or one piece node.
 */
function mankai_settings_n_legacy_action( $hook, array $args = array() ) {
	if ( ! has_action( $hook ) ) {
		return array();
	}
	$piece = mankai_settings_n_piece(
		static function () use ( $hook, $args ) {
			do_action_ref_array( $hook, $args ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the plugin's own old hook names, passed by the pages.
		}
	);
	return '' === $piece['html'] ? array() : array( $piece );
}

/**
 * Print a panel node.
 *
 * @param array<string,mixed> $node The node.
 * @return void
 */
function mankai_settings_print_drawer( array $node ) {
	$args = array( 'class' => $node['class'] );
	foreach ( array( 'lead', 'status' ) as $part ) {
		if ( ! empty( $node[ $part ] ) ) {
			$args[ $part ] = static function () use ( $node, $part ) {
				mankai_settings_print( $node[ $part ] );
			};
		}
	}
	mankai_settings_drawer_open( $node['id'], $node['title'], $args );
	mankai_settings_print( $node['body'] );
	mankai_settings_drawer_close( $node['form'] );
}

/**
 * Print a panel heading node.
 *
 * @param array<string,mixed> $node The node.
 * @return void
 */
function mankai_settings_print_drawer_section( array $node ) {
	mankai_settings_drawer_section( $node['text'], $node['hint'] );
}

/**
 * Print a panel field node.
 *
 * @param array<string,mixed> $node The node.
 * @return void
 */
function mankai_settings_print_drawer_field(
	array $node
) {
	mankai_settings_drawer_field(
		$node['label'],
		$node['for'],
		static function () use ( $node ) {
			mankai_settings_print( $node['control'] );
		},
		$node['hint']
	);
}

/**
 * Print a panel switch node.
 *
 * @param array<string,mixed> $node The node.
 * @return void
 */
function mankai_settings_print_drawer_switch( array $node ) {
	echo '<div class="cps-drow">';
	echo '<div class="cps-drow__text"><label class="cps-dfield__label" for="' . esc_attr( $node['id'] ) . '">' . esc_html( $node['label'] ) . '</label>';
	if ( '' !== $node['hint'] ) {
		echo '<p class="cps-dfield__hint" id="' . esc_attr( $node['id'] . '-hint' ) . '">' . esc_html( $node['hint'] ) . '</p>';
	}
	echo '</div>';
	mankai_settings_print( array( $node['switch'] ) );
	echo '</div>';
}

/**
 * Print a colour picker node.
 *
 * @param array<string,mixed> $node The node.
 * @return void
 */
function mankai_settings_print_color( array $node ) {
	mankai_settings_color( $node );
}

/**
 * Print a server-made piece as it was printed.
 *
 * @param array<string,mixed> $node The node.
 * @return void
 */
function mankai_settings_print_piece( array $node ) {
	echo $node['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup the plugin's own functions printed and escaped (mankai_settings_n_piece()).
}
