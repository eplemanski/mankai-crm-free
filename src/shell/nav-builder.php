<?php
/**
 * MkPortal primary sidebar: flat top-level items (max depth: item → child).
 *
 * Structure follows the navigation design system (docs/DESIGN-SYSTEM-NAVIGATION.md):
 * the sidebar is a registry of workspace groups (mankai_admin_portal_get_shell_workspaces),
 * with mode-native workspaces injected into reserved slots
 * (mankai_admin_portal_get_native_slot_items).
 *
 * Top bar (what renders while the workspace switcher UI flag is on, the
 * default): Overview · Sessions · Clients · Galleries · Money · Marketing ·
 * Studio, assembled by {@see mankai_admin_portal_get_flat_top_nav_group()} from the
 * *_top_nav_item() builders and handed out by
 * {@see mankai_admin_portal_get_shell_workspaces_for_context()}. Two shapes are
 * special here: heading rows ({@see mankai_admin_portal_nav_heading_row()}) and the
 * Studio mega panel ({@see mankai_admin_portal_get_studio_top_nav_item()}), which
 * absorbed the retired Tools and Content dropdowns.
 *
 * Dual-chrome: Phase 1 Finance/Automations/Library path via
 * {@see mankai_admin_portal_get_shell_workspaces()} remains for flag-off /
 * filter-off rollback. Switcher UI defaults ON.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared SVG icon set for sidebar workspace items.
 *
 * @return array<string, string>
 */
function mankai_admin_portal_get_nav_icon_set() {
	return array(
		'home'         => 'svg:<path d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-4 0v-6a1 1 0 011-1h2a1 1 0 011 1v6m-6 0h6"/>',
		'sessions'     => 'svg:<path d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><circle cx="12" cy="13" r="3"/>',
		'clients'      => 'svg:<path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/>',
		'inbox'        => 'svg:<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>',
		'messages'     => 'svg:<path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/>',
		'calendar'     => 'svg:<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
		'sales'        => 'svg:<path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>',
		'finance'      => 'svg:<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
		'gallery'      => 'svg:<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>',
		'content'      => 'svg:<path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><line x1="10" y1="9" x2="8" y2="9"/>',
		'automation'   => 'svg:<polyline points="16 3 21 3 21 8"/><line x1="4" y1="20" x2="21" y2="3"/><polyline points="21 16 21 21 16 21"/><line x1="15" y1="15" x2="21" y2="21"/><line x1="4" y1="4" x2="9" y2="9"/>',
		'website'      => 'svg:<path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
		'settings'     => 'svg:<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83 0 2 2 0 010-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 112.83-2.83l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06a1.65 1.65 0 00-.33 1.82V9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/>',
		'help'         => 'svg:<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 015.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
		'forms'        => 'svg:<path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/>',
		'docs'         => 'svg:<path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/>',
		'mail'         => 'svg:<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>',
		'session_type' => 'svg:<circle cx="12" cy="12" r="3"/><path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"/>',
		'library'      => 'svg:<path d="M22 19a2 2 0 01-2 2H4a2 2 0 01-2-2V5a2 2 0 012-2h5l2 3h9a2 2 0 012 2z"/>',
		'storage'      => 'svg:<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v6c0 1.7 3.6 3 8 3s8-1.3 8-3V5"/><path d="M4 11v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/>',
		'appointments' => 'svg:<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
		'print'        => 'svg:<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
		'plus'         => 'svg:<path d="M12 5v14M5 12h14"/>',
		'archive'      => 'svg:<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
	);
}

/**
 * Icon HTML for a sidebar / dock nav item (dashicon, svg:, or pip:).
 *
 * @param string $icon Icon token.
 * @param int    $size SVG pixel size.
 * @return string
 */
function mankai_admin_portal_nav_item_icon_html( $icon, $size = 18 ) {
	$icon = (string) $icon;
	$size = (int) $size;
	if ( $size < 12 ) {
		$size = 18;
	}
	if ( strpos( $icon, 'pip:' ) === 0 ) {
		$pip = function_exists( 'sanitize_key' ) ? sanitize_key( substr( $icon, 4 ) ) : preg_replace( '/[^a-z0-9_\-]/', '', strtolower( substr( $icon, 4 ) ) );
		if ( '' === $pip ) {
			$pip = 'ok';
		}
		return '<span class="cp-ap-icon cp-ap-nav-pip-wrap" aria-hidden="true"><span class="cp-ap-nav-pip cp-ap-nav-pip--' . esc_attr( $pip ) . '"></span></span>';
	}
	if ( strpos( $icon, 'svg:' ) === 0 ) {
		return '<span class="cp-ap-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="' . esc_attr( (string) $size ) . '" height="' . esc_attr( (string) $size ) . '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . substr( $icon, 4 ) . '</svg></span>';
	}
	if ( '' === $icon ) {
		$icon = 'dashicons-admin-generic';
	}
	return '<span class="dashicons ' . esc_attr( $icon ) . '" aria-hidden="true"></span>';
}

/**
 * Studio / Daily nav item for staff conversations.
 *
 * Its badge is the number of conversations that need a reply, the Needs Reply tab's own count
 * ({@see mankai_conv_staff_needs_reply_count()}), the same number the phone's bottom bar shows.
 *
 * @param array<string, string> $icon Icon set from {@see mankai_admin_portal_get_nav_icon_set()}.
 * @return array<string, mixed>
 */
