<?php
/**
 * Staff-shell admin notices: the CRM's own `cp_native_notice` banners, plus
 * suppression of every foreign admin notice on CRM screens.
 *
 * WHY SUPPRESSION LIVES HERE
 * The MkPortal shell is a full-screen app rendered inside a wp-admin page, so
 * anything a theme or another plugin prints on `admin_notices` lands on top of
 * the workspace - and wp-admin's own common.js then relocates `.notice`
 * elements after the first heading, dropping them into the middle of our
 * layout. CSS alone cannot fix that: activation nags routinely ship their own
 * markup with none of the `.notice` / `.updated` / `.error` classes. So the
 * notices are removed server-side, before they are ever printed, and the CSS
 * in assets/css/shell/notices.css is only a backstop for anything echoed
 * outside the hooks.
 *
 * WHAT SURVIVES
 * Only foreign callbacks are removed - a callback is "ours" when the file that
 * declares it (closures included) lives inside MANKAI_PORTAL_DIR and outside the
 * bundled third-party code in `vendor/`. That carve-out is what stops the
 * shared Freemius SDK counting as ours; see
 * {@see mankai_portal_admin_notice_third_party_dirs()}. The plugin's own
 * deliberate messaging is untouched either way: `cp_native_notice` banners
 * ({@see mankai_portal_admin_render_native_notice()}) are echoed inline by the
 * page renderers and never ride an `admin_notices` hook at all, and the same
 * goes for toasts (mankaiPortalToast) and inline form errors.
 *
 * WHERE IT HOOKS
 * `in_admin_header` at PHP_INT_MAX - the last thing before core fires the
 * notice hooks - and each notice hook itself at -PHP_INT_MAX, to catch
 * anything registered after that. Removal is per-callback, through
 * `remove_action()`, never by clearing a whole hook: ours keep their own
 * registration and nothing has to be re-added. The whole thing is idempotent
 * and gated on {@see mankai_portal_admin_notice_suppression_is_active()}, which
 * matches only the MkPortal shell and the leftover `cp-ledger-portal*` pages.
 *
 * OPT-OUT
 * `apply_filters( 'mankai_portal_suppress_admin_notices', true )` - return false
 * to leave every notice in place on CRM screens.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Admin notices.

/*
 * Removed: 'invoice_lines_saved' / 'invoice_lines_error' / 'invoice_lines_forbidden'.
 * Their producer, an invoice line-items save handler that would have redirected
 * with cp_native_notice=invoice_lines_*, does not exist anywhere in src/ - no
 * add_query_arg, redirect or string concatenation sets that value, in this file
 * or any other. cp_portal_invoice_line_items_validate_submitted_rows() in
 * src/features/invoices/line-enforcement.php returns a WP_Error coded
 * 'cp_invoice_lines_forbidden' (a different string, for a different purpose)
 * but itself has no caller. The matching assets/js/cp-portal-toast.js NATIVE_MAP
 * entries were removed with these.
 */

/**
 * The CRM's own banners, by the `cp_native_notice` key a redirect leaves.
 *
 * @return array<string,array{0:string,1:string}> Key => array( 'updated'|'error', text ).
 */
function mankai_portal_admin_native_notice_messages() {
	return array(
		'session_update_added'                 => array( 'updated', __( 'Session update posted.', 'mankai-crm' ) ),
		'session_meta_updated'                 => array( 'updated', __( 'Session details saved.', 'mankai-crm' ) ),
		'session_update_error_invalid_session' => array( 'error', __( 'Could not add update: invalid session.', 'mankai-crm' ) ),
		'session_update_error_empty'           => array( 'error', __( 'Could not add update: add a title, message, or progress.', 'mankai-crm' ) ),
		'session_gallery_create_error'         => array( 'error', __( 'Could not create the gallery. Please try again.', 'mankai-crm' ) ),
		'payment_added'                        => array( 'updated', __( 'Payment recorded.', 'mankai-crm' ) ),
		'payment_added_amount_clamped'         => array( 'updated', __( 'Payment recorded. The amount was reduced to the remaining balance because it exceeded what was owed.', 'mankai-crm' ) ),
		'payment_error_invalid_project'        => array( 'error', __( 'Could not save payment: invalid record.', 'mankai-crm' ) ),
		'payment_error_invalid_amount'         => array( 'error', __( 'Could not save payment: amount must be greater than zero.', 'mankai-crm' ) ),
		'payment_error_create_failed'          => array( 'error', __( 'Could not save payment. Please try again.', 'mankai-crm' ) ),
		'payment_error_phase_billed'           => array( 'error', __( 'This session is billed in phases. Record the payment on its phase invoice instead.', 'mankai-crm' ) ),
		'milestone_marked_complete'            => array( 'updated', __( 'Milestone marked complete.', 'mankai-crm' ) ),
		'milestone_mark_error'                 => array( 'error', __( 'Could not update that milestone.', 'mankai-crm' ) ),
		'milestone_mark_forbidden'             => array( 'error', __( 'You are not allowed to change this milestone.', 'mankai-crm' ) ),
		// Edit Session's no-JS save left out a date, time or status the session changed since (sessions/stale-forms.php).
		'session_schedule_stale_drop'          => array( 'error', function_exists( 'mankai_portal_session_stale_drop_message' ) ? mankai_portal_session_stale_drop_message() : '' ),
	);
}

