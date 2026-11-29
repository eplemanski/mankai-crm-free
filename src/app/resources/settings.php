<?php
/**
 * The `settings` resource (registered in ../screens/settings.php): one Settings page as the nodes its PHP page
 * prints from (src/shell/settings-nodes.php), the pages' words, and a page's save.
 *
 * The browser decides nothing: every label, line, placeholder, id and stored value is in the nodes, and the save
 * hands the page's form fields, as a posted form holds them, to mankai_admin_portal_settings_save_posted(), the
 * function the Settings form's own handler calls. A page's version is the hash of its nodes, so a save from a
 * page that is no longer what is stored answers `conflict`.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// mankai_app_pane_html_refusal() checks the pages' server-made pieces.
require_once dirname( __DIR__ ) . '/workspace.php';
require_once __DIR__ . '/settings-booking.php';
require_once __DIR__ . '/settings-chat.php';

/**
 * Every Settings operation: what the Settings page and its form handler ask, manage_options, which is the one
 * definition of staff (mankai_app_is_staff()). No Settings page the browser draws holds money settings.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_settings_may_manage( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * The Settings page's code (lazy-loaded with the `settings` route on a page load).
 *
 * @return void
 */
function mankai_app_settings_load() {
	if ( ! function_exists( 'mankai_admin_portal_settings_pages' ) && defined( 'MANKAI_PORTAL_DIR' ) ) {
		require_once MANKAI_PORTAL_DIR . 'src/shell/settings.php';
	}
}

/**
 * The page an operation asks for: a Settings page the browser draws ('' for General), else ''.
 *
 * @param array<string,mixed> $args The operation's arguments (`cps_tab`).
 * @return string
 */
function mankai_app_settings_page_asked( array $args ) {
	$tab = (string) ( $args['cps_tab'] ?? '' );
	$tab = '' === $tab ? 'general' : $tab;
	return in_array( $tab, mankai_app_settings_pages(), true ) ? $tab : '';
}

/**
 * A page's nodes, from the function its PHP page prints.
 *
 * @param string $page  Page slug (one of mankai_app_settings_pages()).
 * @param bool   $fresh Build again (after a save), not the copy built earlier in this request.
 * @return array<int,array<string,mixed>>
 */
function mankai_app_settings_nodes( $page, $fresh = false ) {
	// Built once per request: a page may read a one-time notice while it is built (the watermark's refusal).
	static $built = array();
	if ( isset( $built[ $page ] ) && ! $fresh ) {
		return $built[ $page ];
	}
	$builders       = array(
		'gallery-protection'      => 'mankai_admin_portal_settings_gallery_protection_nodes',
		'general'                 => 'mankai_admin_portal_settings_general_nodes',
		'portal'                  => 'mankai_admin_portal_settings_portal_nodes',
		'routing'                 => 'mankai_admin_portal_settings_links_nodes',
		'gallery-upsell'          => 'mankai_admin_portal_settings_gallery_upsell_nodes',
		'gallery-shipping'        => 'mankai_admin_portal_settings_gallery_shipping_nodes',
		'invoicing-invoices'      => 'mankai_admin_portal_settings_invoices_quotes_nodes',
		'invoicing-payment-plans' => 'mankai_admin_portal_settings_payment_plans_nodes',
		'invoicing-tax'           => 'mankai_admin_portal_settings_tax_currency_nodes',
		'testimonials-incentives' => 'mankai_website_testimonial_incentive_nodes',
		'testimonials-google'     => 'mankai_website_testimonial_google_review_nodes',
		'data-management'         => 'mankai_admin_portal_settings_data_management_nodes',
		'payments'                => 'mankai_admin_portal_settings_integrations_nodes',
		'comm-chat'               => 'mankai_conv_widget_settings_nodes',
		'comm-smtp'               => 'mankai_comm_settings_smtp_page_nodes',
		'gallery-uploads'         => 'mankai_admin_portal_settings_gallery_uploads_nodes',
		'booking-page'            => 'mankai_admin_portal_settings_booking_page_nodes',
		'login'                   => 'mankai_admin_portal_settings_login_nodes',
		'import'                  => 'mankai_import_clients_nodes',
	);
	$builders      += mankai_app_settings_module_pages();
	$builders      += mankai_app_settings_booking_builders();
	// A read never forgets a one-time note (CONTRACT section 3): the builders read it and leave it stored while the app
	// builds a page (it expires on its own, ten minutes on); the PHP page forgets it as before.
	$GLOBALS['mankai_app_settings_reading'] = true;
	try {
		$built[ $page ] = mankai_app_settings_checked_pieces( isset( $builders[ $page ] ) ? (array) call_user_func( $builders[ $page ] ) : array() );
	} finally {
		unset( $GLOBALS['mankai_app_settings_reading'] );
	}
	return $built[ $page ];
}

