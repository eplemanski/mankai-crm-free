<?php
/**
 * Moves the phone app's push cron events to their new hook names, once.
 *
 * The three events (the notification drain, the minute sweep and the reminders) were called cp_portal_pro_push_*,
 * then mankai_portal_pro_push_*; they are mankai_phone_push_* now, because the phone app is part of the core plugin. A
 * site that updates still holds the old events in its cron list, and WordPress would never run them again, so no
 * notification would be sent until the events were scheduled again. Each old event is given the new hook name with
 * the same time, the same repeat schedule and the same arguments, so the notifications carry on where they were.
 * An event the new hook already has (scheduled before the move ran) keeps its place and the old one is dropped.
 *
 * Runs once per site (the option below), from the first request after the update, before the files that schedule the
 * new events (init, priority 1; they run at priority 10). A new site has nothing to move and is marked at once.
 *
 * Loaded by src/phone-app/push/bootstrap.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option that holds the day the move ran. */
if ( ! defined( 'MANKAI_PHONE_PUSH_CRON_RENAMED_OPTION' ) ) {
	define( 'MANKAI_PHONE_PUSH_CRON_RENAMED_OPTION', 'mankai_phone_push_cron_renamed' );
}

/**
 * The old hook names of the phone app's push events, each with the name it has now.
 *
 * @return array<string,string>
 */
function mankai_phone_push_cron_old_hooks() {
	$new = array(
		'drain'     => 'mankai_phone_push_drain',
		'sweep'     => 'mankai_phone_push_sweep',
		'reminders' => 'mankai_phone_push_reminders',
	);
	$out = array();
	foreach ( $new as $part => $hook ) {
		$out[ 'cp_portal_pro_push_' . $part ]     = $hook;
		$out[ 'mankai_portal_pro_push_' . $part ] = $hook;
	}
	return $out;
}

/**
 * Give each old push event the new hook name, keeping its time, schedule and arguments. Returns events moved.
 *
 * @return int
 */
function mankai_phone_push_cron_rename_events() {
	$crons = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
	if ( ! is_array( $crons ) || ! $crons ) {
		return 0;
	}
	$names = mankai_phone_push_cron_old_hooks();

	// What the new hooks already hold: a repeating event is one per hook and arguments, a single event one per time too.
	$held = array();
	foreach ( $crons as $time => $events ) {
		foreach ( (array) $events as $hook => $by_key ) {
			if ( ! in_array( $hook, $names, true ) ) {
				continue;
			}
			foreach ( (array) $by_key as $key => $event ) {
				$held[ $hook . '|' . $key ]               = true;
				$held[ $time . '|' . $hook . '|' . $key ] = true;
			}
		}
	}

	$moved = 0;
	foreach ( $crons as $time => $events ) {
		foreach ( (array) $events as $hook => $by_key ) {
			if ( ! isset( $names[ $hook ] ) ) {
				continue;
			}
			$new_hook = $names[ $hook ];
			foreach ( (array) $by_key as $key => $event ) {
				unset( $crons[ $time ][ $hook ][ $key ] );
				++$moved;
				$repeats = is_array( $event ) && ! empty( $event['schedule'] );
				$id      = $repeats ? $new_hook . '|' . $key : $time . '|' . $new_hook . '|' . $key;
				if ( isset( $held[ $id ] ) ) {
					continue;
				}
				$held[ $id ]                         = true;
				$crons[ $time ][ $new_hook ][ $key ] = $event;
			}
			if ( empty( $crons[ $time ][ $hook ] ) ) {
				unset( $crons[ $time ][ $hook ] );
			}
		}
		if ( empty( $crons[ $time ] ) ) {
			unset( $crons[ $time ] );
		}
	}
	if ( $moved ) {
		ksort( $crons );
		_set_cron_array( $crons );
	}
	return $moved;
}

/**
 * The one-time move: runs on the first request after the update and does nothing after that.
 *
 * @return int Events moved this request (0 when there were none, or it had run before).
 */
function mankai_phone_push_cron_rename() {
	if ( get_option( MANKAI_PHONE_PUSH_CRON_RENAMED_OPTION ) ) {
		return 0;
	}
	$moved = mankai_phone_push_cron_rename_events();
	update_option( MANKAI_PHONE_PUSH_CRON_RENAMED_OPTION, gmdate( 'Y-m-d' ) );
	return $moved;
}

add_action( 'init', 'mankai_phone_push_cron_rename', 1 );
