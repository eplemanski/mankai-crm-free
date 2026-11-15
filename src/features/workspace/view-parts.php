<?php
/**
 * A record view's parts: the cards of a view (a session, a print order, a record's bar) that are computed apart from
 * their markup. Each has a data function and a markup function in its own feature, and the view prints it through
 * mankai_workspace_view_part(). The PHP page prints the markup. A screen that draws a part itself (the browser-drawn
 * workspace screens, src/app/workspace-parts.php) turns it on with the first filter, for one view, receives the data
 * through the second and gets an empty placeholder in the markup's place. Free code names no screen.
 *
 * The views: `session` (src/features/sessions/view-parts.php), `porder` (src/features/print-orders/view-parts.php) and
 * `record`, the pieces every record pane shares (src/features/workspace/record-parts.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One part of a view: its markup, or, for a screen that draws the part itself, a placeholder.
 *
 * @param string              $view   The view the part belongs to (session|porder|record).
 * @param string              $kind   The part, unique across views (session-notes, porder-notes, record-menu, ...).
 * @param array<string,mixed> $data   The part's data (its data function).
 * @param callable            $render ( array $data ): string, the part's markup.
 * @return string Escaped markup.
 */
function mankai_workspace_view_part( $view, $kind, array $data, $render ) {
	$view = (string) $view;
	$kind = (string) $kind;
	/**
	 * Filters the parts of a view a screen draws itself.
	 *
	 * @param string[] $kinds Part kinds; none by default (the PHP page prints every part).
	 * @param string   $view  The view.
	 */
	$drawn = (array) apply_filters( 'mankai_workspace_view_data_parts', array(), $view );
	if ( in_array( $kind, $drawn, true ) ) {
		/**
		 * A part the screen draws itself: its data, which the screen takes and returns as it is.
		 *
		 * @param array<string,mixed> $data Its data.
		 * @param string              $kind The part.
		 * @param string              $view The view.
		 */
		apply_filters( 'mankai_workspace_view_part_data', $data, $kind, $view );
		return '<div data-cp-part="' . esc_attr( $kind ) . '"></div>';
	}
	return (string) call_user_func( $render, $data );
}
