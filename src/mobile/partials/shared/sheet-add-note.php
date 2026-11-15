<?php
/**
 * Native mobile sheet body: Add/edit internal notes (saved over AJAX; the page reloads to show them).
 *
 * @package Mankai_CRM
 *
 * @var int    $mankai_entity_id   Session post ID.
 * @var string $mankai_entity_type Entity kind sent to the notes handler.
 * @var string $mankai_current_notes Existing notes content.
 * @var string $mankai_sheet_id    Sheet DOM id (for close buttons).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_entity_id     = isset( $mankai_entity_id ) ? absint( $mankai_entity_id ) : 0;
$mankai_entity_type   = isset( $mankai_entity_type ) ? sanitize_key( (string) $mankai_entity_type ) : 'session';
$mankai_current_notes = isset( $mankai_current_notes ) ? (string) $mankai_current_notes : '';
$mankai_sheet_id      = isset( $mankai_sheet_id ) ? (string) $mankai_sheet_id : 'cpm-sheet-add-note';
$mankai_form_id       = 'cpm-add-note-form';
$mankai_nonce         = wp_create_nonce( 'mankai_portal_internal_notes' );

if ( ! $mankai_entity_id ) {
	return;
}
?>
<form id="<?php echo esc_attr( $mankai_form_id ); ?>" class="cpm-sheet-form" novalidate>
	<p id="cpm-add-note-feedback" class="cpm-form-msg" role="status" hidden></p>
	<div class="cpm-field">
		<?php // The sheet's title already names the field, so the label is for screen readers only. ?>
		<label class="cpm-label screen-reader-text" for="cpm-note-text"><?php esc_html_e( 'Internal notes', 'mankai-crm' ); ?></label>
		<textarea class="cpm-input" id="cpm-note-text" name="notes" rows="5"
			placeholder="<?php esc_attr_e( 'e.g. Parking is behind the barn. Bring the 85mm.', 'mankai-crm' ); ?>"><?php echo esc_textarea( $mankai_current_notes ); ?></textarea>
		<p class="cpm-help"><?php esc_html_e( 'Only your studio sees these notes.', 'mankai-crm' ); ?></p>
	</div>
	<?php
	mankai_mobile_sheet_footer(
		array(
			'sheet_id' => $mankai_sheet_id,
			'label'    => __( 'Save notes', 'mankai-crm' ),
		)
	);
	?>
</form>
<?php
mankai_portal_print_script_file(
	'mankai-mobile-sheet-add-note',
	'assets/js/mobile/sheet-add-note.js',
	array(
		'mankaiMobileAddNote' => array(
			'formId'     => $mankai_form_id,
			'nonce'      => $mankai_nonce,
			'entityType' => $mankai_entity_type,
			'entityId'   => (string) $mankai_entity_id,
			'ajaxUrl'    => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
			'sheetId'    => $mankai_sheet_id,
			'i18n'       => array(
				'saved'   => __( 'Saved.', 'mankai-crm' ),
				'failed'  => __( 'Could not save.', 'mankai-crm' ),
				'network' => __( 'Network error.', 'mankai-crm' ),
			),
		),
	)
);
