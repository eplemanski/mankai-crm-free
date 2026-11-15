<?php
/**
 * Shared partial: a record row for lists of things the studio logged (an expense, a trip): the title, a small
 * gray line under it that starts with the day ("Aug 20 · Software"), and an amount at the right with an
 * optional note under it. No date tile: that look belongs to sessions. Nothing in the row opens; the phone app
 * lists these and the desktop changes them.
 *
 * Expected vars: $mankai_row_day (string, Y-m-d), $mankai_row_title (string), $mankai_row_meta (string, what follows the day),
 *   $mankai_row_end (string, the amount at the right), $mankai_row_note (string, small line under it),
 *   $mankai_row_note_icon (string, mankai_mobile_icon() name before that line).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_row_day       = isset( $mankai_row_day ) ? (string) $mankai_row_day : '';
$mankai_row_title     = isset( $mankai_row_title ) ? (string) $mankai_row_title : '';
$mankai_row_meta      = isset( $mankai_row_meta ) ? (string) $mankai_row_meta : '';
$mankai_row_end       = isset( $mankai_row_end ) ? (string) $mankai_row_end : '';
$mankai_row_note      = isset( $mankai_row_note ) ? (string) $mankai_row_note : '';
$mankai_row_note_icon = isset( $mankai_row_note_icon ) ? (string) $mankai_row_note_icon : '';
// "Aug 20", and the year too once it is not this one.
$mankai_row_day_text = '' === $mankai_row_day ? '' : mankai_portal_deck_day( $mankai_row_day, substr( $mankai_row_day, 0, 4 ) === substr( (string) current_time( 'Y-m-d' ), 0, 4 ) ? 'M j' : 'M j, Y' );
$mankai_row_line     = implode( ' · ', array_filter( array( $mankai_row_day_text, $mankai_row_meta ) ) );
?>
<div class="cpm-record-row" role="listitem">
	<div class="cpm-record-row__main">
		<span class="cpm-record-row__title"><?php echo esc_html( $mankai_row_title ); ?></span>
		<?php if ( '' !== $mankai_row_line ) : ?>
			<span class="cpm-record-row__meta"><?php echo esc_html( $mankai_row_line ); ?></span>
		<?php endif; ?>
	</div>
	<?php if ( '' !== $mankai_row_end ) : ?>
		<div class="cpm-record-row__end">
			<span class="cpm-record-row__amount"><?php echo esc_html( $mankai_row_end ); ?></span>
			<?php if ( '' !== $mankai_row_note ) : ?>
				<span class="cpm-record-row__note"><?php mankai_mobile_print_icon( $mankai_row_note_icon, 12 ); ?><?php echo esc_html( $mankai_row_note ); ?></span>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</div>
