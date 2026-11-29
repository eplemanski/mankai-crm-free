<?php
/**
 * Shared Quick New Session / appointment modal markup (calendar + sessions hub).
 *
 * The wizard's script contract is its element ids (cp-cal-quick-*), which the sessions hub
 * (assets/js/sessions-quick-hub.js) and the calendar page (assets/js/cp-cal-page.js) both drive;
 * its look is assets/css/popups/quick-session-modal.css (classes cp-nsw*).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fixed inline stroke icon for the wizard's own chrome.
 *
 * @param string $name Icon key.
 * @return string Fixed SVG markup, '' for an unknown key.
 */
function mankai_cal_quick_modal_icon( $name ) {
	$paths = array(
		'close'      => '<path d="M6 6l12 12M18 6L6 18"/>',
		'check'      => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
		'chev-up'    => '<path d="M6 15l6-6 6 6"/>',
		'chev-down'  => '<path d="M6 9l6 6 6-6"/>',
		'chev-left'  => '<path d="M15 6l-6 6 6 6"/>',
		'chev-right' => '<path d="M9 6l6 6-6 6"/>',
	);
	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}
	return '<svg class="cp-nsw__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}

/**
 * Echo an icon (fixed markup, nothing from the request).
 *
 * @param string $name Icon key.
 * @return void
 */
