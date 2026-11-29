<?php
/**
 * Dashboard - Upcoming events (redesigned cards with quick-update sheet).
 *
 * @package Mankai_CRM
 *
 * @var array $mankai_appointments
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_appointments = $mankai_appointments ?? array();
if ( empty( $mankai_appointments ) ) {
	return;
}
foreach ( $mankai_appointments as $mankai_idx => $mankai_appt ) :
	$mankai_title_str       = (string) ( $mankai_appt['title'] ?? '' );
	$mankai_client_str      = (string) ( $mankai_appt['client'] ?? '' );
	$mankai_url_str         = (string) ( $mankai_appt['url'] ?? '#' );
	$mankai_type_str        = (string) ( $mankai_appt['type'] ?? '' );
	$mankai_type_raw        = (string) ( $mankai_appt['type_raw'] ?? '' );
	$mankai_date_label      = (string) ( $mankai_appt['date_label'] ?? '' );
	$mankai_time_label      = (string) ( $mankai_appt['time_label'] ?? '' );
	$mankai_event_id        = (int) ( $mankai_appt['event_id'] ?? 0 );
	$mankai_start_iso       = (string) ( $mankai_appt['start_iso'] ?? '' );
	$mankai_slot_mode       = (string) ( $mankai_appt['slot_mode'] ?? '' );
	$mankai_slot_type       = (string) ( $mankai_appt['slot_type'] ?? '' );
	$mankai_slot_duration   = (int) ( $mankai_appt['slot_duration'] ?? 60 );
	$mankai_ev_status       = (string) ( $mankai_appt['ev_status'] ?? '' );
	$mankai_ev_status_label = (string) ( $mankai_appt['ev_status_label'] ?? '' );
	$mankai_sheet_id        = 'cpm-ev-sheet-' . $mankai_idx;
	$mankai_resched_id      = 'cpm-ev-resched-' . $mankai_idx;
	$mankai_can_update      = in_array( $mankai_type_raw, array( 'lead', 'session' ), true ) && $mankai_event_id > 0;
	$mankai_view_url        = ( $mankai_url_str && '#' !== $mankai_url_str )
		? add_query_arg( 'cp_surface', 'mobile', $mankai_url_str )
		: $mankai_url_str;
	$mankai_date_ymd        = (string) ( $mankai_appt['date_ymd'] ?? '' );
	if ( ! $mankai_date_ymd && $mankai_start_iso ) {
		$mankai_date_ymd = substr( $mankai_start_iso, 0, 10 );
	}
	$mankai_badge = function_exists( 'mankai_mobile_date_badge_parts' )
		? mankai_mobile_date_badge_parts( $mankai_date_ymd )
		: array(
			'month' => '',
			'day'   => '',
		);
	// Which session the sheets are about, on one line under their title: its day, time and client.
	if ( '' === $mankai_date_label && $mankai_date_ymd ) {
		$mankai_date_label = mankai_portal_client_date( 'weekday_short', (int) strtotime( $mankai_date_ymd . ' 12:00:00' ) );
	}
	$mankai_context = implode( ' · ', array_filter( array( $mankai_date_label, $mankai_time_label, $mankai_client_str ) ) );
	// Once the shoot has happened (completed or delivered) the row says so, so a saved outcome shows on the list.
	$mankai_ev_slug = function_exists( 'mankai_portal_session_status_display_slug' ) ? mankai_portal_session_status_display_slug( $mankai_ev_status ) : sanitize_key( $mankai_ev_status );
	$mankai_is_done = in_array( $mankai_ev_slug, array( 'shoot_completed', 'delivered' ), true );
	/* translators: %s: the session's title */
	$mankai_actions_label = sprintf( __( 'Actions for %s', 'mankai-crm' ), $mankai_title_str );
	/**
	 * Filters the next step the outcome sheet offers once a session is marked completed (an add-on's mileage step:
	 * Log the drive). Nothing by default.
	 *
	 * @param array{label?:string,url?:string,icon?:string} $mankai_done_link The link: label, url and an optional
	 *                                                                 mankai_mobile_icon() name (default plus).
	 * @param array<string,mixed>              $mankai_appt      This Coming up row.
	 */
	$mankai_done_link = 'session' === $mankai_type_raw ? (array) apply_filters( 'mankai_mobile_coming_up_done_link', array(), $mankai_appt ) : array();
	?>
