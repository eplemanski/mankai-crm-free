<?php
/**
 * Records every email the site sends in the delivery log, whoever sends it.
 *
 * The log used to hold only what went through mankai_mail(), plus WordPress account
 * emails that carried an X-Mankai-Event header, which they only do while their
 * Mankai template is switched on. A password reset sent with WordPress's own
 * wording, a form plugin's notification and any other wp_mail() never showed up.
 *
 * Now every wp_mail() is watched through WordPress's own hooks:
 *  - `wp_mail` (last): who it is to, the subject, the kind (a Mankai event key, a
 *    WordPress account email, or the plugin or theme that called wp_mail()), and
 *    what caused it (a scheduled job, a signed-in user, a visitor);
 *  - `pre_wp_mail` (last): another plugin took the message over;
 *  - `phpmailer_init` (last): how it will really go out and the real From;
 *  - `wp_mail_succeeded` / `wp_mail_failed`: the result, with WordPress's error.
 * One row per message. A mail plugin that never reports back (some API plugins
 * replace wp_mail() entirely) gets its row at shutdown as "handed off".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Send through wp_mail() with Mankai's own context attached, so the observer
 * logs the event key and record instead of guessing them.
 *
 * @param string              $to          Recipient.
 * @param string              $subject     Subject.
 * @param string              $message     Body.
 * @param string[]            $headers     Header lines.
 * @param string[]            $attachments Attachment paths.
 * @param array<string,mixed> $context     event_key, context_type, context_id, conversation_id,
 *                                         attempts, log_id (a retry updates that row instead).
 * @return bool What wp_mail() returned.
 */
function mankai_mail_observed_send( $to, $subject, $message, array $headers, array $attachments, array $context ) {
	$GLOBALS['mankai_mail_context']     = $context;
	$GLOBALS['mankai_mail_observer_id'] = 0;
	$GLOBALS['mankai_mail_last_error']  = '';
	unset( $GLOBALS['mankai_mail_observer_last'] );
	$depth = count( (array) ( $GLOBALS['mankai_mail_observer_stack'] ?? array() ) );

	try {
		$sent = (bool) wp_mail( $to, $subject, $message, $headers, $attachments );
	} catch ( \Throwable $e ) {
		unset( $GLOBALS['mankai_mail_context'] );
		mankai_mail_observer_close_open( $depth, false, $e->getMessage() );
		throw $e;
	}

	if ( ! isset( $GLOBALS['mankai_mail_context'] ) ) {
		// A plugin that replaced wp_mail() and never reported: what it returned is all there is.
		mankai_mail_observer_close_open( $depth, $sent, mankai_mail_last_wp_mail_error() );
		mankai_mail_observer_match_result( $sent );
	} else {
		// wp_mail() was replaced by code that skips the `wp_mail` filter: log it here.
		unset( $GLOBALS['mankai_mail_context'] );
		$plugin                               = mankai_mail_sending_plugin();
		$row                                  = array_merge(
			$context,
			array(
				'to'               => $to,
				'subject'          => $subject,
				'status'           => $sent ? 'sent' : 'failed',
				'transport'        => $plugin ? 'plugin' : 'wp_mail',
				'transport_detail' => $plugin ? $plugin['label'] : '',
				'error'            => $sent ? '' : mankai_mail_last_wp_mail_error(),
			),
			mankai_mail_observer_trigger()
		);
		$GLOBALS['mankai_mail_observer_last'] = $row;
		if ( empty( $context['log_id'] ) ) {
			$GLOBALS['mankai_mail_observer_id'] = mankai_mail_log_insert( $row );
		}
	}
	return $sent;
}

/**
 * Close the captures a send opened that nothing closed: handed to a plugin if
 * wp_mail() said yes, failed if it said no.
 *
 * @param int    $depth Stack depth before the send.
 * @param bool   $sent  What wp_mail() returned.
 * @param string $error Why it failed, if known.
 * @return void
 */
