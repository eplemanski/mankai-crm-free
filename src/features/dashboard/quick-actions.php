<?php
/**
 * Overview Quick actions: a list of the things a studio starts most, each with
 * its own coloured icon. Every one starts something at once (a quick-create
 * window, or the editor for a new record); a place to visit, such as the email
 * design, is not an action and is not here.
 *
 * Only actions this install can use are listed: a feature that is off (the
 * Sessions or Galleries module) is left out. Code that adds actions (another
 * plugin, such as a workflow builder's New automation) uses the
 * `mankai_dashboard_overview_quick_actions` filter.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The actions to list, in order.
 *
 * @return array<int,array{id:string,label:string,url:string,icon:string,tone:string,attr:string}>
 */
function mankai_dashboard_overview_quick_actions() {
	$url    = static function ( $route, array $args = array() ) {
		$base = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( $route ) : admin_url( 'admin.php?page=mankai&route=' . $route );
		return $args ? add_query_arg( $args, $base ) : $base;
	};
	$module = static function ( $key ) {
		return ! function_exists( 'mankai_portal_module_enabled' ) || mankai_portal_module_enabled( $key );
	};

	$actions = array();
	if ( $module( 'sessions' ) ) {
		// New session asks first, like the Sessions page's "+ Session": a client session (the wizard) or a session type.
		$actions[] = array( 'session', __( 'New session', 'mankai-crm' ), $url( 'sessions', array( 'cp_add_session' => 1 ) ), 'calendar', 'blue', 'data-cp-choice-dialog-open="cp-sessions-new-choice"' );
	}
	$actions[] = array( 'client', __( 'New client', 'mankai-crm' ), $url( 'users', array( 'cp_open_add_client' => 1 ) ), 'userplus', 'violet', 'data-cp-open-add-client="1"' );
	$actions[] = array( 'quote', __( 'New quote', 'mankai-crm' ), function_exists( 'mankai_quote_portal_new_quote_url' ) ? mankai_quote_portal_new_quote_url() : $url( 'quotes-edit', array( 'quote' => 'new' ) ), 'file', 'cyan', '' );
	$actions[] = array( 'invoice', __( 'New invoice', 'mankai-crm' ), $url( 'invoices-edit', array( 'invoice' => 'new' ) ), 'receipt', 'green', '' );
	$actions[] = array(
		'payment',
		__( 'Record payment', 'mankai-crm' ),
		$url(
			'payment-records',
			array(
				'cp_new'  => 1,
				'cp_from' => 'bookkeeping',
			)
		),
		'card',
		'amber',
		// A plain link: the Payment records page opens Record a payment (who paid, what it is for) by itself for cp_new.
		'',
	);
	if ( $module( 'galleries' ) ) {
		$actions[] = array( 'gallery', __( 'New gallery', 'mankai-crm' ), $url( 'galleries', array( 'cp_add_gallery' => 1 ) ), 'image', 'teal', '' );
	}
	// A plain link: the Messages page opens Who do you want to message? by itself for cp_new_message.
	$actions[] = array( 'message', __( 'Send a message', 'mankai-crm' ), $url( 'conversations', array( 'cp_new_message' => 1 ) ), 'message', 'indigo', '' );
	$actions[] = array( 'expense', __( 'Add expense', 'mankai-crm' ), $url( 'expenses', array( 'cp_ex_edit' => 0 ) ), 'dollar', 'red', 'data-cp-open-quick-expense="1"' );
	$actions[] = array( 'contract', __( 'New contract', 'mankai-crm' ), $url( 'doc-templates', array( 'new' => 1 ) ), 'pen', 'rose', '' );

	$keyed = array();
	foreach ( $actions as $a ) {
		$keyed[] = array(
			'id'    => $a[0],
			'label' => $a[1],
			'url'   => $a[2],
			'icon'  => $a[3],
			'tone'  => $a[4],
			'attr'  => $a[5],
		);
	}

	/**
	 * Filters the Overview's Quick actions.
	 *
	 * Each item: id, label, url, icon (a key mankai_dashboard_overview_icon() knows),
	 * tone (blue|violet|cyan|green|amber|teal|indigo|red|purple|rose|pink|sky)
	 * and attr (one data-* attribute the shell's quick-create modals or choice
	 * dialogs listen for, its value lowercase letters, digits and hyphens, or '').
	 *
	 * @param array<int,array<string,string>> $keyed Actions in order.
	 */
	return (array) apply_filters( 'mankai_dashboard_overview_quick_actions', $keyed );
}

