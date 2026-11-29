<?php
/**
 * Calendar page (route calendar): the script's data (nonce and URLs, the quick-add people and appointment
 * types, labels and interface strings) and the registration of its scripts. The browser-drawn page hosts the
 * script (assets/js/cp-cal-page.js) with that data.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers what the calendar script needs before it, as footer scripts, and answers their handles: the quick
 * scheduler, contact switcher and wizard, the month grid (renderMonth() calls MankaiCalMonthGrid), the Day view's
 * timeline (MankaiCalDayGrid), the event pane's cards (MankaiCalDetailPane), Delete block and its Undo, and the host that
 * starts and stops the calendar (assets/js/cp-cal-page-host.js).
 *
 * @return string[] Handles.
 */
function mankai_cal_register_page_scripts() {
	$deps  = function_exists( 'mankai_cal_register_quick_scripts' ) ? mankai_cal_register_quick_scripts() : array();
	$files = array(
		'mankai-cal-week-clock'     => 'assets/js/cp-cal-week-clock.js',
		'mankai-cal-month-grid'     => 'assets/js/cp-cal-month-grid.js',
		'mankai-cal-day-grid'       => 'assets/js/cp-cal-day-grid.js',
		'mankai-cal-detail-pane'    => 'assets/js/cp-cal-detail-pane.js',
		'mankai-cal-blocked-delete' => 'assets/js/cp-cal-blocked-delete.js',
		'mankai-cal-page-host'      => 'assets/js/cp-cal-page-host.js',
	);
	foreach ( $files as $handle => $rel ) {
		wp_register_script( $handle, trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), (string) filemtime( trailingslashit( MANKAI_PORTAL_DIR ) . $rel ), true );
		$deps[] = $handle;
	}
	return $deps;
}

/**
 * Loads the calendar's scripts on a browser-drawn page, without their data: the calendar screen starts the calendar
 * with the data the `calendar` resource answers (src/app/screens/calendar.php), and binds the command bar with the
 * command bar's script, given its data as on the PHP page.
 *
 * @return void
 */
