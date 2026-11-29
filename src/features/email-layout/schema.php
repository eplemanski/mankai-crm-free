<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email layout builder — block registry, prop allowlists and sanitisation.
 *
 * [ELB-A] Phase 1 of docs/prompt-packs/email-layout-builder/PLAN.md. The
 * storage shape is the SCHEMA.md contract:
 *
 *   mankai_portal_email_layout = array(
 *     'version'  => 1,
 *     'theme_id' => 'classic',
 *     'theme'    => array( token => value, all 15 ),
 *     'blocks'   => array(
 *       array( 'id' => 'b1', 'type' => 'greet', 'props' => array() ),
 *       array( 'id' => 'b2', 'type' => 'cols', 'props' => array( 'split' => '50' ),
 *              'children' => array( array( ... ), array( ... ) ) ),
 *     ),
 *   );
 *
 * `children` exists only on `cols`, is always exactly two arrays, and its
 * members may never themselves be `cols`. One nesting level, enforced here on
 * save and again in renderer.php on render. Unknown block types are dropped on
 * save and skipped on render — never fatal. A malformed option renders the
 * default layout.
 */

if ( ! defined( 'MANKAI_PORTAL_OPT_EMAIL_LAYOUT' ) ) {
	define( 'MANKAI_PORTAL_OPT_EMAIL_LAYOUT', 'mankai_portal_email_layout' );
}

if ( ! defined( 'MANKAI_PORTAL_EMAIL_LAYOUT_VERSION' ) ) {
	define( 'MANKAI_PORTAL_EMAIL_LAYOUT_VERSION', 1 );
}

/**
 * Block type registry.
 *
 * The first column is a block key.
 * kind     layout: identical in every email; content: a window onto the
 *                    current event's stored fields.
 * single   true    — at most one of this type may exist in a layout.
 * children true    — carries exactly two child columns (only `cols`).
 * system   true    — rendered by the assembler, never stored in `blocks`,
 *                    never offered in the editor palette.
 * field            — the event config key a content block reads.
 * props            — the complete allowlist. A prop that is not here does not
 *                    exist; a prop that does not change rendered output must
 *                    not be added.
 *
 * @return array<string, array<string, mixed>>
 */
