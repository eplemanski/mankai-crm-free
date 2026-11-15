<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/settings-color-migration.php';
require_once __DIR__ . '/settings-sanitize-sections.php';
require_once __DIR__ . '/settings-sanitize-session-types.php';

// Settings sanitization and option helpers.

/**
 * Converts a raw flag to 1 or 0.
 *
 * @param mixed $value Value read as on or off.
 * @return int Set to 1 when the value counts as on, otherwise 0.
 */
function mankai_portal_portal_foundation_sanitize_bool( $value ) {
	if ( is_bool( $value ) ) {
		return $value ? 1 : 0;
	}
	if ( is_numeric( $value ) ) {
		return absint( $value ) > 0 ? 1 : 0;
	}
	$value = strtolower( trim( (string) $value ) );
	return in_array( $value, array( '1', 'true', 'yes', 'on', 'enabled' ), true ) ? 1 : 0;
}

/**
 * Returns a valid hex colour, or the fallback when the value is invalid.
 *
 * @param string $value    Submitted colour.
 * @param string $fallback Colour used when the value is not a valid hex colour.
 * @return string          Valid hex colour.
 */
function mankai_portal_portal_foundation_sanitize_color( $value, $fallback = '#000000' ) {
	$color = sanitize_hex_color( (string) $value );
	if ( $color ) {
		return $color;
	}
	$fallback = sanitize_hex_color( (string) $fallback );
	return $fallback ? $fallback : '#000000';
}

/**
 * Returns a trimmed font stack, limited to 180 characters.
 *
 * @param string $value    Submitted font stack.
 * @param string $fallback Stack used when the value is empty.
 * @return string          Trimmed font stack, or the fallback when empty.
 */
function mankai_portal_portal_foundation_sanitize_font_stack( $value, $fallback = '' ) {
	$value = trim( wp_strip_all_tags( (string) $value ) );
	if ( '' === $value ) {
		return (string) $fallback;
	}
	if ( strlen( $value ) > 180 ) {
		$value = substr( $value, 0, 180 );
	}
	return $value;
}

/**
 * Returns a machine key of letters, digits, and underscores.
 *
 * @param string $value Raw key text.
 * @return string Sanitized key, with a doc_ prefix when it would start with a digit.
 */
function mankai_portal_portal_foundation_sanitize_machine_key( $value ) {
	$value = strtolower( trim( (string) $value ) );
	$value = str_replace( array( '-', ' ' ), '_', $value );
	$value = preg_replace( '/[^a-z0-9_]+/', '', $value );
	$value = trim( (string) $value, '_' );
	if ( '' !== $value && preg_match( '/^[0-9]/', $value ) ) {
		$value = 'doc_' . $value;
	}
	return sanitize_key( (string) $value );
}

/**
 * Returns a single-segment portal base slug.
 *
 * @param string $value Raw slug or path.
 * @return string Sanitized slug, or account when the value is empty.
 */
function mankai_portal_portal_foundation_sanitize_base_slug( $value ) {
	$value = trim( (string) $value, "/ \t\n\r\0\x0B" );
	if ( false !== strpos( $value, '/' ) ) {
		$parts = explode( '/', $value );
		$value = isset( $parts[0] ) ? (string) $parts[0] : '';
	}
	$value = sanitize_title( $value );
	if ( '' === $value ) {
		$value = 'account';
	}
	return $value;
}

/**
 * Sanitizes portal foundation settings onto the defaults.
 *
 * @param mixed $settings Raw settings array, or any other value treated as empty.
 * @return array Clean settings with defaults filled in.
 */
function mankai_portal_sanitize_portal_foundation_settings( $settings ) {
	$defaults = mankai_portal_get_portal_foundation_defaults();
	$settings = is_array( $settings ) ? $settings : array();
	$clean    = $defaults;

	// One portal mode survives (PRM-14). Every read goes through this sanitizer,
	// so an install still storing the retired 'developer' resolves here without a
	// data migration.
	$clean['portal_mode'] = 'photographer';

	$clean['currency'] = mankai_portal_sanitize_foundation_currency( $settings, $defaults );

	// Booking forms follow a changing site currency (see the function).
	$currency_change = mankai_portal_foundation_currency_change( $clean['currency'] );

	$clean['theme'] = mankai_portal_sanitize_foundation_theme( $settings, $defaults );

	$clean['routing']['base_slug'] = mankai_portal_portal_foundation_sanitize_base_slug( $settings['routing']['base_slug'] ?? $defaults['routing']['base_slug'] );

	$clean['booking']  = mankai_portal_sanitize_foundation_booking( $settings, $defaults );
	$clean['features'] = mankai_portal_sanitize_foundation_features( $settings, $defaults );
	$clean['shell']    = mankai_portal_sanitize_foundation_shell( $settings, $defaults );

	$clean['payment_plan_presets'] = mankai_portal_sanitize_foundation_payment_presets( $settings );

	// Billing & Tax: core/settings-invoicing.php.
	$clean['invoicing'] = mankai_portal_sanitize_foundation_invoicing( $settings['invoicing'] ?? null, (array) ( $defaults['invoicing'] ?? array() ) );

	// Session Types sanitization.
	$user_cleared_all = ! empty( $settings['_session_types_user_cleared'] );
	if ( array_key_exists( 'session_types', $settings ) ) {
		$clean['session_types'] = mankai_portal_sanitize_foundation_session_types( $settings['session_types'], $currency_change );
		$user_cleared_all       = empty( $clean['session_types'] );
	} elseif ( $user_cleared_all ) {
		$clean['session_types'] = array();
	}
	// When session_types is absent and the user has not cleared the list, keep install defaults.
	$clean['_session_types_user_cleared'] = $user_cleared_all ? 1 : 0;

	// Session-type categories (services-page rows). Present-but-empty means the
	// studio deleted the last one, so it must survive as an empty list; absent
	// means "never stored", which keeps the install defaults from $clean.
	if ( array_key_exists( 'session_type_categories', $settings ) ) {
		$clean['session_type_categories'] = function_exists( 'mankai_session_type_categories_sanitize' )
			? mankai_session_type_categories_sanitize( $settings['session_type_categories'] )
			: ( is_array( $settings['session_type_categories'] ) ? array_values( $settings['session_type_categories'] ) : array() );
	}

	$clean['form_styles'] = mankai_portal_sanitize_foundation_form_styles( $settings );

	$clean['show_diag_banner'] = ! empty( $settings['show_diag_banner'] ) ? 1 : 0;

	// Login escape-hatch email only. Support form copy is retired.
	$clean['support_page'] = mankai_portal_sanitize_foundation_support_page( $settings );

	$clean['gift_cards'] = mankai_portal_sanitize_foundation_gift_cards( $settings, $defaults );

	return $clean;
}

