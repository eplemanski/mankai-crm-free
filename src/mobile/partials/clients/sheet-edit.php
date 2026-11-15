<?php
/**
 * Native mobile sheet body: edit a client's or lead's name, email and phone. Saved over admin-ajax through
 * the Clients hub's own save (mankai_portal_client_hub_save), which leaves their notes alone when none are
 * sent; the page reloads to show the change. A client is saved as their account, a lead without an account
 * as its own record.
 *
 * @package Mankai_CRM
 *
 * @var array $mankai_person The page's model ({@see mankai_mobile_people_page()}).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_person  = isset( $mankai_person ) && is_array( $mankai_person ) ? $mankai_person : array();
$mankai_uid     = absint( $mankai_person['uid'] ?? 0 );
$mankai_lead_id = absint( $mankai_person['lead_id'] ?? 0 );
$mankai_kind    = $mankai_uid ? 'user' : 'lead';
$mankai_target  = $mankai_uid ? $mankai_uid : $mankai_lead_id;
if ( ! $mankai_target ) {
	return;
}

$mankai_first = $mankai_uid ? (string) get_user_meta( $mankai_uid, 'first_name', true ) : '';
$mankai_last  = $mankai_uid ? (string) get_user_meta( $mankai_uid, 'last_name', true ) : '';
if ( '' === $mankai_first && '' === $mankai_last ) {
	$mankai_name_parts = preg_split( '/\s+/', trim( (string) ( $mankai_person['name'] ?? '' ) ), 2 );
	$mankai_first      = (string) ( $mankai_name_parts[0] ?? '' );
	$mankai_last       = (string) ( $mankai_name_parts[1] ?? '' );
}
$mankai_sheet_id = 'cpm-sheet-edit-person';
$mankai_form_id  = 'cpm-edit-person-form';
?>
<form id="<?php echo esc_attr( $mankai_form_id ); ?>" class="cpm-sheet-form" novalidate>
	<p id="cpm-edit-person-msg" class="cpm-form-msg" role="alert" hidden></p>
	<div class="cpm-field-row">
		<div class="cpm-field">
			<label class="cpm-label" for="cpm-ep-first"><?php esc_html_e( 'First name', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
			<input class="cpm-input" type="text" id="cpm-ep-first" name="first" value="<?php echo esc_attr( $mankai_first ); ?>" required autocomplete="off" placeholder="<?php esc_attr_e( 'Jane', 'mankai-crm' ); ?>" />
		</div>
		<div class="cpm-field">
			<label class="cpm-label" for="cpm-ep-last"><?php esc_html_e( 'Last name', 'mankai-crm' ); ?></label>
			<input class="cpm-input" type="text" id="cpm-ep-last" name="last" value="<?php echo esc_attr( $mankai_last ); ?>" autocomplete="off" placeholder="<?php esc_attr_e( 'Smith', 'mankai-crm' ); ?>" />
		</div>
	</div>
	<div class="cpm-field">
		<label class="cpm-label" for="cpm-ep-email"><?php esc_html_e( 'Email', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
		<input class="cpm-input" type="email" id="cpm-ep-email" name="email" value="<?php echo esc_attr( (string) ( $mankai_person['email'] ?? '' ) ); ?>" required autocomplete="off" inputmode="email" placeholder="<?php esc_attr_e( 'jane@example.com', 'mankai-crm' ); ?>" />
	</div>
	<div class="cpm-field">
		<label class="cpm-label" for="cpm-ep-phone"><?php esc_html_e( 'Phone', 'mankai-crm' ); ?></label>
		<input class="cpm-input" type="tel" id="cpm-ep-phone" name="phone" value="<?php echo esc_attr( (string) ( $mankai_person['phone'] ?? '' ) ); ?>" autocomplete="off" placeholder="<?php esc_attr_e( '(555) 123-4567', 'mankai-crm' ); ?>" />
	</div>
	<?php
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
	'mankai-mobile-sheet-edit-person',
	'assets/js/mobile/sheet-edit-person.js',
	array(
		'mankaiMobileEditPerson' => array(
			'formId'   => $mankai_form_id,
			'sheetId'  => $mankai_sheet_id,
			'nonce'    => wp_create_nonce( 'mankai_portal_client_hub' ),
			'ajaxUrl'  => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
			'kind'     => $mankai_kind,
			'entityId' => (string) $mankai_target,
			'i18n'     => array(
				'needFirst' => __( 'Enter a first name.', 'mankai-crm' ),
				'needEmail' => __( 'Enter a valid email.', 'mankai-crm' ),
				'saving'    => __( 'Saving…', 'mankai-crm' ),
				'save'      => __( 'Save', 'mankai-crm' ),
				'failed'    => __( 'Could not save.', 'mankai-crm' ),
				'network'   => __( 'Network error. Try again.', 'mankai-crm' ),
			),
		),
	)
);
