<?php
/**
 * The frame: the parts of the shell outside `<main>` that change from one route to another, as data, so an in-place
 * visit redraws them instead of loading the page (CONTRACT.md section 5c, "The frame").
 *
 * - mankai_app_frame_of() reads a route's frame from the shell drawn for it: the header's page title, the masthead
 *   (from mankai_admin_portal_masthead(), the function the shell draws it from), the top nav's marks, the dock's
 *   current item, the Settings tool, the shell classes and the quick-create modals.
 * - mankai_app_frame_apply() is the router's rules in PHP: it turns a shell drawn for one route into the shell of
 *   another from that route's frame. The browser's router does the same; the tests prove the two shells then match.
 * - mankai_app_shell_key_of() hashes the shell with every frame part cleared, so two routes share a key unless the
 *   page really is another shell (an editor, or another set of quick-create modals).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOMDocument's own properties (parentNode, nodeName, childNodes, textContent).

/**
 * The quick-create modals the shell prints for a route, by name, from the rules the shell prints them by
 * (mankai_admin_portal_wrap() and mankai_portal_quick_create_module_owned_by()): every one except where the page
 * prints its own copy inside `<main>` instead (mankai_app_frame_owned_by()). The shell key counts a dialog the
 * route owns as kept, so owning one does not make another shell.
 *
 * @param string $route The route (its base segment decides).
 * @return string[] Names: `client`, `expense`, `payment`, and `module:<key>` for each registered module.
 */
function mankai_app_frame_modals_for( $route ) {
	$base    = (string) strtok( (string) $route, '/' );
	$modals  = array();
	$shell   = array(
		'client'  => 'mankai_render_quick_create_client_modal',
		'expense' => 'mankai_render_quick_create_expense_modal',
		'payment' => 'mankai_render_quick_create_payment_modal',
	);
	$owned   = mankai_app_frame_owned_by( $route );
	$is_shot = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
	foreach ( $shell as $name => $callback ) {
		if ( function_exists( $callback ) && ! in_array( $name, $owned, true ) ) {
			$modals[] = $name;
		}
	}
	if ( function_exists( 'mankai_portal_quick_create_module_owned_by' ) ) {
		foreach ( array_keys( mankai_portal_quick_create_modules_registry() ) as $key ) {
			if ( ! in_array( 'module:' . $key, $owned, true ) && ( 'session' !== $key || $is_shot ) ) {
				$modals[] = 'module:' . $key;
			}
		}
	}
	return $modals;
}

/**
 * The shell's dialogs a route may print its own copy of inside `<main>`, by name, each with the id of its root
 * element. A screen that draws its own copy owns that dialog: the shell key leaves these out, and the router takes
 * the shell's copy out of the document while the screen is shown (CONTRACT.md section 5c, "Dialogs a screen owns").
 *
 * @return array<string,string> Name => the root element's id.
 */
function mankai_app_frame_dialogs() {
	$dialogs = array(
		'client'  => 'cp-add-client-overlay',
		'expense' => 'cp-qc-expense-overlay',
	);
	if ( function_exists( 'mankai_portal_quick_create_modules_registry' ) ) {
		foreach ( mankai_portal_quick_create_modules_registry() as $key => $config ) {
			$dialogs[ 'module:' . $key ] = (string) $config['modal_id'];
		}
	}
	return $dialogs;
}

/**
 * The dialogs a route prints its own copy of (mankai_app_frame_dialogs() names), by the rules the shell leaves its copy
 * out by (src/shell/shell-quick-create.php).
 *
 * @param string $route The route (its base segment decides for the modules).
 * @return string[]
 */
function mankai_app_frame_owned_by( $route ) {
	$base  = (string) strtok( (string) $route, '/' );
	$owned = array();
	if ( function_exists( 'mankai_portal_quick_create_client_owned_by' ) ? mankai_portal_quick_create_client_owned_by( $route ) : 'users' === $route ) {
		$owned[] = 'client';
	}
	if ( 'expenses' === $route ) {
		$owned[] = 'expense';
	}
	if ( function_exists( 'mankai_portal_quick_create_module_owned_by' ) ) {
		foreach ( array_keys( mankai_portal_quick_create_modules_registry() ) as $key ) {
			if ( mankai_portal_quick_create_module_owned_by( $key, $base, $base ) ) {
				$owned[] = 'module:' . $key;
			}
		}
	}
	return $owned;
}