function mankai_mail_observer_close_open( $depth, $sent, $error ) {
	$open   = count( (array) ( $GLOBALS['mankai_mail_observer_stack'] ?? array() ) ) - $depth;
	$status = $sent ? 'handed_off' : 'failed';
	$error  = (string) $error;
	if ( ! $sent && '' === $error ) {
		$error = __( 'The email was not sent, and no reason was given.', 'mankai-crm' );
	}
	for ( $i = 0; $i < $open; $i++ ) {
		mankai_mail_observer_finish( $status, $sent ? '' : $error );
	}
}

/**
 * Mark the row failed when wp_mail() said no although its hooks said sent (core
 * reports success whatever PHPMailer's send() returned).
 *
 * @param bool $sent What wp_mail() returned.
 * @return void
 */
function mankai_mail_observer_match_result( $sent ) {
	$last = $GLOBALS['mankai_mail_observer_last'] ?? null;
	if ( $sent || ! is_array( $last ) || 'sent' !== ( $last['status'] ?? '' ) ) {
		return;
	}
	$error = mankai_mail_last_wp_mail_error();
	$fix   = array(
		'status' => 'failed',
		'error'  => '' !== $error ? $error : __( 'The email was not sent, and no reason was given.', 'mankai-crm' ),
	);

	$GLOBALS['mankai_mail_observer_last'] = array_merge( $last, $fix );
	$id                                   = mankai_mail_observer_last_log_id();
	if ( $id > 0 ) {
		mankai_mail_log_update( $id, $fix );
	}
}

/**
 * The row the last mankai_mail_observed_send() wrote, or 0.
 *
 * @return int
 */
function mankai_mail_observer_last_log_id() {
	return absint( $GLOBALS['mankai_mail_observer_id'] ?? 0 );
}

/**
 * How the last observed message went out: transport, transport_detail, from_address, error.
 *
 * @return array<string,string>
 */
function mankai_mail_observer_last_delivery() {
	$last = $GLOBALS['mankai_mail_observer_last'] ?? array();
	$out  = array();
	foreach ( array( 'status', 'transport', 'transport_detail', 'from_address', 'error' ) as $key ) {
		$out[ $key ] = is_array( $last ) ? (string) ( $last[ $key ] ?? '' ) : '';
	}
	return $out;
}

/**
 * `wp_mail` filter, last: open a capture for this message.
 *
 * @param array<string,mixed> $atts to, subject, message, headers, attachments.
 * @return array<string,mixed> Unchanged.
 */
function mankai_mail_observer_capture( $atts ) {
	if ( ! is_array( $atts ) ) {
		return $atts;
	}
	$context = isset( $GLOBALS['mankai_mail_context'] ) && is_array( $GLOBALS['mankai_mail_context'] ) ? $GLOBALS['mankai_mail_context'] : null;
	unset( $GLOBALS['mankai_mail_context'] );
	// Reset per message: mankai_mail_configure_phpmailer() flips it to 'smtp' when it takes this one.
	$GLOBALS['mankai_mail_transport_used'] = 'wp_mail';

	$to      = mankai_mail_observer_recipients( $atts['to'] ?? '' );
	$headers = $atts['headers'] ?? array();
	$capture = array_merge(
		array(
			'to'         => (string) ( $to[0] ?? '' ),
			'recipients' => max( 1, count( $to ) ),
			// Another plugin's subject may carry a sign-in code: long digit runs are not kept.
			'subject'    => null === $context
				? (string) preg_replace( '/\d{6,}/', '••••••', mankai_mail_plain_text( (string) ( $atts['subject'] ?? '' ) ) )
				: mankai_mail_plain_text( (string) ( $atts['subject'] ?? '' ) ),
			'from_hdr'   => mankai_mail_observer_header_value( $headers, 'from' ),
			'context'    => $context,
		),
		mankai_mail_observer_kind( $context, mankai_mail_observer_header_value( $headers, 'x-mankai-event' ) ),
		mankai_mail_observer_trigger()
	);

	$GLOBALS['mankai_mail_observer_stack'][] = $capture;
	return $atts;
}

