<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues the main portal stylesheet, or prints it inline when the file is missing.
 *
 * @param string $style_handle Handle of the main portal stylesheet.
 * @return void
 */
function mankai_portal_enqueue_frontend_style( $style_handle ) {
	$style_rel     = 'assets/css/portal.css';
	$style_path    = trailingslashit( MANKAI_PORTAL_DIR ) . $style_rel;
	$style_url     = trailingslashit( MANKAI_PORTAL_URL ) . $style_rel;
	$style_version = mankai_portal_get_asset_version( $style_rel, MANKAI_PORTAL_VERSION );

	$style_deps = array( 'dashicons' );
	if ( function_exists( 'mankai_portal_enqueue_montserrat_google_font' ) ) {
		mankai_portal_enqueue_montserrat_google_font();
	}
	if ( file_exists( $style_path ) ) {
		wp_enqueue_style( $style_handle, $style_url, $style_deps, $style_version );
	} else {
		$css = mankai_portal_get_css();
		wp_register_style( $style_handle, false, $style_deps, $style_version );
		wp_enqueue_style( $style_handle );
		if ( '' !== trim( $css ) ) {
			wp_add_inline_style( $style_handle, $css );
		}
	}
	if ( function_exists( 'mankai_ui_person_avatar_enqueue_style' ) ) {
		mankai_ui_person_avatar_enqueue_style( array( $style_handle ) );
	}
}

/**
 * Enqueues the portal home and PWA stylesheets and the PWA sheets script.
 *
 * @param string $style_handle Handle of the main portal stylesheet.
 * @return void
 */
function mankai_portal_enqueue_home_pwa_assets( $style_handle ) {
	$home_css_rel  = 'assets/css/portal-home.css';
	$home_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . $home_css_rel;
	if ( file_exists( $home_css_path ) ) {
		wp_enqueue_style(
			'mankai-portal-home',
			trailingslashit( MANKAI_PORTAL_URL ) . $home_css_rel,
			array( $style_handle ),
			mankai_portal_get_asset_version( $home_css_rel, MANKAI_PORTAL_VERSION )
		);
	}

	$pwa_css_rel  = 'assets/css/portal-pwa.css';
	$pwa_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . $pwa_css_rel;
	if ( file_exists( $pwa_css_path ) ) {
		wp_enqueue_style(
			'mankai-portal-pwa',
			trailingslashit( MANKAI_PORTAL_URL ) . $pwa_css_rel,
			array( $style_handle, 'mankai-portal-home' ),
			mankai_portal_get_asset_version( $pwa_css_rel, MANKAI_PORTAL_VERSION )
		);
	}

	$pwa_js_rel  = 'assets/js/cp-portal-pwa-sheets.js';
	$pwa_js_path = trailingslashit( MANKAI_PORTAL_DIR ) . $pwa_js_rel;
	if ( file_exists( $pwa_js_path ) ) {
		wp_enqueue_script(
			'mankai-portal-pwa-sheets',
			trailingslashit( MANKAI_PORTAL_URL ) . $pwa_js_rel,
			array(),
			mankai_portal_get_asset_version( $pwa_js_rel, MANKAI_PORTAL_VERSION ),
			true
		);
		wp_localize_script(
			'mankai-portal-pwa-sheets',
			'mankaiPortalIllust',
			array(
				'offline'     => function_exists( 'mankai_illust_url' ) ? mankai_illust_url( 'offline-state' ) : '',
				'offlineCopy' => __( 'You appear to be offline. Changes will wait until you are back.', 'mankai-crm' ),
			)
		);
	}
}

/**
 * Enqueues the stylesheets of the session, print order, invoice and document pages.
 *
 * @param string $style_handle Handle of the main portal stylesheet.
 * @return void
 */