/**
 * The root ids of the dialogs a route owns, as the frame sends them (`owns`).
 *
 * @param string $route The route.
 * @return string[]
 */
function mankai_app_frame_owned_ids( $route ) {
	return array_values( array_intersect_key( mankai_app_frame_dialogs(), array_flip( mankai_app_frame_owned_by( $route ) ) ) );
}

/**
 * What makes a route another kind of page around `<main>`: an editor. The builder layout is not one: outside
 * `<main>` it is only the body class `cp-portal-layout--builder` (in `bodyClasses`) and a masthead left out (in the
 * frame). Part of the shell key.
 *
 * @param string $route  The route.
 * @param bool   $editor Whether the screen says it is an editor (src/app/switch.php, `editor`).
 * @return array{editor:bool}
 */
function mankai_app_frame_chrome( $route, $editor = false ) {
	$base = (string) strtok( (string) $route, '?' );
	/**
	 * Routes that are editors, each a page of its own (a visit to or from one is a page load).
	 *
	 * @param string[] $routes Route names.
	 */
	$editors = (array) apply_filters( 'mankai_app_editor_routes', array( 'invoices-edit', 'quotes-edit' ) );
	return array(
		'editor' => $editor
			|| in_array( $base, $editors, true )
			|| ( function_exists( 'mankai_admin_portal_is_fullbleed_editor_request' ) && mankai_admin_portal_is_fullbleed_editor_request( $base ) )
			|| ( function_exists( 'mankai_admin_portal_editor_forces_fullscreen' ) && mankai_admin_portal_editor_forces_fullscreen( $base ) ),
	);
}

/**
 * Load shell markup into a DOM, with a wrapper so it can be written back as it came.
 *
 * @param string $html Shell markup.
 * @return array{0:DOMDocument,1:DOMXPath,2:DOMElement}
 */
function mankai_app_frame_dom( $html ) {
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?><div id="mankai-app-frame-root">' . (string) $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
	libxml_clear_errors();
	$xpath = new DOMXPath( $doc );
	$root  = $xpath->query( '//*[@id="mankai-app-frame-root"]' )->item( 0 );
	return array( $doc, $xpath, $root );
}

/**
 * Write a DOM loaded by mankai_app_frame_dom() back to markup.
 *
 * @param DOMDocument $doc  The document.
 * @param DOMElement  $root Its wrapper.
 * @return string
 */
function mankai_app_frame_html( DOMDocument $doc, DOMElement $root ) {
	$out = '';
	foreach ( $root->childNodes as $node ) {
		$out .= $doc->saveHTML( $node );
	}
	return $out;
}

/**
 * An XPath test for an element carrying a class.
 *
 * @param string $name Class.
 * @return string
 */
function mankai_app_frame_has_class( $name ) {
	return 'contains(concat(" ", normalize-space(@class), " "), " ' . $name . ' ")';
}

/**
 * Whether an element carries a class.
 *
 * @param DOMElement $el   Element.
 * @param string     $name Class.
 * @return bool
 */
function mankai_app_frame_class_on( DOMElement $el, $name ) {
	return in_array( $name, preg_split( '/\s+/', trim( (string) $el->getAttribute( 'class' ) ) ), true );
}

/**
 * Add or remove a class, keeping the others in their order.
 *
 * @param DOMElement $el   Element.
 * @param string     $name Class.
 * @param bool       $on   Whether it is wanted.
 * @return void
 */
function mankai_app_frame_class( DOMElement $el, $name, $on ) {
	$list = array_values( array_filter( preg_split( '/\s+/', trim( (string) $el->getAttribute( 'class' ) ) ) ) );
	$has  = in_array( $name, $list, true );
	if ( $on && ! $has ) {
		$list[] = $name;
	} elseif ( ! $on && $has ) {
		$list = array_values( array_diff( $list, array( $name ) ) );
	}
	$el->setAttribute( 'class', implode( ' ', $list ) );
}

