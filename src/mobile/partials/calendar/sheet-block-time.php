<?php
/**
 * Native mobile sheet: Block off time (AJAX via mankai_cal_add_blocked). Built from the sheet kit
 * (src/mobile/sheet-kit.php; mobile.css, "CPM FORM KIT").
 *
 * @package Mankai_CRM
 *
 * @var string $mankai_sheet_id
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_sheet_id = isset( $mankai_sheet_id ) ? (string) $mankai_sheet_id : 'cpm-sheet-block-time';
$mankai_form_id  = 'cpm-block-time-form';
$mankai_nonce    = wp_create_nonce( 'mankai_cal_nonce' );
$mankai_today    = current_time( 'Y-m-d' );
?>
<form id="<?php echo esc_attr( $mankai_form_id ); ?>" class="cpm-sheet-form" novalidate>
	<p id="cpm-block-feedback" class="cpm-form-msg" role="alert" hidden></p>
	<div class="cpm-field">
		<label class="cpm-label" for="cpm-block-title"><?php esc_html_e( 'Title', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
		<input class="cpm-input" type="text"
			id="cpm-block-title" name="title" required
			placeholder="<?php echo esc_attr__( 'e.g. Personal time, Lunch break', 'mankai-crm' ); ?>" aria-describedby="cpm-block-title-error" />
		<p class="cpm-error" id="cpm-block-title-error" role="alert" hidden></p>
	</div>
	<div class="cpm-field">
		<label class="cpm-label" for="cpm-block-date"><?php esc_html_e( 'Date', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
		<input class="cpm-input" type="date"
			id="cpm-block-date" name="start_date" required
			min="<?php echo esc_attr( $mankai_today ); ?>" value="<?php echo esc_attr( $mankai_today ); ?>" aria-describedby="cpm-block-date-error" />
		<p class="cpm-error" id="cpm-block-date-error" role="alert" hidden></p>
	</div>
	<div class="cpm-check-list">
		<label class="cpm-check" for="cpm-block-allday">
			<input class="cpm-check__input" type="checkbox" id="cpm-block-allday" name="all_day" value="1" checked />
			<span class="cpm-check__mark" aria-hidden="true"></span>
			<span class="cpm-check__body">
				<span class="cpm-check__title"><?php esc_html_e( 'All day', 'mankai-crm' ); ?></span>
				<span class="cpm-check__hint" id="cpm-block-allday-hint"><?php esc_html_e( 'Turn off to set a start and end time.', 'mankai-crm' ); ?></span>
			</span>
		</label>
	</div>
	<div class="cpm-field-row" id="cpm-block-times" hidden>
		<div class="cpm-field">
			<label class="cpm-label" for="cpm-block-start"><?php esc_html_e( 'Start time', 'mankai-crm' ); ?></label>
			<input class="cpm-input" type="time"
				id="cpm-block-start" name="start_time" value="09:00" />
		</div>
		<div class="cpm-field">
			<label class="cpm-label" for="cpm-block-end"><?php esc_html_e( 'End time', 'mankai-crm' ); ?></label>
			<input class="cpm-input" type="time"
				id="cpm-block-end" name="end_time" value="17:00" aria-describedby="cpm-block-end-error" />
			<p class="cpm-error" id="cpm-block-end-error" role="alert" hidden></p>
		</div>
	</div>
	<div class="cpm-field">
		<label class="cpm-label" for="cpm-block-reason"><?php esc_html_e( 'Reason (optional)', 'mankai-crm' ); ?></label>
		<textarea class="cpm-input" id="cpm-block-reason" name="reason" rows="2"
			placeholder="<?php echo esc_attr__( 'Why is this time blocked?', 'mankai-crm' ); ?>"></textarea>
	</div>
	<?php
	mankai_mobile_sheet_footer(
		array(
			'sheet_id' => $mankai_sheet_id,
			'label'    => __( 'Block time', 'mankai-crm' ),
			'icon'     => 'block',
		)
	);
	?>
</form>
<?php
mankai_portal_print_script_file(
	'mankai-mobile-sheet-block-time',
	'assets/js/mobile/sheet-block-time.js',
	array(
		'mankaiMobileBlockTime' => array(
			'formId'  => $mankai_form_id,
			'sheetId' => $mankai_sheet_id,
			'nonce'   => $mankai_nonce,
			'ajaxUrl' => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
			'i18n'    => array(
				'blocking'  => __( 'Blocking…', 'mankai-crm' ),
				'block'     => __( 'Block time', 'mankai-crm' ),
				'allDayOn'  => __( 'Turn off to set a start and end time.', 'mankai-crm' ),
				'allDayOff' => __( 'Turn on to block the whole day.', 'mankai-crm' ),
				'doneTitle' => __( 'Done', 'mankai-crm' ),
				'blocked'   => __( 'Time blocked.', 'mankai-crm' ),
				'needTitle' => __( 'Enter a title.', 'mankai-crm' ),
				'needDate'  => __( 'Choose a date.', 'mankai-crm' ),
				'pastDate'  => __( 'Choose today or a later date.', 'mankai-crm' ),
				'endBefore' => __( 'The end time has to be after the start time.', 'mankai-crm' ),
				'failed'    => __( 'Could not block time.', 'mankai-crm' ),
				'network'   => __( 'Network error.', 'mankai-crm' ),
			),
		),
	)
);
