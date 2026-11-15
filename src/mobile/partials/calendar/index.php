<?php
/**
 * Mobile calendar: one header (the month and year, a Today pill away from this month, the Actions button) over a
 * month grid that fills the screen down to the dock, with a day pop-up that floats over it. The grid sits in a pane
 * of a track that slides sideways between months (assets/js/mobile/calendar-months.js). The month's data comes from
 * mankai_mobile_data_calendar(); a request with cp_cal_lean=1 (a neighbouring month fetched ahead) gets only the grid
 * and the data.
 *
 * @package Mankai_CRM
 *
 * @var string $mankai_today_ymd
 * @var array  $mankai_day_groups
 * @var array  $mankai_month_data
 * @var bool   $mankai_sessions_on
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_today_ymd  = $mankai_today_ymd ?? '';
$mankai_day_groups = isset( $mankai_day_groups ) && is_array( $mankai_day_groups ) ? $mankai_day_groups : array();
$mankai_month_data = isset( $mankai_month_data ) && is_array( $mankai_month_data ) ? $mankai_month_data : array();

$mankai_month_label = $mankai_month_data['month_label'] ?? '';
$mankai_month_ym    = $mankai_month_data['current_month'] ?? '';
$mankai_month_grid  = isset( $mankai_month_data['grid'] ) && is_array( $mankai_month_data['grid'] ) ? $mankai_month_data['grid'] : array();
$mankai_month_tiles = isset( $mankai_month_data['tiles'] ) && is_array( $mankai_month_data['tiles'] ) ? $mankai_month_data['tiles'] : array();
$mankai_month_prev  = $mankai_month_data['prev_url'] ?? '';
$mankai_month_next  = $mankai_month_data['next_url'] ?? '';
$mankai_dow_labels  = $mankai_month_data['dow_labels'] ?? array( 'S', 'M', 'T', 'W', 'T', 'F', 'S' );

$mankai_m_cal_format_date = static function ( $mankai_ymd, $mankai_fmt ) {
	if ( ! is_string( $mankai_ymd ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $mankai_ymd ) ) {
		return (string) $mankai_ymd;
	}
	$mankai_ts = strtotime( $mankai_ymd . ' 12:00:00' );
	if ( ! $mankai_ts ) {
		return $mankai_ymd;
	}
	return function_exists( 'wp_date' )
		? wp_date( $mankai_fmt, $mankai_ts )
		: date_i18n( $mankai_fmt, $mankai_ts );
};

$mankai_month_date_labels = array();
$mankai_day_date_labels   = array();
foreach ( $mankai_month_grid as $mankai_cell ) {
	$mankai_ymd_c = isset( $mankai_cell['ymd'] ) ? (string) $mankai_cell['ymd'] : '';
	if ( $mankai_ymd_c && ! isset( $mankai_month_date_labels[ $mankai_ymd_c ] ) ) {
		$mankai_month_date_labels[ $mankai_ymd_c ] = $mankai_m_cal_format_date( $mankai_ymd_c, __( 'F j, Y', 'mankai-crm' ) );
		$mankai_day_date_labels[ $mankai_ymd_c ]   = $mankai_m_cal_format_date( $mankai_ymd_c, __( 'D, F j, Y', 'mankai-crm' ) );
	}
}
foreach ( $mankai_day_groups as $mankai_g ) {
	$mankai_ymd_g = isset( $mankai_g['date_ymd'] ) ? (string) $mankai_g['date_ymd'] : '';
	if ( $mankai_ymd_g && ! isset( $mankai_month_date_labels[ $mankai_ymd_g ] ) ) {
		$mankai_month_date_labels[ $mankai_ymd_g ] = $mankai_m_cal_format_date( $mankai_ymd_g, __( 'F j, Y', 'mankai-crm' ) );
		$mankai_day_date_labels[ $mankai_ymd_g ]   = $mankai_m_cal_format_date( $mankai_ymd_g, __( 'D, F j, Y', 'mankai-crm' ) );
	}
}

if ( ! isset( $mankai_sessions_on ) ) {
	$mankai_sessions_on = function_exists( 'mankai_mobile_calendar_create_uses_session' )
		? mankai_mobile_calendar_create_uses_session()
		: ( function_exists( 'mankai_portal_is_mode' ) && mankai_portal_is_mode( 'photographer' ) );
} else {
	$mankai_sessions_on = ! empty( $mankai_sessions_on );
}

$mankai_cal_actions_btn = array(
	'id'              => 'cal-actions',
	'label'           => __( 'Actions', 'mankai-crm' ),
	'url'             => '#',
	'primary'         => true,
	'mobile_behavior' => 'sheet',
	'sheet_target'    => 'cpm-sheet-cal-actions',
	'surface'         => array( 'bar' => true ),
);

// Each day's rows, as markup: the pop-up shows them when a tile is tapped.
$mankai_day_events_json = array();
foreach ( $mankai_day_groups as $mankai_g ) {
	$mankai_ymd = $mankai_g['date_ymd'] ?? '';
	if ( ! $mankai_ymd ) {
		continue;
	}
	$mankai_rows_html = array();
	$mankai_rows_arr  = isset( $mankai_g['rows'] ) && is_array( $mankai_g['rows'] ) ? $mankai_g['rows'] : array();
	foreach ( $mankai_rows_arr as $mankai_r ) {
		if ( empty( $mankai_r['date_ymd'] ) ) {
			$mankai_r['date_ymd'] = $mankai_ymd;
		}
		ob_start();
		mankai_mobile_partial( 'calendar/appointment-row', $mankai_r );
		$mankai_row_buffer  = (string) ob_get_clean();
		$mankai_rows_html[] = trim( $mankai_row_buffer );
	}
	$mankai_day_events_json[ $mankai_ymd ] = $mankai_rows_html;
}

ob_start();
mankai_mobile_partial(
	'shared/empty-state',
	array(
		'icon'    => 'calendar',
		'message' => __( 'Nothing scheduled for this day.', 'mankai-crm' ),
	)
);
$mankai_empty_buffer     = (string) ob_get_clean();
$mankai_empty_state_html = trim( $mankai_empty_buffer );

// The month's day tiles and its day data: the page prints them, and so does a neighbouring month fetched ahead.
$mankai_print_tiles = static function () use ( $mankai_month_grid, $mankai_month_tiles, $mankai_today_ymd, $mankai_month_date_labels ) {
	foreach ( $mankai_month_grid as $mankai_cell ) {
		$mankai_ymd_t = (string) ( $mankai_cell['ymd'] ?? '' );
		mankai_mobile_partial(
			'calendar/day-tile',
			array(
				'cell'       => $mankai_cell,
				'tile'       => $mankai_month_tiles[ $mankai_ymd_t ] ?? array(),
				'today_ymd'  => $mankai_today_ymd,
				'date_label' => $mankai_month_date_labels[ $mankai_ymd_t ] ?? $mankai_ymd_t,
			)
		);
	}
};
$mankai_grid_label  = __( 'Days', 'mankai-crm' );
$mankai_data        = mankai_mobile_calendar_data( $mankai_day_events_json, $mankai_day_date_labels, $mankai_month_date_labels );

// A neighbouring month fetched ahead (cp_cal_lean=1, over the fragment request that already checked its nonce and permission): just its grid and data.
if ( '1' === mankai_request_get_text( 'cp_cal_lean' ) ) { // A display switch; the fragment request checked its nonce.
	?>
<div class="cpm-cal-grid" role="group" aria-label="<?php echo esc_attr( $mankai_grid_label ); ?>"><?php $mankai_print_tiles(); ?></div>
<div id="cpm-cal-data" hidden><?php echo wp_json_encode( $mankai_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></div>
	<?php
	return;
}

$mankai_month_labels = mankai_mobile_calendar_month_labels( $mankai_month_ym );
$mankai_month_full   = $mankai_month_labels[ $mankai_month_ym ][0] ?? $mankai_month_label;
$mankai_is_this_mo   = substr( (string) $mankai_today_ymd, 0, 7 ) === $mankai_month_ym;

// The header's title: the month and year (full here; the script shortens it when the Today pill needs the room), then the pill.
$mankai_title_html  = '<span class="cpm-cal-sr">' . esc_html__( 'Calendar', 'mankai-crm' ) . ' </span>';
$mankai_title_html .= '<span class="cpm-cal-title" id="cpm-cal-title"><span class="cpm-cal-sr" aria-live="polite">' . esc_html( $mankai_month_full ) . '</span>';
$mankai_title_html .= '<span class="cpm-cal-title__text" aria-hidden="true">' . esc_html( $mankai_month_full ) . '</span></span>';
$mankai_title_html .= '<button type="button" class="cpm-cal-today" data-cal-today' . ( $mankai_is_this_mo ? ' hidden' : '' ) . '>' . esc_html__( 'Today', 'mankai-crm' ) . '</button>';
?>
<div class="cpm-calendar-page" data-route="calendar">

	<?php
	mankai_mobile_header(
		array(
			'title'            => '',
			'title_extra_html' => $mankai_title_html,
			'primary_action'   => $mankai_cal_actions_btn,
		)
	);
	?>

	<div class="cpm-cal-view">
		<?php if ( $mankai_month_grid ) : ?>
			<?php if ( $mankai_month_prev ) : ?>
				<a class="cpm-cal-step cpm-cal-sr" href="<?php echo esc_url( $mankai_month_prev ); ?>" data-cal-step="-1"><?php esc_html_e( 'Previous month', 'mankai-crm' ); ?></a>
			<?php endif; ?>
			<?php if ( $mankai_month_next ) : ?>
				<a class="cpm-cal-step cpm-cal-sr" href="<?php echo esc_url( $mankai_month_next ); ?>" data-cal-step="1"><?php esc_html_e( 'Next month', 'mankai-crm' ); ?></a>
			<?php endif; ?>
		<div class="cpm-cal-board">
			<div class="cpm-cal-dow" aria-hidden="true">
				<?php foreach ( $mankai_dow_labels as $mankai_dow ) : ?>
					<span class="cpm-cal-dow__label"><?php echo esc_html( $mankai_dow ); ?></span>
				<?php endforeach; ?>
			</div>
			<div class="cpm-cal-viewport">
				<div class="cpm-cal-track">
					<div class="cpm-cal-pane is-current" data-month="<?php echo esc_attr( $mankai_month_ym ); ?>">
						<div class="cpm-cal-grid" role="group" aria-label="<?php echo esc_attr( $mankai_grid_label ); ?>"><?php $mankai_print_tiles(); ?></div>
					</div>
				</div>
			</div>
		</div>
		<?php endif; ?>
	</div>

	<div id="cpm-cal-data" hidden><?php echo wp_json_encode( $mankai_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></div>

	<div class="cpm-cal-day-module" id="cpm-cal-day-module" hidden aria-hidden="true">
		<div class="cpm-cal-day-module__scrim" data-cal-day-close tabindex="-1" aria-hidden="true"></div>
		<div class="cpm-cal-day-module__panel" role="dialog" aria-modal="true" aria-labelledby="cpm-cal-day-module-title">
			<span class="cpm-sheet__handle" aria-hidden="true"></span>
			<header class="cpm-cal-day-module__header">
				<h2 class="cpm-cal-day-module__title" id="cpm-cal-day-module-title"></h2>
				<div class="cpm-cal-day-module__tools">
					<?php if ( $mankai_sessions_on ) : ?>
						<button type="button" class="cpm-cal-day-module__gh" id="cpm-cal-module-gh" data-gh-date="" data-sheet-target="cpm-sheet-golden-hour" aria-label="<?php esc_attr_e( 'Golden hour', 'mankai-crm' ); ?>">
							<?php mankai_mobile_print_icon( 'sun', 18 ); ?>
						</button>
					<?php endif; ?>
					<button type="button" class="cpm-sheet__close" data-cal-day-close aria-label="<?php esc_attr_e( 'Close', 'mankai-crm' ); ?>">
						<?php mankai_mobile_print_icon( 'x', 18 ); ?>
					</button>
				</div>
			</header>
			<div class="cpm-cal-day-module__body" id="cpm-cal-day-module-body"></div>
		</div>
	</div>
</div>

<?php
mankai_portal_print_script_file(
	'mankai-mobile-calendar',
	'assets/js/mobile/calendar.js',
	array(
		'mankaiMobileCalendar' => array(
			'dayEvents'  => $mankai_day_events_json,
			'dayLabels'  => $mankai_day_date_labels,
			'dateLabels' => $mankai_month_date_labels,
			'emptyHtml'  => $mankai_empty_state_html,
			'isPhoto'    => $mankai_sessions_on,
			'ajaxUrl'    => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
			'calNonce'   => wp_create_nonce( 'mankai_cal_nonce' ),
			'fragNonce'  => wp_create_nonce( 'mankai_mobile_ajax' ),
			'month'      => $mankai_month_ym,
			'today'      => $mankai_today_ymd,
			'months'     => $mankai_month_labels,
			'closedDays' => mankai_mobile_calendar_closed_weekday_indexes( $mankai_month_tiles ),
			'ghLabels'   => array(
				'sunrise'             => __( 'Sunrise', 'mankai-crm' ),
				'sunset'              => __( 'Sunset', 'mankai-crm' ),
				'golden_hour_morning' => __( 'Morning golden', 'mankai-crm' ),
				'golden_hour_evening' => __( 'Evening golden', 'mankai-crm' ),
				'blue_hour_morning'   => __( 'Morning blue', 'mankai-crm' ),
				'blue_hour_evening'   => __( 'Evening blue', 'mankai-crm' ),
			),
			'ghIcons'    => array(
				'sunrise'             => mankai_mobile_icon( 'sunrise', 22 ),
				'sunset'              => mankai_mobile_icon( 'sunset', 22 ),
				'golden_hour_morning' => mankai_mobile_icon( 'sun', 22 ),
				'golden_hour_evening' => mankai_mobile_icon( 'sun', 22 ),
				'blue_hour_morning'   => mankai_mobile_icon( 'moon', 22 ),
				'blue_hour_evening'   => mankai_mobile_icon( 'moon', 22 ),
			),
			'i18n'       => array(
				'loading'      => __( 'Loading…', 'mankai-crm' ),
				'notAvailable' => __( 'Not available for this date.', 'mankai-crm' ),
				'loadFailed'   => __( 'Could not load golden hour data.', 'mankai-crm' ),
				'cancel'       => __( 'Cancel', 'mankai-crm' ),
				'deleting'     => __( 'Deleting…', 'mankai-crm' ),
				'removedTitle' => __( 'Removed', 'mankai-crm' ),
				'removed'      => __( 'Blocked time removed.', 'mankai-crm' ),
				'errorTitle'   => __( 'Error', 'mankai-crm' ),
				'removeFailed' => __( 'Could not remove the blocked time.', 'mankai-crm' ),
				'days'         => $mankai_grid_label,
				'closed'       => __( 'Closed', 'mankai-crm' ),
				'monthFailed'  => __( 'Could not load that month.', 'mankai-crm' ),
			),
		),
	)
);
mankai_portal_print_script_file( 'mankai-mobile-calendar-months', 'assets/js/mobile/calendar-months.js' );
mankai_portal_print_script_file( 'mankai-mobile-calendar-swipe', 'assets/js/mobile/calendar-swipe.js' );

$mankai_use_portal_cal = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );

$mankai_cal_grid_actions = array();
if ( $mankai_sessions_on ) {
	$mankai_cal_grid_actions[] = array(
		'id'              => 'add_session',
		'icon'            => 'calendar',
		'label'           => __( 'New session', 'mankai-crm' ),
		'mobile_behavior' => 'sheet',
		'sheet_target'    => 'cpm-sheet-new-session',
	);
}
$mankai_cal_grid_actions[] = array(
	'id'              => 'block_time',
	'icon'            => 'block',
	'label'           => __( 'Block off time', 'mankai-crm' ),
	'mobile_behavior' => 'sheet',
	'sheet_target'    => 'cpm-sheet-block-time',
);
$mankai_cal_grid_actions[] = array(
	'id'              => 'availability',
	'icon'            => 'clock',
	'label'           => __( 'Availability', 'mankai-crm' ),
	'mobile_behavior' => 'sheet',
	'sheet_target'    => 'cpm-sheet-availability',
);

mankai_mobile_sheet(
	'cpm-sheet-cal-actions',
	__( 'Actions', 'mankai-crm' ),
	static function () use ( $mankai_cal_grid_actions ) {
		mankai_mobile_partial( 'shared/action-grid', array( 'grid_actions' => $mankai_cal_grid_actions ) );
	}
);

mankai_mobile_sheet(
	'cpm-sheet-block-time',
	__( 'Block off time', 'mankai-crm' ),
	static function () {
		mankai_mobile_partial( 'calendar/sheet-block-time', array( 'sheet_id' => 'cpm-sheet-block-time' ) );
	}
);

mankai_mobile_sheet(
	'cpm-sheet-availability',
	__( 'Weekly availability', 'mankai-crm' ),
	static function () {
		mankai_mobile_partial( 'calendar/sheet-availability', array( 'sheet_id' => 'cpm-sheet-availability' ) );
	}
);

if ( $mankai_sessions_on ) {
	$mankai_ns_cal_return = $mankai_use_portal_cal ? mankai_admin_portal_url( 'calendar', array( 'cp_surface' => 'mobile' ) ) : '';
	mankai_mobile_sheet(
		'cpm-sheet-new-session',
		__( 'New session', 'mankai-crm' ),
		static function () use ( $mankai_ns_cal_return ) {
			mankai_mobile_partial(
				'shared/sheet-new-session',
				array(
					'return_url' => $mankai_ns_cal_return,
					'sheet_id'   => 'cpm-sheet-new-session',
				)
			);
		}
	);

	mankai_mobile_sheet(
		'cpm-sheet-golden-hour',
		__( 'Golden Hour', 'mankai-crm' ),
		static function () {
			echo '<div id="cpm-sheet-golden-hour-body"><p class="cpm-form-intro">' . esc_html__( 'Loading…', 'mankai-crm' ) . '</p></div>';
		}
	);
}