/**
 * Persist payment gateway and processor credentials from a flat array (mkportal Payments tab shape).
 *
 * Uses the same option keys as CRM Settings → Integrations (wp_ajax mankai_admin_portal_save_settings).
 * Secrets: when `update_empty_secrets` is false (default), empty strings do not overwrite stored secrets
 * (matches mkportal behavior). When true, PayPal secret always updates; Stripe keys update only when non-empty.
 *
 * @param array<string,mixed> $data Keys: payment_gateway, paypal_client_id, paypal_secret, paypal_mode, paypal_webhook_id, stripe_pk, stripe_sk, stripe_mode, stripe_webhook_secret.
 * @param array<string,bool>  $args { Flags controlling secret updates.
 *     @type bool $update_empty_secrets Default false. If true, apply legacy integrations behavior for secrets.
 * }
 * @return void
 */
function mankai_portal_persist_payment_gateway_options_from_flat( $data, $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'update_empty_secrets' => false,
		)
	);
	$data = is_array( $data ) ? $data : array();

	if ( isset( $data['payment_gateway'] ) ) {
		$gw = sanitize_key( (string) $data['payment_gateway'] );
		update_option(
			defined( 'MANKAI_PORTAL_OPT_PAYMENT_GATEWAY' ) ? MANKAI_PORTAL_OPT_PAYMENT_GATEWAY : 'mankai_portal_payment_gateway',
			in_array( $gw, array( 'paypal', 'stripe' ), true ) ? $gw : 'paypal',
			false
		);
	}
	if ( isset( $data['paypal_client_id'] ) ) {
		update_option(
			defined( 'MANKAI_PORTAL_OPT_PAYPAL_CLIENT_ID' ) ? MANKAI_PORTAL_OPT_PAYPAL_CLIENT_ID : 'mankai_portal_paypal_client_id',
			sanitize_text_field( (string) $data['paypal_client_id'] ),
			false
		);
	}
	if ( isset( $data['paypal_mode'] ) ) {
		$pm = sanitize_key( (string) $data['paypal_mode'] );
		update_option(
			defined( 'MANKAI_PORTAL_OPT_PAYPAL_MODE' ) ? MANKAI_PORTAL_OPT_PAYPAL_MODE : 'mankai_portal_paypal_mode',
			in_array( $pm, array( 'sandbox', 'live' ), true ) ? $pm : 'sandbox',
			false
		);
	}
	$pp_secret_in = isset( $data['paypal_secret'] ) ? (string) $data['paypal_secret'] : null;
	if ( null !== $pp_secret_in && ( '' !== $pp_secret_in || ! empty( $args['update_empty_secrets'] ) ) ) {
		// Audit A7-16: sealed at rest, like the SMTP password already was.
		mankai_portal_gateway_secret_set(
			defined( 'MANKAI_PORTAL_OPT_PAYPAL_SECRET' ) ? MANKAI_PORTAL_OPT_PAYPAL_SECRET : 'mankai_portal_paypal_secret',
			sanitize_text_field( $pp_secret_in )
		);
	}
	if ( isset( $data['paypal_webhook_id'] ) ) {
		update_option(
			defined( 'MANKAI_PORTAL_OPT_PAYPAL_WEBHOOK_ID' ) ? MANKAI_PORTAL_OPT_PAYPAL_WEBHOOK_ID : 'mankai_portal_paypal_webhook_id',
			sanitize_text_field( (string) $data['paypal_webhook_id'] ),
			false
		);
	}
	if ( isset( $data['stripe_pk'] ) && '' !== (string) $data['stripe_pk'] ) {
		update_option(
			defined( 'MANKAI_PORTAL_OPT_STRIPE_PK' ) ? MANKAI_PORTAL_OPT_STRIPE_PK : 'mankai_portal_stripe_publishable_key',
			sanitize_text_field( (string) $data['stripe_pk'] ),
			false
		);
	}
	$st_sk_in = isset( $data['stripe_sk'] ) ? (string) $data['stripe_sk'] : null;
	if ( null !== $st_sk_in && '' !== $st_sk_in ) {
		// Audit A7-16: full charge and refund authority - sealed at rest.
		mankai_portal_gateway_secret_set(
			defined( 'MANKAI_PORTAL_OPT_STRIPE_SK' ) ? MANKAI_PORTAL_OPT_STRIPE_SK : 'mankai_portal_stripe_secret_key',
			sanitize_text_field( $st_sk_in )
		);
	}
	if ( isset( $data['stripe_mode'] ) ) {
		$sm = sanitize_key( (string) $data['stripe_mode'] );
		update_option(
			defined( 'MANKAI_PORTAL_OPT_STRIPE_MODE' ) ? MANKAI_PORTAL_OPT_STRIPE_MODE : 'mankai_portal_stripe_mode',
			in_array( $sm, array( 'test', 'live' ), true ) ? $sm : 'test',
			false
		);
	}
	$st_wh_in = isset( $data['stripe_webhook_secret'] ) ? (string) $data['stripe_webhook_secret'] : null;
	if ( null !== $st_wh_in && '' !== $st_wh_in ) {
		// Audit A7-16: sealed at rest.
		mankai_portal_gateway_secret_set(
			defined( 'MANKAI_PORTAL_OPT_STRIPE_WEBHOOK_SECRET' ) ? MANKAI_PORTAL_OPT_STRIPE_WEBHOOK_SECRET : 'mankai_portal_stripe_webhook_secret',
			sanitize_text_field( $st_wh_in )
		);
	}
}

