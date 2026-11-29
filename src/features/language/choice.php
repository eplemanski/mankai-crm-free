<?php
/**
 * Language: the two choices a studio makes in Settings > General, and which translation files exist for them.
 *
 * "CRM language" is what the studio's staff see; "Language for clients" is what the booking page, the client portal,
 * and the emails and documents clients get are written in. Each is empty ("Same as WordPress") or a locale that has a
 * translation file. A locale has a file when `mankai-crm-<locale>.mo` is in one of the plugin's translation folders
 * (`languages/`, and any folder added to the `mankai_i18n_bundled_dirs` filter, which Pro uses for the files its zip
 * carries) or WordPress downloaded a language pack for it into `wp-content/languages/plugins/`. English is the language the code is written
 * in and always listed.
 *
 * A file also serves the variants of its language: `de_DE_formal`, `de_AT` and `de_CH` read the German file. The scope
 * that loads them is in scope.php.
 *
 * An add-on's text domain registered with mankai_i18n_register_domain() (scope.php) is looked for the same way, as
 * `<domain>-<locale>.mo` / `.l10n.php` in the add-on's own folder, then in WordPress's language packs. The languages a
 * studio can pick are still the ones Mankai has files for: an add-on follows them.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_OPT_LANGUAGE_STAFF' ) ) {
	define( 'MANKAI_PORTAL_OPT_LANGUAGE_STAFF', 'mankai_portal_language_staff' );
}
if ( ! defined( 'MANKAI_PORTAL_OPT_LANGUAGE_CLIENT' ) ) {
	define( 'MANKAI_PORTAL_OPT_LANGUAGE_CLIENT', 'mankai_portal_language_client' );
}

/**
 * The folder the plugin's own translation files are in.
 *
 * @return string With a trailing slash.
 */
function mankai_i18n_bundled_dir() {
	return dirname( __DIR__, 3 ) . '/languages/';
}

/**
 * The folders the plugin's own translation files are in, the first one read first.
 *
 * The plugin's languages/ folder is the default (the development tree and the test sites keep their .mo files there).
 * The Pro zip carries its compiled translations in a folder of its own, which Pro code adds through the filter; the free
 * zip carries none and gets WordPress.org language packs instead.
 *
 * @return string[] Folders with a trailing slash, once each.
 */
function mankai_i18n_bundled_dirs() {
	/**
	 * Folders that hold the plugin's own mankai-crm-<locale>.mo files.
	 *
	 * @param string[] $dirs Folders; the default is the plugin's languages/ folder.
	 */
	$dirs = apply_filters( 'mankai_i18n_bundled_dirs', array( mankai_i18n_bundled_dir() ) );
	$out  = array();
	foreach ( (array) $dirs as $dir ) {
		if ( is_string( $dir ) && '' !== $dir ) {
			$out[ rtrim( $dir, '/\\' ) . '/' ] = true;
		}
	}
	return array_keys( $out );
}

/**
 * The folder holding WordPress's downloaded language pack of a text domain for a locale, as WordPress's own
 * translation registry finds it (the plugin never works the languages folder out itself).
 *
 * @param string $domain Text domain.
 * @param string $locale A WordPress locale.
 * @return string With a trailing slash, or '' when WordPress has no pack of it.
 */
function mankai_i18n_pack_dir( $domain, $locale ) {
	$registry = $GLOBALS['wp_textdomain_registry'] ?? null;
	if ( ! is_object( $registry ) || ! method_exists( $registry, 'get' ) ) {
		return '';
	}
	$path = $registry->get( (string) $domain, (string) $locale );
	return is_string( $path ) && '' !== $path ? rtrim( $path, '/\\' ) . '/' : '';
}

/**
 * The locales WordPress downloaded a language pack of the plugin for (wp_get_installed_translations()) that hold a
 * file this WordPress reads.
 *
 * @return string[]
 */
