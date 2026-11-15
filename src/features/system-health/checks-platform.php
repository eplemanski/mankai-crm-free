<?php
/**
 * System Health: environment, filesystem, routing and asset checks.
 *
 * One function per check, each returning its row normalized by mankai_portal_health_check().
 * mankai_portal_run_health_checks() (health.php) calls them in a fixed order; the System
 * Health page groups the rows and keeps that order within each group.
 *
 * @package Mankai\SystemHealth
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PHP version: fails below the plugin's minimum PHP version, warns below 8.2.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_php_version() {
	return mankai_portal_health_check(
		'php_version',
		__( 'PHP version', 'mankai-crm' ),
		'environment',
		static function () {
			$v   = PHP_VERSION;
			$min = defined( 'MANKAI_PORTAL_MIN_PHP' ) ? MANKAI_PORTAL_MIN_PHP : '8.1';
			if ( version_compare( $v, $min, '<' ) ) {
				return array(
					MANKAI_HEALTH_FAIL,
					$v,
					sprintf(
						/* translators: %s: minimum supported PHP version. */
						__( 'PHP %s+ is required. This matches the enforced plugin minimum. Upgrade your hosting PHP version.', 'mankai-crm' ),
						$min
					),
				);
			}
			if ( PHP_VERSION_ID < 80200 ) {
				return array( MANKAI_HEALTH_WARN, $v, __( 'PHP 8.2+ is recommended for performance and longevity.', 'mankai-crm' ) );
			}
			return array( MANKAI_HEALTH_OK, $v, '' );
		}
	);
}

/**
 * WordPress version: fails below the plugin's minimum WordPress version.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_wp_version() {
	return mankai_portal_health_check(
		'wp_version',
		__( 'WordPress version', 'mankai-crm' ),
		'environment',
		static function () {
			$v      = get_bloginfo( 'version' );
			$min    = defined( 'MANKAI_PORTAL_MIN_WP' ) ? MANKAI_PORTAL_MIN_WP : '6.4';
			$status = version_compare( $v, $min, '<' ) ? MANKAI_HEALTH_FAIL : MANKAI_HEALTH_OK;
			return array(
				$status,
				(string) $v,
				MANKAI_HEALTH_FAIL === $status
					? sprintf(
						/* translators: %s: minimum supported WordPress version. */
						__( 'WordPress %s+ is required by this plugin.', 'mankai-crm' ),
						$min
					)
					: '',
			);
		}
	);
}

/**
 * Required plugin modules (ARCH-001): fails when the bootstrap reported a module
 * missing on disk.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_bootstrap_modules() {
	return mankai_portal_health_check(
		'bootstrap_modules',
		__( 'Required plugin modules', 'mankai-crm' ),
		'environment',
		static function () {
			if ( ! function_exists( 'mankai_portal_bootstrap_missing_modules' ) ) {
				return array( MANKAI_HEALTH_FAIL, __( 'bootstrap validator missing', 'mankai-crm' ), __( 'The plugin did not bootstrap through src/bootstrap.php.', 'mankai-crm' ) );
			}
			$missing = mankai_portal_bootstrap_missing_modules();
			if ( $missing ) {
				return array(
					MANKAI_HEALTH_FAIL,
					/* translators: %d: number of missing modules. */
					sprintf( _n( '%d module missing', '%d modules missing', count( $missing ), 'mankai-crm' ), count( $missing ) ),
					__( 'Reinstall the plugin. Missing: ', 'mankai-crm' ) . implode( ', ', $missing ),
				);
			}
			$total = function_exists( 'mankai_portal_bootstrap_manifest' ) ? count( mankai_portal_bootstrap_manifest() ) : 0;
			/* translators: %d: number of plugin modules. */
			return array( MANKAI_HEALTH_OK, sprintf( __( 'all %d loaded', 'mankai-crm' ), $total ), '' );
		}
	);
}

