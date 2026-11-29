<?php
/**
 * Mobile sheet: Weekly calendar availability (parity with desktop cp-cal-avail-panel). Built from the
 * sheet kit (src/mobile/sheet-kit.php; mobile.css, "CPM FORM KIT").
 *
 * @package Mankai_CRM
 *
 * @var string $mankai_sheet_id
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_sheet_id = isset( $mankai_sheet_id ) ? (string) $mankai_sheet_id : 'cpm-sheet-availability';
$mankai_form_id  = 'cpm-availability-form';
$mankai_nonce    = wp_create_nonce( 'mankai_cal_nonce' );

if ( function_exists( 'mankai_cal_maybe_create_tables' ) ) {
	mankai_cal_maybe_create_tables();
}
$mankai_rows = array();
if ( function_exists( 'mankai_cal_get_availability' ) ) {
	$mankai_rows = mankai_cal_get_availability( false );
}
$mankai_by_day = array();
foreach ( $mankai_rows as $mankai_r ) {
	if ( ! is_array( $mankai_r ) || empty( $mankai_r['day_of_week'] ) ) {
		continue;
	}
	$mankai_key                   = strtolower( (string) $mankai_r['day_of_week'] );
	$mankai_by_day[ $mankai_key ] = $mankai_r;
}

$mankai_day_order = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );
$mankai_day_label = array(
	'monday'    => __( 'Monday', 'mankai-crm' ),
	'tuesday'   => __( 'Tuesday', 'mankai-crm' ),
	'wednesday' => __( 'Wednesday', 'mankai-crm' ),
	'thursday'  => __( 'Thursday', 'mankai-crm' ),
	'friday'    => __( 'Friday', 'mankai-crm' ),
	'saturday'  => __( 'Saturday', 'mankai-crm' ),
	'sunday'    => __( 'Sunday', 'mankai-crm' ),
);
?>
<form id="<?php echo esc_attr( $mankai_form_id ); ?>" class="cpm-sheet-form" novalidate>
	<p id="cpm-avail-feedback" class="cpm-form-msg" role="alert" hidden></p>
	<p class="cpm-form-intro"><?php esc_html_e( 'Set which days you accept bookings and your working hours.', 'mankai-crm' ); ?></p>

	<?php
	foreach ( $mankai_day_order as $mankai_dow ) :
		$mankai_row       = isset( $mankai_by_day[ $mankai_dow ] ) ? $mankai_by_day[ $mankai_dow ] : array();
		$mankai_checked   = ! empty( $mankai_row['is_available'] );
		$mankai_start_raw = isset( $mankai_row['start_time'] ) ? (string) $mankai_row['start_time'] : '09:00';
		$mankai_end_raw   = isset( $mankai_row['end_time'] ) ? (string) $mankai_row['end_time'] : '17:00';
		$mankai_start_t   = function_exists( 'mankai_cal_normalize_time_hhmm' ) ? mankai_cal_normalize_time_hhmm( $mankai_start_raw, '09:00' ) : '09:00';
		$mankai_end_t     = function_exists( 'mankai_cal_normalize_time_hhmm' ) ? mankai_cal_normalize_time_hhmm( $mankai_end_raw, '17:00' ) : '17:00';
		$mankai_name      = $mankai_day_label[ $mankai_dow ] ?? $mankai_dow;
		$mankai_day_id    = 'cpm-avail-' . $mankai_dow;
		?>
		<div class="cpm-avail-day">
			<label class="cpm-check" for="<?php echo esc_attr( $mankai_day_id ); ?>">
				<input class="cpm-check__input" type="checkbox" id="<?php echo esc_attr( $mankai_day_id ); ?>"
					data-day="<?php echo esc_attr( $mankai_dow ); ?>"<?php checked( $mankai_checked ); ?> />
				<span class="cpm-check__mark" aria-hidden="true"></span>
				<span class="cpm-check__body">
					<span class="cpm-check__title"><?php echo esc_html( $mankai_name ); ?></span>
				</span>
			</label>
			<div class="cpm-field-row" data-times="<?php echo esc_attr( $mankai_dow ); ?>"<?php echo $mankai_checked ? '' : ' hidden'; ?>>
				<div class="cpm-field">
					<label class="cpm-label" for="<?php echo esc_attr( $mankai_day_id ); ?>-start"><?php echo esc_html_x( 'Start', 'start time of a day in the availability hours', 'mankai-crm' ); ?></label>
					<input class="cpm-input" type="time" id="<?php echo esc_attr( $mankai_day_id ); ?>-start"
						data-day="<?php echo esc_attr( $mankai_dow ); ?>" data-field="start"
						aria-label="<?php echo esc_attr( sprintf( /* translators: %s: weekday name */ __( '%s start time', 'mankai-crm' ), $mankai_name ) ); ?>"
						value="<?php echo esc_attr( $mankai_start_t ); ?>" />
				</div>
				<div class="cpm-field">
					<label class="cpm-label" for="<?php echo esc_attr( $mankai_day_id ); ?>-end"><?php esc_html_e( 'End', 'mankai-crm' ); ?></label>
					<input class="cpm-input" type="time" id="<?php echo esc_attr( $mankai_day_id ); ?>-end"
						data-day="<?php echo esc_attr( $mankai_dow ); ?>" data-field="end"
						aria-label="<?php echo esc_attr( sprintf( /* translators: %s: weekday name */ __( '%s end time', 'mankai-crm' ), $mankai_name ) ); ?>"
						value="<?php echo esc_attr( $mankai_end_t ); ?>" />
				</div>
			</div>
		</div>
		<?php
	endforeach;

	mankai_mobile_sheet_footer(
		array(
			'sheet_id' => $mankai_sheet_id,
			'label'    => __( 'Save', 'mankai-crm' ),
		)
	);
	?>
</form>
<?php
mankai_portal_print_script_file(
	'mankai-mobile-sheet-availability',
	'assets/js/mobile/sheet-availability.js',
	array(
		'mankaiMobileAvailability' => array(
			'formId'  => $mankai_form_id,
			'sheetId' => $mankai_sheet_id,
			'ajaxUrl' => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
			'nonce'   => $mankai_nonce,
			'i18n'    => array(
				'saving'    => __( 'Saving…', 'mankai-crm' ),
				'save'      => __( 'Save', 'mankai-crm' ),
				'doneTitle' => __( 'Done', 'mankai-crm' ),
				'saved'     => __( 'Availability saved.', 'mankai-crm' ),
				'failed'    => __( 'Could not save availability.', 'mankai-crm' ),
				'network'   => __( 'Network error.', 'mankai-crm' ),
			),
		),
	)
);
