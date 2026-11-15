<?php
/**
 * Render a single action button per the Action Contract (R2).
 *
 * Expected $mankai_action keys: id, label, url, primary, confirm, mobile_behavior, destructive,
 *   sheet_target (optional override for 'sheet' behavior),
 *   icon (optional mankai_mobile_icon() name, printed 18px before the label).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $mankai_action ) || ! is_array( $mankai_action ) ) {
	return;
}
$mankai_class = ! empty( $mankai_action['primary'] ) ? 'cpm-action-primary' : 'cpm-action-secondary';
if ( ! empty( $mankai_action['destructive'] ) ) {
	$mankai_class .= ' cpm-action--destructive';
}
$mankai_behavior = $mankai_action['mobile_behavior'] ?? 'navigate';
// The icon is static SVG from mankai_mobile_icon(); the label sits in its own span so a long one ellipsizes.
$mankai_inner_label = (string) ( $mankai_action['label'] ?? '' );
$mankai_inner_icon  = isset( $mankai_action['icon'] ) ? (string) $mankai_action['icon'] : '';
switch ( $mankai_behavior ) {
	case 'sheet':
		$mankai_sheet_target = isset( $mankai_action['sheet_target'] ) ? (string) $mankai_action['sheet_target'] : ( 'cpm-sheet-' . (string) ( $mankai_action['id'] ?? 'action' ) );
		?>
		<button type="button" class="<?php echo esc_attr( $mankai_class ); ?>"
				data-sheet-target="<?php echo esc_attr( $mankai_sheet_target ); ?>"
				aria-expanded="false">
			<?php mankai_mobile_print_button_inner( $mankai_inner_label, $mankai_inner_icon ); ?>
		</button>
		<?php
		break;
	case 'navigate':
		?>
		<a href="<?php echo esc_url( $mankai_action['url'] ?? '' ); ?>"
			class="<?php echo esc_attr( $mankai_class ); ?>">
			<?php mankai_mobile_print_button_inner( $mankai_inner_label, $mankai_inner_icon ); ?>
		</a>
		<?php
		break;
	case 'dialog':
		$mankai_is_danger = ! empty( $mankai_action['destructive'] );
		$mankai_ttl       = isset( $mankai_action['confirm_title'] ) ? (string) $mankai_action['confirm_title'] : '';
		$mankai_okl       = isset( $mankai_action['confirm_ok'] ) ? (string) $mankai_action['confirm_ok'] : '';
		?>
		<a href="<?php echo esc_url( $mankai_action['url'] ); ?>"
			class="<?php echo esc_attr( $mankai_class ); ?>"
			data-cp-confirm="<?php echo esc_attr( $mankai_action['confirm'] ?? '' ); ?>"
			<?php echo $mankai_is_danger ? 'data-cp-confirm-danger="1"' : ''; ?>
			<?php echo '' !== $mankai_ttl ? 'data-cp-confirm-title="' . esc_attr( $mankai_ttl ) . '"' : ''; ?>
			<?php echo '' !== $mankai_okl ? 'data-cp-confirm-ok="' . esc_attr( $mankai_okl ) . '"' : ''; ?>>
			<?php mankai_mobile_print_button_inner( $mankai_inner_label, $mankai_inner_icon ); ?>
		</a>
		<?php
		break;
	case 'inline':
		?>
		<button type="button" class="<?php echo esc_attr( $mankai_class ); ?>"
				data-inline-action="<?php echo esc_attr( $mankai_action['id'] ); ?>"
				data-url="<?php echo esc_url( $mankai_action['url'] ); ?>">
			<?php mankai_mobile_print_button_inner( $mankai_inner_label, $mankai_inner_icon ); ?>
		</button>
		<?php
		break;
	case 'submit':
		$mankai_fid = isset( $mankai_action['form_id'] ) ? (string) $mankai_action['form_id'] : '';
		?>
		<button type="submit" class="<?php echo esc_attr( $mankai_class ); ?>"
			<?php echo '' !== $mankai_fid ? ' form="' . esc_attr( $mankai_fid ) . '"' : ''; ?>>
			<?php mankai_mobile_print_button_inner( $mankai_inner_label, $mankai_inner_icon ); ?>
		</button>
		<?php
		break;
	default:
		?>
		<a href="<?php echo esc_url( $mankai_action['url'] ?? '' ); ?>"
			class="<?php echo esc_attr( $mankai_class ); ?>">
			<?php mankai_mobile_print_button_inner( $mankai_inner_label, $mankai_inner_icon ); ?>
		</a>
		<?php
}