/**
 * Private media vault (audit A7-05): passes when client files are in the protected folder in uploads;
 * is fine (nothing to do) while they sit in a folder an older version chose that no web address reaches, and warns when that folder has an address (the move panel under this row,
 * private-media/storage-move-admin.php, moves them); fails when there is nowhere to keep them, or
 * when an old folder sits inside the web root without a random name.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_private_media_root() {
	return mankai_portal_health_check(
		'private_media_root',
		__( 'Private media vault', 'mankai-crm' ),
		'environment',
		static function () {
			if ( ! function_exists( 'mankai_private_media_storage_root' ) || ! function_exists( 'mankai_private_media_move_state' ) ) {
				return array( MANKAI_HEALTH_WARN, __( 'not loaded', 'mankai-crm' ), __( 'The private-media module did not load.', 'mankai-crm' ) );
			}
			$root = (string) mankai_private_media_storage_root();
			if ( '' === $root ) {
				$problem = mankai_private_media_uploads_problem();
				return array( MANKAI_HEALTH_FAIL, __( 'no storage folder', 'mankai-crm' ), '' !== $problem ? $problem : __( 'Client files have nowhere private to live: the uploads folder can\'t be written.', 'mankai-crm' ) );
			}
			if ( function_exists( 'mankai_private_media_move_work_expire' ) ) {
				mankai_private_media_move_work_expire(); // A job left stopped for a week is closed and its file list removed.
			}
			if ( mankai_private_media_move_is_active( mankai_private_media_move_state() ) ) {
				return array( MANKAI_HEALTH_WARN, __( 'moving', 'mankai-crm' ), __( 'Client files are being moved into the uploads folder (below).', 'mankai-crm' ) );
			}
			if ( mankai_private_media_root_in_uploads( $root ) ) {
				return mankai_portal_health_private_media_uploads_result( $root );
			}
			$exposed = function_exists( 'mankai_private_media_root_is_web_exposed' ) && mankai_private_media_root_is_web_exposed() && ! mankai_private_media_root_is_fallback( $root );
			if ( has_filter( 'mankai_private_media_storage_root' ) ) {
				/* translators: %s: absolute directory path */
				return $exposed ? array( MANKAI_HEALTH_FAIL, __( 'inside the web root', 'mankai-crm' ), sprintf( __( 'This site\'s code keeps client files in %s, inside the web root with guessable names. Point the mankai_private_media_storage_root filter elsewhere.', 'mankai-crm' ), mankai_private_media_masked_path( $root ) ) ) : array( MANKAI_HEALTH_OK, __( 'set by this site\'s code', 'mankai-crm' ), mankai_private_media_masked_path( $root ) );
			}
			// A folder no web address reaches is the safest place there is: nothing for the studio to do.
			if ( ! $exposed && 'web' !== mankai_private_media_access_reach() ) {
				return array( MANKAI_HEALTH_OK, __( 'outside the uploads folder', 'mankai-crm' ), __( 'Client files are not reachable from the web in this folder. There is nothing you need to do. If your host ever needs them inside the uploads folder, the button below moves them.', 'mankai-crm' ) );
			}
			return array(
				$exposed ? MANKAI_HEALTH_FAIL : MANKAI_HEALTH_WARN,
				$exposed ? __( 'inside the web root', 'mankai-crm' ) : __( 'outside the uploads folder', 'mankai-crm' ),
				__( 'Move the files into the protected folder in uploads with the button below.', 'mankai-crm' ),
			);
		}
	);
}

/**
 * The vault check for a folder in uploads: the guard files are written back if any went missing, then the plugin
 * asks this server for a test file in its private folder (private-media/access-check.php) and says what came back:
 * blocked, open to direct requests (with the server rule to add), or could not check.
 *
 * @param string $root Absolute vault folder.
 * @return array{0:string,1:string,2:string} Status, value, detail.
 */
function mankai_portal_health_private_media_uploads_result( $root ) {
	$check = mankai_private_media_recheck_guards( $root );
	if ( ! $check['guards'] ) {
		return array( MANKAI_HEALTH_WARN, __( 'guard files missing', 'mankai-crm' ), __( 'The files that stop the web server from listing or serving the private folder could not be written. Check that the uploads folder is writable.', 'mankai-crm' ) );
	}
	$status = mankai_private_media_access_status( true );
	if ( 'open' === $status ) {
		return array( MANKAI_HEALTH_WARN, __( 'open to direct requests', 'mankai-crm' ), mankai_private_media_access_advice( 'open' ) );
	}
	if ( 'blocked' !== $status ) {
		return array( MANKAI_HEALTH_WARN, __( 'could not check', 'mankai-crm' ), mankai_private_media_access_advice( 'unknown' ) );
	}
	return array( MANKAI_HEALTH_OK, __( 'blocked from direct access (tested)', 'mankai-crm' ), mankai_private_media_masked_path( $root ) );
}

/**
 * Diagnostics banner (SEC-010): warns while the frontend diagnostics banner is on.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_diag_banner() {
	return mankai_portal_health_check(
		'diag_banner',
		__( 'Diagnostics banner', 'mankai-crm' ),
		'environment',
		static function () {
			if ( function_exists( 'mankai_portal_diag_banner_allowed' ) && mankai_portal_diag_banner_allowed() ) {
				return array( MANKAI_HEALTH_WARN, __( 'enabled', 'mankai-crm' ), __( 'The frontend diagnostics banner is visible to administrators. Disable it (or WP_DEBUG) before taking screenshots or leaving production in debug mode.', 'mankai-crm' ) );
			}
			return array( MANKAI_HEALTH_OK, __( 'off', 'mankai-crm' ), '' );
		}
	);
}

/**
 * Plugin version and build: the version, plus when the main plugin file last changed.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_plugin_version() {
	return mankai_portal_health_check(
		'plugin_version',
		__( 'Plugin version & build', 'mankai-crm' ),
		'environment',
		static function () {
			$ver   = defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : __( 'unknown', 'mankai-crm' );
			$build = '';
			if ( defined( 'MANKAI_PORTAL_FILE' ) && file_exists( MANKAI_PORTAL_FILE ) ) {
				$build = (string) filemtime( MANKAI_PORTAL_FILE );
			}
			$value = $ver . ( $build ? ' · build ' . $build : '' );
			/* translators: %s: date and time (UTC). */
			$detail = $build ? sprintf( __( 'Main file last changed %s.', 'mankai-crm' ), gmdate( 'Y-m-d H:i:s', (int) $build ) . ' UTC' ) : '';
			return array( MANKAI_HEALTH_OK, $value, $detail );
		}
	);
}