function mankai_cal_enqueue_app_scripts() {
	wp_register_script( 'mankai-cal-page', trailingslashit( MANKAI_PORTAL_URL ) . 'assets/js/cp-cal-page.js', mankai_cal_register_page_scripts(), (string) filemtime( trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/js/cp-cal-page.js' ), true );
	wp_enqueue_script( 'mankai-cal-page' );
	if ( function_exists( 'mankai_admin_portal_enqueue_command_bar_script' ) ) {
		mankai_admin_portal_enqueue_command_bar_script();
	}
}

/**
 * Everything the calendar script reads as CFG (window.mankaiCalPage).
 *
 * @param array $ctx The page's values: nonce, ajax_url, is_ph, sessions_on, cal_sess_edit_tpl,
 *                   cal_sess_view_tpl, cal_lead_edit_tpl, gh_illust_url, gh_blue_url, cal_settings_url,
 *                   quick_person_candidates, appointment_types, view.
 * @return array<string, mixed>
 */
function mankai_cal_page_script_data( array $ctx ) {
	return array_merge(
		mankai_cal_page_script_config( $ctx ),
		mankai_cal_page_script_strings_1(),
		mankai_cal_page_script_strings_2(),
		mankai_cal_page_script_strings_3(),
		array( 'VIEW' => (string) ( $ctx['view'] ?? 'month' ) ),
	);
}

/**
 * Settings, URLs, people and types, and the grouped labels (sheet, conflict, month and day names).
 *
 * @param array $ctx The page's values (see mankai_cal_page_script_data()).
 * @return array<string, mixed>
 */
function mankai_cal_page_script_config( array $ctx ) {
	$nonce                   = $ctx['nonce'];
	$ajax_url                = $ctx['ajax_url'];
	$is_ph                   = $ctx['is_ph'];
	$sessions_on             = $ctx['sessions_on'];
	$cal_sess_edit_tpl       = $ctx['cal_sess_edit_tpl'];
	$cal_sess_view_tpl       = $ctx['cal_sess_view_tpl'];
	$cal_lead_edit_tpl       = $ctx['cal_lead_edit_tpl'];
	$gh_illust_url           = $ctx['gh_illust_url'];
	$gh_blue_url             = $ctx['gh_blue_url'];
	$cal_settings_url        = $ctx['cal_settings_url'];
	$quick_person_candidates = $ctx['quick_person_candidates'];
	$appointment_types       = $ctx['appointment_types'];

	return array(
		'MONTHS'                => array( __( 'January', 'mankai-crm' ), __( 'February', 'mankai-crm' ), __( 'March', 'mankai-crm' ), __( 'April', 'mankai-crm' ), __( 'May', 'mankai-crm' ), __( 'June', 'mankai-crm' ), __( 'July', 'mankai-crm' ), __( 'August', 'mankai-crm' ), __( 'September', 'mankai-crm' ), __( 'October', 'mankai-crm' ), __( 'November', 'mankai-crm' ), __( 'December', 'mankai-crm' ) ),
		'MONTHS_SHORT'          => array( __( 'Jan', 'mankai-crm' ), __( 'Feb', 'mankai-crm' ), __( 'Mar', 'mankai-crm' ), __( 'Apr', 'mankai-crm' ), __( 'May', 'mankai-crm' ), __( 'Jun', 'mankai-crm' ), __( 'Jul', 'mankai-crm' ), __( 'Aug', 'mankai-crm' ), __( 'Sep', 'mankai-crm' ), __( 'Oct', 'mankai-crm' ), __( 'Nov', 'mankai-crm' ), __( 'Dec', 'mankai-crm' ) ),
		'DAYS'                  => array( __( 'Sun', 'mankai-crm' ), __( 'Mon', 'mankai-crm' ), __( 'Tue', 'mankai-crm' ), __( 'Wed', 'mankai-crm' ), __( 'Thu', 'mankai-crm' ), __( 'Fri', 'mankai-crm' ), __( 'Sat', 'mankai-crm' ) ),
		'DAYS_TINY'             => array( __( 'Su', 'mankai-crm' ), __( 'Mo', 'mankai-crm' ), __( 'Tu', 'mankai-crm' ), __( 'We', 'mankai-crm' ), __( 'Th', 'mankai-crm' ), __( 'Fr', 'mankai-crm' ), __( 'Sa', 'mankai-crm' ) ),
		'SHEET_LABELS'          => array(
			'q' => __( 'Questionnaire', 'mankai-crm' ),
			'c' => __( 'Contract & signatures', 'mankai-crm' ),
			'r' => $is_ph ? __( 'Retainer', 'mankai-crm' ) : __( 'Appointment fee', 'mankai-crm' ),
			'b' => __( 'Balance & payments', 'mankai-crm' ),
		),
		'SHEET_LAYER_TITLES'    => array(
			'q' => __( 'Questionnaire responses', 'mankai-crm' ),
			'c' => __( 'Contract & signatures', 'mankai-crm' ),
			'r' => $is_ph ? __( 'Retainer status', 'mankai-crm' ) : __( 'Appointment fee', 'mankai-crm' ),
			'b' => __( 'Balance & payments', 'mankai-crm' ),
		),
		// The only two conflicts (mankai_cal_attach_scheduling_conflicts()): the weekly hours are not one.
		'CONFLICT_LABELS'       => array(
			'overlap' => __( 'Overlaps another booking', 'mankai-crm' ),
			'blocked' => __( 'Overlaps time you blocked off', 'mankai-crm' ),
		),
		'NONCE'                 => $nonce,
		'AJAX'                  => $ajax_url,
		'UNDO'                  => function_exists( 'mankai_undo_available' ) && mankai_undo_available(),
		'SESS_EDIT_TPL'         => (string) $cal_sess_edit_tpl,
		'SESS_VIEW_TPL'         => (string) $cal_sess_view_tpl,
		'LEAD_EDIT_TPL'         => (string) $cal_lead_edit_tpl,
		'CP_CAL_GH_ILLUST'      => (string) $gh_illust_url,
		'CP_CAL_GH_ILLUST_BLUE' => (string) $gh_blue_url,
		'CP_CAL_ILLUST_ERROR'   => function_exists( 'mankai_illust_url' ) ? mankai_illust_url( 'error-state' ) : '',
		'CP_CAL_ILLUST_EMPTY'   => function_exists( 'mankai_illust_url' ) ? mankai_illust_url( 'no-upcoming-sessions' ) : '',
		'CAL_SETTINGS_URL'      => $cal_settings_url,
		'QUICK_PERSONS'         => array_values( $quick_person_candidates ),
		'APPOINTMENT_TYPES'     => array_values( $appointment_types ),
		'STR_NOTES_TITLES'      => array(
			'session' => $is_ph ? __( 'Session notes', 'mankai-crm' ) : __( 'Appointment notes', 'mankai-crm' ),
			'lead'    => __( 'Appointment notes', 'mankai-crm' ),
		),
		'IS_PH'                 => (bool) ( $is_ph ),
		'SESSIONS_ON'           => (bool) ( $sessions_on ),
		'HAS_APPOINTMENT_TYPES' => (bool) ( ! $sessions_on && ! empty( $appointment_types ) ),
	);
}

/**
 * Interface strings, part 1 of 3.
 *
 * @return array<string, mixed>
 */
function mankai_cal_page_script_strings_1() {
	return array(
		'STR_AVAIL_START'              => _x( 'Start', 'start time of a day in the availability hours', 'mankai-crm' ),
		'STR_AVAIL_END'                => __( 'End', 'mankai-crm' ),
		'STR_PLACEHOLDER_DATE'         => __( 'yyyy-mm-dd', 'mankai-crm' ),
		'STR_PLACEHOLDER_TIME'         => __( 'hh:mm', 'mankai-crm' ),
		'STR_PLACEHOLDER_SESSION_TYPE' => __( 'Select session type…', 'mankai-crm' ),
		'STR_UNKNOWN_CLIENT'           => __( 'Client not linked', 'mankai-crm' ),
		'STR_LAYER_LOADING'            => __( 'Loading…', 'mankai-crm' ),
		'STR_LAYER_ERR'                => __( 'Could not load details.', 'mankai-crm' ),
		'SHEET_HEAD'                   => __( 'Paperwork & money', 'mankai-crm' ),
		'STR_CONFLICT'                 => __( 'Schedule conflict', 'mankai-crm' ),
		'STR_CONFLICT_HOW'             => __( 'To fix this:', 'mankai-crm' ),
		/* translators: %s: the label of the Open session button. */
		'STR_CONFLICT_STEP_1'          => __( 'Click %s at the bottom of this pane.', 'mankai-crm' ),
		'STR_CONFLICT_STEP_2'          => __( 'On the session page, click the date and time under Booking details to reschedule.', 'mankai-crm' ),
		'STR_CONFLICT_STEP_3'          => __( 'Pick a new date and time that clears the conflict, then save.', 'mankai-crm' ),
		/* translators: 1: the other booking's title, 2: its date and time. */
		'STR_CONFLICT_OVERLAP'         => __( 'This session overlaps %1$s (%2$s).', 'mankai-crm' ),
		/* translators: %s: the other booking's title. */
		'STR_CONFLICT_OVERLAP_NT'      => __( 'This session overlaps %s.', 'mankai-crm' ),
		/* translators: 1: the time block's name, e.g. "Lunch", 2: when it is, e.g. "11:00 AM to 12:00 PM". */
		'STR_CONFLICT_BLOCKED'         => __( 'This session overlaps time you blocked off: %1$s, %2$s.', 'mankai-crm' ),
		/* translators: %s: the time block's name, e.g. "Lunch". */
		'STR_CONFLICT_BLOCKED_NT'      => __( 'This session overlaps time you blocked off: %s.', 'mankai-crm' ),
		'STR_CONFLICT_ALL_DAY'         => __( 'all day', 'mankai-crm' ),
		'STR_CONFLICT_ANOTHER'         => __( 'another booking', 'mankai-crm' ),
		'STR_GH_LOADING'               => __( 'Loading golden hour…', 'mankai-crm' ),
		'STR_SUNRISE'                  => __( 'Sunrise', 'mankai-crm' ),
		'STR_SUNSET'                   => __( 'Sunset', 'mankai-crm' ),
		'STR_GOLDEN'                   => __( 'Golden hour', 'mankai-crm' ),
		'STR_BLUE'                     => __( 'Blue hour', 'mankai-crm' ),
		'STR_GH_OPEN_POPUP'            => __( 'Open golden hour details for this day', 'mankai-crm' ),
		'STR_GH_WITHIN'                => _x( 'Within', 'golden hour', 'mankai-crm' ),
		'STR_GH_PARTIAL'               => _x( 'Partial', 'golden hour', 'mankai-crm' ),
		'STR_GH_OUTSIDE'               => _x( 'Outside', 'golden hour', 'mankai-crm' ),
		'STR_GH_INLINE_UNAVAILABLE'    => __( 'Couldn’t load', 'mankai-crm' ),
		'STR_GH_OPEN_SETTINGS'         => __( 'Open golden hour settings', 'mankai-crm' ),
		'STR_GH_INTRO'                 => __( 'Best natural-light windows for outdoor sessions.', 'mankai-crm' ),
		'STR_GH_MORNING'               => _x( 'Morning', 'golden hour window', 'mankai-crm' ),
		'STR_GH_EVENING'               => _x( 'Evening', 'golden hour window', 'mankai-crm' ),
		'HTML_GH_API_NOTE'             => mankai_cal_golden_hour_note_html(),
		'STR_QUICK_TYPE_REQUIRED'      => __( 'Choose a session type to continue.', 'mankai-crm' ),
		'STR_MINUTES_SHORT'            => __( 'min', 'mankai-crm' ),
		'STR_TITLE_SEPARATOR'          => __( ' - ', 'mankai-crm' ),
		'STR_OPEN_CLIENT_PROFILE'      => __( 'Open client profile', 'mankai-crm' ),
		'STR_OPEN_LEAD'                => __( 'Open lead', 'mankai-crm' ),
		'STR_EDIT_APPOINTMENT'         => __( 'Edit appointment', 'mankai-crm' ),
		'STR_OPEN_SESSION'             => __( 'Open full session', 'mankai-crm' ),
		'STR_EDIT_ADD_NOTES'           => __( 'Edit note', 'mankai-crm' ),
		'STR_NOTES_SAVED'              => __( 'Notes saved.', 'mankai-crm' ),
		'STR_NOTES_EMPTY'              => __( 'Nothing yet.', 'mankai-crm' ),
		'STR_RESCHEDULE_SECTION'       => __( 'Change date or time', 'mankai-crm' ),
		'STR_RESCHEDULED'              => __( 'Appointment updated.', 'mankai-crm' ),
		'STR_CAL_LOAD_FAILED'          => __( 'Could not load the calendar. Refresh the page or check that you are logged in.', 'mankai-crm' ),
		/* translators: %s: the sentence saying the calendar could not load */
		'STR_CAL_LOAD_INVALID'         => sprintf( __( '%s (invalid JSON)', 'mankai-crm' ), __( 'Could not load the calendar. Refresh the page or check that you are logged in.', 'mankai-crm' ) ),
		'STR_CAL_NONCE_OR_EXPIRED'     => __( 'Your session expired or the security token is out of date. Reload the page.', 'mankai-crm' ),
		'mankaiQsStrSelectType'            => __( 'Select an appointment type to see times.', 'mankai-crm' ),
		'mankaiQsStrNoSlots'               => __( 'No times available for this date.', 'mankai-crm' ),
		'mankaiQsStrPickTime'              => __( 'Available times', 'mankai-crm' ),
		'mankaiQsStrPickSlot'              => __( 'Choose a time slot to continue.', 'mankai-crm' ),
		'mankaiQsStrLoadFailed'            => __( 'Could not load slots.', 'mankai-crm' ),
	);
}

/**
 * Interface strings, part 2 of 3.
 *
 * @return array<string, mixed>
 */
function mankai_cal_page_script_strings_2() {
	return array(
		'mankaiQsStrNetworkError'           => __( 'Network error.', 'mankai-crm' ),
		'mankaiQsStrPrevMonth'              => __( 'Previous month', 'mankai-crm' ),
		'mankaiQsStrNextMonth'              => __( 'Next month', 'mankai-crm' ),
		'STR_LIST_TITLE_SUFFIX'         => __( ' - List', 'mankai-crm' ),
		'STR_LIST_TITLE_SUFFIX_COMPACT' => __( ' · List', 'mankai-crm' ),
		/* translators: %d: how many more events the day has. */
		'STR_N_MORE'                    => __( '%d more', 'mankai-crm' ),
		'STR_AM'                        => __( 'AM', 'mankai-crm' ),
		'STR_PM'                        => __( 'PM', 'mankai-crm' ),
		'STR_BALANCE_DUE'               => __( 'Balance due', 'mankai-crm' ),
		'STR_TYPE_SESSION'              => __( 'Session', 'mankai-crm' ),
		'STR_TYPE_APPOINTMENT'          => __( 'Appointment', 'mankai-crm' ),
		'STR_TYPE_BLOCKED'              => __( 'Blocked', 'mankai-crm' ),
		'STR_NO_EVENTS'                 => __( 'No events this period.', 'mankai-crm' ),
		'STR_TOAST_ERROR'               => __( 'Error', 'mankai-crm' ),
		'STR_TOAST_REMOVED'             => __( 'Removed', 'mankai-crm' ),
		'STR_TOAST_DONE'                => __( 'Done', 'mankai-crm' ),
		'STR_NOTES_SAVE_FAILED'         => __( 'Failed to save notes.', 'mankai-crm' ),
		'STR_APPT_FOLLOWUP_HEAD'        => __( 'Meeting outcome', 'mankai-crm' ),
		'STR_APPT_FOLLOWUP_HINT'        => __( 'Optional. Summarize the meeting and link to notes or references.', 'mankai-crm' ),
		'STR_APPT_OUTCOME_LBL'          => __( 'Summary (plain text)', 'mankai-crm' ),
		'STR_APPT_OUTCOME_PH'           => __( 'e.g. agreed on scope, follow-up next week…', 'mankai-crm' ),
		'STR_APPT_REF_LBL'              => __( 'Reference link', 'mankai-crm' ),
		'STR_APPT_FOLLOWUP_SAVED'       => __( 'Saved.', 'mankai-crm' ),
		'STR_APPT_FOLLOWUP_FAILED'      => __( 'Could not save.', 'mankai-crm' ),
		'STR_BLOCKED_TITLE_FALLBACK'    => __( 'Blocked', 'mankai-crm' ),
		'STR_BLOCKED_TIME_LABEL'        => __( 'Blocked time', 'mankai-crm' ),
		'STR_LABEL_DATE'                => __( 'Date', 'mankai-crm' ),
		'STR_LABEL_TIME'                => __( 'Time', 'mankai-crm' ),
		'STR_LABEL_REASON'              => __( 'Reason', 'mankai-crm' ),
		'STR_LABEL_REPEATS'             => __( 'Repeats', 'mankai-crm' ),
		'STR_REPEATS_WEEKLY'            => __( 'Every week', 'mankai-crm' ),
		/* translators: %s: the last date. */
		'STR_REPEATS_WEEKLY_UNTIL'      => __( 'Every week until %s', 'mankai-crm' ),
		'STR_REPEATS_NEVER'             => __( 'Does not repeat', 'mankai-crm' ),
		'STR_LABEL_TITLE'               => __( 'Title', 'mankai-crm' ),
		'STR_BLOCK_ALL_DAY'             => __( 'All day', 'mankai-crm' ),
		'STR_BLOCK_NEED_START'          => __( 'Choose a start date to continue.', 'mankai-crm' ),
		'STR_BLOCK_PAST'                => __( 'Choose today or a future date.', 'mankai-crm' ),
		'STR_BLOCK_END_BEFORE'          => __( 'The end date cannot be before the start date.', 'mankai-crm' ),
		'STR_DELETE_BLOCK'              => __( 'Delete block', 'mankai-crm' ),
		'STR_DETAIL_DURATION'           => __( 'Duration', 'mankai-crm' ),
		'STR_SAVE'                      => __( 'Save', 'mankai-crm' ),
		'STR_EDIT'                      => __( 'Edit', 'mankai-crm' ),
		'STR_MINUTES_UNIT'              => __( 'minutes', 'mankai-crm' ),
		'STR_BLOCKED_ADDED'             => __( 'Blocked time added.', 'mankai-crm' ),
		'STR_BLOCKED_ADD_FAILED'        => __( 'Failed to add blocked time.', 'mankai-crm' ),
		'STR_BLOCKED_REMOVE_CONFIRM'    => __( 'Remove this blocked time?', 'mankai-crm' ),
		'STR_BLOCKED_REMOVED'           => __( 'Blocked time removed.', 'mankai-crm' ),
	);
}

/**
 * Interface strings, part 3 of 3.
 *
 * @return array<string, mixed>
 */
function mankai_cal_page_script_strings_3() {
	return array(
		'STR_BLOCKED_REMOVE_FAILED'        => __( 'Failed to remove blocked time.', 'mankai-crm' ),
		'STR_RESCHEDULE_FAILED'            => __( 'Failed to reschedule.', 'mankai-crm' ),
		'STR_RESCHEDULE_SELECT_DATE'       => __( 'Please select a date.', 'mankai-crm' ),
		'STR_DIALOG_CANCEL'                => __( 'Cancel', 'mankai-crm' ),
		'STR_REMOVE'                       => __( 'Remove', 'mankai-crm' ),
		'STR_BILLABLE'                     => __( 'Billable', 'mankai-crm' ),
		'STR_NO_CHARGE'                    => __( 'No charge', 'mankai-crm' ),
		'STR_BUFFER_BEFORE_AFTER'          => __( 'Buffer (before / after)', 'mankai-crm' ),
		'STR_BILLING'                      => __( 'Billing', 'mankai-crm' ),
		'STR_QUICK_NEW_APPOINTMENT'        => __( 'New appointment', 'mankai-crm' ),
		'STR_QUICK_NEW_SESSION'            => __( 'New session', 'mankai-crm' ),
		'STR_PREP_BUFFER'                  => __( 'Prep buffer', 'mankai-crm' ),
		'STR_CALENDAR_IS_STILL_LOADING'    => __( 'Calendar is still loading…', 'mankai-crm' ),
		'STR_ENTER_A_VALID_EMAIL_ADDRESS'  => __( 'Enter a valid email address.', 'mankai-crm' ),
		'STR_SELECT_A_CLIENT_OR_LEAD_FROM' => __( 'Select a client or lead from the list.', 'mankai-crm' ),
		'STR_CHOOSE_A_TIME_SLOT'           => __( 'Choose a time slot.', 'mankai-crm' ),
		'STR_SELECT_AN_APPOINTMENT_TYPE'   => __( 'Select an appointment type.', 'mankai-crm' ),
		'STR_COULD_NOT_CREATE'             => __( 'Could not create.', 'mankai-crm' ),
		// Month grid (assets/js/cp-cal-month-grid.js).
		'STR_DAY_CLOSED'                   => _x( 'Closed', 'calendar: a day with no bookable hours', 'mankai-crm' ),
		/* translators: %s: short date, e.g. "Oct 5". */
		'STR_ADD_ON_DAY'                   => __( 'Add something on %s', 'mankai-crm' ),
		/* translators: %s: short date, e.g. "Oct 5". */
		'STR_OPEN_DAY'                     => __( 'Open %s in the Day view', 'mankai-crm' ),
	);
}
