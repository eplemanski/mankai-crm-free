<?php
/**
 * Language: which words the plugin's text domain speaks right now.
 *
 * WordPress has one locale for a request. The plugin has two audiences with a language each (choice.php): the studio's
 * staff and its clients. This file keeps the `mankai-crm` text domain in the language of the audience in force and
 * leaves every other text domain, and WordPress's own locale, alone:
 *
 * - A request is staff (a wp-admin screen) or client (a page on the website). An AJAX or REST call is the audience of the
 *   page it came from. The `mankai_i18n_request_audience` filter can change that.
 * - Code that writes for the other audience (a client email sent while staff is working, a PDF a client will open,
 *   a studio notice written during a client's booking) runs inside mankai_i18n_with(), which also switches
 *   WordPress's own locale for a client, so month names follow where WordPress has that language installed.
 * - The domain is loaded by `load_textdomain()` from mankai_i18n_files_for(), whatever locale WordPress itself is in,
 *   and loaded again whenever the audience or WordPress's locale changes. Each file is read once per request
 *   (mankai_i18n_hold_file()): switching to the other audience and back reuses what was read.
 * - A lead or a contact with no WordPress user is written to inside mankai_i18n_with_locale(): a client scope in the
 *   locale saved with them.
 * - An add-on's text domain registered with mankai_i18n_register_domain() is loaded, unloaded and loaded again with
 *   `mankai-crm`, in the same language. With none registered, nothing more is done or read.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The state of the domain for this request.
 *
 * @return array<string,mixed> By reference: stack (audiences of the scopes open now), clients (the client each is written for, 0 for none), locales (the locale each was opened with, '' for none), switched (whether each switched WordPress's locale), loaded (what is loaded in `mankai-crm`), domains (what is loaded in each add-on domain), loading, request (the request's own audience).
 */
function &mankai_i18n_state() {
	static $state = array(
		'stack'    => array(),
		'clients'  => array(),
		'locales'  => array(),
		'switched' => array(),
		'loaded'   => null,
		'domains'  => array(),
		'loading'  => false,
		'request'  => null,
	);
	return $state;
}

/**
 * Whether this request is the studio's staff working or a client (or visitor) reading.
 *
 * @return string 'staff' or 'client'.
 */
function mankai_i18n_detect_audience() {
	if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return 'staff';
	}
	$entry = wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( isset( $GLOBALS['pagenow'] ) && 'admin-post.php' === $GLOBALS['pagenow'] );
	if ( $entry && function_exists( 'wp_get_referer' ) && function_exists( 'is_user_logged_in' ) ) {
		// admin-ajax.php, admin-post.php and the REST API answer both audiences: the page the call came from says which.
		// (Before WordPress has loaded these functions, the answer is the screen's own, and init asks again.)
		$referer = (string) wp_get_referer();
		if ( '' !== $referer ) {
			return 0 === strpos( $referer, admin_url() ) ? 'staff' : 'client';
		}
		return is_user_logged_in() ? 'staff' : 'client';
	}
	return is_admin() ? 'staff' : 'client';
}

/**
 * The audience of this request, worked out once.
 *
 * @return string 'staff' or 'client'.
 */
function mankai_i18n_request_audience() {
	$state = &mankai_i18n_state();
	if ( null === $state['request'] ) {
		/**
		 * Filters who this request is for.
		 *
		 * @param string $audience 'staff' or 'client'.
		 */
		$audience = (string) apply_filters( 'mankai_i18n_request_audience', mankai_i18n_detect_audience() );
		if ( did_action( 'init' ) ) {
			$state['request'] = 'client' === $audience ? 'client' : 'staff';
		}
		return 'client' === $audience ? 'client' : 'staff';
	}
	return $state['request'];
}

/**
 * The audience the plugin's words are written for now: the innermost open scope, else the request's own.
 *
 * @return string 'staff' or 'client'.
 */
function mankai_i18n_audience() {
	$state = &mankai_i18n_state();
	return $state['stack'] ? (string) end( $state['stack'] ) : mankai_i18n_request_audience();
}

/**
 * The client the plugin's words are written for now: the one the innermost open scope was opened for, else (outside any
 * scope) the client who is logged in on a request that is a client's own. 0 when there is none: the studio's choice then applies.
 *
 * @return int A WordPress user ID, or 0.
 */