function mankai_portal_email_layout_block_types() {
	$common = array(
		'align'       => array(
			'type'   => 'enum',
			'values' => array( 'left', 'center', 'right' ),
		),
		'space_below' => array(
			'type'   => 'enum',
			'values' => array( 'tight', 'normal', 'loose' ),
		),
	);

	$types = array(
		// ---- Layout blocks -------------------------------------------------
		'head'  => array(
			'kind'  => 'layout',
			'label' => __( 'Heading', 'mankai-crm' ),
			'props' => array(
				'html' => array( 'type' => 'prose' ),
			),
		),
		'text'  => array(
			'kind'  => 'layout',
			'label' => __( 'Text', 'mankai-crm' ),
			'props' => array(
				'html' => array( 'type' => 'prose' ),
			),
		),
		'img'   => array(
			'kind'  => 'layout',
			'label' => __( 'Image', 'mankai-crm' ),
			'props' => array(
				'attachment_id' => array(
					'type' => 'int',
					'min'  => 0,
				),
				'max_h'         => array(
					'type' => 'int',
					'min'  => 0,
					'max'  => 1200,
				),
				'alt'           => array( 'type' => 'text' ),
			),
		),
		'cols'  => array(
			'kind'     => 'layout',
			'label'    => __( 'Two columns', 'mankai-crm' ),
			'children' => true,
			'props'    => array(
				'split' => array(
					'type'   => 'enum',
					'values' => array( '50', '60', '40' ),
				),
			),
		),
		'div'   => array(
			'kind'  => 'layout',
			'label' => __( 'Divider', 'mankai-crm' ),
			'props' => array(),
		),
		'space' => array(
			'kind'  => 'layout',
			'label' => __( 'Spacer', 'mankai-crm' ),
			'props' => array(
				'size' => array(
					'type'   => 'enum',
					'values' => array( 's', 'm', 'l' ),
				),
			),
		),

		// ---- Content blocks ------------------------------------------------
		'greet' => array(
			'kind'   => 'content',
			'label'  => __( 'Greeting', 'mankai-crm' ),
			'single' => true,
			'field'  => 'greeting',
			'props'  => array(),
		),
		'msg'   => array(
			'kind'   => 'content',
			'label'  => __( 'Message', 'mankai-crm' ),
			'single' => true,
			'field'  => 'body_text',
			'props'  => array(),
		),
		'rows'  => array(
			'kind'   => 'content',
			'label'  => __( 'Detail rows', 'mankai-crm' ),
			'single' => true,
			'field'  => 'data_rows',
			'props'  => array(
				'style' => array(
					'type'   => 'enum',
					'values' => array( 'bordered', 'filled', 'lines' ),
				),
			),
		),
		// SCHEMA.md omits this type; the shipped card has rendered a
		// "What happens next" panel from `next_steps` since ESS, and the
		// default layout cannot reach parity without it. See NOTES-A.md.
		'next'  => array(
			'kind'   => 'content',
			'label'  => __( 'What happens next', 'mankai-crm' ),
			'single' => true,
			'field'  => 'next_steps',
			'props'  => array(),
		),
		'cta'   => array(
			'kind'   => 'content',
			'label'  => __( 'Button', 'mankai-crm' ),
			'single' => true,
			'field'  => 'cta_label',
			'props'  => array(
				'width' => array(
					'type'   => 'enum',
					'values' => array( 'auto', 'full' ),
				),
				'style' => array(
					'type'   => 'enum',
					'values' => array( 'solid', 'outline', 'link' ),
				),
				'color' => array( 'type' => 'hex' ),
			),
		),
		'hero'  => array(
			'kind'   => 'content',
			'label'  => __( 'Hero image', 'mankai-crm' ),
			'single' => true,
			'field'  => '',
			'props'  => array(
				'source'        => array(
					'type'   => 'enum',
					'values' => array( 'session_type', 'upload' ),
				),
				'max_h'         => array(
					'type' => 'int',
					'min'  => 0,
					'max'  => 1200,
				),
				'attachment_id' => array(
					'type' => 'int',
					'min'  => 0,
				),
			),
		),
		'sign'  => array(
			'kind'   => 'content',
			'label'  => __( 'Sign-off', 'mankai-crm' ),
			'single' => true,
			'field'  => 'closing_text',
			'props'  => array(),
		),

		// ---- System segment ------------------------------------------------
		// `_fragment_html` is never set by a stored template — only by
		// mankai_portal_email_wrap_fragment(), the caller that owns its own body
		// markup (the three conversation emails). It has no editor
		// representation and the studio must never be able to remove it, so it
		// is a system segment rather than a draggable block: renderer.php emits
		// it directly after `msg`, or at the top of the body when the layout has
		// no `msg`. Registered here so tooling can see it exists.
		'frag'  => array(
			'kind'   => 'content',
			'label'  => __( 'Message body (system)', 'mankai-crm' ),
			'single' => true,
			'system' => true,
			'field'  => '_fragment_html',
			'props'  => array(),
		),
	);

	foreach ( $types as $type => $def ) {
		$types[ $type ]['kind']     = (string) ( $def['kind'] ?? 'layout' );
		$types[ $type ]['single']   = ! empty( $def['single'] );
		$types[ $type ]['children'] = ! empty( $def['children'] );
		$types[ $type ]['system']   = ! empty( $def['system'] );
		$types[ $type ]['field']    = (string) ( $def['field'] ?? '' );
		// Every block carries align + space_below on top of its own props.
		$types[ $type ]['props'] = array_merge( $common, is_array( $def['props'] ?? null ) ? $def['props'] : array() );
	}

	return $types;
}

/**
 * Sanitise one prop value against its spec. Returns null to drop the prop.
 *
 * @param mixed                $value Raw value.
 * @param array<string, mixed> $spec  Prop spec from the registry.
 * @return string|int|null
 */