/**
 * Set or remove an attribute.
 *
 * @param DOMElement  $el    Element.
 * @param string      $name  Attribute.
 * @param string|null $value Value, or null to remove it.
 * @return void
 */
function mankai_app_frame_attr( DOMElement $el, $name, $value ) {
	if ( null === $value ) {
		$el->removeAttribute( $name );
	} elseif ( '' === (string) $value ) {
		if ( ! $el->hasAttribute( $name ) ) {
			$el->setAttributeNode( new DOMAttr( $name ) ); // A bare attribute (`hidden`), as the shell prints it.
		}
	} else {
		$el->setAttribute( $name, (string) $value );
	}
}

/**
 * The top nav's keyed links (the phone list inside the sidebar is the dock's).
 *
 * @param DOMXPath $xpath The document.
 * @return DOMNodeList<DOMElement>
 */
function mankai_app_frame_nav_links( DOMXPath $xpath ) {
	return $xpath->query( '//*[@id="cp-admin-portal-sidebar"]//a[@data-cp-nav-key][not(' . mankai_app_frame_has_class( 'cp-admin-portal-mobile-nav-link' ) . ')]' );
}

/**
 * A route's frame, read from the shell drawn for it.
 *
 * @param string $html  The shell (mankai_admin_portal_wrap()) for the route.
 * @param string $route The route.
 * @return array<string,mixed> See CONTRACT.md section 5c, "The frame".
 */
function mankai_app_frame_of( $html, $route ) {
	list( , $xpath ) = mankai_app_frame_dom( $html );
	$nav             = array(
		'current'     => array(),
		'active'      => array(),
		'childActive' => array(),
		'related'     => array(),
		'expanded'    => array(),
		'forced'      => array(),
	);
	foreach ( mankai_app_frame_nav_links( $xpath ) as $a ) {
		$key = (string) $a->getAttribute( 'data-cp-nav-key' );
		$li  = $a->parentNode instanceof DOMElement ? $a->parentNode->parentNode : null;
		$li  = $li instanceof DOMElement && 'li' === $li->nodeName ? $li : ( $a->parentNode instanceof DOMElement && 'li' === $a->parentNode->nodeName ? $a->parentNode : null );
		if ( 'page' === $a->getAttribute( 'aria-current' ) ) {
			$nav['current'][] = $key;
		}
		if ( mankai_app_frame_class_on( $a, 'cp-admin-portal-nav-link--active' ) ) {
			$nav['active'][] = $key;
		}
		if ( mankai_app_frame_class_on( $a, 'cp-admin-portal-nav-link--related' ) ) {
			$nav['related'][] = $key;
		}
		if ( $li && mankai_app_frame_class_on( $li, 'cp-admin-portal-nav-item--child-active' ) ) {
			$nav['childActive'][] = $key;
		}
	}
	foreach ( $xpath->query( '//*[@data-ap-subnav]' ) as $ul ) {
		if ( ! $ul->hasAttribute( 'hidden' ) ) {
			$nav['expanded'][] = (string) $ul->getAttribute( 'data-ap-subnav' );
		}
	}
	foreach ( $xpath->query( '//*[@data-ap-subnav-toggle][@data-ap-forced]' ) as $button ) {
		$nav['forced'][] = (string) $button->getAttribute( 'data-ap-subnav-toggle' );
	}
	$nav   = array_map( 'array_values', array_map( 'array_unique', $nav ) );
	$shell = $xpath->query( '//*[' . mankai_app_frame_has_class( 'cp-admin-portal-shell' ) . ']' )->item( 0 );
	$title = $xpath->query( '//*[' . mankai_app_frame_has_class( 'cp-admin-portal-header__page-title' ) . ']' )->item( 0 );
	$tool  = $xpath->query( '//*[' . mankai_app_frame_has_class( 'cp-admin-portal-sidebar__dock-tool--settings' ) . ']' )->item( 0 );
	return array(
		'title'          => $title ? (string) $title->textContent : '',
		'nav'            => $nav,
		'masthead'       => mankai_app_frame_masthead( $route ),
		'noPageChrome'   => $shell instanceof DOMElement && mankai_app_frame_class_on( $shell, 'cp-admin-portal-shell--no-page-chrome' ),
		'settingsLayout' => $shell instanceof DOMElement && mankai_app_frame_class_on( $shell, 'cp-admin-portal-shell--settings-layout' ),
		'dock'           => mankai_app_frame_dock( $route ),
		'settings'       => $tool instanceof DOMElement && mankai_app_frame_class_on( $tool, 'cp-admin-portal-sidebar__dock-tool--active' ),
		'rail'           => mankai_app_frame_rail_of( $xpath ),
		'modals'         => mankai_app_frame_modals_for( $route ),
		'owns'           => mankai_app_frame_owned_ids( $route ),
	);
}