/**
 * Returns sanitized portal foundation settings for this request.
 *
 * @param bool $bust_cache True to clear the static cache before reading.
 * @return array Sanitized settings, with fixed theme and avatar values applied.
 */
function mankai_portal_get_portal_foundation_settings( $bust_cache = false ) {
	static $cached = null;
	if ( $bust_cache ) {
		$cached = null;
	}
	if ( null !== $cached ) {
		return $cached;
	}
	$raw    = get_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, array() );
	$cached = mankai_portal_sanitize_portal_foundation_settings( $raw );

	// Client-portal look is fixed, not per-site configurable (settings cleanup,
	// 2026-09). No UI writes theme.colors/typography/shell_sizing/radius/spacing/
	// status_pills/form_styles anymore; force the shipped defaults here so old
	// stored customizations on upgraded sites are ignored rather than half-applied.
	if ( function_exists( 'mankai_portal_get_portal_foundation_defaults' ) ) {
		$fixed = mankai_portal_get_portal_foundation_defaults();
		foreach ( array( 'colors', 'typography', 'shell_sizing', 'radius', 'spacing', 'status_pills' ) as $key ) {
			$cached['theme'][ $key ] = $fixed['theme'][ $key ];
		}
		$cached['form_styles'] = $fixed['form_styles'];

		// Client avatars are always initials, not per-site configurable (settings
		// cleanup, 2026-09). No UI writes shell.avatar_behavior anymore; force it
		// here so a pre-cleanup site's stored gravatar/none choice is ignored.
		$cached['shell']['avatar_behavior'] = $fixed['shell']['avatar_behavior'];
	}

	return $cached;
}

/**
 * Returns the portal mode from foundation settings.
 *
 * @return string Portal mode, or photographer when it is missing.
 */
function mankai_portal_get_portal_mode() {
	$settings = mankai_portal_get_portal_foundation_settings();
	return (string) ( $settings['portal_mode'] ?? 'photographer' );
}

/**
 * Public documentation URL (rebrandable via MANKAI_PORTAL_DOCS_URL constant or `mankai_portal_docs_url` filter).
 *
 * @return string
 */
function mankai_portal_get_docs_url() {
	$base = defined( 'MANKAI_PORTAL_DOCS_URL' ) ? (string) MANKAI_PORTAL_DOCS_URL : 'https://mankaicrm.com/docs/';
	return (string) apply_filters( 'mankai_portal_docs_url', $base );
}

/* The logo helpers (studio and bundled Mankai marks) live in src/core/logos.php. */

/**
 * Brand label for portal / mkportal chrome when shell.brand_text is empty (falls back to site title).
 *
 * @param array<string,mixed> $shell Shell section of foundation settings.
 * @return string
 */
function mankai_portal_get_resolved_shell_brand_text( $shell ) {
	$shell = is_array( $shell ) ? $shell : array();
	$t     = sanitize_text_field( (string) ( $shell['brand_text'] ?? '' ) );
	if ( '' !== $t ) {
		return $t;
	}
	$name = (string) get_bloginfo( 'name' );
	return '' !== $name ? $name : __( 'Client Portal', 'mankai-crm' );
}

/**
 * Checks whether the portal is in a given mode.
 *
 * @param string $mode Mode key to compare.
 * @return bool True when the current mode matches.
 */
function mankai_portal_is_mode( $mode ) {
	return mankai_portal_get_portal_mode() === sanitize_key( (string) $mode );
}

/**
 * After admin_post from mkportal, redirect back when POST includes valid `cp_mkportal_return_url`.
 *
 * @param array<string,string> $query_args Query args merged onto the return URL (e.g. success flags).
 * @return bool False if no valid return URL (caller should redirect to wp-admin fallback).
 */