function mankai_admin_portal_get_conversations_nav_item( array $icon ) {
	$label  = __( 'Messages', 'mankai-crm' );
	$unread = 0;
	if ( function_exists( 'mankai_conv_staff_needs_reply_count' ) && function_exists( 'mankai_conv_user_is_staff' ) && mankai_conv_user_is_staff() ) {
		$unread = (int) mankai_conv_staff_needs_reply_count();
	}
	$raw = true;
	if ( function_exists( 'mankai_conv_staff_unread_badge_html' ) ) {
		$label .= ' ' . mankai_conv_staff_unread_badge_html( $unread );
	} elseif ( $unread > 0 ) {
		$label .= ' <span class="cp-conv-unread-badge" style="background:#dc2626;color:#fff;font-size:10px;padding:1px 6px;border-radius:99px;margin-left:4px;font-weight:700;">' . (string) absint( $unread ) . '</span>';
	} else {
		$raw = false;
	}

	return array(
		'label'       => $label,
		'route'       => 'conversations',
		'icon'        => isset( $icon['messages'] ) ? $icon['messages'] : ( isset( $icon['inbox'] ) ? $icon['inbox'] : $icon['mail'] ),
		'raw_label'   => $raw,
		'peer_routes' => array( 'communications', 'quick-emails', 'comm-settings', 'conversations-archive' ),
		// A group with children always expands on click/hover rather than
		// navigating (mankai_admin_portal_render_nav_subnav_row_html adds
		// --nav-group to any row with kids, regardless of a PHP nav_group
		// flag) — so the inbox itself needs its own row here, same as every
		// other expandable item, or it becomes unreachable from this menu.
		'children'    => array(
			array(
				// Plain "Messages", no badge — the count already shows on the
				// trigger row above regardless of expand state.
				'label' => __( 'Messages', 'mankai-crm' ),
				'route' => 'conversations',
			),
			array(
				'label' => __( 'Archived chats', 'mankai-crm' ),
				'route' => 'conversations-archive',
			),
			array(
				'label' => __( 'Quick responses', 'mankai-crm' ),
				'route' => 'quick-emails',
			),
		),
	);
}

/**
 * Whether a sidebar item is the current page (route + optional url_args).
 *
 * Items with url_args must match every arg against $query.
 * Items without url_args match on route only. Peer/children stay with the caller.
 *
 * @param array<string, mixed> $item         Nav item.
 * @param string               $active_route Current route slug.
 * @param array<string, mixed> $query        Request query (typically $_GET).
 * @return bool
 */
function mankai_admin_portal_nav_item_matches_request( array $item, $active_route, array $query ) {
	if ( ! empty( $item['external'] ) ) {
		return false;
	}
	$item_route   = isset( $item['route'] ) ? (string) $item['route'] : '';
	$active_route = (string) $active_route;
	if ( '' === $item_route ) {
		return '' === $active_route || 'dashboard' === $active_route;
	}
	if ( $active_route !== $item_route ) {
		return false;
	}
	$url_args = ( ! empty( $item['url_args'] ) && is_array( $item['url_args'] ) ) ? $item['url_args'] : array();
	if ( empty( $url_args ) ) {
		return true;
	}
	foreach ( $url_args as $key => $value ) {
		$key = (string) $key;
		if ( mankai_admin_portal_nav_query_arg_equals( $query, $key, $value ) ) {
			continue;
		}
		return false;
	}
	return true;
}

/**
 * Loose string compare for a query arg.
 *
 * @param array<string, mixed> $query    Query bag.
 * @param string               $key      Arg name.
 * @param mixed                $expected Expected value.
 * @return bool
 */
function mankai_admin_portal_nav_query_arg_equals( array $query, $key, $expected ) {
	if ( ! array_key_exists( $key, $query ) ) {
		return false;
	}
	return (string) $query[ $key ] === (string) $expected;
}

/**
 * Map child (+ alias + grandchild) routes → top-level item route for active/expand state.
 *
 * Grandchildren (a child that is itself a `nav_group`, e.g. Print → Products &
 * Pricing → Print Sizes) resolve to the SAME top-level route as their parent, so
 * the top bar highlights the group a nested page belongs to.
 *
 * @param array<int, array<string, mixed>> $sections Nav sections.
 * @return array<string, string>
 */
function mankai_admin_portal_build_nav_child_route_map( array $sections ) {
	$child_routes = array();
	foreach ( $sections as $section ) {
		if ( empty( $section['items'] ) || ! is_array( $section['items'] ) ) {
			continue;
		}
		foreach ( $section['items'] as $item ) {
			if ( empty( $item['children'] ) || ! is_array( $item['children'] ) ) {
				continue;
			}
			$parent_route = isset( $item['route'] ) ? (string) $item['route'] : '';
			if ( '' === $parent_route ) {
				continue;
			}
			foreach ( $item['children'] as $child ) {
				if ( ! is_array( $child ) ) {
					continue;
				}
				$cr = isset( $child['route'] ) ? (string) $child['route'] : '';
				if ( '' !== $cr ) {
					$child_routes[ $cr ] = $parent_route;
				}
				if ( ! empty( $child['alias_routes'] ) && is_array( $child['alias_routes'] ) ) {
					foreach ( $child['alias_routes'] as $alias ) {
						$alias = (string) $alias;
						if ( '' !== $alias ) {
							$child_routes[ $alias ] = $parent_route;
						}
					}
				}
				if ( empty( $child['children'] ) || ! is_array( $child['children'] ) ) {
					continue;
				}
				foreach ( $child['children'] as $grandchild ) {
					if ( ! is_array( $grandchild ) ) {
						continue;
					}
					$gr = isset( $grandchild['route'] ) ? (string) $grandchild['route'] : '';
					if ( '' !== $gr ) {
						$child_routes[ $gr ] = $parent_route;
					}
					if ( empty( $grandchild['alias_routes'] ) || ! is_array( $grandchild['alias_routes'] ) ) {
						continue;
					}
					foreach ( $grandchild['alias_routes'] as $alias ) {
						$alias = (string) $alias;
						if ( '' !== $alias ) {
							$child_routes[ $alias ] = $parent_route;
						}
					}
				}
			}
		}
	}
	return $child_routes;
}

