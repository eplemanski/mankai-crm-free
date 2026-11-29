<?php
/**
 * The quote view: the right pane of the quotes workspace.
 *
 * The pane shows the quote itself: the quote sheet (mankai_quote_sheet_html(), the
 * same document as the PDF and the editor's preview) in an 816px iframe that
 * assets/js/invoice-sheet-frame.js scales to the pane. Above it sits one slim
 * alert, only while there is something to act on: the client asked for
 * changes, declined, or let the quote expire. Everything staff-only lives in
 * the editor (the internal note) or the Actions menu (client, session).
 *
 * The action bar is in workspace-provider.php; the CSS is
 * assets/css/surfaces/quotes-workspace.css.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_enqueue_scripts', 'mankai_quote_workspace_enqueue_view_scripts' );

/**
 * A plugin script's version: its file time, so an edit busts the cache.
 *
 * @param string $rel Plugin-relative path.
 * @return string
 */
function mankai_quote_workspace_asset_version( $rel ) {
	$path = trailingslashit( dirname( MANKAI_PORTAL_FILE ) ) . $rel;
	return file_exists( $path ) ? (string) filemtime( $path ) : ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0' );
}

/**
 * The staff route this request is for (its first segment).
 *
 * @return string
 */
function mankai_quote_workspace_current_route() {
	if ( isset( $GLOBALS['mankai_admin_portal_current_route'] ) ) {
		$route = (string) $GLOBALS['mankai_admin_portal_current_route'];
	} else {
		$route = isset( $_GET['route'] ) ? sanitize_text_field( wp_unslash( $_GET['route'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
	}
	return (string) explode( '/', strtolower( trim( $route, '/' ) ) )[0];
}

/**
 * On the quotes workspace: the sheet-fitting script and the view's actions.
 *
 * @return void
 */
function mankai_quote_workspace_enqueue_view_scripts() {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) || ! function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) || ! mankai_admin_portal_is_mankai_admin_request() ) {
		return;
	}
	if ( 'quotes' !== mankai_quote_workspace_current_route() ) {
		return;
	}
	mankai_quote_workspace_enqueue_sheet_frame();

	$rel = 'assets/js/quote-workspace.js';
	wp_enqueue_script( 'mankai-quote-workspace', plugins_url( $rel, MANKAI_PORTAL_FILE ), array(), mankai_quote_workspace_asset_version( $rel ), true );
	wp_localize_script(
		'mankai-quote-workspace',
		'mankaiQuoteWorkspace',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'i18n'    => mankai_quote_workspace_script_strings(),
		)
	);
}

/**
 * The script that fits the quote sheet to its pane (assets/js/invoice-sheet-frame.js). Also loaded on every
 * browser-drawn staff page while the quotes screen is on (src/app/screen-data.php), so a visit drawn in place finds it.
 *
 * @return void
 */
function mankai_quote_workspace_enqueue_sheet_frame() {
	$frame = 'assets/js/invoice-sheet-frame.js';
	wp_enqueue_script( 'mankai-invoice-sheet-frame', plugins_url( $frame, MANKAI_PORTAL_FILE ), array(), mankai_quote_workspace_asset_version( $frame ), true );
}

/**
 * The confirmations and messages quote-workspace.js shows.
 *
 * @return array<string,string>
 */
function mankai_quote_workspace_script_strings() {
	return array(
		'sendTitle'       => __( 'Send this quote?', 'mankai-crm' ),
		'sendMsg'         => mankai_quote_send_confirm_message(),
		'sendOk'          => __( 'Send quote', 'mankai-crm' ),
		'resendTitle'     => __( 'Send this quote again?', 'mankai-crm' ),
		'resendMsg'       => __( 'The client gets the latest version by email.', 'mankai-crm' ),
		'resendOk'        => __( 'Resend', 'mankai-crm' ),
		'extendTitle'     => __( 'Extend this quote?', 'mankai-crm' ),
		'extendMsg'       => __( 'The client can accept it again, for the number of days set in Settings.', 'mankai-crm' ),
		'extendOk'        => __( 'Extend', 'mankai-crm' ),
		'acceptTitle'     => __( 'Mark this quote accepted?', 'mankai-crm' ),
		'acceptMsg'       => __( 'Use this when the client said yes outside the portal. Their session is booked now, exactly as if they had accepted online.', 'mankai-crm' ),
		'acceptOk'        => __( 'Mark accepted', 'mankai-crm' ),
		'declineTitle'    => __( 'Mark this quote declined?', 'mankai-crm' ),
		'declineMsg'      => __( 'Use this when the client said no outside the portal. No email goes out.', 'mankai-crm' ),
		'declineOk'       => __( 'Mark declined', 'mankai-crm' ),
		'declineNote'     => __( 'Why, if they said (optional)', 'mankai-crm' ),
		'deleteTitle'     => __( 'Delete this quote?', 'mankai-crm' ),
		'deleteMsg'       => __( 'It is deleted for good.', 'mankai-crm' ),
		'deleteSentTitle' => __( 'Delete a quote the client has?', 'mankai-crm' ),
		'deleteSentMsg'   => mankai_undo_available()
			? __( 'The client was sent this quote. Their link stops working, unless you undo the delete.', 'mankai-crm' )
			: __( 'The client was sent this quote. Their link stops working. This cannot be undone.', 'mankai-crm' ),
		'undo'            => mankai_undo_available() ? '1' : '',
		'deleteOk'        => __( 'Delete', 'mankai-crm' ),
		'cancel'          => __( 'Cancel', 'mankai-crm' ),
		'done'            => __( 'Done', 'mankai-crm' ),
		'error'           => __( 'Something went wrong', 'mankai-crm' ),
		'network'         => __( 'The connection dropped. Try again.', 'mankai-crm' ),
	);
}