function mankai_portal_maybe_redirect_mkportal( array $query_args ) {
	$ret = isset( $_POST['cp_mkportal_return_url'] ) ? esc_url_raw( wp_unslash( $_POST['cp_mkportal_return_url'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- called only from admin-post handlers after their capability and nonce checks; the URL must also pass wp_validate_redirect().
	if ( ! $ret || ! wp_validate_redirect( $ret, false ) ) {
		return false;
	}
	// Return URL already encodes the settings tab (path or legacy query). Do not re-append cps_tab.
	unset( $query_args['cps_tab'] );
	$location = add_query_arg( $query_args, $ret );
	if ( function_exists( 'mankai_portal_safe_redirect_nocache' ) ) {
		mankai_portal_safe_redirect_nocache( $location );
	}
	if ( function_exists( 'nocache_headers' ) ) {
		nocache_headers();
	}
	wp_safe_redirect( $location );
	exit;
}

/**
 * Returns the portal routing base slug.
 *
 * @return string Base slug, or account when none is stored.
 */
function mankai_portal_get_portal_base_slug_setting() {
	$settings = mankai_portal_get_portal_foundation_settings();
	return (string) ( $settings['routing']['base_slug'] ?? 'account' );
}

/**
 * Checks whether a portal feature flag is enabled.
 *
 * @param string $feature_key Feature key from foundation settings.
 * @return bool True when the key is empty, unknown, or enabled.
 */
function mankai_portal_is_portal_feature_enabled( $feature_key ) {
	$feature_key = sanitize_key( (string) $feature_key );
	if ( '' === $feature_key ) {
		return true;
	}
	$settings = mankai_portal_get_portal_foundation_settings();
	if ( ! isset( $settings['features'][ $feature_key ] ) ) {
		return true;
	}
	return ! empty( $settings['features'][ $feature_key ] );
}



/**
 * Returns the portal shell menu items.
 *
 * @return array Menu items after the mankai_portal_shell_menu_items filter.
 */
function mankai_portal_get_portal_shell_menu_items() {
	$settings = mankai_portal_get_portal_foundation_settings();
	$items    = $settings['shell']['menu_items'] ?? array();
	$items    = is_array( $items ) ? $items : array();
	return apply_filters( 'mankai_portal_shell_menu_items', $items );
}
add_action( 'admin_init', 'mankai_portal_ensure_settings_defaults' );
/**
 * Creates missing settings options and normalizes stored foundation settings.
 *
 * @return void Nothing is returned.
 */
function mankai_portal_ensure_settings_defaults() {

	// ── v1.0.5 one-time stale-data recovery ──────────────────────────────
	// Previous activation hooks failed to wipe stale options left by the old
	// "client-payment-portal" folder name.  This block runs exactly once per
	// site to catch users already stuck in that state.  Only the wizard-gate
	// options are removed so webhooks, PayPal creds, etc. are preserved.
	$recovery_key = 'mankai_portal_stale_recovery_v105';
	if ( false === get_option( $recovery_key, false ) ) {
		update_option( $recovery_key, '1', false );

		if ( false === get_option( 'mankai_portal_activated_v105', false ) ) {
			$stale_foundation = get_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, false );
			$stale_wizard     = get_option( MANKAI_PORTAL_OPT_WIZARD_DONE, false );

			if ( false !== $stale_foundation || '1' === (string) $stale_wizard ) {
				delete_option( MANKAI_PORTAL_OPT_WIZARD_DONE );
				delete_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION );
				wp_cache_delete( 'alloptions', 'options' );
			}
		}
	}

	// ── Slug identity check (handles FTP / manual-upload upgrades) ────────
	$current_slug    = defined( 'MANKAI_PORTAL_FILE' ) ? plugin_basename( MANKAI_PORTAL_FILE ) : '';
	$identity_key    = 'mankai_portal_slug_identity';
	$stored_identity = get_option( $identity_key, '' );

	if ( '' !== $current_slug && $stored_identity !== $current_slug ) {
		update_option( $identity_key, $current_slug, true );
	}

	if ( false === get_option( MANKAI_PORTAL_OPT_EMAIL_EVENTS, false ) ) {
		$email_defaults = function_exists( 'mankai_portal_email_events_get_default_option' ) ? mankai_portal_email_events_get_default_option() : array();
		add_option( MANKAI_PORTAL_OPT_EMAIL_EVENTS, $email_defaults, '', false );
	}
	$portal_foundation = get_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, false );
	$wizard_done       = get_option( MANKAI_PORTAL_OPT_WIZARD_DONE, false );
	if ( false === $portal_foundation ) {
		add_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, mankai_portal_get_portal_foundation_defaults(), '', false );
		if ( false === $wizard_done ) {
			add_option( MANKAI_PORTAL_OPT_WIZARD_DONE, '0', '', false );
		}
	} else {
		if ( false === $wizard_done ) {
			update_option( MANKAI_PORTAL_OPT_WIZARD_DONE, mankai_portal_install_wizard_flag_when_missing(), false );
			if ( is_array( $portal_foundation ) && ! isset( $portal_foundation['portal_mode'] ) ) {
				$portal_foundation['portal_mode'] = 'photographer';
				update_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, $portal_foundation, false );
			}
		}
		$explicit_empty_st = is_array( $portal_foundation )
			&& array_key_exists( 'session_types', $portal_foundation )
			&& empty( $portal_foundation['session_types'] );
		$user_cleared_st   = ! empty( $portal_foundation['_session_types_user_cleared'] );
		$normalized        = mankai_portal_sanitize_portal_foundation_settings( $portal_foundation );
		if ( $explicit_empty_st || $user_cleared_st ) {
			$normalized['session_types']               = array();
			$normalized['_session_types_user_cleared'] = 1;
		}
		if ( maybe_serialize( $normalized ) !== maybe_serialize( $portal_foundation ) ) {
			update_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, $normalized, false );
		}
	}
}

