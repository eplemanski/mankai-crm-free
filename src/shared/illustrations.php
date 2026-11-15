<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * On-brand illustration pack (transparent WebP).
 *
 * @return array<string, string> Key => basename without extension.
 */
function mankai_illust_catalog() {
	return array(
		'golden-hour'          => 'golden-hour',
		'no-upcoming-sessions' => 'no-upcoming-sessions',
		'good-morning'         => 'good-morning',
		'good-evening'         => 'good-evening',
		'blue-hour'            => 'blue-hour',
		'new-client-inquiry'   => 'new-client-inquiry',
		'no-clients'           => 'no-clients',
		'new-message'          => 'new-message',
		'no-messages'          => 'no-messages',
		'session-booked'       => 'session-booked',
		'session-reminder'     => 'session-reminder',
		'contract-pending'     => 'contract-pending',
		'retainer-due'         => 'retainer-due',
		'payment-received'     => 'payment-received',
		'invoice-overdue'      => 'invoice-overdue',
		'expense-recorded'     => 'expense-recorded',
		'gift-card'            => 'gift-card',
		'uploading-photos'     => 'uploading-photos',
		'culling-photos'       => 'culling-photos',
		'empty-gallery'        => 'empty-gallery',
		'gallery-ready'        => 'gallery-ready',
		'client-favorites'     => 'client-favorites',
		'print-order'          => 'print-order',
		'workflow-running'     => 'workflow-running',
		'no-search-results'    => 'no-search-results',
		'error-state'          => 'error-state',
		'offline-state'        => 'offline-state',
	);
}

/**
 * Illustrations that live in the folder of the module that uses them instead of in assets/illustrations/
 * (the Pro document library's covers are in src/pro/doc-starter-library/illustrations/). A module adds its own
 * with the `mankai_illust_module_files` filter, so the free pack never names a file the Free ZIP does not ship.
 *
 * @return array<string, string> Key => path from the plugin folder, without the extension.
 */
function mankai_illust_module_files() {
	$files = apply_filters( 'mankai_illust_module_files', array() );
	return is_array( $files ) ? $files : array();
}

/**
 * Path of an illustration file from the plugin folder.
 *
 * @param string $key Catalog or module key.
 * @return string Empty when the key is unknown.
 */
function mankai_illust_relative_path( $key ) {
	$key = sanitize_key( str_replace( '_', '-', (string) $key ) );
	$map = mankai_illust_catalog();
	if ( isset( $map[ $key ] ) ) {
		return 'assets/illustrations/' . $map[ $key ] . '.webp';
	}
	$module = mankai_illust_module_files();
	if ( ! isset( $module[ $key ] ) || false !== strpos( (string) $module[ $key ], '..' ) ) {
		return '';
	}
	return ltrim( (string) $module[ $key ], '/' ) . '.webp';
}

/**
 * Absolute path for an illustration file.
 *
 * @param string $key Catalog or module key.
 * @return string
 */
function mankai_illust_file( $key ) {
	$rel = mankai_illust_relative_path( $key );
	if ( '' === $rel || ! defined( 'MANKAI_PORTAL_DIR' ) ) {
		return '';
	}
	return trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
}

/**
 * Public URL for an illustration.
 *
 * @param string $key Catalog or module key.
 * @return string
 */
function mankai_illust_url( $key ) {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return '';
	}
	$file = mankai_illust_file( $key );
	if ( '' !== $file && is_readable( $file ) ) {
		return plugins_url( mankai_illust_relative_path( $key ), MANKAI_PORTAL_FILE );
	}
	return '';
}

/**
 * Time-of-day greeting illustration. Afternoon uses golden hour.
 *
 * @return string Catalog key.
 */
function mankai_illust_greeting_key() {
	$hour = (int) current_time( 'G' );
	if ( $hour >= 5 && $hour < 12 ) {
		return 'good-morning';
	}
	if ( $hour >= 17 || $hour < 5 ) {
		return 'good-evening';
	}
	return 'golden-hour';
}

