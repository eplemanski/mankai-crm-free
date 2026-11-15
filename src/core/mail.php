<?php
/**
 * Unified outbound mail transport (S15).
 *
 * Before this module the plugin had **two** transports that never met:
 *
 *  - `src/features/inbox/smtp.php` talked to PHPMailer directly with the
 *    Communications SMTP credentials — used only by staff inbox replies.
 *  - Every other send (~40 transactional events, every WordPress core email)
 *    called bare `wp_mail()`, which knew nothing about that configuration.
 *
 * There was no `phpmailer_init` hook anywhere in the plugin, so configured SMTP
 * was silently bypassed by almost all mail the product sends. This module fixes
 * that at the root: one `phpmailer_init` listener makes **every** `wp_mail()`
 * SMTP-aware, so the 16 direct `wp_mail()` call sites elsewhere in the tree are
 * corrected without touching any of them.
 *
 * On top of that sits `mankai_mail()` — the single entry point that adds delivery
 * logging (`mankai_mail_log`) and durable retry via `mankai_portal_jobs`.
 *
 * Timing note (Correction 7): retries are **best-effort**. They drain on the
 * automation cron, so their latency depends on WP-Cron actually running. Nothing
 * here promises a delivery deadline.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_MAIL_DB_VERSION' ) ) {
	define( 'MANKAI_MAIL_DB_VERSION', '2' );
}
if ( ! defined( 'MANKAI_MAIL_OPT_SETTINGS' ) ) {
	define( 'MANKAI_MAIL_OPT_SETTINGS', 'mankai_mail_settings' );
}
require_once __DIR__ . '/mail-text.php';
require_once __DIR__ . '/mail-log.php';
require_once __DIR__ . '/mail-observer.php';
require_once __DIR__ . '/mail-plugins.php';
require_once __DIR__ . '/mail-status.php';
require_once __DIR__ . '/mail-move.php';
require_once __DIR__ . '/mail-move-notice.php';

/*
-------------------------------------------------------------------------
 * Settings
 * ----------------------------------------------------------------------
 */

/**
 * Shape of `mankai_mail_settings` with safe defaults.
 *
 * @return array<string,mixed>
 */
function mankai_mail_default_settings() {
	return array(
		'smtp_host'        => '',
		'smtp_port'        => 587,
		'smtp_encryption'  => 'tls',
		'smtp_username'    => '',
		'smtp_password'    => '',
		'from_email'       => '',
		'from_name'        => '',
		'reply_to'         => '',
		// SEC-005: certificate verification is ON unless explicitly disabled.
		'smtp_verify_cert' => true,
	);
}

/**
 * Stored mail settings with the SMTP password revealed.
 *
 * Never persist the array this returns — it holds plaintext. Write through
 * {@see mankai_mail_update_settings()}, which seals.
 *
 * @return array<string,mixed>
 */
function mankai_mail_get_settings() {
	$stored = get_option( MANKAI_MAIL_OPT_SETTINGS, array() );
	if ( ! is_array( $stored ) ) {
		$stored = array();
	}
	$settings = array_merge( mankai_mail_default_settings(), $stored );

	if ( ! empty( $settings['smtp_password'] ) ) {
		$settings['smtp_password'] = function_exists( 'mankai_portal_secret_reveal' )
			? mankai_portal_secret_reveal( (string) $settings['smtp_password'] )
			: '';
	}

	$settings['smtp_port']        = absint( $settings['smtp_port'] );
	$settings['smtp_verify_cert'] = ! empty( $settings['smtp_verify_cert'] );

	return $settings;
}

/**
 * Record that the SMTP password could not be encrypted at rest.
 *
 * The save then answers false, so the operator is told it failed instead of
 * seeing "Settings saved." over a silently unchanged secret (audit B5-11).
 *
 * @return void
 */
function mankai_mail_note_seal_failure() {
	mankai_log( 'Mankai CRM: SMTP password not saved - encryption at rest is unavailable (libsodium missing or key unreadable).' );
}

/**
 * Persist mail settings, sealing the SMTP password at rest (SEC-005).
 *
 * A password that arrives already sealed is stored as-is rather than being
 * unsealed and resealed — pointless churn, and it would break if the key had
 * rotated.
 *
 * @param array<string,mixed> $settings Settings to merge over the stored ones.
 * @return bool
 */
