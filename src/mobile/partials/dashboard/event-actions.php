<?php
/**
 * Coming up: the body of a row's Actions sheet. One line saying which session it is, then the actions as
 * rows (a solid colored circle with a white icon, the action, a line saying what it does, a chevron): View
 * session and Reschedule first, then the two outcomes in a group of their own, no-show in red.
 *
 * The script, assets/js/mobile/dashboard-today.js, reads these hooks: [data-ev-options] (every row, hidden once
 * an outcome is saved), [data-ev-outcome] (a row that saves an outcome, or opens the Reschedule sheet),
 * [data-ev-error] (why a save failed), [data-ev-feedback] (the saved message) and [data-ev-next] (the step a
 * module offers once a session is completed). The sheet itself carries the event's id, type and start time.
 * An outcome row carries the words of the app's confirm dialog in the data-cp-confirm attributes: the script
 * asks first and saves only on a yes.
 *
 * @package Mankai_CRM
 *
 * @var string                                        $mankai_sheet_id  The sheet's id: the outcome group's label hangs off it.
 * @var string                                        $mankai_context   Which session: its day, time and client, one line.
 * @var string                                        $mankai_view_url  The session's page.
 * @var array{label?:string,url?:string,icon?:string} $mankai_done_link The step offered once it is completed, or empty.
 * @var array<string,array<string,mixed>>             $mankai_confirms  Outcome => the confirm's title, message, ok and danger (mankai_mobile_status_confirm()).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_sheet_id  = isset( $mankai_sheet_id ) ? (string) $mankai_sheet_id : '';
$mankai_context   = isset( $mankai_context ) ? (string) $mankai_context : '';
$mankai_view_url  = isset( $mankai_view_url ) ? (string) $mankai_view_url : '#';
$mankai_done_link = isset( $mankai_done_link ) && is_array( $mankai_done_link ) ? $mankai_done_link : array();
$mankai_confirms  = isset( $mankai_confirms ) && is_array( $mankai_confirms ) ? $mankai_confirms : array();

// The two groups of rows. A row with an href is a link; one with an outcome is a button the script reads.
// "suggest" rows get a small Suggested tag once the session has started (the script marks the row).
$mankai_groups = array(
	'open'    => array(
		array(
			'key'   => 'view',
			'href'  => $mankai_view_url,
			'icon'  => 'eye',
			'label' => __( 'View session', 'mankai-crm' ),
			'desc'  => __( 'Open the full session page', 'mankai-crm' ),
		),
		array(
			'key'     => 'rescheduled',
			'outcome' => 'rescheduled',
			'icon'    => 'calendar',
			'label'   => __( 'Reschedule session', 'mankai-crm' ),
			'desc'    => __( 'Pick a new day and time', 'mankai-crm' ),
		),
	),
	'outcome' => array(
		array(
			'key'     => 'completed',
			'outcome' => 'completed',
			'icon'    => 'check',
			'label'   => __( 'Mark completed', 'mankai-crm' ),
			'desc'    => __( 'The session took place', 'mankai-crm' ),
			'suggest' => true,
		),
		array(
			'key'     => 'noshow',
			'outcome' => 'no_show',
			'icon'    => 'x',
			'label'   => __( 'Mark no-show', 'mankai-crm' ),
			'desc'    => __( 'The client did not come', 'mankai-crm' ),
			'suggest' => true,
		),
	),
);

/**
 * The data-cp-confirm attributes of an outcome row: the words of the app's confirm dialog, or none.
 *
 * @param array<string,mixed> $mankai_ask The confirm's title, message, ok and danger (mankai_mobile_status_confirm()).
 */
$mankai_print_confirm = static function ( array $mankai_ask ) {
	if ( empty( $mankai_ask['message'] ) ) {
		return;
	}
	echo ' data-cp-confirm="' . esc_attr( (string) $mankai_ask['message'] ) . '"';
	echo ' data-cp-confirm-title="' . esc_attr( (string) ( $mankai_ask['title'] ?? '' ) ) . '"';
	echo ' data-cp-confirm-ok="' . esc_attr( (string) ( $mankai_ask['ok'] ?? '' ) ) . '"';
	if ( ! empty( $mankai_ask['danger'] ) ) {
		echo ' data-cp-confirm-danger="1"';
	}
};

