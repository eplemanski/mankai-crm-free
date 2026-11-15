<?php
/**
 * Session type editor (route session-types, ?cp_edit_st=): the form's fields.
 *
 * The page prints the editor's form from three functions in a fixed order (the hidden fields, the four panels, the
 * drawers). Both the page and the browser app's editor read go through the same two printers here, so the fields the
 * app holds for a type are the fields the page's form would post for it unedited: every name, brackets and all, with
 * the value a browser would send (what a person typed or left, what a hidden input holds, the chosen option, the
 * checked boxes). A paid module's drawer fields arrive the same way, through the hooks it prints from.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/editor-form-settle.php';

/**
 * The hidden fields at the head of the form that name the type: the key it had when the editor opened and where the
 * page returns to.
 *
 * @param string $key The type's key ('' for a new type).
 * @return void
 */
function mankai_portal_admin_session_type_edit_hidden_fields( $key ) {
	echo '<input type="hidden" name="cp_st_original_key" value="' . esc_attr( $key ) . '" />';
	if ( function_exists( 'mankai_portal_admin_session_type_edit_url' ) && $key ) {
		echo '<input type="hidden" name="cp_mkportal_return_url" value="' . esc_attr( mankai_portal_admin_session_type_edit_url( $key ) ) . '" />';
	}
}

/**
 * Prints the four panels (Basics, Pricing & booking, Package & add-ons, More settings) in the order the page prints
 * them and answers the values they worked out, which the drawers print from.
 *
 * @param array<string,mixed> $item Stored session type row (empty for a new type).
 * @param string              $n    Form field name prefix (cp_st).
 * @param array<string,mixed> $view Editor values (mankai_portal_admin_session_type_edit_values()).
 * @return array<string,mixed> The values with what the panels worked out.
 */
function mankai_portal_admin_session_type_edit_panels( $item, $n, array $view ) {
	mankai_portal_admin_session_type_edit_basics_panel( $n, $view );
	$view = array_merge( $view, mankai_portal_admin_session_type_edit_pricing_panel( $item, $view ) );
	$view = array_merge( $view, mankai_portal_admin_session_type_edit_package_panel( $view ) );
	return array_merge( $view, mankai_portal_admin_session_type_edit_more_panel( $item, $view ) );
}

/**
 * The markup of everything in the editor's form that can post a field, as the page prints it.
 *
 * @param array<string,mixed> $item Stored session type row (empty for a new type).
 * @return string Markup (discarded after it is read: nothing here is shown).
 */
function mankai_portal_session_type_editor_form_markup( $item ) {
	return implode( '', mankai_portal_session_type_editor_form_parts( $item ) );
}

/**
 * The editor's form markup in its parts, as the page prints them: the hidden fields, the four panels, the drawers.
 *
 * @param array<string,mixed> $item Stored session type row (empty for a new type).
 * @return array{head: string, panels: string, drawers: string} Markup (read, never shown).
 */
function mankai_portal_session_type_editor_form_parts( $item ) {
	$view = mankai_portal_admin_session_type_edit_values( $item );
	ob_start();
	mankai_portal_admin_session_type_edit_hidden_fields( (string) $view['key'] );
	$head = (string) ob_get_clean();
	ob_start();
	$view   = mankai_portal_admin_session_type_edit_panels( $item, 'cp_st', $view );
	$panels = (string) ob_get_clean();
	ob_start();
	mankai_portal_admin_session_type_edit_drawers( $item, 'cp_st', $view );
	return array(
		'head'    => $head,
		'panels'  => $panels,
		'drawers' => (string) ob_get_clean(),
		'addons'  => (int) ( $view['addon_count'] ?? 0 ), // How many add-on rows the page printed (the count a module's script starts from).
	);
}

/**
 * Whether a control is out of the submission: disabled (itself or through a disabled fieldset), inside a template
 * (a row the page copies), or belonging to another form.
 *
 * @param DOMElement $el A control.
 * @return bool
 */
