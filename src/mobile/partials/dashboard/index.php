<?php
/**
 * Mobile Dashboard - home.
 *
 * Section order: Header (greeting + golden hour) → Coming up → (To do, from the add-on checklists) → Unanswered messages.
 *
 * @package Mankai_CRM
 *
 * @var WP_User|null $mankai_user
 * @var bool         $is_photographer
 * @var array        $mankai_today
 * @var array        $mankai_messages
 * @var array        $mankai_golden_hour
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_user                  = $mankai_user ?? wp_get_current_user();
$mankai_greeting              = function_exists( 'mankai_portal_enhanced_time_greeting' ) ? mankai_portal_enhanced_time_greeting() : __( 'Hello', 'mankai-crm' );
$mankai_first_name            = (string) ( $mankai_user->first_name ?? '' );
$mankai_name                  = trim( $mankai_first_name ? $mankai_first_name : (string) ( $mankai_user->display_name ?? '' ) );
$mankai_today                 = $mankai_today ?? array();
$mankai_messages              = $mankai_messages ?? array();
$mankai_golden_hour           = isset( $mankai_golden_hour ) && is_array( $mankai_golden_hour ) ? $mankai_golden_hour : array();
$mankai_header_primary_action = isset( $mankai_header_primary_action ) && is_array( $mankai_header_primary_action ) ? $mankai_header_primary_action : null;
?>
<div class="cpm-dashboard cpm-dashboard--surface cpm-dashboard--home" data-route="">

	<?php
	mankai_mobile_header(
		array(
			/* translators: 1: time-of-day greeting such as "Good morning", 2: first name */
			'title'          => sprintf( _x( '%1$s, %2$s', 'staff phone home greeting with the staff first name', 'mankai-crm' ), $mankai_greeting, $mankai_name ),
			'golden_hour'    => $mankai_golden_hour,
			'primary_action' => $mankai_header_primary_action,
		)
	);
	?>

	<section class="cpm-dashboard__section cpm-dashboard__section--schedule" aria-labelledby="cpm-dash-schedule-heading">
		<h2 id="cpm-dash-schedule-heading" class="cpm-dashboard__heading cpm-dashboard__heading--section">
			<?php esc_html_e( 'Coming up', 'mankai-crm' ); ?>
		</h2>
		<?php if ( ! empty( $mankai_today ) ) : ?>
			<div class="cpm-dash-row-list" role="list">
				<?php mankai_mobile_partial( 'dashboard/today', array( 'appointments' => $mankai_today ) ); ?>
			</div>
		<?php else : ?>
			<?php
			// Audit B5-25: an empty list means "nothing scheduled" only when we
			// actually looked. With the Sessions module switched off we never
			// queried, and telling the studio "Nothing coming up." was untrue.
			$mankai_sessions_on = ! function_exists( 'mankai_mobile_sessions_module_enabled' )
				|| mankai_mobile_sessions_module_enabled();
			mankai_mobile_partial(
				'shared/empty-state',
				array(
					'icon'    => 'calendar',
					'message' => $mankai_sessions_on
						? __( 'Nothing coming up.', 'mankai-crm' )
						: __( 'Sessions are switched off for this studio.', 'mankai-crm' ),
				)
			);
			?>
		<?php endif; ?>
	</section>

	<?php do_action( 'mankai_portal_mobile_dashboard_after_coming_up' ); // A section a module adds between Coming up and messages (the add-on checklists' To do). ?>

	<section class="cpm-dashboard__section cpm-dashboard__section--messages" aria-labelledby="cpm-dash-messages-heading">
		<h2 id="cpm-dash-messages-heading" class="cpm-dashboard__heading cpm-dashboard__heading--section">
			<?php esc_html_e( 'Unanswered messages', 'mankai-crm' ); ?>
		</h2>
		<?php if ( ! empty( $mankai_messages ) ) : ?>
			<?php mankai_mobile_partial( 'dashboard/messages', array( 'messages' => $mankai_messages ) ); ?>
		<?php else : ?>
			<?php
			mankai_mobile_partial(
				'shared/empty-state',
				array(
					'icon'    => 'mail',
					'message' => __( 'No unanswered messages.', 'mankai-crm' ),
				)
			);
			?>
		<?php endif; ?>
	</section>

</div>
<?php
if ( ! empty( $mankai_today ) ) {
	mankai_portal_print_script_file(
		'mankai-mobile-dashboard-today',
		'assets/js/mobile/dashboard-today.js',
		array(
			'mankaiMobileDashboardToday' => array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'outcomeNonce' => wp_create_nonce( 'mankai_dash_event_outcome' ),
				'calNonce'     => wp_create_nonce( 'mankai_cal_nonce' ),
				'i18n'         => array(
					'dayNames'    => mankai_mobile_short_date_names()['dayNames'],
					'monthNames'  => mankai_mobile_short_date_names()['monthNames'],
					'saving'      => __( 'Saving…', 'mankai-crm' ),
					'cancel'      => __( 'Cancel', 'mankai-crm' ),
					'confirm'     => __( 'Confirm reschedule', 'mankai-crm' ),
					'updated'     => __( 'Updated!', 'mankai-crm' ),
					'rescheduled' => __( 'Rescheduled!', 'mankai-crm' ),
					'saveFailed'  => __( 'Could not save. Try again.', 'mankai-crm' ),
					'loading'     => __( 'Loading…', 'mankai-crm' ),
					'noSlots'     => __( 'No available times for this day.', 'mankai-crm' ),
					'slotsFailed' => __( 'Could not load slots.', 'mankai-crm' ),
					'pickDay'     => __( 'Pick a day to see available times', 'mankai-crm' ),
				),
			),
		)
	);
}