/**
 * OPcache: warns when the host never re-reads changed PHP files and the OPcache API
 * is restricted, so a deploy may not apply until PHP restarts.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_opcache() {
	return mankai_portal_health_check(
		'opcache',
		__( 'OPcache', 'mankai-crm' ),
		'environment',
		static function () {
			if ( ! function_exists( 'opcache_get_status' ) ) {
				return array( MANKAI_HEALTH_OK, __( 'not installed', 'mankai-crm' ), __( 'Informational only.', 'mankai-crm' ) );
			}
			$status  = @opcache_get_status( false );
			$enabled = is_array( $status ) ? ! empty( $status['opcache_enabled'] ) : false;
			if ( ! $enabled ) {
				return array( MANKAI_HEALTH_OK, __( 'disabled', 'mankai-crm' ), __( 'Informational only - file changes take effect immediately.', 'mankai-crm' ) );
			}

			$validate       = function_exists( 'ini_get' ) ? ini_get( 'opcache.validate_timestamps' ) : '1';
			$revalidates    = ( '' === (string) $validate ) ? true : filter_var( $validate, FILTER_VALIDATE_BOOLEAN );
			$can_invalidate = function_exists( 'opcache_invalidate' ) || function_exists( 'opcache_reset' );

			if ( ! $revalidates && ! $can_invalidate ) {
				return array(
					MANKAI_HEALTH_WARN,
					__( 'enabled (timestamps off)', 'mankai-crm' ),
					__( 'This host never re-reads changed PHP files and the OPcache API is restricted, so deploys may not apply until PHP-FPM restarts. Ask your host to allow opcache_reset() or enable opcache.validate_timestamps.', 'mankai-crm' ),
				);
			}

			$detail = $revalidates
			? __( 'Mankai also force-invalidates its own files on each deploy, so updates apply automatically.', 'mankai-crm' )
			: __( 'Timestamp checks are off, but Mankai force-invalidates its own files on each deploy so updates still apply. Use “Force refresh” if a change ever looks stuck.', 'mankai-crm' );

			return array( MANKAI_HEALTH_OK, __( 'enabled', 'mankai-crm' ), $detail );
		}
	);
}

/**
 * OPcache size: warns when the cache is off, full, nearly full, or has overflowed since PHP started, and
 * names the setting to ask the host for. Read-only: it reads the cache's figures and changes nothing.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_opcache_room() {
	return mankai_portal_health_check(
		'opcache_room',
		__( 'OPcache size', 'mankai-crm' ),
		'environment',
		static function () {
			$installed = function_exists( 'opcache_get_status' );
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- opcache_get_status() raises a warning, not false alone, when the host restricts the API.
			$status = $installed ? @opcache_get_status( false ) : false;
			return mankai_portal_health_opcache_room_result(
				$status,
				mankai_portal_health_opcache_ini( $installed )
			);
		}
	);
}

/**
 * The server's OPcache settings the two OPcache rows read, as ini_get() gives them.
 *
 * @param bool $installed Whether the OPcache extension is loaded.
 * @return array<string,string|false>
 */
function mankai_portal_health_opcache_ini( $installed ) {
	return array(
		'enable'                  => $installed ? ini_get( 'opcache.enable' ) : '',
		'memory_consumption'      => ini_get( 'opcache.memory_consumption' ),
		'max_accelerated_files'   => ini_get( 'opcache.max_accelerated_files' ),
		'interned_strings_buffer' => ini_get( 'opcache.interned_strings_buffer' ),
		'file_cache'              => ini_get( 'opcache.file_cache' ),
	);
}

/**
 * What the OPcache figures say about room, in plain words. Pure, so made-up figures can test it.
 *
 * The cache has two limits: its memory (opcache.memory_consumption, in MB) and its file slots
 * (opcache.max_accelerated_files). Whichever is short is the one the studio is told to ask for. A full
 * text buffer (opcache.interned_strings_buffer) is named too, but never warns on its own: it costs little.
 *
 * @param array|false $status opcache_get_status( false ), or false when it is off or cannot be read.
 * @param array       $ini    The server's settings (mankai_portal_health_opcache_ini()).
 * @return array{0:string,1:string,2:string} Status, value, detail.
 */