/**
 * The Settings rail's rows (a rail row is a link; a parent row is a disclosure holding its rows).
 *
 * @param DOMXPath $xpath The document.
 * @param string   $what  `a` for the rows, `details` for the parents.
 * @return DOMNodeList<DOMElement>
 */
function mankai_app_frame_rail_rows( DOMXPath $xpath, $what ) {
	$class = 'a' === $what ? 'cp-settings-item' : 'cp-settings-disclosure';
	return $xpath->query( '//*[@data-cp-side-panel]//' . $what . '[@data-settings-id][' . mankai_app_frame_has_class( $class ) . ']' );
}

/**
 * The Settings rail's current row (its `data-settings-id`), '' when there is no rail or no row is current.
 *
 * @param DOMXPath $xpath The document.
 * @return string
 */
function mankai_app_frame_rail_of( DOMXPath $xpath ) {
	foreach ( mankai_app_frame_rail_rows( $xpath, 'a' ) as $a ) {
		if ( 'page' === $a->getAttribute( 'aria-current' ) ) {
			return (string) $a->getAttribute( 'data-settings-id' );
		}
	}
	return '';
}

/**
 * The Settings rail as mankai_admin_portal_render_settings_panel_item_html() marks it: the current row lit, and
 * the parent holding it open.
 *
 * @param DOMXPath $xpath  The document.
 * @param string   $active The current row's id ('' for none).
 * @return void
 */
function mankai_app_frame_apply_rail( DOMXPath $xpath, $active ) {
	foreach ( mankai_app_frame_rail_rows( $xpath, 'a' ) as $a ) {
		$on = '' !== $active && $a->getAttribute( 'data-settings-id' ) === $active;
		mankai_app_frame_class( $a, 'is-active', $on );
		mankai_app_frame_attr( $a, 'aria-current', $on ? 'page' : null );
	}
	foreach ( mankai_app_frame_rail_rows( $xpath, 'details' ) as $details ) {
		$open = '' !== $active && $details->getAttribute( 'data-settings-id' ) === $active;
		foreach ( $xpath->query( './/a[@data-settings-id]', $details ) as $row ) {
			$open = $open || ( '' !== $active && $row->getAttribute( 'data-settings-id' ) === $active );
		}
		mankai_app_frame_attr( $details, 'open', $open ? '' : null );
		foreach ( $xpath->query( './summary', $details ) as $summary ) {
			mankai_app_frame_class( $summary, 'is-open', $open );
		}
	}
}

/**
 * The dock's current item for a route: the key its dock and phone-list items carry (`_home` for the Overview).
 *
 * @param string $route The route.
 * @return string
 */
function mankai_app_frame_dock( $route ) {
	$dock = function_exists( 'mankai_admin_portal_normalize_mobile_active_route' ) ? (string) mankai_admin_portal_normalize_mobile_active_route( $route ) : (string) $route;
	return '' !== $dock ? $dock : '_home';
}

/**
 * The masthead as the frame sends it.
 *
 * @param string $route The route.
 * @return array{label:string,aria:string,tabs:array<int,array{label:string,url:string,current:bool}>}|null
 */
