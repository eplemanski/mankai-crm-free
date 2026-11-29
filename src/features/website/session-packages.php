<?php
/**
 * Offering package rows + CRM session-type select (editor). Copied from
 * Photography Theme session-packages-crm.php / investment.php, W9.
 *
 * Public display helpers stay in the theme. `_mankai_st_packages` stays a serialized
 * list of `{ session_type_key, highlight }` rows, capped at 4.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_website_get_portal_session_types' ) ) {
	/**
	 * Session types from Portal Foundation (same source the theme used).
	 *
	 * Guarded because tests/CanvasSessionCardBlockTest.php declares this symbol
	 * at parse time; PHPUnit parses that file even when it is filtered out.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	function mankai_website_get_portal_session_types() {
		if ( ! function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
			return array();
		}
		$settings = mankai_portal_get_portal_foundation_settings();
		$types    = isset( $settings['session_types'] ) && is_array( $settings['session_types'] ) ? $settings['session_types'] : array();
		return array_values( $types );
	}
}

/**
 * Whether a Portal Foundation session-type row is bookable/listable.
 *
 * Missing `active` is treated as active (legacy rows).
 *
 * @param mixed $st Session type row.
 * @return bool
 */
function mankai_website_portal_session_type_is_active( $st ) {
	if ( ! is_array( $st ) ) {
		return false;
	}
	// Archived beats active: a retired type is listed nowhere, but is still
	// resolvable by key for sessions that already reference it
	// (features/session-types/archive.php).
	if ( ! empty( $st['archived'] ) ) {
		return false;
	}
	return ! isset( $st['active'] ) || ! empty( $st['active'] );
}

/**
 * Portal session-type row for a catalog key, including known aliases.
 *
 * @param string $key Session type key.
 * @return array<string,mixed>|null
 */
function mankai_website_portal_session_type_row_for_key( $key ) {
	$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $key ) : strtolower( (string) $key );
	if ( '' === $key || ! function_exists( 'mankai_website_get_portal_session_types' ) ) {
		return null;
	}
	$aliases = function_exists( 'mankai_website_session_type_key_aliases' )
		? mankai_website_session_type_key_aliases( $key )
		: array( $key );
	foreach ( mankai_website_get_portal_session_types() as $st ) {
		if ( ! is_array( $st ) ) {
			continue;
		}
		$k = function_exists( 'sanitize_key' ) ? sanitize_key( (string) ( $st['key'] ?? '' ) ) : (string) ( $st['key'] ?? '' );
		if ( '' !== $k && in_array( $k, $aliases, true ) ) {
			return $st;
		}
	}
	return null;
}

/**
 * Whether a published offering should appear on public catalogs and home lists.
 *
 * Offerings with no CRM package rows stay listed. Offerings whose only
 * catalog-linked types are inactive are hidden. Marketing-only package
 * keys that are not in the catalog stay listed.
 *
 * @param int $post_id Offering ID.
 * @return bool
 */