function mankai_portal_health_opcache_room_result( $status, array $ini ) {
	$intro = __( 'PHP keeps a ready-to-run copy of every WordPress and plugin file in a shared space called OPcache, so a page does not have to prepare them all again.', 'mankai-crm' );

	if ( ! is_array( $status ) || empty( $status['opcache_enabled'] ) ) {
		if ( filter_var( $ini['enable'] ?? '', FILTER_VALIDATE_BOOLEAN ) ) {
			return array( MANKAI_HEALTH_OK, __( 'not readable here', 'mankai-crm' ), __( 'This host does not let plugins read the OPcache figures. Informational only.', 'mankai-crm' ) );
		}
		return array(
			MANKAI_HEALTH_WARN,
			__( 'off', 'mankai-crm' ),
			$intro . ' ' . __( 'On this server it is turned off, so every file is prepared again on every page and the whole site is slower than it needs to be. Ask your host to turn OPcache on (opcache.enable = 1).', 'mankai-crm' ),
		);
	}

	$room = mankai_portal_health_opcache_room_figures( $status, $ini );
	/* translators: 1: megabytes in use, 2: megabytes the cache has. */
	$size = sprintf( __( '%1$s of %2$s MB', 'mankai-crm' ), mankai_portal_health_number( $room['used_mb'] ), mankai_portal_health_number( $room['total_mb'] ) );
	if ( $room['slots_short'] && ! $room['memory_short'] ) {
		/* translators: 1: file slots in use, 2: file slots the cache has. */
		$size = sprintf( __( '%1$s of %2$s file slots', 'mankai-crm' ), mankai_portal_health_number( $room['keys'] ), mankai_portal_health_number( $room['slots'] ) );
	}

	if ( 'ok' === $room['state'] ) {
		$detail = __( 'Room to spare. PHP keeps a ready-to-run copy of each file here, so pages load without preparing every file again.', 'mankai-crm' );
		if ( $room['strings_full'] && $room['strings_mb'] < 32 ) {
			/* translators: %s: megabytes the text buffer has now. */
			$detail .= ' ' . sprintf( __( 'One smaller setting is at its limit: opcache.interned_strings_buffer is full at %s MB, and 32 would fit this site.', 'mankai-crm' ), (string) $room['strings_mb'] );
		}
		/* translators: %s: how much of the cache is in use, e.g. "75 of 128 MB". */
		return array( MANKAI_HEALTH_OK, sprintf( __( '%s used', 'mankai-crm' ), $size ), $detail );
	}

	if ( 'full' === $room['state'] ) {
		/* translators: %s: how much of the cache is in use, e.g. "128 of 128 MB". */
		$value  = sprintf( __( 'full (%s)', 'mankai-crm' ), $size );
		$detail = __( 'On this server that space is full, so files that do not fit are prepared again on every page and the whole site gets slower.', 'mankai-crm' );
		/* translators: %s: a whole percentage, e.g. "2". */
		$detail .= ' ' . sprintf( __( 'Since PHP last started, %s%% of file loads found a ready copy.', 'mankai-crm' ), (string) $room['hit_rate'] );
	} elseif ( 'overflowed' === $room['state'] ) {
		/* translators: %s: how much of the cache is in use, e.g. "90 of 128 MB". */
		$value = sprintf( __( 'too small (%s)', 'mankai-crm' ), $size );
		/* translators: %s: how many times the cache ran out of room. */
		$detail = sprintf( __( 'On this server that space has run out of room and been emptied since PHP last started (times: %s), so it is too small for this site.', 'mankai-crm' ), mankai_portal_health_number( $room['restarts'] ) );
	} else {
		/* translators: %s: how much of the cache is in use, e.g. "119 of 128 MB". */
		$value  = sprintf( __( 'almost full (%s)', 'mankai-crm' ), $size );
		$detail = __( 'On this server that space is almost full. Once it fills, files that do not fit are prepared again on every page and the whole site gets slower.', 'mankai-crm' );
	}

	return array( MANKAI_HEALTH_WARN, $value, $intro . ' ' . $detail . ' ' . implode( ' ', mankai_portal_health_opcache_room_asks( $room ) ) );
}

/**
 * What to ask the host for when the cache is short of room, one sentence per setting.
 *
 * @param array $room mankai_portal_health_opcache_room_figures().
 * @return string[]
 */
function mankai_portal_health_opcache_room_asks( array $room ) {
	$asks = array();
	if ( $room['memory_short'] ) {
		/* translators: 1: recommended megabytes, 2: megabytes set now. */
		$asks[] = sprintf( __( 'Ask your host to set opcache.memory_consumption to %1$s (it is %2$s now).', 'mankai-crm' ), (string) max( 256, 2 * $room['memory_mb'] ), (string) $room['memory_mb'] );
	}
	if ( $room['slots_short'] ) {
		/* translators: 1: recommended number of files, 2: number of files set now. */
		$asks[] = sprintf( __( 'Ask your host to set opcache.max_accelerated_files to %1$s (it is %2$s now).', 'mankai-crm' ), (string) max( 20000, 2 * $room['max_files'] ), (string) $room['max_files'] );
	}
	if ( $room['strings_full'] && $room['strings_mb'] < 32 ) {
		/* translators: %s: megabytes the text buffer has now. */
		$asks[] = sprintf( __( 'Ask for opcache.interned_strings_buffer = 32 as well (it is %s now and full).', 'mankai-crm' ), (string) $room['strings_mb'] );
	}
	$asks[] = __( 'Other sites and plugins on the same hosting account may share this space.', 'mankai-crm' );
	return $asks;
}

/**
 * The OPcache figures the room check decides on: how much memory and how many file slots are in use,
 * which of the two is short, the state that follows ('ok', 'almost', 'overflowed' or 'full'), whether
 * the text buffer is full, and the share of file loads that found a ready copy.
 *
 * @param array $status opcache_get_status( false ) of a cache that is on.
 * @param array $ini    The server's settings (mankai_portal_health_opcache_ini()).
 * @return array{state:string,memory_short:bool,slots_short:bool,used_mb:int,total_mb:int,memory_mb:int,keys:int,slots:int,max_files:int,restarts:int,strings_full:bool,strings_mb:int,hit_rate:int}
 */