/**
 * Print one of those banners inline (never on an admin_notices hook: see the file header).
 *
 * @param string $notice_key  A key of mankai_portal_admin_native_notice_messages(); anything else prints nothing.
 * @param string $extra_class Optional extra class on the banner.
 * @return void
 */
function mankai_portal_admin_render_native_notice( $notice_key, $extra_class = '' ) {
	$data = mankai_portal_admin_native_notice_data( $notice_key, $extra_class );
	if ( $data ) {
		echo mankai_portal_admin_native_notice_markup( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is made.
	}
}

/**
 * One of those banners as data: whether it reports a problem, its words and its extra class.
 *
 * @param string $notice_key  A key of mankai_portal_admin_native_notice_messages(); anything else gives null.
 * @param string $extra_class Optional extra class on the banner.
 * @return array{error:bool,text:string,extra:string}|null Null when the key names no banner.
 */
function mankai_portal_admin_native_notice_data( $notice_key, $extra_class = '' ) {
	$notice_key = sanitize_key( (string) $notice_key );
	if ( '' === $notice_key ) {
		return null;
	}

	$messages = mankai_portal_admin_native_notice_messages();
	if ( ! isset( $messages[ $notice_key ] ) || ! is_array( $messages[ $notice_key ] ) ) {
		return null;
	}

	$text = (string) ( $messages[ $notice_key ][1] ?? '' );
	if ( '' === $text ) {
		return null;
	}

	return array(
		'error' => 'error' === (string) ( $messages[ $notice_key ][0] ?? 'updated' ),
		'text'  => $text,
		'extra' => $extra_class ? sanitize_html_class( (string) $extra_class ) : '',
	);
}

/**
 * One of those banners' markup, from its data.
 *
 * @param array{error:bool,text:string,extra:string} $data mankai_portal_admin_native_notice_data().
 * @return string Escaped markup.
 */
function mankai_portal_admin_native_notice_markup( array $data ) {
	$is_error   = ! empty( $data['error'] );
	$notice_mod = $is_error ? 'notice-error' : 'notice-success';
	$cpa_mod    = $is_error ? 'cp-admin-notice--error' : 'cp-admin-notice--success';
	$role       = $is_error ? 'alert' : 'status';

	$base_class = 'notice ' . $notice_mod . ' is-dismissible cp-portal-notice cp-hub-inline-notice cp-admin-notice ' . $cpa_mod;
	$classes    = trim( $base_class . ( $data['extra'] ? ' ' . $data['extra'] : '' ) );

	return '<div class="' . esc_attr( $classes ) . '" role="' . esc_attr( $role ) . '"><p>' . esc_html( $data['text'] ) . '</p></div>';
}


// ── Foreign admin-notice suppression on CRM screens ──────────

/**
 * The hooks WordPress prints admin notices on.
 *
 * @return string[]
 */
function mankai_portal_admin_notice_hooks() {
	return array(
		'admin_notices',
		'all_admin_notices',
		'user_admin_notices',
		'network_admin_notices',
	);
}

/**
 * Pure screen test (PHPUnit). No WordPress globals.
 *
 * True on the MkPortal shell (admin.php?page=mankai and the front staff host,
 * mobile surface included) and on the leftover `cp-ledger-portal*` pages.
 * False everywhere else, so no other plugin's or WordPress's own screens can
 * ever be touched.
 *
 * @param bool   $is_staff_screen mankai_admin_portal_is_staff_screen().
 * @param string $page_slug       Sanitized $_GET['page'], or ''.
 * @param bool   $is_admin        is_admin().
 * @param bool   $doing_ajax      wp_doing_ajax() / admin-ajax / admin-post.
 * @return bool
 */
function mankai_portal_admin_notice_suppression_screen_matches( $is_staff_screen, $page_slug, $is_admin = false, $doing_ajax = false ) {
	if ( $doing_ajax ) {
		return false;
	}
	if ( $is_staff_screen ) {
		return true;
	}
	if ( ! $is_admin ) {
		return false;
	}
	$page = (string) $page_slug;
	return ( 'cp-ledger-portal' === $page || 0 === strpos( $page, 'cp-ledger-portal-' ) );
}

/**
 * Suppress foreign notices on this request? Screen gate, then the opt-out filter.
 *
 * @return bool
 */
function mankai_portal_admin_notice_suppression_is_active() {
	$is_staff = function_exists( 'mankai_admin_portal_is_staff_screen' ) && mankai_admin_portal_is_staff_screen();
	$page     = function_exists( 'mankai_admin_portal_request_page_slug' ) ? mankai_admin_portal_request_page_slug() : '';
	$is_admin = function_exists( 'is_admin' ) && is_admin();

	$doing_ajax = function_exists( 'wp_doing_ajax' ) && wp_doing_ajax();
	if ( isset( $GLOBALS['pagenow'] ) && in_array( (string) $GLOBALS['pagenow'], array( 'admin-ajax.php', 'admin-post.php' ), true ) ) {
		$doing_ajax = true;
	}

	if ( ! mankai_portal_admin_notice_suppression_screen_matches( $is_staff, $page, $is_admin, $doing_ajax ) ) {
		return false;
	}

	/**
	 * Filters whether foreign admin notices are removed on Mankai CRM screens.
	 *
	 * Return false to let themes and other plugins print their notices inside
	 * the CRM again. The plugin's own messaging is unaffected either way.
	 *
	 * @param bool $suppress Default true.
	 */
	return (bool) apply_filters( 'mankai_portal_suppress_admin_notices', true );
}

/**
 * File that declares a callback, '' when it cannot be resolved.
 *
 * @param callable|mixed $callback Registered hook callback.
 * @return string
 */
function mankai_portal_admin_notice_callback_file( $callback ) {
	try {
		if ( is_array( $callback ) && isset( $callback[0], $callback[1] ) ) {
			$target = is_object( $callback[0] ) ? $callback[0] : (string) $callback[0];
			$ref    = new ReflectionMethod( $target, (string) $callback[1] );
		} elseif ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
			list( $class, $method ) = explode( '::', $callback, 2 );
			$ref                    = new ReflectionMethod( $class, $method );
		} elseif ( is_object( $callback ) && ! ( $callback instanceof Closure ) ) {
			$ref = new ReflectionMethod( $callback, '__invoke' );
		} elseif ( is_string( $callback ) || $callback instanceof Closure ) {
			$ref = new ReflectionFunction( $callback );
		} else {
			return '';
		}
		$file = $ref->getFileName();
	} catch ( Throwable $e ) {
		return '';
	}
	return is_string( $file ) ? $file : '';
}