function mankai_i18n_pack_locales() {
	$installed = function_exists( 'wp_get_installed_translations' ) ? wp_get_installed_translations( 'plugins' ) : array();
	$found     = array();
	foreach ( array_keys( (array) ( $installed['mankai-crm'] ?? array() ) ) as $locale ) {
		$locale = (string) $locale;
		if ( ( 'en_XA' === $locale && ! mankai_i18n_pseudo_enabled() ) || ! preg_match( '/^[a-z]{2,3}(_[A-Za-z0-9]+)*$/', $locale ) ) {
			continue;
		}
		$dir = mankai_i18n_pack_dir( 'mankai-crm', $locale );
		if ( '' !== $dir && '' !== mankai_i18n_file_in( $dir, $locale ) ) {
			$found[] = $locale;
		}
	}
	return $found;
}

/**
 * Is the pseudo-language (en_XA, "Pseudo (layout test)") on offer: only while WP_DEBUG is on or MANKAI_I18N_PSEUDO is true.
 * It stretches every string for the layout walk (tools/i18n/pseudo.mjs); it never ships and a visitor never sees it.
 *
 * @return bool
 */
function mankai_i18n_pseudo_enabled() {
	return ( defined( 'MANKAI_I18N_PSEUDO' ) && true === MANKAI_I18N_PSEUDO ) || ( defined( 'WP_DEBUG' ) && WP_DEBUG );
}

/**
 * Locales that have a translation file in a folder.
 *
 * @param string $dir Folder with a trailing slash.
 * @return string[]
 */
function mankai_i18n_locales_in( $dir ) {
	$found = array();
	if ( '' === $dir ) {
		return $found;
	}
	$files = (array) glob( $dir . 'mankai-crm-*.mo' );
	if ( mankai_i18n_reads_php_files() ) {
		$files = array_merge( $files, (array) glob( $dir . 'mankai-crm-*.l10n.php' ) );
	}
	foreach ( $files as $file ) {
		$locale = substr( (string) preg_replace( '/\.(mo|l10n\.php)$/', '', basename( (string) $file ) ), strlen( 'mankai-crm-' ) );
		if ( in_array( $locale, $found, true ) || ( 'en_XA' === $locale && ! mankai_i18n_pseudo_enabled() ) ) {
			continue;
		}
		if ( preg_match( '/^[a-z]{2,3}(_[A-Za-z0-9]+)*$/', $locale ) ) {
			$found[] = $locale;
		}
	}
	return $found;
}

/**
 * Whether WordPress reads a language's `.l10n.php` file in place of its `.mo` (WordPress 6.5 and later). The zip ships
 * each language as `.l10n.php` only, so before 6.5 the plugin is in English.
 *
 * @return bool
 */
function mankai_i18n_reads_php_files() {
	return class_exists( 'WP_Translation_Controller' );
}

/**
 * The `.mo` path load_textdomain() is given for a language in a folder, '' when the folder has no file for it. WordPress
 * 6.5+ reads the `.l10n.php` beside that path in its place, so the `.mo` itself need not be there.
 *
 * @param string $dir    Folder with a trailing slash.
 * @param string $locale A WordPress locale.
 * @param string $domain The text domain the file is named for: Mankai's own, or an add-on's.
 * @return string
 */
function mankai_i18n_file_in( $dir, $locale, $domain = 'mankai-crm' ) {
	$mo = $dir . $domain . '-' . $locale . '.mo';
	if ( is_readable( $mo ) || ( mankai_i18n_reads_php_files() && is_readable( $dir . $domain . '-' . $locale . '.l10n.php' ) ) ) {
		return $mo;
	}
	return '';
}

/**
 * The add-on text domains that follow Mankai's language (mankai_i18n_register_domain(), scope.php), with the folder each
 * keeps its translation files in. Empty unless an add-on registered one.
 *
 * @return array<string,string> By reference: text domain => folder with a trailing slash.
 */
function &mankai_i18n_domains() {
	static $domains = array();
	return $domains;
}

/**
 * Every locale a file exists for, from the plugin and from downloaded packs.
 *
 * @param bool $refresh Look at the folders again (tests; a file was just added), here and in mankai_i18n_files_for().
 * @return string[] Sorted, once each.
 */