/**
 * Triggers a doing-it-wrong notice and performs no wipe.
 *
 * @deprecated Removed in 1.0.5. Was a destructive data-wipe function that
 *             nuked all cp_portal_* options and calendar tables. No longer
 *             called anywhere. Kept as a no-op stub to prevent fatal errors
 *             if referenced by third-party code.
 */
function mankai_portal_wipe_stale_install_data() {
	_doing_it_wrong( __FUNCTION__, 'This function has been deprecated and no longer performs any action.', '1.0.5' );
}

/**
 * Returns a stored option, or the default when it is empty.
 *
 * @param string $opt_key Option name to read.
 * @param mixed  $default Value returned when the option is empty.
 * @return mixed          Stored value, or the default when it is empty.
 */
function mankai_portal_get_setting( $opt_key, $default = '' ) {
	$val = get_option( $opt_key, '' );
	if ( '' === $val || null === $val ) {
		return $default;
	}
	return $val;
}

add_action( 'init', 'mankai_portal_maybe_run_upgrade', 1 );
/**
 * Runs upgrade work when the stored plugin version differs.
 *
 * @return void Nothing is returned.
 */
function mankai_portal_maybe_run_upgrade() {
	if ( wp_installing() ) {
		return;
	}

	$current_version = defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0.0';
	$stored_version  = get_option( 'mankai_portal_installed_version', '0' );

	if ( $stored_version === $current_version ) {
		return;
	}

	// Existing installs only: remind admins to purge CDN / full-page cache (stale HTML breaks nonces).
	if ( '0' !== (string) $stored_version ) {
		update_option( 'mankai_portal_cache_notice_pending', '1', false );
	}

	mankai_portal_upgrade_bust_caches();

	mankai_portal_upgrade_migrate_stale_colors();

	// Updates no longer send admins back through the setup wizard; clear the
	// flag older versions set for that.
	delete_option( 'mankai_portal_update_recap_version' );

	update_option( 'mankai_portal_installed_version', $current_version, false );

	set_transient( 'mankai_portal_just_upgraded', 10, 600 );
}

/**
 * Current build stamp = plugin version + main-file modification time.
 *
 * The mtime component catches deploys that ship new files WITHOUT bumping the
 * version string (manual sync, restore, re-zip) - which the version-string check
 * above cannot see.
 *
 * @return string
 */
function mankai_portal_current_build_stamp() {
	$ver   = defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '0';
	$mtime = ( defined( 'MANKAI_PORTAL_FILE' ) && @file_exists( MANKAI_PORTAL_FILE ) ) ? (string) @filemtime( MANKAI_PORTAL_FILE ) : '0';
	return $ver . '|' . $mtime;
}

/**
 * Build-stamp self-heal (launch hardening).
 *
 * Why this exists: leftover front-slug rewrite rules (301 path + PWA kill-switch)
 * went stale after a deploy because they were never re-flushed (same version
 * string → the upgrade check above never fired), so a same-slug WP Page won.
 * This catches ANY file deploy via the build stamp and self-heals: bust asset
 * caches and re-flush leftover rewrite rules on the next request.
 *
 * Cheap + idempotent: the fast path is a single autoloaded option read. The heavy
 * work runs only on a genuine build mismatch. Runs at init:2 - before the route
 * registration (init:5) and the flushers (init:99), so the re-flush persists the
 * freshly-registered leftover rules.
 */
add_action( 'init', 'mankai_portal_maybe_self_heal_build', 2 );
/**
 * Busts caches and rewrite markers when the build stamp changes.
 *
 * @return void Nothing is returned.
 */
function mankai_portal_maybe_self_heal_build() {
	if ( wp_installing() ) {
		return;
	}

	$build  = mankai_portal_current_build_stamp();
	$stored = (string) get_option( 'mankai_portal_installed_build', '' );
	if ( $stored === $build ) {
		return; // Fast path - no deploy detected.
	}

	/*
	 * mankai_portal_upgrade_bust_caches() regenerates the asset cache key, flushes the
	 * object cache, deletes cp_portal_* transients, and deletes the leftover rewrite
	 * marker (mankai_admin_portal_rules_flushed) so mankai_admin_portal_maybe_flush_rules()
	 * at init:99 re-flushes leftover slug rules AFTER mankai_admin_portal_register_rewrite_rules()
	 * at init:5 re-registers them. It self-guards to run once per request.
	 */
	if ( function_exists( 'mankai_portal_upgrade_bust_caches' ) ) {
		mankai_portal_upgrade_bust_caches();
	} else {
		// Minimal fallback if the helper is unavailable for any reason.
		delete_option( 'mankai_admin_portal_rules_flushed' );
		if ( defined( 'MANKAI_PORTAL_OPT_REWRITE_FLUSH_NEEDED' ) ) {
			update_option( MANKAI_PORTAL_OPT_REWRITE_FLUSH_NEEDED, 1, false );
		}
	}

	// Force browser asset re-fetch for a handful of renders (time-appended cache key).
	set_transient( 'mankai_portal_just_upgraded', 10, 600 );

	update_option( 'mankai_portal_installed_build', $build, true );
}