/**
 * Pixel size for a placement recipe.
 *
 * @param string $placement empty|crest|status|hero|overlay|search.
 * @return int
 */
function mankai_illust_placement_size( $placement ) {
	$map       = array(
		'empty'   => 200,
		'crest'   => 136,
		'status'  => 160,
		'hero'    => 176,
		'overlay' => 200,
		'search'  => 180,
	);
	$placement = sanitize_key( (string) $placement );
	return isset( $map[ $placement ] ) ? (int) $map[ $placement ] : 200;
}

/**
 * Decorative img markup.
 *
 * @param string               $key  Catalog key.
 * @param array<string, mixed> $args placement, class, width, height, alt.
 * @return string
 */
function mankai_illust_markup( $key, $args = array() ) {
	ob_start();
	mankai_illust_echo( $key, $args );
	$html = ob_get_clean();
	return (string) $html;
}

/**
 * What the decorative img shows: its address, classes, size and alt text. The printed img
 * (mankai_illust_echo()) and the browser-drawn screens (src/app/) are both made from it.
 *
 * @param string               $key  Catalog key.
 * @param array<string, mixed> $args As for {@see mankai_illust_markup()}.
 * @return array{src:string,class:string,alt:string,width:int,height:int}|null Null when the drawing is missing.
 */
function mankai_illust_parts( $key, $args = array() ) {
	$url = mankai_illust_url( $key );
	if ( '' === $url ) {
		return null;
	}
	$args      = is_array( $args ) ? $args : array();
	$placement = sanitize_key( (string) ( $args['placement'] ?? 'empty' ) );
	$size      = mankai_illust_placement_size( $placement );
	$class     = 'cp-illust cp-illust--' . $placement;
	if ( ! empty( $args['class'] ) ) {
		$class .= ' ' . preg_replace( '/[^A-Za-z0-9 _\-]/', '', (string) $args['class'] );
	}
	return array(
		'src'    => $url,
		'class'  => trim( $class ),
		'alt'    => isset( $args['alt'] ) ? (string) $args['alt'] : '',
		'width'  => isset( $args['width'] ) ? absint( $args['width'] ) : $size,
		'height' => isset( $args['height'] ) ? absint( $args['height'] ) : $size,
	);
}

/**
 * Print the decorative img, with every part escaped as it is printed. Nothing is printed for an unknown key.
 *
 * @param string               $key  Catalog key.
 * @param array<string, mixed> $args placement, class, width, height, alt.
 * @return void
 */
function mankai_illust_echo( $key, $args = array() ) {
	$img = mankai_illust_parts( $key, $args );
	if ( null === $img ) {
		return;
	}
	echo '<img class="' . esc_attr( $img['class'] ) . '" src="' . esc_url( $img['src'] ) . '" alt="' . esc_attr( $img['alt'] ) . '" width="' . absint( $img['width'] ) . '" height="' . absint( $img['height'] ) . '" decoding="async"' . ( '' === $img['alt'] ? ' aria-hidden="true"' : '' ) . ' />';
}

/**
 * First-run empty art, or the search-miss drawing when a filter is on.
 *
 * @param string $first_run_key Catalog key for a true zero state.
 * @param bool   $is_filter     True when records exist but none match.
 * @return string
 */
function mankai_illust_empty_markup( $first_run_key, $is_filter = false ) {
	$key = $is_filter ? 'no-search-results' : $first_run_key;
	return mankai_illust_markup(
		$key,
		array(
			'placement' => $is_filter ? 'search' : 'empty',
			'class'     => 'crm-empty__illust',
		)
	);
}

/**
 * Status-nest wrapper for paperwork, money, and working overlays.
 *
 * @param string $key Catalog key.
 * @return string
 */
function mankai_illust_status_markup( $key ) {
	$img = mankai_illust_markup( $key, array( 'placement' => 'status' ) );
	if ( '' === $img ) {
		return '';
	}
	return '<div class="cp-illust-nest" aria-hidden="true">' . $img . '</div>';
}