function mankai_i18n_client_in_force() {
	$state = &mankai_i18n_state();
	if ( $state['stack'] ) {
		return 'client' === end( $state['stack'] ) ? (int) end( $state['clients'] ) : 0;
	}
	if ( 'client' !== mankai_i18n_request_audience() || ! function_exists( 'wp_get_current_user' ) ) {
		return 0;
	}
	return (int) get_current_user_id(); // 0 when nobody is logged in.
}

/**
 * The locale the innermost scope was opened with (mankai_i18n_with_locale()): a lead's or a contact's own.
 *
 * @return string A locale, or '' when the innermost scope has none (or is not a client's).
 */
function mankai_i18n_scope_locale() {
	$state = &mankai_i18n_state();
	return $state['stack'] && 'client' === end( $state['stack'] ) ? (string) end( $state['locales'] ) : '';
}

/**
 * The locale the plugin's words should be in now.
 *
 * @return string For a client: the locale the scope was opened with, else the language that client has, else the studio's choice for the audience in force, else WordPress's own locale.
 */
function mankai_i18n_wanted_locale() {
	$audience = mankai_i18n_audience();
	if ( 'client' === $audience ) {
		$own = mankai_i18n_scope_locale();
		if ( '' === $own ) {
			$own = mankai_i18n_client_locale( mankai_i18n_client_in_force() );
		}
		if ( '' !== $own ) {
			return $own;
		}
	}
	$choice = mankai_i18n_choice( $audience );
	if ( '' !== $choice ) {
		return $choice;
	}
	// Same as WordPress: staff reads in its own language (a user's profile may choose one), a client in the site's.
	return 'client' === $audience ? (string) get_locale() : (string) determine_locale();
}

/**
 * Take the plugin's words out of WordPress's hands: nothing of the text domain is left loaded.
 *
 * @param string $domain `mankai-crm`, or an add-on's registered text domain.
 * @return void
 */
function mankai_i18n_unload( $domain = 'mankai-crm' ) {
	unload_textdomain( $domain, true );
	if ( class_exists( 'WP_Translation_Controller' ) && method_exists( 'WP_Translation_Controller', 'get_instance' ) ) {
		// A reloadable unload keeps the files the controller holds, and what is held would still be read.
		WP_Translation_Controller::get_instance()->unload_textdomain( $domain );
	}
}

/**
 * Load the files of a locale into the plugin's text domain (or an add-on's registered one), in place of whatever was
 * there.
 *
 * The files go under WordPress's current locale, whatever language they are in: WordPress reads the domain it holds
 * for its current locale.
 *
 * @param string $wanted The locale to speak.
 * @param string $domain `mankai-crm`, or an add-on's text domain registered with mankai_i18n_register_domain().
 * @return bool Whether any file was loaded (false for English).
 */
function mankai_i18n_load_domain( $wanted, $domain = 'mankai-crm' ) {
	$state = &mankai_i18n_state();
	mankai_i18n_unload( $domain );
	$bucket           = (string) determine_locale();
	$state['loading'] = true;
	$loaded           = false;
	foreach ( mankai_i18n_files_for( $wanted, $domain ) as $file ) {
		mankai_i18n_hold_file( $file, $bucket, $domain );
		$loaded = load_textdomain( $domain, $file, $bucket ) || $loaded;
	}
	$state['loading'] = false;
	if ( 'mankai-crm' === $domain ) {
		$state['loaded'] = $wanted . '|' . $bucket;
	} else {
		$state['domains'][ $domain ] = $wanted . '|' . $bucket;
	}
	return $loaded;
}

/**
 * Keep a translation file read for the rest of the request. WordPress's translation store reuses a file it already
 * holds for another text domain in the same locale instead of reading it again, so the file is also loaded under a
 * domain nothing translates with (`mankai-crm-held`), which no unload of `mankai-crm` touches. A scope that writes
 * client words on a staff screen and goes back then costs no file read: a translation file is 1.3 MB and takes 10 to
 * 13 ms to read, and a staff screen of a studio whose clients read another language than its staff switched about 50
 * times (the portal's default settings hold client words and are built many times a request).
 *
 * The file held is the one load_textdomain() will pick: its `.l10n.php` twin when there is one and PHP files are
 * WordPress's preferred format, else the `.mo`. Before WordPress 6.5 (no translation store) nothing is held. An
 * add-on's registered domain holds its files the same way, under `<domain>-held`.
 *
 * @param string $file   The `.mo` file.
 * @param string $bucket The locale it is loaded under.
 * @param string $domain The text domain the file is loaded into.
 * @return void
 */