function mankai_portal_enqueue_record_page_styles( $style_handle ) {
	$sess_css_rel  = 'assets/css/portal-sessions.css';
	$sess_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . $sess_css_rel;
	if ( file_exists( $sess_css_path ) ) {
		wp_enqueue_style(
			'mankai-portal-sessions',
			trailingslashit( MANKAI_PORTAL_URL ) . $sess_css_rel,
			array( $style_handle, 'mankai-portal-home' ),
			mankai_portal_get_asset_version( $sess_css_rel, MANKAI_PORTAL_VERSION )
		);
	}

	$sv_css_rel  = 'assets/css/portal-session-view.css';
	$sv_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . $sv_css_rel;
	if ( file_exists( $sv_css_path ) ) {
		wp_enqueue_style(
			'mankai-portal-session-view',
			trailingslashit( MANKAI_PORTAL_URL ) . $sv_css_rel,
			array( $style_handle, 'mankai-portal-home' ),
			mankai_portal_get_asset_version( $sv_css_rel, MANKAI_PORTAL_VERSION )
		);
	}

	$po_css_rel  = 'assets/css/portal-print-orders.css';
	$po_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . $po_css_rel;
	if ( file_exists( $po_css_path ) ) {
		wp_enqueue_style(
			'mankai-portal-print-orders',
			trailingslashit( MANKAI_PORTAL_URL ) . $po_css_rel,
			array( $style_handle, 'mankai-portal-home' ),
			mankai_portal_get_asset_version( $po_css_rel, MANKAI_PORTAL_VERSION )
		);
	}

	$inv_css_rel  = 'assets/css/portal-invoices.css';
	$inv_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . $inv_css_rel;
	if ( file_exists( $inv_css_path ) ) {
		wp_enqueue_style(
			'mankai-portal-invoices',
			trailingslashit( MANKAI_PORTAL_URL ) . $inv_css_rel,
			array( $style_handle, 'mankai-portal-home' ),
			mankai_portal_get_asset_version( $inv_css_rel, MANKAI_PORTAL_VERSION )
		);
	}

	$iv_css_rel  = 'assets/css/portal-invoice-view.css';
	$iv_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . $iv_css_rel;
	if ( file_exists( $iv_css_path ) ) {
		wp_enqueue_style(
			'mankai-portal-invoice-view',
			trailingslashit( MANKAI_PORTAL_URL ) . $iv_css_rel,
			array( $style_handle, 'mankai-portal-home', 'mankai-portal-invoices' ),
			mankai_portal_get_asset_version( $iv_css_rel, MANKAI_PORTAL_VERSION )
		);
	}

	$dv_css_rel  = 'assets/css/portal-document-view.css';
	$dv_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . $dv_css_rel;
	if ( file_exists( $dv_css_path ) ) {
		wp_enqueue_style(
			'mankai-portal-document-view',
			trailingslashit( MANKAI_PORTAL_URL ) . $dv_css_rel,
			array( $style_handle, 'mankai-portal-home' ),
			mankai_portal_get_asset_version( $dv_css_rel, MANKAI_PORTAL_VERSION )
		);
	}
}

/**
 * Enqueues the stylesheets of the questionnaire, transactions, account settings, activity and messages pages.
 *
 * @param string $style_handle Handle of the main portal stylesheet.
 * @return void
 */
function mankai_portal_enqueue_account_page_styles( $style_handle ) {
	$qf_css_rel  = 'assets/css/portal-questionnaire-fill.css';
	$qf_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . $qf_css_rel;
	if ( file_exists( $qf_css_path ) ) {
		wp_enqueue_style(
			'mankai-portal-questionnaire-fill',
			trailingslashit( MANKAI_PORTAL_URL ) . $qf_css_rel,
			array( $style_handle, 'mankai-portal-home' ),
			mankai_portal_get_asset_version( $qf_css_rel, MANKAI_PORTAL_VERSION )
		);
	}

	$txn_css_rel  = 'assets/css/portal-transactions.css';
	$txn_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . $txn_css_rel;
	if ( file_exists( $txn_css_path ) ) {
		wp_enqueue_style(
			'mankai-portal-transactions',
			trailingslashit( MANKAI_PORTAL_URL ) . $txn_css_rel,
			array( $style_handle, 'mankai-portal-home' ),
			mankai_portal_get_asset_version( $txn_css_rel, MANKAI_PORTAL_VERSION )
		);
	}

	$as_css_rel  = 'assets/css/portal-account-settings.css';
	$as_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . $as_css_rel;
	if ( file_exists( $as_css_path ) ) {
		wp_enqueue_style(
			'mankai-portal-account-settings',
			trailingslashit( MANKAI_PORTAL_URL ) . $as_css_rel,
			array( $style_handle, 'mankai-portal-home' ),
			mankai_portal_get_asset_version( $as_css_rel, MANKAI_PORTAL_VERSION )
		);
	}

	$act_css_rel  = 'assets/css/portal-activity.css';
	$act_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . $act_css_rel;
	if ( file_exists( $act_css_path ) ) {
		wp_enqueue_style(
			'mankai-portal-activity',
			trailingslashit( MANKAI_PORTAL_URL ) . $act_css_rel,
			array( $style_handle, 'mankai-portal-home' ),
			mankai_portal_get_asset_version( $act_css_rel, MANKAI_PORTAL_VERSION )
		);
	}

	$msg_css_rel  = 'assets/css/portal-messages.css';
	$msg_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . $msg_css_rel;
	if ( file_exists( $msg_css_path ) ) {
		wp_enqueue_style(
			'mankai-portal-messages',
			trailingslashit( MANKAI_PORTAL_URL ) . $msg_css_rel,
			array( $style_handle, 'mankai-portal-home' ),
			mankai_portal_get_asset_version( $msg_css_rel, MANKAI_PORTAL_VERSION )
		);
	}
}

/**
 * Enqueues the dialog, wp modal z-index, unsaved guard and toast styles and scripts.
 *
 * @param string $style_handle Handle of the main portal stylesheet.
 * @return void
 */