/**
 * Badge text for a locked Website nav row.
 *
 * D15 §1.6, v1 wording — the only verified consumer. **Plain text, never
 * markup.** It travels in the nav item's own `badge` field, which
 * {@see mankai_admin_portal_render_nav_badge_html()} turns into its own element
 * beside the label; putting a `<span>` inside `label` printed the raw tag
 * wherever a builder rebuilds child rows without carrying `raw_label`
 * (the Content dropdown did exactly that).
 *
 * The banner on the screen itself carries the full sentence, so the nav only
 * needs the product name.
 *
 * @return string
 */
function mankai_admin_portal_website_builder_locked_badge_text() {
	return __( 'Elementor Pro', 'mankai-crm' );
}

/**
 * One nav item's badge, as its own element beside the label.
 *
 * Nav items carry badge copy in a dedicated `badge` field holding **plain
 * text** — never markup inside `label`. A label that smuggled HTML printed the
 * raw tag anywhere a nav builder rebuilt rows without carrying `raw_label`
 * (the Content dropdown did exactly that), and where it did render it
 * inherited the link's `-webkit-text-fill-color` (the Sessions dropdown: black
 * on black). Styling lives in shell/sidebar.css and shell/top-nav.css under
 * `.cp-ap-nav-badge`; nothing is inlined.
 *
 * Called from the nav renderers in shell.php through
 * `mankai_admin_portal_nav_badge_html_for()`.
 *
 * @param array<string, mixed> $item Nav item.
 * @return string Badge HTML, or '' when the item carries no badge.
 */
function mankai_admin_portal_render_nav_badge_html( $item ) {
	$badge = ( is_array( $item ) && isset( $item['badge'] ) ) ? (string) $item['badge'] : '';
	if ( function_exists( 'wp_strip_all_tags' ) ) {
		$badge = wp_strip_all_tags( $badge );
	}
	$badge = trim( $badge );
	if ( '' === $badge ) {
		return '';
	}
	return '<span class="cp-ap-nav-badge">' . esc_html( $badge ) . '</span>';
}

/**
 * A non-clickable heading row for a dropdown's children array.
 *
 * Headings carry no route and no url — they are a label + rule that separates
 * runs of rows inside ONE dropdown (Sessions: "Manage sessions" / "Booking
 * setup"; Money: "Client billing" / "Bookkeeping" / "Discounts & credit";
 * Print Shop: "Fulfillment" / "Products & pricing"). Every consumer that walks
 * children keys off `nav_heading`:
 *
 *  - {@see mankai_admin_portal_render_nav_subnav_html()} prints it as a plain label.
 *  - {@see mankai_admin_portal_nav_sections_finalize()} lets it past the
 *    "no url, no row" filter that drops malformed items.
 *  - {@see mankai_admin_portal_build_nav_child_route_map()} skips it (no route).
 *
 * In a mega panel ({@see mankai_admin_portal_get_studio_top_nav_item()}) a heading
 * additionally opens a new column, so one flat children array describes both
 * the desktop three-column panel and the single-column mobile sheet.
 *
 * @param string $label Heading copy.
 * @return array<string, mixed>
 */
function mankai_admin_portal_nav_heading_row( $label ) {
	return array(
		'nav_heading' => true,
		'label'       => (string) $label,
	);
}

/**
 * Sessions dropdown for the persistent flat top bar.
 *
 * Two headed runs in one panel: "Manage sessions" (All Sessions · Calendar) and
 * "Booking setup" (Session Types · Booking Collections). Every row is a plain
 * link — Categories / Archive are buttons on their own page now, not a second
 * nav level — and both rows keep those routes as aliases so the row still
 * highlights while you are on one. Galleries is a top-level item of its own
 * now ({@see mankai_admin_portal_get_galleries_top_nav_item()}).
 *
 * With the sessions module off, Calendar must stay reachable: when Calendar is
 * the only destination left, this returns Calendar as a plain direct item rather
 * than null, so the slot never collapses and takes Calendar down with it.
 *
 * @param bool|null $is_photographer Mode (null resolves from the sessions module).
 * @return array<string, mixed>|null Null when no destination exists at all.
 */