function mankai_portal_health_opcache_room_figures( array $status, array $ini ) {
	$memory  = (array) ( $status['memory_usage'] ?? array() );
	$stats   = (array) ( $status['opcache_statistics'] ?? array() );
	$strings = (array) ( $status['interned_strings_usage'] ?? array() );
	$buffer  = (int) ( $strings['buffer_size'] ?? 0 );
	$free    = (int) ( $memory['free_memory'] ?? 0 );
	$used    = (int) ( $memory['used_memory'] ?? 0 ) + (int) ( $memory['wasted_memory'] ?? 0 );
	$total   = $used + $free;
	$keys    = (int) ( $stats['num_cached_keys'] ?? 0 );
	$slots   = (int) ( $stats['max_cached_keys'] ?? 0 );
	$oom     = (int) ( $stats['oom_restarts'] ?? 0 );
	$hash    = (int) ( $stats['hash_restarts'] ?? 0 );
	$full    = ! empty( $status['cache_full'] );

	// Short of file slots: nine in ten are taken, or the cache was emptied because they ran out.
	$slots_short = $hash > 0 || ( $slots > 0 && $keys >= 0.9 * $slots );
	// Short of memory: under a tenth is free, it was emptied for lack of memory, or it is full with slots to spare.
	$memory_short = $oom > 0 || ( $total > 0 && $free < 0.1 * $total ) || ( $full && ! $slots_short );

	$state = 'ok';
	if ( $full ) {
		$state = 'full';
	} elseif ( $oom + $hash > 0 ) {
		$state = 'overflowed';
	} elseif ( $memory_short || $slots_short ) {
		$state = 'almost';
	}

	$total_mb   = (int) round( $total / 1048576 );
	$memory_mb  = (int) ( $ini['memory_consumption'] ?? 0 );
	$max_files  = (int) ( $ini['max_accelerated_files'] ?? 0 );
	$strings_mb = (int) ( $ini['interned_strings_buffer'] ?? 0 );

	return array(
		'state'        => $state,
		'memory_short' => $memory_short,
		'slots_short'  => $slots_short,
		'used_mb'      => (int) round( $used / 1048576 ),
		'total_mb'     => $total_mb,
		'memory_mb'    => $memory_mb > 0 ? $memory_mb : $total_mb,
		'keys'         => $keys,
		'slots'        => $slots,
		'max_files'    => $max_files > 0 ? $max_files : $slots,
		'restarts'     => $oom + $hash,
		// Full: under a twentieth of the text buffer is free.
		'strings_full' => $buffer > 0 && (int) ( $strings['free_memory'] ?? 0 ) < 0.05 * $buffer,
		'strings_mb'   => $strings_mb > 0 ? $strings_mb : (int) round( $buffer / 1048576 ),
		'hit_rate'     => (int) floor( (float) ( $stats['opcache_hit_rate'] ?? 0 ) ),
	);
}

/**
 * OPcache age: how long PHP has kept its ready copies, how often it found one, and whether a copy on disk
 * survives a restart. Informational (never warns): it is what a host needs to hear when the first visit
 * after a quiet spell is slow. No row when the cache is off or cannot be read; the size row says so.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}|null
 */
function mankai_portal_health_check_opcache_age() {
	$installed = function_exists( 'opcache_get_status' );
	// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- opcache_get_status() raises a warning, not false alone, when the host restricts the API.
	$status = $installed ? @opcache_get_status( false ) : false;
	if ( ! is_array( $status ) || empty( $status['opcache_enabled'] ) ) {
		return null;
	}
	return mankai_portal_health_check(
		'opcache_age',
		__( 'OPcache age', 'mankai-crm' ),
		'environment',
		static function () use ( $status, $installed ) {
			return mankai_portal_health_opcache_age_result( $status, mankai_portal_health_opcache_ini( $installed ), time() );
		}
	);
}

/**
 * What the OPcache figures say about how long the cache has lasted. Pure, so made-up figures can test it.
 *
 * @param array $status opcache_get_status( false ) of a cache that is on.
 * @param array $ini    The server's settings (mankai_portal_health_opcache_ini()).
 * @param int   $now    The time now, as a Unix timestamp.
 * @return array{0:string,1:string,2:string} Status, value, detail.
 */
function mankai_portal_health_opcache_age_result( array $status, array $ini, $now ) {
	$stats = (array) ( $status['opcache_statistics'] ?? array() );
	$since = max( (int) ( $stats['start_time'] ?? 0 ), (int) ( $stats['last_restart_time'] ?? 0 ) );
	if ( $since <= 0 || $since > $now ) {
		return array( MANKAI_HEALTH_OK, __( 'not known', 'mankai-crm' ), '' );
	}
	$hours = (int) floor( ( $now - $since ) / 3600 );
	/* translators: %s: a whole number of hours. */
	$value = function_exists( 'human_time_diff' ) ? (string) human_time_diff( $since, $now ) : sprintf( __( '%s hours', 'mankai-crm' ), (string) $hours );

	$detail = __( 'How long PHP has kept its ready-to-run copies. Each time the host restarts PHP or empties this cache, the first visit to each kind of page prepares every file again and takes noticeably longer.', 'mankai-crm' );
	/* translators: %s: a whole percentage, e.g. "99". */
	$detail .= ' ' . sprintf( __( 'Since then %s%% of file loads found a ready copy.', 'mankai-crm' ), (string) (int) floor( (float) ( $stats['opcache_hit_rate'] ?? 0 ) ) );
	$detail .= ' ' . ( '' !== trim( (string) ( $ini['file_cache'] ?? '' ) )
		? __( 'A copy on disk that survives a restart (opcache.file_cache) is set on this server.', 'mankai-crm' )
		: __( 'A copy on disk that survives a restart (opcache.file_cache) is not set on this server; a host can turn it on.', 'mankai-crm' ) );

	return array( MANKAI_HEALTH_OK, $value, $detail );
}

