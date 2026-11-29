<?php
/**
 * Consent and suppression: loads its files.
 *
 * Core, not staff-only: mankai_mail() asks the suppression list before every send (on public requests and in cron
 * too), and the unsubscribe link is answered for people who are not signed in. Nothing here touches the database
 * until something is recorded (schema.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach ( array( 'schema.php', 'consent.php', 'suppression.php', 'unsubscribe.php', 'staff-list.php' ) as $mankai_consent_file ) {
	require_once __DIR__ . '/' . $mankai_consent_file;
}
unset( $mankai_consent_file );
