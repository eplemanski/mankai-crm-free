<?php
/**
 * Settings > Client Access > Login page, the parts under the card as nodes (settings-nodes.php): the live preview of
 * the sign-in screen, the rows that open the panels, and the Look panel. The PHP page prints them and the browser
 * draws the same nodes; assets/js/settings-login.js keeps the preview in step with the panels by the data attributes
 * these nodes carry. What Mankai Pro adds (the layout, fonts, button shape and spacing, the screen text and the
 * background photos) arrives as nodes through the filters named below (src/pro/login-design/app/).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An element node with a class and attributes.
 *
 * @param string                  $tag   Tag.
 * @param string                  $class Class list.
 * @param array<int,array|string> $kids  Children.
 * @param array<string,mixed>     $attrs More attributes.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_login_el( $tag, $class, array $kids = array(), array $attrs = array() ) {
	return mankai_settings_n_el( $tag, array_merge( array( 'class' => '' !== $class ? $class : null ), $attrs ), $kids );
}

/**
 * The sign-in form of the preview: the logo, the heading and line, two fake fields and the button.
 *
 * @param array<string,mixed> $cfg Login settings.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_login_stage_form_node( array $cfg ) {
	$title = mankai_portal_login_screen_text( $cfg, 'login_title' );
	$logo  = mankai_admin_portal_settings_login_logo( $cfg );
	$el    = 'mankai_admin_portal_settings_login_el';
	if ( '' !== $logo ) {
		$logo_node = mankai_settings_n_el(
			'img',
			array(
				'class'               => 'cps-lp-preview__logo',
				'data-cps-lp-preview' => 'logo',
				'src'                 => esc_url_raw( $logo ),
				'alt'                 => '',
			)
		);
	} else {
		$logo_node = $el( 'div', 'cps-lp-preview__logo cps-lp-preview__logo--empty', array( __( 'Logo', 'mankai-crm' ) ), array( 'data-cps-lp-preview' => 'logo' ) );
	}
	return $el(
		'div',
		'cps-lp-stage__form',
		array(
			$el(
				'div',
				'cps-lp-stage__panel',
				array(
					$logo_node,
					$el( 'h3', 'cps-lp-preview__title', array( '' !== $title ? $title : __( 'Welcome back', 'mankai-crm' ) ), array( 'data-cps-lp-preview' => 'login_title' ) ),
					$el( 'p', 'cps-lp-preview__subtitle', array( mankai_portal_login_screen_text( $cfg, 'login_subtitle' ) ), array( 'data-cps-lp-preview' => 'login_subtitle' ) ),
					$el( 'div', 'cps-lp-preview__fake-field', array( __( 'Email or username', 'mankai-crm' ) ), array( 'aria-hidden' => 'true' ) ),
					$el( 'div', 'cps-lp-preview__fake-field', array( __( 'Password', 'mankai-crm' ) ), array( 'aria-hidden' => 'true' ) ),
					$el( 'div', 'cps-lp-preview__btn', array( __( 'Log In', 'mankai-crm' ) ), array( 'data-cps-lp-preview' => 'btn' ) ),
				)
			),
		)
	);
}

/**
 * The preview stage: the sign-in form beside (or over) the background photos.
 *
 * @param array<string,mixed> $cfg    Login settings.
 * @param string              $layout Layout key.
 * @param string[]            $slides Background image URLs.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_login_stage_node( array $cfg, $layout, array $slides ) {
	$primary = sanitize_hex_color( (string) ( $cfg['color_primary'] ?? '' ) );
	$primary = $primary ? $primary : '#0a0a0a';
	$hover   = sanitize_hex_color( (string) ( $cfg['color_primary_hover'] ?? '' ) );
	$hover   = $hover ? $hover : '#262626';
	$on      = mankai_portal_login_colour_is_dark( $primary ) ? '#fff' : '#0a0a0a';
	$shape   = in_array( $cfg['button_radius'] ?? '', array( 'pill', 'square' ), true ) ? $cfg['button_radius'] : 'rounded';
	$shell   = 'cps-lp-stage__shell cps-lp-stage__shell--' . $layout . ( $slides ? '' : ' cps-lp-stage__shell--no-slides' ) . ' cps-lp-stage__shell--btn-' . $shape;
	$el      = 'mankai_admin_portal_settings_login_el';
	$media   = array();
	foreach ( $slides as $i => $url ) {
		$media[] = $el( 'div', 'cps-lp-stage__slide' . ( 0 === $i ? ' is-active' : '' ), array(), array( 'style' => "background-image:url('" . esc_url_raw( $url ) . "');" ) );
	}
	if ( count( $slides ) > 1 ) {
		$dots = array();
		foreach ( $slides as $i => $url ) {
			$dots[] = $el( 'span', 'cps-lp-stage__dot' . ( 0 === $i ? ' is-active' : '' ) );
		}
		$media[] = $el( 'div', 'cps-lp-stage__dots', $dots, array( 'data-cps-lp-preview' => 'dots' ) );
	}
	return $el(
		'div',
		'cps-lp-stage',
		array(
			$el(
				'div',
				$shell,
				array(
					mankai_admin_portal_settings_login_stage_form_node( $cfg ),
					$el(
						'div',
						'cps-lp-stage__media',
						$media,
						array(
							'data-cps-lp-preview' => 'media',
							'aria-hidden'         => 'true',
						)
					),
				),
				array(
					'data-cps-lp-preview' => 'shell',
					'data-layout'         => $layout,
					'style'               => '--cps-lp-c1:' . $primary . ';--cps-lp-c2:' . $hover . ';--cps-lp-on:' . $on . ';',
				)
			),
		),
		array( 'data-cps-lp-preview' => 'stage' )
	);
}

/**
 * The Edit pill that opens a panel (mankai_admin_portal_edit_pill()): the label, then a chevron.
 *
 * @param string $panel The panel's id.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_login_edit_pill_node( $panel ) {
	return mankai_settings_n_el(
		'button',
		array(
			'class'                => 'crm-btn crm-btn--edit',
			'data-cps-drawer-open' => $panel,
			'type'                 => 'button',
		),
		array(
			__( 'Edit', 'mankai-crm' ),
			mankai_settings_n_el(
				'svg',
				array(
					'class'           => 'cp-bar-icon cp-bar-icon--chevron-right',
					'viewBox'         => '0 0 24 24',
					'width'           => '16',
					'height'          => '16',
					'fill'            => 'none',
					'stroke'          => 'currentColor',
					'stroke-width'    => '1.75',
					'stroke-linecap'  => 'round',
					'stroke-linejoin' => 'round',
					'aria-hidden'     => 'true',
					'focusable'       => 'false',
				),
				array( mankai_settings_n_el( 'path', array( 'd' => 'm9 18 6-6-6-6' ) ) )
			),
		)
	);
}

/**
 * The parts under the preview, each with what is set and an Edit button.
 *
 * Free has the Look row only. Mankai Pro changes its line and adds the Screen text and Background photos rows
 * through the filter.
 *
 * @param array<string,mixed> $cfg     Login settings.
 * @param array<string,mixed> $context layout, layout_label, slides (URLs), registration_on, not_set.
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_login_summary_nodes( array $cfg, array $context ) {
	$parts = array(
		array( 'look', __( 'Look', 'mankai-crm' ), array( __( 'Your logo and button colors.', 'mankai-crm' ) ) ),
	);
	/**
	 * Filters the rows under the login preview: array( id, label, nodes ). The id names the panel the row's Edit
	 * button opens (cps-lp-drawer-<id>); the nodes are the line under the label: text, and span or strong element
	 * nodes that carry data-cps-lp-preview.
	 *
	 * @param array<int,array<int,mixed>> $parts   The rows.
	 * @param array<string,mixed>         $cfg     Login settings.
	 * @param array<string,mixed>         $context layout, layout_label, slides (URLs), registration_on, not_set.
	 */
	$parts = apply_filters( 'mankai_admin_portal_settings_login_summary_part_nodes', $parts, $cfg, $context );
	$parts = mankai_admin_portal_settings_login_legacy_summary_parts( (array) $parts, $cfg, $context );
	$el    = 'mankai_admin_portal_settings_login_el';
	$rows  = array();
	foreach ( (array) $parts as $part ) {
		$rows[] = $el(
			'div',
			'cps-row cps-lp-part',
			array(
				$el(
					'div',
					'cps-row__text',
					array(
						$el( 'span', 'cps-row__label', array( (string) $part[1] ) ),
						$el( 'p', 'cps-row__hint', (array) $part[2] ),
					)
				),
				$el( 'div', 'cps-row__control', array( mankai_admin_portal_settings_login_edit_pill_node( 'cps-lp-drawer-' . $part[0] ) ) ),
			)
		);
	}
	return $rows;
}