function mankai_app_frame_masthead( $route ) {
	$masthead = function_exists( 'mankai_admin_portal_masthead' ) ? mankai_admin_portal_masthead( (string) $route ) : null;
	if ( ! is_array( $masthead ) ) {
		return null;
	}
	$tabs = array();
	foreach ( $masthead['tabs'] as $tab ) {
		$tabs[] = array(
			'label'   => (string) $tab['label'],
			'url'     => mankai_app_url( (string) $tab['url'] ),
			'current' => (bool) $tab['current'],
		);
	}
	return array(
		'label' => (string) $masthead['label'],
		'aria'  => (string) $masthead['aria'],
		'tabs'  => $tabs,
	);
}


/**
 * The router's rules: the shell drawn for one route, turned into another route's shell from that route's frame.
 *
 * @param string              $html       The shell drawn for some route.
 * @param array<string,mixed> $frame      The other route's frame (mankai_app_frame_of()).
 * @param string              $return_url The account panel's return address for the new address (the router builds it
 *                                        from the address: the address without `cp_account` and the phone's account
 *                                        notices, then `cp_account=1` added last).
 * @return string The new shell. (Modals are never redrawn: two routes with other modals have other shell keys.)
 */
function mankai_app_frame_apply( $html, array $frame, $return_url ) {
	list( $doc, $xpath, $root ) = mankai_app_frame_dom( $html );
	mankai_app_frame_apply_header( $doc, $xpath, $frame );
	mankai_app_frame_apply_nav( $xpath, (array) $frame['nav'] );
	mankai_app_frame_apply_dock( $xpath, $frame );
	mankai_app_frame_apply_rail( $xpath, (string) ( $frame['rail'] ?? '' ) );
	foreach ( $xpath->query( '//input[@name="cp_mkportal_return_url"]' ) as $input ) {
		$input->setAttribute( 'value', (string) $return_url );
	}
	mankai_app_frame_cut_dialogs( $xpath, (array) ( $frame['owns'] ?? array() ) );
	return mankai_app_frame_html( $doc, $root );
}

/**
 * Takes dialogs out of a shell by their root ids: the shell's copies of the dialogs a route owns (the router holds
 * them while that route is shown and puts them back after) or, for the shell key, every dialog a route may own.
 *
 * @param DOMXPath $xpath The shell.
 * @param string[] $ids   Root element ids.
 * @return void
 */
function mankai_app_frame_cut_dialogs( DOMXPath $xpath, array $ids ) {
	foreach ( $ids as $id ) {
		foreach ( iterator_to_array( $xpath->query( '//*[@id="' . preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $id ) . '"]' ) ) as $el ) {
			$el->parentNode->removeChild( $el );
		}
	}
}

/**
 * Header and shell classes: the page title, the masthead tabs, and the shell's chrome classes.
 *
 * @param DOMDocument         $doc   The document.
 * @param DOMXPath            $xpath The document.
 * @param array<string,mixed> $frame The frame.
 * @return void
 */
function mankai_app_frame_apply_header( DOMDocument $doc, DOMXPath $xpath, array $frame ) {
	$masthead = is_array( $frame['masthead'] ?? null ) ? $frame['masthead'] : null;
	foreach ( $xpath->query( '//*[' . mankai_app_frame_has_class( 'cp-admin-portal-header__page-title' ) . ']' ) as $title ) {
		$title->textContent = (string) $frame['title'];
	}
	foreach ( $xpath->query( '//header[' . mankai_app_frame_has_class( 'cp-admin-portal-header' ) . ']' ) as $header ) {
		mankai_app_frame_class( $header, 'cp-admin-portal-header--with-tabs', null !== $masthead );
	}
	foreach ( $xpath->query( '//*[' . mankai_app_frame_has_class( 'cp-admin-portal-shell' ) . ']' ) as $shell ) {
		mankai_app_frame_class( $shell, 'cp-admin-portal-shell--with-masthead-tabs', null !== $masthead );
		mankai_app_frame_class( $shell, 'cp-admin-portal-shell--no-page-chrome', ! empty( $frame['noPageChrome'] ) );
		mankai_app_frame_class( $shell, 'cp-admin-portal-shell--settings-layout', ! empty( $frame['settingsLayout'] ) );
	}
	foreach ( $xpath->query( '//*[' . mankai_app_frame_has_class( 'cp-admin-portal-header__lead' ) . ']' ) as $lead ) {
		foreach ( iterator_to_array( $xpath->query( './/nav[' . mankai_app_frame_has_class( 'cp-ap-workspace-tabs--masthead' ) . ']', $lead ) ) as $old ) {
			$old->parentNode->removeChild( $old );
		}
		if ( null !== $masthead ) {
			$lead->appendChild( mankai_app_frame_tabs_node( $doc, $masthead ) );
		}
	}
}

