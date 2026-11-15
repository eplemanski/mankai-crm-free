<?php
/**
 * Settings > Gallery > Image protection, the Watermark card as nodes: a live preview on a sample photo, with its
 * image, position, opacity and size right under it (kept live by assets/js/settings-watermark.js; the image picker is
 * settings.js). Printed by gallery-protection.php; the browser-drawn page draws the same nodes.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Watermark card.
 *
 * @param array<string,mixed> $wm Watermark settings.
 * @return array<string,mixed> The card.
 */
function mankai_admin_portal_settings_watermark_node( array $wm ) {
	$att  = absint( $wm['attachment_id'] ?? 0 );
	$base = defined( 'MANKAI_PORTAL_URL' ) ? trailingslashit( MANKAI_PORTAL_URL ) : plugins_url( '/', defined( 'MANKAI_PORTAL_FILE' ) ? MANKAI_PORTAL_FILE : __FILE__ );
	// The mark is drawn on each photo as it is served, so its file has to be there and readable
	// here (galleries/watermark-serve.php); when it isn't, watermarked galleries show no previews.
	$fault   = (string) mankai_gallery_wm_mark()['fault'];
	$missing = 'missing' === $fault;
	$mark    = $att && ! $missing ? mankai_admin_portal_settings_watermark_image_url( $att, 'medium' ) : '';
	$thumb   = $att && ! $missing ? mankai_admin_portal_settings_watermark_image_url( $att, array( 120, 60 ) ) : '';
	$pos     = sanitize_key( (string) ( $wm['position'] ?? 'center' ) );

	if ( '' !== $fault ) {
		$status = array( 'cp-admin-status cp-admin-status--warning', 'missing' === $fault ? __( 'File missing', 'mankai-crm' ) : __( 'Can’t be used', 'mankai-crm' ) );
	} else {
		$status = array( 'cp-admin-status ' . ( $att ? 'cp-admin-status--success' : 'cp-admin-status--neutral' ), $att ? __( 'Image set', 'mankai-crm' ) : __( 'No image yet', 'mankai-crm' ) );
	}

	$studio = array_merge(
		array(
			mankai_admin_portal_settings_watermark_preview_node( $base ),
			mankai_admin_portal_settings_watermark_image_row_node( $att, $thumb ),
			mankai_admin_portal_settings_watermark_position_node( $pos ),
		),
		mankai_admin_portal_settings_watermark_slider_nodes( $wm, $pos )
	);
	// A saved change shows on the next photo anyone opens: nothing to update by hand. Photos from
	// before that get their new previews in the background (galleries/preview-rebuild.php).
	$rebuild = mankai_gallery_preview_rebuild_status_text();
	if ( '' !== $rebuild ) {
		$studio[] = mankai_settings_n_row(
			array(
				'label' => __( 'Older photos', 'mankai-crm' ),
				'hint'  => $rebuild,
			),
			array()
		);
	}
	return mankai_settings_n_card(
		'cps-sec-watermark',
		__( 'Watermark', 'mankai-crm' ),
		array(
			'desc' => __( 'Your mark on gallery photos. This is the default for galleries with watermarking on; each gallery can change it.', 'mankai-crm' ),
			'icon' => 'droplet',
			'tone' => 'rose',
		),
		array_merge(
			mankai_admin_portal_settings_watermark_fault_nodes( $fault ),
			array(
				mankai_settings_n_el(
					'div',
					array(
						'class'            => 'cps-wm-studio',
						'id'               => 'cps-wm-studio',
						'data-wm-fallback' => esc_url_raw( $base . 'assets/branding/mankai-logo.png' ),
						'data-wm-mark'     => esc_url_raw( $mark ),
					),
					$studio
				),
			)
		),
		array( mankai_settings_n_el( 'span', array( 'class' => $status[0] ), array( $status[1] ) ) )
	);
}

/**
 * Why the image just chosen wasn't saved (mankai_gallery_wm_accept_mark()), and why the one in use can't be used,
 * at the top of the card. Nothing when all is well. The first is a one-time notice: reading it takes it.
 *
 * @param string $fault Why the saved image can't be used: missing, no_library, unreadable, '' when it can.
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_watermark_fault_nodes( $fault ) {
	$out     = array();
	$refused = mankai_gallery_wm_take_refusal();
	if ( '' !== $refused ) {
		$out[] = mankai_settings_n_notice( $refused, 'danger' );
	}
	if ( '' !== $fault ) {
		/* translators: %s: why the watermark image can't be used, e.g. "its file is no longer on this site" */
		$out[] = mankai_settings_n_notice( sprintf( __( 'This image can’t be used: %s. Until you choose another, clients can’t see photos in galleries with the watermark on.', 'mankai-crm' ), mankai_gallery_wm_fault_text( $fault ) ), 'danger' );
	}
	return $out;
}

