<?php
/**
 * Shared partial: Action grid (3 per row) for bottom sheet popups.
 *
 * @package Mankai_CRM
 * @var array $mankai_grid_actions Array of action arrays with 'icon', 'label', 'url', 'mobile_behavior', etc.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_grid_actions = $mankai_grid_actions ?? array();
if ( empty( $mankai_grid_actions ) ) {
	return;
}

$mankai_normal      = array();
$mankai_destructive = array();
foreach ( $mankai_grid_actions as $mankai_a ) {
	if ( ! empty( $mankai_a['destructive'] ) ) {
		$mankai_destructive[] = $mankai_a;
	} else {
		$mankai_normal[] = $mankai_a;
	}
}

/**
 * Render a single grid cell.
 */
$mankai_render_cell = function ( $mankai_a ) {
	$mankai_icon_key  = $mankai_a['icon'] ?? '';
	$mankai_icon_svg  = mankai_mobile_icon( $mankai_icon_key, 22 );
	$mankai_label     = $mankai_a['label'] ?? '';
	$mankai_url       = $mankai_a['url'] ?? '#';
	$mankai_behavior  = $mankai_a['mobile_behavior'] ?? 'navigate';
	$mankai_action_id = $mankai_a['id'] ?? '';
	$mankai_is_danger = ! empty( $mankai_a['destructive'] );
	$mankai_cls       = 'cpm-grid-action';
	if ( $mankai_is_danger ) {
		$mankai_cls .= ' cpm-grid-action--danger';
	}

	if ( 'dialog' === $mankai_behavior && ! empty( $mankai_a['confirm'] ) ) {
		?>
		<a href="<?php echo esc_url( $mankai_url ); ?>" class="<?php echo esc_attr( $mankai_cls ); ?>"<?php echo $mankai_action_id ? ' data-action-id="' . esc_attr( $mankai_action_id ) . '"' : ''; ?>
			data-cp-confirm="<?php echo esc_attr( $mankai_a['confirm'] ); ?>"
			<?php
			if ( $mankai_is_danger ) :
				?>
                data-cp-confirm-danger="1"<?php endif; ?>
			<?php
			if ( ! empty( $mankai_a['confirm_title'] ) ) :
				?>
                data-cp-confirm-title="<?php echo esc_attr( $mankai_a['confirm_title'] ); ?>"<?php endif; ?>
			<?php
			if ( ! empty( $mankai_a['confirm_ok'] ) ) :
				?>
                data-cp-confirm-ok="<?php echo esc_attr( $mankai_a['confirm_ok'] ); ?>"<?php endif; ?>>
			<span class="cpm-grid-action__ring" aria-hidden="true"><span class="cpm-grid-action__icon"><?php echo wp_kses( $mankai_icon_svg, mankai_mobile_allowed_html() ); ?></span></span>
			<span class="cpm-grid-action__label"><?php echo esc_html( $mankai_label ); ?></span>
		</a>
		<?php
		return;
	}

	if ( 'sheet' === $mankai_behavior ) {
		$mankai_sheet_target = isset( $mankai_a['sheet_target'] ) ? (string) $mankai_a['sheet_target'] : '';
		if ( '' === $mankai_sheet_target && ! empty( $mankai_a['id'] ) ) {
			$mankai_sheet_target = 'cpm-sheet-' . (string) $mankai_a['id'];
		}
		if ( '' !== $mankai_sheet_target ) {
			?>
			<button type="button" class="<?php echo esc_attr( $mankai_cls ); ?>"<?php echo $mankai_action_id ? ' data-action-id="' . esc_attr( $mankai_action_id ) . '"' : ''; ?>
				data-sheet-target="<?php echo esc_attr( $mankai_sheet_target ); ?>"
				aria-expanded="false">
				<span class="cpm-grid-action__ring" aria-hidden="true"><span class="cpm-grid-action__icon"><?php echo wp_kses( $mankai_icon_svg, mankai_mobile_allowed_html() ); ?></span></span>
				<span class="cpm-grid-action__label"><?php echo esc_html( $mankai_label ); ?></span>
			</button>
			<?php
			return;
		}
	}

	?>
	<a href="<?php echo esc_url( $mankai_url ); ?>" class="<?php echo esc_attr( $mankai_cls ); ?>"<?php echo $mankai_action_id ? ' data-action-id="' . esc_attr( $mankai_action_id ) . '"' : ''; ?>>
		<span class="cpm-grid-action__ring" aria-hidden="true"><span class="cpm-grid-action__icon"><?php echo wp_kses( $mankai_icon_svg, mankai_mobile_allowed_html() ); ?></span></span>
		<span class="cpm-grid-action__label"><?php echo esc_html( $mankai_label ); ?></span>
	</a>
	<?php
};
?>
<div class="cpm-action-grid">
	<?php
	foreach ( $mankai_normal as $mankai_a ) {
		$mankai_render_cell( $mankai_a ); }
	?>
</div>
<?php if ( $mankai_destructive ) : ?>
	<div class="cpm-action-sheet-sep"></div>
	<div class="cpm-action-grid cpm-action-grid--danger">
		<?php
		foreach ( $mankai_destructive as $mankai_a ) {
			$mankai_render_cell( $mankai_a ); }
		?>
	</div>
<?php endif; ?>