function mankai_i18n_file_locales( $refresh = false ) {
	static $all = null;
	if ( $refresh ) {
		$known = &mankai_i18n_files_known();
		$known = array();
	}
	if ( null === $all || $refresh ) {
		$all = mankai_i18n_pack_locales();
		foreach ( mankai_i18n_bundled_dirs() as $dir ) {
			$all = array_merge( $all, mankai_i18n_locales_in( $dir ) );
		}
		$all = array_unique( $all );
		sort( $all );
	}
	return $all;
}

/**
 * Names of languages as a person who speaks them writes them, with the English name beside it.
 *
 * @return array<string,array{0:string,1:string}> Locale => { name in that language, English name }.
 */
function mankai_i18n_language_names() {
	return array(
		'en_US'        => array( 'English', '' ),
		'de_DE'        => array( 'Deutsch', __( 'German', 'mankai-crm' ) ),
		'de_DE_formal' => array( 'Deutsch (Sie)', __( 'German, formal', 'mankai-crm' ) ),
		'de_AT'        => array( 'Deutsch (Österreich)', __( 'German, Austria', 'mankai-crm' ) ),
		'de_CH'        => array( 'Deutsch (Schweiz)', __( 'German, Switzerland', 'mankai-crm' ) ),
		'en_GB'        => array( 'English (UK)', '' ),
		'fr_FR'        => array( 'Français', __( 'French', 'mankai-crm' ) ),
		'fr_CA'        => array( 'Français du Canada', __( 'French, Canada', 'mankai-crm' ) ),
		'es_ES'        => array( 'Español', __( 'Spanish', 'mankai-crm' ) ),
		'es_MX'        => array( 'Español de México', __( 'Spanish, Mexico', 'mankai-crm' ) ),
		'it_IT'        => array( 'Italiano', __( 'Italian', 'mankai-crm' ) ),
		'nl_NL'        => array( 'Nederlands', __( 'Dutch', 'mankai-crm' ) ),
		'pt_BR'        => array( 'Português do Brasil', __( 'Portuguese, Brazil', 'mankai-crm' ) ),
		'pt_PT'        => array( 'Português', __( 'Portuguese', 'mankai-crm' ) ),
		'sv_SE'        => array( 'Svenska', __( 'Swedish', 'mankai-crm' ) ),
		'da_DK'        => array( 'Dansk', __( 'Danish', 'mankai-crm' ) ),
		'nb_NO'        => array( 'Norsk bokmål', __( 'Norwegian', 'mankai-crm' ) ),
		'fi'           => array( 'Suomi', __( 'Finnish', 'mankai-crm' ) ),
		'pl_PL'        => array( 'Polski', __( 'Polish', 'mankai-crm' ) ),
		'cs_CZ'        => array( 'Čeština', __( 'Czech', 'mankai-crm' ) ),
		'tr_TR'        => array( 'Türkçe', __( 'Turkish', 'mankai-crm' ) ),
		'el'           => array( 'Ελληνικά', __( 'Greek', 'mankai-crm' ) ),
		'ro_RO'        => array( 'Română', __( 'Romanian', 'mankai-crm' ) ),
		'hu_HU'        => array( 'Magyar', __( 'Hungarian', 'mankai-crm' ) ),
		'ja'           => array( '日本語', __( 'Japanese', 'mankai-crm' ) ),
		'ko_KR'        => array( '한국어', __( 'Korean', 'mankai-crm' ) ),
		'zh_CN'        => array( '简体中文', __( 'Chinese, Simplified', 'mankai-crm' ) ),
		'zh_TW'        => array( '繁體中文', __( 'Chinese, Traditional', 'mankai-crm' ) ),
		'ru_RU'        => array( 'Русский', __( 'Russian', 'mankai-crm' ) ),
		'uk'           => array( 'Українська', __( 'Ukrainian', 'mankai-crm' ) ),
		'en_XA'        => array( 'Pseudo (layout test)', '' ),
	);
}

/**
 * The words that name a locale in the list.
 *
 * @param string $locale Locale.
 * @return string
 */