add_action( 'admin_init', 'mankai_portal_maybe_redirect_to_wizard', 20 );
/**
 * Redirects an unfinished setup to the wizard.
 *
 * @return void Nothing is returned.
 */
function mankai_portal_maybe_redirect_to_wizard() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ( wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}

	global $pagenow;
	if ( 'admin-post.php' === $pagenow ) {
		return;
	}

	$page = mankai_request_get_key( 'page' );

	$on_mankai = ( 'mankai' === $page );
	$on_ledger = ( '' !== $page && 0 === strpos( $page, 'cp-ledger-portal' ) );
	if ( ! $on_mankai && ! $on_ledger ) {
		return;
	}

	if ( 'cp-ledger-portal-portal-foundation' === $page || 'cp-ledger-portal-setup' === $page ) {
		return;
	}

	// Only a studio that has never finished setup is sent to the wizard.
	$wizard_done = get_option( MANKAI_PORTAL_OPT_WIZARD_DONE, '' );
	if ( '' !== $wizard_done && '0' !== (string) $wizard_done ) {
		return;
	}

	wp_safe_redirect( admin_url( 'admin.php?page=cp-ledger-portal-setup' ) );
	exit;
}

/**
 * Busts asset, opcode, and transient caches after an upgrade.
 *
 * @return void Nothing is returned.
 */
function mankai_portal_upgrade_bust_caches() {
	// Run at most once per request: both the version-string upgrade check and the
	// build-stamp self-heal can call this on the same load. Cache-busting is
	// idempotent, so the second call is a no-op (avoids a double object-cache flush
	// + double rewrite flush on a version-bump deploy).
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;

	$new_key = substr( md5( microtime( true ) . wp_generate_password( 16, false ) ), 0, 10 );
	update_option( 'mankai_portal_asset_cache_key', $new_key, true );

	// Invalidate stale compiled PHP (OPcache). This is the piece that makes a file
	// overwrite actually take effect on live hosts - without it, object-cache and
	// asset busting run but the server keeps executing the old bytecode.
	mankai_portal_bust_opcache();

	/*
	 * PERF-004: never wp_cache_flush() here. A Mankai deploy must not evict
	 * unrelated site/WooCommerce object-cache entries (Redis/Memcached) and
	 * trigger a cold-cache traffic spike. Everything this plugin caches is
	 * either an option (update_option keeps the object cache coherent), a
	 * cp_portal_* transient (deleted below through the transient API so
	 * external caches stay coherent), or a short-TTL lock that must survive
	 * a deploy anyway (booking/Stripe/quote locks).
	 */
	mankai_portal_delete_plugin_transients();

	// Ensure portal foundation reads are not stale after invalidation (Redis, etc.).
	if ( function_exists( 'mankai_portal_invalidate_foundation_option_cache' ) ) {
		mankai_portal_invalidate_foundation_option_cache();
	}

	// Force leftover rewrite marker to re-run on next init (staff-redirect + PWA kill-switch).
	delete_option( 'mankai_admin_portal_rules_flushed' );

	if ( function_exists( 'flush_rewrite_rules' ) ) {
		flush_rewrite_rules( false );
	}
}

/**
 * Delete every Mankai transient without touching foreign cache entries (PERF-004).
 *
 * Enumerates this plugin's transient keys from the options table (covering the
 * DB-backed store and orphaned timeout rows) and deletes each one through the
 * transient API, which also purges external object caches. Prefixes must stay
 * in sync with the transient name families used across the plugin.
 *
 * @return int Number of transients deleted.
 */
function mankai_portal_delete_plugin_transients() {
	global $wpdb;

	$prefixes = array(
		'cp_portal_',
		'cp_fb_',
		'cp_print_order_',
		'cp_stripe_',
		'cp_pp_order_',
		'cp_gallery_',
		'cp_sel_extras_',
		'cp_gc_',
		'cp_coupon_',
		'cp_cal_',
		'cp_comm_',
		'cp_wf_',
	);

	$deleted = 0;
	foreach ( mankai_portal_prefixed_names_both( $prefixes ) as $prefix ) { // Each family under its old and its prefixed name.
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . $prefix ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%'
			)
		);
		foreach ( (array) $rows as $option_name ) {
			if ( 0 === strpos( $option_name, '_transient_timeout_' ) ) {
				$transient = substr( $option_name, strlen( '_transient_timeout_' ) );
			} else {
				$transient = substr( $option_name, strlen( '_transient_' ) );
			}
			if ( '' !== $transient && delete_transient( $transient ) ) {
				++$deleted;
			}
		}
		// Orphaned timeout rows whose value row is already gone.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%'
			)
		);
	}

	return $deleted;
}

/**
 * Runtime directories a real deploy can change.
 *
 * Never walk the whole plugin folder. A Local / git checkout often contains
 * vendor/, node_modules/, build/, tests/, docs/, and scratch _prm* trees —
 * 10k+ files. Recursing that on admin_init was a multi-second TTFB hit and
 * kept flipping the just-upgraded cache-bust because those files change.
 *
 * @return string[] Absolute directory paths.
 */
