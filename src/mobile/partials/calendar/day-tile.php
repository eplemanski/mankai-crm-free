<?php
/**
 * One day tile of the phone calendar's month grid: the day number, then the day's chips (coloured for a
 * session or appointment, grey with a block icon for blocked time), or "Closed" on a closed weekday with
 * nothing on it. A tap opens the day pop-up; assets/js/mobile/calendar.js fits as many chips as the tile
 * has room for and says how many more there are. Days from the months either side show dots, not chips.
 * The tile is a div with a button role, not a button: the shell's blanket rule would pill every button.
 *
 * @package Mankai_CRM
 *
 * @var array  $mankai_cell       Grid cell: ymd, day, other_month.
 * @var array  $mankai_tile       That day's entry of mankai_mobile_calendar_month_tiles().
 * @var string $mankai_today_ymd  Today, Y-m-d.
 * @var string $mankai_date_label The date for screen readers, like "October 4, 2026".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_ymd   = (string) ( $mankai_cell['ymd'] ?? '' );
$mankai_tile  = isset( $mankai_tile ) && is_array( $mankai_tile ) ? $mankai_tile : array();
$mankai_marks = isset( $mankai_tile['marks'] ) && is_array( $mankai_tile['marks'] ) ? $mankai_tile['marks'] : array();
$mankai_total = (int) ( $mankai_tile['sessions'] ?? 0 ) + (int) ( $mankai_tile['blocks'] ?? 0 );
$mankai_cls   = 'cpm-cal-grid__day';
if ( ! empty( $mankai_cell['other_month'] ) ) {
	$mankai_cls .= ' cpm-cal-grid__day--other-month';
}
if ( $mankai_ymd === $mankai_today_ymd ) {
	$mankai_cls .= ' cpm-cal-grid__day--today';
} elseif ( $mankai_ymd < $mankai_today_ymd ) {
	$mankai_cls .= ' cpm-cal-grid__day--past';
}
if ( ! empty( $mankai_tile['closed'] ) ) {
	$mankai_cls .= ' cpm-cal-grid__day--closed';
}
if ( ! empty( $mankai_tile['blocked_all_day'] ) ) {
	$mankai_cls .= ' cpm-cal-grid__day--blocked';
}
?>
<div role="button" tabindex="0" class="<?php echo esc_attr( $mankai_cls ); ?>" data-date="<?php echo esc_attr( $mankai_ymd ); ?>"<?php echo $mankai_ymd === $mankai_today_ymd ? ' aria-current="date"' : ''; ?> aria-label="<?php echo esc_attr( mankai_mobile_calendar_tile_label( $mankai_date_label ?? $mankai_ymd, $mankai_tile ) ); ?>">
	<span class="cpm-cal-grid__num"><?php echo esc_html( (string) ( $mankai_cell['day'] ?? '' ) ); ?></span>
	<?php if ( $mankai_marks ) : ?>
		<span class="cpm-cal-grid__marks" data-total="<?php echo esc_attr( (string) $mankai_total ); ?>" aria-hidden="true">
			<?php foreach ( array_slice( $mankai_marks, 0, 8 ) as $mankai_mark ) : ?>
				<?php if ( 'block' === $mankai_mark['kind'] ) : ?>
					<span class="cpm-cal-chip cpm-cal-chip--block">
						<?php mankai_mobile_print_icon( 'block', 10 ); ?>
						<span class="cpm-cal-chip__text"><?php echo esc_html( $mankai_mark['label'] ); ?></span>
					</span>
				<?php else : ?>
					<span class="cpm-cal-chip" style="--cpm-cal-chip: <?php echo esc_attr( $mankai_mark['color'] ); ?>; --cpm-cal-ink: <?php echo esc_attr( $mankai_mark['ink'] ); ?>;">
						<span class="cpm-cal-chip__text"><?php echo esc_html( $mankai_mark['label'] ); ?></span>
					</span>
				<?php endif; ?>
			<?php endforeach; ?>
			<span class="cpm-cal-grid__more" hidden></span>
		</span>
	<?php elseif ( ! empty( $mankai_tile['closed'] ) ) : ?>
		<span class="cpm-cal-grid__closed"><?php echo esc_html_x( 'Closed', 'calendar: a day with no bookable hours', 'mankai-crm' ); ?></span>
	<?php endif; ?>
</div>
