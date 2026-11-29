<?php
/**
 * Choice dialog: a centered dialog that asks what to do, with a big card per
 * choice, each with an illustration - the look of the Documents "How do you
 * want to start?" dialog (src/features/doc-templates/start-choice.php).
 *
 * A card does its own thing (it is a panel trigger, say) or opens another pane
 * of the same dialog, such as a confirm step or a short form. Any element with
 * data-cp-choice-dialog-open="<id>" opens the dialog; a dialog printed with the
 * attrs data-cp-choice-dialog-autoopen opens by itself once the page is ready.
 *
 *   mankai_admin_portal_render_choice_dialog( array(
 *       'id'    => 'my-choice',
 *       'label' => 'Balance due',
 *       'panes' => array(
 *           'pick'    => array( 'title' => 'What do you want to do?', 'cards' => array( ... ) ),
 *           'confirm' => array( 'title' => 'Are you sure?', 'lede' => 'One plain sentence.', 'body' => $callback, 'footer' => $callback ),
 *       ),
 *   ) );
 *
 * A pane is a header, a body and a footer bar, the frame every dialog shares: the title is the question a
 * person would ask, 'lede' is one plain sentence under it (a string, or a callback that prints its markup),
 * 'body' prints the pane's content (cards print by themselves), and 'footer' prints the buttons of the bar
 * under a hairline: Back or Cancel first, the main action last (green to save or create, blue to go on). The
 * header and footer stay put and only the body scrolls. A pane with 'pinned' => true has one fixed height (for a
 * list that fills the room, and scrolls alone); a pane with 'bleed' => true has a body without side padding,
 * for content that brings its own (a list that runs the full width).
 *
 * A card: title, text, illust (mankai_illust_url() key), tone (cover colour: sand or sage),
 * go (the pane it opens), attrs (more button attributes; 'class' is added to
 * the card's), disabled. Buttons in a pane body use data-cp-choice-dialog-go
 * and data-cp-choice-dialog-close the same way.
 *
 * Script: assets/js/choice-dialog.js (mankai_admin_portal_choice_dialog_enqueue()
 * on pages that load a dialog later by AJAX). CSS: components/choice-dialog.css.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Print a choice dialog, hidden until opened. The first pane shows first.
 *
 * @param array<string, mixed> $spec id, label, attrs (more root attributes), panes (name => title + cards or body callback).
 * @return void
 */
function mankai_admin_portal_render_choice_dialog( array $spec ) {
	$id    = sanitize_key( (string) ( $spec['id'] ?? '' ) );
	$panes = isset( $spec['panes'] ) && is_array( $spec['panes'] ) ? $spec['panes'] : array();
	if ( '' === $id || empty( $panes ) ) {
		return;
	}

	// The script moves the dialog to <body> when it opens, out of any pane that would clip it; attributes
	// a card relies on from its old ancestors (a side panel trigger's entity context) go on the root.
	echo '<div class="cp-choice-dialog" id="' . esc_attr( $id ) . '"';
	foreach ( ( isset( $spec['attrs'] ) && is_array( $spec['attrs'] ) ? $spec['attrs'] : array() ) as $name => $value ) {
		echo ' ' . esc_attr( (string) $name ) . '="' . esc_attr( (string) $value ) . '"';
	}
	echo ' hidden>';
	echo '<div class="cp-choice-dialog__backdrop" data-cp-choice-dialog-close></div>';
	echo '<div class="cp-choice-dialog__dialog" role="dialog" aria-modal="true" aria-label="' . esc_attr( (string) ( $spec['label'] ?? '' ) ) . '" tabindex="-1">';
	echo '<button type="button" class="cp-choice-dialog__close" data-cp-choice-dialog-close aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>';
	$first = true;
	foreach ( $panes as $name => $pane ) {
		mankai_admin_portal_render_choice_dialog_pane( (string) $name, (array) $pane, $first );
		$first = false;
	}
	echo '</div></div>';
}

/**
 * One pane: the header (the question, one line under it), the body, and the footer bar when it has one.
 *
 * @param string               $name  Pane name (data-cp-choice-dialog-pane).
 * @param array<string, mixed> $pane  title, lede, cards, body, footer, pinned, bleed.
 * @param bool                 $first Whether it is the pane that shows first.
 * @return void
 */
function mankai_admin_portal_render_choice_dialog_pane( $name, array $pane, $first ) {
	echo '<section class="cp-choice-dialog__pane" data-cp-choice-dialog-pane="' . esc_attr( sanitize_key( $name ) ) . '"' . ( ! empty( $pane['pinned'] ) ? ' data-cp-choice-dialog-pinned' : '' ) . ( $first ? '' : ' hidden' ) . '>';
	echo '<div class="cp-choice-dialog__head">';
	echo '<h2 class="cp-choice-dialog__title">' . esc_html( (string) ( $pane['title'] ?? '' ) ) . '</h2>';
	if ( isset( $pane['lede'] ) && is_callable( $pane['lede'] ) ) {
		echo '<p class="cp-choice-dialog__lede">';
		call_user_func( $pane['lede'] );
		echo '</p>';
	} elseif ( ! empty( $pane['lede'] ) ) {
		echo '<p class="cp-choice-dialog__lede">' . esc_html( (string) $pane['lede'] ) . '</p>';
	}
	echo '</div>';
	$has_cards = ! empty( $pane['cards'] ) && is_array( $pane['cards'] );
	$has_body  = isset( $pane['body'] ) && is_callable( $pane['body'] );
	if ( $has_cards || $has_body ) {
		echo '<div class="cp-choice-dialog__body' . ( ! empty( $pane['bleed'] ) ? ' cp-choice-dialog__body--bleed' : '' ) . '">';
		if ( $has_cards ) {
			echo '<div class="cp-choice-dialog__cards">';
			foreach ( $pane['cards'] as $card ) {
				mankai_admin_portal_render_choice_dialog_card( (array) $card );
			}
			echo '</div>';
		}
		if ( $has_body ) {
			call_user_func( $pane['body'] );
		}
		echo '</div>';
	}
	if ( isset( $pane['footer'] ) && is_callable( $pane['footer'] ) ) {
		echo '<div class="cp-choice-dialog__footer cp-shell-popup__footer">';
		call_user_func( $pane['footer'] );
		echo '</div>';
	}
	echo '</section>';
}

