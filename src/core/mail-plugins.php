<?php
/**
 * Mail plugins the CRM hands sending to: whether an active one is actually set
 * up (an installed plugin left on its defaults sends nothing itself), where its
 * settings live, and whether wp_mail() is still WordPress's own.
 *
 * Option names and defaults are each plugin's own (read in their source,
 * plugins.svn.wordpress.org, 2026-10-08).
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether an active mail plugin has been set up to send.
 *
 * @param string $slug Signature key (mankai_mail_third_party_smtp_signatures()).
 * @return bool
 */
function mankai_mail_third_party_smtp_configured( $slug ) {
	$slug = (string) $slug;
	switch ( $slug ) {
		case 'fluent-smtp':
			$settings = get_option( 'fluentmail-settings', array() );
			$ok       = is_array( $settings ) && is_array( $settings['connections'] ?? null ) && array() !== $settings['connections'];
			break;
		case 'wp-mail-smtp':
			$ok = ( defined( 'WPMS_ON' ) && WPMS_ON && defined( 'WPMS_MAILER' ) && 'mail' !== WPMS_MAILER )
				|| mankai_mail_plugin_mailer_set( get_option( 'wp_mail_smtp', array() ) );
			break;
		case 'easy-wp-smtp':
			$ok = mankai_mail_plugin_mailer_set( get_option( 'easy_wp_smtp', array() ) );
			break;
		case 'post-smtp':
			$bound = apply_filters( 'postman_wp_mail_bind_status', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Post SMTP's own filter, applied here to ask it whether it controls wp_mail().
			if ( is_array( $bound ) && array_key_exists( 'bound', $bound ) ) {
				$ok = (bool) $bound['bound'];
				break;
			}
			$options = get_option( 'postman_options', array() );
			$type    = is_array( $options ) ? (string) ( $options['transport_type'] ?? '' ) : '';
			$ok      = '' !== $type && 'default' !== $type;
			break;
		case 'gosmtp':
			// GoSMTP's own "not configured" notice: no first connection, or one on PHP mail.
			$options = get_option( 'gosmtp_options', array() );
			$type    = is_array( $options ) && is_array( $options['mailer'][0] ?? null ) ? (string) ( $options['mailer'][0]['mail_type'] ?? '' ) : '';
			$ok      = '' !== $type && 'mail' !== $type;
			break;
		case 'suremails':
			// With no connection SureMail hands every email to WordPress's own mail.
			$options = get_option( 'suremails_connections', array() );
			$ok      = is_array( $options ) && is_array( $options['connections'] ?? null ) && array() !== $options['connections'];
			break;
		default:
			// A plugin registered through the signatures filter is taken at its word.
			$ok = true;
	}

	/**
	 * Filter whether a detected mail plugin counts as set up to send.
	 *
	 * @param bool   $ok   Whether it is set up.
	 * @param string $slug Signature key.
	 */
	return (bool) apply_filters( 'mankai_mail_third_party_smtp_configured', $ok, $slug );
}

/**
 * WP Mail SMTP / Easy WP SMTP: a mailer other than their default PHP mail is chosen.
 *
 * @param mixed $options The plugin's option.
 * @return bool
 */
function mankai_mail_plugin_mailer_set( $options ) {
	$mailer = is_array( $options ) && is_array( $options['mail'] ?? null ) ? (string) ( $options['mail']['mailer'] ?? '' ) : '';
	return '' !== $mailer && 'mail' !== $mailer;
}

/**
 * Mail plugins that are active but not set up, so they send nothing themselves.
 *
 * @return string[] Signature keys.
 */
function mankai_mail_idle_mail_plugins() {
	$idle = array();
	foreach ( mankai_mail_active_mail_plugins() as $slug ) {
		if ( ! mankai_mail_third_party_smtp_configured( $slug ) ) {
			$idle[] = $slug;
		}
	}
	return $idle;
}

/**
 * Where a mail plugin's own settings are.
 *
 * @param string $slug Signature key.
 * @return string Admin URL.
 */
function mankai_mail_third_party_settings_url( $slug ) {
	$pages = array(
		'fluent-smtp'  => 'options-general.php?page=fluent-mail',
		'wp-mail-smtp' => 'admin.php?page=wp-mail-smtp',
		'easy-wp-smtp' => 'admin.php?page=easy-wp-smtp',
		'post-smtp'    => 'admin.php?page=postman',
		'gosmtp'       => 'admin.php?page=gosmtp',
		'suremails'    => 'admin.php?page=suremail',
	);
	return admin_url( $pages[ (string) $slug ] ?? 'plugins.php' );
}

/**
 * Who defines wp_mail() when it isn't WordPress: a plugin that replaced it.
 *
 * @return string Readable owner, or '' when it is WordPress's own.
 */
function mankai_mail_wp_mail_owner() {
	if ( ! function_exists( 'wp_mail' ) ) {
		return '';
	}
	try {
		$file = (string) ( new ReflectionFunction( 'wp_mail' ) )->getFileName();
	} catch ( ReflectionException $e ) {
		return '';
	}
	return mankai_mail_code_owner_label( $file, true );
}

/**
 * A readable name for the code in a file: the plugin or theme folder, else the file.
 *
 * @param string $file       Absolute path.
 * @param bool   $skip_core  Return '' for WordPress itself.
 * @return string '' for Mankai's own code.
 */
function mankai_mail_code_owner_label( $file, $skip_core = false ) {
	$owner = mankai_mail_observer_path_owner( (string) $file );
	if ( 'mankai' === $owner['type'] || ( $skip_core && 'core' === $owner['type'] ) ) {
		return '';
	}
	if ( 'core' === $owner['type'] ) {
		return 'WordPress';
	}
	if ( '' !== $owner['slug'] ) {
		/* translators: %s: theme folder name. */
		return 'theme' === $owner['type'] ? sprintf( __( 'theme %s', 'mankai-crm' ), $owner['slug'] ) : $owner['slug'];
	}
	return basename( str_replace( '\\', '/', (string) $file ) );
}

/**
 * Who registered the callbacks on a hook, outside Mankai.
 *
 * @param string   $hook  Hook name.
 * @param callable $after Only callbacks that run after this one ('' = all).
 * @param callable $until Stop at this one ('' = run to the end).
 * @return string[] Readable owners, at most five.
 */
function mankai_mail_hook_owners( $hook, $after = '', $until = '' ) {
	global $wp_filter;
	$entry     = $wp_filter[ $hook ] ?? null;
	$callbacks = is_object( $entry ) && isset( $entry->callbacks ) ? $entry->callbacks : ( is_array( $entry ) ? $entry : array() );
	ksort( $callbacks );
	$open = '' === $after;
	$out  = array();
	foreach ( $callbacks as $list ) {
		foreach ( (array) $list as $cb ) {
			$fn = $cb['function'] ?? null;
			if ( '' !== $until && $fn === $until ) {
				break 2;
			}
			if ( ! $open ) {
				$open = $fn === $after;
				continue;
			}
			$label = mankai_mail_callback_owner( $fn );
			if ( '' !== $label && ! in_array( $label, $out, true ) ) {
				$out[] = $label;
			}
		}
	}
	return array_slice( $out, 0, 5 );
}

/**
 * The plugin, theme or file a callback lives in.
 *
 * @param mixed $callback Callback.
 * @return string '' for Mankai's own, a WordPress helper such as __return_false
 *                (whoever added it can't be told), or an unreadable callback.
 */
function mankai_mail_callback_owner( $callback ) {
	try {
		if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
			$callback = explode( '::', $callback, 2 );
		}
		if ( is_array( $callback ) && 2 === count( $callback ) ) {
			$ref = new ReflectionMethod( $callback[0], (string) $callback[1] );
		} elseif ( is_object( $callback ) && ! ( $callback instanceof Closure ) ) {
			$ref = new ReflectionMethod( $callback, '__invoke' );
		} else {
			$ref = new ReflectionFunction( $callback );
		}
		$file = (string) $ref->getFileName();
	} catch ( \Throwable $e ) {
		return '';
	}
	return '' === $file ? '' : mankai_mail_code_owner_label( $file, true );
}
