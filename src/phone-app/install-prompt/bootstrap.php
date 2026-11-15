<?php
/**
 * Install prompt: asks staff, on a phone and on a desktop, whether to install the CRM as an app, and installs it
 * in one tap where the browser allows.
 *
 * Loaded by src/phone-app/bootstrap.php. The staff manifest the browser installs from is served by
 * src/shell/pwa-registration.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/prompt.php';
