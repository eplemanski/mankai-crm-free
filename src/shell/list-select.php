<?php
/**
 * Select mode for list pages (cards or table rows), like Select in the iPhone's Photos: the
 * Select button turns it on, a tap on an item picks it (a round check fills in), and a bar at the
 * bottom counts the picks and deletes them all at once, after the shell's confirm dialog.
 *
 * How a page uses it:
 *   1. Give each item mankai_admin_portal_list_select_item_attrs( $id ) and put
 *      mankai_admin_portal_list_select_check_html( $label ) inside it (not inside a link): on a card in
 *      its image corner, on a row in its first cell. All items sit in one container with an id.
 *   2. Put mankai_admin_portal_list_select_toggle_html( $bar_id ) in the command bar and print
 *      mankai_admin_portal_list_select_bar_html() once, after the list.
 *   3. Handle the page's own AJAX action: mankai_admin_portal_list_select_request_ids() checks the
 *      nonce and the staff capability and returns the ids; delete each one with the page's own
 *      delete (it checks that item), then mankai_admin_portal_list_select_send_result().
 * Without script nothing changes: the button and checks stay hidden until assets/js/list-select.js
 * runs. Styles: components/list-select.css.
 *
 * Loaded from shell/loader.php (on every request, so AJAX handlers can use it).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The most items one bulk request may name.
 */
const MANKAI_ADMIN_PORTAL_LIST_SELECT_MAX = 500;

/**
 * The Select button, escaped: a command bar item (black while selecting, shell/command-bar.css).
 * It starts hidden; the script shows it once its list has items.
 *
 * @param string $bar_id Id of the page's select bar (mankai_admin_portal_list_select_bar_html()).
 * @param string $class  Its classes besides cp-list-select-toggle.
 * @return string
 */
function mankai_admin_portal_list_select_toggle_html( $bar_id, $class = 'cp-ap-context-command-bar__item' ) {
	mankai_admin_portal_list_select_enqueue();
	return '<button type="button" class="' . esc_attr( trim( $class . ' cp-list-select-toggle' ) ) . '" data-cp-select-toggle="' . esc_attr( (string) $bar_id ) . '" aria-pressed="false" hidden>'
		. mankai_admin_portal_bar_icon( 'select', 'cp-list-select-toggle__on' ) . mankai_admin_portal_bar_icon( 'close', 'cp-list-select-toggle__off' )
		. '<span class="cp-list-select-toggle__on">' . esc_html__( 'Select', 'mankai-crm' ) . '</span>'
		. '<span class="cp-list-select-toggle__off">' . esc_html__( 'Cancel', 'mankai-crm' ) . '</span>'
		. '</button>';
}

/**
 * An item's select attribute.
 *
 * @param int|string $id What the page's delete handler gets for this item.
 * @return string Escaped attribute with a leading space.
 */
function mankai_admin_portal_list_select_item_attrs( $id ) {
	return ' data-cp-select-item="' . esc_attr( (string) $id ) . '"';
}

/**
 * The round check an item shows while selecting, escaped.
 *
 * @param string $label  The item's name, for screen readers ("Select Spring mini").
 * @param bool   $corner Sit in the top-left corner of a card's image (its positioned parent).
 * @return string
 */
function mankai_admin_portal_list_select_check_html( $label, $corner = false ) {
	$name = mankai_admin_portal_list_select_check_label( $label );
	return '<button type="button" class="cp-select-check' . ( $corner ? ' cp-select-check--corner' : '' ) . '" role="checkbox" aria-checked="false" aria-label="' . esc_attr( $name ) . '" data-cp-select-check tabindex="-1"></button>';
}

/**
 * The accessible name of an item's check: "Select {name}".
 *
 * @param string $label The item's name.
 * @return string Plain text.
 */
function mankai_admin_portal_list_select_check_label( $label ) {
	/* translators: %s: the item's name */
	return sprintf( __( 'Select %s', 'mankai-crm' ), wp_strip_all_tags( (string) $label ) );
}

