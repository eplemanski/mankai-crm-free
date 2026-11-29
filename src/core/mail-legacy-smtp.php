<?php
/**
 * The CRM's old sending account, for the sites that still send through it: its settings, the phpmailer_init hooks
 * that make every wp_mail() go through it, switching it off when a test email goes through FluentSMTP, and the notice
 * on CRM pages that email is moving to FluentSMTP.
 *
 * Loaded only where mankai_mail_legacy_smtp_needed() says so (mail-account-state.php): a site whose account was
 * switched off, or that never had one, never runs any of this. The file goes one release after stage 2.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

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

	$port                    = absint( $next['smtp_port'] );
	$next['smtp_port']       = $port ? $port : 587;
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
 * FluentSMTP (mail-account-state.php). Two SMTP configurations fighting over one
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

	$port = absint( $settings['smtp_port'] );

	// PHPMailer's own property names.
	$props = array(
		'Host'        => (string) $settings['smtp_host'],
		'Port'        => $port ? $port : 587,
		'SMTPAuth'    => $auth,
		'Timeout'     => 12,
		'SMTPOptions' => mankai_mail_smtp_stream_options( $settings ),
		'SMTPSecure'  => in_array( $enc, array( 'tls', 'ssl' ), true ) ? $enc : '',
	);
	if ( $auth ) {
		$props['Username'] = (string) $settings['smtp_username'];
		$props['Password'] = (string) $settings['smtp_password'];
	}
	if ( '' === $props['SMTPSecure'] ) {
		$props['SMTPAutoTLS'] = false;
	}

	$phpmailer->isSMTP();
	foreach ( $props as $prop => $value ) {
		$phpmailer->$prop = $value;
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
 * Who sends (mail-status.php) while the account is in use
 * ----------------------------------------------------------------------
 */

/**
 * The account part of mankai_mail_delivery_status(): no mail plugin sends and the account is not switched off.
 *
 * @param array<string,mixed> $status The status so far (mode host, no reason).
 * @return array<string,mixed>
 */
function mankai_mail_legacy_account_status( array $status ) {
	$settings = mankai_mail_get_settings();
	$stored   = get_option( MANKAI_MAIL_OPT_SETTINGS, array() );
	$host     = trim( (string) $settings['smtp_host'] );
	if ( '' === $host ) {
		$status['reason'] = 'no_host';
		return $status;
	}
	if ( ! mankai_mail_should_manage_smtp() ) {
		$status['reason'] = 'switched_off';
		$status['detail'] = implode( ', ', mankai_mail_hook_owners( 'mankai_mail_manage_smtp' ) );
		return $status;
	}

	$status['mode']    = 'account';
	$port              = absint( $settings['smtp_port'] );
	$status['account'] = $host . ':' . ( 0 === $port ? 587 : $port );
	$status['from']    = mankai_mail_account_from( $settings );
	if ( is_array( $stored ) && '' !== (string) ( $stored['smtp_password'] ?? '' ) && '' === (string) $settings['smtp_password'] ) {
		$status['warning'] = 'password_unreadable';
	} elseif ( '' !== trim( (string) $settings['smtp_username'] ) && '' === (string) $settings['smtp_password'] ) {
		$status['warning'] = 'no_password';
	}
	$seen = get_option( 'mankai_mail_override_seen', array() );
	if ( is_array( $seen ) && ! empty( $seen['at'] ) && time() - (int) $seen['at'] < 30 * DAY_IN_SECONDS ) {
		$status['override'] = $seen;
		if ( false === ( $seen['reasserted'] ?? true ) ) {
			$status['warning'] = 'other_sender';
		}
	}
	return $status;
}

/*
-------------------------------------------------------------------------
 * Moving to FluentSMTP: the switch-off and the notice
 * ----------------------------------------------------------------------
 */

/**
 * Switch the account off: copy what identifies it to the backup option and set
 * the flag. The account's own option is left exactly as it is.
 *
 * @param string $via Mail plugin that now sends (signature key).
 * @param int    $now Unix time (0 = now).
 * @return bool Whether it was switched off now.
 */