/**
 * Plugin subdirectories that hold third-party code, not the CRM's own.
 *
 * `vendor/` is the one that matters in practice. Freemius's start.php elects a
 * single newest SDK across every Freemius-powered product on the site, and on
 * a studio running the Mankai Photography Theme the winner is the copy bundled
 * with THIS plugin - so the theme's own "You are just one step away - Complete
 * ... Activation Now" nag is printed by
 * FS_Admin_Notice_Manager->_admin_notices_hook(), a file sitting inside
 * MANKAI_PORTAL_DIR. Path alone would call that ours and keep it.
 *
 * @return string[] Paths relative to MANKAI_PORTAL_DIR, no slashes.
 */
function mankai_portal_admin_notice_third_party_dirs() {
	return array( 'vendor' );
}

/**
 * Normalize a filesystem path for prefix comparison.
 *
 * @param string $path Path.
 * @return string Forward slashes, no trailing slash, lowercased on Windows.
 */
function mankai_portal_admin_notice_normalize_path( $path ) {
	$path = rtrim( str_replace( '\\', '/', (string) $path ), '/' );
	return ( DIRECTORY_SEPARATOR === '\\' ) ? strtolower( $path ) : $path;
}

/**
 * True when a notice callback is the CRM's own code.
 *
 * The file that DECLARES the callback must live inside the plugin directory,
 * and outside {@see mankai_portal_admin_notice_third_party_dirs()}. Not a
 * function-name prefix - the Mankai Photography Theme is a separate product
 * whose sitewide banners are exactly what the CRM screens must not show, and
 * a name test would have kept them. Reflection is what makes the path test work for the
 * anonymous closures the plugin registers (lazy-boot, the invoice Phase F
 * migration notice), which have no name to test at all.
 *
 * The vendor carve-out is not academic: the bundled Freemius SDK is shared
 * with every other Freemius product on the site, so without it the theme's
 * activation nag counts as ours.
 *
 * @param callable|mixed $callback Registered hook callback.
 * @return bool
 */
