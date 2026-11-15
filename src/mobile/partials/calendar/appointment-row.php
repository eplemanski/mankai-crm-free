<?php
/**
 * One row of the phone calendar's day pop-up: a session or appointment (it opens), or a block of time
 * with its Delete button (assets/js/mobile/calendar.js asks first, then removes it).
 *
 * @package Mankai_CRM
 *
 * @var string $mankai_type           session, lead or blocked.
 * @var string $mankai_title          Row title.
 * @var string $mankai_time_label     When, or "All day".
 * @var string $mankai_client         Who it is for.
 * @var string $mankai_row_url        Where a session or appointment opens.
 * @var string $mankai_blocked_reason Why a block is there.
 * @var string $mankai_date_ymd       The day, Y-m-d.
 * @var array  $mankai_block          For a block: id, note (its span or repeat) and confirm (the question before deleting it).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_row_type       = isset( $mankai_type ) ? (string) $mankai_type : '';
$mankai_row_title      = isset( $mankai_title ) ? (string) $mankai_title : '';
$mankai_time_label     = (string) ( $mankai_time_label ?? '' );
$mankai_client         = (string) ( $mankai_client ?? '' );
$mankai_row_url        = (string) ( $mankai_row_url ?? '' );
$mankai_blocked_reason = (string) ( $mankai_blocked_reason ?? '' );
$mankai_date_ymd       = (string) ( $mankai_date_ymd ?? '' );
$mankai_block          = isset( $mankai_block ) && is_array( $mankai_block ) ? $mankai_block : array();
$mankai_time_disp      = $mankai_time_label ? $mankai_time_label : __( 'All day', 'mankai-crm' );

if ( 'blocked' === $mankai_row_type ) :
	$mankai_block_id   = (int) ( $mankai_block['id'] ?? 0 );
	$mankai_block_hint = implode( ' · ', array_filter( array( $mankai_blocked_reason, (string) ( $mankai_block['note'] ?? '' ) ) ) );
	?>
<div class="cpm-ev-card cpm-ev-card--block" role="listitem">
	<div class="cpm-ev-card__row">
		<span class="cpm-ev-card__block-icon" aria-hidden="true"><?php mankai_mobile_print_icon( 'block', 22 ); ?></span>
		<div class="cpm-ev-card__body">
			<span class="cpm-ev-card__title"><?php echo esc_html( $mankai_row_title ); ?></span>
			<?php if ( $mankai_block_hint ) : ?>
				<span class="cpm-ev-card__meta"><?php echo esc_html( $mankai_block_hint ); ?></span>
			<?php endif; ?>
		</div>
		<div class="cpm-ev-card__right">
			<span class="cpm-ev-card__time"><?php echo esc_html( $mankai_time_disp ); ?></span>
			<?php if ( $mankai_block_id ) : ?>
				<button type="button" class="cpm-action-secondary cpm-action-row cpm-action--destructive"
					data-cal-block-delete="<?php echo esc_attr( (string) $mankai_block_id ); ?>"
					data-cp-confirm-title="<?php esc_attr_e( 'Delete blocked time?', 'mankai-crm' ); ?>"
					data-cp-confirm="<?php echo esc_attr( (string) ( $mankai_block['confirm'] ?? '' ) ); ?>"
					data-cp-confirm-ok="<?php esc_attr_e( 'Delete', 'mankai-crm' ); ?>">
					<?php mankai_mobile_print_button_inner( __( 'Delete', 'mankai-crm' ), 'trash' ); ?>
				</button>
			<?php endif; ?>
		</div>
	</div>
</div>
	<?php
	return;
endif;

$mankai_badge = function_exists( 'mankai_mobile_date_badge_parts' )
	? mankai_mobile_date_badge_parts( $mankai_date_ymd )
	: array(
		'month' => '',
		'day'   => '',
	);
?>
<div class="cpm-ev-card" role="listitem">
	<?php if ( $mankai_row_url ) : ?>
		<a href="<?php echo esc_url( $mankai_row_url ); ?>" class="cpm-ev-card__link">
	<?php else : ?>
		<div class="cpm-ev-card__link">
	<?php endif; ?>
		<?php if ( ! empty( $mankai_badge['month'] ) && ! empty( $mankai_badge['day'] ) ) : ?>
		<div class="cpm-ev-card__date-badge">
			<span class="cpm-ev-card__month"><?php echo esc_html( $mankai_badge['month'] ); ?></span>
			<span class="cpm-ev-card__day"><?php echo esc_html( $mankai_badge['day'] ); ?></span>
		</div>
		<?php endif; ?>
		<div class="cpm-ev-card__body">
			<span class="cpm-ev-card__title"><?php echo esc_html( $mankai_row_title ); ?></span>
			<?php if ( $mankai_client ) : ?>
				<span class="cpm-ev-card__meta"><?php echo esc_html( $mankai_client ); ?></span>
			<?php endif; ?>
		</div>
		<div class="cpm-ev-card__right">
			<span class="cpm-ev-card__time"><?php echo esc_html( $mankai_time_disp ); ?></span>
		</div>
	<?php if ( $mankai_row_url ) : ?>
		</a>
	<?php else : ?>
		</div>
	<?php endif; ?>
</div>