<div class="cpm-ev-card" role="listitem">
	<?php if ( $mankai_can_update ) : ?>
	<button type="button" class="cpm-ev-card__link" data-sheet-target="<?php echo esc_attr( $mankai_sheet_id ); ?>"
		aria-label="<?php echo esc_attr( $mankai_actions_label ); ?>">
	<?php else : ?>
	<a href="<?php echo esc_url( $mankai_view_url ); ?>" class="cpm-ev-card__link">
	<?php endif; ?>
		<?php if ( ! empty( $mankai_badge['month'] ) && ! empty( $mankai_badge['day'] ) ) : ?>
		<div class="cpm-ev-card__date-badge">
			<span class="cpm-ev-card__month"><?php echo esc_html( $mankai_badge['month'] ); ?></span>
			<span class="cpm-ev-card__day"><?php echo esc_html( $mankai_badge['day'] ); ?></span>
		</div>
		<?php endif; ?>
		<div class="cpm-ev-card__body">
			<span class="cpm-ev-card__title"><?php echo esc_html( $mankai_title_str ); ?></span>
			<?php if ( $mankai_client_str ) : ?>
				<span class="cpm-ev-card__meta"><?php echo esc_html( $mankai_client_str ); ?></span>
			<?php endif; ?>
			<?php if ( $mankai_is_done && '' !== $mankai_ev_status_label ) : ?>
				<span class="cpm-status cpm-status--<?php echo esc_attr( $mankai_ev_slug ); ?> cpm-ev-card__state"><?php echo esc_html( $mankai_ev_status_label ); ?></span>
			<?php endif; ?>
		</div>
		<div class="cpm-ev-card__right">
			<?php if ( $mankai_time_label ) : ?>
				<span class="cpm-ev-card__time"><?php echo esc_html( $mankai_time_label ); ?></span>
			<?php endif; ?>
			<?php if ( $mankai_can_update ) : ?>
				<span class="cpm-ev-card__update-hint"><?php mankai_mobile_print_icon( 'more-horizontal', 16 ); ?><span class="cpm-action__label"><?php esc_html_e( 'Actions', 'mankai-crm' ); ?></span></span>
			<?php endif; ?>
		</div>
	<?php if ( $mankai_can_update ) : ?>
	</button>
	<?php else : ?>
	</a>
	<?php endif; ?>
</div>
	<?php
	if ( $mankai_can_update ) {
		// What each outcome tells the client, in words: the app's dialog asks first (status-confirm.php).
		$mankai_confirms = array(
			'completed' => mankai_mobile_status_confirm( $mankai_type_raw, $mankai_event_id, 'completed' ),
			'no_show'   => mankai_mobile_status_confirm( $mankai_type_raw, $mankai_event_id, 'no_show' ),
		);
		// The outcome sheet: what happened with this event, or move it, or open it.
		mankai_mobile_sheet(
			$mankai_sheet_id,
			$mankai_title_str,
			static function () use ( $mankai_sheet_id, $mankai_context, $mankai_view_url, $mankai_done_link, $mankai_confirms ) {
				mankai_mobile_partial(
					'dashboard/event-actions',
					array(
						'sheet_id'  => $mankai_sheet_id,
						'context'   => $mankai_context,
						'view_url'  => $mankai_view_url,
						'done_link' => $mankai_done_link,
						'confirms'  => $mankai_confirms,
					)
				);
			},
			array(),
			array(
				'data-cpm-ev-sheet' => '1',
				'data-ev-id'        => (string) $mankai_event_id,
				'data-ev-type'      => $mankai_type_raw,
				'data-ev-start'     => $mankai_start_iso,
				'data-ev-done'      => $mankai_is_done ? '1' : '0',
				'data-ev-resched'   => $mankai_resched_id,
			)
		);
		// Its Reschedule option opens this one: a week strip and the day's free times.
		mankai_mobile_sheet(
			$mankai_resched_id,
			__( 'Reschedule', 'mankai-crm' ),
			static function () use ( $mankai_type_str, $mankai_type_raw, $mankai_slot_duration, $mankai_context ) {
				mankai_mobile_partial(
					'shared/sheet-reschedule',
					array(
						'type_label' => $mankai_type_str,
						'type_raw'   => $mankai_type_raw,
						'duration'   => $mankai_slot_duration,
						'context'    => $mankai_context,
					)
				);
			},
			array(),
			array(
				'data-cpm-ev-resched' => '1',
				'data-ev-id'          => (string) $mankai_event_id,
				'data-ev-type'        => $mankai_type_raw,
				'data-slot-mode'      => $mankai_slot_mode,
				'data-slot-type'      => $mankai_slot_type,
				'data-slot-duration'  => (string) $mankai_slot_duration,
				'data-slot-date'      => $mankai_date_ymd,
			)
		);
	}
	?>
	<?php
endforeach;