/**
 * The preview: a sample photo, the layer the script draws the mark on, and the words over it.
 *
 * @param string $base The plugin's address.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_watermark_preview_node( $base ) {
	return mankai_settings_n_el(
		'div',
		array( 'class' => 'cps-wm-studio__preview' ),
		array(
			mankai_settings_n_el(
				'div',
				array(
					'class' => 'cps-wm-studio__stage',
					'id'    => 'cps-wm-live-stage',
				),
				array(
					mankai_settings_n_el(
						'img',
						array(
							'class'    => 'cps-wm-studio__sample',
							'src'      => esc_url_raw( $base . 'assets/img/settings/watermark-preview.jpg' ),
							'alt'      => __( 'Sample photo showing the watermark', 'mankai-crm' ),
							'width'    => '1440',
							'height'   => '810',
							'decoding' => 'async',
						)
					),
					mankai_settings_n_el(
						'div',
						array(
							'class'       => 'cps-wm-studio__layer',
							'id'          => 'cps-wm-live-layer',
							'aria-hidden' => 'true',
						)
					),
					mankai_settings_n_el( 'span', array( 'class' => 'cps-wm-studio__badge' ), array( __( 'Preview', 'mankai-crm' ) ) ),
					mankai_settings_n_el(
						'p',
						array(
							'class'  => 'cps-wm-studio__empty',
							'id'     => 'cps-wm-live-empty',
							'hidden' => true,
						),
						array( __( 'Showing a sample mark. Choose your image below.', 'mankai-crm' ) )
					),
				)
			),
		)
	);
}

/**
 * The watermark's image URL at a media-library size, from a file that is on disk. A size WordPress made whose file
 * has since gone falls back to the full image, so the tile and the live preview are never blank while the image
 * itself is there (when the image itself is gone, mankai_gallery_wm_mark() says so).
 *
 * @param int          $att  Attachment id.
 * @param string|int[] $size Size name or array( width, height ).
 * @return string The URL.
 */
function mankai_admin_portal_settings_watermark_image_url( $att, $size ) {
	$sized   = image_get_intermediate_size( $att, $size );
	$uploads = wp_get_upload_dir();
	if ( is_array( $sized ) && ! empty( $sized['path'] ) && is_file( trailingslashit( $uploads['basedir'] ) . $sized['path'] ) ) {
		return (string) $sized['url'];
	}
	return (string) wp_get_attachment_url( $att );
}

/**
 * The watermark's image: its thumbnail, Replace and Remove.
 *
 * @param int    $att   Attachment id (0 for none).
 * @param string $thumb The thumbnail's URL ('' for none).
 * @return array<string,mixed> The row.
 */
function mankai_admin_portal_settings_watermark_image_row_node( $att, $thumb ) {
	return mankai_settings_n_row(
		array(
			'label' => __( 'Image', 'mankai-crm' ),
			'hint'  => __( 'A PNG with a transparent background works best. JPG and WebP images work too.', 'mankai-crm' ),
			'for'   => 'cps-wm-pick',
		),
		array(
			mankai_settings_n_el(
				'span',
				array(
					'id'    => 'cps-wm-preview',
					'class' => 'cps-wm-thumb',
				),
				'' !== $thumb ? array(
					mankai_settings_n_el(
						'img',
						array(
							'src'   => esc_url_raw( $thumb ),
							'alt'   => '',
							'class' => 'cps-wm-thumb__img',
						)
					),
				) : array()
			),
			mankai_settings_n_el(
				'input',
				array(
					'type'  => 'hidden',
					'name'  => 'cps[wm][attachment_id]',
					'id'    => 'cps-wm-att-id',
					'value' => (string) $att,
				)
			),
			mankai_settings_n_el(
				'button',
				array(
					'type'  => 'button',
					'id'    => 'cps-wm-pick',
					'class' => 'crm-btn crm-btn--secondary crm-btn--sm',
				),
				array( $att ? __( 'Replace', 'mankai-crm' ) : __( 'Choose image', 'mankai-crm' ) )
			),
			mankai_settings_n_el(
				'button',
				array(
					'type'   => 'button',
					'id'     => 'cps-wm-remove',
					'class'  => 'cps-link-btn',
					'hidden' => ! $att,
				),
				array( __( 'Remove', 'mankai-crm' ) )
			),
		)
	);
}

/**
 * Where the watermark sits: a spot on a small photo frame, or tiled across the photo.
 *
 * @param string $pos Stored position.
 * @return array<string,mixed> The row.
 */
function mankai_admin_portal_settings_watermark_position_node( $pos ) {
	$spots = array(
		'top-left'      => __( 'Top left', 'mankai-crm' ),
		'top-center'    => __( 'Top center', 'mankai-crm' ),
		'top-right'     => __( 'Top right', 'mankai-crm' ),
		'center'        => __( 'Center', 'mankai-crm' ),
		'bottom-left'   => __( 'Bottom left', 'mankai-crm' ),
		'bottom-center' => __( 'Bottom center', 'mankai-crm' ),
		'bottom-right'  => __( 'Bottom right', 'mankai-crm' ),
	);
	$frame = array();
	foreach ( $spots as $key => $label ) {
		$frame[] = mankai_admin_portal_settings_watermark_spot_node( $key, $label, $pos );
	}
	return mankai_settings_n_row(
		array(
			'label' => __( 'Position', 'mankai-crm' ),
			'hint'  => __( 'Click where it sits on the photo, or Tiled to repeat it across the whole photo.', 'mankai-crm' ),
		),
		array(
			mankai_settings_n_el(
				'div',
				array(
					'class'      => 'cps-wm-spots',
					'role'       => 'radiogroup',
					'aria-label' => __( 'Watermark position', 'mankai-crm' ),
				),
				array(
					mankai_settings_n_el( 'span', array( 'class' => 'cps-wm-frame' ), $frame ),
					mankai_admin_portal_settings_watermark_spot_node( 'tiled', __( 'Tiled', 'mankai-crm' ), $pos ),
				)
			),
		)
	);
}

