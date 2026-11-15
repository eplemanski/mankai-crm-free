<?php
/**
 * What one page build works out once: the registered screens and the resource map.
 *
 * Both are the answer of a filter that every screen's registration file hooks, and the boot data asks for them once per
 * screen and per operation (mankai_app_screens(), mankai_app_resources()): about two hundred times for the 80 screens,
 * each time running the filter and hashing the whole list. Inside one memo window the first answer is kept and handed
 * back, so a page's boot data and the table of screens are made from one reading. The window is opened by the code that
 * builds them (mankai_app_with_memo()); outside a window nothing is kept, so a test or a request that changes a filter
 * between two questions always gets the new answer.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs a function with the memo window open (one already open is used as it is).
 *
 * @param callable $run What to run.
 * @return mixed What it returns.
 */
function mankai_app_with_memo( callable $run ) {
	if ( isset( $GLOBALS['mankai_app_memo'] ) ) {
		return $run();
	}
	$GLOBALS['mankai_app_memo'] = array();
	try {
		return $run();
	} finally {
		unset( $GLOBALS['mankai_app_memo'] );
	}
}

/**
 * A value kept for the open memo window, made by `$make` the first time it is asked for.
 *
 * @param string   $name Which value.
 * @param callable $make Makes it.
 * @return mixed
 */
function mankai_app_memo( $name, callable $make ) {
	if ( ! isset( $GLOBALS['mankai_app_memo'] ) ) {
		return $make();
	}
	if ( ! array_key_exists( $name, $GLOBALS['mankai_app_memo'] ) ) {
		$GLOBALS['mankai_app_memo'][ $name ] = $make();
	}
	return $GLOBALS['mankai_app_memo'][ $name ];
}