/**
 * `pre_wp_mail`, last: a plugin answered for wp_mail(), so it never reaches PHPMailer here.
 *
 * @param null|bool           $result Null to let wp_mail() carry on.
 * @param array<string,mixed> $atts   The message.
 * @return null|bool Unchanged.
 */
function mankai_mail_observer_pre( $result, $atts = array() ) {
	if ( null === $result || empty( $GLOBALS['mankai_mail_observer_stack'] ) ) {
		return $result;
	}
	/**
	 * Whether an email something answered for belongs in the delivery log.
	 *
	 * Yes by default. Mankai's own guard against mail to an erased client's placeholder address answers
	 * "done" for a message that was never going to be sent, and it is not an email, so it leaves no row.
	 *
	 * @param bool                $log  Whether to log it.
	 * @param array<string,mixed> $atts to, subject, message, headers, attachments.
	 */
	if ( ! apply_filters( 'mankai_mail_observer_log_short_circuit', true, $atts ) ) {
		array_pop( $GLOBALS['mankai_mail_observer_stack'] );
		return $result;
	}
	$top = count( $GLOBALS['mankai_mail_observer_stack'] ) - 1;
	$GLOBALS['mankai_mail_observer_stack'][ $top ]['short'] = true;
	mankai_mail_observer_finish( $result ? 'sent' : 'failed', $result ? '' : __( 'Another plugin stopped this email before it was sent.', 'mankai-crm' ) );
	return $result;
}

/**
 * `phpmailer_init`, last: how the message will really leave, and its real From.
 *
 * @param object $phpmailer PHPMailer.
 * @return void
 */
function mankai_mail_observer_phpmailer( $phpmailer ) {
	if ( ! is_object( $phpmailer ) || empty( $GLOBALS['mankai_mail_observer_stack'] ) ) {
		return;
	}
	$vars = get_object_vars( $phpmailer );
	$top  = count( $GLOBALS['mankai_mail_observer_stack'] ) - 1;

	$GLOBALS['mankai_mail_observer_stack'][ $top ]['mailer'] = array(
		'mailer'    => strtolower( (string) ( $vars['Mailer'] ?? '' ) ),
		'host'      => (string) ( $vars['Host'] ?? '' ),
		'port'      => absint( $vars['Port'] ?? 0 ),
		'from'      => (string) ( $vars['From'] ?? '' ),
		'from_name' => (string) ( $vars['FromName'] ?? '' ),
		'ours'      => 'smtp' === ( $GLOBALS['mankai_mail_transport_used'] ?? '' ),
	);
}

/**
 * `wp_mail_succeeded`.
 *
 * @param array<string,mixed> $mail_data The message.
 * @return void
 */
function mankai_mail_observer_succeeded( $mail_data = array() ) {
	unset( $mail_data );
	mankai_mail_observer_finish( 'sent', '' );
}

/**
 * `wp_mail_failed`.
 *
 * @param WP_Error|mixed $error WordPress's error, carrying PHPMailer's message.
 * @return void
 */
function mankai_mail_observer_failed( $error ) {
	$message = is_object( $error ) && method_exists( $error, 'get_error_message' ) ? (string) $error->get_error_message() : '';
	mankai_mail_observer_finish( 'failed', '' !== $message ? $message : __( 'WordPress could not send this email.', 'mankai-crm' ) );
}

/**
 * Close the newest open capture and write its row (a retry updates its own row later).
 *
 * @param string $status sent | failed | handed_off.
 * @param string $error  Why it failed.
 * @return void
 */
