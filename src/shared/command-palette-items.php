<?php
/**
 * The command palette's items: mankai_crm_ux_command_palette_items() (crm-ux.php) builds them from these groups, in
 * this order.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The palette's fixed workspace destinations: Inbox through Document templates.
 *
 * @return array<int, array<string, string>>
 */
function mankai_crm_ux_command_palette_workspace_items() {
	return array(
		array(
			'title'    => __( 'Inbox', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'communications' ),
			'keywords' => _x( 'email inbox messages communications', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		),
		array(
			'title'    => __( 'Quotes', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'quotes' ),
			'keywords' => _x( 'proposal estimate list manage sales finance', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		),
		array(
			'title'    => __( 'Invoices', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'invoices' ),
			'keywords' => _x( 'billing balance due sales finance', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		),
		array(
			'title'    => __( 'Clients', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'users' ),
			'keywords' => _x( 'people contacts users leads', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		),
		array(
			'title'    => __( 'Calendar', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'calendar' ),
			'keywords' => _x( 'schedule', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		),
		array(
			'title'    => __( 'Forms', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'forms' ),
			'keywords' => _x( 'intake questionnaire automations', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		),
		array(
			'title'    => __( 'Workflows', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'workflows' ),
			'keywords' => _x( 'automation automations', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		),
		array(
			'title'    => __( 'Email customizer', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'email-customizer' ),
			'keywords' => _x( 'templates branding messages automations', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		),
		array(
			'title'    => __( 'Studio storage', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'studio-storage' ),
			'keywords' => _x( 'storage private files leftovers', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		),
		array(
			'title'    => __( 'Document templates', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'doc-templates' ),
			'keywords' => _x( 'contracts documents automations', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		),
	);
}

/**
 * The palette's fixed money and system destinations: Expense records through System health.
 *
 * @return array<int, array<string, string>>
 */
function mankai_crm_ux_command_palette_money_and_system_items() {
	return array(
		array(
			'title'    => __( 'Expense records', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'expenses' ),
			'keywords' => _x( 'costs receipts job spend bookkeeping finance', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		),
		array(
			'title'    => __( 'Payment records', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'payment-records' ),
			'keywords' => _x( 'payments transactions receipts gateway revenue accounting bookkeeping finance', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		),
		array(
			'title'    => __( 'Coupons', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'coupons' ),
			'keywords' => _x( 'discount codes finance', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		),
		array(
			'title'    => __( 'Gift cards', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'gift-cards' ),
			'keywords' => _x( 'voucher credit finance', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		),
		array(
			'title'    => __( 'Settings', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'settings' ),
			'keywords' => _x( 'portal shell branding system settings', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		),
		array(
			'title'    => __( 'System health', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'system-health' ),
			'keywords' => _x( 'diagnostics status support settings', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		),
	);
}

/**
 * The Media Library, then the website pages whose routes exist.
 *
 * @param array    $items        Palette items so far.
 * @param callable $route_exists Whether a route slug is in the route map (every slug when the map is empty).
 * @return array
 */
function mankai_crm_ux_command_palette_site_items( $items, $route_exists ) {
	$fb_url  = function_exists( 'mankai_filebase_url' ) ? mankai_filebase_url() : admin_url( 'upload.php' );
	$items[] = array(
		'title'    => __( 'Media Library', 'mankai-crm' ),
		'url'      => $fb_url,
		'keywords' => _x( 'files assets filebase uploads images library', 'search keywords for a menu item', 'mankai-crm' ),
		'group'    => 'nav',
	);
	if ( $route_exists( 'website' ) ) {
		$items[] = array(
			'title'    => __( 'Website', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'website' ),
			'keywords' => _x( 'site pages theme website settings', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		);
	}
	if ( $route_exists( 'website-testimonials' ) ) {
		$items[] = array(
			'title'    => __( 'Testimonials', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'website-testimonials' ),
			'keywords' => _x( 'reviews social proof website content', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		);
	}
	if ( $route_exists( 'website-blog' ) ) {
		$items[] = array(
			'title'    => __( 'Blog posts', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'website-blog' ),
			'keywords' => _x( 'articles writing website content', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		);
	}
	if ( $route_exists( 'website-public-galleries' ) ) {
		$items[] = array(
			'title'    => __( 'Portfolio', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'website-public-galleries' ),
			'keywords' => _x( 'public galleries showcase website content', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		);
	}

	return $items;
}

/**
 * Sessions, Galleries and the print shop when their modules are on, then Leads.
 *
 * @param array    $items        Palette items so far.
 * @param array    $mods         Work modules from mankai_shell_command_work_modules().
 * @param callable $route_exists Whether a route slug is in the route map (every slug when the map is empty).
 * @return array
 */
function mankai_crm_ux_command_palette_module_items( $items, $mods, $route_exists ) {
	if ( ! empty( $mods['sessions'] ) ) {
		$items[] = array(
			'title'    => __( 'Sessions', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'sessions' ),
			'keywords' => _x( 'shoot bookings', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		);
		$items[] = array(
			'title'    => __( 'Session types', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'session-types' ),
			'keywords' => _x( 'pricing packages offerings', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		);
	}
	if ( ! empty( $mods['galleries'] ) ) {
		$items[] = array(
			'title'    => __( 'Galleries', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( 'galleries' ),
			'keywords' => _x( 'photos delivery proofing downloads client galleries', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		);
	}
	if ( ! empty( $mods['print'] ) ) {
		if ( $route_exists( 'print-orders' ) ) {
			$items[] = array(
				'title'    => __( 'Print orders', 'mankai-crm' ),
				'url'      => mankai_admin_portal_url( 'print-orders' ),
				'keywords' => _x( 'print shop fulfillment lab orders galleries', 'search keywords for a menu item', 'mankai-crm' ),
				'group'    => 'nav',
			);
		}
		if ( $route_exists( 'print-products' ) ) {
			$items[] = array(
				'title'    => __( 'Products', 'mankai-crm' ),
				'url'      => mankai_admin_portal_url( 'print-products' ),
				'keywords' => _x( 'print shops print shop catalog store products sizes types frames finish pricing matrix', 'search keywords for a menu item', 'mankai-crm' ),
				'group'    => 'nav',
			);
		}
	}
	$items[] = array(
		'title'    => __( 'Leads', 'mankai-crm' ),
		'url'      => mankai_admin_portal_url( 'leads' ),
		'keywords' => _x( 'inquiry pipeline', 'search keywords for a menu item', 'mankai-crm' ),
		'group'    => 'nav',
	);

	return $items;
}

/**
 * Every other route in the route map that has a title and is not skipped for the modules.
 *
 * @param array $items  Palette items so far.
 * @param array $routes The route map.
 * @param array $mods   Work modules from mankai_shell_command_work_modules().
 * @return array
 */
function mankai_crm_ux_command_palette_registry_items( $items, $routes, $mods ) {
	// UX-002: the palette is GENERATED from the canonical route registry, so
	// every registered destination (including externally registered routes)
	// is reachable. Curated entries above keep their richer keywords; this
	// pass only appends routes not already covered. The registry itself is
	// mode-aware, and /mkportal is manage_options-gated, so entries stay
	// role-appropriate.
	if ( ! empty( $routes ) ) {
		$covered = array( '' => true );
		foreach ( $items as $it ) {
			$path = wp_parse_url( (string) ( $it['url'] ?? '' ), PHP_URL_PATH );
			if ( is_string( $path ) && preg_match( '#/([^/]+)/?$#', $path, $m ) ) {
				$covered[ $m[1] ] = true;
			}
		}
		$skip_routes = function_exists( 'mankai_crm_ux_palette_skip_routes' )
			? mankai_crm_ux_palette_skip_routes( $mods )
			: array(
				'theme-wp-admin',
				'appointments',
				'appointment-types',
			);
		foreach ( $routes as $slug => $config ) {
			$slug = (string) $slug;
			if ( '' === $slug || isset( $covered[ $slug ] ) || in_array( $slug, $skip_routes, true ) ) {
				continue;
			}
			$title = isset( $config['title'] ) ? (string) $config['title'] : '';
			if ( '' === $title ) {
				continue;
			}
			$items[]          = array(
				'title'    => $title,
				'url'      => mankai_admin_portal_url( $slug ),
				'keywords' => str_replace( '-', ' ', $slug ),
				'group'    => 'nav',
			);
			$covered[ $slug ] = true;
		}
	}

	return $items;
}

/**
 * One item per Settings page.
 *
 * @param array $items Palette items so far.
 * @return array
 */
function mankai_crm_ux_command_palette_settings_items( $items ) {
	/* UX-001/UX-002: settings sections are searchable destinations too. */
	if ( function_exists( 'mankai_admin_portal_settings_tabs_ordered' ) && function_exists( 'mankai_admin_portal_settings_tab_labels' ) ) {
		$tab_labels = mankai_admin_portal_settings_tab_labels();
		foreach ( mankai_admin_portal_settings_tabs_ordered() as $tab ) {
			$label   = isset( $tab_labels[ $tab ] ) ? (string) $tab_labels[ $tab ] : ucwords( str_replace( array( '-', '_' ), ' ', (string) $tab ) );
			$items[] = array(
				/* translators: %s: settings tab label. */
				'title'    => sprintf( __( 'Settings: %s', 'mankai-crm' ), $label ),
				'url'      => function_exists( 'mankai_admin_portal_get_settings_tab_url' )
					? mankai_admin_portal_get_settings_tab_url( sanitize_key( (string) $tab ) )
					: mankai_admin_portal_url( 'settings', array( 'cps_tab' => sanitize_key( (string) $tab ) ) ),
				'keywords' => _x( 'settings configuration options', 'search keywords for a menu item', 'mankai-crm' ) . ' ' . strtolower( $label ),
				'group'    => 'nav',
			);
		}
	}

	return $items;
}

/**
 * The create actions (New invoice, New client / lead, ...) as search-only rows.
 *
 * @param array $items    Palette items so far.
 * @param bool  $is_photo Whether the Sessions module is on.
 * @return array
 */
function mankai_crm_ux_command_palette_create_items( $items, $is_photo ) {
	if ( function_exists( 'mankai_admin_portal_get_create_actions' ) ) {
		$create = mankai_admin_portal_get_create_actions( $is_photo );
		foreach ( (array) $create as $group_items ) {
			foreach ( (array) $group_items as $act ) {
				$id    = isset( $act['id'] ) ? (string) $act['id'] : '';
				$label = isset( $act['label'] ) ? (string) $act['label'] : '';
				$url   = isset( $act['url'] ) ? (string) $act['url'] : '';
				if ( 0 !== strpos( $id, 'new_' ) || '' === $label || '' === $url ) {
					continue;
				}
				$items[] = array(
					'title'    => $label,
					'url'      => $url,
					'keywords' => _x( 'new create add', 'search keywords for a menu item', 'mankai-crm' ) . ' ' . strtolower( $label ),
					'group'    => 'actions',
				);
			}
		}
	}

	return $items;
}