function mankai_cal_quick_modal_echo_icon( $name ) {
	echo mankai_cal_quick_modal_icon( $name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup from the map above.
}

/**
 * Words the wizard's shared script (assets/js/cp-cal-quick-wizard.js) and scheduler print.
 *
 * @return array<string, string>
 */
function mankai_cal_quick_modal_strings() {
	return array(
		'loading'      => __( 'Finding times…', 'mankai-crm' ),
		'noSlots'      => __( 'Nothing is free on this day. Pick another day.', 'mankai-crm' ),
		/* translators: %s: a date such as "Thursday, October 22". */
		'noSlotsOn'    => __( 'Nothing is free on %s. Pick another day.', 'mankai-crm' ),
		'loadFailed'   => __( 'Could not load times.', 'mankai-crm' ),
		'retry'        => __( 'Try again', 'mankai-crm' ),
		'network'      => __( 'Could not reach the server. Check your connection and try again.', 'mankai-crm' ),
		'creating'     => __( 'Creating…', 'mankai-crm' ),
		'createFailed' => __( 'The session could not be created. Please try again.', 'mankai-crm' ),
		/* translators: %s: the name of someone already on the Clients list */
		'existsText'   => __( 'This email is already on your list as %s.', 'mankai-crm' ),
		/* translators: %s: the name of someone already on the Clients list */
		'existsUse'    => __( 'Use %s', 'mankai-crm' ),
	);
}

/**
 * The step names, in order.
 *
 * @param bool $is_ph Photographer (sessions) mode.
 * @return string[]
 */
function mankai_cal_quick_modal_step_names( $is_ph ) {
	if ( $is_ph ) {
		return array( __( 'Client', 'mankai-crm' ), __( 'Type', 'mankai-crm' ), __( 'Details', 'mankai-crm' ), __( 'Schedule', 'mankai-crm' ) );
	}
	return array( __( 'Identity', 'mankai-crm' ), __( 'Schedule', 'mankai-crm' ) );
}

/**
 * Quick-add dialog: header, the named steps, the scrolling body and the pinned footer.
 *
 * @param array $args {
 *     Optional. Arguments.
 *
 *     @type bool   $is_ph               Photographer (sessions) mode.
 *     @type array  $appointment_types   Configured appointment types (appointment flow).
 *     @type string $extra_modal_classes Extra classes for the root element.
 * }
 */
function mankai_cal_render_quick_add_modal( $args = array() ) {
	// QA-002: one modal host per document (fixed IDs); first caller wins. A copy for another document (own_document:
	// the Calendar's markup the browser-drawn app asks for) is printed whatever this request printed before.
	static $rendered = false;
	if ( $rendered && empty( $args['own_document'] ) ) {
		return;
	}
	$rendered = true;

	$args              = wp_parse_args(
		$args,
		array(
			'is_ph'               => false,
			'appointment_types'   => array(),
			'extra_modal_classes' => '',
		)
	);
	$is_ph             = (bool) $args['is_ph'];
	$appointment_types = is_array( $args['appointment_types'] ) ? $args['appointment_types'] : array();
	$extra             = trim( (string) $args['extra_modal_classes'] );

	$modal_class_list = array( 'cp-nsw', 'cp-cal-quick-modal', 'cp-shell-staff-overlay' );
	if ( $is_ph ) {
		$modal_class_list[] = 'cp-cal-quick-modal--photo';
	}
	if ( '' !== $extra ) {
		foreach ( preg_split( '/\s+/', $extra, -1, PREG_SPLIT_NO_EMPTY ) as $tok ) {
			$modal_class_list[] = sanitize_html_class( $tok );
		}
	}
	$step_count = $is_ph ? 4 : 2;
	?>
		<div class="<?php echo esc_attr( implode( ' ', $modal_class_list ) ); ?>" id="cp-cal-quick-modal" style="display:none;" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="cp-cal-quick-title" data-cp-quick-steps="<?php echo esc_attr( (string) $step_count ); ?>" data-cp-qs-i18n="<?php echo esc_attr( (string) wp_json_encode( mankai_cal_quick_modal_strings() ) ); ?>"<?php echo mankai_portal_unsaved_guard_panel_attrs( '[data-cp-qs-dismiss], #cp-cal-quick-cancel', '', array( 'ignore' => '#cp-cal-quick-person-filter' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_unsaved_guard_attrs(). ?>>
			<div class="cp-nsw__scrim" id="cp-cal-quick-overlay" data-cp-qs-dismiss></div>
			<div class="cp-nsw__dialog cp-shell-popup">
				<div class="cp-nsw__header cp-shell-popup__header">
					<h3 class="cp-shell-popup__title cp-nsw__title" id="cp-cal-quick-title"><?php echo esc_html__( 'New session', 'mankai-crm' ); ?></h3>
					<button type="button" class="crm-btn crm-btn--icon cp-nsw__close" data-cp-qs-dismiss aria-label="<?php echo esc_attr__( 'Close', 'mankai-crm' ); ?>"><?php mankai_cal_quick_modal_echo_icon( 'close' ); ?></button>
				</div>
				<?php mankai_cal_quick_modal_stepper( $is_ph ); ?>
				<div class="cp-nsw__body cp-shell-popup__body" id="cp-cal-quick-body">
					<input type="hidden" id="cp-cal-quick-kind" value="session" />
					<input type="hidden" id="cp-cal-quick-pick-user" value="" autocomplete="off" />
					<input type="hidden" id="cp-cal-quick-pick-lead" value="" autocomplete="off" />
					<?php mankai_cal_quick_modal_step_client( $is_ph ); ?>
					<?php if ( $is_ph ) : ?>
						<?php mankai_cal_quick_modal_step_type(); ?>
						<?php mankai_cal_quick_modal_step_details(); ?>
						<?php mankai_cal_quick_modal_step_schedule( 4 ); ?>
					<?php else : ?>
						<?php mankai_cal_quick_modal_step_appointment( $appointment_types ); ?>
					<?php endif; ?>
				</div>
				<?php mankai_cal_render_quick_add_modal_footer( $is_ph ); ?>
			</div>
		</div>
	<?php
}

/**
 * The step list: a number, a check once passed, and a name for every step. A passed step is a
 * button that goes back to it (the page script toggles is-active / is-complete on [data-cp-qs-step]).
 *
 * @param bool $is_ph Photographer (sessions) mode.
 * @return void
 */
function mankai_cal_quick_modal_stepper( $is_ph ) {
	$names = mankai_cal_quick_modal_step_names( $is_ph );
	?>
				<ol class="cp-nsw__stepper" id="cp-cal-quick-stepper" aria-label="<?php echo esc_attr__( 'Steps', 'mankai-crm' ); ?>">
					<?php foreach ( $names as $i => $name ) : ?>
						<li class="cp-nsw__step<?php echo 0 === $i ? ' is-active' : ''; ?>" data-cp-qs-step="<?php echo esc_attr( (string) ( $i + 1 ) ); ?>">
							<button type="button" class="cp-nsw__step-btn" disabled<?php echo 0 === $i ? ' aria-current="step"' : ''; ?>>
								<span class="cp-nsw__marker" aria-hidden="true">
									<span class="cp-nsw__num"><?php echo esc_html( (string) ( $i + 1 ) ); ?></span>
									<?php mankai_cal_quick_modal_echo_icon( 'check' ); ?>
								</span>
								<span class="cp-nsw__step-label"><?php echo esc_html( $name ); ?></span>
							</button>
						</li>
					<?php endforeach; ?>
				</ol>
	<?php
}

/**
 * A step's heading and one line of guidance.
 *
 * @param string $title Heading.
 * @param string $lede  One line under it.
 * @return void
 */
function mankai_cal_quick_modal_heading( $title, $lede ) {
	?>
						<div class="cp-nsw__head">
							<h4 class="cp-nsw__heading"><?php echo esc_html( $title ); ?></h4>
							<p class="cp-nsw__lede"><?php echo esc_html( $lede ); ?></p>
						</div>
	<?php
}

/**
 * Step 1: who it is for. An existing client or lead is searched; a new one is typed.
 *
 * @param bool $is_ph Photographer (sessions) mode.
 * @return void
 */
function mankai_cal_quick_modal_step_client( $is_ph ) {
	?>
					<div class="cp-nsw__pane cp-cal-quick-step" id="cp-cal-quick-step-1">
						<?php mankai_cal_quick_modal_heading( $is_ph ? __( 'Who is this session for?', 'mankai-crm' ) : __( 'Who is this appointment for?', 'mankai-crm' ), __( 'Choose someone you already work with, or add a new client.', 'mankai-crm' ) ); ?>
						<div class="cp-cal-quick-contact-switch cp-nsw__switch" role="tablist" aria-label="<?php echo esc_attr__( 'Contact', 'mankai-crm' ); ?>">
							<span class="cp-cal-quick-contact-switch__thumb" aria-hidden="true"></span>
							<button type="button" class="cp-cal-quick-contact-switch__btn is-active" role="tab" id="cp-cal-quick-contact-tab-search" aria-selected="true" aria-controls="cp-cal-quick-contact-search" data-cp-contact-mode="search" tabindex="0"><?php echo esc_html__( 'Existing client', 'mankai-crm' ); ?></button>
							<button type="button" class="cp-cal-quick-contact-switch__btn" role="tab" id="cp-cal-quick-contact-tab-new" aria-selected="false" aria-controls="cp-cal-quick-contact-new" data-cp-contact-mode="new" tabindex="-1"><?php echo esc_html__( 'New client', 'mankai-crm' ); ?></button>
						</div>
						<div class="cp-cal-quick-contact cp-nsw__contact" id="cp-cal-quick-contact">
							<div class="cp-cal-quick-contact-pane cp-nsw__contact-pane" id="cp-cal-quick-contact-search" role="tabpanel" aria-labelledby="cp-cal-quick-contact-tab-search" data-cp-contact-pane="search">
								<?php
								// The shared client picker; the people arrive from the page script (MankaiCalQuickContact.setPeople()).
								echo mankai_admin_portal_client_picker_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the picker returns escaped markup.
									array(
										'id'         => 'cp-cal-quick-person-filter',
										'autofocus'  => true,
										'label'      => __( 'Client or lead', 'mankai-crm' ),
										'list_label' => __( 'Suggestions', 'mankai-crm' ),
										'strings'    => array(
											'empty'   => __( 'No clients or leads yet. Switch to New client to add one.', 'mankai-crm' ),
											'noMatch' => __( 'No matches. Try a different spelling, or switch to New client.', 'mankai-crm' ),
										),
									)
								);
								?>
								<p class="cp-nsw__error" role="alert" data-cp-qs-err="person" hidden></p>
							</div>
							<div class="cp-cal-quick-contact-pane cp-nsw__contact-pane" id="cp-cal-quick-contact-new" role="tabpanel" aria-labelledby="cp-cal-quick-contact-tab-new" data-cp-contact-pane="new" hidden>
								<div class="cp-nsw__fields" id="cp-cal-quick-new-contact">
									<div class="cp-nsw__row-2" id="cp-cal-quick-names">
										<div class="crm-field">
											<label class="crm-field__label" for="cp-cal-quick-first"><?php echo esc_html__( 'First name', 'mankai-crm' ); ?></label>
											<input type="text" id="cp-cal-quick-first" class="crm-field__input" autocomplete="given-name" placeholder="<?php echo esc_attr__( 'e.g. Amara', 'mankai-crm' ); ?>" />
										</div>
										<div class="crm-field">
											<label class="crm-field__label" for="cp-cal-quick-last"><?php echo esc_html__( 'Last name', 'mankai-crm' ); ?></label>
											<input type="text" id="cp-cal-quick-last" class="crm-field__input" autocomplete="family-name" placeholder="<?php echo esc_attr__( 'e.g. Diallo', 'mankai-crm' ); ?>" />
										</div>
									</div>
									<div class="crm-field" id="cp-cal-quick-email-row">
										<label class="crm-field__label" for="cp-cal-quick-email"><?php echo esc_html__( 'Email', 'mankai-crm' ); ?> <span class="cp-nsw__req" aria-hidden="true">*</span></label>
										<input type="email" id="cp-cal-quick-email" class="crm-field__input" placeholder="<?php echo esc_attr__( 'name@example.com', 'mankai-crm' ); ?>" autocomplete="email" aria-describedby="cp-cal-quick-email-err" />
										<p class="cp-nsw__error" id="cp-cal-quick-email-err" role="alert" data-cp-qs-err="email" hidden></p>
									</div>
								</div>
							</div>
						</div>
					</div>
	<?php
}

/**
 * Step 2 (sessions): the session type, a list of options built by the page script into the radio group.
 *
 * @return void
 */
function mankai_cal_quick_modal_step_type() {
	?>
					<div class="cp-nsw__pane cp-cal-quick-step cp-cal-quick-step--hidden" id="cp-cal-quick-step-2">
						<?php mankai_cal_quick_modal_heading( __( 'What kind of session is it?', 'mankai-crm' ), __( 'The type sets the length and which times can be booked.', 'mankai-crm' ) ); ?>
						<div class="cp-nsw__types" id="cp-cal-quick-type-row">
							<?php // Above the list: a long list would push it out of sight. ?>
							<p class="cp-nsw__error" role="alert" data-cp-qs-err="type" hidden></p>
							<span class="cp-nsw__sr" id="cp-cal-quick-type-legend"><?php echo esc_html__( 'Session type', 'mankai-crm' ); ?></span>
							<div class="cp-cal-quick-type-list" id="cp-cal-quick-type-list" role="radiogroup" aria-labelledby="cp-cal-quick-type-legend"></div>
							<p class="cp-cal-quick-type-empty" id="cp-cal-quick-type-none" hidden><?php echo esc_html__( 'No session types yet.', 'mankai-crm' ); ?></p>
							<input type="hidden" id="cp-cal-quick-type" value="" />
						</div>
					</div>
	<?php
}

/**
 * The hours + minutes box. The page script reads its [data-step] buttons and the three ids.
 *
 * @return void
 */
function mankai_cal_quick_modal_duration_field() {
	$cols = array(
		array(
			'hours',
			'cp-cal-quick-duration-hours',
			'24',
			'1',
			_x( 'Hours', 'number of hours in a stepper', 'mankai-crm' ),
			__( 'Increase hours', 'mankai-crm' ),
			__( 'Decrease hours', 'mankai-crm' ),
		),
		array(
			'mins',
			'cp-cal-quick-duration-mins',
			'59',
			'00',
			__( 'Minutes', 'mankai-crm' ),
			__( 'Increase minutes', 'mankai-crm' ),
			__( 'Decrease minutes', 'mankai-crm' ),
		),
	);
	?>
						<div class="crm-field" id="cp-cal-quick-duration-row">
							<label class="crm-field__label" id="cp-cal-quick-duration-label" for="cp-cal-quick-duration-hours"><?php echo esc_html__( 'Duration', 'mankai-crm' ); ?></label>
							<div class="crm-field__money cp-nsw-dur" data-cp-cal-quick-duration role="group" aria-labelledby="cp-cal-quick-duration-label">
								<?php foreach ( $cols as $i => $col ) : ?>
									<?php if ( $i > 0 ) : ?>
										<span class="cp-nsw-dur__split" aria-hidden="true"></span>
									<?php endif; ?>
									<input id="<?php echo esc_attr( $col[1] ); ?>" class="crm-field__input" type="number" min="0" max="<?php echo esc_attr( $col[2] ); ?>" step="1" inputmode="numeric" autocomplete="off" value="<?php echo esc_attr( $col[3] ); ?>" placeholder="0" aria-label="<?php echo esc_attr( $col[4] ); ?>" />
									<span class="cp-nsw-dur__unit"><?php echo esc_html( $col[4] ); ?></span>
									<span class="cp-nsw-dur__steps">
										<button type="button" class="cp-nsw-dur__step" data-step="<?php echo esc_attr( $col[0] ); ?>" data-dir="1" aria-label="<?php echo esc_attr( $col[5] ); ?>"><?php mankai_cal_quick_modal_echo_icon( 'chev-up' ); ?></button>
										<button type="button" class="cp-nsw-dur__step" data-step="<?php echo esc_attr( $col[0] ); ?>" data-dir="-1" aria-label="<?php echo esc_attr( $col[6] ); ?>"><?php mankai_cal_quick_modal_echo_icon( 'chev-down' ); ?></button>
									</span>
								<?php endforeach; ?>
								<input type="hidden" id="cp-cal-quick-duration" value="60" autocomplete="off" />
							</div>
						</div>
	<?php
}

/**
 * Step 3 (sessions): the title, the place and the length.
 *
 * @return void
 */
function mankai_cal_quick_modal_step_details() {
	?>
					<div class="cp-nsw__pane cp-cal-quick-step cp-cal-quick-step--hidden" id="cp-cal-quick-step-3">
						<?php mankai_cal_quick_modal_heading( __( 'Name it and set the length', 'mankai-crm' ), __( 'The title is filled in for you. Change anything you like.', 'mankai-crm' ) ); ?>
						<div class="cp-nsw__fields" id="cp-cal-quick-session-fields">
							<div class="crm-field" id="cp-cal-quick-session-title-row">
								<label class="crm-field__label" for="cp-cal-quick-session-title"><?php echo esc_html__( 'Session title', 'mankai-crm' ); ?></label>
								<input type="text" id="cp-cal-quick-session-title" class="crm-field__input" autocomplete="off" placeholder="<?php echo esc_attr__( 'Auto-filled from type and client', 'mankai-crm' ); ?>" />
							</div>
							<div class="crm-field" id="cp-cal-quick-session-location-row">
								<label class="crm-field__label" for="cp-cal-quick-session-location"><?php echo esc_html__( 'Location', 'mankai-crm' ); ?> <span class="cp-nsw__opt"><?php echo esc_html__( 'optional', 'mankai-crm' ); ?></span></label>
								<input type="text" id="cp-cal-quick-session-location" class="crm-field__input" autocomplete="off" placeholder="<?php echo esc_attr__( 'Studio or address', 'mankai-crm' ); ?>" />
							</div>
							<?php mankai_cal_quick_modal_duration_field(); ?>
						</div>
					</div>
	<?php
}

/**
 * The day and time step: the page script mounts the scheduler into the mount element.
 *
 * @param int $step Which step this is (4 in the sessions flow, 2 in the appointment flow).
 * @return void
 */
function mankai_cal_quick_modal_step_schedule( $step ) {
	?>
					<div class="cp-nsw__pane cp-cal-quick-step cp-cal-quick-step--hidden" id="cp-cal-quick-step-<?php echo esc_attr( (string) $step ); ?>">
						<?php mankai_cal_quick_modal_heading( __( 'Pick a day and time', 'mankai-crm' ), __( 'Only times that are free for this type and length are shown.', 'mankai-crm' ) ); ?>
						<input type="hidden" id="cp-cal-quick-date" value="" autocomplete="off" />
						<input type="hidden" id="cp-cal-quick-time" value="" autocomplete="off" />
						<div class="cp-cal-quick-schedule-mount" id="cp-cal-quick-schedule-mount"></div>
						<p class="cp-nsw__error cp-nsw__error--banner" role="alert" data-cp-qs-err="create" hidden></p>
					</div>
	<?php
}

/**
 * Step 2 of the appointment flow: subject or appointment type, length, then the day and time.
 *
 * @param array<int, array<string, mixed>> $appointment_types Configured appointment types.
 * @return void
 */
function mankai_cal_quick_modal_step_appointment( $appointment_types ) {
	?>
					<div class="cp-nsw__pane cp-cal-quick-step cp-cal-quick-step--hidden" id="cp-cal-quick-step-2">
						<div class="cp-nsw__fields">
							<div class="crm-field" id="cp-cal-quick-subject-row" style="display:none;">
								<label class="crm-field__label" for="cp-cal-quick-subject"><?php echo esc_html__( 'Subject', 'mankai-crm' ); ?></label>
								<input type="text" id="cp-cal-quick-subject" class="crm-field__input" placeholder="<?php echo esc_attr__( 'Becomes the appointment title', 'mankai-crm' ); ?>" autocomplete="off" />
							</div>
							<div class="crm-field" id="cp-cal-quick-appt-type-row">
								<label class="crm-field__label" for="cp-cal-quick-appt-type"><?php echo esc_html__( 'Appointment type', 'mankai-crm' ); ?></label>
								<select id="cp-cal-quick-appt-type" class="crm-field__select">
									<option value=""><?php echo esc_html__( '- Select a type -', 'mankai-crm' ); ?></option>
									<?php foreach ( $appointment_types as $at ) : ?>
										<?php
										$tid = isset( $at['id'] ) ? sanitize_key( (string) $at['id'] ) : '';
										if ( '' === $tid ) {
											continue;
										}
										$alab = isset( $at['label'] ) ? (string) $at['label'] : $tid;
										?>
										<option value="<?php echo esc_attr( $tid ); ?>"><?php echo esc_html( $alab ); ?></option>
									<?php endforeach; ?>
								</select>
								<?php if ( empty( $appointment_types ) && function_exists( 'mankai_portal_get_admin_appointment_types_url' ) ) : ?>
									<p class="cp-nsw__hint">
										<?php
										echo esc_html__( 'No appointment types yet.', 'mankai-crm' );
										echo ' ';
										echo '<a href="' . esc_url( mankai_portal_get_admin_appointment_types_url() ) . '">' . esc_html__( 'Add appointment types', 'mankai-crm' ) . '</a>';
										?>
									</p>
								<?php endif; ?>
							</div>
							<div class="cp-cal-quick-appt-preview" id="cp-cal-quick-appt-preview" hidden></div>
							<div class="crm-field" id="cp-cal-quick-type-row" style="display:none;">
								<label class="crm-field__label" for="cp-cal-quick-type"><?php echo esc_html__( 'Session type', 'mankai-crm' ); ?></label>
								<select id="cp-cal-quick-type" class="crm-field__select" title="<?php echo esc_attr__( 'Session type', 'mankai-crm' ); ?>" aria-label="<?php echo esc_attr__( 'Session type', 'mankai-crm' ); ?>"><option value=""><?php echo esc_html__( 'Select session type…', 'mankai-crm' ); ?></option></select>
							</div>
							<div class="crm-field" id="cp-cal-quick-duration-row" style="display:none;">
								<label class="crm-field__label" for="cp-cal-quick-duration"><?php echo esc_html__( 'Duration (minutes)', 'mankai-crm' ); ?></label>
								<input type="number" id="cp-cal-quick-duration" class="crm-field__input" min="15" max="1440" step="5" value="60" inputmode="numeric" autocomplete="off" placeholder="<?php echo esc_attr__( 'e.g. 60', 'mankai-crm' ); ?>" />
							</div>
						</div>
						<input type="hidden" id="cp-cal-quick-date" value="" autocomplete="off" />
						<input type="hidden" id="cp-cal-quick-time" value="" autocomplete="off" />
						<div class="cp-cal-quick-schedule-mount" id="cp-cal-quick-schedule-mount"></div>
						<p class="cp-nsw__error cp-nsw__error--banner" role="alert" data-cp-qs-err="create" hidden></p>
					</div>
	<?php
}

/**
 * Quick-add modal footer: the booking-confirmation choice on the left, Cancel / Back / the forward
 * action on the right.
 *
 * @param bool $is_ph Photographer (sessions) mode.
 * @return void
 */
function mankai_cal_render_quick_add_modal_footer( $is_ph ) {
	?>
				<div class="cp-nsw__footer cp-shell-popup__footer" id="cp-cal-quick-footer">
					<div class="cp-nsw__extras">
						<?php
						if ( $is_ph ) {
							do_action( 'mankai_portal_cal_quick_modal_footer_extras' );
						}
						?>
					</div>
					<div class="cp-nsw__actions">
						<button type="button" class="crm-btn crm-btn--secondary" id="cp-cal-quick-cancel"><?php echo esc_html__( 'Cancel', 'mankai-crm' ); ?></button>
						<button type="button" class="crm-btn crm-btn--secondary" id="cp-cal-quick-back" style="display:none;"><?php echo esc_html__( 'Back', 'mankai-crm' ); ?></button>
						<button type="button" class="crm-btn crm-btn--primary" id="cp-cal-quick-next"><?php echo esc_html__( 'Next', 'mankai-crm' ); ?><?php mankai_cal_quick_modal_echo_icon( 'chev-right' ); ?></button>
						<button type="button" class="crm-btn crm-btn--success cp-nsw__save" id="cp-cal-quick-save" style="display:none;"><span class="cp-nsw__save-icon"><?php mankai_cal_quick_modal_echo_icon( 'check' ); ?></span><span class="cp-nsw__save-label" data-busy-label="<?php echo esc_attr__( 'Creating…', 'mankai-crm' ); ?>"><?php echo esc_html__( 'Create session', 'mankai-crm' ); ?></span></button>
					</div>
				</div>
	<?php
}