/**
 * The rows under the preview run through the old mankai_admin_portal_settings_login_summary_parts filter too, when
 * something listens on it, in its old shape: array( id, label, HTML ). A row it leaves as it was keeps its nodes; a
 * line it changes or adds is kept as a server-made piece, with only the tags the old filter allowed (span and strong
 * carrying data-cps-lp-preview).
 *
 * @param array<int,mixed>    $parts   Rows: array( id, label, nodes ).
 * @param array<string,mixed> $cfg     Login settings.
 * @param array<string,mixed> $context layout, layout_label, slides (URLs), registration_on, not_set.
 * @return array<int,array<int,mixed>>
 */
function mankai_admin_portal_settings_login_legacy_summary_parts( array $parts, array $cfg, array $context ) {
	$old = 'mankai_admin_portal_settings_login_summary_parts';
	if ( ! has_filter( $old ) ) {
		return $parts;
	}
	$lines = array();
	$rows  = array();
	foreach ( $parts as $i => $part ) {
		ob_start();
		mankai_settings_print( (array) $part[2] );
		$lines[ $i ] = (string) ob_get_clean();
		$rows[ $i ]  = array( $part[0], $part[1], $lines[ $i ] );
	}
	$rows  = apply_filters( $old, $rows, $cfg, $context ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the plugin's own old filter name.
	$kept  = array();
	$allow = array(
		'span'   => array( 'data-cps-lp-preview' => true ),
		'strong' => array( 'data-cps-lp-preview' => true ),
	);
	foreach ( (array) $rows as $i => $row ) {
		if ( ! is_array( $row ) || ! isset( $row[0], $row[1], $row[2] ) ) {
			continue;
		}
		if ( ! is_string( $row[2] ) || ( isset( $lines[ $i ] ) && $lines[ $i ] === $row[2] && $parts[ $i ][0] === $row[0] ) ) {
			$kept[] = is_string( $row[2] ) ? array( $row[0], $row[1], $parts[ $i ][2] ) : $row;
			continue;
		}
		$html   = wp_kses( $row[2], $allow );
		$kept[] = array(
			$row[0],
			$row[1],
			array(
				mankai_settings_n_piece(
					static function () use ( $html ) {
						echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() above, the old filter's tags.
					}
				),
			),
		);
	}
	return $kept;
}

/**
 * The preview and the rows under it, in their box.
 *
 * @param array<string,mixed> $cfg     Login settings.
 * @param string              $layout  Layout key.
 * @param string[]            $slides  Background image URLs.
 * @param array<string,mixed> $context layout, layout_label, slides (URLs), registration_on, not_set.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_login_preview_node( array $cfg, $layout, array $slides, array $context ) {
	return mankai_admin_portal_settings_login_el(
		'div',
		'cps-lp-preview',
		array_merge(
			array( mankai_admin_portal_settings_login_stage_node( $cfg, $layout, $slides ) ),
			mankai_admin_portal_settings_login_summary_nodes( $cfg, $context )
		),
		array( 'id' => 'cps-lp-preview' )
	);
}

/**
 * The Look panel's Logo field: the address box with Upload, and the stored picture's id.
 *
 * @param array<string,mixed> $cfg Login settings.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_login_logo_field_node( array $cfg ) {
	return mankai_settings_n_drawer_field(
		__( 'Logo', 'mankai-crm' ),
		'cps-login-logo',
		array(
			mankai_settings_n_input(
				array(
					'type'        => 'url',
					'id'          => 'cps-login-logo',
					'name'        => 'cps[login_logo_url]',
					'value'       => (string) ( $cfg['logo_url'] ?? '' ),
					'placeholder' => __( 'Uses your main logo', 'mankai-crm' ),
					'attrs'       => array( 'data-cps-lp-field' => 'logo_url' ),
					'button'      => array(
						'label' => __( 'Upload', 'mankai-crm' ),
						'attrs' => array( 'id' => 'cps-login-logo-upload' ),
					),
				)
			),
			mankai_settings_n_el(
				'input',
				array(
					'type'  => 'hidden',
					'name'  => 'cps[login_logo_id]',
					'id'    => 'cps-login-logo-id',
					'value' => (string) absint( $cfg['logo_id'] ?? 0 ),
				)
			),
		),
		__( 'Leave it empty to use the main logo from General.', 'mankai-crm' )
	);
}

/**
 * The Look panel's two button colors, side by side.
 *
 * @param array<string,mixed> $cfg Login settings.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_login_colors_node( array $cfg ) {
	$fields = array();
	foreach ( array(
		array( 'login_color_primary', __( 'Button color', 'mankai-crm' ), 'color_primary', '#0a0a0a', 'primary' ),
		array( 'login_color_primary_hover', __( 'Button color on hover', 'mankai-crm' ), 'color_primary_hover', '#262626', 'hover' ),
	) as $c ) {
		$value    = sanitize_hex_color( (string) ( $cfg[ $c[2] ] ?? '' ) );
		$fields[] = mankai_settings_n_drawer_field(
			$c[1],
			'',
			array(
				mankai_settings_n_color(
					array(
						'name'    => 'cps[' . $c[0] . ']',
						'value'   => $value ? $value : $c[3],
						'default' => $c[3],
						'attrs'   => array( 'data-cps-lp-field' => $c[4] ),
					)
				),
			)
		);
	}
	return mankai_admin_portal_settings_login_el( 'div', 'cps-dgrid', $fields );
}

/**
 * Look panel: the logo and the two button colors. Mankai Pro adds the layout, fonts, button shape and spacing
 * through the filters at the top and bottom; what a callback still on the old look_start and look_end actions prints
 * follows each, as a server-made piece.
 *
 * @param array<string,mixed> $cfg    Login settings.
 * @param string              $layout Layout key.
 * @return array<string,mixed> A panel node.
 */
function mankai_admin_portal_settings_login_look_drawer_node( array $cfg, $layout ) {
	/**
	 * Nodes at the top of the Look panel, before Branding: Mankai Pro adds the Layout choice here
	 * (src/pro/login-design/).
	 *
	 * @param array<int,array<string,mixed>> $nodes  Nodes, empty without a module.
	 * @param array<string,mixed>            $cfg    Login settings.
	 * @param string                         $layout Layout key.
	 */
	$start = apply_filters( 'mankai_admin_portal_settings_login_look_start_nodes', array(), $cfg, $layout );
	/**
	 * Nodes at the end of the Look panel, after the button colors: Mankai Pro adds the fonts, button shape and
	 * spacing here (src/pro/login-design/).
	 *
	 * @param array<int,array<string,mixed>> $nodes  Nodes, empty without a module.
	 * @param array<string,mixed>            $cfg    Login settings.
	 * @param string                         $layout Layout key.
	 */
	$end  = apply_filters( 'mankai_admin_portal_settings_login_look_end_nodes', array(), $cfg, $layout );
	$body = array_merge(
		is_array( $start ) ? array_values( $start ) : array(),
		mankai_settings_n_legacy_action( 'mankai_admin_portal_settings_login_look_start', array( $cfg, $layout ) ),
		array(
			mankai_settings_n_drawer_section( __( 'Branding', 'mankai-crm' ) ),
			mankai_admin_portal_settings_login_logo_field_node( $cfg ),
			mankai_admin_portal_settings_login_colors_node( $cfg ),
		),
		is_array( $end ) ? array_values( $end ) : array(),
		mankai_settings_n_legacy_action( 'mankai_admin_portal_settings_login_look_end', array( $cfg, $layout ) )
	);
	return mankai_settings_n_drawer( 'cps-lp-drawer-look', __( 'Look', 'mankai-crm' ), $body );
}

/**
 * The panels' root: the Look panel and the panels a module adds after it, then what a callback still on the old
 * mankai_admin_portal_settings_login_drawers action prints, as a server-made piece.
 *
 * @param array<string,mixed> $cfg     Login settings.
 * @param string              $layout  Layout key.
 * @param array<string,mixed> $context layout, layout_label, slides (URLs), registration_on, not_set.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_login_drawers_node( array $cfg, $layout, array $context ) {
	/**
	 * Panels after the Look panel, as nodes: Mankai Pro adds the Screen text and Background photos panels here
	 * (src/pro/login-design/).
	 *
	 * @param array<int,array<string,mixed>> $nodes   Nodes, empty without a module.
	 * @param array<string,mixed>            $cfg     Login settings.
	 * @param array<string,mixed>            $context layout, layout_label, slides (URLs), registration_on, not_set.
	 */
	$more = apply_filters( 'mankai_admin_portal_settings_login_drawer_nodes', array(), $cfg, $context );
	return mankai_settings_n_el(
		'div',
		array(
			'class' => 'cps-lp-drawers',
			'id'    => 'cps-lp-drawer-root',
		),
		array_merge(
			array( mankai_admin_portal_settings_login_look_drawer_node( $cfg, $layout ) ),
			is_array( $more ) ? array_values( $more ) : array(),
			mankai_settings_n_legacy_action( 'mankai_admin_portal_settings_login_drawers', array( $cfg, $context ) )
		)
	);
}