function mankai_mail_update_settings( array $settings ) {
	$stored = get_option( MANKAI_MAIL_OPT_SETTINGS, array() );
	if ( ! is_array( $stored ) ) {
		$stored = array();
	}
	$next = array_merge( mankai_mail_default_settings(), $stored, $settings );

	$password        = (string) ( $next['smtp_password'] ?? '' );
	$stored_password = (string) ( $stored['smtp_password'] ?? '' );
	if ( '' === $password ) {
		$next['smtp_password'] = '';
	} elseif ( function_exists( 'mankai_portal_secret_is_sealed' ) && mankai_portal_secret_is_sealed( $password ) ) {
		$next['smtp_password'] = $password;
	} else {
		// Audit B5-11: when libsodium is missing or sealing throws, this used to
		// write an empty string over a perfectly good stored password and then
		// report "Settings saved." Outbound mail then failed silently for every
		// later send. Never destroy a working secret because we cannot encrypt
		// the replacement - keep what is stored and say so.
		$sealed = function_exists( 'mankai_portal_secret_seal' ) ? mankai_portal_secret_seal( $password ) : '';
		if ( '' !== $sealed ) {
			$next['smtp_password'] = $sealed;
		} else {
			$next['smtp_password'] = $stored_password;
			mankai_mail_note_seal_failure();
			return false;
		}
	}

	$next['smtp_port']        = absint( $next['smtp_port'] );
	$next['smtp_encryption']  = in_array( $next['smtp_encryption'], array( 'ssl', 'tls', 'none' ), true ) ? $next['smtp_encryption'] : 'tls';
	$next['smtp_verify_cert'] = ! empty( $next['smtp_verify_cert'] );

	return (bool) update_option( MANKAI_MAIL_OPT_SETTINGS, $next, false );
}

/**
 * One-time, idempotent migration of SMTP settings out of the Communications
 * option and into `mankai_mail_settings`.
 *
 * Sealed values are copied **verbatim** — never unsealed and resealed. Runs on
 * `init` so cron-only sites migrate too. mankai_mail_drop_legacy_settings() then
 * deletes `mankai_comm_email_settings`.
 *
 * @return bool True when a migration was performed on this call.
 */
function mankai_mail_maybe_migrate_settings() {
	if ( get_option( 'mankai_mail_settings_migrated' ) ) {
		return false;
	}

	$legacy = get_option( 'mankai_comm_email_settings', array() );
	if ( ! is_array( $legacy ) ) {
		$legacy = array();
	}

	$existing = get_option( MANKAI_MAIL_OPT_SETTINGS, array() );
	if ( ! is_array( $existing ) ) {
		$existing = array();
	}

	$next = array_merge( mankai_mail_default_settings(), $existing );

	// Raw copy: the password stays exactly as stored, sealed or legacy-base64,
	// so mankai_portal_secret_reveal()'s dual-read keeps working either way.
	$map = array(
		'smtp_host'       => 'smtp_host',
		'smtp_port'       => 'smtp_port',
		'smtp_encryption' => 'smtp_encryption',
		'smtp_username'   => 'smtp_username',
		'smtp_password'   => 'smtp_password',
	);
	foreach ( $map as $from => $to ) {
		if ( array_key_exists( $from, $legacy ) && '' !== (string) $legacy[ $from ] ) {
			$next[ $to ] = $legacy[ $from ];
		}
	}

	if ( '' === (string) $next['from_email'] && ! empty( $legacy['email_address'] ) ) {
		$next['from_email'] = sanitize_email( (string) $legacy['email_address'] );
	}
	if ( '' === (string) $next['reply_to'] && ! empty( $legacy['email_address'] ) ) {
		$next['reply_to'] = sanitize_email( (string) $legacy['email_address'] );
	}
	if ( array_key_exists( 'allow_insecure_tls', $legacy ) ) {
		$next['smtp_verify_cert'] = empty( $legacy['allow_insecure_tls'] );
	}

	$next['smtp_port']       = absint( $next['smtp_port'] ) ?: 587;
	$next['smtp_encryption'] = in_array( $next['smtp_encryption'], array( 'ssl', 'tls', 'none' ), true ) ? $next['smtp_encryption'] : 'tls';

	update_option( MANKAI_MAIL_OPT_SETTINGS, $next, false );
	update_option( 'mankai_mail_settings_migrated', 1, false );

	return true;
}
add_action( 'init', 'mankai_mail_maybe_migrate_settings', 8 );

/**
 * Delete the old Communications copy of the SMTP settings once they live in
 * `mankai_mail_settings`. Nothing reads it any more, and its password may be the
 * legacy base64 form, so a leftover copy is only a risk. Runs after the
 * migration, on every site that migrated before this existed too.
 *
 * @return bool True when the old copy was deleted on this call.
 */