/**
 * One watermark position choice. Tiled shows its name; the frame spots name themselves to screen readers.
 *
 * @param string $key   Position key.
 * @param string $label Position name.
 * @param string $pos   Stored position.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_watermark_spot_node( $key, $label, $pos ) {
	$id    = 'cps-wm-pos-' . $key;
	$tiled = 'tiled' === $key;
	$face  = $tiled
		? array( mankai_settings_n_el( 'span', array( 'class' => 'cps-wm-spot__face' ), array( mankai_settings_n_el( 'span', array( 'class' => 'cps-wm-spot__pattern', 'aria-hidden' => 'true' ) ), $label ) ) ) // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one short element.
		: array(
			mankai_settings_n_el( 'span', array( 'class' => 'cps-wm-spot__face', 'aria-hidden' => 'true' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one short element.
			mankai_settings_n_el( 'span', array( 'class' => 'screen-reader-text' ), array( $label ) ),
		);
	return mankai_settings_n_el(
		'label',
		array(
			'class' => 'cps-wm-spot cps-wm-spot--' . $key,
			'for'   => $id,
			'title' => $tiled ? null : $label,
		),
		array_merge(
			array(
				mankai_settings_n_el(
					'input',
					array(
						'type'            => 'radio',
						'class'           => 'cps-wm-spot__input',
						'id'              => $id,
						'name'            => 'cps[wm][position]',
						'value'           => $key,
						'checked'         => $pos === $key ? 'checked' : null,
						'data-cps-wm-pos' => true,
					)
				),
			),
			$face
		)
	);
}

/**
 * A row whose control is a slider and its value.
 *
 * @param array<string,mixed> $args id, name, value, min, max, step, unit, label, hint.
 * @return array<string,mixed> The row.
 */
function mankai_admin_portal_settings_slider_row_node( array $args ) {
	return mankai_settings_n_row(
		array(
			'label' => (string) $args['label'],
			'hint'  => (string) ( $args['hint'] ?? '' ),
			'for'   => (string) $args['id'],
			'class' => 'cps-row--slider',
		),
		array(
			mankai_settings_n_el(
				'input',
				array(
					'type'             => 'range',
					'class'            => 'cps-slider',
					'id'               => (string) $args['id'],
					'name'             => (string) $args['name'],
					'min'              => (string) $args['min'],
					'max'              => (string) $args['max'],
					'step'             => (string) $args['step'],
					'value'            => (string) $args['value'],
					'data-cps-wm-live' => true,
				)
			),
			mankai_settings_n_el(
				'output',
				array(
					'class' => 'cps-slider__value',
					'id'    => $args['id'] . '-val',
					'for'   => (string) $args['id'],
				),
				array( $args['value'] . $args['unit'] )
			),
		)
	);
}

/**
 * Opacity and size, and the tilt and spacing Tiled uses.
 *
 * @param array<string,mixed> $wm  Watermark settings.
 * @param string              $pos Stored position.
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_watermark_slider_nodes( array $wm, $pos ) {
	$slider = static function ( $id, $name, $value, $min, $max, $unit, $label, $hint = '' ) {
		return mankai_admin_portal_settings_slider_row_node( compact( 'id', 'name', 'value', 'min', 'max', 'unit', 'label', 'hint' ) + array( 'step' => 5 ) );
	};
	return array(
		$slider( 'cps-wm-opacity', 'cps[wm][opacity]', absint( $wm['opacity'] ?? 50 ), 0, 100, '%', __( 'Opacity', 'mankai-crm' ) ),
		$slider( 'cps-wm-size', 'cps[wm][size_percent]', absint( $wm['size_percent'] ?? 40 ), 5, 100, '%', __( 'Size', 'mankai-crm' ), __( 'Share of the photo’s width.', 'mankai-crm' ) ),
		mankai_settings_n_el(
			'div',
			array(
				'id'     => 'cps-wm-tile-opts',
				'class'  => 'cps-reveal',
				'hidden' => 'tiled' !== $pos,
			),
			array(
				$slider( 'cps-wm-tile-angle', 'cps[wm][tile_angle]', (int) ( $wm['tile_angle'] ?? -30 ), -45, 45, '°', __( 'Tilt', 'mankai-crm' ) ),
				$slider( 'cps-wm-tile-spacing', 'cps[wm][tile_spacing]', absint( $wm['tile_spacing'] ?? 15 ), 5, 40, '%', __( 'Space between', 'mankai-crm' ) ),
			)
		),
	);
}
