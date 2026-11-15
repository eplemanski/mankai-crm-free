<?php
/**
 * Freemius local testing notes (do not put production secrets in the plugin).
 *
 * Product public credentials are hardcoded in freemius-bootstrap.php (Freemius
 * standard). For local/sandbox testing, add these to wp-config.php ABOVE
 * "That's all, stop editing!":
 *
 *   define( 'WP_FS__DEV_MODE', true );
 *   define( 'WP_FS__SKIP_EMAIL_ACTIVATION', true );
 *   define( 'WP_FS__mankai-crm_SECRET_KEY', 'sk_…' ); // from Freemius dashboard
 *
 * Copying this file to freemius-config.php is optional and not required when
 * using wp-config constants.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