function mankai_mail_drop_legacy_settings() {
	if ( ! get_option( 'mankai_mail_settings_migrated' ) || false === get_option( 'mankai_comm_email_settings', false ) ) {
		return false;
	}
	if ( ! is_array( get_option( MANKAI_MAIL_OPT_SETTINGS, false ) ) ) {
		return false;
	}
	return (bool) delete_option( 'mankai_comm_email_settings' );
}
add_action( 'init', 'mankai_mail_drop_legacy_settings', 9 );

/*
-------------------------------------------------------------------------
 * SMTP primitives — moved from src/features/inbox/smtp.php and, for the
 * stream options, from src/features/inbox/providers/provider-factory.php.
 * Port auto-negotiation and remember-what-worked behaviour are preserved.
 * ----------------------------------------------------------------------
 */

/**
 * Whether certificates must verify.
 *
 * Reads `smtp_verify_cert` from `mankai_mail_settings`. The legacy source of truth
 * was the inverted `allow_insecure_tls` flag on the Communications option; the
 * migration flips it once, and the default stays "verify" either way (SEC-005).
 *
 * @param array<string,mixed>|null $settings Settings (defaults to stored).
 * @return bool True when certificates must verify.
 */
function mankai_mail_tls_verification_enabled( $settings = null ) {
	if ( ! is_array( $settings ) ) {
		$settings = mankai_mail_get_settings();
	}
	if ( array_key_exists( 'smtp_verify_cert', $settings ) ) {
		return ! empty( $settings['smtp_verify_cert'] );
	}
	// Legacy shape, and the safe default: verify unless explicitly opted out.
	return empty( $settings['allow_insecure_tls'] );
}

/**
 * PHPMailer/SMTP stream context options honouring the TLS verification policy.
 *
 * @param array<string,mixed>|null $settings Settings (defaults to stored).
 * @return array{ssl:array<string,bool>}
 */
function mankai_mail_smtp_stream_options( $settings = null ) {
	$verify = mankai_mail_tls_verification_enabled( $settings );
	return array(
		'ssl' => array(
			'verify_peer'       => $verify,
			'verify_peer_name'  => $verify,
			'allow_self_signed' => ! $verify,
		),
	);
}

/*
-------------------------------------------------------------------------
 * phpmailer_init — the fix for the two-transport defect
 * ----------------------------------------------------------------------
 */

/**
 * Fingerprints of the SMTP plugins that own the transport when active.
 *
 * Kept separate from the detection loop so a site running some other mail
 * plugin can register it rather than patching the loop.
 *
 * @return array<string, array{classes: string[], functions: string[], constants: string[], plugins: string[]}>
 */
function mankai_mail_third_party_smtp_signatures() {
	$signatures = array(
		'wp-mail-smtp' => array(
			'classes'   => array( 'WPMailSMTP\Core' ),
			'functions' => array( 'wp_mail_smtp' ),
			'constants' => array( 'WPMS_PLUGIN_VER', 'WPMS_ON' ),
			'plugins'   => array( 'wp-mail-smtp/wp_mail_smtp.php', 'wp-mail-smtp-pro/wp_mail_smtp.php' ),
		),
		'post-smtp'    => array(
			'classes'   => array( 'PostmanWpMail', 'PostSmtp' ),
			'functions' => array(),
			'constants' => array( 'POST_SMTP_VER', 'POST_SMTP_BASE' ),
			'plugins'   => array( 'post-smtp/postman-smtp.php' ),
		),
		'fluent-smtp'  => array(
			'classes'   => array( 'FluentMail\App\Application' ),
			'functions' => array(),
			'constants' => array( 'FLUENTMAIL', 'FLUENTMAIL_PLUGIN_FILE' ),
			'plugins'   => array( 'fluent-smtp/fluent-smtp.php' ),
		),
		'easy-wp-smtp' => array(
			'classes'   => array( 'EasyWPSMTP\Core', 'EasyWPSMTP' ),
			'functions' => array(),
			'constants' => array( 'EasyWPSMTP_PLUGIN_VERSION', 'EASY_WP_SMTP_PLUGIN_FILE' ),
			'plugins'   => array( 'easy-wp-smtp/easy-wp-smtp.php' ),
		),
		'gosmtp'       => array(
			'classes'   => array(),
			'functions' => array( 'gosmtp_load_plugin' ),
			'constants' => array( 'GOSMTP_VERSION' ),
			'plugins'   => array( 'gosmtp/gosmtp.php' ),
		),
		'suremails'    => array(
			'classes'   => array(),
			'functions' => array(),
			'constants' => array( 'SUREMAILS_VERSION' ),
			'plugins'   => array( 'suremails/suremails.php' ),
		),
	);

	/**
	 * Filter the SMTP plugins Mankai stands down for.
	 *
	 * @param array<string, array{classes: string[], functions: string[], constants: string[], plugins: string[]}> $signatures Fingerprints.
	 */
	return (array) apply_filters( 'mankai_mail_third_party_smtp_signatures', $signatures );
}