/**
 * A whole number the way the site writes numbers (1,234), for System Health values.
 *
 * @param int $number Number.
 * @return string
 */
function mankai_portal_health_number( $number ) {
	return function_exists( 'number_format_i18n' ) ? (string) number_format_i18n( (int) $number ) : (string) (int) $number;
}

/**
 * PHP memory limit: warns below 128M.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_memory_limit() {
	return mankai_portal_health_check(
		'memory_limit',
		__( 'PHP memory limit', 'mankai-crm' ),
		'environment',
		static function () {
			$raw   = (string) ini_get( 'memory_limit' );
			$bytes = mankai_portal_health_bytes_from_ini( $raw );
			if ( $bytes > 0 && $bytes < 128 * 1024 * 1024 ) {
				return array( MANKAI_HEALTH_WARN, $raw, __( '256M+ is recommended for galleries and PDF generation.', 'mankai-crm' ) );
			}
			return array( MANKAI_HEALTH_OK, $raw, '' );
		}
	);
}

/**
 * Core plugin files: fails when a required plugin file is missing (a half-finished
 * deploy).
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_core_files() {
	return mankai_portal_health_check(
		'core_files',
		__( 'Core plugin files', 'mankai-crm' ),
		'filesystem',
		static function () {
			if ( ! defined( 'MANKAI_PORTAL_DIR' ) ) {
				return array( MANKAI_HEALTH_FAIL, __( 'MANKAI_PORTAL_DIR undefined', 'mankai-crm' ), __( 'Plugin did not bootstrap.', 'mankai-crm' ) );
			}
			$dir = trailingslashit( MANKAI_PORTAL_DIR );
			if ( ! is_readable( $dir ) ) {
				return array( MANKAI_HEALTH_FAIL, __( 'plugin dir unreadable', 'mankai-crm' ), $dir );
			}
			$required = mankai_portal_health_required_core_files();
			$missing  = array();
			foreach ( $required as $rel ) {
				if ( ! file_exists( $dir . $rel ) ) {
					$missing[] = $rel;
				}
			}
			if ( $missing ) {
				return array(
					MANKAI_HEALTH_FAIL,
					/* translators: %d: number of missing files. */
					sprintf( _n( '%d file missing', '%d files missing', count( $missing ), 'mankai-crm' ), count( $missing ) ),
					__( 'Likely a half-finished deploy. Missing: ', 'mankai-crm' ) . implode( ', ', $missing ),
				);
			}
			/* translators: %d: number of required files. */
			return array( MANKAI_HEALTH_OK, sprintf( __( 'all %d present', 'mankai-crm' ), count( $required ) ), '' );
		}
	);
}

/**
 * Uploads directory: fails when the uploads directory reports an error or cannot be
 * written.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_uploads_writable() {
	return mankai_portal_health_check(
		'uploads_writable',
		__( 'Uploads directory', 'mankai-crm' ),
		'filesystem',
		static function () {
			$uploads = wp_get_upload_dir();
			if ( ! empty( $uploads['error'] ) ) {
				return array( MANKAI_HEALTH_FAIL, __( 'error', 'mankai-crm' ), (string) $uploads['error'] );
			}
			$base = $uploads['basedir'] ?? '';
			if ( '' === $base || ! wp_is_writable( $base ) ) {
				return array( MANKAI_HEALTH_FAIL, __( 'not writable', 'mankai-crm' ), $base );
			}
			return array( MANKAI_HEALTH_OK, __( 'writable', 'mankai-crm' ), $base );
		}
	);
}

/**
 * Gallery uploads: photos and videos are staged in private gallery storage ({storage}/.tmp) while
 * they upload, big ones in pieces, so adding files to a gallery fails while that folder is missing
 * or can't be written to. (Clients' Download all streams its ZIP and needs no folder.)
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_gallery_upload_storage() {
	return mankai_portal_health_check(
		'gallery_upload_storage',
		__( 'Gallery uploads', 'mankai-crm' ),
		'filesystem',
		static function () {
			$dir = function_exists( 'mankai_gallery_ingest_tmp_dir' ) ? mankai_gallery_ingest_tmp_dir() : '';
			if ( '' === $dir || ! wp_is_writable( $dir ) ) {
				$root = function_exists( 'mankai_gallery_storage_root' ) ? (string) mankai_gallery_storage_root() : '';
				/* translators: %s: folder path */
				$detail = '' !== $root ? sprintf( __( 'Adding photos and videos to galleries needs this private folder to be writable: %s', 'mankai-crm' ), mankai_private_media_masked_path( $root . '/.tmp' ) ) : __( 'Adding photos and videos to galleries needs private gallery storage, and there is none.', 'mankai-crm' );
				return array( MANKAI_HEALTH_FAIL, __( 'not writable', 'mankai-crm' ), $detail );
			}
			return array( MANKAI_HEALTH_OK, __( 'ready', 'mankai-crm' ), mankai_private_media_masked_path( $dir ) );
		}
	);
}