function mankai_admin_portal_get_sessions_top_nav_item( $is_photographer = null ) {
	if ( null === $is_photographer ) {
		$is_photographer = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
	}
	unset( $is_photographer );

	$map          = function_exists( 'mankai_admin_portal_get_route_map' ) ? mankai_admin_portal_get_route_map() : array();
	$has          = static function ( $slug ) use ( $map ) {
		return isset( $map[ $slug ] );
	};
	$icon         = mankai_admin_portal_get_nav_icon_set();
	$mod_sessions = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );

	$manage = array();
	$setup  = array();
	$peers  = array();

	if ( $mod_sessions ) {
		$manage[] = array(
			'label' => __( 'All Sessions', 'mankai-crm' ),
			'route' => 'sessions',
			'icon'  => $icon['sessions'],
		);
		$peers[]  = 'sessions';
	}
	// Calendar moved here from the retired "Today" group: a calendar of sessions
	// belongs beside the sessions it shows.
	if ( $has( 'calendar' ) ) {
		$manage[] = array(
			'label' => __( 'Calendar', 'mankai-crm' ),
			'route' => 'calendar',
			'icon'  => $icon['calendar'],
		);
		$peers[]  = 'calendar';
	}
	if ( $mod_sessions && $has( 'session-types' ) ) {
		$session_types = array(
			'label' => __( 'Session Types', 'mankai-crm' ),
			'route' => 'session-types',
			'icon'  => isset( $icon['session_type'] ) ? $icon['session_type'] : $icon['sessions'],
		);
		$peers[]       = 'session-types';

		/*
		 * Flat row, no submenu: Categories and Archive live as buttons on the
		 * Session Types page itself now. They stay aliases + peers so the row
		 * still highlights (and the pill still resolves) while you are on one.
		 */
		$st_alias = array();
		if ( $has( 'session-type-categories' ) ) {
			$st_alias[] = 'session-type-categories';
			$peers[]    = 'session-type-categories';
		}
		if ( $has( 'session-type-archive' ) ) {
			$st_alias[] = 'session-type-archive';
			$peers[]    = 'session-type-archive';
		}
		if ( ! empty( $st_alias ) ) {
			$session_types['alias_routes'] = $st_alias;
		}
		$setup[] = $session_types;
	}
	if ( $has( 'website-session-offerings' )
		&& ( ! function_exists( 'mankai_admin_portal_website_offerings_visible' ) || mankai_admin_portal_website_offerings_visible() ) ) {
		$offerings = array(
			'label' => __( 'Booking Collections', 'mankai-crm' ),
			'route' => 'website-session-offerings',
			'icon'  => $icon['sales'],
		);
		if ( function_exists( 'mankai_admin_portal_website_builder_section_locked' ) && mankai_admin_portal_website_builder_section_locked( 'mankai_session' ) ) {
			$offerings['badge'] = mankai_admin_portal_website_builder_locked_badge_text();
		}
		$peers[] = 'website-session-offerings';

		/*
		 * Flat row, same as Session Types above: Archives and Categories are
		 * buttons on the Booking Collections page, not a second nav level.
		 */
		$off_alias = array();
		if ( $has( 'website-session-offerings-archives' ) ) {
			$off_alias[] = 'website-session-offerings-archives';
			$peers[]     = 'website-session-offerings-archives';
		}
		if ( $has( 'website-session-offerings-categories' ) ) {
			$off_alias[] = 'website-session-offerings-categories';
			$peers[]     = 'website-session-offerings-categories';
		}
		if ( ! empty( $off_alias ) ) {
			$offerings['alias_routes'] = $off_alias;
		}
		$setup[] = $offerings;
	}

	if ( empty( $manage ) && empty( $setup ) ) {
		return null;
	}

	/*
	 * Sessions module off and Calendar the only thing left: hand Calendar back as
	 * a plain top-level item in the slot Sessions would have taken. Returning null
	 * here (what this builder used to do whenever the module was off) took the
	 * whole slot away and made Calendar unreachable from the bar.
	 */
	if ( ! $mod_sessions && empty( $setup ) && 1 === count( $manage ) && 'calendar' === ( $manage[0]['route'] ?? '' ) ) {
		return array(
			'label' => __( 'Calendar', 'mankai-crm' ),
			'route' => 'calendar',
			'url'   => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'calendar' ) : '',
			'icon'  => $icon['calendar'],
		);
	}

	$children = array();
	if ( ! empty( $manage ) ) {
		$children[] = mankai_admin_portal_nav_heading_row( __( 'Manage sessions', 'mankai-crm' ) );
		foreach ( $manage as $row ) {
			$children[] = $row;
		}
	}
	if ( ! empty( $setup ) ) {
		$children[] = mankai_admin_portal_nav_heading_row( __( 'Booking setup', 'mankai-crm' ) );
		foreach ( $setup as $row ) {
			$children[] = $row;
		}
	}

	$route = $mod_sessions ? 'sessions' : (string) ( $manage ? $manage[0]['route'] : $setup[0]['route'] );
	$url   = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( $route ) : '';

	return array(
		'label'       => __( 'Sessions', 'mankai-crm' ),
		'route'       => $route,
		'url'         => $url,
		'icon'        => $icon['sessions'],
		'peer_routes' => array_values( array_unique( $peers ) ),
		'children'    => $children,
	);
}

/**
 * Galleries as a top-level bar item (no dropdown, no caret).
 *
 * Promoted out of the Sessions dropdown: galleries are their own destination and
 * follow the galleries module alone — a studio can run galleries with the
 * sessions module off, and then Sessions is not in the bar to hang them under.
 *
 * @return array<string, mixed>|null Null when the galleries module or route is absent.
 */
