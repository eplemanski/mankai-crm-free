<?php
/**
 * Native mobile sheet body: move a session or an appointment to another time. A week strip, the
 * picked day's free times, then the confirm row pinned to the bottom of the sheet.
 *
 * The page's script fills and saves it through the data-resched-* hooks: session-reschedule.js on a
 * session's page, dashboard-today.js on Home. The sheet itself carries data-cpm-ev-resched and the
 * event's id, type and slot settings (see the callers).
 *
 * @package Mankai_CRM
 *
 * @var string $mankai_type_label The session or appointment type, shown in the pill.
 * @var string $mankai_type_raw   'session' or 'lead': picks the pill's color.
 * @var int    $mankai_duration   Length in minutes.
 * @var string $mankai_context    Optional: which session this is (its day, time and client), one line that takes the
 *                         pill's place; Coming up's Actions sheet prints the same line under its title.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_type_label = isset( $mankai_type_label ) ? (string) $mankai_type_label : '';
$mankai_type_raw   = isset( $mankai_type_raw ) ? sanitize_html_class( (string) $mankai_type_raw ) : 'session';
$mankai_duration   = isset( $mankai_duration ) ? (int) $mankai_duration : 60;
$mankai_context    = isset( $mankai_context ) ? (string) $mankai_context : '';
?>
<div class="cpm-resched__context">
	<?php if ( '' !== $mankai_context ) : ?>
		<span class="cpm-resched__context-text"><?php echo esc_html( $mankai_context ); ?></span>
	<?php elseif ( '' !== $mankai_type_label ) : ?>
		<span class="cpm-resched__type-pill cpm-resched__type-pill--<?php echo esc_attr( $mankai_type_raw ); ?>"><?php echo esc_html( $mankai_type_label ); ?></span>
	<?php endif; ?>
	<span class="cpm-resched__duration"><?php echo esc_html( mankai_portal_duration_words( $mankai_duration ) ); ?></span>
</div>
<div class="cpm-resched__cal" data-resched-cal>
	<div class="cpm-resched__cal-nav">
		<button type="button" class="cpm-resched__cal-prev" data-resched-prev aria-label="<?php esc_attr_e( 'Previous week', 'mankai-crm' ); ?>"><?php mankai_mobile_print_icon( 'chevron-left', 18 ); ?></button>
		<span class="cpm-resched__cal-month" data-resched-month></span>
		<button type="button" class="cpm-resched__cal-next" data-resched-next aria-label="<?php esc_attr_e( 'Next week', 'mankai-crm' ); ?>"><?php mankai_mobile_print_icon( 'chevron-right', 18 ); ?></button>
	</div>
	<div class="cpm-resched__days" data-resched-days></div>
</div>
<div class="cpm-resched__slots" data-resched-slots>
	<p class="cpm-resched__slots-empty"><?php esc_html_e( 'Pick a day to see available times', 'mankai-crm' ); ?></p>
</div>
<div class="cpm-ev-sheet__feedback" role="status" data-resched-feedback hidden>
	<span class="cpm-ev-sheet__feedback-icon" aria-hidden="true"><?php mankai_mobile_print_icon( 'check', 24 ); ?></span>
	<span class="cpm-ev-sheet__feedback-text"></span>
</div>
<div class="cpm-sheet-form__actions cpm-resched__confirm" data-resched-confirm hidden>
	<p class="cpm-form-msg" role="alert" data-resched-error hidden></p>
	<p class="cpm-resched__confirm-summary" data-resched-summary></p>
	<button type="button" class="cpm-action-primary cpm-action-primary--save" data-resched-save><?php mankai_mobile_print_button_inner( __( 'Confirm reschedule', 'mankai-crm' ), 'check' ); ?></button>
</div>