function mankai_portal_enqueue_dialog_toast_assets( $style_handle ) {
	// P4.40: cp-portal-dialog.css MOVED to assets/css/popups/dialog.css; CSS handle renamed cp-portal-dialog -> cp-popups-dialog. JS handle cp-portal-dialog UNCHANGED (JS file not moved).
	$dialog_css_rel  = 'assets/css/popups/dialog.css';
	$dialog_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . $dialog_css_rel;
	$dialog_css_url  = trailingslashit( MANKAI_PORTAL_URL ) . $dialog_css_rel;
	$dialog_deps     = array( $style_handle );
	if ( file_exists( $dialog_css_path ) ) {
		wp_enqueue_style(
			'mankai-popups-dialog',
			$dialog_css_url,
			$dialog_deps,
			mankai_portal_get_asset_version( $dialog_css_rel, MANKAI_PORTAL_VERSION )
		);
		$dialog_deps[] = 'mankai-popups-dialog';
	}

	$mankai_wp_z_rel  = 'assets/css/cp-wp-modal-z-index.css';
	$mankai_wp_z_path = trailingslashit( MANKAI_PORTAL_DIR ) . $mankai_wp_z_rel;
	if ( file_exists( $mankai_wp_z_path ) ) {
		wp_enqueue_style(
			'mankai-wp-modal-z-index',
			trailingslashit( MANKAI_PORTAL_URL ) . $mankai_wp_z_rel,
			$dialog_deps,
			mankai_portal_get_asset_version( $mankai_wp_z_rel, MANKAI_PORTAL_VERSION )
		);
	}

	$dialog_js_rel  = 'assets/js/cp-portal-dialog.js';
	$dialog_js_path = trailingslashit( MANKAI_PORTAL_DIR ) . $dialog_js_rel;
	$dialog_js_url  = trailingslashit( MANKAI_PORTAL_URL ) . $dialog_js_rel;
	if ( file_exists( $dialog_js_path ) ) {
		wp_enqueue_script(
			'mankai-portal-dialog',
			$dialog_js_url,
			array(),
			mankai_portal_get_asset_version( $dialog_js_rel, MANKAI_PORTAL_VERSION ),
			false
		);
	}

	$guard_js_rel  = 'assets/js/cp-portal-unsaved-guard.js';
	$guard_js_path = trailingslashit( MANKAI_PORTAL_DIR ) . $guard_js_rel;
	$guard_js_url  = trailingslashit( MANKAI_PORTAL_URL ) . $guard_js_rel;
	if ( file_exists( $guard_js_path ) ) {
		wp_enqueue_script(
			'mankai-portal-unsaved-guard',
			$guard_js_url,
			array( 'mankai-portal-dialog' ),
			mankai_portal_get_asset_version( $guard_js_rel, MANKAI_PORTAL_VERSION ),
			false
		);
	}

	// P4.40: cp-portal-toast.css MOVED to assets/css/popups/toast.css; CSS handle renamed cp-portal-toast -> cp-popups-toast.
	$toast_js_path  = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/js/cp-portal-toast.js';
	$toast_css_rel  = 'assets/css/popups/toast.css';
	$toast_css_path = trailingslashit( MANKAI_PORTAL_DIR ) . $toast_css_rel;
	if ( file_exists( $toast_js_path ) ) {
		if ( file_exists( $toast_css_path ) ) {
			wp_enqueue_style(
				'mankai-popups-toast',
				trailingslashit( MANKAI_PORTAL_URL ) . $toast_css_rel,
				array( $style_handle ),
				mankai_portal_get_asset_version( $toast_css_rel, MANKAI_PORTAL_VERSION )
			);
		}
		wp_enqueue_script(
			'mankai-portal-toast',
			trailingslashit( MANKAI_PORTAL_URL ) . 'assets/js/cp-portal-toast.js',
			array(),
			mankai_portal_get_asset_version( 'assets/js/cp-portal-toast.js', MANKAI_PORTAL_VERSION ),
			true
		);
	}
}

/**
 * Enqueues the main portal script, or prints it inline when the file is missing.
 *
 * @return void
 */
function mankai_portal_enqueue_frontend_script() {
	$script_handle  = 'mankai-portal-frontend-script';
	$script_rel     = 'assets/js/portal.js';
	$script_path    = trailingslashit( MANKAI_PORTAL_DIR ) . $script_rel;
	$script_url     = trailingslashit( MANKAI_PORTAL_URL ) . $script_rel;
	$script_version = mankai_portal_get_asset_version( $script_rel, MANKAI_PORTAL_VERSION );

	if ( file_exists( $script_path ) ) {
		wp_enqueue_script( $script_handle, $script_url, array(), $script_version, true );
	} else {
		$js = mankai_portal_get_js();
		wp_register_script( $script_handle, false, array(), $script_version, true );
		wp_enqueue_script( $script_handle );
		if ( '' !== trim( $js ) ) {
			wp_add_inline_script( $script_handle, $js );
		}
	}
}