/**
 * One choice card: illustration on top, title and a line of text under it.
 *
 * A card with 'href' is a link to another page; one with 'cta' (label, url) is a plain box whose own link
 * (the button of a choice that is switched off) is the only thing to click, and 'badge' is a small label above its title.
 *
 * @param array<string, mixed> $card title, text, illust, tone, go, attrs, disabled, href, badge, cta.
 * @return void
 */
function mankai_admin_portal_render_choice_dialog_card( array $card ) {
	$attrs = isset( $card['attrs'] ) && is_array( $card['attrs'] ) ? $card['attrs'] : array();
	$class = 'cp-choice-dialog__card' . ( ! empty( $card['disabled'] ) ? ' cp-choice-dialog__card--off' : '' );
	if ( ! empty( $attrs['class'] ) ) {
		$class .= ' ' . (string) $attrs['class'];
	}
	unset( $attrs['class'] );
	if ( ! empty( $card['go'] ) ) {
		$attrs['data-cp-choice-dialog-go'] = sanitize_key( (string) $card['go'] );
	}
	$href = isset( $card['href'] ) ? (string) $card['href'] : '';
	$cta  = isset( $card['cta'] ) && is_array( $card['cta'] ) && ! empty( $card['cta']['url'] ) && ! empty( $card['cta']['label'] ) ? $card['cta'] : array();
	$tag  = '' !== $href ? 'a' : ( ! empty( $cta ) ? 'div' : 'button' );

	echo '<' . esc_attr( $tag ) . ( 'button' === $tag ? ' type="button"' : '' ) . ' class="' . esc_attr( $class ) . '"' . ( 'a' === $tag ? ' href="' . esc_url( $href ) . '"' : '' );
	foreach ( $attrs as $name => $value ) {
		echo ' ' . esc_attr( (string) $name ) . '="' . esc_attr( (string) $value ) . '"';
	}
	echo ( ! empty( $card['disabled'] ) && 'button' === $tag ? ' disabled' : '' ) . '>';
	echo '<span class="cp-choice-dialog__card-cover" data-tone="' . esc_attr( sanitize_key( (string) ( $card['tone'] ?? '' ) ) ) . '">';
	$url = ( ! empty( $card['illust'] ) && function_exists( 'mankai_illust_url' ) ) ? (string) mankai_illust_url( (string) $card['illust'] ) : '';
	if ( '' !== $url ) {
		echo '<img class="cp-choice-dialog__card-img" src="' . esc_url( $url ) . '" alt="" width="260" height="260" decoding="async" />';
	}
	echo '</span>';
	echo '<span class="cp-choice-dialog__card-body">';
	if ( ! empty( $card['badge'] ) ) {
		echo '<span class="cp-choice-dialog__badge">' . esc_html( (string) $card['badge'] ) . '</span>';
	}
	echo '<span class="cp-choice-dialog__card-title">' . esc_html( (string) ( $card['title'] ?? '' ) ) . '</span>';
	echo '<span class="cp-choice-dialog__card-text">' . esc_html( (string) ( $card['text'] ?? '' ) ) . '</span>';
	if ( ! empty( $cta ) ) {
		echo '<a class="crm-btn crm-btn--primary crm-btn--sm cp-choice-dialog__cta" href="' . esc_url( (string) $cta['url'] ) . '">' . esc_html( (string) $cta['label'] ) . '</a>';
	}
	echo '</span>';
	echo '</' . esc_attr( $tag ) . '>';
}

/**
 * A small line icon for a footer button (16px, drawn in the button's text colour): the chevrons that say
 * Back and go on, and the check on a button that saves.
 *
 * @param string $name chevron-left, chevron-right or check.
 * @return string SVG markup, '' for an unknown name.
 */
function mankai_admin_portal_choice_dialog_icon( $name ) {
	$paths = array(
		'chevron-left'  => '<polyline points="15 18 9 12 15 6"/>',
		'chevron-right' => '<polyline points="9 18 15 12 9 6"/>',
		'check'         => '<polyline points="5 12.5 9.5 17 19 7.5"/>',
	);
	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}
	return '<svg class="cp-choice-dialog__icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}

/**
 * Load the dialog script (once per page), for pages that load a dialog later
 * by AJAX.
 *
 * @return void
 */
function mankai_admin_portal_choice_dialog_enqueue() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'wp_enqueue_script' ) ) {
		return;
	}
	$js = 'assets/js/choice-dialog.js';
	wp_enqueue_script( 'mankai-choice-dialog', trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js ), true );
}