/**
 * Permalink structure: fails on Plain permalinks, which client and public routes
 * cannot use.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_permalinks() {
	return mankai_portal_health_check(
		'permalinks',
		__( 'Permalink structure', 'mankai-crm' ),
		'routing',
		static function () {
			$structure = (string) get_option( 'permalink_structure', '' );
			if ( '' === $structure ) {
				return array(
					MANKAI_HEALTH_FAIL,
					__( 'Plain', 'mankai-crm' ),
					__( 'Client and public routes (/account/) need pretty permalinks. Staff uses admin.php and does not. Settings → Permalinks → any non-Plain option. Do not switch to Plain.', 'mankai-crm' ),
				);
			}
			return array( MANKAI_HEALTH_OK, __( 'pretty', 'mankai-crm' ), $structure );
		}
	);
}

/**
 * Staff leftover bookmarks: see mankai_portal_health_staff_leftover_route_result().
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_mkportal_rewrite() {
	return mankai_portal_health_check(
		'mkportal_rewrite',
		__( 'Staff leftover bookmarks', 'mankai-crm' ),
		'routing',
		static function () {
			return mankai_portal_health_staff_leftover_route_result();
		}
	);
}

/**
 * Leftover slug collision: warns when a published page or post uses the leftover
 * staff slug.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_mkportal_collision() {
	return mankai_portal_health_check(
		'mkportal_collision',
		__( 'Leftover slug collision', 'mankai-crm' ),
		'routing',
		static function () {
			$slug = defined( 'MANKAI_ADMIN_PORTAL_SLUG' ) ? (string) MANKAI_ADMIN_PORTAL_SLUG : '';
			if ( '' === $slug || ! function_exists( 'get_page_by_path' ) ) {
				return array( MANKAI_HEALTH_OK, __( 'no collision', 'mankai-crm' ), '' );
			}
			$page = get_page_by_path( $slug, OBJECT, array( 'page', 'post' ) );
			if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
				return array(
					MANKAI_HEALTH_WARN,
					/* translators: %d: page or post ID. */
					sprintf( __( 'page #%d uses this slug', 'mankai-crm' ), (int) $page->ID ),
					__( 'A published page shares the leftover staff slug. Old bookmarks still 301; do not delete that page automatically. Rename it only if leftover bookmarks miss the 301.', 'mankai-crm' ),
				);
			}
			return array( MANKAI_HEALTH_OK, __( 'no collision', 'mankai-crm' ), '' );
		}
	);
}

/**
 * Core stylesheets: fails when a core stylesheet file is missing, or is registered
 * with a broken src. A handle registered with a src of false on purpose (WordPress's
 * form for a handle that only carries dependencies, such as cp-portal-admin while the
 * staff CSS bundles carry its rules) is fine.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_core_styles() {
	return mankai_portal_health_check(
		'core_styles',
		__( 'Core stylesheets', 'mankai-crm' ),
		'assets',
		static function () {
			if ( ! defined( 'MANKAI_PORTAL_DIR' ) ) {
				return array( MANKAI_HEALTH_FAIL, __( 'MANKAI_PORTAL_DIR undefined', 'mankai-crm' ), '' );
			}
			$dir = trailingslashit( MANKAI_PORTAL_DIR );
			// handle => file on disk.
			$map     = array(
				'mankai-portal-shared' => 'assets/css/shared.css',
				'mankai-portal-admin'  => 'assets/css/admin.css',
				'mankai-staff-base'    => 'assets/css/shell/staff-base.css',
			);
			$missing = array();
			$bad_src = array();
			$styles  = wp_styles();
			foreach ( $map as $handle => $rel ) {
				if ( ! file_exists( $dir . $rel ) ) {
					$missing[] = $rel;
					continue;
				}
				// If registered in this context, validate the src: a file address, or false for a dependency-only handle.
				if ( $styles instanceof WP_Styles && isset( $styles->registered[ $handle ] ) ) {
					$src = $styles->registered[ $handle ]->src;
					if ( false !== $src && ( ! is_string( $src ) || '' === trim( $src ) ) ) {
						$bad_src[] = $handle;
					}
				}
			}
			if ( $missing ) {
				return array(
					MANKAI_HEALTH_FAIL,
					/* translators: %d: number of missing stylesheet files. */
					sprintf( _n( '%d file missing', '%d files missing', count( $missing ), 'mankai-crm' ), count( $missing ) ),
					implode( ', ', $missing ),
				);
			}
			if ( $bad_src ) {
				return array( MANKAI_HEALTH_FAIL, __( 'invalid src', 'mankai-crm' ), implode( ', ', $bad_src ) );
			}
			return array( MANKAI_HEALTH_OK, __( 'present', 'mankai-crm' ), '' );
		}
	);
}