/**
 * A page's nodes with every server-made piece checked (src/shell/settings-nodes-drawers.php): a piece that holds
 * any script element, or anything else mankai_app_pane_html_refusal() refuses, arrives empty, and the refusal is
 * logged. The PHP page prints the same pieces as they are.
 *
 * @param array<int,mixed> $nodes Nodes.
 * @return array<int,mixed>
 */
function mankai_app_settings_checked_pieces( array $nodes ) {
	foreach ( $nodes as $i => $node ) {
		if ( ! is_array( $node ) ) {
			continue;
		}
		if ( 'piece' === ( $node['kind'] ?? '' ) ) {
			$html    = (string) $node['html'];
			$tags    = new WP_HTML_Tag_Processor( $html );
			$refusal = $tags->next_tag( 'script' ) ? 'a script element' : mankai_app_pane_html_refusal( $html );
			if ( '' !== $refusal ) {
				$nodes[ $i ]['html'] = '';
				if ( function_exists( 'mankai_log' ) ) {
					mankai_log( 'Mankai app: a server-made Settings piece is not drawn: ' . $refusal );
				}
			}
			continue;
		}
		foreach ( array( 'body', 'aside', 'control', 'kids', 'lead', 'status' ) as $key ) {
			if ( ! empty( $node[ $key ] ) && is_array( $node[ $key ] ) ) {
				$nodes[ $i ][ $key ] = mankai_app_settings_checked_pieces( $node[ $key ] );
			}
		}
	}
	return $nodes;
}

/**
 * The card icons a page's nodes name, each as its SVG shapes.
 *
 * @param array<int,mixed> $nodes Nodes.
 * @return array<string,array<int,array>>
 */
function mankai_app_settings_icons( array $nodes ) {
	$icons = array();
	foreach ( $nodes as $node ) {
		if ( ! is_array( $node ) ) {
			continue;
		}
		$kind = (string) ( $node['kind'] ?? '' );
		$key  = 'card' === $kind ? (string) $node['icon'] : ( 'notice' === $kind ? ( 'info' === $node['tone'] ? 'info' : 'alert' ) : '' );
		if ( '' !== $key ) {
			$icons[ $key ] = mankai_settings_icon_shapes( $key );
		}
		foreach ( array( 'body', 'aside', 'control', 'kids' ) as $key ) {
			if ( ! empty( $node[ $key ] ) && is_array( $node[ $key ] ) ) {
				$icons += mankai_app_settings_icons( $node[ $key ] );
			}
		}
	}
	return $icons;
}

/**
 * The field names a page's form posts: every named switch (and its hidden off value), field, dropdown and plain
 * input, select or textarea in its nodes.
 *
 * @param array<int,mixed> $nodes Nodes.
 * @return string[]
 */
