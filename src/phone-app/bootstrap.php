<?php
/**
 * The staff phone app's services, loaded on every request like the rest of the plugin.
 *
 * The phone app is the staff CRM drawn for a phone (src/mobile/, loaded by src/shell/mobile-surface.php when a
 * page is on the phone surface) and, when it is installed as an app on a phone or a computer, these parts:
 *  - phone-login/: an installed app's login lasts 90 days and renews itself; "Sign out of other devices".
 *  - phone-nonces/: a phone page that stays open for days gets fresh nonces instead of failing its saves.
 *  - push/: notifications to the devices a staff member turned them on for (encrypted Web Push).
 *  - offline/: phone pages saved ahead, so the app opens without a connection.
 *  - install-prompt/: the one-time offer to install the CRM as an app.
 *  - privacy/: the notification devices in WordPress's Export and Erase Personal Data tools.
 *
 * Each part's file-level code only adds hooks, and nothing here checks for an add-on. The parts load in the order
 * they always have; the calls between them (the login and push files use each other's functions) run later, from
 * hooks, when every part is loaded.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/allowed-html.php';

foreach ( array( 'phone-login', 'phone-nonces', 'push', 'offline', 'install-prompt' ) as $mankai_phone_app_part ) {
	require_once __DIR__ . '/' . $mankai_phone_app_part . '/bootstrap.php';
}
unset( $mankai_phone_app_part );

require_once __DIR__ . '/privacy/register.php';
