<?php
/**
 * The Block off time dialog on the Calendar page: three steps (details, time, review) in the shared dialog frame
 * (assets/css/popups/shell-popup.css), driven by assets/js/cp-cal-page.js.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The dialog: backdrop, card, header with the round X, the stepper, the three steps and the footer bar.
 *
 * @return void
 */
function mankai_portal_admin_calendar_echo_block_modal() {
	// The dialog asks before Cancel, X, the backdrop or Esc throw away what was typed; Leave puts the fields back.
	$guard = mankai_portal_unsaved_guard_panel_attrs(
		'[data-cp-block-dismiss], #cp-cal-block-dismiss',
		'',
		array(
			'restore' => true,
		)
	);
	?>
<!-- Block Time Modal -->
<div class="cp-cal-modal cp-cal-block-modal cp-shell-staff-overlay cp-shell-overlay" id="cp-cal-block-modal" style="display:none;" aria-hidden="true" data-cp-block-steps="3"<?php echo $guard; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_unsaved_guard_attrs(). ?>>
	<div class="cp-cal-modal__overlay" data-cp-block-dismiss></div>
	<div class="cp-cal-modal__content cp-shell-popup cp-shell-popup--dialog" role="dialog" aria-modal="true" aria-labelledby="cp-cal-block-heading">
		<div class="cp-cal-modal__header cp-shell-popup__header">
			<h3 class="cp-shell-popup__title" id="cp-cal-block-heading"><?php echo esc_html__( 'Block off time', 'mankai-crm' ); ?></h3>
			<button type="button" class="cp-cal-modal__close cp-shell-popup__close" data-cp-block-dismiss aria-label="<?php echo esc_attr__( 'Close', 'mankai-crm' ); ?>">&times;</button>
		</div>
	<?php
	mankai_portal_admin_calendar_echo_block_modal_stepper();
	mankai_portal_admin_calendar_echo_block_modal_steps();
	mankai_portal_admin_calendar_echo_block_modal_footer();
	?>
		</div>
	</div>
	<?php
}

/**
 * The stepper under the header: Details, Time, Review.
 *
 * @return void
 */
function mankai_portal_admin_calendar_echo_block_modal_stepper() {
	?>
	<div class="cp-cal-block-stepper cp-cal-quick-stepper" id="cp-cal-block-stepper" aria-label="<?php echo esc_attr__( 'Steps', 'mankai-crm' ); ?>">
		<div class="cp-cal-quick-stepper__step is-active" data-cp-bs-step="1">
			<span class="cp-cal-quick-stepper__num">1</span>
			<span class="cp-cal-quick-stepper__label"><?php echo esc_html__( 'Details', 'mankai-crm' ); ?></span>
		</div>
		<div class="cp-cal-quick-stepper__line" data-cp-bs-line="1" aria-hidden="true"></div>
		<div class="cp-cal-quick-stepper__step" data-cp-bs-step="2">
			<span class="cp-cal-quick-stepper__num">2</span>
			<span class="cp-cal-quick-stepper__label"><?php echo esc_html__( 'Time', 'mankai-crm' ); ?></span>
		</div>
		<div class="cp-cal-quick-stepper__line" data-cp-bs-line="2" aria-hidden="true"></div>
		<div class="cp-cal-quick-stepper__step" data-cp-bs-step="3">
			<span class="cp-cal-quick-stepper__num">3</span>
			<span class="cp-cal-quick-stepper__label"><?php echo esc_html__( 'Review', 'mankai-crm' ); ?></span>
		</div>
	</div>
	<?php
}

/**
 * The three steps' fields: title and reason, dates and times, the review.
 *
 * @return void
 */
