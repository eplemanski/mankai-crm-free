<?php
/**
 * Every word the Today's Tasks deck script shows, in the viewer's language.
 *
 * The deck's scripts (assets/js/todays-tasks-deck*.js) have no strings of their own: they ask for a key and the
 * page hands them this array as window.mankaiTasksDeckText. `%d` and `%s` (or `%1$d`, `%2$s` when a
 * string takes two) are filled in by the script. The items' own text (titles, buttons, the words of a confirm)
 * is made by the server and arrives with the items.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The deck itself: progress, buttons, the all clear and empty screens, and errors.
 *
 * @return array<string,string>
 */
function mankai_minibrain_text_deck() {
	return array(
		'openOne'       => __( '1 waiting', 'mankai-crm' ),
		/* translators: %d: how many things are waiting in Today's Tasks */
		'openMany'      => __( '%d waiting', 'mankai-crm' ),
		/* translators: %d: how many tasks were finished today */
		'progress'      => __( '%d done today', 'mankai-crm' ),
		/* translators: %d: how many tasks were finished today (the phone's shorter count) */
		'progressShort' => __( '%d done', 'mankai-crm' ),
		/* translators: %d: how many tasks in a row were done */
		'streak'        => __( '%d in a row', 'mankai-crm' ),
		'halfway'       => __( 'Halfway there.', 'mankai-crm' ),
		/* translators: 1: position of the task, 2: tasks in today's batch, 3: the task's title */
		'cardLabel'     => __( 'Task %1$d of %2$d: %3$s', 'mankai-crm' ),
		'stageLabel'    => __( 'Tasks', 'mankai-crm' ),
		'progressLbl'   => __( 'Progress', 'mankai-crm' ),
		'later'         => __( 'Later', 'mankai-crm' ),
		'doNow'         => __( 'Do it now', 'mankai-crm' ),
		'open'          => __( 'Open', 'mankai-crm' ),
		'back'          => __( 'Back', 'mankai-crm' ),
		'close'         => __( 'Close', 'mankai-crm' ),
		'undo'          => __( 'Undo', 'mankai-crm' ),
		'keyEsc'        => __( 'Esc', 'mankai-crm' ),
		'keyDrag'       => __( 'or drag the card', 'mankai-crm' ),
		'keySwipe'      => __( 'Swipe right to do it now, left for later', 'mankai-crm' ),
		'loading'       => __( 'Loading your tasks…', 'mankai-crm' ),
		'emptyTitle'    => __( 'Nothing waiting', 'mankai-crm' ),
		'emptyRest'     => __( 'Nice. The rest can wait.', 'mankai-crm' ),
		'emptyClear'    => __( 'You’re clear. Go enjoy the light.', 'mankai-crm' ),
		'allClear'      => __( 'All clear', 'mankai-crm' ),
		/* translators: %d: how many tasks were finished today */
		'clearSub'      => __( 'You finished %d today.', 'mankai-crm' ),
		'laterRow'      => __( 'Put off for later', 'mankai-crm' ),
		/* translators: %d: how many tasks are still waiting */
		'moreWaiting'   => __( '%d more are waiting for another day.', 'mankai-crm' ),
		'nothingMore'   => __( 'Nothing else is waiting.', 'mankai-crm' ),
		'keepGoing'     => __( 'Keep going', 'mankai-crm' ),
		'otherChanges'  => __( 'Other changes', 'mankai-crm' ),
		/* translators: %s: why the tasks could not be loaded */
		'scanFailed'    => __( 'Could not load your tasks: %s', 'mankai-crm' ),
		/* translators: %s: the HTTP status code */
		'requestFailed' => __( 'Request failed (HTTP %s)', 'mankai-crm' ),
		'unknownError'  => __( 'unknown error', 'mankai-crm' ),
		'tryAgain'      => __( 'please try again.', 'mankai-crm' ),
		'retry'         => __( 'Try again', 'mankai-crm' ),
	);
}

/**
 * The Later picker, its date grid and the toasts that follow it.
 *
 * @return array<string,string>
 */
function mankai_minibrain_text_later() {
	return array(
		'laterSub'      => __( 'When should this come back?', 'mankai-crm' ),
		'laterTomorrow' => __( 'Tomorrow', 'mankai-crm' ),
		'laterNextWeek' => __( 'Next week', 'mankai-crm' ),
		'laterPick'     => __( 'Pick a date', 'mankai-crm' ),
		'laterPickSub'  => __( 'Choose any day up to a year from now', 'mankai-crm' ),
		'laterRemove'   => __( 'Remove from my list', 'mankai-crm' ),
		'pickSub'       => __( 'It comes back that morning.', 'mankai-crm' ),
		'prevMonth'     => __( 'Previous month', 'mankai-crm' ),
		'nextMonth'     => __( 'Next month', 'mankai-crm' ),
		'chooseDay'     => __( 'Choose a day', 'mankai-crm' ),
		/* translators: %s: the day the task comes back, e.g. Fri, Nov 6 */
		'laterOn'       => __( 'Later on %s', 'mankai-crm' ),
		'toastTomorrow' => __( 'Later: tomorrow.', 'mankai-crm' ),
		'toastNextWeek' => __( 'Later: next Monday.', 'mankai-crm' ),
		/* translators: %s: the day the task comes back, e.g. Fri, Nov 6 */
		'toastDate'     => __( 'Later: %s.', 'mankai-crm' ),
		'toastRemoved'  => __( 'Removed from your list.', 'mankai-crm' ),
		/* translators: %s: why the change was not saved */
		'saveFailed'    => __( 'That was not saved: %s', 'mankai-crm' ),
		/* translators: %s: why the change could not be taken back */
		'undoFailed'    => __( 'Could not undo that: %s', 'mankai-crm' ),
	);
}

/**
 * The "Do it now" overlays: reply, confirm, times, and what they say while working.
 *
 * @return array<string,string>
 */
function mankai_minibrain_text_flows() {
	return array(
		'working'         => __( 'Working…', 'mankai-crm' ),
		'sending'         => __( 'Sending…', 'mankai-crm' ),
		'quickReply'      => __( 'Quick reply', 'mankai-crm' ),
		'yourMessage'     => __( 'Your message', 'mankai-crm' ),
		'openThread'      => __( 'Open in Messages instead', 'mankai-crm' ),
		'sendFallback'    => __( 'Send', 'mankai-crm' ),
		'cancelFallback'  => __( 'Go back', 'mankai-crm' ),
		'confirmFallback' => __( 'Continue', 'mankai-crm' ),
		'noTimes'         => __( 'No free times were found.', 'mankai-crm' ),
		/* translators: %s: why the action did not work */
		'actionFailed'    => __( 'That did not work: %s', 'mankai-crm' ),
	);
}

/**
 * Celebrations: the little lines after a task.
 *
 * @return array<string,mixed>
 */
function mankai_minibrain_text_celebrate() {
	return array(
		'flair' => array(
			__( 'One less to think about.', 'mankai-crm' ),
			__( 'Clean.', 'mankai-crm' ),
			__( 'Right on.', 'mankai-crm' ),
			__( 'Nicely done.', 'mankai-crm' ),
			__( 'Done and dusted.', 'mankai-crm' ),
		),
	);
}

/**
 * Every word the deck script shows, in the viewer's language (the script has no strings of its own).
 *
 * @return array<string,mixed>
 */
function mankai_minibrain_script_text() {
	return array_merge(
		mankai_minibrain_text_deck(),
		mankai_minibrain_text_later(),
		mankai_minibrain_text_flows(),
		mankai_minibrain_text_celebrate()
	);
}