/**
 * The render_detail provider callback: the alert, then the quote sheet.
 *
 * @param int $qid Quote ID.
 * @return void
 */
function mankai_quote_workspace_render_detail( $qid ) {
	$quote = mankai_quote_get( absint( $qid ) );
	if ( ! $quote || ! function_exists( 'mankai_quote_sheet_model' ) ) {
		mankai_workspace_record_part(
			'record-missing',
			array(
				'entity' => 'quote',
				'text'   => __( 'This quote is no longer available.', 'mankai-crm' ),
			),
			'mankai_workspace_render_record_missing'
		);
		return;
	}

	ob_start();
	mankai_quote_workspace_render_alert( $quote );
	$slots = array( 'alert' => (string) ob_get_clean() );
	ob_start();
	mankai_quote_workspace_render_sheet( mankai_quote_sheet_model( (int) $quote['id'] ) );
	$slots['sheet'] = (string) ob_get_clean();
	echo mankai_workspace_record_frame( 'cp-ws-qtv', $slots ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where the markup is made.
}

/**
 * The one alert above the sheet, when staff have something to act on.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @return void
 */
function mankai_quote_workspace_render_alert( array $quote ) {
	$data = mankai_quote_workspace_alert_data( $quote );
	if ( $data ) {
		mankai_workspace_record_part( 'record-alert', $data, 'mankai_quote_workspace_print_alert' );
	}
}

/**
 * The needs-attention banner as data: its tone, title, the client's own words and a hint.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @return array{tone:string,title:string,quote:string,hint:string}|array{} Empty when no banner applies.
 */
function mankai_quote_workspace_alert_data( array $quote ) {
	$status = mankai_quote_display_status( $quote );
	$alerts = array(
		'changes_requested' => array( 'warn', __( 'The client asked for changes', 'mankai-crm' ), (string) ( $quote['changes_reason'] ?? '' ), __( 'Edit the quote, then send it again.', 'mankai-crm' ) ),
		'declined'          => array( 'danger', __( 'The client declined this quote', 'mankai-crm' ), (string) ( $quote['decline_reason'] ?? '' ), '' ),
		'expired'           => array( 'danger', __( 'This quote has expired', 'mankai-crm' ), '', __( 'The client can no longer accept it. Extend it to give them more time.', 'mankai-crm' ) ),
	);
	if ( ! isset( $alerts[ $status ] ) ) {
		return array();
	}
	list( $tone, $title, $quoted, $hint ) = $alerts[ $status ];
	return array(
		'tone'  => $tone,
		'title' => $title,
		'quote' => '' !== trim( $quoted ) ? $quoted : '',
		'hint'  => $hint,
	);
}

/**
 * The needs-attention banner, from its data.
 *
 * @param array{tone:string,title:string,quote:string,hint:string} $data mankai_quote_workspace_alert_data().
 * @return void
 */
function mankai_quote_workspace_print_alert( array $data ) {
	echo '<div class="cp-ws-qtv__alert cp-ws-qtv__alert--' . esc_attr( $data['tone'] ) . '" role="status">';
	echo '<p class="cp-ws-qtv__alert-title">' . esc_html( $data['title'] ) . '</p>';
	if ( '' !== $data['quote'] ) {
		echo '<p class="cp-ws-qtv__alert-quote">' . nl2br( esc_html( $data['quote'] ) ) . '</p>';
	}
	if ( '' !== $data['hint'] ) {
		echo '<p class="cp-ws-qtv__alert-hint">' . esc_html( $data['hint'] ) . '</p>';
	}
	echo '</div>';
}

/**
 * The quote sheet in a sandboxed iframe (the stage and paper around it are the record frame,
 * mankai_workspace_record_frame()).
 *
 * The sandbox allows no scripts; allow-same-origin only lets this page read
 * the sheet's height. srcdoc holds a whole HTML document, so it is encoded
 * once more for the attribute: esc_attr() alone keeps the entities already in
 * the document (a client's "&lt;") as they are, and the browser would decode
 * them into markup.
 *
 * @param array<string,mixed> $model mankai_quote_sheet_model().
 * @return void
 */
function mankai_quote_workspace_render_sheet( array $model ) {
	$sheet = mankai_quote_sheet_html( $model, 'screen' );
	/* translators: %s: quote title */
	$title = sprintf( __( 'Quote: %s', 'mankai-crm' ), (string) ( $model['title'] ?? '' ) );

	echo '<iframe class="cp-ws-qtv__frame" data-cp-invoice-sheet-frame title="' . esc_attr( $title ) . '" sandbox="allow-same-origin" srcdoc="' . esc_attr( htmlspecialchars( $sheet, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) ) . '"></iframe>';
}
