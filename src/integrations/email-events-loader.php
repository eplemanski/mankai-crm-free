<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Email events module loader (compatibility-preserving).

$mankai_portal_email_events_candidates = array(
	( defined( 'MANKAI_PORTAL_DIR' ) ? trailingslashit( MANKAI_PORTAL_DIR ) : dirname( __DIR__, 2 ) . '/' ) . 'mankai-crm-email-events.php',
	dirname( __DIR__, 2 ) . '/mankai-crm-email-events.php',
);

foreach ( $mankai_portal_email_events_candidates as $mankai_portal_email_events_module ) {
	if ( file_exists( $mankai_portal_email_events_module ) ) {
		require_once $mankai_portal_email_events_module;
		break;
	}
}