function mankai_mail_observer_finish( $status, $error ) {
	if ( empty( $GLOBALS['mankai_mail_observer_stack'] ) ) {
		return;
	}
	$capture = array_pop( $GLOBALS['mankai_mail_observer_stack'] );
	$context = is_array( $capture['context'] ?? null ) ? $capture['context'] : array();
	$mailer  = is_array( $capture['mailer'] ?? null ) ? $capture['mailer'] : array();

	list( $transport, $detail ) = mankai_mail_observer_transport( $capture );
	if ( 'plugin' === $transport && '' !== (string) ( $mailer['from'] ?? '' ) && 0 === strpos( $detail, mankai_mail_third_party_label( 'fluent-smtp' ) ) ) {
		list( $mailer['from'], $mailer['from_name'] ) = mankai_mail_fluent_effective_from( $mailer['from'], $mailer['from_name'] );
	}
	$from = '' !== (string) ( $mailer['from'] ?? '' )
		? trim( ( '' !== $mailer['from_name'] ? $mailer['from_name'] . ' ' : '' ) . '<' . $mailer['from'] . '>' )
		: (string) $capture['from_hdr'];

	$row = array(
		'to'               => $capture['to'],
		'recipients'       => $capture['recipients'],
		'subject'          => $capture['subject'],
		'event_key'        => $capture['event_key'],
		'caller'           => $capture['caller'],
		'trigger_type'     => $capture['trigger_type'],
		'user_id'          => $capture['user_id'],
		'context_type'     => (string) ( $context['context_type'] ?? '' ),
		'context_id'       => absint( $context['context_id'] ?? 0 ),
		'conversation_id'  => absint( $context['conversation_id'] ?? 0 ),
		'attempts'         => max( 1, absint( $context['attempts'] ?? 1 ) ),
		'status'           => $status,
		'transport'        => $transport,
		'transport_detail' => $detail,
		'from_address'     => $from,
		'error'            => $error,
	);

	$GLOBALS['mankai_mail_observer_last'] = $row;
	/**
	 * A send finished, however it went (mail-move.php counts FluentSMTP's).
	 *
	 * @param array<string,mixed> $row The delivery log row.
	 */
	do_action( 'mankai_mail_observed', $row );
	if ( null !== $capture['context'] ) {
		$GLOBALS['mankai_mail_observer_id'] = 0;
	}
	if ( ! empty( $context['log_id'] ) ) {
		return;
	}
	$id = mankai_mail_log_insert( $row );
	if ( null !== $capture['context'] ) {
		$GLOBALS['mankai_mail_observer_id'] = $id;
	}
}

/**
 * `shutdown`: a message a plugin took and never reported on still gets its row.
 *
 * @return void
 */
function mankai_mail_observer_flush() {
	while ( ! empty( $GLOBALS['mankai_mail_observer_stack'] ) ) {
		mankai_mail_observer_finish( 'handed_off', '' );
	}
}

/**
 * Addresses in a wp_mail() `to`.
 *
 * @param string|string[] $to Comma-separated or a list, "Name <a@b>" allowed.
 * @return string[]
 */
function mankai_mail_observer_recipients( $to ) {
	$list = is_array( $to ) ? $to : explode( ',', (string) $to );
	$out  = array();
	foreach ( $list as $one ) {
		$one = trim( (string) $one );
		if ( preg_match( '/<([^>]+)>/', $one, $m ) ) {
			$one = trim( $m[1] );
		}
		if ( '' !== $one ) {
			$out[] = $one;
		}
	}
	return $out;
}

/**
 * One header's value from wp_mail() headers (a string of lines, a list of lines, or name => value).
 *
 * @param string|array<int|string,string> $headers Headers.
 * @param string                          $name    Lowercase header name.
 * @return string
 */
function mankai_mail_observer_header_value( $headers, $name ) {
	$lines = is_array( $headers ) ? $headers : preg_split( "/\r\n|\n|\r/", (string) $headers );
	foreach ( (array) $lines as $key => $line ) {
		$value = is_array( $line ) ? implode( ', ', array_map( 'strval', $line ) ) : (string) $line;
		$line  = is_string( $key ) ? $key . ': ' . $value : $value;
		if ( 0 === stripos( ltrim( $line ), $name . ':' ) ) {
			return trim( substr( ltrim( $line ), strlen( $name ) + 1 ) );
		}
	}
	return '';
}