/**
 * The masthead's view tabs as the shell prints them (mankai_admin_portal_masthead_tabs_html()).
 *
 * @param DOMDocument         $doc      The document.
 * @param array<string,mixed> $masthead The frame's masthead.
 * @return DOMElement
 */
function mankai_app_frame_tabs_node( DOMDocument $doc, array $masthead ) {
	$nav = $doc->createElement( 'nav' );
	$nav->setAttribute( 'class', 'cp-ap-workspace-tabs cp-ap-workspace-tabs--masthead' );
	$nav->setAttribute( 'aria-label', (string) $masthead['aria'] );
	foreach ( $masthead['tabs'] as $tab ) {
		$a = $doc->createElement( 'a' );
		$a->setAttribute( 'href', (string) $tab['url'] );
		$a->setAttribute( 'class', 'cp-ap-workspace-tabs__link' . ( $tab['current'] ? ' is-active' : '' ) );
		if ( $tab['current'] ) {
			$a->setAttribute( 'aria-current', 'page' );
		}
		$a->appendChild( $doc->createTextNode( (string) $tab['label'] ) );
		$nav->appendChild( $a );
	}
	return $nav;
}

/**
 * The top nav's marks by item key, and which submenus are open.
 *
 * @param DOMXPath            $xpath The document.
 * @param array<string,mixed> $nav   The frame's `nav`.
 * @return void
 */
function mankai_app_frame_apply_nav( DOMXPath $xpath, array $nav ) {
	$in = static function ( $which, $key ) use ( $nav ) {
		return in_array( (string) $key, (array) ( $nav[ $which ] ?? array() ), true );
	};
	foreach ( mankai_app_frame_nav_links( $xpath ) as $a ) {
		$key = (string) $a->getAttribute( 'data-cp-nav-key' );
		mankai_app_frame_class( $a, 'cp-admin-portal-nav-link--active', $in( 'active', $key ) );
		mankai_app_frame_class( $a, 'cp-admin-portal-nav-link--related', $in( 'related', $key ) );
		mankai_app_frame_attr( $a, 'aria-current', $in( 'current', $key ) ? 'page' : null );
		$li = $a->parentNode instanceof DOMElement ? $a->parentNode->parentNode : null;
		if ( $li instanceof DOMElement && 'li' === $li->nodeName ) {
			mankai_app_frame_class( $li, 'cp-admin-portal-nav-item--child-active', $in( 'childActive', $key ) );
		}
	}
	foreach ( $xpath->query( '//*[@data-ap-subnav]' ) as $ul ) {
		mankai_app_frame_attr( $ul, 'hidden', $in( 'expanded', $ul->getAttribute( 'data-ap-subnav' ) ) ? null : '' );
	}
	foreach ( $xpath->query( '//*[@data-ap-subnav-toggle]' ) as $button ) {
		$key = $button->getAttribute( 'data-ap-subnav-toggle' );
		mankai_app_frame_attr( $button, 'aria-expanded', $in( 'expanded', $key ) ? 'true' : 'false' );
		mankai_app_frame_attr( $button, 'data-ap-forced', $in( 'forced', $key ) ? '1' : null );
	}
}

/**
 * The dock's current item (and the phone list in the sidebar), and the Settings tool.
 *
 * @param DOMXPath            $xpath The document.
 * @param array<string,mixed> $frame The frame.
 * @return void
 */