function mankai_portal_admin_calendar_echo_block_modal_steps() {
	?>
	<div class="cp-cal-modal__body cp-shell-popup__body">
		<div class="cp-cal-block-form">
			<div class="cp-cal-block-step" id="cp-cal-block-step-1">
				<div class="cp-cal-form-row">
					<label class="cp-cal-block-field__label" for="cp-cal-block-title"><?php echo esc_html__( 'Title', 'mankai-crm' ); ?></label>
					<input type="text" id="cp-cal-block-title" placeholder="<?php echo esc_attr__( 'e.g. Vacation, Personal', 'mankai-crm' ); ?>" autocomplete="off" />
				</div>
				<div class="cp-cal-form-row">
					<label class="cp-cal-block-field__label" for="cp-cal-block-reason"><?php echo esc_html__( 'Reason', 'mankai-crm' ); ?> <span class="cp-cal-block-field__optional"><?php echo esc_html__( 'optional', 'mankai-crm' ); ?></span></label>
					<textarea id="cp-cal-block-reason" rows="3" placeholder="<?php echo esc_attr__( 'Optional note on the calendar', 'mankai-crm' ); ?>"></textarea>
				</div>
			</div>
			<div class="cp-cal-block-step cp-cal-block-step--hidden" id="cp-cal-block-step-2">
				<div class="cp-cal-form-row cp-cal-form-row--2 cp-cal-form-row--block-dates" id="cp-cal-block-dates-row">
					<div class="cp-cal-form-field">
						<label for="cp-cal-block-start"><?php echo esc_html__( 'Start date', 'mankai-crm' ); ?></label>
						<div class="cp-cal-date-shell">
							<input type="date" id="cp-cal-block-start" placeholder="<?php echo esc_attr__( 'yyyy-mm-dd', 'mankai-crm' ); ?>" />
						</div>
					</div>
					<div class="cp-cal-form-field">
						<label for="cp-cal-block-end"><?php echo esc_html__( 'End date', 'mankai-crm' ); ?></label>
						<div class="cp-cal-date-shell">
							<input type="date" id="cp-cal-block-end" placeholder="<?php echo esc_attr__( 'yyyy-mm-dd', 'mankai-crm' ); ?>" />
						</div>
					</div>
				</div>
				<div class="cp-cal-form-row cp-cal-block-allday-row">
					<label class="cp-cal-block-allday" for="cp-cal-block-repeat">
						<input type="checkbox" id="cp-cal-block-repeat" />
						<span class="cp-cal-block-allday__track" aria-hidden="true"></span>
						<span class="cp-cal-block-allday__text"><?php echo esc_html__( 'Repeats weekly', 'mankai-crm' ); ?></span>
					</label>
				</div>
				<div class="cp-cal-form-row cp-cal-form-row--block-repeat" id="cp-cal-block-repeat-row" style="display:none;">
					<div class="cp-cal-form-field">
						<label for="cp-cal-block-repeat-until"><?php echo esc_html__( 'Repeat until', 'mankai-crm' ); ?> <span class="cp-cal-block-field__optional"><?php echo esc_html__( 'optional', 'mankai-crm' ); ?></span></label>
						<div class="cp-cal-date-shell">
							<input type="date" id="cp-cal-block-repeat-until" placeholder="<?php echo esc_attr__( 'yyyy-mm-dd', 'mankai-crm' ); ?>" />
						</div>
					</div>
				</div>
				<div class="cp-cal-form-row cp-cal-block-allday-row">
					<label class="cp-cal-block-allday" for="cp-cal-block-allday">
						<input type="checkbox" id="cp-cal-block-allday" checked />
						<span class="cp-cal-block-allday__track" aria-hidden="true"></span>
						<span class="cp-cal-block-allday__text"><?php echo esc_html__( 'All day', 'mankai-crm' ); ?></span>
					</label>
				</div>
				<div class="cp-cal-form-row cp-cal-form-row--2 cp-cal-form-row--block-times cp-cal-block-times--hidden" id="cp-cal-block-times">
					<div class="cp-cal-form-field">
						<label for="cp-cal-block-stime"><?php echo esc_html__( 'Start time', 'mankai-crm' ); ?></label>
						<div class="cp-cal-time-shell">
							<input type="time" id="cp-cal-block-stime" value="09:00" placeholder="<?php echo esc_attr__( 'hh:mm', 'mankai-crm' ); ?>" />
						</div>
					</div>
					<div class="cp-cal-form-field">
						<label for="cp-cal-block-etime"><?php echo esc_html__( 'End time', 'mankai-crm' ); ?></label>
						<div class="cp-cal-time-shell">
							<input type="time" id="cp-cal-block-etime" value="17:00" placeholder="<?php echo esc_attr__( 'hh:mm', 'mankai-crm' ); ?>" />
						</div>
					</div>
				</div>
			</div>
			<div class="cp-cal-block-step cp-cal-block-step--hidden" id="cp-cal-block-step-3">
				<div class="cp-cal-block-review" id="cp-cal-block-review"></div>
			</div>
		</div>
	</div>
	<?php
}

/**
 * The footer bar: Cancel on the left; Back, Next and Save block take turns on the right.
 *
 * @return void
 */
function mankai_portal_admin_calendar_echo_block_modal_footer() {
	?>
	<div class="cp-cal-modal__footer cp-cal-block-footer cp-cal-block-footer--step1 cp-shell-popup__footer" id="cp-cal-block-footer">
		<button type="button" class="crm-btn crm-btn--secondary" id="cp-cal-block-dismiss"><?php echo esc_html__( 'Cancel', 'mankai-crm' ); ?></button>
		<button type="button" class="crm-btn crm-btn--secondary" id="cp-cal-block-back" style="display:none;"><?php echo esc_html__( 'Back', 'mankai-crm' ); ?></button>
		<button type="button" class="crm-btn crm-btn--primary" id="cp-cal-block-next"><?php echo esc_html__( 'Next', 'mankai-crm' ); ?></button>
		<button type="button" class="crm-btn crm-btn--success" id="cp-cal-block-save" style="display:none;"><?php echo esc_html__( 'Save block', 'mankai-crm' ); ?></button>
	</div>
	<?php
}