function mankai_portal_email_layout_sanitize_prop_value( $value, array $spec ) {
	$kind = (string) ( $spec['type'] ?? 'text' );

	switch ( $kind ) {
		case 'enum':
			$allowed = isset( $spec['values'] ) && is_array( $spec['values'] ) ? $spec['values'] : array();
			$value   = is_scalar( $value ) ? (string) $value : '';
			return in_array( $value, $allowed, true ) ? $value : null;

		case 'int':
			if ( ! is_scalar( $value ) || ! is_numeric( (string) $value ) ) {
				return null;
			}
			$n = (int) $value;
			if ( isset( $spec['min'] ) && $n < (int) $spec['min'] ) {
				return null;
			}
			if ( isset( $spec['max'] ) && $n > (int) $spec['max'] ) {
				return null;
			}
			return $n;

		case 'hex':
			$value = is_scalar( $value ) ? trim( (string) $value ) : '';
			if ( '' === $value ) {
				// Empty is meaningful: "use the theme".
				return '';
			}
			return mankai_portal_email_layout_sanitize_hex( $value );

		case 'prose':
			$value = is_scalar( $value ) ? (string) $value : '';
			if ( '' === $value ) {
				return '';
			}
			if ( function_exists( 'mankai_portal_email_sanitize_prose_html' ) ) {
				return mankai_portal_email_sanitize_prose_html( $value );
			}
			return function_exists( 'wp_kses_post' ) ? wp_kses_post( $value ) : $value;

		case 'text':
		default:
			$value = is_scalar( $value ) ? (string) $value : '';
			return sanitize_text_field( $value );
	}
}

/**
 * Solid #rrggbb or null. No rgba, no gradients — both drop in Outlook.
 *
 * @param string $hex Raw colour.
 * @return string|null
 */
