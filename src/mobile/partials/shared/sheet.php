<?php
/**
 * Shared partial: bottom sheet (Pattern D). One frame for every sheet in the phone app: the title on
 * the left, a close button on the right, and a body that scrolls inside the sheet. A form's
 * `.cpm-sheet-form__actions` row pins itself to the bottom of the body (mobile.css, "CPM SHEET").
 *
 * The small handle at the top is the sign that the sheet drags down to close; includes/admin-portal/
 * admin-portal-sheet.js does the dragging, and ends it by pressing the close button, so closing by swipe is
 * closing by the X. A sheet that is saving ignores the drag: its script disables the action button (the
 * submit button in `.cpm-sheet-form__actions`) or sets aria-busy="true" on the form while the request runs.
 *
 * Expected vars: $mankai_sheet_id (string), $mankai_sheet_title (string), $mankai_sheet_cb (callable), $mankai_sheet_data (array),
 *   $mankai_sheet_attrs (array, optional): extra attributes on the sheet, name => value (the data-* hooks a
 *   sheet's script reads).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_sheet_attrs = isset( $mankai_sheet_attrs ) && is_array( $mankai_sheet_attrs ) ? $mankai_sheet_attrs : array();
?>
<div class="cpm-sheet-scrim" id="<?php echo esc_attr( $mankai_sheet_id ); ?>-scrim" hidden
	data-sheet-scrim="<?php echo esc_attr( $mankai_sheet_id ); ?>"></div>
<div class="cpm-sheet" id="<?php echo esc_attr( $mankai_sheet_id ); ?>" hidden role="dialog" aria-modal="true"
	aria-labelledby="<?php echo esc_attr( $mankai_sheet_id ); ?>-title"
	<?php
	foreach ( $mankai_sheet_attrs as $mankai_sheet_attr_name => $mankai_sheet_attr_value ) {
		echo ' ' . esc_attr( sanitize_key( (string) $mankai_sheet_attr_name ) ) . '="' . esc_attr( (string) $mankai_sheet_attr_value ) . '"';
	}
	// The sheet asks before X, the scrim, Esc or a swipe throw away what was typed in it.
	// The same attributes as mankai_portal_unsaved_guard_panel_attrs( close selector, scrim selector ), each value escaped here.
	echo ' data-cp-unsaved-guard="1" data-cp-guard-exit="' . esc_attr( '[data-sheet-close="' . $mankai_sheet_id . '"]' ) . '" data-cp-guard-backdrop="' . esc_attr( '#' . $mankai_sheet_id . '-scrim' ) . '" data-cp-guard-esc="1" data-cp-guard-compare="1"';
	?>
>
	<span class="cpm-sheet__handle" aria-hidden="true"></span>
	<div class="cpm-sheet__header">
		<h2 class="cpm-sheet__title" id="<?php echo esc_attr( $mankai_sheet_id ); ?>-title"><?php echo esc_html( $mankai_sheet_title ); ?></h2>
		<button type="button" class="cpm-sheet__close" data-sheet-close="<?php echo esc_attr( $mankai_sheet_id ); ?>"
			aria-label="<?php esc_attr_e( 'Close', 'mankai-crm' ); ?>"><?php mankai_mobile_print_icon( 'x', 18 ); ?></button>
	</div>
	<div class="cpm-sheet__body">
		<?php
		if ( is_callable( $mankai_sheet_cb ) ) {
			call_user_func( $mankai_sheet_cb, $mankai_sheet_data );
		}
		?>
	</div>
</div>