function mankai_app_settings_field_names( array $nodes ) {
	$names = array();
	foreach ( $nodes as $node ) {
		if ( ! is_array( $node ) ) {
			continue;
		}
		$kind = (string) ( $node['kind'] ?? '' );
		if ( in_array( $kind, array( 'switch', 'input', 'select', 'options', 'color' ), true ) && '' !== (string) ( $node['name'] ?? '' ) ) {
			$names[] = (string) $node['name'];
		}
		if ( 'el' === $kind && in_array( $node['tag'], array( 'input', 'select', 'textarea' ), true ) && is_string( $node['attrs']['name'] ?? null ) ) {
			$names[] = $node['attrs']['name'];
		}
		if ( 'drawer_switch' === $kind ) {
			$names[] = (string) $node['switch']['name'];
		}
		if ( 'piece' === $kind ) {
			$names = array_merge( $names, mankai_app_settings_piece_field_names( (string) $node['html'] ) );
		}
		foreach ( array( 'body', 'aside', 'control', 'kids' ) as $key ) {
			if ( ! empty( $node[ $key ] ) && is_array( $node[ $key ] ) ) {
				$names = array_merge( $names, mankai_app_settings_field_names( $node[ $key ] ) );
			}
		}
	}
	return array_values( array_unique( $names ) );
}

/**
 * The field names in a server-made piece (an integration panel another feature adds prints its own fields): every
 * named input, select and textarea, read with WordPress's tag processor, so the drawn page saves them as the PHP
 * page does.
 *
 * @param string $html The piece's markup.
 * @return string[]
 */
function mankai_app_settings_piece_field_names( $html ) {
	$names = array();
	$tags  = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag() ) {
		$name = $tags->get_attribute( 'name' );
		if ( in_array( $tags->get_tag(), array( 'INPUT', 'SELECT', 'TEXTAREA' ), true ) && is_string( $name ) && '' !== $name ) {
			$names[] = $name;
		}
	}
	return $names;
}

/**
 * The fields a page's bar posts with its form (outside the page's markup).
 *
 * @param string $page Page slug.
 * @return string[]
 */
function mankai_app_settings_bar_field_names( $page ) {
	return 'login' === $page ? array( 'cps[login_enabled]' ) : array();
}

/**
 * The scripts the Login page runs, as the pane model names them (CONTRACT.md 5e): the files the PHP page prints
 * after its panels (the preview's, and what a module adds), captured with their data instead of printed. The
 * browser loads each file once and starts it with the page (shell/legacy.js pageScripts).
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_app_settings_login_scripts() {
	$args     = mankai_admin_portal_settings_login_script_args();
	$captured = mankai_app_pane_html(
		static function () use ( $args ) {
			mankai_admin_portal_settings_print_login_script( $args[0], $args[1], $args[2] );
		}
	);
	return $captured ? $captured['scripts'] : array();
}

/**
 * A page's version: the hash of what it shows.
 *
 * @param string $page Page slug.
 * @return string
 */
function mankai_app_settings_version( $page ) {
	return mankai_app_settings_version_of( $page, mankai_app_settings_nodes( $page ) );
}

/**
 * The hash of a page's nodes without its notices (review 4, finding 2): a one-time note (a late day left out, a refused
 * watermark) shows once and then goes, and a save must not be refused as stale because it went. Nodes marked `live`
 * are left out too: what changes on its own while the page is open (a key shown once, how long ago something
 * happened) is not a change to what the page saves.
 *
 * @param string $page  Page slug.
 * @param mixed  $nodes The page's nodes.
 * @return string
 */
function mankai_app_settings_version_of( $page, $nodes ) {
	return mankai_app_version_of( array( $page, mankai_app_settings_without_notices( $nodes ) ) );
}

/**
 * Nodes with every notice node, and every node marked `live`, left out, at every depth.
 *
 * @param mixed $nodes Nodes (or a part of one).
 * @return mixed
 */
function mankai_app_settings_without_notices( $nodes ) {
	if ( ! is_array( $nodes ) ) {
		return $nodes;
	}
	$out = array();
	foreach ( $nodes as $key => $node ) {
		if ( is_array( $node ) && isset( $node['kind'] ) && ( 'notice' === $node['kind'] || true === ( $node['live'] ?? null ) ) ) {
			continue;
		}
		$out[ $key ] = mankai_app_settings_without_notices( $node );
	}
	return array_values( $nodes ) === $nodes ? array_values( $out ) : $out;
}