/**
 * Stylesheet dependency integrity: fails when a critical portal stylesheet depends
 * on an external font stylesheet that a theme or optimizer may dequeue.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_style_dep_integrity() {
	return mankai_portal_health_check(
		'style_dep_integrity',
		__( 'Stylesheet dependency integrity', 'mankai-crm' ),
		'assets',
		static function () {
			$styles = wp_styles();
			if ( ! ( $styles instanceof WP_Styles ) || empty( $styles->registered ) ) {
				return array(
					MANKAI_HEALTH_OK,
					__( 'not registered in this context', 'mankai-crm' ),
					__( 'Open this page from inside the portal to validate live dependencies.', 'mankai-crm' ),
				);
			}

			// Identify "fragile" handles: external font / CDN stylesheets that a theme,
			// SEO or performance layer may dequeue. If a CRITICAL portal handle hard-depends
			// on one of these, dequeuing it silently drops the whole admin CSS cascade.
			$fragile = array();
			foreach ( $styles->registered as $handle => $obj ) {
				$src = isset( $obj->src ) ? (string) $obj->src : '';
				if ( false !== strpos( $handle, 'google-font' )
				|| false !== strpos( $src, 'fonts.googleapis.com' )
				|| false !== strpos( $src, 'fonts.gstatic.com' ) ) {
					$fragile[ $handle ] = true;
				}
			}
			if ( empty( $fragile ) ) {
				return array( MANKAI_HEALTH_OK, __( 'clean', 'mankai-crm' ), '' );
			}

			$critical_prefixes = array(
				'mankai-portal-shared',
				'mankai-portal-admin',
				'mankai-admin-portal-shell',
				'mankai-foundation-',
				'mankai-components-',
				'mankai-shell-',
				'mankai-surfaces-',
				'mankai-popups-',
				'mankai-portal-desktop-',
			);
			$offenders         = array();
			foreach ( $styles->registered as $handle => $obj ) {
				$is_critical = false;
				foreach ( $critical_prefixes as $prefix ) {
					if ( 0 === strpos( $handle, $prefix ) ) {
						$is_critical = true;
						break;
					}
				}
				if ( ! $is_critical ) {
					continue;
				}
				foreach ( (array) $obj->deps as $dep ) {
					if ( isset( $fragile[ $dep ] ) ) {
						$offenders[] = $handle . ' → ' . $dep;
					}
				}
			}
			if ( $offenders ) {
				return array(
					MANKAI_HEALTH_FAIL,
					/* translators: %d: number of fragile stylesheet dependencies. */
					sprintf( _n( '%d fragile dependency', '%d fragile dependencies', count( $offenders ), 'mankai-crm' ), count( $offenders ) ),
					__( 'A critical stylesheet depends on an external/Google-Fonts handle; dequeuing it would drop the admin bundle. Remove the dependency: ', 'mankai-crm' ) . implode( '; ', $offenders ),
				);
			}
			return array( MANKAI_HEALTH_OK, __( 'clean', 'mankai-crm' ), '' );
		}
	);
}

/**
 * Asset safe-mode: warns when the admin CSS bundle had to be recovered by safe-mode.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_asset_safe_mode() {
	return mankai_portal_health_check(
		'asset_safe_mode',
		__( 'Asset safe-mode', 'mankai-crm' ),
		'assets',
		static function () {
			$ts = get_option( 'mankai_portal_asset_safe_mode_last', '' );
			if ( '' === (string) $ts ) {
				return array( MANKAI_HEALTH_OK, __( 'not triggered', 'mankai-crm' ), __( 'The core stylesheet bundle loaded normally on the last portal render.', 'mankai-crm' ) );
			}
			$when = gmdate( 'Y-m-d H:i:s', (int) $ts ) . ' UTC';
			return array(
				MANKAI_HEALTH_WARN,
				__( 'triggered', 'mankai-crm' ),
				sprintf(
					/* translators: %s: date/time */
					__( 'The admin CSS bundle was stripped and recovered via safe-mode (since %s). Something is dequeuing portal styles - check recently changed plugins/themes.', 'mankai-crm' ),
					$when
				),
			);
		}
	);
}

/**
 * Why the plugin's copies of its styles and scripts are not in use, in plain words (empty when they are, or when the
 * set for this version is still being made).
 *
 * @return string
 */
function mankai_portal_health_static_mirror_reason() {
	if ( ! mankai_static_mirror_enabled() ) {
		return __( 'They are switched off by a setting in wp-config.php or by another plugin.', 'mankai-crm' );
	}
	$state = get_option( 'mankai_static_mirror', array() );
	if ( ! is_array( $state ) || ( $state['key'] ?? '' ) !== mankai_static_mirror_key() || ! empty( $state['ok'] ) ) {
		return '';
	}
	$reasons = array(
		'folder'  => __( 'The uploads folder cannot be written to.', 'mankai-crm' ),
		'request' => __( 'The site could not ask itself for a file in the uploads folder (a firewall, a password on the site, or a host that blocks requests to itself).', 'mankai-crm' ),
		'status'  => __( 'The host refuses to serve files from the uploads folder.', 'mankai-crm' ),
		'content' => __( 'The host answered a request for a file in the uploads folder with something else.', 'mankai-crm' ),
		'type'    => __( 'The host serves style and script files in the uploads folder as the wrong kind of file.', 'mankai-crm' ),
	);
	$why     = (string) ( $state['why'] ?? '' );
	return $reasons[ $why ] ?? __( 'The check of the uploads folder did not pass.', 'mankai-crm' );
}

/**
 * Copies of styles and scripts: after an update, browsers behind a cache that ignores the query string keep old
 * styles unless the plugin's copies (named by content) are in use.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}
 */
function mankai_portal_health_check_static_mirror() {
	return mankai_portal_health_check(
		'static_mirror',
		__( 'Styles after an update', 'mankai-crm' ),
		'assets',
		static function () {
			$reason = mankai_portal_health_static_mirror_reason();
			if ( '' === $reason ) {
				return array( MANKAI_HEALTH_OK, __( 'up to date after every update', 'mankai-crm' ), '' );
			}
			return array(
				MANKAI_HEALTH_WARN,
				__( 'may be old after an update', 'mankai-crm' ),
				$reason . ' ' . __( 'After an update, browsers may keep old styles until the cache at your host is cleared.', 'mankai-crm' ),
			);
		}
	);
}
