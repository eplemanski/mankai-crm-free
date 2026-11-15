<?php
/**
 * Guided chat: loads its files.
 *
 * Data layer first (plain functions, no output, reusable by anything that wants to answer from the studio's real
 * setup), then the visitor session, the hold and the conversation steps, then the topics and the routes.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_gchat_files = array(
	'settings.php',
	'wording.php',
	'wording-presets.php',
	'assistant.php',
	'data-studio.php',
	'data-packages.php',
	'data-policy.php',
	'data-dates.php',
	'session.php',
	'hold.php',
	'conversation.php',
	'live-handoff.php',
	'request-beacon.php',
	'live-lines.php',
	'topics.php',
	'rest.php',
	'widget-bridge.php',
	'booking-link.php',
);
foreach ( $mankai_gchat_files as $mankai_gchat_file ) {
	require_once __DIR__ . '/' . $mankai_gchat_file;
}
unset( $mankai_gchat_files, $mankai_gchat_file );