/**
 * Print the Quick actions card.
 *
 * @return void
 */
function mankai_dashboard_overview_render_quick_actions() {
	$actions = mankai_dashboard_overview_quick_actions();
	if ( ! $actions ) {
		return;
	}
	echo '<section class="cp-ov-card cp-ov-card--actions">';
	mankai_dashboard_overview_card_head( 'plus', 'slate', __( 'Quick actions', 'mankai-crm' ), __( 'Start something new', 'mankai-crm' ) );
	echo '<div class="cp-ov-card__body cp-ov-actions"><ul class="cp-ov-actions__list">';
	foreach ( $actions as $action ) {
		$action = is_array( $action ) ? mankai_dashboard_overview_quick_action_parts( $action ) : null;
		if ( null === $action ) {
			continue;
		}
		echo '<li><a class="cp-ov-action cp-ov-action--' . esc_attr( $action['tone'] ) . '" href="' . esc_url( $action['url'] ) . '"';
		// One data-* pair (its name checked by mankai_dashboard_overview_quick_action_parts()), or none.
		if ( null !== $action['attr'] ) {
			echo ' ' . esc_attr( $action['attr']['name'] ) . '="' . esc_attr( $action['attr']['value'] ) . '"';
		}
		echo '>';
		mankai_dashboard_overview_echo_icon( $action['icon'], 1.8 );
		echo '<span>' . esc_html( $action['label'] ) . '</span></a></li>';
	}
	echo '</ul>';
	/**
	 * Fires under the list, inside the card, for a row as wide as the list that asks the
	 * studio to switch something on (shared/payment-reminder-setup.php: automatic payment
	 * reminders, while they're off).
	 */
	do_action( 'mankai_dashboard_overview_quick_actions_footer' );
	echo '</div></section>';
	mankai_dashboard_overview_quick_actions_session_choice( $actions );
}

/**
 * What one action shows, or null for one with no address or label: its id, label, address, icon key, colour (blue
 * for a colour the card has no class for) and the one data-* attribute a shell script listens for (name and value,
 * the value lowercase letters, digits and hyphens; null when it has none or it is not of that form).
 *
 * @param array<string,mixed> $action From mankai_dashboard_overview_quick_actions().
 * @return array{id:string,label:string,url:string,icon:string,tone:string,attr:array{name:string,value:string}|null}|null
 */
function mankai_dashboard_overview_quick_action_parts( array $action ) {
	if ( empty( $action['url'] ) || empty( $action['label'] ) ) {
		return null;
	}
	$tones = array( 'blue', 'violet', 'cyan', 'green', 'amber', 'teal', 'indigo', 'red', 'purple', 'rose', 'pink', 'sky' );
	$attr  = null;
	if ( preg_match( '/^(data-[a-z0-9-]+)="([a-z0-9-]+)"$/', (string) ( $action['attr'] ?? '' ), $m ) ) {
		$attr = array(
			'name'  => $m[1],
			'value' => $m[2],
		);
	}
	return array(
		'id'    => (string) ( $action['id'] ?? '' ),
		'label' => (string) $action['label'],
		'url'   => (string) $action['url'],
		'icon'  => (string) ( $action['icon'] ?? 'plus' ),
		'tone'  => in_array( (string) ( $action['tone'] ?? '' ), $tones, true ) ? (string) $action['tone'] : 'blue',
		'attr'  => $attr,
	);
}

/**
 * Print the "What are you adding?" choice the New session action opens (the one the Sessions page's "+ Session"
 * opens): a client session or a session type.
 *
 * @param array<int,array<string,mixed>> $actions The actions listed.
 * @return void
 */
function mankai_dashboard_overview_quick_actions_session_choice( array $actions ) {
	if ( ! function_exists( 'mankai_portal_sessions_new_choice_dialog' ) ) {
		return;
	}
	foreach ( $actions as $action ) {
		if ( is_array( $action ) && 'session' === ( $action['id'] ?? '' ) ) {
			mankai_portal_sessions_new_choice_dialog( (string) $action['url'] );
			return;
		}
	}
}
