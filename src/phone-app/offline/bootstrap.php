<?php
/**
 * Offline phone pages: the header that marks a phone page the service worker may keep (page-header.php) and the
 * pages saved ahead for the phone app (pack.php).
 *
 * Loaded by src/phone-app/bootstrap.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/page-header.php';
require_once __DIR__ . '/pack.php';