/**
 * What one row holds, the same for a link and a button: the icon circle, the action and what it does, the chevron.
 *
 * @param array<string,mixed> $mankai_row A row of $mankai_groups.
 */
$mankai_print_row_inner = static function ( array $mankai_row ) {
	?>
	<span class="cpm-ev-sheet__opt-icon" aria-hidden="true"><?php mankai_mobile_print_icon( (string) $mankai_row['icon'], 18 ); ?></span>
	<span class="cpm-ev-sheet__opt-text">
		<span class="cpm-ev-sheet__opt-title">
			<?php echo esc_html( (string) $mankai_row['label'] ); ?>
			<?php if ( ! empty( $mankai_row['suggest'] ) ) : ?>
				<span class="cpm-status cpm-status--current cpm-ev-sheet__opt-tag"><?php esc_html_e( 'Suggested', 'mankai-crm' ); ?></span>
			<?php endif; ?>
		</span>
		<span class="cpm-ev-sheet__opt-desc"><?php echo esc_html( (string) $mankai_row['desc'] ); ?></span>
	</span>
	<span class="cpm-ev-sheet__opt-chev" aria-hidden="true"><?php mankai_mobile_print_icon( 'chevron-right', 18 ); ?></span>
	<?php
};
?>
<?php if ( '' !== $mankai_context ) : ?>
	<p class="cpm-ev-sheet__context"><?php echo esc_html( $mankai_context ); ?></p>
<?php endif; ?>
<p class="cpm-form-msg" role="alert" data-ev-error hidden></p>
<div class="cpm-ev-sheet__options" data-ev-options>
	<?php foreach ( $mankai_groups as $mankai_group_key => $mankai_rows ) : ?>
		<?php if ( 'outcome' === $mankai_group_key ) : ?>
		<div class="cpm-ev-sheet__group cpm-ev-sheet__group--outcome" role="group" aria-labelledby="<?php echo esc_attr( $mankai_sheet_id . '-outcome' ); ?>">
			<p class="cpm-ev-sheet__group-label" id="<?php echo esc_attr( $mankai_sheet_id . '-outcome' ); ?>"><?php esc_html_e( 'Record the outcome', 'mankai-crm' ); ?></p>
		<?php else : ?>
		<div class="cpm-ev-sheet__group cpm-ev-sheet__group--open">
		<?php endif; ?>
			<?php foreach ( $mankai_rows as $mankai_row ) : ?>
				<?php if ( isset( $mankai_row['href'] ) ) : ?>
					<a href="<?php echo esc_url( (string) $mankai_row['href'] ); ?>" class="cpm-ev-sheet__opt cpm-ev-sheet__opt--<?php echo esc_attr( (string) $mankai_row['key'] ); ?>">
						<?php $mankai_print_row_inner( $mankai_row ); ?>
					</a>
				<?php else : ?>
					<button type="button" class="cpm-ev-sheet__opt cpm-ev-sheet__opt--<?php echo esc_attr( (string) $mankai_row['key'] ); ?>" data-ev-outcome="<?php echo esc_attr( (string) $mankai_row['outcome'] ); ?>"<?php $mankai_print_confirm( (array) ( $mankai_confirms[ (string) $mankai_row['outcome'] ] ?? array() ) ); ?>>
						<?php $mankai_print_row_inner( $mankai_row ); ?>
					</button>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
	<?php endforeach; ?>
</div>
<div class="cpm-ev-sheet__feedback" role="status" data-ev-feedback hidden>
	<span class="cpm-ev-sheet__feedback-icon" aria-hidden="true"><?php mankai_mobile_print_icon( 'check', 24 ); ?></span>
	<span class="cpm-ev-sheet__feedback-text"></span>
</div>
<?php if ( ! empty( $mankai_done_link['url'] ) && ! empty( $mankai_done_link['label'] ) ) : ?>
	<div class="cpm-sheet-form__actions" data-ev-next hidden>
		<a class="cpm-action-primary" href="<?php echo esc_url( (string) $mankai_done_link['url'] ); ?>"><?php mankai_mobile_print_button_inner( (string) $mankai_done_link['label'], (string) ( $mankai_done_link['icon'] ?? 'plus' ) ); ?></a>
	</div>
<?php endif; ?>