/**
 * What kind of email this is, and what sent it.
 *
 * Mankai's own context wins, then an X-Mankai-Event header, then the code that
 * called wp_mail(): a known WordPress account function, Mankai, or the plugin or
 * theme the call came from.
 *
 * @param array<string,mixed>|null $context mankai_mail() context.
 * @param string                   $header  X-Mankai-Event value.
 * @return array{event_key:string,caller:string}
 */
function mankai_mail_observer_kind( $context, $header ) {
	$found = mankai_mail_observer_caller();
	if ( is_array( $context ) && '' !== (string) ( $context['event_key'] ?? '' ) ) {
		return array(
			'event_key' => (string) $context['event_key'],
			'caller'    => $found['caller'],
		);
	}
	if ( '' !== $header ) {
		return array(
			'event_key' => sanitize_key( $header ),
			'caller'    => $found['caller'],
		);
	}
	return $found;
}

/**
 * The code that called wp_mail() (or mankai_mail()), from the call stack.
 *
 * @return array{event_key:string,caller:string}
 */
function mankai_mail_observer_caller() {
	$frames = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 40 ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- names the code that sent the email, for the delivery log.
	$at     = null;
	foreach ( $frames as $i => $frame ) {
		$fn = (string) ( $frame['function'] ?? '' );
		if ( empty( $frame['class'] ) && in_array( $fn, array( 'wp_mail', 'mankai_mail' ), true ) ) {
			$at = $i;
			if ( 'mankai_mail' === $fn ) {
				break;
			}
		}
	}
	if ( null === $at ) {
		return array(
			'event_key' => 'other',
			'caller'    => '',
		);
	}

	$core  = mankai_mail_observer_core_kinds();
	$count = count( $frames );
	for ( $j = $at + 1; $j < $count; $j++ ) {
		$name = ( isset( $frames[ $j ]['class'] ) ? $frames[ $j ]['class'] . '::' : '' ) . (string) ( $frames[ $j ]['function'] ?? '' );
		if ( isset( $core[ $name ] ) ) {
			return array(
				'event_key' => $core[ $name ],
				'caller'    => $name,
			);
		}
	}

	$caller = isset( $frames[ $at + 1 ] ) ? ( isset( $frames[ $at + 1 ]['class'] ) ? $frames[ $at + 1 ]['class'] . '::' : '' ) . (string) ( $frames[ $at + 1 ]['function'] ?? '' ) : '';
	$owner  = mankai_mail_observer_path_owner( (string) ( $frames[ $at ]['file'] ?? '' ) );
	$keys   = array(
		'mankai' => 'mankai_direct',
		'core'   => 'wp_core_other',
		'plugin' => 'plugin_' . $owner['slug'],
		'theme'  => 'theme_' . $owner['slug'],
	);
	return array(
		'event_key' => $keys[ $owner['type'] ] ?? 'other',
		'caller'    => trim( ( 'plugin' === $owner['type'] || 'theme' === $owner['type'] ? $owner['slug'] . ': ' : '' ) . $caller ),
	);
}

/**
 * WordPress functions that send an account or site email, => the kind logged.
 *
 * @return array<string,string>
 */
function mankai_mail_observer_core_kinds() {
	return array(
		'retrieve_password'                             => 'wp_retrieve_password',
		'wp_new_user_notification'                      => 'wp_new_user_notification',
		'wp_password_change_notification'               => 'wp_core_password_change_admin',
		'wp_update_user'                                => 'wp_core_account_change',
		'send_confirmation_on_profile_email'            => 'wp_core_email_change_confirm',
		'wp_send_user_request'                          => 'wp_core_privacy',
		'_wp_privacy_send_request_confirmation_notification' => 'wp_core_privacy',
		'_wp_privacy_send_erasure_fulfillment_notification' => 'wp_core_privacy',
		'wp_privacy_send_personal_data_export_email'    => 'wp_core_privacy',
		'wp_notify_postauthor'                          => 'wp_core_comment',
		'wp_notify_moderator'                           => 'wp_core_comment',
		'WP_Automatic_Updater::send_email'              => 'wp_core_updates',
		'WP_Automatic_Updater::send_debug_email'        => 'wp_core_updates',
		'WP_Automatic_Updater::send_plugin_theme_email' => 'wp_core_updates',
		'wp_site_admin_email_change_notification'       => 'wp_core_admin_email',
		'update_option_new_admin_email'                 => 'wp_core_admin_email',
		'WP_Recovery_Mode_Email_Service::send_recovery_mode_email' => 'wp_core_recovery',
	);
}