function mankai_admin_portal_get_galleries_top_nav_item() {
	$map = function_exists( 'mankai_admin_portal_get_route_map' ) ? mankai_admin_portal_get_route_map() : array();
	if ( ! isset( $map['galleries'] ) ) {
		return null;
	}
	if ( ! function_exists( 'mankai_portal_module_enabled' ) || ! mankai_portal_module_enabled( 'galleries' ) ) {
		return null;
	}
	$icon = mankai_admin_portal_get_nav_icon_set();

	return array(
		'label' => __( 'Galleries', 'mankai-crm' ),
		'route' => 'galleries',
		'url'   => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'galleries' ) : '',
		'icon'  => $icon['gallery'],
	);
}

/**
 * Money dropdown for the flat top bar.
 *
 * Three headed runs in one flat panel:
 *   Client billing    — Invoices · Quotes
 *   Bookkeeping       — Payments · Expenses
 *   Discounts & credit — Coupons · Gift Cards
 *
 * The two ledgers are plain rows under a Bookkeeping heading, so the panel
 * never goes a third level deep.
 *
 * @return array<string, mixed>|null
 */
function mankai_admin_portal_get_money_top_nav_item() {
	$map   = function_exists( 'mankai_admin_portal_get_route_map' ) ? mankai_admin_portal_get_route_map() : array();
	$has   = static function ( $slug ) use ( $map ) {
		return isset( $map[ $slug ] );
	};
	$icon  = mankai_admin_portal_get_nav_icon_set();
	$peers = array();

	// Invoices first: what a studio sends most. billing-status redirects to it.
	$billing = array(
		array(
			'label'        => __( 'Invoices', 'mankai-crm' ),
			'route'        => 'invoices',
			'icon'         => $icon['finance'],
			'alias_routes' => array( 'billing-status' ),
		),
		array(
			'label' => __( 'Quotes', 'mankai-crm' ),
			'route' => 'quotes',
			'icon'  => $icon['sales'],
		),
	);
	$peers[] = 'invoices';
	$peers[] = 'billing-status';
	$peers[] = 'quotes';

	$books = array();
	if ( $has( 'payment-records' ) ) {
		$books[] = array(
			'label' => __( 'Payments', 'mankai-crm' ),
			'route' => 'payment-records',
			'icon'  => $icon['finance'],
		);
		$peers[] = 'payment-records';
	}
	if ( $has( 'expenses' ) ) {
		$books[] = array(
			'label' => __( 'Expenses', 'mankai-crm' ),
			'route' => 'expenses',
			'icon'  => $icon['finance'],
		);
		$peers[] = 'expenses';
	}

	$credit = array();
	if ( $has( 'coupons' ) ) {
		$credit[] = array(
			'label' => __( 'Coupons', 'mankai-crm' ),
			'route' => 'coupons',
			'icon'  => $icon['sales'],
		);
		$peers[]  = 'coupons';
	}
	if ( $has( 'gift-cards' ) ) {
		$credit[] = array(
			'label' => __( 'Gift Cards', 'mankai-crm' ),
			'route' => 'gift-cards',
			'icon'  => $icon['sales'],
		);
		$peers[]  = 'gift-cards';
	}

	$children = array();
	foreach ( array(
		array( __( 'Client billing', 'mankai-crm' ), $billing ),
		array( __( 'Bookkeeping', 'mankai-crm' ), $books ),
		array( __( 'Discounts & credit', 'mankai-crm' ), $credit ),
	) as $run ) {
		list( $heading, $rows ) = $run;
		if ( empty( $rows ) ) {
			continue;
		}
		$children[] = mankai_admin_portal_nav_heading_row( $heading );
		foreach ( $rows as $row ) {
			$children[] = $row;
		}
	}

	if ( empty( $children ) ) {
		return null;
	}

	$url = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'invoices' ) : '';

	return array(
		'label'       => __( 'Money', 'mankai-crm' ),
		'route'       => 'money',
		'url'         => $url,
		'icon'        => $icon['finance'],
		'nav_group'   => true,
		// Three headed runs read as tight and cramped in a single column at this
		// length (same threshold Studio crossed with its three columns) — mega
		// panel, same as Studio.
		'nav_mega'    => true,
		'peer_routes' => array_values( array_unique( $peers ) ),
		'children'    => $children,
	);
}

/**
 * Studio mega-panel for the flat top bar — three columns under one surface.
 *
 *   Templates          — Forms · Document Templates · Email Templates
 *   Workflows & files  — Workflows · Files
 *   Print shop         — Print Orders · Products
 *
 * Absorbs the retired Tools and Content dropdowns. `children` is ONE flat array
 * of heading rows + item rows; a heading opens a new column in the desktop panel
 * ({@see mankai_admin_portal_render_nav_subnav_html()} with `nav_mega`) and reads as
 * a plain section label everywhere the panel collapses to a single column (the
 * mobile dock sheet, the flag-off left rail). Every row is a plain link:
 * Portfolio's and Blog's Archives / Categories are buttons on their own page
 * now, kept here only as alias + peer routes for active-state highlighting.
 *
 * The Print shop column simply disappears when no print page exists (the rows
 * come from {@see mankai_admin_portal_get_print_nav_rows()}); the website rows now live in
 * the Marketing section.
 *
 * @return array<string, mixed>|null
 */