function mankai_app_frame_apply_dock( DOMXPath $xpath, array $frame ) {
	$dock = (string) $frame['dock'];
	foreach ( $xpath->query( '//a[@data-cp-nav-key][' . mankai_app_frame_has_class( 'cp-admin-portal-dock__item' ) . ']' ) as $a ) {
		$on = $a->getAttribute( 'data-cp-nav-key' ) === $dock;
		mankai_app_frame_class( $a, 'is-active', $on );
		mankai_app_frame_attr( $a, 'aria-current', $on ? 'page' : null );
	}
	foreach ( $xpath->query( '//a[@data-cp-nav-key][' . mankai_app_frame_has_class( 'cp-admin-portal-mobile-nav-link' ) . ']' ) as $a ) {
		$on = $a->getAttribute( 'data-cp-nav-key' ) === $dock;
		mankai_app_frame_class( $a, 'cp-admin-portal-nav-link--active', $on );
		mankai_app_frame_attr( $a, 'aria-current', $on ? 'page' : null );
	}
	foreach ( $xpath->query( '//a[' . mankai_app_frame_has_class( 'cp-admin-portal-sidebar__dock-tool--settings' ) . ']' ) as $a ) {
		mankai_app_frame_class( $a, 'cp-admin-portal-sidebar__dock-tool--active', ! empty( $frame['settings'] ) );
		mankai_app_frame_attr( $a, 'aria-current', ! empty( $frame['settings'] ) ? 'page' : null );
	}
}

/**
 * The frame every shell is compared at for its key: nothing marked, no title, no masthead.
 *
 * @return array<string,mixed>
 */
function mankai_app_frame_neutral() {
	return array(
		'title'          => '',
		'nav'            => array(),
		'masthead'       => null,
		'noPageChrome'   => false,
		'settingsLayout' => false,
		'dock'           => '',
		'settings'       => false,
		'rail'           => '',
		'modals'         => array(),
		'owns'           => array(),
	);
}

/**
 * The shell key of drawn shell markup: the shell outside `<main>` with every frame part cleared and its per-person,
 * per-day values (nonces, the logout link's) masked and the dialogs a route may own left out, hashed with the
 * quick-create modals the route keeps or owns. Equal for two routes unless the page is another shell.
 *
 * @param string   $html   The shell's markup.
 * @param string[] $modals The route's modals and the dialogs it owns (mankai_app_frame_modals_for(),
 *                         mankai_app_frame_owned_by()), in any order.
 * @param bool[]   $chrome The route's page kind (mankai_app_frame_chrome()).
 * @return string
 */
function mankai_app_shell_key_of( $html, array $modals = array(), array $chrome = array() ) {
	$outside = (string) preg_replace( '#<main\b[^>]*>.*</main>#s', '<main></main>', (string) $html );
	$neutral = mankai_app_frame_neutral();
	// Every dialog a route may own is left out (a route that owns one prints no shell copy of it), and its name counts
	// whether the shell or the page prints it.
	$neutral['owns'] = array_values( mankai_app_frame_dialogs() );
	$masked          = (string) preg_replace( '/(nonce[^0-9a-f]{1,12})[0-9a-f]{10}\b/i', '$1N', (string) mankai_app_frame_apply( $outside, $neutral, '' ) );
	$masked          = mankai_app_shell_key_markup( $masked );
	$modals          = array_values( array_unique( $modals ) );
	sort( $modals );
	return mankai_app_version_of( array( $masked, $modals, $chrome ) );
}

/**
 * The markup a shell key is made of: the elements and text, without what only the FIRST draw in a request prints.
 * WordPress prints a script or a stylesheet link once per request (wp_print_scripts() marks each done) and some
 * dialogs' helpers print their data once, so the first shell drawn in a request carries scripts the later ones do
 * not. Which request drew a route's shell (a page load, the warm-up, a door call) then decided its key, and two
 * routes of one shell got different keys. Scripts and styles are not shell structure: the router loads a screen's own
 * (CONTRACT.md section 5c). Nor are the drawings of inline icons (the phone panels print some only in some requests),
 * nor the space between tags, which is only how the printer indented them.
 *
 * @param string $html The shell's markup with the frame parts cleared.
 * @return string
 */
function mankai_app_shell_key_markup( $html ) {
	$html = (string) preg_replace( '#<(script|style|noscript|svg)\b[^>]*>.*?</\1>#is', '', (string) $html );
	$html = (string) preg_replace( '#<link\b[^>]*>#i', '', $html );
	return trim( (string) preg_replace( '/>\s+</', '><', $html ) );
}
// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
