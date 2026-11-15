<?php
/**
 * Phone app kit: the pieces pages and bottom sheets share, written once.
 *
 * The sheet frame is partials/shared/sheet.php (mankai_mobile_sheet()). The look is assets/css/mobile/mobile.css,
 * "CPM SHEET" (frame, pinned footer), "CPM FORM KIT" (field rows, labels, inputs, check rows) and
 * "CPM CLOSE PILL" (the way out of a page) with "CPM RECORD BAR" (the header of a page about one record).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What goes inside a phone button: an optional leading icon, then the label in its own span (the
 * shape shared/action-button.php prints). A script changes the label through the span and the icon stays.
 *
 * @param string $label Button text.
 * @param string $icon  Optional mankai_mobile_icon() name.
 * @return string Markup, safe to print as is: the icon is static SVG and the label is escaped here.
 */
function mankai_mobile_button_inner( $label, $icon = '' ) {
	return mankai_mobile_icon( (string) $icon, 18 ) . '<span class="cpm-action__label">' . esc_html( (string) $label ) . '</span>';
}

/**
 * Prints what goes inside a phone button (mankai_mobile_button_inner()) through the phone allowlist.
 *
 * @param string $label Button text.
 * @param string $icon  Optional mankai_mobile_icon() name.
 * @return void
 */
function mankai_mobile_print_button_inner( $label, $icon = '' ) {
	echo wp_kses( mankai_mobile_button_inner( $label, $icon ), mankai_mobile_allowed_html() );
}

/**
 * The phone's one way out of a page: a soft gray pill with an X and "Close". Every page that can be left
 * prints this and no other leave control, so every page leaves the same way.
 *
 * A URL makes it a link. No URL but attributes makes it a button a script wires (the account panel). Neither
 * makes an inert pill, for a page that has nowhere to go back to.
 *
 * @param string               $url   Where Close goes, or ''.
 * @param array<string,string> $attrs Attributes for the button form, e.g. an id and data-* hooks.
 * @return string Markup, safe to print as is: the icon is static SVG and the rest is escaped here.
 */
function mankai_mobile_close_pill( $url = '', array $attrs = array() ) {
	$inner = mankai_mobile_icon( 'x', 16 ) . '<span class="cpm-close-pill__label">' . esc_html__( 'Close', 'mankai-crm' ) . '</span>';
	$extra = '';
	foreach ( $attrs as $name => $value ) {
		$name = (string) preg_replace( '/[^a-z0-9_:-]/i', '', (string) $name );
		if ( '' !== $name ) {
			$extra .= ' ' . $name . '="' . esc_attr( (string) $value ) . '"';
		}
	}
	if ( '' !== (string) $url ) {
		return '<a class="cpm-close-pill" href="' . esc_url( (string) $url ) . '"' . $extra . '>' . $inner . '</a>';
	}
	if ( $attrs ) {
		return '<button type="button" class="cpm-close-pill"' . $extra . '>' . $inner . '</button>';
	}
	return '<span class="cpm-close-pill cpm-close-pill--static">' . $inner . '</span>';
}

/**
 * Prints the Close pill (mankai_mobile_close_pill()) through the phone allowlist.
 *
 * @param string               $url   Where Close goes, or ''.
 * @param array<string,string> $attrs Attributes for the button form, e.g. an id and data-* hooks.
 * @return void
 */
function mankai_mobile_print_close_pill( $url = '', array $attrs = array() ) {
	echo wp_kses( mankai_mobile_close_pill( $url, $attrs ), mankai_mobile_allowed_html() );
}

/**
 * The header of a page that shows one record (a session, a client, a lead, a conversation): the Close pill on the
 * left; on the right the page's Actions button, when it has one, then Today's Tasks. It never has a title:
 * the record's name is the title at the top of the content. There is no account control: that is the More page's.
 *
 * @param string     $back_url Where Close goes.
 * @param array|null $action   The page's Actions button (an action for mankai_m_render_action_button()), or null.
 * @param bool       $tasks    Whether the Today's Tasks button follows the Actions button. Default true.
 * @return void
 */
