<?php
/**
 * Resource `session-types`, operation `editor`: the Session type editor's drawers as data.
 *
 * The drawers (src/features/session-types/edit-screen-drawers.php) are printed by one set of functions, which the PHP
 * page and the form state (editor-form.php) both print from. The app takes what they print and gives it to the browser
 * as element trees: a tag, its attributes and its children, with every word, placeholder, option and value as PHP
 * printed it for this type. The browser draws the trees and moves them (open, close, show, hide); it holds no markup of
 * its own for them, so a drawer cannot differ from the page's, and a word changed in PHP is changed here.
 *
 * Every drawer the page prints is here, with what a paid module prints into them through the page's hooks (the Pro
 * add-on rows, the availability fields, the Client changes drawer, a to-do steps drawer). A module's scripts are not
 * part of a drawer and are left out. Everything else must pass the same refusal as any server-made markup
 * (session-types-editor-guard.php); a drawer that does not is not sent and the editor answers with a failure.
 *
 * Read only when the operation is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A node of printed markup as an element tree: text is a string, an element is { tag, attrs, kids }.
 *
 * @param DOMNode $node A node of the form's document.
 * @return array<string,mixed>|string|null Null for a comment or a script.
 */
function mankai_app_session_types_editor_tree( DOMNode $node ) {
	if ( XML_TEXT_NODE === $node->nodeType ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- a property of PHP's DOM classes.
		return (string) $node->nodeValue; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- a property of PHP's DOM classes.
	}
	if ( ! $node instanceof DOMElement ) {
		return null;
	}
	$tag = strtolower( $node->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- a property of PHP's DOM classes.
	if ( in_array( $tag, array( 'script', 'style' ), true ) ) {
		return null;
	}
	$attrs = array();
	foreach ( $node->attributes as $attr ) {
		$value                = (string) $attr->value;
		$attrs[ $attr->name ] = $value;
	}
	$kids = array();
	foreach ( $node->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- a property of PHP's DOM classes.
		$kid = mankai_app_session_types_editor_tree( $child );
		if ( null !== $kid ) {
			$kids[] = $kid;
		}
	}
	return array(
		'tag'   => $tag,
		'attrs' => (object) $attrs,
		'kids'  => $kids,
	);
}

/**
 * A tree whose links are addresses of this app (after the tree has been checked as printed).
 *
 * @param array<string,mixed>|string $node A node of the tree.
 * @return array<string,mixed>|string
 */
function mankai_app_session_types_editor_tree_urls( $node ) {
	if ( ! is_array( $node ) ) {
		return $node;
	}
	if ( isset( $node['attrs']->href ) ) {
		$node['attrs']->href = mankai_app_url( $node['attrs']->href );
	}
	$node['kids'] = array_map( 'mankai_app_session_types_editor_tree_urls', $node['kids'] );
	return $node;
}

/**
 * The drawers of a type, as the page prints them for it, in the page's order.
 *
 * @param array<string,mixed> $item    Stored session type row (empty for a new type).
 * @param array<int,mixed>    $scripts Out: the scripts the drawers name (the pane model's entries: handle, src, globals, every).
 * @return array<int,array<string,mixed>>|null Null when a drawer is refused. Each: id (what the Edit pill names) and tree (the aside, header and footer in it).
 */
function mankai_app_session_types_editor_drawers( $item, array &$scripts = array() ) {
	// The page's printers name the scripts a module's drawer needs; captured, they are data the browser runs (the pane model, CONTRACT.md 5e), not markup.
	$parts   = array();
	$printed = mankai_app_pane_html(
		static function () use ( $item, &$parts ) {
			$parts = mankai_portal_session_type_editor_form_parts( $item );
			// The scripts the page prints after its own, where a module prints the script of a drawer it added (they come as data, like the drawers' own).
			do_action( 'mankai_portal_session_type_editor_scripts', (int) $parts['addons'] );
			// The scripts a module's drawer fields need before the page's own runs (the page lists them as its script's dependencies): queued here, so they come as data too.
			foreach ( (array) apply_filters( 'mankai_portal_session_type_editor_script_deps', array() ) as $dep ) {
				wp_enqueue_script( (string) $dep );
			}
		},
		true // A module with no answer in the browser yet leaves its script out; the others' still run.
	);
	if ( null === $printed ) {
		return null; // The drawers' markup holds what a server-made pane may not.
	}
	$scripts = $printed['scripts'];
	$doc     = mankai_portal_session_type_editor_form_document( $parts['drawers'] );
	$out     = array();
	foreach ( $doc ? mankai_portal_session_type_settle_find( $doc, '//aside[@data-ste-drawer-panel]' ) : array() as $aside ) {
		$tree = mankai_app_session_types_editor_tree( $aside );
		if ( '' !== mankai_app_session_types_editor_markup_problem( $doc, $aside ) || '' !== mankai_app_session_types_editor_tree_problem( $tree ) ) {
			return null;
		}
		$out[] = array(
			'id'   => $aside->getAttribute( 'data-ste-drawer-panel' ),
			'tree' => mankai_app_session_types_editor_tree_urls( $tree ),
		);
	}
	return $out;
}

/**
 * Why a drawer's markup may not be sent, by the pane model's rule for server-made markup, once its scripts and styles
 * (left out of the trees) are taken out of a copy.
 *
 * @param DOMDocument $doc   The drawers' document.
 * @param DOMElement  $aside A drawer.
 * @return string Empty when the markup is fine.
 */
function mankai_app_session_types_editor_markup_problem( DOMDocument $doc, DOMElement $aside ) {
	$copy = $aside->cloneNode( true );
	$tmp  = new DOMDocument();
	$tmp->appendChild( $tmp->importNode( $copy, true ) );
	foreach ( iterator_to_array( $tmp->getElementsByTagName( 'script' ) ) as $gone ) {
		$gone->parentNode->removeChild( $gone ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- a property of PHP's DOM classes.
	}
	foreach ( iterator_to_array( $tmp->getElementsByTagName( 'style' ) ) as $gone ) {
		$gone->parentNode->removeChild( $gone ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- a property of PHP's DOM classes.
	}
	return mankai_app_pane_html_refusal( (string) $tmp->saveHTML( $tmp->documentElement ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- a property of PHP's DOM classes.
}

/**
 * A phase card with nothing in it, as the page prints a card: what the Add phase button copies. The browser numbers
 * the copy (names and ids carry the place the card has in the list).
 *
 * @return array<string,mixed>|null The card's element tree.
 */
function mankai_app_session_types_editor_phase_card() {
	ob_start();
	mankai_portal_admin_session_type_render_phase_row( 0, array() );
	$doc  = mankai_portal_session_type_editor_form_document( (string) ob_get_clean() );
	$els  = $doc ? mankai_portal_session_type_settle_find( $doc, '//*[@data-cp-st-phase-row]' ) : array();
	$tree = $els ? mankai_app_session_types_editor_tree( $els[0] ) : null;
	return is_array( $tree ) && '' === mankai_app_session_types_editor_tree_problem( $tree ) ? mankai_app_session_types_editor_tree_urls( $tree ) : null;
}

/**
 * The boxes that post nothing but that the page's script sets (the retainer box nothing reads any more, kept as the page
 * keeps it): whether each is checked once the page's rewrites are made.
 *
 * @param DOMDocument $doc The form's document, after the rewrites.
 * @return array<string,bool> id => checked.
 */
function mankai_app_session_types_editor_checks( DOMDocument $doc ) {
	$box = mankai_portal_session_type_settle_by_id( $doc, 'cp-st-retainer-required-legacy' );
	return $box ? array( 'cp-st-retainer-required-legacy' => $box->hasAttribute( 'checked' ) ) : array();
}

/**
 * The words the picture chooser and the extra images use: the page's own (window.cpStEditor, and the extra images'
 * script's English, translated here).
 *
 * @return array<string,string>
 */
function mankai_app_session_types_editor_picture_words() {
	$page = mankai_portal_session_type_editor_script_data( array() );
	return array(
		'featuredAdd'         => (string) $page['featuredAdd'],
		'featuredChange'      => (string) $page['featuredChange'],
		'featuredFrameTitle'  => (string) $page['featuredFrameTitle'],
		'featuredFrameButton' => (string) $page['featuredFrameButton'],
		'extraTitle'          => __( 'Add images', 'mankai-crm' ),
		'extraButton'         => __( 'Add images', 'mankai-crm' ),
		'extraRemove'         => __( 'Remove image', 'mankai-crm' ),
	);
}

/**
 * What the drawers' behaviour needs besides their markup: the phase card to copy, how many phases there may be, the
 * and the titles the first two phases get.
 *
 * @param array<string,mixed> $item Stored session type row.
 * @return array<string,mixed>|null Null when a drawer holds what the drawers may not (see session-types-editor-guard.php).
 */
function mankai_app_session_types_editor_drawer_data( $item ) {
	$words = mankai_portal_session_type_milestones_ui_strings();
	$doc   = mankai_portal_session_type_editor_form_document( mankai_portal_session_type_editor_form_markup( $item ) );
	if ( $doc ) {
		mankai_portal_session_type_editor_settle( $doc ); // The page's script has run when the editor opens.
	}
	$scripts = array();
	$list    = mankai_app_session_types_editor_drawers( $item, $scripts );
	if ( null === $list ) {
		return null;
	}
	return array(
		'list'       => $list,
		'open'       => array_column( $list, 'id' ),
		'checks'     => (object) ( $doc ? mankai_app_session_types_editor_checks( $doc ) : array() ),
		'phase_card' => mankai_app_session_types_editor_phase_card(),
		'max_phases' => (int) $words['max'],
		'seeds'      => array( (string) $words['seed1'], (string) $words['seed2'] ),
		'words'      => mankai_app_session_types_editor_picture_words(),
		'scripts'    => $scripts,
	);
}
