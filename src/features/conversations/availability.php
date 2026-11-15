<?php
/**
 * Studio availability for the public chat widget.
 *
 * Business hours are NOT configured here. They are the calendar's weekday
 * availability rows (mankai_cal_get_available_days / mankai_cal_get_hours_for_day) — the
 * same schedule that governs booking — so a studio sets its hours in exactly one
 * place. This file only answers "is that schedule open right now?" and hands the
 * widget an away message when it is not.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Minutes-since-midnight for an 'HH:MM' / 'HH:MM:SS' clock string.
 *
 * @param string $clock Clock string.
 * @return int|null Null when unparseable.
 */
function mankai_conv_availability_minutes( $clock ) {
	$clock = trim( (string) $clock );
	if ( ! preg_match( '/^(\d{1,2}):(\d{2})/', $clock, $m ) ) {
		return null;
	}
	$hours   = (int) $m[1];
	$minutes = (int) $m[2];
	if ( $hours > 23 || $minutes > 59 ) {
		return null;
	}
	return ( $hours * 60 ) + $minutes;
}

/**
 * Whether the studio's calendar schedule is open at this moment.
 *
 * Fails OPEN: when the calendar module is absent or its data is unreadable this
 * returns true, because wrongly telling a visitor "we're closed" costs more than
 * simply not showing the away message.
 *
 * @return bool
 */
function mankai_conv_within_business_hours() {
	if ( ! function_exists( 'mankai_cal_get_available_days' ) || ! function_exists( 'mankai_cal_get_hours_for_day' ) ) {
		return true;
	}

	// Site-local, not UTC: business hours are wall-clock hours where the studio is.
	$today = strtolower( (string) current_time( 'l' ) );
	$now   = mankai_conv_availability_minutes( (string) current_time( 'H:i' ) );
	if ( null === $now ) {
		return true;
	}

	$open_days = mankai_cal_get_available_days();
	if ( ! is_array( $open_days ) || empty( $open_days ) ) {
		return true;
	}

	$open_days = array_map( 'strtolower', array_map( 'strval', $open_days ) );
	if ( ! in_array( $today, $open_days, true ) ) {
		return false;
	}

	/*
	 * mankai_cal_get_hours_for_day() falls back to 09:00–17:00 for a day with no row,
	 * so the open-day check above has to happen first — on its own it would report
	 * every day as a 9-to-5.
	 */
	$hours = mankai_cal_get_hours_for_day( $today );
	if ( ! is_array( $hours ) ) {
		return true;
	}

	$start = mankai_conv_availability_minutes( $hours['start_time'] ?? '' );
	$end   = mankai_conv_availability_minutes( $hours['end_time'] ?? '' );
	if ( null === $start || null === $end || $end <= $start ) {
		return true;
	}

	return $now >= $start && $now < $end;
}

/**
 * The away message shown when the schedule is closed.
 *
 * @return string Empty when the away message is switched off.
 */
function mankai_conv_away_message() {
	$settings = function_exists( 'mankai_conv_get_settings' ) ? mankai_conv_get_settings() : array();

	if ( array_key_exists( 'away_enabled', $settings ) && empty( $settings['away_enabled'] ) ) {
		return '';
	}

	$message = isset( $settings['away_message'] ) ? trim( (string) $settings['away_message'] ) : '';
	if ( '' === $message ) {
		$message = __( 'We are away right now. Leave a message and we will reply when we are back.', 'mankai-crm' );
	}

	return $message;
}

/**
 * Away-message payload for the widget, or an empty array while open.
 *
 * @return array{away:bool,message:string}
 */
function mankai_conv_availability_widget_state() {
	/**
	 * Filters whether the chat may show the away message right now.
	 *
	 * @param bool $show True unless something says a person is here (the guided chat's live handoff).
	 */
	if ( mankai_conv_within_business_hours() || ! apply_filters( 'mankai_conv_show_away', true ) ) {
		return array(
			'away'    => false,
			'message' => '',
		);
	}

	$message = mankai_conv_away_message();
	if ( '' === $message ) {
		return array(
			'away'    => false,
			'message' => '',
		);
	}

	return array(
		'away'    => true,
		'message' => $message,
	);
}