/**
 * Who a PHP file belongs to: Mankai, WordPress itself, a plugin or must-use plugin, or a theme.
 *
 * @param string $file Absolute path.
 * @return array{type:string,slug:string}
 */
function mankai_mail_observer_path_owner( $file ) {
	$file = str_replace( '\\', '/', (string) $file );
	$norm = static function ( $dir ) {
		return rtrim( str_replace( '\\', '/', (string) $dir ), '/' ) . '/';
	};
	$out  = array(
		'type' => 'other',
		'slug' => '',
	);
	if ( '' === $file ) {
		return $out;
	}
	if ( 0 === strpos( $file, $norm( defined( 'MANKAI_PORTAL_DIR' ) ? MANKAI_PORTAL_DIR : dirname( __DIR__, 2 ) ) ) ) {
		return array(
			'type' => 'mankai',
			'slug' => 'mankai-crm',
		);
	}
	$roots = array(
		'plugin' => mankai_mail_observer_plugin_dirs(),
		'theme'  => array( function_exists( 'get_theme_root' ) ? get_theme_root() : '' ),
	);
	foreach ( $roots as $type => $dirs ) {
		foreach ( $dirs as $dir ) {
			if ( '' !== $dir && 0 === strpos( $file, $norm( $dir ) ) ) {
				$rest = explode( '/', substr( $file, strlen( $norm( $dir ) ) ) );
				return array(
					'type' => $type,
					'slug' => sanitize_key( preg_replace( '/\.php$/', '', (string) $rest[0] ) ),
				);
			}
		}
	}
	$includes = mankai_mail_observer_core_dir();
	if ( '' !== $includes && ( 0 === strpos( $file, $norm( $includes ) ) || 0 === strpos( $file, $norm( dirname( $includes ) ) . 'wp-admin/' ) ) ) {
		$out['type'] = 'core';
	}
	return $out;
}

/**
 * The folders plugins are in, from where WordPress says they are: the one this plugin is in (plugin_dir_path()) and
 * the must-use plugins' folder (wp_get_mu_plugins()).
 *
 * @return string[] Absolute folders.
 */
function mankai_mail_observer_plugin_dirs() {
	$dirs = array();
	if ( defined( 'MANKAI_PORTAL_FILE' ) && function_exists( 'plugin_dir_path' ) ) {
		$dirs[] = dirname( plugin_dir_path( MANKAI_PORTAL_FILE ) );
	}
	foreach ( function_exists( 'wp_get_mu_plugins' ) ? (array) wp_get_mu_plugins() : array() as $mu ) {
		$dirs[] = dirname( (string) $mu );
	}
	return array_values( array_unique( $dirs ) );
}

/**
 * WordPress's own wp-includes folder: where its options API was loaded from (wp-admin sits beside it).
 *
 * @return string Absolute folder, '' before WordPress loads.
 */
function mankai_mail_observer_core_dir() {
	return function_exists( 'wp_load_alloptions' ) ? dirname( (string) ( new ReflectionFunction( 'wp_load_alloptions' ) )->getFileName() ) : '';
}

/**
 * What caused the send: a scheduled job, WP-CLI, a signed-in user, or a visitor.
 *
 * @return array{trigger_type:string,user_id:int}
 */