function mankai_admin_portal_get_studio_top_nav_item() {
	$icon  = mankai_admin_portal_get_nav_icon_set();
	$peers = array();

	$templates = array(
		array(
			'label' => __( 'Forms', 'mankai-crm' ),
			'route' => 'forms',
			'icon'  => $icon['forms'],
		),
		array(
			'label' => __( 'Document Templates', 'mankai-crm' ),
			'route' => 'doc-templates',
			'icon'  => isset( $icon['docs'] ) ? $icon['docs'] : $icon['content'],
		),
		array(
			'label' => __( 'Email Templates', 'mankai-crm' ),
			'route' => 'email-customizer',
			'icon'  => isset( $icon['mail'] ) ? $icon['mail'] : $icon['inbox'],
		),
	);

	$work = array(
		array(
			'label' => __( 'Workflows', 'mankai-crm' ),
			'route' => 'workflows',
			'icon'  => $icon['automation'],
		),
		array(
			'label' => __( 'Files', 'mankai-crm' ),
			'route' => 'studio-storage',
			'icon'  => $icon['storage'],
		),
	);

	foreach ( array_merge( $templates, $work ) as $row ) {
		$peers[] = (string) $row['route'];
	}

	$children = array();
	foreach ( array(
		array( __( 'Templates', 'mankai-crm' ), $templates ),
		array( __( 'Workflows & files', 'mankai-crm' ), $work ),
		array( __( 'Print shop', 'mankai-crm' ), mankai_admin_portal_get_print_nav_rows() ),
	) as $column ) {
		list( $heading, $rows ) = $column;
		if ( empty( $rows ) ) {
			continue;
		}
		$children[] = mankai_admin_portal_nav_heading_row( $heading );
		foreach ( $rows as $row ) {
			$children[] = $row;
		}
	}

	if ( empty( $children ) ) {
		return null;
	}

	/**
	 * Filter the Studio mega-panel children (heading rows included).
	 *
	 * @param array<int, array<string, mixed>> $children Flat heading + row list.
	 */
	$children = apply_filters( 'mankai_admin_portal_studio_top_nav_children', $children );

	$url = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'forms' ) : '';

	return array(
		'label'       => __( 'Studio', 'mankai-crm' ),
		'route'       => 'studio',
		'url'         => $url,
		'icon'        => $icon['automation'],
		'nav_group'   => true,
		'nav_mega'    => true,
		'peer_routes' => array_values( array_unique( array_merge( $peers, mankai_admin_portal_nav_children_routes( $children ) ) ) ),
		'children'    => $children,
	);
}

/**
 * Clients dropdown for the flat top bar — All Clients + Messages.
 *
 * Replaces the "Today" group. Messages is a plain link — archived chats and
 * quick responses are buttons on the Messages page itself. Calendar moved to
 * the Sessions dropdown, where a calendar of sessions belongs; nothing that was
 * in Today was dropped.
 *
 * @return array<string, mixed>
 */
function mankai_admin_portal_get_clients_top_nav_item() {
	$icon     = mankai_admin_portal_get_nav_icon_set();
	$children = array();

	$children[] = array(
		'label'        => __( 'All Clients', 'mankai-crm' ),
		'route'        => 'users',
		'icon'         => $icon['clients'],
		'alias_routes' => array( 'leads' ),
	);

	/*
	 * Plain link, no submenu: Archived chats and Quick responses are icon
	 * buttons on the Messages masthead now. The shared helper still supplies the
	 * label (it carries the unread badge) and icon, but its `children` are
	 * deliberately not pulled through — the helper stays nested for its two
	 * sidebar callers. Both former child routes ride along as aliases so this
	 * row keeps highlighting while you are on one.
	 */
	$conv       = mankai_admin_portal_get_conversations_nav_item( $icon );
	$children[] = array(
		'label'        => isset( $conv['label'] ) ? $conv['label'] : __( 'Messages', 'mankai-crm' ),
		'route'        => isset( $conv['route'] ) ? $conv['route'] : 'conversations',
		'icon'         => isset( $conv['icon'] ) ? $conv['icon'] : $icon['messages'],
		'raw_label'    => ! empty( $conv['raw_label'] ),
		'alias_routes' => array( 'communications', 'comm-settings', 'conversations-archive', 'quick-emails' ),
	);

	return array(
		'label'       => __( 'Clients', 'mankai-crm' ),
		'route'       => 'users',
		'url'         => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'users' ) : '',
		'icon'        => $icon['clients'],
		'nav_group'   => true,
		'peer_routes' => array( 'leads', 'conversations', 'communications', 'comm-settings', 'conversations-archive', 'quick-emails' ),
		'children'    => $children,
	);
}

/**
 * The single persistent top bar: every group is always visible.
 *
 * Overview · Sessions · Clients · Galleries · Money · Marketing · Studio.
 * Replaces the workspace switcher, which swapped one flat list for another.
 * Settings is NOT here — it is an icon in the bar's utility zone (see the shell).
 *
 * @param bool|null $is_photographer Mode (null resolves from the sessions module).
 * @return array{key:string,label:string,items:array<int,array<string,mixed>>}
 */