function mankai_i18n_hold_file( $file, $bucket, $domain = 'mankai-crm' ) {
	static $held = array();
	if ( ! class_exists( 'WP_Translation_Controller' ) || ! method_exists( 'WP_Translation_Controller', 'get_instance' ) ) {
		return;
	}
	$php = substr_replace( (string) $file, '.l10n.php', - strlen( '.mo' ) );
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, read as load_textdomain() reads it.
	if ( 'php' === apply_filters( 'translation_file_format', 'php', $domain ) && is_readable( $php ) ) {
		$file = $php;
	}
	$key = $file . '|' . $bucket;
	if ( isset( $held[ $key ] ) ) {
		return;
	}
	$held[ $key ] = true;
	WP_Translation_Controller::get_instance()->load_file( $file, $domain . '-held', $bucket );
}

/**
 * Make the text domain, and each add-on domain registered with it, speak the language it should now. Does nothing for
 * a domain that already does.
 *
 * @return void
 */
function mankai_i18n_sync() {
	$state = &mankai_i18n_state();
	if ( $state['loading'] ) {
		return;
	}
	$wanted = mankai_i18n_wanted_locale();
	$now    = $wanted . '|' . determine_locale();
	if ( $state['loaded'] !== $now ) {
		mankai_i18n_load_domain( $wanted );
	}
	foreach ( array_keys( mankai_i18n_domains() ) as $domain ) {
		if ( ( $state['domains'][ $domain ] ?? null ) !== $now ) {
			mankai_i18n_load_domain( $wanted, $domain );
		}
	}
}

/**
 * WordPress asks for the plugin's translations (its own first use of the text domain, or after it switched locale):
 * the answer is the one the audience in force needs, not the one for WordPress's locale. The same goes for an add-on's
 * registered domain, when the add-on asks WordPress to load it too.
 *
 * @param bool|null $loaded Filter value; null leaves WordPress to load the file.
 * @param string    $domain Text domain.
 * @return bool|null
 */
function mankai_i18n_pre_load( $loaded, $domain ) {
	$state = &mankai_i18n_state();
	if ( $state['loading'] || ( 'mankai-crm' !== $domain && ! isset( mankai_i18n_domains()[ $domain ] ) ) ) {
		return $loaded;
	}
	return mankai_i18n_load_domain( mankai_i18n_wanted_locale(), $domain );
}

/**
 * Have an add-on's text domain follow Mankai's language: from now on it is loaded, unloaded and loaded again exactly
 * with `mankai-crm` (the same audience, client language, fallback chain and held files), and answers in English inside
 * mankai_i18n_in_english(). Its files are `<domain>-<locale>.mo` or `.l10n.php` in $dir.
 *
 * A name that is not a text domain, Mankai's own, or an empty folder is ignored. Registering after the words are loaded
 * loads the domain at once.
 *
 * @param string $domain The add-on's text domain.
 * @param string $dir    The folder its translation files are in.
 * @return void
 */
function mankai_i18n_register_domain( $domain, $dir ) {
	$domain = is_string( $domain ) ? $domain : '';
	$dir    = is_string( $dir ) ? rtrim( $dir, '/\\' ) : '';
	if ( '' === $dir || in_array( $domain, array( 'mankai-crm', 'default' ), true ) || ! preg_match( '/^[a-z0-9][a-z0-9_-]{0,99}$/', $domain ) || '-held' === substr( $domain, -5 ) ) {
		return;
	}
	$domains = &mankai_i18n_domains();
	if ( isset( $domains[ $domain ] ) && $domains[ $domain ] === $dir . '/' ) {
		return;
	}
	$domains[ $domain ] = $dir . '/';
	$state              = &mankai_i18n_state();
	unset( $state['domains'][ $domain ] );
	if ( null !== $state['loaded'] ) {
		mankai_i18n_sync();
	}
}

/**
 * Open a scope: from here until mankai_i18n_scope_end() the plugin's words are written for an audience.
 *
 * @param string $audience       'staff' or 'client'.
 * @param int    $client_user_id For a client scope: the client it is written for (their own language applies), or 0.
 * @param string $locale         For a client scope: the locale it is written in (mankai_i18n_with_locale()), or ''.
 * @return void
 */
