<?php
/**
 * Native mobile sheet body: session-type catalog add-ons.
 *
 * @package Mankai_CRM
 *
 * @var int    $mankai_entity_id   Session post ID.
 * @var string $mankai_return_url  Mobile detail URL to redirect back to.
 * @var string $mankai_sheet_id    Sheet DOM id (for close buttons).
 * @var array  $mankai_addons      Output of {@see mankai_sessions_mobile_session_addons_sheet()}.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_entity_id  = isset( $mankai_entity_id ) ? absint( $mankai_entity_id ) : 0;
$mankai_return_url = isset( $mankai_return_url ) ? (string) $mankai_return_url : '';
$mankai_sheet_id   = isset( $mankai_sheet_id ) ? (string) $mankai_sheet_id : 'cpm-sheet-session-addons';
$mankai_addons     = isset( $mankai_addons ) && is_array( $mankai_addons ) ? $mankai_addons : array();
$mankai_form_id    = 'cpm-session-addons-form';

if ( ! $mankai_entity_id || empty( $mankai_addons['items'] ) || ! is_array( $mankai_addons['items'] ) ) {
	echo '<p class="cpm-form-intro">' . esc_html__( 'This session type has no catalog add-ons.', 'mankai-crm' ) . '</p>';
	return;
}

$mankai_lede = trim( (string) ( $mankai_addons['lede'] ?? '' ) );
?>
<form id="<?php echo esc_attr( $mankai_form_id ); ?>" method="post"
	action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cpm-sheet-form" novalidate>
	<?php wp_nonce_field( 'mankai_portal_mobile_session_addons', 'cp_portal_mobile_session_addons_nonce' ); ?>
	<input type="hidden" name="action" value="mankai_portal_mobile_session_addons" />
	<input type="hidden" name="session_id" value="<?php echo esc_attr( (string) $mankai_entity_id ); ?>" />
	<?php if ( $mankai_return_url ) : ?>
		<input type="hidden" name="cp_mkportal_return_url" value="<?php echo esc_attr( $mankai_return_url ); ?>" />
	<?php endif; ?>

	<?php if ( $mankai_lede ) : ?>
		<p class="cpm-form-intro"><?php echo esc_html( $mankai_lede ); ?></p>
	<?php endif; ?>

	<div class="cpm-check-list" role="group" aria-label="<?php esc_attr_e( 'Session add-ons', 'mankai-crm' ); ?>">
		<?php
		foreach ( $mankai_addons['items'] as $mankai_item ) :
			if ( ! is_array( $mankai_item ) || empty( $mankai_item['id'] ) ) {
				continue;
			}
			$mankai_addon_id = sanitize_key( (string) $mankai_item['id'] );
			$mankai_label    = (string) ( $mankai_item['label'] ?? $mankai_addon_id );
			$mankai_hint     = (string) ( $mankai_item['hint'] ?? '' );
			$mankai_max_qty  = max( 1, (int) ( $mankai_item['max_qty'] ?? 1 ) );
			$mankai_qty      = min( $mankai_max_qty, max( 1, (int) ( $mankai_item['qty'] ?? 1 ) ) );
			$mankai_selected = ! empty( $mankai_item['selected'] );
			$mankai_oid      = 'cpm-addon-' . $mankai_addon_id;
			?>
			<label class="cpm-check" for="<?php echo esc_attr( $mankai_oid ); ?>">
				<input id="<?php echo esc_attr( $mankai_oid ); ?>" class="cpm-check__input" type="checkbox"
					name="cp_portal_session_addons[<?php echo esc_attr( $mankai_addon_id ); ?>][on]" value="1"<?php checked( $mankai_selected ); ?> />
				<span class="cpm-check__mark" aria-hidden="true"></span>
				<span class="cpm-check__body">
					<span class="cpm-check__title"><?php echo esc_html( $mankai_label ); ?></span>
					<?php if ( '' !== $mankai_hint ) : ?>
						<span class="cpm-check__hint"><?php echo esc_html( $mankai_hint ); ?></span>
					<?php endif; ?>
				</span>
				<?php if ( $mankai_max_qty > 1 ) : ?>
					<input class="cpm-input cpm-input--qty" type="number" inputmode="numeric" min="1" max="<?php echo esc_attr( (string) $mankai_max_qty ); ?>"
						name="cp_portal_session_addons[<?php echo esc_attr( $mankai_addon_id ); ?>][qty]" value="<?php echo esc_attr( (string) $mankai_qty ); ?>"
						placeholder="1" aria-label="<?php esc_attr_e( 'Quantity', 'mankai-crm' ); ?>" />
				<?php else : ?>
					<input type="hidden" name="cp_portal_session_addons[<?php echo esc_attr( $mankai_addon_id ); ?>][qty]" value="1" />
				<?php endif; ?>
			</label>
		<?php endforeach; ?>
	</div>

	<?php
	mankai_mobile_sheet_footer(
		array(
			'sheet_id' => $mankai_sheet_id,
			'label'    => __( 'Save add-ons', 'mankai-crm' ),
		)
	);
	?>
</form>
<?php
mankai_portal_print_script_file( 'mankai-mobile-sheet-session-addons', 'assets/js/mobile/sheet-session-addons.js', array( 'mankaiMobileSessionAddons' => array( 'formId' => $mankai_form_id ) ) );