/**
 * The bar shown while selecting (Select all, the count, Delete), escaped. Delete asks first in the
 * shell's confirm dialog (mankaiPortalDialog) and the shell's toast says how it went.
 *
 * @param array<string,string> $args {
 *     What the bar deletes and how it words it.
 *
 *     @type string $id           Bar id (the Select button points at it).
 *     @type string $target       Id of the element holding the items.
 *     @type string $action       The page's AJAX action.
 *     @type string $nonce_action Nonce action the handler checks.
 *     @type string $one          The question for one item ("Delete 1 blog post?"); %d is the count.
 *     @type string $many         The question for several ("Delete %d blog posts?").
 *     @type string $note         What deleting does ("They move to Archives, where you can restore them.").
 *     @type string $done_one     The toast after one ("1 blog post deleted.").
 *     @type string $done_many    The toast after several ("%d blog posts deleted.").
 *     @type string $verb         The button's word (default "Delete"; "Archive" where that's what happens).
 *     @type bool   $undo         The page's delete can be undone: no question is asked, the answer carries the Undo offer.
 *     @type array  $fields       Extra fields the request carries (name => value), e.g. the post type.
 *     @type string $summary      Optional AJAX action that says what deleting the picked items does,
 *                                counted for them: it gets the same nonce and ids and answers title,
 *                                message and verb, shown in place of $one / $many, $note and $verb.
 * }
 * @return string
 */
function mankai_admin_portal_list_select_bar_html( array $args ) {
	mankai_admin_portal_list_select_enqueue();
	$verb = (string) ( $args['verb'] ?? __( 'Delete', 'mankai-crm' ) );
	$said = mankai_admin_portal_list_select_bar_data( $args );
	// The nonce goes after the summary, where the bar has always printed it.
	$data = array_slice( $said, 0, 3, true ) + array( 'nonce' => wp_create_nonce( (string) ( $args['nonce_action'] ?? '' ) ) ) + array_slice( $said, 3, null, true );
	$html = '<div class="cp-list-select-bar" id="' . esc_attr( (string) ( $args['id'] ?? '' ) ) . '" role="region" aria-label="' . esc_attr__( 'Selection', 'mankai-crm' ) . '" hidden';
	foreach ( $data as $key => $value ) {
		$html .= ' data-' . $key . '="' . esc_attr( $value ) . '"';
	}
	$html .= '>';
	$html .= '<button type="button" class="cp-list-select-bar__all" data-cp-select-all>' . esc_html__( 'Select all', 'mankai-crm' ) . '</button>';
	$html .= '<span class="cp-list-select-bar__count" aria-live="polite" data-cp-select-count>' . esc_html__( 'Select items', 'mankai-crm' ) . '</span>';
	$html .= '<button type="button" class="cp-list-select-bar__delete" data-cp-select-delete disabled>' . esc_html( $verb ) . '</button>';
	return $html . '</div>';
}

/**
 * The bar's data attributes (name without `data-` => value), in the order the bar prints them, without the
 * nonce: what to ask, say and post. A browser-drawn list prints the same (src/app/).
 *
 * @param array<string,mixed> $args As mankai_admin_portal_list_select_bar_html().
 * @return array<string,string>
 */
function mankai_admin_portal_list_select_bar_data( array $args ) {
	return array(
		'target'    => (string) ( $args['target'] ?? '' ),
		'action'    => (string) ( $args['action'] ?? '' ),
		'summary'   => (string) ( $args['summary'] ?? '' ),
		'one'       => (string) ( $args['one'] ?? '' ),
		'many'      => (string) ( $args['many'] ?? '' ),
		'note'      => (string) ( $args['note'] ?? '' ),
		'done-one'  => (string) ( $args['done_one'] ?? '' ),
		'done-many' => (string) ( $args['done_many'] ?? '' ),
		'verb'      => (string) ( $args['verb'] ?? __( 'Delete', 'mankai-crm' ) ),
		// Where the delete can be taken back (src/shared/undo-delete.php) the bar asks nothing: Delete, then Undo in the toast.
		'undo'      => ! empty( $args['undo'] ) && function_exists( 'mankai_undo_available' ) && mankai_undo_available() ? '1' : '',
		'fields'    => (string) wp_json_encode( (object) ( $args['fields'] ?? array() ) ),
	);
}