function mankai_mobile_record_header( $back_url, $action = null, $tasks = true ) {
	?>
	<header class="cpm-record-bar" role="banner">
		<div class="cpm-record-bar__leading">
			<?php mankai_mobile_print_close_pill( (string) $back_url ); ?>
		</div>
		<div class="cpm-record-bar__trailing">
			<?php
			if ( is_array( $action ) ) {
				$action['primary'] = true;
				echo '<div class="cpm-mobile-header__actions">';
				mankai_m_render_action_button( $action );
				echo '</div>';
			}
			if ( $tasks ) {
				mankai_mobile_header_tasks_button();
			}
			?>
		</div>
	</header>
	<?php
}

/**
 * The opening of one section of the phone app's Account page: a native details element, closed, whose summary is
 * the section's title with a chevron. Whoever opens one prints the section's content and then
 * mankai_mobile_account_section_close(). The page's own sections and the ones modules add on the
 * mankai_mobile_account_settings_sections hook all use it, so the page is a short list that opens one subject at
 * a time (assets/js/mobile/account-sections.js closes the others). Look: mobile.css, "ACCOUNT PAGE".
 *
 * @param string $id    Short name of the section (details, signin, notifications, tasks, offline).
 * @param string $title Title.
 * @return string Markup, escaped where it is built.
 */
function mankai_mobile_account_section_open( $id, $title ) {
	return '<details class="cpm-acct__sec" data-acct-sec="' . esc_attr( (string) $id ) . '">'
		. '<summary class="cpm-acct__sec-head"><span class="cpm-acct__sec-title">' . esc_html( (string) $title ) . '</span>'
		. '<span class="cpm-acct__sec-chev" aria-hidden="true">' . mankai_mobile_icon( 'chevron-down', 18 ) . '</span></summary>'
		. '<div class="cpm-acct__sec-body">';
}

/**
 * The end of a section opened by mankai_mobile_account_section_open().
 *
 * @return string Markup.
 */
function mankai_mobile_account_section_close() {
	return '</div></details>';
}

/**
 * Prints a sheet form's action row: the footer that stays pinned to the bottom of the sheet. Cancel
 * (closes the sheet) on the left when a sheet id is given, the main button on the right.
 *
 * @param array<string,mixed> $args {
 *     The row.
 *
 *     @type string $label    Main button label.
 *     @type string $icon     Main button icon, a mankai_mobile_icon() name. Default 'check'.
 *     @type bool   $save     True for a save (green); false for another main action (blue). Default true.
 *     @type string $sheet_id The sheet the Cancel button closes; empty for no Cancel button.
 *     @type string $cancel   Cancel label. Default "Cancel".
 *     @type string $form     Id of the form the main button submits, when the row sits outside it.
 * }
 * @return void
 */
function mankai_mobile_sheet_footer( array $args ) {
	$label    = (string) ( $args['label'] ?? '' );
	$icon     = (string) ( $args['icon'] ?? 'check' );
	$sheet_id = (string) ( $args['sheet_id'] ?? '' );
	$cancel   = (string) ( $args['cancel'] ?? __( 'Cancel', 'mankai-crm' ) );
	$form     = (string) ( $args['form'] ?? '' );
	$main     = 'cpm-action-primary' . ( ( $args['save'] ?? true ) ? ' cpm-action-primary--save' : '' );

	echo '<div class="cpm-sheet-form__actions">';
	if ( '' !== $sheet_id ) {
		echo '<button type="button" class="cpm-action-secondary" data-sheet-close="' . esc_attr( $sheet_id ) . '">';
		mankai_mobile_print_button_inner( $cancel );
		echo '</button>';
	}
	if ( '' !== $label ) {
		echo '<button type="submit" class="' . esc_attr( $main ) . '"' . ( '' !== $form ? ' form="' . esc_attr( $form ) . '"' : '' ) . '>';
		mankai_mobile_print_button_inner( $label, $icon );
		echo '</button>';
	}
	echo '</div>';
}