function mankai_portal_session_type_editor_control_skipped( DOMElement $el ) {
	if ( $el->hasAttribute( 'disabled' ) ) {
		return true;
	}
	$owner = $el->getAttribute( 'form' );
	if ( '' !== $owner && 'cp-ste-form' !== $owner ) {
		return true;
	}
	for ( $up = $el->parentNode; $up instanceof DOMElement; $up = $up->parentNode ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- a property of PHP's DOM classes.
		$tag = strtolower( $up->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- a property of PHP's DOM classes.
		if ( 'template' === $tag || ( 'fieldset' === $tag && $up->hasAttribute( 'disabled' ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * What a text area submits: its text with every line break as CR LF, as an HTML form encodes it, after the one line
 * break the parser drops right after the opening tag.
 *
 * @param string $text The element's text.
 * @return string
 */
function mankai_portal_session_type_editor_textarea_value( $text ) {
	$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
	if ( 0 === strpos( $text, "\n" ) ) {
		$text = substr( $text, 1 );
	}
	return str_replace( "\n", "\r\n", $text );
}

/**
 * The values a select submits: its chosen options (the last one marked selected, or the first when none is, for a
 * single choice; every marked one for a multiple).
 *
 * @param DOMElement $select A select.
 * @return string[]
 */
function mankai_portal_session_type_editor_select_values( DOMElement $select ) {
	$options = array();
	foreach ( $select->getElementsByTagName( 'option' ) as $option ) {
		if ( ! $option->hasAttribute( 'disabled' ) ) {
			$options[] = $option;
		}
	}
	$chosen = array_values(
		array_filter(
			$options,
			static function ( $option ) {
				return $option->hasAttribute( 'selected' );
			}
		)
	);
	if ( ! $select->hasAttribute( 'multiple' ) ) {
		$chosen = $chosen ? array( end( $chosen ) ) : array_slice( $options, 0, 1 );
	}
	$out = array();
	foreach ( $chosen as $option ) {
		$out[] = $option->hasAttribute( 'value' ) ? $option->getAttribute( 'value' ) : trim( (string) preg_replace( '/\s+/', ' ', $option->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- a property of PHP's DOM classes.
	}
	return $out;
}

/**
 * The values one control submits (none when it submits nothing).
 *
 * @param DOMElement $el An input, select or textarea.
 * @return string[]
 */
function mankai_portal_session_type_editor_control_values( DOMElement $el ) {
	$tag = strtolower( $el->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- a property of PHP's DOM classes.
	if ( 'select' === $tag ) {
		return mankai_portal_session_type_editor_select_values( $el );
	}
	if ( 'textarea' === $tag ) {
		return array( mankai_portal_session_type_editor_textarea_value( $el->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- a property of PHP's DOM classes.
	}
	$type = strtolower( $el->getAttribute( 'type' ) );
	if ( in_array( $type, array( 'submit', 'button', 'image', 'reset', 'file' ), true ) ) {
		return array();
	}
	if ( in_array( $type, array( 'checkbox', 'radio' ), true ) ) {
		if ( ! $el->hasAttribute( 'checked' ) ) {
			return array();
		}
		return array( $el->hasAttribute( 'value' ) ? $el->getAttribute( 'value' ) : 'on' );
	}
	return array( $el->getAttribute( 'value' ) );
}

/**
 * The fields a form would post, read from its markup: name => value, or name => the list of values when the form
 * posts the name more than once (a switch's hidden "off" and its checkbox). Order of first appearance.
 *
 * @param string $html The form's markup.
 * @return array<string,string|string[]>
 */
function mankai_portal_session_type_editor_form_fields_from_html( $html ) {
	$doc = mankai_portal_session_type_editor_form_document( $html );
	return $doc ? mankai_portal_session_type_editor_form_fields_from_document( $doc ) : array();
}

/**
 * The fields a form document would post once the page's script has run on it (editor-form-settle.php). The document
 * is changed: the script's rewrites are made on it.
 *
 * @param DOMDocument $doc The form's document.
 * @return array<string,string|string[]>
 */
function mankai_portal_session_type_editor_form_fields_from_document( DOMDocument $doc ) {
	$out = array();
	mankai_portal_session_type_editor_settle( $doc ); // As the page's script leaves the form (editor-form-settle.php).
	foreach ( ( new DOMXPath( $doc ) )->query( '//input|//select|//textarea' ) as $el ) {
		$name = $el->getAttribute( 'name' );
		if ( '' === $name || mankai_portal_session_type_editor_control_skipped( $el ) ) {
			continue;
		}
		foreach ( mankai_portal_session_type_editor_control_values( $el ) as $value ) {
			if ( ! array_key_exists( $name, $out ) ) {
				$out[ $name ] = $value;
			} else {
				$out[ $name ] = array_merge( (array) $out[ $name ], array( $value ) );
			}
		}
	}
	return $out;
}

/**
 * The markup as a document (UTF-8, errors from loose markup kept quiet).
 *
 * @param string $html Markup.
 * @return DOMDocument|null
 */
function mankai_portal_session_type_editor_form_document( $html ) {
	if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) {
		return null;
	}
	$doc  = new DOMDocument();
	$prev = libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8" ?><body>' . $html . '</body>' );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );
	return $doc;
}

/**
 * The fields the editor's form posts for a type, unedited.
 *
 * @param array<string,mixed> $item Stored session type row (empty for a new type).
 * @return array<string,string|string[]>
 */
function mankai_portal_session_type_editor_form_fields( $item ) {
	return mankai_portal_session_type_editor_form_fields_from_html( mankai_portal_session_type_editor_form_markup( $item ) );
}

/**
 * Every name the editor's form carries for a type, whether or not it posts now (a disabled field a choice switches
 * on, a row a template copies), with the number of a copied row as __INDEX__: what the app's save honours.
 *
 * @param array<string,mixed> $item Stored session type row (empty for a new type).
 * @return string[]
 */
function mankai_portal_session_type_editor_form_names( $item ) {
	return mankai_portal_session_type_editor_form_names_from_html( mankai_portal_session_type_editor_form_markup( $item ) );
}

/**
 * The names in the editor form's markup (see mankai_portal_session_type_editor_form_names()).
 *
 * @param string $html The form's markup.
 * @return string[]
 */
function mankai_portal_session_type_editor_form_names_from_html( $html ) {
	$doc   = mankai_portal_session_type_editor_form_document( $html );
	$names = array();
	$list  = $doc ? ( new DOMXPath( $doc ) )->query( '//input|//select|//textarea' ) : array();
	foreach ( $list as $el ) {
		$owner = $el->getAttribute( 'form' );
		$name  = $el->getAttribute( 'name' );
		if ( '' !== $name && ( '' === $owner || 'cp-ste-form' === $owner ) ) {
			$names[] = (string) preg_replace( '/__[A-Z]+__\d*/', '__INDEX__', $name );
		}
	}
	// A row a script copies from a template (a module's steps, add-ons) gets a key of the script's choosing, not only a number.
	foreach ( $names as $name ) {
		if ( false !== strpos( $name, '__INDEX__' ) ) {
			$names[] = str_replace( '__INDEX__', '__ROWKEY__', $name );
		}
	}
	// The phase cards are copied by the Add phase button (and the way to pay seeds two), so a card the stored type does not
	// have yet posts names the markup does not print: every card, whatever its place.
	foreach ( array( 'id', 'title', 'amount', 'sort', 'description' ) as $part ) {
		$names[] = 'cp_st[milestones][__INDEX__][' . $part . ']';
	}
	// The extra images' tiles are made by the picker, so a type with none prints no input of the name: the list names it.
	$extra = $doc ? ( new DOMXPath( $doc ) )->query( '//*[@id="cp-st-extra-images"]/@data-name' ) : array();
	foreach ( $extra as $attr ) {
		$names[] = (string) $attr->nodeValue; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- a property of PHP's DOM classes.
	}
	/**
	 * Filters the field names the editor's form may carry: a module whose script makes fields a stored type does not print (the
	 * offered dates' hidden inputs) names them here, with __ROWKEY__ for a part the script chooses.
	 *
	 * @param string[] $names The names the form's markup prints, and the ones the page's own script makes.
	 */
	$names = (array) apply_filters( 'mankai_portal_session_type_editor_form_names', array_values( array_unique( $names ) ) );
	return array_values( array_unique( array_map( 'strval', $names ) ) );
}