function mankai_admin_portal_get_flat_top_nav_group( $is_photographer = null ) {
	if ( null === $is_photographer ) {
		$is_photographer = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
	}
	$icon  = mankai_admin_portal_get_nav_icon_set();
	$items = array();

	$items[] = array(
		'label' => __( 'Overview', 'mankai-crm' ),
		'route' => '',
		'icon'  => $icon['home'],
	);

	// Sessions, or Calendar alone when the sessions module is off.
	$sessions = mankai_admin_portal_get_sessions_top_nav_item( $is_photographer );
	if ( null !== $sessions ) {
		$items[] = $sessions;
	}

	$items[] = mankai_admin_portal_get_clients_top_nav_item();

	foreach ( array(
		mankai_admin_portal_get_galleries_top_nav_item(),
		mankai_admin_portal_get_money_top_nav_item(),
		mankai_admin_portal_get_marketing_top_nav_item(),
		mankai_admin_portal_get_studio_top_nav_item(),
	) as $group_item ) {
		if ( null !== $group_item ) {
			$items[] = $group_item;
		}
	}

	/**
	 * Filter the persistent flat top-bar items.
	 *
	 * @param array<int, array<string, mixed>> $items           Top-level nav items.
	 * @param bool                             $is_photographer Mode.
	 */
	$items = apply_filters( 'mankai_admin_portal_flat_top_nav_items', $items, $is_photographer );

	return array(
		'key'   => 'primary',
		'label' => '',
		'items' => $items,
	);
}

/**
 * Mode-native workspace items for the reserved slots (between Dashboard/Today
 * and Clients). Sessions / Session Types / Galleries follow module
 * dimmers. Appointments never appear here. Shared workspaces must never
 * live here — see docs/DESIGN-SYSTEM-NAVIGATION.md.
 *
 * @param bool $is_photographer Unused for item selection (kept for signature BC).
 * @return array<int, array<string, mixed>>
 */
function mankai_admin_portal_get_native_slot_items( $is_photographer ) {
	unset( $is_photographer );
	$map  = mankai_admin_portal_get_route_map();
	$has  = static function ( $slug ) use ( $map ) {
		return isset( $map[ $slug ] );
	};
	$icon = mankai_admin_portal_get_nav_icon_set();

	$mod_sessions  = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
	$mod_galleries = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'galleries' );

	$items = array();

	if ( $mod_sessions ) {
		$items[] = array(
			'label' => __( 'Sessions', 'mankai-crm' ),
			'route' => 'sessions',
			'icon'  => $icon['sessions'],
		);
	}

	if ( $mod_galleries && $has( 'galleries' ) ) {
		$galleries_peer = array();
		foreach ( array( 'print-orders', 'print-products' ) as $print_route ) {
			if ( $has( $print_route ) ) {
				$galleries_peer[] = $print_route;
			}
		}
		$galleries_item = array(
			'label' => __( 'Galleries', 'mankai-crm' ),
			'route' => 'galleries',
			'icon'  => $icon['gallery'],
		);
		if ( ! empty( $galleries_peer ) ) {
			$galleries_item['peer_routes'] = $galleries_peer;
		}
		$items[] = $galleries_item;
	}

	if ( $mod_sessions && $has( 'session-types' ) ) {
		$items[] = array(
			'label' => __( 'Session Types', 'mankai-crm' ),
			'route' => 'session-types',
			'icon'  => isset( $icon['session_type'] ) ? $icon['session_type'] : $icon['sessions'],
		);
	}

	return $items;
}

/**
 * Workspace registry: ordered groups of sidebar workspaces for the active
 * shell. This is the single source of truth the sidebar and mobile dock
 * derive from (see docs/DESIGN-SYSTEM-NAVIGATION.md).
 *
 * Phase 1 (navigation redesign): grouped flat sidebar. No `children` arrays —
 * former sub-pages are peer routes (parent highlighting) reachable from their
 * workspace, the command palette, or Settings. The `footer` group is pinned
 * to the sidebar bottom by the renderer.
 *
 * RETAINED as flag-OFF SoT (Prompt 19 dual-chrome). Finance / Automations /
 * Library parents remain for flag-off / dual-chrome rollback.
 *
 * Group shape: array( 'key' => string, 'label' => string, 'items' => array ).
 *
 * @param bool $is_photographer Photographer vs developer workflow.
 * @return array<int, array<string, mixed>>
 */