function mankai_portal_deploy_scan_roots() {
	if ( ! defined( 'MANKAI_PORTAL_DIR' ) || ! is_dir( MANKAI_PORTAL_DIR ) ) {
		return array();
	}

	$roots = array();
	foreach ( array( 'src', 'includes', 'assets', 'languages', 'portal-email-templates', 'vendor/freemius', 'vendor/dompdf' ) as $rel ) {
		$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
		if ( is_dir( $path ) ) {
			$roots[] = $path;
		}
	}

	return $roots;
}

/**
 * Iterate runtime plugin files (root-level + deploy-scan roots).
 *
 * Root is non-recursive so vendor/node_modules/build/tests/docs/scratch
 * stay out of the walk. Dotfiles and `_`-prefixed scratch files are skipped.
 *
 * @param string[] $exts Lowercase extensions without a leading dot.
 * @return \Generator<int,\SplFileInfo>
 */
function mankai_portal_iter_runtime_files( array $exts ) {
	$want = array_fill_keys( $exts, true );
	if ( ! defined( 'MANKAI_PORTAL_DIR' ) || ! is_dir( MANKAI_PORTAL_DIR ) ) {
		return;
	}

	try {
		foreach ( new DirectoryIterator( MANKAI_PORTAL_DIR ) as $file ) {
			if ( $file->isDot() || ! $file->isFile() ) {
				continue;
			}
			$name = $file->getFilename();
			if ( isset( $name[0] ) && ( '_' === $name[0] || '.' === $name[0] ) ) {
				continue;
			}
			$ext = strtolower( $file->getExtension() );
			if ( ! isset( $want[ $ext ] ) ) {
				continue;
			}
			yield $file;
		}
	} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
		// Plugin root unreadable — signature/bust become no-ops.
	}

	foreach ( mankai_portal_deploy_scan_roots() as $root ) {
		try {
			$it = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::LEAVES_ONLY
			);
			foreach ( $it as $file ) {
				$ext = strtolower( pathinfo( (string) $file, PATHINFO_EXTENSION ) );
				if ( ! isset( $want[ $ext ] ) ) {
					continue;
				}
				yield $file;
			}
		} catch ( \Throwable $e ) {
			continue;
		}
	}
}

/**
 * Invalidate THIS plugin's compiled bytecode in OPcache.
 *
 * Stale OPcache is the #1 reason a plugin file overwrite appears to "do nothing"
 * on a live host - especially where opcache.validate_timestamps=0 (managed hosts,
 * tuned VPS). We invalidate only runtime plugin PHP with force=true, which
 * works regardless of validate_timestamps and leaves every other plugin/theme
 * untouched. A full opcache_reset() is used only as a last-resort fallback.
 *
 * Data-safe: OPcache holds compiled PHP, never site content. Clearing it only
 * forces a recompile on the next request; nothing is lost. The refresh lands on
 * the NEXT request, since the current one already executed the old bytecode.
 *
 * @return int Number of files invalidated (0 when OPcache is unavailable/disabled).
 */
function mankai_portal_bust_opcache() {
	if ( ! function_exists( 'opcache_invalidate' ) && ! function_exists( 'opcache_reset' ) ) {
		return 0;
	}

	// Respect an explicitly disabled OPcache (avoids noisy warnings).
	if ( function_exists( 'ini_get' ) ) {
		$enabled = ini_get( 'opcache.enable' );
		if ( '' !== (string) $enabled && ! filter_var( $enabled, FILTER_VALIDATE_BOOLEAN ) ) {
			return 0;
		}
	}

	$count = 0;

	if ( function_exists( 'opcache_invalidate' ) && defined( 'MANKAI_PORTAL_DIR' ) && is_dir( MANKAI_PORTAL_DIR ) ) {
		try {
			foreach ( mankai_portal_iter_runtime_files( array( 'php' ) ) as $file ) {
				if ( @opcache_invalidate( (string) $file, true ) ) {
					++$count;
				}
			}
		} catch ( \Throwable $e ) {
			$count = 0;
		}
	}

	// Fallback: could not target individual files - reset the whole cache.
	if ( 0 === $count && function_exists( 'opcache_reset' ) ) {
		if ( @opcache_reset() ) {
			$count = 1;
		}
	}

	return $count;
}

/**
 * Deep deploy signature: md5 over runtime PHP/CSS/JS path + size + mtime.
 *
 * The main-file build stamp (mankai_portal_current_build_stamp) only sees the primary
 * plugin file. This catches partial deploys - e.g. syncing a single changed file
 * over FTP - where the main file's mtime never moves. Dev trees (vendor tests,
 * node_modules, build/, scratch scripts) are excluded.
 *
 * @return string Empty string when the plugin dir cannot be scanned.
 */
function mankai_portal_deep_build_signature() {
	if ( ! defined( 'MANKAI_PORTAL_DIR' ) || ! is_dir( MANKAI_PORTAL_DIR ) ) {
		return '';
	}

	$base  = trailingslashit( str_replace( '\\', '/', MANKAI_PORTAL_DIR ) );
	$parts = array();

	try {
		foreach ( mankai_portal_iter_runtime_files( array( 'php', 'css', 'js' ) ) as $file ) {
			$abs     = str_replace( '\\', '/', (string) $file );
			$rel     = ( 0 === strpos( $abs, $base ) ) ? substr( $abs, strlen( $base ) ) : $abs;
			$parts[] = $rel . ':' . (int) $file->getSize() . ':' . (int) $file->getMTime();
		}
	} catch ( \Throwable $e ) {
		return '';
	}

	if ( empty( $parts ) ) {
		return '';
	}

	sort( $parts );
	return md5( implode( '|', $parts ) );
}