function mankai_mail_observer_trigger() {
	$user = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
		$type = 'scheduled';
	} elseif ( defined( 'WP_CLI' ) && WP_CLI ) {
		$type = 'cli';
	} else {
		$type = $user > 0 ? 'user' : 'visitor';
	}
	return array(
		'trigger_type' => $type,
		'user_id'      => $user,
	);
}

/**
 * How a captured message went out: the stored transport and a readable line.
 *
 * @param array<string,mixed> $capture An observer capture.
 * @return array{0:string,1:string}
 */
function mankai_mail_observer_transport( array $capture ) {
	$plugin = mankai_mail_sending_plugin();
	$label  = $plugin ? $plugin['label'] : '';
	if ( ! empty( $capture['short'] ) ) {
		return array( 'plugin', '' !== $label ? $label : __( 'Another plugin', 'mankai-crm' ) );
	}
	$m = is_array( $capture['mailer'] ?? null ) ? $capture['mailer'] : null;
	if ( $plugin ) {
		$provider = mankai_mail_plugin_provider( $plugin['slug'], (string) ( $m['from'] ?? '' ) );
		if ( '' !== $provider ) {
			return array( 'plugin', $label . ' (' . $provider . ')' );
		}
	}
	if ( null === $m ) {
		return $plugin ? array( 'plugin', $label ) : array( 'wp_mail', '' );
	}
	$where = $m['host'] . ( $m['port'] ? ':' . $m['port'] : '' );
	if ( 'smtp' === $m['mailer'] ) {
		if ( $m['ours'] ) {
			/* translators: %s: SMTP server and port. */
			return array( 'smtp', sprintf( __( 'Email delivery account (%s)', 'mankai-crm' ), $where ) );
		}
		/* translators: %s: SMTP server and port. */
		return $plugin ? array( 'plugin', $label . ' (' . $where . ')' ) : array( 'other_smtp', sprintf( __( 'SMTP server %s, set by other code', 'mankai-crm' ), $where ) );
	}
	if ( 'mail' === $m['mailer'] ) {
		return array( 'php_mail', __( 'Host mail (PHP mail)', 'mankai-crm' ) );
	}
	if ( in_array( $m['mailer'], array( 'sendmail', 'qmail' ), true ) ) {
		return array( 'sendmail', __( 'Host mail (sendmail)', 'mankai-crm' ) );
	}
	return array( 'plugin', trim( ( '' !== $label ? $label : __( 'Another plugin', 'mankai-crm' ) ) . ' (' . $m['mailer'] . ')' ) );
}

/**
 * The mail plugin that owns sending on this site, if one is active and set up.
 *
 * @return array{slug:string,label:string}|null
 */
function mankai_mail_sending_plugin() {
	$slug = function_exists( 'mankai_mail_detect_third_party_smtp' ) ? mankai_mail_detect_third_party_smtp() : '';
	if ( '' === $slug ) {
		return null;
	}
	return array(
		'slug'  => $slug,
		'label' => mankai_mail_third_party_label( $slug ),
	);
}

/**
 * A mail plugin's name.
 *
 * @param string $slug Signature key (mankai_mail_third_party_smtp_signatures()).
 * @return string
 */
function mankai_mail_third_party_label( $slug ) {
	$labels = array(
		'wp-mail-smtp' => 'WP Mail SMTP',
		'post-smtp'    => 'Post SMTP',
		'fluent-smtp'  => 'FluentSMTP',
		'easy-wp-smtp' => 'Easy WP SMTP',
		'gosmtp'       => 'GoSMTP',
		'suremails'    => 'SureMail',
	);
	$slug   = (string) $slug;
	return $labels[ $slug ] ?? ucwords( str_replace( array( '-', '_' ), ' ', $slug ) );
}

/**
 * The connection a mail plugin carries a message through, from its own settings
 * (GoSMTP and SureMail send in their own code, so PHPMailer doesn't show it).
 *
 * @param string $slug Signature key.
 * @param string $from From address.
 * @return string Provider key (smtp, sendgrid, ses...), or ''.
 */