function mankai_website_offering_is_publicly_listed( $post_id ) {
	$post_id = function_exists( 'absint' ) ? absint( $post_id ) : abs( (int) $post_id );
	if ( $post_id < 1 ) {
		return false;
	}
	$keys = array();
	if ( function_exists( 'mankai_website_session_get_st_package_rows' ) ) {
		foreach ( (array) mankai_website_session_get_st_package_rows( $post_id ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$k = function_exists( 'sanitize_key' ) ? sanitize_key( (string) ( $row['session_type_key'] ?? '' ) ) : (string) ( $row['session_type_key'] ?? '' );
			if ( '' !== $k ) {
				$keys[] = $k;
			}
		}
	}
	if ( ! $keys ) {
		return true;
	}

	$saw_catalog = false;
	foreach ( $keys as $key ) {
		$st = mankai_website_portal_session_type_row_for_key( $key );
		if ( ! is_array( $st ) ) {
			continue;
		}
		$saw_catalog = true;
		if ( mankai_website_portal_session_type_is_active( $st ) ) {
			return true;
		}
	}

	return ! $saw_catalog;
}

/**
 * Published offering IDs that must not appear on public lists.
 *
 * @return array<int,int>
 */
function mankai_website_public_hidden_offering_ids() {
	static $lock  = false;
	static $found = array();
	if ( $lock ) {
		return array();
	}
	// Asked on every query for offerings (ten on one public page); worked out again when a post or a session type changed.
	$types = function_exists( 'mankai_website_get_portal_session_types' ) ? mankai_website_get_portal_session_types() : array();
	$key   = ( function_exists( 'wp_cache_get_last_changed' ) ? wp_cache_get_last_changed( 'posts' ) : '' )
		. '|' . md5( function_exists( 'wp_json_encode' ) ? (string) wp_json_encode( $types ) : (string) count( $types ) );
	if ( isset( $found[ $key ] ) ) {
		return $found[ $key ];
	}
	$lock = true;
	$ids  = array();
	if ( function_exists( 'get_posts' ) ) {
		$posts = get_posts(
			array(
				'post_type'              => 'mankai_session',
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		foreach ( (array) $posts as $id ) {
			$id = (int) $id;
			if ( $id > 0 && ! mankai_website_offering_is_publicly_listed( $id ) ) {
				$ids[] = $id;
			}
		}
	}
	$lock  = false;
	$found = array( $key => $ids );
	return $ids;
}

/**
 * Hide inactive-only offerings from public mankai_session queries (theme home, investment).
 *
 * @param WP_Query $query Query.
 * @return void
 */
function mankai_website_public_exclude_inactive_offerings( $query ) {
	if ( ! is_object( $query ) || ! method_exists( $query, 'get' ) || ! method_exists( $query, 'set' ) ) {
		return;
	}
	if ( function_exists( 'is_admin' ) && is_admin() ) {
		return;
	}
	if ( method_exists( $query, 'is_singular' ) && $query->is_singular( 'mankai_session' ) ) {
		return;
	}
	$type  = $query->get( 'post_type' );
	$types = is_array( $type ) ? $type : array( $type );
	if ( ! in_array( 'mankai_session', $types, true ) ) {
		return;
	}
	$hide = mankai_website_public_hidden_offering_ids();
	if ( ! $hide ) {
		return;
	}
	$not_in = $query->get( 'post__not_in' );
	$not_in = is_array( $not_in ) ? $not_in : array();
	$query->set( 'post__not_in', array_values( array_unique( array_merge( array_map( 'intval', $not_in ), $hide ) ) ) );
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'pre_get_posts', 'mankai_website_public_exclude_inactive_offerings' );
}

/**
 * Options for package row &lt;select&gt; (key + label).
 *
 * @return array<int,array{key:string,label:string}>
 */
function mankai_website_session_crm_type_options_for_select() {
	$out = array();
	foreach ( mankai_website_get_portal_session_types() as $st ) {
		if ( ! is_array( $st ) ) {
			continue;
		}
		$k = sanitize_key( $st['key'] ?? '' );
		if ( '' === $k ) {
			continue;
		}
		// Inactive is offered with a label hint; archived is not offered at all.
		if ( ! empty( $st['archived'] ) ) {
			continue;
		}
		$label = trim( (string) ( $st['label'] ?? $k ) );
		if ( isset( $st['active'] ) && empty( $st['active'] ) ) {
			$label .= ' (' . __( 'inactive', 'mankai-crm' ) . ')';
		}
		$out[] = array(
			'key'   => $k,
			'label' => $label,
		);
	}
	return $out;
}

/**
 * Maximum CRM-backed pricing rows per session offering.
 *
 * Uses the same filter the theme registered so a site-level cap stays shared.
 *
 * @return int
 */
function mankai_website_session_st_packages_max() {
	if ( function_exists( 'mankai_session_st_packages_max' ) ) {
		return (int) mankai_session_st_packages_max();
	}
	return (int) apply_filters( 'mankai_session_st_packages_max', 4 );
}

/**
 * Sanitize posted or in-memory ST package rows. Caps length. Does not write.
 *
 * @param mixed $rows Raw rows.
 * @return array<int,array{session_type_key:string,highlight:int}>
 */
function mankai_website_sanitize_st_package_rows( $rows ) {
	$clean = array();
	if ( ! is_array( $rows ) ) {
		return $clean;
	}
	$seen = array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$k = sanitize_key( $row['session_type_key'] ?? '' );
		if ( '' === $k || isset( $seen[ $k ] ) ) {
			continue;
		}
		$seen[ $k ] = true;
		$clean[]    = array(
			'session_type_key' => $k,
			'highlight'        => ! empty( $row['highlight'] ) ? 1 : 0,
		);
	}
	$max = mankai_website_session_st_packages_max();
	if ( $max > 0 && count( $clean ) > $max ) {
		$clean = array_slice( $clean, 0, $max );
	}
	return $clean;
}

if ( ! function_exists( 'mankai_website_session_get_st_package_rows' ) ) {
	/**
	 * Stored rows: session_type_key + highlight only.
	 *
	 * Guarded because tests/CanvasSessionCardBlockTest.php declares this symbol
	 * at parse time; PHPUnit parses that file even when it is filtered out.
	 *
	 * @param int $post_id Post ID.
	 * @return array<int,array{session_type_key:string,highlight:int}>
	 */
	function mankai_website_session_get_st_package_rows( $post_id ) {
		$post_id = absint( $post_id );
		$raw     = get_post_meta( $post_id, '_mankai_st_packages', true );
		$rows    = $raw ? maybe_unserialize( $raw ) : array();
		return mankai_website_sanitize_st_package_rows( is_array( $rows ) ? $rows : array() );
	}
}

/**
 * Package cards for one offering, from its stored `_mankai_st_packages` rows.
 *
 * D15 (§2.3): the thin resolver a page builder's widget calls, so nothing
 * duplicates the `_mankai_st_packages` → session type → `/book/?form=<key>` chain.
 * Row order is the studio's; a row pointing at a deleted session type drops out
 * rather than printing an empty card.
 *
 * @param int $post_id Offering post ID.
 * @return array<int,array<string,mixed>>
 */
function mankai_website_offering_package_cards( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 || ! function_exists( 'mankai_session_type_cards_for_keys' ) ) {
		return array();
	}

	$keys       = array();
	$highlights = array();
	foreach ( mankai_website_session_get_st_package_rows( $post_id ) as $row ) {
		$key = sanitize_key( (string) ( $row['session_type_key'] ?? '' ) );
		if ( '' === $key ) {
			continue;
		}
		$keys[]             = $key;
		$highlights[ $key ] = ! empty( $row['highlight'] );
	}

	return mankai_session_type_cards_for_keys( $keys, $highlights );
}