function mankai_i18n_scope_begin( $audience, $client_user_id = 0, $locale = '' ) {
	$state              = &mankai_i18n_state();
	$audience           = 'client' === $audience ? 'client' : 'staff';
	$state['stack'][]   = $audience;
	$state['clients'][] = 'client' === $audience ? max( 0, (int) $client_user_id ) : 0;
	$state['locales'][] = 'client' === $audience ? (string) $locale : '';
	// A client's words are the language for clients, or the site's language: WordPress is switched to it where it has it.
	$target              = mankai_i18n_wanted_locale();
	$state['switched'][] = 'client' === $audience && function_exists( 'switch_to_locale' ) && determine_locale() !== $target && switch_to_locale( $target );
	mankai_i18n_sync();
}

/**
 * Close the scope the last mankai_i18n_scope_begin() opened.
 *
 * @return void
 */
function mankai_i18n_scope_end() {
	$state = &mankai_i18n_state();
	if ( ! $state['stack'] ) {
		return;
	}
	array_pop( $state['stack'] );
	array_pop( $state['clients'] );
	array_pop( $state['locales'] );
	if ( array_pop( $state['switched'] ) ) {
		restore_previous_locale();
	}
	mankai_i18n_sync();
}

/**
 * Run code with the plugin's words written for an audience.
 *
 * @param string   $audience       'staff' or 'client'.
 * @param callable $run            What to run.
 * @param int      $client_user_id For a client scope, the client it is for when known: a client with a language of their own gets it.
 * @return mixed What it returns.
 */
function mankai_i18n_with( $audience, callable $run, $client_user_id = 0 ) {
	mankai_i18n_scope_begin( $audience, $client_user_id );
	try {
		return $run();
	} finally {
		mankai_i18n_scope_end();
	}
}

/**
 * Run code with the plugin's words written for one reader who has no WordPress user (a lead, a contact), in the locale
 * saved with them: a client scope in that locale, which switches WordPress's own locale where WordPress has it, as
 * client scopes do. A locale Mankai has no words for (mankai_i18n_clean_locale()), or '', is the studio's "Language for
 * clients".
 *
 * @param string   $locale The reader's locale, or '' for the studio's language for clients.
 * @param callable $run    What to run.
 * @return mixed What it returns.
 */
function mankai_i18n_with_locale( $locale, callable $run ) {
	mankai_i18n_scope_begin( 'client', 0, mankai_i18n_clean_locale( $locale ) );
	try {
		return $run();
	} finally {
		mankai_i18n_scope_end();
	}
}

/**
 * Forget what is loaded when WordPress unloads the plugin's text domain (or an add-on's registered one), so the next
 * sync loads it again.
 *
 * @param string $domain Text domain.
 * @return void
 */
function mankai_i18n_on_unload( $domain ) {
	$state = &mankai_i18n_state();
	if ( $state['loading'] ) {
		return;
	}
	if ( 'mankai-crm' === $domain ) {
		$state['loaded'] = null;
	} elseif ( isset( $state['domains'][ $domain ] ) ) {
		$state['domains'][ $domain ] = null;
	}
}

/**
 * A page written in the language for clients says so in its `lang` attribute, even when WordPress itself is in another
 * language (and so are not switched to it: WordPress has not installed that language).
 *
 * @param string $output The `lang` and `dir` attributes WordPress prints on <html>.
 * @return string
 */
function mankai_i18n_language_attributes( $output ) {
	if ( is_admin() || 'client' !== mankai_i18n_audience() || ( '' === mankai_i18n_choice( 'client' ) && '' === mankai_i18n_scope_locale() && '' === mankai_i18n_client_locale( mankai_i18n_client_in_force() ) ) ) {
		return $output;
	}
	$lang = 'lang="' . esc_attr( mankai_i18n_language_tag( mankai_i18n_wanted_locale() ) ) . '"';
	return preg_match( '/lang="[^"]*"/', (string) $output ) ? (string) preg_replace( '/lang="[^"]*"/', $lang, (string) $output ) : trim( $output . ' ' . $lang );
}

add_filter( 'pre_load_textdomain', 'mankai_i18n_pre_load', 10, 2 );
add_filter( 'language_attributes', 'mankai_i18n_language_attributes' );
add_action( 'unload_textdomain', 'mankai_i18n_on_unload' );
add_action( 'change_locale', 'mankai_i18n_sync' );
add_action( 'init', 'mankai_i18n_sync', 0 );