function mankai_mail_plugin_provider( $slug, $from ) {
	if ( 'fluent-smtp' === $slug ) {
		return mankai_mail_fluent_provider( $from );
	}
	if ( 'gosmtp' === $slug ) {
		$options = get_option( 'gosmtp_options', array() );
		$mailer  = isset( $GLOBALS['gosmtp']->_mailer ) ? $GLOBALS['gosmtp']->_mailer : ( $options['mailer'][0]['mail_type'] ?? '' );
		return sanitize_key( is_string( $mailer ) ? $mailer : '' );
	}
	if ( 'suremails' === $slug ) {
		$options = get_option( 'suremails_connections', array() );
		$type    = is_array( $options ) ? ( $options['default_connection']['type'] ?? '' ) : '';
		return sanitize_key( is_string( $type ) ? $type : '' );
	}
	return '';
}

/**
 * The FluentSMTP connection that carries mail from this address (its own lookup:
 * the connection mapped to the From, else the default one).
 *
 * @param string $from From address.
 * @return string Provider key (ses, smtp, gmail...), or ''.
 */
function mankai_mail_fluent_provider( $from ) {
	$settings    = get_option( 'fluentmail-settings', array() );
	$connections = is_array( $settings ) && is_array( $settings['connections'] ?? null ) ? $settings['connections'] : array();
	$id          = (string) ( $settings['mappings'][ (string) $from ] ?? $settings['misc']['default_connection'] ?? '' );
	if ( '' === $id || ! isset( $connections[ $id ] ) ) {
		return '';
	}
	return sanitize_key( (string) ( $connections[ $id ]['provider_settings']['provider'] ?? '' ) );
}

/**
 * The From FluentSMTP really sends with. The connection is the one mapped to the
 * CRM's From address, else the default one. Its address wins (Force From Email,
 * on by default), except on an SMTP connection that is mapped or has it off. The
 * CRM's name stays unless Force Sender Name is on or the name is WordPress's own.
 *
 * @param string $email From address the CRM set.
 * @param string $name  From name the CRM set.
 * @return array{0:string,1:string}
 */
function mankai_mail_fluent_effective_from( $email, $name ) {
	$settings    = get_option( 'fluentmail-settings', array() );
	$connections = is_array( $settings ) && is_array( $settings['connections'] ?? null ) ? $settings['connections'] : array();
	$mapped      = isset( $settings['mappings'][ (string) $email ] );
	$id          = (string) ( $mapped ? $settings['mappings'][ (string) $email ] : ( $settings['misc']['default_connection'] ?? '' ) );
	$conn        = is_array( $connections[ $id ]['provider_settings'] ?? null ) ? $connections[ $id ]['provider_settings'] : array();
	$sender      = (string) ( $conn['sender_email'] ?? '' );
	$keep_email  = 'smtp' === ( $conn['provider'] ?? '' ) && ( $mapped || 'no' === ( $conn['force_from_email'] ?? 'yes' ) );
	if ( '' !== (string) ( $conn['sender_name'] ?? '' ) && ( 'yes' === ( $conn['force_from_name'] ?? 'no' ) || 'WordPress' === $name ) ) {
		$name = (string) $conn['sender_name'];
	}
	return array( $keep_email || '' === $sender ? (string) $email : $sender, (string) $name );
}

if ( function_exists( 'add_filter' ) ) {
	add_filter( 'wp_mail', 'mankai_mail_observer_capture', PHP_INT_MAX );
	add_filter( 'pre_wp_mail', 'mankai_mail_observer_pre', PHP_INT_MAX, 2 );
	add_action( 'phpmailer_init', 'mankai_mail_observer_phpmailer', PHP_INT_MAX );
	add_action( 'wp_mail_succeeded', 'mankai_mail_observer_succeeded', PHP_INT_MAX );
	add_action( 'wp_mail_failed', 'mankai_mail_observer_failed', PHP_INT_MAX );
	add_action( 'shutdown', 'mankai_mail_observer_flush' );
}