function mankai_portal_email_layout_sanitize_hex( $hex ) {
	$hex = strtolower( trim( (string) $hex ) );
	if ( '' === $hex ) {
		return null;
	}
	$hex = ltrim( $hex, '#' );
	if ( 3 === strlen( $hex ) && ctype_xdigit( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
		return null;
	}
	return '#' . $hex;
}

/**
 * Sanitise a block id: [a-z0-9_-], 1..32 chars. Empty when unusable.
 *
 * @param mixed $id Raw id.
 * @return string
 */
function mankai_portal_email_layout_sanitize_block_id( $id ) {
	$id = is_scalar( $id ) ? strtolower( (string) $id ) : '';
	$id = preg_replace( '/[^a-z0-9_-]/', '', $id );
	$id = is_string( $id ) ? substr( $id, 0, 32 ) : '';
	return (string) $id;
}

/**
 * Sanitise one block. Returns null when the block must be dropped.
 *
 * @param mixed               $block   Raw block.
 * @param bool                $nested  True when this block is a `cols` child.
 * @param array<string, bool> $seen    Content types already used (by reference).
 * @param array<string, bool> $ids     Ids already used (by reference).
 * @return array<string, mixed>|null
 */
function mankai_portal_email_layout_sanitize_block( $block, $nested, array &$seen, array &$ids ) {
	if ( ! is_array( $block ) ) {
		return null;
	}
	$types = mankai_portal_email_layout_block_types();
	$type  = isset( $block['type'] ) && is_scalar( $block['type'] ) ? (string) $block['type'] : '';
	$type  = preg_replace( '/[^a-z_]/', '', strtolower( $type ) );

	// Unknown type — dropped, never fatal.
	if ( '' === $type || ! isset( $types[ $type ] ) ) {
		return null;
	}
	$def = $types[ $type ];

	// System segments are emitted by the renderer; they are never stored.
	if ( ! empty( $def['system'] ) ) {
		return null;
	}

	// One nesting level: a `cols` may not live inside a `cols`.
	if ( $nested && ! empty( $def['children'] ) ) {
		return null;
	}

	// Content blocks: at most one of each across the whole layout.
	if ( 'content' === $def['kind'] ) {
		if ( isset( $seen[ $type ] ) ) {
			return null;
		}
		$seen[ $type ] = true;
	}

	$id = mankai_portal_email_layout_sanitize_block_id( $block['id'] ?? '' );
	if ( '' === $id || isset( $ids[ $id ] ) ) {
		$id = mankai_portal_email_layout_next_block_id( $ids );
	}
	$ids[ $id ] = true;

	$props     = array();
	$raw_props = isset( $block['props'] ) && is_array( $block['props'] ) ? $block['props'] : array();
	foreach ( $def['props'] as $prop => $spec ) {
		if ( ! array_key_exists( $prop, $raw_props ) ) {
			continue;
		}
		$clean = mankai_portal_email_layout_sanitize_prop_value( $raw_props[ $prop ], $spec );
		if ( null === $clean ) {
			continue;
		}
		$props[ $prop ] = $clean;
	}

	$out = array(
		'id'    => $id,
		'type'  => $type,
		'props' => $props,
	);

	if ( ! empty( $def['children'] ) ) {
		$raw_children = isset( $block['children'] ) && is_array( $block['children'] ) ? array_values( $block['children'] ) : array();
		$children     = array( array(), array() );
		for ( $i = 0; $i < 2; $i++ ) {
			$col = isset( $raw_children[ $i ] ) && is_array( $raw_children[ $i ] ) ? array_values( $raw_children[ $i ] ) : array();
			foreach ( $col as $child ) {
				$clean = mankai_portal_email_layout_sanitize_block( $child, true, $seen, $ids );
				if ( null === $clean ) {
					continue;
				}
				$children[ $i ][] = $clean;
			}
		}
		// Always exactly two arrays.
		$out['children'] = $children;
	}

	return $out;
}

/**
 * Next free auto id.
 *
 * @param array<string, bool> $ids Ids already used.
 * @return string
 */
function mankai_portal_email_layout_next_block_id( array $ids ) {
	$n = count( $ids ) + 1;
	do {
		$id = 'b' . $n;
		++$n;
	} while ( isset( $ids[ $id ] ) && $n < 10000 );
	return $id;
}

/**
 * Sanitise a blocks array.
 *
 * @param mixed $blocks Raw blocks.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_email_layout_sanitize_blocks( $blocks ) {
	if ( ! is_array( $blocks ) ) {
		return array();
	}
	$seen = array();
	$ids  = array();
	$out  = array();
	foreach ( array_values( $blocks ) as $block ) {
		$clean = mankai_portal_email_layout_sanitize_block( $block, false, $seen, $ids );
		if ( null === $clean ) {
			continue;
		}
		$out[] = $clean;
	}
	return $out;
}

/**
 * Sanitise a whole layout for storage.
 *
 * A layout with no blocks at all is not a layout: callers get the shipped
 * default back rather than an email with an empty body.
 *
 * @param mixed $layout Raw layout.
 * @return array<string, mixed>
 */
function mankai_portal_email_layout_sanitize( $layout ) {
	if ( ! is_array( $layout ) ) {
		return mankai_portal_email_layout_default();
	}

	$blocks = mankai_portal_email_layout_sanitize_blocks( $layout['blocks'] ?? null );
	if ( array() === $blocks ) {
		return mankai_portal_email_layout_default();
	}

	$theme_id = isset( $layout['theme_id'] ) && is_scalar( $layout['theme_id'] ) ? (string) $layout['theme_id'] : '';
	$theme_id = function_exists( 'sanitize_key' ) ? sanitize_key( $theme_id ) : preg_replace( '/[^a-z0-9_-]/', '', strtolower( $theme_id ) );
	if ( '' === $theme_id ) {
		$theme_id = 'classic';
	}

	$theme = mankai_portal_email_layout_sanitize_theme( $layout['theme'] ?? null );

	return array(
		'version'  => MANKAI_PORTAL_EMAIL_LAYOUT_VERSION,
		'theme_id' => $theme_id,
		'theme'    => $theme,
		'blocks'   => $blocks,
	);
}

/**
 * The starter layout, sanitised. Missing or malformed falls back to the default.
 *
 * "Starter" is PER-TEMPLATE.md's name for what `mankai_portal_email_layout` now
 * holds: the design an unedited template renders, and the one a reset returns
 * it to. It is also the only place a theme is ever read from.
 *
 * @return array<string, mixed>
 */
function mankai_portal_email_layout_starter() {
	$raw = function_exists( 'get_option' ) ? get_option( MANKAI_PORTAL_OPT_EMAIL_LAYOUT, null ) : null;
	if ( ! is_array( $raw ) || array() === $raw ) {
		return mankai_portal_email_layout_default();
	}
	return mankai_portal_email_layout_sanitize( $raw );
}

/**
 * The layout one event renders.
 *
 * PER-TEMPLATE.md resolution, in order:
 *
 *   1. that event has its own `layout.blocks`  -> use them;
 *   2. otherwise                               -> the starter layout's blocks;
 *   3. the theme ALWAYS comes from the starter layout. Always.
 *
 * With no argument this is the starter layout, unchanged — every caller and
 * every test written before per-template layouts existed stays correct.
 *
 * @param string $event_key Event key; '' for the starter layout itself.
 * @return array<string, mixed>
 */
function mankai_portal_email_layout_get( $event_key = '' ) {
	$starter = mankai_portal_email_layout_starter();

	$blocks = mankai_portal_email_layout_event_blocks( $event_key );
	if ( null === $blocks ) {
		return $starter;
	}

	// Only the blocks are per-event. version/theme_id/theme stay the starter's.
	$starter['blocks'] = $blocks;
	return $starter;
}

/**
 * Whether the studio has saved a layout of their own.
 *
 * Parity depends on this: with no stored layout the assembler renders the
 * shipped default and touches nothing about the resolved palette tokens.
 *
 * @return bool
 */
function mankai_portal_email_layout_is_stored() {
	if ( ! function_exists( 'get_option' ) ) {
		return false;
	}
	$raw = get_option( MANKAI_PORTAL_OPT_EMAIL_LAYOUT, null );
	return is_array( $raw ) && array() !== $raw && ! empty( $raw['blocks'] );
}

/**
 * Flatten a layout's blocks, `cols` children included, in render order.
 *
 * @param array<string, mixed> $layout Sanitised layout.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_email_layout_flatten( array $layout ) {
	$out    = array();
	$blocks = isset( $layout['blocks'] ) && is_array( $layout['blocks'] ) ? $layout['blocks'] : array();
	foreach ( $blocks as $block ) {
		if ( ! is_array( $block ) ) {
			continue;
		}
		$out[] = $block;
		if ( empty( $block['children'] ) || ! is_array( $block['children'] ) ) {
			continue;
		}
		foreach ( $block['children'] as $col ) {
			if ( ! is_array( $col ) ) {
				continue;
			}
			foreach ( $col as $child ) {
				if ( is_array( $child ) ) {
					$out[] = $child;
				}
			}
		}
	}
	return $out;
}

/**
 * The content block types present in a layout.
 *
 * @param array<string, mixed> $layout Sanitised layout.
 * @return string[]
 */
function mankai_portal_email_layout_content_types( array $layout ) {
	$types = mankai_portal_email_layout_block_types();
	$out   = array();
	foreach ( mankai_portal_email_layout_flatten( $layout ) as $block ) {
		$type = (string) ( $block['type'] ?? '' );
		if ( isset( $types[ $type ] ) && 'content' === $types[ $type ]['kind'] ) {
			$out[ $type ] = true;
		}
	}
	return array_keys( $out );
}

/*
-------------------------------------------------------------------------
 * [ELB-M] Per-event layouts.
 *
 * PER-TEMPLATE.md: every template owns its own drag-and-drop layout. The
 * shared layout in `mankai_portal_email_layout` becomes the STARTER — what an
 * unedited template renders and what a reset returns it to.
 *
 *   mankai_portal_email_events_config['events'][ $event_key ]['layout'] = array(
 *     'blocks' => array( ... ),   // same block schema, same sanitiser
 *   );
 *
 * Written only when that template has been edited. Nothing else about the
 * events option changes shape: per-event CONTENT stays exactly where it is,
 * and a reset touches only the `layout` key beside it.
 *
 * Reads and writes go straight at the option. They cannot go through
 * mankai_portal_email_events_get_config(), which rebuilds each event row from the
 * default field list and would drop `layout` on the way out; and they cannot
 * go through mankai_portal_email_events_sanitize_posted_config() either, which
 * rebuilds the whole option from defaults — that one carries `layout` forward
 * explicitly (see mankai-crm-email-events.php) so a "Save settings" submit
 * from the template screen can never strand a design.
 *
 * The theme is never per-event. Per-template layout is freedom; per-template
 * colour is drift.
 * ----------------------------------------------------------------------
 */

/**
 * The events option key, without depending on the events file being loaded.
 *
 * @return string
 */
function mankai_portal_email_layout_events_option_key() {
	return defined( 'MANKAI_PORTAL_OPT_EMAIL_EVENTS' ) ? MANKAI_PORTAL_OPT_EMAIL_EVENTS : 'mankai_portal_email_events_config';
}

/**
 * An event key that may own a layout, or '' when it may not.
 *
 * The five `wp_*` account and security templates bypass the studio layout
 * entirely (SCHEMA.md "Never touch"), so they can never own one: nobody drags
 * the button out of a password reset, and nobody stores a design that would
 * only ever be ignored.
 *
 * @param string $event_key Raw event key.
 * @return string Sanitised key, or '' when the event may not own a layout.
 */
function mankai_portal_email_layout_event_key( $event_key ) {
	$event_key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $event_key ) : strtolower( (string) $event_key );
	if ( '' === $event_key ) {
		return '';
	}

	// The wp_* bypass, whether or not required.php has loaded yet.
	if ( function_exists( 'mankai_portal_email_layout_event_bypasses' ) ) {
		if ( mankai_portal_email_layout_event_bypasses( $event_key ) ) {
			return '';
		}
	} elseif ( 0 === strpos( $event_key, 'wp_' ) ) {
		return '';
	}

	// An event nobody has registered cannot own a layout either.
	if ( function_exists( 'mankai_portal_email_layout_event_definition' )
		&& array() === mankai_portal_email_layout_event_definition( $event_key ) ) {
		return '';
	}

	return $event_key;
}

