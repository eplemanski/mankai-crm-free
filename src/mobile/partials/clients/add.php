<?php
/**
 * Add client: the body of the Clients page's "Add client" sheet. Posts to the existing
 * {@see mankai_portal_ajax_add_client} handler through assets/js/mobile/add-client.js.
 *
 * @package Mankai_CRM
 *
 * @var string $mankai_ajax_url
 * @var string $mankai_nonce
 * @var string $mankai_open_sheet The sheet to open once the page has loaded, e.g. when the list is opened with
 *                         mankai_add_client=1; empty for none.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_ajax_url   = $mankai_ajax_url ?? admin_url( 'admin-ajax.php' );
$mankai_nonce      = $mankai_nonce ?? '';
$mankai_open_sheet = isset( $mankai_open_sheet ) ? (string) $mankai_open_sheet : '';
$mankai_form_id    = 'cpm-add-client-form';
?>
<form id="<?php echo esc_attr( $mankai_form_id ); ?>" class="cpm-sheet-form" novalidate>
	<p class="cpm-form-intro"><?php esc_html_e( 'Creates a WordPress account for portal access.', 'mankai-crm' ); ?></p>
	<p id="cpm-add-client-error" class="cpm-form-msg" role="alert" hidden></p>
	<div class="cpm-field-row">
		<?php foreach ( mankai_i18n_name_field_order() as $mankai_name_part ) : ?>
			<?php if ( 'first' === $mankai_name_part ) : ?>
				<div class="cpm-field">
					<label class="cpm-label" for="cpm-ac-first"><?php esc_html_e( 'First name', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
					<input class="cpm-input" type="text" id="cpm-ac-first" name="cp_client_first" required autocomplete="given-name" placeholder="<?php esc_attr_e( 'Jane', 'mankai-crm' ); ?>" />
				</div>
			<?php else : ?>
				<div class="cpm-field">
					<label class="cpm-label" for="cpm-ac-last"><?php esc_html_e( 'Last name', 'mankai-crm' ); ?></label>
					<input class="cpm-input" type="text" id="cpm-ac-last" name="cp_client_last" autocomplete="family-name" placeholder="<?php esc_attr_e( 'Smith', 'mankai-crm' ); ?>" />
				</div>
			<?php endif; ?>
		<?php endforeach; ?>
	</div>
	<div class="cpm-field">
		<label class="cpm-label" for="cpm-ac-email"><?php esc_html_e( 'Email', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
		<input class="cpm-input" type="email" id="cpm-ac-email" name="cp_client_email" required autocomplete="email" inputmode="email" placeholder="<?php esc_attr_e( 'jane@example.com', 'mankai-crm' ); ?>" />
	</div>
	<div class="cpm-field">
		<label class="cpm-label" for="cpm-ac-phone"><?php esc_html_e( 'Phone', 'mankai-crm' ); ?></label>
		<input class="cpm-input" type="tel" id="cpm-ac-phone" name="cp_client_phone" autocomplete="tel" placeholder="<?php esc_attr_e( '(555) 123-4567', 'mankai-crm' ); ?>" />
	</div>
	<?php
	mankai_mobile_sheet_footer(
		array(
			'sheet_id' => 'cpm-sheet-add-client',
			'label'    => __( 'Create client', 'mankai-crm' ),
		)
	);
	?>
</form>
<?php
mankai_portal_print_script_file(
	'mankai-mobile-add-client',
	'assets/js/mobile/add-client.js',
	array(
		'mankaiMobileAddClient' => array(
			'formId'    => $mankai_form_id,
			'nonce'     => $mankai_nonce,
			'ajaxUrl'   => esc_url_raw( $mankai_ajax_url ),
			'openSheet' => $mankai_open_sheet,
			'i18n'      => array(
				'failed'    => __( 'Could not create client.', 'mankai-crm' ),
				'network'   => __( 'Network error. Try again.', 'mankai-crm' ),
				'needFirst' => __( 'Enter a first name.', 'mankai-crm' ),
				'needEmail' => __( 'Enter a valid email.', 'mankai-crm' ),
				'creating'  => __( 'Creating…', 'mankai-crm' ),
				'create'    => __( 'Create client', 'mankai-crm' ),
			),
		),
	)
);