function mankai_i18n_language_label( $locale ) {
	$names = mankai_i18n_language_names();
	if ( ! isset( $names[ $locale ] ) ) {
		$family = strtok( $locale, '_' );
		foreach ( $names as $key => $name ) {
			if ( 0 === strpos( $key, $family . '_' ) || $key === $family ) {
				$names[ $locale ] = array( $name[0] . ' (' . $locale . ')', '' );
				break;
			}
		}
	}
	if ( ! isset( $names[ $locale ] ) ) {
		return $locale;
	}
	list( $own, $english ) = $names[ $locale ];
	// A language whose own name is the English name's translation reads once ("Deutsch", not "Deutsch (Deutsch)"), and an own
	// name that already has brackets ("Deutsch (Sie)") takes the reader's name after a dot, not a second pair of brackets.
	if ( '' === $english || $english === $own ) {
		return $own;
	}
	return false === strpos( $own, '(' ) ? $own . ' (' . $english . ')' : $own . ' · ' . $english;
}

/**
 * The languages a studio can pick: English, then each language a translation file exists for.
 *
 * @return array<string,string> Locale => label.
 */
function mankai_i18n_choices() {
	$choices = array( 'en_US' => mankai_i18n_language_label( 'en_US' ) );
	foreach ( mankai_i18n_file_locales() as $locale ) {
		$choices[ $locale ] = mankai_i18n_language_label( $locale );
	}
	return $choices;
}

/**
 * A posted choice as it may be stored: a listed locale, else '' (Same as WordPress).
 *
 * @param mixed $value Posted value.
 * @return string
 */
function mankai_i18n_clean_choice( $value ) {
	$value = is_string( $value ) ? trim( $value ) : '';
	// The codes alone, not mankai_i18n_choices(): the request's language is settled before init, before its labels may be translated.
	return '' !== $value && ( 'en_US' === $value || in_array( $value, mankai_i18n_file_locales(), true ) ) ? $value : '';
}

/**
 * A locale given for one reader who has no WordPress user (a lead, a contact), as a scope may write in it: a locale a
 * studio could pick, a variant read through its language's file (de_AT, de_DE_formal), or a kind of English (the
 * language the code is written in). Anything else is '' (the studio's "Language for clients").
 *
 * @param mixed $value The locale saved with the reader.
 * @return string
 */
function mankai_i18n_clean_locale( $value ) {
	$value = is_string( $value ) ? trim( $value ) : '';
	if ( '' === $value || ! preg_match( '/^[a-z]{2,3}(_[A-Za-z0-9]+)*$/', $value ) ) {
		return '';
	}
	if ( '' !== mankai_i18n_clean_choice( $value ) || 'en' === strtok( $value, '_' ) ) {
		return $value;
	}
	return mankai_i18n_files_for( $value ) ? $value : '';
}

/**
 * What a studio chose for one audience.
 *
 * @param string $audience 'staff' (CRM language) or 'client' (Language for clients).
 * @return string A locale, or '' for Same as WordPress.
 */
function mankai_i18n_choice( $audience ) {
	$option = 'client' === $audience ? MANKAI_PORTAL_OPT_LANGUAGE_CLIENT : MANKAI_PORTAL_OPT_LANGUAGE_STAFF;
	return mankai_i18n_clean_choice( get_option( $option, '' ) );
}

/**
 * The language one client has, set by the studio or by the client: the `locale` field of their WordPress user, the same
 * one WordPress's own profile screen sets.
 *
 * @param int $user_id The client's WordPress user ID.
 * @return string A locale that has a translation file (or English), else '' for the studio's "Language for clients".
 */
function mankai_i18n_client_locale( $user_id ) {
	$user_id = max( 0, (int) $user_id );
	return $user_id ? mankai_i18n_clean_choice( get_user_meta( $user_id, 'locale', true ) ) : '';
}

/**
 * The locales whose file stands in for a locale, nearest first: the locale itself, its language without the formal
 * or informal mark, then any other locale of the same language that has a file.
 *
 * @param string $locale A WordPress locale such as de_DE_formal.
 * @return string[]
 */