function mankai_mail_retire_account( $via, $now = 0 ) {
	if ( ! mankai_mail_account_in_use() ) {
		return false;
	}
	$stored = (array) get_option( 'mankai_mail_settings', array() );
	$keep   = array( 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username', 'from_email', 'from_name', 'reply_to', 'smtp_verify_cert' );
	update_option( 'mankai_mail_settings_backup', array_intersect_key( $stored, array_flip( $keep ) ), false );
	update_option(
		'mankai_mail_settings_retired',
		array(
			'at'               => $now ? (int) $now : time(),
			'via'              => sanitize_key( (string) $via ),
			'sends'            => 0,
			'password_removed' => 0,
		),
		false
	);
	return true;
}

/**
 * After "Send a test email": switch the account off when the test went through
 * FluentSMTP and the account is still in use.
 *
 * @param bool                 $sent     What wp_mail() returned.
 * @param array<string,string> $delivery mankai_mail_observer_last_delivery().
 * @param array<string,mixed>  $status   mankai_mail_delivery_status(), read before the send.
 * @return bool Whether the account was switched off now.
 */
function mankai_mail_move_after_test( $sent, array $delivery, array $status ) {
	$through_fluent = 'plugin' === ( $status['mode'] ?? '' )
		&& 'fluent-smtp' === ( $status['plugin']['slug'] ?? '' )
		&& 'plugin' === ( $delivery['transport'] ?? '' )
		&& 'sent' === ( $delivery['status'] ?? '' );
	return $sent && $through_fluent && mankai_mail_retire_account( 'fluent-smtp' );
}

/**
 * Whether the notice is due for the current user: an admin, on a site whose
 * own account sends right now, who hasn't dismissed it.
 *
 * @return bool
 */
function mankai_mail_move_notice_due() {
	if ( ! current_user_can( 'manage_options' ) || ! mankai_mail_account_in_use() ) {
		return false;
	}
	if ( get_user_meta( get_current_user_id(), 'mankai_portal_mail_move_notice_dismissed', true ) ) {
		return false;
	}
	$status = mankai_mail_delivery_status();
	return 'account' === $status['mode'];
}

/**
 * Why the last email through the account failed, when the most recent one did.
 *
 * @return string Error text, or '' when the last one went (or none is logged).
 */
function mankai_mail_move_account_last_error() {
	global $wpdb;
	if ( ! function_exists( 'mankai_mail_log_ready' ) || ! mankai_mail_log_ready() ) {
		return '';
	}
	$table = mankai_mail_log_table();
	$row   = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one row, read once per page.
		$wpdb->prepare( "SELECT status, error FROM {$table} WHERE transport = %s AND status IN ('sent','failed','retrying') ORDER BY id DESC LIMIT 1", 'smtp' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from mankai_mail_log_table().
		ARRAY_A
	);
	if ( ! is_array( $row ) || 'sent' === $row['status'] ) {
		return '';
	}
	return '' !== (string) $row['error'] ? (string) $row['error'] : __( 'the mail server refused it', 'mankai-crm' );
}

/**
 * The notice's HTML for the top of a CRM page.
 *
 * @param string[] $banners HTML of the banners already queued.
 * @return string[]
 */
function mankai_mail_move_notice_banner( $banners ) {
	if ( ! mankai_mail_move_notice_due() ) {
		return $banners;
	}
	$settings = mankai_admin_portal_url( 'settings', array( 'cps_tab' => 'comm-smtp' ) );
	$dismiss  = wp_nonce_url( admin_url( 'admin-post.php?action=mankai_mail_dismiss_move_notice' ), 'mankai_mail_dismiss_move_notice' );
	$error    = mankai_mail_move_account_last_error();

	$html = '<div class="notice notice-warning inline cp-portal-notice cp-hub-inline-notice cp-admin-notice cp-admin-notice--warning cp-mail-move-notice" role="status"><p>';
	if ( '' === $error ) {
		$html .= esc_html__( 'Mankai CRM is moving email sending to FluentSMTP. Your email still works.', 'mankai-crm' ) . ' ';
	} else {
		$html .= esc_html__( 'Mankai CRM is moving email sending to FluentSMTP.', 'mankai-crm' ) . ' ';
		/* translators: %s: the mail server's error. */
		$html .= esc_html( sprintf( __( 'The last email through the CRM’s sending account failed: %s. FluentSMTP fixes this.', 'mankai-crm' ), $error ) ) . ' ';
	}
	$html .= '<a href="' . esc_url( $settings ) . '">' . esc_html__( 'Set it up in Settings > Email delivery.', 'mankai-crm' ) . '</a> ';
	$html .= '<a class="cp-mail-move-notice__dismiss" href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'mankai-crm' ) . '</a>';
	$html .= '</p></div>';

	$banners[] = $html;
	return $banners;
}

/**
 * Dismiss the notice for the current admin, then go back.
 *
 * @return void
 */
function mankai_mail_dismiss_move_notice() {
	check_admin_referer( 'mankai_mail_dismiss_move_notice' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}
	update_user_meta( get_current_user_id(), 'mankai_portal_mail_move_notice_dismissed', time() );
	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : admin_url( 'admin.php?page=mankai' ) );
	exit;
}

if ( function_exists( 'add_action' ) ) {
	add_filter( 'mankai_admin_portal_top_banners', 'mankai_mail_move_notice_banner', 30 );
	add_action( 'admin_post_mankai_mail_dismiss_move_notice', 'mankai_mail_dismiss_move_notice' );
}