/**
 * Load the Select script and its words (once per page).
 *
 * @return void
 */
function mankai_admin_portal_list_select_enqueue() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'wp_enqueue_script' ) || wp_script_is( 'mankai-list-select', 'enqueued' ) ) {
		return;
	}
	$js = 'assets/js/list-select.js';
	wp_enqueue_script( 'mankai-list-select', trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js ), true );
	wp_localize_script(
		'mankai-list-select',
		'cpListSelect',
		array(
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			/* translators: %d: how many items are picked */
			'selected' => __( '%d selected', 'mankai-crm' ),
			'none'     => __( 'Select items', 'mankai-crm' ),
			'all'      => __( 'Select all', 'mankai-crm' ),
			'clear'    => __( 'Deselect all', 'mankai-crm' ),
			'working'  => __( 'Working…', 'mankai-crm' ),
			'done'     => __( 'Done', 'mankai-crm' ),
			'error'    => __( 'Not done', 'mankai-crm' ),
			'failed'   => __( 'Couldn’t reach the site. Check your connection and try again.', 'mankai-crm' ),
			/* translators: %d: how many picked items were left as they were */
			'partial'  => __( '%d couldn’t be changed.', 'mankai-crm' ),
		)
	);
}

/**
 * For a page's bulk-delete AJAX handler: stops the request unless its nonce is good and the user
 * may manage the CRM, then returns the ids it names (sanitized, unique, at most 500).
 *
 * @param string   $nonce_action The nonce action the bar was printed with.
 * @param callable $sanitize     Turns one raw id into a clean one ('' or 0 drops it); absint by default.
 * @param string   $capability   The capability the handler needs (manage_options by default).
 * @return array<int,int|string>
 */
function mankai_admin_portal_list_select_request_ids( $nonce_action, $sanitize = 'absint', $capability = 'manage_options' ) {
	check_ajax_referer( $nonce_action, 'nonce' );
	if ( ! current_user_can( $capability ) ) {
		wp_send_json_error( array( 'message' => __( 'You can’t delete these.', 'mankai-crm' ) ), 403 );
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each id goes through $sanitize below.
	$raw = isset( $_POST['ids'] ) ? (array) wp_unslash( $_POST['ids'] ) : array();
	$ids = array();
	foreach ( $raw as $one ) {
		$id = is_scalar( $one ) ? call_user_func( $sanitize, (string) $one ) : '';
		if ( '' !== $id && 0 !== $id && ! in_array( $id, $ids, true ) ) {
			$ids[] = $id;
		}
	}
	if ( ! $ids ) {
		wp_send_json_error( array( 'message' => __( 'Nothing was selected.', 'mankai-crm' ) ), 400 );
	}
	return array_slice( $ids, 0, MANKAI_ADMIN_PORTAL_LIST_SELECT_MAX );
}

/**
 * For a page's bulk-delete AJAX handler: reports how it went and ends the request.
 *
 * @param array<int,int|string> $deleted Ids deleted.
 * @param array<int,int|string> $failed  Ids that couldn't be (missing, not allowed, or the delete failed).
 * @param string                $note    One more sentence for the toast (what was kept, say), or ''.
 * @param array|null            $undo    What mankai_undo_register() returned for the items deleted: the toast then offers Undo for all of them.
 * @return void
 */
function mankai_admin_portal_list_select_send_result( array $deleted, array $failed, $note = '', $undo = null ) {
	$result = array(
		'deleted' => array_values( $deleted ),
		'failed'  => array_values( $failed ),
	);
	if ( '' !== (string) $note ) {
		$result['note'] = (string) $note;
	}
	if ( is_array( $undo ) && ! empty( $undo['token'] ) && $deleted ) {
		$result['undo'] = $undo;
	}
	wp_send_json_success( $result );
}