function mankai_i18n_locale_chain( $locale ) {
	$chain = array( $locale );
	if ( in_array( $locale, array( 'en_XA', 'en_US', 'en' ), true ) ) {
		return $chain; // The layout test language reads its own file only; American English is the source, never British.
	}
	if ( in_array( $locale, array( 'zh_HK', 'zh_MO' ), true ) ) {
		$chain[] = 'zh_TW'; // Traditional characters before Simplified.
	}
	if ( preg_match( '/^([a-z]{2,3})_([A-Z]{2})_[a-z]+$/', $locale, $match ) ) {
		$chain[] = $match[1] . '_' . $match[2];
	}
	$language = (string) strtok( $locale, '_' );
	foreach ( mankai_i18n_file_locales() as $other ) {
		if ( 'en_XA' === $other ) {
			continue; // The layout test language stands in for no other English.
		}
		if ( ( $other === $language || 0 === strpos( $other, $language . '_' ) ) && ! in_array( $other, $chain, true ) ) {
			$chain[] = $other;
		}
	}
	return $chain;
}

/**
 * What mankai_i18n_files_for() found this request, by locale and folders (emptied by mankai_i18n_file_locales( true )).
 *
 * @return array<string,string[]> By reference.
 */
function &mankai_i18n_files_known() {
	static $known = array();
	return $known;
}

/**
 * The translation files that read for a locale: the plugin's own first (they are reviewed), then the language pack
 * WordPress downloaded, for every string the plugin's file leaves out. Empty for English and for a language without a file.
 * The folders are looked in once per request for each locale and set of folders: the words switch audience many times a
 * request (scope.php).
 *
 * An add-on's registered text domain reads its own folder first, then the language packs, through the same chain of
 * locales (de_AT reads the German file).
 *
 * @param string $locale A WordPress locale.
 * @param string $domain `mankai-crm`, or an add-on's text domain registered with mankai_i18n_register_domain() (none for
 *                       one that is not registered).
 * @return string[] Paths.
 */
function mankai_i18n_files_for( $locale, $domain = 'mankai-crm' ) {
	$known = &mankai_i18n_files_known();
	if ( 'mankai-crm' === $domain ) {
		$dirs = mankai_i18n_bundled_dirs();
	} else {
		$addons = mankai_i18n_domains();
		if ( ! isset( $addons[ $domain ] ) ) {
			return array();
		}
		$dirs = array( $addons[ $domain ] );
	}
	// Mankai's own key is the one it always had; an add-on's starts with its domain (a locale never holds a colon).
	$key = ( 'mankai-crm' === $domain ? '' : $domain . ':' ) . $locale . '|' . implode( '|', $dirs );
	if ( isset( $known[ $key ] ) ) {
		return $known[ $key ];
	}
	$own   = array();
	$packs = array();
	foreach ( mankai_i18n_locale_chain( $locale ) as $candidate ) {
		if ( 'en_XA' === $candidate && ! mankai_i18n_pseudo_enabled() ) {
			continue;
		}
		foreach ( $dirs as $dir ) {
			$file = mankai_i18n_file_in( $dir, $candidate, $domain );
			if ( '' !== $file ) {
				$own[] = $file;
			}
		}
		$pack = mankai_i18n_pack_dir( $domain, $candidate );
		$file = '' === $pack ? '' : mankai_i18n_file_in( $pack, $candidate, $domain );
		if ( '' !== $file ) {
			$packs[] = $file;
		}
	}
	$known[ $key ] = array_merge( $own, $packs );
	return $known[ $key ];
}

/**
 * The language tag a script or an HTML attribute wants for a locale ("de-DE" for de_DE_formal).
 *
 * @param string $locale A WordPress locale.
 * @return string
 */
function mankai_i18n_language_tag( $locale ) {
	$parts = explode( '_', (string) $locale );
	return isset( $parts[1] ) && 2 === strlen( $parts[1] ) ? $parts[0] . '-' . $parts[1] : $parts[0];
}