/**
 * The events option, raw.
 *
 * @return array<string, mixed>
 */
function mankai_portal_email_layout_events_option() {
	if ( ! function_exists( 'get_option' ) ) {
		return array();
	}
	$saved = get_option( mankai_portal_email_layout_events_option_key(), array() );
	return is_array( $saved ) ? $saved : array();
}

/**
 * One event's own blocks, sanitised — or null when it has none.
 *
 * Null is the signal to fall back to the starter. An override that sanitises
 * away to nothing is not an override: it falls back too, rather than rendering
 * an email with an empty body.
 *
 * @param string $event_key Event key.
 * @return array<int, array<string, mixed>>|null
 */
function mankai_portal_email_layout_event_blocks( $event_key ) {
	$event_key = mankai_portal_email_layout_event_key( $event_key );
	if ( '' === $event_key ) {
		return null;
	}

	$saved = mankai_portal_email_layout_events_option();
	$row   = $saved['events'][ $event_key ]['layout'] ?? null;
	if ( ! is_array( $row ) || empty( $row['blocks'] ) || ! is_array( $row['blocks'] ) ) {
		return null;
	}

	$blocks = mankai_portal_email_layout_sanitize_blocks( $row['blocks'] );
	return array() === $blocks ? null : $blocks;
}

/**
 * Whether this template has been edited — "Customised for this email".
 *
 * @param string $event_key Event key.
 * @return bool
 */
function mankai_portal_email_layout_event_has_own( $event_key ) {
	return null !== mankai_portal_email_layout_event_blocks( $event_key );
}

/**
 * One block's prop, falling back to a default.
 *
 * @param array<string, mixed> $block   Block.
 * @param string               $prop    Prop name.
 * @param mixed                $default Fallback.
 * @return mixed
 */
function mankai_portal_email_layout_prop( array $block, $prop, $default = '' ) {
	$props = isset( $block['props'] ) && is_array( $block['props'] ) ? $block['props'] : array();
	if ( ! array_key_exists( $prop, $props ) ) {
		return $default;
	}
	$value = $props[ $prop ];
	if ( '' === $value && '' !== $default ) {
		return $default;
	}
	return $value;
}
