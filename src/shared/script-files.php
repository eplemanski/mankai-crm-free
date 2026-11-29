<?php
/**
 * Printing a plugin script file in place, with its data just before it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints a script file from the plugin where the call is, with its data as window properties just
 * before it: for page scripts that used to print inline and must still run at the same point in the
 * page. The file is versioned by its modification time; nothing prints if it is missing. A handle
 * prints once per request.
 *
 * @param string $handle  Script handle.
 * @param string $rel     Path from the plugin root, e.g. 'assets/js/settings.js'.
 * @param array  $globals Window property => JSON-encodable data, e.g. array( 'mankaiSettings' => $data ).
 * @param array  $deps    Script handles that print first.
 * @return void
 */
function mankai_portal_print_script_file( $handle, $rel, array $globals = array(), array $deps = array() ) {
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( ! file_exists( $path ) ) {
		return;
	}
	// Markup captured for a browser-drawn screen names the file and its data instead (src/app/pane-scripts.php).
	if ( apply_filters( 'mankai_portal_print_script_file_pre', false, (string) $handle, (string) $rel, $globals ) ) {
		return;
	}
	wp_register_script( $handle, trailingslashit( MANKAI_PORTAL_URL ) . $rel, $deps, (string) filemtime( $path ), true );
	$data_js = mankai_portal_script_globals_js( $globals );
	if ( '' !== $data_js ) {
		wp_add_inline_script( $handle, $data_js, 'before' );
	}
	wp_print_scripts( $handle );
}

/**
 * Prints a script that only sets data (window properties), where the call is: a handle with no file and the data
 * added to it. Markup captured for a browser-drawn screen takes the data instead (src/app/pane-scripts.php).
 *
 * @param string $handle  Script handle.
 * @param array  $globals Window property => JSON-encodable data.
 * @return void
 */
function mankai_portal_print_script_data( $handle, array $globals ) {
	if ( apply_filters( 'mankai_portal_print_script_data_pre', false, (string) $handle, $globals ) ) {
		return;
	}
	wp_register_script( $handle, false, array(), defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : false, true );
	wp_add_inline_script( $handle, mankai_portal_script_globals_js( $globals ) );
	wp_print_scripts( $handle );
}

/**
 * Prints a script file from the plugin as an inline script where the call is, with its data as window
 * properties just before its code: for scripts inside HTML that the workspace fetches into the page (slide-over
 * panels, the session edit screen). That markup is live as soon as it is injected, and the workspace runs
 * an inline script at that moment but loads an external file later; in that gap a save button pressed
 * would submit the form natively, and a panel switched would hand the late script the next panel's data.
 * Full-page scripts use mankai_portal_print_script_file(). Every call prints its own copy (no once-per-request
 * rule), as the inline tag it replaces did. Nothing prints if the file is missing. A script end tag inside
 * the file is written escaped.
 *
 * @param string $handle  Script name, printed as the tag's data-cp-script attribute.
 * @param string $rel     Path from the plugin root, e.g. 'assets/js/session-panel-save.js'.
 * @param array  $globals Window property => JSON-encodable data, e.g. array( 'mankaiSessionPanelSave' => $data ).
 * @return void
 */
function mankai_portal_print_script_file_inline( $handle, $rel, array $globals = array() ) {
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( ! is_readable( $path ) ) {
		return;
	}
	// A page that loads markup another way may print the file's address and data instead (src/app/pane-scripts.php).
	if ( apply_filters( 'mankai_portal_print_script_file_inline_pre', false, (string) $handle, (string) $rel, $globals ) ) {
		return;
	}
	$code = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A plugin file on disk.
	$code = str_ireplace( '</script', '<\\/script', $code );
	wp_print_inline_script_tag(
		trim( mankai_portal_script_globals_js( $globals ) . "\n" . $code ),
		array( 'data-cp-script' => (string) $handle )
	);
}

/**
 * The statements that set a script's data as window properties, one per line.
 *
 * @param array $globals Window property => JSON-encodable data.
 * @return string JavaScript, empty when there is no data.
 */
function mankai_portal_script_globals_js( array $globals ) {
	$lines = array();
	foreach ( $globals as $name => $data ) {
		$lines[] = 'window.' . $name . ' = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';';
	}
	return implode( "\n", $lines );
}

/**
 * Queues a script file for the page footer, once per request, with its data as window properties just
 * before it: for scripts that belong to content which can render more than once (shortcodes that page
 * builders and SEO plugins run again, keeping only one render). The first call's data wins. A theme that
 * never calls wp_footer() gets it at shutdown (browsers still run scripts printed after </html>); content
 * rendered over AJAX or REST, or after the footer, prints it in place.
 *
 * @param string $handle  Script handle.
 * @param string $rel     Path from the plugin root, e.g. 'assets/js/contact-form.js'.
 * @param array  $globals Window property => JSON-encodable data.
 * @return void
 */
function mankai_portal_queue_script_file( $handle, $rel, array $globals = array() ) {
	static $queued = array();
	$print         = static function () use ( $handle, $rel, $globals ) {
		mankai_portal_print_script_file( $handle, $rel, $globals );
	};
	if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || did_action( 'wp_footer' ) ) {
		$print();
		return;
	}
	if ( isset( $queued[ $handle ] ) ) {
		return;
	}
	$queued[ $handle ] = true;
	add_action( 'wp_footer', $print, 99 );
	add_action(
		'shutdown',
		static function () use ( $print ) {
			if ( did_action( 'wp_footer' ) || is_admin() || ( function_exists( 'is_feed' ) && is_feed() ) ) {
				return;
			}
			$print();
		},
		0
	);
}