function mankai_admin_portal_get_shell_workspaces( $is_photographer ) {
	$map  = mankai_admin_portal_get_route_map();
	$has  = static function ( $slug ) use ( $map ) {
		return isset( $map[ $slug ] );
	};
	$icon = mankai_admin_portal_get_nav_icon_set();

	// ── Daily work: Dashboard, native slots, Clients, Inbox, Calendar ──
	$daily = array();

	$daily[] = array(
		'label' => __( 'Dashboard', 'mankai-crm' ),
		'route' => '',
		'icon'  => $icon['home'],
	);

	foreach ( mankai_admin_portal_get_native_slot_items( $is_photographer ) as $native ) {
		$daily[] = $native;
	}

	$daily[] = array(
		'label'       => __( 'Clients', 'mankai-crm' ),
		'route'       => 'users',
		'icon'        => $icon['clients'],
		'peer_routes' => array( 'leads' ),
	);

	$daily[] = mankai_admin_portal_get_conversations_nav_item( $icon );

	$daily[] = array(
		'label' => __( 'Calendar', 'mankai-crm' ),
		'route' => 'calendar',
		'icon'  => $icon['calendar'],
	);

	// ── Business: Finance (absorbs Sales), Website (absorbs Content), Automations ──
	$business = array();

	$finance_peers = array( 'invoices', 'payment-records', 'billing-status', 'expenses', 'coupons', 'gift-cards' );
	if ( ! $is_photographer ) {
		// Photography claims print routes for Galleries; the project shell
		// keeps any print commerce with the money workspace.
		foreach ( array( 'print-orders', 'print-products' ) as $print_route ) {
			if ( $has( $print_route ) ) {
				$finance_peers[] = $print_route;
			}
		}
	}
	$business[] = array(
		'label'       => __( 'Finance', 'mankai-crm' ),
		'route'       => 'quotes',
		'icon'        => $icon['finance'],
		'peer_routes' => $finance_peers,
	);

	$website_peers = array();
	foreach ( array( 'website', 'theme-wp-admin', 'website-testimonials', 'website-testimonial-incentives', 'website-blog', 'website-blog-categories', 'website-blog-archives', 'website-public-galleries', 'website-public-galleries-categories', 'website-public-galleries-archives', 'website-session-offerings', 'website-session-offerings-categories', 'website-session-offerings-archives' ) as $web_route ) {
		if ( $has( $web_route ) ) {
			$website_peers[] = $web_route;
		}
	}
	$website_route = $has( 'website' ) ? 'website' : '';
	if ( '' === $website_route ) {
		// Website hub route absent (theme not active): land on the first
		// available website content hub so the workspace stays reachable.
		foreach ( array( 'website-testimonials', 'website-blog', 'website-public-galleries', 'website-session-offerings' ) as $content_route ) {
			if ( $has( $content_route ) ) {
				$website_route = $content_route;
				break;
			}
		}
	}
	if ( '' !== $website_route ) {
		$business[] = array(
			'label'       => __( 'Website', 'mankai-crm' ),
			'route'       => $website_route,
			'icon'        => $icon['website'],
			'peer_routes' => $website_peers,
		);
	}

	$business[] = array(
		'label'       => __( 'Automations', 'mankai-crm' ),
		'route'       => 'workflows',
		'icon'        => $icon['automation'],
		'peer_routes' => array( 'forms', 'email-customizer', 'doc-templates' ),
	);

	// ── Footer (pinned): Settings ──
	// One Settings entry. The website hub is a group inside the shared
	// Settings rail now (see mankai_admin_portal_get_combined_settings_panel_tree),
	// so a second footer row for it would be a duplicate destination.
	// UX-001: work-type editors (session/appointment types) now highlight
	// their owning workspace to match the masthead tab strip; they remain
	// linked from Settings → Work.
	$settings_peers = array( 'system-health' );
	// Appointment Types is hidden (Prompt 15 redirects). Session Types is a
	// Studio / native-slot direct when the sessions module is on.
	$footer   = array();
	$footer[] = array(
		'label'       => __( 'Settings', 'mankai-crm' ),
		'route'       => 'settings',
		'icon'        => $icon['settings'],
		'peer_routes' => $settings_peers,
		'side_panel'  => 'studio',
	);

	$groups   = array(
		array(
			'key'   => 'daily',
			'label' => __( 'Daily work', 'mankai-crm' ),
			'items' => $daily,
		),
		array(
			'key'   => 'business',
			'label' => __( 'Business', 'mankai-crm' ),
			'items' => $business,
		),
	);
	$groups[] = array(
		'key'   => 'footer',
		'label' => '',
		'items' => $footer,
	);

	return $groups;
}

/**
 * Shell workspace groups for the current chrome context (flag-aware).
 *
 * Flag off / null route → legacy {@see mankai_admin_portal_get_shell_workspaces()}.
 * Flag on → ONE persistent flat group ({@see mankai_admin_portal_get_flat_top_nav_group()})
 * plus the Settings footer. The route no longer selects which list is visible:
 * every group is always there, with dropdowns for the ones that have children.
 *
 * @param bool        $is_photographer Photographer vs developer.
 * @param string|null $active_route    Current route; null = always legacy (dock/mobile helpers).
 * @return array<int, array<string, mixed>>
 */
function mankai_admin_portal_get_shell_workspaces_for_context( $is_photographer, $active_route = null ) {
	if ( null === $active_route
		|| ! function_exists( 'mankai_admin_portal_is_workspace_switcher_ui_enabled' )
		|| ! mankai_admin_portal_is_workspace_switcher_ui_enabled() ) {
		return mankai_admin_portal_get_shell_workspaces( $is_photographer );
	}

	$primary = mankai_admin_portal_get_flat_top_nav_group( $is_photographer );
	if ( empty( $primary['items'] ) ) {
		return mankai_admin_portal_get_shell_workspaces( $is_photographer );
	}

	$groups = array( $primary );
	$legacy = mankai_admin_portal_get_shell_workspaces( $is_photographer );
	foreach ( $legacy as $group ) {
		if ( isset( $group['key'] ) && 'footer' === $group['key'] ) {
			$groups[] = $group;
			break;
		}
	}

	/**
	 * Filter shell groups when the flat top bar is active.
	 *
	 * @param array<int, array<string, mixed>> $groups Groups.
	 * @param bool                             $is_photographer Mode.
	 * @param string                           $active_route Active route.
	 * @param string                           $chrome Group key ('primary').
	 */
	return apply_filters( 'mankai_admin_portal_flagged_shell_workspaces', $groups, $is_photographer, (string) $active_route, 'primary' );
}