/**
 * Identify the mail plugin that sends this site's email: active and set up.
 *
 * One that is active but left on its defaults sends through PHP mail, so the
 * Email delivery account keeps sending rather than standing down for it.
 *
 * @return string Identifier of the plugin, or '' when none sends.
 */
function mankai_mail_detect_third_party_smtp() {
	foreach ( mankai_mail_active_mail_plugins() as $slug ) {
		if ( mankai_mail_third_party_smtp_configured( $slug ) ) {
			return $slug;
		}
	}

	return '';
}

/**
 * Known mail plugins that are active, set up or not.
 *
 * Detection is by class/function/constant rather than plugin path wherever
 * possible, because those work on every request; `is_plugin_active()` needs an
 * admin include and misses must-use and network activations.
 *
 * @return string[] Signature keys.
 */
function mankai_mail_active_mail_plugins() {
	$active = array();
	foreach ( mankai_mail_third_party_smtp_signatures() as $slug => $sig ) {
		if ( mankai_mail_signature_matches( (array) $sig ) ) {
			$active[] = (string) $slug;
		}
	}
	return $active;
}

/**
 * Whether one plugin fingerprint is present.
 *
 * @param array<string,string[]> $sig classes, functions, constants, plugins.
 * @return bool
 */
function mankai_mail_signature_matches( array $sig ) {
	foreach ( (array) ( $sig['classes'] ?? array() ) as $class ) {
		if ( class_exists( (string) $class ) ) {
			return true;
		}
	}
	foreach ( (array) ( $sig['functions'] ?? array() ) as $fn ) {
		if ( function_exists( (string) $fn ) ) {
			return true;
		}
	}
	foreach ( (array) ( $sig['constants'] ?? array() ) as $const ) {
		if ( defined( (string) $const ) ) {
			return true;
		}
	}
	if ( function_exists( 'is_plugin_active' ) ) {
		foreach ( (array) ( $sig['plugins'] ?? array() ) as $file ) {
			if ( is_plugin_active( (string) $file ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * Whether the saved SMTP settings carry a usable credential pair.
 *
 * A username without a password (or the reverse) is not a credential pair -
 * PHPMailer would offer a half-empty AUTH, which every server rejects.
 *
 * @param array<string,mixed>|null $settings Optional pre-fetched settings.
 * @return bool
 */
function mankai_mail_smtp_has_credentials( $settings = null ) {
	if ( ! is_array( $settings ) ) {
		$settings = mankai_mail_get_settings();
	}

	return '' !== trim( (string) ( $settings['smtp_username'] ?? '' ) )
		&& '' !== (string) ( $settings['smtp_password'] ?? '' );
}

/**
 * Whether this plugin should configure PHPMailer for the current send.
 *
 * False when no host is configured, when another SMTP plugin owns the
 * transport, or when the account was switched off after email moved to
 * FluentSMTP (mail-move.php). Two SMTP configurations fighting over one
 * PHPMailer instance is worse than none.
 *
 * Audit A6-44: this used to demand a username and a password as well. An
 * IP-authenticated relay or a local MTA takes a host and no credentials at
 * all, so an operator who filled in only the host got no error and no SMTP -
 * mail fell silently through to wp_mail()'s default transport, which is the
 * exact two-transport defect this file was written to fix. The host is the
 * only hard requirement; whether to authenticate is a separate question, and
 * mankai_mail_smtp_has_credentials() answers it at configure time.
 *
 * A half-filled credential pair still takes the SMTP path deliberately: it
 * fails at the server and is recorded in mankai_mail_log with an error the
 * operator can see and fix. Silently routing that send down a second transport
 * is the outcome this guard exists to prevent.
 *
 * @return bool
 */
function mankai_mail_should_manage_smtp() {
	$settings = mankai_mail_get_settings();
	$has_host = '' !== trim( (string) $settings['smtp_host'] );

	$should = $has_host && '' === mankai_mail_detect_third_party_smtp() && ! mankai_mail_account_retired();

	/**
	 * Filter whether Mankai configures SMTP for outgoing mail.
	 *
	 * @param bool                $should   Whether to manage the transport.
	 * @param array<string,mixed> $settings Mail settings (password revealed).
	 */
	return (bool) apply_filters( 'mankai_mail_manage_smtp', $should, $settings );
}

/**
 * Apply `mankai_mail_settings` to every `wp_mail()` send.
 *
 * This single hook is what makes the ~40 transactional events and all 16 direct
 * `wp_mail()` call sites SMTP-aware. Credentials are assigned to the PHPMailer
 * instance and never logged.
 *
 * @param \PHPMailer\PHPMailer\PHPMailer|object $phpmailer PHPMailer instance (by reference from WordPress).
 * @return void
 */
function mankai_mail_configure_phpmailer( $phpmailer ) {
	if ( ! is_object( $phpmailer ) || ! method_exists( $phpmailer, 'isSMTP' ) ) {
		return;
	}
	if ( ! mankai_mail_should_manage_smtp() ) {
		return;
	}

	$settings = mankai_mail_get_settings();
	$enc      = (string) $settings['smtp_encryption'];
	// Audit A6-44: authenticate only when there is something to authenticate
	// with. An IP-authenticated relay or a local MTA takes a host and no
	// credentials; offering it an empty AUTH is a failed login, not a send.
	$auth = mankai_mail_smtp_has_credentials( $settings );

	$phpmailer->isSMTP();
	$phpmailer->Host     = (string) $settings['smtp_host'];
	$phpmailer->Port     = absint( $settings['smtp_port'] ) ?: 587;
	$phpmailer->SMTPAuth = $auth;
	if ( $auth ) {
		$phpmailer->Username = (string) $settings['smtp_username'];
		$phpmailer->Password = (string) $settings['smtp_password'];
	}
	$phpmailer->Timeout     = 12;
	$phpmailer->SMTPOptions = mankai_mail_smtp_stream_options( $settings );

	if ( 'tls' === $enc ) {
		$phpmailer->SMTPSecure = 'tls';
	} elseif ( 'ssl' === $enc ) {
		$phpmailer->SMTPSecure = 'ssl';
	} else {
		$phpmailer->SMTPSecure  = '';
		$phpmailer->SMTPAutoTLS = false;
	}

	// Many providers reject a From that is not the authenticated mailbox. The
	// name is kept from the message unless SMTP sets one (never left blank).
	$from = mankai_mail_account_from( $settings );
	if ( '' !== $from && method_exists( $phpmailer, 'setFrom' ) ) {
		$name = mankai_mail_smtp_from_name( $settings, (string) ( $phpmailer->FromName ?? '' ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's own property.
		try {
			$phpmailer->setFrom( $from, $name, false );
		} catch ( \Throwable $e ) {
			// A rejected From is not worth aborting the send over; PHPMailer
			// keeps whatever WordPress set. Never log: it may carry the address.
			unset( $e );
		}
	}

	// Read back by mankai_mail() to record which transport actually carried the
	// message, without inspecting PHPMailer internals after the fact.
	$GLOBALS['mankai_mail_transport_used'] = 'smtp';
}
add_action( 'phpmailer_init', 'mankai_mail_configure_phpmailer' );

/**
 * The From address the sending account uses: the saved From email, else the sign-in.
 *
 * @param array<string,mixed> $settings Mail settings.
 * @return string '' when neither is an address.
 */
function mankai_mail_account_from( array $settings ) {
	$from = (string) ( $settings['from_email'] ?? '' );
	if ( '' === $from && is_email( (string) ( $settings['smtp_username'] ?? '' ) ) ) {
		$from = (string) $settings['smtp_username'];
	}
	return is_email( $from ) ? $from : '';
}

/**
 * Last say on PHPMailer: when code that ran after the sending account changed
 * its transport, server or From (a host's must-use plugin does this on EasyWP),
 * note who and put the account back, so it covers every email.
 *
 * @param \PHPMailer\PHPMailer\PHPMailer|object $phpmailer PHPMailer instance.
 * @return void
 */
function mankai_mail_reassert_phpmailer( $phpmailer ) {
	if ( 'smtp' !== ( $GLOBALS['mankai_mail_transport_used'] ?? '' ) || ! is_object( $phpmailer ) ) {
		return;
	}
	$changed = mankai_mail_phpmailer_drift( $phpmailer, mankai_mail_get_settings() );
	if ( array() === $changed ) {
		return;
	}
	// Another SMTP server is a mail plugin's deliberate choice, not a host falling back.
	$other_smtp = ! in_array( 'transport', $changed, true ) && in_array( 'server', $changed, true );

	/**
	 * Filter whether the sending account is put back after other code changed it.
	 *
	 * @param bool     $reassert Whether to re-apply the account.
	 * @param string[] $changed  What was changed: transport, server, from.
	 */
	$reassert = (bool) apply_filters( 'mankai_mail_reassert_account', ! $other_smtp, $changed );
	mankai_mail_note_override( $changed, mankai_mail_hook_owners( 'phpmailer_init', 'mankai_mail_configure_phpmailer', 'mankai_mail_reassert_phpmailer' ), $reassert );
	if ( $reassert ) {
		mankai_mail_configure_phpmailer( $phpmailer );
		return;
	}
	$GLOBALS['mankai_mail_transport_used'] = 'wp_mail';
}
add_action( 'phpmailer_init', 'mankai_mail_reassert_phpmailer', PHP_INT_MAX - 1 );

/**
 * What differs on PHPMailer from the sending account.
 *
 * @param object              $phpmailer PHPMailer instance.
 * @param array<string,mixed> $settings  Mail settings.
 * @return string[] transport, server, from.
 */
function mankai_mail_phpmailer_drift( $phpmailer, array $settings ) {
	$vars    = get_object_vars( $phpmailer );
	$changed = array();
	if ( 'smtp' !== (string) ( $vars['Mailer'] ?? '' ) ) {
		$changed[] = 'transport';
	}
	$want_port = absint( $settings['smtp_port'] ?? 0 );
	$want_port = 0 === $want_port ? 587 : $want_port;
	$port      = (int) ( $vars['Port'] ?? 0 );
	if ( 0 !== strcasecmp( (string) ( $vars['Host'] ?? '' ), trim( (string) ( $settings['smtp_host'] ?? '' ) ) ) || $port !== $want_port ) {
		$changed[] = 'server';
	}
	$from = mankai_mail_account_from( $settings );
	if ( '' !== $from && 0 !== strcasecmp( (string) ( $vars['From'] ?? '' ), $from ) ) {
		$changed[] = 'from';
	}
	return $changed;
}

/**
 * Remember the latest override for Email delivery and System Health (one write an hour at most).
 *
 * @param string[] $changed  What was changed.
 * @param string[] $owners   Who registered the callbacks that ran after the account.
 * @param bool     $reasserted Whether the account was put back.
 * @return void
 */
function mankai_mail_note_override( array $changed, array $owners, $reasserted = true ) {
	$prev = get_option( 'mankai_mail_override_seen', array() );
	$row  = array(
		'changed'    => $changed,
		'owners'     => $owners,
		'reasserted' => (bool) $reasserted,
	);
	if ( is_array( $prev ) && array_intersect_key( $prev, $row ) === $row && time() - (int) ( $prev['at'] ?? 0 ) < HOUR_IN_SECONDS ) {
		return;
	}
	update_option( 'mankai_mail_override_seen', array( 'at' => time() ) + $row, false );
}

/*
-------------------------------------------------------------------------
 * mankai_mail() — the single entry point
 * ----------------------------------------------------------------------
 */

/**
 * Send one message through the unified transport.
 *
 * Delivery itself goes through `wp_mail()`, which the `phpmailer_init` listener
 * above has already made SMTP-aware; `mankai_mail()` adds the header contract, the
 * delivery log, and durable retry.
 *
 * Retry timing is **best-effort** — the queue drains on the automation cron.
 *
 * @param string              $to      Recipient address.
 * @param string              $subject Subject line.
 * @param string              $html    HTML body.
 * @param array<string,mixed> $args    event_key, context_type, context_id,
 *                                     conversation_id, headers, attachments,
 *                                     reply_to, from_name, from_email,
 *                                     list_unsubscribe, retry, idempotency_key.
 * @return bool True when `wp_mail()` accepted the message.
 */
function mankai_mail( $to, $subject, $html, $args = array() ) {
	$args = is_array( $args ) ? $args : array();
	$to   = sanitize_email( (string) $to );

	if ( ! is_email( $to ) ) {
		return false;
	}
	// A held booking's placeholder address has no mailbox: not sent, not logged, not retried (privacy/claim-mail.php).
	if ( function_exists( 'mankai_privacy_is_claim_email' ) && mankai_privacy_is_claim_email( $to ) ) {
		return false;
	}

	$settings = mankai_mail_get_settings();
	$headers  = isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array();

	if ( ! mankai_mail_headers_have( $headers, 'content-type' ) ) {
		$headers[] = 'Content-Type: text/html; charset=UTF-8';
	}

	if ( ! mankai_mail_headers_have( $headers, 'from' ) ) {
		$from_email = sanitize_email( (string) ( $args['from_email'] ?? $settings['from_email'] ) );
		$from_name  = mankai_mail_default_from_name( (string) ( $args['from_name'] ?? $settings['from_name'] ) );
		if ( is_email( $from_email ) ) {
			$headers[] = '' !== $from_name
				? 'From: ' . $from_name . ' <' . $from_email . '>'
				: 'From: ' . $from_email;
		}
	}

	if ( ! mankai_mail_headers_have( $headers, 'reply-to' ) ) {
		$reply_to = sanitize_email( (string) ( $args['reply_to'] ?? $settings['reply_to'] ) );
		if ( is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}
	}

	$list_unsub = trim( (string) ( $args['list_unsubscribe'] ?? '' ) );
	if ( '' !== $list_unsub && ! mankai_mail_headers_have( $headers, 'list-unsubscribe' ) ) {
		$headers[] = 'List-Unsubscribe: ' . str_replace( array( "\r", "\n" ), '', $list_unsub );
	}

	$attachments = isset( $args['attachments'] ) && is_array( $args['attachments'] ) ? $args['attachments'] : array();

	// The delivery-log row is written by the observer (mail-observer.php), as for any wp_mail().
	$attempts = max( 1, absint( $args['attempts'] ?? 1 ) );
	$sent     = mankai_mail_observed_send( $to, $subject, $html, $headers, $attachments, mankai_mail_log_context( $args, $attempts ) );
	$log_id   = mankai_mail_observer_last_log_id();

	$retry = ! array_key_exists( 'retry', $args ) || (bool) $args['retry'];
	if ( ! $sent && $retry && function_exists( 'mankai_portal_jobs_enqueue' ) ) {
		mankai_mail_enqueue_retry( $to, $subject, $html, $args, $log_id, $attempts );
	}

	return $sent;
}

/**
 * Whether a header of this name is already present in a header array.
 *
 * @param string[] $headers Header lines.
 * @param string   $name    Lowercase header name.
 * @return bool
 */
function mankai_mail_headers_have( array $headers, $name ) {
	$name = strtolower( (string) $name ) . ':';
	foreach ( $headers as $header ) {
		if ( is_string( $header ) && 0 === strpos( strtolower( ltrim( $header ) ), $name ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The record a mankai_mail() send is about, for its delivery-log row.
 *
 * @param array<string,mixed> $args     mankai_mail() args or a retry payload.
 * @param int                 $attempts Attempt number.
 * @return array<string,mixed>
 */
function mankai_mail_log_context( array $args, $attempts ) {
	return array(
		'event_key'       => (string) ( $args['event_key'] ?? '' ),
		'context_type'    => (string) ( $args['context_type'] ?? '' ),
		'context_id'      => absint( $args['context_id'] ?? 0 ),
		'conversation_id' => absint( $args['conversation_id'] ?? 0 ),
		'attempts'        => max( 1, absint( $attempts ) ),
	);
}

/**
 * The most recent `wp_mail_failed` message, if WordPress recorded one.
 *
 * @return string
 */
function mankai_mail_last_wp_mail_error() {
	$error = $GLOBALS['mankai_mail_last_error'] ?? '';
	return is_string( $error ) ? $error : '';
}

/**
 * Capture `wp_mail_failed` so the delivery log can record why.
 *
 * @param \WP_Error|mixed $error Error from WordPress.
 * @return void
 */
function mankai_mail_capture_failure( $error ) {
	if ( is_object( $error ) && method_exists( $error, 'get_error_message' ) ) {
		$GLOBALS['mankai_mail_last_error'] = (string) $error->get_error_message();
	}
}
add_action( 'wp_mail_failed', 'mankai_mail_capture_failure' );

/**
 * Backoff schedule for the retry queue, in seconds, by attempt number.
 *
 * @param int $attempt Attempt that just failed (1-based).
 * @return int Delay before the next attempt.
 */
function mankai_mail_retry_delay( $attempt ) {
	$schedule = array(
		1 => 5 * MINUTE_IN_SECONDS,
		2 => 15 * MINUTE_IN_SECONDS,
		3 => HOUR_IN_SECONDS,
	);
	$attempt  = max( 1, absint( $attempt ) );
	return isset( $schedule[ $attempt ] ) ? $schedule[ $attempt ] : HOUR_IN_SECONDS;
}

/**
 * Queue a failed send for a later attempt.
 *
 * The body travels in the payload because the retry has to reproduce the same
 * message; it is never written to `mankai_mail_log`.
 *
 * @param string              $to       Recipient.
 * @param string              $subject  Subject.
 * @param string              $html     Body.
 * @param array<string,mixed> $args     Original mankai_mail() args.
 * @param int                 $log_id   Delivery-log row to update on retry.
 * @param int                 $attempts Attempts so far.
 * @return int Job ID, or 0.
 */
function mankai_mail_enqueue_retry( $to, $subject, $html, array $args, $log_id, $attempts ) {
	$idem = (string) ( $args['idempotency_key'] ?? '' );
	if ( '' === $idem ) {
		$idem = 'mail:' . substr( mankai_mail_to_hash( $to ), 0, 16 ) . ':' . substr( md5( (string) $subject ), 0, 16 );
	}

	$payload = array(
		'to'              => $to,
		'subject'         => (string) $subject,
		'html'            => (string) $html,
		'log_id'          => absint( $log_id ),
		'event_key'       => (string) ( $args['event_key'] ?? '' ),
		'context_type'    => (string) ( $args['context_type'] ?? '' ),
		'context_id'      => absint( $args['context_id'] ?? 0 ),
		'conversation_id' => absint( $args['conversation_id'] ?? 0 ),
		'headers'         => isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array(),
		'attachments'     => isset( $args['attachments'] ) && is_array( $args['attachments'] ) ? $args['attachments'] : array(),
		'reply_to'        => (string) ( $args['reply_to'] ?? '' ),
		'from_name'       => (string) ( $args['from_name'] ?? '' ),
		'from_email'      => (string) ( $args['from_email'] ?? '' ),
	);

	return (int) mankai_portal_jobs_enqueue(
		'mail_retry',
		$payload,
		array(
			'delay_seconds'   => mankai_mail_retry_delay( $attempts ),
			'idempotency_key' => substr( $idem, 0, 64 ),
			'max_attempts'    => 3,
			'entity_id'       => absint( $args['context_id'] ?? 0 ),
			// A duplicate mankai_mail() for the same logical message must not
			// reschedule the pending retry — keep the original timing.
			'replace_pending' => false,
		)
	);
}

/**
 * Drain the `mail_retry` queue.
 *
 * Runs on the automation cron, so timing is best-effort and depends on WP-Cron
 * firing. Each attempt updates the original `mankai_mail_log` row rather than
 * writing a new one, so one message stays one log entry.
 *
 * @return void
 */
function mankai_mail_process_retry_queue() {
	if ( ! function_exists( 'mankai_portal_jobs_claim' ) || ! mankai_portal_jobs_ready() ) {
		return;
	}

	$batch = mankai_portal_jobs_claim( 'mail_retry', (int) apply_filters( 'mankai_mail_retry_batch_size', 25 ) );

	foreach ( $batch as $job ) {
		$payload = is_array( $job['payload'] ) ? $job['payload'] : array();
		$to      = sanitize_email( (string) ( $payload['to'] ?? '' ) );
		$log_id  = absint( $payload['log_id'] ?? 0 );
		$attempt = max( 1, (int) $job['attempts'] );

		if ( ! is_email( $to ) ) {
			mankai_portal_jobs_fail( $job['id'], 'invalid recipient', 0, false, $job['claim_token'] ?? '' );
			continue;
		}

		$headers = isset( $payload['headers'] ) && is_array( $payload['headers'] ) ? $payload['headers'] : array();

		$sent = mankai_mail_observed_send(
			$to,
			(string) ( $payload['subject'] ?? '' ),
			(string) ( $payload['html'] ?? '' ),
			$headers,
			isset( $payload['attachments'] ) && is_array( $payload['attachments'] ) ? $payload['attachments'] : array(),
			array_merge( mankai_mail_log_context( $payload, $attempt ), array( 'log_id' => $log_id ) )
		);

		$exhausted = $attempt >= (int) $job['max_attempts'];
		$delivery  = mankai_mail_observer_last_delivery();

		mankai_mail_log_update(
			$log_id,
			array_merge(
				$delivery,
				array(
					'status'   => $sent ? 'sent' : ( $exhausted ? 'failed' : 'retrying' ),
					'error'    => $sent ? '' : ( '' !== $delivery['error'] ? $delivery['error'] : mankai_mail_last_wp_mail_error() ),
					'attempts' => $attempt,
				)
			)
		);

		if ( $sent ) {
			mankai_portal_jobs_complete( $job['id'], $job['claim_token'] ?? '' );
			continue;
		}

		if ( $exhausted ) {
			mankai_portal_jobs_fail( $job['id'], 'send failed after ' . $attempt . ' attempts', 0, false, $job['claim_token'] ?? '' );
			continue;
		}

		mankai_portal_jobs_fail( $job['id'], 'send failed', mankai_mail_retry_delay( $attempt ), true, $job['claim_token'] ?? '' );
	}
}
add_action( 'mankai_portal_automation_cron', 'mankai_mail_process_retry_queue', 30 );