function mankai_portal_admin_notice_callback_is_ours( $callback ) {
	$file = mankai_portal_admin_notice_callback_file( $callback );
	if ( '' === $file ) {
		return false;
	}
	$dir = defined( 'MANKAI_PORTAL_DIR' ) ? (string) MANKAI_PORTAL_DIR : dirname( __DIR__, 2 );

	$file_paths = array( mankai_portal_admin_notice_normalize_path( $file ) );
	$dir_paths  = array( mankai_portal_admin_notice_normalize_path( $dir ) );
	// A symlinked plugin directory resolves differently on each side.
	$real_file = realpath( $file );
	$real_dir  = realpath( $dir );
	if ( is_string( $real_file ) && '' !== $real_file ) {
		$file_paths[] = mankai_portal_admin_notice_normalize_path( $real_file );
	}
	if ( is_string( $real_dir ) && '' !== $real_dir ) {
		$dir_paths[] = mankai_portal_admin_notice_normalize_path( $real_dir );
	}

	foreach ( $dir_paths as $dir_path ) {
		if ( '' === $dir_path ) {
			continue;
		}
		foreach ( $file_paths as $file_path ) {
			if ( 0 !== strpos( $file_path, $dir_path . '/' ) ) {
				continue;
			}
			$relative = substr( $file_path, strlen( $dir_path ) + 1 );
			foreach ( mankai_portal_admin_notice_third_party_dirs() as $third_party ) {
				$third_party = mankai_portal_admin_notice_normalize_path( $third_party );
				if ( '' !== $third_party && 0 === strpos( $relative, $third_party . '/' ) ) {
					return false;
				}
			}
			return true;
		}
	}

	return false;
}

/**
 * Remove every foreign admin-notice callback on CRM screens. Idempotent.
 *
 * Per-callback remove_action(), never a wholesale clear of the hook: the
 * plugin's own callbacks keep their original registration, so nothing has to
 * be re-added and a second pass has nothing left to do.
 *
 * @return int Callbacks removed.
 */
function mankai_portal_admin_suppress_foreign_notices() {
	if ( ! mankai_portal_admin_notice_suppression_is_active() ) {
		return 0;
	}
	if ( ! isset( $GLOBALS['wp_filter'] ) || ! is_array( $GLOBALS['wp_filter'] ) ) {
		return 0;
	}

	$removed = 0;
	foreach ( mankai_portal_admin_notice_hooks() as $hook ) {
		if ( ! isset( $GLOBALS['wp_filter'][ $hook ] ) || ! is_object( $GLOBALS['wp_filter'][ $hook ] ) ) {
			continue;
		}
		// Copy: the hook object is mutated while we walk it.
		$registered = $GLOBALS['wp_filter'][ $hook ]->callbacks;
		if ( ! is_array( $registered ) ) {
			continue;
		}
		foreach ( $registered as $priority => $entries ) {
			if ( ! is_array( $entries ) ) {
				continue;
			}
			foreach ( $entries as $entry ) {
				$callback = ( is_array( $entry ) && isset( $entry['function'] ) ) ? $entry['function'] : null;
				if ( null === $callback || mankai_portal_admin_notice_callback_is_ours( $callback ) ) {
					continue;
				}
				remove_action( $hook, $callback, (int) $priority );
				++$removed;
			}
		}
	}

	return $removed;
}

/*
 * in_admin_header is the last core hook before the notice hooks fire, so one
 * pass there catches everything registered by load time. The registrations on
 * the notice hooks themselves cover the rare plugin that registers its notice
 * later still; WP_Hook re-sorts a running iteration after remove_action(), so
 * removing from inside the hook is safe.
 */
add_action( 'in_admin_header', 'mankai_portal_admin_suppress_foreign_notices', PHP_INT_MAX );
foreach ( mankai_portal_admin_notice_hooks() as $mankai_portal_notice_hook ) {
	add_action( $mankai_portal_notice_hook, 'mankai_portal_admin_suppress_foreign_notices', -PHP_INT_MAX );
}
unset( $mankai_portal_notice_hook );