/**
 * One page, as the frame and the nodes.
 *
 * @param string $page Page slug (one of mankai_app_settings_pages()).
 * @return array<string,mixed> `data` and `meta` of the answer.
 */
function mankai_app_shape_settings_page( $page ) {
	$entry  = mankai_admin_portal_settings_pages()[ $page ];
	$form   = (string) ( $entry['form'] ?? 'main' );
	$labels = mankai_admin_portal_settings_tab_labels();
	$nodes  = mankai_app_settings_nodes( $page );
	return array(
		'data' => array(
			'page'       => $page,
			'title'      => (string) ( $labels[ $page ] ?? $page ),
			'form'       => $form,
			'wide'       => ! empty( $entry['wide'] ),
			'form_id'    => 'main' === $form ? 'cp-portal-settings-form' : (string) ( $entry['form_id'] ?? '' ),
			// A save that does not load a new page (Availability saves in place, as its PHP page does).
			'ajax'       => ! empty( $entry['ajax_save'] ),
			// The line the PHP page's own toast says after its save, '' for the shared one.
			'saved_text' => mankai_app_settings_booking_saved_text( $page ),
			'guard'      => 'none' === $form ? array() : mankai_portal_unsaved_guard_attr_map( array( 'save_event' => ! empty( $entry['ajax_save'] ) ) ),
			'post'       => array(
				'url'    => mankai_app_url( admin_url( 'admin-ajax.php' ) ),
				'action' => 'mankai_admin_portal_save_settings',
				'nonce'  => wp_create_nonce( 'mankai_admin_portal_settings' ),
			),
			'nodes'      => $nodes,
			'icons'      => (object) mankai_app_settings_icons( $nodes ),
			// Integrations: the form behind "Create a new link", after the settings form (forms cannot nest).
			'regen'      => 'payments' === $page ? mankai_admin_portal_settings_calendar_regen_form_data() : null,
			// The Login page: the on/off switch in the bar, and the scripts that keep its preview live (named by PHP).
			'bar_switch' => 'login' === $page ? mankai_admin_portal_settings_login_bar_switch() : null,
			'scripts'    => 'login' === $page ? mankai_app_settings_login_scripts() : array(),
			// Import: the wizard's words and the fields a column can be imported as (the wizard is screens/settings/import.js).
			'import'     => 'import' === $page ? mankai_import_words() : null,
		),
		'meta' => array(
			'version' => mankai_app_settings_version_of( $page, $nodes ),
			'may'     => array( 'save' => 'none' !== $form ),
			'back'    => mankai_app_url( mankai_admin_portal_url() ),
		),
	);
}

/**
 * `page`: one Settings page.
 *
 * @param array<string,mixed> $args `cps_tab`: the page ('' for General).
 * @return array<string,mixed>
 */
function mankai_app_settings_op_page( array $args ) {
	mankai_app_settings_load();
	$page = mankai_app_settings_page_asked( $args );
	if ( '' === $page ) {
		return mankai_app_fail( 'not_found' );
	}
	$shape = mankai_app_shape_settings_page( $page );
	return mankai_app_ok( $shape['data'], $shape['meta'] );
}

/**
 * What a save may change outside the page: the shell's own settings, the menus' modules, the WordPress-changes
 * switch, the site's time zone, the public addresses (portal, booking and login page) and the languages (every word
 * around the page, and the answer itself, were written in the language the request started in). When it changed, the
 * answer asks for a page load, as the form's redirect does: the next request is the one that rebuilds what hangs on
 * them (the portal's pages and WordPress's address rules), as after the form's save.
 *
 * @return string
 */