/**
 * Backstop deploy detector (partial uploads).
 *
 * The init:2 self-heal (main-file stamp) already catches a full-plugin upload
 * instantly. This admin-only, time-throttled scan additionally catches a single
 * changed file that never moved the main plugin file. It runs only on Mankai's own
 * staff screens for capable users (never on the frontend, AJAX, cron, or local WP)
 * and at most once an hour (core/deploy-detect.php), so it never taxes visitor requests.
 */
add_action( 'admin_init', 'mankai_portal_maybe_deep_detect_deploy', 1 );
/**
 * Busts caches when an admin scan sees changed plugin files.
 *
 * @return void Nothing is returned.
 */
function mankai_portal_maybe_deep_detect_deploy() {
	if ( wp_installing() || wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}
	if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	// Local checkouts keep changing (CSS rebuilds, scratch files). OPcache
	// validate_timestamps already picks up edits; this scan only false-triggers.
	if ( function_exists( 'wp_get_environment_type' ) && 'local' === wp_get_environment_type() ) {
		return;
	}

	if ( ! mankai_portal_deep_detect_is_due( time() ) ) {
		return; // Not a Mankai screen, or throttled.
	}

	$sig = mankai_portal_deep_build_signature();
	if ( '' === $sig ) {
		return;
	}

	$stored = (string) get_option( 'mankai_portal_deep_build_sig', '' );
	if ( $stored === $sig ) {
		return; // No file changes.
	}

	if ( function_exists( 'mankai_portal_upgrade_bust_caches' ) ) {
		mankai_portal_upgrade_bust_caches();
	}
	set_transient( 'mankai_portal_just_upgraded', 10, 600 );

	update_option( 'mankai_portal_deep_build_sig', $sig, false );

	// Keep the main-file stamp in sync so the init:2 self-heal does not re-fire
	// redundantly on the next request for the same deploy.
	if ( function_exists( 'mankai_portal_current_build_stamp' ) ) {
		update_option( 'mankai_portal_installed_build', mankai_portal_current_build_stamp(), true );
	}
}

/**
 * Reset OPcache the moment WordPress finishes updating/uploading this plugin
 * through its own updater (Plugins → Add New → Upload, or auto-update). Fires
 * before the redirect back, so the very next admin request runs fresh bytecode.
 */
add_action(
	'upgrader_process_complete',
	function ( $upgrader, $options ) {
		if ( ! is_array( $options ) || 'plugin' !== ( $options['type'] ?? '' ) ) {
			return;
		}
		$me       = defined( 'MANKAI_PORTAL_FILE' ) ? plugin_basename( MANKAI_PORTAL_FILE ) : '';
		$affected = array();
		if ( isset( $options['plugins'] ) && is_array( $options['plugins'] ) ) {
			$affected = $options['plugins'];
		} elseif ( ! empty( $options['plugin'] ) ) {
			$affected = array( $options['plugin'] );
		}
		if ( $me && ! in_array( $me, (array) $affected, true ) ) {
			return;
		}
		// Force full re-detection on the next request and clear stale bytecode now.
		delete_option( 'mankai_portal_installed_build' );
		delete_option( 'mankai_portal_deep_build_sig' );
		if ( function_exists( 'mankai_portal_bust_opcache' ) ) {
			mankai_portal_bust_opcache();
		}
	},
	10,
	2
);

/**
 * Manual "Force refresh" - a guaranteed way to make a deploy take effect.
 *
 * Clears OPcache (this plugin), the object cache, plugin transients, and bumps
 * the asset cache key. Never touches site data. Useful both as a safety valve and
 * to bootstrap this very feature the first time (when the currently-running
 * bytecode predates the automatic OPcache reset).
 */
add_action( 'admin_post_mankai_portal_force_refresh', 'mankai_portal_handle_force_refresh' );
/**
 * Clears deploy caches for a manual refresh and redirects back.
 *
 * @return void Nothing is returned.
 */
function mankai_portal_handle_force_refresh() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do this.', 'mankai-crm' ) );
	}
	check_admin_referer( 'mankai_portal_force_refresh' );

	// Force both detectors to treat the next load as a fresh deploy too.
	delete_option( 'mankai_portal_installed_build' );
	delete_option( 'mankai_portal_deep_build_sig' );
	delete_option( 'mankai_portal_deep_scan_next' );

	if ( function_exists( 'mankai_portal_upgrade_bust_caches' ) ) {
		mankai_portal_upgrade_bust_caches(); // Includes mankai_portal_bust_opcache().
	} elseif ( function_exists( 'mankai_portal_bust_opcache' ) ) {
		mankai_portal_bust_opcache();
	}

	$redirect = wp_get_referer();
	if ( ! $redirect ) {
		$redirect = function_exists( 'mankai_admin_portal_url' )
			? mankai_admin_portal_url( 'system-health' )
			: admin_url( 'admin.php?page=cp-ledger-portal-setup' );
	}
	$redirect = add_query_arg( 'cp_cache', 'flushed', remove_query_arg( 'cp_cache', $redirect ) );
	wp_safe_redirect( $redirect );
	exit;
}

// mankai_portal_upgrade_migrate_stale_colors() and mankai_portal_is_known_old_color(): core/settings-color-migration.php.

// The post-update cache notice and its Dismiss: core/post-update-cache-notice.php.