/**
 * Persist `_mankai_st_packages` from the editor's fields. Shape unchanged (serialize).
 *
 * @param int                 $post_id Offering post ID.
 * @param array<string,mixed> $in      The form's fields, not slashed.
 */
function mankai_website_persist_st_packages( $post_id, array $in ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return;
	}
	if ( isset( $in['_mankai_st_packages'] ) && is_array( $in['_mankai_st_packages'] ) ) {
		$clean = mankai_website_sanitize_st_package_rows( $in['_mankai_st_packages'] );
		update_post_meta( $post_id, '_mankai_st_packages', serialize( $clean ) );
	} else {
		delete_post_meta( $post_id, '_mankai_st_packages' );
	}
}

/**
 * One CRM-backed package row (session type + highlight).
 *
 * @param int                                            $index   Row index.
 * @param array{session_type_key?:string,highlight?:int} $row     Saved row.
 * @param array<int,array{key:string,label:string}>      $options Dropdown options.
 * @param array<string,mixed>                            $args    `layout` default|rail.
 */
function mankai_website_render_crm_st_package_row( $index, $row, $options, $args = array() ) {
	$args  = wp_parse_args( $args, array( 'layout' => 'default' ) );
	$index = (int) $index;
	$key   = isset( $row['session_type_key'] ) ? sanitize_key( $row['session_type_key'] ) : '';
	$hl    = ! empty( $row['highlight'] );
	$pre   = '_mankai_st_packages[' . $index . ']';
	$rail  = ( 'rail' === $args['layout'] );

	if ( $rail ) {
		$hl_id = 'mk-st-pkg-hl-' . $index;
		?>
	<div class="mk-package-row mk-package-row--crm mk-st-package-row mk-session-rail-pkg">
		<div class="mk-session-rail-pkg__field">
			<select name="<?php echo esc_attr( $pre ); ?>[session_type_key]" id="mk-st-pkg-<?php echo esc_attr( (string) $index ); ?>" class="cp-doc-editor-rail__control mk-st-package__select" title="<?php esc_attr_e( 'Session type', 'mankai-crm' ); ?>">
				<option value=""><?php esc_html_e( '- Select session type -', 'mankai-crm' ); ?></option>
				<?php foreach ( $options as $opt ) : ?>
					<option value="<?php echo esc_attr( $opt['key'] ); ?>" <?php selected( $key, $opt['key'] ); ?>><?php echo esc_html( $opt['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="button" class="mk-remove-package mk-st-package__remove mk-session-rail-pkg__remove mk-session-rail-icon-btn" aria-label="<?php esc_attr_e( 'Remove package', 'mankai-crm' ); ?>" title="<?php esc_attr_e( 'Remove', 'mankai-crm' ); ?>"><?php echo function_exists( 'mankai_website_session_rail_close_icon_html' ) ? mankai_website_session_rail_close_icon_html() : '&times;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG helper. ?></button>
		</div>
		<div class="mk-session-rail-pkg__highlight">
			<input type="hidden" name="<?php echo esc_attr( $pre ); ?>[highlight]" value="0" />
			<div class="mk-session-switch-row mk-session-switch-row--compact">
				<label class="mk-session-switch-row__title" for="<?php echo esc_attr( $hl_id ); ?>"><?php esc_html_e( 'Highlight', 'mankai-crm' ); ?></label>
				<label class="mk-session-switch">
					<input type="checkbox" class="mk-session-switch__input" name="<?php echo esc_attr( $pre ); ?>[highlight]" value="1" id="<?php echo esc_attr( $hl_id ); ?>" role="switch" <?php checked( $hl ); ?> />
					<span class="mk-session-switch__track" aria-hidden="true"></span>
				</label>
			</div>
		</div>
	</div>
		<?php
		return;
	}
	?>
	<div class="mk-package-row mk-package-row--crm mk-st-package-row">
		<div class="mk-st-package__head">
			<label class="mk-st-package__label" for="mk-st-pkg-<?php echo esc_attr( (string) $index ); ?>"><?php esc_html_e( 'CRM session type', 'mankai-crm' ); ?></label>
			<div class="mk-st-package__actions">
				<label class="mk-st-package__toggle">
					<span class="mk-st-package__toggle-text"><?php esc_html_e( 'Highlight', 'mankai-crm' ); ?></span>
					<input type="hidden" name="<?php echo esc_attr( $pre ); ?>[highlight]" value="0" />
					<input type="checkbox" name="<?php echo esc_attr( $pre ); ?>[highlight]" value="1" class="mk-st-package__toggle-input" role="switch" <?php checked( $hl ); ?> />
					<span class="mk-st-package__toggle-track" aria-hidden="true"><span class="mk-st-package__toggle-thumb"></span></span>
				</label>
				<button type="button" class="mk-remove-package mk-st-package__remove" aria-label="<?php esc_attr_e( 'Remove package', 'mankai-crm' ); ?>" title="<?php esc_attr_e( 'Remove', 'mankai-crm' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
			</div>
		</div>
		<div class="mk-st-package__select-wrap">
			<select name="<?php echo esc_attr( $pre ); ?>[session_type_key]" id="mk-st-pkg-<?php echo esc_attr( (string) $index ); ?>" class="mk-st-package__select widefat" title="<?php esc_attr_e( 'Choose a CRM session type for this package row', 'mankai-crm' ); ?>">
				<option value=""><?php esc_html_e( '- Select -', 'mankai-crm' ); ?></option>
				<?php foreach ( $options as $opt ) : ?>
					<option value="<?php echo esc_attr( $opt['key'] ); ?>" <?php selected( $key, $opt['key'] ); ?>><?php echo esc_html( $opt['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
	</div>
	<?php
}

/**
 * Packages panel for the MkPortal offering editor rail.
 *
 * @param \WP_Post $post Offering post.
 */
function mankai_website_render_offering_packages_panel( $post ) {
	if ( ! ( $post instanceof WP_Post ) ) {
		return;
	}
	$st_rows         = mankai_website_session_get_st_package_rows( $post->ID );
	$crm_options     = mankai_website_session_crm_type_options_for_select();
	$mk_st_pkg_max   = mankai_website_session_st_packages_max();
	$mk_pkg_count    = is_array( $st_rows ) ? count( $st_rows ) : 0;
	$mk_at_max       = ! empty( $crm_options ) && $mk_pkg_count >= $mk_st_pkg_max;
	$mk_add_disabled = empty( $crm_options ) || $mk_pkg_count >= $mk_st_pkg_max;
	$mk_has_rows     = ! empty( $st_rows );
	?>
	<div class="cp-doc-editor-rail__field mk-session-rail-packages<?php echo $mk_has_rows ? '' : ' is-empty'; ?>" data-mk-session-packages>
		<div class="mk-session-rail-gallery__head">
			<span class="cp-doc-editor-rail__label"><?php esc_html_e( 'Packages', 'mankai-crm' ); ?></span>
			<div class="mk-session-rail-gallery__actions">
				<button type="button" id="mk-add-package" class="mk-session-rail-gallery__btn" <?php echo $mk_at_max ? 'hidden disabled' : ( $mk_add_disabled ? 'disabled' : '' ); ?> data-max-packages="<?php echo esc_attr( (string) $mk_st_pkg_max ); ?>"><?php esc_html_e( 'Add', 'mankai-crm' ); ?></button>
				<span id="mk-add-package-max" class="mk-session-rail-gallery__max"<?php echo $mk_at_max ? '' : ' hidden'; ?>><?php echo esc_html( sprintf( /* translators: %d: maximum package rows. */ __( 'Max %d', 'mankai-crm' ), $mk_st_pkg_max ) ); ?></span>
			</div>
		</div>
		<?php if ( empty( $crm_options ) ) : ?>
			<p class="cp-doc-editor-rail__hint"><?php esc_html_e( 'No session types yet. Add them under Booking setup → Session Types.', 'mankai-crm' ); ?></p>
		<?php endif; ?>
		<div id="mk-packages-wrap" class="mk-session-rail-packages__list">
			<?php
			if ( $mk_has_rows ) {
				foreach ( $st_rows as $idx => $row ) {
					mankai_website_render_crm_st_package_row( (int) $idx, $row, $crm_options, array( 'layout' => 'rail' ) );
				}
			}
			?>
		</div>
		<button type="button" class="mk-session-rail-packages__empty" id="mk-packages-empty-add" <?php echo $mk_add_disabled ? 'disabled' : ''; ?>><?php esc_html_e( 'Add a package', 'mankai-crm' ); ?></button>
	</div>
	<?php
}

/**
 * Script for the package rows and the session gallery picker (MkPortal edit).
 *
 * @param int $post_id Session post ID.
 */
function mankai_website_print_package_gallery_scripts( $post_id ) {
	$post_id   = absint( $post_id );
	$st_rows   = mankai_website_session_get_st_package_rows( $post_id );
	$crm_opts  = mankai_website_session_crm_type_options_for_select();
	$row_count = is_array( $st_rows ) ? count( $st_rows ) : 0;
	$mk_st_max = mankai_website_session_st_packages_max();
	wp_enqueue_media(); // The package image pickers open the media modal.
	mankai_portal_print_script_file(
		'mankai-website-session-packages',
		'assets/js/website-session-packages.js',
		array(
			'mankaiSessionPackages' => array(
				'rowCount' => (int) $row_count,
				'options'  => $crm_opts,
				'max'      => (int) $mk_st_max,
				'i18n'     => array(
					'sessionType'       => esc_attr__( 'Session type', 'mankai-crm' ),
					'selectSessionType' => esc_html__( '- Select session type -', 'mankai-crm' ),
					'removePackage'     => esc_attr__( 'Remove package', 'mankai-crm' ),
					'remove'            => esc_attr__( 'Remove', 'mankai-crm' ),
					'highlight'         => esc_html__( 'Highlight', 'mankai-crm' ),
					'crmSessionType'    => esc_html__( 'CRM session type', 'mankai-crm' ),
					'selectPlaceholder' => esc_html__( '- Select -', 'mankai-crm' ),
					'removeImage'       => esc_attr__( 'Remove image', 'mankai-crm' ),
					'pickTitle'         => __( 'Select Gallery Images', 'mankai-crm' ),
					'pickButton'        => __( 'Add to Gallery', 'mankai-crm' ),
				),
			),
		)
	);
}