function mankai_app_settings_outside() {
	$key   = defined( 'MANKAI_PORTAL_OPT_PORTAL_FOUNDATION' ) ? MANKAI_PORTAL_OPT_PORTAL_FOUNDATION : 'mankai_portal_portal_foundation_settings';
	$pf    = get_option( $key, array() );
	$pf    = is_array( $pf ) ? $pf : array();
	$login = get_option( defined( 'MANKAI_PORTAL_OPT_LOGIN' ) ? MANKAI_PORTAL_OPT_LOGIN : 'mankai_portal_login_settings', array() );
	$wpch  = defined( 'MANKAI_PORTAL_OPT_WP_CHANGES' ) ? get_option( MANKAI_PORTAL_OPT_WP_CHANGES ) : '';
	return mankai_app_version_of(
		array(
			$pf['shell'] ?? null,
			$pf['features'] ?? null,
			$pf['routing'] ?? null,
			$pf['booking']['base_slug'] ?? null,
			is_array( $login ) ? ( $login['login_slug'] ?? null ) : null,
			$wpch,
			get_option( 'timezone_string' ),
			get_option( defined( 'MANKAI_PORTAL_OPT_LANGUAGE_STAFF' ) ? MANKAI_PORTAL_OPT_LANGUAGE_STAFF : 'mankai_portal_language_staff' ),
			get_option( defined( 'MANKAI_PORTAL_OPT_LANGUAGE_CLIENT' ) ? MANKAI_PORTAL_OPT_LANGUAGE_CLIENT : 'mankai_portal_language_client' ),
		)
	);
}

/**
 * `save` (a write): one page's form fields, saved as the form's handler saves them.
 *
 * @param array<string,mixed> $args `cps_tab`, `fields` (the page's form fields, mankai_app_form_fields(); only the page's own are kept), `version`.
 * @return array<string,mixed> The page as it now is, with `meta.saved` and `meta.reload` (an address to load when
 *                             the save changed what is drawn around the page).
 */
function mankai_app_settings_op_save( array $args ) {
	mankai_app_settings_load();
	$page = mankai_app_settings_page_asked( $args );
	if ( '' === $page ) {
		return mankai_app_fail( 'not_found' );
	}
	$version = (string) ( $args['version'] ?? '' );
	if ( '' === $version ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	if ( mankai_app_settings_version( $page ) !== $version ) {
		$shape = mankai_app_shape_settings_page( $page );
		return mankai_app_fail( 'conflict', '', array(), array( 'current' => $shape['data'] ) );
	}
	$nodes = mankai_app_settings_nodes( $page );
	$post  = mankai_app_form_post( is_array( $args['fields'] ?? null ) ? $args['fields'] : array(), array_merge( mankai_app_settings_field_names( $nodes ), mankai_app_settings_bar_field_names( $page ) ) );
	if ( 'comm-chat' === $page ) {
		return mankai_app_settings_chat_save( $post );
	}
	if ( mankai_app_settings_booking_owns( $page ) ) {
		$refusal = mankai_app_settings_booking_save( $page, $post );
		return $refusal ? $refusal : mankai_app_settings_booking_saved( $page );
	}
	$data = is_array( $post['cps'] ?? null ) ? $post['cps'] : array();

	$data['_tab'] = $page;
	$before       = mankai_app_settings_outside();
	mankai_admin_portal_settings_save_posted( $data, array_intersect_key( $post, array_flip( mankai_admin_portal_settings_posted_extra_keys() ) ) );
	$after = mankai_app_settings_outside();
	mankai_app_settings_nodes( $page, true );

	$shape = mankai_app_shape_settings_page( $page );
	$meta  = array_merge(
		$shape['meta'],
		array(
			'saved'  => true,
			'reload' => $before !== $after ? mankai_app_url( mankai_admin_portal_get_settings_tab_url( $page, array( 'cp_settings_saved' => '1' ) ) ) : '',
		)
	);
	return mankai_app_ok( $shape['data'], $meta );
}

/**
 * `strings`: the words the frame prints that are not in a page's nodes.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_settings_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'save'        => __( 'Save settings', 'mankai-crm' ),
			'back'        => __( 'Back to dashboard', 'mankai-crm' ),
			'back_short'  => __( 'Back', 'mankai-crm' ),
			'saved_title' => __( 'Saved', 'mankai-crm' ),
			'saved_text'  => __( 'Settings saved.', 'mankai-crm' ),
			'load_failed' => __( 'This page could not be loaded.', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'settings' ) )
	);
}
